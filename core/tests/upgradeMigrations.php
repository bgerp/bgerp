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
    static $config = array(), $failSave;
    static function getConfig($pack) { return (object) self::$config[$pack]; }
    static function getConfigKey($pack, $key) { return self::$config[$pack][$key] ?? null; }
    static function setConfig($pack, $values)
    {
        if ($pack === self::$failSave) return false;
        self::$config[$pack] = $values + (self::$config[$pack] ?? array());
        unset(core_ProtoSetup::$conf[$pack]);
        return true;
    }
}
class plg_Search { static function forceUpdateKeywords($mvc, $rec) {} }
class core_Locks
{
    static $busy = false, $held = false;
    static function obtain($key, $duration, $tries, $timeout)
    {
        if (self::$held || $key !== purchase_VopGenerator::LOCK_KEY) throw new RuntimeException('Unexpected VOP lock');
        return self::$held = !self::$busy;
    }
    static function release($key)
    {
        if (!self::$held || $key !== purchase_VopGenerator::LOCK_KEY) throw new RuntimeException('Unexpected VOP unlock');
        self::$held = false;
    }
}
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
    function count($where)
    {
        if ($where !== '#vopNumber IS NOT NULL') throw new RuntimeException('Unexpected invoice condition');
        return count(array_filter($this->invoices, function ($rec) { return isset($rec->vopNumber); }));
    }
    function save_($record, $fields)
    {
        if (!core_Locks::$held) throw new RuntimeException('Write outside numbering lock');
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
    checkMigration(Mode::$depth === 0 && !core_Locks::$held, 'Unbalanced migration mode or lock');
    return $result;
}
foreach (array(-1, 0, 1, 9, 10, 11) as $count) {
    $invoices = invoicesForMigration($count);
    $invoices->exists = $count >= 0;
    $result = runInvoiceMigration();
    checkMigration($invoices->writes === ($count >= 10 ? $count : 0), 'Old protocol threshold');
    checkMigration((strpos($result, 'debug-warning') !== false) === ($count > 0), 'Report skipped registers and automatically selected numbering');
    if ($count >= 10) checkMigration(strpos($result, '№' . (100 + $count)) !== false, 'Show the number for reconciliation');
    checkMigration(purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === ($count >= 10 ? 100 + $count : ''), 'Last manual number');
    checkMigration(purchase_Setup::get('VOP_START_DATE') === ($count >= 10 ? '2026-01-15' : ''), 'Start date');
    checkMigration(runInvoiceMigration() === '', 'Completed migrations must not repeat');
}
foreach (array(0, 200) as $manual) {
    invoicesForMigration(10, $manual, '2026-02-01');
    runInvoiceMigration();
    checkMigration(purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === $manual && purchase_Setup::get('VOP_START_DATE') === '2026-02-01', 'Preserve explicit configuration');
}
$marker = 'migration_purchase_moveVopsToInvoices2651';
foreach (array('missing', 'occupied', 'different', 'invalid', 'duplicateId', 'duplicateNumber', 'date', 'manualDate', 'manualReason', 'busy') as $case) {
    $invoices = invoicesForMigration(10);
    if ($case === 'missing') unset($invoices->invoices[10]);
    if ($case === 'occupied') $invoices->invoices[11] = (object) array('id' => 11, 'vopNumber' => 110);
    if ($case === 'different') $invoices->invoices[10]->vopNumber = 150;
    if ($case === 'invalid') $invoices->rows[9]->invoice_id = 0;
    if ($case === 'duplicateId') $invoices->rows[9]->invoice_id = 9;
    if ($case === 'duplicateNumber') $invoices->rows[9]->vod_number = 109;
    if ($case === 'date') $invoices->rows[9]->vod_date = '0000-00-00';
    if ($case === 'manualDate') $invoices->invoices[10]->vopDate = '2026-01-19';
    if ($case === 'manualReason') $invoices->invoices[10]->vopVatReason = 'manual';
    core_Locks::$busy = $case === 'busy';
    $before = serialize($invoices->invoices);
    $result = runInvoiceMigration();
    checkMigration(!core_ProtoSetup::$setupFailed && strpos($result, 'debug-warning') !== false, "Defer {$case} without failing setup");
    checkMigration(core_Packs::getConfigKey('core', $marker) === false, 'Deferred migration remains visible for retry');
    checkMigration(purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === '' && purchase_Setup::get('VOP_START_DATE') === '', 'Unresolved protocols cannot seed numbering');
    checkMigration(!$invoices->writes && serialize($invoices->invoices) === $before, "Check all rows before writing: {$case}");

    core_Locks::$busy = false;
    $invoices->rows[9] = (new MigrationInvoices(10))->rows[9];
    unset($invoices->invoices[11]);
    $invoices->invoices[10] = (object) array('id' => 10);
    runInvoiceMigration();
    checkMigration(!core_ProtoSetup::$setupFailed && $invoices->writes === 10 && purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === 110, 'Retry after resolving the conflict');
}

// Независима поредица върху други фактури. Старите номера не се застъпват с нея.
foreach (array(0, 9, 10) as $count) {
    $invoices = invoicesForMigration($count, 8714, '2026-11-01');
    for ($i = 1; $i <= 31; $i++) {
        $invoices->invoices[100 + $i] = (object) array('id' => 100 + $i, 'vopNumber' => 8714 + $i, 'vopDate' => '2026-11-30');
    }
    $before = serialize($invoices->invoices);
    $result = runInvoiceMigration();
    checkMigration(!$invoices->writes && serialize($invoices->invoices) === $before, 'Keep all 31 assigned numbers');
    checkMigration(!core_ProtoSetup::$setupFailed && core_Packs::getConfigKey('core', $marker) === ($count < 10), 'No automatic merge of independent registers');
    checkMigration(purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === 8714 && purchase_Setup::get('VOP_START_DATE') === '2026-11-01', 'Preserve external numbering and start date');
}
foreach (array('invoice', 'purchase', 'core') as $fail) {
    $invoices = invoicesForMigration(10);
    if ($fail === 'invoice') $invoices->ignore = 7;
    core_Packs::$failSave = $fail;
    $result = runInvoiceMigration();
    checkMigration(core_ProtoSetup::$setupFailed && strpos($result, 'debug-error') !== false, "Write failed: {$fail}");
    checkMigration(!core_Packs::getConfigKey('core', $marker), 'No success marker after a failed write');
    checkMigration($invoices->writes === ($fail === 'invoice' ? 6 : 10), 'Stop on first unsuccessful write');
    if ($fail !== 'core') checkMigration(purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === '', 'No premature setup of numbering');
    $invoices->ignore = core_Packs::$failSave = null;
    core_ProtoSetup::$setupFailed = false;
    runInvoiceMigration();
    checkMigration(!core_ProtoSetup::$setupFailed && $invoices->writes === 10 && core_Packs::getConfigKey('core', $marker), 'Retry without rewriting matching protocols');
    checkMigration(purchase_Setup::get('VOP_LAST_MANUAL_NUMBER') === 110, 'Correct numbering after retry');
}
$invoices->invoices[10]->vopDate = '2026-02-13';
checkMigration(runInvoiceMigration() === '' && $invoices->invoices[10]->vopDate === '2026-02-13', 'Never replay a completed migration');
core_Packs::$config['core'][$marker] = false;
checkMigration(strpos(runInvoiceMigration(), 'debug-warning') !== false && $invoices->writes === 10, 'Matching numbers with different dates require review');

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
