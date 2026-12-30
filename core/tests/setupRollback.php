<?php

/**
 * Само локални хранилища и измислени удостоверения. Няма достъп до приложенията и мрежата.
 * php core/tests/setupRollback.php [път до Git]
 */
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/SetupRecovery.class.php';
require dirname(__DIR__) . '/SetupRollback.class.php';

function verifyRollback($value, $message)
{
    if (!$value) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}

function fixtureGit($dir, ...$args)
{
    global $config;
    $command = array_merge(array($config['git'], '-C', $dir), $args);
    exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $lines, $code);
    if ($code !== 0) throw new RuntimeException("Git fixture failed: " . implode("\n", $lines));

    return trim(implode("\n", $lines));
}

function makeVersions($dir)
{
    mkdir($dir, 0700);
    fixtureGit($dir, 'init', '-q');
    fixtureGit($dir, 'symbolic-ref', 'HEAD', 'refs/heads/dev');
    if ($dir === EF_APP_PATH) {
        mkdir($dir . '/core');
        foreach (array('boot.inc.php', 'SetupRecovery.class.php', 'SetupRollback.class.php') as $file) {
            copy(dirname(__DIR__) . '/' . $file, $dir . '/core/' . $file);
        }
        fixtureGit($dir, 'add', '--', 'core');
    }
    $versions = array();
    foreach (array('good', 'next', 'broken') as $text) {
        file_put_contents($dir . '/app.php', $text);
        fixtureGit($dir, 'add', '--', 'app.php');
        $tree = fixtureGit($dir, 'write-tree');
        $args = array('commit-tree', $tree, '-m', 'local fixture');
        if ($versions) array_push($args, '-p', end($versions));
        $versions[] = fixtureGit($dir, ...$args);
    }
    if ($dir === EF_APP_PATH) {
        file_put_contents($dir . '/core/boot.inc.php', "<?php /* BackReset */ function");
        fixtureGit($dir, 'add', '--', 'core/boot.inc.php');
        $versions[] = fixtureGit($dir, 'commit-tree', fixtureGit($dir, 'write-tree'), '-m', 'invalid PHP fixture');
    }
    fixtureGit($dir, 'update-ref', 'refs/heads/dev', end($versions));
    fixtureGit($dir, 'checkout', '-q', '-B', 'dev', $versions[0]);

    return $versions;
}

function simulateUpdate($dir, $to, $branch = 'dev', $interrupted = false)
{
    global $config;
    $change = core_SetupRollback::begin($config, $dir, $to, $branch);
    if ($branch === 'HEAD') fixtureGit($dir, 'checkout', '-q', '--detach', $to);
    else fixtureGit($dir, 'checkout', '-q', '-B', $branch, $to);
    if ($change && !$interrupted) core_SetupRollback::finish($change);
}

function rollbackPoint()
{
    return core_SetupRecovery::read('point.json');
}

function setupIntermediateKey()
{
    return 'fixture-key';
}

$checks = 0;
foreach (array('GIT_DIR', 'GIT_WORK_TREE', 'GIT_INDEX_FILE', 'GIT_OBJECT_DIRECTORY', 'GIT_COMMON_DIR',
    'GIT_ALTERNATE_OBJECT_DIRECTORIES', 'GIT_CONFIG', 'GIT_CONFIG_PARAMETERS', 'GIT_TEMPLATE_DIR') as $key) putenv($key);
