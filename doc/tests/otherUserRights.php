<?php

/**
 * Проверки за друг потребител през реалните модели и плъгини, без база данни.
 * php doc/tests/otherUserRights.php
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException($message, 0, $level, $file, $line);
});

function countR($value) { return is_countable($value) ? count($value) : 0; }
function haveRole($roles, $userId = null) { return core_Users::haveRole($roles, $userId); }
class core_Users
{
    const SYSTEM_USER = -1;
    public static $current;
    public static function getCurrent() { return self::$current; }
    public static function haveRole($roles, $userId = null)
    {
        $id = $userId ?? self::$current;
        $granted = $id >= 20 ? array('user', 'partner') : array('user', 'powerUser', 'officer', 'executive');
        if ($id == 11) $granted[] = 'admin';

        return (bool) array_intersect(array_map('trim', explode(',', $roles)), $granted);
    }
}
class Users extends core_Users {}
class core_Packs
{
    public static $colab = true;
    public static function isInstalled($pack) { return $pack === 'colab' && self::$colab; }
}
class Mode
{
    public static $values = array();
    public static function push($key, $value) { self::$values[$key][] = $value; }
    public static function pop($key) { array_pop(self::$values[$key]); }
    public static function get($key) { return !empty(self::$values[$key]) ? end(self::$values[$key]) : null; }
    public static function is($key) { return self::get($key) === true; }
}
class cls
{
    public static $instances = array();
    public static function get($name) { return self::$instances[$name] ?? (self::$instances[$name] = new $name()); }
    public static function haveInterface($name, $mvc) { return false; }
}
class keylist { public static function isIn($id, $list) { return strpos($list ?? '', "|{$id}|") !== false; } }
class type_Set { public static function toArray($value) { return $value ? explode(',', $value) : array(); } }
class doc_Threads
{
    public static function haveRightFor($action, $rec, $userId = null)
    {
        return in_array($userId ?? core_Users::getCurrent(), array(11, 13));
    }
    public static function fetch($id)
    {
        return (object) array('id' => $id, 'folderId' => 7, 'firstContainerId' => 100,
            'createdBy' => 21, 'visibleForPartners' => 'yes');
    }
}
class colab_Folders
{
    public static function getSharedFolders($userId) { return $userId == 21 ? array(7) : array(); }
}
class doc_Folders
{
    public static function fetch($id) { return (object) array('state' => $id == 8 ? 'closed' : 'active'); }
}
class doc_Containers
{
    public static function fetchField($id, $field) { return 'yes'; }
    public static function getDocument($id) { return new self(); }
    public function getInstance() { return cls::get('OtherUserDocument'); }
}

$root = dirname(__DIR__, 2);
require $root . '/core/BaseClass.class.php';
class core_Mvc extends core_BaseClass
{
    public static $record;
    public static function fetch($id, $fields = '*', $cache = true) { return clone self::$record; }
    public static function fetchRec($rec) { return is_object($rec) ? $rec : static::fetch($rec); }
    public static function fetchField($id, $field) { return self::$record->{$field}; }
}
require $root . '/core/Manager.class.php';
require $root . '/core/Master.class.php';
require $root . '/core/Plugin.class.php';
require $root . '/doc/DocumentPlg.class.php';
require $root . '/doc/plg/Close.class.php';
require $root . '/plg/Clone.class.php';
require $root . '/planning/plg/StateManager.class.php';
require $root . '/colab/Threads.class.php';

class OtherUserDriver
{
    public function getNextRefreshDates($rec) { return array(); }
    public function canSelectDriver($userId) { return $userId != 13; }
}
class embed_Manager extends core_Master
{
    public $canPsingle = 'user', $canCloneuserdata = 'user', $canClonesysdata = 'admin';
    public $minRangForEditForeignDoc = 'officer';
    public function __construct()
    {
        $state = $this instanceof cal_Tasks ? new planning_plg_StateManager() : new doc_plg_Close();
        $this->_plugins = array(new doc_DocumentPlg(), new plg_Clone(), $state);
    }
    public static function getDriver($rec) { return new OtherUserDriver(); }
    protected static function findAvailableDriverOptions($userId, $firstOnly) { return true; }
    public function canAddToThread($id) { return true; }
    public function canAddToFolder($id) { return true; }
}
class OtherUserDocument extends embed_Manager
{
    public $canAdd = 'user', $canClone = 'user', $canClonerec = 'user', $canEdit = 'powerUser', $canSingle = 'powerUser';
}
class OtherUserMaster extends core_Master
{
    public $canClose = 'powerUser', $canSingle = 'admin', $canPsingle = 'no_one';
    public function __construct() { $this->_plugins = array(new doc_plg_Close()); }
}
require $root . '/cal/Tasks.class.php';
require $root . '/frame2/Reports.class.php';

// Временният преглед в сесията на питащия също не трябва да променя чуждите права.
function checkRights($class, $action, $rec, $target, $caller, $expected)
{
    global $checks, $errors;
    core_Mvc::$record = $rec;
    $cache = new ReflectionProperty('core_Manager', 'cacheRights');
    $cache->setAccessible(true);
    $cases = array('own' => $target, 'other' => $caller);
    if (isset($rec->containerId)) $cases['preview'] = $caller;
    foreach ($cases as $case => $current) {
        $cache->setValue(null, array());
        core_Users::$current = $current;
        $allowed = $case === 'preview' ? array($rec->containerId => $rec->containerId) : array();
        Mode::push('AllowedContainerIdArr', $allowed);
        $actual = $class::haveRightFor($action, clone $rec, $case === 'own' ? null : $target);
        Mode::pop('AllowedContainerIdArr');
        $checks++;
        if ($actual !== $expected) {
            $errors[] = "{$class} {$action} {$rec->state} {$case}, caller {$current}, target {$target}, expected " . (int) $expected;
        }
    }
}

$checks = 0;
$errors = array();
$draft = (object) array('id' => 1, 'state' => 'draft', 'createdBy' => 19, 'threadId' => 5, 'folderId' => 7, 'containerId' => 101);
$report = clone $draft;
$report->state = 'active';
$report->driverClass = 1;
$report->sharedUsers = $report->changeFields = '';
foreach (array('edit', 'refresh', 'close', 'clonerec') as $action) {
    checkRights('frame2_Reports', $action, $report, 11, 12, true);
    checkRights('frame2_Reports', $action, $report, 12, 11, false);
}
checkRights('frame2_Reports', 'close', $report, 13, 11, false);
checkRights('frame2_Reports', 'refresh', $report, 12, 14, false);
$report->state = 'closed';
checkRights('frame2_Reports', 'refresh', $report, 11, 12, false);
checkRights('cal_Tasks', 'edit', $draft, 11, 12, true);
checkRights('cal_Tasks', 'edit', $draft, 12, 11, false);
$task = clone $draft;
foreach (array('close' => 'active', 'stop' => 'active', 'wakeup' => 'closed', 'activate' => 'draft') as $action => $state) {
    $task->state = $state;
    checkRights('cal_Tasks', $action, $task, 11, 12, true);
    checkRights('cal_Tasks', $action, $task, 12, 11, false);
}
$pending = clone $draft;
$pending->state = 'pending';
checkRights('cal_Tasks', 'edit', $pending, 11, 12, false);
$partnerDraft = clone $draft;
$partnerDraft->createdBy = 22;
checkRights('OtherUserDocument', 'edit', $partnerDraft, 22, 11, true);
checkRights('OtherUserDocument', 'edit', $partnerDraft, 12, 22, false);

// Служител 11 и партньор 21 имат достъп до нишката, 12 и 22 нямат.
foreach (array('add', 'clone', 'cloneuserdata', 'clonerec') as $action) {
    checkRights('OtherUserDocument', $action, $draft, 11, 22, true);
    checkRights('OtherUserDocument', $action, $draft, 12, 11, false);
    checkRights('OtherUserDocument', $action, $draft, 21, 12, true);
    checkRights('OtherUserDocument', $action, $draft, 22, 11, false);
}
$first = clone $draft;
$first->containerId = 100;
checkRights('OtherUserDocument', 'clonerec', $first, 11, 22, true);
checkRights('OtherUserDocument', 'clonerec', $first, 22, 11, false);
$first->createdBy = core_Users::SYSTEM_USER;
checkRights('OtherUserDocument', 'clonerec', $first, 11, 13, true);
checkRights('OtherUserDocument', 'clonerec', $first, 13, 11, false);
$new = (object) array('folderId' => 7, 'state' => 'draft');
checkRights('OtherUserDocument', 'add', $new, 22, 21, false);
$new->folderId = 8;
checkRights('OtherUserDocument', 'add', $new, 11, 12, false);

// При недокументен модел без нишка остава проверката за единичен изглед.
$plain = (object) array('id' => 3, 'state' => 'active');
checkRights('OtherUserMaster', 'close', $plain, 11, 13, true);
checkRights('OtherUserMaster', 'close', $plain, 13, 11, false);
checkRights('OtherUserMaster', 'close', $draft, 13, 12, true);
checkRights('OtherUserMaster', 'close', $draft, 12, 13, false);
core_Packs::$colab = false;
checkRights('OtherUserDocument', 'add', $draft, 11, 12, true);
checkRights('OtherUserDocument', 'add', $draft, 12, 11, false);

if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}
echo "OK: {$checks} other user rights checks\n";
