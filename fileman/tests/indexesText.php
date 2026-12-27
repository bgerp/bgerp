<?php


/**
 * Четене на извлечения текст: правилният UTF-8 остава непроменен, другите кодировки се конвертират.
 * Изолирани проверки с истинските fileman_Indexes и i18n_Charset, без база и без мрежа.
 *
 * @category  bgerp
 * @package   fileman
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ERROR);
define('EF_DB_CHARSET', 'utf8mb4');

class core_BaseClass
{
    public static function __callStatic($name, $args) { return static::{$name . '_'}(...$args); }
    public function __call($name, $args) { return $this->{$name . '_'}(...$args); }
}
class core_Mvc extends core_BaseClass {}
class core_Manager extends core_Mvc {}

function countR($value) { return is_array($value) ? count($value) : 0; }
function expect($value) { if (!$value) throw new RuntimeException('Expectation failed'); }

spl_autoload_register(function ($class) {
    $aliases = array('arr' => 'core_Array', 'str' => 'core_String', 'cls' => 'core_Cls', 'dt' => 'core_DateTime');
    if (isset($aliases[$class])) {
        class_alias($aliases[$class], $class);

        return;
    }
    $file = dirname(__DIR__, 2) . '/' . str_replace('_', '/', $class) . '.class.php';
    if (is_file($file)) require_once $file;
});

$checks = 0;
function check($ok, $message)
{
    global $checks;
    $checks++;
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$toUtf8 = new ReflectionMethod('fileman_Indexes', 'toUtf8');
$toUtf8->setAccessible(true);
$read = function ($text) use ($toUtf8) { return $toUtf8->invoke(null, $text); };

$english = str_repeat('The Seller shall deliver the machine to the plant of the Buyer in Veliko Tarnovo. ', 40);
$bulgarian = "Договор за доставка на хартиени чанти. Продавачът се задължава да достави стоката до склада на купувача в срок от 60 дни. Цена: 165 000 лв.\n";

$untouched = array(
    'contract' => $english . "Price: **€ 165,000**, within 60–70 days at the Seller’s plant, “Incoterms® 2020”.",
    'degrees' => $english . '20° ± 2',
    'nbsp' => "Price:\u{a0}100 EUR. " . $english,
    'accent' => 'Café ' . $english,
    'short German' => 'Größe',
    'German' => 'Die Größe der Tüten beträgt 32 × 41 cm, Stückpreis für Käufer in Österreich',
    'French' => "Le vendeur a livré la marchandise à l'acheteur, le délai était dépassé",
    'Spanish' => 'El tamaño de la bolsa será según el diseño. ¿Cuándo?',
    'Polish' => 'Zażółć gęślą jaźń',
    'Greek' => 'Σύμβαση πώλησης',
    'Japanese' => '売買契約書',
    'emoji' => 'Done 👍',
    'Bulgarian' => $bulgarian . 'Цена: 165 000 €, срок 60–70 дни',
    'mostly English with Cyrillic' => $english . 'Екстрапак АД',
    'ASCII' => $english,
    'empty' => '',
);
foreach ($untouched as $name => $text) {
    check($read($text) === $text, "Valid UTF-8 is not changed: {$name}");
}

$latin1 = function ($bytes) { return mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1'); };
$converted = array(
    'CP1251' => iconv('UTF-8', 'CP1251', $bulgarian),
    'double encoded CP1251' => $latin1(iconv('UTF-8', 'CP1251', $bulgarian)),
    'double encoded CP866' => $latin1(iconv('UTF-8', 'CP866', $bulgarian)),
    'double encoded UTF-8' => $latin1($bulgarian),
);
foreach ($converted as $name => $text) {
    check($read($text) === $bulgarian, "Cyrillic is still repaired: {$name}");
}

// И двете четения минават през общото правило
$source = file_get_contents(dirname(__DIR__) . '/Indexes.class.php');
check(substr_count($source, '$content = self::toUtf8($content);') === 2, 'Text and markdown use the same rule');

echo "OK {$checks} extracted text checks\n";
