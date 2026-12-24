<?php
defined('ABSPATH') || exit;

/**
 * Demande d'offre publique (page « Formulaire Offre », modèle page-formulaire-cuve.php du tank builder).
 *
 * Réservoirs et échangeurs à plaques (14.12.2026) : la même page sert aux deux (?form=exchanger pour le QR code des pages échangeurs),
 * et on peut mélanger les deux dans une demande. Un échangeur devient un article « Plate exchanger » (type 5) avec ses données
 * de dimensionnement, comme pour un échangeur créé avec l'IA du tank builder.
 *
 * Décisions de Cyril (13.12.2026) :
 *  - réservoirs SUR MESURE uniquement ; les cuves et leurs piquages deviennent de vrais articles de la quotation
 *    (même création que « Create with AI » du tank builder : ISPAG_Tank_AI_Builder::create_items_for_deal) ;
 *  - e-mail connu → quotation liée à ce contact et à son entreprise ;
 *    e-mail inconnu → contact créé EN SILENCE (aucun mail de mot de passe) + entreprise trouvée ou créée d'après le domaine ;
 *    adresse gratuite (gmail, bluewin…) → aucun compte : quotation sans contact ni entreprise, coordonnées dans le mail à info@.
 *  - chef de projet : owner actif du contact, sinon l'administrateur (Id 1).
 *
 * Anti-spam (page publique, pas de captcha) : champ piège invisible, jeton signé avec l'heure d'affichage (5 s minimum, 2 jours maximum,
 * indépendant du cache de page contrairement à un nonce) et 5 demandes par heure et par adresse IP.
 */
class ISPAG_Public_Quote_Request {

    const ACTION        = 'submit_ispag_quote';
    const LOG_NAME      = 'public_quote_request';
    const MAX_TANKS     = 10;
    const MAX_EXCHANGERS = 10;
    const MAX_FITTINGS  = 40;      // par cuve, quantités déroulées
    const MAX_FILES     = 5;
    const MAX_FILE_SIZE = 10485760; // 10 Mo
    const MIN_SECONDS   = 5;
    const MAX_AGE       = 172800;   // 2 jours
    const RATE_LIMIT    = 5;        // demandes par heure et par IP
    const INFO_MAIL     = 'info@ispag-asp.ch';

    public static function init() {
        add_action('admin_post_nopriv_' . self::ACTION, [self::class, 'handle']);
        add_action('admin_post_' . self::ACTION, [self::class, 'handle']);
    }

    // ------------------------------------------------------------------ Formulaire

    /** Listes de choix d'une cuve (libellés de la base) ; tableau vide si le tank builder est absent. */
    public static function catalog(): array {
        if (!class_exists('ISPAG_Tank_AI_Builder') || !method_exists('ISPAG_Tank_AI_Builder', 'public_catalog')) return [];
        static $c = null;
        if ($c === null) $c = ISPAG_Tank_AI_Builder::public_catalog();
        return $c;
    }

    /** Listes de choix d'un échangeur ['types' => [clé => libellé], 'fluids' => [clé => libellé]] ; vide si le tank builder est absent ou trop ancien. */
    public static function exchanger_catalog(): array {
        if (!class_exists('ISPAG_Tank_AI_Builder') || !method_exists('ISPAG_Tank_AI_Builder', 'public_exchanger_catalog')) return [];
        static $c = null;
        if ($c === null) $c = ISPAG_Tank_AI_Builder::public_exchanger_catalog();
        return $c;
    }

    /** Jeton anti-robot : heure d'affichage du formulaire + signature. */
    public static function form_token(): string {
        $t = (string) time();
        return $t . '.' . substr(hash_hmac('sha256', $t, wp_salt('nonce') . self::ACTION), 0, 20);
    }

