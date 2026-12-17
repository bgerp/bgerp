<?php


/**
 * Изпълнимия файл на програмата за конвертиране към PDF
 */
defIfNot('WEBKIT_TO_PDF_BIN', 'wkhtmltopdf');


/**
 * Изпълнимия файл на програмата за конвертиране към image
 */
defIfNot('WEBKIT_TO_IMAGE_BIN', 'wkhtmltoimage');


/**
 * Указва дали да се изпълни помощната програма (xvfb-run)
 */
defIfNot('WEBKIT_TO_PDF_XVFB_RUN', 'yes');


/**
 * xvfb-run - Ширина на екрана
 */
defIfNot('WEBKIT_TO_PDF_SCREEN_WIDTH', '640');


/**
 * xvfb-run - Височина на екрана
 */
defIfNot('WEBKIT_TO_PDF_SCREEN_HEIGHT', '480');


/**
 * xvfb-run - Дълбочина на цвета
 */
defIfNot('WEBKIT_TO_PDF_SCREEN_BIT', '16');


/**
 * wkhtmltopdf да използва ли JS
 */
defIfNot('WEBKIT_TO_PDF_USE_JS', 'yes');


/**
 * Колко милисекунди да изчака, докато javascript завърши
 * --javascript-delay
 */
defIfNot('WEBKIT_TO_PDF_JS_DELAY', 1000);


/**
 * Да се спира ли JS скрипта, който се зарежда бавно
 * --no-stop-slow-scripts
 */
defIfNot('WEBKIT_TO_PDF_JS_STOP_SLOW_SCRIPT', 'no');


/**
 * Да се използва PRINT медиа тип, вместо SCREEN
 * --print-media-type
 */
defIfNot('WEBKIT_TO_PDF_USE_PRINT_MEDIA_TYPE', 'yes');


/**
 * Дали да се показват броя на страниците
 * --footer-center
 */
defIfNot('WEBKIT_TO_PDF_SHOW_PAGE_NUMBERS', 'no');


/**
 * Да се използва ли grayscale скалата
 * --grayscale
 */
defIfNot('WEBKIT_TO_PDF_USE_GRAYSCALE', 'no');


/**
 * Енкодинг на входящия файл
 * --encoding
 */
defIfNot('WEBKIT_TO_PDF_INPUT_ENCODING', '');


/** При PDF генераторът получава вградени ресурси вместо мрежов достъп. */
defIfNot('WEBKIT_TO_PDF_RESTRICT_NETWORK', 'no');


