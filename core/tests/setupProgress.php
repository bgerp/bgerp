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
class core_Session { public static $mute; }
class Debug { public static function log($message) {} }
function gitCurrentBranch($path, &$log) { return BGERP_GIT_BRANCH; }
function gitHasNewVersion($path, &$log, $branch) { return !empty($GLOBALS['newVersion']); }
function dataBaseStat() { return array(500, 300000); }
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
if (in_array('--html', $argv, true)) {
    // Реалният формат на checkConfig() за webkittopdf и за услуга без токен.
    $chunks[] = "<ul><li class='debug-warning' style='color: red;'>|*<li class='red'>wkhtmltopdf |не е инсталиран|*</li></li>"
        . "<li class='debug-warning'>Не е настроен токен|*!</li></ul>";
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
checkProgress(strpos($html, "document.cookie = 'setup=;") !== false, 'Cleanup must remain independent of the log');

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

echo "OK: {$checks} isolated setup progress checks\n";
