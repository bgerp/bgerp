<?php


/**
 * Файловете на продукта (prodfiles_Files): списък, записване, генериране, пращане към машина и вземане от нея
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ProductFiles
{
    /** Действията при промяна */
    protected static $actions = array('register', 'activate', 'reject', 'restore', 'generate', 'send', 'archive');


    /** Функция, която познава рисунките по хендлъра им, или null */
    protected static $isDrawing;


    /**
     * @param array         $params    docHandle или file; при промяна и action с параметрите му
     * @param bool          $change
     * @param callable|null $isDrawing
     *
     * @return array данните или error и reason
     */
    public static function run($params, $change, $isDrawing = null)
    {
        if (!prodfiles_Files::isEnabled()) return array('error' => 'The production files are not in use yet.', 'reason' => 'not_available');
        self::$isDrawing = $isDrawing;

        return $change ? self::changeFile($params) : self::listFiles($params);
    }


    /**
     * Документът на файловете: по хендлъра му или по негов файл, с проверка, че потребителят го вижда
     *
     * @param array $params - docHandle, source или file
     *
     * @return array - [classId, objectId, '#Art403'] или ['error', 'code']
     */
    protected static function getFilesDocument($params)
    {
        $handle = trim((string) ($params['docHandle'] ?? ''));
        if ($handle !== '') {
            $doc = prodfiles_Files::getDocumentByHandle($handle);
            if (!$doc) {

                return array('error' => "No document {$handle} was found.", 'reason' => 'unknown_document');
            }
        } else {
            // Документът на регистриран файл: източникът на записвания или самият той
            $rec = null;
            foreach (array('source', 'file') as $key) {
                $rec = $rec ?: prodfiles_Files::getByFh($params[$key] ?? '');
            }
            if (!$rec) {

                return array('error' => 'Give docHandle, or a file handle of a file registered among the production files of a document.', 'reason' => 'not_registered');
            }
            $doc = array($rec->classId, $rec->objectId);
        }
        $mvc = cls::load($doc[0], true) ? cls::get($doc[0]) : null;
        $docRec = $mvc ? $mvc->fetch($doc[1]) : null;
        if (!$docRec || !$mvc->haveRightFor('single', $docRec)) {

            return array('error' => 'You may not see this document.', 'reason' => 'access_denied');
        }

        // getHandle() е от плъгина на документите: method_exists() не го вижда
        return array((int) $doc[0], (int) $doc[1], cls::haveInterface('doc_DocumentIntf', $mvc) ? '#' . $mvc->getHandle($doc[1]) : get_class($mvc) . ' ' . $doc[1]);
    }


    /**
     * Файловете на документ: регистърът с местата във файловите групи, другите файлове от групите и връзките,
     * генераторите и отворените задания
     */
    protected static function listFiles($params)
    {
        $doc = self::getFilesDocument($params);
        if (isset($doc['error'])) {

            return $doc;
        }
        list($classId, $objectId) = $doc;
        $groupFiles = prodfiles_Distro::isAvailable($classId) ? prodfiles_Distro::getGroupFiles($objectId) : array();
        $sent = array();
        foreach ($groupFiles as $gFile) {
            if ($gFile->fh) {
                $sent[$gFile->fh] = $gFile->places;
            }
        }
        $files = $inRegistry = array();
        foreach (prodfiles_Files::getForDocument($classId, $objectId) as $rec) {
            $row = array('file' => self::marker($rec->fh)) + prodfiles_Files::describe($rec);
            if (self::$isDrawing && call_user_func(self::$isDrawing, $rec->fh)) {
                $row['drawing'] = true;
            }
            if (!empty($rec->pdfFh)) {
                $row['pdf'] = self::marker($rec->pdfFh);
            }
            $places = array();
            foreach (prodfiles_Files::getRecFiles($rec) as $fh) {
                $inRegistry[$fh] = true;
                $places = array_merge($places, $sent[$fh] ?? array());
                if ($fh !== $rec->fh && $fh !== ($rec->pdfFh ?? null)) {
                    $row['otherFiles'][] = self::marker($fh);
                }
            }
            if ($places) {
                $row['sentTo'] = prodfiles_Distro::describePlaces($places);
            }
            $row += array('createdOn' => $rec->createdOn, 'createdBy' => core_Users::fetchField($rec->createdBy, 'nick'));
            if (!empty($rec->note)) {
                $row['note'] = $rec->note;
            }
            $files[] = $row;
        }
        $res = array('document' => $doc[2], 'files' => $files) + ($files ? array() : array('note' => 'The document has no production files yet.'));

        $others = array();
        foreach (array_slice(prodfiles_Files::getOtherFiles($classId, $objectId, $groupFiles, $inRegistry), 0, prodfiles_Files::MAX_OTHER_FILES) as $item) {
            $other = $item->fh ? array('file' => self::marker($item->fh)) : array('name' => $item->name, 'onlyInRepository' => true);
            $from = $item->places ? prodfiles_Distro::describePlaces($item->places, (bool) $item->fh) : array();
            foreach ($item->links as $link) {
                $from[] = array('link' => ($link->comment !== '') ? $link->comment : true);
            }
            $other['from'] = $from;
            // Файл само в хранилището може да е без време (нулева дата от синхронизирането)
            if (!empty($item->date) && $item->date > '1971') {
                $other['date'] = $item->date;
            }
            $others[] = $other;
        }
        if ($others) {
            $res['otherFiles'] = $others;
        }

        $mvc = cls::get($classId);
        $docRec = $mvc->fetch($objectId);
        if (cls::get('prodfiles_Files')->haveRightFor('generate', (object) array('classId' => $classId, 'objectId' => $objectId))) {
            foreach (prodfiles_Files::getGenerators($mvc, $docRec) as $gen) {
                $res['generators'][] = array('generator' => self::getTitlePart($gen->title)) + (($gen->description !== '') ? array('description' => self::getTitlePart($gen->description)) : array());
            }
        }
        if (prodfiles_Distro::isAvailable($classId)) {
            $res += self::describeJobs($objectId);
        }

        return $res + array('kinds' => array_values(prodfiles_FileTypes::getTypeNames()));
    }


    /**
     * Отворените задания на артикула с хранилищата на последната им група и всички хранилища, към които може да се праща
     *
     * @param int $productId
     *
     * @return array - ['jobs' => [...], 'allRepositories' => [...]]
     */
    protected static function describeJobs($productId)
    {
        $jobs = prodfiles_Distro::getJobs($productId, true);
        $res = array();
        if ($jobs) {
            $lastGroup = array();
            foreach (prodfiles_Distro::getGroups($jobs) as $gRec) {
                $lastGroup[$gRec->jobId] = $lastGroup[$gRec->jobId] ?? $gRec;
            }
            $Jobs = cls::get('planning_Jobs');
            foreach ($jobs as $job) {
                $row = array('job' => '#' . $Jobs->getHandle($job->id), 'state' => $job->state);
                if (isset($lastGroup[$job->id])) {
                    $row['group'] = '#' . cls::get('distro_Group')->getHandle($lastGroup[$job->id]->id);
                    $row['repositories'] = array_values(array_map(function ($id) { return distro_Repositories::fetchField($id, 'name'); }, keylist::toArray($lastGroup[$job->id]->repos)));
                }
                $res['jobs'][] = $row;
            }
        }
        $res['allRepositories'] = array_values(prodfiles_Distro::getRepoOptions());

        return $res;
    }


    /**
     * Промяна по action
     */
    protected static function changeFile($params)
    {
        $action = (string) ($params['action'] ?? '');
        if (!in_array($action, self::$actions, true)) {

            return array('error' => 'action must be one of ' . implode(', ', self::$actions) . '.', 'reason' => 'invalid_arguments');
        }
        if (in_array($action, array('generate', 'archive'), true)) {

            return ($action == 'generate') ? self::generateFile($params) : self::archiveFile($params);
        }
        $fh = trim((string) ($params['file'] ?? ''));
        if ($fh === '') {

            return array('error' => "{$action} needs the file handle as file.", 'reason' => 'invalid_arguments');
        }
        if ($action == 'register') {

            return self::registerFile($fh, $params);
        }

        // Действията върху записан файл: за възстановяване първо оттегленият, иначе - неоттегленият
        $rec = null;
        if ($action == 'restore') {
            $query = prodfiles_Files::getQuery();
            $query->where(array("#fh = '[#1#]' AND #state = 'rejected'", $fh));
            $query->orderBy('id', 'DESC');
            $rec = $query->fetch() ?: null;
        }
        $rec = $rec ?: prodfiles_Files::getByFh($fh);
        if (!$rec) {

            return array('error' => "{$fh} is not among the production files of a document; register it first.", 'reason' => 'not_registered');
        }
        if ($action == 'send') {

            return self::sendFile($rec, $params);
        }
        $Files = cls::get('prodfiles_Files');
        if (!$Files->haveRightFor($action, $rec)) {

            return array('error' => "The file cannot be set {$action}d now: it is " . $rec->state . ', or you may not change the files of its document.', 'reason' => 'not_allowed', 'state' => $rec->state);
        }
        if ($action == 'activate') {
            prodfiles_Files::activate($rec);
        } else {
            $Files->{$action}($rec);
        }
        $Files->logWrite(array('activate' => 'Действащ файл', 'reject' => 'Оттегляне', 'restore' => 'Възстановяване')[$action] . ' от Аида', $rec->id);

        return array('file' => prodfiles_Files::describe($rec->id));
    }


    /**
     * Записване на файл към документ: направен от Аида или взет от група на задание или от връзка; при тип „Да“
     * предишните в групата се оттеглят, при тип „Питай“ - по rejectOld
     *
     * @param string $fh
     * @param array  $params
     *
     * @return array
     */
    protected static function registerFile($fh, $params)
    {
        $doc = self::getFilesDocument($params);
        if (isset($doc['error'])) {

            return $doc;
        }
        $type = prodfiles_FileTypes::getByKind(is_scalar($params['kind'] ?? null) ? (string) $params['kind'] : '');
        if (!$type || $type->state == 'closed') {

            return array('error' => 'kind must be one of the types in use: ' . (implode(', ', prodfiles_FileTypes::getTypeNames()) ?: 'none yet - a user adds them when uploading a file') . '.', 'reason' => 'invalid_arguments');
        }
        foreach (array('file' => $fh, 'pdf' => $params['pdf'] ?? null) as $key => $handle) {
            if ($handle !== null && $handle !== '' && !fileman_Files::fetchByFh($handle)) {

                return array('error' => "{$key}: no file {$handle}.", 'reason' => 'unknown_file');
            }
        }
        $Files = cls::get('prodfiles_Files');
        if (!$Files->haveRightFor('add', (object) array('classId' => $doc[0], 'objectId' => $doc[1]))) {

            return array('error' => "You may not add files to {$doc[2]}.", 'reason' => 'access_denied');
        }
        $source = !empty($params['source']) ? prodfiles_Files::getByFh($params['source']) : null;
        if (!empty($params['source']) && !$source) {

            return array('error' => 'source must be a file registered among the production files.', 'reason' => 'not_registered');
        }
        $group = (object) array('classId' => $doc[0], 'objectId' => $doc[1], 'typeId' => (int) $type->id, 'detail' => trim((string) ($params['detail'] ?? '')), 'ink' => trim((string) ($params['ink'] ?? '')));
        $previous = prodfiles_Files::getPrevious($group);
        $known = false;
        foreach ($previous as $old) {
            $known = $known || ($old->fh === $fh);
        }
        $reject = false;
        if ($previous && !$known) {
            $reject = ($type->rejectOld == 'yes');
            if ($type->rejectOld == 'ask') {
                if (!isset($params['rejectOld']) || !is_bool($params['rejectOld'])) {
                    $versions = array_map(function ($r) { return 'v' . (int) $r->version; }, $previous);

                    return array('error' => "The type {$type->name} asks whether the new file withdraws the earlier versions " . implode(', ', array_reverse($versions)) . ': give rejectOld true or false.', 'reason' => 'needs_choice');
                }
                $reject = $params['rejectOld'];
            }
        }
        $note = trim((string) ($params['note'] ?? ''));
        if ($note === '') {
            $note = self::getSourceNote($doc[0], $doc[1], $fh);
        }
        $id = prodfiles_Files::register($doc[0], $doc[1], $fh, array('kind' => (int) $type->id, 'detail' => $group->detail, 'ink' => $group->ink,
            'pdfFh' => $params['pdf'] ?? null, 'sourceId' => $source->id ?? null, 'note' => mb_substr($note, 0, 255)));
        if (!$id) {

            return array('error' => 'The file could not be registered.', 'reason' => 'save_failed');
        }
        $res = array('document' => $doc[2], 'registered' => prodfiles_Files::describe($id));
        if ($known) {
            $res['note'] = 'The file was already registered in this group.';
        } elseif ($reject) {
            $res['rejectedVersions'] = prodfiles_Files::rejectPrevious(prodfiles_Files::fetch($id));
        }

        return $res;
    }


    /**
     * Откъде е файл, взет от групите на заданията или от връзка: групата и хранилището или коментарът на връзката
     *
     * @param int    $classId
     * @param int    $objectId
     * @param string $fh
     *
     * @return string
     */
    protected static function getSourceNote($classId, $objectId, $fh)
    {
        if (prodfiles_Distro::isAvailable($classId)) {
            foreach (prodfiles_Distro::getGroupFiles($objectId) as $gFile) {
                if ($gFile->fh === $fh && $gFile->places) {

                    return prodfiles_Distro::getPlaceNote(reset($gFile->places));
                }
            }
        }
        $linked = prodfiles_Linked::getFiles($classId, $objectId)[$fh] ?? null;
        foreach ($linked->links ?? array() as $link) {
            if ($link->comment !== '') {

                return $link->comment;
            }
        }

        return '';
    }


    /**
     * Генериране на файл с генератор на документа, по надписа му (на български или английски)
     *
     * @param array $params
     *
     * @return array
     */
    protected static function generateFile($params)
    {
        $doc = self::getFilesDocument($params);
        if (isset($doc['error'])) {

            return $doc;
        }
        $Files = cls::get('prodfiles_Files');
        if (!$Files->haveRightFor('generate', (object) array('classId' => $doc[0], 'objectId' => $doc[1]))) {

            return array('error' => "You may not generate files for {$doc[2]}.", 'reason' => 'access_denied');
        }
        $mvc = cls::get($doc[0]);
        $docRec = $mvc->fetch($doc[1]);
        $generators = prodfiles_Files::getGenerators($mvc, $docRec);
        $wanted = mb_strtolower(trim((string) ($params['generator'] ?? '')));
        $generatorId = null;
        foreach ($generators as $id => $gen) {
            $titles = array_map(function ($t) { return mb_strtolower(trim($t)); }, explode('||', $gen->title));
            if ($wanted !== '' && in_array($wanted, $titles, true)) {
                $generatorId = $id;
            }
        }
        if (!$generatorId) {
            $titles = array_map(function ($gen) { return self::getTitlePart($gen->title); }, $generators);

            return array('error' => $titles ? 'generator must be one of: ' . implode('; ', $titles) . '.' : "{$doc[2]} has nothing to generate.", 'reason' => $titles ? 'invalid_arguments' : 'nothing_to_generate');
        }
        $def = (array) cls::getInterface('prodfiles_FileGeneratorIntf', $generatorId)->getGeneratedFileType();
        $type = prodfiles_FileTypes::fetch(prodfiles_FileTypes::forceBySysId($def['sysId'] ?? '', $def['name'] ?? '', $def['rejectOld'] ?? null));
        $previous = prodfiles_Files::getPrevious((object) array('classId' => $doc[0], 'objectId' => $doc[1], 'typeId' => (int) $type->id, 'detail' => '', 'ink' => ''), true);
        $reject = ($type->rejectOld == 'yes');
        if ($previous && $type->rejectOld == 'ask') {
            if (!isset($params['rejectOld']) || !is_bool($params['rejectOld'])) {
                $versions = array_map(function ($r) { return 'v' . (int) $r->version; }, $previous);

                return array('error' => "The type {$type->name} asks whether the new file withdraws the earlier generated versions " . implode(', ', array_reverse($versions)) . ': give rejectOld true or false.', 'reason' => 'needs_choice');
            }
            $reject = $params['rejectOld'];
        }
        $res = prodfiles_Files::generate($mvc, $docRec, $generatorId, $reject);
        if (isset($res['error'])) {

            return array('error' => $res['error'], 'reason' => 'generator_failed');
        }
        $rec = prodfiles_Files::fetch($res['id']);
        $out = array('document' => $doc[2], 'file' => self::marker($rec->fh)) + (!empty($rec->pdfFh) ? array('pdf' => self::marker($rec->pdfFh)) : array())
            + array('registered' => prodfiles_Files::describe($rec));
        if ($res['known']) {
            $out['note'] = 'The generated file is the same as the current one: nothing new was registered.';
        }
        if ($res['rejected']) {
            $out['rejectedVersions'] = $res['rejected'];
        }

        return $out;
    }


    /**
     * Към машина: файловете на записа влизат във файловата група на отворено задание и хранилищата ги изтеглят
     *
     * @param stdClass $rec    - записът в регистъра
     * @param array    $params - job, repositories, copies
     *
     * @return array
     */
    protected static function sendFile($rec, $params)
    {
        if (!prodfiles_Distro::isAvailable($rec->classId)) {

            return array('error' => 'Only the files of an article go to a machine, through the file groups of its jobs; the file groups are not in use here.', 'reason' => 'not_available');
        }
        $jobs = prodfiles_Distro::getJobs($rec->objectId, true);
        if (!$jobs) {

            return array('error' => 'The article has no open job to send the file with.', 'reason' => 'no_open_job');
        }
        if (!cls::get('prodfiles_Files')->haveRightFor('send', $rec)) {

            return array('error' => 'The file cannot be sent: it is ' . $rec->state . ', or you may not change the files of the article.', 'reason' => 'not_allowed', 'state' => $rec->state);
        }
        $Jobs = cls::get('planning_Jobs');
        $wanted = ltrim(mb_strtolower(trim((string) ($params['job'] ?? ''))), '#');
        $job = null;
        foreach ($jobs as $jRec) {
            if (mb_strtolower($Jobs->getHandle($jRec->id)) === $wanted) {
                $job = $jRec;
            }
        }
        if (!$job) {
            $handles = array_map(function ($j) use ($Jobs) { return '#' . $Jobs->getHandle($j->id); }, $jobs);

            return array('error' => 'job must be an open job of the article: ' . implode(', ', $handles) . '.', 'reason' => 'invalid_arguments');
        }

        $options = prodfiles_Distro::getRepoOptions();
        $repos = array();
        if (!empty($params['repositories']) && is_array($params['repositories'])) {
            $byName = array();
            foreach ($options as $id => $name) {
                $byName[mb_strtolower(trim($name))] = $id;
            }
            foreach ($params['repositories'] as $name) {
                $id = $byName[mb_strtolower(trim((string) $name))] ?? null;
                if (!$id) {

                    return array('error' => "No repository \"{$name}\"; the repositories are: " . implode(', ', $options) . '.', 'reason' => 'unknown_repository');
                }
                $repos[$id] = $id;
            }
        } else {
            $groups = prodfiles_Distro::getGroups(array($job->id => $job));
            $last = reset($groups);
            $repos = $last ? array_intersect_key(array_combine(keylist::toArray($last->repos), keylist::toArray($last->repos)), $options) : array();
            if (!$repos) {

                return array('error' => 'The job has no file group with repositories yet: name the repositories (' . implode(', ', $options) . ').', 'reason' => 'needs_choice');
            }
        }

        $recFiles = prodfiles_Files::getRecFiles($rec);
        $fhs = !empty($params['copies']) && is_array($params['copies']) ? array_values(array_map('strval', $params['copies'])) : array(!empty($rec->pdfFh) ? $rec->pdfFh : $rec->fh);
        $foreign = array_diff($fhs, $recFiles);
        if ($foreign) {

            return array('error' => 'copies must be files of the record: ' . implode(', ', $recFiles) . '.', 'reason' => 'invalid_arguments');
        }
        $res = prodfiles_Distro::send($job, $fhs, array_values($repos));
        if (!empty($res['error'])) {

            return array('error' => 'You may not add files to the file group of the job.', 'reason' => 'access_denied');
        }
        cls::get('prodfiles_Files')->logWrite('Пращане към машина от Аида', $rec->id);

        return array('job' => '#' . $Jobs->getHandle($job->id), 'group' => '#' . cls::get('distro_Group')->getHandle($res['groupId']),
            'repositories' => array_values(array_intersect_key($options, $repos)), 'added' => (int) $res['added'], 'alreadyThere' => (int) $res['known'],
            'note' => 'The repositories download it shortly; ' . aida_Commands::name('productFiles.list') . ' shows how the transfer went.');
    }


    /**
     * От машина: файл, който е само в хранилището, се качва в системата; после се записва с register
     *
     * @param array $params - docHandle, file (името на файла)
     *
     * @return array
     */
    protected static function archiveFile($params)
    {
        $doc = self::getFilesDocument($params);
        if (isset($doc['error'])) {

            return $doc;
        }
        if (!prodfiles_Distro::isAvailable($doc[0])) {

            return array('error' => 'Only articles have file groups; there is nothing to archive here.', 'reason' => 'not_available');
        }
        if (!cls::get('prodfiles_Files')->haveRightFor('add', (object) array('classId' => $doc[0], 'objectId' => $doc[1]))) {

            return array('error' => "You may not add files to {$doc[2]}.", 'reason' => 'access_denied');
        }
        $name = mb_strtolower(trim((string) ($params['file'] ?? '')));
        $names = array();
        foreach (prodfiles_Distro::getGroupFiles($doc[1]) as $gFile) {
            if ($gFile->fh) {
                continue;
            }
            $names[] = $gFile->name;
            if (mb_strtolower(trim($gFile->name)) !== $name) {
                continue;
            }
            foreach ($gFile->places as $place) {
                $dRec = distro_Files::fetch($place->fileId);
                if ($dRec && prodfiles_Distro::archive($dRec->id)) {

                    return array('document' => $doc[2], 'archiving' => $gFile->name, 'from' => prodfiles_Distro::describePlaces(array($place)),
                        'note' => 'The repository uploads the file shortly; then ' . aida_Commands::name('productFiles.list') . ' lists it among otherFiles to register.');
                }
            }

            return array('error' => 'The file group of the file is not active, or you may not change it.', 'reason' => 'not_allowed');
        }

        return array('error' => $names ? 'file must be the name of a file only in a repository: ' . implode(', ', $names) . '.' : "{$doc[2]} has no file that is only in a repository.", 'reason' => $names ? 'invalid_arguments' : 'not_found');
    }


    /**
     * Маркерът на файл за отговора
     *
     * @param string $fh
     *
     * @return string
     */
    protected static function marker($fh)
    {
        return aida_utility_FileInfo::getReference($fh)['marker'] ?? "[file={$fh}]";
    }


    /**
     * Българската част на двуезичен надпис „Текст||Text“
     *
     * @param string $title
     *
     * @return string
     */
    protected static function getTitlePart($title)
    {
        return trim(explode('||', (string) $title)[0]);
    }
}
