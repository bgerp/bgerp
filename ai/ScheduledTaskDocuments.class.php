<?php


/**
 * Опашка на новопостъпилите или активираните документи на задача по разписание
 *
 * Всеки открит документ има ред със състояние, опити и последна сесия. Документ от
 * неуспешно или прекъснато изпълнение се предлага отново до MAX_ATTEMPTS пъти, а
 * обработеният не се предлага повторно. Логиката на опашката е в ai_utility_ScheduledDocuments.
 *
 * @category  bgerp
 * @package   ai
 *
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_ScheduledTaskDocuments extends core_Detail
{
    public $title = 'Документи за обработка от задачи по разписание';
    public $singleTitle = 'Документ за обработка';
    public $loadList = 'plg_RowTools2, ai_Wrapper';
    public $masterKey = 'taskId';
    // Общият списък е за администратора, без таб; собственикът вижда опашката в задачата.
    public $canList = 'admin';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';
    public $canRetry = 'admin,aiMaster';
    public $listItemsPerPage = 20;
    public $listFields = 'taskId,containerId,state,attempts,note,sessionId,docCreatedOn,updatedOn';

    /** Най-много опити за обработка на един документ. */
    const MAX_ATTEMPTS = 3;

    /** Дни, след които се изтриват обработените и пропуснатите документи. */
    const KEEP_DONE_DAYS = 30;

    /** Дни, след които се изтриват неуспешните документи. */
    const KEEP_FAILED_DAYS = 90;

    /** Състоянията, които задачата показва по подразбиране; останалите - при docs=all. */
    const ATTENTION_STATES = array('failed', 'offered', 'pending');


    public function description()
    {
        $this->FLD('taskId', 'key(mvc=ai_ScheduledTasks,select=title)', 'caption=Задача,input=hidden,silent');
        // doc_Containers е голяма таблица - пази се само номерът.
        $this->FLD('containerId', 'int', 'caption=Документ,input=none,tdClass=leftCol wrapText', array('thAttr' => array('class' => 'leftCol')));
        // Creation or first activation time, depending on the task's watch mode.
        $this->FLD('docCreatedOn', 'datetime', 'caption=Постъпил,input=none');
        $this->FLD('state', 'enum(pending=Чака,offered=В обработка,done=Обработен,failed=Неуспешен,skipped=Пропуснат)', 'caption=Състояние,input=none,notNull,value=pending');
        $this->FLD('attempts', 'int', 'caption=Опити,input=none,notNull,value=0');
        $this->FLD('note', 'varchar(500)', 'caption=Бележка,input=none');
        $this->FLD('sessionId', ai_DialogEngine::getKeyType('session'), 'caption=Сесия,input=none');
        $this->FLD('updatedOn', 'datetime', 'caption=Обновен,input=none');
        // Кога собственикът е известен за окончателния неуспех; дотогава известието се повтаря.
        $this->FLD('notifiedOn', 'datetime', 'caption=Известен,input=none,column=none,single=none');
        $this->setDbUnique('taskId,containerId');
        $this->setDbIndex('taskId,state,docCreatedOn');
        $this->setDbIndex('sessionId');
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if (!$rec || $roles === 'no_one') return;
        $task = !empty($rec->taskId) ? ai_ScheduledTasks::fetch($rec->taskId, '*', false) : null;
        if (!$task || !ai_ScheduledTasks::canManage($task, $userId ?? core_Users::getCurrent())) {
            $roles = 'no_one';
        } elseif ($action === 'retry' && (($rec->state ?? null) !== 'failed' || !ai_utility_ScheduledDocuments::usesQueue($task))) {
            $roles = 'no_one';
        }
    }


    /** Броят документи по състояния. */
    public static function counts($taskId)
    {
        $counts = array();
        foreach (array('pending', 'offered', 'failed', 'done', 'skipped') as $state) {
            $counts[$state] = self::count(array("#taskId = [#1#] AND #state = '[#2#]'", (int) $taskId, $state));
        }

        return $counts;
    }


    /** И в задачата, и в общия списък: първо изискващите внимание, после в обработка и чакащите. */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        // В задачата обработените и пропуснатите са само при поискан пълен списък.
        if (!empty($data->masterId) && !self::showAll()) $data->query->in('state', self::ATTENTION_STATES);
        $data->query->XPR('orderByState', 'int', "(CASE #state WHEN 'failed' THEN 1 WHEN 'offered' THEN 2 WHEN 'pending' THEN 3 ELSE 4 END)");
        $data->query->orderBy('orderByState', 'ASC');
        $data->query->orderBy('docCreatedOn', 'DESC');
        $mvc->currentTab = $mvc->Master ?? null;
    }


    protected static function on_AfterPrepareDetail($mvc, &$res, $data)
    {
        $task = $data->masterData->rec ?? null;
        $data->documentCounts = self::counts($data->masterId ?? 0);
        // Опашката се показва само при задачи, които са я използвали.
        if (!ai_utility_ScheduledDocuments::usesQueue($task) && !array_sum($data->documentCounts)) $data->Order = -1;
    }


    protected static function on_AfterRenderDetail($mvc, &$tpl, $data)
    {
        $parts = array();
        $captions = array('pending' => 'Чакат', 'offered' => 'В обработка', 'failed' => 'Неуспешни', 'done' => 'Обработени', 'skipped' => 'Пропуснати');
        foreach ($captions as $state => $caption) {
            if (!empty($data->documentCounts[$state])) $parts[] = tr($caption) . ': ' . (int) $data->documentCounts[$state];
        }
        $all = self::showAll();
        $link = '';
        if ($all || !empty($data->documentCounts['done']) || !empty($data->documentCounts['skipped'])) {
            $url = array('ai_ScheduledTasks', 'single', $data->masterId ?? null);
            if (!$all) $url['docs'] = 'all';
            $link = ' · ' . ht::createLink($all ? tr('Само изискващите внимание') : tr('Всички документи'), $url);
        }
        $header = new ET('<div style="margin:10px 0 5px"><b>' . tr('Документи за обработка') . '</b>' . ($parts ? ' (' . implode(', ', $parts) . ')' : '') . $link . '</div>');
        // Без документи за внимание остава само заглавието, без празна таблица.
        if (!$all && empty($data->recs)) {
            $tpl = $header;

            return;
        }
        $tpl->prepend($header);
    }


    /** Дали задачата показва пълния списък с документите. */
    private static function showAll()
    {
        return Request::get('docs') === 'all';
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($row->taskId) && !empty($rec->taskId) && ai_ScheduledTasks::haveRightFor('single', $rec->taskId)) {
            $row->taskId = ht::createLink($row->taskId, array('ai_ScheduledTasks', 'single', $rec->taskId));
        }
        $row->containerId = self::renderDocument((int) ($rec->containerId ?? 0));
        if (!empty($rec->sessionId)) {
            $url = ai_DialogEngine::getSessionUrl($rec->sessionId);
            $row->sessionId = $url ? ht::createLink('№' . $rec->sessionId, $url) : '№' . $rec->sessionId;
        }
        if (arr::haveSection($fields, '-list') && $mvc->haveRightFor('retry', $rec)) {
            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Нов опит', array($mvc, 'retry', $rec->id, 'ret_url' => true),
                array('ef_icon' => 'img/16/arrow_refresh.png', 'title' => 'Документът да бъде предложен отново на задачата',
                    'warning' => 'Документът ще бъде предложен отново на задачата с нулирани опити', 'alwaysShow' => true));
        }
        $mvc->invoke('AfterPrepareClientRow', array(&$row, $rec));
    }


    /** Хендлър на документа; заглавие и линк само ако зрителят има достъп до него. */
    private static function renderDocument($containerId)
    {
        try {
            $doc = doc_Containers::getDocument($containerId);

            return $doc->getLink($doc->haveRightFor('single') ? 60 : 0);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return '№' . $containerId;
        }
    }


    /**
     * Връща окончателно неуспешен документ в опашката с нулирани опити
     *
     * Причината и последната сесия остават: следващото изпълнение проверява създаденото от предишното.
     */
    public function act_Retry()
    {
        $id = Request::get('id', 'int');
        $rec = $id ? self::fetch($id) : null;
        expect($rec);
        $this->requireRightFor('retry', $rec);
        expect($lock = ai_ScheduledTasks::lock('schedules', 5), 'Разписанията се обновяват. Опитайте отново.');
        try {
            $rec = self::fetch($id, '*', false);
            $this->requireRightFor('retry', $rec);
            $rec->state = 'pending';
            $rec->attempts = 0;
            $rec->notifiedOn = null;
            $rec->updatedOn = dt::now();
            self::save($rec, 'state,attempts,notifiedOn,updatedOn');
            self::logWrite('Нов опит за обработка на документ', $id);
        } finally {
            ai_ScheduledTasks::unlock($lock);
        }

        return new Redirect(getRetUrl() ?: array('ai_ScheduledTasks', 'single', $rec->taskId ?? null), '|Документът ще бъде предложен отново на задачата');
    }


    /** Изтрива старите приключени документи; курсорът на наблюдението вече е след тях. */
    public function cron_DeleteOld()
    {
        $tasks = ai_ScheduledTasks::getQuery();
        $tasks->show('id,watchSince');
        while ($task = $tasks->fetch()) {
            foreach (array("'done','skipped'" => self::KEEP_DONE_DAYS, "'failed'" => self::KEEP_FAILED_DAYS) as $states => $days) {
                $cond = array("#taskId = [#1#] AND #state IN ({$states}) AND #updatedOn < '[#2#]'", (int) ($task->id ?? 0), dt::addDays(-$days));
                // Документ след курсора би бил открит отново.
                if (!empty($task->watchSince)) {
                    $cond[0] .= " AND #docCreatedOn < '[#3#]'";
                    $cond[] = $task->watchSince;
                }
                self::delete($cond);
            }
        }
    }
}
