<?php
defined('ABSPATH') || exit;

/**
 * Article bloqué pour le client qui l'a créé : lui dire pourquoi, et lui permettre d'en demander la réouverture (demande de Cyril, 24.12.2026).
 *
 * - Blocage : dès la demande d'achat, et toujours sur une commande (voir ISPAG_Capabilities::can_edit_article).
 * - Sur une offre, le client envoie une demande avec un message ; elle va aux mêmes personnes que « Demander une offre ».
 * - ISPAG autorise ou refuse depuis la ligne de l'article, en voyant l'état des achats liés (dont ceux déjà partis chez le fournisseur).
 * - Autorisé : cet article seul se rouvre. Il se bloque dès que le client l'a enregistré. Les raccords et échangeurs s'enregistrent un par un :
 *   s'il ne change qu'eux, l'article se bloque FITTINGS_WINDOW secondes après le premier changement.
 * - Le client peut aussi supprimer un article qu'il a créé, aux mêmes conditions que pour le modifier (décision de Cyril, 24.12.2026).
 * - Au premier changement, l'article repasse « À commander » et ISPAG est prévenu que la demande d'achat est à revoir.
 *
 * État par article, dans l'option ispag_edit_request_<id> : status (requested, approved, refused, used), user, time, message, by, answer, until.
 */
class ISPAG_Edit_Unlock {

    const NONCE  = 'ispag_edit_unlock';
    const PREFIX = 'ispag_edit_request_';
    const MAX_MESSAGE_LENGTH = 2000;

    /** Un enregistrement envoie plusieurs requêtes à la suite (article, puis réservoir) : elles doivent toutes passer. */
    const SAVE_GRACE = 120;
    const FITTINGS_WINDOW = 900;

    /** Achats pas encore envoyés au fournisseur, ou annulés (ClassCss de l'état). */
    const NOT_AT_SUPPLIER = ['rfq', 'non_envoyee', 'order_canceled'];

    private static $states = null;

    public static function init() {
        add_action('wp_ajax_ispag_request_edit_unlock', [self::class, 'ajax_request']);
        add_action('wp_ajax_ispag_decide_edit_unlock', [self::class, 'ajax_decide']);
        add_action('ispag_article_modified', [self::class, 'on_modified'], 5, 2);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
    }

    /* ---------- État ---------- */

