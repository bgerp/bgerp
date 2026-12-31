<?php


/**
 * Клас 'core_Manager' - Дефиниране и web-управление на таблица от db
 *
 *
 * @category  ef
 * @package   core
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 *
 * @method renderWrapping(core_ET|string|null &$tpl=NULL, $data = NULL)
 */
class core_Manager extends core_Mvc
{
    /****************************************************************************************
     *                                                                                      *
     *        ОПИСАТЕЛНА ЧАСТ                                                               *
     *                                                                                      *
     ****************************************************************************************/
    
    /**
     * Какви интерфейси поддържа този мениджър
     */
    public $interfaces = 'core_ManagerIntf';
    
    
    /**
     * Заглавие на мениджъра
     */
    public $title = '?Мениджър?';
    
    
    /**
     * Заглавие на единичния обект
     */
    public $singleTitle = '?Обект?';
    
    
    /**
     * Икона на единичния обект
     */
    public $singleIcon = 'img/16/page_white_text.png';
    
    
    /**
     * По подразбиране колко резултата да показва на страница
     */
    public $listItemsPerPage = 20;


    /**
     * Редове текст в клетка в тема v2. '*' е обща стойност за модела,
     * true ползва viewrows на типа, 0 изключва свиването на колоната.
     */
    public $listCellRows = array();
    
    
    /**
     * Колко дни да пазим логовете за този клас?
     */
    public static $logKeepDays = 7;
    

    /**
     * Ке за правата на достъп до обектите
     */
    private static $cacheRights = array();


    /**
     * Временно изпълнение на заявките към основната база
     */
    private static $replicaDisabled = false;


    /**
     * DB обектите, включени чрез forceReplica(); всеки мениджър има собствен адаптер
     */
    private static $replicaDbs = array();


    /**
     * Дали тежките заявки на списъка (страниране, броене и записи) да се изпълняват на репликата.
     * Записите по време на листването остават в основната база.
     */
    public $listOnReplica = false;


    /**
     * Време за кеширане на правата към обекта
     */
    public $cacheRightsDuration = 0;
    

    /**
     * Кой линк от главното меню на страницата да бъде засветен?
     */
    public $menuPage = false;
    

    /**
     * Кой таб-контрол е зареден?
     */
    public $tabControl = false;
    
    
    /**
     * Кой таб от таб-контрола (ако има) да бъде засветен?
     *
     * @var string|FALSE
     */
    public $currentTab = false;
    
    
    /**
     * Кои роли имат пълни права за този мениджър?
     */
    public $canAdmin = 'admin';
    
    
    /**
     * Дали в листовия изглед да се показва бутона за добавяне
     */
    public $listAddBtn = true;


    /**
     *
     */
    public $canEditsysdata;


    /**
     *
     */
    public $canDeletesysdata;


    /**
     *
     */
    public $searchInputField;


    /**
     *
     */
    public $doWithSelected;


    /**
     *
     */
    public $lastFetchedRec;


    /**
     *
     */
    public $canUsertranslate;


    /**
     *
     */
    public $updateExistingStateOnImport;


    /**
     * Дали в листовия изглед да се показват заглавията на колоните на таблицата
     */
    public $listTableHideHeaders = false;


    /**
     * Допълнителен(ни) CSS клас(ове), добавяни към 'listTopContainer' в
     * renderListLayout_()/renderDetailLayout_() - за да може конкретен
     * мениджър/детайл да променя оформлението на този див без да
     * override-ва целия рендер.
     */
    public $listTopContainerHtmlClass;


    /****************************************************************************************
     *                                                                                      *
     *       ПРЕДЕФИНИРАНИ ДЕЙСТВИЯ (ЕКШЪНИ) НА МЕНИДЖЪРА                                   *
     *                                                                                      *
     ****************************************************************************************/
    
    
    /**
     * Конструктора на таблицата. По подразбиране работи със singleton
     * адаптор за база данни на име "db". Разчита, че адапторът
     * е вече свързан към базата.
     */
    public function init($params = array())
    {
        parent::init($params);
        $this->declareInterface('core_ManagerIntf');
    }


    /**
     * Помощна функция, която форсира използване на репликата (друга БД)
     *
     * @param string $clsName
     *
     * @return void
     */
    public function forceReplica($clsName = null)
    {
        if (!$clsName) {
            $DC = $this;
        } else {
            $DC = cls::get($clsName);
        }

        $this->fields = $DC->fields;
        $this->dbTableName = $DC->dbTableName;
        $this->dbIndexes = $DC->dbIndexes;
        $target = defined('SEARCH_DB_HOST') ? 'host=' . SEARCH_DB_HOST . ' db=' . (defined('SEARCH_DB_NAME') ? SEARCH_DB_NAME : 'unknown') : 'not-configured';
        $timer = 'DB::forceReplica() [' . $target . ']';
        $started = DEBUG::getExecutionTime();
        $status = 'error';
        DEBUG::startTimer($timer);
        DEBUG::log('forceReplica() BEGIN [' . $target . '] caller=' . get_class($this) . ' current=[' . $this->db->getDebugConnectionLabel() . ']');
        try {
            if (self::$replicaDisabled) {
                $status = 'disabled';
                return;
            }
            $status = 'not-configured';
            if (defined('SEARCH_DB_HOST')) {
                $status = 'error';
                $error = core_App::isReplicationOK();
                if (!empty($error)) {
                    $status = 'unavailable';
                    if (false === core_Cache::get($this->title, 'Report_Replica')) {
                        // Ако започва с 4151 да е logNotice
                        if (strpos($error, '4151') === 0) {
                            $this->logNotice("Replica: " . $error);
                        } else {
                            $this->logWarning("Replica: " . $error);
                        }

                        core_Cache::set($this->title, 'Report_Replica', $error, 10);
                        // todo: да праща signal msg на админа
                    }
                    if (strpos($error, '1040:') === 0 && Mode::is('stopOnReplicaOverload')) {
                        throw new RuntimeException('Search replica is busy (1040: Too many connections). Try again later.', 1040);
                    }
                } else {
                    if (!isset($this->db->__origDbName)) {
                        $this->db->__origDbName = $this->db->dbName;
                        $this->db->__origDbPass = $this->db->dbPass ?? null;
                        $this->db->__origDbUser = $this->db->dbUser;
                        $this->db->__origDbHost = $this->db->dbHost;
                    }

                    $this->db->dbName = SEARCH_DB_NAME;
                    $this->db->dbPass = SEARCH_DB_PASS;
                    $this->db->dbUser = SEARCH_DB_USER;
                    $this->db->dbHost = SEARCH_DB_HOST;
                    $this->db->dbRole = 'replica';
                    $this->db->replicaOwner = self::getReplicaCaller($this);
                    self::$replicaDbs[spl_object_hash($this->db)] = $this->db;
                    $status = 'selected';
                }
            }
        } finally {
            DEBUG::stopTimer($timer);
            DEBUG::log(sprintf('forceReplica() END status=%s duration=%.5fs current=[%s]',
                $status, DEBUG::getExecutionTime() - $started, $this->db->getDebugConnectionLabel()));
        }
    }


