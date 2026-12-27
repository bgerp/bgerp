<?php

/**
 * Изолирани проверки на заключването и лога при обновяване, без Git, bootstrap и база.
 *
 * @category tests
 * @package core
 * @author Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license GPL 3
 * @since v 0.1
 */
if (PHP_SAPI !== 'cli') exit("Run this regression test from CLI.\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$source = file_get_contents(dirname(__DIR__) . '/Setup.inc.php');
$start = strpos($source, '// Стъпка 2: Обновяване');
$end = strpos($source, '// Ако се намираме на стъпка 3: Проверки');
if ($start === false || $end === false || $end <= $start) throw new RuntimeException('Missing update section');
$updateSource = substr($source, $start, $end - $start);

// Извличаме само безопасните HTML помощници, без изпълнение на setup скрипта.
$helpers = array('linksToHtml', 'logToHtml', 'addParams');
$tokens = token_get_all($source);
for ($i = 0, $count = count($tokens); $i < $count; $i++) {
    if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) continue;
    $first = $i;
    do { $i++; } while (is_array($tokens[$i]) && $tokens[$i][0] === T_WHITESPACE);
    if (!is_array($tokens[$i]) || !in_array($tokens[$i][1], $helpers, true)) continue;
    $name = $tokens[$i][1];
    $body = '';
    $depth = 0;
    $opened = false;
    for ($i = $first; $i < $count; $i++) {
        $token = $tokens[$i];
        $body .= is_array($token) ? $token[1] : $token;
        if ($token === '{' || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
            $depth++;
            $opened = true;
        }
        if ($token === '}' && --$depth === 0 && $opened) break;
    }
    eval($body);
    $helpers = array_values(array_diff($helpers, array($name)));
}
if ($helpers) throw new RuntimeException('Missing HTML helpers');

define('BGERP_SYSTEM_LOCK_TIME', 120);
define('EF_APP_PATH', '/fixtures/bgerp');
class core_App
{
    public static $repos = array('/fixtures/private_a' => 'dev', '/fixtures/private_b' => 'dev', '/fixtures/bgerp' => 'dev');
    public static function getRepos() { return self::$repos; }
}
class core_Updates { public static function getNewVersionTag() { return false; } }
class core_Packs
{
    public static $firstSetup = false;
    public static function isFirstSetup() { return self::$firstSetup; }
    public static function logWrite($message) { log_Data::$pending[] = $message; recordUpdateCall('audit', $message); }
}
class log_Data
{
    public static $pending = array();
    public static $saved = array();
    public static function flush()
    {
        self::$saved = array_merge(self::$saved, self::$pending);
        self::$pending = array();
        recordUpdateCall('flush', null);
    }
}
class core_SystemLock
{
    public static $locked = false;
    public static function block($message, $seconds = BGERP_SYSTEM_LOCK_TIME) { self::$locked = true; recordUpdateCall('lock', $seconds); }
    public static function remove() { self::$locked = false; recordUpdateCall('unlock', null); }
}
function recordUpdateCall($operation, $value) { $GLOBALS['updateCalls'][] = array($operation, $value); }
function gitCurrentBranch($path, &$log) { return 'old-branch'; }
function gitLastCommitDate($path, &$log) { return '2026-01-01'; }
function gitSetBranch($path, &$log, $branch) { recordUpdateCall('switch', $path); return ($GLOBALS['failingUpdateOperation'] ?? null) !== 'switch'; }
function gitPullRepo($path, &$log, $branch, $revision)
{
    if ($revision !== sha1($path)) throw new RuntimeException('Unexpected revision');
    recordUpdateCall('pull', $path);
    return $GLOBALS['failingUpdateOperation'] !== 'pull'
        && !($GLOBALS['failingUpdateOperation'] === 'second' && $path === '/fixtures/private_b');
}
function gitRevertRepo($path, &$log) { recordUpdateCall('revert', $path); return true; }
function gitHasChanges($path, &$log)
{
    if ($path === '/fixtures/private_b') {
        if ($GLOBALS['failingUpdateOperation'] === 'status') return null;
        if ($GLOBALS['failingUpdateOperation'] === 'modified') return true;
    }
    return false;
}
function gitHasNewVersion($path, &$log, $branch, &$revision = null)
{
    recordUpdateCall('check', $path);
    if ($GLOBALS['failingUpdateOperation'] === 'fetch' && $path === '/fixtures/private_b') return null;
    $revision = sha1($path);
    return true;
}
function checkoutMaxVersion(&$log) { recordUpdateCall('release', null); return $GLOBALS['failingUpdateOperation'] !== 'release'; }

