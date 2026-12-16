<?php


/**
 * Пътя до директорията с временните файлове
 */
defIfNot('FCONV_TEMP_PATH', EF_TEMP_PATH . '/fconv');


/**
 * Убиване на увиснали скриптове
 */
defIfNot('FCONV_TIME_LIMIT', 'timelimit -t 3600');


/**
 * Дали да се използва скрипт за убиване на увиснали програми
 */
defIfNot('FCONV_USE_TIME_LIMIT', 'no');


/** Локалните конвертори за Office, PDF и изображения работят без изходящи връзки. */
defIfNot('FCONV_RESTRICT_NETWORK', 'no');


/**
 * "Подправка" за кодиране на fconv
 */
defIfNot('FCONV_SALT', md5(EF_SALT . '_FCONV'));


/**
 * Конвертиране на файлове
 *
 * @category  vendors
 * @package   fconv
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fconv_Setup extends core_ProtoSetup
{
    /**
     * Версията на пакета
     */
    public $version = '0.1';
    
    
    /**
     * Мениджър - входна точка в пакета
     */
    public $startCtr = 'fconv_Processes';
    
    
    /**
     * Екшън - входна точка в пакета
     */
    public $startAct = 'default';
    
    
    /**
     * Описание на модула
     */
    public $info = 'Конвертиране на файлове';
    
    
    /**
     * Списък с мениджърите, които съдържа пакета
     */
    public $managers = array(
        'fconv_Processes',
        'fconv_Remote',
    );
    
    
    /**
     * Описание на конфигурационните константи
     */
    public $configDescription = array(
        'FCONV_TIME_LIMIT' => array('varchar', 'caption=Убиване на увиснали скриптове->Скрипт'),
        'FCONV_USE_TIME_LIMIT' => array('enum(no=Не, yes=Да)', 'caption=Дали да се използва скрипт за убиване на увиснали програми->Избор'),
        'FCONV_RESTRICT_NETWORK' => array('enum(no=Не,yes=Да)', 'caption=Забрана на изходящите връзки под Linux->LibreOffice (Unoserver/JODConverter/Unoconv) и конвертори за PDF и изображения'),
        'FCONV_SALT' => array('varchar', 'caption=Ключ за отдалечено конвертиране->Ключ'),
    );
    
    
    /** При включена защита не допускаме тихо преминаване към обикновена команда. */
    public static function getNetworkGuard()
    {
        if (self::get('RESTRICT_NETWORK') !== 'yes') {

            return;
        }
        $guard = getFullPath('fconv/offline.py');
        expect(PHP_OS_FAMILY === 'Linux' && $guard && is_executable($guard), 'Недостъпна мрежова защита за конвертора');

        return $guard;
    }


    /** Проверява и зареждането на филтъра от системния потребител. */
    public function checkConfig()
    {
        if (self::get('RESTRICT_NETWORK') !== 'yes') {

            return;
        }
        $guard = getFullPath('fconv/offline.py');
        if (PHP_OS_FAMILY === 'Linux' && $guard && is_executable($guard) && function_exists('exec')) {
            exec(escapeshellarg($guard) . ' /bin/true 2>&1', $output, $status);
            if ($status === 0) {

                return;
            }
        }

        return 'Ограничаването на мрежата изисква Linux, /usr/bin/python3, libseccomp.so.2 и право за изпълнение на fconv/offline.py.';
    }


    /**
     * Настройки за Cron
     */
    public $cronSettings = array(
            array(
                    'systemId' => 'DeleteOldProcesses',
                    'description' => 'Изтриване на старите процеси',
                    'controller' => 'fconv_Processes',
                    'action' => 'DeleteOldProcesses',
                    'period' => 180,
                    'offset' => 0,
                    'timeLimit' => 100
            ));
}
