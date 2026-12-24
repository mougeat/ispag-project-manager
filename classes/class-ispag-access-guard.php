<?php
defined('ABSPATH') || exit;

/**
 * Pages ISPAG réservées aux utilisateurs connectés : un visiteur non connecté est envoyé vers la page de connexion,
 * avec l'adresse demandée mémorisée (redirect_to) : une fois connecté, WordPress l'y ramène.
 *
 * Sont protégées les pages qui contiennent un shortcode [ispag_…] ou utilisent un modèle de page ISPAG
 * (page-*.php, ispag-kanban-viewer.php) — sauf les pages publiques (formulaire de demande d'offre, fiche technique,
 * validation de plan), modifiables par les filtres ispag_public_shortcodes et ispag_public_templates.
 */
class ISPAG_Access_Guard {

    public static function init() {
        add_action('template_redirect', [self::class, 'maybe_redirect_to_login'], 1);
        add_action('template_redirect', [self::class, 'maybe_deny_without_rights'], 2);
        add_action('admin_init', [self::class, 'maybe_deny_ajax_without_rights'], 1);
    }

    /** Droit exigé par action AJAX (les gestionnaires propres à chaque action peuvent en demander davantage). */
    public static function ajax_rights() {
        return (array) apply_filters('ispag_ajax_rights', [
            // CRM : création
            'ispag_create_company'                => 'add_company',
            'ispag_create_contact'                => 'add_contact',
            'save_company_field'                  => 'edit_company',
            // CRM : offres (deals) en lecture
            'ispag_kanban_load_more'              => 'real_all_orders',
            'ispag_export_deals'                  => 'real_all_orders',
            'ispag_search_deals_select2'          => 'real_all_orders',
            // CRM : offres (deals) en écriture
            'ispag_bulk_update_deals'             => 'manage_order',
            'ispag_update_deal_stage'             => 'manage_order',
            'ispag_remove_deal_contact_association' => 'manage_order',
            'ispag_set_deal_primary_contact'      => 'manage_order',
            // Modèles
            'ispag_save_template'                 => 'manage_templates',
            'ispag_delete_template'               => 'manage_templates',
            'ispag_save_folder'                   => 'manage_templates',
            // Duplication
            'ispag_duplicate_article'             => 'manage_order',
            'ispag_duplicate_project'             => 'manage_order',
            'ispag_duplicate_project_deals'       => 'manage_order',
        ]);
    }

    public static function maybe_deny_ajax_without_rights() {
        if (!wp_doing_ajax() || !is_user_logged_in()) return;
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
        $map = self::ajax_rights();
        if ($action !== '' && isset($map[$action]) && !current_user_can($map[$action])) {
            wp_send_json_error(['message' => __('You do not have the necessary rights for this action.', 'creation-reservoir')], 403);
        }
        // Cartes entreprise / contacts d'un projet ou d'une offre
        $cards = ['ispag_load_companies_datas' => 'view_company', 'ispag_load_contacts_datas' => 'view_contact'];
        if (isset($cards[$action]) && !ISPAG_Capabilities::can_see_project_card($cards[$action])) self::deny_ajax();
        if (!ISPAG_Capabilities::is_ispag_user()) {
            self::limit_external_search($action);
            self::deny_external_crm_records($action);
        }
        // Client (ou compte sans droit de gestion) : il ne modifie que les articles qu'il a créés
        if (ISPAG_Capabilities::edits_own_articles_only()) {
            foreach (self::edited_article_ids($action) as $id) {
                if (!ISPAG_Capabilities::can_edit_article($id)) {
                    wp_send_json_error(['message' => ISPAG_Edit_Unlock::refusal_message($id, get_current_user_id())], 403);
                }
            }
        }
        // Compte limité à ses projets : seulement les actions sur ceux-ci (le projet est identifié par deal_id / hubspot_deal_id)
        if (ISPAG_Capabilities::is_own_projects_only()) {
            foreach (['deal_id', 'hubspot_deal_id'] as $key) {
                if (!empty($_REQUEST[$key]) && is_scalar($_REQUEST[$key]) && !ISPAG_Capabilities::can_access_project((int) $_REQUEST[$key])) {
                    wp_send_json_error(['message' => __('You do not have the necessary rights for this action.', 'creation-reservoir')], 403);
                }
            }
            if (self::is_foreign_article_request($action)) {
                wp_send_json_error(['message' => __('You do not have the necessary rights for this action.', 'creation-reservoir')], 403);
            }
        }
    }