function runUpdateCase($request, $alreadyLocked = false, $failingOperation = null)
{
    global $updateSource, $updateCalls;
    $_GET = $request;
    $updateCalls = array();
    $GLOBALS['failingUpdateOperation'] = $failingOperation;
    log_Data::$pending = log_Data::$saved = array();
    core_SystemLock::$locked = $alreadyLocked;
    $step = 2;
    $links = $texts = array();
    $selfUrl = 'https://example.invalid/setup?step=2&' . http_build_query($request);
    $nextUrl = 'https://example.invalid/setup?step=3';
    eval($updateSource);

    return array('calls' => $updateCalls, 'html' => $texts['body'] ?? '', 'locked' => core_SystemLock::$locked, 'audit' => log_Data::$saved);
}
function updateCallsOf($result, $operation)
{
    $values = array();
    foreach ($result['calls'] as $call) if ($call[0] === $operation) $values[] = $call[1];
    return $values;
}
$checks = 0;
function checkUpdate($condition, $message)
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}

// Прегледът съдържа само синтетични адреси и реално генерираните HTML и JavaScript.
if (in_array('--html', $argv, true)) {
    $request = array('update' => '');
    if (in_array('--unchecked', $argv, true)) $request['lockUpdate'] = '0';
    $result = runUpdateCase($request);
    $styleStart = strpos($source, "\$texts['styles'] =");
    $styleEnd = strpos($source, "\$texts['scripts'] =");
    if ($styleStart === false || $styleEnd === false) throw new RuntimeException('Missing setup styles');
    $step = 2;
    $texts = array();
    eval(substr($source, $styleStart, $styleEnd - $styleStart));
    echo "<!doctype html><html lang='bg'><head><meta charset='UTF-8'><title>Update lock fixture</title>";
    echo ($texts['styles'] ?? '') . "</head><body class='setup-body'><div class='holder'>";
    echo $result['html'] . '</div></body></html>';
    exit;
}

