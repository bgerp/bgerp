<?php


/**
 * Един пишещ таб на файл. В сесията пазим данни за редактора и формата, без текста.
 */
class textedit_Sessions extends core_BaseClass
{
    const LEASE_MINUTES = 3;


    public static function canOpen($file)
    {
        if (empty($file->fileHnd) || empty($file->dataId) || ($file->state ?? '') === 'rejected'
            || !core_Packs::isInstalled('textedit') || ($file->fileLen ?? 0) > textedit_Setup::get('MAX_SIZE')) {

            return false;
        }
        $ext = fileman_Files::getExt($file->name ?? '');
        $extensions = arr::make(strtolower((string) textedit_Setup::get('EXTENSIONS')), true);

        // Не предлагаме два редактора, ако изрично са включили txt или csv в Euro-Office.
        return $ext && isset($extensions[$ext]) && fileman_Files::haveRightFor('single', $file)
            && fileman_Files::haveRightFor('download', $file) && fileman_FileSafety::canProcess($file)
            && !(core_Packs::isInstalled('eurooffice') && eurooffice_Sessions::canOpen($file));
    }


    public static function canEdit($file)
    {
        return !empty($file->fileHnd) && empty($file->_version) && core_Users::getCurrent() > 0
            && fileman_Files::haveRightFor('editcontent', $file);
    }


    public static function isOpen($fh)
    {
        return (bool) core_Permanent::get('textedit_' . $fh);
    }


    /**
     * Самото показване или предварително зареждане на страницата не заема файла.
     */
    public function act_Edit()
    {
        $fh = Request::get('fh');
        expect404(is_string($fh));
        expect404($file = fileman_Files::fetchByFh($fh));
        fileman_Files::requireRightFor('single', $file);
        expect404(self::canOpen($file));
        Mode::set('wrapper', 'page_Empty');
        $tpl = getTplFromFile('textedit/tpl/Editor.shtml');
        fileman_EditorPage::prepare($tpl, 'img/32/text.png');
        $ext = fileman_Files::getExt($file->name ?? '');
        $aliases = array('txt' => 'text', 'log' => 'text', 'csv' => 'text', 'tsv' => 'text', 'markdown' => 'md',
            'htm' => 'html', 'yml' => 'yaml', 'jsonl' => 'json');
        $config = codemirror_Editor::load($tpl, $aliases[$ext] ?? $ext);
        $config['url'] = toUrl(array(get_called_class(), 'session', 'fh' => $file->fileHnd ?? '', 'ajax_mode' => 1));
        $config['heartbeat'] = self::LEASE_MINUTES * 60 * 1000 / 3;
        if (!empty($file->_version)) {
            $current = fileman_Files::fetchByFh($file->_fileHnd ?? '');
            if (self::canOpen($current) && self::canEdit($current)) {
                $config['current'] = toUrl(array(get_called_class(), 'edit', 'fh' => $current->fileHnd ?? ''));
            }
        }
        $tpl->replace(ht::escapeAttr(json_encode($config)), 'CONFIG');
        $name = core_ET::escape(core_Type::escape($file->name ?? ''));
        $tpl->prepend($name, 'PAGE_TITLE');
        $tpl->replace($name, 'NAME');
        $tpl->push('textedit/css/editor.css', 'CSS');
        $tpl->push('textedit/js/editor.js', 'JS');
        jquery_Jquery::run($tpl, 'texteditInit();');

        return $tpl;
    }


    /**
     * JSON запазва буквалния текст и новите редове. Ключът на таба не влиза в URL и логовете.
     */
    public function act_Session()
    {
        $fh = Request::get('fh');
        expect404(is_string($fh) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && fileman_ChunkedUpload::getContentType() === 'application/json');
        $limit = 4 * (int) textedit_Setup::get('MAX_SIZE') + 1024;
        $body = file_get_contents('php://input', false, null, 0, $limit + 1);
        expect404(is_string($body));
        if (strlen($body) > $limit) {
            core_App::outputJson(array('status' => 'size'));
        }
        $request = json_decode($body, true, 4);
        expect404(is_array($request));
        core_App::outputJson(self::handle($fh, $request));
    }


    /**
     * Заемането, подновяването, записът и освобождаването са взаимно изключващи се.
     */
    public static function handle($fh, $request)
    {
        $action = $request['action'] ?? '';
        $version = fileman_Versions::parseHnd($fh);
        if (!fileman_Files::isFileHnd($version[0] ?? $fh) || ($version && $action !== 'open')) {

            return array('status' => 'denied');
        }
        $key = 'textedit_' . $fh;
        if (!core_Locks::obtain($key, 30, 5)) {

            return array('status' => 'busy');
        }

        try {
            $file = fileman_Files::fetchByFh($fh);
            if (!self::canOpen($file) || $fh !== ($file->fileHnd ?? '')) {

                return array('status' => 'denied');
            }
            if ($action === 'open') {

                return self::open($file, $key);
            }
            if ($action === 'check') {
                // Читателят не заема файла и не подновява чуждото заключване.
                return self::canEdit($file) ? self::lockStatus($fh, $key) : array('status' => 'readonly');
            }

            $session = core_Permanent::get($key);
            $token = $request['token'] ?? null;
            if (!isset($session->owner, $session->dataId, $session->name, $session->format, $session->versionKey, $session->seq)
                || !is_string($token) || !hash_equals($session->owner, self::owner($token))) {

                return array('status' => 'expired');
            }
            if ($action === 'close') {
                core_Permanent::remove($key);

                return array('status' => 'closed');
            }
            if (!self::canEdit($file)) {
                core_Permanent::remove($key);

                return array('status' => 'denied');
            }
            if ($session->dataId != ($file->dataId ?? null) || $session->name !== ($file->name ?? '')) {
                core_Permanent::remove($key);

                return array('status' => 'changed');
            }
            if ($action === 'ping') {
                $status = 'active';
            } elseif ($action === 'save' && is_string($request['text'] ?? null) && is_int($request['seq'] ?? null)) {
                $status = self::saveText($file, $session, $request['text'], $request['seq']);
            } else {

                return array('status' => 'denied');
            }

            if ($status === 'changed' || $status === 'denied') {
                core_Permanent::remove($key);
            } else {
                // Включително при подновяване на сесия от предишната версия на редактора.
                $session->userId = core_Users::getCurrent();
                expect(core_Permanent::set($key, $session, self::LEASE_MINUTES));
            }

            return array('status' => $status);
        } finally {
            core_Locks::release($key);
        }
    }


