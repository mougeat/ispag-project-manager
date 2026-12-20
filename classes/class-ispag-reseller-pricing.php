<?php
defined('ABSPATH') || exit;

/**
 * Prix revendeur : un contact d'une entreprise « revendeur » (interrupteur de la fiche entreprise, ispag-crm) calcule
 * lui-même son prix d'achat d'un réservoir sur mesure de son offre, puis le « reporte » dans l'article.
 * Le prix reporté est indicatif jusqu'à la validation d'ISPAG.
 *
 * Calcul, uniquement côté serveur, à partir de ce qui est enregistré (rien n'est lu dans la requête à part l'article) :
 *   coût complet du réservoir = prix d'achat net du simulateur (tarif du fournisseur de l'article)
 *                               + dédouanement (fournisseur en EUR) + transport (fournisseur à transport automatique,
 *                               tranches de 1000 L entamées, au moins le minimum du fournisseur : ce réservoir seul)
 *   prix du réservoir         = coût complet × coefficient « coût complet » × (coefficient du projet ÷ coefficient standard),
 *                               jamais sous le plancher de marge (réglage « Minimum margin »)
 *   prix brut de la ligne     = prix du réservoir + sous-articles (soudure, isolation sur site, accessoires…) au prix du projet
 *   prix revendeur            = prix brut × (1 − rabais du projet, repris de l'entreprise)
 *
 * Le navigateur du revendeur ne reçoit que le prix brut, le rabais et le prix revendeur : jamais le prix d'achat,
 * le fournisseur, le coût complet ni la marge.
 *
 * Report : prix de vente de la ligne = prix brut (prix manuel), rabais = rabais du projet, colonne reseller_price_status = 1
 * (à valider). ISPAG valide avec la pastille de la ligne (droit manage_order) : statut 2.
 */
class ISPAG_Reseller_Pricing {

    const COL        = 'reseller_price_status';
    const COL_OPTION = 'ispag_reseller_price_column';
    const NONCE      = 'ispag_reseller_price';

    const STATUS_NONE      = 0;
    const STATUS_PENDING   = 1;
    const STATUS_VALIDATED = 2;