    private static function token_ok($token): bool {
        $parts = explode('.', (string) $token);
        if (count($parts) !== 2 || !ctype_digit($parts[0])) return false;
        $expected = substr(hash_hmac('sha256', $parts[0], wp_salt('nonce') . self::ACTION), 0, 20);
        if (!hash_equals($expected, $parts[1])) return false;
        $age = time() - (int) $parts[0];
        return $age >= self::MIN_SECONDS && $age <= self::MAX_AGE;
    }

    private static function client_ip(): string {
        return isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
    }

    private static function rate_limited(): bool {
        $key = 'ispag_qr_' . md5(self::client_ip());
        $n = (int) get_transient($key);
        if ($n >= self::RATE_LIMIT) return true;
        set_transient($key, $n + 1, HOUR_IN_SECONDS);
        return false;
    }

    /** Domaines d'adresses gratuites : pas de compte créé (filtre « ispag_quote_free_email_domains »). */
    public static function free_domains(): array {
        return (array) apply_filters('ispag_quote_free_email_domains', [
            'gmail.com', 'googlemail.com', 'outlook.com', 'outlook.fr', 'hotmail.com', 'hotmail.fr', 'hotmail.ch', 'live.com', 'live.fr', 'msn.com',
            'yahoo.com', 'yahoo.fr', 'yahoo.de', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'proton.me', 'protonmail.com', 'protonmail.ch',
            'bluewin.ch', 'gmx.ch', 'gmx.net', 'gmx.de', 'gmx.at', 'gmx.fr', 'web.de', 't-online.de', 'freenet.de', 'sunrise.ch', 'hispeed.ch',
            'swissonline.ch', 'green.ch', 'wanadoo.fr', 'orange.fr', 'free.fr', 'laposte.net', 'sfr.fr', 'libero.it', 'tiscali.it', 'virgilio.it',
        ]);
    }

    // ------------------------------------------------------------------ Traitement

    public static function handle() {
        $back = wp_get_referer() ?: home_url('/');
        $back = remove_query_arg(['status', 'reason'], $back);
        $fail = function ($reason) use ($back) {
            wp_safe_redirect(add_query_arg(['status' => 'error', 'reason' => $reason], $back));
            exit;
        };

        // Robots : champ piège rempli ou jeton invalide → on fait comme si tout allait bien, sans rien créer
        if (!empty($_POST['website']) || !self::token_ok(wp_unslash($_POST['ispag_qt'] ?? ''))) {
            self::log('rejected_bot', ['ip' => self::client_ip()]);
            wp_safe_redirect(add_query_arg('status', 'success', $back));
            exit;
        }
        if (self::rate_limited()) {
            self::log('rejected_rate', ['ip' => self::client_ip()]);
            $fail('rate');
        }

        $f = self::read_fields();
        if ($f['email'] === '' || !is_email($f['email']) || $f['project'] === '' || $f['company'] === '' || $f['last_name'] === '') $fail('fields');
        $tanks = self::read_tanks();
        $exchangers = self::exchanger_catalog() ? self::read_exchangers() : [];
        if (!$tanks && !$exchangers) $fail('tanks');

        $lang = in_array($f['lang'], ['fr', 'de', 'it', 'en'], true) ? $f['lang'] : 'fr';

        // 1. Contact et entreprise
        $who = self::resolve_contact($f);

        // 2. Quotation (le chef de projet est aussi l'utilisateur courant le temps de la création, pour les journaux et les droits des articles)
        $pm = self::project_manager_id($who['contact_id']);
        $deal_id = self::insert_quotation($f, $who, $pm);
        if (!$deal_id) $fail('server');

        $previous_user = get_current_user_id();
        wp_set_current_user($pm);
        $result = ['created' => [], 'warnings' => []];
        try {
            if (class_exists('ISPAG_Tank_AI_Builder') && method_exists('ISPAG_Tank_AI_Builder', 'create_items_for_deal')) {
                $result = ISPAG_Tank_AI_Builder::create_items_for_deal(array_merge($tanks, $exchangers), $deal_id);
            } else {
                $result['warnings'][] = 'ISPAG Tank Builder is not active: no article was created.';
            }
        } catch (\Throwable $e) {
            $result['warnings'][] = $e->getMessage();
        }

        // 3. Pièces jointes, note CRM, notification
        $media = self::save_files($deal_id);
        $summary = self::summary_html($f, $tanks, $who, $exchangers);
        $note_id = self::save_note($deal_id, $who, $summary, $media);
        wp_set_current_user($previous_user);

        $url = home_url('project-detail/' . $deal_id);
        self::notify($pm, $f, $deal_id, $url);
        self::mail_ispag($f, $who, $summary, $result, $media, $url);
        self::mail_customer($f, $lang);

        self::log('created', ['deal_id' => $deal_id, 'who' => $who, 'created' => $result['created'], 'warnings' => $result['warnings'], 'note_id' => $note_id]);
        wp_safe_redirect(add_query_arg('status', 'success', $back));
        exit;
    }

