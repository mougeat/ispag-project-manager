<?php
defined('ABSPATH') || exit;

/**
 * Création du schéma de base de données de ISPAG Project Manager.
 *
 * - À l'activation du plugin : install() est appelé (register_activation_hook).
 * - À chaque chargement : maybe_install() compare la version du schéma stockée en option
 *   à DB_VERSION et relance install() si elle diffère. Un plugin mis à jour par FTP
 *   (donc sans réactivation) crée ses tables manquantes dès la prochaine requête.
 *
 * Toutes les requêtes sont des CREATE TABLE IF NOT EXISTS (voir install/schema.php) :
 * sur un site existant, aucune table ni donnée n'est modifiée.
 *
 * Pour faire évoluer le schéma plus tard : ajouter la nouvelle table à schema.php, ou une
 * migration ALTER dans migrate(), puis incrémenter DB_VERSION.
 */
class ISPAG_Installer {

    const DB_VERSION = '1.2.20';
    const OPTION     = 'ispag_project_manager_db_version';

    /** Droits utilisés par ce plugin (voir grant_default_caps()). */
    const CAPS = ['manage_order', 'create_articles', 'display_sales_prices', 'read_orders', 'view_projects', 'real_all_orders', 'edit_supplier_order', 'generate_tank'];

    public static function init() {
        add_action('plugins_loaded', [self::class, 'maybe_install'], 5);
    }

    public static function maybe_install() {
        if (get_option(self::OPTION) !== self::DB_VERSION) {
            self::install();
        }
    }

    public static function install() {
        global $wpdb;

        $schema  = require dirname(__DIR__) . '/install/schema.php';
        $charset = $wpdb->get_charset_collate();
        $ok      = true;

        $suppress = $wpdb->suppress_errors(true);
        foreach ($schema as $name => $sql) {
            $sql = str_replace(['{prefix}', '{charset}'], [$wpdb->prefix, $charset], $sql);
            if ($wpdb->query($sql) === false) {
                $ok = false;
                error_log('[ISPAG Project Manager] Création de la table ' . $wpdb->prefix . $name . ' impossible : ' . $wpdb->last_error);
            }
        }
        if (class_exists('ISPAG_Settings')) {
            ISPAG_Settings::ensure_defaults();
        }
        if (!self::seed()) {
            $ok = false;
        }
        // E-mails d'étape (sans Brevo) : templates par défaut dans achats_template_mail (famille project_mail), sans toucher aux textes existants
        if (class_exists('ISPAG_Phase_Mail')) {
            ISPAG_Phase_Mail::ensure_defaults();
        }
        $wpdb->suppress_errors($suppress);

        self::grant_default_caps();
        self::ensure_doc_types();
        self::enable_id_plate_automation();
        self::ensure_linkedin_de_phase();

        // Documents déjà déposés sur des articles d'achat (notes de calcul, plans…) : rendus disponibles sur le projet, une seule fois
        if (!get_option('ispag_purchase_docs_shared_backfill_v2') && class_exists('ISPAG_Document_Manager')) {
            try {
                ISPAG_Document_Manager::backfill_shared_purchase_documents();
                update_option('ispag_purchase_docs_shared_backfill_v2', 1, false);
            } catch (Throwable $e) {
                error_log('[ISPAG Project Manager] backfill documents d\'achat : ' . $e->getMessage());
            }
        }

        // On ne mémorise la version que si tout est passé : sinon on réessaie à la requête suivante.
        if ($ok) {
            update_option(self::OPTION, self::DB_VERSION);
        }
        return $ok;
    }

