<?php
/**
 * Texte de description d'un article standard, construit à partir de son champ « conception » (JSON).
 *
 * Même principe que la description d'un réservoir sur mesure (tank-builder) : le texte n'est pas stocké, il est construit
 * dans la langue demandée avec gettext (traductions FR / DE / IT de translations.json).
 *
 * Seules les valeurs présentes dans le JSON sont utilisées : rien n'est déduit ni inventé. Une conception sans volume
 * nominal ou sans matériau n'est pas reconnue : build() renvoie '' et l'appelant garde description_ispag.
 */
defined('ABSPATH') || exit;

class ISPAG_Standard_Article_Description {

    /** Filtre pour les autres plugins : apply_filters('ispag_get_standard_article_description', $texte_de_repli, $article_id, $locale = null). */
    public static function init() {
        add_filter('ispag_get_standard_article_description', [self::class, 'filter'], 10, 3);
    }

    public static function filter($fallback, $article_id, $target_locale = null) {
        $article = ISPAG_Standard_Article_Service::get($article_id);
        if (!$article) return $fallback;
        $text = self::for_article($article, $target_locale);
        return $text !== '' ? $text : $fallback;
    }

    /** Texte généré pour une ligne de achats_articles (objet), '' si sa conception n'est pas reconnue. */
    public static function for_article($article, $target_locale = null) {
        $types = ISPAG_Standard_Article_Service::type_names();   // noms déjà traduits (type_i18n)
        return self::build((string) ($article->conception ?? ''), (string) ($types[(int) ($article->TypeArticle ?? 0)] ?? ''), $target_locale);
    }

    /**
     * @param array|string $conception JSON (ou tableau) du champ conception
     * @param string       $type_name  Nom du type d'article, déjà dans la bonne langue (début de la 1re ligne)
     * @param string|null  $locale     Langue demandée (ex. de_CH) ; null = langue active
     */
    public static function build($conception, $type_name = '', $locale = null) {
        $c = is_string($conception) ? json_decode($conception, true) : $conception;
        if (!is_array($c)) return '';

        $volume = self::num($c['nominal_volume_l'] ?? null);
        $material = trim((string) ($c['material'] ?? ''));
        if ($volume === '' || $material === '') return '';

        $switched = !empty($locale) && function_exists('switch_to_locale') && (bool) switch_to_locale($locale);
        try {
            return self::lines($c, $type_name, $volume, $material);
        } finally {
            if ($switched) restore_previous_locale();
        }
    }

