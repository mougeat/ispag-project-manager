<?php
defined('ABSPATH') || exit;

/**
 * Droits (capabilities) et rôles ISPAG.
 *
 *  - registry() : liste unique des droits utilisés par les plugins ISPAG et le thème (libellé, plugin, description).
 *  - roles()    : rôles utilisateurs ISPAG, créés à l'installation (ils servent aussi de « rôle » dans la fiche contact).
 *  - install()  : crée les rôles manquants et donne à l'administrateur les droits du registre (une seule fois par droit :
 *                 seuls les droits ajoutés depuis la dernière exécution sont accordés, un droit retiré à la main n'est pas redonné).
 *  - page « ISPAG Rights » : matrice droits × rôles modifiable, et diagnostic du compte connecté.
 *
 * L'attribution des droits aux rôles (hors administrateur) se fait dans cette page.
 */
class ISPAG_Capabilities {

    const REGISTRY_VERSION = 14;
    const OPT_MEMBER_SYNC  = 'ispag_member_rights_synced';
    const OPT_VERSION      = 'ispag_caps_registry_version';
    const PAGE             = 'ispag-rights';

    /** droit => [libellé, plugin, description, ajouté à la version, rôles qui le reçoivent à l'ajout (facultatif), droit(s) dont les rôles héritent à l'ajout (facultatif)] */
    public static function registry() {
        return [
            'manage_order'                              => ['Manage projects and orders', 'Project Manager', 'Create and edit projects, articles and prices; access to project actions.', 1],
            'create_articles'                           => ['Create articles', 'Project Manager', 'Add articles to a project or an offer. Without “Manage projects and orders”, only while it is still an offer. A customer, or anyone without the right to manage projects, purchases or tanks, then edits only the articles they created. Tanks also need “Design tanks” (fittings, coils). Roles and accounts that could already add articles receive it when it is added.', 14, [], ['manage_order', 'generate_tank']],
            'display_sales_prices'                      => ['See sales prices', 'Project Manager', 'Display sales prices, totals and margins. Does not control the prices marked “indicative” on the project page (see “Project page: see indicative tank prices”).', 1],
            'view_projects'                             => ['See projects and offers', 'Project Manager', 'Open the project and offer lists and the project page, limited to the user\'s own projects without the right below. Accounts that had “See own purchase orders” receive it when it is added.', 13, [], 'read_orders'],
            'real_all_orders'                           => ['See all projects', 'Project Manager', 'Project and offer lists show every project, not only the user\'s own. ISPAG staff only: no effect for an external account.', 1],
            'navigate_new_project_details_presentation' => ['New project view', 'Project Manager', 'Use the 3-column project details view and its links.', 1],
            'read_orders'                               => ['See own purchase orders', 'Purchasing', 'Purchases only: purchase orders assigned to the user. No longer opens projects and offers (see “See projects and offers”).', 1],
            'view_supplier_order'                        => ['See all purchase orders', 'Purchasing', 'Access to the purchase list and to purchase order details.', 1],
            'edit_supplier_order'                        => ['Edit purchase orders', 'Purchasing', 'Edit purchase orders, generate and send supplier documents.', 1],
            'generate_tank'                              => ['Design tanks', 'Tank Builder', 'Create and modify tank designs and drawings.', 1],
            'manage_site_welding_datas'                  => ['Manage on-site welding sheets', 'Tank Builder', 'Fill in and export the on-site welding data sheets.', 1],
            'view_tank_price'                            => ['Tank design window: see the calculated price', 'Tank Builder', 'Price calculated in the tank design / edit window. ISPAG staff only: no effect for a customer or an engineer. Does not control the project page.', 3, ['vente_ispag', 'membre_ispag', 'chiffreur']],
            'view_tank_list'                             => ['See tank list', 'Tank Builder', 'Page listing the tanks designed in the projects, with a detail page per tank (specifications and description). Prices only with the right below or the right to see sales prices.', 8, ['vente_ispag', 'membre_ispag', 'chiffreur']],
            'view_tank_gross_price'                      => ['Project page: see indicative tank prices', 'Tank Builder', 'For engineering offices: the tank and insulation prices before any discount, marked “indicative” on the project page (no totals, no margins), and also shown in the tank list and the tank detail page. Given person by person (user profile) or to a role.', 8],
            'display_beta'                               => ['See beta features', 'Tank Builder', 'Show features still in testing (e.g. 3D view).', 1],
            'edit_company'                               => ['Edit companies', 'CRM', 'Edit companies in the CRM (admin menu and company page).', 1],
            'add_company'                                => ['Add companies', 'CRM', 'Create companies from the CRM.', 1],
            'create_offer'                               => ['Create offers', 'Project Manager', 'Create offers and projects (creation pages).', 2, ['vente_ispag', 'achat_ispag', 'membre_ispag', 'chiffreur', 'ingenieur']],
            'view_company'                               => ['See companies', 'CRM', 'Company list and company detail pages. ISPAG staff only: an external account only sees the company of its own projects.', 2, ['vente_ispag', 'achat_ispag', 'membre_ispag', 'chiffreur']],
            'view_contact'                               => ['See contacts', 'CRM', 'Contact list and contact detail pages. ISPAG staff only: an external account only sees the contacts of its own projects.', 2, ['vente_ispag', 'achat_ispag', 'membre_ispag', 'chiffreur']],
            'add_contact'                                => ['Add contacts', 'CRM', 'Create contacts from the CRM.', 2, ['vente_ispag', 'achat_ispag', 'membre_ispag', 'chiffreur']],
            'manage_templates'                           => ['Manage templates', 'CRM', 'List and edit message / comment templates.', 2, ['vente_ispag', 'membre_ispag']],
            'view_standard_articles'                     => ['See standard articles', 'Project Manager', 'Standard article list and detail pages.', 2, ['vente_ispag', 'achat_ispag', 'membre_ispag', 'chiffreur', 'ingenieur', 'purchase']],
            'edit_standard_articles'                     => ['Edit standard articles', 'Project Manager', 'Modify and delete standard articles.', 2],
            'view_stock'                                 => ['See stock', 'Stock', 'Stock by location and movement log (page with [ispag_stock]).', 4, ['vente_ispag', 'achat_ispag', 'membre_ispag']],
            'manage_stock'                               => ['Manage stock', 'Stock', 'Enter stock movements: receipts, transfers between locations, deliveries to customers.', 4, ['achat_ispag', 'membre_ispag']],
            'view_stats'                                 => ['See statistics', 'Dashboard', 'ISPAG stats menu: supplier statistics, project follow-up and monthly report (amounts also need the right to see sales prices).', 5],
            'manage_suppliers'                           => ['Manage suppliers', 'CRM', 'Mark a company as supplier and edit the Supplier tab of its company page (purchasing information, contacts). Roles that could edit purchase orders receive it when it is added.', 6, [], 'edit_supplier_order'],
            'manage_supplier_payments'                   => ['Manage supplier payments', 'Purchasing', 'Enter the amount (proforma invoice) and the dates of the payments that suppliers require before delivery. Purchasing and sales can see them but not change them.', 7],
            'export_publishable_projects'                => ['Read publishable projects (API)', 'Project Manager', 'Read-only API returning an anonymised summary and the photos of the projects marked “Publishable” (for drafting posts). Grant it to a dedicated account only.', 9, [], null],
            'export_management_briefing'                 => ['Read the Monday management briefing (API)', 'Project Manager', 'Read-only API returning the weekly sales figures (offers written, orders, conversion rate) and the open offers to follow up, for the Monday briefing routine. Amounts included, no margins. Grant it to a dedicated API account (user profile), never to a role.', 9, [], null],
            'edit_stats'                                 => ['Edit statistics goals', 'Dashboard', 'Type the annual goals and the credit notes of the monthly report.', 5],
            'use_full_cost_pricing'                      => ['Choose the full-cost price', 'Project Manager', 'Switch project lines to the full-cost formula (purchase + customs + transport × coefficient): button under the comparison in the Project Dashboard and “Full-cost formula” box in the article window. Without it, sales can only compare.', 12],
        ];
    }

