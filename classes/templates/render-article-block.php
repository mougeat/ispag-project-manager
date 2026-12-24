<?php
defined('ABSPATH') || exit;
$article_not_invoiced = null;
$badge_text = ''; // Initialisation de la variable badge

$can_view_prices = current_user_can('display_sales_prices');

// Pastilles à côté du prix (équipe ISPAG seulement) : prix forcé à la main ; formule « coût complet » (administrateurs, phase de test)
$price_flags = '';
$price_detail = '';
if ($can_view_prices && class_exists('ISPAG_Change_Notifier') && ISPAG_Change_Notifier::is_ispag_member(get_current_user_id())) {
    $flag_manual = (int) ($article->is_manual_price ?? 0) === 1;
    if ($flag_manual) {
        $price_flags .= '<i class="fas fa-lock ispag-price-flag ispag-price-flag--manual" style="color:#d97706;margin-right:4px" title="' . esc_attr__('Manual price: forced by hand, not calculated', 'creation-reservoir') . '" aria-label="' . esc_attr__('Manual price: forced by hand, not calculated', 'creation-reservoir') . '"></i>';
    }
    // Le prix manuel garde la priorité : la formule n'est signalée que si elle est réellement utilisée
    // Calculatrice visible par toute l'équipe ISPAG, détail du calcul au survol (décision de Cyril du 18.12.2026)
    // Détail du calcul au survol du prix brut, quelle que soit la règle (décision de Cyril du 19.12.2026, membres ISPAG seulement)
    if (class_exists('ISPAG_Article_Pricing')) {
        $price_detail = (new ISPAG_Article_Pricing())->price_detail((int) $article->Id);
    }
    if (!$flag_manual && class_exists('ISPAG_Full_Cost_Pricing') && ISPAG_Full_Cost_Pricing::flagged($article->Id)) {
        $price_flags .= ISPAG_Full_Cost_Pricing::calculator_icon($price_detail !== '' ? $price_detail : ISPAG_Full_Cost_Pricing::line_detail((int) $article->Id, (float) ($article->prix_total_calculé ?? 0)));
    }
}
// Prix revendeur reporté par le client (à valider / validé) : pastille pour l'équipe ISPAG, clic = valider
if ($can_view_prices && class_exists('ISPAG_Reseller_Pricing') && ISPAG_Reseller_Pricing::is_staff() && ISPAG_Reseller_Pricing::has_column()) {
    $price_flags .= ISPAG_Reseller_Pricing::line_flag($article);
}
// Bureaux d'ingénieurs : prix brut (avant rabais) des lignes cuve et isolation seulement, sans total ni marge
// Revendeur : ses propres prix (prix brut, rabais, net, total de la ligne), sans pastilles ni marges
$reseller_view = !$can_view_prices && class_exists('ISPAG_Reseller_Pricing') && ISPAG_Reseller_Pricing::is_reseller();
$show_gross_only = !$can_view_prices && !$reseller_view && current_user_can('view_tank_gross_price') && in_array((int) $article->Type, [1, 2], true);

// Plan : chargé pour les cuves par le dépôt d'articles ; pour les autres produits (standard, accessoires…) on le cherche ici, en simple consultation
if (!isset($article->last_drawing_url) && (int) $article->Type !== 1) {
    $article->last_drawing_url = apply_filters('ispag_get_last_drawing_url', '', $article->Id);
    if (!empty($article->last_drawing_url)) {
        $article->last_drawing_id = apply_filters('ispag_get_last_drawing_id', '', $article->Id);
        $article->last_doc_type   = apply_filters('ispag_get_if_last_drawing_or_modif', '', $article->Id);
    }
}
// Seules les cuves spéciales se valident : le plan d'un produit standard s'affiche, sans validation possible
$plan_can_be_validated = ((int) $article->Type === 1 && empty($article->IdArticleStandard));

// Logique d'alertes
if($article->Livre && !$article->invoiced){
    $article_not_invoiced = 'ispag-article-not-invoiced';
    $badge_text = __('To be invoiced', 'creation-reservoir'); // Traductible (A facturer)
}

$article_not_delivered = null;
if(!$article->Livre && time() > $article->TimestampDateDeLivraisonFin && $article->TimestampDateDeLivraisonFin != 0){
    $article_not_delivered = 'ispag-article-not-delivered';
    if (empty($badge_text)) {
        $badge_text = __('Not delivered', 'creation-reservoir'); // Traductible (Non livré)
    }
}
$is_qotation = filter_input(INPUT_GET, 'qotation', FILTER_VALIDATE_BOOLEAN) ?? false;
$is_variant = !empty($article->is_variant);   // variante : ni dans le prix de vente total, ni (côté achats) dans les coûts du projet
?>

