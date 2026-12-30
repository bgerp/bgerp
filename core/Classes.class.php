<?php


/**
 * Клас 'core_Classes' - Регистър на класовете, имащи някакви интерфейси
 *
 *
 * @category  ef
 * @package   core
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2012 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class core_Classes extends core_Manager
{
    /**
     * Списък за начално
     */
    public $loadList = 'plg_Created, plg_SystemWrapper, plg_State2, plg_RowTools2, plg_Search,plg_Sorting';
    
    
    /**
     * Заглавие на мениджъра
     */
    public $title = 'Класове, имащи интерфейси';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin';
    
    
    /**
     * Никой потребител не може да добавя или редактира тази таблица
     */
    public $canWrite = 'no_one';
    
    
    /**
     * Работен кеш за извлечените интерфейсни методи
     */
    public static $interfaceMehods = array();
    
    
    /**
     * Работен кеш за извлечените статичните интерфейсни методи
     */
    public static $staticInterfaceMehods = array();
    
    
    /**
     * Работен кеш за имената и id-тата na klasowete
     */
    public static $classes = array();
    
    
    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'name, title';
    
    
    /**
     * Избягваме автоматичното регистриране на класа, защото още моделите за регистъра не са създадени
     */
    public $automaticRegisterClass = false;

    
    protected static $classHashName = 'loadClasses1';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('name', 'varchar(128)', 'caption=Клас,mandatory,width=100%');
        $this->FLD('title', 'varchar', 'caption=Заглавие,width=100%,oldField=info');
        $this->FLD('interfaces', 'keylist(mvc=core_Interfaces,select=name)', 'caption=Интерфейси');
        
        $this->setDbUnique('name');
        
        // Ако не сме в DEBUG-режим, класовете не могат да се редактират
        if (!isDebug()) {
            $this->canWrite = 'no_one';
        }
    }
    
    
    /**
     * Подготовка на филтър формата
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->query->orderBy('name');
        
        $data->listFilter->FLD('interface', 'key(mvc=core_Interfaces,select=name, allowEmpty)', 'caption=Интерфейс,placeholderType=all');
        $data->listFilter->showFields = 'search,interface';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', array($mvc, 'list'), 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->input(null, 'silent');
        $data->listFilter->input();

        if ($interfaceId = ($data->listFilter->rec->interface ?? null)) {
            $data->query->like('interfaces', "|{$interfaceId}|");
        }
    }
    
    
    /**
     * Добавя информация за класа в регистъра
     */
    public static function add($class, $title = false)
    {
        $class = cls::get($class);
        
        // Ако класът е нова версия на някой предишен, съществуващ,
        // отразяваме този факт в таблицата с класовете
        if (isset($class->oldClassName)) {
            $newClassName = cls::getClassName($class);
            $oldClassName = $class->oldClassName;
            
            if (!core_Classes::fetch("#name = '{$newClassName}'")) {
                if ($rec = core_Classes::fetch("#name = '{$oldClassName}'")) {
                    $rec->name = $newClassName;
                    $rec->state = 'active';
                    self::save($rec);
                }
            }
        }
        
        $rec = new stdClass();
        
        // Изчистваме натрупаното от други места, за да отговаря списъкът само на този клас
        core_Interfaces::getMissing();

        $rec->interfaces = core_Interfaces::getKeylist($class);

        // Ако класът декларира интерфейси, за които липсва код, те се пропускат, но се репортват
        $missingRes = '';
        if ($missingArr = core_Interfaces::getMissing()) {
            $missingRes = "<li class='debug-error'>Класът " . cls::getClassName($class) .
                ' декларира интерфейси, за които липсва код: ' . implode(', ', $missingArr) . '</li>';
        }

        $rec->state = 'active';

        // Ако класа няма интерфейси, обаче съществува в модела,
        // затваряме го, т.е. няма да излиза като опция
        if (!$rec->interfaces) {
            $rec = core_Classes::fetch(array("#name = '[#1#]'", $name = cls::getClassName($class)));
            
            if ($rec) {
                $rec->interfaces = null;
                $rec->state = 'closed';
                core_Classes::save($rec);
            }
            
            return $missingRes . "<li class='debug-info'>Класът {$name} не поддържа никакви интерфейси</li>";
        }
        
        // Вземаме инстанция на core_Classes
        $Classes = cls::get('core_Classes');
        
        // Очакваме валидно име на клас
        expect($rec->name = cls::getClassName($class), $class);
        
        // Очакваме този клас да може да бъде зареден
        expect(cls::load($rec->name), $rec->name);
        
        $rec->title = $title ? $title : cls::getTitle($rec->name);
        
        $id = $rec->id = $Classes->fetchField("#name = '{$rec->name}'", 'id');
        
        $Classes->save($rec);
        
        if (!$id) {
            $res = $missingRes . "<li class='debug-new'>Класът {$rec->name} е добавен към мениджъра на класове</li>";
        } else {
            $res = $missingRes . "<li class='debug-notice'>Информацията за класа {$rec->name} бе обновена в мениджъра на класове</li>";
        }
        
        return $res;
    }
    
    
    /**
     * Връща опции за селект с устройствата, имащи определения интерфейс
     *
     * @param string $interfaces Имена на интерфейси, разделени с вертикална черта
     * @param string $titlePart  Коя част от записа на класа за се използва за заглавие
     *
     * @return array Масив с опции от вида classId => title
     */
    public static function getOptionsByInterface($interfaces, $titlePart = 'name')
    {
        $params = array($interfaces, $titlePart, core_Lg::getCurrent());
        
        return core_Cache::getOrCalc('getOptionsByInterface', $params, function ($params) {
            $interfaces = $params[0];
            $titlePart = $params[1];
            
            $cC = cls::get('core_Classes');
            
            $interfaceCond = '';
            
            if ($interfaces) {
                $interfacesArr = explode('|', $interfaces);
                
                $interfaceCondArr = array();
                
                foreach ($interfacesArr as $interface) {
                    $interface = trim($interface);
                    if (!$interface) {
                        continue;
                    }
                    
                    // Вземаме инстанция на core_Interfaces
                    $Interfaces = cls::get('core_Interfaces');
                    
                    $interfaceId = $Interfaces->fetchByName($interface);
                    
                    // Очакваме валиден интерфейс
                    expect($interfaceId);
                    
                    $interfaceCondArr[] = "#interfaces LIKE '%|{$interfaceId}|%'";
                }
                
                if (countR($interfaceCondArr)) {
                    $interfaceCond = ' AND ' . '(' . implode(' OR ', $interfaceCondArr) . ')';
                }
            }
            
            $options = core_Classes::makeArray4Select($titlePart, "#state = 'active'" . $interfaceCond);
            
            if (is_array($options) && $titlePart == 'title') {
                foreach ($options as $cls => &$name) {
                    $name = core_Classes::translateClassName($name);
                }
            }
            
            return $options;
        });
    }
    
    
    /**
     * Помощна ф-я за превод на име на сложно име на клас
     *
     * @param string $name
     *
     * @return string $name;
     */
    public static function translateClassName($name)
    {
        $exp = explode('»', $name);
        if (countR($exp) == 2) {
            $name = tr(trim($exp[0])) . ' » ' . tr(trim($exp[1]));
        } else {
            $name = tr($name);
        }
        
        return $name;
    }
    
    
    /**
     * Връща броя на класовете, които имплементират интерфейса
     *
     * @param $interface - Името или id' то на интерфейса
     *
     * @return int - Броя на класовете, които имплементират интерфейса
     */
    public static function getInterfaceCount($interface)
    {
        if (!is_numeric($interface)) {
            // Вземаме инстанция на core_Interfaces
            $Interfaces = cls::get('core_Interfaces');
            
            // id' то на интерфейса
            $interfaceId = $Interfaces->fetchByName($interface);
        } else {
            $interfaceId = $interface;
        }
        
        // Очакваме валиден интерфейс
        expect($interfaceId);
        
        $query = core_Classes::getQuery();
        $query->where("#state = 'active' AND #interfaces LIKE '%|{$interfaceId}|%'");
        
        return $query->count();
    }
    
    
    /**
     * Връща ид на клас по (име | инстанция | ид)
     *
     * @param mixed $class string (име на клас) или object (инстанция) или int (ид на клас)
     *
     * @return int ид на клас
     */
    public static function getId($class, $silent = false)
    {
        if (is_numeric($class)) {
            $classId = $class;
        } else {
            if (is_object($class)) {
                $className = $class->className;
            } else {
                $className = $class;
            }
            
            if (!countR(self::$classes)) {
                self::loadClasses();
            }
            
            $classId = self::$classes[$className] ?? null;
        }
        
        expect($silent || $classId, $class);
        
        return $classId;
    }
    
    
    /**
     * Връща името на класа, според неговото id
     */
    public static function getName($classId)
    {
        expect(is_numeric($classId));
        
        // Зареждаме кеша на класовете
        if (!countR(self::$classes)) {
            self::loadClasses();
        }
        
        $className = self::$classes[$classId] ?? null;
        
        return $className;
    }
    
    
    /**
     * Зарежда кеша на класовете
     */
    private static function loadClasses()
    {
        $dummy = '';
        $classes = core_Cache::getOrCalc(self::$classHashName, $dummy, function ($dummy) {
            $classes = array();
            $query = core_Classes::getQuery();
            while ($rec = $query->fetch("#state = 'active'")) {
                $classes[$rec->id] = $rec->name;
                $classes[$rec->name] = $rec->id;
            }
            
            return $classes;
        });
        
        self::$classes = $classes;
    }


    /**
     * id на класа по точното му име (колоната е utf8mb4_bin). Активните са от заредения списък,
     * без заявка; неактивен или току-що добавен клас се чете от таблицата.
     *
     * @param string $className
     *
     * @return int|null
     */
    public static function getIdByClassName($className)
    {
        // Зареждането на списъка не бива да се върти обратно тук
        static $loading = false;
        if (!countR(self::$classes) && !$loading) {
            $loading = true;
            try {
                self::loadClasses();
            } catch (core_exception_Expect $e) {
                // Напр. при инсталация без таблицата на кеша - както преди, от таблицата
            } finally {
                $loading = false;
            }
        }
        $id = self::$classes[$className] ?? null;
        if ($id) return $id;

        // Неактивен или току-що добавен клас го няма в заредения списък
        return self::fetchField(array("#name = '[#1#]'", $className), 'id');
    }
    
    
    /**
     * Инвалидира кеша при обновяване на таблицата
     */
    public static function on_AfterDbTableUpdated($mvc)
    {
        // Ако в момента се изпълнява обновлението на таблицата с класове - не изтриваме кеша
        if (Mode::is('RebuildingClasses')) {
            
            return;
        }
        
        self::$classes = array();
        $cache = cls::get('core_Cache');
        $cache->deleteData(md5(EF_DB_NAME . '|' . CORE_CACHE_PREFIX_SALT . self::$classHashName));
    }
    
    
    /**
     * Рутинен метод, който скрива класовете, които са от посочения пакет или няма код за тях
     */
    public static function deinstallPack($pack)
    {
        $query = self::getQuery();
        $preffix = $pack . '_';
        $res = '';
        
        while ($rec = $query->fetch(array("#state = 'active' AND #name LIKE '[#1#]%'", $preffix))) {
            $rec->state = 'closed';
            core_Classes::save($rec);
            $res .= "<li class='debug-notice'>Беше деактивиран класа `{$rec->name}`</li>";
        }
        
        self::rebuild();
        
        return $res;
    }
    
    
    /**
     * Прецизира информацията за интерфейсите на всички 'активни' класове
     * Класовете за които няма съответстващ файл се затварят (стават не-активни)
     */
    public static function rebuild()
    {
        $query = self::getQuery();
        $res = '<li>Обновяване на информацията за класовете</li>';
        
        Mode::push('RebuildingClasses', true);
        try {
            while ($rec = $query->fetch("#state = 'active'")) {
                $load = cls::load($rec->name, true);
                if ($load) {
                    try {
                        $inst = cls::get($rec->name);
                    } catch (core_exception_Redirect $e) {
                        throw $e;
                    } catch (Throwable $e) {
                        $load = false;
                    }
                }
                if (!$load) {
                    $rec->state = 'closed';
                    self::save($rec, 'state');
                    $res .= "<li class='debug-error'>Класът {$rec->name} е деактивиран, защото кодът му не може да се зареди.</li>";
                } elseif ($inst->deprecated ?? null) {
                    $res .= "<li class='debug-update'>Класът {$rec->name} е деактивиран, защото е пенсиониран.</li>";
                    $rec->state = 'closed';
                    self::save($rec, 'state');
                } else {
                    core_Classes::add($rec->name);
                }
            }
        } finally {
            Mode::pop('RebuildingClasses');
        }
        self::on_AfterDbTableUpdated($query->mvc);
        
        return $res;
    }
    
    
    /**
     * След подготовка на вербалните стойности
     */
    public static function on_AfterRecToVerbal($mvc, $row, $rec, $fields = array())
    {
        if (isset($fields['-list'])) {
            $row->title = tr($row->title);
            
            if ($rec->state == 'active') {
                try {
                    $row->interfaces = $mvc->getVerbalInterfaces($rec);
                } catch (core_exception_Expect $e) {
                    $row->interfaces = "<span style='color:red;'>Error</span>";
                }
            }
        }
    }
    
    
    /**
     * Подготвя интерфейсите на класа за показване в лист изгледа
     * Ако класа не имплементира някои методи на даден итнерфейс, то на
     * итнерфейса има хинт за това кои методи не са имплементирани
     *
     * @param stdClass $rec
     *
     * @return string $verbalInterfaces
     */
    private function getVerbalInterfaces($rec)
    {
        $verbalInterfaces = '';
        if (!cls::load($rec->name, true)) {
            
            return "<span class='red'>Липсва кода на класа</span>";
        }
        
        $ClassMethods = cls::getAccessibleMethods($rec->name);
        $intArray = keylist::toArray($rec->interfaces);
        
        if (countR($intArray)) {
            foreach ($intArray as $id) {
                $intName = core_Interfaces::fetchField($id, 'name');
                if (!(self::$interfaceMehods[$intName] ?? null)) {
                    self::$interfaceMehods[$intName] = cls::getAccessibleMethods($intName);
                }

                if (!(self::$staticInterfaceMehods[$intName] ?? null)) {
                    self::$staticInterfaceMehods[$intName] = cls::getAccessibleMethods($intName, true);
                }
                
                $methods = self::$interfaceMehods[$intName];
                
                // Намират се всички неимплементирани методи от класа
                $notImplemented = array_diff_assoc($methods, $ClassMethods);
                $verbalInterfaces .= $verbalInterfaces ? ',' : '';
                
                if (self::$staticInterfaceMehods[$intName]) {
                    $hint = implode(', ', self::$staticInterfaceMehods[$intName]);
                    $hint = 'Статични методи: ' . $hint;
                    $verbalInterfaces .= ' ' . ht::createHint("<span class='interface-container not-implemented' style='color:red;'>{$intName}</span>", $hint, 'error');
                } elseif (!countR($notImplemented)) {
                    $verbalInterfaces .= " <span class='interface-container not-implemented' style='color:green;'>{$intName}</span>";
                } else {
                    $hint = 'Не са имплементирани|*: ' . implode(', ', $notImplemented);
                    $verbalInterfaces .= ' ' . ht::createHint("<span class='interface-container not-implemented' style='color:orange;'>{$intName}</span>", $hint, 'warning');
                }
            }
        }
        
        return $verbalInterfaces;
    }
}
