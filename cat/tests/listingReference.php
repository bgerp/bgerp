<?php

/**
 * Regression checks for optional reference codes with a missing customer listing.
 *
 * @category  bgerp
 * @package   cat
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */

if (PHP_SAPI !== 'cli') exit("Run from CLI.\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

function expect($condition) { if (!$condition) throw new RuntimeException('Missing required listing'); }
function countR($value) { return count($value); }
function tr($text) { return $text; }
class ET
{
    private $text;
    public function __construct($text) { $this->text = $text; }
    public function replace($value, $place) { $this->text = str_replace('[#' . $place . '#]', $value, $this->text); }
    public function getContent() { return $this->text; }
    public function __toString() { return $this->text; }
}
class core_Mvc {}
class core_Master extends core_Mvc
{
    public static $warnings = array();
    public static $fetches = array();
    public static function fetchRec($id)
    {
        if (is_object($id)) return $id;
        self::$fetches[] = $id;
        return in_array($id, array(1, 2)) ? (object) array('id' => $id, 'type' => 'canSell', 'detailOrderBy' => 'code') : false;
    }
    public static function logWarning($message, $objectId = null) { self::$warnings[] = $message; }
}
class core_Plugin {}
class core_Statuses
{
    public static $warnings = array();
    public static function newStatus($message, $type = 'notice') { self::$warnings[] = array((string) $message, $type); }
}
class Mode
{
    public static $values = array();
    public static function is($key, $value = true) { return (self::$values[$key] ?? null) == $value; }
    public static function isReadOnly() { return self::is('printing') || self::is('pdf') || self::is('text', 'xhtml') || self::is('inlineDocument'); }
}
class cat_products_Packagings
{
    public static function getPack($productId, $packagingId) { return false; }
}
class cat_Products
{
    public static function getVerbal($id, $field) { return 'ART' . $id; }
}
class cat_ListingDetails
{
    public static $queries = 0;
    public static function getQuery() { self::$queries++; return new ListingReferenceQuery(); }
}
class ListingReferenceQuery
{
    private $listId;
    private $rows;
    public function EXT($name, $mvc, $params) {}
    public function where($condition) { if (preg_match('/#listId = ([0-9]+)/', $condition, $match)) $this->listId = (int) $match[1]; }
    public function orderBy($field, $direction) {}
    public function fetch()
    {
        if ($this->rows === null) {
            $this->rows = array();
            if ($this->listId === 1) {
                foreach (array(array(11, 101, 1, 'CLIENT101'), array(12, 101, 2, 'BOX101'), array(13, 102, 1, 'ART102'), array(14, 103, 1, null)) as $row) {
                    $this->rows[] = (object) array('id' => $row[0], 'productId' => $row[1], 'packagingId' => $row[2], 'reff' => $row[3], 'code' => 'ART' . $row[1], 'moq' => null, 'multiplicity' => null);
                }
            }
        }
        return array_shift($this->rows);
    }
}
class doc_Threads
{
    public static function getFirstDocument($threadId) { return null; }
}
class cond_Parameters
{
    public static $listId = 90;
    public static function getParameter($classId, $id, $name) { return self::$listId; }
}
class sales_SalesDetails extends core_Mvc
{
    public $productFld = 'productId';
    public $Master;
}

require $argv[1] ?? dirname(__DIR__) . '/Listings.class.php';
require dirname(__DIR__) . '/plg/ShowCodes.class.php';

$passed = 0;
$failed = 0;
function checkReference($label, $callback)
{
    global $passed, $failed;
    try {
        if (!$callback()) throw new RuntimeException('Unexpected result');
        $passed++;
        echo "PASS: {$label}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL: {$label}: {$e->getMessage()}\n";
    }
}

checkReference('missing listing omits optional reference', function () { return cat_Listings::getReffByProductId(90, 101, 1) === null; });
checkReference('repeated missing listing emits one warning and one visible status', function () {
    cat_Listings::getReffByProductId(90, 102, 1);
    return count(core_Master::$warnings) === 1 && count(core_Statuses::$warnings) === 1
        && strpos(core_Master::$warnings[0], '90') !== false
        && strpos(core_Statuses::$warnings[0][0], '90') !== false && core_Statuses::$warnings[0][1] === 'warning';
});
checkReference('another missing listing has its own diagnostic', function () {
    return cat_Listings::getReffByProductId(91, 101) === null && count(core_Master::$warnings) === 2 && count(core_Statuses::$warnings) === 2;
});
checkReference('missing listing never queries product or price details', function () { return cat_ListingDetails::$queries === 0; });
checkReference('required getAll contract still rejects a missing listing', function () {
    try { cat_Listings::getAll(90); } catch (RuntimeException $e) { return $e->getMessage() === 'Missing required listing'; }
    return false;
});
$warningsBeforeValid = count(core_Master::$warnings);
$statusesBeforeValid = count(core_Statuses::$warnings);
checkReference('valid reference for matching package', function () { return cat_Listings::getReffByProductId(1, 101, 1) === 'CLIENT101'; });
checkReference('numeric string listing ID is supported', function () { return cat_Listings::getReffByProductId('1', 101, 1) === 'CLIENT101'; });
checkReference('existing listing record argument remains supported', function () { return cat_Listings::getReffByProductId(core_Master::fetchRec(1), 101, 1) === 'CLIENT101'; });
checkReference('different package uses its own reference', function () { return cat_Listings::getReffByProductId(1, 101, 2) === 'BOX101'; });
checkReference('no package keeps first matching reference', function () { return cat_Listings::getReffByProductId(1, 101) === 'CLIENT101'; });
checkReference('missing package has no reference', function () { return cat_Listings::getReffByProductId(1, 101, 3) === null; });
checkReference('product code is not repeated as reference', function () { return cat_Listings::getReffByProductId(1, 102, 1) === null; });
checkReference('empty reference retains product-code fallback', function () { return cat_Listings::getReffByProductId(1, 103, 1) === null; });
checkReference('unlisted product has no reference', function () { return cat_Listings::getReffByProductId(1, 999, 1) === null; });
checkReference('existing empty listing remains valid', function () { return cat_Listings::getReffByProductId(2, 101, 1) === null; });
checkReference('valid lookups add no warnings', function () use ($warningsBeforeValid, $statusesBeforeValid) {
    return count(core_Master::$warnings) === $warningsBeforeValid && count(core_Statuses::$warnings) === $statusesBeforeValid;
});
checkReference('real ShowCodes hook retains all product rows and normal codes', function () {
    $data = (object) array('showReffCode' => true, 'masterData' => (object) array('rec' => (object) array('contragentClassId' => 1, 'contragentId' => 1, 'threadId' => 1)), 'rows' => array(), 'recs' => array());
    foreach (array(101, 102) as $id) {
        $data->recs[$id] = (object) array('productId' => $id, 'packagingId' => 1);
        $data->rows[$id] = (object) array('productId' => 'Synthetic product ' . $id, 'quantity' => 3);
    }
    cat_plg_ShowCodes::on_AfterPrepareListRows(new sales_SalesDetails(), $data);
    return count($data->rows) === 2 && $data->rows[101]->code === 'ART101' && $data->rows[102]->code === 'ART102'
        && $data->rows[101]->reff === null && $data->rows[102]->reff === null && $data->rows[101]->quantity === 3
        && count(core_Master::$warnings) === 2 && count(core_Statuses::$warnings) === 2;
});
foreach (array(array('printing', true), array('pdf', true), array('text', 'xhtml'), array('text', 'plain'), array('exporting', true), array('inlineDocument', true)) as $index => $mode) {
    checkReference('noninteractive lookup logs without queuing a status: ' . $mode[0] . '=' . $mode[1], function () use ($index, $mode) {
        Mode::$values = array($mode[0] => $mode[1]);
        $warnings = count(core_Master::$warnings);
        $statuses = count(core_Statuses::$warnings);
        $result = cat_Listings::getReffByProductId(200 + $index, 101, 1);
        Mode::$values = array();
        return $result === null && count(core_Master::$warnings) === $warnings + 1 && count(core_Statuses::$warnings) === $statuses;
    });
}
checkReference('invalid condition value cannot become a query or a different listing ID', function () {
    $fetches = core_Master::$fetches;
    $warnings = count(core_Master::$warnings);
    $statuses = count(core_Statuses::$warnings);
    foreach (array('1 OR 1 = 1', '1foo', '1.1', -1, 0, null, array(1), (object) array()) as $invalid) {
        if (cat_Listings::getReffByProductId($invalid, 101, 1) !== null) return false;
    }
    return core_Master::$fetches === $fetches && count(core_Master::$warnings) === $warnings + 1
        && count(core_Statuses::$warnings) === $statuses + 1 && strpos(end(core_Master::$warnings), 'Невалиден') !== false;
});
echo "{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
