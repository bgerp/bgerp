<?php


/**
 * Клас 'fileman_Upload' - качване на файлове от диалогов прозорец
 *
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_Upload extends core_Manager
{
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'fileman_DialogWrapper';
    
    
    /**
     * Заглавие
     */
    public $title = 'Качвания на файлове';
    
    
    public $canAdd = 'every_one';

    // Опашката в редактора и новите качвания за потребител в рамките на минута.
    const PASTE_MAX_FILES = 20;
    const PASTE_MAX_BYTES = 1073741824;
    const PASTE_TOTAL_FILES = 200;
    const PASTE_TOTAL_BYTES = 10737418240;


    private static function canUpload($bucketId)
    {
        return $bucketId && self::haveRightFor('add') && fileman_Buckets::canAddFileToBucket($bucketId);
    }


    /**
     * @todo Чака за документация...
     */
    public function act_Dialog()
    {
        // Дали ще качаваме много файлове едновременно
        $allowMultiUpload = false;

        Request::setProtected('callback, bucketId, validUntil');

        $validUntil = Request::get('validUntil', 'datetime');

        // Вземаме callBack'а
        if ($callback = Request::get('callback', 'identifier')) {
            // Ако файловете ще се добавят в richText
            if (stripos($callback, 'placeFile_') !== false) {
                // Позволяваме множествено добавяне
                $allowMultiUpload = true;
            }
        }

        // Вземаме id' то на кофата
        $bucketId = Request::get('bucketId', 'int');
        expect404($bucketId && fileman_Buckets::fetch($bucketId));
        if (!self::canUpload($bucketId)) {
            $tpl = new ET('<div class="red">' . tr('Нямате право за качване тук|*. |Обновете предишната страница и опитайте пак') . '</div>');

            return $this->renderDialog($tpl);
        }

        // Шаблона с качените файлове и грешките
        $add = new ET('<div id="add-file-info"><div id="add-error-info">[#ERR#]</div><div id="add-success-info">[#ADD#]</div></div>');

        // Ако има id на кофата
        if ($bucketId) {

            // Вземаме максималния размер за файл в кофата
            $maxAllowedFileSize = fileman_Buckets::fetchField($bucketId, 'maxSize');
        }

        $tpl = $this->getProgressTpl($allowMultiUpload, $maxAllowedFileSize);

        $tpl->prepend($add);

        $this->checkLinkValidity($validUntil, $tpl);

        return $this->renderDialog($tpl);
    }


    /**
     * Проверява валидността на линка за качване
     *
     * @param $tpl
     * @param $validUntil
     *
     * @return null|string
     */
    public static function checkLinkValidity($validUntil, &$tpl = null)
    {
        if (!$validUntil || $validUntil < dt::now()) {
            $msg = tr('Тази връзка вече не е активна!|* Обновете предишната страница и опитайте пак!');
            $tpl = new ET('<div class="red">' . $msg . '</div>');

            return $msg;
        }

        return null;
    }


    /**
     * Адресът за поставяне не е валиден за диалога. Сесийното потвърждение не влиза в URL-а.
     */
    public static function getPasteOptions($bucketId, $kind = 'file')
    {
        if (core_Users::getCurrent() <= 0 || !haveRole('user') || !self::canUpload($bucketId)) {
            return array();
        }

        Request::setProtected('rtBucketId,rtKind,validUntil');
        $until = dt::addSecs(3600);
        $url = array('fileman_Upload', 'upload', 'rtBucketId' => $bucketId, 'rtKind' => $kind, 'validUntil' => $until, 'ajax_mode' => 1);

        return array('url' => toUrl($url), 'token' => self::pasteToken($kind, $bucketId, $until),
            'maxSize' => (int) fileman_Buckets::fetchField($bucketId, 'maxSize'));
    }


    private static function pasteToken($kind, $bucketId, $until)
    {
        $context = 'richtext|' . core_Users::getCurrent() . '|' . $kind . '|' . (int) $bucketId . '|' . $until;

        return hash_hmac('sha256', $context, EF_SALT . Mode::getPermanentKey());
    }


    /**
     * Броим само началото на файл. Повторена част не изразходва още една квота.
     * Заключваме заедно броячите за потребителя и за цялата инсталация.
     */
    private static function reservePaste($size)
    {
        $key = 'filemanRichtextPaste';
        $userId = (int) core_Users::getCurrent();
        $now = time();
        if (!core_Locks::obtain($key, 5, 2, 0.1)) {
            return false;
        }

        try {
            $recent = array();
            $count = 0;
            $bytes = $total = $size;
            foreach ((array) core_Permanent::get($key) as $entry) {
                if ($entry[0] <= $now - 60) {
                    continue;
                }
                $recent[] = $entry;
                $total += $entry[2];
                if ($entry[1] === $userId) {
                    $count++;
                    $bytes += $entry[2];
                }
            }
            if ($count >= self::PASTE_MAX_FILES || $bytes > self::PASTE_MAX_BYTES ||
                count($recent) >= self::PASTE_TOTAL_FILES || $total > self::PASTE_TOTAL_BYTES) {
                return false;
            }
            $recent[] = array($now, $userId, $size);

            return (bool) core_Permanent::set($key, $recent, 2);
        } finally {
            core_Locks::release($key);
        }
    }


    /**
     * Ограничаваме едновременната обработка на части, без да задържаме
     * заключване между заявките на бавен или прекъснал клиент.
     */
    private static function lockPasteSlot($scope, $limit)
    {
        $start = random_int(0, $limit - 1);
        for ($i = 0; $i < $limit; $i++) {
            $key = 'rtPaste|' . $scope . '|' . (($start + $i) % $limit);
            if (core_Locks::obtain($key, 120, 0)) {
                return $key;
            }
        }

        return null;
    }


    /**
     * Качване на файлове чрез AJAX
     */
    public function act_Upload()
    {
        Request::setProtected('callback, bucketId, validUntil, rtBucketId, rtKind');
        $kind = Request::get('rtKind');
        $bucketId = Request::get($kind ? 'rtBucketId' : 'bucketId', 'int');
        $callback = Request::get('callback', 'identifier');
        $errors = array();
        $userSlot = $globalSlot = null;
        try {
            expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST', 'Очаква се POST');
            $groupId = null;
            if ($kind || isset($_SERVER['HTTP_X_RICHTEXT_PASTE'])) {
                expect(core_Users::getCurrent() > 0 && haveRole('user') && !$callback);
                expect(in_array($kind, array('file', 'image'), true) && $bucketId);
                expect(hash_equals(self::pasteToken($kind, $bucketId, Request::get('validUntil')), $_SERVER['HTTP_X_RICHTEXT_PASTE'] ?? ''));
                if ($kind === 'image') {
                    expect(core_Packs::isInstalled('cms'));
                    expect($groupId = cms_GalleryImages::getPasteGroupId($bucketId));
                    if (cms_GalleryImages::isSharedPasteGroup($groupId)) {
                        expect(($_SERVER['HTTP_X_RICHTEXT_SHARED'] ?? '') === (string) $groupId);
                    }
                }
            }
            expect(self::canUpload($bucketId), 'Нямате право за качване тук');
            if (self::checkLinkValidity(Request::get('validUntil', 'datetime'))) {
                if ($kind) {
                    $errors[] = 'Връзката за качване е изтекла. Запазете текста и обновете формата.||Upload link expired. Save your text and refresh the form.';
                }
                expect(false, 'Връзката за качване е изтекла');
            }
            $scope = $kind ? "richtext|{$kind}|{$bucketId}|{$groupId}" : 'fileman|' . $bucketId;
            if (fileman_ChunkedUpload::getContentType() === 'application/json') {
                $data = fileman_ChunkedUpload::readJson();
                expect(!empty($data['init']), 'Невалидно начало на качване');
                $files = fileman_ChunkedUpload::validateFiles(array($data), $bucketId, $errors);
                if ($kind && !self::reservePaste($files[0]['size'])) {
                    log_System::add('core_Users', 'Достигнат лимит за директно качване в ричтекст', core_Users::getCurrent(), 'notice', 3, 60);
                    $errors[] = 'Достигнат е лимитът за директно качване. Опитайте след минута.||Direct upload limit reached. Try again in a minute.';
                    expect(false, 'Лимит за директно качване');
                }
                $result = fileman_ChunkedUpload::begin($files, array('bucketId' => $bucketId, 'callback' => $callback), $scope);
                $result['fileHash'] = $files[0]['sha256'];
            } else {
                if ($kind) {
                    $userSlot = self::lockPasteSlot(core_Users::getCurrent(), 3);
                    if ($userSlot) {
                        $globalSlot = self::lockPasteSlot('all', 24);
                    }
                    if (!$globalSlot) {
                        $errors[] = 'Има много едновременни качвания. Опитайте отново.||Too many simultaneous uploads. Please retry.';
                        expect(false, 'Заето качване');
                    }
                }
                $result = fileman_ChunkedUpload::receive($scope, function ($files, $context) use ($kind, $groupId) {
                    if ($kind) {
                        return self::finishPaste($files, $context['bucketId'], $groupId);
                    }

                    $resEt = new ET();
                    $success = false;
                    $handles = self::makeUpload(array('ulfile' => $files), $context['bucketId'], $resEt, $context['callback'], $success);
                    expect($success && count($handles), 'Неуспешно качване на файла');

                    return array('ok' => true, 'fileName' => $files['name'][0], 'fh' => reset($handles),
                        'callback' => $context['callback'], 'res' => $resEt->getContent());
                });
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (core_exception_Expect $e) {
            // Отказът на кофата (разширение, размер) се показва както при старото качване
            $error = $errors ? implode('<br>', array_map('tr', $errors)) : tr('Неуспешно качване. Проверете файла и валидността на връзката.');
            $result = array('ok' => false, 'error' => $kind ? strip_tags($error) : $error);
        } catch (Throwable $e) {
            reportException($e);
            $result = array('ok' => false, 'error' => tr('Грешка при качване на файл'));
        } finally {
            if ($globalSlot) {
                core_Locks::release($globalSlot);
            }
            if ($userSlot) {
                core_Locks::release($userSlot);
            }
        }
        core_App::outputJson($result);
    }


    /**
     * Използваме само файла от завършеното качване. Повторена част връща същия резултат.
     */
    private static function finishPaste($files, $bucketId, $groupId)
    {
        if ($groupId) {
            cms_GalleryImages::checkPasteImage($files['name'][0], $files['tmp_name'][0]);
        }

        $handles = self::makeUpload(array('ulfile' => $files), $bucketId);
        expect($fh = reset($handles));
        $file = fileman_Files::fetchByFh($fh);
        expect(($file->bucketId ?? null) == $bucketId && fileman_FileSafety::canProcess($file));
        if ($groupId) {
            $rec = (object) array('groupId' => $groupId, 'src' => $fh, 'title' => '');
            expect(cms_GalleryImages::save($rec) && !empty($rec->title));

            $result = array('ok' => true, 'title' => $rec->title ?? '');
            // Същото действие и сесийно потвърждение като в списъка на галерията.
            $url = cls::get('cms_GalleryImages')->getDeleteUrl($rec);
            if ($url && !empty($rec->id)) {
                unset($url['ret_url']);
                $url['Cf'] = Request::getSessHash('delete' . $rec->id);
                $url['ajax_mode'] = $url['rtPaste'] = 1;
                $result['deleteUrl'] = toUrl($url);
            }

            return $result;
        }

        return array('ok' => true, 'fh' => $fh, 'fileName' => $file->name ?? '');
    }


    /**
     * Помощна функция за качвана на файловете
     *
     * @param array $files
     * @param integer $bucketId
     * @param null|core_ET $resEt
     * @param null|string $callback
     *
     * @return array
     */
    public static function makeUpload($files, $bucketId, &$resEt = null, $callback = null, &$success = null)
    {
        $resArr = array();
        $success = true;

        // Вземаме инфото на обекта, който ще получи файла
        $Buckets = cls::get('fileman_Buckets');

        // Обхождаме качените файлове
        foreach ((array) $files as $inputName => $inputArr) {

            foreach ((array) $inputArr['name'] as $id => $inpName) {
                $fh = null;
                $err = array();
                $fRec = null;

                // Ако файла е качен успешно
                if ($files[$inputName]['name'][$id] && $files[$inputName]['tmp_name'][$id]) {

                    // Ако има кофа
                    if ($bucketId) {

                        // Ако файла е валиден по размер и разширение - добавяме го към собственика му
                        if ($Buckets->isValid($err, $bucketId, $files[$inputName]['name'][$id], $files[$inputName]['tmp_name'][$id])) {
                            try {
                                $bucketName = fileman_Buckets::fetchField($bucketId, 'name');

                                $fh = fileman::absorb($files[$inputName]['tmp_name'][$id], $bucketName, $files[$inputName]['name'][$id]);
                            } catch (ErrorException $e) {
                                reportException($e);
                                self::logWarning('Грешка при качване на файл: ' . $e->getMessage());
                            }

                            if (isset($fh)) {
                                $fRec = fileman_Files::fetchByFh($fh);
                            }

                            if (isset($resEt)) {
                                $resEt->append($Buckets->getInfoAfterAddingFile($fh));

                                if ($callback && $fh && !$files[$inputName]['error'][$id]) {
                                    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
                                    $jsCallback = json_encode($callback, $flags);
                                    $jsHandle = json_encode($fh, $flags);
                                    $jsName = json_encode($fRec->name ?? '', $flags);
                                    $resEt->append("<script>if (window.opener) { if (window.opener[{$jsCallback}]({$jsHandle}, {$jsName}) != true) self.close(); else self.focus(); }</script>");
                                }
                            }
                        }
                    } else {
                        $err[] = 'Не е избрана кофа';
                    }
                }

                // Ако има грешка в $files за съответния файл
                if ($files[$inputName]['error'][$id]) {
                    // Ако са възникнали грешки при качването - записваме ги в променливата $err
                    switch ($files[$inputName]['error'][$id]) {
                        case 1: $err[] = tr('Размерът на файла надвишава ограничението, зададено в "php.ini"'); break;
                        case 2: $err[] = tr('Размерът на файла надвишава стойността на "MAX_FILE_SIZE" от формуляра'); break;
                        case 3: $err[] = tr('Файлът беше качен само частично'); break;
                        case 4: $err[] = tr('Не е качен файл'); break;
                        case 6: $err[] = tr('Временната директория не може да бъде намерена'); break;
                        case 7: $err[] = tr('Грешка при записване на файла на диска'); break;
                    }
                }

                // Ако има грешки, показваме ги в прозореца за качване
                if (!empty($err)) {
                    $escapedName = ht::escapeAttr($files[$inputName]['name'][$id]);
                    $error = new ET("<div class='upload-error'><ul>{$escapedName}[#ERR#]</ul></div>");

                    foreach ($err as $e) {
                        $error->append('<li>' . tr($e) . '</li>', 'ERR');
                        fileman_Files::logWarning('Грешка при добавяне на файл: ' . $e);
                        $success = false;
                    }
                    if (isset($resEt)) {
                        $resEt->append($error);
                    }
                } else {
                    if (isset($fh)) {
                        fileman_Files::logWrite('Качен файл', $fRec->id ?? null);
                        $resArr[$fh] = $fh;
                    }
                }
            }
        }

        return $resArr;
    }


    /**
     * Връща линк към подадения обект
     *
     * @param int $objId
     *
     * @return core_ET
     */
    public static function getLinkForObject($objId)
    {
        return ht::createLink(get_called_class(), array());
    }


    /**
     * @todo Чака за документация...
     */
    public function renderDialog_($tpl)
    {
        return $tpl;
    }


    /**
     * @todo Чака за документация...
     */
    public function getProgressTpl($allowMultiUpload = false, $maxAllowedFileSize = 0)
    {
        $uploadStr = tr('Качване') . ':';

        $multiple = '';
        if ($allowMultiUpload) {
            $multiple = 'multiple';
        }
        $message = tr("Изберете, поставете (Ctrl+V) или провлачете файл");
        $allowMultiUpload = (int) $allowMultiUpload;

        $tpl = new ET('
            <div role="status">
                <div id="uploadPreparation" hidden>' . tr('Обработва се') . ' <b></b>...</div>
            </div>
            <div id="uploads" class="uploads-holder"><div id="uploadsTitle" style="display: none;"><b><i>' . $uploadStr . '</i></b></div></div>
            <form id="uploadform" method="post">
                <span class="uploaded-filenames"> </span>
                <input type="button" name="Upload" value="' . tr('Качване') . '" class="linkWithIcon button hidden" id="uploadBtn"/>
                    <div class="uploadBox"> 
                        <input id="ulfile" class="ulfile" name="ulfile[]" ' . $multiple . ' type="file" size="1" onchange="afterSelectFile(this, ' . $allowMultiUpload . ', ' . (int) $maxAllowedFileSize . ');" [#ACCEPT#]>
                        <span class="uploadMessage">' . $message. '</span>
                    </div>
            </form>');

        $currUrl = getCurrentUrl();
        $currUrl['ajax_mode'] = '1';
        $currUrl['Act'] = 'Upload';
        $uploadUrl = toUrl($currUrl);
        $uploadUrl = json_encode($uploadUrl);

        $crossImg = sbf('img/16/delete.png', '');
        $crossImg = json_encode($crossImg);

        $uploadErrStr = tr('Грешка при качване на файл') . ': ';
        $uploadErrStr = json_encode($uploadErrStr);

        $fileSizeErr = tr('Файлът е над допустимия размер');
        $fileSizeErr = json_encode($fileSizeErr);

        $tpl->appendOnce("var uploadUrl = {$uploadUrl}; var crossImgPng = {$crossImg}; var uploadErrStr = {$uploadErrStr}; var fileSizeErr = {$fileSizeErr}; var allowMultiupload = {$allowMultiUpload};", 'SCRIPTS');
        $tpl->appendOnce("const CHUNK_SIZE_DEFAULT = " . fileman_Setup::get('CHUNK_SIZE') . ';', 'SCRIPTS');

        $tpl->push('fileman/js/sha256.js', 'JS');
        $tpl->push('fileman/js/chunkedUpload.js', 'JS');
        $tpl->push('fileman/js/upload.js', 'JS');

        $tpl->appendOnce("window.addEventListener('paste', e => {
                                                                        if (e.clipboardData.files && e.clipboardData.files.length) {
                                                                            e.preventDefault();
                                                                            var fileInput = document.getElementById('ulfile');
                                                                            fileInput.files = e.clipboardData.files;
                                                                            
                                                                            afterSelectFile(fileInput, {$allowMultiUpload}, " . (int) $maxAllowedFileSize . ");
                                                                            
                                                                            document.getElementById('uploadBtn').click();
                                                                            
                                                                            return false;
                                                                         }
                                                                        });", 'SCRIPTS');

        $tpl->appendOnce("window.addEventListener('dragover', function(e){e.preventDefault(); return false;}, false);
                                  window.addEventListener('drop', function(e) {
                                        e.preventDefault();
                                        
                                        var fileInput = document.getElementById('ulfile');
                                                                                                    
                                        fileInput.files = e.dataTransfer.files;
                                        
                                        afterSelectFile(fileInput, {$allowMultiUpload}, " . (int) $maxAllowedFileSize . ");
                                        
                                        document.getElementById('uploadBtn').click();
                                        
                                        return false;
                                    }, false);", 'SCRIPTS');

        return $tpl;
    }
}
