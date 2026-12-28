<?php


/**
 * Клас 'ai_TaskEngine' - изпълнението на задачите по разписание при инсталация без smart
 *
 * Със smart работи неговият клас със същото име; функциите са същите. Тук графикът, наблюдаваните документи,
 * историята и разрешенията са местни, а работи отдалеченият сървър. Номерът на изпълнението е номерът на записа в
 * aida_Turns, не на сесията при сървъра. „Инструментът“ на действие тук е командата (виж aida_Commands).
 *
 * @category  bgerp
 * @package   ai
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_TaskEngine
{
    /** Най-много брифове на контрагенти в началото на изпълнението */
    const MAX_BRIEFS = 10;


    /** Едновременните изпълнения */
    const MAX_ACTIVE = 5;


    /** Командите, които не се ползват в изпълнение по разписание */
    const FORBIDDEN = array('memory.save', 'dialogs.share', 'dialogs.notify', 'schedules.create', 'schedules.update', 'schedules.stop', 'schedules.resume');


    // Изпълненията като данни

    /** Защо задачите не могат да се изпълняват в тази инсталация; null - могат */
    public static function getProblem()
    {
        return aida_Servers::getProblem();
    }


    /**
     * Изпълнението като данни
     *
     * @param stdClass|null $session запис от aida_Turns
     *
     * @return stdClass|null  id, state, terminal, scheduledFor, startedOn, finishedOn, prompt - указанията на собственика, result - отговорът или
     *                        грешката, manual, taskRevision, watchUntil, documentBatch, watchMode, documentAttempt,
     *                        matchedDocuments - подадените документи
     */
    public static function describeRun($session)
    {
        if (!$session || $session->kind !== 'task') return null;
        $task = (array) $session->task;
        $reply = (array) $session->reply;
        $states = array('new' => 'queued', 'accepted' => 'queued', 'completed' => 'completed', 'cancelled' => 'cancelled', 'failed' => 'failed', 'waiting' => 'failed');
        $state = $states[$session->state] ?? 'running';

        return (object) array('id' => (int) $session->id, 'state' => $state, 'terminal' => aida_Turns::isFinal($session),
            'scheduledFor' => $task['scheduledFor'] ?? null, 'startedOn' => $state === 'queued' ? null : $session->createdOn, 'finishedOn' => $session->finishedOn ?? null,
            'prompt' => $task['instructions'] ?? null, 'result' => (string) ($state === 'completed' ? ($reply['content'] ?? '') : ($reply['error'] ?? '')),
            'manual' => !empty($task['manual']), 'taskRevision' => $task['revision'] ?? null,
            'watchUntil' => $task['watchUntil'] ?? null, 'documentBatch' => !empty($task['documentBatch']),
            'watchMode' => $task['watchMode'] ?? 'new', 'documentAttempt' => (int) ($task['documentAttempt'] ?? 1),
            'matchedDocuments' => array_map('intval', (array) ($task['matchedDocuments'] ?? array())));
    }


    /** Едно изпълнение; null, ако го няма */
    public static function getRun($sessionId)
    {
        return $sessionId ? self::describeRun(aida_Turns::fetch((int) $sessionId, '*', false)) : null;
    }


    /** Изпълнението, пуснато със същия ключ; null, ако няма такова */
    public static function findRun($key)
    {
        return self::describeRun(aida_Turns::fetchByDialogKey(self::getTurnKey($key)));
    }


    protected static function getTurnKey($key)
    {
        return hash('sha256', $key);
    }


    /** Броят на изпълненията на задачата */
    public static function countRuns($taskId)
    {
        return (int) aida_Turns::count(array('#taskId = [#1#]', (int) $taskId));
    }


    /**
     * Изпълненията на задачата след даденото, по реда им
     *
     * @return array  describeRun() и още: busy - работата му не е приключила; answered и lastAnswered - последната заявка към
     *                модела е получила отговор (само за неуспешно)
     */
    public static function getRunsAfter($taskId, $sessionId)
    {
        $query = aida_Turns::getQuery();
        $query->where(array('#taskId = [#1#]', (int) $taskId));
        if (!empty($sessionId)) $query->where(array('#id > [#1#]', (int) $sessionId));
        $query->orderBy('id', 'ASC');
        $res = array();
        while ($rec = $query->fetch()) {
            $run = self::describeRun($rec);
            // Командата на спряно изпълнение може още да записва
            $run->busy = !$run->terminal || aida_CommandRuns::isWorking($rec->id);
            $run->answered = $run->lastAnswered = $run->state === 'failed' && !empty($rec->progress['answered']);
            $res[] = $run;
        }

        return $res;
    }


    /** Дали може да се пусне още едно изпълнение. Дневният лимит е в абонамента при сървъра */
    public static function hasCapacity()
    {
        $query = aida_Turns::getQuery();
        $query->where("#kind = 'task'");
        $query->notIn('state', aida_Turns::FINAL_STATES);

        return $query->count() < self::MAX_ACTIVE;
    }


    // Показването на изпълненията

    /** Състоянието на още неотчетено изпълнение като текст; null, ако го няма */
    public static function getStateCaption($sessionId)
    {
        $run = self::getRun($sessionId);

        return $run ? ai_ScheduledTaskRuns::getVerbal((object) array('state' => $run->state), 'state') : null;
    }


    /** Източниците към отговора на изпълнението като HTML */
    public static function renderSources($sessionId)
    {
        $rec = $sessionId ? aida_Turns::fetch((int) $sessionId, 'id,sources') : null;

        return ai_DialogTurns::renderSources(aida_Turns::filterSources($rec));
    }


    /** Списъкът със сесиите на задачата: те са при сървъра */
    public static function getRunsUrl($taskId)
    {
        return null;
    }


    // Стартирането

    /**
     * Записва изпълнението, без да го пуска
     *
     * @param array $request както при smart: key, taskId, title, instructions, revision, userId, scheduledFor, manual, values, previousRuns,
     *                       lastRunOn, lastSessionId, lastSuccessOn, lastResult, permissions, reasoningLevel, skills, roles, roleNames,
     *                       authors, watch
     *
     * @return stdClass  виж describeRun()
     */
    public static function open($request)
    {
        $watch = $request['watch'];
        $folderIds = (array) ($watch['folderIds'] ?? array());
        $previous = self::getRun($request['lastSessionId']);
        // Номерата на потребители, роли, папки и документи остават тук
        $sent = array('taskId' => (int) $request['taskId']) + array_diff_key($request, array_flip(array('key', 'userId', 'values', 'roles', 'lastSessionId', 'authors', 'watch')))
            + array('authors' => array_values($request['authors']), 'previousState' => $previous->state ?? null, 'brief' => self::getBriefs($folderIds),
                'watch' => $watch ? array_diff_key($watch, array_flip(array('folderIds', 'changedIds', 'documentIds'))) : null);
        $task = array_intersect_key($request, array_flip(array('taskId', 'userId', 'instructions', 'scheduledFor', 'manual', 'revision', 'roles', 'authors')))
            + array('permissions' => (string) $request['permissions']);
        if ($watch) {
            $task += array('watchUntil' => $watch['until'], 'matchedDocuments' => (array) $watch['documentIds']);
            if (!empty($watch['documentBatch'])) $task += array('documentBatch' => true, 'watchMode' => $watch['watchMode'], 'documentAttempt' => $watch['attempt']);
        }

        return self::describeRun(aida_Turns::openTask(self::getTurnKey($request['key']), array('values' => $request['values'], 'task' => $sent), $task, $folderIds));
    }


    /** Брифовете на контрагентите от папките, по които тръгва изпълнението */
    protected static function getBriefs($folderIds)
    {
        if (!$folderIds) return '';
        try {
            return ai_DialogExtras::getCounterpartyNotes($folderIds, self::MAX_BRIEFS);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Брифът помага, но не бива да спре изпълнението
            reportException($e);

            return '';
        }
    }


    /** Изпълнението се намира по номера си; редът в историята не му трябва */
    public static function attachRun($sessionId, $runId)
    {
    }


    /** Пуска изпълнението */
    public static function dispatch($sessionId)
    {
        $rec = aida_Turns::fetch((int) $sessionId, '*', false);
        if ($rec && $rec->state === 'new') aida_Turns::startTask($rec);
    }


    // Границите на изпълнението: сървърът ги знае, но решава тази инсталация

    /** Изпълнението по номер или запис; null, ако не е на задача */
    public static function rootSession($session)
    {
        if (!is_object($session)) $session = $session ? aida_Turns::fetch((int) $session, '*', false) : null;

        return $session && $session->kind === 'task' ? $session : null;
    }


    /** Спира, ако изпълнението вече не е разрешено */
    public static function assertExecution($session)
    {
        $root = self::rootSession($session);
        if (!$root) return null;
        $task = ai_ScheduledTasks::fetch((int) $root->taskId, '*', false);
        if (!$task || (int) $task->ownerId !== (int) $root->task['userId'] || !ai_ScheduledTasks::eligible($task->ownerId)) {
            throw new aida_exception_Refusal('The owner of the scheduled task is no longer allowed to run it.');
        }

        return $root;
    }


    /** Командите, които не се ползват в изпълнение по разписание */
    public static function forbiddenTools()
    {
        return self::FORBIDDEN;
    }


    /** Спира команда без разрешение от собственика */
    public static function authorizeTool($sessionId, $name, $args)
    {
        $root = self::assertExecution($sessionId);
        if (!$root) return;
        if (in_array($name, self::forbiddenTools(), true)) throw new aida_exception_Refusal('Not allowed in a scheduled run.');
        $needed = self::requiredPermission($name, (array) $args);
        // Бележката и коментарът се записват като чернова и се активират с втора команда
        if ($name === 'documents.changeState' && ($args['action'] ?? null) === 'activate' && self::isOwnNote($root, $args['docHandle'] ?? null)) $needed = 'comments';
        if ($needed && !in_array($needed, explode(',', (string) $root->task['permissions']), true)) {
            throw new aida_exception_Refusal('Задачата няма разрешение „' . ai_ScheduledTasks::PERMISSIONS[$needed] . '“ (настройка на собственика в „Разрешения“).');
        }
    }


    /** Разрешението на собственика, което иска командата; null - никое */
    protected static function requiredPermission($name, $args)
    {
        if (strpos($name, 'own.') === 0 && !empty(aida_OwnTools::getAll()[substr($name, 4)]['sends'])) return 'send';
        // Товарителницата е истинска пратка, която фирмата плаща; отказът при куриера е необратим
        if ($name === 'emails.send' || ($name === 'companyUpdates.confirm' && !empty($args['send'])) || $name === 'waybills.cancel' || ($name === 'waybills.submit' && ($args['action'] ?? null) === 'create')) return 'send';
        // Бележката от името на потребителя остава чернова
        if ((in_array($name, array('documents.createNote', 'documents.createComment'), true) && ($args['author'] ?? null) !== 'user') || $name === 'threads.setState') return 'comments';
        // Оттеглянето е обратимо и следва правата на собственика върху документа
        if (($name === 'documents.changeState' && !empty($args['action']) && $args['action'] !== 'reject')
            || ($name === 'documents.merge' && !empty($args['mergeWith']))
            || ($name === 'documents.allocateExpense' && (!empty($args['costObjectHandle']) || !empty($args['change']) || !empty($args['remove'])))
            || ($name === 'documents.edit' && self::isPublishedDocument($args['docHandle'] ?? null))) return 'activate';

        return null;
    }


    /** Промяната на документ извън чернова (заявка, активен) засяга вече видимо съдържание */
    protected static function isPublishedDocument($handle)
    {
        $doc = self::getDocument($handle);
        $rec = $doc ? $doc->fetch() : null;

        return is_object($rec) && ($rec->state ?? null) !== 'draft';
    }


    /** Дали документът е бележка или коментар, създаден в същото изпълнение */
    protected static function isOwnNote($root, $handle)
    {
        $doc = self::getDocument($handle);
        if (!$doc || !($doc->isInstanceOf('doc_Notes') || $doc->isInstanceOf('doc_Comments'))) return false;

        return (bool) ai_ScheduledTaskReferences::fetch(array("#sessionId = [#1#] AND #containerId = [#2#] AND #kind = 'created'", (int) $root->id, (int) $doc->fetchField('containerId')));
    }


    /** Документът или null за невалиден хендъл: отказа обяснява самата команда */
    protected static function getDocument($handle)
    {
        if (!is_string($handle) || trim($handle) === '') return null;
        try {
            return doc_Containers::getDocumentByHandle(trim($handle)) ?: null;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return null;
        }
    }


    /** Записва документите от успешно изпълнена команда към задачата (виж ai_ScheduledTaskReferences::add()) */
    public static function collectReferences($sessionId, $kind, $handles, $args)
    {
        $root = self::rootSession($sessionId);
        if (!$root) return array();
        $grant = aida_TaskGrants::forRun($root);
        $userId = is_string($args['author'] ?? null) && $grant ? aida_TaskGrants::authorId($args['author'], $grant) : null;

        return ai_ScheduledTaskReferences::add($root->taskId, $root->id, $userId ?: $root->task['userId'], $kind, $handles);
    }
}
