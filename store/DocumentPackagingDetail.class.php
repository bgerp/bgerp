<?php


/**
 * Клас 'store_DocumentPackagingDetail'
 *
 * Детайли за амбалажи към складови документи
 *
 * @category  bgerp
 * @package   store
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class store_DocumentPackagingDetail extends store_InternalDocumentDetail
{
    /**
     * Заглавие
     */
    public $title = 'Амбалажи към складови документи';
    
    
    /**
     * Име на поле от модела, външен ключ към мастър записа
     */
    public $masterKey = 'documentId';
    
    
    /**
     * Дали в листовия изглед да се показва бутона за добавяне
     */
    public $listAddBtn = false;
    
    
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Амбалаж';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_RowTools2, store_Wrapper, plg_SaveAndNew,plg_AlignDecimals2, LastPricePolicy=sales_SalesLastPricePolicy, cat_plg_ShowCodes, plg_RowNumbering, doc_plg_TplManagerDetail, store_plg_TransportDataDetail';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'type=|*&nbsp;,productId=Артикул, packagingId, packQuantity,productType,packPrice,amount,weight=Тегло,netWeight=Нето,tareWeight=Тара,volume=Обем,transUnitId=ЛЕ';


    /**
     * Полета, които при клониране да не са попълнени
     *
     * @see plg_Clone
     */
    public $fieldsNotToClone = 'weight,volume,netWeight,tareWeight,transUnitId,transUnitQuantity';
    
    
    /**
     * Кой има право да добавя?
     *
     * @var string|array
     */
    public $canAdd = 'ceo,store,sales,purchase';
    
    
    /**
     * Кой има право да редактира?
     *
     * @var string|array
     */
    public $canEdit = 'ceo,store,sales,purchase';
    
    
    /**
     * Кой има право да листва?
     *
     * @var string|array
     */
    public $canList = 'ceo,store,sales,purchase';
    
    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('documentClassId', 'class', 'column=none,notNull,silent,input=hidden,mandatory');
        $this->FLD('documentId', 'int', 'column=none,notNull,silent,input=hidden,mandatory');
        $this->FLD('productType', 'enum(ours=Наш артикул,other=Чужд артикул)', 'silent,caption=Вид,mandatory,notNull,default=ours,removeAndRefreshForm=productId|packagingId|quantity|quantityInPack|packPrice,smartCenter');
        parent::setFields($this);

        // Мярката е с кратко име, както в основната таблица на документа
        $this->setFieldTypeParams('packagingId', array('select' => 'shortName'));
        $this->setField('amount', 'smartCenter');
        $this->FLD('type', 'enum(in=Приемане,out=Предаване)', 'column=none,notNull,silent,mandatory,caption=Действие,after=productId,input=hidden');
        $this->setDbUnique('documentClassId,documentId,productId,packagingId,type,productType');
    }


    /**
     * Извиква се преди подготовката на колоните
     */
    protected static function on_BeforePrepareListFields($mvc, &$res, $data)
    {
        $data->showCodeColumn = true;
    }


    /**
     * Подготвя заявката за данните на детайла
     */
    public function prepareDetailQuery_($data)
    {
        // Създаваме заявката
        $data->query = self::getDocumentQuery($data->masterMvc, $data->masterId);
        
        return $data;
    }
    
    
    /**
     * Взима наличните записи за модела
     *
     * @param mixed $mvc
     * @param int   $id
     */
    public static function getRecs($mvc, $id)
    {
        return self::getDocumentQuery($mvc, $id)->fetchAll();
    }
    
    
    /**
     * Общото тегло, обем и логистични единици на редовете към документа
     *
     * @param mixed $masterMvc - клас на документа
     * @param mixed $masterId  - ид или запис на документа
     * @param bool  $force     - дали изчислените стойности да се запишат в празните полета
     *
     * @return stdClass|null - weight, volume, transUnits, netWeight, tareWeight или null ако няма редове
     */
    public static function getDocumentTransportInfo($masterMvc, $masterId, $force = false)
    {
        $Master = cls::get($masterMvc);
        $masterRec = $Master->fetchRec($masterId);

        $query = self::getDocumentQuery($Master, $masterRec->id);
        $cQuery = clone $query;
        if (!$cQuery->count()) return null;

        return store_plg_TransportDataDetail::calcTransportInfo(cls::get(get_called_class()), $query, $masterRec->state, $force);
    }


    /**
     * Дали теглото и обемът се сумират с основната таблица на документа
     *
     * Да - ако всички редове са в посоката на основната таблица (само предаване в ЕН, само приемане в СР)
     *
     * @param mixed $masterMvc - клас на документа
     * @param mixed $masterId  - ид или запис на документа
     *
     * @return bool
     */
    public static function isTransportCombined($masterMvc, $masterId)
    {
        $Master = cls::get($masterMvc);
        $masterRec = $Master->fetchRec($masterId);
        $query = self::getDocumentQuery($Master, $masterRec->id);
        $query->where(array("#type != '[#1#]'", $Master->getStoreMovement($masterRec)));

        return !$query->count();
    }


    /**
     * Заявка за редовете към документа
     *
     * @param mixed $masterMvc - клас на документа
     * @param int   $masterId  - ид на документа
     *
     * @return core_Query
     */
    private static function getDocumentQuery($masterMvc, $masterId)
    {
        $query = self::getQuery();
        $query->where(array("#documentId = '[#1#]' AND #documentClassId = [#2#]", $masterId, cls::get($masterMvc)->getClassId()));

        return $query;
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'add') { 
            if ((empty($rec->documentClassId) || empty($rec->documentId))) {
                $requiredRoles = 'no_one';
            } elseif (isset($rec->documentClassId, $rec->documentId)) {
                $Document = new core_ObjectReference($rec->documentClassId, $rec->documentId);
                $dRec = $Document->fetch('state,contragentClassId,contragentId,folderId');
                $isCons = cond_Parameters::getParameter($dRec->contragentClassId, $dRec->contragentId, 'consignmentContragents');
                
                if (!$Document->isInstanceOf('store_DocumentMaster')) {
                    $requiredRoles = 'no_one';
                } elseif ($isCons !== 'yes') {
                    $requiredRoles = 'no_one';
                } elseif ($dRec->state != 'draft') {
                    $requiredRoles = 'no_one';
                } else {
                    $groupId = cat_Groups::fetchField("#sysId = 'packagings'", 'id');
                    $Cover = doc_Folders::getCover($dRec->folderId);
                    if(!cat_Products::getProducts($Cover->getClassId(), $Cover->that, null, 'canStore', null, 1, false, $groupId)){
                        $requiredRoles = 'no_one';
                    }
                }
            }
        }
        
        // Да не може да се променя ако документа не е чернова
        if (($action == 'edit' || $action == 'delete') && isset($rec->documentClassId, $rec->documentId)) {
            $Document = new core_ObjectReference($rec->documentClassId, $rec->documentId);
            if ($Document->fetchField('state') != 'draft') {
                $requiredRoles = 'no_one';
            }
        }
    }
    
    
    /**
     * Рендиране на детайла
     */
    public function renderDetail_($data)
    {
        if (!countR($data->recs)) {
            
            return new core_ET('');
        }

        // Ако не се сумира с основната таблица, редовете имат собствено сумиране
        $data->separateTransportTotals = !self::isTransportCombined($data->masterMvc, $data->masterData->rec);

        return parent::renderDetail_($data);
    }


    /**
     * Преди запис на клониран ред - само редовете на клонирания документ, не на друг клас със същото ид
     */
    protected static function on_BeforeSaveClonedDetail($mvc, &$rec, $oldRec, $Master = null)
    {
        if (isset($Master) && $oldRec->documentClassId != $Master->getClassId()) return false;
    }


    /**
     * Логистичните колони са като тези на основната таблица на документа - и спрямо шаблона му
     */
    protected static function on_AfterPrepareListFields($mvc, &$res, $data)
    {
        $mainDetail = $data->masterMvc->mainDetail ?? null;
        if (empty($mainDetail)) return;

        $MainDetail = cls::get($mainDetail);
        $mainFields = arr::make($MainDetail->listFields, true);
        $hidden = doc_plg_TplManagerDetail::getHiddenFields($MainDetail, $data->masterData->rec->template ?? null, $mainFields);
        foreach (array('weight', 'netWeight', 'tareWeight', 'volume', 'transUnitId') as $fld) {
            if (!array_key_exists($fld, $mainFields) || in_array($fld, $hidden)) {
                unset($data->listFields[$fld]);
            }
        }
    }


    /**
     * След рендиране на таблицата - ред със собственото сумиране на теглото и обема
     */
    protected static function on_AfterRenderListTable($mvc, &$tpl, $data)
    {
        if (empty($data->separateTransportTotals)) return;

        $info = self::getDocumentTransportInfo($data->masterMvc, $data->masterData->rec);
        if (!isset($info)) return;

        $cells = '';
        $emptyCnt = 0;
        $haveTotals = false;
        $totals = array();
        foreach ($data->listFields as $name => $caption) {
            if (strpos((string) $caption, '@') === 0) continue;

            if ($name == 'transUnitId') {
                $isLive = in_array($data->masterData->rec->state, array('draft', 'pending'));
                $total = countR($info->transUnits) ? trans_plg_LinesPlugin::getTransUnitsVerbal($info->transUnits, 'Лог. ед. са изчислени сумарно за документа', 'noicon', $isLive) : '';
            } elseif (in_array($name, array('weight', 'netWeight', 'tareWeight', 'volume'))) {
                $total = trans_plg_LinesPlugin::getTotalMeasureVerbal($name, $mvc->getFieldType($name), $info->{$name});
            } else {
                $emptyCnt++;
                continue;
            }

            if ($emptyCnt) {
                $label = $haveTotals ? '' : tr('Общо');
                $cells .= "<td colspan='{$emptyCnt}' style='text-align:right'><b>{$label}</b></td>";
                $emptyCnt = 0;
            }

            $cells .= "<td class='rightCol'><b>[#{$name}#]</b></td>";
            $totals[$name] = $total;
            $haveTotals = true;
        }

        // Логистичните колони може да са скрити
        if (!$haveTotals) return;

        if ($emptyCnt) {
            $cells .= "<td colspan='{$emptyCnt}'></td>";
        }

        $rowTpl = new ET("<tr>{$cells}</tr>");
        $rowTpl->placeArray($totals);
        $tpl->append($rowTpl, 'ROW_AFTER');
    }


    /**
     * Връща съответния мастер
     */
    public function getMasterMvc_($rec)
    {
        return cls::get($rec->documentClassId);
    }
    
    
    /**
     * Преди подготовка на заглавието на формата
     */
    protected static function on_BeforePrepareEditTitle($mvc, &$res, $data)
    {
        $rec = &$data->form->rec;
        $data->singleTitle = ($rec->type == 'out') ? 'предаден амбалаж' : 'приет амбалаж';
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     */
    public static function on_AfterPrepareEditForm(core_Mvc $mvc, &$data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        $masterRec = $data->masterRec;
        
        if (isset($rec->id)) {
            $form->setField('type', 'input');
        }
        
        $groupId = cat_Groups::fetchField("#sysId = 'packagings'", 'id');
        $Cover = doc_Folders::getCover($masterRec->folderId);
        $form->setDefault('productType', 'ours');

        $params = array('customerClass' => $Cover->getClassId(), 'customerId' => $Cover->that, 'groups' => $groupId, 'hasnotProperties' => 'generic');
        $params['hasProperties'] = $mvc->getExpectedProductMetaProperties($rec->productType, ((($rec->type ?? null) == 'in') ? 'receive' : 'send'));
        if($rec->productType == 'other'){
            $params['isPublic'] = 'no';
        }

        $data->form->setFieldTypeParams('productId', $params);
    }
    
    
    /**
     * Метод по реализация на определянето на движението генерирано от реда
     *
     * @param stdClass $rec
     *
     * @return string
     */
    public function getBatchMovementDocument($rec)
    {
        return $rec->type ?? 'out';
    }
    
    
    /**
     * Подготвя записите
     *
     * За предадените артикули:
     * 		Dt: 3231. СМЗ на отговорно пазене				    (Контрагенти, Артикули)
     *      Ct: 321. Суровини, материали, продукция, стоки	    (Складове, Артикули)
     *
     * За върнатите артикули:
     * 		Dt: 321. Суровини, материали, продукция, стоки		(Складове, Артикули)
     *      Ct: 3231. СМЗ на отговорно пазене					(Контрагенти, Артикули)
     */
    public static function getEntries($mvc, $rec, $isReverse = false)
    {
        $entries = array();
        $sign = 1;
        
        $dRecs = self::getRecs($mvc->getClassId(), $rec->id);

        // Ако е за "Наши артикули"
        $theirs = $ours = array();
        array_walk($dRecs, function($a) use(&$theirs, &$ours){if($a->productType == 'other') {$theirs[] = $a;} else {$ours[] = $a;}});
        $combined = array_values($theirs);

        $ourCombined = array();
        foreach ($ours as $ourRec) {
            if(!array_key_exists($ourRec->productId, $ourCombined)){
                $ourCombined[$ourRec->productId] = (object)array('productId' => $ourRec->productId, 'productType' => 'ours', 'quantity' => 0);
            }

            $signOurs = ($ourRec->type == 'in') ? 1 : -1;
            $ourCombined[$ourRec->productId]->quantity += $signOurs * $ourRec->quantity;
        }

        foreach ($ourCombined as $ourRec1) {
            $clone = clone $ourRec1;
            $clone->type = ($ourRec1->quantity > 0) ? 'in' : 'out';
            $clone->quantity = abs($ourRec1->quantity);
            $combined[] = $clone;
        }

        foreach ($combined as $dRec) {
            $acc323Id = ($dRec->productType == 'ours') ? '3231' : '3232';

            $arr323 = array($acc323Id, array($rec->contragentClassId, $rec->contragentId),
                array('cat_Products', $dRec->productId),
                'quantity' => $sign * $dRec->quantity);

            $arr321 = array('321', array('store_Stores', $rec->storeId),
                array('cat_Products', $dRec->productId),
                'quantity' => $sign * $dRec->quantity);

            if ($dRec->type == 'in') {
                $entry = array('debit' => $arr321, 'credit' => $arr323);
            } else {
                $entry = array('debit' => $arr323, 'credit' => $arr321);
            }

            if($acc323Id == '3232'){
                $amount = round(($dRec->amount ?? 0) * $rec->currencyRate, 2);
                $entry['amount'] = $amount;
            }

            $entries[] = $entry;
        }

        if (acc_Journal::throwErrorsIfFoundWhenTryingToPost()) {
            $oursSend = $oursReceived = $otherSend = $otherReceived = array();
            array_walk($combined, function($a) use (&$oursSend, &$oursReceived, &$otherSend, &$otherReceived){
                if($a->productType == 'ours'){
                    $v = ($a->type == 'in') ? 'oursReceived' : 'oursSend';
                } else {
                    $v = ($a->type == 'in') ? 'otherReceived' : 'otherSend';
                }
                ${"{$v}"}[$a->productId] = $a->productId;
            });

            if(countR($oursSend)){
                $haveOursMetaToSend = cls::get('store_DocumentPackagingDetail')->getExpectedProductMetaProperties('ours', 'send');
                if ($redirectError = deals_Helper::getContoRedirectError($oursSend, $haveOursMetaToSend, 'generic', 'трябва да са складируеми и продаваеми и да не са генерични')) {
                    acc_journal_RejectRedirect::expect(false, $redirectError);
                }
            }

            if(countR($oursReceived)){
                $haveOursMetaToReceive = cls::get('store_DocumentPackagingDetail')->getExpectedProductMetaProperties('ours', 'receive');
                if ($redirectError = deals_Helper::getContoRedirectError($oursReceived, $haveOursMetaToReceive, 'generic', 'трябва да са складируеми и купуваеми и да не са генерични')) {
                    acc_journal_RejectRedirect::expect(false, $redirectError);
                }
            }

            if(countR($otherSend)){
                $haveOtherMetaToSend = cls::get('store_DocumentPackagingDetail')->getExpectedProductMetaProperties('other', 'send');
                if ($redirectError = deals_Helper::getContoRedirectError($otherSend, $haveOtherMetaToSend, 'generic', 'трябва да са складируеми и да не са генерични')) {
                    acc_journal_RejectRedirect::expect(false, $redirectError);
                }
            }

            if(countR($otherReceived)){
                $haveOtherMetaToReceive = cls::get('store_DocumentPackagingDetail')->getExpectedProductMetaProperties('other', 'receive');
                if ($redirectError = deals_Helper::getContoRedirectError($otherReceived, $haveOtherMetaToReceive, 'generic', 'трябва да са складируеми и да не са генерични')) {
                    acc_journal_RejectRedirect::expect(false, $redirectError);
                }
            }
        }

        return $entries;
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $typeVerbal = $row->type;
        $row->type = "<div class='centered'>{$row->type}</div>";
        $row->productId = "<div class='centered'>{$row->type}</div>";

        // Стрелките са като посоката на склада в транспортната линия
        $isIn = (($rec->type ?? null) == 'in');
        $direction = $isIn ? "<span class='green'>&#8656;</span>" : "<span class='red'>&#8658;</span>";
        $direction = ht::createHint($direction, '|*' . $typeVerbal, 'noicon', false, array('aiHint' => $isIn ? 'Receiving' : 'Handover'));
        $row->type = "<div class='centered'>{$direction}</div>";
    }


    /**
     * Добавя бутони към тулбара
     *
     * @param core_Toolbar $toolbar
     * @param core_Master $mvc
     * @param int $documentId
     */
    public static function addBtnsToToolbar(&$toolbar, $mvc, $documentId)
    {
        if (store_DocumentPackagingDetail::haveRightFor('add', (object)array('documentClassId' => $mvc->getClassId(), 'documentId' => $documentId))) {
            $toolbar->addBtn('Отг.пазене: ПРЕДАВАНЕ', array('store_DocumentPackagingDetail', 'add', 'documentClassId' => $mvc->getClassId(), 'documentId' => $documentId, 'type' => 'out', 'ret_url' => true), null, 'title=Отговорно пазене: предаване КЪМ Контрагент,ef_icon=img/16/lorry_add.png,row=2');
            $toolbar->addBtn('Отг.пазене: ПРИЕМАНЕ', array('store_DocumentPackagingDetail', 'add', 'documentClassId' => $mvc->getClassId(), 'documentId' => $documentId, 'type' => 'in', 'ret_url' => true), null, 'title=Отговорно пазене: приемане ОТ Контрагент,ef_icon=img/16/lorry_add.png,row=2');
        }
    }


    /**
     * Вариантите за добавяне на ред, както бутоните в документа
     *
     * @param int $masterId
     *
     * @return array
     */
    public function getCreateVariants_($masterId)
    {
        return array(
            'out' => array('title' => 'Отг.пазене: ПРЕДАВАНЕ', 'params' => array('type' => 'out')),
            'in' => array('title' => 'Отг.пазене: ПРИЕМАНЕ', 'params' => array('type' => 'in')),
        );
    }
}
