<?php

/**
 * Писма с грешно обявена кодировка: знаците не се губят, а правилно обявените се четат както досега.
 * Истинските email_Mime, i18n_Charset и fileman_webdrv_Email, без база и без мрежа. Изисква imap.
 *
 * @category  bgerp
 * @package   email
 * @copyright 2006 - 2026 Experta OOD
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
class fileman_webdrv_Generic extends core_Manager
{
    public static function prepareLockId($rec) { return 1; }
    public static function getLockId($type, $id) { return $type . $id; }
}
class core_Users { public static function getCurrent() { return 1; } }
class core_Locks
{
    public static function obtain() { return true; }
    public static function release() {}
}
class fileman_Indexes { public static function isProcessStarted() { return false; } }

function countR($value) { return is_array($value) ? count($value) : 0; }
function expect($value) { if (!$value) throw new RuntimeException('Expectation failed'); }

/** Чете готов текст, за да се провери само какво става с него след разбора */
class charsetsTestMime
{
    public $justTextPart;
    public $textPart;
    public function parseAll($source) { $this->justTextPart = $source; }
}
class cls { public static function get($class) { return $class === 'email_Mime' ? new charsetsTestMime() : new $class(); } }

spl_autoload_register(function ($class) {
    $aliases = array('arr' => 'core_Array', 'str' => 'core_String', 'dt' => 'core_DateTime');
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

$english = "Dear Milen,\n\nPlease find attached our offer for the machine. Delivery is within 60 days after payment.\n\nBest regards,\nJohn\n";
$bulgarian = "Здравейте,\n\nИзпращам Ви офертата за хартиени чанти. Срокът за доставка е 60 дни след плащане.\n\nПоздрави,\nИван\n";
$texts = array(
    'signs' => "Price: €165,000, within 60–70 days, Seller’s plant “A”.\n" . $english,
    'one dash' => str_repeat($english, 10) . "60–70 days\n",
    'degrees' => $english . "20° ± 2, Incoterms®\n",
    'accent' => $english . "Café René\n",
    'German' => "Sehr geehrter Herr, die Größe der Tüten beträgt 32 cm. Mit freundlichen Grüßen, Jürgen Müller\n",
    'short German' => "Schöne Grüße\n",
    'French' => "Bonjour, veuillez trouver ci-joint notre offre. Le délai est de 60 jours après réception.\n",
    'Polish' => "Dzień dobry, w załączeniu przesyłam ofertę. Pozdrawiam, Łukasz Żółć\n",
    'Bulgarian' => $bulgarian,
    'Bulgarian with signs' => $bulgarian . "Цена: 165 000 €, 60–70 дни\n",
    'English with Cyrillic' => str_repeat($english, 5) . "Иван Петров, Екстрапак АД\n",
);
// обявена кодировка => действителните, които трябва да се прочетат вярно
$labels = array(
    'UTF-8' => array('UTF-8'),
    'US-ASCII' => array('UTF-8'),
    'ISO-8859-1' => array('UTF-8', 'ISO-8859-1', 'CP1252'),
    'ISO-8859-2' => array('UTF-8', 'ISO-8859-2'),
    'CP1252' => array('UTF-8', 'CP1252'),
    'CP1251' => array('UTF-8', 'CP1251'),
);
foreach (array(false, true) as $isHtml) {
    foreach ($labels as $label => $realCharsets) {
        foreach ($realCharsets as $real) {
            foreach ($texts as $name => $text) {
                if ($isHtml) $text = '<html><body><p>' . $text . '</p></body></html>';
                $raw = @iconv('UTF-8', $real, $text);
                if ($raw === false) continue;
                check(email_Mime::toUtf8($raw, $label, $isHtml) === $text, "{$name}: declared {$label}, really {$real}" . ($isHtml ? ', html' : ''));
            }
        }
    }
}
check(email_Mime::toUtf8("60\u{2013}70 days") === '60–70 days' && email_Mime::toUtf8(null) === '' && email_Mime::toUtf8('Plain', 'US-ASCII') === 'Plain', 'No label, empty and ASCII texts');
check(email_Mime::toUtf8('&euro; 5', 'ISO-8859-1', true) === i18n_Charset::convertToUtf8('&euro; 5', 'ISO-8859-1', true), 'HTML entities are read as before');

// Кирилица под етикет ISO-8859-1 и двойно кодирана кирилица се поправят както досега
check(email_Mime::toUtf8(iconv('UTF-8', 'CP1251', $bulgarian), 'ISO-8859-1') === $bulgarian, 'CP1251 declared as ISO-8859-1');
$double = mb_convert_encoding(iconv('UTF-8', 'CP1251', $bulgarian), 'UTF-8', 'ISO-8859-1');
check(email_Mime::toUtf8($double, 'ISO-8859-1') === $bulgarian, 'Double encoded Cyrillic is still repaired');

// 联通 в GB2312 случайно е валиден UTF-8
check(email_Mime::getRealCharset("\xC1\xAA\xCD\xA8", 'GB2312') === 'GB2312', 'Multibyte labels are trusted');

// Заглавия
$subjects = array(
    'UTF-8 under US-ASCII' => array('=?us-ascii?B?' . base64_encode('Offer 60–70 days') . '?=', 'Offer 60–70 days'),
    'UTF-8 under ISO-8859-1' => array('=?iso-8859-1?B?' . base64_encode('Offer €165') . '?=', 'Offer €165'),
    'CP1252 under ISO-8859-1' => array('=?iso-8859-1?Q?Offer_60=9670_days?=', 'Offer 60–70 days'),
    'real ISO-8859-1' => array('=?iso-8859-1?Q?Gr=F6=DFe?=', 'Größe'),
    'CP1251' => array('=?windows-1251?B?' . base64_encode(iconv('UTF-8', 'CP1251', 'Оферта – чанти')) . '?=', 'Оферта – чанти'),
    'UTF-8' => array('=?utf-8?B?' . base64_encode('Оферта €') . '?=', 'Оферта €'),
    'ASCII' => array('Offer', 'Offer'),
);
foreach ($subjects as $name => $subject) {
    check(email_Mime::decodeHeader($subject[0]) === $subject[1], "Subject: {$name}");
}
check(email_Mime::decodeHeader('Offer 60–70 days', 'ISO-8859-1') === 'Offer 60–70 days', 'Raw UTF-8 subject under another part charset');

// Прочетеният .eml вече е в UTF-8 и не се разпознава отново
$file = tempnam(sys_get_temp_dir(), 'eml');
file_put_contents($file, $texts['one dash']);
$extracted = fileman_webdrv_Email::extractText($file);
unlink($file);
check($extracted === $texts['one dash'], 'The text of an .eml file keeps its signs');

echo "OK {$checks} email charset checks\n";
