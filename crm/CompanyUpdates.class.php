<?php


/**
 * Reviewable changes to an existing counterparty, shared by checkout and mail.
 */
class crm_CompanyUpdates extends core_Manager
{
    public $title = 'Промени на фирмени данни';
    public $loadList = 'plg_Created,crm_Wrapper';
    public $cacheRightsDuration = 0;
    public $canRead = 'no_one';
    public $canWrite = 'no_one';
    public $canPropose = 'partner';
    public $canReview = 'powerUser';
    public $canRequests = 'powerUser';
    public $canAdmin = 'no_one';


    public function description()
    {
        $this->FLD('companyId', 'key(mvc=crm_Companies)', 'mandatory');
        $this->FLD('source', 'enum(shop=Магазин,mail=Имейл,registry=Публичен регистър)');
        $this->FLD('sourceKey', 'varchar(64)', 'mandatory');
        $this->FLD('mailId', 'key(mvc=email_Incomings)');
        $this->FLD('contactMatched', 'enum(yes=Да,no=Не)', 'oldFieldName=senderVerified');
        $this->FLD('beforeData', 'blob(serialize)');
        $this->FLD('proposal', 'blob(serialize)');
        $this->FLD('note', 'text');
        $this->FLD('effectiveOn', 'date');
        $this->FLD('state', 'enum(pending=За преглед,applying=Записва се,applied=Прието,declined=Отказано)', 'notNull,value=pending');
        $this->FLD('replyId', 'key(mvc=email_Outgoings)');
        $this->FLD('replyState', 'enum(prepared=Чернова,sending=Изпращане,sent=Изпратено,uncertain=За проверка)');
        $this->FLD('notifiedOn', 'datetime');
        $this->FLD('decidedBy', 'key(mvc=core_Users)');
        $this->setDbUnique('sourceKey');
        $this->setDbIndex('companyId,state');
    }


    public static function available()
    {
        $me = cls::get(__CLASS__);
        static $ready;
        if (!isset($ready)) $ready = $me->db->tableExists($me->dbTableName);
        return $ready;
    }


