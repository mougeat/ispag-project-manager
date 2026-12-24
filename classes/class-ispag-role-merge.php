<?php
defined('ABSPATH') || exit;

/**
 * Un seul rôle pour les clients : « Chef de projet » (project_manager), à la place de « customer » (comptes clients) et de « client »
 * (décision de Cyril, 24.12.2026).
 *
 *  - Le transfert est lancé par un administrateur depuis ISPAG Settings → Rights, jamais à la mise à jour du plugin.
 *  - Les droits du nouveau rôle sont choisis à ce moment-là ; proposés par défaut : ceux de « customer », pour ne rien ouvrir ni retirer.
 *  - Les autres rôles d'un compte, ses droits individuels et l'ordre de ses rôles sont gardés (le premier rôle sert aux relances et à Brevo).
 *  - L'ancien rôle de chaque compte est noté (usermeta) : le transfert s'annule depuis la même page.
 *  - Après le transfert, un compte qui recevrait encore un ancien rôle (boutique, autre extension, import) est converti aussitôt.
 *  - Les entrées de menu réservées à des rôles (extension Nav Menu Roles) suivent : l'ancien rôle y est remplacé, avec la même annulation.
 * Les anciens rôles restent définis en base, sans compte : l'annulation en a besoin.
 */
class ISPAG_Role_Merge {

    const ROLE      = 'project_manager';
    const OLD_ROLES = ['customer', 'client'];
    const OPTION    = 'ispag_role_merge';            // ['active' => bool, 'at' => date, 'by' => id, 'default_role' => ancien rôle par défaut ou '', 'menus' => menus convertis]
    const META      = 'ispag_role_before_merge';     // ['roles' => anciens rôles, 'at' => date]

    const MENU_META  = '_nav_menu_role';             // extension Nav Menu Roles : 'in', 'out' ou liste de rôles
    const MENU_TRACE = '_ispag_menu_roles_before_merge';   // ['before' => liste d'origine, 'after' => liste écrite]

    public static function init() {
        add_action('init', [self::class, 'maybe_convert_menus'], 20);
        add_filter('nav_menu_roles', [self::class, 'menu_role_choices'], 10, 2);
        add_action('admin_post_ispag_role_merge', [self::class, 'handle_merge']);
        add_action('admin_post_ispag_role_merge_undo', [self::class, 'handle_undo']);
        add_filter('editable_roles', [self::class, 'without_retired']);
        // Filet : ces trois actions couvrent la création d'un compte, le changement et l'ajout d'un rôle
        foreach (['set_user_role', 'add_user_role', 'remove_user_role'] as $hook) {
            add_action($hook, [self::class, 'on_role_change'], 99, 1);
        }
    }

    /** Le transfert a-t-il été lancé ? */
    public static function is_active() {
        $o = get_option(self::OPTION, []);
        return is_array($o) && !empty($o['active']);
    }

    /** Rôles qui ne doivent plus être proposés nulle part. */
    public static function retired_roles() {
        return self::is_active() ? self::OLD_ROLES : [];
    }

    /** Retire les anciens rôles d'une liste [slug => …]. */
    public static function without_retired($roles) {
        return array_diff_key((array) $roles, array_flip(self::retired_roles()));
    }

    public static function on_role_change($user_id) {
        if (self::is_active()) self::convert($user_id);
    }

    /** Remplace les anciens rôles d'un compte par le nouveau, à la même place. @return bool converti */
    public static function convert($user_id) {
        $u = get_userdata((int) $user_id);
        if (!$u) return false;
        $caps = (array) $u->caps;
        $old  = array_values(array_intersect(array_keys(array_filter($caps)), self::OLD_ROLES));   // dans l'ordre du compte
        if (!$old) return false;
        $before = get_user_meta($u->ID, self::META, true);
        $known  = is_array($before) ? (array) ($before['roles'] ?? []) : [];
        // La trace d'abord : si la suite échoue, l'ancien rôle est déjà noté
        update_user_meta($u->ID, self::META, ['roles' => array_values(array_unique(array_merge($known, $old))), 'at' => current_time('mysql')]);
        $new = [];
        foreach ($caps as $cap => $grant) {
            if (in_array($cap, $old, true)) $new[self::ROLE] = true;
            elseif ($cap !== self::ROLE || !isset($new[self::ROLE])) $new[$cap] = $grant;
        }
        self::write_caps($u, $new);
        return true;
    }

