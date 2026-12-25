<?php
/**
 * Contrôle local : report automatique du prix revendeur, retrait de la validation, prix saisi par ISPAG gardé.
 * Sans WordPress (doublures, base SQLite en mémoire). Usage : php tests/reseller-price-report-check.php
 * Ne remplace pas un essai sur le vrai site.
 */
define('ABSPATH', __DIR__ . '/');
class JsonOut extends Exception { public $ok; public $data; function __construct($ok, $data) { parent::__construct(); $this->ok = $ok; $this->data = $data; } }
class WP_Error { private $c; private $m; function __construct($c, $m) { $this->c = $c; $this->m = $m; } function get_error_code() { return $this->c; } function get_error_message() { return $this->m; } }
function is_wp_error($x) { return $x instanceof WP_Error; }
function __($s, $d = '') { return $s; }
function absint($v) { return abs((int) $v); }
function check_ajax_referer() {}
function get_current_user_id() { return $GLOBALS['user']; }
function get_user_meta() { return 0; }
function current_user_can($cap) { return $GLOBALS['user'] === 1 || $cap === 'generate_tank'; }
function wp_send_json_error($d, $c = 200) { throw new JsonOut(false, $d); }
function wp_send_json_success($d) { throw new JsonOut(true, $d); }
function apply_filters($tag, $v, ...$a) {
    if ($tag === 'ispag_user_is_reseller') return $a[0] === 7;
    if ($tag === 'ispag_get_project_discount') return 50;
    return $v;
}
$options = ['wpcb_sales_coef' => 2.8, 'wpcb_currency' => 'CHF', 'ispag_reseller_price_column' => '2'];
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }

