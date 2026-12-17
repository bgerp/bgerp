<?php

/**
 * Ресурси за печат с WebKit без HTTP заявки.
 *
 * @category  vendors
 * @package   webkittopdf
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
// php webkittopdf/tests/offline.php
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
    return false;
});

define('EF_SBF', 'sbf');
define('EF_APP_NAME', 'synthetic');
define('EF_TEMP_PATH', sys_get_temp_dir() . '/webkit-' . bin2hex(random_bytes(6)));
define('EF_SBF_PATH', EF_TEMP_PATH . '/public');
define('EF_SALT', 'synthetic');
$checks = 0;
function expect($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function checkResource($ok, $message) { global $checks; expect($ok, $message); $checks++; }
function getBoot($absolute) { return ($absolute ? 'https://example.invalid' : '') . '/app'; }
function tr($text) { return $text; }
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function getFullPath($path) { return false; }
class core_Manager {}
class core_Packs
{
    /** Няма инсталиран конвертор в този тест. */
    public static function getConfig($name) { return (object) array('WEBKIT_TO_PDF_BIN' => ''); }
}
class core_ProtoSetup
{
    public static $offline;
    /** Изолира настройката от базата. */
    public static function get($name, $absolute) { return self::$offline ?? constant($name); }
}
class bgerp_plg_Blank
{
    /** Синтетична връзка за сравнение със съдържанието на кода. */
    public static function getUrlForShow($id, $mid) { return getBoot(true) . "/L/S/$id/m/$mid"; }
}
class barcode_Generator
{
    public static $codes = array();
    /** Проверява входа към генератора без да стартира контролер. */
    public static function getImg($type, $text, $size, $params)
    {
        self::$codes[] = $text;
        if ($params['outFileName'] === 'php://output') echo file_get_contents(EF_SBF_PATH . '/logo.png');
    }
}

require dirname(__DIR__, 2) . '/barcode/Qr.class.php';
require dirname(__DIR__) . '/Setup.class.php';
require dirname(__DIR__) . '/Converter.class.php';
require dirname(__DIR__) . '/Resources.class.php';

checkResource(!webkittopdf_Setup::isOffline(), 'Opt-in by default');
core_ProtoSetup::$offline = 'yes';
checkResource(webkittopdf_Setup::isOffline(), 'Configured mode');
try {
    webkittopdf_Converter::convert('<p>Example</p>', 'sample.pdf', 'pdf');
    throw new RuntimeException('Unexpected conversion');
} catch (RuntimeException $e) {
    checkResource($e->getMessage() === 'Недостъпна мрежова защита за PDF', 'Missing network filter stops conversion');
}

$dir = EF_SBF_PATH;
mkdir($dir . '/css', 0700, true);
mkdir($dir . '/_dl_', 0700);
try {
    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWuQAAAAASUVORK5CYII=';
    foreach (array('/logo.png', '/_dl_/download.png', '/../private.png') as $path) {
        file_put_contents($dir . $path, base64_decode($png));
    }
    file_put_contents($dir . '/broken.png', 'no image');
    file_put_contents($dir . '/css/print.css', '.logo {background:url(../logo.png)}');
    file_put_contents($dir . '/print.js', 'window.print();');
    $root = getBoot(true) . '/sbf/synthetic';
    $inline = 'data:image/png;base64,' . $png;
    $invalid = array("$root/missing.png", "$root/broken.png", "$root/_dl_/download.png", "$root/%2e%2e/private.png",
        'https://other.invalid/app/sbf/synthetic/logo.png', '//other.invalid/logo.png', 'file://' . $dir . '/logo.png',
        "$root/print.js", 'data:image/png;base64,abc', getBoot(true) . '/barcode_Qr/Generate/?text=Test&pixelPerPoint=3&outerFrame=0&protect=bad');
    $html = '<html><head><style>@import url("' . $root . '/css/print.css");</style>'
        . '<script src="' . $root . '/print.js"></script><script src="https://other.invalid/main.js"></script></head>'
        . '<body><p>България &amp; EUR</p><img src="' . $root . '/logo.png?v=2" srcset="//other.invalid/logo.png 2x">'
        . '<img src="/app/sbf/synthetic/logo.png"><img src="' . $inline . '">';
    foreach ($invalid as $url) $html .= '<img src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">';
    if (extension_loaded('gd')) {
        $html .= '<a href="' . getBoot(true) . '/L/S/42/m/Example"><img src="' . getBoot(true) . '/L/B/42/m/Example"></a>'
            . '<img src="' . getBoot(true) . '/barcode_Qr/Generate/?text=Test&amp;pixelPerPoint=3&amp;outerFrame=0&amp;protect='
            . barcode_Qr::getProtectSalt('Test', 3, 0) . '">';
    }
    $result = webkittopdf_Resources::embed($html . '</body></html>');
    checkResource(strpos($result, 'България &amp; EUR') !== false, 'UTF-8 text');
    checkResource(substr_count($result, 'Изображението не е налично') === count($invalid), 'One notice per unavailable image');
    checkResource(substr_count($result, $inline) === 3 + count(barcode_Generator::$codes), 'Local and inline PNGs preserved');
    checkResource(strpos($result, 'other.invalid') === false && strpos($result, 'srcset') === false, 'Remote resources omitted');
    checkResource(strpos($result, 'data:application/javascript;base64,') !== false, 'Local script');
    preg_match('~data:text/css;base64,([^"]+)~', $result, $match);
    checkResource(strpos(base64_decode($match[1] ?? ''), $inline) !== false, 'Style with a relative image');
    if (extension_loaded('gd')) {
        $link = getBoot(true) . '/L/S/42/m/Example';
        checkResource(barcode_Generator::$codes === array($link, 'Test') && strpos($result, 'href="' . $link . '"') !== false,
            'Document QR matches its link and signed QR retains its text');
    }
    echo "PASS: $checks WebKit resource checks\n";
} finally {
    foreach (array('/logo.png', '/broken.png', '/css/print.css', '/print.js', '/_dl_/download.png', '/../private.png') as $path) {
        if (is_file($dir . $path)) unlink($dir . $path);
    }
    rmdir($dir . '/css');
    rmdir($dir . '/_dl_');
    rmdir($dir);
    rmdir(EF_TEMP_PATH);
}