    public static function init() {
        add_action('wp_ajax_ispag_reseller_price', [self::class, 'ajax_price']);
        add_action('wp_ajax_ispag_reseller_report_price', [self::class, 'ajax_report']);
        add_action('wp_ajax_ispag_reseller_validate_price', [self::class, 'ajax_validate']);
        add_action('ispag_render_reseller_price_block', [self::class, 'render_block']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_script']);
        add_filter('ispag_full_cost_tank_price', [self::class, 'filter_tank_price'], 10, 2);
    }

    /** Employé ISPAG (administrateur, ou manage_order sans rôle ingénieur / client). */
    public static function is_staff($user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        return class_exists('ISPAG_Change_Notifier') ? ISPAG_Change_Notifier::is_ispag_member($user_id) : user_can($user_id, 'manage_options');
    }

    /**
     * Script du bloc revendeur et de la pastille de validation. Fichier séparé : la fenêtre article est injectée par innerHTML,
     * qui n'exécute pas les <script> en ligne.
     */
    public static function enqueue_script() {
        if (!is_user_logged_in() || (!self::is_reseller() && !self::is_staff())) return;
        $file = plugin_dir_path(__FILE__) . '../assets/js/reseller-price.js';
        wp_enqueue_script('ispag-reseller-price', plugin_dir_url(__FILE__) . '../assets/js/reseller-price.js', [], file_exists($file) ? filemtime($file) : false, true);
        wp_localize_script('ispag-reseller-price', 'ispagResellerPrice', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE),
            'texts'    => [
                'discount'  => __('Gross price %1$s, your discount %2$s %%', 'creation-reservoir'),
                'pending'   => __('Price reported, waiting for validation by ISPAG.', 'creation-reservoir'),
                'save'      => __('Save the tank first, then calculate the price.', 'creation-reservoir'),
                'validated' => __('Reseller price validated', 'creation-reservoir'),
            ],
        ]);
    }

    // ------------------------------------------------------------------ qui

    /** Contact d'une entreprise revendeur (filtre d'ispag-crm) ; jamais un employé ISPAG (un ingénieur ou un client l'est, même avec manage_order). */
    public static function is_reseller($user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        if ($user_id <= 0 || self::is_staff($user_id)) return false;
        return (bool) apply_filters('ispag_user_is_reseller', false, $user_id);
    }

    // ------------------------------------------------------------------ colonne de statut

    private static function articles_table() {
        global $wpdb;
        return $wpdb->prefix . 'achats_details_commande';
    }

    public static function has_column() {
        static $has = null;
        if ($has !== null) return $has;
        if (get_option(self::COL_OPTION) !== '1') {
            global $wpdb;
            $t = self::articles_table();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
                if (!$wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE '" . self::COL . "'")) {
                    $wpdb->query("ALTER TABLE {$t} ADD COLUMN `" . self::COL . "` tinyint(1) NOT NULL DEFAULT 0");
                }
                if ($wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE '" . self::COL . "'")) {
                    update_option(self::COL_OPTION, '1', true);
                }
            }
        }
        $has = get_option(self::COL_OPTION) === '1';
        return $has;
    }

    public static function status($article_id) {
        if (!self::has_column()) return self::STATUS_NONE;
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT `' . self::COL . '` FROM ' . self::articles_table() . ' WHERE Id = %d', (int) $article_id));
    }

    // ------------------------------------------------------------------ contrôle d'accès

    /**
     * Article du revendeur courant : réservoir principal d'une offre (pas encore en commande) dont il est contact,
     * ou dont l'entreprise est la sienne.
     * @return object|WP_Error ligne (Id, hubspot_deal_id, Qty)
     */
    private static function reseller_article($article_id) {
        if (!self::is_reseller()) {
            return new WP_Error('forbidden', __('Unauthorized', 'creation-reservoir'));
        }
        global $wpdb;
        $a = $wpdb->get_row($wpdb->prepare(
            'SELECT Id, hubspot_deal_id, Qty, Type, IdArticleMaster FROM ' . self::articles_table() . ' WHERE Id = %d',
            (int) $article_id
        ));
        if (!$a || (int) $a->Type !== 1 || (int) $a->IdArticleMaster > 0) {
            return new WP_Error('not_found', __('Save the tank first, then calculate the price.', 'creation-reservoir'));
        }
        $deal = $wpdb->get_row($wpdb->prepare(
            "SELECT isQotation, AssociatedCompanyID FROM {$wpdb->prefix}achats_liste_commande WHERE hubspot_deal_id = %d LIMIT 1",
            (int) $a->hubspot_deal_id
        ));
        if (!$deal) {
            return new WP_Error('forbidden', __('Unauthorized', 'creation-reservoir'));
        }
        $user_id  = get_current_user_id();
        $companies = class_exists('ISPAG_Crm_Reseller') ? ISPAG_Crm_Reseller::companies_of_user($user_id) : [(int) get_user_meta($user_id, 'ispag_company_id', true)];
        $is_owner  = ISPAG_Projet_Repository::is_user_project_owner((int) $a->hubspot_deal_id, $user_id)
            || in_array((int) $deal->AssociatedCompanyID, array_filter(array_map('intval', $companies)), true);
        if (!$is_owner) {
            return new WP_Error('forbidden', __('Unauthorized', 'creation-reservoir'));
        }
        if ((int) $deal->isQotation !== 1) {
            return new WP_Error('locked', __('This project is already an order: the price can no longer be changed here.', 'creation-reservoir'));
        }
        return $a;
    }

    // ------------------------------------------------------------------ calcul (serveur seulement)

    /**
     * @return array{gross:float,discount:float,net:float,incomplete:int}|WP_Error
     */
    public static function compute($article_id) {
        global $wpdb;
        $article_id = (int) $article_id;
        if (!class_exists('ISPAG_Tank_Pricing') || !method_exists('ISPAG_Tank_Pricing', 'purchase_net_for_article')) {
            return new WP_Error('unavailable', __('Price calculation unavailable.', 'creation-reservoir'));
        }
        $p = ISPAG_Tank_Pricing::purchase_net_for_article($article_id);
        if (!$p || $p['net'] <= 0) {
            return new WP_Error('no_price', __('No price could be calculated for this tank. ISPAG will send you a price.', 'creation-reservoir'));
        }

        $deal_id = (int) $wpdb->get_var($wpdb->prepare('SELECT hubspot_deal_id FROM ' . self::articles_table() . ' WHERE Id = %d', $article_id));
        $tank    = self::tank_price((float) $p['net'], (int) $p['supplier_id'], (float) $p['volume'], $deal_id)['price'];

        $subs = self::sub_articles_total($article_id);

        $gross    = round($tank + $subs, 0);
        $discount = (float) apply_filters('ispag_get_project_discount', null, $deal_id);
        $discount = ($discount > 0 && $discount < 100) ? $discount : 0.0;
        return [
            'gross'      => $gross,
            'discount'   => $discount,
            'net'        => round($gross * (1 - $discount / 100), 2),
            'incomplete' => (int) $p['incomplete'],
        ];
    }

    /**
     * Prix de vente d'un réservoir seul, nouvelle formule (partenaires et ISPAG, décision de Cyril du 18.12.2026) :
     *   coût complet = prix d'achat net du simulateur + dédouanement (fournisseur en EUR) + transport (fournisseur à transport
     *                  automatique, tranches de 1000 L entamées, au moins le minimum du fournisseur : ce réservoir seul)
     *   prix         = coût complet × coefficient « coût complet » × (coefficient du projet ÷ coefficient standard),
     *                  jamais sous le plancher de marge.
     * Aussi servi au tank-builder par le filtre ispag_full_cost_tank_price (prix indicatif de la fenêtre réservoir).
     * @return array{price:float,full:float,purchase:float,customs:float,transport:float,ratio:float,floor_applied:bool}
     */
    public static function tank_price($net, $supplier_id, $volume, $deal_id = 0) {
        global $wpdb;
        $currency = strtoupper(trim((string) $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->prefix}ispag_companies_meta WHERE company_id = %d AND meta_key = 'ispag_supplier_currency' ORDER BY meta_id DESC LIMIT 1",
            (int) $supplier_id
        ))));
        if ($currency === '') $currency = 'CHF';
        $purchase  = (float) $net;
        $converted = false;
        if ($currency === 'EUR' && class_exists('ISPAG_Currency_Rate') && ISPAG_Currency_Rate::is_active()) {
            $purchase  = ISPAG_Currency_Rate::convert($purchase, 'EUR');
            $converted = true;
        }
        $customs   = $currency === 'EUR' ? $purchase * ISPAG_Full_Cost_Pricing::customs_rate() / 100 : 0.0;
        $transport = 0.0;
        if ($volume > 0 && in_array((int) $supplier_id, ISPAG_Full_Cost_Pricing::transport_supplier_ids(), true)) {
            $transport = max(ceil($volume / 1000) * ISPAG_Full_Cost_Pricing::transport_rate(), ISPAG_Full_Cost_Pricing::transport_minimum((int) $supplier_id));
            if ($currency === 'EUR' && class_exists('ISPAG_Currency_Rate')) {
                $transport = ISPAG_Currency_Rate::convert($transport, 'EUR');
            }
        }
        $full = $purchase + $customs + $transport;

        // Coefficient du projet (repris de l'entreprise) par rapport au coefficient standard, comme le calcul des lignes
        $ratio        = 1.0;
        $std_coef     = (float) get_option('wpcb_sales_coef');
        $project_coef = $std_coef;
        if ((int) $deal_id > 0) {
            $c = (float) $wpdb->get_var($wpdb->prepare("SELECT sales_coef FROM {$wpdb->prefix}achats_liste_commande WHERE hubspot_deal_id = %d", (int) $deal_id));
            if ($c > 0 && $std_coef > 0) { $project_coef = $c; $ratio = $c / $std_coef; }
        }

        $price = $full * ISPAG_Full_Cost_Pricing::coef() * $ratio;
        // Plancher de marge (pas pour un coût en EUR non converti : il serait surévalué)
        $floor_applied = false;
        $margin = ISPAG_Full_Cost_Pricing::min_margin();
        if ($margin > 0 && !($currency === 'EUR' && !$converted)) {
            $floor = $full / (1 - $margin / 100);
            if ($floor > $price) { $price = $floor; $floor_applied = true; }
        }
        return [
            'price' => $price, 'full' => $full, 'purchase' => $purchase, 'customs' => $customs,
            'transport' => $transport, 'ratio' => $ratio, 'floor_applied' => $floor_applied,
            'currency' => $converted ? 'CHF' : $currency, 'converted' => $converted, 'original' => (float) $net,
            'coef' => ISPAG_Full_Cost_Pricing::coef(), 'project_coef' => $project_coef, 'std_coef' => $std_coef,
        ];
    }

    /** Sous-articles d'un réservoir (soudure sur site, isolation sur site, accessoires…) : prix du projet, sans rabais, × quantité. */
    public static function sub_articles_total($article_id) {
        global $wpdb;
        $subs = 0.0;
        if ((int) $article_id <= 0 || !class_exists('ISPAG_Article_Pricing')) return $subs;
        $pricing = new ISPAG_Article_Pricing();
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT Id, Qty FROM ' . self::articles_table() . ' WHERE IdArticleMaster = %d', (int) $article_id)) as $sub) {
            $subs += (float) $pricing->calculate_total_sales_price((int) $sub->Id) * max(1, (int) $sub->Qty);
        }
        return $subs;
    }

    /** Filtre ispag_full_cost_tank_price : $args = [net, supplier_id, volume, deal_id, article_id]. */
    public static function filter_tank_price($value, $args) {
        $a = (array) $args;
        if ((float) ($a['net'] ?? 0) <= 0) return $value;
        $r = self::tank_price((float) $a['net'], (int) ($a['supplier_id'] ?? 0), (float) ($a['volume'] ?? 0), (int) ($a['deal_id'] ?? 0));
        // Avec article_id : sous-articles du réservoir enregistré, comme le prix du partenaire (décision de Cyril du 18.12.2026)
        $r['subs'] = self::sub_articles_total((int) ($a['article_id'] ?? 0));
        // Détail du calcul au survol de la calculatrice (fenêtre réservoir, équipe ISPAG)
        $r['detail'] = ISPAG_Full_Cost_Pricing::detail_text($r + [
            'total' => $r['price'] + $r['subs'],
            'floor' => !empty($r['floor_applied']) ? $r['price'] : 0,
            'floor_skipped_eur' => ($r['currency'] ?? '') === 'EUR',
        ]);
        return $r;
    }

    /** Réponse envoyée au navigateur du revendeur : uniquement son prix. */
    private static function public_result(array $r) {
        $out = [
            'gross'    => $r['gross'],
            'discount' => $r['discount'],
            'net'      => $r['net'],
            'currency' => trim((string) get_option('wpcb_currency')) ?: 'CHF',
        ];
        if ($r['incomplete'] > 0) {
            $out['warning'] = __('Some items of this tank have no price yet: ISPAG will complete the price when validating it.', 'creation-reservoir');
        }
        return $out;
    }

    // ------------------------------------------------------------------ AJAX

    public static function ajax_price() {
        check_ajax_referer(self::NONCE, 'nonce');
        $a = self::reseller_article(absint($_POST['article_id'] ?? 0));
        if (is_wp_error($a)) wp_send_json_error(['message' => $a->get_error_message()]);
        $r = self::compute((int) $a->Id);
        if (is_wp_error($r)) wp_send_json_error(['message' => $r->get_error_message()]);
        wp_send_json_success(self::public_result($r) + ['status' => self::status((int) $a->Id)]);
    }

    public static function ajax_report() {
        check_ajax_referer(self::NONCE, 'nonce');
        $a = self::reseller_article(absint($_POST['article_id'] ?? 0));
        if (is_wp_error($a)) wp_send_json_error(['message' => $a->get_error_message()]);
        if (!self::has_column()) wp_send_json_error(['message' => __('Price calculation unavailable.', 'creation-reservoir')]);
        // Recalculé ici : le prix envoyé par le navigateur n'est jamais utilisé
        $r = self::compute((int) $a->Id);
        if (is_wp_error($r)) wp_send_json_error(['message' => $r->get_error_message()]);

        global $wpdb;
        $data = ['sales_price' => $r['gross'], 'is_manual_price' => 1, 'discount' => $r['discount'], self::COL => self::STATUS_PENDING];
        if ($wpdb->update(self::articles_table(), $data, ['Id' => (int) $a->Id]) === false) {
            wp_send_json_error(['message' => __('Save failed.', 'creation-reservoir')]);
        }
        if (class_exists('ISPAG_Logger')) {
            ISPAG_Logger::get_instance()->log_db_change('reseller_pricing', self::articles_table(), 'RESELLER_PRICE_REPORTED', ['article_id' => (int) $a->Id, 'data' => $data], get_current_user_id());
        }
        do_action('ispag_article_modified', (int) $a->Id);
        do_action('ispag_reseller_price_reported', (int) $a->Id, (int) $a->hubspot_deal_id, $r);
        wp_send_json_success(self::public_result($r) + ['status' => self::STATUS_PENDING]);
    }

    public static function ajax_validate() {
        check_ajax_referer(self::NONCE, 'nonce');
        if (!current_user_can('manage_order') || !self::is_staff()) wp_send_json_error(['message' => __('Unauthorized', 'creation-reservoir')], 403);
        $id = absint($_POST['article_id'] ?? 0);
        if (!$id || self::status($id) !== self::STATUS_PENDING) wp_send_json_error(['message' => __('Nothing to validate.', 'creation-reservoir')]);
        global $wpdb;
        $wpdb->update(self::articles_table(), [self::COL => self::STATUS_VALIDATED], ['Id' => $id]);
        if (class_exists('ISPAG_Logger')) {
            ISPAG_Logger::get_instance()->log_db_change('reseller_pricing', self::articles_table(), 'RESELLER_PRICE_VALIDATED', ['article_id' => $id], get_current_user_id());
        }
        wp_send_json_success(['status' => self::STATUS_VALIDATED]);
    }

    // ------------------------------------------------------------------ affichage

    /** Pastille de la ligne (page projet, équipe ISPAG) : prix revendeur à valider (clic = valider) ou validé. */
    public static function line_flag($article) {
        $status = (int) ($article->{self::COL} ?? -1);
        if ($status < 0) $status = self::status((int) $article->Id);
        if ($status === self::STATUS_PENDING) {
            $label = __('Reseller price to validate (indicative). Click to validate it.', 'creation-reservoir');
            if (!self::is_staff()) $label = __('Reseller price to validate (indicative)', 'creation-reservoir');
            return '<i class="fas fa-user-tag ispag-price-flag ispag-reseller-validate" role="button" tabindex="0" style="color:#dc2626;margin-right:4px;cursor:pointer" data-article-id="' . (int) $article->Id . '" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '"></i>';
        }
        if ($status === self::STATUS_VALIDATED) {
            $label = __('Reseller price validated', 'creation-reservoir');
            return '<i class="fas fa-user-check ispag-price-flag" style="color:#16a34a;margin-right:4px" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '"></i>';
        }
        return '';
    }


    /** Bloc « Votre prix d'achat » de la fenêtre réservoir (revendeur seulement). */
    public static function render_block($article_id) {
        if (!self::is_reseller()) return;
        $article_id = (int) $article_id;
        $status = $article_id > 0 ? self::status($article_id) : 0;
        ?>
        <div id="ispag-reseller-price" class="detail-block" data-article-id="<?php echo $article_id; ?>"
             style="margin-top:20px;padding:14px;border:1px solid #f0c9c9;background:#fff5f5;border-radius:var(--ispag-btn-border-radius,6px);">
            <h4 style="margin:0 0 8px;color:var(--ispag-red);"><?php esc_html_e('Your purchase price (indicative, excl. VAT)', 'creation-reservoir'); ?></h4>
            <div class="ispag-rp-result" style="font-size:20px;font-weight:700;color:var(--ispag-red,#c0392b);">---</div>
            <div class="ispag-rp-detail" style="font-size:12px;color:#555;"></div>
            <div class="ispag-rp-msg" style="font-size:12px;color:#b45309;margin-top:4px;" aria-live="polite"></div>
            <div class="ispag-rp-status" style="font-size:12px;margin-top:4px;">
                <?php if ($status === self::STATUS_PENDING): ?>
                    <span style="color:#b45309;"><?php esc_html_e('Price reported, waiting for validation by ISPAG.', 'creation-reservoir'); ?></span>
                <?php elseif ($status === self::STATUS_VALIDATED): ?>
                    <span style="color:#16a34a;"><?php esc_html_e('Price validated by ISPAG.', 'creation-reservoir'); ?></span>
                <?php endif; ?>
            </div>
            <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;">
                <?php // Un seul bouton : le calcul inscrit le prix dans l'article (décision de Cyril, 16.12.2026) ?>
                <button type="button" class="button button-primary ispag-rp-report"><?php esc_html_e('Calculate my price', 'creation-reservoir'); ?></button>
            </div>
            <small style="display:block;color:#666;margin-top:8px;"><?php esc_html_e('Calculated on the saved tank (dimensions, connections, insulation, welding): save your changes first. Indicative price until ISPAG validates it.', 'creation-reservoir'); ?></small>
        </div>
        <?php
    }
}
