<?php


/** Explicit document subscriptions, independent of processing outcomes and document states. */
class ai_ScheduledTaskWatches extends core_Detail
{
    public $title = 'Следени документи';
    public $singleTitle = 'Следен документ';
    public $loadList = 'plg_Created, plg_Modified, plg_RowTools2, ai_Wrapper';
    public $masterKey = 'taskId';
    public $canList = 'admin';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';
    public $canUnwatch = 'admin,aiMaster';
    public $listFields = 'taskId,containerId,state,startedOn,expiresOn,modifiedOn,modifiedBy';
    public $listItemsPerPage = 20;


    public function description()
    {
        $this->FLD('taskId', 'key(mvc=ai_ScheduledTasks,select=title)', 'caption=Задача,input=hidden,silent');
        $this->FLD('containerId', 'int', 'caption=Документ,input=none');
        $this->FLD('state', 'enum(active=Следи се,closed=Спряно следене)', 'caption=Следене,input=none,notNull,value=active');
        $this->FLD('startedOn', 'datetime', 'caption=Следи се от,input=none');
        $this->FLD('expiresOn', 'datetime', 'caption=Следи се до,input=none');
        $this->FLD('baselineModifiedOn', 'datetime', 'caption=Последна промяна при включване,input=none,column=none,single=none');
        $this->setDbUnique('taskId,containerId');
        $this->setDbIndex('containerId');
        $this->setDbIndex('state,expiresOn');
        $this->setDbIndex('taskId,state,expiresOn');
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if (!$rec || $roles === 'no_one') return;
        $task = !empty($rec->taskId) ? ai_ScheduledTasks::fetch($rec->taskId, '*', false) : null;
        if (!$task || !ai_ScheduledTasks::canManage($task, $userId ?? core_Users::getCurrent())
            || ($action === 'unwatch' && ($rec->state ?? '') !== 'active')) $roles = 'no_one';
    }


    /** Idempotent, serialized membership changes. Never saves the document or its container. */
    public static function setWatching($taskId, $containerId, $watching, $expiresOn = null)
    {
        expect($lock = ai_ScheduledTasks::lock('schedules', 5), 'Разписанията се обновяват. Опитайте отново.');
        try {
            $task = ai_ScheduledTasks::fetch((int) $taskId, '*', false);
            $userId = core_Users::getCurrent();
            expect($task && ai_ScheduledTasks::canManage($task, $userId), 'Нямате достъп до задачата.');
            $rec = self::fetch(array('#taskId = [#1#] AND #containerId = [#2#]', (int) $taskId, (int) $containerId));
            if ($watching) {
                $now = dt::now();
                if ($expiresOn !== null) {
                    $date = is_string($expiresOn) ? DateTime::createFromFormat('!Y-m-d H:i:s', $expiresOn) : false;
                    expect($date && $date->format('Y-m-d H:i:s') === $expiresOn && $expiresOn > $now,
                        'Срокът за следене трябва да е бъдеща дата във формат ГГГГ-ММ-ДД ЧЧ:ММ:СС.');
                }
                expect(($task->scheduleType ?? 'once') !== 'once', 'Следенето изисква повтаряща се задача.');
                $container = doc_Containers::fetch((int) $containerId);
                expect($container && ai_DialogExtras::allowsContext(array('containerId' => (int) $containerId)), 'Недостъпен документ.');
                $doc = doc_Containers::getDocument((int) $containerId);
                expect($doc->haveRightFor('single', $userId) && $doc->haveRightFor('single', (int) $task->ownerId), 'Недостъпен документ.');
                if ($rec && ($rec->state ?? '') === 'active' && ($rec->expiresOn ?? '') > $now) {
                    if ($expiresOn !== null && $expiresOn !== $rec->expiresOn) {
                        $rec->expiresOn = $expiresOn;
                        self::save($rec, 'expiresOn');
                        self::logWrite('Променен срок за следене', $rec->id);
                    }

                    return $rec;
                }
                if (!$rec) $rec = (object) array('taskId' => (int) $taskId, 'containerId' => (int) $containerId);
                $rec->state = 'active';
                $rec->startedOn = $now;
                $rec->expiresOn = $expiresOn ?? dt::addMonths(12, $now);
                $rec->baselineModifiedOn = $container->modifiedOn ?? $rec->startedOn;
            } else {
                if (!$rec || ($rec->state ?? '') === 'closed') return $rec;
                $rec->state = 'closed';
            }
            self::save($rec);
            self::logWrite($watching ? 'Включено следене' : 'Спряно следене', $rec->id);

            return $rec;
        } finally {
            ai_ScheduledTasks::unlock($lock);
        }
    }


