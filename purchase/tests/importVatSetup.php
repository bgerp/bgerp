<?php

// Run both data loading passes with the real configuration object and no database.
if (PHP_SAPI !== 'cli') exit;
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function expect($ok, $message = 'Unexpected configuration') { if (!$ok) throw new RuntimeException($message); }

require dirname(__DIR__, 2) . '/core/BaseClass.class.php';
require dirname(__DIR__, 2) . '/core/ObjectConfiguration.class.php';
class core_DateTime { const SECONDS_IN_MONTH = 2592000; }
class core_ProtoSetup { public function loadSetupData($itr = '') { return ''; } }
class core_Packs
{
    static $data, $writes;
    static function getConfig($pack)
    {
        expect($pack === 'purchase');
        return new core_ObjectConfiguration(array(array(), serialize(self::$data)));
    }
    static function setConfig($pack, $values)
    {
        expect($pack === 'purchase');
        self::$data = $values + self::$data;
        self::$writes++;
        return true;
    }
}
class cat_Products
{
    static $systemId;
    static function fetchField($where, $field)
    {
        expect($where === "#code = 'importVat'" && $field === 'id');
        return self::$systemId;
    }
}

require dirname(__DIR__) . '/Setup.class.php';
$setup = new purchase_Setup();
$cases = array(
    array('', 123, 123, 1),
    array(987, 123, 987, 0),
    array('987', 123, '987', 0),
    array(123, 123, 123, 0),
    array('', null, '', 0),
);
foreach ($cases as list($initial, $systemId, $expected, $writes)) {
    core_Packs::$data = array('PURCHASE_IMPORT_VAT_PRODUCT_ID' => $initial);
    core_Packs::$writes = 0;
    cat_Products::$systemId = $systemId;
    $result = $setup->loadSetupData() . $setup->loadSetupData('2');
    expect(core_Packs::$data['PURCHASE_IMPORT_VAT_PRODUCT_ID'] === $expected, "Changed selected product {$initial}");
    expect(core_Packs::$writes === $writes, "Unexpected writes for product {$initial}");
    expect(substr_count($result, 'Зададен е артикул') === $writes, 'Incorrect setup message');
}
echo "OK: " . count($cases) . " import VAT product scenarios\n";
