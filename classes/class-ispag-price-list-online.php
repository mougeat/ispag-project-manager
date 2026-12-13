<?php
defined('ABSPATH') || exit;

/**
 * Liste de prix consultable en ligne, feuilletée comme un livre (décisions de Cyril, 12.12.2026).
 *
 *  - Interrupteur « Publish the price list online » dans ISPAG Settings, désactivé par défaut : tant qu'il est coupé,
 *    seuls les administrateurs voient la page (aperçu) et le PDF.
 *  - « Publish online » sur la page Price list check fige le PDF léger (170 dpi) à la date choisie, en FR et DE,
 *    avec et sans prix (4 fichiers). La page en ligne montre toujours la dernière publication, jamais un PDF recalculé.
 *  - Visiteur non connecté : version sans prix (« Catalogue »). Tout compte connecté (quel que soit son rôle) : version avec prix,
 *    les prix de vente de la liste (pas de prix revendeur).
 *  - Les fichiers sont rangés dans uploads/ispag-price-list-online/ sous un nom aléatoire et ne sont servis que par
 *    ?ispag_price_list_pdf=<langue>, qui choisit la version selon la connexion : un lien copié ne montre jamais les prix à un visiteur.
 *  - Shortcode [ispag_price_list_online] : visionneuse (pdf.js) en double page, une page sur mobile.
 */
class ISPAG_Price_List_Online {

    const OPT_ENABLED   = 'ispag_price_list_online';
    const OPT_PUBLISHED = 'ispag_price_list_online_files';
    const ACTION_PUBLISH = 'ispag_price_list_online_publish';
    const QUERY  = 'ispag_price_list_pdf';
    const DIR    = 'ispag-price-list-online';
    const LANGS  = ['fr', 'de'];
    const DPI    = 170;
    /** pdf.js chargé depuis cdnjs (version figée, build UMD : variable globale pdfjsLib). */
    const PDFJS_VERSION = '3.11.174';

    public static function init() {
        add_action('admin_post_' . self::ACTION_PUBLISH, [self::class, 'handle_publish']);
        add_action('init', [self::class, 'maybe_serve_pdf'], 5);
        add_shortcode('ispag_price_list_online', [self::class, 'shortcode']);
        // Page publique : le garde d'accès ne doit pas renvoyer les visiteurs vers la connexion
        add_filter('ispag_public_shortcodes', function ($tags) { $tags[] = 'ispag_price_list_online'; return $tags; });
    }

    public static function enabled() {
        return (int) get_option(self::OPT_ENABLED, 0) === 1;
    }

    /** Dernière publication : ['date' => 'Y-m-d', 'published' => timestamp, 'files' => ['fr' => ['prices' => nom, 'catalog' => nom], …]] ou []. */
    public static function published() {
        $p = get_option(self::OPT_PUBLISHED, []);
        return is_array($p) && !empty($p['files']) ? $p : [];
    }

    private static function dir() {
        $up = wp_upload_dir(null, false);
        return trailingslashit($up['basedir']) . self::DIR . '/';
    }

    /** Dossier protégé : .htaccess (Apache) + index.php ; les noms aléatoires protègent aussi sous nginx. */
    private static function ensure_dir() {
        $dir = self::dir();
        if (!wp_mkdir_p($dir)) return '';
        if (!file_exists($dir . '.htaccess')) @file_put_contents($dir . '.htaccess', "Require all denied\nDeny from all\n");
        if (!file_exists($dir . 'index.php')) @file_put_contents($dir . 'index.php', "<?php\n// Silence is golden.\n");
        return $dir;
    }

    /** Langue de la liste pour la page en cours : paramètre ?pl_lang, sinon langue Polylang / du site ; FR par défaut (l'italien prend le FR). */
    public static function visitor_lang() {
        $req = sanitize_key(wp_unslash($_GET['pl_lang'] ?? ''));
        if (in_array($req, self::LANGS, true)) return $req;
        $cur = function_exists('pll_current_language') ? (string) pll_current_language('slug') : '';
        if ($cur === '') $cur = substr((string) (function_exists('determine_locale') ? determine_locale() : get_locale()), 0, 2);
        return $cur === 'de' ? 'de' : 'fr';
    }

