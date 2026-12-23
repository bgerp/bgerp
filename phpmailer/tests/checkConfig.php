<?php

/**
 * Проверки без база данни, SMTP връзка или изпращане на писма.
 * Стартиране с php phpmailer/tests/checkConfig.php [версия]
 *
 * @category  vendors
 * @package   phpmailer
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') {
    exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if ($severity & error_reporting()) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
});

function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function countR($items) { return count($items); }
function checkMailer($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

class core_BaseClass {}
class core_ProtoSetup {}
class core_Packs
{
    public static $config;

    /** Връща само тестовите настройки. */
    public static function getConfig($package) { return self::$config; }
}
class cls
{
    public static $mailer;

    /** Подменя SMTP клиента, за да няма мрежови заявки. */
    public static function get($class) { return self::$mailer; }
}

$_SERVER['SERVER_NAME'] = 'example.invalid';
define('EF_APP_TITLE', 'Test');
require dirname(__DIR__) . '/Setup.class.php';
require dirname(__DIR__) . '/Instance.class.php';

$setup = new phpmailer_Setup();
$mailer = cls::$mailer = new class {
    public $Mailer = 'smtp';
    public $Sendmail;
    public $success = false;
    public $calls = array();

    /** Симулира резултата от свързването. */
    public function smtpConnect()
    {
        $this->calls[] = 'connect';

        return $this->success;
    }

    /** Отбелязва затварянето на връзката. */
    public function smtpClose() { $this->calls[] = 'close'; }
};

checkMailer($setup->checkConfig() === null && !$mailer->calls, 'Quick check used SMTP');
$mailer->Mailer = 'mail';
$error = $setup->checkConfig(true);
$program = strtok(trim((string) ini_get('sendmail_path')), " \t");
if (!function_exists('mail')) {
    checkMailer(strpos((string) $error, 'mail()') !== false, 'Disabled mail() ignored');
} elseif (($program[0] ?? '') === '/' && (!@is_file($program) || !is_executable($program))) {
    checkMailer(strpos((string) $error, 'sendmail_path') !== false, 'Missing PHP mail program ignored');
} else {
    checkMailer($error === null, 'Incorrect mail() check');
}

$mailer->Mailer = 'sendmail';
foreach (array('', __DIR__, __FILE__ . '.missing', 'file://' . PHP_BINARY) as $path) {
    $mailer->Sendmail = $path;
    checkMailer(stripos((string) $setup->checkConfig(true), 'sendmail') !== false, 'Invalid sendmail path accepted');
}
$canRun = function_exists('popen') && function_exists('pclose');
putenv('PATH=' . dirname(PHP_BINARY));
foreach (array(PHP_BINARY, PHP_BINARY . ' -t -i', basename(PHP_BINARY)) as $path) {
    $mailer->Sendmail = $path;
    checkMailer(($setup->checkConfig(true) === null) === $canRun, 'Incorrect sendmail check');
}
checkMailer(!$mailer->calls, 'Non-SMTP check used SMTP');

$mailer->Mailer = 'smtp';
checkMailer(strpos((string) $setup->checkConfig(true), 'SMTP') !== false && $mailer->calls === array('connect'), 'SMTP failure ignored');
$mailer->calls = array();
$mailer->success = true;
checkMailer($setup->checkConfig(true) === null && $mailer->calls === array('connect', 'close'), 'SMTP session left open');

// Всяка версия се зарежда в отделен процес заради общите имена на класовете в 5.x.
$config = core_Packs::$config = new stdClass();
foreach ($setup->configDescription as $name => $description) {
    $config->{$name} = constant($name);
}
$version = $argv[1] ?? PML_VERSION;
checkMailer(in_array($version, array('5.2.8', '5.2.22', '5.2.27', '7.1.1'), true), 'Unsupported test version');
$config->PML_VERSION = $version;
$instance = new phpmailer_Instance();
foreach (array('FALSE' => false, 'TRUE' => true) as $setting => $expected) {
    $config->PML_SMTPAUTH = $setting;
    checkMailer(($instance->init()->SMTPAuth ?? null) === $expected, 'Incorrect SMTPAuth for ' . $setting);
    $account = $instance->init(array('Mailer' => 'smtp', 'SMTPAuth' => !$expected));
    checkMailer(($account->SMTPAuth ?? null) === !$expected, 'Account override ignored');
}

echo 'OK - PHP ' . PHP_VERSION . ', PHPMailer ' . $version . "\n";