    private static function deny_ajax() {
        wp_send_json_error(['message' => __('You do not have the necessary rights for this action.', 'creation-reservoir')], 403);
    }

    /**
     * Actions des fiches contacts et entreprises, fermées aux comptes hors ISPAG comme les pages (décision de Cyril, 24.12.2026).
     * Sur un contact, un compte externe ne peut agir que sur le sien.
     */
    private static function deny_external_crm_records($action) {
        $closed = [
            'ispag_render_add_company_modal', 'ispag_associate_company_to_contact', 'ispag_remove_company_association',
            'ispag_render_add_contact_modal', 'ispag_associate_contacts', 'ispag_associate_contacts_to_company', 'ispag_remove_contact_association',
            'ispag_apply_company_lang_to_contact', 'ispag_align_company_contacts_lang',
            'save_company_favicon', 'update_company_discount_or_coef', 'ispag_crm_save_supplier_field', 'ispag_crm_set_supplier', 'ispag_crm_set_reseller',
            'ispag_load_gemini_company_summary', 'ispag_load_gemini_contact_summary', 'ispag_load_contact_meeting_prep',
            'ispag_bulk_entities_edit', 'ispag_bulk_entities_owner', 'ispag_bulk_entities_tasks', 'ispag_bulk_entities_delete', 'ispag_bulk_entities_delete_preview',
            'ispag_get_activity_details', 'ispag_whatsapp_get_conversation', 'ispag_whatsapp_send',
        ];
        $own_only = ['save_contact_field', 'save_contact_avatar', 'ispag_set_contact_formality', 'ispag_get_contact_civility', 'ispag_set_contact_civility'];
        if (in_array($action, $closed, true)) self::deny_ajax();
        if (in_array($action, $own_only, true)) {
            $id = isset($_REQUEST['contact_id']) && is_scalar($_REQUEST['contact_id']) ? absint($_REQUEST['contact_id']) : 0;
            if ($id !== get_current_user_id()) self::deny_ajax();
        }
    }

    /**
     * Recherches du CRM pour un compte hors ISPAG (décision de Cyril, 24.12.2026 : seulement ses projets et son nom).
     * Fenêtre de tâche : lui-même et sa propre entreprise ; les autres recherches de contacts et d'entreprises lui sont refusées.
     */
    private static function limit_external_search($action) {
        $user = wp_get_current_user();
        $term = isset($_REQUEST['search_term']) && is_scalar($_REQUEST['search_term']) ? sanitize_text_field(wp_unslash($_REQUEST['search_term'])) : '';
        $matches = function ($text) use ($term) { return $term !== '' && mb_stripos($text, $term) !== false; };
        switch ($action) {
            case 'ispag_search_contacts_select2':
                $contacts = [];
                if ($matches($user->display_name . ' ' . $user->user_email)) {
                    $contacts[] = ['id' => (string) $user->ID, 'text' => $user->display_name, 'email' => $user->user_email, 'phone' => (string) get_user_meta($user->ID, 'billing_phone', true)];
                }
                wp_send_json_success(['contacts' => $contacts]);
            case 'ispag_search_company_select2':
                global $wpdb;
                $companies = [];
                $meta_key = class_exists('ISPAG_Crm_Contact_Constants') ? ISPAG_Crm_Contact_Constants::META_COMPANY_ID : '';
                foreach ($meta_key ? array_filter(array_map('absint', (array) get_user_meta($user->ID, $meta_key, false))) : [] as $id) {
                    $name = (string) $wpdb->get_var($wpdb->prepare("SELECT company_name FROM {$wpdb->prefix}ispag_companies WHERE Id = %d", $id));
                    if ($matches($name)) $companies[] = ['id' => (string) $id, 'text' => $name, 'company_name' => $name];
                }
                wp_send_json_success(['companies' => $companies]);
            case 'ispag_search_contacts':
            case 'ispag_search_companies':
            case 'ispag_project_assoc_search':
            case 'ispag_deal_assoc_search':
            case 'ispag_crm_delete_merge_search':
            case 'ispag_bulk_deals_company_search':
                wp_send_json_error(['message' => __('You do not have the necessary rights for this action.', 'creation-reservoir')], 403);
        }
    }

