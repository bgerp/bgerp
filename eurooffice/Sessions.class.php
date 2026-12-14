<?php


/**
 * Сесии на редактора Euro-Office
 *
 * Сесия е едно отваряне на файл за редакция. Всички, които го отварят по това време, са в нея
 * (общ ключ на документа), а записите им стават една версия на файла (fileman_Versions::saveData()).
 *
 * @category  vendors
 * @package   eurooffice
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class eurooffice_Sessions extends core_Manager
{
    /**
     * Id на мястото за редактора; влиза в адреса на страниците му, които браузърът кешира за година.
     * Сменя се след промяна на CSS в сървъра на Euro-Office.
     */
    const FRAME_ID = 'eurooffice-editor-1';


    /**
     * Заглавие
     */
    public $title = 'Сесии на Euro-Office';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Сесия';


    /**
     * Плъгини
     */
    public $loadList = 'plg_Created, plg_Sorting';


    /**
     * Кой може да разглежда списъка
     */
    public $canList = 'admin';


    /**
     * Сесиите се създават и сменят само от редактора
     */
    public $canAdd = 'no_one';


    public $canEdit = 'no_one';


    public $canDelete = 'no_one';


    /**
     * Полета в списъка
     */
    public $listFields = 'id,fileHnd,conflictFh,state,editors,lastSaveOn,createdOn,createdBy';


    /**
     * Описание на модела
     */
    public function description()
    {
        cls::get('fileman_Files');

        $this->FLD('fileHnd', 'varchar(' . strlen(fileman_Setup::get('HANDLER_PTR')) . ')', 'caption=Файл');
        $this->FLD('conflictFh', 'fileman_FileType(allowEmpty)', 'caption=Копие при конфликт');
        $this->FLD('docKey', 'varchar(64)', 'caption=Ключ');

        // Данните в редактора: при отварянето, после - от последния запис
        $this->FLD('dataId', 'key(mvc=fileman_Data,select=id)', 'caption=Данни');
        $this->FLD('versionId', 'key(mvc=fileman_Versions,select=version)', 'caption=Версия');
        $this->FLD('editors', 'keylist(mvc=core_Users,select=nick)', 'caption=Автори');
        $this->FLD('state', 'enum(active=Отворена,closed=Затворена)', 'caption=Състояние');
        $this->FLD('lastSaveOn', 'datetime(format=smartTime)', 'caption=Последен запис');

        $this->setDbUnique('docKey');
        $this->setDbIndex('fileHnd,state');
        $this->setDbIndex('conflictFh,state');
    }


    /**
     * Дали файлът се отваря в редактора
     *
     * @param stdClass $fRec
     *
     * @return bool
     */
    public static function canOpen($fRec)
    {
        $exts = arr::make(strtolower((string) eurooffice_Setup::get('EXTENSIONS')), true);
        $ext = fileman_Files::getExt($fRec->name ?? '');

        return eurooffice_Setup::get('URL') && isset($exts[$ext]) && self::getDocType($ext);
    }


    /**
     * Дали текущият потребител може да редактира файла: само текущата версия, с правото за възстановяване на версия
     *
     * @param stdClass $fRec
     *
     * @return bool
     */
    public static function canEdit($fRec)
    {
        return empty($fRec->_version) && fileman_Files::haveRightFor('editfile', $fRec);
    }
    
    
    /**
     * Дали от редактора може да се запази копие като нов файл в кофата на файла
     *
     * @param stdClass $fRec
     *
     * @return bool
     */
    public static function canSaveAs($fRec)
    {
        return self::canEdit($fRec) && !empty($fRec->bucketId) && fileman_Buckets::canAddFileToBucket($fRec->bucketId);
    }


    /**
     * Само потребител с право да добавя в същата кофа може да започне от стара версия
     */
    public static function canEditCopy($file)
    {
        $bucketId = (int) ($file->bucketId ?? 0);

        return !empty($file->_version) && $bucketId
            && fileman_Files::haveRightFor('editfile', $file)
            && fileman_Buckets::canAddFileToBucket($bucketId);
    }


    /**
     * Създава отделен файл от точно тази версия след потвърждение
     */
    public function act_EditCopy()
    {
        expect($fh = Request::get('fh', 'varchar'));
        $file = fileman_Files::fetchByFh($fh);
        expect($file && self::canOpen($file));
        fileman_Files::requireRightFor('single', $file);
        expect(self::canEditCopy($file));

        $version = (int) ($file->_version ?? 0);
        $name = $file->name ?? '';
        $form = cls::get('core_Form');
        $form->FLD('fh', 'varchar(48)', 'input=hidden');
        $form->setDefault('fh', $fh);
        $form->title = 'Редактиране на копие||Edit a copy|* - ' . core_Type::escape($name) . ' |версия||version|* ' . $version;
        $form->info = tr('Промените ще се записват в отделен файл.||Changes will be saved in a separate file.');
        $form->input();
        if ($form->isSubmitted() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            expect($copy = fileman_Files::copy($fh, null, "v{$version}-{$name}"));
            fileman_Files::logWrite('Създаване на копие за редакция', $file->id ?? null);

            return new Redirect(array(get_called_class(), 'edit', 'fh' => $copy));
        }
        $form->toolbar->addSbBtn('Създаване на копие||Create a copy', 'save', 'ef_icon=img/16/copy16.png');
        $form->toolbar->addBtn('Отказ', array('fileman_Files', 'single', $fh), 'ef_icon=img/16/close-red.png');

        return $this->renderWrapping($form->renderHtml());
    }


    /**
     * Видът документ за редактора
     *
     * @param string $ext
     *
     * @return string|null - word, cell, slide
     */
    public static function getDocType($ext)
    {
        $types = array(
            'word' => 'doc,docx,docm,dot,dotx,odt,ott,rtf,txt',
            'cell' => 'xls,xlsx,xlsm,xlt,xltx,ods,ots,csv',
            'slide' => 'ppt,pptx,pptm,pot,potx,odp,otp',
        );
        foreach ($types as $type => $exts) {
            if (in_array($ext, explode(',', $exts))) {

                return $type;
            }
        }

        return null;
    }


    /**
     * Страницата с редактора, в нов таб
     */
    public function act_Edit()
    {
        $fh = Request::get('fh');
        expect($fh);
        $fRec = fileman_Files::fetchByFh($fh);
        expect($fRec, 'Няма такъв файл');
        fileman_Files::requireRightFor('single', $fRec);
        expect(self::canOpen($fRec), 'Файлът не се отваря в редактора');

        $canEdit = self::canEdit($fRec);
        $config = self::getEditorConfig($fRec, $canEdit);

        Mode::set('wrapper', 'page_Empty');
        $tpl = getTplFromFile('eurooffice/tpl/Editor.shtml');
        $tpl->replace(self::FRAME_ID, 'FRAME_ID');
        $tpl->replace(ht::escapeAttr(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 'CONFIG');
        if (self::canSaveAs($fRec)) {
            $tpl->replace(ht::escapeAttr(toUrl(array(get_called_class(), 'saveAs', 'fh' => $fRec->fileHnd))), 'SAVE_AS_URL');
        }
        $tpl->prepend(core_Type::escape($fRec->name), 'PAGE_TITLE');
        $tpl->push(rtrim(eurooffice_Setup::get('URL'), '/') . '/web-apps/apps/api/documents/api.js', 'JS');
        $tpl->push('eurooffice/js/editor.js', 'JS');
        jquery_Jquery::run($tpl, 'euroofficeInit();');

        fileman_Files::logRead($canEdit ? 'Редактиране в Euro-Office' : 'Отваряне в Euro-Office', $fRec->id);

        return $tpl;
    }


    /**
     * Настройките на редактора, подписани за сървъра
     *
     * @param stdClass $fRec    - файлът или негова стара версия
     * @param bool     $canEdit - за редакция; иначе само за четене
     *
     * @return array
     */
    public static function getEditorConfig($fRec, $canEdit)
    {
        $ext = fileman_Files::getExt($fRec->name);
        $lg = core_Lg::getCurrent();

        // Само за четене ключът следва данните: редакторът ползва готовото преобразуване
        $key = $canEdit ? self::forceSession($fRec)->docKey : ('v-' . $fRec->fileHnd . '-' . $fRec->dataId);

        $config = array(
            'document' => array(
                'fileType' => $ext,
                'key' => $key,
                'title' => $fRec->name,
                'url' => self::toServerUrl(fileman_Download::getDownloadUrl($fRec->fileHnd, 1, 'handler', true)),
                'permissions' => array('edit' => (bool) $canEdit, 'download' => true, 'print' => true),
            ),
            'documentType' => self::getDocType($ext),
            'editorConfig' => array(
                'mode' => $canEdit ? 'edit' : 'view',
                'lang' => $lg,
                'region' => ($lg == 'bg') ? 'bg-BG' : 'en-US',
                'user' => array('id' => (string) core_Users::getCurrent(), 'name' => (string) core_Users::getCurrent('names')),
                'customization' => self::getCustomization(),
            ),
            'width' => '100%',
            'height' => '100%',
        );

        if ($canEdit) {
            $config['editorConfig']['callbackUrl'] = self::toServerUrl(toUrl(array(get_called_class(), 'callback', 'key' => $key), 'absolute'));
        }

        $config['token'] = eurooffice_Jwt::encode($config, eurooffice_Setup::get('SECRET'));

        return $config;
    }


    /**
     * Опростеният изглед: само Файл, Начало и Вмъкване, без странични ленти
     *
     * @return array
     */
    protected static function getCustomization()
    {
        return array(
            'compactHeader' => true,
            'compactToolbar' => true,
            'toolbarHideFileName' => true,
            'hideRightMenu' => true,
            'hideRulers' => true,
            'forcesave' => true,
            'help' => false,
            'feedback' => false,
            'plugins' => false,
            'uiTheme' => 'theme-light',
            'features' => array('spellcheck' => array('mode' => false, 'change' => false), 'featuresTips' => false),

            // При четене редакторът иначе скрива проследените вмъквания
            'review' => array('reviewDisplay' => 'markup'),
            'layout' => array(
                'toolbar' => array(
                    'collaboration' => false, 'draw' => false, 'plugins' => false, 'protect' => false,
                    'references' => false, 'view' => false, 'layout' => false,
                    'file' => array('close' => false, 'info' => false, 'settings' => false),
                ),
                'header' => array('users' => false, 'editMode' => false),
                'leftMenu' => array('mode' => false, 'navigation' => false, 'spellcheck' => false),
                'rightMenu' => array('mode' => false),
                'statusBar' => array('docLang' => false, 'textLang' => false, 'actionStatus' => true),
            ),
        );
    }


    /**
     * Отворената сесия на файла с текущите му данни; без такава - нова
     *
     * Сесия със стари данни не се ползва: редакторът би показал тях, а не текущото съдържание.
     *
     * @param stdClass $fRec
     *
     * @return stdClass
     */
    public static function forceSession($fRec)
    {
        $fh = $fRec->fileHnd ?? '';
        $lockKey = 'eurooffice_' . $fh;
        $versionLock = fileman_Versions::getLockKey($fh);
        expect(core_Locks::obtain($lockKey), 'Файлът се записва в момента. Опитайте отново.');
        $locked = false;

        try {
            $locked = core_Locks::obtain($versionLock);
            expect($locked, 'Файлът се записва в момента. Опитайте отново.');
            $dataId = fileman_Files::fetchField(array("#fileHnd = '[#1#]'", $fh), 'dataId', false);
            expect($dataId && $dataId == ($fRec->dataId ?? null), 'Файлът е променен. Отворете го отново.');
            $query = self::getQuery();
            $query->where(array("#fileHnd = '[#1#]' AND #state = 'active' AND #conflictFh IS NULL AND #dataId = '[#2#]'", $fh, $dataId));
            $query->orderBy('id', 'DESC');
            $query->limit(1);
            $rec = $query->fetch();

            if (!$rec) {
                $rec = (object) array(
                    'fileHnd' => $fh,
                    'docKey' => 'e-' . $fh . '-' . bin2hex(random_bytes(8)),
                    'dataId' => $dataId,
                    'state' => 'active',
                    'editors' => '',
                );
                self::save($rec);
            }
        } finally {
            if ($locked) {
                core_Locks::release($versionLock);
            }
            core_Locks::release($lockKey);
        }

        return $rec;
    }


    /**
     * Обратно извикване от сървъра на Euro-Office
     *
     * Идва без потребителска сесия; доверието е подписът (JWT) със споделената тайна.
     */
    public function act_Callback()
    {
        $key = (string) Request::get('key');
        $data = self::readCallback(file_get_contents('php://input'), self::getAuthHeader(), eurooffice_Setup::get('SECRET'));
        $rec = ($data && ($data['key'] ?? null) === $key) ? self::fetch(array("#docKey = '[#1#]'", $key)) : null;
        if (!$rec) {

            // Без ключ е пробата на сетъпа дали сървърът стига до bgERP
            if ($key !== '') {
                self::logWarning('Отказано обратно извикване от Euro-Office: ' . $key);
            }
            core_App::outputJson(array('error' => 1));
        }

        // Ctrl+S и затварянето могат да пристигнат заедно. Вторият запис ползва резултата на първия.
        $lockKey = 'eurooffice_' . ($rec->fileHnd ?? '');
        if (!core_Locks::obtain($lockKey, 150)) {
            core_App::outputJson(array('error' => 1));
        }
        core_Users::forceSystemUser();
        try {
            $rec = self::fetch((int) ($rec->id ?? 0), '*', false);
            $ok = $rec && (($rec->state ?? null) === 'closed' || self::processCallback($rec, $data));
        } catch (core_exception_Expect $e) {
            reportException($e);
            $ok = false;
        } finally {
            core_Users::cancelSystemUser();
            core_Locks::release($lockKey);
        }

        core_App::outputJson(array('error' => $ok ? 0 : 1));
    }


    /**
     * Данните на обратното извикване след проверка на подписа
     *
     * Подписът е в полето „token“ или в заглавката Authorization; в заглавката данните са под „payload“.
     *
     * @param string $body       - тялото на заявката (JSON)
     * @param string $authHeader - заглавката Authorization
     * @param string $secret
     *
     * @return array|null - null при липсващ или грешен подпис
     */
    public static function readCallback($body, $authHeader, $secret)
    {
        $data = json_decode((string) $body, true);
        $token = (is_array($data) && !empty($data['token'])) ? $data['token'] : null;
        if (!$token && preg_match('/^Bearer\s+(\S+)$/i', trim((string) $authHeader), $m)) {
            $token = $m[1];
        }

        $payload = $token ? eurooffice_Jwt::decode($token, $secret) : null;
        if (!$payload) {

            return null;
        }

        return (isset($payload['payload']) && is_array($payload['payload'])) ? $payload['payload'] : $payload;
    }


    /**
     * Обработва обратното извикване: записва промените и затваря свършилата сесия
     *
     * Статуси: 1 - влизане/излизане на потребител; 2 - всички са затворили, има промени;
     * 3 - грешка при записа след затваряне; 4 - затворен без промени; 6 - запис с Ctrl+S;
     * 7 - грешка при записа с Ctrl+S.
     *
     * @param stdClass $rec  - сесията
     * @param array    $data - проверените данни
     *
     * @return bool - false, ако промените не са записани
     */
    public static function processCallback($rec, $data)
    {
        $status = (int) ($data['status'] ?? 0);

        $users = array();
        foreach ((array) ($data['users'] ?? array()) as $userId) {
            if ((int) $userId > 0) {
                $users[(int) $userId] = (int) $userId;
            }
        }
        $rec->editors = keylist::merge($rec->editors ?? '', $users);

        if (in_array($status, array(2, 6))) {
            if (empty($data['url'])) {

                return false;
            }
            $content = self::download($data['url']);
            if ($content === false || !self::saveContent($rec, $content, $users)) {

                return false;
            }
        }

        if (in_array($status, array(3, 7))) {
            self::logErr("Грешка при записа в Euro-Office (статус {$status})", $rec->id);
        }

        if (in_array($status, array(2, 3, 4))) {
            $rec->state = 'closed';
        }
        self::save($rec, 'editors,state,dataId,versionId,lastSaveOn,conflictFh');

        return true;
    }


    /**
     * Записва съдържанието от редактора като версия на файла
     *
     * @param stdClass $rec     - сесията; ключът ѝ е сесията на версията
     * @param string   $content
     * @param array    $users   - авторите
     *
     * @return bool - false, ако файлът е зает от друг запис
     */
    public static function saveContent($rec, $content, $users)
    {
        $fh = $rec->conflictFh ?? $rec->fileHnd ?? '';
        $base = $rec->dataId ?? null;
        $key = $rec->docKey ?? '';
        expect($fh && $base && $key);
        $dataId = fileman_Data::absorb($content, 'string')->id ?? null;
        $conflict = null;
        $versionId = fileman_Versions::saveData($fh, $dataId, $key, $users ?: null, $base, $conflict);
        if ($conflict === 'changed') {
            // Сесията продължава върху копието. Никога не местим оригинала назад.
            $file = fileman_Files::fetchByFh($fh);
            $bucket = fileman_Buckets::fetchField((int) ($file->bucketId ?? 0), 'name');
            $name = $file->name ?? '';
            expect($bucket && $name);
            $copy = fileman_Files::absorbStr($content, $bucket, 'conflict-' . $name, true);
            if (!$copy) {

                return false;
            }
            $rec->conflictFh = $copy;
            $url = array('fileman_Files', 'single', $copy);
            $editors = keylist::toArray(keylist::merge($rec->editors ?? '', $users));
            if (!$editors && !empty($rec->createdBy)) {
                $editors[] = (int) ($rec->createdBy ?? 0);
            }
            foreach ($editors as $userId) {
                bgerp_Notifications::add('|Файлът е променен от друг редактор. Запазихме промените ви в отделно копие на|* "' . $name . '"', $url, $userId, 'warning');
            }
            self::logWarning('Промените са запазени в отделно копие ' . $copy, $rec->id ?? null);
        } elseif (!$versionId) {

            return false;
        }

        $rec->dataId = $dataId;
        $rec->versionId = $versionId;
        $rec->lastSaveOn = dt::now();

        return true;
    }


    /**
     * Запазване на копие от редактора („Файл → Запазване на копието като“) в кофата на файла
     */
    public function act_SaveAs()
    {
        requireRole('user');
        $fRec = fileman_Files::fetchByFh(Request::get('fh'));
        expect($fRec, 'Няма такъв файл');
        fileman_Files::requireRightFor('single', $fRec);
        expect(self::canSaveAs($fRec));

        $name = trim((string) Request::get('name'));
        $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) Request::get('ext')));
        $url = (string) Request::get('url');

        // Копието се тегли само от сървъра на редактора
        $eoUrl = rtrim((string) eurooffice_Setup::get('URL'), '/') . '/';
        if ($name === '' || $ext === '' || strpos($url, $eoUrl) !== 0) {
            core_App::outputJson(array('error' => tr('Невалидно име или адрес')));
        }

        $content = self::download($url);
        if ($content === false) {
            core_App::outputJson(array('error' => tr('Копието не беше изтеглено')));
        }

        $bucket = fileman_Buckets::fetchField($fRec->bucketId, 'name');
        $newRec = fileman_Files::fetchByFh(fileman::absorbStr($content, $bucket, $name . '.' . $ext));
        fileman_Files::logWrite('Копие от Euro-Office', $newRec->id);

        core_App::outputJson(array('name' => $newRec->name, 'url' => toUrl(array('fileman_Files', 'single', $newRec->fileHnd))));
    }


    /**
     * Тегли файл от сървъра на редактора
     *
     * @param string $url
     *
     * @return string|false
     */
    protected static function download($url)
    {
        if (!preg_match('#^https?://#i', (string) $url)) {

            return false;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);
        $content = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($content === false || $code != 200) {
            self::logErr("Неуспешно теглене от Euro-Office ({$code} {$error})");

            return false;
        }

        return $content;
    }


    /**
     * Адрес към bgERP, както го вижда сървърът на редактора
     *
     * @param string $url - абсолютен адрес
     *
     * @return string
     */
    public static function toServerUrl($url)
    {
        $base = rtrim((string) eurooffice_Setup::get('BGERP_URL'), '/');

        return ($base === '') ? $url : preg_replace('#^https?://[^/]+#i', $base, (string) $url);
    }


    /**
     * Заглавката Authorization; Apache понякога я подава под друго име
     *
     * @return string
     */
    protected static function getAuthHeader()
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($header === '' && function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $name => $value) {
                if (strtolower($name) == 'authorization') {
                    $header = $value;
                }
            }
        }

        return (string) $header;
    }


    /**
     * Най-новите сесии отгоре
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->query->orderBy('id', 'DESC');
    }


    /**
     * Файлът като връзка в списъка
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec)
    {
        if (!empty($rec->fileHnd) && fileman_Files::fetchByFh($rec->fileHnd)) {
            $row->fileHnd = fileman_Files::getLink($rec->fileHnd);
        }
    }
}
