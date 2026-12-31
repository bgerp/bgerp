<?php

/**
 * Пълен цикъл на инсталиране на пакети и повторения с изолирани модели и без база.
 */
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
define('EF_TEMP_PATH', sys_get_temp_dir() . '/bgerp-setup-' . bin2hex(random_bytes(8)));
mkdir(EF_TEMP_PATH);
define('EF_SETUP_LOG_PATH', EF_TEMP_PATH . '/setup.html');
register_shutdown_function(function () {
    foreach (glob(EF_TEMP_PATH . '/*.html') as $path) unlink($path);
    foreach (array('.lock', '.result') as $suffix) {
        if (is_file(EF_SETUP_LOG_PATH . $suffix)) unlink(EF_SETUP_LOG_PATH . $suffix);
    }
    rmdir(EF_TEMP_PATH);
});
$checks = 0;
function checkSetup($ok, $message)
{
    if (!$ok) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function countR($items) { return count($items); }
function reportException($error) {}
class core_exception_Expect extends ErrorException {}
class core_exception_Redirect extends Exception {}
class dt { const SECONDS_IN_MONTH = 2592000; }
class arr
{
    static function make($values, $assoc = false)
    {
        if (is_array($values)) return $values;
        $result = array();
        foreach (explode(',', $values) as $item) {
            $parts = explode('=', trim($item), 2);
            if ($assoc) $result[$parts[0]] = $parts[1] ?? $parts[0];
            else $result[] = $parts[0];
        }
        return $result;
    }
}
define('BGERP_GIT_BRANCH', 'dev');
require dirname(__DIR__) . '/Debug.class.php';
core_ProtoSetup::$dbInit = 'update';
class core_Setup
{
    const CURRENT_VERSION = 'v26.08';
    static $fail;
    function install()
    {
        if (self::$fail) throw new RuntimeException('core <error>');
        return 'core';
    }
}
class core_App
{
    static $repos = array();
    static function getRepos() { return self::$repos; }
    static $limits = array();
    static function setTimeLimit($limit) { self::$limits[] = $limit; }
}
class core_Updates { static function getNewVersionTag() { return 'v26.08'; } }
class Debug
{
    static $isLogging;
    static function startTimer($label) {}
    static function stopTimer($label) {}
}
class core_Plugins { static function getMissingRes() { return ''; } }
class core_Db { static $sqlLogEnebled; }
class core_Cache { static $stopCaching; }
class core_SystemLock
{
    static function block($text) {}
    static function remove() {}
}
class Request { static function get($name) { return false; } }
class ht
{
    static function mixedToHtml($trace)
    {
        foreach ($trace as $frame) {
            if (isset($frame['args']) || isset($frame['object'])) throw new RuntimeException('Unexpected arguments in setup log');
        }
        return 'fixture';
    }
}
class core_Users
{
    static $depth = 0;
    static function forceSystemUser() { self::$depth++; }
    static function cancelSystemUser() { self::$depth--; }
    static function rebuildRoles() {}
}
class core_Classes
{
    static function add($name) {}
    static function rebuild() {}
}
class core_Cron
{
    static function cleanRecords() {}
    static function addOnce($rec) {}
}
class core_Roles
{
    static function rebuildRoles() {}
    static function addOnce($role) {}
}
class bgerp_data_Translations { static function loadData() {} }
class SetupStub
{
    public $deleteNotInstalledMenu;
    function getConstCnt() { return 0; }
    function repair() {}
    function setupMVC() {}
    function eraseFull() {}
    function createBucket(...$args) {}
    function installPlugin(...$args) {}
    function getQuery() { return new SetupQuery(array()); }
}
class SetupQuery
{
    public $names;
    function __construct($names) { $this->names = $names; }
    function where($condition) {}
    function show($fields) {}
    function fetch() { return $this->names ? (object) array('name' => array_shift($this->names)) : false; }
}
class core_Manager
{
    public $alreadySetup = array();
    static $versionWritten;
    static $active = array('extra');
    static function fetch($where) { return false; }
    static function count() { return 30; }
    static function getQuery() { return new SetupQuery(self::$active); }
    static function save($rec)
    {
        if (isset($rec->configData)) self::$versionWritten = unserialize($rec->configData)['CORE_LAST_DB_VERSION'];
        return 1;
    }
}
class cls
{
    static $models = array();
    static function &get($name, $args = null)
    {
        if (!isset(self::$models[$name])) self::$models[$name] = new SetupStub();
        return self::$models[$name];
    }
    static function load($name, $silent) { return isset(self::$models[$name]); }
}
class SetupPackage
{
    public $version = 1, $depends, $startAct, $startCtr, $info = 'fixture';
    public $calls = array('install' => 0, 'load' => 0, 'load2' => 0), $fail = '', $attempts = 0;
    function getConfigDescription() { return array(); }
    function install() { $this->run('install'); }
    function loadSetupData($itr = '') { $this->run('load' . $itr); }
    function run($phase)
    {
        $this->calls[$phase]++;
        if ($this->fail === $phase && $this->calls[$phase] <= $this->attempts) throw new core_exception_Expect('fixture ' . $phase);
    }
}
require dirname(__DIR__) . '/Packs.class.php';
require dirname(__DIR__, 2) . '/bgerp/Setup.class.php';
class SetupPackages extends core_Packs
{
    public $removed = array();
    function getAllPacksNamesArr() { return array(); }
    function deinstall($pack) { $this->removed[] = $pack; }
}

$setupFlag = true;
foreach (array('install', 'load', 'load2', 'dependency') as $phase) {
    foreach (array(0, 1, 5) as $attempts) {
        cls::$models = array();
        core_ProtoSetup::$setupFailed = false;
        core_Manager::$versionWritten = null;
        $packs = cls::$models['core_Packs'] = new SetupPackages();
        $extra = cls::$models['extra_Setup'] = new SetupPackage();
        $dependency = cls::$models['dep_Setup'] = new SetupPackage();
        $extra->depends = 'dep=1';
        $target = $phase === 'dependency' ? $dependency : $extra;
        $stage = $phase === 'dependency' ? 'install' : $phase;
        $target->fail = $stage;
        $target->attempts = $attempts;
        $result = (new bgerp_Setup())->install();
        $failed = $attempts === 5;
        checkSetup($target->calls[$stage] === min(5, $attempts + 1), "Retry {$phase} {$attempts}");
        checkSetup(core_ProtoSetup::$setupFailed === $failed, "Failure state {$phase} {$attempts}");
        checkSetup(core_Manager::$versionWritten === ($failed ? null : 'v26.08'), "Database version {$phase} {$attempts}");
        checkSetup((strpos($result, 'debug-error') !== false) === $failed, 'Only persistent errors remain');
        checkSetup(core_Users::$depth === 0, 'Balanced system user after retries');
        if (!$failed) checkSetup($extra->calls['load2'] > 0, 'Active package with no default theme extensions');
        if ($stage === 'load') checkSetup($extra->calls['load2'] === min(5, $attempts + 1), 'Run the second load even after a failed first one');
        if ($failed && $stage === 'install') checkSetup(!$extra->calls['load'], 'No data loading on failed installation');
    }
}
// Грешка в PHP в среден пакет не прекъсва следващия и не записва грешна версия на базата.
class BrokenSetupPackage extends SetupPackage
{
    public $redirect = false;
    function run($phase)
    {
        $this->calls[$phase]++;
        if ($phase !== $this->fail || $this->calls[$phase] > $this->attempts) return;
        if ($this->redirect) throw new core_exception_Redirect();
        throw new TypeError('Expected <number>');
    }
}
foreach (array('install', 'load', 'load2') as $phase) {
    foreach (array(1, 5) as $attempts) {
        cls::$models = array();
        core_ProtoSetup::$setupFailed = false;
        core_Manager::$versionWritten = null;
        $packs = cls::$models['core_Packs'] = new SetupPackages();
        $bad = cls::$models['log_Setup'] = new BrokenSetupPackage();
        $next = cls::$models['fileman_Setup'] = new SetupPackage();
        $bad->fail = $phase;
        $bad->attempts = $attempts;
        $result = (new bgerp_Setup())->install();
        $failed = $attempts === 5;
        checkSetup($next->calls['install'] === 1 && $next->calls['load2'] === min(5, $attempts + 1), 'Keep both data passes for other packages');
        checkSetup(core_ProtoSetup::$setupFailed === $failed && core_Manager::$versionWritten === ($failed ? null : 'v26.08'), 'TypeError status and version');
        checkSetup((strpos($result, 'TypeError: Expected &lt;number&gt;') !== false) === $failed, 'Escape final errors, drop resolved ones');
        checkSetup(core_Users::$depth === 0, 'Release system user after TypeError');
    }
    $bad->redirect = true;
    $bad->attempts = 100;
    cls::$models['core_Packs'] = new SetupPackages();
    try {
        (new bgerp_Setup())->install();
        throw new RuntimeException('Swallowed redirect');
    } catch (core_exception_Redirect $redirect) {
        checkSetup(core_Users::$depth === 0, 'Propagate redirects without leaking system user');
    }
}
core_ProtoSetup::$setupFailed = false;
core_App::$repos = array(EF_TEMP_PATH . '/missing' => 'master');
$packs->loadSetupData();
checkSetup(core_ProtoSetup::$setupFailed && !$packs->removed, 'Unavailable repository must not cause package removal');
core_App::$repos = array(EF_TEMP_PATH => 'master');
$packs->loadSetupData();
checkSetup($packs->removed === array('extra'), 'Keep intentional package removal');

// Записът на настройки пуска init с кратък отговор, включително за потребител с debug.
class SetupWithWarning extends SetupPackage
{
    public $setupWarnings = array(), $warn = true;
    function install()
    {
        if ($this->warn) $this->setupWarnings[] = 'Deferred migration';
    }
}
$setupFlag = core_ProtoSetup::$setupFailed = false;
$notice = cls::$models['notice_Setup'] = new SetupWithWarning();
$short = (new SetupPackages())->setupPack('notice', 0, true, true, false);
checkSetup(strpos($short, 'Deferred migration') !== false && strpos($short, 'debug-warning') !== false, 'Show migration warning after saving settings');
$notice->warn = false;
$short = (new SetupPackages())->setupPack('notice', 0, true, true, false);
checkSetup(strpos($short, 'Успешна') !== false && strpos($short, 'Deferred migration') === false, 'Do not reuse previous warnings');

class SetupWithData extends SetupPackage
{
    function loadSetupData($itr = '') { return '<li>Data pass ' . ($itr ?: 1) . '</li>'; }
}
cls::$models['sample_Setup'] = new SetupWithData();
$installer = new bgerp_Setup();
$errors = array();
$html = '';
core_App::$limits = array();
file_put_contents(EF_SETUP_LOG_PATH, '');
$installer->loadSetupDataProc('sample', $errors, $html);
checkSetup(strpos($html, 'Data pass 1') !== false && file_get_contents(EF_SETUP_LOG_PATH) === '' && !core_App::$limits, 'Standalone setup keeps its return value and time limit');
$setupFlag = true;
$html = '';
$installer->loadSetupDataProc('sample', $errors, $html);
checkSetup(strpos(file_get_contents(EF_SETUP_LOG_PATH), 'Data pass 1') !== false, 'First pass is visible before the second starts');
$installer->loadSetupDataProc('sample', $errors, $html, '2');
checkSetup(substr_count(file_get_contents(EF_SETUP_LOG_PATH), 'Data pass') === 2 && $html === '' && !$errors, 'Stream both passes once');
checkSetup(core_App::$limits === array(400, 400), 'Renew the per-package budget in both passes');
$setupFlag = false;

$source = file_get_contents(dirname(__DIR__) . '/Setup.inc.php');
$begin = strpos($source, 'function lockSetupWorker(');
$end = strpos($source, 'function setupLock()', $begin);
eval(substr($source, $begin, $end - $begin));
define('SETUP_LOCK_PERIOD', 240);
// При нестандартен порт адресът за стартиране трябва да остане относителен.
$begin = strpos($source, 'function addParams(');
$end = strpos($source, 'function checkoutMaxVersion(', $begin);
eval(substr($source, $begin, $end - $begin));
$begin = strpos($source, 'if ($step == 5) {');
$end = strpos($source, "if (\$step == 'setup')", $begin);
$setupWorker = lockSetupWorker();
$step = 5;
$selfUrl = $localUrl = 'https://example.invalid:8443/site/setup?SetupKey=abc&step=5&update=all';
$texts = array();
$layout = '<!-- filled_with_start_initialization_JS --!>';
eval(substr($source, $begin, $end - $begin));
checkSetup(strpos($layout, '"?SetupKey=abc&step=start&update=all"') !== false && strpos($layout, ':8443') === false, 'Start in the current browser origin on a custom port');
checkSetup(strpos($texts['body'], '?SetupKey=abc&amp;step=setup&amp;update=all') !== false, 'Preserve setup parameters in progress view');
checkSetup(readSetupResult() === 'pending' && !is_resource($setupWorker), 'Ready for worker after preparing the two URLs');
checkSetup(readSetupLog() === '', 'A new run starts without the previous journal');
file_put_contents(EF_SETUP_LOG_PATH, 'first', LOCK_EX);
$offset = 0;
checkSetup(readSetupLog($offset) === 'first' && readSetupLog($offset) === '', 'Read each log fragment once per viewer');
file_put_contents(EF_SETUP_LOG_PATH, 'last', FILE_APPEND | LOCK_EX);
checkSetup(readSetupLog($offset) === 'last', 'Keep the last log entry');
$reconnect = 0;
checkSetup(readSetupLog($reconnect) === 'firstlast' && readSetupLog($offset) === '', 'Reconnecting replays the journal without disturbing an active viewer');
$setupWorker = lockSetupWorker();
$selfUrl = 'https://example.invalid:8443/site/?setupAccess=1&step=5';
$setupCsrf = 'fixture';
$texts = array();
$layout = '<!-- filled_with_start_initialization_JS --!>';
eval(substr($source, $begin, $end - $begin));
checkSetup(substr_count($layout, 'step=start') === 1 && strpos($layout, "xmlHttp.open('POST'") !== false && strpos($layout, "setupCsrf: 'fixture'") !== false, 'Authenticated start is still a single protected POST');
checkSetup(strpos($texts['body'], '?setupAccess=1&amp;step=setup') !== false && readSetupLog() === '', 'Only the read-only progress view goes in the frame');
$setupCsrf = null;
file_put_contents(EF_SETUP_LOG_PATH . '.result', 'pending');
checkSetup(readSetupResult() === 'pending', 'Allow the worker to start');
touch(EF_SETUP_LOG_PATH . '.result', time() - 250);
clearstatcache();
checkSetup(readSetupResult() === 'failed', 'Report missing worker');
file_put_contents(EF_SETUP_LOG_PATH . '.result', 'running');
checkSetup(readSetupResult() === 'failed', 'Interrupted worker cannot look successful or hang');
$worker = lockSetupWorker();
checkSetup(readSetupResult() === 'running', 'Keep waiting for a running worker');
checkSetup($worker && !lockSetupWorker(), 'Only one update worker may run');
if (DIRECTORY_SEPARATOR === '/') {
    // Програма, останала да работи след инициализацията, не бива да спира следващата
    pclose(popen('nohup sleep 5 > /dev/null 2>&1 &', 'r'));
    fclose($worker);
    $worker = lockSetupWorker();
    checkSetup(is_resource($worker), 'Background program must not keep the update lock');
}
if (DIRECTORY_SEPARATOR === '/') {
    // Дори програма да е наследила файла, изричното отключване го освобождава
    fclose($worker);
    $worker = fopen(EF_SETUP_LOG_PATH . '.lock', 'c');
    flock($worker, LOCK_EX);
    pclose(popen('nohup sleep 5 > /dev/null 2>&1 &', 'r'));
    releaseSetupWorker($worker);
    $worker = lockSetupWorker();
    checkSetup(is_resource($worker), 'Explicit unlock must work with an inherited file');
}
releaseSetupWorker($worker);
function setupUnlock() {}
$begin = strpos($source, 'function setupRecoverySettings()');
$end = strpos($source, 'function gitSetBranch(', $begin);
eval(substr($source, $begin, $end - $begin));
$begin = strpos($source, '    $setupFlag = true;', strpos($source, "if (\$step == 'start')"));
$end = strpos($source, '    shutdown();', $begin);
$workerSource = substr($source, $begin, $end - $begin);
$begin = strpos($source, '    if (!$completed) {');
$end = strpos($source, '    $links = array();', $begin);
$summarySource = substr($source, $begin, $end - $begin);
function contentFlush($text) { $GLOBALS['summary'] .= $text; }
foreach (array('ok', 'core', 'package', 'migration', 'warning') as $case) {
    $setupWorker = lockSetupWorker();
    checkSetup(is_resource($setupWorker), 'Worker must release its lock');
    cls::$models['core_Packs'] = new SetupPackages();
    $main = cls::$models['bgerp_Setup'] = new SetupPackage();
    if ($case === 'package') {
        $main->fail = 'install';
        $main->attempts = 1;
    }
    core_ProtoSetup::$setupFailed = $case === 'migration';
    core_Setup::$fail = $case === 'core';
    eval($workerSource);
    $completed = readSetupResult() === 'success';
    if ($case === 'migration') checkSetup(readSetupResult() === 'partial', 'A failed migration is not an interrupted worker');
    if ($case === 'core') checkSetup(readSetupResult() === 'failed', 'A stopped worker must not report a finished package pass');
    $hasNotices = $case === 'warning';
    $summary = '';
    eval($summarySource);
    checkSetup($completed === in_array($case, array('ok', 'warning'), true), 'Correct worker result for ' . $case);
    checkSetup((strpos($summary, "id='success'") !== false) === ($case === 'ok'), 'No false success on ' . $case);
    checkSetup(!is_resource($setupWorker) && !$setupFlag && !core_Users::$depth, 'Worker must clean up on ' . $case);
    $log = readSetupLog();
    if ($case === 'core') {
        checkSetup(!$main->calls['install'] && strpos($log, '&lt;error&gt;') !== false, 'Stop after core failure and escape message');
    }
}

// Реално предупреждение (PHP 8) или известие (PHP 7), а не изрично хвърлено изключение.
class UndefinedVariableSetup extends SetupPackage
{
    public $warningLine;
    function run($phase)
    {
        $this->calls[$phase]++;
        if ($phase === $this->fail && $this->calls[$phase] <= $this->attempts) {
            $this->warningLine = __LINE__ + 1;
            if ($hasProductFiles) throw new LogicException('Unreachable');
        }
    }
}
class FollowingSetup extends SetupPackage
{
    public $sawFailure = false;
    function run($phase)
    {
        parent::run($phase);
        if (strpos(file_get_contents(EF_SETUP_LOG_PATH), 'hasProductFiles') !== false) $this->sawFailure = true;
    }
}

core_Manager::$active = array('ai', 'extra');
set_error_handler(array('core_Debug', 'errorHandler'));
try {
    foreach (array('install', 'load', 'load2') as $phase) {
        foreach (array(1, 5) as $attempts) {
            $setupWorker = lockSetupWorker();
            file_put_contents(EF_SETUP_LOG_PATH, '');
            cls::$models = array('core_Packs' => new SetupPackages(), 'bgerp_Setup' => new bgerp_Setup());
            $bad = cls::$models['ai_Setup'] = new UndefinedVariableSetup();
            $next = cls::$models['extra_Setup'] = new FollowingSetup();
            $bad->fail = $phase;
            $bad->attempts = $attempts;
            core_Manager::$versionWritten = null;
            core_ProtoSetup::$setupFailed = false;
            eval($workerSource);
            $log = readSetupLog();
            $failed = $attempts === 5;
            $stage = $phase === 'install' ? 'инсталиране' : 'зареждане на данни, етап ' . ($phase === 'load' ? 1 : 2);
            checkSetup($next->sawFailure && $next->calls['load2'] > 0, 'Next package runs and can see the first diagnostic in the journal');
            checkSetup($bad->calls[$phase] === min(5, $attempts + 1), 'Keep package retries for PHP warnings');
            checkSetup(strpos($log, 'Пакет <b>ai</b>') !== false && strpos($log, $stage) !== false, 'Identify package and phase');
            checkSetup(strpos($log, 'Undefined variable') !== false && strpos($log, 'tests/upgradePackages.php:' . $bad->warningLine) !== false, 'Show PHP message, file and line');
            checkSetup(substr_count($log, 'debug-error') === ($failed ? 1 : 0), 'Report only unresolved PHP warnings as errors, once');
            checkSetup(readSetupResult() === ($failed ? 'partial' : 'success') && core_Manager::$versionWritten === ($failed ? null : 'v26.08'), 'Record version only after success');
            checkSetup(!is_resource($setupWorker) && !$setupFlag && !core_Users::$depth, 'Worker lock and system user released');
        }
    }
    $setupFlag = true;
    $ignored = @$maskedVariable;
    checkSetup($ignored === null, 'Suppressed PHP notices stay suppressed');
    $setupFlag = false;
} finally {
    restore_error_handler();
}

echo "OK: {$checks} package setup checks\n";
