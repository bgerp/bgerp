<?php

/** Object-specific briefs, independent of the assistant's instruction memory. */
class ai_Briefs extends core_Manager
{
    const MAX_TEXT = 4000;
    const COLLECTION_KEY = 'ai_brief_collection_enabled';

    public $title = 'Бриф информация';
    public $singleTitle = 'Бриф';
    public $loadList = 'plg_Created,plg_Modified,plg_RowTools2,ai_Wrapper';
    public $canRead = 'aiMaster,admin';
    public $canWrite = 'aiMaster,admin';
    public $canCollect = 'aiMaster,admin';
    public $listFields = 'objectKey,origin,body,sourceSessionId,modifiedOn';

    public function description()
    {
        $this->FLD('objectKey', 'varchar(100)', 'caption=Обект,mandatory,hint=Хендъл на документ или папка (#F123) / file:хендъл / thread:номер / record:Клас:номер');
        $this->FLD('origin', 'enum(manual=Ръчно,profile=Автоматично)', 'caption=Източник,input=none,notNull,value=manual');
        $this->FLD('body', 'text(size=4000,rows=7)', 'caption=Бриф информация');
        $this->FLD('facts', 'blob(serialize,compress)', 'caption=Факти,input=none,column=none');
        $this->FLD('tradeVolume', 'blob(serialize,compress)', 'caption=Обем на бизнеса,input=none,column=none,single=none');
        $this->FLD('sourceSessionId', ai_DialogEngine::getKeyType('session'), 'caption=Сесия,input=none');
        $this->FLD('reviewedOn', 'datetime', 'caption=Проверено,input=none,column=none');
        $this->setDbUnique('objectKey,origin');
        $this->setDbIndex('modifiedOn');
    }

    public static function collectionEnabled()
    {
        // A test copy of the live database carries its switch too
        if (defined('DEV_SERVER') && DEV_SERVER === true) return false;
        // Read afresh in long-lived workers before every paid model call. Absence means off.
        return core_Permanent::get(self::COLLECTION_KEY) === true;
    }

    public static function storageReady()
    {
        static $ready;
        if ($ready === null) {
            $mvc = cls::get(__CLASS__);
            $ready = $mvc->db->tableExists($mvc->dbTableName);
        }
        return $ready;
    }

    protected static function on_AfterRenderListTitle($mvc, &$tpl, $data)
    {
        if (Mode::isReadOnly() || !$mvc->haveRightFor('collect')) return;
        $enabled = self::collectionEnabled();
        $value = $enabled ? 'off' : 'on';
        $form = new ET('<form method="post" action="[#url#]" class="listToolbar"><strong>[#state#]</strong> <input type="hidden" name="setting" value="[#setting#]"><input type="hidden" name="token" value="[#token#]"><button type="submit">[#button#]</button> <small>[#cost#]</small></form>');
        $form->replace(toUrl(array($mvc, 'collection')), 'url');
        $form->replace(tr($enabled ? 'Автоматично събиране: включено' : 'Автоматично събиране: изключено'), 'state');
        $form->replace(tr($enabled ? 'Изключване' : 'Включване'), 'button');
        $form->replace(tr('Проверка на всеки 15 минути. До 10 едновременни проучвания по тарифата на избрания модел.'), 'cost');
        $form->replace($value, 'setting');
        $form->replace(Request::getSessHash(self::COLLECTION_KEY . $value, 32), 'token');
        $tpl->append($form);
    }