    /** slug => libellé (les slugs sont ceux utilisés dans la fiche contact et le code existant). */
    public static function roles() {
        $roles = [
            'vente_ispag'   => 'Sales ISPAG',
            'client'        => 'Project manager',   // slug « client » gardé ; libellé « Chef de projet » depuis le 19.12.2026 (voir relabel_roles)
            'membre_ispag'  => 'ISPAG Member',
            'achat_ispag'   => 'Purchasing ISPAG',
            'ingenieur'     => 'Engineer',
            'chiffreur'     => 'Estimator',
            'purchase'      => 'Buyer',
        ];
        // Après le transfert des comptes, « project_manager » prend la place de « client » et « customer »
        return ISPAG_Role_Merge::is_active() ? [ISPAG_Role_Merge::ROLE => 'Project manager'] + ISPAG_Role_Merge::without_retired($roles) : $roles;
    }

    /**
     * Libellés affichés des rôles, traduits dans la langue de l'utilisateur, à la place du nom enregistré en base
     * (le rôle « client » s'affiche « Chef de projet » sur la fiche contact, dans les listes et dans l'administration).
     * Le slug ne change pas : rien d'autre (droits, workflows, Brevo) n'est touché.
     */
    public static function display_labels() {
        $label = __('Project manager', 'creation-reservoir');
        return ['client' => $label, ISPAG_Role_Merge::ROLE => $label];
    }

