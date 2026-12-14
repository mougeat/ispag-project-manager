<?php
defined('ABSPATH') || exit;

/**
 * Contrôle de la liste de prix (ISPAG Settings → Imports & tools → Price list check) : aperçu, par matériau puis par type d'article,
 * de ce que contiendra la liste de prix, avec les avertissements (prix absent ou à 0, volume absent, description manquante) et un export CSV.
 * Aucun PDF : c'est l'étape de vérification des données avant la mise en page.
 *
 * Quels types ? Ceux de ISPAG_Reference_Tables::price_list_type_ids() (case « Include in price list » cochée ET « Selectable by all users » cochée).
 * Quels articles ? Les articles actifs de ces types. Quel prix ? Le prix de vente de l'historique valable à la date choisie ; un article sans
 * aucun historique garde le prix de la fiche (même règle que ISPAG_Price_List_Export). Un article sans prix valable est AFFICHÉ avec un avertissement
 * (l'export PDF des isolations / soudures, lui, l'omet).
 *
 * Le champ « conception » n'est jamais imprimé en entier : seules les clés de ISPAG_Price_List_Check::KEYS sont lues (jamais la marque, le pays
 * d'origine ni le code douanier).
 *
 * Droit requis : manage_options.
 */
class ISPAG_Price_List_Check {

    const PAGE   = 'ispag-price-list-check';
    const ACTION = 'ispag_price_list_check_csv';
    const ACTION_PDF = 'ispag_price_list_check_pdf';
    const ACTION_FIXED = 'ispag_price_list_fixed_save';

    /** Clés de conception lisibles (liste blanche) : clé => libellé de colonne. */
    const KEYS = [
        'nominal_volume_l'    => 'Volume [l]',
        'erp_class'           => 'ErP class',
        'exchanger_upper_m2'  => 'Exchange surface, upper [m²]',
        'exchanger_lower_m2'  => 'Exchange surface, lower [m²]',
        'max_pressure_bar'    => 'Pressure [bar]',
        'power_kw'            => 'Power [kW]',
        'immersion_length_mm' => 'Immersion [mm]',
    ];

    public static function init() {
        add_action('admin_menu', [self::class, 'admin_menu'], 20);
        add_action('admin_post_' . self::ACTION, [self::class, 'handle_csv']);
        add_action('admin_post_' . self::ACTION_PDF, [self::class, 'handle_pdf']);
        add_action('admin_post_' . self::ACTION_FIXED, [self::class, 'handle_fixed_save']);
        ISPAG_Price_List_Built_Pages::init();
        ISPAG_Price_List_Capacity::init();
        ISPAG_Price_List_Chapter_Pages::init();
    }

    public static function admin_menu() {
        $title = __('Price list check', 'creation-reservoir');
        add_submenu_page(ISPAG_Settings::PAGE, $title, $title, 'manage_options', self::PAGE, [self::class, 'render']);
    }

    // ------------------------------------------------------------------ Logique pure (sans base de données : testable seule)

    /** Nombre à afficher : au moins une décimale (« 6.0 », « 2.4 », « 0.85 ») ; null / non numérique : ''. */
    public static function num($v) {
        if ($v === null || $v === '' || !is_numeric($v)) return '';
        $s = (string) (float) $v;
        return strpos($s, '.') === false ? $s . '.0' : $s;
    }

    /** Volume : entier si possible (« 200 »). */
    public static function whole($v) {
        if ($v === null || $v === '' || !is_numeric($v)) return '';
        $f = (float) $v;
        return $f == floor($f) ? (string) (int) $f : (string) $f;
    }

    /** Volume en litres arrondi à l'entier (« 754.9 » → « 755 ») : la liste de prix n'affiche pas de décimales de volume. '' si absent. */
    public static function litres($v) {
        if ($v === null || $v === '' || !is_numeric($v)) return '';
        return (string) (int) round((float) $v);
    }

    /** Prix : sans décimales s'il est entier (« 3'431 »), sinon 2 décimales : aucun arrondi caché. '' si absent. */
    public static function price($p) {
        if ($p === null) return '';
        $f = (float) $p;
        return $f == floor($f) ? number_format($f, 0, '.', "'") : number_format($f, 2, '.', "'");
    }

    /** Prix du PDF : « 1'111.- » sans décimale, « 1'111.11 » avec ; ne renvoie rien d'arrondi. null : ''. */
    public static function price_ch($p) {
        if ($p === null || $p === '' || !is_numeric($p)) return '';
        $f = round((float) $p, 2);
        return $f == floor($f) ? number_format($f, 0, '.', "'") . '.-' : number_format($f, 2, '.', "'");
    }

    /**
     * Ordre d'affichage des raccords dans le tableau des données techniques. Seules ces clés sont lues dans l'ancien objet `connections` ;
     * les piquages détaillés (`ports`) sont tous lus (et remplacent alors `connections` en entier), une fonction hors de cette liste s'affiche après.
     */
    const CONNECTION_KEYS = [
        'cold_water_in_u_hot_out', 'cold_water_in', 'hot_water_out', 'hp_exchanger', 'hp_and_solar_exchangers', 'primary_exchanger', 'upper_exchanger', 'lower_solar_exchanger', 'exchangers',
        'recirculation', 'drain', 'anode', 'sensor', 'thermometer', 'electric_heater', 'service', 'heating_and_service', 'system_in_out', 'vent_safety',
        'control_instruments', 'service_electric_heater',
    ];

    /** « 1"¼ » (saisie en base) -> « 1¼" » (écriture du V02). */
    public static function inch($v) {
        $v = trim((string) $v);
        return preg_replace('/^(\d+)"([¼½¾])$/u', '$1$2"', $v);
    }

    /**
     * Piquages détaillés d'une conception regroupés par fonction : [fonction => '2 × 3"' | '½"' | '½" + 2 × ¾"'], dans l'ordre de saisie.
     * Une seule pièce : taille seule, sans « 1 × ».
     * Une ligne sans fonction ou sans taille (accessoire, saisie incomplète) est ignorée.
     */
    public static function ports_cells(array $c) {
        $out = [];
        if (!is_array($c['ports'] ?? null)) return $out;
        foreach ($c['ports'] as $p) {
            if (!is_array($p)) continue;
            $fn   = trim((string) ($p['function'] ?? ''));
            $size = self::inch($p['size'] ?? '');
            if ($fn === '' || $size === '') continue;
            $qty = isset($p['qty']) && is_numeric($p['qty']) && (int) $p['qty'] > 0 ? (int) $p['qty'] : 1;   // quantité absente = une pièce
            $out[$fn][$size] = ($out[$fn][$size] ?? 0) + $qty;                                              // même taille saisie deux fois : quantités additionnées
        }
        // « 1 × » n'est pas écrit (place dans les colonnes étroites du PDF) : « ½" », « 2 × 1" », « ½" + 2 × ¾" »
        return array_map(function ($sizes) {
            $parts = [];
            foreach ($sizes as $size => $qty) $parts[] = ($qty > 1 ? $qty . ' × ' : '') . $size;
            return implode(' + ', $parts);
        }, $out);
    }

