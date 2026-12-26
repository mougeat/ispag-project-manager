<?php
defined('ABSPATH') || exit;

/**
 * Modale « affichage article » commune aux projets et aux achats.
 *
 * Chaque module prépare un tableau normalisé, ce rendu fait le reste :
 *   title        string   titre de l'article
 *   subtitle     string   (option) référence, type…
 *   image_html   string   HTML déjà prêt de l'image
 *   description  string   texte brut (les retours à la ligne sont conservés)
 *   qty          int
 *   unit_gross   float|null   prix brut par pièce, avant remise (affiché dans l'en-tête s'il est fourni)
 *   unit_net     float|null   prix net par pièce (null = non affiché)
 *   discount     float        remise en %
 *   total        float|null   total de la ligne (null = non affiché)
 *   currency     string
 *   info         array   [[libellé, valeur], …] bloc « Logistics »
 *   steps        array   [[libellé, bool fait], …] avancement (réservé au personnel)
 *   documents    array   [['label'=>, 'url'=>], …]
 *   is_staff     bool
 *   group        string  (option) groupe de l'article, affiché sous le titre
 *   is_variant   bool    (option) variante : total barré, pastille « Variante »
 *   chips        array   (option) [[libellé, ok|warn|late|info], …] pastilles de statut sous le titre
 *   edit_id      int     (option) id de l'article : affiche le bouton « Modifier »
 *   frame        bool    (option) trame commune à la fiche et à l'édition, voir wants_frame()
 *   live         bool    (option) en-tête de la fenêtre d'édition : les chiffres suivent la saisie
 */
class ISPAG_Article_View {

    /**
     * Trame commune (fiche à la loupe et édition) : demandée par le navigateur, quand le thème de la page porte la classe
     * « ispag-article-frame ». Le thème actif ne suffit pas : pendant l'essai d'un thème par un seul compte, admin-ajax
     * tourne encore avec l'ancien.
     */
    public static function wants_frame(): bool {
        return !empty($_POST['frame']);
    }

    /** Pied de la fiche à la loupe dans la trame commune : même place que Enregistrer / Annuler en édition. */
    public static function footer(array $d) {
        $html = '<div class="ispag-modal-actions"><button type="button" class="ispag-btn ispag-btn-secondary-outlined ispag-btn-cancel">' . esc_html__('Close', 'creation-reservoir') . '</button>';
        if (!empty($d['edit_id'])) {
            $html .= '<button type="button" class="ispag-btn ispag-btn-red-outlined ispag-av-edit" data-article-id="' . (int) $d['edit_id'] . '">' . esc_html__('Edit', 'creation-reservoir') . '</button>';
        }
        return $html . '</div>';
    }

    public static function header(array $d) {
        ob_start();
        include plugin_dir_path(__FILE__) . 'templates/article-view-header.php';
        return ob_get_clean();
    }

    public static function body(array $d) {
        ob_start();
        include plugin_dir_path(__FILE__) . 'templates/article-view-body.php';
        return ob_get_clean();
    }

    /** Prix de vente visibles pour ce compte. */
    private static function shows_prices(): bool {
        return (current_user_can('display_sales_prices') || (class_exists('ISPAG_Reseller_Pricing') && ISPAG_Reseller_Pricing::is_reseller()))   // revendeur : ses propres prix
            && !(isset($_COOKIE['ispag_allow_prices']) && $_COOKIE['ispag_allow_prices'] === 'false'); // affichés par défaut, masqués seulement après « Masquer les prix »
    }

    /** Pastilles de statut (même logique que la liste des articles). */
    private static function chips($article, bool $show_prices): array {
        $chips = [];
        if (!empty($article->Livre)) {
            $chips[] = [__('Delivered', 'creation-reservoir'), 'ok'];
        } elseif (!empty($article->TimestampDateDeLivraisonFin) && time() > (int) $article->TimestampDateDeLivraisonFin) {
            $chips[] = [__('Not delivered', 'creation-reservoir'), 'late'];
        }
        if ($show_prices && !empty($article->Livre)) {
            $chips[] = !empty($article->invoiced) ? [__('Invoiced', 'creation-reservoir'), 'ok'] : [__('To be invoiced', 'creation-reservoir'), 'warn'];
        }
        // Toute l'équipe ISPAG, avec ou sans manage_order ; jamais un compte externe, même s'il a ce droit
        if (empty($article->DemandeAchatOk) && ISPAG_Capabilities::is_ispag_user()) {
            $chips[] = [__('To order', 'creation-reservoir'), 'warn'];
        }
        return $chips;
    }

    /** En-tête de la fenêtre d'édition (ou de création) dans la trame commune : celui de la fiche, avec les chiffres qui suivent la saisie. */
    public static function edit_header($article, bool $is_new = false) {
        $show_prices = self::shows_prices();
        $gross       = (float) ($article->prix_total_calculé ?? 0);
        $discount    = !empty($article->IdArticleMaster) ? 0.0 : (float) ($article->discount ?? 0);   // un sous-article ne reçoit jamais de rabais
        $qty         = (int) $article->Qty;

        return self::header([
            'title'      => $is_new ? __('New article', 'creation-reservoir') : stripslashes((string) $article->Article),
            'group'      => stripslashes((string) ($article->Groupe ?? '')),
            'is_variant' => !empty($article->is_variant),
            'chips'      => $is_new ? [] : self::chips($article, $show_prices),
            'qty'        => $qty,
            'unit_gross' => $show_prices ? $gross : null,
            'unit_net'   => null,
            'discount'   => $discount,
            'total'      => $show_prices ? round($gross * (1 - $discount / 100), 2) * $qty : null,
            'currency'   => get_option('wpcb_currency'),
            'frame'      => true,
            'live'       => true,
        ]);
    }

