<?php


/**
 * Persistent lessons scoped by user, folder and skill family.
 *
 * @category  bgerp
 * @package   ai
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class ai_Memories extends core_Manager
{
    const MAX_TEXT_LEN = 500;
    const WRITE_LOCK = 'ai_memories_write';
    // Most memories supplied to one session; the newest win
    const DELIVERY_LIMIT = 50;
    const EXPORT_FORMAT = 'aida-memories';
    // Keys of an exported memory: the editable ones, then the informational ones that import ignores
    const IMPORT_KEYS = array('id', 'rev', 'state', 'user', 'folder', 'skill', 'text');
    const INFO_KEYS = array('folderTitle', 'createdBy', 'createdOn', 'modifiedOn');
    const EDIT_FIELDS = 'text,userId,folderId,skillKey,identityHash,state,approvedOn,approvedBy,modifiedOn,modifiedBy';
    const CHANGED_MESSAGE ='бележката е променена в системата след експорта; експортирайте отново или махнете реда.';

    public $title = 'Памет на Аида';
    public $singleTitle = 'Бележка';
    public $loadList = 'plg_Created, plg_Modified, plg_Rejected, plg_Sorting, plg_RowTools2, ai_Wrapper';
    public $canList = 'ai,aiMaster,admin';
    public $canRead = 'ai,aiMaster,admin';
    public $canAdd = 'no_one';
    public $canFoldernote = 'aiMaster,admin';
    public $canEdit = 'ai,aiMaster,admin';
    public $canEditsysdata = 'aiMaster,admin';
    // A memory is rejected (plg_Rejected), never deleted
    public $canDelete = 'no_one';
    public $canDeletesysdata = 'no_one';
    public $canReject = 'aiMaster,admin';
    public $canRejectsysdata = 'aiMaster,admin';
    public $canRestore = 'aiMaster,admin';
    public $canApprove = 'aiMaster,admin';
    public $canExport = 'aiMaster,admin';
    public $canImport = 'aiMaster,admin';
    public $listFields = 'id=№,text,userId,folderId,skillKey,state,createdBy,createdOn,sourceSessionId=Сесия,modifiedOn';


    public function description()
    {
        $this->FLD('text', 'text', 'caption=Знание,mandatory');
        $this->FLD('userId', 'key(mvc=core_Users,select=nick,allowEmpty)', 'caption=Обхват->Потребител');
        $this->FLD('folderId', 'key(mvc=doc_Folders,select=title,allowEmpty)', 'caption=Обхват->Папка');
        $this->FLD('skillKey', 'varchar(128)', 'caption=Обхват->Умение');
        $this->FLD('state', 'enum(active=Активна,proposed=Предложена)', 'caption=Състояние,notNull,value=active,input=none');
        $this->FLD('objectKey', 'varchar(100)', 'caption=Обект,input=none,column=none');
        $this->setDbIndex('objectKey,state');
        $this->FLD('identityHash', 'varchar(64)', 'caption=Идентичност,input=none,column=none');
        $this->FLD('sourceSessionId', ai_DialogEngine::getKeyType('session'), 'caption=Източник->Сесия,input=none');
        $this->FLD('sourceDialogId', 'key(mvc=ai_Dialogs,allowEmpty)', 'caption=Източник->Диалог,input=none');
        $this->FLD('sourceTurnId', 'key(mvc=ai_DialogTurns,allowEmpty)', 'caption=Източник->Ход,input=none');
        $this->FLD('approvedOn', 'datetime', 'caption=Одобрение->На,input=none');
        $this->FLD('approvedBy', 'key(mvc=core_Users,select=nick,allowEmpty)', 'caption=Одобрение->От,input=none');
        $this->setDbUnique('identityHash');
        foreach (array('userId,state', 'folderId,state', 'skillKey,state', 'state', 'sourceSessionId') as $index) {
            $this->setDbIndex($index);
        }
    }


    /**
     * All writes share a short lock, including old/new scopes during an edit.
     *
     * @param array         $params виж командата memory.save; skill е ключът на вече провереното умение
     * @param callable|null $source функция с полетата sourceSessionId, sourceDialogId и sourceTurnId на нова бележка
     */
    public static function remember($params, $source = null)
    {
        $userId = (int) core_Users::getCurrent();
        if (!self::isAiUser($userId)) return array('error' => 'AI access is required.', 'reason' => 'no_rights');
        $id = $params['memoId'] ?? null;
        if ($id !== null && (!is_int($id) || $id < 1)) return array('error' => 'memoId must be a positive integer or null.');
        if (!preg_match('//u', $params['text'])) return array('error' => 'text must be valid Unicode.');
        // Only the agent's generated lesson; manual edits and imports retain their source text.
        $text = aida_utility_GeneratedText::normalize(preg_replace('/^\s+|\s+$/u', '', $params['text']));
        if ($text === '' && !$id) return array('error' => 'Empty text requires memoId; no memory was created.');
        if (mb_strlen($text) > self::MAX_TEXT_LEN) return array('error' => 'text must be at most 500 characters.');
        if (!core_Locks::obtain(self::WRITE_LOCK, 30, 5, 1)) return array('error' => 'Memory storage is busy; try again.', 'reason' => 'busy');

        try {
            $old = $id ? self::fetch($id, '*', false) : null;
            if ($id && (!$old || (!empty($old->objectKey) && !empty($old->folderId)) || !self::canManage($old, $userId))) return array('error' => 'No editable memory with this memoId is available.', 'reason' => 'not_found');
            if (($old->state ?? null) === 'rejected') return array('error' => 'This memory was rejected by a person; it cannot be changed or deleted.', 'reason' => 'conflict');
            if ($text === '') {
                // A memory is never deleted: rejecting takes it out of use and a person can restore it
                if (!cls::get(__CLASS__)->reject($old)) return array('error' => 'The memory was not deleted.', 'reason' => 'not_saved');

                return array('memoId' => $id, 'deleted' => true);
            }
            $rec = $old ? clone $old : new stdClass();
            $error = self::applyScope($rec, $params, $userId);
            if ($error !== null) return array('error' => $error);
            if (!self::canAccess($rec, $userId)) return array('error' => 'The new scope is not accessible to the current user.', 'reason' => 'no_access');
            $rec->text = $text;
            $rec->identityHash = self::getIdentityHash($rec);
            $duplicate = self::fetch(array("#identityHash = '[#1#]'", $rec->identityHash), '*', false);
            if ($duplicate && (int) ($duplicate->id ?? 0) !== (int) $id) {
                if (!self::canReadMemory($duplicate, $userId)) return array('error' => 'An equivalent memory already exists in this scope.', 'reason' => 'exists');
                if (($duplicate->state ?? null) === 'rejected') return array('error' => 'An equivalent memory was rejected by a person; do not save it again. It can be restored in the Memory tab.', 'reason' => 'conflict', 'memoId' => (int) ($duplicate->id ?? 0));
                if ($id) return array('error' => 'Another memory already has this text and scope; the original was not changed.', 'reason' => 'exists', 'memoId' => (int) ($duplicate->id ?? 0));

                return self::receipt($duplicate) + array('unchanged' => true);
            }
            if ($old && ($old->identityHash ?? '') === $rec->identityHash && ($old->text ?? '') === $text) return self::receipt($old) + array('unchanged' => true);
            $rec->state = self::needsApproval($rec, $userId) ? 'proposed' : 'active';
            $rec->approvedOn = $rec->approvedBy = null;
            if (!$old && $source) {
                foreach (call_user_func($source) as $field => $value) $rec->{$field} = $value;
            }
            if (!self::save($rec)) return array('error' => 'The memory was not saved.', 'reason' => 'not_saved');
            self::logWrite($old ? 'Промяна на бележка' : 'Запомняне', $rec->id ?? null);

            return self::receipt(self::fetch($rec->id ?? null, '*', false)) + array('saved' => true);
        } finally {
            core_Locks::release(self::WRITE_LOCK);
        }
    }


    protected static function applyScope($rec, $params, $userId)
    {
        // Full replacement makes omitted and explicit null keys equivalent across providers.
        $rec->userId = !empty($params['forUser']) ? $userId : null;
        $handle = trim($params['folderHandle'] ?? '');
        $rec->objectKey = null;
        if ($handle !== '' && !preg_match('/^#F[1-9][0-9]*$/iD', $handle)) {
            $object = ai_DialogExtras::resolveObject($handle);
            if (!$object) return 'Invalid or inaccessible object handle.';
            $rec->objectKey = isset($object['folder']) ? null : $object['key'];
            $handle = isset($object['folder']) ? $object['key'] : '';
        }
        if ($handle !== '' && !preg_match('/^#F([1-9][0-9]*)$/iD', $handle, $match)) return 'folderHandle must be a folder handle such as #F123.';
        $rec->folderId = $handle !== '' ? (int) $match[1] : null;
        $skill = trim($params['skill'] ?? '');
        $rec->skillKey = $skill !== '' ? $skill : null;

        return null;
    }


    /** Бележките към обектите (виж aida_utility_ObjectNotes::collect()) */
    public static function getNotes($targets, $skillKeys = array())
    {
        $notes = array();
        $uid = (int) core_Users::getCurrent();
        $folders = array_filter(array_column($targets, 'folder'));
        $q = self::getQuery();
        $q->in('objectKey', array_column($targets, 'key'));
        if ($folders) $q->orWhere('#folderId IN (' . implode(',', array_map('intval', $folders)) . ') AND #objectKey IS NULL');
        $q->where(array("#state = 'active' OR (#state = 'proposed' AND #createdBy = [#1#])", $uid));
        $q->where(array('#userId IS NULL OR #userId = [#1#]', $uid));
        $q->orderBy('modifiedOn', 'DESC');
        while ($rec = $q->fetch()) {
            if (!empty($rec->objectKey) && !empty($rec->folderId)) continue;
            if (!self::isAiUser($uid)) break;
            if (!empty($rec->skillKey)) {
                if ($skillKeys instanceof Closure) $skillKeys = $skillKeys();
                if (!in_array($rec->skillKey, $skillKeys, true)) continue;
            }
            $notes[$rec->objectKey ?? ('#F' . $rec->folderId)][] = array('memoId' => (int) $rec->id, 'text' => $rec->text);
        }

        return $notes;
    }


    public static function isAiUser($userId)
    {
        return $userId > 0 && core_Users::haveRole('ai,aiMaster,admin', $userId);
    }


    public static function canAccess($rec, $userId)
    {
        if (!self::isAiUser($userId)) return false;
        if (!empty($rec->objectKey) && !ai_DialogExtras::resolveObject($rec->objectKey, $userId)) return false;
        if (!empty($rec->userId) && (int) $rec->userId !== (int) $userId) return false;

        return empty($rec->folderId) || doc_Folders::haveRightFor('single', (int) $rec->folderId, $userId);
    }


    /** Scope-based access for memory operations; UI visibility follows authorship. */
    public static function canReadMemory($rec, $userId)
    {
        return self::canEditMemory($rec, $userId) || (self::canAccess($rec, $userId) && (($rec->state ?? null) === 'active' || self::canManage($rec, $userId)));
    }


    /** UI ownership is independent of the scope used to retrieve a lesson. */
    public static function canEditMemory($rec, $userId)
    {
        if (!empty($rec->objectKey) && (!empty($rec->folderId) || !self::canAccess($rec, $userId))) return false;
        return self::isAiUser($userId) && (core_Users::haveRole('aiMaster,admin', $userId) || (int) ($rec->createdBy ?? 0) === (int) $userId);
    }


    public static function canManage($rec, $userId)
    {
        if (!self::canAccess($rec, $userId)) return false;
        if (!empty($rec->userId)) return true;
        if (core_Users::haveRole('aiMaster,admin', $userId) || (int) ($rec->createdBy ?? 0) === (int) $userId) return true;

        return !empty($rec->folderId) && (int) doc_Folders::fetchField($rec->folderId, 'inCharge') === (int) $userId;
    }


    protected static function needsApproval($rec, $userId)
    {
        if (!empty($rec->userId)) return false;
        if (!empty($rec->skillKey) || empty($rec->folderId)) return true;

        return !core_Users::haveRole('aiMaster,admin', $userId) && (int) doc_Folders::fetchField($rec->folderId, 'inCharge') !== (int) $userId;
    }


    protected static function receipt($rec)
    {
        return array('memoId' => (int) ($rec->id ?? 0), 'text' => $rec->text ?? '', 'state' => $rec->state ?? null,
            'scope' => array('forUser' => !empty($rec->userId), 'folderHandle' => $rec->objectKey ?? (!empty($rec->folderId) ? '#F' . $rec->folderId : null),
                'skill' => $rec->skillKey ?? null),
            'createdOn' => $rec->createdOn ?? null, 'modifiedOn' => $rec->modifiedOn ?? null,
            'requiresApproval' => ($rec->state ?? null) === 'proposed');
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        $userId = $userId ?? core_Users::getCurrent();
        if ($action === 'foldernote') {
            if (!$rec || !ai_DialogExtras::resolveObject('#F' . (int) $rec->folderId, $userId)) $roles = 'no_one';
            return;
        }
        if ($rec && !self::canEditMemory($rec, $userId)) $roles = 'no_one';
        // A rejected memory is restored first, then edited
        if ($action === 'edit' && ($rec->state ?? null) === 'rejected') $roles = 'no_one';
        if ($action === 'approve' && (!$rec || ($rec->state ?? null) !== 'proposed' || !self::canAccess($rec, $userId))) $roles = 'no_one';
    }


    public static function approve($id)
    {
        if (!core_Locks::obtain(self::WRITE_LOCK, 30, 5, 1)) return false;
        try {
            $rec = self::fetch($id, '*', false);
            if (!$rec || ($rec->state ?? null) !== 'proposed' || !self::canAccess($rec, core_Users::getCurrent()) || !core_Users::haveRole('aiMaster,admin')) return false;
            $rec->state = 'active';
            $rec->approvedOn = dt::now();
            $rec->approvedBy = core_Users::getCurrent();
            if (!self::save($rec, 'state,approvedOn,approvedBy,modifiedOn,modifiedBy')) return false;
            self::logWrite('Одобрение на бележка', $id);

            return true;
        } finally {
            core_Locks::release(self::WRITE_LOCK);
        }
    }


    public function act_FolderNote()
    {
        $folder = (int) Request::get('folderId', 'int');
        $this->requireRightFor('foldernote', (object) array('folderId' => $folder));
        // Existing bookmarks for a card clarification now open its manual brief.
        $key = '#F' . $folder;
        $brief = ai_Briefs::fetch(array("#objectKey = '[#1#]' AND #origin = 'manual'", $key));
        return new Redirect($brief ? array('ai_Briefs', 'edit', $brief->id, 'ret_url' => true)
            : array('ai_Briefs', 'add', 'objectKey' => $key, 'ret_url' => true));
    }


    public function act_Approve()
    {
        $id = Request::get('id', 'int');
        $this->requireRightFor('approve', self::fetch($id));
        expect(self::approve($id));

        return new Redirect(getRetUrl());
    }


    protected static function on_AfterPrepareListToolbar($mvc, &$data)
    {
        $toolbar = $data->toolbar ?? null;
        if (!$toolbar) return;
        if ($mvc->haveRightFor('export')) $toolbar->addBtn('Експорт', array($mvc, 'export'), 'ef_icon=img/16/export.png,title=Сваляне на паметта като файл за преглед и редакция');
        if ($mvc->haveRightFor('import')) $toolbar->addBtn('Импорт', array($mvc, 'import', 'ret_url' => true), 'ef_icon=img/16/import.png,title=Зареждане на редактиран файл с паметта');
    }


    public function act_Export()
    {
        $this->requireRightFor('export');
        $content = self::exportFile();
        $this->logRead('Експорт на паметта');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="aida-memory-' . date('Ymd-His', strtotime(dt::now())) . '.json"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: no-cache');

        echo $content;
        // Flush before shutdown so the framework preserves the download response.
        flush();
        core_App::shutdown(false);
    }


    /** All memories as one JSON file with a memory per line, so it is easy to review and edit. */
    public static function exportFile()
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
        $query = self::getQuery();
        $query->orderBy('id', 'ASC');
        $query->where('#objectKey IS NULL');
        $titles = $lines = array();
        while ($rec = $query->fetch()) {
            $folderId = (int) ($rec->folderId ?? 0);
            if ($folderId && !isset($titles[$folderId])) $titles[$folderId] = doc_Folders::getTitleById($folderId, false);
            $lines[] = '    ' . json_encode(self::exportEntry($rec, $titles[$folderId] ?? null), $flags);
        }
        $notes = 'Редактирайте state, user, folder, skill и text; id и rev не се пипат. Оттегляне: "state": "rejected"; връщане: active или proposed. '
            . 'Нова бележка: ред без id и rev (без state е активна). folderTitle, createdBy, createdOn и modifiedOn са само за информация. '
            . 'Бележка, променена в системата след експорта, не се презаписва.';
        cls::get(__CLASS__)->invoke('AfterPrepareMemoryExportNotes', array(&$notes));

        return "{\n  \"format\": " . json_encode(self::EXPORT_FORMAT) . ",\n  \"version\": 1,\n  \"exportedOn\": " . json_encode(dt::now())
            . ",\n  \"notes\": " . json_encode($notes, $flags) . ",\n  \"memories\": [\n" . implode(",\n", $lines) . "\n  ]\n}\n";
    }


    protected static function exportEntry($rec, $folderTitle)
    {
        $folderId = (int) ($rec->folderId ?? 0);
        $entry = array('id' => (int) $rec->id, 'rev' => null, 'state' => $rec->state ?? 'active',
            'user' => !empty($rec->userId) ? core_Users::getNick($rec->userId) : null, 'folder' => $folderId ? '#F' . $folderId : null);
        if ($folderId) $entry['folderTitle'] = $folderTitle;
        $entry['skill'] = !empty($rec->skillKey) ? $rec->skillKey : null;
        $entry['createdBy'] = !empty($rec->createdBy) ? core_Users::getNick($rec->createdBy) : null;
        $entry['createdOn'] = $rec->createdOn ?? null;
        $entry['modifiedOn'] = $rec->modifiedOn ?? null;
        $entry['text'] = $rec->text ?? '';
        $entry['rev'] = self::getEntryRev($entry);
        cls::get(__CLASS__)->invoke('AfterPrepareMemoryExportEntry', array(&$entry, $rec));

        return $entry;
    }


    public function act_Import()
    {
        $this->requireRightFor('import');
        $form = cls::get('core_Form');
        $form->title = 'Импорт на паметта на Аида';
        $form->info = 'Файлът е свален с „Експорт“ и редактиран. „Проверка“ показва какво ще се промени, без да записва. При проблем не се записва нищо.';
        $form->FNC('file', 'fileman_FileType(bucket=aiDialogs)', 'caption=Файл,input,mandatory');
        $form->input();
        if ($form->isSubmitted()) {
            $content = fileman_Files::getContent($form->rec->file ?? '');
            $res = self::importFile(is_string($content) ? $content : '', ($form->cmd ?? null) !== 'check');
            if ($res['problems']) {
                $form->setError('file', self::describeProblems($res['problems']));
            } elseif ($res['applied']) {
                return new Redirect(array($this, 'list'), '|Импортът е завършен|*: ' . self::describeImport($res['counts']));
            } else {
                $form->info = 'Проверката е успешна. При импорт: ' . self::describeImport($res['counts']) . '.';
            }
        }
        $form->toolbar->addSbBtn('Проверка', 'check', 'ef_icon=img/16/magnifier.png,title=Проверка на файла без запис');
        $form->toolbar->addSbBtn('Импорт', 'save', 'ef_icon=img/16/import.png,title=Записване на промените');
        $form->toolbar->addBtn('Отказ', getRetUrl() ?: array($this, 'list'), 'ef_icon=img/16/close-red.png,title=Прекратяване на действията');

        return $this->renderWrapping($form->renderHtml());
    }


    /**
     * Applies an edited export file, or only checks it. Every entry is validated first, and nothing
     * is written while any entry has a problem. The importer is an aiMaster or administrator, so the
     * state in the file is an approval.
     *
     * @param string $content
     * @param bool   $apply
     *
     * @return array  counts (create, update, delete, same), problems (plain texts) and applied
     */
    public static function importFile($content, $apply)
    {
        $res = array('counts' => array('create' => 0, 'update' => 0, 'reject' => 0, 'same' => 0), 'problems' => array(), 'applied' => false);
        $userId = (int) core_Users::getCurrent();
        if (!core_Users::haveRole('aiMaster,admin', $userId)) {
            $res['problems'][] = 'Нямате право да импортирате паметта.';

            return $res;
        }
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', (string) $content), true);
        if (!is_array($data) || ($data['format'] ?? null) !== self::EXPORT_FORMAT || !is_array($data['memories'] ?? null)) {
            $res['problems'][] = 'Файлът не е експорт на паметта на Аида: невалиден JSON, липсва format или списъкът memories.';

            return $res;
        }
        if (!core_Locks::obtain(self::WRITE_LOCK, 120, 5, 1)) {
            $res['problems'][] = 'Паметта се обновява. Опитайте отново.';

            return $res;
        }

        try {
            $ops = $ids = $hashes = array();
            foreach (array_values($data['memories']) as $i => $entry) {
                $op = self::planImportEntry($entry, $userId, $ids, $hashes);
                if (is_string($op)) {
                    $res['problems'][] = self::describeImportEntry($entry, $i) . ': ' . $op;
                    continue;
                }
                $res['counts'][$op['action']]++;
                $ops[] = $op;
            }
            if ($res['problems'] || !$apply) return $res;

            foreach (array('reject', 'update', 'create') as $action) {
                foreach ($ops as $op) {
                    if ($op['action'] === $action) self::applyImportOp($op, $userId);
                }
            }
            $res['applied'] = true;
        } finally {
            core_Locks::release(self::WRITE_LOCK);
        }

        return $res;
    }


    /**
     * What an imported entry does, validated with the rules of the manual edit.
     *
     * @return array|string  action (create, update, reject, same) and the record to save, or the problem
     */
    protected static function planImportEntry($entry, $userId, &$ids, &$hashes)
    {
        if (!is_array($entry)) return 'записът не е обект.';
        $unknown = array_diff(array_keys($entry), self::IMPORT_KEYS, self::INFO_KEYS);
        if ($unknown) return 'непознат ключ: ' . implode(', ', $unknown) . '.';
        $id = $entry['id'] ?? null;
        if ($id !== null && (!is_int($id) || $id < 1)) return 'id трябва да е цяло положително число.';
        $state = $entry['state'] ?? null;
        if ($state !== null && !in_array($state, array('active', 'proposed', 'rejected'), true)) return 'state трябва да е active, proposed или rejected.';
        if (!is_string($entry['text'] ?? null)) return 'липсва text.';
        foreach (array('user', 'folder', 'skill') as $key) {
            if (isset($entry[$key]) && !is_string($entry[$key])) return $key . ' трябва да е текст или null.';
        }
        $old = $id ? self::fetch($id, '*', false) : null;
        if (!empty($old->objectKey)) return 'Object notes are maintained on their object.';
        cls::get(__CLASS__)->invoke('BeforePrepareMemoryImportEntry', array(&$entry, $old, $userId));
        if (!$id) return $state === 'rejected' ? 'нова бележка не може да е оттеглена.' : self::planSavedImportEntry($entry, null, $state, $userId, $hashes);

        if (isset($ids[$id])) return 'id се среща повече от веднъж във файла.';
        $ids[$id] = true;
        if (!is_string($entry['rev'] ?? null) || $entry['rev'] === '') return 'липсва rev; id и rev се оставят както са в експорта.';
        $entryRev = self::getEntryRev($entry);
        if (!$old) return $entryRev === $entry['rev'] ? array('action' => 'same') : 'няма такава бележка (изтрита е след експорта).';
        $current = self::exportEntry($old, null);
        cls::get(__CLASS__)->invoke('BeforePrepareMemoryImportEntry', array(&$current, $old, $userId));
        $currentRev = self::getEntryRev($current);
        // As exported, or already as in the system: nothing to do. A memory changed since the export is never overwritten
        if ($entryRev === $entry['rev'] || $entryRev === $currentRev) return array('action' => 'same');
        if ($entry['rev'] !== $currentRev) return self::CHANGED_MESSAGE;

        $edited = false;
        foreach (array('text', 'user', 'folder', 'skill') as $key) {
            $edited = $edited || ($entry[$key] ?? null) !== $current[$key];
        }
        if ($edited) {
            if ($state === 'rejected') return 'редът е редактиран и оттеглен едновременно; променете само state.';
            if ($state === null && ($old->state ?? null) === 'rejected') return 'оттеглена бележка не се редактира; върнете state active или proposed.';

            return self::planSavedImportEntry($entry, $old, $state, $userId, $hashes);
        }
        // Only the state is edited
        if ($state === null || $state === ($old->state ?? 'active')) return array('action' => 'same');
        if ($state === 'rejected') return array('action' => 'reject', 'id' => $id);
        $rec = clone $old;
        self::setImportedState($rec, $state, $userId, true);

        return array('action' => 'update', 'rec' => $rec, 'fields' => 'state,approvedOn,approvedBy,modifiedOn,modifiedBy');
    }


    /** A new or content-edited memory: the user, folder and skill of the entry are resolved and checked as in the manual edit. */
    protected static function planSavedImportEntry($entry, $old, $state, $userId, &$hashes)
    {
        $input = (object) array('text' => $entry['text'], 'userId' => null, 'folderId' => null, 'skillKey' => $entry['skill'] ?? null);
        $nick = $entry['user'] ?? null;
        if ($nick !== null) {
            if (trim($nick) === '') return 'user трябва да е ник на потребител или null.';
            $input->userId = (int) core_Users::fetchField(array("#nick = '[#1#]'", ltrim(trim($nick), '@')), 'id');
            if (!$input->userId) return 'непознат потребител „' . $nick . '“.';
        }
        $folder = $entry['folder'] ?? null;
        if ($folder !== null) {
            if (!preg_match('/^#F([1-9][0-9]*)$/D', trim($folder), $match)) return 'folder трябва да е като #F123 или null.';
            $input->folderId = (int) $match[1];
        }

        $rec = null;
        if ($errors = self::buildEdited($input, $old ?: new stdClass(), $userId, $rec)) return implode(' ', $errors);
        if (isset($hashes[$rec->identityHash])) return 'същият текст и обхват има друг запис във файла.';
        $hashes[$rec->identityHash] = true;

        $changed = !$old || $rec->identityHash !== ($old->identityHash ?? '') || $rec->text !== ($old->text ?? '');
        $newState = $state ?? ($old ? $rec->state : 'active');
        if ($old && !$changed && $newState === ($old->state ?? 'active')) return array('action' => 'same');
        self::setImportedState($rec, $newState, $userId, $changed || ($old->state ?? null) !== 'active');

        return array('action' => $old ? 'update' : 'create', 'rec' => $rec, 'fields' => $old ? self::EDIT_FIELDS : null);
    }


    /** The importer is an aiMaster or administrator, so an active shared memory that needs approval is approved by the import. */
    protected static function setImportedState($rec, $state, $userId, $renewApproval)
    {
        $rec->state = $state;
        if ($state === 'proposed') {
            $rec->approvedOn = $rec->approvedBy = null;
        } elseif ($renewApproval) {
            $needsApproval = self::needsApproval($rec, $userId);
            $rec->approvedOn = $needsApproval ? dt::now() : null;
            $rec->approvedBy = $needsApproval ? $userId : null;
        }
    }


    protected static function applyImportOp($op, $userId)
    {
        if ($op['action'] === 'reject') {
            cls::get(__CLASS__)->reject((int) $op['id']);

            return;
        }
        $rec = $op['rec'];
        $rec->modifiedOn = dt::now();
        $rec->modifiedBy = $userId;
        self::save($rec, $op['fields']);
        self::logWrite($op['action'] === 'create' ? 'Добавяне на бележка при импорт' : 'Промяна на бележка при импорт', $rec->id ?? null);
    }


    /** Where an entry is in the file: its number and the start of the text. */
    protected static function describeImportEntry($entry, $index)
    {
        $id = is_array($entry) ? ($entry['id'] ?? null) : null;
        $text = is_array($entry) && is_string($entry['text'] ?? null) ? $entry['text'] : '';

        return (is_int($id) ? '№' . $id : 'ред ' . ($index + 1)) . ($text !== '' ? ' „' . mb_substr($text, 0, 30) . (mb_strlen($text) > 30 ? '…' : '') . '“' : '');
    }


    protected static function describeImport($counts)
    {
        $parts = array();
        foreach (array('create' => 'добавени', 'update' => 'променени', 'reject' => 'оттеглени', 'same' => 'без промяна') as $key => $label) {
            if (!empty($counts[$key])) $parts[] = $label . ' ' . $counts[$key];
        }

        return $parts ? implode(', ', $parts) : 'файлът няма бележки';
    }


    /** The problems for a form error: escaped, since they quote the file, and the first few only. */
    protected static function describeProblems($problems)
    {
        $lines = array();
        foreach (array_slice($problems, 0, 15) as $problem) $lines[] = str_replace('|', '&#124;', core_Type::escape($problem));
        if (count($problems) > 15) $lines[] = 'и още ' . (count($problems) - 15);

        return 'Нищо не е записано|*:<br>' . implode('<br>', $lines);
    }


    protected static function on_AfterPrepareEditForm($mvc, &$res, $data)
    {
        $form = $data->form ?? null;
        if (!$form) return;
        $userId = (int) core_Users::getCurrent();
        $old = self::fetch($form->rec->id ?? null);
        $mvc->requireRightFor('edit', $old);
        if (!core_Users::haveRole('aiMaster,admin', $userId)) {
            $users = array('' => '', $userId => core_Users::getVerbal($userId, 'nick'));
            if (!empty($old->userId)) $users[$old->userId] = core_Users::getVerbal($old->userId, 'nick');
            $form->setOptions('userId', $users);
        }
        // Търсене в папките вместо зареждане на всички; в списъка остава key, който показва и затворените
        $folderType = core_Type::getByName('key2(mvc=doc_Folders,select=title,allowEmpty,restrictViewAccess=yes,forceAjax)');
        if (empty($old->folderId) || $folderType->getOptions(1, '', (int) $old->folderId, true)) {
            $form->setFieldType('folderId', $folderType);
            if (!empty($old->objectKey)) {
                $form->setReadOnly('folderId');
                $form->setField('objectKey', 'input');
                $form->setReadOnly('objectKey');
            }
        } else {
            // Папка извън достъпа на потребителя: обхватът се запазва, без да се показват другите папки
            $form->setReadOnly('folderId');
        }
        // Пази се името без версия, затова е избор от имена, а не key към конкретна версия
        $skills = array_fill_keys(ai_DialogExtras::getSkillKeys(), true);
        if (!empty($old->skillKey)) $skills[$old->skillKey] = true;
        ksort($skills, SORT_STRING);
        $skillKeys = array_keys($skills);
        $form->setOptions('skillKey', array('' => '') + array_combine($skillKeys, array_map(array('ai_DialogExtras', 'getSkillTitle'), $skillKeys)));
        $form->info = 'Попълнените полета за обхват трябва да съвпадат едновременно. Оставете и трите празни за глобална бележка.';
        $mvc->invoke('AfterPrepareClientForm', array($form));
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) return;
        $rec = null;
        $errors = self::prepareUiEdit($form->rec, core_Users::getCurrent(), $rec);
        foreach ($errors as $field => $message) $form->setError($field, $message);
        if ($errors) return;
        foreach ((array) $rec as $field => $value) $form->rec->{$field} = $value;
        $form->rec->_memoryEdit = true;
    }


    /** Recheck UI writes under the same lock as remember() and approval. */
    public function save_(&$rec, $fields = null, $mode = null)
    {
        if (empty($rec->_memoryEdit)) return parent::save_($rec, $fields, $mode);
        expect(core_Locks::obtain(self::WRITE_LOCK, 30, 5, 1), 'Паметта се обновява. Опитайте отново.');
        try {
            $saved = null;
            $errors = self::prepareUiEdit($rec, core_Users::getCurrent(), $saved);
            expect(!$errors, implode(' ', $errors));
            $rec = $saved;
            $rec->modifiedOn = dt::now();
            $rec->modifiedBy = core_Users::getCurrent();

            return parent::save_($rec, self::EDIT_FIELDS, $mode);
        } finally {
            core_Locks::release(self::WRITE_LOCK);
        }
    }


    protected static function prepareUiEdit($input, $userId, &$rec)
    {
        $old = self::fetch($input->id ?? null, '*', false);
        if (!$old || !self::canEditMemory($old, $userId)) return array('text' => 'Нямате право да редактирате тази бележка.');

        return self::buildEdited($input, $old, $userId, $rec);
    }


    /** Validated record from the editable fields; $old is the stored record or an empty object for a new memory. */
    protected static function buildEdited($input, $old, $userId, &$rec)
    {
        $input = clone $input;
        cls::get(__CLASS__)->invoke('BeforePrepareClientInput', array(&$input, $old, $userId));
        // Copy only editable fields; preserve creation, source and approval attribution.
        $rec = clone $old;
        $text = $input->text ?? '';
        if (!is_string($text) || !preg_match('//u', $text)) return array('text' => 'Невалиден текст.');
        $rec->text = preg_replace('/^\s+|\s+$/u', '', $text);
        if ($rec->text === '' || mb_strlen($rec->text) > self::MAX_TEXT_LEN) return array('text' => 'Въведете знание от 1 до 500 знака.');
        $rec->userId = !empty($input->userId) ? (int) $input->userId : null;
        if ($rec->userId && $rec->userId !== (int) ($old->userId ?? 0)) {
            if ($rec->userId !== (int) $userId && !core_Users::haveRole('aiMaster,admin', $userId)) return array('userId' => 'Може да ограничавате бележката само до своя потребител.');
            if (!core_Users::fetch($rec->userId)) return array('userId' => 'Несъществуващ потребител.');
        }
        $rec->folderId = empty($rec->objectKey) && !empty($input->folderId) ? (int) $input->folderId : null;
        if ($rec->folderId && $rec->folderId !== (int) ($old->folderId ?? 0) && !doc_Folders::haveRightFor('single', $rec->folderId, $userId)) return array('folderId' => 'Нямате достъп до избраната папка.');
        $name = trim($input->skillKey ?? '');
        $rec->skillKey = $name !== '' ? $name : null;
        if ($name !== '' && $name !== ($old->skillKey ?? '')) {
            $rec->skillKey = ai_DialogExtras::findSkillKey($name);
            if ($rec->skillKey === null) return array('skillKey' => 'Няма активно умение с това име.');
        }
        $rec->identityHash = self::getIdentityHash($rec);
        $duplicate = self::fetch(array("#identityHash = '[#1#]'", $rec->identityHash), '*', false);
        if ($duplicate && (int) ($duplicate->id ?? 0) !== (int) ($old->id ?? 0)) {
            return array('text' => ($duplicate->state ?? null) === 'rejected' ? 'Такава бележка е оттеглена - възстановете я.' : 'Вече има бележка със същия текст и обхват.');
        }
        if ($rec->identityHash !== ($old->identityHash ?? '') || $rec->text !== ($old->text ?? '')) {
            $rec->state = self::needsApproval($rec, $userId) ? 'proposed' : 'active';
            $rec->approvedOn = $rec->approvedBy = null;
        }

        return array();
    }


    protected static function getIdentityHash($rec)
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $rec->text ?? ''), 'UTF-8');

        if (!empty($rec->objectKey)) $normalized = $rec->objectKey . "\n" . $normalized;
        return hash('sha256', json_encode(array((int) ($rec->userId ?? 0), (int) ($rec->folderId ?? 0), (string) ($rec->skillKey ?? ''), $normalized), JSON_UNESCAPED_UNICODE));
    }


    /** Fingerprint of the text, scope and state as written in the file: an entry that still has it is not edited, and an edited one applies only while the stored memory has it. */
    protected static function getEntryRev($entry)
    {
        $parts = array();
        foreach (array('text', 'user', 'folder', 'skill', 'state') as $key) $parts[] = (string) ($entry[$key] ?? '');

        return substr(md5(json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 12);
    }


    /**
     * Active memories and the user's own proposals whose every populated scope key matches:
     * the user, an established folder and a loaded skill. The newest DELIVERY_LIMIT, oldest first.
     *
     * @param int   $userId
     * @param array $folderIds
     * @param array|null $skillKeys  null - към което и да е умение
     * @param int   $limit
     *
     * @return array  id => rec
     */
    public static function getMatching($userId, $folderIds, $skillKeys, $limit = self::DELIVERY_LIMIT)
    {
        $userId = (int) $userId;
        if (!self::isAiUser($userId)) return array();
        $folderIds = array_map('intval', (array) $folderIds);
        $query = self::getQuery();
        $query->where('#objectKey IS NULL');
        $folderIds = array_filter($folderIds);
        $query->where($folderIds ? '#folderId IS NULL OR #folderId IN (' . implode(',', $folderIds) . ')' : '#folderId IS NULL');
        $query->where("#state IN ('active', 'proposed')");
        $query->where(array("#state = 'active' OR #createdBy = [#1#]", $userId));
        $query->where("#userId IS NULL OR #userId = {$userId}");
        $query->orderBy('modifiedOn', 'DESC');
        $res = array();
        while (count($res) < $limit && ($rec = $query->fetch())) {
            if (!empty($rec->objectKey)) continue;
            if (!empty($rec->folderId) && !in_array((int) $rec->folderId, $folderIds, true)) continue;
            if (!empty($rec->skillKey) && $skillKeys !== null && !in_array($rec->skillKey, (array) $skillKeys, true)) continue;
            if (self::canAccess($rec, $userId)) $res[(int) $rec->id] = $rec;
        }

        return array_reverse($res, true);
    }


    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $userId = (int) core_Users::getCurrent();
        $data->query->where('#objectKey IS NULL OR #folderId IS NULL');
        // Legacy lessons retain their ownership rules. Object-bound lessons also require access to their target.
        $typed = self::getQuery();
        $typed->where('#objectKey IS NOT NULL AND #folderId IS NULL');
        if (!core_Users::haveRole('aiMaster,admin', $userId)) $typed->where("#createdBy = {$userId}");
        $typed->show('id,objectKey,folderId,userId');
        $hidden = array();
        while ($rec = $typed->fetch()) {
            if (!empty($rec->objectKey) && !self::canAccess($rec, $userId)) $hidden[] = (int) $rec->id;
        }
        if ($hidden) $data->query->notIn('id', $hidden);
        $data->query->orderBy('id', 'DESC');
        if (core_Users::haveRole('aiMaster,admin', $userId)) return;
        $data->query->where("#createdBy = {$userId}");
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $sessionId = (int) ($rec->sourceSessionId ?? 0);
        if ($url = ai_DialogEngine::getSessionUrl($sessionId)) {
            $row->sourceSessionId = ht::createLink('№' . $sessionId, $url);
        } else {
            unset($row->sourceSessionId);
        }
        if (!empty($rec->skillKey)) $row->skillKey = core_Type::escape(ai_DialogExtras::getSkillTitle($rec->skillKey));
        if ($mvc->haveRightFor('approve', $rec)) {
            $row->state = ($row->state ?? '') . ' ' . ht::createLink('Одобри', array($mvc, 'approve', $rec->id ?? null, 'ret_url' => true), 'Одобряване на обща бележка?');
        }
        $mvc->invoke('AfterPrepareClientRow', array(&$row, $rec));
    }
}
