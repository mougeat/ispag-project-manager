<?php
defined('ABSPATH') || exit;

/**
 * Retrait des mentions de garantie (« Garantie 5 ans », « 5 Jahre Garantie », « garanzia 5 anni », « 5-year warranty »…)
 * des descriptions produits, dans toutes les langues (ISPAG Settings → Imports & tools → Remove warranty mentions).
 *
 * Pourquoi : les descriptions donnaient des durées contradictoires (2, 3 et 5 ans). Seules les CGV font foi ; elles ne sont jamais touchées
 * (elles ne sont pas stockées dans les champs parcourus ici).
 *
 * Champs parcourus :
 *  - types d'article (achats_type_prestations) : « description » (anglais, texte d'intro des chapitres de la liste de prix)
 *    et « description_i18n » (JSON langue => texte) ;
 *  - articles standard (achats_articles) : « description_ispag ».
 * Les lignes d'offres et de commandes déjà créées (achats_details_commande) ne sont PAS modifiées : ce sont des documents passés.
 *
 * Déroulement : 1) aperçu avant / après, rien n'est écrit ; 2) on décoche ce qu'on veut garder et on applique ;
 * 3) les anciennes valeurs sont gardées (option ispag_warranty_cleanup_backup) et le dernier passage peut être annulé.
 * Les textes qui parlent encore de garantie sans que la mention ait été reconnue sont listés à part, pour une correction à la main.
 *
 * Droit requis : manage_options.
 */
class ISPAG_Warranty_Cleanup {

    const PAGE           = 'ispag-warranty-cleanup';
    const ACTION_APPLY   = 'ispag_warranty_cleanup_apply';
    const ACTION_RESTORE = 'ispag_warranty_cleanup_restore';
    const BACKUP_OPTION  = 'ispag_warranty_cleanup_backup';

    public static function init() {
        add_action('admin_menu', [self::class, 'admin_menu'], 20);
        add_action('admin_post_' . self::ACTION_APPLY, [self::class, 'handle_apply']);
        add_action('admin_post_' . self::ACTION_RESTORE, [self::class, 'handle_restore']);
    }

    public static function admin_menu() {
        $title = __('Remove warranty mentions', 'creation-reservoir');
        add_submenu_page(ISPAG_Settings::PAGE, $title, $title, 'manage_options', self::PAGE, [self::class, 'render']);
    }

    // ------------------------------------------------------------------ Logique pure (sans base de données : testable seule)