    private static function lines(array $c, $type_name, $volume, $material) {
        $sep = ' : ';
        $out = [];

        $first = trim($type_name . ' ' . $volume . ' L');
        $effective = self::num($c['effective_volume_l'] ?? null);
        if ($effective !== '') $first .= ' (' . __('effective capacity', 'creation-reservoir') . ' ' . $effective . ' L)';
        $out[] = $first;

        $out[] = '- ' . __('Material', 'creation-reservoir') . $sep . self::material($material);

        $dims = [];
        $diameter = self::num($c['diameter_mm'] ?? null);
        $outer    = self::num($c['ext_diameter_mm'] ?? null);
        $parts = [];
        if ($diameter !== '') $parts[] = __('Uninsulated diameter', 'creation-reservoir') . ' ' . $diameter . ' mm';
        if ($outer !== '')    $parts[] = __('Insulated diameter', 'creation-reservoir') . ' ' . $outer . ' mm';
        if ($parts) $dims[] = '* ' . implode(' / ', $parts);
        if (($v = self::num($c['height_mm'] ?? null)) !== '')      $dims[] = '* ' . __('Height', 'creation-reservoir') . ' ' . $v . ' mm';
        if (($v = self::num($c['tilt_height_mm'] ?? null)) !== '') $dims[] = '* ' . __('Tipping height', 'creation-reservoir') . ' ' . $v . ' mm';
        if ($dims) {
            $out[] = __('Dimensions', 'creation-reservoir') . $sep;
            $out = array_merge($out, $dims);
        }

        if (($v = self::num($c['weight_kg'] ?? null)) !== '') $out[] = '- ' . __('Empty weight', 'creation-reservoir') . $sep . $v . ' kg';

        $insulation = self::insulation((string) ($c['insulation_type'] ?? ''), self::num($c['insulation_thickness_mm'] ?? null));
        if ($insulation !== '') {
            $erp = trim((string) ($c['erp_class'] ?? ''));
            $out[] = '- ' . __('Insulation', 'creation-reservoir') . $sep . $insulation . ($erp !== '' ? ' (ErP ' . $erp . ')' : '');
        }

        $bar  = self::num($c['max_pressure_bar'] ?? null);
        $temp = self::num($c['max_temp_c'] ?? null);
        if ($bar !== '' || $temp !== '') {
            $service = [];
            if ($bar !== '')  $service[] = $bar . ' bar';
            if ($temp !== '') $service[] = $temp . ' °C';
            $out[] = '- ' . __('Max. service', 'creation-reservoir') . $sep . implode(' / ', $service);
        }

        // Échangeurs internes (serpentins) : surface et volume de chaque échangeur, pression max. ; seules les valeurs présentes sont reprises
        $exchangers = [];
        foreach ([
            [__('Upper exchanger', 'creation-reservoir'), $c['exchanger_upper_m2'] ?? null, $c['exchanger_upper_volume_l'] ?? null],
            [__('Lower exchanger', 'creation-reservoir'), $c['exchanger_lower_m2'] ?? null, $c['exchanger_lower_volume_l'] ?? null],
        ] as $ex) {
            $m2 = self::num($ex[1]);
            $vol = self::num($ex[2]);
            if ($m2 === '' && $vol === '') continue;
            $line = '* ' . $ex[0] . $sep . ($m2 !== '' ? $m2 . ' m²' : '');
            if ($vol !== '') $line .= $m2 !== '' ? ' (' . __('volume', 'creation-reservoir') . ' ' . $vol . ' L)' : __('volume', 'creation-reservoir') . ' ' . $vol . ' L';
            $exchangers[] = $line;
        }
        if ($exchangers && ($v = self::num($c['exchanger_max_pressure_bar'] ?? null)) !== '') $exchangers[] = '* ' . __('Max. pressure', 'creation-reservoir') . $sep . $v . ' bar';
        if ($exchangers) {
            $out[] = __('Internal exchangers', 'creation-reservoir') . $sep;
            $out = array_merge($out, $exchangers);
        }

        $fittings = [];
        $ports = self::ports($c);
        foreach ((array) ($c['connections'] ?? []) as $key => $size) {
            $size = trim((string) $size);
            if ($size === '' || isset($ports[$key])) continue;   // un piquage détaillé (« ports ») remplace la ligne simple de même fonction
            $fittings[] = self::fitting_line((string) $key, $size, null, '');
        }
        foreach ($ports as $key => $list) {
            foreach ($list as $p) $fittings[] = self::fitting_line((string) $key, $p['size'], $p['qty'], $p['height']);
        }
        $flange = trim((string) ($c['inspection_flange'] ?? ''));
        if ($flange !== '') $fittings[] = '* ' . __('Inspection flange', 'creation-reservoir') . ' Ø ' . $flange . ' mm';
        if ($fittings) {
            $out[] = __('Fittings', 'creation-reservoir') . $sep;
            $out = array_merge($out, $fittings);
        }

        return implode("\n", $out);
    }

    /** Nombre sans zéros inutiles ('' si absent ou non numérique) : 191.2, 200, 1430. */
    private static function num($v) {
        if ($v === null || $v === '' || !is_numeric($v)) return '';
        return (string) (float) $v;
    }

    /** « AISI 316L (1.4404) » → « Acier inoxydable AISI 316L (1.4404) » ; autre matériau : valeur du JSON telle quelle. */
    private static function material($material) {
        if (preg_match('/^AISI\b/i', $material)) return __('Stainless steel', 'creation-reservoir') . ' ' . $material;
        return $material;
    }

    /**
     * « Rigid PU (50mm) + PVC » + épaisseur 50 → « Isolation rigide polyuréthane PU 50 mm + PVC ».
     * Chaque élément séparé par « + » est traduit s'il est connu, sinon laissé tel quel ; l'épaisseur du JSON est ajoutée au 1er.
     */
    private static function insulation($type, $thickness) {
        $type = trim($type);
        if ($type === '') return '';
        $known = [
            'rigid pu' => __('Rigid polyurethane PU', 'creation-reservoir'),
            'pvc'      => 'PVC',
            'abs'      => 'ABS',
        ];
        $parts = [];
        foreach (explode('+', $type) as $i => $part) {
            $part = trim(preg_replace('/\(\s*\d+(?:[.,]\d+)?\s*mm\s*\)/i', '', $part));
            if ($part === '') continue;
            $text = $known[strtolower($part)] ?? $part;
            if ($i === 0 && $thickness !== '') $text .= ' ' . $thickness . ' mm';
            $parts[] = $text;
        }
        return implode(' + ', $parts);
    }

