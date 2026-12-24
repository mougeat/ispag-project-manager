<?php
defined('ABSPATH') || exit;

/**
 * Résumé des livraisons : un seul message par personne, les matins ouvrables, et rien s'il n'y a rien à dire.
 *
 * Remplace trois alertes séparées (livraisons du jour, livraisons à venir ou en retard, intervention sans cuve livrée) qui ne partaient
 * jamais. Il va à la personne qui suit le dossier, sinon à celle qui a créé le projet, sinon à l'administrateur ; jamais aux clients.
 *  - chaque matin : interventions prévues sans cuve livrée, livraisons d'aujourd'hui au prochain jour ouvrable, cuves en retard depuis hier ;
 *  - le premier jour ouvrable de la semaine, en plus : toutes les cuves en retard et les cuves à livrer dans les 15 jours.
 */
class ISPAG_Delivery_Digest {

    const HOOK     = 'ispag_delivery_digest';
    const HOUR     = 7;                         // heure du site
    const TYPE     = 'delivery_digest';
    const OPT_LAST = 'ispag_delivery_digest_last';
    const AHEAD    = 15;                        // jours annoncés en début de semaine
    const MAX      = 10;                        // lignes par rubrique
    const OLD_HOOKS = ['ispag_check_daily_delivery', 'ispag_check_upcoming_deliveries', 'ispag_site_work_alerts'];

    public static function init() {
        add_action(self::HOOK, [__CLASS__, 'run']);
        if (wp_next_scheduled(self::HOOK)) return;
        foreach (self::OLD_HOOKS as $hook) wp_unschedule_hook($hook);
        $first = new DateTimeImmutable('today ' . sprintf('%02d:00', self::HOUR), wp_timezone());
        if ($first->getTimestamp() <= time()) $first = $first->modify('+1 day');
        wp_schedule_event($first->getTimestamp(), 'daily', self::HOOK);
    }

    /* ---------------------------------------------------------------- jours */

    private static function is_working_day($ymd) {
        // ISPAG CRM pas encore à jour : week-ends seulement
        return method_exists('ISPAG_Notifications_Manager', 'is_working_day')
            ? ISPAG_Notifications_Manager::is_working_day($ymd)
            : (int) date('N', strtotime($ymd)) < 6;
    }

    /** Jour ouvrable suivant ($step = 1) ou précédent ($step = -1). */
    private static function working_day($ymd, $step) {
        do { $ymd = self::shift($ymd, $step); } while (!self::is_working_day($ymd));
        return $ymd;
    }

    private static function shift($ymd, $days) {
        return date('Y-m-d', strtotime($ymd . ' ' . ($days < 0 ? '' : '+') . (int) $days . ' day'));
    }

    private static function midnight($ymd) {
        return (new DateTimeImmutable($ymd . ' 00:00:00', wp_timezone()))->getTimestamp();
    }

    /* ---------------------------------------------------------------- contenu */

    public static function run() {
        $today = wp_date('Y-m-d');
        if (!class_exists('ISPAG_Notifications_Manager') || !self::is_working_day($today) || get_option(self::OPT_LAST) === $today) return 0;
        update_option(self::OPT_LAST, $today, false);

        $digests = self::digests($today);
        foreach ($digests as $user_id => $sections) self::send((int) $user_id, $sections);
        return count($digests);
    }

    /** Rubriques par destinataire, de la plus urgente à la moins urgente. @return array user_id => [rubrique => lignes] */
    public static function digests($today) {
        $next = self::working_day($today, 1);
        $previous = self::working_day($today, -1);
        $new_week = date('o-W', strtotime($previous)) !== date('o-W', strtotime($today));

        $out = [];
        $add = function ($section, array $rows) use (&$out) {
            foreach ($rows as $r) $out[self::recipient($r)][$section][] = $r;
        };
        $add('site_work', self::site_work($today, self::working_day($next, 1)));
        $add('soon', self::deliveries($today, $next));
        $add('late', self::deliveries($new_week ? null : $previous, self::shift($today, -1), true));
        if ($new_week) $add('ahead', self::deliveries(self::shift($next, 1), self::shift($today, self::AHEAD), true));
        return $out;
    }

    /** La personne qui suit le dossier, sinon celle qui l'a créé, sinon l'administrateur. */
    private static function recipient($row) {
        foreach ([$row->project_manager, $row->created_by] as $id) {
            if ((int) $id && ISPAG_Change_Notifier::is_ispag_member((int) $id)) return (int) $id;
        }
        return 1;
    }

    /** Conditions communes : projets en cours, articles ni archivés ni variantes. */
    private static function from_sql() {
        global $wpdb;
        return "FROM {$wpdb->prefix}achats_details_commande d
             INNER JOIN {$wpdb->prefix}achats_liste_commande p ON p.hubspot_deal_id = d.hubspot_deal_id
             LEFT JOIN {$wpdb->prefix}achats_type_prestations t ON t.Id = d.Type
             WHERE d.archive = 0 AND d.is_variant = 0 AND p.project_status = 1 AND COALESCE(p.isQotation, 0) = 0";
    }

