<?php

/**
 * Изолирана проверка на изгледа за инициализация. С --html извежда пример за браузър.
 */
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$source = file_get_contents(dirname(__DIR__) . '/Setup.inc.php');
function setupSection($from, $to)
{
    global $source;
    $start = strpos($source, $from);
    $end = $start !== false ? strpos($source, $to, $start) : false;
    if ($end === false) throw new RuntimeException("Missing section: {$from}");

    return substr($source, $start, $end - $start);
}

// Само визуализацията и HTML помощниците. Без bootstrap, Git, ключалки и база данни.
eval(setupSection('function linksToHtml(', 'function gitExec('));
eval(setupSection('function addParams(', 'function checkoutMaxVersion('));
eval(setupSection('function showSetupProgress(', 'function lockSetupWorker('));
$view = setupSection("if (\$step == 'setup') {", '    setupUnlock();');
$view = str_replace(array('sleep(2);', 'sleep(1);'), '', $view) . '}';
define('BGERP_GIT_BRANCH', 'dev');
define('EF_APP_PATH', '/fixture');
define('EF_SETUP_LOG_PATH', sys_get_temp_dir() . '/setup-progress-' . bin2hex(random_bytes(12)));
register_shutdown_function(function () {
    if (is_file(EF_SETUP_LOG_PATH . '.rows')) unlink(EF_SETUP_LOG_PATH . '.rows');
});
class core_Session { public static $mute; }
class core_SystemLock
{
    static function getLockInfo() { return array(time() - 65, 120, 'Зареждане на данни · demo </script>'); }
}
class Debug { public static function log($message) {} }
function gitCurrentBranch($path, &$log) { return BGERP_GIT_BRANCH; }
function gitHasNewVersion($path, &$log, $branch) { return !empty($GLOBALS['newVersion']); }
function setupProcess() { return !empty($GLOBALS['parts']); }
function readSetupResult() { return count($GLOBALS['parts']) > 1 ? 'running' : $GLOBALS['workerResult']; }
function readSetupLog() { return array_shift($GLOBALS['parts']); }
function contentFlush($content) { $GLOBALS['output'] .= $content; }

function renderProgress($chunks, $state)
{
    global $view, $parts, $workerResult, $output;
    $parts = $chunks;
    $workerResult = $state;
    $output = '';
    $step = 'setup';
    $selfUrl = 'https://example.invalid:8443/site/?SetupKey=demo&step=setup';
    $appUri = 'https://example.invalid:8443/site/';
    $texts = array();
    eval(setupSection("\$texts['styles'] =", "\$texts['scripts'] ="));
    eval($view);

    return $output;
}

$checks = 0;
function checkProgress($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}

$normal = "<h2>Инсталиране на core ...</h2><li class='debug-notice'>Обновен клас</li>";
$warning = '<li class="debug-warning">Липсва <b>настройка</b>.<br>Проверете пакета.</li>';
$error = "<h3 class='debug-error'>Неуспешна миграция на 'example'.</h3>";
$chunks = array($normal . $warning, '', str_repeat($normal, 20), $error);
$missing = "<li style='color:red;'>Деактивиран беше класа seo_Visits защото липсва кода му.</li>";
$legacy = $missing . '<li class="red">VAPID</li><li style="color: orange;">Община</li>';
$changes = "<li class='debug-new'>Нова таблица</li><li style='color:green;'>Нов запис</li>"
    . "<li class='debug-update'>Променено поле <span style='color:#007733;'>INT</span></li>";
if (in_array('--html', $argv, true)) {
    // Реалният формат на checkConfig() за webkittopdf и за услуга без токен.
    $chunks[] = "<ul><li class='debug-warning' style='color: red;'>|*<li class='red'>wkhtmltopdf |не е инсталиран|*</li></li>"
        . "<li class='debug-warning'>Не е настроен токен|*!</li></ul>";
    $chunks[] = $changes . $legacy;
    file_put_contents(EF_SETUP_LOG_PATH . '.rows', 45);
    echo renderProgress($chunks, 'failed');
    exit;
}

