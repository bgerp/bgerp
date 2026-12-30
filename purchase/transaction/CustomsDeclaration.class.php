<?php


/**
 * Помощен клас-имплементация на интерфейса acc_TransactionSourceIntf за класа purchase_CustomsDeclarations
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
 * @see acc_TransactionSourceIntf
 */
class purchase_transaction_CustomsDeclaration extends acc_DocumentTransactionSource
{
    /**
     *
     * @var purchase_CustomsDeclarations
     */
    public $class;


    /**
     * Генериране на счетоводните транзакции, породени от митническа декларация за внос
     *
     * Начислява се цялото задължение. Платеното от посредник се погасява с покупката от него (@see redirectAgentEntries)
     *
     * Митото (@see getDutyEntries):
     *
     *    Dt: 321. Суровини, материали, продукция, стоки                   (Склад, Артикул)
     *    Ct: 457. Разчети с митници                                       (Митница, Декларация, Валута)
     *
     * ДДС-то:
     *
     *    Dt: 4531. Начислен ДДС за покупките
     *    Ct: 457. Разчети с митници                                       (Митница, Декларация, Валута)
     *
     * @param int|stdClass $id
     * @return stdClass
     */
    public function getTransaction($id)
    {
        $rec = $this->class->fetchRec($id);
        $rec->valior = empty($rec->valior) ? dt::today() : $rec->valior;

        // Черновата се контира с текущите стойности на редовете, които се записват преди журнала (@see deals_CustomsDeclarationMaster::on_BeforeSaveJournalTransaction)
        if (!empty($rec->id) && $this->class->hasLiveValues($rec)) {
            $rec->_postingDetailRecs = $this->class->getDetailRecs($rec);
            $rec = clone $rec;
            foreach ($this->class->calcTotals($rec->_postingDetailRecs) as $fld => $value) {
                $rec->{$fld} = $value;
            }
        }

        // Редовете се проверяват само при самото контиране, не и при изчисляване преди запис
        if (acc_Journal::throwErrorsIfFoundWhenTryingToPost()) {
            acc_journal_RejectRedirect::expect(!empty($rec->id) && $this->class->areDetailsComplete($rec->id, $rec->_postingDetailRecs ?? null), 'Има непопълнени редове (код по КН, произход, стойност или мито)|*!');
            acc_journal_RejectRedirect::expect(!empty($rec->customsCompanyId), 'Не е избрана митница|*!');
            acc_journal_RejectRedirect::expect(empty($rec->dutyAmount) || purchase_CustomsDeclarations::getCustomsProductId('duty'), 'Липсва системният артикул "Мито". Нужна е инициализация на системата|*!');
        }

        $entries = array();
        $duty = round($rec->dutyAmount ?? 0, 2);
        $vat = round($rec->vatAmount ?? 0, 2);
        if (!empty($duty) || !empty($vat)) {
            acc_journal_Exception::expect(!empty($rec->customsCompanyId), 'Не е избрана митница');
            $customs = $this->getCustomsAccount($rec, $rec->valior);

            if (!empty($duty)) {
                $entries = array_merge($entries, $this->getDutyEntries($rec, $duty, $customs));
            }

            if (!empty($vat)) {
                $entries[] = array('amount' => $vat, 'debit' => array('4531'), 'credit' => $customs + array('quantity' => $vat), 'reason' => 'ДДС при внос');
            }
        }

        return (object) array(
            'reason' => "{$this->class->singleTitle} {$rec->mrn}",
            'valior' => $rec->valior,
            'entries' => $entries,
        );
    }


    /**
     * Сметката за разчети с митницата по декларацията
     *
     * @param stdClass $rec
     * @param string   $valior
     * @return array
     */
    private function getCustomsAccount($rec, $valior)
    {
        $currency = array('currency_Currencies', acc_Periods::getBaseCurrencyId($valior));

        return array('457', array('crm_Companies', $rec->customsCompanyId), array($this->class->className, $rec->id), $currency);
    }


