<?php
defined('ABSPATH') || exit;

/**
 * Pages de gestion des articles standard :
 *  - [ispag_standard_articles] : liste filtrable (type, recherche, fournisseur, articles sans prix d'achat) ;
 *  - [ispag_standard_article]  : fiche d'un article (adresse /article-standard/<id>/) avec deux onglets :
 *        Ventes  (titre, référence, description, prix de vente historisé…) et
 *        Achats  (un fournisseur par ligne, prix d'achat historisé) ;
 *  - [ispag_articles_table]    : ancien shortcode, conservé et redirigé vers la liste.
 *
 * Droits :
 *  - voir la liste et les fiches : manage_order ou edit_supplier_order ;
 *  - modifier la partie Ventes : manage_order ;
 *  - voir et modifier la partie Achats (prix d'achat, fournisseurs) : edit_supplier_order.
 */
class ISPAG_Standard_Articles_Pages {

    const NONCE = 'ispag_std_articles';

    public static function init() {
        ISPAG_Standard_Article_Service::ensure_active_column();
        ISPAG_Article_Links::ensure_table();
        add_shortcode('ispag_standard_articles', [self::class, 'shortcode_list']);
        add_shortcode('ispag_standard_article', [self::class, 'shortcode_sheet']);
        add_shortcode('ispag_articles_table', [self::class, 'shortcode_list']); // ancien nom

        // init() est appelé pendant l'action init : on enregistre la règle tout de suite dans ce cas
        doing_action('init') ? self::add_rewrite_rules() : add_action('init', [self::class, 'add_rewrite_rules']);
        add_filter('query_vars', function ($vars) { $vars[] = 'std_article_id'; return $vars; });

        foreach ([
            'create'               => 'ajax_create',
            'save_sales_field'     => 'ajax_save_sales_field',
            'save_sales_price'     => 'ajax_save_sales_price',
            'delete'               => 'ajax_delete',
            'add_purchase'         => 'ajax_add_purchase',
            'save_purchase_field'  => 'ajax_save_purchase_field',
            'save_purchase_price'  => 'ajax_save_purchase_price',
            'delete_purchase'      => 'ajax_delete_purchase',
            'history'              => 'ajax_history',
            'add_documents'        => 'ajax_add_documents',
            'remove_document'      => 'ajax_remove_document',
            'export'               => 'ajax_export',
            'save_threshold'       => 'ajax_save_threshold',
            'bulk'                 => 'ajax_bulk',
            'link_search'          => 'ajax_link_search',
            'link'                 => 'ajax_link',
            'release_reservation'  => 'ajax_release_reservation',
            'reserve_line'         => 'ajax_reserve_line',
        ] as $action => $method) {
            add_action('wp_ajax_ispag_std_' . $action, [self::class, $method]);
        }
    }

    public static function add_rewrite_rules() {
        add_rewrite_rule('^article-standard/([0-9]+)/?$', 'index.php?pagename=article-standard&std_article_id=$matches[1]', 'top');
    }

    // ------------------------------------------------------------------ Droits

    public static function can_view()          { return current_user_can('view_standard_articles') || current_user_can('edit_standard_articles'); }
    public static function can_edit_sales()    { return current_user_can('edit_standard_articles'); }
    /** Voir les prix de vente : l'accès au catalogue ne suffit pas. */
    public static function can_view_prices()   { return ISPAG_Capabilities::can_view_catalogue_prices(); }
    /** Changer un prix de vente : modifier les articles et voir les prix. */
    public static function can_edit_prices()   { return self::can_edit_sales() && self::can_view_prices(); }
    public static function can_purchase()      { return current_user_can('edit_supplier_order'); }
    /** Stock des dépôts visible : plugin Stock actif et droit « view_stock » ou « manage_stock ». */
    public static function can_view_stock()    { return class_exists('ISPAG_Stock_Rules') && class_exists('ISPAG_Stock_Movements') && (current_user_can('view_stock') || current_user_can('manage_stock')); }
    public static function can_manage_stock()  { return class_exists('ISPAG_Stock_Rules') && current_user_can('manage_stock'); }

    /**
     * Stock des articles : par dépôt, total, réservé, libre, seuil minimum, quantité à commander, fournisseur.
     * @param int[]|null $ids null = tous les articles ayant du stock ou un seuil
     * @return array article_id => ['by' => [location_id => qty], 'total', 'reserved', 'free', 'min', 'reorder', 'supplier']
     */
    public static function stock_data($ids = null): array {
        if (!self::can_view_stock()) return [];
        $overview = ISPAG_Stock_Movements::overview();
        $th = ISPAG_Stock_Rules::thresholds();
        $ids = $ids === null ? array_unique(array_merge(array_keys($overview), array_keys($th))) : array_map('intval', $ids);
        $out = [];
        foreach ($ids as $id) {
            $by = $overview[$id] ?? [];
            $total = (float) array_sum($by);
            $reserved = ISPAG_Stock_Rules::reserved($id);
            $t = $th[$id] ?? ['min' => 0.0, 'reorder' => 0.0, 'supplier' => 0];
            $out[$id] = ['by' => $by, 'total' => $total, 'reserved' => $reserved, 'free' => $total - $reserved, 'min' => (float) $t['min'], 'reorder' => (float) $t['reorder'], 'supplier' => (int) $t['supplier']];
        }
        return $out;
    }

