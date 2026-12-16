<?php

/**
 * Реални Office конвертирания през PHP адаптера, с изолиран framework слой.
 *
 * @category tests
 * @package docoffice
 * @author Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license GPL 3
 * @since v 0.1
 */
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
    return false;
});
/** Проверява условие без база данни. */
function expect($value, $message = 'Assertion failed', ...$context) { if (!$value) throw new RuntimeException($message); }
/** Запазва пакетните defaults. */
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
/** Намира файл от текущото хранилище. */
function getFullPath($path) { $file = dirname(__DIR__, 2) . '/' . $path; return is_file($file) ? $file : false; }
/** Framework съвместимост за Composer кеша. */
function countR($value) { return is_countable($value) ? count($value) : 0; }
class core_Mvc {}
class core_Manager extends core_Mvc {}
class core_ProtoSetup
{
    /** Избира само тестовата версия, без промяна на реална настройка. */
    public static function get($name, $absolute = false)
    {
        global $argv, $converter;
        if ($name === 'RESTRICT_NETWORK') return getenv('BGERP_TEST_OFFLINE') === '1' ? 'yes' : 'no';
        if ($name === 'RESTRICT_FILES') return TEST_JOB_FILES ? 'yes' : 'no';
        if ($name === 'RESTRICT_OFFICE_CLIENTS') {
            if (getenv('BGERP_TEST_CLIENTS') === 'private') return 'private';
            return getenv('BGERP_TEST_CLIENTS') === '1' ? 'yes' : 'no';
        }
        if ($name === 'OFFICE_CONVERTER_PYTHON') return getenv('BGERP_TEST_PYTHON') ?: '';
        if ($name === 'OFFICE_CONVERTER_UNOCONV') return getenv('BGERP_TEST_UNOCONV') ?: 'unoconv';
        if ($name === 'OFFICE_CONVERTER_CLASS') return $converter;
        if ($name === 'OFFICE_UNOSERVER_PYTHON') return 'python3';
        if ($name === 'OFFICE_UNOSERVER_VERSION') return '3.7';
        return $argv[1];
    }
    /** Пропуска регистрациите в базата данни. */
    public function install() { return ''; }
}
class core_Packs
{
    /** Позволява сравнение и с предишния адаптер. */
    public static function getConfig($pack) { global $argv; return (object) array('OFFICE_JODCONVERTER_VERSION' => $argv[1]); }
}
class cls
{
    /** Създава тестовата fconv услуга. */
    public static function get($class) { return new $class(); }
    /** Зарежда реалните helper-и, когато нямат тестова замяна. */
    public static function load($class) { if (!class_exists($class, false)) require_once getFullPath(str_replace('_', '/', $class) . '.class.php'); }
    /** Тестовият конфиг използва имена вместо идентификатори от базата. */
    public static function getClassName($class) { return $class; }
}
class core_Cache
{
    /** Подаденият PHAR пропуска Composer bootstrap и self-update. */
    public static function get($type, $key) { return $key === 'PATH' ? getenv('BGERP_TEST_COMPOSER') : false; }
    /** Тестът не запазва постоянен кеш. */
    public static function set(...$args) {}
    /** Инсталирането чисти процесния кеш в реалния helper. */
    public static function remove(...$args) {}
}
class core_Os
{
    /** Използва текущия PHP runtime. */
    public static function getPhpCmd() { return PHP_BINARY; }
    /** Създава тестова директория с нормални права за четене. */
    public static function requireDir($dir, $mode = 0755) { if (!is_dir($dir)) expect(mkdir($dir, $mode, true)); }
}
class core_App
{
    /** CLI тестът няма web time limit. */
    public static function setTimeLimit($seconds) {}
}
class core_Type
{
    /** Екранира инсталационна грешка. */
    public static function escape($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
}
class core_Locks
{
    public static $held = array();
    /** Записва заключването за проверка на callback-а. */
    public static function obtain($name, ...$params) { self::$held[$name] = true; return true; }
    /** Отбелязва освобождаването на ключалка. */
    public static function release($name) { unset(self::$held[$name]); }
}
class docoffice_Office
{
    public static $prepared = 0, $count = 0;
    /** Старият CLI сам стартира Office; тестът пропуска допълнителния framework процес. */
    public static function prepareOffice() { self::$prepared++; }
    /** Запазва броенето само за стария адаптер. */
    public static function increaseConvertCount() { self::$count++; }
    /** Използва отделен тестов порт за новия CLI. */
    public static function findEmptyPort() { return 22004; }
    /** Старият адаптер не подава този порт към своя CLI. */
    public static function getOfficePort() { return 22004; }
    /** Проверява общата Office ключалка. */
    public static function lockOffice(...$params) { core_Locks::obtain('OfficePacket'); }
    /** Освобождава тестовата Office ключалка. */
    public static function unlockOffice() { core_Locks::release('OfficePacket'); }
}
class fileman_Files
{
    /** Извлича име от входен тестов път. */
    public static function getFileNameWithoutExt($path) { return pathinfo($path, PATHINFO_FILENAME); }
}
class fileman_webdrv_Generic
{
    /** Отделя stderr за диагностика. */
    public static function getErrLogFilePath($path) { return $path . '.err'; }
}
class fileman_Indexes
{
    public static $errors = 0;
    /** Отбелязва грешка, без запис в реален индекс. */
    public static function createError($params) { self::$errors++; }
}
class fconv_Script
{
    public $tempDir, $tempPath, $outFilePath, $params, $fh, $line, $options, $callback;
    public $values = array();
    public static $last, $fail = false;
    /** Създава отделно работно място за всяко конвертиране. */
    public function __construct() { global $argv; $this->tempPath = $argv[2]; $this->tempDir = $argv[2] . '/run-' . uniqid() . '/'; mkdir($this->tempDir); self::$last = $this; }
    /** Приема входен/изходен файл с реалното shell quoting. */
    public function setFile($name, $value) { $this->setParam($name, $value); }
    /** Екранира аргумент на командата. */
    public function setParam($name, $value, $escape = true) { $this->values[$name] = $escape ? escapeshellarg((string) $value) : $value; }
    /** Запомня точната команда на адаптера. */
    public function lineExec($line, $options)
    {
        if (!empty($options['unoServer']) && ($guard = fconv_Setup::getNetworkGuard(true))) {
            $line .= ' ' . escapeshellarg($guard);
            if ($client = fconv_Setup::getOfficeClientGuard()) {
                $line .= ' ' . escapeshellarg($client) . fconv_Setup::getOfficeOptions();
            }
        }
        $this->line = $line;
        $this->options = $options;
    }
    /** Запомня callback-а на адаптера. */
    public function callBack($callback) { $this->callback = $callback; }
    /** Проверява заявената външна програма. */
    public function setCheckProgramsArr($program) { expect(in_array($program, array('java', 'python3', docoffice_Setup::get('OFFICE_CONVERTER_UNOCONV', true)), true)); }
    /** Изпълнява истинския конвертор и LibreOffice, после callback-а на адаптера. */
    public function run($async)
    {
        expect(!$async, 'CLI test must be synchronous');
        if (self::$fail) return false;
        $cmd = $this->line;
        foreach ($this->values as $name => $value) $cmd = str_replace('[#' . $name . '#]', $value, $cmd);
        if (TEST_OFFICE_CLIENTS) expect(strpos($cmd, 'officeClient.py') !== false, 'Missing client filter');
        expect((strpos($cmd, '--job-files') !== false) === TEST_JOB_FILES, 'Wrong file isolation mode');
        expect((strpos($cmd, '--private-ports') !== false) === (getenv('BGERP_TEST_CLIENTS') === 'private'), 'Wrong Office port mode');
        $proof = $this->tempDir . 'guard.ok';
        putenv('BGERP_TEST_GUARD_PROOF=' . $proof);
        $cmd = 'LANG=' . escapeshellarg($this->options['LANG']) . ' ' . $cmd . ' > ' . escapeshellarg($this->outFilePath . '.log') . ' 2> ' . escapeshellarg($this->options['errFilePath']);
        exec($cmd, $output, $code);
        expect($code === 0, 'Conversion failed: ' . file_get_contents($this->options['errFilePath']));
        if (defined('TEST_GUARDED_OFFICE') && !TEST_JOB_FILES) expect(is_file($proof), 'Office started outside the network filter');
        call_user_func($this->callback, $this);
        return true;
    }
}
expect(isset($argv[1], $argv[2]) && is_dir($argv[2]), 'Usage: php docoffice/tests/convert.php VERSION|unoserver|unoconv OUTPUT_DIR [BASELINE_ADAPTER]');
$converter = $argv[1] === 'unoserver' ? 'docoffice_Unoserver' : 'docoffice_Jodconverter';
define('TEST_JOB_FILES', getenv('BGERP_TEST_FILES') === '1');
define('TEST_OFFICE_CLIENTS', TEST_JOB_FILES || in_array(getenv('BGERP_TEST_CLIENTS'), array('1', 'private'), true));
if ($argv[1] === 'unoconv') {
    expect(getenv('BGERP_TEST_OFFLINE') === '1' || TEST_OFFICE_CLIENTS, 'Use BGERP_TEST_OFFLINE=1 to avoid shared Unoconv listeners');
    $converter = 'docoffice_Unoconv';
}
define('EF_ROOT_PATH', dirname(__DIR__, 3));
define('EF_TEMP_PATH', $argv[2]);
define('EF_SALT', 'docoffice-test');
define('EF_VENDOR_PATH', getenv('BGERP_TEST_VENDOR_PATH') ?: $argv[2] . '/dependencies');
if (getenv('BGERP_TEST_OFFLINE') === '1' || TEST_OFFICE_CLIENTS) {
    // Проверяваме TCP и UDP в действителния дъщерен процес преди всеки старт на Office.
    define('TEST_GUARDED_OFFICE', tempnam($argv[2], 'test-office-'));
    if (TEST_JOB_FILES) {
        // Пробата е част от изпълнимия файл. Съседните файлове не са разрешени дори за четене.
        expect(touch(TEST_GUARDED_OFFICE . '.other'));
        file_put_contents(TEST_GUARDED_OFFICE, <<<'PYTHON'
#!/usr/bin/python3 -I
import os, shutil, socket, sys
from pathlib import Path
if sys.argv[1:] == ["--version"]:
    os.execlp("soffice", "soffice", "--version")
try:
    open(__file__ + ".other", "rb")
    sys.exit("Missing filesystem protection")
except PermissionError:
    pass
with socket.socket() as test:
    try:
        test.connect(("127.0.0.1", 1))
        sys.exit("Missing network protection")
    except PermissionError:
        pass
binary = str(Path(shutil.which("soffice")).resolve().with_name("soffice.bin"))
os.execv(binary, [binary] + sys.argv[1:])
PYTHON
        );
    } else {
        $probe = escapeshellarg(getFullPath('fconv/tests/network.py'));
        file_put_contents(TEST_GUARDED_OFFICE, "#!/bin/sh\nset -e\n"
            . 'if [ "$1" = "--version" ]; then exec soffice --version; fi' . "\n"
            . '/usr/bin/python3 -I ' . $probe . " office\n"
            . 'touch "$BGERP_TEST_GUARD_PROOF"' . "\n" . 'exec soffice "$@"' . "\n");
    }
    expect(chmod(TEST_GUARDED_OFFICE, 0700));
    define('OFFICE_PACKET_PATH', TEST_GUARDED_OFFICE);
} else {
    define('OFFICE_PACKET_PATH', 'soffice');
}
spl_autoload_register(function ($class) { $path = getFullPath(str_replace('_', '/', $class) . '.class.php'); if ($path) require_once $path; });
require dirname(__DIR__) . '/Setup.class.php';
expect(OFFICE_JODCONVERTER_VERSION === '3.0b4' && OFFICE_CONVERTER_CLASS === 'docoffice_Jodconverter', 'Default changed');
if ($argv[1] === '5.1.1' || $argv[1] === 'unoserver') {
    core_Os::requireDir(EF_VENDOR_PATH);
    $setup = new docoffice_Setup();
    expect($setup->checkConfig() === null, 'Converter/Office requirements failed');
    // BGERP_TEST_INSTALLED=1 ползва наличните зависимости без Composer промени.
    if (getenv('BGERP_TEST_INSTALLED') !== '1') {
        expect(is_file(getenv('BGERP_TEST_COMPOSER') ?: ''), 'Set BGERP_TEST_COMPOSER to an existing Composer PHAR');
        $result = $setup->install();
        expect(strpos($result, 'debug-error') === false, strip_tags($result));
    }
}
if (!empty($argv[3])) require $argv[3];
$files = docoffice_tests_Fixtures::create($argv[2]);
$results = array();
foreach ($files as $file) {
    $pdf = $converter::convertDoc($argv[2] . '/' . $file, 'pdf', array('asynch' => false, 'callBack' => ''));
    expect(is_file($pdf) && filesize($pdf) > 1000, 'Missing PDF: ' . $file);
    exec('pdftotext -layout ' . escapeshellarg($pdf) . ' -', $lines, $code);
    $text = implode("\n", $lines);
    $lines = array();
    expect($code === 0, 'PDF text extraction failed');
    foreach (array('България', 'София', '00123', '37,50', 'EUR') as $needle) expect(strpos($text, $needle) !== false, 'Missing ' . $needle . ' in ' . $file);
    if ($file === 'large.html') expect(strpos($text, 'КРАЙ 500') !== false && substr_count($text, 'Ред ') === 500, 'Large document truncated');
    expect(!core_Locks::$held, 'Callback left a lock');
    $results[$file] = array('pdf' => $pdf, 'text' => $text);
    echo $file . ": OK\n";
}
// XLS е реален изходен формат на export_OfficeXls, не само междинен вход за PDF.
$csv = $argv[2] . '/export.csv';
if (PHP_OS_FAMILY === 'Linux') {
    // Както във fconv_Script::copy(), хранилището и видимият CSV имат различни имена.
    expect(symlink('data_123', $csv));
}
file_put_contents($csv, "\"Място\",\"Сума\"\n\"София\",12.5\n\"България\",25\n\"Общо\",37.5\n");
$xls = $converter::convertDoc($csv, 'xls', array('asynch' => false, 'callBack' => ''));
expect(is_file($xls) && bin2hex(file_get_contents($xls, false, null, 0, 8)) === 'd0cf11e0a1b11ae1', 'Missing BIFF XLS export');
$pdf = $converter::convertDoc($xls, 'pdf', array('asynch' => false, 'callBack' => ''));
exec('pdftotext -layout ' . escapeshellarg($pdf) . ' -', $lines, $code);
$text = implode("\n", $lines);
foreach (array('София', 'България', 'Общо', '12.5', '25', '37.5') as $needle) expect(strpos($text, $needle) !== false, 'XLS export lost ' . $needle);
expect($code === 0 && !core_Locks::$held, 'XLS export failed or left locks');
$results['export.csv'] = array('xls' => $xls, 'pdf' => $pdf, 'text' => $text);
echo "CSV -> XLS -> PDF: OK\n";
if ($argv[1] !== '3.0b4' || defined('TEST_GUARDED_OFFICE')) {
    expect(docoffice_Office::$prepared === 0 && docoffice_Office::$count === 0, 'Conversion changed the shared Office lifecycle');
}
if ($argv[1] === 'unoserver') {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAAGElEQVR4nGMQSdmHFX3AgRhGNYxqGL4aAORjpBCFRWivAAAAAElFTkSuQmCC');
    $html = str_replace('</body>', '<img src="data:image/png;base64,' . base64_encode($png) . '"></body>', file_get_contents($argv[2] . '/invoice.html'));
    $source = $argv[2] . "/Формуляр ' тест.htm";
    file_put_contents($source, $html);
    $docx = $converter::convertDoc($source, 'docx', array('asynch' => false, 'callBack' => ''));
    $zip = new ZipArchive();
    expect($zip->open($docx) === true, 'Missing DOCX package');
    $body = $zip->getFromName('word/document.xml');
    expect(is_string($body), 'Missing Word document');
    foreach (array('Тестова фактура', 'България', 'София', '00123', '37,50', 'EUR') as $needle) {
        expect(strpos($body, $needle) !== false, 'HTML -> DOCX lost ' . $needle);
    }
    expect(strpos($body, '<w:tbl>') !== false, 'HTML -> DOCX lost the table');
    $imageFound = false;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        if (strpos($zip->getNameIndex($i), 'word/media/') === 0 && $zip->getFromIndex($i) === $png) $imageFound = true;
    }
    $zip->close();
    expect($imageFound, 'HTML -> DOCX changed or lost the embedded PNG');
    $returned = $converter::convertDoc($docx, 'html', array('asynch' => false, 'callBack' => ''));
    expect(is_file($returned) && strpos(file_get_contents($returned), '00123') !== false, 'DOCX -> HTML lost the text');
    $imageFound = false;
    foreach (glob(dirname($returned) . '/*.png') as $image) {
        if (file_get_contents($image) === $png) $imageFound = true;
    }
    expect($imageFound && !core_Locks::$held, 'DOCX -> HTML lost the PNG or left locks');
    $results['htmlToDocx'] = array('source' => $source, 'docx' => $docx, 'returnedHtml' => $returned);
    echo "HTML -> DOCX -> HTML: text, table and exact PNG OK\n";
}
if (empty($argv[3])) {
    fconv_Script::$fail = true;
    expect($converter::convertDoc($csv, 'xls', array('asynch' => false)) === null, 'Failed launch must not return a file');
    expect(fileman_Indexes::$errors === 1 && !core_Locks::$held, 'Failed launch must record an error and release locks');
}
file_put_contents($argv[2] . '/results.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo 'PHP ' . PHP_VERSION . '; ' . $converter . ' ' . $argv[1] . "; OK\n";
