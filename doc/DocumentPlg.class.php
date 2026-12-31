<?php


/**
 * Клас 'doc_DocumentPlg'
 *
 * Плъгин за мениджърите на документи
 *
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class doc_DocumentPlg extends core_Plugin
{
    /**
     * Плъгини, които да се закачат
     */
    public $loadInMvc = 'doc_LikesPlg';
    
    
    /**
     * Състояния
     */
    public static $stateArr = array(
        'draft' => 'Чернова',
        'pending' => 'Заявка',
        'waiting' => 'Чакащо',
        'active' => 'Активирано',
        'opened' => 'Отворено',
        'closed' => 'Приключено',
        'hidden' => 'Скрито',
        'rejected' => 'Оттеглено',
        'stopped' => 'Спряно',
        'wakeup' => 'Събудено',
        'free' => 'Освободено',
        'template' => 'Шаблон');
    
    
    /**
     * Извиква се след описанието на модела
     */
    public function on_AfterDescription(&$mvc)
    {
        expect($mvc instanceof core_Master, 'Документите трябва да са наследници на core_Master', get_class($mvc));
        
        // Добавяме полета свързани с организацията на документооборота
        $mvc->FLD('folderId', 'key(mvc=doc_Folders,select=title)', 'caption=Папка,input=none,column=none,silent,input=hidden');
        $mvc->FLD('threadId', 'key(mvc=doc_Threads)', 'caption=Нишка->Топик,input=none,column=none,silent,input=hidden');
        $mvc->FLD('containerId', 'key(mvc=doc_Containers)', 'caption=Нишка->Документ,input=none,column=none,oldFieldName=threadDocumentId');
        $mvc->FLD(
            'originId',
            'key(mvc=doc_Containers)',
            'caption=Нишка->Оригинал,input=hidden,column=none,silent,oldFieldName=originContainerId'
        );
        
        // Ако липсва, добавяме поле за състояние
        if (empty($mvc->fields['state'])) {
            plg_State::setStateField($mvc);
        }
        
        // Ако липсва, добавяме поле за съхранение на състоянието преди reject
        if (empty($mvc->fields['brState'])) {
            $mvc->FLD(
                'brState',
                cls::get('type_Enum', array('options' => self::$stateArr)),
                'caption=Състояние преди оттегляне,column=none,input=none'
            );
        }
        
        // Добавя интерфейс за папки
        $mvc->interfaces = arr::make($mvc->interfaces);
        setPartIfNot($mvc->interfaces, 'doc_DocumentIntf', 'doc_DocumentIntf');
        setPartIfNot($mvc->interfaces, 'acc_RegisterIntf', 'acc_RegisterIntf');

        setPartIfNot($mvc, 'addDocumentLinks', array());
        setPartIfNot($mvc, 'addLinkedDocumentToOriginId', false);
        setPartIfNot($mvc, 'addLinkedOriginFieldNames', array('originId'));

        // Добавя поле за последно използване
        if (!isset($mvc->fields['lastUsedOn'])) {
            $mvc->FLD('lastUsedOn', 'datetime(format=smartTime)', 'caption=Последна употреба,input=none,column=none');
        }
        
        // Добавяне на полета за created
        if (empty($mvc->fields['createdOn'])) {
            $mvc->FLD('createdOn', 'datetime(format=smartTime)', 'caption=Създаване||Created, notNull, input=none');
        }

        if (empty($mvc->fields['createdBy'])) {
            $mvc->FLD('createdBy', 'key(mvc=core_Users)', 'caption=Създал||Creator, notNull, input=none');
        }

        // Добавяне на полета за modified
        $mvc->FLD('modifiedOn', 'datetime(format=smartTime)', 'caption=Промяна||Modified,input=none');
        $mvc->FLD('modifiedBy', 'key(mvc=core_Users)', 'caption=Променил||Modified By,input=none');
        
        if (empty($mvc->fields['activatedOn'])) {
            $mvc->FLD('activatedOn', 'datetime(format=smartTime)', 'caption=Активиране||Activated,input=none');
        }
        
        if (empty($mvc->fields['activatedBy'])) {
            $mvc->FLD('activatedBy', 'key(mvc=core_Users)', 'caption=Активирал||Activated By,input=none');
        }
        
        // Вербализирането на ид-то да е без интервали за улеснение
        $mvc->setFieldTypeParams('id', array('noWhitespace' => true));
        
        // Ако има cid и Tab, показваме детайлите
        if (Request::get('Cid') && Request::get('Tab')) {
            
            // Ако има данни, преобразуваме ги в масив
            $mvc->details = arr::make($mvc->details);
            
            // Детайлите
            $mvc->details['Send'] = 'doclog_Documents';
            $mvc->details['Open'] = 'doclog_Documents';
            $mvc->details['Download'] = 'doclog_Documents';
            $mvc->details['Forward'] = 'doclog_Documents';
            $mvc->details['Print'] = 'doclog_Documents';
            $mvc->details['Changed'] = 'doclog_Documents';
            $mvc->details['Used'] = 'doclog_Documents';
            $mvc->details['History'] = 'doclog_Documents';
        }
        
        if (Request::get('Sid', 'int')) {
            $mvc->details = arr::make($mvc->details);
            $mvc->details['Expenses'] = 'doc_ExpensesSummary';
        }
        
        
        // Дали могат да се принтират оттеглените документи
        setPartIfNot($mvc, 'printRejected', false);
        
        // Дали може да се редактират активирани документи
        setPartIfNot($mvc, 'canEditActivated', false);

        setPartIfNot($mvc, 'canExportdoc', 'user');
        setPartIfNot($mvc, 'canForceexpenseitem', 'ceo,acc,purchase');

        setPartIfNot($mvc, 'canPsingle', 'user');
        setPartIfNot($mvc, 'pendingQueue', array());
        setPartIfNot($mvc, 'canPending', 'no_one');

        setPartIfNot($mvc, 'requireDetailForPending', true);

        setPartIfNot($mvc, 'mustUpdateUsed', false);
        setPartIfNot($mvc, 'canMovelast', 'powerUser');
        setPartIfNot($mvc, 'pendingUpdateModifiedArr', array());

        $mvc->setDbIndex('folderId');
        $mvc->setDbIndex('threadId');
        $mvc->setDbIndex('containerId');
        $mvc->setDbIndex('originId');
        
        // Закачане на плъгина за счетоводни пера, ако вече не е закачен
        $plugins = $mvc->getPlugins();
        if (!isset($plugins['acc_plg_Registry'])) {
            $mvc->load('acc_plg_Registry');
        }

        // Закачане на плъгина за тагване
        if (!isset($plugins['tags_plg_Add'])) {
            $mvc->load('tags_plg_Add');
        }

        $mvc->load('doc_plg_TxtExportable');
        $mvc->declareInterface('export_TxtExportIntf');

        $mvc->load('doc_plg_LlmExportable');
        $mvc->declareInterface('export_LlmExportIntf');

        $mvc->fetchFieldsBeforeDelete ??= '';
        if ($mvc->fetchFieldsBeforeDelete) {
            $mvc->fetchFieldsBeforeDelete .= ',';
        }
        $mvc->fetchFieldsBeforeDelete .= 'containerId';

        setPartIfNot($mvc, 'addSubTitleToList', false);
        setPartIfNot($mvc, 'minRangForEditForeignDoc', 'officer');
    }
    
    
    /**
     * Помощна функция за показване на текста на оригиналния файл във формата
     *
     * @param stdClass      $fRec
     * @param NULL|stdClass $form
     * @param NULL|string   $form
     */
    public static function showOriginalFile($fRec, $form = null, $localUrl = null)
    {
        $ext = fileman::getExt($fRec->name);
        
        // Вземаме уеб-драйверите за това файлово разширение
        $webdrvArr = fileman_Indexes::getDriver($ext, $fRec->name);
        
        // Обикаляме всички открити драйвери
        foreach ($webdrvArr as $drv) {
            
            // Стартираме процеса за извличане на данни
            $drv->startProcessing($fRec);
            
            // Комбиниране всички открити табове
            $tabsArr = arr::combine($tabsArr ?? [], $drv->getTabs($fRec));
        }
        
        $defTab = Request::get('currentTab');
        
        if (!$defTab) {
            if ($tabsArr['text'] ?? null) {
                $defTab = 'text';
            } else {
                if (($tabsArr['__defaultTab'] ?? null) && ($tabsArr['__defaultTab']->name ?? null)) {
                    $defTab = $tabsArr['__defaultTab']->name;
                } else {
                    $defTab = 'info';
                }
            }
        }
        
        $Indexes = cls::get('fileman_Indexes');
        $d = new stdClass();
        $d->tabs = $tabsArr;
        $d->currentTab = $defTab;
        $d->rec = $fRec;
        $d->fhName = 'fh';
        $d->retUrl = getRetUrl();
        
        if ($localUrl) {
            $d->localUrl = $localUrl;
        } else {
            $d->localUrl = toUrl(getCurrentUrl(), 'local');
        }
        
        $className = '';
        if (Mode::is('screenMode', 'wide')) {
            $className = "class='floatedElement'";
        }
        
        $renderRes = $Indexes->render($d);
        
        if ($form) {
            $form->layout = $form->renderLayout();
            $form->layout->append("<div {$className}>" . $renderRes . '</div>');
        }
        
        return $renderRes;
    }
    
    
    /**
     * След промяна в журнала със свързаното перо
     */
    public static function on_AfterJournalItemAffect($mvc, $rec, $item)
    {
        $listId = acc_Lists::fetchBySystemId('costObjects')->id;
        if (keylist::isIn($listId, $item->lists)) {
            doc_ExpensesSummary::updateSummary($rec->containerId, $item, true);
        }
    }
    
    
    /**
     * Дефолт имплементация на getItemRec
     *
     * @see acc_RegisterIntf
     */
    public static function on_AfterGetItemRec($mvc, &$res, $id)
    {
        if (!empty($res)) {
            
            return;
        }
        
        $result = null;
        
        if ($rec = $mvc->fetch($id)) {
            Mode::push('documentGetItemRec', true);
            $row = $mvc->getDocumentRow($rec->id);
            Mode::pop('documentGetItemRec');
            $num = '#' . $mvc->getHandle($rec->id);
            
            $result = (object) array(
                'num' => $num,
                'title' => $row->recTitle,
                'features' => array('Папка' => doc_Folders::getVerbal($rec->folderId, 'title')),
            );
        }
        
        $res = $result;
    }
    
    
    /**
     * Дефолт имплементация на getItemInUse
     *
     * @see acc_RegisterIntf
     */
    public static function on_AfterItemInUse($mvc, &$res, $id)
    {
    }
    
    
    /**
     *
     *
     * @param core_Mvc    $mvc
     * @param NULL|string $res
     * @param int         $id
     */
    public function on_AfterGetLangFromRec($mvc, &$res, $id)
    {
    }
    
    
    /**
     * Изпълнява се след подготовката на единичния изглед
     * Подготвя иконата за единичния изглед
     *
     * @param core_Mvc $mvc
     * @param object   $res
     * @param object   $data
     */
    public function on_AfterPrepareSingle($mvc, &$res, &$data)
    {
        if (empty($data->row)) {
            $data->row = new stdClass();
        }
        
        // Шаблонът на документа може да е подменил състоянието след вербализирането
        if (cls::haveInterface('doc_ApprovalIntf', $mvc) && !is_object($data->row->state ?? null)) {
            doc_ApprovalRequests::addStateHint($mvc, $data->rec, $data->row);
        }
        $data->row->HEADER_STATE = $data->row->state ?? null;
        if (!empty($data->row->HEADER_STATE) && core_page_Wrapper::isInternalV2()) {
            // Авторът и датата се добавят по-късно и остават извън етикета.
            $data->row->HEADER_STATE = new ET('<span class="document-state-label">[#1#]</span>', $data->row->HEADER_STATE);
        }
        $data->row->iconStyle = 'background-image:url("' . sbf($mvc->getIcon($data->rec->id), '', Mode::is('text', 'xhtml') || Mode::is('printing')) . '");';
        $data->row->LetterHead = $mvc->getLetterHead($data->rec, $data->row);
        
        if ($data->rec->state != 'rejected') {
            $tRec = doc_Threads::fetch($data->rec->threadId);
            $info = tr('Счетоводното отразяване на тази стопанска операция е спряно');

            if ($tRec && $tRec->firstContainerId == $data->rec->containerId) {
                if (doc_Threads::haveRightFor('startthread', $tRec)) {
                    $info = tr('Счетоводното отразяване на стопанските операции в тази нишка е спряно');
                    $info .= '. ' .tr('За да го включите, натиснете') . ' ';
                    $data->row->STOPPED_INFO = $info . ht::createLink(tr('Пускане'), array('doc_Threads', 'startthread', 'id' => $data->rec->threadId, 'retUrl' => true), 'Наистина ли искате да включите счетоводното отразяване на всички спрени документи в нишката|*?', 'class=small-padding-icon, ef_icon=img/16/stock_data_next.png, title=Пускане на счетоводното отразяване на всички спрени документи в нишката');
                }
            }
            
            if ($data->rec->state == 'stopped' && cls::haveInterface('acc_TransactionSourceIntf', $mvc)) {
                if (empty($data->row->STOPPED_INFO)) {
                    $data->row->STOPPED_INFO = $info;
                }
            }
        }
    }
    
    
    /**
     * Изпълнява се преди подготовката на единичния изглед
     * Пушва екшъна за принтиране в лога
     *
     * @param core_Mvc $mvc
     * @param object   $res
     * @param object   $data
     */
    public function on_BeforePrepareSingle($mvc, &$res, $data)
    {
        if (Request::get('Printing') && empty($data->__MID__)) {
            $lAct = array(
                'action' => doclog_Documents::ACTION_PRINT,
                'containerId' => $data->rec->containerId,
            );
            
            if ($actDataArr = Mode::get('doclogActionData')) {
                $lAct['data'] = new stdClass();
                foreach ($actDataArr as $fName => $val) {
                    $lAct['data']->{$fName} = $val;
                }
            }
            
            $data->__MID__ = doclog_Documents::saveAction($lAct);
            
            // Записваме екшъна, за да не се променя на shutdown
            doclog_Documents::popAction();
        }
        
        $data->tabTopParam = "TabTop{$data->rec->containerId}";
    }
    
    
    /**
     * Добавя бутони
     */
    public function on_AfterPrepareSingleToolbar($mvc, &$res, $data)
    {
        $retUrl = array($mvc, 'single', $data->rec->id);

        // Бутони за одобряващите на документа
        if (($data->rec->state ?? null) == 'pending' && cls::haveInterface('doc_ApprovalIntf', $mvc) && ($approvalRec = doc_ApprovalRequests::getWaiting($data->rec->containerId ?? null))) {
            if (doc_ApprovalRequests::haveRightFor('approve', $approvalRec)) {
                $data->toolbar->addBtn('Одобрение', array('doc_ApprovalRequests', 'approve', $approvalRec->id, 'ret_url' => true), 'id=btnApprove,order=9', 'ef_icon = img/16/tick-circle-frame.png,title=Одобряване или отказ на документа');
            }
        }

        if (isset($data->rec->id) && $mvc->haveRightFor('reject', $data->rec) && ($data->rec->state != 'rejected')) {
            $rejArr = array($mvc, 'reject', $data->rec->id);

            $data->toolbar->addBtn(
                'Оттегляне',
                $rejArr,
                "id=btnDelete{$data->rec->containerId},class=fright,warning=Наистина ли желаете да оттеглите документа?, row=2, order=40,title=" . tr('Оттегляне на документа'),
                'ef_icon = img/16/reject.png'
            );
        }
        
        if (isset($data->rec->id) && $mvc->haveRightFor('restore', $data->rec) && ($data->rec->state == 'rejected')) {
            $data->toolbar->removeBtn('*', (($mvc->printRejected ?? null) ? 'btnPrint' : null));
            $data->toolbar->addBtn(
                'Възстановяване',
                array(
                    $mvc,
                    'restore',
                    $data->rec->id
                ),
                "id=btnRestore{$data->rec->containerId},warning=Наистина ли желаете да възстановите документа?,order=32,title=" . tr('Възстановяване на документа'),
                'ef_icon = img/16/restore.png'
            );
        }
        
        if (($data->rec->state != 'draft') && ($data->rec->state != 'rejected')) {
            
            // Бутон за добавяне на коментар
            if (isset($data->rec->threadId) && doc_Comments::haveRightFor('add', (object) array('originId' => $data->rec->containerId, 'threadId' => $data->rec->threadId, 'folderId' => $data->rec->folderId))) {
                // Бутон за създаване на коментар
                $data->toolbar->addBtn(
                    'Коментар',
                    array(
                        'doc_Comments',
                        'add',
                        'originId' => $data->rec->containerId,
                        'ret_url' => $retUrl
                    ),
                        'onmouseup=saveSelectedTextToSession("' . $mvc->getHandle($data->rec->id) . '")',
                    "id=btnComment_{$data->rec->id},ef_icon = img/16/comment_add.png,title=" . tr('Добавяне на коментар към документа')
                );
            }
        }

        if ($data->rec->state != 'rejected') {
            // Добавяме бутон за създаване на задача
            if ($data->rec->containerId && doc_Linked::haveRightFor('addlink')) {
                Request::setProtected(array('inType', 'foreignId'));
                
                $doc = doc_Containers::getDocument($data->rec->containerId);
                
                if ($doc->haveRightFor('single')) {
                    $data->toolbar->addBtn('Връзка', array(
                        'doc_Linked',
                        'Link',
                        'foreignId' => $data->rec->containerId,
                        'inType' => 'doc',
                        'ret_url' => $retUrl
                    ), "id=btnLink_{$data->rec->id},ef_icon = img/16/doc_tag.png, title=Връзка към документа");
                }
            }
        }
        
        if ($mvc->haveRightFor('movelast', $data->rec)) {
            $data->toolbar->addBtn('Нова нишка', array($mvc, 'movelast', $data->rec->id, 'ret_url' => $retUrl),
                                   'order=19.99,row=2,ef_icon = img/16/application_go.png,title=' . tr('Създаване на нова нишка от документа'),
                                    array('warning' => 'Сигурни ли сте, че искате да създадете нова нишка от документа|*?'));
        }
        
        if ($mvc->haveRightFor('list') && $data->rec->state != 'rejected') {
            
            // По подразбиране бутона всички се показва на втория ред на тулбара
            setPartIfNot($mvc, 'allBtnToolbarRow', 3);
            
            $title = $mvc->getTitle();
            $title = tr($title);
            $title = mb_strtolower($title);

            $allUrl = $mvc->getAllBtnUrl($data->rec);
            $allUrl['ret_url'] = $retUrl;

            // Бутон за листване на всички обекти от този вид
            $data->toolbar->addBtn(
                'Всички', $allUrl,
                "class=btnAll,ef_icon=img/16/application_view_list.png, order=18, row={$mvc->allBtnToolbarRow}, title=" . tr('Всички') . ' ' . $title
            );
        }
        
        if ($mvc->haveRightFor('single', $data->rec) && !core_Users::haveRole('partner')) {
            $historyCnt = log_Data::getObjectCnt($mvc, $data->rec->id);
            
            if ($historyCnt) {
                $data->toolbar->addBtn(
                    "История|* ({$historyCnt})",
                    doclog_Documents::getLinkToSingle($data->rec->containerId, doclog_Documents::ACTION_HISTORY),
                "id=btnHistory{$data->rec->containerId}, row=3, order=19.5,title=" . tr('История на документа'),
                    'ef_icon = img/16/book_open.png'
                );
            }
        }
        
        if ($mvc->haveRightFor('exportdoc', $data->rec)) {
            Request::setProtected(array('classId', 'docId'));
            $data->toolbar->addBtn(
                'Експорт',
                toUrl(array('export_Export', 'Export', 'classId' => $mvc->getClassId(), 'docId' => $data->rec->id)),
                            "id=btnDownloadDoc{$data->rec->containerId}, row=2, order=19.6,title=" . tr('Експорт на документа'),
                'ef_icon = img/16/export.png'
            );
            Request::removeProtected(array('classId', 'docId'));
        }
        
        // Дали документа може да бъде разоден обект
        if ($mvc->haveRightFor('forceexpenseitem', $data->rec)) {
            $data->toolbar->addBtn(
                'Разходен обект',
                array($mvc, 'forceexpenseitem', $data->rec->id),
                    'warning=Наистина ли искате да направите документа разходен обект?, row=3,title=' . tr('Маркиране на документа като разходен обект'),
                'ef_icon = img/16/pin.png'
            );
        }
        
        if ($data->rec->threadId && ($tRec = doc_Threads::fetch($data->rec->threadId))) {
            if ($tRec->firstContainerId == $data->rec->containerId) {
                if (log_System::haveRightFor('list')) {
                    $data->toolbar->addBtn('Логове', array('log_Data', 'list', 'class' => 'doc_Threads', 'object' => $data->rec->threadId), 'ef_icon=img/16/memo.png, title=Разглеждане на логовете на нишката, order=19, row=3');
                }
            }
        }
        
        $classId = $mvc->getClassId();
        if (($mvc->createView ?? null) || ($classId && doc_TplManager::fetch(array("#docClassId = '[#1#]'", $classId)))) {
            if (doc_View::haveRightFor('add') && $mvc->haveRightFor('single', $data->rec->id)) {
                Request::setProtected(array('clsId', 'dataId'));
                $data->toolbar->addBtn('Изглед', array('doc_View', 'add', 'clsId' => $classId, 'dataId' => $data->rec->id, 'originId' => $data->rec->containerId, 'ret_url' => true), 'ef_icon=img/16/ui_saccordion.png, title=Друг изглед на документа, order=18, row=3');
            }
        }
        
        // Бутона за редакция да е на втори ред за другите потребители, при чернова документи
        if ($data->toolbar->buttons['btnEdit'] ?? null) {
            if ($data->rec->createdBy > 0 && $data->rec->createdBy != core_Users::getCurrent() && $data->rec->state == 'draft') {
                $data->toolbar->buttons['btnEdit']->attr['row'] = 2;
            }
        }
    }


    /**
     * Връща урл-то към всички записи
     */
    public static function on_AfterGetAllBtnUrl($mvc, &$res, $rec)
    {
        if(empty($res)){
            $res = array($mvc, 'listAll');
        }
    }


    /**
     * Дефолтно - 1 бутон "Нов" на класа (стария вид). Класове, които искат
     * няколко варианта за добавяне (напр. planning_Jobs - производство/разпад,
     * с различни URL параметри) дефинират собствен getNewBtnVariants()
     *
     * @see doc_Containers::getNewDocMenu()
     */
    public static function on_AfterGetNewBtnVariants($mvc, &$res, $rec)
    {
        if (empty($res)) {
            $res = array(array('title' => $mvc->singleTitle, 'icon' => $mvc->singleIcon, 'params' => array()));
        }
    }

    
    /**
     * Добавя бутон за показване на оттеглените записи
     */
    public function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        if (Request::get('Rejected')) {
            $data->toolbar->removeBtn('*');
            $data->toolbar->addBtn('Всички', array($mvc, 'listAll'), 'id=listBtn', 'ef_icon = img/16/application_view_list.png');
        } else {
            if (isset($data->rejQuery)) {
                $bin = plg_Rejected::getBinSummary($data->rejQuery);
                $data->rejectedCnt = $bin->count ?? 0;
                
                if ($data->rejectedCnt) {
                    $color = dt::getColorByTime($bin->modifiedOn ?? null);
                    $curUrl = getCurrentUrl();
                    $curUrl['Rejected'] = 1;
                    if (isset($data->pager->pageVar)) {
                        unset($curUrl[$data->pager->pageVar]);
                    }
                    $data->toolbar->addBtn("Кош|* ({$data->rejectedCnt})", $curUrl, 'id=binBtn,class=btn-bin fright,order=50', "ef_icon = img/16/bin_closed.png,style=color:#{$color};");
                }
            }
        }
    }
    
    
    /**
     * Добавя към титлата на списъчния изглед "[оттеглени]"
     */
    public function on_AfterPrepareListTitle($mvc, &$res, $data)
    {
        if (Request::get('Rejected')) {
            $data->title = new ET('[#1#]', tr($data->title));
            $data->title->append("&nbsp;<span class='state-rejected'>&nbsp;[" . tr('оттеглени') . ']&nbsp;</span>');
        }
    }
    
    
    /**
     * Извиква се преди подготовката на колоните
     */
    public static function on_AfterPrepareListFields($mvc, &$res, $data)
    {
        if (isset($mvc->listFieldsExtraLine)) {
            if (doc_Setup::get('LIST_FIELDS_EXTRA_LINE') != 'no') {
                list($listFieldsName,$listFieldsPos) = explode('=', $mvc->listFieldsExtraLine) + ['', ''];
                
                if (isset($data->listFields[$listFieldsName]) && $data->listFields[$listFieldsName][0] != '@') {
                    $data->listFields[$listFieldsName] = '@' . $data->listFields[$listFieldsName];
                }
                
                if ($listFieldsPos != 'bottom') {
                    $mvc->tableRowTpl = "<tbody class='rowBlock'>[#ADD_ROWS#][#ROW#]</tbody>";
                }
            }
        }
    }
    
    
    /**
     * Подготовка на филтър формата
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     */
    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $viewAccess = false;
        
        if ($mvc->haveRightFor('viewpsingle')) {
            $viewAccess = true;
        }
        
        doc_Threads::restrictAccess($data->query, null, $viewAccess);
    }
    
    
    /**
     *
     *
     * @param core_Master  $mvc
     * @param NULL|array   $res
     * @param int|stdClass $id
     */
    public static function on_AfterGetSingleUrlArray($mvc, &$res, $id)
    {
        if (!isset($res) || (is_array($res) && empty($res))) {
            if ($mvc->haveRightFor('viewpsingle', $id)) {
                if (is_object($id)) {
                    $id = $id->id;
                }
                
                $res = $mvc->GetUrlWithAccess($id);
            }
        }
    }
    
    
    /**
     * Извиква се след конвертирането на реда ($rec) към вербални стойности ($row)
     */
    public function on_AfterRecToVerbal(&$invoker, &$row, &$rec, $fields = array())
    {
        $state = $rec->state ?? null;
        if (isset($state) && ($invoker->addRowClass ?? null) !== false) {
            $row->ROW_ATTR['class'] = ($row->ROW_ATTR['class'] ?? '') . " state-{$state}";
        }
        $row->STATE_CLASS = $row->STATE_CLASS ?? '';
        if (isset($state)) {
            $row->STATE_CLASS .= " state-{$state}";
        }

        // Чакащото и отказаното одобрение се отбелязват при състоянието
        if (cls::haveInterface('doc_ApprovalIntf', $invoker)) {
            doc_ApprovalRequests::addStateHint($invoker, $rec, $row);
        }
        
        $row->modifiedDate = dt::mysql2verbal($rec->modifiedOn ?? null, 'd.m.Y');
        $row->createdDate = dt::mysql2verbal($rec->createdOn ?? null, 'd.m.Y');
        
        if (isset($fields['-single'])) {
            if (!($row->ident ?? null)) {
                $row->ident = '#' . $invoker->getHandle($rec->id);
            }

            if (!($row->singleTitle ?? null)) {
                $row->singleTitle = tr($invoker->singleTitle);
            }

            if ($rec->priority ?? null) {
                $row->DOCUMENT_PRIORITY_CLASS = 'priority-' . $rec->priority;
            }
            
            // Ако документа е скрит и е оттеглен, показваме от кого
            if (doc_HiddenContainers::isHidden($rec->containerId ?? null)) {
                if ($state == 'rejected') {
                    $tpl = new ET(tr('|* |от|* [#user#] |на|* [#date#]'));
                    $row->state .= $tpl->placeArray(array('user' => crm_Profiles::createLink($rec->modifiedBy), 'date' => dt::mysql2Verbal($rec->modifiedOn)));
                }
            }
        }
        
        if (isset($fields['-list'])) {
            if ($rec->folderId) {
                $row->folderId = doc_Folders::getFolderTitle($rec->folderId);
                
                if ($invoker->hasPlugin('plg_RowTools2')) {
                    if (doc_Folders::haveRightFor('single', $rec->folderId)) {
                        core_RowToolbar::createIfNotExists($row->_rowTools);
                        
                        $folderRec = doc_Folders::fetch($rec->folderId, 'title,openThreadsCnt');
                        if ($folderRec) {
                            $folderTitle = doc_Folders::getVerbal($folderRec, 'title');
                            $icon = ($folderRec->openThreadsCnt) ? 'img/16/folder-g.png' : 'img/16/folder-y.png';

                            $row->_rowTools->addLink(tr('Папка'), array('doc_Threads', 'list', 'folderId' => $rec->folderId), array('order' => 19, 'ef_icon' => $icon, 'title' => "Отваряне на папка|* \"{$folderTitle}\""));
                        }
                    }
                }
            }
        }
    }
    
    
    /**
     * Преди подготовка на данните за табличния изглед правим филтриране
     * на записите, които са (или не са) оттеглени и сортираме от нови към стари
     */
    public function on_BeforePrepareListRecs($mvc, &$res, $data)
    {
        if (!empty($data->query)) {
            if (Request::get('Rejected')) {
                $data->query->where("#state = 'rejected'");
            } elseif (empty($data->showRejectedRows)) {
                $data->rejQuery = clone($data->query);
                $data->query->where("#state != 'rejected' OR #state IS NULL");
                $data->rejQuery->where("#state = 'rejected'");
            }
            
            $data->query->orderBy('#createdOn', 'DESC');
        }
    }
    
    
    /**
     *
     *
     * @param core_Master $mvc
     * @param stdClass    $res
     * @param stdClass    $data
     */
    public function on_BeforePrepareListRows($mvc, &$res, $data)
    {
        Mode::push('forListRows', true);
    }
    
    
    /**
     *
     *
     * @param core_Master $mvc
     * @param stdClass    $res
     * @param stdClass    $data
     */
    public function on_AfterPrepareListRows($mvc, &$res, $data)
    {
        Mode::pop('forListRows');

        if (($mvc->addSubTitleToList ?? null) !== false) {
            foreach ($data->rows as $id => $row) {
                $subTitle = $mvc->getDocumentRow($id)->subTitle;

                if ($subTitle) {
                    $subTitle = "<div class='threadSubTitle'>{$subTitle}</div>";

                    if ($row->{$mvc->addSubTitleToList} instanceof core_ET) {
                        $row->{$mvc->addSubTitleToList}->append($subTitle);
                    } else {
                        $row->{$mvc->addSubTitleToList} = ($row->{$mvc->addSubTitleToList} ?? '') . $subTitle;
                    }
                }
            }
        }
    }
    
    
    /**
     * Изпълнява се преди запис
     */
    public function on_BeforeSave($mvc, $id, $rec, $fields = null)
    {
        $state = $rec->state ?? (empty($rec->id) ? ($mvc->firstState ?? null) : null);
        if (in_array($state, array('active', 'pending'))) {
            $savedFields = arr::make($fields, true);
            if ((!$savedFields || isset($savedFields['state'])) && (empty($rec->id) || $state != $mvc->fetchField($rec->id, 'state'))) {
                $candidate = $savedFields ? (object) array_intersect_key((array) $rec, $savedFields + array('id' => true)) : $rec;
                if (!doc_Files::checkBlanks($mvc, $candidate)) {
                    return false;
                }
            }
        }

        // Ако създаваме нов документ и ...
        if (empty($rec->id)) {
            foreach (arr::make($mvc->addLinkedOriginFieldNames ?? null) as $originFieldName){
                if(!empty($rec->{$originFieldName}) && $mvc->canAddDocumentToOriginAsLink($rec)){
                    $mvc->addDocumentLinks[spl_object_hash($rec)] = $rec;
                    break;
                }
            }

            // Опит за извличане на създателя
            $mvc->getCreatedBy($rec);

            // ... този документ няма ключ към папка и нишка, тогава
            // извикваме метода за рутиране на документа
            if (!isset($rec->folderId) || !isset($rec->threadId)) {
                $mvc->route($rec);
            }


            // ... този документ няма ключ към контейнер, тогава
            // създаваме нов контейнер за документите от този клас
            // и записваме връзка към новия контейнер в този документ
            if (!isset($rec->containerId)) {
                $rec->containerId = doc_Containers::create($mvc, $rec->threadId ?? null, $rec->folderId ?? null, $rec->createdOn ?? null, $rec->createdBy ?? null);
            }
            
            // Задаваме началното състояние по подразбиране
            if (empty($rec->state)) {
                $rec->state = ($mvc->firstState ?? null) ? $mvc->firstState : 'draft';
            }

            if (($rec->state == 'rejected') && (($mvc->firstState ?? null) != 'rejected') && (empty($rec->brState))) {
                $rec->brState = ($mvc->firstState ?? null) ? $mvc->firstState : 'draft';
            }

            // Задаваме стойностите на created полетата
            if (!isset($rec->createdBy)) {
                $rec->createdBy = Users::getCurrent() ? Users::getCurrent() : 0;
            }
            
            if (!isset($rec->createdOn)) {
                $rec->createdOn = dt::verbal2Mysql();
            }
        }

        // Задаваме стойностите на полетата за последно модифициране
        if (empty($rec->_notModified)) {
            $rec->modifiedBy = Users::getCurrent() ? Users::getCurrent() : 0;
            $rec->modifiedOn = dt::verbal2Mysql();
        }
        
        if (!Mode::is('MassImporting') && ((($rec->state ?? null) == 'draft' && !empty($rec->brState) && ($rec->brState ?? null) != 'rejected') || ($rec->state ?? null) != 'draft')) {
            if (!empty($rec->id)) {
                $oRec = $mvc->fetch($rec->id);
                if (!$oRec || ($rec->state ?? null) !== $oRec->state) {
                    $mvc->mustUpdateUsed = true;
                }
            } else {
                $mvc->mustUpdateUsed = true;
            }
        }
    }

    
    /**
     * Изпълнява се след запис на документ.
     * Ако е може се извиква обновяването на контейнера му
     */
    public static function on_AfterSave($mvc, &$id, $rec, $fields = null)
    {
        $fields = arr::make($fields, true);
        $rec->id = $rec->id ?? $id;
        if (!isset($rec->state)) {
            $rec->state = $mvc->fetchField($rec->id, 'state');
        }

        setPartIfNot($mvc, 'saveFileArr', array());
        $mvc->saveFileArr[$rec->id] = $rec;
        
        // Изтрива от кеша html представянето на документа
        // $key = 'Doc' . $rec->id . '%';
        // core_Cache::remove($mvc->className, $key);
        
        // Намира контейнера на документа
        $_fetchedRec = (!empty($rec->containerId)) ? null : $mvc->fetch($rec->id);
        $containerId = !empty($rec->containerId) ? $rec->containerId : (is_object($_fetchedRec) ? $_fetchedRec->containerId : null);
        
        // Възстановяваме (ако е необходимо) нишката ПРЕДИ да създадем/обновим контейнера
        // Това гарантира, че абонатите на оттеглени нишки все пак ще получат нотификация за
        // новопристигналия документ
        if (!empty($rec->threadId) && ($rec->state ?? null) != 'rejected') {
            doc_Threads::restoreThread($rec->threadId);
        }
        
        // Ако е намерен контейнера - обновява го
        if ($containerId) {
            $updateAll = true;
            
            if ($fields && !isset($fields['modifiedOn'])) {
                $updateAll = false;
            }

            // Одобряващите получават известие за одобрението, а не и за споделянето
            $approvers = !empty($rec->_approvalToSend) ? ($rec->_approvalToSend['ruleRec']->approvers ?? null) : null;
            Mode::push('docApprovalSkipShareNotify', $approvers);
            try {
                doc_Containers::update($containerId, $updateAll, $rec->_notModified ?? null);
            } finally {
                Mode::pop('docApprovalSkipShareNotify');
            }
        }
        
        // Само при активиране и оттегляне, се обновяват използванията на документи в документа
        if ($mvc->mustUpdateUsed) {
            $usedDocuments = $mvc->getUsedDocs($rec->id);
            foreach ((array) $usedDocuments as $usedCid) {
                $msg = '';
                if (($rec->state == 'rejected') || ($rec->state == 'draft' && !empty($rec->brState) && $rec->brState != 'rejected')) {
                    doclog_Used::remove($containerId, $usedCid);
                    $msg = 'Премахнато използване';
                } elseif (($rec->state != 'draft') && ($rec->state != 'rejected')) {
                    doclog_Used::add($containerId, $usedCid);
                }
                
                if ($msg) {
                    $uDoc = doc_Containers::getDocument($usedCid);
                    $uDoc->instance->logRead($msg, $uDoc->that);
                }
            }
        }
        
        // Изпращане за одобрение или анулиране на чакащото
        if (!empty($rec->_approvalToSend)) {
            doc_ApprovalRequests::sendForApproval($mvc, $rec);
        } elseif (!empty($rec->_cancelApproval)) {
            unset($rec->_cancelApproval);
            doc_ApprovalRequests::cancelWaiting($containerId);
        }

        if (($rec->pendingSaved ?? null) === true) {
            $rec->pendingSaved = false;
            $mvc->pendingQueue[$rec->id] = $rec;
            $mvc->invoke('AfterSavePendingDocument', array($rec));
        }
        
        if (!empty($rec->linkedHashKey)) {
            $lRec = core_Permanent::get($rec->linkedHashKey);
            if ($lRec && is_object($lRec)) {
                $lRec->inVal = $rec->containerId;
                
                doc_Linked::save($lRec);
                
                try {
                    $outDoc = doc_Containers::getDocument($lRec->outVal);
                    $outDoc->instance->logRead('Създаден документ', $outDoc->that);
                } catch (core_exception_Expect $e) {
                }
            }
        }
        
        if ($mvc->canEditActivated ?? null) {
            if ($rec->state == 'draft' || $rec->state == 'rejected') {
                $sharedArr = array();
            } else {
                $sharedArr = $mvc->getShared($rec->id);
                $sharedArr = type_Keylist::toArray($sharedArr);
                $sharedArr = arr::make($sharedArr, true);
            }
            
            doc_ThreadUsers::syncContainerRelations($rec->containerId ?? null, $sharedArr, $rec->threadId ?? null);
        }

        $mvc->lockUntilShutdown($id);

        // Активацията от формата изисква вече обновен контейнер и документни връзки.
        if (($rec->_isActivated ?? null) === true) {
            $mvc->invoke('AfterSaveActivatedDocument', array($rec));
        }
    }
    
    
    /**
     * Изпълнява се при шътдаун
     */
    public static function on_Shutdown($mvc)
    {
        // Ако има заопашени документи за добавяне като връзки да се добавят
        if(countR($mvc->addDocumentLinks ?? null)){
            foreach ($mvc->addDocumentLinks as $r){
                if(!isset($r->containerId)) continue;

                foreach (arr::make($mvc->addLinkedOriginFieldNames ?? null) as $originFieldName){
                    if(empty($r->{$originFieldName})) continue;

                    $comment = $mvc->getLinkedDocCommentToOrigin($r);
                    doc_Linked::add($r->containerId, $r->{$originFieldName}, 'doc', 'doc', $comment);
                }
            }
        }

        if (countR($mvc->pendingQueue ?? null)) {
            foreach ($mvc->pendingQueue as $rec) {
                $log = ($rec->state == 'pending') ? 'Документът става на заявка' : 'Документът се връща в чернова';
                $mvc->logInAct($log, $rec);
                
                // Ако документа е станал чакащ, генерира се събитие
                if ($rec->state == 'pending') {
                    $notifyArr = array();
                    
                    // Подготвяме потребителите, които ще получат нотификация за заявката
                    if ($rec->folderId && ($fRec = doc_Folders::fetch($rec->folderId))) {
                        $notifyArr = array($fRec->inCharge => $fRec->inCharge);

                        // Настройките на пакета
                        $stopInvoke = core_ObjectConfiguration::$stopInvoke;
                        core_ObjectConfiguration::$stopInvoke = true;
                        $notifyPendingConf = doc_Setup::get('NOTIFY_PENDING_DOC');
                        core_ObjectConfiguration::$stopInvoke = $stopInvoke;
                        if ($notifyPendingConf == 'no') {
                            $notifyArr = array();
                        } elseif ($notifyPendingConf == 'yes') {
                            $notifyArr += keylist::toArray($fRec->shared);
                        }

                        // Персоналните настройки на потребителите
                        $pKey = crm_Profiles::getSettingsKey();
                        $pName = 'DOC_NOTIFY_PENDING_DOC';

                        $settingsNotifyArr = core_Settings::fetchUsers($pKey, $pName);

                        if ($settingsNotifyArr) {
                            foreach ($settingsNotifyArr as $userId => $uConfArr) {
                                if (($uConfArr[$pName] ?? null) == 'no') {
                                    unset($notifyArr[$userId]);
                                } elseif (($uConfArr[$pName] ?? null) == 'yes') {
                                    if ($mvc->haveRightFor('single', $rec, $userId)) {
                                        $notifyArr[$userId] = $userId;
                                    }
                                }
                            }
                        }

                        // Възможност за спиране/пускане на нотификациите за заявка в папка
                        $fKey = doc_Folders::getSettingsKey($rec->folderId);
                        $newPendingNotifications = core_Settings::fetchUsers($fKey, 'newPending');
                        foreach ((array) $newPendingNotifications as $userId => $newPending) {
                            if (($newPending['newPending'] ?? null) == 'no') {
                                unset($notifyArr[$userId]);
                            } elseif (($newPending['newPending'] ?? null) == 'yes') {
                                // Може да е абониран, но да няма права
                                if ($mvc->haveRightFor('single', $rec, $userId)) {
                                    $notifyArr[$userId] = $userId;
                                }
                            }
                        }
                    }
                    
                    $cu = core_Users::getCurrent();
                    unset($notifyArr[$cu]);
                    $urlArr = array($mvc, 'single', $rec->id);
                    
                    // Нотифицираме потребителите за заявката
                    $currUserNick = core_Users::getCurrent('nick');
                    $currUserNick = type_Nick::normalize($currUserNick);
                    
                    $docRow = $mvc->getDocumentRow($rec->id);
                    $docTitle = !empty($docRow->recTitle) ? $docRow->recTitle : ($docRow->title ?? '');
                    $docTitle = strip_tags(str_replace('&nbsp;', ' ', $docTitle));
                    
                    $folderTitle = doc_Folders::getTitleById($rec->folderId, false);
                    
                    $message = "{$currUserNick} |създаде заявка за|* \"|{$docTitle}|*\" |в папка|* \"{$folderTitle}\"";
                    
                    $pSettingsKey = crm_Profiles::getSettingsKey();
                    $prop = 'DOC_STOP_NOTIFY_NEW_DOC_TYPE';
                    $pSettingsNotifyArr = core_Settings::fetchUsers($pSettingsKey, $prop);
                    
                    foreach ($notifyArr as $uId) {
                        $uSelArr = $pSettingsNotifyArr[$uId] ?? null;
                        
                        // Ако съответния потребител не иска да получава нотификация за документа, да не се праща
                        if ($uSelArr && ($propValStr = ($uSelArr[$prop] ?? null)) && (type_Keylist::isIn($mvc->getClassId(), $propValStr))) {
                            continue;
                        }
                        bgerp_Notifications::add($message, $urlArr, $uId);
                    }
                }
            }
        }

        if (countR($mvc->pendingUpdateModifiedArr ?? null)) {
            foreach ($mvc->pendingUpdateModifiedArr as $pArr) {
                self::savePendingModification($pArr);
            }
            $mvc->pendingUpdateModifiedArr = array();
        }

        core_Debug::startTimer('DOCUMENT_SAVE_FILES');
        foreach ((array)($mvc->saveFileArr ?? null) as $rec) {
            try {
                // Опитваме се да запишем файловете от документа в модела
                doc_Files::saveFile($mvc, $rec);
            } catch (core_exception_Expect $e) {
                reportException($e);

                // Ако възникне грешка при записването
                $mvc->logWarning('Грешка при добавяне на връзка между файла и документа', $rec->id);
            }
        }

        core_Debug::stopTimer('DOCUMENT_SAVE_FILES');
    }


    /**
     * Записва чакащата дата и автор на промяната за един документ и неговия контейнер.
     *
     * @param core_Master $mvc
     * @param int         $id
     */
    public static function on_FlushPendingModification($mvc, $id)
    {
        $key = $mvc->className . '|' . $id;
        if (isset($mvc->pendingUpdateModifiedArr[$key])) {
            self::savePendingModification($mvc->pendingUpdateModifiedArr[$key]);
            unset($mvc->pendingUpdateModifiedArr[$key]);
        }
    }


    /**
     * Отразява една отложена промяна и насрочва обновяването на нишката.
     */
    private static function savePendingModification($pending)
    {
        $mvc = $pending['mvc'];
        $rec = $mvc->fetchRec($pending['id']);
        if ($rec) {
            $rec->modifiedBy = $pending['modifiedBy'];
            $rec->modifiedOn = $pending['modifiedOn'];
            $mvc->save_($rec, 'modifiedOn, modifiedBy', 'LOW_PRIORITY');

            if (!empty($rec->containerId)) {
                $container = (object) array('id' => $rec->containerId, 'modifiedOn' => $rec->modifiedOn, 'modifiedBy' => $rec->modifiedBy);
                cls::get('doc_Containers')->save_($container, 'modifiedOn, modifiedBy', 'LOW_PRIORITY');
            }
            if (!empty($rec->threadId)) {
                doc_Threads::updateThread($rec->threadId);
            }
        }
    }
    
    
    /**
     * Ако в документа няма код, който да рутира документа до папка/тред,
     * долния код, рутира документа до "Несортирани - [заглавие на класа]"
     */
    public function on_AfterRoute($mvc, &$res, $rec)
    {
        // Ако имаме контейнер, но нямаме тред - определяме треда от контейнера
        if (!empty($rec->containerId) && empty($rec->threadId)) {
            $tdRec = doc_Containers::fetch($rec->containerId);
            $rec->threadId = $tdRec->threadId ?? null;
        }

        // Ако имаме тред, но нямаме папка - определяме папката от контейнера
        if (!empty($rec->threadId) && empty($rec->folderId)) {
            $thRec = doc_Threads::fetch($rec->threadId);
            $rec->folderId = $thRec->folderId ?? null;
        }
        
        // Ако нямаме папка - форсираме папката по подразбиране за този клас
        if (empty($rec->folderId)) {
            $rec->folderId = $mvc->getDefaultFolder();
        }

        // Ако нямаме тред - създаваме нов тред в тази папка
        if (empty($rec->threadId)) {
            $rec->threadId = doc_Threads::create($rec->folderId, $rec->createdOn ?? null, $rec->createdBy ?? null, $rec->_notModified ?? null);
        }
        
        // Ако нямаме контейнер - създаваме нов контейнер за
        // този клас документи в определения тред
        if (empty($rec->containerId)) {
            $rec->containerId = doc_Containers::create($mvc, $rec->threadId, $rec->folderId, $rec->createdOn ?? null, $rec->createdBy ?? null, $rec->_notModified ?? null);
        }
    }
    
    
    /**
     * Дефолт имплементация на метода $doc->getDefaultFolder()
     *
     * Ако $mvc->defaultFolder != FALSE, тогава връща папка 'куп' с име - $mvc->defaultFolder или заглавието на класа
     * Ако $mvc->defaultFolder === FALSE или нямаме достъп до папката 'куп', тогава се връща основната папка за всеки потребител
     *
     * @param core_Mvc $mvc
     * @param int      $folderId
     * @param int      $userId
     * @param bool     $bForce   FALSE - не прави опит да създаде папката по подразбиране, в случай
     *                           че тя не съществува
     */
    public function on_AfterGetDefaultFolder($mvc, &$folderId, $userId = null, $bForce = true)
    {
        if (!$folderId) {
            if (($mvc->defaultFolder ?? null) !== false) {
                $unRec = new stdClass();
                $unRec->name = ($mvc->defaultFolder ?? null) ? $mvc->defaultFolder : $mvc->title;
                
                $folderId = doc_UnsortedFolders::forceCoverAndFolder($unRec, $bForce);
            }
            
            if (!$userId) {
                $userId = core_Users::getCurrent();
            }
            
            // Ако текущия потребител няма права за тази папка, или тя не е определена до сега,
            // То 'Unsorted' папката е дефолт папката на потребителя, ако има потребител
            if ((!$folderId || !doc_Folders::haveRightFor('single', $folderId)) && $userId) {
                if(core_Packs::isInstalled('colab') && core_Users::haveRole('partner', $userId)){
                    wp($folderId, $userId, getCurrentUrl());
                } else {
                    $folderId = doc_Folders::getDefaultFolder($userId);
                }
            }
        }
    }
    
    
    /**
     * Ако няма метод в документа, долния код сработва за да осигури титла за нишката
     */
    public function on_AfterGetDocumentTitle($mvc, &$res, $rec, $escaped = true)
    {
        if (!$res) {
            $res = $mvc->getRecTitle($rec, $escaped);
        }
    }
    
    
    /**
     * Когато действието е предизвикано от doc_Thread изглед, тогава
     * връщането е към single изгледа, който от своя страна редиректва към
     * треда, при това с фокус на документа
     */
    public function on_BeforePrepareRetUrl($mvc, &$res, $data)
    {
        $retUrl = getRetUrl();
        
        if (($data->form->cmd ?? null) != 'save_n_new' && ($retUrl['Ctr'] ?? null) == 'doc_Containers' && is_a($mvc, 'core_Master') && !empty($data->form->rec->id)) {
            $data->retUrl = toUrl(array($mvc, 'single', $data->form->rec->id));
            
            return false;
        }
    }
    
    
    /**
     * Ескейпва хендъла и връща стринг, който ще се използва за id на ROW в нишките
     *
     * @param core_Master $mvc
     * @param string      $res
     * @param int         $id
     */
    public function on_AfterGetDocumentRowId($mvc, &$res, $id)
    {
        $handle = $mvc->getHandle($id);
        $res = preg_replace('/\!/i', '_', $handle);
    }
    
    
    /**
     * Смяна статута на 'rejected'
     *
     * @return core_Redirect
     */
    public function on_BeforeAction($mvc, &$res, $action)
    {
        if ($action == 'listall') {
            $mvc->requireRightFor('list');
            $url = getCurrentUrl();
            $url['Act'] = 'list';
            $limit = (int) doc_Setup::get('ALL_SEARCH_LIMIT');

            if ($limit > 0 && cls::haveInterface('doc_DocumentIntf', $mvc) && doc_Search::haveRightFor('list')) {
                $cacheKey = 'doc_listAllCounts';
                $counts = core_Permanent::get($cacheKey) ?? array();
                $cached = $counts[$mvc->className] ?? array();
                $count = null;
                if (($cached['limit'] ?? null) == $limit && ($cached['expiresOn'] ?? 0) > time()) {
                    $count = $cached['count'] ?? null;
                }

                if ($count === null) {
                    $query = $mvc->getQuery();
                    $query->show('id');
                    // Един допълнителен запис различава "над прага" от "точно на прага".
                    $count = $query->count(null, $limit + 1);
                    // Пазим бройките на другите класове при едновременно обновяване, без изчакване.
                    if (core_Locks::obtain($cacheKey, 5, 0, 0)) {
                        try {
                            $counts = core_Permanent::get($cacheKey) ?? array();
                            // Срокът на класа не се удължава при обновяване на общия запис.
                            $counts[$mvc->className] = array('count' => $count, 'limit' => $limit, 'expiresOn' => time() + 30 * 24 * 60 * 60);
                            core_Permanent::set($cacheKey, $counts, 30 * 24 * 60);
                        } finally {
                            core_Locks::release($cacheKey);
                        }
                    }
                }

                if ($count > $limit) {
                    $url = array('doc_Search', 'list', 'docClass' => $mvc->getClassId(), 'ret_url' => $url['ret_url'] ?? null);
                }
            }

            $res = new Redirect($url);

            return false;
        }

        $notAccessStatusMsg = '|Предишната страница не може да бъде показана, поради липса на права за достъп';

        if ($action == 'single' && !(Request::get('Printing')) && !Mode::is('dataType', 'php')) {
            expect($id = Request::get('id', 'int'));
            core_Locks::obtain("{$mvc->className}_UpdateMaster_" . $id, 0, 30, 10);
            expect($rec = $mvc->fetch($id), $id);

            // След оттегляне, да редиректва към папката, ако е настроено и има такава възможност
            if (Request::get('afterReject') && ($rec->state == 'rejected')) {
                if (doc_Setup::get('OPEN_FOLDER_AFTER_REJECT') == 'yes') {
                    // При оттегляне да редиректва към сингъла на папката, ако има права за там
                    if ($rec->folderId && doc_Folders::haveRightFor('single', $rec->folderId)) {
                        if ($rec->threadId) {
                            if (doc_Threads::getFirstContainerId($rec->threadId) == $rec->containerId) {
                                $res = new Redirect(array('doc_Folders', 'single', $rec->folderId));

                                return false;
                            }
                        }
                    }
                }
            }
            
            // Изтриваме нотификацията, ако има такава, свързани с този документ
            $url = array($mvc, 'single', 'id' => $id);
            bgerp_Notifications::clear($url);
            
            $hnd = $mvc->getDocumentRowId($rec->id);
            
            if ($rec->threadId) {
                if (doc_Threads::haveRightFor('single', $rec->threadId)) {
                    
                    // Ако в момента не се скрива или показва - показва документа
                    if (!Request::get('showOrHide') && !Request::get('afterReject')) {
                        doc_HiddenContainers::showOrHideDocument($rec->containerId, false, true);
                    }
                    
                    $handle = $mvc->getHandle($rec->id);
                    $url = array('doc_Containers', 'list', 'threadId' => $rec->threadId, 'docId' => $handle, 'Cid' => Request::get('Cid'), '#' => $hnd);
                    
                    // Добавяме към новото урл специфичните урл параметри за документите
                    $url += doc_Containers::extractDocParamsFromUrl();
                    
                    if (isset($url['Tab'])) {
                        $url['#'] = 'detailTabs';
                    }
                    
                    if (isset($url["TabTop{$rec->containerId}"])) {
                        $url['#'] = "detailTabTop{$rec->containerId}";
                    }
                    
                    $res = new Redirect($url);
                    
                    return false;
                }
                
                // Ако нямаме достъп до нишката, да се изчистят всички нотификации в нея
                $customUrl = array('doc_Containers', 'list', 'threadId' => $rec->threadId);
                bgerp_Notifications::clear($customUrl);
                
                // Ако е инсталиран пакета за работа в партньори
                if (core_Packs::isInstalled('colab') && core_Users::haveRole('partner')) {
                        
                        // И нишката може да бъде видяна от партньора
                    $threadRec = doc_Threads::fetch($rec->threadId);
                    
                    // Редиректваме към нишката на документа
                    if (colab_Threads::haveRightFor('single', $threadRec)) {
                            
                            // Променяме урл-то да сочи към документа във видимата нишка
                        $url = array('colab_Threads', 'single', 'threadId' => $rec->threadId, '#' => $hnd);
                        $res = new Redirect($url);
                        
                        return false;
                    }
                }
            }
        }
        
        // Екшън за избор на действие при оттегляне
        if ($action == 'selectaction') {
            $id = Request::get('id', 'int');
            expect($rec = $mvc->fetch($id), $id);
            $mvc->requireRightFor('selectaction', $rec);
            
            // Подготовка на формата
            $form = cls::get('core_Form');
            $form->setAction(array($mvc, 'selectaction', $rec->id));
            $form->title = 'Избор на действие при оттегляне на нишка|* <b>' . doc_Threads::getThreadTitle($rec->threadId) . '</b>';
            
            $form->info = new core_ET(tr('|*[#stopBtn#] |на счетоводното отразяване на операциите в тази нишка|*<br> [#rejBtn#] |на всички документи от тази нишка|*'));
            $form->info->append(ht::createBtn('Спиране', array($mvc, 'selectAction', $rec->id, 'type' => 'stopped'), false, false, 'ef_icon=img/16/stop.png'), 'stopBtn');
            $form->info->append(ht::createBtn('Оттегляне', array($mvc, 'selectAction', $rec->id, 'type' => 'rejected'), false, false, 'ef_icon=img/16/reject.png'), 'rejBtn');
            
            // Ако има избрано действие в урл-то
            $type = Request::get('type', 'enum(stopped,rejected)');
            if (isset($type)) {
                
                // Спиране на документите
                doc_Threads::stopDocuments($rec->threadId);
                doc_DocumentCache::threadCacheInvalidation($rec->threadId);
                
                // Редирект
                if ($type == 'stopped') {

                    redirect(array($mvc, 'single', $rec->id));
                } else {
                    redirect(array($mvc, 'reject', $rec->id, 'stop' => 1));
                }
            }
            
            $form->toolbar->addBtn('Отказ', array($mvc, 'single', $rec->id), 'ef_icon = img/16/close-red.png, title = Прекратяване на действията');
            $res = $form->renderHtml();
            
            return false;
        }
        
        if ($action == 'reject') {
            $id = Request::get('id', 'int');
            expect($rec = $mvc->fetch($id), $id);
            expect($tRec = doc_Threads::fetch($rec->threadId), $rec->threadId);

            // Ако документа е първи в нишката, проверка може ли потребителя да оттегля всички документи в нишката
            if ($tRec->firstContainerId == $rec->containerId) {
                if (!doc_Threads::haveRightForAllDocs('reject', $rec->threadId, $errorHandlers)) {
                    $errorHandlers = implode(', ', $errorHandlers);
                    core_Statuses::newStatus("Нямате права да оттеглите|*: {$errorHandlers}", 'error');
                    
                    if (!$res = getRetUrl()) {
                        $res = array($mvc, 'single', $id);
                    }
                    $res = new Redirect($res);
                    
                    return false;
                }
            }
            
            if (isset($rec->id) && $rec->state != 'rejected' && $mvc->haveRightFor('reject', $rec)) {
                
                
                // Ако потребителя трябва да избере действие преди оттегляне
                if ($mvc->haveRightFor('selectaction', $rec) && !Request::get('stop', 'int')) {
                    $res = Request::forward(array('Ctr' => $mvc, 'Act' => 'selectaction', 'id' => $rec->id));
                    
                    return false;
                }
                
                // Оттегляме документа + нишката, ако се налага
                if ($mvc->reject($rec)) {
                    
                    // Ако оттегляме първия документ в нишка, то оттегляме цялата нишка
                    if ($tRec->firstContainerId == $rec->containerId) {
                        $bSuccess = doc_Threads::rejectThread($rec->threadId);
                    }
                    
                    doc_Prototypes::sync($rec->containerId);
                    doc_HiddenContainers::showOrHideDocument($rec->containerId, true);
                    $mvc->logInAct('Оттегляне', $rec);
                }
            }
            
            try {
                // Обновяваме споделените на нишката, да сме сигурни, че данните ще са актуални
                $threadRec = doc_Threads::fetch($rec->threadId);
                $threadRec->shared = keylist::fromArray(doc_ThreadUsers::getShared($rec->threadId));
                doc_Threads::save($threadRec, 'shared');
            } catch (core_exception_Expect $e) {
                // Да не прекъсва при липса на threadId
            }
            
            // Пренасочваме контрола
            if (!$res = getRetUrl()) {
                $res = $mvc->getSingleUrlArray($id);
                
                if (empty($res)) {
                    $res = array('bgerp_Portal', 'show');
                    core_Statuses::newStatus($notAccessStatusMsg, 'warning');
                }
            }
            
            $res['afterReject'] = 1;
            
            $res = new Redirect($res); //'OK';
            
            return false;
        }
        
        if ($action == 'restore') {
            $id = Request::get('id', 'int');
            expect($rec = $mvc->fetch($id), $id);
            expect($tRec = doc_Threads::fetch($rec->threadId), $rec->threadId);

            // Ако документа е първи в нишката, проверка може ли потребителя да оттегля всички документи в нишката
            if ($tRec->firstContainerId == $rec->containerId) {
                if (!doc_Threads::haveRightForAllDocs('restore', $rec->threadId, $errorHandlers)) {
                    $errorHandlers = implode(', ', $errorHandlers);
                    core_Statuses::newStatus("Нямате права да възстановите|*: {$errorHandlers}", 'error');
                    
                    if (!$res = getRetUrl()) {
                        $res = array($mvc, 'single', $id);
                    }
                    $res = new Redirect($res);
                    
                    return false;
                }
            }
            
            if ($rec->state == 'rejected' && $mvc->haveRightFor('restore', $rec)) {
                // Възстановяваме документа + нишката, ако се налага
                if ($mvc->restore($rec)) {
                    
                    // Ако възстановяваме първия документ в нишка, то възстановяваме цялата нишка
                    if ($tRec->firstContainerId == $rec->containerId) {
                        doc_Threads::restoreThread($rec->threadId);
                    }
                    
                    $mvc->logInAct('Възстановяване', $rec);
                }
            }
            
            // Пренасочваме контрола
            if (!$res = getRetUrl()) {
                $res = $mvc->getSingleUrlArray($id);
            }
            
            $res = new Redirect($res); //'OK';
            
            return false;
        }
        
        // При форсиране на документа като разходен обект
        if ($action == 'forceexpenseitem') {
            $mvc->requireRightFor('forceexpenseitem');
            expect($id = Request::get('id', 'int'));
            expect($rec = $mvc->fetch($id));
            
            // Форсираме документа като разходен обект
            $listId = acc_Lists::fetchBySystemId('costObjects')->id;
            acc_Items::force($mvc->getClassId(), $rec->id, $listId);
            
            // Създаване на празен запис в кеш таблицата за разходите
            $mvc->logInAct('Ръчно става разходен обект', $rec);
            $mvc->invoke('AfterForceAsExpenseItem', array($rec));

            if (!$res = getRetUrl()) {
                $res = array($mvc, 'single', $id);
            }
            
            $res = new Redirect($res);
            
            return false;
        }
        
        // Екшън за правене на документ от чернова -> чакащ и обратно
        if ($action == 'changepending') {
            $mvc->requireRightFor('pending');
            expect($id = Request::get('id', 'int'));
            expect($rec = $mvc->fetch($id));
            $mvc->requireRightFor('pending', $rec);
            if (!doc_Files::checkBlanks($mvc, $rec)) {
                $res = new Redirect($mvc->getSingleUrlArray($rec->id));

                return false;
            }
            
            $oldState = $rec->state;
            $rec->state = 'pending';
            $rec->brState = $oldState;
            $rec->pendingSaved = true;
            
            $mvc->save($rec, 'state,brState');
            $mvc->touchRec($rec->id);
            
            if (!$res = getRetUrl()) {
                $res = $mvc->getSingleUrlArray($rec->id);
            }
            
            if (empty($res)) {
                $res = array('bgerp_Portal', 'show');
                core_Statuses::newStatus($notAccessStatusMsg, 'warning');
            }
            
            $res = new Redirect($res);
            
            $sP = cls::get('store_Products');
            $sP->updateOnShutdown = true;
            
            return false;
        }
        
        // Сингъл изглед, който се показва, ако няма достъп до сингъла, но има достъп до източника, където е цитиран
        if ($action == 'psingle') {
            
            // Създаваме обекта $data
            $data = new stdClass();
            
            // Трябва да има id
            expect($id = Request::get('id', 'int'));
            
            // Трябва да има $rec за това $id
            if (!($data->rec = $mvc->fetch($id))) {
                // Имаме ли въобще права за единичен изглед?
                $mvc->requireRightFor('Psingle');
            }
            
            $linkToSingle = array($mvc, 'single', $data->rec->id);
            
            expect($data->rec, $data, $id, Request::get('id', 'int'));
            
            // Ако има права за сингъла, редиректваме директно там
            if ($mvc->haveRightFor('single', $data->rec)) {
                $res = new Redirect($linkToSingle);
                
                return false;
            }
            
            // Трябва да има права за сингъл на оригиналния документ
            Request::setProtected('pUrl');
            
            expect($pSingle = Request::get('pUrl'));
            
            list($clsId, $recId, $docId, $fromList) = explode('_', $pSingle) + ['', '', '', ''];
            
            expect(cls::load($clsId, true));
            
            if ($clsId == $mvc->getClassId() && ($docId == $recId)) {
                expect(is_numeric($docId));
                
                if ($fromList) {
                    // Трябва да може да се вижда документа
                    $nQuery = $mvc->getQuery();
                    $nQuery->where($docId);
                    doc_Threads::restrictAccess($nQuery, null, true);
                    expect($nQuery->fetch());
                }
            } else {
                
                // Ако линка сочи към документа, който е използва в другия документ, трябва да има права за сингъла
                
                $clsInst = cls::get($clsId);
                if ($clsInst instanceof core_Master) {
                    $clsInst->requireRightFor('single', $recId);
                } elseif ($clsInst instanceof core_Detail) {
                    $clsRec = $clsInst->fetch($recId);
                    $clsInst->Master->requireRightFor('single', $clsRec->{$clsInst->masterKey});
                }
                
                // Очакваме документа да съществува в източника
                expect($clsInst->checkDocExist($recId, $data->rec->containerId));
            }
            
            $modeAllowedContainerIdName = $mvc->getAllowedContainerName();
            
            $allowedCidArr = Mode::get($modeAllowedContainerIdName);
            
            if (!isset($allowedCidArr)) {
                $allowedCidArr = array();
            }
            
            $allowedCidArr[$data->rec->containerId] = $data->rec->containerId;
            
            Mode::setPermanent($modeAllowedContainerIdName, $allowedCidArr);
            
            $res = new Redirect($linkToSingle);
            
            return false;
        }
        
        // Екшън за разглеждане на файлове - добавя файловете в група и редикретва към сингъла му
        if ($action == 'viewfile') {
            $id = Request::get('id', 'int');

            expect($fh = Request::get('fh', 'varchar'));
            
            $doc = doc_Containers::getDocument($id);
            
            $prev = $next = $cUrlStr = $findNext = $iPrev = null;
            $allFileArr = $fileNavArr = array();
            
            $canView = $doc && $doc->haveRightFor('single') && !Mode::isReadOnly();
            $external = !core_Users::isPowerUser();
            expect404(!$external || $canView);
            if ($canView) {
                $dRec = $doc->fetch();
                
                $linkedFilesArr = $doc->getLinkedFiles();
                if ($external) {
                    expect404(isset($linkedFilesArr[$fh]) && ($dRec->state ?? '') != 'rejected');
                }
                
                if (!empty($linkedFilesArr)) {
                    $ourImgArr = core_Permanent::get('ourImgEmailArr');
                    
                    $fileNavArr = core_Cache::get('doc_Files', 'fileNavArr|' . core_Users::getCurrent()) ?: array();

                    foreach ($linkedFilesArr as $linkedFh => $name) {
                        $fRec = fileman::fetchByFh($linkedFh);
                        
                        if ($ourImgArr[$fRec->dataId] ?? null) {
                            continue;
                        }
                        
                        $eUrl = array($doc, 'viewFile', $dRec->containerId, 'fh' => $fRec->fileHnd);
                        
                        $urlStr = toUrl($eUrl);
                        
                        $allFileArr[$urlStr] = $fRec->name;
                        
                        if ($fh == $fRec->fileHnd) {
                            $cUrlStr = $urlStr;
                            
                            // Ако сме намерили предишния
                            if (!isset($prev) && isset($iPrev)) {
                                $prev = $iPrev;
                            }
                            $findNext = true;
                            
                            continue;
                        }
                        
                        $iPrev = $eUrl;
                        
                        // Ако сме намерили следващия
                        if ($findNext && !isset($next)) {
                            $next = $eUrl;
                        }
                    }
                }

                $fileNavArr[$fh]['cid'] = $dRec->containerId;
            }
            
            // Добавяме новите стойности
            $fileNavArr[$fh]['prev'] = $prev;
            $fileNavArr[$fh]['next'] = $next;
            $fileNavArr[$fh]['allFilesArr'] = $allFileArr;
            $fileNavArr[$fh]['current'] = $cUrlStr;
            core_Cache::set('doc_Files', 'fileNavArr|' . core_Users::getCurrent(), $fileNavArr, 100);

            // Документът вижда файла към своя момент
            if (!empty($dRec)) {
                $fh = fileman_Versions::getHnd($fh, doc_Files::getFilesTime($dRec));
            }
            
            $rUrl = array('fileman_Files', 'single', $fh);

            if ($currentTab = Request::get('currentTab')) {
                $rUrl['currentTab'] = $currentTab;
            }

            $res = new Redirect($rUrl);
            
            return false;
        }
        
        // Ако ще се създава нова нишка от последния документ
        if ($action == 'movelast') {
            $id = Request::get('id', 'int');
            $rec = $mvc->fetch($id);
            expect($rec);
            
            $mvc->requireRightFor('movelast', $rec);
            
            bgerp_Notifications::clear(array('doc_Containers', 'list', 'threadId' => $rec->threadId), '*');
            
            $oldThreadId = $rec->threadId;
            
            $rec->threadId = doc_Threads::create($rec->folderId, $rec->createdOn, $rec->createdBy);
            
            $cRec = doc_Containers::fetch($rec->containerId);
            
            $cRec->threadId = $rec->threadId;
            
            doc_Containers::save($cRec, 'threadId, modifiedOn, modifiedBy');
            
            doc_ThreadUsers::removeContainer($rec->containerId);
            
            $mvc->save($rec, 'threadId, modifiedOn, modifiedBy');
            
            doc_Threads::updateThread($oldThreadId);
            doc_Threads::updateThread($rec->threadId);
            
            doc_Threads::doUpdateThread();
            
            doc_Containers::logWrite("Преместен документ", $rec->containerId);
            doc_Threads::logWrite("Преместен документ", $oldThreadId);
            doc_Threads::logWrite("Преместен документ", $rec->threadId);
            
            doc_Linked::add($rec->containerId, doc_Threads::getFirstContainerId($oldThreadId));
            
            $retUrl = getRetUrl();
            if (empty($retUrl)) {
                $retUrl = array($mvc, 'single', $id);
            }
            
            $res = new Redirect($retUrl);
            
            return false;
        }
    }


    /**
     * След като документа е форсиран като разходен обект
     *
     * @param $mvc
     * @param $res
     * @return void
     */
    public static function on_AfterForceAsExpenseItem($mvc, &$res)
    {
        doc_Threads::doUpdateThread($res->threadId);
        doc_Containers::update_($res->containerId);
        $exRec = (object) array('containerId' => $res->containerId);
        doc_ExpensesSummary::save($exRec);
        core_Statuses::newStatus("Документът е направен разходен обект|*!");
    }


    /**
     * Метод по подразбиране за проверка дали документа съществува в източника
     * За pSingle
     *
     * @param core_Manager $mvc
     * @param bool|NULL    $res
     * @param int          $recId
     * @param int          $docId
     */
    public static function on_AfterCheckDocExist($mvc, &$res, $recId, $docId)
    {
        $rec = $mvc->fetchRec($recId);
        
        if (is_object($rec) && ($rec->containerId ?? null) == $docId) {
            $res = true;
        }
    }
    
    
    /**
     * Оттегляне на документ
     *
     * @param core_Mvc     $mvc
     * @param mixed        $res
     * @param int|stdClass $id
     */
    public static function on_AfterReject(core_Mvc $mvc, &$res, $id)
    {
        $rec = $id;
        if (!is_object($rec)) {
            $rec = $mvc->fetch($id);
        }
        
        if ($rec->state == 'rejected') {
            
            return;
        }
        
        $rec->brState = $rec->state;
        $rec->state = 'rejected';

        // Оттеглянето анулира чакащото одобрение; при възстановяване става чернова
        if ($rec->brState == 'pending' && cls::haveInterface('doc_ApprovalIntf', $mvc) && doc_ApprovalRequests::getWaiting($rec->containerId)) {
            doc_ApprovalRequests::cancelWaiting($rec->containerId);
            $rec->brState = 'draft';
        }
        
        $res = static::updateDocumentState($mvc, $rec);
        doc_Threads::setModification($rec->threadId);
        
        doc_Files::recalcFiles($rec->containerId);
        
        if ($rec->threadId) {
            $fCid = doc_Threads::getFirstContainerId($rec->threadId);
            if ($fCid == $rec->containerId) {
                bgerp_Notifications::hideNotificationsForSingle($mvc->className, $rec->id);
            }
        }
        
        // Ако е оттеглен контиран документ, се бият нотификации
        if($rec->brState == 'active' && cls::haveInterface('acc_TransactionSourceIntf', $mvc)){
            acc_plg_Contable::notifyUsersForReject($mvc, $rec);
        }

        // Обновяваме първия документ в продуктите
        cat_products_Packagings::updateFirstDocument($mvc, $rec, true);
    }
    
    
    /**
     * Възстановяване на оттеглен документ
     *
     * @param core_Mvc $mvc
     * @param mixed    $res
     * @param int      $id
     */
    public static function on_AfterRestore(core_Mvc $mvc, &$res, $id)
    {
        $rec = $id;
        if (!is_object($rec)) {
            $rec = $mvc->fetch($id);
        }
        
        if ($rec->state != 'rejected') {
            
            return false;
        }
        
        $rec->state = $rec->brState;
        $rec->brState = 'rejected';
        
        $res = static::updateDocumentState($mvc, $rec);
        doc_Threads::setModification($rec->threadId);
        
        doc_Files::recalcFiles($rec->containerId);
        
        bgerp_Notifications::showNotificationsForSingle($mvc->className, $rec->id);

        // Обновяваме първия документ в продуктите
        cat_products_Packagings::updateFirstDocument($mvc, $rec);

        // Проверка дали има разлика в опаковките
        $notMatchArr = cat_products_Packagings::checkQuantity($mvc, $rec);
        foreach ($notMatchArr as $pId => $qnt) {
            $msg = "|Количеството в опаковката на артикула|* " . cat_Products::getLinkToSingle($pId, 'name') . " |е променено на|* {$qnt}";

            status_Messages::newStatus($msg, 'warning');

            $mvc->logWarning($msg, $rec->id);
        }
    }
    
    
    /**
     * След изтриване на запис
     */
    protected static function on_AfterDelete($mvc, &$numDelRows, $query, $cond)
    {
        foreach ($query->getDeletedRecs() as $id => $rec) {
            doc_Files::deleteFilesForContainer($rec->containerId);
        }
    }
    
    
    /**
     * Запис на състоянието на документ в БД
     *
     * Използва се от @link doc_DocumentPlg::on_AfterReject() и
     *
     * @link doc_DocumentPlg::on_AfterRestore()
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return bool
     */
    protected static function updateDocumentState($mvc, $rec)
    {
        if (!$mvc->save($rec, 'state, brState, containerId, modifiedOn, modifiedBy')) {
            
            return false;
        }

        plg_Rejected::invalidateBinCache($mvc);
        
        // Ако състоянието е било чернова, не е нужно да се минава от там,
        // защото не е добавена нотификация и няма нужда да се чисти
        if ($rec->brState != 'draft') {
            
            // Премахваме този документ от нотификациите
            $keyUrl = array('doc_Containers', 'list', 'threadId' => $rec->threadId);
            bgerp_Notifications::setHidden($keyUrl, $rec->state == 'rejected' ? 'yes':'no', null, $rec->threadId);
            
            // Премахваме документа от "Последно"
            bgerp_Recently::setHidden('document', $rec->containerId, $rec->state == 'rejected' ? 'yes':'no');
        }
        
        return true;
    }
    
    
    /**
     * Връщана документа
     */
    public function on_AfterGetHandle($mvc, &$hnd, $id)
    {
        if (is_object($id)) {
            $id = $id->id;
        }
        
        if (!$hnd) {
            $hnd = ($mvc->abbr ?? '') . $id;
        }
    }
    
    
    /**
     * Реализация по подразбиране на doc_DocumentIntf::fetchByHandle()
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     * @param array    $parsedHandle
     */
    public static function on_AfterFetchByHandle($mvc, &$rec, $parsedHandle)
    {
        if (empty($rec)) {
            $rec = $mvc::fetch($parsedHandle['id']);
        }
    }
    
    
    public function on_AfterGetContainer($mvc, &$res, $id)
    {
        $classId = core_Classes::getId($mvc);
        
        if (is_object($id)) {
            $id = $id->id;
        }
        
        $res = doc_Containers::fetch("#docId = {$id} AND #docClass = {$classId}");
    }
    
    
    /**
     * Връща линк към документа
     */
    public function on_AfterGetLink($mvc, &$link, $id, $maxLength = false, $attr = array())
    {
        $attr = arr::make($attr, true);
        $url = $mvc->getSingleUrlArray($id);
        if ($attr['Q'] ?? null) {
            $url['Q'] = $attr['Q'];
            unset($attr['Q']);
        }
        
        $handle = $mvc->getHandle($id);
        $rec = $mvc->fetch($id);

        // Препратка към изтрит документ - само хендлър, без линк
        if (!$rec) {
            $link = ht::createLink("#{$handle}", array(), false, array('class' => 'red'));

            return;
        }

        if ($maxLength > 0) {
            $row = $mvc->getDocumentRow($id);
            $row->title = "#{$handle} - " . str::limitLen($row->title, $maxLength);
        } elseif ($maxLength === 0) {
            $row = new stdClass();
            $row->title = "#{$handle}";
        } else {
            $row = $mvc->getDocumentRow($id);
        }
        
        if(($attr['ef_icon'] ?? null) !== false){
            $attr['ef_icon'] = $mvc->getIcon($id);
        }

        if(empty($attr['title'])){
            $attr['title'] = "{$mvc->singleTitle}|* №{$rec->id}";
        }
        
        if ($rec->state == 'rejected') {
            $attr['class'] = ($attr['class'] ?? '') . ' state-rejected';
        }
        
        if (!doc_Threads::haveRightFor('single', $rec->threadId) && !$mvc->haveRightFor('single', $rec) && !$mvc->haveRightFor('viewpsingle', $rec)) {
            $url = array();
        } else {
            if (Mode::is('printing') || Mode::is('text', 'xhtml') || Mode::is('pdf')) {
                $url = array();
                unset($attr['class'], $attr['style']);
            }
        }

        // Ако има урл при двоен клик - да се добави като дата атрибут
        if(isset($attr['ef_icon'])){
            $doubleClickUrl = $mvc->getUrlForDblClick($id, $url);
            if(isset($doubleClickUrl)){
                $doubleClickDataUrl = toUrl($doubleClickUrl);
                $attr['data-doubleclick'] = ($attr['data-doubleclick'] ?? '') . $doubleClickDataUrl;
            }
        }

        $link = ht::createLink("{$row->title}", $url, null, $attr);
    }
    
    
    /**
     * Подменя URL-то да сочи към single' а на документа. От там се редиректва в нишката.
     */
    public function on_AfterPrepareRetUrl($mvc, $data)
    {
        //Ако създаваме копие, редиректваме до създаденото копие
        if ($data->form->cmd != 'save_n_new' && is_object($data->form) && $data->form->isSubmitted()) {
            //TODO променя URL'то когато записваме и нов имейл
            $data->retUrl = array($mvc, 'single', $data->form->rec->id);
        }
    }
    
    
    /**
     * Ако в Request са зададени coverId и coverClass, а $folderId липсва,
     * Тогава форсира папката на посочената корица и записва в Request id-то й
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $data
     *
     * @return bool
     */
    public static function on_BeforePrepareEditForm($mvc, &$res, $data)
    {
        if (!Request::get('folderId') && ($coverClass = Request::get('coverClass')) && ($coverId = Request::get('coverId', 'int'))) {
            $cMvc = cls::get($coverClass);
            expect(is_a($cMvc, 'core_Mvc'), $cMvc);
            expect($cRec = $cMvc->fetch($coverId));
            $cMvc->requireRightFor('single', $cRec);
            $folderId = $cMvc->forceCoverAndFolder($cRec);
            
            Request::push(array('folderId' => $folderId));
        }
    }
    
    
    /**
     * Подготвя полетата threadId и folderId, ако има originId и threadId
     */
    public static function on_AfterPrepareEditForm($mvc, $data)
    {
        // Добавяме клас, за да може формата да застане до привюто на документа/файла
        if (Mode::is('screenMode', 'wide')) {
            $data->form->class = ($data->form->class ?? '') . ' floatedElement ';
        }
        
        $fType = 'doc';
        $oDocId = null;
        $document = null;
        
        // Помощно поле при линкване на документи
        if (!($data->form->fields['linkedHashKey'] ?? null)) {
            $data->form->FNC('linkedHashKey', 'varchar', 'caption=Линк хеш, silent, input=hidden');
            
            $lHash = Request::get('linkedHashKey');
            if ($lHash) {
                $lRec = core_Permanent::get($lHash);
                $outType = $lRec->outType ?? null;
                $outVal = $lRec->outVal ?? null;

                if ($outType == 'doc' && $outVal) {
                    $oDocId = $outVal;
                    Request::push(array('foreignId' => $oDocId));
                } elseif ($outType == 'file' && $outVal) {
                    $fRec = fileman::fetch($outVal);
                    $fh = $fRec->fileHnd ?? null;
                    if ($fh) {
                        $fType = 'file';
                        $oDocId = $outVal;
                        Request::push(array('fh' => $fh));
                    }
                }

                if ($oDocId) {
                    $data->form->setDefault('linkedHashKey', $lHash);
                }
            }
        }
        
        if ($fType == 'doc') {
            // Помощно поле при линкване на документи
            if (!($data->form->fields['foreignId'] ?? null)) {
                $data->form->FNC('foreignId', 'key(mvc=doc_Containers)', 'caption=Оригинален документ, silent, input=hidden');
                
                $fId = Request::get('foreignId', 'int');
                if ($fId) {
                    $data->form->setDefault('foreignId', $fId);
                    
                    if ($fType == 'doc') {
                        $document = doc_Containers::getDocument($fId);
                        $document->instance->requireRightFor('single', $document->that);
                    }
                }
            }
        }
        
        $rec = $data->form->rec;
        
        // Ако редактираме запис
        // В записа на формата "тихо" трябва да са въведени от Request originId, threadId или folderId
        if (!empty($rec->id)) {
            $exRec = $mvc->fetch($rec->id);
            $mvc->threadId = $exRec->threadId;
            
            // Изискваме да има права
            if (core_Packs::isInstalled('colab') && core_Users::haveRole('partner')) {
                colab_Threads::requireRightFor('single', doc_Threads::fetch($mvc->threadId));
            } else {
                if (!$mvc->haveRightFor('psingle', $rec)) {
                    doc_Threads::requireRightFor('single', $mvc->threadId);
                }
            }
        } elseif ($rec->originId ?? null) {
            
            // Ако имаме $originId
            
            expect($oRec = doc_Containers::fetch($rec->originId));
            
            // Трябва да имаме достъп до нишката на оригиналния документ
            if (core_Users::haveRole('partner') && core_Packs::isInstalled('colab')) {
                $tRec = doc_Threads::fetch($oRec->threadId);
                colab_Threads::requireRightFor('single', $tRec);
            } else {
                if (!$mvc->haveRightFor('psingle', $rec)) {
                    doc_Threads::requireRightFor('single', $oRec->threadId);
                }
            }

            if(!(($mvc->allowOriginFromDifferentFolder ?? null) === true && isset($rec->folderId))){
                $rec->threadId = $oRec->threadId;
                $rec->folderId = $oRec->folderId;
            }
        }
        
        if (($rec->originId ?? null) || ($rec->foreignId ?? null)) {
            $fType = 'doc';
            $oDocId = $rec->originId ?? null;

            if (!$oDocId) {
                $oDocId = $rec->foreignId ?? null;
            } else {
                $document = doc_Containers::getDocument($oDocId);
            }
        }
        
        if ($oDocId && !Mode::is('stopRenderOrigin')) {
            if ($document) {
                // Добавяме клас, за да може формата да застане до привюто на документа/файла
                if (Mode::is('screenMode', 'wide')) {
                    $className = ' floatedElement ';
                }
                $data->form->layout = $data->form->renderLayout();
                if($data->form->cmd != 'refresh'){
                    $data->form->layout->append(new core_ET("[#ORIGINAL_DOCUMENT#]"));
                }
                $className = isset($className) ? $className : '';

                $tpl = new ET(
                    "<div class='preview-holder {$className}'>
                                <div style='margin-top:20px; margin-bottom:-10px; padding:5px;'>
                                    <b>" . tr('Оригинален документ') . "</b>
                                </div>
                                <div class='scrolling-holder'>[#DOCUMENT#]</div>
                            </div>
                            <div class='clearfix21'></div>"
                                        );
                
                if ($document->haveRightFor('single')) {
                    $data->form->_originPreview = array('document' => $document, 'template' => $tpl);
                }
            } elseif ($fType == 'file') {
                self::showOriginalFile($fRec, $data->form);
            }
        }
        
        if ($rec->threadId ?? null) {
            $threadRec = doc_Threads::fetch($rec->threadId);
            if (core_Packs::isInstalled('colab') && core_Users::haveRole('partner')) {
                colab_Threads::requireRightFor('single', $threadRec);
            } else {
                if (!$mvc->haveRightFor('psingle', $rec)) {
                    doc_Threads::requireRightFor('single', $rec->threadId);
                }
            }
            
            $rec->folderId = $threadRec->folderId;
        }
        
        if (!($rec->folderId ?? null)) {
            $rec->folderId = $mvc->getDefaultFolder();
        }

        if (!($rec->threadId ?? null) && ($rec->folderId ?? null) && !doc_Folders::haveRightToFolder($rec->folderId)) {
            if (core_Packs::isInstalled('colab') && haveRole('partner')) {
                $userId = core_Users::getCurrent();
                $colabFolders = colab_Folders::getSharedFolders($userId);
                if (!in_array($rec->folderId, $colabFolders)) {
                    error('403 Недостъпен ресурс', $rec->folderId);
                }
            } else {
                error('403 Недостъпен ресурс');
            }
        }
        
        $mvc->invoke('AfterPrepareDocumentLocation', array($data->form));
        
        $userListRolesArr = array();
        $userListFieldsArr = array();
        $richTextFieldsArr = array();
        
        // Обхождаме всичко полета в модела
        foreach ((array) $mvc->fields as $fieldName => $field) {
            
            // Ако са от type_Richtext
            if ($field->type instanceof type_Richtext) {
                $richTextFieldsArr[$fieldName] = $field;
            } elseif ($field->type instanceof type_UserList) {
                
                // Ако са от type_UserList
                
                $userListFieldsArr[$fieldName] = $field;
                
                // Ако са зададени роли за полето
                if ($field->type->params['roles'] ?? null) {
                    
                    // Масив с всички роли
                    $userRolesArr = arr::make($field->type->params['roles'], true);
                    $userListRolesArr = array_merge($userRolesArr, $userRolesArr);
                }
            }
        }

        $shareUserRoles = '';
        $userRolesForShare = '';

        // Ако има поне едно поле от тип type_UserList
        if (!$userListFieldsArr) {
            $shareUserRoles = 'no_one';
            $userRolesForShare = 'no_one';
            // стойностите вече са зададени по подразбиране
        } else {

            // Ако са зададени роли в type_UserList
            if ($userListRolesArr) {
                $shareUserRoles = implode(',', $userListRolesArr);
            }
        }
        
        // Ако има поне едно поле от тип type_Richtext
        if ($richTextFieldsArr) {
            
            // Обхождаме всички ричтекст полета
            foreach ((array) $richTextFieldsArr as $fieldName => $field) {
                
                // Ако не са зададени роли за споделяне в ричтекст полето
                if (!($mvc->fields[$fieldName]->type->params['shareUsersRoles'] ?? null)) {
                    
                    // Добавяме в параметрите ролите за споделяне
                    $mvc->fields[$fieldName]->type->params['shareUsersRoles'] = $shareUserRoles;

                    // Ако има роли за споделяне
                    if (!empty($userRolesForShare)) {

                        // Ако не са зададени в ричтекст
                        if (!($mvc->fields[$fieldName]->type->params['userRolesForShare'] ?? null)) {
                            
                            // Добавяме ролите, които могат да споделят към потребители
                            $mvc->fields[$fieldName]->type->params['userRolesForShare'] = $userRolesForShare;
                        }
                    }
                }
            }
        }
        
        if (($data->action ?? null) == 'clone') {
            if (!empty($rec->threadId) && !empty($rec->containerId)) {
                $tRec = doc_Threads::fetch($rec->threadId);
                
                // Ако е първи документ, да се клонира в нова нишка
                if ($tRec && $tRec->firstContainerId == $rec->containerId) {
                    unset($rec->threadId);
                }
            }
        }

        if (empty($data->form->rec->id) && empty($data->form->rec->clonedFromId)) {
            $detId = Request::get('detId', 'int');
            
            $dData = $mvc->getDefaultData($rec, array('detId' => $detId, 'fType' => $fType));

            if (!empty($dData)) {
                foreach ($dData as $key => $val) {
                    $data->form->setDefault($key, $val);
                }
            }
        }

        // Показваме свързаните документи, ако има такива
        if (!empty($data->form->rec->id)) {
            $cId = $data->form->rec->containerId ?? null;
            
            if (!$cId) {
                $cId = $mvc->fetchField($data->form->rec->id, 'containerId');
            }
            
            doc_Linked::showLinkedInForm($data->form, $cId);
        }
    }


    /**
     * Успешният запис не показва формата и не се нуждае от преглед на оригинала
     */
    public static function on_AfterRenderPrepareEditForm($mvc, &$tpl, $form)
    {
        $preview = $form->_originPreview ?? null;
        if (!$preview || Mode::is('stopRenderOrigin') ||
            strpos($tpl->content ?? '', '[#ORIGINAL_DOCUMENT#]') === false) {
            return;
        }

        $document = $preview['document'] ?? null;
        $template = $preview['template'] ?? null;
        if (!$document || !$template || !$document->haveRightFor('single')) {
            return;
        }

        if (empty($preview['rendered'])) {
            $template->replace($document->getInlineDocumentBody(), 'DOCUMENT');
            $form->_originPreview['rendered'] = true;
        }
        $tpl->replace($template, 'ORIGINAL_DOCUMENT');
    }


    /**
     *
     * @param core_Mvc   $mvc
     * @param NULL|array $res
     * @param stdClass   $rec
     * @param array      $otherParams
     */
    public function on_AfterGetDefaultData($mvc, &$res, $rec, $otherParams = array())
    {
        $res = arr::make($res);
        
        if (($rec->foreignId ?? null) && ($otherParams['fType'] ?? null) == 'doc') {
            $document = doc_Containers::getDocument($rec->foreignId);
            
            $titleFld = '';
            if ($mvc->fields['title'] ?? null) {
                $titleFld = 'title';
            } elseif ($mvc->fields['subject'] ?? null) {
                $titleFld = 'subject';
            }
            
            if ($titleFld) {
                $oRow = $document->getDocumentRow();
                $for = tr('За|*: ');
                $title = $for . html_entity_decode($oRow->title, ENT_COMPAT | ENT_HTML401, 'UTF-8');
                $res[$titleFld] = $title;
            }
        }

        if ($mvc->autoShareUserEmails ?? null) {

            $originId = null;

            if (!empty($rec->originId)) {
                $originId = $rec->originId;
            } elseif (!empty($rec->linkedHashKey)) {
                $lRec = core_Permanent::get($rec->linkedHashKey);
                if (is_object($lRec) && ($lRec->outType ?? null) == 'doc' && !empty($lRec->outVal)) {
                    $originId = $lRec->outVal;
                }
            }

            if ($originId) {
                $document = doc_Containers::getDocument($originId);
                if ($document->className == 'email_Incomings') {
                    $eRec = $document->fetch();
                    $allEmails = array();
                    foreach (array('allTo', 'allCc') as $fName) {
                        foreach ((array)($eRec->toAndCc[$fName] ?? null) as $eAdd) {
                            $eAdd['address'] = trim($eAdd['address'] ?? '');
                            if (!$eAdd['address']) {
                                continue;
                            }
                            $allEmails[] = $eAdd['address'];
                        }
                    }

                    $removedUsersArr = array();

                    email_Inboxes::removeOurEmails($allEmails, $removedUsersArr);

                    $cu = core_Users::getCurrent();
                    unset($removedUsersArr[$cu]);
                    unset($removedUsersArr[-1]);
                    unset($removedUsersArr[0]);

                    if (!empty($removedUsersArr)) {
                        $res['sharedUsers'] = type_UserList::merge($res['sharedUsers'] ?? null, $removedUsersArr);
                    }
                }
            }
        }
    }
    
    
    /**
     *
     *
     * @param core_Mvc   $mvc
     * @param NULL|array $res
     * @param stdClass   $rec
     * @param NULL|int   $detId
     */
    public function on_AfterGetDefaultDataForComment($mvc, &$res, $rec, $detId = null)
    {
        $res = arr::make($res);
    }
    
    
    /**
     * Подготовка на бутоните на формата за добавяне/редактиране.
     *
     * @param core_Manager $mvc
     * @param stdClass     $res
     * @param stdClass     $data
     */
    public static function on_AfterPrepareEditToolbar($mvc, &$res, $data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        
        if (empty($rec->id) && !empty($rec->threadId) && !empty($rec->originId)) {
            $folderId = $rec->folderId ?? null;
            if (!$folderId) {
                $folderId = doc_Threads::fetchField($rec->threadId, 'folderId');
            }

            if (($mvc->canAddToFolder($folderId) !== false) && doc_Folders::haveRightToFolder($folderId) && ($mvc->onlyFirstInThread ?? null) !== false) {
                $form->toolbar->addSbBtn('Нова нишка', 'save_new_thread', 'id=btnNewThread,order=9.99985', 'ef_icon = img/16/save_and_new.png');
            }
        }
        
        $saveBtnName = (haveRole('powerUser') && !((($mvc->canEditActivated ?? null) === true && in_array($rec->state ?? null, array('active', 'waiting', 'wakeup'))))) ? 'Чернова' : 'Запис';
        $form->toolbar->renameBtn('save', $saveBtnName);

        if (isset($rec->state) && $rec->state == 'pending' && isset($rec->id)) {
            if ($mvc->hasPlugin('doc_plg_MasterRevision')) {
                $form->toolbar->removeBtn('save');
            } else {
                $form->toolbar->setWarning('save', 'Наистина ли искате да направите документа чернова|*?');
            }
        }
        
        // Заявка, чакаща одобрение, не може да се запише пак като заявка без право за това
        $isApprovalPending = isset($rec->id) && (($rec->state ?? null) == 'pending') && cls::haveInterface('doc_ApprovalIntf', $mvc) && doc_ApprovalRequests::getWaiting($mvc->fetchField($rec->id, 'containerId'));
        if ($mvc->haveRightFor('pending', $form->rec) || (isset($rec->state) && $rec->state == 'pending' && !$isApprovalPending)) {
            $form->toolbar->addSbBtn('Заявка', 'save_pending', 'id=btnPending,order=9.99989', 'ef_icon = img/16/tick-circle-frame.png');
        }
    }
    
    
    /**
     * След подготовката на заглавието на формата
     */
    public static function on_AfterPrepareEditTitle($mvc, &$res, &$data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        
        //Добавяме текст по подразбиране за титлата на формата
        if (!empty($form->rec->folderId)) {
            $fRec = doc_Folders::fetch($form->rec->folderId);
            $title = mb_strtolower(tr($data->singleTitle ?? $mvc->singleTitle ?? ''));
            if (core_Users::getCurrent('id', false)) {
                list($t, ) = explode('<div', doc_Folders::recToVerbal($fRec)->title);
                $title .= ' |в|* ' . $t;
            }
        }
        
        $rec = $form->rec;
        
        if (!empty($form->rec->id)) {
            $form->title = 'Редактиране на|* ';
        } else {
            if (Request::get('clone')) {
                $form->title = 'Копие на|* ';
            } else {
                if (!empty($rec->threadId)) {
                    $form->title = 'Добавяне на|* ';
                } else {
                    $form->title = 'Създаване на|* ';
                }
            }
        }
        
        if (!empty($rec->threadId)) {
            $thRec = doc_Threads::fetch($form->rec->threadId);
            setPartIfNot($data, 'singleTitle', $mvc->singleTitle);
            
            if ($thRec->firstContainerId != ($form->rec->containerId ?? null)) {
                $firstDoc = doc_Containers::getDocument($thRec->firstContainerId);
                $form->title = core_Detail::getEditTitle($firstDoc->getInstance(), $firstDoc->that, $data->singleTitle, $rec->id ?? null, null, 50);
                unset($title);
            }
        }
        
        $form->title .= $title ?? '';
    }
    
    
    /**
     * След изпращане на формата
     *
     * @param core_Mvc  $mvc
     * @param core_Form $form
     */
    public static function on_AfterInputEditForm($mvc, $form)
    {
        $rec = &$form->rec;
        if ($form->isSubmitted() && in_array($form->cmd, array('save_pending', 'save_pending_new'))
            && !doc_Files::checkBlanks($mvc, $rec, $form)) {
            return;
        }
        
        // Ако има полета за редуциране на текста
        if ($form->isSubmitted() || $form->gotErrors()) {
            $fieldsForReduce = $mvc->selectFields('#reduceText');
            
            if ($fieldsForReduce) {
                foreach ($fieldsForReduce as $name => $type) {
                    if (isset($rec->{$name})) {
                        $rec->{$name} = self::reduceString($rec->{$name});
                    }
                }
            }
        }
        if ($form->isSubmitted()) {
            if ($form->cmd == 'save_new_thread' && !empty($rec->threadId) && doc_Folders::haveRightToFolder($rec->folderId)) {
                unset($rec->threadId);
            }
            
            // Редакцията анулира чакащото одобрение (след записа)
            $hadApproval = false;
            if (isset($rec->id) && empty($form->_cloneForm) && empty($form->rec->__isBeingChanged) && cls::haveInterface('doc_ApprovalIntf', $mvc)) {
                $exRec = $mvc->fetch($rec->id, 'state,containerId', false);
                if ($exRec->state == 'pending' && doc_ApprovalRequests::getWaiting($exRec->containerId)) {
                    $rec->_cancelApproval = true;
                    $hadApproval = true;
                }
            }

            // Ако документа е бил на заявка преди, обръща се в чернова
            if (isset($rec->id) && ($rec->state ?? null) == 'pending' && ($form->cmd == 'save') && empty($form->rec->__isBeingChanged)) {
                $rec->state = 'draft';
                $rec->brState = 'pending';
                $rec->pendingSaved = true;
                
                // Преизчисляване на запазените количества
                $sP = cls::get('store_Products');
                $sP->updateOnShutdown = true;
            }

            if (in_array($form->cmd, array('save_pending', 'save_pending_new')) && ($mvc->haveRightFor('pending', $rec) || (($rec->state ?? null) == 'pending' && !$hadApproval))) {
                // Преизчисляване на запазените количествата, ако новото състояние е "Заявка"
                if (($rec->state ?? null) != 'pending') {
                    $sP = cls::get('store_Products');
                    $sP->updateOnShutdown = true;
                }
                $form->rec->state = 'pending';
                $form->rec->pendingSaved = true;

                // При клониране id-то все още е на оригиналния документ. Неговите
                // нотификации не трябва да се променят преди записа на клонирания.
                if (!empty($form->rec->id) && empty($form->_cloneForm)) {
                    $oldRec = $mvc->fetch($form->rec->id);
                    $oldSharedUsers = $oldRec->sharedUsers ?? null;
                    $newSharedUsers = property_exists($rec, 'sharedUsers') ? $rec->sharedUsers : $oldSharedUsers;
                    doc_Containers::changeNotifications($rec, $oldSharedUsers, $newSharedUsers);
                }
            }
        }
    }
    
    
    /**
     * Замества повтарящите се стрингове с точки
     *
     * @param string $str
     *
     * @return string
     */
    protected static function reduceString($str)
    {
        $reduceArr = type_Set::toArray(doc_Setup::get('STRING_FOR_REDUCE'));
        
        $pattern = '';
        foreach ($reduceArr as $rStr) {
            if (!($rStr = trim($rStr))) {
                continue;
            }

            $rStr = preg_quote($rStr, '/');

            $pattern .= $pattern ? '|' . $rStr : $rStr;
        }
        
        if ($pattern) {
            $str = preg_replace_callback("/(?'first'({$pattern})\:\s*)(?'others'(\k'first')+)(?'last'(\k'first'))/iu", array(get_called_class(), 'reduceMatches'), $str);
        }
        
        return $str;
    }
    
    
    /**
     *
     *
     * @param array $matches
     */
    protected static function reduceMatches($matches)
    {
        $second = str_ireplace($matches['first'], '.', $matches['others']);
        
        return trim($matches['first']) . ' ' . $second . ' ' . $matches['last'];
    }
    
    
    /**
     * Рендиране на документи за вътрешно представяне
     */
    public function on_AfterGetInlineDocumentBody($mvc, &$res, $id, $mode = 'html', $options = null)
    {
        expect($mode == 'plain' || $mode == 'html' || $mode == 'xhtml');
        
        // Задаваме `text` режим според $mode. singleView-то на $mvc трябва да бъде генерирано
        // във формата, указан от `text` режима (plain или html)
        $startDepth = countR(Mode::$stack);
        Mode::push('text', $mode);
        
        Mode::push('inlineDocument', true);

        $forLlm = Mode::is('renderForLlm');
        if ($forLlm) {
            $fileDoc = $options->rec ?? $mvc->fetchRec($id);
            Mode::push('fileVersionTime', doc_Files::getFilesTime($fileDoc));
        }

        $sudoUser = null;
        if (!Mode::is('text', 'html')) {

            // Ако не е зададено id използваме текущото id на потребите (ако има) и в краен случай id на активиралия потребител
            if (!$userId = ($options->__userId ?? null)) {
                $userId = core_Users::getCurrent();
                if ($userId <= 0) {
                    $userId = $mvc->getContainer($id)->activatedBy;
                }
            }

            // Временна промяна на текущия потребител на този, който е активирал документа
            $sudoUser = core_Users::sudo($userId);
        }
        $modeDepth = countR(Mode::$stack);

        // Ако възникне изключение
        try {
            // Подготвяме данните за единичния изглед
            $data = $mvc->prepareDocument($id, $options);
            
            $data->noDetails = $options->noDetails ?? null;
            $data->noToolbar = !($options->withToolbar ?? null);
            
            $res = $mvc->renderDocument($id, $data);
        } catch (core_exception_Expect $e) {
            
            // Прекъснатото рендиране оставя push-овете си (напр. core_Lg::push) - иначе exitSudo маскира грешката
            while (countR(Mode::$stack) > $modeDepth) {
                Mode::pop();
            }

            // Възстановяване на текущия потребител
            core_Users::exitSudo($sudoUser);

            // Връщаме и 'inlineDocument' и 'text'
            while (countR(Mode::$stack) > $startDepth) {
                Mode::pop();
            }

            reportException($e);
            
            expect(false, $e);
        }
        
        // Възстановяване на текущия потребител
        core_Users::exitSudo($sudoUser);
        
        if ($forLlm) {
            Mode::pop('fileVersionTime');
        }
        Mode::pop('inlineDocument');
        
        // Връщаме старата стойност на 'text'
        Mode::pop('text');
    }
    
    
    /**
     * HTML или plain text изгледа на документ при изпращане по емайл.
     *
     * Това е реализацията по подразбиране на интерфейсния метод doc_DocumentIntf::getDocumentBody()
     * Използва single view на мениджъра на документа.
     *
     * @param core_Mvc $mvc  мениджър на документа
     * @param core_ET  $res  генерирания текст под формата на core_ET шаблон
     * @param int      $id   първичния ключ на документа - key(mvc=$mvc)
     * @param string   $mode `plain` или `html`
     * @access private
     */
    public function on_AfterGetDocumentBody($mvc, &$res, $id, $mode = 'html', $options = null)
    {
        expect($mode == 'plain' || $mode == 'html' || $mode == 'xhtml');
        
        // Задаваме `text` режим според $mode. singleView-то на $mvc трябва да бъде генерирано
        // във формата, указан от `text` режима (plain или html)
        Mode::push('text', $mode);
        
        $sudoUser = null;
        if (!Mode::is('text', 'html')) {
            // Ако не е зададено id използваме текущото id на потребите (ако има) и в краен случай id на активиралия потребител
            if (!$userId = ($options->__userId ?? null)) {
                $userId = core_Users::getCurrent();
                if ($userId <= 0) {
                    $userId = $mvc->getContainer($id)->activatedBy;
                }
            }

            // Временна промяна на текущия потребител на този, който е активирал документа
            $sudoUser = core_Users::sudo($userId);
        }

        // Ако възникне изключение
        try {
            // Подготвяме данните за единичния изглед
            $data = $mvc->prepareDocument($id, $options);
            $res = $mvc->renderDocument($id, $data);
        } catch (core_exception_Expect $e) {
            // Възстановяване на текущия потребител
            core_Users::exitSudo($sudoUser);
            expect(false, $e);
        }

        // Възстановяване на текущия потребител
        core_Users::exitSudo($sudoUser);
        
        // Връщаме старата стойност на 'text'
        Mode::pop('text');
    }
    
    
    /**
     * Промените по документа изискват достъп до нишката.
     */
    public static function on_BeforeGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        $id = $rec->id ?? null;
        if (empty($id) || !in_array($action, array('pickup', 'assign',
            'activate', 'activateagain', 'changestate',
            'stop', 'start', 'close', 'wakeup'))) {
            return;
        }

        $userId = $userId ?? core_Users::getCurrent();
        // Служебните операции запазват собствените си проверки и жизнен цикъл.
        if ($userId == core_Users::SYSTEM_USER) {
            return;
        }

        $documentRec = $mvc->fetch($id);
        $threadId = $documentRec->threadId ?? null;
        $haveThreadAccess = false;
        if (!empty($threadId)) {
            $haveThreadAccess = doc_Threads::haveRightFor('single', $threadId, $userId);
            if (!$haveThreadAccess && core_Packs::isInstalled('colab') && core_Users::haveRole('partner', $userId)) {
                $threadRec = doc_Threads::fetch($threadId);
                $haveThreadAccess = $threadRec && colab_Threads::haveRightFor('single', $threadRec, $userId);
            }
        }

        if (!$haveThreadAccess) {
            $requiredRoles = 'no_one';

            return false;
        }
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     *
     * Забранява изтриването на вече използвани сметки
     *
     * @param core_Manager  $mvc
     * @param string        $requiredRoles
     * @param string        $action
     * @param stdClass|NULL $rec
     * @param int|NULL      $userId
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($requiredRoles == 'no_one') {
            
            return;
        }
        
        // Ако добавяме
        if ($action == 'add') {
            
            // Ако има нишка
            if (!empty($rec->threadId)) {

                // Ако няма права за добавяне в нишката
                if ($mvc->canAddToThread($rec->threadId) === false) {
                    
                    // Никой не може да добавя
                    $requiredRoles = 'no_one';
                } elseif (!doc_Threads::haveRightFor('single', $rec->threadId)) {
                    if (core_Users::haveRole('partner') && core_Packs::isInstalled('colab')) {
                        $tRec = doc_Threads::fetch($rec->threadId);
                        if (!colab_Threads::haveRightFor('single', $tRec)) {
                            $requiredRoles = 'no_one';
                        }
                    } else {
                        $requiredRoles = 'no_one';
                    }
                } else {
                    
                    // Ако папката на нишката е затворена, не може да се добавят документи
                    $folderId = ($rec->folderId ?? null) ?: doc_Threads::fetch($rec->threadId)->folderId;
                    if (doc_Folders::fetch($folderId)->state == 'closed') {
                        $requiredRoles = 'no_one';
                    }
                }
            } elseif (!empty($rec->folderId)) {
                
                // Ако създаваме нова нишка
                
                // Ако няма права за добавяне в папката
                if ($mvc->canAddToFolder($rec->folderId) === false) {
                    
                    // Никой не може да добавя
                    $requiredRoles = 'no_one';
                } elseif (doc_Folders::fetch($rec->folderId)->state == 'closed') {
                    
                    // Ако папката е затворена не могат да се добавят документи
                    $requiredRoles = 'no_one';
                }
            }
            
            if ($requiredRoles != 'no_one') {
                if (core_Users::haveRole('partner') && core_Packs::isInstalled('colab')) {
                    if (!colab_Threads::haveRightFor('list', (object) array('folderId' => $rec->folderId ?? null))) {
                        $requiredRoles = 'no_one';
                    }
                }
            }
        }
        
        if ($requiredRoles == 'no_one') {
            
            return;
        }
        
        if (!empty($rec->id)) {
            $oRec = $mvc->fetch($rec->id);
            
            if ($action == 'delete') {
                $requiredRoles = 'no_one';
            } elseif (($action == 'edit') && ($oRec->state != 'draft' && $oRec->state != 'pending')) {
                if (!(in_array($oRec->state, array('active', 'template', 'waiting', 'wakeup')) && ($mvc->canEditActivated ?? null) === true)) {
                    $requiredRoles = 'no_one';
                } else {
                    // Ако потребителя няма достъп до сингъла, той не може и да редактира записа
                    $haveRightForSingle = $mvc->haveRightFor('single', $rec->id, $userId);
                    if (!$haveRightForSingle) {
                        $requiredRoles = 'no_one';
                    }
                }
            } elseif (($action == 'edit')) {
                
                // Ако потребителя няма достъп до сингъла, той не може и да редактира записа
                $haveRightForSingle = $mvc->haveRightFor('single', $rec->id, $userId);
                if (!$haveRightForSingle) {
                    if (core_Packs::isInstalled('colab') && core_Users::haveRole('partner')) {
                        if ($oRec->createdBy == $userId) {
                            $requiredRoles = 'partner';
                        } else {
                            $requiredRoles = 'no_one';
                        }
                    } else {
                        $requiredRoles = 'no_one';
                    }
                }
            } elseif ($action == 'reject' || $action == 'restore') {
                if (doc_Threads::haveRightFor('single', $oRec->threadId, $userId)) {
                    if ($requiredRoles != 'no_one') {
                        if (!$mvc->hasPlugin('acc_plg_Contable')) {
                            $requiredRoles = 'powerUser';
                        }
                    }
                } else {
                    if (core_Packs::isInstalled('colab') && core_Users::haveRole('partner', $userId)) {
                        if ($oRec->createdBy != $userId) {
                            $requiredRoles = 'no_one';
                        } else {
                            $requiredRoles = 'partner';
                        }
                    }
                }
            } elseif ($action == 'single') {
                // Ако нямаме достъп до нишката
                if (!doc_Threads::haveRightFor('single', $oRec->threadId, $userId) && ((($rec->createdBy ?? null) != $userId) || core_Users::haveRole('partner', $rec->createdBy ?? null))) {
                    
                    // Ако е инсталиран пакета 'colab'
                    if (core_Packs::isInstalled('colab') && !empty($oRec->threadId)) {

                        // И нишката е споделена към контрактора (т.е първия документ в нея е видим и папката на нишката
                        // е споделена с партньора)
                        $thread = doc_Threads::fetch((int) $oRec->threadId);
                        $isVisibleToContractors = $thread && colab_Threads::haveRightFor('single', $thread, $userId);

                        if ($isVisibleToContractors && !empty($oRec->containerId) && doc_Containers::fetchField((int) $oRec->containerId, 'visibleForPartners') == 'yes') {
                            
                            // Тогава позволяваме на контрактора да има достъп до сингъла на този документ
                            $requiredRoles = 'partner';
                        } else {
                            $requiredRoles = 'no_one';
                        }
                    } else {
                        $requiredRoles = 'no_one';
                    }
                    
                    if ($requiredRoles == 'no_one' && $rec) {
                        $modeAllowedContainerIdName = $mvc->getAllowedContainerName();
                        $allowedCidArr = Mode::get($modeAllowedContainerIdName);
                        
                        $cId = $rec->containerId ?? null;
                        
                        if (!$cId && !empty($rec->id)) {
                            $cId = $mvc->fetchField($rec->id, 'containerId');
                        }
                        
                        if ($cId && ($allowedCidArr[$cId] ?? null)) {
                            $requiredRoles = $mvc->getRequiredRoles('psingle', $rec, $userId);
                        }
                    }
                } else {
                    if (($requiredRoles != 'every_one') || ($requiredRoles != 'user')) {
                        $requiredRoles = 'powerUser';
                    }
                }
                
                // Даваме права на системния потребител, ако е сетнат съответния мод
                if ($userId == -1 && Mode::is('isSystemCanSingle')) {
                    $requiredRoles = 'every_one';
                }
            } elseif ($action == 'clone') {
                
                // Ако клонираме
                
                $haveRightForClone = false;
                
                // id на първия документ
                $firstContainerId = doc_Threads::fetch($oRec->threadId)->firstContainerId;
                
                // Ако е първи документ в нишката
                if ($firstContainerId == $oRec->containerId) {
                    
                    // Проверяваме за сингъл права в папката
                    $haveRightForClone = doc_Folders::haveRightFor('single', $oRec->folderId, $userId);
                    
                    // Ако има права
                    if ($haveRightForClone) {
                        
                        // Инстанция на документа
                        $docMvc = doc_Containers::getDocument($oRec->containerId);
                        
                        // Ако може да е начало на нишка
                        $haveRightForClone = ($docMvc->getInstance()->canAddToFolder($oRec->folderId) === false) ? false : true;
                    }
                } else {
                    if (core_Users::haveRole('partner') && $oRec->threadId && core_Packs::isInstalled('colab')) {
                        // За останалите, проверяваме за сингъл в нишката
                        $tRec = doc_Threads::fetch($oRec->threadId);
                        $haveRightForClone = colab_Threads::haveRightFor('single', $tRec, $userId);
                    } else {
                        // За останалите, проверяваме за сингъл в нишката
                        $haveRightForClone = doc_Threads::haveRightFor('single', $oRec->threadId, $userId);
                    }
                    
                    // Ако има права
                    if ($haveRightForClone) {
                        
                        // Инстанция на документа
                        $docMvc = doc_Containers::getDocument($oRec->containerId);
                        
                        // Ако може да се добавя в нишката
                        $haveRightForClone = ($docMvc->getInstance()->canAddToThread($oRec->threadId) === false) ? false : true;
                    }
                }
                
                // Ако един от двата начина върне, че имаме права
                if (!$haveRightForClone) {
                    
                    // Никой не може да клонира
                    $requiredRoles = 'no_one';
                }
            }
        }
        
        // @see plg_Clone
        // Ако ще се клонират данните
        if ($rec && ($action == 'cloneuserdata')) {
            $cRec = clone $rec;
            $tRec = null;
            
            if (!empty($rec->threadId) && !empty($rec->containerId)) {
                $tRec = doc_Threads::fetch($rec->threadId);

                // Ако е първи документ, да се клонира в нова нишка
                if (($tRec->firstContainerId ?? null) == $rec->containerId) {
                    unset($cRec->threadId);
                }
            }
            
            // Трябва да има права за добавяне
            if (!$tRec || !$mvc->haveRightFor('add', $cRec, $userId)) {
                $requiredRoles = 'no_one';
            }
            
            // Ако няма сингъл достъп до нишката пак да няма права
            if ($requiredRoles != 'no_one') {
                if (core_Packs::isInstalled('colab') && core_Users::haveRole('partner', $userId)) {
                    if (!colab_Threads::haveRightFor('single', $tRec)) {
                        $requiredRoles = 'no_one';
                    }
                } else {
                    if (!doc_Threads::haveRightFor('single', $tRec)) {
                        $requiredRoles = 'no_one';
                    }
                }
            }
        }
        
        // Проверка, дали има права за експорт на документа
        if ($action == 'exportdoc') {

            // Партньорът може да види документа и през временния списък с контейнери, който
            // не важи в екшъна за експорт. Затова му се иска реален достъп до нишката
            if (core_Users::haveRole('partner', $userId)) {
                $threadId = $rec->threadId ?? null;
                if (empty($threadId) && !empty($rec->id)) {
                    $threadId = $mvc->fetchField($rec->id, 'threadId');
                }

                $haveThreadAccess = false;
                if (core_Packs::isInstalled('colab') && !empty($threadId)) {
                    $threadRec = doc_Threads::fetch($threadId);
                    if (is_object($threadRec)) {
                        $haveThreadAccess = colab_Threads::haveRightFor('single', $threadRec);
                    }
                }

                if (!$haveThreadAccess) {
                    $requiredRoles = 'no_one';
                }
            }

            if ($requiredRoles != 'no_one') {
                $possibleExportsArr = export_Export::getPossibleExports($mvc->getClassId(), $rec->id ?? null, 1);
                if (empty($possibleExportsArr)) {
                    $requiredRoles = 'no_one';
                }
            }
        }
        
        // При опит за форсиране на документа, като разходен обект
        if ($action == 'forceexpenseitem' && isset($rec->id)) {
            $costClasses = acc_Setup::get('COST_OBJECT_DOCUMENTS');
            
            if (!keylist::isIn($mvc->getClassId(), $costClasses)) {
                
                // Ако класа на документа не е документите, които могат да са разходни пера не може да се форсира
                $requiredRoles = 'no_one';
            } elseif (acc_Items::isItemInList($mvc, $rec->id, 'costObjects')) {
                
                // Ако документа, вече е в номенклатура за 'Разходни обекти', не може отново да се добави
                $requiredRoles = 'no_one';
            } else {
                
                // Ако документа е чернова, затворен или оттеглен, не може да се добави като разходен обект
                if (($rec->state ?? null) == 'draft' || ($rec->state ?? null) == 'rejected' || ($rec->state ?? null) == 'closed' || ($rec->state ?? null) == 'stopped' || ($rec->state ?? null) == 'pending' || ($rec->state ?? null) == 'waiting' || ($rec->state ?? null) == 'template') {
                    $requiredRoles = 'no_one';
                }
            }
        }
        
        // Потребителите само с ранг ексикютив може да редактират документи, които те са създали
        if (!$requiredRoles || $requiredRoles == 'powerUser' || $requiredRoles == 'user') {
            if ((!empty($rec->id) && ($action == 'edit')) || ($action == 'reject')) {
                if (!$userId) {
                    $userId = core_Users::getCurrent();
                }
                if (empty($rec->createdBy)) {
                    $rec = $mvc->fetch($rec->id);
                }
                if ($userId && $userId != $rec->createdBy) {
                    $requiredRoles = $mvc->minRangForEditForeignDoc;
                }
            }
        }
        
        // Ако екшъна е за чакащ документ
        if ($action == 'pending' && isset($rec)) {
            if ($requiredRoles != 'no_one') {
                
                // Само чакащите и черновите могат да стават от чакащи -> чернова или обратно
                if (isset($rec->state) && $rec->state != 'draft') {
                    $requiredRoles = 'no_one';
                } elseif (isset($rec->id) && !$mvc->haveRightFor('single', $rec)) {
                    $requiredRoles = 'no_one';
                }
            }
        }
        
        // Ако действието е за избор на действие при оттегляне
        if ($action == 'selectaction' && isset($rec)) {
            $requiredRoles = $mvc->getRequiredRoles('reject', $rec, $userId);
            
            // Трябва поребителя да може да оттегля документа
            if ($requiredRoles != 'no_one') {
                $tRec = doc_Threads::fetch($rec->threadId);
                
                // И да има достъп до нишката
                if (!doc_Threads::haveRightFor('single', $tRec)) {
                    $requiredRoles = 'no_one';
                
                // И да е първия документ в нея
                } elseif ($tRec->firstContainerId != $rec->containerId) {
                    $requiredRoles = 'no_one';
                } elseif (($itemRec = acc_Items::fetchItem($mvc, $rec->id)) && (($itemRec->state ?? null) == 'closed')) {
                    $requiredRoles = 'no_one';
                } else {
                    // И да има активни контиращи документи и неконтиращи
                    doc_Threads::groupDocumentsInThread($rec->threadId, $contable, $notContable, 'active', 1);
                    if (!(countR($contable) && countR($notContable))) {
                        $requiredRoles = 'no_one';
                    }
                }
            }
        }
        
        // Ако не е зададено, да не е admin по подразбиране
        if ($action == 'viewpsingle') {
            if (!isset($mvc->canViewpsingle)) {
                $requiredRoles = 'no_one';
            }
        }
        
        if ($action == 'psingle' && $rec) {
            $modeAllowedContainerIdName = $mvc->getAllowedContainerName();
            $allowedCidArr = Mode::get($modeAllowedContainerIdName);
            
            $cId = $rec->containerId ?? null;

            if (!$cId && ($rec->id ?? null)) {
                $cId = $mvc->fetchField($rec->id, 'containerId');
            }
            
            if (!$cId || empty($allowedCidArr[$cId])) {
                $requiredRoles = 'no_one';
            }
        }
        
        if ($action == 'pending' && isset($rec)) {
            if (isset($mvc->mainDetail) && ($mvc->requireDetailForPending ?? null) === true) {
                $Detail = cls::get($mvc->mainDetail);
                if (empty($rec->id) || !$Detail->fetch("#{$Detail->masterKey} = '{$rec->id}'")) {
                    $requiredRoles = 'no_one';
                }
            }
        }
        
        if (($action == 'movelast') && ($requiredRoles != 'no_one')) {
            if (doc_Setup::get('MOVE_LAST_DOCUMENT') == 'no') {
                $requiredRoles = 'no_one';
            } elseif (($rec->state ?? null) == 'rejected') {
                $requiredRoles = 'no_one';
            } elseif (!empty($rec->folderId) && !doc_Folders::haveRightFor('single', $rec->folderId)) {
                $requiredRoles = 'no_one';
            } elseif (!empty($rec->folderId) && !$mvc->canAddToFolder($rec->folderId)) {
                $requiredRoles = 'no_one';
            } elseif (!empty($rec->threadId) && (doc_Threads::fetchField($rec->threadId, 'firstContainerId') == ($rec->containerId ?? null))) {
                $requiredRoles = 'no_one';
            } elseif (doc_Containers::getLastDocCid($rec->threadId ?? null) != ($rec->containerId ?? null)) {
                $requiredRoles = 'no_one';
            } elseif (!$mvc->haveRightFor('single', $rec)) {
                $requiredRoles = 'no_one';
            }
        }
    }
    
    
    /**
     *
     * @param core_Manager      $mvc
     * @param NULL|array        $res
     * @param int               $docId
     * @param core_Manager|NULL $mInst
     * @param int               $dId|NULL
     */
    public function on_AfterGetUrlWithAccess($mvc, &$res, $docId, $mInst = null, $dId = null)
    {
        Request::setProtected('pUrl');
        
        if (!isset($mInst)) {
            $mInst = $mvc;
            expect(!$dId);
            $dId = $docId;
        } else {
            expect($dId);
        }
        
        $clsId = null;
        if ($mInst instanceof core_BaseClass) {
            $clsId = $mInst->getClassId();
        }
        
        $isFromList = (int) Mode::is('forListRows');
        
        $res = array($mvc, 'pSingle', $docId, 'pUrl' => $clsId . '_' . $dId . '_' . $docId . '_' . $isFromList, 'ret_url' => true);
        
        // Ако ще се показва в листов изглед
        // Добавяме към масива с временен достъп до сингъл изгледа
        if ($isFromList && $dId) {
            $dRec = $mInst->fetch($dId);
            
            if ($dRec) {
                $modeAllowedContainerIdName = $mvc->getAllowedContainerName();
                
                $allowedCidArr = Mode::get($modeAllowedContainerIdName);
                
                if (!isset($allowedCidArr)) {
                    $allowedCidArr = array();
                }
                
                $allowedCidArr[$dRec->containerId] = $dRec->containerId;
                
                Mode::setPermanent($modeAllowedContainerIdName, $allowedCidArr);
            }
        }
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function on_AfterPrepareDocument($mvc, &$data, $id, $options = null)
    {
        if ($data) {
            
            return;
        }
        
        // Създаваме обекта $data
        $data = new stdClass();
        
        if (is_object($id)) {
            $id = $id->id;
        }
        
        // Ако сме подали $rec'a в опциите, с променени данни (за бласта)
        if (($options->rec->id ?? null) == $id) {
            
            // Използваме rec'а в опциите
            $data->rec = $options->rec;
        } else {
            
            // Трябва да има $rec за това $id
            expect($data->rec = $mvc->fetch($id));
        }

//        $data->cacheKey = 'Doc' . $data->rec->id . Mode::get('text') . Mode::get('printing');
//        $data->threadCachedView = core_Cache::get($mvc->className, $data->cacheKey);

//        if($data->threadCachedView === FALSE) {
        // Подготвяме данните за единичния изглед
        $mvc->prepareSingle($data);

//        }
        
        // MID се генерира само ако :
        //     o подготвяме документа за изпращане навън - !Mode::is('text', 'html')
        //     o има зададен екшън - doclog_Documents::hasAction()
        if (!Mode::is('text', 'html') && doclog_Documents::hasAction() && !Mode::is('getLinkedObj')) {
            if (!isset($options->rec->__mid)) {
                
                // Ако няма стойност
                if (!isset($data->__MID__)) {
                    
                    // Тогава да се запише нов екшън
                    $data->__MID__ = doclog_Documents::saveAction(
                        array('containerId' => $data->rec->containerId)
                    );
                }
                
                if (is_object($options)) {
                    
                    // Ако не е обект, създаваме го
                    if (!isset($options->rec) || !is_object($options->rec)) {
                        $options->rec = new stdClass();
                    }
                    
                    $options->rec->__mid = $data->__MID__;
                }
            }
        }
        
        if (!isset($data->__MID__) && isset($options->rec->__mid)) {
            $data->__MID__ = $options->rec->__mid;
        }
    }
    
    
    /**
     * Кешира и използва вече кеширани рендирани изгледи на документи
     */
    public function on_AfterRenderDocument($mvc, &$tpl, $id, $data)
    {
        if ($tpl) {
            
            return;
        }

        $tpl = $mvc->renderSingle($data);

        // Ако ще се експортира в TXT да не се показва лентата
        if(Mode::is('renderForTxtExport')){
            $tpl->removeBlock('header');
        }

        if ($data->rec->_resending ?? null) {
            $tpl->append(tr($data->rec->_resending), '_resending');
        }
        $tpl->removeBlocks();
        $tpl->removePlaces();

//            if(in_array($data->rec->state, array('closed', 'rejected', 'active', 'waiting', 'open'))) {
//                core_Cache::set($mvc->className, $data->cacheKey, $tpl, isDebug() ?  0.1 : 5);
//            }
//        } else {
//            $tpl = $data->threadCachedView;
//        }
        
        // Заместване на MID. Това няма да се изпълни ако сме в Print Preview. Не може да се
        // премести и в on_AfterRenderSingle, защото тогава ще се кешира стойността на MID,
        // което е неприемливо
        $tpl->content = str_replace(static::getMidPlace(), $data->__MID__ ?? '', $tpl->content);
    }
    
    
    public function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        // Шаблоните с място за състоянието показват черновата там, а не над документа
        if (!empty($data->row->ExtState) && $tpl->isPlaceholderExists('state')) {
            $tpl->replace($data->row->ExtState, 'state');
            $tpl->removeBlock('ExtState');
        }

        if (Request::get('Printing')) {
            // Заместваме MID само ако сме в Print Preview!
            //
            // Причината е, резултата от този метод (а следователно и конкретната стокност на MID)
            // в някои случаи се кешира, а това не бива да се случва!
            $tpl->content = str_replace(static::getMidPlace(), $data->__MID__ ?? '', $tpl->content);
        }
        
        if (!Mode::isReadOnly()) {
            $linkTpl = doc_Linked::getListView('doc', $data->rec->containerId);
            
            $tpl->append($linkTpl, 'DETAILS');
        }
        
        if (Mode::get('printing')) {
            
            $copiesNum = $mvc->getCopiesOnPrint($data->rec);
            if($copiesNum == 1) {
                
                // За всяко копие предизвикваме ивент в документа, ако той иска да добави нещо към шаблона на копието
                $mvc->invoke('AfterRenderPrintCopy', array($tpl, 1, $data->rec));
                return;
            }
            
            $originalTpl = clone($tpl);
            $tpl = new ET('');
            
            for ($i = 1; $i <= $copiesNum; $i++) {
                
                // Ако сме в режим принтиране, добавяме копие на ордера
                $clone = clone($originalTpl);
                
                // Контейнер в който ще вкараме документа + шаблона с параметрите му
                $clsName = ($i != $copiesNum) ? 'print-break' : 'print-break-last';
                $container = new ET("<div class='{$clsName}'>[#clone#]</div>");
                $container->replace($clone, 'clone');
                
                // За всяко копие предизвикваме ивент в документа, ако той иска да добави нещо към шаблона на копието
                $mvc->invoke('AfterRenderPrintCopy', array($container, $i, $data->rec));
                
                $tpl->append($container);
                
                $tpl->removeBlocks();
            }
        }

        if (Mode::is('pdf')) {
            $tpl->push('css/pdf.css', 'CSS');
        }

        bgerp_LastSeenDocumentByUser::queueToLog($data->rec->containerId);
    }
    
    
    /**
     * Колко копия да се отпечатат от документа при принтиране
     */
    public static function on_AfterGetCopiesOnPrint($mvc, &$res, $id)
    {
        if(empty($res)){
            $res = isset($mvc->defaultCopiesOnPrint) ? $mvc->defaultCopiesOnPrint : 1;
        }
    }
    
    
    
    /**
     * Изпълнява се, ако е дефиниран метод getContragentData
     */
    public function on_AfterGetContragentData($mvc, $data, $id)
    {
    }
    
    
    /**
     * Връща тялото на имейла генериран от документа
     *
     * @param core_Mvc $mvc
     * @param unknown NULL|string
     * @param int  $originId
     * @param bool $isForwarding
     *
     * @see email_DocumentIntf
     */
    public function on_AfterGetDefaultEmailBody($mvc, $data, $originId, $isForwarding = false)
    {
    }
    
    
    /**
     * Връща заглавието на имейла
     *
     * @param core_Mvc    $mvc
     * @param NULL|string $res
     * @param int         $id
     * @param bool        $isForwarding
     *
     * @see email_DocumentIntf
     */
    public function on_AfterGetDefaultEmailSubject($mvc, &$res, $id, $isForwarding = false)
    {
        $title = '';
        
        if ($id) {
            $row = $mvc->getDocumentRow($id);
            $title = html_entity_decode($row->title, ENT_COMPAT | ENT_HTML401, 'UTF-8');
        }
        
        if (!$isForwarding) {
            if ($id) {
                if ($mvc instanceof email_Incomings) {
                    $res = 'Re: ' . $title;
                } else {
                    $res = $title;
                }
            }
        } else {
            $res = 'Fw: ' . $title;
        }
    }
    
    
    /**
     * Реализация по подразбиране на интерфейсния метод ::getThreadState()
     *
     * TODO: Тук трябва да се направи проверка, дали документа е изпратен или отпечатан
     * и само тогава да се приема състоянието за затворено
     */
    public function on_AfterGetThreadState($mvc, &$state, $id)
    {
        if (!$state) {
            $state = 'closed';
        }
    }
    
    
    /**
     * Реализация по подразбиране на интерфейсния метод ::getShared()
     * За фунцкии, които не използват doc_SharablePlg
     */
    public function on_AfterGetShared($mvc, &$shared, $id)
    {
    }
    
    
    /**
     * Реализация по подразбиране на интерфейсния метод ::canAddToFolder()
     */
    public function on_AfterCanAddToFolder($mvc, &$res, $folderId)
    {
        if (!isset($res)) {
            $res = true;
        }
    }
    
    
    /**
     * Реализация по подразбиране на интерфейсния метод ::canAddToThread()
     */
    public function on_AfterCanAddToThread($mvc, &$res, $threadId)
    {
        $res = !($mvc->onlyFirstInThread ?? null);
    }
    
    
    /**
     * Връща името на документа с разширение .pdf и стойности 'off'
     *
     * @return array $res - Масив с типа (разширението) на файла и стойност указваща дали е избрана
     *               по подразбиране
     */
    public function on_AfterGetPossibleTypeConvertings($mvc, &$res, $id)
    {
        //Превръщаме $res в масив
        $res = (array) $res;
        
        // Ако е обект, използваме го директно
        if (is_object($id)) {
            $rec = $id;
        } else {
            //Вземаме данните
            $rec = $mvc::fetch($id);
        }
        
        //Обхождаме всички полета
        foreach ($mvc->fields as $field) {
            
            //Проверяваме дали е инстанция на type_RIchtext
            if ($field->type instanceof type_Richtext) {
                if (($field->type->params['hndToLink'] ?? null) == 'no') {
                    continue;
                }
                
                //Името на полето
                $fieldName = $field->name;
                
                //Имената на намерените документи
                $names = doc_RichTextPlg::getAttachedDocs($rec->$fieldName);
                
                if (countR($names)) {
                    foreach ($names as $name => $doc) {
                        $res += $doc['mvc']->getTypeConvertingsByClass($doc['rec']->id);
                    }
                }
            }
        }
    }
    
    
    /**
     * Връща максимално допустимия размер за прикачени файлове
     *
     * @param core_Mvc $mvc
     * @param int      $min
     */
    public function on_AfterGetMaxAttachFileSizeLimit($mvc, &$max)
    {
        static $maxSizeArr = array();
        
        $clsId = $mvc->getClassId();
        
        if (!($maxSizeArr[$clsId] ?? null)) {
            if (!$max) {
                $conf = core_Packs::getConfig('email');
                $maxAttachedLimit = $conf->EMAIL_MAX_ATTACHED_FILE_LIMIT;
                
                // Инстанция на класа за определяне на размера
                $FileSize = cls::get('fileman_FileSize');
                
                // Вземаме размерите, които ще влияят за изпращането на файлове
                $memoryLimit = ini_get('memory_limit');
                
                // Вземаме вербалното им представяне
                $memoryLimit = $FileSize->fromVerbal($memoryLimit) / 3;
                
                // Вземаме мининалния размер
                $maxSizeArr[$clsId] = min($maxAttachedLimit, $memoryLimit);
            } else {
                $maxSizeArr[$clsId] = $max;
            }
        }
        
        $max = $maxSizeArr[$clsId];
    }
    
    
    /**
     * Връща вербалната стойност на размерите подадени в масива
     *
     * @param core_Mvc $mvc
     * @param string   $res
     * @param array    $dataArr
     */
    public function on_AfterGetVerbalSizesFromArray($mvc, &$res, $dataArr)
    {
        $sizeAll = 0;
        
        // Събираме стойностите от масива
        foreach ($dataArr as $size) {
            $sizeAll += $size;
        }
        
        // Вербализираме стойността
        $FileSize = cls::get('fileman_FileSize');
        $res = $FileSize->toVerbal($sizeAll);
    }
    
    
    /**
     *
     *
     * @param core_Mvc $mvc
     * @param bool     $res
     * @param array    $sizeArr
     */
    public function on_AfterCheckMaxAttachedSize($mvc, &$res, $sizeArr)
    {
        $nSize = 0;
        
        $min = $mvc->getMaxAttachFileSizeLimit();
        
        // Обхождаме масива
        foreach ((array) $sizeArr as $size) {
            
            // Добавяме към размера
            $nSize += $size;
            
            // Ако общия размер на файловете е над допустимия минимум
            if ($nSize > $min) {
                $res = false;
                
                return ;
            }
        }
        
        $res = true;
    }
    
    
    /**
     * Връща масив с размерите на прикачените файлове
     *
     * @param core_Mvc $mvc
     * @param array    $resArr
     * @param array    $filesArr
     */
    public function on_AfterGetFilesSizes($mvc, &$resArr, $filesArr)
    {
        foreach ((array) $filesArr as $fileHnd => $dummy) {
            
            // Вземаме метаданните за файла
            $meta = fileman::getMeta($fileHnd);
            
            // Добавяме размера за този манипулатор
            $resArr[$fileHnd] = $meta['size'];
        }
    }
    
    
    /**
     * Връща размера на всички подадени документи
     *
     * @param core_Mvc $mvc
     * @param array    $resArr
     * @param array    $docsArr
     */
    public function on_AfterGetDocumentsSizes($mvc, &$resArr, $docsArr)
    {
        foreach ((array) $docsArr as $doc) {
            $resArr[$doc['fileName']] = $doc['doc']->getDocumentSize($doc['ext']);
        }
    }
    
    
    /**
     * Връща размера на документа
     *
     * @param core_Mvc $mvc
     * @param string   $res
     * @param int      $id
     * @param int      $type
     */
    public function on_AfterGetDocumentSize($mvc, &$res, $id, $type)
    {
        switch (strtolower($type)) {
            case 'pdf':
                $res = 300000;
            break;
        }
    }
    
    
    /**
     *
     *
     * @param core_Mvc $mvc
     * @param string   $res
     * @param int      $id
     *
     * @see email_Incomings->on_BeforeGetTypeConvertingsByClass()
     * @see email_Incomings->on_BeforeCheckSizeForAttach()
     */
    public function on_AfterCheckSizeForAttach($mvc, &$res, $id)
    {
    }
    
    
    /**
     * Метод по подразбиране за връщане на възможните файлове за прикачване.
     * По подразбиране всики имат възможност за прикачане на pdf.
     */
    public function on_AfterGetTypeConvertingsByClass($mvc, &$res, $id)
    {
        //Превръщаме $res в масив
        $res = (array) $res;
        
        // Вземаме манипулатора на файла
        $name = $mvc->getHandle($id);
        
        //Името на файла е с големи букви, както са документите
        $name = strtoupper($name) . '.pdf';
        
        //Задаваме полето за избор, да не е избран по подразбиране
        $res[$name] = 'off';
    }
    
    
    /**
     * Реализация по подразбиране на doc_DocumentIntf::convertTo()
     *
     * @param core_Mvc $mvc
     * @param array    $res      масив с манипулатор на файл (@see fileman)
     * @param int      $id       първичен ключ на документа
     * @param string   $type     формат, в който да се генерира съдържанието на док.
     * @param string   $fileName име на файл, в който да се запише резултата
     */
    public static function on_AfterConvertTo($mvc, &$res, $id, $type, $fileName = null)
    {
        // Преобразуваме в масив
        $res = (array) $res;
        $scope = new stdClass();
        try {
            $mvc->invoke('BeginFileConversion', array($scope, $id, $type, $fileName));

            if (!isset($fileName)) {
                expect($mvc->abbr ?? null, 'Липсва зададена абревиатура за документния клас ' . get_class($mvc));

                $fileName = strtoupper($mvc->abbr ?? '');
                if (!empty($type)) {
                    $fileName .= '.' . $type;
                }
            }

            switch (strtolower($type)) {
                case 'pdf':
                    doclog_Documents::pushAction(
                        array(
                            'action' => doclog_Documents::ACTION_PDF,
                            'containerId' => $mvc->getContainer($id)->id,
                            'data' => (object) array(
                                'sendedBy' => core_Users::getCurrent(),
                            )
                        )
                    );

                    Mode::push('pdf', true);

                    $html = $mvc->getDocumentBody($id, 'xhtml');

                    Mode::pop('pdf');

                    doclog_Documents::popAction();

                    //Манипулатора на новосъздадения pdf файл
                    $fileHnd = doc_PdfCreator::convert($html, $fileName);

                    if ($fileHnd) {
                        $res[$fileHnd] = $fileHnd;
                    }

                break;
            }
        } finally {
            $mvc->invoke('EndFileConversion', array($scope, &$res));
        }
    }
    
    
    /**
     * Конвертира документа към pdf файл и връща манипулатора му
     *
     * @param string $fileName - Името на файла, без разширението
     * @param string $type     - Разширението на файла
     *
     * return array $res - Масив с fileHandler' и на документите
     *
     * @deprecated
     * @see doc_DocumentIntf::convertTo()
     */
    public function on_AfterConvertDocumentAsFile($mvc, &$res, $id, $fileName, $type)
    {
        //Превръщаме $res в масив
        $res = (array) $res;
        
        if (strtolower($type) != 'pdf') {
            
            return ;
        }
        
        $scope = new stdClass();
        try {
            $mvc->invoke('BeginFileConversion', array($scope, $id, $type, $fileName));

            //Емулираме режим 'xhtml', за да покажем статичните изображения
            Mode::push('text', 'xhtml');

            //Вземаме информация за документа, от имена на файла - името на класа и id' to
            $fileInfo = doc_RichTextPlg::getFileInfo($fileName);

            //Ако не може да се намери информация, тогава се прескача
            if (!$fileInfo) {

                return;
            }

            //Името на класа
            $className = $fileInfo['className'];

            $rec = $className::fetchByHandle($fileInfo);

            //Вземаме containerId' то на документа
            $containerId = $rec->containerId;

            //Ако няма containerId - прескачаме
            if (!$containerId) {

                return;
            }

            //Вземаме документа
            $document = doc_Containers::getDocument($containerId);

            //Данните на документа
            $data = $document->prepareDocument();

            //Рендираме документа
            $html = $document->renderDocument($data);

            $html = $mvc->getDocumentBody($id, 'xhtml');

            //Манипулатора на новосъздадения pdf файл
            $fh = doc_PdfCreator::convert($html, $fileName);

            //масив с всички pdf документи и имената им
            $res[$fh] = $fh;

            //Връщаме старата стойност на 'text'
            Mode::pop('text');
        } finally {
            $mvc->invoke('EndFileConversion', array($scope, &$res));
        }
    }
    
    
    /**
     * След извличане на ключовите думи
     */
    public function on_AfterGetSearchKeywords($mvc, &$searchKeywords, $rec)
    {
        $rec = $mvc->fetchRec($rec);
        
        if (!isset($searchKeywords)) {
            $searchKeywords = plg_Search::getKeywords($mvc, $rec);
        }
        
        if (!empty($rec->id)) {
            $handle = $mvc->getHandle($rec->id);

            $handleNormalized = plg_Search::normalizeText($handle);
            
            if (strpos($searchKeywords ?? '', $handleNormalized) === false) {
                $searchKeywords = ($searchKeywords ?? '') . ' ' . $handleNormalized;
            }
        }

        $lKeywords = doc_Linked::getKeywordsForLinked($rec->containerId ?? null);
        if (strlen(trim($lKeywords ?? ''))) {
            $lKeywords = plg_Search::normalizeText($lKeywords);
            if (strpos($searchKeywords ?? '', $lKeywords) === false) {
                $searchKeywords = ($searchKeywords ?? '') . ' ' . $lKeywords;
            }
        }
    }
    
    
    /**
     * Полета, по които да се генерират ключове за търсене
     *
     * @param core_Mvc $mvc
     * @param array    $searchFieldsArr
     */
    public function on_AfterGetSearchFields($mvc, &$searchFieldsArr)
    {
        if (!$searchFieldsArr) {
            $searchFieldsArr = arr::make($mvc->searchFields ?? null);
        }
    }
    
    
    /**
     * Дали видът документ може да се печата в състояние "Чернова" (doc_Setup DOC_PRINT_DRAFT_DOC_TYPES)
     *
     * @param mixed $mvc
     *
     * @return bool
     */
    public static function canPrintDraft($mvc)
    {
        $docTypes = doc_Setup::get('PRINT_DRAFT_DOC_TYPES');
        if (empty($docTypes)) return false;

        return keylist::isIn(core_Classes::getId($mvc), $docTypes);
    }


    /**
     * Връща стринг, който се използва за плейсхолдер на mid стринга
     *
     * @return string
     */
    public static function getMidPlace()
    {
        return '__MID__';
    }
    
    
    /**
     * Метод по подразбиране, за намиране на прикачените файлове в документите.
     * Извиква се само ако метода getAttachments($id) не съществува в класа
     */
    public function on_AfterGetAttachments($mvc, &$res, $rec)
    {
        // Ако не е обект, тогава вземаме записите за съответния документ
        if (!is_object($rec)) {
            $rec = $mvc->fetch($rec);
        }
        
        $res = $mvc->getLinkedFiles($rec);
        
        if (!isset($res)) {
            $res = array();
        }
        
        return $res;
    }
    
    
    /**
     * Помощна функция за вземане на свързаните обекти
     * 
     * @param integer $cId
     * @param string $type
     * @param null|integer $userId
     * 
     * @return NULL|array
     */
    private static function getLinkedObj($cId, $type = 'files', $userId = null)
    {
        $oCid = Mode::get('saveObjectsToCid');
        
        $objArr = null;
        
        $pushUser = false;
        if (!isset($userId)) {
            $userId = core_Users::getCurrent();
        } else {
            $pushUser = true;
        }
        
        // Ако сме пушнали, но няма запис за таблицата
        if ($oCid) {
            $objArr = doc_UsedInDocs::getObjectVals($oCid, $userId, $type);
            if (!isset($objArr)) {
                $oCid = null;
            }
        }
        
        $pushed = false;
        
        // Ако не са извлечени файловете или не сме в процес на извличане - форсираме процеса
        if ((!$oCid && $cId) || ($oCid && ($oCid != $cId))) {
            Mode::push('saveObjectsToCid', $cId);
            $sudoPushed = false;
            try {
                $cRec = doc_Containers::fetch($cId);
                if ($cRec->docClass) {
                    $docMvc = cls::get($cRec->docClass);
                }
                
                if ($docMvc) {
                    if (!($cRec->docId)) {
                        $cRec->docId = $docMvc->fetchField("#containerId = {$cRec->id}", 'id');
                        $cInst = cls::get('doc_Containers');
                        $cInst->save_($cRec, 'docId');
                    }
                    
                    Mode::push('getLinkedObj', true);
                    $pushed = true;
                    if ($pushUser) {
                        core_Users::sudo($userId);
                        $sudoPushed = true;
                    }
                    // Документът се подготвя целия само за да се намерят файловете в него
                    core_Debug::startTimer('LINKED_OBJ_PREPARE_DOC');
                    $docMvc->prepareDocument($cRec->docId);
                    core_Debug::stopTimer('LINKED_OBJ_PREPARE_DOC');
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Exception $e) {
                reportException($e);
            } catch (Throwable  $e) {
                reportException($e);
            } finally {
                if ($sudoPushed) core_Users::exitSudo();
                if ($pushed) Mode::pop('getLinkedObj');
                Mode::pop('saveObjectsToCid');
            }
        }
        
        doc_UsedInDocs::flushArr();
        
        if (!isset($objArr) || $pushed) {
            $objArr = doc_UsedInDocs::getObjectVals($cId, $userId, $type);
        }
        
        return $objArr;
    }
    
    
    /**
     * Връща контейнера на документа - записът може да е непълен или още незаписан
     *
     * @param core_Mvc     $mvc
     * @param object|false $rec
     *
     * @return int|null
     */
    private static function getLinkedObjContainerId($mvc, $rec)
    {
        if (!is_object($rec)) {
            
            return null;
        }
        
        $cId = $rec->containerId ?? null;
        if (!$cId && !empty($rec->id)) {
            $cId = $mvc->fetchField($rec->id, 'containerId');
        }
        
        return $cId;
    }
    
    
    /**
     * Метод по подразбиране за намиране на прикачените файлове в документ
     *
     * @param object $mvc -
     * @param array  $res - Масив с откритете прикачените файлове
     * @param int    $rec -
     */
    public static function on_AfterGetLinkedFiles($mvc, &$res, $rec)
    {
        if (!isset($res)) {
            $res = array();
        }
        
        if (($mvc->expectFiles ?? null) === false) {
            
            return ;
        }
        
        if (!is_object($rec)) {
            $rec = $mvc->fetch($rec);
        }
        
        $cId = self::getLinkedObjContainerId($mvc, $rec);
        if (!$cId) {
            
            return ;
        }
        
        $filesArr = self::getLinkedObj($cId, 'files');
        
        if (is_array($filesArr)) {
            foreach ($filesArr as $fileHndArr) {
                if (!is_array($fileHndArr)) {
                    continue;
                }
                foreach ($fileHndArr as $fh => $name) {
                    $res[$fh] = $name;
                }
            }
        }
    }
    
    
    /**
     * Метод по подразбиране за намиране на прикачените картинки в документ
     *
     * @param core_Mvc $mvc -
     * @param array    $res - Масив с откритете прикачените файлове
     * @param int      $rec -
     */
    public function on_AfterGetLinkedImages($mvc, &$res, $rec)
    {
        if (!isset($res)) {
            $res = array();
        }
        
        if (($mvc->expectFiles ?? null) === false) {
            
            return ;
        }
        
        if (!is_object($rec)) {
            $rec = $mvc->fetch($rec);
        }
        
        $cId = self::getLinkedObjContainerId($mvc, $rec);
        if (!$cId) {
            
            return ;
        }
        
        $imgArr = self::getLinkedObj($cId, 'images');
        
        if (is_array($imgArr)) {
            foreach ($imgArr as $fileNameArr) {
                if (!is_array($fileNameArr)) {
                    continue;
                }
                foreach ($fileNameArr as $name) {
                    $res[$name] = $name;
                }
            }
        }
    }
    
    
    /**
     *
     *
     * @param core_Mvc $mvc
     * @param array    $res
     * @param int      $id
     * @param int      $userId
     */
    public static function on_AfterGetLinkedDocuments($mvc, &$res, $id, $userId = null, $data = null)
    {
        if (!isset($res)) {
            $res = array();
        }
        
        if (($mvc->expectDocs ?? null) === false) {
            
            return ;
        }
        
        try {
            $rec = $mvc->fetchRec($id);
        } catch (core_exception_Expect $e) {
            reportException($e);
            
            return ;
        }
        
        $cId = self::getLinkedObjContainerId($mvc, $rec);
        if (!$cId) {
            
            return ;
        }
        
        $docsArr = self::getLinkedObj($cId, 'docs', $userId);
        
        if (is_array($docsArr)) {
            foreach ($docsArr as $docArr) {
                if (!is_array($docArr)) {
                    continue;
                }
                foreach ($docArr as $cid) {
                    $requestedDoc = doc_Containers::getDocument($cid);
                    $hnd = $requestedDoc->getHandle();
                    $res[$hnd] = $hnd;
                }
            }
        }
    }
    
    
    /**
     * Прихваща извикването на AfterSaveLogChange в change_Plugin
     *
     * @param core_MVc $mvc
     * @param array    $recsArr - Масив със записаните данни
     */
    public function on_AfterSaveLogChange($mvc, $recsArr)
    {
        // Отбелязване в лога
        doclog_Documents::changed($recsArr);
        if (!empty($recsArr)) {
            $lRec = end($recsArr);
            if ($lRec->docId && cls::load($lRec->docClass, true)) {
                $inst = cls::get($lRec->docClass);
                $inst->touchRec($lRec->docId);
            }
        }
    }
    
    
    /**
     * Връща документа, породил зададения документ - реализация по подразбиране
     *
     * @param core_Mvc   $mvc
     * @param object     $origin
     * @param int|object $id
     * @param string     $intf
     *
     * @return NULL|core_ObjectReference
     */
    public static function on_AfterGetOrigin(core_Mvc $mvc, &$origin, $rec, $intf = null)
    {
        if (isset($origin)) {
            
            return;
        }
        
        $rec = $mvc->fetchRec($rec);
        
        $origin = doc_Threads::getFirstDocument($rec->threadId ?? null);
    }
    
    
    /**
     * Реализация по подразбиране на метод getDescendants()
     *
     * Метода връща референции към документите (от всевъзможни типове),
     * които са от същата нишка на даден документ (без него)
     *
     * @param core_Mvc $mvc
     * @param array    $chain       масив от core_ObjectReference
     * @param int      $originDocId key(mvc=$mvc)
     */
    public static function on_AfterGetDescendants(core_Mvc $mvc, &$chain, $originDocId)
    {
        $chain = array();
        
        $query = doc_Containers::getQuery();
        
        // Извличане на треда и контейнера на документа
        $originRec = $mvc->fetch($originDocId);
        $threadId = $originRec->threadId ?? null;
        $containerId = $originRec->containerId ?? null;
        
        // Намиране на последващите документи в треда (различни от текущия)
        $chainContainers = $query->fetchAll("
            #id != {$containerId}
            AND #threadId = {$threadId}
            AND #docId IS NOT NULL
        ", 'id, originId');
        
        // За всеки намерен документ, вкарва се във веригата
        foreach ($chainContainers as $cc) {
            try {
                $chain[$cc->id] = doc_Containers::getDocument($cc->id);
            } catch (core_exception_Expect $e) {
            }
        }
    }
    
    
    /**
     * Реализация по подразбиране на интерфейсния метод ::getUsedDocs()
     * Намира всички цитирания на документи в полета Richtext
     * и ги подготвя във вид подходящ за маркиране като използвани
     */
    public function on_AfterGetUsedDocs($mvc, &$res, $id)
    {
        $rec = $mvc->fetch($id);
        
        if ($rec !== false) {
            $docs = doc_RichTextPlg::getDocsInRichtextFields($mvc, $rec);
        } else {
            $docs = array();
        }
        
        if (!empty($docs)) {
            foreach ($docs as $doc) {
                if (isset($doc['rec']->containerId)) {
                    $res[$doc['rec']->containerId] = $doc['rec']->containerId;
                }
            }
        }
        
        // Ако ориджина е от друг тред, добавяме и него
        if ($rec && isset($rec->originId)) {
            $cRec = doc_Containers::fetch($rec->originId);
            if ($cRec->threadId != $rec->threadId) {
                $res[$rec->originId] = $rec->originId;
            }
        }
    }
    
    
    /**
     * В кои корици може да се вкарва документа
     *
     * @return array - интерфейси, които трябва да имат кориците
     */
    public function getCoversAndInterfacesForNewDoc($mvc, &$res)
    {
        if (empty($res)) {
            
            return;
        }
    }
    
    
    /**
     * Дефолт метод филтриращ заявка към doc_Folders
     * Добавя условия в заявката, така, че да останат само тези папки,
     * в които може да бъде добавен документ от типа на $mvc
     *
     * @param core_Mvc   $mvc        Мениджър на документи
     * @param void       $res        Резултат - не се използва
     * @param core_Query $query      Заявка към doc_Folders
     * @param bool       $viewAccess
     */
    public function on_AfterRestrictQueryOnlyFolderForDocuments($mvc, &$res, $query, $viewAccess = false)
    {
        $query = doc_Folders::restrictAccess($query, null, $viewAccess);
    }
    
    
    /**
     * Метод по подразбиране
     * Връща иконата на документа
     */
    public function on_AfterGetIcon($mvc, &$res, $id = null)
    {
        if (!$res) {
            $res = $mvc->singleIcon ?? null;
            if (log_Browsers::isRetina()) {
                $icon2 = str_replace('/16/', '/32/', $res ?? '');
                
                if (getFullPath($icon2)) {
                    $res = $icon2;
                }
            }
        }
    }
    
    
    /**
     * Преди записване на клонирания запис
     *
     * @param core_Mvc $mvc
     * @param object   $rec
     * @param object   $nRec
     *
     * @see plg_Clone
     */
    public function on_BeforeSaveCloneRec($mvc, $rec, $nRec)
    {
        // Премахваме ненужните полета
        unset($nRec->searchKeywords);
        unset($nRec->createdOn);
        unset($nRec->createdBy);
        unset($nRec->modifiedOn);
        unset($nRec->modifiedBy);
        unset($nRec->brState);
        unset($nRec->activatedBy);
        unset($nRec->activatedOn);
        
        if (!core_Users::haveRole('partner')) {
            unset($nRec->state);
        }

        $threadId = $nRec->threadId ?? $rec->threadId;
        $containerId = $nRec->containerId ?? $rec->containerId;
        
        if ($threadId && $containerId) {
            $tRec = doc_Threads::fetch($threadId);
            
            // Ако е първи документ, да се клонира в нова нишка
            if ($tRec->firstContainerId == $containerId) {
                unset($nRec->threadId);
            }
        }
        
        unset($nRec->containerId);
        unset($nRec->pendingSaved);
    }
    
    
    /**
     * Добавя в условието да се извличат всички документи, които са начало на нишка,
     * не са отхвърлени и са от съответната папка
     * Извиква се при извикване на GetSameFirstDocumentsQuery
     *
     * @param core_Mvc   $mvc      - Инстанция на класа
     * @param core_Query $query    - Резултатния обект
     * @param int        $folderId - id на папката
     * @param array      $params   - Масив с допълнителни параметри
     */
    public static function on_AfterGetSameFirstDocumentsQuery($mvc, &$query, $folderId, $params = array())
    {
        if (!$query) {
            $query = $mvc->getQuery();
        }
        
        $query->where(array("#folderId = '[#1#]'", $folderId));
        $query->where("#state != 'rejected'");
        $query->EXT('firstContainerId', 'doc_threads', 'externalName=firstContainerId');
        $query->where('#firstContainerId = #containerId');
    }
    
    
    public static function on_BeforeRenderWrapping($mvc, &$res, &$tpl, $data = null)
    {
        if (haveRole('powerUser') && ((Request::get('Act') == 'edit' || Request::get('Act') == 'add' || Request::get('Act') == 'changeFields' || Request::get('Act') == 'cloneFields')
            || (($data->rec->threadId ?? null) && !doc_Threads::haveRightFor('single', $data->rec->threadId)))) {
            $dc = cls::get('doc_Containers');
            $dc->currentTab = 'Нишка';
            $res = $dc->renderWrapping($tpl, $data);
            
            // Задаваме таба на менюто да сочи към документите
            Mode::set('pageMenu', 'Документи');
            Mode::set('pageSubMenu', 'Всички');
            
            return false;
        }
    }

    
    /**
     * Създава нов документ със съответните стойности
     *
     * @param core_Mvc $mvc
     * @param NULL|int $id
     * @param object   $rec
     */
    public static function on_AfterCreateNew($mvc, &$id, $rec)
    {
        // Очакваме да има такива полета в модела
        $allFldArr = $mvc->selectFields("#kind == 'FLD'");
        $recArr = (array) $rec;
        foreach ($recArr as $field => $dummy) {
            expect($allFldArr[$field], "Полето '{$field}' липсва в модела");
        }
        
        $id = $mvc->save($rec);
    }
    
    
    /**
     * Генерираме ключа за кеша
     * Интерфейсен метод
     *
     * @param core_Mvc          $mvc
     * @param NULL|FALSE|string $res
     * @param NULL|int          $id
     * @param object            $cRec
     *
     * @see doc_DocumentIntf
     */
    public static function on_AfterGenerateCacheKey($mvc, &$res, $id, $cRec)
    {
        // Ако не е оставено време за кеширане - не генерираме ключ
        if (!doc_Setup::get('CACHE_LIFETIME') > 0) {
            $res = false;
            
            return ;
        }
        
        // Ако документа има отворена история - не се кешира
        if ($cRec->id == Request::get('Cid')) {
            $res = false;
            
            return ;
        }
        
        // Ако документа има отворена история - не се кешира
        if ($cRec->id == Request::get('Sid')) {
            $res = false;
            
            return ;
        }
        
        // Ако модела не допуска кеширане - ключ не се генерира
        if ($mvc->preventCache ?? null) {
            $res = false;
            
            return ;
        }
        
        // Ако документа е в състояние "чернова" и е променян преди по-малко от 10 минути - не се кешира.
        if ($cRec->state == 'draft' || $cRec->state == 'pending') {
            $res = false;
            
            return ;
        }
        
        if ($id) {
            $rec = $mvc->fetchRec($id);
        } else {
            $rec = new stdClass();
        }
        
        // Потребител
        $userId = core_Users::getCurrent();
        
        // Последно модифициране
        $modifiedOn = $cRec->modifiedOn;
        
        // Контейнер
        $containerId = $cRec->id;
        
        // Положение на пейджърите
        $pageVar = core_Pager::getPageVar($mvc->className, $id);
        $pages = serialize(Request::getVarsStartingWith($pageVar));
        
        // Режим на екрана
        $screenMode = Mode::get('screenMode');
        
        // Отворен горен таб
        $tabTop = Request::get('TabTop');
        
        // Отворен таб с друго име
        $tabTop2 = Request::get('TabTop' . $rec->containerId);
        
        $rejected = Request::get('Rejected');
        
        // Отворен таб на историята
        $tab = Request::get('Tab');
        
        $lang = core_Lg::getCurrent();
        
        $cacheStr = $userId . '|' . $containerId . '|' . $modifiedOn . '|' . $pages . '|' . $screenMode . '|' . $tabTop  . '|' . $tabTop2 . '|' . $tab . '|' . $lang . '|' . $rejected;

        // Ако има странициране в детайлите и ги добавяме към ключа
        foreach ((array)Request::$vars['_GET'] as $key => $val) {
            if (strpos($key, 'P_') === 0) {
                $cacheStr .= '|' . $val;
            }
        }

        // Добавка за да работи сортирането на детайли
        $dHnd = $mvc->getHandle($id);
        if (Request::get('docId') == $dHnd) {
            $cacheStr .= Request::get('Sort');
        }
        
        if ($res) {
            $cacheStr .= $res;
        }

        // Състоянието в заглавието на документа има различен HTML във v2.
        if (core_page_Wrapper::isInternalV2()) {
            $cacheStr = 'v2|' . $cacheStr;
        }

        $res = md5($cacheStr);
    }
    
    
    /**
     *
     *
     * @param core_Master $mvc
     * @param string|NULL $res
     * @param int         $id
     * @param bool|NULL   $escape
     */
    public function on_BeforeGetTitleForId($mvc, &$res, $id, $escape = true)
    {
        if (!$id) {
            
            return ;
        }
        
        try {
            $row = $mvc->getDocumentRow($id);
            
            $res = str::limitLen($row->title, 35);
            
            return false;
        } catch (core_exception_Expect $e) {
            
            return ;
        }
    }
    
    
    /**
     * Обновява мастъра
     *
     * @param mixed $id - ид/запис на мастъра
     */
    public static function on_AfterUpdateMaster($mvc, &$res, $id)
    {
        if (!$res) {
            $rec = $mvc->fetchRec($id);
            if ($rec) {
                $dKey = $mvc->className . '|' . $rec->id;
                $mvc->pendingUpdateModifiedArr[$dKey] = array('id' => $rec->id, 'mvc' => $mvc, 'modifiedOn' => dt::now(), 'modifiedBy' => core_Users::getCurrent());
            }
        }
    }

    
    /**
     * Обновява modified стойностите
     *
     * @param core_Master $mvc
     * @param bool|NULL   $res
     * @param int         $id
     */
    public static function on_AfterTouchRec($mvc, &$res, $id)
    {
        $rec = $mvc->fetchRec($id);
        if ($rec) {
            // Задаваме стойностите на полетата за последно модифициране
            if (!($rec->_notModified ?? null)) {
                $dKey = $mvc->className . '|' . $rec->id;
                $mvc->pendingUpdateModifiedArr[$dKey] = array('id' => $rec->id, 'mvc' => $mvc, 'modifiedOn' => dt::now(), 'modifiedBy' => core_Users::getCurrent());

                $mvc->lockUntilShutdown($rec->id);
            }
        }
    }
    
    
    /**
     * Интерфейсен метод, който връща антетката на документите
     *
     * @param core_Master $mvc
     * @param NULL|array  $res
     * @param object      $rec
     * @param object      $row
     */
    public static function on_AfterGetLetterHead($mvc, &$res, $rec, $row)
    {
        $res = getTplFromFile('/doc/tpl/LetterHeadTpl.shtml');
        
        $headerRes = $mvc->getFieldForLetterHead($rec, $row);
        
        $hideArr = array();
        
        // Ако няма избрана версия, да се скрива антетката във външната част
        $hideArr = $mvc->getHideArrForLetterHead($rec, $row);
        
        $showHeadersArr = $mvc->removeHideArrForLetterHead($headerRes, $hideArr);
        
        $tableRows = $mvc->prepareHeaderLines($showHeadersArr);
        
        $res->replace($tableRows, 'TableRow');
        
        $res->placeObject($row);
        
        return $res;
    }
    
    
    /**
     * Кои полета да са скрити във вътрешното показване
     *
     * @param core_Master $mvc
     * @param NULL|array  $res
     * @param object      $rec
     * @param object      $row
     */
    public static function on_AfterGetHideArrForLetterHead($mvc, &$res, $rec, $row)
    {
        $res = arr::make($res);
        
        // Ако няма избрана версия, да не се показва във вътрешната част
        if (!($row->FirstSelectedVersion ?? null)) {
            $res['internal']['versionAndDate'] = true;
            $res['internal']['date'] = true;
            $res['internal']['version'] = true;
        }
        
        // Ако има само една версия или няма версии, да не се показват версиите във външната част
        if (!isset($row->FirstSelectedVersion) || !isset($row->LastVersion) || $row->LastVersion == '0.1') {
            $res['external']['versionAndDate'] = true;
            $res['external']['date'] = true;
            $res['external']['version'] = true;
        }
        
        $res['internal']['ident'] = true;
        $res['internal']['createdBy'] = true;
        $res['internal']['createdOn'] = true;
        
        $res['external']['_lastFrom'] = true;
    }
    
    
    /**
     * Добавя допълнителни полетата в антетката
     *
     * @param core_Master $mvc
     * @param NULL|array  $res
     * @param object      $rec
     * @param object      $row
     */
    public static function on_AfterGetFieldForLetterHead($mvc, &$resArr, $rec, $row)
    {
        if ($mvc->showLetterHead ?? null) {
            $resArr = arr::make($resArr);
            $title = ($mvc->singleTitle ?? null) ? $mvc->singleTitle : ($mvc->title ?? '');
            $title = tr($title);
            $resArr['ident'] = array('name' => tr($title), 'val' => '[#ident#]');
            
            // Полета, които ще се показват
            $resArr += change_Plugin::getDateAndVersionRow();
            
            $resArr['createdBy'] = array('name' => tr('Автор'), 'val' => '[#createdBy#]');
            $resArr['createdOn'] = array('name' => tr('Дата'), 'val' => '[#createdOn#]');
        }
        
        // Ако е зададено да се показва действията в документа
        if ($mvc->showLogTimeInHead ?? null) {
            $showArr = arr::make($mvc->showLogTimeInHead ?? null);
            if ($showArr) {
                $keyArr = array();
                foreach ($showArr as $str => $limit) {
                    $keyArr += log_Data::getObjectRecs($mvc, $rec->id, null, $str, $limit);
                }
                
                if (!empty($keyArr)) {
                    $rowArr = log_Data::getRows($keyArr, array('actTime', 'userId'));
                    $lastFromStr = '';
                    foreach ($rowArr as $row) {
                        $lastFromStr .= $lastFromStr ? '<br>' : '';
                        $lastFromStr .= tr('от') . ' ' . $row->userId . ' ' . tr('на') . ' ' . $row->actTime;
                    }
                    
                    if ($lastFromStr) {
                        $resArr['_lastFrom'] = array('name' => tr('Последни промени'), 'val' => $lastFromStr);
                    }
                }
            }
        }
    }
    
    
    /**
     * Премахва от масива стойностите, които трябва да се скрият в зависимост от режима
     *
     * @param core_Master  $mvc
     * @param NULL|core_ET $res
     * @param array        $headerArr - двумерен масив с ключ името на полето
     *                                и стойност 'name' - име на полето и 'val' - стойност
     * @param array        $hideArr   - кои полета да се скриват
     *                                Отговаря на ключа на $headerArr
     */
    public static function on_AfterRemoveHideArrForLetterHead($mvc, &$res, $headerArr, $hideArr = array())
    {
        if (!$headerArr) {
            
            return ;
        }
        
        // Когато режима не се показва за външно сервиране, не се принтира и не се генерира PDF
        $isInternal = (bool) !Mode::is('text', 'xhtml') && !Mode::is('printing') && !Mode::is('pdf');
        
        if (!isset($res)) {
            $res = array();
        }
        
        // Добавяме полетата, които ще се показват в съответния режим
        foreach ((array) $headerArr as $key => $value) {
            if ($isInternal && (($hideArr['internal'][$key] ?? null) || ($hideArr['internal']['*'] ?? null))) {
                continue;
            }

            if (!$isInternal && (($hideArr['external'][$key] ?? null) || ($hideArr['external']['*'] ?? null))) {
                continue;
            }
            
            $res[$key] = $value;
        }
    }
    
    
    /**
     * Получава масив със стойности, които да ги показва в таблица.
     * В зависимост от режима, определя как да са подредени и връща редовете и колоните на таблицата
     *
     * @param core_Master  $mvc
     * @param NULL|core_ET $res
     * @param array        $headerArr - двумерен масив с ключ името на полето
     *                                и стойност 'name' - име на полето и 'val' - стойност
     */
    public static function on_AfterPrepareHeaderLines($mvc, &$res, $headerArr)
    {
        if (!$headerArr) {
            
            return ;
        }
        
        $secondRowArr = array();
        $isNarrow = Mode::is('screenMode', 'narrow') && !Mode::is('printing');
        
        if ($isNarrow) {
            $res = new ET('');
        } else {
            $limitForSecondRow = ($mvc->headerLinesLimit ?? null) ? $mvc->headerLinesLimit : 5;
            $haveSecondRow = false;
            
            // Ако бройката е под ограничението, няма да има втори ред
            $noSecondRow = false;
            
            $headerArrCnt = countR($headerArr);
            
            if ($headerArrCnt < $limitForSecondRow) {
                $noSecondRow = true;
            } else {
                // Ако не е зададено твърдо броя на колоните в първия ред
                if (!isset($mvc->headerLinesLimit)) {
                    $limitForSecondRow = max(array(ceil($headerArrCnt / 2), $limitForSecondRow));
                }
            }
            
            // Определяме, кои полета ще са на втори ред или дали ще има такива
            $cnt = 0;
            foreach ($headerArr as $key => &$hArr) {
                if ($noSecondRow) {
                    unset($hArr['row']);
                    continue;
                }
                
                if (($hArr['row'] ?? null) != 2) {
                    // Ако не е зададено да е втори ред - добавяме, ако сме надвишили лимита
                    $cnt++;
                    if ($cnt <= $limitForSecondRow) {
                        continue;
                    }
                    
                    $hArr['row'] = 2;
                }
                
                $haveSecondRow = true;
                
                if ($hArr['row'] == 2) {
                    $secondRowArr[$key] = $hArr;
                }
            }
            
            // Ако имаме само един кандидат за втория ред, да не се показва сам
            if ((countR($secondRowArr) == 1)) {
                $key = key($secondRowArr);
                unset($headerArr[$key]['row']);
                $haveSecondRow = false;
            }
            
            $first = '_FIRST_TR';
            $second = '_SECOND_TR';
            $res = new ET("<tr>[#{$first}#]</tr><tr>[#{$second}#]</tr>");
            
            if ($haveSecondRow) {
                $firstSecondRow = '_FIRST_TR_SECOND_ROW';
                $secondSecondRow = '_SECOND_TR_SECOND_ROW';
                
                $res->append(new ET("<tr>[#{$firstSecondRow}#]</tr><tr>[#{$secondSecondRow}#]</tr>"));
            }
        }
        
        $haveVal = false;
        
        $collspan = 0;
        $firstRowCnt = 0;
        $secondRowCnt = countR($secondRowArr);
        
        if (!$isNarrow && $haveSecondRow) {
            $firstRowCnt = $headerArrCnt - $secondRowCnt;
            $collspan = $firstRowCnt - $secondRowCnt;
        }
        
        $row1Cnt = 0;
        $row2Cnt = 0;
        $i = 0;
        $addedColspan = false;
        foreach ((array) $headerArr as $key => $value) {
            $colspanPlace = '_colspan_' . $i++;
            
            $haveVal = true;
            
            $colon = $isNarrow ? ':' : '';
            
            $val = new ET("<td class='antetkaCell' [#{$colspanPlace}#]><b>{$value['val']}</b></td>");
            
            if ($isNarrow) {
                $name = new ET("<td class='aright nowrap' style='width: 1%;'>{$value['name']}{$colon}</td>");
                $res->append('<tr>');
                $res->append($name);
                $res->append($val);
                $res->append('</tr>');
            } else {
                $name = new ET("<td class='aleft' style='border-bottom: 1px solid #ddd; [#_styleTop_#]' [#{$colspanPlace}#]>{$value['name']}{$colon}</td>");
                
                if (!$addedColspan) {
                    if ($value['row'] ?? null) {
                        $row2Cnt++;
                    } else {
                        $row1Cnt++;
                    }
                }
                
                $collspanStr = '';
                
                if ($collspan > 0) {
                    // Последният елемент на втората таблица ще има
                    if (($row2Cnt == $secondRowCnt) && (!$addedColspan)) {
                        $collspanStr = 'colspan=' . ($collspan + 1);
                        $addedColspan = true;
                    }
                } elseif ($collspan < 0) {
                    // Последния елемент на първата таблица ще има
                    if (($row1Cnt == $firstRowCnt) && (!$addedColspan)) {
                        $collspanStr = 'colspan=' . (($collspan * -1) + 1);
                        $addedColspan = true;
                    }
                }
                
                $name->replace($collspanStr, $colspanPlace);
                $val->replace($collspanStr, $colspanPlace);
                
                if ($haveSecondRow && ($value['row'] ?? null) == 2) {
                    $name->replace('border-top: 5px solid #ddd;', '_styleTop_');
                    $res->append($name, $firstSecondRow);
                    $res->append($val, $secondSecondRow);
                } else {
                    $res->append($name, $first);
                    $res->append($val, $second);
                }
            }
        }
        
        if (!$haveVal) {
            $res = null;
        }
    }
    
    
    /**
     * Намираме потребители, които да се нотифицират допълнително за документа
     * Извън споделени/абонирани в нишката
     *
     * @param core_Manager $mvc
     * @param NULL|array   $res
     * @param stdClass     $rec
     */
    public function on_AfterGetUsersArrForNotifyInDoc($mvc, &$res, $rec)
    {
        $res = arr::make($res);
    }
    
    
    /**
     * Поддържа точна информацията за записите в детайла
     *
     * @param core_Manager $mvc
     * @param int          $id
     * @param core_Manager $detailMvc
     */
    public static function on_AfterUpdateDetail(core_Master $mvc, $id, core_Manager $detailMvc)
    {
        // Обновява modified полетата
        $num = is_numeric($id) ? $id : $id->id;
        
        // Ако не е мутнато докосването, да се изпълни
        if(Mode::get("touchRec{$num}") !== false){
            $mvc->touchRec($id);
        }
    }
    
    
    /**
     * Проверява дали може да се променя записа в зависимост от състоянието на документа
     *
     * @param core_Manager $mvc
     * @param bool         $res
     * @param object       $rec
     *
     * @see change_Plugin
     */
    public static function on_AfterCanChangeRec($mvc, &$res, $rec)
    {
        // Чернова и затворени документи не могат да се променят
        if (!$mvc->haveRightFor('single', $rec->id)) {
            $res = false;
        }
    }
    
    
    /**
     *
     *
     * @param core_Master $mvc
     * @param array       $res
     */
    public static function on_AfterGetExportFormats($mvc, &$res)
    {
        $res = arr::make($res);
        
        $res['pdf'] = 'PDF формат';
        $res['html'] = 'HTML формат';
    }
    
    
    /**
     * Връща хеш стойността за документа
     * Дефолтна реализация на интерфейсен метод
     *
     * @see doc_DocumentIntf
     *
     * @param core_Master $mvc
     * @param NULL|string $res
     * @param int         $id
     */
    public function on_AfterGetDocContentHash($mvc, &$res, $id)
    {
        static $hashArr = array();
        
        if (!$id) {
            
            return ;
        }
        
        if (!isset($hashArr[$id])) {
            $rec = $mvc->fetchRec($id);
            
            $hashArr[$id] = md5(($res ?? '') . '|' . ($rec->title ?? '') . '|' . ($rec->subject ?? '') . '|' . ($rec->body ?? '') . '|' . ($rec->textPart ?? ''));
        }
        
        $res = $hashArr[$id];
    }
    
    
    /**
     * Преди рендиране на сингъла
     */
    public static function on_BeforeRenderSingleLayout($mvc, &$tpl, &$data)
    {
        // Запазваме точната дата в заглавието, с цветовата скала на smartTime.
        $rejected = $data->rec->state == 'rejected';
        if ($rejected || ($data->rec->state == 'active' && isset($data->rec->activatedBy))) {
            $userId = $rejected ? $data->rec->modifiedBy : $data->rec->activatedBy;
            $date = $rejected ? $data->rec->modifiedOn : ($data->rec->activatedOn ?? null);
            $values = array('user' => crm_Profiles::createLink($userId));
            if ($date) {
                $nTpl = new ET(tr('|* |от|* [#user#] |на|* [#date#]'));
                $values['date'] = ht::createElement('span', array(
                    'class' => 'timeSpan',
                    'style' => '--ui-document-time:#' . dt::getColorByTime($date),
                ), dt::mysql2verbal($date));
            } else {
                $nTpl = new ET(tr('|* |от|* [#user#]'));
            }

            $data->row->HEADER_STATE = ($data->row->HEADER_STATE ?? '') . $nTpl->placeArray($values);
        }
        
        // При генерирането за външно показване, махаме състоянието, защото е вътрешна информация
        if (Mode::is('printing') || Mode::is('text', 'xhtml') || Mode::is('pdf')) {
            if ($data->rec->state == 'draft') {
                $data->row->ExtState = $data->row->state;

                // Отпечатаната чернова не бива да се бърка с валиден документ
                if (Mode::is('printing')) {
                    $data->row->ExtState = ht::createElement('b', array('style' => 'font-size:1.2em;'), mb_strtoupper(tr('Чернова')));
                }
            }
            
            // Оставяме състоянието да се показва само ако не е оттеглено
            if ($data->rec->state != 'rejected') {
                unset($data->row->state);
            }
        }
    }
    
    
    /** Във v2 запазваме плейсхолдъра за състоянието без скобите от стандартния блок. */
    public static function on_AfterRenderSingleLayout($mvc, &$tpl, $data)
    {
        if ($tpl instanceof core_ET && !empty($data->row->HEADER_STATE) && core_page_Wrapper::isInternalV2()
            && $tpl->getMarkerPos('HEADER_STATE')) {
            $tpl->getBlock('HEADER_STATE');
        }
    }


    /**
     * Връща дали документа е видим за партньори
     *
     * @param core_Mvc     $mvc
     * @param NULL|string  $res
     * @param int|stdClass $rec
     */
    public static function on_AfterIsVisibleForPartners($mvc, &$res, $rec)
    {
        $rec = $mvc->fetchRec($rec);
        if (!isset($res)) {
            if ($mvc->visibleForPartners ?? null) {
                if (($rec->visibleForPartners ?? null) != 'no') {
                    $res = true;
                }
            }
        }
    }


    /**
     * Изпълнява се преди контиране на документа
     */
    protected static function on_BeforeConto(core_Mvc $mvc, &$res, $id)
    {
        $rec = $mvc->fetchRec($id);
        if (!doc_Files::checkBlanks($mvc, $rec)) {
            return false;
        }
        $notMatchArr = cat_products_Packagings::checkRemoteQuantity($mvc, $rec);

        if (!empty($notMatchArr)) {
            cat_products_Packagings::showNotMatchErr($notMatchArr);

            return false;
        }
    }


    /**
     * Функция, която се извиква преди активирането на документа
     *
     * @param cal_Tasks $mvc
     * @param stdClass  $rec
     */
    public static function on_BeforeActivation($mvc, $rec)
    {
        $rec = $mvc->fetchRec($rec);
        if (!doc_Files::checkBlanks($mvc, $rec)) {
            return false;
        }
        $notMatchArr = cat_products_Packagings::checkRemoteQuantity($mvc, $rec);

        if (!empty($notMatchArr)) {
            cat_products_Packagings::showNotMatchErr($notMatchArr);

            return false;
        }
    }

    
    /**
     * Метод по подразбиране на детайлите за клониране
     */
    public static function on_AfterGetDetailsToClone($mvc, &$res, $rec)
    {
        // Добавяме артикулите към детайлите за клониране
        $res = arr::make($mvc->cloneDetails ?? null, true);
    }
    
    
    /**
     * Функция, която се извиква след активирането на документа
     */
    public static function on_AfterActivation($mvc, &$rec)
    {
        $rec = $mvc->fetchRec($rec);
        
        if (empty($rec->activatedOn)) {
            $rec->activatedOn = dt::now();
            $rec->activatedBy = core_Users::getCurrent();
            
            $mvc->save_($rec, 'activatedOn,activatedBy');
        }

        // Обновяваме първия документ в продуктите
        cat_products_Packagings::updateFirstDocument($mvc, $rec);

        // Активирането от одобряващ приключва чакащото одобрение
        if (cls::haveInterface('doc_ApprovalIntf', $mvc)) {
            doc_ApprovalRequests::approveOnActivation($rec->containerId ?? null);
        }

        // Проверка дали има разлика в опаковките
        $notMatchArr = cat_products_Packagings::checkQuantity($mvc, $rec);
        foreach ($notMatchArr as $pId => $qnt) {
            $msg = "|Количеството в опаковката на артикула|* " . cat_Products::getLinkToSingle($pId, 'name') . " |е променено на|* {$qnt}";

            status_Messages::newStatus($msg, 'warning');

            $mvc->logWarning($msg, $rec->id);
        }
    }
    
    
    /**
     * Метод по подразбиране, за връщане на състоянието на документа в зависимот от класа/записа
     *
     * @param core_Master $mvc
     * @param NULL|string $res
     * @param NULL|int    $id
     * @param NULL|bool   $hStatus
     *
     * @see doc_HiddenContainers
     */
    public function on_AfterGetDocHiddenStatus($mvc, &$res, $id, $hStatus)
    {
    }
    
    
    /**
     * Показва допълнителни действие в doclog история
     *
     * @param core_Master $mvc
     * @param string|null $html
     * @param int         $containerId
     * @param int         $threadId
     */
    public static function on_RenderOtherSummary($mvc, &$html, $containerId, $threadId)
    {
        $html = ($html ?? '') . doc_ExpensesSummary::getSummary($containerId);
    }
    
    
    /**
     * Връща дефолтен коментар при връзка на документи
     * 
     * @param core_Master $mvc
     * @param null|string $res
     * @param integer $id
     * @param string $id
     */
    public static function on_AfterGetDefaultLinkedComment($mvc, &$res, $id, $comment)
    {
        if (isset($res)) {
            
            return ;
        }
        
        $comment = trim($comment ?? '');
        
        if (!$comment) {
            $rec = $mvc->fetchRec($id);
            $docRow = $mvc->getDocumentRow($id);
            $res = '(#' . $mvc->getHandle($id) . ') ' . $docRow->title;
        } else {
            $res = $comment;
        }
    }


    /**
     * Метод по подразбиране може ли документа да се добавя като свързан документ към оридижина си
     */
    public static function on_AfterCanAddDocumentToOriginAsLink($mvc, &$res, $rec)
    {
        if(!$res){
           $res = $mvc->addLinkedDocumentToOriginId ?? null;
        }
    }


    /**
     * Метод по подразбиране за коментара с който да се добави свързания документ към оридижина си
     */
    public static function on_AfterGetLinkedDocCommentToOrigin($mvc, &$res, $rec)
    {

    }


    /**
     * След извличане дали моята фирма в документа е регистрирана по ДДС
     *
     * @param $mvc
     * @param $res
     * @param $rec
     * @return void
     */
    public static function on_AfterIsOwnCompanyVatRegistered($mvc, &$res, $rec)
    {
        if(!isset($res)){
            $res = crm_Companies::isOwnCompanyVatRegistered();
        }
    }


    /**
     * Метод по подразбиране връщащ създателя на документа
     *
     * @param mixed $mvc
     * @param mixed $res
     * @param stdClass$rec
     * @return void
     * @throws core_exception_Break
     */
    public static function on_AfterGetCreatedBy($mvc, &$res, &$rec)
    {

    }
}