    private static function owner($token)
    {
        return hash('sha256', core_Users::getCurrent() . '|' . Mode::getPermanentKey() . '|' . $token);
    }


    /**
     * Името се изпраща само на powerUser. Ключът на пишещия таб никога не се връща тук.
     */
    private static function lockStatus($fh, $key)
    {
        $session = core_Permanent::get($key);
        if (!$session && !fileman_Files::isBeingEdited($fh)) {

            return array('status' => 'available');
        }
        $result = array('status' => 'locked');
        $userId = (int) ($session->userId ?? 0);
        if ($userId > 0 && core_Users::isPowerUser()) {
            if ($userId === (int) core_Users::getCurrent()) {
                $result['ownTab'] = true;
            } else {
                $result['editor'] = core_Users::fetchField($userId, 'names') ?: core_Users::getNick($userId);
            }
        }

        return $result;
    }


    private static function open($file, $key)
    {
        $fh = $file->fileHnd ?? '';
        $bytes = fileman_Files::getContent($fh);
        if (!is_string($bytes) || strlen($bytes) !== (int) ($file->fileLen ?? -1)) {

            return array('status' => 'unavailable');
        }
        $text = textedit_Text::decode($bytes, $format);
        if ($text === null) {

            return array('status' => 'binary');
        }
        $result = array('text' => $text, 'encoding' => $format['encoding'], 'status' => 'readonly');
        if (!empty($file->_version)) {
            $result['status'] = 'historical';
            $result['version'] = (int) $file->_version;
        } elseif (self::canEdit($file)) {
            // Същият ключ като при saveData(), за да няма празнина спрямо записа на чернова.
            $versionLock = fileman_Versions::getLockKey($fh);
            if (!core_Locks::obtain($versionLock)) {

                return array('status' => 'busy');
            }
            try {
                $current = fileman_Files::fetchField(array("#fileHnd = '[#1#]'", $fh), 'dataId', false);
                if (!$current || $current != ($file->dataId ?? null)) {

                    return array('status' => 'changed');
                }
                $lock = self::lockStatus($fh, $key);
                if ($lock['status'] === 'locked') {
                    $result = $lock + $result;
                } else {
                    $token = bin2hex(random_bytes(24));
                    $session = (object) array('owner' => self::owner($token), 'userId' => core_Users::getCurrent(),
                        'dataId' => $current, 'name' => $file->name ?? '',
                        'versionKey' => 'textedit-' . bin2hex(random_bytes(16)), 'format' => $format, 'seq' => 0);
                    expect(core_Permanent::set($key, $session, self::LEASE_MINUTES));
                    $result['token'] = $token;
                    $result['status'] = 'active';
                    if ($format['mixed']) {
                        $result['mixedEol'] = $format['eol'];
                    }
                }
            } finally {
                core_Locks::release($versionLock);
            }
        }
        fileman_Files::logRead(isset($result['token']) ? 'Редактиране на текст' : 'Отваряне на текст', $file->id ?? null);

        return $result;
    }


    /**
     * Поредният номер пази от закъсняла заявка след прекъсване на връзката.
     * expectedDataId пази и от промяна извън редактора (напр. възстановена версия).
     */
    private static function saveText($file, $session, $text, $seq)
    {
        if ($seq <= 0 || $seq < $session->seq) {

            return 'stale';
        }
        $bytes = textedit_Text::encode($text, $session->format);
        if ($bytes === null) {

            return 'encoding';
        }
        $bucket = fileman_Buckets::fetch($file->bucketId ?? 0);
        if (!$bucket || strlen($bytes) > textedit_Setup::get('MAX_SIZE')
            || (isset($bucket->maxSize) && strlen($bytes) > $bucket->maxSize)) {

            return 'size';
        }

        $dataId = fileman_Data::absorb($bytes, 'string')->id ?? null;
        expect($dataId);
        if ($seq === $session->seq) {
            // Повторен опит след успешно записване с изгубен отговор.
            return $session->dataId == $dataId ? 'saved' : 'stale';
        }
        Mode::push('officeFileSave', true);
        try {
            $version = fileman_Versions::saveData($file->fileHnd ?? '', $dataId, $session->versionKey, null, $session->dataId, $conflict);
        } catch (fileman_exception_UnsafeFile $e) {

            return 'denied';
        } finally {
            Mode::pop('officeFileSave');
        }
        if (!$version) {

            return $conflict === 'changed' ? 'changed' : 'busy';
        }
        if ($session->dataId != $dataId) {
            fileman_Files::logWrite('Промяна на текст', $file->id ?? null);
        }
        $session->dataId = $dataId;
        $session->seq = $seq;

        return 'saved';
    }
}
