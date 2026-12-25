<?php


/**
 * Четене на нишка на порции: документите ѝ по реда на създаване, всеки на части като в aida_utility_DocumentReader.
 * Съкращаването и подредбата в текст за модела са в smart (ai_utility_ThreadReader).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ThreadReader
{
    /** Колко минути се пази списъкът на документите в нишка */
    const SUMMARY_CACHE_MINUTES = 1440;


    /** Знаци и секунди за една порция, ако питащият не каже друго */
    const MAX_CHARS = 50000;
    const MAX_SECONDS = 25;


    /** Над толкова знака документът се показва съкратен, затова повече не се броят в порцията */
    const DOCUMENT_CHARS = 5000;


    /** Приблизително знаци за разделителя и редовете над текста (етикети, харесвания, активиране) */
    const HEADER_CHARS = 150;


    /** Функция, която получава всяка стъпка: при забавяне се вижда на кой документ е станало */
    public static $onStep = null;


    /**
     * Порция документи от нишката с правата на текущия потребител
     *
     * @param array $params параметрите на documents.getThread, вече проверени по вид
     *
     * @return array данните или грешка (виж aida_Commands::error())
     */
    public static function read($params)
    {
        $document = aida_utility_Handles::findDocument($params['docHandle']);
        if (is_array($document)) {

            return aida_Commands::error('unavailable', $document['error'], array_diff_key($document, array('error' => true)));
        }
        if (!$document) return aida_Commands::error('not_found', 'No document found with this handle');

        $thread = doc_Threads::fetch($document->fetchField('threadId'));
        if (!doc_Threads::haveRightFor('single', $thread)) return aida_Commands::error('forbidden', 'The user does not have access to the thread');

        $res = self::collect((int) $thread->id, $params, array('aida_utility_DocumentReader', 'read'));
        if (isset($res['error'])) return $res;

        return array('docHandle' => '#' . $document->getHandle(), 'thread' => array('id' => (int) $thread->id, 'state' => $thread->state ?? 'unknown',
            'folder' => aida_utility_DocumentReader::getFolder($thread->folderId ?? null))) + $res;
    }


    /**
     * Документите след курсора, докато се напълни порцията или свърши времето. Поне един достъпен
     * документ се чете и при пълна порция: само така се знае, че има какво да се продължи
     *
     * @param int      $threadId
     * @param array    $params
     * @param callable $readDocument
     *
     * @return array documents: данните от четенето и containerId; hidden => true, ако няма достъп; error, ако не се чете
     */
    public static function collect($threadId, $params, $readDocument)
    {
        $after = $params['afterContainerId'] ?? 0;
        $snapshot = $params['snapshotContainerId'] ?? 0;
        if ($after < 0 || $snapshot < 0) {

            return aida_Commands::error('invalid_params', 'Thread cursors must be non-negative integers returned by get_thread.');
        }
        // Границата пази четенето на порции от документите, добавени междувременно
        if (!$snapshot) {
            $query = self::getQuery($threadId);
            $query->orderBy('id', 'DESC');
            $query->limit(1);
            $last = $query->fetch();
            $snapshot = $last ? (int) $last->id : 0;
        }
        if ($after > $snapshot) return aida_Commands::error('invalid_params', 'The thread cursor is outside the snapshot.');

        $maxChars = $params['maxChars'] ?? self::MAX_CHARS;
        $maxSeconds = $params['maxSeconds'] ?? self::MAX_SECONDS;
        $res = array('documents' => array(), 'afterContainerId' => $after, 'snapshotContainerId' => $snapshot, 'more' => false, 'timeOver' => false);
        $args = array('perPage' => $params['perPage'] ?? null, 'withRelated' => false, 'withFolder' => $params['withFolder'] ?? false);
        $chars = 0;
        $started = microtime(true);
        $query = self::getQuery($threadId);
        $query->where(array('#id > [#1#] AND #id <= [#2#]', $after, $snapshot));
        $query->orderBy('id', 'ASC');
        while ($rec = $query->fetch()) {
            $res['timeOver'] = microtime(true) - $started >= $maxSeconds;
            if ($res['timeOver'] || ($chars && $chars >= $maxChars)) {
                $res['more'] = true;
                break;
            }
            $entry = self::readEntry($threadId, (int) $rec->id, $args, $readDocument);
            if (empty($entry['hidden'])) {
                $chars += self::HEADER_CHARS + min(self::DOCUMENT_CHARS, mb_strlen($entry['content'] ?? '', 'UTF-8'));
            }
            $res['documents'][] = $entry;
            $res['afterContainerId'] = (int) $rec->id;
        }

        return $res;
    }


    /**
     * Един документ от нишката; грешката при четенето му не спира останалите
     */
    protected static function readEntry($threadId, $containerId, $args, $readDocument)
    {
        $entry = array('containerId' => $containerId);
        $started = microtime(true);
        try {
            $document = doc_Containers::getDocument($containerId);
            if (!$document->haveRightFor('single')) return $entry + array('hidden' => true);

            $entry['docHandle'] = '#' . $document->getHandle();
            self::step("thread {$threadId} document {$entry['docHandle']}: start");
            $doc = call_user_func($readDocument, array('docHandle' => $entry['docHandle']) + $args);
            if (isset($doc['error'])) self::step("thread {$threadId} container {$containerId}: {$doc['error']['message']}");

            return $entry + $doc;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            self::step("thread {$threadId} container {$containerId}: " . $e->getMessage());

            return $entry + aida_Commands::error('failed', 'The document could not be read.');
        } finally {
            self::step("thread {$threadId} container {$containerId}: end after " . round(microtime(true) - $started, 3) . 's');
        }
    }


    /**
     * Нишката и документите в нея по реда на вкарване, с датите и харесванията
     *
     * @param array $params threadId или docHandle; headOnly: само самата нишка
     *
     * @return array thread (id, state, folder), title, documents, likes; или грешка
     */
    public static function getSummary($params)
    {
        $threadId = $params['threadId'] ?? null;
        $handle = trim($params['docHandle'] ?? '');
        // Нишката се взима от документа, за да не се налага моделът да познава ид-то ѝ
        if (!$threadId && $handle !== '') {
            $document = aida_utility_Handles::findDocument($handle);
            if (is_array($document)) return aida_Commands::error('unavailable', $document['error'], array_diff_key($document, array('error' => true)));
            if (!$document) return aida_Commands::error('not_found', 'No document found with this handle', array('param' => 'docHandle'));
            $threadId = $document->fetchField('threadId');
        }
        if (!$threadId) return aida_Commands::error('invalid_params', 'Missing parameter "threadId" or "docHandle"');

        // Без кеша на процеса: друг процес (напр. автоматика) може да е добавил документи в нишката
        $rec = doc_Threads::fetch($threadId, '*', false);
        if (!$rec) return aida_Commands::error('not_found', 'Thread not found');
        if (!doc_Threads::haveRightFor('single', $rec)) return aida_Commands::error('forbidden', 'The user does not have access to the thread');

        $res = array('thread' => array('id' => (int) $rec->id, 'state' => $rec->state ?? 'unknown', 'folder' => aida_utility_DocumentReader::getFolder($rec->folderId ?? null)));
        if (!empty($params['headOnly'])) return $res;

        Mode::push('textDateFormat', 'Y-m-d');
        try {
            $res += self::getDocumentRows($rec);
        } catch (core_exception_Expect $e) {
            wp('AIDA_THREAD_ERR', $e);
            log_System::logErr('AIDA_THREAD_ERR:' . $e->getMessage());

            return aida_Commands::error('failed', 'A problem occurred while retrieving the information');
        } finally {
            Mode::pop('textDateFormat');
        }

        // Харесванията не менят нишката, затова са извън кеша
        $res['likes'] = array();
        foreach (aida_utility_DocumentReader::getThreadLikes($rec->id) as $containerId => $likedBy) {
            try {
                $res['likes'][] = array('docHandle' => '#' . doc_Containers::getDocument($containerId)->getHandle(), 'likedBy' => $likedBy);
            } catch (core_exception_Expect $e) {
                continue;
            }
        }

        return $res;
    }


    /**
     * Заглавието на нишката и редовете за документите ѝ, от кеша или наново
     *
     * @return array title, documents
     */
    protected static function getDocumentRows($threadRec)
    {
        $cacheKey = md5(serialize(array('V1', $threadRec->id, $threadRec->last ?? null, core_Users::getCurrent(), core_Lg::getCurrent())));
        $res = core_Cache::get('aidaThreadSummary', $cacheKey);
        if (!empty($res)) return $res;

        $res = array('title' => aida_utility_Text::clean(doc_Threads::getThreadTitle($threadRec->id)), 'documents' => array());
        $query = doc_Containers::getQuery();
        $query->where(array('#threadId = [#1#]', $threadRec->id));
        $query->orderBy('id', 'ASC');
        Mode::push('text', 'plain');
        try {
            while ($rec = $query->fetch()) {
                try {
                    $document = doc_Containers::getDocument($rec->id);
                    $docRow = $document->getDocumentRow();
                    $row = array(
                        'docHandle' => '#' . $document->getHandle(),
                        'title'     => $docRow->title ?? '',
                        'subTitle'  => $docRow->subTitle ?? '',
                        'type'      => cls::getTitle($document->getInstance()),
                        'author'    => $docRow->author ?? '',
                        'state'     => $document->getVerbal('state'),
                        'createdOn' => $rec->createdOn ?? '',
                    );
                    $res['documents'][] = array_map(array('aida_utility_Text', 'clean'), $row);
                } catch (core_exception_Expect $e) {
                    $res['documents'][] = array('containerId' => (int) $rec->id, 'unreadable' => true);
                }
            }
        } finally {
            Mode::pop('text');
        }
        core_Cache::set('aidaThreadSummary', $cacheKey, $res, self::SUMMARY_CACHE_MINUTES);

        return $res;
    }


    /**
     * Документите в нишката без оттеглените
     */
    protected static function getQuery($threadId)
    {
        $query = doc_Containers::getQuery();
        $query->where(array("#threadId = [#1#] AND #state != 'rejected'", $threadId));

        return $query;
    }


    protected static function step($message)
    {
        if (self::$onStep) call_user_func(self::$onStep, $message);
    }
}
