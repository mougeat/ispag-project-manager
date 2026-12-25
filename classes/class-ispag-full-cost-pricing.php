<?php
defined('ABSPATH') || exit;

/**
 * Prix de vente « coût complet » : calcul de TEST. Choix de la formule : droit use_full_cost_pricing ; comparaison seule : rôle « vente_ispag ».
 *
 * Le prix officiel (clients, offres, PDF, tableau de bord) reste l'ancien calcul de ISPAG_Article_Pricing.
 * Ce calcul n'est jamais enregistré : il n'est exécuté que sur demande (bouton du bloc « Project Dashboard »),
 * le temps d'une requête AJAX, en activant un drapeau que ISPAG_Article_Pricing::calculate_sales_price() lit.
 *
 * Coût complet d'un article = prix d'achat (remise fournisseur déduite)
 *                           + dédouanement estimé (commande en EUR : taux × achat)
 *                           + transport estimé (fournisseur à transport automatique : tranches de 1000 L entamées de la cuve × tarif)
 * Prix de vente = coût complet × coefficient « coût complet » (2,5 = 60 % de marge sur le prix de vente).
 *
 * Taux de dédouanement et tarif de transport : ceux de ISPAG Achats (Purchase settings) tant que les réglages
 * « coût complet » valent 0. Les articles à prix standard (liste de prix) et les prix manuels ne changent pas.
 * Aucune conversion de devise n'est appliquée (comme l'ancien calcul).
 */
class ISPAG_Full_Cost_Pricing {

    const OPT_COEF      = 'ispag_full_cost_coef';
    const OPT_CUSTOMS   = 'ispag_full_cost_customs';
    const OPT_TRANSPORT = 'ispag_full_cost_transport';
    const OPT_MIN_MARGIN = 'ispag_min_margin';
    const DEFAULT_MIN_MARGIN = 20;
    const DEFAULT_COEF  = 2.6;
    const NONCE         = 'ispag_full_cost_preview';

    const COL_OPTION    = 'ispag_full_cost_column';

    /** Vrai seulement pendant le calcul de comparaison. */
    private static $active = false;
    /** Vrai pendant la comparaison : la case « formule coût complet » des articles est alors ignorée (ancien calcul = vraiment l'ancien). */
    private static $forced = false;
    /** Case « formule coût complet » par article (mémorisée pour la durée de la requête). */
    private static $flag_cache = [];

    public static function init() {
        self::ensure_column();
        add_action('wp_ajax_ispag_full_cost_preview', [self::class, 'ajax_preview']);
        add_action('wp_ajax_ispag_full_cost_apply', [self::class, 'ajax_apply']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_script']);
    }

    public static function enqueue_script() {
        if (!self::can_compare()) {
            return;
        }
        $file = plugin_dir_path(__FILE__) . '../assets/js/full-cost-preview.js';
        wp_enqueue_script('ispag-full-cost-preview', plugin_dir_url(__FILE__) . '../assets/js/full-cost-preview.js', [], file_exists($file) ? filemtime($file) : false, true);
    }

    public static function is_active() {
        return self::$active;
    }

    /** Colonne `use_full_cost` des lignes de projet (créée au besoin, une seule vérification tant qu'elle existe). */
    public static function ensure_column() {
        global $wpdb;
        if (get_option(self::COL_OPTION) === '1') {
            return;
        }
        $t = $wpdb->prefix . 'achats_details_commande';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return;
        }
        if (!$wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE 'use_full_cost'")) {
            $wpdb->query("ALTER TABLE {$t} ADD COLUMN `use_full_cost` tinyint(1) NOT NULL DEFAULT 0");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE 'use_full_cost'")) {
            update_option(self::COL_OPTION, '1', true);
        }
    }

    public static function has_column() {
        static $has = null;
        if ($has === null) {
            if (get_option(self::COL_OPTION) !== '1') {
                self::ensure_column();
            }
            $has = get_option(self::COL_OPTION) === '1';
        }
        return $has;
    }

    /** La case « formule coût complet » est-elle cochée sur cette ligne elle-même ? */
    public static function own_flag($article_id) {
        global $wpdb;
        if (!self::has_column()) {
            return false;
        }
        return (int) $wpdb->get_var($wpdb->prepare("SELECT use_full_cost FROM " . self::articles_table() . " WHERE Id = %d", (int) $article_id)) === 1;
    }

    /**
     * Ligne calculée avec la formule coût complet : case cochée sur la ligne ou sur son article principal (les sous-articles suivent),
     * ou règle de prix par fournisseur (voir by_rule : chaque ligne selon son propre fournisseur et sa propre date de création).
     */
    public static function flagged($article_id) {
        global $wpdb;
        $id = (int) $article_id;
        if (self::$forced || $id <= 0) {
            return false;
        }
        if (!isset(self::$flag_cache[$id])) {
            $ticked = false;
            if (self::has_column()) {
                $r = $wpdb->get_row($wpdb->prepare(
                    "SELECT d.use_full_cost AS own, m.use_full_cost AS master FROM " . self::articles_table() . " d
                     LEFT JOIN " . self::articles_table() . " m ON m.Id = d.IdArticleMaster WHERE d.Id = %d", $id
                ));
                $ticked = $r && ((int) $r->own === 1 || (int) $r->master === 1);
            }
            self::$flag_cache[$id] = $ticked || self::by_rule($id);
        }
        return self::$flag_cache[$id];
    }

    // ------------------------------------------------------------------ règle de prix par fournisseur (1er janvier 2027)

    const OPT_RULE_SUPPLIERS = 'ispag_full_cost_rule_suppliers';
    const OPT_RULE_FROM      = 'ispag_full_cost_rule_from';
    const DEFAULT_RULE_FROM  = '2027-01-01';

    /** Mémoire de by_rule() pour la durée de la requête. */
    private static $rule_cache = [];

    /**
     * Fournisseurs dont les articles créés à partir de la date d'entrée en vigueur suivent la formule coût complet (décision de Cyril du 18.12.2026 :
     * TML pour tout le monde, Diem et les autres gardent l'ancien calcul). Tant que le réglage n'a jamais été enregistré : les fournisseurs
     * dont le nom contient « TML ».
     * @return int[]
     */
    public static function rule_supplier_ids() {
        static $ids = null;
        if ($ids !== null) return $ids;
        $saved = get_option(self::OPT_RULE_SUPPLIERS, null);
        if (is_array($saved)) {
            return $ids = array_values(array_filter(array_map('intval', $saved)));
        }
        global $wpdb;
        $found = $wpdb->get_col("SELECT Id FROM {$wpdb->prefix}ispag_companies WHERE isSupplier = 1 AND company_name LIKE '%TML%'");
        return $ids = array_values(array_filter(array_map('intval', (array) $found)));
    }