    /** Expressions reconnues comme « mention de garantie avec une durée », toutes langues. Ordre : les plus longues d'abord. */
    public static function patterns(): array {
        $n  = '\d+(?:[.,]\d+)?';                       // 2, 5, 2.5
        $fr_obj = '(?:(?:du\s+|de\s+l[\'’]\s*|de\s+la\s+)?(?:réservoir|cuve|isolation|émail(?:lage)?|corps\s+de\s+chauffe|échangeur|produit)\s+)';
        // « avec une garantie de 5 ans », « with a 5-year warranty », « mit 5 Jahren Garantie », « con garanzia di 5 anni » : la préposition part aussi
        $pre = '(?:(?:avec|with|mit|con)\s+(?:une\s+|an?\s+|einer\s+|una\s+)?)?';
        $list = [
            // FR : « Réservoir garanti 5 ans », « Isolation garantie 5 ans », « garantie de 5 ans », « garantie : 5 ans », « 5 ans de garantie (réservoir uniquement) »
            '/' . $fr_obj . '?garanti(?:e|s|es)?\s*(?:de\s+|:\s*|pendant\s+)?' . $n . '\s*ans(?:\s*\([^)]*\))?/iu',
            '/' . $n . '\s*ans\s+(?:de\s+)?garantie(?:\s+(?:sur\s+)?(?:le\s+|la\s+|l[\'’]\s*)?(?:réservoir|cuve|isolation|émail(?:lage)?))?(?:\s*\([^)]*\))?/iu',
            // DE : « 5 Jahre Garantie », « 5-Jahres-Garantie », « Garantie 5 Jahre », « Garantie von 5 Jahren », « Gewährleistung: 2 Jahre »
            '/' . $n . '\s*-?\s*Jahre[ns]?-?\s*(?:Garantie|Gewährleistung)(?:\s+auf\s+(?:den\s+|die\s+|das\s+)?[\p{L}-]+)?(?:\s*\([^)]*\))?/iu',
            '/(?:Garantie|Gewährleistung)\s*(?:von\s+|:\s*)?' . $n . '\s*Jahre?n?(?:\s*\([^)]*\))?/iu',
            '/' . $n . '\s*Jahre\s+garantiert/iu',
            // IT : « garanzia 5 anni », « garanzia di 5 anni », « 5 anni di garanzia », « garantito 5 anni »
            '/garanzi[ae]\s*(?:di\s+|:\s*)?' . $n . '\s*anni(?:\s*\([^)]*\))?/iu',
            '/' . $n . '\s*anni\s+(?:di\s+)?garanzia(?:\s*\([^)]*\))?/iu',
            '/garantit[oaie]\s*(?:per\s+)?' . $n . '\s*anni/iu',
            // EN : « 5-year warranty », « 5 years warranty », « warranty of 5 years », « guaranteed for 5 years »
            '/' . $n . '\s*-?\s*years?\s+(?:of\s+)?(?:warranty|guarantee)(?:\s*\([^)]*\))?/iu',
            '/(?:warranty|guarantee)\s*(?:of\s+|:\s*)?' . $n . '\s*years?(?:\s*\([^)]*\))?/iu',
            '/guaranteed\s+(?:for\s+)?' . $n . '\s*years?/iu',
        ];
        return array_map(function ($re) use ($pre) { return '/' . $pre . substr($re, 1); }, $list);
    }

    /** Le texte parle-t-il encore de garantie (mention non reconnue, à vérifier à la main) ? */
    public static function mentions_warranty(string $text): bool {
        return (bool) preg_match('/garanti|garanzi|gewährleist|warrant|guarant/iu', $text);
    }

    /**
     * Retire les mentions de garantie d'un texte et remet la ponctuation en ordre.
     * @return array{text:string, removed:string[]} Texte nettoyé et mentions retirées (dans l'ordre)
     */
    public static function strip(string $text): array {
        $removed = [];
        $out = $text;
        $sep_before = '(?:\s*[,;–—]\s*|\s+-\s+|\s+(?:et|und|e|and)\s+)';
        foreach (self::patterns() as $re) {
            $core = substr($re, 1, strrpos($re, '/') - 1);
            $flags = substr($re, strrpos($re, '/') + 1);
            // 1) Mention précédée d'un séparateur (« …50 mm, garantie 5 ans ») : on retire aussi le séparateur
            $out = preg_replace_callback('/' . $sep_before . '(' . $core . ')/' . $flags, function ($m) use (&$removed) {
                $removed[] = trim($m[1]);
                return '';
            }, $out);
            // 2) Mention suivie d'un séparateur (« Garantie 5 ans, isolation… ») ou seule. Le séparateur suivant ne part que si la mention
            //    ouvre la phrase (sinon « Ballon avec garantie 5 ans, isolation… » perdrait sa virgule)
            $out = preg_replace_callback('/(' . $core . ')(\s*[,;]\s*|\s+(?:et|und|e|and)\s+)?/' . $flags, function ($m) use (&$removed, &$out) {
                $removed[] = trim($m[1][0]);
                $head = substr($out, 0, $m[0][1]);
                $opens = (bool) preg_match('/(?:^|[.!?:]\s*|\R\s*(?:[-–•*]\s*)?)$/u', $head);
                return ($opens || !isset($m[2]) || $m[2][1] < 0) ? '' : $m[2][0];
            }, $out, -1, $count, PREG_OFFSET_CAPTURE);
        }
        if (!$removed) return ['text' => $text, 'removed' => []];
        return ['text' => self::tidy($out), 'removed' => $removed];
    }

