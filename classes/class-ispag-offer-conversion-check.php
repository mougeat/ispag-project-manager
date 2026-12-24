<?php
defined('ABSPATH') || exit;
/**
 * Contrôles avant « Transform to project » :
 *  - articles sans demande d'achat (badge « À commander ») : la personne accepte de les générer, sinon rien ne se passe ;
 *  - articles à prix 0 (réservoir pas encore calculé…) : alerte à confirmer. Pas de blocage : un article peut être offert volontairement.
 *
 * ISPAG_Detail_Page::convert_to_project() refait ces contrôles : la page renvoie les articles que la personne a acceptés, et tout article
 * apparu entre-temps arrête la transformation.
 */
class ISPAG_Offer_Conversion_Check {

    /** @return array{purchase: array<int, array>, zero: array<int, array>} Articles à signaler, indexés par Id. */
    public static function run($deal_id) {
        global $wpdb;
        $articles = $wpdb->prefix . 'achats_details_commande';

        $purchase = [];
        foreach (ISPAG_Purchase_Request_Generator::pending_articles($deal_id) as $a) {
            $purchase[(int) $a->Id] = self::describe($a);
        }

        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, m.is_manual_price AS master_manual, m.is_variant AS master_variant, m.archive AS master_archive
             FROM {$articles} a LEFT JOIN {$articles} m ON m.Id = a.IdArticleMaster AND a.IdArticleMaster > 0
             WHERE a.hubspot_deal_id = %d AND COALESCE(a.archive, 0) = 0
             ORDER BY a.Groupe, a.tri, a.Id",
            (int) $deal_id
        ));
        $pricing = new ISPAG_Article_Pricing();
        $zero = [];
        foreach ($rows as $a) {
            if (!empty($a->master_archive)) continue;
            // Une variante n'entre pas dans le total de l'offre
            if (!empty($a->is_variant) || !empty($a->master_variant)) continue;
            // Prix manuel de l'article principal = prix complet, sous-articles compris
            if ((int) $a->IdArticleMaster > 0 && !empty($a->master_manual)) continue;
            if ($pricing->own_price((int) $a->Id) > 0) continue;
            $zero[(int) $a->Id] = self::describe($a);
        }

        return ['purchase' => $purchase, 'zero' => $zero];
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
            'variant' => !empty($a->is_variant),
        ];
    }
}
