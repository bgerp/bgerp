<?php

/**
 * Behavioral tests for scheduling, locks and completion of the real AutoSync.
 * Clock, transport and persistence are fixtures; no DB/network or sleeps are used.
 * Run: php sync/tests/cli_auto_sync.php
 *
 * @category bgerp
 * @package sync
 * @author Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license GPL 3
 * @since v 0.1
 */
class core_Manager
{
    public $db;
    public static $successful = 0;
    public static $repairs = 0;
    public static $failRepair = false;
    public static function logErr($message) {}
    public static function logDebug($message) {}
    public function invoke($event, $args = array())
    {
        if ($event === 'AfterSuccessfulSyncImport') { self::$successful++; }
        if ($event === 'AfterRepairSyncImport') {
            expect(cls::$settings->db->held && core_Users::$depth > 0, 'Repair ran without lock/system user');
            self::$repairs++;
            if (self::$failRepair) { throw new RuntimeException('Injected repair failure'); }
            $args[0] .= 'Repaired mapped records';
        }
    }
}
class core_App { public static function setTimeLimit($seconds) {} }
class core_Packs { public static function isInstalled($pack) { return false; } }
class sync_Setup
{
    public static $config;
    public static function get($key) { return self::$config[$key] ?? ''; }
    public static function getSyncPass() { return self::get('PASS'); }
}
class Request
{
    public static $forced = true;
    public static function get($key) { return $key === 'forced' && self::$forced; }
}
class dt
{
    public static $date = '2026-09-13';
    public static $time = '05:33';
    public static $dates = array();
    public static function mysql2verbal($value, $format)
    {
        return $format === 'Y-m-d' ? (array_shift(self::$dates) ?: self::$date) : self::$time;
    }
}
class core_Permanent
{
    const FOREVER_VALUE = 0;
    public static $values = array();
    public static $fail = false;
    public static function get($key) { return self::$values[$key] ?? null; }
    public static function set($key, $value, $lifetime)
    {
        if (self::$fail) { return false; }
        self::$values[$key] = $value;
        return true;
    }
}
class Mode
{
    public static $values = array();
    public static $stack = array();
    public static function get($key) { return self::$values[$key] ?? null; }
    public static function push($key, $value)
    {
        self::$stack[$key][] = self::get($key);
        self::$values[$key] = $value;
    }
    public static function pop($key) { self::$values[$key] = array_pop(self::$stack[$key]); }
}
class core_Users
{
    public static $depth = 0;
    public static function forceSystemUser() { self::$depth++; }
    public static function cancelSystemUser() { self::$depth--; }
}
class sync_Helper
{
    public static $requests = array();
    public static $fail = false;
    public static function getDataFromUrl($controller)
    {
        self::$requests[] = $controller;
        if (self::$fail) { throw new RuntimeException('Injected transport failure'); }
        return array('Fixture' => array(1 => (object) array('name' => 'New')));
    }
    public static function getCompositeController($managers) { return new stdClass(); }
}
class sync_Map
{
    public static $imported = array();
    public static $importErrors = 0;
    public static $fail = false;
    public static $calls = 0;
    public static $loseLock = false;
    public static function shouldUpdate($update) { return $update ?? false; }
    public static function importRec($class, $id, &$res, $controller, $update)
    {
        self::$calls++;
        if (self::$loseLock) { cls::$settings->db->owned = false; }
        if (self::$fail) { self::$importErrors++; }
        return self::$fail ? 0 : 1;
    }
}
class SyncAutoDb
{
    public $dbName = 'sync_auto_fixture';
    public $busy = false;
    public $owned = true;
    public $held = false;
    public $markOnAcquire = false;
    public $queries = array();
    public function query($sql, $silent = false)
    {
        $this->queries[] = $sql;
        if (strpos($sql, 'GET_LOCK(') !== false) {
            $this->held = !$this->busy;
            if ($this->markOnAcquire) { core_Permanent::$values[sync_Settings::LAST_AUTO_SYNC_KEY] = dt::$date; }
            return array('acquired' => $this->held ? 1 : 0);
        }
        if (strpos($sql, 'IS_USED_LOCK(') !== false) { return array('owned' => $this->owned ? 1 : 0); }
        if (strpos($sql, 'RELEASE_LOCK(') !== false) { $this->held = false; return true; }
        throw new RuntimeException('Unexpected SQL');
    }
    public function fetchArray($result) { return $result; }
}
class cls
{
    public static $settings;
    public static function get($class) { return $class === 'sync_Settings' ? self::$settings : new core_Manager(); }
}
function countR($value) { return is_array($value) ? count($value) : 0; }
function expect($condition, $message = 'Expectation failed')
{
    if (!$condition) { throw new RuntimeException($message); }
    return $condition;
}
require dirname(__DIR__) . '/Settings.class.php';