    private static function text($key, $max = 200) {
        $v = isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
        return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
    }

    private static function read_fields(): array {
        $msg = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
        return [
            'company'    => self::text('company'),
            'first_name' => self::text('first_name', 80),
            'last_name'  => self::text('last_name', 80),
            'email'      => strtolower(sanitize_email(wp_unslash($_POST['customer_email'] ?? ''))),
            'phone'      => self::text('phone', 40),
            'project'    => self::text('project'),
            'location'   => self::text('location'),
            'delivery'   => self::text('delivery', 60),
            'message'    => function_exists('mb_substr') ? mb_substr($msg, 0, 4000) : substr($msg, 0, 4000),
            'lang'       => self::text('lang', 5),
            'form'       => self::text('form', 20) === 'exchanger' ? 'exchanger' : 'tank',
        ];
    }

    /** Cuves envoyées → format attendu par ISPAG_Tank_AI_Builder (libellés du catalogue ; le reste est écarté là-bas). */
    private static function read_tanks(): array {
        $raw = isset($_POST['tanks']) && is_array($_POST['tanks']) ? wp_unslash($_POST['tanks']) : [];
        $num = function ($v) { $v = str_replace([',', "'", ' '], ['.', '', ''], (string) $v); return is_numeric($v) ? $v + 0 : null; };
        $s = function ($v) { return is_scalar($v) ? sanitize_text_field((string) $v) : ''; };
        $out = [];
        foreach (array_slice(array_values($raw), 0, self::MAX_TANKS) as $t) {
            if (!is_array($t) || $s($t['type'] ?? '') === '') continue;
            $fittings = [];
            foreach ((array) ($t['fittings'] ?? []) as $fi) {
                if (!is_array($fi) || $s($fi['dn'] ?? '') === '') continue;
                $qty = max(1, min(20, intval($fi['qty'] ?? 1)));
                for ($i = 0; $i < $qty && count($fittings) < self::MAX_FITTINGS; $i++) {
                    $fittings[] = [
                        'connection' => $s($fi['connection'] ?? ''),
                        'diameter'   => $s($fi['dn']),
                        'accessory'  => null,
                        'usage'      => $s($fi['usage'] ?? ''),
                        'height_mm'  => $num($fi['height'] ?? ''),
                        'angle_deg'  => null,
                    ];
                }
            }
            $volume = $num($t['volume'] ?? '');
            $dia = $num($t['diameter'] ?? '');
            $h = $num($t['height'] ?? '');
            // Volume absent mais Ø et hauteur donnés : estimation cylindrique (fonds non comptés), arrondie à 10 L
            if (!$volume && $dia && $h) $volume = round(M_PI / 4 * $dia * $dia * $h / 1e6 / 10) * 10;
            $type = $s($t['type']);
            $out[] = [
                'kind'  => 'tank',
                'title' => self::french_title($type, $volume),
                'qty'   => max(1, min(100, intval($t['qty'] ?? 1))),
                'tank'  => array_filter([
                    'type'             => $type,
                    'material'         => $s($t['material'] ?? ''),
                    'support'          => $s($t['support'] ?? ''),
                    'volume_l'         => $volume,
                    'diameter_mm'      => $dia,
                    'height_mm'        => $h,
                    'max_pressure_bar' => $num($t['pressure'] ?? ''),
                    'temperature_c'    => $num($t['temperature'] ?? ''),
                    'insulation'       => array_filter(['type' => $s($t['insulation'] ?? ''), 'thickness_mm' => $s($t['insulation_thickness'] ?? '')]),
                    'comment'          => isset($t['comment']) ? sanitize_textarea_field((string) $t['comment']) : '',
                    'fittings'         => $fittings,
                ], function ($v) { return $v !== null && $v !== '' && $v !== []; }),
            ];
        }
        return $out;
    }

