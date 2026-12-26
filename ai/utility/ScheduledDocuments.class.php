<?php


/** Durable queue of newly created or first-activated documents for scheduled tasks. */
class ai_utility_ScheduledDocuments
{
    const BATCH_SIZE = 100;

    /** Най-много документи в партида след неуспешен опит. */
    const RETRY_BATCH_SIZE = 10;

    /** Най-много нови документи, записвани в опашката при една проверка. */
    const DISCOVERY_LIMIT = 500;


    public static function usesQueue($task)
    {
        return in_array($task->watchMode ?? 'changes', array('new', 'activated'), true);
    }


    /**
     * Записва новите документи в опашката и избира партидата за изпълнението
     *
     * Най-старият чакащ документ определя опита: до 100 документа без опит, до 10 след
     * неуспешен и самостоятелно при последния, за да не повлече проблемен документ другите.
     * След партида с повторни опити идват новите документи, за да не ги задържат повторенията.
     */
    public static function selectBatch($task)
    {
        $taskId = (int) ($task->id ?? 0);
        $since = (string) ($task->watchSince ?? '');
        $until = dt::now();
        self::discover($task, $until);
        $rows = $documents = array();
        $head = self::pendingQuery($taskId);
        $head->limit(1);
        $first = $head->fetch();
        $attempts = $first ? (int) ($first->attempts ?? 0) : 0;
        if ($attempts && self::lastAttempt($task) > 1) {
            $fresh = self::pendingQuery($taskId);
            $fresh->where('#attempts = 0');
            if ($fresh->count()) $attempts = 0;
        }
        if ($first) {
            $size = $attempts >= ai_ScheduledTaskDocuments::MAX_ATTEMPTS - 1 ? 1 : ($attempts ? self::RETRY_BATCH_SIZE : self::BATCH_SIZE);
            $query = self::pendingQuery($taskId);
            $query->where(array('#attempts = [#1#]', $attempts));
            $query->limit($size);
            while (count($rows) < $size && ($row = $query->fetch())) $rows[(int) ($row->containerId ?? 0)] = $row;
            // Филтърът и достъпът на собственика се проверяват отново при всяко подаване.
            $found = array();
            $check = self::documentQuery($task);
            $check->in('id', array_keys($rows));
            $check->show('id,folderId,createdOn');
            while ($container = $check->fetch()) $found[(int) ($container->id ?? 0)] = $container;
            foreach ($rows as $id => $row) {
                if (isset($found[$id])) {
                    $documents[$id] = $found[$id];
                } else {
                    self::close($row, 'skipped', 'Документът вече не отговаря на условието или собственикът няма достъп до него.');
                    unset($rows[$id]);
                }
            }
        }
        $waiting = max(0, self::pendingQuery($taskId)->count() - count($documents));

        return (object) array('documentBatch' => true, 'since' => $since, 'until' => $until,
            'watched' => array(), 'changed' => array(), 'documents' => $documents, 'rows' => $rows,
            'attempt' => $attempts + 1, 'waiting' => $waiting, 'skipped' => array(), 'readErrors' => array(),
            'triggered' => (bool) $documents, 'truncated' => $waiting > 0,
            'ownerId' => (int) ($task->ownerId ?? 0), 'watchMode' => $task->watchMode ?? 'new');
    }


    /** Новите документи по филтъра стават чакащи; курсорът watchSince не пропуска и не повтаря документи. */
    private static function discover($task, $until)
    {
        $taskId = (int) ($task->id ?? 0);
        $since = (string) ($task->watchSince ?? '');
        $cursor = $until;
        // Без начало на наблюдението не се взимат стари документи.
        if ($since !== '') {
            // След ограничена проверка курсорът остава на последната секунда; записаните от нея се изключват.
            $known = array();
            $rows = ai_ScheduledTaskDocuments::getQuery();
            $rows->where(array("#taskId = [#1#] AND #docCreatedOn = '[#2#]'", $taskId, $since));
            $rows->show('containerId');
            while ($row = $rows->fetch()) $known[] = (int) ($row->containerId ?? 0);
            $count = 0;
            $last = null;
            foreach (self::discoverCandidates($task, $since, $until, $known) as $container) {
                if ($count >= self::DISCOVERY_LIMIT) {
                    $cursor = $last;
                    break;
                }
                $rec = (object) array('taskId' => $taskId, 'containerId' => (int) ($container->id ?? 0), 'docCreatedOn' => $container->watchedOn ?? null,
                    'state' => 'pending', 'attempts' => 0, 'updatedOn' => dt::now());
                ai_ScheduledTaskDocuments::save($rec, null, 'IGNORE');
                $last = $container->watchedOn ?? null;
                $count++;
            }
        }
        $task->watchSince = $cursor;
        ai_ScheduledTasks::save($task, 'watchSince');
    }


