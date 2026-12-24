<?php
defined('ABSPATH') or die();

class ISPAG_Project_Manager {

    public static function init() {
        add_shortcode('ispag_projets', [self::class, 'shortcode_projets']);
        add_shortcode("b2b_get_login_url", [self::class, 'get_login_url']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_assets']);
        add_filter('walker_nav_menu_start_el', [self::class, 'wp_gestion_nav_replace'], 10, 2);

        // Hook CRON
        add_action('ispag_check_project_to_invoice', [self::class, 'check_project_to_invoice']);
        // CRON scheduler
        add_action('wp', [self::class, 'ispag_schedul_cron_project']);

        // Actions AJAX
        add_action('wp_ajax_ispag_load_more_projects', 'ispag_load_more_projects');
    }

    public static function enqueue_assets() {
        wp_enqueue_style(
            'ispag-fontawesome',
            'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css',
            [],
            '6.4.2'
        );

        wp_enqueue_style(
            'ispag-main-style',
            plugins_url('../assets/css/main.css', __FILE__),
            [],
            // main.css importe les autres feuilles : la version suit la plus récente, pour que le navigateur recharge après une mise à jour
            (function () { $t = array_map('filemtime', glob(dirname(__DIR__) . '/assets/css/*.css') ?: []); return $t ? max($t) : '1.0'; })()
        );

        // Variantes et fenêtre article : feuille directe, versionnée par sa date (les @import de main.css ne le sont pas)
        $ui = dirname(__DIR__) . '/assets/css/article-ui.css';
        wp_enqueue_style('ispag-article-ui', plugins_url('../assets/css/article-ui.css', __FILE__), ['ispag-main-style'], @filemtime($ui) ?: '1.0');

        wp_enqueue_style('dashicons');

        wp_enqueue_script(
            'wp_gestion_jquery',
            'https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js',
            ['jquery']
        );

        wp_enqueue_script(
            'wp_gestion_jquery_ui',
            'https://code.jquery.com/ui/1.14.0/jquery-ui.js',
            ['jquery']
        );

        // Annonce « onglet quitté / affiché » (les onglets chargés par AJAX se rafraîchissent quand ils sont masqués, jamais pendant qu'ils sont affichés)
        $life_file = plugin_dir_path(__FILE__) . '../assets/js/ispag-tab-lifecycle.js';
        wp_enqueue_script('ispag-tab-lifecycle', plugin_dir_url(__FILE__) . '../assets/js/ispag-tab-lifecycle.js', ['jquery'], file_exists($life_file) ? (string) filemtime($life_file) : false, true);

        // La langue de la page est jointe aux requêtes AJAX : sinon leurs blocs (tableau de bord, articles, modales) reviennent dans la langue du site
        if (function_exists('ispag_ajax_lang_script')) {
            wp_add_inline_script('ispag-tab-lifecycle', ispag_ajax_lang_script(), 'after');
        }

        // Version = date du fichier : sinon (version « false » = celle de WordPress) le navigateur garde l'ancien script après une mise à jour
        $scroll_file = plugin_dir_path(__FILE__) . '../assets/js/infinite-scroll.js';
        wp_enqueue_script('ispag-scroll', plugin_dir_url(__FILE__) . '../assets/js/infinite-scroll.js', [], file_exists($scroll_file) ? (string) filemtime($scroll_file) : false, true);
        wp_add_inline_script('ispag-scroll', 'var ajaxurl = ' . wp_json_encode(admin_url('admin-ajax.php')) . ';', 'before');

        wp_localize_script('ispag-scroll', 'ispagVars', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ispag_ajax_nonce'),
            'loading_text' => __('Loading', 'creation-reservoir'),
            'all_loaded_text' => __('All projects are loaded', 'creation-reservoir'),
        ]);


    }

    public static function ispag_schedul_cron_project() {
        if (!wp_next_scheduled('ispag_check_project_to_invoice')) {
            wp_schedule_event(time(), 'weekly', 'ispag_check_project_to_invoice');
        }
    }

