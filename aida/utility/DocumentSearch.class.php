<?php


/**
 * Търсене на документи с правата на текущия потребител: филтрите, търсенето по думи и редовете на резултата.
 * Връща данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentSearch
{
    /** Полетата, които се връщат само при поискване */
    const EXTRA_FIELDS = array('threadTitle', 'author', 'createdOn', 'firstDocumentHandle', 'folderTitle', 'folderInCharge');


    /** До колко съвпадения се брои точно - над тях е „повече от“ */
    const COUNT_LIMIT = 1000;


    /** Колко минути се пазят редовете */
    const CACHE_MINUTES = 1440;


    /**
     * Търси документи
     *
     * @param array $params  параметрите на documents.search, вече проверени по вид
     * @param array $context throughAida: функция (заявка, поле, вид), която оставя документите, минали през Аида
     *
     * @return array данни, warning за твърде широко търсене или грешка (виж aida_Commands::error())
     */
    public static function search($params, $context = array())
    {
        $options = self::getOptions($params);
        if (isset($options['error'])) return aida_Commands::error('invalid_params', $options['error'], array_diff_key($options, array('error' => true)));
        $throughAida = $params['throughAida'] ?? null;
        if ($throughAida !== null && empty($context['throughAida'])) return aida_Commands::error('unavailable', 'throughAida is not available in this system.');

        try {
            return self::run($options, $throughAida === null ? null : function ($query) use ($context, $throughAida) {
                call_user_func($context['throughAida'], $query, 'id', $throughAida);
            });
        } catch (aida_exception_Timeout $e) {

            return aida_Commands::error('unavailable', 'Database search timed out. Narrow the search and try again.', array('reason' => 'timeout', 'dbErrorCode' => $e->getCode()));
        } catch (core_exception_Expect $e) {
            wp('AIDA_SEARCH_ERR', $e);
            log_System::logErr('AIDA_SEARCH_ERR:' . $e->getMessage());

            return aida_Commands::error('failed', 'A problem occurred while retrieving the information');
        }
    }


    /**
     * Проверява параметрите и намира записите зад хендълите и никовете
     *
     * @return array или array('error' => текст, ...)
     */
    protected static function getOptions($params)
    {
        $orderBy = $params['orderBy'] ?? 'modifiedDesc';
        if (!in_array($orderBy, array('modifiedDesc', 'createdAsc'), true)) {

            return array('error' => aida_Commands::name('documents.search') . ': orderBy must be modifiedDesc or createdAsc.');
        }
        $cu = core_Users::getCurrent();
        $tags = self::resolveTags($params['tags'] ?? null);
        if (isset($tags['error'])) return $tags;
        $filters = array(
            'sharedWith' => !empty($params['sharedWithMe']) ? $cu : null,
            'likedBy'    => !empty($params['likedByMe']) ? $cu : null,
            'tags'       => $tags,
        );
        $options = aida_utility_Query::normalizeListOptions($params, array_flip(self::EXTRA_FIELDS), doc_DocumentPlg::$stateArr, true);
        if (isset($options['error'])) return $options;
        $created = aida_utility_Query::normalizeDates($params, 'createdFrom', 'createdTo');
        if (isset($created['error'])) return $created;

        $type = !empty($params['type']) ? trim($params['type']) : null;
        if (!empty($type) && !cls::load($type, true)) return array('error' => "Unknown document class: '{$type}'");
        $valior = aida_utility_Query::normalizeDates($params, 'valiorFrom', 'valiorTo');
        if (isset($valior['error'])) return $valior;
        if ($valior['valiorFrom'] !== null || $valior['valiorTo'] !== null) {
            $Doc = !empty($type) ? cls::get($type) : null;
            $valiorFld = $Doc->valiorFld ?? null;
            if (empty($valiorFld) || !$Doc->getField($valiorFld, false)) {

                return array('error' => 'valiorFrom/valiorTo need a type whose documents have a valior.');
            }
            $filters['valior'] = array('class' => $Doc->className, 'field' => $valiorFld, 'from' => $valior['valiorFrom'], 'to' => $valior['valiorTo']);
        }

        $throughAida = $params['throughAida'] ?? null;
        if ($throughAida !== null && !in_array($throughAida, array('created', 'modified', 'any'), true)) {

            return array('error' => 'throughAida must be created, modified or any.');
        }
        $authorId = aida_utility_UserNicks::resolveFilter(empty($params['author']) ? null : $params['author'], 'author');
        if (is_array($authorId)) return $authorId;

        $folderHandles = aida_utility_Query::normalizeTextList($params['folderHandle'] ?? null, 'folderHandle');
        if (isset($folderHandles['error'])) return $folderHandles;
        $folderIds = array();
        foreach ($folderHandles as $folderHandle) {
            $folderRec = doc_Folders::getByHandle($folderHandle);
            if (!$folderRec) return array('error' => "No folder found with handle: {$folderHandle}");
            if (is_object($folderRec) && !empty($folderRec->id)) $folderIds[$folderRec->id] = $folderRec->id;
        }

        // Късите думи се допускат: plg_Search ги проверява след индекса или в тесния обхват
        $search = !empty($params['search']) ? trim($params['search']) : null;

        return array('cu' => $cu, 'typeId' => !empty($type) ? cls::get($type)->getClassId() : null, 'authorId' => $authorId,
            'folderIds' => array_values($folderIds), 'search' => empty($search) ? null : $search,
            'page' => max(0, $params['page'] ?? 0), 'itemsPerPage' => max(1, ($params['itemsPerPage'] ?? 0) ?: 10),
            'oldestFirst' => $orderBy === 'createdAsc', 'countByYear' => !empty($params['countByYear']), 'force' => !empty($params['force']),
            'requireScope' => !empty($params['requireScope']), 'maxSeconds' => $params['maxSeconds'] ?? null,
            'filters' => array_filter($filters)) + $options + $created;
    }


    /**
     * Самото търсене с намерените стойности на филтрите
     *
     * @param array         $o        от getOptions()
     * @param callable|null $restrict допълнително ограничение на заявката
     */
    protected static function run($o, $restrict)
    {
        $query = doc_Containers::getQuery();
        if ($o['modifiedFrom'] !== null) {
            $query->where(array("#modifiedOn >= '[#1#]'", $o['modifiedFrom'] . ' 00:00:00'));
        }
        $query->where(array("#modifiedOn <= '[#1#]'", $o['modifiedTo'] !== null ? $o['modifiedTo'] . ' 23:59:59' : dt::now()));
        if ($o['createdFrom'] !== null) {
            $query->where(array("#createdOn >= '[#1#]'", $o['createdFrom'] . ' 00:00:00'));
        }
        if ($o['createdTo'] !== null) {
            $query->where(array("#createdOn <= '[#1#]'", $o['createdTo'] . ' 23:59:59'));
        }
        if ($restrict) $restrict($query);
        $hasPeriod = $o['modifiedFrom'] !== null || $o['modifiedTo'] !== null || $o['createdFrom'] !== null || $o['createdTo'] !== null;
        self::applyFilters($query, array('types' => $o['typeId'], 'authorId' => $o['authorId'], 'folderIds' => $o['folderIds'],
            'search' => $o['search'], 'state' => $o['state']) + $o['filters'], $o['cu']);

        // Като в doc_Search: изричен период, автор или папка ограничават общото търсене.
        if (empty($o['authorId']) && empty($o['folderIds']) && !$hasPeriod && !$restrict && !$o['filters']) {
            // Само къси/чести думи без обхват обхождат целия текст - force не го разрешава
            if (!empty($query->isSlowQuery)) {

                return array('warning' => 'Every keyword is short (under 4 letters) or very common, so this search would scan all documents. Add a longer distinctive keyword, or narrow it with folderHandle, author, modifiedFrom/modifiedTo or createdFrom/createdTo; force=true does not run it.', 'reason' => 'short_keywords');
            }
            if (!$o['force'] && empty($o['search']) && (!empty($o['typeId']) || $o['requireScope']) && aida_utility_Query::isBigTable($query)) {

                return array('warning' => 'This search is too broad and may be slow. Add more keywords or filter by modification or creation date, author or folder. To run it anyway, repeat with force=true.', 'reason' => 'too_broad');
            }
        }

        // Пакетът може да е качен преди версията на ядрото с общия оптимизатор
        if (!empty($o['search']) && method_exists('plg_Search', 'restrictToScope') && (!empty($o['folderIds']) || $o['filters']
            || ((!empty($o['typeId']) || !empty($o['authorId'])) && $hasPeriod))) {
            aida_utility_Query::readOnReplica($query, function () use ($query) {
                plg_Search::restrictToScope($query);
            }, $o['maxSeconds']);
        }
        if ($o['countByYear']) return array('years' => self::countByYear($query, $o['maxSeconds']));

        $page = $o['page'];
        $itemsPerPage = $o['itemsPerPage'];
        $countQuery = clone $query;
        // Сортиране по последна промяна (като doc_Search)
        $query->orderBy($o['oldestFirst'] ? '#createdOn=ASC,#id=ASC' : '#modifiedOn=DESC,#id=DESC');
        // С MATCH базата чете и сортира всички съвпадения и за една страница: първата взема и редовете до тавана
        // на броя, вместо отделно преброяване да ги прочете втори път (bags: 10 s)
        $countLimit = empty($page) && preg_grep('/\bMATCH\s*\(/i', (array) ($query->where ?? array()))
            ? max($itemsPerPage, self::COUNT_LIMIT) + 1 : null;
        // Следващите страници вземат един ред повече, вместо да броят
        $query->limit($countLimit ?? ($itemsPerPage + ($page > 0 ? 1 : 0)));
        $query->startFrom($page * $itemsPerPage);
        aida_utility_Query::readOnReplica($query, null, $o['maxSeconds']);
        $recs = $query->fetchAll();
        $total = null;
        if ($countLimit || $page > 0) {
            $total = countR($recs);
            $recs = array_slice($recs, 0, $itemsPerPage, true);
        }

        $fields = array('docHandle', 'title', 'modifiedOn', 'state', 'folderHandle', 'threadId');
        $fields = array_merge($fields, $o['additionalColumns']);
        if ($o['oldestFirst']) $fields[] = 'createdOn';
        if (!empty($o['authorId'])) $fields[] = 'author';
        if (!empty($o['typeId'])) $fields[] = 'type';
        if (!empty($o['filters']['valior'])) $fields[] = 'valior';
        $fields = array_values(array_unique($fields));
        $res = array('documents' => array(), 'fields' => $fields, 'page' => $page, 'itemsPerPage' => $itemsPerPage, 'total' => 0, 'moreThanTotal' => false, 'nextPage' => null);
        if (!countR($recs)) return $res;

        $shown = countR($recs);
        if ($page > 0) {
            $res['total'] = null;
            $res['nextPage'] = $total > $shown ? $page + 1 : null;
        } else {
            if ($total === null) {
                $total = $shown < $itemsPerPage ? $shown : aida_utility_Query::readOnReplica($countQuery, function () use ($countQuery) {

                    return $countQuery->count(null, self::COUNT_LIMIT + 1);
                }, $o['maxSeconds']);
            }
            $res['total'] = $total > $shown ? min($total, self::COUNT_LIMIT) : $shown;
            $res['moreThanTotal'] = $total > $shown && $total > self::COUNT_LIMIT;
            $res['nextPage'] = $total > $shown ? 1 : null;
        }
        $res['documents'] = self::getRows($recs, $fields, $o);

        return $res;
    }


    /**
     * Редовете с исканите полета, от кеша или наново
     */
    protected static function getRows($recs, $fields, $o)
    {
        // Папките се четат преди кеша, за да го обезсилят смяна на заглавие или отговорник
        $folderRecs = array();
        if (array_intersect(array('folderTitle', 'folderInCharge'), $fields)) {
            foreach (array_unique(arr::extractValuesFromArray($recs, 'folderId')) as $folderId) {
                $folderRec = $folderId ? doc_Folders::fetch($folderId) : null;
                if (is_object($folderRec)) $folderRecs[$folderId] = $folderRec;
            }
        }
        $cacheKey = md5(serialize(array('V1', $o, $fields, array_keys($recs), max(arr::extractValuesFromArray($recs, 'modifiedOn')), $folderRecs)));
        $rows = core_Cache::get('aidaDocSearch', $cacheKey);
        if (!empty($rows)) return $rows;

        $rows = array();
        core_Lg::push('en');
        Mode::push('text', 'plain');
        try {
            $threads = self::getThreads($recs, $fields);
            foreach ($recs as $rec) {
                try {
                    $Doc = doc_Containers::getDocument($rec->id ?? null);
                    $docRow = $Doc->getDocumentRow();
                    $threadId = $rec->threadId ?? null;
                    $folderRec = $folderRecs[$rec->folderId ?? null] ?? null;
                    $values = array(
                        'docHandle' => '#' . $Doc->getHandle(),
                        'title' => $docRow->title ?? '',
                        'modifiedOn' => $rec->modifiedOn ?? null,
                        'state' => $rec->state ?? '',
                        'folderHandle' => doc_Folders::getHandle($rec->folderId ?? null),
                        'threadId' => $threadId,
                        'type' => $o['typeId'] ? cls::getClassName($o['typeId'], true) : null,
                        'author' => $docRow->author ?? '',
                        'createdOn' => $rec->createdOn ?? null,
                        'valior' => substr((string) ($rec->docValior ?? ''), 0, 10),
                        'threadTitle' => $threads[$threadId]['title'] ?? '',
                        'firstDocumentHandle' => $threads[$threadId]['handle'] ?? '',
                        'folderTitle' => $folderRec && in_array('folderTitle', $fields, true) ? doc_Folders::getVerbal($folderRec, 'title') : '',
                        'folderInCharge' => $folderRec && !empty($folderRec->inCharge) ? core_Users::getNick($folderRec->inCharge) : '',
                    );
                    $row = array();
                    foreach ($fields as $field) $row[$field] = is_object($values[$field]) ? (string) $values[$field] : $values[$field];
                } catch (core_exception_Expect $e) {
                    self::rethrowTimeout($e);
                    $row = array('containerId' => $rec->id ?? null, 'unreadable' => true);
                }
                $rows[] = $row;
            }
        } finally {
            Mode::pop('text');
            core_Lg::pop();
        }
        core_Cache::set('aidaDocSearch', $cacheKey, $rows, self::CACHE_MINUTES);

        return $rows;
    }


    /**
     * Заглавието и първият документ на нишките, ако са поискани
     */
    protected static function getThreads($recs, $fields)
    {
        $res = array();
        if (!array_intersect(array('threadTitle', 'firstDocumentHandle'), $fields)) return $res;

        foreach (array_unique(arr::extractValuesFromArray($recs, 'threadId')) as $threadId) {
            try {
                $firstDoc = doc_Containers::getDocument(doc_Threads::getFirstContainerId($threadId));
                if (in_array('firstDocumentHandle', $fields, true)) $res[$threadId]['handle'] = '#' . $firstDoc->getHandle();
                if (in_array('threadTitle', $fields, true)) $res[$threadId]['title'] = $firstDoc->getDocumentRow()->title ?? '';
            } catch (core_exception_Expect $e) {
                self::rethrowTimeout($e);
                continue;
            }
        }

        return $res;
    }


    /** Прекъсната заявка не е липсващ документ. Не я повтаряме за всеки ред и не кешираме непълен резултат. */
    protected static function rethrowTimeout($e)
    {
        $code = aida_utility_Handles::getTimeoutCode($e);
        if ($code !== null) throw new aida_exception_Timeout($e->getMessage(), $code, $e);
    }


    /**
     * Броят на намерените документи по година на последна промяна, от последната
     *
     * @return array година => брой
     */
    protected static function countByYear($query, $maxSeconds)
    {
        $query->XPR('year', 'int', 'YEAR(#modifiedOn)');
        $query->XPR('cnt', 'int', 'COUNT(*)');
        $query->groupBy('year');
        $query->orderBy('year', 'DESC');
        $query->show('year,cnt');
        aida_utility_Query::readOnReplica($query, null, $maxSeconds);
        $res = array();
        while ($rec = $query->fetch()) $res[(int) ($rec->year ?? 0)] = (int) ($rec->cnt ?? 0);

        return $res;
    }


    /**
     * Филтрите на търсенето върху заявка към doc_Containers, с достъпа на потребителя
     *
     * @param core_Query $query
     * @param array      $filters types (id или списък id на класове), authorId, folderIds, search, state,
     *                            sharedWith/likedBy (id на потребител), tags (id на таг => common/personal),
     *                            threadStart (само документите, с които започва нишка),
     *                            valior (class, field, from, to - вальор на документите от един клас)
     * @param int|null   $cu      потребителят, чийто достъп ограничава резултата
     */
    public static function applyFilters($query, $filters, $cu)
    {
        aida_utility_Query::filterState($query, $filters['state'] ?? null);
        if (!empty($filters['types'])) {
            aida_utility_Query::whereFieldIn($query, 'docClass', $filters['types']);
        }
        if (!empty($filters['threadStart'])) {
            // Първият документ на нова нишка се записва чак при shutdown на заявката, която я създава
            $query->EXT('threadFirstContainerId', 'doc_Threads', 'externalName=firstContainerId,externalKey=threadId');
            $query->where('(#threadFirstContainerId IS NULL OR #threadFirstContainerId = #id)');
        }
        if (!empty($filters['authorId'])) {
            $query->where(array("#createdBy = '[#1#]'", $filters['authorId']));
        }
        if (!empty($filters['folderIds'])) {
            aida_utility_Query::whereFieldIn($query, 'folderId', $filters['folderIds']);
        }
        // Като „Споделени с мен“ в doc_Search
        if (!empty($filters['sharedWith'])) {
            $query->EXT('sharedWithUser', 'doc_ThreadUsers', 'externalName=userId, remoteKey=containerId');
            $query->EXT('sharedRelation', 'doc_ThreadUsers', 'externalName=relation, remoteKey=containerId');
            $query->where(array("#sharedWithUser = '[#1#]' AND #sharedRelation = 'shared'", $filters['sharedWith']));
        }
        if (!empty($filters['likedBy'])) {
            $query->EXT('likedByUser', 'doc_Likes', 'externalName=createdBy, remoteKey=containerId');
            $query->where(array("#likedByUser = '[#1#]'", $filters['likedBy']));
        }
        if (!empty($filters['tags'])) {
            self::restrictToTags($query, $filters['tags'], $cu);
        }
        // Вальорът е в таблицата на документа, затова е само за един клас
        if (!empty($filters['valior'])) {
            $valior = $filters['valior'];
            $query->EXT('docValior', $valior['class'], "externalName={$valior['field']},externalKey=docId");
            if (!empty($valior['from'])) {
                $query->where(array("#docValior >= '[#1#]'", $valior['from']));
            }
            if (!empty($valior['to'])) {
                $query->where(array("#docValior <= '[#1#] 23:59:59'", $valior['to']));
            }
        }
        doc_Threads::restrictAccess($query, $cu);

        // Preserve query syntax; plg_Search normalizes each parsed term.
        if (!empty($filters['search'])) {
            aida_utility_Query::applySearch($filters['search'], $query);
        }
    }


    /**
     * Документите с някой от таговете; личните - само поставените от потребителя (като tags_Logs)
     *
     * Подзаявка, а не EXT: документ с няколко от таговете иначе се повтаря в резултата и броя.
     *
     * @param core_Query $query
     * @param array      $tags  id на таг => common/personal
     * @param int|null   $cu
     */
    protected static function restrictToTags($query, $tags, $cu)
    {
        $tagField = '`' . str::phpToMysqlName('tagId') . '`';
        $common = $personal = array();
        foreach ($tags as $tagId => $type) {
            if ($type === 'personal') {
                $personal[] = (int) $tagId;
            } else {
                $common[] = (int) $tagId;
            }
        }
        $or = array();
        if ($common) {
            $or[] = "{$tagField} IN (" . implode(',', $common) . ')';
        }
        if ($personal) {
            $or[] = "({$tagField} IN (" . implode(',', $personal) . ') AND `' . str::phpToMysqlName('createdBy') . '` = ' . (int) $cu . ')';
        }
        $table = cls::get('tags_Logs')->dbTableName ?? 'tags_logs';
        $query->where('#id IN (SELECT `' . str::phpToMysqlName('containerId') . "` FROM `{$table}` WHERE " . implode(' OR ', $or) . ')');
    }


    /**
     * Таговете по запазените им имена, както ги показва documents.get
     *
     * @param mixed $value
     *
     * @return array id на таг => тип (common/personal) или array('error' => ...)
     */
    protected static function resolveTags($value)
    {
        $names = aida_utility_Query::normalizeTextList($value, 'tags');
        if (isset($names['error']) || !$names) return $names;
        if (!core_Packs::isInstalled('tags')) {

            return array('error' => 'Tags are not available in this system.');
        }

        // Таговете са малко; колоната е utf8mb4_bin, а името може да дойде с друг регистър
        $byName = $byLower = $available = array();
        $query = tags_Tags::getQuery();
        $query->orderBy('name', 'ASC');
        $query->show('name,type,state');
        while ($rec = $query->fetch()) {
            $tagName = (string) ($rec->name ?? '');
            $byName[$tagName] = $rec;
            $byLower[mb_strtolower($tagName)][] = $rec;
            if (($rec->state ?? null) === 'active') $available[] = $tagName;
        }

        $tags = array();
        foreach ($names as $name) {
            $sameLower = $byLower[mb_strtolower($name)] ?? array();
            $tagRec = $byName[$name] ?? (count($sameLower) === 1 ? reset($sameLower) : null);
            if (!$tagRec) {

                return array('error' => "No tag named '{$name}'.", 'availableTags' => $available);
            }
            $tags[(int) ($tagRec->id ?? 0)] = $tagRec->type ?? 'common';
        }

        return $tags;
    }
}