<div class="ispag-article ispag-article--row<?php echo $is_variant ? ' ispag-article--variant' : ''; ?> <?php echo $class_secondary; ?> <?php echo $class_archived; ?> <?php echo $article_not_invoiced; ?> <?php echo $article_not_delivered; ?>"
     data-article-id="<?php echo $id; ?>"
     data-level-secondary="<?php echo $class_secondary; ?>"
     data-badge="<?php echo esc_attr($badge_text); ?>">

    <div class="ispag-loading-overlay"><?php echo function_exists( 'ispag_loader_html' ) ? ispag_loader_html( '', 'pill' ) : '<div class="ispag-spinner"></div>'; ?></div>

    <div class="ispag-article-visual-group">
        <?php if ($user_can_manage_order && empty($class_secondary) && empty($class_archived)): ?>
            <span class="ispag-drag-handle" draggable="true" title="<?php echo esc_attr__('Drag to another group to move this article', 'creation-reservoir'); ?>"><i class="fas fa-grip-vertical" aria-hidden="true"></i></span>
        <?php endif; ?>
        <input type="checkbox" class="ispag-article-checkbox" data-article-id="<?php echo $id; ?>" <?php echo $checked_attr; ?> aria-label="<?php esc_attr_e('Select', 'creation-reservoir'); ?>">
        <div class="ispag-article-image">
            <?php echo ISPAG_Article_Repository::image_html($article->image); ?>
            <?php if(!$article->customer_visible): ?>
                <span class="ispag-article-not-visible" title="<?php echo esc_attr(__('Not visible to customer', 'creation-reservoir')); ?>"><i class="fas fa-eye-slash"></i></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="ispag-article-header">
        <div class="ispag-title-container">
            <span class="ispag-article-title"><?php echo esc_html(stripslashes($titre)); ?></span>
        </div>

        <div class="ispag-article-meta">
            <?php echo apply_filters('ispag_get_welding_text', null, $article->Id, false); ?>
        </div>

        <div class="ispag-article-chips">
            <?php if ($is_variant): ?>
                <span class="ispag-chip ispag-chip--variant" title="<?php echo esc_attr__('Not counted in the total sales price, nor its purchases in the project costs', 'creation-reservoir'); ?>"><i class="fas fa-code-branch" aria-hidden="true"></i><?php esc_html_e('Variant', 'creation-reservoir'); ?></span>
            <?php endif; ?>
            <?php if (!empty($article->IdArticleStandard) && class_exists('ISPAG_Standard_Articles_Pages') && ISPAG_Standard_Articles_Pages::can_view()): ?>
                <a href="<?php echo esc_url(ISPAG_Standard_Article_Service::article_url((int) $article->IdArticleStandard)); ?>" target="_blank" rel="noopener" class="ispag-chip ispag-chip--info ispag-chip--link ispag-std-link-btn" title="<?php echo esc_attr__('Standard article', 'creation-reservoir'); ?>">📦 <?php esc_html_e('Standard', 'creation-reservoir'); ?></a>
            <?php endif; ?>

            <?php if ($article->Livre): ?>
                <span class="ispag-chip ispag-chip--ok">✔ <?php esc_html_e('Delivered', 'creation-reservoir'); ?></span>
            <?php elseif ($article_not_delivered): ?>
                <span class="ispag-chip ispag-chip--late">⚠ <?php esc_html_e('Not delivered', 'creation-reservoir'); ?></span>
            <?php endif; ?>

            <?php if ($can_view_prices && $article->Livre && $article->invoiced): ?>
                <span class="ispag-chip ispag-chip--ok" title="<?php echo esc_attr($article->date_facturation); ?>">💲 <?php esc_html_e('Invoiced', 'creation-reservoir'); ?></span>
            <?php elseif ($can_view_prices && $article_not_invoiced): ?>
                <span class="ispag-chip ispag-chip--warn">💲 <?php esc_html_e('To be invoiced', 'creation-reservoir'); ?></span>
            <?php endif; ?>

            <?php // Toute l'équipe ISPAG, avec ou sans manage_order ; jamais un compte externe, même s'il a ce droit ?>
            <?php if (empty($article->DemandeAchatOk) && ISPAG_Capabilities::is_ispag_user()): ?>
                <span class="ispag-chip ispag-chip--warn" title="<?php echo esc_attr__('Purchase not requested yet', 'creation-reservoir'); ?>">🛒 <?php esc_html_e('To order', 'creation-reservoir'); ?></span>
            <?php endif; ?>

            <?php // Cuve hors catalogue : isolation demandée, sans prix tant qu'ISPAG n'a pas ajouté sa ligne (ispag-tank-builder) ?>
            <?php $insulation_to_price = (int) $article->Type === 1 && ISPAG_Capabilities::is_ispag_user() ? (string) apply_filters('ispag_insulation_to_price', '', $id) : ''; ?>
            <?php if ($insulation_to_price !== ''): ?>
                <span class="ispag-chip ispag-chip--warn" title="<?php echo esc_attr($insulation_to_price . ' : ' . __('not in the price yet. Add an insulation line to the group of this tank.', 'creation-reservoir')); ?>">⚠ <?php esc_html_e('Insulation to be priced', 'creation-reservoir'); ?></span>
            <?php endif; ?>

            <?php if (!empty($article->last_drawing_url) && !empty($article->last_doc_type['slug'])):
                $is_to_approve = ($plan_can_be_validated && ($user_can_manage_order || $user_is_owner) && $article->last_doc_type['slug'] == 'product_drawing');
                $url_plan = $is_to_approve
                            ? apply_filters('ispag_plan_validation_url', '/validation-plan-2?drawing_id=' . $article->last_drawing_id . '&article_id=' . $id, $id, $article->last_drawing_id)
                            : $article->last_drawing_url;
                $text_plan = $is_to_approve ? __('Check drawing for validation', 'creation-reservoir') : __('Drawing', 'creation-reservoir');
                $slug = $article->last_doc_type['slug'];
                $badge_label = (!$plan_can_be_validated && in_array($slug, ['product_drawing', 'drawingApproval'], true)) ? __('Drawing', 'creation-reservoir') : (($slug == 'product_drawing') ? __('Drawing to be approved', 'creation-reservoir') : (($slug == 'drawingApproval') ? __('Drawing approved', 'creation-reservoir') : __($article->last_doc_type['label'], 'creation-reservoir')));
                $chip_class = (!$plan_can_be_validated) ? 'ispag-chip--info' : (($slug == 'drawingApproval') ? 'ispag-chip--ok' : (($slug == 'product_drawing') ? 'ispag-chip--warn' : 'ispag-chip--info'));
            ?>
                <a href="#" onclick="window.open('<?php echo esc_url($url_plan); ?>', '_blank', 'width=1000,height=800'); return false;" class="ispag-chip <?php echo $chip_class; ?> ispag-chip--link" title="<?php echo esc_attr($text_plan); ?>">📐 <?php echo esc_html($badge_label); ?></a>
            <?php endif; ?>

            <?php // Croquis : badge direct (avec un plan, réservé à l'administrateur et au chef de projet) ?>
            <?php echo apply_filters('ispag_get_sketch_chip', '', $article, $deal_id); ?>

            <?php foreach ($article->documents as $doc): ?>
                <a href="<?php echo esc_url($doc['url']); ?>" target="_blank" class="ispag-chip ispag-chip--info ispag-chip--link">📄 <?php echo esc_html__($doc['label'], 'creation-reservoir'); ?></a>
            <?php endforeach; ?>

            <?php if (ISPAG_Article_Repository::is_intervention($article->Type)): ?>
                <?php $intervention = ISPAG_Article_Repository::format_period($article->TimestampDateDeLivraison ?? 0, $article->TimestampDateDeLivraisonFin ?? 0); ?>
                <?php if ($intervention !== ''): ?>
                    <span class="ispag-chip ispag-chip--date" title="<?php echo esc_attr($article->Livre ? __('Intervention carried out', 'creation-reservoir') : __('Planned intervention', 'creation-reservoir')); ?>">🔧 <?php echo esc_html($intervention); ?></span>
                <?php endif; ?>
            <?php elseif (!empty($article->TimestampDateDeLivraisonFin)): ?>
                <span class="ispag-chip ispag-chip--date" title="<?php echo esc_attr($article->Livre ? __('Delivered on', 'creation-reservoir') : __('Delivery ETA', 'creation-reservoir')); ?>">📦 <?php echo esc_html($article->date_livraison); ?></span>
            <?php endif; ?>
        </div>
        <?php echo ISPAG_Edit_Unlock::note_html($id); ?>
    </div>

    <?php if(!$is_qotation): ?>
    <div class="ispag-article-prices">
        <?php if ($can_view_prices || $reseller_view): ?>
            <div class="ispag-article-gross fields-prices<?php echo $price_detail !== '' ? ' ispag-price-detail-toggle' : ''; ?>" title="<?php echo esc_attr($price_detail !== '' ? __('Gross unit price', 'creation-reservoir') . "\n\n" . $price_detail : __('Gross unit price', 'creation-reservoir')); ?>"<?php if ($price_detail !== ''): ?> role="button" tabindex="0" data-price-detail="<?php echo esc_attr(__('Gross unit price', 'creation-reservoir') . "\n\n" . $price_detail); ?>"<?php endif; ?>><?php echo $price_flags; ?><?php echo $prix_brut; ?> <small><?php esc_html_e('gross', 'creation-reservoir'); ?></small></div>
        <?php endif; ?>
        <div class="ispag-article-qty"><b><?php echo $qty; ?></b> <?php esc_html_e('pcs', 'creation-reservoir'); ?></div>
        <div class="fields-prices">
        <?php if ($can_view_prices || $reseller_view): ?>
            <!-- AFFICHAGE DU DETAILS DE PRIX D'UNE CUVE -->
            <input type="hidden" name="tank-bare-price" id="tank-bare-price-<?php echo $article->Id; ?>">
            <input type="hidden" name="tank-accessories-price" id="tank-acc-price-<?php echo $article->Id; ?>">

            <div class="ispag-article-unit">× <span class="ispag-article-prix-net"><?php echo $prix_net; ?></span>
                <?php if ((float) $article->discount > 0 && empty($article->IdArticleMaster)): ?><span class="ispag-article-rabais">−<?php echo $rabais; ?>%</span><?php endif; ?>
            </div>
            <div class="ispag-article-total<?php echo $is_variant ? ' is-excluded' : ''; ?>"<?php echo $is_variant ? ' title="' . esc_attr__('Variant: not counted in the total', 'creation-reservoir') . '"' : ''; ?>><?php echo number_format((float) $article->prix_net_calculé * (int) $qty, 2, '.', ' '); ?> <small><?php echo esc_html(get_option('wpcb_currency')); ?></small></div>
            <?php if ($is_variant): ?><span class="ispag-variant-note"><i class="fas fa-ban" aria-hidden="true"></i><?php esc_html_e('Not counted', 'creation-reservoir'); ?></span><?php endif; ?>
        <?php elseif ($show_gross_only): ?>
            <div class="ispag-article-unit" title="<?php echo esc_attr__('Indicative price: only an offer from ISPAG gives a valid price.', 'creation-reservoir'); ?>">× <span class="ispag-article-prix-net"><?php echo $prix_brut; ?></span> <small>(<?php esc_html_e('indicative', 'creation-reservoir'); ?>)</small></div>
            <div class="ispag-article-total"><?php echo number_format((float) $article->prix_total_calculé * (int) $qty, 2, '.', ' '); ?> <small><?php echo esc_html(get_option('wpcb_currency')); ?></small></div>
        <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="ispag-article-actions">
        <button type="button" class="ispag-btn ispag-btn-secondary-outlined ispag-btn-view" data-article-id="<?php echo $id; ?>" title="<?php echo esc_attr__('See product', 'creation-reservoir'); ?>"><i class="fas fa-search"></i></button>

        <?php if (($user_can_generate_tank && empty($article->DemandeAchatOk)) || $user_can_manage_order || ($own_articles_only && $user_can_edit_article)): ?>
            <button type="button" class="ispag-btn ispag-btn-warning-outlined ispag-btn-edit" data-article-id="<?php echo $id; ?>" data-deal-id="<?php echo $article->hubspot_deal_id; ?>" title="<?php echo esc_attr__('Edit product', 'creation-reservoir'); ?>"><i class="fas fa-edit"></i></button>
        <?php endif; ?>

        <div class="ispag-more">
            <button type="button" class="ispag-btn ispag-btn-grey-outlined ispag-more-toggle" aria-haspopup="true" aria-expanded="false" title="<?php echo esc_attr__('More actions', 'creation-reservoir'); ?>"><i class="fas fa-ellipsis-h"></i></button>
            <div class="ispag-more-menu" role="menu">
                <?php
                // Outils générés par d'autres plugins (croquis, fiche technique, certificat, plaque, raccords…)
                // Le croquis est maintenant un badge visible directement (voir plus haut)
                // Un ingénieur garde toujours Raccords, Échangeur, Manuel, Simulateur et Vue 3D, même une fois la demande d'achat faite
                $is_engineer = in_array('ingenieur', (array) wp_get_current_user()->roles, true);
                $can_tank_tools = (($user_can_generate_tank && (empty($article->DemandeAchatOk) || $is_engineer)) || $user_can_manage_order) && $article->Type == 1;
                $split_tools = has_filter('ispag_get_tank_tools_btn');   // ISPAG Tank Builder à jour : Raccords seul, puis les outils plus bas ; sinon l'ancien bloc tout-en-un

                // Ordre : Raccords, Échangeur, Fiche technique, Manuel, Simulateur, Vue 3D (puis réalité augmentée)
                if ($can_tank_tools) {
                    echo apply_filters($split_tools ? 'ispag_get_fitting_only_btn' : 'ispag_get_fitting_btn', '', $id);
                    // Le bouton « Heat exchanger » est suivi de sa modale : la modale sort du menu (sinon elle disparaît avec lui)
                    $hex_html = (string) $article->btn_heatExchanger;
                    $hex_cut  = strpos($hex_html, '<div id="exchangerModal_');
                    echo $hex_cut === false ? $hex_html : substr($hex_html, 0, $hex_cut);
                    $hex_modal = $hex_cut === false ? '' : substr($hex_html, $hex_cut);
                }
                echo apply_filters('ispag_get_technical_sheet_btn', null, $article, $deal_id);
                echo apply_filters('ispag_get_welding_certificat_btn', null, $article, $deal_id);
                if ($article->Type == 1 && $article->last_doc_type['slug'] == 'drawingApproval') echo apply_filters('ispag_get_namesplate_btn', null, $article->Id);
                if ($article->Type == 1 && (current_user_can('administrator') || $is_engineer)) {
                    echo '<button type="button" class="ispag-btn ispag-more-item" onclick="generateNoticePDF(' . esc_js($article->Id) . ', \'fr\')"><span class="dashicons dashicons-book-alt"></span> ' . esc_html__('Download usermanueal', 'creation-reservoir') . '</button>';
                }
                if ($can_tank_tools && $split_tools) {
                    echo apply_filters('ispag_get_tank_tools_btn', '', $id);   // Simulateur, Vue 3D, réalité augmentée
                }
                ?>
                <?php if ($user_can_manage_order && current_user_can('create_articles')): ?>
                    <button type="button" class="ispag-btn ispag-btn-copy ispag-more-item" data-article-id="<?php echo $id; ?>"><i class="fas fa-copy"></i> <?php esc_html_e('Replicate', 'creation-reservoir'); ?></button>
                <?php endif; ?>
                <?php if ($user_can_manage_order): ?>
                    <button type="button" class="ispag-btn ispag-toggle-variant ispag-more-item"
                        data-article-id="<?php echo esc_attr($article->Id); ?>"
                        data-nonce="<?php echo esc_attr(wp_create_nonce('ispag_nonce')); ?>"><i class="fas fa-code-branch"></i> <?php echo esc_html($is_variant ? __('Count in the total', 'creation-reservoir') : __('Set as variant', 'creation-reservoir')); ?></button>
                    <button type="button" class="ispag-btn ispag-toggle-archive <?php echo esc_attr($button_class); ?> ispag-more-item"
                        data-article-id="<?php echo esc_attr($article->Id); ?>"
                        data-nonce="<?php echo esc_attr(wp_create_nonce('ispag_nonce')); ?>"><?php echo $button_icon; ?> <?php echo esc_html($button_text); ?></button>
                <?php endif; ?>
                <?php if ($user_can_manage_order || ($own_articles_only && $user_can_edit_article)): ?>
                    <button type="button" class="ispag-btn ispag-btn-delete ispag-more-item" data-article-id="<?php echo $id; ?>"<?php if ($own_articles_only) echo ' data-confirm="' . esc_attr__('Delete this item for good? Its insulation and welding lines are deleted with it.', 'creation-reservoir') . '"'; ?>><i class="fas fa-trash"></i> <?php esc_html_e('Delete', 'creation-reservoir'); ?></button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php echo $hex_modal ?? ''; ?>

</div>