    /** Activation dates live on each document model, not on its container. */
    private static function discoverCandidates($task, $since, $until, $known)
    {
        $activated = ($task->watchMode ?? 'new') === 'activated';
        $dateField = $activated ? 'activatedOn' : 'createdOn';
        $types = $activated ? keylist::toArray($task->watchDocTypes ?? '') : array(null);
        $candidates = array();
        foreach ($types as $classId) {
            $query = self::documentQuery($task, $dateField);
            if ($activated) {
                $className = core_Classes::getName($classId);
                expect($className && cls::get($className)->getField('activatedOn', false), 'Документът няма дата на активиране.');
                $query->where(array('#docClass = [#1#]', (int) $classId));
                $query->EXT('activatedOn', $className, 'externalKey=docId');
            }
            $query->where(array("#{$dateField} >= '[#1#]'", $since));
            $query->where(array("#{$dateField} < '[#1#]'", $until));
            if ($known) $query->notIn('id', $known);
            $query->orderBy($dateField, 'ASC');
            $query->orderBy('id', 'ASC');
            $query->limit(self::DISCOVERY_LIMIT + 1);
            $query->show('id,' . $dateField);
            while ($container = $query->fetch()) {
                $container->watchedOn = $container->{$dateField} ?? null;
                $candidates[] = $container;
            }
        }
        usort($candidates, function ($a, $b) {
            return (($a->watchedOn ?? '') <=> ($b->watchedOn ?? '')) ?: (($a->id ?? 0) <=> ($b->id ?? 0));
        });

        return array_slice($candidates, 0, self::DISCOVERY_LIMIT + 1);
    }


    /** Опитът на партидата от последното изпълнение; 1 - нови документи или изпълнение без партида. */
    private static function lastAttempt($task)
    {
        $session = ai_TaskEngine::getRun($task->lastSessionId ?? null);

        return $session->documentAttempt ?? 1;
    }


    /** Документите по филтъра на задачата, с достъпа на собственика. */
    private static function documentQuery($task, $dateField = null)
    {
        $query = doc_Containers::getQuery();
        ai_DialogExtras::restrictQuery($query);
        ai_ScheduledTaskWatches::applyFilter($query, $task, $dateField);
        aida_utility_DocumentSearch::applyFilters($query, array(
            'types' => keylist::toArray($task->watchDocTypes ?? ''),
            'folderIds' => keylist::toArray($task->watchFolders ?? ''),
            'search' => $task->watchSearch ?? null, 'authorId' => $task->watchAuthor ?? null,
            'state' => !empty($task->watchStates) ? explode(',', $task->watchStates) : null,
            'tags' => ai_ScheduledTasks::tagFilter($task->watchTags ?? null),
            'threadStart' => ($task->watchThreadStart ?? 'no') === 'yes',
        ), (int) ($task->ownerId ?? 0));
        if (($task->watchMode ?? 'new') === 'activated') $query->notIn('state', array('draft', 'pending', 'rejected', 'template'));

        return $query;
    }


    /** Чакащите документи по реда на постъпване. */
    private static function pendingQuery($taskId)
    {
        $query = ai_ScheduledTaskDocuments::getQuery();
        $query->where(array("#taskId = [#1#] AND #state = 'pending'", $taskId));
        $query->orderBy('docCreatedOn', 'ASC');
        $query->orderBy('containerId', 'ASC');

        return $query;
    }


    /** Записва новото състояние на документа от опашката. */
    private static function close($row, $state, $note = null)
    {
        $row->state = $state;
        if ($note !== null) $row->note = $note;
        $row->updatedOn = dt::now();
        ai_ScheduledTaskDocuments::save($row, 'state,attempts,note,sessionId,updatedOn');
    }


    /** Неуспешен опит: документът чака нов опит или след последния става неуспешен. */
    private static function countAttempt($row, $note)
    {
        $row->attempts = (int) ($row->attempts ?? 0) + 1;
        self::close($row, $row->attempts >= ai_ScheduledTaskDocuments::MAX_ATTEMPTS ? 'failed' : 'pending', $note);
    }


    /** Данните за промпта, причина за пропускане или null при техническа грешка. */
    private static function describe($container, $userId)
    {
        $id = (int) ($container->id ?? 0);
        if (!ai_DialogExtras::allowsContext(array('containerId' => $id))) return 'Папката на документа не е достъпна за Аида.';
        try {
            $doc = doc_Containers::getDocument($id);
            if (!$doc->haveRightFor('single', $userId)) return 'Собственикът няма достъп до документа.';
            $folder = doc_Folders::fetch((int) ($container->folderId ?? 0));
            if (!$folder || !doc_Folders::haveRightFor('single', $folder, $userId)) return 'Собственикът няма достъп до папката на документа.';

            return array('docHandle' => '#' . $doc->getHandle(),
                'title' => mb_substr(trim(strip_tags((string) ($doc->getDocumentRow()->title ?? ''))), 0, 240),
                'folderHandle' => '#' . doc_Folders::$folderAbbr . ($container->folderId ?? ''),
                'folderTitle' => mb_substr(trim(strip_tags((string) ($folder->title ?? ''))), 0, 160),
                'createdOn' => $container->createdOn ?? null);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            return null;
        }
    }