    /** Rend ses anciens rôles à un compte transféré. Un compte dont le rôle a été changé à la main depuis n'est pas touché. */
    private static function restore($user_id) {
        $u = get_userdata((int) $user_id);
        if (!$u) return false;
        $before = get_user_meta($u->ID, self::META, true);
        $roles  = is_array($before) ? array_intersect((array) ($before['roles'] ?? []), self::OLD_ROLES) : [];
        $done   = false;
        if ($roles && !empty($u->caps[self::ROLE])) {
            $new = [];
            foreach ((array) $u->caps as $cap => $grant) {
                if ($cap === self::ROLE) foreach ($roles as $r) $new[$r] = true;
                else $new[$cap] = $grant;
            }
            self::write_caps($u, $new);
            $done = true;
        }
        delete_user_meta($u->ID, self::META);
        return $done;
    }

    private static function write_caps($user, array $caps) {
        update_user_meta($user->ID, $user->cap_key, $caps);
        clean_user_cache($user->ID);
    }

    /** Transfert lancé avant que les menus soient pris en charge : ils sont convertis à la première visite. */
    public static function maybe_convert_menus() {
        $o = get_option(self::OPTION, []);
        if (self::is_active() && empty($o['menus'])) self::convert_menus();
    }

    /**
     * Cases proposées dans l'écran des menus : sans les anciens rôles. Seulement à l'affichage (l'entrée de menu est alors fournie) :
     * le même filtre sert au contrôle des valeurs enregistrées, et y retirer un rôle ouvrirait à tous une entrée non convertie.
     */
    public static function menu_role_choices($roles, $item = null) {
        return $item ? self::without_retired($roles) : $roles;
    }