class DB {
    public $prefix = 'wp_'; public $last_error = ''; private $pdo;
    function __construct() {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->exec("CREATE TABLE wp_achats_details_commande (Id INTEGER PRIMARY KEY, hubspot_deal_id INT, Qty INT DEFAULT 1, Type INT DEFAULT 1, IdArticleMaster INT DEFAULT 0, sales_price REAL DEFAULT 0, discount REAL DEFAULT 0, is_manual_price INT DEFAULT 0, created_by INT, reseller_price_status INT DEFAULT 0, reseller_price_reported REAL);
            CREATE TABLE wp_achats_liste_commande (hubspot_deal_id INT, isQotation INT, AssociatedCompanyID INT, sales_coef REAL);
            CREATE TABLE wp_ispag_companies_meta (meta_id INT, company_id INT, meta_key TEXT, meta_value TEXT);
            INSERT INTO wp_achats_liste_commande VALUES (100, 1, 5, 2.8), (200, 0, 5, 2.8), (300, 1, 9, 2.8)");
    }
    function prepare($q, ...$a) { foreach ($a as $v) $q = preg_replace('/%[ds]/', is_int($v) ? $v : $this->pdo->quote((string) $v), $q, 1); return $q; }
    function get_results($q) { return $this->pdo->query($q)->fetchAll(PDO::FETCH_OBJ); }
    function get_row($q) { return $this->get_results($q)[0] ?? null; }
    function get_var($q) { $v = $this->pdo->query($q)->fetchColumn(); return $v === false ? null : $v; }
    function update($t, $d, $w) {
        $st = $this->pdo->prepare("UPDATE $t SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($d))) . ' WHERE Id=?');
        $st->execute(array_merge(array_values($d), [$w['Id']])); return $st->rowCount();
    }
    function add(array $d) {
        $this->pdo->prepare('INSERT INTO wp_achats_details_commande (' . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')')->execute(array_values($d));
        return (int) $this->pdo->lastInsertId();
    }
}
$wpdb = new DB();
class ISPAG_Change_Notifier { static function is_ispag_member($id) { return $id === 1; } }
class ISPAG_Projet_Repository { static function is_user_project_owner($deal, $u) { return in_array($deal, [100, 200], true); } }
class ISPAG_Tank_Pricing { static function purchase_net_for_article($id) { if ($GLOBALS['net'] === 'boom') throw new Error('boom'); return ['net' => $GLOBALS['net'], 'supplier_id' => 3, 'volume' => 3000, 'incomplete' => 0]; } }
class ISPAG_Full_Cost_Pricing { static function customs_rate() { return 0; } static function transport_supplier_ids() { return []; } static function coef() { return 2; } static function min_margin() { return 0; } }
class ISPAG_Article_Pricing { static function forget_last_total() {} function calculate_total_sales_price($id) { return 100; } }
require dirname(__DIR__) . '/classes/class-ispag-reseller-pricing.php';

$fail = 0;
function check($label, $got, $want) { global $fail; $ok = $got == $want; if (!$ok) $fail++; echo ($ok ? 'OK    ' : 'ÉCHEC ') . $label . ($ok ? '' : ' : ' . json_encode($got) . ' au lieu de ' . json_encode($want)) . "\n"; }
function line($id) { global $wpdb; $r = $wpdb->get_row("SELECT * FROM wp_achats_details_commande WHERE Id = $id"); return [(float) $r->sales_price, (int) $r->is_manual_price, (float) $r->discount, (int) $r->reseller_price_status]; }
function call($fn, $post) { $_POST = $post; try { ISPAG_Reseller_Pricing::$fn(); } catch (JsonOut $e) { return $e; } }
function saved($id, $what = 'tank') { ISPAG_Reseller_Pricing::on_article_modified($id, $what); }

$user = 7; $net = 1000.0;
$id = $wpdb->add(['hubspot_deal_id' => 100, 'created_by' => 7]);
saved($id);
check('premier enregistrement : prix, rabais du projet, à valider', line($id), [2000, 1, 50, 1]);
check('revendeur : validation refusée', call('ajax_validate', ['article_id' => $id, 'price' => 2000])->ok, false);
$user = 1;
check('ISPAG : prix affiché dépassé refusé', call('ajax_validate', ['article_id' => $id, 'price' => 1900])->ok, false);
check('ISPAG : validation', call('ajax_validate', ['article_id' => $id, 'price' => 2000])->ok, true);
saved($id);
check('modification par ISPAG : validation gardée', line($id), [2000, 1, 50, 2]);
$user = 7;
check('ouverture seule : validation gardée', [call('ajax_price', ['article_id' => $id])->data['status'], line($id)[3]], [2, 2]);
$net = 1500.0; saved($id, 'fittings');
check('modification du revendeur : nouveau prix, à revalider', line($id), [3000, 1, 50, 1]);
$wpdb->update('wp_achats_details_commande', ['reseller_price_status' => 2], ['Id' => $id]);
saved($id, 'updated');
check('modification sans effet sur le prix : à revalider aussi', line($id), [3000, 1, 50, 1]);

$sub = $wpdb->add(['hubspot_deal_id' => 100, 'IdArticleMaster' => $id, 'Type' => 4]);
saved($sub, 'created');
check('sous-article ajouté : prix du réservoir recalculé', line($id), [3100, 1, 50, 1]);

$wpdb->update('wp_achats_details_commande', ['sales_price' => 2800, 'discount' => 45, 'reseller_price_status' => 2], ['Id' => $id]);
$net = 1700.0; saved($id); saved($id);
check('prix saisi par ISPAG : gardé (deux modifications), à revalider', line($id), [2800, 1, 45, 1]);
$d = call('ajax_price', ['article_id' => $id])->data;
check('cadre : prix d\'ISPAG, à valider', [$d['gross'], $d['net'], $d['status']], [2800, 1540, 1]);
check('cadre : rien d\'autre que le prix', array_keys($d), ['gross', 'discount', 'net', 'currency', 'status']);

$b = $wpdb->add(['hubspot_deal_id' => 100, 'created_by' => 7]);
saved($b); $net = 0.0; saved($b);
check('plus de prix calculable : ancien prix retiré', line($b), [0, 1, 50, 1]);
check('cadre : message, pas de prix', call('ajax_price', ['article_id' => $b])->ok, false);
$user = 1; check('prix à 0 : validation refusée', call('ajax_validate', ['article_id' => $b, 'price' => 0])->ok, false);
$user = 7; $net = 1000.0; saved($b);
check('prix de nouveau calculable', line($b), [2000, 1, 50, 1]);
$wpdb->update('wp_achats_details_commande', ['reseller_price_status' => 2], ['Id' => $b]);
$net = 'boom'; saved($b);
check('erreur du calcul : l\'enregistrement continue, validation retirée', line($b), [2000, 1, 50, 1]);
$net = 1000.0;

$old = $wpdb->add(['hubspot_deal_id' => 100, 'created_by' => 7]);
check('ancien réservoir du revendeur : inscrit à l\'ouverture', [call('ajax_price', ['article_id' => $old])->data['net'], line($old)], [1000, [2000, 1, 50, 1]]);
$isp = $wpdb->add(['hubspot_deal_id' => 100, 'created_by' => 1]);
check('réservoir d\'ISPAG ouvert : rien n\'est écrit', [call('ajax_price', ['article_id' => $isp])->data['net'], line($isp)], [1000, [0, 0, 0, 0]]);
$legacy = $wpdb->add(['hubspot_deal_id' => 100, 'created_by' => 7, 'sales_price' => 1800, 'is_manual_price' => 1, 'discount' => 50, 'reseller_price_status' => 2]);
saved($legacy);
check('prix reporté avec l\'ancien bouton puis validé : recalculé', line($legacy), [2000, 1, 50, 1]);
foreach ([200 => 'commande', 300 => 'projet d\'un autre'] as $deal => $label) {
    $x = $wpdb->add(['hubspot_deal_id' => $deal, 'created_by' => 7, 'sales_price' => 999, 'is_manual_price' => 1, 'reseller_price_status' => 2]);
    saved($x); check("$label : rien ne change", line($x), [999, 1, 0, 2]);
}
$user = 8; $x = $wpdb->add(['hubspot_deal_id' => 100, 'created_by' => 8]); saved($x);
check('autre compte externe : rien n\'est inscrit', line($x), [0, 0, 0, 0]);
echo $fail ? "$fail échec(s)\n" : "Tout est bon.\n";
exit($fail ? 1 : 0);