    // ------------------------------------------------------------------ Publication (administrateur)

    public static function handle_publish() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_REQUEST['_wpnonce'] ?? '', self::ACTION_PUBLISH)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $d    = (string) wp_unslash($_REQUEST['date'] ?? '');
        $date = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d)) ? $d : current_time('Y-m-d');
        $even = (string) wp_unslash($_REQUEST['even'] ?? '1') !== '0';      // case « Chapters on even pages » de la page de contrôle (13.12.2026)
        $back = add_query_arg(['page' => ISPAG_Price_List_Check::PAGE, 'date' => $date] + ($even ? [] : ['even' => '0']), admin_url('admin.php'));

        $dir = self::ensure_dir();
        if ($dir === '') {
            wp_safe_redirect(add_query_arg('pl_online_error', rawurlencode('The folder for the online price list could not be created in uploads.'), $back));
            exit;
        }
        if (function_exists('set_time_limit')) @set_time_limit(600);
        if (function_exists('wp_raise_memory_limit')) wp_raise_memory_limit('admin');

        $files = [];
        try {
            foreach (self::LANGS as $lang) {
                foreach (['prices' => true, 'catalog' => false] as $kind => $with_prices) {
                    $pdf = ISPAG_Price_List_Check::make_pdf($date, $lang, self::DPI, $with_prices, false, $even);
                    if (!$pdf) throw new \RuntimeException('No type is included in the price list yet.');
                    $name = $lang . '-' . $kind . '-' . wp_generate_password(24, false, false) . '.pdf';
                    $pdf->Output('F', $dir . $name);
                    if (!is_file($dir . $name) || filesize($dir . $name) === 0) throw new \RuntimeException('The PDF file could not be written in uploads.');
                    $files[$lang][$kind] = $name;
                }
            }
        } catch (\Throwable $e) {
            foreach ($files as $byKind) foreach ($byKind as $n) @unlink($dir . $n);   // publication incomplète : on garde l'ancienne
            wp_safe_redirect(add_query_arg('pl_online_error', rawurlencode($e->getMessage()), $back));
            exit;
        }

        $old = self::published();
        update_option(self::OPT_PUBLISHED, ['date' => $date, 'published' => time(), 'files' => $files], false);
        foreach (($old['files'] ?? []) as $byKind) foreach ((array) $byKind as $n) {
            if (is_string($n) && preg_match('/^[a-z]{2}-[a-z]+-[A-Za-z0-9]+\.pdf$/', $n)) @unlink($dir . $n);
        }
        wp_safe_redirect(add_query_arg('pl_online_published', 1, $back));
        exit;
    }

    /** Bloc de la page Price list check : état et bouton « Publish online » (date choisie sur la page). */
    /** @param bool $even chapitres sur page paire, comme la case de la page de contrôle : la version publiée suit ce choix */
    public static function render_publish_box($date, $even = true) {
        if (isset($_GET['pl_online_published'])) echo '<div class="notice notice-success is-dismissible"><p>Price list published online.</p></div>';
        if (isset($_GET['pl_online_error'])) echo '<div class="notice notice-error"><p>Online price list: ' . esc_html(wp_unslash($_GET['pl_online_error'])) . '</p></div>';
        $p = self::published();
        echo '<div style="margin:12px 0;padding:10px 14px;background:#fff;border:1px solid #c3c4c7;max-width:900px">';
        echo '<strong>Online price list</strong> — ' . (self::enabled() ? '<span style="color:#1a7f37">visible to visitors</span>' : '<span style="color:#b32d2e">hidden (administrators only)</span>, switch in <a href="' . esc_url(ISPAG_Settings::url()) . '">ISPAG Settings</a>') . '<br>';
        echo $p
            ? esc_html(sprintf('Last publication: prices valid on %s, published %s.', $p['date'], wp_date('d.m.Y H:i', (int) $p['published'])))
            : 'Nothing published yet.';
        echo ' <form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline" onsubmit="this.querySelector(\'button\').disabled=true;this.querySelector(\'button\').textContent=\'Publishing… (several minutes)\'">';
        wp_nonce_field(self::ACTION_PUBLISH);
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION_PUBLISH) . '"><input type="hidden" name="date" value="' . esc_attr($date) . '">' . ($even ? '' : '<input type="hidden" name="even" value="0">');
        echo '<button class="button">' . esc_html(sprintf('Publish online (prices valid on %s)', $date)) . '</button></form>';
        echo '<p class="description" style="margin:6px 0 0">Freezes the light PDF (screen, 170 dpi) in FR and DE, with and without prices. Visitors who are not signed in see the version without prices; any signed-in account sees the prices. Republish after each price change.</p></div>';
    }

    /** Section de ISPAG Settings : interrupteur. */
    public static function render_settings() {
        $p = self::published();
        echo '<h2>Online price list</h2><table class="form-table"><tr><th scope="row">Publish the price list online</th><td>';
        echo '<input type="hidden" name="' . esc_attr(self::OPT_ENABLED) . '" value="0"><label><input type="checkbox" name="' . esc_attr(self::OPT_ENABLED) . '" value="1"' . checked(self::enabled(), true, false) . '> Visible on the site</label>';
        echo '<p class="description">Page with the shortcode <code>[ispag_price_list_online]</code>. Not signed in: price list without prices. Signed in (any account): with prices. While unchecked, only administrators see it. '
            . ($p ? esc_html(sprintf('Published version: prices valid on %s.', $p['date'])) : '<strong>Nothing published yet</strong>: publish it from Price list check.')
            . ' <a href="' . esc_url(admin_url('admin.php?page=' . ISPAG_Price_List_Check::PAGE)) . '">Price list check</a></p>';
        echo '</td></tr></table>';
    }

    public static function save_settings() {
        if (isset($_POST[self::OPT_ENABLED])) update_option(self::OPT_ENABLED, (string) wp_unslash($_POST[self::OPT_ENABLED]) === '1' ? 1 : 0);
    }

    // ------------------------------------------------------------------ Service du PDF (visiteurs)

    /** ?ispag_price_list_pdf=fr|de : PDF publié, avec prix seulement pour un compte connecté. */
    public static function maybe_serve_pdf() {
        if (!isset($_GET[self::QUERY])) return;
        $lang = sanitize_key(wp_unslash($_GET[self::QUERY]));
        if (!in_array($lang, self::LANGS, true)) $lang = 'fr';
        if (!self::enabled() && !current_user_can('manage_options')) self::not_found();
        $p    = self::published();
        $kind = is_user_logged_in() ? 'prices' : 'catalog';
        $name = (string) ($p['files'][$lang][$kind] ?? '');
        $path = self::dir() . $name;
        if ($name === '' || strpos($name, '/') !== false || !is_file($path)) self::not_found();

        $label = ($kind === 'prices' ? 'ISPAG-Price-list-' : 'ISPAG-Catalogue-') . $p['date'] . '-' . $lang . '.pdf';
        while (ob_get_level()) ob_end_clean();
        nocache_headers();                                   // la réponse dépend de la connexion : jamais en cache partagé
        header('Cache-Control: private, no-store, max-age=0');
        header('Vary: Cookie');
        header('X-Robots-Tag: noindex');
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . (isset($_GET['download']) ? 'attachment' : 'inline') . '; filename="' . $label . '"');
        readfile($path);
        exit;
    }

    private static function not_found() {
        status_header(404);
        nocache_headers();
        wp_die(esc_html__('The price list is not available online.', 'creation-reservoir'), '', ['response' => 404]);
    }

    public static function pdf_url($lang, $download = false) {
        return add_query_arg([self::QUERY => $lang] + ($download ? ['download' => 1] : []), home_url('/'));
    }

    // ------------------------------------------------------------------ Page (shortcode)

    public static function shortcode() {
        $admin = current_user_can('manage_options');
        if (!self::enabled() && !$admin) {
            return '<p class="ispag-pl-online-off">' . esc_html__('The price list is not available online.', 'creation-reservoir') . '</p>';
        }
        $p = self::published();
        if (!$p) {
            return '<p class="ispag-pl-online-off">' . esc_html__('The price list is not available online.', 'creation-reservoir') . '</p>';
        }
        $lang = self::visitor_lang();
        if (empty($p['files'][$lang])) $lang = array_key_first($p['files']);

        $base = plugin_dir_url(__FILE__) . '../assets/';
        $dir  = plugin_dir_path(__FILE__) . '../assets/';
        $cdn  = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/' . self::PDFJS_VERSION . '/';
        wp_enqueue_script('ispag-pdfjs', $cdn . 'pdf.min.js', [], null, true);
        wp_enqueue_script('ispag-price-list-flipbook', $base . 'js/price-list-flipbook.js', ['ispag-pdfjs'], @filemtime($dir . 'js/price-list-flipbook.js') ?: false, true);
        wp_enqueue_style('ispag-price-list-flipbook', $base . 'css/price-list-flipbook.css', [], @filemtime($dir . 'css/price-list-flipbook.css') ?: false);

        $i18n = [
            'prev'       => __('Previous page', 'creation-reservoir'),
            'next'       => __('Next page', 'creation-reservoir'),
            'page'       => __('Page', 'creation-reservoir'),
            'of'         => __('of', 'creation-reservoir'),
            'fullscreen' => __('Full screen', 'creation-reservoir'),
            'download'   => __('Download PDF', 'creation-reservoir'),
            'loading'    => __('Loading the price list…', 'creation-reservoir'),
            'error'      => __('The price list could not be displayed. Download the PDF instead.', 'creation-reservoir'),
        ];

        $permalink = get_permalink();
        ob_start();
        echo '<div class="ispag-pl-online">';
        if ($admin && !self::enabled()) {
            echo '<p class="ispag-pl-online-note ispag-pl-online-admin">' . esc_html__('Preview for administrators: the online price list is not published yet (ISPAG Settings).', 'creation-reservoir') . '</p>';
        }
        echo '<div class="ispag-pl-online-bar">';
        foreach (array_keys($p['files']) as $l) {
            echo '<a class="ispag-pl-online-lang' . ($l === $lang ? ' is-active' : '') . '" href="' . esc_url(add_query_arg('pl_lang', $l, $permalink)) . '">' . esc_html(strtoupper($l)) . '</a>';
        }
        // Même mention avec ou sans connexion (demande de Cyril, 12.12.2026).
        echo '<span class="ispag-pl-online-date">' . esc_html(sprintf(__('Prices valid from %s', 'creation-reservoir'), wp_date('d.m.Y', strtotime($p['date'])))) . '</span>';
        echo '</div>';
        if (!is_user_logged_in()) {
            echo '<p class="ispag-pl-online-note">' . esc_html__('Prices are shown to signed-in customers.', 'creation-reservoir')
                . ' <a href="' . esc_url(wp_login_url($permalink)) . '">' . esc_html__('Sign in', 'creation-reservoir') . '</a></p>';
        }
        echo '<div class="ispag-flipbook" data-src="' . esc_url(self::pdf_url($lang)) . '" data-download="' . esc_url(self::pdf_url($lang, true)) . '"'
            . ' data-worker="' . esc_url($cdn . 'pdf.worker.min.js') . '" data-i18n="' . esc_attr(wp_json_encode($i18n)) . '">'
            . '<noscript><a href="' . esc_url(self::pdf_url($lang)) . '">' . esc_html__('Download PDF', 'creation-reservoir') . '</a></noscript></div>';
        echo '</div>';
        return ob_get_clean();
    }
}
