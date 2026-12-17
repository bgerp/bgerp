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


/** Java и Python ползват само локалните Office портове на задачата. */
defIfNot('FCONV_RESTRICT_OFFICE_CLIENTS', 'no');


/** Локалните конвертори получават файлов достъп само за конкретната задача. */
defIfNot('FCONV_RESTRICT_FILES', 'no');


/** Приемане на задачи от други инсталации на bgERP. */
defIfNot('FCONV_ALLOW_REMOTE', 'no');


/** Независими от общите ограничения за Office и PDF. */
defIfNot('FCONV_RESTRICT_TESSERACT', 'no');
defIfNot('FCONV_RESTRICT_MARKITDOWN', 'no');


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
        'FCONV_RESTRICT_NETWORK' => array('enum(no=Не,yes=Да)', 'caption=Забрана на изходящите връзки под Linux за LibreOffice и конверторите за PDF и изображения->Мрежова защита'),
        'FCONV_RESTRICT_OFFICE_CLIENTS' => array('enum(no=Не,yes=Да,private=Да с ключ за всяка задача)', 'caption=Ограничаване на Java и Python до локалните Office портове на задачата под Linux->Office клиенти'),
        'FCONV_RESTRICT_FILES' => array('enum(no=Не,yes=Да)', 'caption=Файлова изолация на конверторите под Linux (включва и мрежовите ограничения)->Файлова защита'),
        'FCONV_RESTRICT_TESSERACT' => array('enum(no=Не,yes=Да)', 'caption=Мрежова и файлова изолация при локално извличане на текст под Linux->Tesseract'),
        'FCONV_RESTRICT_MARKITDOWN' => array('enum(no=Не,yes=Да)', 'caption=Мрежова и файлова изолация при локално извличане на текст под Linux->MarkItDown'),
        'FCONV_ALLOW_REMOTE' => array('enum(no=Не,yes=Да)', 'caption=Разрешаване на конвертиране по заявка от друга инсталация на bgERP->Входящи задачи,hint=Включва се само на приемащия сървър. Не е нужно за връщане на резултатите.'),
        'FCONV_SALT' => array('varchar', 'caption=Ключ за отдалечено конвертиране->Ключ'),
    );
    
    
    /** При включена защита не допускаме тихо преминаване към обикновена команда. */
    public static function getNetworkGuard($office = false)
    {
        if (self::get('RESTRICT_NETWORK') !== 'yes' && self::get('RESTRICT_FILES') !== 'yes' && !($office && self::restrictOfficeClients())) {

            return;
        }
        return self::getGuardPath();
    }


    /** Изборът е на сървъра, който изпълнява програмата. */
    public static function getTextGuard($program)
    {
        if (in_array($program, array('tesseract', 'markitdown'), true) && self::get('RESTRICT_' . strtoupper($program)) === 'yes') {

            return self::getGuardPath();
        }
    }


    /** При липса на избраната защита спираме преди старта на програмата. */
    private static function getGuardPath()
    {
        $guard = getFullPath('fconv/offline.py');
        expect(PHP_OS_FAMILY === 'Linux' && $guard && is_executable($guard), 'Недостъпна мрежова защита за конвертора');

        return $guard;
    }


    /** И двата клиентски режима включват ограниченията за LibreOffice. */
    private static function restrictOfficeClients()
    {
        return self::get('RESTRICT_FILES') === 'yes' || in_array(self::get('RESTRICT_OFFICE_CLIENTS'), array('yes', 'private'), true);
    }


    /** При файлова изолация ограничаваме и процеса на клиента, който отваря документа. */
    public static function getOfficeClientGuard()
    {
        if (!self::restrictOfficeClients()) {

            return;
        }
        $guard = getFullPath('fconv/officeClient.py');
        expect($guard && is_executable($guard), 'Недостъпна мрежова защита за Office клиентите');

        return $guard;
    }


    /** Допълнителният параметър избира TCP-AO. Самият ключ се създава от работния процес. */
    public static function getOfficePortOption()
    {
        return self::get('RESTRICT_OFFICE_CLIENTS') === 'private' ? ' --private-ports' : '';
    }


    /** И двата Office адаптера подават опциите в един и същ ред. */
    public static function getOfficeOptions()
    {
        return self::getOfficePortOption() . (self::get('RESTRICT_FILES') === 'yes' ? ' --job-files' : '');
    }


    /** Проверява и зареждането на филтъра от системния потребител. */
    public function checkConfig()
    {
        $clients = self::restrictOfficeClients();
        $checkFiles = self::get('RESTRICT_FILES') === 'yes' || self::get('RESTRICT_TESSERACT') === 'yes' || self::get('RESTRICT_MARKITDOWN') === 'yes';
        if (self::get('RESTRICT_NETWORK') !== 'yes' && !$clients && !$checkFiles) {

            return;
        }
        $guard = getFullPath('fconv/offline.py');
        $status = -1;
        if (PHP_OS_FAMILY === 'Linux' && $guard && is_executable($guard) && function_exists('exec')) {
            exec(escapeshellarg($guard) . ' /bin/true 2>&1', $output, $status);
        }
        if ($status !== 0) {

            return 'Ограничаването на мрежата изисква Linux, /usr/bin/python3, libseccomp.so.2 и право за изпълнение на fconv/offline.py.';
        }
        if ($checkFiles) {
            $files = getFullPath('fconv/jobFiles.py');
            $status = -1;
            if ($files && is_readable($files)) {
                exec('/usr/bin/python3 -I ' . escapeshellarg($files) . ' --check 2>&1', $output, $status);
            }
            if ($status !== 0) {

                return 'Файловата изолация изисква Linux с Landlock. Проверете /usr/bin/python3 -I fconv/jobFiles.py --check като уеб потребителя.';
            }
        }
        if (!$clients) {

            return;
        }
        $client = getFullPath('fconv/officeClient.py');
        if ($client && is_executable($client)) {
            $check = self::getOfficePortOption() ? ' --check-ports' : ' --check';
            exec(escapeshellarg($client) . $check . ' 2>&1', $output, $status);
            if ($status === 0) {

                return;
            }
            if (self::getOfficePortOption()) {

                return 'Режимът с ключ за всяка задача изисква и TCP-AO с HMAC-SHA256. Проверете fconv/officeClient.py --check-ports като уеб потребителя.';
            }
        }

        return 'Защитата на Office клиентите изисква Linux с Landlock ABI 4 и seccomp уведомления. Проверете fconv/officeClient.py --check като уеб потребителя.';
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
