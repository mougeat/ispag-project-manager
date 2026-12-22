<?php
defined('ABSPATH') || exit;

/**
 * Regroupe les pages d'administration ISPAG dans deux menus, « ISPAG CRM » et « ISPAG Settings » (« ISPAG stats » n'est pas touché) :
 * une seule entrée de menu par groupe, et une barre d'onglets en tête de chaque page du groupe pour passer de l'une à l'autre.
 *
 * Les pages gardent leur adresse et leur code : WordPress déduit le droit d'accès du menu où une page est déclarée, donc aucune page n'est
 * réellement déplacée. Les entrées d'origine restent enregistrées et ne sont retirées qu'à l'affichage du menu ; la première page accessible du
 * groupe porte le nom du groupe ; si elle est déclarée ailleurs (Outils, Workflows, autre menu ISPAG), un lien vers son adresse est ajouté
 * dans le bon menu. Un plugin absent ou une page non accessible à l'utilisateur disparaît simplement du groupe.
 * Filtre « ispag_admin_groups » pour ajuster.
 */
class ISPAG_Admin_Groups {

    const HIDDEN    = 'ispag-grp-hidden';
    const CRM       = 'ispag-entreprises';   // menu du plugin ispag-crm
    const SETTINGS  = 'ispag-settings';
    const WORKFLOWS = 'edit.php?post_type=ispag_workflow';

    /** @var array slug => [group, parent, cap, title] des pages existantes, calculé à la fin de la construction du menu */
    private static $pages = [];

    /** @var array clé de groupe => [menu, entrée de menu visible] */
    private static $leads = [];

    public static function init() {
        add_action('admin_menu', [self::class, 'organize'], 9999);
        add_filter('parent_file', [self::class, 'parent_file'], 20);
        add_filter('submenu_file', [self::class, 'submenu_file'], 20);
        add_action('in_admin_header', [self::class, 'tabs']);
        add_action('admin_head', [self::class, 'css']);
    }

    /**
     * Groupes dans l'ordre d'affichage : clé => [titre, [slugs de page dans l'ordre des onglets], menu].
     * WORKFLOWS (la liste native) ne doit jamais être la première page d'un groupe : un lien vers cette adresse exacte dans un autre menu
     * ferait croire à WordPress que les pages du type d'article dépendent de ce menu, et il en refuserait l'accès.
     */
    public static function groups(): array {
        $groups = [
            // ISPAG CRM
            'companies'    => [__('Companies', 'creation-reservoir'), ['ispag-entreprises', 'ispag-entreprise-add'], self::CRM],
            'requests'     => [__('Requests & tenders', 'creation-reservoir'), ['ispag-offer-requests', 'ispag-simap-sync'], self::CRM],
            'crm'          => [__('Sales follow-up', 'creation-reservoir'), ['ispag-crm-follow-up', 'ispag-objections', 'ispag-crm-gifts', 'ispag-crisis'], self::CRM],
            'workflows'    => [__('Workflows', 'creation-reservoir'), ['ispag-wf-builder', 'ispag-my-workflows', self::WORKFLOWS, 'ispag-sequences'], self::CRM],
            'briefings'    => [__('Automatic briefings', 'creation-reservoir'), ['ispag-daily-briefing', 'ispag-week-plan', 'ispag-weekly-point'], self::CRM],
            'connections'  => [__('Integrations', 'creation-reservoir'), ['ispag-whatsapp-settings', 'ispag-agenda-sync', 'ispag-carddav', 'ispag-brevo-orphans', 'ispag-mail-log-check'], self::CRM],
            'crm-tools'    => [__('Imports & clean-up', 'creation-reservoir'), ['ispag_import_companies', 'ispag_import_projects', 'ispag-import-stage-map', 'ispag-uid-validation', 'ispag-contact-civility-fill', 'ispag-deal-contacts-cleanup', 'ispag-regen-display-names', 'ispag-media-dedup'], self::CRM],
            // ISPAG Settings
            'general'      => [__('General', 'creation-reservoir'), ['ispag-settings', 'ispag-rights', 'ispag-reference-tables', 'ispag-ai', 'ispag-dashboard-settings'], self::SETTINGS],
            'projects'     => [__('Projects & offers', 'creation-reservoir'), ['ispag-plan-reminders', 'ispag-phase-mails', 'ispag-offer-pdf-settings', 'ispag-calendar-sync'], self::SETTINGS],
            'purchases'    => [__('Purchases, stock & invoicing', 'creation-reservoir'), ['ispag-achats-settings', 'ispag-prepayments', 'ispag-invoice-settings', 'ispag-mail-templates', 'ispag-stock-locations', 'ispag-stock-costs'], self::SETTINGS],
            'prices'       => [__('Articles & prices', 'creation-reservoir'), ['ispag-price-list-pages', 'ispag-price-list-check', 'ispag_article_import', 'ispag_sales_price_import', 'ispag_purchase_price_import', 'ispag-warranty-cleanup'], self::SETTINGS],
            'tanks'        => [__('Tanks & simulator', 'creation-reservoir'), ['ispag-tank-data', 'ispag-tank-rules', 'ispag-tank-standard-fittings', 'ispag-tank-simulator-settings', 'ispag-sim-licences', 'ispag-welding-sheet-settings', 'ispag-logbook-dashboard', 'ispag-tank-design-stats', 'ispag-valves-stats'], self::SETTINGS],
            'system'       => [__('System', 'creation-reservoir'), ['ispag-updates', 'ispag-pages', 'ispag-query-profile'], self::SETTINGS],
        ];
        return (array) apply_filters('ispag_admin_groups', $groups);
    }

