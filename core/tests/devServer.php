<?php

/**
 * Тестовата инсталация (DEV_SERVER) не праща нищо навън.
 * Без база данни и без мрежа: всичко извън самите проверки липсва и дава грешка.
 * Стартиране: php core/tests/devServer.php [коренна папка на хранилищата]
 */
if (PHP_SAPI !== 'cli') {
    exit;
}

error_reporting(E_ALL & ~E_DEPRECATED);
$root = $argv[1] ?? dirname(__DIR__, 3);
$isDev = ($argv[2] ?? '') !== 'live';

if ($isDev) {
    define('DEV_SERVER', true);
}

foreach (array('EF_SALT', 'EF_USERS_PASS_SALT') as $const) {
    define($const, 'test');
}
define('EF_TEMP_PATH', __DIR__ . '/missing');

class core_BaseClass {}
class core_Manager extends core_BaseClass {}
class core_Master extends core_Manager {}
class core_Plugin {}
class core_Mvc extends core_BaseClass {}
class core_ProtoSetup {}
class embed_Manager extends core_Master {}
class embed_DriverIntf {}
class core_exception_Redirect extends Exception {}
class core_exception_Expect extends Exception
{
    public $type;
    public function __construct($message = '', $type = '', $dump = null)
    {
        parent::__construct($message);
        $this->type = $type;
    }
    public static function expect($condition, $message) { if (!$condition) throw new static($message); }
}
class cvc_Exception extends core_exception_Expect {}
class kone_Exception extends core_exception_Expect {}
class hikvision_Exception extends core_exception_Expect {}

/** Стига се само ако проверката е пропуснала. */
class PassedGuard extends Error {}
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function setIfNot(&$value) { throw new PassedGuard(); }
function arr() { throw new PassedGuard(); }
function expect($condition) { throw new PassedGuard(); }

$call = function ($class, $method, $args = array()) {
    $ref = new ReflectionMethod($class, $method);
    $ref->setAccessible(true);
    $obj = $ref->isStatic() ? null : (new ReflectionClass($class))->newInstanceWithoutConstructor();

    return $ref->invokeArgs($obj, $args);
};

// файл, клас, метод, параметри, очакван резултат: стойност или '!' за изключение
$cases = array(
    array('bgerp/sens2/Controllers', 'sens2_Controllers', 'setOutput', array('$a.b', 1), 'Тестова инсталация - изходът не е зададен'),
    array('bgerp/pwa/PushSubscriptions', 'pwa_PushSubscriptions', 'sendAlert', array(1, 'a', 'b'), array()),
    array('bgerp/xmpphp/Sender', 'xmpphp_Sender', 'send', array('a', 'b'), 'Тестова инсталация - съобщението не е изпратено'),
    array('bgerp/prosody/RestApi', 'prosody_RestApi', 'sendMessage', array('a', 'b'), array('status' => 503, 'message' => 'Тестова инсталация - заявката не е изпратена')),
    array('bgerp/remote/Authorizations', 'remote_Authorizations', 'cron_AlertForNotifications', array(), null),
    array('bgerp/remote/BgerpDriver', 'remote_BgerpDriver', 'cron_UpdateRemoteNotification', array(), null),
    array('bgerp/backup/Start', 'backup_Start', 'cron_Full', array(), null),
    array('bgerp/backup/Start', 'backup_Start', 'cron_BinLog', array(), null),
    array('bgerp/backup/Start', 'backup_Start', 'cron_Clean', array(), null),
    array('bgerp/backup/Start', 'backup_Start', 'cron_FileMan', array(), null),
    array('bgerp/backup/Start', 'backup_Start', 'saveConf', array(), false),
    array('bgerp/core/Backup', 'core_Backup', 'cron_Create', array(), null),
    array('bgerp/speedy/Adapter', 'speedy_Adapter', 'requestShipment', array(array()), '!'),
    array('bgerp/speedy/Adapter', 'speedy_Adapter', 'pickUp', array(array()), '!'),
    array('bgerp/speedy/Adapter', 'speedy_Adapter', 'cancelShipment', array('1', 'a'), '!'),
    array('bgerp/cvc/Adapter', 'cvc_Adapter', 'createWb', array(array()), '!'),
    array('bgerp/cvc/Adapter', 'cvc_Adapter', 'cancelWb', array('1'), '!'),
    array('bgerp/transpress/Adapter', 'transpress_Adapter', 'import', array(array()), '!'),
    array('bgerp/transpress/Adapter', 'transpress_Adapter', 'cancel', array('1'), '!'),
    array('bgerp/ssh/Actions', 'ssh_Actions', 'connect', array(), '!'),
    // Частните хранилища се проверяват, ако са до bgerp
    array('scada/kone/Api', 'kone_Api', 'call', array(array('a' => array('funcName' => 'deletePerson'))), '!'),
    array('scada/kone/Users', 'kone_Users', 'cron_syncUsers', array(), null),
    array('scada/kone/Users', 'kone_Users', 'cron_syncBase', array(), null),
    array('scada/kone/Users', 'kone_Users', 'cron_syncUsersInBuilding', array(), null),
    array('scada/hikvision/Api', 'hikvision_Api', 'execCurl', array(array('url' => array('apiName' => 'CardInfo/Record')), 'POST'), '!'),
    array('scada/hikvision/Api', 'hikvision_Api', 'execCurl', array(array('url' => array('apiName' => 'x')), 'PUT'), '!'),
    array('scada/hikvision/Devices', 'hikvision_Devices', 'setAccess', array(array('1|1' => array())), null),
    array('scada/hikvision/Devices', 'hikvision_Devices', 'cron_syncTime', array(), null),
    array('extrapack/eprfid/Sync', 'eprfid_Sync', 'cron_Sync', array(), null),
    array('extrapack/dim/Devices', 'dim_Devices', 'checkContacts', array(), null),
);