    /**
     * Articles de projet qu'une action AJAX modifie (vide pour une création, une lecture ou une ligne d'achat).
     * Un piquage ou un réservoir est ramené à son article. @return int[]
     */
    private static function edited_article_ids($action) {
        $int = function ($key) { return isset($_REQUEST[$key]) && is_scalar($_REQUEST[$key]) ? (int) $_REQUEST[$key] : 0; };
        global $wpdb;
        switch ($action) {
            case 'ispag_load_article_edit_modal':
            case 'ispag_delete_article':
                return ($_REQUEST['source'] ?? 'project') === 'purchase' ? [] : array_filter([$int('article_id')]);
            case 'ispag_save_article':
                return empty($_REQUEST['deal_id']) ? [] : array_filter([$int('article_id')]);
            case 'ispag_toggle_article_archive':
            case 'ispag_toggle_article_variant':
            case 'ispag_move_article_group':
            case 'ispag_save_tank_data':
            case 'ispag_save_exchanger_data':
            case 'ispag_save_fittings':
            case 'ispag_recalc_heights':
            case 'ispag_apply_standard_fittings':
            case 'ispag_sim_save_positions':
                return array_filter([$int('article_id')]);
            case 'ispag_bulk_update_articles':
            case 'ispag_bulk_delete_articles':
                $raw = $_REQUEST['articles'] ?? '';
                return array_filter(array_map('intval', is_array($raw) ? $raw : explode(',', (string) $raw)));
            case 'ispag_delete_fitting':
            case 'ispag_toggle_fitting_auto':
                if (!$int('fitting_id')) return [];
                return [(int) $wpdb->get_var($wpdb->prepare(
                    "SELECT d.customerTankId FROM {$wpdb->prefix}achats_tank_connection c INNER JOIN {$wpdb->prefix}achats_tank_dimensions d ON c.TankId = d.Id WHERE c.Id = %d",
                    $int('fitting_id')
                ))];
            case 'ispag_save_heat_exchangers':
                if (!$int('tank_id')) return [];
                return [(int) $wpdb->get_var($wpdb->prepare("SELECT customerTankId FROM {$wpdb->prefix}achats_tank_dimensions WHERE Id = %d", $int('tank_id')))];
        }
        return [];
    }

    /** Fiche, modification ou ligne d'un article (identifié par article_id seul) qui appartient au projet de quelqu'un d'autre. */
    private static function is_foreign_article_request($action) {
        $id = isset($_REQUEST['article_id']) && is_scalar($_REQUEST['article_id']) ? (int) $_REQUEST['article_id'] : 0;
        if (!$id) return false;
        switch ($action) {
            case 'ispag_load_article_modal':
            case 'ispag_load_article_edit_modal':
                $is_project_article = ($_REQUEST['source'] ?? 'project') !== 'purchase';
                break;
            case 'ispag_reload_article_row':
                $is_project_article = ($_REQUEST['is_purchase'] ?? '') !== 'true';
                break;
            case 'ispag_save_article':
                $is_project_article = !empty($_REQUEST['deal_id']);
                break;
            default:
                return false;
        }
        return $is_project_article && !ISPAG_Capabilities::can_access_project_article($id);
    }