    /** Onglets dont le titre de menu d'origine n'est pas traduit, ou répète « ISPAG ». Les autres gardent leur titre. */
    private static function labels(): array {
        return [
            'ispag-settings'              => __('General', 'creation-reservoir'),
            'ispag-rights'                => __('Rights', 'creation-reservoir'),
            'ispag-reference-tables'      => __('Reference tables', 'creation-reservoir'),
            'ispag-stock-locations'       => __('Stock locations', 'creation-reservoir'),
            'ispag-stock-costs'           => __('Stock costs', 'creation-reservoir'),
            'ispag-query-profile'         => __('Query log', 'creation-reservoir'),
            'ispag-updates'               => __('Updates', 'creation-reservoir'),
            'ispag-pages'                 => __('Site pages', 'creation-reservoir'),
            'ispag-crisis'                => __('Crisis tracking', 'creation-reservoir'),
            'ispag-daily-briefing'        => __('My day', 'creation-reservoir'),
            'ispag-week-plan'             => __('My week', 'creation-reservoir'),
            'ispag-weekly-point'          => __('Monday point', 'creation-reservoir'),
            'ispag-agenda-sync'           => __('iPhone calendar', 'creation-reservoir'),
            'ispag-sequences'             => __('Sequences', 'creation-reservoir'),
            'ispag-uid-validation'        => __('Commercial register', 'creation-reservoir'),
            'ispag_import_companies'      => __('Import companies', 'creation-reservoir'),
            'ispag_import_projects'       => __('Import deals', 'creation-reservoir'),
            'ispag_article_import'        => __('Import articles', 'creation-reservoir'),
            'ispag_sales_price_import'    => __('Import sales prices', 'creation-reservoir'),
            'ispag_purchase_price_import' => __('Import purchase prices', 'creation-reservoir'),
        ];
    }

    /** Entrées de menu existantes, indexées par slug : parent, index, cap, titre ; top = entrée de premier niveau sans sous-menu à son nom. */
    private static function registered(): array {
        global $menu, $submenu;
        $out = [];
        foreach ((array) $menu as $i => $it) {
            if (empty($it[2])) continue;
            $out[(string) $it[2]] = ['parent' => (string) $it[2], 'index' => $i, 'cap' => (string) $it[1], 'title' => wp_strip_all_tags((string) $it[0]), 'top' => true];
        }
        foreach ((array) $submenu as $parent => $items) {
            foreach ((array) $items as $i => $it) {
                if (!isset($it[2])) continue;
                $out[(string) $it[2]] = ['parent' => (string) $parent, 'index' => $i, 'cap' => (string) $it[1], 'title' => wp_strip_all_tags((string) $it[0]), 'top' => false];
            }
        }
        return $out;
    }