    /** Applique les libellés ci-dessus aux rôles chargés (après le chargement des traductions). */
    public static function relabel_roles($wp_roles = null) {
        if (!did_action('init')) return;   // traductions pas encore chargées : on attend init
        $wp_roles = $wp_roles instanceof WP_Roles ? $wp_roles : wp_roles();
        foreach (self::display_labels() as $slug => $label) {
            if (!isset($wp_roles->roles[$slug])) continue;
            $wp_roles->roles[$slug]['name'] = $label;
            $wp_roles->role_names[$slug] = $label;
        }
    }

    public static function init() {
        add_filter('user_has_cap', [self::class, 'limit_external_caps'], 100, 4);
        add_action('init', [self::class, 'relabel_roles'], 1);
        add_action('wp_roles_init', [self::class, 'relabel_roles']);   // rôles rechargés plus tard (changement de site, de langue…)
        add_action('change_locale', function () { self::relabel_roles(); });
        add_action('init', [self::class, 'maybe_install'], 5);
        add_action('admin_menu', [self::class, 'menu'], 20);
        add_action('admin_post_ispag_save_rights', [self::class, 'handle_save']);
        // Droits individuels : section dans la fiche utilisateur (en plus des droits de son rôle)
        add_action('show_user_profile', [self::class, 'render_user_rights']);
        add_action('edit_user_profile', [self::class, 'render_user_rights']);
        add_action('personal_options_update', [self::class, 'save_user_rights']);
        add_action('edit_user_profile_update', [self::class, 'save_user_rights']);
    }

    /**
     * Actions de gestion d'un projet (achats, demande d'achat, transformer en commande, répliquer, supprimer, facture, actions groupées) :
     * droit manage_order, sauf pour un compte purement externe. Est externe celui dont TOUS les rôles sont ceux d'EXTERNAL_ROLES :
     * un membre ISPAG (un autre rôle) garde ses boutons même s'il porte aussi un de ces rôles. Un administrateur les a toujours.
     */
    public static function can_manage_project_actions($user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        if (!$user_id) return false;
        if (user_can($user_id, 'manage_options')) return true;
        if (!user_can($user_id, 'manage_order')) return false;
        $u = get_userdata($user_id);
        $roles = $u ? (array) $u->roles : [];
        return !($roles && !array_diff($roles, self::EXTERNAL_ROLES));
    }

    /**
     * Rôles d'un client : « project_manager » (Chef de projet), qui remplace « customer » (comptes clients) et « client »
     * au transfert des comptes, voir ISPAG_Role_Merge.
     */
    const CUSTOMER_ROLES = ['client', 'customer', 'project_manager'];

    /** Rôles des comptes extérieurs à ISPAG, même quand on leur a donné manage_order. */
    const EXTERNAL_ROLES = ['ingenieur', 'client', 'customer', 'project_manager'];

    /**
     * Ces rôles font-ils du compte un externe ? Oui avec « ingenieur » ou « client ». Oui aussi avec « customer » ou « project_manager », sauf si
     * le compte porte un rôle ISPAG : un collaborateur qui a gardé ce rôle ne perd pas ses accès.
     */
    public static function has_external_role($roles) {
        $roles = (array) $roles;
        if (array_intersect(['ingenieur', 'client'], $roles)) return true;
        return array_intersect(['customer', 'project_manager'], $roles) && !array_intersect(self::INTERNAL_ROLES, $roles);
    }

    /** Rôles des collaborateurs ISPAG (l'administrateur en fait toujours partie). */
    const INTERNAL_ROLES = ['vente_ispag', 'achat_ispag', 'membre_ispag', 'ispag_commercial'];

