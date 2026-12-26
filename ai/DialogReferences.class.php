<?php


/**
 * Връзки между диалозите с Аида и обектите в системата - документи (containerId) и папки
 * (folderId). Отделен модел вместо поле в диалога, за да може бързо да се намират разговорите,
 * свързани с даден документ или папка (обратното търсене за редовете над документа).
 *
 * Видът на връзката казва защо разговорът е свързан с обекта: споменат от потребителя (в
 * контекста или във въпроса), източник (прочетен с инструмент), създаден или променен от Аида;
 * "подпомогнат" са старите записи от документните форми (виж ai_Setup::dialogKinds2638()).
 * Под документа (редовете на docstatus) разговорът се показва само по връзките от
 * getDocStatusKinds() - цитиран от потребителя, създаден или променен от Аида; прочетените
 * документи остават вътрешна следа (за пренасяне в нов разговор), не и ред под документа.
 *
 * @category  bgerp
 * @package   ai
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_DialogReferences extends core_Manager
{
    public static function haveRightFor($action, $rec = null, $userId = null)
    {
        $record = is_object($rec) ? $rec : ($rec ? self::fetch($rec, '*', false) : null);
        $dialog = !empty($record->dialogId) ? ai_Dialogs::fetch($record->dialogId, '*', false) : null;
        if ($dialog && !ai_Dialogs::canAccessCeoDialog($dialog, $userId)) return false;

        return parent::haveRightFor($action, $rec, $userId);
    }

    public static function requireRightFor($action, $rec = null, $userId = null, $retUrl = null)
    {
        if (!static::haveRightFor($action, $rec, $userId) && parent::haveRightFor($action, $rec, $userId)) error('403 Недостъпен ресурс');

        return parent::requireRightFor($action, $rec, $userId, $retUrl);
    }



    /**
     * Заглавие на мениджъра
     */
    public $title = 'Връзки на диалози';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Връзка';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, ai_Wrapper, plg_Sorting';


    /**
     * Кой може да разглежда списъка - само връзките на видимите диалози
     * (виж on_AfterPrepareListFilter())
     */
    public $canList = 'debug';


    /**
     * Връзките се създават само от кода
     */
    public $canAdd = 'no_one';


    /**
     * Връзките не се редактират
     */
    public $canEdit = 'no_one';


    /**
     * Връзките не се трият ръчно
     */
    public $canDelete = 'no_one';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'dialogId, turnId, containerId, folderId, kind, createdOn';


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('dialogId', 'key(mvc=ai_Dialogs)', 'caption=Диалог, mandatory, input=none, silent');
        $this->FLD('turnId', 'key(mvc=ai_DialogTurns, allowEmpty)', 'caption=Ход, input=none');
        $this->FLD('containerId', 'key(mvc=doc_Containers, allowEmpty)', 'caption=Документ, input=none');
        $this->FLD('folderId', 'key(mvc=doc_Folders, select=title, allowEmpty)', 'caption=Папка, input=none');
        $this->FLD('kind', 'enum(mentioned=Споменат, source=Източник, created=Създаден, modified=Променен, assisted=Подпомогнат)', 'caption=Вид на връзката, notNull, input=none');
        $this->FLD('readVersion', 'varchar(64)', 'caption=Версия при прочит,input=none,column=none');
        $this->FLD('readOn', 'datetime', 'caption=Прочетен на,input=none,column=none');
        $this->FLD('notifiedVersion', 'varchar(64)', 'caption=Версия при предупреждение,input=none,column=none');

        $this->setDbIndex('dialogId');
        $this->setDbIndex('containerId');
        $this->setDbIndex('folderId');
    }


    /**
     * Видовете връзки
     *
     * @return array
     */
    public static function getKinds()
    {
        return array('mentioned', 'source', 'created', 'modified', 'assisted');
    }


    /**
     * Видовете връзки, по които разговорът се показва под документа (виж ai_plg_DocStatusRows):
     * документ, цитиран от потребителя като контекст, и създаден или променен от Аида. Само
     * прочетен от нея документ (source) не поставя разговора под него
     *
     * @return array
     */
    public static function getDocStatusKinds()
    {
        return array('mentioned', 'created', 'modified', 'assisted');
    }


    /**
     * Регистрира връзка между диалог и документ (containerId) или папка (folderId). Повторна
     * връзка от същия вид към същия обект не се дублира - връща съществуващия запис. Връзките
     * към създадени обекти се записват в момента на успешното действие, не след края на хода,
     * за да останат налични и при последваща грешка.
     *
     * @param int         $dialogId
     * @param string      $kind         Виж getKinds()
     * @param int|null    $containerId  Документ
     * @param int|null    $folderId     Папка
     * @param int|null    $turnId       Ходът, в който е възникнала връзката
     *
     * @return int  id на записа
     */
    public static function add($dialogId, $kind, $containerId = null, $folderId = null, $turnId = null)
    {
        $dialogId = (int) $dialogId;
        $containerId = ((int) $containerId) ?: null;
        $folderId = ((int) $folderId) ?: null;
        $turnId = ((int) $turnId) ?: null;

        expect($dialogId > 0, 'Липсва диалог');
        expect(in_array($kind, self::getKinds(), true), 'Непознат вид връзка', $kind);
        expect($containerId || $folderId, 'Липсва документ или папка');

        $cond = array("#dialogId = [#1#] AND #kind = '[#2#]'", $dialogId, $kind);
        $cond[0] .= $containerId ? " AND #containerId = {$containerId}" : ' AND #containerId IS NULL';
        $cond[0] .= $folderId ? " AND #folderId = {$folderId}" : ' AND #folderId IS NULL';
        $existing = self::fetch($cond, '*', false);
        if ($existing) {

            return $existing->id;
        }

        $rec = (object) array('dialogId' => $dialogId, 'kind' => $kind, 'containerId' => $containerId,
            'folderId' => $folderId, 'turnId' => $turnId);
        self::save($rec);

        // Редовете над документа се рендират в персоналния му кеш (виж ai_plg_DocStatusRows)
        if ($containerId && in_array($kind, self::getDocStatusKinds(), true) && class_exists('doc_DocumentCache')) {
            doc_DocumentCache::cacheInvalidation($containerId);
        }

        return $rec->id;
    }


    /** Version of the persisted document record and its container, bypassing MVC record caches. */
    public static function documentVersion($doc, $masterRec = null)
    {
        return aida_utility_DocumentReader::getVersion($doc, $masterRec);
    }


    /** Record only content that was actually returned to the agent. */
    public static function observeRead($sessionId, $doc, $version = null)
    {
        if (!$sessionId) return;
        self::observeContainer($sessionId, (int) $doc->fetchField('containerId'), $version ?: self::documentVersion($doc));
    }


    /** Същото, когато контейнерът и прочетената версия вече са известни */
    public static function observeContainer($sessionId, $containerId, $version)
    {
        if (!$sessionId || !$containerId || !($dialog = ai_Dialogs::getDialogOfSession($sessionId))) return;
        $turn = ai_DialogTurns::getActiveTurn($dialog->id);
        $id = self::add($dialog->id, 'source', $containerId, null, $turn->id ?? null);
        self::save((object) array('id' => $id, 'readOn' => dt::now()), 'readOn');
        self::storeVersion($dialog->id, $containerId, $version, $id);
    }


    /** Последната версия, която агентът познава - еднаква във всички връзки, които я пазят, и в посочената */
    protected static function storeVersion($dialogId, $containerId, $version, $linkId)
    {
        $query = self::getQuery();
        $query->where(array("#dialogId = [#1#] AND #containerId = [#2#]", (int) $dialogId, (int) $containerId));
        while ($rec = $query->fetch()) {
            if ($rec->id != $linkId && !isset($rec->readVersion)) continue;
            self::save((object) array('id' => $rec->id, 'readVersion' => $version, 'notifiedVersion' => null), 'readVersion,notifiedVersion');
        }
    }


    /**
     * Какво е направила Аида с документа - в разговор или в задача по разписание. В чат авторът е
     * потребителят, затова без това нейните документи изглеждат като въведени от колегата.
     *
     * @param int|null $containerId
     *
     * @return array  'created' и/или 'modified'
     */
    public static function getAidaKinds($containerId)
    {
        $containerId = (int) $containerId;
        if (!$containerId) return array();
        $kinds = array();
        $query = self::getQuery();
        $query->where(array("#containerId = [#1#]", $containerId));
        $query->in('kind', array('created', 'modified'));
        $query->show('kind');
        while ($rec = $query->fetch()) {
            $kinds[$rec->kind] = true;
        }
        if ($class = ai_DialogExtras::getTaskReferencesClass()) {
            $query = $class::getQuery();
            $query->where(array("#containerId = [#1#]", $containerId));
            $query->show('kind');
            while ($rec = $query->fetch()) {
                $kinds[$rec->kind] = true;
            }
        }

        return array_values(array_filter(array('created', 'modified'), function ($kind) use ($kinds) {
            return isset($kinds[$kind]);
        }));
    }


    /**
     * Ограничава заявка до документите, създадени или променени през Аида (разговори и задачи по разписание)
     *
     * @param core_Query $query
     * @param string     $field  полето на заявката с containerId (#id за doc_Containers)
     * @param string     $kind   created, modified или any
     */
    public static function restrictToAida($query, $field, $kind)
    {
        $kinds = ($kind === 'any') ? array('created', 'modified') : array_intersect(array('created', 'modified'), array($kind));
        $in = "'" . implode("','", $kinds) . "'";
        $selects = array();
        foreach (array('ai_DialogReferences', ai_DialogExtras::getTaskReferencesClass()) as $class) {
            if (!$class || !cls::load($class, true)) continue;
            $table = cls::get($class)->dbTableName ?? '';
            if ($table === '') continue;
            $selects[] = 'SELECT `' . str::phpToMysqlName('containerId') . "` FROM `{$table}` WHERE `" . str::phpToMysqlName('kind') . "` IN ({$in})";
        }
        // UNION направо в IN се изпълнява като DEPENDENT SUBQUERY за всеки ред (1.2 млрд. реда и 17 мин. на bags),
        // а като производна таблица се материализира веднъж
        $query->where($selects ? "#{$field} IN (SELECT `" . str::phpToMysqlName('containerId') . '` FROM (' . implode(' UNION ', $selects) . ') AS `aida_refs`)' : '1 = 0');
    }


    /** Документите, записани от инструмента в този процес: containerId => [dialogId, linkId] */
    protected static $ownWrites = array();


    /** Собственият запис на агента не е промяна „междувременно“: от него нататък се следи и непрочетен документ */
    protected static function acknowledgeOwnWrite($dialogId, $containerId, $linkId)
    {
        self::storeVersion($dialogId, $containerId, self::documentVersion(doc_Containers::getDocument($containerId)), $linkId);
        self::$ownWrites[$containerId] = array($dialogId, $linkId);
    }


    /** След shutdown на процеса на инструмента: bgERP довършва там документа (напр. сумите на сделка) */
    public static function acknowledgeDeferredWrites()
    {
        $writes = self::$ownWrites;
        self::$ownWrites = array();
        foreach ($writes as $containerId => $write) {
            try {
                self::acknowledgeOwnWrite($write[0], $containerId, $write[1]);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
            }
        }
        self::$ownWrites = array();
    }


    /** Сегашното състояние за предупреждението: хендъл (state=closed, активиран от Milen на ...) */
    protected static function describeState($doc)
    {
        $rec = $doc->getInstance()->fetch($doc->that, '*', false);
        $parts = array();
        if (!empty($rec->state)) $parts[] = 'state=' . $rec->state;
        $userId = (int) ($rec->activatedBy ?? 0);
        if (!empty($rec->activatedOn) && $userId > 0 && ($nick = core_Users::fetchField($userId, 'nick'))) {
            $parts[] = "активиран от {$nick} на {$rec->activatedOn}";
        }

        return '#' . $doc->getHandle() . ($parts ? ' (' . implode(', ', $parts) . ')' : '');
    }


    /**
     * Прочетените от Аида документи, променени след това; само достъпните за текущия потребител
     *
     * @param int  $dialogId
     * @param int  $limit
     * @param bool $includeNotified  И тези, за които вече е предупредена
     *
     * @return array  handles; states - хендълите със сегашното състояние; more - колко още има;
     *                versions - за acknowledgeChangeNotice()
     */
    public static function getChangedReads($dialogId, $limit = 20, $includeNotified = false)
    {
        $query = self::getQuery();
        $query->where(array("#dialogId = [#1#] AND #readVersion IS NOT NULL", (int) $dialogId));
        $query->orderBy('id', 'DESC');
        $handles = $states = $seen = array();
        $noticeVersions = array();
        $remaining = 0;
        while ($rec = $query->fetch()) {
            // Създаденият и после прочетен документ има няколко връзки с една и съща версия
            if (isset($seen[$rec->containerId])) continue;
            $seen[$rec->containerId] = true;
            try {
                $doc = doc_Containers::getDocument($rec->containerId);
                if (!$doc || !$doc->haveRightFor('single')) continue;
                $version = self::documentVersion($doc);
                if (($rec->readVersion ?? null) !== $version && ($includeNotified || ($rec->notifiedVersion ?? null) !== $version)) {
                    if (count($handles) < $limit) {
                        $states[] = self::describeState($doc);
                        $handles[] = '#' . $doc->getHandle();
                        $noticeVersions[(int) $rec->id] = $version;
                    } else {
                        $remaining++;
                    }
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // A deleted or newly inaccessible document must not leak through the notice.
            }
        }

        return array('handles' => $handles, 'states' => $states, 'more' => $remaining, 'versions' => $noticeVersions);
    }


    /** A notice is delivered only after its prompt is saved; it does not count as a document read. */
    public static function acknowledgeChangeNotice($versions)
    {
        foreach ($versions as $id => $version) {
            self::save((object) array('id' => (int) $id, 'notifiedVersion' => $version), 'notifiedVersion');
        }
    }


    /**
     * Записва връзките на разговора - и на подагентите му - с документите, които Аида е прочела, създала или
     * променила, в момента на действието (не след края на хода). Никога не го прекъсва.
     *
     * @param int    $sessionId
     * @param string $kind     created, modified или source
     * @param array  $handles
     * @param bool   $isWrite  Доказан запис: оттук нататък следим промените на документа
     * @param array  $args     Аргументите на действието - за задачите по разписание
     * @param array  $related  Хендъли, които важат само за разговор
     *
     * @return array  id-та на връзките
     */
    public static function collect($sessionId, $kind, $handles, $isWrite = false, $args = array(), $related = array())
    {
        $ids = array();
        try {
            $dialog = ai_Dialogs::getDialogOfSession($sessionId);
            if (!$dialog) {
                // Изпълнение по разписание: документът показва задачата (виж ai_ScheduledTaskReferences)
                if (ai_DialogExtras::getTaskReferencesClass()) {
                    $ids = ai_TaskEngine::collectReferences($sessionId, $kind, $handles, $args);
                }

                return $ids;
            }
            $turn = ai_DialogTurns::getActiveTurn($dialog->id);
            foreach (array_unique(array_merge($handles, $related)) as $handle) {
                if ($containerId = self::resolveHandle($handle)) {
                    $ids[] = $linkId = self::add($dialog->id, $kind, $containerId, null, $turn->id ?? null);
                    if ($isWrite) self::acknowledgeOwnWrite($dialog->id, $containerId, $linkId);
                }
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
        }

        return $ids;
    }


    /**
     * containerId по хендъл на документ, ако документът съществува и е достъпен за текущия
     * потребител
     *
     * @param string $handle
     *
     * @return int|null
     */
    public static function resolveHandle($handle)
    {
        $handle = trim((string) $handle);
        if ($handle === '' || !class_exists('doc_Containers')) {

            return null;
        }
        try {
            $doc = doc_Containers::getDocumentByHandle($handle);
            if (!$doc || !$doc->haveRightFor('single')) {

                return null;
            }

            return ((int) $doc->fetchField('containerId')) ?: null;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {

            return null;
        }
    }


    /**
     * Връзки „споменат“ за цитираните във въпрос на потребителя документи, достъпни за текущия
     * потребител. Отговорът на Аида не се обхожда - изброените в него документи не са връзки
     *
     * @param int    $dialogId
     * @param int    $turnId
     * @param string $text
     *
     * @return array  id-та на връзките
     */
    public static function collectFromText($dialogId, $turnId, $text)
    {
        $ids = array();
        if (trim((string) $text) === '' || !class_exists('doc_RichTextPlg')) {

            return $ids;
        }
        try {
            foreach (doc_RichTextPlg::getAttachedDocs((string) $text) as $doc) {
                $containerId = (int) ($doc['rec']->containerId ?? 0);
                if ($containerId) {
                    $ids[] = self::add($dialogId, 'mentioned', $containerId, null, $turnId);
                }
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
        }

        return $ids;
    }


    /**
     * Разговорите, свързани с документ (или папка), които потребителят вижда, с видовете на
     * връзките им; старите записи от документните форми - само собствените. По последна
     * активност.
     *
     * @param int|null   $containerId
     * @param int|null   $folderId
     * @param int|null   $userId
     * @param array|null $onlyKinds  Само разговорите с връзка от тези видове (null - всички)
     *
     * @return array  dialogId => (object) ['dialog' => запис, 'kinds' => видове]
     */
    public static function getDialogsFor($containerId = null, $folderId = null, $userId = null, $onlyKinds = null)
    {
        $res = array();
        if (!$containerId && !$folderId) {

            return $res;
        }
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();

        $kinds = array();
        $query = self::getQuery();
        if ($containerId) {
            $query->where(array('#containerId = [#1#]', (int) $containerId));
        } else {
            $query->where(array('#folderId = [#1#]', (int) $folderId));
        }
        if (is_array($onlyKinds)) {
            $query->in('kind', $onlyKinds);
        }
        while ($rec = $query->fetch()) {
            $kinds[$rec->dialogId][$rec->kind] = true;
        }
        if (!$kinds) {

            return $res;
        }

        $dQuery = ai_Dialogs::getQuery();
        $dQuery->in('id', array_keys($kinds));
        ai_Dialogs::restrictToVisible($dQuery, $userId);
        $dQuery->orderBy('lastActivityOn', 'DESC');
        while ($dialog = $dQuery->fetch()) {
            if (($dialog->kind ?? null) !== 'chat' && (int) ($dialog->createdBy ?? 0) !== $userId) {
                continue;
            }
            $res[$dialog->id] = (object) array('dialog' => $dialog, 'kinds' => array_keys($kinds[$dialog->id]));
        }

        return $res;
    }


    /** Има ли поне един разговор в обичайния списък за папката и текущия потребител. */
    public static function hasVisibleDialogsInFolder($folderId)
    {
        return self::hasVisibleDialogs($folderId);
    }


    public static function hasVisibleDialogsInThread($threadId)
    {
        return self::hasVisibleDialogs(null, $threadId);
    }


    /** Общата проверка за двата бутона запазва ограниченията на списъка. */
    protected static function hasVisibleDialogs($folderId = null, $threadId = null)
    {
        if (!(int) $folderId && !(int) $threadId) return false;

        $query = ai_Dialogs::getQuery();
        $query->where("#kind = 'chat'");
        $query->where("#state != 'rejected' OR #state IS NULL");
        ai_Dialogs::restrictToVisible($query);
        self::filterDialogsQuery($query, $folderId, $threadId);
        $query->show('id');
        $query->limit(1);

        return (bool) $query->fetch();
    }


    /**
     * Филтрира по записаните връзки, без да променя видимостта на самите разговори.
     */
    public static function filterDialogsQuery($query, $folderId = null, $threadId = null)
    {
        $threadId = (int) $threadId;
        if ($threadId) {
            $threadDialogs = ai_Dialogs::getQuery();
            $threadDialogs->show('id');
            $threadDialogs->EXT('referenceContainerId', 'ai_DialogReferences', 'externalName=containerId,remoteKey=dialogId');
            $threadDialogs->EXT('documentThreadId', 'doc_Containers', 'externalName=threadId,externalKey=referenceContainerId');
            $threadDialogs->where(array('#documentThreadId = [#1#]', $threadId));
            $query->where('#id IN (' . $threadDialogs->buildQuery() . ')');
        }
        $folderId = (int) $folderId;
        if (!$folderId) {
            return;
        }

        $dialogs = ai_Dialogs::getQuery();
        $dialogs->show('id');

        // Отделна заявка, за да се използват индексите и за двата вида връзки.
        $folderDialogs = clone $dialogs;
        $folderDialogs->EXT('referenceFolderId', 'ai_DialogReferences', 'externalName=folderId,remoteKey=dialogId');
        $folderDialogs->where(array('#referenceFolderId = [#1#]', $folderId));

        $documentDialogs = clone $dialogs;
        $documentDialogs->EXT('referenceContainerId', 'ai_DialogReferences', 'externalName=containerId,remoteKey=dialogId');
        $documentDialogs->EXT('documentFolderId', 'doc_Containers', 'externalName=folderId,externalKey=referenceContainerId');
        $documentDialogs->where(array('#documentFolderId = [#1#]', $folderId));

        // IN не дублира разговора при няколко връзки към една папка.
        $query->where('#id IN (' . $folderDialogs->buildQuery() . ') OR #id IN (' . $documentDialogs->buildQuery() . ')');
    }


    /**
     * Проверен списък на документите и папките на разговора за модела - хендъл и вид на
     * връзката (създаден, променен, източник, споменат), за пренасяне в нов разговор,
     * за да не се разчита на паметта на модела за идентификаторите. Само
     * достъпните за текущия потребител; '' без връзки
     *
     * @param int $dialogId
     * @param int $limit
     *
     * @return string
     */
    public static function describeForDialog($dialogId, $limit = 60)
    {
        $lines = array();
        $query = self::getQuery();
        $query->where(array('#dialogId = [#1#]', (int) $dialogId));
        $query->orderBy('id', 'ASC');
        while ($rec = $query->fetch()) {
            if (count($lines) >= $limit) {
                break;
            }
            try {
                if (!empty($rec->containerId)) {
                    $doc = doc_Containers::getDocument((int) $rec->containerId);
                    if ($doc->haveRightFor('single')) {
                        $lines['c' . $rec->containerId] = '#' . ltrim((string) $doc->getHandle(), '#') . ' (' . $rec->kind . ')';
                    }
                } elseif (!empty($rec->folderId) && doc_Folders::haveRightFor('single', (int) $rec->folderId)) {
                    $lines['f' . $rec->folderId] = '#F' . (int) $rec->folderId . ' "' . trim(strip_tags((string) cls::get('doc_Folders')->getVerbal($rec->folderId, 'title'))) . '" (folder, ' . $rec->kind . ')';
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Липсващ или недостъпен обект - не влиза в списъка
            }
        }

        return implode("\n", $lines);
    }


    /**
     * Инвалидира кеша на документите, свързани с разговора - темата, споделянето и активността
     * му се показват в редовете над тях (виж ai_plg_DocStatusRows)
     *
     * @param int $dialogId
     */
    public static function invalidateDialogDocuments($dialogId)
    {
        if (!class_exists('doc_DocumentCache')) {

            return;
        }
        $seen = array();
        $query = self::getQuery();
        $query->where(array('#dialogId = [#1#]', (int) $dialogId));
        $query->in('kind', self::getDocStatusKinds());
        while ($rec = $query->fetch()) {
            if (!empty($rec->containerId) && empty($seen[$rec->containerId])) {
                $seen[$rec->containerId] = true;
                doc_DocumentCache::cacheInvalidation($rec->containerId);
            }
        }
    }


    /**
     * containerId на документ по клас и id (за старите записи с classId/objectId в
     * ai_Dialogs); null, ако класът не е документ или записът липсва
     *
     * @param int|string $classId
     * @param int        $objectId
     *
     * @return int|null
     */
    public static function resolveContainerId($classId, $objectId)
    {
        if (empty($classId) || empty($objectId) || !cls::load($classId, true)) {

            return null;
        }
        $inst = cls::get($classId);
        if (!($inst instanceof core_Master) || !isset($inst->fields['containerId'])) {

            return null;
        }

        return ((int) $inst->fetchField($objectId, 'containerId')) ?: null;
    }


    /**
     * Списъкът вижда само връзките на видимите за потребителя диалози
     * (виж ai_Dialogs::getVisibilityCondition())
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->query->EXT('dialogKind', 'ai_Dialogs', 'externalName=kind,externalKey=dialogId');
        $data->query->EXT('dialogOwner', 'ai_Dialogs', 'externalName=createdBy,externalKey=dialogId');
        $data->query->EXT('dialogSharedUsers', 'ai_Dialogs', 'externalName=sharedUsers,externalKey=dialogId');
        ai_Dialogs::restrictToVisible($data->query, null, array('id' => 'dialogId', 'kind' => 'dialogKind', 'createdBy' => 'dialogOwner', 'sharedUsers' => 'dialogSharedUsers'));
        $data->query->orderBy('id', 'DESC');
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (!empty($rec->dialogId) && ai_Dialogs::haveRightFor('single', $rec->dialogId)) {
            $row->dialogId = ht::createLink('#' . $rec->dialogId, array('ai_Dialogs', 'single', $rec->dialogId));
        }
    }
}
