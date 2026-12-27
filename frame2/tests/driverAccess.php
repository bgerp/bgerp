<?php

// Проверка без база: php frame2/tests/driverAccess.php
if (PHP_SAPI !== 'cli') exit("CLI only.\n");

function countR($items) { return count($items); }
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
class core_Master
{
    public static function fetchRec($rec) { return $rec; }
}
class core_Users
{
    public static function getCurrent() { return 7; }
}
class core_Classes
{
    public static $options = array(1 => 'A', 2 => 'B', 3 => 'C');
    public static function getOptionsByInterface($interface, $field) { return self::$options; }
}
class cls
{
    public static $loaded = array();
    public static function load($id, $silent) { self::$loaded[] = $id; return $id !== 99; }
    public static function existsMethod($object, $method) { return method_exists($object, $method); }
    public static function get($id, $params = array())
    {
        return is_numeric($id) ? new AccessDriver($id) : new $id();
    }
}
class AccessDriver
{
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function canSelectDriver($userId) { return $userId === 7 && $this->id >= 2; }
}

require dirname(__DIR__, 2) . '/embed/Manager.class.php';
require dirname(__DIR__) . '/Reports.class.php';

function addRoles($userId, $rec = null, $roles = 'powerUser')
{
    cls::$loaded = array();
    frame2_Reports::on_AfterGetRequiredRoles(new frame2_Reports(), $roles, 'add', $rec, $userId);
    return $roles;
}

check(addRoles(null) === 'powerUser' && cls::$loaded === array(1, 2), 'Stop at the first allowed driver');
check(addRoles(8) === 'no_one' && cls::$loaded === array(1, 2, 3), 'Check every option before denying');
check(addRoles(7, null, 'no_one') === 'no_one' && !cls::$loaded, 'Preserve an existing denial');
check(addRoles(7, (object) array('driverClass' => 1)) === 'no_one', 'Check the requested driver separately');
check(frame2_Reports::getAvailableDriverOptions(7) === array(2 => 'B', 3 => 'C'), 'Keep all options on the form');
core_Classes::$options = array(99 => 'Unavailable');
check(addRoles(7) === 'no_one', 'A missing class does not grant access');
core_Classes::$options = array();
check(addRoles(7) === 'no_one', 'No registered drivers');
echo "PASS: report driver permissions and full form options\n";
