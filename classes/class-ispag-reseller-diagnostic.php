<?php
defined('ABSPATH') || exit;

/**
 * Diagnostic « prix revendeur » : dit pourquoi un contact voit (ou ne voit pas) ses prix revendeur.
 *
 * Ajouter ?ispag_diag=reseller à n'importe quelle page du site (une page projet de préférence) :
 *  - un contact connecté voit son propre diagnostic (ses entreprises, ses rôles : rien sur les autres) ;
 *  - un administrateur peut ajouter &as=<ID utilisateur> pour voir celui d'un autre contact.
 * Sur une page projet (/projectdetail/<deal>/ ou ?deal_id=), le projet et son premier réservoir sont aussi contrôlés ;
 * un administrateur y voit en plus le calcul du prix de chaque réservoir (fournisseurs essayés et raison d'un prix absent).
 * Les libellés sont techniques (noms de droits, de colonnes) : outil de dépannage, volontairement non traduit.
 */
class ISPAG_Reseller_Diagnostic {

    const PARAM = 'ispag_diag';

    public static function init() {
        add_action('wp_footer', [self::class, 'render'], 999);
    }

    private static function requested() {
        return isset($_GET[self::PARAM]) && sanitize_key(wp_unslash($_GET[self::PARAM])) === 'reseller';
    }

    /** Utilisateur examiné : soi-même, ou (administrateur seulement) celui de &as=. */
    private static function target_user() {
        $me = get_current_user_id();
        if (!empty($_GET['as']) && current_user_can('manage_options')) {
            $uid = absint($_GET['as']);
            if ($uid && get_userdata($uid)) return $uid;
        }
        return $me;
    }