    public static function organize() {
        global $menu, $submenu;
        $reg = self::registered();
        $labels = self::labels();
        self::$pages = [];
        self::$leads = [];
        $weights = [];   // [parent][index] => poids de tri
        $gi = 0;
        foreach (self::groups() as $key => $g) {
            $gi++;
            $present = array_values(array_filter($g[1], function ($slug) use ($reg) { return isset($reg[$slug]); }));
            if (!$present) continue;
            foreach ($present as $slug) self::$pages[$slug] = ['group' => $key, 'parent' => $reg[$slug]['parent'], 'cap' => $reg[$slug]['cap'], 'title' => $labels[$slug] ?? $reg[$slug]['title']];
            // Le chef de file du groupe : première page présente qu'on peut ouvrir ; les autres sont masquées du menu
            $lead = null;
            foreach ($present as $slug) { if (current_user_can($reg[$slug]['cap'])) { $lead = $slug; break; } }
            // Menu du groupe ; absent (plugin désactivé, groupe ajouté par un filtre sans menu) : celui où la page est déclarée
            $target = $g[2] ?? '';
            if ($lead !== null && !isset($reg[$target])) $target = $reg[$lead]['parent'];
            foreach ($present as $slug) {
                $p = $reg[$slug]['parent']; $i = $reg[$slug]['index'];
                if ($slug === $lead) {
                    $title = count($present) > 1 ? $g[0] : self::$pages[$slug]['title'];
                    if ($p === $target && !$reg[$slug]['top']) {
                        $submenu[$p][$i][0] = $title;
                        $weights[$p][$i] = $gi * 10;
                        self::$leads[$key] = [$target, $slug];
                        continue;
                    }
                    $link = self::link($slug, $p);
                    $submenu[$target][] = [$title, $reg[$slug]['cap'], $link, $title];
                    $weights[$target][array_key_last($submenu[$target])] = $gi * 10;
                    self::$leads[$key] = [$target, $link];
                }
                if ($reg[$slug]['top']) {
                    if ($p !== $target) self::hide($menu[$i]);
                } else {
                    self::hide($submenu[$p][$i]);
                    $weights[$p][$i] = $gi * 10 + 1;
                }
            }
        }
        // Le menu de premier niveau du type d'article « Workflows » fait doublon avec le groupe
        if (isset(self::$leads['workflows'], $reg[self::WORKFLOWS])) {
            foreach ($menu as $i => $it) if (($it[2] ?? '') === self::WORKFLOWS) self::hide($menu[$i]);
        }
        // Libellé changé ici seulement : les noms de crochets des pages du CRM dépendent du titre donné à l'enregistrement
        foreach ($menu as $i => $it) if (($it[2] ?? '') === self::CRM) $menu[$i][0] = 'ISPAG CRM';
        // Ordre des menus ISPAG : page d'accueil du menu d'abord, puis les groupes dans l'ordre, puis les pages hors groupe
        foreach ([self::CRM, self::SETTINGS] as $parent) {
            if (empty($submenu[$parent])) continue;
            $w = $weights[$parent] ?? [];
            $items = $submenu[$parent];
            $first = array_key_first($items);
            uksort($items, function ($a, $b) use ($w, $first) {
                $wa = $a === $first ? -1 : ($w[$a] ?? 9000); $wb = $b === $first ? -1 : ($w[$b] ?? 9000);
                return $wa === $wb ? $a <=> $b : $wa <=> $wb;
            });
            $submenu[$parent] = array_values($items);
        }
    }

