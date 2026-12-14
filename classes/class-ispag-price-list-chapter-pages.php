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
    const START = -2;               // « chapitre » spécial : début de la liste, juste après le sommaire (ex-page « À vos côtés »)
    const INTRO = -3;               // « chapitre » spécial : page 2, avant le sommaire (présentation d'ISPAG, remplace la 2e de couverture)
    const HALF_KINDS = ['box', 'fields', 'checks', 'qr'];
    /** Blocs qui peuvent prendre une partie de la largeur (1/2, 1/3, 1/4) : mêmes que ISPAG_Price_List_Blocks_PDF::PART_KINDS. */
    const PART_KINDS = ['box', 'fields', 'checks', 'qr', 'map', 'text', 'contact', 'figures'];
    const WIDTHS = [1 => '1', 2 => '1/2', 3 => '1/3', 4 => '1/4'];

    /** Types de blocs : textes saisis par langue (clé => [libellé, lignes]), images, lien. */
    public static function kinds() {
        return [
            'hero' => ['label' => __('Title, text and photo', 'creation-reservoir'), 'img' => 1, 'url' => false, 'n' => __('Photo framing', 'creation-reservoir'), 'n_opts' => self::crop_opts(), 'txt' => [
                'title'  => [__('Title (dark)', 'creation-reservoir'), 1],
                'accent' => [__('Title, end in red', 'creation-reservoir'), 1],
                'text'   => [__('Text', 'creation-reservoir'), 5],
            ]],
            'text' => ['label' => __('Text', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'title' => [__('Title', 'creation-reservoir'), 1],
                'text'  => [__('Text', 'creation-reservoir'), 5],
            ]],
            'cards' => ['label' => __('Three numbered cards', 'creation-reservoir'), 'img' => 0, 'url' => false, 'ic' => 3, 'txt' => [
                'c1_title' => [__('Card 1 title', 'creation-reservoir'), 1], 'c1_text' => [__('Card 1 text', 'creation-reservoir'), 3],
                'c2_title' => [__('Card 2 title', 'creation-reservoir'), 1], 'c2_text' => [__('Card 2 text', 'creation-reservoir'), 3],
                'c3_title' => [__('Card 3 title', 'creation-reservoir'), 1], 'c3_text' => [__('Card 3 text', 'creation-reservoir'), 3],
            ]],
            'box' => ['label' => __('Box (title, text, link)', 'creation-reservoir'), 'img' => 1, 'url' => true, 'n' => __('Icon (a photo replaces it)', 'creation-reservoir'),
                'n_opts' => [0 => __('none', 'creation-reservoir')] + self::icon_library(), 'txt' => [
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
                'note'  => [__('Note under the table (small grey text, optional)', 'creation-reservoir'), 2],
            ]],
            'photos' => ['label' => __('One or two photos', 'creation-reservoir'), 'img' => 2, 'url' => false, 'n' => __('Photo framing', 'creation-reservoir'), 'n_opts' => self::crop_opts(), 'txt' => []],
            'qr' => ['label' => __('QR code with text', 'creation-reservoir'), 'img' => 0, 'url' => true, 'txt' => [
                'title'    => [__('Title', 'creation-reservoir'), 1],
                'subtitle' => [__('Subtitle (red)', 'creation-reservoir'), 1],
                'text'     => [__('Text', 'creation-reservoir'), 3],
            ]],
            'heading' => ['label' => __('Form title and contact line', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'title' => [__('Title', 'creation-reservoir'), 1],
                'text'  => [__('Contact line ({mail}, {phone} allowed)', 'creation-reservoir'), 1],
            ]],
            'fields' => ['label' => __('Form: fields to fill in', 'creation-reservoir'), 'img' => 0, 'url' => false, 'n' => __('Columns', 'creation-reservoir'), 'n_opts' => [1 => '1', 2 => '2', 3 => '3'], 'txt' => [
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
            'figures' => ['label' => __('Key figures (up to 4)', 'creation-reservoir'), 'img' => 0, 'url' => false, 'txt' => [
                'title' => [__('Title', 'creation-reservoir'), 1],
                'lines' => [__('Figures, one per line: figure|text below', 'creation-reservoir'), 4],
            ]],
            'grid' => ['label' => __('Form: table to fill in', 'creation-reservoir'), 'img' => 0, 'url' => false, 'n' => __('Empty rows added', 'creation-reservoir'), 'txt' => [
                'title' => [__('Section title', 'creation-reservoir'), 1],
                'head'  => [__('Column headings, separated by |', 'creation-reservoir'), 1],
                'rows'  => [__('Row labels, one per line', 'creation-reservoir'), 5],
            ]],
        ];
    }

    /** Cadrage d'une photo : 0 = remplit le cadre (recadrée), 1 = photo entière (non recadrée). */
    private static function crop_opts() {
        return [0 => __('Fill the frame (cropped)', 'creation-reservoir'), 1 => __('Whole photo (not cropped)', 'creation-reservoir')];
    }

    /** Clés de texte de chaque type de bloc (sans libellés : utilisable sans WordPress). */
    const TEXT_KEYS = [
        'hero' => ['title', 'accent', 'text'], 'text' => ['title', 'text'],
        'cards' => ['c1_title', 'c1_text', 'c2_title', 'c2_text', 'c3_title', 'c3_text'],
        'box' => ['title', 'text', 'link'], 'steps' => ['title', 'intro', 'steps'], 'table' => ['title', 'head', 'rows', 'note'],
        'photos' => [], 'qr' => ['title', 'subtitle', 'text'],
        'heading' => ['title', 'text'], 'fields' => ['title', 'lines'], 'checks' => ['title', 'lines'], 'grid' => ['title', 'head', 'rows'],
        'map' => ['title', 'text', 'sites'],
        'contact' => ['title', 's_title', 's_text', 'c_title', 'c_text', 'link'],
        'figures' => ['title', 'lines'],
    ];

    public static function init() {
        add_action('admin_post_' . self::ACTION, [self::class, 'handle_save']);
        add_action('admin_post_' . self::ACTION_PREVIEW, [self::class, 'handle_preview']);
        add_action('admin_post_' . self::ACTION_OP, [self::class, 'handle_op']);
        add_action('admin_menu', [self::class, 'admin_menu'], 21);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
    }

    // ------------------------------------------------------------------ Données

    public static function all() {
        $list = get_option(self::OPTION, []);
        $list = is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
        // Formulaire de demande d'offre présent par défaut (demande de Cyril, 12.12.2026) : tant qu'aucune page « fin de liste » n'est
        // enregistrée, la page de départ est utilisée et affichée dans l'outil (enregistrer la garde ; décocher « Include » la retire du PDF).
        $has_end = $has_intro = false;
        foreach ($list as $p) {
            if ((int) ($p['type'] ?? 0) === self::END) $has_end = true;
            if ((int) ($p['type'] ?? 0) === self::INTRO) $has_intro = true;
        }
        if (!$has_end) foreach (self::seed_quote_form() as $sp) $list[] = ['type' => self::END] + $sp;
        // Page de présentation d'ISPAG en page 2, en face du sommaire (demande de Cyril, 13.12.2026 : présenter ISPAG au client sur le livret,
        // à la place d'un PowerPoint) : même principe. Elle reprend la carte et le Groupe Roth de l'ancienne page « À vos côtés », qui n'est
        // plus ajoutée d'office (Cyril, 13.12.2026) ; si elle a été enregistrée, la décocher ou la supprimer dans « Price list pages ».
        if (!$has_intro) foreach (self::seed_presentation() as $sp) $list[] = ['type' => self::INTRO] + $sp;
        return $list;
    }

    /**
     * Bibliothèque d'icônes des cartes et des encadrés (dessinées au trait rouge dans le PDF, ISPAG_Price_List_Catalog_PDF::lib_icon).
     * Les numéros sont enregistrés dans les blocs : ne jamais les renuméroter, ajouter les nouvelles à la fin.
     */
    public static function icon_library() {
        return [
            1  => __('people', 'creation-reservoir'),
            2  => __('pin', 'creation-reservoir'),
            3  => __('phone', 'creation-reservoir'),
            4  => __('ruler and compass', 'creation-reservoir'),
            5  => __('check', 'creation-reservoir'),
            6  => __('truck', 'creation-reservoir'),
            7  => __('wrench', 'creation-reservoir'),
            8  => __('flame', 'creation-reservoir'),
            9  => __('snowflake', 'creation-reservoir'),
            10 => __('water drop', 'creation-reservoir'),
            11 => __('clock', 'creation-reservoir'),
            12 => __('shield', 'creation-reservoir'),
            13 => __('gear', 'creation-reservoir'),
            14 => __('screen', 'creation-reservoir'),
            15 => __('tank', 'creation-reservoir'),
            16 => __('leaf', 'creation-reservoir'),
            17 => __('factory', 'creation-reservoir'),
            18 => __('document', 'creation-reservoir'),
        ];
    }

    /** Icônes des 3 cartes (0 = numéro) ; un ancien bloc réglé sur « icônes » (n = 1) vaut deux personnes, règle et compas, coche. */
    public static function card_icons(array $b) {
        if (isset($b['ic']) && is_array($b['ic'])) {
            $lib = self::icon_library();
            $out = [];
            for ($j = 0; $j < 3; $j++) { $v = (int) ($b['ic'][$j] ?? 0); $out[] = isset($lib[$v]) ? $v : 0; }
            return $out;
        }
        return (int) ($b['n'] ?? 0) === 1 ? [1, 4, 5] : [0, 0, 0];
    }

    /**
     * Blocs d'une page dans une langue, prêts à dessiner : [['kind', 'img', 'img2', 'url', 't' => [clé => texte]], …], dans l'ordre.
     * Un bloc sans aucun contenu dans cette langue (ni texte, ni image) est omis.
     */
    public static function resolve(array $page, $lang) {
        $exch_qr = self::is_exchanger_type((int) ($page['type'] ?? 0));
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
            $url = (string) ($b['url'] ?? '');
            // QR code sans lien propre sur une page des échangeurs à plaques : formulaire échangeur (réglage de la liste de prix)
            if ($kind === 'qr' && $url === '' && $exch_qr) $url = (string) (ISPAG_Price_List_Check::contact_links()['quote_exchanger'] ?? '');
            $out[] = ['kind' => $kind, 'img' => $img, 'img2' => $img2, 'url' => $url, 'half' => !empty($b['half']), 'w' => self::width_of($b), 'n' => (int) ($b['n'] ?? 0),
                      'pw' => (int) ($b['pw'] ?? 0), 'ph' => (int) ($b['ph'] ?? 0), 'crop' => self::clean_crop($b['crop'] ?? []), 't' => $t];
            if ($kind === 'cards') $out[count($out) - 1]['ic'] = self::card_icons($b);
        }
        return $out;
    }

    /** Types d'article des échangeurs à plaques (5 « Plate exchanger », 500 ses accessoires) : leur QR code ouvre le formulaire échangeur. */
    public static function is_exchanger_type($type_id) {
        return in_array((int) $type_id, array_map('intval', (array) apply_filters('ispag_pl_exchanger_types', [5, 500])), true);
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
    /** Recadrage des photos : ['img' => [x %, y %, zoom], 'img2' => …] ; valeurs par défaut (centré, sans zoom) omises. */
    public static function clean_crop($in) {
        $out = [];
        foreach (['img', 'img2'] as $k) {
            $c = is_array($in) && isset($in[$k]) ? $in[$k] : null;
            if (!is_array($c)) continue;
            $x = max(0, min(100, round((float) ($c[0] ?? $c['x'] ?? 50), 1)));
            $y = max(0, min(100, round((float) ($c[1] ?? $c['y'] ?? 50), 1)));
            $z = max(1, min(4, round((float) ($c[2] ?? $c['z'] ?? 1), 2)));
            if ($x != 50 || $y != 50 || $z != 1) $out[$k] = [$x, $y, $z];
        }
        return $out;
    }

    public static function sanitize_block(array $in) {
        $kind = (string) ($in['kind'] ?? '');
        if (!isset(self::TEXT_KEYS[$kind])) return null;
        $b = ['kind' => $kind, 'order' => (int) ($in['order'] ?? 0), 'img' => absint($in['img'] ?? 0), 'img2' => absint($in['img2'] ?? 0),
              'url' => esc_url_raw(trim((string) ($in['url'] ?? ''))), 'half' => false, 'w' => self::width_of($in), 'n' => max(0, min(20, (int) ($in['n'] ?? 0))),
              'pw' => ($pw = (int) ($in['pw'] ?? 0)) ? max(40, min($kind === 'hero' ? 110 : 186, $pw)) : 0,
              'ph' => ($ph = (int) ($in['ph'] ?? 0)) ? max(30, min(200, $ph)) : 0, 'crop' => self::clean_crop($in['crop'] ?? []), 'txt' => []];
        if ($kind === 'cards') { $b['ic'] = self::card_icons(['ic' => (array) ($in['ic'] ?? [])]); $b['n'] = 0; }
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

    /**
     * Page de départ « présentation d'ISPAG » (page 2, avant le sommaire ; maquette validée par Cyril le 13.12.2026) : accroche, chiffres
     * donnés par Cyril (2019, 100 à 150 réservoirs sur mesure par an, jusqu'à 250'000 L), sur mesure et nouvelle gamme standard,
     * rencontres dans les bureaux du Groupe Roth (carte), contacts. FR de Claude d'après Cyril ; DE, IT, EN traduits par Claude (à relire).
     * Fichier install/price-list-presentation-page.json.
     */
    public static function seed_presentation() {
        return self::seed_file('price-list-presentation-page.json');
    }

    /**
     * Pages de départ « échangeurs à plaques » (proposition validée par Cyril le 14.12.2026) : présentation (titre, deux gammes en tableau,
     * quatre services) et formulaire de demande de calcul. Textes du V02 resserrés ; DE, IT et EN traduits par Claude (à relire).
     * Photos à choisir dans l'outil (gamme, échangeur brasé, échangeur vissé). Fichier install/price-list-exchanger-pages.json.
     */
    public static function seed_exchangers() {
        return self::seed_file('price-list-exchanger-pages.json');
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

    // ------------------------------------------------------------------ Enregistrement, actions et aperçu

    /**
     * Éditeur repensé (demande de Cyril, 13.12.2026 : blocs énormes, page très longue, navigation pénible) : page d'administration à part
     * « Price list pages » = liste des pages (une ligne par page), puis édition d'UNE page à la fois ; blocs repliés sur une ligne, déplacés
     * par glisser-déposer, une langue affichée à la fois (français à côté en option), ajout de bloc immédiat, aperçu PDF à droite.
     */
    const PAGE = 'ispag-price-list-pages';
    const ACTION_OP = 'ispag_price_list_chapter_pages_op';

    public static function admin_menu() {
        $title = __('Price list pages', 'creation-reservoir');
        add_submenu_page(ISPAG_Settings::PAGE, $title, $title, 'manage_options', self::PAGE, [self::class, 'render_page']);
    }

    public static function list_url(array $args = []) {
        return add_query_arg(['page' => self::PAGE] + $args, admin_url('admin.php'));
    }

    public static function edit_url($i, array $args = []) {
        return self::list_url(['edit' => (int) $i] + $args);
    }

    private static function deny() {
        wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
    }

    private static function clean_type($v) {
        $t = (int) $v;
        return ($t === self::END || $t === self::START || $t === self::INTRO) ? $t : max(0, $t);
    }

    private static function store(array $pages) {
        update_option(self::OPTION, array_values($pages), false);
    }

    /** Une page à partir du formulaire d'édition ; l'ordre des blocs est celui de l'écran (glisser-déposer). */
    public static function page_from_form(array $p, array $old = []) {
        $type = self::clean_type($p['type'] ?? ($old['type'] ?? 0)) ?: (int) ($old['type'] ?? 0);
        $blocks = [];
        foreach ((array) ($p['blocks'] ?? []) as $b) {
            if (!is_array($b)) continue;
            $clean = self::sanitize_block($b);
            if (!$clean) continue;
            $clean['order'] = (count($blocks) + 1) * 10;
            $blocks[] = $clean;
        }
        return ['type' => $type, 'where' => (($p['where'] ?? '') === 'after') ? 'after' : 'before',
                'order' => (int) ($p['order'] ?? ($old['order'] ?? 0)), 'on' => !empty($p['on']), 'blocks' => $blocks];
    }

    /** Pages de départ proposées à la création (« Start from »). */
    private static function seeds() {
        return [
            'custom_tanks' => [__('the custom tank pages of the 2026 price list (6 pages, texts to check, no photos)', 'creation-reservoir'), 'seed_custom_tanks'],
            'quote_form'   => [__('the offer request form (1 page)', 'creation-reservoir'), 'seed_quote_form'],
            'presentation' => [__('the ISPAG presentation page (1 page)', 'creation-reservoir'), 'seed_presentation'],
            'start_page'   => [__('the "By your side" page with the map of sites (1 page)', 'creation-reservoir'), 'seed_start_page'],
            'exchangers'   => [__('the plate heat exchanger pages (2 pages, photos to choose)', 'creation-reservoir'), 'seed_exchangers'],
        ];
    }

    public static function handle_save() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['_wpnonce'] ?? '', self::ACTION)) self::deny();
        $all = self::all();
        $lang = sanitize_key($_POST['lang'] ?? 'fr');
        if (!isset(self::LANGS[$lang])) $lang = 'fr';

        if (($_POST['mode'] ?? '') === 'create') {                    // nouvelle page (vide ou « à partir de ») : ajoutée puis ouverte
            $type = self::clean_type($_POST['type'] ?? 0);
            if (!$type) { wp_safe_redirect(self::list_url(['cp_err' => 'type'])); exit; }
            $seed = (string) ($_POST['seed'] ?? '');
            $seeds = self::seeds();
            $new = [];
            if (isset($seeds[$seed])) {
                foreach (call_user_func([self::class, $seeds[$seed][1]]) as $sp) $new[] = ['type' => $type] + $sp;
            }
            if (!$new) {
                $max = 0;
                foreach ($all as $p) if ((int) ($p['type'] ?? 0) === $type) $max = max($max, (int) ($p['order'] ?? 0));
                $new[] = ['type' => $type, 'where' => (($_POST['where'] ?? '') === 'after') ? 'after' : 'before', 'order' => $max + 10, 'on' => true, 'blocks' => []];
            }
            $first = count($all);
            self::store(array_merge($all, $new));
            wp_safe_redirect(self::edit_url($first, ['cp_saved' => count($new) > 1 ? 'many' : 'new']));
            exit;
        }

        $i = (int) ($_POST['i'] ?? -1);
        if (!isset($all[$i])) { wp_safe_redirect(self::list_url()); exit; }
        $in = isset($_POST['cp']) && is_array($_POST['cp']) ? wp_unslash($_POST['cp']) : [];
        $all[$i] = self::page_from_form($in, $all[$i]);
        self::store($all);
        wp_safe_redirect(self::edit_url($i, ['cp_saved' => 1, 'lang' => $lang]));
        exit;
    }

    public static function op_url($op, $i) {
        return wp_nonce_url(add_query_arg(['action' => self::ACTION_OP, 'op' => $op, 'i' => (int) $i], admin_url('admin-post.php')), self::ACTION_OP);
    }

    /** Actions de la liste : inclure / exclure, monter, descendre, dupliquer, supprimer. */
    public static function handle_op() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_GET['_wpnonce'] ?? '', self::ACTION_OP)) self::deny();
        $all = self::apply_op(self::all(), sanitize_key($_GET['op'] ?? ''), (int) ($_GET['i'] ?? -1));
        if ($all !== null) self::store($all);
        wp_safe_redirect(self::list_url($all !== null ? ['cp_done' => sanitize_key($_GET['op'] ?? '')] : []));
        exit;
    }

    /** Logique pure des actions de la liste (testable sans WordPress) ; null si rien à faire. */
    public static function apply_op(array $all, $op, $i) {
        if (!isset($all[$i])) return null;
        $type = (int) ($all[$i]['type'] ?? 0);
        switch ($op) {
            case 'toggle':
                $all[$i]['on'] = empty($all[$i]['on']);
                return $all;
            case 'duplicate':
                array_splice($all, $i + 1, 0, [$all[$i]]);
                return $all;
            case 'delete':
                // Page 2 / fin de liste : la page de départ revient d'elle-même s'il n'en reste aucune, donc on l'exclut au lieu de la supprimer
                if ($type === self::INTRO || $type === self::END) {
                    $same = 0;
                    foreach ($all as $p) if ((int) ($p['type'] ?? 0) === $type) $same++;
                    if ($same <= 1) { $all[$i]['on'] = false; return $all; }
                }
                array_splice($all, $i, 1);
                return $all;
            case 'up':
            case 'down':
                $where = (string) ($all[$i]['where'] ?? 'before');
                $group = [];                                             // pages du même chapitre à la même place, dans l'ordre d'impression
                foreach ($all as $k => $p) if ((int) ($p['type'] ?? 0) === $type && (string) ($p['where'] ?? 'before') === $where) $group[] = $k;
                usort($group, function ($a, $b) use ($all) { return [(int) ($all[$a]['order'] ?? 0), $a] <=> [(int) ($all[$b]['order'] ?? 0), $b]; });
                $pos = array_search($i, $group, true);
                $to = $op === 'up' ? $pos - 1 : $pos + 1;
                if (!isset($group[$to])) return null;
                [$group[$pos], $group[$to]] = [$group[$to], $group[$pos]];
                foreach ($group as $n => $k) $all[$k]['order'] = ($n + 1) * 10;
                return $all;
        }
        return null;
    }

    public static function preview_url($i, $lang) {
        return wp_nonce_url(add_query_arg(['action' => self::ACTION_PREVIEW, 'i' => (int) $i, 'lang' => $lang], admin_url('admin-post.php')), self::ACTION_PREVIEW);
    }

    /** Aperçu PDF d'une page enregistrée (i), dans une des quatre langues de saisie. */
    public static function handle_preview() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_GET['_wpnonce'] ?? '', self::ACTION_PREVIEW)) self::deny();
        $lang = sanitize_key($_GET['lang'] ?? 'fr');
        if (!isset(self::LANGS[$lang])) $lang = 'fr';
        $all = self::all();
        $i = (int) ($_GET['i'] ?? -1);
        $blocks = isset($all[$i]) ? self::resolve($all[$i], $lang) : [];
        if (!$blocks) {
            wp_die('<p style="font-family:sans-serif;color:#646970">' . esc_html__('Nothing to preview in this language yet.', 'creation-reservoir') . '</p>', '', ['response' => 200]);
        }
        $pdf = ISPAG_Price_List_Catalog_PDF::preview_chapter_pages([$blocks], $lang, ISPAG_Price_List_Check::contact_links(), self::preview_band($all, $i, $lang));
        while (ob_get_level()) ob_end_clean();
        nocache_headers();
        $pdf->Output('I', 'ISPAG-chapter-page-preview-' . $lang . '.pdf');
        exit;
    }

    /**
     * Bandeau d'ouverture de famille à montrer dans l'aperçu (comme dans la liste) : seulement pour la 1re page « avant » d'un chapitre
     * qui ouvre sa famille ; numéro et nom de famille repris de la liste du jour. [] si la page n'a pas de bandeau.
     */
    private static function preview_band(array $all, $i, $lang) {
        $page = $all[$i];
        $type = (int) ($page['type'] ?? 0);
        if ($type <= 0 || ($page['where'] ?? 'before') !== 'before') return [];
        try {
            $data = ISPAG_Price_List_Check::build(date('Y-m-d'), in_array($lang, ['fr', 'de'], true) ? $lang : 'fr');
        } catch (\Throwable $e) {
            return [];
        }
        $band = self::family_band_for((array) ($data['groups'] ?? []), $type);
        if (!$band) return [];
        if (!self::is_first_before($all, $i)) $band['opens'] = false;
        return $band;
    }

    /** La page i est-elle la 1re page « avant » de son chapitre (ordre d'impression, pages incluses dans le PDF + elle-même) ? */
    public static function is_first_before(array $all, $i) {
        $type = (int) ($all[$i]['type'] ?? 0);
        $first = null;
        foreach ($all as $k => $p) {
            if ((int) ($p['type'] ?? 0) !== $type || ($p['where'] ?? 'before') !== 'before' || (empty($p['on']) && $k !== $i)) continue;
            if ($first === null || (int) ($p['order'] ?? 0) < (int) ($all[$first]['order'] ?? 0)) $first = $k;
        }
        return $first === $i;
    }

    /**
     * Numéro et nom de la famille d'un type dans la liste (même règle que le PDF : une famille = un type parent, ou un chapitre sans parent,
     * numérotées dans l'ordre d'apparition). 'opens' : ce chapitre est le premier de sa famille (le bandeau est sur sa page). [] si absent.
     */
    public static function family_band_for(array $groups, $type) {
        $names = [];
        foreach ($groups as $g) foreach ((array) ($g['chapters'] ?? []) as $ch) $names[(int) ($ch['id'] ?? 0)] = (string) ($ch['name'] ?? '');
        $no = 0;
        $key = null;
        $out = [];
        foreach ($groups as $g) {
            foreach ((array) ($g['chapters'] ?? []) as $ch) {
                $parent = (int) ($ch['parent'] ?? 0);
                $k = $parent ?: (int) ($ch['id'] ?? 0);
                $opens = $k !== $key;
                if ($opens) { $key = $k; $no++; }
                if ((int) ($ch['id'] ?? 0) === (int) $type && !$out) {
                    $out = ['no' => $no, 'opens' => $opens, 'title' => (string) ($ch['name'] ?? ''), 'name' => $parent ? ($names[$parent] ?? (string) ($ch['name'] ?? '')) : (string) ($ch['name'] ?? '')];
                }
            }
        }
        if ($out) $out['total'] = $no;
        return $out;
    }

    /**
     * Numéro de chapitre (famille) de chaque type dans la liste : [Id du type => n], même règle que family_band_for() et le PDF.
     * Le type parent reçoit le numéro de sa famille, même s'il n'est pas lui-même un chapitre. Types hors liste : absents.
     */
    public static function chapter_numbers(array $groups) {
        $no = 0;
        $key = null;
        $out = [];
        foreach ($groups as $g) {
            foreach ((array) ($g['chapters'] ?? []) as $ch) {
                $id = (int) ($ch['id'] ?? 0);
                $parent = (int) ($ch['parent'] ?? 0);
                $k = $parent ?: $id;
                if ($k !== $key) { $key = $k; $no++; }
                if ($id && !isset($out[$id])) $out[$id] = $no;
                if ($parent && !isset($out[$parent])) $out[$parent] = $no;
            }
        }
        return $out;
    }

    /** Numéros de chapitre de la liste du jour (FR) pour l'écran des types d'article ; [] si la liste ne peut pas être construite. */
    public static function current_chapter_numbers() {
        if (!class_exists('ISPAG_Price_List_Check')) return [];
        try {
            $data = ISPAG_Price_List_Check::build(date('Y-m-d'), 'fr');
        } catch (\Throwable $e) {
            return [];
        }
        return self::chapter_numbers((array) ($data['groups'] ?? []));
    }

    // ------------------------------------------------------------------ Résumés (logique pure)

    /** État des traductions d'une page : [lang => 'full'|'part'|'empty'] ; un champ rempli dans une langue est attendu dans toutes. */
    public static function lang_status(array $page) {
        $expected = 0;
        $filled = array_fill_keys(array_keys(self::LANGS), 0);
        foreach ((array) ($page['blocks'] ?? []) as $b) {
            if (!is_array($b)) continue;
            foreach (self::TEXT_KEYS[(string) ($b['kind'] ?? '')] ?? [] as $k) {
                $has = [];
                foreach (array_keys(self::LANGS) as $l) $has[$l] = trim((string) ($b['txt'][$l][$k] ?? '')) !== '';
                if (!array_filter($has)) continue;
                $expected++;
                foreach ($has as $l => $h) if ($h) $filled[$l]++;
            }
        }
        $out = [];
        foreach ($filled as $l => $n) $out[$l] = !$expected ? 'empty' : ($n >= $expected ? 'full' : ($n ? 'part' : 'empty'));
        return $out;
    }

    /** Titre court d'un bloc (premier titre rempli, en $lang sinon en français), pour la ligne repliée et la liste. */
    public static function block_summary(array $b, $lang) {
        foreach ([$lang, 'fr', 'de', 'en', 'it'] as $l) {
            $t = (array) ($b['txt'][$l] ?? []);
            foreach (['title', 'c1_title', 's_title', 'text', 'lines', 'steps', 'rows'] as $k) {
                $v = (string) ($t[$k] ?? '');
                if ($k === 'title' && trim((string) ($t['accent'] ?? '')) !== '') $v .= ' ' . $t['accent'];   // titre en deux parties (noir + rouge)
                $v = trim(preg_replace('/\s+/u', ' ', $v));
                if ($v !== '') return function_exists('mb_strimwidth') ? mb_strimwidth($v, 0, 70, '…', 'UTF-8') : substr($v, 0, 70);
            }
        }
        return '';
    }

    /** Titre d'une page dans la liste : titre du premier bloc qui en a un. */
    public static function page_summary(array $page) {
        foreach ((array) ($page['blocks'] ?? []) as $b) if (is_array($b) && ($s = self::block_summary($b, 'fr')) !== '') return $s;
        return '';
    }

    // ------------------------------------------------------------------ Écrans

    private static function types() {
        global $wpdb;
        $t = $wpdb->prefix . 'achats_type_prestations';
        $out = [];
        foreach ((array) $wpdb->get_results("SELECT Id, type FROM `{$t}` ORDER BY sort ASC, Id ASC") as $r) $out[(int) $r->Id] = (string) $r->type;
        return $out;
    }

    private static function chapter_label($type, array $types) {
        if ((int) $type === self::INTRO) return __('Page 2, before the table of contents', 'creation-reservoir');
        if ((int) $type === self::START) return __('Start of the list', 'creation-reservoir');
        if ((int) $type === self::END) return __('End of the list', 'creation-reservoir');
        return $types[(int) $type] ?? sprintf(__('Type %d (missing)', 'creation-reservoir'), (int) $type);
    }

    private static function chapter_select($name, $cur, array $types) {
        $h = '<select name="' . esc_attr($name) . '" required><option value="">—</option>'
            . '<option value="' . self::INTRO . '"' . selected((int) $cur, self::INTRO, false) . '>' . esc_html__('Page 2, before the table of contents (replaces the 2nd cover)', 'creation-reservoir') . '</option>'
            . '<option value="' . self::START . '"' . selected((int) $cur, self::START, false) . '>' . esc_html__('Start of the list, just after the table of contents', 'creation-reservoir') . '</option>'
            . '<option value="' . self::END . '"' . selected((int) $cur, self::END, false) . '>' . esc_html__('End of the list, just before the terms and conditions', 'creation-reservoir') . '</option>';
        foreach ($types as $id => $label) $h .= '<option value="' . (int) $id . '"' . selected((int) $cur, $id, false) . '>' . esc_html($label) . '</option>';
        return $h . '</select>';
    }

    private static function where_select($name, $cur) {
        return '<select name="' . esc_attr($name) . '">'
            . '<option value="before"' . selected($cur, 'before', false) . '>' . esc_html__('before the chapter content', 'creation-reservoir') . '</option>'
            . '<option value="after"' . selected($cur, 'after', false) . '>' . esc_html__('after the chapter content', 'creation-reservoir') . '</option></select>';
    }

    public static function enqueue($hook) {
        if (strpos((string) $hook, self::PAGE) === false) return;
        wp_enqueue_media();
        $base = plugin_dir_url(__FILE__) . '../assets/';
        $dir  = plugin_dir_path(__FILE__) . '../assets/';
        wp_enqueue_style('ispag-chapter-pages-editor', $base . 'css/chapter-pages-editor.css', ['dashicons'], @filemtime($dir . 'css/chapter-pages-editor.css') ?: false);
        wp_enqueue_script('ispag-chapter-pages-editor', $base . 'js/chapter-pages-editor.js', ['jquery', 'jquery-ui-sortable'], @filemtime($dir . 'js/chapter-pages-editor.js') ?: false, true);
        wp_localize_script('ispag-chapter-pages-editor', 'ispagCpe', [
            'chooseImage' => __('Choose image', 'creation-reservoir'),
            'noImage'     => __('No image', 'creation-reservoir'),
            'untitled'    => __('(empty)', 'creation-reservoir'),
            'unsaved'     => __('Unsaved changes', 'creation-reservoir'),
            'saved'       => __('All changes saved', 'creation-reservoir'),
            'confirmBlock'=> __('Delete this block?', 'creation-reservoir'),
            'confirmPage' => __('Delete this page?', 'creation-reservoir'),
            'missing'     => __('Missing in', 'creation-reservoir'),
        ]);
    }

    /** Ancien emplacement (page « Price list check ») : un simple lien vers l'éditeur. */
    public static function render() {
        $all = self::all();
        $on = count(array_filter($all, function ($p) { return !empty($p['on']); }));
        echo '<div id="ispag-cp" style="margin:12px 0;padding:8px 12px;background:#fff;border:1px solid #c3c4c7;display:flex;gap:12px;align-items:center">'
            . '<strong>' . esc_html__('Chapter pages (presentation pages built from blocks)', 'creation-reservoir') . '</strong>'
            . '<span class="description">' . esc_html(sprintf(__('%1$d page(s), %2$d included in the PDF', 'creation-reservoir'), count($all), $on)) . '</span>'
            . '<a class="button" href="' . esc_url(self::list_url()) . '">' . esc_html__('Edit chapter pages', 'creation-reservoir') . '</a></div>';
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) self::deny();
        $all = self::all();
        if (isset($_GET['edit']) && isset($all[(int) $_GET['edit']])) self::render_edit((int) $_GET['edit'], $all);
        else self::render_list($all);
    }

    /** Ordre d'affichage de la liste : page 2, début de liste, chapitres dans l'ordre des types, fin de liste ; avant puis après ; ordre. */
    private static function sorted_indexes(array $all, array $types) {
        $rank = [self::INTRO => -2, self::START => -1, self::END => PHP_INT_MAX];
        $n = 0;
        foreach (array_keys($types) as $id) $rank[$id] = $n++;
        $idx = array_keys($all);
        usort($idx, function ($a, $b) use ($all, $rank) {
            $ka = [$rank[(int) ($all[$a]['type'] ?? 0)] ?? PHP_INT_MAX - 1, ($all[$a]['where'] ?? 'before') === 'after' ? 1 : 0, (int) ($all[$a]['order'] ?? 0), $a];
            $kb = [$rank[(int) ($all[$b]['type'] ?? 0)] ?? PHP_INT_MAX - 1, ($all[$b]['where'] ?? 'before') === 'after' ? 1 : 0, (int) ($all[$b]['order'] ?? 0), $b];
            return $ka <=> $kb;
        });
        return $idx;
    }

    private static function lang_badges(array $page) {
        $labels = ['full' => __('complete', 'creation-reservoir'), 'part' => __('incomplete', 'creation-reservoir'), 'empty' => __('empty', 'creation-reservoir')];
        $h = '';
        foreach (self::lang_status($page) as $l => $st) $h .= '<span class="cpe-lb cpe-lb-' . $st . '" title="' . esc_attr($labels[$st]) . '">' . esc_html(self::LANGS[$l]) . '</span>';
        return $h;
    }

    private static function render_list(array $all) {
        $types = self::types();
        echo '<div class="wrap ispag-cpe"><h1 class="wp-heading-inline">' . esc_html__('Price list pages', 'creation-reservoir') . '</h1> '
            . '<a href="#cpe-new" class="page-title-action">' . esc_html__('Add a page', 'creation-reservoir') . '</a>'
            . ' <a href="' . esc_url(add_query_arg(['page' => ISPAG_Price_List_Check::PAGE], admin_url('admin.php'))) . '" class="page-title-action">' . esc_html__('Price list check', 'creation-reservoir') . '</a><hr class="wp-header-end">';
        echo '<p class="description" style="max-width:900px">' . esc_html__('Presentation pages printed in a chapter of the price list, before or after its content, or at the start / end of the list. Click a page to edit it. Each page is a stack of blocks; a block that no longer fits goes to the next page.', 'creation-reservoir') . '</p>';
        if (isset($_GET['cp_done'])) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Done.', 'creation-reservoir') . '</p></div>';
        if (($_GET['cp_err'] ?? '') === 'type') echo '<div class="notice notice-error"><p>' . esc_html__('Choose a chapter for the new page.', 'creation-reservoir') . '</p></div>';

        echo '<table class="widefat striped cpe-list"><thead><tr><th>' . esc_html__('Chapter', 'creation-reservoir') . '</th><th>' . esc_html__('Place', 'creation-reservoir') . '</th><th>'
            . esc_html__('Blocks', 'creation-reservoir') . '</th><th>' . esc_html__('Languages', 'creation-reservoir') . '</th><th>' . esc_html__('In the PDF', 'creation-reservoir') . '</th><th>'
            . esc_html__('Preview', 'creation-reservoir') . '</th><th></th></tr></thead><tbody>';
        if (!$all) echo '<tr><td colspan="7"><em>' . esc_html__('No page yet.', 'creation-reservoir') . '</em></td></tr>';
        $prev = null;
        foreach (self::sorted_indexes($all, $types) as $i) {
            $p = $all[$i];
            $type = (int) ($p['type'] ?? 0);
            $special = $type === self::INTRO || $type === self::START || $type === self::END;
            $sum = self::page_summary($p);
            $same = $prev === $type;
            $prev = $type;
            echo '<tr class="' . (empty($p['on']) ? 'cpe-off' : '') . ($same ? ' cpe-same' : '') . '"><td><a class="row-title" href="' . esc_url(self::edit_url($i)) . '">' . esc_html(self::chapter_label($type, $types)) . '</a>'
                . ($sum !== '' ? '<div class="cpe-sub">' . esc_html($sum) . '</div>' : '') . '</td>';
            echo '<td>' . ($special ? '—' : esc_html(($p['where'] ?? 'before') === 'after' ? __('after the content', 'creation-reservoir') : __('before the content', 'creation-reservoir'))) . '</td>';
            echo '<td>' . count((array) ($p['blocks'] ?? [])) . '</td><td>' . self::lang_badges($p) . '</td>';
            echo '<td><a href="' . esc_url(self::op_url('toggle', $i)) . '" class="cpe-switch' . (empty($p['on']) ? '' : ' is-on') . '" title="' . esc_attr__('Click to change', 'creation-reservoir') . '">'
                . esc_html(empty($p['on']) ? __('No', 'creation-reservoir') : __('Yes', 'creation-reservoir')) . '</a></td><td>';
            foreach (self::LANGS as $l => $L) echo '<a target="_blank" href="' . esc_url(self::preview_url($i, $l)) . '">' . esc_html($L) . '</a> ';
            echo '</td><td class="cpe-acts"><a class="button button-small" href="' . esc_url(self::edit_url($i)) . '">' . esc_html__('Edit', 'creation-reservoir') . '</a> '
                . '<a class="button button-small" href="' . esc_url(self::op_url('up', $i)) . '" title="' . esc_attr__('Print earlier in the chapter', 'creation-reservoir') . '"><span class="dashicons dashicons-arrow-up-alt2"></span></a>'
                . '<a class="button button-small" href="' . esc_url(self::op_url('down', $i)) . '" title="' . esc_attr__('Print later in the chapter', 'creation-reservoir') . '"><span class="dashicons dashicons-arrow-down-alt2"></span></a> '
                . '<a class="button button-small" href="' . esc_url(self::op_url('duplicate', $i)) . '" title="' . esc_attr__('Duplicate', 'creation-reservoir') . '"><span class="dashicons dashicons-admin-page"></span></a> '
                . '<a class="button button-small cpe-del" data-confirm="page" href="' . esc_url(self::op_url('delete', $i)) . '" title="' . esc_attr__('Delete', 'creation-reservoir') . '"><span class="dashicons dashicons-trash"></span></a></td></tr>';
        }
        echo '</tbody></table>';
        echo '<p class="description">' . esc_html__('Languages: green = complete, orange = some texts missing, grey = empty. The start and end pages come back by default: to remove one, set « In the PDF » to No.', 'creation-reservoir') . '</p>';

        echo '<h2 id="cpe-new" style="margin-top:28px">' . esc_html__('Add a page', 'creation-reservoir') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="cpe-new"><input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '"><input type="hidden" name="mode" value="create">';
        wp_nonce_field(self::ACTION);
        echo '<label>' . esc_html__('Chapter', 'creation-reservoir') . ' ' . self::chapter_select('type', 0, $types) . '</label> ';
        echo '<label>' . esc_html__('Place', 'creation-reservoir') . ' ' . self::where_select('where', 'before') . '</label> ';
        echo '<label>' . esc_html__('Start from', 'creation-reservoir') . ' <select name="seed"><option value="">' . esc_html__('an empty page', 'creation-reservoir') . '</option>';
        foreach (self::seeds() as $k => [$label]) echo '<option value="' . esc_attr($k) . '">' . esc_html($label) . '</option>';
        echo '</select></label> <button class="button button-primary">' . esc_html__('Create and edit', 'creation-reservoir') . '</button></form></div>';
    }

    private static function img_field($name, $id, $label) {
        $url = ($id && function_exists('wp_get_attachment_image_url')) ? wp_get_attachment_image_url($id, 'thumbnail') : '';
        return '<span class="ispag-cp-img">' . esc_html($label) . ' <input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr((string) (int) $id) . '"> '
            . '<span class="ispag-cp-prev">' . ($url ? '<img src="' . esc_url($url) . '" alt="">' : '<em>' . esc_html__('No image', 'creation-reservoir') . '</em>') . '</span> '
            . '<button type="button" class="button button-small ispag-cp-pick">' . esc_html__('Choose', 'creation-reservoir') . '</button> '
            . '<button type="button" class="button-link ispag-cp-clear">' . esc_html__('Remove', 'creation-reservoir') . '</button></span>';
    }

    /**
     * Recadrage d'une photo : cadre aux proportions de l'impression, photo en fond, déplacée à la souris (glisser) et agrandie (curseur).
     * Valeurs enregistrées : [x %, y %, zoom] (voir ISPAG_Price_List_Catalog_PDF::image_cover). Sans effet en mode « photo entière ».
     */
    private static function crop_field($name, $ik, array $b, $kind) {
        $id = (int) ($b[$ik] ?? 0);
        $url = ($id && function_exists('wp_get_attachment_image_url')) ? (string) wp_get_attachment_image_url($id, 'large') : '';
        $c = $b['crop'][$ik] ?? [50, 50, 1];
        $fn = $name . '[crop][' . $ik . ']';
        return '<div class="cpe-crop" data-kind="' . esc_attr($kind) . '" data-ik="' . esc_attr($ik) . '"' . ($url ? '' : ' hidden') . '>'
            . '<div class="cpe-crop-label">' . esc_html($ik === 'img2' ? __('Framing of photo 2', 'creation-reservoir') : ($kind === 'photos' ? __('Framing of photo 1', 'creation-reservoir') : __('Framing of the photo', 'creation-reservoir'))) . '</div>'
            . '<div class="cpe-crop-frame" title="' . esc_attr__('Drag the photo to choose what is shown', 'creation-reservoir') . '" style="background-image:url(' . esc_url($url) . ')"></div>'
            . '<label class="cpe-crop-zoom">' . esc_html__('Zoom', 'creation-reservoir') . ' <input type="range" min="1" max="4" step="0.05" value="' . esc_attr((string) (float) $c[2]) . '" class="cpe-cz"></label> '
            . '<button type="button" class="button-link cpe-crop-reset">' . esc_html__('Centre', 'creation-reservoir') . '</button>'
            . '<input type="hidden" class="cpe-cx" name="' . esc_attr($fn . '[0]') . '" value="' . esc_attr((string) (float) $c[0]) . '">'
            . '<input type="hidden" class="cpe-cy" name="' . esc_attr($fn . '[1]') . '" value="' . esc_attr((string) (float) $c[1]) . '">'
            . '<input type="hidden" class="cpe-czv" name="' . esc_attr($fn . '[2]') . '" value="' . esc_attr((string) (float) $c[2]) . '">'
            . '</div>';
    }

    /** Un bloc : ligne repliée (poignée, type, résumé, langues manquantes, largeur, actions) + contenu (réglages, textes par langue). */
    public static function block_card($bi, array $b, array $kinds, $lang = 'fr') {
        $kind = (string) $b['kind'];
        $def  = $kinds[$kind];
        $name = 'cp[blocks][' . $bi . ']';
        $h  = '<div class="cpe-block" data-kind="' . esc_attr($kind) . '">';
        $h .= '<input type="hidden" name="' . esc_attr($name) . '[kind]" value="' . esc_attr($kind) . '">';
        $h .= '<div class="cpe-bh"><span class="cpe-handle dashicons dashicons-move" title="' . esc_attr__('Drag to move', 'creation-reservoir') . '"></span>'
            . '<button type="button" class="cpe-toggle" aria-expanded="false"><span class="dashicons dashicons-arrow-right-alt2"></span>'
            . '<span class="cpe-kind">' . esc_html($def['label']) . '</span><span class="cpe-sum">' . esc_html(self::block_summary($b, $lang)) . '</span></button>'
            . '<span class="cpe-miss"></span>';
        if (in_array($kind, self::PART_KINDS, true)) {               // largeur : blocs partiels consécutifs imprimés côte à côte
            $cur = self::width_of($b);
            $h .= '<label class="cpe-w" title="' . esc_attr__('Width (consecutive blocks side by side)', 'creation-reservoir') . '"><span class="dashicons dashicons-image-flip-horizontal"></span><select name="' . esc_attr($name) . '[w]">';
            foreach (self::WIDTHS as $wv => $wl) $h .= '<option value="' . $wv . '"' . selected($cur, $wv, false) . '>' . esc_html($wv === 1 ? __('full', 'creation-reservoir') : $wl) . '</option>';
            $h .= '</select></label>';
        }
        $h .= '<span class="cpe-bacts">'
            . '<button type="button" class="button-link cpe-up" title="' . esc_attr__('Move up', 'creation-reservoir') . '"><span class="dashicons dashicons-arrow-up-alt2"></span></button>'
            . '<button type="button" class="button-link cpe-down" title="' . esc_attr__('Move down', 'creation-reservoir') . '"><span class="dashicons dashicons-arrow-down-alt2"></span></button>'
            . '<button type="button" class="button-link cpe-dup" title="' . esc_attr__('Duplicate', 'creation-reservoir') . '"><span class="dashicons dashicons-admin-page"></span></button>'
            . '<button type="button" class="button-link cpe-rm" title="' . esc_attr__('Delete', 'creation-reservoir') . '"><span class="dashicons dashicons-trash"></span></button></span></div>';

        $h .= '<div class="cpe-bb">';
        $opts = '';
        if ($def['img'] >= 1) $opts .= self::img_field($name . '[img]', (int) ($b['img'] ?? 0), $def['img'] === 2 ? __('Photo 1', 'creation-reservoir') : __('Photo', 'creation-reservoir'));
        if ($def['img'] >= 2) $opts .= self::img_field($name . '[img2]', (int) ($b['img2'] ?? 0), __('Photo 2', 'creation-reservoir'));
        if ($kind === 'hero') {
            $pw = (int) ($b['pw'] ?? 0) ?: 70;
            $opts .= '<label>' . esc_html__('Photo width (mm)', 'creation-reservoir') . ' <input type="number" min="40" max="110" step="5" class="small-text cpe-pw" name="' . esc_attr($name) . '[pw]" value="' . esc_attr((string) $pw) . '"></label>';
        }
        if ($kind === 'photos') {                                    // taille du cadre de chaque photo (vide = pleine largeur / 62 mm)
            $pw = (int) ($b['pw'] ?? 0);
            $ph = (int) ($b['ph'] ?? 0) ?: 62;
            $opts .= '<label>' . esc_html__('Photo width (mm)', 'creation-reservoir') . ' <input type="number" min="40" max="186" step="5" class="small-text cpe-pw" name="' . esc_attr($name) . '[pw]" value="' . esc_attr($pw ? (string) $pw : '') . '" placeholder="' . esc_attr__('full', 'creation-reservoir') . '"></label>'
                . '<label>' . esc_html__('Photo height (mm)', 'creation-reservoir') . ' <input type="number" min="30" max="200" step="5" class="small-text cpe-ph" name="' . esc_attr($name) . '[ph]" value="' . esc_attr((string) $ph) . '"></label>';
        }
        $crop_html = '';
        if ($kind === 'hero' || $kind === 'photos') {                // cadre visible, photo déplacée dedans (demande de Cyril, 14.12.2026)
            foreach (($kind === 'photos' ? ['img', 'img2'] : ['img']) as $ik) $crop_html .= self::crop_field($name, $ik, $b, $kind);
        }
        if (!empty($def['n'])) {
            $cur = (int) ($b['n'] ?? 0);
            if (!empty($def['n_opts'])) {
                $opts .= '<label>' . esc_html($def['n']) . ' <select name="' . esc_attr($name) . '[n]">';
                foreach ($def['n_opts'] as $v => $l) $opts .= '<option value="' . (int) $v . '"' . selected($cur, (int) $v, false) . '>' . esc_html($l) . '</option>';
                $opts .= '</select></label>';
            } else {
                $opts .= '<label>' . esc_html($def['n']) . ' <input type="number" min="0" max="20" class="small-text" name="' . esc_attr($name) . '[n]" value="' . esc_attr((string) $cur) . '"></label>';
            }
        }
        if (!empty($def['ic'])) {                                    // une icône au choix par carte (Cyril, 14.12.2026)
            $cur_ic = self::card_icons($b);
            for ($j = 0; $j < (int) $def['ic']; $j++) {
                /* translators: %d: card number */
                $opts .= '<label>' . esc_html(sprintf(__('Card %d mark', 'creation-reservoir'), $j + 1)) . ' <select name="' . esc_attr($name) . '[ic][' . $j . ']">'
                    . '<option value="0">' . esc_html(sprintf('%02d', $j + 1)) . ' (' . esc_html__('number', 'creation-reservoir') . ')</option>';
                foreach (self::icon_library() as $v => $l) $opts .= '<option value="' . (int) $v . '"' . selected($cur_ic[$j], (int) $v, false) . '>' . esc_html($l) . '</option>';
                $opts .= '</select></label>';
            }
        }
        if ($def['url']) $opts .= '<label class="cpe-url">' . esc_html__('Link address', 'creation-reservoir') . ' <input type="url" name="' . esc_attr($name) . '[url]" value="' . esc_attr((string) ($b['url'] ?? '')) . '" placeholder="https://"></label>';
        if ($opts !== '') $h .= '<div class="cpe-opts">' . $opts . '</div>';
        if ($crop_html !== '') $h .= '<div class="cpe-crops">' . $crop_html . '</div>';
        foreach ($def['txt'] as $k => [$label, $rows]) {
            $h .= '<div class="cpe-field" data-key="' . esc_attr($k) . '"><div class="cpe-flabel">' . esc_html($label) . '</div><div class="cpe-ls">';
            foreach (self::LANGS as $l => $L) {
                $fname = $name . '[txt][' . $l . '][' . $k . ']';
                $val = (string) ($b['txt'][$l][$k] ?? '');
                $h .= '<div class="cpe-l" data-lang="' . $l . '"><span class="cpe-ltag">' . esc_html($L) . '</span>'
                    . ($rows <= 1
                        ? '<input type="text" name="' . esc_attr($fname) . '" value="' . esc_attr($val) . '" lang="' . $l . '">'
                        : '<textarea rows="' . (int) min(3, $rows) . '" name="' . esc_attr($fname) . '" lang="' . $l . '">' . esc_textarea($val) . '</textarea>')
                    . '</div>';
            }
            $h .= '</div></div>';
        }
        if (!$def['txt'] && $opts === '') $h .= '<p class="description">' . esc_html__('Nothing to fill in.', 'creation-reservoir') . '</p>';
        $h .= '</div></div>';
        return $h;
    }

    private static function render_edit($i, array $all) {
        $types = self::types();
        $kinds = self::kinds();
        $p = $all[$i];
        $type = (int) ($p['type'] ?? 0);
        $special = $type === self::INTRO || $type === self::START || $type === self::END;
        $lang = sanitize_key($_GET['lang'] ?? 'fr');
        if (!isset(self::LANGS[$lang])) $lang = 'fr';

        echo '<div class="wrap ispag-cpe cpe-edit">';
        echo '<p class="cpe-back"><a href="' . esc_url(self::list_url()) . '"><span class="dashicons dashicons-arrow-left-alt2"></span>' . esc_html__('All price list pages', 'creation-reservoir') . '</a></p>';
        echo '<h1>' . esc_html(self::chapter_label($type, $types)) . ($special ? '' : ' <small>— ' . esc_html(($p['where'] ?? 'before') === 'after' ? __('after the content', 'creation-reservoir') : __('before the content', 'creation-reservoir')) . '</small>') . '</h1>';
        $saved = (string) ($_GET['cp_saved'] ?? '');
        if ($saved === 'many') echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Pages created. This is the first one; the others are in the list of pages.', 'creation-reservoir') . '</p></div>';

        echo '<form id="cpe-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" data-page="' . (int) $i . '">'
            . '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '"><input type="hidden" name="i" value="' . (int) $i . '">'
            . '<input type="hidden" name="lang" id="cpe-lang" value="' . esc_attr($lang) . '">';
        wp_nonce_field(self::ACTION);

        echo '<div class="cpe-settings"><label>' . esc_html__('Chapter', 'creation-reservoir') . ' ' . self::chapter_select('cp[type]', $type, $types) . '</label>'
            . '<label>' . esc_html__('Place', 'creation-reservoir') . ' ' . self::where_select('cp[where]', (string) ($p['where'] ?? 'before')) . '</label>'
            . '<input type="hidden" name="cp[order]" value="' . (int) ($p['order'] ?? 0) . '">'
            . '<label><input type="checkbox" name="cp[on]" value="1"' . checked(!empty($p['on']), true, false) . '> ' . esc_html__('Include in the PDF', 'creation-reservoir') . '</label></div>';

        echo '<div class="cpe-cols"><div class="cpe-main">';
        echo '<div class="cpe-toolbar"><div class="cpe-tabs" role="tablist">';
        foreach (self::LANGS as $l => $L) echo '<button type="button" role="tab" class="cpe-tab' . ($l === $lang ? ' is-active' : '') . '" data-lang="' . $l . '">' . esc_html($L) . '<span class="cpe-tabmiss"></span></button>';
        echo '</div><label class="cpe-ref"><input type="checkbox" id="cpe-showref"> ' . esc_html__('Show French alongside', 'creation-reservoir') . '</label>'
            . '<span class="cpe-spacer"></span><button type="button" class="button-link" id="cpe-open-all">' . esc_html__('Open all', 'creation-reservoir') . '</button> · '
            . '<button type="button" class="button-link" id="cpe-close-all">' . esc_html__('Close all', 'creation-reservoir') . '</button></div>';

        echo '<div class="cpe-blocks" id="cpe-blocks">';
        $n = 0;
        foreach (array_values((array) ($p['blocks'] ?? [])) as $b) {
            if (is_array($b) && isset($kinds[(string) ($b['kind'] ?? '')])) echo self::block_card($n++, $b, $kinds, $lang);
        }
        echo '</div><p class="cpe-empty"' . ($n ? ' hidden' : '') . '>' . esc_html__('No block yet: add one below.', 'creation-reservoir') . '</p>';

        echo '<div class="cpe-palette"><span class="cpe-pal-label">' . esc_html__('Add a block', 'creation-reservoir') . '</span>';
        foreach ($kinds as $k => $def) echo '<button type="button" class="button button-small cpe-add" data-kind="' . esc_attr($k) . '">' . esc_html($def['label']) . '</button>';
        echo '</div>';
        echo '<p class="description">' . esc_html__('A line starting with "- " becomes a bullet. An empty field is not printed. Photos, links and QR codes are the same in every language.', 'creation-reservoir') . '</p>';
        echo '</div>';

        echo '<aside class="cpe-preview"><div class="cpe-pv-head"><strong>' . esc_html__('Preview', 'creation-reservoir') . '</strong> <span class="cpe-pv-lang">' . esc_html(self::LANGS[$lang]) . '</span>'
            . ' <span class="description">' . esc_html__('(saved version)', 'creation-reservoir') . '</span><span class="cpe-spacer"></span>'
            . '<a href="' . esc_url(self::preview_url($i, $lang)) . '" target="_blank" class="cpe-pv-open">' . esc_html__('Open', 'creation-reservoir') . '</a> · '
            . '<button type="button" class="button-link" id="cpe-pv-hide">' . esc_html__('Hide', 'creation-reservoir') . '</button></div>';
        $urls = [];
        foreach (array_keys(self::LANGS) as $l) $urls[$l] = self::preview_url($i, $l);
        echo '<iframe id="cpe-pv" title="' . esc_attr__('Preview', 'creation-reservoir') . '" src="' . esc_url($urls[$lang]) . '" data-urls="' . esc_attr(wp_json_encode($urls)) . '"></iframe></aside>';
        echo '</div>';

        echo '<div class="cpe-savebar"><button class="button button-primary button-large" id="cpe-save">' . esc_html__('Save', 'creation-reservoir') . '</button>'
            . '<span class="cpe-state' . ($saved ? ' is-saved' : '') . '">' . ($saved ? esc_html__('All changes saved', 'creation-reservoir') : '') . '</span>'
            . '<button type="button" class="button-link" id="cpe-pv-show" hidden>' . esc_html__('Show preview', 'creation-reservoir') . '</button>'
            . '<span class="cpe-spacer"></span><a class="cpe-del" data-confirm="page" href="' . esc_url(self::op_url('delete', $i)) . '">' . esc_html__('Delete this page', 'creation-reservoir') . '</a></div>';
        echo '</form>';

        foreach ($kinds as $k => $def) {                                // modèles des blocs ajoutés sans recharger la page
            echo '<template id="cpe-tpl-' . esc_attr($k) . '">' . self::block_card('__I__', ['kind' => $k], $kinds, $lang) . '</template>';
        }
        echo '</div>';
    }
}
