<?php

// Exercise the real installers twice, without a database, cron jobs or external services.
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
define('EF_SALT', 'test');
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function countR($items) { return count($items); }
function expect($ok, $message = 'Unexpected configuration') { if (!$ok) throw new RuntimeException($message); }

require dirname(__DIR__) . '/BaseClass.class.php';
require dirname(__DIR__) . '/ObjectConfiguration.class.php';

class core_ProtoSetup
{
    function install() { return ''; }
    function loadSetupData($itr = '') { return ''; }
}
class core_Packs
{
    static $data, $writes, $state = 'active';
    static function getConfig($pack)
    {
        return new core_ObjectConfiguration(array(array(), serialize(self::$data[$pack] ?? array())));
    }
    static function setConfig($pack, $values)
    {
        self::$data[$pack] = $values + (self::$data[$pack] ?? array());
        self::$writes++;
        return true;
    }
    static function getConfigValue($pack, $key) { return self::getConfig($pack)->$key; }
    static function fetch($where) { return (object) array('state' => self::$state); }
    static function isInstalled($pack) { return false; }
}
class core_Manager {}
class core_DateTime { const SECONDS_IN_MONTH = 2592000; }
class dt extends core_DateTime {}
class price_ListRules { const PRICE_LIST_CATALOG = 1; }
class purchase_VopGenerator { static function isNumberingSet() { return true; } }
class arr { static function make($list) { return explode(',', $list); } }
class keylist
{
    static function addKey($list, $id) { return "|{$id}|"; }
    static function fromArray($items) { return '|' . implode('|', array_keys($items)) . '|'; }
}
class core_Classes
{
    static function add($class) { return ''; }
    static function getId($class) { return $class === 'abbyyocr_Converter' ? 21 : 22; }
    static function fetchField($where, $field) { return 23; }
}
class core_Roles
{
    static function fetchByName($role) { return 7; }
    static function getRolesAsKeylist($roles) { return '|7|'; }
}
class cls
{
    static $senders;
    static function get($name) { return new self(); }
    static function load($name, $silent) { return $name === 99; }
    static function haveInterface($name, $instance) { return true; }
    function getParams() { return array('allowedUserNames' => self::$senders); }
    function getClassId() { return 8; }
    function createBucket() { return ''; }
    function installPlugin() { return ''; }
    function forcePlugin() { return ''; }
    function restoreMissingFiles() { return ''; }
    function setupMvc() { return ''; }
}
class bank_OwnAccounts
{
    private $done = false;
    static function getQuery() { return new self(); }
    function like() {}
    function show() {}
    function fetch()
    {
        if ($this->done) return false;
        $this->done = true;
        return (object) array('id' => 8);
    }
}
class cat_Groups { static function fetch($where, $fields) { return (object) array('name' => 'Group', 'id' => 8); } }
class cat_Products { static function fetchField($where, $field) { return 8; } }
class doc_TplManager { static function addOnce($model, $templates) { return ''; } }
class tags_Tags { static function fetchField($where) { return 8; } }
class core_Cron { static function fetch($where) { return null; } }
class str { static function getRand($pattern) { return 'test'; } }
class sync_Settings
{
    static $client;
    static function fetch($where) { return self::$client; }
    static function save($client) { self::$client = $client; return true; }
}

$defaults = array(
    'cms' => array('CMS_COPY_DISABLE_FOR' => '|7|'),
    'fileman' => array('FILEMAN_OCR' => 21, 'FILEMAN_MARKDOWN' => 23),
    'store' => array('STORE_ALLOW_NEGATIVE_SHIPMENT_ROLES' => '|7|'),
    'planning' => array('PLANNING_SHOW_IND_TIME_ROLES' => '|7|'),
    'colab' => array('COLAB_CREATABLE_DOCUMENTS_LIST' => '|8|'),
    'purchase' => array('PURCHASE_ADD_BY_PRODUCT_BTN' => '|7|', 'PURCHASE_ADD_BY_LIST_BTN' => '|7|'),
    'sales' => array('SALES_ADD_BY_PRODUCT_BTN' => '|7|', 'SALES_ADD_BY_CREATE_BTN' => '|7|',
        'SALES_ADD_BY_LIST_BTN' => '|7|', 'SALES_ADD_BY_IMPORT_BTN' => '|7|', 'SALES_TRANSPORT_PRODUCTS_ID' => '|8|'),
    'bank' => array('BANK_POSTAL_TRANSFER_ACCOUNTS' => '|8|'),
    'cat' => array('CAT_GROUPS_WITH_PRICE_UPDATE_RULES' => '|8|', 'CAT_GROUPS_WITH_OVERHEAD_COSTS' => '|8|'),
    'eshop' => array('ESHOP_DOCUMENT_TAGS' => '|8|'),
    'sync' => array('SYNC_COMPANY_GROUPS' => '|8|', 'SYNC_AUTO_SYNC_TIME' => '05:33', 'SYNC_UPDATE_EXISTING' => 'no'),
);
$base = array(
    'store' => array('STORE_ACC_ACCOUNTS' => '|3|'),
    'sales' => array('SALE_SALE_DEF_TPL_BG' => 1, 'SALE_SALE_DEF_TPL_EN' => 2,
        'SALE_INVOICE_DEF_TPL_BG' => 3, 'SALE_INVOICE_DEF_TPL_EN' => 4),
    'eshop' => array('ESHOP_SALE_DEFAULT_TPL_BG' => 5, 'ESHOP_SALE_DEFAULT_TPL_EN' => 6),
    'sync' => array('SYNC_EXPORT_URL' => 'https://example.test', 'SYNC_COMPANY_GROUP' => 8),
);
$custom = $defaults;
foreach ($defaults as $pack => $settings) {
    foreach ($settings as $key => $value) $custom[$pack][$key] = is_int($value) ? 55 : '|55|';
}
$custom['sync']['SYNC_AUTO_SYNC_TIME'] = '09:15';
$custom['sync']['SYNC_UPDATE_EXISTING'] = 'yes';
$fileConfig = in_array('--file-config', $argv, true);
if ($fileConfig) {
    foreach ($custom as $settings) {
        foreach ($settings as $key => $value) define($key, $value);
    }
}
defIfNot('FILEMAN_OCR', '');
defIfNot('FILEMAN_MARKDOWN', '');
$root = dirname(__DIR__, 2);
foreach (array('cms', 'store', 'planning', 'colab', 'purchase', 'sales', 'bank', 'cat', 'eshop', 'sync', 'callcenter') as $pack) {
    require "{$root}/{$pack}/Setup.class.php";
}
foreach (array('abbyyocr', 'tesseract', 'markitdown') as $pack) require "{$root}/{$pack}/Converter.class.php";