    public static function get_login_url() {
        if (is_user_logged_in()) {
            return '<style>
                .not_logged_in { visibility: hidden; }
                .logged_in { visibility: visible; }
            </style>';
        } else {
            return '<style>
                .not_logged_in { visibility: visible; }
                .logged_in { visibility: hidden; }
            </style>';
        }
    }

    public static function wp_gestion_nav_replace($item_output, $item) {
        if ('[b2b_profile]' == $item->title) {
            if (is_user_logged_in()) {
                $current_user = get_userdata(get_current_user_id());
                // href="#" + bascule GeneratePress : le sous-menu s'ouvre au toucher sur smartphone.
                $has_children = is_array($item->classes) && in_array('menu-item-has-children', $item->classes, true);
                $toggle = $has_children ? '<span role="presentation" class="dropdown-menu-toggle"></span>' : '';
                return '<a href="#" class="menu-item-has-children" aria-haspopup="true">' . esc_html($current_user->display_name) . $toggle . '</a>';
            }
        }
        return $item_output;
    }

    public static function activation_hook() {
        self::init();
        self::ispag_schedul_cron_project();
    }

    public static function deactivation_hook() {
        $timestamp = wp_next_scheduled('ispag_check_project_to_invoice');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'ispag_check_project_to_invoice');
        }
        wp_unschedule_hook(ISPAG_Delivery_Digest::HOOK);
    }

    // --- NOUVELLE VERSION DU SHORTCODE AVEC FILTRES ---
    /** Valeur du filtre « Dossier suivi par » que ce compte peut utiliser (0 = aucun filtre) ; hors ISPAG : son propre numéro seulement, même dans l'adresse. */
    public static function allowed_creator($creator_id) {
        $creator_id = absint($creator_id);
        return ($creator_id === get_current_user_id() || ISPAG_Capabilities::is_ispag_user()) ? $creator_id : 0;
    }

    public static function shortcode_projets($atts) {
        if (!current_user_can('view_projects')) {
            return '<div class="ispag-alert ispag-alert-danger">
                <i class="dashicons dashicons-lock"></i>
                <strong>' . esc_html__('Restricted access', 'ispag-crm') . ' :</strong> ' .
                esc_html__('You do not have the necessary rights to view this order.', 'ispag-crm') . '<br/>
                <a href="' . wp_login_url( get_permalink() ) . '">' . esc_html__('To login page', 'ispag-crm') . '</a>
            </div>';
        }

        $atts = shortcode_atts([
            'actif' => null,
            'qotation' => null,
            'contact_id' => null,
        ], $atts);

        $can_view_prices = current_user_can('display_sales_prices');
        $qotation = $atts['qotation'];
        $only_activ = $atts['actif'];
        $contact_id = absint($_GET['contact_id'] ?? 0);
        $search_query = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : null;
        $filter_creator = isset($_GET['filter_creator']) ? sanitize_text_field($_GET['filter_creator']) : 'all';
        // État des projets (pas pour les offres) : actifs par défaut ; « auto » = actifs, mais tous pendant une recherche (comportement d'avant)
        $status_get = isset($_GET['status']) ? sanitize_key($_GET['status']) : 'auto';
        if (!in_array($status_get, ['active', 'closed', 'all', 'auto'], true) || !current_user_can('manage_order')) $status_get = 'auto';

        $repo = new ISPAG_Projet_Repository();
        $filter_creator = self::allowed_creator($filter_creator) ?: 'all';

        // Tri : « Trier par » ou clic sur un en-tête (?sort=…&dir=…) ; sans choix : les plus récents d'abord
        $sort = isset($_GET['sort']) ? sanitize_key($_GET['sort']) : '';
        $sort_is_set = isset(ISPAG_Projet_Repository::LIST_SORTS[$sort]);
        $dir = (isset($_GET['dir']) && $_GET['dir'] === 'asc') ? 'asc' : 'desc';
        if (!$sort_is_set) { $sort = ''; $dir = 'desc'; }

        $html = '';
        // Présentation commune à toutes les listes (modèle : liste des contacts), fournie par ISPAG CRM
        if (function_exists('ispag_get_template')) {
            $can_manage_orders = current_user_can('manage_order');

            // Onglets « Actifs » / « Clos » / « Tous » : réservés à manage_order. « Actifs » sans paramètre = tous pendant une recherche.
            if (!$qotation && $can_manage_orders) {
                $html .= ispag_get_template('list-view-tabs', [
                    'param' => 'status',
                    'default_view' => 'active',
                    'current_view' => $status_get === 'auto' ? 'active' : $status_get,
                    'tabs' => [
                        'active' => _x('Active', 'projects list filter', 'creation-reservoir'),
                        'closed' => _x('Closed', 'projects list filter', 'creation-reservoir'),
                        'all'    => __('All', 'creation-reservoir'),
                    ],
                ]);
            }

            // Filtre « Dossier suivi par »
            $list_filters = [];
            if ($can_manage_orders) {
                $creator_options = ['' => __('Handled by: everyone', 'creation-reservoir')];
                // Un compte hors ISPAG n'y voit que son nom, pas ceux des autres clients ni des collaborateurs
                $creators = ISPAG_Capabilities::is_ispag_user() ? $repo->get_unique_project_managers() : [wp_get_current_user()];
                foreach ($creators as $creator) $creator_options[$creator->ID] = $creator->display_name;
                $list_filters[] = ['param' => 'filter_creator', 'label' => __('Handled by', 'creation-reservoir'), 'options' => $creator_options, 'value' => $filter_creator === 'all' ? '' : $filter_creator];
            }

            $az = [__('Z → A', 'ispag-crm'), __('A → Z', 'ispag-crm')];
            $html .= ispag_get_template('list-toolbar', ['toolbar' => [
                'search'             => $search_query,
                'search_id'          => 'ispag-projects-search',
                'search_placeholder' => __('Search by project name, number, company or contact...', 'creation-reservoir'),
                'filters'            => $list_filters,
                'sort_fields'        => [
                    'date'    => [__('Order date', 'creation-reservoir'), __('Newest first', 'ispag-crm'), __('Oldest first', 'ispag-crm')],
                    'name'    => array_merge([__('Project name', 'creation-reservoir')], $az),
                    'number'  => array_merge([__('Number', 'creation-reservoir')], $az),
                    'company' => array_merge([__('Company', 'creation-reservoir')], $az),
                    'contact' => array_merge([__('Contact', 'creation-reservoir')], $az),
                ],
                'cur_sort'    => $sort ?: 'date',
                'cur_dir'     => $dir,
                'sort_is_set' => $sort_is_set,
            ]]);
        }

        // Données meta pour AJAX
        $html .= '<div id="projets-meta"
            data-qotation="' . esc_attr(is_null($qotation) ? 'all' : ($qotation ? '1' : '0')) . '"
            data-search="' . esc_attr($search_query) . '"
            data-onlyactiv="' . esc_attr($only_activ) . '"
            data-contactid="' . esc_attr($contact_id) . '"
            data-creator="' . esc_attr($filter_creator) . '"
            data-status="' . esc_attr($qotation ? 'auto' : $status_get) . '"
            data-sort="' . esc_attr($sort) . '"
            data-dir="' . esc_attr($dir) . '">
        </div>';

        // Tableau des projets
        $html .= '<div class="ispag-table-wrapper ispag-card">';
        $html .= '<table class="ispag-project-table">';
        $html .= '<thead><tr>';
        $th = function ($key, $label) use ($sort, $dir) {
            return function_exists('ispag_sort_th') ? ispag_sort_th($key, $label, $sort, $dir) : '<th>' . esc_html($label) . '</th>';
        };
        $html .= $th('name', __('Project name', 'creation-reservoir'));
        // $html .= $can_view_prices ? '<th>' . __('Total price', 'creation-reservoir') . '</th>' : '';
        $html .= '<th>' . __('Next step', 'creation-reservoir') . '</th>';
        if (!$qotation) {
            $html .= '<th>' . __('Tank', 'creation-reservoir') . '</th><th>' . __('Welding', 'creation-reservoir') . '</th><th>' . __('Insulation', 'creation-reservoir') . '</th><th>' . __('Accessories', 'creation-reservoir') . '</th>';
        }
        $html .= $th('company', __('Contact', 'creation-reservoir'));   // la cellule commence par l'entreprise
        // $html .= '<th>' . __('Company', 'creation-reservoir') . '</th>';
        $html .= '</tr></thead>';
        // $html .= '<tbody id="projets-list"></tbody>';
        $html .= '<tbody id="projets-list">'; 
        if (function_exists('ispag_loader_row_html')) {
            // Un seul loader ISPAG sur toute la largeur (retiré par infinite-scroll.js au premier chargement)
            $html .= ispag_loader_row_html($qotation ? 3 : 7, __('Loading', 'creation-reservoir'));
        } else {
        for ($i=0; $i < 15 ; $i++) { 
                $html .= '
                <tr class="ispag-skeleton-wrapper">
                    
                    <td><span class="ispag-skeleton-line ispag-w-60"></span></td>
                    <td><span class="ispag-skeleton-line ispag-w-30"></span></td>
                    ';
                    if (!$qotation) {
                    $html .= '
                    <td><span class="ispag-skeleton-line ispag-w-20"></span></td>
                    <td><span class="ispag-skeleton-line ispag-w-20"></span></td>
                    <td><span class="ispag-skeleton-line ispag-w-20"></span></td>
                    <td><span class="ispag-skeleton-line ispag-w-20"></span></td>';
                    }
    
                    $html .= '
                    <td><span class="ispag-skeleton-line ispag-w-40"></span></td>
                </tr>';
            }
            }
        $html .= '</tbody>';
        $html .= '</table>';
        $html .= '<div id="scroll-loader" style="height: 40px;"></div>';
        $html .= '</div>';
        

        return $html;
    }

    // --- MÉTHODES ORIGINALES (CRON, EMAILS, ETC.) ---
    public static function check_project_to_invoice() {
        global $wpdb;
        $response = apply_filters('ispag_get_projects_or_offers', null, false, null, false, null, 0, 200);
        $projects = $response['results'] ?? [];

        foreach ($projects as $project) {
            $deal_id = is_object($project->hubspot_deal_id)
                ? (int)($project->hubspot_deal_id->hubspot_deal_id ?? 0)
                : (int)$project->hubspot_deal_id;

            if (!$deal_id) continue;

            // $articles_grouped = apply_filters('ispag_get_articles_by_deal', null, $deal_id);
            $article_repo = new ISPAG_Article_Repository();
            if (current_user_can('navigate_new_project_details_presentation')) {
                $articles_grouped = $article_repo->get_optimised_articles_by_deal($deal_id);
            }
            else{
                $articles_grouped = $article_repo->get_articles_by_deal($deal_id);
            }
            if (empty($articles_grouped)) continue;

            $has_uninvoiced = false;
            foreach ($articles_grouped as $group) {
                $items = is_array($group) ? $group : [$group];
                foreach ($items as $article) {
                    if (!empty($article->Livre) && empty($article->invoiced)) {
                        $has_uninvoiced = true;
                        break 2;
                    }
                }
            }

            if ($has_uninvoiced) {
                if (class_exists('ISPAG_Notifications_Manager')) {
                    // 1. Récupération des destinataires de base (Créateur + Admin)
                    $recipients = [$project->created_by, 1];

                    // 2. Récupération des AssociatedContactIDs stockés dans les métas du projet
                    $table_meta = 'wor9711_achats_project_meta';
                    $associated_contacts = $wpdb->get_col($wpdb->prepare(
                        "SELECT meta_value FROM $table_meta WHERE post_id = %d AND meta_key = '_ispag_associated_contact_ids'",
                        $deal_id
                    ));

                    if (!empty($associated_contacts)) {
                        foreach ($associated_contacts as $contact_ids_json) {
                            $decoded_ids = json_decode($contact_ids_json, true);
                            if (is_array($decoded_ids)) {
                                $recipients = array_merge($recipients, $decoded_ids);
                            }
                        }
                    }

                    // 3. Nettoyage : conversion en entiers, suppression des doublons et valeurs vides
                    $recipients = array_unique(array_filter(array_map('intval', $recipients)));

                    // Envoi unifié à tous les destinataires cibles
                    ISPAG_Notifications_Manager::send(
                        $recipients, // Tableau complet (Admin, Owner, Contacts associés)
                        'deal_billing', // Type de notification lié à la facturation 
                        __( '⏳ Project to be billed', 'ispag-crm' ),
                        sprintf(
                            /* translators: %s: Project order object/name */
                            __( 'ATTENTION, the project %s is to be billed', 'ispag-crm' ),
                            $project->ObjetCommande
                        ),
                        'project-detail/' . $deal_id, // URL de redirection
                        $deal_id // ID du deal lié
                    );
                }
            }
        }
    }

    // --- MÉTHODES POUR LE RENDU DES PROJETS ---
    public static function render_project_row($p, $is_quotation, $show_price, $i) {
        $can_view_prices = current_user_can('display_sales_prices');
        $link_qotation = $is_quotation ? '&qotation=1' : null;
        $bgcolor = !empty($p->next_phase->Color) ? esc_attr($p->next_phase->Color) : '#ccc';
        $row_class = ($i % 2 === 1) ? ' style="background-color:#f0f0f0;"' : '';

        $html = '<tr' . $row_class . '>';
        // $html .= '<td style="background-color:#D1E7DD;"></td>';
        $html .= '<td><a href="' . esc_url($p->project_url_dev) . '' . $link_qotation . '">' . esc_html(stripslashes($p->ObjetCommande)) . '</a></td>';
        // $html .= $can_view_prices ? '<td>' . ($show_price ? number_format($p->total_amount, 2, ',', ' ') . ' CHF' : '&mdash;') . '</td>' : '';
        $html .= '<td><span class="ispag-state-badge ' . $bgcolor . '"  opacity: 0.8;">' . esc_html__($p->next_phase->TitrePhase, 'creation-reservoir') . '</span></td>';

        if (!$is_quotation) {
            $html .= '<td>' . $p->bar_product . '</td>';
            $html .= '<td>' . $p->bar_welding . '</td>';
            $html .= '<td>' . $p->bar_isol . '</td>';
            $html .= '<td>' . $p->bar_accessories . '</td>';
        }

        $html .= '<td>' . esc_html($p->contact_name) . '</td>';
        $html .= '<td>' . esc_html($p->nom_entreprise) . '</td>';
        $html .= '</tr>';

        return $html;
    }
}

