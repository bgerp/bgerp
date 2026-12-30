<?php

/**
 * Реален Git срещу локален сървър, който не отговаря, и локално хранилище.
 * Не се свързва с origin на приложението и не използва неговите настройки.
 */
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/SetupGit.class.php';

function checkSetupGit($ok, $message)
{
    if (!$ok) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}

$checks = 0;
$temp = sys_get_temp_dir() . '/setup git ' . bin2hex(random_bytes(8));
mkdir($temp, 0700);
$git = $argv[1] ?? 'git';
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$server) throw new RuntimeException($error);
$null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
putenv('GIT_CONFIG_NOSYSTEM=1');
putenv('GIT_CONFIG_GLOBAL=' . $null);
putenv('GIT_CONFIG_COUNT=0');
putenv('GIT_ALLOW_PROTOCOL=http:file');
putenv('NO_PROXY=127.0.0.1');
putenv('no_proxy=127.0.0.1');
foreach (array('GIT_DIR', 'GIT_WORK_TREE', 'GIT_INDEX_FILE', 'GIT_OBJECT_DIRECTORY', 'GIT_COMMON_DIR') as $key) putenv($key);
try {
    foreach (array('client', 'origin') as $dir) {
        exec(escapeshellarg($git) . ' init -q ' . escapeshellarg($temp . '/' . $dir), $unused, $code);
        checkSetupGit($code === 0, 'Unable to initialize the fixture repositories');
    }
    $client = $temp . '/client';
    $url = 'http://' . stream_socket_get_name($server, false) . '/test.git';
    $start = microtime(true);
    $code = core_SetupGit::fetch($git, $client, array($url), 2);
    $duration = microtime(true) - $start;
    checkSetupGit($code !== null && $code !== 0 && $duration < 10, 'An unanswered request must fail within the limit');
    $clientSocket = stream_socket_accept($server, 1);
    checkSetupGit(is_resource($clientSocket), 'Git must really have connected to the local listener');
    fclose($clientSocket);
    checkSetupGit(core_SetupGit::fetch($git, $client, array($temp . '/origin', '+refs/heads/*:refs/remotes/origin/*'), 5) === 0, 'Next fetch after a timeout must succeed');
    echo "OK: {$checks} local Git checks, timeout in " . round($duration, 1) . " s\n";
} finally {
    fclose($server);
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($temp);
}
