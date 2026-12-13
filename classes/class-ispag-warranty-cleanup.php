<?php
defined('ABSPATH') || exit;

/**
 * Nettoyage des textes produits (ISPAG Settings → Imports & tools → Clean up product texts) :
 *  1) retrait des mentions de garantie (« Garantie 5 ans », « 5 Jahre Garantie », « garanzia 5 anni », « 5-year warranty »…)
 *     des descriptions produits, dans toutes les langues ;
 *  2) correction des fautes relevées à la relecture de la liste de prix du 13.12.2026 (S235JR, magnésium, émaillé…),
 *     dans les noms et les descriptions (voir spelling_rules()). Les références d'article ne sont jamais modifiées.
 *
 * Pourquoi : les descriptions donnaient des durées contradictoires (2, 3 et 5 ans). Seules les CGV font foi ; elles ne sont jamais touchées
 * (elles ne sont pas stockées dans les champs parcourus ici).
 *
 * Champs parcourus :
 *  - types d'article (achats_type_prestations) : « description » (anglais, texte d'intro des chapitres de la liste de prix),
 *    « description_i18n » et « type_i18n » (JSON langue => texte). Le nom de base « type » n'est pas touché (clé gettext) ;
 *  - articles standard (achats_articles) : « TitreArticle » et « description_ispag » (saisis en français).
 *  Les mentions de garantie ne sont retirées que des descriptions ; les noms ne reçoivent que les corrections d'orthographe.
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
        $title = __('Clean up product texts', 'creation-reservoir');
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

    // ------------------------------------------------------------------ Fautes d'orthographe (relecture de la liste de prix du 13.12.2026)

    /**
     * Corrections sûres, mot à mot. Chaque règle : [langues ('*' = toutes), expression, remplacement ($1… = groupes)].
     * Les références d'article (ref_article_ispag) ne passent jamais ici : « S235 Jr » y sert de clé.
     */
    public static function spelling_rules(): array {
        return [
            // R11 : désignation de la norme EN 10025, partout « S235JR » (« S 235 Jr », « S235 JR », « s235jr »…)
            ['*', '/(?<![\p{L}\d])S\s?235\s?J\s?R(?![\p{L}\d])/iu', 'S235JR'],
            // R12 : « magnesium » → « magnésium » (français seulement : l'anglais et l'allemand s'écrivent sans accent)
            ['fr', '/(?<!\p{L})MAGNESIUM(?!\p{L})/u', 'MAGNÉSIUM'],
            ['fr', '/(?<!\p{L})([Mm])agnesium(?!\p{L})/u', '$1agnésium'],
            // R12 : « Emaillé », « emaillée », « Emaillage » → « Émaillé », « émaillée », « Émaillage » (français seulement)
            ['fr', '/(?<!\p{L})EMAILL(?=(?:É|ÉE|ÉS|ÉES|AGE|AGES)(?!\p{L}))/u', 'ÉMAILL'],
            ['fr', '/(?<!\p{L})Emaill(?=(?:é|ée|és|ées|age|ages)(?!\p{L}))/u', 'Émaill'],
            ['fr', '/(?<!\p{L})emaill(?=(?:é|ée|és|ées|age|ages)(?!\p{L}))/u', 'émaill'],
            // Accord vu dans les textes des soudures sur place : « Réalisation d'une soudures »
            ['fr', '/(?<!\p{L})(d[\'’]une|une) soudures(?!\p{L})/u', '$1 soudure'],
        ];
    }

    /**
     * Corrige les fautes connues d'un texte.
     * @param string $lang Langue du texte (en, fr, de, it…)
     * @return array{text:string, fixes:array<int,array{0:string,1:string}>} Texte corrigé et paires [avant, après]
     */
    public static function fix_spelling(string $text, string $lang): array {
        $fixes = [];
        $lang = strtolower($lang);
        foreach (self::spelling_rules() as [$langs, $re, $rep]) {
            if ($langs !== '*' && $langs !== $lang) continue;
            $text = preg_replace_callback($re, function ($m) use ($rep, &$fixes) {
                // $1, $2… du remplacement pris dans la correspondance (pas de nouvel appel à l'expression : ses (?=…) ne verraient plus la suite)
                $new = preg_replace_callback('/\$(\d)/', function ($g) use ($m) { return $m[(int) $g[1]] ?? ''; }, $rep);
                if ($new !== $m[0]) $fixes[] = [$m[0], $new];
                return $new;
            }, $text);
        }
        return ['text' => $text, 'fixes' => $fixes];
    }

    // ------------------------------------------------------------------ Lecture de la base

    private static function t($name) {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

    /** Colonnes JSON langue => texte (traductions saisies dans les tables de référence). */
    const I18N_FIELDS = ['description_i18n', 'type_i18n'];

    /**
     * Toutes les modifications proposées, et les textes qui parlent encore de garantie sans mention reconnue.
     * Chaque entrée : key (identifiant stable), source, id, name, field, lang, before, after, removed (garantie), fixes (orthographe).
     * @return array{changes:array, manual:array}
     */
    public static function scan(): array {
        global $wpdb;
        $changes = [];
        $manual  = [];
        // $warranty : retirer aussi les mentions de garantie (descriptions seulement, pas les noms)
        $add = function ($source, $id, $name, $field, $lang, $before, $warranty) use (&$changes, &$manual) {
            $before = (string) $before;
            if ($before === '') return;
            $entry = ['key' => $source . ':' . $id . ':' . $field . ':' . $lang, 'source' => $source, 'id' => (int) $id, 'name' => (string) $name,
                      'field' => $field, 'lang' => $lang, 'before' => $before, 'after' => $before, 'removed' => [], 'fixes' => []];
            $text = $before;
            if ($warranty) {
                $r = self::strip($text);
                // Un texte qui serait vidé entièrement (« Isolation garantie 5 ans » seul) n'est pas modifié : il va dans la liste à revoir à la main
                if ($r['removed'] && trim($r['text']) === '') { $manual[] = $entry; return; }
                $text = $r['text'];
                $entry['removed'] = $r['removed'];
            }
            $s = self::fix_spelling($text, $lang === '' ? 'fr' : $lang);   // articles standard : saisis en français
            $entry['after'] = $s['text'];
            $entry['fixes'] = $s['fixes'];
            if ($entry['after'] !== $before) $changes[] = $entry;
            if ($warranty && self::mentions_warranty($entry['after'])) $manual[] = $entry;
        };
        $i18n = function ($raw) {
            $map = json_decode((string) $raw, true);
            return is_array($map) ? array_filter($map, 'is_string') : [];
        };

        $types = self::t('achats_type_prestations');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $types)) === $types) {
            $has_desc = ISPAG_Reference_Tables::has_type_description_i18n();
            $has_name = ISPAG_Reference_Tables::has_type_i18n();
            $rows = (array) $wpdb->get_results('SELECT Id, type, description' . ($has_desc ? ', description_i18n' : '') . ($has_name ? ', type_i18n' : '') . " FROM `{$types}` ORDER BY sort ASC, type ASC");
            foreach ($rows as $r) {
                // Le nom de base (colonne « type ») n'est pas corrigé : c'est aussi la clé des traductions gettext
                if ($has_name) {
                    foreach ($i18n($r->type_i18n ?? '') as $lang => $txt) $add('type', $r->Id, $r->type, 'type_i18n', (string) $lang, $txt, false);
                }
                $add('type', $r->Id, $r->type, 'description', 'en', $r->description, true);
                if ($has_desc) {
                    foreach ($i18n($r->description_i18n ?? '') as $lang => $txt) $add('type', $r->Id, $r->type, 'description_i18n', (string) $lang, $txt, true);
                }
            }
        }

        $articles = self::t('achats_articles');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $articles)) === $articles) {
            $rows = (array) $wpdb->get_results("SELECT Id, ref_article_ispag, TitreArticle, description_ispag FROM `{$articles}` ORDER BY Id ASC");
            foreach ($rows as $r) {
                $name = trim((string) $r->ref_article_ispag . ' ' . (string) $r->TitreArticle);
                $add('article', $r->Id, $name, 'TitreArticle', '', $r->TitreArticle, false);
                $add('article', $r->Id, $name, 'description_ispag', '', $r->description_ispag, true);
            }
        }
        return ['changes' => $changes, 'manual' => $manual];
    }

    // ------------------------------------------------------------------ Écriture

    /** Écrit un texte dans le bon champ ; vérifie que la valeur en base est toujours celle de l'aperçu. Retourne true si écrit. */
    private static function write(array $c, string $expected_before, string $value): bool {
        global $wpdb;
        $allowed = ['type' => ['description', 'description_i18n', 'type_i18n'], 'article' => ['TitreArticle', 'description_ispag']];
        $tables  = ['type' => 'achats_type_prestations', 'article' => 'achats_articles'];
        $source = (string) ($c['source'] ?? '');
        $field  = (string) ($c['field'] ?? '');
        if (!isset($allowed[$source]) || !in_array($field, $allowed[$source], true)) return false;
        $table = self::t($tables[$source]);
        $cur = $wpdb->get_var($wpdb->prepare("SELECT `{$field}` FROM `{$table}` WHERE Id = %d", $c['id']));
        if (in_array($field, self::I18N_FIELDS, true)) {
            $map = json_decode((string) $cur, true);
            if (!is_array($map) || !isset($map[$c['lang']]) || (string) $map[$c['lang']] !== $expected_before) return false;
            $map[$c['lang']] = $value;
            $value = wp_json_encode($map, JSON_UNESCAPED_UNICODE);
        } elseif ((string) $cur !== $expected_before) {
            return false;
        }
        return $wpdb->update($table, [$field => $value], ['Id' => $c['id']], ['%s'], ['%d']) !== false;
    }

    public static function handle_apply() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('You do not have permission to do this.', 'creation-reservoir'));
        check_admin_referer(self::ACTION_APPLY);
        $selected = array_flip(array_map('strval', (array) wp_unslash($_POST['keys'] ?? [])));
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

    /** Texte échappé avec des fragments surlignés (rouge barré : retiré ; vert : corrigé). */
    private static function highlight(string $text, array $parts, string $style): string {
        $html = esc_html($text);
        $parts = array_unique(array_filter(array_map('strval', $parts), 'strlen'));
        usort($parts, function ($a, $b) { return strlen($b) - strlen($a); });
        foreach ($parts as $p) {
            $e = esc_html($p);
            $html = str_replace($e, '<mark style="' . $style . '">' . $e . '</mark>', $html);
        }
        return nl2br($html);
    }

    private static function label(array $c): string {
        $src = $c['source'] === 'type' ? __('Article type', 'creation-reservoir') : __('Standard article', 'creation-reservoir');
        $what = in_array($c['field'], ['type_i18n', 'TitreArticle'], true) ? __('Name', 'creation-reservoir') : __('Description', 'creation-reservoir');
        $lang = $c['lang'] !== '' ? strtoupper($c['lang']) : '';
        return $src . ' #' . $c['id'] . ' · ' . $what . ($lang !== '' ? ' · ' . $lang : '');
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;
        $scan = self::scan();
        $red   = 'background:#fde2e2;text-decoration:line-through';
        $green = 'background:#dcfce7';
        echo '<div class="wrap"><h1>' . esc_html__('Clean up product texts', 'creation-reservoir') . '</h1>';
        echo '<p>' . esc_html__('Removes warranty durations (e.g. "5-year warranty") from product descriptions, in every language: only the general terms and conditions state the warranty, and they are not changed here. Also fixes known spelling mistakes in names and descriptions (S235JR, magnésium, émaillé). Article references are never changed. Nothing is saved until you click "Apply the checked changes".', 'creation-reservoir') . '</p>';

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
            echo '<p>' . esc_html__('Nothing to change.', 'creation-reservoir') . '</p>';
        } else {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field(self::ACTION_APPLY);
            echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION_APPLY) . '">';
            echo '<table class="widefat striped"><thead><tr><th style="width:30px"></th><th style="width:220px">' . esc_html__('Where', 'creation-reservoir') . '</th><th>' . esc_html__('Before', 'creation-reservoir') . '</th><th>' . esc_html__('After', 'creation-reservoir') . '</th></tr></thead><tbody>';
            foreach ($scan['changes'] as $c) {
                $from = array_merge($c['removed'], array_column($c['fixes'], 0));
                $to   = array_column($c['fixes'], 1);
                echo '<tr><td><input type="checkbox" name="keys[]" value="' . esc_attr($c['key']) . '" checked></td>';
                echo '<td><strong>' . esc_html(self::label($c)) . '</strong><br>' . esc_html($c['name']) . '</td>';
                echo '<td>' . self::highlight($c['before'], $from, $red) . '</td>';
                echo '<td>' . self::highlight($c['after'], $to, $green) . '</td></tr>';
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
