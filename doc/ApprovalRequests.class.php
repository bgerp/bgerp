<?php


/**
 * Заявки за одобрение на документи
 *
 * Документ, чието активиране изисква одобрение по doc_ApprovalRules, става "Заявка"
 * и тук се пази кой трябва да го одобри
 *
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class doc_ApprovalRequests extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Заявки за одобрение';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Заявка за одобрение';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_SystemWrapper, plg_Sorting';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin';


    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'no_one';


    /**
     * Кой има право да променя?
     */
    public $canEdit = 'no_one';


    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'no_one';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'containerId=Документ,value,note,approvers,state,createdOn=Изпратен->На,createdBy=Изпратен->От,decidedOn=Решение->На,decidedBy=Решение->От,reason';


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('containerId', 'key(mvc=doc_Containers)', 'caption=Документ,input=none');
        $this->FLD('docClassId', 'class(interface=doc_ApprovalIntf)', 'caption=Вид документ,input=none');
        $this->FLD('docId', 'int', 'caption=Документ ид,input=none');
        $this->FLD('ruleId', 'key(mvc=doc_ApprovalRules)', 'caption=Правило,input=none');
        $this->FLD('approvers', 'userList', 'caption=Одобряващи,input=none');
        $this->FLD('value', 'double(smartRound)', 'caption=Стойност,input=none');
        $this->FLD('state', 'enum(waiting=Чака,approved=Одобрена,rejected=Отказана,canceled=Анулирана)', 'caption=Състояние,input=none');
        $this->FLD('decidedOn', 'datetime(format=smartTime)', 'caption=Решение на,input=none');
        $this->FLD('decidedBy', 'user', 'caption=Решение от,input=none');
        $this->FLD('note', 'varchar', 'caption=При одобрение,input=none');
        $this->FLD('reason', 'text(rows=2)', 'caption=Причина');

        $this->setDbIndex('containerId,state');
    }


    /**
     * Чакащата заявка за одобрение на документа
     *
     * @param int $containerId
     *
     * @return stdClass|false
     */
    public static function getWaiting($containerId)
    {
        if (empty($containerId)) {

            return false;
        }

        return self::fetch(array("#containerId = [#1#] AND #state = 'waiting'", $containerId));
    }


    /**
     * Последната заявка за одобрение на документа
     *
     * @param int $containerId - контейнер на документа
     *
     * @return stdClass|false
     */
    public static function getLast($containerId)
    {
        $query = self::getQuery();
        $query->where(array("#containerId = [#1#]", $containerId));
        $query->orderBy('id', 'DESC');
        $query->limit(1);

        return $query->fetch();
    }


    /**
     * Заявките към одобряващия - първо чакащите, после най-новите
     *
     * @param int $userId
     *
     * @return core_Query
     */
    public static function getApproverQuery($userId)
    {
        $query = self::getQuery();
        $query->likeKeylist('approvers', '|' . (int) $userId . '|');
        $query->XPR('isNotWaiting', 'int', "IF(#state = 'waiting', 0, 1)");
        $query->orderBy('isNotWaiting', 'ASC');
        $query->orderBy('createdOn', 'DESC');

        return $query;
    }


    /**
     * Подготвя заявките към одобряващия за таба в профила му
     *
     * @param int $userId
     * @param int $perPage
     *
     * @return stdClass $data
     */
    public static function prepareForApprover($userId, $perPage = 10)
    {
        $me = cls::get(get_called_class());
        $me->listItemsPerPage = $perPage;

        $data = new stdClass();
        $data->query = self::getApproverQuery($userId);
        $data->listFields = arr::make($me->listFields, true);
        // В профила мястото е малко - без дългите текстове
        unset($data->listFields['approvers'], $data->listFields['note'], $data->listFields['reason']);
        foreach ($data->listFields as $name => $caption) {
            if ($caption == $name && isset($me->fields[$name])) {
                $data->listFields[$name] = $me->fields[$name]->caption;
            }
        }

        $me->prepareListPager_($data);
        $me->prepareListRecs_($data);
        $me->prepareListRows_($data);

        return $data;
    }


    /**
     * Рендира заявките към одобряващия
     *
     * @param stdClass $data - от prepareForApprover()
     *
     * @return core_ET $tpl
     */
    public static function renderForApprover($data)
    {
        $me = cls::get(get_called_class());
        $table = cls::get('core_TableView', array('mvc' => $me));
        $tpl = $table->get($data->rows, $data->listFields);
        if (!empty($data->pager)) {
            $tpl->append($data->pager->getHtml());
        }

        return $tpl;
    }


    /**
     * Състоянието на одобрението, ако документът чака одобрение или е отказан
     *
     * @param stdClass $rec - запис на документа
     *
     * @return string|null - waiting, rejected или null
     */
    public static function getApprovalState($rec)
    {
        $state = $rec->state ?? null;
        $isRejected = ($state == 'draft' && ($rec->brState ?? null) == 'pending');
        if (($state != 'pending' && !$isRejected) || empty($rec->containerId)) {

            return null;
        }

        $reqRec = self::getLast($rec->containerId);
        if ($reqRec && $state == 'pending' && $reqRec->state == 'waiting') {

            return 'waiting';
        }
        if ($reqRec && $isRejected && $reqRec->state == 'rejected') {

            return 'rejected';
        }

        return null;
    }


    /**
     * Добавя към състоянието бележка за AI за чакащото или отказаното одобрение
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec - запис на документа
     * @param stdClass $row - вербален запис на документа
     */
    public static function addStateHint($mvc, $rec, &$row)
    {
        $state = $rec->state ?? null;
        // Отказът връща документа в чернова с предишно състояние "Заявка"
        $isRejected = ($state == 'draft' && ($rec->brState ?? null) == 'pending');

        // На екрана това се вижда от статусите на документа, които не влизат в експорта за AI
        if (!Mode::is('renderForLlm') || !isset($row->state) || ($state != 'pending' && !$isRejected) || empty($rec->containerId)) {

            return;
        }

        $reqRec = self::getLast($rec->containerId);
        if (!$reqRec) {

            return;
        }

        if ($state == 'pending' && $reqRec->state == 'waiting') {
            $aiHint = 'Awaiting approval by: ' . self::getApproversNames($reqRec->approvers);
            if ($note = cls::getInterface('doc_ApprovalIntf', $mvc)->getApprovalNote($rec)) {
                $aiHint .= "; on approval: {$note}";
            }
            $row->state = ht::createHint($row->state, $aiHint, 'notice', true, array('aiHint' => $aiHint));
        } elseif ($isRejected && $reqRec->state == 'rejected') {
            $aiHint = 'Approval rejected by ' . core_Users::getNick($reqRec->decidedBy) . ': ' . ($reqRec->reason ?? '');
            $row->state = ht::createHint($row->state, $aiHint, 'warning', true, array('aiHint' => $aiHint));
        }
    }


    /**
     * Проверка преди активиране дали документът трябва да мине през одобрение
     *
     * Вика се, след като документът е минал обичайните проверки. Ако трябва одобрение,
     * документът става "Заявка" и се изпраща на одобряващите
     *
     * @param core_Mvc      $mvc        - мениджър на документа
     * @param stdClass      $rec        - записът, който ще се активира
     * @param bool          $save       - false при активиране от формата: заявката се изпраща след записа ѝ
     * @param callable|null $beforeSend - проверки преди изпращането за одобрение; false спира и изпращането, и активирането
     *
     * @return bool - true ако активирането може да продължи
     */
    public static function checkOnActivation($mvc, $rec, $save = true, $beforeSend = null)
    {
        if (!cls::haveInterface('doc_ApprovalIntf', $mvc) || empty($rec->id)) {

            return true;
        }

        // Документи, които още не поддържат правила, не се проверяват
        if (cls::getInterface('doc_ApprovalIntf', $mvc)->getApprovalMeasure() === null) {

            return true;
        }

        $fRec = $mvc->fetch($rec->id, 'containerId,folderId', false);
        if (Mode::get('docApprovalGranted') == $fRec->containerId) {

            return true;
        }

        // Ако вече чака одобрение, одобряващият минава през "Одобряване" (от формата се преизчислява)
        if ($save === true && ($waitingRec = self::getWaiting($fRec->containerId))) {
            if (self::haveRightFor('approve', $waitingRec)) {
                redirect(array(get_called_class(), 'approve', $waitingRec->id, 'ret_url' => array($mvc, 'single', $rec->id)));
            }
            core_Statuses::newStatus('|Документът вече чака одобрение от|*: ' . self::getApproversNames($waitingRec->approvers), 'warning');

            return false;
        }

        $rules = doc_ApprovalRules::getRules($mvc->getClassId(), $rec->folderId ?? $fRec->folderId);
        if (!countR($rules)) {

            return true;
        }

        $value = cls::getInterface('doc_ApprovalIntf', $mvc)->getApprovalValue($rec);
        if ($value === null) {

            return true;
        }

        $ruleRec = doc_ApprovalRules::selectRule($rules, $value);
        if (!$ruleRec) {

            return true;
        }

        // Закритите след създаването на правилото потребители не могат да одобряват
        $ruleRec = clone $ruleRec;
        $ruleRec->approvers = self::getActiveApprovers($ruleRec->approvers);
        if (empty($ruleRec->approvers)) {
            core_Statuses::newStatus('Няма активни одобряващи в правилото за одобрение - обърнете се към администратора|*!', 'error');
            $rec->state = $mvc->fetchField($rec->id, 'state', false);

            return false;
        }

        // Одобряващият си активира сам, но неуспешна проверка преди активиране го спира
        if (keylist::isIn(core_Users::getCurrent(), $ruleRec->approvers)) {
            $rec->_approvalRuleApplied = true;

            return true;
        }

        if (is_callable($beforeSend) && call_user_func($beforeSend) === false) {
            $rec->state = $mvc->fetchField($rec->id, 'state', false);

            return false;
        }

        $rec->state = 'pending';
        $rec->_approvalToSend = array('ruleRec' => $ruleRec, 'value' => $value);
        if ($save === true) {
            $mvc->save($rec, 'state,modifiedOn,modifiedBy');
        }

        return false;
    }


    /**
     * Само активните потребители от одобряващите
     *
     * @param string $approvers - keylist с одобряващите
     *
     * @return string|null - keylist с активните
     */
    private static function getActiveApprovers($approvers)
    {
        $ids = keylist::toArray($approvers);
        if (!countR($ids)) {

            return null;
        }

        $query = core_Users::getQuery();
        $query->in('id', $ids);
        $query->where("#state = 'active'");
        $query->show('id');
        $active = arr::extractValuesFromArray($query->fetchAll(), 'id');

        return countR($active) ? keylist::fromArray($active) : null;
    }


    /**
     * Изпраща записания документ за одобрение (след запис с _approvalToSend)
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return void
     */
    public static function sendForApproval($mvc, $rec)
    {
        $ruleRec = $rec->_approvalToSend['ruleRec'];
        $value = $rec->_approvalToSend['value'];
        unset($rec->_approvalToSend);

        $fRec = $mvc->fetch($rec->id, 'containerId,threadId', false);
        self::cancelWaiting($fRec->containerId);

        // Поисканото при одобрение се пази на български, както е въведено
        core_Lg::push('bg');
        try {
            $note = cls::getInterface('doc_ApprovalIntf', $mvc)->getApprovalNote($rec->id);
        } finally {
            core_Lg::pop();
        }

        $reqRec = (object) array('containerId' => $fRec->containerId,
            'docClassId' => $mvc->getClassId(),
            'docId' => $rec->id,
            'ruleId' => $ruleRec->id,
            'approvers' => $ruleRec->approvers,
            'value' => ($value === false) ? null : $value,
            'note' => $note,
            'state' => 'waiting');
        self::save($reqRec);

        // Споделяне, за да могат да го видят и без достъп до папката
        doc_ThreadUsers::addShared($fRec->threadId, $fRec->containerId, $ruleRec->approvers);

        $message = type_Nick::normalize(core_Users::getCurrent('nick')) . ' |изпрати за одобрение|* ' . self::getNotificationDocTitle($mvc, $rec->id);
        foreach (keylist::toArray($ruleRec->approvers) as $userId) {
            bgerp_Notifications::add($message, self::getNotificationUrl($reqRec), $userId, $ruleRec->notificationPriority ?? 'normal');
        }

        $statusText = 'Очаква одобрение от: ' . self::getApproversNames($ruleRec->approvers);
        if (!empty($note)) {
            $statusText .= "\nПри одобрение: {$note}";
        }
        self::addDocStatus($reqRec, 'message', $statusText);

        $mvc->logWrite('Изпращане за одобрение', $rec->id);
        core_Statuses::newStatus('|Документът е изпратен за одобрение на|*: ' . self::getApproversNames($ruleRec->approvers), 'warning');
    }


    /**
     * При активиране на документа чакащата заявка се приема за одобрена
     *
     * @param int $containerId
     *
     * @return void
     */
    public static function approveOnActivation($containerId)
    {
        if ($reqRec = self::getWaiting($containerId)) {
            self::decide($reqRec, 'approved');
            self::notifyCreator($reqRec, '|одобри|*');
            cls::get($reqRec->docClassId)->logWrite('Одобряване', $reqRec->docId);
        }
    }


    /**
     * Анулира чакащата заявка (при редакция или оттегляне на документа)
     *
     * @param int $containerId
     *
     * @return void
     */
    public static function cancelWaiting($containerId)
    {
        if ($reqRec = self::getWaiting($containerId)) {
            self::decide($reqRec, 'canceled');
        }
    }


    /**
     * Записва решението по заявката и чисти известията на одобряващите
     */
    private static function decide($reqRec, $state, $reason = null)
    {
        $reqRec->state = $state;
        $reqRec->decidedOn = dt::now();
        $reqRec->decidedBy = core_Users::getCurrent();
        $reqRec->reason = $reason;
        self::save($reqRec, 'state,decidedOn,decidedBy,reason');

        bgerp_Notifications::clear(self::getNotificationUrl($reqRec), '*');

        $nick = type_Nick::normalize(core_Users::getCurrent('nick'));
        if ($state == 'approved') {
            self::addDocStatus($reqRec, 'message', "Одобрено от {$nick}");
        } elseif ($state == 'rejected') {
            self::addDocStatus($reqRec, 'warning', "Отказано одобрение от {$nick}: {$reason}");
        } else {
            self::addDocStatus($reqRec);
        }
    }


    /**
     * Затваря статусите на документа от предишните стъпки на одобрението и добавя новия
     *
     * Статусите са от пакета docstatus - без него нищо не се прави
     *
     * @param stdClass    $reqRec   - заявката
     * @param string|null $severity - message, warning или error; null само затваря старите
     * @param string|null $text     - текст на статуса (на български, както се пази)
     */
    private static function addDocStatus($reqRec, $severity = null, $text = null)
    {
        if (!core_Packs::isInstalled('docstatus')) {

            return;
        }

        try {
            $query = docstatus_Notes::getQuery();
            $query->where(array("#containerId = [#1#] AND #sourceClass = [#2#] AND #state = 'active'", $reqRec->containerId, self::getClassId()));
            while ($sRec = $query->fetch()) {
                docstatus_Notes::close($sRec->id);
            }

            if (isset($severity)) {
                $text = str::limitLen(trim($text), docstatus_Notes::MAX_TEXT_LEN);
                docstatus_Notes::add($reqRec->containerId, $severity, $text, array('sourceClass' => get_called_class(), 'sourceId' => $reqRec->id));
            }
        } catch (core_exception_Expect $e) {
            reportException($e);
        }
    }


    /**
     * Адрес на известието към одобряващите
     */
    private static function getNotificationUrl($reqRec)
    {
        return array(cls::getClassName($reqRec->docClassId), 'single', $reqRec->docId, 'approval' => $reqRec->id);
    }


    /**
     * Имената на одобряващите
     */
    public static function getApproversNames($approvers)
    {
        $names = array();
        foreach (keylist::toArray($approvers) as $userId) {
            $names[] = core_Users::getNick($userId);
        }

        return implode(', ', $names);
    }


    /**
     * Известява изпратилия за решението
     *
     * @param stdClass $reqRec   - заявката
     * @param string   $msg      - действието
     * @param bool     $withNick - дали съобщението започва с ника на текущия потребител
     */
    private static function notifyCreator($reqRec, $msg, $withNick = true)
    {
        if (empty($reqRec->createdBy) || $reqRec->createdBy == core_Users::getCurrent()) {

            return;
        }

        $Doc = cls::get($reqRec->docClassId);
        $message = ($withNick ? type_Nick::normalize(core_Users::getCurrent('nick')) . ' ' : '') . $msg . ' ' . self::getNotificationDocTitle($Doc, $reqRec->docId);
        bgerp_Notifications::add($message, array($Doc, 'single', $reqRec->docId), $reqRec->createdBy, 'normal');
    }


    /**
     * Вид и заглавие на документа за известията, както при споделяне
     */
    private static function getNotificationDocTitle($Doc, $id)
    {
        Mode::push('getNotificationRecTitle', true);
        try {
            $title = $Doc->getDocumentRow($id)->recTitle ?? '';
        } finally {
            Mode::pop('getNotificationRecTitle');
        }
        $title = str::limitLen(trim($title), doc_Threads::maxLenTitle);
        $docTitle = mb_strtolower($Doc->singleTitle);

        return "|{$docTitle}|* \"{$title}\"";
    }


    /**
     * Одобрение: форма, в която одобряващият одобрява или отказва (с причина)
     */
    public function act_Approve()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = self::fetch($id));
        $this->requireRightFor('approve', $rec);

        $Doc = cls::get($rec->docClassId);
        $retUrl = array($Doc, 'single', $rec->docId);

        $form = cls::get('core_Form');
        $form->setAction(array($this, 'approve', $id));
        $form->title = '|Одобрение на|* ' . $Doc->getFormTitleLink($rec->docId);

        // Без него опресняването на формата защитава id-то в адреса втори път
        $form->FLD('id', 'int', 'input=hidden,silent');
        $form->setDefault('id', $id);
        $form->FLD('decision', 'enum(approve=Одобряване,reject=Отказ)', 'caption=Решение,maxRadio=2,refreshForm,silent');
        $form->FLD('reason', 'text(rows=2)', 'caption=Причина,mandatory');
        if ($note = cls::getInterface('doc_ApprovalIntf', $Doc)->getApprovalNote($rec->docId)) {
            $form->info = "<div class='richtext-info-no-image'>" . tr('При одобрение') . ': ' . core_Type::escape($note) . '</div>';
        }

        // Причината се иска само при отказ
        $form->input('decision', 'silent');
        if (($form->rec->decision ?? 'approve') != 'reject') {
            $form->setField('reason', 'input=none');
        }
        $form->input();

        if ($form->isSubmitted()) {
            if ($form->rec->decision == 'reject') {

                return $this->reject($rec, $Doc, $form->rec->reason);
            }

            return $this->approve($rec, $Doc);
        }

        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon = img/16/disk.png, title = Запис на решението');
        $form->toolbar->addBtn('Назад', $retUrl, 'ef_icon = img/16/arrow_left.png, title = Прекратяване на действията');
        $formHtml = $form->renderHtml();

        return $this->renderWrapping($formHtml);
    }


    /**
     * Одобряване: документът се активира от името на одобряващия
     */
    private function approve($rec, $Doc)
    {
        $id = $rec->id;
        $retUrl = array($Doc, 'single', $rec->docId);
        if (!core_Locks::obtain("docApproval_{$id}", 60, 0, 0)) {

            return new Redirect($retUrl, '|Заявката се обработва в момента|*!', 'warning');
        }

        Mode::push('docApprovalGranted', $rec->containerId);
        try {
            // Друг одобряващ може да е решил междувременно
            $rec = self::fetch($id, '*', false);
            $this->requireRightFor('approve', $rec);
            self::activateDocument($Doc, $Doc->fetch($rec->docId, '*', false));
        } finally {
            Mode::pop('docApprovalGranted');
            core_Locks::release("docApproval_{$id}");

            // Неуспешното активиране се връща към изпратилия
            if ($Doc->fetchField($rec->docId, 'state', false) == 'pending') {
                self::notifyCreator($rec, '|Неуспешно активиране след одобрение на|*', false);
            }
        }

        // При успешно активиране заявката вече е одобрена (approveOnActivation)
        if ($Doc->fetchField($rec->docId, 'state', false) == 'pending') {

            return new Redirect($retUrl, '|Документът не може да бъде активиран|*!', 'error');
        }

        return new Redirect($retUrl);
    }


    /**
     * Активира документа по начина, по който се активира от бутона му
     */
    private static function activateDocument($Doc, $docRec)
    {
        if (cls::haveInterface('acc_TransactionSourceIntf', $Doc)) {
            $lockKey = "conto_{$Doc->getClassId()}_{$docRec->id}";
            if (!core_Locks::obtain($lockKey, 60, 0, 0)) {
                core_Statuses::newStatus('Документът се контира в момента|*!', 'warning');

                return;
            }

            try {
                $Doc->conto($docRec->id);
            } finally {
                core_Locks::release($lockKey);
            }
        } elseif ($Doc->hasPlugin('planning_plg_StateManager')) {
            planning_plg_StateManager::changeState($Doc, $docRec, 'activate');
        } else {
            expect(false, 'Документът не може да се активира след одобрение');
        }
    }


    /**
     * Проверките преди активиране (BeforeActivation), без промяна на записа
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return bool
     */
    public static function canActivate($mvc, $rec)
    {
        $clone = clone $rec;

        return $mvc->invoke('BeforeActivation', array(&$clone)) !== false;
    }


    /**
     * Отказ: документът се връща в чернова с причина
     */
    private function reject($rec, $Doc, $reason)
    {
        $id = $rec->id;
        $retUrl = array($Doc, 'single', $rec->docId);
        if (!core_Locks::obtain("docApproval_{$id}", 60, 0, 0)) {

            return new Redirect($retUrl, '|Заявката се обработва в момента|*!', 'warning');
        }

        try {
            // Друг одобряващ може да е решил междувременно
            $rec = self::fetch($id, '*', false);
            $this->requireRightFor('approve', $rec);

            $docRec = $Doc->fetch($rec->docId, '*', false);
            if ($docRec->state == 'pending') {
                $docRec->state = 'draft';
                $docRec->brState = 'pending';
                $Doc->save($docRec, 'state,brState,modifiedOn,modifiedBy');

                // Контирането е отказано - изборът при него се нулира (напр. бързите действия на сделката)
                if (cls::haveInterface('acc_TransactionSourceIntf', $Doc)) {
                    $Doc->invoke('beforeContoRedirectError', array($docRec));
                }
            }

            self::decide($rec, 'rejected', $reason);
        } finally {
            core_Locks::release("docApproval_{$id}");
        }

        self::notifyCreator($rec, '|отказа|*');
        $Doc->logWrite('Отказ на одобрение', $rec->docId);

        return new Redirect($retUrl);
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'approve') {
            $userId = $userId ?? core_Users::getCurrent();
            if (!is_object($rec) || ($rec->state ?? null) != 'waiting' || !keylist::isIn($userId, $rec->approvers ?? '')) {
                $requiredRoles = 'no_one';
            } else {
                $requiredRoles = 'powerUser';
            }
        }
    }


    /**
     * Подготовка на филтъра
     */
    protected static function on_AfterPrepareListFilter($mvc, $data)
    {
        $data->listFilter->FNC('view', 'enum(forMe=За одобрение от мен,mine=Изпратени от мен,all=Всички)', 'caption=Изглед,input,silent');
        $data->listFilter->FNC('st', 'enum(waiting=Чакащи,all=Всички)', 'caption=Състояние,input,silent');
        $data->listFilter->showFields = 'view,st';
        $data->listFilter->view = 'horizontal';
        // По подразбиране е последно избраното от потребителя
        $cu = core_Users::getCurrent();
        $permanentKey = "docApprovalRequestsFilter{$cu}";
        $lastFilter = core_Permanent::get($permanentKey);
        $lastFilter = is_array($lastFilter) ? $lastFilter : array();
        $data->listFilter->setDefault('view', $lastFilter['view'] ?? 'forMe');
        $data->listFilter->setDefault('st', $lastFilter['st'] ?? 'waiting');
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->input(null, 'silent');
        $data->query->orderBy('createdOn', 'DESC');

        $filter = $data->listFilter->rec;
        if ($data->listFilter->isSubmitted()) {
            core_Permanent::set($permanentKey, array('view' => $filter->view ?? null, 'st' => $filter->st ?? null), 24 * 60 * 100);
        }
        $view = $filter->view ?? 'forMe';
        if ($view == 'all' && !haveRole('ceo,admin')) {
            $view = 'forMeOrMine';
        }

        switch ($view) {
            case 'forMe':
                $data->query->likeKeylist('approvers', $cu);
                break;
            case 'mine':
                $data->query->where("#createdBy = {$cu}");
                break;
            case 'forMeOrMine':
                $data->query->likeKeylist('approvers', $cu);
                $data->query->orWhere("#createdBy = {$cu}");
                break;
        }

        if (($filter->st ?? 'waiting') == 'waiting') {
            $data->query->where("#state = 'waiting'");
        }
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (cls::load($rec->docClassId, true)) {
            $Doc = cls::get($rec->docClassId);
            if ($Doc->fetch($rec->docId, 'id', false)) {
                $row->containerId = $Doc->getLink($rec->docId, 0);
            }

            if (isset($rec->value)) {
                $measure = cls::getInterface('doc_ApprovalIntf', $Doc)->getApprovalMeasure();
                if (is_object($measure)) {
                    $row->value = tr($measure->caption ?? '') . ': ' . $row->value . " <span class='quiet'>" . tr($measure->unit ?? '') . '</span>';
                }
            }

            // Какво е поискано да се изпълни при одобрението (за по-старите чакащи - от документа)
            if (empty($rec->note) && $rec->state == 'waiting') {
                $row->note = cls::getInterface('doc_ApprovalIntf', $Doc)->getApprovalNote($rec->docId);
            }
            if (!empty($row->note)) {
                $row->note = "<span class='small'>{$row->note}</span>";
            }
        }

        $row->state = "<span class='state-{$rec->state} document-handler'>{$row->state}</span>";
    }
}
