<?php
defined('ABSPATH') || exit;

/**
 * Pages de présentation d'un chapitre de la liste de prix (ex. réservoirs sur mesure ISPAG), conçues dans l'outil en BLOCS EMPILÉS
 * (décision de Cyril, 12.12.2026) : chaque page est une suite de blocs (titre + texte + photo, trois cartes, encadré, étapes, tableau simple,
 * photos, QR code, texte), imprimés les uns sous les autres ; un bloc qui ne tient plus sur la page passe à la suivante.
 * Les pages sont rattachées à un type d'article et imprimées avant (« before ») ou après (« after ») le contenu de son chapitre.
 *
 * Textes saisis en FR, DE, IT et EN ; le PDF prend la langue de la liste (aujourd'hui FR ou DE). Un champ vide n'est pas imprimé.
 * Images, liens et QR code : les mêmes pour toutes les langues.
 *
 * Stockage : option `ispag_pl_chapter_pages` = liste de pages
 *   ['type' => id, 'where' => 'before'|'after', 'order' => n, 'on' => bool,
 *    'blocks' => [['kind' => …, 'order' => n, 'img' => id, 'img2' => id, 'url' => '', 'txt' => ['fr' => [clé => texte], 'de' => …, 'it' => …, 'en' => …]], …]]
 */
class ISPAG_Price_List_Chapter_Pages {

    const OPTION = 'ispag_pl_chapter_pages';
    const ACTION = 'ispag_price_list_chapter_pages_save';
    const ACTION_PREVIEW = 'ispag_price_list_chapter_pages_preview';
    const LANGS = ['fr' => 'FR', 'de' => 'DE', 'it' => 'IT', 'en' => 'EN'];
    const END = -1;                 // « chapitre » spécial : fin de la liste, juste avant les CGV (formulaire de demande d'offre)
    const START = -2;               // « chapitre » spécial : début de la liste, juste après le sommaire (page « À vos côtés »)
    const HALF_KINDS = ['box', 'fields', 'checks', 'qr'];
    /** Blocs qui peuvent prendre une partie de la largeur (1/2, 1/3, 1/4) : mêmes que ISPAG_Price_List_Blocks_PDF::PART_KINDS. */
    const PART_KINDS = ['box', 'fields', 'checks', 'qr', 'map', 'text', 'contact'];
    const WIDTHS = [1 => '1', 2 => '1/2', 3 => '1/3', 4 => '1/4'];

