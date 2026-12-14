<?php
defined('ABSPATH') || exit;

/**
 * Listes de prix de vente en PDF (ISPAG Settings → Price lists).
 *
 *  - Isolations (articles standards de type 2) : un tableau par produit (laine minérale, Armaflex…),
 *    litres × épaisseur, pour les cuves de hauteur < 2500 mm et de 2501 à 4500 mm.
 *  - Soudures sur place (type 3) : diamètre × matière × nombre de soudures.
 *
 * Les prix viennent de l'historique des prix de vente (achats_articles_price_history) : pour la date choisie
 * (aujourd'hui par défaut) on prend la ligne dont [valid_from ; valid_to] contient cette date. Un article sans aucun
 * historique garde son prix de la fiche article ; un article dont tous les prix sont échus à cette date est omis.
 * La liste peut donc être éditée « à la date de » une ancienne ou future entrée en vigueur d'un tarif.
 *
 * Listes d'ACHAT (usage interne, présentation bleue distincte) : mêmes tableaux, mais avec les prix d'achat NETS
 * (prix fournisseur après remise) tirés de achats_articles_purchase_price_history, une section par fournisseur et par
 * devise. Même règle de validité à la date choisie.
 *
 * Droit requis : manage_options (même niveau que la page de réglages qui porte les boutons).
 */
class ISPAG_Price_List_Export {

    const ACTION      = 'ispag_price_list_pdf';
    const TYPE_INSUL  = 2;
    const TYPE_WELD   = 3;
    const TYPE_OPTION = 200;
    /** Hauteur maximale couvrant la liste d'isolation (mm), affichée dans l'en-tête de la 2e colonne. */
    const INSUL_MAX_HEIGHT = 4500;

    public static function init() {
        add_action('admin_post_' . self::ACTION, [self::class, 'handle']);
    }

    // ------------------------------------------------------------------ Interface (ISPAG Settings)

    /** Section « Price lists » de la page ISPAG Settings (formulaires GET indépendants du formulaire de réglages). */
    public static function render_section() {
        $kinds = [
            'insulation' => ['Insulation price list', 'Mineral wool and Armaflex insulation (article type 2): one table per product, litres × thickness, for tanks lower than 2500 mm and from 2501 to 4500 mm.'],
            'welding'    => ['On-site welding price list', 'On-site welding of tanks (article type 3): diameter × material × number of welds.'],
        ];
        echo '<h2>Price lists (PDF)</h2>';
        echo '<p>Sales price lists (customer-ready, red, excluding VAT) and <strong>purchase</strong> price lists (internal, blue) built from the standard articles and their price history. '
            . 'Pick the date the prices must be valid on: a price whose validity period does not cover that date is not used. '
            . 'Leave today\'s date to print the prices currently in force.</p>';
        echo '<form method="get" action="' . esc_url(admin_url('admin-post.php')) . '" target="_blank" style="max-width:760px">';
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION, '_wpnonce', false);
        echo '<table class="form-table"><tr><th scope="row"><label for="ispag_pl_date">Prices valid on</label></th><td>'
            . '<input type="date" id="ispag_pl_date" name="date" value="' . esc_attr(current_time('Y-m-d')) . '"> '
            . '<span class="description">Date shown on the first page and used to pick each price from its history.</span></td></tr>';
        foreach ($kinds as $key => $def) {
            echo '<tr><th scope="row">' . esc_html($def[0]) . '</th><td>'
                . '<button type="submit" name="kind" value="' . esc_attr($key) . '" class="button button-primary">Export PDF</button>'
                . '<p class="description">' . esc_html($def[1]) . '</p></td></tr>';
        }
        echo '</table>';