$defaults = array(array(), array('lockUpdate' => '1'), array('lockUpdate' => ''), array('lockUpdate' => 'false'), array('lockUpdate' => array('0')), array('lockUpdate' => 0));
foreach ($defaults as $request) {
    $result = runUpdateCase($request + array('update' => 'private_a'));
    checkUpdate(updateCallsOf($result, 'lock') === array(7), 'Missing or malformed opt-out must lock');
    checkUpdate(updateCallsOf($result, 'pull') === array('/fixtures/private_a'), 'Only the requested repository is pulled');
    checkUpdate(strpos($result['html'], "checked='checked'") !== false, 'Checkbox defaults to checked');
}
foreach (array('private_a', 'bgerp') as $repository) {
    $result = runUpdateCase(array('update' => $repository, 'lockUpdate' => '0'));
    checkUpdate(updateCallsOf($result, 'lock') === array(), 'Explicit single repository opt-out must skip locking');
    checkUpdate(updateCallsOf($result, 'switch') === array('/fixtures/' . $repository), 'Other repository branches must remain untouched');
    checkUpdate(updateCallsOf($result, 'pull') === array('/fixtures/' . $repository), 'Opt-out pulls only its selected repository');
    checkUpdate(strpos($result['html'], "checked='checked'") === false, 'Checkbox reflects explicit opt-out');
}
$result = runUpdateCase(array('update' => 'all', 'lockUpdate' => '0'));
checkUpdate(count(updateCallsOf($result, 'lock')) === 3, 'Updating all repositories must lock');
checkUpdate(updateCallsOf($result, 'pull') === array_keys(core_App::$repos), 'All repositories are still updated');
foreach (array('revert', 'checkout') as $operation) {
    foreach (array('', 'private_b') as $value) {
        $result = runUpdateCase(array('update' => 'private_a', 'lockUpdate' => '0', $operation => $value));
        checkUpdate(updateCallsOf($result, 'lock') === array(7), 'Combined operation must ignore opt-out');
    }
}
$result = runUpdateCase(array('update' => 'private_a', 'lockUpdate' => '0', 'checkoutMaxVersion' => ''));
checkUpdate(updateCallsOf($result, 'release') === array(null), 'Release switching keeps its existing route');
checkUpdate(updateCallsOf($result, 'pull') === array(), 'Release switching cannot become an unlocked single pull');
foreach (array('', 'unknown', array('private_a')) as $repository) {
    $result = runUpdateCase(array('update' => $repository, 'lockUpdate' => '0'));
    checkUpdate(updateCallsOf($result, 'pull') === array(), 'Invalid targets must not pull repositories');
    checkUpdate(!updateCallsOf($result, 'switch'), 'A check or invalid target must never switch branches');
}
core_App::$repos['/other/private_a'] = 'dev';
$result = runUpdateCase(array('update' => 'private_a', 'lockUpdate' => '0'));
checkUpdate(count(updateCallsOf($result, 'lock')) === 2, 'Ambiguous repository names must retain locking');
unset(core_App::$repos['/other/private_a']);
core_App::$repos['/fixtures/01'] = 'dev';
core_App::$repos['/fixtures/1'] = 'dev';
$result = runUpdateCase(array('update' => '01', 'lockUpdate' => '0'));
checkUpdate(updateCallsOf($result, 'pull') === array('/fixtures/01'), 'Numeric repository names must match exactly');
checkUpdate(updateCallsOf($result, 'switch') === array('/fixtures/01'), 'Numeric target must not switch similarly named repositories');
checkUpdate(updateCallsOf($result, 'lock') === array(), 'Unambiguous numeric repository may opt out');
unset(core_App::$repos['/fixtures/01'], core_App::$repos['/fixtures/1']);
$result = runUpdateCase(array('update' => 'private_a', 'lockUpdate' => '0'), true);
checkUpdate($result['locked'] && updateCallsOf($result, 'unlock') === array(), 'Opt-out must preserve an existing maintenance lock');
$result = runUpdateCase(array());
checkUpdate(updateCallsOf($result, 'lock') === array() && updateCallsOf($result, 'pull') === array(), 'Displaying the update page must not update or lock');
checkUpdate(strpos($result['html'], "id='lockUpdate'") !== false && strpos($result['html'], "id='setupUpdateLinks'") !== false, 'Render checkbox and action container');

$result = runUpdateCase(array('update' => 'all'));
checkUpdate(updateCallsOf($result, 'lock') === array(120, 120, 120), 'Refresh the full maintenance lock for each repository');
checkUpdate(array_column(array_slice($result['calls'], 2, 5), 0) === array('check', 'check', 'check', 'lock', 'switch'), 'Preflight all repositories, then lock before changing the first one');
foreach (array('fetch', 'modified', 'status', 'switch', 'pull', 'second', 'release') as $failure) {
    $request = $failure === 'release' ? array('update' => '', 'checkoutMaxVersion' => '') : array('update' => 'all');
    $result = runUpdateCase($request, false, $failure);
    checkUpdate(strpos($result['html'], 'последната версия') === false && strpos($result['html'], 'step=3') === false, 'Failed update must not claim success or offer initialization');
    if (in_array($failure, array('fetch', 'status', 'modified'), true)) {
        checkUpdate(!updateCallsOf($result, 'switch') && !updateCallsOf($result, 'pull'), 'Preflight failure must preserve every working tree');
    } elseif ($failure === 'second') {
        checkUpdate(updateCallsOf($result, 'pull') === array('/fixtures/private_a', '/fixtures/private_b'), 'Stop before core on a private failure');
        checkUpdate(strpos($result['html'], 'обработени хранилища: private_a') !== false, 'Identify already applied changes');
    }
}
$result = runUpdateCase(array('update' => 'private_a'), false, 'fetch');
checkUpdate(updateCallsOf($result, 'check') === array('/fixtures/private_a'), 'Unrelated remotes cannot block a single-repo update');
checkUpdate(updateCallsOf($result, 'switch') === array('/fixtures/private_a'), 'Even a locked single update must not switch another branch');
$result = runUpdateCase(array('update' => ''), false, 'fetch');
checkUpdate(strpos($result['html'], 'update=all') === false, 'Do not offer a bulk update after a failed check');

