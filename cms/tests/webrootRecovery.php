<?php

/**
 * Възстановяване на файловете на CMS от ZIP и от езикови записи за общ хост.
 * Изпълнение с PHP CLI, ZipArchive и 7z.
 *
 * @category  bgerp
 * @package   cms
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    if ($level & error_reporting()) throw new ErrorException($message, 0, $level, $file, $line);
    return false;
});

function expect($ok, $message = 'Failed check') { if (!$ok) throw new RuntimeException($message); }
function reportException($e) { $GLOBALS['errors'][] = $e->getMessage(); }
function countR($v) { return count((array) $v); }
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function getFullPath($path) { return dirname(__DIR__, 2) . '/' . $path; }
function getFileContent($path) { return file_get_contents(getFullPath($path)); }
function toUrl($parts) { return 'https://' . end(Mode::$stack) . '/' . $parts[0]; }
class Mode {
    public static $stack = array('outer.example');
    public static function push($key, $value) { self::$stack[] = $value; }
    public static function pop() { array_pop(self::$stack); }
}
class core_Mvc {}
class core_Os { public static function requireDir($path) { if (!is_dir($path)) mkdir($path); } }
class core_Type { public static function escape($s) { return htmlspecialchars($s); } }
class archive_Setup {
    public static function get_ARCHIVE_7Z_PATH() { return '7z'; }
    public static function get($key) { return 1000000; }
}
class i18n_Charset { public static function convertToUtf8($s) { return $s; } }
class cls {
    public static function get($class, $params) {
        $obj = new $class();
        $obj->init($params);
        return $obj;
    }
}
class fileman_Files {
    public static function fetchByFh($fh, $field) { return $field == 'path' ? EF_UPLOADS_PATH . '/' . $fh : $fh; }
    public static function getContent($fh) { return 'uploaded-' . $fh; }
    public static function getExt($path) { return pathinfo($path, PATHINFO_EXTENSION); }
}
class DomainQuery {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function show($fields) { expect(strpos($fields, 'editFavicon') !== false); }
    public function orderBy($field, $order) {}
    public function fetch() { return array_shift($this->rows); }
}
class core_Embedder {
    public static $rows;
    public static function getQuery() { return new DomainQuery(self::$rows); }
    public static function fetch($condition) { return false; }
    public function getRobotsTxt($rec) { return $this->getRobotsTxt_($rec); }
}
class cms_Content {
    public static $calls = 0;
    public static function getSitemapXml($rec) { self::$calls++; return '<map>' . end(Mode::$stack) . '</map>'; }
}

define('EF_UPLOADS_PATH', sys_get_temp_dir() . '/cms-test-' . bin2hex(random_bytes(8)));
define('EF_TEMP_PATH', EF_UPLOADS_PATH);
define('WEBROOT_FILES_PATH', EF_UPLOADS_PATH . '/wrfiles');
require getFullPath('core/Webroot.class.php');
require getFullPath('fileman/Mimes.class.php');
require getFullPath('archive/Adapter.class.php');
require getFullPath('cms/Domains.class.php');

$_SERVER['SERVER_NAME'] = 'main.example';
$errors = array();
$domains = new cms_Domains();
cms_Domains::$rows = array(
    (object) array('domain' => 'localhost', 'lang' => 'en'),
    (object) array('domain' => 'localhost', 'lang' => 'bg', 'wrFiles' => 'icons.zip', 'sitemap' => 'public-sitemap.xml'),
    (object) array('domain' => 'shop.example', 'wrFiles' => 'icons.zip', 'favicon' => 'shop.jpg', 'editFavicon' => 'edit.png'),
    (object) array('domain' => 'plain.example'),
);
mkdir(EF_UPLOADS_PATH, 0700);
try {
    $zip = new ZipArchive();
    expect($zip->open(EF_UPLOADS_PATH . '/icons.zip', ZipArchive::CREATE) === true);
    $zip->addFromString('FAVICON.ICO', "zip\0icon");
    $zip->addFromString('android-chrome-512x512.png', 'large');
    $zip->addFromString('badge.png', 'badge');
    $zip->addFromString('site.webmanifest', '{}');
    $zip->addFromString('nested/skip.png', 'nested');
    $zip->addFromString('bad.name.png', 'ignored');
    expect($zip->close());

    $root = WEBROOT_FILES_PATH . '/';
    mkdir(WEBROOT_FILES_PATH);
    file_put_contents($root . 'shop_example_robots.txt', 'manual');
    file_put_contents($root . 'main_example_badge.png.headers', 'manual headers');
    file_put_contents($root . 'main_example_serviceworker.js', 'independent');
    $result = $domains->restoreMissingFiles();
    expect(!$errors, implode(', ', $errors));
    expect(strpos($result, 'main.example') !== false && strpos($result, 'shop.example') !== false);
    expect(core_Webroot::getContents('favicon.ico', 'main.example') === "zip\0icon", 'ZIP before defaults');
    expect(core_Webroot::getContents('favicon.png', 'main.example') === 'large');
    expect(core_Webroot::getContents('favicon.ico', 'shop.example') === 'uploaded-shop.jpg', 'Explicit icon before ZIP');
    expect(core_Webroot::getContents('favicon.jpg', 'shop.example') === 'uploaded-shop.jpg');
    expect(core_Webroot::getContents('favicon-edit.ico', 'shop.example') === 'uploaded-edit.png');
    expect(core_Webroot::getContents('favicon.ico', 'plain.example') === getFileContent('img/favicon.ico'));
    expect(core_Webroot::getContents('badge.png', 'main.example') === 'badge');
    expect(file_get_contents($root . 'main_example_badge.png.headers') === 'manual headers');
    expect(core_Webroot::getContents('robots.txt', 'shop.example') === 'manual');
    expect(strpos(file_get_contents($root . 'shop_example_robots.txt.headers'), 'Content-Length: 6') !== false);
    expect(strpos(core_Webroot::getContents('robots.txt', 'main.example'), 'https://main.example/public-sitemap.xml') !== false);
    expect(core_Webroot::getContents('public-sitemap.xml', 'main.example') === '<map>main.example</map>');
    expect(!glob($root . '*skip*') && !glob($root . '*bad.name*'), 'Only root files');
    expect(!is_file($root . 'main_example_serviceworker.js.headers'), 'Only CMS sources');

    $before = array();
    foreach (glob($root . '*') as $path) {
        touch($path, 1000000000);
        $before[$path] = sha1_file($path);
    }
    expect($domains->restoreMissingFiles() === '' && cms_Content::$calls === 1, 'No work on second run');
    clearstatcache();
    foreach ($before as $path => $hash) {
        expect(filemtime($path) === 1000000000 && sha1_file($path) === $hash, 'Changed ' . basename($path));
    }

    cms_Domains::$rows = array((object) array('domain' => 'retry.example', 'wrFiles' => 'missing.zip'));
    expect(strpos($domains->restoreMissingFiles(), 'debug-error') !== false);
    expect(!core_Webroot::isExists('favicon.ico', 'retry.example'), 'Do not mask an unreadable archive with defaults');
    cms_Domains::$rows[0]->wrFiles = 'icons.zip';
    $domains->restoreMissingFiles();
    expect(core_Webroot::getContents('favicon.ico', 'retry.example') === "zip\0icon");
    expect(Mode::$stack === array('outer.example'));
    core_Webroot::register(function () {
        core_Webroot::register('concurrent', '', 'race.txt', 'main.example');
        return 'stale';
    }, '', 'race.txt', 'main.example', true);
    expect(core_Webroot::getContents('race.txt', 'main.example') === 'concurrent');
    echo "CMS webroot recovery OK\n";
} finally {
    foreach (glob(WEBROOT_FILES_PATH . '/*') as $path) unlink($path);
    if (is_dir(WEBROOT_FILES_PATH)) rmdir(WEBROOT_FILES_PATH);
    if (is_file(EF_UPLOADS_PATH . '/icons.zip')) unlink(EF_UPLOADS_PATH . '/icons.zip');
    rmdir(EF_UPLOADS_PATH);
}