    /**
     * Données techniques d'un type (une colonne par article, comme la page « Données techniques » du V02).
     * Lit uniquement : série, volume nominal / effectif, pression, surfaces d'échange, ErP, Ø, hauteur, cote de basculement, bride de révision et
     * les raccords listés dans CONNECTION_KEYS. Jamais la marque, le pays d'origine ni le code douanier ; pas de positions de raccords (mm).
     * @return array [['series','vol','v' => ['volume','pressure','exchanger','erp','d_in','d_out','height','tilt','weight','flange','conn' => [clé => '1¼"' ou '2 × 3"']]], …] ; [] si rien de technique
     */
    public static function tech(array $articles) {
        $cols = [];
        $any  = false;
        foreach ($articles as $a) {
            $c     = is_array($a['conception'] ?? null) ? $a['conception'] : [];
            $cells = self::cells($c);
            $conn  = [];
            $ports = self::ports_cells($c);
            // Dès qu'un piquage détaillé existe, l'ancien objet `connections` est ignoré en entier (comme la description de l'article)
            if (!$ports && is_array($c['connections'] ?? null)) {
                foreach (self::CONNECTION_KEYS as $k) {
                    if (isset($c['connections'][$k]) && is_string($c['connections'][$k]) && trim($c['connections'][$k]) !== '') $conn[$k] = self::inch($c['connections'][$k]);
                }
            }
            // Piquages détaillés (`ports`) : « 2 × 3" », plusieurs tailles « ½" + ¾" ». Une pièce ou quantité absente : taille seule.
            foreach (self::CONNECTION_KEYS as $k) {
                if (isset($ports[$k])) $conn[$k] = $ports[$k];
            }
            foreach ($ports as $k => $v) {
                if (!isset($conn[$k])) $conn[$k] = $v;
            }
            $flange = !isset($ports['inspection_flange']) && isset($c['inspection_flange']) && is_string($c['inspection_flange']) ? trim($c['inspection_flange']) : '';   // piquage saisi : il remplace la clé
            $v = [
                'volume'   => self::litres($c['effective_volume_l'] ?? null),
                'pressure' => self::whole($c['max_pressure_bar'] ?? null),
                'exchanger' => $cells['exchanger'],
                'ex_upper' => self::num($c['exchanger_upper_m2'] ?? null),   // séparés : lignes « haut » / « bas » des données techniques
                'ex_lower' => self::num($c['exchanger_lower_m2'] ?? null),
                'erp'      => $cells['erp'],
                'd_in'     => self::whole($c['diameter_mm'] ?? null),
                'd_out'    => self::whole($c['ext_diameter_mm'] ?? null),
                'height'   => self::whole($c['height_mm'] ?? null),
                'tilt'     => self::whole($c['tilt_height_mm'] ?? null),
                // poids à vide : celui des données techniques (weight_kg), sinon le poids de la fiche article (kg)
                'weight'   => self::whole($c['weight_kg'] ?? null) !== '' ? self::whole($c['weight_kg']) : (($a['weight'] ?? 0) > 0 ? self::whole($a['weight']) : ''),
                'flange'   => $flange,
                'conn'     => $conn,
            ];
            if ($v['volume'] !== '' || $v['d_in'] !== '' || $v['d_out'] !== '' || $v['height'] !== '' || $v['tilt'] !== '' || $conn) $any = true;
            $cols[] = ['series' => is_string($c['series'] ?? null) ? trim($c['series']) : '', 'vol' => self::litres($c['nominal_volume_l'] ?? null), 'v' => $v];
        }
        return $any ? self::merge_cold_hot($cols) : [];
    }

    /**
     * Eau froide et eau chaude saisies à part : une seule ligne « Entrée eau froide / sortie ECS » (« 2 × 1¼" ») quand, dans tout le tableau,
     * les deux raccords ont la même taille ; deux lignes partout dès qu'un article a des tailles différentes (Cyril, relecture 14.12.2026, R23).
     */
    public static function merge_cold_hot(array $cols) {
        $seen = false;
        foreach ($cols as $c) {
            $in  = (string) ($c['v']['conn']['cold_water_in'] ?? '');
            $out = (string) ($c['v']['conn']['hot_water_out'] ?? '');
            if ($in === '' && $out === '') continue;
            if ($in === '' || $out === '' || $in !== $out || preg_match('/[×+]/u', $in) || isset($c['v']['conn']['cold_water_in_u_hot_out'])) return $cols;
            $seen = true;
        }
        if (!$seen) return $cols;
        foreach ($cols as $i => $c) {
            $conn = (array) $c['v']['conn'];
            if (!isset($conn['cold_water_in'])) continue;
            $merged = [];
            foreach ($conn as $k => $v) {                       // la ligne fusionnée prend la place de l'eau froide
                if ($k === 'cold_water_in') $merged['cold_water_in_u_hot_out'] = '2 × ' . $v;
                elseif ($k !== 'hot_water_out') $merged[$k] = $v;
            }
            $cols[$i]['v']['conn'] = $merged;
        }
        return $cols;
    }

    /**
     * Colonnes à afficher pour un type d'après ses articles. Une colonne apparaît si au moins un article porte la clé ; « Pressure » seulement si
     * le type contient plusieurs pressions (sinon la valeur est la même sur toutes les lignes).
     * @param array $articles objets / tableaux avec 'conception' (tableau)
     * @return string[] colonnes parmi : volume, erp, exchanger, pressure, power, immersion
     */
    public static function columns_for(array $articles) {
        $has = function ($key) use ($articles) {
            foreach ($articles as $a) {
                $c = is_array($a) ? ($a['conception'] ?? []) : ($a->conception ?? []);
                if (is_array($c) && array_key_exists($key, $c)) return true;
            }
            return false;
        };
        $cols = [];
        if ($has('nominal_volume_l')) $cols[] = 'volume';
        if ($has('erp_class')) $cols[] = 'erp';
        if ($has('exchanger_lower_m2') || $has('exchanger_upper_m2')) $cols[] = 'exchanger';
        $pressures = [];
        foreach ($articles as $a) {
            $c = is_array($a) ? ($a['conception'] ?? []) : ($a->conception ?? []);
            if (is_array($c) && isset($c['max_pressure_bar']) && is_numeric($c['max_pressure_bar'])) $pressures[(string) (float) $c['max_pressure_bar']] = 1;
        }
        if (count($pressures) > 1) $cols[] = 'pressure';
        if ($has('power_kw')) $cols[] = 'power';
        if ($has('immersion_length_mm')) $cols[] = 'immersion';
        return $cols;
    }

    /** Valeurs affichables d'un article pour chaque clé de la liste blanche (chaînes ; '' = absent, « - » = valeur explicitement vide pour la classe ErP). */
    public static function cells(array $c) {
        $erp = '';
        if (array_key_exists('erp_class', $c)) $erp = trim((string) $c['erp_class']) !== '' ? trim((string) $c['erp_class']) : '-';
        $lower = self::num($c['exchanger_lower_m2'] ?? null);
        $upper = self::num($c['exchanger_upper_m2'] ?? null);
        return [
            'volume'    => self::litres($c['nominal_volume_l'] ?? null),
            'erp'       => $erp,
            'upper'     => $upper,
            'lower'     => $lower,
            // Comme le V02 : « haut / bas » avec deux serpentins, une seule valeur avec un
            'exchanger' => $upper !== '' && $lower !== '' ? $upper . ' / ' . $lower : ($lower !== '' ? $lower : $upper),
            'pressure'  => self::whole($c['max_pressure_bar'] ?? null),
            'power'     => self::num($c['power_kw'] ?? null),
            'immersion' => self::whole($c['immersion_length_mm'] ?? null),
        ];
    }