    /** Документите на партидата като данни. Недостъпните се пропускат; техническите грешки запазват възможността за нов опит. */
    public static function describeBatch($watch)
    {
        $items = array();
        foreach ($watch->documents ?? array() as $id => $container) {
            $item = self::describe($container, (int) ($watch->ownerId ?? 0));
            if (!is_array($item)) {
                if ($item === null) {
                    $watch->readErrors[$id] = 'Данните на документа не могат да бъдат прочетени.';
                } else {
                    $watch->skipped[$id] = $item;
                }
                unset($watch->documents[$id]);
                continue;
            }
            // Подаден на по-ранно изпълнение, включително след ръчен нов опит: може да е частично обработен.
            $row = $watch->rows[$id] ?? null;
            if (($watch->watchMode ?? 'new') === 'activated') $item['activatedOn'] = $row->docCreatedOn ?? null;
            if (!empty($row->sessionId)) {
                $item['offeredBefore'] = true;
                $problem = trim((string) ($row->note ?? ''));
                if ($problem !== '') $item['previousProblem'] = mb_substr($problem, 0, 500);
            }
            $items[] = $item;
        }

        return $items;
    }


    /** Подадените в промпта документи стават "в обработка" към сесията, а отделените - пропуснати. */
    public static function markOffered($task, $session, $watch)
    {
        $offered = $session->matchedDocuments;
        $skipped = (array) ($watch->skipped ?? array());
        $readErrors = (array) ($watch->readErrors ?? array());
        $ids = array_merge($offered, array_keys($skipped), array_keys($readErrors));
        if (!$ids) return;
        $query = ai_ScheduledTaskDocuments::getQuery();
        $query->where(array("#taskId = [#1#] AND #state = 'pending'", (int) ($task->id ?? 0)));
        $query->in('containerId', $ids);
        while ($row = $query->fetch()) {
            $id = (int) ($row->containerId ?? 0);
            if (in_array($id, $offered, true)) {
                $row->sessionId = $session->id ?? null;
                self::close($row, 'offered');
            } elseif (isset($readErrors[$id])) {
                if ((int) ($row->attempts ?? 0) === (int) ($watch->rows[$id]->attempts ?? 0)) {
                    self::countAttempt($row, $readErrors[$id]);
                }
            } else {
                self::close($row, 'skipped', $skipped[$id] ?? '');
            }
        }
    }


    /**
     * Отчита документите на приключило изпълнение; повторното извикване не променя нищо
     *
     * Успешното изпълнение приключва неотбелязаните; неуспешното им брои опит само след отговор от модела.
     * Спряното след стартиране изпълнение продължава да се брои като опит.
     * Изпълнение, което не е започнало, не е видяло документите - те чакат без нов опит.
     */
    public static function settle($task, $session, $run = null)
    {
        if (empty($session->documentBatch)) return;
        $completed = ($session->state ?? '') === 'completed';
        $started = $completed || !empty($session->startedOn);
        $failedBeforeResponse = $started && ($session->state ?? '') === 'failed'
            && !$session->answered;
        $query = ai_ScheduledTaskDocuments::getQuery();
        $query->where(array("#taskId = [#1#] AND #sessionId = [#2#] AND #state = 'offered'", (int) ($task->id ?? 0), (int) ($session->id ?? 0)));
        while ($row = $query->fetch()) {
            if ($completed) {
                self::close($row, 'done', '');
            } elseif (!self::usesQueue($task) || ($task->watchMode ?? 'changes') !== $session->watchMode) {
                self::close($row, 'skipped', 'Режимът на наблюдение на документите е променен.');
            } elseif (!$started || $failedBeforeResponse) {
                // Започналите опити пазят следата за възможна частична работа от по-ранно изпълнение.
                if (!$started) $row->sessionId = null;
                self::close($row, 'pending');
            } else {
                self::countAttempt($row, ($session->state ?? '') === 'cancelled' ? 'Изпълнението беше спряно.' : 'Изпълнението не завърши успешно.');
            }
        }
        self::notifyFailed($task, $run);
    }


