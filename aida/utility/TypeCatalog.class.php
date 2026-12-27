<?php


/**
 * Каталогът на типовете: документите и моделите, които потребителят стига от менюто, и какво може с тях.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_TypeCatalog
{
    /**
     * Пакети и класове, които не се дават на модела: потребители, профили, системна администрация, AI,
     * търсачката, файловете и папките на документите (имат свои инструменти)
     */
    const DENIED_PREFIXES = array('core_', 'log_', 'ai_', 'llm_', 'crm_Profiles', 'doc_Search', 'doc_Files', 'doc_Folders');


    /**
     * Пакети, които не се дават през „Пакети“ (входа за пакетите без точка в менюто): потребители и права,
     * системните части на ядрото и документната система; системните пакети се познават по isSystem в Setup
     */
    const DENIED_PACKS = array(
        'core', 'remote',
        'log', 'help', 'ssh', 'editwatch', 'recently', 'status', 'pwa', 'fconv', 'oembed', 'refactor', 'ai', 'llm',
        'doc', 'doclog', 'docstatus', 'change',
    );


    /**
     * Роли, с които достъпът от менюто не се зачита
     */
    const ADMIN_ROLES = array('admin', 'debug');


    /**
     * Колко минути се пази каталогът на менюто
     */
    const CACHE_MINUTES = 10;


    /**
     * Типовете, които не се листват, ако инсталацията не е казала друго
     */
    const LARGE_TYPES = 'doc_Notes,doc_Comments,email_Incomings,email_Outgoings';


    /**
     * Какво добавя Аида към каталога, попълва се в самата инсталация: readOnlyTypes - функция за моделите, отворени само за
     * четене; withoutReadOnly - функция, която изпълнява без това четене; largeTypes - функция за големите типове;
     * masterTypes - моделите само за aiMaster
     *
     * @var array
     */
    public static $access = array();


    /**
     * Каталог като в интерфейса: admin и debug се зачитат (само за getAdminOnlyError())
     */
    protected static $withAdminRoles = false;


    /**
     * Типовете за records.getTypes
     *
     * @param string $kind   documents|records|all
     * @param string $search дума от класа, заглавието, шаблоните или менюто
     *
     * @return array
     */
    public static function getTypes($kind = 'all', $search = '')
    {
        $kind = in_array($kind, array('documents', 'records'), true) ? $kind : 'all';
        $search = mb_strtolower(str::utf2ascii(trim((string) $search)));
        aida_utility_Query::markListStage('menu');
        $menuTypes = self::getMenuTypes();

        $rows = array();
        if ($kind !== 'records') {
            aida_utility_Query::markListStage('documents');
            $templates = self::getTemplateNames();
            $classes = (array) core_Classes::getOptionsByInterface('doc_DocumentIntf');
            // Една заявка за актуалните непреведени заглавия и състояния, включително при студен кеш.
            if ($classes) {
                $query = core_Classes::getQuery();
                $query->in('id', array_keys($classes));
                $classes = $query->fetchAll("#state = 'active'", 'id,name,title');
            }
            foreach ($classes as $id => $cRec) {
                $className = $cRec->name ?? '';
                if ($className === '') continue;

                $title = (string) ($cRec->title ?? '');
                if (!empty($templates[$id])) {
                    $title .= ' · ' . implode(', ', $templates[$id]);
                }
                $row = array('type' => $className, 'title' => $title, 'kind' => 'document');
                if (isset($menuTypes[$className])) {
                    $row['menu'] = $menuTypes[$className]['menu'];
                }
                $rows[$className] = $row;
            }
        }

        if ($kind !== 'documents') {
            aida_utility_Query::markListStage('records');
            foreach ($menuTypes as $className => $info) {
                if ($info['isDocument'] || isset($rows[$className])) continue;
                $rows[$className] = array('type' => $className, 'title' => $info['title'], 'kind' => 'record',
                    'menu' => $info['menu'], 'titleOrig' => $info['titleOrig'] ?? '');
            }
        }

        if ($search !== '') {
            aida_utility_Query::markListStage('search');
            $rows = array_filter($rows, function ($row) use ($search) {
                // И по непреведеното заглавие - иначе при английски интерфейс „навла“ не намира нищо
                $haystack = mb_strtolower(str::utf2ascii($row['type'] . ' ' . $row['title'] . ' ' . ($row['titleOrig'] ?? '') . ' ' . ($row['menu'] ?? '')));

                return strpos($haystack, $search) !== false;
            });
        }
        // Правата за действията са скъпи. Проверяваме ги само за намерените типове, със същото меню.
        aida_utility_Query::markListStage('rights');
        foreach ($rows as $className => &$row) {
            if ($row['kind'] === 'document' && !cls::load($className, true)) {
                unset($rows[$className]);
                continue;
            }
            unset($row['titleOrig']);
            $canList = self::getMenuListBlock($className, $menuTypes) === null;
            $row['can'] = $row['kind'] === 'document' ? ($canList ? 'list, view' : 'view')
                : implode(', ', self::getRecordCapabilities($className, $canList));
        }
        unset($row);
        ksort($rows, SORT_STRING);
        aida_utility_Query::markListStage('format');

        return array_values($rows);
    }


    /**
     * Защо типът не може да се листва с records.find; null - може.
     * big - над 1 млн. записа: листва се само стеснен до един ключ (виж aida_utility_ListView::pinsIndexedKey())
     *
     * @param string $className
     *
     * @return string|null
     */
    public static function getListBlock($className)
    {
        $block = self::getMenuListBlock($className);
        if ($block !== null) return $block;

        return self::isBigTable($className) ? 'big' : null;
    }


    /** Размерът на таблицата ограничава самата заявка, но не променя възможността за листване. */
    protected static function getMenuListBlock($className, $menuTypes = null)
    {
        // Native filters record portal visits and clear notifications. Use the dedicated readers.
        if (in_array(strtolower($className), array('doc_threads', 'doc_containers', 'colab_threads'), true)) {
            return 'portal';
        }

        $menuTypes = $menuTypes ?? self::getMenuTypes();
        if (!isset($menuTypes[$className])) {

            return 'not_in_menu';
        }
        if (self::isListedLarge($className)) {

            return 'large';
        }
        return null;
    }


    /**
     * Дали типът се листва с records.find, поне стеснен
     */
    public static function canList($className)
    {
        return self::getMenuListBlock($className) === null;
    }


    /**
     * Защо типът не е запис, достъпен за четене, запис и изтриване; null - достъпен е
     *
     * @param string $className
     *
     * @return string|null
     */
    public static function getRecordBlock($className)
    {
        $menuTypes = self::getMenuTypes();
        if (!isset($menuTypes[$className])) {

            return 'not_in_menu';
        }

        return empty($menuTypes[$className]['isDocument']) ? null : 'document';
    }


    /**
     * Възможностите на тип запис за текущия потребител; edit и delete зависят и от записа
     *
     * @param string $className
     * @param bool $canList
     *
     * @return array
     */
    protected static function getRecordCapabilities($className, $canList)
    {
        $can = array();
        if ($canList) {
            $can[] = 'list';
        }
        $mvc = cls::get($className);
        foreach (array('view' => 'single', 'add' => 'add', 'edit' => 'edit', 'delete' => 'delete') as $name => $action) {
            if ($action === 'edit' ? (aida_utility_RecordAccess::getEditMode($mvc) !== null) : $mvc->haveRightFor($action)) {
                $can[] = $name;
            }
        }

        return $can;
    }


    /**
     * Голям ли е моделът: изрично посочен в настройките или с над 1 млн. записа
     *
     * @param string $className
     *
     * @return bool
     */
    public static function isLarge($className)
    {
        return self::isListedLarge($className) || self::isBigTable($className);
    }


    /**
     * plg_Search ползва само модела за физическия размер. getQuery() би изчислил правилата
     * за секретните папки още преди правата за лист и тавана за време на самото четене.
     */
    protected static function isBigTable($className)
    {
        return aida_utility_Query::isBigTable((object) array('mvc' => cls::get($className)));
    }


    /**
     * Изрично посочен в настройките като голям - търси се само с documents.search
     */
    protected static function isListedLarge($className)
    {
        $large = isset(self::$access['largeTypes']) ? call_user_func(self::$access['largeTypes']) : self::LARGE_TYPES;
        $large = arr::make(strtolower((string) $large), true);

        return isset($large[strtolower($className)]);
    }


    /**
     * Моделите, които потребителят стига от менюто и табовете: клас => menu, title, isDocument
     *
     * @return array
     */
    public static function getMenuTypes()
    {
        $types = self::getCachedTypes('listTabs3');

        // Наличностите и производството, които Аида чете в инструментите за четене
        foreach (isset(self::$access['readOnlyTypes']) ? call_user_func(self::$access['readOnlyTypes']) : array() as $className) {
            // Пакетът (сензорите напр.) може да не е инсталиран
            if (isset($types[$className]) || !core_Packs::isInstalled(strtok($className, '_')) || !cls::load($className, true)) continue;
            $mvc = cls::get($className);
            self::addType($mvc, tr('Само за четене от Аида||Read-only for Aida') . ' › ' . tr($mvc->title ?? $className), $types);
        }

        return $types;
    }


    /**
     * Моделите от менюто и табовете на текущия потребител, кеширани по потребител, език и роли
     *
     * @param string $key            ключ на кеша за режима
     * @param bool   $withAdminRoles като в интерфейса: и с admin/debug
     *
     * @return array
     */
    protected static function getCachedTypes($key, $withAdminRoles = false)
    {
        $userId = core_Users::getCurrent();
        $handler = md5($key . '|' . $userId . '|' . core_Lg::getCurrent() . '|' . core_Users::getRoles($userId));
        $types = core_Cache::get('aida_TypeCatalog', $handler);
        if (aida_utility_Query::$listTrace !== null && (aida_utility_Query::$listTrace->cache ?? 'none') === 'none') {
            aida_utility_Query::$listTrace->cache = is_array($types) ? 'hit' : 'miss';
        }
        if (!is_array($types)) {
            self::$withAdminRoles = $withAdminRoles;
            try {
                // Кешът е общ за всички инструменти, затова без четенето, което зависи от инструмента
                $collect = function () { return self::collectMenuTypes(); };
                $types = isset(self::$access['withoutReadOnly']) ? call_user_func(self::$access['withoutReadOnly'], $collect) : $collect();
            } finally {
                self::$withAdminRoles = false;
            }
            core_Cache::set('aida_TypeCatalog', $handler, $types, self::CACHE_MINUTES, array('bgerp_Menu', 'core_Roles', 'core_Packs'));
        }

        return $types;
    }


    /**
     * Моделите от менюто и табовете според ролите на потребителя
     *
     * @return array
     */
    protected static function collectMenuTypes()
    {
        $types = $visited = $menuPacks = array();
        foreach ((array) bgerp_Menu::getMenuObject() as $item) {
            $menuPacks[self::packOf($item->ctr ?? '')] = true;
            if (!self::isReachable($item->accessByRoles ?? '')) continue;
            $path = ($item->menuTr ?? tr($item->menu ?? '')) . ' › ' . ($item->subMenuTr ?? tr($item->subMenu ?? ''));
            self::collect($item->ctr ?? '', $path, $path, $types, $visited, 0);
        }
        self::collectPacks($menuPacks, $types, $visited);

        return $types;
    }


    /**
     * Входните точки на инсталираните пакети без клас в менюто - като точка „Пакети“, която е само за модела.
     * Без системните пакети и тези от DENIED_PACKS; достъпът е като за таб - не само с администраторска роля
     */
    protected static function collectPacks($menuPacks, &$types, &$visited)
    {
        $root = tr('Пакети||Packages');
        $query = core_Packs::getQuery();
        $query->where("#state = 'active'");
        $query->show('name, info, startCtr');
        while ($pRec = $query->fetch()) {
            $ctr = (string) ($pRec->startCtr ?? '');
            $pack = self::packOf($ctr);
            $name = (string) ($pRec->name ?? '');
            if ($pack === '' || isset($menuPacks[$pack]) || isset($menuPacks[strtolower($name)])) continue;
            if (self::isDeniedPack($pack) || !cls::load($ctr, true)) continue;

            $mvc = cls::get($ctr);
            if (!($mvc instanceof core_Manager) || !self::isReachable($mvc->getRequiredRoles('list'))) continue;

            $info = trim((string) ($pRec->info ?? ''));
            $path = $root . ' › ' . $name . ($info === '' ? '' : ' (' . tr($info) . ')');
            self::collect($ctr, $path, $path, $types, $visited, 0, true);
        }
    }


    /**
     * Пакетът на класа - префиксът до първата долна черта, с малки букви
     */
    protected static function packOf($className)
    {
        return is_string($className) ? strtolower(explode('_', trim($className))[0]) : '';
    }


    /**
     * Пакет, който не се дава през „Пакети“: системен (isSystem в Setup) или от DENIED_PACKS
     */
    protected static function isDeniedPack($pack)
    {
        if ($pack === '' || in_array($pack, self::DENIED_PACKS, true)) {

            return true;
        }
        $setup = $pack . '_Setup';

        return cls::load($setup, true) && !empty(cls::get($setup)->isSystem);
    }


    /**
     * Добавя класа и класовете от табовете на опаковките му (един слой надолу).
     * Пътят на таба е елементът от менюто и заглавието на таба - табовете на една опаковка са съседи.
     * При $fromPacks не се влиза в пакетите, които не се дават през „Пакети“
     */
    protected static function collect($ctr, $menuPath, $path, &$types, &$visited, $depth, $fromPacks = false)
    {
        if (!is_string($ctr) || $ctr === '' || isset($visited[$ctr]) || !cls::load($ctr, true)) return;
        if ($fromPacks && self::isDeniedPack(self::packOf($ctr))) return;
        $visited[$ctr] = true;

        $mvc = cls::get($ctr);
        self::addType($mvc, $path, $types);
        if ($depth > 1) return;

        foreach (arr::make($mvc->loadList ?? null, true) as $plgName) {
            if (!is_string($plgName) || !cls::load($plgName, true)) continue;
            $plg = cls::get($plgName);
            if (!($plg instanceof plg_ProtoWrapper) || ($plg instanceof cms_ExternalWrapper)) continue;

            $plg->description();
            foreach ((array) $plg->tabs as $caption => $tab) {
                $tabCtr = self::getListTabController((array) ($tab->url ?? array()));
                if ($tabCtr === null) continue;

                $roles = $tab->roles ?? 'user';
                if ($roles == 'user' && cls::load($tabCtr, true)) {
                    $roles = cls::get($tabCtr)->canList ?? 'user';
                }
                if (!self::isReachable($roles) || self::isDebugTab($caption)) continue;

                $tabPath = $menuPath . ' › ' . implode(' › ', array_map('tr', explode('->', (string) $caption)));
                self::collect($tabCtr, $menuPath, $tabPath, $types, $visited, $depth + 1, $fromPacks);
            }
        }
    }


    /**
     * Класът на листов таб. TAB() запазва и позиционните 0/1 до Ctr/Act, а листът може
     * да има филтри (напр. type=material). Те не са права и не стават defaults на формата:
     * каталогът е по клас, а листването и записът прилагат собствения конвейер на модела.
     * Не следваме записи, команди или адреси към друго приложение.
     */
    protected static function getListTabController($url)
    {
        $ctr = $url['Ctr'] ?? ($url[0] ?? null);
        $act = $url['Act'] ?? ($url[1] ?? '');
        if (!is_string($ctr) || $ctr === '' || !is_string($act)
            || !in_array(strtolower($act), array('', 'list', 'default'), true)) return null;
        if ((isset($url[0]) && $url[0] !== $ctr) || (isset($url[1]) && $url[1] !== $act)) return null;

        unset($url[0], $url[1], $url['Ctr'], $url['Act']);
        foreach ($url as $name => $value) {
            if (!is_string($name) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $name)
                || in_array(strtolower($name), array('id', 'cmd', 'app', 'ctr', 'act'), true)
                || !is_scalar($value)) return null;
        }

        return $ctr;
    }


    /**
     * Записва класа, ако е листван модел с таблица, разрешен и потребителят може да го листва
     */
    protected static function addType($mvc, $path, &$types)
    {
        $className = cls::getClassName($mvc);
        if (isset($types[$className]) || !($mvc instanceof core_Manager) || empty($mvc->dbTableName) || self::isDenied($className)) return;
        if (!$mvc->haveRightFor('list')) return;

        $title = (string) ($mvc->title ?? '');
        $types[$className] = array(
            'menu'       => $path,
            'title'      => $title === '' ? $className : tr($title),
            'titleOrig'  => $title,
            'isDocument' => cls::haveInterface('doc_DocumentIntf', $mvc),
        );
    }


    /**
     * Класът не се дава на модела; моделите от masterTypes - само на aiMaster
     */
    protected static function isDenied($className)
    {
        if (in_array($className, self::$access['masterTypes'] ?? array(), true)) {

            return !haveRole('aiMaster');
        }
        foreach (self::DENIED_PREFIXES as $prefix) {
            if (strpos($className, $prefix) === 0) {

                return true;
            }
        }

        return false;
    }


    /**
     * Таб от групата „Дебъг“ на опаковката - служебен, дори когато е разрешен на ceo
     */
    protected static function isDebugTab($caption)
    {
        $group = mb_strtolower(trim(explode('->', (string) $caption)[0]));

        return in_array($group, array('дебъг', 'debug'), true);
    }


    /**
     * Достъпът не бива да зависи само от администраторска или дебъг роля
     * (освен при каталога на интерфейса - виж getAdminOnlyError())
     *
     * @param string $roles keylist с id-та или изброени роли
     *
     * @return bool
     */
    protected static function isReachable($roles)
    {
        $names = self::roleNames($roles);
        if (!self::$withAdminRoles) {
            $names = array_diff($names, self::ADMIN_ROLES);
        }

        return countR($names) && haveRole(implode(',', $names));
    }


    /**
     * Имената на ролите от keylist с id-та или от изброени роли
     *
     * @param string $roles
     *
     * @return array
     */
    protected static function roleNames($roles)
    {
        if (keylist::isKeylist($roles)) {
            $names = array();
            foreach (keylist::toArray($roles) as $roleId) {
                $names[] = core_Roles::fetchField($roleId, 'role');
            }
        } else {
            $names = arr::make($roles);
        }

        return array_values(array_filter(array_map('trim', $names), 'strlen'));
    }


    /**
     * Грешката за тип, който потребителят стига в интерфейса само с admin или debug, а Аида не ги зачита;
     * null - типът е в каталога или и в интерфейса не се стига
     *
     * @param string $className
     *
     * @return string|null
     */
    public static function getAdminOnlyError($className)
    {
        if (isset(self::getMenuTypes()[$className]) || !haveRole(implode(',', self::ADMIN_ROLES))) {

            return null;
        }
        if (!isset(self::getCachedTypes('listTabsAdmin3', true)[$className])) {

            return null;
        }
        $roles = array_diff(self::roleNames(cls::get($className)->getRequiredRoles('list')), self::ADMIN_ROLES);

        return "{$className} is open to the executing user only through the admin or debug role, which Aida does not use. "
            . (countR($roles) ? 'Aida reaches it when the user also has one of these roles: ' . implode(', ', $roles) . '.' : 'No other role opens it to Aida.');
    }


    /**
     * Имената на активните шаблони по клас на документа
     *
     * @return array classId => [name, ...]
     */
    protected static function getTemplateNames()
    {
        $res = array();
        $query = doc_TplManager::getQuery();
        $query->where("#state = 'active'");
        $query->show('docClassId, name');
        $query->selectOnReplica();
        while ($rec = $query->fetch()) {
            $res[$rec->docClassId][] = $rec->name;
        }

        return $res;
    }
}
