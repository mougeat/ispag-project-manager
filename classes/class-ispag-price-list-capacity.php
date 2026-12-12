<?php
defined('ABSPATH') || exit;

/**
 * Tableau des capacités d'un type d'article sans article standard (réservoirs sur mesure) : grille diamètre Ø (lignes) × hauteur de virole Hv
 * (colonnes), avec le volume [l] et la hauteur totale Ht [mm] dans chaque case. Modifiable en ligne (page « Price list check ») et imprimé dans
 * le chapitre de son type, à la place du tableau de prix, avec le croquis du type dessous. Aucun prix (décision de Cyril, 12.12.2026).
 *
 * Stockage : option `ispag_pl_capacity` = [type_id => ['hv' => [1250, …], 'rows' => [['d' => 450, 'c' => [[225, 1690], null, …]], …]]].
 * Une case null (ou volume vide) s'imprime « - ». Les nombres sont les mêmes pour toutes les langues ; seuls les libellés sont traduits.
 */
class ISPAG_Price_List_Capacity {

    const OPTION = 'ispag_pl_capacity';
    const ACTION = 'ispag_price_list_capacity_save';
    const EMPTY_ROWS = 5;            // lignes vides proposées sous la grille pour ajouter des diamètres
    const MAX_HV = 12;

    /**
     * Tableau de référence (capacités des réservoirs spéciaux, tarif fournisseur de novembre 2026), recopié par Claude depuis la capture envoyée par
     * Cyril le 12.12.2026. Les hauteurs Ht ont été recoupées avec la grille de prix du configurateur (ispag-tank-builder, price/TML.json).
     * Corrigé : Ø1300 / Hv1800, Ht imprimée « 263 » dans la capture, 2630 ici (Ht = Hv + 830 sur toute la ligne, et 2630 dans la grille de prix).
     * À relire : les volumes ne peuvent pas être recoupés (ex. Ø2000 / Hv1250 = 5800 l, écart plus grand que ses voisins).
     */
    const REFERENCE = [
        'hv' => [1250, 1500, 1800, 2000, 2500, 3000],
        'rows' => [
            [450,  [[225, 1690], [265, 1940], [315, 2240], [345, 2440], [425, 2940], null]],
            [500,  [[285, 1730], [335, 1980], [390, 2280], [430, 2480], [530, 2980], null]],
            [600,  [[410, 1765], [485, 2015], [570, 2315], [625, 2515], [765, 3015], null]],
            [650,  [[490, 1775], [570, 2025], [670, 2325], [740, 2525], [905, 3025], null]],
            [790,  [[735, 1805], [860, 2055], [1005, 2355], [1100, 2555], [1350, 3055], [1595, 3555]]],
            [850,  [[870, 1845], [1010, 2095], [1180, 2395], [1295, 2595], [1580, 3095], [1865, 3595]]],
            [900,  [[975, 1855], [1135, 2105], [1325, 2405], [1450, 2605], [1770, 3105], [2090, 3605]]],
            [950,  [[1110, 1935], [1290, 2185], [1500, 2485], [1645, 2685], [2000, 3185], [2350, 3685]]],
            [1000, [[1260, 1965], [1455, 2215], [1690, 2515], [1845, 2715], [2240, 3215], [2630, 3715]]],
            [1100, [[1530, 1985], [1775, 2235], [2060, 2535], [2250, 2735], [2725, 3235], [3200, 3735]]],
            [1200, [[1875, 2045], [2165, 2295], [2500, 2595], [2725, 2795], [3290, 3295], [3860, 3795]]],
            [1250, [[2040, 2045], [2350, 2295], [2720, 2595], [2965, 2795], [3575, 3295], [4190, 3795]]],
            [1300, [[2235, 2080], [2570, 2330], [2970, 2630], [3235, 2830], [3900, 3330], [4560, 3830]]],
            [1400, [[2665, 2170], [3050, 2420], [3515, 2720], [3825, 2920], [4595, 3420], [5360, 3920]]],
            [1500, [[3070, 2180], [3520, 2430], [4045, 2730], [4400, 2930], [5285, 3430], [6165, 3930]]],
            [1600, [[3548, 2205], [4055, 2455], [4660, 2755], [5060, 2955], [6060, 3455], [7065, 3955]]],
            [1700, [[3978, 2245], [4545, 2495], [5225, 2795], [5680, 2995], [6815, 3495], [7950, 3995]]],
            [1800, [[4520, 2255], [5165, 2505], [5925, 2805], [6435, 3005], [7710, 3505], [8980, 4005]]],
            [2000, [[5800, 2435], [6655, 2685], [7595, 2985], [8225, 3185], [9795, 3685], [11360, 4185]]],
            [2200, [[7140, 2455], [8089, 2705], [9229, 3005], [9989, 3205], [11889, 3705], [13788, 4205]]],
            [2300, [[7990, 2495], [9029, 2745], [10275, 3045], [11105, 3245], [13182, 3745], [15258, 4245]]],
            [2400, [[8718, 2535], [9848, 2785], [11205, 3085], [12109, 3285], [14370, 3785], [16631, 4285]]],
            [2500, [[9673, 2565], [10900, 2815], [12370, 3115], [13350, 3315], [15805, 3815], [18260, 4315]]],
        ],
    ];

