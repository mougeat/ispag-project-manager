<?php
/**
 * Liste des articles standard.
 * Variables : $result, $types (avec family et material), $type_name, $type_counts, $suppliers, $can_edit, $can_purch, $currency, $filters (type, family, search, supplier, no_purch, outdated), $export_url, $outdated_months
 */
defined('ABSPATH') || exit;

// Types de chaque famille, pour les filtres « Family » et « Type ». Les types sans famille sont dans « other ».
$groups = [];
foreach (ISPAG_Reference_Tables::families() + ['other' => ISPAG_Reference_Tables::family_other_label()] as $fk => $flabel) {
    $groups[$fk] = ['label' => $flabel, 'types' => [], 'count' => 0];
}
$type_by_id = [];
$rolled     = [];   // articles d'un type de premier niveau, sous-familles comprises : [Id => nombre]
$subs_of    = [];   // sous-familles d'un type de premier niveau : [Id du parent => [types]]
foreach ($types as $t) {
    $type_by_id[(int) $t->Id] = $t;
    $root = (int) ($t->parent ?? 0);
    $rolled[$root ?: (int) $t->Id] = ($rolled[$root ?: (int) $t->Id] ?? 0) + (int) ($type_counts[(int) $t->Id] ?? 0);
    if ($root) $subs_of[$root][] = $t;
}
$top_types = array_values(array_filter($types, function ($t) { return empty($t->parent); }));
foreach ($top_types as $t) {
    $fk = $t->family !== '' ? $t->family : 'other';
    $groups[$fk]['types'][]  = $t;
    $groups[$fk]['count']   += $rolled[(int) $t->Id] ?? 0;
}
$groups      = array_filter($groups, function ($g) { return !empty($g['types']); });
$total_count = array_sum($type_counts);
// Une seule famille (familles pas encore attribuées dans « Reference tables ») : pas de filtre « Family »
$show_families = count($groups) > 1;
/** Nom d'un type dans une liste déroulante : « ↳ » devant une sous-famille. */
$type_label = function ($t) { return (!empty($t->parent) ? '↳ ' : '') . $t->type; };

/** En-tête triable commun à toutes les listes du site ; $title : précision au survol. */
$sort_th = function ($key, $label, $class = '', $title = '') use ($filters) {
    if (!function_exists('ispag_sort_th')) return '<th class="' . esc_attr($class) . '" title="' . esc_attr($title) . '">' . esc_html($label) . '</th>';
    $th = ispag_sort_th($key, $label, $filters['sort'], $filters['dir'], $class);
    return $title !== '' ? preg_replace('/^<th/', '<th title="' . esc_attr($title) . '"', $th) : $th;
};

/** Pastille de matériau (V4A, émail…) : distingue les types portant le même nom. */
$mat_badge = function ($t) {
    $b = ISPAG_Reference_Tables::material_badge($t->material ?? '');
    return $b ? '<span class="ispag-std-mat" style="background:' . esc_attr($b['bg']) . ';">' . esc_html($b['label']) . '</span>' : '';
};