    /**
     * Ce compte est-il un collaborateur ISPAG ? Selon ses rôles et non selon ses droits : un client, un ingénieur ou un chiffreur
     * à qui l'on a donné « manage_order » reste externe. Un compte externe ne change pas « Dossier suivi par » et ne supprime aucun document.
     */
    public static function is_ispag_user($user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        $u = $user_id ? get_userdata($user_id) : null;
        if (!$u) return false;
        return user_can($u, 'manage_options') || (bool) array_intersect(self::INTERNAL_ROLES, (array) $u->roles);
    }

    /** Droits sans effet pour un compte hors ISPAG, même cochés dans la page « Rights » ou dans sa fiche. */
    const INTERNAL_ONLY_CAPS = ['real_all_orders', 'view_contact', 'view_company', 'edit_company'];

    /** [ID du compte externe => [droit retiré => true]] : lu par can_see_project_card(). */
    private static $withheld_caps = [];

    /**
     * Décisions de Cyril (24.12.2026) : un compte hors ISPAG ne voit que ses projets et son nom, et n'ouvre ni les listes ni les fiches
     * contacts et entreprises. Les rôles sont lus directement : is_ispag_user() repasserait par ce filtre.
     */
    public static function limit_external_caps($allcaps, $caps, $args, $user) {
        if (!empty($allcaps['manage_options']) || array_intersect(self::INTERNAL_ROLES, (array) $user->roles)) return $allcaps;
        foreach (self::INTERNAL_ONLY_CAPS as $cap) {
            if (empty($allcaps[$cap])) continue;
            self::$withheld_caps[$user->ID][$cap] = true;
            unset($allcaps[$cap]);
        }
        return $allcaps;
    }

    /**
     * Cartes « Entreprise » (view_company) et « Contacts » (view_contact) de la fiche projet : un compte externe à qui le droit est donné
     * les garde sur ses propres projets, seuls projets qu'il peut ouvrir. Il n'accède pas aux fiches pour autant.
     */
    public static function can_see_project_card($cap) {
        return current_user_can($cap) || !empty(self::$withheld_caps[get_current_user_id()][$cap]);
    }

    /**
     * Condition SQL « ses projets » d'un compte (même règle que can_access_project) sur la table des projets, ex. own_projects_sql('p').
     */
    public static function own_projects_sql($alias, $user_id = 0) {
        global $wpdb;
        $user_id = (int) ($user_id ?: get_current_user_id());
        return $wpdb->prepare(
            "($alias.created_by = %d OR $alias.project_manager = %d OR FIND_IN_SET(%d, REPLACE(REPLACE(CONCAT_WS(',', $alias.AssociatedContactIDs, $alias.Abonne), ';', ','), ' ', '')) > 0)",
            $user_id, $user_id, $user_id
        );
    }

    /** Restriction à ajouter aux recherches de projets : « ses projets » pour un compte hors ISPAG, aucune pour un collaborateur. */
    public static function visible_projects_sql($alias) {
        return self::is_ispag_user() ? '1=1' : self::own_projects_sql($alias);
    }

    /**
     * Compte qui ne modifie que les articles qu'il a créés : le client (seuls rôles de CUSTOMER_ROLES), quels que soient ses autres droits,
     * et tout compte qui ne gère ni les projets, ni les achats, ni les réservoirs. Un administrateur n'est jamais limité.
     */
    public static function edits_own_articles_only($user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        $u = $user_id ? get_userdata($user_id) : null;
        if (!$u) return true;
        if (user_can($u, 'manage_options')) return false;
        $roles = (array) $u->roles;
        if ($roles && !array_diff($roles, self::CUSTOMER_ROLES)) return true;
        return !user_can($u, 'manage_order') && !user_can($u, 'edit_supplier_order') && !user_can($u, 'generate_tank');
    }

    /**
     * Ce compte peut-il modifier cet article de projet ? Pour un compte limité à ses articles : le droit create_articles, être l'auteur
     * (created_by), que ce soit une offre, et aucune demande d'achat faite, sauf réouverture accordée par ISPAG (voir ISPAG_Edit_Unlock).
     * Les articles d'avant le 24.12.2026 n'ont pas d'auteur connu. Pour les autres comptes, les règles propres à chaque action s'appliquent.
     */
    public static function can_edit_article($article_id, $user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        if (!self::edits_own_articles_only($user_id)) return true;
        return $user_id && ISPAG_Edit_Unlock::lock_reason($article_id, $user_id) === '';
    }