// Четенето остава: проверката не бива да го спира
$reads = array(
    array('bgerp/speedy/Adapter', 'speedy_Adapter', 'call', array('calculate/')),
    array('bgerp/transpress/Adapter', 'transpress_Adapter', 'call', array('integration/tracking.do')),
    array('bgerp/cvc/Adapter', 'cvc_Adapter', 'makeCall', array('get_status')),
    array('scada/kone/Api', 'kone_Api', 'call', array(array('a' => array('funcName' => 'getPersons')))),
    array('scada/hikvision/Api', 'hikvision_Api', 'execCurl', array(array('url' => array('apiName' => 'AcsEvent')), 'POST')),
    array('scada/hikvision/Api', 'hikvision_Api', 'execCurl', array(array('url' => array('apiName' => 'x')), 'GET')),
);

$checks = 0;
$errors = array();
$run = function ($case) use ($root, $call) {
    try {
        return array('res', $call($case[1], $case[2], $case[3]));
    } catch (core_exception_Expect $e) {
        return array(mb_stripos($e->getMessage(), 'тестова инсталация') !== false ? 'refused' : 'passed', $e->getMessage());
    } catch (Throwable $e) {
        return array('passed', $e->getMessage());
    }
};

foreach (array(1 => $cases, 0 => $reads) as $isGuarded => $list) {
    foreach ($list as $case) {
        $file = "{$root}/{$case[0]}.class.php";
        if (strpos($case[0], 'bgerp/') !== 0 && !is_file($file)) continue;
        require_once $file;
        // Без проверката saveConf() пуска tar
        if (!$isDev && $case[2] == 'saveConf') continue;
        $title = "{$case[1]}::{$case[2]}";
        list($kind, $res) = $run($case);
        $checks++;
        if (!$isDev || !$isGuarded) {
            // Без DEV_SERVER и при четене изпълнението продължава след проверката
            if ($kind != 'passed') $errors[] = "{$title}: спряно, а не трябва";
        } elseif ($case[4] === '!') {
            if ($kind != 'refused') $errors[] = "{$title}: не е отказано ({$res})";
        } elseif ($kind != 'res' || $res !== $case[4]) {
            $errors[] = "{$title}: очаква се друг резултат (" . var_export($res, true) . ')';
        }
    }
}

echo ($isDev ? 'DEV_SERVER' : 'live') . ': ' . $checks . ' проверки, ' . count($errors) . " грешки\n";
foreach ($errors as $error) echo " - {$error}\n";
exit($errors ? 1 : 0);
