<?php


/**
 * Production files and their versions, grouped by document, type, part and optional variant.
 * A new version may coexist with earlier approved files, depending on the type's policy.
 *
 * @category  bgerp
 * @package   prodfiles
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 * @title     Файлове
 */
class prodfiles_Files extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Файлове';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Файл';


    /**
     * Плъгини
     */
    public $loadList = 'plg_Created, plg_Rejected, plg_RowTools2, plg_Sorting, prodfiles_Wrapper';


    /**
     * Кой вижда списъка с файловете на всички документи
     */
    public $canList = 'admin';


    /**
     * Кой качва и генерира файл към документ; останалите действия също искат достъп до документа (on_AfterGetRequiredRoles)
     */
    public $canAdd = 'powerUser';

    public $canGenerate = 'powerUser';


    /**
     * Записите не се редактират и не се трият: нова версия или оттегляне
     */
    public $canEdit = 'no_one';

    public $canDelete = 'no_one';


    /**
     * Кой оттегля, възстановява и прави версия действаща
     */
    public $canReject = 'powerUser';

    public $canRestore = 'powerUser';

    public $canActivate = 'powerUser';


    /**
     * Кой праща файл към машина (във файловата група на заданието)
     */
    public $canSend = 'powerUser';


    /**
     * Кой внася файлове от артикула във файловата група на заданието му
     */
    public $canTogroup = 'powerUser';


    /**
     * Полета в списъка
     */
    public $listFields = 'id,classId,objectId,typeId,detail,ink,version,fh,pdfFh,moreFh,state,createdOn,createdBy';


    /**
     * Кофата на качените файлове
     */
    const BUCKET = 'prodFiles';


    /**
     * Докъде се съкращава по средата името на файл в табчето
     */
    const NAME_MAX_LEN = 40;


    /**
     * Колко файла от групите и връзките, които не са в регистъра, се показват в табчето
     */
    const MAX_OTHER_FILES = 20;


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('classId', 'key(mvc=core_Classes,select=name)', 'caption=Документ->Вид,input=hidden,silent,mandatory');
        $this->FLD('objectId', 'int', 'caption=Документ->Номер,input=hidden,silent,mandatory');

        // Формата за качване: типът е текст с предложения, нов тип се записва в prodfiles_FileTypes
        $this->FNC('typeName', 'varchar(64)', 'caption=Тип,input,mandatory,silent,removeAndRefreshForm=rejectOld');
        $this->FNC('files', 'fileman_type_Files(bucket=' . self::BUCKET . ',align=vertical)', 'caption=Файлове,input,mandatory,hint=Един файл в няколко формата (напр. PDF и SVG) се качва наведнъж');
        $this->FLD('note', 'varchar(255)', 'caption=Забележка');

        $this->FLD('typeId', 'key(mvc=prodfiles_FileTypes,select=name)', 'caption=Тип,input=none');
        $this->FLD('detail', 'varchar(32)', 'caption=Детайл,silent,removeAndRefreshForm=rejectOld,hint=Детайлът на изделието, когато е от няколко; празно - цялото');
        $this->FLD('ink', 'varchar(40)', 'caption=Вариант||Variant,silent,removeAndRefreshForm=rejectOld,hint=Отделна поредица от версии за всеки вариант на детайла');
        $this->FLD('fh', 'fileman_FileType(bucket=' . self::BUCKET . ')', 'caption=Файл,input=none');
        $this->FLD('pdfFh', 'fileman_FileType(bucket=' . self::BUCKET . ')', 'caption=PDF,input=none');
        $this->FLD('moreFh', 'fileman_type_Files(bucket=' . self::BUCKET . ')', 'caption=Още файлове||More files,input=none');
        $this->FLD('version', 'int', 'caption=Версия,input=none');
        $this->FLD('sourceId', 'key(mvc=prodfiles_Files,select=id)', 'caption=Направен от,input=none');
        $this->FLD('generatorId', 'key(mvc=core_Classes,select=title)', 'caption=Генератор||Generator,input=none');

        $this->setDbIndex('classId,objectId');
        $this->setDbIndex('fh');
    }


    /**
     * Дали регистърът е включен: пакетът е инсталиран
     *
     * @param int|null $userId - не се ползва; остава за съвместимост на извикванията
     *
     * @return bool
     */
    public static function isEnabled($userId = null)
    {
        return (bool) core_Packs::isInstalled('prodfiles');
    }


    /**
     * Записва файл в регистъра на документа като следваща версия на групата си; същият файл не се записва втори път
     *
     * @param int    $classId  - на документа
     * @param int    $objectId
     * @param string $fh       - главният файл (SVG с рецепта или качен)
     * @param array  $opts     - kind (id, код или наименование на тип), kindName (наименованието на нов тип с код kind),
     *                         rejectOld (за нов тип), detail, ink, pdfFh, moreFh, sourceId, generatorId, note, active,
     *                         replaceDrafts (новият файл оттегля по-ранните чернови в групата, без генерираните)
     *
     * @return int|null - id на записа
     */
    public static function register($classId, $objectId, $fh, $opts = array())
    {
        $fh = trim((string) $fh);
        $typeId = ($classId && $objectId && $fh !== '') ? self::resolveType($opts) : null;
        if (!$typeId) {

            return null;
        }
        $rec = (object) array('classId' => (int) $classId, 'objectId' => (int) $objectId, 'typeId' => $typeId, 'fh' => $fh,
            'detail' => trim((string) ($opts['detail'] ?? '')), 'ink' => trim((string) ($opts['ink'] ?? '')));
        // Еднакво съдържание е един файл (fileman): записан е, само ако е в същата група
        $known = self::findInGroup($rec, $fh);
        if ($known) {
            if (!empty($opts['pdfFh']) && empty($known->pdfFh)) {
                $known->pdfFh = $opts['pdfFh'];
                self::save($known, 'pdfFh');
            }

            return (int) $known->id;
        }
        foreach (array('pdfFh', 'moreFh', 'sourceId', 'generatorId', 'note') as $key) {
            if (!empty($opts[$key])) {
                $rec->{$key} = $opts[$key];
            }
        }
        $rec->version = self::getNextVersion($rec);
        $rec->state = 'draft';
        $id = self::save($rec);
        if ($id && !empty($opts['active'])) {
            self::activate($id);
        }
        if ($id && !empty($opts['replaceDrafts'])) {
            self::rejectPrevious($rec, false, true);
        }

        return $id ? (int) $id : null;
    }


    /**
     * Типът от параметрите на register(): записан по id, код или наименование; иначе нов
     *
     * @param array $opts
     *
     * @return int|null
     */
    protected static function resolveType($opts)
    {
        $kind = $opts['kind'] ?? null;
        if (is_numeric($kind)) {

            return prodfiles_FileTypes::fetch((int) $kind) ? (int) $kind : null;
        }
        if (!is_string($kind) || trim($kind) === '') {

            return null;
        }
        $type = prodfiles_FileTypes::getByKind($kind);
        if ($type) {

            return (int) $type->id;
        }

        return !empty($opts['kindName']) ? prodfiles_FileTypes::forceBySysId($kind, $opts['kindName'], $opts['rejectOld'] ?? null) : prodfiles_FileTypes::force($kind);
    }


    /**
     * Неоттегленият запис на файла в групата на записа
     *
     * @param stdClass $rec - classId, objectId, typeId, detail, ink
     * @param string   $fh
     *
     * @return stdClass|null
     */
    protected static function findInGroup($rec, $fh)
    {
        $query = self::getChainQuery($rec);
        $query->where(array("#fh = '[#1#]'", $fh));

        return $query->fetch() ?: null;
    }


    /**
     * Нова версия на записан файл: същият документ и група; рисунка, която не е записана, не се записва. Оттеглен
     * източник (напр. заменена чернова) също дава групата.
     *
     * @param string      $baseFh - файлът, от който е направена новата версия
     * @param string      $fh
     * @param string|null $pdfFh
     * @param array       $opts   - replaceDrafts (виж register())
     *
     * @return int|null
     */
    public static function registerVersion($baseFh, $fh, $pdfFh = null, $opts = array())
    {
        $base = self::getByFh($baseFh, true);
        if (!$base) {

            return null;
        }

        return self::register($base->classId, $base->objectId, $fh, array('kind' => (int) $base->typeId, 'detail' => $base->detail,
            'ink' => $base->ink, 'sourceId' => $base->sourceId, 'pdfFh' => $pdfFh) + $opts);
    }


    /**
     * Summarize the version, its source and whether the source is outdated.
     *
     * @param int|stdClass $id
     *
     * @return array|null
     */
    public static function describe($id)
    {
        $rec = self::fetchRec($id);
        if (!$rec) {

            return null;
        }
        $res = array('kind' => prodfiles_FileTypes::getName($rec->typeId));
        foreach (array('detail', 'ink') as $key) {
            if ((string) ($rec->{$key} ?? '') !== '') {
                $res[$key] = $rec->{$key};
            }
        }
        $res += array('version' => (int) $rec->version, 'state' => $rec->state);
        if (!empty($rec->generatorId)) {
            $res['generated'] = true;
        }
        $src = !empty($rec->sourceId) ? self::fetch($rec->sourceId) : null;
        if ($src) {
            $res['madeFrom'] = prodfiles_FileTypes::getName($src->typeId) . ' v' . (int) $src->version . ' [file=' . $src->fh . ']';
            if (self::isStale($rec)) {
                $res['stale'] = true;
            }
        }

        return $res;
    }


    /**
     * Записът на файла; последният, ако е записан повече от веднъж
     *
     * @param string $fh
     * @param bool   $withRejected - и оттеглен, ако няма друг
     *
     * @return stdClass|null
     */
    public static function getByFh($fh, $withRejected = false)
    {
        $fh = trim((string) $fh);
        if ($fh === '') {

            return null;
        }
        $query = self::getQuery();
        $query->where(array("#fh = '[#1#]'", $fh));
        if ($withRejected) {
            $query->XPR('isRejected', 'int', "IF(#state = 'rejected', 1, 0)");
            $query->orderBy('isRejected', 'ASC');
        } else {
            $query->where("#state != 'rejected'");
        }
        $query->orderBy('id', 'DESC');
        $query->limit(1);

        return $query->fetch() ?: null;
    }


    /**
     * Прави версията действаща - за производство; другите действащи в групата остават (оттеглянето е отделно решение)
     *
     * @param int|stdClass $id
     *
     * @return bool
     */
    public static function activate($id)
    {
        $rec = self::fetchRec($id);
        if (!$rec || $rec->state == 'rejected') {

            return false;
        }
        $rec->state = 'active';
        self::save($rec, 'state');
        self::logWrite('Действащ файл', $rec->id);

        return true;
    }


    /**
     * Заявка за групата на записа: същият документ, тип, детайл и вариант, без оттеглените
     *
     * @return core_Query
     */
    public static function getChainQuery($rec)
    {
        $query = self::getQuery();
        $query->where(array('#classId = [#1#] AND #objectId = [#2#] AND #typeId = [#3#]', (int) $rec->classId, (int) $rec->objectId, (int) $rec->typeId));
        foreach (array('detail', 'ink') as $key) {
            $value = (string) ($rec->{$key} ?? '');
            if ($value === '') {
                $query->where("#{$key} IS NULL OR #{$key} = ''");
            } else {
                $query->where(array("#{$key} = '[#1#]'", $value));
            }
        }
        $query->where("#state != 'rejected'");

        return $query;
    }


    /**
     * Неоттеглените файлове в групата на записа без самия него, от новата версия
     *
     * @param stdClass $rec
     * @param bool     $generatedOnly - само генерираните (старите лейаути, не работата на дизайнера върху тях)
     * @param bool     $draftsOnly    - само черновите, без генерираните
     *
     * @return array
     */
    public static function getPrevious($rec, $generatedOnly = false, $draftsOnly = false)
    {
        $query = self::getChainQuery($rec);
        if (!empty($rec->id)) {
            $query->where(array('#id != [#1#]', $rec->id));
        }
        if ($generatedOnly) {
            $query->where('#generatorId IS NOT NULL');
        }
        if ($draftsOnly) {
            $query->where("#state = 'draft' AND #generatorId IS NULL");
        }
        $query->orderBy('version', 'DESC');

        return $query->fetchAll();
    }


    /**
     * Оттегля предишните файлове в групата на записа
     *
     * @param stdClass $rec
     * @param bool     $generatedOnly
     * @param bool     $draftsOnly
     *
     * @return array - версиите на оттеглените
     */
    public static function rejectPrevious($rec, $generatedOnly = false, $draftsOnly = false)
    {
        $me = cls::get(get_called_class());
        $versions = array();
        foreach (self::getPrevious($rec, $generatedOnly, $draftsOnly) as $old) {
            if ($me->reject($old)) {
                $versions[] = (int) $old->version;
            }
        }
        sort($versions);

        return $versions;
    }


    /**
     * Следващата версия в групата; оттеглените също се броят, за да не се повтаря номер
     *
     * @return int
     */
    protected static function getNextVersion($rec)
    {
        $query = self::getQuery();
        $query->where(array('#classId = [#1#] AND #objectId = [#2#] AND #typeId = [#3#]', (int) $rec->classId, (int) $rec->objectId, (int) $rec->typeId));
        $max = 0;
        while ($r = $query->fetch()) {
            if ((string) ($r->detail ?? '') === (string) ($rec->detail ?? '') && (string) ($r->ink ?? '') === (string) ($rec->ink ?? '')) {
                $max = max($max, (int) $r->version);
            }
        }

        return $max + 1;
    }


    /**
     * Дали източникът на файла има по-нова действаща версия или е оттеглен: тогава файлът е направен от стар
     *
     * @param stdClass $rec
     *
     * @return bool
     */
    public static function isStale($rec)
    {
        $src = !empty($rec->sourceId) ? self::fetch($rec->sourceId) : null;
        if (!$src) {

            return false;
        }
        if ($src->state == 'rejected') {

            return true;
        }
        $query = self::getChainQuery($src);
        $query->where(array("#state = 'active' AND #version > [#1#]", (int) $src->version));

        return $query->count() > 0;
    }


    /**
     * Файловете на документа без оттеглените: по детайл, тип, вариант и от новата версия
     *
     * @param int $classId
     * @param int $objectId
     *
     * @return array - записи
     */
    public static function getForDocument($classId, $objectId)
    {
        $query = self::getQuery();
        $query->where(array('#classId = [#1#] AND #objectId = [#2#]', (int) $classId, (int) $objectId));
        $query->where("#state != 'rejected'");
        $recs = $query->fetchAll();
        $names = array();
        foreach ($recs as $rec) {
            $names[$rec->typeId] = $names[$rec->typeId] ?? mb_strtolower(prodfiles_FileTypes::getName($rec->typeId));
        }
        usort($recs, function ($a, $b) use ($names) {
            return strcmp((string) $a->detail, (string) $b->detail) ?: strcmp($names[$a->typeId], $names[$b->typeId])
                ?: strcmp((string) $a->ink, (string) $b->ink) ?: ((int) $b->version - (int) $a->version);
        });

        return $recs;
    }


    /**
     * Resolve a document handle to its class and record IDs.
     *
     * @param string $handle
     *
     * @return array|null - [classId, objectId]
     */
    public static function getDocumentByHandle($handle)
    {
        $handle = trim((string) $handle);
        try {
            $doc = ($handle !== '') ? doc_Containers::getDocumentByHandle($handle) : null;
        } catch (core_exception_Expect $e) {
            $doc = null;
        }
        if (!$doc || !$doc->haveRightFor('single')) {

            return null;
        }

        return array(core_Classes::getId($doc->className), (int) $doc->that);
    }


    /**
     * Генераторите, които правят файл за документа
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return array - id на класа => (object) title, description
     */
    public static function getGenerators($mvc, $rec)
    {
        $res = array();
        foreach (array_keys((array) core_Classes::getOptionsByInterface('prodfiles_FileGeneratorIntf')) as $classId) {
            // Клас от стар кеш или на махнат пакет не спира табчето
            $class = core_Classes::getName($classId);
            if (!$class || !cls::load($class, true)) {
                continue;
            }
            $Intf = cls::getInterface('prodfiles_FileGeneratorIntf', $class, null, true);
            if (is_object($Intf) && $Intf->canGenerateFile($mvc, $rec)) {
                // Описанието е по-ново в интерфейса: генератор без него се изброява само с надписа си
                $res[$classId] = (object) array('title' => $Intf->getFileGeneratorTitle(),
                    'description' => method_exists($Intf->class, 'getFileGeneratorDescription') ? (string) $Intf->getFileGeneratorDescription() : '');
            }
        }

        return $res;
    }


    /**
     * Табчето „Файлове“ в изгледа на документа (виж prodfiles_plg_DocumentFiles): само при включен регистър (isEnabled())
     *
     * @param stdClass $data - masterMvc, masterId
     */
    public function prepareProdFiles(&$data)
    {
        if (!self::isEnabled() || Mode::is('printing') || Mode::is('pdf') || Mode::is('text', 'xhtml') || Mode::is('text', 'plain') || Mode::is('renderForLlm')) {
            $data->Order = -1;

            return;
        }
        $data->TabCaption = 'Файлове';
        $data->Tab = 'top';
        $data->classId = $data->masterMvc->getClassId();
        $data->recs = self::getForDocument($data->classId, $data->masterId);

        // Файловете от групите на заданията: тези от регистъра показват къде са пратени, другите са отделно
        $groupFiles = prodfiles_Distro::isAvailable($data->classId) ? prodfiles_Distro::getGroupFiles($data->masterId) : array();
        $sent = array();
        foreach ($groupFiles as $gFile) {
            if ($gFile->fh) {
                $sent[$gFile->fh] = $gFile->places;
            }
        }
        $data->rows = $inRegistry = array();
        $hasDetails = (bool) array_filter($data->recs, function ($r) { return trim((string) ($r->detail ?? '')) !== ''; });
        foreach ($data->recs as $rec) {
            $places = array();
            foreach (self::getRecFiles($rec) as $fh) {
                $inRegistry[$fh] = true;
                $places = array_merge($places, $sent[$fh] ?? array());
            }
            $data->rows[$rec->id] = $this->prepareFileRow($rec, $hasDetails, $places);
        }
        $data->otherRows = array();
        foreach (array_slice(self::getOtherFiles($data->classId, $data->masterId, $groupFiles, $inRegistry), 0, self::MAX_OTHER_FILES) as $item) {
            $data->otherRows[] = $this->prepareOtherFileRow($item, $data->classId, $data->masterId);
        }
        $data->listFields = ($hasDetails ? array('detail' => 'Детайл') : array()) + array('file' => 'Файл', 'version' => 'Версия', 'state' => 'Състояние',
            'created' => 'Направен||Created', 'tools' => '|*&nbsp;', 'note' => '@Забележка');

        $data->buttons = array();
        $docKey = (object) array('classId' => $data->classId, 'objectId' => $data->masterId);
        if (!Mode::isReadOnly() && $this->haveRightFor('add', $docKey)) {
            $data->buttons[] = ht::createBtn('Качване||Upload', array($this, 'add', 'classId' => $data->classId, 'objectId' => $data->masterId, 'ret_url' => true),
                false, false, 'ef_icon=img/16/attach.png,title=Качване на нов файл или нова версия');
        }
        if (!Mode::isReadOnly() && $this->haveRightFor('generate', $docKey)
            && self::getGenerators($data->masterMvc, $data->masterData->rec ?? $data->masterMvc->fetch($data->masterId))) {
            $data->buttons[] = ht::createBtn('Генерирай||Generate', array($this, 'generate', 'classId' => $data->classId, 'objectId' => $data->masterId, 'ret_url' => true),
                false, false, 'ef_icon=img/16/arrow_refresh.png,title=Генериране на файл от данните на документа');
        }
        if (!Mode::isReadOnly() && cls::get('prodfiles_FileTypes')->haveRightFor('list')) {
            $data->typesUrl = array('prodfiles_FileTypes', 'list');
        }
    }


    /**
     * Файловете от групите на заданията и от връзките, които не са в регистъра - всеки може да се вземе; най-скоро
     * променените първи
     *
     * @param int   $classId    - на документа
     * @param int   $objectId
     * @param array $groupFiles - от prodfiles_Distro::getGroupFiles()
     * @param array $inRegistry - хендлър => true за файловете в регистъра
     *
     * @return array - (object) fh|null (само в хранилището), name, date, places, links
     */
    public static function getOtherFiles($classId, $objectId, $groupFiles, $inRegistry)
    {
        $others = array();
        foreach ($groupFiles as $key => $gFile) {
            if (!$gFile->fh || !isset($inRegistry[$gFile->fh])) {
                $others[$gFile->fh ?: $key] = (object) array('fh' => $gFile->fh, 'name' => $gFile->name, 'date' => $gFile->modifiedOn, 'places' => $gFile->places, 'links' => array());
            }
        }
        foreach (prodfiles_Linked::getFiles($classId, $objectId) as $fh => $linked) {
            if (isset($inRegistry[$fh])) {
                continue;
            }
            $others[$fh] = $others[$fh] ?? (object) array('fh' => $fh, 'name' => $linked->name, 'date' => null, 'places' => array(), 'links' => array());
            $others[$fh]->links = $linked->links;
            foreach ($linked->links as $link) {
                $others[$fh]->date = max((string) $others[$fh]->date, (string) $link->createdOn);
            }
        }
        uasort($others, function ($a, $b) { return strcmp((string) $b->date, (string) $a->date); });

        return $others;
    }


    /**
     * Ред от табчето: тип и файлове, версия, състояние (и дали е от стар източник), кой и кога, действия, забележка
     *
     * @param stdClass $rec
     * @param bool     $hasDetails - файловете са за няколко детайла
     * @param array    $places     - къде във файловите групи са файловете му (prodfiles_Distro::getGroupFiles())
     *
     * @return stdClass
     */
    protected function prepareFileRow($rec, $hasDetails, $places = array())
    {
        $row = new stdClass();
        if ($hasDetails) {
            $row->detail = ((string) ($rec->detail ?? '') !== '') ? type_Varchar::escape($rec->detail) : tr('Цялото изделие||The whole product');
        }
        $what = type_Varchar::escape(prodfiles_FileTypes::getName($rec->typeId)) . (!empty($rec->ink) ? ' - ' . type_Varchar::escape($rec->ink) : '');
        $row->file = $what . '<br>' . self::getFileLinks($rec);
        if ($places) {
            $row->file .= '<br><small>' . ht::createElement('img', array('src' => sbf('img/16/distro.png', ''), 'width' => 12, 'height' => 12, 'title' => tr('Във файловите групи||In the file groups'))) . ' '
                . prodfiles_Distro::renderPlaces($places) . '</small>';
        }
        $row->version = 'v' . (int) $rec->version;
        $states = array('draft' => 'Чернова', 'active' => 'Действащ', 'closed' => 'Предишен');
        $row->state = '<span class="state-' . $rec->state . '">' . tr($states[$rec->state] ?? $rec->state) . '</span>';
        if (self::isStale($rec)) {
            $src = self::fetch($rec->sourceId);
            $row->state .= ' <span class="red" title="' . tr('Направен е от версия, която вече не е действащата') . '">' . tr('от стар') . ' '
                . type_Varchar::escape(mb_strtolower(prodfiles_FileTypes::getName($src->typeId))) . ' v' . (int) $src->version . '</span>';
        }
        $row->created = $this->getVerbal($rec, 'createdOn') . ' ' . tr('от||by') . ' ' . crm_Profiles::createLink($rec->createdBy);
        $tools = array();
        if (!Mode::isReadOnly() && $this->haveRightFor('activate', $rec)) {
            $tools[] = ht::createLink(tr('Действащ'), array($this, 'activate', $rec->id, 'ret_url' => true), 'Тази версия да стане ли действаща?', 'ef_icon=img/16/tick-circle-frame.png,title=Тази версия да е за производство');
        }
        if (!Mode::isReadOnly() && $this->haveRightFor('send', $rec)) {
            $tools[] = ht::createLink('', array($this, 'send', $rec->id, 'ret_url' => true), false,
                array('ef_icon' => 'img/16/distro.png', 'title' => 'Към машина: във файловата група на заданието, откъдето хранилището го изтегля'));
        }
        if (!Mode::isReadOnly() && $this->haveRightFor('reject', $rec)) {
            $tools[] = ht::createLink('', array($this, 'reject', $rec->id, 'ret_url' => true), 'Наистина ли желаете да оттеглите файла?', 'ef_icon=img/16/reject.png,title=Оттегляне');
        }
        $row->tools = '<span style="white-space:nowrap">' . implode(' ', $tools) . '</span>';
        if (!empty($rec->note)) {
            $row->note = '<small>' . type_Varchar::escape($rec->note) . '</small>';
        }
        $row->ROW_ATTR = array('class' => 'state-' . $rec->state);

        return $row;
    }


    /**
     * Ред за файл от групите или от връзките, който не е в регистъра: файлът (или името му, ако е само в хранилището),
     * откъде е, кога; „Вземи“ го записва в регистъра, „Архивиране“ качва в системата файла, който е само в хранилището
     *
     * @param stdClass $item     - fh, name, date, places (prodfiles_Distro::getGroupFiles()), links (prodfiles_Linked::getFiles())
     * @param int      $classId  - на документа
     * @param int      $objectId
     *
     * @return stdClass
     */
    protected function prepareOtherFileRow($item, $classId, $objectId)
    {
        $row = new stdClass();
        $first = reset($item->places);
        if ($item->fh) {
            $row->file = fileman::getLink($item->fh, str::limitLen($item->name, self::NAME_MAX_LEN, 20, '…'));
        } else {
            $row->file = type_Varchar::escape(str::limitLen($item->name, self::NAME_MAX_LEN, 20, '…')) . ' <small class="quiet">' . tr('само в хранилището||only in the repository') . '</small>';
        }
        $sources = $item->places ? array(prodfiles_Distro::renderPlaces($item->places)) : array();
        foreach ($item->links as $link) {
            $sources[] = tr('Връзка||Link') . ($link->comment !== '' ? ': ' . type_Varchar::escape($link->comment) : '');
        }
        $row->source = implode('; ', $sources);
        $row->modified = $item->date ? dt::mysql2verbal($item->date, 'smartTime') : '';
        $tools = array();
        $docKey = (object) array('classId' => $classId, 'objectId' => $objectId);
        if (!Mode::isReadOnly() && $this->haveRightFor('add', $docKey)) {
            if ($item->fh) {
                $from = $first ? array('distroFileId' => $first->fileId) : array('linkedId' => reset($item->links)->id);
                $tools[] = ht::createLink(tr('Вземи||Take'), array($this, 'add', 'classId' => $classId, 'objectId' => $objectId, 'ret_url' => true) + $from,
                    false, 'ef_icon=img/16/add.png,title=Записване на файла в регистъра');
            } elseif ($first && prodfiles_Distro::canAct(distro_Files::fetch($first->fileId))) {
                $tools[] = ht::createLink(tr('Архивиране||Archive'), array($this, 'archive', 'classId' => $classId, 'objectId' => $objectId, 'distroFileId' => $first->fileId, 'ret_url' => true),
                    'Файлът да се качи ли от хранилището в системата?', 'ef_icon=img/16/upload.png,title=Качване на файла от хранилището в системата');
            }
        }
        $row->tools = '<span style="white-space:nowrap">' . implode(' ', $tools) . '</span>';

        return $row;
    }


    /**
     * Табчето „Файлове“: таблицата и бутоните
     *
     * @param stdClass $data
     *
     * @return core_ET|string
     */
    public function renderProdFiles($data)
    {
        $tpl = getTplFromFile('crm/tpl/ContragentDetail.shtml');
        $tpl->append(tr('Файлове'), 'title');
        if (!empty($data->typesUrl)) {
            $tpl->append(' ' . ht::createLink('', $data->typesUrl, false, 'ef_icon=img/16/cog.png,title=Настройка на типовете файлове'), 'title');
        }
        $table = cls::get('core_TableView', array('mvc' => $this));
        $tpl->append($table->get($data->rows ?? array(), $data->listFields ?? array()), 'content');
        if (!empty($data->otherRows)) {
            $tpl->append('<div style="margin-top:1em"><b>' . tr('Файлове от групите и връзките||Files from the groups and links') . '</b></div>', 'content');
            $otherTable = cls::get('core_TableView', array('mvc' => $this));
            $tpl->append($otherTable->get($data->otherRows, array('file' => 'Файл', 'source' => 'Откъде||Source', 'modified' => 'Променен', 'tools' => '|*&nbsp;')), 'content');
        }
        if (!empty($data->buttons)) {
            $tpl->append(implode(' ', $data->buttons), 'toolbar');
        }

        return $tpl;
    }


    /**
     * Файловете на записа в реда на показване: PDF-ът, главният, другите
     *
     * @param stdClass $rec
     *
     * @return array - хендлъри
     */
    public static function getRecFiles($rec)
    {
        $fhs = array();
        foreach (array($rec->pdfFh ?? null, $rec->fh ?? null) as $fh) {
            if (!empty($fh)) {
                $fhs[$fh] = $fh;
            }
        }
        foreach (keylist::toArray($rec->moreFh ?? '') as $id) {
            $fh = fileman_Files::fetchField($id, 'fileHnd');
            if ($fh) {
                $fhs[$fh] = $fh;
            }
        }

        return array_values($fhs);
    }


    /**
     * Името на файл без разширението, за сравнение
     *
     * @param string $name
     *
     * @return string
     */
    public static function getBaseName($name)
    {
        return mb_strtolower(preg_replace('/\.[^.\/]*$/', '', (string) $name));
    }


    /**
     * Връзките към файловете на записа, всеки на свой ред - стандартните на fileman, с контекстното меню
     *
     * @param stdClass $rec
     *
     * @return string
     */
    protected static function getFileLinks($rec)
    {
        $lines = array();
        foreach (self::getRecFiles($rec) as $fh) {
            // Без запис fileman::getLink() чака 2 s
            if (fileman_Files::fetchByFh($fh)) {
                $lines[] = (string) fileman::getLink($fh);
            }
        }

        return implode('<br>', $lines);
    }


    /**
     * Прави версията действаща от реда в табчето
     */
    public function act_Activate()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = self::fetch($id));
        $this->requireRightFor('activate', $rec);
        self::activate($rec);

        return followRetUrl(null, '|Версията е действаща');
    }


    /**
     * Към машина: избраните файлове на записа влизат във файловата група на заданието (създава се, ако я няма) за
     * избраните хранилища и те ги изтеглят
     */
    public function act_Send()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = self::fetch($id));
        $this->requireRightFor('send', $rec);
        $back = getRetUrl() ?: self::getTabUrl(cls::getClassName($rec->classId), $rec->objectId);

        $jobs = prodfiles_Distro::getJobs($rec->objectId, true);
        $Jobs = cls::get('planning_Jobs');
        $jobOptions = array();
        foreach ($jobs as $job) {
            $jobOptions[$job->id] = '#' . $Jobs->getHandle($job->id) . ' - ' . $Jobs->getVerbal($job->id, 'state');
        }
        $fileOptions = array();
        foreach (self::getRecFiles($rec) as $fh) {
            $fileOptions[$fh] = fileman_Files::fetchByFh($fh, 'name');
        }
        $repoOptions = prodfiles_Distro::getRepoOptions();

        $form = cls::get('core_Form');
        $form->title = 'Към машина||To a machine|*: ' . self::getDocTitle($rec->classId, $rec->objectId);
        $form->info = tr('Файлът влиза във файловата група на заданието, а хранилищата го изтеглят.||The file goes into the file group of the job and the repositories download it.');
        $form->FNC('jobId', 'int', 'caption=Задание||Job,input,mandatory');
        $form->FNC('fhs', 'set()', 'caption=Файлове||Files,input,mandatory');
        $form->FNC('repos', 'keylist(mvc=distro_Repositories,select=name)', 'caption=Хранилища||Repositories,input,mandatory');
        $form->setOptions('jobId', $jobOptions);
        $form->setSuggestions('fhs', $fileOptions);
        $form->setSuggestions('repos', $repoOptions);
        $form->setDefault('fhs', !empty($rec->pdfFh) ? $rec->pdfFh : $rec->fh);

        // По подразбиране - хранилищата на последната група на артикула
        $groups = prodfiles_Distro::getGroups(prodfiles_Distro::getJobs($rec->objectId));
        $lastGroup = reset($groups);
        if ($lastGroup) {
            $form->setDefault('repos', keylist::fromArray(array_intersect_key(array_combine(keylist::toArray($lastGroup->repos), keylist::toArray($lastGroup->repos)), $repoOptions)));
        }
        $form->input();
        if ($form->isSubmitted()) {
            $fhs = array_intersect(type_Set::toArray($form->rec->fhs), array_keys($fileOptions));
            $repos = array_intersect(keylist::toArray($form->rec->repos), array_keys($repoOptions));
            if (!isset($jobs[$form->rec->jobId])) {
                $form->setError('jobId', 'Изберете задание');
            } elseif (!$fhs) {
                $form->setError('fhs', 'Изберете файл');
            } elseif (!$repos) {
                $form->setError('repos', 'Изберете хранилище');
            }
        }
        if ($form->isSubmitted()) {
            $res = prodfiles_Distro::send($jobs[$form->rec->jobId], $fhs, $repos);
            if (!empty($res['error'])) {
                $form->setError('jobId', $res['error']);
            } else {
                $this->logWrite('Пращане към машина', $rec->id);
                $msg = '|*' . cls::get('distro_Group')->getLink($res['groupId'], 0) . ': ' . ($res['added'] ? '|пратено||sent|*' : '|файлът вече е там||the file is already there|*');

                return new Redirect($back, $msg);
            }
        }
        $form->toolbar->addSbBtn('Изпращане||Send', 'save', 'ef_icon=img/16/distro.png');
        $form->toolbar->addBtn('Отказ', $back, 'ef_icon=img/16/close-red.png,title=Прекратяване на действията');

        return $this->renderWrapping($form->renderHtml());
    }


    /**
     * От артикула: избраните файлове от регистъра на артикула влизат във файловата група на заданието му и отиват в
     * нейните хранилища; потребителят не избира хранилища. Отметнати са главните файлове на действащите версии.
     */
    public function act_ToGroup()
    {
        expect($groupId = Request::get('groupId', 'int'));
        $this->requireRightFor('togroup', (object) array('groupId' => $groupId));
        expect($product = self::getGroupProduct($groupId));
        $gRec = distro_Group::fetch($groupId);
        $Group = cls::get('distro_Group');
        $back = getRetUrl() ?: array($Group, 'single', $groupId);

        $options = $defaults = array();
        foreach (self::getForDocument(cat_Products::getClassId(), $product->id) as $rec) {
            if ($rec->state == 'closed') {
                continue;
            }
            // Версията е заглавие на група, а файловете ѝ са под нея
            $title = tr(prodfiles_FileTypes::getName($rec->typeId)) . ' v' . (int) $rec->version . (($rec->state == 'draft') ? ', ' . tr('чернова||draft') : '');
            $items = array();
            foreach (self::getRecFiles($rec) as $fh) {
                $name = fileman_Files::fetchByFh($fh, 'name');
                if ($name && !isset($options[$fh])) {
                    $items[$fh] = '|*' . $name;
                }
            }
            if ($items) {
                $options["v{$rec->id}"] = (object) array('title' => type_Varchar::escape($title), 'group' => true);
                $options += $items;
            }
            $main = !empty($rec->pdfFh) ? $rec->pdfFh : $rec->fh;
            if ($rec->state == 'active' && isset($options[$main])) {
                $defaults[$main] = $main;
            }
        }
        $repos = array_intersect(keylist::toArray($gRec->repos ?? ''), array_keys(prodfiles_Distro::getRepoOptions()));

        $form = cls::get('core_Form');
        $form->title = 'Файлове от артикула||Files from the article|*: ' . $Group->getLink($groupId, 0);
        $form->info = tr($repos ? 'Файловете влизат в групата и отиват в нейните хранилища.||The files go into the group and on to its repositories.'
            : 'Файловете влизат в групата.||The files go into the group.');
        $form->FNC('fhs', 'set()', 'caption=Файлове||Files,input,mandatory');
        $form->setFieldTypeParams('fhs', array('maxChars' => 100));
        $form->setSuggestions('fhs', $options);
        $form->setDefault('fhs', $defaults ? implode(',', array_keys($defaults)) : null);
        $form->input();
        if ($form->isSubmitted()) {
            $fhs = array_intersect(type_Set::toArray($form->rec->fhs), array_keys(array_filter($options, 'is_string')));
            if (!$fhs) {
                $form->setError('fhs', 'Изберете файл');
            } else {
                $res = prodfiles_Distro::addToGroup($groupId, $fhs, $repos);
                distro_Group::logWrite('Файлове от артикула', $groupId);

                return new Redirect($back, $res['added'] ? '|Файловете са в групата||The files are in the group' : '|Файловете вече са в групата||The files are already in the group');
            }
        }
        $form->toolbar->addSbBtn('Добавяне||Add', 'save', 'ef_icon=img/16/import.png');
        $form->toolbar->addBtn('Отказ', $back, 'ef_icon=img/16/close-red.png,title=Прекратяване на действията');

        return $Group->renderWrapping($form->renderHtml());
    }


    /**
     * Артикулът на заданието на файловата група
     *
     * @param int|null $groupId
     *
     * @return stdClass|null - записът на артикула
     */
    protected static function getGroupProduct($groupId)
    {
        static $cache = array();
        $groupId = (int) $groupId;
        if (!$groupId || !prodfiles_Distro::isAvailable(cat_Products::getClassId())) {

            return null;
        }
        if (!array_key_exists($groupId, $cache)) {
            $gRec = distro_Group::fetch($groupId);
            $job = ($gRec && $gRec->state != 'rejected') ? prodfiles_Distro::getGroupJob($gRec) : null;
            $cache[$groupId] = $job ? (cat_Products::fetch($job->productId) ?: null) : null;
        }

        return $cache[$groupId];
    }


    /**
     * От машина: файл, който е само в хранилището, се качва в системата; после се взема в регистъра с „Вземи“
     */
    public function act_Archive()
    {
        expect($classId = Request::get('classId', 'int'));
        expect($objectId = Request::get('objectId', 'int'));
        expect($fileId = Request::get('distroFileId', 'int'));
        $this->requireRightFor('add', (object) array('classId' => $classId, 'objectId' => $objectId));
        expect(prodfiles_Distro::isAvailable($classId));
        $back = getRetUrl() ?: self::getTabUrl(cls::getClassName($classId), $objectId);
        if (!prodfiles_Distro::archive($fileId)) {

            return new Redirect($back, '|Файлът не може да се качи от хранилището', 'warning');
        }

        return new Redirect($back, '|Файлът се качва от хранилището - след малко ще може да се вземе');
    }


    /**
     * Генериране от табчето: без избран генератор - бутоните на тези, които правят файл за документа; с избран - пита
     * за оттеглянето на предишните, ако типът му е такъв, генерира и записва
     */
    public function act_Generate()
    {
        expect($classId = Request::get('classId', 'int'));
        expect($objectId = Request::get('objectId', 'int'));
        $this->requireRightFor('generate', (object) array('classId' => $classId, 'objectId' => $objectId));
        $mvc = cls::get($classId);
        expect($docRec = $mvc->fetch($objectId));
        $back = self::getTabUrl($mvc, $objectId);
        $generators = self::getGenerators($mvc, $docRec);
        $docTitle = method_exists($mvc, 'getFormTitleLink') ? $mvc->getFormTitleLink($objectId) : type_Varchar::escape($mvc->getTitleById($objectId));

        $generatorId = Request::get('generator', 'int');
        if (!$generatorId) {
            if (!$generators) {

                return new Redirect($back, '|Няма какво да се генерира за документа||There is nothing to generate for the document', 'warning');
            }
            return self::renderGeneratorsList($generators, $classId, $objectId, $docTitle, $back);
        }
        expect(isset($generators[$generatorId]));
        $Intf = cls::getInterface('prodfiles_FileGeneratorIntf', $generatorId);
        $def = (array) $Intf->getGeneratedFileType();
        expect($typeId = prodfiles_FileTypes::forceBySysId($def['sysId'] ?? '', $def['name'] ?? '', $def['rejectOld'] ?? null));
        $type = prodfiles_FileTypes::fetch($typeId);
        $group = (object) array('classId' => $classId, 'objectId' => $objectId, 'typeId' => $typeId, 'detail' => '', 'ink' => '');
        $previous = self::getPrevious($group, true);
        $reject = ($type->rejectOld == 'yes');
        if ($previous && $type->rejectOld == 'ask') {
            $form = cls::get('core_Form');
            $form->title = 'Генериране на||Generate|* ' . type_Varchar::escape($type->name) . ' |към||for|* ' . $docTitle;
            $form->FNC('rejectOld', 'enum(yes=Да,no=Не)', 'caption=Оттегляне на стара версия||Reject the old version,input,mandatory,maxRadio=2');
            $form->setField('rejectOld', 'unit=|*' . self::getVersionsCaption($previous));
            $form->input();
            if (!$form->isSubmitted()) {
                $form->toolbar->addSbBtn('Генериране||Generate', 'save', 'ef_icon=img/16/arrow_refresh.png');
                $form->toolbar->addBtn('Отказ', $back, 'ef_icon=img/16/close-red.png,title=Прекратяване на действията');

                return $form->renderHtml();
            }
            $reject = ($form->rec->rejectOld == 'yes');
        }

        $res = self::generate($mvc, $docRec, $generatorId, $reject);
        if (isset($res['error'])) {

            return new Redirect($back, '|Файлът не е генериран|*: ' . type_Varchar::escape($res['error']), 'error');
        }
        $name = '|*' . type_Varchar::escape($type->name) . ' v' . (int) $res['version'];
        if ($res['known']) {

            return new Redirect($back, $name . ' |е без промяна');
        }

        return new Redirect($back, $name . ($res['rejected'] ? ' |- оттеглени|* v' . implode(', v', $res['rejected']) : ''));
    }


    /**
     * Генерира файла на генератора за документа и го записва в регистъра; файл, еднакъв с досегашния, не се записва
     * втори път. Предишните генерирани в групата се оттеглят само при $reject (решението по типа е на викащия).
     *
     * @param core_Mvc $mvc         - на документа
     * @param stdClass $docRec
     * @param int      $generatorId - клас с prodfiles_FileGeneratorIntf от getGenerators()
     * @param bool     $reject
     *
     * @return array - id, version, known (без промяна), rejected (версиите на оттеглените) или error
     */
    public static function generate($mvc, $docRec, $generatorId, $reject = false)
    {
        $Intf = cls::getInterface('prodfiles_FileGeneratorIntf', $generatorId);
        $def = (array) $Intf->getGeneratedFileType();
        $typeId = prodfiles_FileTypes::forceBySysId($def['sysId'] ?? '', $def['name'] ?? '', $def['rejectOld'] ?? null);
        if (!$typeId) {

            return array('error' => 'The generator has no file type.');
        }
        $res = (array) $Intf->generateFile($mvc, $docRec);
        if (!empty($res['error']) || empty($res['fh'])) {

            return array('error' => (string) ($res['error'] ?? 'The generator made no file.'));
        }
        $classId = $mvc->getClassId();
        $group = (object) array('classId' => $classId, 'objectId' => (int) $docRec->id, 'typeId' => $typeId, 'detail' => '', 'ink' => '');
        $known = self::findInGroup($group, $res['fh']);
        $id = self::register($classId, $docRec->id, $res['fh'], array('kind' => $typeId, 'pdfFh' => $res['pdfFh'] ?? null, 'sourceId' => $res['sourceId'] ?? null,
            'note' => $res['note'] ?? null, 'generatorId' => $generatorId));
        if (!$id) {

            return array('error' => 'The file was made but could not be registered.');
        }
        $rec = self::fetch($id);
        $rejected = (!$known && $reject) ? self::rejectPrevious($rec, true) : array();
        if (!$known) {
            self::logWrite('Генериран файл', $id);
        }

        return array('id' => (int) $id, 'version' => (int) $rec->version, 'known' => (bool) $known, 'rejected' => $rejected);
    }


    /**
     * Изборът на генератор: файловете, които могат да се генерират за документа, един под друг, всеки с какво е
     *
     * @param array  $generators - от getGenerators()
     * @param int    $classId
     * @param int    $objectId
     * @param string $docTitle   - документът за заглавието
     * @param array  $back       - адресът за отказ
     *
     * @return core_ET
     */
    protected static function renderGeneratorsList($generators, $classId, $objectId, $docTitle, $back)
    {
        $tpl = new ET("<div class='clearfix21 vertical' style='margin:10px 16px 0 16px;'><table class='formTable'>
            <tr><td class='formTitle' style='padding-right:32px'>[#title#]</td></tr>
            <tr><td class='formSection'><div style='padding:8px 32px 8px 12px'><div>[#question#]</div>
                <ul style='margin:6px 0 2px 0;padding-left:22px;line-height:2'>[#items#]</ul></div></td></tr>
            <tr><td class='formToolbar'>[#back#]</td></tr></table></div>");
        $tpl->append(tr('Генериране на файл към||Generate a file for') . ' ' . $docTitle, 'title');
        $tpl->append(tr('Кой файл желаете да генерирате:||Which file do you want to generate:'), 'question');
        foreach ($generators as $id => $gen) {
            $link = ht::createLink(tr($gen->title), array(get_called_class(), 'generate', 'classId' => $classId, 'objectId' => $objectId, 'generator' => $id),
                false, 'ef_icon=img/16/arrow_refresh.png');
            $tpl->append('<li>' . $link . ($gen->description !== '' ? ' - ' . type_Varchar::escape(tr($gen->description)) : '') . '</li>', 'items');
        }
        $tpl->append(ht::createBtn('Отказ', $back, false, false, 'ef_icon=img/16/close-red.png,title=Прекратяване на действията'), 'back');

        return $tpl;
    }


    /**
     * Табчето „Файлове“ на документа; в нишката параметърът на табчетата е по контейнера (виж doc_DocumentPlg)
     *
     * @param core_Mvc|string $mvc
     * @param int             $objectId
     *
     * @return array
     */
    public static function getTabUrl($mvc, $objectId)
    {
        $mvc = cls::get($mvc);
        $containerId = isset($mvc->fields['containerId']) ? $mvc->fetchField($objectId, 'containerId') : null;
        $param = 'TabTop' . ($containerId ?: '');

        return array($mvc, 'single', $objectId, $param => 'ProdFiles', '#' => "detail{$param}");
    }


    /**
     * Версиите на файловете за надпис: v1, v2
     *
     * @param array $recs
     *
     * @return string
     */
    protected static function getVersionsCaption($recs)
    {
        $versions = array_map(function ($r) { return (int) $r->version; }, $recs);
        sort($versions);

        return 'v' . implode(', v', $versions);
    }


    /**
     * Правата: действаща става само чернова или предишна версия; качва, генерира и вижда само който вижда документа
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'activate' && $rec && in_array($rec->state ?? '', array('active', 'rejected'), true)) {
            $requiredRoles = 'no_one';
        }

        // Към машина: файл, който не е оттеглен, на артикул с отворено задание, при инсталирани файлови групи
        if ($action == 'send' && $requiredRoles != 'no_one') {
            if (!$rec || ($rec->state ?? '') == 'rejected' || !prodfiles_Distro::isAvailable($rec->classId ?? 0) || !self::hasOpenJobs($rec->objectId ?? 0)) {
                $requiredRoles = 'no_one';
            }
        }
        // От артикула: група на задание, в която потребителят добавя файлове, а артикулът му има файлове в регистъра
        if ($action == 'togroup' && $requiredRoles != 'no_one') {
            $product = self::getGroupProduct($rec->groupId ?? null);
            if (!$product || !distro_Files::haveRightFor('add', (object) array('groupId' => $rec->groupId), $userId)
                || !cat_Products::haveRightFor('single', $product, $userId)
                || !self::fetch(array("#classId = [#1#] AND #objectId = [#2#] AND #state != 'rejected'", cat_Products::getClassId(), $product->id))) {
                $requiredRoles = 'no_one';
            }
        }
        if (in_array($action, array('add', 'generate', 'activate', 'reject', 'restore', 'send'), true) && $requiredRoles != 'no_one' && !empty($rec->classId) && !empty($rec->objectId)) {
            $doc = cls::load($rec->classId, true) ? cls::get($rec->classId) : null;
            $docRec = $doc ? $doc->fetch((int) $rec->objectId) : null;
            if (!$docRec || !$doc->haveRightFor('single', $docRec, $userId)) {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * Дали артикулът има задание, по което още се работи (за бутона „Към машина“ на всеки ред)
     *
     * @param int $productId
     *
     * @return bool
     */
    protected static function hasOpenJobs($productId)
    {
        static $cache = array();
        if (!isset($cache[$productId])) {
            $cache[$productId] = $productId && (countR(prodfiles_Distro::getJobs($productId, true)) > 0);
        }

        return $cache[$productId];
    }


    /**
     * Формата за качване: типовете за предложения; при предишни файлове в групата и тип „Питай“ - въпросът за оттеглянето им;
     * „Вземи“ от файлова група или от връзка попълва файла и откъде е
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = $data->form;
        $sourceFileId = null;
        $sourceNote = '';
        $linkedId = Request::get('linkedId', 'int');
        if ($linkedId && empty($form->rec->id)) {
            $lRec = doc_Linked::fetch($linkedId);
            $containerId = prodfiles_Linked::getContainerId($form->rec->classId ?? 0, $form->rec->objectId ?? 0);
            $fileId = ($lRec && $lRec->state != 'rejected' && $containerId && doc_Linked::haveRightFor('viewlist')) ? prodfiles_Linked::getFileId($lRec, $containerId) : null;
            if ($fileId && fileman_Files::fetch($fileId)) {
                $form->action['linkedId'] = $linkedId;
                $sourceFileId = $fileId;
                $sourceNote = trim((string) ($lRec->comment ?? ''));
            }
        }
        $distroFileId = Request::get('distroFileId', 'int');
        if ($distroFileId && empty($form->rec->id) && prodfiles_Distro::isAvailable($form->rec->classId ?? 0)) {
            $dRec = distro_Files::fetch($distroFileId);
            $gRec = !empty($dRec->groupId) ? distro_Group::fetch($dRec->groupId) : null;
            $fileId = (!empty($dRec->sourceFh) && $gRec && distro_Group::haveRightFor('single', $gRec)) ? fileman_Files::fetchByFh($dRec->sourceFh, 'id') : null;
            if ($fileId) {
                $form->action['distroFileId'] = $distroFileId;
                $sourceFileId ??= $fileId;
                if ($sourceNote === '') {
                    $sourceNote = prodfiles_Distro::getPlaceNote($dRec);
                }
            }
        }
        if ($sourceFileId) {
            $form->action['classId'] = $form->rec->classId ?? null;
            $form->action['objectId'] = $form->rec->objectId ?? null;

            // При опресняване запазваме и изрично изчистените полета.
            if (empty($form->cmd)) {
                $form->setDefault('files', keylist::fromArray(array($sourceFileId => $sourceFileId)));
                if ($sourceNote !== '') {
                    $form->setDefault('note', $sourceNote);
                }
            }
        }
        $form->setSuggestions('typeName', prodfiles_FileTypes::getTypeNames());
        $type = prodfiles_FileTypes::fetchByName($form->rec->typeName ?? '');
        $previous = $type ? self::getPrevious(self::getFormGroup($form->rec, $type->id)) : array();
        if ($previous && $type->rejectOld == 'ask') {
            $form->FNC('rejectOld', 'enum(yes=Да,no=Не)', 'caption=Оттегляне на стара версия||Reject the old version,input,mandatory,maxRadio=2,after=files');
            $form->setField('rejectOld', 'unit=|*' . self::getVersionsCaption($previous));
        }
    }


    /**
     * Заглавието на формата за качване: документът
     */
    public static function on_AfterPrepareEditTitle($mvc, &$res, &$data)
    {
        $rec = $data->form->rec;
        $doc = self::getDocTitle($rec->classId ?? null, $rec->objectId ?? null);
        if ($doc !== '') {
            $data->form->title = 'Качване на файл към||Upload a file to|* ' . $doc;
        }
    }


    /**
     * Групата на файла от формата за качване
     *
     * @param stdClass $rec
     * @param int      $typeId
     *
     * @return stdClass
     */
    protected static function getFormGroup($rec, $typeId)
    {
        return (object) array('classId' => (int) ($rec->classId ?? 0), 'objectId' => (int) ($rec->objectId ?? 0), 'typeId' => (int) $typeId,
            'detail' => trim((string) ($rec->detail ?? '')), 'ink' => trim((string) ($rec->ink ?? '')));
    }


    /**
     * Документът с връзка за заглавието на формата
     *
     * @param int|null $classId
     * @param int|null $objectId
     *
     * @return string
     */
    protected static function getDocTitle($classId, $objectId)
    {
        $mvc = ($classId && cls::load($classId, true)) ? cls::get($classId) : null;
        if (!$mvc || !$objectId) {

            return '';
        }

        return method_exists($mvc, 'getFormTitleLink') ? $mvc->getFormTitleLink($objectId) : type_Varchar::escape($mvc->getTitleById($objectId));
    }


    /**
     * Качените файлове: главният е първият, който не е PDF, PDF-ът със същото име - копието му, другите - още файлове;
     * файл, който вече е в групата, не се качва втори път; решението за предишните файлове - по типа или по отговора
     */
    public static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) {

            return;
        }
        $rec = $form->rec;
        $files = array();
        foreach (keylist::toArray($rec->files ?? '') as $id) {
            $fRec = fileman_Files::fetch($id);
            if ($fRec) {
                $files[$fRec->fileHnd] = $fRec;
            }
        }
        if (!$files) {
            $form->setError('files', 'Качете файл');

            return;
        }
        $main = null;
        foreach ($files as $fh => $fRec) {
            if (strtolower(fileman_Files::getExt($fRec->name)) != 'pdf') {
                $main = $fh;
                break;
            }
        }
        $main = $main ?: key($files);
        $rec->fh = $main;
        $rec->pdfFh = null;
        $more = array();
        foreach ($files as $fh => $fRec) {
            if ($fh === $main) {
                continue;
            }
            if (!$rec->pdfFh && strtolower(fileman_Files::getExt($fRec->name)) == 'pdf' && self::getBaseName($fRec->name) === self::getBaseName($files[$main]->name)) {
                $rec->pdfFh = $fh;
            } else {
                $more[$fRec->id] = $fRec->id;
            }
        }
        $rec->moreFh = $more ? keylist::fromArray($more) : null;

        $type = prodfiles_FileTypes::fetchByName($rec->typeName ?? '');
        if (!$type) {

            return;
        }
        if (($type->state ?? '') === 'closed') {
            $form->setError('typeName', 'Този тип файл е затворен||This file type is closed');

            return;
        }
        $group = self::getFormGroup($rec, $type->id);
        $known = self::findInGroup($group, $main);
        if ($known) {
            $form->setError('files', 'Файлът вече е записан като|* v' . (int) $known->version);

            return;
        }
        if (self::getPrevious($group)) {
            $rec->_rejectPrevious = ($type->rejectOld == 'yes') || ($type->rejectOld == 'ask' && ($rec->rejectOld ?? '') == 'yes');
        }
    }


    /**
     * Качен файл е следващата версия на групата си, чернова; новият тип се записва в типовете
     */
    public static function on_BeforeSave($mvc, &$id, $rec, $fields = null)
    {
        if (empty($rec->id)) {
            if (empty($rec->typeId) && !empty($rec->typeName)) {
                $rec->typeId = prodfiles_FileTypes::force($rec->typeName);
            }
            foreach (array('detail', 'ink') as $key) {
                $rec->{$key} = trim((string) ($rec->{$key} ?? ''));
            }
            if (empty($rec->version)) {
                $rec->version = self::getNextVersion($rec);
            }
            if (empty($rec->state)) {
                $rec->state = 'draft';
            }
        }
    }


    /**
     * Предишните файлове от групата на качения се оттеглят, ако така е решено във формата
     */
    public static function on_AfterSave($mvc, &$id, $rec, $fields = null)
    {
        if (!empty($rec->_rejectPrevious)) {
            unset($rec->_rejectPrevious);
            $rejected = self::rejectPrevious($rec);
            if ($rejected) {
                core_Statuses::newStatus('|Оттеглени|* v' . implode(', v', $rejected));
            }
        }
    }


    /**
     * Документът във вида и номера му в списъка
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec)
    {
        $doc = cls::load($rec->classId, true) ? cls::get($rec->classId) : null;
        $docRec = $doc ? $doc->fetch((int) $rec->objectId) : null;
        if ($docRec && $doc->haveRightFor('single', $docRec) && method_exists($doc, 'getHandle')) {
            $row->objectId = ht::createLink('#' . $doc->getHandle($rec->objectId), array($doc, 'single', $rec->objectId));
        }
    }


    /**
     * След качване - обратно в документа, на табчето
     */
    public static function on_AfterPrepareRetUrl($mvc, $res, $data)
    {
        if (isset($data->form) && $data->form->isSubmitted() && !empty($data->form->rec->classId) && empty(Request::get('ret_url'))) {
            $data->retUrl = self::getTabUrl(cls::getClassName($data->form->rec->classId), $data->form->rec->objectId);
        }
    }
}
