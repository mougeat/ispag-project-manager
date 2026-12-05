<?php
if (!defined('ABSPATH')) exit;

/**
 * Pages fixes « construites » de la liste de prix : mises en page prêtes (gabarits) à remplir par formulaire, à la place d'un PDF importé.
 * Stockage : option `ispag_pl_built_pages` (liste de pages). Les textes sont saisis par langue (FR / DE) sur le même gabarit ; le dessin est fait par
 * ISPAG_Price_List_Catalog_PDF::render_built().
 */
class ISPAG_Price_List_Built_Pages {

    const OPTION = 'ispag_pl_built_pages';
    const ACTION = 'ispag_price_list_built_save';
    const ACTION_PREVIEW = 'ispag_price_list_built_preview';
    const LANGS  = ['fr' => 'FR', 'de' => 'DE'];

    const TEMPLATES = [
        'text_image' => 'Text and image (title, text, picture on the right)',
        'tiles'      => 'Three tiles (title, intro, three numbered cards)',
        'banner'     => 'Full-page colour banner (big title and text, no header or footer)',
    ];

    /** Mêmes positions que les PDF fixes. */
    public static function positions() {
        return ISPAG_Price_List_Check::FIXED_POSITIONS;
    }

    /** Textes saisis par langue. */
    const TEXT_KEYS = ['title', 'text', 't1_title', 't1_text', 't2_title', 't2_text', 't3_title', 't3_text'];

    public static function init() {
        add_action('admin_post_' . self::ACTION, [self::class, 'handle_save']);
        add_action('admin_post_' . self::ACTION_PREVIEW, [self::class, 'handle_preview']);
    }

    /** Pages enregistrées, dans l'ordre d'impression (trié par position puis rang). */
    public static function all() {
        $list = get_option(self::OPTION, []);
        return is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    }

    /** Pages actives d'une position, pour la langue : ['tpl', 'img', 'title', 'text', 't1_title', …] (champs vides = ''). */
    public static function for_position($pos, $lang) {
        $lang = isset(self::LANGS[$lang]) ? $lang : 'fr';
        $out = [];
        foreach (self::all() as $p) {
            if (($p['pos'] ?? '') !== $pos || empty($p['on'])) continue;
            $row = ['tpl' => (string) ($p['tpl'] ?? 'text_image'), 'img' => (int) ($p['img'] ?? 0)];
            foreach (self::TEXT_KEYS as $k) $row[$k] = (string) ($p[$lang][$k] ?? '');
            $out[] = $row;
        }
        return $out;
    }

    /** Une ligne de page proprement filtrée depuis $_POST (tableau déjà « unslashé »). Retourne null pour une page vide ou supprimée. */
    public static function sanitize_page(array $in) {
        if (!empty($in['delete'])) return null;
        $pos = (string) ($in['pos'] ?? '');
        $tpl = (string) ($in['tpl'] ?? '');
        if (!isset(self::positions()[$pos]) || !isset(self::TEMPLATES[$tpl])) return null;
        $img = absint($in['img'] ?? 0);
        if ($img && function_exists('wp_attachment_is_image') && !wp_attachment_is_image($img)) $img = 0;
        $page = ['on' => !empty($in['on']), 'pos' => $pos, 'tpl' => $tpl, 'img' => $img, 'order' => (int) ($in['order'] ?? 0)];
        $any = false;
        foreach (array_keys(self::LANGS) as $l) {
            foreach (self::TEXT_KEYS as $k) {
                $v = (string) ($in[$l][$k] ?? '');
                $v = function_exists('sanitize_textarea_field') ? sanitize_textarea_field($v) : trim($v);
                $v = mb_substr($v, 0, 4000);
                $page[$l][$k] = $v;
                if ($v !== '') $any = true;
            }
        }
        return ($any || $img) ? $page : null;                         // une page sans aucun texte ni image n'est pas enregistrée
    }