    /**
     * Митото увеличава стойността на стоките, за които е начислено
     *
     *    Dt: 321. Суровини, материали, продукция, стоки                   (Склад, Артикул)
     *    Ct: 457. Разчети с митници                                       (Митница, Декларация, Валута)
     *
     * Незаприходените се отнасят в склада от покупката, а след заприхождаване декларацията се реконтира
     * (@see purchase_CustomsDeclarations::syncDutyStores). Без склад митото им остава разход по покупката:
     *
     *    Dt: 60201. Разходи за (нескладируеми) услуги и консумативи       (Покупка, Мито)
     *    Ct: 457. Разчети с митници                                       (Митница, Декларация, Валута)
     *
     * @param stdClass $rec
     * @param float    $duty    - митото в основна валута
     * @param array    $customs - сметка 457 с аналитичностите
     * @return array
     */
    private function getDutyEntries($rec, $duty, $customs)
    {
        $dutyProductId = purchase_CustomsDeclarations::getCustomsProductId('duty');
        acc_journal_Exception::expect(!empty($dutyProductId), 'Липсва системният артикул "Мито"');

        list($firstDoc, $itemRec) = $this->getInvoicePurchase($rec);
        $products = is_object($itemRec) ? $this->getDutyByProducts($rec, $firstDoc) : array();
        $goodsDuty = min($duty, round(array_sum(array_column($products, 'amount')), 2));

        $entries = array();
        if (!empty($goodsDuty)) {
            $entries = acc_transaction_ValueCorrection::getExactCorrectionEntries($products, $dutyProductId, $itemRec->id, $goodsDuty, $goodsDuty, 'value');

            // Първият ред сторнира разхода по 60201, а тук митото се дължи направо на митницата
            array_shift($entries);
            foreach ($entries as &$entry) {
                $entry['credit'] = $customs + array('quantity' => $entry['amount']);
                $entry['reason'] = 'Мито при внос';
            }
            unset($entry);
        }

        // Количеството е сумата (цена 1), за да не се осредняват митата на различни декларации към една покупка
        $restDuty = round($duty - (countR($entries) ? $goodsDuty : 0), 2);
        $storeId = is_object($firstDoc) ? $firstDoc->fetchField('shipmentStoreId') : null;
        if (!empty($restDuty) && !empty($storeId)) {
            $unreceived = array_diff_key($this->getDutyAmounts($rec), $products);
            foreach ($unreceived as $productId => $amount) {
                // Остатъкът от закръгляне е в последния ред
                $amount = ($productId === array_key_last($unreceived)) ? $restDuty : min($restDuty, round($amount, 2));
                if (empty($amount)) {
                    continue;
                }
                $restDuty = round($restDuty - $amount, 2);
                $entries[] = array(
                    'amount' => $amount,
                    'debit' => array('321', array('store_Stores', $storeId), array('cat_Products', $productId), 'quantity' => 0),
                    'credit' => $customs + array('quantity' => $amount),
                    'reason' => 'Мито при внос',
                );
            }
        }

        if (!empty($restDuty)) {
            $expenseItemId = is_object($itemRec) ? $itemRec->id : acc_CostAllocations::getUnallocatedItemId();
            $entries[] = array(
                'amount' => $restDuty,
                'debit' => array('60201', $expenseItemId, array('cat_Products', $dutyProductId), 'quantity' => $restDuty),
                'credit' => $customs + array('quantity' => $restDuty),
                'reason' => 'Мито при внос',
            );
        }

        return $entries;
    }


    /**
     * Покупката, по която се заприхождават стоките от фактурата, и перото на покупката с фактурата
     *
     * @param stdClass $rec
     * @return array - core_ObjectReference|null и запис на перо|null
     */
    public function getInvoicePurchase($rec)
    {
        $threadId = !empty($rec->invoiceId) ? purchase_Invoices::fetchField($rec->invoiceId, 'threadId') : null;
        $firstDoc = !empty($threadId) ? doc_Threads::getFirstDocument($threadId) : null;
        $itemRec = null;
        if (is_object($firstDoc) && $firstDoc->isInstanceOf('purchase_Purchases')) {
            $itemRec = acc_Items::fetchItem('purchase_Purchases', $firstDoc->that);

            // Доставеното по обединена покупка е прехвърлено към обединяващата
            if ($closeWith = $firstDoc->fetchField('closeWith')) {
                $firstDoc = new core_ObjectReference('purchase_Purchases', $closeWith);
            }
        }

        return array($firstDoc, is_object($itemRec) ? $itemRec : null);
    }


