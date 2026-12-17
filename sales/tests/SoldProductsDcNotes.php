<?php

/** Проверки без база: php sales/tests/SoldProductsDcNotes.php */
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

class frame2_driver_TableData extends stdClass {}
class acc_Periods {
    public static function getBaseCurrencyCode($date) { return $date < '2026-01-01' ? 'BGN' : 'EUR'; }
}
class currency_Currencies {
    public static function getCodeById($id) { return $id; }
}
class currency_CurrencyRates {
    public static function convertAmount($amount, $date, $from, $to) {
        return $from == 'BGN' ? $amount / 1.95583 : $amount * 1.95583;
    }
}
class core_Query {
    private $class, $ids = array(), $fields = array(), $rows;
    public function __construct($class) { $this->class = $class; }
    public function in($field, $ids) { $this->ids = $ids; }
    public function show($fields) { $this->fields = explode(',', $fields); }
    public function selectOnReplica() {
        $this->rows = array();
        foreach (DcFixture::$records[$this->class] ?? array() as $id => $row) {
            if (in_array($id, $this->ids)) {
                $this->rows[] = (object) array_intersect_key((array) $row, array_flip(array_merge(array('id'), $this->fields)));
            }
        }
    }
    public function fetch() { return array_shift($this->rows); }
}
class doc_Containers {
    public static function getQuery() { return new core_Query(__CLASS__); }
    public static function getDocument($rec) { return (object) array('that' => $rec->docId); }
}
class sales_Invoices {
    public static function getQuery() { return new core_Query(__CLASS__); }
}
class sales_InvoiceDetails {
    public static function getQuery() { return new core_Query(__CLASS__); }
    public static function fetch($condition, $fields, $cache) {
        DcFixture::$discountReads++;
        foreach (DcFixture::$records[__CLASS__] as $row) {
            if ($row->invoiceId == $condition[1] && !empty($row->discount)) return $row;
        }
        return false;
    }
    public static function fetchField($id, $field) { return DcFixture::$records[__CLASS__][$id]->{$field}; }
}

require dirname(__DIR__) . '/reports/SoldProductsRep.class.php';

class DcFixture {
    public static $records = array(), $discountReads = 0;
    public static function reset($originalDiscount = 0.1, $noteDiscount = null, $date = '2026-12-14') {
        foreach (array('reportRecords', 'reportNoteDiscounts') as $name) {
            $property = new ReflectionProperty('sales_reports_SoldProductsRep', $name);
            $property->setAccessible(true);
            $property->setValue(null, array());
        }
        self::$discountReads = 0;
        self::$records = array(
            'doc_Containers' => array(100 => (object) array('id' => 100, 'docId' => 1, 'docClass' => 'sales_Invoices')),
            'sales_Invoices' => array(1 => (object) array('id' => 1, 'date' => $date)),
            'sales_InvoiceDetails' => array(
                10 => (object) array('id' => 10, 'invoiceId' => 1, 'productId' => 201, 'packagingId' => 46,
                    'quantity' => 10, 'quantityInPack' => 2, 'price' => 11, 'discount' => $originalDiscount),
                20 => (object) array('id' => 20, 'invoiceId' => 2, 'productId' => 201, 'packagingId' => 46,
                    'quantity' => 10, 'quantityInPack' => 2, 'price' => 9.9, 'discount' => $noteDiscount,
                    'originId' => 100, 'clonedFromDetailId' => 10, 'date' => '2026-12-17'),
            ),
        );
        return self::$records['sales_InvoiceDetails'][20];
    }
}

$checks = 0;
function verifyNote($label, $note, $quantity, $amount, $currency = 'EUR') {
    global $checks;
    $result = sales_reports_SoldProductsRep::dcNoteCorrection($note, (object) array('to' => '2026-12-17', 'currency' => $currency));
    if ($amount === null) {
        $ok = $result === array();
    } else {
        $ok = isset($result['amount'], $result['quantity'])
            && abs($result['amount'] - $amount) < 0.0000001 && abs($result['quantity'] - $quantity) < 0.0000001;
    }
    if (!$ok) throw new RuntimeException($label . ': ' . json_encode($result));
    $checks++;
}

$note = DcFixture::reset();
verifyNote('Sal3680: непромененият намален артикул отпада', $note, 0, null);
$note->price = 10.9;
verifyNote('ДИ: увеличение на нетната цена', $note, 0, 20);
$note->price = 8.9;
verifyNote('КИ: намаление на нетната цена', $note, 0, -20);
$note->price = 9.9;
$note->quantity = 8;
verifyNote('КИ: намаление на количество', $note, -4, -39.6);
$note->quantity = 12;
verifyNote('ДИ: увеличение на количество', $note, 4, 39.6);
verifyNote('Валута на справката BGN', $note, 4, 39.6 * 1.95583, 'BGN');
if (DcFixture::$discountReads !== 1) throw new RuntimeException('Отстъпките се проверяват веднъж за известието');

$note = DcFixture::reset(0.1, 0.1);
$note->price = 11;
verifyNote('Стар формат: непроменена отделна отстъпка', $note, 0, null);
$note->price = 12;
verifyNote('Стар формат: увеличение на цена с отделна отстъпка', $note, 0, 18);
$note->price = 10;
verifyNote('Стар формат: намаление на цена с отделна отстъпка', $note, 0, -18);
$note->quantity = 8;
verifyNote('Стар формат: количеството запазва досегашната формула', $note, -4, -36);

$note = DcFixture::reset();
$note->price = 11;
DcFixture::$records['sales_InvoiceDetails'][21] = (object) array('id' => 21, 'invoiceId' => 2, 'discount' => 0.05);
verifyNote('Отделна отстъпка в друг ред: правилото е за цялото известие', $note, 0, null);

$note = DcFixture::reset(0, null);
$origin = DcFixture::$records['sales_InvoiceDetails'][10];
$origin->quantity = $note->quantity = 100;
$origin->quantityInPack = $note->quantityInPack = 1;
$origin->price = 0.06;
$note->price = 0.08;
verifyNote('Sal3680: капачката без отстъпка дава +2 EUR', $note, 0, 2);
$note->price = 0.04;
verifyNote('КИ без отстъпка дава -2 EUR', $note, 0, -2);
$note->price = 0.06;
verifyNote('Без промяна и без отстъпка', $note, 0, null);
$note->quantity = 80;
verifyNote('Количество без отстъпка', $note, -20, -1.2);

$note = DcFixture::reset(0.1, null, '2025-12-14');
DcFixture::$records['sales_InvoiceDetails'][10]->price = 11 * 1.95583;
verifyNote('Основа BGN, известие EUR: непроменена нетна цена', $note, 0, null);
$note->price = 10.9;
verifyNote('Основа BGN, известие EUR: увеличение', $note, 0, 20);

$note = DcFixture::reset();
$note->clonedFromDetailId = 999;
verifyNote('Липсващ оригинален ред', $note, 0, null);
$note = DcFixture::reset();
$note->productId = 999;
verifyNote('Несъответстващ артикул', $note, 0, null);
$note = DcFixture::reset();
$note->packagingId = 999;
verifyNote('Несъответстваща опаковка', $note, 0, null);
$note = clone DcFixture::reset();
unset($note->invoiceId);
verifyNote('Публичният метод приема и ред без зареден invoiceId', $note, 0, null);

echo "OK: {$checks} проверки на ДИ/КИ\n";
