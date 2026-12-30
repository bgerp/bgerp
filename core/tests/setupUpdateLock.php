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
$helpers = array('linksToHtml', 'setupPostButton', 'logToHtml', 'addParams', 'setupStepUrl');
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
    public static function block($message, $seconds) { self::$locked = true; recordUpdateCall('lock', $seconds); }
    public static function remove() { self::$locked = false; recordUpdateCall('unlock', null); }
}
function recordUpdateCall($operation, $value) { $GLOBALS['updateCalls'][] = array($operation, $value); }
function gitCurrentBranch($path, &$log)
{
    return ($GLOBALS['failingUpdateOperation'] ?? null) === 'branch' && $path === '/fixtures/private_b' ? false : 'old-branch';
}
function gitLastCommitDate($path, &$log) { return '2026-01-01'; }
function gitSetBranch($path, &$log, $branch) { recordUpdateCall('switch', $path); return ($GLOBALS['failingUpdateOperation'] ?? null) !== 'switch'; }
function gitPullRepo($path, &$log, $branch) { recordUpdateCall('pull', $path); return ($GLOBALS['failingUpdateOperation'] ?? null) !== 'pull'; }
function gitRevertRepo($path, &$log) { recordUpdateCall('revert', $path); return true; }
function gitHasChanges($path, &$log) { return ($GLOBALS['failingUpdateOperation'] ?? null) === 'status' ? null : false; }
function gitHasNewVersion($path, &$log, $branch, &$revision = null, &$behind = null)
{
    // null - недостъпно хранилище; обновеното вече няма нова версия
    if (($GLOBALS['failingUpdateOperation'] ?? null) === 'fetch' && $path === '/fixtures/private_b') return null;
    $behind = array('private_a' => 1, 'private_b' => 2, 'bgerp' => 11)[basename($path)] ?? null;
    if (($GLOBALS['failingUpdateOperation'] ?? null) === 'otherBranch') $behind = 0;
    return !in_array(array('pull', $path), $GLOBALS['updateCalls'], true);
}
function checkoutMaxVersion(&$log) { recordUpdateCall('release', null); }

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
    $selfUri = 'https://example.invalid/setup?step=2&' . http_build_query($request);
    $selfUrl = setupStepUrl($selfUri, $step);
    $nextUrl = setupStepUrl($selfUri, $step + 1);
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

// Старият Setup предава командата към проверките след подмяната на собствения си файл.
$selfUri = 'https://example.invalid:8443/site/setup?SetupKey=demo&step=3&bgerp=1&update=bgerp&lockUpdate=0';
$texts = array('currentStep' => 3);
$menuStart = strpos($source, "\$texts['steps'] =");
$menuEnd = strpos($source, '$layout =', $menuStart);
if ($menuStart === false || $menuEnd === false) throw new RuntimeException('Missing step navigation');
eval(substr($source, $menuStart, $menuEnd - $menuStart));
checkUpdate(strpos($texts['steps'], "href='https://example.invalid:8443/site/setup?SetupKey=demo&amp;step=2&amp;bgerp=1&amp;lockUpdate=0'") !== false, 'Returning from checks must not repeat the update');
checkUpdate(setupStepUrl($selfUri . '&revert=private_a&checkout=1&checkoutMaxVersion', 4) === 'https://example.invalid:8443/site/setup?SetupKey=demo&step=4&bgerp=1&lockUpdate=0', 'Navigation must drop every Git command');
$root = setupStepUrl('https://example.invalid/?setupAccess=1&step=4', 5);
checkUpdate(parse_url(addParams($root, array('step' => 'start')), PHP_URL_QUERY) === 'setupAccess=1&step=start', 'Worker after authenticated access at web root');

foreach (array(null, 'test-csrf') as $setupCsrf) {
    $result = runUpdateCase(array('update' => ''));
    $element = $setupCsrf ? 'button' : 'a';
    foreach (array('private_a' => '1 комит', 'private_b' => '2 комита', 'bgerp' => '11 комита') as $name => $count) {
        $caption = "<b>{$name}</b><span class='commits'>{$count} напред</span>";
        checkUpdate(preg_match("~<{$element}\\b[^>]*class='repo-update'[^>]*>" . preg_quote($caption, '~') . "~", $result['html']) === 1,
            "Show the correct commit count on the update action for {$name}");
    }
    checkUpdate(substr_count($result['html'], ' напред') === 3 && substr_count($result['html'], "class='repo-update'") === 3
        && substr_count($result['html'], "</{$element}>") >= 3, 'One row per repository, with no second count');
    $result = runUpdateCase(array('update' => ''), false, 'otherBranch');
    checkUpdate(substr_count($result['html'], 'Смяна на клон') === 3 && strpos($result['html'], ' напред') === false, 'A branch switch can have no incoming commits');
}
unset($setupCsrf);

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
checkUpdate(updateCallsOf($result, 'lock') === array(), 'Opt-out must skip locking when updating all repositories');
checkUpdate(updateCallsOf($result, 'switch') === array_keys(core_App::$repos), 'Updating all repositories keeps the branch check for each');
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
    checkUpdate(count(updateCallsOf($result, 'switch')) === 3, 'Invalid target must not enable single-repository bypass');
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

// Познатият ход: след обновяване на едно хранилище останалите пак се предлагат.
$result = runUpdateCase(array('update' => 'private_a'));
checkUpdate(strpos($result['html'], 'update=private_b') !== false && strpos($result['html'], 'update=bgerp') !== false
    && strpos($result['html'], 'update=all') !== false && strpos($result['html'], 'update=private_a') === false, 'After a single update offer the remaining new versions');
$result = runUpdateCase(array('update' => 'all'));
checkUpdate(updateCallsOf($result, 'lock') === array(7, 7, 7), 'Updating locks the users only briefly');
checkUpdate(strpos($result['html'], 'последната версия') !== false && strpos($result['html'], 'step=3') !== false, 'Continue after updating all repositories');
foreach (array('private_a', 'all') as $update) {
    $result = runUpdateCase(array('update' => $update), false, 'fetch');
    checkUpdate(strpos($result['html'], 'step=3') !== false && in_array('/fixtures/private_a', updateCallsOf($result, 'pull'), true), 'An unreachable repository must not stop the others');
    checkUpdate(strpos($result['html'], 'последната версия') === false && strpos($result['html'], 'Продължаване с наличния код') !== false, 'An unknown remote version is not an up-to-date repository');
}
foreach (array('branch', 'switch', 'pull', 'status') as $failedOperation) {
    $result = runUpdateCase(array('update' => 'all'), false, $failedOperation);
    checkUpdate(strpos($result['html'], 'последната версия') === false && strpos($result['html'], 'step=3') !== false, 'No false success on failed ' . $failedOperation);
    if ($failedOperation === 'branch') {
        checkUpdate(updateCallsOf($result, 'pull') === array('/fixtures/private_a', '/fixtures/bgerp')
            && strpos($result['html'], '[private_b]') !== false, 'Name the unreadable repository and continue with the other ones');
    }
}

// Записът описва натиснатия бутон, включително когато последващият Git опит се провали.
$auditCases = array(
    array(array('update' => 'private_a'), 'Обновяване на системата - хранилище: private_a', array('със заключване', 'без заключване')),
    array(array('update' => 'bgerp'), 'Обновяване на системата - хранилище: bgerp', array('със заключване', 'без заключване')),
    array(array('update' => 'all'), 'Обновяване на системата - всички хранилища', array('със заключване', 'без заключване')),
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