    public static function init() {
        add_action('admin_post_' . self::ACTION, [self::class, 'handle_save']);
    }

    // ------------------------------------------------------------------ Données (logique pure, testable sans WordPress)

    /** Tableau de référence au format enregistré. */
    public static function reference() {
        $rows = [];
        foreach (self::REFERENCE['rows'] as [$d, $cells]) $rows[] = ['d' => $d, 'c' => $cells];
        return ['hv' => self::REFERENCE['hv'], 'rows' => $rows];
    }

    /** Entier positif lu dans une saisie (« 1'250 », « 1 250 », « 1250 mm ») ; 0 si vide ou illisible. */
    public static function int_of($v) {
        $s = preg_replace('/[^0-9]/', '', (string) $v);
        return $s === '' ? 0 : (int) $s;
    }

    /** Hauteurs Hv saisies (« 1250, 1500; 1800 ») : entiers positifs, sans doublon, dans l'ordre croissant, au plus MAX_HV. */
    public static function parse_hv($text) {
        $out = [];
        foreach (preg_split('/[\s,;\/]+/', (string) $text) as $p) {
            $n = self::int_of($p);
            if ($n > 0) $out[$n] = $n;
        }
        ksort($out);
        return array_slice(array_values($out), 0, self::MAX_HV);
    }

    /**
     * Grille propre à partir du formulaire : $hv = hauteurs (déjà triées), $rows = [['d' => '450', 'v' => [i => '225'], 'h' => [i => '1690']], …].
     * Ligne sans diamètre : retirée. Case sans volume : null. Diamètres en double : la dernière ligne gagne. Lignes triées par diamètre.
     * $old_hv : hauteurs des colonnes affichées dans le formulaire (si la liste Hv a changé, les cases suivent leur hauteur, pas leur position).
     */
    public static function sanitize(array $hv, array $rows, array $old_hv = []) {
        $old_hv = $old_hv ?: $hv;
        $by_d = [];
        foreach ($rows as $r) {
            if (!is_array($r)) continue;
            $d = self::int_of($r['d'] ?? '');
            if ($d <= 0) continue;
            $by_h = [];
            foreach ($old_hv as $i => $h) {
                $v  = self::int_of($r['v'][$i] ?? '');
                $ht = self::int_of($r['h'][$i] ?? '');
                $by_h[(int) $h] = $v > 0 ? [$v, $ht] : null;
            }
            $cells = [];
            foreach ($hv as $h) $cells[] = $by_h[(int) $h] ?? null;
            $by_d[$d] = $cells;
        }
        ksort($by_d);
        $out = [];
        foreach ($by_d as $d => $cells) $out[] = ['d' => $d, 'c' => $cells];
        return ['hv' => array_values(array_map('intval', $hv)), 'rows' => $out];
    }

    /** Une grille a-t-elle au moins une case remplie ? */
    public static function has_data($grid) {
        if (!is_array($grid) || empty($grid['hv']) || empty($grid['rows'])) return false;
        foreach ($grid['rows'] as $r) foreach ((array) ($r['c'] ?? []) as $c) if (is_array($c) && (int) ($c[0] ?? 0) > 0) return true;
        return false;
    }

