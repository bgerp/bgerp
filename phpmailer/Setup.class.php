<?php


/**
 * Подразбиращата се кодировка на съобщенията
 */
defIfNot('PML_CHARSET', 'utf-8');


/**
 * Ник-а на изпращача по подразбиране
 */
defIfNot('PML_DEF_NICK', 'support');


/**
 * Адреса във 'From' хедър-а на съобщението
 */
defIfNot('PML_FROM_EMAIL', PML_DEF_NICK . '@' . str_replace("www.", "", $_SERVER['SERVER_NAME']));


/**
 * Името във 'From' хедър-а на съобщението
 */
defIfNot('PML_FROM_NAME', EF_APP_TITLE . ' ' .
    mb_convert_case(PML_DEF_NICK, MB_CASE_TITLE, PML_CHARSET));


/**
 * Адреса на изпращача (Return-Path) на съобщението
 */
defIfNot('PML_SENDER', PML_FROM_EMAIL);


/**
 * Какъв да е метода за изпращане на писма?
 * ("mail", "sendmail", or "smtp")
 */
defIfNot('PML_MAILER', 'sendmail');


/**
 * Къде се намира Sendmail?
 */
defIfNot('SENDMAIL_PATH', '/usr/sbin/sendmail');


/**
 * Дефинираме пътя до кода на PHP_Mailer
 */
defIfNot('PML_VERSION', '7.1.1');


/**
 * Хоста за SMTP
 */
defIfNot('PML_HOST', $_SERVER['SERVER_NAME']);


/**
 * Порт за SMTP
 */
defIfNot('PML_PORT', 25);


/**
 * Оторизация за SMTP
 */
defIfNot('PML_SMTPAUTH', 'FALSE');


/**
 * Пoтребител за SMTP
 */
defIfNot('PML_USERNAME', '');


/**
 * Парола за SMTP
 */
defIfNot('PML_PASSWORD', '');


/**
 * Сигурност за SMTP 
 */
defIfNot('PML_SMTPSECURE', '0');


/**
 * class phpmailer_Setup
 *
 * Инсталиране/Деинсталиране на
 * доктор за адресни данни
 *
 *
 * @category  vendors
 * @package   phpmailer
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class phpmailer_Setup extends core_ProtoSetup
{
    /**
     * Версия на пакета
     */
    public $version = '0.1';
    
    
    /**
     * Описание на модула
     */
    public $info = 'Адаптер за PHP Mailer Lite';
    
    
    /**
     * Описание на конфигурационните константи
     */
    public $configDescription = array(
        'PML_CHARSET' => array('varchar', 'mandatory, caption=Имейл съобщение->Кодировка'),
        'PML_FROM_EMAIL' => array('email', 'mandatory, caption=Имейл съобщение->Адрес `From`'),
        'PML_FROM_NAME' => array('varchar', 'mandatory, caption=Имейл съобщение->Име `From`'),
        'PML_MAILER' => array('enum(mail=mail, sendmail=sendmail, smtp=smtp)', 'caption=Изпращане на писма->Метод'),
        'SENDMAIL_PATH' => array('varchar', 'caption=Sendmail->Път до файла'),
        'PML_HOST' => array('varchar', 'caption=Smtp->Хост'),
        'PML_PORT' => array('int', 'caption=Smtp->Порт'),
        'PML_SMTPAUTH' => array('enum(TRUE=да, FALSE=не)', 'caption=Smtp->Оторизация'),
        'PML_USERNAME' => array('varchar', 'caption=Smtp->Потребител'),
        'PML_PASSWORD' => array('password', 'caption=Smtp->Парола'),
        'PML_SMTPSECURE' => array('enum(tls=TLS, ssl=SSL, =няма)', 'caption=Smtp->Криптиране'),
        'PML_VERSION' => array('enum(5.2.8, 5.2.22, 5.2.27, 7.1.1)', 'caption=PML->Версия'),
    );
    
    /**
     * Проверява избрания метод за изпращане, без да изпраща писмо.
     *
     * @return NULL|string
     */
    public function checkConfig($fullCheck = false)
    {
        if (!$fullCheck) {
            return;
        }

        $pml = cls::get('phpmailer_Instance');
        switch ($pml->Mailer ?? '') {
            case 'mail':
                if (!function_exists('mail')) {
                    return "|*<li class='debug-error'>|Функцията mail() на PHP е недостъпна||PHP mail() is unavailable|*!</li>";
                }

                // При абсолютен път в php.ini можем да проверим и програмата зад mail().
                $command = trim((string) ini_get('sendmail_path'));
                if (strpos($command, '/') === 0 && !self::isSendmailExecutable($command)) {
                    return "|*<li class='debug-error'>|Програмата в sendmail_path на PHP е недостъпна или не е изпълнима||The program in PHP sendmail_path is unavailable or not executable|*!</li>";
                }
                break;
            case 'sendmail':
                if (!self::isSendmailExecutable($pml->Sendmail ?? '')) {
                    return "|*<li class='debug-error'>|Файлът на Sendmail е недостъпен или не е изпълним||The Sendmail file is unavailable or not executable|*!</li>";
                }
                if (!function_exists('popen') || !function_exists('pclose')) {
                    return "|*<li class='debug-error'>|Sendmail изисква функциите popen() и pclose()||Sendmail requires popen() and pclose()|*!</li>";
                }
                break;
            case 'smtp':
                if (!$pml->smtpConnect()) {
                    return "|*<li class='debug-error'>|Грешка при свързване със SMTP сървъра||SMTP connection failed|*!</li>";
                }
                $pml->smtpClose();
                break;
        }
    }


    /**
     * Проверява пътя до програмата, без да изпълнява командата.
     */
    private static function isSendmailExecutable($command)
    {
        $file = preg_split('/\s+/', trim($command), 2)[0] ?? '';
        if ($file === '' || strpos($file, '://') !== false) {
            return false;
        }

        $dirs = basename($file) === $file ? explode(PATH_SEPARATOR, (string) getenv('PATH')) : array('');
        foreach ($dirs as $dir) {
            $path = $dir === '' ? $file : $dir . DIRECTORY_SEPARATOR . $file;
            // При open_basedir недостъпният път не трябва да прекъсва формата.
            if (@is_file($path) && is_executable($path)) {
                return true;
            }
        }

        return false;
    }
}