    /** Date d'entrée en vigueur (AAAA-MM-JJ) : les articles créés ce jour-là ou après suivent la règle. */
    public static function rule_from() {
        $v = trim((string) get_option(self::OPT_RULE_FROM, self::DEFAULT_RULE_FROM));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : self::DEFAULT_RULE_FROM;
    }

    /** La nouvelle règle est-elle en vigueur aujourd'hui (date atteinte, au moins un fournisseur choisi) ? */
    public static function rule_in_force() {
        return current_time('Y-m-d') >= self::rule_from() && self::rule_supplier_ids() !== [];
    }

    /**
     * Projet créé avant l'entrée en vigueur de la règle ? Une offre transformée compte à la date de l'offre (la transformation met
     * date_creation à aujourd'hui) ; une duplication compte à la date de la copie. Date inconnue : considéré comme ancien (la comparaison reste affichée).
     */
    public static function project_before_rule($deal_id) {
        global $wpdb;
        $created = ISPAG_Offer_Conversion_Check::offer_date($deal_id) ?: (string) $wpdb->get_var($wpdb->prepare(
            "SELECT date_creation FROM {$wpdb->prefix}achats_liste_commande WHERE hubspot_deal_id = %d LIMIT 1", (int) $deal_id
        ));
        return substr($created, 0, 10) < self::rule_from();
    }

    /** Les données d'une ligne (fournisseur, date de création, standard) tombent-elles sous la règle ? */
    public static function rule_matches($supplier_id, $created_at, $standard_id) {
        $standard_id = (int) $standard_id;
        if ($standard_id > 0 && $standard_id !== 595) return false;              // articles standard (prix de liste) : jamais
        if (!in_array((int) $supplier_id, self::rule_supplier_ids(), true)) return false;
        $date = substr((string) $created_at, 0, 10);
        return $date !== '' && $date > '1971' && $date >= self::rule_from();      // article créé avant la date : il garde son prix
    }

    /** La ligne suit-elle la règle de prix par fournisseur ? Fournisseur relu à chaque calcul (changer TML pour Diem repasse à l'ancien calcul). */
    public static function by_rule($article_id) {
        global $wpdb;
        $id = (int) $article_id;
        if ($id <= 0) return false;
        if (!isset(self::$rule_cache[$id])) {
            $r = $wpdb->get_row($wpdb->prepare(
                "SELECT IdFournisseur, created_at, IdArticleStandard FROM " . self::articles_table() . " WHERE Id = %d", $id
            ));
            self::$rule_cache[$id] = $r ? self::rule_matches($r->IdFournisseur, $r->created_at, $r->IdArticleStandard) : false;
        }
        return self::$rule_cache[$id];
    }