    /**
     * Помощна функция, която спира форсираното използване на репликата (друга БД)
     *
     * @param string $clsName
     *
     * @return void
     */
    public function unforceReplica($clsName = null)
    {
        if (self::$replicaDisabled) {
            return;
        }
        if (!$clsName) {
            $DC = $this;
        } else {
            $DC = cls::get($clsName);
        }

        if (defined('SEARCH_DB_HOST')) {
            $previousConnection = $this->db->getDebugConnectionLabel();
            if ($this->db->restorePrimary()) {
                DEBUG::log('unforceReplica() [' . $previousConnection . '] -> [' . $this->db->getDebugConnectionLabel() . ']');
            }
        }
        unset(self::$replicaDbs[spl_object_hash($this->db)]);
    }


    /**
     * Мястото в кода, от което е включена репликата - за доклада при пропуснато връщане
     *
     * @param core_Manager $mvc
     *
     * @return string
     */
    protected static function getReplicaCaller($mvc)
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8) as $frame) {
            $file = $frame['file'] ?? '';
            if ($file !== '' && $file !== __FILE__ && $file !== __DIR__ . '/Query.class.php') {

                return get_class($mvc) . ' @ ' . $file . ':' . ($frame['line'] ?? 0);
            }
        }

        return get_class($mvc);
    }


    /**
     * Изпълнява подадения код на репликата и връща връзката към основната база
     *
     * @param callable $callback
     *
     * @return mixed
     */
    public function callOnReplica($callback)
    {
        // При вложено извикване връзката се владее от външния блок - вътрешният само я ползва,
        // иначе неговият unforceReplica() би върнал външния код на основната база
        if (self::$replicaDisabled || isset($this->db->__origDbName)) {

            return call_user_func($callback);
        }

        try {
            $this->forceReplica();

            return call_user_func($callback);
        } finally {
            $this->unforceReplica();
        }
    }


    /**
     * Изпълнява подадения код в основната база, включително вложени заявки към репликата
     *
     * @param callable $callback
     *
     * @return mixed
     */
    public static function callWithoutReplica($callback)
    {
        $wasDisabled = self::$replicaDisabled;
        $suspended = array();
        self::$replicaDisabled = true;

        try {
            foreach (self::$replicaDbs as $key => $db) {
                if ($db->dbRole !== 'replica') {
                    continue;
                }
                expect(isset($db->__origDbName, $db->__origDbUser, $db->__origDbHost), 'Липсват данни за основната база');
                $config = array('dbRole' => $db->dbRole, 'replicaOwner' => $db->replicaOwner);
                foreach (array('dbName', 'dbUser', 'dbPass', 'dbHost') as $field) {
                    $config[$field] = $db->{$field} ?? null;
                    $originalField = '__orig' . ucfirst($field);
                    $db->{$field} = $db->{$originalField} ?? null;
                }
                $suspended[$key] = array($db, $config);
                $db->dbRole = 'primary';
                $db->replicaOwner = null;
                DEBUG::log('callWithoutReplica() BEGIN current=[' . $db->getDebugConnectionLabel() . ']');
            }

            return call_user_func($callback);
        } finally {
            self::$replicaDisabled = $wasDisabled;
            foreach ($suspended as list($db, $config)) {
                foreach ($config as $field => $value) {
                    $db->{$field} = $value;
                }
                DEBUG::log('callWithoutReplica() END current=[' . $db->getDebugConnectionLabel() . ']');
            }
        }
    }


    /**
     * Връща линк към подадения обект
     *
     * @param int $objId
     *
     * @return core_ET
     */
    public static function getLinkForObject($objId)
    {
        $me = get_called_class();
        $inst = cls::get($me);
        
        if ($objId) {
            $title = $inst->getTitleForId($objId);
        } else {
            $title = $inst->className;
        }

        if (!trim($title ?? '')) {
            $title = $inst->title;
            if ($objId) {
                $title .= ' №' . $objId;
            }
        }

        if (!trim($title ?? '')) {
            $title = '????????';
        }
        
        $linkArr = array();
        
        if ($inst->haveRightFor('list', $objId)) {
            $linkArr = array(get_called_class(), 'list', $objId);
        }
        
        $link = ht::createLink($title, $linkArr);
        
        return $link;
    }
    
    
    /**
     * Изпълнява заявка за листов изглед на страница от модела
     */
    public function act_List()
    {
        // Ако печатаме, задаваме 'printing'
        if (Request::get('Print')) {
            Mode::set('printing');
        }
        
        // Проверяваме дали потребителя може да вижда списък с тези записи
        $this->requireRightFor('list');
        
        // Създаваме обекта $data
        $data = new stdClass();
        $data->action = 'list';
        
        $data->ListId = Request::get('id', 'int');

        $data->query = $this->getQuery();

        // Тежките заявки на списъка - на репликата; копията на заявката наследяват флага
        $data->query->onReplica = !empty($this->listOnReplica);
        
        // Подготвяме полетата за показване
        $this->prepareListFields($data);
        
        // Подготвяме формата за филтриране
        $this->prepareListFilter($data);

        if (core_ListSettings::enabled($this)) {
            $data->listPreferences = core_ListSettings::load($this);
        }
        
        // Подготвяме заявката за резюме/обощение
        $this->prepareListSummary($data);
        
        // Подготвяме навигацията по страници
        $this->prepareListPager($data);
        
        // Подготвяме записите за таблицата
        $this->prepareListRecs($data);
        
        // Подготвяме редовете на таблицата
        $this->prepareListRows($data);
        
        // Подготвяме заглавието на таблицата
        $this->prepareListTitle($data);
        
        // Подготвяме лентата с инструменти
        $this->prepareListToolbar($data);
        
        // Рендираме изгледа
        $tpl = $this->renderList($data);
        
        // Опаковаме изгледа
        $tpl = $this->renderWrapping($tpl, $data);
        
        if (!Request::get('ajax_mode')) {
            // Обвивката на страницата вижда приложения филтър на основния списък,
            // включително запомнените стойности и тези по подразбиране.
            Mode::set('pageListFilter', $data->listFilter ?? null);

            // Записваме, че потребителя е разглеждал този списък
            $this->logInAct('Листване', null, 'read');
        }
        
        return $tpl;
    }
    
    
    /**
     * Лични настройки на основния списък.
     */
    public function act_ListSettings()
    {
        $this->requireRightFor('list');
        expect(core_ListSettings::enabled($this));

        return core_ListSettings::edit($this);
    }


    /**
     * Действие по подразбиране. Ако не се предефинира метода,
     * редиректва към табличното показване на мениджъра
     */
    public function act_Default()
    {
        if (!isset($this->dbTableName) || !strlen(trim($this->dbTableName)) || !trim($this->dbTableName)) {
            $res = $this->renderWrapping('<h2>Този модел няма таблица</h2>');
        } else {
            $res = $this->act_List();
        }
        
        return $res;
    }
    
    
    /**
     * Показва формата за редактиране
     */
    public function act_Edit()
    {
        return $this->act_Manage();
    }
    
    
    /**
     * Показва формата за добавяне
     */
    public function act_Add()
    {
        return $this->act_Manage();
    }
    
    
    /**
     * Записва данните от редактирането или добавянето
     */
    public function act_Save()
    {
        return $this->act_Manage();
    }
    
    
    /**
     * Изтрива записа с указаното id
     */
    public function act_Delete()
    {
        $data = new stdClass();
        
        $data->cmd = 'delete';
        
        $this->prepareRetUrl($data);
        
        $this->requireRightFor($data->cmd, null, null, $data->retUrl);
        
        expect(Request::isConfirmed());
        
        expect(
            $data->id = Request::get('id', 'int'),
            'Липсва id на записа за изтриване'
        );
        
        expect(
            
            $data->rec = $this->fetch($data->id),
            'Некоректно id на записа за изтриване'
        
        );
        
        // Дали имаме права за това действие към този запис?
        $this->requireRightFor($data->cmd, $data->rec, null, $data->retUrl);
        
        $this->logInAct('Изтриване', $data->id);
        
        $this->delete($data->id);
        
        return new Redirect($data->retUrl);
    }
    
    
    /**
     * Действие (екшън) за добавяне и редактиране на запис от модела
     */
    public function act_Manage()
    {
        // Експериментално: Трябва да има поне 1 от тези 2 роли
        if (!$this->haveRightFor('Edit')) {
            $this->requireRightFor('Add');
        }
        
        $data = new stdClass();
        
        $data->action = 'manage';
        
        // Създаване и подготвяне на формата
        $this->prepareEditForm($data);
        
        // Подготвяме адреса за връщане, ако потребителя не е логнат.
        // Ресурса, който ще се зареди след логване обикновено е страницата,
        // от която се извиква екшън-а act_Manage
        $retUrl = getRetUrl();
        
        // Определяме, какво действие се опитваме да направим
        $data->cmd = isset($data->form->rec->id) ? 'Edit' : 'Add';
        
        // Очакваме до този момент във формата да няма грешки
        $fieldsH = $this->selectFields("#input == 'hidden'");
        
        expect(!$data->form->gotErrors(array_keys($fieldsH)), 'Има грешки в silent полетата на формата', $data->form->errors ?? null);
        
        // Дали имаме права за това действие към този запис?
        $this->requireRightFor($data->cmd, $data->form->rec, null, $retUrl);
        
        // Зареждаме формата
        $data->form->input();
        
        $rec = &$data->form->rec;
        
        // Проверка дали входните данни са уникални
        if ($rec) {
            $fields = null;
            if ($data->form->isSubmitted() && !$this->isUnique($rec, $fields)) {
                $data->form->setError($fields, 'Вече съществува запис със същите данни');
            }
        }
        
        // Генерираме събитие в $this, след въвеждането на формата
        $this->invoke('AfterInputEditForm', array($data->form));
        
        // Дали имаме права за това действие към този запис?
        $this->requireRightFor($data->cmd, $rec, null, $retUrl);
        
        // Ако формата е успешно изпратена - запис, лог, редирект
        if ($data->form->isSubmitted()) {
            
            // Записваме данните
            $id = $this->save($rec);
            
            $msg = ($data->cmd == 'Add') ? 'Създаване' : 'Редактиране';
            
            $this->logInAct($msg, $rec);
            
            // Подготвяме адреса, към който трябва да редиректнем,
            // при успешно записване на данните от формата
            $this->prepareRetUrl($data, $id);
            
            // Редиректваме към предварително установения адрес
            return new Redirect($data->retUrl);
        }
        
        // Подготвяме адреса, към който трябва да редиректнем,
        // при успешно записване на данните от формата
        $this->prepareRetUrl($data);
        
        
        // Подготвяме лентата с инструменти на формата
        $this->prepareEditToolbar($data);
        
        // Подготвяме заглавието на формата
        $this->prepareEditTitle($data);
        
        // Получаваме изгледа на формата
        $tpl = $data->form->renderHtml();
        $this->invoke('AfterRenderPrepareEditForm', array($tpl, $data->form));
        core_Form::preventDoubleSubmission($tpl, $data->form);
        
        // Опаковаме изгледа
        $tpl = $this->renderWrapping($tpl, $data);

        return $tpl;
    }
    
    
    /**
     * Подготвя заглавието на формата
     */
    public function prepareEditTitle_($data)
    {
        setPartIfNot($data, 'title', $this->title);
        $data->form->title = (!empty($data->form->rec->id) ? 'Редактиране' : 'Добавяне') . ' на запис' .
                '|*' . ($this->title ? ' |в|* ' . '"' . tr($data->title) . '"' : '');
    }
    
    
    /**
     * Логва действието
     *
     * @param string            $msg
     * @param NULL|stdClass|int $rec
     * @param string            $type
     */
    public function logInAct($msg, $rec = null, $type = 'write')
    {
        if (is_numeric($rec)) {
            $rec = $this->fetch($rec);
        }
        
        $id = null;
        
        if ($rec) {
            $id = $rec->id ?? null;
        }
        if ($type == 'write') {
            $this->logWrite($msg, $id);
        } else {
            $this->logRead($msg, $id);
        }
    }
    
    
    /**
     * Начално установяване на мениджъра
     */
    public function act_SetupMVC()
    {
        $tpl = new ET(parent::act_SetupMVC());
        
        $tpl = $this->renderWrapping($tpl);
        
        return $tpl;
    }
    
    /****************************************************************************************
     *                                                                                      *
     *   РАБОТА С МОДЕЛИТЕ. ПОДГОТОВКА НА ДАННИ                                             *
     *                                                                                      *
     ****************************************************************************************/
    
    
    /**
     * Подготвя полетата (колоните) които ще се показват
     */
    public function prepareListFields_(&$data)
    {
        if (isset($data->listFields)) {
            $data->listFields = arr::make($data->listFields, true);
        } elseif (isset($this->listFields)) {
            
            // Ако са зададени $this->listFields използваме ги тях за колони
            $data->listFields = arr::make($this->listFields, true);
        } else {
            
            // Използваме за колони, всички полета, които не са означени с column = 'none'
            $fields = $this->selectFields("#column != 'none'");
            
            if (countR($fields)) {
                foreach ($fields as $name => $fld) {
                    $data->listFields[$name] = $fld->caption;
                }
            }
        }
        
        if (countR($data->listFields ?? null)) {
            if (haveRole('debug') && haveRole('admin')) {
                if (Request::get('debugSearchKeywords')) {
                    $data->listFields['searchKeywords'] = 'Ключови думи';
                }

                if (Request::get('debugShowAll')) {
                    // Използваме за колони, всички полета, които не са означени с column = 'none'
                    $fields = $this->selectFields();
                    if (countR($fields)) {
                        foreach ($fields as $name => $fld) {
                            $data->listFields[$name] = $fld->caption;
                        }
                    }
                }
            }

            // Ако титлата съвпада с името на полето, вадим името от caption
            foreach ($data->listFields as $field => $caption) {
                if (($field == $caption) && !empty($this->fields[$field]) && ($this->fields[$field]->caption ?? null)) {
                    $data->listFields[$field] = $this->fields[$field]->caption;
                }
            }
        }
        
        return $data;
    }


    /**
     * Подготвя формата за филтриране
     */
    public function prepareListFilter($data)
    {
        $data = parent::prepareListFilter($data);

        if ($data && ($data->listFields ?? null)) {
            $data->listFields = arr::make($data->listFields);

            if (!empty($data->query) && !empty($data->listFields) && isset($data->listFields['id'])) {
                $data->query->orderBy('id', 'ASC');
            }
        }

        return $data;
    }
    
    
    /**
     * Подготвя формата за филтриране
     */
    public function prepareListFilter_($data)
    {
        if (empty($data->listFilter)) {
            $formParams = array(
                'method' => 'GET',
                'toolbar' => ht::createSbBtn('Филтър')
            );
            $data->listFilter = $this->getForm($formParams);
            $mf = $data->listFilter->selectFields('#mandatory');
            foreach ($mf as $name => $field) {
                $data->listFilter->setField($name, array('mandatory' => null));
            }
        }
        
        if (!empty($data->ListId)) {
            $data->query->where($data->ListId);
        }
        
        return $data;
    }


    /**
     * Подготовка на филтър формата
     *
     * @param core_Mvc $mvc
     * @param StdClass $data
     */
    protected static function on_BeforeRenderListFilter($mvc, &$res, &$data)
    {
        // Най-накрая ще се премахват от лист филтъра полетата от тип енум/кей/кейлист/сет
        // без опции или с налични само една
        if(isset($data->listFilter)){
            core_Debug::startTimer('HIDE_EMPTY_OPTIONS');
            $showFields = arr::make($data->listFilter->showFields ?? null, true);

            foreach ($showFields as $name) {
                core_Debug::startTimer("HIDE_EMPTY_OPTIONS_{$name}");
                $Type = $data->listFilter->getField($name);

                if (in_array($Type->input ?? null, array('hidden', 'none')) || ($Type->alwaysShowInListFilter ?? null)) {
                    core_Debug::stopTimer("HIDE_EMPTY_OPTIONS_{$name}");
                    continue;
                }

                // Как ще се показва полето се кешира за час, защото за да се определи, трябва да се
                // подготвят опциите му. В манипулатора влизат и параметрите на типа, текущия потребител
                // и езика, защото опциите на някои полета се ограничават спрямо тях
                $typeParams = array();
                foreach ((array) $Type->type->params as $pName => $pValue) {
                    $typeParams[$pName] = is_object($pValue) ? get_class($pValue) : $pValue;
                }
                $cacheHandler = md5($mvc->className . '|' . $name . '|' . get_class($Type->type) . '|' . serialize($typeParams) . '|' . core_Users::getCurrent() . '|' . core_Lg::getCurrent());

                // Кешът зависи от самия модел, но и от модела, от който идват опциите на полето
                // (key/keylist сочат към чужд модел) - иначе промяна в него нямаше да се усети
                $depends = array($mvc);
                $optionsMvc = $Type->type->params['mvc'] ?? null;
                if (!empty($optionsMvc) && (is_object($optionsMvc) || cls::load($optionsMvc, true))) {
                    $OptionsMvc = cls::get($optionsMvc);
                    if (($OptionsMvc instanceof core_Mvc) && $OptionsMvc->className != $mvc->className) {
                        $depends[] = $OptionsMvc;
                    }
                }

                $input = core_Cache::get('listFilterOpt', $cacheHandler, 600, $depends);

                if ($input === false) {
                    $options = array();
                    $hasError = false;

                    try {
                        // Обхождат се всички полета от тип енум/кей/кейлист/сет и се намират наличните за избор опции
                        $skip = true;
                        if ($Type->type instanceof type_Enum || $Type->type instanceof type_Key) {
                            if (method_exists($Type->type, 'prepareOptions')) {
                                $options = $Type->type->prepareOptions();
                            } else {
                                $options = $Type->type->options;
                            }

                            $skip = isset($Type->type->params['allowEmpty']) && isset($options['']);
                        } elseif ($Type->type instanceof type_Keylist) {
                            $options = $Type->type->getSuggestions();
                            $skip = false;
                        } elseif ($Type->type instanceof type_Set) {
                            $options = $Type->type->suggestions;
                            $skip = false;
                        }
                    } catch (core_exception_Redirect $t) {
                        throw $t;
                    } catch (Exception $t) {
                        $hasError = true;
                        wp('Грешка при подготовка на опциите за филтъра', $Type, $showFields, $name, $mvc);
                    } catch (Error $t) {
                        $hasError = true;
                        wp('Грешка при подготовка на опциите за филтъра', $Type, $showFields, $name, $mvc);
                    } catch (Throwable $t) {
                        $hasError = true;
                        wp('Грешка при подготовка на опциите за филтъра', $Type, $showFields, $name, $mvc);
                    }

                    if ($skip) {
                        $input = 'show';
                    } else {
                        unset($options[''], $options[' ']);

                        // Ако има само една опция или няма - няма да се показва полето във филтъра
                        $count = countR($options);
                        $input = ($count == 1) ? 'hidden' : (($count == 0) ? 'none' : 'show');
                    }

                    // При грешка резултатът не се кешира, за да се опита пак на следващия хит
                    if (!$hasError) {
                        core_Cache::set('listFilterOpt', $cacheHandler, $input, 600, $depends);
                    }
                }

                if ($input != 'show') {
                    unset($showFields[$name]);
                    $data->listFilter->setField($name, "input={$input}");
                }
                core_Debug::stopTimer("HIDE_EMPTY_OPTIONS_{$name}");
            }

            $data->listFilter->showFields = implode(',', $showFields);
            core_Debug::stopTimer('HIDE_EMPTY_OPTIONS');
        }
    }


    /**
     * Рендира заявката за създаване на резюме
     */
    public function prepareListSummary_(&$data)
    {
        // Ако има заявка
        if (!empty($data->query)) {
            
            // Ако няма обощени
            if (!($data->listSummary ?? null)) {
                
                // Създаваме обекта
                $data->listSummary = new stdClass();
            }
            
            // Ако няма заявка за резюме
            if (!($data->listSummary->query ?? null)) {
                
                // Клонираме заявката
                $data->listSummary->query = clone $data->query;
            }

            setPartIfNot($data->listSummary, 'mvc', clone $this);
        }
    }
    
    
    /**
     * Подготвя навигацията по страници
     */
    public function prepareListPager_(&$data)
    {
        // Изгледи като Гант и планирането по машина зареждат целия набор наведнъж.
        if (isset($data->listPreferences) && $this->listItemsPerPage > 1000 && empty($data->fixedPageSize)) {
            $data->fixedPageSize = $this->listItemsPerPage;
        }
        $perPage = Request::get('PerPage', 'int');
        if ($perPage <= 0 || $perPage > 1000) {
            $perPage = $data->fixedPageSize ?? $this->listItemsPerPage;
            if ($perPage && empty($data->fixedPageSize) && !empty($data->listPreferences['perPage'])) {
                $perPage = $data->listPreferences['perPage'];
                $data->useExactPaging = true;
            }
        }
        setPartIfNot($data, 'useExactPaging', $this->useExactPaging ?? null, false);
        if ($perPage) {
            $data->pager = & cls::get('core_Pager', array('pageVar' => $data->pageVar ?? null, 'exactPaging' => $data->useExactPaging ?? null));
            $data->pager->itemsPerPage = $perPage;
            if (isset($data->rec->id)) {
                $data->pager->setPageVar($this->className, $data->rec->id);
            } else {
                $data->pager->setPageVar($this->className);
            }
        }
        
        return $data;
    }
    
    
    /**
     * Подготвя лентата с инструменти за табличния изглед
     */
    public function prepareListToolbar_(&$data)
    {
        $data->toolbar = cls::get('core_Toolbar');
        
        if ($this->haveRightFor('add') && $this->listAddBtn !== false) {
            $data->toolbar->addBtn(
                'Нов запис',
                array(
                    $this,
                    'add'
                ),
                'id=btnAdd',
                'ef_icon = img/16/star_2.png,title=Създаване на нов запис'
            );
        }
        
        return $data;
    }
    
    
    /**
     * Подготвя заглавието на таблицата
     */
    public function prepareListTitle_(&$data)
    {
        setPartIfNot($data, 'title', $this->title);

        if (!empty($data->ListId)) {
            $data->title = "Резултати за запис номер|* {$data->ListId}: |" . $data->title;
        }
        
        return $data;
    }
    
    
    /**
     * Извлича редовете, които ще се покажат на текущата страница
     */
    public function prepareListRecs_(&$data)
    {
        // Добавяме лимит според страньора, ако има такъв
        if (!empty($data->pager)) {
            $data->pager->setLimit($data->query);
        }
        
        if (!isset($data->recs)) {
            $data->recs = array();
        }
        
        // Извличаме редовете
        while ($rec = $data->query->fetchAndCache()) {
            $data->recs[$rec->id] = $rec;
        }
        
        return $data;
    }
    
    
    /**
     * Подготвя редовете във вербална форма
     */
    public function prepareListRows_(&$data)
    {
        if (!isset($data->rows)) {
            $data->rows = array();
        }
        
        if (isset($data->recs) && !empty($data->recs)) {
            $fields = arr::combine($data->listFields ?? array(), '-list');
            if (isset($data->listPreferences) && !empty($this->rowToolsSingleField)) {
                $fields['-fullSingleField'] = true;
                if (in_array($this->rowToolsSingleField, $data->listPreferences['hidden'] ?? array(), true)) {
                    $fields['-hiddenSingleField'] = true;
                }
            }

            foreach ($data->recs as $id => $rec) {
                $data->rows[$id] = $this->recToVerbal($rec, $fields);
            }
        }
        
        return $data;
    }
    
    
    /**
     * Подготвя формата за редактиране
     */
    public function prepareEditForm_($data)
    {
        // Създаване на формата
        $params = array(
            'method' => 'POST',
            'name' => 'EditForm'
        );
        
        // Създаване и подготвяне на формата за редактиране/добавяне
        $data->form = $this->getForm($params);
        
        // Добавяме id на формата според името на mvc-класа
        $data->form->formAttr['id'] = $this->className . '-EditForm';
        
        // Задаваме екшън-а "запис"
        $data->form->setAction($this, 'save');
        
        $data->form->FNC('ret_url', 'varchar(1024)', 'input=hidden,silent');
        
        $data->form->input(null, 'silent');
        
        // Ако имаме
        if (!empty($data->form->rec->id) && $data->form->cmd != 'refresh') {
            
            // Очакваме, че има такъв запис
            expect($rec = $this->fetch($data->form->rec->id));
            
            foreach ((array) $rec as $key => $value) {
                $data->form->rec->{$key} = $value;
            }
        }
        
        return $data;
    }
    
    
    /**
     * Подготвя лентата с инструменти на формата за редактиране
     */
    public function prepareEditToolbar_($data)
    {
        $data->form->toolbar->addSbBtn('Запис', 'save', 'id=save, ef_icon = img/16/disk.png', 'title=Запис на документа');
        $data->form->toolbar->addBtn('Отказ', $data->retUrl, 'id=cancel, ef_icon = img/16/close-red.png', 'title=Прекратяване на действията');
        
        return $data;
    }
    
    
    /**
     * Подготвя адреса за връщане след добавяне/редактиране
     */
    public function prepareRetUrl_($data, $id = null)
    {
        if (getRetUrl()) {
            $data->retUrl = getRetUrl();
        } else {
            if (method_exists($this, 'act_Single') && !empty($data->form->rec->id) && ($data->cmd ?? null) != 'delete') {
                $data->retUrl = array(
                    $this,
                    'single',
                    'id' => $data->form->rec->id
                );
            } else {
                if (is_a($this, 'core_Detail')) {
                    if (($masterKey = ($this->masterKey ?? null)) && ($masterId = $data->form->rec->{$masterKey})) {
                        $master = $this->masterClass ?? null;
                        if (!$master) {
                            $master = $this->getFieldTypeParam($masterKey, 'mvc');
                        }
                        if ($master) {
                            $data->retUrl = array($master, 'single', $masterId);
                        }
                    }
                }
                
                if (empty($data->retUrl)) {
                    $data->retUrl = array($this, 'list');
                }
            }
        }
        
        $idPlaceholder = self::getUrlPlaceholder('id');
        
        if (is_array($data->retUrl)) {
            foreach ($data->retUrl as $key => $value) {
                if ($value == $idPlaceholder) {
                    $data->retUrl[$key] = $id;
                }
            }
        }
        
        return $data;
    }
    
    
    /**
     * Връща плейсхолдър за стойността на id
     */
    public static function getUrlPlaceholder($paramName)
    {
        $placeholder = str::addHash($paramName . '_placeholder', 6, 'id');
        
        return $placeholder;
    }
    
    
    /****************************************************************************************
     *                                                                                      *
     *       РЕНДЕРИ, КОИТО ГЕНЕРИРАТ ИЗГЛЕДИ                                               *
     *                                                                                      *
     ****************************************************************************************/
    
    
    /**
     * Рендираме общия изглед за 'List'
     */
    public function renderList_($data)
    {
        // Рендираме общия лейаут
        $tpl = $this->renderListLayout($data);
        
        // Попълваме титлата
        $tpl->append($this->renderListTitle($data), 'ListTitle');
        
        // Попълваме формата-филтър
        $tpl->append($this->renderListFilter($data), 'ListFilter');
        $tpl->replace($this->getAutoListTopContainerClass($data), 'LIST_TOP_CONTAINER_AUTO_CLASS');
        
        // Попълваме обобщената информация
        $tpl->append($this->renderListSummary($data), 'ListSummary');
        
        // Попълваме горния страньор
        $tpl->append($this->renderListPager($data), 'ListPagerTop');
        
        // Попълваме долния страньор
        $tpl->append($this->renderListPager($data), 'ListPagerBottom');
        
        // Попълваме таблицата с редовете
        setPartIfNot($data, 'listTableMvc', clone $this);
        $data->hideListFieldsIfEmpty = arr::make($this->hideListFieldsIfEmpty ?? null, true);
        $tpl->append($this->renderListTable($data), 'ListTable');
        
        // Попълваме долния тулбар
        $tpl->append($this->renderListToolbar($data), 'ListToolbar');
        
        return $tpl;
    }
    
    
    /**
     * Създаване на шаблона за общия List-изглед
     */
    public function renderListLayout_($data)
    {
        $className = cls::getClassName($this);

        setPartIfNot($data, 'listTopContainerHtmlClass', $this->listTopContainerHtmlClass);
        $listTopContainerClass = 'listTopContainer clearfix21';
        if (!empty($data->listTopContainerHtmlClass)) {
            $listTopContainerClass .= ' ' . $data->listTopContainerHtmlClass;
        }

        // Шаблон за листовия изглед
        $listLayout = new ET("
            <div class='clearfix21 listBlock {$className}'>
                [#ListTitle#]
                <div class='{$listTopContainerClass}[#LIST_TOP_CONTAINER_AUTO_CLASS#]'>
                    [#ListFilter#]
                    [#ListSummary#]
                </div>
                <div class='top-pager'> 
                	[#ListPagerTop#]
                </div>
                <!--ET_BEGIN ListTable-->
                	[#ListTable#]
                <!--ET_END ListTable-->
                <div class='bottom-pager'>
                	[#ListPagerBottom#]
                </div>
                [#ListToolbar#]
            </div>
          ");
        
        if ($data->listScroll ?? null) {
            $listLayout->replace('narrow-scroll', 'NARROWSCROLL');
        }
        jquery_Jquery::run( $listLayout, 'toggleListFilter();', true);

        return $listLayout;
    }


    /**
     * Връща автоматичния CSS клас за оразмеряване на стандартен вертикален филтър
     *
     * @param stdClass $data
     */
    protected function getAutoListTopContainerClass($data)
    {
        $listFilter = $data->listFilter ?? null;

        if (!is_object($listFilter) || ($listFilter->hide ?? null) === true ||
            ($listFilter->view ?? 'vertical') != 'vertical' ||
            !empty($listFilter->fieldsLayout)) {

            return '';
        }

        $showFields = arr::make($listFilter->showFields ?? null, true);
        if (!countR($showFields)) {

            return '';
        }

        $fields = $listFilter->selectFields("#input != 'hidden' && #input != 'none'", $showFields);

        foreach ($fields as $name => $field) {
            if (!empty($field->displayInToolbar)) {
                unset($fields[$name]);
            }
        }

        return countR($fields) ? ' twoColsFilter' : '';
    }


    /**
     * Проверява дали листовият филтър използва адаптивния двуколонен изглед
     *
     * @param stdClass $data
     *
     * @return bool
     */
    protected function useTwoColsListFilter($data)
    {
        if ($this->getAutoListTopContainerClass($data)) {

            return true;
        }

        $classes = ' ' . trim($data->listTopContainerHtmlClass ?? $this->listTopContainerHtmlClass ?? '') . ' ';

        return strpos($classes, ' twoColsFilter ') !== false;
    }
    
    
    /**
     * Рендира обобщена информация за извлечения списък от редове
     */
    public function renderListSummary_($data)
    {
        /**
         * @todo: Някакво стандартно обобщение?
         */
    }
    
    
    /**
     * Рендира формата за филтриранена листовия изглед
     */
    public function renderListFilter_($data)
    {
        $listFilter = &$data->listFilter;
        if (!isset($listFilter)) return;

        // Ако лист филтъра не е хоризонтален
        if(($listFilter->view ?? null) != 'horizontal'){

            // И има посочени полета за скриване да им се добавя клас, че може да се скриват
            $toggableFieldsCount = 0;
            setPartIfNot($data, 'toggableFieldsInVerticalListFilter', $this->toggableFieldsInVerticalListFilter ?? null);

            $toggableFields = arr::make($listFilter->mvc->toggableFieldsInVerticalListFilter ?? null, true);
            foreach ($toggableFields as $toggableField){
                if($listFilter->getField($toggableField, false)){

                    // Добавяне на клас на полетата, които могат да се скриват
                    $toggableFieldsCount++;
                    $toggableClass = $listFilter->getFieldParam($toggableField, 'class');
                    $listFilter->setField($toggableField, array('class' => "{$toggableClass} toggable", 'toggable' => 'toggable'));

                    // Ако полетата са с празна стойност или е избрано "Всички" ще се скриват първоначално
                    if(empty($listFilter->rec->{$toggableField}) || $listFilter->rec->{$toggableField} == 'all'){
                        $toggableRowStyle = $listFilter->getFieldParam($toggableField, 'rowStyle');
                        $listFilter->setField($toggableField, array('rowStyle' => "{$toggableRowStyle};"));
                    }
                }
            }

            // Ако има скрити полета се добавя бутон за показване/скриване
            if($toggableFieldsCount){
                $listFilter->toolbar->addFnBtn(tr("Още филтри"), null, array('class' => 'toggleListFilterBtn', 'ef_icon' => "img/16/toggle2.png", 'data-open' => tr("Още филтри"), 'data-close' => tr("По-малко филтри"), 'data-plus'=> sbf("img/16/toggle1.png"), 'data-minus' => sbf("img/16/toggle2.png") ));
            }
        }

        $listFilter->formAttr['data-mvc'] = "listFilter_" . ($listFilter->mvc->className ?? '');
        $listFilter->showFields = isset($listFilter->showFields) ? arr::make($listFilter->showFields, true) : array();

        if (countR($listFilter->showFields)) {
            if(($listFilter->hide ?? null) === true) return new core_ET("");

            $tpl = new ET("<div class='listFilter'>[#1#]</div>", $listFilter->renderHtml(null, $listFilter->rec));
            core_Form::preventDoubleSubmission($tpl, $listFilter);
            if ($this->useTwoColsListFilter($data)) {
                $tpl->push('css/twoColsFilter.css', 'CSS');
                $tpl->push('js/twoColsFilter.js', 'JS');
                jquery_Jquery::run($tpl, 'render_setTwoColsFilterWidth();');
                jquery_Jquery::runAfterAjax($tpl, 'setTwoColsFilterWidth');
            }
            
            return $tpl;
        }
    }
    
    
    /**
     * Рендира  навигация по страници
     */
    public function renderListPager_($data)
    {
        if (!empty($data->pager)) {
            return $data->pager->getHtml();
        }
    }
    
    
    /**
     * Рендира таблицата с редовете
     */
    public function renderListTable_($data)
    {
        setPartIfNot($data, 'listTableMvc', $this);
        setPartIfNot($data, 'listTableHideHeaders', $this->listTableHideHeaders);
        $table = cls::get('core_TableView', array('mvc' => $data->listTableMvc, 'thHide' => $data->listTableHideHeaders, 'tableId' => ($data->listTableId ?? null)));
        
        if (($data->action ?? null) == 'list') {
            $table->tableClass = 'listTable listAction';
        }
        
        // Кои ще са колоните на таблицата
        $data->listFields = arr::make($data->listFields ?? null, true);
        
        // Ако има колони за филтриране, филтрираме ги
        if (!empty($data->hideListFieldsIfEmpty) && countR($data->hideListFieldsIfEmpty)) {
            $data->listFields = core_TableView::filterEmptyColumns($data->rows, $data->listFields, $data->hideListFieldsIfEmpty);
        }
        
        // Инвоукване на ивент, който да се изпълнява след като са минали всички ивенти `beforeRenderListTable`
        $this->invoke('rightBeforeRenderListTable', array(&$data, &$data));

        if (isset($data->listPreferences) && ($data->action ?? null) === 'list') {
            core_ListSettings::apply($this, $data, $table);
        }

        // Рендираме таблицата
        $tpl = $table->get($data->rows, $data->listFields);
        if ($table->cellPreviewRows) {
            $tpl->append(' data-preview-list', 'TABLE_ATTR');
        }

        $class = $data->listClass ?? 'listRows';
        $listTable = $data->listTableClass ?? '';

        return new ET("<div class='{$class} {$listTable}'>[#1#]</div>", $tpl);
    }
    
    
    /**
     * Добавя титла на списъчния изглед
     */
    public function renderListTitle_($data)
    {
        if (!empty($data->title)) {
            return new ET("<div class='listTitle'>[#1#]</div>", tr($data->title));
        }
    }
    
    
    /**
     * Рендира тулбара за списъчния изглед
     */
    public function renderListToolbar_($data)
    {
        $res = null;
        if (isset($data->toolbar) && cls::isSubclass($data->toolbar, 'core_Toolbar') && !Mode::is('printing') && $data->toolbar->count()) {
            $res = new ET("<div class='listToolbar'>[#1#]</div>", $data->toolbar->renderHtml());
        }

        return $res;
    }
    
    
    /**
     * Прави стандартна 'обвивка' на изгледа
     *
     * @todo: да се отдели като плъгин
     */
    public function renderWrapping_($tpl, $data = null)
    {
        return $tpl;
    }
    
    /****************************************************************************************
     *                                                                                      *
     *         ФУНКЦИИ ОПРЕДЕЛЯЩИ ПРАВОТО НА ДЕЙСТВИЕ СПОРЕД РОЛЯТА НА ПОТРЕБИТЕЛЯ          *
     *                                                                                      *
     ****************************************************************************************/
    
    
    /**
     * Връща ролите, които могат да изпълняват посоченото действие
     */
    public function getRequiredRoles_(&$action1, $rec = null, $userId = null)
    {
        $action = $action1;
        
        $action[0] = strtoupper($action[0]);
        $action = 'can' . $action;
        
        if (isset($this->{$action})) {
            $requiredRoles = $this->{$action};
        } else {
            switch ($action) {
                case 'canAdd':
                case 'canDelete':
                case 'canEdit':
                    
                    return $this->getRequiredRoles('write', $rec, $userId);
                
                case 'canList':
                case 'canSingle':
                    
                    return $this->getRequiredRoles('read', $rec, $userId);
                
                default:
                
                return $this->getRequiredRoles('admin', $rec, $userId);
            }
        }
        
        return $requiredRoles;
    }
    
    
    /**
     * Проверява дали текущият потребител има право да прави посоченото действие
     * върху посочения запис или ако не, - върху всички записи
     */
    public static function haveRightFor($action, $rec = null, $userId = null)
    {
        $className = get_called_class();
        $self = cls::get($className);

        // Ако вместо $rec е зададено $id - зареждаме $rec ПРЕДИ да сметнем ключа на кеша,
        // за да участват реалните данни на записа в него. Иначе при подаден id ключът се
        // базира само на id-то и кешът не се инвалидира, ако данните на записа се сменят.
        if (!is_object($rec) && $rec > 0) {
            $rec = $self->fetchRec($rec);
        }

        $id = is_object($rec) ? ($rec->id ?? null) : $rec;
        // Ако нямаме зададен потребите - приемаме, че въпроса се отнася за текущия
        if (!isset($userId)) {
            $userId = core_Users::getCurrent();
        }

        $duration = (int) $self->cacheRightsDuration;
        if ($duration > 0 && $userId > 0 && !isset(self::$cacheRights[$userId])) {
            self::$cacheRights[$userId] = core_Cache::get('RightsForObject', $userId);
            if (!is_array(self::$cacheRights[$userId])) {
                self::$cacheRights[$userId] = array();
            }
        }

        $key = crc32("{$className}|{$action}") . "|" . (is_scalar($id) ? $id : serialize($id)) . "|" . crc32(serialize($rec));
        // Временният преглед зависи от сесията. Не споделяме решението между сесии
        // и не ползваме предишен отказ, ако разрешението е дадено в същата заявка.
        if (isset($id, $self->canPsingle) && $self instanceof core_Master && in_array(strtolower($action), array('single', 'psingle'), true)) {
            $granted = $self->hasPsingleGrant($rec, $userId);
            $key .= $granted ? '|psingle' : '|direct';
            if ($granted) {
                $duration = 0;
            }
        }
        $expiration = time() + $duration;

        // При нулев срок кешът важи само за текущия хит.
        if (!isset(self::$cacheRights[$userId][$key]) || !isset($id) ||
            ($duration > 0 && abs(self::$cacheRights[$userId][$key]) <= time())) {

            $requiredRoles = $self->getRequiredRoles(strtolower($action), $rec, $userId);

            $res = Users::haveRole($requiredRoles, $userId);

            if (!isset($id)) {
                return $res;
            }
            
            self::$cacheRights[$userId][$key] = $res ? $expiration : 0 - $expiration;
        }

        return self::$cacheRights[$userId][$key] > 0;
    }


    /**
     * Изпълнява се на излизане от хира
     *
     * @param acc_Items $mvc
     */
    public static function on_Shutdown($mvc)
    {
        $time = time();
        if (countR(self::$cacheRights)) {
            foreach (self::$cacheRights as $userId => $rights) {
                if ($userId < 1) {
                    continue;
                }
                $exRights = core_Cache::get('RightsForObject', $userId);
                if (!is_array($exRights)) {
                    $exRights = array();
                }
                if (is_array($rights)) {
                    foreach ($rights as $key => $d) {
                        if (isset($exRights) && abs($exRights[$key] ?? 0) >= abs($d)) {
                            continue;
                        }
                        if (abs($d) < $time) {
                            continue;
                        }
                        $exRights[$key] = $d;
                    }
                }
                foreach ($exRights as $key => $d) {
                    if (abs($d) <= $time) {
                        unset($exRights[$key]);
                    }
                }
                if (countR($exRights)) {
                    core_Cache::set('RightsForObject', $userId, $exRights, 120);
                }
            }
        }
        self::$cacheRights = array();
    }
    
    
    /**
     * Изисква потребителят да има права за това действие
     */
    public static function requireRightFor($action, $rec = null, $userId = null, $retUrl = null)
    {
        $self = cls::get(get_called_class());
        
        // Ако вместо $rec е зададено $id - зареждаме $rec
        if (!is_object($rec) && $rec > 0) {
            $rec = $self->fetch($rec);
        }
        
        // Ако нямаме зададен потребител - приемаме, че въпроса се отнася за текущия
        if (!isset($userId)) {
            $userId = core_Users::getCurrent();
        }
        
        $requiredRoles = $self->getRequiredRoles(strtolower($action), $rec, $userId);
        
        return Users::requireRole($requiredRoles, $retUrl, $action);
    }
    
    /****************************************************************************************
     *                                                                                      *
     *               Помощни функции                                                        *
     *                                                                                      *
     ****************************************************************************************/
    
    
    /**
     * Връща списък е елементи <option> при ajax заявка
     */
    public function act_ajax_GetOptions()
    {
        // Приключваме, ако няма права за четене
        if (!$this->haveRightFor('list')) {
            return array(
                'error' => 'Недостатъчни права за четене на ' . $this->title
            );
        }
        
        // Приключваме, ако класът не представлява модел
        if (countR($this->fields) <= 1) {
            return array(
                'error' => 'Този клас не е модел: ' . $this->title
            );
        }
        
        // Приключваме, ако няма заявка за търсене
        $q = Request::get('q', 'varchar');
        
        if (!$q) {
            return array(
                'error' => 'Липсва заявка за филтриране'
            );
        }
        
        $select = new ET('');
        
        $options = $this->fetchOptions($q);
        
        if (is_array($options)) {
            $openGroup = false;
            $selected = null;
            foreach ($options as $id => $title) {
                $attr = array();

                $element = 'option';

                if (is_object($title)) {
                    if (!empty($title->group)) {
                        if ($openGroup) {
                            // затваряме групата
                            $select->append('</optgroup>');
                        }
                        $element = 'optgroup';
                        $attr = $title->attr ?? array();
                        $attr['label'] = $title->title;
                        $option = ht::createElement($element, $attr);
                        $select->append($option);
                        $openGroup = true;
                        continue;
                    }
                    $attr = $title->attr ?? array();
                    $title = $title->title;
                }
                $attr['value'] = $id;
                
                if ($id == $selected) {
                    $attr['selected'] = 'selected';
                }
                $option = ht::createElement($element, $attr, $title);
                $select->append($option);
            }
        }
        
        return array(
            'content' => $select->getContent()
        );
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function fetchOptions($q)
    {
        // Обработваме заявката
        $q = strtolower(str::utf2ascii($q));
        $q = trim(preg_replace('/[^a-z0-9]+/', ' ', $q));
        
        $query = $this->getQuery();
        
        // Подготовка на полетата по които ще се търси
        $concat = '';
        $show = '';
        foreach ($this->fields as $name => $field) {
            if ($field->searchable || $name == 'id') {
                $concat .= ", LOWER(#{$name}), ' '";
                
                if (is_a($field->type, 'type_Varchar') || $name == 'id') {
                    $show .= ($show ? ',' : '') . $name;
                }
            }
        }
        
        $q = explode(' ', $q);
        
        foreach ($q as $str) {
            $str = ltrim(trim($str), '0');
            
            if ($str) {
                $query->where("CONCAT(' '{$concat})  LIKE  '% {$str}%'");
            }
        }
        
        $query->limit(50);
        
        $query->show($show);

        // Правата за опциите се прилагат преди извличането, без да засягат другите заявки.
        $this->invoke('BeforeFetchOptionsQuery', array(&$query));
        
        $options = array(
            '' => '&nbsp;'
        );
        
        while ($rec = $query->fetch()) {
            $this->addVerbalOption($options, $rec);
        }
        
        return $options;
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function addVerbalOption(&$options, $rec)
    {
        $value = $this->getVerbalName($rec);
        $options[$value] = $value;
    }
    
    
    /**
     * Връща вербалната стойност на името
     */
    public function getVerbalName($rec, $pad = 5)
    {
        $rec->id = str_pad($rec->id, $pad, '0', STR_PAD_LEFT);
        
        return implode(' ', get_object_vars($rec));
    }
    
    
    /**
     * Валидиране на форма
     *
     * @param core_Form $form
     *
     * @return bool
     */
    public function validate(core_Form $form)
    {
        // Запазваме текущите стойности на `cmd` и `method`
        $_backup = array($form->cmd, $form->method, $form->errors);
        
        $form->validate(null, false, (array) $form->rec);
        
        // Временно променяме `cmd` и `method`. Целта е да "измамим" формата така, че метода
        // й isSubmitted() да връща TRUE. Правим това, защото искаме да изпълним пълния набор
        // от on_AfterInputEditForm()-хендлъри, а повечето от тях не правят нищо ако isSubmitted()
        // върне FALSE.
        $form->cmd = 'validate'; // Това за сега е произволно, работа върши всеки непразен стринг
        $form->method = $_SERVER['REQUEST_METHOD'];
        
        // Генерираме събитие в $this, след въвеждането на формата
        $this->invoke('AfterInputEditForm', array($form));
        
        $isValid = !$form->gotErrors();
        
        // Възстановяваме оригиналните ст-сти на `cmd` и `method`
        list($form->cmd, $form->method, $form->errors) = $_backup;
        
        return $isValid;
    }
    
    
    /**
     * Връща заглавието на мениджъра
     */
    public function getTitle_()
    {
        $title = $this->title;
        
        return $title;
    }
    
    
    /**
     * @see core_BaseClass::action_()
     */
    public function action_($act)
    {
        $res = parent::action_($act);
        
        // Ако заявката не е по AJAX и няма нищо записано в лога, записваме екшъна
        if (!Request::get('ajax_mode') && !countR(log_Data::$toAdd)) {
            if (Request::$vars['_POST'] && Mode::get('haveErrInAct') !== true) {
                self::logWrite(ucfirst($act), Request::get('id'), 180);
            } else {
                self::logInfo(ucfirst($act), Request::get('id'));
            }
        }
        
        return $res;
    }
    
    
    /**
     * Връща иконата на еденичния изглед
     *
     * @param int $id
     * @param string
     */
    public function getSingleIcon_($id)
    {
        return $this->singleIcon;
    }
    
    
    /**
     * Връща еденичното заглавие
     *
     * @param int $id
     * @param string
     */
    public function getSingleTitle_($id)
    {
        return tr($this->singleTitle);
    }
}