/**
 * Инсталиране/Деинсталиране на
 * мениджъри за конвертиране в pdf
 *
 * @category  bgerp
 * @package   webkittopdf
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class webkittopdf_Setup extends core_ProtoSetup
{
    /**
     * Версия на пакета
     */
    public $version = '0.1';
    
    
    /**
     * Мениджър - входна точка в пакета
     */
    // var $startCtr = '';
    
    
    /**
     * Екшън - входна точка в пакета
     */
    // var $startAct = 'default';
    
    
    /**
     * Описание на модула
     */
    public $info = 'Конвертиране .html => .pdf';
    
    
    /**
     * Описание на конфигурационните константи
     */
    public $configDescription = array(
        
        'WEBKIT_TO_PDF_USE_PRINT_MEDIA_TYPE' => array('enum(no=Не, yes=Да)', 'caption=Да се използва PRINT медиа тип|&#44;|* вместо SCREEN->Избор'),

        'WEBKIT_TO_PDF_SHOW_PAGE_NUMBERS' => array('enum(no=Не, yes=Да)', 'caption=Дали да се показват броя на страниците->Избор'),

        'WEBKIT_TO_PDF_USE_GRAYSCALE' => array('enum(no=Не, yes=Да)', 'caption=PDF файловете да се генерират в grayscale->Избор'),
        
        'WEBKIT_TO_PDF_INPUT_ENCODING' => array('varchar', 'caption=Енкодинг на входящия файл->Енкодинг'),

        'WEBKIT_TO_PDF_RESTRICT_NETWORK' => array('enum(no=Не,yes=Да)', 'caption=Генериране на PDF от HTML без мрежови заявки под Linux->Мрежова защита,hint=Вгражда локалните изображения и QR кодове. Замества недостъпните изображения с надпис.'),
        
        'WEBKIT_TO_PDF_USE_JS' => array('enum( , no=Не, yes=Да)', 'caption=Работа с JS->Да се използва, allowEmpty'),
        
        'WEBKIT_TO_PDF_JS_STOP_SLOW_SCRIPT' => array('enum(no=Не, yes=Да)', 'caption=Работа с JS->Спиране на бавен скрипт'),
        
        'WEBKIT_TO_PDF_JS_DELAY' => array('int', 'caption=Работа с JS->Време за изчакване, unit=ms'),
        
        'WEBKIT_TO_PDF_XVFB_RUN' => array('enum(no=Не, yes=Да)', 'caption=Работа с xvfb-run->Да се използва'),
        
        'WEBKIT_TO_PDF_SCREEN_WIDTH' => array('int', 'caption=Работа с xvfb-run->Широчина на екрана, unit=px'),
        
        'WEBKIT_TO_PDF_SCREEN_HEIGHT' => array('int', 'caption=Работа с xvfb-run->Височина на екрана, unit=px'),
        
        'WEBKIT_TO_PDF_SCREEN_BIT' => array('int', 'caption=Работа с xvfb-run->Дълбочина на цвета, unit=px'),
    );
    
    
    /**
     * Списък с мениджърите, които съдържа пакета
     */
    public $managers = array(
        'webkittopdf_Converter'
    );
    
    
    /**
     * Проверява дали е инсталирана програмата, дали версията е коректна
     *
     * @return string
     */
    public function checkConfig()
    {
        if (self::isOffline()) {
            $guard = self::getNetworkGuard();
            $status = -1;
            if ($guard) {
                exec(escapeshellarg($guard) . ' /bin/true 2>&1', $output, $status);
            }
            if ($status !== 0) {

                return 'Мрежовата защита за PDF изисква Linux, PHP DOM, Python 3, libseccomp и изпълним fconv/offline.py.';
            }
        }

        // Ако не е инсталиране
        if (!static::isEnabled('WEBKIT_TO_PDF_BIN')) {
            $conf = core_Packs::getConfig('webkittopdf');
            
            return '|*<li class="red">' . type_Varchar::escape($conf->WEBKIT_TO_PDF_BIN) . ' |не е инсталиран|*</li>';
        }
        
        // Ако не е инсталиране
        if (!static::isEnabled('WEBKIT_TO_IMAGE_BIN')) {
            $conf = core_Packs::getConfig('webkittopdf');
            
            return '|*<li class="red">' . type_Varchar::escape($conf->WEBKIT_TO_IMAGE_BIN) . ' |не е инсталиран|*</li>';
        }
        
        // Версиите на пакета
        $versionArr = static::getVersionAndSubVersion();
        
        if ($versionArr) {
            
            // Ако версията 0,11
            if (($versionArr['version'] == 0) && ($versionArr['subVersion'] == 11)) {
                
                // Добавяме съобщение
                return '<li class="red">Версия 0.11 на webkittopdf не се поддържа. Моля да я обновите</li>';
            }
        }
    }
    
    
    /** Отделно от настройките за конвертиране на офис файлове. */
    public static function isOffline()
    {
        return self::get('WEBKIT_TO_PDF_RESTRICT_NETWORK', true) === 'yes';
    }


    /** Път до филтъра, ако системата може да го стартира. */
    public static function getNetworkGuard()
    {
        $guard = getFullPath('fconv/offline.py');
        if (PHP_OS_FAMILY === 'Linux' && $guard && is_executable($guard) && function_exists('exec') && class_exists('DOMDocument')) {

            return $guard;
        }
    }


    /**
     * Проверява дали програмата е инсталирана в сървъра
     *
     * @return bool|NULL
     */
    public static function isEnabled($binName = 'WEBKIT_TO_PDF_BIN')
    {
        $conf = core_Packs::getConfig('webkittopdf');
        
        $wkhtmltopdf = escapeshellcmd(self::get($binName, true));
        
        // Опитваме се да стартираме програмата
        $res = @exec($wkhtmltopdf . ' --help', $output, $code);
        
        if ($code === 0) {
            
            return true;
        } elseif ($code === 127) {
            
            return false;
        }
    }
    
    
    /**
     * Връща масив с версията и подверсията
     *
     * @return array
     *               ['version']
     *               ['subVersion']
     */
    public static function getVersionAndSubVersion($binName = 'WEBKIT_TO_PDF_BIN')
    {
        $versionArr = array();
        
        // Вземаме конфига
        $confWebkit = core_Packs::getConfig('webkittopdf');
        
        // Опитваме се да вземем версията на webkit
        @exec(escapeshellarg($confWebkit->{$binName}) . ' -V', $resArr, $erroCode);
        
        // От масива с резултата вземаме реда с версията
        $trimRes = '';
        foreach ((array) $resArr as $res) {
            if (stripos($res, 'wkhtmltopdf') !== false) {
                $trimRes = trim($res);
            }
        }

        if (!$trimRes) {
            
            return $versionArr;
        }
        
        // Вземаме масива с версията
        $versionArrExplode = explode(' ', $trimRes);
        
        // Вземаме версията и подверсията
        list($version, $subVersion) = explode('.', trim($versionArrExplode[1]));
        
        // Ако не може да се открие версията/подверсията
        if (!isset($version) || !isset($subVersion)) {
            
            return $versionArr;
        }
        
        $versionArr['version'] = $version;
        $versionArr['subVersion'] = $subVersion;
        
        return $versionArr;
    }
}
