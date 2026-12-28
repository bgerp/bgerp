<?php 

/**
 * "Подправка" за кодиране на BRID
 */
defIfNot('BRID_SALT', md5(getEF_SALT() . '_BRID'));


/**
 *
 *
 * @category  bgerp
 * @package   logs
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class log_Browsers extends core_Master
{
    const HASH_LENGTH = 6;
    
    
    const BRID_NAME = 'brid';
    
    
    /**
     * Максималния брой записи в масива със стойностите
     */
    const MAX_BRID_VARS_CNT = 20;
    
    
    /**
     * Заглавие
     */
    public $title = 'Браузъри';
    
    
    /**
     * Кой има право да го чете?
     */
    public $canRead = 'admin';
    
    
    /**
     * Кой има право да го променя?
     */
    public $canEdit = 'no_one';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'no_one';
    
    
    /**
     * Кой има право да го види?
     */
    public $canView = 'admin';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin';
    
    
    /**
     * Необходими роли за оттегляне на документа
     */
    public $canReject = 'no_one';
    
    
    /**
     * Кой има право да го изтрие?
     */
    public $canDelete = 'no_one';
    
    
    /**
     * Кой може да разглежда сингъла?
     */
    public $canSingle = 'admin';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_SystemWrapper, log_Wrapper, plg_Created, plg_GroupByDate, plg_RowTools2';
    
    
    /**
     * Името на полито, по което плъгина GroupByDate ще групира редовете
     */
    public $groupByDateField = 'createdOn';
    
    
    /**
     * Полетата, които ще се показват в лист изгледа
     */
    public $listFields = 'id, brid, userAgent, acceptLangs, createdOn, createdBy';
    
    
    /**
     * Поле в което да се показва иконата за единичен изглед
     */
    public $rowToolsSingleField = 'id';
    
    
    /**
     * За конвертиране на съществуващи MySQL таблици от предишни версии
     */
    public $oldClassName = 'logs_Browsers';
    
    
    /**
     * Дали да се спре логването
     */
    protected static $stopGenerating = false;
    
    
    /**
     * Името на типа за кеширане
     */
    protected static $bridCacheType = 'BRID';
    
    
    /**
     * Времето за кеширане
     */
    protected static $bridCacheKeepMinutes = 10;
    
    
    /**
     * Префикс за brid на бот
     * 
     * @var string
     */
    protected static $botBridPrefix = '_';
    
    
    /**
     * Полета на модела
     */
    public function description()
    {
        $this->FLD('brid', 'varchar(8)', 'caption=BRID');
        $this->FLD('userAgent', 'text', 'caption=User agent');
        $this->FLD('acceptLangs', 'text', 'caption=Accept langs');
        $this->FLD('userData', 'blob(serialize, compress)', 'caption=Данни');

        $this->setDbUnique('brid');
    }
    
    
    /**
     * Връща bridId на brid
     *
     * @generate boolean
     *
     * @return int|NULL
     */
    public static function getBridId($generate = true)
    {
        static $bridId = null;

        if(defined('BGERP_MYSQL_SESSION') && BGERP_MYSQL_SESSION === true) {
            $Session = cls::get('core_DbSess');
        } else {
            $Session = cls::get('core_Session');
        }        
        
        if (!$Session->isStarted()) {
            
            return ;
        }

        if (!$bridId) {
            $brid = self::getBrid($generate);

            if (!$brid) {

                return ;
            }

            $bridRec = self::getRecFromBrid($brid);

            if ($bridRec) {
                $bridId = $bridRec->id;
            }
        }

        return $bridId;
    }
    
    
    /**
     * След преобразуването към вербални стойности, проказваме OS и Browser, като
     * скриваме USER_AGENT стринга зад отварящ се блок
     */
    public function on_AfterRecToVerbal($mvc, $row, $rec, $fields)
    {
        if ($row->userAgent) {
            $os = self::getUserAgentOsName($rec->userAgent);
            $browser = self::getUserAgentBrowserName($rec->userAgent);
            $row->userAgent = str_replace('[', '&#91;', $row->userAgent);
            
            $rt = core_Type::getByName('richtext');
            $row->userAgent = $rt->toVerbal("[hide={$browser} / {$os}]{$row->userAgent}[/hide]");
        }
        
        $row->brid = str::coloring($rec->brid, null, array('class' => 'vislog-browser'));
        
        if (vislog_History::haveRightFor('list')) {
            $row->brid = ht::createLink($row->brid, array('vislog_History', 'list', 'brid' => $rec->brid));
        }
        
        $userDataType = $mvc->fields['userData']->type;
        
        $row->userData = $userDataType->mixedToString($rec->userData);
        $row->userData = $userDataType->escape($row->userData);
    }
    
    
    /**
     * Връща уникален BRID
     * 1. Търси в сесията
     * 2. Търси в кукутата
     * 3. Ако няма открит BRID, и флага е вдигнат генерира и записва BRID
     *
     * @param bool $generate
     *
     * @return string
     */
    public static function getBrid($generate = true)
    {
        // brid от кукитата
        if ($bridC = ($_COOKIE[self::BRID_NAME] ?? null)) {
            
            // Допълнителна сол за brid
            $bridSalt = self::getBridSalt();
            
            // Проверяваме хеша дали е верене
            $brid = str::checkHash($bridC, self::HASH_LENGTH, $bridSalt);
            
            if ($brid) {
                
                // На случаен принцип обновяваме живота на кукито
                if (rand(1, 20) == 16) {
                    self::updateBridCookieLifetime($brid);

                    // Добавяме в модела
                    self::add($brid);
                }
                
                return $brid;
            }
            
            // Ако не отговаря на хеша
            self::logNotice("Грешен хеш за BRID: {$bridC}");
        }
        
        // Ако е зададено да се генерира brid
        if ($generate && !self::$stopGenerating && !headers_sent()) {
            
            // Ако в кеша имаме brid, използваме него
            $brid = self::getBridFromCache();
            
            $brid = self::generateAndSetBrid($brid);
            
            return $brid;
        }
    }
    
    
    /**
     * Помощна функция за генериране и записване на brid 
     * 
     * @param string $brid
     * @param boolean $checkBot
     * 
     * @return string
     */
    protected static function generateAndSetBrid($brid = '', $checkBot = true)
    {
        if (!$brid) {
            // Генерира brid
            $brid = self::generateBrid($checkBot);
        }
        
        // Записваме кукито
        self::setBridCookie($brid);
        
        // Добавяме в модела
        self::add($brid);
        
        return $brid;
    }
    
    
    /**
     * Спира логването
     */
    public static function stopGenerating()
    {
        self::$stopGenerating = true;
    }
    
    
    /**
     * Връща записа за съответния `brid`
     *
     * @param string $brid
     *
     * @return FALSE|object
     */
    public static function getRecFromBrid($brid)
    {
        if (!$brid) {
            
            return false;
        }
        
        $rec = self::fetch(array("#brid = '[#1#]'", $brid));
        
        return $rec;
    }
    
    
    /**
     * Връща заглавието на User Agent, по възможност като линк
     */
    public static function getLink($brid)
    {
        if (!$brid) {
            
            return '';
        }
        
        if (is_object($brid)) {
            $rec = $brid;
        } else {
            $rec = self::fetch(array("#brid = '[#1#]'", $brid));
        }
        
        if (!is_object($rec) || !$rec->userAgent) {
            
            return '';
        }
        
        $title = substr(self::getUserAgentBrowserName($rec->userAgent), 0, 3);
        
        if ($title == 'Unk') {
            $title = self::detectBot($rec->userAgent);
            if (!$title) {
                $title = 'Unknown';
            }
        } else {
            $title .= '|' . substr(self::getUserAgentOsName($rec->userAgent), 0, 3);
        }
        
        if (!Mode::is('text', 'plain')) {
            $title = str::coloring($title, is_object($brid) ? ($brid->brind ?? null) : $brid, array('class' => 'vislog-browser', 'style' => 'font-size:0.8em; border:solid 1px #ccc; padding: 2px; border-radius:2px;'));
            if (self::haveRightFor('single', $rec)) {
                $title = ht::createLink($title, array('log_Browsers', 'single', $rec->id));
            }
        }
        
        return $title;
    }
    
    
    /**
     * Връща заглавието на User Agent, по възможност като линк
     */
    public static function getLinkFromId($id)
    {
        if (!$id) {
            
            return ;
        }
        
        if (is_object($id)) {
            $rec = $id;
        } else {
            $rec = self::fetch((int) $id);
        }
        
        return self::getLink($rec);
    }
    
    
    /**
     * Записва подадените стойности в userData
     *
     * @param array $varsArr
     * @param bool  $addOnExist
     * @param bool  $addForLogged
     *
     * @return int|NULL
     */
    public static function setVars($varsArr, $addOnExist = true, $addForLogged = true)
    {
        // Ако няма да се добавя за регистрирани потребители
        if (!$addForLogged && core_Users::getCurrent() > 0) {
            
            return ;
        }
        
        $brid = self::getBrid();

        if (!$brid) {

            return ;
        }
        
        $rec = self::fetch(array("#brid = '[#1#]'", $brid), 'userData');
        
        $nRec = new stdClass();
        
        $nRec->brid = $brid;
        
        if ($rec) {
            $nRec->id = $rec->id ?? null;
        }
        
        $now = dt::now();
        $userData = $rec->userData ?? array();
        
        // Добавяме подадените данни в началото на масива
        if ($userData) {
            
            // Ако няма да се обновяват предишните данни
            if (!$addOnExist) {
                
                return ;
            }
            
            $userData = array($now => $varsArr) + $userData;
            
            // Ограничаваме броя на записите
            $userData = array_slice($userData, 0, self::MAX_BRID_VARS_CNT);
        } else {
            $userData = array($now => $varsArr);
        }
        
        $nRec->userData = $userData;
        
        $id = self::save($nRec);
        
        return $id;
    }
    
    
    /**
     * Връща най-новите стойности за параметрите от userData
     *
     * @param array $pArr
     *
     * @return array
     */
    public static function getVars($pArr)
    {
        $brid = self::getBrid();
        
        $userData = self::fetchField(array("#brid = '[#1#]'", $brid), 'userData');
        
        $resArr = array();
        
        foreach ((array) $userData as $dataArr) {
            $break = true;
            foreach ((array) $pArr as $param) {
                if (isset($resArr[$param])) {
                    continue;
                }
                
                if (isset($dataArr[$param])) {
                    $resArr[$param] = $dataArr[$param];
                }
                
                $break = false;
            }
            
            // Ако сме открили всички данни, които търсим прекъсваме функцията
            if ($break) {
                break;
            }
        }
        
        return $resArr;
    }
    
    
    /**
     * Добавя BRID, OS и браузъра в модела
     *
     * @param string $brid
     */
    public static function add($brid)
    {
        static $sBridArr = array();
        if ($sBridArr[$brid] ?? null) {

            return ;
        }

        $sBridArr[$brid] = true;

        if (!$rec = self::fetch(array("#brid = '[#1#]'", $brid))) {
            $rec = new stdClass();
            $rec->brid = $brid;
        }
        
        $rec->userAgent = self::getUserAgent();
        $rec->acceptLangs = self::getAcceptLangs();
        
        self::save($rec, null, 'REPLACE');
    }
    
    
    /**
     * Записва куки за brid с определено време на живот
     *
     * @param string $brid
     * @param string $bridSalt
     */
    public static function setBridCookie($brid)
    {
        static $flag;
        
        // Не правим нищо, ако в текущия хит имаме записан този брид
        if ($flag) {
            
            return;
        }
        
        $conf = core_Packs::getConfig('core');
        
        // Допълнителна сол за brid
        $bridSalt = self::getBridSalt();
        
        // Добавяме хеш към brid и записваме в кукитата
        $bridHash = str::addHash($brid, self::HASH_LENGTH, $bridSalt);
        
        $cArr = array('expires' => time() + $conf->CORE_COOKIE_LIFETIME, 'path' => '/', 'secure' => (EF_HTTPS == 'MANDATORY' || core_Setup::get('COOKIE_SECURE') == 'yes'), 'httponly' => true, 'samesite' => 'Lax');
        
        // Опитваме се да определим домейна за кукито
        $cArr['domain'] = null;
        
        if (defined('BRID_DOMAIN_NAME') && BRID_DOMAIN_NAME !== false) {
            $cArr['domain'] = BRID_DOMAIN_NAME;
        }
        
        if (PHP_VERSION_ID >= 70300) {
            setcookie(self::BRID_NAME, $bridHash, $cArr);
        } else {
            setcookie(
                self::BRID_NAME,
                $bridHash,
                $cArr['expires'],
                $cArr['path'] . '; samesite=' . $cArr['samesite'],
                $cArr['domain'],
                $cArr['secure'],
                $cArr['httponly']
            );
        }
        
        $_COOKIE[self::BRID_NAME] = $bridHash;
        
        $flag = true;
        
        self::saveBridToCache($brid);
    }
    
    
    /**
     * Обновява времето до когато ще е активен brid
     */
    public static function updateBridCookieLifetime($brid = null)
    {
        if (headers_sent()) {
            
            return false;
        }
        
        if (!isset($brid)) {
            $brid = self::getBrid(false);
        }
        
        if (!$brid) {
            
            return false;
        }
        
        self::setBridCookie($brid);
    }
    
    
    /**
     * Допълнителна сол за brid
     *
     * @return string
     */
    public static function getBridSalt_()
    {
        $os = self::getUserAgentOsName();
        $browser = self::getUserAgentBrowserName();
        $bridSalt = $os . '_' . $browser;
        
        return $bridSalt;
    }
    
    
    /**
     * Допълнителна сол за brid
     *
     * @return string
     */
    public static function getBrowserType($userAgent = null)
    {
        $os = self::getUserAgentOsName($userAgent);
        $browser = self::getUserAgentBrowserName($userAgent);
        $browserType = $browser . '/' . $os;
        
        return $browserType;
    }
    
    
    /**
     * Генерира brid
     *
     * @return string
     */
    public static function generateBrid($checkBot = true)
    {
        $brid = '';
        
        if ($checkBot) {
            $brid = self::getBridForBot();
        }
        
        if (!$brid) {
            $brid = str::getRand('********');
        }
        
        return $brid;
    }
    
    
    /**
     * Помощна функция за генериране на brid за бот
     * 
     * @return string|boolean
     */
    protected static function getBridForBot()
    {
        $s = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $str = '';
        
        if ($bot = self::detectBot()) {
            $str = md5($bot . BRID_SALT);
        } else {
            $userAgent = self::getUserAgent();
            
            $browserName = self::getUserAgentBrowserName($userAgent);
            $osName = self::getUserAgentOsName($userAgent);
            
            if (($browserName == 'Unknown Browser') || ($osName == 'Unknown OS') || !self::getAcceptLangs()) {
                $str = md5($userAgent . '|' . core_Users::getRealIpAddr() . '|' . dt::today() . '|' . BRID_SALT);
            }
        }
        
        if ($str) {
            $str = self::$botBridPrefix . $s[hexdec(substr($str, 2, 2)) % 62] . $s[hexdec(substr($str, 4, 2)) % 62] .  $s[hexdec(substr($str, 6, 2)) % 62] .
            $s[hexdec(substr($str, 8, 2)) % 62] . $s[hexdec(substr($str, 10, 2)) % 62] . $s[hexdec(substr($str, 12, 2)) % 62] .  $s[hexdec(substr($str, 14, 2)) % 62];
        }
        
        return $str;
    }
    
    
    /**
     * Помощна функция за проверка дали генерирания brid е за бот
     * 
     * @param string $brid
     * @param boolean $generate
     * 
     * @return boolean
     */
    public static function isBotBrid($brid = '', $generate = true)
    {
        if (!$brid) {
            $brid = self::getBrid($generate);
        }

        if ($brid && (stripos($brid, self::$botBridPrefix) === 0)) {
            
            return true;
        }
        
        return false;
    }
    
    
    /**
     *
     * @param null|string $userAgent
     * @param string      $check
     *
     * @return bool
     */
    public static function checkUserAgent($check, $userAgent = null)
    {
        if (!$userAgent) {
            // Вземаме ОС от HTTP_USER_AGENT
            $userAgent = self::getUserAgent();
        }
        
        if (mb_stripos($userAgent, $check) !== false) {
            
            return true;
        }
        
        return false;
    }
    
    
    /**
     * Връща името на браузъра от HTTP_USER_AGENT
     *
     * @return string
     */
    public static function getUserAgentBrowserName($userAgent = null)
    {
        if (!$userAgent) {
            // Вземаме ОС от HTTP_USER_AGENT
            $userAgent = self::getUserAgent();
        }
        
        $browser = 'Unknown Browser';
        
        $browserArray = array(
            '/edge/i' => 'Edge',
            '/mobile/i' => 'Mobile Browser',
            '/opera mobi/i' => 'Opera Mobi',
            '/opera mini/i' => 'Opera Mini',
            '/opera/i' => 'Opera',
            '/OPR/' => 'Opera',
            '/msie|trident/i' => 'Internet Explorer',
            '/firefox/i' => 'Firefox',
            '/chrome/i' => 'Chrome',
            '/safari/i' => 'Safari',
            '/netscape/i' => 'Netscape',
            '/maxthon/i' => 'Maxthon',
            '/konqueror/i' => 'Konqueror',
        
        );
        
        foreach ($browserArray as $regex => $value) {
            if (preg_match($regex, $userAgent)) {
                $browser = $value;
                break;
            }
        }
        
        return $browser;
    }
    
    
    /**
     * Връща името на ОС от HTTP_USER_AGENT
     *
     * @return string
     */
    public static function getUserAgentOsName($userAgent = null)
    {
        if (!$userAgent) {
            // Вземаме ОС от HTTP_USER_AGENT
            $userAgent = self::getUserAgent();
        }
        
        $osPlatform = 'Unknown OS';
        
        $osArray = array(
            '/iphone/i' => 'iPhone',
            '/ipod/i' => 'iPod',
            '/ipad/i' => 'iPad',
            '/moto /i' => 'Moto',
            '/android/i' => 'Android',
            '/blackberry/i' => 'BlackBerry',
            '/webos/i' => 'Mobile',
            '/windows nt 10/i' => 'Windows 10',
            '/windows nt 6.3/i' => 'Windows 8.1',
            '/windows nt 6.2/i' => 'Windows 8',
            '/windows nt 6.1/i' => 'Windows 7',
            '/windows nt 6.0/i' => 'Windows Vista',
            '/windows nt 5.2/i' => 'Windows Server 2003/XP x64',
            '/windows nt 5.1/i' => 'Windows XP',
            '/windows xp/i' => 'Windows XP',
            '/windows nt 5.0/i' => 'Windows 2000',
            '/windows me/i' => 'Windows ME',
            '/win[a-z_ ]{0,6}98/i' => 'Windows 98',
            '/win[a-z_ ]{0,6}95/i' => 'Windows 95',
            '/win16/i' => 'Windows 3.11',
            '/windows/i' => 'Windows',
            '/macintosh|mac os x/i' => 'Mac OS X',
            '/mac_powerpc/i' => 'Mac OS 9',
            '/ubuntu/i' => 'Ubuntu',
            '/linux/i' => 'Linux',
        );
        
        // Проверяваме регулярните изрази
        foreach ($osArray as $regex => $value) {
            if (preg_match($regex, $userAgent)) {
                $osPlatform = $value;
                break;
            }
        }
        
        return $osPlatform;
    }
    
    
    /**
     * Намира името на бота, ако той е клиента
     */
    public static function detectBot($userAgent = null)
    {
        if (!$userAgent) {
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        }
        
        $bots = 'GoogleBot|msnbot|Bingbot|Teoma|80legs|xenon|baidu|Charlotte|DotBot|Sosospider|Rambler|Yahoo|' .
            'AbachoBOT|Acoon|appie|Fluffy|ia_archiver|MantraAgent|Openbot|accoona|AcioRobot|ASPSeek|CocoCrawler|Dumbot|' .
            'FAST-WebCrawler|GeonaBot|Gigabot|Lycos|MSRBOT|Scooter|AltaVista|IDBot|eStyle|Scrubby|majestic12|augurfind|Java';
        
        $crawlers = explode('|', $bots);
        
        foreach ($crawlers as $botName) {
            if (stristr($userAgent, $botName) !== false) {
                
                return $botName;
            }
        }
        
        if (preg_match("/\b([a-z\w\-]+(bot|crawler)[\w\-]*)\b/i", $userAgent, $matches)) {
            $botName = $matches[1];
            
            return $botName;
        }
        
        if (preg_match("/https?\:\/\/([a-z0-9\-\.]+)[^a-z0-9\-\.]*/i", $userAgent, $matches)) {
            $botName = str_ireplace('www.', '', $matches[1]);
            
            return $botName;
        }
        
        if (self::getUserAgentBrowserName($userAgent) != 'Unknown Browser') {
            
            return false;
        }
        
        if (preg_match("/([a-z]+\.com)\b/i", $userAgent, $matches)) {
            
            return $matches[1];
        }
        
        return false;
    }
    
    
    /**
     * Връща $_SERVER['HTTP_USER_AGENT']
     */
    public static function getUserAgent()
    {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

        return $userAgent;
    }
    
    
    /**
     * Връща $_SERVER['HTTP_ACCEPT_LANGUAGE']
     */
    public static function getAcceptLangs()
    {
        $acceptLangs = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
        
        return $acceptLangs;
    }
    
    
    /**
     * Връща резултатата от get_browser();
     * Трябва да е зададен пътя до browscap.ini файла в php.ini
     */
    public static function getBrowserCap()
    {
        static $browser = '';
        
        if (!$browser) {
            
            // Ако функцията съществува и е зададен пътя до browscap.ini файла в php.ini
            if (function_exists('get_browser') && ini_get('browscap')) {
                $browser = get_browser();
            }
        }
        
        return $browser;
    }
    
    
    /**
     * Връща TRUE, ако браузърът има висока резолюция на дисплея
     */
    public static function isRetina()
    {
        if ((Mode::get('devicePixelRatio') > 1.5) ||
             (Mode::get('devicePixelRatio') === null && Mode::is('screenMode', 'narrow'))) {
            
            return true;
        }
    }
    
    
    /**
     * Стандартния page_Footer извиква този екшън,
     * ако браузърът поддържа JS
     */
    public function act_JS()
    {
        Mode::setPermanent('javascript', 'yes');
        Mode::setPermanent('screenWidth', Request::get('w', 'int'));
        Mode::setPermanent('screenHeight', Request::get('h', 'int'));
        Mode::setPermanent('windowWidth', $w = Request::get('winW', 'int'));
        Mode::setPermanent('windowHeight', Request::get('winH', 'int'));
        Mode::setPermanent('getUserAgent', Request::get('browserCheck'));
        Mode::setPermanent('devicePixelRatio', Request::get('dpr'));
        
        $timezoneOffset = Request::get('timezoneInfo');
        $timezoneOffset *= 60;
        $timezoneDiff = $timezoneOffset + date('Z');
        Mode::setPermanent('timezoneDiff', $timezoneDiff);
        
        if ($w > 1000 && !Mode::is('ScreenModeFromScreenSize')) {
            Mode::setPermanent('screenMode', 'wide');
            Mode::setPermanent('ScreenModeFromScreenSize');
        }
        
        // Регенерираме brid, ако е бил генериран за бот
        if ($this->isBotBrid()) {
            $this->generateAndSetBrid('', false);
            
            $this->logNotice('Регенериране на брит за бот');
        }
        
        $this->render1x1gif();
        
        core_App::shutdown(false);
    }
    
    
    /**
     * Стандартния page_Footer извиква този екшън,
     * ако браузърът не поддържа JS
     */
    public function act_NoJS()
    {
        Mode::setPermanent('javascript', 'no');
        
        $this->render1x1gif();
        
        core_App::shutdown(false);
    }
    
    
    /**
     * Предизвиква затваряне на браузъра
     */
    public function act_Close()
    {
        return '<script> opener.focus(); self.close (); </script>';
    }
    
    
    /**
     * Задава широк режим на екрана
     */
    public function act_SetWideScreen()
    {
        Mode::setPermanent('screenMode', 'wide');
        
        followRetUrl();
    }
    
    
    /**
     * Задава тесен режим на екрана
     */
    public function act_SetNarrowScreen()
    {
        Mode::setPermanent('screenMode', 'narrow');
        
        followRetUrl();
    }
    
    
    /**
     * Връща HTML кода за разпознаване параметрите на браузъра
     * В частност се разпознава дали браузърът поддържа Javascript
     */
    public function renderBrowserDetectingCode_()
    {
        $code = '';
        
        if (!self::detectBot()) {
            if (!Mode::is('javascript', 'no')) {
                $url = toUrl(array(
                    $this,
                    'noJs',
                    rand(1, 1000000000)
                ));
                $code .= '<noscript><span class="checkBrowser"><img src="' . $url . '" width="1" height="1" alt="cb"></span></noscript>';
            }

            if (!Mode::is('javascript', 'yes')) {
                $url = toUrl(array(
                    $this,
                    'js',
                    rand(1, 1000000000)
                ));
                $code .= '<span class="checkBrowser"><img id="brdet" src="" width="1" height="1" alt=""></span><script type="text/javascript"><!-- window.onload = function() {
                var winW = 630, winH = 460; var date = new Date(); var timeOffset = date.getTimezoneOffset(); if (document.body && document.body.offsetWidth) { winW = document.body.offsetWidth;
                winH = document.body.offsetHeight; } if (document.compatMode=="CSS1Compat" && document.documentElement &&
                document.documentElement.offsetWidth ) { winW = document.documentElement.offsetWidth;
                winH = document.documentElement.offsetHeight; } if (window.innerWidth && window.innerHeight) {
                winW = window.innerWidth; winH = window.innerHeight;}  var brdet=document.getElementById("brdet");
                brdet.src="' . $url . '?w=" + screen.width + "&h=" + screen.height + "&winH=" + winH + "&winW=" + winW + "&browserCheck=" + navigator.userAgent + "&timezoneInfo=" + timeOffset + "&dpr=" + window.devicePixelRatio;
                //--> </script>';
            }
        }
        
        return $code;
    }
    
    
    /**
     * Изпраща към клиента едно пикселен gif
     */
    public function render1x1gif()
    {
        header('X-Robots-Tag: noindex, nofollow', true);
        header('Content-Type:  image/gif');
        header('Expires: Wed, 11 Nov 1998 11:11:11 GMT');
        header('Cache-Control: no-cache');
        header('Cache-Control: must-revalidate');
        
        // Отпечатва бинарен код, със съдържание едно пикселен gif
        printf(
            '%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c%c',
            71,
            73,
            70,
            56,
            57,
            97,
            1,
            0,
            1,
            0,
            128,
            255,
            0,
            192,
            192,
            192,
            0,
            0,
            0,
            33,
            249,
            4,
            1,
            0,
            0,
            0,
            0,
            44,
            0,
            0,
            0,
            0,
            1,
            0,
            1,
            0,
            0,
            2,
            2,
            68,
            1,
            0,
            59
        );
    }
    
    
    /**
     * Проверява дали браузъра е мобилен
     * Базирано на: http://detectmobilebrowsers.com/
     */
    public static function detectMobile()
    {
        $useragent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        if (preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|mobile.+firefox|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows ce|xda|xiino|yc-68p|armv7l/i', $useragent) || preg_match('/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i', substr($useragent, 0, 4))) {
            
            return true;
        }
    }
    
    
    /**
     *
     *
     * @param core_Mvc $mvc
     * @param StdClass $res
     * @param StdClass $data
     */
    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        // В хоризонтален вид
        $data->listFilter->view = 'horizontal';
        
        // Добавяме бутон
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        
        // Кои полета да се показват
        $data->listFilter->showFields = 'brid';
        
        // Инпутваме заявката
        $data->listFilter->input('brid', 'silent');
        
        // Ако има филтър
        if ($filter = $data->listFilter->rec) {
            if (!empty($filter->brid)) {
                $data->query->where(array("#brid = '[#1#]'", $filter->brid));
            }
        }
        
        // Сортиране на записите по създаване
        $data->query->orderBy('createdOn', 'DESC');
    }
    
    
    /**
     * Помощна функция за записване на brid в кеша
     * 
     * @param string $brid
     */
    protected static function saveBridToCache($brid)
    {
        $bHash = self::getBridHashName();
        
        core_Cache::set(self::$bridCacheType, $bHash, $brid, self::$bridCacheKeepMinutes);
    }
    
    
    /**
     * Връща брида от хеша
     * 
     * @return false|string
     */
    protected static function getBridFromCache()
    {
        $bHash = self::getBridHashName();
        
        return core_Cache::get(self::$bridCacheType, $bHash, self::$bridCacheKeepMinutes);
    }
    
    
    /**
     * Помощна функция за вземане на хеша за кеша
     * 
     * @return string
     */
    protected static function getBridHashName()
    {
        return md5(log_Browsers::getUserAgent() . '|' . core_Users::getRealIpAddr());
    }


    /**
     * Изтрива стари записи
     *
     * Обхожда записите на порции по id и продължава от там, където е спрял предишния път,
     * защото при милиони записи един пълен обход не се побира във време-лимита
     */
    public function cron_DeleteOldEmptyBrid()
    {
        // Спира преди време-лимита на процеса, за да не бъде прекъснат по средата
        $cronRec = core_Cron::getRecForSystemId('DeleteOldEmptyBrid');
        $deadline = time() + max(30, (int) (($cronRec->timeLimit ?? 0) * 0.8));

        $before = dt::addDays(-1 * (log_Setup::get('EMPTY_BRID_KEEP_DAYS') / (24 * 3600)));
        $lastIdKey = 'log_Browsers::lastEmptyBridId';
        $lastId = (int) core_Permanent::get($lastIdKey);
        $rCnt = 0;

        do {
            $query = $this->getQuery();
            $query->where(array("#createdOn <= '[#1#]' AND #createdBy <= 0 AND #userData IS NULL", $before));
            $query->orWhere("#brid IS NULL");
            $query->orWhere("#brid = ''");
            $query->where(array("#id > '[#1#]'", $lastId));
            $query->orderBy('id', 'ASC');
            $query->limit(1000);
            $query->show('id, brid');

            $bridArr = array();
            while ($rec = $query->fetch()) {
                $bridArr[$rec->id] = $rec->brid ?? '';
                $lastId = $rec->id;
            }

            // Обходът е завършен - следващия път започва отначало, за да хване новоостарелите
            if (empty($bridArr)) {
                $lastId = 0;
                break;
            }

            // Ако има история или логване - да не се изтрива. Заявката нарочно хваща
            // и записите с празен брид, а те се трият без проверка
            $keepArr = array();
            $bridsForCheck = array_unique(array_filter($bridArr, 'strlen'));
            if (!empty($bridsForCheck)) {
                foreach (array('vislog_History', 'core_LoginLog') as $clsName) {
                    $kQuery = $clsName::getQuery();
                    $kQuery->EXT('browserId', __CLASS__, 'externalName=id,externalKey=brid,externalFieldName=brid');
                    $kQuery->in('brid', $bridsForCheck);
                    $kQuery->groupBy('browserId');
                    $kQuery->show('browserId');
                    while ($kRec = $kQuery->fetch()) {

                        // Съпоставянето на BRID следва колацията в MySQL
                        $keepArr[$kRec->browserId ?? 0] = true;
                    }
                }
            }

            $delIds = array();
            foreach ($bridArr as $id => $brid) {
                if (!strlen($brid) || !isset($keepArr[$id])) {
                    $delIds[] = (int) $id;
                }
            }

            if (!empty($delIds)) {
                $rCnt += $this->delete('#id IN (' . implode(',', $delIds) . ')');
            }
        } while (time() < $deadline);

        core_Permanent::set($lastIdKey, $lastId, core_Permanent::FOREVER_VALUE);

        if ($rCnt) {
            $this->logNotice("Бяха изтрити {$rCnt} записа");

            return "Бяха изтрити {$rCnt} записа от " . $this->className;
        }
    }
}