    /** Ponctuation et espaces après un retrait : « . . » → « . », « ( ) » retirés, lignes vides ou réduites à une puce supprimées, majuscule en début de phrase. */
    public static function tidy(string $s): string {
        $lines = preg_split('/\R/u', $s);
        $kept = [];
        foreach ($lines as $line) {
            $l = preg_replace('/\(\s*\)/u', '', $line);
            $l = preg_replace('/[ \t]{2,}/u', ' ', $l);
            $l = preg_replace('/\s+([.,;:!?)])/u', '$1', $l);
            $l = preg_replace('/([.,;:!?])(?:\s*[.,;])+/u', '$1', $l);     // « ., » « . . » « ;. »
            $l = preg_replace('/^(\s*(?:[-–•*]\s*)?)[.,;:]\s*/u', '$1', $l); // ligne qui commence par la ponctuation laissée
            $l = rtrim($l);
            if ($line !== '' && preg_match('/^\s*(?:[-–•*])?\s*[.,;:]?\s*$/u', $l)) continue;  // ligne vidée par le retrait
            $l = preg_replace_callback('/(^\s*(?:[-–•*]\s*)?|[.!?]\s+)(\p{Ll})/u', function ($m) {
                return $m[1] . mb_strtoupper($m[2], 'UTF-8');
            }, $l);
            $kept[] = $l;
        }
        $out = implode("\n", $kept);
        $out = preg_replace("/\n{3,}/u", "\n\n", $out);
        return trim($out);
    }

    // ------------------------------------------------------------------ Lecture de la base

