<?php
defined('ABSPATH') || exit;
/**
 * ISPAG Article Edit Modal View
 * @version     2.1.8
 */
$user_can = current_user_can('manage_order'); 
$can_view_prices = current_user_can('display_sales_prices');
// Prix affichés par défaut ; seul « Masquer les prix » (cookie ispag_allow_prices = false) les cache (même règle que price-visibility.js)
$allow_display_sensible_info = !(isset($_COOKIE['ispag_allow_prices']) && $_COOKIE['ispag_allow_prices'] === 'false');
$pricing_card_shown = $can_view_prices && $allow_display_sensible_info;
// Trame commune avec la fiche à la loupe (voir ISPAG_Article_View::wants_frame). La création d'un réservoir garde sa disposition :
// l'assistant par étapes (tank-wizard.js) s'appuie dessus.
$frame = ISPAG_Article_View::wants_frame() && !($is_new && $article->Type == 1);
// Bloc « Variante » : affiché dans la carte Tarification (ou sous l'image si cette carte est masquée)
ob_start();
?>
<label class="ispag-variant-toggle" for="is_variant_<?= (int) ($article->Id ?? 0) ?>">
    <span class="ispag-variant-text">
        <strong><?= __('Variant', 'creation-reservoir') ?></strong>
        <small><?= __('Not counted in the total sales price nor in the project costs', 'creation-reservoir') ?></small>
    </span>
    <input type="hidden" name="has_variant_field" value="1">
    <input type="checkbox" class="ispag-sw-input" name="is_variant" id="is_variant_<?= (int) ($article->Id ?? 0) ?>" value="1" <?= !empty($article->is_variant) ? 'checked' : '' ?>>
    <span class="ispag-variant-state"><span class="is-on"><?= __('Yes', 'creation-reservoir') ?></span><span class="is-off"><?= __('No', 'creation-reservoir') ?></span></span>
</label>
<?php
$variant_toggle_html = ob_get_clean();

// Ligne « Groupe / Quantité / Article maître » : en tête de la fenêtre pour les articles standard ET pour les réservoirs en édition
// (même ligne partout). À la création d'un réservoir, l'assistant garde la carte « Classification » comme dernière étape ;
// l'échangeur à plaques (type 5) garde aussi sa carte. Un seul des deux emplacements est rendu : pas de doublon de name="group".
$classification_on_top = $frame || ($article->Type != 1 && $article->Type != 5) || ($article->Type == 1 && !$is_new);
ob_start();
?>
<div class="ispag-art-row">
    <div class="ispag-field">
        <label><?= __('Group', 'creation-reservoir') ?></label>
        <input type="text" name="group" list="group-list" value="<?= esc_attr(stripslashes($article->Groupe)) ?>" autocomplete="off">
        <datalist id="group-list">
            <?php foreach ($groupes as $groupe): ?>
                <option value="<?= esc_attr(stripslashes($groupe)) ?>">
            <?php endforeach; ?>
        </datalist>
    </div>
    <div class="ispag-field ispag-field--qty">
        <label><?= __('Quantity', 'creation-reservoir') ?></label>
        <input type="number" name="qty" value="<?= esc_attr($article->Qty) ?>" step="any" min="0">
    </div>
    <?php if ($user_can): ?>
        <div class="ispag-field">
            <label><?= __('Master article', 'creation-reservoir') ?></label>
            <select name="master_article">
                <option value="0">—</option>
                <?php foreach ($article->master_articles as $groupe => $articles): ?>
                    <optgroup label="<?= esc_attr($groupe) ?>">
                        <?php foreach ($articles as $article_master): ?>
                            <option value="<?= esc_attr($article_master->Id) ?>" <?= $article->IdArticleMaster == $article_master->Id ? 'selected' : '' ?>>
                                <?= esc_html($article_master->Article) ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
</div>
<?php
$classification_row_html = ob_get_clean();
?>

