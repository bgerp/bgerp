<?php


/**
 * Търсене на файлове по съдържание, тип и размер, като doc_Files/list: в една папка, в моите файлове или във всички папки.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FileSearch
{
    /**
     * До толкова файла в обхвата текстът се проверява ред по ред, без пълнотекстовия индекс,
     * който при често срещани думи обхожда файловете на цялата система (като doc_Threads::applyFilter)
     */
    const SMALL_SCOPE = 5000;


    /**
     * Максимален брой резултати на страница
     */
    const MAX_LIMIT = 50;


    /**
     * До колко съвпадения се брои точно на първата страница - над тях е „повече от“
     */
    const COUNT_LIMIT = 500;


    /**
     * При празен резултат: за толкова от най-новите файлове се проверява дали съдържанието им е търсено
     */
    const COVERAGE_FILES = 50;


    /**
     * Колко от нетърсените файлове се изброяват
     */
    const COVERAGE_LIST = 10;


    /**
     * Обхватите на търсенето
     */
    const SCOPES = array('folder', 'myFiles', 'allFolders');


    /**
     * Групите по тип => имената им във fileman_FileFilter
     */
    const TYPE_GROUPS = array('images' => 'Картинки', 'documents' => 'Документи', 'spreadsheets' => 'Таблици', 'presentations' => 'Презентации',
        'design' => 'Дизайн и чертежи', 'archives' => 'Архиви', 'media' => 'Видео и аудио', 'emails' => 'Имейли');


    /**
     * Търси файлове по думи от съдържанието им, по тип и по размер. Без думи - само по филтър и не във всички папки
     *
     * @param array $params search, scope, folderHandle, fileTypes, minSizeMb, maxSizeMb, limit, start, force
     *
     * @return array start, found, more, total (null, ако не е броено), totalIsMore и files; coverage, ако думите не са намерени; или грешка
     */
    public static function search($params)
    {
        $filter = self::getFilter($params);
        if (isset($filter['error'])) return $filter;
        $hasFilter = $filter['extensions'] !== null || $filter['min'] !== null || $filter['max'] !== null;

        $search = $params['search'] ?? array();
        if (!is_array($search) || count(array_filter($search, 'is_string')) !== count($search)) {

            return aida_Commands::error('invalid_params', 'Missing parameter "search".');
        }
        $search = trim(implode(' ', $search));
        if ($search === '' && !$hasFilter) {

            return aida_Commands::error('invalid_params', 'Missing parameter "search".');
        }
        $words = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY);

        // Късите и честите думи се търсят без индекса - допустими са само до дълга дума или в малък обхват
        $distinctive = false;
        foreach ($words as $word) {
            if ($word[0] !== '-' && !plg_Search::isStopWord(plg_Search::normalizeText($word))) {
                $distinctive = true;
            }
        }
        $tooCommon = aida_Commands::error('invalid_params', 'Short (under 4 letters) or very common keywords alone cannot be searched in this scope. Add a longer distinctive word (a name, code or specific term) or search one folder.');

        $folderHandle = $params['folderHandle'] ?? null;
        $folderHandle = trim($folderHandle ?? '');
        $scope = $params['scope'] ?? null;
        if ($scope === null || $scope === '') {
            $scope = $folderHandle !== '' ? 'folder' : null;
        }
        if (!in_array($scope, self::SCOPES, true)) {

            return aida_Commands::error('invalid_params', 'Choose the scope: folderHandle for one folder, or scope=myFiles.');
        }
        if (($scope === 'folder') !== ($folderHandle !== '')) {

            return aida_Commands::error('invalid_params', $scope === 'folder' ? 'scope=folder requires folderHandle.' : 'folderHandle is used only with scope=folder.');
        }

        if ($scope === 'allFolders' && $search === '') {

            return aida_Commands::error('invalid_params', 'scope=allFolders requires search keywords; type and size alone work in one folder or in myFiles.');
        }

        if ($scope === 'allFolders' && ($params['force'] ?? false) !== true) {

            return aida_Commands::error('invalid_params', 'Searching the files of all folders loads the system: narrow the scope or pass force=true.', array('reason' => 'wide_scope'));
        }

        $limit = min(self::MAX_LIMIT, max(1, (int) ($params['limit'] ?? 10)));
        $start = max(0, (int) ($params['start'] ?? 0));
        $cu = core_Users::getCurrent();
        // Писмата и HTML частите им са скрити, докато не се поискат (като в списъка „Файлове“)
        $showEmails = array_intersect($filter['extensions'] ?? array(), array('eml', 'html'));

        if ($scope === 'myFiles') {
            $query = fileman_Log::getQuery();
            $query->where(array("#userId = '[#1#]'", $cu));
            if (!$showEmails) $query->where("#fileName NOT LIKE '%.eml' AND #fileName NOT LIKE '%.html'");
            $query->dontUseFts = aida_utility_Query::isSmallScope('fileman_Log', array("#userId = '[#1#]'", $cu), self::SMALL_SCOPE);
            $query->orderBy('lastOn', 'DESC');
        } else {
            $query = doc_Files::getQuery();
            $query->where($showEmails ? "#show IN ('yes', 'isSearch')" : "#show = 'yes'");
            if ($scope === 'folder') {
                $folderRec = doc_Folders::getByHandle($folderHandle);
                if (empty($folderRec)) {

                    return aida_Commands::error('not_found', "No folder found with handle: {$folderHandle}");
                }
                if (!doc_Folders::haveRightToObject($folderRec, $cu)) {

                    return aida_Commands::error('forbidden', 'The user does not have access to the folder.');
                }
                $query->where(array("#folderId = '[#1#]'", $folderRec->id));
                $query->dontUseFts = aida_utility_Query::isSmallScope('doc_Files', array("#folderId = '[#1#]' AND #show = 'yes'", $folderRec->id), self::SMALL_SCOPE);
            }
            doc_Threads::restrictAccess($query, $cu);
            $query->orderBy('id', 'DESC');
        }

        // Нашите картинки от имейлите не са търсени файлове (като doc_Files::on_AfterPrepareListFilter)
        $ourImgArr = core_Permanent::get('ourImgEmailArr');
        if ($ourImgArr) {
            $query->notIn('dataId', $ourImgArr);
        }

        // Обхватът без думите - за отчета при празен резултат
        $scopeQuery = ($search !== '' && $scope !== 'allFolders' && $start == 0) ? clone $query : null;

        if ($search !== '') {
            $query->EXT('searchKeywords', 'fileman_Data', 'externalKey=dataId');
            if (!$distinctive && empty($query->dontUseFts)) {

                return $tooCommon;
            }
            aida_utility_Query::applySearch($search, $query, 'searchKeywords');
            if (!empty($query->isSlowQuery) && empty($query->dontUseFts)) {

                return $tooCommon;
            }
        }
        self::applyFilter($query, $filter, $scope);

        $countQuery = clone $query;
        $query->limit($limit + 1);
        $query->startFrom($start);
        $query->selectOnReplica();
        $recs = $query->fetchAll();
        // Общият брой - само на първата страница и само ако не се вижда целият резултат
        $total = null;
        if ($start == 0 && countR($recs) > $limit) {
            $total = self::countFiles($countQuery);
        }

        $more = countR($recs) > $limit;
        $recs = array_slice($recs, 0, $limit);

        $res = array('start' => $start, 'found' => countR($recs), 'more' => $more, 'total' => $total === null ? null : min($total, self::COUNT_LIMIT),
            'totalIsMore' => $total !== null && $total > self::COUNT_LIMIT, 'files' => self::getFiles($recs, $scope));
        if (!$recs && $scopeQuery) {
            self::applyFilter($scopeQuery, $filter, $scope);
            $res['coverage'] = self::getCoverage($scopeQuery, $scope);
        }

        return $res;
    }


    /**
     * Брой на файловете в заявката, най-много COUNT_LIMIT + 1
     */
    protected static function countFiles($query)
    {
        return $query->mvc->callOnReplica(function () use ($query) {

            return $query->count(null, self::COUNT_LIMIT + 1);
        });
    }


    /**
     * Какво е обхванало търсенето без резултат: без това липсата на думата не се различава от неизвлечен текст
     *
     * @param core_Query $query обхватът с филтрите, без думите
     * @param string     $scope
     *
     * @return array total, totalIsMore, newestOn, checked, unread (брой) и unreadFiles
     */
    protected static function getCoverage($query, $scope)
    {
        $countQuery = clone $query;
        $query->limit(self::COVERAGE_FILES);
        $query->selectOnReplica();
        $recs = $query->fetchAll();
        $total = countR($recs);
        if ($total >= self::COVERAGE_FILES) {
            $total = self::countFiles($countQuery);
        }

        $newestOn = null;
        if ($first = reset($recs)) {
            $newestOn = $scope === 'myFiles' ? ($first->lastOn ?? null) : doc_Containers::fetchField($first->containerId ?? null, 'createdOn');
        }

        $dataIds = array();
        foreach ($recs as $rec) {
            if (!empty($rec->dataId)) $dataIds[$rec->dataId] = $rec->dataId;
        }
        $read = self::getReadData($dataIds);
        $unread = array();
        foreach ($recs as $rec) {
            if (!isset($read[$rec->dataId ?? 0])) $unread[] = $rec;
        }

        return array('total' => min($total, self::COUNT_LIMIT), 'totalIsMore' => $total > self::COUNT_LIMIT, 'newestOn' => $newestOn ?: null,
            'checked' => countR($recs), 'unread' => countR($unread), 'unreadFiles' => self::getFiles(array_slice($unread, 0, self::COVERAGE_LIST), $scope));
    }


    /**
     * Данните, чиито ключови думи съдържат и текста. Преди обработката, и при файл без текст, в тях са само имената
     * (fileman_Data.processed не върши работа - вдига се преди самата обработка)
     *
     * @param array $dataIds
     *
     * @return array dataId => dataId
     */
    protected static function getReadData($dataIds)
    {
        if (!$dataIds) return array();

        $names = array();
        $query = fileman_Files::getQuery();
        $query->in('dataId', $dataIds);
        $query->show('dataId,name');
        while ($rec = $query->fetch()) {
            $names[$rec->dataId] = ($names[$rec->dataId] ?? '') . $rec->name . ' ';
        }

        $res = array();
        $query = fileman_Data::getQuery();
        $query->in('id', $dataIds);
        $query->XPR('keywordsLen', 'int', 'CHAR_LENGTH(TRIM(#searchKeywords))');
        $query->show('id,keywordsLen');
        while ($rec = $query->fetch()) {
            if ((int) ($rec->keywordsLen ?? 0) > strlen(plg_Search::normalizeText($names[$rec->id] ?? ''))) {
                $res[$rec->id] = $rec->id;
            }
        }

        return $res;
    }


    /**
     * Филтрите по тип и размер
     *
     * @param array $params
     *
     * @return array extensions (null - всички), min и max в байтове (null - без граница); или грешка
     */
    protected static function getFilter($params)
    {
        $res = array('extensions' => null, 'min' => null, 'max' => null);
        foreach (array('min' => 'minSizeMb', 'max' => 'maxSizeMb') as $key => $param) {
            $size = $params[$param] ?? null;
            if ($size === null) continue;
            if (!(is_int($size) || is_float($size)) || $size < 0 || $size > 1048576) {

                return aida_Commands::error('invalid_params', "{$param} must be a size in MB, 0 or more.");
            }
            $res[$key] = (int) round($size * 1048576);
        }
        if ($res['min'] !== null && $res['max'] !== null && $res['min'] > $res['max']) {

            return aida_Commands::error('invalid_params', 'minSizeMb must not exceed maxSizeMb.');
        }

        $types = aida_utility_Query::normalizeTextList($params['fileTypes'] ?? null, 'fileTypes');
        if (isset($types['error'])) return aida_Commands::error('invalid_params', $types['error']);
        if (!$types) return $res;
        // Класът е в bgerp от 26.12.2026
        if (!cls::load('fileman_FileFilter', true)) {

            return aida_Commands::error('unavailable', 'This bgERP version cannot filter files by type yet. Repeat without fileTypes and choose by extension.');
        }
        $extensions = array();
        foreach ($types as $type) {
            $type = strtolower($type);
            $isGroup = isset(self::TYPE_GROUPS[$type]);
            if (!$isGroup) $type = preg_replace('/^\*?\./', '', $type);
            $found = $isGroup || preg_match('/^[a-z0-9_$]{1,10}$/D', $type) ? fileman_FileFilter::getExtensions($isGroup ? self::TYPE_GROUPS[$type] : $type) : null;
            if (!$found) {

                return aida_Commands::error('invalid_params', 'fileTypes accepts extensions (pdf, dxf) and the groups ' . implode(', ', array_keys(self::TYPE_GROUPS)) . '.');
            }
            $extensions = array_merge($extensions, $found);
        }
        $res['extensions'] = array_values(array_unique($extensions));

        return $res;
    }


    /**
     * Добавя филтрите към заявката
     */
    protected static function applyFilter($query, $filter, $scope)
    {
        if ($filter['extensions'] !== null) fileman_FileFilter::apply($query, $filter['extensions'], null);
        if ($filter['min'] === null && $filter['max'] === null) return;

        // В журнала на потребителя размерът е в самия запис
        $field = 'fileSize';
        if ($scope !== 'myFiles') {
            $field = 'dataLen';
            $query->EXT($field, 'fileman_Data', 'externalName=fileLen,externalKey=dataId');
        }
        if ($filter['min'] !== null) $query->where("#{$field} >= {$filter['min']}");
        if ($filter['max'] !== null) $query->where("#{$field} <= {$filter['max']}");
    }


    /**
     * Намерените файлове с документите, към които са прикачени
     *
     * @param array  $recs  записи от doc_Files или fileman_Log
     * @param string $scope
     *
     * @return array fileHandle, name, marker, docHandle, title, folder
     */
    protected static function getFiles($recs, $scope)
    {
        $files = array();
        core_Lg::push('en');
        Mode::push('text', 'plain');
        try {
            foreach ($recs as $rec) {
                try {
                    $fRec = $scope === 'myFiles' ? fileman_Files::fetch($rec->fileId ?? null) : fileman_Files::fetchByFh($rec->fileHnd ?? null);
                    if (!$fRec || ($scope === 'myFiles' && !fileman_FileSafety::canProcess($fRec))) continue;
                } catch (fileman_exception_UnsafeFile $e) {
                    continue;
                }

                $name = str_replace(array('[', ']'), '', (string) ($fRec->name ?? ''));
                $file = array('fileHandle' => $fRec->fileHnd, 'name' => (string) ($fRec->name ?? ''), 'marker' => fileman_RichTextPlg::getLlmTag($fRec->fileHnd, $name, $fRec->fileLen ?? null, $fRec),
                    'docHandle' => '', 'title' => '', 'folder' => '');
                $containerId = $scope === 'myFiles' ? self::getAccessibleContainerId($fRec->fileHnd) : ($rec->containerId ?? null);
                if ($containerId) {
                    try {
                        $Doc = doc_Containers::getDocument($containerId);
                        $file['docHandle'] = '#' . $Doc->getHandle();
                        $file['title'] = (string) ($Doc->getDocumentRow()->title ?? '');
                        $file['folder'] = doc_Folders::getHandle($Doc->fetch()->folderId ?? null);
                    } catch (core_exception_Expect $e) {
                        // Файлът остава без документ
                    }
                }
                $files[] = $file;
            }
        } finally {
            Mode::pop('text');
            core_Lg::pop();
        }

        return $files;
    }


    /**
     * Последният достъпен документ, към който е прикачен файлът
     *
     * @param string $fh
     *
     * @return int|null
     */
    protected static function getAccessibleContainerId($fh)
    {
        $query = doc_Files::getQuery();
        $query->where("#show = 'yes'");
        $query->where(array("#fileHnd = '[#1#]'", $fh));
        $query->orderBy('id', 'DESC');
        $query->limit(5);
        while ($rec = $query->fetch()) {
            try {
                if ($rec->containerId && doc_Containers::getDocument($rec->containerId)->haveRightFor('single')) {

                    return $rec->containerId;
                }
            } catch (core_exception_Expect $e) {
                continue;
            }
        }

        return null;
    }
}