    /** Types de blocs : textes saisis par langue (clé => [libellé, lignes]), images, lien. */
    public static function kinds() {
        return [
            'hero' => ['label' => __('Title, text and photo', 'creation-reservoir'), 'img' => 1, 'url' => false, 'txt' => [
                'title'  => [__('Title (dark)', 'creation-reservoir'), 1],
                'accent' => [__('Title, end in red', 'creation-reservoir'), 1],
                'text'   => [__('Text', 'creation-reservoir'), 5],
            ]],
            'text' => ['label' => __('Text', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'title' => [__('Title', 'creation-reservoir'), 1],
                'text'  => [__('Text', 'creation-reservoir'), 5],
            ]],
            'cards' => ['label' => __('Three numbered cards', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'c1_title' => [__('Card 1 title', 'creation-reservoir'), 1], 'c1_text' => [__('Card 1 text', 'creation-reservoir'), 3],
                'c2_title' => [__('Card 2 title', 'creation-reservoir'), 1], 'c2_text' => [__('Card 2 text', 'creation-reservoir'), 3],
                'c3_title' => [__('Card 3 title', 'creation-reservoir'), 1], 'c3_text' => [__('Card 3 text', 'creation-reservoir'), 3],
            ]],
            'box' => ['label' => __('Box (title, text, link)', 'creation-reservoir'), 'img' => 1, 'url' => true, 'n' => __('Icon (0 none, 1 people, 2 pin, 3 phone; a photo replaces it)', 'creation-reservoir'), 'txt' => [
                'title' => [__('Title', 'creation-reservoir'), 1],
                'text'  => [__('Text', 'creation-reservoir'), 4],
                'link'  => [__('Link text (framed, needs the link address)', 'creation-reservoir'), 1],
            ]],
            'steps' => ['label' => __('Steps (one per line)', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'title' => [__('Title (white on red)', 'creation-reservoir'), 1],
                'intro' => [__('Introduction', 'creation-reservoir'), 3],
                'steps' => [__('Steps, one per line', 'creation-reservoir'), 7],
            ]],
            'table' => ['label' => __('Simple table', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'title' => [__('Title', 'creation-reservoir'), 1],
                'head'  => [__('Column headings, separated by |', 'creation-reservoir'), 1],
                'rows'  => [__('Rows, one per line, cells separated by |', 'creation-reservoir'), 5],
            ]],
            'photos' => ['label' => __('One or two photos', 'creation-reservoir'), 'img' => 2, 'url' => false, 'txt' => []],
            'qr' => ['label' => __('QR code with text', 'creation-reservoir'), 'img' => 0, 'url' => true, 'txt' => [
                'title'    => [__('Title', 'creation-reservoir'), 1],
                'subtitle' => [__('Subtitle (red)', 'creation-reservoir'), 1],
                'text'     => [__('Text', 'creation-reservoir'), 3],
            ]],
            'heading' => ['label' => __('Form title and contact line', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'title' => [__('Title', 'creation-reservoir'), 1],
                'text'  => [__('Contact line ({mail}, {phone} allowed)', 'creation-reservoir'), 1],
            ]],
            'fields' => ['label' => __('Form: fields to fill in', 'creation-reservoir'), 'img' => 0, 'url' => false, 'n' => __('Columns (1 to 3)', 'creation-reservoir'), 'txt' => [
                'title' => [__('Section title', 'creation-reservoir'), 1],
                'lines' => [__('Fields, one per line: label|unit', 'creation-reservoir'), 4],
            ]],
            'checks' => ['label' => __('Form: tick boxes', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'title' => [__('Section title', 'creation-reservoir'), 1],
                'lines' => [__('Boxes, one per line (label|unit adds a line to fill in)', 'creation-reservoir'), 4],
            ]],
            'map' => ['label' => __('Map of Switzerland with sites', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'title' => [__('Title (red)', 'creation-reservoir'), 1],
                'text'  => [__('Text with the map', 'creation-reservoir'), 3],
                'sites' => [__('Sites, one per line: name|latitude|longitude (first line = head office, bigger dot)', 'creation-reservoir'), 6],
            ]],
            'contact' => ['label' => __('Contact (phone icon, two cards)', 'creation-reservoir'), 'img' => 0, 'url' => true, 'txt' => [
                'title'   => [__('Title', 'creation-reservoir'), 1],
                's_title' => [__('Left card title', 'creation-reservoir'), 1],
                's_text'  => [__('Left card text ({mail}, {phone}, {web} allowed)', 'creation-reservoir'), 3],
                'c_title' => [__('Right card title', 'creation-reservoir'), 1],
                'c_text'  => [__('Right card text', 'creation-reservoir'), 2],
                'link'    => [__('Link text (needs the link address)', 'creation-reservoir'), 1],
            ]],
            'grid' => ['label' => __('Form: table to fill in', 'creation-reservoir'), 'img' => 0, 'url' => false, 'n' => __('Empty rows added', 'creation-reservoir'), 'txt' => [
                'title' => [__('Section title', 'creation-reservoir'), 1],
                'head'  => [__('Column headings, separated by |', 'creation-reservoir'), 1],
                'rows'  => [__('Row labels, one per line', 'creation-reservoir'), 5],
            ]],
        ];
    }

    /** Clés de texte de chaque type de bloc (sans libellés : utilisable sans WordPress). */
    const TEXT_KEYS = [
        'hero' => ['title', 'accent', 'text'], 'text' => ['title', 'text'],
        'cards' => ['c1_title', 'c1_text', 'c2_title', 'c2_text', 'c3_title', 'c3_text'],
        'box' => ['title', 'text', 'link'], 'steps' => ['title', 'intro', 'steps'], 'table' => ['title', 'head', 'rows'],
        'photos' => [], 'qr' => ['title', 'subtitle', 'text'],
        'heading' => ['title', 'text'], 'fields' => ['title', 'lines'], 'checks' => ['title', 'lines'], 'grid' => ['title', 'head', 'rows'],
        'map' => ['title', 'text', 'sites'],
        'contact' => ['title', 's_title', 's_text', 'c_title', 'c_text', 'link'],
    ];

    public static function init() {
        add_action('admin_post_' . self::ACTION, [self::class, 'handle_save']);
        add_action('admin_post_' . self::ACTION_PREVIEW, [self::class, 'handle_preview']);
    }