    /**
     * Types de documents ajoutés après la mise en service : ajoutés sur les sites existants s'ils manquent (par leur slug), sans jamais
     * modifier un type déjà présent (le libellé, l'ordre et la restriction se règlent ensuite dans les tables de référence).
     */
    private static function ensure_doc_types() {
        global $wpdb;
        $table = $wpdb->prefix . 'achats_doc_types';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;
        $wanted = [
            ['slug' => 'welding_checklist', 'label' => 'Welding checklist', 'ajax_action' => '', 'badge_class' => '', 'sort_order' => 9, 'restricted' => 1, 'for_article_type' => 0],
        ];
        foreach ($wanted as $row) {
            if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$table}` WHERE slug = %s", $row['slug'])) === 0) {
                $wpdb->insert($table, $row);
            }
        }
    }

    /**
     * Valeurs initiales des tables de référence (install/seeds.php : ['table_sans_prefixe' => [ [colonne => valeur, …], … ]]).
     * Une table n'est remplie QUE si elle est vide : sur un site existant (production), rien n'est jamais ajouté ni modifié.
     */
    /** L'étape « Commander plaquette signalétique » (id_plate) devient automatique (règle dans ISPAG_Project_Phase_Automation). Une seule fois par version de base. */
    private static function enable_id_plate_automation() {
        global $wpdb;
        $t = $wpdb->prefix . 'achats_slug_phase';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return;
        $wpdb->query("UPDATE `{$t}` SET is_automatic = 1 WHERE SlugPhase = 'id_plate'");
        if (class_exists('ISPAG_Project_Phase_Catalog')) ISPAG_Project_Phase_Catalog::clear_cache();
    }

    /**
     * Étape « Post linkedin DE » (post_linkedin_de) : suivi des publications LinkedIn en allemand, séparé du français (post_linkedin).
     * Ajoutée sur les sites existants si elle manque, en copiant les réglages de l'étape « Post linkedin » (mêmes statuts, même visibilité),
     * mais sans fermer le projet. Une étape déjà présente n'est jamais modifiée.
     */
    private static function ensure_linkedin_de_phase() {
        global $wpdb;
        $t = $wpdb->prefix . 'achats_slug_phase';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return;
        if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$t}` WHERE SlugPhase = %s", 'post_linkedin_de')) > 0) return;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE SlugPhase = %s LIMIT 1", 'post_linkedin'), ARRAY_A);
        if (!$row) return;   // pas d'étape française de référence : rien n'est inventé
        unset($row['Id']);
        $row['SlugPhase']    = 'post_linkedin_de';
        $row['TitrePhase']   = 'Post linkedin DE';
        $row['Ordre']        = (int) $row['Ordre'] + 1;
        $row['CloseProject'] = 0;
        $row['Brevo_id']     = 0;
        if ($wpdb->insert($t, $row) === false) {
            error_log('[ISPAG Project Manager] Étape post_linkedin_de non créée : ' . $wpdb->last_error);
        }
        if (class_exists('ISPAG_Project_Phase_Catalog')) ISPAG_Project_Phase_Catalog::clear_cache();
    }

    private static function seed() {
        global $wpdb;
        $dir  = dirname(__DIR__) . '/install';
        $sets = [];
        if (is_readable($dir . '/seeds.php')) {
            $sets = (array) require $dir . '/seeds.php';
        }
        // Gros jeux de données : un fichier install/seeds/<table_sans_prefixe>.php par table
        foreach ((array) glob($dir . '/seeds/*.php') as $file) {
            $sets[basename($file, '.php')] = require $file;
        }
        $ok = true;
        foreach ($sets as $name => $rows) {
            $table = $wpdb->prefix . $name;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                continue;
            }
            if ((int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`") > 0) {
                continue;
            }
            foreach ($rows as $row) {
                if ($wpdb->insert($table, $row) === false) {
                    $ok = false;
                    error_log('[ISPAG Project Manager] Valeur initiale refusée dans ' . $table . ' : ' . $wpdb->last_error);
                }
            }
        }
        return $ok;
    }

    /**
     * Site neuf : ces droits n'existent nulle part, donc les pages affichent « accès restreint ».
     * On les donne au rôle administrateur, mais UNIQUEMENT s'il n'en a encore aucun : sur un site
     * existant (qui gère ses droits autrement, par un plugin de rôles par ex.), rien n'est touché.
     */
    private static function grant_default_caps() {
        // Droits et rôles ISPAG : registre central dans ISPAG Project Manager (page « ISPAG Rights »)
        if (class_exists('ISPAG_Capabilities')) {
            ISPAG_Capabilities::install();
        }
    }
}