$html = renderProgress($chunks, 'failed');
preg_match_all('/part\.innerHTML = (.+);/', $html, $matches);
$entries = array_map('json_decode', $matches[1]);
checkProgress($entries === array_values(array_filter($chunks)), 'Render each non-empty chunk once, including the last error');
checkProgress(strpos($html, "id='success'") === false && strpos($html, "'100%'") === false, 'Failure must not show success or 100%');
$plain = preg_replace('~<script>.*?</script>~s', '', $html);
checkProgress(strpos($plain, 'step=3') !== false && substr_count($plain, "target='_parent'") === 2, 'Retry and exit links must work without the log script');
checkProgress(strpos($plain, 'step=start') === false, 'Viewer must not launch another worker');
checkProgress(substr_count($plain, 'id="copyErrors"') === 1 && strpos($plain, 'type="button" id="copyErrors" aria-controls="errors"') !== false, 'One non-submitting button for the complete error list');
checkProgress(strpos($html, "document.cookie = 'setup=;") !== false, 'Cleanup must remain independent of the log');
checkProgress(strpos($html, 'Инициализацията е прекъсната') !== false, 'Explain an interrupted worker');
$html = renderProgress(array($normal, $error), 'partial');
checkProgress(strpos($html, 'Инициализацията завърши с грешки') !== false && strpos($html, "'100%'") === false && strpos($html, 'step=3') !== false, 'Distinguish a completed pass with errors and keep retry available');

$html = renderProgress(array($warning, $normal), 'success');
checkProgress(strpos($html, "class='wrn'") !== false && strpos($html, "id='success'") === false, 'Keep warnings after a later ordinary chunk');
$html = renderProgress(array($normal, $error), 'success');
checkProgress(strpos($html, "class='wrn'") !== false, 'An error in the final chunk must be reported');
$html = renderProgress(array($normal), 'success');
checkProgress(strpos($html, "id='success'") !== false && strpos($html, "'100%'") !== false, 'Notices alone do not indicate failure');
$newVersion = true;
$html = renderProgress(array($normal), 'success');
checkProgress(strpos($html, '?SetupKey=demo&amp;step=2&amp;update=all') !== false, 'Final update link must replace the progress step');
$html = renderProgress(array("<li>\"</script><script>unexpected()</script>\xFF</li>"), 'failed');
checkProgress(strpos($html, '<script>unexpected()') === false && strpos($html, 'unexpected()') !== false, 'Keep malformed text inside the log');

$html = renderProgress(array('<li>Начало</li>', '', '', '', '<li>Край</li>'), 'success');
checkProgress(substr_count($html, 'window.setupPulse = Date.now()') === 4, 'Keep the connection alive even without new log entries');
checkProgress(strpos($html, 'Зареждане на данни · demo') !== false && strpos($html, 'demo </script>') === false, 'Show current operation as text');
checkProgress(substr_count($html, 'part.innerHTML = ') === 2 && strpos($html, "'100%'") !== false, 'Quiet reads add no log rows and allow completion');

$html = renderProgress(array($missing), 'success');
checkProgress(strpos($html, "class='wrn'") !== false && strpos($html, 'seo_Visits') !== false, 'Legacy red row prevents an unqualified success');
checkProgress(substr_count(setupLogClasses($legacy), 'debug-error') === 2 && substr_count(setupLogClasses($legacy), 'debug-warning') === 1, 'Legacy colors and classes');
checkProgress(substr_count(setupLogClasses($changes), 'debug-update') === 2, 'One change per message, including legacy green rows');
$checked = "<li class='debug-warning' style='color: red;'>Внимание</li><li style='background-color: red;'>Фон</li>";
checkProgress(setupLogClasses($checked) === $checked, 'Never promote a warning or a background color to an error');
$file = EF_SETUP_LOG_PATH . '.rows';
file_put_contents($file, 200);
$rows = str_repeat('<li>Ред</li>', 50);
$html = renderProgress(array('', $rows, '', $rows, $rows . $rows . $rows), 'failed');
preg_match_all("~style.width = '([0-9]+)%'~", $html, $progress);
checkProgress($progress[1] === array('24', '49', '98'), 'Count actual rows, ignore empty reads and cap progress before confirmation');
checkProgress(file_get_contents($file) === '200', 'A failed initialization must not change the estimate');
renderProgress(array($rows, $rows), 'success');
checkProgress(file_get_contents($file) === '100', 'Use the previous completed log length');
$html = renderProgress(array($rows, $rows), 'success');
preg_match_all("~style.width = '([0-9]+)%'~", $html, $progress);
checkProgress($progress[1] === array('49', '98', '100'), 'Previous length is used before 100 percent');
file_put_contents($file, 'invalid');
$html = renderProgress(array($rows), 'failed');
checkProgress(strpos($html, "'98%'") === false && strpos($html, "'100%'") === false, 'A missing estimate cannot start at the end');

echo "OK: {$checks} isolated setup progress checks\n";
