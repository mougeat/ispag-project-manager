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
            // Réponses de Cyril (14.12.2026) à la relecture : adresse « Champ-Paccot » partout (pas « Champs-paccot »)
            ['*', '/(?<!\p{L})Champs?\s*-?\s*[Pp]accot(?!\p{L})/u', 'Champ-Paccot'],
            // « SUIVIS DES PROJETS » → « SUIVI DES PROJETS » (R15)
            ['fr', '/(?<!\p{L})SUIVIS(?= DES PROJETS(?!\p{L}))/u', 'SUIVI'],
            ['fr', '/(?<!\p{L})([Ss])uivis(?= des projets(?!\p{L}))/u', '$1uivi'],
            // Relecture du 14.12.2026 (R1) : « cote » (mesure) et non « côte » ; faute « baculement » vue dans un texte
            ['fr', '/(?<!\p{L})CÔTE(?= DE (?:BASCULEMENT|BACULEMENT|REDRESSEMENT)(?!\p{L}))/u', 'COTE'],
            ['fr', '/(?<!\p{L})([Cc])ôte(?= de (?:basculement|baculement|redressement)(?!\p{L}))/u', '$1ote'],
            ['fr', '/(?<!\p{L})([Bb])aculement(?!\p{L})/u', '$1asculement'],
            // Relecture du 14.12.2026, R19 : la norme s'écrit « DIN 4753-3 » ; une seule référence « DIN EN 12873-1 » (sans l'édition)
            ['*', '/(?<![\p{L}\d])DIN\s?4753\s?[.\/]\s?3(?![\d])/u', 'DIN 4753-3'],
            ['*', '/(?<![\p{L}\d])(DIN EN 12873-1):\d{4}-\d{2}(?!\d)/u', '$1'],
            // R18 : une seule formule pour l'émail (choix de Cyril, 14.12.2026), français
            ['fr', '/L[\'’]intérieur est émaillé \(émaillage alimentaire DIN 4753[.\-]3\) et l[\'’]extérieur protégé par une peinture antirouille\./u',
             'Intérieur émaillé (émail alimentaire de qualité supérieure, DIN 4753-3), extérieur protégé par une peinture antirouille.'],
            ['fr', '/Doté d[\'’]un émaillage alimentaire inorganique \(DIN 4753[.\-]3\) à l[\'’]intérieur et d[\'’]une peinture antirouille avec émail industriel à l[\'’]extérieur, il est/u',
             'Intérieur émaillé (émail alimentaire de qualité supérieure, DIN 4753-3), extérieur protégé par une peinture antirouille. Il est'],
            // Relecture 14.12.2026, choix de Cyril : R24 (page de présentation, gamme standard) et R26 (dernière étape de la frise)
            ['fr', '/' . preg_quote('Chauffe-eau inox et émaillés, 1 ou 2 registres, pour PAC', '/') . '/u', "Accumulateurs sanitaires inox et émaillés\n- Chauffe-eau 1 ou 2 registres, aussi en version PAC"],
            ['de', '/' . preg_quote('Wassererwärmer aus Edelstahl und emailliert, 1 oder 2 Register, für Wärmepumpen', '/') . '/u', "Brauchwasserspeicher aus Edelstahl und emailliert\n- Wassererwärmer mit 1 oder 2 Registern, auch für Wärmepumpen"],
            ['it', '/' . preg_quote('Scaldacqua inox e smaltati, 1 o 2 serpentini, per PdC', '/') . '/u', "Accumulatori sanitari inox e smaltati\n- Scaldacqua a 1 o 2 serpentini, anche per PdC"],
            ['en', '/' . preg_quote('Stainless steel and enamelled water heaters, 1 or 2 coils, for heat pumps', '/') . '/u', "Stainless steel and enamelled DHW storage tanks\n- Water heaters with 1 or 2 coils, also for heat pumps"],
            ['fr', '/(?<!\\p{L})Satisfaction client(?!\\p{L})/u', 'Mise en service et suivi en ligne'],
            ['de', '/(?<!\\p{L})Kundenzufriedenheit(?!\\p{L})/u', 'Inbetriebnahme und Online-Verfolgung'],
            ['it', '/(?<!\\p{L})Soddisfazione del cliente(?!\\p{L})/u', 'Messa in servizio e monitoraggio online'],
            ['en', '/(?<!\\p{L})Customer satisfaction(?!\\p{L})/u', 'Commissioning and online tracking'],
            // R20 : « bride de révision » partout (pas « trappe d'inspection »)
            ['fr', '/(?<!\p{L})Trappe d[\'’]inspection(?!\p{L})/u', 'Bride de révision'],
            ['fr', '/(?<!\p{L})trappe d[\'’]inspection(?!\p{L})/u', 'bride de révision'],
            // R16 : espace insécable avant les deux-points (règle française). Pas dans « https: », « 10:30 » ni « 1:2 »
            ['fr', '/(?<=[\p{L}\)\]»%])[ \t]?:(?=\s|$)/u', "\u{00A0}:"],
            // Un seul terme : « laine minérale » (R22), et ses équivalents
            ['fr', '/(?<!\p{L})LAINE DE ROCHE(?!\p{L})/u', 'LAINE MINÉRALE'],
            ['fr', '/(?<!\p{L})([Ll])aine de roche(?!\p{L})/u', '$1aine minérale'],
            ['de', '/(?<!\p{L})Steinwoll(?=\p{L})/u', 'Mineralwoll'],
            ['de', '/(?<!\p{L})steinwoll(?=\p{L})/u', 'mineralwoll'],
            ['it', '/(?<!\p{L})([Ll])ana di roccia(?!\p{L})/u', '$1ana minerale'],
            ['en', '/(?<!\p{L})Rock ?wool(?!\p{L})/u', 'Mineral wool'],
            ['en', '/(?<!\p{L})rock ?wool(?!\p{L})/u', 'mineral wool'],
        ];
    }

    /** Le texte cite-t-il un ministère (FR, IT, DE, EN) ? */
    public static function mentions_ministry(string $text): bool {
        return (bool) preg_match('/minist[eèé]r|ministero|ministerium|ministry/iu', $text);
    }

    /**
     * Retire les phrases qui citent le ministère italien (Cyril, 14.12.2026 : « on enlève les mentions du ministère italien »).
     * La phrase entière part (de la ponctuation précédente à la ponctuation suivante), une ligne vidée part aussi. Les retours à la ligne
     * et les <br /> des descriptions d'articles servent de séparateurs.
     * @return array{text:string, removed:string[]}
     */
    public static function strip_ministry(string $text): array {
        if (!self::mentions_ministry($text)) return ['text' => $text, 'removed' => []];
        $removed = [];
        $parts = preg_split('/(\R|<br\s*\/?>)/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        for ($i = 0; $i < count($parts); $i += 2) {
            $line = $parts[$i];
            $delim = $parts[$i + 1] ?? '';
            if (self::mentions_ministry($line)) {
                $keep = [];
                foreach (preg_split('/(?<=[.!?])\s+/u', $line) as $sentence) {
                    if (self::mentions_ministry($sentence)) $removed[] = trim($sentence); else $keep[] = $sentence;
                }
                $line = implode(' ', $keep);
                if (trim($line) === '') continue;   // ligne vidée : elle part avec son séparateur
            }
            $out .= $line . $delim;
        }
        return ['text' => rtrim($out), 'removed' => $removed];
    }

    /**
     * Relecture du 14.12.2026, R15 (Cyril : « on peut créer un script ») : la fourchette de volumes est déjà à droite du titre du chapitre,
     * on la retire du texte d'intro des types (« …sanitaire, de 200 à 5000 litres. » → « …sanitaire. »), dans les 4 langues.
     * @return array{text:string, removed:string[]}
     */
    public static function strip_volume_range(string $text): array {
        $removed = [];
        $n   = '\d[\d\'’ ]*';
        $sep = '[ \t]*(?:,[ \t]*|[ \t])';
        $res = [
            '/' . $sep . '(?:de|von|da|from)\s+' . $n . '\s*(?:à|bis|a|to|-|–)\s*' . $n . '\s*(?:litres?|liters?|litri|Litern?|l)(?![\p{L}])/iu',
        ];
        foreach ($res as $re) {
            $text = preg_replace_callback($re, function ($m) use (&$removed) { $removed[] = trim($m[0], " ,\t"); return ''; }, $text);
        }
        return ['text' => $text, 'removed' => $removed];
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

    /** Options parcourues : pages en blocs et pages construites de la liste de prix, adresse de l'entreprise (réglages). */
    const OPTIONS = ['ispag_pl_chapter_pages', 'ispag_pl_built_pages', 'wpcb_companyAdress', 'wpcb_companyCity'];

    /** Clés de texte des pages qui sont des titres (corrections d'orthographe seulement, jamais de phrase retirée). */
    const TITLE_KEYS = ['title', 'accent', 'subtitle', 'head', 'c1_title', 'c2_title', 'c3_title', 's_title', 'c_title', 't1_title', 't2_title', 't3_title', 'link', 'sites'];

    /** Lit une valeur au bout d'un chemin de clés ; null si absent. */
    private static function dig($data, array $path) {
        foreach ($path as $k) {
            if (!is_array($data) || !array_key_exists($k, $data)) return null;
            $data = $data[$k];
        }
        return $data;
    }

    /** Textes d'une option : [[chemin, langue, nom affiché], …]. Pages en blocs : [i]['blocks'][j]['txt'][langue][clé] ; pages construites : [i][langue][clé]. */
    private static function option_texts(string $option, $value): array {
        $out = [];
        if (is_string($value)) return [[[], 'fr', $option]];
        if (!is_array($value)) return [];
        $langs = ['fr', 'de', 'it', 'en'];
        foreach ($value as $i => $page) {
            if (!is_array($page)) continue;
            if ($option === 'ispag_pl_chapter_pages') {
                foreach ((array) ($page['blocks'] ?? []) as $j => $b) {
                    foreach ((array) ($b['txt'] ?? []) as $l => $keys) {
                        foreach ((array) $keys as $k => $v) if (is_string($v)) $out[] = [[$i, 'blocks', $j, 'txt', $l, $k], (string) $l, (string) $k];
                    }
                }
            } else {
                foreach ($langs as $l) {
                    foreach ((array) ($page[$l] ?? []) as $k => $v) if (is_string($v)) $out[] = [[$i, $l, $k], $l, (string) $k];
                }
            }
        }
        return $out;
    }

    /**
     * Toutes les modifications proposées, et les textes qui parlent encore de garantie sans mention reconnue.
     * Chaque entrée : key (identifiant stable), source, id, name, field, lang, before, after, removed (garantie), fixes (orthographe).
     * @return array{changes:array, manual:array}
     */
    public static function scan(): array {
        global $wpdb;
        $changes = [];
        $manual  = [];
        // $mode : 'name' (orthographe seulement), 'text' (+ phrases du ministère), 'description' (+ mentions de garantie)
        $add = function ($source, $id, $name, $field, $lang, $before, $mode, array $path = []) use (&$changes, &$manual) {
            $before = (string) $before;
            if (trim($before) === '') return;
            $entry = ['key' => $source . ':' . $id . ':' . $field . ':' . $lang . ($path ? ':' . implode('.', $path) : ''), 'source' => $source, 'id' => (int) $id,
                      'name' => (string) $name, 'field' => $field, 'lang' => $lang, 'path' => $path, 'before' => $before, 'after' => $before,
                      'removed' => [], 'fixes' => [], 'reason' => ''];
            $text = $before;
            if ($mode === 'description') {
                $r = self::strip($text);
                $text = $r['text'];
                $entry['removed'] = $r['removed'];
            }
            if ($mode === 'description' && $source === 'type') {
                $r = self::strip_volume_range($text);
                $text = $r['text'];
                $entry['removed'] = array_merge($entry['removed'], $r['removed']);
            }
            if ($mode !== 'name') {
                $r = self::strip_ministry($text);
                $text = $r['text'];
                $entry['removed'] = array_merge($entry['removed'], $r['removed']);
            }
            // Un texte qui serait vidé entièrement (« Isolation garantie 5 ans » seul) n'est pas modifié : il va dans la liste à revoir à la main
            if ($entry['removed'] && trim($text) === '') { $entry['reason'] = 'empty'; $manual[] = $entry; return; }
            $s = self::fix_spelling($text, $lang === '' ? 'fr' : $lang);   // articles standard : saisis en français
            $entry['after'] = $s['text'];
            $entry['fixes'] = $s['fixes'];
            if ($entry['after'] !== $before) $changes[] = $entry;
            if ($mode === 'description' && self::mentions_warranty($entry['after'])) { $entry['reason'] = 'warranty'; $manual[] = $entry; }
            elseif (self::mentions_ministry($entry['after'])) { $entry['reason'] = 'ministry'; $manual[] = $entry; }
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
                    foreach ($i18n($r->type_i18n ?? '') as $lang => $txt) $add('type', $r->Id, $r->type, 'type_i18n', (string) $lang, $txt, 'name');
                }
                $add('type', $r->Id, $r->type, 'description', 'en', $r->description, 'description');
                if ($has_desc) {
                    foreach ($i18n($r->description_i18n ?? '') as $lang => $txt) $add('type', $r->Id, $r->type, 'description_i18n', (string) $lang, $txt, 'description');
                }
            }
        }

        $articles = self::t('achats_articles');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $articles)) === $articles) {
            $rows = (array) $wpdb->get_results("SELECT Id, ref_article_ispag, TitreArticle, description_ispag FROM `{$articles}` ORDER BY Id ASC");
            foreach ($rows as $r) {
                $name = trim((string) $r->ref_article_ispag . ' ' . (string) $r->TitreArticle);
                $add('article', $r->Id, $name, 'TitreArticle', '', $r->TitreArticle, 'name');
                $add('article', $r->Id, $name, 'description_ispag', '', $r->description_ispag, 'description');
            }
        }

        // Pages de la liste de prix (enregistrées) et adresse de l'entreprise. Les pages de départ non enregistrées viennent des fichiers
        // install/*.json, corrigés dans le code. Les CGV (PDF fixe) ne sont pas ici.
        foreach (self::OPTIONS as $opt) {
            $val = get_option($opt, null);
            foreach (self::option_texts($opt, $val) as [$path, $lang, $key]) {
                $txt = $path ? self::dig($val, $path) : $val;
                $mode = (in_array($key, self::TITLE_KEYS, true) || !$path) ? 'name' : 'text';
                $add('option', $path ? (int) $path[0] : 0, $opt . ($path ? ' · ' . $key : ''), $opt, $lang, $txt, $mode, $path);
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
        if ($source === 'option') {
            if (!in_array($field, self::OPTIONS, true)) return false;
            $path = array_values((array) ($c['path'] ?? []));
            $val = get_option($field, null);
            if (!$path) {
                if (!is_string($val) || $val !== $expected_before) return false;
                return update_option($field, $value);
            }
            if (!is_array($val) || self::dig($val, $path) !== $expected_before) return false;
            $ref = &$val;
            foreach ($path as $k) $ref = &$ref[$k];
            $ref = $value;
            unset($ref);
            return update_option($field, $val, false);
        }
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
                $backup[] = ['source' => $c['source'], 'id' => $c['id'], 'field' => $c['field'], 'lang' => $c['lang'], 'path' => $c['path'], 'before' => $c['before'], 'after' => $c['after']];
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
        $lang = $c['lang'] !== '' ? strtoupper($c['lang']) : '';
        if ($c['source'] === 'option') {
            $names = ['ispag_pl_chapter_pages' => __('Price list pages', 'creation-reservoir'), 'ispag_pl_built_pages' => __('Price list built pages', 'creation-reservoir'),
                      'wpcb_companyAdress' => __('Company address', 'creation-reservoir'), 'wpcb_companyCity' => __('Company address', 'creation-reservoir')];
            $src = $names[$c['field']] ?? $c['field'];
            return $src . (!empty($c['path']) ? ' #' . ((int) $c['id'] + 1) . ($lang !== '' ? ' · ' . $lang : '') : '');
        }
        $src = $c['source'] === 'type' ? __('Article type', 'creation-reservoir') : __('Standard article', 'creation-reservoir');
        $what = in_array($c['field'], ['type_i18n', 'TitreArticle'], true) ? __('Name', 'creation-reservoir') : __('Description', 'creation-reservoir');
        return $src . ' #' . $c['id'] . ' · ' . $what . ($lang !== '' ? ' · ' . $lang : '');
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;
        $scan = self::scan();
        $red   = 'background:#fde2e2;text-decoration:line-through';
        $green = 'background:#dcfce7';
        echo '<div class="wrap"><h1>' . esc_html__('Clean up product texts', 'creation-reservoir') . '</h1>';
        echo '<p>' . esc_html__('Removes warranty durations (e.g. "5-year warranty") from product descriptions, in every language: only the general terms and conditions state the warranty, and they are not changed here. Also fixes known spelling mistakes and wording in product names and descriptions, in the saved price list pages and in the company address (S235JR, magnésium, émaillé, Champ-Paccot, SUIVI DES PROJETS, laine minérale), and removes the sentences that cite the Italian ministry. Article references are never changed. Nothing is saved until you click "Apply the checked changes".', 'creation-reservoir') . '</p>';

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

        echo '<h2>' . esc_html(sprintf(__('Check by hand (%d)', 'creation-reservoir'), count($scan['manual']))) . '</h2>';
        $reasons = ['warranty' => __('Still mentions a warranty', 'creation-reservoir'), 'ministry' => __('Still mentions a ministry', 'creation-reservoir'),
                    'empty' => __('The text would be empty: not changed', 'creation-reservoir')];
        if (!$scan['manual']) {
            echo '<p>' . esc_html__('None.', 'creation-reservoir') . '</p>';
        } else {
            echo '<table class="widefat striped"><thead><tr><th style="width:220px">' . esc_html__('Where', 'creation-reservoir') . '</th><th>' . esc_html__('Text after the changes above', 'creation-reservoir') . '</th></tr></thead><tbody>';
            foreach ($scan['manual'] as $c) {
                echo '<tr><td><strong>' . esc_html(self::label($c)) . '</strong><br>' . esc_html($c['name']) . '<br><em>' . esc_html($reasons[$c['reason']] ?? '') . '</em></td><td>' . nl2br(esc_html($c['after'])) . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }
}
