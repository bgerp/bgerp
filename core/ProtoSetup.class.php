<?php


/**
 * class core_ProtoSetup
 *
 * Протопит на сетъп-клас за модул
 *
 *
 * @category  bgerp
 * @package   core
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2012 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class core_ProtoSetup
{
    /**
     * Да се инициализира ли, след промяна на конфигурацията?
     */
    const INIT_AFTER_CONFIG = true;
    
    
    /**
     * Версия на пакета
     */
    public $version;
    
    
    /**
     * Мениджър - входна точка на модула
     */
    public $startCtr;
    
    
    /**
     * Екшън - входна точка в пакета
     */
    public $startAct = 'default';
    
    
    /**
     * Необходими пакети
     */
    public $depends;
    
    
    /**
     * Описание на модула
     */
    public $info;
    
    
    /**
     * Описание на конфигурационните константи за този модул
     */
    protected $configDescription = array();
    
    
    /**
     * Кеш за стойностите на константите за различните пакети
     */
    public static $conf = array();
    
    
    /**
     * Пътища до папки, които трябва да бъдат създадени
     */
    protected $folders = array();
    
    
    /**
     * Списък с мениджърите и миграциите, които съдържа пакета
     */
    public $managers = array();
    
    
    /**
     * Роли за достъп, които да бъдат създадени
     */
    public $roles;
    
    
    /**
     * Дефинирани класове, които имат интерфейси
     */
    protected $defClasses;
    
    
    /**
     * Връзки от менюто, сочещи към модула
     * array(ред в менюто, Меню, Под-меню, Мениджър, Екшън, Роли за достъп)
     */
    public $menuItems = array();
    
    
    /**
     * Масив с настройки за Cron
     *
     * @var array
     */
    protected $cronSettings;
    
    
    /**
     * Дали пакета е системен
     */
    public $isSystem = false;
    
    
    /**
     * Дали да се пропусне, като избор за инсталиране
     */
    public $noInstall = false;
    
    
    /**
     * Дали се спира поддръжката на този пакет
     */
    public $deprecated = false;
    
    
    /**
     * Дали на текущия хинт инициализираме базата данни
     */
    public static $dbInit;


    /**
     * Неуспешна промяна на схемата или миграция при текущата инициализация.
     */
    public static $setupFailed = false;


    /**
     * Предупреждения, които се показват и при кратък резултат след запис на настройки.
     */
    public $setupWarnings = array();


    protected function setupWarning($message)
    {
        $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $this->setupWarnings[] = $message;

        return "<li class='debug-warning'>{$message}</li>";
    }
    
    
    /**
     * Инсталиране на пакета
     */
    public function install()
    {
        if (!core_ProtoSetup::$dbInit) {
            core_ProtoSetup::$dbInit = core_Packs::isFirstSetup() ? 'first' : 'update';
        }
        
        // Взимаме името на пакета
        $packName = $this->getPackName();
        
        // Създаване моделите в базата данни
        $instances = array();
        $html = '';

        // Масив с класовете, които имат интерфейси
        $this->defClasses = arr::make($this->defClasses, true);

        foreach (arr::make($this->managers) as $manager) {
            
            // Ако мениджърът е миграция - изпълняваме я еднократно
            if (stripos($manager, 'migrate::') === 0) {
                list($migrate, $method) = explode('::', $manager);
                $html .= $this->callMigrate($method, $packName);
                
                continue;
            }
            
            $instances[$manager] = &cls::get($manager);
            
            // Допълваме списъка, защото проверяваме дали мениджърите имат интерфейси
            $this->defClasses[$manager] = $manager;
            
            expect(method_exists($instances[$manager], 'setupMVC'), $instances, $manager);
            
            $html .= $instances[$manager]->setupMVC();
        }
        
        // Създава посочените директории
        $html .= core_Os::createDirectories($this->folders);
        
        // Добавяне на класове, поддържащи интерфейси в регистъра core_Classes
        $html .= $this->setClasses();
        
        
        // Добавяме дефинираните роли в модула
        foreach (arr::make($this->roles) as $role) {
            $html .= core_Roles::addOnce($role);
        }

        // Ако някой от класовете зарежда плъгини без код, те се пропускат, но се репортват
        $html .= core_Plugins::getMissingRes();

        return $html;
    }
    
    
    /**
     * Пуска миграцията до успешното ѝ завършване. Резултат array('defer' => причина)
     * отлага само тази миграция, без да отчита техническа грешка при инициализацията.
     *
     * @param string $method
     * @param string $packName
     *
     * @return string
     */
    public function callMigrate($method, $packName)
    {
        $key = "migration_{$packName}_{$method}";
        if (core_Packs::getConfigKey('core', $key)) {
            return '';
        }

        Mode::push('isMigrate', true);
        try {
            if (core_ProtoSetup::$dbInit == 'update') {
                $res = call_user_func(array($this, $method));
            } else {
                $res = "<li class='debug-info'>Миграцията {$packName}::{$method} е пропусната, защото се инициализира празна база</li>";
            }
            // Отложена миграция се вижда сред невалидните и се проверява пак при следващия init.
            $deferred = is_array($res) && isset($res['defer']);
            expect(core_Packs::setConfig('core', array($key => !$deferred)));
            if ($deferred) {
                return $this->setupWarning("Отложена миграция {$packName}::{$method}. " . $res['defer']);
            }
            $html = $res ?: "<li class='debug-new'>Миграцията {$packName}::{$method} беше приложена успешно</li>";
        } catch (ErrorException $e) {
            self::$setupFailed = true;
            $html = "<li class='debug-error'>Миграцията {$packName}::{$method} не беше успешна. "
                . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</li>';
            reportException($e);
        } finally {
            Mode::pop('isMigrate');
        }

        return $html;
    }
    
    
    /**
     * Зареждане на първоначалните данни
     * Извиква метода '->loadSetupData()' на мениджърите, които го имат
     */
    public function loadSetupData($itr = '')
    {
        $htmlRes = '';
        
        // Инсталираме декларираните плъгини, ако има такива
        if (is_array($this->plugins ?? null)) {
            $Plugins = cls::get('core_Plugins');
            foreach ($this->plugins as $plg) {

                // Некоректно декларираният плъгин се пропуска, вместо да събори инсталацията
                if (!is_array($plg) || !isset($plg[0], $plg[1], $plg[2])) {
                    $htmlRes .= "<li class='debug-error'>Некоректна декларация на плъгин в " .
                        cls::getClassName($this) . '</li>';

                    continue;
                }

                // Проблем с един плъгин не трябва да спира инсталацията на целия пакет
                try {
                    $htmlRes .= $Plugins->installPlugin(
                                                    $plg[0],
                                                    $plg[1],
                                                    $plg[2],
                                                    isset($plg[3]) ? $plg[3] : 'family',
                                                    isset($plg[4]) ? $plg[4] : 'active',
                                                    isset($plg[5]) ? $plg[5] : false
                                                );
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Throwable $e) {
                    reportException($e);
                    $htmlRes .= "<li class='debug-error'>Плъгинът {$plg[1]} не беше закачен към {$plg[2]}: " .
                        $e->getMessage() . '</li>';
                }
            }
        }
        
        $method = 'loadSetupData' . $itr;
        
        
        // Зареждане на данните в моделите
        $instances = array();
        foreach (arr::make($this->managers) as $man) {
            if (stripos($man, 'migrate::') === 0) {
                continue;
            }
            $instances[$man] = &cls::get($man);
            if (method_exists($instances[$man], $method)) {
                $htmlRes .= $instances[$man]->{$method}();
            }
        }
        
        // Нагласяване на Крон
        $htmlRes .= $this->setCron();

        // Добавяне на елементи в Менюто
        $htmlRes .= $this->setMenuItems();

        // Плъгини без код, зареждани от класовете, инстанцирани по време на зареждането на данните
        $htmlRes .= core_Plugins::getMissingRes();

        return $htmlRes;
    }
    
    
    /**
     * Връща CSS файлове за компактиране
     *
     * @return string
     */
    public function getCommonCss()
    {
        return $this->preparePacksPath($this->getPackName(), $this->commonCSS ?? '');
    }
    
    
    /**
     * Връща JS файлове за компактиране
     *
     * @return string
     */
    public function getCommonJs()
    {
        return $this->preparePacksPath($this->getPackName(), $this->commonJS ?? '');
    }
    
    
    /**
     * Замества зададените плейсхолдери в стринга с конфигурационната им стойност
     *
     * @param $packName
     * @param $pathStr
     *
     * @return string
     */
    public static function preparePacksPath($packName, $pathStr)
    {
        if (!trim($pathStr)) {
            
            return $pathStr;
        }
        
        // Хващаме всички плейсхолдери
        preg_match_all('/\[\#(.+?)\#\]/', $pathStr, $matches);
        
        // Ако няма плейсхолдер
        if (!$matches[0]) {
            
            return $pathStr;
        }
        
        foreach ((array) $matches[1] as $key => $constName) {
            
            // Ако е подаден и пакета
            if (strpos($constName, '::')) {
                
                // Вземаме пакета за конфигурацията от константата
                list($confPackName, $constName) = explode('::', $constName);
                $conf = core_Packs::getConfig($confPackName);
            } else {
                $conf = core_Packs::getConfig($packName);
            }
            
            // Заместваме плейсхолдерите
            $pathStr = str_replace($matches[0][$key], $conf->$constName, $pathStr);
        }
        
        return $pathStr;
    }
    
    
    /**
     * Връща името на пакета, за когото е този сетъп
     *
     * @return $string
     */
    public static function getPackName()
    {
        list($packName, ) = explode('_', get_called_class(), 2);
        
        return $packName;
    }
    
    
    /**
     * Връща конфигурацията на пакета в който се намира Setup-а
     *
     * @return array
     */
    public static function getConfig()
    {
        $packName = self::getPackName();
        if (!isset(self::$conf[$packName])) {
            self::$conf[$packName] = core_Packs::getConfig($packName);
        }
        
        return self::$conf[$packName];
    }
    
    
    /**
     * Връща стойността на посочената константа
     *
     * @param string $name
     *
     * @return mixed
     */
    public static function get($name, $absolute = false, $userId = null)
    {
        $prefix = '';

        if (!$absolute) {
            $prefix = strtoupper(self::getPackName()) . '_';
        }  
        
        $name = $prefix . $name;
        
        if ($userId > 0) {
            core_Users::sudo($userId);
        }
        
        $conf = self::getConfig();
        $res = $conf->{$name};
        
        if ($userId > 0) {
            core_Users::exitSudo();
        }
        
        return $res;
    }


    /**
     * Помощна функция, която връща стойността на посочената константа, без персонализиране
     *
     * @param string $name
     * @param boolean $absolute
     * @param null|integer $userId
     *
     * @return mixed
     */
    public static function getGlobal($name, $absolute = false, $userId = null)
    {
        $stopInvoke = core_ObjectConfiguration::$stopInvoke;
        core_ObjectConfiguration::$stopInvoke = true;
        $res = label_Setup::get($name, $absolute, $userId);
        core_ObjectConfiguration::$stopInvoke = $stopInvoke;

        return $res;
    }
    
    
    /**
     * Връща стойност на дефинирана константа
     *
     * @param string $constName
     *
     * @return mixed
     */
    public static function getConst($constName)
    {
        expect(defined($constName), $constName);
        
        return constant($constName);
    }
    
    
    /**
     * Проверяваме дали всичко е сетнато, за да работи пакета
     * Ако има грешки, връщаме текст
     */
    public function checkConfig()
    {
    }
    
    
    /**
     * Липсващите външни зависимости на пакета: сървъри, програми, услуги извън bgERP
     *
     * Проверява се при инсталиране или активиране от списъка на пакетите. Докато нещо липсва,
     * пакетът не се инсталира: администраторът вижда указанията и командите, попълва нужните
     * настройки и натиска „Продължи“ (core_Packs::prepareMissingDependencies()).
     * Сетъпът не инсталира системен софтуер сам: уеб потребителят няма такива права.
     *
     * @return array - [ключ => ['title' => заглавие, 'info' => указания (преведен HTML),
     *               'commands' => команди за изпълнение, 'fields' => настройки за попълване, напр. 'X_URL,X_KEY']]
     */
    public function getMissingDependencies()
    {
        return array();
    }
    
    
    /**
     * Проверяваме дали пакета може да се де-инсталира
     *
     * @return bool
     */
    public function canDeinstall()
    {
        return $this->isSystem != true;
    }
    
    
    /**
     * Защо пакетът не може да се де-инсталира
     *
     * @return string
     */
    public function getCannotDeinstallHint()
    {
        return 'Пакетът не може да бъде де-инсталиран, защото има системни функции.';
    }
    
    
    /**
     * Де-инсталиране на пакета
     */
    public function deinstall()
    {
        $pack = $this->getPackName();
        
        if ($this->canDeinstall()) {
            // Изтриване на пакета от менюто
            $res = bgerp_Menu::remove($pack);
            
            // Премахване от core_Interfaces
            $res .= core_Interfaces::deinstallPack($pack);
            
            // Скриване от core_Classes
            $res .= core_Classes::deinstallPack($pack);
            
            // Премахване от core_Cron
            $res .= core_Cron::deinstallPack($pack);
            
            // Премахване от core_Plugins
            $res .= core_Plugins::deinstallPack($pack);
        } else {
            $res = "<li class='debug-error'>Пакетът {$pack} не може да бъде деинсталиран</li>";
        }
        
        return $res;
    }
    
    
    /**
     * Добавя дефинираните класове в модела за класове, поддържащи интерфейси
     *
     * @return string
     */
    protected function setClasses()
    {
        $classes = arr::make($this->defClasses);
        
        foreach (arr::make($this->managers) as $manager) {
            
            // Ако менидръжит е миграция - изпълняваме я еднократно
            if (stripos($manager, 'migrate::') === 0) {
                continue;
            }
            $classes[$manager] = $manager;
        }
        
        $res = '';
        
        foreach ($classes as $cls) {

            // Проблем с един клас не трябва да спира инсталацията на целия пакет
            try {
                $res .= core_Classes::add($cls);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
                $res .= "<li class='debug-error'>Класът {$cls} не беше регистриран: {$e->getMessage()}</li>";
            }
        }
        
        return $res;
    }
    
    
    /**
     * Функция, която добавя настройките за Cron
     */
    protected function setCron()
    {
        $res = '';

        if (is_array($this->cronSettings) && countR($this->cronSettings)) {
            if (!is_array($this->cronSettings[0])) {
                $this->cronSettings = array($this->cronSettings);
            }

            foreach ($this->cronSettings as $setting) {
                $res .= core_Cron::addOnce($setting);
            }
        }

        return $res;
    }
    
    
    /**
     * Добавяне на елементите на менюто за този модул
     */
    protected function setMenuItems()
    {
        $res = '';
        
        if (is_array($this->menuItems) && countR($this->menuItems)) {
            $conf = $this->getConfig();
            
            // Името на пакета
            $packName = $this->getPackName();
            
            // 3-те имена на константите за менюто
            $constPosition = strtoupper($packName). '_MENU_POSITION';
            $constMenuName = strtoupper($packName). '_MENU';
            $constSubMenu = strtoupper($packName). '_SUB_MENU';
            $constView = strtoupper($packName). '_VIEW';
            
            foreach ($this->menuItems as $id => $item) {
                
                // задаваме позицията в менюто
                // с приоритет е от конфига
                if ($item['row'] ?? null) {
                    $row = $item['row'];
                } elseif ($item[0] ?? null) {
                    $row = $item[0];
                } else {
                    expect(false);
                }
                
                // задаваме името на менюто
                // с приоритет е от конфига
                if ($item['menu'] ?? null) {
                    $menu = $item['menu'];
                } elseif ($item[1] ?? null) {
                    $menu = $item[1];
                } else {
                    expect(false);
                }

                // задаваме името на подменюто
                // с приоритет е от конфига
                if ($item['subMenu'] ?? null) {
                    $subMenu = $item['subMenu'];
                } elseif ($item[2] ?? null) {
                    $subMenu = $item[2];
                }

                $ctr = ($item['ctr'] ?? null) ? $item['ctr'] : ($item[3] ?? null);
                $act = ($item['act'] ?? null) ? $item['act'] : ($item[4] ?? null);
                $roles = ($item['roles'] ?? null) ? $item['roles'] : ($item[5] ?? null);
                
                // Добавя елемента на менюто
                $res .= bgerp_Menu::addOnce($row, $menu, $subMenu, $ctr, $act, $roles);
                
                unset($row);
                unset($menu);
                unset($subMenu);
            }
        }
        
        bgerp_Menu::clearCache();
        
        return $res;
    }


    /**
     * Връща описанието на web-константите
     *
     * @return array
     */
    public function getCronSettings()
    {
        $cronSettings = $this->cronSettings;

        return $cronSettings;
    }
    
    
    /**
     * Връща описанието на web-константите
     *
     * @return array
     */
    public function getConfigDescription()
    {
        $description = $this->configDescription;
        
        return $description;
    }
    
    
    /**
     * Менижиране на формата формата за настройките
     *
     * @param core_Form $configForm
     * @return void
     */
    public function manageConfigDescriptionForm(&$configForm)
    {
        return null;
    }


    /**
     * След инпутване на формата за настройките
     *
     * @param core_Form $configForm
     * @return void
     */
    public function inputConfigDescriptionForm(&$configForm)
    {
        return null;
    }
}
