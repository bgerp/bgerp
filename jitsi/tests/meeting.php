<?php

/**
 * Изолирани проверки на адресите, подписа, правата и избора на доставчик.
 *
 * @category  vendors
 * @package   jitsi
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */

if (PHP_SAPI !== 'cli') exit("CLI only.\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
$checks = 0;
function check($ok, $message) { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
function tr($text) { return $text; }
function countR($items) { return count($items); }

class core_Manager {}
class core_ProtoSetup
{
    public static $id = '';
    public static function get($name) { return self::$id; }
    public function canDeinstall() { return true; }
}
class core_Packs { public static function isInstalled($name) { return true; } }
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
class dt { public static function now() { return '2026-01-01 10:00:00'; } public static function mysql2timestamp($d) { return strtotime($d . ' UTC'); } }
class keylist { public static function isIn($id, $list) { return strpos((string) $list, "|{$id}|") !== false; } }
class core_Users
{
    public static function getCurrent($part = 'id') { $u = array('id' => 1, 'names' => 'Test User', 'email' => ''); return $u[$part]; }
}
class eurooffice_Jwt
{
    public static function encode($claims, $secret) { return rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=') . '.' . hash('sha256', $secret); }
}
class jitsi_Setup { public static $conf = array('DOMAIN' => 'meet.jit.si'); public static function get($name) { return self::$conf[$name] ?? ''; } }
class core_Classes
{
    public static $providers = array(10 => 'jitsi_Provider');
    public static function getOptionsByInterface($name, $title) { return self::$providers; }
    public static function getName($id) { return self::$providers[$id] ?? null; }
}
class cls
{
    public static function load($name, $silent) { return class_exists($name); }
    public static function getInterface($interface, $name, $params, $silent)
    {
        $adapter = new $interface();
        $adapter->class = new $name();

        return $adapter;
    }
}

require_once dirname(__DIR__) . '/Provider.class.php';
require_once dirname(__DIR__, 2) . '/videocall/ProviderIntf.class.php';
require_once dirname(__DIR__, 2) . '/videocall/Meetings.class.php';
require_once dirname(__DIR__, 2) . '/videocall/Setup.class.php';


$provider = new jitsi_Provider();
$room = $provider->createRoom();
check(preg_match('/^[a-f0-9]{32}$/D', $room) === 1 && $room !== $provider->createRoom(), 'Random rooms');
$rec = (object) array('providerId' => 10, 'room' => $room);
$plain = 'https://meet.jit.si/' . $room;
check(videocall_Meetings::getRoomUrl($rec) === $plain && videocall_Meetings::getRoomUrl($rec, true) === $plain, 'No signature without secret');

jitsi_Setup::$conf = array('DOMAIN' => 'meet.example.org:8443', 'APP_ID' => 'erp', 'APP_SECRET' => 'synthetic');
check(videocall_Meetings::getRoomUrl($rec) === 'https://meet.example.org:8443/' . $room, 'External link is never signed');
$url = videocall_Meetings::getRoomUrl($rec, true);
check(strpos($url, '?jwt=') !== false, 'Signed');
$claims = json_decode(base64_decode(strtr(explode('.', explode('?jwt=', $url)[1])[0], '-_', '+/')), true);
check($claims['room'] === $room && $claims['iss'] === 'erp' && $claims['aud'] === 'erp' && $claims['sub'] === 'meet.example.org', 'Claims');
check($claims['exp'] === strtotime('2026-01-01 22:00:00 UTC') && $claims['context']['user'] === array('name' => 'Test User'), 'Expiry and user');
jitsi_Setup::$conf['APP_SECRET'] = '';
check(videocall_Meetings::getRoomUrl($rec, true) === null, 'Half configured');
jitsi_Setup::$conf = array('DOMAIN' => 'http://bad/x');
check(videocall_Meetings::getRoomUrl($rec) === null, 'Invalid domain');

foreach (array(array(1, 'join', 'powerUser'), array(7, 'join', 'powerUser'), array(9, 'join', 'no_one'), array(9, 'list', 'powerUser')) as $case) {
    $roles = 'powerUser';
    videocall_Meetings::on_AfterGetRequiredRoles(null, $roles, $case[1], (object) array('createdBy' => 1, 'invited' => '|7|'), $case[0]);
    check($roles === $case[2], 'Rights');
}
core_Classes::$providers = array();
foreach (array('list', 'add', 'join') as $action) {
    $roles = 'powerUser';
    videocall_Meetings::on_AfterGetRequiredRoles(null, $roles, $action, null, 1);
    check($roles === 'no_one', 'Hidden without provider');
}
check(videocall_Meetings::getDefaultProvider()['code'] === 'provider_unavailable', 'No provider');
core_Classes::$providers = array(10 => 'jitsi_Provider', 20 => 'other_Provider');
check(videocall_Meetings::getDefaultProvider()['code'] === 'provider_required', 'No implicit choice');
core_ProtoSetup::$id = '99';
check(videocall_Meetings::getDefaultProvider()['code'] === 'provider_unavailable', 'No fallback');

$setup = new videocall_Setup();
check($setup->canDeinstall() === false, 'Used by a provider');
core_Classes::$providers = array();
check($setup->canDeinstall() === true, 'Free without providers');

echo "OK - {$checks} checks\n";