    /** Nom du fournisseur (détail au survol). */
    public static function supplier_name($supplier_id) {
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare("SELECT company_name FROM {$wpdb->prefix}ispag_companies WHERE Id = %d", (int) $supplier_id));
    }

    /** Réglages de la règle (section « Full-cost sales price » d'ISPAG Settings). */
    public static function render_rule_settings() {
        global $wpdb;
        $suppliers = (array) $wpdb->get_results("SELECT Id, company_name FROM {$wpdb->prefix}ispag_companies WHERE isSupplier = 1 AND company_name IS NOT NULL AND company_name <> '' ORDER BY company_name ASC");
        $chosen    = self::rule_supplier_ids();
        echo '<table class="form-table">';
        echo '<tr><th scope="row"><label for="' . esc_attr(self::OPT_RULE_FROM) . '">' . esc_html__('New price rule: in force from', 'creation-reservoir') . '</label></th><td>'
            . '<input type="date" name="' . esc_attr(self::OPT_RULE_FROM) . '" id="' . esc_attr(self::OPT_RULE_FROM) . '" value="' . esc_attr(self::rule_from()) . '">'
            . '<p class="description">' . esc_html__('Articles created on or after this date (new article, duplicated article, duplicated project) and bought from a supplier ticked below are calculated with the full-cost formula, for all customers. Articles created before keep their price. Standard articles (price list) and manual prices are not affected.', 'creation-reservoir') . '</p></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('New price rule: suppliers', 'creation-reservoir') . '</th><td>'
            . '<input type="hidden" name="ispag_rule_suppliers_sent" value="1">'
            . '<div style="max-height:220px;overflow:auto;border:1px solid #ccd0d4;padding:6px 10px;background:#fff;max-width:420px">';
        foreach ($suppliers as $s) {
            echo '<label style="display:block"><input type="checkbox" name="' . esc_attr(self::OPT_RULE_SUPPLIERS) . '[]" value="' . (int) $s->Id . '"'
                . checked(in_array((int) $s->Id, $chosen, true), true, false) . '> ' . esc_html($s->company_name) . '</label>';
        }
        if (!$suppliers) echo '<em>' . esc_html__('No supplier found.', 'creation-reservoir') . '</em>';
        echo '</div><p class="description">' . esc_html__('The supplier chosen on the article is read at each calculation: changing it changes the rule. Each sub-article follows its own supplier and creation date.', 'creation-reservoir') . '</p></td></tr>';
        echo '</table>';
    }

    /** Enregistrement des réglages de la règle (appelé par ISPAG_Settings::handle_save). */
    public static function save_rule_settings() {
        if (isset($_POST[self::OPT_RULE_FROM])) {
            $d = sanitize_text_field(wp_unslash($_POST[self::OPT_RULE_FROM]));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) update_option(self::OPT_RULE_FROM, $d);
        }
        if (!empty($_POST['ispag_rule_suppliers_sent'])) {
            $ids = array_values(array_unique(array_filter(array_map('absint', (array) ($_POST[self::OPT_RULE_SUPPLIERS] ?? [])))));
            update_option(self::OPT_RULE_SUPPLIERS, $ids);   // tableau vide = aucun fournisseur (le repli « TML » ne joue plus)
        }
    }

    /** Lu par ISPAG_Article_Pricing::calculate_sales_price() : formule coût complet pour cette ligne ? */
    public static function applies($article_id) {
        return self::$active || self::flagged($article_id);
    }

    /** Choisir la formule coût complet : droit use_full_cost_pricing (page ISPAG Rights ; donné à l'administrateur à l'ajout). Filtre ispag_full_cost_preview_allowed gardé. */
    public static function can_preview() {
        return (bool) apply_filters('ispag_full_cost_preview_allowed', current_user_can('use_full_cost_pricing'));
    }

    /** Comparaison (lecture seule) : droit use_full_cost_pricing et rôle « vente_ispag ». L'application des prix reste réservée à can_preview(). */
    public static function can_compare() {
        if (self::can_preview()) {
            return true;
        }
        $user = wp_get_current_user();
        return $user && $user->exists() && in_array('vente_ispag', (array) $user->roles, true);
    }

    /** Réglage général (section « Orders and prices » d'ISPAG Settings) : option => [libellé, type, défaut, aide]. */
    public static function general_fields() {
        return [
            self::OPT_COEF => ['Sales coefficient, full-cost formula', 'number', self::DEFAULT_COEF, 'Sales price = full cost (purchase + customs + transport) × this coefficient, for the articles ticked “Full-cost formula” and in the comparison of the Project Dashboard. 2.5 gives a 60 % margin on the sales price, 2.6 gives 61.5 %, 2.8 gives 64 %. Changing it changes the price of all these articles at once, also in existing projects.'],
            self::OPT_MIN_MARGIN => ['Minimum margin on the sales price (%)', 'number', self::DEFAULT_MIN_MARGIN, 'Floor for every automatically priced line (also with a reseller coefficient): the price is never below full cost ÷ (1 − this margin). 20 gives a price of at least 1.25 × full cost. 0 = no floor. Not applied to manual prices, and not applied to a supplier in EUR as long as the EUR → CHF rate is 1 (the cost would be overstated).'],
        ];
    }

    /** Coûts de la formule coût complet (section « Full-cost sales price »). */
    public static function cost_fields() {
        return [
            self::OPT_CUSTOMS => ['Full-cost customs rate (%)', 'number', 0, '0 = use the rate of the purchase orders (ISPAG Settings → Purchase settings). Applied to purchases in EUR only.'],
            self::OPT_TRANSPORT => ['Full-cost transport per 1000 L', 'number', 0, '0 = use the transport rate of the purchase orders (Purchase settings). One truck per supplier order: started 1000 L slices of the order volume, at least the minimum set on the supplier page, spread over the tanks by volume. In EUR for suppliers in EUR (converted with the EUR → CHF rate). Only for the suppliers with automatic transport.'],
        ];
    }

    /** Tous les réglages de la formule (enregistrement des réglages). */
    public static function fields() {
        return self::general_fields() + self::cost_fields();
    }

    public static function coef() {
        $v = (float) get_option(self::OPT_COEF, self::DEFAULT_COEF);
        return $v > 0 ? $v : self::DEFAULT_COEF;
    }

    /** Marge minimale sur le prix de vente, en % (0 = pas de plancher). */
    public static function min_margin() {
        $v = (float) get_option(self::OPT_MIN_MARGIN, self::DEFAULT_MIN_MARGIN);
        return ($v > 0 && $v < 100) ? $v : 0.0;
    }

    /**
     * Plancher de prix d'une ligne : coût complet de l'article et de ses sous-articles achetés ÷ (1 − marge minimale).
     * 0 = pas de plancher (réglage à 0, aucun achat, ou coût en EUR non converti donc surévalué).
     * @param int   $article_id article principal
     * @param array $sub_rows   lignes des sous-articles (Id, Qty)
     */
    public static function price_floor($article_id, array $sub_rows = []) {
        $margin = self::min_margin();
        if ($margin <= 0) return 0.0;
        $cost = 0.0;
        $items = [[(int) $article_id, 1]];
        foreach ($sub_rows as $sub) $items[] = [(int) $sub->Id, max(1, (int) $sub->Qty)];
        foreach ($items as [$id, $qty]) {
            $b = self::breakdown($id);
            if (!empty($b['error']) || $b['full'] <= 0) continue;
            if ($b['currency'] === 'EUR') return 0.0;   // taux EUR → CHF non appliqué : coût surévalué, pas de plancher
            $cost += $b['full'] * $qty;
        }
        return $cost > 0 ? $cost / (1 - $margin / 100) : 0.0;
    }

    /** Vrai si le plancher n'a pas pu s'appliquer parce qu'un coût (article ou sous-article) est en EUR sans taux de change. */
    public static function floor_skipped_eur($article_id, array $sub_rows = []) {
        if (self::min_margin() <= 0) return false;
        $ids = [(int) $article_id];
        foreach ($sub_rows as $sub) $ids[] = (int) $sub->Id;
        foreach ($ids as $id) {
            $b = self::breakdown($id);
            if (empty($b['error']) && $b['full'] > 0 && $b['currency'] === 'EUR') return true;
        }
        return false;
    }

    /**
     * Lignes du détail après le calcul : plancher de marge (seulement s'il a relevé le prix, ou s'il n'a pas pu s'appliquer)
     * et arrondi au franc (seulement s'il change le montant). Décision de Cyril du 20.12.2026.
     * @param array $p floor (montant du plancher appliqué, 0 sinon), floor_skipped_eur, unrounded (prix avant arrondi)
     */
    public static function floor_and_rounding_lines(array $p, $total) {
        $l = [];
        $margin = self::min_margin();
        // Étapes d'un autre calcul que ce prix (tableau de comparaison…) : ignorées
        $unrounded = isset($p['unrounded']) && abs(round((float) $p['unrounded'], 0) - (float) $total) < 0.005 ? (float) $p['unrounded'] : null;
        if ($unrounded !== null && (float) ($p['floor'] ?? 0) > 0 && abs((float) $p['floor'] - $unrounded) > 0.01) $p['floor'] = 0;
        if ($margin > 0 && (float) ($p['floor'] ?? 0) > 0) {
            $l[] = '↑ ' . sprintf(__('Raised to the floor (minimum margin %1$s %%): %2$s', 'creation-reservoir'), number_format_i18n($margin, 0), self::num($p['floor']));
        } elseif ($margin > 0 && !empty($p['floor_skipped_eur'])) {
            $l[] = __('Floor not applied: purchase in EUR', 'creation-reservoir');
        }
        if ($unrounded !== null && (float) $total > 0 && abs($unrounded - (float) $total) >= 0.005) {
            $l[] = sprintf(__('Rounded to the franc (before: %s)', 'creation-reservoir'), self::num($unrounded));
        }
        return $l;
    }

    public static function customs_rate() {
        $v = (float) get_option(self::OPT_CUSTOMS, 0);
        if ($v > 0) {
            return $v;
        }
        return class_exists('ISPAG_Achat_Settings') ? (float) ISPAG_Achat_Settings::customs_rate() : 10.0;
    }

    public static function transport_rate() {
        $v = (float) get_option(self::OPT_TRANSPORT, 0);
        if ($v > 0) {
            return $v;
        }
        return class_exists('ISPAG_Achat_Settings') ? (float) ISPAG_Achat_Settings::transport_rate() : 250.0;
    }

    /** Montant minimum par transport du fournisseur (fiche fournisseur, meta ispag_supplier_transport_min, devise du fournisseur) ; 0 = pas de minimum. */
    public static function transport_minimum($supplier_id) {
        global $wpdb;
        $v = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->prefix}ispag_companies_meta WHERE company_id = %d AND meta_key = 'ispag_supplier_transport_min' AND TRIM(meta_value) <> '' ORDER BY meta_id DESC LIMIT 1",
            (int) $supplier_id
        ));
        $v = str_replace(',', '.', (string) $v);
        return is_numeric($v) && (float) $v > 0 ? (float) $v : 0.0;
    }

    public static function transport_supplier_ids() {
        return class_exists('ISPAG_Achat_Settings') ? array_map('intval', (array) ISPAG_Achat_Settings::transport_supplier_ids()) : [];
    }

    /**
     * Coût complet unitaire d'un article du projet.
     * @return array{purchase:float,customs:float,transport:float,full:float,currency:string,volume:float,error?:string}
     */
    public static function breakdown($article_id) {
        global $wpdb;
        $out = ['purchase' => 0.0, 'customs' => 0.0, 'transport' => 0.0, 'full' => 0.0, 'currency' => '', 'volume' => 0.0];

        // La devise n'est pas une colonne de la commande : c'est un champ du fournisseur (comme dans ISPAG Achats)
        $wpdb->last_error = '';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT f.UnitPrice, f.Discount, f.IdCommande, c.IdFournisseur,
                    (SELECT m.meta_value FROM {$wpdb->prefix}ispag_companies_meta m
                      WHERE m.company_id = c.IdFournisseur AND m.meta_key = 'ispag_supplier_currency'
                      ORDER BY m.meta_id DESC LIMIT 1) AS Devise
             FROM {$wpdb->prefix}achats_articles_cmd_fournisseurs f
             LEFT JOIN {$wpdb->prefix}achats_commande_liste_fournisseurs c ON c.Id = f.IdCommande
             WHERE f.IdCommandeClient = %d",
            (int) $article_id
        ));
        if ($wpdb->last_error) {
            // Erreur SQL : ne pas la cacher derrière des zéros
            $out['error'] = $wpdb->last_error;
            return $out;
        }
        if (!$row) {
            return $out;
        }

        $unit     = (float) $row->UnitPrice;
        $discount = (float) $row->Discount;
        $purchase = $discount > 0 ? $unit * (1 - $discount / 100) : $unit;
        if ($purchase <= 0) {
            return $out;
        }
        $currency = strtoupper(trim((string) ($row->Devise ?? '')));
        if ($currency === '') {
            $currency = 'CHF';
        }

        // Conversion EUR → CHF (réglage ISPAG Settings ; aucun effet tant que le taux vaut 1), puis dédouanement sur le montant converti
        $out['original']  = $purchase;
        $out['converted'] = false;
        if ($currency === 'EUR' && class_exists('ISPAG_Currency_Rate') && ISPAG_Currency_Rate::is_active()) {
            $purchase         = ISPAG_Currency_Rate::convert($purchase, 'EUR');
            $out['converted'] = true;
        }

        // Dédouanement : comme les achats, seulement pour une commande en EUR
        $customs = $currency === 'EUR' ? $purchase * self::customs_rate() / 100 : 0.0;

        // Transport : un camion par commande fournisseur (comme les achats), seulement pour les fournisseurs à transport automatique.
        // Montant de la commande = max(minimum du fournisseur ; tranches de 1000 L entamées du volume total × tarif), dans la devise
        // du fournisseur (converti en CHF pour un fournisseur en EUR), puis réparti entre les cuves de la commande au prorata du volume.
        $volume    = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT Volume FROM {$wpdb->prefix}achats_tank_dimensions WHERE customerTankId = %d",
            (int) $article_id
        ));
        $transport = 0.0;
        if ($volume > 0 && in_array((int) $row->IdFournisseur, self::transport_supplier_ids(), true)) {
            $order_volume = (float) $wpdb->get_var($wpdb->prepare(
                "SELECT SUM(d.Volume * COALESCE(NULLIF(f2.Qty, 0), 1))
                 FROM {$wpdb->prefix}achats_articles_cmd_fournisseurs f2
                 JOIN {$wpdb->prefix}achats_tank_dimensions d ON d.customerTankId = f2.IdCommandeClient
                 WHERE f2.IdCommande = %d AND UPPER(TRIM(f2.RefSurMesure)) NOT IN ('TRANS', 'DED')",
                (int) $row->IdCommande
            ));
            if ($order_volume < $volume) {
                $order_volume = $volume;   // commande introuvable ou incomplète : au moins cette cuve
            }
            $minimum = self::transport_minimum((int) $row->IdFournisseur);
            $order_transport = max(ceil($order_volume / 1000) * self::transport_rate(), $minimum);
            if ($currency === 'EUR' && class_exists('ISPAG_Currency_Rate')) {
                $order_transport = ISPAG_Currency_Rate::convert($order_transport, 'EUR');
            }
            $transport = $order_transport * $volume / $order_volume;
            $out['min_applied'] = $minimum > ceil($order_volume / 1000) * self::transport_rate();
        }

        $out['purchase']  = $purchase;
        $out['customs']   = $customs;
        $out['transport'] = $transport;
        $out['full']      = $purchase + $customs + $transport;
        $out['currency']  = $out['converted'] ? 'CHF' : $currency;
        $out['volume']    = $volume;
        return $out;
    }

    /**
     * Prix de vente unitaire d'un article non standard (appelé par ISPAG_Article_Pricing::calculate_sales_price
     * pendant le calcul de comparaison seulement).
     */
    public static function price($article_id, $coef_type = 'default') {
        $b = self::breakdown($article_id);
        if ($b['full'] <= 0) {
            return 0;
        }
        $coef = self::coef();

        // Variantes de coefficient (low, revendeur) : même rapport au coefficient standard que dans l'ancien calcul
        $variants = ['low' => 'wpcb_sales_coef_low', 'revendeur' => 'wpcb_sales_coef_offre_revendeur'];
        $std      = (float) get_option('wpcb_sales_coef');
        if (isset($variants[$coef_type]) && $std > 0) {
            $variant = (float) get_option($variants[$coef_type]);
            if ($variant > 0) {
                $coef *= $variant / $std;
            }
        }
        return round($b['full'] * $coef, 2);
    }

    private static function articles_table() {
        global $wpdb;
        return $wpdb->prefix . 'achats_details_commande';
    }

    /**
     * Un article peut passer à la formule « coût complet » seulement s'il est calculé à partir de l'achat :
     * ni prix manuel (il garde la priorité), ni sous-article (il suit son article principal), ni article standard, ni déjà coché.
     * @return array{0:bool,1:string,2:int} [éligible, raison, projet]
     */
    private static function eligibility($article_id) {
        global $wpdb;
        $a = $wpdb->get_row($wpdb->prepare(
            "SELECT Id, hubspot_deal_id, sales_price, is_manual_price, IdArticleMaster, IdArticleStandard, IdFournisseur, created_at" . (self::has_column() ? ', use_full_cost' : ', 0 AS use_full_cost') . " FROM " . self::articles_table() . " WHERE Id = %d",
            (int) $article_id
        ));
        if (!$a) {
            return [false, 'missing', 0];
        }
        $deal = (int) $a->hubspot_deal_id;
        if ((int) $a->is_manual_price === 1) {
            return [false, 'manual', $deal];
        }
        if ((int) $a->IdArticleMaster > 0) {
            return [false, 'sub-article', $deal];
        }
        if ((int) $a->IdArticleStandard > 0 && (int) $a->IdArticleStandard !== 595) {
            return [false, 'standard', $deal];
        }
        if (self::rule_matches($a->IdFournisseur, $a->created_at, $a->IdArticleStandard)) {
            return [false, 'rule', $deal];
        }
        if ((int) $a->use_full_cost === 1) {
            return [false, 'flagged', $deal];
        }
        return [true, '', $deal];
    }

    /** Total brut de la ligne (avant remise client, avec sous-articles et coefficient du projet). */
    private static function gross_total($article_id, $full) {
        return self::run($full, function () use ($article_id) {
            return (float) apply_filters('ispag_calculate_total_sales_price', (int) $article_id, 'default');
        });
    }

    /** Exécute $fn avec le calcul « coût complet » (true) ou l'ancien (false), puis remet l'état d'origine. */
    private static function run($full, callable $fn) {
        $previous = self::$active;
        $was_forced = self::$forced;
        self::$active = (bool) $full;
        self::$forced = true;
        ISPAG_Article_Pricing::forget_last_total();
        try {
            return $fn();
        } finally {
            self::$active = $previous;
            self::$forced = $was_forced;
            ISPAG_Article_Pricing::forget_last_total();
        }
    }

    /** Lignes du projet avec leur prix net unitaire, comme la liste servant au total officiel. */
    private static function lines($deal_id) {
        $repo   = new ISPAG_Article_Repository();
        $groups = current_user_can('navigate_new_project_details_presentation')
            ? $repo->get_optimised_articles_by_deal($deal_id)
            : $repo->get_articles_by_deal($deal_id);
        $lines = [];
        foreach ((array) $groups as $articles) {
            foreach ((array) $articles as $art) {
                if (!is_object($art) || !empty($art->is_variant)) {
                    continue;
                }
                $title = trim(wp_strip_all_tags((string) ($art->Article ?? '')));
                $lines[(int) $art->Id] = [
                    'title' => $title !== '' ? mb_strimwidth($title, 0, 60, '…') : ('#' . (int) $art->Id),
                    'qty'   => (int) ($art->Qty ?? 0),
                    'net'   => (float) ($art->prix_net_calculé ?? 0),
                ];
            }
        }
        return $lines;
    }

    /** Montant réel des lignes transport (TRANS) et dédouanement (DED) des commandes du projet. */
    private static function real_charges($deal_id) {
        global $wpdb;
        $wpdb->last_error = '';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT
                SUM(CASE WHEN f.RefSurMesure = 'TRANS' THEN f.UnitPrice * (1 - COALESCE(f.Discount, 0) / 100) * f.Qty ELSE 0 END) AS transport,
                SUM(CASE WHEN f.RefSurMesure = 'DED'   THEN f.UnitPrice * (1 - COALESCE(f.Discount, 0) / 100) * f.Qty ELSE 0 END) AS customs
             FROM {$wpdb->prefix}achats_articles_cmd_fournisseurs f
             INNER JOIN {$wpdb->prefix}achats_commande_liste_fournisseurs c ON c.Id = f.IdCommande
             WHERE c.hubspot_deal_id = %d",
            (int) $deal_id
        ));
        $out = ['transport' => (float) ($row->transport ?? 0), 'customs' => (float) ($row->customs ?? 0)];
        if ($wpdb->last_error) {
            $out['error'] = $wpdb->last_error;
        }
        return $out;
    }

    /** Compare l'ancien calcul et le calcul « coût complet » sur un projet. */
    public static function compare($deal_id) {
        $deal_id = (int) $deal_id;

        $old_total = self::run(false, function () use ($deal_id) { return (float) ISPAG_Projet_Repository::ispag_calculate_deal_total_sales($deal_id); });
        $old_lines = self::run(false, function () use ($deal_id) { return self::lines($deal_id); });
        $new_total = self::run(true,  function () use ($deal_id) { return (float) ISPAG_Projet_Repository::ispag_calculate_deal_total_sales($deal_id); });
        $new_lines = self::run(true,  function () use ($deal_id) { return self::lines($deal_id); });

        $achat_repo = new ISPAG_Achat_Repository();
        $cost       = (float) $achat_repo->get_purchase_total_by_deal_id(null, $deal_id);

        $rows = [];
        $errors = [];
        $est_customs = 0.0;
        $est_transport = 0.0;
        foreach ($old_lines as $id => $old) {
            $new = $new_lines[$id] ?? null;
            $b   = self::breakdown($id);
            if (!empty($b['error'])) {
                $errors[$b['error']] = true;
            }
            $est_customs   += $b['customs'] * $old['qty'];
            $est_transport += $b['transport'] * $old['qty'];
            [$eligible, $reason] = self::eligibility($id);
            if ($eligible && !empty($b['error'])) {
                $eligible = false;
                $reason   = 'error';
            } elseif ($eligible && $b['full'] <= 0) {
                $eligible = false;
                $reason   = 'no-purchase';
            }
            // Prix brut ancien / nouveau de chaque ligne (seul le prix brut est comparé, décision de Cyril du 18.12.2026)
            $gross_old = self::gross_total($id, false);
            $gross_new = $eligible ? self::gross_total($id, true) : $gross_old;
            $rows[] = [
                'id'        => (int) $id,
                'eligible'  => $eligible,
                'reason'    => $reason,
                'gross_old' => $gross_old,
                'gross_new' => $gross_new,
                'title'     => $old['title'],
                'qty'       => $old['qty'],
                'purchase'  => $b['purchase'],
                'customs'   => $b['customs'],
                'transport' => $b['transport'],
                'currency'  => $b['currency'],
                'original'  => $b['original'] ?? 0.0,
                'converted' => !empty($b['converted']),
                'old'       => $old['net'],
                'new'       => $new ? $new['net'] : 0.0,
            ];
        }

        $real = self::real_charges($deal_id);
        if (!empty($real['error'])) {
            $errors[$real['error']] = true;
        }

        return [
            'old_total'     => $old_total,
            'new_total'     => $new_total,
            'cost'          => $cost,
            'est_customs'   => $est_customs,
            'est_transport' => $est_transport,
            'real'          => $real,
            'rows'          => $rows,
            'errors'        => array_keys($errors),
        ];
    }

    /** Montant pour le détail au survol (texte brut, pas de HTML). */
    private static function num($v) {
        return number_format_i18n((float) $v, 2);
    }

    /**
     * Détail du nouveau calcul, une étape par ligne (texte du « title » de l'icône calculatrice).
     * @param array $p purchase, currency, converted, original, customs, transport, full, coef, ratio, project_coef, std_coef, subs, total
     */
    public static function detail_text(array $p) {
        $cur = (string) ($p['currency'] ?? '');
        $l   = [isset($p['heading']) && $p['heading'] !== '' ? (string) $p['heading'] : __('Full-cost formula (new calculation, test)', 'creation-reservoir')];
        $l[] = sprintf(__('Purchase: %s', 'creation-reservoir'), self::num($p['purchase'] ?? 0) . ($cur !== '' ? ' ' . $cur : '')
            . (!empty($p['converted']) ? ' (' . self::num($p['original'] ?? 0) . ' EUR)' : ''));
        $l[] = '+ ' . sprintf(__('Customs clearance: %s', 'creation-reservoir'), self::num($p['customs'] ?? 0));
        $l[] = '+ ' . sprintf(__('Transport: %s', 'creation-reservoir'), self::num($p['transport'] ?? 0));
        $l[] = '= ' . sprintf(__('Full cost: %s', 'creation-reservoir'), self::num($p['full'] ?? 0));
        $l[] = '× ' . sprintf(__('Coefficient: %s', 'creation-reservoir'), number_format_i18n((float) ($p['coef'] ?? self::coef()), 2));
        $ratio = (float) ($p['ratio'] ?? 1);
        if (abs($ratio - 1) > 0.0001) {
            $l[] = '× ' . sprintf(__('Project coefficient: %s', 'creation-reservoir'),
                number_format_i18n((float) ($p['project_coef'] ?? 0), 2) . ' / ' . number_format_i18n((float) ($p['std_coef'] ?? 0), 2));
        }
        if ((float) ($p['subs'] ?? 0) > 0) {
            $l[] = '+ ' . sprintf(__('Sub-articles: %s', 'creation-reservoir'), self::num($p['subs']));
        }
        $l = array_merge($l, self::floor_and_rounding_lines($p, (float) ($p['total'] ?? 0)));
        if (isset($p['total']) && (float) $p['total'] > 0) {
            $l[] = '= ' . sprintf(__('Gross price: %s', 'creation-reservoir'), self::num($p['total']));
        }
        return implode("\n", $l);
    }

    /** Première ligne du détail : pourquoi la ligne est calculée avec la formule coût complet. */
    public static function rule_heading($article_id) {
        global $wpdb;
        if (!self::by_rule($article_id)) return '';
        $r = $wpdb->get_row($wpdb->prepare('SELECT IdFournisseur, created_at FROM ' . self::articles_table() . ' WHERE Id = %d', (int) $article_id));
        if (!$r) return '';
        return sprintf(
            /* translators: 1: supplier name, 2: creation date of the article */
            __('New price rule (full-cost formula): supplier %1$s, article created on %2$s', 'creation-reservoir'),
            self::supplier_name((int) $r->IdFournisseur),
            date_i18n(get_option('date_format'), strtotime(substr((string) $r->created_at, 0, 10)))
        );
    }

    /** Icône calculatrice avec le détail du calcul au survol. */
    public static function calculator_icon($detail, $style = 'color:#7c3aed;margin-right:4px') {
        return '<i class="fas fa-calculator ispag-price-flag ispag-price-flag--fullcost" style="' . esc_attr($style) . '" title="' . esc_attr($detail)
            . '" aria-label="' . esc_attr($detail) . '"></i>';
    }

    /** Détail du nouveau calcul d'une ligne de projet (achat réel de la commande fournisseur). */
    public static function line_detail($article_id, $total = null) {
        global $wpdb;
        // Plancher et arrondi : étapes réelles du calcul de la ligne qui vient d'être fait, lues avant le calcul des sous-articles qui les remplace
        $parts = class_exists('ISPAG_Article_Pricing') ? ISPAG_Article_Pricing::last_parts_for((int) $article_id) : [];
        $b = self::breakdown($article_id);
        if (!$parts) $parts = ['floor_skipped_eur' => self::min_margin() > 0 && ($b['currency'] ?? '') === 'EUR'];
        $deal_id = (int) $wpdb->get_var($wpdb->prepare('SELECT hubspot_deal_id FROM ' . self::articles_table() . ' WHERE Id = %d', (int) $article_id));
        $project = (float) $wpdb->get_var($wpdb->prepare("SELECT sales_coef FROM {$wpdb->prefix}achats_liste_commande WHERE hubspot_deal_id = %d", $deal_id));
        $std     = (float) get_option('wpcb_sales_coef');
        if ($project <= 0) $project = $std;
        $subs = class_exists('ISPAG_Reseller_Pricing') ? ISPAG_Reseller_Pricing::sub_articles_total((int) $article_id) : 0.0;
        if ($total === null) $total = (float) apply_filters('ispag_calculate_total_sales_price', (int) $article_id, 'default');
        return self::detail_text($b + [
            'heading' => self::rule_heading((int) $article_id),
            'floor' => (float) ($parts['floor'] ?? 0), 'floor_skipped_eur' => !empty($parts['floor_skipped_eur']),
            'unrounded' => $parts['unrounded'] ?? null,
            'coef' => self::coef(), 'ratio' => $std > 0 ? $project / $std : 1.0, 'project_coef' => $project, 'std_coef' => $std,
            'subs' => $subs, 'total' => $total,
        ]);
    }

    private static function money($v) {
        return esc_html(number_format_i18n((float) $v, 2));
    }

    private static function percent($num, $den) {
        return $den > 0 ? esc_html(number_format_i18n($num / $den * 100, 1)) . ' %' : '–';
    }

    /** HTML du résultat de la comparaison. */
    public static function render_result($deal_id) {
        $d = self::compare($deal_id);

        $delta     = $d['new_total'] - $d['old_total'];
        $old_gain  = $d['old_total'] - $d['cost'];
        $new_gain  = $d['new_total'] - $d['cost'];
        $delta_pct = $d['old_total'] > 0 ? ($delta / $d['old_total']) * 100 : 0;

        $h = '';
        if (!empty($d['errors'])) {
            // Erreur SQL : les montants à zéro ne sont pas fiables
            $h .= '<div class="notice notice-error" style="padding:8px;border-left:4px solid #d63638;background:#fcf0f1;margin:8px 0"><strong>'
                . esc_html__('Database error: the amounts below are not reliable.', 'creation-reservoir') . '</strong> '
                . esc_html(implode(' | ', array_slice($d['errors'], 0, 3))) . '</div>';
        }

        $h .= '<table class="widefat striped" style="max-width:640px;margin:8px 0">';
        $h .= '<thead><tr><th></th><th>' . esc_html__('Current calculation', 'creation-reservoir') . '</th><th>' . esc_html__('Full-cost calculation', 'creation-reservoir') . '</th></tr></thead><tbody>';
        $h .= '<tr><td>' . esc_html__('Total Sales', 'creation-reservoir') . '</td><td>' . self::money($d['old_total']) . '</td><td>' . self::money($d['new_total']) . ' (' . ($delta >= 0 ? '+' : '') . esc_html(number_format_i18n($delta_pct, 1)) . ' %)</td></tr>';
        $h .= '<tr><td>' . esc_html__('Total Cost', 'creation-reservoir') . '</td><td>' . self::money($d['cost']) . '</td><td>' . self::money($d['cost']) . '</td></tr>';
        $h .= '<tr><td>' . esc_html__('Project Gain', 'creation-reservoir') . '</td><td>' . self::money($old_gain) . '</td><td>' . self::money($new_gain) . '</td></tr>';
        $h .= '<tr><td>' . esc_html__('Margin %', 'creation-reservoir') . '</td><td>' . self::percent($old_gain, $d['old_total']) . '</td><td>' . self::percent($new_gain, $d['new_total']) . '</td></tr>';
        $h .= '</tbody></table>';

        $h .= '<table class="widefat striped" style="max-width:640px;margin:8px 0">';
        $h .= '<thead><tr><th></th><th>' . esc_html__('Estimated (full-cost calculation)', 'creation-reservoir') . '</th><th>' . esc_html__('Real (purchase order lines)', 'creation-reservoir') . '</th></tr></thead><tbody>';
        $h .= '<tr><td>' . esc_html__('Transport', 'creation-reservoir') . '</td><td>' . self::money($d['est_transport']) . '</td><td>' . self::money($d['real']['transport']) . '</td></tr>';
        $h .= '<tr><td>' . esc_html__('Customs clearance', 'creation-reservoir') . '</td><td>' . self::money($d['est_customs']) . '</td><td>' . self::money($d['real']['customs']) . '</td></tr>';
        $h .= '</tbody></table>';

        $h .= '<table class="widefat striped" style="margin:8px 0"><thead><tr>'
            . '<th>' . esc_html__('Article', 'creation-reservoir') . '</th>'
            . '<th>' . esc_html__('Qty', 'creation-reservoir') . '</th>'
            . '<th>' . esc_html__('Purchase', 'creation-reservoir') . '</th>'
            . '<th>' . esc_html__('Customs clearance', 'creation-reservoir') . '</th>'
            . '<th>' . esc_html__('Transport', 'creation-reservoir') . '</th>'
            . '<th>' . esc_html__('Current gross price', 'creation-reservoir') . '</th>'
            . '<th>' . esc_html__('Full-cost gross price', 'creation-reservoir') . '</th>'
            . '<th>%</th>'
            . '<th>' . esc_html__('Use the formula', 'creation-reservoir') . '</th></tr></thead><tbody>';
        $reasons    = [
            'manual'      => __('Manual price', 'creation-reservoir'),
            'flagged'     => __('Full-cost formula active', 'creation-reservoir'),
            'rule'        => __('New price rule (supplier)', 'creation-reservoir'),
            'sub-article' => __('Sub-article', 'creation-reservoir'),
            'standard'    => __('Standard article', 'creation-reservoir'),
            'no-purchase' => __('No purchase price', 'creation-reservoir'),
        ];
        $applicable = 0;
        $can_apply = self::can_preview();   // les vendeurs comparent seulement
        foreach ($d['rows'] as $r) {
            $pct = $r['gross_old'] > 0 ? (($r['gross_new'] - $r['gross_old']) / $r['gross_old']) * 100 : null;
            if ($r['eligible'] && $r['gross_new'] > 0 && !$can_apply) {
                $apply_cell = '–';
            } elseif ($r['eligible'] && $r['gross_new'] > 0) {
                $apply_cell = '<label><input type="checkbox" class="ispag-fullcost-pick" value="' . (int) $r['id'] . '" checked> ' . esc_html__('Yes', 'creation-reservoir') . '</label>';
                $applicable++;
            } elseif ($r['eligible']) {
                $apply_cell = '–';
            } else {
                $apply_cell = esc_html($reasons[$r['reason']] ?? '–');
            }
            $h .= '<tr><td>' . esc_html($r['title']) . '</td><td>' . (int) $r['qty'] . '</td>'
                . '<td>' . self::money($r['purchase']) . ($r['currency'] !== '' ? ' ' . esc_html($r['currency']) : '') . ($r['converted'] ? ' <small>(' . self::money($r['original']) . ' EUR)</small>' : '') . '</td>'
                . '<td>' . self::money($r['customs']) . '</td><td>' . self::money($r['transport']) . '</td>'
                . '<td>' . self::money($r['gross_old']) . '</td><td>' . self::money($r['gross_new'])
                . ($r['eligible'] && $r['gross_new'] > 0 ? ' ' . self::calculator_icon(self::line_detail((int) $r['id'], $r['gross_new'])) : '') . '</td>'
                . '<td>' . ($pct === null ? '–' : esc_html(number_format_i18n($pct, 1)) . ' %') . '</td>'
                . '<td>' . $apply_cell . '</td></tr>';
        }
        $h .= '</tbody></table>';

        if ($applicable > 0) {
            $h .= '<p><button type="button" class="button button-primary ispag-fullcost-apply"'
                . ' data-deal="' . (int) $deal_id . '"'
                . ' data-nonce="' . esc_attr(wp_create_nonce(self::NONCE)) . '"'
                . ' data-url="' . esc_url(admin_url('admin-ajax.php')) . '"'
                . ' data-confirm="' . esc_attr(__('Switch %d line(s) to the full-cost formula? Their price changes everywhere (project dashboard, offers, PDF); sub-articles stay added. Untick “Full-cost formula” in the article window to go back.', 'creation-reservoir')) . '"'
                . ' data-none="' . esc_attr(__('No line selected.', 'creation-reservoir')) . '">'
                . esc_html__('Use the full-cost formula on the selected lines', 'creation-reservoir') . '</button></p>';
        }

        $h .= '<p class="description" style="margin:4px 0">'
            . esc_html__('Gross prices per unit, before the customer discount, sub-articles included.', 'creation-reservoir') . '</p>';
        $h .= '<p class="description" style="margin:4px 0">'
            . sprintf(
                /* translators: 1: coefficient, 2: customs rate in %, 3: transport rate per 1000 L, 4: EUR to CHF rate */
                esc_html__('Parameters used: coefficient %1$s, customs %2$s %%, transport %3$s per started 1000 L, EUR → CHF rate %4$s (1 = no conversion). Standard-price and manual-price articles are identical in both calculations.', 'creation-reservoir'),
                esc_html(number_format_i18n(self::coef(), 2)),
                esc_html(number_format_i18n(self::customs_rate(), 2)),
                esc_html(number_format_i18n(self::transport_rate(), 2)),
                esc_html(number_format_i18n(class_exists('ISPAG_Currency_Rate') ? ISPAG_Currency_Rate::rate() : 1.0, 4))
            ) . '</p>';
        return $h;
    }

    /**
     * Bloc affiché dans le « Project Dashboard » (droit use_full_cost_pricing ou vendeurs), résultat chargé sur demande, repliable sans recharger.
     * Nouvelle règle de prix en vigueur : masqué pour les projets créés à partir de sa date, gardé pour les projets créés avant (Cyril, 25.12.2026).
     * La case de la fenêtre article reste dans tous les cas pour changer une ligne.
     */
    public static function render_block($deal_id) {
        if (!self::can_compare() || (int) $deal_id <= 0 || (self::rule_in_force() && !self::project_before_rule($deal_id))) {
            return '';
        }
        return '<div class="ispag-fullcost-preview" style="grid-column:1/-1;border-top:1px dashed #ccc;padding-top:8px">'
            . '<strong>' . esc_html__('Full-cost price (test)', 'creation-reservoir') . '</strong> '
            . '<button type="button" class="button ispag-fullcost-run" data-deal="' . (int) $deal_id . '" data-nonce="' . esc_attr(wp_create_nonce(self::NONCE)) . '" data-url="' . esc_url(admin_url('admin-ajax.php')) . '">'
            . esc_html__('Compare with the current calculation', 'creation-reservoir') . '</button> '
            . '<button type="button" class="button ispag-fullcost-toggle" style="display:none" aria-expanded="true"'
            . ' data-hide="' . esc_attr__('Hide the table', 'creation-reservoir') . '"'
            . ' data-show="' . esc_attr__('Show the table', 'creation-reservoir') . '">'
            . esc_html__('Hide the table', 'creation-reservoir') . '</button>'
            . '<div class="ispag-fullcost-result"></div></div>';
    }

    /** Dernières applications (trace durable, 200 entrées au plus) : qui, quand, ancien et nouveau prix, paramètres. */
    const AUDIT_OPTION = 'ispag_full_cost_applied_log';

    /**
     * Enregistre le prix « coût complet » comme prix manuel (sales_price + is_manual_price = 1, comme le formulaire d'article)
     * sur les articles cochés. Tout est recalculé et revérifié ici : le navigateur n'envoie que des numéros d'articles.
     * Pour revenir au calcul actuel d'une ligne : décocher « prix manuel » dans la fenêtre de l'article.
     */
    public static function ajax_apply() {
        check_ajax_referer(self::NONCE, 'security');
        if (!self::can_preview()) {
            wp_send_json_error(['message' => __('You do not have the necessary rights for this action.', 'creation-reservoir')], 403);
        }
        $deal_id = absint($_POST['deal_id'] ?? 0);
        $ids     = array_values(array_unique(array_filter(array_map('absint', (array) ($_POST['article_ids'] ?? [])))));
        if ($deal_id <= 0 || !$ids) {
            wp_send_json_error(['message' => __('No line selected.', 'creation-reservoir')]);
        }

        global $wpdb;
        $user_id = get_current_user_id();
        $logger  = ISPAG_Logger::get_instance();
        $audit   = (array) get_option(self::AUDIT_OPTION, []);
        $applied = 0;

        foreach ($ids as $id) {
            [$eligible, , $article_deal] = self::eligibility($id);
            if (!$eligible || $article_deal !== $deal_id) {
                continue;   // autre projet, prix manuel, sous-article, standard, déjà coché ou introuvable
            }
            $b = self::breakdown($id);
            if (!empty($b['error']) || $b['full'] <= 0) {
                continue;
            }
            $gross_old = self::gross_total($id, false);
            $gross_new = self::gross_total($id, true);
            if ($gross_new <= 0) {
                continue;
            }
            if ($wpdb->update(self::articles_table(), ['use_full_cost' => 1], ['Id' => $id]) === false) {
                continue;
            }
            unset(self::$flag_cache[$id]);
            $entry = [
                't'           => time(),
                'user'        => $user_id,
                'deal'        => $deal_id,
                'article'     => $id,
                'action'      => 'flag_on',
                'old_total'   => $gross_old,
                'new_total'   => $gross_new,
                'coef'        => self::coef(),
                'customs'     => self::customs_rate(),
                'transport'   => self::transport_rate(),
            ];
            $audit[] = $entry;
            $logger->log_db_change('ISPAG_Full_Cost_Pricing', self::articles_table(), 'APPLY_FULL_COST_FORMULA', $entry, $user_id);
            // Comme un enregistrement depuis le formulaire d'article (remet à zéro la mémoire du calcul, prévient le PM si besoin)
            do_action('ispag_article_modified', $id, 'updated', $deal_id);
            $applied++;
        }
        update_option(self::AUDIT_OPTION, array_slice($audit, -200), false);

        if ($applied === 0) {
            wp_send_json_error(['message' => __('No line was switched (lines not eligible).', 'creation-reservoir')]);
        }
        wp_send_json_success([
            'applied' => $applied,
            'message' => sprintf(
                /* translators: %d: number of lines */
                __('%d line(s) now use the full-cost formula. Reload the page to see the new prices.', 'creation-reservoir'),
                $applied
            ),
        ]);
    }

    public static function ajax_preview() {
        check_ajax_referer(self::NONCE, 'security');
        if (!self::can_compare()) {
            wp_send_json_error(['message' => __('You do not have the necessary rights for this action.', 'creation-reservoir')], 403);
        }
        $deal_id = absint($_POST['deal_id'] ?? 0);
        if ($deal_id <= 0) {
            wp_send_json_error(['message' => __('No project specified.', 'creation-reservoir')]);
        }
        wp_send_json_success(['html' => self::render_result($deal_id)]);
    }
}
