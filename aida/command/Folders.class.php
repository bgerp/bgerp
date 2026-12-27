<?php


/**
 * Команди за папките: търсене на папки, нишките в папка и корицата ѝ. Връщат данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Folders
{
    /** Полетата, които се връщат само при поискване */
    const FOLDER_EXTRA_FIELDS = array('inCharge', 'country', 'coverClass', 'coverId', 'allThreads', 'openThreads');
    const THREAD_EXTRA_FIELDS = array('author', 'subtitle', 'createdOn', 'documentCount');

    /** Кориците, от които doc_Folders извлича държава за език и търсене */
    const COUNTRY_COVERS = array('crm_Companies', 'crm_Persons');

    /** Най-много имена в едно търсене на папки и по колко папки за всяко */
    const MAX_SEARCHES = 30;
    const LIMIT_PER_SEARCH = 5;

    /** Колко минути се пазят редовете */
    const CACHE_MINUTES = 1440;


    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');
        $list = array('type' => 'array');

        return array(
            // search: няколко имена се търсят поотделно
            'folders.find' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('search' => $list, 'country' => $text, 'inCharge' => $text, 'state' => $text, 'modifiedFrom' => $text,
                        'modifiedTo' => $text, 'additionalColumns' => $list, 'limit' => $int, 'start' => $int),
                ),
            ),
            // maxSeconds: таван за заявката
            'folders.getThreads' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('folderHandle' => $text, 'search' => $text, 'type' => $text, 'author' => $text, 'state' => $text, 'modifiedFrom' => $text,
                        'modifiedTo' => $text, 'additionalColumns' => $list, 'limit' => $int, 'start' => $int, 'maxSeconds' => array('type' => 'number')),
                    'required'   => array('folderHandle'),
                ),
            ),
            'folders.getCover' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('folderHandle' => $text),
                    'required'   => array('folderHandle'),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        // Датите в текстовете са еднакви, който и да пита
        Mode::push('textDateFormat', 'Y-m-d');
        try {
            switch ($command) {
                case 'folders.find':
                    return $this->findFolders($args);
                case 'folders.getThreads':
                    return $this->getThreads($args);
                default:
                    $res = aida_utility_FolderCover::read($args['folderHandle']);
                    if (isset($res['error'])) return $res;
                    // Кои от видовете се четат като записи се знае само тук
                    aida_utility_TypeCatalog::$access = $context['types'] ?? array();
                    $res['readable'] = array();
                    foreach (array_unique(array_merge(array($res['class']), array_column($res['resources'] ?? array(), 'class'))) as $class) {
                        if (aida_utility_TypeCatalog::getRecordBlock($class) === null) $res['readable'][] = $class;
                    }

                    return $res;
            }
        } catch (aida_exception_Timeout $e) {

            return aida_Commands::error('unavailable', 'Database search timed out. Narrow the search and try again.', array('reason' => 'timeout', 'dbErrorCode' => $e->getCode()));
        } catch (core_exception_Expect $e) {
            wp('AIDA_FOLDERS_ERR', $e);
            log_System::logErr('AIDA_FOLDERS_ERR:' . $e->getMessage());

            return aida_Commands::error('failed', 'A problem occurred while retrieving the information');
        } finally {
            Mode::pop('textDateFormat');
        }
    }


    /**
     * Достъпните папки по последна активност, за всяко от търсените имена
     *
     * @return array филтрите и searches: term, keywords (нормализираните думи), folders
     */
    protected function findFolders($params)
    {
        $terms = array();
        foreach ($params['search'] ?? array() as $term) {
            if (!is_string($term)) return aida_Commands::error('invalid_params', 'search must be a string or a list of strings.');
            $term = trim($term);
            if ($term !== '' && !isset($terms[mb_strtolower($term)])) $terms[mb_strtolower($term)] = $term;
        }
        if (isset($params['search']) && !$terms) return aida_Commands::error('invalid_params', 'search: give at least one non-empty name.');
        if (count($terms) > self::MAX_SEARCHES) return aida_Commands::error('invalid_params', 'search: at most ' . self::MAX_SEARCHES . ' names at once.');
        if (count($terms) > 1 && !empty($params['start'])) return aida_Commands::error('invalid_params', 'start is not used with a list of names: page one name at a time.');

        $inCharge = aida_utility_UserNicks::resolveFilter($params['inCharge'] ?? null, 'inCharge');
        if (is_array($inCharge)) return aida_Commands::error('invalid_params', $inCharge['error']);
        $country = trim($params['country'] ?? '');
        $countryId = $country !== '' ? drdata_Countries::getIdByName($country) : null;
        if ($country !== '' && !$countryId) return aida_Commands::error('invalid_params', "Unknown country: '{$country}'. Use a two-letter ISO code or a country name.");
        $options = aida_utility_Query::normalizeListOptions($params, array_flip(self::FOLDER_EXTRA_FIELDS), cls::get('doc_Folders')->getFieldType('state')->options ?? array());
        if (isset($options['error'])) return aida_Commands::error('invalid_params', $options['error']);

        $fields = array_merge(array('handle', 'title', 'type', 'state', 'last'), $options['additionalColumns']);
        if ($countryId !== null) $fields[] = 'country';
        if ($inCharge !== null) $fields[] = 'inCharge';
        $options += array('countryId' => $countryId, 'inChargeId' => $inCharge, 'fields' => array_values(array_unique($fields)),
            'limit' => max(1, $params['limit'] ?? (count($terms) > 1 ? self::LIMIT_PER_SEARCH : 10)), 'start' => max(0, $params['start'] ?? 0));

        $searches = array();
        foreach ($terms ?: array('') as $term) {
            $keywords = $term === '' ? '' : plg_Search::normalizeText($term);
            $searches[] = array('term' => $term, 'keywords' => $keywords, 'folders' => $this->searchFolders($keywords, $options));
        }

        return array('fields' => $options['fields'], 'limit' => $options['limit'], 'start' => $options['start'], 'state' => $options['state'],
            'country' => $countryId === null ? null : drdata_Countries::getCountryName($countryId, 'en'), 'inCharge' => $inCharge === null ? null : core_Users::getNick($inCharge),
            'modifiedFrom' => $options['modifiedFrom'], 'modifiedTo' => $options['modifiedTo'], 'searches' => $searches);
    }


    /**
     * Папките за едно търсене
     */
    protected function searchFolders($keywords, $o)
    {
        $cu = core_Users::getCurrent();
        $query = cls::get('doc_Folders')->getQuery();
        aida_utility_Query::filterState($query, $o['state']);
        doc_Folders::restrictAccess($query, $cu, true);
        if (!empty($keywords)) aida_utility_Query::applySearch($keywords, $query);
        if ($o['inChargeId'] !== null) $query->where(array("#inCharge = '[#1#]'", $o['inChargeId']));
        if ($o['modifiedFrom'] !== null) $query->where(array("#last >= '[#1#]'", $o['modifiedFrom'] . ' 00:00:00'));
        // Без изричен период запазваме и празните папки, които още нямат последна активност.
        $lastCondition = $o['modifiedFrom'] === null && $o['modifiedTo'] === null ? "(#last <= '[#1#]' OR #last IS NULL)" : "#last <= '[#1#]'";
        $query->where(array($lastCondition, $o['modifiedTo'] !== null ? $o['modifiedTo'] . ' 23:59:59' : dt::now()));
        if ($o['countryId'] !== null) {
            $countryConditions = array();
            foreach (self::COUNTRY_COVERS as $coverClass) {
                $Cover = cls::get($coverClass);
                $coverClassId = (int) $Cover->getClassId();
                $countryQuery = $Cover->getQuery();
                $countryQuery->where(array("#country = '[#1#]'", $o['countryId']));
                $countryQuery->show('id');
                // Подзаявката запазва филтрирането преди страницирането без зареждане на всички контакти.
                $countryConditions[] = "(#coverClass = {$coverClassId} AND #coverId IN (" . $countryQuery->buildQuery() . '))';
            }
            $query->where('(' . implode(' OR ', $countryConditions) . ')');
        }
        $query->orderBy('#last=DESC,#id=DESC');
        $query->limit($o['limit']);
        if ($o['start']) $query->startFrom($o['start']);
        aida_utility_Query::readOnReplica($query);
        $recs = $query->fetchAll();
        if (!$recs) return array();

        $countries = array();
        if (in_array('country', $o['fields'], true)) {
            foreach ($recs as $rec) {
                $coverClass = cls::getClassName($rec->coverClass ?? null, true);
                if (in_array($coverClass, self::COUNTRY_COVERS, true)) $countries[$rec->id] = cls::get($coverClass)->fetchField($rec->coverId ?? null, 'country');
            }
        }
        // Достъпът и държавата са проверени и при готови редове
        $cacheKey = md5(serialize(array('V1', $cu, $o['fields'], $recs, $countries)));
        $rows = core_Cache::get('aidaFolders', $cacheKey);
        if (!empty($rows)) return $rows;
        $int = function ($value) { return $value === null ? null : (int) $value; };

        core_Lg::push('en');
        Mode::push('text', 'plain');
        try {
            $rows = $countryNames = array();
            foreach ($recs as $rec) {
                $Cover = cls::get($rec->coverClass ?? null);
                $countryId = $countries[$rec->id] ?? null;
                if ($countryId && !isset($countryNames[$countryId])) {
                    $country = drdata_Countries::fetch($countryId);
                    $countryNames[$countryId] = ($country->commonName ?? '') . ' (' . ($country->letterCode2 ?? '') . ')';
                }
                $rows[] = self::pick($o['fields'], array(
                    'handle' => doc_Folders::getHandle($rec->id),
                    'title' => (string) doc_Folders::getVerbal($rec, 'title'),
                    'type' => tr($Cover->singleTitle ?? $Cover->title ?? ''),
                    'state' => $rec->state ?? '',
                    'last' => $rec->last ?? null,
                    'inCharge' => core_Users::getNick($rec->inCharge ?? null),
                    'coverClass' => cls::getClassName($rec->coverClass ?? null, true),
                    'coverId' => $int($rec->coverId ?? null),
                    'allThreads' => $int($rec->allThreadsCnt ?? null),
                    'openThreads' => $int($rec->openThreadsCnt ?? null),
                    'country' => $countryNames[$countryId] ?? '',
                ));
            }
        } finally {
            Mode::pop('text');
            core_Lg::pop();
        }
        core_Cache::set('aidaFolders', $cacheKey, $rows, self::CACHE_MINUTES);

        return $rows;
    }


    /**
     * Достъпните нишки в папка по последна активност
     */
    protected function getThreads($params)
    {
        $handle = trim($params['folderHandle']);
        if ($handle === '') return aida_Commands::error('invalid_params', 'Missing parameter "folderHandle"');
        $folder = doc_Folders::getByHandle($handle);
        if (!is_object($folder)) return aida_Commands::error('not_found', 'Folder not found');
        $cu = core_Users::getCurrent();
        if (!doc_Folders::haveRightToObject($folder, $cu)) return aida_Commands::error('forbidden', 'The user does not have access to the folder');

        $type = trim($params['type'] ?? '');
        if ($type !== '' && !cls::load($type, true)) return aida_Commands::error('invalid_params', "Unknown document class: '{$type}'");
        $authorId = aida_utility_UserNicks::resolveFilter($params['author'] ?? null, 'author');
        if (is_array($authorId)) return aida_Commands::error('invalid_params', $authorId['error']);
        $options = aida_utility_Query::normalizeListOptions($params, array_flip(self::THREAD_EXTRA_FIELDS), cls::get('doc_Threads')->getFieldType('state')->options ?? array());
        if (isset($options['error'])) return aida_Commands::error('invalid_params', $options['error']);
        $search = trim($params['search'] ?? '');
        $limit = max(1, $params['limit'] ?? 10);
        $start = max(0, $params['start'] ?? 0);

        $query = doc_Threads::getQuery();
        $filter = (object) array('folderId' => $folder->id, 'search' => $search === '' ? null : $search, 'order' => 'recent');
        if ($type !== '') $filter->documentClassId = cls::get($type)->getClassId();
        doc_Threads::applyFilter($filter, $query);
        aida_utility_Query::filterState($query, $options['state']);
        if ($authorId !== null) $query->where(array("#createdBy = '[#1#]'", $authorId));
        if ($options['modifiedFrom'] !== null) $query->where(array("#last >= '[#1#]'", $options['modifiedFrom'] . ' 00:00:00'));
        $query->where(array("#last <= '[#1#]'", $options['modifiedTo'] !== null ? $options['modifiedTo'] . ' 23:59:59' : dt::now()));
        doc_Threads::restrictAccess($query, $cu, true);

        aida_utility_Query::readOnReplica($query, function () use ($query, $search, $limit, $start) {
            // Older bgERP versions keep the existing search until the shared optimizer is available.
            if (!empty($search) && method_exists('plg_Search', 'restrictToScope')) plg_Search::restrictToScope($query, 'searchContainerId');
            $query->limit($limit);
            if ($start) $query->startFrom($start);
            $query->select();
        }, $params['maxSeconds'] ?? null);
        // AfterRead, проверките и кеширането използват възстановената връзка.
        $recs = $query->fetchAll();

        $fields = array_merge(array('id', 'title', 'handle', 'type', 'state', 'last'), $options['additionalColumns']);
        if ($authorId !== null) $fields[] = 'author';
        $fields = array_values(array_unique($fields));

        return array('folderHandle' => $handle, 'folderTitle' => self::getFolderTitle($folder->id), 'fields' => $fields, 'limit' => $limit, 'start' => $start,
            'search' => $search === '' ? null : $search, 'type' => $type === '' ? null : $type, 'author' => $authorId === null ? null : core_Users::getNick($authorId),
            'state' => $options['state'], 'modifiedFrom' => $options['modifiedFrom'], 'modifiedTo' => $options['modifiedTo'],
            'threads' => $recs ? self::getThreadRows($recs, $fields, $cu) : array());
    }


    /**
     * Заглавието на папката
     */
    protected static function getFolderTitle($folderId)
    {
        core_Lg::push('en');
        Mode::push('text', 'plain');
        try {
            return aida_utility_Text::clean(doc_Folders::getTitleById($folderId));
        } finally {
            Mode::pop('text');
            core_Lg::pop();
        }
    }


    /**
     * Редовете за нишките, от кеша или наново. Достъпът вече е проверен
     */
    protected static function getThreadRows($recs, $fields, $cu)
    {
        $cacheKey = md5(serialize(array('V1', $cu, $fields, $recs)));
        $rows = core_Cache::get('aidaThreads', $cacheKey);
        if (!empty($rows)) return $rows;

        core_Lg::push('en');
        Mode::push('text', 'plain');
        try {
            $rows = array();
            foreach ($recs as $rec) {
                $values = array(
                    'id' => (int) $rec->id,
                    'title' => '',
                    'handle' => '',
                    'type' => !empty($rec->firstDocClass) ? cls::getClassName($rec->firstDocClass, true) : '',
                    'state' => $rec->state ?? '',
                    'last' => $rec->last ?? null,
                    'author' => core_Users::getNick($rec->createdBy ?? null),
                    'subtitle' => '',
                    'createdOn' => $rec->createdOn ?? null,
                    'documentCount' => isset($rec->allDocCnt) ? (int) $rec->allDocCnt : null,
                );
                try {
                    $document = doc_Containers::getDocument($rec->firstContainerId ?? doc_Threads::getFirstContainerId($rec->id));
                    $docRow = $document->getDocumentRow();
                    $values['handle'] = '#' . $document->getHandle();
                    $values['title'] = (string) ($docRow->title ?? '');
                    $values['subtitle'] = (string) ($docRow->subTitle ?? '');
                } catch (core_exception_Expect $e) {
                    $values['unreadable'] = true;
                }
                $rows[] = self::pick($fields, $values) + array_intersect_key($values, array('unreadable' => true));
            }
        } finally {
            Mode::pop('text');
            core_Lg::pop();
        }
        core_Cache::set('aidaThreads', $cacheKey, $rows, self::CACHE_MINUTES);

        return $rows;
    }


    /**
     * Само исканите полета, в реда на искането
     */
    protected static function pick($fields, $values)
    {
        $row = array();
        foreach ($fields as $field) $row[$field] = $values[$field];

        return $row;
    }
}
