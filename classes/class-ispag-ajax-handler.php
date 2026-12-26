<?php
defined('ABSPATH') || exit;
/**
 * Class ISPAG_Ajax_Handler
 * Gère les requêtes AJAX pour les articles et les commandes.
 * Logging : Toutes les actions sont loguées dans ispag_ajax_handler.log.
 */
class ISPAG_Ajax_Handler
{
    /** @var ISPAG_Logger Instance du logger. */
    private static $logger;

    public static function init()
    {
        self::$logger = ISPAG_Logger::get_instance();
        $user_id = get_current_user_id();
        // self::$logger->log_user_action('ajax_handler', 'class_initialized', [], $user_id);

        add_action('wp_ajax_ispag_inline_edit_field', [self::class, 'inline_edit_field']);
        add_action('wp_ajax_ispag_project_save_delivery', ['ISPAG_Project_Details_Renderer', 'ajax_save_delivery']);
        add_action('wp_ajax_ispag_delivery_modal', ['ISPAG_Project_Details_Renderer', 'ajax_delivery_modal']);
        add_action('wp_ajax_ispag_load_article_modal', [self::class, 'load_article_modal']);
        add_action('wp_ajax_ispag_load_article_edit_modal', [self::class, 'load_article_edit_modal']);
        add_action('wp_ajax_ispag_get_standard_article_info', [self::class, 'get_standard_article_info']);
        add_action('wp_ajax_ispag_save_article', [self::class, 'save_article']);
        add_action('wp_ajax_ispag_reload_article_row', [self::class, 'reload_article_row']);
        add_action('wp_ajax_ispag_open_new_article_modal', [self::class, 'open_new_article_modal']);
        add_action('wp_ajax_ispag_load_article_create_modal', [self::class, 'load_article_create_modal']);
        add_action('wp_ajax_ispag_standard_picker', [self::class, 'standard_picker']);
        add_action('wp_ajax_ispag_delete_article', [self::class, 'delete_article']);
        add_action('wp_ajax_ispag_bulk_update_articles', [self::class, 'bulk_update_articles']);
        add_action('wp_ajax_ispag_bulk_delete_articles', [self::class, 'bulk_delete_articles']);
        add_action('wp_ajax_ispag_duplicate_article', [self::class, 'ispag_duplicate_article']);

        add_action('ispag_update_delivery_date_from_purchase', [self::class, 'update_delivery_date_from_purchase'], 10, 4);
        add_action('ispag_article_saved_from_project', [self::class, 'handle_saved_article'], 10, 2);
        add_filter('ispag_article_save_pdf', [self::class, 'handle_save_article_from_pdf'], 10, 3);

        add_action('wp_ajax_update_group_name', [self::class, 'ispag_update_group_name_callback']);
        add_action('wp_ajax_ispag_move_article_group', [self::class, 'move_article_group']);
    }