    /** Données normalisées d'un article de projet. */
    public static function from_project($article) {
        $is_staff        = current_user_can('manage_order');
        $show_prices     = self::shows_prices();
        $fmt = function ($ts) { return $ts ? date('d.m.Y', (int) $ts) : '-'; };

        $info = [];
        if ($is_staff && $show_prices && !empty($article->fournisseur_nom)) {
            $info[] = [__('Supplier', 'creation-reservoir'), $article->fournisseur_nom];
        }
        if (ISPAG_Article_Repository::is_intervention($article->Type ?? 0)) {
            $info[] = [__('Intervention start', 'creation-reservoir'), $fmt($article->TimestampDateDeLivraison ?? 0)];
            $info[] = [__('Intervention end', 'creation-reservoir'), $fmt($article->TimestampDateDeLivraisonFin ?? 0)];
        } else {
            $info[] = [__('Factory departure', 'creation-reservoir'), $fmt($article->TimestampDateDeLivraison ?? 0)];
            $info[] = [__('Delivery ETA', 'creation-reservoir'), $fmt($article->TimestampDateDeLivraisonFin ?? 0)];
        }

        // Documents liés à l'article : plans, validations, pièces jointes… (historique de l'article)
        $documents = [];
        $deal_id   = (int) ($article->hubspot_deal_id ?? 0);
        $repo      = new ISPAG_Article_Repository();
        foreach ($repo->get_all_article_documents($deal_id, (int) $article->Id) as $doc) {
            $documents[] = ['label' => __($doc['label'], 'creation-reservoir'), 'url' => $doc['url'], 'date' => $doc['date']];
        }
        // Calcul de prix : note générée par le site (gestion des commandes et droit de voir les prix de vente)
        if (ISPAG_Pricing_Files::can_view('project')) {
            if (ISPAG_Pricing_Files::exists((int) $article->Id, 'project')) {
                $documents[] = ['label' => __('Price calculation note', 'creation-reservoir'), 'url' => ISPAG_Pricing_Files::url((int) $article->Id, 'project'), 'date' => date_i18n('d.m.Y', filemtime(ISPAG_Pricing_Files::path((int) $article->Id, 'project')))];
            }
        }

        // Documents générés par le site (croquis, fiche technique, certificat, plaque signalétique, notice)
        $tools = [];
        $deal_ref = $article->hubspot_deal_id ?? 0;
        if ($is_staff || !empty($article->last_drawing_url)) {
            $tools[] = (string) apply_filters('ispag_get_sketch_btn', '', $article, $deal_ref);
        }
        $tools[] = (string) apply_filters('ispag_get_technical_sheet_btn', null, $article, $deal_ref);
        $tools[] = (string) apply_filters('ispag_get_welding_certificat_btn', null, $article, $deal_ref);
        if ($article->Type == 1 && ($article->last_doc_type['slug'] ?? '') == 'drawingApproval') {
            $tools[] = (string) apply_filters('ispag_get_namesplate_btn', null, $article->Id);
        }
        if ($is_staff && $article->Type == 1) {
            $tools[] = (string) apply_filters('ispag_get_digital_twin_btn', '', $article, $deal_ref);   // fiche numérique (QR code) et carnet d'entretien
        }
        $tools = array_values(array_filter($tools, function ($h) { return trim(strip_tags($h, '<a><button>')) !== ''; }));

        return [
            'id'          => (int) ($article->Id ?? 0),
            'group'       => stripslashes((string) ($article->Groupe ?? '')),
            'is_variant'  => !empty($article->is_variant),
            'chips'       => self::chips($article, $show_prices),
            'edit_id'     => $is_staff ? (int) $article->Id : 0,
            'title'       => stripslashes((string) $article->Article),
            'subtitle'    => '',
            'image_html'  => ISPAG_Article_Repository::image_html($article->image, 'ispag-modal-img-fluid', 50),
            'description' => $article->Description ?? '',
            'qty'         => (int) $article->Qty,
            // Prix brut unitaire (avant remise), repris dans l'en-tête pour être copié dans le logiciel d'offres
            'unit_gross'  => $show_prices ? (float) ($article->prix_total_calculé ?? 0) : null,
            'unit_net'    => $show_prices ? (float) ($article->prix_net_calculé ?? 0) : null,
            'discount'    => !empty($article->IdArticleMaster) ? 0.0 : (float) ($article->discount ?? 0),
            'total'       => $show_prices ? (float) ($article->prix_net_calculé ?? 0) * (int) $article->Qty : null,
            'currency'    => get_option('wpcb_currency'),
            'info'        => $info,
            'steps'       => [
                [__('Purchase requested', 'creation-reservoir'), !empty($article->DemandeAchatOk)],
                [__('Drawing approved', 'creation-reservoir'), self::has_drawing_approval_doc($article)],
                [__('Delivered', 'creation-reservoir'), !empty($article->Livre)],
                [__('Invoiced', 'creation-reservoir'), !empty($article->invoiced)],
            ],
            'documents'   => $documents,
            'tools'       => $tools,
            'is_staff'    => $is_staff,
        ];
    }

    /**
     * Plan validé = un document drawingApproval est lié à la cuve (sinon, plan non approuvé).
     */
    private static function has_drawing_approval_doc($article): bool
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}achats_historique WHERE Historique = %s AND ClassCss = 'drawingApproval'",
            (string) $article->Id
        )) > 0;
    }
}
