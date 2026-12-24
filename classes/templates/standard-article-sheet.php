<?php
/**
 * Fiche d'un article standard.
 * Variables : $article, $types, $type_name, $can_edit, $can_purch, $can_prices, $can_edit_prices, $currency, $sales_price, $usage, $purchases, $suppliers, $list_url, $documents, $outdated_months, $nb_outdated
 */
defined('ABSPATH') || exit;

$id       = (int) $article->Id;
$ro       = $can_edit ? '' : 'readonly disabled';
$conception = trim((string) $article->conception);
?>
<div class="ispag-std-wrap ispag-std-sheet" data-article-id="<?php echo $id; ?>">

    <p><a href="<?php echo esc_url($list_url); ?>">← <?php esc_html_e('Standard articles', 'creation-reservoir'); ?></a></p>

    <div class="ispag-std-head">
        <div class="ispag-std-head-id">
            <div class="ispag-std-image"><?php echo ISPAG_Standard_Articles_Pages::thumb($article->image, 'medium'); ?></div>
            <div>
                <input class="ispag-std-title ispag-std-field" type="text" data-scope="sales" data-id="<?php echo $id; ?>" data-field="TitreArticle"
                       value="<?php echo esc_attr($article->TitreArticle); ?>" <?php echo $ro; ?>>
                <div class="ispag-std-sub">
                    #<?php echo $id; ?> · <?php echo esc_html($type_name[(int) $article->TypeArticle] ?? '—'); ?>
                    <?php if ($can_prices): ?>· <?php echo esc_html(ISPAG_Standard_Articles_Pages::money($sales_price)); ?> <?php echo esc_html($currency); ?><?php endif; ?>
                    <?php if ($usage): ?>· <?php printf(esc_html(_n('used on %d project line', 'used on %d project lines', $usage, 'creation-reservoir')), $usage); ?><?php endif; ?>
                </div>
                <span class="ispag-std-msg" aria-live="polite"></span>
            </div>
        </div>
        <?php if ($can_edit): ?>
            <button type="button" class="ispag-btn ispag-btn-red-outlined" id="ispag-std-delete" data-id="<?php echo $id; ?>" <?php echo $usage ? 'disabled title="' . esc_attr__('This article is used in projects and cannot be deleted.', 'creation-reservoir') . '"' : ''; ?>>
                <span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete', 'creation-reservoir'); ?>
            </button>
        <?php endif; ?>
    </div>

    <?php $link_products = ISPAG_Article_Links::products_of($id); $link_accessories = ISPAG_Article_Links::accessories_of($id); ?>
    <div class="ispag-std-tabs ispag-tabs-navigation">
        <button type="button" class="ispag-std-tab ispag-tab-btn is-active active" data-tab="sales"><?php esc_html_e('Sales', 'creation-reservoir'); ?></button>
        <?php if (!empty($show_stock) && $stock !== null): ?>
            <button type="button" class="ispag-std-tab ispag-tab-btn" data-tab="stock">
                <?php esc_html_e('Stock', 'creation-reservoir'); ?> <span class="ispag-std-badge <?php echo ($stock['min'] > 0 && $stock['free'] <= $stock['min'] + 0.004) ? 'is-warn' : ''; ?>"><?php echo esc_html(rtrim(rtrim(number_format($stock['total'], 2, '.', ''), '0'), '.') ?: '0'); ?></span>
            </button>
        <?php endif; ?>
        <?php if ($can_purch): ?>
            <button type="button" class="ispag-std-tab ispag-tab-btn" data-tab="purchase">
                <?php esc_html_e('Purchasing', 'creation-reservoir'); ?> <span class="ispag-std-badge <?php echo $purchases ? '' : 'is-warn'; ?>"><?php echo count($purchases); ?></span>
                <?php if ($nb_outdated): ?><span class="ispag-std-badge is-warn" title="<?php echo esc_attr(sprintf(__('Purchase price older than %d months', 'creation-reservoir'), $outdated_months)); ?>">⏰ <?php echo (int) $nb_outdated; ?></span><?php endif; ?>
            </button>
        <?php endif; ?>
        <button type="button" class="ispag-std-tab ispag-tab-btn" data-tab="links">
            <?php esc_html_e('Linked articles', 'creation-reservoir'); ?> <span class="ispag-std-badge"><?php echo count($link_products) + count($link_accessories); ?></span>
        </button>
        <button type="button" class="ispag-std-tab ispag-tab-btn" data-tab="documents">
            <?php esc_html_e('Documents', 'creation-reservoir'); ?> <span class="ispag-std-badge"><?php echo count($documents); ?></span>
        </button>
    </div>

    <!-- ============ VENTES ============ -->
    <div class="ispag-std-pane is-active" data-pane="sales">
        <div class="ispag-card">
            <h5><?php esc_html_e('Article', 'creation-reservoir'); ?></h5>
            <div class="ispag-std-grid">
                <label><span><?php esc_html_e('ISPAG Reference', 'creation-reservoir'); ?></span>
                    <input class="ispag-std-field" type="text" data-scope="sales" data-id="<?php echo $id; ?>" data-field="ref_article_ispag" value="<?php echo esc_attr($article->ref_article_ispag); ?>" <?php echo $ro; ?>></label>
                <label><span><?php esc_html_e('Type', 'creation-reservoir'); ?></span>
                    <select class="ispag-std-field" data-scope="sales" data-id="<?php echo $id; ?>" data-field="TypeArticle" <?php echo $ro; ?>>
                        <?php foreach ($types as $t): ?>
                            <option value="<?php echo (int) $t->Id; ?>" <?php selected((int) $article->TypeArticle, (int) $t->Id); ?>><?php echo esc_html($t->type); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                <label><span><?php esc_html_e('Barcode', 'creation-reservoir'); ?></span>
                    <input class="ispag-std-field" type="text" data-scope="sales" data-id="<?php echo $id; ?>" data-field="CodeBarre" value="<?php echo esc_attr($article->CodeBarre); ?>" <?php echo $ro; ?>></label>
                <label><span><?php esc_html_e('Delivery Time', 'creation-reservoir'); ?> (<?php esc_html_e('days', 'creation-reservoir'); ?>)</span>
                    <input class="ispag-std-field" type="number" min="0" step="1" data-scope="sales" data-id="<?php echo $id; ?>" data-field="delivery_time" value="<?php echo (int) $article->delivery_time; ?>" <?php echo $ro; ?>></label>
                <label><span><?php esc_html_e('Weight', 'creation-reservoir'); ?></span>
                    <input class="ispag-std-field" type="number" min="0" step="0.01" data-scope="sales" data-id="<?php echo $id; ?>" data-field="Poids" value="<?php echo esc_attr((float) $article->Poids); ?>" <?php echo $ro; ?>></label>
                <label><span><?php esc_html_e('Weight unit', 'creation-reservoir'); ?></span>
                    <input class="ispag-std-field" type="text" data-scope="sales" data-id="<?php echo $id; ?>" data-field="UnitePoids" value="<?php echo esc_attr($article->UnitePoids); ?>" <?php echo $ro; ?>></label>
                <label><span><?php esc_html_e('Price as % of the main article', 'creation-reservoir'); ?></span>
                    <input class="ispag-std-field" type="number" min="0" max="1000" step="0.01" data-scope="sales" data-id="<?php echo $id; ?>" data-field="price_percent" value="<?php echo esc_attr((float) ($article->price_percent ?? 0)); ?>" <?php echo $ro; ?>>
                    <small style="display:block;color:#777"><?php esc_html_e('0 = fixed price. Above 0, once added to the parts list of an article, the price is this percentage of the main article (e.g. 5 for a 5% surcharge).', 'creation-reservoir'); ?></small></label>
                <label class="ispag-std-activefield"><span><?php esc_html_e('Offered when creating an article', 'creation-reservoir'); ?></span>
                    <input class="ispag-std-field" type="checkbox" value="1" data-scope="sales" data-id="<?php echo $id; ?>" data-field="is_active" <?php checked((int) ($article->is_active ?? 1), 1); ?> <?php echo $ro; ?>>
                    <small><?php esc_html_e('Untick to stop offering this article in the article creation window. It stays in the catalogue and in the projects that already use it.', 'creation-reservoir'); ?></small></label>
                <div class="ispag-std-imagefield"><span><?php esc_html_e('Image', 'creation-reservoir'); ?></span>
                    <div class="ispag-std-imagebox">
                        <?php echo ISPAG_Standard_Articles_Pages::thumb($article->image); ?>
                        <?php if ($can_edit): ?>
                            <button type="button" class="ispag-btn ispag-btn-secondary-outlined ispag-std-pick-image" data-id="<?php echo $id; ?>"><?php esc_html_e('Choose', 'creation-reservoir'); ?></button>
                            <?php if ((int) $article->image): ?>
                                <button type="button" class="ispag-std-link is-danger ispag-std-clear-image" data-id="<?php echo $id; ?>"><?php esc_html_e('Remove', 'creation-reservoir'); ?></button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <label class="ispag-std-block"><span><?php esc_html_e('Description', 'creation-reservoir'); ?></span>
                <textarea class="ispag-std-field" rows="6" data-scope="sales" data-id="<?php echo $id; ?>" data-field="description_ispag" <?php echo $ro; ?>><?php echo esc_textarea($article->description_ispag); ?></textarea></label>
        </div>

        <?php if ($can_prices): ?>
        <div class="ispag-card">
            <h5><?php esc_html_e('Sales price', 'creation-reservoir'); ?>: <strong><?php echo esc_html(ISPAG_Standard_Articles_Pages::money($sales_price)); ?> <?php echo esc_html($currency); ?></strong></h5>
            <?php if ($can_edit_prices): ?>
                <form class="ispag-std-inline-form ispag-std-price-form" data-kind="sales" data-id="<?php echo $id; ?>">
                    <input type="number" name="price" min="0" step="0.01" placeholder="<?php esc_attr_e('New price', 'creation-reservoir'); ?>" required>
                    <label><?php esc_html_e('Effective date', 'creation-reservoir'); ?>
                        <input type="date" name="valid_from" value="<?php echo esc_attr(date('Y-m-d')); ?>" required></label>
                    <input type="text" name="note" placeholder="<?php esc_attr_e('Note', 'creation-reservoir'); ?>">
                    <button type="submit" class="ispag-btn ispag-btn-primary"><?php esc_html_e('Change price', 'creation-reservoir'); ?></button>
                    <span class="ispag-std-msg"></span>
                </form>
            <?php endif; ?>
            <button type="button" class="ispag-std-link ispag-std-history-btn" data-kind="sales" data-id="<?php echo $id; ?>"><?php esc_html_e('Price history', 'creation-reservoir'); ?></button>
            <div class="ispag-std-history-box" hidden></div>
        </div>
        <?php endif; ?>

        <?php if ($can_edit): ?>
            <details class="ispag-card" <?php echo ($conception !== '' && $conception !== '{}') ? '' : 'open'; ?>>
                <summary><?php esc_html_e('Technical configuration', 'creation-reservoir'); ?></summary>
                <p class="ispag-std-hint"><?php esc_html_e('JSON read by the description and the price list. Connections go in "ports": one entry per connection with function, size, qty and height_mm (quantity and height are optional; nothing is deduced).', 'creation-reservoir'); ?></p>
                <?php
                $pretty = $conception === '' ? '{}' : $conception;
                $dec = json_decode($pretty, true);
                if (is_array($dec)) $pretty = wp_json_encode($dec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
                $fn_options = ISPAG_Standard_Article_Description::function_options();
                ?>
                <div class="ispag-std-ports">
                    <strong><?php esc_html_e('Connections (ports)', 'creation-reservoir'); ?></strong>
                    <table>
                        <thead><tr><th><?php esc_html_e('Function', 'creation-reservoir'); ?></th><th><?php esc_html_e('Size', 'creation-reservoir'); ?></th><th><?php esc_html_e('Qty', 'creation-reservoir'); ?></th><th><?php esc_html_e('Height (mm)', 'creation-reservoir'); ?></th><th></th></tr></thead>
                        <tbody></tbody>
                    </table>
                    <button type="button" class="ispag-btn ispag-std-port-add"><?php esc_html_e('Add a connection', 'creation-reservoir'); ?></button>
                    <template>
                        <tr>
                            <td><select data-k="function">
                                <option value=""><?php esc_html_e('— Choose —', 'creation-reservoir'); ?></option>
                                <?php foreach ($fn_options as $k => $o): ?><option value="<?php echo esc_attr($k); ?>" data-kind="<?php echo esc_attr($o['kind']); ?>"><?php echo esc_html($o['label']); ?></option><?php endforeach; ?>
                                <option value="__other" data-kind="port"><?php esc_html_e('Other (type a name)…', 'creation-reservoir'); ?></option>
                            </select>
                            <input type="text" data-k="custom" hidden placeholder="<?php esc_attr_e('Name', 'creation-reservoir'); ?>" size="18"></td>
                            <td><input type="text" data-k="size" placeholder="1½&quot;" size="6"></td>
                            <td><input type="number" data-k="qty" min="1" step="1" style="width:4.5rem"></td>
                            <td><input type="number" data-k="height_mm" min="0" step="1" style="width:6rem"></td>
                            <td><button type="button" class="ispag-std-port-del" title="<?php esc_attr_e('Remove', 'creation-reservoir'); ?>">×</button></td>
                        </tr>
                    </template>
                </div>
                <textarea class="ispag-std-field ispag-std-json" rows="20" spellcheck="false" data-scope="sales" data-id="<?php echo $id; ?>" data-field="conception"><?php echo esc_textarea($pretty); ?></textarea>
                <span class="ispag-std-msg" aria-live="polite"></span>
            </details>
        <?php elseif ($conception !== '' && $conception !== '{}' && $conception !== '[]'): ?>
            <details class="ispag-card">
                <summary><?php esc_html_e('Technical configuration', 'creation-reservoir'); ?></summary>
                <pre class="ispag-std-pre"><?php echo esc_html($conception); ?></pre>
            </details>
        <?php endif; ?>
    </div>

    <!-- ============ ACHATS ============ -->
    <?php if ($can_purch): ?>
    <div class="ispag-std-pane" data-pane="purchase" hidden>
        <div class="ispag-card">
            <h5><?php esc_html_e('Suppliers and purchase prices', 'creation-reservoir'); ?></h5>
            <?php if ($nb_outdated): ?>
                <div class="ispag-std-alert">⏰ <?php printf(esc_html(_n('%1$d purchase price is older than %2$d months: please check it.', '%1$d purchase prices are older than %2$d months: please check them.', $nb_outdated, 'creation-reservoir')), $nb_outdated, $outdated_months); ?></div>
            <?php endif; ?>
            <?php if (!$purchases): ?>
                <p class="ispag-notice"><?php esc_html_e('No supplier yet for this article.', 'creation-reservoir'); ?></p>
            <?php endif; ?>

            <?php foreach ($purchases as $p):
                $net = (float) $p->purchase_price * (1 - (float) $p->discount / 100); ?>
                <div class="ispag-std-supplier" data-purchase-id="<?php echo (int) $p->Id; ?>">
                    <div class="ispag-std-supplier-head">
                        <a href="<?php echo esc_url(home_url('/company/' . (int) $p->supplier_id . '/')); ?>"><strong><?php echo esc_html($p->company_name ?: ('#' . (int) $p->supplier_id)); ?></strong></a>
                        <span class="ispag-std-price">
                            <?php echo esc_html(ISPAG_Standard_Articles_Pages::money($p->purchase_price)); ?>
                            <?php if ((float) $p->discount > 0): ?>− <?php echo esc_html(rtrim(rtrim(number_format((float) $p->discount, 2, '.', ''), '0'), '.')); ?>% = <strong><?php echo esc_html(ISPAG_Standard_Articles_Pages::money($net)); ?></strong><?php endif; ?>
                            <?php echo esc_html($p->currency); ?>
                        </span>
                        <span class="ispag-std-since <?php echo $p->is_outdated ? 'is-old' : ''; ?>">
                            <?php echo $p->price_since ? esc_html(sprintf(__('since %s', 'creation-reservoir'), $p->price_since)) : esc_html__('no date', 'creation-reservoir'); ?>
                            <?php echo $p->is_outdated ? ' ⏰' : ''; ?>
                        </span>
                        <button type="button" class="ispag-std-link ispag-std-history-btn" data-kind="purchase" data-id="<?php echo (int) $p->Id; ?>"><?php esc_html_e('Price history', 'creation-reservoir'); ?></button>
                        <button type="button" class="ispag-std-link is-danger ispag-std-del-purchase" data-id="<?php echo (int) $p->Id; ?>"><?php esc_html_e('Remove', 'creation-reservoir'); ?></button>
                    </div>
                    <div class="ispag-std-grid">
                        <label><span><?php esc_html_e('Supplier reference', 'creation-reservoir'); ?></span>
                            <input class="ispag-std-field" type="text" data-scope="purchase" data-id="<?php echo (int) $p->Id; ?>" data-field="supplier_reference" value="<?php echo esc_attr($p->supplier_reference); ?>"></label>
                        <label><span><?php esc_html_e('Delivery Time', 'creation-reservoir'); ?> (<?php esc_html_e('days', 'creation-reservoir'); ?>)</span>
                            <input class="ispag-std-field" type="number" min="0" step="1" data-scope="purchase" data-id="<?php echo (int) $p->Id; ?>" data-field="delivery_days" value="<?php echo (int) $p->delivery_days; ?>"></label>
                    </div>
                    <label class="ispag-std-block"><span><?php esc_html_e('Supplier description', 'creation-reservoir'); ?></span>
                        <textarea class="ispag-std-field" rows="3" data-scope="purchase" data-id="<?php echo (int) $p->Id; ?>" data-field="supplier_description"><?php echo esc_textarea($p->supplier_description); ?></textarea></label>
                    <form class="ispag-std-inline-form ispag-std-price-form" data-kind="purchase" data-id="<?php echo (int) $p->Id; ?>">
                        <input type="number" name="price" min="0" step="0.01" value="<?php echo esc_attr((float) $p->purchase_price); ?>" required>
                        <input type="number" name="discount" min="0" max="100" step="0.01" value="<?php echo esc_attr((float) $p->discount); ?>" title="<?php esc_attr_e('Discount', 'creation-reservoir'); ?> %">
                        <input type="text" name="currency" list="ispag-std-currencies" value="<?php echo esc_attr($p->currency ?: 'CHF'); ?>" size="4">
                        <label><?php esc_html_e('Effective date', 'creation-reservoir'); ?>
                            <input type="date" name="valid_from" value="<?php echo esc_attr(date('Y-m-d')); ?>" required></label>
                        <input type="text" name="note" placeholder="<?php esc_attr_e('Note', 'creation-reservoir'); ?>">
                        <button type="submit" class="ispag-btn ispag-btn-primary"><?php esc_html_e('Change price', 'creation-reservoir'); ?></button>
                        <span class="ispag-std-msg"></span>
                    </form>
                    <div class="ispag-std-history-box" hidden></div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="ispag-card">
            <h5><?php esc_html_e('Add a supplier', 'creation-reservoir'); ?></h5>
            <form class="ispag-std-inline-form" id="ispag-std-add-purchase" data-article-id="<?php echo $id; ?>">
                <select name="supplier_id" required>
                    <option value=""><?php esc_html_e('Supplier', 'creation-reservoir'); ?></option>
                    <?php $linked = wp_list_pluck($purchases, 'supplier_id');
                    foreach ($suppliers as $s): if (in_array((int) $s->Id, array_map('intval', $linked), true)) continue; ?>
                        <option value="<?php echo (int) $s->Id; ?>"><?php echo esc_html($s->company_name); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="price" min="0" step="0.01" placeholder="<?php esc_attr_e('Purchase price', 'creation-reservoir'); ?>" required>
                <input type="number" name="discount" min="0" max="100" step="0.01" placeholder="<?php esc_attr_e('Discount', 'creation-reservoir'); ?> %">
                <input type="text" name="currency" list="ispag-std-currencies" value="CHF" size="4">
                <input type="text" name="reference" placeholder="<?php esc_attr_e('Supplier reference', 'creation-reservoir'); ?>">
                <input type="number" name="delivery_days" min="0" step="1" placeholder="<?php esc_attr_e('Delivery Time', 'creation-reservoir'); ?>">
                <button type="submit" class="ispag-btn ispag-btn-primary">+ <?php esc_html_e('Add', 'creation-reservoir'); ?></button>
                <span class="ispag-std-msg"></span>
            </form>
            <datalist id="ispag-std-currencies"><option value="CHF"><option value="EUR"><option value="USD"></datalist>
        </div>
    </div>
    <?php endif; ?>

    <!-- ============ STOCK ============ -->
    <?php if (!empty($show_stock) && $stock !== null):
        $fmt = function ($v) { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') ?: '0'; };
        $known = []; ?>
    <div class="ispag-std-pane" data-pane="stock" hidden>
        <div class="ispag-card">
            <h5><?php esc_html_e('Stock by depot', 'creation-reservoir'); ?></h5>
            <table class="ispag-project-table ispag-std-stock-table">
                <thead><tr><th><?php esc_html_e('Depot', 'creation-reservoir'); ?></th><th class="num"><?php esc_html_e('Quantity', 'creation-reservoir'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($locations as $loc): $known[(int) $loc->id] = true; ?>
                    <tr><td><?php echo esc_html($loc->name); ?></td><td class="num"><?php echo esc_html($fmt($stock['by'][(int) $loc->id] ?? 0)); ?></td></tr>
                <?php endforeach; ?>
                <?php foreach ($stock['by'] as $lid => $q): if (isset($known[(int) $lid])) continue; ?>
                    <tr><td><em><?php echo esc_html(sprintf(__('Disabled depot #%d', 'creation-reservoir'), (int) $lid)); ?></em></td><td class="num"><?php echo esc_html($fmt($q)); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr><th><?php esc_html_e('In stock', 'creation-reservoir'); ?></th><th class="num"><?php echo esc_html($fmt($stock['total'])); ?></th></tr>
                    <tr><td><?php esc_html_e('Reserved for projects', 'creation-reservoir'); ?></td><td class="num"><?php echo esc_html($fmt($stock['reserved'])); ?></td></tr>
                    <tr><th><?php esc_html_e('Free stock', 'creation-reservoir'); ?></th><th class="num"><?php echo esc_html($fmt($stock['free'])); ?></th></tr>
                </tfoot>
            </table>
        </div>
        <?php if (!empty($reservations)): ?>
        <div class="ispag-card" id="ispag-std-reservations">
            <h5><?php esc_html_e('Reservations by project', 'creation-reservoir'); ?></h5>
            <table class="ispag-project-table ispag-std-stock-table ispag-std-res-table" data-id="<?php echo (int) $id; ?>">
                <thead><tr><th><?php esc_html_e('Project', 'creation-reservoir'); ?></th><th class="num"><?php esc_html_e('Quantity', 'creation-reservoir'); ?></th><th><?php esc_html_e('Reserved on', 'creation-reservoir'); ?></th><?php if (!empty($can_stock)): ?><th></th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($reservations as $res):
                    $res_name = $res['deal_id'] > 0 ? ($res['project'] !== '' ? $res['project'] : '#' . (int) $res['deal_id']) : __('Unknown project', 'creation-reservoir'); ?>
                    <tr>
                        <td>
                            <?php if ($res['deal_id'] > 0): ?>
                                <a href="<?php echo esc_url(trailingslashit(get_site_url()) . 'project-detail/' . (int) $res['deal_id'] . '/'); ?>"><?php echo esc_html($res_name); ?></a>
                            <?php else: ?>
                                <em><?php echo esc_html($res_name); ?></em>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?php echo esc_html($fmt($res['qty'])); ?></td>
                        <td><?php echo esc_html($res['date'] !== '' ? date_i18n(get_option('date_format'), strtotime($res['date'])) : ''); ?></td>
                        <?php if (!empty($can_stock)): ?>
                        <td><button type="button" class="ispag-std-link is-danger ispag-std-release-open"><?php esc_html_e('Release', 'creation-reservoir'); ?></button></td>
                        <?php endif; ?>
                    </tr>
                    <?php if (!empty($can_stock)): ?>
                    <tr class="ispag-std-release-panel" hidden data-line="<?php echo (int) $res['line_id']; ?>">
                        <td colspan="4">
                            <div class="ispag-std-alert is-danger">
                                <strong><?php esc_html_e('Release this reservation?', 'creation-reservoir'); ?></strong>
                                <ul>
                                    <li><?php echo esc_html(sprintf(__('The %1$s reserved are no longer held for %2$s: they go back to the free stock.', 'creation-reservoir'), $fmt($res['qty']), $res_name)); ?></li>
                                    <li><strong><?php esc_html_e('If the purchase request of this project was already generated, this quantity is NOT in it (the stock was covering it): it will not be ordered unless you add it yourself. Check the project before releasing.', 'creation-reservoir'); ?></strong></li>
                                    <li><?php esc_html_e('No stock movement is created: the physical stock does not change, only the free stock goes up.', 'creation-reservoir'); ?></li>
                                    <li><?php esc_html_e('This cannot be undone from this page.', 'creation-reservoir'); ?></li>
                                </ul>
                                <label><input type="checkbox" class="ispag-std-release-ok"> <?php esc_html_e('I understand and I have checked the project.', 'creation-reservoir'); ?></label>
                                <div class="ispag-std-release-actions">
                                    <button type="button" class="ispag-btn ispag-btn-red-outlined ispag-std-release-confirm" disabled><?php esc_html_e('Release the stock', 'creation-reservoir'); ?></button>
                                    <button type="button" class="ispag-btn ispag-btn-secondary-outlined ispag-std-release-cancel"><?php esc_html_e('Cancel', 'creation-reservoir'); ?></button>
                                    <span class="ispag-std-msg"></span>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <?php if (!empty($waiting)): ?>
        <div class="ispag-card" id="ispag-std-waiting">
            <h5><?php esc_html_e('Projects waiting for this stock', 'creation-reservoir'); ?></h5>
            <p class="description"><?php echo esc_html(sprintf(__('%s in free stock. These order lines (quotations are not listed) have no reservation: reserving holds the stock for the line. If the line is in a purchase request that has not been sent yet, the reserved quantity is removed from that request; otherwise only the missing quantity will be ordered.', 'creation-reservoir'), $fmt($stock['free']))); ?></p>
            <table class="ispag-project-table ispag-std-stock-table ispag-std-wait-table" data-id="<?php echo (int) $id; ?>">
                <thead><tr><th><?php esc_html_e('Project', 'creation-reservoir'); ?></th><th class="num"><?php esc_html_e('Quantity needed', 'creation-reservoir'); ?></th><?php if (!empty($can_stock)): ?><th></th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($waiting as $w):
                    $w_name = $w['deal_id'] > 0 ? ($w['project'] !== '' ? $w['project'] : '#' . (int) $w['deal_id']) : __('Unknown project', 'creation-reservoir'); ?>
                    <tr data-line="<?php echo (int) $w['line_id']; ?>">
                        <td>
                            <?php if ($w['deal_id'] > 0): ?><a href="<?php echo esc_url(trailingslashit(get_site_url()) . 'project-detail/' . (int) $w['deal_id'] . '/'); ?>"><?php echo esc_html($w_name); ?></a><?php else: ?><em><?php echo esc_html($w_name); ?></em><?php endif; ?>
                            <?php if (!empty($w['purchase'])):
                                $oids = array_values(array_unique(array_map(function ($pl) { return (int) $pl['order_id']; }, $w['purchase']))); ?>
                                <small class="ispag-std-sub"><?php esc_html_e('In a purchase request not yet sent:', 'creation-reservoir'); ?>
                                    <?php foreach ($oids as $i => $oid): ?><?php echo $i ? ', ' : ' '; ?><a href="<?php echo esc_url(trailingslashit(get_site_url()) . 'purchase/' . $oid . '/'); ?>">#<?php echo (int) $oid; ?></a><?php endforeach; ?>
                                    — <?php esc_html_e('the reserved quantity will be removed from it.', 'creation-reservoir'); ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?php echo esc_html($fmt($w['qty'])); ?></td>
                        <?php if (!empty($can_stock)): ?>
                        <td><button type="button" class="ispag-btn ispag-btn-primary ispag-std-reserve"><?php echo esc_html(sprintf(__('Reserve %s', 'creation-reservoir'), $fmt(min($w['qty'], $stock['free'])))); ?></button> <span class="ispag-std-msg"></span></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <div class="ispag-card">
            <h5><?php esc_html_e('Automatic reordering', 'creation-reservoir'); ?></h5>
            <p class="description"><?php esc_html_e('When the free stock (in stock minus reserved) reaches the minimum, a purchase request is created automatically (not sent). A minimum of 0 disables it.', 'creation-reservoir'); ?></p>
            <?php if (!empty($can_stock)): ?>
            <form id="ispag-std-th-form" class="ispag-std-inline-form" data-id="<?php echo (int) $id; ?>" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
                <label><?php esc_html_e('Minimum stock', 'creation-reservoir'); ?><br><input type="number" name="min" min="0" step="any" value="<?php echo $stock['min'] > 0 ? esc_attr($fmt($stock['min'])) : ''; ?>" placeholder="0"></label>
                <label><?php esc_html_e('Order quantity', 'creation-reservoir'); ?><br><input type="number" name="reorder" min="0" step="any" value="<?php echo $stock['reorder'] > 0 ? esc_attr($fmt($stock['reorder'])) : ''; ?>" placeholder="–"></label>
                <?php if (!empty($suppliers)): ?>
                <label><?php esc_html_e('Supplier', 'creation-reservoir'); ?><br>
                    <select name="supplier">
                        <option value="0"><?php esc_html_e('Cheapest of the catalogue', 'creation-reservoir'); ?></option>
                        <?php foreach ($suppliers as $s): ?><option value="<?php echo (int) $s->Id; ?>" <?php selected((int) $stock['supplier'], (int) $s->Id); ?>><?php echo esc_html($s->company_name); ?></option><?php endforeach; ?>
                    </select></label>
                <?php endif; ?>
                <button type="submit" class="ispag-btn ispag-btn-primary"><?php esc_html_e('Save', 'creation-reservoir'); ?></button>
                <span class="ispag-std-msg"></span>
            </form>
            <?php else: ?>
                <p><?php echo esc_html(sprintf(__('Minimum stock %1$s · order quantity %2$s', 'creation-reservoir'), $fmt($stock['min']), $fmt($stock['reorder']))); ?></p>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ============ ARTICLES LIES ============ -->
    <div class="ispag-std-pane" data-pane="links" hidden>
        <div class="ispag-card">
            <h5><?php esc_html_e('Linked articles (price list accessories)', 'creation-reservoir'); ?></h5>
            <?php if (!$link_products && !$link_accessories): ?>
                <p class="description"><?php esc_html_e('No linked article. To link accessories, tick them in the list of standard articles and use « Accessory links… ».', 'creation-reservoir'); ?></p>
            <?php endif; ?>
            <?php if ($link_products): ?>
                <p class="description"><?php esc_html_e('This article is an accessory of:', 'creation-reservoir'); ?></p>
                <ul class="ispag-std-linked">
                <?php foreach ($link_products as $lp): ?>
                    <li><a href="<?php echo esc_url(ISPAG_Standard_Article_Service::article_url($lp['Id'])); ?>"><?php echo esc_html(($lp['ref'] !== '' ? $lp['ref'] . ' — ' : '') . $lp['title']); ?></a>
                        <?php if ($can_edit): ?><button type="button" class="ispag-std-unlink" data-accessory="<?php echo (int) $id; ?>" data-article="<?php echo (int) $lp['Id']; ?>" title="<?php esc_attr_e('Remove this link', 'creation-reservoir'); ?>">&times;</button><?php endif; ?></li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($link_accessories): ?>
                <p class="description"><?php esc_html_e('Accessories linked to this article:', 'creation-reservoir'); ?></p>
                <ul class="ispag-std-linked">
                <?php foreach ($link_accessories as $la): ?>
                    <li><a href="<?php echo esc_url(ISPAG_Standard_Article_Service::article_url($la['Id'])); ?>"><?php echo esc_html(($la['ref'] !== '' ? $la['ref'] . ' — ' : '') . $la['title']); ?></a>
                        <?php if ($can_edit): ?><button type="button" class="ispag-std-unlink" data-accessory="<?php echo (int) $la['Id']; ?>" data-article="<?php echo (int) $id; ?>" title="<?php esc_attr_e('Remove this link', 'creation-reservoir'); ?>">&times;</button><?php endif; ?></li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- ============ DOCUMENTS ============ -->
    <div class="ispag-std-pane" data-pane="documents" hidden>
        <div class="ispag-card">
            <h5><?php esc_html_e('Documents', 'creation-reservoir'); ?></h5>
            <?php if ($can_edit): ?>
                <p><button type="button" class="ispag-btn ispag-btn-primary ispag-std-add-docs" data-id="<?php echo $id; ?>" <?php echo current_user_can('upload_files') ? '' : 'disabled title="' . esc_attr__('Unauthorized', 'creation-reservoir') . '"'; ?>>+ <?php esc_html_e('Add documents', 'creation-reservoir'); ?></button></p>
            <?php endif; ?>
            <?php if (!$documents): ?>
                <p class="ispag-notice"><?php esc_html_e('No documents yet.', 'creation-reservoir'); ?></p>
            <?php else: ?>
                <ul class="ispag-std-docs">
                    <?php foreach ($documents as $d):
                        $file = wp_get_attachment_url($d->ID);
                        $is_img = wp_attachment_is_image($d->ID); ?>
                        <li>
                            <span class="ispag-std-doc-icon"><?php echo $is_img ? wp_get_attachment_image($d->ID, [48, 48]) : '<span class="dashicons dashicons-media-document"></span>'; ?></span>
                            <a href="<?php echo esc_url($file); ?>" target="_blank" rel="noopener"><?php echo esc_html(get_the_title($d) ?: basename((string) $file)); ?></a>
                            <small><?php echo esc_html(get_the_date('', $d)); ?></small>
                            <?php if ($can_edit): ?>
                                <button type="button" class="ispag-std-link is-danger ispag-std-remove-doc" data-id="<?php echo $id; ?>" data-attachment="<?php echo (int) $d->ID; ?>"><?php esc_html_e('Remove', 'creation-reservoir'); ?></button>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