    private static function hide(array &$item) {
        $item[4] = trim((string) ($item[4] ?? '') . ' ' . self::HIDDEN);
    }

    /**
     * Juste avant l'affichage du menu : le contrôle d'accès de WordPress est passé, les entrées masquées peuvent être retirées.
     * Une page ISPAG garde ouvert le menu de son groupe, où qu'elle soit déclarée.
     */
    public static function parent_file($file) {
        global $menu, $submenu, $pagenow, $self, $_wp_real_parent_file;
        $visible = function ($it) { return strpos((string) ($it[4] ?? ''), self::HIDDEN) === false; };
        $menu = array_filter((array) $menu, $visible);
        foreach ((array) $submenu as $parent => $items) $submenu[$parent] = array_filter((array) $items, $visible);
        if (isset(self::$leads['workflows'])) unset($submenu[self::WORKFLOWS]);

        $lead = self::$leads[self::$pages[self::current_slug()]['group'] ?? ''] ?? null;
        if (!$lead) return $file;
        if ($pagenow === 'tools.php') {
            // WordPress rouvre le menu Outils d'après le nom du fichier : neutralisé le temps d'afficher le menu
            $pagenow = $self = 'admin.php';
            add_action('adminmenu', function () { $GLOBALS['pagenow'] = $GLOBALS['self'] = 'tools.php'; });
        }
        return $_wp_real_parent_file[$lead[0]] ?? $lead[0];
    }

    /** Dans un groupe, le menu garde allumée l'entrée du groupe, quelle que soit la page ouverte. */
    public static function submenu_file($file) {
        $slug = self::current_slug();
        return self::$leads[self::$pages[$slug]['group'] ?? ''][1] ?? $file;
    }

    private static function current_slug(): string {
        global $typenow;
        if (isset($_GET['page'])) return sanitize_key(wp_unslash($_GET['page']));
        return $typenow === 'ispag_workflow' ? self::WORKFLOWS : '';
    }

    /** Adresse d'une page, relative à wp-admin. */
    private static function link($slug, $parent): string {
        if (strpos($slug, '.php') !== false) return $slug;
        return add_query_arg('page', $slug, strpos($parent, '.php') !== false ? $parent : 'admin.php');
    }

    /** Onglets du groupe en tête de la page ouverte (au moins deux pages accessibles). */
    public static function tabs() {
        $slug = self::current_slug();
        if ($slug === '' || !isset(self::$pages[$slug])) return;
        $key = self::$pages[$slug]['group'];
        $groups = self::groups();
        $tabs = [];
        foreach ($groups[$key][1] as $s) {
            if (isset(self::$pages[$s]) && current_user_can(self::$pages[$s]['cap'])) $tabs[$s] = self::$pages[$s];
        }
        if (count($tabs) < 2) return;
        echo '<div class="ispag-grp-tabs"><span class="ispag-grp-title">' . esc_html($groups[$key][0]) . '</span><nav class="nav-tab-wrapper" aria-label="' . esc_attr($groups[$key][0]) . '">';
        foreach ($tabs as $s => $p) {
            echo '<a class="nav-tab' . ($s === $slug ? ' nav-tab-active' : '') . '" href="' . esc_url(admin_url(self::link($s, $p['parent']))) . '">' . esc_html($p['title']) . '</a>';
        }
        echo '</nav></div>';
    }

    public static function css() {
        echo '<style>.ispag-grp-tabs{margin:14px 20px 0 0;display:flex;align-items:flex-end;gap:14px;flex-wrap:wrap}'
            . '.ispag-grp-title{font-size:13px;font-weight:700;color:#646970;text-transform:uppercase;letter-spacing:.04em;padding-bottom:9px}'
            . '.ispag-grp-tabs .nav-tab-wrapper{flex:1;margin:0;border-bottom:1px solid #c3c4c7}'
            . '.ispag-grp-tabs + .wrap,.ispag-grp-tabs ~ #wpbody-content .wrap{margin-top:12px}</style>';
    }
}
