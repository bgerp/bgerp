<?php


/**
 * Абстрактен клас за наследяване от класове сделки
 *
 *
 * @category  bgerp
 * @package   deals
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
abstract class deals_DealMaster extends deals_DealBase
{
    /**
     * Масив с вербалните имена при избора на контиращи операции за покупки/продажби
     */
    private static $contoMap = array(
        'sales' => array('pay' => 'Прието плащане в брой в каса ',
            'ship' => 'Експедиране на артикули от склад ',
            'service' => 'Изпълнение на услуги'),
        
        'purchase' => array('pay' => 'Направено плащане в брой от каса ',
            'ship' => 'Заприхождаване на артикули в склад ',
            'service' => 'Приемане на услуги')
    );
    
    
    /**
     * На кой ред в тулбара да се показва бутона за принтиране
     */
    public $printBtnToolbarRow = 1;
    
    
    /**
     * Как се казва полето в което е избран склада
     */
    public $storeFieldName = 'shipmentStoreId';


    /**
     * Клас на оферта
     */
    protected $quotationClass;


    /**
     * Поле за търсене по потребител
     */
    public $filterFieldUsers = 'dealerId';
    
    
    /**
     * Не искаме документа да се кеширва в нишката
     */
    public $preventCache = true;
    
    
    /**
     * Полета, които при клониране да не са попълнени
     *
     * @see plg_Clone
     */
    public $fieldsNotToClone = 'valior,contoActions,amountDelivered,amountBl,amountPaid,amountInvoiced,amountInvoicedDownpayment,amountInvoicedDownpaymentToDeduct,sharedViews,closedDocuments,paymentState,deliveryTime,currencyRate,currencyManualRate,contragentClassId,contragentId,state,deliveryTermTime,closedOn,visiblePricesByAllInThread,closeWith,additionalConditions,haveVatCreditProducts';
    
    
    /**
     * Кои ключове да се тракват, кога за последно са използвани
     */
    public $lastUsedKeys = 'deliveryTermId,paymentMethodId,vatExceptionId';
    
    
    /**
     * Дефолтен брой копия при печат
     *
     * @var int
     */
    public $defaultCopiesOnPrint = 2;


    /**
     *  При преминаването в кои състояния ще се обновяват планираните складови наличностти
     */
    public $updatePlannedStockOnChangeStates = array('pending', 'active', 'stopped');


    /**
     * Дата на очакване
     */
    public $termDateFld = 'deliveryTime';


    /**
     * Дали в лист изгледа да се показва полето за филтър по състояние
     * @param bool
     * @see acc_plg_DocumentSummary
     */
    public $filterAllowState = false;


    /**
     * Кое поле ще се оказва за подредбата на детайла
     */
    public $detailOrderByField = 'detailOrderBy';


    /**
     * Работен кеш
     */
    protected static $logisticDataCache = array('cData' => array(), 'locationId' => array(), 'countryId' => array());


    /**
     * Да се проверява ли избраната валута преди активиране
     */
    public $checkCurrencyWhenConto = true;


    /**
     * Поле за валутен курс
     */
    public $rateFldName = 'currencyRate';


    /**
     * Извиква се след описанието на модела
     *
     * @param core_Mvc $mvc
     */
    public static function on_AfterDescription(core_Master &$mvc)
    {
        if (empty($mvc->fields['contoActions'])) {
            $mvc->FLD('contoActions', 'set(activate,pay,ship)', 'input=none,notNull,default=activate');
        }
        $mvc->FLD('overdueAmountPerDays', 'double(decimals=2)', 'input=none');
        $mvc->FLD('overdueAmount', 'double', 'input=none');
    }


    /**
     * Какво е платежното състояние на сделката
     *
     * @param stdClass $rec - ид или запис
     * @param null|bgerp_iface_DealAggregator $aggregator
     * @return string
     */
    public function getPaymentState(&$rec, $aggregator = null, &$explained = null)
    {
        $rec = $this->fetchRec($rec);

        // Ако имаме доставено или платено. Салдото може да е празно - при
        // сделка без движения се приема за нула (@see долу толеранса)
        $amountBl = round($rec->amountBl ?? 0, 4);
        $today = dt::today();
        $todayTimestamp = strtotime($today);
        $overdueToleranceAmount = deals_Setup::get('OVERDUE_TOLERANCE_AMOUNT');

        $explained = "Баланс <b>{$amountBl}</b>; Днес {$today}<br />";
        // Ако имаме фактури към сделката (обединената не ги чете - просрочието е в обединяващата)
        $invoices = !empty($rec->closeWith) ? array() : deals_Helper::getInvoicePayments($rec->threadId, null, false);
        $countInvoices = countR($invoices);
        $explained .= "Брой фактури: <b>{$countInvoices}</b>" . "<br />";

        // Обединената сделка се плаща в обединяващата - просрочието се гледа само там
        if (!empty($rec->closeWith)) {
            $explained .= "Обединена в друга сделка - без просрочие<br />";
        } elseif ($countInvoices) {
            $baseCurrencyCode = acc_Periods::getBaseCurrencyCode($rec->valior);
            $overdueAmount = $overdueAmountPerDays = 0;
            $overdueAddDays = deals_Setup::get('ADD_DAYS_TO_DUE_DATE_FOR_OVERDUE');

            // Всички ф-ри с отнесените плащания към тях
            foreach ($invoices as $invRec){
                $dueDate = dt::addDays($overdueAddDays, $invRec->dueDate, false);

                $explained .= "Фактура: {$invRec->containerId} / Срок: {$dueDate}<br />";
                // Ако крайния им срок е в миналото и има НЕПЛАТЕНО
                if(strtotime($dueDate) < $todayTimestamp){
                    $explained .= " e по-малко от сега<br />";
                    // Във валутата на сделката - по нейния курс, иначе при друг курс на фактурата просрочието не съвпада с неплатеното
                    if (($invRec->currencyId ?? null) == $rec->currencyId && !empty($rec->currencyRate)) {
                        $diff = round(($invRec->amount - $invRec->payout) * $rec->currencyRate, 2);
                    } else {
                        $diff = round(($invRec->amount - $invRec->payout) * $invRec->rate, 2);
                        $diff = deals_Helper::getSmartBaseCurrency($diff, $invRec->date, $rec->valior);
                    }
                    $explained .= " Неплатено({$invRec->containerId}) :{$diff} {$baseCurrencyCode} (сметнато от " . round($invRec->amount * $invRec->rate, 2) . " минус " . round($invRec->payout * $invRec->rate, 2) ." {$invRec->currencyId})<br />";
                    if(round($diff, 2) > 0){
                        $explained .= " е над нула<br />";

                        // Сумира се неплатеното на всички ф-ри и се смятат леводните просрочие
                        $overdueAmount += $diff;
                        $overdueAmountPerDays += $diff * dt::daysBetween($today, $dueDate);
                    }
                }
            }

            // Ако има просрочена сума и тя е извън допустимия толеранс - значи е просрочена
            $overdueAmount = round($overdueAmount, 2);
            $explained .= " Общо просрочено: " . abs($overdueAmount) . " / Допустимо: {$overdueToleranceAmount}<br />";
            if ((abs($overdueAmount) > $overdueToleranceAmount)) {
                $rec->overdueAmountPerDays = $overdueAmountPerDays;
                $rec->overdueAmount = $overdueAmount;

                $explained .= " Е ПРОСРОЧЕНА<br />";
                return 'overdue';
            }
        } else {
            $explained .= "НЯМА фактури<br />";

            // Ако няма фактури, гледаме имали платежен план
            $aggregateDealInfo = !isset($aggregator) ? $this->getAggregateDealInfo($rec->id) : $aggregator;

            $proformaValior = null;
            $methodId = $aggregateDealInfo->get('paymentMethodId');
            $invoiceDate = $aggregateDealInfo->get('invoicedValior');
            $shippedValior = $aggregateDealInfo->get('shippedValior');
            $agreedValior = $aggregateDealInfo->get('agreedValior');

            // Извличане на най-малката дата на проформата (ако няма дата на ф-не или дата на доставка)
            if($this instanceof sales_Sales){
                if(empty($invoiceDate) && empty($shippedValior)){
                    $proformaDates = array();
                    $pQuery = sales_Proformas::getQuery();
                    $pQuery->where("#threadId = {$rec->threadId}");
                    $pQuery->show('date,dueDate');
                    while($pRec = $pQuery->fetch()){
                        $proformaDates[] = !empty($pRec->dueDate) ? $pRec->dueDate : $pRec->date;
                    }
                    $proformaValior = countR($proformaDates) ? min($proformaDates) : null;
                    $explained .= "Проформи " . countR($proformaDates) . "<br />";
                }
            }

            $date = $date ?? $invoiceDate ?? $shippedValior ?? $proformaValior ?? $agreedValior;

            // Ако няма дефолтен начин на плащане се търси такъв
            if(empty($methodId)){
                $condSysId = ($this instanceof sales_Sales) ? 'paymentMethodSale' : 'paymentMethodPurchase';
                $methodId = cond_Parameters::getParameter($rec->contragentClassId, $rec->contragentId, $condSysId);
            }

            if(empty($methodId)) {
                $methodId = deals_Setup::get('OVERDUE_DEFAULT_PAYMENT_METHOD');
            }

            if (!empty($methodId)) {

                // За дата на платежния план приемаме първата фактура, ако няма първото експедиране, ако няма вальора на договора
                $plan = cond_PaymentMethods::getPaymentPlan($methodId, $aggregateDealInfo->get('amount'), $date);

                $explained .= "Ще се гледа от платежния метод {$methodId}<br />";
                // Проверяваме дали сделката е просрочена по платежния си план
                $diff = $rec->amountDelivered - $rec->amountPaid;
                $explained .= "Неплатено {$diff} ({$rec->amountDelivered} минус {$rec->amountPaid})<br />";

                if (abs(round($diff, 2)) > abs($overdueToleranceAmount)) {
                    if (cond_PaymentMethods::isOverdue($plan, $diff, $overdueOn)) {
                        $explained .= "E ПРОСРОЧЕНА по платежен план на {$overdueOn}<br />";

                        $rec->overdueAmount = $diff;
                        $rec->overdueAmountPerDays = $rec->overdueAmount * dt::daysBetween($today, $overdueOn);

                        return 'overdue';
                    }
                }
            }
        }

        $explained .= "Няма просрочие<br />";

        // Ако салдото е в рамките на толеранса приемаме че е 0
        $tolerancePercent = deals_Setup::get('BALANCE_TOLERANCE');
        $tolerance = $rec->amountDelivered * $tolerancePercent;
        if (abs($amountBl) <= abs($tolerance)) {
            $amountBl = 0;
        }
        
        // Правим проверка дали е платена сделката
        $rec->overdueAmount = $rec->overdueAmountPerDays = null;
        if ($this instanceof sales_Sales) {
            if ($amountBl <= 0) {
                
                return 'paid';
            }
        } elseif ($this instanceof purchase_Purchases) {
            if ($amountBl >= 0) {
                
                return 'paid';
            }
        }
        
        return 'pending';
    }
    
    
    /**
     * Задължителни полета на модела
     */
    protected static function setDealFields($mvc)
    {
        setPartIfNot($mvc, 'dealerRolesList', 'powerUser');
        setPartIfNot($mvc, 'dealerRolesForAll', $mvc->dealerRolesList);
        $dealerRolesList = implode('|', arr::make($mvc->dealerRolesList, true));
        $dealerRolesForAll = implode('|', arr::make($mvc->dealerRolesForAll, true));
        
        $mvc->FLD('valior', 'date', 'caption=Дата');
        $mvc->FLD('reff', 'varchar(255)', 'caption=Ваш реф.,class=contactData,after=valior');
        
        // Стойности
        $mvc->FLD('amountDeal', 'double(decimals=2)', 'caption=Стойности->Поръч.,hint=Поръчано,input=none');
        $mvc->FLD('amountDelivered', 'double(decimals=2)', 'caption=Стойности->Дост.,hint=Доставено,input=none');
        $mvc->FLD('amountBl', 'double(decimals=2)', 'caption=Стойности->Крайно салдо,input=none');
        $mvc->FLD('amountPaid', 'double(decimals=2)', 'caption=Стойности->Плат.,hint=Платено,input=none');
        $mvc->FLD('amountInvoiced', 'double(decimals=2)', 'caption=Стойности->Факт.,hint=Фактурирано,input=none');

        $mvc->FLD('amountInvoicedDownpayment', 'double(decimals=2)', 'caption=Аванс->Факт.,hint=Фактуриран аванс,input=none');
        $mvc->FLD('amountInvoicedDownpaymentToDeduct', 'double(decimals=2)', 'caption=Аванс->Остав.,hint=Аванс за приспадане,input=none');
        
        $mvc->FLD('amountVat', 'double(decimals=2)', 'input=none');
        $mvc->FLD('amountDiscount', 'double(decimals=2)', 'input=none');
        
        // Контрагент
        $mvc->FLD('contragentClassId', 'class(interface=crm_ContragentAccRegIntf)', 'input=hidden,caption=Клиент');
        $mvc->FLD('contragentId', 'int', 'input=hidden');
        
        // Артикули
		$mvc->FLD('detailOrderBy', 'enum(auto=Автоматично,creation=Ред на създаване,code=Код,reff=Ваш №)', 'caption=Артикули->Подреждане по,notNull,value=auto');
        		
		// Доставка
        $mvc->FLD('deliveryTermId', 'key(mvc=cond_DeliveryTerms,select=codeName,allowEmpty)', 'caption=Доставка->Условие,notChangeableByContractor,removeAndRefreshForm=deliveryLocationId|deliveryAdress|deliveryData|deliveryCalcTransport|courierApi,silent');
        $mvc->FLD('deliveryLocationId', 'key2(mvc=crm_Locations,select=title,selectSource=crm_Locations::getSelectOptions,forceAjax,allowEmpty)', 'caption=Доставка->До,silent,class=contactData w50,silent,removeAndRefreshForm=deliveryInfo');
        $mvc->FLD('deliveryAdress', 'varchar', 'caption=Доставка->Място,notChangeableByContractor');
        $mvc->FLD('deliveryTime', 'datetime', 'caption=Доставка->Срок до,notChangeableByContractor');
        $mvc->FLD('deliveryTermTime', 'time(uom=days,suggestions=1 ден|5 дни|10 дни|1 седмица|2 седмици|1 месец)', 'caption=Доставка->Срок дни,after=deliveryTime,notChangeableByContractor');
        $mvc->FLD('deliveryData', 'blob(serialize, compress)', 'input=none');
        $mvc->FLD('shipmentStoreId', 'key(mvc=store_Stores,select=name,allowEmpty)', 'caption=Доставка->От склад,notChangeableByContractor');
        $mvc->FLD('oneTimeDelivery', 'enum(yes=Да,no=Не)', 'caption=Доставка->Еднократно,maxRadio=2,notChangeableByContractor,notNull,value=no,hint=Изберете Да само при уговорка за една обща доставка. Без такава уговорка оставете Не – разрешени са частични доставки.');
        $mvc->FLD('paymentMethodId', 'key(mvc=cond_PaymentMethods,select=title,allowEmpty)', 'caption=Плащане->Метод,notChangeableByContractor,removeAndRefreshForm=paymentType,silent');
        $mvc->FLD('paymentType', 'enum(,cash=В брой,bank=По банков път,intercept=С прихващане,card=С карта,factoring=Факторинг,postal=Пощенски паричен превод,none=Без плащане)', 'caption=Плащане->Начин');
        $mvc->FLD('currencyId', 'customKey(mvc=currency_Currencies,key=code,select=code)', 'caption=Плащане->Валута,removeAndRefreshForm=currencyRate|currencyManualRate,notChangeableByContractor,silent');
        $mvc->FLD('currencyRate', 'double(decimals=5)', 'caption=Плащане->Курс,input=hidden');
        $mvc->FLD('currencyManualRate', 'double(decimals=5)', 'caption=Плащане->Курс,input=hidden');

        $mvc->FLD('caseId', 'key(mvc=cash_Cases,select=name,allowEmpty)', 'caption=Плащане->Каса,notChangeableByContractor');
        
        // Наш персонал
        $mvc->FLD('initiatorId', 'user(roles=user,allowEmpty,rolesForAll=sales|ceo)', 'caption=Наш персонал->Инициатор,notChangeableByContractor');
        $mvc->FLD('dealerId', "user(rolesForAll={$dealerRolesForAll},allowEmpty,roles={$dealerRolesList})", 'caption=Наш персонал->Търговец,notChangeableByContractor');
        
        // Допълнително
        $mvc->FLD('chargeVat', 'enum(separate=Отделен ред за ДДС, yes=Включено ДДС в цените, exempt=Освободено от ДДС, no=Без начисляване на ДДС)', 'caption=Допълнително->ДДС,notChangeableByContractor,silent');
        $mvc->FLD('vatExceptionId', 'key(mvc=cond_VatExceptions,select=title,allowEmpty)', 'caption=Допълнително->ДДС изключение,silent');

        $mvc->FLD('makeInvoice', 'enum(yes=Да,no=Не)', 'caption=Допълнително->Фактуриране,maxRadio=2,columns=2,notChangeableByContractor');
        // Без компресия - EDI импортите търсят сделката с LIKE по полето
        $mvc->FLD('note', 'richtext(rows=4,bucket=Notes,compress=no)', 'caption=Допълнително->Условия,notChangeableByContractor', array('attr' => array('rows' => 3)));
        $mvc->FLD('username', 'varchar', 'caption=Допълнително->Съставил');
        $mvc->FLD('additionalConditions', 'blob(serialize, compress)', 'caption=Допълнително->Условия (Кеширани),notChangeableByContractor,input=none');
        $mvc->FLD(
            'state',
                'enum(draft=Чернова, active=Активиран, rejected=Оттеглен, closed=Затворен, pending=Заявка,stopped=Спряно)',
                'caption=Статус, input=none'
        );
        
        $mvc->FLD('paymentState', 'enum(pending=Очаква се||Expected,overdue=Просрочено,paid=Няма,repaid=Издължено)', 'caption=Плащане->Чакащо, input=none,notNull,value=paid');
        $mvc->FLD('productIdWithBiggestAmount', 'varchar', 'caption=Артикул с най-голяма стойност, input=none');

        $mvc->setDbIndex('state');
        $mvc->setDbIndex('dealerId');
        $mvc->setDbIndex('valior');
        $mvc->setDbIndex('modifiedOn');
        $mvc->setDbIndex('contragentId,contragentClassId');
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $form->setField('deliveryAdress', array('placeholder' => '|Държава|*, |Пощенски код|*'));
        $rec = $form->rec;
        $form->setFieldTypeParams('deliveryTime', array('defaultTime' => trans_Setup::get('END_WORK_TIME')));
        $form->setDefault('chargeVat', $mvc->getDefaultChargeVat($rec));
        $form->setDefault('shipmentStoreId', $mvc->getDefaultShipmentStoreId($rec));

        if(!$mvc->isOwnCompanyVatRegistered($rec)) {
            $form->setField('chargeVat', 'hint="Моята фирма" не е регистрирана по ДДС');
            $form->rec->chargeVat = 'no';
            $form->setReadOnly('chargeVat');
        }

        $defaultMakeInvoice = 'yes';
        if($mvc instanceof purchase_Purchases){
            $ContragentClass = cls::get($rec->contragentClassId);
            if($ContragentClass instanceof crm_Persons){
                $defaultMakeInvoice = $ContragentClass->shouldChargeVat($rec->contragentId, $mvc) ? 'yes' : 'no';
            }
        }
        $form->setDefault('makeInvoice', $defaultMakeInvoice);
        if(($data->action ?? null) == 'clone'){
            $form->rec->_isBeingCloned = true;
        }

        // Поле за избор на локация - само локациите на контрагента по сделката
        if (!$form->getFieldTypeParam('deliveryLocationId', 'isReadOnly')) {
            $form->setFieldTypeParams('deliveryLocationId', array('contragentClass' => $rec->contragentClassId, 'contragentId' => $rec->contragentId));
        }
        
        if (isset($rec->paymentMethodId) && (!isset($rec->id) || $form->cmd == 'refresh')) {
            $type = cond_PaymentMethods::fetchField($rec->paymentMethodId, 'type');
            $form->setDefault('paymentType', $type);
        }
        
        if (!empty($rec->id)) {

            // Не може да се сменя ДДС-то ако има вече детайли
            $Detail = $mvc->mainDetail;
            if ($mvc->$Detail->fetch("#{$mvc->{$Detail}->masterKey} = {$rec->id}")) {
                foreach (array('chargeVat', 'currencyId', 'deliveryTermId', 'vatExceptionId') as $fld) {
                    $readOnlyVal = $rec->{$fld} ?? $mvc->fetchField($rec->id, $fld);
                    if(($data->action ?? null) == 'clone' && !isset($readOnlyVal)) continue;

                    $form->setReadOnly($fld, $rec->{$fld} ?? $readOnlyVal);
                }
            }
        }
        
        $form->setField('sharedUsers', 'input=none');

        if(($data->action ?? null) != 'changefields'){
            $form->input('deliveryTermId');
            if(isset($rec->deliveryTermId)){
                cond_DeliveryTerms::prepareDocumentForm($rec->deliveryTermId, $form, $mvc);
            }
        }

        if(!in_array($form->rec->chargeVat, array('yes', 'separate'))){
            if($form->getField('haveVatCreditProducts', false)){
                $form->setDefault('haveVatCreditProducts', 'yes');
                $form->setField('haveVatCreditProducts', 'input=hidden');
            }
        }
    }
    
    
    /**
     * Дали да се начислява ДДС
     */
    public function getDefaultChargeVat($rec)
    {
        // Ako "Моята фирма" е без ДДС номер - без начисляване
        if(!$this->isOwnCompanyVatRegistered($rec)) return 'no';

        // После се търси по приоритет
        foreach (array('clientCondition', 'lastDocUser', 'lastDoc') as $strategy){
            $chargeVat = cond_plg_DefaultValues::getDefValueByStrategy($this, $rec, 'chargeVat', $strategy);
            if(!empty($chargeVat)) return $chargeVat;
        }

        return deals_Helper::getDefaultChargeVat($this, $rec);
    }
    
    
    /**
     * Обновява данни в мастъра
     *
     * @param int $id първичен ключ на статия
     *
     * @return int $id ид-то на обновения запис
     */
    public function updateMaster_($id)
    {
        $rec = $this->fetchRec($id);
        
        $Detail = cls::get($this->mainDetail);
        $query = $Detail->getQuery();
        $query->where("#{$Detail->masterKey} = '{$rec->id}'");
        $recs = $query->fetchAll();
        
        deals_Helper::fillRecs($this, $recs, $rec);

        // ДДС-то е отделно amountDeal  е сумата без ддс + ддс-то, иначе самата сума си е с включено ддс
        if (isset($this->_total)) {
            $amountDeal = ($rec->chargeVat == 'separate') ? $this->_total->amount + $this->_total->vat : $this->_total->amount;
            $amountDeal -= $this->_total->discount;
            $rec->amountDeal = $amountDeal * $rec->currencyRate;
            $rec->amountVat = $this->_total->vat * $rec->currencyRate;
            $rec->amountDiscount = $this->_total->discount * $rec->currencyRate;
        } else {
            $rec->amountDeal = 0;
            $rec->amountVat = 0;
            $rec->amountDiscount = 0;
        }
        $rec->productIdWithBiggestAmount = $this->findProductIdWithBiggestAmount($rec);
        
        $this->invoke('BeforeUpdatedMaster', array(&$rec));

        return $this->save($rec);
    }
    
    
    /**
     * Какво се сравнява с прага на правилата за одобрение
     *
     * @see doc_ApprovalIntf
     */
    public function getApprovalMeasure_()
    {
        return (object) array('caption' => 'Сума без ДДС', 'unit' => acc_Periods::getBaseCurrencyCode());
    }


    /**
     * Сумата на сделката без ДДС в основната валута към днес
     *
     * @see doc_ApprovalIntf
     */
    public function getApprovalValue_($rec)
    {
        $rec = $this->fetchRec($rec);
        $amount = ($rec->amountDeal ?? 0) - ($rec->amountVat ?? 0);
        $valior = !empty($rec->valior) ? $rec->valior : dt::today();

        return round(deals_Helper::getSmartBaseCurrency($amount, $valior), 2);
    }


    /**
     * Избраните при активиране бързи действия, които ще се изпълнят при одобрението
     *
     * @see doc_ApprovalIntf
     */
    public function getApprovalNote_($rec)
    {
        $rec = $this->fetchRec($rec);
        $actions = type_Set::toArray($rec->contoActions ?? null);
        $opt = ($this instanceof sales_Sales) ? self::$contoMap['sales'] : self::$contoMap['purchase'];

        $res = array();
        if (isset($actions['ship'])) {
            $res[] = !empty($rec->shipmentStoreId) ? tr($opt['ship']) . '"' . store_Stores::getTitleById($rec->shipmentStoreId) . '"' : tr($opt['service']);
        }
        if (isset($actions['pay']) && !empty($rec->caseId)) {
            $res[] = tr($opt['pay']) . '"' . cash_Cases::getTitleById($rec->caseId) . '"';
        }

        return countR($res) ? implode(', ', $res) : null;
    }


    /**
     * Връща разбираемо за човека заглавие, отговарящо на записа
     */
    public static function getRecTitle($rec, $escaped = true)
    {
        $mvc = cls::get(get_called_class());
        
        $rec = static::fetchRec($rec);
        
        $abbr = $mvc->abbr;
        $abbr[0] = strtoupper($abbr[0]);

        $titleArr = array();
        $titleArr[] = "{$abbr}{$rec->id}";
        if(!Mode::is('documentPortalShortName')) {
            if (isset($rec->contragentClassId, $rec->contragentId)) {
                $crm = cls::get($rec->contragentClassId);
                $cRec = $crm->getContragentData($rec->contragentId, $rec->activatedOn);
                $contragent = str::limitLen(($cRec->person ?? null) ?: ($cRec->company ?? null), 16);
            } else {
                $contragent = tr('Проблем при показването');
            }

            if ($escaped) {
                $contragent = type_Varchar::escape($contragent);
            }
            $titleArr[] = $contragent;
        }

        // Показване и на артикула с най-голяма стойност в продажбата
        if (!empty($rec->reff)) {
            $titleArr[] = $rec->reff;
        } elseif (isset($rec->productIdWithBiggestAmount)) {
            $length = sales_Setup::get('PROD_NAME_LENGTH');
            $pName = mb_substr(type_Varchar::escape($rec->productIdWithBiggestAmount), 0, $length);
            $titleArr[] = $pName;
        }
        $title = implode('/', $titleArr);

        return $title;
    }
    
    
    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     *
     * @param core_Mvc  $mvc
     * @param core_Form $form
     */
    public static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) return;
        $rec = &$form->rec;

        if(core_Users::isContractor()){
            if(!empty($rec->valior) && $rec->valior < dt::today()){
                $form->setError('valior', 'Вальорът не може да е в миналото|*!');
            }
        }

        // Еднократна доставка не може да се включи, ако вече има няколко доставки
        if (!empty($rec->id) && ($rec->oneTimeDelivery ?? null) == 'yes') {
            $threadId = $rec->threadId ?? $mvc->fetchField($rec->id, 'threadId', false);
            if ($error = deals_Helper::getSingleDeliveryError($threadId, null, true)) {
                $form->setError('oneTimeDelivery', '|*' . $error);
            }
        }

        if(!empty($rec->currencyManualRate) && acc_Periods::getBaseCurrencyCode($rec->valior) == $rec->currencyId && $rec->currencyManualRate != 1){
            $form->setError('currencyManualRate', "Валутата е основна за периода и курсът ѝ не може да е различен от|* 1|*!");
        }

        // Какъв е новия курс
        $rec->_newCurrencyRate = currency_CurrencyRates::getRate($rec->valior, $rec->currencyId, null);
        if(!empty($rec->currencyManualRate)){
            if ($msg = currency_CurrencyRates::hasDeviation($rec->currencyManualRate, $rec->valior, $rec->currencyId, null)) {
                $form->setWarning('currencyManualRate', $msg);
            }
            $rec->_newCurrencyRate = $rec->currencyManualRate;
        }

        if(empty($rec->id)){
            $rec->currencyRate = $rec->_newCurrencyRate;
        }

        if (isset($rec->deliveryTermTime, $rec->deliveryTime)) {
            $form->setError('deliveryTime,deliveryTermTime', 'Трябва да е избран само един срок на доставка');
        }

        // Избрания ДДС режим съответства ли на дефолтния
        $defVat = deals_Helper::getDefaultChargeVat($mvc, $rec, $mvc->getFieldParam('chargeVat', 'salecondSysId'));
        if ($vatWarning = deals_Helper::getVatWarning($defVat, $rec->chargeVat)) {
            $isCurrencyReadOnly = $form->getFieldTypeParam('currencyId', 'isReadOnly');
            if(!$isCurrencyReadOnly){
                $form->setWarning('chargeVat', $vatWarning);
            }
        }

        $defPaymentId = cond_Parameters::getParameter($rec->contragentClassId, $rec->contragentId, $mvc->getFieldParam('paymentMethodId', 'salecondSysId'));
        if (!empty($rec->_isBeingCloned) && !empty($defPaymentId)) {
            if($rec->paymentMethodId != $defPaymentId){
                $form->setWarning('paymentMethodId', 'Методът на плащане се различава от дефолтния в търговските условия на контрагента|*: <b>' . cond_PaymentMethods::getTitleById($defPaymentId) . "</b>");
            }
        }

        // Ако е избран начин на плащане "Без плащане", а методът на плащане сочи друг вид - предупреждение
        if ($rec->paymentType == 'none' && !empty($rec->paymentMethodId)) {
            $methodType = cond_PaymentMethods::fetchField($rec->paymentMethodId, 'type');
            if (!empty($methodType) && $methodType != 'none') {
                $form->setWarning('paymentType', 'Избраният метод на плащане|* "' . cond_PaymentMethods::getTitleById($rec->paymentMethodId) . '" |сочи различен вид плащане от избрания|*');
            }
        }

        // Избраната валута съответства ли на дефолтната
        $defCurrency = cls::get($rec->contragentClassId)->getDefaultCurrencyId($rec->contragentId);
        $currencyState = currency_Currencies::fetchField("#code = '{$defCurrency}'", 'state');
        $isCurrencyReadOnly = $form->getFieldTypeParam('currencyId', 'isReadOnly');
        if ($defCurrency != $rec->currencyId && $currencyState == 'active' && !$isCurrencyReadOnly && !haveRole('debug')) {
            $form->setWarning('currencyId', "Избрана e различна валута от очакваната|* <b>{$defCurrency}</b>");
        }

        $currencyError = null;
        if(!currency_Currencies::checkCurrency($rec->currencyId, $rec->valior, $currencyError)){
            $form->setError('currencyId', $currencyError);
        }

        if ($rec->reff === '') {
            $rec->reff = null;
        }
        
        // Проверка за валидност на адресите
        if (!empty($rec->deliveryLocationId) && !empty($rec->deliveryAdress)) {
            $form->setError('deliveryLocationId,deliveryAdress', 'Не може двете полета да са едновременно попълнени');
        } elseif (!empty($rec->deliveryAdress)) {
            if ($form->getFieldTypeParam('deliveryAdress', 'isReadOnly') !== true) {
                if (!drdata_Address::parsePlace($rec->deliveryAdress)) {
                    $form->setError('deliveryAdress', 'Мястото трябва да съдържа държава и пощенски код');
                }
            }
        }
        
        // При „Промяна“ полетата на доставката не са във формата и иначе ще се изтрият данните ѝ (напр. офисът)
        if(isset($rec->deliveryTermId) && empty($rec->__isBeingChanged)){
            cond_DeliveryTerms::inputDocumentForm($rec->deliveryTermId, $form, $mvc);
        }

        if(empty($rec->id)) {
            if($mvc->setErrorIfDeliveryTimeIsNotSet($rec)){
                $form->setError('deliveryTime,deliveryTermTime', 'Не е посочено време/дата на доставка');
            }
        }
    }
    
    
    /**
     * Връща опциите за филтър на сделките
     * 
     * @param stdClass $data
     * 
     * @return array $options
     */
    protected function getListFilterTypeOptions_($data)
    {
        $options = arr::make('all=Всички,
                           active=Активни,
                          pending=Заявки,
                  pendingApproval=Чакащи одобрение,
                            draft=Чернови,
                           closed=Приключени,
                         clAndAct=Активни+Приключени,
         draftAndPendingAndActive=Активни+Заявки+Чернови,
                         invoiced=Фактурирани,
                      notInvoiced=Нефактурирани,
                notInvoicedActive=Активни и нефактурирани,
                        noInvoice=Без фактуриране,
                  noActiveInvoice=Активни "Без фактуриране",
                             paid=Платени,
                           unpaid=Неплатени,
                  expectedPayment=С чакащо плащане,
                          overdue=Просрочени (всички),
                    overdueAndAct=Просрочени и активни,
                 overdueAndClosed=Просрочени и приключени,
                        delivered=Доставени,
                      undelivered=Недоставени,
                 paidnotdelivered=Платени и недоставени,
       invoiceDownpaymentToDeduct=С аванс за приспадане,
                       unionDeals=Обединяващи сделки,
                    notUnionDeals=Без обединяващи сделки,
                       closedWith=Обединени (приключени с други) сделки,
                    notClosedWith=Без обединени сделки,
                          stopped=Спрени,
                      fastPayment=Платено веднага,
                     fastDelivery=Доставено веднага,
                         fastBoth=Платено и доставено веднага');
    
        return $options;
    }
    
    
    /**
     * Филтър на заявката по-избрания тип
     * 
     * @param string $option
     * @param core_Query $query
     * 
     * @return void
     */
    protected function filterListFilterByOption_($option, &$query)
    {
        $whereCnt = countR($query->where);

        switch ($option) {
            case 'clAndAct':
                $query->where("#state = 'active' OR #state = 'closed'");
                break;
            case 'all':
                break;
            case 'pending':
                $query->where("#state = 'pending'");
                break;
            case 'pendingApproval':
                $rQuery = doc_ApprovalRequests::getQuery();
                $rQuery->where(array("#state = 'waiting' AND #docClassId = [#1#]", $this->getClassId()));
                $rQuery->show('containerId');
                $containerIds = arr::extractValuesFromArray($rQuery->fetchAll(), 'containerId');
                $query->where("#state = 'pending'");
                if (countR($containerIds)) {
                    $query->in('containerId', $containerIds);
                } else {
                    $query->where('1 = 0');
                }
                break;
            case 'draftAndPendingAndActive':
                $query->where("#state IN ('draft', 'pending', 'active')");
                // Комбинацията изключва оттеглените, които се добавят след switch.
                return;
            case 'draft':
                $query->where("#state = 'draft'");
                break;
            case 'active':
                $query->where("#state = 'active'");
                break;
            case 'closed':
                $query->where("#state = 'closed'");
                break;
            case 'stopped':
                $query->where("#state = 'stopped'");
                break;
            case 'expectedPayment':
                $query->where("#paymentState = 'pending' AND #state IN ('active', 'closed')");
                $query->XPR(
                    'amountToPay',
                    'double',
                    'ROUND((COALESCE(#amountDelivered, 0) - COALESCE(#amountPaid, 0)) / ' .
                    '(CASE WHEN COALESCE(#valior, CURDATE()) < "2026-01-01" THEN 1.95583 ELSE 1 END), 2)'
                );
                $query->orderBy('amountToPay', 'DESC', 1);
                break;
            case 'paid':
                $query->where("#paymentState IN ('paid', 'repaid')");
                $query->where("#state IN ('active', 'closed')");
                break;
            case 'invoiced':
                $query->where('#invRound >= #deliveredRound AND #invRound >= 0.05');
                $query->where("#state IN ('active', 'closed')");
                break;
            case 'notInvoiced':
                $query->where("#makeInvoice = 'yes' AND (#deliveredRound - #invRound) > 0.05");
                $query->where("#state IN ('active', 'closed')");
                break;
            case 'notInvoicedActive':
                $query->where("#makeInvoice = 'yes' AND (#deliveredRound - #invRound) > 0.05 AND #state = 'active'");
                break;
            case 'noActiveInvoice':
                $query->where("#makeInvoice = 'no' AND #state = 'active'");
                break;
            case 'noInvoice':
                $query->where("#makeInvoice = 'no'");
                $query->where("#state = 'active' OR #state = 'closed'");
                break;
            case 'invoiceDownpaymentToDeduct':
                $query->where('#invoicedDownpaymentToDeductRound > 0.01');
                $query->where("#state IN ('active', 'closed')");
                break;
            case 'overdue':
                $query->where("#paymentState = 'overdue'");
                break;
            case 'overdueAndAct':
                $query->where("#paymentState = 'overdue'");
                $query->where("#state = 'active'");
                break;
            case 'overdueAndClosed':
                $query->where("#paymentState = 'overdue'");
                $query->where("#state = 'closed'");
                break;
            case 'delivered':
                $query->where('#deliveredRound >= #dealRound');
                $query->where("#state IN ('active', 'closed')");
                break;
            case 'undelivered':
                $query->where('#deliveredRound < #dealRound OR #deliveredRound IS NULL');
                $query->where("#state = 'active'");
                break;
            case 'paidnotdelivered':
                $query->where("#paidRound > #deliveredRound");
                $query->where("#state = 'active'");
                break;
            case 'unpaid':
                $query->where('#paidRound < #deliveredRound OR #paidRound IS NULL');
                $query->where("#state = 'active'");
                break;
            case 'closedWith':
                $query->where("#state = 'closed' AND #closeWith IS NOT NULL");
                break;
            case 'notClosedWith':
                $query->where("#state IN ('active', 'closed') AND #closeWith IS NULL");
                break;
            case 'unionDeals':
                $query->where("#state IN ('active', 'closed')");
                $query->where("#closedDocuments != '' AND #closedDocuments IS NOT NULL");
                break;
            case 'notUnionDeals':
                $query->where("#state IN ('active', 'closed')");
                $query->where("#closedDocuments IS NULL OR #closedDocuments = ''");
                break;
            case 'fastPayment':
                $query->where(array("#contoActions LIKE '%pay%'"));
                break;
            case 'fastDelivery':
                $query->where(array("#contoActions LIKE '%ship%'"));
                break;
            case 'fastBoth':
                $query->where(array("#contoActions LIKE '%pay%' AND #contoActions LIKE '%ship%'"));
                break;
        }

        // Оттеглените се добавят само към условие на опцията - иначе orWhere() би разширил предходното условие (достъпа)
        if(!Request::get('export') && countR($query->where) > $whereCnt){
            $query->orWhere("#state = 'rejected'");
        }
    }
    
    
    /**
     * Филтър на продажбите
     */
    public static function on_AfterPrepareListFilter(core_Mvc $mvc, $data)
    {
        if (!Request::get('Rejected', 'int')) {
            $fType = cls::get('type_Enum', array('options' => $mvc->getListFilterTypeOptions($data)));
            $data->listFilter->FNC('type', 'varchar', 'caption=Състояние,refreshForm,silent');
            $data->listFilter->setField('paymentMethodId', 'caption=Плащане,placeholderType=all,formOrder=1003,input');

            $data->listFilter->input('type', 'silent');
            $data->listFilter->setFieldType('type', $fType);
            $data->listFilter->setDefault('type', 'notClosedWith');
            $data->listFilter->showFields .= ',type';
        }
        $data->listFilter->FNC('groupId', 'key(mvc=crm_Groups,select=name,allowEmpty)', 'caption=Група,placeholderType=all,refreshForm');
        $data->listFilter->showFields .= ',groupId,paymentMethodId';
        $data->listFilter->mvc->toggableFieldsInVerticalListFilter .= ',paymentMethodId';

        $data->listFilter->input();
        $showCreatedFields = in_array($data->listFilter->rec->type ?? null, array('draft', 'pending', 'draftAndPendingAndActive', 'all'));
        if ($filter = $data->listFilter->rec) {
            $data->query->XPR('paidRound', 'double', 'ROUND(COALESCE(#amountPaid, 0), 2)');
            $data->query->XPR('dealRound', 'double', 'ROUND(COALESCE(#amountDeal, 0), 2)');
            $data->query->XPR('invRound', 'double', 'ROUND(COALESCE(#amountInvoiced, 0), 2)');
            $data->query->XPR('deliveredRound', 'double', 'ROUND(COALESCE(#amountDelivered, 0), 2)');
            $data->query->XPR('invoicedDownpaymentToDeductRound', 'double', 'ROUND(COALESCE(#amountInvoicedDownpaymentToDeduct, 0), 2)');

            if(isset($filter->paymentMethodId)){
                $data->query->where("#paymentMethodId = {$filter->paymentMethodId}");
            }

            // Ако има филтър по клиентска група
            if (isset($filter->groupId)) {
                $foldersArr = crm_Groups::getFolderByContragentGroupId($filter->groupId);
                if (countR($foldersArr)) {
                    $data->query->in('folderId', $foldersArr);
                } else {
                    $data->query->where('1=2');
                }
            }
            
            // При оттеглените полето за състояние не се добавя
            if (!empty($filter->type)) {
                $mvc->filterListFilterByOption($filter->type, $data->query);
                
                if (!$showCreatedFields) {
                    // След подредба по createdOn второто поле не променя реда, а изключва индекса ѝ
                    $firstOrder = reset($data->query->orderBy);
                    if (!is_object($firstOrder) || ltrim($firstOrder->field ?? '', '#') != 'createdOn') {
                        $data->query->orderBy('activatedOn', 'DESC');
                    }
                    arr::placeInAssocArray($data->listFields, array('activatedOn' => 'Активиран'), null, 'createdBy');
                }
            }
        }
        
        if (!$showCreatedFields) {
            unset($data->listFields['createdBy']);
            unset($data->listFields['createdOn']);
        }
    }


    /**
     * Рендира заявката за създаване на резюме
     */
    public function prepareListSummary_(&$data)
    {
        if(!Request::get('Rejected')){
            $showVat = doc_Setup::get('SHOW_LIST_SUMMARY_VAT');
            $summaryQuery = clone $data->query;

            if($showVat == 'yes') {
                $caption = 'с ДДС';
                $summaryQuery->XPR('amountDealCalc', 'double', 'ROUND(COALESCE(#amountDeal, 0), 2)');
            } else {
                $caption = 'без ДДС';
                $summaryQuery->XPR('amountDealCalc', 'double', 'ROUND((COALESCE(#amountDeal, 0) - COALESCE(#amountVat, 0)), 2)');
            }

            foreach (array('amountDelivered', 'amountPaid', 'amountBl', 'amountInvoiced') as $fld){
                if($showVat == 'yes'){
                    $summaryQuery->XPR("{$fld}Calc", 'double', "ROUND(#{$fld}, 2)");
                } else {
                    $condWithoutVat = "(#{$fld})";
                    $condNull = "(#{$fld} / 1.2)";
                    $condNotNUll = "(#{$fld} / (1 + #amountVat / (#amountDeal - #amountVat)))";
                    $cond = "IF(#chargeVat IN ('no', 'exempt'), $condWithoutVat, (IF((#amountVat IS NOT NULL AND #amountVat != 0), $condNotNUll, $condNull)))";
                    $summaryQuery->XPR("{$fld}Calc", 'double', "ROUND(($cond), 2)");
                }
            }

            $data->listSummary = (object)array('mvc' => clone $this, 'query' => $summaryQuery);
            $data->listSummary->mvc->FNC('amountDealCalc', 'varchar', "caption=Поръчано ({$caption}),input=none,summary=amount");
            $data->listSummary->mvc->FNC('amountDeliveredCalc', 'varchar', "caption=Доставено ({$caption}),input=none,summary=amount");
            $data->listSummary->mvc->FNC('amountPaidCalc', 'varchar', "caption=Платено ({$caption}),input=none,summary=amount");
            $data->listSummary->mvc->FNC('amountInvoicedCalc', 'varchar', "caption=Фактурирано ({$caption}),input=none,summary=amount");
            $data->listSummary->mvc->FNC('amountBlCalc', 'varchar', "caption=Крайно салдо ({$caption}),input=none,summary=amount");
        }
    }


    /**
     * Подготвя данните (в обекта $data) необходими за единичния изглед
     */
    public function prepareSingle_($data)
    {
        parent::prepareSingle_($data);
        
        $rec = &$data->rec;
        if (empty($data->noTotal) && isset($this->_total)) {
            $data->summary = deals_Helper::prepareSummary($this->_total, $rec->valior, $rec->currencyRate, $rec->currencyId, $rec->chargeVat, false, $rec->tplLang);
            $data->row = (object) ((array) $data->row + (array) $data->summary);

            if ($rec->paymentMethodId) {
                $total = $this->_total->amount - $this->_total->discount;
                $total = ($rec->chargeVat == 'separate') ? $total + $this->_total->vat : $total;

                cond_PaymentMethods::preparePaymentPlan($data, $rec->paymentMethodId, $total, $rec->valior, $rec->currencyId);
            }
        }  elseif(!doc_plg_HidePrices::canSeePriceFields($this, $rec)) {
            $data->row->value = doc_plg_HidePrices::getBuriedElement();
            $data->row->total = doc_plg_HidePrices::getBuriedElement();
        }
    }
    
    
    /**
     * Може ли документа да се добави в посочената папка?
     *
     * @param $folderId int ид на папката
     *
     * @return bool
     */
    public static function canAddToFolder($folderId)
    {
        $coverClass = doc_Folders::fetchCoverClassName($folderId);
        
        return cls::haveInterface('crm_ContragentAccRegIntf', $coverClass);
    }
    
    
    /**
     * Връща подзаглавието на документа във вида "Дост: ХХХ(ууу), Плат ХХХ(ууу), Факт: ХХХ(ууу)", Реф: ХХХ"
     *
     * @param stdClass $rec - запис от модела
     *
     * @return string $subTitle - подзаглавието
     */
    private function getSubTitle($rec)
    {
        $fields = arr::make('amountDelivered,amountToDeliver,amountPaid,amountToPay,amountInvoiced,amountToInvoice', true);
        $fields['-subTitle'] = true;
        $row = $this->recToVerbal($rec, $fields);

        $subTitle = tr('Дост:||Delivered:') . " {$row->amountDelivered} ({$row->amountToDeliver})";
        if (!empty($rec->amountPaid)) {
            $subTitle .= ', ' . tr('Плат:||Paid:') . " {$row->amountPaid} ({$row->amountToPay})";
        }
        
        if ($rec->makeInvoice != 'no' && !empty($rec->amountInvoiced)) {
            $subTitle .= ', ' . tr('Факт:||Invoiced:') . " {$row->amountInvoiced} ({$row->amountToInvoice})";
        }
        
        return $subTitle;
    }
    
    
    /**
     * @param int $id key(mvc=sales_Sales)
     *
     * @see doc_DocumentIntf::getDocumentRow()
     */
    public function getDocumentRow_($id)
    {
        expect($rec = $this->fetch($id));
        $title = static::getRecTitle($rec);
        
        $row = (object) array(
            'title' => $title,
            'authorId' => $rec->createdBy,
            'author' => $this->getVerbal($rec, 'createdBy'),
            'state' => $rec->state,
            'recTitle' => $title,
        );

        if(doc_plg_HidePrices::canSeePriceFields($this, $rec)){
            $row->subTitle = $this->getSubTitle($rec);
        }

        return $row;
    }
    
    
    /**
     * Връща масив от използваните нестандартни артикули в сделката
     *
     * @param int $id - ид на сделката
     *
     * @return array $res - масив с използваните документи
     *               ['class'] - Инстанция на документа
     *               ['id'] - Ид на документа
     */
    public function getUsedDocs_($id)
    {
        return deals_Helper::getUsedDocs($this, $id);
    }
    
    
    /**
     * Кои са позволените операции за експедиране
     */
    public function getShipmentOperations($id)
    {
        return $this->allowedShipmentOperations;
    }
    
    
    /**
     * След обработка на записите
     */
    public static function on_AfterPrepareListRows(core_Mvc $mvc, $data)
    {
        if (countR($data->rows)) {
            foreach ($data->rows as $i => $row) {
                $rec = $data->recs[$i];
                
                // Търговец (чрез инициатор)
                if (!empty($rec->initiatorId)) {
                    $row->dealerId .= ' <small><span class="quiet">чрез</span> ' . $row->initiatorId . '</small>';
                }
            }
        }
    }
    
    
    /**
     * Преди запис на документ
     */
    public static function on_BeforeSave($mvc, $res, $rec)
    {
        // Кои потребители ще се нотифицират
        $rec->sharedUsers = '';
        
        // Ако има склад, се нотифицира отговорника му
        if (isset($rec->shipmentStoreId)) {
            $storeRec = store_Stores::fetch($rec->shipmentStoreId);
            if ($storeRec->autoShare == 'yes') {
                $rec->sharedUsers = keylist::merge($rec->sharedUsers, $storeRec->chiefs);
            }
        }
        
        // Ако има каса се нотифицира касиера
        if (isset($rec->caseId)) {
            $caseRec = cash_Cases::fetch($rec->caseId);
            if ($caseRec->autoShare == 'yes') {
                $rec->sharedUsers = keylist::merge($rec->sharedUsers, $caseRec->cashiers);
            }
        }
        
        if (!empty($rec->initiatorId)) {
            $rec->sharedUsers = keylist::merge($rec->sharedUsers, $rec->initiatorId);
        }
        
        if (isset($rec->dealerId)) {
            $rec->sharedUsers = keylist::merge($rec->sharedUsers, $rec->dealerId);
        }
        
        // Текущия потребител се премахва от споделянето
        $rec->sharedUsers = keylist::removeKey($rec->sharedUsers, core_Users::getCurrent());
        
        if (empty($rec->currencyRate)) {
            $rec->currencyRate = currency_CurrencyRates::getRate($rec->valior, $rec->currencyId, null);
        }

        if(isset($rec->id)){
            $rec->productIdWithBiggestAmount = $mvc->findProductIdWithBiggestAmount($rec);
        }

        if(isset($rec->id)){
            $rec->_oldRate = $mvc->fetchField($rec->id, 'currencyRate', false);
        }
    }
    
    
    /**
     * Извиква се след успешен запис в модела
     */
    public static function on_AfterSave(core_Mvc $mvc, &$id, $rec)
    {
        // Ако е променен курса преизчисляват се нещата
        if(isset($rec->_newCurrencyRate) && $rec->currencyRate != $rec->_newCurrencyRate){
            deals_Helper::recalcRate($mvc, $rec->id, $rec->_newCurrencyRate);
            $msg = 'Курсът е променен';
            $msg .= haveRole('debug') ? " : (стар) {$rec->currencyRate} - (нов) {$rec->_newCurrencyRate}" : '';
            core_Statuses::newStatus($msg, 'notice');
        }

        if ($rec->state != 'draft') {
            $state = $rec->state;
            $rec = $mvc->fetch($id);
            $rec->state = $state;
            
            // Записване на сделката в чакащи
            deals_OpenDeals::saveRec($rec, $mvc);
        }
    }


    /**
     * Връща тялото на имейла генериран от документа
     *
     * @see email_DocumentIntf
     *
     * @param int  $id      - ид на документа
     * @param bool $forward
     *
     * @return string - тялото на имейла
     */
    public function getDefaultEmailBody($id, $forward = false)
    {
        $handle = $this->getHandle($id);
        $title = tr(mb_strtolower($this->singleTitle));
        
        $tpl = new ET(tr("|Моля, запознайте се с нашата|* {$title}") . ': #[#handle#]');
        $tpl->append($handle, 'handle');
        
        return $tpl->getContent();
    }
    
    
    /**
     * Помощна ф-я показваща дали в сделката има поне един складируем/нескладируем артикул
     *
     * @param int  $id       - ид на сделка
     * @param bool $storable - дали се търсят складируеми или нескладируеми артикули
     *
     * @return bool TRUE/FALSE - дали има поне един складируем/нескладируем артикул
     */
    public function hasStorableProducts($id, $storable = true)
    {
        $rec = $this->fetchRec($id);
        
        $Detail = $this->mainDetail;
        $dQuery = $this->{$Detail}->getQuery();
        $dQuery->where("#{$this->{$Detail}->masterKey} = {$rec->id}");
        
        while ($d = $dQuery->fetch()) {
            $info = cat_Products::getProductInfo($d->productId);
            if ($storable) {
                
                // Връща се TRUE ако има поне един складируем продукт
                if (isset($info->meta['canStore'])) {
                    
                    return true;
                }
            } else {
                
                // Връща се TRUE ако има поне един НЕ складируем продукт
                if (!isset($info->meta['canStore'])) {
                    
                    return true;
                }
            }
        }
        
        return false;
    }
    
    
    /**
     * Перо в номенклатурите, съответстващо на този продукт
     *
     * Част от интерфейса: acc_RegisterIntf
     */
    public static function getItemRec($objectId)
    {
        $result = null;
        $self = cls::get(get_called_class());
        
        if ($rec = $self->fetch($objectId)) {
            $contragentName = cls::get($rec->contragentClassId)->getTitleById($rec->contragentId, false);
            $result = (object) array(
                'num' => $objectId . ' ' . mb_strtolower($self->abbr),
                'title' => $self::getRecTitle($objectId, false),
                'features' => array('Контрагент' => $contragentName)
            );
            
            if ($rec->dealerId) {
                $caption = $self->getField('dealerId')->caption;
                list(, $featName) = explode('->', $caption);
                $result->features[$featName] = $self->getVerbal($rec, 'dealerId');
            }
            
            if ($rec->deliveryLocationId) {
                $result->features['Локация'] = crm_Locations::getTitleById($rec->deliveryLocationId, false);
            }

            if(core_Packs::isInstalled('holding')){
                $ownCompanyId = $rec->{$self->ownCompanyFieldName} ?? crm_Setup::BGERP_OWN_COMPANY_ID;
                $result->features['Наша фирма'] = crm_Companies::getTitleById($ownCompanyId, false);
            }
        }
        
        return $result;
    }
    
    
    /**
     * @see acc_RegisterIntf::itemInUse()
     *
     * @param int $objectId
     */
    public static function itemInUse($objectId)
    {
    }
    
    
    /**
     * Документа винаги може да се активира, дори и да няма детайли
     */
    public static function canActivate($rec)
    {
        // Ако няма сума, но има обща отстъпка да не може да се активира
        if(isset($rec->id)){
            $me = cls::get(get_called_class());
            $Detail = cls::get($me->mainDetail);
            $dCount = $Detail->count("#{$Detail->masterKey} = {$rec->id}");
            if(!$dCount && price_DiscountsPerDocuments::haveDiscount(get_called_class(), $rec->id)) return false;
        }

        return true;
    }
    
    
    /**
     * След ревъртване на контировката
     */
    public static function on_AfterRollbackConto($mvc, $res, $id)
    {
        $rec = $mvc->fetch(is_object($id) ? $id->id : $id, 'id,state', false);
        if (is_object($rec) && in_array($rec->state, array('draft', 'pending'))) {
            deals_Helper::restoreInputDiscounts($mvc, $rec->id);
        }
    }


    /**
     * Функция, която прихваща след активирането на документа
     */
    public static function on_AfterActivation($mvc, &$rec)
    {
        // Ако потребителя не е в група доставчици го включваме
        $rec = $mvc->fetchRec($rec);
        cls::get($rec->contragentClassId)->forceGroup($rec->contragentId, $mvc->crmDefGroup);
        
        // След активиране се обновяват толеранса и срока на детайлите
        $saveRecs = array();
        $Detail = cls::get($mvc->mainDetail);
        $dQuery = $Detail->getQuery();
        $dQuery->where("#{$Detail->masterKey} = {$rec->id}");
        
        while ($dRec = $dQuery->fetch()) {
            $save = false;
            
            if (!isset($dRec->term)) {
                if ($term = cat_Products::getDeliveryTime($dRec->productId, $dRec->quantity)) {
                    $cRec = sales_TransportValues::get($mvc, $rec->id, $dRec->id);
                    if (isset($cRec->deliveryTime)) {
                        $term = $cRec->deliveryTime + $term;
                    }
                    
                    $dRec->term = $term;
                    $save = true;
                }
            }
            
            if (!isset($dRec->tolerance)) {
                if ($tolerance = cat_Products::getTolerance($dRec->productId, $dRec->quantity)) {
                    $dRec->tolerance = $tolerance;
                    $save = true;
                }
            }

            if(deals_Helper::freezeDetailDiscount($dRec, 8)){
                $save = true;
            }

            if ($save) {
                $saveRecs[] = $dRec;
            }
        }
        
        // Ако има детайли за обновяване
        if (countR($saveRecs)) {
            $Detail->saveArray($saveRecs, 'id,tolerance,term,discount,inputDiscount');
        }
        
        $update = false;
        
        // Записване на най-големия срок на доставка
        if (empty($rec->deliveryTime) && empty($rec->deliveryTermTime)) {
            $rec->deliveryTermTime = $mvc->calcDeliveryTime($rec);
            if (isset($rec->deliveryTermTime)) {
                $update = true;
            }
        }

        $updatedConditions = false;
        if(empty($rec->additionalConditions)){
            $rec->additionalConditions = $mvc->getConditionArr($rec);
            $updatedConditions = $update = true;
        }

        if(empty($rec->username)){
            $mvc->pushTemplateLg($rec->template);
            $rec->username = transliterate(tr(deals_Helper::getIssuer($rec->createdBy, $rec->activatedBy)));
            core_Lg::pop();
            $update = true;
        }

        if ($update === true) {
            $mvc->save_($rec, 'deliveryTermTime,deliveryAdress,username,additionalConditions');
        }

        // Форсиране на обновяването на ключовите думи, ако са обновени допълнителните условия
        if($updatedConditions){
            plg_Search::forceUpdateKeywords($mvc, $rec);
        }
    }


    /**
     * Добавя ключови думи за пълнотекстово търсене
     */
    public static function on_AfterGetSearchKeywords($mvc, &$res, $rec)
    {
        // Добавяне на допълнителните условия към ключовите думи
        $additionalConditions = (!empty($rec->additionalConditions)) ? $rec->additionalConditions : $mvc->getConditionArr($rec);
        if(is_array($additionalConditions)){
            foreach ($additionalConditions as $cond) {
                $res .= ' ' . plg_Search::normalizeText($cond);
            }
        }
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $amountType = $mvc->getField('amountDeal')->type;

        if ($rec->state == 'active' || isset($fields['-subTitle'])) {
            $rec->amountToDeliver = round($rec->amountDeal - $rec->amountDelivered, 2);
            $rec->amountToPay = round($rec->amountDelivered - $rec->amountPaid, 2);
            $rec->amountToInvoice = $rec->amountDelivered - $rec->amountInvoiced;
        }

        $actions = type_Set::toArray($rec->contoActions);
        
        foreach (array('Deal', 'Paid', 'Delivered', 'Invoiced', 'ToPay', 'ToDeliver', 'ToInvoice', 'Bl', 'InvoicedDownpayment', 'InvoicedDownpaymentToDeduct') as $amnt) {
            if (round($rec->{"amount{$amnt}"} ?? 0, 2) == 0) {
                $row->{"amount{$amnt}"} = ht::styleNumber($amountType->toVerbal(0), 0);
            } else {
                if (!empty($rec->currencyRate)) {
                    $value = round($rec->{"amount{$amnt}"} / $rec->currencyRate, 2);
                } else {
                    $value = round($rec->{"amount{$amnt}"}, 2);
                }
                $row->{"amount{$amnt}"} = $amountType->toVerbal($value);
            }
        }

        if(isset($fields['-subTitle'])){
            if($rec->currencyId != acc_Periods::getBaseCurrencyCode()) {
                foreach (array('amountDelivered', 'amountToDeliver', 'amountInvoiced', 'amountToInvoice', 'amountPaid', 'amountToPay', 'Deal') as $fld){
                    if (isset($row->{$fld})) {
                        $row->{$fld} = currency_Currencies::decorate($row->{$fld}, $rec->currencyId, true);
                    }
                }
            }
        }

        foreach (array('ToPay', 'ToDeliver', 'ToInvoice', 'Bl', 'InvoicedDownpayment', 'InvoicedDownpaymentToDeduct', "Delivered") as $amnt) {
            $row->{"amount{$amnt}"} = ht::styleNumber($row->{"amount{$amnt}"} ?? null, round($rec->{"amount{$amnt}"} ?? 0, 2), 'green');
        }

        // Ревербализираме платежното състояние, за да е в езика на системата а не на шаблона
        $row->paymentState = $mvc->getVerbal($rec, 'paymentState');
        $row->paymentStateCaption = tr('Чакащо плащане');
        if ($rec->paymentState == 'overdue') {
            $row->amountPaid = "<span style='color:red'>" . strip_tags($row->amountPaid) . '</span>';
            if(isset($rec->overdueAmount)){
                if(doc_plg_HidePrices::canSeePriceFields($mvc, $rec)) {
                    $overdueAmountInCurrency = $rec->overdueAmount / $rec->currencyRate;
                    $overdueOnHint = "Просрочено средно с:|* " . core_Type::getByName('int')->toVerbal($rec->overdueAmountPerDays / $overdueAmountInCurrency) . " |дни|*";
                    $overdueAmount = core_Type::getByName('double(decimals=2)')->toVerbal($overdueAmountInCurrency);
                    $row->paymentState = $overdueAmount;
                    $row->paymentStateCaption = "<b style='color:red'>" . tr('Просрочено') . "</b>";
                    if(empty($fields['-list'])){
                        $row->paymentState = currency_Currencies::decorate($row->paymentState, $rec->currencyId, true);
                    }
                    $row->paymentState = ht::createHint($row->paymentState, $overdueOnHint, 'warning', false);
                }
            }
            $row->paymentState = "<span style='color:red'>{$row->paymentState}</span>";
        } elseif($rec->paymentState == 'pending') {
            if(doc_plg_HidePrices::canSeePriceFields($mvc, $rec)) {
                $row->paymentState = $row->amountToPay;
            }
            if(empty($fields['-list'])){
                $row->paymentState = currency_Currencies::decorate($row->paymentState, $rec->currencyId, true);
            }
        }
        
        if (isset($rec->dealerId)) {
            $row->dealerId = crm_Profiles::createLink($rec->dealerId);
        }
        
        if (isset($rec->initiatorId)) {
            $row->initiatorId = crm_Profiles::createLink($rec->initiatorId);
        }
        
        if (!empty($fields['-single'])) {
            if (core_Users::haveRole('partner')) {
                unset($row->closedDocuments);

                // Партньорите виждат само инициатор партньор, не и наш служител
                if (empty($rec->initiatorId) || !core_Users::haveRole('partner', $rec->initiatorId)) {
                    unset($row->initiatorId);
                }
                unset($row->dealerId);
            }
            
            if ($rec->originId) {
                $row->originId = doc_Containers::getDocument($rec->originId)->getHyperLink(true);
            }
            
            if ($rec->deliveryLocationId) {
                $row->deliveryLocationId = crm_Locations::getHyperlink($rec->deliveryLocationId, true);
            }
            
            if ($rec->deliveryTime) {
                if (strstr($rec->deliveryTime, ' 00:00') !== false) {
                    $row->deliveryTime = cls::get('type_Date')->toVerbal($rec->deliveryTime);
                }
            }
            
            $cuNames = core_Type::getByName('varchar')->toVerbal(core_Users::fetchField($rec->createdBy, 'names'));
            $row->responsible = (core_Users::haveRole('partner', $rec->createdBy)) ? $cuNames : null;
            
            // Ако валутата е основната валута да не се показва
            if ($rec->currencyId != acc_Periods::getBaseCurrencyCode($rec->valior)) {
                $row->currencyCode = $row->currencyId;
            }
            if(haveRole('debug')){
                $msg = " |курс|* {$rec->currencyRate}" . (!empty($rec->currencyManualRate) ? ", |ръчен|* {$rec->currencyManualRate}" : "");
                $row->currencyCode = ht::createHint($row->currencyId, $msg, 'img/16/bug.png');
            }


            $row->deliveryBlock = '';

            if(isset($rec->deliveryTermId)){
                if ($Driver = cond_DeliveryTerms::getTransportCalculator($rec->deliveryTermId)) {
                    $deliveryDataArr = $Driver->getVerbalDeliveryData($rec->deliveryTermId, $rec->deliveryData, get_called_class());
                    foreach ($deliveryDataArr as $delObj){
                        $row->deliveryBlock .= "<li>{$delObj->caption}: {$delObj->value}</li>";
                    }
                }
            }

            $row->notes = '';

            // Всеки ред е отделна точка - вербализира се поотделно, за да не се разкъса HTML-ът на ричтекста
            if ($rec->note) {
                $NoteType = $mvc->getFieldType('note');
                foreach (preg_split("/\r\n|\n|\r/", $rec->note) as $note) {
                    if (!strlen(trim($note))) continue;

                    $row->notes .= "<li><span class='inlineRichtextCond'>" . $NoteType->toVerbal($note) . '</span></li>';
                }
            }

            // Допълнителните условия
            $conditions = $rec->additionalConditions;

            if(empty($rec->additionalConditions)){
                $conditions = $mvc->getConditionArr($rec, true);
                if(in_array($rec->state, array('pending', 'draft'))){
                    foreach($conditions as &$cArr){
                        $cArr = core_Type::getByName('richtext')->toVerbal(deals_Helper::conditionHtmlToRichtext($cArr));
                        if(!Mode::isReadOnly()){
                            $cArr = "<span class='blueText'>{$cArr}</span>";
                        }
                        $cArr = ht::createHint($cArr, 'Условието, ще бъде записано при активиране');
                        $cArr->prepend("<span class='inlineRichtextCond'>");
                        $cArr->append("</span>");
                    }
                }
            }

            foreach ($conditions as $aCond) {
                if(!is_object($aCond)){
                    $aCond = core_Type::getByName('richtext')->toVerbal(deals_Helper::conditionHtmlToRichtext($aCond));
                }
                $row->notes .= "<li>{$aCond}</li>";
            }

            // Взависимост начислява ли се ддс-то се показва подходящия текст
            switch ($rec->chargeVat) {
                case 'separate':
                    $fld = 'sepVat';
                    break;
                case 'yes':
                    $fld = 'withVat';
                    break;
                case 'exempt':
                    $fld = 'exemptVat';
                    break;
                default:
                    $fld = 'noVat';
                    break;
            }
            $row->{$fld} = ' ';
            
            if (isset($rec->shipmentStoreId)) {
                $row->shipmentStoreId = store_Stores::getHyperlink($rec->shipmentStoreId, true);
            }
            
            if (isset($rec->caseId)) {
                $row->caseId = cash_Cases::getHyperlink($rec->caseId, true);
            }
            
            core_Lg::push($rec->tplLang);
            $row->deliveryAdress = null;
            if (!empty($rec->deliveryAdress)) {
                $deliveryAdress = $mvc->getFieldType('deliveryAdress')->toVerbal($rec->deliveryAdress);
            } else {
                $ownCompanyId = null;
                if(core_Packs::isInstalled('holding')){
                    if(isset($mvc->ownCompanyFieldName)){
                        $ownCompanyId = $rec->{$mvc->ownCompanyFieldName};
                    }
                }

                $deliveryAdress = cond_DeliveryTerms::addDeliveryTermLocation($rec->deliveryTermId, $rec->contragentClassId, $rec->contragentId, $rec->shipmentStoreId, $rec->deliveryLocationId, $rec->deliveryData, doc_Containers::getDocument($rec->containerId), $ownCompanyId);
            }
           
            if (isset($rec->deliveryTermId) && !Mode::isReadOnly()) {
                $row->deliveryTermId = ht::createLink($row->deliveryTermId, cond_DeliveryTerms::getSingleUrlArray($rec->deliveryTermId));
            }
            
            if (!empty($deliveryAdress)) {
                if(!isset($rec->deliveryTermId)){
                    $captionDeliveryBlock = ($mvc instanceof sales_Sales) ? tr('За адрес') : tr('От адрес');
                    $row->deliveryBlock .= "<li>{$captionDeliveryBlock}: {$deliveryAdress}</li>";
                } else {
                    $deliveryAdress1 = ($row->deliveryTermId . ', ');
                    $deliveryAdress = $deliveryAdress1 . $deliveryAdress;
                    $row->deliveryTermId = $deliveryAdress;
                }
            }

            // Подготовка на имената на моята фирма и контрагента
            $headerInfo = deals_Helper::getDocumentHeaderInfo($rec->containerId, $rec->contragentClassId, $rec->contragentId);
            $row = (object) ((array) $row + (array) $headerInfo);
            
            // Докато е заявка бързите действия още не са изпълнени
            if ($rec->state == 'pending') {
                unset($actions['ship'], $actions['pay']);
            }

            if (isset($actions['ship'])) {
                $row->isDelivered = ($row->isDelivered ?? '') . mb_strtoupper(tr('доставено'));
                if ($rec->state == 'rejected') {
                    $row->isDelivered = "<span class='quiet'>{$row->isDelivered}</span>";
                }
            }
            
            if (isset($actions['pay'])) {
                $row->isPaid = ($row->isPaid ?? '') . mb_strtoupper(tr('платено'));
                if ($rec->state == 'rejected') {
                    $row->isPaid = "<span class='quiet'>{$row->isPaid}</span>";
                }
            }
            $row->responsible = core_Lg::transliterate($row->responsible);
            
            if (empty($rec->deliveryTime) && empty($rec->deliveryTermTime) && in_array($rec->state, array('draft', 'pending')) ) {
                $deliveryTermTime = $mvc->calcDeliveryTime($rec->id);
                if (isset($deliveryTermTime)) {
                    $row->deliveryTermTime = cls::get('type_Time')->toVerbal($deliveryTermTime);
                    if(!Mode::isReadOnly()){
                        $row->deliveryTermTime = "<span class='blueText'>{$row->deliveryTermTime}</span>";
                        $row->deliveryTermTime = ht::createHint($deliveryTermTime, 'Времето за доставка се изчислява динамично възоснова мястото за доставка, артикулите в договора и нужното време за подготовка|*!');
                    }
                }
            }
            
            if ($rec->makeInvoice == 'no') {
                $row->amountToInvoice = "<span style='font-size:0.7em'>" . tr('без фактуриране') . '</span>';
            }
            
            if (!empty($rec->paymentType)) {
                if(empty($rec->paymentMethodId)) {
                    $row->paymentMethodId = "<b>{$row->paymentType}</b>";
                } else {
                    $row->paymentMethodId = "<b>{$row->paymentType}</b>, {$row->paymentMethodId}";
                }
            }

            $row->username = deals_Helper::getIssuerRow($rec->username, $rec->createdBy, $rec->activatedBy, $rec->state);

            core_Lg::pop();
        }
    }


    /**
     * Връща масив с услочията
     *
     * @param $rec
     * @param bool $auto
     * @return array $conditions
     */
    protected function getConditionArr($rec, $auto = false)
    {
        $lang = $rec->tplLang ?? doc_TplManager::fetchField($rec->template, 'lang');

        $conditions = array();
        $calc = ($auto === false) || in_array($rec->state, array('pending', 'draft'));

        foreach (array('bank_Accounts' => 'bankAccountId', 'cash_Cases' => 'caseId', 'store_Stores' => 'shipmentStoreId') as  $fldMaster => $fld){
            if(!empty($rec->{$fld}) && $calc){
                $objectId = $rec->{$fld};
                if($fld == 'bankAccountId' && !is_numeric($rec->{$fld})){
                    $objectId = bank_Accounts::fetchField(array("#iban = '[#1#]'", $rec->{$fld} ?? null));
                    if(empty($objectId)) continue;
                }

                $aCondition = $fldMaster::getDocumentConditionFor($objectId, $this, $lang);
                if(!empty($aCondition)){
                    $key = md5(strtolower(str::utf2ascii(trim($aCondition))));
                    $aCondition = preg_replace('!\s+!', ' ', str::mbUcfirst($aCondition));
                    $conditions[$key] = $aCondition;
                }
            }
        }

        if(isset($rec->id)){
            $additionalConditions = deals_Helper::getConditionsFromProducts($this->mainDetail, $this, $rec->id, $lang);
            $conditions = $conditions + $additionalConditions;
        }

        // Показване на допълнителните условия, ако има зададени като търговско условие за контрагента
        $otherConditionSysId = (($this instanceof sales_Sales) ? ($lang == 'bg' ? 'otherConditionSale' : 'otherConditionSaleEn') : ($lang == 'bg' ? 'otherConditionPurchase' : 'otherConditionPurchaseEn'));
        if ($otherCond = cond_Parameters::getParameter($rec->contragentClassId, $rec->contragentId, $otherConditionSysId)) {
            $conditions[] = $otherCond;
        }

        return array_values($conditions);
    }


    /**
     * Колко е максималният срок на доставка
     *
     * @param int|stdClass $id
     * @return int|NULL
     */
    public function calcDeliveryTime($id)
    {
        $rec = $this->fetchRec($id);

        // Ако доставката е с явен транспорт, намира се максималния срок на доставка до мястото
        $defaultDeliveryTime = null;
        if(($rec->deliveryCalcTransport ?? null) == 'no'){
            $Calculator = cond_DeliveryTerms::getTransportCalculator($rec->deliveryTermId);
            if(is_object($Calculator)){
                $logisticData = $this->getLogisticData($rec);
                $deliveryData = is_array($rec->deliveryData) ? $rec->deliveryData : array();
                $deliveryData += array('deliveryCountry' => drdata_Countries::getIdByName($logisticData['toCountry']), 'deliveryPCode' => $logisticData['toPCode']);
                $defaultDeliveryTime = $Calculator->getMaxDeliveryTime($rec->deliveryTermId, $deliveryData);
            }
        }

        // Колко е максималният срок за доставка от детайлите
        $Detail = cls::get($this->mainDetail);
        $dQuery = $Detail->getQuery();
        $dQuery->where("#{$Detail->masterKey} = {$rec->id}");
        $dQuery->show("productId,term,quantity,{$Detail->masterKey}");
        $maxDeliveryTime = deals_Helper::calcMaxDeliveryTime($this, $rec, $Detail, $dQuery, $defaultDeliveryTime, 'productId', 'term', 'quantity', 'shipmentStoreId');

        return $maxDeliveryTime;
    }
    
    
    /**
     * След промяна в журнала със свързаното перо
     */
    public static function on_AfterJournalItemAffect($mvc, $rec, $item)
    {
        $aggregateDealInfo = $mvc->getAggregateDealInfo($rec->id);

        // Преизчисляваме общо платената и общо експедираната сума
        $rec->amountPaid = $aggregateDealInfo->get('amountPaid');
        $rec->amountDelivered = $aggregateDealInfo->get('deliveryAmount');
        $rec->amountBl = $aggregateDealInfo->get('blAmount');
        $rec->amountInvoiced = $aggregateDealInfo->get('invoicedAmount');
        $rec->amountInvoicedDownpayment = $aggregateDealInfo->get('downpaymentInvoiced');
        $rec->amountInvoicedDownpaymentToDeduct = $aggregateDealInfo->get('downpaymentInvoiced') - $aggregateDealInfo->get('downpaymentDeducted');

        $rec->paymentState = $mvc->getPaymentState($rec, $aggregateDealInfo);
        $rec->modifiedOn = dt::now();
        
        $cRec = doc_Containers::fetch($rec->containerId);
        $cRec->modifiedOn = $rec->modifiedOn;
        
        cls::get('doc_Containers')->save_($cRec, 'modifiedOn');
        $mvc->save_($rec);
        
        deals_OpenDeals::saveRec($rec, $mvc);
    }


    /**
     * Ако с тази сделка е приключена друга сделка
     */
    public static function on_AfterClosureWithDeal($mvc, $id)
    {
        core_Debug::startTimer('AFTER_CLOSURE_WITH_DEAL');
        $rec = $mvc->fetchRec($id);

        // Намираме всички продажби които са приключени с тази
        $details = array();
        $ClosedDeal = $mvc->closeDealDoc;
        $closedDeals = $ClosedDeal::getClosedWithDeal($rec->id);
        
        $closedIds = array();
        if (countR($closedDeals)) {
            
            // За всяка от тях, включително и този документ
            foreach ($closedDeals as $doc) {
                
                // Взимаме договорените продукти от сделката начало на нейната нишка
                $firstDoc = doc_Threads::getFirstDocument($doc->threadId);
                Mode::push('isClosedWithDeal', true);
                $dealInfo = $firstDoc->getAggregateDealInfo();
                Mode::pop('isClosedWithDeal');
                $id = $firstDoc->fetchField('id');
                $closedIds[$id] = $id;
                $products = (array) $dealInfo->get('dealProducts');
                if (countR($products)) {
                    $convertedProducts = array();
                    foreach ($products as $p1){
                        $p1->price = deals_Helper::getSmartBaseCurrency($p1->price, $dealInfo->get('agreedValior'), $rec->valior);
                        $convertedProducts[] = $p1;
                    }
                    $details[] = $convertedProducts;
                }
            }
        }

        // Изтриваме досегашните детайли на сделката
        $Detail = $mvc->mainDetail;
        $Detail::delete("#{$mvc->{$Detail}->masterKey} = {$rec->id}");
        $details = deals_Helper::normalizeProducts($details);

        if (countR($details)) {
            foreach ($details as &$det1) {
                $det1->{$mvc->{$Detail}->masterKey} = $rec->id;
                $det1->_clonedWithBatches = true;
                $Detail::save($det1);

                if(isset($rec->shipmentStoreId) && is_array($det1->batches) && core_Packs::isInstalled('batch')){
                    batch_BatchesInDocuments::saveBatches($Detail, $det1->id, $det1->batches);
                }
            }
        }
        
        if (countR($closedIds)) {
            $closedIds = keylist::fromArray($closedIds);
            $rec->closedDocuments = $closedIds;
        } else {
            unset($rec->closedDocuments);
        }
        
        $mvc->save($rec, 'closedDocuments');
        core_Debug::stopTimer('AFTER_CLOSURE_WITH_DEAL');
        core_Debug::log("CLOSE AFTER_CLOSURE_WITH_DEAL " . round(core_Debug::$timers["AFTER_CLOSURE_WITH_DEAL"]->workingTime ?? 0, 6));
    }
    
    
    /**
     * Извиква се след SetUp-а на таблицата за модела
     */
    public static function on_AfterSetupMvc($mvc, &$res)
    {
        $mvc->setCron($res);
    }
    
    
    /**
     * Извиква се след SetUp-а на таблицата за модела
     */
    public function loadSetupData()
    {
        $res = '';
        $this->setTemplates($res);
        
        return $res;
    }
    
    
    /**
     * Преди рендиране на тулбара
     */
    public static function on_BeforeRenderSingleToolbar($mvc, &$res, &$data)
    {
        $rec = &$data->rec;
        
        // Ако има опции за избор на контирането, подмяна на бутона за контиране
        if (isset($data->toolbar->buttons['btnConto'])) {
            $options = $mvc->getContoOptions($rec->id);
            if (countR($options)) {
                $data->toolbar->removeBtn('btnConto');
                $error = '';
                
                // Проверка на счетоводния период, ако има грешка я показваме
                if (!acc_plg_Contable::checkPeriod($rec->valior, $error)) {
                    $error = ",error={$error}";
                }
                
                $data->toolbar->addBtn('Активиране', array($mvc, 'chooseAction', $rec->id), "id=btnConto{$error}", 'ef_icon = img/16/tick-circle-frame.png,title=Активиране на документа');
            }
        }
    }
    
    
    /**
     * Какви операции ще се изпълнят с контирането на документа
     *
     * @param int $id - ид на документа
     *
     * @return array $options - опции
     */
    public static function on_AfterGetContoOptions($mvc, &$res, $id)
    {
        $options = array();
        $rec = $mvc->fetchRec($id);
        
        // Заглавие за опциите, взависимост дали е покупка или сделка
        $opt = ($mvc instanceof sales_Sales) ? self::$contoMap['sales'] : self::$contoMap['purchase'];
        
        // Имали складируеми продукти
        $hasStorable = $mvc->hasStorableProducts($rec->id);
        
        // Ако има продукти за експедиране
        if ($hasStorable) {
            
            // ... и има избран склад, и потребителя може да се логне в него
            if (isset($rec->shipmentStoreId) && bgerp_plg_FLB::canUse('store_Stores', $rec->shipmentStoreId)) {
                
                // Ако има очаквано авансово плащане, не може да се експедира на момента
                if (cond_PaymentMethods::hasDownpayment($rec->paymentMethodId)) {
                    $hasDp = true;
                }
                
                if (empty($hasDp)) {
                    
                    // .. продуктите може да бъдат експедирани
                    $storeName = store_Stores::getTitleById($rec->shipmentStoreId);
                    $options['ship'] = "{$opt['ship']}\"{$storeName}\"";
                }
            }
        } else {
            
            // ако има услуги те могат да бъдат изпълнени
            if ($mvc->hasStorableProducts($rec->id, false)) {
                $options['ship'] = $opt['service'];
            }
        }
        
        // ако има каса, метода за плащане е COD и текущия потребител може да се логне в касата
        $defaultCaseId = $rec->caseId ?? cash_Cases::getCurrent('id', false);
        if (isset($rec->amountDeal) && isset($defaultCaseId) && bgerp_plg_FLB::canUse('cash_Cases', $defaultCaseId)) {
            if ($rec->paymentType == 'cash' || (empty($rec->paymentType) && cond_PaymentMethods::isCOD($rec->paymentMethodId))) {

                // Може да се плати от каса
                $caseName = cash_Cases::getTitleById($defaultCaseId);
                $options['pay'] = "{$opt['pay']} \"{$caseName}\"";
            }
        }

        $res = $options;
    }
    
    
    /**
     * Екшън за избор на контиращо действие
     */
    public function act_Chooseaction()
    {
        $id = Request::get('id', 'int');
        expect($rec = $this->fetch($id));
        
        if ($rec->state != 'draft' && $rec->state != 'pending') {
            
            return new Redirect(array($this, 'single', $id), '|Договорът вече е активиран');
        }
        $error = null;
        expect(cls::haveInterface('acc_TransactionSourceIntf', $this));
        expect(acc_plg_Contable::checkPeriod($rec->valior, $error), $error);
        $curStoreId = store_Stores::getCurrent('id', false);
        $curCaseId = cash_Cases::getCurrent('id', false);
        
        // Трябва потребителя да може да контира
        $this->requireRightFor('conto', $rec);
        
        // Подготовка на формата за избор на опция
        $form = cls::get('core_Form');
        $form->title = '|Активиране на|* <b>' . $this->getFormTitleLink($id) . '</b>' . ' ?';
        $form->info = tr('|*<b>|Контиране на извършени на момента действия|*</b> (|опционално|*):');
        
        // Извличане на позволените операции
        $options = $this->getContoOptions($rec);

        $hasSelectedBankAndCase = !empty($rec->bankAccountId) && !empty($rec->caseId);
        
        // Трябва да има избор на действие
        expect(countR($options));
        
        // Подготовка на полето за избор на операция и инпут на формата
        $form->FNC('action', cls::get('type_Set', array('suggestions' => $options)), 'columns=1,input,caption=Изберете');
        $map = ($this instanceof sales_Sales) ? self::$contoMap['sales'] : self::$contoMap['purchase'];
        
        $selected = array();

        $paymentType = isset($rec->paymentMethodId) ? cond_PaymentMethods::fetchField($rec->paymentMethodId, 'type') : null;
        $deliveryAddress = isset($rec->deliveryTermId) ? cond_DeliveryTerms::fetchField($rec->deliveryTermId, 'address') : null;
        $isTakenFromPlace = ($paymentType == 'cash' && $deliveryAddress == 'supplier');

        // Ако има склад и експедиране и потребителя е логнат в склада, слагаме отметка
        if (!empty($options['ship']) && $rec->shipmentStoreId) {
            if ($isTakenFromPlace || ($rec->shipmentStoreId === $curStoreId && $map['service'] != $options['ship'])) {
                $selected[] = 'ship';
            }
        } elseif (!empty($options['ship'])) {
            $selected[] = 'ship';
        }
        
        // Ако има каса и потребителя е логнат в нея, Слагаме отметка
        $defaultCaseId = $rec->caseId ?? cash_Cases::getCurrent('id', false);
        if (!empty($options['pay']) && isset($defaultCaseId)) {
            if ($isTakenFromPlace) {
                $selected[] = 'pay';
            }
            
            if ($hasSelectedBankAndCase === true) {
                $form->info .= tr("|*<br><span style='color:darkgreen'>|Избрани са едновременно каса и банкова сметка! Потвърдете че плащането е на момента или редактирайте сделката|*.</span>");
            }
        }
        
        $form->setDefault('action', implode(',', $selected));
        $form->input();
        $this->invoke('AfterInputSelectActionForm', array(&$form, $rec));
        
        // След като формата се изпрати
        if ($form->isSubmitted()) {
            
            // обновяване на записа с избраните операции
            $form->rec->action = 'activate' . (($form->rec->action) ? ',' : '') . $form->rec->action;
            $rec->contoActions = $form->rec->action;
            $rec->isContable = ($form->rec->action == 'activate') ? 'activate' : 'yes';

            $actions = type_Set::toArray($form->rec->action);
            if (!empty($actions['pay']) && empty($rec->caseId)){
                $rec->caseId = cash_Cases::getCurrent('id', false);
            }

            $this->save($rec);
            
            // Ако се експедира и има склад, форсира се логване
            if (!empty($options['ship']) && isset($rec->shipmentStoreId) && $rec->shipmentStoreId != $curStoreId) {
                store_Stores::selectCurrent($rec->shipmentStoreId);
            }
            
            // Ако има сметка и се експедира, форсира се логване
            if (!empty($options['pay']) && isset($rec->caseId) && $rec->caseId != $curCaseId) {
                cash_Cases::selectCurrent($rec->caseId);
            }
            
            // Контиране на документа
            $this->logWrite('Избор на операция', $id);
            $contoRes = $this->conto($id);
            if ($contoRes !== false) {
                $this->invoke('AfterContoQuickSale', array($rec));
            } elseif (!doc_ApprovalRequests::getWaiting($rec->containerId)) {

                // Избраните действия се пазят за контирането след одобрение
                $this->invoke('beforeContoRedirectError', array($rec));
            }
            
            // Редирект
            return new Redirect(array($this, 'single', $id));
        }
        
        $form->toolbar->addSbBtn('Активиране/Контиране', 'save', 'ef_icon = img/16/tick-circle-frame.png');
        $form->toolbar->addBtn('Отказ', array($this, 'single', $id), 'ef_icon = img/16/close-red.png');
        
        // Рендиране на формата
        $tpl = $this->renderWrapping($form->renderHtml());
        core_Form::preventDoubleSubmission($tpl, $form);
        
        return $tpl;
    }
    
    
    /**
     * Приключва остарелите сделки
     */
    public function closeOldDeals($olderThan, $closeDocName, $limit)
    {
        $className = get_called_class();

        $now = dt::now();
        $today = dt::today();
        $oldBefore = dt::addSecs(-1 * $olderThan, $now);

        expect(cls::haveInterface('bgerp_DealAggregatorIntf', $className));
        $query = $className::getQuery();
        $ClosedDeals = cls::get($closeDocName);
        $conf = core_Packs::getConfig('acc');
        $tolerance = $conf->ACC_MONEY_TOLERANCE;
        
        // Нишката им да е модифицирана преди зададеното време
        $query->EXT('threadModifiedOn', 'doc_Threads', 'externalName=last,externalKey=threadId');

        // Закръглената оставаща сума за плащане
        $query->XPR('toInvoice', 'double', 'ROUND(#amountDelivered - COALESCE(#amountInvoiced, 0), 2)');
        $query->XPR('deliveredRound', 'double', 'ROUND(#amountDelivered, 2)');
        $percent = deals_Setup::get('CLOSE_UNDELIVERED_OVER');
        $percent = (!empty($percent)) ? $percent : 1;
        $query->XPR('minDelivered', 'double', "ROUND(#amountDeal * {$percent}, 2)");
        
        // Само активни сделки
        $query->where("#state = 'active'");
        $query->where('#amountDelivered IS NOT NULL AND #amountPaid IS NOT NULL');
        
        // Пропускат се и тези по които има още да се експедира
        $query->where('#minDelivered <= #deliveredRound');
        
        // На които треда им не е променян от определено време
        // Крайното салдо, и Аванса за фактуриране по сметката на сделката трябва да е в допустимия толеранс или да е NULL
        // При избран начин на плащане "Без плащане" салдото не е пречка за приключване
        $query->where("(#amountBl BETWEEN -{$tolerance} AND {$tolerance}) OR #paymentType = 'none'");
        $query->where("#amountInvoicedDownpaymentToDeduct BETWEEN -{$tolerance} AND {$tolerance} OR #amountInvoicedDownpaymentToDeduct IS NULL");
        $query->where("#threadModifiedOn <= '{$oldBefore}'");

        // Ако трябва да се фактурират и са доставеното - фактурираното е в допустими граници или не трябва да се фактурират
        $query->where("(#makeInvoice = 'yes' || #makeInvoice IS NULL) AND #toInvoice BETWEEN -{$tolerance} AND {$tolerance}");
        $query->orWhere("#makeInvoice = 'no'");

        // Ако няма намерени сделки отговарящи на условията пропускат се
        $foundDealsArr = $query->fetchAll();
        if(!countR($foundDealsArr)) return;

        // В кои нишки от посочените сделки има контиращи документи на заявка/чернова
        $closeDealThreads = arr::extractValuesFromArray($foundDealsArr, 'threadId');
        $contoClasses = core_Classes::getOptionsByInterface('acc_TransactionSourceIntf', 'id');
        $cQuery = doc_Containers::getQuery();
        $cQuery->where("#state IN ('pending', 'draft')");
        $cQuery->in('docClass', $contoClasses);
        $cQuery->show('threadId,docClass,docId');
        $cQuery->in('threadId', $closeDealThreads);
        $draftAndPendingDocuments = $draftAndPendingDates = array();
        while($cRec = $cQuery->fetch()){
            $draftAndPendingDocuments[$cRec->docClass][$cRec->docId] = $cRec->threadId;
        }

        // От нишките в които има контиращи документи на заявка/чернова
        // се извличат вальора и логистичните дати и се групират в масив по нишката
        foreach ($draftAndPendingDocuments as $dClass => $docArr){
            $documentDateFields = array();
            $DClass = cls::get($dClass);
            if(isset($DClass->valiorFld)){
                $documentDateFields[] = $DClass->valiorFld;
            }
            if(cls::haveInterface('store_iface_DocumentIntf', $DClass)){
                $documentDateFields = array_merge($documentDateFields, array_keys($DClass->getShipmentDateFields()));
            }
            if(countR($documentDateFields)){
                $dQuery = $DClass->getQuery();
                $dQuery->in('id', array_keys($docArr));
                $showFields = implode(',', $documentDateFields) . ",threadId";
                $dQuery->show($showFields);

                while($dRec = $dQuery->fetch()){
                    foreach ($documentDateFields as $dField){
                        if(!empty($dRec->{$dField})){
                            $draftAndPendingDates[$dRec->threadId][] = $dRec->{$dField};
                        } elseif($dField == $DClass->valiorFld){
                            $draftAndPendingDates[$dRec->threadId][] = $today;
                        }
                    }
                }
            }
        }

        $count = 0;
        foreach ($foundDealsArr as $dRec){
            $closeErr = $ClosedDeals->getContoBtnErrStr((object)array('threadId' => $dRec->threadId));
           if(!empty($closeErr)) continue;

            // Ако в нишката на сделката има контиращ документ на заявка/чернова
            if(array_key_exists($dRec->threadId, $draftAndPendingDates)){
                // Ако поне една от датите им е след СЕГА, няма да се бие нотификация
                // т.е ще се бие нотификацията САМО ако всички дати са в миналото
                $datesAfterNow = array_filter($draftAndPendingDates[$dRec->threadId], function($a) use ($now){return $a >= $now;});

                if(!countR($datesAfterNow)){
                    $notificationUrl = array('doc_Containers', 'list', "threadId" => $dRec->threadId);
                    // Изпращане на нотификация на създателя ѝ, че няма да се затвори автоматично докато има документи на чернова/заявка
                    bgerp_Notifications::add("|*#{$this->getHandle($dRec->id)} |не може да бъде автоматично приключена, защото има счетоводни документи на заявка/чернова", $notificationUrl, $dRec->createdBy);
                }

                // При всички положения няма да се приключва сделката
                continue;
            }

            // Ако в сделката няма счетоводни/контиращи документи
            try {

                // Създава се нов приключващ документ и се контира
                $count++;
                $closeId = $ClosedDeals->create($className, $dRec);
                $ClosedDeals->conto($closeId);
                $ClosedDeals->logWrite('Автоматично контиране на документа', $closeId);

                // Достигне ли се до желаната бройка - спира се до тук
                if($count >= $limit) break;
            } catch (core_exception_Expect $e) {
                reportException($e);
            }
        }
    }
    
    
    /**
     * Проверява дали сделките са с просрочено плащане
     */
    public function checkPayments($overdueDelay)
    {
        $Class = cls::get(get_called_class());
        $now = dt::now();
        expect(cls::haveInterface('bgerp_DealAggregatorIntf', $Class));
        
        // Проверяват се всички активирани и продажби с чакащо плащане или просрочените
        $query = $Class->getQuery();
        $query->where("#state = 'active'");
        $query->where("ADDDATE(#modifiedOn, INTERVAL {$overdueDelay} SECOND) <= '{$now}'");
        while ($rec = $query->fetch()) {
            try {
                $rec->paymentState = $Class->getPaymentState($rec);
                $Class->save_($rec, 'paymentState,overdueAmountPerDays,overdueAmount');
            } catch (core_exception_Expect $e) {
                reportException($e);
                continue;
           }
        }
    }


    /**
     * Преизчислява платежното състояние на обединените в друга сделка просрочени сделки
     */
    public function callback_recalcMergedOverduePaymentStates()
    {
        $query = $this->getQuery();
        $query->where("#closeWith IS NOT NULL AND #paymentState = 'overdue'");
        $recs = $query->fetchAll();
        core_App::setTimeLimit(countR($recs) * 0.5, false, 60);

        foreach ($recs as $rec) {
            try {
                $rec->paymentState = $this->getPaymentState($rec);
                $this->save_($rec, 'paymentState,overdueAmountPerDays,overdueAmount');
            } catch (core_exception_Expect $e) {
                reportException($e);
            }
        }
    }


    /**
     * Връща всички артикули от сделката (продажба/покупка), годни за Задание за
     * производство. Общо за sales_Sales/purchase_Purchases - detail класа и
     * master key-полето, свързващо детайла с мастъра, се вземат динамично от
     * $this->mainDetail/$Detail->masterKey (същия идиом като updateMaster_()
     * по-долу в този файл), не са хардкоднати - purchase_PurchasesDetails
     * реферира мастъра си като requestId, не purchaseId.
     *
     * @param int|stdClass $id - ид или запис
     * @param boolean $onlyActive - дали да са само активните артикули
     * @param string|null $jobType - вид задание (manifacture|disassembly)
     *
     * @return array $res - масив с годните артикули
     */
    public static function getProducts4Job($id, $onlyActive = false, $jobType = null)
    {
        $res = array();
        $rec = static::fetchRec($id);
        $mvc = cls::get(get_called_class());
        $Detail = cls::get($mvc->mainDetail);

        $query = $Detail->getQuery();
        $query->where("#{$Detail->masterKey} = {$rec->id}");
        $query->EXT('canManifacture', 'cat_Products', 'externalName=canManifacture,externalKey=productId');
        $query->EXT('canConvert', 'cat_Products', 'externalName=canConvert,externalKey=productId');
        $query->EXT('canStore', 'cat_Products', 'externalName=canStore,externalKey=productId');
        $query->EXT('generic', 'cat_Products', 'externalName=generic,externalKey=productId');
        $query->EXT('code', 'cat_Products', 'externalName=code,externalKey=productId');
        if ($jobType == 'manifacture') {
            $query->where("#canManifacture = 'yes'");
        } elseif ($jobType == 'disassembly') {
            $query->where("#canConvert = 'yes' AND #canStore = 'yes'");
        } else {
            $query->where("#canManifacture = 'yes' OR (#canConvert = 'yes' AND #canStore = 'yes')");
        }
        $query->where("#generic IS NULL OR #generic != 'yes'");
        $query->orderBy('id', 'ASC');
        $query->XPR('codeExp', 'varchar', "LOWER(COALESCE(#code, CONCAT('Art', #id)))");
        $query->show('productId,packagingId,codeExp');

        if($onlyActive){
            $query->EXT('state', 'cat_Products', 'externalName=state,externalKey=productId');
            $query->where("#state = 'active'");
        }

        // Извличане на кода и рефа (ако има ценова листа за контрагента), за да
        // са готови за сортиране
        $productArr = array();
        $listSysId = ($mvc instanceof sales_Sales) ? 'salesList' : 'purchaseList';
        $listId = cond_Parameters::getParameter($rec->contragentClassId, $rec->contragentId, $listSysId);
        while($dRec = $query->fetch()){
            $productArr[$dRec->productId] = (object)array('productId' => $dRec->productId, 'code' => $dRec->codeExp);
            if (isset($listId)) {
                $productArr[$dRec->productId]->reff = cat_Listings::getReffByProductId($listId, $dRec->productId, $dRec->packagingId ?? null);
            }
        }

        // Сортиране на артикулите, както сa подредени в сделката
        $detailOrderBy = $rec->detailOrderBy;
        if($detailOrderBy == 'code'){
            arr::sortObjects($productArr, 'code', 'ASC', 'natural');
        } elseif($detailOrderBy == 'reff' && isset($listId)){
            arr::sortObjects($productArr, 'reff', 'ASC', 'natural');
        }

        $productArr = array_keys($productArr);
        foreach ($productArr as $productId){
            $res[$productId] = cat_Products::getTitleById($productId, false);
        }

        return $res;
    }


    /**
     * За избран набор от артикули - опаковки и количества, в които участват в
     * сделката (продажба/покупка). Използва се от planning_Jobs за дефолтите на
     * productId/packagingId/packQuantity при създаване на Задание.
     *
     * @param int   $id         - ид на продажбата/покупката
     * @param array $productIds - артикули, за които да върне опаковки/к-ва
     *
     * @return array [productId => [packagingId => packQuantity]]
     */
    public static function getProductPacksInDeal($id, array $productIds)
    {
        $res = array();
        if (!countR($productIds)) {

            return $res;
        }

        $mvc = cls::get(get_called_class());
        $Detail = cls::get($mvc->mainDetail);

        $query = $Detail->getQuery();
        $query->where("#{$Detail->masterKey} = {$id}");
        $query->in('productId', $productIds);
        $query->show('productId,packagingId,packQuantity');
        while($dRec = $query->fetch()){
            $res[$dRec->productId][$dRec->packagingId] = $dRec->packQuantity;
        }

        return $res;
    }


    /**
     * След подготовка на сингъла - подготвя информацията за Заданията за
     * производство над сделката (продажба/покупка). Споделено между
     * sales_Sales и purchase_Purchases.
     */
    public static function on_AfterPrepareSingle($mvc, &$res, &$data)
    {
        // Заданията са само за екран - не и при печат/експорт
        if (Mode::is('printing') || Mode::is('text', 'xhtml')) return;

        $rec = $data->rec ?? null;
        $containerId = $rec->containerId ?? null;
        if ($containerId && Request::get("docTab{$containerId}") === 'DealDocuments') return;

        if (haveRole('ceo,planning,sales,purchase,store,job')) {
            $dealTab = Request::get('dealTab');
            if (empty($dealTab) || $dealTab == 'Statistic') {
                $mvc->prepareJobsInfo($data);
            }
        }
    }


    /**
     * След рендиране на единичния изглед - рендира информацията за Заданията,
     * подготвена в prepareJobsInfo(). Споделено между sales_Sales и
     * purchase_Purchases.
     */
    public static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        if (isset($data->jobs) && is_array($data->jobs) === true) {
            $mvc->renderJobsInfo($tpl, $data);
        }
    }


    /**
     * Подготвяме информацията за наличните задания към артикули от сделката
     * (продажба/покупка). Кой FK ключ на planning_Jobs да се ползва се决ва от
     * $this->jobSourceField, деклариран на конкретния наследник.
     *
     * @param stdClass $data
     *
     * @return void
     */
    protected function prepareJobsInfo($data)
    {
        $rec = $data->rec;
        $jobField = $this->jobSourceField;
        if (empty($jobField)) {

            return;
        }

        $products = static::getProducts4Job($data->rec);
        if (!countR($products)) {
            return;
        }

        $jQuery = planning_Jobs::getQuery();
        $jQuery->in('productId', array_keys($products));
        $jQuery->where("#{$jobField} = {$rec->id}");
        $jQuery->XPR('order', 'int', "(CASE #state WHEN 'draft' THEN 1 WHEN 'active' THEN 2 WHEN 'stopped' THEN 3 WHEN 'wakeup' THEN 4 WHEN 'closed' THEN 5 ELSE 3 END)");
        $jQuery->orderBy('order', 'ASC');

        $fields = cls::get('planning_Jobs')->selectFields();
        $fields['-list'] = true;
        $fields['-deal'] = true;

        $data->jobs = array();
        while ($jRec = $jQuery->fetch()) {
            $data->jobs[$jRec->id] = planning_Jobs::recToVerbal($jRec, $fields);
        }

        foreach (array('manifacture', 'disassembly') as $jobType) {
            $jobRec = (object) array($jobField => $rec->id, 'type' => $jobType);
            if (countR(static::getProducts4Job($rec, true, $jobType)) && planning_Jobs::haveRightFor('add', $jobRec)) {
                $data->addJobUrls[$jobType] = array('planning_Jobs', 'add', $jobField => $rec->id, 'type' => $jobType, 'foreignId' => $rec->containerId, 'ret_url' => true);
                if(doc_Threads::haveRightFor('single', $rec->threadId)){
                    $data->addJobUrls[$jobType]['threadId'] = $rec->threadId;
                }
            }
        }
    }


    /**
     * Рендиране на информацията на заданията
     *
     * @param core_ET  $tpl
     * @param stdClass $data
     */
    protected function renderJobsInfo(&$tpl, $data)
    {
        // Полетата на мениджъра са споделени, а тези заглавия важат само в договора.
        $jobsMvc = clone cls::get('planning_Jobs');
        foreach (arr::make('packQuantity=Планирано,quantityFromTasks=Произведено,quantityProduced=Заскладено') as $name => $hint) {
            $field = clone $jobsMvc->getField($name);
            $field->thAttr = array('title' => $hint, 'class' => 'centered') + arr::make($field->thAttr ?? null);
            $jobsMvc->fields[$name] = $field;
        }

        $table = cls::get('core_TableView', array('mvc' => $jobsMvc, 'cellHintFields' => array('title' => 'titleHint')));
        $jobsTable = $table->get($data->jobs, 'title=Задание,dueDate=Падеж,packQuantity=План,quantityFromTasks=Произв.,quantityProduced=В склад,packagingId=Мярка');
        $jobTpl = new core_ET("<div style='margin-top:6px'>[#table#]</div>");
        $jobTpl->replace($jobsTable, 'table');
        $tpl->replace($jobTpl, 'JOB_INFO');

        if (isset($data->addJobUrls)) {
            $addLinks = '';

            // Линкове с вид на бутон, за да могат да се отварят в нов таб
            $btnAttr = Mode::is('screenMode', 'narrow') ? 'class=button' : 'ef_icon=img/16/add.png,class=button';
            if (isset($data->addJobUrls['manifacture'])) {
                $addLinks .= ht::createLink('Производство', $data->addJobUrls['manifacture'], false, "{$btnAttr},title=Създаване на ново задание за производство");
            }
            if (isset($data->addJobUrls['disassembly'])) {
                $addLinks .= ht::createLink('Разпад', $data->addJobUrls['disassembly'], false, "{$btnAttr},title=Създаване на ново задание за разпад");
            }
            $tpl->replace($addLinks, 'JOB_ADD_BTN');
        }
    }


    /**
     * Извиква се преди рендирането на 'опаковката'
     */
    public static function on_AfterRenderSingleLayout($mvc, &$tpl, &$data)
    {
        if ($data->paymentPlan ?? null) {
            $tpl->placeObject($data->paymentPlan);
        }
        
        if(!$data->rec->amountInvoicedDownpayment && !$data->rec->amountInvoicedDownpaymentToDeduct){
            $tpl->removeBlock('INVOICE_DOWNPAYMENT_TH');
            $tpl->removeBlock('INVOICE_DOWNPAYMENT_TD');
            $tpl->removeBlock('INVOICE_DOWNPAYMENT_DEDUCTED_TD');
            $tpl->removeBlock('INVOICE_DOWNPAYMENT_DEDUCTED_TH');
        }

        deals_Helper::renderVatDataLayout($tpl, $mvc, $mvc->_total->vats ?? null, $data->row);
    }
    
    
    /*
     * API за генериране на сделка
     */
    
    
    /**
     * Метод за бързо създаване на чернова сделка към контрагент
     *
     * @param mixed $contragentClass - ид/инстанция/име на класа на котрагента
     * @param int   $contragentId    - ид на контрагента
     * @param array $fields          - стойности на полетата на сделката
     *
     * 		o $fields['valior']                - вальор (ако няма е текущата дата)
     * 		o $fields['reff']                  - вашия реф на продажбата
     * 		o $fields['currencyId']            - код на валута (ако няма е основната за периода)
     * 		o $fields['currencyRate']          - курс към валутата (ако няма е този към основната валута)
     * 		o $fields['paymentMethodId']       - ид на платежен метод (Ако няма е плащане в брой, @see cond_PaymentMethods)
     * 		o $fields['chargeVat']             - да се начислява ли ДДС - separate=Отделен ред за ДДС, yes=Да, exempt=Освободено,no=Без начисляване(ако няма, се определя според контрагента)
     * 		o $fields['shipmentStoreId']       - ид на склад (@see store_Stores)
     * 		o $fields['deliveryTermId']        - ид на метод на доставка (@see cond_DeliveryTerms)
     *  	o $fields['deliveryCalcTransport'] - дали да се начислява скрит транспорт, ако условието е такова (само за продажба)
     * 		o $fields['deliveryLocationId']    - ид на локация за доставка (@see crm_Locations)
     * 		o $fields['deliveryTime']          - дата на доставка
     *      o $fields['deliveryData']          - други данни за доставка
     * 		o $fields['dealerId']              - ид на потребител търговец
     *      o $fields['bankAccountId']         - банкова сметка
     * 		o $fields['initiatorId']           - ид на потребител инициатора (ако няма е отговорника на контрагента)
     * 		o $fields['caseId']                - ид на каса (@see cash_Cases)
     * 		o $fields['note'] 				   - бележки за сделката
     * 		o $fields['originId'] 			   - източник на документа
     *		o $fields['makeInvoice'] 		   - изисквали се фактура или не (yes = Да, no = Не), По дефолт 'yes'
     *		o $fields['template'] 		       - бележки за сделката
     *      o $fields['receiptId']             - информативно от коя бележка е
     *      o $fields['onlineSale']            - дали е онлайн продажба
     *      o $fields['priceListId']           - ценова политика
     * @param int|null $createdId - ид на сделката веднага след записа, 0 ако записът е опитан без ид
     *
     * @return mixed $id/FALSE - ид на запис или FALSE
     */
    public static function createNewDraft($contragentClass, $contragentId, $fields = array(), &$createdId = null)
    {
        $contragentClass = cls::get($contragentClass);
        expect($cRec = $contragentClass->fetch($contragentId));
        expect($cRec->state != 'rejected' && $cRec->state != 'closed', "Контрагента е затворен или оттеглен");
        
        // Намираме всички полета, които не са скрити или не се инпутват, те са ни позволените полета
        $me = cls::get(get_called_class());
        $fields = arr::make($fields);
        $allowedFields = $me->selectFields("#input != 'none' AND #input != 'hidden'");
        $allowedFields['originId'] = true;
        $allowedFields['currencyRate'] = true;
        $allowedFields['deliveryTermId'] = true;
        $allowedFields['receiptId'] = true;
        $allowedFields['onlineSale'] = true;
        $allowedFields['deliveryData'] = true;
        $allowedFields['deliveryCalcTransport'] = true;
        $allowedFields['deliveryAdress'] = true;
        $allowedFields['note'] = true;
        if(core_Packs::isInstalled('voucher')) {
            $allowedFields['voucherId'] = true;
        }
        if(core_Packs::isInstalled('holding') && isset($me->ownCompanyFieldName)) {
            $allowedFields[$me->ownCompanyFieldName] = true;
        }

        // Проверяваме подадените полета дали са позволени
        if (countR($fields)) {
            foreach ($fields as $fld => $value) {
                expect(array_key_exists($fld, $allowedFields), $fld);
            }
        }
        
        // Ако има склад, съществува ли?
        if (isset($fields['shipmentStoreId'])) {
            expect(store_Stores::fetch($fields['shipmentStoreId']));
        }
        
        // Ако има каса, съществува ли?
        if (isset($fields['caseId'])) {
            expect(cash_Cases::fetch($fields['caseId']));
        }
        
        // Ако има условие на доставка, съществува ли?
        if (isset($fields['deliveryTermId'])) {
            expect(cond_DeliveryTerms::fetch($fields['deliveryTermId']));
        }
        
        // Ако има платежен метод, съществува ли?
        if (isset($fields['paymentMethodId'])) {
            $paymentRec = cond_PaymentMethods::fetch($fields['paymentMethodId']);
            expect($paymentRec);
            if(!empty($paymentRec->type)){
                $fields['paymentType'] = $paymentRec->type;
            }
        }
        
        // Форсираме папката на клиента
        $fields['folderId'] = $contragentClass::forceCoverAndFolder($contragentId);
        
        // Ако е зададен шаблон, съществува ли?
        if (isset($fields['template'])) {
            expect(doc_TplManager::fetch($fields['template']));
        } else {
            $fields['template'] = $me->getDefaultTemplate((object) array('folderId' => $fields['folderId']));
        }
        
        // Ако не е подадена дата, това е сегашната
        $fields['valior'] = (empty($fields['valior'])) ? null : $fields['valior'];
        
        // Записваме данните на контрагента
        $fields['contragentClassId'] = $contragentClass->getClassId();
        $fields['contragentId'] = $contragentId;
        $fields['currencyId'] = (isset($fields['currencyId'])) ? $fields['currencyId'] : cond_plg_DefaultValues::getDefaultValue($me, $fields['folderId'], 'currencyId');

        // Ако няма курс, това е този за основната валута
        if (empty($fields['currencyRate'])) {
            $fields['currencyRate'] = currency_CurrencyRates::getRate($fields['valior'], $fields['currencyId'], null);
            expect($fields['currencyRate']);
        }

        if (!empty($fields['deliveryAdress'])) {
            expect(drdata_Address::parsePlace($fields['deliveryAdress']), 'Адресът трябва да съдържа държава и пощенски код');
        }

        // Състояние на плащането, чакащо
        $fields['paymentState'] = 'pending';
        if(isset($fields['vatExceptionId'])) {
            expect(cond_VatExceptions::fetch($fields['vatExceptionId']), 'Няма такова ДДС основание');
        }

        // Избраната наша фирма ще се запише само ако е инсталиран пакета
        if(isset($me->ownCompanyFieldName) && isset($fields[$me->ownCompanyFieldName])){
            if(core_Packs::isInstalled('holding')){
                $ownCompanyRec = holding_Companies::getRec($fields[$me->ownCompanyFieldName]);
                expect(is_object($ownCompanyRec), 'Невалидна наша фирма');
            } else {
                unset($fields[$me->ownCompanyFieldName]);
            }
        }

        // Опиваме се да запишем мастъра на сделката
        $rec = (object)$fields;

        // Ако не е подадено да се начислявали ддс, определяме от контрагента
        if (empty($fields['chargeVat'])) {
            $rec->chargeVat = cond_plg_DefaultValues::getDefValueByStrategy($me, $rec, 'chargeVat', 'defMethod');
        }

        // Ако не е подадено да се начислявали ддс, определяме от контрагента
        if (empty($fields['makeInvoice'])) {
            $rec->makeInvoice = cond_plg_DefaultValues::getDefValueByStrategy($me, $rec, 'makeInvoice', 'lastDocUser|lastDoc');
            $rec->makeInvoice = $rec->makeInvoice ?? 'yes';
        }
        if(empty($fields['shipmentStoreId'])) {
            $rec->shipmentStoreId = cond_plg_DefaultValues::getDefValueByStrategy($me, $rec, 'shipmentStoreId', 'defMethod');
        }
        $rec->deliveryTermId = (empty($fields['deliveryTermId'])) ? cond_plg_DefaultValues::getDefValueByStrategy($me, $rec, 'deliveryTermId', 'clientCondition|lastDocUser|lastDoc') : $rec->deliveryTermId;
        $rec->paymentMethodId = (empty($fields['paymentMethodId'])) ? cond_plg_DefaultValues::getDefValueByStrategy($me, $rec, 'paymentMethodId', 'clientCondition|lastDocUser|lastDoc') : $rec->paymentMethodId;
        if (!empty($rec->paymentMethodId) && empty($rec->paymentType)) {
            $rec->paymentType = cond_PaymentMethods::fetchField($rec->paymentMethodId, 'type');
        }

        if($me instanceof sales_Sales){
            // Условието може да е дошло и от дефолтите, не само от $fields
            if(!empty($rec->deliveryTermId)){
                if(cond_DeliveryTerms::getTransportCalculator($rec->deliveryTermId)){
                    $rec->deliveryCalcTransport = $fields['deliveryCalcTransport'] ?? cond_DeliveryTerms::fetchField($rec->deliveryTermId, 'calcCost');
                }
            }
        }

        if(isset($fields['bankAccountId'])) {
            $rec->bankAccountId = $fields['bankAccountId'];
        }

        if (($fields['onlineSale'] ?? null) === true) {
            $rec->_onlineSale = true;
        }
        
        if (isset($fields['receiptId'])) {
            $rec->_receiptId = $fields['receiptId'];
        }

        // Ид-то се връща веднага след записа, дори ако следващите стъпки прекъснат; 0 - записът е опитан без ид
        $createdId = 0;
        try {
            $id = $me->save($rec);
        } finally {
            $createdId = (int) ($rec->id ?? 0);
        }

        if ($id) {
            if(core_Packs::isInstalled('voucher')) {
                if(isset($rec->voucherId)) {
                    voucher_Cards::mark($rec->voucherId, 'used', $me->getClassId(), $rec->id);
                }
            }

            doc_ThreadUsers::addShared($rec->threadId, $rec->containerId, core_Users::getCurrent());

            return $id;
        }
        
        return false;
    }
    
    
    /**
     * Добавя нов ред в главния детайл на чернова сделка.
     * Ако има вече такъв артикул добавен към сделката, наслагва к-то, цената и отстъпката
     * на новия запис към съществуващия (цените и отстъпките стават по средно притеглени)
     *
     * @param int    $id            - ид на сделка
     * @param int    $productId     - ид на артикул
     * @param float  $packQuantity  - количество продадени опаковки (ако няма опаковки е цялото количество)
     * @param float  $price         - цена на единична бройка в основната мярка (ако не е подадена, определя се от политиката)
     * @param int    $packagingId   - ид на опаковка (не е задължителна)
     * @param float  $discount      - отстъпка между 0(0%) и 1(100%) (не е задължителна)
     * @param float  $tolerance     - толеранс между 0(0%) и 1(100%) (не е задължителен)
     * @param string $term          - срок (не е задължителен)
     * @param string $notes         - забележки
     * @param  string $batch        - партида
     * @param  string $autoDiscount - авт. отстъпка
     *
     * @return mixed $id/FALSE     - ид на запис или FALSE
     */
    public static function addRow($id, $productId, $packQuantity, $price = null, $packagingId = null, $discount = null, $tolerance = null, $term = null, $notes = null, $batch = null, $autoDiscount = null)
    {
        $me = cls::get(get_called_class());
        $Detail = cls::get($me->mainDetail);
        
        expect($rec = $me->fetch($id));
        expect($rec->state == 'draft');
        
        // Дали отстъпката е между 0 и 1
        if (isset($discount)) {
            expect($discount >= 0 && $discount <= 1);
        }

        if (isset($autoDiscount)) {
            expect($autoDiscount >= 0 && $autoDiscount <= 1);
        }

        // Дали толеранса е между 0 и 1
        if (isset($tolerance)) {
            expect($tolerance >= 0 && $tolerance <= 1);
        }
        
        if (!empty($term)) {
            expect($term = cls::get('type_Time')->fromVerbal($term));
        }
        
        // Трябва да има такъв продукт и опаковка
        expect(cat_Products::fetchField($productId, 'id'));
        if (isset($packagingId)) {
            expect(cat_UoM::fetchField($packagingId, 'id'));
        }
        
        if (isset($notes)) {
            $notes = cls::get('type_Richtext')->fromVerbal($notes);
        }
        
        // Броят единици в опаковка се определя от информацията за продукта
        $productInfo = cat_Products::getProductInfo($productId);
        if (empty($packagingId)) {
            $packagingId = $productInfo->productRec->measureId;
        }
        
        $quantityInPack = isset($productInfo->packagings[$packagingId]) ? $productInfo->packagings[$packagingId]->quantity : 1;
        
        // Ако няма цена, опитваме се да я намерим от съответната ценова политика
        if (empty($price)) {
            $listId = !empty($rec->priceListId) ? $rec->priceListId : null;
            $Policy = (isset($Detail->Policy)) ? $Detail->Policy : cls::get('price_ListToCustomers');
            $policyInfo = $Policy->getPriceInfo($rec->contragentClassId, $rec->contragentId, $productId, $packagingId, $quantityInPack * $packQuantity, $rec->valior, 1, 'no', $listId);
            $price = $policyInfo->price;
            if (!isset($discount) && isset($policyInfo->discount)) {
                $discount = $policyInfo->discount;
            }
            
            $price = ($price) ? $price : cat_Products::getPrimeCost($productId, null, null, null);
        }

        $packQuantity = cls::get('type_Double')->fromVerbal($packQuantity);
        
        // Подготвяме детайла
        $dRec = (object) array($Detail->masterKey => $id,
            'productId' => $productId,
            'packagingId' => $packagingId,
            'quantity' => $quantityInPack * $packQuantity,
            'discount' => $discount,
            'tolerance' => $tolerance,
            'term' => $term,
            'price' => $price,
            'quantityInPack' => $quantityInPack,
            'autoDiscount' => $autoDiscount,
            'notes' => $notes,
        );

        // Проверяваме дали въвдения детайл е уникален
        $exRec = null;
        if($Detail->combineSameRecsWhenImport) {
            $exRec = deals_Helper::fetchExistingDetail($Detail, $id, null, $productId, $packagingId, $price, $discount, $tolerance, $term, null, null, $notes);
        }

        if (is_object($exRec)) {

            // Смятаме средно притеглената цена и отстъпка
            $nPrice = ($exRec->quantity * $exRec->price + $dRec->quantity * $dRec->price) / ($dRec->quantity + $exRec->quantity);
            $nDiscount = ($exRec->quantity * $exRec->discount + $dRec->quantity * $dRec->discount) / ($dRec->quantity + $exRec->quantity);
            if($tolerance) {
                $nTolerance = ($exRec->quantity * $exRec->tolerance + $dRec->quantity * $dRec->tolerance) / ($dRec->quantity + $exRec->quantity);
            }

            // Ъпдейтваме к-то, цената и отстъпката на записа с новите
            if ($term) {
                $exRec->term = max($exRec->term, $dRec->term);
            }

            $exRec->quantity += $dRec->quantity;
            $exRec->price = $nPrice;
            $exRec->discount = (empty($nDiscount)) ? null : round($nDiscount, 2);
            $exRec->tolerance = (!isset($nTolerance)) ? null : round($nTolerance, 2);

            $saveRec = $exRec;
        } else {
            $saveRec = $dRec;
        }

        if(!empty($batch) && core_Packs::isInstalled('batch')){
            $saveRec->autoAllocate = false;
            $saveRec->_clonedWithBatches = true;
        }

        // Ако е уникален, добавяме го
        $id = $Detail->save($saveRec);

        if(!empty($batch) && core_Packs::isInstalled('batch')){
            batch_BatchesInDocuments::saveBatches($Detail, $id, array($batch => $dRec->quantity), false, true);
        }
        
        // Връщаме резултата от записа
        return $id;
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        // Не може да се клонира ако потребителя няма достъп до папката
        if ($action == 'clonerec' && isset($rec)) {
            
            // Ако е контрактор може да клонира документите в споделените му папки
            if (core_Packs::isInstalled('colab') && core_Users::haveRole('partner', $userId)) {
                $colabFolders = colab_Folders::getSharedFolders($userId);
                
                if (!in_array($rec->folderId, $colabFolders)) {
                    $res = 'no_one';
                }
            } else {
                
                // Ако не е контрактор, трябва да има достъп до папката
                if (!doc_Folders::haveRightToFolder($rec->folderId, $userId)) {
                    $res = 'no_one';
                }
            }
        }
        
        // Документа не може да се прави на заявка/чернова ако няма поне един детайл
        if ($action == 'pending' && isset($rec)) {
            if ($res != 'no_one') {
                $Detail = cls::get($mvc->mainDetail);
                if (empty($rec->id)) {
                    $res = 'no_one';
                } elseif (!$Detail->fetch("#{$Detail->masterKey} = '{$rec->id}'")) {
                    $res = 'no_one';
                }
            }
        }
    }
    
    
    /**
     * Черновите сделки на контрагента, в които могат да се прехвърлят редовете на оферта
     *
     * @param int         $contragentClassId - клас на контрагента
     * @param int         $contragentId      - ид на контрагента
     * @param string      $currencyId        - валута на офертата
     * @param int|null    $quotationId       - ид на офертата
     *
     * @return array $options - [ид => заглавие]
     */
    public function getDraftsForQuotation($contragentClassId, $contragentId, $currencyId, $quotationId = null)
    {
        if($currencyId == 'BGN' && dt::today() >= acc_Setup::getEurozoneDate()) {
            $currencyId = "EUR";
        }
        $query = $this->getQuery();
        $query->where(array("#state = 'draft' AND #currencyId = '[#1#]' AND #contragentId = '[#2#]' AND #contragentClassId = '[#3#]'", $currencyId, $contragentId, $contragentClassId));
        $Quotation = cls::get($this->quotationClass);

        // Ако ще се създава към оферта - да се филтрира и по избраната наша фирма в нея, ако е инсталиран пакета за многофирменост
        if(core_Packs::isInstalled('holding')){
            if(isset($quotationId) && isset($Quotation->ownCompanyFieldName)){
                $quotationOwnCompanyId = $Quotation->fetchField($quotationId, $Quotation->ownCompanyFieldName);
                if(isset($quotationOwnCompanyId)){
                    $query->where("#{$this->ownCompanyFieldName} = {$quotationOwnCompanyId}");
                } else {
                    $query->where("#{$this->ownCompanyFieldName} IS NULL");
                }
            }
        }

        $options = array();
        while ($rec = $query->fetch()) {
            if ($this->haveRightFor('single', $rec)) {
                $options[$rec->id] = $this->getTitleById($rec->id, true);
            }
        }

        return $options;
    }


    /**
     * Екшън показващ форма за избор на чернова бележка от папката на даден контрагент
     */
    public function act_ChooseDraft()
    {
        $this->requireRightFor('edit');
        expect(core_Users::isPowerUser());
        expect($contragentClassId = Request::get('contragentClassId', 'int'));
        expect($contragentId = Request::get('contragentId', 'int'));
        expect($currencyId = Request::get('currencyId', 'varchar'));
        $quotationId = Request::get('quotationId', 'int');
        $options = $this->getDraftsForQuotation($contragentClassId, $contragentId, $currencyId, $quotationId);

        $retUrl = getRetUrl();
        
        // Ако няма опции, връщаме се назад
        if (!countR($options)) {
            $retUrl['stop'] = true;
            
            return new Redirect($retUrl);
        }
        
        // Подготвяме и показваме формата за избор на чернова оферта, ако има чернови
        $me = get_called_class();
        $form = cls::get('core_Form');
        $form->FLD('dealId', "key(mvc={$me},select=id,allowEmpty)", "caption={$this->singleTitle},mandatory");
        $form->setOptions('dealId', $options);
        
        $form->input();
        if ($form->isSubmitted()) {
            $retUrl['dealId'] = $form->rec->dealId;
            
            // Подаваме намерената форма в урл-то за връщане
            return new Redirect($retUrl);
        }

        $singleTitle = mb_strtolower($this->singleTitle);
        $rejectUrl = toUrl(array($this->quotationClass, 'single', $quotationId));
        $form->title = '|Прехвърляне в|* ' . $singleTitle . ' ' . tr('на') . ' ' . cls::get($this->quotationClass)->getFormTitleLink($quotationId);
        
        $forceUrl = $retUrl;
        $forceUrl['force'] = true;
        
        $form->toolbar->addSbBtn('Избор', 'save', 'ef_icon = img/16/cart_go.png, title = Избор на документа');
        $form->toolbar->addBtn("Нова {$singleTitle}", $forceUrl, "ef_icon = img/16/star_2.png, title = Създаване на нова {$singleTitle}");
        $form->toolbar->addBtn('Отказ', $rejectUrl, 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');
        
        if (core_Users::haveRole('partner')) {
            plg_ProtoWrapper::changeWrapper($this, 'cms_ExternalWrapper');
        }
        
        $tpl = $this->renderWrapping($form->renderHtml());
        core_Form::preventDoubleSubmission($tpl, $form);
        
        return $tpl;
    }


    /**
     * Артикули които да се заредят във фактурата/проформата, когато е създадена от
     * определен документ
     *
     * @param mixed               $id     - ид или запис на документа
     * @param deals_InvoiceMaster $forMvc - клас наследник на deals_InvoiceMaster в който ще наливаме детайлите
     * @param string $strategy - стратегия за намиране
     *
     * @return array $details         - масив с артикули готови за запис
     *               o productId      - ид на артикул
     *               o packagingId    - ид на опаковка/основна мярка
     *               o quantity       - количество опаковка
     *               o quantityInPack - количество в опаковката
     *               o discount       - отстъпка
     *               o price          - цена за единица от основната мярка
     *               o rate           - курса на документа
     */
    public function getDetailsFromSource($id, deals_InvoiceMaster $forMvc, $strategy)
    {
        $details = array();
        $rec = $this->fetchRec($id);
        $ForMvc = cls::get($forMvc);
        
        $info = $this->getAggregateDealInfo($rec);
        $products = $info->get('shippedProducts');
        $agreed = $info->get('products');
        $packs = $info->get('shippedPacks');

        if($strategy == 'onlyFromDeal') {
            $products = $agreed;
            foreach ($products as $product1) {
                if (!($ForMvc instanceof sales_Proformas)) {
                    $product1->price -= $product1->price * $product1->discount;
                    unset($product1->discount);
                }
            }
        }

        if (!countR($products)) return $details;

        $invoiced = array();
        $invoicedArr = $info->get('invoicedProducts');
        if(is_array($invoicedArr)){
            foreach ($invoicedArr as $iProduct){
                if(!array_key_exists($iProduct->productId, $invoiced)){
                    $invoiced[$iProduct->productId] = 0;
                }
                $invoiced[$iProduct->productId] += $iProduct->quantity;
            }
        }

        // Приспадане на фактурираното, ако има
        foreach ($products as $product) {
            $quantity = $product->quantity;
            if($strategy == 'shippedNotInvoiced') {
                $quantity -= $invoiced[$product->productId] ?? 0;
            }

            if ($quantity <= 0) continue;
            
            // Ако няма информация за експедираните опаковки, взимаме основната опаковка
            if (!isset($packs[$product->productId])) {
                $packs1 = cat_Products::getPacks($product->productId);
                $product->packagingId = key($packs1);
                
                $product->quantityInPack = 1;
                if ($pRec = cat_products_Packagings::getPack($product->productId, $product->packagingId)) {
                    $product->quantityInPack = $pRec->quantity;
                }
            } else {
                // Иначе взимаме най-удобната опаковка
                $product->quantityInPack = $packs[$product->productId]->inPack;
                $product->packagingId = $packs[$product->productId]->packagingId;
            }
            
            $dRec = clone $product;
            $dRec->discount = $product->discount ?? null;
            $dRec->price = ($product->amount ?? null) ? ($product->amount / $product->quantity) : $product->price;
            $dRec->quantity = $quantity / $product->quantityInPack;
            $dRec->rate = $rec->currencyRate;
            $details[] = $dRec;
        }

        if ($strategy == 'shippedNotInvoiced') {
            $details = $this->splitDetailsByRelatedProducts($rec, $details, $ForMvc);
        }
        
        return $details;
    }


    /**
     * Разделя редовете за фактуриране според артикула от сделката, за който са експедирани
     * (напр. резервна част за конкретно устройство и сериен номер)
     *
     * @param stdClass            $rec     - запис на сделката
     * @param array               $details - редовете за фактуриране
     * @param deals_InvoiceMaster $ForMvc  - фактурата
     *
     * @return array
     */
    protected function splitDetailsByRelatedProducts($rec, $details, $ForMvc)
    {
        if (!countR($details)) {
            return $details;
        }

        // Експедираните и фактурираните к-ва по артикул и свързан артикул, вкл. от обединените сделки
        $shipped = $invoiced = array();
        $invoiceClassId = $ForMvc->getClassId();
        $cQuery = doc_Containers::getQuery();
        $cQuery->in('threadId', deals_Helper::getCombinedThreads($rec->threadId));
        $cQuery->where("#state = 'active'");
        $cQuery->show('docClass,docId');
        while ($cRec = $cQuery->fetch()) {
            $Doc = cls::get($cRec->docClass);
            $isInvoice = ($cRec->docClass == $invoiceClassId);
            $detailName = $Doc->mainDetail ?? null;
            if (!$detailName || (!$isInvoice && !cls::isSubclass($detailName, 'deals_DeliveryDocumentDetail'))) {
                continue;
            }

            $docRec = $Doc->fetch($cRec->docId);
            if ($isInvoice) {
                if (!in_array($docRec->type ?? 'invoice', array('invoice', 'dc_note'))) {
                    continue;
                }

                $Detail = cls::get($detailName);
                foreach ($Doc->getInvoicedQuantities($docRec) as $iQuantity) {
                    $dRec = $iQuantity->rec;
                    $relatedProductId = $dRec->relatedProductId ?? null;
                    if (empty($relatedProductId) && !empty($dRec->clonedFromDetailId)) {
                        $relatedProductId = $Detail->fetchField($dRec->clonedFromDetailId, 'relatedProductId');
                    }

                    if (!empty($relatedProductId)) {
                        $invoiced[$dRec->productId][$relatedProductId] = ($invoiced[$dRec->productId][$relatedProductId] ?? 0) + $iQuantity->quantity;
                    }
                }

                continue;
            }

            $Detail = cls::get($detailName);
            $masterKey = $Detail->masterKey ?? null;
            if (!$masterKey) {
                continue;
            }

            $sign = (($docRec->isReverse ?? 'no') == 'yes') ? -1 : 1;
            $dQuery = $Detail->getQuery();
            $dQuery->where(array("#{$masterKey} = '[#1#]'", $cRec->docId));
            $dQuery->where("#relatedProductId IS NOT NULL");
            while ($dRec = $dQuery->fetch()) {
                $shipped[$dRec->productId][$dRec->relatedProductId] = ($shipped[$dRec->productId][$dRec->relatedProductId] ?? 0) + $sign * $dRec->quantity;
            }
        }

        if (!countR($shipped)) {
            return $details;
        }

        $res = array();
        foreach ($details as $dRec) {
            $quantityInPack = !empty($dRec->quantityInPack) ? $dRec->quantityInPack : 1;
            $remaining = $dRec->quantity * $quantityInPack;
            foreach ($shipped[$dRec->productId] ?? array() as $relatedProductId => $quantity) {
                $quantity = min($remaining, $quantity - ($invoiced[$dRec->productId][$relatedProductId] ?? 0));
                if (round($quantity, 5) <= 0) {
                    continue;
                }

                $noted = clone $dRec;
                $noted->relatedProductId = $relatedProductId;
                $noted->notes = deals_Helper::getRelatedProductNote($relatedProductId);
                $noted->quantity = $quantity / $quantityInPack;
                $res[] = $noted;
                $remaining -= $quantity;
            }

            if (round($remaining, 5) > 0) {
                $dRec->quantity = $remaining / $quantityInPack;
                $res[] = $dRec;
            }
        }

        return $res;
    }
    
    
    /**
     * След като документа става чакащ
     */
    public static function on_AfterSavePendingDocument($mvc, &$rec)
    {
        // Ако потребителя е партньор, то вальора на документа става датата на която е станал чакащ
        if (core_Users::haveRole('partner')) {
            $rec->valior = dt::today();
            $mvc->save($rec, 'valior');
        }
    }


    /**
     * След подготовка на табовете на документа
     * @see doc_plg_Tabs
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $data
     * @return void
     */
    protected static function on_AfterPrepareDocumentTabs($mvc, &$res, $data)
    {
        $rec = $data->rec ?? null;
        $tabs = $data->tabs ?? null;
        $containerId = $rec->containerId ?? null;
        if (!$containerId || !$tabs) return;

        $tabParam = "docTab{$containerId}";
        $url = getCurrentUrl();
        if (doc_plg_HidePrices::canSeePriceFields($mvc, $rec)) {
            $documentsUrl = $url;
            unset($documentsUrl['export']);
            $documentsUrl[$tabParam] = 'DealDocuments';
            $tabs->TAB('DealDocuments', 'Документи', $documentsUrl, null, 1.5);
        }

        // Добавяне на таб показващ поръчано/доставено
        if (($rec->state ?? null) != 'draft') {
            $url[$tabParam] = 'DealReport';
            $tabs->TAB('DealReport', '|Поръчано|* / |Доставено|*', $url, null, 3);
        }
    }


    /**
     * Справката зависи и от документи извън нишката, затова не се кешира с договора.
     */
    public static function on_BeforeGenerateCacheKey($mvc, &$res, $id, $cRec)
    {
        $containerId = $cRec->id ?? null;
        if ($containerId && Request::get("docTab{$containerId}") === 'DealDocuments') {
            $res = false;

            return false;
        }
    }


    /**
     * Зарежда справката само при избор на таба.
     */
    public function prepareDealDocuments(&$data)
    {
        $tabs = $data->tabs ?? null;
        if (!$tabs || !$tabs->hasTab('DealDocuments')) return;

        $data->dealDocuments = deals_DocumentSummary::prepare($this, $data->rec ?? null);
    }


    /**
     * Заменя статистиката със справката за документите.
     */
    public function renderDealDocuments(&$tpl, $data)
    {
        if (isset($data->dealDocuments)) {
            $tpl->replace(deals_DocumentSummary::render($data->dealDocuments), 'DEAL_DOCUMENTS');
            $tpl->removeBlock('STATISTIC_BAR');
        }
    }


    /**
     * Информация за логистичните данни
     *
     * @param mixed $rec - ид или запис на документ
     * @return array      - логистичните данни
     *
     *		string(2)     ['fromCountry']         - международното име на английски на държавата за натоварване
     * 		string|NULL   ['fromPCode']           - пощенски код на мястото за натоварване
     * 		string|NULL   ['fromPlace']           - град за натоварване
     * 		string|NULL   ['fromAddress']         - адрес за натоварване
     *  	string|NULL   ['fromCompany']         - фирма
     *   	string|NULL   ['fromPerson']          - лице
     *      string|NULL   ['fromPersonPhones']    - телефон на лицето
     *      string|NULL   ['fromLocationId']      - лице
     *      string|NULL   ['fromAddressInfo']     - особености
     *      string|NULL   ['fromAddressFeatures'] - особености на транспорта
     * 		datetime|NULL ['loadingTime']         - дата на натоварване
     * 		string(2)     ['toCountry']           - международното име на английски на държавата за разтоварване
     * 		string|NULL   ['toPCode']             - пощенски код на мястото за разтоварване
     * 		string|NULL   ['toPlace']             - град за разтоварване
     *  	string|NULL   ['toAddress']           - адрес за разтоварване
     *   	string|NULL   ['toCompany']           - фирма
     *   	string|NULL   ['toPerson']            - лице
     *      string|NULL   ['toLocationId']        - лице
     *      string|NULL   ['toPersonPhones']      - телефон на лицето
     *      string|NULL   ['toAddressInfo']       - особености
     *      string|NULL   ['toAddressFeatures']   - особености на транспорта
     *      string|NULL   ['instructions']        - инструкции
     * 		datetime|NULL ['deliveryTime']        - дата на разтоварване
     * 		text|NULL 	  ['conditions']          - други условия
     *		varchar|NULL  ['ourReff']             - наш реф
     * 		double|NULL   ['totalWeight']         - общо тегло
     * 		double|NULL   ['totalVolume']         - общ обем
     */
    public function getLogisticData($rec)
    {
        $rec = $this->fetchRec($rec);
        $ownCompanyId = core_Packs::isInstalled('holding') ? holding_plg_DealDocument::getOwnCompanyIdFromThread($rec) : crm_Setup::BGERP_OWN_COMPANY_ID;
        $ownCompany = crm_Companies::fetch($ownCompanyId);
        $ownCountryId = $ownCompany->country;

        $res = array();
        if(!array_key_exists($rec->folderId, self::$logisticDataCache['cData'])){
            self::$logisticDataCache['cData'][$rec->folderId] = doc_Folders::getContragentData($rec->folderId);
        }
        $contragentData = self::$logisticDataCache['cData'][$rec->folderId];
        $contragentCountryId = $contragentData->countryId;
        
        if (isset($rec->shipmentStoreId)) {
            if ($locationId = store_Stores::fetchField($rec->shipmentStoreId, 'locationId')) {
                if(!array_key_exists($locationId, self::$logisticDataCache['locationId'])) {
                    self::$logisticDataCache['locationId'][$locationId] = crm_Locations::fetch($locationId);
                }
                $storeLocation = self::$logisticDataCache['locationId'][$locationId];
                $ownCountryId = $storeLocation->countryId;
            }
        }
        
        if (isset($rec->deliveryLocationId)) {
            if(!array_key_exists($rec->deliveryLocationId, self::$logisticDataCache['locationId'])) {
                self::$logisticDataCache['locationId'][$rec->deliveryLocationId] = crm_Locations::fetch($rec->deliveryLocationId);
            }
            $contragentLocation = self::$logisticDataCache['locationId'][$rec->deliveryLocationId];
            $contragentCountryId = $contragentLocation->countryId;
        }

        if(!array_key_exists($ownCountryId, self::$logisticDataCache['countryId'])) {
            if($ownCountryId) {
                self::$logisticDataCache['countryId'][$ownCountryId] = drdata_Countries::fetchField($ownCountryId, 'commonName');
            }
        }
        $ownCountry = self::$logisticDataCache['countryId'][$ownCountryId] ?? null;

        if(!array_key_exists($contragentCountryId, self::$logisticDataCache['countryId'])) {
            if($contragentCountryId) {
                self::$logisticDataCache['countryId'][$contragentCountryId] = drdata_Countries::fetchField($contragentCountryId, 'commonName');
            }
        }
        $contragentCountry = self::$logisticDataCache['countryId'][$contragentCountryId] ?? null;
        $ownPart = ($this instanceof sales_Sales) ? 'from' : 'to';
        $contrPart = ($this instanceof sales_Sales) ? 'to' : 'from';

        $res["{$ownPart}Country"] = $ownCountry;
        if (isset($storeLocation)) {
            $res["{$ownPart}PCode"] = !empty($storeLocation->pCode) ? $storeLocation->pCode : null;
            $res["{$ownPart}Place"] = !empty($storeLocation->place) ? $storeLocation->place : null;
            $res["{$ownPart}Address"] = !empty($storeLocation->address) ? $storeLocation->address : null;
            $res["{$ownPart}Person"] = !empty($storeLocation->mol) ? $storeLocation->mol : null;
            $res["{$ownPart}LocationId"] = $storeLocation->id;
            $res["{$ownPart}AddressInfo"] = $storeLocation->specifics;
            $res["{$ownPart}AddressFeatures"] = $storeLocation->features;
        } else {
            $res["{$ownPart}PCode"] = !empty($ownCompany->pCode) ? $ownCompany->pCode : null;
            $res["{$ownPart}Place"] = !empty($ownCompany->place) ? $ownCompany->place : null;
            $res["{$ownPart}Address"] = !empty($ownCompany->address) ? $ownCompany->address : null;
        }

        if(!Mode::is('calcOnlyDeliveryPart')) {
            $res["{$ownPart}Company"] = $ownCompany->name;
            $personId = ($rec->dealerId) ? $rec->dealerId : (($rec->activatedBy) ? $rec->activatedBy : $rec->createdBy);
            $res["{$ownPart}Person"] = !empty($res["{$ownPart}Person"]) ? $res["{$ownPart}Person"] : core_Users::fetchField($personId, 'names');
            if($res["{$ownPart}Person"]){
                $personId = crm_Profiles::getPersonByUser($personId);
                if(isset($personId)){
                    $buzPhones = crm_Persons::fetchField($personId, 'buzTel');
                    if(!empty($buzPhones)){
                        $res["{$ownPart}PersonPhones"] = $buzPhones;
                    }
                }
            }
        }

        $res["{$contrPart}Country"] = $contragentCountry;
        $res["{$contrPart}Company"] = $contragentData->company;
        
        $parsedAddress = drdata_Address::parsePlace($rec->deliveryAdress);
        
        $cartRec = ($this instanceof sales_Sales && core_Packs::isInstalled('eshop')) ? eshop_Carts::fetch("#saleId = {$rec->id}") : null;
        if(is_object($cartRec)){
            $res["{$contrPart}Person"] = !empty($cartRec->personNames) ? $cartRec->personNames : null;
            $res["{$contrPart}PersonPhones"] = !empty($cartRec->tel) ? $cartRec->tel : null;
        }
        
        if (isset($contragentLocation)) {
            $res["{$contrPart}Country"] = !empty($contragentLocation->countryId) ? drdata_Countries::fetchField($contragentLocation->countryId, 'commonName') : null;
            $res["{$contrPart}PCode"] = !empty($contragentLocation->pCode) ? $contragentLocation->pCode : null;
            $res["{$contrPart}Place"] = !empty($contragentLocation->place) ? $contragentLocation->place : null;
            $res["{$contrPart}Address"] = !empty($contragentLocation->address) ? $contragentLocation->address : null;
            $res["{$contrPart}LocationId"] = $contragentLocation->id;
            $res["{$contrPart}AddressInfo"] = $contragentLocation->specifics;
            $res["{$contrPart}AddressFeatures"] = $contragentLocation->features;
            if(!empty($contragentLocation->mol) || !empty($contragentLocation->tel)){
                $res["{$contrPart}Person"] = !empty($contragentLocation->mol) ? $contragentLocation->mol : null;
                $res["{$contrPart}PersonPhones"] = !empty($contragentLocation->tel) ? $contragentLocation->tel : null;
            }
        } elseif(is_object($parsedAddress)) {
            $parsedCountryName = is_numeric($parsedAddress->countryId) ? drdata_Countries::fetchField($parsedAddress->countryId, 'commonName') : $parsedAddress->countryId;
            $res["{$contrPart}Country"] = !empty($parsedCountryName) ? $parsedCountryName : null;
            $res["{$contrPart}PCode"] = $parsedAddress->pCode ?? null;
        } elseif(is_object($cartRec)) {
            $res["{$contrPart}PCode"] = !empty($cartRec->deliveryPCode) ? $cartRec->deliveryPCode : null;
            $res["{$contrPart}Place"] = !empty($cartRec->deliveryPlace) ? $cartRec->deliveryPlace : null;
            $res["{$contrPart}Address"] = !empty($cartRec->deliveryAddress) ? $cartRec->deliveryAddress : null;
            
            $res["{$contrPart}Country"] = !empty($cartRec->deliveryCountry) ? drdata_Countries::fetchField($cartRec->deliveryCountry, 'commonName') : null;
            $res["instructions"] = !empty($cartRec->instruction) ? $cartRec->instruction : null;
        } else {
            $res["{$contrPart}PCode"] = !empty($contragentData->pCode) ? $contragentData->pCode : null;
            $res["{$contrPart}Place"] = !empty($contragentData->place) ? $contragentData->place : null;
            $res["{$contrPart}Address"] = !empty($contragentData->pAddress) ? $contragentData->pAddress : (!empty($contragentData->address) ? $contragentData->address : null);
            $res["{$contrPart}Person"] = !empty($contragentData->person) ? $contragentData->person : null;
            $res["{$contrPart}PersonPhones"] = $contragentData->pTel ?? null;
        }
        
        $delTime = (!empty($rec->deliveryTime)) ? $rec->deliveryTime : (!empty($rec->deliveryTermTime) ?  dt::addSecs($rec->deliveryTermTime, $rec->valior) : null);
        $res['deliveryTime'] = $delTime;
        $res['ourReff'] = '#' . $this->getHandle($rec);

        if(!empty($rec->deliveryInfo)){
            $res["{$contrPart}AddressInfo"] = $rec->deliveryInfo;
        }

        return $res;
    }
    
    
    /**
     * Връща ид-то на артикула с най-голяма стойност в сделката
     *
     * @param stdClass $rec
     *
     * @return int|NULL $productName
     */
    public function findProductIdWithBiggestAmount($rec)
    {
        $Detail = cls::get($this->mainDetail);
        $query = $Detail->getQuery();
        $query = $query->where("#{$Detail->masterKey} = {$rec->id}");
        $all = $query->fetchAll();
        
        $arr = deals_Helper::normalizeProducts(array($all));
        arr::sortObjects($arr, 'sumAmounts', 'desc');
        if(!empty($arr)) {
            $arr = array_values($arr);

            if ($productId = $arr[0]->productId) {
                $tplLang = doc_TplManager::fetchField($rec->template, 'lang');
                if($tplLang){
                    core_Lg::push($tplLang);
                    $pRec = cat_Products::fetch($productId, 'name,code,nameEn');
                    $productName = cat_Products::getVerbal($pRec, 'name');
                    core_Lg::pop();
                    $productName .= ' ' . (($pRec->code) ? "({$pRec->code})" : "(#Art{$pRec->id})");

                    return $productName;
                }
            }
        }
    }
    
    
    /**
     * След взимане на полетата, които да не се клонират
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $rec
     */
    public static function on_AfterGetFieldsNotToClone($mvc, &$res, $rec)
    {
        if (!empty($rec->deliveryLocationId)) {
            $res['deliveryAdress'] = 'deliveryAdress';
        }
        $res['username'] = 'username';
    }
    
    
    /**
     * Връща иконата за сметката
     */
    public function getIcon($id)
    {
        $closedDocuments = $this->fetchField($id, 'closedDocuments');
        
        return (empty($closedDocuments)) ? $this->singleIcon : $this->singleIconFocCombinedDeals;
    }
    
    
    /**
     * Изпълнява се преди контиране на документа
     */
    protected static function on_BeforeConto(core_Mvc $mvc, &$res, $id)
    {
        // Ако има избрано условие на доставка, пзоволява ли да бъде контиран документа
        $rec = $mvc->fetchRec($id);

        if(isset($rec->deliveryTermId)){
            $error = null;
            if(!cond_DeliveryTerms::checkDeliveryDataOnActivation($rec->deliveryTermId, $rec, $rec->deliveryData, $mvc, $error)){
                redirect(array($mvc, 'single', $rec->id), false, $error, 'error');
            }
        }

        if($mvc->setErrorIfDeliveryTimeIsNotSet($rec)) {
            $mvc->invoke('beforeContoRedirectError', array($rec));
            redirect(array($mvc, 'single', $rec->id), false, '|Преди активирането, трябва задължително да е посочено време/дата на доставка', 'error');
        }
    }
    
    
    /**
     * Екшън за автоматичен редирект към създаване на детайл
     */
    public function act_autoCreateInFolder()
    {
        $this->requireRightFor('add');
        expect($folderId = Request::get('folderId', 'int'));
        $this->requireRightFor('add', (object)array('folderId' => $folderId));
        expect(doc_Folders::haveRightToFolder($folderId));

        // Проверка има ли все пак желана стойност за действието
        $constValue = Request::get('autoAction', "enum(form,addProduct,createProduct,importlisted)");
        $productId = Request::get('productId', 'int');
        
        if(empty($constValue)){
            
            // Има ли избрана константа
            $constValue = ($this instanceof sales_Sales) ? sales_Setup::get('NEW_SALE_AUTO_ACTION_BTN') : purchase_Setup::get('NEW_PURCHASE_AUTO_ACTION_BTN');
        }
        
        if($constValue == 'form') {
            
            return Redirect(array($this, 'add', 'folderId' => $folderId, 'ret_url' => getRetUrl()));
        }
        
        // Генерира дефолтите според папката
        $Cover = doc_Folders::getCover($folderId);
        $fields = array();
        $fieldsWithStrategy = array_keys(static::$defaultStrategies);
        foreach ($fieldsWithStrategy as $field){
            $fields[$field] = cond_plg_DefaultValues::getDefaultValue($this, $folderId, $field);
        }
        if($this instanceof sales_Sales){
            $fields['dealerId'] = static::getDefaultDealerId($folderId, $fields['deliveryLocationId']);
        }
        
        // Създаване на мастър на документа
        $redirectUrl = getRetUrl();
        try{
            $masterId = static::createNewDraft($Cover->getClassId(), $Cover->that, $fields);
            if(isset($productId)){
                static::logWrite('Създаване от артикул', $masterId);
            } else {
                static::logWrite('Създаване', $masterId);
            }

            $redirectUrl = array($this, 'single', $masterId);
        } catch(core_exception_Expect $e){
            reportException($e);
            followRetUrl(null, "|Проблем при създаване на|* " . mb_strtolower($this->singleTitle));
        }

        $Detail = cls::get($this->mainDetail);
        
        // Редирект към добавянето на детайл
        if($constValue == 'addProduct') {
            if($Detail->haveRightFor('add', (object)array("{$Detail->masterKey}" => $masterId))){
                $redirectUrl = array($Detail, 'add', "{$Detail->masterKey}" => $masterId, 'ret_url' => array($this, 'single', $masterId));
                if(isset($productId)){
                    expect($productRec = cat_Products::fetch($productId, 'state,canSell'));
                    expect($productRec->state == 'active' && $productRec->canSell == 'yes');
                    $redirectUrl['productId'] = $productId;
                }
            }
        } elseif($constValue == 'createProduct'){
            if($Detail->haveRightFor('createproduct', (object)array("{$Detail->masterKey}" => $masterId))){
                $redirectUrl = array($Detail, 'createproduct', "{$Detail->masterKey}" => $masterId, 'ret_url' => array($this, 'single', $masterId));
            }
        } elseif($constValue == 'importlisted'){
            if($Detail->haveRightFor('importlisted', (object)array("{$Detail->masterKey}" => $masterId))){
                $redirectUrl = array($Detail, 'importlisted', "{$Detail->masterKey}" => $masterId, 'ret_url' => array($this, 'single', $masterId));
            }
        }
        
        return Redirect($redirectUrl);
    }


    /**
     * След извличане на планираните наличности
     *
     * @see store_plg_StockPlanning
     */
    protected static function on_AfterGetPlannedStocks($mvc, &$res, $rec)
    {
        if(is_array($res)){
            $rec = $mvc->fetchRec($rec);

            // Ако документа не е заявка/активен или има финална експедиция - няма да запазва нищо
            if(($rec->state != 'pending' && $rec->state != 'active') || !deals_Helper::canHaveMoreDeliveries($rec->threadId, $rec->containerId, true)) {
                $res = array();

                return;
            }

            // Какви запазени количества имаме вече в нишката
            $pendingQuery = store_StockPlanning::getQuery();
            $pendingQuery->where("#threadId = {$rec->threadId} AND #sourceClassId != {$mvc->getClassId()}");
            $pendingRecs = $pendingQuery->fetchAll();

            // Какви движения имаме по складовите сметки от счетоводството
            $TransactionClassName =  ($mvc instanceof sales_Sales) ? 'sales_transaction_Sale' : 'purchase_transaction_Purchase';
            $field =  ($mvc instanceof sales_Sales) ? 'quantityOut' : 'quantityIn';
            $entries = $TransactionClassName::getEntries($rec->id);
            $shipped = ($mvc instanceof sales_Sales) ? $TransactionClassName::getShippedProducts($entries, $rec, '321') : $TransactionClassName::getShippedProducts($entries, $rec->id, '321');

            $shippedProducts = arr::extractValuesFromArray($shipped, 'productId');
            $plannedProducts = arr::extractValuesFromArray($res, 'productId');

            // Ако има експедиция поне по един от артикулите в продажбата тя няма да запазва !
            // Или ако е с еднократна доставка и вече има доставки
            if(array_intersect_key($plannedProducts, $shippedProducts)){

                $res = array();
                return;
            }

            // За всяко от количествата, които ще се запазват
            $today = dt::today();
            $now = dt::now();
            $newRes = array();
            foreach($res as $plannedRec){
                if(($mvc instanceof purchase_Purchases) && dt::verbal2mysql($plannedRec->date, false) < $today){
                    $horizonAdd = store_Setup::get('PLANNED_DATE_ADDITIVE_IF_IN_THE_PAST');
                    $plannedRec->date = dt::addSecs($horizonAdd, $now);
                }

                $removeQuantity = 0;

                // Проспадане от запазеното количество, на вече запазеното по документи в нишката
                array_walk($pendingRecs, function($a) use ($plannedRec, &$removeQuantity, $field){
                    if($a->productId == $plannedRec->productId){
                        $removeQuantity += $a->{$field};
                    }
                });

                $plannedRec->{$field} -= $removeQuantity;
                $plannedRec->{$field} = round($plannedRec->{$field}, 4);

                // Ако остатъка е положителен, ще се се запази
                if($plannedRec->{$field} > 0){
                    $newRes[] = $plannedRec;
                    $plannedRec->createdOn = ($rec->activatedOn) ? $rec->activatedOn : $rec->modifiedOn;
                }
            }

            $res = $newRes;
        }
    }


    /**
     * За коя дата се заплануват наличностите
     *
     * @param stdClass $rec    - запис
     * @return array
     *          ['date']   - дата
     *          ['isLive'] - дали е ръчно въведена или не
     */
    public function getPlannedQuantityDate_($rec)
    {
        $dateArr = array('isLive' => false);

        // Ако има ръчно въведена дата на доставка, връща се тя
        if(!empty($rec->deliveryTime)) {
            $dateArr['date'] = $rec->deliveryTime;
        } else {
            $date = $rec->valior ?? $rec->activatedOn;
            $dateArr['date'] = $date;

            // Датата ще е вальора/датата на активиране/датата на създаване в този ред
            if(empty($dateArr['date'])) {
                $dateArr['date'] = dt::today() . " 00:00:00";
                $dateArr['isLive'] = true;
            }
        }

        // Ако има въведен срок на доставка, той се добавя към отправната дата
        if(!empty($rec->deliveryTermTime)){
            $dateArr['date'] = dt::addSecs($rec->deliveryTermTime, $dateArr['date']);
        }

        return $dateArr;
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    protected static function on_BeforeChangeState($mvc, &$rec, $state)
    {
        if(acc_plg_Contable::haveDocumentInThreadWithStates($rec->threadId, 'pending,draft', $rec->containerId)){
            followRetUrl(null, '|Сделката не може да се открие/закрие, защото има документи на заявка и/или чернова', 'error');
        }
    }


    /**
     * Изпълнява се преди оттеглянето на документа
     */
    public static function on_BeforeReject(core_Mvc $mvc, &$res, $id)
    {
        $rec = $mvc->fetchRec($id);
        if(isset($mvc->closeDealDoc)){
            $CloseDoc = cls::get($mvc->closeDealDoc);
            $closedDocRec = $CloseDoc->fetch("#docClassId = {$mvc->getClassId()} AND #docId = {$rec->id} AND #state = 'active'");
            if($closedDocRec){
                core_Statuses::newStatus( "Документа не може да се оттегли, докато е контиран|*  <b>#{$CloseDoc->getHandle($closedDocRec->id)}</b>", 'error');

                return false;
            }
        }

        if(!core_Packs::isInstalled('rack')) return;

        // Ако има, се спира оттеглянето


        $errorDocuments = array();
        $descendants = $mvc->getDescendants($rec->id);
        if(is_array($descendants)){
            foreach($descendants as $desc){
                $descendantContainerId = $desc->fetchField('containerId');
                if(rack_Zones::hasRackMovements($descendantContainerId)){
                    $errorDocuments[] = $desc->getHandle();
                }
            }
        }

        if(countR($errorDocuments)){
            $msg = implode(', ', $errorDocuments);
            core_Statuses::newStatus( "Документа не може да се оттегли, докато следните документи имат нагласени количества в зона|*: {$msg}", 'error');

            return false;
        }
    }


    /**
     * Изпращане на нотификации за сделки с направено плащане, но без фактура
     *
     * @param int $secs - секунди
     * @return void
     */
    protected function sendNotificationIfInvoiceIsTooLate($secs)
    {
        $time = $secs - 8 * 3600;
        $bgId = drdata_Countries::getIdByName('Bulgaria');

        $now = dt::now();
        $paymentClasses = array(cash_Pko::getClassId(), cash_Rko::getClassId(), bank_IncomeDocuments::getClassId(), bank_SpendingDocuments::getClassId());

        // Всички сделки, по които има направено плащане, няма доставка и няма фактуриране
        $query = $this->getQuery();
        $query->XPR('paidRound', 'double', 'ROUND(COALESCE(#amountPaid, 0), 2)');
        $query->XPR('invRound', 'double', 'ROUND(COALESCE(#amountInvoiced, 0), 2)');
        $query->where("#state = 'active' AND #invRound = 0 AND #paidRound != 0");

        while($rec = $query->fetch()){

            // Ако клиента им е от България
            $contragentCountryId = cls::get($rec->contragentClassId)->fetchField($rec->contragentId, 'country');
            if(empty($contragentCountryId) || $contragentCountryId == $bgId){

                // Ако има роля дебъг да не се бие нотификация
                if(haveRole('debug', $rec->createdBy)) continue;

                // Ако вече има нотификация за просрочие, пропуска се
                $handle = $this->getHandle($rec->id);
                $message = "Има направено плащане, но не е издадена фактура по|* #{$handle}";
                $exId = bgerp_Notifications::fetchField("#msg = '{$message}' AND #userId = {$rec->createdBy}");
                if($exId) continue;

                // Ако е платено със сделката, взима се и нейния вальор
                $paymentValiors = array();
                $contoActions = type_Set::toArray($rec->contoActions);
                if(isset($contoActions['pay'])){
                    $paymentValiors[] = $rec->valior;
                }

                // Намира се най-малкия вальор на активен платежен документ в нишката
                $hasBankPayment = false;
                $cQuery = doc_Containers::getQuery();
                $cQuery->where("#threadId = {$rec->threadId} AND #state = 'active'");
                $cQuery->in('docClass', $paymentClasses);
                while($cRec = $cQuery->fetch()){
                    $Doc = cls::get($cRec->docClass);
                    $docRec = $Doc->fetch($cRec->docId, "{$Doc->valiorFld},isReverse,operationSysId");

                    if($docRec->isReverse == 'no'){
                        $paymentValiors[] = $docRec->{$Doc->valiorFld};
                    }

                    if($Doc instanceof bank_SpendingDocuments || $Doc instanceof bank_IncomeDocuments){
                        $hasBankPayment = true;
                    }
                }

                // Ако е без фактуриране и няма банково плащане, нищо няма да се прави
                if($rec->makeInvoice == 'no') {
                    if(!$hasBankPayment) continue;
                }

                // Сортиране във възходящ ред по вальор на платежните документи
                sort($paymentValiors);

                if(!empty($paymentValiors[0])){

                    // Ако е минало определено време след неговата дата, и още няма ф-ра
                    $deadline = dt::addSecs($time, $paymentValiors[0]);
                    if($now > $deadline){

                        // Изпраща се нотификация на създателя на документа
                        $url = array($this, 'single', $rec->id);
                        bgerp_Notifications::add($message, $url, $rec->createdBy, 'normal');
                    }
                }
            }
        }
    }


    /**
     * След подготовка на тулбара на единичен изглед
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $rec = &$data->rec;

        // Ако е експедирано с договора, бутон за връщане
        $contoActions = type_Set::toArray($rec->contoActions);
        if($contoActions['ship'] ?? null){
            if($ReverseClass = $mvc->getDocumentReverseClass($data->rec)) {
                if ($ReverseClass->haveRightFor('add', (object) array('threadId' => $rec->threadId, 'reverseContainerId' => $rec->containerId))) {
                    $data->toolbar->addBtn('Връщане', array($ReverseClass, 'add', 'threadId' => $rec->threadId, 'reverseContainerId' => $rec->containerId, 'ret_url' => true), "title=Създаване на документ за връщане,ef_icon={$ReverseClass->singleIcon},row=2");
                }
            }
        }

        if (haveRole('debug')) {
            $data->toolbar->addBtn('Плащания', array($mvc, 'showDebugPayments', 'threadId' => $rec->threadId), 'ef_icon=img/16/bug.png,title=Дебъг плащания по фактурите,row=2');
        }
    }


    /**
     * Връща файла, който се използва в документа
     *
     * @param object $rec
     * @return array
     */
    public function getLinkedFiles($rec)
    {
        $rec = $this->fetchRec($rec);
        $files = deals_Helper::getLinkedFilesInDocument($this, $rec, 'note', 'notes');

        // Добавят се и файловете от допълнителните условия, ако има такова
        $additionalConditions = is_array($rec->additionalConditions ?? null) ? $rec->additionalConditions : array();
        if(in_array($rec->state ?? null, array('pending', 'draft'))) {
            $additionalConditions = $this->getConditionArr($rec);
        }
        foreach ($additionalConditions as $aCond) {
            $files += fileman_RichTextPlg::getFiles($aCond);
        }

        return $files;
    }


    /**
     * Кой е избрания склад по дефолт
     *
     * @param $rec
     * @return mixed
     */
    public function getDefaultShipmentStoreId_($rec)
    {
        // Ако има склад от търговско условие - него
        $storeIdFromCondition = cond_plg_DefaultValues::getDefValueByStrategy($this, $rec, 'shipmentStoreId', 'clientCondition');
        if(isset($storeIdFromCondition)) return $storeIdFromCondition;

        // Последно избрания склад от потребителя в същата папка, ако все още може да го избере
        $storeIdFromLastDoc = cond_plg_DefaultValues::getDefValueByStrategy($this, $rec, 'shipmentStoreId', 'lastDocUser');
        if(isset($storeIdFromLastDoc)){
            if(bgerp_plg_FLB::canUse('store_Stores', $storeIdFromLastDoc, null, 'select')) return $storeIdFromLastDoc;
        }

        // Текущия склад от сесията
        $selectedStoreId = store_Stores::getCurrent('id', false);

        return $selectedStoreId;
    }


    /**
     * Проверка дали да се сетне грешка ако няма посочено условие на доставка
     *
     * @param stdClass $rec
     * @return bool
     */
    protected function setErrorIfDeliveryTimeIsNotSet($rec)
    {
        // Ако има избрано условие на доставка, позволява ли да бъде контиран документа
        $rec = $this->fetchRec($rec);

        if(empty($rec->deliveryTime) && empty($rec->deliveryTermTime)){
            $mandatoryDeliveryConditionSysId =  ($this instanceof purchase_Purchases) ? 'purchaseMandatoryDeliveryTime' : 'saleMandatoryDeliveryTime';
            $mandatoryDeliveryTime = cond_Parameters::getParameter($rec->contragentClassId, $rec->contragentId, $mandatoryDeliveryConditionSysId);
            if($mandatoryDeliveryTime == 'yes') return true;
        }

        return false;
    }


    /**
     * Дебъг екшън показващ разпределени плащанията по фактури
     */
    public function act_showDebugPayments()
    {
        requireRole('debug');
        $threadId = Request::get('threadId', 'int');

        $payment1 = deals_Helper::getInvoicePayments($threadId, null, false);
        $payments2 = deals_Helper::getInvoicePayments($threadId, null, false, false);
        $payment3 = deals_Helper::getInvoicePayments($threadId);

        $firstDoc = doc_Threads::getFirstDocument($threadId);
        $pRec = $firstDoc->fetch();

        $debug = '';
        $paymentState = $firstDoc->getInstance()->getPaymentState($pRec, null, $debug);
        if($paymentState != $pRec->paymentState){
            $pRec->paymentState = $paymentState;
            $this->save_($pRec, 'paymentState,overdueAmountPerDays,overdueAmount');
            $debug .= "<br>Състоянието е обновено";
        }

        echo $debug;
        bp($paymentState, $payment1, $payments2, $payment3);
    }


    /**
     * Преди редирект след грешка при контиране
     */
    protected static function on_BeforeContoRedirectError($mvc, $rec)
    {
        if(!empty($rec->contoActions)) {
            $rec->contoActions = null;
            $mvc->save_($rec, 'contoActions');
        }
    }
}