        echo '<h3 style="border-left:4px solid #1f4e79;padding-left:8px">Purchase price lists <span style="color:#1f4e79">(internal)</span></h3>';
        echo '<p class="description">Net purchase prices (supplier price after discount), one section per supplier and currency. Never give these to customers.</p>';
        $options = '<option value="0">All suppliers</option>';
        foreach (class_exists('ISPAG_Standard_Article_Service') ? ISPAG_Standard_Article_Service::suppliers() : [] as $sup) {
            $options .= '<option value="' . (int) $sup->Id . '">' . esc_html($sup->company_name) . '</option>';
        }
        echo '<table class="form-table"><tr><th scope="row"><label for="ispag_pl_supplier">Supplier</label></th><td><select id="ispag_pl_supplier" name="supplier">' . $options . '</select></td></tr>';
        foreach ($kinds as $key => $def) {
            echo '<tr><th scope="row">' . esc_html(str_replace(['price list', 'Insulation', 'On-site welding'], ['purchase price list', 'Insulation', 'On-site welding'], $def[0])) . '</th><td>'
                . '<button type="submit" name="kind" value="purchase_' . esc_attr($key) . '" class="button" style="background:#1f4e79;border-color:#112d4e;color:#fff">Export purchase PDF</button></td></tr>';
        }
        echo '</table></form>';
    }

    // ------------------------------------------------------------------ Requête

    public static function handle() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_REQUEST['_wpnonce'] ?? '', self::ACTION)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $kind = sanitize_key(wp_unslash($_REQUEST['kind'] ?? ''));
        $date = (string) wp_unslash($_REQUEST['date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
            $date = current_time('Y-m-d');
        }
        $purchase = strpos($kind, 'purchase_') === 0;
        $base     = $purchase ? substr($kind, 9) : $kind;
        if (!in_array($base, ['insulation', 'welding'], true)) {
            wp_die(esc_html__('Unknown price list', 'creation-reservoir'), '', ['response' => 400]);
        }
        $mode     = $purchase ? 'purchase' : 'sales';
        $supplier = $purchase ? absint($_REQUEST['supplier'] ?? 0) : 0;

        $pdf = $base === 'insulation' ? self::build_insulation($date, $mode, $supplier) : self::build_welding($date, $mode, $supplier);
        if (!$pdf) {
            wp_die(esc_html__('No standard article with a price valid on this date.', 'creation-reservoir'), '', ['response' => 404]);
        }

        $file = ($purchase ? 'ISPAG-Achats-' : 'ISPAG-Tarifs-') . ($base === 'insulation' ? 'Isolation-' : 'Soudure-') . $date . '.pdf';
        while (ob_get_level()) ob_end_clean();
        nocache_headers();
        $pdf->Output('I', $file);
        exit;
    }

    // ------------------------------------------------------------------ Données

    /**
     * Articles d'un type avec leur prix à la date donnée.
     * Chaque objet : Id, ref_article_ispag, TitreArticle, conception (tableau), price (float|null), valid_from (date|null).
     * Seuls les articles actifs (si la colonne is_active existe) et avec un prix > 0 sont retournés.
     */
    public static function articles($type, $date) {
        global $wpdb;
        $a = $wpdb->prefix . 'achats_articles';
        $h = $wpdb->prefix . 'achats_articles_price_history';

        $active = $wpdb->get_var("SHOW COLUMNS FROM `{$a}` LIKE 'is_active'") ? ' AND a.is_active = 1' : '';
        $sql = "SELECT a.Id, a.ref_article_ispag, a.TitreArticle, a.conception, a.sales_price AS base_price,
                       (SELECT COUNT(*) FROM {$h} hc WHERE hc.article_id = a.Id) AS nb_history,
                       (SELECT hh.sales_price FROM {$h} hh WHERE hh.article_id = a.Id AND hh.valid_from <= %s AND (hh.valid_to IS NULL OR hh.valid_to >= %s)
                         ORDER BY hh.valid_from DESC, hh.Id DESC LIMIT 1) AS price_at,
                       (SELECT hh2.valid_from FROM {$h} hh2 WHERE hh2.article_id = a.Id AND hh2.valid_from <= %s AND (hh2.valid_to IS NULL OR hh2.valid_to >= %s)
                         ORDER BY hh2.valid_from DESC, hh2.Id DESC LIMIT 1) AS valid_from
                FROM {$a} a
                WHERE a.TypeArticle = %d{$active}
                ORDER BY a.Id ASC";
        $rows = (array) $wpdb->get_results($wpdb->prepare($sql, $date, $date, $date, $date, (int) $type));

        $out = [];
        foreach ($rows as $r) {
            // Pas d'historique du tout : prix de la fiche ; historique sans ligne valable à cette date : article omis
            $price = $r->price_at !== null ? (float) $r->price_at : ((int) $r->nb_history === 0 ? (float) $r->base_price : null);
            if ($price === null || $price <= 0) continue;
            $conception = json_decode((string) $r->conception, true);
            $out[] = (object) [
                'Id'         => (int) $r->Id,
                'ref'        => (string) $r->ref_article_ispag,
                'title'      => self::text($r->TitreArticle),
                'conception' => is_array($conception) ? $conception : [],
                'price'      => $price,
                'valid_from' => $r->valid_from,
            ];
        }
        return $out;
    }

    /**
     * Articles d'un type avec leur prix d'ACHAT net à la date donnée : un objet par ligne fournisseur
     * (achats_articles_purchase). Mêmes champs que articles() plus supplier_id, supplier, currency, gross, discount ;
     * price = prix net après remise. Pas d'historique du tout : prix de la ligne fournisseur ; historique sans ligne
     * valable à cette date : ligne omise.
     */
    public static function purchase_articles($type, $date, $supplier = 0) {
        global $wpdb;
        $a  = $wpdb->prefix . 'achats_articles';
        $p  = $wpdb->prefix . 'achats_articles_purchase';
        $h  = $wpdb->prefix . 'achats_articles_purchase_price_history';
        $c  = $wpdb->prefix . 'ispag_companies';

        $active = $wpdb->get_var("SHOW COLUMNS FROM `{$a}` LIKE 'is_active'") ? ' AND a.is_active = 1' : '';
        $params = [$date, $date, (int) $type];
        $by_sup = '';
        if ($supplier) {
            $by_sup   = ' AND p.supplier_id = %d';
            $params[] = (int) $supplier;
        }
        $sql = "SELECT a.Id, a.ref_article_ispag, a.TitreArticle, a.conception, p.Id AS purchase_id, p.supplier_id,
                       p.purchase_price AS base_price, p.discount AS base_discount, p.currency AS base_currency, c.company_name,
                       (SELECT COUNT(*) FROM {$h} hc WHERE hc.purchase_id = p.Id) AS nb_history,
                       h.purchase_price AS price_at, h.discount AS discount_at, h.currency AS currency_at, h.valid_from AS valid_from
                FROM {$a} a
                JOIN {$p} p ON p.article_id = a.Id
                LEFT JOIN {$c} c ON c.Id = p.supplier_id
                LEFT JOIN {$h} h ON h.Id = (SELECT hh.Id FROM {$h} hh WHERE hh.purchase_id = p.Id AND hh.valid_from <= %s AND (hh.valid_to IS NULL OR hh.valid_to >= %s)
                                            ORDER BY hh.valid_from DESC, hh.Id DESC LIMIT 1)
                WHERE a.TypeArticle = %d{$active}{$by_sup}
                ORDER BY a.Id ASC, p.Id ASC";
        $rows = (array) $wpdb->get_results($wpdb->prepare($sql, $params));

        $out = [];
        foreach ($rows as $r) {
            if ($r->price_at !== null) {
                [$gross, $disc, $cur] = [(float) $r->price_at, (float) $r->discount_at, (string) $r->currency_at];
            } elseif ((int) $r->nb_history === 0) {
                [$gross, $disc, $cur] = [(float) $r->base_price, (float) $r->base_discount, (string) $r->base_currency];
            } else {
                continue;
            }
            $net = $gross * (1 - $disc / 100);
            if ($net <= 0) continue;
            $conception = json_decode((string) $r->conception, true);
            $out[] = (object) [
                'Id'          => (int) $r->Id,
                'ref'         => (string) $r->ref_article_ispag,
                'title'       => self::text($r->TitreArticle),
                'conception'  => is_array($conception) ? $conception : [],
                'price'       => round($net, 2),
                'gross'       => $gross,
                'discount'    => $disc,
                'currency'    => $cur !== '' ? $cur : self::currency(),
                'supplier_id' => (int) $r->supplier_id,
                'supplier'    => (string) ($r->company_name ?: ('#' . (int) $r->supplier_id)),
                'valid_from'  => $r->valid_from,
            ];
        }
        return $out;
    }

    /**
     * Répartit les articles en sections : ventes = une seule ; achats = une par fournisseur et par devise.
     * @return array[] [['label' => 'Fournisseur', 'currency' => 'EUR', 'items' => [...]], …]
     */
    private static function buckets(array $items, $mode) {
        if ($mode !== 'purchase') {
            return [['label' => '', 'currency' => self::currency(), 'items' => $items]];
        }
        $b = [];
        foreach ($items as $it) {
            $k = $it->supplier_id . '|' . $it->currency;
            $b[$k]['label']    = $it->supplier;
            $b[$k]['currency'] = $it->currency;
            $b[$k]['items'][]  = $it;
        }
        uasort($b, function ($x, $y) { return strcasecmp($x['label'], $y['label']) ?: strcmp($x['currency'], $y['currency']); });
        return array_values($b);
    }

    /** Texte d'article lisible : entités HTML décodées, antislashs d'apostrophes retirés. */
    public static function text($s) {
        // Seules les vraies balises HTML sont retirées : un libellé « hauteur <2500mm » ne doit pas être tronqué au « < »
        $s = preg_replace('#</?[a-z][^>]*>#i', ' ', (string) $s);
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(str_replace("\\'", "'", $s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public static function money($v) {
        return number_format((float) $v, 2, '.', ' ');
    }

    private static function currency() {
        return (string) (get_option('wpcb_currency') ?: 'CHF');
    }

    private static function fr_date($date) {
        return date('d.m.Y', strtotime($date));
    }

    private static function subtitle($date, array $items, $mode = 'sales') {
        $from = array_filter(array_map(function ($i) { return $i->valid_from; }, $items));
        $txt  = ($mode === 'purchase' ? 'Prix d\'achat nets ISPAG en vigueur au ' : 'Prix de vente ISPAG en vigueur au ') . self::fr_date($date) . ' - hors TVA';
        return $from ? $txt . ' (dernière mise à jour des tarifs : ' . self::fr_date(max($from)) . ')' : $txt;
    }

    /** Titre et sous-titre d'une section : en achat, le fournisseur et la devise sont rappelés (prix nets après remise). */
    private static function section_texts($title, $text, $mode, $bucket) {
        if ($mode !== 'purchase') return [$title, $text . ' Prix en ' . $bucket['currency'] . ', hors TVA.'];
        return [$bucket['label'] . ' - ' . $title, $text . ' Prix d\'achat NETS (remise fournisseur déduite) en ' . $bucket['currency'] . ', hors TVA.'];
    }

    // ------------------------------------------------------------------ Isolations

    /** Libellés des listes de conception (achats_tank_conception : Id => Value), chargés une fois. */
    private static function conception_labels() {
        static $labels = null;
        if ($labels === null) {
            global $wpdb;
            $labels = [];
            $t = $wpdb->prefix . 'achats_tank_conception';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
                foreach ((array) $wpdb->get_results("SELECT Id, Value FROM {$t}") as $r) {
                    $labels[(int) $r->Id] = self::text($r->Value);
                }
            }
        }
        return $labels;
    }

    /**
     * Épaisseur d'isolant en mm. Source : la fiche article (insulationThickness -> libellé « 130mm »).
     * Repli : le libellé de l'article, en ignorant les « mm » de la hauteur de cuve (« hauteur <2500mm »).
     */
    private static function insulation_thickness(array $ins, $title) {
        $labels = self::conception_labels();
        $lab = $labels[(int) ($ins['insulationThickness'] ?? 0)] ?? '';
        if ($lab !== '' && preg_match('/(\d+)\s*(?:mm)?/i', $lab, $m)) return (int) $m[1];
        $clean = preg_replace('/(?:hauteur|h\.?|inf\.?|sup\.?)\s*[<>:]?\s*\d+\s*mm/iu', ' ', $title);
        return preg_match('/(\d+)\s*mm/i', $clean, $m) ? (int) $m[1] : 0;
    }

    /** Nom de l'isolant (« Laine minérale », « Armaflex »…). « Laine de roche » est imprimé « Laine minérale » (terme unique, Cyril 14.12.2026) : mots-clés du libellé, sinon liste de conception. */
    private static function insulant_label(array $ins, $title) {
        if (preg_match('/laine\s+(?:de\s+roche|min[ée]rale)/iu', $title)) return 'Laine minérale';
        if (preg_match('/armaflex/iu', $title)) return 'Armaflex';
        if (preg_match('/^Isolation\s+(.+?)\s+\d+\s*mm/iu', $title, $m)) return ucfirst(trim(explode('/', $m[1])[0]));
        $labels = self::conception_labels();
        $lab = $labels[(int) ($ins['insulationType'] ?? 0)] ?? '';
        return $lab !== '' ? ucfirst(__($lab, 'creation-reservoir')) : 'Isolation';
    }


    private static function build_insulation($date, $mode = 'sales', $supplier = 0) {
        $all = $mode === 'purchase' ? self::purchase_articles(self::TYPE_INSUL, $date, $supplier) : self::articles(self::TYPE_INSUL, $date);
        if (!$all) return null;

        $pdf = new ISPAG_Price_List_PDF('L', $mode);
        $pdf->begin($mode === 'purchase' ? 'Prix d\'achat isolation' : 'Tarifs isolation', self::subtitle($date, $all, $mode));
        $n = 0;
        foreach (self::buckets($all, $mode) as $bucket) {
            $n += self::insulation_sections($pdf, $bucket['items'], $mode, $bucket);
        }
        if (!$n) return null;
        // Options et conditions commerciales : uniquement sur la liste de vente
        if ($mode !== 'purchase') self::insulation_footer($pdf, $date);
        return $pdf;
    }

    /** Une page par isolant pour un lot d'articles ; retourne le nombre de pages-tableaux écrites. */
    private static function insulation_sections(ISPAG_Price_List_PDF $pdf, array $items, $mode, array $bucket) {
        // Regroupement par type d'isolant, puis dédoublonnage : épaisseur × hauteur × litres (l'article le plus récent l'emporte)
        $groups = [];
        foreach ($items as $it) {
            $ins = $it->conception['insulation'] ?? null;
            if (!is_array($ins) || empty($ins['tankVolum']) || empty($ins['insulationType'])) continue;
            $mm = self::insulation_thickness($ins, $it->title);
            if ($mm <= 0) continue;
            $name = self::insulant_label($ins, $it->title);
            $g = (int) $ins['insulationType'];
            $groups[$g]['names'][$name] = ($groups[$g]['names'][$name] ?? 0) + 1;
            $groups[$g]['limit'] = (int) ($ins['tankHeightLimit'] ?? 2500) ?: 2500;
            $groups[$g]['items'][] = [
                'id'    => $it->Id, 'cover' => (string) ($ins['insulationCover'] ?? ''),
                'mm'    => $mm, 'over' => ($ins['tankHeight'] ?? '') === 'over',
                'litre' => (int) $ins['tankVolum'], 'price' => $it->price,
            ];
        }
        if (!$groups) return 0;

        ksort($groups);
        $prod = []; // [isolant => ['label' => ..., 'thick' => [mm => true]]]
        $cells = [];
        $limit = 2500;
        foreach ($groups as $gid => $g) {
            // Recouvrements minoritaires (autre manteau) ignorés : on garde la finition la plus répandue
            $covers = array_count_values(array_column($g['items'], 'cover'));
            arsort($covers);
            $cover = (string) key($covers);
            arsort($g['names']);
            $prod[$gid] = ['label' => (string) key($g['names']), 'thick' => []];
            $limit = $g['limit'];
            usort($g['items'], function ($x, $y) { return $x['id'] <=> $y['id']; });
            foreach ($g['items'] as $i) {
                if ($i['cover'] !== $cover) continue;
                $cells[$gid][$i['litre']][$i['over'] ? 1 : 0][$i['mm']] = $i['price'];
                $prod[$gid]['thick'][$i['mm']] = true;
            }
            ksort($prod[$gid]['thick']);
        }

        $hdr = [0 => 'Hauteur < ' . $limit . ' mm', 1 => 'Hauteur ' . ($limit + 1) . ' à ' . self::INSUL_MAX_HEIGHT . ' mm'];

        // Un tableau (une page) par isolant : litres en lignes ; colonnes = hauteur de cuve > épaisseur
        $pages = 0;
        foreach ($prod as $gid => $p) {
            if (empty($cells[$gid])) continue;
            $heads = $top = $rows = [];
            foreach ($hdr as $label) {
                $top[] = ['label' => $label, 'span' => count($p['thick'])];
                foreach (array_keys($p['thick']) as $mm) $heads[] = $mm . ' mm';
            }
            foreach (array_keys($cells[$gid]) as $l) {
                $line = [];
                foreach ([0, 1] as $over) {
                    foreach (array_keys($p['thick']) as $mm) $line[] = $cells[$gid][$l][$over][$mm] ?? null;
                }
                $rows[] = ['label' => number_format($l, 0, '.', ' '), 'cells' => $line, 'n' => $l];
            }
            usort($rows, function ($x, $y) { return $x['n'] <=> $y['n']; });
            [$title, $text] = self::section_texts(
                'Isolation ' . $p['label'],
                'Isolation sous manteau Aluman, pour cuve de hauteur maximum ' . number_format(self::INSUL_MAX_HEIGHT / 1000, 1) . ' m. Hauteur hors virole, volume de la cuve en litres.',
                $mode, $bucket
            );
            $pdf->section($title, $text);
            $pdf->price_table($top, $heads, $rows, 'Litres', [], 4.9);
            $pages++;
        }
        return $pages;
    }

    private static function insulation_footer(ISPAG_Price_List_PDF $pdf, $date) {
        $lines = [];
        foreach (self::articles(self::TYPE_OPTION, $date) as $o) {
            $title = preg_replace('/^Plus[- ]value pour\s+/iu', '', $o->title);
            $lines[] = [ucfirst(trim(preg_replace('/\s*\(\d+\s*%\)\s*$/', '', $title))), self::currency() . ' ' . self::money($o->price)];
        }
        // Plus-values en pourcentage : articles à 0.00 dont le libellé porte le taux
        global $wpdb;
        $pct = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT TitreArticle FROM {$wpdb->prefix}achats_articles WHERE TypeArticle = %d AND sales_price = 0 ORDER BY Id",
            self::TYPE_OPTION
        ));
        foreach ($pct as $p) {
            $t = self::text($p->TitreArticle);
            if (preg_match('/\((\d+\s*%)\)\s*$/', $t, $m)) {
                $lines[] = [ucfirst(trim(preg_replace('/^Plus[- ]value pour\s+/iu', 'Plus-value : ', preg_replace('/\s*\(\d+\s*%\)\s*$/', '', $t)))), '+ ' . str_replace(' ', '', $m[1])];
            }
        }
        $pdf->key_value_box('Options et plus-values', $lines);
        $pdf->bullets('Conditions', apply_filters('ispag_price_list_insulation_conditions', [
            'Prix rendu-posé sur place, dans toute la Suisse, sur réservoir non raccordé (plus-value si déjà raccordé : +10 %).',
            'Injection de la virole en mousse PU et caissons pour pieds : selon liste de prix.',
            'Prix valable jusqu\'à une hauteur totale de ' . number_format(self::INSUL_MAX_HEIGHT / 1000, 1) . ' m maximum.',
            'Déplacement à vide : 1 monteur CHF 2.-/km, 2 monteurs CHF 3.-/km.',
            'Délai d\'intervention : 10 jours ouvrables sur appel.',
            'Prix bruts HT, TVA en sus. Offre valable jusqu\'à nouvel avis.',
        ], $date));
    }

    // ------------------------------------------------------------------ Soudures

    private static function build_welding($date, $mode = 'sales', $supplier = 0) {
        $all = $mode === 'purchase' ? self::purchase_articles(self::TYPE_WELD, $date, $supplier) : self::articles(self::TYPE_WELD, $date);
        if (!$all) return null;

        $pdf = new ISPAG_Price_List_PDF('L', $mode);
        $pdf->begin($mode === 'purchase' ? 'Prix d\'achat soudure sur place' : 'Tarifs soudure sur place', self::subtitle($date, $all, $mode));
        $n = 0;
        foreach (self::buckets($all, $mode) as $bucket) {
            $n += self::welding_sections($pdf, $bucket['items'], $mode, $bucket) ? 1 : 0;
        }
        if (!$n) return null;
        if ($mode !== 'purchase') {
            $pdf->bullets('Conditions', apply_filters('ispag_price_list_welding_conditions', [
                'Tarifs par cuve, dans un rayon de 80 km autour de Genève - Lausanne.',
                'Prix bruts HT, TVA en sus. Offre valable jusqu\'à nouvel avis.',
            ], $date));
        }
        return $pdf;
    }

    /** Tableau diamètre × matière × soudures pour un lot d'articles ; false si rien à afficher. */
    private static function welding_sections(ISPAG_Price_List_PDF $pdf, array $items, $mode, array $bucket) {
        $price = $mat_label = $mat_id = [];
        $diam_seen = $welds_seen = [];
        usort($items, function ($x, $y) { return $x->Id <=> $y->Id; }); // le plus récent écrase l'ancien
        foreach ($items as $it) {
            $w = $it->conception['welding'] ?? null;
            if (!is_array($w) || empty($w['tank_diameter']) || empty($w['tank_material'])) continue;
            // Nombre de soudures = morceaux - 1 (libellé « livrée en N morceaux ») ; sinon valeur de la fiche
            $welds = preg_match('/en\s+(\d+)\s+morceaux/iu', $it->title, $m) ? (int) $m[1] - 1 : (int) ($w['nb_welding'] ?? 0);
            if ($welds < 1) continue;
            $mat = (int) $w['tank_material'];
            $d   = (int) $w['tank_diameter'];
            $price[$d][$mat][$welds] = $it->price;
            $diam_seen[$d] = true;
            $welds_seen[$welds] = true;
            if (preg_match('/cuve\s+(.+?)\s+de\s+di/iu', $it->title, $mm)) $mat_label[$mat] = $mm[1];
            $mat_id[$mat] = true;
        }
        if (!$price) return false;
        ksort($diam_seen);
        ksort($welds_seen);
        ksort($mat_id);

        $groups = $heads = $rows = [];
        foreach (array_keys($mat_id) as $mat) {
            $groups[] = ['label' => $mat_label[$mat] ?? ('Matière ' . $mat), 'span' => count($welds_seen)];
            foreach (array_keys($welds_seen) as $n) $heads[] = $n . ($n > 1 ? ' soudures' : ' soudure');
        }
        foreach (array_keys($diam_seen) as $d) {
            $line = [];
            foreach (array_keys($mat_id) as $mat) {
                foreach (array_keys($welds_seen) as $n) $line[] = $price[$d][$mat][$n] ?? null;
            }
            if (count(array_filter($line, function ($v) { return $v !== null; })) === 0) continue;
            $rows[] = ['label' => number_format($d, 0, '.', ' '), 'cells' => $line];
        }

        [$title, $text] = self::section_texts(
            'Soudure sur place des réservoirs ISPAG',
            'Tarif par cuve selon le nombre de soudures, dans un rayon de 80 km autour de Genève - Lausanne. Diamètre en mm.',
            $mode, $bucket
        );
        $pdf->section($title, $text);
        $pdf->price_table($groups, $heads, $rows, 'Diamètre');
        return true;
    }
}
