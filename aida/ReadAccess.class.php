<?php


/**
 * Четене по хендлър в инструментите на Аида за вътрешните потребители (ранг executive и нагоре):
 * задания, артикули, нишката и файловата група на заданието, запитването на артикула и справочните модели.
 * Търсенето и списъците на документите не се разширяват - само разглеждането на познат запис.
 * В инструментите за четене и картоните на контрагентите, наличностите, производството, етикетите, експедициите, покупките,
 * заданията, запитванията, справките с количества, смените на операторите и показанията на сензорите (виж READ_ONLY); ролите от ADDED_ROLES показват заданията в картона на артикула и цените на покупките на плановиците.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_ReadAccess
{
    /**
     * Плъгинът, който прилага правилата към моделите
     */
    const PLUGIN = 'aida_plg_ReadAccess';

    /**
     * Документи, които се разглеждат по хендлър
     */
    const DOCUMENTS = array('planning_Jobs', 'cat_Products');

    /**
     * Записи, които се разглеждат по връзката си със задание или артикул (виж grants())
     */
    const LINKED = array('doc_Threads', 'distro_Group', 'marketing_Inquiries2');

    /**
     * Справочни модели: четене, списък и разглеждане. Моделите на частните пакети идват от тях (виж references())
     */
    const REFERENCES = array(
        'drdata_Countries', 'drdata_CountryGroups', 'drdata_DialCodes', 'drdata_Eori', 'drdata_Languages',
        'drdata_VatRegister', 'drdata_Vats', 'drdata_ZipCode',
        'cond_Allergens', 'cond_Colors', 'cond_Countries', 'cond_DeliveryTerms', 'cond_Groups', 'cond_Parameters',
        'cond_PaymentMethods', 'cond_Payments', 'cond_Ranges', 'cond_TariffCodes', 'cond_TaxAndFees', 'cond_VatExceptions',
        'currency_Currencies', 'currency_CurrencyGroups', 'currency_CurrencyRates',
        'cat_UoM', 'cat_Params', 'cat_Groups', 'cat_GroupParams', 'cat_PackParams',
    );

    /**
     * Само в инструментите за четене: картоните на контрагентите, наличностите и производството.
     * Скрити са от потребителя заради шума, не като тайна; промените и папката на контрагента остават с неговите права
     */
    const READ_ONLY = array(
        'crm_Companies' => array('single'),
        'crm_Persons' => array('single'),
        'store_Products' => array('read', 'list', 'single'),
        'batch_Items' => array('read', 'list', 'single'),
        'rack_Products' => array('read', 'list', 'single'),
        'rack_Pallets' => array('read', 'list', 'single'),
        // viewpsingle: списъкът на операциите обхваща папките като при разглеждане (без секретните)
        'planning_Tasks' => array('list', 'viewpsingle', 'single'),
        'planning_ProductionTaskDetails' => array('read', 'list'),
        'planning_AssetResources' => array('read', 'list', 'single'),
        'planning_Centers' => array('read', 'list', 'single'),
        // Етикетите: сериите за печат (листът - виж aida_plg_ReadAccess), шаблоните и медиите
        'label_Prints' => array('read', 'list', 'single'),
        'label_Templates' => array('read', 'list', 'single'),
        'label_Media' => array('read', 'list', 'single'),
        // Линиите - като операциите; сумите за инкасиране се крият от ядрото без право за цени
        'trans_Lines' => array('list', 'viewpsingle', 'single'),
        // Без viewpsingle листът е само с документите от нишките, които потребителят отваря
        'store_ShipmentOrders' => array('list'),
        'store_Receipts' => array('list'),
        'store_Transfers' => array('list'),
        // Покупките: какво и кога пристига; цените се крият от ядрото (seePricePurchase)
        'purchase_Purchases' => array('list', 'viewpsingle', 'single'),
        // Заданията - историята на артикула: кога, колко и за кого; по хендлър се четат и извън тях (DOCUMENTS)
        'planning_Jobs' => array('list', 'viewpsingle'),
        // Всички запитвания - кой какво е питал; в инструментите за запис - само това на артикула (LINKED)
        'marketing_Inquiries2' => array('list', 'viewpsingle', 'single'),
        // Готовите справки - само от REPORT_DRIVERS
        'frame2_Reports' => array('single'),
        // Кой на коя смяна е (get_work_shifts), като „Проверка на смяна“; графиците и смените не се отварят
        'hr_Shifts' => array('check'),
        // Показанията на сензорите и историята им - само числа; контролерите (адреси и пароли на устройствата) и скриптовете - не
        'sens2_Indicators' => array('read', 'list', 'single'),
        'sens2_DataLogs' => array('read', 'list', 'single'),
    );

    /**
     * От READ_ONLY: разглеждането на запис се решава по него (виж grantsRec())
     */
    const BY_RECORD = array('crm_Companies', 'crm_Persons', 'planning_Tasks', 'trans_Lines', 'purchase_Purchases', 'label_Prints', 'marketing_Inquiries2', 'frame2_Reports');

    /**
     * Справките, които се четат при всеки автор: складът и производството само с количества.
     * Справката пази данните, видени от автора: тук са само тези без суми, продажби, HR данни и обхват по правата му
     */
    const REPORT_DRIVERS = array(
        'store_reports_DeficitInStores', 'store_reports_JobsHorizons', 'store_reports_UnfulfilledQuantities',
        'store_reports_ProductAvailableQuantity', 'store_reports_ProductAvailableQuantity1', 'store_reports_ChangeQuantity',
        'planning_reports_MaterialPlanning', 'planning_reports_WasteAndScrapByJobs', 'planning_reports_WasteAndScrapByTasks',
        'rack_reports_DurationPallets',
    );

    /**
     * Роли, които потребителят получава в инструментите за четене: негова роля => добавена роля.
     * Плановиците виждат цените на покупките, всички вътрешни - заданията (и в картона на артикула);
     * в уеб интерфейса правата не се променят
     */
    const ADDED_ROLES = array('planning' => 'seePricePurchase', 'powerUser' => 'jobSee');

    const RANKS = array('executive', 'officer', 'manager', 'ceo');

    const REFERENCE_ACTIONS = array('read', 'list', 'single');

    /**
     * Кешът на правата отпреди инструмента; null - не е отделян
     */
    protected static $savedRights = null;

    /**
     * Вложени инструменти: кешът се връща след външния
     */
    protected static $depth = 0;

    /**
     * Дали инструментът само чете - по един запис за всеки вложен инструмент
     */
    protected static $readOnly = array();

    /**
     * Добавените роли: {userId, saved - кешираните записи на потребителя отпреди тях, names}; null - няма
     */
    protected static $added = null;


    /**
     * Закача проверката към моделите; вика се при старта на всеки инструмент
     *
     * @param bool $readOnly - дали инструментът само чете; само четящият отваря нишката на заданието (виж grants())
     */
    public static function attach($readOnly = false)
    {
        $changed = self::$depth > 0 && end(self::$readOnly) !== $readOnly;
        self::$readOnly[] = $readOnly;
        if (self::$depth++ === 0) {
            self::isolateRightsCache();
        } elseif ($changed) {
            self::clearRightsCache();
        }
        self::syncRoles();
        static $attached = false;
        if (!$attached) {
            $plugins = cls::get('core_Plugins');
            // core_Users - за ролите от ADDED_ROLES
            foreach (array_merge(self::DOCUMENTS, self::LINKED, self::references(), array_keys(self::READ_ONLY), array('core_Users')) as $class) {
                if (cls::load($class, true)) $plugins->setPlugin($class, static::PLUGIN);
            }
            $attached = true;
        }
    }


    /**
     * Връща кеша на правата след инструмента
     */
    public static function restore()
    {
        $readOnly = array_pop(self::$readOnly);
        self::$depth = max(0, self::$depth - 1);
        if (self::$depth > 0) {
            if ($readOnly !== end(self::$readOnly)) self::clearRightsCache();
            self::syncRoles();

            return;
        }
        self::syncRoles();
        if (self::$savedRights === null) return;
        self::rightsCache()->setValue(null, self::$savedRights);
        self::$savedRights = null;
    }


    /**
     * Наличностите и производството, които се листват само в инструмент за четене
     *
     * @return array
     */
    public static function readOnlyListTypes()
    {
        if (end(self::$readOnly) !== true) return array();

        return array_keys(array_filter(self::READ_ONLY, function ($actions) {
            return in_array('list', $actions, true);
        }));
    }


    /**
     * Ролите, добавени на потребителя в текущия инструмент (виж ADDED_ROLES)
     *
     * @return array
     */
    public static function addedRoles()
    {
        return self::$added['names'] ?? array();
    }


    /**
     * Добавя ролите от ADDED_ROLES в инструмент за четене и ги маха извън него.
     * haveRole() чете ролите от записа на потребителя: aida_plg_ReadAccess ги добавя при четенето му (виж addRoles())
     */
    protected static function syncRoles()
    {
        $active = self::$depth > 0 && end(self::$readOnly) === true;
        if (!$active) {
            if (self::$added === null) return;
            // Кешираните записи с добавените роли се махат, връщат се отпреди инструмента
            $Users = cls::get('core_Users');
            $Users->_cachedRecords = self::withoutUser($Users->_cachedRecords, self::$added['userId']) + self::$added['saved'];
            self::$added = null;

            return;
        }
        if (self::$added !== null || !class_exists('core_Users')) return;
        $userId = (int) core_Users::getCurrent();
        if ($userId < 1) return;

        $roleIds = $names = array();
        foreach (self::ADDED_ROLES as $role => $added) {
            if (!core_Users::haveRole($role, $userId) || core_Users::haveRole($added, $userId)) continue;
            $roleId = core_Roles::fetchByName($added);
            if ($roleId) {
                $roleIds[$roleId] = $roleId;
                $names[] = $added;
            }
        }
        if (!$roleIds) return;

        // Общият кеш „роли => потребители“ се зарежда преди това, за да не влязат в него добавените роли
        core_Users::getRolesWithUsers();
        $Users = cls::get('core_Users');
        $cached = (array) ($Users->_cachedRecords ?? array());
        self::$added = array('userId' => $userId, 'roleIds' => $roleIds, 'names' => $names,
            'saved' => array_diff_key($cached, self::withoutUser($cached, $userId)));
        // Без кешираните записи на потребителя следващото четене минава през addRoles()
        $Users->_cachedRecords = self::withoutUser($cached, $userId);
    }


    /**
     * Добавените роли в прочетения запис на потребителя (вика го aida_plg_ReadAccess::on_AfterRead)
     */
    public static function addRoles($rec)
    {
        if (self::$added === null || !is_object($rec) || (int) ($rec->id ?? 0) !== self::$added['userId'] || !isset($rec->roles)) return;
        $rec->roles = keylist::fromArray(keylist::toArray($rec->roles) + self::$added['roleIds']);
    }


    /**
     * Кешираните записи без тези на потребителя (ключ "id|полета")
     */
    protected static function withoutUser($cached, $userId)
    {
        $prefix = $userId . '|';

        return array_filter((array) $cached, function ($key) use ($prefix) {
            return strpos((string) $key, $prefix) !== 0;
        }, ARRAY_FILTER_USE_KEY);
    }


    /**
     * Изпълнява без правата само за четене - за данни, които се пазят общо за всички инструменти
     */
    public static function withoutReadOnly($callback)
    {
        self::$readOnly[] = false;
        try {
            return call_user_func($callback);
        } finally {
            array_pop(self::$readOnly);
        }
    }


    /**
     * Правата в инструмента се смятат наново: кешът пази отказа от уеб интерфейса,
     * а разрешението на Аида не бива да остане след инструмента или да се запише за потребителя
     */
    protected static function isolateRightsCache()
    {
        $cache = self::rightsCache();
        if (!$cache) return;
        self::$savedRights = $cache->getValue();
        self::clearRightsCache();
    }


    /**
     * Празен кеш на правата в инструмента; и при смяна между четене и запис във вложен инструмент,
     * за да не остане разрешение от четенето
     */
    protected static function clearRightsCache()
    {
        $cache = self::rightsCache();
        if (!$cache) return;
        // Празният масив на потребителя спира и зареждането на записания му кеш
        $userId = core_Users::getCurrent();
        $cache->setValue(null, $userId > 0 ? array($userId => array()) : array());
    }


    /**
     * core_Manager::$cacheRights няма публичен достъп
     */
    protected static function rightsCache()
    {
        if (!class_exists('core_Manager', false) || !property_exists('core_Manager', 'cacheRights')) return null;
        $property = new ReflectionProperty('core_Manager', 'cacheRights');
        $property->setAccessible(true);

        return $property;
    }


    /**
     * Справочните модели - общите и тези от {пакет}_ReadReferences::getModels() във всички хранилища.
     * Файлът се намира по името си, без инициализиране; пакетът отваря само свои модели
     *
     * @return array
     */
    protected static function references()
    {
        static $references = null;
        if ($references === null) {
            $references = self::REFERENCES;
            foreach (array_keys(core_App::getRepos()) as $base) {
                foreach (glob("{$base}/*/ReadReferences.class.php") ?: array() as $file) {
                    $pack = basename(dirname($file));
                    $class = $pack . '_ReadReferences';
                    if (!cls::load($class, true)) continue;
                    foreach ($class::getModels() as $model) {
                        if (strpos($model, $pack . '_') === 0) $references[] = $model;
                    }
                }
            }
            $references = array_values(array_unique($references));
        }

        return $references;
    }


    /**
     * Дали инструментът може да чете записа по правилото за вътрешните потребители
     */
    public static function grants($mvc, $action, $rec = null, $userId = null)
    {
        if (!Mode::is('aiToolInvocation')) return false;
        $userId = $userId ?? core_Users::getCurrent();
        if ($userId < 1 || !in_array(core_Users::getRang($userId), self::RANKS, true)) return false;

        $class = $mvc->className ?? get_class($mvc);
        if (in_array($class, self::references(), true)) return in_array($action, self::REFERENCE_ACTIONS, true);
        // Заданието е и в READ_ONLY, и в DOCUMENTS: извън четенето остава разглеждането по хендлър
        if (isset(self::READ_ONLY[$class]) && end(self::$readOnly) === true && in_array($action, self::READ_ONLY[$class], true)) {
            // Без запис - дали видът изобщо се разглежда (list_types)
            if ($action !== 'single' || empty($rec) || !in_array($class, self::BY_RECORD, true)) return true;
        } elseif (!in_array($class, self::DOCUMENTS, true) && !in_array($class, self::LINKED, true)) {

            return false;
        }
        if ($action !== 'single' || empty($rec)) return false;

        $id = is_object($rec) ? ($rec->id ?? null) : $rec;
        if (empty($id)) return false;

        // Достъпът до нишка отключва и действия над документите ѝ (оттегляне, активиране), затова - само при четене
        if ($class === 'doc_Threads' && end(self::$readOnly) !== true) return false;

        // Нишките се проверяват при всеки документ в тях: решението за записа се пази за процеса на инструмента
        static $decided = array();
        // Запитването се решава различно при четене и при запис
        $key = $class . '|' . $id . (end(self::$readOnly) === true ? '|read' : '');
        if (!isset($decided[$key])) {
            $decided[$key] = self::grantsRec($mvc, $class, $id);
        }

        return $decided[$key];
    }


    /**
     * Дали записът се отваря по списъците; той се чете наново през ограниченията на Аида - секретните папки остават скрити
     */
    protected static function grantsRec($mvc, $class, $id)
    {
        // Справката се чете без данните си
        $rec = $mvc->fetch($id, $class === 'frame2_Reports' ? 'id,driverClass' : '*', false);
        if (empty($rec->id)) return false;
        if (in_array($class, self::DOCUMENTS, true)) return true;

        switch ($class) {
            // Картонът на контрагента без секретните; служителите са лични данни (в ядрото - само hrMaster)
            case 'crm_Companies':
                return ($rec->access ?? null) !== 'secret';

            case 'crm_Persons':
                $employees = crm_Groups::getIdFromSysId('employees');
                if ($employees && keylist::isIn($employees, $rec->groupList ?? null)) return false;
                if (crm_Profiles::fetchField(array("#personId = '[#1#]'", $rec->id), 'id')) return false;

                return ($rec->access ?? null) !== 'secret';

            // Операцията, линията и покупката са в своите папки; секретните папки са скрити от четенето на записа
            case 'planning_Tasks':
            case 'trans_Lines':
            case 'purchase_Purchases':
                return true;

            // Серията се чете, ако се чете източникът ѝ: значка на служител, ценови етикет без достъп до политиката
            // и етикет на документ от секретна папка остават скрити
            case 'label_Prints':
                if (empty($rec->classId) || empty($rec->objectId) || !cls::load($rec->classId, true)) return true;
                $Source = cls::get($rec->classId);
                $source = $Source->fetch($rec->objectId, '*', false);

                return !empty($source) && $Source->haveRightFor('single', $source);

            case 'frame2_Reports':
                return !empty($rec->driverClass) && in_array(cls::getClassName($rec->driverClass, true), self::REPORT_DRIVERS, true);

            // Нишката, която започва със задание: документите по него, вкл. файловата група; задание в нишката на
            // продажба не отваря продажбата
            case 'doc_Threads':
                return self::isJob($rec->firstContainerId ?? null);

            // Файловата група на заданието държи техническите му файлове
            case 'distro_Group':
                return self::isJob($rec->originId ?? null);

            // При четене - всяко запитване без секретните; иначе това, от което е направен артикул: описанието и файловете на клиента
            case 'marketing_Inquiries2':
                if (end(self::$readOnly) === true) return true;

                return !empty($rec->containerId)
                    && (bool) cls::get('cat_Products')->fetchField(array("#originId = '[#1#]' AND #state != 'rejected'", $rec->containerId), 'id');
        }

        return false;
    }


    /**
     * Дали контейнерът е на задание
     */
    protected static function isJob($containerId)
    {
        if (empty($containerId)) return false;
        $docClass = doc_Containers::fetchField($containerId, 'docClass');

        return $docClass && $docClass == core_Classes::getId('planning_Jobs');
    }
}