    /**
     * Titre de l'article de la quotation, toujours en français (décision de Cyril, 14.12.2026) : type traduit + volume.
     * Le type reste envoyé au tank builder avec son libellé de base (anglais) ; seul le titre est traduit.
     */
    private static function french_title(string $type, $volume): string {
        $switched = function_exists('switch_to_locale') && determine_locale() !== 'fr_FR' && switch_to_locale('fr_FR');
        $title = trim(__($type, 'creation-reservoir') . ($volume ? ' ' . number_format_i18n($volume) . ' L' : ''));
        if ($switched) restore_previous_locale();
        return $title;
    }

    /**
     * Échangeurs envoyés → format attendu par ISPAG_Tank_AI_Builder (kind = exchanger ; clés du designer d'échangeurs, le reste est écarté là-bas).
     * La puissance est obligatoire ; la remarque n'a pas de colonne dans les données de l'échangeur : elle va dans la note et le mail.
     */
    private static function read_exchangers(): array {
        $raw = isset($_POST['exchangers']) && is_array($_POST['exchangers']) ? wp_unslash($_POST['exchangers']) : [];
        $num = function ($v) { $v = str_replace([',', "'", ' '], ['.', '', ''], (string) $v); return is_numeric($v) ? $v + 0 : null; };
        $s = function ($v) { return is_scalar($v) ? sanitize_key((string) $v) : ''; };
        $cat = self::exchanger_catalog();
        $types = $cat['types'] ?? [];
        $out = [];
        foreach (array_slice(array_values($raw), 0, self::MAX_EXCHANGERS) as $e) {
            if (!is_array($e)) continue;
            $power = $num($e['power'] ?? '');
            if (!$power || $power <= 0) continue;
            $type = $s($e['type'] ?? '');
            $out[] = [
                'kind'      => 'exchanger',
                'title'     => self::french_title('Plate heat exchanger', null) . ' ' . number_format_i18n($power, floor($power) == $power ? 0 : 1) . ' kW',   // titre en français, comme les réservoirs
                'qty'       => max(1, min(100, intval($e['qty'] ?? 1))),
                'type_label' => $types[$type] ?? '',
                'comment'   => isset($e['comment']) ? sanitize_textarea_field((string) $e['comment']) : '',
                'exchanger' => array_filter([
                    'type'                        => $type,
                    'power_kw'                    => $power,
                    'primary_fluid'               => $s($e['primary_fluid'] ?? ''),
                    'primary_temp_in'             => $num($e['primary_temp_in'] ?? ''),
                    'primary_temp_out'            => $num($e['primary_temp_out'] ?? ''),
                    'primary_pressure_drop_kpa'   => $num($e['primary_pressure_drop'] ?? ''),
                    'secondary_fluid'             => $s($e['secondary_fluid'] ?? ''),
                    'secondary_temp_in'           => $num($e['secondary_temp_in'] ?? ''),
                    'secondary_temp_out'          => $num($e['secondary_temp_out'] ?? ''),
                    'secondary_pressure_drop_kpa' => $num($e['secondary_pressure_drop'] ?? ''),
                ], function ($v) { return $v !== null && $v !== ''; }),
            ];
        }
        return $out;
    }