    /** Droit exigé par modèle de page ISPAG (le visiteur doit être connecté ET avoir ce droit). */
    public static function template_rights() {
        return (array) apply_filters('ispag_template_rights', [
            'page-list-companies.php'             => 'view_company',
            'page-company-detail.php'             => 'view_company',
            'page-list-contacts.php'              => 'view_contact',
            'page-contact-detail.php'             => 'view_contact',
            'page-contact-detail-responsive.php'  => 'view_contact',
            'ispag-kanban-viewer.php'             => 'real_all_orders',
            'page-list-deals.php'                 => 'real_all_orders',
            'page-deal-detail-viewer.php'         => 'real_all_orders',
            'page-template-table.php'             => 'manage_templates',
        ]);
    }

    /** Droit exigé par shortcode [ispag_…]. */
    public static function shortcode_rights() {
        return (array) apply_filters('ispag_shortcode_rights', [
            'ispag_creation_projet'    => 'create_offer',
            'ispag_contact_list'       => 'view_contact',
            'ispag_standard_articles'  => 'view_standard_articles',
            'ispag_standard_article'   => 'view_standard_articles',
        ]);
    }

    /** @return string[] droits exigés par la page (tous). */
    public static function required_rights($post) {
        $caps = [];
        if (!$post || $post->post_type !== 'page') return $caps;
        $template = (string) get_page_template_slug($post);
        $map = self::template_rights();
        if ($template !== '' && isset($map[$template])) $caps[] = $map[$template];
        if (preg_match_all('/\[(ispag_[a-z0-9_]+)/i', (string) $post->post_content, $m)) {
            $smap = self::shortcode_rights();
            foreach ($m[1] as $tag) {
                $tag = strtolower($tag);
                if (isset($smap[$tag])) $caps[] = $smap[$tag];
            }
        }
        return array_values(array_unique($caps));
    }

    /** Utilisateur connecté mais sans le droit exigé par la page : accès refusé. */
    public static function maybe_deny_without_rights() {
        if (!is_user_logged_in() || is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || !is_page()) {
            return;
        }
        $deal_id = (int) get_query_var('deal_id');
        if ($deal_id && !ISPAG_Capabilities::can_access_project($deal_id)) {
            nocache_headers();
            wp_die(
                '<p>' . esc_html__('You can only open the projects you created or are assigned to.', 'creation-reservoir') . '</p>',
                esc_html__('Restricted access', 'creation-reservoir'),
                ['response' => 403, 'back_link' => true]
            );
        }
        foreach (self::required_rights(get_queried_object()) as $cap) {
            if (!current_user_can($cap)) {
                nocache_headers();
                wp_die(
                    '<p>' . esc_html__('You do not have the necessary rights to view this page.', 'creation-reservoir') . '</p>',
                    esc_html__('Restricted access', 'creation-reservoir'),
                    ['response' => 403, 'back_link' => true]
                );
            }
        }
    }

    public static function is_protected_page($post) {
        if (!$post || $post->post_type !== 'page') {
            return false;
        }
        $public_shortcodes = (array) apply_filters('ispag_public_shortcodes', ['ispag_plan_viewer', 'ispag_home']);
        $public_templates  = (array) apply_filters('ispag_public_templates', ['page-formulaire-cuve.php', 'page-ispag-fiche-technique.php']);

        $template = (string) get_page_template_slug($post);
        if ($template !== '') {
            if (in_array($template, $public_templates, true)) {
                return false;
            }
            if (preg_match('/^(page-.+|ispag-.+)\.php$/', $template)) {
                return true;
            }
        }
        if (preg_match_all('/\[(ispag_[a-z0-9_]+)/i', (string) $post->post_content, $m)) {
            foreach ($m[1] as $tag) {
                if (!in_array(strtolower($tag), $public_shortcodes, true)) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function maybe_redirect_to_login() {
        if (is_user_logged_in() || is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }
        if (!is_page() || !self::is_protected_page(get_queried_object())) {
            return;
        }
        $scheme = is_ssl() ? 'https' : 'http';
        $host   = isset($_SERVER['HTTP_HOST']) ? wp_unslash($_SERVER['HTTP_HOST']) : wp_parse_url(home_url(), PHP_URL_HOST);
        $uri    = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/';
        $target = esc_url_raw($scheme . '://' . $host . $uri);

        nocache_headers();
        wp_safe_redirect(wp_login_url($target));
        exit;
    }
}
