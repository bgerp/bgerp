<?php


/**
 * Personal, persistent reports behind Aida's notifications.
 *
 * @category  bgerp
 * @package   ai
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class ai_Reports extends core_Master
{
    public $title = 'Отчети на Аида';
    public $singleTitle = 'Отчет на Аида';
    public $loadList = 'plg_Created, plg_Modified, plg_RowTools2, ai_Wrapper';
    public $canList = 'user';
    public $canRead = 'user';
    public $canSingle = 'user';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';
    public $listFields = 'title,message,modifiedOn';
    public $singleFields = 'message,notifiedOn,notifiedBody,body,source,modifiedOn';
    public $listItemsPerPage = 20;


    /** The recipient boundary also applies to debug users. */
    public static function haveRightFor($action, $rec = null, $userId = null)
    {
        $record = is_object($rec) ? $rec : ($rec ? self::fetch($rec, '*', false) : null);
        if ($record && in_array(strtolower($action), array('single', 'read'), true) && !self::canReadReport($record, $userId)) return false;

        return parent::haveRightFor($action, $rec, $userId);
    }


    public static function requireRightFor($action, $rec = null, $userId = null, $retUrl = null)
    {
        if (!static::haveRightFor($action, $rec, $userId) && parent::haveRightFor($action, $rec, $userId)) error('403 Недостъпен ресурс');

        return parent::requireRightFor($action, $rec, $userId, $retUrl);
    }


    public function description()
    {
        $this->FLD('userId', 'key(mvc=core_Users)', 'caption=Получател,input=none,notNull');
        $this->FLD('sourceClass', 'varchar(128)', 'caption=Източник->Клас,input=none,notNull');
        $this->FLD('sourceId', 'int', 'caption=Източник->Запис,input=none,notNull');
        $this->FLD('title', 'varchar(160)', 'caption=Отчет,input=none');
        $this->FLD('message', 'text', 'caption=Последно известие,input=none');
        // Изпълнението на задачата, пратило известието, остава видимо и след по-новите
        $this->FLD('notifiedOn', 'datetime(format=smartTime)', 'caption=Изпратено,input=none');
        $this->FLD('notifiedRunId', 'int', 'caption=Изпълнение с известието,input=none');
        $this->FLD('notifiedBody', 'richtext', 'caption=Резултат при известието,input=none');
        $this->FLD('body', 'richtext', 'caption=Последен резултат,input=none');
        $this->FLD('runId', 'int', 'caption=Изпълнение,input=none');
        $this->FLD('priority', 'enum(normal=Нормален,warning=Предупреждение,alert=Спешен)', 'caption=Приоритет,input=none,value=normal');
        $this->FNC('source', 'varchar', 'caption=Източник,input=none,single=show');
        $this->FLD('sessionId', ai_DialogEngine::getKeyType('session'), 'caption=Сесия,input=none');
        $this->FLD('startedOn', 'datetime', 'caption=Начало,input=none');
        $this->FLD('finishedOn', 'datetime', 'caption=Край,input=none');
        $this->setDbUnique('sourceClass,sourceId,userId,runId');
        $this->setDbIndex('userId,modifiedOn');
        $this->setDbIndex('runId');
    }


    /** Keep the source identity independent of protected URL ids and object instances. */
    protected static function sourceIdentity($url)
    {
        if (!is_array($url) || strtolower($url[1] ?? $url['Act'] ?? '') !== 'single') return null;
        $source = $url[0] ?? $url['Ctr'] ?? null;
        if (!$source) return null;
        $class = cls::getClassName($source, true);
        $id = (int) ($url[2] ?? $url['id'] ?? 0);

        return $class && $id > 0 ? array($class, $id) : null;
    }


    protected static function lockKey($class, $id, $userId)
    {
        return 'aiReport_' . md5(strtolower($class) . ':' . $id . ':' . $userId);
    }


    /** Both the recipient boundary and the source's current rights apply to snapshots. */
    public static function canReadReport($rec, $userId = null)
    {
        $userId = (int) ($userId ?? core_Users::getCurrent());
        if (!$rec || $userId < 1 || (int) ($rec->userId ?? 0) !== $userId) return false;
        $class = $rec->sourceClass ?? '';
        $id = (int) ($rec->sourceId ?? 0);
        if (!$class || !$id || !cls::load($class, true)) return false;
        $source = cls::get($class);
        $sourceRec = $source->fetch($id, '*', false);

        return $sourceRec && $source->haveRightFor('single', $sourceRec, $userId);
    }


    /** Saving a scheduled report is quiet unless an actionable event explicitly requests delivery. */
    public static function notify($message, $sourceUrl, $userId, $priority = null, $run = null, $notify = null)
    {
        $userId = (int) $userId;
        // Match native suppression before writing, including the worker's sudo boundary.
        if ($userId < 1 || ((empty($run->id) || $notify !== false) && ($userId === (int) core_Users::getCurrent() || Mode::is('preventNotifications') || !core_Users::isActiveUserId($userId)))) return false;
        $identity = self::sourceIdentity($sourceUrl);
        if (!$identity) return false;
        list($class, $id) = $identity;
        $notify = $notify ?? ($class !== 'ai_ScheduledTasks');
        $candidate = (object) array('sourceClass' => $class, 'sourceId' => $id, 'userId' => $userId);
        if (!self::canReadReport($candidate, $userId)) return false;
        if ($class === 'ai_Dialogs') {
            if ($notify) bgerp_Notifications::add(ai_DialogExtras::normalizeText((string) $message), array($class, 'single', $id), $userId, $priority);
            self::clearForSource(array($class, 'single', $id), $userId);

            return true;
        }
        $key = self::lockKey($class, $id, $userId);
        if (!core_Locks::obtain($key, 30, 5, 5)) throw new RuntimeException('Another Aida report update is in progress.');
        try {
            $runId = $class === 'ai_ScheduledTasks' && (int) ($run->taskId ?? 0) === $id ? (int) ($run->id ?? 0) : 0;
            $condition = "#sourceClass = '[#1#]' AND #sourceId = [#2#] AND #userId = [#3#]";
            $condition .= $runId ? " AND #runId = {$runId}" : " AND (#runId IS NULL OR #runId = 0)";
            $rec = self::fetch(array($condition, $class, $id, $userId), '*', false) ?: $candidate;
            if (!self::canReadReport($rec, $userId)) return false;
            $source = cls::get($class);
            $sourceRec = $source->fetch($id, '*', false);
            if ($notify && $class === 'ai_ScheduledTasks' && ($sourceRec->state ?? null) !== 'active') return false;
            $title = $sourceRec->subject ?? $sourceRec->title ?? $source->getTitleById($id, false);
            if (trim((string) $title) === '') $title = ($source->singleTitle ?? $source->title ?? tr('Отчет')) . ' №' . $id;
            $rec->title = str::limitLen(trim(strip_tags((string) $title)), 160);
            $updateMessage = $notify || $class !== 'ai_ScheduledTasks' || empty($rec->notifiedOn);
            if ($updateMessage) {
                $rec->message = ai_DialogExtras::normalizeText((string) $message);
            }
            $rec->priority = $class !== 'ai_ScheduledTasks' && in_array($priority, array('warning', 'alert'), true) ? $priority : 'normal';
            if ($class === 'ai_ScheduledTasks') {
                $ownRun = !empty($run->id) && (int) ($run->taskId ?? 0) === $id;
                // Copy execution metadata so it survives journal rotation.
                if ($ownRun) {
                    $rec->sessionId = $run->sessionId ?? null;
                    $rec->startedOn = $run->startedOn ?? null;
                    $rec->finishedOn = $run->finishedOn ?? null;
                    $rec->runId = $runId;
                    $rec->body = (string) ($run->result ?? '');
                }
                if ($notify) $rec->notifiedOn = dt::now();
                // Keep the execution behind the displayed message even when delivery was quiet.
                if ($updateMessage) {
                    $rec->notifiedRunId = $ownRun ? (int) ($run->id ?? 0) : null;
                    $rec->notifiedBody = $ownRun ? (string) ($run->result ?? '') : null;
                }
            } else {
                $rec->runId = null;
                $rec->body = null;
            }
            if (!self::save($rec)) throw new RuntimeException('The Aida report could not be saved.');
            if ($notify) {
                $url = array(__CLASS__, 'single', $rec->id ?? null);
                // A new business event must not inherit an unread legacy report's urgency.
                if ($class === 'ai_ScheduledTasks') bgerp_Notifications::clear($url, $userId);
                bgerp_Notifications::add($rec->message, $url, $userId, $rec->priority);
            }

            return true;
        } finally {
            core_Locks::release($key);
        }
    }


    /** Persist the owner's execution snapshot independently of notification delivery. */
    public static function refreshRun($run)
    {
        $task = ai_ScheduledTasks::fetch($run->taskId);
        if (!$task) return true;

        try {
            return self::notify($run->result ?? '', array('ai_ScheduledTasks', 'single', $task->id), $task->ownerId, null, $run, false);
        } catch (RuntimeException $e) {
            return false;
        }
    }


    /** Resolve the reader's personal report without creating or acknowledging it. */
    public static function getUrlForSource($sourceUrl, $userId = null, $sessionId = null)
    {
        $userId = (int) ($userId ?? core_Users::getCurrent());
        $identity = self::sourceIdentity($sourceUrl);
        if ($userId < 1 || !$identity) return null;
        list($class, $id) = $identity;
        $query = self::getQuery();
        $query->where(array("#sourceClass = '[#1#]' AND #sourceId = [#2#] AND #userId = [#3#]", $class, $id, $userId));
        if ($sessionId !== null) $query->where(array('#sessionId = [#1#]', (int) $sessionId));
        $query->orderBy('runId', 'DESC');
        $query->limit(1);
        $rec = $query->fetch();

        return $rec && self::haveRightFor('single', $rec, $userId) ? array(__CLASS__, 'single', $rec->id ?? null) : null;
    }


    /** Reading one original conversation or document acknowledges only its own report. */
    public static function clearForSource($sourceUrl, $userId = null)
    {
        if ($url = self::getUrlForSource($sourceUrl, $userId)) bgerp_Notifications::clear($url, $userId);
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($rec && in_array($action, array('single', 'read'), true) && !self::canReadReport($rec, $userId)) $roles = 'no_one';
    }


    /** Preserve old notification links without an intermediate dialog report page. */
    public static function on_BeforeAction($mvc, &$res, $action)
    {
        if (strtolower($action) !== 'single' || !($id = Request::get('id', 'int'))) return;
        $rec = $mvc->fetch($id);
        if (($rec->sourceClass ?? null) !== 'ai_Dialogs') return;
        $mvc->requireRightFor('single', $rec);
        $res = new Redirect(array('ai_Dialogs', 'single', $rec->sourceId ?? null));

        return false;
    }


    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $query = $data->query ?? null;
        expect($query);
        $query->where(array('#userId = [#1#]', (int) core_Users::getCurrent()));
        $query->where("#sourceClass != 'ai_Dialogs'");
        $query->orderBy('modifiedOn', 'DESC');
        $query->orderBy('id', 'DESC');
    }


    /** A list must not reveal stored text after access to its source has been revoked. */
    public static function on_BeforeRecToVerbal($mvc, &$row, $rec, &$fields = '*')
    {
        if (self::canReadReport($rec)) return;
        $row = (object) array('title' => tr('Недостъпен източник'), 'message' => '', 'body' => '', 'source' => '');

        return false;
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($row->message)) {
            $row->message = tr('|*' . ($row->message ?? ''));
            if (arr::haveSection($fields, '-list')) $row->message = str::limitLen($row->message, 250);
        }
        if (arr::haveSection($fields, '-list') && isset($row->title) && !empty($rec->id)) {
            $row->title = ht::createLink($row->title ?? '', array($mvc, 'single', $rec->id ?? null));
        }
        $row->source = ht::createLink($mvc->getVerbal($rec, 'title'), array($rec->sourceClass ?? '', 'single', $rec->sourceId ?? null));
        // Грешката на неуспешно изпълнение се вижда само с debug; другите виждат общата
        if (($rec->sourceClass ?? null) === 'ai_ScheduledTasks' && !core_Users::haveRole('debug')) {
            foreach (array('body' => 'runId', 'notifiedBody' => 'notifiedRunId') as $field => $runField) {
                $run = !empty($rec->{$runField}) ? ai_ScheduledTaskRuns::fetch($rec->{$runField}, '*', false) : null;
                if (($run->state ?? null) !== 'failed') continue;
                $public = core_Type::escape(ai_ScheduledTaskRuns::getDisplayResult($run));
                if (isset($row->{$field})) $row->{$field} = $public;
                if (isset($row->message) && (string) ($rec->message ?? '') === ai_DialogExtras::normalizeText((string) ($run->result ?? ''))) {
                    $row->message = $public;
                }
            }
        }
        $mvc->invoke('AfterPrepareClientRow', array(&$row, $rec));
    }


    /** Present task details in execution order. */
    protected static function on_AfterPrepareSingleFields($mvc, &$res, $data)
    {
        $rec = $data->rec ?? null;
        if (($rec->sourceClass ?? null) !== 'ai_ScheduledTasks') return;
        $data->singleFields = array('source' => 'Задача', 'body' => 'Резултат', 'sessionId' => 'Сесия', 'startedOn' => 'Начало', 'finishedOn' => 'Край');
        if (!empty($rec->notifiedRunId) && $rec->notifiedRunId != $rec->runId) {
            $data->singleFields['notifiedBody'] = 'Резултат при известяване';
        }
        if (!empty($rec->message) && $rec->message !== ($rec->body ?? '')) {
            $data->singleFields = array('source' => 'Задача', 'message' => 'Съобщение') + $data->singleFields;
        }
    }


    protected static function on_AfterPrepareSingle($mvc, &$res, $data)
    {
        $rec = $data->rec;
        if (empty($rec->sessionId)) return;
        if (empty($rec->startedOn) && ($run = ai_TaskEngine::getRun($rec->sessionId)) && !empty($run->startedOn)) {
            $data->row->startedOn = dt::mysql2verbal($run->startedOn);
        }
        $session = ai_DialogEngine::getOwnership($rec->sessionId);
        $url = $session && (int) ($session->scheduledTaskId ?? 0) === (int) $rec->sourceId ? ai_DialogEngine::getSessionUrl($rec->sessionId) : null;
        if ($url) {
            $data->row->sessionId = ht::createLink(tr('Сесия') . ' №' . $rec->sessionId, $url);
        } else {
            unset($data->singleFields['sessionId']);
        }
    }


    protected static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        $rec = $data->rec ?? null;
        if (self::canReadReport($rec)) {
            bgerp_Notifications::clear(array(__CLASS__, 'single', $rec->id ?? null));
        }
    }
}