    /**
     * Prix de vente du catalogue (articles standard) : droit « See sales prices », ou contact d'un revendeur, qui voit les prix de vente
     * (décisions de Cyril du 12.12 et du 24.12.2026). Avoir accès au catalogue ou gérer les projets ne suffit pas.
     */
    public static function can_view_catalogue_prices() {
        return current_user_can('display_sales_prices') || (class_exists('ISPAG_Reseller_Pricing') && ISPAG_Reseller_Pricing::is_reseller());
    }

    /** Un des rôles de l'utilisateur accorde-t-il ce droit ? */
    public static function role_grants($user, $cap) {
        foreach ((array) $user->roles as $slug) {
            $role = get_role($slug);
            if ($role && $role->has_cap($cap)) return true;
        }
        return false;
    }

    /**
     * Comptes qui portent des droits ISPAG à titre individuel (fiche utilisateur), en plus de leur rôle : décocher le droit pour un rôle
     * ne le leur retire pas. Administrateurs exclus, ils ont tous les droits.
     * @return array ID utilisateur => ['name' => nom affiché, 'caps' => [droit => true (donné) | false (refusé)]], triés par nom
     */
    public static function individual_accounts() {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT u.ID, u.display_name, m.meta_value FROM {$wpdb->usermeta} m INNER JOIN {$wpdb->users} u ON u.ID = m.user_id WHERE m.meta_key = %s ORDER BY u.display_name, u.ID",
            $wpdb->get_blog_prefix() . 'capabilities'
        ));
        $registry = self::registry();
        $out = [];
        foreach ((array) $rows as $row) {
            $caps = maybe_unserialize($row->meta_value);
            if (!is_array($caps) || !empty($caps['administrator'])) continue;
            $caps = array_map('boolval', array_intersect_key($caps, $registry));
            if ($caps) $out[(int) $row->ID] = ['name' => (string) $row->display_name, 'caps' => $caps];
        }
        return $out;
    }

    /** Même liste, par droit donné : droit => [ID utilisateur => nom affiché]. */
    public static function individual_holders() {
        $out = [];
        foreach (self::individual_accounts() as $id => $account) {
            foreach (array_filter($account['caps']) as $cap => $grant) $out[$cap][$id] = $account['name'];
        }
        return $out;
    }

    /** Liste repliée, sous un droit de la page « Rights », des personnes qui l'ont à titre individuel (lien vers leur fiche). */
    private static function individual_holders_html(array $holders) {
        if (!$holders) return '';
        $links = [];
        foreach ($holders as $id => $name) {
            $links[] = '<a href="' . esc_url(admin_url('user-edit.php?user_id=' . (int) $id . '#ispag-individual-rights')) . '">' . esc_html($name !== '' ? $name : '#' . $id) . '</a>';
        }
        return '<details style="margin-top:4px"><summary style="cursor:pointer;color:#b45309"><strong>' . count($holders) . ' person(s) also have it individually</strong></summary>' . implode(', ', $links) . '</details>';
    }

    /** Section « Droits ISPAG individuels » de la fiche utilisateur : visible et modifiable par un administrateur seulement. */
    public static function render_user_rights($user) {
        if (!current_user_can('manage_options') || !($user instanceof WP_User) || in_array('administrator', (array) $user->roles, true)) {
            return;
        }
        $by_plugin = [];
        foreach (self::registry() as $cap => $def) $by_plugin[$def[1]][$cap] = $def;
        wp_nonce_field('ispag_user_rights_' . $user->ID, 'ispag_user_rights_nonce');
        echo '<h2 id="ispag-individual-rights">ISPAG individual rights</h2><p class="description">Rights granted to this person in addition to those of their role. A ticked and greyed right already comes from the role (change it in ISPAG Settings → Rights).</p>';
        if (ISPAG_Rights_Reset::individual_caps($user)) {
            echo '<p><a class="button" href="' . esc_url(ISPAG_Rights_Reset::url($user->ID)) . '">Reset to the rights of the role…</a> <span class="description">Shows what will be removed before you confirm.</span></p>';
        }
        echo '<table class="form-table" role="presentation"><tbody>';
        foreach ($by_plugin as $plugin => $caps) {
            echo '<tr><th scope="row">' . esc_html($plugin) . '</th><td>';
            foreach ($caps as $cap => $def) {
                $via_role   = self::role_grants($user, $cap);
                $individual = !empty($user->caps[$cap]);
                echo '<label style="display:block;margin-bottom:4px;"><input type="checkbox" name="ispag_user_caps[]" value="' . esc_attr($cap) . '"'
                    . checked($via_role || $individual, true, false) . disabled($via_role, true, false) . '> '
                    . esc_html($def[0]) . ($via_role ? ' <em>(role)</em>' : '') . ' <span class="description">— ' . esc_html($def[2]) . '</span></label>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }

    public static function save_user_rights($user_id) {
        if (!current_user_can('manage_options') || empty($_POST['ispag_user_rights_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ispag_user_rights_nonce'])), 'ispag_user_rights_' . (int) $user_id)) {
            return;
        }
        $user = get_userdata((int) $user_id);
        if (!$user || in_array('administrator', (array) $user->roles, true)) {
            return;
        }
        $posted = isset($_POST['ispag_user_caps']) && is_array($_POST['ispag_user_caps']) ? array_map('sanitize_key', wp_unslash($_POST['ispag_user_caps'])) : [];
        foreach (array_keys(self::registry()) as $cap) {
            if (self::role_grants($user, $cap)) continue; // vient du rôle : on n'y touche pas
            $has = !empty($user->caps[$cap]);
            if (in_array($cap, $posted, true)) {
                if (!$has) $user->add_cap($cap);
            } elseif ($has) {
                $user->remove_cap($cap);
            }
        }
    }

    /** Rattrapage : après une mise à jour du registre, sans attendre une réactivation des plugins. */
    public static function maybe_install() {
        if ((int) get_option(self::OPT_VERSION, 0) < self::REGISTRY_VERSION) {
            self::install();
        }
    }

    /** Rôles + droits de l'administrateur. Idempotent. */
    public static function install() {
        foreach (self::roles() as $slug => $label) {
            if (!get_role($slug)) {
                add_role($slug, $label, ['read' => true]);
            }
        }
        $done  = (int) get_option(self::OPT_VERSION, 0);
        $admin = get_role('administrator');
        if ($done < self::REGISTRY_VERSION) {
            foreach (self::registry() as $cap => $def) {
                if ($def[3] <= $done) continue; // droit déjà connu : jamais redonné
                if ($admin && !$admin->has_cap($cap)) {
                    $admin->add_cap($cap);
                }
                // Attribution initiale aux rôles prévus (une seule fois, modifiable ensuite dans la page « Rights »)
                foreach ((array) ($def[4] ?? []) as $slug) {
                    $role = get_role($slug);
                    if ($role && !$role->has_cap($cap)) {
                        $role->add_cap($cap);
                    }
                }
                // Droit qui en remplace un autre pour une partie de ses usages : les rôles qui avaient celui-là gardent leurs possibilités
                foreach ((array) ($def[5] ?? []) as $from) {
                    foreach (wp_roles()->role_objects as $role) {
                        if ($role->has_cap($from) && !$role->has_cap($cap)) {
                            $role->add_cap($cap);
                        }
                    }
                    self::inherit_individual_right($from, $cap);
                }
            }
            // Le compte connecté a été chargé avant ces ajouts : on relit ses droits pour qu'il ne soit pas refusé sur cette requête
            $current = wp_get_current_user();
            if ($current && $current->ID) $current->get_role_caps();
        }
        self::sync_member_role();
        update_option(self::OPT_VERSION, self::REGISTRY_VERSION);
    }

    /** Même reprise pour les droits donnés à une personne (fiche utilisateur), qui ne passent pas par un rôle. */
    private static function inherit_individual_right($from, $to) {
        global $wpdb;
        $users = get_users([
            'meta_query' => [['key' => $wpdb->get_blog_prefix() . 'capabilities', 'value' => '"' . $from . '"', 'compare' => 'LIKE']],
        ]);
        foreach ($users as $user) {
            if (!empty($user->caps[$from]) && !isset($user->caps[$to])) $user->add_cap($to);
        }
    }

    /**
     * « ISPAG Member » : mêmes droits que « Sales ISPAG », sauf « voir tous les projets » (real_all_orders) —
     * il ne voit que ses projets. Une seule fois ; ensuite la page « Rights » reprend la main (le droit real_all_orders
     * reste retiré tant qu'on ne le redonne pas à la main).
     */
    private static function sync_member_role() {
        if (get_option(self::OPT_MEMBER_SYNC)) return;
        $sales  = get_role('vente_ispag');
        $member = get_role('membre_ispag');
        if (!$sales || !$member) return;
        foreach ((array) $sales->capabilities as $cap => $grant) {
            if ($grant && $cap !== 'real_all_orders') $member->add_cap($cap);
        }
        $member->remove_cap('real_all_orders');
        update_option(self::OPT_MEMBER_SYNC, 1);
    }

    /** Rôles de l'équipe ISPAG qui ouvrent tout projet par son adresse (depuis un achat, un mail…), même sans « voir tous les projets ». */
    const STAFF_ROLES = ['vente_ispag', 'achat_ispag', 'ispag_commercial'];

    /**
     * Compte limité à « ses » projets : tout compte sans le droit « voir tous les projets », sauf l'administrateur et les rôles
     * ISPAG ci-dessus. Le membre ISPAG reste limité, même s'il porte aussi un de ces rôles.
     */
    public static function is_own_projects_only($user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        $u = $user_id ? get_userdata($user_id) : null;
        if (!$u || user_can($u, 'manage_options') || user_can($u, 'real_all_orders')) return false;
        $roles = (array) $u->roles;
        return in_array('membre_ispag', $roles, true) || !array_intersect(self::STAFF_ROLES, $roles);
    }

    /** Ce compte peut-il ouvrir ce projet / cette offre ? Les siens : créateur, chef de projet, contact associé ou abonné. */
    public static function can_access_project($deal_id, $user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        if (!self::is_own_projects_only($user_id)) return true;
        global $wpdb;
        $deal_id = (int) $deal_id;
        if (!$deal_id) return true;
        $table = $wpdb->prefix . 'achats_liste_commande';
        $row = $wpdb->get_row($wpdb->prepare("SELECT created_by, project_manager, AssociatedContactIDs, Abonne FROM $table WHERE hubspot_deal_id = %d LIMIT 1", $deal_id));
        if (!$row) return true; // projet inconnu : rien à protéger
        // « ingenieur_id » n'est pas comparé : c'est le numéro d'une entreprise (bureau d'ingénieurs), pas celui d'un compte
        if ((int) $row->created_by === $user_id || (int) $row->project_manager === $user_id) return true;
        // Contacts associés « 12,34 » et abonnés « ;12;34; »
        $linked = preg_split('/[\s;,]+/', $row->AssociatedContactIDs . ';' . $row->Abonne, -1, PREG_SPLIT_NO_EMPTY);
        return in_array((string) $user_id, $linked, true);
    }

    /** Même règle à partir d'un article de projet. */
    public static function can_access_project_article($article_id, $user_id = 0) {
        $user_id = (int) ($user_id ?: get_current_user_id());
        if (!self::is_own_projects_only($user_id)) return true;
        global $wpdb;
        $deal_id = (int) $wpdb->get_var($wpdb->prepare("SELECT hubspot_deal_id FROM {$wpdb->prefix}achats_details_commande WHERE Id = %d", (int) $article_id));
        return self::can_access_project($deal_id, $user_id);
    }

    /**
     * Rôles réglables dans la page « Rights » : ceux d'ISPAG, puis tout autre rôle du site qui porte déjà un droit ISPAG
     * (« ispag_commercial », « customer »…). Sans cela, un compte de ces rôles ouvre les projets mais ses droits ne se règlent nulle part.
     * @return array slug => libellé
     */
    public static function editable_roles() {
        // Les comptes clients d'abord : leur nom enregistré (« client ») se confondait avec le rôle de slug « client », affiché « Project manager »
        $out  = get_role('customer') && !ISPAG_Role_Merge::is_active() ? ['customer' => 'Customer'] + self::roles() : self::roles();
        $caps = array_keys(self::registry());
        foreach (wp_roles()->roles as $slug => $def) {
            if ($slug === 'administrator' || isset($out[$slug]) || in_array($slug, ISPAG_Role_Merge::retired_roles(), true)) continue;
            // « ispag_commercial » : toujours proposé, même si ses droits actuels sont donnés personne par personne
            if ($slug === 'ispag_commercial'
                || array_intersect($caps, array_keys(array_filter((array) ($def['capabilities'] ?? []))))) $out[$slug] = $def['name'] ?? $slug;
        }
        return $out;
    }

    // ── Page d'administration ────────────────────────────────────────────────

    public static function menu() {
        add_submenu_page(ISPAG_Settings::PAGE, 'ISPAG Rights', 'Rights', 'manage_options', self::PAGE, [self::class, 'render']);
    }

    public static function render() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'));
        }
        if (sanitize_key($_GET['view'] ?? '') === ISPAG_Rights_Reset::VIEW) {
            ISPAG_Rights_Reset::render();
            return;
        }
        $registry = self::registry();
        $columns  = ['administrator' => 'Administrator'] + self::editable_roles();
        $accounts = (array) (count_users()['avail_roles'] ?? []);
        $holders  = self::individual_holders();
        $user     = wp_get_current_user();
        $missing  = [];
        foreach ($registry as $cap => $def) {
            if (!user_can($user, $cap)) {
                $missing[] = $cap;
            }
        }

        echo '<div class="wrap"><h1>ISPAG Rights</h1>';
        if (isset($_GET['saved'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Rights saved.</p></div>';
        }
        echo '<div class="notice notice-info inline"><p><strong>Your account</strong> (' . esc_html($user->user_login) . ') — roles: <code>'
            . esc_html(implode(', ', (array) $user->roles)) . '</code>. ';
        echo $missing
            ? 'Missing rights: <code>' . esc_html(implode('</code>, <code>', $missing)) . '</code>.'
            : 'You have all ISPAG rights.';
        echo '</p></div>';

        ISPAG_Role_Merge::render_panel();
        echo '<p>Tick the rights each role must have. The Administrator column is locked so that you cannot lock yourself out. Unticking a right for a role does not remove it from people who have it individually: they are listed under the right, with a link to their profile. <a class="button button-small" href="' . esc_url(ISPAG_Rights_Reset::url()) . '">Reset individual rights…</a></p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('ispag_save_rights');
        echo '<input type="hidden" name="action" value="ispag_save_rights">';
        echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Right</th><th>Used by</th>';
        foreach ($columns as $slug => $label) {
            echo '<th style="text-align:center">' . ($slug === 'administrator' ? '' : '<input type="hidden" name="rights_roles[]" value="' . esc_attr($slug) . '">') . esc_html($label) . '<br><code style="font-weight:normal">' . esc_html($slug) . '</code><br><span class="description" style="font-weight:normal">'
                . (int) ($accounts[$slug] ?? 0) . ' account(s)</span></th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($registry as $cap => $def) {
            echo '<tr><td><strong>' . esc_html($def[0]) . '</strong><br><code>' . esc_html($cap) . '</code><br><span class="description">' . esc_html($def[2]) . '</span>' . self::individual_holders_html($holders[$cap] ?? []) . '</td>';
            echo '<td>' . esc_html($def[1]) . '</td>';
            foreach ($columns as $slug => $label) {
                $role = get_role($slug);
                $has  = $role && $role->has_cap($cap);
                if ($slug === 'administrator') {
                    echo '<td style="text-align:center"><input type="checkbox" checked disabled></td>';
                } else {
                    echo '<td style="text-align:center"><input type="checkbox" name="rights[' . esc_attr($slug) . '][' . esc_attr($cap) . ']" value="1"' . checked($has, true, false) . ($role ? '' : ' disabled') . '></td>';
                }
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
        submit_button('Save rights');
        echo '<p><button type="submit" name="ispag_repair_admin" value="1" class="button">Repair administrator rights</button> '
            . '<span class="description">Gives the Administrator role every right above (use it if an administrator sees “Restricted access”).</span></p>';
        echo '</form></div>';
    }

    public static function handle_save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied', 'creation-reservoir'));
        }
        check_admin_referer('ispag_save_rights');

        $registry = self::registry();
        if (!empty($_POST['ispag_repair_admin'])) {
            $admin = get_role('administrator');
            foreach (array_keys($registry) as $cap) {
                if ($admin && !$admin->has_cap($cap)) {
                    $admin->add_cap($cap);
                }
            }
        }

        $posted = isset($_POST['rights']) && is_array($_POST['rights']) ? wp_unslash($_POST['rights']) : [];
        // Seulement les rôles affichés dans la page envoyée : un rôle absent du formulaire garde ses droits
        $shown = isset($_POST['rights_roles']) && is_array($_POST['rights_roles']) ? array_map('sanitize_key', wp_unslash($_POST['rights_roles'])) : [];
        foreach (array_intersect(array_keys(self::editable_roles()), $shown) as $slug) {
            $role = get_role($slug);
            if (!$role) {
                continue;
            }
            foreach (array_keys($registry) as $cap) {
                $want = !empty($posted[$slug][$cap]);
                if ($want && !$role->has_cap($cap)) {
                    $role->add_cap($cap);
                } elseif (!$want && $role->has_cap($cap)) {
                    $role->remove_cap($cap);
                }
            }
        }
        wp_safe_redirect(add_query_arg('saved', 1, admin_url('admin.php?page=' . self::PAGE)));
        exit;
    }
}
