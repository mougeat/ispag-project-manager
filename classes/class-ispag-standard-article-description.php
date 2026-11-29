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

        $fittings = [];
        $labels = self::connection_labels();
        foreach ((array) ($c['connections'] ?? []) as $key => $size) {
            $size = trim((string) $size);
            if ($size === '') continue;
            // Clé inconnue : libellé laissé tel quel (en anglais, lisible), jamais deviné
            $label = $labels[$key] ?? ucfirst(str_replace('_', ' ', (string) $key));
            $fittings[] = '* ' . $label . ' ' . $size;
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

    private static function connection_labels() {
        return [
            'cold_water_in_u_hot_out' => __('Cold water inlet / hot water outlet', 'creation-reservoir'),
            'recirculation'           => __('Recirculation', 'creation-reservoir'),
            'drain'                   => __('Drain', 'creation-reservoir'),
            'service'                 => __('Service connection', 'creation-reservoir'),
            'anode'                   => __('Anode', 'creation-reservoir'),
            'sensor'                  => __('Sensor', 'creation-reservoir'),
            'electric_heater'         => __('Electric heater', 'creation-reservoir'),
        ];
    }
}
