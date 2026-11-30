<?php
defined('ABSPATH') || exit;

/**
 * Icônes fournies avec le plugin pour les types d'articles (assets/img/article-types/*.svg).
 * Seules images de type affichées dans l'application. L'image chargée sur le type (Reference tables → Article types → Image) sert uniquement à la liste de prix PDF.
 * Correspondance par icône choisie sur le type (Reference tables → « Plugin icon »), sinon par Id de type (base de production), sinon par le code « prestation » (Product / Isol / Welding / div).
 */
class ISPAG_Type_Icons {

    /** Id du type => nom du fichier (sans .svg). */
    const BY_TYPE_ID = [
        1   => 'special-tanks',
        2   => 'insulation',
        3   => 'onsite-welding',
        4   => 'heating-elements',
        5   => 'plate-exchanger',
        6   => 'water-heater-ret',
        7   => 'water-heater-thermostar',
        8   => 'consumable',
        9   => 'water-heater-rhls',
        10  => 'water-heater-multi',
        12  => 'energy-accumulator-pf',
        13  => 'div',
        200 => 'insulation-added-value',
        500 => 'plate-exchanger-accessories',
    ];

    /** Code « prestation » => icône générique. */
    const BY_SERVICE = [
        'Product' => 'special-tanks',
        'Isol'    => 'insulation',
        'Welding' => 'onsite-welding',
        'div'     => 'div',
    ];

    /** Noms (sans .svg) des icônes fournies avec le plugin, par ordre alphabétique. */
    public static function available() {
        $names = [];
        foreach ((array) glob(dirname(__DIR__) . '/assets/img/article-types/*.svg') as $f) $names[] = basename($f, '.svg');
        sort($names);
        return $names;
    }

    /**
     * Nom de fichier de l'icône d'un type (objet ou tableau avec Id et prestation, et si possible icon), ou '' si aucune.
     * Ordre : icône choisie sur le type (colonne icon), sinon celle de son type parent, puis par Id de type, puis par code « prestation ».
     */
    public static function name($type) {
        $type = (array) $type;
        $icon = (string) ($type['icon'] ?? '');
        $id   = (int) ($type['Id'] ?? 0);
        if ($icon === '' && $id && class_exists('ISPAG_Reference_Tables') && ISPAG_Reference_Tables::has_type_parent()) {
            // Sous-famille sans icône choisie : celle de son parent ; sans correspondance propre par Id, l'icône que le parent affiche
            $tree   = ISPAG_Reference_Tables::type_tree();
            $parent = (int) ($tree[$id]['parent'] ?? 0);
            if ($parent) {
                $icon = (string) $tree[$parent]['icon'];
                if ($icon === '' && !isset(self::BY_TYPE_ID[$id])) {
                    return self::name(['Id' => $parent, 'icon' => '', 'prestation' => $tree[$parent]['prestation']]);
                }
            }
        }
        if ($icon !== '' && preg_match('/^[a-z0-9\-]+$/', $icon) && is_readable(dirname(__DIR__) . '/assets/img/article-types/' . $icon . '.svg')) return $icon;
        if (isset(self::BY_TYPE_ID[$id])) return self::BY_TYPE_ID[$id];
        $svc = (string) ($type['prestation'] ?? '');
        return self::BY_SERVICE[$svc] ?? '';
    }

    /** URL de l'icône fournie, ou '' si aucune. */
    public static function url($type) {
        $name = self::name($type);
        if ($name === '') return '';
        $url  = plugins_url('assets/img/article-types/' . $name . '.svg', __DIR__);
        $file = dirname(__DIR__) . '/assets/img/article-types/' . $name . '.svg';
        // Version = date du fichier : une icône modifiée est rechargée par le navigateur (même nom de fichier, sinon l'ancienne reste en cache).
        $ver  = is_readable($file) ? (int) filemtime($file) : 0;
        return $ver ? add_query_arg('v', $ver, $url) : $url;
    }

    /**
     * URL de l'image d'un type dans l'application : toujours l'icône fournie avec le plugin.
     * L'image de la médiathèque (colonne image) est réservée à la liste de prix PDF ; $size est conservé pour les appels existants.
     */
    public static function image_url($type, $size = 'thumbnail') {
        return self::url((array) $type);
    }
}
