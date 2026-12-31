<?php


/**
 * Редактор в браузъра. Само обвивката в bgERP има достъп до сесията и файловете.
 *
 * @package   minipaint
 * @license   GPL 3
 */
class minipaint_Editor extends core_BaseClass
{
    const FORMATS = array('png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp');
    const MAX_PROJECT = 33554432;
    const MAX_PIXELS = 40000000;
    const IMAGE_CALLBACK = 'minipaintImage';


    public static function canEdit($file)
    {
        return self::canInsertImage($file) && fileman_Files::haveRightFor('editcontent', $file)
            && fileman_Buckets::fetchField($file->bucketId, 'maxSize') > 0;
    }


    /** За вмъкване на растера не е нужно право за промяна на оригинала. */
    private static function canInsertImage($file)
    {
        return $file && !empty($file->fileHnd) && empty($file->_version) && ($file->state ?? '') !== 'rejected'
            && isset(self::FORMATS[fileman_Files::getExt($file->name ?? '')])
            && core_Packs::isInstalled('minipaint') && haveRole('user')
            && fileman_Files::haveRightFor('single', $file) && fileman_Files::haveRightFor('download', $file)
            && fileman_Versions::canReadVersion($file) && fileman_FileSafety::canProcess($file);
    }


    /** Само форматите, разрешени за нов файл в тази кофа. */
    public static function formatsFor($bucketId)
    {
        if (!$bucketId || !core_Packs::isInstalled('minipaint') || !haveRole('user')
            || !fileman_Files::haveRightFor('editcontent') || !fileman_Upload::haveRightFor('add') || !fileman_Buckets::canAddFileToBucket($bucketId)) {
            return array();
        }
        $bucket = fileman_Buckets::fetch($bucketId);
        if (empty($bucket->maxSize)) {
            return array();
        }
        $allowed = arr::make(trim((string) $bucket->extensions), true);
        $formats = $allowed ? array_intersect_key(self::FORMATS, $allowed) : self::FORMATS;

        return array_unique($formats);
    }


