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
 * Les anciens rôles restent définis en base, sans compte : l'annulation en a besoin.
 */
class ISPAG_Role_Merge {

    const ROLE      = 'project_manager';
    const OLD_ROLES = ['customer', 'client'];
    const OPTION    = 'ispag_role_merge';            // ['active' => bool, 'at' => date, 'by' => id, 'default_role' => ancien rôle par défaut ou '']
    const META      = 'ispag_role_before_merge';     // ['roles' => anciens rôles, 'at' => date]

    public static function init() {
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
        $n = 0;
        foreach (self::remaining() as $uid) if (self::convert($uid)) $n++;
        return $n;
    }

    public static function undo() {
        $o = (array) get_option(self::OPTION, []);
        update_option(self::OPTION, ['active' => false] + $o);   // d'abord : le filet ne doit plus convertir
        if (!empty($o['default_role']) && get_option('default_role') === self::ROLE) update_option('default_role', $o['default_role']);
        if (function_exists('set_time_limit')) @set_time_limit(300);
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
