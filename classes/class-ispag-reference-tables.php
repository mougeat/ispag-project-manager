<?php
defined('ABSPATH') || exit;

/**
 * Éditeur des tables de référence ISPAG (menu ISPAG Settings → Reference tables).
 *
 * Un seul écran, un onglet par table, présentation identique : liste, formulaire d'ajout / modification, suppression.
 * Les tables sont déclarées dans un registre (filtre `ispag_reference_tables`) : chaque plugin déclare les siennes
 * (ce plugin : types de prestations, phases, statuts de phase, types de documents ; le CRM : étapes des deals,
 * statuts des leads, cycle de vie, motifs de refus). Une table absente de la base n'affiche pas d'onglet.
 *
 * Définition d'une table :
 *   'key' => [
 *     'title'       => 'Libellé de l'onglet',
 *     'table'       => 'nom_sans_prefixe',
 *     'pk'          => 'Id',
 *     'description' => 'aide affichée sous le titre',
 *     'order'       => 'colonne de tri',               // facultatif
 *     'columns'     => [ colonne => ['label','type','required','unique','list','help','options','default','readonly'] ],
 *     'usage'       => [ ['table' => 'x', 'column' => 'y', 'value' => 'key'|'pk', 'usermeta' => 'meta_key'?] ], // facultatif
 *     'on_change'   => callable,                        // facultatif : appelé après ajout / modification / suppression
 *     'sortable'    => true,                            // facultatif : glisser-déposer des lignes (la colonne 'order' doit être de type int ; elle est renumérotée 1, 2, 3…)
 *     'duplicable'  => true,                            // facultatif : lien « Duplicate » (copie placée juste après la ligne d'origine)
 *     'on_copy'     => callable($data, $row),           // facultatif : ajuste les valeurs d'une copie avant son enregistrement (même clés que $data)
 *     'bulk'        => ['colonne', …],                  // facultatif : colonnes modifiables en masse (cases à cocher + barre « With the selected rows »). Types : bool, select, supplier.
 *     'name_column' => 'colonne',                       // facultatif : colonne à laquelle « (copy) » est ajouté à la duplication (sinon la 1re colonne texte obligatoire)
 *   ]
 * Colonne avec 'no_copy' => true : remise à sa valeur par défaut dans une copie (ex. traductions, pastille matériau).
 * Types : text, textarea, key (identifiant technique unique), int, decimal, bool, color, css, select, media, datetime.
 * Droit requis : manage_options.
 */
class ISPAG_Reference_Tables {

    const PAGE  = 'ispag-reference-tables';
    const NONCE = 'ispag_reference_tables';

