<?php
/**
 * Contrôle local : une offre transformée en projet prend la date du jour, la date de l'offre est gardée pour la règle de prix 2027.
 * Sans WordPress (doublures, base SQLite en mémoire). Usage : php tests/offer-conversion-date-check.php
 * Ne remplace pas un essai sur le vrai site.
 */
define('ABSPATH', __DIR__ . '/');
class JsonOut extends Exception { public $ok; function __construct($ok) { parent::__construct(); $this->ok = $ok; } }
function __($s, $d = '') { return $s; }
function add_action() {}
function add_filter() {}
function get_current_user_id() { return 1; }
function current_user_can() { return true; }
function current_time($f) { return date($f === 'mysql' ? 'Y-m-d H:i:s' : $f); }
function get_option($k, $d = false) { return $k === 'ispag_full_cost_rule_from' ? $GLOBALS['rule_from'] : $d; }
function apply_filters($tag, $v) { return $v; }
function wp_send_json_error() { throw new JsonOut(false); }
function wp_send_json_success() { throw new JsonOut(true); }

class DB {
    public $prefix = 'wp_'; public $last_error = ''; public $pdo;
    function __construct($meta_id) {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        $this->pdo->exec("CREATE TABLE wp_achats_liste_commande (hubspot_deal_id INT, isQotation INT, project_status INT, TimestampDateCommande INT, date_creation TEXT);
            CREATE TABLE wp_achats_details_commande (Id INT, hubspot_deal_id INT, IdArticleMaster INT, is_manual_price INT, is_variant INT, archive INT, Groupe TEXT, tri INT);
            CREATE TABLE wp_achats_suivi_phase_commande (id INT, hubspot_deal_id INT, slug_phase TEXT, status_id INT);
            CREATE TABLE wp_achats_project_meta (meta_id $meta_id, post_id INT, meta_key TEXT, meta_value TEXT);
            INSERT INTO wp_achats_liste_commande VALUES (100, 1, 3, 1000, '2026-03-04 10:00:00'), (200, 1, 3, 1000, '2026-03-04 10:00:00')");
    }
    function prepare($q, ...$a) { foreach ($a as $v) $q = preg_replace('/%[ds]/', is_int($v) ? $v : $this->pdo->quote((string) $v), $q, 1); return $q; }
    function get_col() { return []; }
    function get_results($q) { return $this->pdo->query($q)->fetchAll(PDO::FETCH_OBJ); }
    function get_var($q) {
        if (strpos($q, 'information_schema') !== false) return 'bigint';
        $v = $this->pdo->query($q)->fetchColumn(); return $v === false ? null : $v;
    }
    function update($t, $d, $w, $f = null) {
        if ($f && count($f) !== count($d)) throw new Exception('formats');
        $st = $this->pdo->prepare("UPDATE $t SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($d))) . ' WHERE ' . key($w) . '=?');
        $st->execute(array_merge(array_values($d), [current($w)])); return $st->rowCount();
    }
    function insert($t, $d) {
        $st = $this->pdo->prepare("INSERT INTO $t (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')');
        return $st->execute(array_values($d)) ? 1 : false;
    }
}
class ISPAG_Logger { static $errors = []; static function get_instance() { return new self(); } function __call($n, $a) { if ($n === 'log_error') self::$errors[] = $a[1]; } }
class ISPAG_Capabilities { static function can_manage_project_actions() { return true; } }
class ISPAG_Projet_Repository { static function get_is_qotation_by_deal_id($id) { global $wpdb; return (int) $wpdb->get_var("SELECT isQotation FROM wp_achats_liste_commande WHERE hubspot_deal_id = $id") === 1; } }
class ISPAG_Purchase_Request_Generator { static function pending_articles() { return []; } }
class ISPAG_Article_Pricing {}
class ISPAG_Article_Repository { function get_articles_by_deal() { return []; } function get_optimised_articles_by_deal() { return []; } }
class ISPAG_Project_Phase_Tracker { const SOURCE_AUTOMATIC = 'auto'; static function record_status_change() { return 1; } }

$dir = dirname(__DIR__) . '/classes/';
foreach (['publishable-projects', 'offer-conversion-check', 'full-cost-pricing', 'detail-page'] as $f) require_once $dir . "class-ispag-$f.php";
(new ReflectionProperty('ISPAG_Detail_Page', 'logger'))->setValue(null, new ISPAG_Logger());

$fail = 0;
function check($label, $ok) { global $fail; echo ($ok ? 'OK   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; }
function convert($id) { $_POST = ['id' => $id]; try { ISPAG_Detail_Page::convert_to_project(); } catch (JsonOut $e) { return $e->ok; } return null; }

$rule_from = date('Y-m-d');   // la règle entre en vigueur aujourd'hui
foreach (['INTEGER PRIMARY KEY' => 'table normale', 'INT NOT NULL' => 'table ancienne sans AUTO_INCREMENT'] as $meta_id => $name) {
    echo "-- $name\n";
    $wpdb = new DB($meta_id);
    check('transformation acceptée', convert(100) === true);
    $p = $wpdb->get_results('SELECT * FROM wp_achats_liste_commande WHERE hubspot_deal_id = 100')[0];
    check('devenu un projet', $p->isQotation === null && (int) $p->project_status === 1);
    check('date de création = aujourd\'hui', substr($p->date_creation, 0, 10) === date('Y-m-d'));
    check('date de commande = maintenant', abs($p->TimestampDateCommande - time()) < 5);
    check('date de l\'offre gardée', ISPAG_Offer_Conversion_Check::offer_date(100) === '2026-03-04 10:00:00');
    check('comparaison des prix gardée (offre d\'avant la règle)', ISPAG_Full_Cost_Pricing::project_before_rule(100));
    check('seconde transformation refusée', convert(100) === false);
    $o = $wpdb->get_results('SELECT * FROM wp_achats_liste_commande WHERE hubspot_deal_id = 200')[0];
    check('autre offre inchangée', $o->date_creation === '2026-03-04 10:00:00' && (int) $o->TimestampDateCommande === 1000);
    $wpdb->insert('wp_achats_liste_commande', ['hubspot_deal_id' => 300, 'date_creation' => date('Y-m-d H:i:s')]);
    check('projet créé aujourd\'hui : pas de comparaison', !ISPAG_Full_Cost_Pricing::project_before_rule(300));
}
check('aucune erreur au journal' . (ISPAG_Logger::$errors ? ' : ' . implode(' | ', ISPAG_Logger::$errors) : ''), !ISPAG_Logger::$errors);
exit($fail ? 1 : 0);
