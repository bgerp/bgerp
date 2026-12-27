<?php

/**
 * Миграции при различни стари данни. Изпълнява действителните методи без bootstrap и база.
 */
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
define('EF_DB_TABLE_PREFIX', 'firm_');
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function countR($items) { return count($items); }
function reportException($exception) { $GLOBALS['reported'][] = $exception->getMessage(); }
class core_exception_Expect extends ErrorException {}
function expect($condition, $message = 'Expectation failed') { if (!$condition) throw new ErrorException($message); }
function checkMigration($ok, $message)
{
    if (!$ok) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}
$checks = 0;
class Mode
{
    static $depth = 0;
    static function push($key, $value) { self::$depth++; }
    static function pop($key) { self::$depth--; }
}
class core_DateTime { const SECONDS_IN_MONTH = 2592000; }
class cls
{
    static $models = array();
    static function get($name) { return self::$models[$name]; }
}
class core_Packs
{
    static $config = array();
    static function getConfig($pack) { return (object) self::$config[$pack]; }
    static function getConfigKey($pack, $key) { return self::$config[$pack][$key] ?? null; }
    static function setConfig($pack, $values)
    {
        self::$config[$pack] = $values + (self::$config[$pack] ?? array());
        unset(core_ProtoSetup::$conf[$pack]);
        return true;
    }
}
class plg_Search { static function forceUpdateKeywords($mvc, $rec) {} }
class MigrationInvoices
{
    public $db, $rows = array(), $invoices = array(), $writes = 0, $ignore = null, $exists = true;
    function __construct($count)
    {
        $this->db = $this;
        for ($i = 1; $i <= $count; $i++) {
            $this->rows[] = (object) array('invoice_id' => $i, 'vod_number' => 100 + $i, 'vod_date' => '2026-01-15',
                'vod_issue_reason' => 'issue', 'vod_vat_reason' => 'vat');
            $this->invoices[$i] = (object) array('id' => $i);
        }
    }
    function tableExists($name) { return $this->exists && $name === 'firm_purchase_vops'; }
    function query($sql)
    {
        if (strpos($sql, 'COUNT(*)') !== false) return 'count';
        reset($this->rows);
        return 'rows';
    }
    function fetchObject($query)
    {
        if ($query === 'count') return (object) array('cnt' => count($this->rows));
        $row = current($this->rows);
        next($this->rows);
        return $row;
    }
    function fetch($id, $fields = '*', $cache = true)
    {
        if ($fields !== '*' && $cache) throw new RuntimeException('Stale read after write');
        return isset($this->invoices[$id]) ? clone $this->invoices[$id] : false;
    }
    function fetchField($where, $field, $cache = true)
    {
        if (is_int($where)) return $this->invoices[$where]->{$field} ?? null;
        if (preg_match('/^#vopNumber = (\d+)$/', $where, $matches)) {
            foreach ($this->invoices as $id => $invoice) {
                if (($invoice->vopNumber ?? null) == $matches[1]) return $id;
            }
        }
        return null;
    }
    function logErr($message, $id) {}
    function save_($record, $fields)
    {
        if ($record->id === $this->ignore) return false;
        $this->invoices[$record->id] = clone $record;
        $this->writes++;
        return $record->id;
    }
}
class core_Classes
{
    static function getIdByClassName($name) { return 73; }
    static function fetchField($condition, $field) { return $condition[1] === 'saft_HScode' ? 45 : null; }
}
class cond_type_Key { static function getClassId() { return 12; } }
class core_Cache { static function removeByType($type) {} }
class MigrationParams
{
    public $db, $dbTableName = 'firm_cat_params', $exists = true, $rows = array(), $saved = array();
    function __construct() { $this->db = $this; }
    function tableExists($table) { return $this->exists; }
    function getQuery() { reset($this->rows); return $this; }
    function where($condition) { checkMigration($condition[1] === 12, 'Only key drivers'); }
    function fetch()
    {
        $rec = current($this->rows);
        next($this->rows);
        return $rec;
    }
    function save($rec) { $this->saved[] = $rec->name; }
}

