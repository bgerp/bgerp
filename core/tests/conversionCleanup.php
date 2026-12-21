<?php

// Standalone CLI regression test. All process records and files are synthetic.
if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__) . '/Os.class.php';
require dirname(__DIR__, 2) . '/fconv/Processes.class.php';

function expect($ok)
{
    if (!$ok) {
        throw new RuntimeException('Unexpected cleanup result at line ' . debug_backtrace()[0]['line']);
    }
}

class core_Packs
{
    public static function getConfig($name) { return (object) array('CORE_TEMP_PATH_MAX_AGE' => 864000); }
}
class fconv_Setup
{
    public static function get($name) { return FCONV_TEMP_PATH; }
}
class dt
{
    public static function timestamp2Mysql($time) { return date('Y-m-d H:i:s', $time); }
}
class core_Manager
{
    public $rows = array();
    public $deleted = array();
    public function getQuery() { return $this; }
    public function where($condition) {}
    public function show($fields) {}
    public function fetch() { return array_shift($this->rows); }
    public function delete($id) { $this->deleted[] = $id; return 1; }
    public function logNotice($message) {}
}

define('EF_TEMP_PATH', sys_get_temp_dir() . '/conversion-' . bin2hex(random_bytes(8)));
define('FCONV_TEMP_PATH', EF_TEMP_PATH . '/fconv');
define('FILEMAN_TEMP_PATH', EF_TEMP_PATH . '/fileman');
$old = time() - 12 * 86400;
$jobs = new fconv_Processes();
mkdir(EF_TEMP_PATH);
try {
    mkdir(FILEMAN_TEMP_PATH);
    touch(FILEMAN_TEMP_PATH . '/copy', time() - 90000, time() - 90000);
    foreach (array('active01', 'magick02', 'expired3') as $id => $name) {
        $jobs->rows[] = (object) array('id' => $id + 1, 'processId' => $name);
        $path = FCONV_TEMP_PATH . '/' . $name;
        mkdir($path . '/nested', 0700, true);
        touch($path . '/input', $old, $old);
        if ($id === 0) {
            touch($path . '/nested/output');
        } elseif ($id === 1) {
            mkdir($path . '.magick');
            touch($path . '.magick/scratch');
        }
        touch($path . '/nested', $old, $old);
        touch($path, $old, $old);
    }
    $jobs->cron_DeleteOldProcesses();
    expect($jobs->deleted === array('#id IN (3)'));
    core_Os::cron_clearOldFiles();
    expect(file_exists(FCONV_TEMP_PATH . '/active01/input'));
    expect(file_exists(FCONV_TEMP_PATH . '/active01/nested/output'));
    expect(file_exists(FCONV_TEMP_PATH . '/magick02/input'));
    expect(!file_exists(FCONV_TEMP_PATH . '/expired3'));
    expect(!file_exists(FILEMAN_TEMP_PATH . '/copy'));

    if (DIRECTORY_SEPARATOR === '/') {
        mkdir(EF_TEMP_PATH . '/target');
        touch(EF_TEMP_PATH . '/target/keep');
        mkdir(EF_TEMP_PATH . '/work');
        expect(symlink(EF_TEMP_PATH . '/target', EF_TEMP_PATH . '/work/link'));
        expect(!core_Os::deleteDirectory(EF_TEMP_PATH . '/work/link/keep'));
        expect(core_Os::deleteDir(EF_TEMP_PATH . '/work'));
        expect(file_exists(EF_TEMP_PATH . '/target/keep'));
    }
    echo "Conversion cleanup OK\n";
} finally {
    expect(core_Os::deleteDir(EF_TEMP_PATH));
}
