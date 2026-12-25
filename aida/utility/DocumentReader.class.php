<?php


/**
 * Четене на документ: съдържанието и това, което екранът показва около него (раздели, етикети, папка, линия,
 * харесвания, връзки). Връща данни на части; подредбата в текст за модела е в smart (ai_toolbox_Documents).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentReader
{
    /** Колко минути се пази готовият текст */
    const CACHE_MINUTES = 1440;


    /** Видове експорт без файл: публичен линк и копиране в клипборда на браузъра */
    const SKIP_EXPORTS = array('export_Link', 'export_Clipboard');


    /** Времената на прочетените документи, ако извикващият подаде масив: обекти с marks (етап => hrtime), cache, document и sql */
    public static $traces = null;


    /** Времената на четения в момента документ */
    protected static $trace = null;


    /**
     * Прочита документа с правата на текущия потребител
     *
     * @param array $params  параметрите на documents.get, вече проверени по вид
     *
     * @return array данните или грешка (виж aida_Commands::error())
     */
    public static function read($params)
    {
        if (!is_array(self::$traces)) return self::readParts($params);

        self::$trace = (object) array('marks' => array('start' => hrtime(true)), 'cache' => 'none', 'sql' => self::getSqlTime());
        self::$traces[] = self::$trace;
        try {

            return self::readParts($params);
        } finally {
            self::mark('done');
            self::$trace->sqlEnd = self::getSqlTime();
            self::$trace = null;
        }
    }


    /**
     * Самото четене (виж read())
     */
    protected static function readParts($params)
    {
        $page = $params['page'] ?? 1;
        $perPage = $params['perPage'] ?? null;
        if ($page < 1 || ($perPage !== null && ($perPage < 1 || $perPage > 1000))) {

            return aida_Commands::error('invalid_params', 'page must be a positive integer; perPage must be an integer from 1 to 1000.');
        }
        $rowFilter = null;
        if (isset($params['rowFilter'])) {
            $rowFilter = self::normalizeRowFilter($params['rowFilter']);
            if (isset($rowFilter['error'])) return aida_Commands::error('invalid_params', $rowFilter['error']);
        }
        $tab = isset($params['tab']) ? trim($params['tab']) : null;
        if ($tab === '') return aida_Commands::error('invalid_params', 'tab must be a tab name listed by get_doc.');
        $withJobs = $params['withJobs'] ?? false;
        $withDocuments = $params['withDocuments'] ?? false;
        $fresh = $params['fresh'] ?? false;
        $withRelated = $params['withRelated'] ?? true;

        self::mark('resolve');
        $document = aida_utility_Handles::findDocument($params['docHandle']);
        if (is_array($document)) {

            return aida_Commands::error('unavailable', $document['error'], array_diff_key($document, array('error' => true)));
        }
        if (!$document) return aida_Commands::error('not_found', 'No document found with this handle');

        self::mark('rights');
        $cu = core_Users::getCurrent();
        if (!$document->haveRightFor('single', $cu)) return aida_Commands::error('forbidden', 'The user does not have access to the document');

        $mvc = $document->getInstance();
        $id = (int) $document->that;
        if (self::$trace) self::$trace->document = get_class($mvc) . '#' . $id;
        self::mark('validate');
        if ($rowFilter !== null && !($mvc instanceof frame2_Reports)) {

            return aida_Commands::error('invalid_params', 'rowFilter is available for reports (frame2_Reports) only; read other documents by page.');
        }
        if ($withDocuments && !($mvc instanceof trans_Lines)) {

            return aida_Commands::error('invalid_params', 'withDocuments is available for transport lines (trans_Lines) only.');
        }

        self::mark('fetch');
        $rec = $mvc->fetch($id, '*', false);
        self::mark('tabsTags');
        $tabs = aida_utility_DocumentContent::getTabs($mvc, $rec);
        // Таб извън разделите на документа е таб на детайл - проверява се след рендирането
        $detailTab = ($tab !== null && !array_key_exists($tab, $tabs));
        $tags = core_Packs::isInstalled('tags') ? self::getTagNames($document) : null;

        self::mark('version');
        $version = self::getVersion($document, $rec);
        // Документите в линията и разделите (обороти, доставено) се променят без версията, затова не се кешират
        $useCache = !$withDocuments && $tab === null;
        // Ключът е хеш: включва потребителя, а core_Cache скъсява дългите ключове
        $cacheKey = !$useCache ? null : md5("V1|{$rec->containerId}|" . $version . self::getOutsideVersion($mvc, $rec) . self::getSignatures($rec->containerId)
            . '|' . ($rec->lastRefreshed ?? '') . "|{$cu}|" . core_Lg::getCurrent() . "|{$page}|" . ($perPage ?? 'default')
            . '|' . md5(serialize($tags)) . ($rowFilter === null ? '' : '|' . md5(json_encode($rowFilter))) . ($withJobs ? '|jobs' : ''));
        self::mark('cache');
        $content = ($fresh || !$useCache) ? null : core_Cache::get('aidaDocument', $cacheKey);
        $cache = ($fresh || !$useCache) ? 'bypass' : (empty($content) ? 'miss' : 'hit');
        if (self::$trace) self::$trace->cache = $cache;
        if (empty($content)) {
            try {
                self::mark('prepare');
                $content = aida_utility_DocumentContent::render($mvc, $id, $page, $perPage, $rowFilter, $withJobs, true, $withDocuments, $tab, $detailTab, $rec, self::$trace);
            } catch (core_exception_Expect $e) {
                wp('AIDA_READ_ERR', $e);
                log_System::logErr('AIDA_READ_ERR:' . $e->getMessage());

                return aida_Commands::error('failed', 'A problem occurred while retrieving the information');
            }
            self::mark('store');
            // При нова версия [file=...] се променя, дори документът да не е редактиран.
            if ($useCache && stripos($content ?? '', '[file=') === false) core_Cache::set('aidaDocument', $cacheKey, $content, self::CACHE_MINUTES);
        }

        self::mark('metadata');
        $res = array('docHandle' => '#' . $document->getHandle(), 'class' => cls::getClassName($mvc), 'id' => $id,
            'containerId' => (int) ($rec->containerId ?? 0), 'version' => $version, 'cache' => $cache, 'content' => $content, 'tabs' => array());

        // Разделите не се виждат в текста: изброяват се, за да може да се поискат
        $shown = (!$detailTab && $tab !== null) ? $tab : key(array_diff_key($tabs, array('Expenses' => true, 'History' => true, 'Used' => true)));
        foreach ($tabs as $name => $caption) {
            $res['tabs'][] = array('name' => (string) $name, 'caption' => $caption, 'shown' => $name == $shown);
        }
        // Липсващ раздел (напр. Обороти без ceo/acc): ядрото показва изгледа по подразбиране
        if ($detailTab) {
            $detailTabs = aida_utility_DocumentContent::$lastDetailTabs->tabs ?? array();
            if (!array_key_exists($tab, $detailTabs)) {
                $res['missingTab'] = array('name' => $tab, 'available' => array_merge(array_keys($tabs), array_keys($detailTabs)));
            }
        }
        $res['tags'] = $tags;
        $res['folder'] = ($params['withFolder'] ?? true) ? self::getFolder($rec->folderId ?? null) : null;
        // Кой е активирал или контирал: създателят често не е същият човек
        $activatedBy = (int) ($rec->activatedBy ?? 0);
        $nick = (!empty($rec->activatedOn) && $activatedBy > 0) ? (string) core_Users::fetchField($activatedBy, 'nick') : '';
        $res['activated'] = $nick === '' ? null : array('by' => $nick, 'on' => $rec->activatedOn);
        $res['line'] = self::getLine($rec->lineId ?? null);
        // Харесването е реакция (често одобрение) и не мени версията, затова е извън кеша
        $res['likes'] = self::getThreadLikes($rec->threadId ?? null)[$rec->containerId ?? 0] ?? '';
        if ($withRelated) {
            $res['exports'] = array_map(function ($type) { return $type->title; }, self::getExportTypes($mvc, $id));
            $res['picture'] = $mvc instanceof cat_Products && aida_utility_Preview::productHtml($id) !== '';
            $res['later'] = self::getLaterInThread($rec->threadId ?? null, $rec->containerId ?? null);
        }
        if ($mvc instanceof cat_Products) {
            $res['product'] = array('name' => (string) ($rec->name ?? ''), 'nameEn' => (string) ($rec->nameEn ?? ''));
        }
        if ($mvc instanceof sales_Sales || $mvc instanceof purchase_Purchases) {
            // Листът на контрагента е до ценовата политика; извън кеша, защото не мени версията на сделката
            $res['listing'] = aida_utility_CustomerListing::getTerms($rec->contragentClassId ?? null, $rec->contragentId ?? null, $mvc instanceof purchase_Purchases);
        }
        // Извън кеша: реконтирането сменя статиите, без да сменя версията на документа
        if (!empty($params['withJournal'])) $res['journal'] = aida_utility_DocumentJournal::section($mvc, $id);

        self::mark('links');
        if ($withRelated) $res['links'] = aida_utility_DocumentLinks::section($mvc, $id);

        return $res;
    }


    /**
     * Версията на записа и контейнера му, без кеша на моделите
     *
     * @param core_ObjectReference $document
     * @param stdClass|null        $rec
     *
     * @return string
     */
    public static function getVersion($document, $rec = null)
    {
        $rec = $rec ?: $document->getInstance()->fetch($document->that, '*', false);
        $container = doc_Containers::fetch((int) $document->fetchField('containerId'), '*', false);

        return hash('sha256', serialize(array($rec, $container)));
    }


    /**
     * Свързани данни, които текстът показва, а промяната им не мени версията на документа
     */
    protected static function getOutsideVersion($mvc, $rec)
    {
        $res = '';
        // Таблицата с операциите на заданието се мени с отчетите им
        if ($mvc instanceof planning_Jobs) {
            $query = planning_Tasks::getQuery();
            $query->where(array("#originId = '[#1#]'", $rec->containerId));
            $query->XPR('lastModified', 'datetime', 'MAX(#modifiedOn)');
            $query->XPR('tasksCount', 'int', 'COUNT(#id)');
            $query->show('lastModified,tasksCount');
            $tasksRec = $query->fetch();
            $res = '|tasks:' . ($tasksRec->tasksCount ?? 0) . '|' . ($tasksRec->lastModified ?? '');
        }
        // Оттеглянето на разпределена ф-ра не мени версията на платежния документ
        if ($mvc->hasPlugin('deals_plg_SelectInvoicesToDocument') && !empty($rec->containerId)) {
            $states = array();
            foreach (deals_InvoicesToDocuments::getInvoiceArr($rec->containerId) as $invRec) {
                $states[$invRec->containerId] = doc_Containers::fetchField($invRec->containerId, 'state');
            }
            if ($states) $res .= '|invoices:' . md5(serialize($states));
        }

        return $res;
    }


    /**
     * Папката на документа, ако потребителят може да я види
     *
     * @param int|null $folderId
     *
     * @return array|null id, title, cover
     */
    public static function getFolder($folderId)
    {
        $folderId = (int) $folderId;
        if ($folderId <= 0) return null;
        try {
            $rec = doc_Folders::fetch($folderId, '*', false);
            if (!$rec || !doc_Folders::haveRightFor('single', $rec)) return null;

            return array('id' => $folderId, 'title' => aida_utility_Text::clean(strip_tags((string) cls::get('doc_Folders')->getVerbal($rec, 'title'))),
                'cover' => (string) doc_Folders::fetchCoverClassName($folderId));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return null;
        }
    }


    /**
     * Транспортната линия на документа: в текста му тя е без хендъл и състояние
     */
    protected static function getLine($lineId)
    {
        $lineId = (int) $lineId;
        $rec = $lineId > 0 ? trans_Lines::fetch($lineId) : null;
        if (!$rec) return null;

        $handle = trans_Lines::getHandle($lineId);
        $title = trans_Lines::getRecTitle($rec, false);
        if (substr($title, -strlen(' / ' . $handle)) === ' / ' . $handle) $title = substr($title, 0, -strlen(' / ' . $handle));

        return array('docHandle' => '#' . $handle, 'title' => $title, 'state' => $rec->state ?? '');
    }


    /**
     * Отпечатък на положените подписи на документа; празен без инсталиран gsign
     *
     * @param int $containerId
     *
     * @return string
     */
    public static function getSignatures($containerId)
    {
        if (!core_Packs::isInstalled('gsign') || !cls::load('gsign_DocumentSignatures', true)) {

            return '';
        }

        $values = array();
        $query = gsign_DocumentSignatures::getQuery();
        $query->where("#containerId = " . (int) $containerId);
        $query->orderBy('placeholder');
        $query->show('placeholder,signatureId,stamp');
        while ($sRec = $query->fetch()) {
            $values[$sRec->placeholder] = array($sRec->signatureId, $sRec->stamp);
        }

        return countR($values) ? hash('sha256', serialize($values)) : '';
    }


    /** Read outside the document-content cache: tags can change without modifiedOn changing. */
    public static function getTagNames($document)
    {
        $names = array();
        if (core_Packs::isInstalled('tags')) {
            foreach (tags_Logs::getTagsFor($document->getClassId(), $document->that ?? null) as $logId => $tag) {
                // Името като в availableTags, не преведеното за езика на сесията („Closed“ вместо „Приключено“)
                $tagId = tags_Logs::fetchField($logId, 'tagId');
                $stored = $tagId ? tags_Tags::fetchField($tagId, 'name') : null;
                $name = aida_utility_Text::clean((string) ($stored ?? $tag['name'] ?? ''));
                if ($name !== '') $names[$name] = $name;
            }
        }

        return array_values($names);
    }


    /**
     * Харесванията в нишката по документи, в реда на харесване
     *
     * @param int|null $threadId
     *
     * @return array containerId => "ник дата; ник дата"
     */
    public static function getThreadLikes($threadId): array
    {
        $res = array();
        if (empty($threadId)) return $res;

        $query = doc_Likes::getQuery();
        $query->where(array('#threadId = [#1#]', $threadId));
        $query->orderBy('createdOn', 'ASC');
        while ($rec = $query->fetch()) {
            $nick = (string) core_Users::fetchField($rec->createdBy, 'nick');
            if ($nick !== '') $res[$rec->containerId][] = "{$nick} {$rec->createdOn}";
        }

        return array_map(function ($likes) { return implode('; ', $likes); }, $res);
    }


    /**
     * Документите в нишката след даден документ: броят и най-новите
     *
     * Видимостта е като при get_thread: без оттеглените и само достъпните за потребителя.
     *
     * @param int|null $threadId
     * @param int|null $containerId  контейнерът на прочетения документ
     * @param int      $show         колко от най-новите да се изброят
     *
     * @return string  ред "Later in this thread: ..." или празен низ
     */
    public static function getLaterInThread($threadId, $containerId, $show = 3): string
    {
        if (empty($threadId) || empty($containerId)) return '';

        // Над тавана броят се дава приблизително, за да не се четат дълги нишки докрай
        $max = 20;
        $query = doc_Containers::getQuery();
        $query->where(array("#threadId = [#1#] AND #id > [#2#] AND #state != 'rejected'", $threadId, $containerId));
        $query->orderBy('id', 'DESC');
        $query->limit($max + 1);
        $count = 0;
        $beforeId = null;
        $latest = array();
        do {
            // Четем на порции, докато достигнем тавана само с достъпни документи.
            $batch = clone $query;
            if ($beforeId !== null) $batch->where(array('#id < [#1#]', $beforeId));
            $fetched = 0;
            while ($count <= $max && ($rec = $batch->fetch())) {
                $fetched++;
                $beforeId = (int) ($rec->id ?? 0);
                try {
                    $Doc = doc_Containers::getDocument($beforeId);
                    if (!$Doc->haveRightFor('single')) continue;
                    $count++;
                    if (count($latest) >= $show) continue;
                    $type = tr((string) ($Doc->getInstance()->singleTitle ?? ''));
                    $nick = (string) core_Users::fetchField($rec->createdBy ?? null, 'nick');
                    $latest[] = '#' . $Doc->getHandle() . ' (' . implode(', ', array_filter(array($type, $nick,
                        substr((string) ($rec->createdOn ?? ''), 0, 16), (string) ($rec->state ?? '')), 'strlen')) . ')';
                } catch (core_exception_Expect $e) {
                    continue;
                }
            }
        } while ($count <= $max && $fetched > $max);
        if (!$count) return '';
        $total = $count > $max ? "over {$max} documents" : ($count == 1 ? '1 document' : "{$count} documents");

        return "Later in this thread: {$total}; newest: " . implode('; ', $latest);
    }


    /**
     * Наличните видове експорт за документа
     *
     * @param core_Mvc $Doc
     * @param int      $id
     *
     * @return array ключ => (object) [clsId, title]
     */
    public static function getExportTypes($Doc, $id)
    {
        $res = array();
        if (!$Doc->haveRightFor('exportdoc', $id)) {

            return $res;
        }

        foreach (export_Export::getPossibleExports($Doc->getClassId(), $id) as $clsId => $title) {
            $className = core_Classes::getName($clsId);
            if (!$className || in_array($className, self::SKIP_EXPORTS, true)) {
                continue;
            }
            $key = strtolower(strpos($className, 'export_') === 0 ? substr($className, 7) : $className);
            $res[$key] = (object) array('clsId' => $clsId, 'title' => strip_tags(tr($title)));
        }

        // CSV на справките е отделен клас: кратък ключ, когато не се засича с export_Csv
        if (isset($res['frame2_csvexport']) && !isset($res['csv'])) {
            $res['csv'] = $res['frame2_csvexport'];
            unset($res['frame2_csvexport']);
        }

        return $res;
    }


    /**
     * Проверява и нормализира филтъра по редове на get_doc
     *
     * @param array $filter  {search: [...], column?: ...}
     *
     * @return array  ['search' => [...], 'column' => ...] или ['error' => ...]
     */
    protected static function normalizeRowFilter($filter)
    {
        if (!array_key_exists('search', $filter)) {
            return array('error' => 'rowFilter must be an object with "search": a list of terms; optional "column" names the header to match in.');
        }
        $terms = is_array($filter['search']) ? $filter['search'] : array($filter['search']);
        $clean = array();
        foreach ($terms as $term) {
            if (!is_scalar($term)) {
                return array('error' => 'rowFilter.search must contain strings.');
            }
            $term = trim((string) $term);
            if ($term !== '') {
                $clean[] = function_exists('mb_substr') ? mb_substr($term, 0, 200, 'UTF-8') : substr($term, 0, 200);
            }
        }
        if (!$clean || count($clean) > 100) {
            return array('error' => 'rowFilter.search needs between 1 and 100 non-empty terms.');
        }
        $res = array('search' => array_values(array_unique($clean)));
        $column = isset($filter['column']) && is_scalar($filter['column']) ? trim((string) $filter['column']) : '';
        if ($column !== '') {
            $res['column'] = function_exists('mb_substr') ? mb_substr($column, 0, 100, 'UTF-8') : substr($column, 0, 100);
        }

        return $res;
    }


    /** Времето в базата досега, в секунди */
    protected static function getSqlTime()
    {
        return core_Debug::$timers['DB::query()']->workingTime ?? 0;
    }


    protected static function mark($stage)
    {
        if (self::$trace) self::$trace->marks[$stage] = hrtime(true);
    }
}