    /**
     * Glisser-déposer d'un article principal vers un autre groupe du même projet (confirmé côté navigateur).
     * Ses sous-articles suivent. Le groupe cible est relu dans la base : la valeur du navigateur ne sert qu'à le désigner.
     */
    public static function move_article_group()
    {
        $user_id = get_current_user_id();
        check_ajax_referer('ispag_nonce');

        if (!current_user_can('manage_order'))
        {
            wp_send_json_error(['message' => __('Not authorized', 'creation-reservoir')]);
        }

        global $wpdb;
        $table      = $wpdb->prefix . 'achats_details_commande';
        $article_id = intval($_POST['article_id'] ?? 0);
        $target     = trim((string) wp_unslash($_POST['target_group'] ?? ''));   // '' = groupe « General » (sans nom)

        $article = $article_id ? $wpdb->get_row($wpdb->prepare("SELECT Id, hubspot_deal_id, Groupe, IdArticleMaster FROM {$table} WHERE Id = %d", $article_id)) : null;
        if (!$article)
        {
            wp_send_json_error(['message' => __('Article not found', 'creation-reservoir')]);
        }
        if ((int) $article->IdArticleMaster > 0)
        {
            wp_send_json_error(['message' => __('Only main articles can be moved to another group.', 'creation-reservoir')]);
        }

        $deal_id   = (int) $article->hubspot_deal_id;
        $target_db = '';
        if ($target !== '')
        {
            $found = null;
            foreach ((new ISPAG_Article_Repository())->get_groupes_by_deal($deal_id) as $g)
            {
                if (trim((string) $g) === $target) { $found = (string) $g; break; }
            }
            if ($found === null)
            {
                wp_send_json_error(['message' => __('This group does not exist in this project.', 'creation-reservoir')]);
            }
            $target_db = $found;
        }

        if (trim((string) $article->Groupe) === trim($target_db))
        {
            wp_send_json_success(['updated_rows' => 0]);   // déjà dans ce groupe
        }

        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET Groupe = %s WHERE hubspot_deal_id = %d AND (Id = %d OR IdArticleMaster = %d)",
            $target_db, $deal_id, $article_id, $article_id
        ));
        self::$logger->log_db_change('ajax_handler', $table, 'MOVE_GROUP', ['article_id' => $article_id, 'deal_id' => $deal_id, 'from' => $article->Groupe, 'to' => $target_db, 'result' => $updated], $user_id);

        if ($updated === false)
        {
            wp_send_json_error(['message' => __('The article could not be moved.', 'creation-reservoir')]);
        }
        wp_send_json_success(['updated_rows' => (int) $updated]);
    }

    public static function ispag_update_group_name_callback() {
        // Vérification du nonce pour la sécurité
        check_ajax_referer('ispag_ajax_nonce', 'security');

        // Un client, un ingénieur… ne renomme pas un groupe d'articles
        if (!ISPAG_Capabilities::is_ispag_user()) {
            wp_send_json_error(array('message' => __('Not authorized', 'creation-reservoir')), 403);
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'achats_details_commande'; // Ou 'wor9711_achats_details_commande' directement

        $deal_id   = isset($_POST['deal_id']) ? intval($_POST['deal_id']) : 0;
        $old_group = isset($_POST['old_group']) ? trim(sanitize_text_field($_POST['old_group'])) : '';
        $new_group = isset($_POST['new_group']) ? trim(sanitize_text_field($_POST['new_group'])) : '';

        if (!$deal_id || empty($old_group) || empty($new_group)) {
            wp_send_json_error(array('message' => 'Missing parameters.'));
        }

        // Exécution de la mise à jour pour toutes les lignes correspondant au deal_id et à l'ancien groupe
        $updated = $wpdb->update(
            $table_name,
            array('Groupe' => $new_group), // Données à modifier
            array(
                'hubspot_deal_id' => $deal_id,
                'Groupe'          => $old_group
            ), // Where
            array('%s'), // Format de la donnée mise à jour
            array('%d', '%s') // Format du Where
        );

        if ($updated === false) {
            wp_send_json_error(array('message' => 'Error while updating the database.'));
        }

        // 0 ligne modifiée = aucun article du groupe d'origine n'a été trouvé : ce n'est pas un succès
        if ((int) $updated === 0) {
            wp_send_json_error(array('message' => __('No article was found in this group, nothing was renamed.', 'creation-reservoir')));
        }

        wp_send_json_success(array('updated_rows' => $updated));
    }



    public static function inline_edit_field()
    {
        $user_id = get_current_user_id();
        self::$logger->log_user_action('ajax_handler', 'inline_edit_field_start', [], $user_id);

        $deal_id = intval($_POST['deal_id']);
        $field = sanitize_text_field($_POST['field']);
        // wp_unslash : WordPress ajoute des antislashs aux $_POST (d'eau -> d\'eau)
        $value = sanitize_text_field(wp_unslash($_POST['value']));
        $source = sanitize_text_field($_POST['source'] ?? 'delivery');

        self::$logger->log_user_action('ajax_handler', 'data_received', ['deal_id' => $deal_id, 'field' => $field, 'value' => $value, 'source' => $source], $user_id);

        if ($source === 'project' && !current_user_can('manage_order') && !ISPAG_Projet_Repository::is_user_project_owner($deal_id))
        {
            self::$logger->log('ajax_handler', 'ERROR: User not authorized for project source', $user_id);
            wp_send_json_error('Not authorized');
        }

        if ($source === 'delivery' && !ISPAG_Project_Details_Renderer::can_edit_delivery($deal_id))
        {
            self::$logger->log('ajax_handler', 'ERROR: User not authorized for delivery source', $user_id);
            wp_send_json_error('Not authorized');
        }

        if ($source === 'purchase' && !current_user_can('edit_supplier_order'))
        {
            self::$logger->log('ajax_handler', 'ERROR: User not authorized for purchase source', $user_id);
            wp_send_json_error('Not authorized');
        }

        global $wpdb;

        if ($source === 'project')
        {
            $allowed_fields = ['NumCommande', 'customer_order_id', 'Ingenieur', 'EnSoumission', 'ingenieur_projet', 'ingenieur_id', 'ObjetCommande', 'project_manager'];
            $table = $wpdb->prefix . 'achats_liste_commande';
        }
        elseif ($source === 'delivery')
        {
            $allowed_fields = ['City', 'AdresseDeLivraison', 'PersonneContact', 'num_tel_contact', 'DeliveryAdresse2', 'DeliveryAdresse3', 'NIP'];
            $table = $wpdb->prefix . 'achats_info_commande';
        }
        elseif ($source === 'purchase')
        {
            $allowed_fields = ['Fournisseur', 'RefCommande', 'ConfCmdFournisseur', 'TimestampDateCreation'];
            $table = $wpdb->prefix . 'achats_commande_liste_fournisseurs';
        }
        else
        {
            self::$logger->log('ajax_handler', 'ERROR: Unknown source - ' . $source, $user_id);
            wp_send_json_error(__('Unknown source', 'creation-reservoir'));
        }

        self::$logger->log_user_action('ajax_handler', 'table_and_fields_resolved', ['table' => $table, 'allowed_fields' => $allowed_fields], $user_id);

        if (!in_array($field, $allowed_fields))
        {
            self::$logger->log('ajax_handler', 'ERROR: Field not allowed - ' . $field, $user_id);
            wp_send_json_error(__('Field not allowed', 'creation-reservoir'));
        }

        // « Dossier suivi par » : réservé aux collaborateurs ISPAG, même si le compte externe est propriétaire du projet
        if ($field === 'project_manager' && !ISPAG_Capabilities::is_ispag_user($user_id))
        {
            self::$logger->log('ajax_handler', 'ERROR: project_manager can only be changed by ISPAG users', $user_id);
            wp_send_json_error(['message' => __('Not authorized', 'creation-reservoir')]);
        }

        if ($field == 'ingenieur_projet')
        {
            $field = 'ingenieur_id';
            $value = $wpdb->get_var($wpdb->prepare(
                "SELECT Id FROM {$wpdb->prefix}ispag_companies WHERE company_name = %s",
                $value
            ));
            self::$logger->log_db_change('ajax_handler', 'ispag_companies', 'RESOLVE_ID', ['field' => $field, 'value' => $value], $user_id);
        }


        $display_value = null;
        if ($field == 'ingenieur_id')
        {
            $table_name = ISPAG_Crm_Company_Constants::TABLE_NAME;
            $display_value = $wpdb->get_var($wpdb->prepare(
                "SELECT company_name FROM {$table_name} WHERE Id = %d",
                $value
            ));
            self::$logger->log_db_change('ajax_handler', $table_name, 'FETCH_COMPANY_NAME', ['company_id' => $value, 'display_value' => $display_value], $user_id);
        } elseif ($field == 'project_manager')
        {
            $user = get_userdata($value);
            $display_value = $user ? $user->display_name : '';

            self::$logger->log_db_change('ajax_handler', 'wp_users', 'FETCH_USER_DISPLAY_NAME', ['user_id' => $value, 'display_value' => $display_value], $user_id);
        }

        if ($source === 'project')
        {
            $updated = $wpdb->update($table, [$field => $value], ['hubspot_deal_id' => $deal_id]);
            self::$logger->log_db_change('ajax_handler', $table, 'UPDATE', ['field' => $field, 'value' => $value, 'hubspot_deal_id' => $deal_id, 'result' => $updated], $user_id);
        }
        elseif ($source === 'delivery')
        {
            $exists = $wpdb->get_var(
                $wpdb->prepare("SELECT COUNT(*) FROM $table WHERE hubspot_deal_id = %d", $deal_id)
            );
            if ($exists)
            {
                $updated = $wpdb->update($table, [$field => $value], ['hubspot_deal_id' => $deal_id]);
                self::$logger->log_db_change('ajax_handler', $table, 'UPDATE', ['field' => $field, 'value' => $value, 'hubspot_deal_id' => $deal_id, 'result' => $updated], $user_id);
            }
            else
            {
                $updated = $wpdb->insert($table, [
                    'hubspot_deal_id' => $deal_id,
                    $field => $value
                ]);
                self::$logger->log_db_change('ajax_handler', $table, 'INSERT', ['hubspot_deal_id' => $deal_id, 'field' => $field, 'value' => $value, 'result' => $updated], $user_id);
            }
        }
        elseif ($source === 'purchase')
        {
            self::$logger->log_user_action('ajax_handler', 'purchase_filter_applied', ['deal_id' => $deal_id, 'field' => $field, 'value' => $value], $user_id);
            $updated = apply_filters('ispag_inline_edit_purchase', false, [
                'deal_id' => $deal_id,
                'field' => $field,
                'value' => $value,
            ]);
            self::$logger->log_user_action('ajax_handler', 'purchase_filter_result', ['result' => $updated], $user_id);
        }

        if ($updated !== false)
        {
            self::$logger->log_user_action('ajax_handler', 'inline_edit_success', ['display_value' => $display_value, 'value' => $value], $user_id);
            wp_send_json_success([
                'message' => __('Updated', 'creation-reservoir'),
                'display_value' => $display_value ?? $value
            ]);
        }
        else
        {
            self::$logger->log('ajax_handler', 'ERROR: Update failed', $user_id);
            wp_send_json_error(__('Error while saving', 'creation-reservoir'));
        }
    }

    /** Ajoute N jours ouvrés (lundi-vendredi) à un timestamp, dans le fuseau du site ; l'heure du jour est conservée. */
    public static function add_working_days_ts(int $timestamp, int $days): int
    {
        if ($days <= 0) return $timestamp;
        $d = (new DateTimeImmutable('@' . $timestamp))->setTimezone(wp_timezone());
        return ISPAG_Plan_Reminders::add_working_days($d, $days)->getTimestamp();
    }

    public static function update_delivery_date_from_purchase($null, $purchase_id, $purchase_article_ids, $timestamp)
    {
        $user_id = get_current_user_id();
        self::$logger->log_user_action('ajax_handler', 'update_delivery_date_from_purchase_start', ['purchase_id' => $purchase_id, 'timestamp' => $timestamp], $user_id);

        global $wpdb;

        $poid = isset($purchase_id) ? intval($purchase_id) : 0;
        if (!$poid)
        {
            self::$logger->log('ajax_handler', 'ERROR: Missing purchase_id', $user_id);
            return;
        }

        $supplier_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT IdFournisseur FROM {$wpdb->prefix}achats_commande_liste_fournisseurs WHERE Id = %d",
                $poid
            )
        );

        self::$logger->log_db_change('ajax_handler', 'achats_commande_liste_fournisseurs', 'FETCH_SUPPLIER_ID', ['purchase_id' => $poid, 'supplier_id' => $supplier_id], $user_id);

        if (!$supplier_id)
        {
            self::$logger->log('ajax_handler', 'ERROR: No supplier found for purchase ' . $poid, $user_id);
            return;
        }

        $delivery_days = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT meta_value FROM {$wpdb->prefix}ispag_companies_meta WHERE company_id = %d AND meta_key = 'ispag_supplier_transport_time' ORDER BY meta_id DESC LIMIT 1",
                $supplier_id
            )
        );

        self::$logger->log_db_change('ajax_handler', 'ispag_companies', 'FETCH_DELIVERY_DAYS', ['supplier_id' => $supplier_id, 'delivery_days' => $delivery_days], $user_id);

        if ($delivery_days === null)
        {
            self::$logger->log('ajax_handler', 'ERROR: No delivery days found for supplier ' . $supplier_id, $user_id);
            return;
        }

        // La durée de transport du fournisseur est en jours ouvrés (sans samedi ni dimanche) à partir du départ usine
        $new_delivery_timestamp = self::add_working_days_ts((int) $timestamp, (int) $delivery_days);
        self::$logger->log_user_action('ajax_handler', 'delivery_date_calculated', ['timestamp' => $timestamp, 'delivery_days' => $delivery_days, 'new_delivery_timestamp' => $new_delivery_timestamp], $user_id);

        foreach ($purchase_article_ids as $purchase_article_id)
        {
            $commande_client_id = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT IdCommandeClient FROM {$wpdb->prefix}achats_articles_cmd_fournisseurs WHERE id = %d",
                    $purchase_article_id
                )
            );

            self::$logger->log_db_change('ajax_handler', 'achats_articles_cmd_fournisseurs', 'FETCH_COMMAND_CLIENT_ID', ['purchase_article_id' => $purchase_article_id, 'commande_client_id' => $commande_client_id], $user_id);

            if ($commande_client_id)
            {
                $result = $wpdb->update(
                    "{$wpdb->prefix}achats_details_commande",
                    [
                        'TimestampDateDeLivraison' => $timestamp,
                        'TimestampDateDeLivraisonFin' => $new_delivery_timestamp
                    ],
                    ['Id' => $commande_client_id],
                    ['%d', '%d'],
                    ['%d']
                );
                self::$logger->log_db_change('ajax_handler', 'achats_details_commande', 'UPDATE_DELIVERY_DATES', ['commande_client_id' => $commande_client_id, 'TimestampDateDeLivraison' => $timestamp, 'TimestampDateDeLivraisonFin' => $new_delivery_timestamp, 'result' => $result], $user_id);
            }
        }
    }

    public static function load_article_modal()
    {
        $user_id = get_current_user_id();
        $id = intval($_POST['article_id']);
        $source = sanitize_text_field($_POST['source'] ?? 'project');

        self::$logger->log_user_action('ajax_handler', 'load_article_modal_start', ['article_id' => $id, 'source' => $source], $user_id);

        if ($source === 'purchase')
        {
            // Même rendu que pour un projet ({header, body}) : données normalisées fournies par le plugin Achats
            $data = apply_filters('ispag_purchase_article_view_data', null, $id);
            if (!$data) {
                wp_send_json_error(array('message' => __('Article not found', 'creation-reservoir')));
            }
            self::$logger->log_user_action('ajax_handler', 'purchase_article_modal_rendered', ['article_id' => $id], $user_id);
            wp_send_json_success(array(
                'header' => ISPAG_Article_View::header($data),
                'body' => ISPAG_Article_View::body($data),
                'btn' => !empty($data['frame']) ? ISPAG_Article_View::footer($data) : '',
            ));
        }
        else
        {
            $article = apply_filters('ispag_get_article_by_id', null, $id);

            if (!$article)
            {
                self::$logger->log('ajax_handler', 'ERROR: Article not found - ' . $id, $user_id);
                wp_send_json_error(array('message' => __('Article not found', 'creation-reservoir') ));
            }

            self::$logger->log_db_change('ajax_handler', 'articles', 'FETCH_ARTICLE', ['article_id' => $id], $user_id);

            $view_data   = ISPAG_Article_View::from_project($article) + ['frame' => ISPAG_Article_View::wants_frame()];
            $body_html   = ISPAG_Article_View::body($view_data);
            $header_html = ISPAG_Article_View::header($view_data);

            self::$logger->log_user_action('ajax_handler', 'modal_content_generated', ['article_id' => $id], $user_id);

            wp_send_json_success(array(
                'header' => $header_html,
                'body' => $body_html,
                'btn' => $view_data['frame'] ? ISPAG_Article_View::footer($view_data) : '',
            ));
        }
    }

    public static function load_article_edit_modal()
    {
        $user_id = get_current_user_id();
        $id = intval($_POST['article_id']);
        $source = sanitize_text_field($_POST['source'] ?? 'project');
        $deal_id = intval($_POST['deal_id']) ?? null;

        self::$logger->log_user_action('ajax_handler', 'load_article_edit_modal_start', ['article_id' => $id, 'source' => $source], $user_id);

        ob_start();
            ?>
            <div class="ispag-modal-actions" style="margin-top: 30px; padding-bottom: 20px;">
            <button type="submit" class="ispag-btn ispag-btn-red-outlined" form="ispag-edit-article-form">
                <span class="dashicons dashicons-media-archive"></span> <?= __('Save', 'creation-reservoir') ?>
            </button>
            <button type="button" class="ispag-btn ispag-btn-secondary-outlined ispag-btn-cancel" >
                <?= __('Cancel', 'creation-reservoir') ?>
            </button>
            <span class="ispag-modal-hint"><?= __('Ctrl + Enter to save', 'creation-reservoir') ?></span>
        </div>
        <?php
        $btn_html = ob_get_clean();

        if ($source === 'purchase')
        {
            ob_start();
            
            apply_filters('ispag_render_purchase_article_modal_form', '', $id);
            $body_html = ob_get_clean(); 

            self::$logger->log_user_action('ajax_handler', 'purchase_article_edit_modal_rendered', ['article_id' => $id], $user_id);

            // Trame commune : en-tête de la fiche, avec les chiffres qui suivent la saisie (données absentes si ISPAG Achats n'est pas à jour)
            $view = ISPAG_Article_View::wants_frame() ? apply_filters('ispag_purchase_article_view_data', null, $id) : null;
            wp_send_json_success(array(
                'header' => !empty($view['frame'])
                    ? ISPAG_Article_View::header(array_merge($view, ['unit_net' => null, 'live' => true]))
                    : '<h2>' . esc_html__('Edit purchase article', 'creation-reservoir') . '</h2>',
                'body' => $body_html,
                'btn' => $btn_html,
            ));
        }
        else
        {
            $t0 = microtime(true);
            $repo = new ISPAG_Article_Repository();
            $article = apply_filters('ispag_get_article_by_id', null, $id, true);   // version allégée : la fenêtre d'édition n'utilise pas le plan, les documents ni le prix net
            self::$logger->timing('ajax_handler', 'load_article_edit_modal: article ' . $id, $t0, $user_id);

            if (!$article)
            {
                self::$logger->log('ajax_handler', 'ERROR: Article not found - ' . $id, $user_id);
                wp_send_json_error(array('message' => __('Article not found', 'creation-reservoir')));
            }

            self::$logger->log_db_change('ajax_handler', 'articles', 'FETCH_ARTICLE', ['article_id' => $id], $user_id);

            $groupes = $repo->get_groupes_by_deal($article->hubspot_deal_id);
            $standard_titles = $repo->get_standard_titles_by_type($article->Type, (int) ($article->IdArticleStandard ?? 0)); // l'article déjà choisi reste dans la liste même désactivé
            self::$logger->timing('ajax_handler', 'load_article_edit_modal: groups and standard titles', $t0, $user_id);

            self::$logger->log_user_action('ajax_handler', 'article_data_fetched', ['article_id' => $id, 'groupes_count' => count($groupes), 'standard_titles_count' => count($standard_titles)], $user_id);

            ob_start();
            // include plugin_dir_path(__FILE__) . 'templates/modal-display-article-form-header.php';
            echo ISPAG_Article_View::wants_frame() ? ISPAG_Article_View::edit_header($article) : esc_html(stripslashes($article->Article));
            $header_html = ob_get_clean();

            

            ob_start();
            self::render_article_modal_form($deal_id, 'project', $article, $groupes, $standard_titles);
            $body_html = ob_get_clean();

            self::$logger->log_user_action('ajax_handler', 'modal_edit_content_generated', ['article_id' => $id], $user_id);
            self::$logger->timing('ajax_handler', 'load_article_edit_modal: total (form rendered)', $t0, $user_id);

            wp_send_json_success(array(
                'header' => $header_html,
                'body' => $body_html,
                'btn' => $btn_html,
            ));
        }
    }

    /**
     * Ajout d'un article à un projet : il faut le droit create_articles (ISPAG Settings → Rights). Un gestionnaire (manage_order)
     * peut alors toujours en ajouter ; les autres (client, ingénieur…) seulement tant que le projet est encore une offre
     * (isQotation = 1). Une fois en commande (isQotation vide), le contenu est figé pour eux.
     */
    public static function can_add_article($deal_id)
    {
        if (!current_user_can('create_articles')) return false;
        if (current_user_can('manage_order')) return true;
        global $wpdb;
        $is_qotation = $wpdb->get_var($wpdb->prepare(
            "SELECT isQotation FROM {$wpdb->prefix}achats_liste_commande WHERE hubspot_deal_id = %d LIMIT 1",
            (int) $deal_id
        ));
        return (int) $is_qotation === 1;
    }

    /** Pourquoi l'ajout est refusé : droit manquant, ou projet déjà en commande. */
    private static function add_refused_message()
    {
        return current_user_can('create_articles')
            ? 'The project is now an order: articles can no longer be added.'
            : __('You do not have the necessary rights for this action.', 'creation-reservoir');
    }

    /** Fenêtre « Nouvel article » : commune aux projets (create_articles) et aux achats (manage_order). */
    private static function can_open_new_article_window()
    {
        return current_user_can('create_articles') || current_user_can('manage_order');
    }

    public static function load_article_create_modal() 
    {
        if (!self::can_open_new_article_window())
        {
            wp_send_json_error(['message' => 'Access denied.'], 403);
        }

        $user_id = get_current_user_id();
        $type_id = intval($_POST['type_id']);
        $deal_id = intval($_POST['deal_id']);
        $achat_id = intval($_POST['poid']);
        $source = sanitize_text_field($_POST['source'] ?? 'project');

        if ($type_id && !ISPAG_Reference_Tables::type_selectable($type_id))
        {
            wp_send_json_error(['message' => 'This article type is not available.'], 403);
        }

        if ($source !== 'purchase' && $deal_id && !self::can_add_article($deal_id))
        {
            wp_send_json_error(['message' => self::add_refused_message()], 403);
        }

        self::$logger->log_user_action('ajax_handler', 'load_article_create_modal_start', ['type_id' => $type_id, 'deal_id' => $deal_id, 'achat_id' => $achat_id, 'source' => $source], $user_id);

        if (!$type_id || (!$deal_id && !$achat_id))
        {
            self::$logger->log('ajax_handler', 'ERROR: Missing parameters (type_id, deal_id, or achat_id)', $user_id);
            echo '<p>' . __('Missing parameters.', 'creation-reservoir') . '</p>';
            wp_die();
        }

        $repo = new ISPAG_Article_Repository();
        $standard_titles = $repo->get_standard_titles_by_type($type_id);
        self::$logger->log_db_change('ajax_handler', 'articles', 'FETCH_STANDARD_TITLES', ['type_id' => $type_id, 'count' => count($standard_titles)], $user_id);

        // Définition du Header et des Boutons (personnalisables selon vos besoins)
        $header_html = __('New article', 'creation-reservoir');
                       
                        
        ob_start();
            ?>
            <div class="ispag-modal-actions" style="margin-top: 30px; padding-bottom: 20px;">
            <button type="submit" class="ispag-btn ispag-btn-red-outlined" form="ispag-edit-article-form">
                <span class="dashicons dashicons-media-archive"></span> <?= __('Save', 'creation-reservoir') ?>
            </button>
            <button type="button" class="ispag-btn ispag-btn-secondary-outlined ispag-btn-cancel" >
                <?= __('Cancel', 'creation-reservoir') ?>
            </button>
        </div>
        <?php
        $buttons_html = ob_get_clean();
        // Capture du contenu du formulaire (Body)
        ob_start();

        if ($source === 'purchase')
        {
            $article = (object) [
                'Id' => 0,
                'IdArticleStandard' => 0,
                'RefSurMesure' => '',
                'DescSurMesure' => '',
                'TimestampDateLivraisonConfirme' => 0,
                'Qty' => 1,
                'UnitPrice' => '',
                'discount' => 0,
                'Type' => '',
            ];

            apply_filters('ispag_render_purchase_article_modal_form', '', null, $article, $standard_titles);
            self::$logger->log_user_action('ajax_handler', 'purchase_article_create_modal_rendered', [], $user_id);
            
        }
        else
        {
            $article = (object) [
                'Id' => 0,
                'Article' => '',
                'Description' => '',
                'Type' => $type_id,
                'fournisseur_nom' => '',
                'TimestampDateDeLivraisonFin' => null,
                'TimestampDateDeLivraison' => null,
                'Groupe' => '',
                'IdArticleMaster' => 0,
                'Qty' => 1,
                'sales_price' => '',
                'discount' => 0,
                'DemandeAchatOk' => false,
                'DrawingApproved' => false,
                'Livre' => false,
                'invoiced' => false,
            ];

            $article->master_articles = $repo->get_article_and_group($deal_id);
            self::$logger->log_db_change('ajax_handler', 'articles', 'FETCH_MASTER_ARTICLES', ['deal_id' => $deal_id, 'count' => count($article->master_articles)], $user_id);

            $groupes = $repo->get_groupes_by_deal($deal_id);
            self::$logger->log_db_change('ajax_handler', 'articles', 'FETCH_GROUPES', ['deal_id' => $deal_id, 'count' => count($groupes)], $user_id);

            // Trame commune, sauf pour un réservoir : l'assistant par étapes garde sa disposition
            if (ISPAG_Article_View::wants_frame() && $type_id !== 1) $header_html = ISPAG_Article_View::edit_header($article, true);
            self::render_article_modal_form($deal_id, 'project', $article, $groupes, $standard_titles, true);
            self::$logger->log_user_action('ajax_handler', 'article_create_modal_rendered', [], $user_id);

            
        }

        $body_html = ob_get_clean();

        // Envoi de la réponse JSON structurée
        wp_send_json_success([
            'header'  => $header_html,
            'body'    => $body_html,
            'buttons' => $buttons_html
        ]);
    }

    /**
     * Étape intermédiaire après le choix d'un type d'article (projet / offre) : un cadre « Article standard »
     * (cartes nom + prix) et un cadre « Configuration manuelle ». Renvoie count = 0 quand l'étape ne s'applique pas
     * (réservoirs sur mesure, page des achats, type sans article standard actif) : le parcours habituel continue alors.
     */
    public static function standard_picker()
    {
        if (!self::can_open_new_article_window())
        {
            wp_send_json_error(['message' => 'Access denied.'], 403);
        }

        $type_id = intval($_POST['type_id'] ?? 0);
        $label   = sanitize_text_field(wp_unslash($_POST['type_label'] ?? ''));
        $source  = sanitize_text_field($_POST['source'] ?? 'project');

        // Types avec leur propre page de configuration : jamais d'étape intermédiaire (voir modal-display-article-form.php)
        //  1 = réservoirs sur mesure (configurateur) ; 5 = échangeurs à plaques (puissance, températures)
        if (!$type_id || in_array($type_id, [1, 5], true) || $source !== 'project' || !ISPAG_Reference_Tables::type_selectable($type_id))
        {
            wp_send_json_success(['count' => 0]);
        }

        $repo   = new ISPAG_Article_Repository();
        $std    = $repo->get_standard_titles_by_type($type_id);
        $titles = $std['titles'] ?? [];
        if (!$titles)
        {
            wp_send_json_success(['count' => 0]);
        }

        // Le prix de vente n'est montré qu'avec le droit manage_order et celui de voir les prix (comme le champ prix du formulaire)
        $show_price = current_user_can('manage_order') && ISPAG_Capabilities::can_view_catalogue_prices();
        $prices     = $show_price ? $repo->get_current_sales_prices(array_column($titles, 'id')) : [];
        // Monnaie du site (réglage wpcb_currency, comme les totaux de la page projet) : jamais écrite en dur
        $currency   = trim((string) get_option('wpcb_currency'));

        // Photos des articles standard (id média) : montrées dans les cartes de ceux qui en ont une
        global $wpdb;
        $ids    = array_map('intval', array_column($titles, 'id'));
        $images = [];
        if ($ids) {
            $rows = $wpdb->get_results("SELECT Id, image FROM {$wpdb->prefix}achats_articles WHERE Id IN (" . implode(',', $ids) . ") AND image > 0");
            foreach ((array) $rows as $r) {
                $url = wp_get_attachment_image_url((int) $r->image, 'thumbnail');
                if ($url) $images[(int) $r->Id] = $url;
            }
        }

        // Sans photo : même cadre avec l'image du type, sinon l'icône neutre, pour que toutes les cartes aient la même hauteur
        $type_img = ISPAG_Article_Repository::type_image($type_id);
        $no_photo = $type_img !== ''
            ? '<img src="' . esc_url($type_img) . '" alt="" class="ispag-picker-card-noimg" style="max-height:32px;width:auto;height:auto;">'
            : '<span class="dashicons dashicons-format-image ispag-picker-card-noimg"></span>';

        ob_start();
        ?>
        <div class="ispag-picker">
            <button type="button" class="ispag-picker-back">&lsaquo; <?= esc_html__('Back', 'creation-reservoir') ?></button>
            <p class="ispag-picker-title"><?= esc_html(sprintf(__('%s: choose how to add the article', 'creation-reservoir'), $label)) ?></p>
            <div class="ispag-picker-frames">
                <section class="ispag-picker-frame ispag-picker-frame--standard">
                    <h3><?= esc_html__('Standard article', 'creation-reservoir') ?></h3>
                    <p class="ispag-picker-hint"><?= esc_html__('Title, description, price and supplier are filled in from the catalogue.', 'creation-reservoir') ?></p>
                    <input type="search" class="ispag-picker-search" autocomplete="off" placeholder="<?= esc_attr__('Search a standard article…', 'creation-reservoir') ?>">
                    <div class="ispag-picker-cards">
                        <?php foreach ($titles as $t):
                            $price = $prices[(int) $t['id']] ?? 0;
                            $price_txt = $price > 0 ? number_format($price, 2, '.', "'") . ($currency !== '' ? ' ' . $currency : '') : '-';
                            ?>
                            <button type="button" class="ispag-picker-card" data-id="<?= esc_attr($t['id']) ?>" data-title="<?= esc_attr($t['title']) ?>" data-search="<?= esc_attr(strtolower(remove_accents($t['title']))) ?>">
                                <span class="ispag-picker-card-img" style="height:48px;max-height:48px;overflow:hidden;"><?php if (!empty($images[(int) $t['id']])): ?><img src="<?= esc_url($images[(int) $t['id']]) ?>" alt="" loading="lazy" style="max-height:44px;max-width:100%;width:auto;height:auto;" onerror="this.outerHTML=<?= esc_attr(wp_json_encode($no_photo)) ?>"><?php else: echo $no_photo; endif; ?></span>
                                <span class="ispag-picker-card-title"><?= esc_html($t['title']) ?></span>
                                <?php if ($show_price): ?><span class="ispag-picker-card-price"><?= esc_html($price_txt) ?></span><?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <p class="ispag-picker-empty" hidden><?= esc_html__('No standard article matches your search.', 'creation-reservoir') ?></p>
                </section>
                <section class="ispag-picker-frame ispag-picker-frame--manual">
                    <h3><?= esc_html__('Manual configuration', 'creation-reservoir') ?></h3>
                    <p class="ispag-picker-hint"><?= esc_html__('Fill in the article yourself: title, description, price and supplier.', 'creation-reservoir') ?></p>
                    <button type="button" class="ispag-picker-manual ispag-btn ispag-btn-secondary-outlined"><?= esc_html__('Configure manually', 'creation-reservoir') ?></button>
                </section>
            </div>
        </div>
        <?php
        wp_send_json_success(['count' => count($titles), 'html' => ob_get_clean()]);
    }

    public static function get_standard_article_info()
    {
        $user_id = get_current_user_id();
        $title_id = sanitize_text_field($_POST['id']);
        $type = intval($_POST['type']);

        self::$logger->log_user_action('ajax_handler', 'get_standard_article_info_start', ['title_id' => $title_id, 'type' => $type], $user_id);

        if (empty($title_id) || !$type)
        {
            self::$logger->log('ajax_handler', 'ERROR: Invalid parameters (title_id or type)', $user_id);
            wp_send_json_error(['message' => 'Invalid parameters.']);
        }

        $repo = new ISPAG_Article_Repository();
        $article = $repo->get_standard_article_by_title($title_id, $type);
        // Prix de vente : seulement avec le droit de le voir. Fournisseurs : gestion de projets, prix ou achats, pas pour un client qui ajoute un article
        if (is_object($article) && !ISPAG_Capabilities::can_view_catalogue_prices())
        {
            $article->sales_price = null;
        }
        if (is_object($article) && !current_user_can('manage_order') && !current_user_can('display_sales_prices') && !current_user_can('edit_supplier_order'))
        {
            $article->sales_price = null;
            $article->suppliers = [];
        }
        self::$logger->log_db_change('ajax_handler', 'articles', 'FETCH_STANDARD_ARTICLE', ['title_id' => $title_id, 'type' => $type, 'article' => $article], $user_id);

        wp_send_json_success([
            'title' => $title_id,
            'type' => $type,
            'article' => $article,
        ]);
    }

    public static function handle_save_article_from_pdf($html, $article_id, $post_data)
    {
        $user_id = get_current_user_id();
        self::$logger->log_user_action('ajax_handler', 'handle_save_article_from_pdf_start', ['article_id' => $article_id, 'post_data' => $post_data], $user_id);
        // Création depuis l'analyse d'un document : un fournisseur introuvable ne doit pas faire perdre l'article (créé sans fournisseur)
        $post_data['lenient_supplier'] = true;
        return self::handle_saved_article($article_id, $post_data);
    }

    /** Livraison (ou fin d'intervention) avant le départ usine (ou début d'intervention) : incohérent. Le même jour est accepté. */
    public static function dates_conflict($depart, $eta): bool
    {
        $depart = (int) $depart; $eta = (int) $eta;
        return $depart > 0 && $eta > 0 && $eta < $depart;
    }

    public static function dates_conflict_message(): string
    {
        return __('The delivery date cannot be before the factory departure date.', 'creation-reservoir');
    }

    public static function handle_saved_article($article_id, $post_data)
    {
        $user_id = get_current_user_id();
        self::$logger->log_user_action('ajax_handler', 'handle_saved_article_start', ['article_id' => $article_id, 'post_data' => $post_data], $user_id);

        global $wpdb;

        $supplier_name = sanitize_text_field($post_data['supplier'] ?? '');
        $supplier_id = null;
        $deal_id = intval($post_data['deal_id'] ?? 0);

        if (!empty($supplier_name))
        {
            $supplier_id = $wpdb->get_var($wpdb->prepare(
                "SELECT Id FROM {$wpdb->prefix}ispag_companies WHERE company_name = %s",
                $supplier_name
            ));

            // Nom légèrement différent en base (casse, forme juridique GmbH/SA/AG…) : on cherche le fournisseur le plus proche
            if (!$supplier_id)
            {
                // Comparaison sans forme juridique, espaces, tirets ni point ("Diem-Werke GmbH" ↔ "Diemwerke")
                $legal = '/\b(gmbh|s\.?a\.?|sarl|s\.?r\.?l\.?|s\.?p\.?a\.?|s\.?a\.?s\.?|ag|ltd|llc|inc|bv|nv|kg|oy|ab|co|group|groupe)\b\.?/i';
                $core = strtolower(preg_replace('/[^a-z0-9]/i', '', preg_replace($legal, '', $supplier_name)));
                if ($core !== '')
                {
                    $supplier_id = $wpdb->get_var($wpdb->prepare(
                        "SELECT Id FROM {$wpdb->prefix}ispag_companies
                         WHERE LOWER(REPLACE(REPLACE(REPLACE(company_name, '-', ''), ' ', ''), '.', '')) LIKE %s
                         ORDER BY (isSupplier = 1) DESC, CHAR_LENGTH(company_name) ASC LIMIT 1",
                        '%' . $wpdb->esc_like($core) . '%'
                    ));
                }
            }
            self::$logger->log_db_change('ajax_handler', 'ispag_companies', 'FETCH_SUPPLIER_ID', ['supplier_name' => $supplier_name, 'supplier_id' => $supplier_id], $user_id);

            // Dernier essai : le premier mot du nom (« CIPRIANI PHE Srl » ↔ « Cipriani »), s'il est assez long pour être distinctif
            if (!$supplier_id)
            {
                $first_word = strtolower(preg_replace('/[^a-z0-9]/i', '', strtok(trim(preg_replace('/[-_.]+/', ' ', $supplier_name)), ' ')));
                if (strlen($first_word) >= 5)
                {
                    $supplier_id = $wpdb->get_var($wpdb->prepare(
                        "SELECT Id FROM {$wpdb->prefix}ispag_companies
                         WHERE LOWER(REPLACE(REPLACE(REPLACE(company_name, '-', ''), ' ', ''), '.', '')) LIKE %s
                         ORDER BY (isSupplier = 1) DESC, CHAR_LENGTH(company_name) ASC LIMIT 1",
                        $wpdb->esc_like($first_word) . '%'
                    ));
                }
            }

            if (!$supplier_id)
            {
                self::$logger->log('ajax_handler', 'ERROR: Supplier not found - ' . $supplier_name, $user_id);
                if (empty($post_data['lenient_supplier']))
                {
                    return ['success' => false, 'id' => null, 'message' => 'Fournisseur introuvable : ' . $supplier_name];
                }
                // Analyse de document : l'article est créé sans fournisseur (à renseigner ensuite), la raison reste dans le journal
                $supplier_id = null;
            }
        }

        $data = [
            'Article' => sanitize_text_field($post_data['article_title'] ?? ''),
            'Description' => wp_kses_post($post_data['description'] ?? ''),
            'sales_price' => floatval($post_data['sales_price'] ?? 0),
            // Un sous-article (rattaché à un article principal) ne reçoit jamais de rabais
            'discount' => intval($post_data['master_article'] ?? 0) > 0 ? 0 : floatval($post_data['discount'] ?? 0),
            'Qty' => intval($post_data['qty'] ?? 1),
            'IdArticleStandard' => intval($post_data['IdArticleStandard'] ?? 0),
            'Groupe' => sanitize_text_field($post_data['group'] ?? ' '),
            'IdArticleMaster' => intval($post_data['master_article'] ?? 0),
            'TimestampDateDeLivraisonFin' => !empty($post_data['date_eta']) ? strtotime($post_data['date_eta']) : null,
            'TimestampDateDeLivraison' => !empty($post_data['date_depart']) ? strtotime($post_data['date_depart']) : null,
            'DemandeAchatOk' => isset($post_data['DemandeAchatOk']) ? 1 : null,
            'DrawingApproved' => isset($post_data['DrawingApproved']) ? 1 : null,
            'Livre' => isset($post_data['Livre']) ? 1 : null,
            'invoiced' => isset($post_data['invoiced']) ? time() : null,
            'is_manual_price' => isset($_POST['is_manual_price']) ? 1 : 0,
        ];
        // Hors équipe qui voit les prix (ingénieur, revendeur…) : la fenêtre n'a pas de champs de prix. Une modification ne doit donc
        // pas remettre le prix, le rabais et le « prix manuel » à zéro (le prix revendeur inscrit serait effacé à l'enregistrement).
        if ($article_id && (!current_user_can('display_sales_prices') || ISPAG_Capabilities::edits_own_articles_only()))
        {
            unset($data['sales_price'], $data['discount'], $data['is_manual_price']);
        }
        // Contrôle : la date de livraison ne peut pas précéder le départ usine
        if (self::dates_conflict($data['TimestampDateDeLivraison'], $data['TimestampDateDeLivraisonFin']))
        {
            self::$logger->log('ajax_handler', 'ERROR: delivery date before factory departure (article ' . (int) $article_id . ')', $user_id);
            return ['success' => false, 'id' => null, 'message' => self::dates_conflict_message()];
        }

        // « Variante » : seulement quand le formulaire de la fenêtre l'envoie (les autres appels — analyse de document, duplication — ne doivent pas la réinitialiser)
        if (isset($post_data['has_variant_field']) && ISPAG_Article_Repository::has_variant_column())
        {
            $data['is_variant'] = isset($post_data['is_variant']) ? 1 : 0;
        }

        // « Formule coût complet » : seulement quand le formulaire l'envoie (administrateurs, article principal)
        if (isset($post_data['has_full_cost_field']) && class_exists('ISPAG_Full_Cost_Pricing') && ISPAG_Full_Cost_Pricing::can_preview() && ISPAG_Full_Cost_Pricing::has_column())
        {
            $data['use_full_cost'] = isset($post_data['use_full_cost']) ? 1 : 0;
        }

        self::$logger->log_user_action('ajax_handler', 'article_data_prepared', ['data' => $data], $user_id);

        // Aucun fournisseur saisi mais article standard connu : premier fournisseur qui vend cet article
        if (empty($supplier_id) && !$article_id && !empty($data['IdArticleStandard']))
        {
            $first = (int) apply_filters('ispag_first_supplier_for_article', 0, $data['IdArticleStandard']);
            if ($first > 0) $supplier_id = $first;
        }

        // Fournisseur transmis par son Id (par exemple le fournisseur par défaut des échangeurs, réglé dans Purchase settings)
        if (empty($supplier_id) && !empty($post_data['supplier_id']))
        {
            $supplier_id = (int) $post_data['supplier_id'];
        }

        // Création sans fournisseur : fournisseur par défaut du type d'article (Purchase settings / Reference tables)
        if (empty($supplier_id) && !$article_id)
        {
            $type_for_default = intval($post_data['type'] ?? 0);
            if ($type_for_default > 0)
            {
                $default_for_type = (int) apply_filters('ispag_default_supplier_for_type', 0, $type_for_default);
                if ($default_for_type > 0) $supplier_id = $default_for_type;
            }
        }

        // Revendeur, toujours sans fournisseur : TML (décision du 16.12.2026), sinon aucun prix ne se calcule
        if (empty($supplier_id) && !$article_id && class_exists('ISPAG_Reseller_Pricing') && ISPAG_Reseller_Pricing::is_reseller())
        {
            $fallback = (int) apply_filters('ispag_reseller_fallback_supplier', 0);
            if ($fallback > 0) $supplier_id = $fallback;
        }

        if ($supplier_id !== null)
        {
            $data['IdFournisseur'] = $supplier_id;
        }

        if (!$article_id)
        {
            self::$logger->log_user_action('ajax_handler', 'creating_new_article', [], $user_id);

            $type = intval($post_data['type'] ?? 0);
            $deal_id = intval($post_data['deal_id'] ?? 0);

            if (!$type || !$deal_id)
            {
                self::$logger->log('ajax_handler', 'ERROR: Missing type or deal_id', $user_id);
                return ['success' => false, 'id' => null, 'message' => 'Type ou deal_id manquant'];
            }

            $data['Type'] = $type;
            $data['hubspot_deal_id'] = $deal_id;
            if (ISPAG_Article_Repository::has_author_column()) $data['created_by'] = $user_id;   // auteur : un client ne modifie que ses articles

            self::$logger->log_user_action('ajax_handler', 'article_data_with_type_and_deal', ['type' => $type, 'deal_id' => $deal_id], $user_id);

            $inserted = $wpdb->insert($wpdb->prefix . 'achats_details_commande', $data);
            self::$logger->log_db_change('ajax_handler', 'achats_details_commande', 'INSERT', ['data' => $data, 'result' => $inserted], $user_id);

            if ($inserted)
            {


                
                self::$logger->log_user_action('ajax_handler', 'article_created_successfully', ['insert_id' => $wpdb->insert_id], $user_id);
                return ['success' => true, 'id' => $wpdb->insert_id];
            }
            else
            {
                self::$logger->log('ajax_handler', 'ERROR: Insert failed', $user_id);
                return ['success' => false, 'id' => null, 'message' => 'Error lors de la création'];
            }
        }

        //Si l'article est enregistré, on peut mettre à jour les données de soudure si disponible
        
        // Largeur de porte et hauteur de pièce : propres à la cuve (et non plus au projet)
        if (class_exists('ISPAG_Tank_Welding_Site_Sheet') && (isset($post_data['room_height']) || isset($post_data['door_width']))) {
            ISPAG_Tank_Welding_Site_Sheet::save_tank_site_values($article_id, $post_data['door_width'] ?? null, $post_data['room_height'] ?? null);
        }

        $updated = $wpdb->update($wpdb->prefix . 'achats_details_commande', $data, ['Id' => $article_id]);
        self::$logger->log_db_change('ajax_handler', 'achats_details_commande', 'UPDATE', ['article_id' => $article_id, 'data' => $data, 'result' => $updated], $user_id);

        return [
            'success' => ($updated !== false),
            'id' => $article_id
        ];
    }

    public static function save_article()
    {
        $user_id = get_current_user_id();
        $t0 = microtime(true);
        self::$logger->log_user_action('ajax_handler', 'save_article_start', [], $user_id);

        global $wpdb;

        $id = isset($_POST['article_id']) ? intval($_POST['article_id']) : 0;

        if (!$id && !empty($_POST['deal_id']) && !self::can_add_article(intval($_POST['deal_id'])))
        {
            self::$logger->log('ajax_handler', 'ERROR: article creation refused (no right, or project is an order) deal ' . intval($_POST['deal_id']), $user_id);
            wp_send_json_error(['message' => self::add_refused_message()], 403);
        }

        // Compte limité à ses articles (client) : prix, rabais, fournisseur et suivi ne sont pas dans sa fenêtre ; envoyés quand même, ils sont ignorés
        if (ISPAG_Capabilities::edits_own_articles_only())
        {
            foreach (['sales_price', 'discount', 'is_manual_price', 'supplier', 'supplier_id', 'DemandeAchatOk', 'DrawingApproved', 'Livre', 'invoiced', 'has_variant_field', 'has_full_cost_field'] as $field)
            {
                unset($_POST[$field]);
            }
        }

        if (!empty($_POST['deal_id']) && intval($_POST['deal_id']) > 0)
        {
            // Nouvel article principal : il reprend le rabais du projet s'il n'en a pas reçu (champ vide ou à 0)
            if (!$id && empty($_POST['master_article']) && (!isset($_POST['discount']) || (float) str_replace(',', '.', (string) $_POST['discount']) == 0.0))
            {
                $project_discount = (float) apply_filters('ispag_get_project_discount', null, intval($_POST['deal_id']));
                if ($project_discount > 0) $_POST['discount'] = $project_discount;
            }
            $result = self::handle_saved_article($id, $_POST);
            self::$logger->log_user_action('ajax_handler', 'article_saved_from_project', ['article_id' => $id, 'result' => $result], $user_id);

            if (empty($result) || !$result['success'])
            {
                self::$logger->log('ajax_handler', 'ERROR: Save failed - ' . ($result['message'] ?? 'Unknown error'), $user_id);
                wp_send_json_error(['message' => $result['message'] ?? 'Error while saving']);
            }

            $message = $id ? 'Article updated' : 'Article created';
            do_action('ispag_article_modified', $result['id'], $id ? 'updated' : 'created', intval($_POST['deal_id']));

            if (!empty($_POST['change_notes']))
            {
                $change_notes = json_decode(stripslashes($_POST['change_notes']), true);

                if (is_array($change_notes))
                {
                    $repository = new ISPAG_Note_Repository();
                    $note_handler = new ISPAG_Note_Ajax_Handler($repository);

                    foreach ($change_notes as $note)
                    {
                        $content = sprintf(
                            "<strong>Modification sur l'article #%d</strong><br>Champ : %s<br>Valeur : %s → %s<br><strong>Raison : %s</strong>",
                            $id,
                            esc_html($note['label']),
                            esc_html($note['old_value']),
                            esc_html($note['new_value']),
                            esc_html($note['reason'])
                        );

                        $data_for_note = array(
                            'deal_id' => $_POST['deal_id'] ?? null,
                            'content' => $content,
                            'title' => '🛠️ Modif. Technique : ' . $note['label'],
                            'type' => 'NOTE',
                            'is_task' => 0,
                            'created_by' => get_current_user_id()
                        );

                        $note_handler->handle_save_note($data_for_note, null, null, true);
                        self::$logger->log_db_change('ajax_handler', ISPAG_Note_Manager::TABLE_NOTE, 'INSERT_CHANGE_NOTE', ['article_id' => $id, 'note' => $data_for_note], $user_id);
                    }
                }
            }

            self::$logger->timing('ajax_handler', 'save_article (article ' . $result['id'] . ')', $t0, $user_id);
            wp_send_json_success([
                'message' => $message,
                'article_id' => $result['id']
            ]);
        }
        elseif (!empty($_POST['poid']) && intval($_POST['poid']) > 0)
        {
            $result = apply_filters('ispag_article_saved_from_purchase', null, $id, $_POST);
            self::$logger->log_user_action('ajax_handler', 'article_saved_from_purchase', ['article_id' => $id, 'result' => $result], $user_id);

            if (!empty($result) && !$result['success'])
            {
                self::$logger->log('ajax_handler', 'ERROR: Save failed - ' . ($result['message'] ?? 'Unknown error'), $user_id);
                wp_send_json_error(['message' => $result['message']]);
            }

            wp_send_json_success(['message' => $result['message']]);
        }
    }

    public static function reload_article_row()
    {
        $user_id = get_current_user_id();
        $id = intval($_POST['article_id']);
        $is_secondary = isset($_POST['is_secondary']) ? intval($_POST['is_secondary']) : false;
        $is_purchase = !empty($_POST['is_purchase']) && $_POST['is_purchase'] === 'true';

        self::$logger->log_user_action('ajax_handler', 'reload_article_row_start', ['article_id' => $id, 'is_secondary' => $is_secondary, 'is_purchase' => $is_purchase], $user_id);

        if ($is_purchase)
        {
            ob_start();
            echo apply_filters('ispag_render_article_block', '', $id);
            $html = ob_get_clean();
            echo $html;
            self::$logger->log_user_action('ajax_handler', 'purchase_article_row_reloaded', ['article_id' => $id], $user_id);
            wp_die();
        }
        else
        {
            $article = apply_filters('ispag_get_article_by_id', null, $id);
            self::$logger->log_db_change('ajax_handler', 'articles', 'FETCH_ARTICLE', ['article_id' => $id, 'result' => !empty($article)], $user_id);

            if (!$article)
            {
                self::$logger->log('ajax_handler', 'ERROR: Article not found - ' . $id, $user_id);
                wp_send_json_error(['message' => 'Article introuvable']);
            }

            $project = apply_filters('ispag_get_project_by_deal_id', null, $article->hubspot_deal_id);
            $is_archived = !empty($_POST['is_archived']) && $_POST['is_archived'] === 'true';
            ob_start();
            ISPAG_Detail_Page::render_article_block($article, $project, (bool) $is_secondary, $is_archived);
            $html = ob_get_clean();
            echo $html;
            self::$logger->log_user_action('ajax_handler', 'article_row_reloaded', ['article_id' => $id], $user_id);
            wp_die();
        }
    }

    public static function open_new_article_modal()
    {
        if (!self::can_open_new_article_window())
        {
            wp_send_json_error(['message' => 'Access denied.'], 403);
        }

        $user_id = get_current_user_id();
        self::$logger->log_user_action('ajax_handler', 'open_new_article_modal_start', [], $user_id);

        global $wpdb;
        $table_prestation = $wpdb->prefix . 'achats_type_prestations';
        // Sans le droit manage_order : seulement les types cochés « Selectable by all users » (colonne user_selectable)
        $only_selectable = current_user_can('manage_order') || !$wpdb->get_var("SHOW COLUMNS FROM `{$table_prestation}` LIKE 'user_selectable'") ? '' : ' WHERE user_selectable = 1';
        $types = $wpdb->get_results("SELECT Id, type, " . ISPAG_Reference_Tables::type_i18n_select() . ", " . ISPAG_Reference_Tables::type_material_select() . ", " . ISPAG_Reference_Tables::type_icon_select() . ", prestation, color, image FROM $table_prestation{$only_selectable} ORDER BY sort ASC");
        self::$logger->log_db_change('ajax_handler', $table_prestation, 'SELECT_TYPES', ['count' => count($types)], $user_id);

        // Un type dont tous les articles du catalogue sont désactivés n'est plus proposé (un type sans aucun article standard reste proposé)
        $had_types = !empty($types);
        $hidden    = ISPAG_Standard_Article_Service::type_ids_without_active_article();
        if ($hidden && $types) {
            $types = array_values(array_filter($types, function ($t) use ($hidden) { return !in_array((int) $t->Id, $hidden, true); }));
            self::$logger->log_db_change('ajax_handler', $table_prestation, 'HIDE_TYPES_WITHOUT_ACTIVE_ARTICLE', ['hidden' => $hidden, 'count' => count($types)], $user_id);
        }

        $user = wp_get_current_user();
        $roles = $user->roles;
        $isAdmin = in_array('administrator', $roles);

        self::$logger->log_user_action('ajax_handler', 'user_roles_checked', ['is_admin' => $isAdmin], $user_id);

        // En deux temps : les types de premier niveau (une carte « Sous-familles » pour un type qui en a), puis les sous-familles du type choisi.
        $by_id = [];
        foreach ($types as $t) $by_id[(int) $t->Id] = $t;
        $subs = [];   // [Id du parent => [sous-familles proposées]]
        $top  = [];   // Id des cartes du premier temps, dans l'ordre de la liste
        foreach ($types as $t) {
            $parent = ISPAG_Reference_Tables::parent_of((int) $t->Id);
            if ($parent) $subs[$parent][] = $t;
            $root = $parent ?: (int) $t->Id;
            if (!in_array($root, $top, true)) $top[] = $root;
        }
        // Parent absent de la liste (non sélectionnable par tous, ou tous ses articles désactivés) : on récupère ses données pour sa carte
        $missing = array_values(array_diff(array_keys($subs), array_keys($by_id)));
        $group_rows = [];
        if ($missing) {
            $ids = implode(',', array_map('intval', $missing));
            foreach ((array) $wpdb->get_results("SELECT Id, type, " . ISPAG_Reference_Tables::type_i18n_select() . ", " . ISPAG_Reference_Tables::type_material_select() . ", " . ISPAG_Reference_Tables::type_icon_select() . ", prestation, color, image FROM $table_prestation WHERE Id IN ($ids)") as $r) {
                $group_rows[(int) $r->Id] = $r;
            }
        }
        $counts = $subs ? ISPAG_Standard_Article_Service::type_counts() : [];

        $card = function ($type, $group = false) use ($isAdmin, $user_id) {
            // Image choisie dans la médiathèque, sinon icône fournie avec le plugin (voir ISPAG_Type_Icons)
            $image_url = ISPAG_Type_Icons::image_url($type);
            // Nom dans la langue du visiteur (traductions saisies dans Reference tables → Article types)
            $type_label = ISPAG_Reference_Tables::localize($type->type, $type->type_i18n);

            self::$logger->log_user_action('ajax_handler', 'type_card_rendered', ['type_id' => $type->Id, 'type' => $type->type, 'has_image' => !empty($image_url), 'group' => $group], $user_id);

            // Carte « Sous-familles » : pas de data-id (le clic ouvre le second temps au lieu de créer un article)
            $id_attrs = $group ? ' data-group="' . esc_attr($type->Id) . '"' : ' data-id="' . esc_attr($type->Id) . '"';
            echo '<div class="ispag-type-card"' . $id_attrs . ' data-card-titel="' . esc_attr($type_label) . '" data-selector-type="product_type" data-is-admin="' . $isAdmin . '">';
            // position:relative en ligne : la pastille matériau s'y ancre, sans dépendre de la feuille de style (mise en cache par le navigateur)
            $bg = ' style="position:relative;' . (preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $type->color) ? 'background:' . esc_attr($type->color) . ';' : '') . '"';
            echo '  <div class="ispag-type-image-wrapper"' . $bg . '>';
            if ($image_url)
            {
                echo '    <img src="' . esc_url($image_url) . '" alt="' . esc_attr($type_label) . '" class="ispag-type-img">';
            }
            else
            {
                $icons = ['Product' => 'products', 'Isol' => 'shield', 'Welding' => 'hammer', 'div' => 'archive'];
                echo '    <span class="dashicons dashicons-' . esc_attr($icons[$type->prestation] ?? 'archive') . '"></span>';
            }
            // Pastille matériau (V4A, émail…) choisie dans Reference tables → Article types ; la carte d'un groupe n'en porte pas
            $badge = $group ? null : ISPAG_Reference_Tables::material_badge($type->material);
            if ($badge) {
                // Style en ligne : s'affiche même si la feuille de style du navigateur est périmée
                echo '    <span class="ispag-type-badge ispag-type-badge--' . esc_attr($badge['class']) . '" style="position:absolute;right:6px;bottom:6px;padding:2px 9px;border:1.5px solid #fff;border-radius:999px;background:' . esc_attr($badge['bg']) . ';color:#fff;font-size:12px;font-weight:700;line-height:1.4;letter-spacing:.02em;box-shadow:0 1px 3px rgba(0,0,0,.25);pointer-events:none;">' . esc_html($badge['label']) . '</span>';
            }
            echo '  </div>';
            echo '  <span class="ispag-type-label">' . esc_html($type_label) . '</span>';
            if ($group) echo '  <span class="ispag-type-more">' . esc_html__('Sub-families', 'creation-reservoir') . ' &rsaquo;</span>';
            echo '</div>';
        };

        echo '<p class="ispag-modal-subtitle ispag-type-step1">' . __('Select article type to continue', 'creation-reservoir') . '</p>';
        if (empty($types)) {
            echo '<p class="ispag-notice">' . ($had_types
                ? esc_html__('No article type has an active article. Reactivate an article in the standard articles list.', 'creation-reservoir')
                : esc_html__('No service types defined (table achats_type_prestations is empty).', 'creation-reservoir')) . '</p>';
        }
        echo '<div class="ispag-type-grid ispag-type-step1">';
        foreach ($top as $id) {
            $row = $by_id[$id] ?? $group_rows[$id] ?? null;
            if (!$row) continue;
            $card($row, !empty($subs[$id]));
        }
        echo '</div>';

        // Second temps : un bloc caché par type qui a des sous-familles
        foreach ($subs as $parent_id => $children) {
            $parent = $by_id[$parent_id] ?? $group_rows[$parent_id] ?? null;
            if (!$parent) continue;
            $parent_label = ISPAG_Reference_Tables::localize($parent->type, $parent->type_i18n);
            echo '<div class="ispag-type-sub" data-parent="' . esc_attr($parent_id) . '" style="display:none;">';
            echo '<button type="button" class="ispag-type-back">&lsaquo; ' . esc_html__('Back', 'creation-reservoir') . '</button>';
            echo '<p class="ispag-modal-subtitle">' . esc_html(sprintf(__('%s: select sub-family to continue', 'creation-reservoir'), $parent_label)) . '</p>';
            echo '<div class="ispag-type-grid">';
            foreach ($children as $child) $card($child);
            // Articles posés directement sur le type parent : proposé seulement s'il en a (et que le type n'est pas masqué)
            if (isset($by_id[$parent_id]) && !empty($counts[$parent_id])) {
                $own = clone $by_id[$parent_id];
                $own->type      = sprintf(__('%s (no sub-family)', 'creation-reservoir'), $parent_label);
                $own->type_i18n = '';
                $card($own);
            }
            echo '</div>';
            echo '</div>';
        }

        echo '<div id="new-article-form-container" style="margin-top:20px;"></div>';

        self::$logger->log_user_action('ajax_handler', 'new_article_modal_rendered', [], $user_id);
        wp_die();
    }

    private static function render_article_modal_form($deal_id = null, $source = 'project', $article = null, $groupes = null, $standard_titles = null, $is_new = false)
    {
        $user_id = get_current_user_id();
        $user_can = current_user_can('manage_order');
        $id_attr = $is_new ? '' : ' data-article-id="' . intval($article->Id) . '"';
        $id_attr .= $deal_id ? ' data-deal-id="' . intval($deal_id) . '"' : '';

        self::$logger = ISPAG_Logger::get_instance();
        self::$logger->log_user_action('ajax_handler', 'render_article_modal_form_start', ['article_id' => $article->Id ?? 0, 'is_new' => $is_new], $user_id);

        include plugin_dir_path(__FILE__) . 'templates/modal-display-article-form.php';
    }

    public static function delete_article()
    {
        $user_id = get_current_user_id();
        self::$logger->log_user_action('ajax_handler', 'delete_article_start', [], $user_id);

        check_ajax_referer('ispag_nonce');

        // Client : seulement un article qu'il a créé, tant qu'il peut le modifier (contrôlé plus bas) ; jamais une ligne d'achat
        $own_only = ISPAG_Capabilities::edits_own_articles_only() && ($_POST['source'] ?? '') !== 'purchase';
        if (!$own_only && !current_user_can('manage_order'))
        {
            self::$logger->log('ajax_handler', 'ERROR: Unauthorized delete_article', $user_id);
            wp_send_json_error(['message' => __('Unauthorized', 'creation-reservoir')]);
        }

        global $wpdb;

        $id = isset($_POST['article_id']) ? intval($_POST['article_id']) : 0;
        $source = sanitize_text_field($_POST['source'] ?? 'project');

        self::$logger->log_user_action('ajax_handler', 'delete_article_params', ['article_id' => $id, 'source' => $source], $user_id);

        if (!$id)
        {
            self::$logger->log('ajax_handler', 'ERROR: Missing or invalid article_id', $user_id);
            wp_send_json_error(['message' => 'ID manquant ou invalide']);
        }

        if ($source == 'purchase')
        {
            $deleted = $wpdb->delete($wpdb->prefix . 'achats_articles_cmd_fournisseurs', ['Id' => $id], ['%d']);
            $deleted && $wpdb->delete($wpdb->prefix . 'achats_historique', ['Historique' => $id], ['%d']);

            self::$logger->log_db_change('ajax_handler', 'achats_articles_cmd_fournisseurs', 'DELETE', ['article_id' => $id, 'result' => $deleted], $user_id);

            if ($deleted === false)
            {
                self::$logger->log('ajax_handler', 'ERROR: Delete failed for purchase article - ' . $id, $user_id);
                wp_send_json_error(['message' => 'Error while deleting']);
            }

            self::$logger->log_user_action('ajax_handler', 'purchase_article_deleted', ['article_id' => $id], $user_id);
            wp_send_json_success(['message' => 'Article deleted']);
        } 
        else
        {
            // Projet et titre lus avant la suppression, pour prévenir le chef de projet
            $before = $wpdb->get_row($wpdb->prepare("SELECT Article, hubspot_deal_id, IdArticleMaster FROM {$wpdb->prefix}achats_details_commande WHERE Id = %d", $id));
            if (!$before)
            {
                wp_send_json_error(['message' => __('Article not found', 'creation-reservoir')]);
            }
            if ($own_only)
            {
                self::delete_own_article($id, $before);
            }
            // Un article d'une commande (projet qui n'est plus une offre) ne se supprime pas, sauf par un administrateur
            // qui le confirme après avoir lu l'explication (les achats, plans et livraisons liés peuvent en dépendre).
            $is_offer = $wpdb->get_var($wpdb->prepare("SELECT isQotation FROM {$wpdb->prefix}achats_liste_commande WHERE hubspot_deal_id = %d LIMIT 1", (int) $before->hubspot_deal_id));
            if ((int) $is_offer !== 1)
            {
                if (!current_user_can('manage_options'))
                {
                    self::$logger->log('ajax_handler', 'Delete refused: article of an order - ' . $id, $user_id);
                    wp_send_json_error(['message' => __('This article belongs to an order, not to an offer: it cannot be deleted because purchases, plans, deliveries and invoicing may rely on it. Only an administrator can delete it.', 'creation-reservoir')]);
                }
                if (empty($_POST['confirm_order']))
                {
                    wp_send_json_error([
                        'needs_order_confirm' => true,
                        'message' => __('This article belongs to an order, not to an offer. Deleting it may break purchases, plans, deliveries and invoicing that rely on it, and cannot be undone. Delete it anyway?', 'creation-reservoir'),
                    ]);
                }
                self::$logger->log('ajax_handler', 'Admin deleted an article of an order - ' . $id, $user_id);
            }
            $deleted = $wpdb->delete($wpdb->prefix . 'achats_details_commande', ['Id' => $id], ['%d']);
            $deleted && $before && do_action('ispag_article_modified', $id, 'deleted', (int) $before->hubspot_deal_id, $before->Article);
            // Sous-article supprimé par un revendeur : le prix de son réservoir change
            $deleted && (int) $before->IdArticleMaster > 0 && class_exists('ISPAG_Reseller_Pricing') && ISPAG_Reseller_Pricing::refresh_after_change((int) $before->IdArticleMaster);
            $deleted && $wpdb->delete($wpdb->prefix . 'achats_historique', ['Historique' => $id], ['%d']);
            $deleted && do_action('ispag_delete_tank_with_article_id', null, $id);
            $deleted && do_action('ispag_delete_exchanger_data', null, $id);

            self::$logger->log_db_change('ajax_handler', 'achats_details_commande', 'DELETE', ['article_id' => $id, 'result' => $deleted], $user_id);

            if ($deleted === false)
            {
                self::$logger->log('ajax_handler', 'ERROR: Delete failed for project article - ' . $id, $user_id);
                wp_send_json_error(['message' => 'Error while deleting']);
            }

            self::$logger->log_user_action('ajax_handler', 'project_article_deleted', ['article_id' => $id], $user_id);
            wp_send_json_success(['message' => 'Article deleted']);
        }
    }

    /** Suppression par le client de son propre article, avec ses lignes automatiques ; termine la requête. */
    private static function delete_own_article($id, $before)
    {
        global $wpdb;
        $user_id = get_current_user_id();
        $deal_id = (int) $before->hubspot_deal_id;
        $plan = ISPAG_Capabilities::can_access_project($deal_id, $user_id)
            ? ISPAG_Edit_Unlock::deletion_plan($id, $user_id)
            : ['ids' => [], 'error' => __('You do not have the necessary rights for this action.', 'creation-reservoir')];
        if ($plan['error'] !== '')
        {
            self::$logger->log('ajax_handler', 'Delete refused to a customer - ' . $id, $user_id);
            wp_send_json_error(['message' => $plan['error']], 403);
        }

        $notice = ISPAG_Edit_Unlock::deletion_notice($id);
        foreach ($plan['ids'] as $article_id)
        {
            if (!$wpdb->delete($wpdb->prefix . 'achats_details_commande', ['Id' => $article_id], ['%d']))
            {
                wp_send_json_error(['message' => __('Error while deleting', 'creation-reservoir')]);
            }
            $wpdb->delete($wpdb->prefix . 'achats_historique', ['Historique' => $article_id], ['%d']);
            do_action('ispag_delete_tank_with_article_id', null, $article_id);
            do_action('ispag_delete_exchanger_data', null, $article_id);
        }
        // Article rouvert dont une partie était réservée sur le stock (plugin ISPAG Stock) : la réservation est libérée
        if (is_callable(['ISPAG_Stock_Rules', 'release_line'])) array_map(['ISPAG_Stock_Rules', 'release_line'], $plan['ids']);
        self::$logger->log_db_change('ajax_handler', 'achats_details_commande', 'DELETE_BY_CUSTOMER', ['article_id' => $id, 'deleted' => $plan['ids']], $user_id);
        do_action('ispag_article_modified', $id, 'deleted', $deal_id, $before->Article);
        if ((int) $before->IdArticleMaster > 0 && class_exists('ISPAG_Reseller_Pricing')) ISPAG_Reseller_Pricing::refresh_after_change((int) $before->IdArticleMaster);
        if ($notice) $notice();
        wp_send_json_success(['message' => 'Article deleted', 'reload' => count($plan['ids']) > 1]);
    }

    /**
     * Supprime plusieurs articles d'un projet d'un coup (actions groupées de la fiche projet), réservé à manage_order.
     * Seuls les articles du projet indiqué sont supprimés ; leurs sous-articles partent avec eux (sinon ils resteraient orphelins
     * dans les totaux). Mêmes effets de bord que la suppression d'un article seul (historique, réservoir, échangeurs) ;
     * le chef de projet reçoit une seule notification pour l'ensemble.
     */
    public static function bulk_delete_articles()
    {
        $user_id = get_current_user_id();
        self::$logger->log_user_action('ajax_handler', 'bulk_delete_articles_start', [], $user_id);

        check_ajax_referer('ispag_nonce');

        if (!current_user_can('manage_order') || ISPAG_Capabilities::edits_own_articles_only())
        {
            self::$logger->log('ajax_handler', 'ERROR: Unauthorized bulk delete', $user_id);
            wp_send_json_error(['message' => __('Unauthorized or empty selection', 'creation-reservoir')]);
        }

        $deal_id = intval($_POST['deal_id'] ?? 0);
        $raw = $_POST['articles'] ?? '';
        $ids = is_array($raw) ? array_map('intval', $raw) : array_map('intval', explode(',', (string) $raw));
        $ids = array_values(array_unique(array_filter($ids)));

        if (!$deal_id || !$ids)
        {
            wp_send_json_error(['message' => __('Unauthorized or empty selection', 'creation-reservoir')]);
        }

        global $wpdb;
        $t = $wpdb->prefix . 'achats_details_commande';
        $in = implode(',', $ids);

        // uniquement les articles de ce projet
        $rows = $wpdb->get_results($wpdb->prepare("SELECT Id, Article, IdArticleMaster FROM {$t} WHERE hubspot_deal_id = %d AND Id IN ({$in})", $deal_id));
        if (!$rows)
        {
            wp_send_json_error(['message' => __('Unauthorized or empty selection', 'creation-reservoir')]);
        }
        // Mêmes règles que pour un article seul : dans une commande (plus une offre), seul un administrateur supprime, après confirmation
        $is_offer = $wpdb->get_var($wpdb->prepare("SELECT isQotation FROM {$wpdb->prefix}achats_liste_commande WHERE hubspot_deal_id = %d LIMIT 1", $deal_id));
        if ((int) $is_offer !== 1)
        {
            if (!current_user_can('manage_options'))
            {
                self::$logger->log('ajax_handler', 'Bulk delete refused: articles of an order - ' . $deal_id, $user_id);
                wp_send_json_error(['message' => __('This article belongs to an order, not to an offer: it cannot be deleted because purchases, plans, deliveries and invoicing may rely on it. Only an administrator can delete it.', 'creation-reservoir')]);
            }
            if (empty($_POST['confirm_order']))
            {
                wp_send_json_error([
                    'needs_order_confirm' => true,
                    'message' => __('This article belongs to an order, not to an offer. Deleting it may break purchases, plans, deliveries and invoicing that rely on it, and cannot be undone. Delete it anyway?', 'creation-reservoir'),
                ]);
            }
            self::$logger->log('ajax_handler', 'Admin bulk-deleted articles of an order - ' . $deal_id, $user_id);
        }
        $valid = array_map(function ($r) { return (int) $r->Id; }, $rows);
        $in_valid = implode(',', $valid);
        $children = $wpdb->get_col($wpdb->prepare("SELECT Id FROM {$t} WHERE hubspot_deal_id = %d AND IdArticleMaster IN ({$in_valid})", $deal_id));
        $all = array_values(array_unique(array_merge($valid, array_map('intval', (array) $children))));

        $deleted = 0;
        foreach ($all as $id)
        {
            $ok = $wpdb->delete($t, ['Id' => $id], ['%d']);
            if (!$ok) continue;
            $deleted++;
            $wpdb->delete($wpdb->prefix . 'achats_historique', ['Historique' => $id], ['%d']);
            do_action('ispag_delete_tank_with_article_id', null, $id);
            do_action('ispag_delete_exchanger_data', null, $id);
        }

        self::$logger->log_db_change('ajax_handler', $t, 'BULK_DELETE', ['deal_id' => $deal_id, 'requested' => $ids, 'deleted' => $all, 'count' => $deleted], $user_id);

        if ($deleted > 0)
        {
            $title = trim(wp_strip_all_tags((string) $rows[0]->Article));
            if (count($all) > 1) $title .= ' (+' . (count($all) - 1) . ')';
            do_action('ispag_article_modified', (int) $rows[0]->Id, 'deleted', $deal_id, $title);
            if (class_exists('ISPAG_Reseller_Pricing'))
            {
                foreach (array_diff(array_unique(array_map(function ($r) { return (int) $r->IdArticleMaster; }, $rows)), $all, [0]) as $master_id) ISPAG_Reseller_Pricing::refresh_after_change($master_id);
            }
        }

        wp_send_json_success(['message' => sprintf(_n('%d article deleted', '%d articles deleted', $deleted, 'creation-reservoir'), $deleted), 'deleted' => $deleted]);
    }

    public static function bulk_update_articles()
    {
        $user_id = get_current_user_id();
        self::$logger->log_user_action('ajax_handler', 'bulk_update_articles_start', [], $user_id);

        check_ajax_referer('ispag_nonce');

        $article_ids = $_POST['articles'] ?? [];
        $deal_id = $_POST['deal_id'] ?? [];

        if (!current_user_can('manage_order') || empty($article_ids))
        {
            self::$logger->log('ajax_handler', 'ERROR: Unauthorized or empty selection', $user_id);
            wp_send_json_error(['message' => __('Unauthorized or empty selection', 'creation-reservoir')]);
        }

        self::$logger->log_user_action('ajax_handler', 'bulk_update_authorized', ['article_ids' => $article_ids, 'deal_id' => $deal_id], $user_id);

        global $wpdb;
        $updates = [];
        $ids_raw = $_POST['articles'] ?? '';
        $ids = array_filter(array_map('intval', explode(',', $ids_raw)));

        self::$logger->log_user_action('ajax_handler', 'articles_parsed', ['ids' => $ids], $user_id);

        $in_clause = implode(',', $ids);

        // Contrôle : après la mise à jour, aucune livraison ne doit précéder son départ usine (dates saisies ou déjà enregistrées sur chaque article)
        $new_dep = !empty($_POST['date_depart']) ? (int) strtotime($_POST['date_depart']) : 0;
        $new_eta = !empty($_POST['livre_date']) ? (int) strtotime($_POST['livre_date']) : (!empty($_POST['date_eta']) ? (int) strtotime($_POST['date_eta']) : 0);
        if ($new_dep || $new_eta)
        {
            $conflicts = 0;
            foreach ((array) $wpdb->get_results("SELECT TimestampDateDeLivraison AS d, TimestampDateDeLivraisonFin AS e FROM {$wpdb->prefix}achats_details_commande WHERE Id IN ({$in_clause})") as $row)
            {
                if (self::dates_conflict($new_dep ?: (int) $row->d, $new_eta ?: (int) $row->e)) $conflicts++;
            }
            if ($conflicts > 0)
            {
                self::$logger->log('ajax_handler', 'ERROR: bulk dates refused, delivery before departure on ' . $conflicts . ' article(s)', $user_id);
                wp_send_json_error(['message' => self::dates_conflict_message() . ' ' . sprintf(_n('%d selected article is concerned.', '%d selected articles are concerned.', $conflicts, 'creation-reservoir'), $conflicts)]);
            }
        }

        if ($_POST['date_depart'])
        {
            $timestamp = intval(strtotime($_POST['date_depart']));
            $updates[] = "TimestampDateDeLivraison = '" . $timestamp . "'";
            self::$logger->log_user_action('ajax_handler', 'date_depart_added', ['timestamp' => $timestamp], $user_id);
        }

        if ($_POST['date_eta'])
        {
            $timestamp = intval(strtotime($_POST['date_eta']));
            $updates[] = "TimestampDateDeLivraisonFin = '" . $timestamp . "'";
            self::$logger->log_user_action('ajax_handler', 'date_eta_added', ['timestamp' => $timestamp], $user_id);
        }

        if (!empty($_POST['livre_date']))
        {
            $timestamp = strtotime($_POST['livre_date']);
            if ($timestamp)
            {
                $updates[] = "Livre = " . intval($timestamp);
                $updates[] = "TimestampDateDeLivraisonFin = " . intval($timestamp);
                do_action('ispag_achat_set_article_as_delivered', '', $ids, intval($timestamp));
                self::$logger->log_user_action('ajax_handler', 'livre_date_added_and_delivered', ['timestamp' => $timestamp], $user_id);
            }
        }

        if (!empty($_POST['invoiced_date']))
        {
            $timestamp = strtotime($_POST['invoiced_date']);
            if ($timestamp)
            {
                $updates[] = "invoiced = " . intval($timestamp);
                self::$logger->log_user_action('ajax_handler', 'invoiced_date_added', ['timestamp' => $timestamp], $user_id);
            }
        }

        // Rabais vide = ignoré ; 0 est une valeur à appliquer (supprime le rabais)
        $discount_raw = isset($_POST['discount']) ? str_replace(',', '.', trim((string) wp_unslash($_POST['discount']))) : '';
        if ($discount_raw !== '' && is_numeric($discount_raw))
        {
            $discount_value = floatval($discount_raw);
            $applied_discount = number_format($discount_value, 2, '.', '');
            // Le rabais ne s'applique jamais aux sous-articles (IdArticleMaster > 0)
            $discount_updated = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}achats_details_commande SET discount = %s WHERE Id IN ($in_clause) AND IdArticleMaster = 0",
                $applied_discount
            ));
            self::$logger->log_user_action('ajax_handler', 'discount_added', ['discount' => $applied_discount, 'updated' => $discount_updated], $user_id);
        }

        if (isset($_POST['demande_ok']))
        {
            $updates[] = "DemandeAchatOk = " . intval($_POST['demande_ok']);
            self::$logger->log_user_action('ajax_handler', 'demande_ok_added', ['demande_ok' => $_POST['demande_ok']], $user_id);
        }

        if (isset($_POST['drawing_ok']))
        {
            $updates[] = "DrawingApproved = " . intval($_POST['drawing_ok']);
            self::$logger->log_user_action('ajax_handler', 'drawing_ok_added', ['drawing_ok' => $_POST['drawing_ok']], $user_id);
        }

        // Variante : les articles cochés ne comptent plus dans le prix de vente total ni dans les coûts (0 = recompter)
        if (isset($_POST['is_variant']) && ISPAG_Article_Repository::has_variant_column())
        {
            $updates[] = "is_variant = " . (intval($_POST['is_variant']) ? 1 : 0);
            self::$logger->log_user_action('ajax_handler', 'variant_added', ['is_variant' => $_POST['is_variant']], $user_id);
        }

        if (!empty($updates))
        {
            $query = "UPDATE {$wpdb->prefix}achats_details_commande SET " . implode(', ', $updates) . " WHERE Id IN ($in_clause)";
            $result = $wpdb->query($query);
            self::$logger->log_db_change('ajax_handler', 'achats_details_commande', 'BULK_UPDATE', ['query' => $query, 'result' => $result], $user_id);
        }

        do_action('isag_run_auto_update', $deal_id);
        self::$logger->log_user_action('ajax_handler', 'auto_update_triggered', ['deal_id' => $deal_id], $user_id);

        $response_data = [
            'message' => __('Bulk update applied successfully', 'creation-reservoir'),
            'discount' => $applied_discount ?? null,
            'datas' => $_POST,
        ];

        if (ob_get_length()) ob_clean();
        wp_send_json_success($response_data);
    }

    public static function ispag_duplicate_article()
    {
        $user_id = get_current_user_id();
        self::$logger->log_user_action('ajax_handler', 'ispag_duplicate_article_start', [], $user_id);

        check_ajax_referer('ispag_nonce', '_ajax_nonce');

        global $wpdb;
        $id = intval($_POST['article_id']);
        $table = $wpdb->prefix . 'achats_details_commande';

        self::$logger->log_user_action('ajax_handler', 'duplicate_article_params', ['article_id' => $id], $user_id);

        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE Id = %d", $id), ARRAY_A);
        self::$logger->log_db_change('ajax_handler', $table, 'FETCH_ARTICLE', ['article_id' => $id, 'result' => !empty($row)], $user_id);

        if (!$row)
        {
            self::$logger->log('ajax_handler', 'ERROR: Article not found - ' . $id, $user_id);
            wp_send_json_error("Article introuvable");
        }

        if (!self::can_add_article($row['hubspot_deal_id'] ?? 0))
        {
            self::$logger->log('ajax_handler', 'ERROR: User not authorized to duplicate article ' . $id, $user_id);
            wp_send_json_error('Not authorized');
        }

        unset($row['Id']);
        $row['sales_price'] = 0;
        $row['DemandeAchatOk'] = null;
        // Prix remis à zéro : la validation du prix revendeur ne vaut pas pour la copie
        if (array_key_exists('reseller_price_status', $row)) $row['reseller_price_status'] = 0;
        if (array_key_exists('reseller_price_reported', $row)) $row['reseller_price_reported'] = null;
        // Nouvel article : date de création du jour (prix de liste du jour, règle de prix par fournisseur en vigueur — décision de Cyril du 19.12.2026)
        if (array_key_exists('created_at', $row)) $row['created_at'] = current_time('mysql');

        if (array_key_exists('created_by', $row)) $row['created_by'] = $user_id;

        $inserted = $wpdb->insert($table, $row);
        self::$logger->log_db_change('ajax_handler', $table, 'INSERT_DUPLICATE', ['data' => $row, 'result' => $inserted], $user_id);

        if ($inserted)
        {
            $old_article_id = $id;
            $new_article_id = $wpdb->insert_id;
            
            // Duplication des ballons
            do_action('ispag_duplicate_tank_data', $old_article_id, $new_article_id);
            self::$logger->log_user_action('ajax_handler', 'tank_data_duplicated', ['old_article_id' => $old_article_id, 'new_article_id' => $new_article_id], $user_id);
            
            // Duplication des échangeurs via le hook
            do_action('ispag_duplicate_exchanger_data', $old_article_id, $new_article_id);
            self::$logger->log_user_action('ajax_handler', 'exchanger_data_duplicated', ['old_article_id' => $old_article_id, 'new_article_id' => $new_article_id], $user_id);

            do_action('ispag_article_modified', $new_article_id, 'created', (int) ($row['hubspot_deal_id'] ?? 0));

            if (ob_get_length()) ob_clean();
            wp_send_json_success($new_article_id);
        }
        else
        {
            self::$logger->log('ajax_handler', 'ERROR: Duplicate failed', $user_id);
            wp_send_json_error("Error while duplicating");
        }
    }
}