    private static function t($name) {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

    /**
     * Toutes les modifications proposées, et les textes qui parlent encore de garantie sans mention reconnue.
     * Chaque entrée : key (identifiant stable), source, id, name, field, lang, before, after, removed.
     * @return array{changes:array, manual:array}
     */
    public static function scan(): array {
        global $wpdb;
        $changes = [];
        $manual  = [];
        $add = function ($source, $id, $name, $field, $lang, $before) use (&$changes, &$manual) {
            $before = (string) $before;
            if ($before === '') return;
            $r = self::strip($before);
            $entry = ['key' => $source . ':' . $id . ':' . $field . ':' . $lang, 'source' => $source, 'id' => (int) $id, 'name' => (string) $name,
                      'field' => $field, 'lang' => $lang, 'before' => $before, 'after' => $r['text'], 'removed' => $r['removed']];
            // Un texte qui serait vidé entièrement (« Isolation garantie 5 ans » seul) n'est pas modifié : il va dans la liste à revoir à la main
            if ($r['removed'] && trim($r['text']) === '') { $entry['after'] = $before; $manual[] = $entry; return; }
            if ($r['removed']) $changes[] = $entry;
            if (self::mentions_warranty($r['text'])) $manual[] = $entry;
        };

        $types = self::t('achats_type_prestations');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $types)) === $types) {
            $has_i18n = ISPAG_Reference_Tables::has_type_description_i18n();
            $rows = (array) $wpdb->get_results('SELECT Id, type, description' . ($has_i18n ? ', description_i18n' : '') . " FROM `{$types}` ORDER BY sort ASC, type ASC");
            foreach ($rows as $r) {
                $add('type', $r->Id, $r->type, 'description', 'en', $r->description);
                if ($has_i18n) {
                    $map = json_decode((string) ($r->description_i18n ?? ''), true);
                    if (is_array($map)) {
                        foreach ($map as $lang => $txt) {
                            if (is_string($txt)) $add('type', $r->Id, $r->type, 'description_i18n', (string) $lang, $txt);
                        }
                    }
                }
            }
        }

        $articles = self::t('achats_articles');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $articles)) === $articles) {
            $rows = (array) $wpdb->get_results("SELECT Id, ref_article_ispag, TitreArticle, description_ispag FROM `{$articles}` WHERE description_ispag REGEXP 'garan|gewähr|gewahr|warrant|guarant' ORDER BY Id ASC");
            foreach ($rows as $r) {
                $name = trim((string) $r->ref_article_ispag . ' ' . (string) $r->TitreArticle);
                $add('article', $r->Id, $name, 'description_ispag', '', $r->description_ispag);
            }
        }
        return ['changes' => $changes, 'manual' => $manual];
    }

    // ------------------------------------------------------------------ Écriture

    /** Écrit un texte dans le bon champ ; vérifie que la valeur en base est toujours celle de l'aperçu. Retourne true si écrit. */
    private static function write(array $c, string $expected_before, string $value): bool {
        global $wpdb;
        if ($c['source'] === 'type') {
            $table = self::t('achats_type_prestations');
            if ($c['field'] === 'description') {
                $cur = (string) $wpdb->get_var($wpdb->prepare("SELECT description FROM `{$table}` WHERE Id = %d", $c['id']));
                if ($cur !== $expected_before) return false;
                return $wpdb->update($table, ['description' => $value], ['Id' => $c['id']], ['%s'], ['%d']) !== false;
            }
            $raw = (string) $wpdb->get_var($wpdb->prepare("SELECT description_i18n FROM `{$table}` WHERE Id = %d", $c['id']));
            $map = json_decode($raw, true);
            if (!is_array($map) || !isset($map[$c['lang']]) || (string) $map[$c['lang']] !== $expected_before) return false;
            $map[$c['lang']] = $value;
            return $wpdb->update($table, ['description_i18n' => wp_json_encode($map, JSON_UNESCAPED_UNICODE)], ['Id' => $c['id']], ['%s'], ['%d']) !== false;
        }
        if ($c['source'] === 'article') {
            $table = self::t('achats_articles');
            $cur = (string) $wpdb->get_var($wpdb->prepare("SELECT description_ispag FROM `{$table}` WHERE Id = %d", $c['id']));
            if ($cur !== $expected_before) return false;
            return $wpdb->update($table, ['description_ispag' => $value], ['Id' => $c['id']], ['%s'], ['%d']) !== false;
        }
        return false;
    }

    public static function handle_apply() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('You do not have permission to do this.', 'creation-reservoir'));
        check_admin_referer(self::ACTION_APPLY);
        $selected = array_map('strval', (array) wp_unslash($_POST['keys'] ?? []));
        $selected = array_flip($selected);
        $scan = self::scan();
        $backup = [];
        $done = 0; $skipped = 0;
        foreach ($scan['changes'] as $c) {
            if (!isset($selected[$c['key']])) continue;
            if (self::write($c, $c['before'], $c['after'])) {
                $backup[] = ['source' => $c['source'], 'id' => $c['id'], 'field' => $c['field'], 'lang' => $c['lang'], 'before' => $c['before'], 'after' => $c['after']];
                $done++;
            } else {
                $skipped++;
            }
        }
        if ($backup) {
            update_option(self::BACKUP_OPTION, ['time' => current_time('mysql'), 'user' => get_current_user_id(), 'items' => $backup], false);
        }
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'done' => $done, 'skipped' => $skipped], admin_url('admin.php')));
        exit;
    }

    public static function handle_restore() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('You do not have permission to do this.', 'creation-reservoir'));
        check_admin_referer(self::ACTION_RESTORE);
        $b = get_option(self::BACKUP_OPTION);
        $restored = 0; $skipped = 0;
        if (is_array($b) && !empty($b['items'])) {
            foreach ($b['items'] as $it) {
                // On ne remet l'ancien texte que si personne n'a retouché le champ depuis
                if (self::write($it, (string) $it['after'], (string) $it['before'])) $restored++; else $skipped++;
            }
            delete_option(self::BACKUP_OPTION);
        }
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'restored' => $restored, 'skipped' => $skipped], admin_url('admin.php')));
        exit;
    }

    // ------------------------------------------------------------------ Page

    /** Texte avec les mentions retirées surlignées. */
    private static function highlight(string $text, array $removed): string {
        $html = esc_html($text);
        foreach (array_unique($removed) as $m) {
            $e = esc_html($m);
            if ($e === '') continue;
            $html = str_replace($e, '<mark style="background:#fde2e2;text-decoration:line-through">' . $e . '</mark>', $html);
        }
        return nl2br($html);
    }

    private static function label(array $c): string {
        $src = $c['source'] === 'type' ? __('Article type', 'creation-reservoir') : __('Standard article', 'creation-reservoir');
        $lang = $c['lang'] !== '' ? strtoupper($c['lang']) : '';
        return $src . ' #' . $c['id'] . ($lang !== '' ? ' · ' . $lang : '');
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;
        $scan = self::scan();
        echo '<div class="wrap"><h1>' . esc_html__('Remove warranty mentions', 'creation-reservoir') . '</h1>';
        echo '<p>' . esc_html__('Finds warranty durations (e.g. "5-year warranty") in product descriptions, in every language, and removes them. Only the general terms and conditions state the warranty: they are not changed here. Nothing is saved until you click "Apply the checked changes".', 'creation-reservoir') . '</p>';

        if (isset($_GET['done'])) {
            echo '<div class="notice notice-success"><p>' . esc_html(sprintf(__('%1$d text(s) updated, %2$d skipped (changed in the meantime).', 'creation-reservoir'), (int) $_GET['done'], (int) ($_GET['skipped'] ?? 0))) . '</p></div>';
        }
        if (isset($_GET['restored'])) {
            echo '<div class="notice notice-success"><p>' . esc_html(sprintf(__('%1$d text(s) restored, %2$d skipped (changed in the meantime).', 'creation-reservoir'), (int) $_GET['restored'], (int) ($_GET['skipped'] ?? 0))) . '</p></div>';
        }

        $b = get_option(self::BACKUP_OPTION);
        if (is_array($b) && !empty($b['items'])) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:10px 0">';
            wp_nonce_field(self::ACTION_RESTORE);
            echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION_RESTORE) . '">';
            echo esc_html(sprintf(__('Last run: %1$s, %2$d text(s) changed.', 'creation-reservoir'), (string) $b['time'], count($b['items']))) . ' ';
            submit_button(__('Undo last run', 'creation-reservoir'), 'secondary', 'submit', false);
            echo '</form>';
        }

        echo '<h2>' . esc_html(sprintf(__('Proposed changes (%d)', 'creation-reservoir'), count($scan['changes']))) . '</h2>';
        if (!$scan['changes']) {
            echo '<p>' . esc_html__('No warranty mention found.', 'creation-reservoir') . '</p>';
        } else {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field(self::ACTION_APPLY);
            echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION_APPLY) . '">';
            echo '<table class="widefat striped"><thead><tr><th style="width:30px"></th><th style="width:220px">' . esc_html__('Where', 'creation-reservoir') . '</th><th>' . esc_html__('Before', 'creation-reservoir') . '</th><th>' . esc_html__('After', 'creation-reservoir') . '</th></tr></thead><tbody>';
            foreach ($scan['changes'] as $c) {
                echo '<tr><td><input type="checkbox" name="keys[]" value="' . esc_attr($c['key']) . '" checked></td>';
                echo '<td><strong>' . esc_html(self::label($c)) . '</strong><br>' . esc_html($c['name']) . '</td>';
                echo '<td>' . self::highlight($c['before'], $c['removed']) . '</td>';
                echo '<td>' . nl2br(esc_html($c['after'])) . '</td></tr>';
            }
            echo '</tbody></table>';
            submit_button(__('Apply the checked changes', 'creation-reservoir'));
            echo '</form>';
        }

        echo '<h2>' . esc_html(sprintf(__('Still mentions a warranty: check by hand (%d)', 'creation-reservoir'), count($scan['manual']))) . '</h2>';
        if (!$scan['manual']) {
            echo '<p>' . esc_html__('None.', 'creation-reservoir') . '</p>';
        } else {
            echo '<table class="widefat striped"><thead><tr><th style="width:220px">' . esc_html__('Where', 'creation-reservoir') . '</th><th>' . esc_html__('Text after the changes above', 'creation-reservoir') . '</th></tr></thead><tbody>';
            foreach ($scan['manual'] as $c) {
                echo '<tr><td><strong>' . esc_html(self::label($c)) . '</strong><br>' . esc_html($c['name']) . '</td><td>' . nl2br(esc_html($c['after'])) . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }
}
