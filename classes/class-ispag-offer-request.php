<?php
defined('ABSPATH') || exit;

/**
 * Demande d'offre faite par un ingénieur ou un chef de projet (client) depuis la page d'une offre.
 *
 * - Bouton « Request an offer » dans le bloc de boutons de la page, jamais pour un membre ISPAG, et seulement sur une offre :
 *   ingénieur (rôle « ingenieur ») toujours ; chef de projet dès qu'il a créé un article dans cette offre (demande de Cyril, 24.12.2026).
 * - Au clic : fenêtre avec un message libre (facultatif), puis envoi AJAX.
 * - Destinataire : le ou les owners ISPAG actifs du contact du demandeur (CRM, table ispag_contacts_owners) ;
 *   à défaut la personne ISPAG qui suit l'offre, puis l'administrateur.
 * - Notification à l'owner sur les trois canaux (cloche, push appli, e-mail), imposés : ils ne dépendent pas de ses préférences.
 * - Destinataire en vacances programmées : la date de retour est annoncée dans la fenêtre avant l'envoi et dans la confirmation.
 * - Le demandeur voit la confirmation à l'écran ; le bouton passe à « Request sent » et reste verrouillé.
 * - Dès que le demandeur ajoute, modifie ou supprime un article, le bouton propose une offre mise à jour : rien ne part tout seul,
 *   une seule demande au clic, avec la liste des articles changés, puis le bouton se verrouille à nouveau (validé par Cyril, 24.12.2026).
 *   Les modifications faites par ISPAG ou par un autre compte ne le déverrouillent pas.
 */
class ISPAG_Offer_Request {

    const ACTION = 'ispag_request_offer';
    const NONCE  = 'ispag_request_offer';
    const MAX_MESSAGE_LENGTH = 2000;

    public static function init() {
        add_action('wp_ajax_' . self::ACTION, [self::class, 'ajax_request']);
        add_action('ispag_article_modified', [self::class, 'record_change'], 10, 4);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
    }

    /** Compte « ingénieur » : rôle ingenieur, sans être un membre ISPAG (qui garde ses propres boutons de gestion). */
    public static function is_engineer($user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        if (!$user_id) return false;
        $user = get_userdata($user_id);
        if (!$user || !in_array('ingenieur', (array) $user->roles, true)) return false;
        return !ISPAG_Capabilities::can_manage_project_actions($user_id);
    }

    /** Compte « chef de projet » (client), sans être un membre ISPAG. */
    public static function is_customer($user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        $user = $user_id ? get_userdata($user_id) : null;
        if (!$user || !array_intersect(ISPAG_Capabilities::CUSTOMER_ROLES, (array) $user->roles)) return false;
        return !ISPAG_Capabilities::is_ispag_user($user_id) && !ISPAG_Capabilities::can_manage_project_actions($user_id);
    }