require dirname(__DIR__) . '/ProtoSetup.class.php';
require dirname(__DIR__, 2) . '/purchase/Setup.class.php';
require dirname(__DIR__, 2) . '/purchase/VopGenerator.class.php';
require dirname(__DIR__, 2) . '/drdata/Setup.class.php';
function invoicesForMigration($count, $manual = '', $date = '')
{
    core_ProtoSetup::$dbInit = 'update';
    core_ProtoSetup::$setupFailed = false;
    core_ProtoSetup::$conf = array();
    core_Packs::$config = array('purchase' => array('PURCHASE_VOP_LAST_MANUAL_NUMBER' => $manual, 'PURCHASE_VOP_START_DATE' => $date));
    return cls::$models['purchase_Invoices'] = new MigrationInvoices($count);
}
function runInvoiceMigration()
{
    $result = (new purchase_Setup())->callMigrate('moveVopsToInvoices2651', 'purchase');
    checkMigration(Mode::$depth === 0, 'Unbalanced migration mode');
    return $result;
}
foreach (array(-1, 0, 1, 9, 10, 11) as $count) {
    $invoices = invoicesForMigration($count);
    $invoices->exists = $count >= 0;
    $result = runInvoiceMigration();
    checkMigration($invoices->writes === ($count >= 10 ? $count : 0), 'Old protocol threshold');
    checkMigration((strpos($result, 'debug-warning') !== false) === ($count > 0 && $count < 10), 'Small non-empty registers need review');
    checkMigration(purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === ($count >= 10 ? 100 + $count : ''), 'Last manual number');
    checkMigration(purchase_Setup::get('VOP_START_DATE') === ($count >= 10 ? '2026-01-15' : ''), 'Start date');
    checkMigration(runInvoiceMigration() === '', 'Completed migrations must not repeat');
}
foreach (array(0, 200) as $manual) {
    invoicesForMigration(10, $manual, '2026-02-01');
    runInvoiceMigration();
    checkMigration(purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === $manual && purchase_Setup::get('VOP_START_DATE') === '2026-02-01', 'Preserve explicit configuration');
}
foreach (array('missing', 'occupied', 'different', 'write', 'invalid', 'all') as $case) {
    $invoices = invoicesForMigration(10);
    if ($case === 'missing') unset($invoices->invoices[10]);
    if ($case === 'occupied') $invoices->invoices[11] = (object) array('id' => 11, 'vopNumber' => 110);
    if ($case === 'different') $invoices->invoices[10]->vopNumber = 150;
    if ($case === 'write') $invoices->ignore = 10;
    if ($case === 'invalid') $invoices->rows[9]->invoice_id = 0;
    if ($case === 'all') {
        foreach ($invoices->invoices as $invoice) $invoice->vopNumber = 200 + $invoice->id;
    }
    $result = runInvoiceMigration();
    checkMigration(core_ProtoSetup::$setupFailed && strpos($result, 'debug-error') !== false, "Report {$case}");
    checkMigration(!core_Packs::getConfigKey('core', 'migration_purchase_moveVopsToInvoices2651'), 'No marker on partial transfer');
    checkMigration(purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === '' && purchase_Setup::get('VOP_START_DATE') === '', 'Unresolved protocols cannot seed numbering');
    checkMigration($invoices->writes === ($case === 'all' ? 0 : 9), 'Preserve existing protocols');
    if ($case === 'all') continue;
    checkMigration(strpos($result, '9 от 10') !== false, 'Report the incomplete transfer');

    core_ProtoSetup::$setupFailed = false;
    $invoices->ignore = null;
    $invoices->rows[9]->invoice_id = 10;
    unset($invoices->invoices[11]);
    $invoices->invoices[10] = (object) array('id' => 10);
    runInvoiceMigration();
    checkMigration(!core_ProtoSetup::$setupFailed && $invoices->writes === 10 && purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === 110, 'Safe retry with nine matching records');
}
$invoices = invoicesForMigration(10);
core_ProtoSetup::$dbInit = 'first';
runInvoiceMigration();
checkMigration(!$invoices->writes, 'Empty installation');

$params = cls::$models['cat_Params'] = new MigrationParams();
$params->rows = array(
    (object) array('name' => 'RoHS', 'class' => 'crm_Companies', 'select' => 'name'),
    (object) array('name' => 'HS', 'sysId' => 'hsCode', 'class' => 'crm_Companies', 'select' => 'name'),
    (object) array('name' => 'A', 'class' => 'bglocal_HScode', 'select' => 'name'),
    (object) array('name' => 'B', 'classId' => 45, 'select' => 'code'),
    (object) array('name' => 'C', 'driverData' => array('mvc' => 'saft_HScode', 'select' => 'code')),
    (object) array('name' => 'D', 'class' => 'drdata_HScode', 'select' => 'name', 'options' => array('class' => 'crm_Companies', 'select' => 'name')),
    (object) array('name' => 'E', 'sysId' => 'hsCode', 'select' => 'code'),
);
$setup = new drdata_Setup();
$params->exists = false;
$setup->fixHScodeSelect2613();
checkMigration(!$params->saved, 'Absent catalogue');
$params->exists = true;
$setup->fixHScodeSelect2613();
checkMigration($params->saved === array('A', 'B', 'C', 'D', 'E'), 'Do not touch unrelated parameters');
checkMigration($params->rows[2]->class === 'drdata_HScode' && $params->rows[2]->select === 'cnCode', 'Class name mapping');
checkMigration($params->rows[3]->classId === 73 && $params->rows[3]->select === 'cnCode', 'Numeric class mapping');
checkMigration($params->rows[4]->driverData === array('mvc' => 'drdata_HScode', 'select' => 'cnCode'), 'Nested mapping');
checkMigration($params->rows[5]->options['select'] === 'name', 'Unrelated nested class');
$params->saved = array();
$setup->fixHScodeSelect2613();
checkMigration(!$params->saved, 'Migration is idempotent');
echo "OK: {$checks} migration checks\n";
