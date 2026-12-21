<?php


/**
 * Проверки на довземането от непълни палети в генератор 3 без база данни.
 *
 * @category  bgerp
 * @package   rack
 *
 * @author    Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

class core_Manager {}
class type_Varchar {}

class Mode
{
    private static $stack = array();
    public static function push($key, $value) { self::$stack[$key][] = $value; }
    public static function get($key) { return end(self::$stack[$key]); }
    public static function pop($key) { return array_pop(self::$stack[$key]); }
}

class cat_UoM
{
    public static function fetchBySysId($id) { return (object) array('id' => 2); }
}

class store_Stores
{
    public static $strategy;
    public static function fetchField($id, $field) { return $field == 'fullPalletStrategy' ? self::$strategy : 'yes'; }
}

class rack_Racks
{
    public static function fetchField($id, $field) { return 'A'; }
}

class rack_Zones
{
    public static $group;
    public static function fetchField($id, $field) { return self::$group; }
}

class rack_Setup
{
    public static function get($key) { return 1; }
}

require dirname(__DIR__) . '/PositionType.class.php';
require dirname(__DIR__) . '/MovementGenerator3.class.php';

$stock = array('14-A-19' => 390.3, '13-A-19' => 388.6, '10-E-18' => 192);
$cases = array(
    // Наличност, заявка, количество в опаковка „палет“, очаквано вземане и разпределение по зони.
    array($stock, array(105 => 970.9), null, $stock, array(105 => 970.9)),
    array($stock, array(105 => 900), null, array('14-A-19' => 390.3, '13-A-19' => 317.7, '10-E-18' => 192), array(105 => 900)),
    array($stock, array(105 => 388.6), null, array('13-A-19' => 388.6), array(105 => 388.6)),
    array($stock, array(105 => 1000), null, $stock, array(105 => 970.9)),
    array($stock, array(105 => 970.9), 380, $stock, array(105 => 970.9)),
    array($stock, array(105 => 600, 106 => 370.9), null, $stock, array(105 => 600, 106 => 370.9)),
    // 390,3 и 390,6 са различни количества. Позиция 14-A-19 покрива заявката точно.
    array(array('13-A-19' => 390.6) + $stock, array(105 => 390.3), null, array('14-A-19' => 390.3), array(105 => 390.3)),
);

$checks = 0;
foreach (array('oldest', 'lowest', 'closest') as $strategy) {
    store_Stores::$strategy = $strategy;
    foreach ($cases as list($available, $zones, $palletSize, $expectedPallets, $expectedZones)) {
        rack_Zones::$group = count($zones) > 1 ? 1 : null;
        $pallets = array();
        foreach ($available as $position => $quantity) {
            $pallets[] = (object) array('position' => $position, 'quantity' => $quantity);
        }
        $packs = array((object) array('packagingId' => 1, 'quantity' => 1));
        if ($palletSize) $packs[] = (object) array('packagingId' => 2, 'quantity' => $palletSize);

        $moves = rack_MovementGenerator3::mainP2Q($pallets, $zones, $packs, null, null, 2);
        $picked = $assigned = array();
        foreach ($moves as $move) {
            $pos = $move->pallet ?? '';
            $picked[$pos] = round(($picked[$pos] ?? 0) + ($move->quantity ?? 0), 6);
            foreach (($move->zones ?? array()) as $zoneId => $quantity) {
                $assigned[$zoneId] = round(($assigned[$zoneId] ?? 0) + $quantity, 6);
            }
        }
        if (count($moves) != count($expectedPallets) || $picked != $expectedPallets || $assigned != $expectedZones) {
            throw new RuntimeException(json_encode(array($strategy, $zones, $palletSize, $picked, $assigned)));
        }
        $checks++;
    }
}
echo "MovementGenerator3: {$checks} OK (PHP " . PHP_VERSION . ")\n";
