<?php

/**
 * Само локални временни файлове. Без bootstrap, реални ключове, мрежа и база.
 */
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
});
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function setupKey($salt = null, $offset = 0) { return $offset === 0 ? 'current' : 'previous'; }
function verifySetupAccess($ok, $message)
{
    if (!$ok) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}
define('EF_TEMP_PATH', sys_get_temp_dir() . '/setup-access-' . bin2hex(random_bytes(8)));
define('EF_SETUP_LOG_PATH', EF_TEMP_PATH . '/test');
mkdir(EF_TEMP_PATH);
require dirname(__DIR__) . '/SystemLock.class.php';
require dirname(__DIR__) . '/Setup.inc.php';
$checks = 0;
$worker = null;
try {
    verifySetupAccess(!setupProcess() && !setupKeyValid(), 'Including Git helpers must not start a wizard');
    setupLock();
    $_COOKIE['setup'] = 'stale';
    foreach (array(null, '', 'invalid', array('current')) as $bad) {
        $_GET['SetupKey'] = $bad;
        verifySetupAccess(!setupKeyValid(), 'An active wizard must never grant authorization');
    }
    unset($_COOKIE['setup']);
    foreach (array('previous', 'current') as $key) {
        $_GET['SetupKey'] = $key;
        verifySetupAccess(setupKeyValid(), 'Keep valid links across a code change even without a session');
    }
    touch(EF_TEMP_PATH . '/setupLock.tmp', time() - SETUP_LOCK_PERIOD - 1);
    verifySetupAccess(!setupProcess() && setupKeyValid(), 'An abandoned wizard expires without blocking a new one');

    $worker = lockSetupWorker();
    verifySetupAccess($worker && !lockSetupWorker(), 'Only one writer');
    file_put_contents(EF_SETUP_LOG_PATH . '.result', 'running');
    verifySetupAccess(setupProcess(), 'Keep displaying a long initialization');
    setupUnlock();
    verifySetupAccess(setupProcess() && !lockSetupWorker(), 'Closing another wizard cannot stop the live worker or progress view');
    core_SystemLock::block('fixture');
    verifySetupAccess(core_SystemLock::getLockInfo()[2] === 'fixture', 'Viewer can report the current package without renewing the lock');
    $path = core_SystemLock::getPath();
    touch($path, time() - 150);
    verifySetupAccess(core_SystemLock::isBlocked(), 'A live initialization protects a slow migration');
    touch($path, time() - core_SystemLock::SETUP_MAX_IDLE);
    verifySetupAccess(!core_SystemLock::isBlocked(), 'A stalled process cannot block the application forever');
    verifySetupAccess(!lockSetupWorker(), 'Never allow simultaneous writes even after the maintenance limit');
    core_SystemLock::block('pull', 7);
    touch($path, time() - 10);
    verifySetupAccess(!core_SystemLock::isBlocked(), 'Do not prolong the short Git lock');
    core_SystemLock::block('fixture');
    touch($path, time() - 150);
    fclose($worker);
    verifySetupAccess(!core_SystemLock::isBlocked() && readSetupResult() === 'failed', 'A stale file after a crash must not keep the lock');
    $worker = lockSetupWorker();
    verifySetupAccess(is_resource($worker), 'New attempt after a crash');
    echo "OK: {$checks} access and maintenance checks\n";
} finally {
    if (is_resource($worker)) releaseSetupWorker($worker);
    setupUnlock();
    foreach (array('.lock', '.result') as $suffix) {
        if (is_file(EF_SETUP_LOG_PATH . $suffix)) unlink(EF_SETUP_LOG_PATH . $suffix);
    }
    rmdir(EF_TEMP_PATH);
}