    /**
     * Lignes d'un type : cellules + avertissements.
     * @param array $articles tableaux avec Id, ref, title, conception (tableau), price (float|null), valid_from
     * @return array [['id','ref','title','cells','price','valid_from','warnings'=>[…]], …]
     */
    public static function rows(array $articles, array $columns) {
        $out = [];
        foreach ($articles as $a) {
            $c = is_array($a['conception'] ?? null) ? $a['conception'] : [];
            $cells = self::cells($c);
            $w = [];
            if ($a['price'] === null || (float) $a['price'] <= 0) $w[] = 'No valid price';
            foreach ($columns as $col) {
                if ($col === 'exchanger' && $cells['exchanger'] === '') $w[] = 'Exchange surface missing';
                elseif ($col === 'volume' && $cells['volume'] === '') $w[] = 'Volume missing';
                elseif ($col === 'power' && $cells['power'] === '') $w[] = 'Power missing';
            }
            $out[] = [
                'id' => (int) $a['Id'], 'ref' => (string) $a['ref'], 'short' => self::short_name($c), 'title' => (string) $a['title'], 'cells' => $cells,
                'price' => $a['price'], 'valid_from' => $a['valid_from'] ?? null, 'warnings' => $w,
            ];
        }
        return $out;
    }

    /**
     * Corps de chauffe : lignes par puissance croissante (relecture du 14.12.2026, G5 : « 4, 9, 6 kW » puis « 30, 10, 16… »).
     * Seulement si chaque article a une puissance ; sinon l'ordre de la base (Id) est gardé. Tri stable : à puissance égale, ordre d'origine.
     */
    public static function sort_by_power(array $articles) {
        if (count($articles) < 2) return $articles;
        $kw = [];
        foreach ($articles as $i => $a) {
            $c = is_array($a['conception'] ?? null) ? $a['conception'] : [];
            if (!isset($c['power_kw']) || !is_numeric($c['power_kw'])) return $articles;
            $kw[$i] = (float) $c['power_kw'];
        }
        $keys = array_keys($articles);
        usort($keys, function ($x, $y) use ($kw) { return [$kw[$x], $x] <=> [$kw[$y], $y]; });
        return array_map(function ($k) use ($articles) { return $articles[$k]; }, $keys);
    }

    /** Désignation courte « série + volume nominal » (ex. « ATX 200 »), comme l'en-tête du tableau technique ; '' si la série ou le volume manque. */
    public static function short_name(array $c) {
        $series = is_string($c['series'] ?? null) ? trim($c['series']) : '';
        $vol    = self::litres($c['nominal_volume_l'] ?? null);
        return ($series !== '' && $vol !== '') ? $series . ' ' . $vol : '';
    }

    /** Libellé du groupe de matériau. */
    public static function material_label($m) {
        $labels = ['family' => 'Families (all materials)', 'v4a' => 'Stainless steel (V4A)', 'v2a' => 'Stainless steel (V2A)', 'enamel' => 'Enamel', 's235jr' => 'Carbon steel (S235JR)'];
        return $labels[(string) $m] ?? 'Other materials';
    }

    /** Ordre des groupes : inox, émail, acier, autres. */
    public static function material_rank($m) {
        $rank = ['family' => 0, 'v4a' => 1, 'v2a' => 1, 'enamel' => 2, 's235jr' => 3];
        return $rank[(string) $m] ?? 9;
    }

    // ------------------------------------------------------------------ Données (base de données)

    /** Articles actifs d'un type avec leur prix à la date (null si aucun prix valable). Même règle que ISPAG_Price_List_Export::articles(), sans écarter les articles sans prix. */
    private static function articles($type_id, $date) {
        return self::fetch_articles('a.TypeArticle = %d', [(int) $type_id], $date);
    }

    /** Articles actifs par identifiants (accessoires liés), prix à la date ; de n'importe quel type. */
    private static function articles_by_ids(array $ids, $date) {
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        return $ids ? self::fetch_articles('a.Id IN (' . implode(',', $ids) . ')', [], $date) : [];
    }

