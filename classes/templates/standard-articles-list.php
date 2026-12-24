<?php
/**
 * Liste des articles standard.
 * Variables : $result, $types (avec family et material), $type_name, $type_counts, $suppliers, $can_edit, $can_purch, $currency, $filters (type, family, search, supplier, no_purch, outdated), $export_url, $outdated_months
 */
defined('ABSPATH') || exit;

$base_url = remove_query_arg(['pg', 'type', 'own', 'family', 'q', 'supplier', 'no_purchase', 'outdated', 'status', 'low', 'sort', 'dir']);
$link = function (array $extra) use ($base_url, $filters) {
    $args = array_filter([
        'type'        => $filters['type'],
        'own'         => !empty($filters['own']) ? 1 : 0,
        'family'      => $filters['family'],
        'q'           => $filters['search'],
        'supplier'    => $filters['supplier'],
        'no_purchase' => $filters['no_purch'] ? 1 : 0,
        'outdated'    => $filters['outdated'] ? 1 : 0,
        'status'      => $filters['status'],
        'low'         => !empty($filters['low']) ? 1 : 0,
        'sort'        => $filters['sort'],
        'dir'         => $filters['sort'] && $filters['dir'] === 'desc' ? 'desc' : '',
    ]);
    return esc_url(add_query_arg(array_filter(array_merge($args, $extra), function ($v) { return $v !== '' && $v !== 0 && $v !== null; }), $base_url));
};

// Familles (première ligne de sélection) et types de chaque famille (seconde ligne). Les types sans famille sont dans « other ».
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
// Une seule famille (familles pas encore attribuées dans « Reference tables ») : on affiche directement tous les types
$show_families = count($groups) > 1;
$types_row     = $show_families ? ($groups[$filters['family']]['types'] ?? []) : $top_types;
// Type parent concerné par la sélection (le type choisi s'il a des sous-familles, ou le parent de la sous-famille choisie)
$sel_root = 0;
if ($filters['type']) {
    $sel = $type_by_id[(int) $filters['type']] ?? null;
    $sel_root = $sel ? ((int) ($sel->parent ?? 0) ?: (int) $sel->Id) : 0;
}
$sub_row = $sel_root ? ($subs_of[$sel_root] ?? []) : [];
/** Nom d'un type dans une liste déroulante : « ↳ » devant une sous-famille. */
$type_label = function ($t) { return (!empty($t->parent) ? '↳ ' : '') . $t->type; };

/**
 * En-tête de colonne cliquable : 1er clic = croissant, clic suivant = décroissant, puis de nouveau croissant. Retour à la page 1.
 * Le tri garde les filtres en cours.
 */
$sort_th = function ($key, $label, $class = '', $title = '') use ($link, $filters) {
    $on   = $filters['sort'] === $key;
    $next = $on && $filters['dir'] === 'asc' ? 'desc' : 'asc';
    $aria = $on ? ($filters['dir'] === 'desc' ? 'descending' : 'ascending') : 'none';
    $icon = $on ? ($filters['dir'] === 'desc' ? '▼' : '▲') : '↕';
    return '<th class="ispag-std-sortable' . ($on ? ' is-sorted' : '') . ($class ? ' ' . esc_attr($class) : '') . '" aria-sort="' . $aria . '"'
         . ($title !== '' ? ' title="' . esc_attr($title) . '"' : '') . '>'
         . '<a href="' . $link(['sort' => $key, 'dir' => $next === 'desc' ? 'desc' : '', 'pg' => 0]) . '">' . $label
         . ' <span class="ispag-std-sort-icon" aria-hidden="true">' . $icon . '</span></a></th>';
};