class SyncAutoSettings extends sync_Settings
{
    public function cron_AutoSync()
    {
        // Keep the real automatic path without sleeping in the test process.
        for ($seed = 0; ; $seed++) {
            mt_srand($seed);
            if (mt_rand(0, 59) === 0) { break; }
        }
        mt_srand($seed);

        return parent::cron_AutoSync();
    }
}

function resetAutoFixture()
{
    cls::$settings = new SyncAutoSettings();
    cls::$settings->db = new SyncAutoDb();
    sync_Setup::$config = array('EXPORT_URL' => 'https://master.test', 'AUTO_SYNC_TIME' => '05:33',
        'SYS_ID' => 'client', 'PASS' => 'fixture-secret');
    dt::$date = '2026-09-13'; dt::$time = '05:33'; dt::$dates = array();
    Request::$forced = false;
    core_Permanent::$values = array(); core_Permanent::$fail = false;
    sync_Helper::$requests = array(); sync_Helper::$fail = false;
    sync_Map::$fail = sync_Map::$loseLock = false; sync_Map::$calls = 0;
    core_Manager::$successful = core_Manager::$repairs = core_Users::$depth = 0;
    core_Manager::$failRepair = false;
    Mode::$values = Mode::$stack = array();
    return cls::$settings;
}
$tests = array();
foreach (array('no URL', 'before time', 'already attempted') as $reason) {
    $tests['schedule gate: ' . $reason] = function ($settings) use ($reason) {
        if ($reason === 'no URL') { sync_Setup::$config['EXPORT_URL'] = ''; }
        if ($reason === 'before time') { dt::$time = '05:32'; }
        if ($reason === 'already attempted') { core_Permanent::$values[sync_Settings::LAST_AUTO_SYNC_KEY] = dt::$date; }
        $settings->cron_AutoSync();
        expect(!sync_Helper::$requests, 'Schedule gate contacted the master');
        if ($reason === 'no URL') {
            expect(!$settings->db->queries && core_Manager::$repairs === 0, 'Unconfigured client started repairs');
        } else {
            expect(core_Manager::$repairs === 1 && core_Manager::$successful === 0, 'Skipped daily import did not repair mapped records');
        }
    };
}
$tests['empty time runs on consecutive minute ticks without a daily marker'] = function ($settings) {
    sync_Setup::$config['AUTO_SYNC_TIME'] = '';
    dt::$time = '00:01';
    $settings->cron_AutoSync();
    dt::$time = '00:02';
    $settings->cron_AutoSync();
    expect(count(sync_Helper::$requests) === 2 && core_Manager::$successful === 2, 'Minute ticks did not both import');
    expect(!core_Permanent::$values, 'Minute mode consumed the daily attempt');
    core_Permanent::$values[sync_Settings::LAST_AUTO_SYNC_KEY] = dt::$date;
    $settings->cron_AutoSync();
    expect(count(sync_Helper::$requests) === 3, 'An earlier daily run blocked minute mode');
};
$tests['empty time retries after a busy mutex or transport failure'] = function ($settings) {
    sync_Setup::$config['AUTO_SYNC_TIME'] = '';
    $settings->db->busy = true;
    expect($settings->cron_AutoSync() === false && !sync_Helper::$requests, 'Busy minute import contacted master');
    $settings->db->busy = false;
    sync_Helper::$fail = true;
    try { $settings->cron_AutoSync(); }
    catch (RuntimeException $e) { expect($e->getMessage() === 'Injected transport failure'); }
    expect(!$settings->db->held && !core_Permanent::$values, 'Failed minute run leaked its lock or date');
    sync_Helper::$fail = false;
    $settings->cron_AutoSync();
    expect(core_Manager::$successful === 1, 'Next minute did not recover');
};
$tests['empty time waits for a URL and recovers from incomplete credentials'] = function ($settings) {
    sync_Setup::$config['AUTO_SYNC_TIME'] = '';
    sync_Setup::$config['EXPORT_URL'] = '';
    $settings->cron_AutoSync();
    expect(!sync_Helper::$requests && !$settings->db->queries, 'A fresh installation contacted a missing master');
    sync_Setup::$config['EXPORT_URL'] = 'https://master.test';
    sync_Setup::$config['PASS'] = '';
    expect($settings->cron_AutoSync() === false && !sync_Helper::$requests, 'Incomplete credentials contacted master');
    sync_Setup::$config['PASS'] = 'fixture-secret';
    $settings->cron_AutoSync();
    expect(core_Manager::$successful === 1 && !core_Permanent::$values, 'Fixed credentials did not recover on the next minute');
};
$tests['one attempt per date, including next date'] = function ($settings) {
    $settings->cron_AutoSync(); $settings->cron_AutoSync();
    expect(sync_Helper::$requests === array('sync_Settings'), 'Same date issued multiple exports');
    expect(core_Manager::$successful === 1 && sync_Map::$calls === 1, 'Successful import hook/count differs');
    dt::$date = '2026-09-14';
    $settings->cron_AutoSync();
    expect(count(sync_Helper::$requests) === 2 && core_Manager::$successful === 2, 'Next date did not run');
};
$tests['missing credentials never starts export'] = function ($settings) {
    sync_Setup::$config['SYS_ID'] = sync_Setup::$config['PASS'] = '';
    $settings->cron_AutoSync();
    expect(sync_Helper::$requests === array(), 'Missing credentials started a remote export');
};
$tests['busy mutex does not consume the daily attempt'] = function ($settings) {
    $settings->db->busy = true;
    expect($settings->cron_AutoSync() === false, 'Busy import reported success');
    expect(!core_Permanent::$values && !sync_Helper::$requests, 'Busy lock consumed an attempt');
};
foreach (array('credentials', 'marker', 'lost lock', 'import', 'transport') as $failure) {
    $tests['failure: ' . $failure] = function ($settings) use ($failure) {
        if ($failure === 'credentials') { sync_Setup::$config['PASS'] = ''; }
        if ($failure === 'marker') { core_Permanent::$fail = true; }
        if ($failure === 'lost lock') { $settings->db->owned = false; }
        if ($failure === 'import') { sync_Map::$fail = true; }
        if ($failure === 'transport') { sync_Helper::$fail = true; }
        try { expect($settings->cron_AutoSync() === false, 'Failed run reported success'); }
        catch (RuntimeException $e) { if ($failure !== 'transport' || $e->getMessage() !== 'Injected transport failure') { throw $e; } }
        expect(core_Manager::$successful === 0, 'Failed run invoked the successful completion hook');
        expect(!$settings->db->held && core_Users::$depth === 0, 'Failed run leaked lock or system user');
        expect(Mode::get('syncAutoImport') === null && Mode::get('syncing') === null, 'Failed run leaked modes');
        if (in_array($failure, array('credentials', 'marker'), true)) { expect(!sync_Helper::$requests, 'Invalid config/marker contacted master'); }
        if ($failure === 'lost lock') { expect(sync_Map::$calls === 0, 'Lost lock continued writing'); }
        if ($failure !== 'marker') {
            $requests = sync_Helper::$requests;
            expect($settings->cron_AutoSync() === 'Repaired mapped records', 'Skipped daily import did not repair records');
            expect(sync_Helper::$requests === $requests, 'Daily failure caused a second network request');
        }
    };
}
$tests['manual import does not consume cron attempt'] = function ($settings) {
    sync_Settings::importAll();
    expect(!core_Permanent::$values && core_Manager::$successful === 1, 'Manual import changed the daily marker');
};
foreach (array('already attempted', 'before time', 'not attempted', 'empty time') as $case) {
    $tests['forced cron only repairs: ' . $case] = function ($settings) use ($case) {
        Request::$forced = true;
        if ($case === 'already attempted') { core_Permanent::$values[sync_Settings::LAST_AUTO_SYNC_KEY] = dt::$date; }
        if ($case === 'before time') { dt::$time = '05:32'; }
        if ($case === 'empty time') { sync_Setup::$config['AUTO_SYNC_TIME'] = ''; }
        $markers = core_Permanent::$values;
        expect($settings->cron_AutoSync() === 'Repaired mapped records', 'Manual repair did not run');
        expect(!sync_Helper::$requests && sync_Map::$calls === 0 && core_Manager::$successful === 0, 'Forced cron started import');
        expect(core_Manager::$repairs === 1 && core_Permanent::$values === $markers, 'Repair changed daily scheduling');
        expect(!$settings->db->held && core_Users::$depth === 0, 'Repair leaked lock/system user');
    };
}
$tests['forced repair preserves a later automatic attempt'] = function ($settings) {
    Request::$forced = true;
    $settings->cron_AutoSync();
    Request::$forced = false;
    $settings->cron_AutoSync();
    $settings->cron_AutoSync();
    expect(count(sync_Helper::$requests) === 1 && core_Manager::$successful === 1 && core_Manager::$repairs === 2, 'Manual repair changed the daily import count or skipped scheduled repairs');
};
$tests['forced repair refuses a busy import lock'] = function ($settings) {
    Request::$forced = true;
    $settings->db->busy = true;
    expect($settings->cron_AutoSync() === false && core_Manager::$repairs === 0 && !sync_Helper::$requests, 'Busy lock allowed repair or import');
};
$tests['another daily attempt claimed before the lock still permits repairs'] = function ($settings) {
    $settings->db->markOnAcquire = true;
    expect($settings->cron_AutoSync() === 'Repaired mapped records', 'Claimed daily marker skipped repairs');
    expect(!sync_Helper::$requests && core_Manager::$repairs === 1 && !$settings->db->held, 'Claim race imported or leaked the lock');
};
$tests['repair failure restores the lock and system user'] = function ($settings) {
    Request::$forced = true;
    core_Manager::$failRepair = true;
    try { $settings->cron_AutoSync(); }
    catch (RuntimeException $e) {
        expect($e->getMessage() === 'Injected repair failure', 'Unexpected repair failure');
        expect(!$settings->db->held && core_Users::$depth === 0 && !sync_Helper::$requests, 'Failed repair leaked state');
        return;
    }
    throw new RuntimeException('Repair failure was not reached');
};
$tests['partial import repairs saved records but remains failed'] = function ($settings) {
    sync_Map::$fail = true;
    expect($settings->cron_AutoSync() === false, 'Partial import reported success');
    expect(core_Manager::$repairs === 1 && core_Manager::$successful === 0, 'Partial import did not separate repairs from successful cleanup');
};
$tests['partial import does not repair after losing its lock'] = function ($settings) {
    sync_Map::$fail = sync_Map::$loseLock = true;
    expect($settings->cron_AutoSync() === false, 'Lost-lock import reported success');
    expect(core_Manager::$repairs === 0 && core_Manager::$successful === 0, 'Lost-lock import ran post-processing');
};
$tests['midnight during jitter cancels the previous date'] = function ($settings) {
    Request::$forced = false;
    for ($seed = 0; ; $seed++) { mt_srand($seed); if (mt_rand(0, 59) === 0) { break; } }
    mt_srand($seed);
    dt::$dates = array('2026-09-13', '2026-09-14');
    $settings->cron_AutoSync();
    expect(!sync_Helper::$requests && !core_Permanent::$values, 'Midnight jitter ran for an expired date');
};
$tests['empty time continues across midnight during jitter'] = function ($settings) {
    sync_Setup::$config['AUTO_SYNC_TIME'] = '';
    Request::$forced = false;
    for ($seed = 0; ; $seed++) { mt_srand($seed); if (mt_rand(0, 59) === 0) { break; } }
    mt_srand($seed);
    dt::$dates = array('2026-09-13', '2026-09-14');
    $settings->cron_AutoSync();
    expect(count(sync_Helper::$requests) === 1 && !core_Permanent::$values, 'Minute mode incorrectly applied a date limit');
};
$failed = 0;
foreach ($tests as $name => $test) {
    $settings = resetAutoFixture();
    try { $test($settings); echo "PASS: {$name}\n"; }
    catch (Throwable $e) { $failed++; fwrite(STDERR, "FAIL: {$name}: {$e->getMessage()}\n"); }
}
exit($failed ? 1 : 0);
