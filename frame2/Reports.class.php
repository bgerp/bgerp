<?php


/**
 * Мениджър за справки
 *
 *
 * @category  bgerp
 * @package   frame2
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class frame2_Reports extends embed_Manager
{
    /**
     * Какви интерфейси поддържа този мениджър
     */
    public $interfaces = 'doc_DocumentIntf,email_DocumentIntf';
    
    
    /**
     * Свойство, което указва интерфейса на вътрешните обекти
     */
    public $driverInterface = 'frame2_ReportIntf';
    
    
    /**
     * @see plg_SelectPeriod
     */
    public $useFilterDateOnEdit = true;
    
    
    /**
     * @see plg_SelectPeriod
     */
    public $useFilterDateOnFilter = false;
    
    
    /**
     * Периодът "Всички" завършва днес: драйверите очакват крайна дата
     *
     * @see plg_SelectPeriod
     */
    public $filterAllPeriodToToday = true;
    
    
    /**
     * Необходими плъгини
     */
    public $loadList = 'plg_RowTools2, doc_Wrapper, doc_plg_Prototype, doc_DocumentPlg, doc_plg_SelectFolder, plg_Search, plg_Printing, bgerp_plg_Blank, doc_SharablePlg, plg_Clone, doc_plg_Close, doc_EmailCreatePlg, plg_Sorting, plg_SelectPeriod';


    /**
     * Дали се очаква в документа да има файлове
     *
     * Съдържанието на справката е изчислено, а търсенето на файлове подготвя целия документ
     * наново - при няколко хиляди реда това са секунди на всеки запис
     */
    public $expectFiles = false;


    /**
     * Кой има право да клонира?
     */
    public $canClonerec = 'powerUser';
    
    
    /**
     * Да се показва антетка
     */
    public $showLetterHead = true;
    
    
    /**
     * Заглавие
     */
    public $singleTitle = 'Справка';
    
    
    /**
     * Заглавие на мениджъра
     */
    public $title = 'Справки';
    
    
    /**
     * Да се забрани ли кеширането на документа
     */
    public $preventCache = true;
    
    
    /**
     * Права за писане
     */
    public $canWrite = 'powerUser';
    
    
    /**
     * Кой може да затваря?
     */
    public $canClose = 'powerUser';
    
    
    /**
     * Права за писане
     */
    public $canEdit = 'powerUser';
    
    
    /**
     * Права за писане
     */
    public $canRefresh = 'powerUser';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo, report, admin';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'powerUser';
    
    
    /**
     * Кой може да добавя?
     */
    public $canAdd = 'powerUser';
    
    
    /**
     * Детайла, на модела
     */
    public $details = 'frame2_ReportVersions';
    
    
    /**
     * Абревиатура
     */
    public $abbr = 'Rpt';
    
    
    /**
     * Хипервръзка на даденото поле и поставяне на икона за индивидуален изглед пред него
     */
    public $rowToolsSingleField = 'title';
    
    
    /**
     * Групиране на документите
     */
    public $newBtnGroup = '1.5|Общи';
    
    
    /**
     * Файл с шаблон за единичен изглед
     */
    public $singleLayoutFile = 'frame2/tpl/SingleLayoutReport.shtml';
    
    
    /**
     * Може ли да се редактират активирани документи
     */
    public $canEditActivated = true;
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'id,title=Наименование,lastRefreshed=Обновяване->Последно,lastRefreshDuration=Обновяване->Време (сек.),nextUpdate=Обновяване->Следващо,updateDays=Обновяване->Дни,updateTime=Обновяване->Час,folderId,modifiedOn,modifiedBy';
    

    /**
     * Списък с корици и интерфейси, където може да се създава нов документ от този клас
     */
    public $coversAndInterfacesForNewDoc = 'doc_UnsortedFolders,crm_ContragentAccRegIntf,planning_Centers';
    
    
    /**
     * Дали може да бъде само в началото на нишка
     */
    public $onlyFirstInThread = true;
    
    
    /**
     * Кеш на обновените справки
     */
    protected $refreshReports = array();
    
    
    /**
     * Кеш на обновените справки
     */
    protected $setNewUpdateTimes = array();


    /**
     * Кеш на следващите времена за обновяване
     */
    protected static $nextRefreshTimesCache = array();


    /**
     * Дефолтен текст за нотификация
     */
    protected static $defaultNotificationText = "|*[#handle#] |има актуална версия от|* '[#lastRefreshed#]'";
    
    
    /**
     * Полета, които при клониране да не са попълнени
     *
     * @see plg_Clone
     */
    public $fieldsNotToClone = 'lastRefreshed,data';
    
    
    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'title,driverClass';
    
    
    /**
     * Бутона за затваряне на кой ред да е
     */
    public $closeBtnRow = 1;
    
    
    /**
     * Флаг, който указва, че документа е партньорски
     */
    public $visibleForPartners = true;


    /**
     * Константа, че е имало грешка при подготовка на данните
     */
    const DATA_ERROR_STATE = 'ERROR';


    /**
     * Общ мод: записът трябва само за заглавие, състояние и права - справките се четат без резултата и лога
     */
    const LIGHT_FETCH_MODE = 'lightFetch';


    /**
     * Максимално време за заключване на ръчното обновяване от един потребител
     */
    const MANUAL_REFRESH_LOCK_DURATION = 120;


    /**
     * Минимален ранг на потребителите за редактиране на чужди справки
     */
    public $minRangForEditForeignDoc = 'executive';


    /**
     * Икона на единичния обект
     */
    public $singleIcon = 'img/16/report.png';


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('title', 'varchar', 'caption=Заглавие');
        $this->FLD('updateDays', 'set(monday=Понеделник,tuesday=Вторник,wednesday=Сряда,thursday=Четвъртък,friday=Петък,saturday=Събота,sunday=Неделя)', 'caption=Обновяване и известяване->Дни,autohide');
        $this->FLD('updateTime', 'set(08:00,09:00,10:00,11:00,12:00,13:00,14:00,15:00,16:00,17:00,18:00,19:00,20:00)', 'caption=Обновяване и известяване->Час,autohide');
        $this->FLD('notificationText', 'varchar', 'caption=Обновяване и известяване->Текст,autohide');
        $this->FLD('sharedUsers', 'userList(roles=powerUser,showClosedUsers=no)', 'caption=Обновяване и известяване->Потребители,autohide');
        $this->FLD('changeFields', 'set', 'caption=Други настройки->Промяна,autohide,input=none');
        $this->FLD('maxKeepHistory', 'int(Min=0,max=40)', 'caption=Други настройки->Предишни състояния,autohide,placeholder=Неограничено');
        // Без single и column - иначе type_Blob::toVerbal() рендира цялото съдържание на
        // справката като HTML дърво, което никъде не се показва
        $this->FLD('data', 'blob(serialize, compress,size=20000000)', 'input=none,single=none,column=none');
        $this->FLD('log', 'blob(serialize, compress,size=20000000)', 'input=none,single=none,column=none');

        $this->FLD('lastRefreshed', 'datetime(format=smartTime)', 'caption=Последно актуализиране,input=none');
        $this->FLD('lastRefreshDuration', 'double', 'caption=Продължителност на актуализиране,input=none');
        $this->FLD('visibleForPartners', 'enum(no=Не,yes=Да)', 'caption=Други настройки->Видими от партньори,input=none,after=maxKeepHistory');
    }
    
    
    /**
     * След дефиниране на полетата на модела
     *
     * @param core_Mvc $mvc
     */
    public static function on_AfterDescription(core_Master &$mvc)
    {
        $mvc->setField('priority', 'caption=Обновяване и известяване->Приоритет,after=sharedUsers');
    }
    
    
    /**
     * 
     * @param frame2_Reports $mvc
     * @param null|stdClass $res
     * @param core_ET $tpl
     * @param null|stdClass $data
     */
    public static function on_BeforeRenderWrapping($mvc, &$res, &$tpl, $data = null)
    {
        Mode::set('pageMenu', 'Документи');
        Mode::set('pageSubMenu', 'Всички');
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     * 
     * @see embed_Manager::prepareEditForm_()
     */
    public function prepareEditForm_($data)
    {
        $data = parent::prepareEditForm_($data);
        
        $rec = $data->form->rec;
        if (isset($rec->id) && !empty($rec->changeFields)) {
            $cu = core_Users::getCurrent();
            // И потребителя не е създател на документа
            if ($rec->createdBy != $cu) {
                $changeable = type_Set::toArray($rec->changeFields);
                $fF = ($this->filterDateFrom ?? null) ?: 'from';
                $fT = ($this->filterDateTo ?? null) ?: 'to';
                
                if (empty($changeable[$fF]) || empty($changeable[$fT])) {
                    $this->useFilterDateOnEdit = false;
                }
            }
        }
        
        return $data;
    }
    
    
    /**
     * Извиква се след подготовката на формата
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $rec = $form->rec;
        $form->setField('notificationText', array('placeholder' => self::$defaultNotificationText));
        $form->setField('maxKeepHistory', array('placeholder' => frame2_Setup::get('MAX_VERSION_HISTORY_COUNT')));
        
        if ($Driver = self::getDriver($rec)) {
            $dates = $Driver->getNextRefreshDates($rec);
            if ((is_array($dates) && countR($dates)) || $dates === false) {
                $form->setField('updateDays', 'input=none');
                $form->setField('updateTime', 'input=none');
            }
            
            // Има ли полета, които може да се променят
            $changeAbleFields = $Driver->getChangeableFields($rec);
            if (countR($changeAbleFields)) {
                $set = array();
                foreach ($changeAbleFields as $fldName) {
                    if ($Fld = $form->getField($fldName, false)) {
                        $set[$fldName] = $Fld->caption;
                    }
                }
                
                // Задаване като опции на артикулите, които може да се променят
                if (countR($set)) {
                    $form->setField('changeFields', 'input');
                    $form->setSuggestions('changeFields', $set);
                }
            }
            
            // При редакция, ако има полета за промяна
            if (isset($rec->id)) {
                $rec->changeFields = empty($rec->changeFields) ? static::fetchField($rec->id, 'changeFields') : $rec->changeFields;
                $rec->createdBy = empty($rec->createdBy) ? static::fetchField($rec->id, 'createdBy') : $rec->createdBy;
                
                if($rec->changeFields) {
                    $changeable = type_Set::toArray($rec->changeFields);
                    $cu = core_Users::getCurrent();
                    
                    // И потребителя не е създател на документа
                    if ($rec->createdBy != $cu && !haveRole('ceo')) {
                        
                        // Скриват се всички полета, които не са упоменати като променяеми
                        $fields = $form->selectFields("#input != 'none' AND #input != 'hidden'");
                        $diff = array_diff_key($fields, $changeable);
                        
                        $mustExist = $form->selectFields("#mustExist");
                        $diff = array_diff_key($diff, $mustExist);
                        unset($diff[$mvc->driverClassField]);
                        
                        if (($data->action ?? null) == 'clone') {
                            unset($diff['sharedUsers'], $diff['notificationText'], $diff['updateDays'], $diff['updateTime'], $diff['maxKeepHistory']);
                        }
                        $diff = array_keys($diff);
                        foreach ($diff as $name) {
                            $form->setField($name, 'input=none');
                        }
                    }
                }
            }
        }
    }
    
    
    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     *
     * @param core_Mvc  $mvc
     * @param core_Form $form
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if ($form->isSubmitted()) {
            $rec = $form->rec;
            
            // Ако има драйвер
            $Driver = $mvc->getDriver($rec);
            if ($Driver) {
                
                // и няма заглавие на справката, прави се опит да се вземе от драйвера
                if (empty($rec->title)) {
                    $rec->title = $Driver->getTitle($rec, true);
                }
                
                $refresh = true;
                if (isset($rec->id) && empty($form->_cloneForm)) {
                    $refresh = false;
                    $oldRec = self::fetchRecWithoutData($rec->id);
                    
                    // Ако записа бива редактиран и няма променени полета от драйвера не се преизчислява
                    $fields = $mvc->getDriverFields($Driver);
                    foreach ($fields as $name => $caption) {
                        if (($oldRec->{$name} ?? null) !== ($rec->{$name} ?? null)) {
                            $refresh = true;
                            break;
                        }
                    }
                    
                    // Ако е променен броя на версиите ъпдейт
                    if ($rec->maxKeepHistory != $oldRec->maxKeepHistory) {
                        $rec->updateVersionHistory = true;
                    }
                    
                    // Ако преди е имало обновяване, но сега няма ще се премахнат зададените обновявания
                    $oldUpdateTime = (!empty($oldRec->updateDays) || !empty($oldRec->updateTime));
                    if ($oldUpdateTime && (empty($rec->updateDays) && empty($rec->updateTime))) {
                        $rec->removeSetUpdateTimes = true;
                    }
                    
                    // Ако са променени данните за обновяване ъпдейтват се
                    if (($rec->removeSetUpdateTimes ?? false) !== true) {
                        if ($oldRec->updateDays != $rec->updateDays || $oldRec->updateTime != $rec->updateTime) {
                            $rec->updateRefreshTimes = true;
                        }
                    }
                }
                
                // Флаг че датата трябва да се рефрешне
                if ($refresh === true) {
                    $rec->refreshData = true;
                }
            }
            
            // Трябва да има заглавие
            if (empty($rec->title)) {
                $form->setError('title', 'Задайте име на справката');
            }
            
            if ((isset($rec->updateDays) || isset($rec->updateTime)) && empty($rec->sharedUsers)) {
                if($Driver->requireUserForNotification($rec)){
                    $form->setError('sharedUsers', 'Не са посочени потребители за известяване при обновяване');
                }
            }
            
            frame2_ReportVersions::unSelectVersion($rec->id ?? null);
        }
    }
    
    
    /**
     * Изпращане на нотификации на споделените потребители
     *
     * @param stdClass $rec
     *
     * @return void
     */
    public static function sendNotification($rec)
    {
        // Ако няма избрани потребители за нотифициране, не се прави нищо
        $userArr = self::getSharedUsersArr($rec);
        if (!countR($userArr)) {
            
            return;
        }
        
        $text = (!empty($rec->notificationText)) ? $rec->notificationText : self::$defaultNotificationText;
        $msg = new core_ET($text);
        
        // Заместване на параметрите в текста на нотификацията
        if ($Driver = self::getDriver($rec)) {
            Mode::push('text', 'plain');
            $params = $Driver->getNotificationParams($rec);
            Mode::pop('text');
            if (is_array($params)) {
                $msg->placeArray($params);
            }
        }
        
        $url = array('frame2_Reports', 'single', $rec->id);
        $msg = $msg->getContent();
        
        // На всеки от абонираните потребители се изпраща нотификацията за промяна на документа
        foreach ($userArr as $userId) {
            bgerp_Notifications::add($msg, $url, $userId, $rec->priority ?? null);
        }
    }
    
    
    /**
     * Потребителите за известяване; записът от формата може да е без полето
     *
     * @param stdClass $rec
     *
     * @return array
     */
    protected static function getSharedUsersArr($rec)
    {
        $sharedUsers = property_exists($rec, 'sharedUsers') ? $rec->sharedUsers : self::fetchField($rec->id, 'sharedUsers');

        return keylist::toArray($sharedUsers);
    }


    /**
     * Връща разбираемо за човека заглавие, отговарящо на записа
     */
    public static function getRecTitle($rec, $escaped = true)
    {
        $title = $rec->title;
        if($Driver = static::getDriver($rec)){
            $title = $Driver->getTitle($rec);
        }

        if(empty($title)){
            $title = '???';
        }

        return "{$title}";
    }
    
    
    /**
     * Имплементиране на интерфейсен метод (@see doc_DocumentIntf)
     */
    public function getDocumentRow_($id)
    {
        $rec = static::fetchRecWithoutData($id);

        $row = new stdClass();
        $row->title = $this->getRecTitle($rec);
        $row->recTitle = $row->title;

        $Driver = $this->getDriver($rec);
        if (is_object($Driver)) {

            // Ако името на драйвера не се съдържа в името на справката - да се показва
            $subTitle = core_Classes::fetchField("#id = {$Driver->getClassId()}", 'title');
            if(strpos($row->title, $subTitle) === false){
                $row->subTitle = "Справка \"{$subTitle}\"";
            }
        }
        
        $row->authorId = $rec->createdBy;
        $row->author = $this->getVerbal($rec, 'createdBy');
        $row->state = $rec->state;

        return $row;
    }


    /**
     * Записът без резултата и лога, които не са нужни за права и заглавия
     */
    public static function fetchRecWithoutData($id)
    {
        if (is_object($id)) {
            $rec = clone $id;
            unset($rec->data, $rec->log);

            return $rec;
        }

        Mode::push(self::LIGHT_FETCH_MODE, true);
        try {
            $rec = static::fetch($id);
        } finally {
            Mode::pop(self::LIGHT_FETCH_MODE);
        }

        return $rec;
    }


    /**
     * В мода без резултата целият запис се чете без резултата и лога
     */
    public static function fetch($cond, $fields = '*', $cache = true)
    {
        if ($fields != '*' || !Mode::is(self::LIGHT_FETCH_MODE)) {

            return parent::fetch($cond, $fields, $cache);
        }

        // Вече зареденият пълен запис не се чете повторно
        $rec = $cache ? parent::fetch($cond, '*', 'only') : null;
        if (!is_object($rec) && $cache !== 'only') {

            // Под собствен ключ в кеша, за да не се вземе после за пълен
            $rec = parent::fetch($cond, self::getFieldsWithoutData(), $cache);
        }

        if (is_object($rec)) {
            unset($rec->data, $rec->log);
        }

        return $rec;
    }


    /**
     * Полетата на модела без резултата и лога
     */
    private static function getFieldsWithoutData()
    {
        $fields = cls::get(get_called_class())->selectFields("#kind == 'FLD' && !#dbAutoselectExcluded");
        unset($fields['data'], $fields['log']);

        return implode(',', array_keys($fields));
    }


    /**
     * Частичните записи не трябва да се кешират като пълни чрез fetchAndCache().
     */
    public function prepareListRecs_(&$data)
    {
        if (!empty($data->pager)) {
            $data->pager->setLimit($data->query);
        }

        $fields = self::getFieldsWithoutData();
        unset($data->query->show['*'], $data->query->show['data'], $data->query->show['log']);
        $data->query->show($fields);
        $data->recs = $data->recs ?? array();
        while ($rec = $data->query->fetch()) {
            $data->recs[$rec->id] = $rec;

            // Правата по редовете четат записа в lightFetch - да го намерят в кеша
            $this->_cachedRecords["{$rec->id}|{$fields}"] = clone $rec;
        }

        return $data;
    }


    /**
     * Правата не зависят от резултата, а сериализирането му за ключа на кеша е бавно
     */
    public static function haveRightFor($action, $rec = null, $userId = null)
    {
        if (is_object($rec)) {
            $rec = static::fetchRecWithoutData($rec);
        }

        // И hook-овете за права (напр. doc_DocumentPlg) четат записа без резултата
        Mode::push(self::LIGHT_FETCH_MODE, true);
        try {
            $res = parent::haveRightFor($action, $rec, $userId);
        } finally {
            Mode::pop(self::LIGHT_FETCH_MODE);
        }

        return $res;
    }


    /**
     * Изисква права, без да зарежда резултата на справката
     */
    public static function requireRightFor($action, $rec = null, $userId = null, $retUrl = null)
    {
        if (is_object($rec)) {
            $rec = static::fetchRecWithoutData($rec);
        }

        Mode::push(self::LIGHT_FETCH_MODE, true);
        try {
            $res = parent::requireRightFor($action, $rec, $userId, $retUrl);
        } finally {
            Mode::pop(self::LIGHT_FETCH_MODE);
        }

        return $res;
    }
    
    
    /**
     * След подготовка на тулбара на единичен изглед.
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    protected static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $rec = $data->rec;
        
        // Добавен бутон за ръчно обновяване
        if ($mvc->haveRightFor('refresh', $rec)) {
            $data->toolbar->addBtn('Обновяване', array($mvc, 'refresh', $rec->id, 'ret_url' => true), 'ef_icon=img/16/arrow_refresh.png,title=Обновяване на справката,onclick=disableBtn(this);');
        }

        if(!core_Users::isContractor()){
            $url = array($mvc, 'single', $rec->id);
            $icon = 'img/16/checked.png';
            if (!Request::get('vId', 'int')) {
                $url['vId'] = $rec->id;
                $icon = 'img/16/checkbox_no.png';
            }

            // Бутон за показване на версиите
            $vCount = frame2_ReportVersions::count("#reportId = {$rec->id}");
            if ($vCount > 1) {
                $data->toolbar->addBtn("Версии|* ({$vCount})", $url, null, "ef_icon={$icon}, title=Показване на предишни версии,row=1");
            }

            if(is_array($rec->log ?? null) && countR($rec->log)){
                $url = array($mvc, 'single', $rec->id);
                $icon = 'img/16/checked.png';
                if (!Request::get('logId', 'int')) {
                    $url['logId'] = $rec->id;
                    $icon = 'img/16/checkbox_no.png';
                }
                $data->toolbar->addBtn("Съобщения", $url, null, "ef_icon={$icon}, title=Показване на записаните логове при подготовката на отчета,row=2");
            }
        }
    }


    /**
     * След подготовка на тулбара на списъчния изглед
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    protected static function on_AfterPrepareListToolbar($mvc, &$data)
    {
        if (log_System::haveRightFor('list')) {
            $data->toolbar->addBtn('Бавни обновявания', array('log_System', 'list', 'search' => 'бавно обновяване'), 'ef_icon=img/16/clock_go.png, title=Справки с бавно обновяване в системния лог');
        }
    }
    
    
    /**
     * Рефрешване на справката
     */
    public function act_Refresh()
    {
        $this->requireRightFor('refresh');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('refresh', $rec);

        $lockId = 'frame2ManualRefresh' . core_Users::getCurrent();
        // Изчакване до 10 секунди с повторен опит всяка секунда
        if (!core_Locks::obtain($lockId, self::MANUAL_REFRESH_LOCK_DURATION, 10, 10)) {

            return followRetUrl(null, 'Вече сте стартирали ръчно обновяване на справка. Изчакайте да завърши.', 'warning');
        }

        try {
            self::refresh($rec);
            frame2_ReportVersions::unSelectVersion($rec->id);
            $this->logWrite('Ръчно обновяване на справката', $rec->id);
        } finally {
            core_Locks::release($lockId);
        }
        
        return followRetUrl();
    }
    
    
    /**
     * След рендиране на еденичния изглед
     */
    protected static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        $rec = $data->rec;

        // Рендиране на данните
        if ($Driver = $mvc->getDriver($rec)) {
            
            try{
                $lang = $Driver->getRenderLang($rec);
                if(isset($lang)){
                    core_Lg::push($lang);
                }

                if($rec->data !== static::DATA_ERROR_STATE){
                    if (!empty($data->cmsObjectId)) {
                        $rec = clone $rec;
                        $rec->_renderingCmsObject = true;
                    }
                    $tplData = $Driver->renderData($rec);
                } else {
                    $hint = ht::createHint(tr('Възникна проблем при актуализиране'), 'Възникна проблем при актуализиране на справката', 'error', false);
                    $tplData = new core_ET("<fieldset class='detail-info' style='margin-bottom:10px;color:red'>[#hint#]</fieldset>");
                    $tplData->replace($hint, 'hint');
                }

                if(isset($lang)){
                    core_Lg::pop();
                }

                if ($rec->state == 'closed') {
                    if(!Mode::is('printing')){
                        $nextUpdates = self::getNextRefreshDates($rec);
                        if (countR($nextUpdates)) {
                            $noticeMsg = (Mode::is('text', 'xhtml') || core_Users::isContractor()) ? tr('Данните не са актуални') : tr('Справката няма да се актуализира докато е затворена');
                            $tpl->append("<div class='richtext-message richtext-warning'>{$noticeMsg}</div>", 'DRIVER_FIELDS');
                        }
                    }
                }

                if (Mode::is('saveJS')) {
                    $tpl->replace($tplData, 'DRIVER_DATA');
                } else{
                    $tpl->replace($tplData->getContent(), 'DRIVER_DATA');
                }
                
            } catch(core_exception_Expect $e){
                // Ако потребителя е дебъг да вижда грешката
                if(haveRole('debug')){
                    throw $e;
                }
                reportException($e);
                $tpl->replace("<span class='red'><b>" . tr('Проблем при показването на справката') . '</b></span>', 'DRIVER_DATA');
            }
        } else {
             $tpl->replace("<span class='red'><b>" . tr('Проблем при зареждането на справката') . '</b></span>', 'DRIVER_DATA');
        }

        // Рендиране на таблицата в лога
        if(isset($data->logRows)){
            $fieldset = new core_FieldSet();
            $fieldset->FLD('time', 'datetime','tdClass=reportLogTime');
            $fieldset->FLD('msg', 'varchar','tdClass=reportLogMsg');
            $table = cls::get('core_TableView', array('mvc' => $fieldset, 'tableClass' => 'reportLogTable'));
            $details = $table->get($data->logRows, 'time=Време,msg=Съобщение');
            $tpl->append($details, 'LOGS');
            if(isset($data->logPager)){
                $tpl->append($data->logPager->getHtml(), 'LOGS');
            }
        }
    }
    
    
    /**
     * Метод опресняващ справката по разписание
     *
     * @param stdClass $data - дата
     */
    public static function callback_refreshOnTime($data)
    {
        try {
            expect($rec = self::fetch($data->id));
            if ($rec->state == 'rejected') {
                
                return;
            }
            $rec->_refreshByCron = true;
            self::refresh($rec);
        } catch (core_exception_Expect $e) {
            reportException($e);
        }
    }
    
    
    /**
     * Метод опресняващ справката
     *
     * @param stdClass $rec - ид на справка
     * 
     * @return void
     */
    public static function refresh(&$rec)
    {
        self::logDebug('Стартирано обновление на отчет', $rec->id);
        $refreshReportTimer = 'REFRESH_REPORT_' . $rec->id;
        core_Debug::startTimer($refreshReportTimer);

        $rec = self::fetchRec($rec);
        $me = cls::get(get_called_class());

        // Ако има драйвер
        if ($Driver = self::getDriver($rec)) {

            // Ако се обновява ръчно или се обновява по-крон и не е спряно ръчното обновяване
            if(empty($rec->_refreshByCron) || $Driver->tryToAutoRefresh($rec)){
                $sendNotificationOnlyAfterDataIsChanged = $Driver->sendNotificationOnlyAfterDataIsChanged;
                core_Debug::startTimer("PREPARE_DATA_TIMER_{$rec->id}");

                try {
                    // Опресняват се данните му
                    $rec->data = $Driver->prepareData($rec);
                } catch (core_exception_Expect $e) {
                    // Ако потребителя е дебъг няма да се замаскирва грешката
                    if(haveRole('debug')){
                        throw $e;
                    }

                    // Ако е имало грешка, се записва че данните са грешни
                    $rec->data = static::DATA_ERROR_STATE;
                    reportException($e);
                    if (core_Users::getCurrent() != core_Users::SYSTEM_USER) {
                        core_Statuses::newStatus('Грешка при обновяване на справката|*!', 'error');
                    }

                    self::logErr('Грешка при обновяване на справката', $rec->id);
                }
                core_Debug::stopTimer("PREPARE_DATA_TIMER_{$rec->id}");

                $rec->lastRefreshed = dt::now();
                $rec->lastRefreshDuration = round(core_Debug::$timers["PREPARE_DATA_TIMER_{$rec->id}"]->workingTime ?? 0, 6);

                // Ако има логове по време на изчислението да се записват
                $log = is_array($rec->log ?? null) ? $rec->log : array();
                $currentLog = $Driver->getLog($rec);

                if(countR($currentLog)) {
                    $log = array_merge($log, $currentLog);
                }

                $rec->log = null;
                if(countR($currentLog)){
                    $logSliced = array_slice($log, -20);
                    $rec->log = $logSliced;
                }

                $me->save_($rec, 'data,lastRefreshed,lastRefreshDuration,log');

                // Ако е оказано ще се проверява за изпращане на нотификация след всяко обновяване, дори и да няма промяна
                if(!$sendNotificationOnlyAfterDataIsChanged){
                    if($rec->data !== static::DATA_ERROR_STATE){
                        $me->refreshReports[$rec->id] = $rec;
                    }
                }

                // Записване в опашката че справката е била опреснена
                if (frame2_ReportVersions::log($rec->id, $rec)) {
                    if($rec->data !== static::DATA_ERROR_STATE){
                        $Driver->invoke('AfterReportIsRefreshed', array($me, &$rec));
                        if($sendNotificationOnlyAfterDataIsChanged){
                            $me->refreshReports[$rec->id] = $rec;
                        }
                    }

                    if (core_Users::getCurrent() != core_Users::SYSTEM_USER) {
                        core_Statuses::newStatus('Справката е актуализирана|*!');
                    }
                }
            }

            // Записва се да се зададат нови времена за обновяване
            $me->setNewUpdateTimes[$rec->id] = $rec;
            
            // Ако справката сега е създадена да не се обновява
            if (($rec->__isCreated ?? false) === true) return;

            if ($Driver->canCloseAfterRefresh($rec)) {

                // Ако е последно видяна преди зададеното време да се затваря и да не се обновява повече
                $newState = 'closed';
                if($me->invoke('BeforeChangeState', array(&$rec, $newState))){
                    $rec->refreshData = false;
                    $rec->brState = $rec->state;
                    $rec->state = $newState;

                    // Затваряне на справката и спиране на автоматичното ѝ обновяване
                    $me->save($rec, 'state,brState');
                    $me->logWrite('Затваряне на неизползвана справка', $rec->id);
                    unset($me->setNewUpdateTimes[$rec->id]);

                    // Нотифициране на споделените потребители, че справката вече няма да се обновява
                    $userArr = self::getSharedUsersArr($rec);
                    if(countR($userArr)){
                        $currentUserNick = core_Users::getCurrent('nick');
                        $handle = $me->getHandle($rec->id);
                        foreach ($userArr as $userId){
                            bgerp_Notifications::add("|*{$currentUserNick} |затвори неизползвана справка|* #{$handle}", array($me, 'single', $rec->id), $userId);
                        }
                    }
                }
            }
        }
        core_Debug::stopTimer($refreshReportTimer);
        $timer = round(core_Debug::$timers[$refreshReportTimer]->workingTime ?? 0, 2);
        self::logDebug("Приключи обновление на отчет за {$timer}s", $rec->id);

        if ($timer > 30) {
            self::logNotice("Много бавно обновяване на отчет за {$timer}s", $rec->id);
//            wp('Бавно обновяване на отчет', $timer, $rec);
        } elseif ($timer > 10) {
            self::logNotice("Бавно обновяване на отчет за {$timer}s", $rec->id);
        }
    }


    /**
     * След изпълнение на скрипта, обновява записите, които са за ъпдейт
     */
    public static function on_Shutdown($mvc)
    {
        // Ако е имало опреснени справки
        if (is_array($mvc->refreshReports)) {
            foreach ($mvc->refreshReports as $rec) {
                if ($Driver = $mvc->getDriver($rec)) {

                    // Проверява се трябва ли да бъде изпратена нова нотификация до споделените
                    if ($Driver->canSendNotificationOnRefresh($rec)) {
                        
                        // Ако да то се нотифицират всички споделени потребители
                        self::sendNotification($rec);
                    }
                }
            }
        }
        
        // Задаване на нови времена за обновяване
        if (is_array($mvc->setNewUpdateTimes)) {
            foreach ($mvc->setNewUpdateTimes as $rec) {
                self::setAutoRefresh($rec->id);
            }
        }
    }
    
    
    /**
     * Извиква се след успешен запис в модела
     *
     * @param core_Mvc $mvc
     * @param int      $id  първичния ключ на направения запис
     * @param stdClass $rec всички полета, които току-що са били записани
     */
    protected static function on_AfterSave(core_Mvc $mvc, &$id, $rec)
    {
        if (($rec->refreshData ?? false) === true) {
            self::refresh($rec);
        }
        
        // Ако е променен броя на поддържаните версии, ъпдейтват се
        if (($rec->updateVersionHistory ?? false) === true) {
            frame2_ReportVersions::keepInCheck($rec->id);
        }
        
        // Ако ще се махнат зададените времена за обновяване, махат се
        if (($rec->removeSetUpdateTimes ?? false) === true) {
            self::removeAllSetUpdateTimes($rec->id);
        }
        
        // Ако ще се ъпдейтват времената за обновяване
        if (($rec->updateRefreshTimes ?? false) === true) {
            $mvc->setNewUpdateTimes[$rec->id] = $rec;
        }
    }
    
    
    /**
     * Преди запис на документ, изчислява стойността на полето `isContable`
     *
     * @param core_Manager $mvc
     * @param stdClass     $rec
     */
    protected static function on_BeforeSave(core_Manager $mvc, $res, $rec)
    {
        $state = $rec->state ?? null;
        if ($state == 'draft') {
            $rec->state = 'active';
            
            if (empty($rec->activatedOn)) {
                $rec->activatedOn = dt::now();
                $rec->activatedBy = core_Users::getCurrent();
            }
        } elseif ($state == 'rejected' || $state == 'closed') {
            $rec->removeSetUpdateTimes = true;
        } elseif ($state == 'active' && in_array($rec->brState ?? null, array('rejected', 'closed'))) {
            $rec->updateRefreshTimes = true;
        }
        
        if (empty($rec->id)) {
            $rec->__isCreated = true;
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'refresh' && isset($rec)) {
            if ($Driver = $mvc->getDriver($rec)) {
                $dates = $Driver->getNextRefreshDates($rec);
                if ($dates === false) {
                    $requiredRoles = 'no_one';
                }
            }
            
            if (in_array($rec->state, array('rejected', 'closed'))) {
                $requiredRoles = 'no_one';
            }
            
            if(!$mvc->haveRightFor('edit', $rec)){
                $requiredRoles = 'no_one';
            }
        }
        
        // Документа може да бъде създаван ако потребителя може да избере поне един драйвер
        if ($action == 'add') {
            $options = self::getAvailableDriverOptions($userId);
            if (!countR($options)) {
                $requiredRoles = 'no_one';
            }
        }
        
        // За модификация, потребителя трябва да има права и за драйвера
        if (in_array($action, array('add', 'close', 'reject', 'restore')) && isset($rec->driverClass)) {
            if ($Driver = $mvc->getDriver($rec)) {
                if (!$Driver->canSelectDriver($userId)) {
                    $requiredRoles = 'no_one';
                }
            }
        }
        
        if (in_array($action, array('edit', 'clonerec', 'close')) && isset($rec->driverClass, $rec->id)) {
            if ($Driver = $mvc->getDriver($rec)) {
                $fRec = $mvc->fetchRecWithoutData($rec->id);
                $changeFields = $sharedUsers =  $createdBy = null;
                
                // Взимат се стойностите от записа в БД, защото може да е подменен ако се разглежда по стара версия
                foreach (array('createdBy', 'sharedUsers', 'changeFields') as $exFld) {
                    ${$exFld} = $fRec->{$exFld};
                }
                
                // Кои са избраните полета за промяна (ако има)
                $changeAbleFields = type_Set::toArray($changeFields);
                
                // Може да се клонира/редактира ако може да се избере драйвера и има посочени полета за промяна
                if (isset($userId) && !haveRole('ceo', $userId)) {
                    if (!($userId == $createdBy || (keylist::isIn($userId, $sharedUsers) && countR($changeAbleFields)) || ($mvc->haveRightFor('single', $rec)))) {
                        $requiredRoles = 'no_one';
                    }
                }
            }
        }
        
        if($action == 'sendemail' && isset($rec)){
            if ($Driver = $mvc->getDriver($rec)) {
                if(!$Driver->canBeSendAsEmail($rec)){
                    $requiredRoles = 'no_one';
                }
            }
        }
    }
    
    
    /**
     * Добавя класа на драйвера към LLM експорта, за да не се гадае
     */
    protected static function on_AfterAfterGetLlmExport($mvc, &$text, $rec, $params)
    {
        if (empty($text) || empty($rec->driverClass)) return;

        $driverName = cls::getClassName($rec->driverClass);
        if (empty($driverName)) return;

        $text .= "\n\n" . doc_plg_LlmExportable::systemNote("Report driver: {$driverName}");

        // Какво точно смята справката (ДДС, дата, обхват), когато не личи от таблицата
        $Driver = $mvc->getDriver($rec);
        $note = is_object($Driver) ? $Driver->getLlmNote($rec) : null;
        if (!empty($note)) {
            $text .= "\n" . doc_plg_LlmExportable::systemNote($note);
        }
    }


    /**
     * Добавя допълнителни полетата в антетката
     *
     * @param core_Master $mvc
     * @param NULL|array  $res
     * @param object      $rec
     * @param object      $row
     */
    protected static function on_AfterGetFieldForLetterHead($mvc, &$resArr, $rec, $row)
    {
        $resArr = arr::make($resArr);

        $titleObj = new core_ET("{$row->title}<!--ET_BEGIN driverTitle--><br>[#driverClass#]<!--ET_END driverTitle-->");
        if($Driver = $mvc->getDriver($rec)){
            $titleObj->replace($Driver->getTitle($rec), 'title');
            $subTitle = core_Classes::fetchField("#id = {$Driver->getClassId()}", 'title');
            $subTitle = explode(' » ', $subTitle);
            $subTitle = (countR($subTitle) == 2) ? $subTitle[1] : $subTitle[0];
            if(strpos($row->title, $subTitle) === false){
                $titleObj->replace($subTitle, 'driverClass');
            }
        }
        
        $resArr['title'] = array('name' => tr('Заглавие'), 'val' => $titleObj);
        $updateHeaderName = tr('Актуализиране');
        $lastRefreshedHeaderName = tr('Актуален към');

        if ($rec->state == 'closed') {
            $nextUpdates = self::getNextRefreshDates($rec);
            if (countR($nextUpdates)) {
                $updateHeaderName = ht::createHint($updateHeaderName, 'Справката няма да се актуализира докато е затворена', 'warning', true, array('iconAttr' => 'height=12px;width=12px'));
                if(!Mode::is('printing')){
                    $lastRefreshedHeaderName = "<span class='closedFrameUpdateTimeTitle'>{$lastRefreshedHeaderName}</span>";
                    $row->lastRefreshed = "<span class='closedFrameUpdateTime'>{$row->lastRefreshed}</span>";
                }
            }
        }
        
        if (!empty($rec->updateDays) || !empty($rec->updateTime) || !empty($row->nextUpdate)) {
            if(!Mode::is('text', 'xhtml') && !Mode::is('printing')){
                $resArr['update'] = array('name' => $updateHeaderName, 'val' => tr("|*<!--ET_BEGIN updateDays--><div><span style='font-weight:normal'>|Дни|*</span>: [#updateDays#]<br><!--ET_END updateDays-->
        																		 <!--ET_BEGIN updateTime--><span style='font-weight:normal'>|Часове|*</span>: [#updateTime#]<!--ET_END updateTime--><!--ET_BEGIN nextUpdate--><div><span style='font-weight:normal'>|Следващо|*</span> [#nextUpdate#]</div><!--ET_END nextUpdate-->"));
            }
        }
        
        if (isset($rec->lastRefreshed)) {
            if(!Mode::is('text', 'xhtml') && !empty($rec->lastRefreshDuration)){
                if(haveRole('debug')){
                    $row->lastRefreshed = ht::createHint($row->lastRefreshed, "Време за изпълнение|*: {$row->lastRefreshDuration} |сек|*", 'img/16/bug.png', false);
                }
            }

            $resArr['lastRefreshed'] = array('name' => $lastRefreshedHeaderName, 'val' => $row->lastRefreshed);
        }
        
        if (isset($rec->sharedUsers)) {
            if(!Mode::is('text', 'xhtml') && !Mode::is('printing')){
                $resArr['notify'] = array('name' => tr('Известия'), 'row' => 2, 'val' => tr('|*[#sharedUsers#]'));
            }
        }
    }
    
    
    /**
     * Коя е последната избрана версия от потребителя
     *
     * @param int $id - ид
     * @return int - ид на последната версия
     */
    public static function getSelectedVersionId($id)
    {
        $versionArr = Mode::get(frame2_ReportVersions::PERMANENT_SAVE_NAME);

        if (!is_array($versionArr)) return null;

        return $versionArr[$id] ?? null;
    }
    
    
    /**
     * Преди подготовка на сингъла
     */
    protected static function on_BeforePrepareSingle(core_Mvc $mvc, &$res, $data)
    {
        // Ако има избрана версия записа се подменя преди да се е подготвил
        if ($versionId = self::getSelectedVersionId($data->rec->id)) {
            if ($versionRec = frame2_ReportVersions::fetchField($versionId, 'oldRec')) {
                $data->originalRec = clone $data->rec;
                $versionRec->state = $data->originalRec->state;
                $data->rec = $versionRec;
            }
        }
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Mvc $mvc
     * @param stdClass $row Това ще се покаже
     * @param stdClass $rec Това е записа в машинно представяне
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($fields['-single'])) {
            
            // Ако има избрана версия
            $selectedVersionid = self::getSelectedVersionId($rec->id);
            if (isset($selectedVersionid) && !Mode::isReadOnly()) {
                
                // И тя е по-стара от последната
                $latestVersionId = frame2_ReportVersions::getLatestVersionId($rec->id);
                if ($selectedVersionid < $latestVersionId) {
                    
                    // Показва се информация
                    if (frame2_ReportVersions::haveRightFor('checkout', $latestVersionId)) {
                        $retUrl = $mvc->getSingleUrlArray($rec->id);
                        if(countR($retUrl)){
                            $retUrl['vId'] = $rec->id;
                        }
                        
                        $checkoutUrl = array('frame2_ReportVersions', 'checkout', $latestVersionId, 'ret_url' => $retUrl);
                        $row->checkoutBtn = ht::createLink('Избор', $checkoutUrl, false, array('ef_icon' => 'img/16/tick-circle-frame.png', 'title' => 'Към последната версия'));
                        $row->checkoutDate = frame2_ReportVersions::getVerbal($latestVersionId, 'createdOn');
                    }
                }
            }
        }
        
        $callOn = $mvc->getNextRefreshTime($rec);
        if (!empty($callOn)) {
            $row->nextUpdate = core_Type::getByName('datetime(format=smartTime)')->toVerbal($callOn);
        }
    }


    /**
     * Изпълнява се преди преобразуването към вербални стойности на полетата на записа
     */
    protected static function on_BeforeRecToVerbal($mvc, $row, $rec, $fields = array())
    {
        if($Driver = $mvc->getDriver($rec)){
             $rec->title = $Driver->getTitle($rec);
        }
    }


    /**
     * Премахване на зададените времена за обновяване
     *
     * @param int $id
     *
     * @return void
     */
    private static function removeAllSetUpdateTimes($id)
    {
        foreach (range(0, 2) as $i) {
            $data = new stdClass();
            $data->id = (string) $id;
            $data->index = (string) $i;
            core_CallOnTime::remove(get_called_class(), 'refreshOnTime', $data);
        }
    }
    
    
    /**
     * Задаване на автоматично време за изпълнение
     *
     * @param int $id
     *
     * @return void
     */
    public static function setAutoRefresh($id)
    {
        $rec = self::fetchRec($id);
        $dates = null;

        if ($Driver = self::getDriver($rec)) {
            $dates = $Driver->getNextRefreshDates($rec);
        }

        // Намира следващите три времена за обновяване
        if (empty($dates)) {
            $dates = self::getNextRefreshDates($rec);
        }

        // Обхождане от 0 до 2
        foreach (range(0, 2) as $i) {
            $data = new stdClass();
            $data->id = (string) $rec->id;
            $data->index = (string) $i;
            if (!isset($dates[$i])) {
                continue;
            }
            
            core_CallOnTime::setOnce(get_called_class(), 'refreshOnTime', $data, $dates[$i]);
        }
        
        if (haveRole('debug') && countR($dates)) {
            status_Messages::newStatus('Зададени времена за обновяване|*!');
        }
    }
    
    
    /**
     * Следващото обновяване на справката
     *
     * @param stdClass $rec
     *
     * @return datetime|NULL
     */
    private function getNextRefreshTime($rec)
    {
        foreach (range(0, 2) as $i) {
            $callOn = core_CallOnTime::getNextCallTime(get_called_class(), 'refreshOnTime', (object) array('id' => (string) $rec->id, 'index' => (string) $i));
            if (!empty($callOn)) {
                
                return $callOn;
            }
        }
    }
    
    
    /**
     * Връща следващите три дати, когато да се актуализира справката
     *
     * @param stdClass $rec - запис
     *
     * @return array - масив с три дати
     */
    private static function getNextRefreshDates($rec)
    {
        // Ако няма зададени времена, няма да има дати за обновяване
        if (empty($rec->updateDays) && empty($rec->updateTime)) return array();

        if(isset(static::$nextRefreshTimesCache[$rec->id])) return static::$nextRefreshTimesCache[$rec->id];

        $fromDate = $rec->lastRefreshed ?? dt::today();
        $dayKeys = array(1 => 'monday', 2 => 'tuesday', 3 => 'wednesday', 4 => 'thursday', 5 => 'friday', 6 => 'saturday', 7 => 'sunday');
        $date = new DateTime($fromDate);
        
        // Кой ден от седмицата е (1 за Понеделник до 7 за Неделя)
        $todayKey = $date->format('N');
        $days = type_Set::toArray($rec->updateDays ?? null);
        $daysArr = array();
        
        // Ако има зададени дати
        if (countR($days)) {
            $orderArr = $after = $before = array();
            
            // Подреждат се дните, които са след текущия ден
            foreach ($days as $d) {
                $k = array_search($d, $dayKeys);
                if ($k > $todayKey && $k <= 7) {
                    $after[$k] = $d;
                } elseif ($k <= $todayKey && $k >= 1) {
                    $before[$k] = $d;
                }
            }
            
            ksort($after);
            ksort($before);
            
            // Връща се масив с подредените относително дни
            $orderArr = array_merge($after, $before);
            $count = countR($orderArr);
            
            // Подсигуряване, че масива има три дена (ако е зададен само един, се повтарят)
            if ($count == 1) {
                $orderArr = array_merge($orderArr, $orderArr, $orderArr);
            } elseif ($count == 2) {
                $orderArr = array_merge($orderArr, array($orderArr[key($orderArr)]));
            }
            
            // Генериране на следващите три дена за изпълняване
            foreach ($orderArr as $d1) {
                $date->modify("next {$d1}");
                $nextDate = $date->format('Y-m-d');
                $daysArr[] = $nextDate;
            }
        } else {
            
            // Ако няма зададени дни, взимат се най-близките три дена
            $daysArr[] = $date->format('Y-m-d');
            $date->modify('next day');
            $daysArr[] = $date->format('Y-m-d');
            $date->modify('next day');
            $daysArr[] = $date->format('Y-m-d');
            $date->modify('next day');
            $daysArr[] = $date->format('Y-m-d');
        }
        
        // Намират се зададените времена, ако няма това е началото на работния ден
        $timesArr = type_Set::toArray($rec->updateTime ?? null);
        if (!countR($timesArr)) {
            $startTime = bgerp_Setup::get('START_OF_WORKING_DAY');
            $timesArr[$startTime] = $startTime;
        }
        
        // Времената се добавят към датите
        $now = dt::now();
        $res = array();
        foreach ($daysArr as $d) {
            foreach ($timesArr as $time) {
                $dt = "{$d} {$time}";
                if ($dt < $now) {
                    continue;
                }
                $res[] = $dt;
            }
        }
        
        // Фикс за и на часовете от текущия ден
        $td = strtolower(date('l'));
        if (!empty($days[$td])) {
            $n = dt::now(false);
            $nF = dt::now();
            foreach ($timesArr as $time) {
                $dt = "{$n} {$time}";
                
                if ($nF >= $dt . ':00') continue;
                
                $res[] = $dt;
            }
        }
        
        // Сортират се
        sort($res);
        static::$nextRefreshTimesCache[$rec->id] = array_slice($res, 0, 3);

        return static::$nextRefreshTimesCache[$rec->id];
    }
    
    
    /**
     * След клониране на модела
     */
    public static function on_AfterSaveCloneRec($mvc, $rec, $nRec)
    {
        if ($Driver = $mvc->getDriver($nRec)) {
            $cu = core_Users::getCurrent();
            
            // Ако потребителя няма права за драйвера, но го е клонирал се споделя автоматично
            if (!$Driver->canSelectDriver($cu)) {
                doc_ThreadUsers::addShared($nRec->threadId, $nRec->containerId, $cu);
            }
        }
    }
    
    
    /**
     * Кои са достъпните шаблони за печат на етикети
     * 
     * @param int $id                             - ид на обекта
     * @param string $series                      - серии
     * @param boolean $ignoreWithPeripheralDriver - да се избира ли периферния драйвер
     * @return array $res                         - списък със шаблоните
     */
    public function getLabelTemplates($id, $series = 'label', $ignoreWithPeripheralDriver = true)
    {
        $res = array();
        
        // Проверка има ли шаблон за драйвера
        if($Driver = static::getDriver($id)){
            $res = $Driver->getLabelTemplates($id, $series, $ignoreWithPeripheralDriver);
        }
        
        return $res;
    }
    
    
    /**
     * Какви ще са параметрите на източника на етикета
     * 
     * @param stdClass $rec
     * @return array $res -
     *               ['class'] - клас
     *               ['id] - ид
     */
    public function getLabelSource($rec)
    {
        // Източника на етикета ще е драйвера
        if($Driver = static::getDriver($rec)){
            return array('class' => $Driver, 'id' => $rec->id);
        }
        
        return array('class' => $this, 'id' => $rec->id);
    }
    
    
    /**
     * Връща тялото на имейла генериран от документа
     *
     * @see email_DocumentIntf
     *
     * @param int  $id      - ид на документа
     * @param bool $forward
     *
     * @return string - тялото на имейла
     */
    public function getDefaultEmailBody($id, $forward = false)
    {
        $handle = $this->getHandle($id);
        $tpl = new ET(tr('Моля, запознайте се с нашата справка:') . '#[#handle#]');
        $tpl->append($handle, 'handle');
        
        return $tpl->getContent();
    }
    
    
    /**
     * Изпълнява се след подготвянето на формата за филтриране
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $data
     *
     * @return bool
     */
    protected static function on_AfterPrepareListFilter($mvc, &$res, $data)
    {
        $data->listFilter->FLD('user', 'user(rolesForAll=ceo, rolesForTeams=manager|officer, roles=executive, allowEmpty)', 'caption=Потребител,placeholderType=all');
        $data->listFilter->FNC('dateFrom', 'date', 'input,caption=От');
        $data->listFilter->FNC('dateTo', 'date', 'input,caption=До');
        $data->listFilter->setField('driverClass', 'placeholderType=all');
        $data->listFilter->showFields = 'search, driverClass, user, dateFrom, dateTo';
        $data->listFilter->class = 'simpleForm';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', array($mvc, 'list'), 'id=filter', 'ef_icon = img/16/funnel.png');
        
        $data->listFilter->input();
        $rec = $data->listFilter->rec;
        if ($rec->driverClass ?? null) {
            $data->query->where(array("#driverClass = '[#1#]'", $rec->driverClass));
        }

        // Филтър по време на последното обновяване
        if (!empty($rec->dateFrom)) {
            $data->query->where(array("#lastRefreshed >= '[#1#] 00:00:00'", $rec->dateFrom));
        }

        if (!empty($rec->dateTo)) {
            $data->query->where(array("#lastRefreshed <= '[#1#] 23:59:59'", $rec->dateTo));
        }

        if ($rec->user ?? null) {
            $data->query->like('sharedUsers', '|' . $rec->user . '|');
            $data->query->orWhere(array("#createdBy = '[#1#]'", $rec->user));
        }
        
        $data->query->orderBy('state', 'ASC');
        $data->query->orderBy('modifiedOn', 'DESC');
    }
    
    
    /**
     * Линкът и неговите hooks използват само заглавие, състояние и права.
     * Статичен е, защото се вика и като frame2_Reports::getLink() (досега през __callStatic).
     */
    public static function getLink($id, $maxLength = false, $attr = array())
    {
        Mode::push(self::LIGHT_FETCH_MODE, true);
        try {
            return static::instance()->__call('getLink', array($id, $maxLength, $attr));
        } finally {
            Mode::pop(self::LIGHT_FETCH_MODE);
        }
    }


    /**
     * Връща иконката на документа
     *
     * @param mixed $id - ид или запис
     *
     * @return string   - пътя на иконката
     */
    public function getIcon($id)
    {
        Mode::push(self::LIGHT_FETCH_MODE, true);
        try {
            if ($Driver = $this->getDriver($id)) {

                return $Driver->getIcon($id);
            }

            return 'img/16/error-red.png';
        } finally {
            Mode::pop(self::LIGHT_FETCH_MODE);
        }
    }


    /**
     * Връща урл-то към всички записи
     */
    protected static function on_AfterGetAllBtnUrl($mvc, &$res, $rec)
    {
        if(is_array($res) && countR($res)){
            $res['driverClass'] = $rec->driverClass;
        }
    }


    /**
     * След подготовка на сингъла
     */
    protected static function on_AfterPrepareSingle($mvc, &$res, $data)
    {
        $logId = Request::get('logId', 'int');
        $rec = $data->rec;

        // Ако ще се показва в лога да се подготвят данните
        if ($logId == $data->rec->id) {
            if(is_array($rec->log ?? null) && count($rec->log)){
                arr::sortObjects($rec->log, 'time', 'DESC');

                $data->logPager = cls::get('core_Pager', array('itemsPerPage' => 10));
                $data->logPager->setPageVar("{$mvc->className}L" , $rec->id);
                $data->logPager->itemsCount = countR($rec->log);

                // Пропускане на записите, които не трябва да са на тази страница
                $data->logRows = array();
                foreach ($rec->log as $logArr) {
                    if (!$data->logPager->isOnPage()) continue;
                    $data->logRows[] = (object)array('time' => core_Type::getByName('date(format=smartTime)')->toVerbal($logArr['time'] ?? null),
                                                      'msg' => core_Type::getByName('varchar')->toVerbal($logArr['msg'] ?? ''));
                }
            }
        }
    }
}
