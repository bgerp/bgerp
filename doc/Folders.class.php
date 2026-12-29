<?php


/**
 * Клас 'doc_Folders' - Папки с нишки от документи
 *
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.11
 */
class doc_Folders extends core_Master
{
    /**
     * Максимална дължина на показваните заглавия
     */
    const maxLenTitle = 48;
    
    
    /**
     * Интерфейси
     */
    public $interfaces = 'core_SettingsIntf';
    
    
    /**
     * 10 секунди време за опресняване на нишката
     *
     * @see plg_RefreshRows
     */
    public $refreshRowsTime = 10000;
    
    
    /**
     * Кое поле да се гледа за промяна и да се пуска обновяването
     *
     * @see plg_RefreshRows
     */
    public $refreshRowsCheckField = 'last';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created,plg_Rejected,doc_Wrapper,plg_State,doc_FolderPlg,plg_Search, doc_ContragentDataIntf, plg_Sorting, plg_RefreshRows';


    /**
     * Тежките заявки на списъка (страниране, броене и записи) - от репликата
     */
    public $listOnReplica = true;
    
    
    /**
     * Заглавие
     */
    public $title = 'Папки с нишки от документи';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'handle=Хендлър,title,type=Тип,inCharge=Отговорник,threads=Нишки,last=Последно';
    
    
    /**
     * Кой може да го прочете?
     */
    public $canRead = 'powerUser';
    
    
    /**
     * Кой може да пише?
     */
    public $canWrite = 'no_one';
    
    
    /**
     * Кой може да вижда единичния изглед
     */
    public $canSingle = 'powerUser';
    
    
    /**
     * Кой може да добавя?
     */
    public $canAdd = 'no_one';
    
    
    /**
     * Кой може да го отхвърли?
     */
    public $canReject = 'powerUser';
    
    
    public $canNewdoc = 'powerUser';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'powerUser';
    
    
    /**
     * полета от БД по които ще се търси
     */
    public $searchFields = 'title';
    
    
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Папка';
    
    
    /**
     * Масив в id-та на папки, които трябва да се обновят на Shutdown
     */
    public $updateByContentOnShutdown = array();
    
    
    /**
     * Масив с id-та, за които не трябва да се праща нотификация
     */
    public $preventNotification = array();
    
    
    /**
     * Флаг, че заявките, които са към този модел лимитирани до 1 запис, ще са HIGH_PRIORITY
     */
    public $highPriority = true;


    /**
     * Префикс на хендлъра на папка (#F<id>)
     */
    public static $folderAbbr = 'F';


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        // Определящ обект за папката
        $this->FLD('coverClass', 'class(interface=doc_FolderIntf)', 'caption=Корица->Клас');
        $this->FLD('coverId', 'int', 'caption=Корица->Обект');
        
        // Информация за папката
        $this->FLD('title', 'varchar(255,ci)', 'caption=Заглавие, tdClass=folderListTitle');
        $this->FLD('status', 'varchar(128)', 'caption=Статус');
        $this->FLD('state', 'enum(active=Активно,opened=Отворено,rejected=Оттеглено,closed=Затворено)', 'caption=Състояние');
        $this->FLD('allThreadsCnt', 'int', 'caption=Нишки->Всички');
        $this->FLD('openThreadsCnt', 'int', 'caption=Нишки->Отворени');
        $this->FLD('last', 'datetime(format=smartTime)', 'caption=Последно');
        $this->FLD('statistic', 'blob(serialize,compress)', 'caption=Статистика, input=none');

