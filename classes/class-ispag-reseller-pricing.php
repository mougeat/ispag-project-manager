<?php
defined('ABSPATH') || exit;

/**
 * Prix revendeur : un contact d'une entreprise « revendeur » (interrupteur de la fiche entreprise, ispag-crm)
 * voit son prix d'achat d'un réservoir sur mesure de son offre. Le prix est calculé et inscrit dans l'article à chaque enregistrement
 * du réservoir par le revendeur, sans bouton (décision de Cyril, 25.12.2026). Il est indicatif jusqu'à la validation d'ISPAG.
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
 * Report : prix de vente de la ligne = prix brut (prix manuel), rabais = rabais du projet au premier report (ensuite celui de la ligne),
 * colonne reseller_price_status = 1 (à valider). ISPAG valide avec la pastille de la ligne (droit manage_order) : statut 2.
 * Toute modification du réservoir par un revendeur (dimensions, piquages, échangeurs, sous-articles, quantité…) remet le statut à 1.
 * Prix saisi à la main par ISPAG (différent du dernier prix inscrit, colonne reseller_price_reported) : jamais remplacé, mais à revalider.
 * Aucun prix calculable après une modification : le prix de la ligne passe à 0, à compléter par ISPAG.
 */
class ISPAG_Reseller_Pricing {

    const COL          = 'reseller_price_status';
    const COL_REPORTED = 'reseller_price_reported';
    const COL_OPTION   = 'ispag_reseller_price_column';
    const COL_VERSION  = '2';   // 2 : colonne reseller_price_reported
    const NONCE        = 'ispag_reseller_price';

    const STATUS_NONE      = 0;
    const STATUS_PENDING   = 1;
    const STATUS_VALIDATED = 2;