    // ------------------------------------------------------------------ Données

    public static function all() {
        $list = get_option(self::OPTION, []);
        $list = is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
        // Formulaire de demande d'offre présent par défaut (demande de Cyril, 12.12.2026) : tant qu'aucune page « fin de liste » n'est
        // enregistrée, la page de départ est utilisée et affichée dans l'outil (enregistrer la garde ; décocher « Include » la retire du PDF).
        $has_end = $has_start = false;
        foreach ($list as $p) {
            if ((int) ($p['type'] ?? 0) === self::END) $has_end = true;
            if ((int) ($p['type'] ?? 0) === self::START) $has_start = true;
        }
        if (!$has_end) foreach (self::seed_quote_form() as $sp) $list[] = ['type' => self::END] + $sp;
        // Page « À vos côtés » (ancienne page 4 en PDF fixe, refaite en blocs à la demande de Cyril, 13.12.2026) : même principe
        if (!$has_start) foreach (self::seed_start_page() as $sp) $list[] = ['type' => self::START] + $sp;
        return $list;
    }

    /**
     * Blocs d'une page dans une langue, prêts à dessiner : [['kind', 'img', 'img2', 'url', 't' => [clé => texte]], …], dans l'ordre.
     * Un bloc sans aucun contenu dans cette langue (ni texte, ni image) est omis.
     */
    public static function resolve(array $page, $lang) {
        $blocks = array_values(array_filter((array) ($page['blocks'] ?? []), 'is_array'));
        usort($blocks, function ($a, $b) { return (int) ($a['order'] ?? 0) <=> (int) ($b['order'] ?? 0); });
        $out = [];
        foreach ($blocks as $b) {
            $kind = (string) ($b['kind'] ?? '');
            if (!isset(self::TEXT_KEYS[$kind])) continue;
            $t = [];
            foreach (self::TEXT_KEYS[$kind] as $k) $t[$k] = trim(html_entity_decode((string) ($b['txt'][$lang][$k] ?? ''), ENT_QUOTES, 'UTF-8'));   // « &lt; 6 °C » déjà enregistré
            $img = (int) ($b['img'] ?? 0);
            $img2 = (int) ($b['img2'] ?? 0);
            if (!array_filter($t, 'strlen') && !$img && !$img2) continue;
            $out[] = ['kind' => $kind, 'img' => $img, 'img2' => $img2, 'url' => (string) ($b['url'] ?? ''), 'half' => !empty($b['half']), 'w' => self::width_of($b), 'n' => (int) ($b['n'] ?? 0), 't' => $t];
        }
        return $out;
    }

    /** Pages actives d'un type à une place (before / after), dans l'ordre, résolues dans la langue : [[blocs], …] (pages vides omises). */
    public static function for_type($type_id, $lang, $where) {
        $pages = array_values(array_filter(self::all(), function ($p) use ($type_id, $where) {
            return !empty($p['on']) && (int) ($p['type'] ?? 0) === (int) $type_id && (string) ($p['where'] ?? 'before') === $where;
        }));
        usort($pages, function ($a, $b) { return (int) ($a['order'] ?? 0) <=> (int) ($b['order'] ?? 0); });
        $out = [];
        foreach ($pages as $p) {
            $blocks = self::resolve($p, $lang);
            if ($blocks) $out[] = $blocks;
        }
        return $out;
    }

    /** Largeur d'un bloc : 1 (pleine), 2 (1/2), 3 (1/3) ou 4 (1/4) ; l'ancienne case « demi-largeur » vaut 1/2. */
    public static function width_of(array $b) {
        $w = (int) ($b['w'] ?? 0) ?: (!empty($b['half']) ? 2 : 1);
        return in_array((string) ($b['kind'] ?? ''), self::PART_KINDS, true) && isset(self::WIDTHS[$w]) ? $w : 1;
    }

