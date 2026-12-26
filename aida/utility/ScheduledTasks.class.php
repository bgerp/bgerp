<?php


/**
 * Задачите по разписание като данни: настройките, приключилите изпълнения и следените документи. Моделите идват от контекста
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ScheduledTasks
{
    /**
     * Настройките и състоянието на задача
     *
     * @param string   $tasks моделът със задачите
     * @param stdClass $rec
     *
     * @return array
     */
    public static function describe($tasks, $rec)
    {
        $result = array('id' => (int) $rec->id, 'revision' => (int) $rec->revision, 'state' => $tasks::normalizeState($rec->state),
            'nextRunOn' => $rec->nextRunOn ?? null, 'lastSessionId' => $rec->lastSessionId ?? null,
            'runsCount' => (int) ($rec->runsCount ?? 0), 'pauseReason' => $rec->pauseReason ?? null,
            'lastSuccessOn' => $rec->lastSuccessOn ?? null, 'lastResult' => $rec->lastResult ?? null);
        foreach ($tasks::editableFields() as $field) $result[$field] = $rec->{$field} ?? null;
        $result['skills'] = $tasks::skillNames($rec->skills ?? null) ?: null;
        $result['activeWeekdays'] = !empty($result['activeWeekdays']) ? array_map('intval', explode(',', $result['activeWeekdays'])) : null;
        $result['watchFolders'] = $tasks::folderHandles($rec->watchFolders ?? null) ?: null;
        $result['watchDocTypes'] = $tasks::docTypeNames($rec->watchDocTypes ?? null) ?: null;
        $result['watchAuthor'] = !empty($rec->watchAuthor) ? core_Users::getNick($rec->watchAuthor) : null;
        $result['extraRoles'] = $tasks::roleNames($rec->extraRoles ?? null) ?: null;
        $result['docAuthors'] = array_values($tasks::authorNicks($rec->docAuthors ?? null)) ?: null;
        $result['watchStates'] = !empty($rec->watchStates) ? explode(',', $rec->watchStates) : null;
        $result['watchTags'] = $tasks::tagNames($rec->watchTags ?? null) ?: null;
        $result['permissions'] = !empty($rec->permissions) ? explode(',', $rec->permissions) : null;
        $result['watchSince'] = $rec->watchSince ?? null;
        $result['watchMode'] = $rec->watchMode ?? 'changes';
        $result['watchScope'] = $rec->watchScope ?? 'all';
        $result['watchThreadStart'] = ($rec->watchThreadStart ?? 'no') === 'yes';
        $queue = $tasks::getQueueCounts($rec);
        if ($queue !== null) $result['documentQueue'] = $queue;
        $result['url'] = toUrl(array($tasks, 'single', $rec->id), 'absolute');
        return $result;
    }


    /**
     * Приключилите изпълнения, най-новите първи: до 16000 знака резултати наведнъж, а next е за следващата част
     *
     * @param string   $runs   моделът с изпълненията
     * @param stdClass $task
     * @param array    $params limit, fromRunId, resultOffset
     *
     * @return array
     */
    public static function getRuns($runs, $task, $params)
    {
        $limit = $params['limit'] ?? 10;
        $from = $params['fromRunId'] ?? null;
        $offset = $params['resultOffset'] ?? 0;
        if ($limit < 1 || $limit > $runs::KEEP_PER_TASK) return aida_Commands::error('invalid_params', 'History limit must be 1-100.');
        if ($from !== null && $from < 1) return aida_Commands::error('invalid_params', 'Invalid history fromRunId.');
        if ($offset < 0 || ($offset && !$from)) return aida_Commands::error('invalid_params', 'History resultOffset requires fromRunId and a nonnegative offset.');

        $query = $runs::getQuery();
        $query->where(array('#taskId = [#1#]', $task->id));
        $query->where("#state IN ('completed','failed','cancelled')");
        $query->show('id,state,scheduledFor,startedOn,finishedOn,result');
        $query->orderBy('id', 'DESC');
        $query->limit($runs::KEEP_PER_TASK);
        $items = array();
        $next = null;
        $remaining = 16000;
        while ($rec = $query->fetch()) {
            $id = (int) $rec->id;
            if ($from && $id !== $from) continue;
            $from = null;
            if (count($items) >= $limit || !$remaining) {
                $next = array('fromRunId' => $id);
                break;
            }
            $text = $rec->state === 'completed' ? (string) $rec->result : '';
            $length = mb_strlen($text);
            if ($offset > $length) return aida_Commands::error('invalid_params', 'History resultOffset exceeds the saved result length.');
            $part = mb_substr($text, $offset, $remaining);
            $size = mb_strlen($part);
            $items[] = array('runId' => $id, 'state' => $rec->state, 'scheduledFor' => $rec->scheduledFor ?? null,
                'startedOn' => $rec->startedOn ?? null, 'finishedOn' => $rec->finishedOn ?? null,
                'resultOffset' => $offset, 'result' => $part);
            if ($offset + $size < $length) {
                $next = array('fromRunId' => $id, 'resultOffset' => $offset + $size);
                break;
            }
            $remaining -= $size;
            $offset = 0;
        }
        if ($from) return aida_Commands::error('not_found', 'History cursor unavailable. Restart without fromRunId and resultOffset.');
        if ($next) $next += array('taskId' => (int) $task->id, 'limit' => $limit);

        return array('taskId' => (int) $task->id, 'timezone' => date_default_timezone_get(), 'runs' => $items, 'next' => $next);
    }


    /**
     * Следените документи, които отговарят на филтъра на задачата, до 100 наведнъж
     *
     * @param string   $tasks  моделът със задачите
     * @param stdClass $task
     * @param array    $params modifiedAfter, modifiedUntil, afterId
     *
     * @return array
     */
    public static function getWatched($tasks, $task, $params)
    {
        $since = (string) ($params['modifiedAfter'] ?? '');
        $until = (string) ($params['modifiedUntil'] ?? dt::now());
        foreach (array($since, $until) as $date) {
            if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date) || strtotime($date) === false)) return aida_Commands::error('invalid_params', 'Invalid modification date.');
        }
        if ($until === '' || ($since !== '' && $since > $until)) return aida_Commands::error('invalid_params', 'Invalid modification period.');
        $task->watchScope = 'watched';
        $query = $tasks::matchingDocumentsQuery($task, keylist::toArray($task->watchFolders ?? ''), $since, $until);
        $query->where(array('#id > [#1#]', max(0, (int) ($params['afterId'] ?? 0))));
        $query->orderBy('id', 'ASC');
        $query->limit(101);
        $items = array();
        $more = false;
        $lastId = null;
        while ($container = $query->fetch()) {
            if (count($items) === 100) { $more = true; break; }
            $doc = doc_Containers::getDocument($container->id);
            $items[] = array('docHandle' => '#' . $doc->getHandle(), 'state' => $container->state ?? null, 'modifiedOn' => $container->modifiedOn ?? null,
                'expiresOn' => $container->watchExpiresOn ?? null);
            $lastId = (int) $container->id;
        }

        return array('taskId' => (int) $task->id, 'documents' => $items, 'modifiedUntil' => $until, 'nextAfterId' => $more ? $lastId : null);
    }
}