    private static function fetch_articles($condition, array $cond_params, $date) {
        global $wpdb;
        $a = $wpdb->prefix . 'achats_articles';
        $h = $wpdb->prefix . 'achats_articles_price_history';
        $active = $wpdb->get_var("SHOW COLUMNS FROM `{$a}` LIKE 'is_active'") ? ' AND a.is_active = 1' : '';
        $sql = "SELECT a.Id, a.TypeArticle, a.ref_article_ispag, a.TitreArticle, a.conception, a.Poids, a.sales_price AS base_price,
                       (SELECT COUNT(*) FROM {$h} hc WHERE hc.article_id = a.Id) AS nb_history,
                       (SELECT hh.sales_price FROM {$h} hh WHERE hh.article_id = a.Id AND hh.valid_from <= %s AND (hh.valid_to IS NULL OR hh.valid_to >= %s)
                         ORDER BY hh.valid_from DESC, hh.Id DESC LIMIT 1) AS price_at,
                       (SELECT hh2.valid_from FROM {$h} hh2 WHERE hh2.article_id = a.Id AND hh2.valid_from <= %s AND (hh2.valid_to IS NULL OR hh2.valid_to >= %s)
                         ORDER BY hh2.valid_from DESC, hh2.Id DESC LIMIT 1) AS valid_from
                FROM {$a} a
                WHERE {$condition}{$active}
                ORDER BY a.Id ASC";
        $out = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare($sql, array_merge([$date, $date, $date, $date], $cond_params))) as $r) {
            $price = $r->price_at !== null ? (float) $r->price_at : ((int) $r->nb_history === 0 ? (float) $r->base_price : null);
            $conception = json_decode((string) $r->conception, true);
            $out[] = [
                'Id' => (int) $r->Id, 'type_id' => (int) $r->TypeArticle, 'ref' => (string) $r->ref_article_ispag, 'title' => ISPAG_Price_List_Export::text($r->TitreArticle),
                'conception' => is_array($conception) ? $conception : [], 'weight' => (float) ($r->Poids ?? 0), 'price' => $price, 'valid_from' => $r->valid_from,
            ];
        }
        return $out;
    }


    /**
     * Texte de la colonne « Pour » d'un accessoire : les articles du chapitre auxquels il est lié, résumés par série
     * (ex. « PF 300–1500 L, 4 / 6 bar »). Un article sans série ou sans volume est nommé par sa référence ou son titre.
     */
    public static function for_summary(array $linked) {
        $series = [];
        $named  = [];
        $press  = [];
        foreach ($linked as $a) {
            $c = is_array($a['conception'] ?? null) ? $a['conception'] : [];
            $s = is_string($c['series'] ?? null) ? trim($c['series']) : '';
            $v = isset($c['nominal_volume_l']) && is_numeric($c['nominal_volume_l']) ? (float) $c['nominal_volume_l'] : null;
            if ($s !== '' && $v !== null) {
                $series[$s][] = $v;
            } else {
                $named[] = (string) ($a['ref'] !== '' ? $a['ref'] : $a['title']);
            }
            if (isset($c['max_pressure_bar']) && is_numeric($c['max_pressure_bar'])) $press[(string) (float) $c['max_pressure_bar']] = (float) $c['max_pressure_bar'];
        }
        $parts = [];
        foreach ($series as $s => $vols) {
            $min = min($vols); $max = max($vols);
            $parts[] = $s . ' ' . self::litres($min) . ($max > $min ? '–' . self::litres($max) : '') . ' L';
        }
        $txt = implode(' / ', array_merge($parts, $named));
        if ($press) {
            sort($press);
            $txt .= ', ' . implode(' / ', array_map(function ($p) { return rtrim(rtrim(number_format($p, 1, '.', ''), '0'), '.'); }, $press)) . ' bar';
        }
        return $txt;
    }

    /**
     * Accessoires liés (table des liens) aux articles d'un chapitre, regroupés par type d'accessoire :
     * [['name', 'columns', 'rows' (cellule « for » incluse), 'tech'], …]. Un accessoire sans prix valable reste listé (« - »).
     */
    private static function accessories_for(array $articles, $date, $lang) {
        if (!$articles || !class_exists('ISPAG_Article_Links')) return [];
        global $wpdb;
        $by_id = [];
        foreach ($articles as $a) $by_id[(int) $a['Id']] = $a;
        $map = ISPAG_Article_Links::map_for_articles(array_keys($by_id));      // accessoire => ids des articles du chapitre
        if (!$map) return [];
        $acc = self::articles_by_ids(array_keys($map), $date);
        if (!$acc) return [];
        $t = $wpdb->prefix . 'achats_type_prestations';
        $type_ids = array_values(array_unique(array_map(function ($a) { return (int) $a['type_id']; }, $acc)));
        $types = [];
        $img = $wpdb->get_var("SHOW COLUMNS FROM `{$t}` LIKE 'image'") ? 'image, ' : '';
        foreach ((array) $wpdb->get_results("SELECT Id, type, sort, {$img}" . ISPAG_Reference_Tables::type_i18n_select() . " FROM `{$t}` WHERE Id IN (" . implode(',', $type_ids) . ')') as $r) $types[(int) $r->Id] = $r;
        $by_type = [];
        foreach ($acc as $a) $by_type[$a['type_id']][] = $a;
        uksort($by_type, function ($x, $y) use ($types) { return [(int) ($types[$x]->sort ?? 0), $x] <=> [(int) ($types[$y]->sort ?? 0), $y]; });
        $out = [];
        foreach ($by_type as $tid => $list) {
            $list    = self::sort_by_power($list);
            $columns = self::columns_for($list);
            $rows    = self::rows($list, $columns);
            foreach ($rows as $i => $row) {
                $linked = [];
                foreach ($map[(int) $list[$i]['Id']] ?? [] as $pid) if (isset($by_id[$pid])) $linked[] = $by_id[$pid];
                $rows[$i]['cells']['for'] = self::for_summary($linked);
            }
            $columns[] = 'for';
            $name = isset($types[$tid]) ? ISPAG_Reference_Tables::localize($types[$tid]->type, $types[$tid]->type_i18n ?? null, $lang) : '';
            $out[] = ['name' => $name, 'columns' => $columns, 'rows' => $rows, 'tech' => self::tech($list), 'image_id' => (int) ($types[$tid]->image ?? 0)];
        }
        return $out;
    }

    /** Place chaque sous-famille juste après son type parent quand celui-ci est dans la même liste (ordre « sort » conservé sinon). */
    protected static function subfamilies_after_parent(array $chapters) {
        $ids = [];
        foreach ($chapters as $c) $ids[$c['id']] = true;
        $kids = [];
        foreach ($chapters as $c) if (!empty($c['parent']) && isset($ids[$c['parent']])) $kids[$c['parent']][] = $c;
        $out = [];
        foreach ($chapters as $c) {
            if (!empty($c['parent']) && isset($ids[$c['parent']])) continue;
            $out[] = $c;
            foreach ($kids[$c['id']] ?? [] as $k) $out[] = $k;
        }
        return $out;
    }

    /**
     * Données de la liste à une date et dans une langue.
     * @return array ['groups' => [['material','label','chapters'=>[…]]], 'ignored' => [noms des types cochés mais réservés aux gestionnaires], 'articles' => n, 'warnings' => n]
     */
    public static function build($date, $lang) {
        global $wpdb;
        $t = $wpdb->prefix . 'achats_type_prestations';
        $ids = ISPAG_Reference_Tables::price_list_type_ids();
        $groups = [];
        $nb_articles = $nb_warnings = 0;
        if ($ids) {
            $img_col = $wpdb->get_var("SHOW COLUMNS FROM `{$t}` LIKE 'image'") ? 'image, ' : '';
            $sk_col  = $wpdb->get_var("SHOW COLUMNS FROM `{$t}` LIKE 'sketch'") ? 'sketch, ' : '';
            $ct_col  = $wpdb->get_var("SHOW COLUMNS FROM `{$t}` LIKE 'pl_continuous'") ? 'pl_continuous, ' : '';
            $toc_col = $wpdb->get_var("SHOW COLUMNS FROM `{$t}` LIKE 'pl_toc'") ? 'pl_toc, ' : '';
            $pa_col  = ISPAG_Reference_Tables::has_type_parent() ? 'parent_id, ' : '';
            $sel = 'Id, type, description, sort, ' . $pa_col . $img_col . $sk_col . $ct_col . $toc_col . ISPAG_Reference_Tables::type_i18n_select() . ', ' . ISPAG_Reference_Tables::type_description_i18n_select() . ', ' . ISPAG_Reference_Tables::type_material_select();
            $types = [];
            foreach ((array) $wpdb->get_results("SELECT {$sel} FROM `{$t}` WHERE Id IN (" . implode(',', array_map('intval', $ids)) . ')') as $r) $types[(int) $r->Id] = $r;
            $in_family = [];                              // types appartenant à une famille : parent ayant des sous-familles dans la liste, et ces sous-familles
            foreach ($types as $tid => $tr) {
                $par = (int) ($tr->parent_id ?? 0);
                if ($par && isset($types[$par])) { $in_family[$tid] = true; $in_family[$par] = true; }
            }
            foreach ($ids as $id) {                       // ordre « sort » déjà fixé par price_list_type_ids()
                if (!isset($types[$id])) continue;
                $r = $types[$id];
                $articles = self::sort_by_power(self::articles($id, $date));
                $columns  = self::columns_for($articles);
                $rows     = self::rows($articles, $columns);
                $missing  = [];
                foreach (['fr', 'de'] as $l) {
                    $map = json_decode((string) ($r->description_i18n ?? ''), true);
                    if (!is_array($map) || trim((string) ($map[$l] ?? '')) === '') $missing[] = strtoupper($l);
                }
                $warn = [];
                $capacity = ISPAG_Price_List_Capacity::for_type($id);          // réservoirs sur mesure : tableau des capacités à la place des articles
                $pages_before = ISPAG_Price_List_Chapter_Pages::for_type($id, $lang, 'before');   // pages de présentation en blocs
                $pages_after  = ISPAG_Price_List_Chapter_Pages::for_type($id, $lang, 'after');
                if (!$rows && !$capacity && !$pages_before && !$pages_after) $warn[] = 'No active article in this type';
                if (trim((string) $r->description) === '' && count($missing) === 2) $warn[] = 'No description';
                elseif ($missing && trim((string) $r->description) !== '') $warn[] = 'Description not translated: ' . implode(', ', $missing);
                $m = (string) ($r->material ?? '');
                $chapter = [
                    'id' => (int) $id, 'name' => ISPAG_Reference_Tables::localize($r->type, $r->type_i18n ?? null, $lang),
                    'description' => ISPAG_Reference_Tables::localize_description($r->description, $r->description_i18n ?? null, $lang),
                    'columns' => $columns, 'rows' => $rows, 'tech' => self::tech($articles), 'warnings' => $warn, 'material' => $m, 'image_id' => (int) ($r->image ?? 0), 'sketch_id' => (int) ($r->sketch ?? 0), 'continuous' => !empty($r->pl_continuous), 'parent' => (int) ($r->parent_id ?? 0), 'in_toc' => !isset($r->pl_toc) || !empty($r->pl_toc),
                    'accessories' => self::accessories_for($articles, $date, $lang), 'capacity' => $capacity, 'pages_before' => $pages_before, 'pages_after' => $pages_after,
                ];
                // Matériau du type (badge) recopié dans chaque colonne des données techniques : ligne « Matériau » du tableau (Cyril, 13.12.2026)
                if ($m !== '') foreach ($chapter['tech'] as $ti => $tc) $chapter['tech'][$ti]['v']['material'] = $m;
                // Une famille (type parent + sous-familles) sort de tous les matériaux. Un type sans matériau (ex. réservoirs sur mesure) aussi :
                // il garde sa place dans l'ordre des types au lieu de partir en fin de liste sous « Autres » (Cyril, 12.12.2026)
                $gk = (isset($in_family[$id]) || $m === '') ? 'family' : $m;
                // Inox 304 (V2A) : reste dans la rubrique Inox avec le 316L ; seul le chapitre affiche « Inox 304 »
                if ($gk === 'v2a') $gk = 'v4a';
                $groups[$gk]['material'] = $gk;
                $groups[$gk]['label'] = self::material_label($gk);
                $groups[$gk]['chapters'][] = $chapter;
                $nb_articles += count($rows);
                foreach ($rows as $row) $nb_warnings += count($row['warnings']);
                foreach ($chapter['accessories'] as $g) foreach ($g['rows'] as $row) $nb_warnings += count($row['warnings']);   // accessoires liés (ex. sans prix valable)
                $nb_warnings += count($warn);
            }
        }
        foreach ($groups as $m => $g) $groups[$m]['chapters'] = self::subfamilies_after_parent($g['chapters']);
        uasort($groups, function ($x, $y) { return self::material_rank($x['material']) <=> self::material_rank($y['material']); });

        $ignored = [];
        if (ISPAG_Reference_Tables::has_type_price_list() && ISPAG_Reference_Tables::has_user_selectable()) {
            foreach ((array) $wpdb->get_results("SELECT Id, type FROM `{$t}` WHERE in_price_list = 1 AND user_selectable = 0 ORDER BY sort ASC, Id ASC") as $r) $ignored[] = (string) $r->type;
        }
        // Pages « fin de liste » (ex. formulaire de demande d'offre) : juste avant les CGV (3e de couverture)
        $end_pages = ISPAG_Price_List_Chapter_Pages::for_type(ISPAG_Price_List_Chapter_Pages::END, $lang, 'before');
        // Pages « début de liste » (ex. « À vos côtés », carte des sites) : juste après le sommaire
        $start_pages = ISPAG_Price_List_Chapter_Pages::for_type(ISPAG_Price_List_Chapter_Pages::START, $lang, 'before');
        // Page 2, avant le sommaire (présentation d'ISPAG) : remplace la 2e de couverture
        $intro_pages = ISPAG_Price_List_Chapter_Pages::for_type(ISPAG_Price_List_Chapter_Pages::INTRO, $lang, 'before');
        return ['groups' => array_values($groups), 'ignored' => $ignored, 'articles' => $nb_articles, 'warnings' => $nb_warnings, 'end_pages' => $end_pages, 'start_pages' => $start_pages, 'intro_pages' => $intro_pages];
    }

    // ------------------------------------------------------------------ Page

    private static function request_date() {
        $d = (string) wp_unslash($_REQUEST['date'] ?? '');
        return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d)) ? $d : current_time('Y-m-d');
    }

    private static function request_lang() {
        $l = sanitize_key(wp_unslash($_REQUEST['lang'] ?? 'fr'));
        return in_array($l, ['fr', 'de'], true) ? $l : 'fr';
    }

    /** Avec prix sauf « prices=0 » (case « With prices » décochée) ; sans paramètre (anciens liens) : avec prix. */
    private static function request_prices() {
        return (string) wp_unslash($_REQUEST['prices'] ?? '1') !== '0';
    }

    /** Chapitres sur page paire sauf « even=0 » (case « Chapters on even pages » décochée) ; sans paramètre : oui (comportement d'avant). */
    private static function request_even() {
        return (string) wp_unslash($_REQUEST['even'] ?? '1') !== '0';
    }

    public static function render() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        $date = self::request_date();
        $lang = self::request_lang();
        $data = self::build($date, $lang);
        $prices = self::request_prices();
        $even   = self::request_even();
        $pdf_args = ['action' => self::ACTION_PDF, 'date' => $date, 'lang' => $lang] + ($prices ? [] : ['prices' => '0']) + ($even ? [] : ['even' => '0']);

        echo '<div class="wrap"><h1>Price list check</h1>';
        echo '<p class="description" style="max-width:900px">What the sales price list will contain, with warnings. Types appear here when « Include in price list » <strong>and</strong> « Selectable by all users » are checked in Reference tables → Article types. '
            . 'Prices are the sales prices valid on the chosen date (price history); an article without any history keeps the price of its sheet. Nothing is rounded: a price with centimes is shown with centimes. '
            . 'Only a fixed list of technical values is read from each article (never the brand, the country of origin or the customs code).</p>';
        echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="' . esc_attr(self::PAGE) . '">';
        echo '<label>Prices valid on <input type="date" name="date" value="' . esc_attr($date) . '"></label> ';
        echo '<label>Language <select name="lang" onchange="this.form.submit()"><option value="fr"' . selected($lang, 'fr', false) . '>FR</option><option value="de"' . selected($lang, 'de', false) . '>DE</option></select></label> ';
        // Version sans prix (pour internet) : case cochée par défaut, décochée = PDF sans colonne prix (Cyril, 12.12.2026)
        echo '<input type="hidden" name="prices" value="0"><label><input type="checkbox" name="prices" value="1"' . checked($prices, true, false) . ' onchange="this.form.submit()"> '
            . esc_html__('With prices', 'creation-reservoir') . '</label> ';
        // Chapitres sur page paire (recto-verso, pages de notes) : oui par défaut, décochée = chapitres à la suite sans page de notes (Cyril, 13.12.2026)
        echo '<input type="hidden" name="even" value="0"><label title="' . esc_attr__('Checked: each main chapter starts on an even page (a notes page is added if needed). Unchecked: no notes pages between chapters.', 'creation-reservoir') . '"><input type="checkbox" name="even" value="1"' . checked($even, true, false) . ' onchange="this.form.submit()"> '
            . esc_html__('Chapters on even pages', 'creation-reservoir') . '</label> ';
        echo '<button class="button">Refresh</button> ';
        echo '<a class="button" href="' . esc_url(wp_nonce_url(add_query_arg(['action' => self::ACTION, 'date' => $date, 'lang' => $lang], admin_url('admin-post.php')), self::ACTION)) . '">Export CSV</a> '
            . '<a class="button button-primary" target="_blank" href="' . esc_url(wp_nonce_url(add_query_arg($pdf_args + ['quality' => 'web'], admin_url('admin-post.php')), self::ACTION_PDF)) . '">' . esc_html__('Export PDF (screen, light)', 'creation-reservoir') . '</a> '
            . '<a class="button" target="_blank" href="' . esc_url(wp_nonce_url(add_query_arg($pdf_args + ['quality' => 'print'], admin_url('admin-post.php')), self::ACTION_PDF)) . '">' . esc_html__('Export PDF (print, HD)', 'creation-reservoir') . '</a></form>';

        ISPAG_Price_List_Online::render_publish_box($date, $even);
        self::render_fixed();
        ISPAG_Price_List_Built_Pages::render();
        ISPAG_Price_List_Capacity::render();
        ISPAG_Price_List_Chapter_Pages::render();
        if (!ISPAG_Reference_Tables::has_type_price_list()) {
            echo '<div class="notice notice-warning inline"><p>The « Include in price list » column does not exist yet: open Reference tables → Article types once to create it.</p></div></div>';
            return;
        }
        printf('<p><strong>%d</strong> article(s) in %d type(s) — <strong style="color:%s">%d warning(s)</strong></p>',
            (int) $data['articles'], array_sum(array_map(function ($g) { return count($g['chapters']); }, $data['groups'])), $data['warnings'] ? '#b32d2e' : '#1a7f37', (int) $data['warnings']);
        if ($data['ignored']) {
            echo '<div class="notice notice-warning inline"><p>Checked « Include in price list » but <strong>left out</strong> because « Selectable by all users » is unchecked: ' . esc_html(implode(', ', $data['ignored'])) . '.</p></div>';
        }
        if (!$data['groups']) echo '<p>No type is included yet. Check « Include in price list » on the types to publish.</p>';

        foreach ($data['groups'] as $g) {
            echo '<h2 style="margin-top:28px;border-bottom:2px solid #c3c4c7;padding-bottom:4px">' . esc_html($g['label']) . '</h2>';
            foreach ($g['chapters'] as $ch) self::render_chapter($ch);
        }
        echo '</div>';
    }

    private static function render_chapter(array $ch) {
        $labels = ['volume' => 'Volume [l]', 'erp' => 'ErP', 'exchanger' => 'Surface [m²] (upper / lower)', 'pressure' => 'Pressure [bar]', 'power' => 'Power [kW]', 'immersion' => 'Immersion [mm]'];
        echo '<h3 style="margin-bottom:2px">' . esc_html($ch['name']) . ' <span style="font-weight:normal;color:#646970">#' . (int) $ch['id'] . '</span></h3>';
        foreach ($ch['warnings'] as $w) echo '<p style="color:#b32d2e;margin:2px 0">⚠ ' . esc_html($w) . '</p>';
        if ($ch['description'] !== '') echo '<p style="max-width:900px;white-space:pre-line;margin:4px 0 8px">' . esc_html($ch['description']) . '</p>';
        if (!empty($ch['capacity'])) {
            printf('<p>' . esc_html__('Capacity table: %1$d diameter(s) × %2$d shell height(s), printed instead of a price table.', 'creation-reservoir') . '</p>',
                count($ch['capacity']['rows']), count($ch['capacity']['hv']));
        }
        if (!$ch['rows']) { self::render_accessories($ch); return; }
        echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Ref</th><th>Title</th>';
        foreach ($ch['columns'] as $c) echo '<th>' . esc_html($labels[$c]) . '</th>';
        echo '<th style="text-align:right">Price</th><th>Valid from</th><th></th></tr></thead><tbody>';
        foreach ($ch['rows'] as $r) {
            echo '<tr><td>' . esc_html($r['ref']) . '</td><td>' . esc_html($r['title']) . '</td>';
            foreach ($ch['columns'] as $c) echo '<td>' . esc_html($r['cells'][$c] !== '' ? $r['cells'][$c] : '—') . '</td>';
            echo '<td style="text-align:right"><strong>' . esc_html($r['price'] !== null && (float) $r['price'] > 0 ? self::price($r['price']) : '—') . '</strong></td>';
            echo '<td>' . esc_html((string) ($r['valid_from'] ?: '')) . '</td>';
            echo '<td style="color:#b32d2e">' . esc_html(implode(' · ', $r['warnings'])) . '</td></tr>';
        }
        echo '</tbody></table>';
        self::render_accessories($ch);
    }

    /** Accessoires liés au chapitre (liens saisis sur la page Articles standard), tels qu'ils seront imprimés après le tableau de prix. */
    private static function render_accessories(array $ch) {
        foreach ($ch['accessories'] ?? [] as $g) {
            echo '<h4 style="margin:14px 0 4px">Accessories — ' . esc_html($g['name']) . ' <span style="font-weight:normal;color:#646970">(' . count($g['rows']) . ')</span></h4>';
            echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Ref</th><th>Title</th><th>For (printed)</th><th style="text-align:right">Price</th><th>Valid from</th><th></th></tr></thead><tbody>';
            foreach ($g['rows'] as $r) {
                echo '<tr><td>' . esc_html($r['ref']) . '</td><td>' . esc_html($r['title']) . '</td><td>' . esc_html((string) ($r['cells']['for'] ?? '')) . '</td>';
                echo '<td style="text-align:right"><strong>' . esc_html($r['price'] !== null && (float) $r['price'] > 0 ? self::price($r['price']) : '—') . '</strong></td>';
                echo '<td>' . esc_html((string) ($r['valid_from'] ?: '')) . '</td>';
                echo '<td style="color:#b32d2e">' . esc_html(implode(' · ', $r['warnings'])) . '</td></tr>';
            }
            echo '</tbody></table>';
        }
    }

    // ------------------------------------------------------------------ Export CSV

    /** Valeur de cellule CSV : neutralise les formules (=, +, -, @) ouvertes dans un tableur. */
    public static function csv_safe($v) {
        $v = (string) $v;
        return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false && !is_numeric($v)) ? "'" . $v : $v;
    }

    /** Lignes du CSV (en-tête comprise) : une ligne par article, toutes colonnes autorisées. */
    public static function csv_lines(array $data) {
        $lines = [['Material', 'Type', 'Ref', 'Title', 'Volume [l]', 'ErP class', 'Exchange surface, upper [m²]', 'Exchange surface, lower [m²]', 'Pressure [bar]', 'Power [kW]', 'Immersion [mm]', 'Price (exact)', 'Valid from', 'Warnings']];
        foreach ($data['groups'] as $g) {
            foreach ($g['chapters'] as $ch) {
                foreach ($ch['rows'] as $r) {
                    $c = $r['cells'];
                    $lines[] = [$g['label'], $ch['name'], $r['ref'], $r['title'], $c['volume'], $c['erp'], $c['upper'], $c['lower'], $c['pressure'], $c['power'], $c['immersion'],
                        $r['price'] !== null ? number_format((float) $r['price'], 2, '.', '') : '', (string) ($r['valid_from'] ?: ''), implode(' | ', $r['warnings'])];
                }
            }
        }
        return $lines;
    }

    public static function handle_csv() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_REQUEST['_wpnonce'] ?? '', self::ACTION)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $date = self::request_date();
        $data = self::build($date, self::request_lang());
        while (ob_get_level()) ob_end_clean();
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="ISPAG-Price-list-check-' . $date . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");                       // BOM UTF-8 : Excel reconnaît les accents
        foreach (self::csv_lines($data) as $line) fputcsv($out, array_map([self::class, 'csv_safe'], $line), ';');
        fclose($out);
        exit;
    }

    /** PDF de la liste de prix (mêmes données que cette page : date et langue choisies). */
    // ------------------------------------------------------------------ Pages fixes (PDF fournis)

    const FIXED_POSITIONS = [
        'inside_front' => '2nd cover (page 2, before the table of contents; no header or footer)',
        'front'        => 'Before the chapters (after the table of contents)',
        'back'         => 'After the chapters',
        'inside_back'  => '3rd cover (before the last page; no header or footer)',
    ];

    public static function fixed_option($pos, $lang) {
        return 'ispag_pl_fixed_' . $pos . '_' . $lang;
    }

    /** Chemins des PDF de pages fixes pour une langue : ['front' => chemin, 'back' => chemin] (positions sans PDF valide omises). */
    public static function fixed_files($lang) {
        $out = [];
        foreach (array_keys(self::FIXED_POSITIONS) as $pos) {
            $id = (int) get_option(self::fixed_option($pos, $lang), 0);
            if ($id <= 0 || get_post_mime_type($id) !== 'application/pdf') continue;
            $file = get_attached_file($id);
            if ($file && is_readable($file)) $out[$pos] = $file;
        }
        return $out;
    }

    /** Pages construites actives pour une langue, par position : ['front' => [page, …], …] (positions sans page omises). */
    public static function built_pages($lang) {
        $out = [];
        foreach (array_keys(self::FIXED_POSITIONS) as $pos) {
            $list = ISPAG_Price_List_Built_Pages::for_position($pos, $lang);
            if ($list) $out[$pos] = $list;
        }
        return $out;
    }

    public static function logo_option($lang) {
        return 'ispag_pl_logo_' . $lang;
    }

    /** Id du logo de la liste pour une langue (image de la médiathèque), 0 si non choisi : le PDF prend alors le logo du site. */
    public static function logo_id($lang) {
        $id = (int) get_option(self::logo_option($lang), 0);
        return ($id > 0 && wp_attachment_is_image($id)) ? $id : 0;
    }

    public static function photo_option($key) {
        return 'ispag_pl_photo_' . $key;
    }

    /** Id de la photo de couverture ('cover') ou de fin ('end') : 0 si non choisie. Les mêmes pour FR et DE. */
    public static function photo_id($key) {
        $id = (int) get_option(self::photo_option($key), 0);
        return ($id > 0 && wp_attachment_is_image($id)) ? $id : 0;
    }

    const OPT_QUOTE_URL = 'ispag_pl_quote_url';
    const OPT_CONF_URL  = 'ispag_pl_configurator_url';
    const OPT_QUOTE_EXCH_URL = 'ispag_pl_quote_exchanger_url';

    /**
     * Liens du bloc de contact du sommaire : lien du QR code (vide = pas de QR code) et adresse du configurateur affichée.
     * 'quote_exchanger' : QR code des pages échangeurs ; sans réglage, le lien de demande d'offre avec ?form=exchanger (même page, formulaire échangeur).
     */
    public static function contact_links() {
        $quote = esc_url_raw((string) get_option(self::OPT_QUOTE_URL, ''));
        $exch  = esc_url_raw((string) get_option(self::OPT_QUOTE_EXCH_URL, ''));
        return [
            'quote'           => $quote,
            'quote_exchanger' => $exch !== '' ? $exch : ($quote !== '' ? add_query_arg('form', 'exchanger', $quote) : ''),
            'configurator'    => sanitize_text_field((string) get_option(self::OPT_CONF_URL, '')),
        ];
    }

    /** Ligne de réglage « image de la médiathèque » (aperçu, choisir, retirer). */
    private static function render_image_row($label, $name, $empty) {
        $id  = (int) get_option($name, 0);
        $url = $id ? wp_get_attachment_image_url($id, 'thumbnail') : '';
        echo '<tr><th scope="row">' . esc_html($label) . '</th><td class="ispag-pl-img" data-empty="' . esc_attr($empty) . '">'
            . '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr((string) $id) . '"> '
            . '<span class="ispag-pl-img-prev">' . ($url ? '<img src="' . esc_url($url) . '" alt="" style="height:36px;width:auto;vertical-align:middle">' : '<em>' . esc_html($empty) . '</em>') . '</span> '
            . '<button type="button" class="button ispag-pl-img-pick">Choose image</button> '
            . '<button type="button" class="button-link ispag-pl-img-clear">Remove</button></td></tr>';
    }

    private static function render_fixed() {
        wp_enqueue_media();
        echo '<details style="margin:12px 0;max-width:900px"' . (isset($_GET['fixed_saved']) ? ' open' : '') . '><summary style="cursor:pointer;font-weight:600">Logo and fixed pages (PDF to insert in the price list)</summary>';
        echo '<p class="description">Logo: image from the media library for each language (PNG, JPEG, GIF or WebP); without one, the site logo is used. Cover and end page photos: the same for both languages; without a photo the page has no picture. Fixed pages: PDF files exported from Canva, one per language and position, A4 portrait. The price list adds its own header (logo, title, validity date) and footer on top of each page: '
            . 'leave about 30 mm free at the top and 20 mm at the bottom. Without a PDF for a language and position, nothing is inserted.</p>';
        if (isset($_GET['fixed_saved'])) echo '<div class="notice notice-success inline"><p>Fixed pages saved.</p></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::ACTION_FIXED) . '">';
        wp_nonce_field(self::ACTION_FIXED);
        echo '<table class="form-table" role="presentation"><tbody>';
        foreach (['fr' => 'FR', 'de' => 'DE'] as $l => $L) self::render_image_row('Logo — ' . $L, self::logo_option($l), 'Site logo');
        self::render_image_row('Cover photo (FR and DE)', self::photo_option('cover'), 'No photo');
        self::render_image_row('End page photo (FR and DE)', self::photo_option('end'), 'No photo');
        echo '<tr><th scope="row">Quick offer request link (QR code)</th><td><input type="url" class="regular-text" name="' . esc_attr(self::OPT_QUOTE_URL) . '" value="' . esc_attr((string) get_option(self::OPT_QUOTE_URL, '')) . '" placeholder="https://"> <span class="description">Without a link, the QR code is left out.</span></td></tr>';
        echo '<tr><th scope="row">Plate heat exchanger request link (QR code)</th><td><input type="url" class="regular-text" name="' . esc_attr(self::OPT_QUOTE_EXCH_URL) . '" value="' . esc_attr((string) get_option(self::OPT_QUOTE_EXCH_URL, '')) . '" placeholder="https://"> <span class="description">QR code of the plate heat exchanger pages. Empty: the quick offer request link above with ?form=exchanger (same page, exchanger form).</span></td></tr>';
        echo '<tr><th scope="row">Configurator address (shown in the contact block)</th><td><input type="text" class="regular-text" name="' . esc_attr(self::OPT_CONF_URL) . '" value="' . esc_attr((string) get_option(self::OPT_CONF_URL, '')) . '" placeholder="app.example.ch"></td></tr>';
        foreach (self::FIXED_POSITIONS as $pos => $label) {
            foreach (['fr' => 'FR', 'de' => 'DE'] as $l => $L) {
                $name = self::fixed_option($pos, $l);
                $id   = (int) get_option($name, 0);
                $file = $id ? basename((string) get_attached_file($id)) : '';
                echo '<tr><th scope="row">' . esc_html($label) . ' — ' . $L . '</th><td class="ispag-pl-fixed">'
                    . '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr((string) $id) . '"> '
                    . '<span class="ispag-pl-fixed-name">' . esc_html($file !== '' ? $file : '—') . '</span> '
                    . '<button type="button" class="button ispag-pl-fixed-pick">Choose PDF</button> '
                    . '<button type="button" class="button-link ispag-pl-fixed-clear">Remove</button></td></tr>';
            }
        }
        echo '</tbody></table><p><button class="button button-primary">Save fixed pages</button></p></form></details>';
        echo '<script>jQuery(function($){'
            . '$(".ispag-pl-fixed-pick").on("click",function(e){e.preventDefault();var $c=$(this).closest(".ispag-pl-fixed");'
            . 'var f=wp.media({title:"Choose PDF",button:{text:"Select"},multiple:false,library:{type:"application/pdf"}});'
            . 'f.on("select",function(){var a=f.state().get("selection").first().toJSON();$c.find("input[type=hidden]").val(a.id);$c.find(".ispag-pl-fixed-name").text(a.filename||a.title);});f.open();});'
            . '$(".ispag-pl-fixed-clear").on("click",function(e){e.preventDefault();var $c=$(this).closest(".ispag-pl-fixed");$c.find("input[type=hidden]").val("0");$c.find(".ispag-pl-fixed-name").text("—");});'
            . '$(".ispag-pl-img-pick").on("click",function(e){e.preventDefault();var $c=$(this).closest(".ispag-pl-img");'
            . 'var f=wp.media({title:"Choose image",button:{text:"Select"},multiple:false,library:{type:"image"}});'
            . 'f.on("select",function(){var a=f.state().get("selection").first().toJSON();var u=(a.sizes&&a.sizes.thumbnail)?a.sizes.thumbnail.url:a.url;$c.find("input[type=hidden]").val(a.id);$c.find(".ispag-pl-img-prev").html($("<img>").attr("src",u).css({height:"36px",width:"auto","vertical-align":"middle"}));});f.open();});'
            . '$(".ispag-pl-img-clear").on("click",function(e){e.preventDefault();var $c=$(this).closest(".ispag-pl-img");$c.find("input[type=hidden]").val("0");$c.find(".ispag-pl-img-prev").html($("<em>").text($c.data("empty")));});'
            . '});</script>';
    }

    public static function handle_fixed_save() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['_wpnonce'] ?? '', self::ACTION_FIXED)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $img_options = [self::logo_option('fr'), self::logo_option('de'), self::photo_option('cover'), self::photo_option('end')];
        foreach ($img_options as $name) {
            $id   = absint($_POST[$name] ?? 0);
            if ($id && !wp_attachment_is_image($id)) $id = 0;                          // seulement une image de la médiathèque
            update_option($name, $id, false);
        }
        update_option(self::OPT_QUOTE_URL, esc_url_raw(trim((string) wp_unslash($_POST[self::OPT_QUOTE_URL] ?? ''))), false);
        update_option(self::OPT_QUOTE_EXCH_URL, esc_url_raw(trim((string) wp_unslash($_POST[self::OPT_QUOTE_EXCH_URL] ?? ''))), false);
        update_option(self::OPT_CONF_URL, sanitize_text_field(wp_unslash($_POST[self::OPT_CONF_URL] ?? '')), false);
        foreach (array_keys(self::FIXED_POSITIONS) as $pos) {
            foreach (['fr', 'de'] as $l) {
                $name = self::fixed_option($pos, $l);
                $id   = absint($_POST[$name] ?? 0);
                if ($id && get_post_mime_type($id) !== 'application/pdf') $id = 0;      // seulement un PDF de la médiathèque
                update_option($name, $id, false);
            }
        }
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'fixed_saved' => 1], admin_url('admin.php')));
        exit;
    }

    /**
     * PDF de la liste (présentation sobre) à une date, dans une langue, ou null si aucun type n'est dans la liste.
     * Sert à l'export de cette page et à la publication en ligne (ISPAG_Price_List_Online).
     * @param int $dpi 0 = images d'origine ; 170 écran (léger) ; 350 imprimeur (HD)
     * @param bool $print version imprimeur : fond perdu de 3 mm et traits de coupe
     */
    public static function make_pdf($date, $lang, $dpi, $with_prices, $print = false, $even_chapters = true) {
        // Textes traduits par __() (noms de types sans traduction saisie, etc.) dans la langue du PDF, pas dans celle de l'utilisateur
        $switched = function_exists('switch_to_locale') && switch_to_locale($lang === 'de' ? 'de_DE' : 'fr_FR');
        try {
            $data = self::build($date, $lang);
            if (!$data['groups']) return null;
            $layout = 'clean';      // présentation sobre seule gardée, en écran (léger) et imprimeur (HD) ; l'ancienne n'est plus proposée (décision de Cyril, 11.12.2026)
            return ISPAG_Price_List_Catalog_PDF::generate($data, $date, $lang, self::fixed_files($lang), self::logo_id($lang), ['cover' => self::photo_id('cover'), 'end' => self::photo_id('end')], self::contact_links(), $dpi, $layout, self::built_pages($lang), $with_prices, $print, $even_chapters);
        } finally {
            if ($switched) restore_previous_locale();
        }
    }

    public static function handle_pdf() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_REQUEST['_wpnonce'] ?? '', self::ACTION_PDF)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $date = self::request_date();
        $lang = self::request_lang();
        // Écran : images réduites à ≈170 dpi (fichier léger) ; imprimeur : 350 dpi. Sans paramètre (anciens liens) : images d'origine.
        $quality = sanitize_key($_REQUEST['quality'] ?? '');
        $dpi     = $quality === 'web' ? 170 : ($quality === 'print' ? 350 : 0);
        $prices = self::request_prices();
        $pdf = self::make_pdf($date, $lang, $dpi, $prices, $quality === 'print', self::request_even());   // imprimeur : fond perdu 3 mm + traits de coupe
        if (!$pdf) {
            wp_die(esc_html__('No type is included in the price list yet.', 'creation-reservoir'), '', ['response' => 404]);
        }
        while (ob_get_level()) ob_end_clean();
        nocache_headers();
        $pdf->Output('I', ($prices ? 'ISPAG-Price-list-' : 'ISPAG-Catalogue-') . $date . '-' . $lang . ($quality === 'web' ? '-screen' : ($quality === 'print' ? '-print' : '')) . '.pdf');
        exit;
    }
}