    /** Volumes extrêmes de la grille : [min, max], ou [] si vide (plage de volumes à droite du titre du chapitre). */
    public static function volume_bounds($grid) {
        $vols = [];
        foreach ((array) ($grid['rows'] ?? []) as $r) foreach ((array) ($r['c'] ?? []) as $c) if (is_array($c) && (int) ($c[0] ?? 0) > 0) $vols[] = (int) $c[0];
        return $vols ? [min($vols), max($vols)] : [];
    }

    // ------------------------------------------------------------------ Stockage

    public static function all() {
        $all = get_option(self::OPTION, []);
        return is_array($all) ? $all : [];
    }

    /** Grille du type, ou null s'il n'en a pas (ou si elle est vide). */
    public static function for_type($type_id) {
        $all = self::all();
        $g = $all[(int) $type_id] ?? null;
        return self::has_data($g) ? $g : null;
    }

    // ------------------------------------------------------------------ Page d'administration

    /** Types d'article (Id => nom), types de la liste de prix d'abord. */
    private static function types() {
        global $wpdb;
        $t = $wpdb->prefix . 'achats_type_prestations';
        $in = ISPAG_Reference_Tables::has_type_price_list() ? 'in_price_list' : '0';
        $out = [];
        foreach ((array) $wpdb->get_results("SELECT Id, type, {$in} AS pl FROM `{$t}` ORDER BY {$in} DESC, sort ASC, Id ASC") as $r) {
            $out[(int) $r->Id] = (string) $r->type . ((int) $r->pl ? '' : ' ' . __('(not in the price list)', 'creation-reservoir'));
        }
        return $out;
    }

