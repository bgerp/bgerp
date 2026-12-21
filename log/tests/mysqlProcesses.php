<?php

if (PHP_SAPI !== 'cli') exit;
class core_Manager {
    public $db;
    public function renderWrapping($html) { return $html; }
}
class Request {
    public static $sleep = 0;
    public static function get($name, $type) { return self::$sleep; }
}
class ht { public static function createBtn($title, $url) { return $title; } }
class dt { public static function now() { return '2026-01-01 00:00:00'; } }
class core_exception_Db extends Exception {}
function requireRole($role) {
    if ($role !== 'debug' || !$GLOBALS['debugAllowed']) throw new RuntimeException('denied');
}
function verifyProcess($ok) {
    if (!$ok) throw new RuntimeException('Failed at line ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
}
class ProcessDb {
    public $dbRole = 'primary';
    public $dbName = 'local';
    public $thread_id = 9;
    public $fail = false;
    public function connect() { return $this; }
    public function query($sql) {
        if ($this->fail) throw new core_exception_Db('secret');
        if ($sql === "SHOW VARIABLES LIKE 'performance_schema'") return (object) array('rows' => array((object) array('Value' => 'OFF')));
        verifyProcess($sql === 'SHOW FULL PROCESSLIST');
        $rows = array();
        foreach (array(1 => "UPDATE queue SET a='private', b=84533 /* hidden */", 2 => 'ALTER TABLE hikvision_data ADD access_log_id INT',
            3 => 'SELECT otherDB', 4 => null, 5 => "SELECT 'incomplete", 9 => 'selfQuery') as $id => $text) {
            $rows[] = (object) array('Id' => $id, 'db' => $id === 3 ? 'other' : 'local', 'Command' => $id === 4 ? 'Sleep' : 'Query',
                'State' => $id === 1 ? 'Waiting for table metadata lock' : '<state>', 'Time' => 80, 'Info' => $text, 'Progress' => 12.34);
        }

        return (object) array('rows' => $rows);
    }
    public function fetchObject($res) { return array_shift($res->rows); }
    public function freeResult($res) {}
}
require dirname(__DIR__) . '/Mysql.class.php';
$m = new log_Mysql();
$m->db = new ProcessDb();
$debugAllowed = false;
try { $m->act_Processes(); verifyProcess(false); } catch (RuntimeException $e) { verifyProcess($e->getMessage() === 'denied'); }
$debugAllowed = true;
$html = $m->act_Processes();
foreach (array('private', '84533', 'hidden', 'otherDB', 'incomplete', 'selfQuery', '<state>', '>Sleep<') as $secret) {
    verifyProcess(strpos($html, $secret) === false);
}
verifyProcess(strpos($html, 'ALTER TABLE hikvision_data') < strpos($html, 'Waiting for table metadata lock'));
verifyProcess(strpos($html, '12.34%') !== false && strpos($html, '&lt;state&gt;') !== false);
Request::$sleep = 1;
verifyProcess(strpos($m->act_Processes(), '>Sleep<') !== false);
verifyProcess(strpos($m->act_TableIoStats(), 'performance_schema') !== false);
$m->db->fail = true;
verifyProcess(strpos($m->act_TableIoStats(), 'Процеси') !== false);
verifyProcess(strpos($m->act_Processes(), 'secret') === false);
echo "OK MySQL process diagnostics\n";