    protected static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if (!$rec || !in_array($action, array('propose', 'review', 'requests'))) return;
        $company = crm_Companies::fetch($rec->companyId);
        if (!crm_CompanyRegistry::eligible($company)) {
            $res = 'no_one';
        } elseif ($action == 'propose') {
            $id = (int) ($userId ?: core_Users::getCurrent());
            if (!$id || !core_Packs::isInstalled('colab') || !colab_FolderToPartners::fetchField(array('#folderId = [#1#] AND #contractorId = [#2#]', $company->folderId, $id))
                || doc_Folders::fetchField($company->folderId, 'state') == 'rejected') $res = 'no_one';
        } elseif (!crm_Companies::haveRightFor('edit', $company, $userId) || !doc_Folders::haveRightToObject(doc_Folders::fetch($company->folderId), $userId)) {
            $res = 'no_one';
        }
    }


    private static function keyFor($source, $company, $changes, $note = '', $date = null)
    {
        return hash('sha256', serialize(array($source, $company->id, crm_CompanyRegistry::snapshot($company), $changes, $note, $date)));
    }


    /** Persist the evidence before updating CRM. A retry returns the same request. */
    private static function record($source, $company, $values, $date = null, $note = '', $mailId = null, $contactMatched = false)
    {
        $key = $mailId ? 'mail-' . (int) $mailId : self::keyFor($source, $company, $values, $note, $date);
        $condition = array("#sourceKey = '[#1#]'", $key);
        if ($rec = self::fetch($condition, '*', false)) return $rec;
        $rec = (object) array('companyId' => $company->id, 'source' => $source, 'sourceKey' => $key,
            'beforeData' => crm_CompanyRegistry::snapshot($company), 'proposal' => $values, 'effectiveOn' => $date,
            'note' => $note, 'mailId' => $mailId, 'contactMatched' => $contactMatched ? 'yes' : 'no', 'state' => 'pending');
        self::save($rec, null, 'IGNORE');
        return self::fetch($condition, '*', false);
    }


    private static function notifyReviewer($rec, $company)
    {
        if ($rec->state == 'pending' && empty($rec->notifiedOn) && $company->inCharge > 0 && self::haveRightFor('review', $rec, $company->inCharge)) {
            $url = array(__CLASS__, 'review', $rec->id);
            bgerp_Notifications::add('|Предложена промяна на фирмени данни|*: ' . $company->name, $url, $company->inCharge, 'normal', null, true);
            $rec->notifiedOn = dt::now();
            self::save($rec, 'notifiedOn');
        }
    }


    /** Apply only approved fields, using the native company versioning hooks. */
    private static function apply($rec, $reviewed = false)
    {
        $lock = 'companyUpdate' . $rec->companyId;
        if (!core_Locks::obtain($lock, 45, 3, 3)) return 'busy';
        try {
            $rec = self::fetch($rec->id, '*', false);
            if (!in_array($rec->state, array('pending', 'applying'))) return $rec->state;
            $company = crm_Companies::fetch($rec->companyId, '*', false);
            if (!crm_CompanyRegistry::eligible($company)) return 'conflict';
            $before = $rec->beforeData;
            $values = $rec->proposal;
            $current = crm_CompanyRegistry::snapshot($company);
            $after = array_replace($before, $values);
            // An interrupted request may already have written its exact target version.
            if ($rec->state != 'applying' || $current !== $after) {
                if (!$values || $before !== $current || array_diff_key($values, crm_CompanyRegistry::FIELDS)) return 'conflict';
                if (!$reviewed || $rec->source == 'registry') {
                    $official = crm_CompanyRegistry::lookup($company);
                    if ($official['status'] != 'verified' || array_diff_assoc($values, $official['values'])) return 'unverified';
                }
                $date = $rec->effectiveOn ?: dt::today();
                if ($date > dt::today() || ($rec->effectiveOn && $date < substr((string) $company->validFrom, 0, 10))) return 'dateConflict';
                $rec->state = 'applying';
                if (empty($rec->decidedBy)) $rec->decidedBy = core_Users::getCurrent();
                self::save($rec, 'state,decidedBy');
                foreach ($values as $field => $value) $company->{$field} = $value;
                $company->newValidFrom = $date;
                crm_Companies::save($company, array_keys($values));
                crm_Companies::logWrite('Приета промяна на фирмени данни', $company->id);
            }
            if (core_Packs::isInstalled('eshop') && !eshop_Carts::updateDraftCompanyData($company->folderId, $values, $before)) return 'busy';
            $rec->state = 'applied';
            self::save($rec, 'state');

            return $rec->state;
        } finally {
            core_Locks::release($lock);
        }
    }


    /** A positive decision is bound to the session, current CRM values and displayed registry data. */
    private static function token($context)
    {
        return hash_hmac('sha256', serialize(array(core_Users::getCurrent(), $context)), EF_SALT . Mode::getPermanentKey());
    }


    private static function diffHtml($before, $changes)
    {
        $html = '<table class="listTable"><tr><th>' . tr('Поле') . '</th><th>' . tr('При нас') . '</th><th>' . tr('Предложено') . '</th></tr>';
        foreach ($changes as $field => $value) {
            $html .= '<tr><td>' . tr(crm_CompanyRegistry::FIELDS[$field]) . '</td><td>' . core_Type::escape($before[$field] ?? '') . '</td><td>' . core_Type::escape($value) . '</td></tr>';
        }

        return $html . '</table>';
    }


    public static function partnerLink($company, $retUrl)
    {
        if (!$company || !self::available() || !self::haveRightFor('propose', (object) array('companyId' => $company->id))) return '';
        $data = crm_CompanyRegistry::lookup($company, false);
        if ($data['status'] == 'unchecked') core_CallOnTime::setOnce(__CLASS__, 'checkCompany', (int) $company->id);
        $changes = crm_CompanyRegistry::changes($company, $data['values']);
        $key = self::keyFor('registry', $company, $changes);
        $declined = $changes && self::fetchField(array("#sourceKey = '[#1#]' AND #state = 'declined'", $key));
        $caption = $changes && !$declined && !Mode::get('later' . $key) ? 'Има нови данни в Търговския регистър' : 'Обнови фирмените данни';

        return ht::createLink(tr($caption), array(__CLASS__, 'propose', 'companyId' => $company->id, 'ret_url' => $retUrl), false, 'ef_icon=img/16/edit.png,rel=nofollow');
    }


    public function act_Propose()
    {
        $id = Request::get('companyId', 'int');
        $this->requireRightFor('propose', (object) array('companyId' => $id));
        $company = crm_Companies::fetch($id, '*', false);
        core_Lg::push(cms_Domains::getPublicDomain('lang'));
        try {
            return $this->partnerForm($company);
        } finally {
            core_Lg::pop();
        }
    }


    private function partnerForm($company)
    {
        $id = $company->id;
        $data = crm_CompanyRegistry::lookup($company);
        $changes = crm_CompanyRegistry::changes($company, $data['values']);
        $declined = $changes && self::fetchField(array("#sourceKey = '[#1#]' AND #state = 'declined'", self::keyFor('registry', $company, $changes)));
        $manual = Request::get('manual', 'int') || !$changes || $declined;
        $ret = getRetUrl() ?: array('cms_Profiles', 'single');
        $form = cls::get('core_Form');
        $form->title = tr('Обновяване на данни за') . ' ' . core_Type::escape($company->name);
        $form->setAction(array($this, 'propose', 'companyId' => $id, 'manual' => (int) $manual, 'ret_url' => $ret));
        $before = crm_CompanyRegistry::snapshot($company);
        $token = self::token(array('partner', $id, $before, (bool) $manual, $manual ? null : $changes));
        $form->setHidden('decisionToken', $token);
        if ($manual) {
            $form->info = tr('Предложението ще бъде прегледано от отговорника на фирмата. Въведете датата само ако е известна.');
            foreach (crm_CompanyRegistry::FIELDS as $field => $caption) {
                $form->FNC($field, 'varchar(' . crm_CompanyRegistry::LIMITS[$field] . ')', 'input,caption=' . $caption);
                $form->setDefault($field, $before[$field]);
            }
            $form->FNC('effectiveOn', 'date', 'input,caption=В сила от');
            $form->FNC('note', 'text(rows=2)', 'input,caption=Други промени или пояснение');
            $form->toolbar->addSbBtn('Изпрати за преглед', 'propose');
        } else {
            $form->info = tr('По данни от Търговския регистър за ЕИК') . ' ' . core_Type::escape($company->uicId) . self::diffHtml($before, $changes);
            $form->toolbar->addSbBtn('Използвай новите данни', 'accept');
            $form->toolbar->addSbBtn('По-късно', 'later');
            $form->toolbar->addBtn('Предложи друга промяна', array($this, 'propose', 'companyId' => $id, 'manual' => 1, 'ret_url' => $ret));
        }
        $form->toolbar->addBtn('Назад', $ret);
        $form->input();
        if ($form->isSubmitted()) {
            if (!hash_equals($token, (string) Request::get('decisionToken'))) {
                return new Redirect($form->action, 'Данните са се променили. Прегледайте ги отново', 'warning');
            }
            if (!$manual && $form->cmd == 'later') {
                Mode::setPermanent('later' . self::keyFor('registry', $company, $changes), true);
                return new Redirect($ret);
            }
            if (!$manual && $form->cmd == 'accept') {
                $rec = self::record('registry', $company, $changes);
                $result = self::apply($rec);
                return new Redirect($ret, $result == 'applied' ? 'Фирмените данни са обновени' : 'Данните не са записани. Прегледайте предложението отново', $result == 'applied' ? 'notice' : 'warning');
            }
            if ($manual && $form->cmd == 'propose') {
                $changes = crm_CompanyRegistry::changes($company, (array) $form->rec);
                $note = trim((string) ($form->rec->note ?? ''));
                if (!$changes && $note === '') {
                    $form->setError('note', 'Посочете промяна');
                } else {
                    $rec = self::record('shop', $company, $changes, $form->rec->effectiveOn ?? null, $note);
                    self::notifyReviewer($rec, $company);
                    return new Redirect($ret, 'Предложението е изпратено за преглед');
                }
            }
        }
        Mode::set('wrapper', 'cms_page_External');
        return $form->renderHtml();
    }


    public function act_Requests()
    {
        $id = (int) Request::get('companyId', 'int');
        $this->requireRightFor('requests', (object) array('companyId' => $id));
        $q = self::getQuery();
        $q->where(array('#companyId = [#1#]', $id));
        $q->orderBy('id', 'DESC');
        $pager = cls::get('core_Pager', array('itemsPerPage' => 25));
        $pager->setLimit($q);
        $tpl = new core_ET('<h2>[#1#]</h2>', crm_Companies::getHyperlink($id, true));
        while ($row = $q->fetch()) {
            $label = self::getVerbal($row, 'createdOn') . ' · ' . self::getVerbal($row, 'source') . ' · ' . self::getVerbal($row, 'state');
            $tpl->append(new core_ET('<p>[#1#]</p>', ht::createLink($label, array($this, 'review', $row->id))));
        }
        $tpl->append($pager->getHtml());
        return $this->renderWrapping($tpl);
    }


    public function act_Review()
    {
        expect($rec = self::fetch(Request::get('id', 'int')));
        $this->requireRightFor('review', $rec);
        $company = crm_Companies::fetch($rec->companyId);
        $ret = array('crm_Companies', 'single', $company->id);
        $form = cls::get('core_Form');
        $form->title = tr('Промяна на фирмени данни') . ' – ' . core_Type::escape($company->name);
        $form->info = tr('Източник') . ': ' . self::getVerbal($rec, 'source') . ' · ' . self::getVerbal($rec, 'state');
        if ($rec->mailId && email_Incomings::haveRightFor('single', $rec->mailId)) $form->info .= ' ' . email_Incomings::getLink($rec->mailId);
        if ($rec->source == 'mail') $form->info .= '<p>' . tr($rec->contactMatched == 'yes' ? 'Имейлът на подателя е сред контактите на фирмата.' : 'Непознат имейл. Потвърдете искането чрез записан контакт на фирмата.') . '</p>';
        if ($rec->effectiveOn) $form->info .= ' · ' . tr('В сила от') . ' ' . self::getVerbal($rec, 'effectiveOn');
        if ($rec->proposal) $form->info .= self::diffHtml($rec->beforeData, $rec->proposal);
        if ($rec->source == 'registry' && $rec->proposal) $form->info .= '<p>' . tr('Данните са проверени по ЕИК') . ' ' . core_Type::escape($rec->beforeData['uicId'] ?? '') . '</p>';
        if ($rec->note) $form->info .= '<p>' . nl2br(core_Type::escape($rec->note)) . '</p>';
        if ($rec->proposal) {
            $impact = self::invoiceCandidates($rec);
            $labels = array();
            foreach (($impact['documents'] ?? array()) as $item) {
                $doc = doc_Containers::getDocumentByHandle($item['handle']);
                if ($doc) $labels[] = $doc->getLink();
            }
            if ($labels) $form->info .= '<p>' . tr('Фактури за преглед') . ': ' . implode(', ', $labels) . (!empty($impact['more']) ? ' …' : '') . '</p>';
        }
        $form->setAction(array($this, 'review', $rec->id));
        $token = self::token(array('review', $rec->id, $rec->state, $rec->beforeData, $rec->proposal));
        $form->setHidden('decisionToken', $token);
        $open = in_array($rec->state, array('pending', 'applying'));
        if ($open && $rec->proposal) $form->toolbar->addSbBtn('Приеми показаните полета', 'accept');
        if ($rec->state == 'pending') $form->toolbar->addSbBtn('Затвори без запис', 'decline');
        $form->toolbar->addBtn('Визитка', $ret);
        $form->input();
        if ($open && $form->isSubmitted() && hash_equals($token, (string) Request::get('decisionToken'))) {
            if ($form->cmd == 'accept' && $rec->proposal) {
                if (self::apply($rec, true) == 'applied') {
                    bgerp_Notifications::clear(array(__CLASS__, 'review', $rec->id));
                    return new Redirect($ret, 'Фирмените данни са обновени');
                }
                $form->setError('decisionToken', 'Визитката или валидността ѝ са променени. Проверете историята и отразете промяната във визитката');
            } elseif ($form->cmd == 'decline') {
                $lock = 'companyUpdate' . $rec->companyId;
                if (core_Locks::obtain($lock, 15, 3, 3)) {
                    try {
                        $rec = self::fetch($rec->id, '*', false);
                        if ($rec->state == 'pending') {
                            $rec->state = 'declined';
                            if (empty($rec->decidedBy)) $rec->decidedBy = core_Users::getCurrent();
                            self::save($rec, 'state,decidedBy');
                            bgerp_Notifications::clear(array(__CLASS__, 'review', $rec->id));
                        }
                    } finally {
                        core_Locks::release($lock);
                    }
                    return new Redirect($ret);
                }
            }
        }

        return $this->renderWrapping($form->renderHtml());
    }


    /** Process a single recorded inbound email. Exact source and permissions are resolved here. */
    public static function fromMail($companyId, $mailId, $requested, $date, $note)
    {
        $company = crm_Companies::fetch((int) $companyId, '*', false);
        $access = (object) array('companyId' => (int) $companyId);
        $mail = email_Incomings::fetch((int) $mailId);
        if (!self::available() || !core_Users::isPowerUser() || !self::haveRightFor('review', $access)
            || !$mail || $mail->state == 'rejected' || !email_Incomings::haveRightFor('single', $mail)) {
            return array('error' => 'Company or incoming email unavailable, or insufficient rights. No write.');
        }
        if (!is_array($requested) || array_diff_key($requested, crm_CompanyRegistry::FIELDS)) return array('error' => 'Unsupported company field. Put other changes in the review note.');
        foreach ($requested as $field => $value) {
            if (!is_string($value) || trim($value) === '' || mb_strlen($value) > crm_CompanyRegistry::LIMITS[$field] || preg_match('/[<>\x00-\x1f]/u', $value)) {
                return array('error' => "Invalid value for {$field}. No write.");
            }
        }
        if ($date !== null && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) return array('error' => 'Invalid effective date. Use YYYY-MM-DD or omit.');
        if ($mail->folderId != $company->folderId) {
            return array('error' => 'The email is outside this company folder. Verify the existing UIC and use the normal routing workflow before processing. No write.');
        }
        $contact = crm_CompanyRegistry::contactAddress($company, $mail);
        $rec = self::fetch(array("#sourceKey = '[#1#]'", 'mail-' . (int) $mailId), '*', false);
        $official = crm_CompanyRegistry::lookup($company);
        if (!$rec) {
            $changes = crm_CompanyRegistry::changes($company, $requested);
            if (!$changes && !$note && $requested) {
                return array('state' => 'unchanged', 'decision' => 'alreadyCurrent', 'fields' => array(),
                    'contactEmail' => $contact, 'documentReview' => self::invoiceCandidates((object) array(
                        'companyId' => $company->id, 'proposal' => $requested, 'beforeData' => crm_CompanyRegistry::snapshot($company), 'effectiveOn' => $date)));
            }
            foreach ($changes as $field => $value) {
                if (isset($official['values'][$field]) && crm_CompanyRegistry::same($field, $value, $official['values'][$field])) {
                    $changes[$field] = $official['values'][$field];
                }
            }
            $rec = self::record('mail', $company, $changes, $date, $note, $mailId, (bool) $contact);
        }
        if ($rec->companyId != $companyId) return array('error' => 'This email already belongs to another change request.');
        $state = $rec->state;
        // The registry verifies current particulars; a retroactive change requires independent review.
        if (in_array($state, array('pending', 'applying')) && $contact && $rec->contactMatched == 'yes' && !$rec->note && $rec->proposal
            && (!$rec->effectiveOn || $rec->effectiveOn == dt::today())) {
            $state = self::apply($rec);
        }
        $rec = self::fetch($rec->id, '*', false);
        self::notifyReviewer($rec, $company);
        return array('requestId' => $rec->id, 'state' => $rec->state, 'decision' => $state,
            'registry' => $official['status'], 'contactEmail' => $contact,
            'effectiveOn' => $rec->effectiveOn, 'fields' => $rec->proposal, 'documentReview' => self::invoiceCandidates($rec));
    }


    /** List accessible invoices for the same legal recipient with a different requested field. */
    private static function invoiceCandidates($rec)
    {
        if (!$rec->proposal || !core_Packs::isInstalled('sales')) return array();
        $map = array('name' => 'contragentName', 'place' => 'contragentPlace', 'pCode' => 'contragentPCode', 'address' => 'contragentAddress');
        $q = sales_Invoices::getQuery();
        $q->where(array('#contragentClassId = [#1#] AND #contragentId = [#2#]', crm_Companies::getClassId(), $rec->companyId));
        if ($rec->effectiveOn) {
            $q->where(array("(#state = 'draft' OR (#state = 'active' AND #date >= '[#1#]'))", $rec->effectiveOn));
        } else {
            $q->where("#state = 'draft'");
        }
        $q->orderBy('id', 'DESC');
        $q->show('id,state,date,folderId,threadId,containerId,uicNo,contragentVatNo,contragentName,contragentPlace,contragentPCode,contragentAddress');
        $candidates = array();
        while ($inv = $q->fetch()) {
            $uic = trim((string) ($rec->beforeData['uicId'] ?? ''));
            $vat = trim((string) ($rec->beforeData['vatId'] ?? ''));
            if ($uic === '' && $vat === '') continue;
            if (!empty($inv->uicNo) && $uic !== '' && trim($inv->uicNo) !== $uic) continue;
            if (!empty($inv->contragentVatNo) && $vat !== '' && trim($inv->contragentVatNo) !== $vat) continue;
            if (!(($uic !== '' && trim((string) $inv->uicNo) === $uic) || ($vat !== '' && trim((string) $inv->contragentVatNo) === $vat))) continue;
            foreach ($rec->proposal as $field => $value) {
                if (crm_CompanyRegistry::same($field, $inv->{$map[$field]} ?? '', $value)) continue;
                if (!sales_Invoices::haveRightFor('single', $inv)) break;
                $candidates[] = array('handle' => '#' . sales_Invoices::getHandle($inv->id), 'state' => $inv->state, 'date' => $inv->date);
                break;
            }
            if (count($candidates) == 51) {
                array_pop($candidates);
                return array('documents' => $candidates, 'more' => true);
            }
        }
        return array('documents' => $candidates, 'more' => false);
    }


    public static function callback_checkCompany($id)
    {
        $company = crm_Companies::fetch((int) $id);
        if (!crm_CompanyRegistry::eligible($company) || ($company->registryCheck ?? 'yes') == 'no') return;
        $data = crm_CompanyRegistry::lookup($company);
        $vatReview = (string) ($data['vatReview'] ?? '');
        $changes = self::withoutDeclined($company, crm_CompanyRegistry::changes($company, $data['values']), $vatReview);
        // Само изписване или няколко букви: името се записва като в регистъра без преглед
        if (isset($changes['name']) && crm_CompanyRegistry::minorNameChange($company->name ?? '', $changes['name'])) {
            $rec = self::record('registry', $company, array('name' => $changes['name']));
            if (self::apply($rec) == 'applied') {
                if (!empty($rec->notifiedOn)) bgerp_Notifications::clear(array(__CLASS__, 'review', $rec->id), '*');
                $company = crm_Companies::fetch($company->id, '*', false);
            }
            unset($changes['name']);
        }

        $pending = array();
        $q = self::getQuery();
        $q->where(array("#companyId = [#1#] AND #source = 'registry' AND #state = 'pending'", $company->id));
        while ($rec = $q->fetch()) $pending[$rec->id] = $rec;
        $open = array();
        if ($changes) $open[] = self::record('registry', $company, $changes);
        if ($vatReview !== '') {
            // Бележката за ДДС не зависи от визитката: висящата остава, без ново известие
            $note = null;
            foreach ($pending as $rec) {
                if (empty($rec->proposal) && ($rec->note ?? null) === $vatReview) $note = $rec;
            }
            $open[] = $note ?: self::record('registry', $company, array(), null, $vatReview);
        }
        foreach ($open as $rec) {
            self::notifyReviewer($rec, $company);
            unset($pending[$rec->id]);
        }

        // Висящо предложение за полетата, заменено от тази проверка, се маха заедно с известието си
        if (($data['status'] ?? '') != 'verified') return;
        foreach ($pending as $rec) {
            if (!empty($rec->proposal) && self::delete(array("#id = [#1#] AND #state = 'pending'", $rec->id)) && !empty($rec->notifiedOn)) {
                bgerp_Notifications::clear(array(__CLASS__, 'review', $rec->id), '*');
            }
        }
    }


    /**
     * Отказана стойност от регистъра остава отказана за полето, каквото и да се промени по визитката.
     * Предлага се отново само ако в регистъра се появи друга стойност.
     */
    private static function withoutDeclined($company, $changes, &$vatReview)
    {
        if (!$changes && $vatReview === '') return $changes;
        $q = self::getQuery();
        $q->where(array("#companyId = [#1#] AND #source = 'registry' AND #state = 'declined'", $company->id));
        $q->show('proposal,note');
        while ($rec = $q->fetch()) {
            foreach ((array) $rec->proposal as $field => $value) {
                if (isset($changes[$field]) && crm_CompanyRegistry::same($field, $changes[$field], $value)) unset($changes[$field]);
            }
            if (!$rec->proposal && $vatReview !== '' && $rec->note === $vatReview) $vatReview = '';
        }

        return $changes;
    }


    public function cron_CheckCustomers()
    {
        $unfinished = self::getQuery();
        $unfinished->where("#state = 'applying'");
        $unfinished->orderBy('id');
        $unfinished->limit(10);
        while ($change = $unfinished->fetch()) self::apply($change, true);
        if (!core_Packs::isInstalled('sales') || crm_Setup::get('REGISTRY_USE_BRRA') != 'yes') return;
        $key = 'crmRegistrySaleCursor';
        $cursor = (int) core_Permanent::get($key);
        $q = sales_Sales::getQuery();
        $q->where(array("#valior >= '[#1#]' AND #id > [#2#] AND #contragentClassId = [#3#] AND #state IN ('active','closed')", dt::addDays(-90, null, false), $cursor, crm_Companies::getClassId()));
        $q->orderBy('id', 'ASC');
        $q->show('id,contragentId');
        $q->limit(100);
        $companies = array();
        $count = 0;
        while ($sale = $q->fetch()) {
            $count++;
            $cursor = $sale->id;
            $companies[$sale->contragentId] = $sale->contragentId;
            if (count($companies) >= 12) break;
        }
        foreach ($companies as $id) self::callback_checkCompany($id);
        core_Permanent::set($key, $count < 100 && count($companies) < 12 ? 0 : $cursor, 1440);
    }
}