    /** Едно бизнес известие за окончателно неуспешните документи, включително след недоставен предишен опит. */
    public static function notifyFailed($task, $run = null)
    {
        $query = ai_ScheduledTaskDocuments::getQuery();
        $query->where(array("#taskId = [#1#] AND #state = 'failed' AND #notifiedOn IS NULL", (int) ($task->id ?? 0)));
        $query->orderBy('docCreatedOn', 'ASC');
        $rows = $handles = array();
        while ($row = $query->fetch()) {
            $rows[] = $row;
            $handles[] = self::handle((int) ($row->containerId ?? 0));
        }
        $count = count($rows);
        if (!$count) return;
        $listed = implode(', ', array_slice($handles, 0, 10)) . ($count > 10 ? ' и още ' . ($count - 10) : '');
        $message = $count === 1
            ? "Документ {$listed} не беше обработен автоматично и изисква ръчна обработка. Подробностите са в задачата."
            : "{$count} документа не бяха обработени автоматично и изискват ръчна обработка: {$listed}. Подробностите са в задачата.";
        // Спряна задача не известява; документите се съобщават след пускането ѝ.
        if (!ai_ScheduledTasks::notifyOwner($task, $message, 'normal', $run->id ?? null, true)) return;
        $now = dt::now();
        foreach ($rows as $row) {
            $row->notifiedOn = $now;
            ai_ScheduledTaskDocuments::save($row, 'notifiedOn');
        }
    }


    /** Хендлърът на документа за известието. */
    private static function handle($containerId)
    {
        try {
            return '#' . doc_Containers::getDocument($containerId)->getHandle();
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return '№' . $containerId;
        }
    }


    /**
     * Резултатите, отбелязани от главната сесия по документите от нейната партида
     *
     * @param array $items - docHandle, outcome (done, retry, failed) и note
     *
     * @return array - recorded, ignored (docHandle и причина) и unmarked
     */
    public static function mark($task, $session, $items)
    {
        expect(is_array($items) && $items && count($items) <= self::BATCH_SIZE, 'Supply 1 to ' . self::BATCH_SIZE . ' items.');
        $taskId = (int) ($task->id ?? 0);
        $sessionId = (int) ($session->id ?? 0);
        $recorded = 0;
        $ignored = array();
        foreach ($items as $item) {
            $item = (array) $item;
            $handle = is_string($item['docHandle'] ?? null) ? trim($item['docHandle']) : '';
            $outcome = $item['outcome'] ?? null;
            if (!in_array($outcome, array('done', 'retry', 'failed'), true)) {
                $ignored[] = array('docHandle' => $handle, 'reason' => 'Unknown outcome.');
                continue;
            }
            try {
                $doc = $handle !== '' ? doc_Containers::getDocumentByHandle($handle) : false;
                $containerId = $doc ? (int) $doc->fetchField('containerId') : 0;
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                $containerId = 0;
            }
            $row = $containerId ? ai_ScheduledTaskDocuments::fetch(array('#taskId = [#1#] AND #containerId = [#2#]', $taskId, $containerId), '*', false) : null;
            $state = $outcome === 'retry' ? 'pending' : $outcome;
            $own = $row && (int) ($row->sessionId ?? 0) === $sessionId;
            if ($own && ($row->state ?? null) === $state) {
                $recorded++;
                continue;
            }
            if (!$own || !in_array($row->state ?? null, array('offered', 'pending'), true)) {
                $ignored[] = array('docHandle' => $handle, 'reason' => 'Not a document of this run\'s batch, or its outcome is already recorded.');
                continue;
            }
            $note = is_string($item['note'] ?? null) ? mb_substr(ai_DialogExtras::normalizeText(trim(strip_tags($item['note']))), 0, 500) : '';
            if ($outcome === 'done') {
                self::close($row, 'done', $note);
            } elseif (($row->state ?? null) === 'pending') {
                // Опитът вече е преброен от предишно retry в същото изпълнение.
                self::close($row, 'failed', $note);
            } elseif ($outcome === 'retry') {
                self::countAttempt($row, $note);
            } else {
                $row->attempts = (int) ($row->attempts ?? 0) + 1;
                self::close($row, 'failed', $note);
            }
            $recorded++;
        }

        return array('recorded' => $recorded, 'ignored' => $ignored,
            'unmarked' => ai_ScheduledTaskDocuments::count(array("#taskId = [#1#] AND #sessionId = [#2#] AND #state = 'offered'", $taskId, $sessionId)));
    }


    /** При смяна на режима чакащите документи не се обработват. */
    public static function skipPending($taskId, $note)
    {
        $query = ai_ScheduledTaskDocuments::getQuery();
        $query->where(array("#taskId = [#1#] AND #state = 'pending'", (int) $taskId));
        while ($row = $query->fetch()) self::close($row, 'skipped', $note);
    }
}