// Записът описва натиснатия бутон, включително когато последващият Git опит се провали.
$auditCases = array(
    array(array('update' => 'private_a'), 'Обновяване на системата - хранилище: private_a', array('със заключване', 'без заключване')),
    array(array('update' => 'bgerp'), 'Обновяване на системата - хранилище: bgerp', array('със заключване', 'без заключване')),
    array(array('update' => 'all'), 'Обновяване на системата - всички хранилища', array('със заключване', 'със заключване')),
    array(array('update' => '', 'checkoutMaxVersion' => ''), 'Обновяване на системата - следваща версия на bgerp', array('без заключване', 'без заключване')),
);
foreach ($auditCases as list($request, $message, $lockModes)) {
    foreach (array('1', '0') as $index => $lockUpdate) {
        $result = runUpdateCase($request + array('lockUpdate' => $lockUpdate));
        $expectedMessage = $message . ' - ' . $lockModes[$index];
        checkUpdate($result['audit'] === array($expectedMessage), 'Persist one audit record naming the selected button and effective lock mode');
        checkUpdate(array_slice($result['calls'], 0, 2) === array(array('audit', $expectedMessage), array('flush', null)), 'Flush the audit before branch switches, pulls or release changes');
        checkUpdate((bool) updateCallsOf($result, 'lock') === ($lockModes[$index] === 'със заключване'), 'Audit lock mode must match the executed operation');
    }
}
foreach (array('switch', 'pull') as $failedOperation) {
    $result = runUpdateCase(array('update' => 'private_a'), false, $failedOperation);
    checkUpdate($result['audit'] === array('Обновяване на системата - хранилище: private_a - със заключване'), 'A failed Git attempt retains the clicked update action');
}
foreach (array(array(), array('update' => ''), array('update' => 'unknown'), array('update' => array('private_a')), array('revert' => 'private_a'), array('checkout' => '1')) as $request) {
    $result = runUpdateCase($request);
    checkUpdate(updateCallsOf($result, 'audit') === array() && updateCallsOf($result, 'flush') === array(), 'Opening, checking or unrelated actions must not log an update');
}
core_Packs::$firstSetup = true;
$result = runUpdateCase(array('update' => 'all'));
checkUpdate(updateCallsOf($result, 'audit') === array() && updateCallsOf($result, 'flush') === array(), 'First installation must not require log tables');
checkUpdate(updateCallsOf($result, 'pull') === array_keys(core_App::$repos), 'First installation retains its update behavior');
core_Packs::$firstSetup = false;
$packsSource = file_get_contents(dirname(__DIR__) . '/Packs.class.php');
$actionStart = strpos($packsSource, 'public function act_systemUpdate()');
$actionEnd = strpos($packsSource, 'public function systemUpdate()', $actionStart);
if ($actionStart === false || $actionEnd === false) throw new RuntimeException('Missing update entry action');
checkUpdate(strpos(substr($packsSource, $actionStart, $actionEnd - $actionStart), 'logRead(') === false, 'The wizard entry must not add a premature update record');

// Това е проверка на границата в кода, а не изпълнение на пълна инициализация.
$remainingSource = substr($source, $end);
checkUpdate(strpos($remainingSource, 'lockUpdate') === false, 'Later setup steps must not consume the update checkbox');
checkUpdate(strpos($remainingSource, "\$Packs->setupPack('bgerp')") !== false, 'Full initialization keeps the bgerp setup entry');
echo "OK: {$checks} isolated update lock/audit checks; no Git, database or live setup executed.\n";