<form class="ispag-edit-article-form<?= $frame ? ' ispag-frame' . ($article->Type == 1 ? ' ispag-frame--tank' : '') : '' ?>" id="ispag-edit-article-form" <?= $id_attr ?>>
    <input type="hidden" id="current-editing-article-id" value="<?= esc_attr($article->Id ?? 0) ?>">
    <input type="hidden" name="IdArticleStandard" value="<?= esc_attr($article->IdArticleStandard ?? 0) ?>">
    <input type="hidden" name="isProjectOrPurchase" value="project">
    
    <?php if ($is_new): ?>
        <input type="hidden" name="type" value="<?= esc_attr($article->Type) ?>">
    <?php endif; ?>

    <?php // Chaque bloc est préparé une seule fois, puis placé selon la disposition (en bas du fichier)
    ob_start(); ?>
        <div class="ispag-art-main" id="ispag-title-description-area">
            <?php if ($article->Type == 1): ?>
                <?php if ($classification_on_top && !$frame) echo $classification_row_html; ?>
                <div id="ispag-tank-form-container">
                    <?php do_action('ispag_render_tank_form', $article->Id); ?>
                </div>
                <div class="ispag-modal-grid ispag-tank-dimensions-wrap">
                    <?php do_action('ispag_render_tank_dimensions_form', $article->Id); ?>
                </div>
            <?php elseif ($article->Type == 5): ?>
                <div class="ispag-exchanger-form-container">
                    <?php echo apply_filters('ispag_render_plate_heat_exchanger_form', $article->Id); ?>
                </div>

            <?php else:
                $description = str_ireplace(['<br>', '<br />', '<br/>'], "\n", $article->Description);
                $description = stripslashes($description);
                $has_standard = !empty($article->IdArticleStandard);
            ?>
                <div class="ispag-field ispag-field--title">
                    <label for="article-title"><strong><?= __('Title', 'creation-reservoir') ?></strong></label>
                    <input type="text" name="article_title" value="<?= esc_attr(stripslashes($article->Article)) ?>" list="standard-titles" id="article-title" data-type="<?= esc_attr($article->Type) ?>" autocomplete="off" placeholder="<?= esc_attr__('Type to search the standard articles…', 'creation-reservoir') ?>">
                    <datalist id="standard-titles">
                        <?php foreach ($standard_titles['titles'] as $title): ?>
                            <option value="<?= esc_attr($title['title']) ?>" data-id="<?= esc_attr($title['id']) ?>">
                        <?php endforeach; ?>
                    </datalist>
                    <div class="ispag-standard-banner" id="ispag-standard-banner"<?= $has_standard ? '' : ' hidden' ?>>
                        <span class="dashicons dashicons-yes-alt"></span>
                        <span class="ispag-standard-text"><?= __('Standard article: fields filled in from the catalogue', 'creation-reservoir') ?></span>
                        <button type="button" class="ispag-standard-detach"><?= __('Detach', 'creation-reservoir') ?></button>
                    </div>
                </div>

                <?php if (!$frame) echo $classification_row_html; ?>

                <div class="ispag-field">
                    <label for="article-description"><strong><?= __('Description', 'creation-reservoir') ?></strong></label>
                    <textarea name="description" id="article-description" rows="8"><?= esc_textarea($description) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
    <?php $main_html = ob_get_clean(); ob_start(); ?>
            <div class="ispag-modal-left visual-container" id="modal_img">
                <div class="image-wrapper" data-type-image="<?= esc_attr(ISPAG_Article_Repository::type_image($article->Type ?? 0)) ?>">
                    <?php echo ISPAG_Article_Repository::image_html($article->image ?? '', 'responsive-svg', 50); ?>
                </div>
            </div>
            <?php if (!$frame && $can_view_prices && $allow_display_sensible_info && $article->Type != 1 && $article->Type != 5): // trame commune : le total est dans l'en-tête ?>
                <div class="ispag-art-summary" id="ispag-art-summary" aria-live="polite">
                    <span class="ispag-art-summary-label"><?= __('Line total', 'creation-reservoir') ?></span>
                    <span class="ispag-art-summary-total" id="ispag-art-summary-total">—</span>
                    <span class="ispag-art-summary-note" id="ispag-art-summary-note"></span>
                </div>
            <?php endif; ?>
            <?php if ($user_can && !$pricing_card_shown): echo $variant_toggle_html; endif; ?>
    <?php $side_html = ob_get_clean(); ob_start(); ?>
        <?php if ($user_can && $allow_display_sensible_info): ?>
        <div class="ispag-art-card detail-block">
            <h3><span class="dashicons dashicons-calendar-alt"></span> <?= __('Logistics', 'creation-reservoir') ?></h3>
            <div class="ispag-field">
                <label><?= __('Supplier', 'creation-reservoir') ?></label>
                <input type="text" name="supplier" id="tank-supplier-display" value="<?= esc_attr($article->fournisseur_nom) ?>" list="supplier-list" data-value="<?= esc_attr($article->fournisseur_nom) ?>" autocomplete="off">
                <datalist id="supplier-list">
                    <?php foreach ($standard_titles['suppliers'] as $supplier) : ?>
                        <option value="<?= esc_attr($supplier['name']) ?>" data-id="<?= esc_attr($supplier['id']) ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div class="ispag-art-row">
                <div class="ispag-field">
                    <label><?= ISPAG_Article_Repository::is_intervention($article->Type) ? __('Intervention start', 'creation-reservoir') : __('Factory departure', 'creation-reservoir') ?></label>
                    <input type="date" name="date_depart" value="<?= $article->TimestampDateDeLivraison ? date('Y-m-d', $article->TimestampDateDeLivraison) : '' ?>">
                </div>
                <div class="ispag-field">
                    <label><?= ISPAG_Article_Repository::is_intervention($article->Type) ? __('Intervention end', 'creation-reservoir') : __('Delivery ETA', 'creation-reservoir') ?></label>
                    <input type="date" name="date_eta" value="<?= $article->TimestampDateDeLivraisonFin ? date('Y-m-d', $article->TimestampDateDeLivraisonFin) : '' ?>">
                </div>
            </div>
        </div>
        <?php endif; ?>
    <?php $logistics_html = ob_get_clean(); ob_start(); ?>
        <?php if (!$can_view_prices && !$is_new && !empty($article->Id) && class_exists('ISPAG_Reseller_Pricing') && ISPAG_Reseller_Pricing::is_reseller()): ?>
        <?php // Revendeur : ses prix en lecture seule (aucun champ modifiable : le prix se reporte depuis le bloc « Votre prix d'achat ») ?>
        <div class="ispag-art-card detail-block">
            <h3><span class="dashicons dashicons-cart"></span> <?= __('Pricing', 'creation-reservoir') ?></h3>
            <ul class="info-list">
                <li><strong><?= __('Gross unit price', 'creation-reservoir') ?></strong> <span class="ispag-rp-card-gross"><?= esc_html(number_format((float) $article->prix_total_calculé, 2, '.', ' ') . ' ' . get_option('wpcb_currency')) ?></span></li>
                <?php if ((float) $article->discount > 0 && empty($article->IdArticleMaster)): ?>
                <li><strong><?= __('Discount', 'creation-reservoir') ?></strong> <span><?= esc_html(number_format((float) $article->discount, 2, '.', ' ')) ?> %</span></li>
                <?php endif; ?>
                <li><strong><?= __('Net unit price', 'creation-reservoir') ?></strong> <span class="ispag-rp-card-net"><?= esc_html(number_format((float) $article->prix_net_calculé, 2, '.', ' ') . ' ' . get_option('wpcb_currency')) ?></span></li>
            </ul>
        </div>
        <?php endif; ?>

        <?php if ($can_view_prices && $allow_display_sensible_info): ?>
        <div class="ispag-art-card detail-block">
            <h3><span class="dashicons dashicons-cart"></span> <?= __('Pricing', 'creation-reservoir') ?></h3>
            <div class="ispag-art-row">
                <div class="ispag-field ispag-field--price">
                    <label><?= __('Gross unit price', 'creation-reservoir') ?> (<?= esc_html(get_option('wpcb_currency') ?: 'CHF') ?>)</label>
                    <input type="text" name="sales_price" class="js-sales-price-input" value="<?= esc_attr($article->prix_total_calculé) ?>" <?= checked($article->is_manual_price, 0) ? 'disabled' : '' ?>>
                </div>
                <div class="ispag-field ispag-field--discount">
                    <label><?= __('Discount', 'creation-reservoir') ?> (%)</label>
                    <input type="text" name="discount" value="<?= esc_attr($article->discount) ?>">
                </div>
            </div>
            <?php if ($article->Type == 1): ?>
                <div id="ispag-tank-price-slot"></div>
            <?php endif; ?>
            <?php if ($user_can): echo $variant_toggle_html; endif; ?>
            <div class="ispag-art-checks">
                <label for="is_manual_price_<?= $article->Id ?>">
                    <input type="checkbox" name="is_manual_price" class="js-is-manual-checkbox" id="is_manual_price_<?= $article->Id ?>" value="1" <?= checked($article->is_manual_price, 1) ?>>
                    <?= __('Force manual price (no auto-calculation)', 'creation-reservoir') ?>
                </label>
                <?php if (!$is_new && !empty($article->Id) && empty($article->IdArticleMaster) && class_exists('ISPAG_Full_Cost_Pricing') && ISPAG_Full_Cost_Pricing::can_preview() && ISPAG_Full_Cost_Pricing::has_column()): ?>
                    <input type="hidden" name="has_full_cost_field" value="1">
                    <label for="use_full_cost_<?= $article->Id ?>">
                        <input type="checkbox" name="use_full_cost" id="use_full_cost_<?= $article->Id ?>" value="1" <?= checked(ISPAG_Full_Cost_Pricing::own_flag($article->Id), true, false) ?>>
                        <?= __('Full-cost formula (new calculation, sub-articles included)', 'creation-reservoir') ?>
                    </label>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    <?php $pricing_html = ob_get_clean(); ob_start(); ?>
    <?php if ($article->Type == 1 && !$is_new && !empty($article->Id)): ?>
        <div class="ispag-field ispag-open-fittings-row" style="margin: 10px 0 0;">
            <button type="button" class="ispag-btn ispag-btn-grey-outlined ispag-open-fittings-from-edit" data-article-id="<?= esc_attr($article->Id) ?>">
                <span class="dashicons dashicons-admin-tools"></span> <?= __('Fittings', 'creation-reservoir') ?>
            </button>
        </div>
    <?php endif; ?>

    <?php $fittings_html = ob_get_clean(); ob_start(); ?>
    <?php if ($article->Type == 1): ?>
        <?php do_action('ispag_render_tank_comments_form', $article->Id); ?>
    <?php endif; ?>
    <?php $comments_html = ob_get_clean(); ob_start(); ?>

    <?php if (($article->Type == 1 || $article->Type == 5) && !$classification_on_top): ?>
    <div class="ispag-art-cards">
        <div class="ispag-art-card detail-block">
            <h3><span class="dashicons dashicons-admin-settings"></span> <?= __('Classification', 'creation-reservoir') ?></h3>
            <div class="ispag-art-row">
                <div class="ispag-field">
                    <label><?= __('Group', 'creation-reservoir') ?></label>
                    <input type="text" name="group" list="group-list" value="<?= esc_attr(stripslashes($article->Groupe)) ?>" autocomplete="off">
                    <datalist id="group-list">
                        <?php foreach ($groupes as $groupe): ?>
                            <option value="<?= esc_attr(stripslashes($groupe)) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="ispag-field ispag-field--qty">
                    <label><?= __('Quantity', 'creation-reservoir') ?></label>
                    <input type="number" name="qty" value="<?= esc_attr($article->Qty) ?>" step="any" min="0">
                </div>
            </div>
            <?php if ($user_can): ?>
                <div class="ispag-field">
                    <label><?= __('Master article', 'creation-reservoir') ?></label>
                    <select name="master_article">
                        <option value="0">—</option>
                        <?php foreach ($article->master_articles as $groupe => $articles): ?>
                            <optgroup label="<?= esc_attr($groupe) ?>">
                                <?php foreach ($articles as $article_master): ?>
                                    <option value="<?= esc_attr($article_master->Id) ?>" <?= $article->IdArticleMaster == $article_master->Id ? 'selected' : '' ?>>
                                        <?= esc_html($article_master->Article) ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php $classification_card_html = ob_get_clean(); ob_start(); ?>
    <?php if ($user_can): ?>
    <div class="ispag-art-steps-wrap">
        <h3><span class="dashicons dashicons-yes"></span> <?= __('Workflow', 'creation-reservoir') ?></h3>
        <div class="ispag-art-steps workflow-checkboxes" role="group">
            <label class="ispag-art-step"><input type="checkbox" name="DemandeAchatOk" <?= $article->DemandeAchatOk ? 'checked' : '' ?>><span><i>1</i> <?= __('Purchase requested', 'creation-reservoir') ?></span></label>
            <label class="ispag-art-step"><input type="checkbox" name="DrawingApproved" <?= ((int)$article->DrawingApproved === 1) ? 'checked' : '' ?>><span><i>2</i> <?= __('Drawing approved', 'creation-reservoir') ?></span></label>
            <label class="ispag-art-step"><input type="checkbox" name="Livre" <?= $article->Livre ? 'checked' : '' ?>><span><i>3</i> <?= __('Delivered', 'creation-reservoir') ?></span></label>
            <label class="ispag-art-step"><input type="checkbox" name="invoiced" <?= $article->invoiced ? 'checked' : '' ?>><span><i>4</i> <?= __('Invoiced', 'creation-reservoir') ?></span></label>
        </div>
    </div>
    <?php endif; ?>
    <?php $steps_html = ob_get_clean(); ?>

    <?php if ($frame): ?>
        <?= $steps_html ?>
        <div class="ispag-frame-cols">
            <div class="ispag-frame-main">
                <section class="ispag-frame-card ispag-frame-class">
                    <h3><?= __('Classification', 'creation-reservoir') ?></h3>
                    <?= $classification_row_html ?>
                </section>
                <section class="ispag-frame-card ispag-frame-tech">
                    <?php if ($article->Type != 1 && $article->Type != 5): ?><h3><?= __('Article', 'creation-reservoir') ?></h3><?php endif; ?>
                    <?= $main_html ?>
                </section>
                <?php if (trim($fittings_html) !== ''): ?>
                <section class="ispag-frame-card">
                    <h3><?= __('Fittings', 'creation-reservoir') ?></h3>
                    <?= $fittings_html ?>
                </section>
                <?php endif; ?>
                <?php if (trim($comments_html) !== ''): ?>
                <section class="ispag-frame-card">
                    <h3><?= __('Comment', 'creation-reservoir') ?></h3>
                    <?= $comments_html ?>
                </section>
                <?php endif; ?>
            </div>
            <aside class="ispag-frame-side">
                <?= $side_html . $pricing_html ?>
                <div class="ispag-bloc-common"><?= $logistics_html ?></div>
            </aside>
        </div>
    <?php else: ?>
        <div class="ispag-art-top<?= $article->Type == 1 ? ' ispag-art-top--tank' : '' ?>">
            <?= $main_html ?>
            <aside class="ispag-art-side"><?= $side_html ?></aside>
        </div>
        <div class="ispag-art-cards ispag-bloc-common"><?= $logistics_html . $pricing_html ?></div>
        <?= $fittings_html . $comments_html . $classification_card_html . $steps_html ?>
    <?php endif; ?>

</form>