    // ------------------------------------------------------------------ Contact / entreprise

    /** @return array{contact_id:int, company_id:int, status:string}  status : existing | created | free_email | failed */
    private static function resolve_contact(array $f): array {
        $email = $f['email'];
        $domain = strtolower((string) substr(strrchr($email, '@'), 1));
        $existing = get_user_by('email', $email);
        if ($existing) {
            $company_id = (int) get_user_meta($existing->ID, 'ispag_company_id', true);
            if (!$company_id && !in_array($domain, self::free_domains(), true)) $company_id = self::find_company_by_domain($domain);
            return ['contact_id' => (int) $existing->ID, 'company_id' => $company_id, 'status' => 'existing'];
        }
        if ($domain === '' || in_array($domain, self::free_domains(), true)) {
            return ['contact_id' => 0, 'company_id' => 0, 'status' => 'free_email'];
        }

        $company_id = self::find_company_by_domain($domain);
        if (!$company_id) $company_id = self::create_company($f['company'], $domain);

        // Contact créé en silence : wp_insert_user n'envoie aucun e-mail (décision de Cyril, pas de mail de mot de passe)
        $contact_id = 0;
        if (class_exists('ISPAG_Crm_Contacts_Repository')) {
            $contact_id = (int) (new ISPAG_Crm_Contacts_Repository())->insert([
                'email'      => $email,
                'first_name' => $f['first_name'],
                'last_name'  => $f['last_name'],
                'phone'      => $f['phone'],
                'owner_id'   => 0,
                'job_title'  => '',
                'company_id' => $company_id,
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ]);
        } else {
            $uid = wp_insert_user([
                'user_email' => $email, 'user_login' => $email, 'first_name' => $f['first_name'], 'last_name' => $f['last_name'],
                'display_name' => trim($f['first_name'] . ' ' . $f['last_name']), 'user_pass' => wp_generate_password(24, true), 'role' => 'subscriber',
            ]);
            if (!is_wp_error($uid)) {
                $contact_id = (int) $uid;
                if ($company_id) update_user_meta($contact_id, 'ispag_company_id', $company_id);
            }
        }
        return ['contact_id' => $contact_id, 'company_id' => $company_id, 'status' => $contact_id ? 'created' : 'failed'];
    }

    private static function companies_table(): string {
        global $wpdb;
        return class_exists('ISPAG_Crm_Company_Constants') ? ISPAG_Crm_Company_Constants::TABLE_NAME : $wpdb->prefix . 'ispag_companies';
    }

    private static function find_company_by_domain(string $domain): int {
        global $wpdb;
        if ($domain === '') return 0;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT Id FROM ' . self::companies_table() . ' WHERE compagny_domain = %s LIMIT 1', $domain));
    }

    /** Même « coquille » que la création de contact du CRM, mais avec le nom de société saisi (à défaut : début du domaine). */
    private static function create_company(string $name, string $domain): int {
        global $wpdb;
        $ok = $wpdb->insert(self::companies_table(), [
            'company_name'    => $name !== '' ? $name : ucfirst(explode('.', $domain)[0]),
            'compagny_domain' => $domain,
            'isSupplier'      => 0,
            'isIngenieur'     => 0,
            'is_active'       => 1,
            'created_at'      => current_time('mysql'),
        ]);
        if ($ok === false) {
            self::log('company_failed', ['domain' => $domain, 'error' => $wpdb->last_error]);
            return 0;
        }
        $company_id = (int) $wpdb->insert_id;
        do_action('ispag_crm_company_created', $company_id);   // coefficient et rabais d'office (ispag-crm), avant la création de l'offre qui les lit
        return $company_id;
    }