    /** Articles non livrés dont la date tombe entre ces deux jours compris ($from null = sans limite), une ligne par projet et par date. */
    private static function deliveries($from, $to, $tanks_only = false) {
        global $wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT d.Type, d.hubspot_deal_id, d.TimestampDateDeLivraisonFin AS ts, p.ObjetCommande AS project, p.project_manager, p.created_by,
                    t.type AS type_label, " . ISPAG_Reference_Tables::type_i18n_select('t') . ",
                    (SELECT MAX(LENGTH(TRIM(i.AdresseDeLivraison))) FROM {$wpdb->prefix}achats_info_commande i WHERE i.hubspot_deal_id = d.hubspot_deal_id AND i.purchase_order = 0) AS address
             " . self::from_sql() . " AND COALESCE(d.Livre, 0) = 0" . ($tanks_only ? ' AND d.Type = 1' : ' AND d.Type NOT IN (2, 3)') . "
               AND d.TimestampDateDeLivraisonFin >= %d AND d.TimestampDateDeLivraisonFin < %d
             ORDER BY d.TimestampDateDeLivraisonFin, p.ObjetCommande", $from ? self::midnight($from) : 1, self::midnight(self::shift($to, 1))
        ));
        $grouped = [];
        foreach ($rows as $r) {
            $key = $r->hubspot_deal_id . '|' . wp_date('Y-m-d', (int) $r->ts);
            if (!isset($grouped[$key])) $grouped[$key] = $r;
            $grouped[$key]->types[(int) $r->Type] = [$r->type_label, $r->type_i18n];
        }
        return array_values($grouped);
    }

    /**
     * Isolation (Type 2) et soudure (Type 3) prévues entre ces deux jours alors que la cuve n'est pas livrée : la cuve liée à la ligne,
     * sinon toutes les cuves du projet (une seule non livrée suffit).
     */
    private static function site_work($from, $to) {
        global $wpdb;
        $d = $wpdb->prefix . 'achats_details_commande';
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT d.Type, d.hubspot_deal_id, d.linked_tank, d.TimestampDateDeLivraison AS ts, p.ObjetCommande AS project, p.project_manager, p.created_by
             " . self::from_sql() . " AND d.Type IN (2, 3) AND COALESCE(d.Livre, 0) = 0
               AND d.TimestampDateDeLivraison >= %d AND d.TimestampDateDeLivraison < %d
             ORDER BY d.TimestampDateDeLivraison, p.ObjetCommande", self::midnight($from), self::midnight(self::shift($to, 1))
        ));
        $out = [];
        foreach ($rows as $r) {
            $pending = $wpdb->get_var((int) $r->linked_tank > 0
                ? $wpdb->prepare("SELECT COUNT(*) FROM {$d} WHERE Id = %d AND Type = 1 AND COALESCE(Livre, 0) = 0", (int) $r->linked_tank)
                : $wpdb->prepare("SELECT COUNT(*) FROM {$d} WHERE hubspot_deal_id = %d AND Type = 1 AND archive = 0 AND is_variant = 0 AND COALESCE(Livre, 0) = 0", (int) $r->hubspot_deal_id));
            if ($pending) $out[$r->hubspot_deal_id . '|' . $r->Type . '|' . $r->ts] = $r;
        }
        return array_values($out);
    }

    /* ---------------------------------------------------------------- message */

    private static function heading($section) {
        switch ($section) {
            case 'site_work': return __('Site work planned, tank not delivered', 'creation-reservoir');
            case 'soon':      return __('Deliveries today and next working day', 'creation-reservoir');
            case 'late':      return __('Late tanks, not marked as delivered', 'creation-reservoir');
            default:          return sprintf(__('Tanks to deliver within %d days', 'creation-reservoir'), self::AHEAD);
        }
    }

    private static function line($section, $r) {
        $project = wp_strip_all_tags(stripslashes((string) $r->project));
        $line = '- ' . wp_date('d.m.Y', (int) $r->ts) . ' ' . $project;
        if ($section === 'site_work') return $line . ' (' . ((int) $r->Type === 3 ? __('Welding', 'creation-reservoir') : __('Insulation', 'creation-reservoir')) . ')';
        if ($section === 'soon') {
            $types = array_filter(array_map(function ($t) { return ISPAG_Reference_Tables::localize((string) $t[0], $t[1]); }, $r->types));
            if ($types) $line .= ' (' . implode(', ', array_unique($types)) . ')';
        }
        if ($section !== 'late' && !(int) $r->address) $line .= ' ⚠️ ' . __('delivery address missing', 'creation-reservoir');
        return $line;
    }

    /** Texte rédigé dans la langue du destinataire. Un envoi en échec n'empêche pas les suivants. */
    private static function send($user_id, array $sections) {
        $switched = switch_to_user_locale($user_id);
        try {
            $blocks = [];
            $deals = [];
            foreach ($sections as $section => $rows) {
                $lines = [self::heading($section) . ' (' . count($rows) . ')'];
                foreach (array_slice($rows, 0, self::MAX) as $r) $lines[] = self::line($section, $r);
                if (count($rows) > self::MAX) $lines[] = sprintf(__('and %d more', 'creation-reservoir'), count($rows) - self::MAX);
                $blocks[] = implode("\n", $lines);
                foreach ($rows as $r) $deals[(int) $r->hubspot_deal_id] = true;
            }
            // ISPAG CRM pas encore à jour : type existant le plus proche
            $type = isset(ISPAG_Notifications_Manager::get_available_notification_types()[self::TYPE]) ? self::TYPE : 'deal_manager';
            ISPAG_Notifications_Manager::send(
                [$user_id], $type,
                isset($sections['site_work']) || isset($sections['late']) ? __('⚠️ Deliveries to check', 'creation-reservoir') : __('📦 Upcoming deliveries', 'creation-reservoir'),
                esc_html(implode("\n\n", $blocks)),
                count($deals) === 1 ? 'project-detail/' . key($deals) . '/' : 'planning-des-livraisons/'
            );
        } catch (\Throwable $e) {
            error_log('[ISPAG delivery digest] ' . $e->getMessage());
        }
        if ($switched) restore_previous_locale();
    }
}
