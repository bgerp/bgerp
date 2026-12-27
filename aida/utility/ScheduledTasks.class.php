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


    /**
     * Въпросът към собственика преди записа: какво точно ще се създаде или промени
     *
     * @param string   $tasks моделът със задачите
     * @param stdClass $rec   подготвеният запис
     * @param bool     $isNew
     *
     * @return string
     */
    public static function getQuestion($tasks, $rec, $isNew)
    {
        $type = $rec->scheduleType ?? '';
        if ($type === 'once') {
            $schedule = $rec->runAt ?? '';
        } elseif ($type === 'interval') {
            $window = $tasks::describeWindow($rec);
            $schedule = 'през ' . ($rec->intervalMinutes ?? '') . ' минути'
                . ($window !== '' ? ', ' . $window . ' (' . ($rec->timezone ?? '') . ')' : '');
        } else {
            $labels = array('daily' => 'всеки ден', 'weekly' => 'всяка седмица, ден ' . ($rec->weekday ?? ''),
                'workdays' => 'всеки работен ден по общия календар',
                'monthly' => ($rec->monthDay ?? '') === 'last' ? 'в последния ден на всеки месец' : 'всеки месец на ' . ($rec->monthDay ?? '') . '-о число (при по-кратък месец - последния ден)');
            $schedule = ($labels[$type] ?? '') . ' в ' . ($rec->timeOfDay ?? '') . ' (' . ($rec->timezone ?? '') . ')';
        }
        $folders = array();
        foreach ($tasks::folderHandles($rec->watchFolders ?? null) as $handle) {
            $folders[] = $handle . ' ' . (doc_Folders::getByHandle($handle)->title ?? '');
        }
        $filter = array();
        if (($rec->watchScope ?? 'all') === 'watched') $filter[] = 'само документите, следени в тази задача';
        if ($types = $tasks::docTypeNames($rec->watchDocTypes ?? null)) $filter[] = 'видове ' . implode(', ', $types);
        if (($rec->watchThreadStart ?? 'no') === 'yes') $filter[] = 'само начало на нишка';
        if (!empty($rec->watchSearch)) $filter[] = 'думи „' . $rec->watchSearch . '“';
        if (!empty($rec->watchAuthor)) $filter[] = 'автор ' . core_Users::getNick($rec->watchAuthor);
        if (!empty($rec->watchStates)) {
            $filter[] = 'състояния ' . implode(', ', array_intersect_key(doc_DocumentPlg::$stateArr, array_flip(explode(',', $rec->watchStates))));
        }
        if ($tags = $tasks::tagNames($rec->watchTags ?? null)) $filter[] = 'тагове ' . implode(', ', $tags);
        if (($rec->watchMode ?? 'changes') === 'new') $filter[] = 'само новопостъпили, по реда на постъпване; до 100 на изпълнение; до 3 опита за документ';
        if (($rec->watchMode ?? 'changes') === 'activated') $filter[] = 'по първото активиране; до 100 на изпълнение; до 3 опита за документ';
        if ($filter) {
            $labels = array('new' => 'Само при новопостъпили документи', 'activated' => 'Само при активирани документи', 'changes' => 'Само при променени документи');
            $watch = "\n" . $labels[$rec->watchMode ?? 'changes'] . ' ('
                . implode('; ', $filter) . ')' . ($folders ? ' в папките: ' . implode('; ', $folders) : ' във всички достъпни папки');
        } else {
            $watch = $folders ? "\nСамо при промени в папките: " . implode('; ', $folders) : '';
        }
        return ($isNew ? 'Да създам ли задача' : 'Да променя ли задачата') . ' „' . $rec->title . '“?'
            . "\nРазписание: {$schedule}. Следващо: {$rec->nextRunOn}." . ($watch ? ' Следващата проверка е тогава.' : '')
            . $watch
            . (($skills = $tasks::skillNames($rec->skills ?? null)) ? "\nУмения: " . implode(', ', $skills) : '')
            . "\nРазрешения: " . (!empty($rec->permissions)
                ? implode(', ', array_intersect_key($tasks::PERMISSIONS, array_flip(explode(',', $rec->permissions)))) . ' - само по инструкциите'
                : 'няма')
            . (($roles = $tasks::roleNames($rec->extraRoles ?? null)) ? "\nДопълнителни роли: " . implode(', ', $roles) : '')
            . (($authors = $tasks::authorNicks($rec->docAuthors ?? null)) ? "\nДокументи и от името на: " . implode(', ', $authors) : '')
            . (!empty($rec->reasoningLevel) ? "\nУсилие: " . $tasks::REASONING_LEVELS[$rec->reasoningLevel] : '')
            . "\nМаксимум изпълнения: " . ($rec->maxRuns ?? 'без ограничение') . '; краен срок: ' . ($rec->expiresOn ?? 'няма')
            . "\nИнструкции:\n" . $rec->instructions;
    }


    /**
     * Включва или спира следенето на документ само в тази задача
     *
     * @param string   $tasks моделът със задачите
     * @param stdClass $task
     * @param array    $params docHandle, expiresOn
     * @param bool     $watching
     *
     * @return array
     */
    public static function setWatching($tasks, $task, $params, $watching)
    {
        $doc = doc_Containers::getDocumentByHandle(trim($params['docHandle']));
        if (!$doc) return aida_Commands::error('not_found', 'Unknown document.');
        $rec = $tasks::setWatching((int) $task->id, (int) $doc->fetchField('containerId'), $watching, $watching ? ($params['expiresOn'] ?? null) : null);

        return array('taskId' => (int) $task->id, 'docHandle' => '#' . $doc->getHandle(), 'watching' => $watching,
            'startedOn' => $watching ? ($rec->startedOn ?? null) : null, 'expiresOn' => $watching ? ($rec->expiresOn ?? null) : null,
            'watchScope' => $task->watchScope ?? 'all');
    }


    /**
     * Известява собственика за ново бизнес събитие, а друго само записва в отчета. Едно събитие се известява веднъж
     *
     * @param string   $tasks  моделът със задачите
     * @param string   $runs   моделът с изпълненията
     * @param stdClass $task
     * @param array    $params message, kind, eventKey, documentDelivered, source - номерът на изпълняваната сесия
     *
     * @return array
     */
    public static function notify($tasks, $runs, $task, $params)
    {
        $message = $params['message'];
        if ($message === '' || mb_strlen($message) > 1000) return aida_Commands::error('invalid_params', 'Supply 1 to 1000 characters.');
        $run = $runs::fetchBySession($params['source'] ?? null);
        if (!in_array($params['kind'] ?? null, array('decision_required', 'business_exception'), true)
            || ($params['documentDelivered'] ?? true) !== false || ($task->state ?? null) !== 'active') {
            if (!$tasks::notifyOwner($task, $message, 'normal', $run->id ?? null)) return aida_Commands::error('failed', 'Report update failed.');
            return array('notified' => false, 'recorded' => true, 'reason' => 'Quiet report: no new business event requiring notification, document already delivers it, or task is stopped.');
        }
        $eventKey = (string) ($params['eventKey'] ?? '');
        if (!preg_match('~\A[A-Za-z0-9_.:/#-]{1,160}\z~D', $eventKey)) return aida_Commands::error('invalid_params', 'Supply a stable business eventKey (1-160 ASCII characters).');
        if (!($lock = $tasks::lock('notifyTask:' . $task->id, 1))) return aida_Commands::error('conflict', 'Another notification is being processed.');
        try {
            $event = 'aiScheduleEvent_' . hash('sha256', $task->id . ':' . $task->ownerId . ':' . $eventKey);
            $receipt = core_Permanent::get($event);
            if ($receipt) return $receipt === 'sent' ? array('notified' => false, 'duplicate' => true, 'previouslyNotified' => true)
                : aida_Commands::error('internal', 'This business event was attempted but delivery was not confirmed.', array('writeOutcome' => 'unknown'));
            $key = 'aiScheduleNotify_' . ($params['source'] ?? 0);
            $sent = core_Permanent::get($key) ?: array();
            $callKey = hash('sha256', $eventKey);
            if (isset($sent[$callKey])) return $sent[$callKey] === 'sent' ? array('notified' => false, 'duplicate' => true, 'previouslyNotified' => true)
                : aida_Commands::error('internal', 'This notification was attempted but delivery was not confirmed.', array('writeOutcome' => 'unknown'));
            if (count($sent) >= 5) return aida_Commands::error('conflict', 'At most five notifications per execution.');
            $sent[$callKey] = 'attempted';
            core_Permanent::set($key, $sent, 10080);
            core_Permanent::set($event, 'attempted', core_Permanent::FOREVER_VALUE);
            if (!$tasks::notifyOwner($task, $message, 'normal', $run->id ?? null, true)) return aida_Commands::error('failed', 'Notification delivery failed.');
            core_Permanent::set($event, 'sent', core_Permanent::FOREVER_VALUE);
            $sent[$callKey] = 'sent';
            core_Permanent::set($key, $sent, 10080);
            return array('notified' => true);
        } finally {
            $tasks::unlock($lock);
        }
    }


    /**
     * Обяснението на отказ, който моделът на задачите е дал с expect(); то иначе остава скрито зад общата грешка.
     * Обясненията от ядрото остават скрити
     *
     * @param Throwable $e
     * @param string    $tasks моделът със задачите
     *
     * @return string|null
     */
    public static function getReason($e, $tasks)
    {
        if (!$e instanceof core_exception_Expect) return null;
        $file = str_replace('\\', '/', $e->getTrace()[0]['file'] ?? '');
        $dir = str_replace('\\', '/', dirname((new ReflectionClass($tasks))->getFileName())) . '/';
        $text = strpos($file, $dir) === 0 ? ($e->getDump()[0] ?? null) : null;

        return is_string($text) && $text !== '' ? $text : null;
    }
}
