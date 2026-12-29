<?php

// php archive/tests/extraction.php — проверка с 7-Zip без база данни и без потребителски файлове.
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
});
define('EF_TEMP_PATH', sys_get_temp_dir() . '/archive-test-' . bin2hex(random_bytes(6)));
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function getFullPath($path) { return dirname(__DIR__, 2) . '/' . $path; }
function expect($ok, $message = 'Failed') { if (!$ok) throw new RuntimeException($message); }
class str { public static function getRand() { return bin2hex(random_bytes(6)); } }
class archive_Setup
{
    public static function get($name) { return 1000000; }
    public static function get_ARCHIVE_7Z_PATH()
    {
        return getenv('TEST_7Z') ?: (PHP_OS_FAMILY === 'Windows' ? getenv('ProgramFiles') . '/7-Zip/7z.exe' : '7z');
    }
}
class fileman
{
    public static function absorb($path, $bucket) { return file_get_contents($path); }
}
require getFullPath('core/Os.class.php');
require getFullPath('archive/Adapter.class.php');
require getFullPath('archive/7z/7z.php');

function makeArchive($name, $options)
{
    $args = array_merge(array(archive_Setup::get_ARCHIVE_7Z_PATH(), 'a', '-mx=0'), $options, array($name, 'sample.txt'));
    $process = proc_open($args, array(1 => array('pipe', 'w')), $pipes, EF_TEMP_PATH);
    expect(is_resource($process), 'Cannot start 7-Zip');
    stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    expect(proc_close($process) === 0, 'Cannot create test archive');

    return file_get_contents(EF_TEMP_PATH . '/' . $name);
}

function checkFailure($adapter, $reason, $list = false)
{
    try {
        if ($list) $adapter->getEntries();
        else $adapter->getFile(0);
    } catch (ErrorException $e) {
        $cause = $e->getPrevious();
        expect($cause instanceof Archive_7z_Exception && $cause->reason === $reason, 'Unexpected failure: ' . $e->getMessage());
        expect(archive_Adapter::isPasswordError($e) === ($reason === Archive_7z_Exception::PASSWORD), 'Incorrect password action');
        expect($e->getCode() === $cause->getCode() && strpos($e->getMessage(), EF_TEMP_PATH) === false, 'Unsafe diagnostic');
        expect(!glob(ARCHIVE_TEMP_PATH . '/*'), 'Extraction left temporary files');

        return;
    }
    throw new RuntimeException('Expected an archive error');
}

mkdir(ARCHIVE_TEMP_PATH, 0700, true);
try {
    expect(!archive_Adapter::isPasswordError(new ErrorException('Failure', 2)), 'Code 2 alone');
    expect(!archive_Adapter::isPasswordError(new ErrorException('Interrupted', 255)), 'Code 255 alone');
    expect(Archive_7z_Exception::classify('Break signaled', true) === Archive_7z_Exception::PASSWORD, 'Interactive password prompt');
    expect(Archive_7z_Exception::classify('ERROR: CRC Failed : Wrong password.txt', false) === Archive_7z_Exception::DAMAGED, 'A filename is not a diagnostic');

    $data = "Test archive member\n";
    file_put_contents(EF_TEMP_PATH . '/sample.txt', $data);
    $zip = makeArchive('plain.zip', array());
    $adapter = new archive_Adapter();
    $adapter->init(array('path' => EF_TEMP_PATH . '/plain.zip'));
    expect($adapter->getFile(0) === $data, 'Plain archive');

    file_put_contents(EF_TEMP_PATH . '/bad.zip', str_replace($data, strrev($data), $zip));
    $adapter->init(array('path' => EF_TEMP_PATH . '/bad.zip'));
    checkFailure($adapter, Archive_7z_Exception::DAMAGED);

    // Непознат метод и в локалния, и в централния ZIP запис. Списъкът остава четим.
    $unknown = substr_replace($zip, pack('v', 255), 8, 2);
    $unknown = substr_replace($unknown, pack('v', 255), strpos($unknown, "PK\x01\x02") + 10, 2);
    file_put_contents(EF_TEMP_PATH . '/unknown.zip', $unknown);
    $adapter->init(array('path' => EF_TEMP_PATH . '/unknown.zip'));
    checkFailure($adapter, Archive_7z_Exception::UNSUPPORTED_METHOD);

    foreach (array('locked.zip' => array(), 'locked.7z' => array('-mhe=on')) as $name => $flags) {
        makeArchive($name, array_merge($flags, array('-pcorrect')));
        $adapter->init(array('path' => EF_TEMP_PATH . '/' . $name));
        $adapter->setPassword('password');
        checkFailure($adapter, Archive_7z_Exception::PASSWORD, (bool) $flags);
        $adapter->setPassword('correct');
        expect($adapter->getFile(0) === $data, 'Correct password');
    }
    echo "PASS: plain, damaged, unsupported, encrypted members and encrypted headers\n";
} finally {
    core_Os::deleteDir(EF_TEMP_PATH);
}