    /**
     * Приетите от посредника мито и ДДС погасяват задължението към митницата по декларацията
     *
     *    Dt: 457. Разчети с митници                                       (Митница, Декларация, Валута)
     *    Ct: 401. Задължения към доставчици                               (Посредник, Покупка от него, Валута)
     *
     * Разходът вече е отнесен с декларацията, затова се пропуска и отнасянето му към разходен обект.
     *
     * @param array $entries - записите на покупката или на протокола
     * @param stdClass $purchaseRec - покупката от посредника
     * @return array
     */
    public function redirectAgentEntries($entries, $purchaseRec)
    {
        $rec = !empty($purchaseRec->customsDeclarationId) ? $this->class->fetch($purchaseRec->customsDeclarationId, '*', false) : null;
        if (!is_object($rec) || empty($rec->customsCompanyId)) {

            return $entries;
        }

        $res = array();
        $products = purchase_CustomsDeclarations::getAgentProducts($rec);
        foreach ($entries as $entry) {
            if ($entry['credit'][0] == '60201' && isset($products[$entry['credit'][2][1]])) {
                continue;
            }

            $type = ($entry['debit'][0] == '60201' && $entry['credit'][0] == '401') ? ($products[$entry['debit'][2][1]] ?? null) : null;
            if (isset($type)) {
                $entry['debit'] = $this->getCustomsAccount($rec, $rec->valior) + array('quantity' => $entry['amount']);
                $entry['reason'] = ($type == 'vat') ? 'ДДС при внос, платен от посредник' : 'Мито при внос, платено от посредник';
            }
            $res[] = $entry;
        }

        return $res;
    }


    /**
     * Заприходените артикули от покупката, със стойност (amount) - митото им по декларацията
     *
     * @param stdClass $rec
     * @param core_ObjectReference $Purchase
     * @return array
     */
    private function getDutyByProducts($rec, $Purchase)
    {
        $dutyArr = $this->getDutyAmounts($rec);
        $products = array();
        foreach ($Purchase->getCorrectableProducts($this->class, 'storable') as $productId => $pRec) {
            if (!empty($dutyArr[$productId])) {
                $pRec->amount = $dutyArr[$productId];
                $products[$productId] = $pRec;
            }
        }

        return $products;
    }


    /**
     * Митото по артикули
     *
     * @param stdClass $rec
     * @return array - ид на артикул => мито в основна валута
     */
    private function getDutyAmounts($rec)
    {
        $res = array();
        foreach ($rec->_postingDetailRecs ?? $this->class->getDetailRecs($rec) as $dRec) {
            $res[$dRec->productId] = ($res[$dRec->productId] ?? 0) + ($dRec->dutyAmount ?? 0);
        }

        return array_filter($res);
    }


    /**
     * Артикулите с мито, които още не са заприходени по покупката
     *
     * @param stdClass $rec
     * @return array - ид на артикул => мито в основна валута
     */
    public function getUnreceivedProducts($rec)
    {
        list($firstDoc, $itemRec) = $this->getInvoicePurchase($rec);
        if (!is_object($itemRec)) {

            return array();
        }

        return array_diff_key($this->getDutyAmounts($rec), $this->getDutyByProducts($rec, $firstDoc));
    }


    /**
     * Къде е отнесено митото - по журнала и по текущото заприхождаване
     *
     * @param stdClass $rec
     * @return array - два масива със сметка|перо|перо => сума
     */
    public function getDutyPlacement($rec)
    {
        $posted = $current = array();
        $accounts = array();
        foreach (array('321', '60201') as $sysId) {
            $accounts[acc_Accounts::getRecBySystemId($sysId)->id] = $sysId;
        }

        if ($jRec = acc_Journal::fetchByDoc($this->class, $rec->id)) {
            $query = acc_JournalDetails::getQuery();
            $query->where(array('#journalId = [#1#]', $jRec->id));
            while ($dRec = $query->fetch()) {
                if (isset($accounts[$dRec->debitAccId])) {
                    $key = "{$accounts[$dRec->debitAccId]}|{$dRec->debitItem1}|{$dRec->debitItem2}";
                    $posted[$key] = round(($posted[$key] ?? 0) + $dRec->amount, 2);
                }
            }
        }

        foreach ($this->getTransaction($rec->id)->entries as $entry) {
            $debit = $entry['debit'];
            if (!in_array($debit[0], $accounts)) {
                continue;
            }
            $key = $debit[0];
            foreach (array(1, 2) as $i) {
                $itemRec = is_array($debit[$i]) ? acc_Items::fetchItem($debit[$i][0], $debit[$i][1]) : null;
                $key .= '|' . (is_array($debit[$i]) ? (is_object($itemRec) ? $itemRec->id : '') : $debit[$i]);
            }
            $current[$key] = round(($current[$key] ?? 0) + $entry['amount'], 2);
        }
        ksort($posted);
        ksort($current);

        return array($posted, $current);
    }
}
