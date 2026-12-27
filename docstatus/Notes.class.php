<?php


/**
 * Статуси на документи: кратки редове под хендъла на документа - съобщение, предупреждение
 * или грешка - оставени от човек, от процес или от AI.
 *
 * Един ред има документ (containerId), сериозност, текст, състояние (активен/затворен/
 * оттеглен - затвореният е решен и не се показва, а оттегленият остава зачеркнат), споделяне
 * (празно = всички с достъп до документа) и източник (клас и запис - процес, разговор,
 * инструмент), който може да покаже връзка към себе си.
 *
 * Показването е в docstatus_plg_Document: редовете под хендъла (мястото ABOVE_LETTER_HEAD);
 * никога в печат, PDF, имейл и текстов експорт. Рендира се в персоналния кеш на документа,
 * който се инвалидира при промяна. Без брояч в реда с хендъла - самите редове са сигналът.
 *
 * Други пакети добавят динамични редове (напр. „споменат в разговор с Аида“) чрез плъгин
 * върху docstatus_Notes с кука on_AfterPrepareRows($mvc, &$rows, $containerId, $userId) - без
 * да записват копия, така че видимостта им следва източника.
 *
 * @category  smart
 * @package   docstatus
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class docstatus_Notes extends core_Manager
{


    /**
     * Максимална дължина на текста в символи
     */
    const MAX_TEXT_LEN = 1000;


    /**
     * Колко реда се показват под документа; останалите - през „Още“
     */
    const MAX_ROWS = 5;


    /**
     * Заглавие на мениджъра
     */
    public $title = 'Статуси на документи';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Статус';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_Modified, docstatus_Wrapper, plg_Sorting';


    /**
     * Кой може да разглежда списъка - за конкретен документ всеки с достъп до него, без
     * документ само ceo/admin (виж on_AfterPrepareListFilter())
     */
    public $canList = 'powerUser';


    /**
     * Кой може да добавя статус - с достъп до документа (виж on_AfterGetRequiredRoles())
     */
    public $canAdd = 'powerUser';


    /**
     * Статусите не се редактират - затварят се и се добавя нов
     */
    public $canEdit = 'no_one';


    /**
     * Статусите не се трият
     */
    public $canDelete = 'no_one';


    /**
     * Кой може да затвори статус - авторът или ceo/admin (виж on_AfterGetRequiredRoles())
     */
    public $canClose = 'powerUser';


    /**
     * Оттегляне - само от автора, включително когато Аида е работила от негово име
     */
    public $canReject = 'powerUser';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'containerId=Документ, severity, text, state, sharedUsers, source, createdOn, createdBy';


    /**
     * Без общ бутон „Добавяне“ в списъка - статус се добавя от документа (виж
     * docstatus_plg_Document), защото винаги е към конкретен документ
     */
    public $listAddBtn = false;


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('containerId', 'key(mvc=doc_Containers)', 'caption=Документ, mandatory, input=hidden, silent');
        $this->FLD('severity', 'enum(message=Съобщение, warning=Предупреждение, error=Грешка)', 'caption=Сериозност, mandatory, notNull, value=message, maxRadio=3');
        $this->FLD('text', 'richtext(rows=3)', 'caption=Текст, mandatory');
        $this->FLD('state', 'enum(active=Активен, closed=Затворен, rejected=Оттеглен)', 'caption=Състояние, notNull, value=active, input=none');
        $this->FLD('sharedUsers', 'userList(showClosedUsers=no)', 'caption=Споделено с, hint=Празно - за всички с достъп до документа');

        // Кой процес, разговор или инструмент е оставил статуса - за връзка назад и справки
        $this->FLD('sourceClass', 'class(allowEmpty)', 'caption=Източник->Клас, input=none');
        $this->FLD('sourceId', 'int', 'caption=Източник->Ид, input=none');
        $this->FNC('source', 'varchar', 'caption=Източник, input=none');

        $this->setDbIndex('containerId, state');
        $this->setDbIndex('sourceClass, sourceId');
    }


    /**
     * Сериозностите по нарастваща тежест
     *
     * @return array
     */
    public static function getSeverities()
    {
        return array('message', 'warning', 'error');
    }


    /**
     * Записва статус на документ
     *
     * @param int    $containerId
     * @param string $severity     message|warning|error
     * @param string $text         Кратък текст (bbCode, #хендъли)
     * @param array  $options      sharedUsers (масив от id-та или keylist), sourceClass (клас или id), sourceId
     *
     * @return int  id на статуса
     */
    public static function add($containerId, $severity, $text, $options = array())
    {
        $containerId = (int) $containerId;
        expect($containerId > 0 && doc_Containers::fetch($containerId, 'id', false), 'Липсва документ', $containerId);
        expect(in_array($severity, self::getSeverities(), true), 'Непозната сериозност', $severity);
        $text = trim((string) $text);
        expect($text !== '', 'Липсва текст на статуса');
        expect(preg_match('/^.{1,' . self::MAX_TEXT_LEN . '}$/us', $text), 'Прекалено дълъг текст на статуса');

        $rec = (object) array('containerId' => $containerId, 'severity' => $severity, 'text' => $text, 'state' => 'active');
        if (!empty($options['sharedUsers'])) {
            $rec->sharedUsers = is_array($options['sharedUsers']) ? keylist::fromArray(array_combine($options['sharedUsers'], $options['sharedUsers'])) : $options['sharedUsers'];
        }
        if (!empty($options['sourceClass'])) {
            $rec->sourceClass = is_numeric($options['sourceClass']) ? (int) $options['sourceClass'] : core_Classes::getId($options['sourceClass']);
            $rec->sourceId = ((int) ($options['sourceId'] ?? 0)) ?: null;
        }
        self::save($rec);
        self::invalidateCache($containerId);

        return $rec->id;
    }


    /**
     * Затваря статус (решен или неактуален) - остава в историята, не се показва под документа
     *
     * @param int $id
     *
     * @return stdClass  Записът
     */
    public static function close($id)
    {
        $rec = self::fetch((int) $id, '*', false);
        expect($rec, 'Липсва статус', $id);
        if (($rec->state ?? null) === 'active') {
            $rec->state = 'closed';
            self::save($rec, 'state');
            self::invalidateCache($rec->containerId);
        }

        return $rec;
    }


    /**
     * Вижда ли потребителят статуса: без споделяне - всеки с достъп до документа; със
     * споделяне - посочените, авторът и ceo/admin
     *
     * @param stdClass $rec
     * @param int|null $userId
     *
     * @return bool
     */
    public static function canSee($rec, $userId = null)
    {
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();
        if (empty($rec->sharedUsers)) {

            return true;
        }
        if ($userId > 0 && ((int) ($rec->createdBy ?? 0) === $userId || type_Keylist::isIn($userId, $rec->sharedUsers))) {

            return true;
        }

        return core_Users::haveRole('ceo,admin', $userId);
    }


    /**
     * SQL условие за видимите статуси на потребителя (виж canSee()); null за ceo/admin
     *
     * @param int|null $userId
     *
     * @return string|null
     */
    public static function getVisibilityCondition($userId = null)
    {
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();
        if (core_Users::haveRole('ceo,admin', $userId)) {

            return null;
        }
        $cond = "#sharedUsers IS NULL OR #sharedUsers = ''";
        if ($userId > 0) {
            $cond .= " OR #createdBy = {$userId} OR LOCATE('|{$userId}|', #sharedUsers)";
        }

        return "({$cond})";
    }


    /**
     * Има ли потребителят достъп до документа
     *
     * @param int      $containerId
     * @param int|null $userId
     *
     * @return bool
     */
    public static function canAccessDocument($containerId, $userId = null)
    {
        $cRec = doc_Containers::fetch((int) $containerId, 'id,docId,docClass', false);
        if (!$cRec || empty($cRec->docId) || empty($cRec->docClass)) {

            return false;
        }
        try {

            return (bool) doc_Containers::getDocument($cRec)->haveRightFor('single', $userId);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {

            return false;
        }
    }


    /**
     * Статусите на документа, видими за потребителя, по реда на записване
     *
     * @param int      $containerId
     * @param int|null $userId
     * @param bool     $onlyActive
     *
     * @return array  id => запис
     */
    public static function getFor($containerId, $userId = null, $onlyActive = true)
    {
        $res = array();
        $query = self::getQuery();
        $query->where(array('#containerId = [#1#]', (int) $containerId));
        if ($onlyActive) {
            $query->where("#state = 'active'");
        }
        $query->orderBy('createdOn', 'ASC');
        $query->orderBy('id', 'ASC');
        while ($rec = $query->fetch()) {
            if (self::canSee($rec, $userId)) {
                $res[$rec->id] = $rec;
            }
        }

        return $res;
    }


    /**
     * Броят активни видими статуси и най-високата им сериозност
     *
     * @param int      $containerId
     * @param int|null $userId
     *
     * @return array  array(брой, сериозност|null)
     */
    public static function countActive($containerId, $userId = null)
    {
        $count = 0;
        $top = null;
        $order = array_flip(self::getSeverities());
        foreach (self::getFor($containerId, $userId) as $rec) {
            $count++;
            if ($top === null || ($order[$rec->severity] ?? 0) > ($order[$top] ?? 0)) {
                $top = $rec->severity;
            }
        }

        return array($count, $top);
    }


    /**
     * Редовете за показване под документа - от записаните статуси; плъгини върху този
     * мениджър добавят динамични редове с кука on_AfterPrepareRows($mvc, &$rows, $containerId,
     * $userId). Всеки ред: severity (message|warning|error|chat|rejected), text (HTML), author (HTML),
     * time (текст), source (HTML), closeUrl/rejectUrl (масив или null), createdOn (за подредбата)
     *
     * @param int      $containerId
     * @param int|null $userId
     *
     * @return array
     */
    public function prepareRows_($containerId, $userId = null)
    {
        $rows = array();
        foreach (self::getFor($containerId, $userId, false) as $rec) {
            if (($rec->state ?? null) === 'closed') {
                continue;
            }
            $isRejected = ($rec->state ?? null) === 'rejected';
            $rows[] = (object) array(
                'id'        => $rec->id ?? null,
                'severity'  => $isRejected ? 'rejected' : ($rec->severity ?? 'message'),
                'text'      => (string) self::getVerbal($rec, 'text'),
                'author'    => (string) crm_Profiles::createLink($rec->createdBy ?? null),
                'time'      => (string) dt::mysql2verbal($rec->createdOn ?? null, 'smartTime'),
                'source'    => self::getSourceVerbal($rec),
                'closeUrl'  => self::haveRightFor('close', $rec, $userId) ? array('docstatus_Notes', 'close', $rec->id ?? null, 'ret_url' => true) : null,
                'rejectUrl' => self::haveRightFor('reject', $rec, $userId) ? array('docstatus_Notes', 'reject', $rec->id ?? null, 'ret_url' => true) : null,
                'rejection' => $isRejected ? self::getRejectionVerbal($rec) : '',
                'createdOn' => $rec->createdOn ?? null,
            );
        }

        return $rows;
    }


    /**
     * Блокът с редовете под хендъла на документа; null, ако няма какво да се покаже
     *
     * @param int      $containerId
     * @param int|null $userId
     *
     * @return core_ET|null
     */
    public static function renderBlock($containerId, $userId = null)
    {
        $rows = (array) cls::get('docstatus_Notes')->prepareRows($containerId, $userId);
        if (!$rows) {

            return null;
        }
        usort($rows, function ($a, $b) {
            return strcmp((string) ($a->createdOn ?? ''), (string) ($b->createdOn ?? ''));
        });
        $total = count($rows);
        $rejectedCount = 0;
        foreach ($rows as $row) {
            if (($row->severity ?? null) === 'rejected') {
                $rejectedCount++;
            }
        }
        $rows = array_slice($rows, -self::MAX_ROWS);

        $tpl = new ET("<div class='docstatus-block'>");
        foreach ($rows as $row) {
            $severity = $row->severity ?? 'message';
            if (!in_array($severity, array('message', 'warning', 'error', 'chat', 'rejected'), true)) {
                $severity = 'message';
            }
            $meta = trim(($row->author ?? '') . ' · ' . ($row->time ?? ''), ' ·');
            if (!empty($row->source)) {
                $meta .= ' · ' . $row->source;
            }
            if (!empty($row->rejection)) {
                $meta .= ' · ' . $row->rejection;
            }
            $actions = '';
            if (!empty($row->closeUrl)) {
                $actions .= ht::createLink('', $row->closeUrl, tr('Да се затвори ли статусът?'), array('ef_icon' => 'img/16/close-red.png', 'title' => tr('Затваряне на статуса'), 'class' => 'docstatus-close'));
            }
            if (!empty($row->rejectUrl)) {
                $actions .= ht::createLink('', $row->rejectUrl, tr('Да се оттегли ли статусът?'), array('ef_icon' => 'img/16/reject.png', 'title' => tr('Оттегляне на статуса'), 'class' => 'docstatus-reject'));
            }
            $actions = $actions !== '' ? "<span class='docstatus-actions'>{$actions}</span>" : '';
            $text = $row->text ?? '';
            $tpl->append("<div class='docstatus-row docstatus-{$severity}'><span class='docstatus-text'>{$text}</span><span class='docstatus-meta'>{$meta}</span>{$actions}</div>");
        }
        if ($total > self::MAX_ROWS) {
            $more = ht::createLink(tr('Още') . ' (' . ($total - self::MAX_ROWS) . ')', array('docstatus_Notes', 'list', 'containerId' => $containerId, 'state' => 'all'), false, 'class=docstatus-more');
            $tpl->append("<div class='docstatus-more-holder'>{$more}</div>");
        }
        if ($rejectedCount) {
            $history = ht::createLink(tr('Оттеглени статуси') . ' (' . $rejectedCount . ')', array('docstatus_Notes', 'list', 'containerId' => $containerId, 'state' => 'rejected'), false, 'class=docstatus-more');
            $tpl->append("<div class='docstatus-more-holder'>{$history}</div>");
        }
        $tpl->append('</div>');

        return $tpl;
    }


    /**
     * Следата от оттеглянето използва записаните от plg_Modified автор и време
     */
    protected static function getRejectionVerbal($rec)
    {
        return tr('Оттеглен от') . ' ' . crm_Profiles::createLink($rec->modifiedBy ?? null)
            . ' · ' . dt::mysql2verbal($rec->modifiedOn ?? null, 'smartTime');
    }


    /**
     * Източникът на статуса като HTML: класът може да даде връзка (getDocStatusSource()),
     * иначе - връзка към записа, ако потребителят има право, или само заглавието на класа
     *
     * @param stdClass $rec
     *
     * @return string
     */
    public static function getSourceVerbal($rec)
    {
        if (empty($rec->sourceClass)) {

            return '';
        }
        try {
            if (!cls::load($rec->sourceClass, true)) {

                return '';
            }
            $inst = cls::get($rec->sourceClass);
            if (method_exists($inst, 'getDocStatusSource')) {

                return (string) $inst->getDocStatusSource($rec->sourceId, $rec);
            }
            if (!empty($rec->sourceId) && $inst instanceof core_Master && $inst->haveRightFor('single', $rec->sourceId)) {

                return (string) $inst->getLinkToSingle($rec->sourceId);
            }

            return (string) tr($inst->title ?? '');
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {

            return '';
        }
    }


    /**
     * Връзка към документа (хендъл) за заглавия
     *
     * @param int $containerId
     *
     * @return string
     */
    public static function getDocumentLink($containerId)
    {
        try {

            return (string) doc_Containers::getDocument($containerId)->getLink(0);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {

            return '#' . (int) $containerId;
        }
    }


    /**
     * Инвалидира персоналния кеш на документа, в който се рендират редовете
     *
     * @param int $containerId
     */
    protected static function invalidateCache($containerId)
    {
        if (class_exists('doc_DocumentCache')) {
            doc_DocumentCache::cacheInvalidation((int) $containerId);
        }
    }


    /**
     * Добавяне - само към документ, до който потребителят има достъп (общата проверка без
     * запис остава по ролята - core_Manager я прави преди формата); затваряне - авторът или
     * ceo/admin и само на активен статус
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($requiredRoles == 'no_one' || !is_object($rec)) {

            return;
        }
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();

        if ($action == 'add' && (empty($rec->containerId) || !self::canAccessDocument($rec->containerId, $userId))) {
            $requiredRoles = 'no_one';
        } elseif ($action == 'close') {
            if (($rec->state ?? null) !== 'active' || ((int) ($rec->createdBy ?? 0) !== $userId && !core_Users::haveRole('ceo,admin', $userId))) {
                $requiredRoles = 'no_one';
            }
        } elseif ($action == 'reject') {
            if ($userId <= 0 || (int) ($rec->createdBy ?? 0) !== $userId
                || !in_array($rec->state ?? null, array('active', 'closed'), true)
                || !self::canSee($rec, $userId) || !self::canAccessDocument($rec->containerId ?? null, $userId)) {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * Оттегляне на собствен статус със запазване на текста и автора
     */
    public function act_Reject()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id, '*', false));
        $this->requireRightFor('reject', $rec);
        $rec->state = 'rejected';
        $this->save($rec, 'state,modifiedOn,modifiedBy');
        $this->logWrite('Оттегляне на статус', $id);

        return new Redirect(getRetUrl() ?: array($this, 'list', 'containerId' => $rec->containerId ?? null, 'state' => 'all'), '|Статусът е оттеглен');
    }


    /**
     * Затваряне на статус от документа
     */
    public function act_Close()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('close', $rec);
        self::close($id);

        return new Redirect(getRetUrl() ?: array($this, 'list', 'containerId' => $rec->containerId), '|Статусът е затворен');
    }


    /**
     * Формата за нов статус - към конкретен документ. Без документ или без достъп до него
     * правото за добавяне липсва (виж on_AfterGetRequiredRoles()) и core_Manager отказва
     * формата с обичайното съобщение, вместо сървърна грешка
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $rec = $data->form->rec;
        if (empty($rec->containerId) || !self::canAccessDocument($rec->containerId)) {
            $mvc->requireRightFor('add', $rec);
        }
        $data->form->title = 'Нов статус на|* ' . self::getDocumentLink($rec->containerId);
        $data->form->setDefault('severity', 'message');
    }


    /**
     * Проверка на текста от формата
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if ($form->isSubmitted() && !preg_match('/^.{1,' . self::MAX_TEXT_LEN . '}$/us', trim((string) $form->rec->text))) {
            $form->setError('text', 'Текстът трябва да е до|* ' . self::MAX_TEXT_LEN . ' |символа');
        }
    }


    /**
     * След запис от формата - кешът на документа се инвалидира
     */
    public static function on_AfterSave($mvc, &$id, $rec, $saveFields = null)
    {
        if (!empty($rec->containerId)) {
            self::invalidateCache($rec->containerId);
        }
    }


    /**
     * Списъкът: за документ (containerId) - всеки с достъп до него, само видимите му
     * статуси; без документ - справка за ceo/admin
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->listFilter->setFieldType('severity', 'enum(all=Всички,message=Съобщения,warning=Предупреждения,error=Грешки)');
        $data->listFilter->setFieldType('state', 'enum(all=Всички,active=Активни,closed=Затворени,rejected=Оттеглени)');
        $data->listFilter->setDefault('severity', 'all');
        $data->listFilter->setDefault('state', 'active');
        $data->listFilter->setField('severity', 'input,autoFilter');
        $data->listFilter->setField('state', 'input,autoFilter');
        $data->listFilter->showFields = 'severity,state';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->input(null, 'silent');

        $containerId = Request::get('containerId', 'int');
        if ($containerId) {
            expect(self::canAccessDocument($containerId), 'Нямате достъп до документа');
            $data->query->where(array('#containerId = [#1#]', $containerId));
            $data->title = 'Статуси на|* ' . self::getDocumentLink($containerId);
        } else {
            requireRole('ceo,admin');
        }
        if ($cond = self::getVisibilityCondition()) {
            $data->query->where($cond);
        }

        if ($filter = $data->listFilter->rec) {
            if (!empty($filter->severity) && $filter->severity != 'all') {
                $data->query->where(array("#severity = '[#1#]'", $filter->severity));
            }
            if (!empty($filter->state) && $filter->state != 'all') {
                $data->query->where(array("#state = '[#1#]'", $filter->state));
            }
        }

        $data->query->orderBy('createdOn', 'DESC');
        $data->query->orderBy('id', 'DESC');
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (!empty($rec->containerId)) {
            $row->containerId = self::getDocumentLink($rec->containerId);
        }
        $row->source = self::getSourceVerbal($rec);
        $row->ROW_ATTR['class'] = 'docstatus-list-' . ($rec->severity ?? 'message') . (($rec->state ?? null) === 'closed' ? ' state-closed' : '');
        if (($rec->state ?? null) === 'rejected') {
            $row->ROW_ATTR['class'] = 'state-rejected';
            $row->text = '<del>' . ($row->text ?? '') . '</del>';
            $row->state = self::getRejectionVerbal($rec);
        }

        if (isset($fields['-list']) && $mvc->haveRightFor('close', $rec)) {
            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Затваряне', array($mvc, 'close', $rec->id, 'ret_url' => true), 'ef_icon=img/16/close-red.png,title=Затваряне на статуса,warning=Да се затвори ли статусът?');
        }
        if (isset($fields['-list']) && $mvc->haveRightFor('reject', $rec)) {
            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Оттегляне', array($mvc, 'reject', $rec->id ?? null, 'ret_url' => true), 'ef_icon=img/16/reject.png,title=Оттегляне на статуса,warning=Да се оттегли ли статусът?');
        }
    }
}
