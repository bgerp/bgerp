<?php

/**
 * Диагностика на връзките с базата без реален сървър и без данни от инсталацията.
 *
 * @category  bgerp
 * @package   core
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */

if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function countR($value) { return is_array($value) ? count($value) : 0; }
function tr($text) { return $text; }
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function expect($ok) { check($ok, 'Template assertion failed'); }
foreach (array('Array', 'BaseClass', 'ET', 'Db', 'Debug', 'Html') as $file) {
    require dirname(__DIR__) . '/' . $file . '.class.php';
}
class_alias('core_Html', 'ht');
class_alias('core_Array', 'arr');

// Дебъгерът се стартира преди конфигурацията, включително при заявки без Authorization и ticket.
$_SERVER = $_GET = $_POST = array();
core_Debug::init();
define('EF_DB_HOST', 'primary.invalid:3307');
define('EF_DB_NAME', 'test');
define('EF_DB_USER', 'writer');
define('EF_DB_PASS', 'primary&<' . bin2hex(random_bytes(8)));
define('SEARCH_DB_PASS', 'replica"' . bin2hex(random_bytes(8)));
$other = 'other-' . bin2hex(random_bytes(8));
$db = new core_Db();
$db->dbPass = $other;
$db->__origDbPass = EF_DB_PASS;
$args = array('replica.invalid', 'reader', &$other, 'test');
$stack = array(
    array('class' => 'mysqli', 'type' => '->', 'function' => '__construct', 'args' => $args),
    array('class' => 'mysqli', 'type' => '->', 'function' => 'real_connect', 'args' => array('replica.invalid', 'reader', 'x', 'test')),
    array('function' => 'mysqli_connect', 'args' => $args),
    array('function' => 'mysqli_real_connect', 'args' => array_merge(array(null), $args)),
    array('class' => 'core_Db', 'type' => '->', 'function' => 'connect', 'object' => $db, 'args' => array()),
    array('function' => 'otherCall', 'args' => array(EF_DB_PASS, SEARCH_DB_PASS, 'keep', 'x')),
    array('class' => 'core_Debug', 'type' => '::', 'function' => 'errorHandler', 'args' => array(E_WARNING, 'message', 'file', 12, array('password' => $other))),
    array('class' => 'mysqli', 'type' => '->', 'function' => 'change_user', 'args' => array('reader', $other, 'test')),
    array('function' => 'mysqli_change_user', 'args' => array(null, 'reader', $other, 'test')),
    array('class' => 'mysqli', 'type' => '->', 'function' => 'connect', 'args' => $args),
);
$dump = array('db' => $db, 'options' => (object) array('dbPass' => $other, '__origDbPass' => 'x', 'code' => 1045));
$state = core_Debug::prepareErrorState('TEST', '500 connection', 'connection ' . EF_DB_PASS, $dump, $stack, '', __FILE__, __LINE__);
check($state['stack'][1]['args'][2] === '[redacted]' && $state['stack'][5]['args'][3] === 'x', 'Only the password argument is masked');
check($state['dump']['options']->__origDbPass === '[redacted]' && $state['dump']['options']->code === 1045, 'Keep the error code');
check($state['stack'][0]['args'][0] === 'replica.invalid' && $state['stack'][0]['args'][3] === 'test', 'Keep the endpoint and database');
check($state['stack'][6]['args'] === array(E_WARNING, 'message', 'file', 12), 'Keep error location without local variables');
check($state['dump']['db']->dbHost === EF_DB_HOST && $state['dump']['db']->dbName === EF_DB_NAME, 'Keep useful database details');
check($db->dbPass === $other && $db->__origDbPass === EF_DB_PASS && $dump['options']->__origDbPass === 'x', 'Live credentials unchanged');
check($other !== '[redacted]' && $stack[0]['args'][2] === $other, 'Referenced arguments unchanged');

// Стар запис се показва и директно от журнала, след декодиране от JSON.
$html = core_Debug::getTraceAsHtml(json_decode(json_encode($stack)));
$cache = new ReflectionProperty('core_Db', 'linkPasswords');
$cache->setAccessible(true);
$cache->setValue(null, array('host' => array('user' => array('test' => $other))));
$objectHtml = core_Html::mixedToHtml($db, 3, 8);
$json = json_encode($state, JSON_UNESCAPED_SLASHES);
check(is_string($json) && strpos($html, 'otherCall') !== false && strpos($html, 'keep') !== false, 'Readable diagnostics');
foreach (array($json, serialize($state), $html, $objectHtml) as $result) {
    foreach (array(EF_DB_PASS, SEARCH_DB_PASS, $other) as $secret) {
        check(strpos(html_entity_decode($result, ENT_QUOTES, 'UTF-8'), $secret) === false, 'Password in diagnostics');
        check(strpos($result, json_encode($secret)) === false, 'JSON-encoded password in diagnostics');
    }
}
// Последният запис може да е непълен след ограничаването на голям стек.
$partial = array($stack[0], array('file' => 'partial.php'));
list($trace) = core_Debug::analyzeStack($partial);
check(strpos(core_Debug::getTraceAsHtml($trace), 'mysqli') !== false, 'Keep complete frames when the stack is truncated');
echo "PASS: database credentials masked in diagnostics, live values unchanged\n";
