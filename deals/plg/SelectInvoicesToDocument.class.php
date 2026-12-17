<?php

/**
 * Плъгин позволяващ на документ да се посочва към кои фактури е
 *
 *
 * @category  bgerp
 * @package   deals
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class deals_plg_SelectInvoicesToDocument extends core_Plugin
{

    /**
     * След дефиниране на полетата на модела
     *
     * @param core_Mvc $mvc
     */
    protected static function on_AfterDescription(core_Master &$mvc)
    {
        $mvc->FLD('fromContainerId', 'int', 'caption=Към,input=hidden,silent');
        setPartIfNot($mvc, 'canSelectOnlyOneInvoice', false);
        setPartIfNot($mvc, 'ignoreDetailsToCheckWhenTryingToPost', 'deals_InvoicesToDocuments');
        setPartIfNot($mvc, 'recontoWhenChange', false);
        $mvc->setDbIndex('fromContainerId');
    }


    /**
     * Проверка след изпращането на формата
     */
    public static function on_AfterInputEditForm($mvc, $form)
    {
        if ($form->isSubmitted()) {
            if(isset($form->rec->id)){
                $form->rec->_isEdited = true;
            }
        }
    }


    /**
     * Извиква се преди вкарване на запис в таблицата на модела
     */
    protected static function on_BeforeSave($mvc, $id, $rec)
    {
        if(isset($rec->id) && !empty($rec->_isEdited)){
            $oData = $mvc->getPaymentData($rec->id);
            $nData = $mvc->getPaymentData($rec);

            // При редакция се проверява дали е сменяна валутата или сумата на документа
            if($oData->amount != $nData->amount){
                $rec->_amountChange = ($oData->amount > $nData->amount) ? 'decrease' : 'increase';
            }

            if($oData->amount != $nData->amount){
                $rec->_currencyChange = true;
            }
        }
    }


    /**
     * Записване в помощния модел, ако обекта е създаден от друг документ
     * @param stdClass $rec
     * @return void
     */
    private static function saveIfFromContainer($mvc, $rec)
    {
        // След създаване синхронизиране на модела
        $subtractPayedByNow = !(($mvc instanceof store_DocumentMaster) || ($mvc instanceof deals_ServiceMaster));
        $expectedAmountToPayData = deals_InvoicesToDocuments::getExpectedAmountToPay($rec->fromContainerId, $rec->containerId, $subtractPayedByNow);
        $paymentCurrencyCode = currency_Currencies::getCodeById($mvc->getPaymentData($rec)->currencyId);

        $vAmount = currency_CurrencyRates::convertAmount($expectedAmountToPayData->amount, null, $expectedAmountToPayData->currencyCode, $paymentCurrencyCode);
        $vAmount = round($vAmount, 2);
        $paymentData = $mvc->getPaymentData($rec);
        $vAmount = min($paymentData->amount, $vAmount);

        $dRec = (object)array('documentContainerId' => $rec->containerId, 'containerId' => $rec->fromContainerId, 'amount' => $vAmount);
        deals_InvoicesToDocuments::save($dRec);
    }


    /**
     * Изпълнява се след създаване на нов запис
     */
    public static function on_AfterCreate($mvc, $rec)
    {
        // Ако няма детайл ще се връзва към документа след създаване
        if(!isset($mvc->mainDetail)){
            if(isset($rec->fromContainerId)){

                static::saveIfFromContainer($mvc, $rec);
            }
        }
    }


    /**
     * Обновява статистиката за стелажа
     */
    public static function on_AfterUpdateMaster($mvc, &$res, $id)
    {
        $rec = $mvc->fetchRec($id);
        if(isset($rec->fromContainerId) && isset($mvc->mainDetail)){
            $rec = $mvc->fetchRec($id);

            if (!deals_InvoicesToDocuments::fetch("#documentContainerId = {$rec->containerId} AND #containerId = {$rec->fromContainerId}")) {
                static::saveIfFromContainer($mvc, $rec);
            }
        }
    }


    /**
     * Извиква се след успешен запис в модела
     */
    protected static function on_AfterSave($mvc, &$id, $rec)
    {
        if(($rec->_amountChange ?? null) || ($rec->_currencyChange ?? null)){

            // Какви са разпределените ф-ри
            $iQuery = deals_InvoicesToDocuments::getQuery();
            $iQuery->where("#documentContainerId = {$rec->containerId}");
            $iRecs = $iQuery->fetchAll();
            $count = countR($iRecs);

            // Ако няма нищо не се прави
            if(!$count) return;

            // Ако са повече от 1 се ресетват
            if($count > 1){
                $ids = arr::extractValuesFromArray($iRecs, 'id');
                $ids = implode(',', $ids);
                deals_InvoicesToDocuments::delete("#documentContainerId = {$rec->containerId} AND #id IN ({$ids})");
                core_Statuses::newStatus('Информацията за отнасянията по фактури е изтрита, поради промяна на сумата и/или валутата на документа. Моля разпределете ги отново');
                if(isset($rec->fromContainerId)){
                    $rec->fromContainerId = null;
                    $mvc->save_($rec, 'fromContainerId');
                }
            } elseif (($rec->_amountChange ?? null) == 'decrease') {

                // Ако е само една и сумата е намалена то остава по-малкото от новата сума и старата разпределена
                $nData = $mvc->getPaymentData($rec);
                $onlyInvoiceRec = $iRecs[key($iRecs)];
                $onlyInvoiceRec->amount = min($nData->amount, $onlyInvoiceRec->amount);
                cls::get('deals_InvoicesToDocuments')->save($onlyInvoiceRec, 'amount');
            }
        }
    }


    /**
     * Изпълнява се след закачане на детайлите
     */
    protected static function on_BeforeAttachDetails(core_Mvc $mvc, &$res, &$details)
    {
        $details = arr::make($details);
        $details['InvoicesToDocuments'] = 'deals_InvoicesToDocuments';
        $details = arr::fromArray($details);
    }


    /**
     * Добавя ключови думи за пълнотекстово търсене
     */
    public static function on_AfterGetSearchKeywords($mvc, &$res, $rec)
    {
        $rec = $mvc->fetchRec($rec);
        if (!isset($res)) {
            $res = plg_Search::getKeywords($mvc, $rec);
        }

        if(isset($rec->containerId)){
            $invoicesArr = deals_InvoicesToDocuments::getInvoiceArr($rec->containerId);

            foreach ($invoicesArr as $iRec) {
                $Document = doc_Containers::getDocument($iRec->containerId);
                if($Document->getInstance()->getField('number', false)){
                    $invNumber = $Document->fetchField('number');
                    $invNumberPadded = str_pad($invNumber, 10, '0', STR_PAD_LEFT);
                    $res .= ' ' . plg_Search::normalizeText($invNumber) . ' ' . plg_Search::normalizeText($invNumberPadded);
                }
            }
        }
    }


    /**
     * Опциите за избор на основание
     */
    public static function on_AfterGetReasonContainerOptions($mvc, &$res, $rec)
    {
        $res = array();
        $threadsArr = deals_Helper::getCombinedThreads($rec->threadId);

        $isTransfer = in_array($rec->operationSysId ?? null, array('case2customer', 'bank2customer', 'caseAdvance2customer', 'bankAdvance2customer', 'supplier2case', 'supplier2bank', 'supplierAdvance2case', 'supplierAdvance2bank'));
        $isReverse = (($rec->isReverse ?? 'no') == 'yes');
        if($mvc instanceof acc_ValueCorrections){
            if($rec->action == 'decrease'){
                $iArr = deals_Helper::getInvoicesInThread($threadsArr, null, false, false, true);
            } else {
                $iArr = deals_Helper::getInvoicesInThread($threadsArr, null, true, true, false);
            }
        } else {
            $iArr = ($isReverse && !$isTransfer) ? deals_Helper::getInvoicesInThread($threadsArr, null, false, false, true) : deals_Helper::getInvoicesInThread($threadsArr, null, true, true, true);
        }

        foreach ($iArr as $k => $number){
            $iRec = doc_Containers::getDocument($k)->fetch();
            $rate = !empty($iRec->displayRate) ? $iRec->displayRate : $iRec->rate;
            $vAmount = 0;
            if($rate){
                $vAmount = round(($iRec->dealValue + $iRec->vatAmount - $iRec->discountAmount) / $rate, 2);
                if($isReverse){
                    if(!$isTransfer){
                        $vAmount = abs($vAmount);
                    } else {
                        $vAmount = -1 * $vAmount;
                    }
                }
            }
            $res[$k] = "{$number} ({$vAmount} {$iRec->currencyId})";
        }

        return $res;
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     *
     * @param core_Mvc $mvc
     * @param string   $requiredRoles
     * @param string   $action
     * @param stdClass $rec
     * @param int      $userId
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'selectinvoice' && isset($rec)) {
            $hasInvoices = $mvc->getReasonContainerOptions($rec);

            if ($rec->state == 'rejected' || !$hasInvoices) {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * Може ли документа да се отнася към повече от една ф-ри
     */
    protected static function on_AfterCanBeOnlyToOneInvoice($mvc, &$res, $rec)
    {
        if(!$res){
            $res = $mvc->canSelectOnlyOneInvoice;
        }
    }


    /**
     * Добавя разпределението по фактури към LLM текстовия експорт
     */
    public static function on_AfterAfterGetLlmExport($mvc, &$text, $rec, $params)
    {
        if (empty($text)) return;
        if (empty($rec->containerId)) return;

        $invRecs = deals_InvoicesToDocuments::getInvoiceArr($rec->containerId);
        if (!countR($invRecs)) {

            // Иначе липсата на раздела трябва да се досеща
            if ($mvc instanceof deals_PaymentDocument && ($rec->state ?? null) == 'active' && countR($mvc->getReasonContainerOptions($rec))) {
                $text .= "\n\n" . doc_plg_LlmExportable::systemNote('Not distributed to invoices');
            }

            return;
        }

        $paymentData = $mvc->getPaymentData($rec);
        $currencyCode = currency_Currencies::getCodeById($paymentData->currencyId);

        // Сумите се заличават както в сингъла (deals_InvoicesToDocuments::prepareInvoicesToDocuments)
        $canSeePrices = doc_plg_HidePrices::canSeePriceFields($mvc, $rec);

        $text .= "\n\n" . tr('Разпределение по фактури||Distribution by invoices') . ":\n";

        // Текстът се добавя след конвертирането от HTML, затова вербализацията е в plain режим
        Mode::push('text', 'plain');
        try {
            foreach ($invRecs as $invRec) {
                $Document = doc_Containers::getDocument($invRec->containerId);
                $iInst = $Document->getInstance();
                $iRec = $Document->fetch();

                if ($iInst->getField('number', false)) {
                    $number = $iInst->getVerbal($iRec, 'number');
                } else {
                    $number = '#' . $Document->getHandle();
                }

                if ($canSeePrices) {
                    $amount = core_Type::getByName('double(decimals=2)')->toVerbal($invRec->amount) . " {$currencyCode}";
                } else {
                    $amount = doc_plg_HidePrices::getBuriedElement(true);
                }
                // Оттеглената ф-ра остава в разпределението - без белега изглежда платена
                $state = (!empty($iRec->state) && $iRec->state != 'active') ? ' (' . $iInst->getVerbal($iRec, 'state') . ')' : '';
                $text .= "- " . tr($iInst->singleTitle) . " {$number}{$state}: {$amount}\n";
            }
        } finally {
            Mode::pop('text');
        }
    }
}