    private static function project_manager_id(int $contact_id): int {
        global $wpdb;
        if ($contact_id) {
            $table = $wpdb->prefix . 'ispag_contacts_owners';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
                $owner = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT user_id FROM {$table} WHERE contact_id = %d AND status = 'active' ORDER BY assigned_at DESC LIMIT 1",
                    $contact_id
                ));
                if ($owner && get_userdata($owner)) return $owner;
            }
        }
        return 1;
    }

    // ------------------------------------------------------------------ Quotation

    /** Même enregistrement que le formulaire « Nouvelle offre » (ISPAG_Projet_Creation::save_project), sans redirection. */
    private static function insert_quotation(array $f, array $who, int $pm): int {
        global $wpdb;
        $table = $wpdb->prefix . 'achats_liste_commande';

        // hubspot_deal_id = horodatage : on prend la seconde suivante si une autre création vient d'utiliser la même
        $ts = time();
        while ($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE hubspot_deal_id = %d", $ts))) $ts++;

        $coef = floatval(get_option('wpcb_sales_coef'));
        if ($who['company_id'] && class_exists('ISPAG_Crm_Discount_Manager')) {
            $coef = (new ISPAG_Crm_Discount_Manager())->get_coef_by_company_id($who['company_id']);
        }

        $ok = $wpdb->insert($table, [
            'ObjetCommande'         => str_replace('\\', '', $f['project']),
            'AssociatedContactIDs'  => $who['contact_id'],
            'AssociatedCompanyID'   => $who['company_id'],
            'ingenieur_id'          => '',
            'EnSoumission'          => '',
            'hubspot_deal_id'       => $ts,
            'TimestampDateCommande' => $ts,
            'created_by'            => $who['contact_id'],
            'project_manager'       => $pm,
            'isQotation'            => 1,
            'project_status'        => 1,
            'Abonne'                => '',
            'sales_coef'            => $coef,
        ]);
        if (!$ok) {
            self::log('quotation_failed', ['error' => $wpdb->last_error]);
            return 0;
        }
        return $ts;
    }

    // ------------------------------------------------------------------ Fichiers, note, messages

    /** Pièces jointes (PDF, images) → médiathèque ; @return int[] Id des médias */
    private static function save_files(int $deal_id): array {
        if (empty($_FILES['files']['name']) || !is_array($_FILES['files']['name'])) return [];
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $allowed = ['pdf' => 'application/pdf', 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png'];
        $ids = [];
        foreach (array_slice(array_keys($_FILES['files']['name']), 0, self::MAX_FILES) as $i) {
            $file = [
                'name'     => sanitize_file_name((string) $_FILES['files']['name'][$i]),
                'type'     => (string) $_FILES['files']['type'][$i],
                'tmp_name' => (string) $_FILES['files']['tmp_name'][$i],
                'error'    => (int) $_FILES['files']['error'][$i],
                'size'     => (int) $_FILES['files']['size'][$i],
            ];
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] <= 0 || $file['size'] > self::MAX_FILE_SIZE || !is_uploaded_file($file['tmp_name'])) continue;
            $check = wp_check_filetype_and_ext($file['tmp_name'], $file['name'], $allowed);
            if (empty($check['type'])) continue;
            $id = media_handle_sideload($file, 0, sprintf('Quote request %d', $deal_id));
            if (!is_wp_error($id)) $ids[] = (int) $id;
        }
        return $ids;
    }

    private static function summary_html(array $f, array $tanks, array $who, array $exchangers = []): string {
        $e = 'esc_html';
        $rows = [
            __('Company', 'creation-reservoir')      => $f['company'],
            __('Name', 'creation-reservoir')         => trim($f['first_name'] . ' ' . $f['last_name']),
            __('Email', 'creation-reservoir')        => $f['email'],
            __('Phone', 'creation-reservoir')        => $f['phone'],
            __('Project name', 'creation-reservoir') => $f['project'],
            __('Location', 'creation-reservoir')     => $f['location'],
            __('Desired delivery', 'creation-reservoir') => $f['delivery'],
        ];
        $h = '';
        foreach ($rows as $k => $v) if ($v !== '') $h .= '<strong>' . $e($k) . ' :</strong> ' . $e($v) . '<br>';
        if ($f['message'] !== '') $h .= '<strong>' . $e(__('Message', 'creation-reservoir')) . ' :</strong><br>' . nl2br($e($f['message'])) . '<br>';

        foreach ($tanks as $n => $t) {
            $d = $t['tank'];
            $h .= '<br><strong>' . $e(sprintf(__('Tank %d', 'creation-reservoir'), $n + 1)) . ' : ' . $e($t['title']) . ' × ' . (int) $t['qty'] . '</strong><br>';
            $line = array_filter([
                $d['material'] ?? '',
                !empty($d['diameter_mm']) ? 'Ø ' . $d['diameter_mm'] . ' mm' : '',
                !empty($d['height_mm']) ? 'H ' . $d['height_mm'] . ' mm' : '',
                !empty($d['max_pressure_bar']) ? $d['max_pressure_bar'] . ' bar' : '',
                !empty($d['temperature_c']) ? $d['temperature_c'] . ' °C' : '',
                $d['support'] ?? '',
                !empty($d['insulation']) ? implode(' ', $d['insulation']) : '',
            ]);
            if ($line) $h .= $e(implode(' · ', $line)) . '<br>';
            foreach ((array) ($d['fittings'] ?? []) as $fi) {
                $h .= '– ' . $e(trim(($fi['usage'] ?: '') . ' ' . $fi['diameter'] . ' ' . $fi['connection'] . (!empty($fi['height_mm']) ? ' @ ' . $fi['height_mm'] . ' mm' : ''))) . '<br>';
            }
            if (!empty($d['comment'])) $h .= '<em>' . nl2br($e($d['comment'])) . '</em><br>';
        }

        $fluids = self::exchanger_catalog()['fluids'] ?? [];
        $fl = function ($k) use ($fluids) { return $k !== '' ? ($fluids[$k] ?? $k) : ''; };
        $range = function ($a, $b) { return ($a === null && $b === null) ? '' : (($a ?? '?') . ' → ' . ($b ?? '?') . ' °C'); };
        foreach ($exchangers as $n => $x) {
            $d = $x['exchanger'];
            $h .= '<br><strong>' . $e(sprintf(__('Exchanger %d', 'creation-reservoir'), $n + 1)) . ' : ' . $e($x['title']) . ' × ' . (int) $x['qty'] . '</strong><br>';
            if ($x['type_label'] !== '') $h .= $e($x['type_label']) . '<br>';
            foreach (['primary' => __('Primary', 'creation-reservoir'), 'secondary' => __('Secondary', 'creation-reservoir')] as $side => $label) {
                $line = array_filter([
                    $fl($d[$side . '_fluid'] ?? ''),
                    $range($d[$side . '_temp_in'] ?? null, $d[$side . '_temp_out'] ?? null),
                    isset($d[$side . '_pressure_drop_kpa']) ? sprintf(__('max. %s kPa', 'creation-reservoir'), $d[$side . '_pressure_drop_kpa']) : '',
                ]);
                if ($line) $h .= '– ' . $e($label . ' : ' . implode(' · ', $line)) . '<br>';
            }
            if ($x['comment'] !== '') $h .= '<em>' . nl2br($e($x['comment'])) . '</em><br>';
        }
        return $h;
    }

    /** Note CRM sur la quotation (une note exige un contact : rien pour une adresse gratuite). */
    private static function save_note(int $deal_id, array $who, string $summary, array $media): int {
        if (!$who['contact_id'] || !class_exists('ISPAG_Note_Manager')) return 0;
        $note = new stdClass();
        $note->contact_id     = (string) $who['contact_id'];
        $note->company_id     = $who['company_id'] ? (string) $who['company_id'] : '';
        $note->deal_id        = (string) $deal_id;
        $note->user_id        = 0;
        $note->activity_type  = 'NOTE';
        $note->is_task        = 0;
        $note->title          = __('Quote request from the website', 'creation-reservoir');
        $note->content        = $summary;
        $note->media_ids      = $media ? implode(',', $media) : null;
        $note->created_source = 'web-form';
        $note->created_by     = 0;
        $id = (new ISPAG_Note_Manager())->create_note($note);
        return is_wp_error($id) ? 0 : (int) $id;
    }

    private static function notify(int $pm, array $f, int $deal_id, string $url): void {
        if (!class_exists('ISPAG_Notifications_Manager')) return;
        $recipients = array_values(array_unique(array_filter([1, $pm])));
        ISPAG_Notifications_Manager::send(
            $recipients,
            'deal_manager',
            sprintf(__('📩 Quote request from the website: %s', 'creation-reservoir'), $f['project']),
            sprintf(__('%1$s (%2$s, %3$s) sent a quote request from the website.', 'creation-reservoir'),
                esc_html(trim($f['first_name'] . ' ' . $f['last_name'])), esc_html($f['company']), esc_html($f['email'])),
            $url,
            $deal_id
        );
    }

    private static function mail_ispag(array $f, array $who, string $summary, array $result, array $media, string $url): void {
        $status = [
            'existing'   => 'Contact existant',
            'created'    => 'Nouveau contact créé (sans e-mail envoyé)',
            'free_email' => 'Adresse gratuite : aucun contact créé, à rattacher à la main',
            'failed'     => 'Création du contact impossible : à rattacher à la main',
        ][$who['status']] ?? '';
        $ok = array_filter($result['created'], function ($c) { return !empty($c['ok']); });

        $html = '<div style="font-family:sans-serif;color:#333;max-width:640px">'
            . '<h2 style="color:#E11D48;margin:0 0 12px">Nouvelle demande d\'offre du site</h2>'
            . '<p><a href="' . esc_url($url) . '">Ouvrir la quotation</a><br>' . esc_html($status) . '<br>'
            . esc_html(sprintf('%d article(s) créé(s) sur %d demandé(s) (réservoirs et échangeurs).', count($ok), count($result['created']))) . '</p>';
        if ($result['warnings']) {
            $html .= '<p style="color:#b32d2e"><strong>À vérifier :</strong><br>' . implode('<br>', array_map('esc_html', $result['warnings'])) . '</p>';
        }
        $html .= '<hr style="border:0;border-top:1px solid #eee">' . $summary . '</div>';

        $files = array_filter(array_map('get_attached_file', $media));
        $headers = ['Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . $f['email']];
        $tag = $f['form'] === 'exchanger' ? '[OFFRE ÉCHANGEUR]' : '[OFFRE]';
        wp_mail(apply_filters('ispag_quote_request_recipient', self::INFO_MAIL), sprintf('%s %s - %s', $tag, $f['company'], $f['project']), $html, $headers, $files);
    }

    private static function mail_customer(array $f, string $lang): void {
        $locale = ['fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US'][$lang];
        $switched = function_exists('switch_to_locale') && switch_to_locale($locale);
        $subject = __('Your quote request at ISPAG', 'creation-reservoir');
        $body = '<p>' . esc_html(sprintf(__('Hello %s,', 'creation-reservoir'), trim($f['first_name'] . ' ' . $f['last_name']))) . '</p>'
            . '<p>' . esc_html(sprintf(__('We have received your quote request for the project "%s". Our team will study it and send you an offer by email.', 'creation-reservoir'), $f['project'])) . '</p>'
            . '<p>' . esc_html__('Best regards, ISPAG', 'creation-reservoir') . '</p>';
        if ($switched) restore_previous_locale();
        wp_mail($f['email'], $subject, $body, ['Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . self::INFO_MAIL]);
    }

    private static function log($action, array $data = []): void {
        if (class_exists('ISPAG_Logger')) ISPAG_Logger::get_instance()->log_user_action(self::LOG_NAME, $action, $data, get_current_user_id());
    }
}