// --- FONCTIONS AJAX (hors classe) ---
function ispag_load_more_projects() {
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ispag_ajax_nonce')) {
        wp_send_json_error(['message' => 'Invalid nonce.']);
        wp_die();
    }

    $offset = intval($_POST['offset']);
    $limit = intval($_POST['limit']) ?: 20;
    $qotation = isset($_POST['qotation']) && $_POST['qotation'] == 1;
    $search_query = sanitize_text_field($_POST['search']);
    $creator_id = ISPAG_Project_Manager::allowed_creator($_POST['filter_creator'] ?? 0) ?: null;
    $ingenieur_id = isset($_POST['ingenieur_id']) ? intval($_POST['ingenieur_id']) : null;
    $contact_id = (isset($_POST['contact_id']) && !empty($_POST['contact_id']) && $_POST['contact_id'] !== '0') ? intval($_POST['contact_id']) : null;

    $can_view_all = current_user_can('real_all_orders');
    $current_user_id = get_current_user_id();

    $repo = new ISPAG_Projet_Repository();

    if (!$can_view_all) {
        $user_id_to_filter = $current_user_id;
    } else {
        $user_id_to_filter = $contact_id;
    }

    $status = isset($_POST['status']) ? sanitize_key($_POST['status']) : 'auto';
    if (!in_array($status, ['active', 'closed', 'all', 'auto'], true) || !current_user_can('manage_order')) $status = 'auto';   // réservé à manage_order
    $data = $repo->get_fast_project_list($qotation, $user_id_to_filter, $search_query, $offset, $limit, $ingenieur_id, $creator_id, $status,
        sanitize_key($_POST['sort'] ?? ''), ($_POST['dir'] ?? '') === 'asc' ? 'asc' : 'desc');
    $paged_projects = $data['results'];

    $html = '';
    foreach ($paged_projects as $i => $p) {
        $html .= render_fast_project_row($p, $qotation, ($offset + $i));
    }

    wp_send_json_success([
        'html' => $html,
        'has_more' => count($paged_projects) === $limit,
        'limit' => $limit,
        'offset' => $offset,
    ]);
}