    private static function file($fh)
    {
        expect($fh && !fileman_Versions::parseHnd($fh));
        $file = fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), '*', false);
        expect(self::canEdit($file));

        return $file;
    }


    public function act_Edit()
    {
        requireRole('user');
        $file = self::file(Request::get('fh', 'varchar'));
        fileman_Files::logRead('Редактиране с miniPaint', $file->id);
        fileman_Log::updateLogInfo($file->fileHnd, 'preview');

        return $this->editor($file->bucketId, $file);
    }


    public function act_New()
    {
        requireRole('user');

        return $this->editor(fileman_Buckets::fetchByName('Notes'));
    }


    /** Подписваме адреса на „Последни“ при всяко отваряне на избора. */
    public function act_Images()
    {
        requireRole('user');
        expect(core_Packs::isInstalled('minipaint') && fileman_Log::haveRightFor('list'));
        $bucketId = fileman_Buckets::fetchByName('Notes');
        expect($bucketId && fileman_Buckets::canAddFileToBucket($bucketId));
        Request::setProtected('bucketId,callback,validUntil');

        return new Redirect(array('fileman_Log', 'Dialog', 'bucketId' => $bucketId, 'callback' => self::IMAGE_CALLBACK,
            'validUntil' => dt::addSecs(3600), 'fileType' => implode(',', array_keys(self::FORMATS))));
    }


    /** Вмъкваме само видимото изображение, без проекта и скритите му слоеве. */
    public function act_Image()
    {
        requireRole('user');
        $file = fileman_Files::fetchByFh(Request::get('fh', 'varchar'));
        expect(self::canInsertImage($file));
        fileman_Files::logRead('Вмъкване в miniPaint', $file->id);
        self::sendSource($file);
    }


    public function act_Dialog()
    {
        requireRole('user');
        Request::setProtected('bucketId,callback,validUntil');
        $until = Request::get('validUntil', 'datetime');
        if (fileman_Upload::checkLinkValidity($until, $tpl)) {
            return $tpl;
        }
        $bucketId = Request::get('bucketId', 'int');
        $callback = Request::get('callback', 'identifier');
        $back = array('fileman_Upload', 'dialog', 'bucketId' => $bucketId, 'callback' => $callback, 'validUntil' => $until);

        return $this->editor($bucketId, null, $until, $callback, $back);
    }


    /** Потвърждението на записа е обвързано с потребителя, целта и конкретния отворен таб. */
    private static function token($bucketId, $fh, $until, $session)
    {
        $context = array('minipaint', core_Users::getCurrent(), (int) $bucketId, (string) $fh, $until, $session);

        return hash_hmac('sha256', json_encode($context), EF_SALT . Mode::getPermanentKey());
    }


    /** Промяна само в скрит слой също прави отвореното копие остаряло. */
    private static function revision($file, $project)
    {
        // Новите идентификатори са числа, а след прочит от MySQL са низове.
        return hash_hmac('sha256', json_encode(array((int) $file->id, $file->name, (int) $file->dataId,
            (int) ($project->projectId ?? 0))), EF_SALT);
    }


    private static function state($bucketId, $file, $project, $until, $session)
    {
        $fh = $file->fileHnd ?? '';

        return array(
            'fh' => $fh, 'name' => $file->name ?? '',
            'revision' => $file ? self::revision($file, $project) : '',
            'token' => self::token($bucketId, $fh, $until, $session),
            'single' => $file ? toUrl(array('fileman_Files', 'single', $fh)) : '',
            'edit' => $file ? toUrl(array('minipaint_Editor', 'edit', 'fh' => $fh)) : '',
        );
    }


    private function editor($bucketId, $file = null, $until = null, $callback = null, $back = null)
    {
        $formats = self::formatsFor($bucketId);
        expect($file || $formats);
        $until = $until ?: dt::addSecs(86400);
        $session = 'minipaint-' . bin2hex(random_bytes(16));
        $project = $file ? minipaint_Projects::forImage($file) : null;
        $state = self::state($bucketId, $file, $project, $until, $session);
        $options = array(
            'state' => $state, 'bucket' => (int) $bucketId, 'until' => $until, 'session' => $session,
            'formats' => $formats, 'callback' => $callback, 'dialog' => (bool) $back,
            'back' => toUrl($back ?: array('fileman_Log', 'list')),
            'store' => toUrl(array($this, 'store')),
            'images' => toUrl(array($this, 'images')), 'image' => toUrl(array($this, 'image')),
            'insertTitle' => tr('Вмъкване от моите файлове||Insert from My Files'), 'close' => tr('Затвори||Close'),
            'cannotInsert' => tr('Неуспешно вмъкване. Изберете достъпно изображение в PNG, JPEG или WebP.||Cannot insert image. Choose an accessible PNG, JPEG or WebP file.'),
            'newUrl' => toUrl(array($this, 'new')),
            'source' => $file ? toUrl(array($this, 'source', 'fh' => $file->fileHnd, 'revision' => $state['revision'])) : '',
            'bundle' => sbf('minipaint/5.0.1/bundle.js', ''), 'bridge' => sbf('minipaint/js/frame.js', ''),
            'lang' => core_Lg::getCurrent(), 'maxProject' => self::MAX_PROJECT, 'maxPixels' => self::MAX_PIXELS,
            'loading' => tr('Зареждане…||Loading…'),
            'saving' => tr('Записване…||Saving…'),
            'saved' => tr('Записано||Saved'),
            'failed' => tr('Неуспешен запис. Проверете връзката и размера на файла.||Save failed. Check your connection and file size.'),
            'cannotOpen' => tr('Изображението не може да се отвори. Презаредете страницата.||Cannot open the image. Reload the page.'),
            'large' => tr('Изображението или проектът е твърде голям.||Image or project too large.'),
            'defaultName' => tr('Изображение||Image'),
            'newTitle' => tr('Ново изображение||New image'), 'copyTitle' => tr('Запази като||Save as'),
            'leave' => tr('Има незаписани промени. Да се затвори ли редакторът?||Discard unsaved changes?'),
            'unattached' => tr('Файлът е записан. Можете да го прикачите от „Последни“.||File saved. Attach it from Recent files.'),
        );
        Mode::set('wrapper', 'page_PureHtml');
        $tpl = getTplFromFile('minipaint/tpl/Editor.shtml');
        fileman_EditorPage::prepare($tpl, 'img/16/palette.png');
        $tpl->replace(ht::escapeAttr(json_encode($options, JSON_HEX_TAG)), 'OPTIONS');
        $tpl->replace(getTplFromFile('minipaint/5.0.1/body.shtml'), 'CANVAS');
        $tpl->append(core_ET::escape(core_Type::escape($state['name'] ?: $options['newTitle'])) . ' • miniPaint', 'PAGE_TITLE');
        $tpl->replace('UTF-8', 'ENCODING');
        $tpl->push('Cache-Control: no-store', 'HTTP_HEADER');
        $tpl->push('minipaint/css/editor.css', 'CSS');
        fileman_Files::addPickerAssets($tpl, false);
        $tpl->push('minipaint/js/editor.js', 'JS');

        return $tpl;
    }


    /** Няма публичен линк към оригинала или скритите слоеве. */
    public function act_Source()
    {
        requireRole('user');
        $file = self::file(Request::get('fh', 'varchar'));
        $project = minipaint_Projects::forImage($file);
        expect(hash_equals(self::revision($file, $project), (string) Request::get('revision', 'varchar')));
        self::sendSource($file, $project);
    }


    private static function sendSource($file, $project = null)
    {
        $id = $project->projectId ?? $file->dataId;
        $path = fileman_Data::getGoodFilePath($id, false);
        expect(is_readable($path));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment');
        if ($project) {
            fileman_FileSafety::requireAllowed((object) array('dataId' => $id));
            $json = gzdecode(file_get_contents($path), self::MAX_PROJECT);
            expect($json !== false);
            header('Content-Type: application/json');
            echo $json;
        } else {
            $mime = self::FORMATS[fileman_Files::getExt($file->name)];
            expect(self::imageInfo($path, $mime));
            header('Content-Type: ' . $mime);
            readfile($path);
        }
        core_App::shutdown();
    }


    public static function imageInfo($path, $mime)
    {
        $size = @getimagesize($path);

        return $size && $size['mime'] === $mime && $size[0] > 0 && $size[1] > 0
            && $size[0] <= 16384 && $size[1] <= 16384 && $size[0] * $size[1] <= self::MAX_PIXELS ? $size : null;
    }


    public static function validProject($json, $image)
    {
        $doc = json_decode($json, true, 64);
        if (!$doc || !is_array($doc['layers'] ?? null) || !$doc['layers'] || !is_array($doc['data'] ?? null)
            || ($doc['info']['width'] ?? null) !== $image[0] || ($doc['info']['height'] ?? null) !== $image[1]) {
            return false;
        }
        foreach ($doc['layers'] as $layer) {
            if (!is_array($layer) || !isset($layer['id'])) {
                return false;
            }
        }
        foreach ($doc['data'] as $entry) {
            if (!isset($entry['id'])) {
                return false;
            }
            foreach (array('data', 'mask') as $key) {
                if (isset($entry[$key]) && (!is_string($entry[$key])
                    || !preg_match('~^data:image/(png|jpeg|webp);base64,~i', $entry[$key]))) {
                    return false;
                }
            }
        }

        return true;
    }


    public function act_Store()
    {
        requireRole('user');
        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && core_Packs::isInstalled('minipaint'));
        $bucketId = Request::get('mpBucket', 'int');
        $fh = (string) Request::get('fh', 'varchar');
        $session = Request::get('mpSession', 'varchar');
        $until = Request::get('mpUntil', 'datetime');
        expect($bucketId && $session && $until && hash_equals(self::token($bucketId, $fh, $until, $session),
            (string) Request::get('mpToken', 'varchar')));
        if ($error = fileman_Upload::checkLinkValidity($until)) {
            core_App::outputJson(array('error' => $error));
        }

        $copy = (bool) Request::get('copy', 'int');
        $file = $fh ? self::file($fh) : null;
        expect(!$file || $file->bucketId == $bucketId);
        $new = !$file || $copy;
        $name = $new ? trim((string) Request::get('mpName', 'varchar')) : $file->name;
        $ext = fileman_Files::getExt($name);
        if ($new) {
            $formats = self::formatsFor($bucketId);
            expect(in_array(self::FORMATS[$ext] ?? null, $formats, true));
            if (!preg_match('~^[^/\\\\\x00-\x1f<>:"|?*]+[.](png|jpe?g|webp)$~iuD', $name) || mb_strlen($name) > 160) {
                core_App::outputJson(array('error' => tr('Невалидно име на изображението.||Invalid image name.')));
            }
        }
        $raster = $_FILES['image']['tmp_name'] ?? '';
        $layers = $_FILES['project']['tmp_name'] ?? '';
        if (!is_string($raster) || !is_string($layers) || !is_uploaded_file($raster) || !is_uploaded_file($layers)
            || $_FILES['image']['error'] || $_FILES['project']['error'] || filesize($layers) > self::MAX_PROJECT) {
            core_App::outputJson(array('error' => tr('Проверете размера на изображението и слоевете.||Check image and layer size.')));
        }
        $errors = array();
        if (!fileman_Buckets::isValid($errors, $bucketId, $name, $raster)) {
            core_App::outputJson(array('error' => strip_tags(tr(implode(' ', $errors)))));
        }
        $size = self::imageInfo($raster, self::FORMATS[$ext]);
        $json = file_get_contents($layers);
        if (!$size || !self::validProject($json, $size)) {
            core_App::outputJson(array('error' => tr('Невалидно изображение или слоеве.||Invalid image or layers.')));
        }

        $compressed = gzencode($json, 3);
        unset($json);
        expect($compressed);
        $lock = 'minipaint-' . ($fh ?: $session);
        if (!core_Locks::obtain($lock, 60)) {
            core_App::outputJson(array('error' => tr('Извършва се друг запис. Опитайте отново.||Another save is in progress. Try again.')));
        }
        Mode::push('officeFileSave', true);
        try {
            $result = $this->store($file, $bucketId, $new, $name, $raster, $compressed, $session, $until);
        } finally {
            Mode::pop('officeFileSave');
            core_Locks::release($lock);
        }
        core_App::outputJson($result);
    }


    private function store($file, $bucketId, $new, $name, $raster, $compressed, $session, $until)
    {
        $previous = null;
        if (!$new) {
            $fh = $file->fileHnd;
            $file = self::file($fh);
            $previous = minipaint_Projects::forImage($file);
            $revision = (string) Request::get('revision', 'varchar');
            if (!hash_equals(self::revision($file, $previous), $revision)) {
                return self::changed();
            }
        }
        $projectId = fileman_Data::absorb($compressed, 'string')->id;
        fileman_FileSafety::requireAllowed((object) array('dataId' => $projectId));
        if ($new) {
            $bucket = fileman_Buckets::fetchField($bucketId, 'name');
            $fh = fileman_Files::absorb($raster, $bucket, $name, 'file', true);
            expect($fh);
            $file = fileman_Files::fetchByFh($fh);
        } else {
            $dataId = fileman_Data::absorb($raster)->id;
            if (!fileman_Versions::saveData($fh, $dataId, $session, null, $file->dataId, $conflict)) {
                return $conflict ? self::changed() : array('error' => tr('Файлът е зает. Опитайте отново.||File busy. Try again.'));
            }
            $file->dataId = $dataId;
        }
        minipaint_Projects::attach($file, $projectId, $previous);
        fileman_Files::logWrite($new ? 'Създаване с miniPaint' : 'Запис с miniPaint', $file->id);

        return self::state($bucketId, $file, (object) array('projectId' => $projectId), $until, $session);
    }


    private static function changed()
    {
        return array('error' => tr('Файлът или слоевете са променени. Запазете като копие или отворете отново.||File or layers changed. Save a copy or reopen.'));
    }
}