    /** État enregistré pour un article (tableau vide si aucun). Tous les états sont lus en une seule requête. */
    private static function state($article_id) {
        if (self::$states === null) {
            global $wpdb;
            self::$states = [];
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like(self::PREFIX) . '%'
            ));
            foreach ((array) $rows as $r) {
                self::$states[(int) substr($r->option_name, strlen(self::PREFIX))] = (array) maybe_unserialize($r->option_value);
            }
        }
        return self::$states[(int) $article_id] ?? [];
    }

    private static function put($article_id, array $state) {
        if ($state) update_option(self::PREFIX . (int) $article_id, $state, false);
        else delete_option(self::PREFIX . (int) $article_id);
        self::$states = null;
    }

    private static function article($article_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}achats_details_commande WHERE Id = %d", (int) $article_id));
    }

    private static function is_offer($article) {
        return (int) ISPAG_Projet_Repository::get_is_qotation_by_deal_id((int) $article->hubspot_deal_id) === 1;
    }

    /** Pourquoi un compte limité à ses articles ne peut pas modifier celui-ci : '' (il peut), not_yours, order ou purchase. */
    public static function lock_reason($article_id, $user_id) {
        $article = self::article($article_id);
        if (!$article || !user_can($user_id, 'create_articles') || (int) ($article->created_by ?? 0) !== (int) $user_id) return 'not_yours';
        if (!self::is_offer($article)) return 'order';
        $state  = self::state($article_id);
        $status = $state['status'] ?? '';
        if ($status === 'approved') return '';
        // Après le changement autorisé, l'article reste bloqué même si la demande d'achat n'est pas encore refaite
        if ($status === 'used') return empty($article->DemandeAchatOk) && time() < (int) $state['until'] ? '' : 'purchase';
        return empty($article->DemandeAchatOk) ? '' : 'purchase';
    }

    public static function refusal_message($article_id, $user_id) {
        switch (self::lock_reason($article_id, $user_id)) {
            case 'order':
                return __('This item belongs to an order: contact ISPAG to change it.', 'creation-reservoir');
            case 'purchase':
                return __('Editing locked: ISPAG has started processing the price of this item.', 'creation-reservoir');
        }
        return __('You can only edit the articles you created.', 'creation-reservoir');
    }

    /** L'article vient d'être enregistré : le crayon disparaît tout de suite, même si les dernières requêtes passent encore. */
    public static function just_saved($article_id) {
        $state = self::state($article_id);
        return ($state['status'] ?? '') === 'used' && !empty($state['saved']);
    }

    /** Premier changement après l'accord d'ISPAG, puis enregistrement de l'article : le blocage revient. */
    public static function on_modified($article_id, $what = 'updated') {
        $article_id = (int) $article_id;
        $state  = $article_id ? self::state($article_id) : [];
        $status = $state['status'] ?? '';
        if (!$status) return;
        if ($what === 'deleted') { self::put($article_id, []); return; }
        if (!in_array($status, ['approved', 'used'], true) || !ISPAG_Capabilities::edits_own_articles_only()) return;

        $now = time();
        $was_approved = $status === 'approved';
        if ($was_approved) $state = ['status' => 'used', 'until' => $now + self::FITTINGS_WINDOW] + $state;
        if (in_array($what, ['updated', 'tank'], true) && empty($state['saved'])) {
            $state['saved'] = true;
            $state['until'] = min((int) $state['until'], $now + self::SAVE_GRACE);
        }
        self::put($article_id, $state);
        if (!$was_approved) return;

        global $wpdb;
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}achats_details_commande SET DemandeAchatOk = NULL WHERE Id = %d", $article_id));
        $article = self::article($article_id);
        if (!$article) return;
        $lines = [
            sprintf(__('%1$s changed the reopened item "%2$s" (%3$s).', 'creation-reservoir'), esc_html(self::name(get_current_user_id())), esc_html(self::title($article)), esc_html(self::project_name($article))),
            '<strong>' . esc_html__('The purchase request must be reviewed: the item is marked "To order" again.', 'creation-reservoir') . '</strong>',
            self::purchases_html($article_id),
            esc_html__('Generating the request again resets the purchase price and the status of the existing purchase, but does not update its quantity: check it.', 'creation-reservoir'),
        ];
        self::notify(
            array_merge([(int) ($state['by'] ?? 0)], self::staff_ids(get_current_user_id(), $article)),
            sprintf(__('🔁 Purchase request to review: %s', 'creation-reservoir'), self::title($article)),
            $lines, $article
        );
    }

    /* ---------- Suppression par le client ---------- */

    /**
     * Ce que le client supprime avec son article : l'article, ses propres sous-articles et les lignes ajoutées automatiquement avec le réservoir
     * (isolation, soudure, capots : linked_tank, sans auteur). Refus si ISPAG y a ajouté une ligne ou un document : son travail serait perdu.
     * @return array ['ids' => int[] (l'article en dernier), 'error' => string]
     */
    public static function deletion_plan($article_id, $user_id) {
        global $wpdb;
        $article_id = (int) $article_id;
        $refuse = function ($message) { return ['ids' => [], 'error' => $message]; };

        if (self::lock_reason($article_id, $user_id) !== '' || self::just_saved($article_id)) {
            return $refuse(self::just_saved($article_id) ? __('Editing locked: ISPAG has started processing the price of this item.', 'creation-reservoir') : self::refusal_message($article_id, $user_id));
        }
        // Carnet d'entretien : ajouté par le site au premier réservoir, il porte le nom du client mais n'est pas de lui
        $logbook = class_exists('ISPAG_Tank_Logbook_Article') ? (int) get_option(ISPAG_Tank_Logbook_Article::OPTION, 0) : 0;
        if ($logbook && (int) self::article($article_id)->IdArticleStandard === $logbook) {
            return $refuse(__('This item was added by ISPAG: contact ISPAG to remove it.', 'creation-reservoir'));
        }

        $table  = $wpdb->prefix . 'achats_details_commande';
        $ids    = [$article_id];
        $reopened = in_array(self::state($article_id)['status'] ?? '', ['approved', 'used'], true);
        $blocked  = __('ISPAG has already worked on this item (added items or documents): contact ISPAG to remove it.', 'creation-reservoir');
        do {
            $in   = implode(',', $ids);
            $rows = (array) $wpdb->get_results("SELECT * FROM {$table} WHERE (IdArticleMaster IN ({$in}) OR linked_tank IN ({$in})) AND Id NOT IN ({$in})");
            foreach ($rows as $row) {
                $author    = (int) ($row->created_by ?? 0);
                $automatic = !$author && (int) $row->linked_tank === $article_id;
                if ($author !== (int) $user_id && !$automatic) return $refuse($blocked);
                if (!empty($row->DemandeAchatOk) && !$reopened) return $refuse(__('Editing locked: ISPAG has started processing the price of this item.', 'creation-reservoir'));
                array_unshift($ids, (int) $row->Id);
            }
        } while ($rows);

        $marks = implode(',', array_fill(0, count($ids), '%s'));
        $others_documents = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}achats_historique WHERE Historique IN ({$marks}) AND IdUser <> %d",
            array_merge(array_map('strval', $ids), [(int) $user_id])
        ));
        return $others_documents ? $refuse($blocked) : ['ids' => $ids, 'error' => ''];
    }

    /** À appeler AVANT la suppression ; la fonction renvoyée, appelée après, prévient ISPAG que les achats liés n'ont plus d'article (null si aucun achat). */
    public static function deletion_notice($article_id) {
        if (!self::purchases($article_id)) return null;
        $article = self::article($article_id);
        $html    = self::purchases_html($article_id);
        $by      = (int) (self::state($article_id)['by'] ?? 0);
        return function () use ($article, $html, $by) {
            self::notify(
                array_merge([$by], self::staff_ids(get_current_user_id(), $article)),
                sprintf(__('🗑️ Purchase to cancel, item deleted: %s', 'creation-reservoir'), self::title($article)),
                [
                    sprintf(__('%1$s deleted the reopened item "%2$s" (%3$s).', 'creation-reservoir'), esc_html(self::name(get_current_user_id())), esc_html(self::title($article)), esc_html(self::project_name($article))),
                    '<strong>' . esc_html__('The linked purchases are not deleted: cancel or correct them.', 'creation-reservoir') . '</strong>',
                    $html,
                ],
                $article
            );
        };
    }

    /* ---------- Textes et destinataires ---------- */

    private static function title($article) {
        return trim(wp_strip_all_tags(stripslashes((string) $article->Article))) ?: '#' . (int) $article->Id;
    }

    private static function project_name($article) {
        $purchase = ISPAG_Project_Phase_Resolver::get_purchase((int) $article->hubspot_deal_id);
        return trim(wp_strip_all_tags((string) ($purchase->ObjetCommande ?? ''))) ?: '#' . (int) $article->hubspot_deal_id;
    }

    private static function name($user_id) {
        $u = get_userdata((int) $user_id);
        return $u ? $u->display_name : '#' . (int) $user_id;
    }

    private static function date($timestamp) {
        return wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $timestamp);
    }

    private static function staff_ids($requester_id, $article) {
        return ISPAG_Offer_Request::recipient_ids($requester_id, ISPAG_Project_Phase_Resolver::get_purchase((int) $article->hubspot_deal_id));
    }

    private static function notify(array $user_ids, $title, array $lines, $article, $to_customer = false) {
        $user_ids = array_values(array_unique(array_filter(array_map('intval', $user_ids))));
        if (!$user_ids || !class_exists('ISPAG_Notifications_Manager')) return false;
        $types = ISPAG_Notifications_Manager::get_available_notification_types();
        // Le type fixe le droit exigé du destinataire : « drawing_to_approve » est le type existant ouvert aux clients (view_projects)
        $type = $to_customer ? 'drawing_to_approve' : (isset($types['offer_requested']) ? 'offer_requested' : 'article_changed_by_other');
        $deal_id = (int) $article->hubspot_deal_id;
        return ISPAG_Notifications_Manager::send(
            $user_ids, $type, $title, implode('<br><br>', array_filter($lines)), 'project-detail/' . $deal_id, (int) $article->Id,
            ['deal_id' => $deal_id, 'actor_id' => get_current_user_id(), 'channels' => ['crm', 'push', 'mail']]
        );
    }

    /** Achats liés à l'article et à ses sous-articles (isolation, soudure…). */
    private static function purchases($article_id) {
        global $wpdb;
        $p = $wpdb->prefix;
        return (array) $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT h.Id, h.RefCommande, f.company_name, e.Etat, e.ClassCss
             FROM {$p}achats_details_commande d
             JOIN {$p}achats_articles_cmd_fournisseurs l ON l.IdCommandeClient = d.Id
             JOIN {$p}achats_commande_liste_fournisseurs h ON h.Id = l.IdCommande
             LEFT JOIN {$p}ispag_companies f ON f.Id = h.IdFournisseur
             LEFT JOIN {$p}achats_etat_commandes_fournisseur e ON e.Id = h.EtatCommande
             WHERE d.Id = %d OR d.IdArticleMaster = %d OR d.linked_tank = %d
             ORDER BY h.Id",
            $article_id, $article_id, $article_id
        ));
    }

    /** État des achats liés, pour ISPAG seulement ; ceux qui sont déjà chez le fournisseur sont signalés. */
    private static function purchases_html($article_id) {
        $rows = self::purchases($article_id);
        if (!$rows) return esc_html__('No purchase is linked to this item.', 'creation-reservoir');
        $lines = [];
        $sent  = false;
        foreach ($rows as $r) {
            $at_supplier = !in_array((string) $r->ClassCss, self::NOT_AT_SUPPLIER, true);
            $sent = $sent || $at_supplier;
            $lines[] = '- ' . ($at_supplier ? '⚠️ ' : '') . esc_html(implode(' · ', array_filter([
                (string) $r->company_name, (string) $r->RefCommande, $r->Etat ? __($r->Etat, 'creation-reservoir') : '',
            ])));
        }
        $warning = $sent ? '<strong>⚠️ ' . esc_html__('A purchase has already been sent to the supplier: inform the supplier of any change.', 'creation-reservoir') . '</strong><br>' : '';
        return $warning . esc_html__('Linked purchases:', 'creation-reservoir') . '<br>' . implode('<br>', $lines);
    }

    /* ---------- Ligne de l'article ---------- */

    /** Bandeau sous l'article : blocage et demande pour le client, demande à traiter pour ISPAG. Vide dans les autres cas. */
    public static function note_html($article_id) {
        $user_id = get_current_user_id();
        $state   = self::state($article_id);
        $status  = $state['status'] ?? '';

        if (ISPAG_Capabilities::can_manage_project_actions($user_id)) {
            if (!in_array($status, ['requested', 'approved'], true)) return '';
            $article = self::article($article_id);
            if (!$article || !self::is_offer($article)) return '';
            if ($status === 'approved') {
                return self::note($article_id, '🔓', __('Reopened for the customer until their next save.', 'creation-reservoir'), __('Lock again', 'creation-reservoir'), 'lock');
            }
            $details = '<strong>' . esc_html(sprintf(__('%1$s asks to change "%2$s".', 'creation-reservoir'), self::name($state['user']), self::title($article))) . '</strong><br>'
                . nl2br(esc_html($state['message'])) . '<br><br>' . self::purchases_html($article_id);
            return self::note($article_id, '✋', sprintf(__('%1$s asks to change this item (%2$s).', 'creation-reservoir'), self::name($state['user']), self::date($state['time'])), __('Answer', 'creation-reservoir'), 'decide', $details);
        }

        if (!ISPAG_Capabilities::edits_own_articles_only($user_id)) return '';
        $reason = self::lock_reason($article_id, $user_id);
        if ($reason === 'not_yours') return '';
        if ($reason === 'order') return self::note($article_id, '🔒', self::refusal_message($article_id, $user_id));
        if ($reason === '' && $status === 'approved') {
            return self::note($article_id, '🔓', __('ISPAG has reopened this item. Change the fittings and heat exchangers first, then the item itself: it locks again as soon as you save it.', 'creation-reservoir'));
        }
        if ($reason === '' && $status === 'used' && empty($state['saved'])) {
            return self::note($article_id, '🔓', sprintf(__('Item open until %s, or until you save it.', 'creation-reservoir'), wp_date(get_option('time_format'), (int) $state['until'])));
        }
        if ($reason === '' && !self::just_saved($article_id)) return '';
        $locked = __('Editing locked: ISPAG has started processing the price of this item.', 'creation-reservoir');
        if ($status === 'requested') {
            return self::note($article_id, '🔒', $locked . ' ' . sprintf(__('Your request was sent on %s, ISPAG will answer you.', 'creation-reservoir'), self::date($state['time'])));
        }
        if ($status === 'refused') {
            $locked .= ' ' . __('ISPAG has declined your request.', 'creation-reservoir') . (($state['answer'] ?? '') !== '' ? ' « ' . $state['answer'] . ' »' : '');
        }
        // Destinataires tous en vacances programmées : la fenêtre annonce leur date de retour avant l'envoi
        $article = self::article($article_id);
        return self::note($article_id, '🔒', $locked, __('Ask to change it', 'creation-reservoir'), 'request',
            esc_html(ISPAG_Offer_Request::return_notice(self::staff_ids($user_id, $article), (int) $article->hubspot_deal_id)));
    }

    /** $details : HTML déjà échappé. htmlspecialchars et non esc_attr, qui n'encode pas deux fois : le message du client redeviendrait du HTML. */
    private static function note($article_id, $icon, $text, $button = '', $do = '', $details = '') {
        return '<div class="ispag-lock-note" data-article-id="' . (int) $article_id . '"><span>' . $icon . ' ' . esc_html($text) . '</span>'
            . ($button !== '' ? ' <button type="button" class="ispag-btn ispag-btn-secondary-outlined ispag-lock-btn" data-do="' . esc_attr($do) . '" data-details="' . htmlspecialchars($details, ENT_QUOTES, 'UTF-8') . '">' . esc_html($button) . '</button>' : '')
            . '</div>';
    }

    public static function enqueue() {
        if (!is_user_logged_in() || (!ISPAG_Capabilities::edits_own_articles_only() && !ISPAG_Capabilities::can_manage_project_actions())) return;
        $rel = '../assets/js/edit-unlock.js';
        wp_enqueue_script('ispag-edit-unlock', plugin_dir_url(__FILE__) . $rel, ['jquery'], (int) @filemtime(plugin_dir_path(__FILE__) . $rel), true);
        wp_localize_script('ispag-edit-unlock', 'ispag_edit_unlock', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE),
            'max'      => self::MAX_MESSAGE_LENGTH,
        ]);
    }

    /* ---------- AJAX ---------- */

    private static function posted_message() {
        $message = isset($_POST['message']) ? trim(sanitize_textarea_field(wp_unslash($_POST['message']))) : '';
        return function_exists('mb_substr') ? mb_substr($message, 0, self::MAX_MESSAGE_LENGTH) : substr($message, 0, self::MAX_MESSAGE_LENGTH);
    }

    public static function ajax_request() {
        check_ajax_referer(self::NONCE, 'security');
        $user_id    = get_current_user_id();
        $article_id = (int) ($_POST['article_id'] ?? 0);
        $message    = self::posted_message();
        $article    = self::article($article_id);
        $locked     = $article && ISPAG_Capabilities::edits_own_articles_only($user_id) && ISPAG_Capabilities::can_access_project((int) $article->hubspot_deal_id, $user_id)
            && (self::lock_reason($article_id, $user_id) === 'purchase' || (self::lock_reason($article_id, $user_id) === '' && self::just_saved($article_id)));
        if (!$locked) {
            wp_send_json_error(['message' => __('This item cannot be reopened. Reload the page.', 'creation-reservoir')], 403);
        }
        if ((self::state($article_id)['status'] ?? '') === 'requested') {
            wp_send_json_error(['message' => __('Your request has already been sent.', 'creation-reservoir')]);
        }
        if ($message === '') {
            wp_send_json_error(['message' => __('Describe what you want to change.', 'creation-reservoir')]);
        }

        $user = get_userdata($user_id);
        $sent = self::notify(
            self::staff_ids($user_id, $article),
            sprintf(__('✋ Change requested: %s', 'creation-reservoir'), self::title($article)),
            [
                sprintf(__('%1$s (%2$s) asks to change the item "%3$s" of the offer "%4$s".', 'creation-reservoir'), esc_html(self::name($user_id)), esc_html($user->user_email), esc_html(self::title($article)), esc_html(self::project_name($article))),
                '<strong>' . esc_html__('Message', 'creation-reservoir') . ' :</strong><br>' . nl2br(esc_html($message)),
                self::purchases_html($article_id),
                esc_html__('Open the offer to allow or decline: the request is shown under the item.', 'creation-reservoir'),
            ],
            $article
        );
        if (!$sent) {
            wp_send_json_error(['message' => __('The notification service is not available. Please try again later.', 'creation-reservoir')]);
        }
        self::put($article_id, ['status' => 'requested', 'user' => $user_id, 'time' => time(), 'message' => $message]);
        $notice = ISPAG_Offer_Request::return_notice(self::staff_ids($user_id, $article), (int) $article->hubspot_deal_id);
        wp_send_json_success(['html' => self::note_html($article_id), 'message' => trim(__('Your request has been sent to ISPAG.', 'creation-reservoir') . ' ' . $notice)]);
    }

    public static function ajax_decide() {
        check_ajax_referer(self::NONCE, 'security');
        $article_id = (int) ($_POST['article_id'] ?? 0);
        $decision   = sanitize_key($_POST['decision'] ?? '');
        $article    = self::article($article_id);
        $state      = self::state($article_id);
        if (!$article || !ISPAG_Capabilities::can_manage_project_actions() || !ISPAG_Capabilities::can_access_project((int) $article->hubspot_deal_id)) {
            wp_send_json_error(['message' => __('You do not have the necessary rights for this action.', 'creation-reservoir')], 403);
        }
        $expected = $decision === 'lock' ? 'approved' : 'requested';
        if (!in_array($decision, ['approve', 'refuse', 'lock'], true) || ($state['status'] ?? '') !== $expected || !self::is_offer($article)) {
            wp_send_json_error(['message' => __('This request has already been handled. Reload the page.', 'creation-reservoir')]);
        }
        if ($decision === 'lock') {
            self::put($article_id, []);
            wp_send_json_success(['html' => '', 'message' => __('The item is locked again.', 'creation-reservoir')]);
        }

        $approved = $decision === 'approve';
        $answer   = self::posted_message();
        self::put($article_id, ['status' => $approved ? 'approved' : 'refused', 'by' => get_current_user_id(), 'answer' => $answer] + $state);

        $title = self::title($article);
        $told  = self::notify(
            [(int) $state['user']],
            sprintf($approved ? __('🔓 You can change your item: %s', 'creation-reservoir') : __('🔒 Change declined: %s', 'creation-reservoir'), $title),
            [
                esc_html(sprintf($approved
                    ? __('ISPAG has reopened the item "%1$s" of the offer "%2$s". Change the fittings and heat exchangers first, then the item itself: it locks again as soon as you save it.', 'creation-reservoir')
                    : __('ISPAG has declined your request to change the item "%1$s" of the offer "%2$s".', 'creation-reservoir'), $title, self::project_name($article))),
                $answer !== '' ? '<strong>' . esc_html__('Message', 'creation-reservoir') . ' :</strong><br>' . nl2br(esc_html($answer)) : '',
            ],
            $article, true
        );
        $done = $approved ? __('The item is reopened for the customer.', 'creation-reservoir') : __('The request is declined.', 'creation-reservoir');
        wp_send_json_success([
            'html'    => self::note_html($article_id),
            'message' => $done . ($told ? '' : ' ' . __('The customer could not be notified: tell them yourself.', 'creation-reservoir')),
        ]);
    }
}