    /** Ce compte a-t-il créé au moins un article dans cette offre ? */
    private static function has_own_article($deal_id, $user_id) {
        if (!ISPAG_Article_Repository::has_author_column()) return false;
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}achats_details_commande WHERE hubspot_deal_id = %d AND created_by = %d AND archive = 0 LIMIT 1",
            (int) $deal_id, (int) $user_id
        ));
    }

    /** Le bouton est proposé à un ingénieur, ou à un chef de projet qui a créé un article, s'il a accès à cette offre (et seulement tant que c'est une offre). */
    public static function can_request($deal_id, $is_qotation, $user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        if (!$deal_id || !$is_qotation || !ISPAG_Capabilities::can_access_project($deal_id, $user_id)) return false;
        return self::is_engineer($user_id) || (self::is_customer($user_id) && self::has_own_article($deal_id, $user_id));
    }

    private static function option_key($deal_id, $user_id) {
        return 'ispag_offer_request_' . (int) $deal_id . '_' . (int) $user_id;
    }

    /** Demande déjà envoyée par ce compte pour cette offre : ['time' => timestamp WP] ou null. */
    private static function get_sent($deal_id, $user_id) {
        $data = get_option(self::option_key($deal_id, $user_id), null);
        return (is_array($data) && !empty($data['time'])) ? $data : null;
    }

    /** Note un changement fait par le demandeur après sa demande : [id d'article => ['title', 'what']] dans la demande enregistrée. */
    public static function record_change($article_id, $what = 'updated', $deal_id = 0, $article_title = '') {
        global $wpdb;
        $user_id    = get_current_user_id();
        $article_id = (int) $article_id;
        if (!$user_id) return;
        $article = $article_id ? $wpdb->get_row($wpdb->prepare(
            "SELECT Article, hubspot_deal_id FROM {$wpdb->prefix}achats_details_commande WHERE Id = %d", $article_id
        )) : null;
        $deal_id = (int) ($article->hubspot_deal_id ?? $deal_id);
        $sent    = $deal_id ? self::get_sent($deal_id, $user_id) : null;
        if (!$sent) return;

        $changes = (array) ($sent['changes'] ?? []);
        $item    = $changes[$article_id] ?? ['title' => '', 'what' => []];
        if ($what === 'deleted' && in_array('created', $item['what'], true)) {
            unset($changes[$article_id]);   // ajouté puis supprimé depuis la demande : rien n'a changé pour ISPAG
        } else {
            if (!$article_id) $what = 'created';   // création par IA : plusieurs articles, sans identifiant
            $title = trim(wp_strip_all_tags((string) ($article->Article ?? $article_title)));
            if ($title !== '') $item['title'] = $title;
            if ($item['title'] === '') $item['title'] = $article_id ? '#' . $article_id : __('Several items', 'creation-reservoir');
            if ($what === 'deleted') $item['what'] = ['deleted'];
            elseif (!in_array($what, $item['what'], true)) $item['what'][] = $what;
            $changes[$article_id] = $item;
        }
        $sent['changes'] = $changes;
        update_option(self::option_key($deal_id, $user_id), $sent, false);
    }

    /** HTML du bouton (chaîne vide si l'utilisateur n'y a pas droit). */
    public static function button_html($deal_id, $is_qotation) {
        $user_id = get_current_user_id();
        if (!self::can_request($deal_id, $is_qotation, $user_id)) return '';

        $sent = self::get_sent($deal_id, $user_id);
        $update = $sent && !empty($sent['changes']);
        if ($sent && !$update) {
            return sprintf(
                '<button type="button" id="ispag-request-offer" class="ispag-btn ispag-btn-secondary-outlined" data-deal-id="%d" disabled title="%s"><span class="dashicons dashicons-yes-alt"></span> %s</button>',
                (int) $deal_id,
                esc_attr(sprintf(__('Request sent on %s', 'creation-reservoir'), date_i18n(get_option('date_format') . ' ' . get_option('time_format'), (int) $sent['time']))),
                esc_html__('Request sent', 'creation-reservoir')
            );
        }

        return sprintf(
            '<button type="button" id="ispag-request-offer" class="ispag-btn ispag-btn-secondary-outlined" data-deal-id="%d" data-update="%d" data-notice="%s"><span class="dashicons dashicons-email-alt"></span> %s</button>',
            (int) $deal_id,
            $update ? 1 : 0,
            esc_attr(self::return_notice(self::recipient_ids($user_id, ISPAG_Project_Phase_Resolver::get_purchase($deal_id)), $deal_id)),
            $update ? esc_html__('Request an updated offer', 'creation-reservoir') : esc_html__('Request an offer', 'creation-reservoir')
        );
    }

    public static function enqueue() {
        if (!is_user_logged_in() || (!self::is_engineer() && !self::is_customer())) return;
        $rel = '../assets/js/offer-request.js';
        wp_enqueue_script(
            'ispag-offer-request',
            plugin_dir_url(__FILE__) . $rel,
            ['jquery'],
            (int) @filemtime(plugin_dir_path(__FILE__) . $rel),
            true
        );
        wp_localize_script('ispag-offer-request', 'ispag_offer_request', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE),
            'max'      => self::MAX_MESSAGE_LENGTH,
        ]);
    }

    /**
     * Phrase à montrer au demandeur quand tous les destinataires ont programmé des vacances (profil, droit à la déconnexion), '' sinon.
     * Elle ne donne que la date de retour, pas le motif (demande de Cyril, 24.12.2026).
     */
    public static function return_notice($recipients, $deal_id = 0) {
        if (!class_exists('ISPAG_Notifications_Manager') || !method_exists('ISPAG_Notifications_Manager', 'get_return_date')) return '';
        // Les mêmes destinataires que l'envoi (l'administrateur en copie est retiré)
        $recipients = ISPAG_Notifications_Manager::apply_recipient_rules($recipients, 'offer_requested', '', null, ['deal_id' => (int) $deal_id]);
        $date = ISPAG_Notifications_Manager::get_return_date($recipients);
        if ($date === '') return '';
        return sprintf(__('Your request will be handled when your ISPAG contact is back, on %s.', 'creation-reservoir'), date_i18n(get_option('date_format'), strtotime($date)));
    }

    /** Owners ISPAG actifs du contact (le demandeur) ; sinon la personne ISPAG qui suit l'offre ; sinon administrateur. */
    private static function recipient_ids($requester_id, $purchase) {
        global $wpdb;
        // Seulement des comptes qui existent, et jamais le demandeur lui-même
        $valid = function ($ids) use ($requester_id) {
            return array_values(array_filter(array_unique(array_map('intval', (array) $ids)), function ($id) use ($requester_id) {
                return $id && $id !== (int) $requester_id && get_userdata($id);
            }));
        };

        $table = $wpdb->prefix . 'ispag_contacts_owners';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
            $ids = $valid($wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT user_id FROM {$table} WHERE contact_id = %d AND status = 'active'",
                (int) $requester_id
            )));
            if ($ids) return $ids;
        }

        // Une offre créée par un client ou un ingénieur porte son propre nom dans project_manager : ce n'est pas un destinataire
        $pm = $purchase ? (int) ISPAG_Project_Phase_Resolver::get_project_manager_id($purchase) : 0;
        if ($pm && ISPAG_Capabilities::is_ispag_user($pm) && ($ids = $valid([$pm]))) return $ids;

        return $valid([1]) ?: $valid(get_users(['role' => 'administrator', 'fields' => 'ID']));
    }

    public static function ajax_request() {
        check_ajax_referer(self::NONCE, 'security');

        $user_id = get_current_user_id();
        $deal_id = isset($_POST['deal_id']) ? (int) $_POST['deal_id'] : 0;
        $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
        $message = function_exists('mb_substr') ? mb_substr($message, 0, self::MAX_MESSAGE_LENGTH) : substr($message, 0, self::MAX_MESSAGE_LENGTH);

        if (!$user_id || !$deal_id) {
            wp_send_json_error(['message' => __('Invalid request.', 'creation-reservoir')]);
        }

        $is_qotation = ISPAG_Projet_Repository::get_is_qotation_by_deal_id($deal_id);
        if (!self::can_request($deal_id, $is_qotation, $user_id)) {
            wp_send_json_error(['message' => __('You are not allowed to request an offer here.', 'creation-reservoir')], 403);
        }

        $already = self::get_sent($deal_id, $user_id);
        $changes = (array) ($already['changes'] ?? []);
        if ($already && !$changes) {
            wp_send_json_error(['message' => sprintf(
                __('Your request was already sent on %s.', 'creation-reservoir'),
                date_i18n(get_option('date_format') . ' ' . get_option('time_format'), (int) $already['time'])
            )]);
        }

        if (!class_exists('ISPAG_Notifications_Manager')) {
            wp_send_json_error(['message' => __('The notification service is not available. Please try again later.', 'creation-reservoir')]);
        }

        $purchase     = ISPAG_Project_Phase_Resolver::get_purchase($deal_id);
        $project_name = $purchase && !empty($purchase->ObjetCommande) ? trim(wp_strip_all_tags($purchase->ObjetCommande)) : ('#' . $deal_id);
        $requester     = get_userdata($user_id);
        $requester_name = $requester ? $requester->display_name : '#' . $user_id;
        $recipients   = self::recipient_ids($user_id, $purchase);
        if (!$recipients) {
            wp_send_json_error(['message' => __('The notification service is not available. Please try again later.', 'creation-reservoir')]);
        }

        $lines = [sprintf(
            $already ? __('%1$s (%2$s) asks for an updated offer on "%3$s".', 'creation-reservoir') : __('%1$s (%2$s) asks for an offer on "%3$s".', 'creation-reservoir'),
            esc_html($requester_name),
            esc_html($requester ? $requester->user_email : ''),
            esc_html($project_name)
        )];
        if ($changes) {
            $lines[] = '<strong>' . esc_html(sprintf(
                __('Changes since the request of %s:', 'creation-reservoir'),
                date_i18n(get_option('date_format') . ' ' . get_option('time_format'), (int) $already['time'])
            )) . '</strong><br>' . implode('<br>', ISPAG_Change_Notifier::change_lines($changes, 50));
        }
        if ($message !== '') {
            $lines[] = '<strong>' . esc_html__('Message', 'creation-reservoir') . ' :</strong><br>' . nl2br(esc_html($message));
        }

        // Type dédié (ISPAG CRM) s'il existe, sinon un type de projet existant qui est aussi retenu pendant une absence
        $types = ISPAG_Notifications_Manager::get_available_notification_types();
        $type  = isset($types['offer_requested']) ? 'offer_requested' : 'article_changed_by_other';

        ISPAG_Notifications_Manager::send(
            $recipients,
            $type,
            sprintf($already ? __('📩 Updated offer requested: %s', 'creation-reservoir') : __('📩 Offer requested: %s', 'creation-reservoir'), $project_name),
            implode('<br><br>', $lines),
            'project-detail/' . $deal_id,
            $deal_id,
            [
                'deal_id'   => $deal_id,
                'actor_id'  => $user_id,
                // Les trois canaux sont imposés : cloche, push (appli) et e-mail, quelles que soient les préférences du destinataire
                'channels'  => ['crm', 'push', 'mail'],
            ]
        );

        update_option(self::option_key($deal_id, $user_id), [
            'time'       => current_time('timestamp'),
            'message'    => $message,
            'recipients' => $recipients,
        ], false);

        $names = array_filter(array_map(function ($id) {
            $u = get_userdata($id);
            return $u ? $u->display_name : '';
        }, $recipients));

        $notice = self::return_notice($recipients, $deal_id);
        wp_send_json_success([
            'message' => ($names
                ? sprintf(__('Your offer request has been sent to %s.', 'creation-reservoir'), implode(', ', $names))
                : __('Your offer request has been sent.', 'creation-reservoir')) . ($notice !== '' ? ' ' . $notice : ''),
            'label'   => __('Request sent', 'creation-reservoir'),
        ]);
    }
}