function checkSetup($input, $expected, $label)
{
    core_Packs::$data = $input;
    foreach (array('', '2') as $pass) {
        core_Packs::$writes = 0;
        (new cms_Setup())->install();
        (new purchase_Setup())->install();
        foreach (array('store', 'planning', 'colab', 'sales', 'cat', 'eshop') as $pack) {
            $class = $pack . '_Setup';
            (new $class())->loadSetupData($pass);
        }
        (new bank_Setup())->setPostalTransferAccounts2645();
        abbyyocr_Converter::loadSetupData();
        tesseract_Converter::loadSetupData();
        markitdown_Converter::loadSetupData();
        sync_Setup::migrateSettings2638();
        foreach ($expected as $pack => $settings) {
            foreach ($settings as $key => $value) {
                expect(array_key_exists($key, core_Packs::$data[$pack] ?? array())
                    && core_Packs::$data[$pack][$key] === $value, "{$label} failed for {$pack}.{$key}");
            }
        }
        expect(core_Packs::$data == $expected, "Unexpected settings in {$label}");
        if ($pass || $input === $expected) expect(!core_Packs::$writes, "Redundant write in {$label}");
    }
}

if ($fileConfig) {
    checkSetup($base, $base, 'file settings');
    exit("OK: installation overrides preserved\n");
}
checkSetup($base, array_replace_recursive($base, $defaults), 'new installation');
$saved = array_replace_recursive($base, $custom);
checkSetup($saved, $saved, 'customer settings');
foreach (array('', null, 0, '0') as $empty) {
    $values = $base;
    foreach ($defaults as $pack => $settings) {
        foreach ($settings as $key => $value) $values[$pack][$key] = $empty;
    }
    checkSetup($values, $values, 'saved ' . var_export($empty, true));
}
$partial = $saved;
unset($partial['sync']['SYNC_UPDATE_EXISTING'], $partial['purchase']['PURCHASE_ADD_BY_LIST_BTN']);
checkSetup($partial, array_replace_recursive($base, $defaults, $partial), 'partially configured');

core_Packs::$data = array();
core_Packs::$state = 'draft';
sync_Setup::migrateSettings2638();
expect(!sync_Settings::$client, 'A draft package should not create a legacy client');
core_Packs::$state = 'active';
sync_Setup::migrateSettings2638();
expect(sync_Settings::$client->state === 'active', 'Legacy client was not created');
sync_Settings::$client->state = 'closed';
sync_Settings::$client->productsExportMode = 'none';
$before = clone sync_Settings::$client;
sync_Setup::migrateSettings2638();
expect(sync_Settings::$client == $before, 'Migration changed the existing sync client');

$allowed = array('Company' => 'Company');
foreach (array(
    array('', 'Other', $allowed, false),
    array(98, 'Other', $allowed, false),
    array(99, '', $allowed, false),
    array(99, 'Company', $allowed, false),
    array(99, 'Other', array(), false),
    array(99, 'Other', $allowed, true),
) as list($service, $sender, $senders, $invalid)) {
    cls::$senders = $senders;
    core_Packs::$data['callcenter'] = array('CALLCENTER_SMS_SERVICE' => $service, 'CALLCENTER_SMS_SENDER' => $sender);
    $warning = (new callcenter_Setup())->checkConfig();
    expect($invalid ? strpos((string) $warning, 'Company') !== false : $warning === null, 'SMS sender validation');
}
echo "OK: setup defaults, repeated updates, saved values, sync migration and SMS sender validation\n";