    /** Articles dont le stock libre est au seuil minimum ou en dessous (seuil réglé). */
    public static function low_stock_ids(): array {
        $ids = [];
        foreach (self::stock_data() as $id => $s) if ($s['min'] > 0 && $s['free'] <= $s['min'] + 0.004) $ids[] = (int) $id;
        return $ids;
    }

    /**
     * Lignes de COMMANDES (pas les devis / offres) du catalogue qui attendent ce stock : aucune réservation, et
     *  - soit la demande d'achat n'est pas encore générée (rien à retirer) ;
     *  - soit elle l'est mais n'est PAS envoyée (statut « Purchase request », rien reçu) : la ligne d'achat sera alors retirée ou réduite.
     * Une ligne dont une demande d'achat est déjà envoyée, ou en partie reçue, n'est jamais proposée.
     * @return array[] ['line_id', 'deal_id', 'project', 'qty', 'purchase' => [['id', 'order_id', 'qty'], …]]  (purchase vide = pas encore de demande d'achat)
     */
    public static function lines_needing_stock($article_id, $limit = 20): array {
        global $wpdb;
        if (!class_exists('ISPAG_Stock_Rules')) return [];
        $p = $wpdb->prefix;
        $unsent = (int) $wpdb->get_var("SELECT Id FROM {$p}achats_etat_commandes_fournisseur WHERE ClassCss = 'non_envoyee' LIMIT 1");
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT d.Id, d.hubspot_deal_id, d.Qty, d.DemandeAchatOk
               FROM {$p}achats_details_commande d
              WHERE d.IdArticleStandard = %d AND d.archive = 0 AND d.Qty > 0
                AND NOT EXISTS (SELECT 1 FROM {$p}achats_liste_commande l WHERE l.hubspot_deal_id = d.hubspot_deal_id AND l.isQotation = 1)
              ORDER BY d.Id ASC LIMIT 300",
            (int) $article_id
        ));
        $out = [];
        foreach ((array) $rows as $r) {
            if (ISPAG_Stock_Rules::reserved_for_line((int) $r->Id) > 0.004) continue;
            $qty = (float) $r->Qty;
            $purchase = [];
            if ((int) $r->DemandeAchatOk === 1) {
                // Demande d'achat déjà générée : proposée seulement si toutes ses lignes pour ce produit sont dans une demande non envoyée et rien n'est reçu
                $lines = $wpdb->get_results($wpdb->prepare(
                    "SELECT c.Id, c.IdCommande, c.Qty, c.Recu, h.EtatCommande
                       FROM {$p}achats_articles_cmd_fournisseurs c
                       LEFT JOIN {$p}achats_commande_liste_fournisseurs h ON h.Id = c.IdCommande
                      WHERE c.IdCommandeClient = %d AND c.IdArticleStandard = %d AND (c.archive IS NULL OR c.archive = 0)
                      ORDER BY c.Id ASC",
                    (int) $r->Id, (int) $article_id
                ));
                if (!$lines || !$unsent) continue;
                $ok = true; $need = 0.0;
                foreach ($lines as $l) {
                    if ((int) $l->EtatCommande !== $unsent || (int) $l->Recu > 0) { $ok = false; break; }
                    $purchase[] = ['id' => (int) $l->Id, 'order_id' => (int) $l->IdCommande, 'qty' => (float) $l->Qty];
                    $need += (float) $l->Qty;
                }
                if (!$ok || $need <= 0) continue;
                $qty = $need;
            }
            $out[] = [
                'line_id'  => (int) $r->Id,
                'deal_id'  => (int) $r->hubspot_deal_id,
                'project'  => ISPAG_Stock_Movements::project_label((int) $r->hubspot_deal_id),
                'qty'      => $qty,
                'purchase' => $purchase,
            ];
            if (count($out) >= $limit) break;
        }
        return $out;
    }

    /** Libère la réservation d'une ligne de projet (le stock redevient libre). Exige la case de confirmation cochée. */
    public static function ajax_release_reservation() {
        self::guard('can_manage_stock');
        $id   = absint($_POST['id'] ?? 0);
        $line = absint($_POST['line_id'] ?? 0);
        if (!$id || !$line || !ISPAG_Standard_Article_Service::get($id)) wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        if (empty($_POST['confirm'])) wp_send_json_error(['message' => __('Tick the box to confirm that you have checked the project.', 'creation-reservoir')]);
        if (!method_exists('ISPAG_Stock_Rules', 'reservations_for_article')) wp_send_json_error(['message' => __('Update the ISPAG Stock plugin first.', 'creation-reservoir')]);
        $found = false;
        foreach (ISPAG_Stock_Rules::reservations_for_article($id) as $r) {
            if ((int) $r['line_id'] === $line) { $found = true; break; }
        }
        if (!$found) wp_send_json_error(['message' => __('This reservation no longer exists. Reload the page.', 'creation-reservoir')]);
        ISPAG_Stock_Rules::release_line($line);
        error_log(sprintf('[ISPAG] Reservation released: article #%d, project line #%d, user #%d', $id, $line, get_current_user_id()));
        wp_send_json_success(['free' => self::stock_data([$id])[$id]['free'] ?? 0]);
    }

    /**
     * Réserve du stock libre pour une ligne de projet proposée par lines_needing_stock().
     * Si la ligne a une demande d'achat non envoyée, la quantité réservée est retirée de cette demande (ligne supprimée ou réduite).
     * Une demande d'achat qui se retrouve sans ligne est laissée en place (signalée dans la réponse).
     */
    public static function ajax_reserve_line() {
        global $wpdb;
        self::guard('can_manage_stock');
        $id   = absint($_POST['id'] ?? 0);
        $line = absint($_POST['line_id'] ?? 0);
        if (!$id || !$line || !ISPAG_Standard_Article_Service::get($id)) wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        $target = null;
        foreach (self::lines_needing_stock($id, 300) as $l) {
            if ($l['line_id'] === $line) { $target = $l; break; }
        }
        if (!$target) wp_send_json_error(['message' => __('This project line is no longer waiting for stock. Reload the page.', 'creation-reservoir')]);
        $taken = (float) ISPAG_Stock_Rules::reserve_line(0, $id, $target['qty'], $line, $target['deal_id']);
        if ($taken <= 0.004) wp_send_json_error(['message' => __('No free stock to reserve.', 'creation-reservoir')]);

        // Demande d'achat non envoyée : on en retire la quantité réservée
        $empty = [];
        if (!empty($target['purchase'])) {
            $table = $wpdb->prefix . 'achats_articles_cmd_fournisseurs';
            $left  = $taken;
            $touched = [];
            $failed = false;
            foreach ($target['purchase'] as $pl) {
                if ($left <= 0.004) break;
                $touched[$pl['order_id']] = true;
                if ($left >= $pl['qty'] - 0.004) {
                    $ok = $wpdb->delete($table, ['Id' => $pl['id']], ['%d']);
                    $left -= $pl['qty'];
                } else {
                    $ok = $wpdb->update($table, ['Qty' => (int) round($pl['qty'] - $left)], ['Id' => $pl['id']], ['%d'], ['%d']);
                    $left = 0;
                }
                if ($ok === false) { $failed = true; break; }
            }
            if ($failed) {
                error_log('[ISPAG] Reserve for project line #' . $line . ': purchase line update failed: ' . $wpdb->last_error);
                ISPAG_Stock_Rules::release_line($line);   // on revient à l'état de départ de la réservation
                wp_send_json_error(['message' => __('The purchase request could not be updated, the reservation was cancelled.', 'creation-reservoir')]);
            }
            foreach (array_keys($touched) as $oid) {
                $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE IdCommande = %d AND (archive IS NULL OR archive = 0)", $oid));
                if ($n === 0) $empty[] = (int) $oid;
            }
            error_log(sprintf('[ISPAG] Stock reserved from purchase request: article #%d, project line #%d, qty %s, user #%d', $id, $line, $taken, get_current_user_id()));
        }
        $data = ['reserved' => $taken];
        if ($empty) {
            $data['message'] = sprintf(_n('Reserved. Purchase request #%s is now empty: delete it yourself.', 'Reserved. Purchase requests #%s are now empty: delete them yourself.', count($empty), 'creation-reservoir'), implode(', #', $empty));
        }
        wp_send_json_success($data);
    }

    public static function ajax_save_threshold() {
        self::guard('can_manage_stock');
        $id = absint($_POST['id'] ?? 0);
        if (!$id || !ISPAG_Standard_Article_Service::get($id)) wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        $cur = ISPAG_Stock_Rules::thresholds()[$id] ?? ['supplier' => 0];
        $min = max(0.0, (float) str_replace(',', '.', (string) wp_unslash($_POST['min'] ?? 0)));
        $reorder = max(0.0, (float) str_replace(',', '.', (string) wp_unslash($_POST['reorder'] ?? 0)));
        $supplier = isset($_POST['supplier']) ? absint($_POST['supplier']) : (int) $cur['supplier'];
        $res = ISPAG_Stock_Rules::save_threshold($id, $min, $reorder, $supplier);
        if (is_wp_error($res)) wp_send_json_error(['message' => $res->get_error_message()]);
        $s = self::stock_data([$id])[$id];
        wp_send_json_success(['min' => $s['min'], 'reorder' => $s['reorder'], 'free' => $s['free'], 'low' => $s['min'] > 0 && $s['free'] <= $s['min'] + 0.004]);
    }

    /**
     * Modification en masse des articles cochés dans la liste : activer / désactiver, changer de type, seuil de stock minimum.
     * Chaque champ « inchangé » (valeur absente) n'est pas touché. Droits : édition des ventes pour l'état et le type, gestion du stock pour le seuil.
     */
    public static function ajax_bulk() {
        self::guard('can_view');
        $ids = array_slice(array_values(array_unique(array_filter(array_map('absint', (array) ($_POST['ids'] ?? []))))), 0, 500);
        if (!$ids) wp_send_json_error(['message' => __('Tick at least one article first.', 'creation-reservoir')]);

        $active = (string) wp_unslash($_POST['active'] ?? '__keep');
        $type   = (string) wp_unslash($_POST['type'] ?? '__keep');
        $min    = trim((string) wp_unslash($_POST['min'] ?? ''));

        $do_active = in_array($active, ['0', '1'], true);
        $do_type   = $type !== '__keep' && $type !== '';
        $do_min    = $min !== '';
        if ($do_type) {
            $valid = array_map(function ($t) { return (int) $t->Id; }, ISPAG_Standard_Article_Service::types());
            if (!in_array((int) $type, $valid, true)) wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        if ($do_min && !is_numeric(str_replace(',', '.', $min))) wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        if (!$do_active && !$do_type && !$do_min) wp_send_json_error(['message' => __('Choose at least one change to apply.', 'creation-reservoir')]);
        if (($do_active || $do_type) && !self::can_edit_sales()) wp_send_json_error(['message' => __('Unauthorized', 'creation-reservoir')], 403);
        if ($do_min && !self::can_manage_stock()) wp_send_json_error(['message' => __('Unauthorized', 'creation-reservoir')], 403);

        $min_val = max(0.0, (float) str_replace(',', '.', $min));
        $th      = $do_min ? ISPAG_Stock_Rules::thresholds() : [];
        $done = 0;
        $failed = 0;
        foreach ($ids as $id) {
            if (!ISPAG_Standard_Article_Service::get($id)) { $failed++; continue; }
            $ok = true;
            if ($do_active && ISPAG_Standard_Article_Service::update_sales_field($id, 'is_active', $active) === null) $ok = false;
            if ($do_type && ISPAG_Standard_Article_Service::update_sales_field($id, 'TypeArticle', $type) === null) $ok = false;
            if ($do_min) {
                $cur = $th[$id] ?? ['reorder' => 0, 'supplier' => 0];
                if (is_wp_error(ISPAG_Stock_Rules::save_threshold($id, $min_val, (float) $cur['reorder'], (int) $cur['supplier']))) $ok = false;
            }
            $ok ? $done++ : $failed++;
        }
        wp_send_json_success(['done' => $done, 'failed' => $failed]);
    }

    /** Recherche d'articles pour choisir les produits à lier (au moins 2 caractères). */
    public static function ajax_link_search() {
        self::guard('can_view');
        wp_send_json_success(['items' => ISPAG_Article_Links::search_articles(sanitize_text_field(wp_unslash($_POST['q'] ?? '')))]);
    }

    /**
     * Lie ou délie des accessoires (ids) à des articles (targets). mode = link | unlink.
     * Droit : édition des articles standard. Les mêmes liens servent à la liste de prix PDF.
     */
    public static function ajax_link() {
        self::guard('can_view');
        if (!self::can_edit_sales()) wp_send_json_error(['message' => __('Unauthorized', 'creation-reservoir')], 403);
        $ids     = array_slice(array_map('absint', (array) ($_POST['ids'] ?? [])), 0, 500);
        $targets = array_slice(array_map('absint', (array) ($_POST['targets'] ?? [])), 0, 200);
        $mode    = (string) wp_unslash($_POST['mode'] ?? 'link');
        if (!array_filter($ids) || !array_filter($targets) || !in_array($mode, ['link', 'unlink'], true)) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        $n = $mode === 'unlink' ? ISPAG_Article_Links::unlink($ids, $targets) : ISPAG_Article_Links::link($ids, $targets);
        wp_send_json_success(['changed' => $n, 'requested' => count(array_filter($ids)) * count(array_filter($targets))]);
    }

    private static function guard($cap_check) {
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(['message' => __('Security check failed. Please reload the page.', 'creation-reservoir')], 403);
        }
        if (!call_user_func([self::class, $cap_check])) {
            wp_send_json_error(['message' => __('Unauthorized', 'creation-reservoir')], 403);
        }
    }

    // ------------------------------------------------------------------ Assets

    private static function enqueue() {
        $base = dirname(__DIR__);
        wp_enqueue_style('dashicons');
        wp_enqueue_style('ispag-standard-articles', plugins_url('assets/css/standard-articles.css', __DIR__), [], @filemtime($base . '/assets/css/standard-articles.css') ?: null);
        wp_enqueue_script('ispag-standard-articles', plugins_url('assets/js/standard-articles.js', __DIR__), ['jquery'], @filemtime($base . '/assets/js/standard-articles.js') ?: null, true);
        // Sélecteur de la médiathèque (demande le droit d'ajouter des fichiers)
        $can_media = current_user_can('upload_files') && (self::can_edit_sales());
        if ($can_media) {
            wp_enqueue_media();
        }
        wp_localize_script('ispag-standard-articles', 'ispagStd', [
            'can_media' => $can_media,
            'media_image_title' => __('Choose the article image', 'creation-reservoir'),
            'media_docs_title'  => __('Choose documents', 'creation-reservoir'),
            'media_select'      => __('Select', 'creation-reservoir'),
            'confirm_remove_document' => __('Remove this document from the article? The file stays in the media library.', 'creation-reservoir'),
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE),
            'saved'    => __('Saved', 'creation-reservoir'),
            'error'    => __('An error occurred. Please try again.', 'creation-reservoir'),
            'confirm_delete_article'  => __('Delete this article? This cannot be undone.', 'creation-reservoir'),
            'confirm_delete_purchase' => __('Remove this supplier from the article?', 'creation-reservoir'),
            'low_stock'   => __('Free stock at or below the minimum', 'creation-reservoir'),
            'bulk_count'  => __('%d article(s) selected', 'creation-reservoir'),
            'bulk_none'   => __('Tick at least one article first.', 'creation-reservoir'),
            'bulk_done'   => __('%1$d article(s) updated, %2$d failed.', 'creation-reservoir'),
            'link_done'   => __('%1$d link(s) changed out of %2$d requested (links that already existed are not counted).', 'creation-reservoir'),
            'link_pick'   => __('Search and pick at least one article to link to.', 'creation-reservoir'),
            'link_none'   => __('No article found.', 'creation-reservoir'),
            'confirm_unlink' => __('Remove this link?', 'creation-reservoir'),
        ]);
    }

    // ------------------------------------------------------------------ Shortcodes

    public static function shortcode_list() {
        if (!is_user_logged_in() || !self::can_view()) {
            return '<p class="ispag-notice">' . esc_html__('You do not have permission to view this page.', 'creation-reservoir') . '</p>';
        }
        self::enqueue();

        $type_get = isset($_GET['type']) ? sanitize_key(wp_unslash($_GET['type'])) : '';   // « 12 », ou « 12-own » : sans ses sous-familles
        $type     = absint($type_get);
        $search   = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
        $no_purch = !empty($_GET['no_purchase']) || ($_GET['supplier'] ?? '') === 'none';   // « none » : article sans fournisseur
        $supplier = !$no_purch && isset($_GET['supplier']) ? absint($_GET['supplier']) : 0;
        $outdated = self::can_purchase() && !empty($_GET['outdated']);
        $page     = max(1, absint($_GET['paged'] ?? $_GET['pg'] ?? 1));
        $status   = isset($_GET['status']) && in_array($_GET['status'], ['active', 'inactive'], true) ? $_GET['status'] : '';
        // Tri par colonne (clic sur l'en-tête) : ?sort=ref&dir=desc
        $sort     = isset($_GET['sort']) ? sanitize_key(wp_unslash($_GET['sort'])) : '';
        $sort     = isset(ISPAG_Standard_Article_Service::SORTABLE[$sort]) ? $sort : '';
        $dir      = $sort && isset($_GET['dir']) && $_GET['dir'] === 'desc' ? 'desc' : 'asc';

        $types     = ISPAG_Standard_Article_Service::types();
        // Famille choisie dans les filtres. Un type d'une autre famille est ignoré : changer de famille ne donne jamais une liste vide.
        $family    = isset($_GET['family']) ? ISPAG_Standard_Article_Service::clean_family(wp_unslash($_GET['family'])) : '';
        $type_fam  = '';
        foreach ($types as $t) {
            if ($type && (int) $t->Id === $type) { $type_fam = $t->family !== '' ? $t->family : 'other'; break; }
        }
        if ($type && $family !== '' && $type_fam !== $family) $type = 0;
        // Type parent choisi : ses articles et ceux de ses sous-familles ; « own » = seulement ceux posés directement sur lui
        $children  = $type ? ISPAG_Reference_Tables::children_of($type) : [];
        $own       = $children && (!empty($_GET['own']) || substr($type_get, -4) === '-own');

        $show_stock = self::can_view_stock();
        $low        = $show_stock && !empty($_GET['low']);
        $args       = compact('type', 'search', 'supplier', 'page', 'outdated', 'status') + ['no_purchase' => $no_purch];
        if (!$type && $family !== '') $args['types'] = ISPAG_Standard_Article_Service::type_ids_of_family($family);
        if ($children && !$own) $args = ['type' => 0, 'types' => array_merge([$type], $children)] + $args;
        if ($low) $args['ids'] = self::low_stock_ids();
        if ((in_array($sort, ['stock', 'min', 'reorder'], true) && !$show_stock) || ($sort === 'suppliers' && !self::can_purchase())
            || ($sort === 'price' && !self::can_view_prices())) $sort = '';   // l'ordre des lignes trahirait les prix
        if ($sort) {
            $args['sort'] = $sort;
            $args['dir']  = $dir;
            if (in_array($sort, ['stock', 'min', 'reorder'], true)) {
                $key = $sort === 'stock' ? 'total' : $sort;
                $args['sort_values'] = array_map(function ($st) use ($key) { return $st[$key]; }, self::stock_data());
            }
        }
        if (!$sort) $dir = 'asc';
        $result    = ISPAG_Standard_Article_Service::search($args);
        $stock      = $show_stock ? self::stock_data(array_map(function ($r) { return (int) $r->Id; }, $result['rows'])) : [];
        $locations  = $show_stock ? ISPAG_Stock_Locations::all(true) : [];
        $can_stock  = self::can_manage_stock();
        $type_name = ISPAG_Standard_Article_Service::type_names();
        $type_counts = ISPAG_Standard_Article_Service::type_counts();
        $suppliers = self::can_purchase() ? ISPAG_Standard_Article_Service::suppliers() : [];
        $can_edit  = self::can_edit_sales();
        $can_prices = self::can_view_prices();
        $can_purch = self::can_purchase();
        $currency  = get_option('wpcb_currency', 'CHF');
        $filters   = compact('type', 'family', 'search', 'supplier', 'no_purch', 'outdated', 'status', 'low', 'own', 'sort', 'dir');
        $outdated_months = ISPAG_Standard_Article_Service::outdated_months();
        $export_url = add_query_arg(array_filter([
            'action' => 'ispag_std_export', 'nonce' => wp_create_nonce(self::NONCE),
            'type' => $type, 'own' => $own ? 1 : 0, 'family' => $family, 'q' => $search, 'supplier' => $supplier, 'no_purchase' => $no_purch ? 1 : 0, 'outdated' => $outdated ? 1 : 0,
            'sort' => in_array($sort, ['stock', 'min', 'reorder'], true) ? '' : $sort, 'dir' => $sort && $dir === 'desc' ? 'desc' : '',
        ]), admin_url('admin-ajax.php'));

        ob_start();
        include __DIR__ . '/templates/standard-articles-list.php';
        return ob_get_clean();
    }

    public static function shortcode_sheet() {
        if (!is_user_logged_in() || !self::can_view()) {
            return '<p class="ispag-notice">' . esc_html__('You do not have permission to view this page.', 'creation-reservoir') . '</p>';
        }
        $id = absint(get_query_var('std_article_id')) ?: (isset($_GET['article']) ? absint($_GET['article']) : 0);
        $article = $id ? ISPAG_Standard_Article_Service::get($id) : null;
        if (!$article) {
            return '<p class="ispag-notice">' . esc_html__('Article not found', 'creation-reservoir') . '</p>';
        }
        self::enqueue();

        $types       = ISPAG_Standard_Article_Service::types();
        $type_name   = ISPAG_Standard_Article_Service::type_names();
        $can_edit    = self::can_edit_sales();
        $can_purch   = self::can_purchase();
        $currency    = get_option('wpcb_currency', 'CHF');
        $can_prices  = self::can_view_prices();
        $can_edit_prices = self::can_edit_prices();
        $sales_price = $can_prices ? ISPAG_Standard_Article_Service::current_sales_price($id) : null;
        $usage       = ISPAG_Standard_Article_Service::usage_count($id);
        $purchases   = $can_purch ? ISPAG_Standard_Article_Service::purchases($id) : [];
        $suppliers   = $can_purch ? ISPAG_Standard_Article_Service::suppliers() : [];
        $list_url    = self::list_url();
        $documents   = ISPAG_Standard_Article_Service::documents($id);
        $outdated_months = ISPAG_Standard_Article_Service::outdated_months();
        $nb_outdated = count(array_filter($purchases, function ($p) { return $p->is_outdated; }));
        $show_stock  = self::can_view_stock();
        $stock       = $show_stock ? (self::stock_data([$id])[$id] ?? null) : null;
        $locations   = $show_stock ? ISPAG_Stock_Locations::all(true) : [];
        $can_stock   = self::can_manage_stock();
        // Projets qui retiennent du stock de cet article (méthode absente tant que ISPAG Stock n'est pas à jour)
        $reservations = ($show_stock && method_exists('ISPAG_Stock_Rules', 'reservations_for_article')) ? ISPAG_Stock_Rules::reservations_for_article($id) : [];
        // Besoins ailleurs : seulement s'il y a du stock libre à proposer
        $waiting = ($show_stock && $stock !== null && $stock['free'] > 0.004) ? self::lines_needing_stock($id) : [];

        ob_start();
        include __DIR__ . '/templates/standard-article-sheet.php';
        return ob_get_clean();
    }

    /** Adresse de la liste (page « articles-standard » si elle existe, sinon la page courante). */
    public static function list_url() {
        $page = get_page_by_path('articles-standard');
        return $page ? get_permalink($page) : home_url('/articles-standard/');
    }

    // ------------------------------------------------------------------ Aides d'affichage

    public static function money($value) {
        return number_format((float) $value, 2, '.', "'");
    }

    /** Image de l'article (vignette) ou icône neutre. */
    public static function thumb($image_id, $size = 'thumbnail') {
        $url = $image_id ? wp_get_attachment_image_url((int) $image_id, $size) : '';
        if ($url) {
            return '<img src="' . esc_url($url) . '" alt="" class="ispag-std-thumb" onerror="this.outerHTML=\'&lt;span class=&quot;dashicons dashicons-format-image ispag-std-thumb-empty&quot;&gt;&lt;/span&gt;\'">';
        }
        return '<span class="dashicons dashicons-format-image ispag-std-thumb-empty"></span>';
    }

    // ------------------------------------------------------------------ AJAX : ventes

    public static function ajax_create() {
        self::guard('can_edit_sales');
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        $type  = absint($_POST['type'] ?? 0);
        if ($title === '' || !$type) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        $id = ISPAG_Standard_Article_Service::create($title, $type);
        if (!$id) {
            wp_send_json_error(['message' => __('Failed to create article', 'creation-reservoir')]);
        }
        wp_send_json_success(['url' => ISPAG_Standard_Article_Service::article_url($id)]);
    }

    public static function ajax_save_sales_field() {
        self::guard('can_edit_sales');
        $id    = absint($_POST['id'] ?? 0);
        $column = sanitize_text_field(wp_unslash($_POST['field'] ?? ''));
        if (!$id || !array_key_exists($column, ISPAG_Standard_Article_Service::sales_fields()) || !ISPAG_Standard_Article_Service::get($id)) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        if ($column === 'conception') {
            $raw = trim((string) wp_unslash($_POST['value'] ?? ''));
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    wp_send_json_error(['message' => sprintf(__('Invalid JSON: %s', 'creation-reservoir'), json_last_error_msg())]);
                }
                if (!is_array($decoded) || ($decoded && array_keys($decoded) === range(0, count($decoded) - 1))) {
                    wp_send_json_error(['message' => __('The configuration must be a JSON object ({ ... }).', 'creation-reservoir')]);
                }
            }
        }
        $value = ISPAG_Standard_Article_Service::update_sales_field($id, $column, $_POST['value'] ?? '');
        if ($value === null) {
            wp_send_json_error(['message' => __('Failed to update article', 'creation-reservoir')]);
        }
        wp_send_json_success(['value' => $value]);
    }

    private static function clean_date($raw) {
        $d = sanitize_text_field(wp_unslash($raw));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : date('Y-m-d');
    }

    public static function ajax_save_sales_price() {
        self::guard('can_edit_prices');
        $id    = absint($_POST['id'] ?? 0);
        $price = (float) str_replace(',', '.', (string) ($_POST['price'] ?? ''));
        if (!$id || !ISPAG_Standard_Article_Service::get($id) || $price < 0) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        $ok = ISPAG_Standard_Article_Service::apply_sales_price($id, $price, self::clean_date($_POST['valid_from'] ?? ''), sanitize_text_field(wp_unslash($_POST['note'] ?? '')));
        $ok ? wp_send_json_success() : wp_send_json_error(['message' => __('Failed to update article', 'creation-reservoir')]);
    }

    public static function ajax_delete() {
        self::guard('can_edit_sales');
        $id = absint($_POST['id'] ?? 0);
        if (!$id || ISPAG_Standard_Article_Service::usage_count($id) > 0) {
            wp_send_json_error(['message' => __('This article is used in projects and cannot be deleted.', 'creation-reservoir')]);
        }
        ISPAG_Standard_Article_Service::delete($id)
            ? wp_send_json_success(['url' => self::list_url()])
            : wp_send_json_error(['message' => __('Failed to delete article', 'creation-reservoir')]);
    }

    // ------------------------------------------------------------------ AJAX : achats

    public static function ajax_add_purchase() {
        self::guard('can_purchase');
        $article_id  = absint($_POST['article_id'] ?? 0);
        $supplier_id = absint($_POST['supplier_id'] ?? 0);
        if (!$article_id || !$supplier_id || !ISPAG_Standard_Article_Service::get($article_id)) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        $id = ISPAG_Standard_Article_Service::add_purchase(
            $article_id,
            $supplier_id,
            (float) str_replace(',', '.', (string) ($_POST['price'] ?? 0)),
            (float) str_replace(',', '.', (string) ($_POST['discount'] ?? 0)),
            sanitize_text_field(wp_unslash($_POST['currency'] ?? 'CHF')) ?: 'CHF',
            sanitize_text_field(wp_unslash($_POST['reference'] ?? '')),
            sanitize_textarea_field(wp_unslash($_POST['description'] ?? '')),
            absint($_POST['delivery_days'] ?? 0)
        );
        $id ? wp_send_json_success() : wp_send_json_error(['message' => __('This supplier is already linked to this article.', 'creation-reservoir')]);
    }

    public static function ajax_save_purchase_field() {
        self::guard('can_purchase');
        $id    = absint($_POST['id'] ?? 0);
        $field = sanitize_text_field(wp_unslash($_POST['field'] ?? ''));
        if (!$id || !ISPAG_Standard_Article_Service::get_purchase($id)) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        $value = ISPAG_Standard_Article_Service::update_purchase_field($id, $field, $_POST['value'] ?? '');
        $value === null ? wp_send_json_error(['message' => __('Failed to update article', 'creation-reservoir')]) : wp_send_json_success(['value' => $value]);
    }

    public static function ajax_save_purchase_price() {
        self::guard('can_purchase');
        $id    = absint($_POST['id'] ?? 0);
        $price = (float) str_replace(',', '.', (string) ($_POST['price'] ?? ''));
        $disc  = (float) str_replace(',', '.', (string) ($_POST['discount'] ?? 0));
        if (!$id || !ISPAG_Standard_Article_Service::get_purchase($id) || $price < 0 || $disc < 0 || $disc > 100) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        $ok = ISPAG_Standard_Article_Service::apply_purchase_price(
            $id, $price, $disc,
            sanitize_text_field(wp_unslash($_POST['currency'] ?? 'CHF')) ?: 'CHF',
            self::clean_date($_POST['valid_from'] ?? ''),
            sanitize_text_field(wp_unslash($_POST['note'] ?? ''))
        );
        $ok ? wp_send_json_success() : wp_send_json_error(['message' => __('Failed to update article', 'creation-reservoir')]);
    }

    public static function ajax_delete_purchase() {
        self::guard('can_purchase');
        $id = absint($_POST['id'] ?? 0);
        if (!$id || !ISPAG_Standard_Article_Service::get_purchase($id)) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        ISPAG_Standard_Article_Service::delete_purchase($id) ? wp_send_json_success() : wp_send_json_error(['message' => __('Failed to delete article', 'creation-reservoir')]);
    }

    // ------------------------------------------------------------------ AJAX : historique des prix

    public static function ajax_history() {
        $kind = sanitize_key($_POST['kind'] ?? '');
        self::guard($kind === 'purchase' ? 'can_purchase' : 'can_view');
        if ($kind !== 'purchase' && !self::can_view_prices()) {
            wp_send_json_error(['message' => __('Unauthorized', 'creation-reservoir')], 403);
        }
        $id = absint($_POST['id'] ?? 0);
        if (!$id) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        $rows = $kind === 'purchase' ? ISPAG_Standard_Article_Service::purchase_history($id) : ISPAG_Standard_Article_Service::sales_history($id);

        ob_start();
        echo '<table class="ispag-record-table ispag-std-history"' . ($rows ? ' data-ispag-record' : '') . '><thead><tr>';
        $heads = [__('From', 'creation-reservoir'), __('To', 'creation-reservoir'), __('Price', 'creation-reservoir')];
        if ($kind === 'purchase') {
            $heads[] = __('Discount', 'creation-reservoir') . ' %';
            $heads[] = __('Currency', 'creation-reservoir');
        }
        $heads[] = __('By', 'creation-reservoir');
        $heads[] = __('Note', 'creation-reservoir');
        foreach ($heads as $h) {
            echo '<th>' . esc_html($h) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if (!$rows) {
            echo '<tr><td colspan="' . count($heads) . '">' . esc_html__('No history', 'creation-reservoir') . '</td></tr>';
        }
        foreach ($rows as $r) {
            $price = $kind === 'purchase' ? $r->purchase_price : $r->sales_price;
            echo '<tr' . ($r->valid_to === null ? ' class="is-current"' : '') . '>';
            echo '<td>' . esc_html($r->valid_from) . '</td><td>' . ($r->valid_to === null ? '<em>' . esc_html__('current', 'creation-reservoir') . '</em>' : esc_html($r->valid_to)) . '</td>';
            echo '<td>' . esc_html(self::money($price)) . '</td>';
            if ($kind === 'purchase') {
                echo '<td>' . esc_html(rtrim(rtrim(number_format((float) $r->discount, 2, '.', ''), '0'), '.')) . '</td><td>' . esc_html($r->currency) . '</td>';
            }
            echo '<td>' . esc_html($r->display_name ?: '—') . '</td><td>' . esc_html($r->note) . '</td></tr>';
        }
        echo '</tbody></table>';
        wp_send_json_success(['html' => ob_get_clean()]);
    }

    // ------------------------------------------------------------------ AJAX : documents

    public static function ajax_add_documents() {
        self::guard('can_edit_sales');
        if (!current_user_can('upload_files')) {
            wp_send_json_error(['message' => __('Unauthorized', 'creation-reservoir')], 403);
        }
        $id  = absint($_POST['id'] ?? 0);
        $ids = isset($_POST['attachment_ids']) ? array_map('absint', (array) $_POST['attachment_ids']) : [];
        if (!$id || !$ids || !ISPAG_Standard_Article_Service::get($id)) {
            wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
        }
        wp_send_json_success(['added' => ISPAG_Standard_Article_Service::attach_documents($id, $ids)]);
    }

    public static function ajax_remove_document() {
        self::guard('can_edit_sales');
        $id  = absint($_POST['id'] ?? 0);
        $aid = absint($_POST['attachment_id'] ?? 0);
        ISPAG_Standard_Article_Service::detach_document($id, $aid)
            ? wp_send_json_success()
            : wp_send_json_error(['message' => __('Invalid data', 'creation-reservoir')]);
    }

    // ------------------------------------------------------------------ Export CSV

    /** Télécharge la liste (mêmes filtres que l'écran) : séparateur « ; », UTF-8 avec BOM pour Excel. */
    public static function ajax_export() {
        if (!isset($_GET['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce'])), self::NONCE)) {
            wp_die(esc_html__('Security check failed. Please reload the page.', 'creation-reservoir'), '', ['response' => 403]);
        }
        if (!self::can_view()) {
            wp_die(esc_html__('Unauthorized', 'creation-reservoir'), '', ['response' => 403]);
        }
        $with_purchase = self::can_purchase();
        $with_prices   = self::can_view_prices();
        $exp_type   = absint($_GET['type'] ?? 0);
        $exp_family = $exp_type ? '' : ISPAG_Standard_Article_Service::clean_family(wp_unslash($_GET['family'] ?? ''));
        $exp_kids   = $exp_type ? ISPAG_Reference_Tables::children_of($exp_type) : [];
        $exp_all    = $exp_kids && empty($_GET['own']);   // type parent : ses articles et ceux de ses sous-familles
        $rows = ISPAG_Standard_Article_Service::export_rows([
            'type'        => $exp_all ? 0 : $exp_type,
            'types'       => $exp_all ? array_merge([$exp_type], $exp_kids) : ($exp_family !== '' ? ISPAG_Standard_Article_Service::type_ids_of_family($exp_family) : null),
            'search'      => sanitize_text_field(wp_unslash($_GET['q'] ?? '')),
            'supplier'    => $with_purchase ? absint($_GET['supplier'] ?? 0) : 0,
            'no_purchase' => $with_purchase && !empty($_GET['no_purchase']),
            'outdated'    => $with_purchase && !empty($_GET['outdated']),
            // Même ordre que la liste (colonnes de stock exclues : elles ne sont pas dans le fichier)
            'sort'        => in_array(sanitize_key(wp_unslash($_GET['sort'] ?? '')), ['type', 'ref', 'title', 'price', 'weight', 'delivery', 'suppliers'], true) && ($with_purchase || ($_GET['sort'] ?? '') !== 'suppliers') && ($with_prices || ($_GET['sort'] ?? '') !== 'price') ? sanitize_key(wp_unslash($_GET['sort'])) : '',
            'dir'         => ($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc',
        ], $with_purchase, $with_prices);

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="standard-articles-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            // Neutralise l'injection de formules dans Excel (=, +, -, @ en début de cellule texte)
            $row = array_map(function ($v) {
                return is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
            }, $row);
            fputcsv($out, $row, ';', '"', '\\');
        }
        fclose($out);
        exit;
    }
}
