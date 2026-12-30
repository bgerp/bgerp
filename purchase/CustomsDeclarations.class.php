<?php


/**
 * Митнически декларации за внос
 *
 *
 * @category  bgerp
 * @package   purchase
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class purchase_CustomsDeclarations extends deals_CustomsDeclarationMaster
{
    /**
     * Заглавие
     */
    public $title = 'Митнически декларации за внос';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Митническа декларация за внос';


    /**
     * Абревиатура
     */
    public $abbr = 'Cdi';


    /**
     * Икона на документа
     */
    public $singleIcon = 'img/16/customs_import.png';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'purchase_Wrapper, plg_RowTools2, acc_plg_Registry, acc_plg_Contable, deals_plg_SaveValiorOnActivation, plg_Clone, doc_DocumentPlg, plg_Printing, doc_plg_TplManager, doc_plg_Tabs, change_Plugin, acc_plg_DocumentSummary, plg_Search, doc_SharablePlg';


    /**
     * Интерфейси, поддържани от този мениджър
     */
    public $interfaces = 'acc_RegisterIntf, doc_DocumentIntf, deals_DealsAccRegIntf, bgerp_DealIntf, bgerp_DealAggregatorIntf, acc_TransactionSourceIntf=purchase_transaction_CustomsDeclaration';


    /**
     * Приключващ документ
     */
    public $closeDealDoc = 'purchase_ClosedCustomsDeclarations';


    /**
     * Детайла, на модела
     */
    public $details = 'purchase_CustomsDeclarationDetails';


    /**
     * Основен детайл на модела
     */
    public $mainDetail = 'purchase_CustomsDeclarationDetails';


    /**
     * Кои полета ще виждаме в листовия изглед
     */
    public $listFields = 'valior=Дата,title=Документ,mrn=MRN,invoiceId=Фактура,invoiceCurrencyId=Валута,customsValue=Суми->Митническа,dutyAmount=Суми->Мито,vatAmount=Суми->ДДС,totalAmount=Суми->Общо мито и ДДС,amountPaid=Суми->Платено,folderId=Папка,state=Състояние,createdOn=Създаване->На,createdBy=Създаване->От';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo, acc, purchase';


    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo, acc, purchase';


    /**
     * Кой може да създава?
     */
    public $canAdd = 'debug';


    /**
     * Кой може да редактира?
     */
    public $canEdit = 'debug';


    /**
     * Кой може да активира?
     */
    public $canActivate = 'debug';


    /**
     * Кой може да контира?
     */
    public $canConto = 'debug';


    /**
     * Кой може да променя полетата след активиране?
     */
    public $canChangerec = 'debug';


    /**
     * Кой може да свързва декларацията с фактура?
     */
    public $canLinkinvoice = 'debug';


    /**
     * Кой може да прехвърля декларацията към посредник?
     */
    public $canTransfertoagent = 'debug';


    /**
     * Клас на фактурите, с които се свързва декларацията
     */
    public $invoiceClass = 'purchase_Invoices';


    /**
     * Платежните операции към митницата
     */
    public $allowedPaymentOperations = array(
        'case2customs' => array('title' => 'Плащане към митница', 'debit' => '457', 'credit' => '501'),
        'bank2customs' => array('title' => 'Плащане към митница', 'debit' => '457', 'credit' => '503'),
        'customs2case' => array('title' => 'Връщане от митница', 'debit' => '501', 'credit' => '457', 'reverse' => true),
        'customs2bank' => array('title' => 'Връщане от митница', 'debit' => '503', 'credit' => '457', 'reverse' => true),
    );


    /**
     * Посока на декларацията
     */
    public $direction = 'import';


    /**
     * Полета на детайла, чиито суми се пазят в мастъра
     */
    protected $totalFields = 'customsValue,dutyAmount,vatAmount';


    /**
     * Как се казва контрагентът в декларацията
     */
    protected $partnerCaption = 'Износител';


    /**
     * Предложения за митническия режим
     */
    protected $procedureSuggestions = '4000,4200,5100';


    /**
     * Описание на модела
     */
    public function description()
    {
        self::setDeclarationFields($this);

        $this->FLD('declarationType', 'enum(H1=H1 Допускане за свободно обращение,H2=H2 Митническо складиране,H3=H3 Временен внос,H4=H4 Активно усъвършенстване,H5=H5 Специални данъчни територии,H6=H6 Пощенски пратки,H7=H7 Пратки с незначителна стойност)', 'caption=Декларация->Вид,after=valior,notNull,value=H1');
        $this->FLD('journalDate', 'date', 'caption=Декларация->Данъчен период,after=declarationType,hint=Дата|*, |с която декларацията влиза в дневника за покупките');

        $this->FLD('dutyAmount', 'double(decimals=2)', 'caption=Мито,input=none');
        $this->FLD('vatAmount', 'double(decimals=2)', 'caption=ДДС,input=none');
        $this->XPR('totalAmount', 'double(decimals=2)', 'COALESCE(#dutyAmount, 0) + COALESCE(#vatAmount, 0)', 'caption=Общо мито и ДДС,input=none,summary=amount');

        // Посредникът, платил митото и ДДС-то, и покупката от него (@see act_TransferToAgent)
        $this->FLD('agentFolderId', 'key2(mvc=doc_Folders,select=title,allowEmpty,restrictViewAccess=yes,coverInterface=crm_ContragentAccRegIntf)', 'caption=Посредник->Папка,input=hidden');
        $this->FLD('agentPurchaseId', 'key(mvc=purchase_Purchases,select=id)', 'caption=Посредник->Покупка,input=none');
        $this->FLD('amountAgent', 'double(decimals=2)', 'caption=Плащания->Към посредник,input=none');

        // Артикулите се помнят, защото настройките може да се сменят след прехвърлянето
        $this->FLD('agentDutyProductId', 'key(mvc=cat_Products,select=name)', 'caption=Посредник->Артикул за мито,input=none');
        $this->FLD('agentVatProductId', 'key(mvc=cat_Products,select=name)', 'caption=Посредник->Артикул за ДДС,input=none');
        $this->setDbIndex('agentPurchaseId');
    }


    /**
     * Дължат се митото и ДДС-то
     */
    protected function calcAmountDeal($rec)
    {
        return ($rec->dutyAmount ?? 0) + ($rec->vatAmount ?? 0);
    }


    /**
     * Сметката за разчетите с митницата
     */
    public function getDealAccountSysId($rec)
    {
        return '457';
    }


    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if ($form->isSubmitted() && empty($form->rec->journalDate)) {
            $form->rec->journalDate = $form->rec->valior;
        }
    }


    /**
     * Преди запис - данъчният период е по датата, която се записва при контиране
     */
    protected static function on_BeforeSave($mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        if (($rec->state ?? null) == 'active' && empty($rec->journalDate)) {
            $rec->journalDate = !empty($rec->valior) ? $rec->valior : dt::today();
        }
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($fields['-single']) || isset($fields['-list'])) {
            $totals = $mvc->getDisplayTotals($rec);
            $total = ($totals['dutyAmount'] ?? 0) + ($totals['vatAmount'] ?? 0);
            $row->totalAmount = ht::styleNumber($mvc->getFieldType('totalAmount')->toVerbal($total), $total);
        }

        if (isset($fields['-single'])) {
            $amountAgent = round($rec->amountAgent ?? 0, 2);
            $row->amountAgent = ht::styleNumber($mvc->getFieldType('amountAgent')->toVerbal($amountAgent), $amountAgent);
            $row->agentPurchaseId = null;
            if (!empty($rec->agentPurchaseId)) {
                $purchaseState = purchase_Purchases::fetchField($rec->agentPurchaseId, 'state');
                $row->agentPurchaseId = ht::createElement('span', array('class' => "state-{$purchaseState} document-handler"), purchase_Purchases::getLink($rec->agentPurchaseId));
                if ($rec->state == 'closed' && round(($rec->amountDeal ?? 0) - $amountAgent, 2) > 0) {
                    $row->agentPurchaseId = ht::createHint($row->agentPurchaseId, 'Митото и ДДС-то още не са приети изцяло от посредника', 'warning', false);
                }
            }
            $row->agentId = !empty($rec->agentFolderId) ? doc_Folders::getCover($rec->agentFolderId)->getHyperlink(true) : null;

            // Данъчната основа - на редовете с ДДС
            $vatBase = 0;
            foreach ($mvc->getDisplayDetailRecs($rec) as $dRec) {
                $vatBase += isset($dRec->vatRate) ? ($dRec->vatBase ?? 0) : 0;
            }
            $row->vatBase = ht::styleNumber($mvc->getFieldType('vatAmount')->toVerbal($vatBase), $vatBase);
            $row->vatBaseCurrencyId = acc_Periods::getBaseCurrencyCode($rec->valior);
            if (!empty($rec->journalDate)) {
                $row->journalDate = dt::mysql2verbal($rec->journalDate, 'm.Y');
            }
        }
    }


    /**
     * Обобщението на списъка сумира записаното, а черновите се показват с текущото мито
     */
    protected static function on_AfterPrepareListSummary($mvc, &$res, &$data)
    {
        if (empty($data->listSummary->query) || !isset($data->listSummary->summary['totalAmount'])) {

            return;
        }

        $query = clone $data->listSummary->query;
        $query->orderBy = array();
        $query->in('state', array('draft', 'pending'));
        while ($rec = $query->fetch()) {
            $rec = $mvc->fetch($rec->id);
            $totals = $mvc->getDisplayTotals($rec);
            $diff = ($totals['dutyAmount'] ?? 0) + ($totals['vatAmount'] ?? 0) - ($rec->dutyAmount ?? 0) - ($rec->vatAmount ?? 0);
            $data->listSummary->summary['totalAmount']->amount += $diff;
        }
    }


    /**
     * Приключва по крон декларациите, по които всичко начислено е платено
     */
    public function cron_CloseOldDeclarations()
    {
        $tolerance = acc_Setup::get('MONEY_TOLERANCE');
        $oldBefore = dt::addSecs(-1 * purchase_Setup::get('CLOSE_OLDER_THAN'), dt::now());

        $query = $this->getQuery();
        $query->EXT('threadModifiedOn', 'doc_Threads', 'externalName=last,externalKey=threadId');
        $query->where("#state = 'active'");

        // Без мито и ДДС няма контировка, затова и салдото остава празно
        $query->where(array("(#amountDeal > 0 AND #amountBl BETWEEN -[#1#] AND [#1#]) OR (COALESCE(#amountDeal, 0) = 0 AND COALESCE(#amountBl, 0) = 0)", (float) $tolerance));
        $query->where(array("#threadModifiedOn <= '[#1#]'", $oldBefore));
        $query->orderBy('id', 'ASC');

        $foundArr = $query->fetchAll();
        if (countR($foundArr)) {
            $this->closeFoundDeals($foundArr, cls::get($this->closeDealDoc), purchase_Setup::get('CLOSE_OLDER_NUM'));
        }
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        // Към посредник се прехвърля само контирана и неплатена декларация, която още не е прехвърлена
        if ($action == 'transfertoagent' && isset($rec) && $requiredRoles != 'no_one') {
            if (($rec->state ?? null) != 'active' || !empty($rec->agentPurchaseId) || empty($rec->amountDeal) || !empty(round($rec->amountPaid ?? 0, 2)) || acc_Periods::isClosed($rec->valior)) {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * След подготовка на тулбара на единичен изглед
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        if ($mvc->haveRightFor('transfertoagent', $data->rec)) {
            $data->toolbar->addBtn('Посредник', array($mvc, 'transferToAgent', $data->rec->id, 'ret_url' => true), 'ef_icon=img/16/cart_go.png,title=Прехвърляне на митото и ДДС-то в покупка от посредник');
        }
    }


    /**
     * Артикулът за мито или за ДДС по внос от настройките, а ако не е избран - системният
     *
     * @param string $type - duty или vat
     * @return int|null
     */
    public static function getCustomsProductId($type)
    {
        $isDuty = $type == 'duty';
        $productId = purchase_Setup::get($isDuty ? 'CUSTOMS_DUTY_PRODUCT_ID' : 'CUSTOMS_VAT_PRODUCT_ID');
        if (empty($productId)) {
            $productId = cat_Products::fetchField(array("#code = '[#1#]'", $isDuty ? 'customsDuty' : 'importVat'), 'id');
        }

        return !empty($productId) ? (int) $productId : null;
    }


    /**
     * Артикулите, с които митото и ДДС-то са прехвърлени към посредника
     *
     * @param stdClass $rec
     * @return array - ид на артикул => duty или vat
     */
    public static function getAgentProducts($rec)
    {
        $res = array();
        foreach (array('duty' => 'agentDutyProductId', 'vat' => 'agentVatProductId') as $type => $fld) {
            $productId = !empty($rec->{$fld}) ? $rec->{$fld} : self::getCustomsProductId($type);
            if (!empty($productId)) {
                $res[$productId] = $type;
            }
        }

        return $res;
    }


    /**
     * Сумите, които се прехвърлят към посредника
     *
     * @param stdClass $rec
     * @return array - duty и/или vat => сума в основна валута
     */
    private function getAgentAmounts($rec)
    {
        return array_filter(array('duty' => round($rec->dutyAmount ?? 0, 2), 'vat' => round($rec->vatAmount ?? 0, 2)));
    }


    /**
     * Митото и ДДС-то от редовете на покупка или протокол
     *
     * @param stdClass $rec
     * @param core_Query $query - заявка към детайла
     * @return array - duty и/или vat => сума в основна валута
     */
    private function getAmountsFromDetails($rec, $query)
    {
        $res = array();
        $products = self::getAgentProducts($rec);
        if (!countR($products)) {

            return $res;
        }

        $query->in('productId', array_keys($products));
        $query->show('productId,quantity,price,discount');
        while ($dRec = $query->fetch()) {
            $type = $products[$dRec->productId];
            $res[$type] = ($res[$type] ?? 0) + $dRec->quantity * $dRec->price * (1 - ($dRec->discount ?? 0));
        }

        return $res;
    }


    /**
     * Избор на посредник - в папката му се създава чернова на покупка с митото и ДДС-то
     */
    public function act_TransferToAgent()
    {
        $this->requireRightFor('transfertoagent');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('transfertoagent', $rec);

        $retUrl = $this->getSingleUrlArray($id);
        if ($error = $this->getAgentProductsError($rec)) {

            return new Redirect($retUrl, $error, 'error');
        }

        $form = cls::get('core_Form');
        $form->title = 'Прехвърляне към посредник на|* ' . $this->getFormTitleLink($id);
        $form->FLD('agentFolderId', $this->getFieldType('agentFolderId'), 'caption=Посредник,mandatory');
        $form->input();
        if ($form->isSubmitted()) {
            $folderId = $form->rec->agentFolderId;
            $Cover = doc_Folders::getCover($folderId);
            if ($folderId == $rec->folderId) {
                $form->setError('agentFolderId', 'Посредникът трябва да е различен от митницата|*!');
            } elseif (!$Cover->haveInterface('crm_ContragentAccRegIntf') || !purchase_Purchases::haveRightFor('add', (object) array('folderId' => $folderId))) {
                $form->setError('agentFolderId', 'Нямате права да създавате покупка в папката|*!');
            }
        }

        if ($form->isSubmitted()) {
            $purchaseId = $this->createAgentPurchase($rec, $Cover);

            return new Redirect(purchase_Purchases::getSingleUrlArray($purchaseId), 'Създадена е чернова на покупка от посредника|*!');
        }

        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon = img/16/disk.png,title=Създаване на покупка от посредника');
        $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon = img/16/close-red.png,title=Прекратяване на действията');
        $tpl = $form->renderHtml();
        core_Form::preventDoubleSubmission($tpl, $form);

        return $this->renderWrapping($tpl);
    }


    /**
     * Създава чернова на покупка от посредника и я свързва с декларацията
     *
     * @param stdClass $rec
     * @param core_ObjectReference $Cover - контрагентът посредник
     * @return int - ид на покупката
     */
    protected function createAgentPurchase($rec, $Cover)
    {
        $fields = array('currencyId' => acc_Periods::getBaseCurrencyCode(), 'note' => tr('Мито и ДДС при внос по') . ' #' . $this->getHandle($rec->id));

        // Шаблонът за митническо представителство на езика, на който е шаблонът по подразбиране за папката
        $folderId = $Cover->getInstance()->forceCoverAndFolder($Cover->that);
        $defaultId = cls::get('purchase_Purchases')->getDefaultTemplate((object) array('folderId' => $folderId));
        $isBg = !empty($defaultId) && doc_TplManager::fetchField($defaultId, 'lang') == 'bg';
        $path = 'purchase/tpl/purchases/' . ($isBg ? 'CustomsRepresentation' : 'CustomsRepresentationEN') . '.shtml';
        $templateId = doc_TplManager::fetchField(array("#path = '[#1#]' AND #docClassId = '[#2#]' AND #state = 'active'", $path, purchase_Purchases::getClassId()), 'id');
        if (!empty($templateId)) {
            $fields['template'] = $templateId;
        }

        expect($purchaseId = purchase_Purchases::createNewDraft($Cover->getClassId(), $Cover->that, $fields));

        // Първо връзката - без редовете покупката не може да се контира (@see getAgentPurchaseError)
        $pRec = (object) array('id' => $purchaseId, 'customsDeclarationId' => $rec->id);
        cls::get('purchase_Purchases')->save_($pRec, 'customsDeclarationId');
        $rec->agentDutyProductId = self::getCustomsProductId('duty');
        $rec->agentVatProductId = self::getCustomsProductId('vat');
        $this->save($rec, 'agentDutyProductId,agentVatProductId');
        $this->syncAgentPurchase($purchaseId);

        $amounts = $this->getAgentAmounts($rec);
        foreach (self::getAgentProducts($rec) as $productId => $type) {
            if (isset($amounts[$type])) {
                purchase_Purchases::addRow($purchaseId, $productId, 1, $amounts[$type]);
            }
        }
        $this->logWrite('Прехвърляне към посредник', $rec->id);

        return $purchaseId;
    }


    /**
     * Защо митото и ДДС-то не могат да влязат като редове в покупка
     *
     * @param stdClass $rec
     * @return string|null
     */
    protected function getAgentProductsError($rec)
    {
        $dutyProductId = self::getCustomsProductId('duty');
        $vatProductId = self::getCustomsProductId('vat');
        if (empty($dutyProductId) || empty($vatProductId) || $dutyProductId == $vatProductId) {

            return 'Изберете различни артикули за мито и за ДДС по внос в настройките на пакет|* "purchase"!';
        }

        // Те са суми от декларацията, върху които посредникът не начислява ДДС
        foreach (array('duty' => $dutyProductId, 'vat' => $vatProductId) as $type => $productId) {
            if (isset($this->getAgentAmounts($rec)[$type]) && cat_Products::getVat($productId) != 0) {

                return '|Артикулът трябва да е с ДДС група 0%|*: ' . cat_Products::getTitleById($productId) . '!';
            }
        }

        return null;
    }


    /**
     * Защо не може да се контира покупката, към която е прехвърлена декларацията
     *
     * @param stdClass $pRec - покупката
     * @return string|null
     */
    public function getAgentPurchaseError($pRec)
    {
        $rec = $this->fetch($pRec->customsDeclarationId, '*', false);
        $handle = '|*: #' . $this->getHandle($pRec->customsDeclarationId) . '!';

        // Приключената е наша само ако е свързана с покупката
        $isLinked = is_object($rec) && ($rec->agentPurchaseId ?? null) == $pRec->id;
        if (!empty($rec->agentPurchaseId) && !$isLinked) {

            return "|Митническата декларация е прехвърлена към друга покупка{$handle}";
        }
        if (!is_object($rec) || !($rec->state == 'active' || ($isLinked && $rec->state == 'closed'))) {

            return "|Прехвърлената митническа декларация не е активна{$handle}";
        }
        if (acc_Periods::isClosed($rec->valior)) {

            return "|Митническата декларация е в затворен период{$handle}";
        }
        if (!empty(round($rec->amountPaid ?? 0, 2))) {

            return "|По митническата декларация има плащане{$handle}";
        }
        if ($cRec = acc_plg_Contable::getContainerInThreadWithStates($rec->threadId, 'pending,draft', $rec->containerId)) {
            $docHandle = doc_Containers::getDocument($cRec->id)->getHandle();

            return "|Контирайте или оттеглете неконтирания документ към митническата декларация|*: #{$docHandle}!";
        }

        // Прехвърля се точно начисленото
        $amounts = $this->getAgentAmounts($rec);
        $dQuery = purchase_PurchasesDetails::getQuery();
        $dQuery->where(array('#requestId = [#1#]', $pRec->id));
        $purchased = $this->getAmountsFromDetails($rec, $dQuery);
        foreach (array('duty', 'vat') as $type) {
            if (abs(round(($amounts[$type] ?? 0) - ($purchased[$type] ?? 0), 2)) > 0.01) {

                return "|Митото и ДДС-то в покупката са различни от тези в митническата декларация{$handle}";
            }
        }

        return null;
    }


    /**
     * Приетите от посредника мито и ДДС - със самата покупка или с протоколи в нишката ѝ, без върнатите
     *
     * @param stdClass $rec
     * @param string|null $exceptClass - клас и ид на протокол, който да не се брои
     * @param int|null $exceptId
     * @return array - duty и vat => сума, която вече не е по декларацията
     */
    public function getAcceptedByAgent($rec, $exceptClass = null, $exceptId = null)
    {
        $res = array('duty' => 0, 'vat' => 0);
        $pRec = !empty($rec->agentPurchaseId) ? purchase_Purchases::fetch($rec->agentPurchaseId, '*', false) : null;
        if (!is_object($pRec) || !in_array($pRec->state, array('active', 'closed'))) {

            return $res;
        }

        $sources = array();
        $actions = type_Set::toArray($pRec->contoActions ?? null);
        if (!empty($actions['ship'])) {
            $query = purchase_PurchasesDetails::getQuery();
            $query->where(array('#requestId = [#1#]', $pRec->id));
            $sources[] = array($query, 1);
        }

        // Връщането на услуги към доставчик е обратен протокол за доставка
        foreach (array('purchase_Services' => 'no', 'sales_Services' => 'yes') as $class => $isReverse) {
            $query = cls::get(cls::get($class)->mainDetail)->getQuery();
            $query->EXT('masterState', $class, 'externalName=state,externalKey=shipmentId');
            $query->EXT('masterThreadId', $class, 'externalName=threadId,externalKey=shipmentId');
            $query->EXT('masterIsReverse', $class, 'externalName=isReverse,externalKey=shipmentId');
            $query->where(array("#masterThreadId = [#1#] AND #masterState = 'active' AND #masterIsReverse = '[#2#]'", $pRec->threadId, $isReverse));
            if ($class == $exceptClass) {
                $query->where(array('#shipmentId != [#1#]', $exceptId));
            }
            $sources[] = array($query, ($isReverse == 'yes') ? -1 : 1);
        }

        foreach ($sources as $source) {
            foreach ($this->getAmountsFromDetails($rec, $source[0]) as $type => $amount) {
                $res[$type] += $source[1] * $amount;
            }
        }

        // Разлика от закръгляне не остава по декларацията
        $amounts = $this->getAgentAmounts($rec);
        foreach ($res as $type => $amount) {
            $max = $amounts[$type] ?? 0;
            $res[$type] = (abs(round($max - $amount, 2)) <= 0.01) ? $max : min($max, max(0, round($amount, 2)));
        }

        return $res;
    }


    /**
     * Защо не може да се контира или оттегли протокол в нишката на покупката от посредника
     *
     * Протокол, който не приема и не връща мито или ДДС, не засяга декларацията.
     *
     * @param deals_ServiceMaster $Service
     * @param stdClass $sRec
     * @param bool $isReject - ще се оттегля
     * @return string|null
     */
    public function getAgentServiceError($Service, $sRec, $isReject = false)
    {
        $firstDoc = !empty($sRec->threadId) ? doc_Threads::getFirstDocument($sRec->threadId) : null;
        $pRec = (is_object($firstDoc) && $firstDoc->isInstanceOf('purchase_Purchases')) ? $firstDoc->fetch() : null;
        $rec = !empty($pRec->customsDeclarationId) ? $this->fetch($pRec->customsDeclarationId, '*', false) : null;
        if (!is_object($rec)) {

            return null;
        }

        $query = cls::get($Service->mainDetail)->getQuery();
        $query->where(array('#shipmentId = [#1#]', $sRec->id));
        $changed = $this->getAmountsFromDetails($rec, $query);
        if (!countR($changed)) {

            return null;
        }
        if ($isReject) {
            // Покупката вече е оттеглена и декларацията е отвързана
            if (!in_array($pRec->state, array('active', 'closed')) || ($rec->agentPurchaseId ?? null) != $pRec->id) {

                return null;
            }
        } elseif ($error = $this->getAgentPurchaseError($pRec)) {

            return $error;
        }

        $sign = (($sRec->isReverse ?? 'no') == 'yes') ? -1 : 1;
        $amounts = $this->getAgentAmounts($rec);
        $accepted = $this->getAcceptedByAgent($rec, $Service->className, $sRec->id);
        foreach ($changed as $type => $amount) {
            $max = $amounts[$type] ?? 0;
            $newAmount = $isReject ? $accepted[$type] : round($accepted[$type] + $sign * $amount, 2);
            $accepted[$type] = min($max, max(0, $newAmount));

            // При възстановяване на цялата нишка връщането може да е преди приемането
            if (($newAmount < -0.01 && empty($sRec->_reconto)) || $newAmount - $max > 0.01) {

                return '|Приетите от посредника мито и ДДС трябва да са между нула и начисленото по митническата декларация|*: #' . $this->getHandle($rec->id) . '!';
            }
        }

        return $this->getAgentRecontoError($rec, $accepted);
    }


    /**
     * Защо декларацията не може да се реконтира, ако приетото от посредника стане $accepted
     *
     * Проверява се предварително, защото реконтирането първо изтрива старата контировка.
     *
     * @param stdClass $rec
     * @param array $accepted - duty и vat
     * @return string|null
     */
    private function getAgentRecontoError($rec, $accepted)
    {
        $handle = '|*: #' . $this->getHandle($rec->id) . '!';
        if (acc_Periods::isClosed($rec->valior)) {

            return "|Митническата декларация е в затворен период{$handle}";
        }

        $clone = clone $rec;
        $clone->_acceptedByAgent = $accepted;

        return $this->getTransactionError($clone);
    }


    /**
     * Синхронизира декларацията с покупката от посредника
     *
     * При активиране на покупката декларацията се приключва, а приетите мито и ДДС излизат от контировката ѝ
     * (@see purchase_transaction_CustomsDeclaration::redirectAgentEntries).
     * При оттегляне на покупката декларацията се отвързва, отваря се и контировката ѝ се връща.
     *
     * @param int $purchaseId
     * @return void
     */
    public function syncAgentPurchase($purchaseId)
    {
        $pRec = purchase_Purchases::fetch((int) $purchaseId, '*', false);
        $rec = !empty($pRec->customsDeclarationId) ? $this->fetch($pRec->customsDeclarationId, '*', false) : null;
        if (!is_object($rec)) {

            return;
        }

        $isLinked = ($rec->agentPurchaseId ?? null) == $pRec->id;
        if (!$isLinked && ($pRec->state == 'rejected' || !empty($rec->agentPurchaseId))) {

            return;
        }

        $isRejected = $pRec->state == 'rejected';
        $rec->agentPurchaseId = $isRejected ? null : $pRec->id;
        $rec->agentFolderId = $isRejected ? null : $pRec->folderId;

        $isPosted = in_array($rec->state, array('active', 'closed'));
        $oldAmount = round($rec->amountAgent ?? 0, 2);
        $rec->amountAgent = $isPosted ? round(array_sum($this->getAcceptedByAgent($rec)), 2) : 0;

        $fields = 'agentPurchaseId,agentFolderId,amountAgent,modifiedOn,modifiedBy';
        $newState = in_array($pRec->state, array('active', 'closed')) ? 'closed' : 'active';
        if ($isPosted && $rec->state != $newState) {
            $rec->state = $newState;
            $rec->closedOn = ($newState == 'closed') ? max($rec->valior, $pRec->valior ?? dt::today()) : null;
            $fields .= ',state,closedOn';
        }
        $this->save($rec, $fields);

        if (strpos($fields, 'closedOn') !== false) {
            $this->logWrite(($newState == 'closed') ? 'Приключване след прехвърляне към посредник' : 'Отваряне след оттегляне на покупката от посредник', $rec->id);
        }
        if ($oldAmount != $rec->amountAgent) {
            acc_Journal::reconto($rec->containerId);
        }
        doc_DocumentCache::cacheInvalidation($rec->containerId);
    }


    /**
     * Може ли да се оттегли покупката от посредника - контировката на декларацията се връща
     *
     * @param int $purchaseId
     * @return bool
     */
    public function checkBeforeAgentReject($purchaseId)
    {
        $rec = $this->fetch(array('#agentPurchaseId = [#1#]', $purchaseId), '*', false);
        if (is_object($rec) && !empty(round($rec->amountAgent ?? 0, 2)) && ($error = $this->getAgentRecontoError($rec, array('duty' => 0, 'vat' => 0)))) {
            core_Statuses::newStatus($error, 'error');

            return false;
        }

        return true;
    }


    /**
     * Преди оттегляне - първо се оттегля покупката от посредника
     */
    protected static function on_BeforeReject($mvc, &$res, $id)
    {
        $rec = $mvc->fetchRec($id);
        $purchaseState = !empty($rec->agentPurchaseId) ? purchase_Purchases::fetchField($rec->agentPurchaseId, 'state', false) : null;
        if (in_array($purchaseState, array('active', 'closed'))) {
            core_Statuses::newStatus('|Документът не може да се оттегли, докато е прехвърлен към активна покупка|*: #' . purchase_Purchases::getHandle($rec->agentPurchaseId) . '!', 'error');

            return false;
        }
    }
}