function render_fast_project_row($p, $is_quotation, $index = 0) {
    $can_view_prices = current_user_can('display_sales_prices');
    $can_manage = current_user_can('real_all_orders');

    $project_name = html_entity_decode(stripslashes($p->ObjetCommande), ENT_QUOTES, 'UTF-8');
    $company_name = html_entity_decode(stripslashes($p->company_name), ENT_QUOTES, 'UTF-8');
    // $project_url = "https://app.ispag-asp.ch/project-detail/" . $p->hubspot_deal_id;

    $current_lang = function_exists('pll_current_language') 
    ? pll_current_language() 
    : (defined('ICL_LANGUAGE_CODE') ? ICL_LANGUAGE_CODE : 'fr');

    // 2. Adapter le slug selon la langue
    if (current_user_can('navigate_new_project_details_presentation')) {
        $slug = ($current_lang === 'de') ? 'de/project-detail' : 'projectdetail';
    }
    else{
        $slug = ($current_lang === 'de') ? 'de/project-detail' : 'project-detail';
    }

    //-----------------------------------------------------------------------
    // Création du badge prochaine étape du projet
    //-----------------------------------------------------------------------
    if(current_user_can('manage_order')){
        $context = ISPAG_Project_Phase_Resolver::CONTEXT_INTERNAL;
    }
    else{
        $context = ISPAG_Project_Phase_Resolver::CONTEXT_CLIENT;
    }
    $next = ISPAG_Project_Phase_Resolver::get_next_pending_phase($p->hubspot_deal_id, $context);

    if ($next)
    {
        $phase_title = __($next['phase']->TitrePhase, 'creation-reservoir');
        $badge_color = $next['phase']->Color ?: '#ccc';
    }
    else
    {
        $phase_title = __('Completed', 'creation-reservoir');
        $badge_color = '#00C875';
    }

    // $bgcolor = !empty($project->next_phase->Color) ? esc_attr($project->next_phase->Color) : '#ccc';
    $next_step_badge = '<span class="ispag-next-step-badge step-badge" style="color:' . $badge_color . '; border:1px solid ' . $badge_color . ';">' . esc_html($phase_title ?? 'Not defined') . '</span>';
    

    // 3. Générer l'URL dynamique complète
    $project_url = home_url("/{$slug}/" . $p->hubspot_deal_id);

    $next_step = $p->next_step_name ?: 'Terminé';
    $next_step_color = $p->next_step_color ?: '#e2e8f0';

    $html = '<tr class="project-row-item">';

    // Index
    // $html .= '<td class="td-index">' . ($index + 1) . '</td>';

    // Nom du projet
    $html .= '<td data-label="' . __('Project name', 'creation-reservoir') . '" class="td-title">';
    $html .= '<strong><a href="' . esc_url($project_url) . '" class="project-link">' . esc_html($project_name) . '</a></strong>';
    $html .= '<br>';
    if ($p->NumCommande) {
        $html .= '<small class="project-number">#' . esc_html($p->NumCommande) . '</small>';
        $html .= ' | ';
    }
    // Dossier suivi par (chef de projet, et non le créateur de l'offre)
    if ($can_manage && !empty($p->project_manager_name)) {
        $html .= '<small class="creator-name">' . __('Handled by', 'creation-reservoir') . ' : ' . esc_html($p->project_manager_name) . '</small>';
    }
    $html .= '</td>';

    // Prix
    // if ($can_view_prices) {
    //     $total_amount = isset($p->total_amount) ? number_format($p->total_amount, 2, ',', ' ') . ' CHF' : '-';
    //     $html .= '<td data-label="' . __('Total price', 'creation-reservoir') . '" class="td-price"><strong>' . $total_amount . '</strong></td>';
    // }

    // Prochaine étape
    $html .= '<td data-label="' . __('Next step', 'creation-reservoir') . '" class="td-step">' . $next_step_badge . '</td>';
    // $html .= '<span class="step-badge" style="background-color:' . esc_attr($next_step_color) . '20; color:' . esc_attr($next_step_color) . '; border:1px solid ' . esc_attr($next_step_color) . ';">';
    // $html .= esc_html__($next_step, 'creation-reservoir');
    // $html .= '</span>';
    // $html .= '</td>';

    // Livraisons
    if (!$is_quotation) {
        $html .= '<td data-label="' . __('Tank', 'creation-reservoir') . '">'
                . ispag_render_progress_cell($p->delivery_cuve, $p->is_delivered_cuve, $p->has_cuve ?? false)
                . '</td>';
        $html .= '<td data-label="' . __('Welding', 'creation-reservoir') . '">'
                . ispag_render_progress_cell($p->delivery_soudure, $p->is_delivered_soudure, $p->has_soudure ?? false)
                . '</td>';
        $html .= '<td data-label="' . __('Insulation', 'creation-reservoir') . '">'
                . ispag_render_progress_cell($p->delivery_iso, $p->is_delivered_iso, $p->has_iso ?? false)
                . '</td>';
        $html .= '<td data-label="' . __('Accessories', 'creation-reservoir') . '">'
                . ispag_render_progress_cell($p->delivery_accessories, $p->is_delivered_accessories, $p->has_accessories ?? false)
                . '</td>';
    }

    // Entreprise
    $html .= '<td data-label="' . __('Contact', 'creation-reservoir') . '" class="td-contact">';
    $html .= '<span class="company-name">' . esc_html($company_name) . '</span>';
    if (isset($p->company_city) && $p->company_city && $p->company_city !== 'N/C') {
        $html .= '<br><small class="city-name">' . esc_html($p->company_city) . '</small>';
    }
    // $html .= '</td>';

    $html .= '</br>';

    // Contact
    // $html .= '<td data-label="' . __('Contact', 'creation-reservoir') . '" class="td-contact">';
    $html .= '<span class="contact-name">' . esc_html($p->contact_name ?: 'N/C') . '</span>';
    $html .= '</td>';

    $html .= '</tr>';

    return $html;
}