    /** Bloc propre à partir du formulaire ; null si le type est inconnu. */
    public static function sanitize_block(array $in) {
        $kind = (string) ($in['kind'] ?? '');
        if (!isset(self::TEXT_KEYS[$kind])) return null;
        $b = ['kind' => $kind, 'order' => (int) ($in['order'] ?? 0), 'img' => absint($in['img'] ?? 0), 'img2' => absint($in['img2'] ?? 0),
              'url' => esc_url_raw(trim((string) ($in['url'] ?? ''))), 'half' => false, 'w' => self::width_of($in), 'n' => max(0, min(20, (int) ($in['n'] ?? 0))), 'txt' => []];
        foreach (array_keys(self::LANGS) as $l) {
            foreach (self::TEXT_KEYS[$kind] as $k) {
                // sanitize_textarea_field écrit « < » en « &lt; » : on garde le caractère (le texte est toujours échappé à l'affichage)
                $v = html_entity_decode(sanitize_textarea_field((string) ($in['txt'][$l][$k] ?? '')), ENT_QUOTES, 'UTF-8');
                if ($v !== '') $b['txt'][$l][$k] = $v;
            }
        }
        return $b;
    }

    /**
     * Pages de départ « réservoirs sur mesure » : textes des pages 26 à 31 de la liste V02 (Canva) en FR, traduits par Claude en DE, IT et EN
     * (à relire), sans photos ; tableaux des dimensions standards inox 316L et acier S235JR recopiés du V02. Fichier install/price-list-custom-tank-pages.json.
     */
    public static function seed_custom_tanks() {
        return self::seed_file('price-list-custom-tank-pages.json');
    }

    /**
     * Page de départ « formulaire de demande d'offre » (modèle de Cyril, 12.12.2026), en FR, DE, IT et EN (traductions de Claude, à relire).
     * Le QR code « Demande d'offre rapide » sans adresse prend le lien de demande d'offre rapide des réglages de la liste.
     */
    public static function seed_quote_form() {
        return self::seed_file('price-list-quote-form.json');
    }

    /**
     * Page de départ « À vos côtés, pour dynamiser votre activité » (relationnel, logistique, carte des sites, contacts), reprise de la page 4
     * de la liste (PDF fixe) en FR, traduite par Claude en DE, IT et EN (à relire). Fichier install/price-list-start-page.json.
     */
    public static function seed_start_page() {
        return self::seed_file('price-list-start-page.json');
    }