// Filtres du panneau « Filtrer », comme la liste des contacts
$opt_label = function ($t, $n) use ($type_label) {
    $b = ISPAG_Reference_Tables::material_badge($t->material ?? '');
    return $type_label($t) . ($b ? ' · ' . $b['label'] : '') . ' (' . (int) $n . ')';
};
$list_filters = [];
if ($show_families) {
    $options = ['' => __('All', 'creation-reservoir') . ' (' . (int) $total_count . ')'];
    foreach ($groups as $fk => $g) $options[$fk] = $g['label'] . ' (' . (int) $g['count'] . ')';
    $list_filters[] = ['param' => 'family', 'label' => __('Family', 'creation-reservoir'), 'options' => $options, 'value' => $filters['family']];
}
// Les sous-familles suivent leur type, avec « ↳ » ; « 12-own » = articles du type 12 sans sous-famille
$options = ['' => __('All Types', 'creation-reservoir')];
foreach ($show_families && $filters['family'] !== '' ? ($groups[$filters['family']]['types'] ?? []) : $top_types as $t) {
    $tid = (int) $t->Id;
    $options[$tid] = $opt_label($t, $rolled[$tid] ?? 0);
    if (empty($subs_of[$tid])) continue;
    foreach ($subs_of[$tid] as $sub) $options[(int) $sub->Id] = $opt_label($sub, $type_counts[(int) $sub->Id] ?? 0);
    if (!empty($type_counts[$tid])) $options[$tid . '-own'] = '↳ ' . $t->type . ' · ' . __('No sub-family', 'creation-reservoir') . ' (' . (int) $type_counts[$tid] . ')';
}
$list_filters[] = ['param' => 'type', 'label' => __('Type', 'creation-reservoir'), 'options' => $options, 'value' => $filters['type'] ? $filters['type'] . ($filters['own'] ? '-own' : '') : ''];
$list_filters[] = ['param' => 'status', 'label' => __('Status', 'creation-reservoir'), 'value' => $filters['status'], 'options' => [
    '' => __('All articles', 'creation-reservoir'), 'active' => __('Active only', 'creation-reservoir'), 'inactive' => __('Disabled only', 'creation-reservoir'),
]];
if ($can_purch) {
    $options = ['' => __('All', 'creation-reservoir'), 'none' => __('Without supplier', 'creation-reservoir')];
    foreach ($suppliers as $s) $options[(int) $s->Id] = $s->company_name;
    $list_filters[] = ['param' => 'supplier', 'label' => __('Supplier', 'creation-reservoir'), 'options' => $options, 'value' => $filters['no_purch'] ? 'none' : ($filters['supplier'] ?: '')];
    $list_filters[] = ['param' => 'outdated', 'label' => __('Purchase price', 'creation-reservoir'), 'value' => $filters['outdated'] ? '1' : '', 'options' => [
        '' => __('All', 'creation-reservoir'), '1' => sprintf(__('Price older than %d months', 'creation-reservoir'), $outdated_months),
    ]];
}
if (!empty($show_stock)) {
    $list_filters[] = ['param' => 'low', 'label' => __('Stock', 'creation-reservoir'), 'value' => !empty($filters['low']) ? '1' : '', 'options' => [
        '' => __('All', 'creation-reservoir'), '1' => __('Stock at or below minimum', 'creation-reservoir'),
    ]];
}
$az  = [__('Z → A', 'ispag-crm'), __('A → Z', 'ispag-crm')];
$num = [__('Highest first', 'ispag-crm'), __('Lowest first', 'ispag-crm')];
$sort_fields = [
    'title' => array_merge([__('Title', 'creation-reservoir')], $az),
    'ref'   => array_merge([__('ISPAG Reference', 'creation-reservoir')], $az),
    'type'  => array_merge([__('Type', 'creation-reservoir')], $az),
];
if ($can_prices) $sort_fields['price'] = array_merge([__('Sales price', 'creation-reservoir')], $num);
$sort_fields['weight']   = array_merge([__('Weight', 'creation-reservoir')], $num);
$sort_fields['delivery'] = array_merge([__('Delivery Time', 'creation-reservoir')], $num);
if ($can_purch) $sort_fields['suppliers'] = array_merge([__('Suppliers', 'creation-reservoir')], $num);
if (!empty($show_stock)) {
    $sort_fields['stock']   = array_merge([__('Stock', 'creation-reservoir')], $num);
    $sort_fields['min']     = array_merge([__('Min. stock', 'creation-reservoir')], $num);
    $sort_fields['reorder'] = array_merge([__('Order qty', 'creation-reservoir')], $num);
}
?>
<div class="ispag-std-wrap ispag-std-wrap--list">

    <div class="ispag-list-header">
        <h1 class="ispag-list-title"><?php esc_html_e('Standard articles', 'creation-reservoir'); ?> (<?php echo (int) $result['total']; ?>)</h1>
        <div class="ispag-list-actions">
            <a class="button" id="ispag-std-export" href="<?php echo esc_url($export_url); ?>">
                <span class="dashicons dashicons-download" aria-hidden="true"></span> <?php esc_html_e('Export CSV', 'creation-reservoir'); ?>
            </a>
            <?php if ($can_edit): ?>
                <button type="button" class="button button-primary" id="ispag-std-new-toggle">
                    <span class="dashicons dashicons-plus" aria-hidden="true"></span> <?php esc_html_e('New article', 'creation-reservoir'); ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($can_edit): ?>
        <form id="ispag-std-new-form" class="ispag-std-inline-form" style="display:none;">
            <input type="text" name="title" placeholder="<?php esc_attr_e('Title', 'creation-reservoir'); ?>" required>
            <select name="type" required>
                <option value=""><?php esc_html_e('Type', 'creation-reservoir'); ?></option>
                <?php foreach ($types as $t): ?>
                    <option value="<?php echo (int) $t->Id; ?>" <?php selected($filters['type'], (int) $t->Id); ?>><?php echo esc_html($type_label($t)); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ispag-btn ispag-btn-primary"><?php esc_html_e('Create', 'creation-reservoir'); ?></button>
            <span class="ispag-std-msg"></span>
        </form>
    <?php endif; ?>

    <?php if (function_exists('ispag_get_template')) echo ispag_get_template('list-toolbar', ['toolbar' => [
        'search'             => $filters['search'],
        'search_param'       => 'q',
        'search_placeholder' => __('Search by title or reference...', 'creation-reservoir'),
        'filters'            => $list_filters,
        'sort_fields'        => $sort_fields,
        'cur_sort'           => $filters['sort'] ?: 'title',
        'cur_dir'            => $filters['dir'],
        'sort_is_set'        => $filters['sort'] !== '',
    ]]); ?>

    <?php $bulk = $can_edit || (!empty($show_stock) && !empty($can_stock)); ?>
    <?php if ($bulk): ?>
        <div class="ispag-std-bulk" id="ispag-std-bulk" style="display:none;">
            <strong class="ispag-std-bulk-count"></strong>
            <?php if ($can_edit): ?>
                <label><span class="dashicons dashicons-visibility"></span> <?php esc_html_e('Status', 'creation-reservoir'); ?>
                    <select data-bulk="active">
                        <option value="__keep"><?php esc_html_e('— Leave unchanged —', 'creation-reservoir'); ?></option>
                        <option value="1"><?php esc_html_e('Activate', 'creation-reservoir'); ?></option>
                        <option value="0"><?php esc_html_e('Disable', 'creation-reservoir'); ?></option>
                    </select>
                </label>
                <label><span class="dashicons dashicons-category"></span> <?php esc_html_e('Type', 'creation-reservoir'); ?>
                    <select data-bulk="type">
                        <option value="__keep"><?php esc_html_e('— Leave unchanged —', 'creation-reservoir'); ?></option>
                        <?php foreach ($types as $t): ?>
                            <option value="<?php echo (int) $t->Id; ?>"><?php echo esc_html($type_label($t)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="ispag-std-link" id="ispag-std-link">
                    <button type="button" class="ispag-btn ispag-btn-secondary-outlined" id="ispag-std-link-toggle"><span class="dashicons dashicons-admin-links"></span> <?php esc_html_e('Accessory links…', 'creation-reservoir'); ?></button>
                    <div class="ispag-std-link-panel" id="ispag-std-link-panel" hidden>
                        <p class="description"><?php esc_html_e('The ticked articles are the accessories. Search the articles they belong to (for example the tank), pick them, then link or unlink.', 'creation-reservoir'); ?></p>
                        <input type="search" id="ispag-std-link-q" placeholder="<?php esc_attr_e('Search an article (reference or title)…', 'creation-reservoir'); ?>" autocomplete="off">
                        <ul class="ispag-std-link-results" id="ispag-std-link-results"></ul>
                        <div class="ispag-std-link-picked" id="ispag-std-link-picked"></div>
                        <p class="ispag-std-link-msg" id="ispag-std-link-msg" role="status" aria-live="polite"></p>
                        <button type="button" class="ispag-btn ispag-btn-primary" data-link-mode="link"><?php esc_html_e('Link to these articles', 'creation-reservoir'); ?></button>
                        <button type="button" class="ispag-btn ispag-btn-secondary-outlined" data-link-mode="unlink"><?php esc_html_e('Remove these links', 'creation-reservoir'); ?></button>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!empty($show_stock) && !empty($can_stock)): ?>
                <label title="<?php esc_attr_e('Minimum free stock: below it, a purchase request is created automatically (0 = none)', 'creation-reservoir'); ?>"><span class="dashicons dashicons-archive"></span> <?php esc_html_e('Min. stock', 'creation-reservoir'); ?>
                    <input type="number" min="0" step="any" data-bulk="min" placeholder="<?php esc_attr_e('Unchanged', 'creation-reservoir'); ?>">
                </label>
            <?php endif; ?>
            <button type="button" class="ispag-btn ispag-btn-primary" id="ispag-std-bulk-apply"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Apply to selected', 'creation-reservoir'); ?></button>
            <span class="ispag-std-bulk-msg" role="status" aria-live="polite"></span>
            <button type="button" class="ispag-std-bulk-close" id="ispag-std-bulk-close" title="<?php esc_attr_e('Clear selection', 'creation-reservoir'); ?>" aria-label="<?php esc_attr_e('Clear selection', 'creation-reservoir'); ?>">&times;</button>
        </div>
    <?php endif; ?>

    <div class="ispag-table-wrapper ispag-card">
        <table class="ispag-project-table ispag-std-table">
            <thead>
                <tr>
                    <?php if ($bulk): ?><th class="ispag-std-sel-col"><input type="checkbox" id="ispag-std-sel-all" aria-label="<?php esc_attr_e('Select all', 'creation-reservoir'); ?>"></th><?php endif; ?>
                    <th></th>
                    <?php
                    echo $sort_th('title', __('Title', 'creation-reservoir'));
                    if ($can_prices) echo $sort_th('price', __('Sales price', 'creation-reservoir') . ' (' . $currency . ')', 'num c-price');
                    echo $sort_th('weight', __('Weight', 'creation-reservoir'), 'num c-weight');
                    echo $sort_th('delivery', __('Delivery Time', 'creation-reservoir'), 'num c-delivery');
                    if ($can_purch) echo $sort_th('suppliers', __('Suppliers', 'creation-reservoir'), 'num c-suppliers');
                    if (!empty($show_stock)) {
                        echo $sort_th('stock', __('Stock', 'creation-reservoir'), 'num c-stock');
                        echo $sort_th('min', __('Min. stock', 'creation-reservoir'), 'num c-min', __('Minimum free stock: below it, a purchase request is created automatically (0 = none)', 'creation-reservoir'));
                        echo $sort_th('reorder', __('Order qty', 'creation-reservoir'), 'num c-reorder', __('Quantity ordered when the minimum is reached', 'creation-reservoir'));
                    }
                    ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($result['rows'])): ?>
                <tr><td colspan="<?php echo 4 + ($can_purch ? 1 : 0) + ($can_prices ? 1 : 0) + ($bulk ? 1 : 0) + (!empty($show_stock) ? 3 : 0); ?>" style="text-align:center;"><?php esc_html_e('No articles found.', 'creation-reservoir'); ?></td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $row):
                $url = ISPAG_Standard_Article_Service::article_url($row->Id); ?>
                <tr class="project-row-item ispag-std-row<?php echo (int) $row->is_active ? '' : ' is-disabled'; ?>" data-href="<?php echo esc_url($url); ?>">
                    <?php if ($bulk): ?><td class="ispag-std-sel-col"><input type="checkbox" class="ispag-std-sel" value="<?php echo (int) $row->Id; ?>" aria-label="<?php echo esc_attr(sprintf(__('Select %s', 'creation-reservoir'), $row->TitreArticle)); ?>"></td><?php endif; ?>
                    <td class="thumb"><?php echo ISPAG_Standard_Articles_Pages::thumb($row->image); ?></td>
                    <td class="td-title"><strong><a href="<?php echo esc_url($url); ?>" class="project-link"><?php echo esc_html($row->TitreArticle); ?></a></strong><?php if (!(int) $row->is_active): ?> <span class="ispag-std-badge is-warn" title="<?php esc_attr_e('Not offered when creating an article', 'creation-reservoir'); ?>"><?php esc_html_e('Disabled', 'creation-reservoir'); ?></span><?php endif; ?>
                        <small class="ispag-std-sub"><?php echo esc_html(implode(' · ', array_filter([$row->ref_article_ispag, $type_name[(int) $row->TypeArticle] ?? '']))); ?><?php echo isset($type_by_id[(int) $row->TypeArticle]) ? $mat_badge($type_by_id[(int) $row->TypeArticle]) : ''; ?></small></td>
                    <?php if ($can_prices): ?><td class="num c-price"><?php echo esc_html(ISPAG_Standard_Articles_Pages::money($row->current_price)); ?></td><?php endif; ?>
                    <td class="num c-weight" data-label="<?php esc_attr_e('Weight', 'creation-reservoir'); ?>"><?php echo $row->Poids > 0 ? esc_html(rtrim(rtrim(number_format((float) $row->Poids, 2, '.', ''), '0'), '.') . ' ' . $row->UnitePoids) : '—'; ?></td>
                    <td class="num c-delivery" data-label="<?php esc_attr_e('Delivery Time', 'creation-reservoir'); ?>"><?php echo (int) $row->delivery_time ? (int) $row->delivery_time . ' ' . esc_html__('days', 'creation-reservoir') : '—'; ?></td>
                    <?php if ($can_purch): ?>
                        <td class="num c-suppliers" data-label="<?php esc_attr_e('Suppliers', 'creation-reservoir'); ?>"><span class="ispag-std-badge <?php echo (int) $row->nb_suppliers ? '' : 'is-warn'; ?>"><?php echo (int) $row->nb_suppliers; ?></span>
                            <?php if ((int) $row->nb_outdated): ?>
                                <span class="ispag-std-badge is-warn" title="<?php echo esc_attr(sprintf(__('Purchase price older than %d months', 'creation-reservoir'), $outdated_months)); ?>">⏰ <?php echo (int) $row->nb_outdated; ?></span>
                            <?php endif; ?></td>
                    <?php endif; ?>
                    <?php if (!empty($show_stock)):
                        $st  = $stock[(int) $row->Id] ?? ['by' => [], 'total' => 0, 'reserved' => 0, 'free' => 0, 'min' => 0, 'reorder' => 0];
                        $fmt = function ($v) { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') ?: '0'; };
                        $is_low = $st['min'] > 0 && $st['free'] <= $st['min'] + 0.004;
                        $by_depot = [];
                        foreach ($locations as $loc) { if (!empty($st['by'][(int) $loc->id])) $by_depot[] = esc_html($loc->name) . ' : <b>' . esc_html($fmt($st['by'][(int) $loc->id])) . '</b>'; }
                    ?>
                        <td class="num c-stock ispag-std-stock-cell" data-label="<?php esc_attr_e('Stock', 'creation-reservoir'); ?>" data-id="<?php echo (int) $row->Id; ?>" title="<?php echo esc_attr(sprintf(__('In stock %1$s, reserved %2$s, free %3$s', 'creation-reservoir'), $fmt($st['total']), $fmt($st['reserved']), $fmt($st['free']))); ?>">
                            <span class="ispag-std-badge <?php echo $is_low ? 'is-warn' : ''; ?>" data-role="free"><?php echo esc_html($fmt($st['total'])); ?></span>
                            <?php if ($st['reserved'] > 0.004): ?><small class="ispag-std-sub"><?php echo esc_html(sprintf(__('%s reserved', 'creation-reservoir'), $fmt($st['reserved']))); ?></small><?php endif; ?>
                            <?php if ($by_depot): ?><small class="ispag-std-sub"><?php echo implode(' · ', $by_depot); ?></small><?php endif; ?>
                        </td>
                        <?php if (!empty($can_stock)): ?>
                            <td class="num c-min" data-label="<?php esc_attr_e('Min. stock', 'creation-reservoir'); ?>"><input type="number" min="0" step="any" class="ispag-std-th" data-id="<?php echo (int) $row->Id; ?>" data-field="min" value="<?php echo $st['min'] > 0 ? esc_attr($fmt($st['min'])) : ''; ?>" placeholder="0"></td>
                            <td class="num c-reorder" data-label="<?php esc_attr_e('Order qty', 'creation-reservoir'); ?>"><input type="number" min="0" step="any" class="ispag-std-th" data-id="<?php echo (int) $row->Id; ?>" data-field="reorder" value="<?php echo $st['reorder'] > 0 ? esc_attr($fmt($st['reorder'])) : ''; ?>" placeholder="–"></td>
                        <?php else: ?>
                            <td class="num c-min" data-label="<?php esc_attr_e('Min. stock', 'creation-reservoir'); ?>"><?php echo $st['min'] > 0 ? esc_html($fmt($st['min'])) : '—'; ?></td>
                            <td class="num c-reorder" data-label="<?php esc_attr_e('Order qty', 'creation-reservoir'); ?>"><?php echo $st['reorder'] > 0 ? esc_html($fmt($st['reorder'])) : '—'; ?></td>
                        <?php endif; ?>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if (function_exists('ispag_get_template')) echo ispag_get_template('list-pagination', [
        'current_pg'   => $result['page'],
        'total_pages'  => $result['pages'],
        'total'        => $result['total'],
        'count_format' => __('%d articles', 'creation-reservoir'),
    ]); ?>
</div>