    private static function deal_id() {
        if (!empty($_GET['deal_id'])) return absint($_GET['deal_id']);
        $path = (string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        return preg_match('~/(?:projectdetail|projektdetail|dettaglio-progetto)/(\d+)~i', $path, $m) ? (int) $m[1] : 0;
    }

    /** @return array [ [label, value, ok|null], … ] */
    public static function rows($user_id, $deal_id = 0) {
        global $wpdb;
        $rows = [];
        $add  = function ($label, $value, $ok = null) use (&$rows) { $rows[] = [$label, $value, $ok]; };
        $yes  = function ($b) { return $b ? 'yes' : 'no'; };

        $u = get_userdata($user_id);
        $add('User', $u ? $u->display_name . ' (#' . $user_id . ')' : '#' . $user_id);
        $add('Roles', $u ? implode(', ', (array) $u->roles) : '—');
        foreach (['manage_options', 'manage_order', 'create_articles', 'generate_tank', 'display_sales_prices', 'view_tank_gross_price'] as $cap) {
            // D'où vient le droit : du rôle (donc de tous ses comptes) ou de la fiche de cette personne
            $can = user_can($user_id, $cap);
            $src = !$can || !$u ? '' : (ISPAG_Capabilities::role_grants($u, $cap) ? ' (from the role)' : (!empty($u->caps[$cap]) ? ' (given to this person)' : ''));
            $add('Capability ' . $cap, $yes($can) . $src);
        }

        // Code déployé : commit GitHub installé par la mise à jour ISPAG (Outils → Updates ISPAG)
        foreach (['ispag-crm', 'ispag-project-manager', 'ispag-tank-builder'] as $slug) {
            $sha = (string) get_option('ispag_gh_sha_' . $slug, '');
            $add('Installed commit ' . $slug, $sha !== '' ? substr($sha, 0, 7) : '(unknown)');
        }
        $crm_ok = class_exists('ISPAG_Crm_Reseller');
        $add('ispag-crm: class ISPAG_Crm_Reseller loaded', $yes($crm_ok), $crm_ok);
        $add('ispag-crm: reading of all companies (PR #342)', $yes($crm_ok && method_exists('ISPAG_Crm_Reseller', 'companies_of_user')), $crm_ok && method_exists('ISPAG_Crm_Reseller', 'companies_of_user'));
        $add('Filter ispag_user_is_reseller registered', $yes(has_filter('ispag_user_is_reseller') !== false), has_filter('ispag_user_is_reseller') !== false);
        $tpl = @file_get_contents(plugin_dir_path(__FILE__) . 'templates/render-article-block.php');
        $add('project-manager: prices in article blocks (PR #684)', $yes($tpl !== false && strpos($tpl, '$reseller_view') !== false), $tpl !== false && strpos($tpl, '$reseller_view') !== false);
        $add('ispag-tank-builder: reseller block hook (PR #246)', $yes(class_exists('ISPAG_Tank_Pricing') && method_exists('ISPAG_Tank_Pricing', 'purchase_net_for_article')), class_exists('ISPAG_Tank_Pricing') && method_exists('ISPAG_Tank_Pricing', 'purchase_net_for_article'));

        // Entreprises du contact
        $raw = get_user_meta($user_id, 'ispag_company_id', false);
        $add('User meta ispag_company_id (raw)', $raw ? implode(' | ', array_map(function ($v) { return is_scalar($v) ? (string) $v : wp_json_encode($v); }, $raw)) : '(none)', $raw ? null : false);
        $companies = $crm_ok && method_exists('ISPAG_Crm_Reseller', 'companies_of_user') ? ISPAG_Crm_Reseller::companies_of_user($user_id) : [];
        $add('Companies read', $companies ? implode(', ', $companies) : '(none)', (bool) $companies);
        foreach ($companies as $cid) {
            $name   = class_exists('ISPAG_Crm_Company_Constants') ? (string) $wpdb->get_var($wpdb->prepare('SELECT company_name FROM ' . ISPAG_Crm_Company_Constants::TABLE_NAME . ' WHERE Id = %d', $cid)) : '';
            $metas  = class_exists('ISPAG_Crm_Company_Constants') ? $wpdb->get_col($wpdb->prepare('SELECT meta_value FROM ' . ISPAG_Crm_Company_Constants::TABLE_COMPANY_META . ' WHERE company_id = %d AND meta_key = %s ORDER BY meta_id DESC', $cid, 'ispag_is_reseller')) : [];
            $is     = $crm_ok && ISPAG_Crm_Reseller::is_reseller_company($cid);
            $add('Company #' . $cid . ' ' . ($name !== '' ? $name : '(not found)'), 'reseller: ' . $yes($is) . ' — meta ispag_is_reseller: ' . ($metas ? implode(', ', $metas) : '(none)'), $is ? true : null);
        }

        // Verdict
        $staff_crm = $crm_ok ? ISPAG_Crm_Reseller::is_ispag_staff($user_id) : null;
        $staff_pm  = class_exists('ISPAG_Reseller_Pricing') ? ISPAG_Reseller_Pricing::is_staff($user_id) : null;
        $add('Counted as ISPAG staff (never reseller)', 'crm: ' . ($staff_crm === null ? '?' : $yes($staff_crm)) . ' / project-manager: ' . ($staff_pm === null ? '?' : $yes($staff_pm)), !$staff_crm && !$staff_pm);
        $is_res = class_exists('ISPAG_Reseller_Pricing') && ISPAG_Reseller_Pricing::is_reseller($user_id);
        $add('=> Reseller (prices shown)', $yes($is_res), $is_res);

        // Projet
        if ($deal_id) {
            $deal = $wpdb->get_row($wpdb->prepare("SELECT isQotation, AssociatedCompanyID FROM {$wpdb->prefix}achats_liste_commande WHERE hubspot_deal_id = %d LIMIT 1", $deal_id));
            if (!$deal) {
                $add('Project ' . $deal_id, 'not found', false);
            } else {
                $add('Project ' . $deal_id . ' isQotation', (string) $deal->isQotation, (int) $deal->isQotation === 1);
                $add('Project company (AssociatedCompanyID)', (string) $deal->AssociatedCompanyID, in_array((int) $deal->AssociatedCompanyID, $companies, true) ? true : null);
                $tank = $wpdb->get_row($wpdb->prepare("SELECT Id, Type, IdArticleMaster, DemandeAchatOk FROM {$wpdb->prefix}achats_details_commande WHERE hubspot_deal_id = %d AND Type = 1 AND (IdArticleMaster IS NULL OR IdArticleMaster = 0) ORDER BY Id LIMIT 1", $deal_id));
                if ($tank) {
                    $add('First tank article', '#' . $tank->Id . ' — DemandeAchatOk: ' . ($tank->DemandeAchatOk ? (string) $tank->DemandeAchatOk : '0'), empty($tank->DemandeAchatOk) ? null : false);
                } else {
                    $add('First tank article', '(none)');
                }
                if (current_user_can('manage_options')) self::price_rows($deal_id, $add);
            }
        }

        $add('Locale / "Add product"', determine_locale() . ' / "' . __('Add product', 'creation-reservoir') . '"');
        return $rows;
    }

    /**
     * Calcul du prix de chaque réservoir du projet, fournisseur par fournisseur : dit pourquoi un prix revendeur ne se calcule pas.
     * Administrateur seulement (fournisseurs et prix d'achat).
     */
    private static function price_rows($deal_id, callable $add) {
        if (!class_exists('ISPAG_Tank_Pricing') || !method_exists('ISPAG_Tank_Pricing', 'purchase_attempts')) {
            $add('Price calculation detail', 'ispag-tank-builder is not up to date', false);
            return;
        }
        global $wpdb;
        // Fournisseurs attribués d'office aux réservoirs créés hors ISPAG (TML ; Diem pour l'acier hors revendeur)
        $names = [];
        foreach (ISPAG_Tank_Rules::suppliers() as $s) $names[(int) $s->Id] = $s->company_name;
        $tml  = ISPAG_Tank_Rules::reseller_fallback_supplier_id();
        $diem = method_exists('ISPAG_Tank_Rules', 'diem_supplier_id') ? ISPAG_Tank_Rules::diem_supplier_id() : 0;
        $add('Supplier TML', $names[$tml] ?? 'not found among the suppliers', $tml > 0);
        $add('Supplier Diem', $names[$diem] ?? 'not found among the suppliers', $diem > 0);
        // Matières ni acier ni inox : règles habituelles du type et du matériau
        $other = [];
        foreach ((array) $wpdb->get_results("SELECT Id, Value FROM {$wpdb->prefix}achats_tank_conception WHERE SelectType = 'material' ORDER BY Id") as $m) {
            if (method_exists('ISPAG_Tank_Rules', 'material_family') && ISPAG_Tank_Rules::material_family((int) $m->Id) === '') $other[] = $m->Value . ' (#' . $m->Id . ')';
        }
        $add('Materials neither steel nor stainless', $other ? implode(', ', $other) : '(none)');
        $ids = (array) $wpdb->get_col($wpdb->prepare("SELECT Id FROM {$wpdb->prefix}achats_details_commande WHERE hubspot_deal_id = %d AND Type = 1 AND (IdArticleMaster IS NULL OR IdArticleMaster = 0) ORDER BY Id LIMIT 20", $deal_id));
        foreach ($ids as $id) {
            $r = ISPAG_Tank_Pricing::purchase_attempts((int) $id);
            $add('Tank #' . $id, $r['tank'] !== '' ? $r['tank'] : '—');
            if ($r['error'] !== '') $add('Tank #' . $id . ' price', $r['error'], false);
            foreach ($r['attempts'] as $a) {
                $text = ($a['supplier'] !== '' ? $a['supplier'] : '#' . $a['supplier_id']) . ' (' . $a['source'] . '): '
                    . ($a['ok'] ? 'purchase net ' . number_format($a['net'], 2, '.', "'") : 'no price')
                    . ($a['errors'] ? ' — ' . implode(' | ', $a['errors']) : '');
                $add('Tank #' . $id . ' price', $text, $a['ok']);
            }
        }
    }

    public static function render() {
        if (!self::requested() || !is_user_logged_in()) return;
        $rows = self::rows(self::target_user(), self::deal_id());
        echo '<div id="ispag-reseller-diag" style="position:fixed;right:12px;bottom:12px;z-index:99999;max-width:560px;max-height:80vh;overflow:auto;background:#fff;border:2px solid #7c3aed;border-radius:8px;padding:12px;font:12px/1.4 monospace;box-shadow:0 4px 18px rgba(0,0,0,.2)">';
        echo '<strong>ISPAG reseller diagnostic</strong><table style="margin-top:6px;border-collapse:collapse;width:100%">';
        foreach ($rows as $r) {
            $color = $r[2] === true ? '#15803d' : ($r[2] === false ? '#b91c1c' : '#111');
            echo '<tr><td style="padding:2px 8px 2px 0;vertical-align:top;color:#555">' . esc_html($r[0]) . '</td><td style="padding:2px 0;color:' . $color . '">' . esc_html($r[1]) . '</td></tr>';
        }
        echo '</table></div>';
    }
}