    /**
     * Piquages détaillés du JSON : « ports » = liste de {function, size, qty, height_mm}. Seules les valeurs saisies sont reprises
     * (quantité et hauteur facultatives, jamais déduites). Retourne [fonction => [['size','qty','height'], …]] dans l'ordre de saisie.
     */
    private static function ports(array $c) {
        $out = [];
        if (!is_array($c['ports'] ?? null)) return $out;
        foreach ($c['ports'] as $p) {
            if (!is_array($p)) continue;
            $fn = trim((string) ($p['function'] ?? ''));
            if ($fn === '') continue;
            $qty = isset($p['qty']) && is_numeric($p['qty']) && (int) $p['qty'] > 0 ? (int) $p['qty'] : null;
            $out[$fn][] = ['size' => trim((string) ($p['size'] ?? '')), 'qty' => $qty, 'height' => self::num($p['height_mm'] ?? null)];
        }
        return $out;
    }

    /** Ligne de raccord : « * 2 Manchons 1½" pour corps de chauffe et raccordement – hauteur 840 mm ». Quantité absente : nom au singulier, sans nombre. */
    private static function fitting_line($key, $size, $qty, $height) {
        $size = $size !== '' && class_exists('ISPAG_Price_List_Check') ? ISPAG_Price_List_Check::inch($size) : $size;   // 1"½ -> 1½"
        $suffix = '';
        $defs = class_exists('ISPAG_Reference_Tables') ? ISPAG_Reference_Tables::connection_functions() : [];
        if (isset($defs[$key])) {
            // Liste « Connection functions » (Reference tables) : accessoire = simple mention ; piquage = quantité, nom (pluriel si > 1), Ø, suite
            $def = $defs[$key];
            if ($def['kind'] === 'accessory') return '* ' . $def['name'];
            $noun = ($qty && $qty > 1 && $def['plural'] !== '') ? $def['plural'] : $def['name'];
            $suffix = $def['suffix'];
        } else {
            // Fonction hors liste : libellé connu, saisie libre telle quelle, sinon clé lisible ; jamais deviné
            $labels = self::connection_labels();
            $noun = $labels[$key] ?? (preg_match('/^[a-z0-9_]+$/', $key) ? ucfirst(str_replace('_', ' ', $key)) : $key);
        }
        $line = '* ' . ($qty ? $qty . ' ' : '') . $noun . ($size !== '' ? ' ' . $size : '') . ($suffix !== '' ? ' ' . $suffix : '');
        if ($height !== '') $line .= ' (' . __('Height', 'creation-reservoir') . ' ' . $height . ' mm)';
        return $line;
    }

    /** Fonctions proposées dans le formulaire de la fiche : clé => ['label' => nom traduit, 'kind' => port|accessory] (liste Reference tables → Connection functions). */
    public static function function_options() {
        $out = [];
        foreach (class_exists('ISPAG_Reference_Tables') ? ISPAG_Reference_Tables::connection_functions() : [] as $k => $d) $out[$k] = ['label' => $d['name'], 'kind' => $d['kind']];
        if (!$out) foreach (self::connection_labels() as $k => $label) $out[$k] = ['label' => $label, 'kind' => 'port'];
        return $out;
    }

    private static function connection_labels() {
        return [
            'cold_water_in_u_hot_out' => __('Cold water inlet / hot water outlet', 'creation-reservoir'),
            'recirculation'           => __('Recirculation', 'creation-reservoir'),
            'drain'                   => __('Drain', 'creation-reservoir'),
            'service'                 => __('Service connection', 'creation-reservoir'),
            'anode'                   => __('Anode', 'creation-reservoir'),
            'sensor'                  => __('Sensor', 'creation-reservoir'),
            'electric_heater'         => __('Electric heater', 'creation-reservoir'),
            'hp_exchanger'            => __('Heat pump exchanger', 'creation-reservoir'),
            'hp_and_solar_exchangers' => __('Heat pump and solar exchangers', 'creation-reservoir'),
            'primary_exchanger'       => __('Primary exchanger', 'creation-reservoir'),
            'upper_exchanger'         => __('Upper exchanger', 'creation-reservoir'),
            'lower_solar_exchanger'   => __('Lower exchanger (solar)', 'creation-reservoir'),
            'exchangers'              => __('Exchangers', 'creation-reservoir'),
            'heating_and_service'     => __('Heating and service', 'creation-reservoir'),
            'system_in_out'           => __('System flow / return', 'creation-reservoir'),
            'vent_safety'             => __('Vent / safety', 'creation-reservoir'),
            'control_instruments'     => __('Control instruments', 'creation-reservoir'),
            'service_electric_heater' => __('Service / electric heater', 'creation-reservoir'),
        ];
    }
}