    public static function init() {
        add_action('admin_menu', [self::class, 'menu'], 30);
        add_action('admin_post_ispag_ref_save', [self::class, 'handle_save']);
        add_action('admin_post_ispag_ref_delete', [self::class, 'handle_delete']);
        add_action('admin_post_ispag_ref_duplicate', [self::class, 'handle_duplicate']);
        add_action('admin_post_ispag_ref_bulk', [self::class, 'handle_bulk']);
        add_action('wp_ajax_ispag_ref_reorder', [self::class, 'handle_reorder']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_action('init', [self::class, 'ensure_columns']);
        add_action('init', [self::class, 'ensure_families']);
        add_action('init', [self::class, 'ensure_connection_functions']);
        add_filter('ispag_default_supplier_for_type', [self::class, 'default_supplier_for_type'], 10, 2);
        add_filter('ispag_first_supplier_for_article', [self::class, 'first_supplier_for_article'], 10, 2);
    }

    /** Colonnes ajoutées aux types d'article : « fournisseur par défaut » et « choisissable par les utilisateurs sans droit de gestion ». */
    public static function ensure_columns() {
        if (get_option('ispag_ref_default_supplier_col') && get_option('ispag_ref_user_selectable_col') && get_option('ispag_ref_type_i18n_col') && get_option('ispag_ref_type_material_col') && get_option('ispag_ref_type_icon_col') && get_option('ispag_ref_type_price_list_col') && get_option('ispag_ref_type_desc_i18n_col') && get_option('ispag_ref_type_sketch_col') && get_option('ispag_ref_type_family_col') && get_option('ispag_ref_type_parent_col') && get_option('ispag_ref_type_pl_cont_col') && get_option('ispag_ref_type_pl_toc_col')) return;
        global $wpdb;
        $table = $wpdb->prefix . 'achats_type_prestations';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;
        // Icône du plugin choisie pour le type (nom de fichier sans .svg ; '' = automatique : par Id de type, puis par code « prestation »)
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'icon'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `icon` VARCHAR(60) NOT NULL DEFAULT ''");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'icon'")) {
            update_option('ispag_ref_type_icon_col', 1, true);
        }
        // Traductions de la description du type (JSON {"fr":"…","de":"…"}) : la description de base (colonne « description ») reste en anglais
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'description_i18n'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `description_i18n` LONGTEXT NULL");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'description_i18n'")) {
            update_option('ispag_ref_type_desc_i18n_col', 1, true);
        }
        // Case « Include in price list » : 0 par défaut (aucun type n'entre dans la liste de prix tant qu'on ne l'a pas coché)
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'in_price_list'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `in_price_list` TINYINT(1) NOT NULL DEFAULT 0");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'in_price_list'")) {
            update_option('ispag_ref_type_price_list_col', 1, true);
        }
        // Case « Continue on the same page » : le chapitre n'est pas forcé sur une page paire et suit le chapitre précédent sur la même page (liste de prix)
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'pl_continuous'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `pl_continuous` TINYINT(1) NOT NULL DEFAULT 0");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'pl_continuous'")) {
            update_option('ispag_ref_type_pl_cont_col', 1, true);
        }
        // Case « Show in the table of contents » (cochée par défaut) : décochée, le chapitre existe mais n'a pas de ligne dans le sommaire
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'pl_toc'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `pl_toc` TINYINT(1) NOT NULL DEFAULT 1");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'pl_toc'")) {
            update_option('ispag_ref_type_pl_toc_col', 1, true);
        }
        // Croquis du type (id médiathèque) pour la page « données techniques » de la liste de prix
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'sketch'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `sketch` BIGINT UNSIGNED NOT NULL DEFAULT 0");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'sketch'")) {
            update_option('ispag_ref_type_sketch_col', 1, true);
        }
        // Famille du type (liste « Articles standard » : première ligne de sélection) : clé de ISPAG_Reference_Tables::families(), '' = Autres
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'family'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `family` VARCHAR(20) NOT NULL DEFAULT ''");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'family'")) {
            update_option('ispag_ref_type_family_col', 1, true);
        }
        // Type parent (sous-familles) : Id du type parent, 0 = type de premier niveau. Deux niveaux au maximum.
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'parent_id'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `parent_id` INT UNSIGNED NOT NULL DEFAULT 0");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'parent_id'")) {
            update_option('ispag_ref_type_parent_col', 1, true);
        }
        // Pastille « matériau » affichée sur l'icône du type dans la fenêtre de choix ('' = aucune, 'v4a', 'v2a', 'enamel', 's235jr')
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'material'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `material` VARCHAR(20) NOT NULL DEFAULT ''");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'material'")) {
            update_option('ispag_ref_type_material_col', 1, true);
        }
        // Traductions du nom du type (JSON {"fr":"…","de":"…","it":"…"}) : le nom de base (colonne « type ») reste en anglais
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'type_i18n'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `type_i18n` LONGTEXT NULL");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'type_i18n'")) {
            update_option('ispag_ref_type_i18n_col', 1, true);
        }
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'default_supplier_id'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `default_supplier_id` INT UNSIGNED NOT NULL DEFAULT 0");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'default_supplier_id'")) {
            update_option('ispag_ref_default_supplier_col', 1, true);
        }
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'user_selectable'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `user_selectable` TINYINT(1) NOT NULL DEFAULT 0");
            // Les types existants restent choisissables (comportement actuel) ; l'administrateur décoche ensuite ceux à réserver
            $wpdb->query("UPDATE `{$table}` SET user_selectable = 1");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'user_selectable'")) {
            update_option('ispag_ref_user_selectable_col', 1, true);
        }
    }

    // ------------------------------------------------------------------ Noms traduits (types d'article)

    /** La colonne type_i18n existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_i18n() {
        return (bool) get_option('ispag_ref_type_i18n_col');
    }

    /**
     * Fragment SQL à ajouter à un SELECT pour récupérer les traductions du nom du type.
     * $alias : alias de achats_type_prestations dans la requête ('' si aucun). Colonne absente : NULL (le nom de base est alors utilisé).
     */
    public static function type_i18n_select($alias = '') {
        $col = ($alias !== '' ? $alias . '.' : '') . 'type_i18n';
        return self::has_type_i18n() ? $col . ' AS type_i18n' : 'NULL AS type_i18n';
    }

    // ------------------------------------------------------------------ Icône du plugin (types d'article)

    /** La colonne icon existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_icon() {
        return (bool) get_option('ispag_ref_type_icon_col');
    }

    /** Fragment SQL pour récupérer l'icône choisie d'un type ; colonne absente : chaîne vide (icône automatique). */
    public static function type_icon_select($alias = '') {
        return self::has_type_icon() ? ($alias !== '' ? $alias . '.' : '') . 'icon AS icon' : "'' AS icon";
    }

    /**
     * Duplication d'un type : sans image choisie, l'icône affichée venait de l'Id de l'original (ou de son code « prestation »),
     * ce que la copie n'a pas : on fixe donc l'icône de l'original sur la copie.
     */
    public static function copy_type_icon(array $data, $row) {
        if (self::has_type_icon() && array_key_exists('icon', $data) && empty($row->image) && (string) ($row->icon ?? '') === '' && class_exists('ISPAG_Type_Icons')) {
            $data['icon'] = ISPAG_Type_Icons::name($row);
        }
        return $data;
    }

    /** Choix du champ « Plugin icon » : automatique + icônes fournies. */
    private static function icon_options() {
        $opts = ['' => '— Automatic —'];
        if (class_exists('ISPAG_Type_Icons')) foreach (ISPAG_Type_Icons::available() as $n) $opts[$n] = $n;
        return $opts;
    }

    // ------------------------------------------------------------------ Pastille matériau (types d'article)

    /** La colonne description_i18n existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_description_i18n() {
        return (bool) get_option('ispag_ref_type_desc_i18n_col');
    }

    /** Alias SQL de la colonne description_i18n ('' si l'alias est vide) ; colonne absente : NULL. */
    public static function type_description_i18n_select($alias = '') {
        return self::has_type_description_i18n() ? ($alias !== '' ? $alias . '.' : '') . 'description_i18n AS description_i18n' : 'NULL AS description_i18n';
    }

    /**
     * Description d'un type d'article dans la langue demandée (langue de la page par défaut).
     * Ordre : traduction saisie → description de base (anglais). Pas de repli gettext : c'est un texte libre.
     * @param string            $description Description de base (colonne « description »)
     * @param string|array|null $i18n        Contenu de la colonne description_i18n (JSON ou tableau langue => texte)
     */
    public static function localize_description($description, $i18n = null, $lang = '') {
        $lang = $lang !== '' ? strtolower($lang) : self::current_lang();
        $map  = is_array($i18n) ? $i18n : (is_string($i18n) && $i18n !== '' ? json_decode($i18n, true) : []);
        if (is_array($map) && isset($map[$lang]) && trim((string) $map[$lang]) !== '') {
            return trim((string) $map[$lang]);
        }
        return trim((string) $description);
    }

    /** La colonne sketch existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_sketch() {
        return (bool) get_option('ispag_ref_type_sketch_col');
    }

    /** La colonne pl_toc existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_toc() {
        return (bool) get_option('ispag_ref_type_pl_toc_col');
    }

    /** La colonne pl_continuous existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_continuous() {
        return (bool) get_option('ispag_ref_type_pl_cont_col');
    }

    /** La colonne in_price_list existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_price_list() {
        return (bool) get_option('ispag_ref_type_price_list_col');
    }

    /**
     * Ids des types d'article à intégrer à la liste de prix : case « Include in price list » cochée ET type choisissable
     * par tous (« Selectable by all users » coché ; un type réservé aux gestionnaires n'est pas publié).
     * Colonne pas encore créée : liste vide (rien n'est publié par défaut).
     */
    public static function price_list_type_ids() {
        if (!self::has_type_price_list()) return [];
        global $wpdb;
        $table = $wpdb->prefix . 'achats_type_prestations';
        $where = 'in_price_list = 1';
        if (self::has_user_selectable()) $where .= ' AND user_selectable = 1';
        return array_map('intval', (array) $wpdb->get_col("SELECT Id FROM `{$table}` WHERE {$where} ORDER BY sort ASC, Id ASC"));
    }

    /** La colonne user_selectable existe-t-elle ? (créée par ensure_columns) */
    public static function has_user_selectable() {
        return (bool) get_option('ispag_ref_user_selectable_col');
    }

    // ------------------------------------------------------------------ Sous-familles (type parent)

    /** La colonne parent_id existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_parent() {
        return (bool) get_option('ispag_ref_type_parent_col');
    }

    private static $tree = null;
    private static $order = null;

    /**
     * Arbre des types : Id => ['parent' => Id du parent valide ou 0, 'icon' => icône choisie, 'image' => id média, 'sketch' => id média, 'prestation' => code « prestation »].
     * Un parent introuvable (type supprimé), lui-même ou lui-même sous-famille est ignoré : le type compte alors comme type de premier niveau.
     * Mis en cache pour la requête ; self::reset_type_tree() après une modification.
     */
    public static function type_tree() {
        if (self::$tree !== null) return self::$tree;
        global $wpdb;
        $table = $wpdb->prefix . 'achats_type_prestations';
        $cols  = ['Id', 'image', 'prestation'];
        foreach (['parent_id' => self::has_type_parent(), 'icon' => self::has_type_icon(), 'sketch' => self::has_type_sketch()] as $c => $ok) if ($ok) $cols[] = $c;
        $raw = [];
        foreach ((array) $wpdb->get_results('SELECT `' . implode('`, `', $cols) . '` FROM `' . $table . '`') as $r) {
            $raw[(int) $r->Id] = ['parent' => (int) ($r->parent_id ?? 0), 'icon' => (string) ($r->icon ?? ''), 'image' => (int) ($r->image ?? 0), 'sketch' => (int) ($r->sketch ?? 0), 'prestation' => (string) ($r->prestation ?? '')];
        }
        $tree = $raw;
        foreach ($raw as $id => $n) {
            $p = $n['parent'];
            if ($p === $id || !isset($raw[$p]) || $raw[$p]['parent'] !== 0) $tree[$id]['parent'] = 0;
        }
        return self::$tree = $tree;
    }

    /** Vide les caches de type_tree() et de l'ordre des types (après une modification, et pour les tests). */
    public static function reset_type_tree() {
        self::$tree  = null;
        self::$order = null;
    }

    /** Id du parent d'un type (0 = type de premier niveau). */
    public static function parent_of($type_id) {
        return (int) (self::type_tree()[(int) $type_id]['parent'] ?? 0);
    }

    /** Ids des sous-familles d'un type, dans l'ordre d'affichage (sort puis Id). */
    public static function children_of($type_id) {
        $type_id = (int) $type_id;
        $out = [];
        foreach (self::type_order() as $id) if (self::parent_of($id) === $type_id && $id !== $type_id) $out[] = $id;
        return $out;
    }

    /** Ids de tous les types dans l'ordre d'affichage (colonne sort puis Id). */
    private static function type_order() {
        if (self::$order === null) {
            global $wpdb;
            self::$order = array_map('intval', (array) $wpdb->get_col('SELECT Id FROM `' . $wpdb->prefix . 'achats_type_prestations` ORDER BY sort ASC, Id ASC'));
        }
        return self::$order;
    }

    /**
     * Valeur d'un champ d'un type ('icon', 'image' ou 'sketch') : la sienne, sinon celle de son parent.
     * Retourne '' / 0 si ni l'un ni l'autre n'en a.
     */
    public static function inherited($type_id, $field) {
        $tree = self::type_tree();
        $type_id = (int) $type_id;
        if (!isset($tree[$type_id]) || !in_array($field, ['icon', 'image', 'sketch'], true)) return $field === 'icon' ? '' : 0;
        $own = $tree[$type_id][$field];
        if ($own !== '' && $own !== 0) return $own;
        $p = $tree[$type_id]['parent'];
        return $p ? $tree[$p][$field] : $own;
    }

    /** Choix du champ « Parent type » : aucun + types de premier niveau (nom de base). */
    private static function parent_options() {
        $opts = ['0' => '— None (top level) —'];
        if (!self::has_type_parent()) return $opts;
        global $wpdb;
        foreach ((array) $wpdb->get_results('SELECT Id, type FROM `' . $wpdb->prefix . 'achats_type_prestations` WHERE parent_id = 0 ORDER BY sort ASC, Id ASC') as $r) {
            $opts[(string) (int) $r->Id] = (string) $r->type;
        }
        return $opts;
    }

    /**
     * Message d'erreur si le type $id ne peut pas avoir le parent $parent, '' sinon.
     * Règles : pas lui-même ; le parent doit être de premier niveau ; un type qui a déjà des sous-familles ne peut pas devenir sous-famille.
     */
    public static function parent_error($id, $parent) {
        $id = (int) $id; $parent = (int) $parent;
        if ($parent === 0) return '';
        if ($id && $parent === $id) return 'A type cannot be its own parent.';
        global $wpdb;
        $table = $wpdb->prefix . 'achats_type_prestations';
        if ((int) $wpdb->get_var($wpdb->prepare("SELECT parent_id FROM `{$table}` WHERE Id = %d", $parent)) !== 0) return 'The parent must be a top-level type (sub-families have only one level).';
        if ($id && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$table}` WHERE parent_id = %d", $id)) > 0) return 'This type already has sub-families: it cannot become a sub-family itself.';
        return '';
    }

    /** La colonne family existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_family() {
        return (bool) get_option('ispag_ref_type_family_col');
    }

    /** Fragment SQL pour récupérer la famille d'un type ; colonne absente : chaîne vide (tous les types sont dans « Autres »). */
    public static function type_family_select($alias = '') {
        return self::has_type_family() ? ($alias !== '' ? $alias . '.' : '') . 'family AS family' : "'' AS family";
    }

    /** Familles d'origine (clé => nom de base, en anglais) : reprises dans la table « Article families » à sa création, et utilisées tant qu'elle n'existe pas. */
    public static function default_families() {
        return [
            'tank'       => 'Custom tanks',
            'dhw'        => 'Domestic hot water',
            'energy'     => 'Energy and cold storage',
            'exchangers' => 'Heat exchangers',
            'services'   => 'Services',
        ];
    }

    /** Mémoire de families() pour la durée de la requête (vidée quand la table des familles change). */
    // ---------------------------------------------------------------- Fonctions des piquages / accessoires (configuration technique des articles standard)

    private static $fn_cache = null;

    public static function reset_connection_functions() {
        self::$fn_cache = null;
    }

    /**
     * Lignes d'origine de la liste « Connection functions » : [clé, genre, nom, traductions, pluriel, traductions du pluriel, suffixe, traductions du suffixe].
     * Genre : port = piquage (diamètre, quantité, hauteur) ; accessory = simple mention dans la description.
     * Traductions DE / IT / accessoires ajoutées par Claude : à relire.
     */
    public static function default_connection_functions() {
        return [
            ['inlet', 'port', 'Inlet', ['fr' => 'Entrée', 'de' => 'Eingang', 'it' => 'Ingresso'], 'Inlets', ['fr' => 'Entrées', 'de' => 'Eingänge', 'it' => 'Ingressi']],
            ['outlet', 'port', 'Outlet', ['fr' => 'Sortie', 'de' => 'Ausgang', 'it' => 'Uscita'], 'Outlets', ['fr' => 'Sorties', 'de' => 'Ausgänge', 'it' => 'Uscite']],
            ['inlet_outlet', 'port', 'Inlet / outlet', ['fr' => 'Entrée / sortie', 'de' => 'Eingang / Ausgang', 'it' => 'Ingresso / uscita'],
                'Inlets / outlets', ['fr' => 'Entrées / sorties', 'de' => 'Eingänge / Ausgänge', 'it' => 'Ingressi / uscite']],
            ['sensor', 'port', 'Sensor', ['fr' => 'Sonde', 'de' => 'Fühler', 'it' => 'Sonda'], 'Sensors', ['fr' => 'Sondes', 'de' => 'Fühler', 'it' => 'Sonde']],
            ['thermometer', 'port', 'Thermometer', ['fr' => 'Thermomètre', 'de' => 'Thermometer', 'it' => 'Termometro'], 'Thermometers', ['fr' => 'Thermomètres', 'de' => 'Thermometer', 'it' => 'Termometri']],
            ['heating_and_service', 'port', 'Sleeve', ['fr' => 'Manchon', 'de' => 'Muffe', 'it' => 'Manicotto'], 'Sleeves', ['fr' => 'Manchons', 'de' => 'Muffen', 'it' => 'Manicotti'],
                'for heating element and connection', ['fr' => 'pour corps de chauffe et raccordement', 'de' => 'für Heizeinsatz und Anschluss', 'it' => 'per corpo riscaldante e raccordo']],
            ['drain', 'port', 'Drain', ['fr' => 'Vidange', 'de' => 'Entleerung', 'it' => 'Scarico'], 'Drains', ['fr' => 'Vidanges', 'de' => 'Entleerungen', 'it' => 'Scarichi']],
            ['anode', 'port', 'Anode', ['fr' => 'Anode', 'de' => 'Anode', 'it' => 'Anodo'], 'Anodes', ['fr' => 'Anodes', 'de' => 'Anoden', 'it' => 'Anodi']],
            ['recirculation', 'port', 'Recirculation connection', ['fr' => 'Raccord de circulation', 'de' => 'Zirkulationsanschluss', 'it' => 'Raccordo di ricircolo'],
                'Recirculation connections', ['fr' => 'Raccords de circulation', 'de' => 'Zirkulationsanschlüsse', 'it' => 'Raccordi di ricircolo']],
            ['service', 'port', 'Service connection', ['fr' => 'Raccord de service', 'de' => 'Serviceanschluss', 'it' => 'Raccordo di servizio'],
                'Service connections', ['fr' => 'Raccords de service', 'de' => 'Serviceanschlüsse', 'it' => 'Raccordi di servizio']],
            ['electric_heater', 'port', 'Electric heater', ['fr' => 'Corps de chauffe électrique', 'de' => 'Elektro-Heizeinsatz', 'it' => 'Resistenza elettrica'],
                'Electric heaters', ['fr' => 'Corps de chauffe électriques', 'de' => 'Elektro-Heizeinsätze', 'it' => 'Resistenze elettriche']],
            ['inspection_flange', 'port', 'Inspection flange', ['fr' => 'Bride de révision', 'de' => 'Revisionsflansch', 'it' => "Flangia d'ispezione"],
                'Inspection flanges', ['fr' => 'Brides de révision', 'de' => 'Revisionsflansche', 'it' => "Flange d'ispezione"]],
            ['bent_tube', 'accessory', 'Bent tube', ['fr' => 'Tube coudé', 'de' => 'Gebogenes Rohr', 'it' => 'Tubo curvo']],
            ['deflector_plate', 'accessory', 'Deflector plate', ['fr' => 'Tôle de déflexion', 'de' => 'Prallblech', 'it' => 'Lamiera deflettrice']],
            ['cold_water_in_u_hot_out', 'port', 'Cold water inlet / hot water outlet', ['fr' => 'Entrée eau froide / sortie ECS', 'de' => 'Kaltwassereintritt / Warmwasseraustritt', 'it' => 'Ingresso acqua fredda / uscita ACS']],
            ['cold_water_in', 'port', 'Cold water', ['fr' => 'Eau froide', 'de' => 'Kaltwasser', 'it' => 'Acqua fredda']],
            ['hot_water_out', 'port', 'Hot water', ['fr' => 'Eau chaude', 'de' => 'Warmwasser', 'it' => 'Acqua calda']],
            ['hp_exchanger', 'port', 'Heat pump exchanger', ['fr' => 'Échangeur PAC', 'de' => 'Wärmetauscher WP', 'it' => 'Scambiatore pompa di calore']],
            ['hp_and_solar_exchangers', 'port', 'Heat pump and solar exchangers', ['fr' => 'Échangeurs PAC et solaire', 'de' => 'Wärmetauscher WP und Solar', 'it' => 'Scambiatori pompa di calore e solare']],
            ['primary_exchanger', 'port', 'Primary exchanger', ['fr' => 'Échangeur primaire', 'de' => 'Primärwärmetauscher', 'it' => 'Scambiatore primario']],
            ['upper_exchanger', 'port', 'Upper exchanger', ['fr' => 'Échangeur haut', 'de' => 'Oberer Wärmetauscher', 'it' => 'Scambiatore superiore']],
            ['lower_solar_exchanger', 'port', 'Lower exchanger (solar)', ['fr' => 'Échangeur bas (solaire)', 'de' => 'Unterer Wärmetauscher (Solar)', 'it' => 'Scambiatore inferiore (solare)']],
            ['exchangers', 'port', 'Exchangers', ['fr' => 'Échangeurs', 'de' => 'Wärmetauscher', 'it' => 'Scambiatori']],
            ['system_in_out', 'port', 'System flow / return', ['fr' => 'Départ / retour installation', 'de' => 'Vor- / Rücklauf Anlage', 'it' => 'Mandata / ritorno impianto']],
            ['vent_safety', 'port', 'Vent / safety', ['fr' => 'Purge / sécurité', 'de' => 'Entlüftung / Sicherheit', 'it' => 'Sfiato / sicurezza']],
            ['control_instruments', 'port', 'Control instruments', ['fr' => 'Instruments de contrôle', 'de' => 'Kontrollinstrumente', 'it' => 'Strumenti di controllo']],
            ['service_electric_heater', 'port', 'Service / electric heater', ['fr' => 'Service / corps de chauffe électrique', 'de' => 'Service / Elektro-Heizeinsatz', 'it' => 'Servizio / resistenza elettrica']],
        ];
    }

    /** Crée la table « Connection functions » (Reference tables) et la remplit avec les fonctions d'origine, une seule fois. */
    public static function ensure_connection_functions() {
        if (get_option('ispag_ref_conn_functions_table')) {
            self::add_missing_connection_functions();
            self::rename_water_functions();
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'achats_connection_functions';
        $wpdb->query("CREATE TABLE IF NOT EXISTS `{$table}` (
            `Id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `slug` VARCHAR(60) NOT NULL,
            `kind` VARCHAR(12) NOT NULL DEFAULT 'port',
            `name` VARCHAR(150) NOT NULL,
            `name_i18n` LONGTEXT NULL,
            `plural` VARCHAR(150) NOT NULL DEFAULT '',
            `plural_i18n` LONGTEXT NULL,
            `suffix` VARCHAR(200) NOT NULL DEFAULT '',
            `suffix_i18n` LONGTEXT NULL,
            `sort` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`Id`),
            UNIQUE KEY `slug` (`slug`)
        ) " . $wpdb->get_charset_collate());
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;
        if (!(int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`")) {
            $i = 0;
            foreach (self::default_connection_functions() as $r) {
                $wpdb->insert($table, [
                    'slug' => $r[0], 'kind' => $r[1], 'name' => $r[2], 'name_i18n' => wp_json_encode($r[3], JSON_UNESCAPED_UNICODE),
                    'plural' => $r[4] ?? '', 'plural_i18n' => isset($r[5]) ? wp_json_encode($r[5], JSON_UNESCAPED_UNICODE) : null,
                    'suffix' => $r[6] ?? '', 'suffix_i18n' => isset($r[7]) ? wp_json_encode($r[7], JSON_UNESCAPED_UNICODE) : null,
                    'sort' => ++$i,
                ]);
            }
        }
        update_option('ispag_ref_conn_functions_table', 1, true);
        update_option('ispag_ref_conn_functions_added', self::ADDED_CONNECTION_FUNCTIONS, true);
        self::reset_connection_functions();
    }

    /** Fonctions ajoutées après la création de la table : insérées une fois sur une table existante (jamais réinsérées si l'utilisateur les supprime). */
    const ADDED_CONNECTION_FUNCTIONS = ['thermometer', 'inlet_outlet', 'inspection_flange', 'cold_water_in', 'hot_water_out'];

    private static function add_missing_connection_functions() {
        $done = (array) get_option('ispag_ref_conn_functions_added', []);
        $todo = array_diff(self::ADDED_CONNECTION_FUNCTIONS, $done);
        if (!$todo) return;
        global $wpdb;
        $table = $wpdb->prefix . 'achats_connection_functions';
        foreach (self::default_connection_functions() as $r) {
            if (!in_array($r[0], $todo, true)) continue;
            if ($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$table}` WHERE slug = %s", $r[0]))) continue;
            // Placée juste après la fonction qui la précède dans la liste d'origine (sinon en fin de liste)
            $defaults = array_column(self::default_connection_functions(), 0);
            $prev     = $defaults[array_search($r[0], $defaults, true) - 1] ?? '';
            $sort     = $prev !== '' ? $wpdb->get_var($wpdb->prepare("SELECT sort FROM `{$table}` WHERE slug = %s", $prev)) : null;
            if ($sort !== null) {
                $wpdb->query($wpdb->prepare("UPDATE `{$table}` SET sort = sort + 1 WHERE sort > %d", (int) $sort));
                $sort = (int) $sort + 1;
            } else {
                $sort = (int) $wpdb->get_var("SELECT COALESCE(MAX(sort), 0) FROM `{$table}`") + 1;
            }
            $wpdb->insert($table, [
                'slug' => $r[0], 'kind' => $r[1], 'name' => $r[2], 'name_i18n' => wp_json_encode($r[3], JSON_UNESCAPED_UNICODE),
                'plural' => $r[4] ?? '', 'plural_i18n' => isset($r[5]) ? wp_json_encode($r[5], JSON_UNESCAPED_UNICODE) : null,
                'suffix' => $r[6] ?? '', 'suffix_i18n' => isset($r[7]) ? wp_json_encode($r[7], JSON_UNESCAPED_UNICODE) : null,
                'sort' => $sort,
            ]);
        }
        update_option('ispag_ref_conn_functions_added', array_values(array_unique(array_merge($done, $todo))), true);
        self::reset_connection_functions();
    }

    /**
     * 11.12.2026 : « Entrée eau froide » / « Sortie eau chaude » renommées « Eau froide » / « Eau chaude » (demande de Cyril).
     * Une seule fois, et seulement si le libellé n'a pas déjà été modifié à la main dans Reference tables.
     */
    private static function rename_water_functions() {
        if (get_option('ispag_ref_conn_water_renamed')) return;
        global $wpdb;
        $table = $wpdb->prefix . 'achats_connection_functions';
        $defs  = [];
        foreach (self::default_connection_functions() as $r) $defs[$r[0]] = $r;
        foreach (['cold_water_in' => 'Cold water inlet', 'hot_water_out' => 'Hot water outlet'] as $slug => $old) {
            if (!isset($defs[$slug])) continue;
            $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}` SET name = %s, name_i18n = %s, plural = '', plural_i18n = NULL WHERE slug = %s AND name = %s",
                $defs[$slug][2], wp_json_encode($defs[$slug][3], JSON_UNESCAPED_UNICODE), $slug, $old
            ));
        }
        update_option('ispag_ref_conn_water_renamed', 1, true);
        self::reset_connection_functions();
    }

    /**
     * Fonctions de piquage / accessoires dans la langue demandée (langue active par défaut), dans l'ordre de la liste :
     * [clé => ['kind' => 'port'|'accessory', 'name' => …, 'plural' => …, 'suffix' => …]]. [] si la table n'existe pas encore.
     */
    public static function connection_functions($lang = '') {
        if (!get_option('ispag_ref_conn_functions_table')) return [];
        $lang = $lang !== '' ? strtolower($lang) : self::current_lang();
        if (self::$fn_cache === null) {
            global $wpdb;
            self::$fn_cache = (array) $wpdb->get_results("SELECT slug, kind, name, name_i18n, plural, plural_i18n, suffix, suffix_i18n FROM `{$wpdb->prefix}achats_connection_functions` ORDER BY sort ASC, Id ASC");
        }
        $out = [];
        foreach (self::$fn_cache as $r) {
            if ($r->slug === '') continue;
            $out[(string) $r->slug] = [
                'kind'   => $r->kind === 'accessory' ? 'accessory' : 'port',
                'name'   => self::localize($r->name, $r->name_i18n ?? null, $lang),
                'plural' => (string) $r->plural !== '' ? self::localize($r->plural, $r->plural_i18n ?? null, $lang) : '',
                'suffix' => (string) $r->suffix !== '' ? self::localize($r->suffix, $r->suffix_i18n ?? null, $lang) : '',
            ];
        }
        return $out;
    }

    private static $families_cache = null;

    public static function reset_families() {
        self::$families_cache = null;
    }

    /**
     * Crée la table « Article families » (Reference tables) et y reprend les 5 familles d'origine, une seule fois.
     * La colonne family des types est élargie (40 caractères) pour les clés des familles ajoutées.
     */
    public static function ensure_families() {
        if (get_option('ispag_ref_families_table')) return;
        global $wpdb;
        $table = $wpdb->prefix . 'achats_families';
        $wpdb->query("CREATE TABLE IF NOT EXISTS `{$table}` (
            `Id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `slug` VARCHAR(40) NOT NULL,
            `name` VARCHAR(100) NOT NULL,
            `name_i18n` LONGTEXT NULL,
            `sort` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`Id`),
            UNIQUE KEY `slug` (`slug`)
        ) " . $wpdb->get_charset_collate());
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;
        if (!(int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`")) {
            $i = 0;
            foreach (self::default_families() as $slug => $name) {
                $wpdb->insert($table, ['slug' => $slug, 'name' => $name, 'sort' => ++$i], ['%s', '%s', '%d']);
            }
        }
        $types = $wpdb->prefix . 'achats_type_prestations';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $types)) === $types && $wpdb->get_var("SHOW COLUMNS FROM `{$types}` LIKE 'family'")) {
            $wpdb->query("ALTER TABLE `{$types}` MODIFY `family` VARCHAR(40) NOT NULL DEFAULT ''");
        }
        update_option('ispag_ref_families_table', 1, true);
        self::reset_families();
    }

    /**
     * Familles proposées pour regrouper les types d'article (clé => libellé dans la langue du visiteur), dans l'ordre d'affichage.
     * Elles se modifient dans Reference tables → Article families. La clé « other » est réservée : elle regroupe les types sans famille.
     */
    public static function families() {
        if (self::$families_cache !== null) return self::$families_cache;
        global $wpdb;
        $out = [];
        if (get_option('ispag_ref_families_table')) {
            foreach ((array) $wpdb->get_results("SELECT slug, name, name_i18n FROM `{$wpdb->prefix}achats_families` ORDER BY sort ASC, Id ASC") as $r) {
                if ($r->slug === '' || $r->slug === 'other') continue;
                $out[(string) $r->slug] = self::localize($r->name, $r->name_i18n ?? null);
            }
        } else {
            foreach (self::default_families() as $slug => $name) $out[$slug] = self::localize($name);
        }
        return self::$families_cache = $out;
    }

    /** Libellé de la famille « sans famille ». */
    public static function family_other_label() {
        return __('Other', 'creation-reservoir');
    }

    /** La colonne material existe-t-elle ? (créée par ensure_columns) */
    public static function has_type_material() {
        return (bool) get_option('ispag_ref_type_material_col');
    }

    /** Fragment SQL pour récupérer le matériau d'un type ; colonne absente : chaîne vide (aucune pastille). */
    public static function type_material_select($alias = '') {
        return self::has_type_material() ? ($alias !== '' ? $alias . '.' : '') . 'material AS material' : "'' AS material";
    }

    /**
     * Pastille d'un matériau : ['label' => texte, 'class' => suffixe CSS, 'bg' => couleur de fond], ou null (aucune pastille).
     * S235JR : désignation de l'acier des accus (non traduite) ; V4A : inox 316L, désignation courante de l'inox des produits ISPAG (non traduite) ;
     * V2A : inox 304 (1.4301), pour distinguer les types qui ne sont pas en 316L (Cyril, 13.12.2026) ; Enamel : traduit (FR Émail, DE Emaille, IT Smalto).
     */
    public static function material_badge($material) {
        switch ((string) $material) {
            case 'v4a':    return ['label' => 'V4A', 'class' => 'v4a', 'bg' => '#334155'];                                   // inox 316L : gris acier foncé
            case 'v2a':    return ['label' => 'V2A', 'class' => 'v2a', 'bg' => '#0f766e'];                                   // inox 304 : vert sarcelle, bien distinct du 316L
            case 'enamel': return ['label' => __('Enamel', 'creation-reservoir'), 'class' => 'enamel', 'bg' => '#1e40af'];   // émail : bleu
            case 's235jr': return ['label' => 'S235JR', 'class' => 's235jr', 'bg' => '#7c2d12'];                            // acier carbone (accus) : brun rouille
        }
        return null;
    }

    /** Langues à traduire : celles du site (Polylang) sauf l'anglais, qui est le nom de base ; fr / de / it par défaut. */
    public static function languages() {
        $langs = function_exists('pll_languages_list') ? (array) pll_languages_list(['fields' => 'slug']) : [];
        $langs = array_values(array_filter(array_map('sanitize_key', $langs), function ($l) { return $l !== '' && $l !== 'en'; }));
        if (!$langs) $langs = ['fr', 'de', 'it'];
        return array_values(array_unique((array) apply_filters('ispag_reference_languages', $langs)));
    }

    /** Code langue (2 lettres) de la page affichée ; en AJAX, la langue de la page d'origine (voir includes/ajax-locale.php). */
    public static function current_lang() {
        return strtolower(substr((string) determine_locale(), 0, 2));
    }

    /**
     * Nom d'un type d'article dans la langue du visiteur.
     * Ordre : traduction saisie dans la table de référence → traduction gettext existante du nom anglais → nom de base.
     * @param string            $name Nom de base (colonne « type », en anglais)
     * @param string|array|null $i18n Contenu de la colonne type_i18n (JSON ou tableau langue => nom)
     */
    public static function localize($name, $i18n = null, $lang = '') {
        $name = (string) $name;
        $lang = $lang !== '' ? strtolower($lang) : self::current_lang();
        $map  = is_array($i18n) ? $i18n : (is_string($i18n) && $i18n !== '' ? json_decode($i18n, true) : []);
        if (is_array($map) && isset($map[$lang]) && trim((string) $map[$lang]) !== '') {
            return trim((string) $map[$lang]);
        }
        return $name === '' ? '' : __($name, 'creation-reservoir');
    }

    /**
     * Le type d'article peut-il être choisi par l'utilisateur courant ?
     * manage_order : tous les types ; les autres : seulement ceux cochés « Selectable by all users ».
     */
    public static function type_selectable($type_id) {
        if (current_user_can('manage_order')) return true;
        global $wpdb;
        $table = $wpdb->prefix . 'achats_type_prestations';
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'user_selectable'")) return true; // colonne pas encore créée : comportement d'origine
        return (int) $wpdb->get_var($wpdb->prepare("SELECT user_selectable FROM `{$table}` WHERE Id = %d", (int) $type_id)) === 1;
    }

    /** Fournisseur par défaut d'un type d'article (Id de achats_type_prestations) ; $fallback si non défini. */
    public static function default_supplier_for_type($fallback, $type_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'achats_type_prestations';
        $supplier = (int) $wpdb->get_var($wpdb->prepare("SELECT default_supplier_id FROM `{$table}` WHERE Id = %d", (int) $type_id));
        return $supplier > 0 ? $supplier : $fallback;
    }

    /**
     * Fournisseur d'une ligne créée à partir d'un article standard : le premier fournisseur qui vend cet article
     * (table achats_articles_purchase, par ordre d'enregistrement) ; $fallback (ex. fournisseur par défaut du type) s'il n'y en a aucun.
     */
    public static function first_supplier_for_article($fallback, $standard_article_id) {
        $standard_article_id = (int) $standard_article_id;
        if ($standard_article_id <= 0) return $fallback;
        global $wpdb;
        $supplier = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT ap.supplier_id FROM {$wpdb->prefix}achats_articles_purchase ap
             INNER JOIN {$wpdb->prefix}ispag_companies c ON c.Id = ap.supplier_id
             WHERE ap.article_id = %d AND ap.supplier_id > 0 ORDER BY ap.Id ASC LIMIT 1",
            $standard_article_id
        ));
        return $supplier > 0 ? $supplier : $fallback;
    }

    /** Fournisseurs (Id => nom) proposés dans les listes. */
    private static function suppliers() {
        global $wpdb;
        $out = [];
        foreach ((array) $wpdb->get_results("SELECT Id, company_name FROM {$wpdb->prefix}ispag_companies WHERE isSupplier = 1 AND company_name <> '' ORDER BY company_name ASC") as $c) {
            $out[(int) $c->Id] = $c->company_name;
        }
        return $out;
    }

    // ------------------------------------------------------------------ Registre

    /** Tables de ce plugin. */
    public static function core_tables() {
        $phase_cache = function () {
            if (class_exists('ISPAG_Project_Phase_Catalog')) ISPAG_Project_Phase_Catalog::clear_cache();
            self::reset_type_tree();
        };
        return [
            'type_prestations' => [
                'title' => 'Article types', 'table' => 'achats_type_prestations', 'pk' => 'Id', 'order' => 'sort', 'hide_id' => true,
                'sortable' => true, 'duplicable' => true, 'name_column' => 'type', 'on_copy' => [self::class, 'copy_type_icon'],
                'bulk' => ['in_price_list', 'pl_continuous', 'pl_toc', 'user_selectable', 'stockManaged', 'material', 'family', 'parent_id', 'default_supplier_id'],
                'description' => 'Families of articles (product, insulation, welding…). The « service » code is used by the program: change it with care.',
                'columns' => [
                    'type'          => ['label' => 'Name', 'type' => 'text', 'required' => true, 'list' => true, 'help' => 'Base name, in English.'],
                ] + (self::has_type_i18n() ? [
                    'type_i18n'     => ['label' => 'Name (translations)', 'type' => 'i18n', 'list' => true, 'no_copy' => true, 'help' => 'Name shown on the site in the visitor\'s language. If a language is left empty, the standard translation (or the English name) is used.'],
                ] : []) + [
                    'prestation'    => ['label' => 'Service code', 'type' => 'text', 'list' => true, 'help' => 'Used by the program (e.g. Product, Isol, Welding, div).'],
                    'description'   => ['label' => 'Description', 'type' => 'textarea'],
                ] + (self::has_type_description_i18n() ? [
                    'description_i18n' => ['label' => 'Description (translations)', 'type' => 'i18n', 'multiline' => true, 'list' => true, 'no_copy' => true, 'help' => 'Description in the visitor\'s language (used for the intro text of each chapter of the price list). If a language is left empty, the English description above is used.'],
                ] : []) + [
                    'stockManaged'  => ['label' => 'Stock managed', 'type' => 'bool', 'list' => true],
                    'sort'          => ['label' => 'Order', 'type' => 'int', 'list' => true],
                    'color'         => ['label' => 'Color', 'type' => 'color', 'list' => true],
                    'image'         => ['label' => 'Image (price list)', 'type' => 'media', 'list' => true, 'help' => 'Chosen from the media library. Used only for the price list PDF (photo of the chapter); it is not shown elsewhere in the application, which keeps the plugin icon.'],
                ] + (self::has_type_sketch() ? [
                    'sketch'        => ['label' => 'Sketch (price list)', 'type' => 'media', 'no_copy' => true, 'help' => 'Dimension sketch of the tank, from the media library. Printed at the top of the technical data page of this type in the price list PDF.'],
                ] : []) + (self::has_type_icon() ? [
                    'icon'          => ['label' => 'Plugin icon', 'type' => 'select', 'default' => '', 'options' => self::icon_options(), 'help' => 'Icon supplied with the plugin, shown for this type in the application. Automatic: by type Id, then by service code.'],
                ] : []) + (self::has_type_material() ? [
                    'material'      => ['label' => 'Material badge', 'type' => 'select', 'list' => true, 'default' => '', 'no_copy' => true, 'options' => ['' => '— None —', 'v4a' => 'V4A (stainless steel 316L)', 'v2a' => 'V2A (stainless steel 304)', 'enamel' => 'Enamel', 's235jr' => 'S235JR (carbon steel)'], 'help' => 'Small badge shown on the icon of this type in the « Select article type » window.'],
                ] : []) + (self::has_type_family() ? [
                    'family'        => ['label' => 'Family', 'type' => 'select', 'list' => true, 'assoc' => true, 'default' => '', 'options' => ['' => self::family_other_label()] + self::families(), 'help' => 'First selector of the « Standard articles » list. Types left on « Other » are grouped together. The families are edited in Reference tables → Article families.'],
                ] : []) + (self::has_type_parent() ? [
                    'parent_id'     => ['label' => 'Parent type', 'type' => 'select', 'list' => true, 'hide_zero' => true, 'assoc' => true, 'default' => '0', 'options' => self::parent_options(), 'help' => 'Makes this type a sub-family of the chosen type (one level only). A sub-family has the same fields as a type; an empty icon, image or sketch is taken from the parent. Articles can stay on the parent type or go on a sub-family.'],
                ] : []) + [
                    'delivery_time' => ['label' => 'Delivery time', 'type' => 'text', 'help' => 'Default delivery time shown for this type.'],
                    'user_selectable' => ['label' => 'Selectable by all users', 'type' => 'bool', 'list' => true, 'help' => 'When unchecked, only users who can manage orders can pick this type when adding an article.'],
                ] + (self::has_type_price_list() ? [
                    'in_price_list' => ['label' => 'Include in price list', 'type' => 'bool', 'list' => true, 'no_copy' => true, 'help' => 'Marks this type as a chapter of the sales price list. Ignored when « Selectable by all users » is unchecked. A copy of a type starts unchecked.'],
                ] : []) + (self::has_type_continuous() ? [
                    'pl_continuous' => ['label' => 'Price list: continue on the same page', 'list_label' => 'Same page (price list)', 'type' => 'bool', 'list' => true, 'no_copy' => true, 'help' => 'For small chapters (heating elements, accessories, miscellaneous): the chapter follows the previous one on the same page when there is room, and is not pushed to an even page (no notes page inserted). A copy of a type starts unchecked.'],
                ] : []) + (self::has_type_toc() ? [
                    'pl_toc' => ['label' => 'Price list: show in the table of contents', 'list_label' => 'In TOC (price list)', 'type' => 'bool', 'list' => true, 'default' => 1, 'help' => 'Checked by default. When unchecked, the family or sub-family still has its pages in the price list but no line in the table of contents.'],
                ] : []) + [
                    'default_supplier_id' => ['label' => 'Default supplier', 'type' => 'supplier', 'help' => 'Supplier given to the articles created automatically for this type (e.g. insulation, welding). Not used for tanks.'],
                ],
                'usage' => [
                    ['table' => 'achats_articles', 'column' => 'TypeArticle', 'value' => 'pk'],
                    ['table' => 'achats_details_commande', 'column' => 'Type', 'value' => 'pk'],
                ],
                'on_change' => $phase_cache,
            ],
            'families' => [
                'title' => 'Article families', 'table' => 'achats_families', 'pk' => 'Id', 'order' => 'sort', 'hide_id' => true, 'sortable' => true,
                'description' => 'Groups of article types, shown in the « Family » selector of the Standard articles list. Drag a row to change the order. Types left without a family are grouped under « Other », which cannot be edited.',
                'columns' => [
                    'sort'      => ['label' => 'Order', 'type' => 'int', 'list' => true],
                    'name'      => ['label' => 'Name', 'type' => 'text', 'required' => true, 'list' => true, 'help' => 'Base name, in English.'],
                    'name_i18n' => ['label' => 'Name (translations)', 'type' => 'i18n', 'list' => true, 'help' => 'Name shown on the site in the visitor\'s language. If a language is left empty, the base name is used.'],
                    'slug'      => ['label' => 'Key', 'type' => 'key', 'maxlen' => 40, 'required' => true, 'unique' => true, 'list' => true, 'help' => 'Technical identifier saved on the article types. Do not change it once types use it (they would fall back to « Other »). « other » is reserved.'],
                ],
                'usage' => [['table' => 'achats_type_prestations', 'column' => 'family', 'value' => 'slug']],
                'on_change' => [self::class, 'reset_families'],
            ],
            'connection_functions' => [
                'title' => 'Connection functions', 'table' => 'achats_connection_functions', 'pk' => 'Id', 'order' => 'sort', 'hide_id' => true, 'sortable' => true,
                'description' => 'List offered in the « Connections (ports) » form of the technical configuration of a standard article, and used to write its description. One list for all articles. A function can also be typed by hand when editing an article. Plural and suffix are optional (e.g. Sleeve / Sleeves / for heating element and connection).',
                'columns' => [
                    'sort'        => ['label' => 'Order', 'type' => 'int', 'list' => true],
                    'slug'        => ['label' => 'Key', 'type' => 'key', 'maxlen' => 60, 'required' => true, 'unique' => true, 'list' => true, 'help' => 'Technical identifier saved in the article. Do not change it once articles use it.'],
                    'kind'        => ['label' => 'Kind', 'type' => 'select', 'list' => true, 'default' => 'port', 'options' => ['port' => 'Connection (size, quantity, height)', 'accessory' => 'Accessory (simple mention)']],
                    'name'        => ['label' => 'Name', 'type' => 'text', 'required' => true, 'list' => true, 'help' => 'Singular, in English.'],
                    'name_i18n'   => ['label' => 'Name (translations)', 'type' => 'i18n', 'list' => true],
                    'plural'      => ['label' => 'Plural', 'type' => 'text', 'help' => 'Used when the quantity is above 1. Leave empty to keep the singular.'],
                    'plural_i18n' => ['label' => 'Plural (translations)', 'type' => 'i18n'],
                    'suffix'      => ['label' => 'Text after the size', 'type' => 'text', 'help' => 'Optional, e.g. « for heating element and connection ».'],
                    'suffix_i18n' => ['label' => 'Text after the size (translations)', 'type' => 'i18n'],
                ],
                'on_change' => [self::class, 'reset_connection_functions'],
            ],
            'slug_phase' => [
                'title' => 'Project phases', 'table' => 'achats_slug_phase', 'pk' => 'Id', 'order' => 'Ordre',
                'description' => 'Steps of the follow-up of a project. The slug is used by the program to trigger and display phases.',
                'columns' => [
                    'Ordre'                 => ['label' => 'Order', 'type' => 'int', 'list' => true],
                    'SlugPhase'             => ['label' => 'Slug', 'type' => 'key', 'required' => true, 'unique' => true, 'list' => true],
                    'type_prestation'       => ['label' => 'Article type (slug)', 'type' => 'text', 'list' => true],
                    'TitrePhase'            => ['label' => 'Title', 'type' => 'text', 'required' => true, 'list' => true],
                    'TitrePhaseFuture'      => ['label' => 'Title (upcoming)', 'type' => 'text'],
                    'TitrePhaseProgression' => ['label' => 'Title (progress bar)', 'type' => 'text'],
                    'VisuClient'            => ['label' => 'Visible to customer', 'type' => 'bool', 'list' => true, 'default' => 1],
                    'VisuProgression'       => ['label' => 'Shown in progress bar', 'type' => 'bool', 'default' => 1],
                    'display_on_qotation'   => ['label' => 'Shown on quotations', 'type' => 'bool'],
                    'Color'                 => ['label' => 'Color', 'type' => 'css', 'help' => 'CSS color or variable, e.g. var(--ispag-blue).', 'options' => ['var(--ispag-blue)', 'var(--ispag-green)', 'var(--ispag-grey)', 'var(--ispag-orange)', 'var(--ispag-red)']],
                    'ActionText'            => ['label' => 'Action text', 'type' => 'text'],
                    'is_automatic'          => ['label' => 'Automatic', 'type' => 'bool', 'list' => true],
                    'waitNextStep'          => ['label' => 'Wait for next step', 'type' => 'bool'],
                    'CloseProject'          => ['label' => 'Closes the project', 'type' => 'bool'],
                    'Brevo_id'              => ['label' => 'Brevo template ID', 'type' => 'int'],
                    'Brevo_delay_days'      => ['label' => 'Brevo delay (days)', 'type' => 'int'],
                    'JsHook'                => ['label' => 'JS hook', 'type' => 'text'],
                ],
                'usage' => [['table' => 'achats_suivi_phase_commande', 'column' => 'slug_phase', 'value' => 'SlugPhase']],
                'on_change' => $phase_cache,
            ],
            'meta_phase' => [
                'title' => 'Phase statuses', 'table' => 'achats_meta_phase_commande', 'pk' => 'Id', 'order' => 'sort',
                'description' => 'Statuses a phase can take (done, in progress…). The CSS class drives the display.',
                'columns' => [
                    'sort'          => ['label' => 'Order', 'type' => 'int', 'list' => true],
                    'Nom'           => ['label' => 'Name', 'type' => 'text', 'required' => true, 'list' => true],
                    'TacheComplete' => ['label' => 'Task complete', 'type' => 'bool', 'list' => true],
                    'Couleur'       => ['label' => 'Color', 'type' => 'color', 'list' => true],
                    'ClasseCss'     => ['label' => 'CSS class', 'type' => 'text', 'list' => true],
                ],
                'usage' => [['table' => 'achats_suivi_phase_commande', 'column' => 'status_id', 'value' => 'pk']],
                'on_change' => $phase_cache,
            ],
            'doc_types' => [
                'title' => 'Document types', 'table' => 'achats_doc_types', 'pk' => 'id', 'order' => 'sort_order',
                'description' => 'Types of documents attached to projects and articles. The slug is used by the program.',
                'columns' => [
                    'sort_order'       => ['label' => 'Order', 'type' => 'int', 'list' => true],
                    'slug'             => ['label' => 'Slug', 'type' => 'key', 'required' => true, 'unique' => true, 'list' => true],
                    'label'            => ['label' => 'Label', 'type' => 'text', 'required' => true, 'list' => true],
                    'ajax_action'      => ['label' => 'AJAX action', 'type' => 'text', 'help' => 'Action run when a document of this type is added (leave empty for none).'],
                    'badge_class'      => ['label' => 'Badge CSS class', 'type' => 'text', 'list' => true],
                    'restricted'       => ['label' => 'Restricted (team only)', 'type' => 'bool', 'list' => true],
                    'for_article_type' => ['label' => 'For article types', 'type' => 'bool'],
                ],
            ],
        ];
    }

    /** Registre complet, normalisé, limité aux tables existantes. */
    public static function registry() {
        global $wpdb;
        $tables = (array) apply_filters('ispag_reference_tables', self::core_tables());
        $out = [];
        foreach ($tables as $key => $t) {
            $full = $wpdb->prefix . $t['table'];
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) !== $full) {
                continue;
            }
            $t['key']  = $key;
            $t['full'] = $full;
            $t['pk']   = $t['pk'] ?? 'Id';
            $out[$key] = $t;
        }
        return $out;
    }

    // ------------------------------------------------------------------ Menu et assets

    public static function menu() {
        if (!class_exists('ISPAG_Settings')) return;
        add_submenu_page(ISPAG_Settings::PAGE, 'Reference tables', 'Reference tables', 'manage_options', self::PAGE, [self::class, 'render']);
    }

    public static function enqueue() {
        if (!isset($_GET['page']) || $_GET['page'] !== self::PAGE) return;
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        wp_enqueue_media();
        $base = dirname(__DIR__);
        wp_enqueue_script('ispag-reference-tables', plugins_url('assets/js/reference-tables.js', __DIR__), ['jquery', 'jquery-ui-sortable', 'wp-color-picker'], @filemtime($base . '/assets/js/reference-tables.js') ?: null, true);
        wp_add_inline_style('wp-color-picker', '
            .ispag-ref-swatch{display:inline-block;width:18px;height:18px;border-radius:4px;border:1px solid #c3c4c7;vertical-align:middle}
            .ispag-ref-form{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:16px 20px;margin:16px 0;max-width:900px}
            .ispag-ref-form .form-table th{width:220px}
            .ispag-ref-key{font-family:monospace}
            .ispag-ref-actions a{margin-right:8px}
            .ispag-ref-off{color:#a7aaad}
            .ispag-ref-chapter{display:inline-block;min-width:22px;padding:1px 4px;margin-right:2px;background:#c8102e;color:#fff;font-weight:600;font-size:11px;line-height:16px;text-align:center;border-radius:2px}
            .ispag-ref-handle{width:24px;text-align:center;color:#8c8f94;cursor:grab;user-select:none;font-size:18px}
            .ispag-ref-handle:hover{color:#2271b1}
            .ispag-ref-list tr.ui-sortable-helper{background:#fff;box-shadow:0 3px 10px rgba(0,0,0,.25)}
            .ispag-ref-list tr.ispag-ref-placeholder td{background:#f0f6fc;border-top:2px dashed #2271b1;border-bottom:2px dashed #2271b1}
            .ispag-ref-bulk{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:10px 14px;margin:12px 0 0;max-width:1100px;display:flex;flex-wrap:wrap;gap:10px 18px;align-items:flex-end}
            .ispag-ref-bulk label{display:flex;flex-direction:column;gap:3px;font-size:12px;color:#50575e}
            .ispag-ref-bulk strong{flex-basis:100%}
            .ispag-ref-sel-col{width:24px;text-align:center}
            .ispag-ref-status{margin-left:8px;color:#00a32a}
            .ispag-ref-status.is-error{color:#b32d2e}
        ');
        wp_localize_script('ispag-reference-tables', 'ISPAG_REF', ['ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce(self::NONCE)]);
    }

    public static function url($tab = '', array $extra = []) {
        return add_query_arg(array_filter(array_merge(['page' => self::PAGE, 'tab' => $tab], $extra)), admin_url('admin.php'));
    }

    // ------------------------------------------------------------------ Page

    public static function render() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied'));
        $reg = self::registry();
        echo '<div class="wrap"><h1>Reference tables</h1>';
        if (!$reg) {
            echo '<p>No reference table available.</p></div>';
            return;
        }
        $tab = isset($_GET['tab']) && isset($reg[$_GET['tab']]) ? sanitize_key($_GET['tab']) : (string) array_key_first($reg);
        $t   = $reg[$tab];

        self::notice();

        echo '<nav class="nav-tab-wrapper" style="margin-bottom:12px;">';
        foreach ($reg as $key => $def) {
            printf('<a href="%s" class="nav-tab %s">%s</a>', esc_url(self::url($key)), $key === $tab ? 'nav-tab-active' : '', esc_html($def['title']));
        }
        echo '</nav>';

        if (!empty($t['description'])) {
            echo '<p class="description" style="max-width:900px;">' . esc_html($t['description']) . '</p>';
        }

        $editing = isset($_GET['edit']) ? absint($_GET['edit']) : 0;
        $adding  = !empty($_GET['add']);
        $row     = null;
        if ($editing) {
            global $wpdb;
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t['full']}` WHERE `{$t['pk']}` = %d", $editing));
            if (!$row) { $editing = 0; }
        }

        if ($editing || $adding) {
            self::render_form($t, $row);
        } else {
            printf('<p><a class="button button-primary" href="%s">+ Add</a></p>', esc_url(self::url($tab, ['add' => 1])));
        }
        self::render_list($t, $editing);
        echo '</div>';
    }

    private static function notice() {
        $map = [
            'saved'   => ['success', 'Saved.'],
            'created' => ['success', 'Added.'],
            'deleted' => ['success', 'Deleted.'],
            'duplicated' => ['success', 'Duplicated. Adjust the copy below (name, translations, badge…), then save.'],
        ];
        if (!empty($_GET['msg']) && isset($map[$_GET['msg']])) {
            [$class, $text] = $map[$_GET['msg']];
            echo '<div class="notice notice-' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($text) . '</p></div>';
        }
        if (!empty($_GET['msg']) && $_GET['msg'] === 'bulk') {
            $n = isset($_GET['n']) ? absint($_GET['n']) : 0;
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf('Bulk edit applied: %d row(s) changed.', $n)) . '</p></div>';
        }
        if (!empty($_GET['err'])) {
            echo '<div class="notice notice-error"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['err']))) . '</p></div>';
        }
    }

    // ------------------------------------------------------------------ Liste

    private static function render_list(array $t, $editing) {
        global $wpdb;
        $order = !empty($t['order']) && isset($t['columns'][$t['order']]) ? "`{$t['order']}` ASC, " : '';
        $rows  = (array) $wpdb->get_results("SELECT * FROM `{$t['full']}` ORDER BY {$order}`{$t['pk']}` ASC");
        if ($t['key'] === 'type_prestations' && self::has_type_parent()) $rows = self::tree_order($rows);
        // Numéro de chapitre de la liste de prix devant le nom du type, pour s'y retrouver (Cyril, 14.12.2026)
        $chapters = $t['key'] === 'type_prestations' && class_exists('ISPAG_Price_List_Chapter_Pages') ? ISPAG_Price_List_Chapter_Pages::current_chapter_numbers() : [];
        $cols  = array_filter($t['columns'], function ($c) { return !empty($c['list']); });
        if (!$cols) $cols = array_slice($t['columns'], 0, 4, true);

        $sortable  = self::is_sortable($t);
        $duplicate = !empty($t['duplicable']);
        $hide_id   = !empty($t['hide_id']);   // colonne ID masquée dans le tableau (elle reste dans le formulaire de modification)
        $bulk      = self::bulk_columns($t);
        if ($bulk) self::render_bulk_bar($t, $bulk);
        if ($sortable) {
            echo '<p class="description" style="margin:8px 0 0;">Drag a row by its handle (☰) to change the order: it is saved immediately.<span class="ispag-ref-status" role="status" aria-live="polite"></span></p>';
        }
        echo '<table class="widefat striped ispag-ref-list" style="max-width:1100px;margin-top:8px;"'
           . ($sortable ? ' data-sortable="1" data-tab="' . esc_attr($t['key']) . '" data-order-col="' . esc_attr($t['order']) . '"' : '') . '><thead><tr>'
           . ($sortable ? '<th style="width:24px;"></th>' : '')
           . ($bulk ? '<th class="ispag-ref-sel-col"><input type="checkbox" class="ispag-ref-sel-all" aria-label="Select all"></th>' : '')
           . ($hide_id ? '' : '<th style="width:50px;">ID</th>');
        foreach ($cols as $c) echo '<th>' . esc_html($c['list_label'] ?? $c['label']) . '</th>';
        echo '<th style="width:' . ($duplicate ? 200 : 140) . 'px;">Actions</th></tr></thead><tbody>';
        if (!$rows) echo '<tr><td colspan="' . (count($cols) + ($hide_id ? 1 : 2) + ($sortable ? 1 : 0) + ($bulk ? 1 : 0)) . '">Nothing yet.</td></tr>';

        foreach ($rows as $r) {
            $id = (int) $r->{$t['pk']};
            echo '<tr data-id="' . $id . '"' . ($id === $editing ? ' style="background:#fff8e5;"' : '') . '>'
               . ($sortable ? '<td class="ispag-ref-handle" title="Drag to reorder" aria-label="Drag to reorder">☰</td>' : '')
               . ($bulk ? '<td class="ispag-ref-sel-col"><input type="checkbox" class="ispag-ref-sel" name="ids[]" value="' . $id . '" form="ispag-ref-bulk" aria-label="Select row ' . $id . '"></td>' : '')
               . ($hide_id ? '' : '<td>' . $id . '</td>');
            $is_child = $t['key'] === 'type_prestations' && self::has_type_parent() && self::parent_of($id) > 0;
            $chap = '';
            if (isset($chapters[$id])) $chap = '<span class="ispag-ref-chapter" title="' . esc_attr__('Chapter in the price list', 'creation-reservoir') . '">' . sprintf('%02d', $chapters[$id]) . '</span> ';
            foreach ($cols as $name => $c) echo '<td data-col="' . esc_attr($name) . '">' . ($name === 'type' ? $chap : '') . ($is_child && $name === 'type' ? '<span class="ispag-ref-off">↳</span> ' : '') . self::cell($c, $r->$name ?? '', $r) . '</td>';
            $del = wp_nonce_url(admin_url('admin-post.php?action=ispag_ref_delete&tab=' . rawurlencode($t['key']) . '&id=' . $id), self::NONCE);
            $dup = $duplicate ? '<a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=ispag_ref_duplicate&tab=' . rawurlencode($t['key']) . '&id=' . $id), self::NONCE)) . '">Duplicate</a>' : '';
            echo '<td class="ispag-ref-actions"><a href="' . esc_url(self::url($t['key'], ['edit' => $id])) . '">Edit</a>' . $dup
               . '<a href="' . esc_url($del) . '" style="color:#b32d2e;" data-ispag-confirm="Delete this entry?">Delete</a></td></tr>';
        }
        echo '</tbody></table>';
    }

    // ------------------------------------------------------------------ Modification en masse

    /** Lignes de types dans l'ordre d'affichage : chaque sous-famille juste après son parent (l'ordre « sort » est gardé à l'intérieur de chaque niveau). */
    private static function tree_order(array $rows) {
        $by_parent = [];
        foreach ($rows as $r) $by_parent[self::parent_of((int) $r->Id)][] = $r;
        $out = [];
        foreach ((array) ($by_parent[0] ?? []) as $r) {
            $out[] = $r;
            foreach ((array) ($by_parent[(int) $r->Id] ?? []) as $child) $out[] = $child;
        }
        return $out;
    }

    /** Colonnes modifiables en masse d'une table : celles listées dans 'bulk' qui existent et sont de type bool / select / supplier. */
    private static function bulk_columns(array $t) {
        $out = [];
        foreach ((array) ($t['bulk'] ?? []) as $name) {
            $c = $t['columns'][$name] ?? null;
            if ($c && in_array($c['type'], ['bool', 'select', 'supplier'], true)) $out[$name] = $c;
        }
        return $out;
    }

    /**
     * Options d'une colonne « select » : valeur => libellé.
     * Liste simple (clés 0, 1, 2…) : la valeur est le libellé. Avec 'assoc' => true, les clés sont toujours les valeurs
     * (même numériques : Id de type parent), sinon la valeur choisie serait remplacée par le libellé.
     */
    private static function option_map(array $c) {
        $out = [];
        foreach ((array) ($c['options'] ?? []) as $k => $v) {
            $out[(!empty($c['assoc']) || !is_int($k)) ? $k : (string) $v] = (string) $v;
        }
        return $out;
    }

    /** Valeurs proposées pour une colonne en masse : valeur => libellé (sans l'entrée « inchangé »). */
    private static function bulk_options(array $c) {
        switch ($c['type']) {
            case 'bool':
                return ['1' => 'Yes (checked)', '0' => 'No (unchecked)'];
            case 'supplier':
                return ['0' => '— None —'] + array_map('strval', self::suppliers());
            default:
                return self::option_map($c);
        }
    }

    private static function render_bulk_bar(array $t, array $bulk) {
        echo '<form id="ispag-ref-bulk" class="ispag-ref-bulk" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(self::NONCE);
        echo '<input type="hidden" name="action" value="ispag_ref_bulk"><input type="hidden" name="tab" value="' . esc_attr($t['key']) . '">';
        echo '<strong>With the selected rows (tick them in the list below):</strong>';
        foreach ($bulk as $name => $c) {
            echo '<label>' . esc_html($c['label']) . '<select name="bulk[' . esc_attr($name) . ']"><option value="__keep">— Leave unchanged —</option>';
            foreach (self::bulk_options($c) as $val => $label) {
                echo '<option value="' . esc_attr($val) . '">' . esc_html($label) . '</option>';
            }
            echo '</select></label>';
        }
        echo '<button type="submit" class="button button-primary">Apply to selected</button></form>';
    }

    public static function handle_bulk() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied'));
        check_admin_referer(self::NONCE);
        $t = self::get_table_from_request();
        if (!$t) wp_die('Unknown table');
        $bulk = self::bulk_columns($t);
        if (!$bulk) wp_die('Bulk edit is not available for this table.');
        global $wpdb;

        $ids = array_values(array_unique(array_filter(array_map('absint', (array) ($_POST['ids'] ?? [])))));
        if (!$ids) self::back($t['key'], ['err' => rawurlencode('Tick at least one row first.')]);

        $in   = isset($_POST['bulk']) && is_array($_POST['bulk']) ? wp_unslash($_POST['bulk']) : [];
        $data = [];
        $fmt  = [];
        foreach ($bulk as $name => $c) {
            $raw = isset($in[$name]) && is_scalar($in[$name]) ? (string) $in[$name] : '__keep';
            if ($raw === '__keep' || !array_key_exists($raw, self::bulk_options($c))) continue;
            $res = self::clean($c, $raw);
            if ($res === null) continue;
            $data[$name] = $res[0];
            $fmt[]       = $res[1];
        }
        if (!$data) self::back($t['key'], ['err' => rawurlencode('Choose at least one change to apply.')]);

        if ($t['key'] === 'type_prestations' && isset($data['parent_id'])) {
            foreach ($ids as $id) {
                $err = self::parent_error($id, (int) $data['parent_id']);
                if ($err !== '') self::back($t['key'], ['err' => rawurlencode('Type #' . $id . ': ' . $err . ' Nothing was changed.')]);
            }
        }

        $changed = 0;
        foreach ($ids as $id) {
            $r = $wpdb->update($t['full'], $data, [$t['pk'] => $id], $fmt, ['%d']);
            if ($r === false) self::back($t['key'], ['err' => rawurlencode('Database error: ' . $wpdb->last_error)]);
            $changed += (int) $r;
        }
        if (!empty($t['on_change']) && is_callable($t['on_change'])) call_user_func($t['on_change']);
        self::back($t['key'], ['msg' => 'bulk', 'n' => $changed]);
    }

    private static function cell(array $c, $value, $row = null) {
        switch ($c['type']) {
            case 'bool':
                return $value ? '✅' : '<span class="ispag-ref-off">—</span>';
            case 'color':
                return preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $value)
                    ? '<span class="ispag-ref-swatch" style="background:' . esc_attr($value) . ';"></span> <code>' . esc_html($value) . '</code>'
                    : ($value !== '' ? esc_html($value) : '<span class="ispag-ref-off">—</span>');
            case 'supplier':
                $name = (int) $value > 0 ? (self::suppliers()[(int) $value] ?? '#' . (int) $value) : '';
                return $name !== '' ? esc_html($name) : '<span class="ispag-ref-off">—</span>';
            case 'key':
                return '<code class="ispag-ref-key">' . esc_html($value) . '</code>';
            case 'select':
                if ((string) $value === '' || ((string) $value === '0' && !empty($c['hide_zero']))) return '<span class="ispag-ref-off">—</span>';
                $opts = (array) ($c['options'] ?? []);
                return esc_html(isset($opts[$value]) ? $opts[$value] : $value);
            case 'i18n':
                $map = json_decode((string) $value, true);
                $map = is_array($map) ? $map : [];
                $out = [];
                foreach (self::languages() as $l) {
                    $out[] = '<span title="' . esc_attr($map[$l] ?? '') . '">' . esc_html(strtoupper($l)) . ' ' . (!empty($map[$l]) ? '✅' : '<span class="ispag-ref-off">—</span>') . '</span>';
                }
                return implode(' &nbsp;', $out);
            case 'media':
                $u = $value ? wp_get_attachment_image_url((int) $value, 'thumbnail') : '';
                if (!$u && !empty($c['fallback']) && is_callable($c['fallback']) && $row) $u = call_user_func($c['fallback'], $row);
                return $u ? '<img src="' . esc_url($u) . '" alt="" style="height:28px;width:auto;">' : '<span class="ispag-ref-off">—</span>';
            default:
                $s = (string) $value;
                return $s === '' ? '<span class="ispag-ref-off">—</span>' : esc_html(mb_strlen($s) > 90 ? mb_substr($s, 0, 90) . '…' : $s);
        }
    }

    // ------------------------------------------------------------------ Formulaire

    private static function render_form(array $t, $row) {
        $id = $row ? (int) $row->{$t['pk']} : 0;
        echo '<div class="ispag-ref-form"><h2 style="margin-top:0;">' . ($id ? 'Edit #' . $id : 'Add') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(self::NONCE);
        echo '<input type="hidden" name="action" value="ispag_ref_save"><input type="hidden" name="tab" value="' . esc_attr($t['key']) . '"><input type="hidden" name="id" value="' . $id . '">';
        echo '<table class="form-table" role="presentation">';

        foreach ($t['columns'] as $name => $c) {
            $value = $row ? ($row->$name ?? '') : ($c['default'] ?? '');
            $field = 'f[' . $name . ']';
            $fid   = 'ispag-ref-' . $name;
            echo '<tr><th scope="row"><label for="' . esc_attr($fid) . '">' . esc_html($c['label']) . (!empty($c['required']) ? ' *' : '') . '</label></th><td>';

            switch ($c['type']) {
                case 'textarea':
                    printf('<textarea id="%s" name="%s" rows="3" class="large-text">%s</textarea>', esc_attr($fid), esc_attr($field), esc_textarea($value));
                    break;
                case 'bool':
                    printf('<label><input type="checkbox" id="%s" name="%s" value="1" %s> Yes</label>', esc_attr($fid), esc_attr($field), checked((int) $value, 1, false));
                    break;
                case 'int':
                    printf('<input type="number" step="1" id="%s" name="%s" value="%s" class="small-text">', esc_attr($fid), esc_attr($field), esc_attr($value));
                    break;
                case 'decimal':
                    printf('<input type="number" step="0.01" id="%s" name="%s" value="%s" class="small-text">', esc_attr($fid), esc_attr($field), esc_attr($value));
                    break;
                case 'color':
                    $hex = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $value) || $value === '';
                    printf('<input type="text" id="%s" name="%s" value="%s" %s class="%s" data-default-color="#cccccc">', esc_attr($fid), esc_attr($field), esc_attr($value), '', $hex ? 'ispag-ref-color' : 'regular-text');
                    break;
                case 'css':
                    $list = 'ispag-ref-list-' . $name;
                    printf('<input type="text" id="%s" name="%s" value="%s" class="regular-text" list="%s">', esc_attr($fid), esc_attr($field), esc_attr($value), esc_attr($list));
                    echo '<datalist id="' . esc_attr($list) . '">';
                    foreach ((array) ($c['options'] ?? []) as $o) echo '<option value="' . esc_attr($o) . '">';
                    echo '</datalist>';
                    break;
                case 'select':
                    echo '<select id="' . esc_attr($fid) . '" name="' . esc_attr($field) . '">';
                    foreach (self::option_map($c) as $ov => $ol) {
                        printf('<option value="%s" %s>%s</option>', esc_attr($ov), selected((string) $value, (string) $ov, false), esc_html($ol));
                    }
                    echo '</select>';
                    break;
                case 'supplier':
                    echo '<select id="' . esc_attr($fid) . '" name="' . esc_attr($field) . '"><option value="0">— None —</option>';
                    foreach (self::suppliers() as $sid => $sname) {
                        printf('<option value="%d" %s>%s</option>', $sid, selected((int) $value, $sid, false), esc_html($sname));
                    }
                    echo '</select>';
                    break;
                case 'media':
                    $u = $value ? wp_get_attachment_image_url((int) $value, 'thumbnail') : '';
                    if (!$u && !empty($c['fallback']) && is_callable($c['fallback']) && $row) $u = call_user_func($c['fallback'], $row);
                    printf('<span class="ispag-ref-media"><input type="hidden" id="%s" name="%s" value="%d"><span class="ispag-ref-media-preview">%s</span> <button type="button" class="button ispag-ref-pick">Choose</button> <button type="button" class="button-link ispag-ref-clear">Remove</button></span>',
                        esc_attr($fid), esc_attr($field), (int) $value, $u ? '<img src="' . esc_url($u) . '" alt="" style="height:40px;width:auto;">' : '');
                    break;
                case 'i18n':
                    $map = json_decode((string) $value, true);
                    $map = is_array($map) ? $map : [];
                    foreach (self::languages() as $l) {
                        if (!empty($c['multiline'])) {
                            printf('<p style="margin:0 0 6px;"><label><span style="display:inline-block;width:32px;font-weight:600;vertical-align:top;">%1$s</span><textarea id="%2$s" name="%3$s" rows="4" class="large-text" style="max-width:600px;" lang="%5$s">%4$s</textarea></label></p>',
                                esc_html(strtoupper($l)), esc_attr($fid . '-' . $l), esc_attr($field . '[' . $l . ']'), esc_textarea($map[$l] ?? ''), esc_attr($l));
                            continue;
                        }
                        printf('<p style="margin:0 0 6px;"><label><span style="display:inline-block;width:32px;font-weight:600;">%1$s</span><input type="text" id="%2$s" name="%3$s" value="%4$s" class="regular-text" lang="%5$s"></label></p>',
                            esc_html(strtoupper($l)), esc_attr($fid . '-' . $l), esc_attr($field . '[' . $l . ']'), esc_attr($map[$l] ?? ''), esc_attr($l));
                    }
                    break;
                case 'datetime':
                    echo '<code>' . esc_html($value ?: '—') . '</code>';
                    break;
                case 'key':
                    printf('<input type="text" id="%s" name="%s" value="%s" class="regular-text ispag-ref-key" pattern="[A-Za-z0-9_\-]+"%s required>', esc_attr($fid), esc_attr($field), esc_attr($value), !empty($c['maxlen']) ? ' maxlength="' . (int) $c['maxlen'] . '"' : '');
                    break;
                default:
                    printf('<input type="text" id="%s" name="%s" value="%s" class="regular-text" %s>', esc_attr($fid), esc_attr($field), esc_attr($value), !empty($c['required']) ? 'required' : '');
            }
            if (!empty($c['help'])) echo '<p class="description">' . esc_html($c['help']) . '</p>';
            echo '</td></tr>';
        }
        echo '</table>';
        submit_button($id ? 'Save changes' : 'Add', 'primary', 'submit', false);
        echo ' <a class="button" href="' . esc_url(self::url($t['key'])) . '">Cancel</a></form></div>';
    }

    // ------------------------------------------------------------------ Enregistrement

    private static function get_table_from_request() {
        $reg = self::registry();
        $tab = isset($_REQUEST['tab']) ? sanitize_key($_REQUEST['tab']) : '';
        return isset($reg[$tab]) ? $reg[$tab] : null;
    }

    private static function back($tab, array $args) {
        wp_safe_redirect(self::url($tab, $args));
        exit;
    }

    /** Valeur nettoyée + format wpdb pour une colonne ; null si la colonne n'est pas modifiable. */
    private static function clean(array $c, $raw) {
        switch ($c['type']) {
            case 'datetime': return null;
            case 'i18n':
                $in  = is_array($raw) ? $raw : [];
                $map = [];
                foreach (self::languages() as $l) {
                    $raw_l = wp_unslash((string) ($in[$l] ?? ''));
                    $v = trim(!empty($c['multiline']) ? sanitize_textarea_field($raw_l) : sanitize_text_field($raw_l));
                    if ($v !== '') $map[$l] = $v;
                }
                return [$map ? wp_json_encode($map, JSON_UNESCAPED_UNICODE) : '', '%s'];
            case 'bool':     return [!empty($raw) ? 1 : 0, '%d'];
            case 'int':
            case 'supplier':
            case 'media':    return [(int) $raw, '%d'];
            case 'decimal':  return [(float) str_replace(',', '.', (string) $raw), '%f'];
            case 'textarea': return [sanitize_textarea_field(wp_unslash((string) $raw)), '%s'];
            case 'key':      return [substr(preg_replace('/[^A-Za-z0-9_\-]/', '', wp_unslash((string) $raw)), 0, !empty($c['maxlen']) ? (int) $c['maxlen'] : 255), '%s'];
            case 'select':
                $opts = array_map('strval', array_keys(self::option_map($c)));
                $v = (string) wp_unslash((string) $raw);
                return [in_array($v, $opts, true) ? $v : (string) reset($opts), '%s'];
            case 'color':
            case 'css':
                $v = trim(sanitize_text_field(wp_unslash((string) $raw)));
                return [mb_substr($v, 0, 50), '%s'];
            default:         return [sanitize_text_field(wp_unslash((string) $raw)), '%s'];
        }
    }

    public static function handle_save() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied'));
        check_admin_referer(self::NONCE);
        $t = self::get_table_from_request();
        if (!$t) wp_die('Unknown table');
        global $wpdb;

        $id   = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $in   = isset($_POST['f']) && is_array($_POST['f']) ? $_POST['f'] : [];
        $data = [];
        $fmt  = [];
        foreach ($t['columns'] as $name => $c) {
            $res = self::clean($c, $in[$name] ?? '');
            if ($res === null) continue;
            if (!empty($c['required']) && ($res[0] === '' || $res[0] === null)) {
                self::back($t['key'], [$id ? 'edit' : 'add' => $id ?: 1, 'err' => rawurlencode($c['label'] . ' is required.')]);
            }
            if (!empty($c['unique']) && $res[0] !== '') {
                $dup = $wpdb->get_var($wpdb->prepare("SELECT `{$t['pk']}` FROM `{$t['full']}` WHERE `{$name}` = %s AND `{$t['pk']}` <> %d LIMIT 1", $res[0], $id));
                if ($dup) {
                    self::back($t['key'], [$id ? 'edit' : 'add' => $id ?: 1, 'err' => rawurlencode($c['label'] . ' "' . $res[0] . '" already exists.')]);
                }
            }
            $data[$name] = $res[0];
            $fmt[]       = $res[1];
        }

        if ($t['key'] === 'type_prestations' && isset($data['parent_id'])) {
            $err = self::parent_error($id, (int) $data['parent_id']);
            if ($err !== '') self::back($t['key'], [$id ? 'edit' : 'add' => $id ?: 1, 'err' => rawurlencode($err)]);
        }

        if ($id) {
            $ok = $wpdb->update($t['full'], $data, [$t['pk'] => $id], $fmt, ['%d']);
            $msg = 'saved';
        } else {
            $ok = $wpdb->insert($t['full'], $data, $fmt);
            $msg = 'created';
        }
        if ($ok === false) {
            self::back($t['key'], [$id ? 'edit' : 'add' => $id ?: 1, 'err' => rawurlencode('Database error: ' . $wpdb->last_error)]);
        }
        if (!empty($t['on_change']) && is_callable($t['on_change'])) call_user_func($t['on_change']);
        self::back($t['key'], ['msg' => $msg]);
    }

    // ------------------------------------------------------------------ Ordre (glisser-déposer) et duplication

    /** La table autorise-t-elle le glisser-déposer ? (drapeau 'sortable' et colonne d'ordre de type int) */
    public static function is_sortable(array $t) {
        return !empty($t['sortable']) && !empty($t['order']) && (($t['columns'][$t['order']]['type'] ?? '') === 'int');
    }

    /** Ids de la table dans l'ordre affiché (colonne d'ordre puis clé primaire). */
    private static function ordered_ids(array $t) {
        global $wpdb;
        return array_map('intval', (array) $wpdb->get_col("SELECT `{$t['pk']}` FROM `{$t['full']}` ORDER BY `{$t['order']}` ASC, `{$t['pk']}` ASC"));
    }

    /**
     * Renumérote la colonne d'ordre : 1, 2, 3… dans l'ordre de $ids. Seules les lignes dont la valeur change sont écrites.
     * @return array|false [id => position] ; false si une écriture a échoué
     */
    private static function renumber(array $t, array $ids) {
        global $wpdb;
        $current = [];
        foreach ((array) $wpdb->get_results("SELECT `{$t['pk']}` AS id, `{$t['order']}` AS pos FROM `{$t['full']}`") as $r) {
            $current[(int) $r->id] = (int) $r->pos;
        }
        $map = [];
        foreach (array_values($ids) as $i => $id) {
            $map[(int) $id] = $i + 1;
            if (($current[(int) $id] ?? null) === $i + 1) continue;
            if ($wpdb->update($t['full'], [$t['order'] => $i + 1], [$t['pk'] => (int) $id], ['%d'], ['%d']) === false) return false;
        }
        return $map;
    }

    /** AJAX : nouvel ordre des lignes (liste complète des ids, dans l'ordre voulu). */
    public static function handle_reorder() {
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Access denied.'], 403);
        check_ajax_referer(self::NONCE, 'nonce');
        $t = self::get_table_from_request();
        if (!$t || !self::is_sortable($t)) wp_send_json_error(['message' => 'This table cannot be reordered.'], 400);

        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', wp_unslash($_POST['ids'])) : [];
        $existing = self::ordered_ids($t);
        $a = $ids; $b = $existing; sort($a); sort($b);
        // La liste reçue doit être exactement celle de la base (sans doublon, sans ajout ni oubli) : sinon la page est périmée
        if (!$ids || $a !== $b) wp_send_json_error(['message' => 'The list has changed since this page was loaded. Reload the page and try again.'], 409);

        $map = self::renumber($t, $ids);
        if ($map === false) wp_send_json_error(['message' => 'Database error: ' . $GLOBALS['wpdb']->last_error], 500);
        if (!empty($t['on_change']) && is_callable($t['on_change'])) call_user_func($t['on_change']);
        wp_send_json_success(['order' => $map]);
    }

    /** Colonne « nom » d'une table : celle qui reçoit « (copy) » à la duplication. */
    private static function name_column(array $t) {
        if (!empty($t['name_column']) && isset($t['columns'][$t['name_column']])) return $t['name_column'];
        foreach ($t['columns'] as $name => $c) {
            if (!empty($c['required']) && ($c['type'] ?? 'text') === 'text') return $name;
        }
        return '';
    }

    /** Format wpdb d'une colonne (valeur copiée telle quelle depuis la base). */
    private static function db_format(array $c) {
        switch ($c['type']) {
            case 'bool': case 'int': case 'supplier': case 'media': return '%d';
            case 'decimal': return '%f';
            default: return '%s';
        }
    }

    /** Valeur d'une colonne 'key' / unique pour une copie : « valeur_copy », « valeur_copy2 »… qui n'existe pas encore. */
    private static function unique_copy_value(array $t, $name, $value) {
        global $wpdb;
        $base = (string) $value;
        for ($n = 1; $n < 100; $n++) {
            $try = $base . '_copy' . ($n > 1 ? $n : '');
            if (!$wpdb->get_var($wpdb->prepare("SELECT `{$t['pk']}` FROM `{$t['full']}` WHERE `{$name}` = %s LIMIT 1", $try))) return $try;
        }
        return $base . '_copy' . wp_rand(100, 999);
    }

    /** Données d'une copie de $row : valeurs copiées telles quelles, sauf colonnes 'no_copy' (valeur par défaut), colonnes uniques et nom (« (copy) »). */
    public static function build_copy(array $t, $row) {
        $data = [];
        $fmt  = [];
        $namecol = self::name_column($t);
        foreach ($t['columns'] as $name => $c) {
            if ($c['type'] === 'datetime') continue;
            $format = self::db_format($c);
            if (!empty($c['no_copy'])) {
                $data[$name] = $format === '%s' ? (string) ($c['default'] ?? '') : (int) ($c['default'] ?? 0);
            } else {
                $v = $row->$name ?? '';
                $data[$name] = $format === '%d' ? (int) $v : ($format === '%f' ? (float) $v : (string) $v);
            }
            if ($name === $namecol) $data[$name] = rtrim((string) $data[$name]) . ' (copy)';
            elseif (!empty($c['unique']) && $data[$name] !== '') $data[$name] = self::unique_copy_value($t, $name, $data[$name]);
            $fmt[] = $format;
        }
        if (!empty($t['on_copy']) && is_callable($t['on_copy'])) $data = call_user_func($t['on_copy'], $data, $row);
        return [$data, $fmt];
    }

    /** Lien « Duplicate » : crée une copie juste après la ligne d'origine, puis ouvre le formulaire de la copie. */
    public static function handle_duplicate() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied'));
        check_admin_referer(self::NONCE);
        $t = self::get_table_from_request();
        if (!$t || empty($t['duplicable'])) wp_die('Unknown table');
        global $wpdb;
        $id  = isset($_GET['id']) ? absint($_GET['id']) : 0;
        $row = $id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t['full']}` WHERE `{$t['pk']}` = %d", $id)) : null;
        if (!$row) self::back($t['key'], ['err' => rawurlencode('Entry not found.')]);

        [$data, $fmt] = self::build_copy($t, $row);
        if ($wpdb->insert($t['full'], $data, $fmt) === false) {
            self::back($t['key'], ['err' => rawurlencode('Database error: ' . $wpdb->last_error)]);
        }
        $new = (int) $wpdb->insert_id;
        if (self::is_sortable($t)) {
            // La copie prend place juste après l'original
            $ids = array_values(array_diff(self::ordered_ids($t), [$new]));
            $pos = array_search($id, $ids, true);
            array_splice($ids, $pos === false ? count($ids) : $pos + 1, 0, [$new]);
            self::renumber($t, $ids);
        }
        if (!empty($t['on_change']) && is_callable($t['on_change'])) call_user_func($t['on_change']);
        self::back($t['key'], ['edit' => $new, 'msg' => 'duplicated']);
    }

    /** Nombre d'utilisations d'une ligne (0 si rien n'est déclaré). */
    private static function usage_count(array $t, $row) {
        global $wpdb;
        $n = 0;
        foreach ((array) ($t['usage'] ?? []) as $u) {
            $value = $u['value'] === 'pk' ? $row->{$t['pk']} : ($row->{$u['value']} ?? null);
            if ($value === null || $value === '') continue;
            if (!empty($u['usermeta'])) {
                $n += (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s", $u['usermeta'], $value));
                continue;
            }
            $full = $wpdb->prefix . $u['table'];
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) !== $full) continue;
            $n += (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$full}` WHERE `{$u['column']}` = %s", $value));
        }
        return $n;
    }

    public static function handle_delete() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied'));
        check_admin_referer(self::NONCE);
        $t = self::get_table_from_request();
        if (!$t) wp_die('Unknown table');
        global $wpdb;
        $id  = isset($_GET['id']) ? absint($_GET['id']) : 0;
        $row = $id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t['full']}` WHERE `{$t['pk']}` = %d", $id)) : null;
        if (!$row) self::back($t['key'], ['err' => rawurlencode('Entry not found.')]);

        $used = self::usage_count($t, $row);
        if ($used > 0) {
            self::back($t['key'], ['err' => rawurlencode(sprintf('This entry is still used %d time(s): it cannot be deleted.', $used))]);
        }
        $wpdb->delete($t['full'], [$t['pk'] => $id], ['%d']);
        if (!empty($t['on_change']) && is_callable($t['on_change'])) call_user_func($t['on_change']);
        self::back($t['key'], ['msg' => 'deleted']);
    }
}
