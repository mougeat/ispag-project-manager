<?php
defined('ABSPATH') || exit;
/**
 * Contrôles avant « Transform to project » :
 *  - articles sans demande d'achat (badge « À commander ») : la personne accepte de les générer, sinon rien ne se passe ;
 *  - isolations « sur demande » (cuve hors catalogue) sans ligne d'isolation : alerte à confirmer, sinon elles seraient oubliées ;
 *  - articles à prix 0 (réservoir pas encore calculé…) : alerte à confirmer. Pas de blocage : un article peut être offert volontairement.
 *
 *  - variantes : la personne coche celles qui sont commandées. Elles deviennent des articles normaux du projet ; les autres sont archivées
 *    et leurs demandes d'achat annulées, rien n'est supprimé (discard_variants).
 *
 * ISPAG_Detail_Page::convert_to_project() refait ces contrôles : la page renvoie les articles que la personne a acceptés, et tout article
 * apparu entre-temps arrête la transformation.
 */
class ISPAG_Offer_Conversion_Check {

    /** achats_project_meta : date de création de l'offre (AAAA-MM-JJ HH:MM:SS), avant que la transformation ne mette date_creation à aujourd'hui. */
    const META_OFFER_DATE = 'ispag_offer_created_at';

    /** Date de création de l'offre d'origine ; chaîne vide si le projet ne vient pas d'une offre transformée (ou l'a été avant cet enregistrement). */
    public static function offer_date($deal_id) {
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->prefix}achats_project_meta WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
            (int) $deal_id, self::META_OFFER_DATE
        ));
    }

    /** Garde la date de création de l'offre. À appeler avant de modifier date_creation. @return bool false si elle n'a pas pu être enregistrée. */
    public static function remember_offer_date($deal_id) {
        global $wpdb;
        $created = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT date_creation FROM {$wpdb->prefix}achats_liste_commande WHERE hubspot_deal_id = %d LIMIT 1", (int) $deal_id
        ));
        if ($created === '') return true;   // rien à garder
        $table = $wpdb->prefix . 'achats_project_meta';
        ISPAG_Publishable_Projects::ensure_bigint_post_id();
        $row = ['post_id' => (int) $deal_id, 'meta_key' => self::META_OFFER_DATE, 'meta_value' => $created];
        $wpdb->insert($table, $row);
        if (self::offer_date($deal_id) !== $created) {
            // Table ancienne sans AUTO_INCREMENT sur meta_id : on fournit l'identifiant nous-mêmes
            $row['meta_id'] = (int) $wpdb->get_var("SELECT COALESCE(MAX(meta_id),0)+1 FROM `{$table}`");
            $wpdb->insert($table, $row);
        }
        return self::offer_date($deal_id) === $created;
    }

    /**
     * @param int[] $keep Variantes retenues par la personne.
     * @return array{variants: array<int, array>, excluded: int[], purchase: array<int, array>, insulation: array<int, array>, zero: array<int, array>}
     *         Variantes à choisir et articles à signaler, indexés par Id ; excluded : variantes non retenues et leurs sous-articles.
     */
    public static function run($deal_id, array $keep = []) {
        global $wpdb;
        $articles = $wpdb->prefix . 'achats_details_commande';

        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, m.is_manual_price AS master_manual, m.is_variant AS master_variant, m.archive AS master_archive
             FROM {$articles} a LEFT JOIN {$articles} m ON m.Id = a.IdArticleMaster AND a.IdArticleMaster > 0
             WHERE a.hubspot_deal_id = %d AND COALESCE(a.archive, 0) = 0
             ORDER BY a.Groupe, a.tri, a.Id",
            (int) $deal_id
        ));

        $variants = $excluded = [];
        foreach ($rows as $a) {
            // Le sous-article d'une variante suit son article principal
            if (!empty($a->is_variant) && empty($a->master_variant) && empty($a->master_archive)) $variants[(int) $a->Id] = self::describe($a);
        }
        foreach ($rows as $a) {
            $top = isset($variants[(int) $a->IdArticleMaster]) ? (int) $a->IdArticleMaster : (int) $a->Id;
            if (isset($variants[$top]) && !in_array($top, $keep, true)) $excluded[] = (int) $a->Id;
        }

        $purchase = [];
        foreach (ISPAG_Purchase_Request_Generator::pending_articles($deal_id, $excluded) as $a) {
            $purchase[(int) $a->Id] = self::describe($a);
        }

        $pricing = new ISPAG_Article_Pricing();
        $zero = $insulation = [];
        foreach ($rows as $a) {
            if (!empty($a->master_archive)) continue;
            if (in_array((int) $a->Id, $excluded, true)) continue;
            if ((int) $a->Type === 1 && ($wanted = (string) apply_filters('ispag_insulation_to_price', '', (int) $a->Id)) !== '') {
                $insulation[(int) $a->Id] = self::describe($a);
                $insulation[(int) $a->Id]['title'] .= ' → ' . $wanted;
            }
            // Prix manuel de l'article principal = prix complet, sous-articles compris
            if ((int) $a->IdArticleMaster > 0 && !empty($a->master_manual)) continue;
            if ($pricing->own_price((int) $a->Id) > 0) continue;
            $zero[(int) $a->Id] = self::describe($a);
        }

        return ['variants' => $variants, 'excluded' => $excluded, 'purchase' => $purchase, 'insulation' => $insulation, 'zero' => $zero];
    }

    /**
     * Applique le choix des variantes : les retenues deviennent des articles normaux, les autres sont archivées. Les lignes d'achat des
     * variantes écartées restent consultables dans une demande d'achat annulée ; une demande qui contient aussi des articles commandés
     * est scindée.
     *
     * @return int[] Demandes d'achat annulées : à ne pas passer en commande.
     * @throws Exception si une écriture échoue : rien n'est alors enregistré.
     */
    public static function apply_variants($deal_id, array $check, array $keep) {
        global $wpdb;
        $articles = $wpdb->prefix . 'achats_details_commande';
        $orders   = $wpdb->prefix . 'achats_commande_liste_fournisseurs';
        $lines    = $wpdb->prefix . 'achats_articles_cmd_fournisseurs';
        $must = function ($result) use ($wpdb) {
            if ($result === false) throw new Exception('Variants: ' . $wpdb->last_error);
            return $result;
        };
        $canceled = [];
        $in = implode(',', array_map('intval', $check['excluded']) ?: [0]);

        $wpdb->query('START TRANSACTION');
        try {
            foreach (array_intersect(array_keys($check['variants']), $keep) as $id) {
                $must($wpdb->query($wpdb->prepare("UPDATE {$articles} SET is_variant = 0 WHERE Id = %d OR IdArticleMaster = %d", $id, $id)));
            }
            if ($check['excluded']) {
                // DemandeAchatOk vidé : désarchivée plus tard, la variante redevient « À commander »
                $must($wpdb->query("UPDATE {$articles} SET archive = 1, DemandeAchatOk = NULL WHERE Id IN ({$in})"));

                $state = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT Id FROM {$wpdb->prefix}achats_etat_commandes_fournisseur WHERE ClassCss = %s LIMIT 1", 'order_canceled'
                ));
                $found = (array) $wpdb->get_results($wpdb->prepare(
                    "SELECT o.Id, SUM(l.IdCommandeClient IN ({$in})) AS dropped, COUNT(*) AS total
                     FROM {$orders} o INNER JOIN {$lines} l ON l.IdCommande = o.Id
                     WHERE o.hubspot_deal_id = %d GROUP BY o.Id HAVING dropped > 0",
                    (int) $deal_id
                ));
                foreach ($found as $o) {
                    $order_id = (int) $o->Id;
                    if ((int) $o->dropped < (int) $o->total) {
                        $copy = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$orders} WHERE Id = %d", $order_id), ARRAY_A);
                        unset($copy['Id']);
                        $must($wpdb->insert($orders, $copy));
                        $new_id = (int) $wpdb->insert_id;
                        $must($wpdb->query($wpdb->prepare("UPDATE {$lines} SET IdCommande = %d WHERE IdCommande = %d AND IdCommandeClient IN ({$in})", $new_id, $order_id)));
                        $order_id = $new_id;
                    }
                    if ($state) $must($wpdb->update($orders, ['EtatCommande' => $state], ['Id' => $order_id], ['%d'], ['%d']));
                    $canceled[] = $order_id;
                }
            }
            $wpdb->query('COMMIT');
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            throw $e;
        }

        // Pièces de stock réservées pour une variante écartée : rendues au stock
        if (class_exists('ISPAG_Stock_Rules') && method_exists('ISPAG_Stock_Rules', 'release_line')) {
            foreach ($check['excluded'] as $id) ISPAG_Stock_Rules::release_line($id);
        }
        return $canceled;
    }

    private static function describe($a) {
        $title = (string) $a->Article;
        // Mêmes titres que sur la page de l'offre
        switch ((int) $a->Type) {
            case 1: $title = apply_filters('ispag_get_tank_title', $title, $a->Id); break;
            case 2: $title = apply_filters('ispag_get_insulation_title', $title, (int) $a->IdArticleStandard); break;
            case 3: $title = apply_filters('ispag_get_welding_title', $title, (int) $a->IdArticleStandard); break;
            case 5:
            case 500: $title = apply_filters('ispag_get_plate_exchanger_title', $title, (int) $a->Id); break;
        }
        $title = trim(html_entity_decode(wp_strip_all_tags(stripslashes((string) $title)), ENT_QUOTES, 'UTF-8'));
        return [
            'id'      => (int) $a->Id,
            'title'   => $title !== '' ? $title : '#' . (int) $a->Id,
            'group'   => trim(stripslashes((string) $a->Groupe)),
        ];
    }
}