    public function act_Collection()
    {
        $this->requireRightFor('collect');
        $value = Request::get('setting');
        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && in_array($value, array('on', 'off'), true)
            && hash_equals(Request::getSessHash(self::COLLECTION_KEY . $value, 32), (string) Request::get('token')));
        if ($value === 'on') {
            $cron = core_Cron::fetch("#systemId = 'Review counterparty profiles'", '*', false);
            expect($cron, 'За регистриране на задачата инициализирайте пакета ai');
            if ($cron->state === 'stopped') {
                $cron->state = 'free';
                expect(core_Cron::save($cron, 'state'));
            }
        }
        expect(core_Permanent::set(self::COLLECTION_KEY, $value === 'on', core_Permanent::FOREVER_VALUE));
        $this->logWrite($value === 'on' ? 'Включено събиране на брифове' : 'Изключено събиране на брифове');
        return new Redirect(array($this, 'list'));
    }

    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($action === 'collect' && !ai_DialogExtras::canCollectBriefs()) $roles = 'no_one';
        if ($rec && !empty($rec->objectKey) && !ai_DialogExtras::resolveObject($rec->objectKey, $userId)) $roles = 'no_one';
        if ($rec && ($rec->origin ?? '') === 'profile' && in_array($action, array('edit', 'delete'), true)) $roles = 'no_one';
    }

    protected static function on_AfterPrepareEditForm($mvc, $data)
    {
        if (!empty($data->form->rec->id)) $data->form->setReadOnly('objectKey');
        $data->form->setField('body', 'mandatory');
    }

    protected static function on_AfterInputEditForm($mvc, $form)
    {
        if (!$form->isSubmitted()) return;
        $rec = $form->rec;
        $target = ai_DialogExtras::resolveObject($rec->objectKey);
        if (!$target) {
            $form->setError('objectKey', 'Невалиден или недостъпен обект');
            return;
        }
        $rec->objectKey = $target['key'];
        $rec->origin = 'manual';
        if (mb_strlen(trim((string) $rec->body)) > self::MAX_TEXT) $form->setError('body', 'Максимум 4000 знака');
        $old = self::fetch(array("#objectKey = '[#1#]' AND #origin = 'manual'", $rec->objectKey));
        if ($old && $old->id != ($rec->id ?? null)) $form->setError('objectKey', 'Вече има ръчен бриф за този обект. Редактирайте го от списъка.');
    }

    protected static function on_AfterPrepareListToolbar($mvc, $data)
    {
        if ($url = ai_DialogExtras::getBriefReviewsUrl()) {
            $data->toolbar->addBtn('Проучвания', $url, 'ef_icon=img/16/clock_history.png');
        }
    }

    /** Ограничава списъка до избраните и достъпни обекти преди броенето и страницирането. */
    protected static function on_AfterPrepareListFilter($mvc, $data)
    {
        $form = $data->listFilter;
        $form->FNC('handle', 'varchar(100)', 'caption=Хендъл,input,silent');
        $form->FNC('kind', 'enum(,folder=Папки,doc=Документи,file=Файлове,thread=Нишки,record=Други записи)', 'caption=Вид обект,input,silent');
        $form->view = 'horizontal';
        $form->showFields = 'kind,handle';
        $form->input('kind,handle', 'silent');
        $form->toolbar->addSbBtn('Филтрирай', 'default', 'ef_icon=img/16/funnel.png');
        if ($kind = $form->rec->kind ?? null) {
            $prefix = $kind === 'folder' ? '#F' : $kind . ':';
            $data->query->where(array("#objectKey LIKE '[#1#]%'", $prefix));
        }
        if ($handle = trim($form->rec->handle ?? '')) {
            $target = ai_DialogExtras::resolveObject($handle);
            if ($target) {
                $data->query->where(array("#objectKey = '[#1#]'", $target['key']));
            } else {
                $data->query->where('1 = 2');
            }
        } else {
            self::restrictListByObjectAccess($data->query);
        }
        $data->query->orderBy('modifiedOn', 'DESC');
        $data->query->orderBy('id', 'DESC');
    }

    /** Проверява обекта веднъж за ръчния и автоматичния му бриф, без да зарежда съдържанието им. */
    protected static function restrictListByObjectAccess($query)
    {
        $candidates = clone $query;
        $candidates->show('id,objectKey');
        $userId = core_Users::getCurrent();
        $access = $ids = array();
        while ($rec = $candidates->fetch()) {
            $key = $rec->objectKey;
            if (!isset($access[$key])) {
                $access[$key] = (bool) ai_DialogExtras::resolveObject($key, $userId);
            }
            if ($access[$key]) {
                $ids[] = (int) $rec->id;
            }
        }
        if ($ids) {
            $query->in('id', $ids);
        } else {
            $query->where('1 = 2');
        }
    }

    protected static function on_AfterPrepareListRecs($mvc, $data)
    {
        foreach ($data->recs as $id => $rec) {
            if (!ai_DialogExtras::resolveObject($rec->objectKey)) unset($data->recs[$id]);
        }
    }

    protected static function on_AfterRecToVerbal($mvc, $row, $rec)
    {
        if ($rec->origin === 'profile') $row->body = self::renderNotes(self::notesFor($rec));
        $url = ai_DialogEngine::getSessionUrl($rec->sourceSessionId ?? null);
        $row->sourceSessionId = $url ? ht::createLink('№' . $rec->sourceSessionId, $url) : '';
        $key = $rec->objectKey;
        if ($key[0] === '#') $row->objectKey = doc_Folders::getLink((int) substr($key, 2));
        elseif (strpos($key, 'doc:') === 0) $row->objectKey = doc_Containers::getDocument((int) substr($key, 4))->getLink(0);
        elseif (strpos($key, 'file:') === 0) $row->objectKey = fileman_Files::getLinkToSingle(substr($key, 5));
        elseif (strpos($key, 'thread:') === 0) $row->objectKey = doc_Threads::getLinkForObject((int) substr($key, 7));
    }

    /** Брифовете на обектите като бележки (виж aida_utility_ObjectNotes::collect()) */
    public static function getNotes($targets, $skillKeys = array(), $includeLegacyVolume = false)
    {
        $notes = array();
        if (!self::storageReady()) return $notes;
        $query = self::getQuery();
        $query->in('objectKey', array_column($targets, 'key'));
        while ($brief = $query->fetch()) {
            foreach (self::notesFor($brief, $includeLegacyVolume) as $note) $notes[$brief->objectKey][] = $note;
        }

        return $notes;
    }

    /** The caller has already checked access to the target. Check evidence separately. */
    public static function notesFor($rec, $includeLegacyVolume = true)
    {
        if ($rec->origin === 'manual') return array(array('text' => $rec->body));
        $notes = array();
        foreach (self::visibleFacts($rec->facts, (int) substr($rec->objectKey, 2)) as $fact) {
            $notes[] = $fact + array('reviewed' => substr($rec->reviewedOn, 0, 10));
        }
        $volume = $rec->tradeVolume ?? null;
        if ($volume === null && $includeLegacyVolume && !empty($rec->reviewedOn)) {
            // Older briefs have no snapshot. An explicit read can reconstruct the period locally.
            $volume = ai_utility_CounterpartyVolume::snapshot((int) substr($rec->objectKey, 2), $rec->reviewedOn);
        }
        return array_merge(ai_utility_CounterpartyVolume::notes($volume, $notes), $notes);
    }

    /** Recheck document membership, state and visibility for every reader, including the card UI. */
    public static function visibleFacts($facts, $folderId)
    {
        $visible = array();
        foreach ((array) $facts as $fact) {
            if ($fact['section'] === 'Issues' && !self::isRecentIssue($fact)) continue;
            foreach ($fact['sources'] as $source) {
                if ($source[0] !== '#') continue;
                $doc = doc_Containers::getDocumentByHandle($source);
                if (!$doc || (int) $doc->fetchField('folderId') !== (int) $folderId || $doc->fetchField('state') === 'rejected' || !$doc->haveRightFor('single')) continue 2;
            }
            $visible[] = $fact;
        }
        return $visible;
    }


    public static function isRecentIssue($fact)
    {
        $date = $fact['eventDate'] ?? null;
        if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m) || !checkdate($m[2], $m[3], $m[1])) return false;
        $now = dt::now();
        return $date >= dt::addMonths(-24, $now, false) && $date <= substr($now, 0, 10);
    }


    public static function renderNotes($notes)
    {
        $items = array();
        foreach ($notes as $note) {
            $line = isset($note['section']) ? $note['section'] . ' — ' . $note['text'] : $note['text'];
            $html = nl2br(type_Varchar::escape($line));
            if (isset($note['sources'])) {
                $sources = array();
                foreach ($note['sources'] as $source) {
                    $sources[] = $source[0] === '#' ? doc_Containers::getDocumentByHandle($source)->getLink(0)
                        : ht::createLink(type_Varchar::escape($source), $source, null, array('target' => '_blank', 'rel' => 'noopener'));
                }
                $html .= ' <small>(' . implode(', ', $sources) . ', ' . type_Varchar::escape($note['reviewed']) . ')</small>';
            }
            $items[] = '<li>' . $html . '</li>';
        }
        return $items ? '<ul>' . implode('', $items) . '</ul>' : '';
    }

    public static function saveProfile($folderId, $facts, $sessionId, $reviewedOn, $volume = null)
    {
        $key = '#F' . (int) $folderId;
        $hasTrade = false;
        foreach ($volume['sides'] ?? array() as $side) {
            if ($side['orders'] || $side['hasInvoices']) $hasTrade = true;
        }
        if (!$facts && !$hasTrade) {
            self::delete(array("#objectKey = '[#1#]' AND #origin = 'profile'", $key));
            return;
        }
        $rec = (object) array('objectKey' => $key, 'origin' => 'profile', 'facts' => $facts,
            'reviewedOn' => $reviewedOn, 'sourceSessionId' => $sessionId, 'tradeVolume' => $volume);
        expect(self::save($rec, null, 'UPDATE') !== false);
    }
}