    /** Remplace les anciens rôles par le nouveau dans les entrées de menu. @return int entrées modifiées */
    private static function convert_menus() {
        global $wpdb;
        $n   = 0;
        $ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::MENU_META));
        foreach (array_map('intval', $ids) as $id) {
            $before = get_post_meta($id, self::MENU_META, true);
            if (!is_array($before) || !array_intersect(self::OLD_ROLES, $before)) continue;
            $after = array_values(array_unique(array_merge(array_diff($before, self::OLD_ROLES), [self::ROLE])));
            update_post_meta($id, self::MENU_TRACE, ['before' => $before, 'after' => $after]);
            update_post_meta($id, self::MENU_META, $after);
            $n++;
        }
        update_option(self::OPTION, ['menus' => true] + (array) get_option(self::OPTION, []));
        return $n;
    }

    /** @return int[] entrées de menu converties */
    private static function traced_menus() {
        global $wpdb;
        return array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::MENU_TRACE)));
    }

    /** Rend leurs anciens rôles aux entrées de menu ; les autres cases changées à la main depuis le transfert sont gardées. */
    private static function restore_menus() {
        foreach (self::traced_menus() as $id) {
            $trace = get_post_meta($id, self::MENU_TRACE, true);
            $now   = get_post_meta($id, self::MENU_META, true);
            if (is_array($trace) && is_array($now) && in_array(self::ROLE, $now, true)) {
                $old = array_intersect(self::OLD_ROLES, (array) $trace['before']);
                $new = $now === $trace['after'] ? $trace['before'] : array_values(array_unique(array_merge(array_diff($now, [self::ROLE]), $old)));
                update_post_meta($id, self::MENU_META, $new);
            }
            delete_post_meta($id, self::MENU_TRACE);
        }
    }

    /**
     * Réglages enregistrés qui citent encore « customer » ou « client » entre guillemets, ou qui valent exactement ce mot.
     * Une simple recherche de texte : ces mots désignent aussi autre chose (type d'entreprise…), rien n'est donc modifié.
     * @return array [ [où, nom, nombre], … ]
     */
    private static function scan_settings() {
        global $wpdb;
        $where = function ($col) use ($wpdb) {
            $parts = [];
            foreach (self::OLD_ROLES as $slug) {
                $parts[] = $wpdb->prepare("{$col} LIKE %s OR {$col} = %s", '%' . $wpdb->esc_like('"' . $slug . '"') . '%', $slug);
            }
            return '(' . implode(' OR ', $parts) . ')';
        };
        $skip = $wpdb->prepare('%s, %s', self::OPTION, $wpdb->get_blog_prefix() . 'user_roles');
        $out  = [];
        foreach ($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name NOT IN ($skip) AND option_name NOT LIKE '%\_transient\_%' AND " . $where('option_value') . ' ORDER BY option_name LIMIT 200') as $name) {
            $out[] = ['Option', $name, 1];
        }
        $keys = $wpdb->prepare('%s', self::MENU_TRACE);
        foreach ($wpdb->get_results("SELECT meta_key, COUNT(*) n, MIN(post_id) id FROM {$wpdb->postmeta} WHERE meta_key NOT IN ($keys) AND " . $where('meta_value') . ' GROUP BY meta_key ORDER BY meta_key LIMIT 200') as $r) {
            $out[] = ['Content setting', $r->meta_key . ' (e.g. “' . get_the_title((int) $r->id) . '”, #' . (int) $r->id . ')', (int) $r->n];
        }
        foreach ($wpdb->get_results("SELECT ID, post_title, post_type FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_status <> 'trash' AND " . $where('post_content') . ' ORDER BY ID LIMIT 200') as $r) {
            $out[] = ['Text of a page or content', $r->post_type . ' “' . $r->post_title . '”, #' . (int) $r->ID, 1];
        }
        return $out;
    }

    private static function render_scan() {
        $url = admin_url('admin.php?page=' . ISPAG_Capabilities::PAGE);
        if (empty($_GET['role_scan'])) {
            echo '<p><a class="button" href="' . esc_url(add_query_arg('role_scan', 1, $url)) . '">Search settings that still name the previous roles</a></p>';
            return;
        }
        $rows = self::scan_settings();
        if (!$rows) {
            echo '<p>No stored setting names <code>customer</code> or <code>client</code> any more.</p>';
            return;
        }
        echo '<p>These stored settings contain the word <code>customer</code> or <code>client</code>. It may have nothing to do with a role (company type…): nothing is changed, check them one by one.</p>'
            . '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Where</th><th>Name</th><th>Number</th></tr></thead><tbody>';
        foreach ($rows as $r) echo '<tr><td>' . esc_html($r[0]) . '</td><td><code>' . esc_html($r[1]) . '</code></td><td>' . (int) $r[2] . '</td></tr>';
        echo '</tbody></table>';
    }

    /** Entrées de menu converties qui visaient l'ancien « client » sans « customer » : les comptes clients ne les voyaient pas (ou l'inverse en mode « masquer »). */
    private static function menus_to_check() {
        $out = [];
        foreach (self::traced_menus() as $id) {
            $trace = get_post_meta($id, self::MENU_TRACE, true);
            $b     = (array) ($trace['before'] ?? []);
            if (in_array('client', $b, true) && !array_intersect(['customer', self::ROLE], $b)) {
                $item  = wp_setup_nav_menu_item(get_post($id));
                $out[] = $item->title ?: '#' . $id;
            }
        }
        return $out;
    }

    /** @return int[] comptes qui portent encore un ancien rôle */
    private static function remaining() {
        return array_map('intval', (array) get_users(['role__in' => self::OLD_ROLES, 'fields' => 'ID']));
    }

    /** @return int[] comptes transférés dont l'ancien rôle est noté */
    private static function traced() {
        return array_map('intval', (array) get_users(['meta_key' => self::META, 'meta_compare' => 'EXISTS', 'fields' => 'ID']));
    }

    /** Droits d'au moins un des deux anciens rôles : [droit => ['customer' => bool, 'client' => bool]] */
    private static function old_caps() {
        $out = [];
        foreach (self::OLD_ROLES as $slug) {
            $role = get_role($slug);
            foreach ($role ? array_keys(array_filter((array) $role->capabilities)) : [] as $cap) {
                $out[$cap] = $out[$cap] ?? array_fill_keys(self::OLD_ROLES, false);
                $out[$cap][$slug] = true;
            }
        }
        return $out;
    }

    /** Transfert. $caps : droits du nouveau rôle, parmi ceux des anciens ; null = ne pas toucher aux droits (reprise d'un transfert). */
    public static function run($caps = null) {
        if ($caps !== null) {
            $caps = array_values(array_unique(array_merge(['read'], array_intersect(array_keys(self::old_caps()), (array) $caps))));
            $role = get_role(self::ROLE) ?: add_role(self::ROLE, 'Project manager', ['read' => true]);
            if (!$role) return false;
            foreach (array_diff(array_keys((array) $role->capabilities), $caps) as $cap) $role->remove_cap($cap);
            foreach ($caps as $cap) $role->add_cap($cap);
        }
        if (!get_role(self::ROLE)) return false;
        if (!self::is_active()) {
            $default = (string) get_option('default_role', '');
            $moved   = in_array($default, self::OLD_ROLES, true);
            update_option(self::OPTION, ['active' => true, 'at' => current_time('mysql'), 'by' => get_current_user_id(), 'default_role' => $moved ? $default : '']);
            if ($moved) update_option('default_role', self::ROLE);
        }
        if (function_exists('set_time_limit')) @set_time_limit(300);
        self::convert_menus();
        $n = 0;
        foreach (self::remaining() as $uid) if (self::convert($uid)) $n++;
        return $n;
    }

    public static function undo() {
        $o = (array) get_option(self::OPTION, []);
        update_option(self::OPTION, ['active' => false, 'menus' => false] + $o);   // d'abord : le filet ne doit plus convertir
        if (!empty($o['default_role']) && get_option('default_role') === self::ROLE) update_option('default_role', $o['default_role']);
        if (function_exists('set_time_limit')) @set_time_limit(300);
        self::restore_menus();
        $n = 0;
        foreach (self::traced() as $uid) if (self::restore($uid)) $n++;
        return $n;
    }

    /** Plugins qui ne connaissent pas encore le nouveau rôle : le transfert attend leur mise à jour. */
    private static function outdated_plugins() {
        $out = [];
        if (class_exists('ISPAG_Wf_Answer') && !method_exists('ISPAG_Wf_Answer', 'wp_role')) $out[] = 'ispag-crm';
        if (class_exists('ISPAG_Tank_Pricing') && !method_exists('ISPAG_Tank_Pricing', 'has_external_role')) $out[] = 'ispag-tank-builder';
        return $out;
    }

    // ── Écran (en tête de la page « Rights ») ────────────────────────────────

    private static function back($args) {
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php?page=' . ISPAG_Capabilities::PAGE)));
        exit;
    }

    public static function handle_merge() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied', 'creation-reservoir'));
        check_admin_referer('ispag_role_merge');
        if (self::outdated_plugins()) self::back(['role_merge' => 'outdated']);
        $caps = null;
        if (!self::is_active()) {
            $caps = isset($_POST['merge_caps']) && is_array($_POST['merge_caps']) ? array_map('sanitize_text_field', wp_unslash($_POST['merge_caps'])) : [];
        }
        $n = self::run($caps);
        self::back($n === false ? ['role_merge' => 'failed'] : ['role_merge' => 'done', 'n' => $n]);
    }

    public static function handle_undo() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied', 'creation-reservoir'));
        check_admin_referer('ispag_role_merge_undo');
        self::back(['role_merge' => 'undone', 'n' => self::undo()]);
    }

    private static function form_open($action, $confirm) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'' . esc_js($confirm) . '\')">';
        wp_nonce_field($action);
        echo '<input type="hidden" name="action" value="' . esc_attr($action) . '">';
    }

    public static function render_panel() {
        $n        = absint($_GET['n'] ?? 0);
        $messages = [
            'done'     => ['success', $n . ' account(s) transferred to “Project manager”.'],
            'undone'   => ['success', 'Transfer undone: ' . $n . ' account(s) have their previous role again.'],
            'failed'   => ['error', 'The “Project manager” role could not be created. No account was changed.'],
            'outdated' => ['error', 'Update the other ISPAG plugins first. No account was changed.'],
        ];
        $m = $messages[sanitize_key($_GET['role_merge'] ?? '')] ?? null;
        if ($m) echo '<div class="notice notice-' . esc_attr($m[0]) . ' is-dismissible"><p>' . esc_html($m[1]) . '</p></div>';

        $left = count(self::remaining());
        if (self::is_active()) {
            $traced = count(self::traced());
            echo '<div class="notice notice-info inline"><p>Customer accounts now have the single role <strong>Project manager</strong> (<code>' . esc_html(self::ROLE) . '</code>). '
                . 'The previous role of ' . (int) $traced . ' account(s) is kept, so the transfer can be undone.</p>';
            echo '<p>' . count(self::traced_menus()) . ' menu item(s) limited to a previous role now target Project manager.</p>';
            $check = self::menus_to_check();
            if ($check) echo '<p><strong>Check these menu items:</strong> they were limited to the previous <code>client</code> role only, which customer accounts did not have: ' . esc_html(implode(', ', $check)) . '.</p>';
            self::render_scan();
            if ($left) {
                self::form_open('ispag_role_merge', 'Transfer the remaining accounts?');
                echo '<p>' . (int) $left . ' account(s) still have a previous role. <button type="submit" class="button">Transfer them</button></p></form>';
            }
            self::form_open('ispag_role_merge_undo', 'Give all transferred accounts their previous role again?');
            echo '<p><button type="submit" class="button">Undo the transfer</button></p></form></div>';
            return;
        }

        $caps = self::old_caps();
        if (!$caps && !$left) return;   // site sans ces rôles : rien à fusionner
        $counts   = (array) (count_users()['avail_roles'] ?? []);
        $registry = ISPAG_Capabilities::registry();
        $from     = get_role('customer') ? 'customer' : 'client';
        $outdated = self::outdated_plugins();
        echo '<div class="card" style="max-width:900px"><h2>Merge “customer” and “client” into one role: Project manager</h2>'
            . '<p>' . (int) ($counts['customer'] ?? 0) . ' account(s) <code>customer</code> and ' . (int) ($counts['client'] ?? 0)
            . ' account(s) <code>client</code> will move to the role <code>' . esc_html(self::ROLE) . '</code>. Their other roles (Engineer…) and individual rights are kept. The transfer can be undone here.</p>'
            . '<p>Tick the rights of the new role. The ticked ones are those customer accounts have today: leave them as they are and nothing changes for these accounts.</p>';
        self::form_open('ispag_role_merge', 'Transfer all these accounts to “Project manager”?');
        echo '<table class="widefat striped"><thead><tr><th>Right</th><th>customer today</th><th>client today</th><th>Project manager</th></tr></thead><tbody>';
        foreach ($caps as $cap => $has) {
            echo '<tr><td><strong>' . esc_html($registry[$cap][0] ?? $cap) . '</strong><br><code>' . esc_html($cap) . '</code></td>';
            foreach (self::OLD_ROLES as $slug) echo '<td>' . ($has[$slug] ? 'yes' : '—') . '</td>';
            echo '<td>' . ($cap === 'read' ? 'always' : '<input type="checkbox" name="merge_caps[]" value="' . esc_attr($cap) . '"' . checked($has[$from], true, false) . '>') . '</td></tr>';
        }
        echo '</tbody></table>';
        if (class_exists('WooCommerce')) {
            echo '<p><strong>WooCommerce is active:</strong> it gives the <code>customer</code> role to new shop accounts. They will be moved to Project manager automatically.</p>';
        }
        echo '<p>In Brevo, the ROLE field of these contacts will change to <code>' . esc_html(self::ROLE) . '</code> at the next synchronisation: adapt any list or segment based on it.</p>';
        if ($outdated) echo '<p><strong>Update first:</strong> ' . esc_html(implode(', ', $outdated)) . '.</p>';
        echo '<p><button type="submit" class="button button-primary"' . ($outdated ? ' disabled' : '') . '>Transfer the accounts</button></p></form></div>';
    }
}
