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

    // Нови качвания за потребител и за инсталацията в рамките на минута.
    const PASTE_MAX_FILES = 20;
    const PASTE_MAX_BYTES = 1073741824;
    const PASTE_TOTAL_FILES = 200;
    const PASTE_TOTAL_BYTES = 10737418240;


    private static function canUpload($bucketId)
    {
        return $bucketId && self::haveRightFor('add') && fileman_Buckets::canAddFileToBucket($bucketId);
    }


    /** Индикаторът е общ за темите, файловия диалог и отделния таб. */
    public static function addUploadCenter($tpl)
    {
        $owner = fileman_ChunkedUpload::getOwner();
        $settings = array(
            'app' => EF_APP_NAME, 'owner' => $owner,
            'partHashing' => array('chunkSize' => (int) fileman_Setup::get('CHUNK_SIZE'), 'maxParts' => fileman_ChunkHashes::MAX_PARTS),
            'url' => toUrl(array('fileman_Upload', 'Discard', 'ajax_mode' => 1)),
            'resumeUrl' => toUrl(array('fileman_Upload', 'Resume', 'ajax_mode' => 1)),
            'resumeToken' => self::pasteToken('resume', 0, $owner),
            'undoUrl' => toUrl(array('fileman_Upload', 'UndoUpload', 'ajax_mode' => 1)),
            'recent' => tr('Току-що качени||Recently uploaded'),
            'detach' => tr('Махни от полето||Remove from field'),
            'undo' => tr('Изтрий файла||Delete file'),
            'deleteImage' => tr('Изтрий от галерията||Delete from gallery'),
            'deleteMany' => tr('Изтрий||Delete'),
            'confirmImage' => tr('Да изтрия ли снимката от галерията и да я махна от текста?||Delete this picture from the gallery and remove it from the text?'),
            'confirmMany' => tr('Да изтрия ли избраните файлове от bgERP и снимките от галерията и да ги махна от текста?||Delete the selected files from bgERP and pictures from the gallery and remove them from the text?'),
            'dismiss' => tr('Скрий от списъка||Dismiss from list'),
            'confirmUndo' => tr('Да изтрия ли този файл от bgERP и да го махна от полето?||Delete this file from bgERP and remove it from the field?'),
            'undoBlocked' => tr('Файлът се използва, променен е или срокът е изтекъл.||The file is in use, has changed or the time has expired.'),
            'undoUnknown' => tr('Няма потвърждение за изтриването. Опитайте отново.||Deletion was not confirmed. Please retry.'),
            'undoHint' => tr('Махането от полето запазва файла в bgERP. Изтриването е достъпно до 5 минути само за нови, неизползвани файлове.||Removing from the field keeps the file in bgERP. Only new, unused files can be deleted within 5 minutes.'),
            'token' => self::pasteToken('discard', 0, $owner),
            'title' => tr('Качвания||Uploads'),
            'pause' => tr('Пауза||Pause'),
            'resume' => tr('Продължи||Resume'),
            'cancel' => tr('Прекрати||Cancel'),
            'stop' => tr('Прекрати групата||Cancel group'),
            'confirm' => tr('Да прекратя ли избраните качвания?||Cancel selected uploads?'),
            'close' => tr('Затвори'),
            'retry' => tr('Повтори||Retry'),
            'attach' => tr('Прикачи готовите||Attach uploaded files'),
            'attachOne' => tr('Прикачи||Attach'),
            'choose' => tr('Избери оригиналите||Select originals'),
            'return' => tr('Върнете се във формата за продължаване или прикачване.||Return to the form to resume or attach.'),
            'available' => tr('Качено. Изберете файла от „Последни“ в желаната форма.||Uploaded. Select the file from Recent in the form you want.'),
            'queued' => tr('Изчаква||Queued'),
            'checking' => tr('Проверка||Checking'),
            'copying' => tr('Подготовка||Preparing'),
            'paused' => tr('На пауза||Paused'),
            'complete' => tr('За прикачване||Awaiting attachment'),
            'sending' => tr('Качване'),
            'remote' => tr('Качване||Uploading'),
            'select' => tr('Нужен е оригиналът||Original required'),
            'mismatch' => tr('Няма съвпадение||No matching original'),
            'error' => tr('Грешка при качване на файл'),
            'expired' => tr('Изтекло||Expired'),
            'waiting' => tr('Ще продължи автоматично||Will resume automatically'),
            'interrupted' => tr('Прекъснато||Interrupted'),
            'cleanup' => tr('Изчаква отказ на сървъра||Waiting for server cancellation'),
        );
        self::addTransportAssets($tpl);
        $tpl->push('fileman/js/uploadCenter.js', 'JS', true);
        $tpl->push('fileman/css/uploadCenter.css', 'CSS', true);
        self::initUploadComponent($tpl, 'filemanUploadCenter', $settings);
    }


    /**
     * В публичните страници JS файловете са с defer и още не са изпълнени при SCRIPTS.
     * В диалозите и при AJAX опресняване запазваме незабавното стартиране.
     */
    private static function initUploadComponent($tpl, $method, $settings)
    {
        $component = explode('.', $method, 2)[0];
        $json = json_encode($settings, JSON_HEX_TAG);
        $tpl->appendOnce("
            (function (init) {
                if (window.{$component}) init();
                else document.addEventListener('DOMContentLoaded', init, {once: true});
            })(function () {
                {$method}({$json});
            });", 'SCRIPTS');
    }


    /** При напускане на формата не пазим нейния URL или токени в локалната опашка. */
    public function act_Discard()
    {
        expect(core_Users::getCurrent() > 0 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
        $this->requireRightFor('add');
        $token = self::pasteToken('discard', 0, fileman_ChunkedUpload::getOwner());
        expect(hash_equals($token, $_SERVER['HTTP_X_FILEMAN_DISCARD'] ?? ''));
        $data = fileman_ChunkedUpload::readJson();
        core_App::outputJson(fileman_ChunkedUpload::discardOwned($data['uploadId'] ?? null));
    }


    /** Сървърът запомня вече провереното предназначение, включително за чакащите файлове. */
    private static function prepareContinuation($bucketId, $kind, $groupId, $target)
    {
        $until = min(Request::get('validUntil', 'datetime'), dt::addSecs(fileman_ChunkedUpload::MAX_SECONDS));
        $shared = $groupId && cms_GalleryImages::isSharedPasteGroup($groupId);
        $context = compact('bucketId', 'kind', 'groupId', 'target', 'shared', 'until');
        $id = bin2hex(random_bytes(16));
        expect(core_Permanent::set(self::continuationKey($id), $context, fileman_ChunkedUpload::MAX_SECONDS / 60));

        return array('ok' => true, 'continuation' => $id);
    }


    private static function continuationKey($id)
    {
        $scope = fileman_ChunkedUpload::getOwner() . '|' . $id;

        return 'filemanResume|' . self::pasteToken('resume', 0, $scope);
    }


    /** Нова страница получава адрес само за същия профил, браузър, сесия и първоначален срок. */
    public function act_Resume()
    {
        expect(core_Users::getCurrent() > 0 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
        $this->requireRightFor('add');
        $owner = fileman_ChunkedUpload::getOwner();
        $session = self::pasteToken('resume', 0, $owner);
        expect(hash_equals($session, $_SERVER['HTTP_X_FILEMAN_RESUME'] ?? ''));
        $data = fileman_ChunkedUpload::readJson();
        $id = $data['continuation'] ?? null;
        expect(is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id));
        $context = core_Permanent::get(self::continuationKey($id));
        $options = self::continuationOptions($context, $owner);

        return core_App::outputJson($options ? array('ok' => true) + $options : array('ok' => false));
    }


    private static function continuationOptions($context, $owner)
    {
        if (!$context || self::checkLinkValidity($context['until'])) return;

        $bucketId = $context['bucketId'];
        $until = $context['until'];
        $kind = $context['kind'];
        if (!$kind) {
            if (!self::canUpload($bucketId)) return;

            return array('bucket' => (int) $bucketId, 'url' => self::getUploadUrl($bucketId, null, $until, $owner));
        }

        $groupId = $context['groupId'];
        if ($kind === 'image' && (!core_Packs::isInstalled('cms') || cms_GalleryImages::getPasteGroupId($bucketId) != $groupId ||
            $context['shared'] !== cms_GalleryImages::isSharedPasteGroup($groupId))) return;
        $options = self::getPasteOptions($bucketId, $kind, $until, $groupId);
        if (!$options) return;
        if ($context['shared']) $options['sharedGroup'] = (int) $groupId;
        $options['target'] = $context['target'];
        $options['image'] = $kind === 'image';

        return $options;
    }


    /** Праг за защита при напускане на самостоятелна форма за качване. */
    public static function getLargeUploadOptions()
    {
        return array(
            'threshold' => 128 * 1024 * 1024,
            'waiting' => tr('Ще продължи автоматично||Will resume automatically'),
            'remote' => tr('Качва се||Uploading'),
            'interrupted' => tr('Качването е прекъснато.||Upload interrupted.'),
        );
    }


    /** Съвместимост с формите, отворени преди премахването на избора на таб. */
    public function act_Transfer()
    {
        requireRole('user');
        $this->requireRightFor('add');
        Mode::set('wrapper', 'page_PureHtml');
        $tpl = new ET('<main class="fileman-transfer">
            <h1>' . tr('Качване на файл') . '</h1>
            <strong></strong><progress max="100"></progress>
            <p role="status">' . tr('Изчаква се файлът||Waiting for the file') . '</p>
            <button type="button" disabled>' . tr('Спри качването||Stop upload') . '</button>
        </main>');
        $tpl->append(tr('Качване на файл'), 'PAGE_TITLE');
        $tpl->replace('UTF-8', 'ENCODING');
        $tpl->push('Cache-Control: no-store', 'HTTP_HEADER');
        self::addTransportAssets($tpl);
        $tpl->push('fileman/css/largeUpload.css', 'CSS', true);
        $tpl->push('fileman/js/largeUpload.js', 'JS', true);
        self::addUploadCenter($tpl);
        $settings = array(
            'owner' => fileman_ChunkedUpload::getOwner(),
            'app' => EF_APP_NAME,
            'waiting' => tr('Ще продължи автоматично||Will resume automatically'),
            'paused' => tr('На пауза||Paused'),
            'sending' => tr('Качване'),
            'finishing' => tr('Обработка на сървъра||Processing on the server'),
            'cancelled' => tr('Има отказани качвания. Готовите файлове остават достъпни във формата.||Uploads cancelled. Completed files remain available in the form.'),
            'minutes' => tr('Остават около %s мин||About %s min remaining'),
            'done' => tr('Качването завърши. Върнете се във формата. Ако сте я презаредили, потвърдете прикачването.||Upload finished. Return to the form. If reloaded, confirm the attachment.'),
            'error' => tr('Качването е прекъснато. Продължете от първоначалната форма.||Upload interrupted. Resume from the original form.'),
            'close' => tr('Затвори'),
        );
        $tpl->appendOnce('filemanTransferPage(' . json_encode($settings, JSON_HEX_TAG) . ');', 'SCRIPTS');

        return $tpl;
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
        if (Request::get('selectedTab') === 'fileman_Blanks') {
            if (!self::checkLinkValidity($validUntil, $tpl)) {
                $token = self::pasteToken('blank|' . $callback, $bucketId, $validUntil);
                $tpl = fileman_Blanks::render($bucketId, $callback, $token);
            }

            return $this->renderDialog($tpl);
        }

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
    public static function getPasteOptions($bucketId, $kind = 'file', $until = null, $groupId = null)
    {
        if (core_Users::getCurrent() <= 0 || !haveRole('user') || !self::canUpload($bucketId)) {
            return array();
        }

        Request::setProtected('rtBucketId,rtKind,rtGroupId,validUntil');
        $until = $until ?? dt::addSecs(3600);
        $url = array('fileman_Upload', 'upload', 'rtBucketId' => $bucketId, 'rtKind' => $kind, 'validUntil' => $until, 'ajax_mode' => 1);

        if ($groupId) $url['rtGroupId'] = $groupId;

        return array('url' => toUrl($url), 'token' => self::pasteToken($kind, $bucketId, $until),
            'app' => EF_APP_NAME, 'owner' => fileman_ChunkedUpload::getOwner(), 'bucket' => (int) $bucketId,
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
    private static function reservePaste($size, &$retryAfter)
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
                if ($size <= self::PASTE_MAX_BYTES && $recent) {
                    $retryAfter = max(1, min(60, $recent[0][0] + 60 - $now));
                }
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
        Request::setProtected('callback, bucketId, validUntil, rtBucketId, rtKind, rtGroupId, uploadOwner');
        $owner = Request::get('uploadOwner');
        $kind = Request::get('rtKind');
        $bucketId = Request::get($kind ? 'rtBucketId' : 'bucketId', 'int');
        $callback = Request::get('callback', 'identifier');
        $errors = array();
        $userSlot = $globalSlot = null;
        try {
            expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST', 'Очаква се POST');
            if ($owner) {
                expect(!$kind && core_Users::getCurrent() > 0 && $owner === fileman_ChunkedUpload::getOwner());
            }
            $groupId = null;
            $target = $_SERVER['HTTP_X_RICHTEXT_TARGET'] ?? null;
            if (isset($target)) {
                expect($kind && !$owner && preg_match('/^[a-f0-9]{32}$/D', $target));
            }
            if ($kind || isset($_SERVER['HTTP_X_RICHTEXT_PASTE'])) {
                expect(core_Users::getCurrent() > 0 && haveRole('user') && !$callback);
                expect(in_array($kind, array('file', 'image'), true) && $bucketId);
                expect(hash_equals(self::pasteToken($kind, $bucketId, Request::get('validUntil')), $_SERVER['HTTP_X_RICHTEXT_PASTE'] ?? ''));
                if ($kind === 'image') {
                    expect(core_Packs::isInstalled('cms'));
                    expect($groupId = cms_GalleryImages::getPasteGroupId($bucketId));
                    $originalGroup = Request::get('rtGroupId', 'int');
                    if ($originalGroup) expect($originalGroup == $groupId);
                    if (cms_GalleryImages::isSharedPasteGroup($groupId)) {
                        expect(($_SERVER['HTTP_X_RICHTEXT_SHARED'] ?? '') === (string) $groupId);
                    }
                }
            }
            expect(self::canUpload($bucketId), 'Нямате право за качване тук');
            if (self::checkLinkValidity(Request::get('validUntil', 'datetime'))) {
                if ($kind) {
                    $errors[] = 'Връзката за качване е изтекла. Запазете текста и обновете формата.||Upload link expired. Save your text and refresh the form.';
                } elseif ($owner) {
                    $errors[] = 'Връзката изтече. Отворете качването от обновена форма.||Link expired. Reopen uploads from a refreshed form.';
                }
                expect(false, 'Връзката за качване е изтекла');
            }
            $scope = $kind ? "richtext|{$kind}|{$bucketId}|{$groupId}" : 'fileman|' . $bucketId;
            if ($owner) $scope = fileman_ChunkedUpload::DIALOG_SCOPE . $bucketId;
            if (isset($target)) {
                $scope = fileman_ChunkedUpload::PASTE_SCOPE . "{$kind}|{$bucketId}|{$groupId}|{$target}";
            }
            $managed = $owner || isset($target);
            $json = fileman_ChunkedUpload::getContentType() === 'application/json';
            $reuse = null;
            $matchParts = false;
            if ($json) {
                $data = fileman_ChunkedUpload::readJson();
                if ($managed && isset($data['action'])) {
                    if ($data['action'] === 'parts') {
                        $matchParts = true;
                    } elseif ($data['action'] === 'continuation') {
                        $result = self::prepareContinuation($bucketId, $kind, $groupId, $target);
                    } elseif ($data['action'] === 'pending') {
                        $result = array('ok' => true, 'jobs' => fileman_ChunkedUpload::pending($scope));
                    } else {
                        $result = fileman_ChunkedUpload::status($scope, $data['uploadId'] ?? null, $data['action']);
                    }
                } else {
                    expect(!empty($data['init']), 'Невалидно начало на качване');
                    $files = fileman_ChunkedUpload::validateFiles(array($data), $bucketId, $errors);
                    $beforeCreate = $kind ? function () use ($files, &$errors, &$retryAfter) {
                        if (self::reservePaste($files[0]['size'], $retryAfter)) return;
                        log_System::add('core_Users', 'Достигнат лимит за директно качване в ричтекст', core_Users::getCurrent(), 'notice', 3, 60);
                        $errors[] = 'Достигнат е лимитът за директно качване. Опитайте след минута.||Direct upload limit reached. Try again in a minute.';
                        expect(false, 'Лимит за директно качване');
                    } : null;
                    $context = array('bucketId' => $bucketId, 'callback' => $owner ? null : $callback);
                    if ($managed) $context['clientId'] = $data['clientId'] ?? null;
                    $result = fileman_ChunkedUpload::begin($files, $context, $scope, $beforeCreate);
                    $result['fileHash'] = $files[0]['sha256'];
                    // Само след разрешен init и резервирана квота, извън заключването на опашката.
                    if ($managed && isset($context['clientId'], $result['nextChunkIndex'])) {
                        $reuse = fileman_DataHashes::findReusable($files[0]);
                    }
                }
            }
            if (!$json || $reuse || $matchParts) {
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
                $finish = function ($files, $context) use ($kind, $groupId, $managed, $reuse) {
                    return self::finishUpload($files, $context, $kind, $groupId, $managed, $reuse->file ?? null);
                };
                if ($matchParts) {
                    $result = fileman_ChunkedUpload::matchParts($scope, $data['uploadId'] ?? null, $data['parts'] ?? null, $finish);
                } elseif ($reuse) {
                    $result = fileman_ChunkedUpload::completeExisting($scope, $result['uploadId'], $reuse->path, $finish);
                } else {
                    $result = fileman_ChunkedUpload::receive($scope, $finish);
                }
            }
            if ($owner && isset($result['fh'])) {
                $result['url'] = fileman_Files::getUrlToSingle($result['fh']);
            }
            if (isset($result['undo'])) {
                // Часовникът на телефона може да се разминава със сървъра.
                $remaining = $result['undo']['until'] - time();
                if ($remaining <= 0) unset($result['undo']);
                else $result['undo'] = array('token' => $result['undo']['token'], 'seconds' => $remaining);
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (core_exception_Expect $e) {
            // Отказът на кофата (разширение, размер) се показва както при старото качване
            $error = $errors ? implode('<br>', array_map('tr', $errors)) : tr('Неуспешно качване. Проверете файла и валидността на връзката.');
            $result = array('ok' => false, 'error' => ($kind || $owner) ? strip_tags($error) : $error);
            if (isset($retryAfter)) $result['retryAfter'] = $retryAfter;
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
    private static function finishUpload($files, $context, $kind, $groupId, $managed, $source)
    {
        $bucketId = $context['bucketId'];
        if ($groupId) {
            cms_GalleryImages::checkPasteImage($files['name'][0], $files['tmp_name'][0]);
        }

        $tpl = ($kind || $managed) ? null : new ET();
        $handles = self::makeUpload(array('ulfile' => $files), $bucketId, $tpl, $context['callback'], $success, $created, $source);
        expect($success && ($fh = reset($handles)), 'Неуспешно качване на файла');
        $file = fileman_Files::fetchByFh($fh);
        if ($tpl) {
            return array('ok' => true, 'fileName' => $files['name'][0], 'fh' => $fh,
                'storedName' => $file->name, 'url' => fileman_Files::getUrlToSingle($fh),
                'callback' => $context['callback'], 'res' => $tpl->getContent());
        }
        if ($managed && !$source) fileman_DataHashes::remember($file->dataId ?? null);
        if ($kind || $source) {
            expect(($file->bucketId ?? null) == $bucketId && fileman_FileSafety::canProcess($file));
        }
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

        // Споделените данни не подлежат на отмяна, дори при ново име.
        return self::fileReceipt($file, $fh, $created && $managed && !$source);
    }


    private static function fileReceipt($file, $fh, $created)
    {
        $result = array('ok' => true, 'fh' => $fh, 'fileName' => $file->name ?? '');
        if ($created) {
            try {
                if ($undo = fileman_UploadUndo::offer($file)) $result['undo'] = $undo;
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Файлът вече е записан. Оставяме го достъпен за прикачване без право на отмяна.
                reportException($e);
            }
        }

        return $result;
    }


    /** Отмяна само по разписка за собствено качване, без общо право за изтриване на файлове. */
    public function act_UndoUpload()
    {
        expect(core_Users::getCurrent() > 0 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
        $this->requireRightFor('add');
        $data = fileman_ChunkedUpload::readJson();
        $token = $_SERVER['HTTP_X_FILEMAN_UNDO'] ?? '';
        $ok = fileman_ChunkedUpload::undo($data['uploadId'] ?? null, $token);
        core_App::outputJson(array('ok' => $ok));
    }


    /**
     * Помощна функция за качвана на файловете
     *
     * @param array $files
     * @param integer $bucketId
     * @param null|core_ET $resEt
     * @param null|string $callback
     * @param bool|null $success
     * @param bool|null $created Създаден ли е нов запис за последния файл
     * @param stdClass|null $source Проверен източник при повторно използване на един файл
     *
     * @return array
     */
    public static function makeUpload($files, $bucketId, &$resEt = null, $callback = null, &$success = null, &$created = null, $source = null)
    {
        $created = false;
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
                                if ($source) {
                                    $fh = fileman::absorbData($source->dataId, $bucketId, $inpName, false, $created, $source);
                                } else {
                                    $bucketName = fileman_Buckets::fetchField($bucketId, 'name');
                                    $fh = fileman::absorb($files[$inputName]['tmp_name'][$id], $bucketName,
                                        $inpName, 'file', false, $created);
                                }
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


    /** Еднаква защита на заявката от формата и от самостоятелния прозорец. */
    public static function getUploadUrl($bucketId, $callback, $validUntil, $owner)
    {
        Request::setProtected('callback, bucketId, validUntil, uploadOwner');
        $url = array('fileman_Upload', 'Upload', 'bucketId' => $bucketId, 'callback' => $callback,
            'validUntil' => $validUntil, 'ajax_mode' => 1);
        if ($owner) $url['uploadOwner'] = $owner;

        return toUrl($url);
    }


    public static function getFileInfoUrl($bucketId, $until, $owner)
    {
        Request::setProtected('bucketId, validUntil, uploadOwner');

        return toUrl(array('fileman_Upload', 'RichtextFiles', 'bucketId' => $bucketId,
            'validUntil' => $until, 'uploadOwner' => $owner, 'ajax_mode' => 1));
    }


    /** Надписът в RichEdit не е доказателство за достъп до файла или галерията. */
    public function act_RichtextFiles()
    {
        Request::setProtected('bucketId, validUntil, uploadOwner');
        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && core_Users::getCurrent() > 0 && haveRole('user'));
        expect(Request::get('uploadOwner') === fileman_ChunkedUpload::getOwner());
        expect(!self::checkLinkValidity(Request::get('validUntil', 'datetime')));
        expect(self::canUpload(Request::get('bucketId', 'int')));
        $refs = fileman_ChunkedUpload::readJson();
        expect(count($refs) <= 32);

        $items = array();
        foreach (array_values($refs) as $ref) {
            $items[] = is_string($ref) ? self::getRichtextFileInfo($ref) : null;
        }

        return core_App::outputJson($items);
    }


    /** Липсващите и недостъпните препратки остават само с надписа от редактора. */
    private static function getRichtextFileInfo($ref)
    {
        $source = fileman_RichtextMedia::resolve($ref);
        if (!$source) return;
        list($ref, $file) = $source;

        $info = array('size' => (int) $file->fileLen, 'url' => fileman_Files::getUrlToSingle($ref),
            'details' => fileman_RichtextMedia::fileDetails($file));
        if ($editUrl = fileman_Blanks::getEditUrl($ref, $file)) {
            $info['editUrl'] = $editUrl;
        }
        if (thumb_Img::isAllowedForThumb($ref)) {
            $info['preview'] = fileman_RichtextMedia::getThumbnailUrl($ref);
            // Браузърът заявява по-голямата миниатюра само при отваряне на „Медия“.
            $preview = new thumb_Img($ref, 620, 620, 'fileman');
            $info['mediaPreview'] = $preview->getUrl('deferred');
        } elseif ($playback = fileman_RichtextMedia::getPlayback($ref, $file)) {
            $info['playback'] = $playback;
        }

        return $info;
    }


    /** Общ транспорт на формата, ричтекста, самостоятелния прозорец и отделния таб. */
    public static function addTransportAssets($tpl)
    {
        $tpl->push('fileman/js/sha256.js', 'JS', true);
        $tpl->push('fileman/js/chunkedUpload.js', 'JS', true);
        $tpl->push('fileman/js/uploadManager.js', 'JS', true);
    }


    /** Опашката за вградените диалози живее при полето, включително след затваряне на рамката. */
    public static function addPickerUploadAssets($tpl)
    {
        self::addTransportAssets($tpl);
        self::addUploadCenter($tpl);
        $tpl->push('fileman/js/richtextFiles.js', 'JS', true);
        fileman_RichtextMedia::addPlaylistAssets($tpl);
        $tpl->push('fileman/css/mediaFiles.css', 'CSS', true);
        $tpl->push('fileman/js/richtextMedia.js', 'JS', true);
        $tpl->push('fileman/js/pickerUploads.js', 'JS', true);
        $settings = array('app' => EF_APP_NAME, 'owner' => fileman_ChunkedUpload::getOwner(),
            'media' => array(
                'title' => tr('Медия||Media'), 'back' => tr('Назад||Back'), 'apply' => tr('Приложи||Apply'),
                'auto' => tr('Автоматично||Auto'), 'grid' => tr('Решетка||Grid'),
                'small' => tr('Миниатюра||Thumbnail'), 'stack' => tr('Една под друга||Stacked'),
                'separate' => tr('Поотделно||Separate images'),
                'video' => tr('Видео||Video'), 'audio' => tr('Аудио||Audio'),
                'files' => tr('Списък||List'),
                'playbackError' => fileman_RichtextMedia::playbackError(),
                'none' => tr('Без оформление||Original formatting'),
                'changed' => tr('Текстът е променен. Маркирайте файловете отново.||The text has changed. Select the files again.'),
            ),
            'large' => self::getLargeUploadOptions(), 'error' => tr('Грешка при качване на файл'),
            'incomplete' => tr('Има некачени файлове. Да продължа ли без тях?||Some files were not uploaded. Continue without them?'));
        if (core_Packs::isInstalled('slick')) {
            $tpl->push('fileman/js/mediaSlider.js', 'JS', true);
            $tpl->push('fileman/css/mediaSlider.css', 'CSS', true);
            $assets = slick_Driver::getCoreAssets();
            $settings['media']['slider'] = tr('Слайдер||Slider');
            $settings['media']['gallery'] = tr('Галерия||Gallery');
            $settings['media']['player'] = fileman_RichtextMedia::playerLabels() +
                array('js' => sbf($assets['js'], ''), 'css' => sbf($assets['css'], ''));
        }
        self::initUploadComponent($tpl, 'filemanPicker.configure', $settings);
    }


    /** Изборът и подреждането са общи за диалога и редакторите само с галерия. */
    public static function addSelectionAssets($tpl)
    {
        $tpl->push('fileman/css/uploadSelection.css', 'CSS', true);
        $tpl->push('fileman/js/uploadSelection.js', 'JS', true);

        return array(
            'file' => tr('файл||file'), 'files' => tr('файла||files'),
            'upload' => tr('Качи||Upload'), 'close' => tr('Затвори||Close'),
            'up' => tr('Премести нагоре||Move up'), 'down' => tr('Премести надолу||Move down'),
            'remove' => tr('Махни от избора||Remove from selection'),
            'inlineImage' => tr('Снимка в текста||Inline image'),
            'attachment' => tr('Прикачен файл||Attachment'),
        );
    }


    public function getProgressTpl($allowMultiUpload = false, $maxAllowedFileSize = 0)
    {
        $multiple = $allowMultiUpload ? 'multiple' : '';
        $owner = core_Users::getCurrent() > 0 ? fileman_ChunkedUpload::getOwner() : null;
        $tpl = new ET('
            <div id="uploads" class="uploads-holder">
                <div id="uploadsTitle" style="display: none;"><b><i>' . tr('Качване') . '</i></b></div>
            </div>
            <form id="uploadform" method="post">
                <div class="uploaded-filenames"></div>
                <div class="fm-selection-actions">
                    <input type="button" name="Upload" value="' . tr('Качи') . '" class="linkWithIcon button hidden" id="uploadBtn"/>
                </div>
                <div class="uploadBox">
                    <input id="ulfile" class="ulfile" name="ulfile[]" ' . $multiple . ' type="file" size="1" [#ACCEPT#]>
                    <span class="uploadMessage">' . tr('Изберете, поставете (Ctrl+V) или провлачете файл') . '</span>
                </div>
            </form>');

        Request::setProtected('callback, bucketId, validUntil, uploadOwner');
        $bucketId = Request::get('bucketId', 'int');
        $callback = Request::get('callback', 'identifier');
        $until = Request::get('validUntil', 'datetime');
        $url = self::getUploadUrl($bucketId, $callback, $until, $owner);

        $options = array('app' => EF_APP_NAME, 'owner' => $owner, 'bucket' => $bucketId,
            'large' => $owner ? self::getLargeUploadOptions() : null,
            'url' => $url, 'callback' => $callback, 'cross' => sbf('img/16/delete.png', ''),
            'maxSize' => (int) $maxAllowedFileSize, 'error' => tr('Грешка при качване на файл'),
            'messages' => self::addSelectionAssets($tpl) + array(
                'oversize' => tr('Файлът е над допустимия размер'),
                'interrupt' => tr('Прекъсни||Stop upload'),
                'detach' => tr('Махни от текста||Remove from text'),
                'edit' => tr('Редактирай||Edit'),
                'blank' => tr('Бланка||Blank'),
                'inText' => tr('В текста||In the text'),
                'selectAll' => tr('Избери всички||Select all'),
                'selectionChanged' => tr('Текстът е променен. Маркирайте файловете отново.||The text has changed. Select the files again.'),
                'detachManually' => tr('Проверете файла в текста||Check the file in the text'),
                'uploadAgain' => tr('Качи отново||Upload again'),
                'confirmInterrupt' => tr('Да прекъсна ли оставащите качвания? Готовите файлове ще се запазят.||Stop the remaining uploads? Completed files will be kept.'),
                'retrying' => tr('Повторен опит||Retrying'),
                'waiting' => tr('Изчаква||Waiting'),
                'incomplete' => tr('Има некачени файлове. Да продължа ли без тях?||Some files were not uploaded. Continue without them?'),
                'queued' => tr('Изчаква||Queued'),
                'wait' => tr('Изчакайте качването или го откажете от списъка.||Wait for the upload or cancel it in the list.'),
                'checking' => tr('Проверка на файла||Checking file'),
                'copying' => tr('Подготовка||Preparing'),
                'paused' => tr('На пауза||Paused'),
                'interrupted' => tr('Връзката е прекъсната||Connection interrupted'),
                'expired' => tr('Качването е изтекло. Добавете файла отново.||Upload expired. Add the file again.'),
                'busy' => tr('Качва се в друг прозорец||Uploading in another window'),
                'mismatch' => tr('Файлът е различен. Изберете оригинала.||File differs. Select the original.'),
                'select' => tr('Изберете отново същия файл||Select the same file again'),
                'resume' => tr('Продължи||Resume'),
                'cancel' => tr('Отказ||Cancel'),
                'complete' => tr('Качен, без прикачване||Uploaded, awaiting attachment'),
                'attach' => tr('Прикачи||Attach'),
                'noTarget' => tr('Отворете качването от желаната форма.||Reopen uploads from the intended form.'),
            ));
        if ($allowMultiUpload && $owner && strpos((string) $callback, 'placeFile_') === 0) {
            $options['infoUrl'] = self::getFileInfoUrl($bucketId, $until, $owner);
        }
        $json = json_encode($options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $tpl->appendOnce("var filemanUploadOptions = {$json};", 'SCRIPTS');
        self::addTransportAssets($tpl);
        $tpl->push('fileman/js/upload.js', 'JS');
        if ($owner) self::addUploadCenter($tpl);

        return $tpl;
    }
}
