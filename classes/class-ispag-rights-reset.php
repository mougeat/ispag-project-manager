<?php
defined('ABSPATH') || exit;

/**
 * Remise à zéro des droits individuels (demande de Cyril, 24.12.2026) : la personne n'a plus que les droits de son rôle.
 *
 *  - Écran « ISPAG Rights → Reset individual rights » : comptes concernés, ce que chacun perd, puis confirmation. Une seule personne avec &user=<ID>
 *    (lien dans sa fiche).
 *  - Seulement les droits du registre ISPAG : les rôles et les autres droits WordPress ne sont jamais touchés. Administrateurs exclus.
 *  - Un droit refusé à la personne (valeur « false », posée par une autre extension) est aussi retiré : elle retrouve celui de son rôle.
 *  - Les droits retirés sont notés (usermeta) : la remise à zéro s'annule depuis le même écran.
 */
class ISPAG_Rights_Reset {

    const VIEW   = 'reset';
    const ACTION = 'ispag_rights_reset';
    const UNDO   = 'ispag_rights_reset_undo';
    const META   = 'ispag_rights_before_reset';   // ['caps' => [droit => bool], 'at' => date, 'by' => ID]

    public static function init() {
        add_action('admin_post_' . self::ACTION, [self::class, 'handle_reset']);
        add_action('admin_post_' . self::UNDO, [self::class, 'handle_undo']);
    }

    public static function url($user_id = 0) {
        $args = ['page' => ISPAG_Capabilities::PAGE, 'view' => self::VIEW];
        if ($user_id) $args['user'] = (int) $user_id;
        return add_query_arg($args, admin_url('admin.php'));
    }

    // ── Traitement ───────────────────────────────────────────────────────────

    /** Droits ISPAG propres à la personne (true = donné, false = refusé), sans ceux de ses rôles. */
    public static function individual_caps($user) {
        return array_intersect_key((array) $user->caps, ISPAG_Capabilities::registry());
    }

    /** @return bool des droits ont été retirés */
    public static function reset_user($user_id) {
        $user = get_userdata((int) $user_id);
        if (!$user || in_array('administrator', (array) $user->roles, true)) return false;
        $caps = self::individual_caps($user);
        if (!$caps) return false;
        // La trace d'abord : si la suite échoue, les droits sont déjà notés
        update_user_meta($user->ID, self::META, ['caps' => $caps, 'at' => current_time('mysql'), 'by' => get_current_user_id()]);
        foreach (array_keys($caps) as $cap) $user->remove_cap($cap);
        return true;
    }

    /** Rend les droits notés. Un droit individuel réglé depuis la remise à zéro n'est pas écrasé. */
    public static function undo_user($user_id) {
        $user = get_userdata((int) $user_id);
        $before = $user ? get_user_meta($user->ID, self::META, true) : null;
        if (!is_array($before) || empty($before['caps'])) return false;
        foreach (array_intersect_key((array) $before['caps'], ISPAG_Capabilities::registry()) as $cap => $grant) {
            if (!isset($user->caps[$cap])) $user->add_cap($cap, (bool) $grant);
        }
        delete_user_meta($user->ID, self::META);
        return true;
    }

    private static function handle($action, $method, $done) {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Access denied', 'creation-reservoir'));
        check_admin_referer($action);
        $ids = isset($_POST['users']) && is_array($_POST['users']) ? array_unique(array_filter(array_map('absint', $_POST['users']))) : [];
        $n = 0;
        foreach ($ids as $id) if (self::$method($id)) $n++;
        wp_safe_redirect(add_query_arg([$done => $n], self::url()));
        exit;
    }

    public static function handle_reset() { self::handle(self::ACTION, 'reset_user', 'reset_done'); }
    public static function handle_undo()  { self::handle(self::UNDO, 'undo_user', 'undo_done'); }

    // ── Écran ────────────────────────────────────────────────────────────────

    /** Libellés d'une liste de droits. */
    private static function labels(array $caps) {
        if (!$caps) return '—';
        $registry = ISPAG_Capabilities::registry();
        return implode('<br>', array_map(function ($cap) use ($registry) {
            return esc_html($registry[$cap][0] ?? $cap) . ' <code>' . esc_html($cap) . '</code>';
        }, $caps));
    }