    public static function handle_save() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['_wpnonce'] ?? '', self::ACTION)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $posted = isset($_POST['pb']) && is_array($_POST['pb']) ? wp_unslash($_POST['pb']) : [];
        $pages = [];
        foreach ($posted as $in) {
            if (!is_array($in)) continue;
            $p = self::sanitize_page($in);
            if ($p) $pages[] = $p;
        }
        $order = array_keys(self::positions());
        usort($pages, function ($a, $b) use ($order) {
            $c = array_search($a['pos'], $order, true) <=> array_search($b['pos'], $order, true);
            return $c !== 0 ? $c : ($a['order'] <=> $b['order']);
        });
        update_option(self::OPTION, $pages, false);
        wp_safe_redirect(add_query_arg(['page' => ISPAG_Price_List_Check::PAGE, 'built_saved' => 1], admin_url('admin.php')));
        exit;
    }

    // ------------------------------------------------------------------ Aperçu

    /** Pages d'exemple d'un gabarit (textes neutres, clairement factices). */
    public static function sample($tpl, $lang) {
        $de = $lang === 'de';
        return [
            'tpl' => $tpl, 'img' => 0,
            'title'    => $de ? 'Titel der Seite' : 'Titre de la page',
            'text'     => $de ? "Beispieltext: ersetzen Sie ihn durch Ihren eigenen Inhalt.\n\n- Erster Punkt\n- Zweiter Punkt, etwas länger, um den Zeilenumbruch zu zeigen\n\nKontakt: {mail}"
                              : "Texte d'exemple : remplacez-le par votre propre contenu.\n\n- Premier point\n- Deuxième point, un peu plus long pour montrer le retour à la ligne\n\nContact : {mail}",
            't1_title' => $de ? 'Erste Karte' : 'Première carte',  't1_text' => $de ? 'Beispieltext der ersten Karte.' : "Texte d'exemple de la première carte.",
            't2_title' => $de ? 'Zweite Karte' : 'Deuxième carte', 't2_text' => $de ? 'Beispieltext der zweiten Karte.' : "Texte d'exemple de la deuxième carte.",
            't3_title' => $de ? 'Dritte Karte' : 'Troisième carte', 't3_text' => $de ? 'Beispieltext der dritten Karte.' : "Texte d'exemple de la troisième carte.",
        ];
    }

    /** Lien d'aperçu PDF : gabarit d'exemple (tpl), ou page enregistrée (i). */
    public static function preview_url(array $args) {
        return wp_nonce_url(add_query_arg(array_merge(['action' => self::ACTION_PREVIEW], $args), admin_url('admin-post.php')), self::ACTION_PREVIEW);
    }

    /** Aperçu PDF d'un gabarit avec textes d'exemple (tpl=text_image|tiles|banner|all) ou d'une page enregistrée (i=n), en FR ou DE, présentation actuelle ou sobre. */
    public static function handle_preview() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_GET['_wpnonce'] ?? '', self::ACTION_PREVIEW)) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'), '', ['response' => 403]);
        }
        $lang   = (($_GET['lang'] ?? '') === 'de') ? 'de' : 'fr';
        $layout = (($_GET['layout'] ?? '') === 'clean') ? 'clean' : 'classic';
        $pages  = [];
        if (isset($_GET['i'])) {
            $all = self::all();
            $i = (int) $_GET['i'];
            if (isset($all[$i])) {
                $p = $all[$i];
                $row = ['tpl' => (string) ($p['tpl'] ?? 'text_image'), 'img' => (int) ($p['img'] ?? 0)];
                foreach (self::TEXT_KEYS as $k) $row[$k] = (string) ($p[$lang][$k] ?? '');
                $pages[] = $row;
            }
        } else {
            $tpl = (string) ($_GET['tpl'] ?? 'all');
            foreach (array_keys(self::TEMPLATES) as $t) if ($tpl === 'all' || $tpl === $t) $pages[] = self::sample($t, $lang);
        }
        if (!$pages) wp_die(esc_html__('Nothing to preview.', 'creation-reservoir'), '', ['response' => 404]);
        $pdf = ISPAG_Price_List_Catalog_PDF::preview_built($pages, $lang, $layout);
        while (ob_get_level()) ob_end_clean();
        nocache_headers();
        $pdf->Output('I', 'ISPAG-built-page-preview.pdf');
        exit;
    }

    // ------------------------------------------------------------------ Formulaire

    private static function field($name, $value, $rows = 3, $placeholder = '') {
        return '<textarea name="' . esc_attr($name) . '" rows="' . (int) $rows . '" class="large-text" placeholder="' . esc_attr($placeholder) . '">' . esc_textarea($value) . '</textarea>';
    }

    private static function box($i, array $p) {
        $name = 'pb[' . $i . ']';
        $img  = (int) ($p['img'] ?? 0);
        $url  = ($img && function_exists('wp_get_attachment_image_url')) ? wp_get_attachment_image_url($img, 'thumbnail') : '';
        $new  = empty($p['pos']);
        echo '<div class="ispag-pb" style="border:1px solid #c3c4c7;background:#fff;padding:10px 14px;margin:10px 0;max-width:900px">';
        echo '<p style="margin-top:0"><strong>' . ($new ? 'New page' : 'Page ' . ($i + 1)) . '</strong> &nbsp; '
            . '<label><input type="checkbox" name="' . esc_attr($name) . '[on]" value="1"' . (($new || !empty($p['on'])) ? ' checked' : '') . '> Include in the PDF</label> &nbsp; '
            . 'Position <select name="' . esc_attr($name) . '[pos]"><option value="">—</option>';
        foreach (self::positions() as $k => $label) echo '<option value="' . esc_attr($k) . '"' . selected($p['pos'] ?? '', $k, false) . '>' . esc_html($label) . '</option>';
        echo '</select> &nbsp; Template <select name="' . esc_attr($name) . '[tpl]">';
        foreach (self::TEMPLATES as $k => $label) echo '<option value="' . esc_attr($k) . '"' . selected($p['tpl'] ?? 'text_image', $k, false) . '>' . esc_html($label) . '</option>';
        echo '</select> <a class="ispag-pb-prev-link" target="_blank" href="' . esc_url(self::preview_url(['tpl' => (string) ($p['tpl'] ?? 'text_image')])) . '" data-base="' . esc_attr(self::preview_url(['tpl' => '__TPL__'])) . '">Preview template</a> &nbsp; Order <input type="number" style="width:60px" name="' . esc_attr($name) . '[order]" value="' . esc_attr((string) (int) ($p['order'] ?? 0)) . '">';
        if (!$new) echo ' &nbsp; <a target="_blank" href="' . esc_url(self::preview_url(['i' => $i])) . '">Preview this page (FR)</a> · <a target="_blank" href="' . esc_url(self::preview_url(['i' => $i, 'lang' => 'de'])) . '">(DE)</a> &nbsp; <label style="color:#b32d2e"><input type="checkbox" name="' . esc_attr($name) . '[delete]" value="1"> Delete this page</label>';
        echo '</p>';
        echo '<p class="ispag-pb-img" data-empty="No image"><input type="hidden" name="' . esc_attr($name) . '[img]" value="' . esc_attr((string) $img) . '"> Image (text and image template): '
            . '<span class="ispag-pb-prev">' . ($url ? '<img src="' . esc_url($url) . '" alt="" style="height:36px;width:auto;vertical-align:middle">' : '<em>No image</em>') . '</span> '
            . '<button type="button" class="button ispag-pb-pick">Choose image</button> <button type="button" class="button-link ispag-pb-clear">Remove</button></p>';
        echo '<table class="widefat striped" style="margin-bottom:6px"><thead><tr><th style="width:140px"></th>';
        foreach (self::LANGS as $L) echo '<th>' . esc_html($L) . '</th>';
        echo '</tr></thead><tbody>';
        $rows = ['title' => ['Title', 1], 'text' => ['Text (a line starting with "- " becomes a bullet; blank line = new paragraph)', 6],
                 't1_title' => ['Tile 1 title', 1], 't1_text' => ['Tile 1 text', 3], 't2_title' => ['Tile 2 title', 1], 't2_text' => ['Tile 2 text', 3],
                 't3_title' => ['Tile 3 title', 1], 't3_text' => ['Tile 3 text', 3]];
        foreach ($rows as $k => [$label, $n]) {
            echo '<tr><td>' . esc_html($label) . '</td>';
            foreach (array_keys(self::LANGS) as $l) echo '<td>' . self::field($name . '[' . $l . '][' . $k . ']', (string) ($p[$l][$k] ?? ''), $n) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function render() {
        wp_enqueue_media();
        $pages = self::all();
        echo '<details style="margin:12px 0;max-width:900px"' . (isset($_GET['built_saved']) ? ' open' : '') . '><summary style="cursor:pointer;font-weight:600">Built pages (templates to fill in, instead of a PDF)</summary>';
        echo '<p class="description">Fill in a ready-made layout instead of importing a PDF: each page is inserted at the chosen position, after the PDF of that position if there is one. '
            . 'Texts are entered in French and German; an empty field is left out. Available in texts: {date} (valid from), {company}, {mail}, {phone}, {web}, {currency}. '
            . 'One page per entry: text that does not fit is cut off. Pages at the 2nd and 3rd cover positions have no header or footer.</p>';
        if (isset($_GET['built_saved'])) echo '<div class="notice notice-success inline"><p>Built pages saved.</p></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION);
        echo '<p><a class="button" target="_blank" href="' . esc_url(self::preview_url(['tpl' => 'all'])) . '">Preview the 3 templates (sample text, FR)</a> '
            . '<a class="button" target="_blank" href="' . esc_url(self::preview_url(['tpl' => 'all', 'lang' => 'de'])) . '">(DE)</a> '
            . '<a class="button" target="_blank" href="' . esc_url(self::preview_url(['tpl' => 'all', 'layout' => 'clean'])) . '">New layout (FR)</a> <span class="description">Pages with placeholder text, as they will look in the PDF; the picture is not shown.</span></p>';
        foreach ($pages as $i => $p) self::box($i, $p);
        self::box(count($pages), []);                                   // une page vierge pour en ajouter une
        echo '<p><button class="button button-primary">Save built pages</button></p></form></details>';
        echo '<script>jQuery(function($){'
            . '$(document).on("change",".ispag-pb select[name$=\\"[tpl]\\"]",function(){var $a=$(this).closest(".ispag-pb").find(".ispag-pb-prev-link");$a.attr("href",String($a.data("base")).replace("__TPL__",this.value));});'
            . '$(document).on("click",".ispag-pb-pick",function(e){e.preventDefault();var $c=$(this).closest(".ispag-pb-img");'
            . 'var f=wp.media({title:"Choose image",button:{text:"Select"},multiple:false,library:{type:"image"}});'
            . 'f.on("select",function(){var a=f.state().get("selection").first().toJSON();var u=(a.sizes&&a.sizes.thumbnail)?a.sizes.thumbnail.url:a.url;$c.find("input[type=hidden]").val(a.id);$c.find(".ispag-pb-prev").html($("<img>").attr("src",u).css({height:"36px",width:"auto","vertical-align":"middle"}));});f.open();});'
            . '$(document).on("click",".ispag-pb-clear",function(e){e.preventDefault();var $c=$(this).closest(".ispag-pb-img");$c.find("input[type=hidden]").val("0");$c.find(".ispag-pb-prev").html($("<em>").text($c.data("empty")));});'
            . '});</script>';
    }
}