/** Pastille de matériau (V4A, émail…) : distingue les types portant le même nom. */
$mat_badge = function ($t) {
    $b = ISPAG_Reference_Tables::material_badge($t->material ?? '');
    return $b ? '<span class="ispag-std-mat" style="background:' . esc_attr($b['bg']) . ';">' . esc_html($b['label']) . '</span>' : '';
};
?>
<div class="ispag-std-wrap ispag-std-wrap--list">

    <div class="ispag-std-head">
        <h2><?php esc_html_e('Standard articles', 'creation-reservoir'); ?>
            <small>(<?php echo (int) $result['total']; ?>)</small></h2>
        <div class="ispag-std-actions">
            <a class="ispag-btn ispag-btn-secondary-outlined" href="<?php echo esc_url($export_url); ?>">
                <span class="dashicons dashicons-download"></span> <?php esc_html_e('Export CSV', 'creation-reservoir'); ?>
            </a>
            <?php if ($can_edit): ?>
                <button type="button" class="ispag-btn ispag-btn-primary" id="ispag-std-new-toggle">
                    + <?php esc_html_e('New article', 'creation-reservoir'); ?>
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

    <!-- Sélection : une seule ligne de listes déroulantes (famille, type, sous-famille). Changer une liste recharge la page. -->
    <?php
    $opt_label = function ($t, $n) use ($type_label) {
        $b = ISPAG_Reference_Tables::material_badge($t->material ?? '');
        return $type_label($t) . ($b ? ' · ' . $b['label'] : '') . ' (' . (int) $n . ')';
    };
    $none_types = empty($types_row);
    ?>
    <div class="ispag-std-nav">
        <?php if ($show_families): ?>
            <label class="ispag-std-nav-field">
                <span><?php esc_html_e('Family', 'creation-reservoir'); ?></span>
                <select data-nav aria-label="<?php esc_attr_e('Article families', 'creation-reservoir'); ?>">
                    <option value="<?php echo $link(['family' => '', 'type' => 0, 'own' => 0]); ?>" <?php selected($filters['family'] === '' && !$filters['type']); ?>>
                        <?php echo esc_html(__('All Types', 'creation-reservoir') . ' (' . (int) $total_count . ')'); ?></option>
                    <?php foreach ($groups as $fk => $g): ?>
                        <option value="<?php echo $link(['family' => $fk, 'type' => 0, 'own' => 0]); ?>" <?php selected($filters['family'] === $fk && !$filters['type']); ?>>
                            <?php echo esc_html($g['label'] . ' (' . (int) $g['count'] . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php if ($types_row): ?>
            <label class="ispag-std-nav-field">
                <span><?php esc_html_e('Type', 'creation-reservoir'); ?></span>
                <select data-nav>
                    <option value="<?php echo $link(['family' => $show_families ? $filters['family'] : '', 'type' => 0, 'own' => 0]); ?>" <?php selected(!$filters['type']); ?>>
                        <?php echo esc_html($show_families ? __('All', 'creation-reservoir') : __('All Types', 'creation-reservoir')); ?></option>
                    <?php foreach ($types_row as $t): ?>
                        <option value="<?php echo $link(['family' => '', 'type' => (int) $t->Id, 'own' => 0]); ?>" <?php selected($sel_root === (int) $t->Id || (int) $filters['type'] === (int) $t->Id); ?>>
                            <?php echo esc_html($opt_label($t, $rolled[(int) $t->Id] ?? 0)); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php if ($sub_row):
            $root_t = $type_by_id[$sel_root];
            $own_n  = (int) ($type_counts[$sel_root] ?? 0);
            $all_on = (int) $filters['type'] === $sel_root && empty($filters['own']);
            $own_on = (int) $filters['type'] === $sel_root && !empty($filters['own']);
        ?>
            <label class="ispag-std-nav-field ispag-std-nav-sub">
                <span><?php esc_html_e('Sub-family', 'creation-reservoir'); ?></span>
                <select data-nav aria-label="<?php echo esc_attr(sprintf(__('Sub-families of %s', 'creation-reservoir'), $root_t->type)); ?>">
                    <option value="<?php echo $link(['family' => '', 'type' => $sel_root, 'own' => 0]); ?>" <?php selected($all_on); ?>>
                        <?php echo esc_html(__('All', 'creation-reservoir') . ' (' . (int) ($rolled[$sel_root] ?? 0) . ')'); ?></option>
                    <?php if ($own_n || $own_on): ?>
                        <option value="<?php echo $link(['family' => '', 'type' => $sel_root, 'own' => 1]); ?>" <?php selected($own_on); ?>>
                            <?php echo esc_html(__('No sub-family', 'creation-reservoir') . ' (' . $own_n . ')'); ?></option>
                    <?php endif; ?>
                    <?php foreach ($sub_row as $t): ?>
                        <option value="<?php echo $link(['family' => '', 'type' => (int) $t->Id, 'own' => 0]); ?>" <?php selected((int) $filters['type'] === (int) $t->Id); ?>>
                            <?php echo esc_html($opt_label($t, $type_counts[(int) $t->Id] ?? 0)); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
    </div>
    <script>
    document.querySelectorAll('.ispag-std-nav select[data-nav]').forEach(function (s) {
        s.addEventListener('change', function () { if (s.value) window.location.href = s.value.replace(/&#0?38;|&amp;/g, '&'); });
    });
    </script>

    <!-- Recherche + filtres -->
    <form method="get" class="ispag-toolbar ispag-std-toolbar">
        <?php if ($filters['type']): ?><input type="hidden" name="type" value="<?php echo (int) $filters['type']; ?>"><?php endif; ?>
        <?php if (!empty($filters['own'])): ?><input type="hidden" name="own" value="1"><?php endif; ?>
        <?php if (!$filters['type'] && $filters['family'] !== ''): ?><input type="hidden" name="family" value="<?php echo esc_attr($filters['family']); ?>"><?php endif; ?>
        <?php if ($filters['sort']): ?><input type="hidden" name="sort" value="<?php echo esc_attr($filters['sort']); ?>"><?php if ($filters['dir'] === 'desc'): ?><input type="hidden" name="dir" value="desc"><?php endif; ?><?php endif; ?>
        <input type="search" name="q" value="<?php echo esc_attr($filters['search']); ?>" placeholder="<?php esc_attr_e('Search by title or reference...', 'creation-reservoir'); ?>" class="ispag-search-field">
        <span class="ispag-kanban-filter-wrapper">
            <select name="status" aria-label="<?php esc_attr_e('Status', 'creation-reservoir'); ?>">
                <option value=""><?php esc_html_e('All articles', 'creation-reservoir'); ?></option>
                <option value="active" <?php selected($filters['status'], 'active'); ?>><?php esc_html_e('Active only', 'creation-reservoir'); ?></option>
                <option value="inactive" <?php selected($filters['status'], 'inactive'); ?>><?php esc_html_e('Disabled only', 'creation-reservoir'); ?></option>
            </select>
        </span>
        <?php if ($can_purch): ?>
            <span class="ispag-kanban-filter-wrapper">
                <select name="supplier">
                    <option value=""><?php esc_html_e('Supplier', 'creation-reservoir'); ?></option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?php echo (int) $s->Id; ?>" <?php selected($filters['supplier'], (int) $s->Id); ?>><?php echo esc_html($s->company_name); ?></option>
                    <?php endforeach; ?>
                </select>
            </span>
            <label class="ispag-std-check">
                <input type="checkbox" name="no_purchase" value="1" <?php checked($filters['no_purch']); ?>>
                <?php esc_html_e('Without supplier', 'creation-reservoir'); ?>
            </label>
            <label class="ispag-std-check" title="<?php echo esc_attr(sprintf(__('Purchase price older than %d months', 'creation-reservoir'), $outdated_months)); ?>">
                <input type="checkbox" name="outdated" value="1" <?php checked($filters['outdated']); ?>>
                <?php printf(esc_html__('Price older than %d months', 'creation-reservoir'), $outdated_months); ?>
            </label>
        <?php endif; ?>
        <?php if (!empty($show_stock)): ?>
            <label class="ispag-std-check" title="<?php esc_attr_e('Free stock at or below the minimum', 'creation-reservoir'); ?>">
                <input type="checkbox" name="low" value="1" <?php checked(!empty($filters['low'])); ?>>
                <?php esc_html_e('Stock at or below minimum', 'creation-reservoir'); ?>
            </label>
        <?php endif; ?>
        <button type="submit" class="ispag-btn ispag-btn-grey"><?php esc_html_e('Search', 'creation-reservoir'); ?></button>
        <a href="<?php echo esc_url($base_url); ?>" class="ispag-btn ispag-btn-secondary-outlined"><?php esc_html_e('Clear Filters', 'creation-reservoir'); ?></a>
    </form>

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
                    echo $sort_th('type', esc_html__('Type', 'creation-reservoir'));
                    echo $sort_th('ref', esc_html__('ISPAG Reference', 'creation-reservoir'));
                    echo $sort_th('title', esc_html__('Title', 'creation-reservoir'));
                    if ($can_prices) echo $sort_th('price', esc_html__('Sales price', 'creation-reservoir') . ' (' . esc_html($currency) . ')', 'num');
                    echo $sort_th('weight', esc_html__('Weight', 'creation-reservoir'), 'num');
                    echo $sort_th('delivery', esc_html__('Delivery Time', 'creation-reservoir'), 'num');
                    if ($can_purch) echo $sort_th('suppliers', esc_html__('Suppliers', 'creation-reservoir'), 'num');
                    if (!empty($show_stock)) {
                        echo $sort_th('stock', esc_html__('Stock', 'creation-reservoir'), 'num');
                        echo $sort_th('min', esc_html__('Min. stock', 'creation-reservoir'), 'num', __('Minimum free stock: below it, a purchase request is created automatically (0 = none)', 'creation-reservoir'));
                        echo $sort_th('reorder', esc_html__('Order qty', 'creation-reservoir'), 'num', __('Quantity ordered when the minimum is reached', 'creation-reservoir'));
                    }
                    ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($result['rows'])): ?>
                <tr><td colspan="<?php echo 7 + ($can_prices ? 1 : 0) + ($bulk ? 1 : 0) + (!empty($show_stock) ? 3 : 0); ?>" style="text-align:center;"><?php esc_html_e('No articles found.', 'creation-reservoir'); ?></td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $row):
                $url = ISPAG_Standard_Article_Service::article_url($row->Id); ?>
                <tr class="project-row-item ispag-std-row<?php echo (int) $row->is_active ? '' : ' is-disabled'; ?>" data-href="<?php echo esc_url($url); ?>">
                    <?php if ($bulk): ?><td class="ispag-std-sel-col"><input type="checkbox" class="ispag-std-sel" value="<?php echo (int) $row->Id; ?>" aria-label="<?php echo esc_attr(sprintf(__('Select %s', 'creation-reservoir'), $row->TitreArticle)); ?>"></td><?php endif; ?>
                    <td class="thumb"><?php echo ISPAG_Standard_Articles_Pages::thumb($row->image); ?></td>
                    <td><?php echo esc_html($type_name[(int) $row->TypeArticle] ?? '—'); ?><?php echo isset($type_by_id[(int) $row->TypeArticle]) ? $mat_badge($type_by_id[(int) $row->TypeArticle]) : ''; ?></td>
                    <td><?php echo esc_html($row->ref_article_ispag); ?></td>
                    <td class="td-title"><strong><a href="<?php echo esc_url($url); ?>" class="project-link"><?php echo esc_html($row->TitreArticle); ?></a></strong><?php if (!(int) $row->is_active): ?> <span class="ispag-std-badge is-warn" title="<?php esc_attr_e('Not offered when creating an article', 'creation-reservoir'); ?>"><?php esc_html_e('Disabled', 'creation-reservoir'); ?></span><?php endif; ?></td>
                    <?php if ($can_prices): ?><td class="num"><?php echo esc_html(ISPAG_Standard_Articles_Pages::money($row->current_price)); ?></td><?php endif; ?>
                    <td class="num"><?php echo $row->Poids > 0 ? esc_html(rtrim(rtrim(number_format((float) $row->Poids, 2, '.', ''), '0'), '.') . ' ' . $row->UnitePoids) : '—'; ?></td>
                    <td class="num"><?php echo (int) $row->delivery_time ? (int) $row->delivery_time . ' ' . esc_html__('days', 'creation-reservoir') : '—'; ?></td>
                    <?php if ($can_purch): ?>
                        <td class="num"><span class="ispag-std-badge <?php echo (int) $row->nb_suppliers ? '' : 'is-warn'; ?>"><?php echo (int) $row->nb_suppliers; ?></span>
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
                        <td class="num ispag-std-stock-cell" data-id="<?php echo (int) $row->Id; ?>" title="<?php echo esc_attr(sprintf(__('In stock %1$s, reserved %2$s, free %3$s', 'creation-reservoir'), $fmt($st['total']), $fmt($st['reserved']), $fmt($st['free']))); ?>">
                            <span class="ispag-std-badge <?php echo $is_low ? 'is-warn' : ''; ?>" data-role="free"><?php echo esc_html($fmt($st['total'])); ?></span>
                            <?php if ($st['reserved'] > 0.004): ?><small class="ispag-std-sub"><?php echo esc_html(sprintf(__('%s reserved', 'creation-reservoir'), $fmt($st['reserved']))); ?></small><?php endif; ?>
                            <?php if ($by_depot): ?><small class="ispag-std-sub"><?php echo implode(' · ', $by_depot); ?></small><?php endif; ?>
                        </td>
                        <?php if (!empty($can_stock)): ?>
                            <td class="num"><input type="number" min="0" step="any" class="ispag-std-th" data-id="<?php echo (int) $row->Id; ?>" data-field="min" value="<?php echo $st['min'] > 0 ? esc_attr($fmt($st['min'])) : ''; ?>" placeholder="0"></td>
                            <td class="num"><input type="number" min="0" step="any" class="ispag-std-th" data-id="<?php echo (int) $row->Id; ?>" data-field="reorder" value="<?php echo $st['reorder'] > 0 ? esc_attr($fmt($st['reorder'])) : ''; ?>" placeholder="–"></td>
                        <?php else: ?>
                            <td class="num"><?php echo $st['min'] > 0 ? esc_html($fmt($st['min'])) : '—'; ?></td>
                            <td class="num"><?php echo $st['reorder'] > 0 ? esc_html($fmt($st['reorder'])) : '—'; ?></td>
                        <?php endif; ?>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($result['pages'] > 1): ?>
        <div class="ispag-std-pager">
            <?php for ($i = 1; $i <= $result['pages']; $i++): ?>
                <a class="ispag-std-chip <?php echo $i === $result['page'] ? 'is-active' : ''; ?>" href="<?php echo $link(['pg' => $i]); ?>"><?php echo $i; ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</div>