    private static function form_open($action, $confirm) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="if(!this.querySelector(\'input[name=&quot;users[]&quot;]:checked\')){alert(\'Tick at least one person.\');return false;}return confirm(\'' . esc_js($confirm) . '\')">';
        wp_nonce_field($action);
        echo '<input type="hidden" name="action" value="' . esc_attr($action) . '">';
    }

    private static function person($id, $name) {
        return '<a href="' . esc_url(admin_url('user-edit.php?user_id=' . (int) $id . '#ispag-individual-rights')) . '">' . esc_html($name !== '' ? $name : '#' . $id) . '</a>';
    }

    public static function render() {
        $only = absint($_GET['user'] ?? 0);
        echo '<div class="wrap"><h1>Reset individual rights</h1>';
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=' . ISPAG_Capabilities::PAGE)) . '">&larr; ISPAG Rights</a>'
            . ($only ? ' &nbsp; <a href="' . esc_url(self::url()) . '">Show everyone</a>' : '') . '</p>';
        if (isset($_GET['reset_done'])) echo '<div class="notice notice-success is-dismissible"><p>' . absint($_GET['reset_done']) . ' person(s) reset: they now have only the rights of their role.</p></div>';
        if (isset($_GET['undo_done']))  echo '<div class="notice notice-success is-dismissible"><p>' . absint($_GET['undo_done']) . ' person(s) have their individual rights again.</p></div>';

        echo '<p>The ticked people keep only the ISPAG rights of their role. Their role and their other WordPress rights do not change. Administrators are not listed. You can undo a reset below.</p>';

        $accounts = ISPAG_Capabilities::individual_accounts();
        if ($only) $accounts = array_intersect_key($accounts, [$only => 1]);
        if (!$accounts) {
            echo '<p><strong>' . ($only ? 'This person has' : 'Nobody has') . ' no individual ISPAG right to reset.</strong></p>';
        } else {
            $names = wp_roles()->role_names;
            self::form_open(self::ACTION, 'Remove the individual rights of the ticked people?');
            echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:30px"><input type="checkbox" aria-label="Select all" onclick="var c=this.checked;this.closest(\'table\').querySelectorAll(\'tbody input[type=checkbox]\').forEach(function(b){b.checked=c;})"></th>'
                . '<th>Person</th><th>Role</th><th>Rights this person will lose</th><th>No change (the role gives them too)</th><th>Refused today, will follow the role again</th></tr></thead><tbody>';
            foreach ($accounts as $id => $a) {
                $user = get_userdata($id);
                if (!$user) continue;
                $lose = $same = $refused = [];
                foreach ($a['caps'] as $cap => $grant) {
                    if (!$grant) $refused[] = $cap;
                    elseif (ISPAG_Capabilities::role_grants($user, $cap)) $same[] = $cap;
                    else $lose[] = $cap;
                }
                $roles = array_map(function ($r) use ($names) { return $names[$r] ?? $r; }, (array) $user->roles);
                echo '<tr><td><input type="checkbox" name="users[]" value="' . (int) $id . '"' . checked($only, $id, false) . ' aria-label="' . esc_attr($a['name']) . '"></td>'
                    . '<td>' . self::person($id, $a['name']) . '</td><td>' . ($roles ? esc_html(implode(', ', $roles)) : '<strong style="color:#b91c1c">No role: will have no ISPAG right</strong>') . '</td>'
                    . '<td>' . self::labels($lose) . '</td><td>' . self::labels($same) . '</td><td>' . self::labels($refused) . '</td></tr>';
            }
            echo '</tbody></table>';
            submit_button('Reset the ticked people');
            echo '</form>';
        }
        self::render_undo($only);
        echo '</div>';
    }

    private static function render_undo($only) {
        $args  = ['meta_key' => self::META, 'meta_compare' => 'EXISTS', 'orderby' => 'display_name'];
        if ($only) $args['include'] = [$only];
        $users = get_users($args);
        if (!$users) return;
        echo '<h2>Resets that can be undone</h2>';
        self::form_open(self::UNDO, 'Give the ticked people their individual rights again?');
        echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:30px"></th><th>Person</th><th>Reset on</th><th>Individual rights before the reset</th></tr></thead><tbody>';
        foreach ($users as $user) {
            $before = (array) get_user_meta($user->ID, self::META, true);
            echo '<tr><td><input type="checkbox" name="users[]" value="' . (int) $user->ID . '" aria-label="' . esc_attr($user->display_name) . '"></td><td>' . self::person($user->ID, $user->display_name) . '</td>'
                . '<td>' . esc_html((string) ($before['at'] ?? '')) . '</td><td>' . self::labels(array_keys((array) ($before['caps'] ?? []))) . '</td></tr>';
        }
        echo '</tbody></table>';
        submit_button('Undo for the ticked people', 'secondary');
        echo '</form>';
    }
}