        $this->setDbUnique('coverId,coverClass');
        $this->setDbIndex('last');
        $this->setDbIndex('createdOn');
    }
    
    
    /**
     * Редиректва към съдържанието на папката
     */
    public function act_Single()
    {
        expect($id = Request::get('id', 'int'));
        
        return new Redirect(array('doc_Threads', 'list', 'folderId' => $id));
    }
    
    
    /**
     * Връща линк към документа
     */
    public static function getLink($id, $maxLength = false, $attr = array())
    {
        $rec = static::fetch($id);
        if (!$rec) {
            return '';
        }

        $haveRight = static::haveRightFor('single', $rec);
        $iconStyle = 'background-image:url(' . static::getIconImg($rec, $haveRight) . ');';
        
        if (!empty($attr['url'])) {
            $url = $attr['url'];
        } else {
            $url = array('doc_Folders', 'single', $id);
        }
        
        if ($maxLength) {
            $rec->title = str::limitLen($rec->title, $maxLength, (int) ($maxLength/2));
        }
        
        $title = static::getVerbal($rec, 'title');
        
        if (!static::haveRightFor('single', $id)) {
            $url = array();
        }

        $attr['class'] = ($attr['class'] ?? '') . ' linkWithIcon';
        $attr['style'] = ($attr['style'] ?? '') . $iconStyle;
        
        if ($rec->state == 'rejected') {
            $attr['class'] .= ' state-rejected';
        }
        
        if ($url) {
            unset($attr['url']);
        }

        $Cover = doc_Folders::getCover($rec->id);
        $doubleClickUrl = $Cover->getUrlForDblClick($url, true);
        if(isset($doubleClickUrl)){
            $doubleClickDataUrl = toUrl($doubleClickUrl);
            $attr['data-doubleclick'] = ($attr['data-doubleclick'] ?? '') . $doubleClickDataUrl;
        }

        $link = ht::createLink($title, $url, null, $attr);
        
        return $link;
    }
    
    
    /**
     * Добавя info запис в log_Data
     *
     * @param string   $action
     * @param int      $objectId
     * @param int      $lifeDays
     * @param int|null $cu
     *
     * @see core_Mvc::logRead($action, $objectId, $lifeDays)
     */
    public static function logRead($action, $objectId = null, $lifeDays = 180, $cu = null)
    {
        if (!self::logToFolder('read', $action, $objectId, $lifeDays, $cu)) {
            
            return parent::logRead($action, $objectId, $lifeDays, $cu);
        }
    }
    
    
    /**
     * Добавя info запис в log_Data
     *
     * @param string   $action
     * @param int      $objectId
     * @param int      $lifeDays
     * @param int|null $cu
     *
     * @see core_Mvc::logWrite($action, $objectId, $lifeDays)
     */
    public static function logWrite($action, $objectId = null, $lifeDays = 360, $cu = null)
    {
        if (!self::logToFolder('write', $action, $objectId, $lifeDays, $cu)) {
            
            return parent::logWrite($action, $objectId, $lifeDays, $cu);
        }
    }
    
    
    /**
     *
     *
     * @param string   $type
     * @param string   $action
     * @param int|NULL $objectId
     * @param int|NULL $lifeDays
     * @param int|NULL $cu
     */
    protected static function logToFolder($type, $action, $objectId, $lifeDays, $cu = null)
    {
        if (!$objectId) {
            
            return ;
        }
        
        $allowedType = array('read', 'write');
        
        if (!in_array($type, $allowedType)) {
            
            return ;
        }
        
        try {
            $rec = self::fetch($objectId);
            if (!$rec) {
                return;
            }
            
            $type = strtolower($type);
            $type = ucfirst($type);
            $fncName = 'log' . $type;
            
            if (!cls::load($rec->coverClass, true)) {
                
                return ;
            }
            
            $inst = cls::get($rec->coverClass);
            
            $inst->$fncName($action, $rec->coverId, $lifeDays, $cu);
            
            return true;
        } catch (core_exception_Expect $e) {
            reportException($e);
        }
    }
    
    
    /**
     * Филтър на on_AfterPrepareListFilter()
     * Малко манипулации след подготвянето на формата за филтриране
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    public static function on_AfterPrepareListFilter($mvc, $data)
    {
        // Добавяме поле във формата за търсене
        $data->listFilter->FNC('users', 'users(rolesForAll = |officer|manager|ceo|)', 'caption=Потребител,input,silent,autoFilter');
        $data->listFilter->FNC('order', 'enum(pending=Първо отворените,last=Сортиране по "последно", inCharge=Без споделените)', 'caption=Подредба,input,silent,autoFilter');
        $data->listFilter->FNC('docType', 'class(interface=doc_FolderIntf,select=title,allowEmpty)', 'caption=Тип папка,placeholderType=all,input,silent,autoFilter');

        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        
        // Показваме само това поле. Иначе и другите полета на модела ще се появят
        $data->listFilter->showFields = 'search,users,order,docType';
        $data->listFilter->input('search,users,order,docType', 'silent');

        $cu = core_Users::getCurrent();
        if (!($data->listFilter->rec->users ?? null)) {
            $data->listFilter->rec->users = '|' . $cu . '|';
        }
        
        if (!($data->listFilter->rec->search ?? null)) {
            $data->query->where("'{$data->listFilter->rec->users}' LIKE CONCAT('%|', #inCharge, '|%')");
            if (($data->listFilter->rec->order ?? null) != 'inCharge') {
                $data->query->orLikeKeylist('shared', $data->listFilter->rec->users);
            }
            $data->title = 'Папките на|* <span class="green">' .
            $data->listFilter->getFieldType('users')->toVerbal($data->listFilter->rec->users) . '</span>';
        } else {
            $data->title = 'Търсене на папки отговарящи на |*<span class="green">"' .
            $data->listFilter->getFieldType('search')->toVerbal($data->listFilter->rec->search) . '"</span>';
        }

        if ($data->listFilter->rec->docType ?? null) {
            $data->query->where("#coverClass={$data->listFilter->rec->docType}");
        }

        switch ($data->listFilter->rec->order ?? null) {
            case 'inCharge':
            case 'last':
                $data->query->orderBy('#last', 'DESC');
                
                // no break
            case 'pending':
        default:
                $data->query->XPR('orderByState', 'int', "(CASE #state WHEN 'opened' THEN 1 WHEN 'active' THEN 2 ELSE 3 END)");
                $data->query->orderBy('#orderByState=ASC,#last=DESC');
        }
    }
    
    
    /**
     * Връща информация дали потребителя има достъп до посочената папка
     */
    public static function haveRightToFolder($folderId, $userId = null)
    {
        if (!($folderId > 0)) {
            
            return false;
        }
        
        $rec = doc_Folders::fetch($folderId);
        
        return doc_Folders::haveRightToObject($rec, $userId);
    }
    
    
    /**
     * Дали посоченият (или текущият ако не е посочен) потребител има право на достъп до този обект
     * Обекта трябва да има полета inCharge, access и shared
     */
    public static function haveRightToObject($rec, $userId = null)
    {
        if (!is_object($rec)) {
            return false;
        }

        if (!$userId) {
            $userId = core_Users::getCurrent();
        }

        $inCharge = $rec->inCharge ?? null;
        $access = $rec->access ?? null;
        
        // Всеки има право на достъп до папката за която отговаря
        if ($inCharge && ($inCharge == $userId)) {
            
            return true;
        }
        
        // Всеки има право на достъп до папките, които са му споделени
        if (strpos((string) ($rec->shared ?? ''), '|' . $userId . '|') !== false) {
            
            return true;
        }
        
        // Всеки има право на достъп до общите папки
        if (($access == 'public') && !core_Users::isContractor()) {
            
            return true;
        }
        
        // 'ceo' има достъп до всяка папка
        if (core_Users::haveRole('ceo', $userId)) {
            
            // с изключение на личните и секретните на други CEO
            if (core_Users::haveRole('ceo', $inCharge) && (($access == 'private') || ($access == 'secret'))) {
                
                // и ако не е оттеглен
                $uState = core_Users::fetchField($inCharge, 'state');
                if (($uState != 'rejected') && ($uState != 'draft')) {
                    
                    return false;
                }
            }
            
            return true;
        }
        
        // Вземаме членовете на екипа на потребителя
        $teamMembers = core_Users::getTeammates($userId);
        
        // Дали обекта има отговорник - съекипник
        $fromTeam = strpos($teamMembers ?? '', '|' . $inCharge . '|') !== false;
        
        // Ако папката е екипна, и е на член от екипа на потребителя, и потребителя е manager или officer или executive - има достъп
        if ($access == 'team' && $fromTeam && core_Users::haveRole('manager,officer,executive', $userId)) {
            
            return true;
        }
        
        if ($inCharge) {
            // Ако собственика на папката има права 'manager' или 'ceo' отказваме достъпа
            if (core_Users::haveRole('manager,ceo', $inCharge)) {
                
                // Ако собственика на папката има права 'manager' и е оттеглене и текущия потребител е такъв и са от един и същи екип
                if ($access != 'secret' && core_Users::haveRole('manager', $userId) && (!core_Users::haveRole('ceo', $inCharge))) {
                    $uState = core_Users::fetchField($inCharge, 'state');
                    if (($uState == 'rejected') || ($uState == 'draft')) {
                        if (core_Users::isFromSameTeam($userId, $inCharge)) {
                            
                            return true;
                        }
                    }
                }
                
                return false;
            }
        } else {
            if (core_Users::haveRole('ceo', $userId)) {
                
                return true;
            } else {
                
                return false;
            }
        }
        
        // Ако папката е лична на член от екипа, и потребителя има права 'manager' - има достъп
        if ($access == 'private' && $fromTeam && core_Users::haveRole('manager', $userId)) {
            
            return true;
        }
        
        // Ако никое от горните не е изпълнено - отказваме достъпа
        return false;
    }
    
    
    /**
     * След преобразуване към вербални данни на записа
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $rec = $mvc->fetchRec($rec);
        if (!$rec) {
            return;
        }

        $row->handle = $mvc->getHandle($rec);
        if (!empty($fields['-list'])) {
            $row->handle = ht::createElement('span', array('class' => 'folder-handle', 'onmouseUp' => 'selectInnerText(this);'), $row->handle, true);
        }
        $openThreads = $mvc->getVerbal($rec, 'openThreadsCnt');
        
        if (!empty($rec->openThreadsCnt)) {
            $row->threads = "<span style='float-right; color:#5a6;'>{$openThreads}</span>";
        }

        if (!isset($row->threads)) {
            $row->threads = '';
        }
        $row->threads .= "<span style='float:right;'>&nbsp;&nbsp;&nbsp;" . $mvc->getVerbal($rec, 'allThreadsCnt') . '</span>';

        $row->title = self::getFolderTitle($rec, $row->title ?? null);
        
        $attr = array();
        $attr['class'] = 'linkWithIcon';
        
        if (cls::load($rec->coverClass, true)) {
            $typeMvc = cls::get($rec->coverClass);
            $signleIcon = $typeMvc->getSingleIcon($rec->coverId);
            $attr['style'] = 'background-image:url(' . sbf(ht::getThemeIcon($signleIcon)) . ');';
            
            $singleTitle = $typeMvc->getSingleTitle($rec->coverId);

            if ($typeMvc->haveRightFor('single', $rec->coverId)) {
                $row->type = ht::createLink($singleTitle, array($typeMvc, 'single', $rec->coverId), null, $attr);
            } else {
                $attr['style'] .= 'color:#777;';
                $row->type = ht::createElement('span', $attr, $singleTitle);
            }

            if (!empty($fields['-list'])){
                if($rec->coverClass == doc_UnsortedFolders::getClassId()){
                    if ($rec->coverId) {
                        $unsortedFolderContragentId = doc_UnsortedFolders::fetchField($rec->coverId, 'contragentFolderId');
                        if(!empty($unsortedFolderContragentId)){
                            $subTitle = doc_Folders::recToVerbal($unsortedFolderContragentId)->title;
                            $row->title .= "<br><small style='padding-left:10px'>» {$subTitle}</small>";
                        }
                    }
                }
            }
        } else {
            $row->type = "<span class='red'>" . tr('Проблем при показването') . '</span>';
        }
    }
    
    
    /**
     * Връща линк към папката
     */
    public static function getFolderTitle($rec, $title = null, $limitLen = null)
    {
        $mvc = cls::get('doc_Folders');
        $rec = $mvc->fetchRec($rec);
        if (!$rec) {
            return '';
        }
        
        $attr = array();
        $attr['class'] = 'linkWithIcon';
        if ($title === null) {
            $title = $mvc->getVerbal($rec, 'title');
        }

        $maxLenTitle = isset($limitLen) ? $limitLen : self::maxLenTitle;
        if (mb_strlen($title) > $maxLenTitle) {
            $attr['title'] = '|*' . $rec->title;
            $title = str::limitLen($title, $maxLenTitle);
            $title = $mvc->fields['title']->type->escape($title);
        }

        $isPartner = core_Packs::isInstalled('colab') && core_Users::haveRole('partner');
        if ($isPartner) {
            $haveRight = colab_Threads::haveRightFor('list', (object)array('folderId' => $rec->id));
            $link = array('colab_Threads', 'list', 'folderId' => $rec->id);
        } else {
            $haveRight = $mvc->haveRightFor('single', $rec);
            $link = array('doc_Threads', 'list', 'folderId' => $rec->id);
        }
        
        // Иконката на папката според достъпа и
        $img = self::getIconImg($rec, $haveRight);
        
        // Ако състоянието е оттеглено
        if ($rec->state == 'rejected') {
           
           // Добавяме към класа да е оттеглено
            $attr['class'] .= ' state-rejected';
        }

        if ($rec->last > bgerp_Recently::getLastFolderSee($rec->id)) {
            $attr['class'] .= ' tUnsighted';
        }

        $Cover = doc_Folders::getCover($rec->id);
        $doubleClickUrl = $Cover->getUrlForDblClick($link, true);
        if(isset($doubleClickUrl)){
            $doubleClickDataUrl = toUrl($doubleClickUrl);
            $attr['data-doubleclick'] = ($attr['data-doubleclick'] ?? '') . $doubleClickDataUrl;
        }

        if ($haveRight) {
            $attr['style'] = 'background-image:url(' . $img . ');';
            
            // Ако е оттеглен
            if ($rec->state == 'rejected') {
                
                // Да сочи към коша
                $link['Rejected'] = 1;
            }
            
            if (Mode::is('printing') || Mode::is('text', 'xhtml') || Mode::is('pdf')) {
                $link = array();
            }

            $title = ht::createLink($title, $link, null, $attr);
        } elseif(!$isPartner) {
            $attr['style'] = 'color:#777;background-image:url(' . $img . ');';
            $title = ht::createElement('span', $attr, $title);
        }
        
        return $title;
    }
    
    
    /**
     * Добавя бутони за нова фирма, лице и проект
     */
    public static function on_AfterPrepareListToolbar($mvc, $data)
    {
        // Добавяне на бутон за новa фирма
        if (crm_Companies::haveRightFor('add')) {
            crm_Companies::addNewCompanyBtn2Toolbar($data->toolbar, $data->listFilter);
        }
        
        // Добавяне на бутон за ново лице
        if (crm_Persons::haveRightFor('add')) {
            crm_Persons::addNewPersonBtn2Toolbar($data->toolbar, $data->listFilter);
        }
        
        // Добавяне на бутон за нов проект
        if (doc_UnsortedFolders::haveRightFor('add')) {
            $data->toolbar->addBtn('Нов проект', array('doc_UnsortedFolders', 'add', 'ret_url' => true), 'ef_icon=img/16/project-archive-add.png', 'title=Създаване на нов проект');
        }
    }
    
    
    public static function updateFolderByContent($id)
    {
        $mvc = cls::get('doc_Folders');
        $mvc->updateByContentOnShutdown[$id] = $id;
    }
    
    
    /**
     * Обновява информацията за съдържанието на дадена папка
     */
    public static function on_Shutdown($mvc)
    {
        // Първо изпълняваме shutdown процедурата на doc_Threads, тъй-като кода по-долу зависи
        // от нейното действие, а не е гарантирано, че doc_Threads::on_Shutdown() е вече
        // изпълнен.
        doc_Threads::doUpdateThread();
        
        if (countR($mvc->updateByContentOnShutdown)) {
            foreach ($mvc->updateByContentOnShutdown as $id) {
                // Извличаме записа на папката
                $rec = doc_Folders::fetch($id);
                
                if (!$rec) {
                    wp($id);
                    
                    continue;
                }
                
                // Запомняме броя на отворените теми до сега
                $exOpenThreadsCnt = $rec->openThreadsCnt ?? 0;
                
                $allThreadsCnt = $openThreadCnt = 0;
                
                $newStatisticArr = $mvc->updateStatistic($rec->id);
                
                foreach ((array) ($newStatisticArr['_all'] ?? array()) as $key => $cntArr) {
                    if (($key != '_notRejected') && ($key != 'opened')) {
                        continue;
                    }
                    foreach ($cntArr as $cnt) {
                        if ($key == 'opened') {
                            $openThreadCnt += $cnt;
                        } else {
                            $allThreadsCnt += $cnt;
                        }
                    }
                }
                
                $rec->allThreadsCnt = $allThreadsCnt;
                $rec->openThreadsCnt = $openThreadCnt;
                
                // Възстановяване на корицата, ако е оттеглена.
                self::getCover($rec)->restore();
                
                if ($rec->openThreadsCnt) {
                    $rec->state = 'opened';
                } else {
                    if ($rec->state != 'closed') {
                        $rec->state = 'active';
                    }
                }
                
                $thQuery = doc_Threads::getQuery();
                $thQuery->orderBy('#last', 'DESC');
                $thQuery->limit(1);
                $lastThRec = $thQuery->fetch("#folderId = {$id} AND #state != 'rejected'");
                
                $rec->last = $lastThRec->last ?? $rec->last;
                
                doc_Folders::save($rec, 'last,allThreadsCnt,openThreadsCnt,state');

                if (empty($mvc->preventNotification[$id])) {
                    // Генерираме нотификация за потребителите, споделили папката
                    // ако имаме повече отворени теми от преди
                    if ($exOpenThreadsCnt < $rec->openThreadsCnt) {
                        $userId = $rec->inCharge;
                        
                        $msg = '|Отворени теми в|*' . " \"{$rec->title}\"";
                        
                        $url = array('doc_Threads', 'list', 'folderId' => $id);
                        
                        $priority = 'normal';
                        $notifyArr = $mvc->getUsersArrForNotify($rec);

                        // Ако всички потребители, които ще се нотифицират са оттеглени, вземаме всички администратори в системата
                        $isRejected = core_Users::checkUsersIsRejected($notifyArr);
                        if ($isRejected) {
                            $otherNotifyArr = array();
                            if ($defNotify = doc_Setup::get('NOTIFY_FOR_OPEN_IN_REJECTED_USERS')) {
                                $otherNotifyArr = type_Keylist::toArray($defNotify);
                            }
                            
                            // Ако има избрани потребители в настройките, проверяваме да не са оттеглени
                            if (!empty($otherNotifyArr)) {
                                if (core_Users::checkUsersIsRejected($otherNotifyArr)) {
                                    $otherNotifyArr = array();
                                }
                            }
                            
                            if (empty($otherNotifyArr)) {
                                $otherNotifyArr = core_Users::getByRole('admin');
                                
                                $cu = core_Users::getCurrent();
                                unset($otherNotifyArr[$cu]);
                                
                                $otherNotifyArrC = $otherNotifyArr;
                                
                                // Премахваме админите, които са се отказали
                                $key = doc_Folders::getSettingsKey($rec->id);
                                $folOpeningNotifications = core_Settings::fetchUsers($key, 'folOpenings');
                                foreach ((array) $folOpeningNotifications as $uId => $folOpening) {
                                    if (($folOpening['folOpenings'] ?? null) == 'no') {
                                        unset($otherNotifyArrC[$uId]);
                                    }
                                }
                                
                                // Ако всички админи са се отказали, нотифицираме ги всичките
                                if (!empty($otherNotifyArrC)) {
                                    $otherNotifyArr = $otherNotifyArrC;
                                }
                            }
                            
                            $notifyArr += $otherNotifyArr;
                        }
                        
                        // Нотифицираме всички потребители в масива, които имат достъп до сингъла на папката
                        foreach ((array) $notifyArr as $nUserId) {
                            $isPartner = core_Packs::isInstalled('colab') && core_Users::isContractor($nUserId);
                            if (!doc_Folders::haveRightFor('single', $id, $nUserId)) {
                                if($isPartner){
                                    if(!colab_Threads::haveRightFor('list', (object)array('folderId' => $id), $nUserId)){
                                        continue;
                                    } else {
                                        $url = array('colab_Threads', 'list', 'folderId' => $id);
                                    }
                                } else {
                                    continue;
                                }
                            }
                            
                            bgerp_Notifications::add($msg, $url, $nUserId, $priority);
                        }
                    } elseif ($exOpenThreadsCnt > 0 && $rec->openThreadsCnt == 0) {
                        // Изчистване на нотификации за отворени теми в тази папка
                        $url = array('doc_Threads', 'list', 'folderId' => $rec->id);
                        bgerp_Notifications::clear($url, '*');

                        $url = array('colab_Threads', 'list', 'folderId' => $rec->id);
                        bgerp_Notifications::clear($url, '*');
                    }
                }
            }
        }
    }
    
    
    /**
     * Връща статистиката за документите в папката
     *
     * @param int $folderId
     *
     * @return array
     */
    public static function getStatistic($folderId)
    {
        return self::updateStatistic($folderId, false);
    }
    
    
    /**
     * Обновява и връща статистиката за документите в папката
     *
     * @param int  $folderId
     * @param bool $forced
     *
     * @return array
     */
    public static function updateStatistic($folderId, $forced = true)
    {
        $fRec = self::fetch($folderId);
        if (!$fRec) {
            return array();
        }
        
        // Ако не е форсирано, при наличие на запис да не се обновява
        if (!$forced) {
            if (isset($fRec->statistic)) {
                
                return $fRec->statistic;
            }
        }
        
        $tQuery = doc_Threads::getQuery();
        $tQuery->where(array("#folderId = '[#1#]'", $folderId));
        $tQuery->groupBy('visibleForPartners,state,firstDocClass');
        
        $tQuery->XPR('cnt', 'int', 'COUNT(*)');
        
        $tQuery->show('visibleForPartners,state,firstDocClass,cnt');
        
        $statisticArr = array();
        
        while ($tRec = $tQuery->fetch()) {
            $statisticArr[$tRec->visibleForPartners][$tRec->state][$tRec->firstDocClass] = $tRec->cnt;
            
            if ($tRec->state != 'rejected') {
                $statisticArr[$tRec->visibleForPartners]['_notRejected'][$tRec->firstDocClass] ??= 0;
                $statisticArr[$tRec->visibleForPartners]['_notRejected'][$tRec->firstDocClass] += $tRec->cnt;
                $statisticArr['_all']['_notRejected'][$tRec->firstDocClass] ??= 0;
                $statisticArr['_all']['_notRejected'][$tRec->firstDocClass] += $tRec->cnt;
            }

            $statisticArr['_all'][$tRec->state][$tRec->firstDocClass] ??= 0;
            $statisticArr['_all'][$tRec->state][$tRec->firstDocClass] += $tRec->cnt;
            $statisticArr['_all']['_all'][$tRec->firstDocClass] ??= 0;
            $statisticArr['_all']['_all'][$tRec->firstDocClass] += $tRec->cnt;
            $statisticArr['_all']['_all']['_all'] ??= 0;
            $statisticArr['_all']['_all']['_all'] += $tRec->cnt;
        }
        
        $fRec->statistic = $statisticArr;
        
        self::save($fRec, 'statistic');
        
        return $fRec->statistic;
    }
    
    
    /**
     * Връща масив с потребители, които ще се нотифицират за действия в папката
     *
     * @param stdClass $rec
     * @param bool $notifyPartners
     *
     * @return array
     */
    public static function getUsersArrForNotify($rec, $notifyPartners = false)
    {
        static $resArr = array();

        if (!empty($resArr[$rec->id])) {
            return $resArr[$rec->id];
        }
        
        $notifyArr = array();
        $notifyArr[$rec->inCharge] = $rec->inCharge;
        
        $oSharedArr = keylist::toArray($rec->shared);
        
        // Настройките на пакета
        $stopInvoke = core_ObjectConfiguration::$stopInvoke;
        core_ObjectConfiguration::$stopInvoke = true;
        $notifySharedConf = doc_Setup::get('NOTIFY_FOLDERS_SHARED_USERS');
        core_ObjectConfiguration::$stopInvoke = $stopInvoke;
        if ($notifySharedConf == 'no') {
            $sharedArr = array();
        } else {
            $sharedArr = $oSharedArr;
        }
        
        // Персоналните настройки на потребителите
        $pKey = crm_Profiles::getSettingsKey();
        $pName = 'DOC_NOTIFY_FOLDERS_SHARED_USERS';
        
        $settingsNotifyArr = core_Settings::fetchUsers($pKey, $pName);
        
        if ($settingsNotifyArr) {
            foreach ($settingsNotifyArr as $userId => $uConfArr) {
                if (($uConfArr[$pName] ?? null) == 'no') {
                    unset($sharedArr[$userId]);
                } elseif (($uConfArr[$pName] ?? null) == 'yes') {
                    if (!empty($oSharedArr[$userId])) {
                        $sharedArr[$userId] = $userId;
                    }
                }
            }
        }
        
        $notifyArr += $sharedArr;
        
        $key = doc_Folders::getSettingsKey($rec->id);
        $folOpeningNotifications = core_Settings::fetchUsers($key, 'folOpenings');
        
        // В зависимост от избраната персонална настройка добавяме/премахваме от масива
        foreach ((array) $folOpeningNotifications as $userId => $folOpening) {
            if (($folOpening['folOpenings'] ?? null) == 'no') {
                unset($notifyArr[$userId]);
            } elseif (($folOpening['folOpenings'] ?? null) == 'yes') {
                
                // Може да е абониран, но да няма права
                if (doc_Folders::haveRightFor('single', $rec->id, $userId)) {
                    $notifyArr[$userId] = $userId;
                }
            }
        }
        
        $currUserId = core_Users::getCurrent();
        
        // Премахваме анонимния, системния и текущия потребител
        unset($notifyArr[0]);
        unset($notifyArr[-1]);
        unset($notifyArr[$currUserId]);
        
        $rNotifyArr = array();
        foreach ($notifyArr as $kUId => $uId) {
            if (doc_Folders::haveRightFor('single', $rec->id, $uId)) {
                $rNotifyArr[$kUId] = $uId;
            }
        }

        // Ако папката е споделена и достъпна към партньори, да се добавят и споделените партньори към нея
        if($notifyPartners) {
            if(core_Packs::isInstalled('colab')){
                $partnersArr = colab_Folders::getSharedUsers($rec->id);
                foreach ($partnersArr as $partnerId){
                    if (colab_Threads::haveRightFor('list', (object) array('folderId' => $rec->id), $partnerId)) {
                        $rNotifyArr[$partnerId] = $partnerId;
                    }
                }
            }
        }

        $resArr[$rec->id] = $rNotifyArr;
        
        return $resArr[$rec->id];
    }
    
    
    /**
     * Обновява информацията за корицата на посочената папка
     */
    public static function updateByCover($id)
    {
        $q = doc_Folders::getQuery();
        $q->show('*');
        $q->limit(1);
        $rec = $q->fetch($id);
        
        if (!$rec) {
            
            return;
        }

        $coverMvc = cls::get($rec->coverClass);
        $mustSave = false;

        if (!$rec->coverId) {
            expect($coverRec = $coverMvc->fetch("#folderId = {$id}"));
            $rec->coverId = $coverRec->id;
            $mustSave = true;
        } else {
            expect($coverRec = $coverMvc->fetch($rec->coverId));
        }

        $coverRec->title = $coverMvc->getFolderTitle($coverRec->id, false);
        $isRevert = ($rec->state == 'rejected' && $coverRec->state != 'rejected');
        $isReject = ($rec->state != 'rejected' && $coverRec->state == 'rejected');
        $isClosed = ($rec->state != 'closed' && $coverRec->state == 'closed');
        $isActivated = ($rec->state == 'closed' && in_array($coverRec->state, array('active', 'draft')));
        $fields = 'title,inCharge,access,shared';
        
        foreach (arr::make($fields) as $field) {
            if ($rec->{$field} != $coverRec->{$field}) {
                $rec->{$field} = $coverRec->{$field};
                $mustSave = true;
            }
        }
        
        if ($isReject) {
            $rec->state = 'rejected';
            $mustSave = true;
        }
        
        if ($isRevert) {
            $rec->state = $coverRec->state;
            $mustSave = true;
        }
        
        if ($isClosed) {
            $rec->state = 'closed';
            $mustSave = true;
        }
        
        if ($isActivated) {
            $rec->state = 'active';
            $mustSave = true;
        }

        if (!$mustSave && !empty($rec->id)) {
            if (cls::get('doc_Folders')->getSearchKeywords($rec) != $rec->searchKeywords) {
                $mustSave = true;
            }
        }
        
        if ($mustSave) {
            if ($isRevert || !$rec->state) {
                if ($rec->state != 'closed') {
                    $rec->state = 'open';
                }
            }
            
            static::save($rec);
            
            // Ако сега сме направили операцията възстановяване
            if ($isRevert || !$rec->state) {
                self::updateFolderByContent($rec->id);
            }
            
            // URL за нотификациите
            $keyUrl = array('doc_Threads', 'list', 'folderId' => $id);
            
            // Ако оттегляме
            if ($isReject) {
                
                // Скриваме нотификациите
                bgerp_Notifications::setHidden($keyUrl, 'yes');
                
                // Скриваме последно
                bgerp_Recently::setHidden('folder', $id, 'yes');
            } elseif ($isRevert) {
                
                // Скриваме нотификациите
                bgerp_Notifications::setHidden($keyUrl, 'no');
                
                // Скриваме последно
                bgerp_Recently::setHidden('folder', $id, 'no');
            }
        }
    }
    
    
    /**
     * Създава празна папка за посочения тип корица
     * и връща нейното $rec->id
     */
    public static function createNew($coverMvc)
    {
        $rec = new stdClass();
        $rec->coverClass = core_Classes::getId($coverMvc);
        
        expect($rec->coverClass);
        
        // Задаваме няколко параметъра по подразбиране за
        $rec->status = '';
        $rec->allThreadsCnt = 0;
        $rec->openThreadsCnt = 0;
        $rec->last = dt::verbal2mysql();
        
        static::save($rec);
        
        return $rec->id;
    }
    
    
    /**
     * Изпълнява се след начално установяване(настройка) на doc_Folders
     *
     * @todo Да се махне
     */
    public static function on_AfterSetupMVC($mvc, &$res)
    {
        $query = $mvc->getQuery();
        
        while ($rec = $query->fetch()) {
            if (($rec->state != 'active') && ($rec->state != 'rejected') && ($rec->state != 'opened') && ($rec->state != 'closed')) {
                $rec->state = 'active';
                $mvc->save($rec, 'state');
                $res .= "<li style='color:red'> {$rec->title} - active";
            }
        }
    }
    
    
    /**
     * Интерфейсен метод на doc_ContragentDataIntf
     */
    public static function getContragentData($id)
    {
        //Вземаме данните за ковъра от папката
        $folder = doc_Folders::fetch($id, 'coverClass, coverId');
        if (!$folder) {
            return new stdClass();
        }
        
        //id' то на класа, който е ковър на папката
        $coverClass = $folder->coverClass;
        $contragentData = new stdClass();
        
        //Ако класа поддържа интерфейса doc_ContragentDataIntf
        if (cls::haveInterface('doc_ContragentDataIntf', $coverClass)) {
            //Името на класа
            $className = Cls::get($coverClass);
            
            //Контрагентните данни, взети от класа
            $contragentData = $className::getContragentData($folder->coverId);
        }

        return $contragentData;
    }
    
    
    /**
     * Добавя към заявка необходимите условия, така че тя да връща само папките, достъпни за
     * даден потребител.
     *
     * @param core_Query $query
     * @param int        $userId     key(mvc=core_Users)
     * @param bool       $viewAccess - Възможно най - много права за папката
     */
    public static function restrictAccess_(&$query, $userId = null, $viewAccess = true)
    {
        if ($query->mvc->className != 'doc_Folders') {
            // Добавя необходимите полета от модела doc_Folders
            if (!($query->fields['folderAccess'] ?? null)) {
                $query->EXT('folderAccess', 'doc_Folders', 'externalName=access,externalKey=folderId');
            }

            if (!($query->fields['folderInCharge'] ?? null)) {
                $query->EXT('folderInCharge', 'doc_Folders', 'externalName=inCharge,externalKey=folderId');
            }

            if (!($query->fields['folderShared'] ?? null)) {
                $query->EXT('folderShared', 'doc_Folders', 'externalName=shared,externalKey=folderId');
            }
        }
    }
    
    
    /**
     * Връща езика на папката от държавата на визитката
     *
     * Първо проверява в обръщенията, после в папката
     *
     * @param int $id - id' то на папката
     *
     * @return string $lg - Двубуквеното означение на предполагаемия език на имейла
     */
    public static function getLanguage($id)
    {
        // Ако няма стойност, връщаме
        if (!$id) {
            
            return ;
        }
        
        // id' то на класа, който е корица
        $coverClassId = doc_Folders::fetchField($id, 'coverClass');
        
        // Името на корицата на класа
        $coverClass = cls::getClassName($coverClassId);
        
        // Ако корицата не е Лице или Фирма
        if (($coverClass != 'crm_Persons') && ($coverClass != 'crm_Companies')) {
            
            return ;
        }
        
        // Вземаме държавата
        $classRec = $coverClass::fetch("#folderId = '{$id}'", 'country');
        
        // Ако няма въведена държава
        if (empty($classRec->country)) {
            
            return ;
        }
        
        // Вземаме стринга с официалните езици
        $lgStr = drdata_Countries::fetchField($classRec->country, 'languages');
        
        // Ако няма нищо
        if (!$lgStr) {
            
            return ;
        }
        
        // Превръщаме в масив
        $lgArr = explode(',', $lgStr);
        
        // Обхождаме масива
        foreach ((array) $lgArr as $lg) {
            
            // Ако няам език прескачаме
            if (!$lg) {
                continue;
            }
            
            // Първия добър език
            return strtolower($lg);
        }
    }
    
    
    /**
     * Връща папката по подразбиране за текущия потребител
     * Ако има дефинирана 'корпоративна' сметка за имейли, то папката е корпоративната имейл-кутия на потребителя
     * В противен случай, се връща куп със заглавие 'Документите на {Names}'
     */
    public static function getDefaultFolder($userId = null)
    {
        if (!$userId) {
            $names = core_Users::getCurrent('names');
            $nick = core_Users::getCurrent('nick');
        } else {
            $names = core_Users::fetchField($userId, 'names');
            $nick = core_Users::fetchField($userId, 'nick');
        }
        
        $rec = new stdClass();
        $rec->inCharge = $userId;
        $rec->access = 'private';
        
        $conf = core_Packs::getConfig('email');
        $defaultSentBox = $conf->EMAIL_DEFAULT_SENT_INBOX;
        
        if ($defaultSentBox && ($inboxId = email_Outgoings::getDefaultInboxId(null, $userId))) {
            $inboxRec = email_Inboxes::fetch($inboxId);
            
            $rec->email = $inboxRec->email;
            $rec->accountId = $inboxRec->accountId;
            $folderId = email_Inboxes::forceCoverAndFolder($rec);
        } else {
            
            // Контракторите да нямат корпоративна кутия
            if (core_Users::isContractor($userId)) {
                $corpAccRec = '';
            } else {
                $corpAccRec = email_Accounts::getCorporateAcc();
            }
            
            if ($corpAccRec) {
                $rec->email = "{$nick}@{$corpAccRec->domain}";
                $rec->accountId = $corpAccRec->id;
                $folderId = email_Inboxes::forceCoverAndFolder($rec);
            } else {
                $rec->name = "Документите на {$nick}";
                $folderId = doc_UnsortedFolders::forceCoverAndFolder($rec);
            }
        }
        
        return $folderId;
    }
    
    
    /**
     * Връща линка на папката във вербален вид
     *
     * @param array $params - Масив с частите на линка
     * @param $params['Ctr'] - Контролера
     * @param $params['Act'] - Действието
     * @param $params['folderId'] - id' то на папката
     *
     * @return core_ET|FALSE - Линк
     */
    public static function getVerbalLink($params)
    {
        // Проверяваме дали е число
        $folderId = $params['folderId'] ?? null;
        if (!is_numeric($folderId)) {
            
            return false;
        }
        
        // Записите за папката
        $rec = static::fetch($folderId);
        
        $haveRight = static::haveRightFor('single', $rec);
        $ctr = $params['Ctr'] ?? null;
        
        if (!$haveRight && ((strtolower((string) $ctr) == 'colab_threads') || strtolower((string) $ctr) == 'doc_threads')) {
            if (core_Users::haveRole('partner') && core_Packs::isInstalled('colab')) {
                $haveRight = colab_Folders::haveRightFor('single', $rec);
                if ($haveRight) {
                    if (strtolower((string) $ctr) == 'doc_threads') {
                        $params['Ctr'] = 'colab_Threads';
                    }
                }
            }
        }
        
        // Ако няма права и е със секретен достъп
        if (!$rec || (!($haveRight) && $rec->access == 'secret')) {
            
            return false;
        }
        
        // Заглавието на файла във вербален вид
        $title = static::getVerbal($rec, 'title');
        
        // Иконата на папката
        $sbfIcon = static::getIconImg($rec, $haveRight);
        
        if (Mode::is('text', 'plain')) {
            
            // Ескейпваме плейсхолдърите и връщаме титлата
            $res = core_ET::escape($title);
        } elseif (Mode::is('text', 'xhtml') || !$haveRight) {
            $res = new ET("<span class='linkWithIcon' style='background-image:url({$sbfIcon});'> [#1#] </span>", $title);
        } else {
            
            // Дали линка да е абсолютен
            $isAbsolute = Mode::is('text', 'xhtml') || Mode::is('printing');
            
            // Линка
            if ((strtolower((string) $ctr) == 'colab_threads') && !core_Users::haveRole('partner')) {
                $params['Ctr'] = 'doc_Threads';
            }
            $link = toUrl($params, $isAbsolute);
            
            // Атрибути на линка
            $attr = array();
            $attr['class'] = 'linkWithIcon';
            $attr['style'] = "background-image:url({$sbfIcon});";
            $attr['target'] = '_blank';
            
            // Създаваме линк
            $res = ht::createLink($title, $link, null, $attr);
        }
        
        return $res;
    }
    
    
    public static function fetchCoverClassId($id)
    {
        return static::fetchField($id, 'coverClass');
    }
    
    
    /**
     * Името на класа на корицата на папка
     *
     * @param int $id key(mvc=doc_Folders)
     *
     * @return string име на PHP клас-наследник на core_Mvc
     */
    public static function fetchCoverClassName($id)
    {
        $folderClass = static::fetchCoverClassId($id);
        $folderClassName = cls::getClassName($folderClass);
        
        return $folderClassName;
    }
    
    
    public static function fetchCoverId($id)
    {
        return static::fetchField($id, 'coverId');
    }
    
    
    /**
     * Инстанция на корицата.
     *
     * Резултата има всички методи, налични в мениджъра на корицата
     *
     * @param int|stdClass $id идентификатор или запис на папка
     *
     * @return core_ObjectReference
     */
    public static function getCover($id)
    {
        expect($rec = static::fetchRec($id));
        
        $cover = new core_ObjectReference($rec->coverClass, $rec->coverId);
        
        return $cover;
    }
    
    
    /**
     * Добавя ограничение за дати на създаване/модифициране в заявката
     *
     * @param core_Query    $query
     * @param datetime|NULL $from
     * @param datetime|NULL $to
     * @param int           $delay
     * @param string        $dateField
     */
    public static function prepareRepairDateQuery(&$query, $from, $to, $delay, $dateField = 'modifiedOn')
    {
        if (isset($from)) {
            if (isset($delay)) {
                $from = dt::subtractSecs($delay, $from);
            }
            
            $query->where(array("#{$dateField} >= '[#1#]'", $from));
        }
        
        if (!isset($to)) {
            $to = dt::now();
        }
        
        if (isset($delay)) {
            $to = dt::subtractSecs($delay, $to);
        }
        
        $query->where(array("#{$dateField} <= '[#1#]'", $to));
    }


    /**
     * Сумира броячите от отделните етапи на поправката.
     */
    public static function mergeRepairResults($results, $additional)
    {
        foreach ($additional as $field => $count) {
            $results[$field] = ($results[$field] ?? 0) + $count;
        }

        return $results;
    }
    
    
    /**
     * Поправка на структурата на папките
     *
     * @param datetime $from
     * @param datetime $to
     * @param int      $delay
     *
     * @return array
     */
    public static function repair($from = null, $to = null, $delay = 10)
    {
        // Изкючваме логването
        $isLoging = core_Debug::$isLogging;
        core_Debug::$isLogging = false;
        try {
            $resArr = array();

            $unsortedFolders = 'doc_UnsortedFolders';
            $unsortedFolderId = core_Classes::getId($unsortedFolders);

            $currUser = core_Users::getCurrent();
            if ($currUser <= 0) {
                $currUser = core_Users::getFirstAdmin();
            }
            $currUser = ($currUser) ? $currUser : 1;

            $query = self::getQuery();

            // Подготвяме данните за търсене
            self::prepareRepairDateQuery($query, $from, $to, $delay, 'createdOn');

            // Търсим документи с развалени стойности
            $query->where('#inCharge IS NULL');
            $query->orWhere('#inCharge <= 0');
            $query->orWhere('#coverClass IS NULL');
            $query->orWhere('#coverId IS NULL');
            $query->orWhere('#title IS NULL');

            $query->limit(500);

            while ($rec = $query->fetch()) {
                try {
                    // Ако има папка без собственик
                    if (!isset($rec->inCharge) || ($rec->inCharge <= 0)) {
                        $resArr['inCharge'] = ($resArr['inCharge'] ?? 0) + 1;
                        $rec->inCharge = $currUser;
                        self::save($rec, 'inCharge');
                        self::logNotice('Добавен е собственик на папката', $rec->id);
                    }

                    // Ако липсва coverClass, да е на несортираните
                    if (!isset($rec->coverClass)) {
                        $resArr = self::mergeRepairResults($resArr, self::moveToUnsorted($rec, $currUser));
                    }

                    // Ако няма coverId
                    if (!isset($rec->coverId)) {
                        $resArr = self::mergeRepairResults($resArr, self::moveToUnsorted($rec, $currUser));
                    }

                    // Ако няма заглвиет, използваме заглавието от документа
                    if (!isset($rec->title)) {
                        $resArr['title'] = ($resArr['title'] ?? 0) + 1;
                        $coverMvc = cls::get($rec->coverClass);
                        $rec->title = $coverMvc->getFolderTitle($rec->coverId, false);
                        self::save($rec, 'title');
                        self::logNotice("Добавено заглавие на корица {$rec->coverId}");
                    }

                    self::logNotice('Папката е обновена, защото има развалени данни', $rec->id);

                    // Обновяваме папката
                    self::updateFolderByContent($rec->id);
                } catch (ErrorException $e) {
                    reportException($e);
                }
            }

            // Ако е зададено да се поправят всички стойности
            if (doc_Setup::get('REPAIR_ALL') == 'yes') {
                $resArr = self::mergeRepairResults($resArr, self::repairAll($from, $to, $delay));
            }

            return $resArr;
        } finally {
            core_Debug::$isLogging = $isLoging;
        }
    }


    /**
     * Проверка и поправка на всички записи
     *
     * @param datetime $from
     * @param datetime $to
     * @param int      $delay
     *
     * @return array
     */
    public static function repairAll($from = null, $to = null, $delay = 10)
    {
        $resArr = array();
        $query = self::getQuery();
        
        self::prepareRepairDateQuery($query, $from, $to, $delay, 'createdOn');
        
        while ($rec = $query->fetch()) {
            $mustRepair = false;
            
            try {
                // Поправяме документите, които няма инстанция или липсва запис за тях
                if (cls::load($rec->coverClass, true)) {
                    $inst = cls::get($rec->coverClass);
                    
                    if (!$inst->fetch($rec->coverId, '*', false)) {
                        $mustRepair = true;
                    }
                } else {
                    $mustRepair = true;
                }
            } catch (ErrorException $e) {
                reportException($e);
                
                continue;
            }
            
            if ($mustRepair) {
                try {
                    $resArr = self::mergeRepairResults($resArr, self::moveToUnsorted($rec));
                } catch (ErrorException $e) {
                    reportException($e);
                    
                    continue;
                }
            }
        }
        
        return $resArr;
    }
    
    
    /**
     * Поправка на структурата на кориците
     *
     * @param datetime $from
     * @param datetime $to
     * @param int      $delay
     *
     * @return array
     */
    public static function repairCover($from = null, $to = null, $delay = 10)
    {
        $resArr = array();
        
        // Изкючваме логването
        $isLoging = core_Debug::$isLogging;
        core_Debug::$isLogging = false;
        try {
            // Всички документи, които имат интерфейса
            $clsArr = core_Classes::getOptionsByInterface('doc_FolderIntf', 'name');

            $fArr = array();

            foreach ($clsArr as $clsId => $clsName) {
                if ($clsName == 'doc_Folders') {
                    continue;
                }

                if (!cls::load($clsName, true)) {
                    continue ;
                }

                $coverInst = cls::get($clsName);
                $coverId = core_Classes::getId($coverInst);

                $cQuery = $coverInst->getQuery();

                // Подготвяме данните за търсене
                self::prepareRepairDateQuery($cQuery, $from, $to, $delay);

                $cQuery->where("#folderId IS NOT NULL AND #folderId != ''");

                while ($cRec = $cQuery->fetch()) {
                    if (!$cRec->folderId) {
                        continue;
                    }

                    // Ако ще се проверяват всички записи
                    if (doc_Setup::get('REPAIR_ALL') == 'yes') {
                        $fRec = false;
                        if ($cRec->folderId) {
                            $fRec = doc_Folders::fetch($cRec->folderId, '*', false);
                        }

                        // Ако няма такава папка
                        if (!$fRec) {
                            try {
                                $cRec->folderId = null;
                                $coverInst->save($cRec, 'folderId');
                                $coverInst->logNotice('Нулирано грешно "folderId"', $cRec->id);
                                $resArr['folderId'] = ($resArr['folderId'] ?? 0) + 1;
                                continue;
                            } catch (ErrorException $e) {
                                reportException($e);
                            }
                        } else {

                            // Ако корицата не отговаря с данните на папката
                            if ($fRec->coverClass != $coverId || $fRec->coverId != $cRec->id) {
                                $newFolderId = doc_Folders::fetchField(array("#coverClass = '[#1#]' AND #coverId = '[#2#]'", $coverId, $cRec->id), 'id', false);

                                try {
                                    if ($newFolderId) {
                                        $cRec->folderId = $newFolderId;
                                        $coverInst->save($cRec, 'folderId');
                                        $coverInst->logNotice('Променено грешно "folderId"', $cRec->id);
                                        $resArr['folderId'] = ($resArr['folderId'] ?? 0) + 1;
                                    } else {
                                        // Съществуваща корица не се заменя с чужда заради грешен folderId.
                                        $owner = !empty($fRec->coverClass) && cls::load($fRec->coverClass, true) ? cls::get($fRec->coverClass) : null;
                                        if (!empty($fRec->coverId) && $owner instanceof core_Mvc && $owner->fetch($fRec->coverId, '*', false)) {
                                            $cRec->folderId = null;
                                            if ($coverInst->save($cRec, 'folderId')) {
                                                $resArr['folderId'] = ($resArr['folderId'] ?? 0) + 1;
                                                $coverInst->logNotice('Нулирано folderId, принадлежащо на друга корица', $cRec->id);
                                            }
                                            continue;
                                        }

                                        $fRec->coverClass = $coverId;
                                        $fRec->coverId = $cRec->id;
                                        self::save($fRec, 'coverClass, coverId', 'IGNORE');
                                        self::logNotice('Промяна на coverClass и coverId', $fRec->id);
                                        $resArr['coverId'] = ($resArr['coverId'] ?? 0) + 1;
                                    }
                                } catch (ErrorException $e) {
                                    reportException($e);
                                }
                            }
                        }
                    }

                    // Премахва повтарящите се folderId
                    if (!empty($fArr[$cRec->folderId])) {

                        // Избираме най-добрият запис
                        $cPoints = self::getPointsForRec($cRec);
                        $aPoints = self::getPointsForRec($fArr[$cRec->folderId]['rec']);

                        if ($cPoints == $aPoints) {
                            $cLastUsedOn = $cRec->lastUsedOn ?? null;
                            $aLastUsedOn = $fArr[$cRec->folderId]['rec']->lastUsedOn ?? null;
                            if ($cLastUsedOn > $aLastUsedOn) {
                                $cPoints++;
                            }
                        }

                        try {
                            // Нулираме folderId на записа с по-малко точки
                            if ($aPoints > $cPoints) {
                                $cRec->folderId = null;
                                $coverInst->save($cRec, 'folderId');
                                $coverInst->logNotice('Нулирано повтарящо се "folderId"', $cRec->id);
                            } else {
                                $sInst = cls::get($fArr[$cRec->folderId]['cls']);
                                $fArr[$cRec->folderId]['rec']->folderId = null;
                                $sInst->logNotice('Нулирано повтарящо се "folderId"', $fArr[$cRec->folderId]['rec']->id);
                                $sInst->save($fArr[$cRec->folderId]['rec'], 'folderId');

                                // Добавяме новите стойности в масива
                                $fArr[$cRec->folderId]['cls'] = $clsName;
                                $fArr[$cRec->folderId]['rec'] = $cRec;
                            }
                            $resArr['folderId'] = ($resArr['folderId'] ?? 0) + 1;
                        } catch (ErrorException $e) {
                            reportException($e);
                        }
                    } else {
                        $fArr[$cRec->folderId]['cls'] = $clsName;
                        $fArr[$cRec->folderId]['rec'] = $cRec;
                    }
                }
            }

            return $resArr;
        } finally {
            core_Debug::$isLogging = $isLoging;
        }
    }


    /**
     * Опитва се да извлече точки за записа
     *
     * @param stdClass $rec
     *
     * @return float
     */
    protected static function getPointsForRec($rec)
    {
        $points = 0;
        
        $points = strlen((string) ($rec->searchKeywords ?? ''));
        
        if (($rec->state ?? null) == 'rejected') {
            $points -= 1000;
        }
        
        if (empty($rec->lastUsedOn)) {
            $points -= 100;
        }
        
        return $points;
    }
    
    
    /**
     * Прави миграция на папките към несортирани. Използва се при поправка на документите.
     *
     * @param stdClass $rec
     * @param NULL|int $currUser
     *
     * @return array
     */
    protected static function moveToUnsorted($rec, $currUser = null)
    {
        $resArr = array();
        $unsortedFolders = 'doc_UnsortedFolders';
        $unsortedFolderId = core_Classes::getId($unsortedFolders);
        
        if (!$currUser) {
            $currUser = core_Users::getCurrent();
            if ($currUser <= 0) {
                $currUser = core_Users::getFirstAdmin();
            }
            $currUser = ($currUser) ? $currUser : 1;
        }
        
        if (($rec->coverClass ?? null) != $unsortedFolderId) {
            $oldCoverClass = $rec->coverClass ?? null;
            self::logNotice("Променен клас на корица от {$oldCoverClass} на {$unsortedFolderId}");
            
            $resArr['coverClass'] = ($resArr['coverClass'] ?? 0) + 1;
            $rec->coverClass = $unsortedFolderId;
            $rec->coverId = null;
            self::save($rec, 'coverClass, coverId');
        }
        
        $resArr['coverId'] = ($resArr['coverId'] ?? 0) + 1;
        
        $oldCoverId = $rec->coverId;
        
        // Създаваме документ и използваме id-то за coverId
        $unRec = new stdClass();
        $unRec->name = 'LaF ' . $rec->title . ' ' . $unsortedFolders::count();
        $unRec->inCharge = $currUser;
        $unRec->folderId = $rec->id;
        $rec->coverId = $unsortedFolders::save($unRec);
        
        self::save($rec, 'coverId');
        
        self::logNotice("Променено id на папка от {$oldCoverId} на {$rec->coverId}");
        
        return $resArr;
    }
    
    
    /**
     * Екшън за поправка на структурите в документната система
     */
    public function act_Repair()
    {
        requireRole('admin');
        $html = '';
        core_Debug::$isLogging = false;
        
        $Folders = cls::get('doc_Folders');
        set_time_limit($Folders->count());
        $html .= $Folders->repair();
        
        $Containers = cls::get('doc_Containers');
        set_time_limit($Containers->count());
        $html .= $Containers->repair();
        
        $Router = cls::get('email_Router');
        set_time_limit($Router->count());
        $html .= $Router->repair();
        
        return new Redirect(array('core_Packs'), $html);
    }
    
    
    /**
     * Връща иконата на папката според достъпа
     *
     * @params object $rec - Данните за записа
     *
     * @param bool $haveRight - Дали има права за single
     *
     * @return string $sbfImg - Иконата
     */
    public static function getIconImg($rec, $haveRight = false)
    {
        switch ($rec->access) {
            case 'secret':
                $img = 'folder_key.png';
            break;
            
            case 'private':
                if ($haveRight) {
                    $img = 'folder_user.png';
                } else {
                    $img = 'lock.png';
                }
            
            break;
            
            case 'team':
            case 'public':
            default:
                $img = 'folder-icon.png';
            break;
        }
        
        // Дали линка да е абсолютен
        $isAbsolute = Mode::is('text', 'xhtml') || Mode::is('printing');
        
        
        // Връщаме sbf линка до иконата
        $imgSrc = ht::getThemeIcon('img/16/' . $img);
        
        if ($imgSrc === 'img/16/' . $img && log_Browsers::isRetina()) {
            $tempIcon = 'img/32/' . $img;
            if (getFullPath($tempIcon)) {
                $imgSrc = $tempIcon;
            }
        }
        
        $sbfImg = sbf($imgSrc, '"', $isAbsolute);
        
        return $sbfImg;
    }
    
    
    /**
     * Връща масив с всички активни потребители, които имат достъп до дадена папка
     *
     * @param doc_Folders $folderId      - id на папката
     * @param bool        $removeCurrent - Дали да се премахне текущия потребител от резултатите
     *
     * @return array $sharedUsersArr - Масив с всички споделени потребители
     *
     * @deprecated
     */
    public static function getSharedUsersArr($folderId, $removeCurrent = false)
    {
        // Масив с потребителите, които имат права за папката
        $sharedUsersArr = array();
        
        // Вземаме всички активни потребители
        $userQuery = core_Users::getQuery();
        $userQuery->where("#state='active'");
        while ($rec = $userQuery->fetch()) {
            
            // Ако потребителя има права за single в папката
            if (doc_Folders::haveRightFor('single', $folderId, $rec->id)) {
                
                // Добавяме в масива
                $sharedUsersArr[$rec->id] = core_Users::getVerbal($rec, 'nick');
            }
        }
        
        // Ако е зададен да се премахне текущия потребител от масива и има такъв потребител
        if ($removeCurrent && ($currUser = core_Users::getCurrent())) {
            
            // Премахваме от масива текущия потребител
            unset($sharedUsersArr[$currUser]);
        }
        
        return $sharedUsersArr;
    }
    
    
    /**
     * Добавя типа на папката към полетата за търсене
     *
     * @param doc_Folders $mvc
     * @param string      $searchKeywords
     * @param object      $rec
     */
    public static function on_AfterGetSearchKeywords($mvc, &$searchKeywords, $rec)
    {
        if (empty($rec->coverClass)) return ;

        $class = cls::get($rec->coverClass);
        $title = $class->getTitle();
        
        if ($class instanceof core_Master) {
            $singleTitle = $class->singleTitle;
            if ($singleTitle && ($title != $singleTitle)) {
                $title .= ' ' . $singleTitle;
            }
        }
        
        $searchKeywords .= ' ' . plg_Search::normalizeText($title);
        
        // Добавя ключовии думи за държавата и на bg и на en
        if (($class->className == 'crm_Companies' || $class->className == 'crm_Persons') && !empty($rec->coverId)) {
            $countryId = $class->fetchField($rec->coverId, 'country');
            if ($countryId) {
                $searchKeywords = drdata_Countries::addCountryInBothLg($countryId, $searchKeywords);
            }
        }

        if (!empty($rec->coverId)) {
            $plugins = arr::make($class->loadList, true);
            if (($plugins['plg_Search'] ?? null) || method_exists($class, 'getSearchKeywords')) {
                $searchKeywords .= ' ' . $class->getSearchKeywords($rec->coverId);
            }
        }
    }
    
    
    /**
     * Връща ключа за персонална настройка
     *
     * @param int $id
     *
     * @return string
     */
    public static function getSettingsKey($id)
    {
        $key = 'doc_Folders::' . $id;
        
        return $key;
    }
    
    
    /**
     * Може ли текущия потребител да пороменя сетингите на посочения потребител/роля?
     *
     * @param string   $key
     * @param int|NULL $userOrRole
     *
     * @see core_SettingsIntf
     *
     * @return bool
     */
    public static function canModifySettings($key, $userOrRole = null)
    {
        // За да може да промени трябва да има достъп до сингъла на папката
        // Да променя собствените си настройки или да е admin|ceo
        
        list(, $id) = explode('::', $key) + [null, null];
        
        $currUser = core_Users::getCurrent();
        
        if (!doc_Folders::haveRightFor('single', $id, $currUser)) {
            
            return false;
        }
        
        if (!$userOrRole) {
            
            return true;
        }
        
        if ($currUser == $userOrRole) {
            
            return true;
        }
        
        if (haveRole('admin, ceo', $currUser)) {
            
            return true;
        }
        
        return false;
    }
    
    
    /**
     * Подготвя формата за настройки
     *
     * @param core_Form $form
     *
     * @see core_SettingsIntf
     */
    public function prepareSettingsForm(&$form)
    {
        // Задаваме таба на менюто да сочи към документите
        Mode::set('pageMenu', 'Документи');
        Mode::set('pageSubMenu', 'Всички');
        $this->currentTab = 'Теми';
        
        // Вземаме id на папката от ключа
        list(, $folderId) = explode('::', $form->rec->_key ?? '') + [null, null];
        
        // Определяме заглавито
        $rec = $this->fetch($folderId);
        if (!$rec) {
            return;
        }

        $row = $this->recToVerbal($rec, 'title');
        $form->title = 'Настройка на|* ' . $row->title;

        // Личният изглед не се редактира от името на друг потребител или екип.
        $view = core_ListSettings::getView('doc_Threads');
        if ($view && ($form->rec->_userOrRole ?? null) == core_Users::getCurrent()) {
            $threads = cls::get('doc_Threads');
            if (core_ListSettings::enabled($threads) && $threads->haveRightFor('list')) {
                $this->prepareThreadView($form, $threads, $view);
            }
        }
        
        // Добавяме функционални полета
        $form->FNC('newDoc', 'enum(default=Автоматично, yes=Винаги, no=Никога)', 'caption=Известяване при->Нов документ, input=input');
        $form->FNC('newThread', 'enum(default=Автоматично, yes=Винаги, no=Никога)', 'caption=Известяване при->Нова тема, input=input');
        $form->FNC('newPending', 'enum(default=Автоматично, yes=Винаги, no=Никога)', 'caption=Известяване при->Създаване на заявка, input=input');
        $form->FNC('stateChange', 'enum(default=Автоматично, yes=Винаги, no=Никога)', 'caption=Известяване при->Промяна на състоянието на документ, input=input');
        $form->FNC('folOpenings', 'enum(default=Автоматично, yes=Винаги, no=Никога)', 'caption=Известяване при->Отворени теми, input=input');
        $form->FNC('personalEmailIncoming', 'enum(default=Автоматично, yes=Винаги, no=Никога)', 'caption=Известяване при->Личен имейл, input=input');
        if (empty($form->threadView)) {
            $form->FNC('perPage', core_ListSettings::PAGE_SIZE_TYPE, 'caption=Теми на една страница->Брой, input=input');
            $form->FNC('ordering', 'enum(default=Автоматично, ' . doc_Threads::filterList . ')', 'caption=Подредба на темите->Правило, input=input');
        }
        
        $pu = core_Roles::fetchByName('powerUser');
        $form->FNC('shareUsers', "type_Keylist(mvc=core_Users, select=nick, where=#state !\\= \\'rejected\\' AND #roles LIKE \\'%|{$pu}|%\\', allowEmpty)", 'caption=Група от потребители за споделяне->Потребители, input=input, allowEmpty');
        $form->FNC('shareFromThread', 'enum(default=Автоматично, yes=Да, no=Не)', 'caption=Група от потребители за споделяне->От нишката, input=input');
        $form->FNC('shareMaxCnt', 'int(min=0)', 'caption=Група от потребители за споделяне->Макс. брой, input=input, allowEmpty');
        
        $form->FNC('defaultEmail', 'key(mvc=email_Inboxes,select=email,allowEmpty)', 'caption=Адрес|* `From` за изходящите писма от тази папка->Имейл, input=input');
        
        // Показва се само когато се настройват всички потребители
        $form->FNC('closeTime', 'time(suggestions=1 ден|3 дни|7 дни)', "caption=Автоматично затваряне на нишките след->Време, allowEmpty, input=input, settingForAll={$rec->inCharge}");
        
        $form->FNC('showDocumentsAsButtons', 'keylist(mvc=core_Classes,select=title)', "caption=Документи|*&#44; |които да се показват като бързи бутони в папката->Документи, allowEmpty, input=input, settingForAll={$rec->inCharge}");
        
        // Изходящ имейл по-подразбиране за съответната папка
        try {
            $userId = null;
            if (($form->rec->_userOrRole ?? 0) > 0) {
                $userId = $form->rec->_userOrRole;
            }
            
            // Личните имейли на текущия потребител
            $fromEmailOptions = email_Inboxes::getFromEmailOptions($folderId, $userId, false);
        } catch (core_exception_Expect $e) {
            $fromEmailOptions = array('');
        }
        $form->setOptions('defaultEmail', $fromEmailOptions);
        
        // Подготвяме опциите за избор на документ в папката
        $docSuggestionsArr = core_Classes::getOptionsByInterface('doc_DocumentIntf', 'title');
        
        // Ако проекта няма папка, взимаме ид-то на първата папка проект за да филтрираме възможните документи
        // които могат да се добавтя към папка проект
        if (!$folderId) {
            $query = $this->getQuery();
            $query->where('#folderId IS NOT NULL');
            $query->show('folderId');
            $query->orderBy('id', 'ASC');
            $folderId = $query->fetch()->folderId ?? null;
        }
        
        // За всяко предложение, проверяваме може ли да бъде добавен
        // такъв документ като нова нишка в папката
        foreach ($docSuggestionsArr as $classId => $name) {
            if (!cls::load($classId, true)) continue;
            $clsInst = cls::get($classId);
            if (!$folderId || !$clsInst->canAddToFolder($folderId)) {
                unset($docSuggestionsArr[$classId]);
            }
        }
        
        if (empty($docSuggestionsArr)) {
            $form->setField('showDocumentsAsButtons', 'input=none');
        } else {
            $form->setSuggestions('showDocumentsAsButtons', $docSuggestionsArr);
        }
        
        $form->setDefault('shareFromThread', 'default');
        $form->setDefault('folOpenings', 'default');
        $form->setDefault('newPending', 'default');
        $form->setDefault('stateChange', 'default');
        $form->setDefault('perPage', 'default');
        $form->setDefault('ordering', 'default');
        $form->setDefault('personalEmailIncoming', 'default');
        $form->setDefault('newThread', 'default');
        $form->setDefault('newDoc', 'default');
        // Записът на изгледа не бива да заменя наследен лимит за споделяне.
        if (empty($form->threadView)) {
            $form->setDefault('shareMaxCnt', 10);
        }

        // Сетваме стринг за подразбиране
        $defaultStr = 'По подразбиране|*: ';
        
        // Ако сме в мобилен режим, да не е хинт
        $paramType = Mode::is('screenMode', 'narrow') ? 'unit' : 'hint';
        
        // Сетваме стойност по подразбиране
        $form->setParams('folOpenings', array($paramType => $defaultStr . '|Винаги'));
        if (empty($form->threadView)) {
            $form->setParams('perPage', array($paramType => $defaultStr . '20'));
        }
        $form->setParams('ordering', array($paramType => $defaultStr . '|Първо отворените'));
    }
    
    
    /**
     * Броят теми в папката има предимство пред личния за този екран.
     */
    private function prepareThreadView($form, $threads, $view)
    {
        $prefs = core_ListSettings::load($threads);
        $form->threadView = $view;
        $form->threadPreferences = $prefs;
        $form->folderPerPage = $form->rec->perPage ?? 'default';
        $form->formAttr['id'] = 'listSettingsForm';
        $group = 'Изглед на темите->';
        core_ListSettings::addColumnFields($form, $view, $prefs, $group);
        $form->setInfoBeforeField($view['preview'] ? 'lines' : 'columns',
            '<small>' . tr('Колоните и редовете в клетка важат за всички папки на този екран.') . '</small>');
        $form->FNC('ordering', 'enum(default=Автоматично, ' . doc_Threads::filterList . ')', "caption={$group}Подредба, input=input");
        $form->FNC('pageScope', 'enum(folder=Само за тази папка,all=По подразбиране за всички папки)', "caption={$group}Обхват за броя теми, input=input, maxRadio=0, class=w75, mandatory");
        $form->setDefault('pageScope', 'folder');
        $form->FNC('perPage', core_ListSettings::PAGE_SIZE_TYPE, "caption={$group}Теми на страница, input=input, mandatory");

        // При смяна на обхвата показваме неговата стойност, без да презареждаме формата.
        $inherited = core_Settings::fetchKey($form->rec->_key ?? '', core_Users::getCurrent(), false);
        $default = $threads->listItemsPerPage;
        $folderDefault = $inherited['perPage'] ?? $prefs['perPage'] ?? $default;
        $form->setFieldAttr('pageScope', array(
            'data-folder' => $form->folderPerPage,
            'data-all' => $prefs['perPage'] ?? 'default',
            'data-folder-default' => $folderDefault,
            'data-all-default' => $default,
            'onchange' => "var p = $(this.form.elements.perPage), d = this.dataset;"
                . " p.find('option:first').text(d.auto + ' (' + d[this.value + 'Default'] + ')');"
                . " p.val(d[this.value]).trigger('change');",
            'data-auto' => tr('Автоматично'),
        ));
        $size = Request::get('pageScope') === 'all' ? $default : $folderDefault;
        $form->getFieldType('perPage')->options['default'] = 'Автоматично|* (' . $size . ')';

        // Нулирането засяга само личния изглед, без да записва формата на папката.
        if ($prefs) {
            $form->toolbar->addSbBtn('Нулирай изгледа', 'reset', array(
                'order' => 11, 'ef_icon' => 'img/16/arrow_refresh.png',
                'formaction' => core_ListSettings::getEditUrl($threads, $view, getRetUrl()),
                'warning' => 'Да се върне ли стандартният изглед за всички папки на този екран? Промените по папката няма да бъдат записани.',
            ));
        }
    }


    /**
     * Проверява формата за настройки
     *
     * @param core_Form $form
     *
     * @see core_SettingsIntf
     */
    public function checkSettingsForm(&$form)
    {
        if (empty($form->threadView)) {
            // Стара форма след смяна на темата или на режима на екрана.
            if (Request::get('pageScope') !== null) {
                $form->setError('perPage', 'Отворете настройките отново от списъка с теми');
            }

            return;
        }

        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
        expect(($form->rec->_userOrRole ?? null) == core_Users::getCurrent());
        $all = ($form->rec->pageScope ?? null) === 'all';
        $form->newThreadPreferences = core_ListSettings::readPreferences($form, $form->threadView, $form->threadPreferences, $all);
        if (!$form->isSubmitted()) {
            return;
        }

        // В ключа на папката остават само нейните настройки.
        if ($all) {
            $form->rec->perPage = $form->folderPerPage;
        }
        unset($form->rec->pageScope, $form->rec->columns, $form->rec->lines);
    }


    public static function on_AfterSaveSettings($mvc, $form, &$retUrl)
    {
        if (empty($form->threadView)) {
            return;
        }

        $view = $form->threadView;
        core_ListSettings::savePreferences($view, $form->threadPreferences, $form->newThreadPreferences, $retUrl);
        if (($form->rec->perPage ?? 'default') != $form->folderPerPage) {
            unset($retUrl[$view['pageVar']], $retUrl['PerPage']);
        }
    }
    
    
    /**
     * Затваряне на нишки в папки
     */
    public static function cron_AutoClose()
    {
        $allSysTeamId = type_UserOrRole::getAllSysTeamId();
        
        $sQuery = core_Settings::getQuery();
        $sQuery->where(array("#userOrRole = '[#1#]'", $allSysTeamId));
        $sQuery->where("#key LIKE 'doc_Folders%'");
        
        $sQuery->orderBy('modifiedOn', 'DESC');
        
        $fKeyArr = array();
        
        while ($sRec = $sQuery->fetch()) {
            if (!$sRec->data) {
                continue;
            }

            $closeTimeData = is_array($sRec->data) ? ($sRec->data['closeTime'] ?? '') : '';
            if (!trim((string) $closeTimeData)) {
                continue;
            }
            
            $folderId = $sRec->objectId;
            
            if (!$folderId) {
                continue ;
            }
            
            $fRec = doc_Folders::fetch($folderId);
            
            if (!$fRec || $fRec->state == 'rejected') {
                continue ;
            }
            
            // Ако няма отворение нишки в статистиката
            if (empty($fRec->statistic['_all']['opened'])) {
                continue ;
            }
            
            $closeTime = dt::subtractSecs($sRec->data['closeTime']);
            
            $tQuery = doc_Threads::getQuery();
            $tQuery->where(array("#modifiedOn <= '[#1#]'", $closeTime));
            $tQuery->where(array("#folderId = '[#1#]'", $folderId));
            $tQuery->where("#state = 'opened'");
            
            while ($tRec = $tQuery->fetch()) {
                $tRec->state = 'closed';
                
                doc_Threads::save($tRec, 'state');
                doc_Threads::updateThread($tRec->id);
                doc_Threads::logWrite('Затвори нишка', $tRec->id);
            }
        }
    }
    
    
    /**
     * Връща опции за избор на папки, чиито корици имат определен интерфейс
     *
     * @param string $interface     - име на интерфейс
     * @param array  $ignoreFolders - масив с ид-та на папки за игнориране
     *
     * @return array $options - масив с опции
     */
    public static function getOptionsByCoverInterface($interface, $ignoreFolders = array(), $sortByName = false)
    {
        $options = array();
        
        $query = doc_Folders::getQuery();
        $contragents = core_Classes::getOptionsByInterface($interface, 'title');
        $contragents = array_keys($contragents);
        $query->in('coverClass', $contragents);
        $query->where("#state != 'rejected'");
        doc_Folders::restrictAccess($query);
        
        if ($ignoreFolders) {
            $query->notIn('id', $ignoreFolders);
        }
        
        $query->show('title');
        while ($rec = $query->fetch()) {
            $options[$rec->id] = doc_Folders::getVerbal($rec, 'title');
        }

        if($sortByName){
            natsort($options);
        }

        return $options;
    }
    
    
    /**
     * Подготовка на опции за key2
     */
    public static function getSelectArr($params, $limit = null, $q = '', $onlyIds = null, $includeHiddens = false)
    {
        $query = self::getQuery();
        
        if (!empty($params['excludeArr'])) {
            $query->notIn('id', $params['excludeArr']);
        }

        if (!empty($params['orderBy'])) {
            $query->orderBy($params['orderBy']);
        } else {
            $query->orderBy('last=DESC');
        }
        
        // Ако има зададен интерфейс за кориците, взимат се само тези папки, чиито корици имат интерфейса
        if (isset($params['coverInterface'])) {
            $coverClasses = core_Classes::getOptionsByInterface($params['coverInterface'], 'title');
            $coverClasses = array_keys($coverClasses);
            $query->in('coverClass', $coverClasses);
        }
        
        // Ако изрично са посочени класовете на кориците които да извлечем
        if (isset($params['coverClasses'])) {
            $skipCoverClasses = array();
            $exceptCoverClasses = explode('|', $params['coverClasses']);
            if (is_array($exceptCoverClasses)) {
                foreach ($exceptCoverClasses as $cName) {
                    $skipCoverClasses[] = cls::get($cName)->getClassId();
                }
            }
            $query->in('coverClass', $skipCoverClasses);
        }

        // Ако има филтър по документи в папката
        if (isset($params['containingDocumentIds'])) {
            $documentIds = arr::make($params['containingDocumentIds'], true);
            if(countR($documentIds)){

                // Извличане с кеширане на папките, в които има създадени посочените документи
                $cacheKey = "containing|" . implode('|', $documentIds);
                $folderIds = core_Cache::get('doc_Folders', $cacheKey);
                if (!is_array($folderIds)) {
                    $Containers = cls::get('doc_Containers');
                    $cQuery = $Containers->getQuery();
                    $cQuery->in('docClass', $documentIds);
                    $cQuery->show('folderId');
                    $cQuery->groupBy('folderId');
                    $cQuery->limit(20);
                    $cQuery->orderBy('createdOn', 'DESC');
                    $folderIds = $Containers->callOnReplica(function () use ($cQuery) {

                        return arr::extractValuesFromArray($cQuery->fetchAll(), 'folderId');
                    });
                    if(countR($folderIds)) {
                        core_Cache::set('doc_Folders', $cacheKey, $folderIds, 10);
                    }
                }

                if(countR($folderIds)) {
                    $query->in('id', $folderIds);
                } else {
                    $query->where("1=2");
                }
            }
        }
        
        $viewAccess = true;
        if (($params['restrictViewAccess'] ?? null) == 'yes') {
            $viewAccess = false;
        }

        $me = cls::get(get_called_class());
        
        $me->restrictAccess($query, null, $viewAccess);
        
        if (!$includeHiddens) {
            $query->where("#state != 'rejected' AND #state != 'closed'");
        }
        
        if ($params['where'] ?? null) {
            $query->where($params['where']);
        }
        
        if (is_array($onlyIds)) {
            if (!countR($onlyIds)) {
                
                return array();
            }
            
            $ids = implode(',', $onlyIds);
            expect(preg_match("/^[0-9\,]+$/", $ids), $ids, $onlyIds);
            
            $query->where("#id IN ({$ids})");
        } elseif (ctype_digit("{$onlyIds}")) {
            $query->where("#id = {$onlyIds}");
        }
        
        if ($threadId = ($params['moveThread'] ?? null)) {
            $tRec = doc_Threads::fetch($threadId);
            expect($doc = doc_Containers::getDocument($tRec->firstContainerId));
            $doc->getInstance()->restrictQueryOnlyFolderForDocuments($query, $viewAccess);
        }
        
        $titleFld = $params['titleFld'] ?? 'title';
        $query->EXT('class', 'core_Classes', 'externalKey=coverClass,externalName=title');
        $query->XPR('searchFieldXpr', 'text', "LOWER(CONCAT(' ', #{$titleFld}))");
        
        if ($q) {
            $strict = false;
            if ($q[0] == '"') {
                $strict = true;
            }
            
            $q = trim(preg_replace("/[^a-z0-9\p{L}]+/ui", ' ', $q));
            
            $q = mb_strtolower($q);
            
            if ($strict) {
                $qArr = array(str_replace(' ', '.*', $q));
            } else {
                $qArr = explode(' ', $q);
            }
            
            $pBegin = type_Key2::getRegexPatterForSQLBegin();
            foreach ($qArr as $w) {
                $query->where(array("#searchFieldXpr REGEXP '(" . $pBegin . "){1}[#1#]'", $w));
            }
        }
        
        if ($limit) {
            $query->limit($limit);
        }
        
        $query->show("id,searchFieldXpr,class, {$titleFld}");
        
        $res = array();

        while ($rec = $query->fetch()) {
            $res[$rec->id] = trim((string) $rec->{$titleFld}) . ' (' . $rec->class . ')';
        }
        
        return $res;
    }
    
    
    /**
     * Връща хеша за листовия изглед. Вика се от bgerp_RefreshRowsPlg
     *
     * @param string $status
     *
     * @return string
     *
     * @see plg_RefreshRows
     */
    public static function getContentHash_(&$status)
    {
        // Премахваме color стилове
        $status = preg_replace('/style\s*=\s*(\'|")color:\#[a-z0-9]{3,6}(\'|")/i', '', $status);
    }
    
    
    /**
     * Прави подробни линкове към папките
     *
     * @param mixed  $folderArr - списък с папки
     * @param string $inline    - на един ред разделени с `,` или да се върнат като масив
     * @param boolean $showTypeInName - да се показва ли типа на папката до името ѝ
     *
     * @return array|string - линковете към папките
     */
    public static function getVerbalLinks($folderArr, $inline = false, $showTypeInName = false)
    {
        $res = array();
        $folderArr = (is_array($folderArr)) ? $folderArr : keylist::toArray($folderArr);
        
        foreach ($folderArr  as $folderId) {
            $folderRec = doc_Folders::fetch($folderId);
            if (!$folderRec) {
                continue;
            }

            $folderRow = doc_Folders::recToVerbal($folderRec);
            if($showTypeInName){
                $res[$folderId] = "{$folderRow->title} ({$folderRow->type})";
            } else {
                $res[$folderId] = $folderRow->title;
            }
        }
        
        $res = ($inline === true) ? implode(', ', $res) : $res;
        
        return $res;
    }
    
    
    /**
     * Връща id на папка от класа и id-то на корицата й
     *
     * @param string|int $coverClass
     * @param int        $coverId
     *
     * @return int
     */
    public static function getIdByCover($coverClass, $coverId)
    {
        expect($mvc = cls::get($coverClass));
        expect($rec = $mvc->fetch($coverId));
        
        return $rec->folderId;
    }


    /**
     * Клониране на настройките от една папка на друга
     *
     * @param int $fromFolderId - ид на папка от, която да се клонират
     * @param int $toFolderId   - ид на папка, на която да се копират
     * @return void
     */
    public static function cloneFolderSettings($fromFolderId, $toFolderId)
    {
        expect($fromFolderId);
        expect($toFolderId);

        $oldSettingFolderKey = doc_Folders::getSettingsKey($fromFolderId);
        $newSettingFolderKey = doc_Folders::getSettingsKey($toFolderId);

        $oldKey = core_Settings::prepareKey($oldSettingFolderKey);
        $settingQuery = core_Settings::getQuery();
        $settingQuery->where("#key = '{$oldKey}' AND #objectId = {$fromFolderId}");
        $settingQuery->orderBy('id', 'asc');

        while($oldSettingRec = $settingQuery->fetch()){
            core_Settings::setValues($newSettingFolderKey, $oldSettingRec->data, $oldSettingRec->userOrRole);
        }
    }


    /**
     * Връща хендлъра на папка от вида #F<id>
     *
     * @param int|stdClass $id - id на папката или запис
     * @return string|null     - хендлър (напр. "#F44528") или null ако няма такава папка
     */
    public static function getHandle($id)
    {
        $id = is_object($id) ? $id->id : $id;

        if (!$id || !static::fetchField($id)) return null;

        return '#' . static::$folderAbbr . $id;
    }


    /**
     * От хендлър на папка от вида #F<id> връща id на папката
     *
     * @param string $handle - хендлър (с или без водещ #, напр. "#FXXXX")
     * @return stdClass|null - id на папката или null ако хендлърът е невалиден/няма такава папка
     */
    public static function getByHandle($handle)
    {
        $handle = trim($handle);

        if (!strlen($handle)) {

            return null;
        }
        if (type_Int::isInt($handle)) {

            $id = (int) $handle;
        } else {

            $pattern = '/^#?' . preg_quote(static::$folderAbbr, '/') . '([0-9]{1,10})$/';
            if (!preg_match($pattern, $handle, $matches)) {
                return null;
            }
            $id = (int) $matches[1];
        }
        $rec = static::fetch($id);

        // Проверяваме че реално съществува такава папка
        if (!is_object($rec)) {

            return null;
        }

        return $rec;
    }


    /**
     * Преди рендиране на таблицата
     */
    protected static function on_BeforeRenderListTable($mvc, &$res, $data)
    {
        $data->listTableMvc->FLD('handle', 'varchar', 'tdClass=small leftCol small-field');
    }
}