    private static function seed_file($name) {
        $file = dirname(__DIR__) . '/install/' . $name;
        $list = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($list)) return [];
        $out = [];
        foreach ($list as $p) {
            if (!is_array($p)) continue;
            $blocks = [];
            foreach ((array) ($p['blocks'] ?? []) as $b) if (is_array($b) && ($c = self::sanitize_block($b))) $blocks[] = $c;
            $out[] = ['where' => ($p['where'] ?? '') === 'after' ? 'after' : 'before', 'order' => (int) ($p['order'] ?? 0), 'on' => true, 'blocks' => $blocks];
        }
        return $out;
    }

    // ------------------------------------------------------------------ Enregistrement et aperçu

    public static function handle_save() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['_wpnonce'] ?? '', self::ACTION)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $in = isset($_POST['cp']) && is_array($_POST['cp']) ? wp_unslash($_POST['cp']) : [];
        $pages = [];
        foreach ($in as $p) {
            if (!is_array($p) || !empty($p['delete'])) continue;
            $type = (int) ($p['type'] ?? 0);
            if ($type !== self::END && $type !== self::START) $type = max(0, $type);
            if (!$type) continue;                                        // nouvelle page sans type : ignorée
            if (($p['seed'] ?? '') === 'custom_tanks') {                 // nouvelle page « à partir de » : les 6 pages du V02 pour ce type
                foreach (self::seed_custom_tanks() as $sp) $pages[] = ['type' => $type] + $sp;
                continue;
            }
            if (($p['seed'] ?? '') === 'quote_form') {                   // formulaire de demande d'offre
                foreach (self::seed_quote_form() as $sp) $pages[] = ['type' => $type] + $sp;
                continue;
            }
            if (($p['seed'] ?? '') === 'start_page') {                   // page « À vos côtés »
                foreach (self::seed_start_page() as $sp) $pages[] = ['type' => $type] + $sp;
                continue;
            }
            $blocks = [];
            foreach ((array) ($p['blocks'] ?? []) as $b) {
                if (!is_array($b) || !empty($b['delete'])) continue;
                $clean = self::sanitize_block($b);
                if ($clean) $blocks[] = $clean;
            }
            $add = (string) ($p['add'] ?? '');                          // « Add a block » : bloc vide ajouté à la fin
            if (isset(self::TEXT_KEYS[$add])) {
                $max = 0;
                foreach ($blocks as $b) $max = max($max, (int) $b['order']);
                $blocks[] = ['kind' => $add, 'order' => $max + 10, 'img' => 0, 'img2' => 0, 'url' => '', 'n' => 0, 'txt' => []];
            }
            usort($blocks, function ($a, $b) { return $a['order'] <=> $b['order']; });
            $pages[] = ['type' => $type, 'where' => (($p['where'] ?? '') === 'after') ? 'after' : 'before', 'order' => (int) ($p['order'] ?? 0),
                        'on' => !empty($p['on']), 'blocks' => $blocks];
        }
        update_option(self::OPTION, $pages, false);
        wp_safe_redirect(add_query_arg(['page' => ISPAG_Price_List_Check::PAGE, 'cp_saved' => 1], admin_url('admin.php')) . '#ispag-cp');
        exit;
    }

    public static function preview_url($i, $lang) {
        return wp_nonce_url(add_query_arg(['action' => self::ACTION_PREVIEW, 'i' => (int) $i, 'lang' => $lang], admin_url('admin-post.php')), self::ACTION_PREVIEW);
    }

    /** Aperçu PDF d'une page enregistrée (i), dans une des quatre langues de saisie. */
    public static function handle_preview() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_GET['_wpnonce'] ?? '', self::ACTION_PREVIEW)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $lang = sanitize_key($_GET['lang'] ?? 'fr');
        if (!isset(self::LANGS[$lang])) $lang = 'fr';
        $all = self::all();
        $i = (int) ($_GET['i'] ?? -1);
        $blocks = isset($all[$i]) ? self::resolve($all[$i], $lang) : [];
        if (!$blocks) wp_die(esc_html__('Nothing to preview.', 'creation-reservoir'), '', ['response' => 404]);
        $pdf = ISPAG_Price_List_Catalog_PDF::preview_chapter_pages([$blocks], $lang, ISPAG_Price_List_Check::contact_links());
        while (ob_get_level()) ob_end_clean();
        nocache_headers();
        $pdf->Output('I', 'ISPAG-chapter-page-preview-' . $lang . '.pdf');
        exit;
    }

    // ------------------------------------------------------------------ Formulaire

    private static function types() {
        global $wpdb;
        $t = $wpdb->prefix . 'achats_type_prestations';
        $out = [];
        foreach ((array) $wpdb->get_results("SELECT Id, type FROM `{$t}` ORDER BY sort ASC, Id ASC") as $r) $out[(int) $r->Id] = (string) $r->type;
        return $out;
    }

    private static function img_field($name, $id, $label) {
        $url = ($id && function_exists('wp_get_attachment_image_url')) ? wp_get_attachment_image_url($id, 'thumbnail') : '';
        $empty = __('No image', 'creation-reservoir');
        return '<span class="ispag-cp-img" data-empty="' . esc_attr($empty) . '">' . esc_html($label) . ' <input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr((string) (int) $id) . '"> '
            . '<span class="ispag-cp-prev">' . ($url ? '<img src="' . esc_url($url) . '" alt="" style="height:36px;width:auto;vertical-align:middle">' : '<em>' . esc_html($empty) . '</em>') . '</span> '
            . '<button type="button" class="button ispag-cp-pick">' . esc_html__('Choose image', 'creation-reservoir') . '</button> '
            . '<button type="button" class="button-link ispag-cp-clear">' . esc_html__('Remove', 'creation-reservoir') . '</button></span> ';
    }

    private static function block_box($pi, $bi, array $b, array $kinds) {
        $kind = (string) $b['kind'];
        $def  = $kinds[$kind];
        $name = 'cp[' . $pi . '][blocks][' . $bi . ']';
        echo '<div style="border-left:3px solid #c3c4c7;background:#f6f7f7;padding:6px 10px;margin:8px 0">';
        echo '<input type="hidden" name="' . esc_attr($name) . '[kind]" value="' . esc_attr($kind) . '">';
        echo '<p style="margin:2px 0 6px"><strong>' . esc_html($def['label']) . '</strong> &nbsp; ' . esc_html__('Order', 'creation-reservoir')
            . ' <input type="number" style="width:64px" name="' . esc_attr($name) . '[order]" value="' . esc_attr((string) (int) ($b['order'] ?? 0)) . '"> &nbsp; ';
        if ($def['img'] >= 1) echo self::img_field($name . '[img]', (int) ($b['img'] ?? 0), $def['img'] === 2 ? __('Photo 1', 'creation-reservoir') : __('Photo', 'creation-reservoir'));
        if ($def['img'] >= 2) echo self::img_field($name . '[img2]', (int) ($b['img2'] ?? 0), __('Photo 2', 'creation-reservoir'));
        if (!empty($def['n'])) echo esc_html($def['n']) . ' <input type="number" min="0" max="20" style="width:56px" name="' . esc_attr($name) . '[n]" value="' . esc_attr((string) (int) ($b['n'] ?? 0)) . '"> &nbsp; ';
        if (in_array($kind, self::PART_KINDS, true)) {           // largeur : blocs partiels consécutifs imprimés côte à côte
            $cur = self::width_of($b);
            echo esc_html__('Width', 'creation-reservoir') . ' <select name="' . esc_attr($name) . '[w]">';
            foreach (self::WIDTHS as $wv => $wl) echo '<option value="' . $wv . '"' . selected($cur, $wv, false) . '>' . esc_html($wv === 1 ? __('full', 'creation-reservoir') : $wl) . '</option>';
            echo '</select> <span class="description">' . esc_html__('(consecutive blocks side by side)', 'creation-reservoir') . '</span> &nbsp; ';
        }
        if ($def['url']) echo esc_html__('Link address', 'creation-reservoir') . ' <input type="url" class="regular-text" name="' . esc_attr($name) . '[url]" value="' . esc_attr((string) ($b['url'] ?? '')) . '" placeholder="https://"> ';
        echo '<label style="color:#b32d2e"><input type="checkbox" name="' . esc_attr($name) . '[delete]" value="1"> ' . esc_html__('Delete this block', 'creation-reservoir') . '</label></p>';
        if ($def['txt']) {
            echo '<table class="widefat" style="margin-bottom:4px"><thead><tr><th style="width:150px"></th>';
            foreach (self::LANGS as $L) echo '<th>' . esc_html($L) . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($def['txt'] as $k => [$label, $rows]) {
                echo '<tr><td>' . esc_html($label) . '</td>';
                foreach (array_keys(self::LANGS) as $l) {
                    echo '<td><textarea class="large-text" rows="' . (int) $rows . '" name="' . esc_attr($name . '[txt][' . $l . '][' . $k . ']') . '">' . esc_textarea((string) ($b['txt'][$l][$k] ?? '')) . '</textarea></td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }

    private static function page_box($pi, array $p, array $types, array $kinds) {
        $new  = empty($p['type']);
        $name = 'cp[' . $pi . ']';
        echo '<div style="border:1px solid #c3c4c7;background:#fff;padding:10px 14px;margin:10px 0">';
        echo '<p style="margin-top:0"><strong>' . ($new ? esc_html__('New page', 'creation-reservoir') : esc_html(sprintf(__('Page %d', 'creation-reservoir'), $pi + 1))) . '</strong> &nbsp; '
            . '<label><input type="checkbox" name="' . esc_attr($name) . '[on]" value="1"' . (($new || !empty($p['on'])) ? ' checked' : '') . '> ' . esc_html__('Include in the PDF', 'creation-reservoir') . '</label> &nbsp; '
            . esc_html__('Chapter', 'creation-reservoir') . ' <select name="' . esc_attr($name) . '[type]"><option value="">—</option>'
            . '<option value="' . self::START . '"' . selected((int) ($p['type'] ?? 0), self::START, false) . '>' . esc_html__('Start of the list, just after the table of contents', 'creation-reservoir') . '</option>'
            . '<option value="' . self::END . '"' . selected((int) ($p['type'] ?? 0), self::END, false) . '>' . esc_html__('End of the list, just before the terms and conditions', 'creation-reservoir') . '</option>';
        foreach ($types as $id => $label) echo '<option value="' . (int) $id . '"' . selected((int) ($p['type'] ?? 0), $id, false) . '>' . esc_html($label) . '</option>';
        echo '</select> &nbsp; <select name="' . esc_attr($name) . '[where]">'
            . '<option value="before"' . selected($p['where'] ?? 'before', 'before', false) . '>' . esc_html__('before the chapter content', 'creation-reservoir') . '</option>'
            . '<option value="after"' . selected($p['where'] ?? 'before', 'after', false) . '>' . esc_html__('after the chapter content', 'creation-reservoir') . '</option></select> &nbsp; '
            . esc_html__('Order', 'creation-reservoir') . ' <input type="number" style="width:64px" name="' . esc_attr($name) . '[order]" value="' . esc_attr((string) (int) ($p['order'] ?? 0)) . '">';
        if (!$new) {
            echo ' &nbsp; ' . esc_html__('Preview', 'creation-reservoir') . ' ';
            foreach (self::LANGS as $l => $L) echo '<a target="_blank" href="' . esc_url(self::preview_url($pi, $l)) . '">' . esc_html($L) . '</a> ';
            echo ' &nbsp; <label style="color:#b32d2e"><input type="checkbox" name="' . esc_attr($name) . '[delete]" value="1"> ' . esc_html__('Delete this page', 'creation-reservoir') . '</label>';
        }
        echo '</p>';
        if ($new) {
            echo '<p>' . esc_html__('Start from', 'creation-reservoir') . ' <select name="' . esc_attr($name) . '[seed]"><option value="">' . esc_html__('an empty page', 'creation-reservoir') . '</option>'
                . '<option value="custom_tanks">' . esc_html__('the custom tank pages of the 2026 price list (6 pages, texts to check, no photos)', 'creation-reservoir') . '</option>'
                . '<option value="quote_form">' . esc_html__('the offer request form (1 page)', 'creation-reservoir') . '</option>'
                . '<option value="start_page">' . esc_html__('the "By your side" page with the map of sites (1 page)', 'creation-reservoir') . '</option></select></p>';
        }
        foreach (array_values((array) ($p['blocks'] ?? [])) as $bi => $b) {
            if (is_array($b) && isset($kinds[(string) ($b['kind'] ?? '')])) self::block_box($pi, $bi, $b, $kinds);
        }
        echo '<p style="margin-bottom:0">' . esc_html__('Add a block', 'creation-reservoir') . ' <select name="' . esc_attr($name) . '[add]"><option value="">—</option>';
        foreach ($kinds as $k => $def) echo '<option value="' . esc_attr($k) . '">' . esc_html($def['label']) . '</option>';
        echo '</select> <span class="description">' . esc_html__('The block is added at the end when you save.', 'creation-reservoir') . '</span></p>';
        echo '</div>';
    }

    public static function render() {
        wp_enqueue_media();
        $pages = self::all();
        $types = self::types();
        $kinds = self::kinds();
        echo '<details id="ispag-cp" style="margin:12px 0"' . (isset($_GET['cp_saved']) ? ' open' : '') . '><summary style="cursor:pointer;font-weight:600">'
            . esc_html__('Chapter pages (presentation pages built from blocks)', 'creation-reservoir') . '</summary>';
        echo '<p class="description" style="max-width:900px">' . esc_html__('Pages printed in the chapter of an article type, before or after its content (price table, capacity table). Each page is a stack of blocks printed one under the other; a block that no longer fits goes to the next page. Texts are entered in French, German, Italian and English; the PDF uses the language of the price list, and an empty field is left out. A line starting with "- " becomes a bullet. Photos, links and QR codes are the same in every language.', 'creation-reservoir') . '</p>';
        if (isset($_GET['cp_saved'])) echo '<div class="notice notice-success inline"><p>' . esc_html__('Chapter pages saved.', 'creation-reservoir') . '</p></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION);
        foreach ($pages as $i => $p) self::page_box($i, $p, $types, $kinds);
        self::page_box(count($pages), [], $types, $kinds);
        echo '<p><button class="button button-primary">' . esc_html__('Save chapter pages', 'creation-reservoir') . '</button></p></form></details>';
        echo '<script>jQuery(function($){'
            . '$(document).on("click",".ispag-cp-pick",function(e){e.preventDefault();var $c=$(this).closest(".ispag-cp-img");'
            . 'var f=wp.media({title:"' . esc_js(__('Choose image', 'creation-reservoir')) . '",multiple:false,library:{type:"image"}});'
            . 'f.on("select",function(){var a=f.state().get("selection").first().toJSON();var u=(a.sizes&&a.sizes.thumbnail)?a.sizes.thumbnail.url:a.url;$c.find("input[type=hidden]").val(a.id);$c.find(".ispag-cp-prev").html($("<img>").attr("src",u).css({height:"36px",width:"auto","vertical-align":"middle"}));});f.open();});'
            . '$(document).on("click",".ispag-cp-clear",function(e){e.preventDefault();var $c=$(this).closest(".ispag-cp-img");$c.find("input[type=hidden]").val("0");$c.find(".ispag-cp-prev").html($("<em>").text($c.data("empty")));});'
            . '});</script>';
    }
}
