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


    /** Форматите за вмъкване: limits_image_types_upload в настройките на сървъра. */
    const IMAGE_EXTENSIONS = 'jpg,jpeg,png,gif,bmp,svg,tif,tiff,webp,heic';


    /** Най-голямата картинка в байтове: limits_image_size в настройките на сървъра. */
    const MAX_IMAGE_SIZE = 26214400;


    /** JS функцията в editor.js, която приема избраната картинка. */
    const IMAGE_CALLBACK = 'euroofficeImage';


    /**
     * Най-голямото копие, което се тегли от сървъра на редактора
     */
    const MAX_DOWNLOAD = 100 * 1024 * 1024;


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
    public $listFields = 'id,fileHnd,conflictFh,state,editors,authors,lastSeenOn,lastSaveOn,createdOn,createdBy';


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
        $this->FLD('editors', 'keylist(mvc=core_Users,select=nick)', 'caption=Участници');
        $this->FLD('authors', 'keylist(mvc=core_Users,select=nick)', 'caption=Автори');
        $this->FLD('members', 'blob(serialize,compress)', 'input=none,column=none,single=none');
        $this->FLD('lastSeenOn', 'datetime(format=smartTime)', 'caption=Последна връзка');
        $this->FLD('state', 'enum(active=Отворена,closed=Затворена)', 'caption=Състояние');
        $this->FLD('lastSaveOn', 'datetime(format=smartTime)', 'caption=Последен запис');

        $this->setDbUnique('docKey');
        $this->setDbIndex('fileHnd,state');
        $this->setDbIndex('conflictFh,state');
        $this->setDbIndex('state,lastSeenOn');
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
        if (!core_Packs::isInstalled('eurooffice')) {

            return false;
        }
        $exts = arr::make(strtolower((string) eurooffice_Setup::get('EXTENSIONS')), true);
        $ext = fileman_Files::getExt($fRec->name ?? '');

        return eurooffice_Setup::get('URL') && isset($exts[$ext]) && self::getDocType($ext)
            && ($fRec->state ?? null) !== 'rejected' && fileman_Files::haveRightFor('single', $fRec)
            && fileman_Files::haveRightFor('download', $fRec)
            && fileman_FileSafety::canProcess($fRec);
    }


    /** Настройката на потребителя, ролята или пакета сочи към текущата версия на достъпен DOCX. */
    public static function getWordTemplateData()
    {
        $fh = eurooffice_Setup::get('WORD_TEMPLATE');
        if (!$fh || !fileman_Files::isFileHnd($fh)) {
            return;
        }

        $file = fileman_Files::fetchByFh($fh);
        if (!$file || $file->state !== 'active' || fileman_Files::getExt($file->name) !== 'docx' || !self::canOpen($file)) {
            return;
        }

        $data = fileman_Data::fetch($file->dataId);
        if ($data && $data->fileLen && is_readable(fileman_Data::getGoodFilePath($data, false))) {
            return $data;
        }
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
        return empty($fRec->_version) && fileman_Files::haveRightFor('editcontent', $fRec);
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
            && fileman_Files::haveRightFor('editcontent', $file)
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
     * Дали картинката може да се подаде на редактора за вмъкване
     *
     * @param stdClass $file
     *
     * @return bool
     */
    public static function canInsertImage($file)
    {
        return in_array(fileman_Files::getExt($file->name ?? ''), explode(',', self::IMAGE_EXTENSIONS))
            && ($file->state ?? null) !== 'rejected' && fileman_Files::haveRightFor('single', $file)
            && fileman_Files::haveRightFor('download', $file)
            && fileman_Versions::canReadVersion($file) && fileman_FileSafety::canProcess($file);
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
        $icons = array('word' => 'docx', 'cell' => 'xlsx', 'slide' => 'pptx');
        if (fileman_EditorPage::prepare($tpl, 'fileman/icons/32/' . $icons[$config['documentType']] . '.png')) {
            // Изборът на v2 е в браузъра. Двата подписа са за една и съща сесия и права.
            $dark = $config;
            unset($dark['token']);
            $dark['editorConfig']['customization']['uiTheme'] = 'theme-dark';
            $tpl->replace(eurooffice_Jwt::encode($dark, eurooffice_Setup::get('SECRET')), 'DARK_TOKEN');
        }
        $tpl->replace(self::FRAME_ID, 'FRAME_ID');
        $tpl->replace(ht::escapeAttr(toUrl(array('fileman_Download', 'Download', 'fh' => $fh, 'forceDownload' => true))), 'DOWNLOAD_URL');
        $adminHint = haveRole('admin') ? ' ' . tr('Проверете адреса на сървъра на Euro-Office в настройките на пакета') . '.' : '';
        $tpl->replace(ht::escapeAttr($adminHint), 'ADMIN_HINT');
        $tpl->replace((int) eurooffice_Setup::get('EDITOR_SCALE'), 'EDITOR_SCALE');
        $tpl->replace(ht::escapeAttr(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 'CONFIG');
        $tpl->replace(ht::escapeAttr(toUrl(array(get_called_class(), 'check', 'fh' => $fh, 'ajax_mode' => 1))), 'CHECK_URL');
        $tpl->replace(eurooffice_Access::TIMEOUT, 'TIMEOUT');
        if (self::canSaveAs($fRec)) {
            $tpl->replace(ht::escapeAttr(toUrl(array(get_called_class(), 'saveAs', 'fh' => $fRec->fileHnd))), 'SAVE_AS_URL');
        }
        if ($canEdit && self::getImagesBucket()) {
            $tpl->replace(ht::escapeAttr(toUrl(array(get_called_class(), 'images'))), 'IMAGES_URL');
            $tpl->replace(ht::escapeAttr(toUrl(array(get_called_class(), 'image', 'fh' => $fRec->fileHnd, 'ajax_mode' => 1))), 'IMAGE_URL');
            // Без опашката за качване: изборът е за редактора, а не за поле във форма
            fileman_Files::addPickerAssets($tpl, false);
        }
        $tpl->prepend(core_ET::escape(core_Type::escape($fRec->name ?? '')), 'PAGE_TITLE');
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
        expect(self::canOpen($fRec), 'Файлът не се отваря в редактора');
        $ext = fileman_Files::getExt($fRec->name);
        $lg = core_Lg::getCurrent();

        // Само за четене ключът следва данните: редакторът ползва готовото преобразуване
        $key = $canEdit ? (self::forceSession($fRec)->docKey ?? '') : ('v-' . ($fRec->fileHnd ?? '') . '-' . ($fRec->dataId ?? ''));
        $member = eurooffice_Access::current(true);
        $actor = eurooffice_Access::actor($key, $member);

        $config = array(
            'exp' => $member['until'],
            'document' => array(
                'fileType' => $ext,
                'key' => $key,
                'title' => $fRec->name,
                'url' => self::toServerUrl(toUrl(array(get_called_class(), 'source',
                    'ticket' => eurooffice_Access::sourceTicket($fRec, $member)), 'absolute')),
                'permissions' => array('edit' => (bool) $canEdit, 'download' => true, 'print' => true),
            ),
            'documentType' => self::getDocType($ext),
            'editorConfig' => array(
                'mode' => $canEdit ? 'edit' : 'view',
                'lang' => $lg,
                'region' => ($lg == 'bg') ? 'bg-BG' : 'en-US',
                'user' => array('id' => $actor, 'name' => (string) core_Users::getCurrent('names')),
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
     * Общата кофа за прикачени файлове, ако потребителят може да избира и качва в нея
     */
    protected static function getImagesBucket()
    {
        $bucketId = fileman_Buckets::fetchByName('Notes');

        return ($bucketId && fileman_Log::haveRightFor('list') && fileman_Buckets::canAddFileToBucket($bucketId)) ? $bucketId : null;
    }


    /**
     * Отваря „Последни“ само с картинките. Адресът на диалога има срок, а редакторът стои отворен с часове.
     */
    public function act_Images()
    {
        requireRole('user');
        expect($bucketId = self::getImagesBucket());
        Request::setProtected('bucketId,callback,validUntil');

        return new Redirect(array('fileman_Log', 'Dialog', 'bucketId' => $bucketId, 'callback' => self::IMAGE_CALLBACK,
            'validUntil' => dt::addSecs(3600), 'fileType' => tr('Картинки')));
    }


    /**
     * Подписани данни, с които редакторът взема избраната картинка
     */
    public function act_Image()
    {
        requireRole('user');
        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
        $fRec = fileman_Files::fetchByFh(Request::get('fh', 'varchar'));
        expect($fRec && self::canOpen($fRec) && self::canEdit($fRec));
        $key = Request::get('key', 'varchar');
        $member = eurooffice_Access::current();
        expect($key && $member);
        expect(self::renew($fRec->fileHnd ?? '', $key, eurooffice_Access::actor($key, $member), $member));

        $image = fileman_Files::fetchByFh(Request::get('image', 'varchar'));
        if (!$image || !self::canInsertImage($image)) {
            core_App::outputJson(array('error' => tr('Този файл не може да се вмъкне като картинка||This file cannot be inserted as an image')));
        }
        if (fileman_Data::fetchField((int) $image->dataId, 'fileLen') > self::MAX_IMAGE_SIZE) {
            core_App::outputJson(array('error' => tr('Картинката е над 25 MB||The image is over 25 MB')));
        }

        core_App::outputJson(self::getImageData($image, Request::get('c', 'varchar'), $member));
    }


    /**
     * Параметрите на insertImage за редактора, подписани за сървъра
     *
     * @param stdClass $image
     * @param string   $command - къде отива картинката, както го е поискал редакторът
     * @param array    $member
     *
     * @return array
     */
    public static function getImageData($image, $command, $member)
    {
        $data = array(
            'c' => in_array($command, array('add', 'change', 'fill', 'watermark', 'slide'), true) ? $command : 'add',
            'images' => array(array(
                'fileType' => fileman_Files::getExt($image->name ?? ''),
                'url' => self::toServerUrl(toUrl(array(get_called_class(), 'source',
                    'ticket' => eurooffice_Access::sourceTicket($image, $member, true)), 'absolute')),
            )),
        );
        $data['token'] = eurooffice_Jwt::encode($data + array('exp' => $member['until']), eurooffice_Setup::get('SECRET'));

        return $data;
    }


    /** Сървърът получава проверен поток без публично копие на файла. */
    public function act_Source()
    {
        expect404(in_array($_SERVER['REQUEST_METHOD'] ?? '', array('GET', 'HEAD'), true));
        expect404($download = eurooffice_Access::openSource(Request::get('ticket', 'varchar')));
        fileman_Download::sendDownload($download);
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
            'macros' => false,
            'macrosMode' => 'disable',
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
        $member = eurooffice_Access::current(true);
        expect($member && self::canOpen($fRec) && self::canEdit($fRec));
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

            if ($rec && !self::hasLiveMember($rec)) {
                // Не включваме нов вход в стара, вече изоставена редакция.
                $rec->state = 'closed';
                $rec->members = array();
                self::save($rec, 'state,members');
                $rec = null;
            }
            if (!$rec) {
                $rec = (object) array(
                    'fileHnd' => $fh,
                    'docKey' => 'e-' . $fh . '-' . bin2hex(random_bytes(8)),
                    'dataId' => $dataId,
                    'state' => 'active',
                    'editors' => '',
                );
            }
            $actor = eurooffice_Access::actor($rec->docKey ?? '', $member);
            $rec->members[$actor] = $member + ($rec->members[$actor] ?? array());
            $rec->lastSeenOn = dt::now();
            $rec->editors = keylist::addKey($rec->editors ?? '', $member['userId']);
            self::save($rec);
        } finally {
            if ($locked) {
                core_Locks::release($versionLock);
            }
            core_Locks::release($lockKey);
        }

        return $rec;
    }


    /**
     * Изтекла сесия не спира други записи, дори преди следващото изпълнение на cron
     */
    public static function hasLiveMember($rec)
    {
        foreach (($rec->members ?? array()) as $member) {
            if (eurooffice_Access::valid($member, $rec)) {

                return true;
            }
        }

        return false;
    }


    /**
     * Проверява връзката с конкретния вход, включително след повторно влизане със същия профил
     */
    public function act_Check()
    {
        $fh = Request::get('fh', 'varchar');
        $key = Request::get('key', 'varchar');
        $actor = Request::get('actor', 'varchar');
        $member = eurooffice_Access::current();
        $ok = false;
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $fh && $key && $member
            && $actor === eurooffice_Access::actor($key, $member)) {
            core_Users::refreshSession();
            $file = fileman_Files::fetchByFh($fh);
            if ($file && self::canOpen($file)) {
                if (strpos($key, 'v-') === 0) {
                    $ok = $key === 'v-' . ($file->fileHnd ?? '') . '-' . ($file->dataId ?? '');
                } else {
                    $ok = self::renew($file->fileHnd ?? '', $key, $actor, $member);
                }
            }
        }
        core_App::outputJson(array('ok' => $ok));
    }


    private static function renew($fh, $key, $actor, $member)
    {
        $lock = 'eurooffice_' . $fh;
        if (!core_Locks::obtain($lock, 10, 1)) {

            return null;
        }
        try {
            $rec = self::fetch(array("#fileHnd = '[#1#]' AND #docKey = '[#2#]' AND #state = 'active'", $fh, $key), '*', false);
            $old = $rec->members[$actor] ?? null;
            if (!$old || !eurooffice_Access::valid($old, $rec)) {

                return false;
            }
            $rec->members[$actor] = $member + $old;
            $rec->lastSeenOn = dt::now();
            self::save($rec, 'members,lastSeenOn');

            return true;
        } finally {
            core_Locks::release($lock);
        }
    }


    /**
     * Освобождава изоставените файлове, дори сървърът да не е съобщил за затваряне
     */
    public function cron_ExpireSessions()
    {
        $query = self::getQuery();
        $query->where("#state = 'active'");
        $query->orderBy('lastSeenOn', 'ASC');
        $query->show('id,fileHnd');
        while ($row = $query->fetch()) {
            $lock = 'eurooffice_' . ($row->fileHnd ?? '');
            if (!core_Locks::obtain($lock, 10, 0)) {
                continue;
            }
            $drop = array();
            try {
                $rec = self::fetch((int) ($row->id ?? 0), '*', false);
                if (($rec->state ?? null) !== 'active') {
                    continue;
                }
                $live = false;
                foreach (($rec->members ?? array()) as $actor => $member) {
                    if (empty($member['login'])) {
                        continue;
                    }
                    if (eurooffice_Access::valid($member, $rec)) {
                        $live = true;
                        continue;
                    }
                    $drop[] = $actor;
                    // При следващия запис в историята ще присъстват и старите промени на този участник.
                    if (isset($member['saved'])) {
                        $rec->members[$actor] = array('saved' => $member['saved']);
                    } else {
                        unset($rec->members[$actor]);
                    }
                }
                if (!$live) {
                    $rec->state = 'closed';
                    $rec->members = array();
                }
                if ($drop || !$live) {
                    self::save($rec, 'members,state');
                }
            } finally {
                core_Locks::release($lock);
            }
            // Командата може да предизвика callback за същия файл.
            if ($drop && !eurooffice_Setup::disconnect($rec->docKey ?? '', $drop)) {
                self::logWarning('Euro-Office не потвърди прекъсването на редакцията', $rec->id ?? null);
            }
        }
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
        $rec = ($key !== '' && $data && ($data['key'] ?? null) === $key) ? self::fetch(array("#docKey = '[#1#]'", $key)) : null;
        if (!$rec) {

            // Без ключ е пробата на сетъпа дали сървърът стига до bgERP
            if ($key !== '') {
                self::logWarning('Отказано обратно извикване от Euro-Office');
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
            $ok = $rec && ($rec->docKey ?? null) === $key && self::processCallback($rec, $data);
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
        $status = $data['status'] ?? null;
        if (!in_array($status, array(1, 2, 3, 4, 6, 7), true)) {

            return false;
        }
        if (($rec->state ?? null) !== 'active') {

            return $status === 4;
        }

        if (in_array($status, array(2, 6))) {
            if (empty($data['url']) || !is_string($data['url']) || !self::getAuthors($rec, $data)) {
                self::logWarning('Няма потвърден достъп за запис от Euro-Office', $rec->id ?? null);

                return false;
            }
            $content = self::download($data['url']);
            // Изтеглянето може да отнеме време, през което потребителят е излязъл.
            $users = self::getAuthors($rec, $data, $history);
            if ($content === false || !$users || !self::saveContent($rec, $content, $users)) {

                return false;
            }
            $rec->authors = keylist::merge($rec->authors ?? '', $users);
            foreach ($history as $actor => $digest) {
                $rec->members[$actor]['saved'] = $digest;
            }
        }

        if (in_array($status, array(3, 7))) {
            self::logErr("Грешка при записа в Euro-Office (статус {$status})", $rec->id ?? null);
        }

        if (in_array($status, array(2, 3, 4))) {
            $rec->state = 'closed';
            $rec->members = array();
        }
        self::save($rec, 'members,authors,state,dataId,versionId,lastSaveOn,conflictFh');

        return true;
    }


    /**
     * В подписаните данни users съдържа последния редактор. Историята посочва и останалите автори.
     * Браузърът съобщава и чужди промени, затова не може да определя авторството.
     */
    public static function getAuthors($rec, $data, &$history = null)
    {
        $history = array();
        $actors = $data['users'] ?? null;
        if (!$actors || !is_array($actors) || ($rec->state ?? null) !== 'active') {

            return array();
        }
        // Сравняваме по вход, за да не пропуснем нова промяна на вече записан автор.
        foreach ((array) ($data['history']['changes'] ?? array()) as $change) {
            $actor = $change['user']['id'] ?? null;
            if (!is_string($actor) || !isset($rec->members[$actor])) {

                return array();
            }
            $history[$actor] = hash('sha256', ($history[$actor] ?? '') . json_encode($change));
        }
        foreach ($history as $actor => $digest) {
            if (($rec->members[$actor]['saved'] ?? null) !== $digest) {
                $actors[] = $actor;
            }
        }
        $users = $checked = array();
        foreach ($actors as $actor) {
            if (!is_string($actor) || !isset($rec->members[$actor])) {

                return array();
            }
            if (isset($checked[$actor])) {
                continue;
            }
            $member = $rec->members[$actor];
            if (!eurooffice_Access::valid($member, $rec)) {

                return array();
            }
            $checked[$actor] = true;
            $userId = (int) ($member['userId'] ?? 0);
            $users[$userId] = $userId;
        }

        return $users;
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
        Mode::push('officeFileSave', true);
        try {
            return self::saveCheckedContent($rec, $content, $users);
        } catch (fileman_exception_UnsafeFile $e) {
            self::logWarning('Файлът е блокиран заради риск от вирус', $rec->id ?? null);

            return false;
        } finally {
            Mode::pop('officeFileSave');
        }
    }


    private static function saveCheckedContent($rec, $content, $users)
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
        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
        $fRec = fileman_Files::fetchByFh(Request::get('fh'));
        expect($fRec, 'Няма такъв файл');
        fileman_Files::requireRightFor('single', $fRec);
        expect(self::canOpen($fRec) && self::canSaveAs($fRec));
        $key = Request::get('key', 'varchar');
        $member = eurooffice_Access::current();
        expect($key && $member);
        $actor = eurooffice_Access::actor($key, $member);
        $fh = $fRec->fileHnd ?? '';
        expect(self::renew($fh, $key, $actor, $member));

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

        expect(self::renew($fh, $key, $actor, $member) && self::canOpen($fRec) && self::canSaveAs($fRec));
        $bucketId = (int) ($fRec->bucketId ?? 0);
        $bucket = fileman_Buckets::fetch($bucketId, 'name,rolesForAdding', false);
        expect($bucket && ($bucket->rolesForAdding ?? null) === fileman_Buckets::fetchField($bucketId, 'rolesForAdding'));
        Mode::push('officeFileSave', true);
        try {
            expect($newFh = fileman_Files::absorbStr($content, $bucket->name ?? '', $name . '.' . $ext, true));
        } catch (fileman_exception_UnsafeFile $e) {
            core_App::outputJson(array('error' => tr('Копието е блокирано заради риск от вирус')));
        } finally {
            Mode::pop('officeFileSave');
        }
        $newRec = fileman_Files::fetchByFh($newFh);
        fileman_Files::logWrite('Копие от Euro-Office', $newRec->id ?? null);

        core_App::outputJson(array('name' => $newRec->name ?? '', 'url' => toUrl(array('fileman_Files', 'single', $newFh))));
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
        $base = rtrim((string) eurooffice_Setup::get('URL'), '/');
        if (!$base || !is_string($url) || strpos($url, $base . '/') !== 0 || !preg_match('#^https?://#i', $url)) {

            return false;
        }

        $ch = curl_init($url);
        $content = '';
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use (&$content) {
            $size = strlen($chunk);
            if (strlen($content) + $size > self::MAX_DOWNLOAD) {

                return 0;
            }
            $content .= $chunk;

            return $size;
        });
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);
        $ok = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if (!$ok || $content === '' || $code != 200) {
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