    public static function render() {
        $types = self::types();
        $all   = self::all();
        $tid   = isset($_GET['cap_type']) ? (int) $_GET['cap_type'] : 0;
        if (!isset($types[$tid])) {
            $tid = 0;
            foreach (array_keys($all) as $k) if (isset($types[(int) $k]) && self::has_data($all[$k])) { $tid = (int) $k; break; }
            if (!$tid && $types) $tid = (int) array_key_first($types);
        }
        $grid = $all[$tid] ?? ['hv' => [], 'rows' => []];
        $hv   = array_values(array_map('intval', (array) ($grid['hv'] ?? [])));
        $saved = isset($_GET['cap_saved']);

        echo '<details style="margin:12px 0"' . (($saved || isset($_GET['cap_type'])) ? ' open' : '') . '><summary style="cursor:pointer;font-weight:600">'
            . esc_html__('Capacity table (custom tanks, no price)', 'creation-reservoir') . '</summary>';
        echo '<p class="description" style="max-width:900px">' . esc_html__('Grid of diameters Ø (rows) × shell heights Hv (columns), with the volume [l] and the total height Ht [mm] in each cell. It is printed in the chapter of the chosen article type, instead of a price table, with the sketch of the type below. Check « Include in price list » on that type. A cell without a volume is printed « - ». The numbers are the same in every language.', 'creation-reservoir') . '</p>';
        if ($saved) echo '<div class="notice notice-success inline"><p>' . esc_html__('Capacity table saved.', 'creation-reservoir') . '</p></div>';
        if (!$types) { echo '<p>' . esc_html__('No article type found.', 'creation-reservoir') . '</p></details>'; return; }

        // Choix du type : rechargement de la page sur ce type
        echo '<form method="get" style="margin:8px 0"><input type="hidden" name="page" value="' . esc_attr(ISPAG_Price_List_Check::PAGE) . '">';
        echo '<label>' . esc_html__('Article type', 'creation-reservoir') . ' <select name="cap_type" onchange="this.form.submit()">';
        foreach ($types as $id => $name) {
            $mark = self::has_data($all[$id] ?? null) ? ' ✓' : '';
            echo '<option value="' . (int) $id . '"' . selected($tid, $id, false) . '>' . esc_html($name . $mark) . '</option>';
        }
        echo '</select></label> <noscript><button class="button">' . esc_html__('Show', 'creation-reservoir') . '</button></noscript></form>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION);
        echo '<input type="hidden" name="type_id" value="' . (int) $tid . '">';
        echo '<input type="hidden" name="old_hv" value="' . esc_attr(implode(',', $hv)) . '">';
        echo '<p><label>' . esc_html__('Shell heights Hv [mm], separated by commas', 'creation-reservoir') . ' <input type="text" class="regular-text" name="hv" value="' . esc_attr(implode(', ', $hv)) . '" placeholder="1250, 1500, 1800, 2000, 2500, 3000"></label> '
            . '<span class="description">' . esc_html__('Change the list and save to add or remove a column; the cells keep their height.', 'creation-reservoir') . '</span></p>';

        if ($hv) {
            echo '<div style="overflow-x:auto"><table class="widefat striped ispag-cap" style="width:auto"><thead><tr><th rowspan="2">Ø [mm]</th>';
            foreach ($hv as $h) echo '<th colspan="2" style="text-align:center">Hv ' . (int) $h . '</th>';
            echo '</tr><tr>';
            foreach ($hv as $h) echo '<th style="text-align:center">V [l]</th><th style="text-align:center">Ht [mm]</th>';
            echo '</tr></thead><tbody>';
            $rows = (array) ($grid['rows'] ?? []);
            for ($k = 0; $k < self::EMPTY_ROWS; $k++) $rows[] = ['d' => '', 'c' => []];
            $in = function ($name, $val) {
                return '<input type="text" inputmode="numeric" style="width:62px;text-align:right" name="' . esc_attr($name) . '" value="' . esc_attr($val) . '">';
            };
            foreach ($rows as $i => $r) {
                echo '<tr><td>' . $in('rows[' . $i . '][d]', (string) ($r['d'] ?? '')) . '</td>';
                foreach ($hv as $j => $h) {
                    $c = $r['c'][$j] ?? null;
                    echo '<td>' . $in('rows[' . $i . '][v][' . $j . ']', is_array($c) ? (string) (int) $c[0] : '') . '</td>';
                    echo '<td>' . $in('rows[' . $i . '][h][' . $j . ']', (is_array($c) && (int) ($c[1] ?? 0) > 0) ? (string) (int) $c[1] : '') . '</td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table></div>';
            echo '<p class="description">' . esc_html__('Empty rows at the bottom: type a diameter to add it (rows are sorted by diameter when saving). Empty the diameter to remove a row.', 'creation-reservoir') . '</p>';
        } else {
            echo '<p>' . esc_html__('No column yet: enter the shell heights and save, or load the reference table.', 'creation-reservoir') . '</p>';
        }
        echo '<p><label><input type="checkbox" name="load_reference" value="1"> ' . esc_html__('Replace with the reference table (supplier capacity table, November 2026, to be checked)', 'creation-reservoir') . '</label>';
        if (self::has_data($grid)) echo ' &nbsp; <label style="color:#b32d2e"><input type="checkbox" name="delete" value="1"> ' . esc_html__('Delete the table of this type', 'creation-reservoir') . '</label>';
        echo '</p><p><button class="button button-primary">' . esc_html__('Save capacity table', 'creation-reservoir') . '</button></p></form></details>';
    }

    public static function handle_save() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['_wpnonce'] ?? '', self::ACTION)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $tid = absint($_POST['type_id'] ?? 0);
        $all = self::all();
        if ($tid > 0) {
            if (!empty($_POST['delete'])) {
                unset($all[$tid]);
            } elseif (!empty($_POST['load_reference'])) {
                $all[$tid] = self::reference();
            } else {
                $hv     = self::parse_hv(wp_unslash((string) ($_POST['hv'] ?? '')));
                $old_hv = array_values(array_filter(array_map('intval', explode(',', (string) ($_POST['old_hv'] ?? '')))));
                $rows   = isset($_POST['rows']) && is_array($_POST['rows']) ? wp_unslash($_POST['rows']) : [];
                $all[$tid] = self::sanitize($hv, $rows, $old_hv);
            }
            update_option(self::OPTION, $all, false);
        }
        wp_safe_redirect(add_query_arg(['page' => ISPAG_Price_List_Check::PAGE, 'cap_type' => $tid, 'cap_saved' => 1], admin_url('admin.php')));
        exit;
    }
}