    public static function init() {
        add_action('wp_ajax_ispag_reseller_price', [self::class, 'ajax_price']);
        // Après l'enregistrement complet (isolation, soudure et accessoires automatiques compris) ; priorité 100 : après les autres traitements
        add_action('ispag_article_modified', [self::class, 'on_article_modified'], 100, 2);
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
                'pending'   => __('Indicative price, waiting for validation by ISPAG.', 'creation-reservoir'),
                'by_ispag'  => __('Price validated by ISPAG.', 'creation-reservoir'),
                'save'      => __('The price appears once the tank is saved.', 'creation-reservoir'),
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
        if (get_option(self::COL_OPTION) !== self::COL_VERSION) {
            global $wpdb;
            $t = self::articles_table();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
                if (!$wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE '" . self::COL . "'")) {
                    $wpdb->query("ALTER TABLE {$t} ADD COLUMN `" . self::COL . "` tinyint(1) NOT NULL DEFAULT 0");
                }
                if (!$wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE '" . self::COL_REPORTED . "'")) {
                    $wpdb->query("ALTER TABLE {$t} ADD COLUMN `" . self::COL_REPORTED . "` decimal(12,2) DEFAULT NULL");
                }
                if ($wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE '" . self::COL . "'") && $wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE '" . self::COL_REPORTED . "'")) {
                    update_option(self::COL_OPTION, self::COL_VERSION, true);
                }
            }
        }
        $has = get_option(self::COL_OPTION) === self::COL_VERSION;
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
            'SELECT * FROM ' . self::articles_table() . ' WHERE Id = %d',
            (int) $article_id
        ));
        if (!$a || (int) $a->Type !== 1 || (int) $a->IdArticleMaster > 0) {
            return new WP_Error('not_found', __('The price appears once the tank is saved.', 'creation-reservoir'));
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
        // Rabais du projet ; une fois le prix inscrit, celui de la ligne (ISPAG a pu l'adapter)
        $row      = self::has_column() ? $wpdb->get_row($wpdb->prepare('SELECT discount, `' . self::COL . '` AS st FROM ' . self::articles_table() . ' WHERE Id = %d', $article_id)) : null;
        $discount = $row && (int) $row->st > 0 ? (float) $row->discount : (float) apply_filters('ispag_get_project_discount', null, $deal_id);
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

    /**
     * Prix du cadre « Votre prix d'achat ». Prix déjà inscrit (à valider, validé, ou saisi par ISPAG) : celui de la ligne.
     * Sinon le prix est calculé ; il est inscrit tout de suite si c'est un revendeur qui a créé l'article (réservoirs d'avant le report automatique).
     */
    public static function ajax_price() {
        check_ajax_referer(self::NONCE, 'nonce');
        $a = self::reseller_article(absint($_POST['article_id'] ?? 0));
        if (is_wp_error($a)) wp_send_json_error(['message' => $a->get_error_message()]);

        $status = self::status((int) $a->Id);
        if ($status === self::STATUS_NONE && !self::is_ispag_price($a) && self::is_reseller((int) ($a->created_by ?? 0))) {
            self::refresh_price($a);
            $a = self::reseller_article((int) $a->Id);
            if (is_wp_error($a)) wp_send_json_error(['message' => $a->get_error_message()]);
            $status = self::status((int) $a->Id);
        }
        if ($status === self::STATUS_NONE && !self::is_ispag_price($a)) {
            $r = self::compute((int) $a->Id);
            if (is_wp_error($r)) wp_send_json_error(['message' => $r->get_error_message()]);
            wp_send_json_success(self::public_result($r) + ['status' => $status]);
        }

        $gross = (float) $a->sales_price;
        if ($gross <= 0) {
            wp_send_json_error(['message' => __('No price could be calculated for this tank. ISPAG will send you a price.', 'creation-reservoir')]);
        }
        $discount = (float) $a->discount;
        $incomplete = 0;
        if ($status === self::STATUS_PENDING && !self::is_ispag_price($a)) {
            $r = self::compute((int) $a->Id);
            $incomplete = is_wp_error($r) ? 0 : $r['incomplete'];
        }
        wp_send_json_success(self::public_result([
            'gross' => $gross, 'discount' => $discount, 'net' => round($gross * (1 - $discount / 100), 2), 'incomplete' => $incomplete,
        ]) + ['status' => $status]);
    }

    // ------------------------------------------------------------------ report automatique

    /**
     * Prix de la ligne saisi à la main par ISPAG : prix manuel différent du dernier prix inscrit pour le revendeur.
     * Statut posé avant la colonne reseller_price_reported (valeur inconnue) : considéré comme le prix du revendeur.
     */
    private static function is_ispag_price($a) {
        if ((int) ($a->is_manual_price ?? 0) !== 1 || (float) $a->sales_price <= 0) return false;
        $reported = $a->{self::COL_REPORTED} ?? null;
        if ($reported === null) return (int) ($a->{self::COL} ?? 0) === self::STATUS_NONE;
        return abs((float) $reported - (float) $a->sales_price) >= 0.01;
    }

    /** Un revendeur vient de modifier un article : nouveau prix inscrit, et à (re)valider par ISPAG. */
    public static function on_article_modified($article_id, $what = 'updated') {
        if ($what === 'deleted' || (int) $article_id <= 0 || !self::is_reseller()) return;
        self::refresh_after_change((int) $article_id);
    }

    /** Même chose à partir de l'article modifié ou de l'un de ses sous-articles. Sans effet pour ISPAG et hors d'une offre du revendeur. */
    public static function refresh_after_change($article_id) {
        if (!self::has_column() || !self::is_reseller()) return;
        // Une erreur de calcul ne doit jamais faire échouer l'enregistrement du réservoir
        global $wpdb;
        $a = null;
        try {
            $master = (int) $wpdb->get_var($wpdb->prepare('SELECT IdArticleMaster FROM ' . self::articles_table() . ' WHERE Id = %d', (int) $article_id));
            $a = self::reseller_article($master > 0 ? $master : (int) $article_id);
            if (!is_wp_error($a)) self::refresh_price($a);
        } catch (\Throwable $e) {
            error_log('[ISPAG reseller pricing] ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            // La validation, elle, ne survit pas à une modification
            if ($a && !is_wp_error($a)) $wpdb->update(self::articles_table(), [self::COL => self::STATUS_PENDING], ['Id' => (int) $a->Id]);
        }
    }

    private static function refresh_price($a) {
        if (!self::has_column()) return;
        global $wpdb;
        if (self::is_ispag_price($a)) {
            // Prix d'ISPAG gardé, validation retirée ; 0 = « rien d'inscrit pour le revendeur », le prix reste reconnu comme celui d'ISPAG
            $data = [self::COL => self::STATUS_PENDING, self::COL_REPORTED => 0];
        } else {
            $r = self::compute((int) $a->Id);
            if (is_wp_error($r)) {
                if ($r->get_error_code() === 'no_price') {
                    // L'ancien prix ne correspond plus au réservoir : 0, à compléter par ISPAG
                    $data = ['sales_price' => 0, 'is_manual_price' => 1, self::COL => self::STATUS_PENDING, self::COL_REPORTED => 0];
                } else {
                    $data = [self::COL => self::STATUS_PENDING];   // calcul indisponible : le prix reste, sans validation
                }
            } else {
                $data = ['sales_price' => $r['gross'], 'is_manual_price' => 1, 'discount' => $r['discount'], self::COL => self::STATUS_PENDING, self::COL_REPORTED => $r['gross']];
            }
        }
        $done = $wpdb->update(self::articles_table(), $data, ['Id' => (int) $a->Id]);
        if ($done === false) {
            error_log('[ISPAG reseller pricing] article ' . (int) $a->Id . ' : ' . $wpdb->last_error);
            return;
        }
        if (class_exists('ISPAG_Article_Pricing')) ISPAG_Article_Pricing::forget_last_total();
        if ($done && class_exists('ISPAG_Logger')) {
            ISPAG_Logger::get_instance()->log_db_change('reseller_pricing', self::articles_table(), 'RESELLER_PRICE_REPORTED', ['article_id' => (int) $a->Id, 'data' => $data], get_current_user_id());
        }
    }

    public static function ajax_validate() {
        check_ajax_referer(self::NONCE, 'nonce');
        if (!current_user_can('manage_order') || !self::is_staff()) wp_send_json_error(['message' => __('Unauthorized', 'creation-reservoir')], 403);
        $id = absint($_POST['article_id'] ?? 0);
        if (!$id || self::status($id) !== self::STATUS_PENDING) wp_send_json_error(['message' => __('Nothing to validate.', 'creation-reservoir')]);
        global $wpdb;
        $price = (float) $wpdb->get_var($wpdb->prepare('SELECT sales_price FROM ' . self::articles_table() . ' WHERE Id = %d', $id));
        if ($price <= 0) wp_send_json_error(['message' => __('This article has no price: enter one before validating.', 'creation-reservoir')]);
        // Le revendeur a pu modifier le réservoir depuis l'affichage de la page : on ne valide que le prix que l'on a sous les yeux
        if (!isset($_POST['price']) || abs((float) $_POST['price'] - $price) >= 0.01) {
            wp_send_json_error(['message' => __('The price has changed since this page was displayed: reload the page before validating.', 'creation-reservoir')]);
        }
        $wpdb->update(self::articles_table(), [self::COL => self::STATUS_VALIDATED], ['Id' => $id]);
        if (class_exists('ISPAG_Logger')) {
            ISPAG_Logger::get_instance()->log_db_change('reseller_pricing', self::articles_table(), 'RESELLER_PRICE_VALIDATED', ['article_id' => $id], get_current_user_id());
        }
        wp_send_json_success(['status' => self::STATUS_VALIDATED]);
    }

    // ------------------------------------------------------------------ affichage

    private static function recorded_price($article_id) {
        global $wpdb;
        return (float) $wpdb->get_var($wpdb->prepare('SELECT sales_price FROM ' . self::articles_table() . ' WHERE Id = %d', $article_id));
    }

    /** Pastille de la ligne (page projet, équipe ISPAG) : prix revendeur à valider (clic = valider) ou validé. */
    public static function line_flag($article) {
        $status = (int) ($article->{self::COL} ?? -1);
        if ($status < 0) $status = self::status((int) $article->Id);
        if ($status === self::STATUS_PENDING) {
            $label = __('Reseller price to validate (indicative). Click to validate it.', 'creation-reservoir');
            if (!self::is_staff()) $label = __('Reseller price to validate (indicative)', 'creation-reservoir');
            return '<i class="fas fa-user-tag ispag-price-flag ispag-reseller-validate" role="button" tabindex="0" style="color:#dc2626;margin-right:4px;cursor:pointer" data-article-id="' . (int) $article->Id . '" data-price="' . esc_attr((string) self::recorded_price((int) $article->Id)) . '" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '"></i>';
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
                    <span style="color:#b45309;"><?php esc_html_e('Indicative price, waiting for validation by ISPAG.', 'creation-reservoir'); ?></span>
                <?php elseif ($status === self::STATUS_VALIDATED): ?>
                    <span style="color:#16a34a;"><?php esc_html_e('Price validated by ISPAG.', 'creation-reservoir'); ?></span>
                <?php endif; ?>
            </div>
            <small style="display:block;color:#666;margin-top:8px;"><?php esc_html_e('The price is recalculated each time the tank is saved (dimensions, connections, insulation, welding). Any change must be validated again by ISPAG.', 'creation-reservoir'); ?></small>
        </div>
        <?php
    }
}
