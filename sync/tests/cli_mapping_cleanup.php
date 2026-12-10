<?php

/**
 * Isolated checks of stale sync mapping cleanup. No database or application boot.
 * Run: php sync/tests/cli_mapping_cleanup.php
 *
 * @category bgerp
 * @package sync
 * @author Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license GPL 3
 * @since v 0.1
 */
if (PHP_SAPI !== 'cli') exit("Run from CLI.\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$checks = 0;
function check($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}
function expect($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function reportException($exception) { core_Manager::$exceptions[] = $exception; }
class core_exception_Redirect extends Exception {}
class core_Mvc {}
class core_Manager extends core_Mvc
{
    public static $rows = array();
    public static $notices = array();
    public static $warnings = array();
    public static $exceptions = array();
    public static $deleted = array();
    public static function getQuery() { return new CleanupMapQuery(); }
    public static function logNotice($message) { self::$notices[] = $message; }
    public static function logWarning($message) { self::$warnings[] = $message; }
    public static function delete($condition)
    {
        check($condition[0] === '#id = [#1#] AND #classId = [#2#] AND #remoteId = [#3#] AND #localId = [#4#]', 'Delete must compare the complete checked mapping');
        $rec = self::$rows[$condition[1]] ?? null;
        if (!$rec || ($rec->classId ?? null) !== $condition[2] || ($rec->remoteId ?? null) !== $condition[3] || ($rec->localId ?? null) !== $condition[4]) return 0;
        self::$deleted[] = $condition[1];
        unset(self::$rows[$condition[1]]);
        return 1;
    }
}
class cls
{
    public static $models = array();
    public static function load($class, $silent = false) { return isset(self::$models[$class]); }
    public static function get($class) { return self::$models[$class]; }
}
class sync_Settings
{
    public static $renewals = 0;
    public static $failAfter = PHP_INT_MAX;
    public static function renewImportLock($force = false)
    {
        check($force === true, 'Each batch must force lock renewal');
        return ++self::$renewals <= self::$failAfter;
    }
}
class CleanupMapQuery
{
    private $classId;
    private $afterId = 0;
    private $limit = PHP_INT_MAX;
    private $grouped = false;
    private $rows;
    public function where($condition)
    {
        if (is_array($condition)) {
            check($condition[0] === '#classId = [#1#] AND #localId > 0 AND #id > [#2#]', 'Batch must use class and keyset cursor with positive local IDs');
            $this->classId = $condition[1];
            $this->afterId = $condition[2];
        } else {
            check($condition === '#classId > 0 AND #localId > 0', 'Class scan must exclude empty or invalid links');
        }
    }
    public function groupBy($field) { check($field === 'classId', 'Class scan must group classes'); $this->grouped = true; }
    public function show($fields) {}
    public function orderBy($field, $direction) { check($field === 'id' && $direction === 'ASC', 'Batch cursor needs stable ID order'); }
    public function limit($limit) { $this->limit = $limit; }
    public function fetchAll()
    {
        $rows = array();
        foreach (core_Manager::$rows as $rec) {
            if (($rec->classId ?? 0) <= 0 || ($rec->localId ?? 0) <= 0 || ($rec->id ?? 0) <= $this->afterId) continue;
            if ($this->classId !== null && ($rec->classId ?? null) !== $this->classId) continue;
            $rows[$this->grouped ? $rec->classId : $rec->id] = clone $rec;
        }
        ksort($rows);
        return array_slice($rows, 0, $this->limit, true);
    }
    public function fetch()
    {
        if ($this->rows === null) $this->rows = array_values($this->fetchAll());
        return array_shift($this->rows) ?: false;
    }
}
class CleanupModel extends core_Mvc
{
    public $className = 'Fixture_Items';
    public $dbTableName = 'fixture_items';
    public $db;
    public $rows = array();
    public $cached = array();
    public $queries = 0;
    public $fetches = 0;
    public $queryFailureAt = PHP_INT_MAX;
    public $queryException;
    public $beforeFetch;
    public function __construct() { $this->db = new CleanupDb($this); }
    public function getQuery() { throw new RuntimeException('Physical cleanup must bypass model visibility filters'); }
    public function fetch($id, $fields = '*', $cache = true)
    {
        throw new RuntimeException('Physical cleanup must bypass filtered and cached fetch');
    }
}
class CleanupDb
{
    private $model;
    public function __construct($model) { $this->model = $model; }
    public function query($sql)
    {
        check(preg_match('/^SELECT `id` FROM `fixture_items` WHERE `id` IN \(([0-9,]+)\)( LIMIT 1)?$/D', $sql, $match), 'Physical lookup must use a validated table and integer IDs only');
        $ids = array_map('intval', explode(',', $match[1]));
        if (!empty($match[2])) {
            check(count($ids) === 1, 'Confirmation must check the same single local primary key');
            $this->model->fetches++;
            if ($this->model->beforeFetch) call_user_func($this->model->beforeFetch, $this->model, $ids[0]);
        } else {
            if (++$this->model->queries >= $this->model->queryFailureAt) {
                throw $this->model->queryException ?: new RuntimeException('Injected database failure');
            }
        }
        return (object) array('rows' => array_values(array_intersect_key($this->model->rows, array_fill_keys($ids, true))));
    }
    public function fetchObject($result) { return array_shift($result->rows) ?: false; }
    public function freeResult($result) {}
}
require $argv[1] ?? dirname(__DIR__) . '/Map.class.php';
function fixture()
{
    core_Manager::$rows = core_Manager::$notices = core_Manager::$warnings = core_Manager::$exceptions = core_Manager::$deleted = array();
    sync_Map::$imported = array();
    sync_Settings::$renewals = 0;
    sync_Settings::$failAfter = PHP_INT_MAX;
    cls::$models = array(1 => new CleanupModel());
    return cls::$models[1];
}
function mapping($id, $localId, $classId = 1)
{
    core_Manager::$rows[$id] = (object) array('id' => $id, 'classId' => $classId, 'remoteId' => 1000 + $id, 'localId' => $localId);
}

$model = fixture();
foreach (array(1 => 'active', 2 => 'rejected', 3 => 'closed') as $id => $state) {
    $model->rows[$id] = (object) array('id' => $id, 'state' => $state);
    mapping($id, $id);
}
foreach (array(4 => 9, 5 => 9, 6 => 0, 7 => null, 8 => -1) as $id => $localId) mapping($id, $localId);
mapping(9, 1, 999);
mapping(10, 1, 2);
cls::$models[2] = new stdClass();
$model->cached[9] = (object) array('id' => 9);
$before = serialize($model->rows);
sync_Map::$imported['Fixture_Items'] = array(1004 => 9, 1005 => sync_Map::IMPORT_FAILED);
check(sync_Map::cleanupMissingLocalRecords(2) === 2, 'Only stale positive mappings should be removed');
check(core_Manager::$deleted === array(4, 5), 'Cleanup deleted a present, invalid, or unverifiable target');
check(serialize($model->rows) === $before && $model->fetches === 2, 'Cleanup must not mutate local models or fetch every existing row');
check(!isset(sync_Map::$imported['Fixture_Items'][1004]) && sync_Map::$imported['Fixture_Items'][1005] === sync_Map::IMPORT_FAILED, 'Only matching numeric request-cache entries may be cleared');
check(count(core_Manager::$notices) === 1 && strpos(core_Manager::$notices[0], ': 2') !== false, 'Cleanup needs one aggregate notice with actual count');
check(sync_Map::cleanupMissingLocalRecords(2) === 0 && count(core_Manager::$notices) === 1, 'Repeat cleanup must be a silent no-op');

foreach (array('reappeared', 'mapping changed', 'confirmation failed') as $case) {
    $model = fixture();
    mapping(1, 9);
    sync_Map::$imported['Fixture_Items'][1001] = 9;
    $model->beforeFetch = function ($model, $id) use ($case) {
        if ($case === 'reappeared') $model->rows[$id] = (object) array('id' => $id);
        if ($case === 'mapping changed') core_Manager::$rows[1]->localId = 10;
        if ($case === 'confirmation failed') throw new RuntimeException('Injected confirmation failure');
    };
    check(sync_Map::cleanupMissingLocalRecords() === ($case === 'confirmation failed' ? false : 0), 'Unexpected result for ' . $case);
    check(isset(core_Manager::$rows[1]) && !core_Manager::$deleted && sync_Map::$imported['Fixture_Items'][1001] === 9, 'Unconfirmed absence or reassignment must preserve mapping/cache');
}

$model = fixture();
mapping(1, 9);
mapping(2, 10);
$model->queryFailureAt = 2;
check(sync_Map::cleanupMissingLocalRecords(1) === false, 'A partial database failure must remain retryable');
check(core_Manager::$deleted === array(1) && isset(core_Manager::$rows[2]) && count(core_Manager::$notices) === 1, 'Partial cleanup must report confirmed deletions and retain unchecked rows');
$model = fixture();
mapping(1, 9);
mapping(2, 10);
sync_Settings::$failAfter = 1;
check(sync_Map::cleanupMissingLocalRecords(1) === false, 'Lost import lock must stop cleanup');
check(core_Manager::$deleted === array(1) && isset(core_Manager::$rows[2]) && $model->queries === 1, 'Cleanup must not query or delete a batch after lock loss');

$model = fixture();
mapping(1, 9);
$model->queryFailureAt = 1;
$model->queryException = new core_exception_Redirect('Injected redirect');
$redirected = false;
try { sync_Map::cleanupMissingLocalRecords(); } catch (core_exception_Redirect $e) { $redirected = true; }
check($redirected && isset(core_Manager::$rows[1]), 'Redirect must propagate without deleting unchecked mappings');

$model = fixture();
foreach (array(9, '9', 10, sync_Map::IMPORT_IN_PROGRESS, sync_Map::IMPORT_SKIPPED) as $index => $cached) {
    mapping($index + 1, 9);
    sync_Map::$imported['Fixture_Items'][1001 + $index] = $cached;
}
check(sync_Map::cleanupMissingLocalRecords() === 5, 'All confirmed missing targets should be cleaned');
check(!isset(sync_Map::$imported['Fixture_Items'][1001]) && !isset(sync_Map::$imported['Fixture_Items'][1002]), 'Removed numeric targets should leave the request cache');
check(sync_Map::$imported['Fixture_Items'][1003] === 10 && sync_Map::$imported['Fixture_Items'][1004] === sync_Map::IMPORT_IN_PROGRESS && sync_Map::$imported['Fixture_Items'][1005] === sync_Map::IMPORT_SKIPPED, 'Different targets and state markers must survive cache cleanup');

$model = fixture();
for ($id = 1; $id <= 1000; $id++) {
    $model->rows[$id] = (object) array('id' => $id);
    mapping($id, $id);
}
check(sync_Map::cleanupMissingLocalRecords(100) === 0 && $model->queries === 10 && $model->fetches === 0, 'Existing mappings must be checked in batches, not with one fetch per row');
echo 'PASS: ' . $checks . ' cleanup checks; PHP ' . PHP_VERSION . "; no DB or application data\n";