    /** Indexed join: no unbounded PHP list of watched container IDs. */
    public static function applyFilter($query, $task, $dateField = null)
    {
        if (($task->watchScope ?? 'all') !== 'watched') return;
        $query->EXT('watchTaskId', __CLASS__, 'externalName=taskId,remoteKey=containerId');
        $query->EXT('watchState', __CLASS__, 'externalName=state,remoteKey=containerId');
        $query->EXT('watchExpiresOn', __CLASS__, 'externalName=expiresOn,remoteKey=containerId');
        $query->where(array("#watchTaskId = [#1#] AND #watchState = 'active'", (int) ($task->id ?? 0)));
        $query->where(array("#watchExpiresOn > '[#1#]'", dt::now()));
        if ($dateField === 'modifiedOn') {
            $query->EXT('watchBaseline', __CLASS__, 'externalName=baselineModifiedOn,remoteKey=containerId');
            $query->where('#modifiedOn > #watchBaseline');
        } elseif ($dateField !== null) {
            expect(in_array($dateField, array('createdOn', 'activatedOn'), true));
            $query->EXT('watchStartedOn', __CLASS__, 'externalName=startedOn,remoteKey=containerId');
            $query->where('#' . $dateField . ' >= #watchStartedOn');
        }
    }


    /** Existing subscriptions receive one calendar year from their original start. */
    public static function backfillExpiry()
    {
        $query = self::getQuery();
        $query->where('#expiresOn IS NULL');
        $count = 0;
        while ($rec = $query->fetch()) {
            $rec->expiresOn = dt::addMonths(12, $rec->startedOn ?? $rec->createdOn ?? dt::now());
            self::save($rec, 'expiresOn');
            $count++;
        }

        return $count;
    }


    /** Expiry is enforced by queries immediately; this bounded job also closes the audit rows. */
    public function cron_CloseExpired()
    {
        $lock = ai_ScheduledTasks::lock('schedules');
        if (!$lock) return;
        try {
            $query = self::getQuery();
            $query->where(array("#state = 'active' AND #expiresOn <= '[#1#]'", dt::now()));
            $query->orderBy('expiresOn', 'ASC');
            $query->limit(1000);
            while ($rec = $query->fetch()) {
                $rec->state = 'closed';
                self::save($rec, 'state');
            }
        } finally {
            ai_ScheduledTasks::unlock($lock);
        }
    }


    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->query->orderBy('state', 'ASC');
        $data->query->orderBy('startedOn', 'DESC');
        if (!empty($data->masterId)) $mvc->currentTab = $mvc->Master ?? null;
    }


    protected static function on_AfterPrepareDetail($mvc, &$res, $data)
    {
        if (($data->masterData->rec->scheduleType ?? 'once') === 'once' && empty($data->recs)) $data->Order = -1;
    }


    protected static function on_AfterRenderDetail($mvc, &$tpl, $data)
    {
        $tpl->prepend('<h3>' . tr('Следени документи') . '</h3>');
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($row->taskId) && !empty($rec->taskId) && ai_ScheduledTasks::haveRightFor('single', $rec->taskId)) {
            $row->taskId = ht::createLink($row->taskId, array('ai_ScheduledTasks', 'single', $rec->taskId));
        }
        $row->containerId = tr('Недостъпен документ');
        try {
            $doc = doc_Containers::getDocument((int) $rec->containerId);
            if ($doc->haveRightFor('single')) $row->containerId = $doc->getLink(60);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // The owner can stop watching even after losing document access.
        }
        if (arr::haveSection($fields, '-list') && $mvc->haveRightFor('unwatch', $rec)) {
            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Спри следенето', array($mvc, 'unwatch', $rec->id, 'ret_url' => true),
                array('ef_icon' => 'img/16/stop.png', 'title' => 'Спиране на следенето само в тази задача', 'alwaysShow' => true));
        }
    }


    public function act_Unwatch()
    {
        $rec = self::fetch(Request::get('id', 'int'));
        expect($rec);
        $this->requireRightFor('unwatch', $rec);
        self::setWatching($rec->taskId, $rec->containerId, false);

        return new Redirect(getRetUrl() ?: array('ai_ScheduledTasks', 'single', $rec->taskId), '|Следенето е спряно');
    }
}
