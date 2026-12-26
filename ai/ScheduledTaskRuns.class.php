<?php


/**
 * Дневник на изпълненията на задача по разписание: промпт, резултат и сесия на всяко стартиране.
 *
 * @category  bgerp
 * @package   ai
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class ai_ScheduledTaskRuns extends core_Detail
{
    public $title = 'Изпълнения на задачи по разписание';
    public $singleTitle = 'Изпълнение на задача';
    public $loadList = 'ai_Wrapper';
    public $masterKey = 'taskId';
    public $canList = 'no_one';
    public $canSingle = 'admin,aiMaster';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';
    public $listItemsPerPage = 10;
    public $listFields = 'scheduledFor,state,finishedOn,duration,result,sessionId';

    /** Колко изпълнения се пазят на задача. */
    const KEEP_PER_TASK = 100;


    public function description()
    {
        $this->FLD('taskId', 'key(mvc=ai_ScheduledTasks,select=title)', 'caption=Задача,input=hidden,silent');
        $this->FLD('sessionId', ai_DialogEngine::getKeyType('session'), 'caption=Сесия,input=none,tdClass=ai-fit');
        $this->FLD('scheduledFor', 'datetime', 'caption=Планирано за,input=none,tdClass=ai-fit');
        $this->FLD('startedOn', 'datetime', 'caption=Стартирано на,input=none');
        $this->FLD('finishedOn', 'datetime', 'caption=Приключено на,input=none,tdClass=ai-fit');
        $this->FLD('state', 'enum(queued=Чакащо,running=Изпълнява се,completed=Завършено,failed=Неуспешно,cancelled=Спряно)', 'caption=Състояние,input=none,notNull,value=queued,tdClass=ai-fit');
        $this->FLD('prompt', 'text', 'caption=Промпт,input=none');
        $this->FLD('result', 'text', 'caption=Резултат,input=none');
        $this->FNC('duration', 'time', 'caption=Време,input=none,tdClass=ai-fit');
        $this->setDbUnique('sessionId');
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if (!$rec || $roles === 'no_one') return;
        $task = !empty($rec->taskId) ? ai_ScheduledTasks::fetch($rec->taskId, '*', false) : null;
        if (!$task || !ai_ScheduledTasks::canManage($task, $userId ?? core_Users::getCurrent())) $roles = 'no_one';
    }


    /** Резултатът за показване: грешката на неуспешно изпълнение се вижда само с debug, иначе е общата. */
    public static function getDisplayResult($rec)
    {
        if (($rec->state ?? null) === 'failed' && !core_Users::haveRole('debug')) return tr(ai_DialogTurns::PUBLIC_ERROR);

        return (string) ($rec->result ?? '');
    }


    /** Записва/обновява изпълнението по сесията (виж ai_TaskEngine::describeRun()); повторното извикване не дублира. */
    public static function logSession($taskId, $session)
    {
        $rec = self::fetch(array('#sessionId = [#1#]', $session->id), '*', false) ?: (object) array('taskId' => $taskId, 'sessionId' => $session->id);
        $rec->scheduledFor = $session->scheduledFor ?? null;
        $rec->startedOn = $session->startedOn ?? null;
        $rec->prompt = $session->prompt;
        $rec->state = $session->state;
        if ($session->terminal) {
            $rec->finishedOn = $session->finishedOn ?? dt::now();
            $rec->result = $session->result;
        }
        self::save($rec);
        if (!ai_Reports::refreshRun($rec)) $rec->_reportPending = true;

        return $rec;
    }


    /** Record a scheduler attempt that failed before a session could be started. */
    public static function logStartFailure($task, $error, $scheduledFor, $manual = false)
    {
        $message = $error->getMessage();
        if (method_exists($error, 'getDump')) {
            $dump = (array) $error->getDump();
            if (isset($dump['mysqlErrCode'])) {
                $message .= ' (MySQL ' . $dump['mysqlErrCode'] . ': ' . ($dump['mysqlErrMsg'] ?? '') . ')';
            }
        }
        $now = dt::now();
        $rec = (object) array(
            'taskId' => $task->id,
            'scheduledFor' => $scheduledFor,
            'startedOn' => $now,
            'finishedOn' => $now,
            'state' => 'failed',
            'result' => ($manual ? 'Ръчно стартиране' : 'Стартиране по разписание') . ': ' . mb_substr($message, 0, 2000),
        );
        self::save($rec);
        ai_Reports::refreshRun($rec);

        return $rec;
    }


    public static function fetchBySession($sessionId)
    {
        return $sessionId ? self::fetch(array('#sessionId = [#1#]', $sessionId), '*', false) : null;
    }


    protected static function on_AfterPrepareDetailQuery($mvc, $data)
    {
        $data->query->orderBy('id', 'DESC');
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if ($url = ai_DialogEngine::getSessionUrl($rec->sessionId ?? null)) $row->sessionId = ht::createLink('№' . $rec->sessionId, $url);
        // До отчитането състоянието се взима от самата сесия.
        if (in_array($rec->state ?? null, array('queued', 'running'), true) && ($caption = ai_TaskEngine::getStateCaption($rec->sessionId ?? null))) $row->state = $caption;
        if (!empty($rec->startedOn) && !empty($rec->finishedOn)) {
            $row->duration = core_Type::getByName('time')->toVerbal(max(0, dt::secsBetween($rec->finishedOn, $rec->startedOn)));
        }
        $result = self::getDisplayResult($rec);
        if (arr::haveSection($fields, '-list')) {
            $result = str::limitLen($result, 300);
            if (!empty($rec->id) && $mvc->haveRightFor('single', $rec)) {
                $row->scheduledFor = ht::createLink($row->scheduledFor ?? ('№' . $rec->id), array($mvc, 'single', $rec->id), null, 'ef_icon=img/16/clock.png');
            }
        }
        if (isset($row->result)) {
            $row->result = core_Type::getByName('richtext')->toVerbal($result) . ai_TaskEngine::renderSources($rec->sessionId ?? null);
        }
        $mvc->invoke('AfterPrepareClientRow', array(&$row, $rec));
    }


    /** Отделен изглед, към който сочат известията за конкретното изпълнение. */
    public function act_Single()
    {
        expect($id = Request::get('id', 'int'));
        if (!($rec = self::fetch($id))) {
            $this->requireRightFor('single');
            bgerp_Notifications::clear(array(__CLASS__, 'single', $id));

            return new Redirect(array('ai_ScheduledTasks', 'list'), '|Изпълнението вече не е налично в историята на задачата.', 'warning');
        }
        $this->requireRightFor('single', $rec);
        $row = $this->recToVerbal($rec, 'taskId,scheduledFor,startedOn,finishedOn,state,sessionId,prompt,result');
        $row->taskId = ht::createLink($row->taskId, array('ai_ScheduledTasks', 'single', $rec->taskId));

        $tpl = getTplFromFile('ai/tpl/SingleLayoutScheduledTaskRuns.shtml');
        $tpl->placeObject($row);
        $tpl->removeBlocks();

        // Известията за изпълнението сочат тук и се изчистват при отваряне.
        bgerp_Notifications::clear(array(__CLASS__, 'single', $id));
        $this->logRead('Виждане', $id);

        $this->currentTab = $this->Master;

        return $this->renderWrapping($tpl);
    }


    /** Изтрива най-старите изпълнения над KEEP_PER_TASK за всяка задача. */
    public function cron_DeleteOld()
    {
        $tasks = ai_ScheduledTasks::getQuery();
        $tasks->show('id');
        while ($task = $tasks->fetch()) {
            $query = self::getQuery();
            $query->where(array('#taskId = [#1#]', $task->id));
            $query->where("#state IN ('completed','failed','cancelled')");
            $query->show('id');
            $ids = array();
            while ($rec = $query->fetch()) $ids[] = (int) $rec->id;
            rsort($ids);
            foreach (array_slice($ids, self::KEEP_PER_TASK) as $id) {
                if (self::delete($id)) {
                    bgerp_Notifications::clear(array(__CLASS__, 'single', $id), '*');
                    bgerp_Notifications::hideNotificationsForSingle(__CLASS__, $id);
                }
            }
        }
    }
}
