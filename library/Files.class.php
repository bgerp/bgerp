<?php


/**
 * Общите файлове на фирмата: виждат се от всички, които ползват Библиотеката.
 * Ограничение има само чрез ролите на групите. Файл за определени хора стои в документ, а не тук
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class library_Files extends core_Master
{
    /** Кофите: на версиите и на качените от формата */
    const BUCKET = 'library';
    const INPUT_BUCKET = 'libraryInput';

    /** Ползват я служителите от officer нагоре; manager и ceo наследяват officer */
    const READERS = 'officer,libraryMaster,admin';
    const MASTERS = 'libraryMaster,ceo,admin';

    /** Постоянният код има поне един разделител, за да се различава от манипулатор на файл */
    const CODE_PATTERN = '/^(?=.{3,80}$)[a-z][a-z0-9]*(?:[._-][a-z0-9]+)+$/D';

    /** Колко от текста на файла влиза в търсенето */
    const MAX_TEXT = 30000;

    public $title = 'Библиотека';
    public $singleTitle = 'Файл в Библиотеката||Library file';
    public $singleIcon = 'img/16/book.png';
    public $loadList = 'plg_Created,plg_Modified,plg_Rejected,plg_RowTools2,plg_Search,library_Wrapper';
    public $canRead = self::READERS;
    public $canList = self::READERS;
    public $canSingle = self::READERS;
    public $canAdd = self::READERS;
    public $canEdit = self::READERS;
    public $canReject = self::READERS;
    public $canRestore = self::READERS;
    public $canDelete = 'no_one';
    public $searchFields = 'title,code,description,keywords,groups,kindId';
    public $listFields = 'title';
    public $singleFields = 'preview,code,kindId,groups,description,keywords,origin,language,validUntil,containerId,history,uses,createdBy,createdOn';
    public $listItemsPerPage = 48;


    public function description()
    {
        $this->FLD('title', 'varchar(160)', 'caption=Име,mandatory');
        $this->FLD('groups', 'keylist(mvc=library_Groups,select=name,parentId=parentId)', 'caption=Групи');
        $this->FLD('kindId', 'key(mvc=library_Kinds,select=name)', 'caption=Вид,mandatory');
        $this->FLD('description', 'text(rows=4)', 'caption=Описание');
        $this->FLD('keywords', 'varchar(500)', 'caption=Ключови думи,hint=Например вид торбичка|* - |материал|*, |цвят|*, |дръжка|*, |печат');
        $this->FLD('origin', 'enum(own=Наш файл||Our file,client=От клиент||From a customer,bought=Купен||Bought,ai=Генериран от AI||AI generated,unknown=Не се знае||Unknown)', 'caption=Произход,notNull,value=unknown');
        $this->FLD('language', 'varchar(2)', 'caption=Език,hint=Двубуквен код|*: bg, en, de');
        $this->FLD('validUntil', 'date', 'caption=Валиден до');
        $this->FLD('containerId', 'key(mvc=doc_Containers)', 'caption=Към документ,input=none');
        $this->FLD('code', 'varchar(80)', 'caption=Постоянен код||Permanent code,hint=За файлове|*, |които се търсят винаги по него|*, |например|* letterhead.en');
        $this->FLD('version', 'int', 'caption=Версия,input=none,notNull,value=0');
        $this->FLD('fileHnd', 'varchar(32)', 'caption=Файл,input=none,single=none');
        $this->FLD('dataId', 'key(mvc=fileman_Data)', 'input=none,column=none,single=none');
        $this->FLD('ext', 'varchar(10)', 'caption=Формат,input=none');
        $this->FLD('textState', 'enum(wait=Чака,done=Готов)', 'input=none,column=none,single=none,notNull,value=wait');
        $this->FNC('document', 'varchar(32)', 'caption=Към документ,input,single=none,hint=Артикул или друг документ|*, |например|* #Art123');
        $this->FNC('upload', 'fileman_FileType(bucket=' . self::INPUT_BUCKET . ')', 'caption=Нова версия||New version->Файл,input,single=none');
        $this->FNC('versionNote', 'varchar(255)', 'caption=Нова версия||New version->Какво е сменено||What changed,input,single=none');
        $this->FNC('expectedVersion', 'int', 'input=hidden,single=none');
        $this->FNC('preview', 'html', 'caption=Файл,input=none,single=show');
        $this->FNC('history', 'html', 'caption=Версии,input=none,single=show');
        $this->FNC('uses', 'html', 'caption=Ползван в||Used in,input=none,single=show');
        $this->setDbUnique('code');
        $this->setDbIndex('dataId');
        $this->setDbIndex('textState');
    }


    // ---------------------------------------------------------------- достъп

    public static function isMaster($userId = null)
    {
        return (bool) core_Users::haveRole(self::MASTERS, $userId);
    }


    /** Файл в група за определени роли се вижда само с тях, дори да е и в друга група */
    public static function visible($rec, $userId = null)
    {
        return !array_intersect_key(keylist::toArray($rec->groups ?? ''), library_Groups::getForbidden($userId));
    }


    /**
     * Самият файл, стигнал до колега чрез документ, връзка или постоянен код, се отваря и без достъп до Библиотеката.
     * Ролите на групите важат и тук
     */
    public static function canOpen($rec, $userId = null)
    {
        return core_Users::haveRole('powerUser', $userId) && self::visible($rec, $userId);
    }


    public static function limitVisible($query)
    {
        foreach (library_Groups::getForbidden() as $id) $query->where("#groups IS NULL OR LOCATE('|{$id}|', #groups) = 0");
    }


    /** Официален файл в употреба: с постоянен код и от вид, който се сменя само от отговорник */
    public static function isOfficial($rec)
    {
        return !empty($rec->code) && !empty($rec->kindId) && library_Kinds::fetchField($rec->kindId, 'official') === 'yes';
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($roles === 'no_one' || !is_object($rec) || empty($rec->id)) return;
        // Непроменените данни: формата вече може да носи новите стойности
        $stored = self::fetch($rec->id, '*', false);
        if (!$stored || !self::visible($stored, $userId)) {
            $roles = 'no_one';

            return;
        }
        if (in_array($action, array('edit', 'reject', 'restore'), true)
            && (self::isOfficial($stored) || (int) $stored->createdBy !== (int) ($userId ?? core_Users::getCurrent()))) {
            $roles = self::MASTERS;
        }
        if ($action === 'edit' && $stored->state === 'rejected') $roles = 'no_one';
    }


    // ---------------------------------------------------------------- намиране

    public static function byCode($code)
    {
        return self::fetch(array("#code = '[#1#]'", $code), '*', false);
    }


    /** Записът по манипулатор на някоя от версиите */
    public static function byHandle($fh)
    {
        $version = $fh ? library_Versions::fetch(array("#fileHnd = '[#1#]'", $fh)) : null;

        return $version ? self::fetch($version->fileId) : null;
    }


    /** Действащият запис със същото съдържание, ако потребителят го вижда */
    public static function byData($dataId)
    {
        $query = self::getQuery();
        $query->where(array("#dataId = [#1#] AND #state != 'rejected'", (int) $dataId));
        self::limitVisible($query);
        $query->orderBy('id', 'ASC');

        return $query->fetch() ?: null;
    }


    /**
     * Действащият файл по постоянен код, с правата на текущия потребител
     *
     * @return stdClass|null
     */
    public static function resolve($code)
    {
        $rec = is_string($code) && preg_match(self::CODE_PATTERN, $code) ? self::byCode($code) : null;

        return $rec && $rec->state !== 'rejected' && self::canOpen($rec) ? $rec : null;
    }


    public static function isExpired($rec)
    {
        return !empty($rec->validUntil) && substr($rec->validUntil, 0, 10) < dt::today();
    }


    /** Файлът е само в документи от папки с ограничен достъп */
    public static function isRestrictedSource($dataId)
    {
        $query = doc_Files::getQuery();
        $query->EXT('access', 'doc_Folders', 'externalName=access,externalKey=folderId');
        $query->where(array("#dataId = [#1#]", (int) $dataId));
        $query->show('access');
        $query->limit(200);
        $found = false;
        while ($rec = $query->fetch()) {
            if (!in_array($rec->access, array('private', 'secret'), true)) return false;
            $found = true;
        }

        return $found;
    }


    // ---------------------------------------------------------------- запис

    /**
     * Общата проверка на формите и на инструментите
     *
     * @param stdClass      $rec
     * @param stdClass|null $source - новият файл, ако има
     *
     * @return array - поле => грешка
     */
    public static function check($rec, $source = null)
    {
        $errors = array();
        $rec->title = trim($rec->title ?? '');
        $rec->groups = library_Groups::normalize($rec->groups ?? null);
        if ($rec->title === '') $errors['title'] = 'Въведете име на файла.';
        if (!self::visible($rec)) $errors['groups'] = 'Нямате достъп до избраната група.';
        $kind = !empty($rec->kindId) ? library_Kinds::fetch($rec->kindId) : null;
        if (!$kind) $errors['kindId'] = 'Изберете вид на файла.';
        $ext = $source ? strtolower(fileman_Files::getExt($source->name)) : ($rec->ext ?? '');
        $exts = $kind ? library_Kinds::getExts($kind) : array();
        if ($exts && !in_array($ext, $exts, true)) $errors['kindId'] = "Видът „{$kind->name}“ не приема формат „{$ext}“.";
        $rec->language = strtolower(trim($rec->language ?? '')) ?: null;
        if ($rec->language && !preg_match('/^[a-z]{2}$/D', $rec->language)) $errors['language'] = 'Езикът е с две латински букви.';

        $rec->code = strtolower(trim($rec->code ?? '')) ?: null;
        $old = !empty($rec->id) ? self::fetch($rec->id, '*', false) : null;
        if ($rec->code !== ($old->code ?? null)) {
            if (!self::isMaster()) $errors['code'] = 'Постоянен код слага само отговорник на Библиотеката.';
            elseif ($rec->code && !preg_match(self::CODE_PATTERN, $rec->code)) $errors['code'] = 'Кодът е с малки латински букви и цифри и поне една точка или тире, например letterhead.en.';
            elseif ($rec->code && ($other = self::byCode($rec->code)) && (int) $other->id !== (int) ($rec->id ?? 0)) $errors['code'] = 'Кодът вече се използва.';
        }

        return $errors;
    }


    /** Контейнерът на документ по хендъл, ако потребителят го вижда */
    public static function findDocument($handle)
    {
        try {
            $doc = doc_Containers::getDocumentByHandle(ltrim(trim($handle), '#'));

            return $doc && $doc->haveRightFor('single') ? (int) $doc->fetchField('containerId') : null;
        } catch (core_exception_Expect $e) {

            return null;
        }
    }


    /**
     * Новият файл се подава в $rec->_source (запис от fileman_Files). Без него се променя само описанието:
     * указателят към версията не може да се върне от стара форма
     */
    public function save_(&$rec, $fields = null, $mode = null)
    {
        $pointer = array('version', 'fileHnd', 'dataId', 'ext');
        if (empty($rec->_source)) {
            expect(!empty($rec->id), 'Липсва файл за новия запис');
            $requested = $fields === null ? array_keys(get_object_vars($rec)) : array_keys(arr::make($fields, true));
            $names = array_filter($requested, function ($name) { return $this->getField($name, false); });

            return parent::save_($rec, array_values(array_diff($names, $pointer)), $mode);
        }

        $source = $rec->_source;
        $key = 'library.' . (empty($rec->id) ? 'data.' . $source->dataId : 'file.' . $rec->id);
        if (!core_Locks::obtain($key, 60, 4, 4)) throw new RuntimeException('Друг колега записва същия файл. Опитайте отново след малко.');
        try {
            $old = !empty($rec->id) ? self::fetch($rec->id, '*', false) : null;
            if ($old && (int) $old->version !== (int) ($rec->expectedVersion ?? 0)) throw new InvalidArgumentException('Има по-нова версия на файла. Отворете отново записа.');
            if (!$old && ($same = self::byData($source->dataId))) {
                // Две едновременни добавяния на един файл дават един запис
                return $rec->id = $same->id;
            }
            if ($old && (int) $old->dataId === (int) $source->dataId) {
                unset($rec->_source);

                return $this->save_($rec, $fields, $mode);
            }
            // Прекъснат запис може да е оставил версия, която не е станала действаща
            $last = $old ? library_Versions::getAll($old->id) : array();
            $last = $last ? (int) reset($last)->version : 0;
            $rec->version = max($last, (int) ($old->version ?? 0)) + 1;
            $rec->dataId = $source->dataId;
            $rec->ext = strtolower(fileman_Files::getExt($source->name));
            $rec->textState = 'wait';
            $created = false;
            $rec->fileHnd = fileman_Files::absorbData($source->dataId, fileman_Buckets::fetchByName(self::BUCKET), $source->name, true, $created);
            expect($rec->fileHnd, 'Файлът не е записан');
            if (!$old && !parent::save_($rec, null, $mode)) return false;
            $version = (object) array('fileId' => $rec->id, 'version' => $rec->version, 'fileHnd' => $rec->fileHnd, 'dataId' => $rec->dataId, 'note' => $rec->versionNote ?? null);
            expect(library_Versions::save($version), 'Версията не е записана');

            return $old ? parent::save_($rec, null, $mode) : $rec->id;
        } finally {
            core_Locks::release($key);
        }
    }


    /** Името на нов запис от името на файла */
    public static function titleFromName($name)
    {
        $base = preg_replace('/\.[a-z0-9]{1,10}$/i', '', (string) $name);

        return mb_substr(trim(preg_replace('/[_\s]+/u', ' ', $base)) ?: (string) $name, 0, 160);
    }


    // ---------------------------------------------------------------- форми

    /** Нов запис се прави само от формата за качване: един или много файлове наведнъж */
    protected static function on_BeforeAction($mvc, &$res, $act)
    {
        if (strtolower($act ?? '') === 'add') {
            $res = new Redirect(array($mvc, 'upload', 'groupId' => Request::get('groupId', 'varchar'), 'ret_url' => true));

            return false;
        }
    }


    public function act_Upload()
    {
        $this->requireRightFor('add');
        $fh = Request::get('fh', 'varchar');
        $source = null;
        if ($fh) {
            $source = fileman_Files::fetchByFh($fh);
            expect404($source);
            fileman_Files::requireRightFor('single', $source);
        }
        $form = cls::get('core_Form');
        $form->title = 'Добавяне в Библиотеката||Add to the library';
        if ($source) {
            $form->info = tr('Файл') . ': <b>' . type_Varchar::escape($source->name) . '</b>';
            $form->FNC('title', 'varchar(160)', 'caption=Име,input,mandatory');
            $form->setDefault('title', self::titleFromName($source->name));
        } else {
            $form->FNC('files', 'fileman_type_Files(bucket=' . self::INPUT_BUCKET . ',align=vertical)', 'caption=Файлове,input,mandatory');
        }
        foreach (array('groups', 'kindId', 'origin', 'description') as $name) {
            $form->fields[$name] = clone $this->getField($name);
            $form->fields[$name]->type = clone $this->fields[$name]->type;
            $form->fields[$name]->input = 'input';
            $form->fields[$name]->mandatory = null;
        }
        $form->setSuggestions('groups', library_Groups::getPaths());
        $form->setOptions('kindId', array('' => '') + library_Kinds::getActive());
        $form->setField('kindId', 'placeholder=Според файла||By the file');
        $form->setDefault('origin', 'own');
        $groupIds = array_intersect_key(keylist::toArray(Request::get('groupId', 'varchar')), library_Groups::getPaths());
        $form->setDefault('groups', library_Groups::normalize(keylist::fromArray($groupIds)));
        $form->input();

        if ($form->isSubmitted()) {
            $sources = array();
            if ($source) $sources[] = $source;
            else {
                foreach (keylist::toArray($form->rec->files) as $id) $sources[] = fileman_Files::fetch($id);
            }
            $sources = array_filter($sources);
            $recs = $restricted = array();
            foreach ($sources as $one) {
                fileman_Files::requireRightFor('single', $one);
                $kindId = $form->rec->kindId ?: (library_Kinds::guess(fileman_Files::getExt($one->name))->id ?? null);
                $rec = (object) array('title' => $source ? $form->rec->title : self::titleFromName($one->name), 'groups' => $form->rec->groups,
                    'kindId' => $kindId, 'origin' => $form->rec->origin, 'description' => $form->rec->description,
                    'state' => 'active', '_source' => $one);
                foreach (self::check($rec, $one) as $field => $error) $form->setError(isset($form->fields[$field]) ? $field : 'kindId', "{$one->name}: {$error}");
                if (self::isRestrictedSource($one->dataId)) $restricted[] = $one->name;
                $recs[] = $rec;
            }
            if ($restricted) {
                $form->setWarning($source ? 'title' : 'files', 'Файлът е от папка с ограничен достъп, а в Библиотеката ще го виждат и други колеги|*: ' . type_Varchar::escape(implode(', ', $restricted)));
            }
            if ($recs && !$form->gotErrors()) {
                $added = $existing = 0;
                foreach ($recs as $rec) {
                    if ($same = self::byData($rec->_source->dataId)) {
                        $rec->id = $same->id;
                        ++$existing;
                        continue;
                    }
                    $this->save($rec);
                    $this->logWrite('Добавяне', $rec->id);
                    ++$added;
                }
                $msg = $added ? "|Добавени файлове|*: {$added}" : '';
                if ($existing) $msg .= ($msg ? '. ' : '|*') . tr('Вече са в Библиотеката') . ": {$existing}";

                return new Redirect(countR($recs) === 1 ? array($this, 'single', $rec->id) : array($this, 'list'), $msg);
            }
        }
        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon=img/16/disk.png');
        $form->toolbar->addBtn('Отказ', getRetUrl() ?: array($this, 'list'), 'ef_icon=img/16/close-red.png');

        return $this->renderWrapping($form->renderHtml());
    }


    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = $data->form;
        $rec = $form->rec;
        if (empty($rec->id)) return;
        $form->setSuggestions('groups', library_Groups::getPaths($rec->groups ?? null));
        $options = library_Kinds::getActive();
        if (!empty($rec->kindId) && !isset($options[$rec->kindId])) $options[$rec->kindId] = library_Kinds::fetchField($rec->kindId, 'name');
        $form->setOptions('kindId', $options);
        $form->setDefault('expectedVersion', $rec->version);
        if (!empty($rec->containerId)) $form->setDefault('document', self::getDocumentHandle($rec->containerId));
        if (!self::isMaster()) $form->setField('code', 'input=none');
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted() || empty($form->rec->id)) return;
        $rec = $form->rec;
        $source = null;
        if (!empty($rec->upload)) {
            $source = fileman_Files::fetchByFh($rec->upload);
            if (!$source || !fileman_Files::haveRightFor('single', $source)) $form->setError('upload', 'Файлът не е достъпен.');
        }
        foreach (self::check($rec, $source) as $field => $error) $form->setError($field, $error);
        $handle = trim($rec->document ?? '');
        $old = self::fetch($rec->id, '*', false);
        $unchanged = $handle !== '' && !empty($old->containerId) && $handle === self::getDocumentHandle($old->containerId);
        $rec->containerId = $handle === '' ? null : ($unchanged ? $old->containerId : self::findDocument($handle));
        if ($handle !== '' && !$rec->containerId) $form->setError('document', 'Няма такъв документ или нямате достъп до него.');
        if ((int) ($rec->expectedVersion ?? 0) !== (int) $old->version) $form->setError('upload', 'Има по-нова версия на файла. Отворете отново записа.');
        if ($source && !$form->gotErrors()) $rec->_source = $source;
    }


    public static function getDocumentHandle($containerId)
    {
        try {
            $doc = doc_Containers::getDocument($containerId);

            return $doc ? '#' . $doc->getHandle() : '';
        } catch (core_exception_Expect $e) {

            return '';
        }
    }


    // ---------------------------------------------------------------- търсене

    /** Към думите от полетата: пълният път на групите, документът и текстът от файла */
    protected static function on_AfterGetSearchKeywords($mvc, &$searchKeywords, $rec)
    {
        $rec = !empty($rec->id) && !property_exists($rec, 'dataId') ? self::fetch($rec->id) : $rec;
        $more = '';
        if (!empty($rec->groups)) {
            foreach (keylist::toArray($rec->groups) as $id) $more .= ' ' . library_Groups::getVerbal($id, 'name');
        }
        if (!empty($rec->containerId)) {
            try {
                $doc = doc_Containers::getDocument($rec->containerId);
                $more .= ' ' . $doc->getHandle() . ' ' . strip_tags((string) $doc->getTitleById());
            } catch (core_exception_Expect $e) {
                // Документът го няма
            }
        }
        if ($more !== '') $searchKeywords .= ' ' . plg_Search::normalizeText($more);
        if (!empty($rec->dataId)) $searchKeywords .= ' ' . mb_substr((string) fileman_Data::fetchField($rec->dataId, 'searchKeywords'), 0, self::MAX_TEXT);
    }


    /** Текстът се извлича от fileman след качването, затова се добавя по-късно */
    public static function cron_IndexText()
    {
        $query = self::getQuery();
        $query->EXT('processed', 'fileman_Data', 'externalName=processed,externalKey=dataId');
        $query->where("#textState = 'wait' AND #processed = 'yes'");
        $query->orderBy('id', 'ASC');
        $query->limit(200);
        $deadline = time() + 45;
        while (time() < $deadline && ($rec = $query->fetch())) {
            $rec->textState = 'done';
            self::save($rec, 'textState,searchKeywords');
        }
    }


    /** Списъкът само с файловете от групата и подгрупите ѝ */
    public static function getGroupUrl($groupId)
    {
        return array('library_Files', 'list', 'groupId' => "|{$groupId}|");
    }


    /** Филтрите на списъка и на инструментите. groupId е една група или keylist */
    public static function applyFilter($query, $filter)
    {
        self::limitVisible($query);
        if (!empty($filter->groupId)) $query->likeKeylist('groups', keylist::fromArray(library_Groups::getDescendantArray($filter->groupId)));
        if (!empty($filter->kindId)) $query->where(array("#kindId = [#1#]", (int) $filter->kindId));
        if (!empty($filter->origin)) $query->where(array("#origin = '[#1#]'", $filter->origin));
    }


    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $form = $data->listFilter;
        $form->FNC('groupId', 'keylist(mvc=library_Groups,select=name,parentId=parentId)', 'caption=Група,placeholder=Всички групи,input,silent');
        $form->setSuggestions('groupId', library_Groups::getPaths());
        $form->setOptions('kindId', array('' => '') + library_Kinds::getActive());
        $form->setField('kindId', array('mandatory' => null, 'placeholder' => 'Всички видове||All types'));
        $form->setOptions('origin', array('' => 'Всеки произход||Any origin') + $mvc->getFieldType('origin')->options);
        $form->setField('origin', array('notNull' => null, 'value' => null, 'mandatory' => null));
        $form->showFields = 'search,groupId,kindId,origin';
        $form->view = 'horizontal';
        $form->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon=img/16/funnel.png');
        $form->input($form->showFields, 'silent');
        self::applyFilter($data->query, $form->rec);
        $data->query->orderBy('id', 'DESC');
    }


    protected static function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        if (!$mvc->haveRightFor('add')) return;
        $data->toolbar->removeBtn('btnAdd');
        $groupId = $data->listFilter->rec->groupId ?? null;
        $data->toolbar->addBtn('Добавяне', array($mvc, 'upload', 'groupId' => $groupId, 'ret_url' => true), 'id=btnAdd,order=1', 'ef_icon=img/16/add.png,title=Добавяне на един или много файлове');
    }


    // ---------------------------------------------------------------- изглед

    /** Без празни редове за версиите и употребата */
    protected static function on_AfterPrepareSingle($mvc, &$res, $data)
    {
        foreach (array('history', 'uses') as $name) {
            if (empty($data->row->{$name})) unset($data->singleFields[$name]);
        }
    }


    protected static function on_AfterPrepareSingleToolbar($mvc, &$res, $data)
    {
        // Показването в сайта е отделно решение, не бърз бутон
        $data->toolbar->removeBtn('Вграждане');
    }


    /** Списъкът е с миниатюри: снимките се избират с поглед */
    protected static function on_BeforeRenderListTable($mvc, &$res, &$data)
    {
        if (!$data->recs) return;
        // За Аида и при печат остава обикновената таблица
        if (Mode::is('renderForLlm') || Mode::is('printing')) return;
        $res = new ET("<div class='library-grid'>[#ITEMS#]</div>");
        foreach ($data->recs as $rec) {
            $title = type_Varchar::escape($rec->title);
            $marks = '';
            if ($rec->origin === 'ai') $marks .= "<span class='library-mark'>AI</span>";
            if (self::isExpired($rec)) $marks .= "<span class='library-mark library-expired'>" . tr('Изтекъл') . '</span>';
            $body = "<span class='library-thumb'>" . self::getPicture($rec, 220, 160) . $marks . "</span><span class='library-name' title='" . ht::escapeAttr($rec->title) . "'>{$title}</span>";
            $res->append(ht::createLink(new ET('[#1#]', $body), array($mvc, 'single', $rec->id), false, array('class' => 'library-item' . ($rec->state === 'rejected' ? ' state-rejected' : ''))), 'ITEMS');
        }
        $res->push('library/css/library.css', 'CSS');

        return false;
    }


    /** Миниатюра на картинка или разширението на друг файл */
    private static function getPicture($rec, $width, $height)
    {
        if ($rec->fileHnd && $rec->ext !== 'svg') {
            try {
                if (thumb_Img::isAllowedForThumb($rec->fileHnd)) {
                    $thumb = new thumb_Img($rec->fileHnd, $width, $height, 'fileman');

                    return (string) $thumb->createImg(array('alt' => $rec->title, 'loading' => 'lazy'));
                }
            } catch (core_exception_Expect $e) {
                // Повредена картинка се показва като файл
            }
        }

        return "<span class='library-ext'>" . type_Varchar::escape(strtoupper($rec->ext ?: '?')) . '</span>';
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (!isset($fields['-single'])) return;
        $file = $rec->fileHnd ? fileman_Files::getLink($rec->fileHnd) : '';
        $row->preview = new ET("<div class='library-single'>[#1#]<div>[#2#]</div></div>", self::getPicture($rec, 640, 420), $file);
        $row->preview->push('library/css/library.css', 'CSS');
        if (!empty($rec->groups)) {
            $links = array();
            foreach (keylist::toArray($rec->groups) as $id) $links[] = ht::createLink(library_Groups::getVerbal($id, 'name'), self::getGroupUrl($id));
            $row->groups = implode('<br>', $links);
        }
        if (self::isExpired($rec)) $row->validUntil = "<span class='red'>{$row->validUntil} - " . tr('изтекъл') . '</span>';
        $row->containerId = !empty($rec->containerId) ? self::getDocumentLink($rec->containerId) : null;

        $history = array();
        foreach (library_Versions::getAll($rec->id) as $version) {
            if ($version->version > $rec->version) continue;
            $history[] = fileman_Files::getLink($version->fileHnd, 'v' . $version->version) . ' ' . dt::mysql2verbal($version->createdOn, 'smartDate') . ' '
                . type_Varchar::escape(core_Users::getNick($version->createdBy)) . (empty($version->note) ? '' : ' - ' . type_Varchar::escape($version->note));
        }
        $row->history = countR($history) > 1 ? implode('<br>', $history) : null;

        $uses = array();
        $found = library_Uses::find($rec);
        foreach ($found['documents'] as $containerId) $uses[] = self::getDocumentLink($containerId);
        foreach ($found['files'] as $fh => $use) $uses[] = fileman_Files::getLink($fh) . (empty($use->note) ? '' : ' - ' . type_Varchar::escape($use->note));
        $row->uses = $uses ? implode('<br>', array_filter($uses)) : null;
    }


    private static function getDocumentLink($containerId)
    {
        try {
            return (string) doc_Containers::getDocument($containerId)->getLink(false);
        } catch (core_exception_Expect $e) {

            return '';
        }
    }
}