function ispag_render_progress_cell($timestamp, $is_delivered = 0, $has_article = false) {
    if (!$has_article) {
        return '<span style="color:#7f8c8d; font-style: italic;">' . __('N/A', 'creation-reservoir') . '</span>';
    }
    if (!$timestamp || $timestamp <= 0) {
        return '<span style="color:#e74c3c; font-style: italic;">' . __('Not defined', 'creation-reservoir') . '</span>';
    }

    $date = date('d.m-d', $timestamp);
    $now = current_time('timestamp');
    $is_delivered = (int)$is_delivered === 1;

    if ($is_delivered) {
        $color = '#27ae60';
        $label = __('Done', 'creation-reservoir');
    } elseif ($timestamp < $now) {
        $color = '#e74c3c';
        $label = __('Delayed', 'creation-reservoir');
    } else {
        $color = '#f39c12';
        $label = __('Planned', 'creation-reservoir');
    }

    return '
    <div style="min-width:85px;">
        <div style="font-size: 0.85em; font-weight: 600; color:' . $color . ';">' . $date . '</div>
        <div style="width: 100%; background: #eee; height: 4px; border-radius: 2px; margin-top: 3px;">
            <div style="width: 100%; background: ' . $color . '; height: 4px; border-radius: 2px;"></div>
        </div>
        <div style="font-size: 0.7em; color: #7f8c8d; margin-top: 2px; font-weight: bold; text-transform: uppercase;">' . $label . '</div>
    </div>';
}