putenv('GIT_ALLOW_PROTOCOL=file');
putenv('GIT_CONFIG_GLOBAL=' . (DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null'));
putenv('GIT_CONFIG_NOSYSTEM=1');
putenv('GIT_CONFIG_COUNT=0');
foreach (array('AUTHOR', 'COMMITTER') as $who) {
    putenv('GIT_' . $who . '_NAME=Fixture');
    putenv('GIT_' . $who . '_EMAIL=fixture@localhost');
}
$root = sys_get_temp_dir() . '/setup rollback ' . bin2hex(random_bytes(10));
mkdir($root, 0700);
define('EF_APP_PATH', $root . '/bgerp');
define('EF_INDEX_PATH', $root);
define('EF_APP_NAME', 'fixture');
define('EF_APP_NAME_FIXED', true);
define('EF_SALT', 'fixture');
define('EF_SETUP_LOG_PATH', $root . '/setup.html');
define('BGERP_GIT_PATH', $argv[1] ?? 'git');
$config = array('git' => BGERP_GIT_PATH);
$worker = null;
try {
    list($a, $b, $c, $badBoot) = makeVersions(EF_APP_PATH);
    $other = $root . '/private';
    list($one, $two) = makeVersions($other);
    $_SERVER['HTTPS'] = 'on';
    verifyRollback(!core_SetupRecovery::settings() && core_SetupRecovery::startAdminSession(), 'Start without manual activation');
    $config = core_SetupRecovery::settings();
    $sessions = glob(core_SetupRecovery::directory() . '/session-*.json');
    $expires = core_SetupRecovery::read(basename($sessions[0]))['expires'];
    verifyRollback($expires > time() + 10790 && $expires <= time() + 10800, 'Fixed three-hour login');
    verifyRollback($config['digest'] === hash('sha256', setupIntermediateKey()) && $config === core_SetupRecovery::prepare('show'),
        'Same intermediate key and session before and after viewing the key');
    $token = bin2hex(random_bytes(32));
    $file = 'session-' . hash('sha256', $token) . '.json';
    $cookie = '__Host-bgSetup-' . substr(hash('sha256', core_SetupRecovery::directory()), 0, 12);
    $_COOKIE[$cookie] = $token;
    foreach (array(-1, 10800) as $ttl) {
        core_SetupRecovery::write($file, array('id' => $config['id'], 'expires' => time() + $ttl));
        verifyRollback((bool) core_SetupRecovery::sessionCsrf($config) === ($ttl > 0), 'Check server-side expiry');
    }
    $disabled = core_SetupRecovery::prepare('disable');
    verifyRollback(!core_SetupRecovery::sessionCsrf($disabled) && empty($disabled['digest']), 'Disable the key and previous cookies');
    verifyRollback(core_SetupRecovery::startAdminSession() && core_SetupRecovery::settings() === $disabled,
        'Administrator access must not silently enable a disabled key');
    $config = core_SetupRecovery::prepare('show');
    verifyRollback(!core_SetupRecovery::sessionCsrf($config), 'Re-enabling cannot revive old cookies');
    $_COOKIE[$cookie] = 'invalid';
    verifyRollback(!core_SetupRecovery::sessionCsrf($config), 'Reject an unrelated cookie');
    simulateUpdate($other, $two);
    $previous = rollbackPoint()['id'];
    simulateUpdate(EF_APP_PATH, $b);
    core_SetupRollback::initialization(false);
    simulateUpdate(EF_APP_PATH, $c);
    $point = rollbackPoint();
    $main = realpath(EF_APP_PATH);
    verifyRollback(count($point['repos']) === 2 && $point['repos'][$main]['before']['head'] === $a
        && $point['repos'][$main]['after']['head'] === $c && $point['initialized'], 'Keep first version through retries');
    $reply = core_SetupRollback::restore($config, $previous);
    verifyRollback(strpos($reply, 'променен') !== false, 'Stale confirmation');
    $worker = fopen($config['lock'], 'ce');
    flock($worker, LOCK_EX);
    $reply = core_SetupRollback::restore($config, $point['id']);
    verifyRollback(strpos($reply, 'заета') !== false, 'Respect the wizard lock');
    fclose($worker);
    $worker = null;
    file_put_contents(EF_APP_PATH . '/app.php', 'local edit');
    core_SetupRollback::restore($config, $point['id']);
    verifyRollback(file_get_contents(EF_APP_PATH . '/app.php') === 'local edit' && fixtureGit($other, 'rev-parse', 'HEAD') === $two, 'Preflight all repositories');
    file_put_contents(EF_APP_PATH . '/app.php', 'broken');
    fixtureGit(EF_APP_PATH, 'checkout', '-q', '-B', 'dev', $b);
    core_SetupRollback::restore($config, $point['id']);
    verifyRollback(fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $b, 'Do not roll back an unrelated new HEAD');
    fixtureGit(EF_APP_PATH, 'checkout', '-q', '-B', 'dev', $c);
    core_SetupRollback::restore($config, $point['id']);
    verifyRollback(fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $a && fixtureGit($other, 'rev-parse', 'HEAD') === $one
        && !rollbackPoint()['repos'], 'Offline restore of core and private code');
    simulateUpdate(EF_APP_PATH, $b);
    core_SetupRollback::initialization(true);
    $first = rollbackPoint()['id'];
    verifyRollback(rollbackPoint()['complete'] && rollbackPoint()['repos'][$main]['before']['head'] === $a, 'Still available after initialization');
    $noop = core_SetupRollback::begin($config, EF_APP_PATH, $c, 'dev');
    core_SetupRollback::finish($noop);
    verifyRollback(rollbackPoint()['repos'][$main]['before']['head'] === $a, 'Failed upgrade preserves prior versions');
    $invalid = false;
    try {
        core_SetupRollback::begin($config, EF_APP_PATH, $badBoot, 'dev');
    } catch (RuntimeException $e) {
        $invalid = strpos($e->getMessage(), 'boot.inc.php') !== false;
    }
    verifyRollback($invalid && rollbackPoint()['repos'][$main]['before']['head'] === $a, 'No changes on an invalid target');
    simulateUpdate(EF_APP_PATH, $c, 'release', true);
    verifyRollback(rollbackPoint()['repos'][$main]['before']['head'] === $b, 'Start another cycle only after success');
    $second = rollbackPoint()['id'];
    core_SetupRollback::restore($config, $second);
    verifyRollback(fixtureGit(EF_APP_PATH, 'symbolic-ref', '--short', 'HEAD') === 'dev'
        && fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $b, 'Restore original branch after interrupted switch');
    $previous = rollbackPoint();
    verifyRollback($previous['complete'] && $previous['repos'][$main]['before']['head'] === $a
        && $previous['id'] !== $first, 'A prior cycle requires fresh confirmation');
    foreach (array($first, $second) as $stale) {
        core_SetupRollback::restore($config, $stale);
        verifyRollback(fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $b && rollbackPoint() === $previous,
            'Neither original nor replayed confirmation can roll back another cycle');
    }
    simulateUpdate($other, $two);
    core_SetupRollback::initialization(true);
    simulateUpdate(EF_APP_PATH, $c);
    $ref = 'refs/bgerp/' . basename(core_SetupRecovery::directory()) . '/versions/';
    foreach (array($a, $b) as $kept) {
        verifyRollback(fixtureGit(EF_APP_PATH, 'rev-parse', '--verify', $ref . $kept) === $kept, 'Keep older Git objects reachable');
    }
    foreach (array(array($b, $two), array($b, $one), array($a, $one)) as $expected) {
        core_SetupRollback::restore($config, rollbackPoint()['id']);
        verifyRollback(array(fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD'), fixtureGit($other, 'rev-parse', 'HEAD')) === $expected,
            'Each confirmation only restores repositories in its cycle');
    }
    verifyRollback(!rollbackPoint()['repos'], 'Stop at the oldest saved version');
    simulateUpdate(EF_APP_PATH, $b, 'stable');
    core_SetupRollback::initialization(true);
    simulateUpdate(EF_APP_PATH, $c, 'dev');
    core_SetupRollback::restore($config, rollbackPoint()['id']);
    verifyRollback(fixtureGit(EF_APP_PATH, 'symbolic-ref', '--short', 'HEAD') === 'stable'
        && fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $b, 'Restore the middle branch of dev -> stable -> dev');
    fixtureGit(EF_APP_PATH, 'update-ref', 'refs/heads/dev', $b, $c);
    core_SetupRollback::restore($config, rollbackPoint()['id']);
    verifyRollback(fixtureGit(EF_APP_PATH, 'rev-parse', 'dev') === $b && fixtureGit(EF_APP_PATH, 'symbolic-ref', '--short', 'HEAD') === 'stable',
        'Refuse an unrelated change on the inactive branch');
    fixtureGit(EF_APP_PATH, 'update-ref', 'refs/heads/dev', $c, $b);
    core_SetupRollback::restore($config, rollbackPoint()['id']);
    verifyRollback(fixtureGit(EF_APP_PATH, 'symbolic-ref', '--short', 'HEAD') === 'dev'
        && fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $a, 'Undo a known later advance of the inactive branch');
    core_SetupRollback::begin($config, EF_APP_PATH, $c, 'stable');
    fixtureGit(EF_APP_PATH, 'checkout', '-q', 'stable');
    core_SetupRollback::restore($config, rollbackPoint()['id']);
    verifyRollback(fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $a && !rollbackPoint()['repos'],
        'Recover an interruption between checkout of an existing branch and fast-forward');
    simulateUpdate(EF_APP_PATH, $b);
    core_SetupRollback::initialization(true);
    simulateUpdate(EF_APP_PATH, $c);
    $history = 'history-' . rollbackPoint()['older'] . '.json';
    $saved = core_SetupRecovery::read($history);
    core_SetupRecovery::write($history, array());
    $reply = core_SetupRollback::restore($config, rollbackPoint()['id']);
    verifyRollback(fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $b && strpos($reply, 'история е недостъпна') !== false,
        'A damaged older record does not prevent or hide a successful restore');
    core_SetupRecovery::write($history, $saved);
    core_SetupRollback::restore($config, rollbackPoint()['id']);
    core_SetupRollback::restore($config, rollbackPoint()['id']);
    verifyRollback(fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $a && !rollbackPoint()['repos'], 'Continue after repairing history');
    fixtureGit(EF_APP_PATH, 'checkout', '-q', '--detach', $a);
    simulateUpdate(EF_APP_PATH, $c);
    core_SetupRollback::restore($config, rollbackPoint()['id']);
    verifyRollback(fixtureGit(EF_APP_PATH, 'rev-parse', '--abbrev-ref', 'HEAD') === 'HEAD'
        && fixtureGit(EF_APP_PATH, 'rev-parse', 'HEAD') === $a, 'Restore a detached release');
    echo "OK: {$checks} offline rollback checks\n";
} finally {
    if (is_resource($worker)) fclose($worker);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $item) {
        if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
        else { @chmod($item->getPathname(), 0600); unlink($item->getPathname()); }
    }
    rmdir($root);
}
