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
     * Митото увеличава стойността на заприходените стоки, за които е начислено
     *
     *    Dt: 321. Суровини, материали, продукция, стоки                   (Склад, Артикул)
     *    Ct: 457. Разчети с митници                                       (Митница, Декларация, Валута)
     *
     * Митото на незаприходените остава разход по покупката на фактурата (или неразпределен, ако няма такава):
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
     * Покупката по фактурата на декларацията и перото ѝ
     *
     * @param stdClass $rec
     * @return array - core_ObjectReference|null и запис на перо|null
     */
    private function getInvoicePurchase($rec)
    {
        $threadId = !empty($rec->invoiceId) ? purchase_Invoices::fetchField($rec->invoiceId, 'threadId') : null;
        $firstDoc = !empty($threadId) ? doc_Threads::getFirstDocument($threadId) : null;
        $itemRec = null;
        if (is_object($firstDoc) && $firstDoc->isInstanceOf('purchase_Purchases')) {
            $itemRec = acc_Items::fetchItem('purchase_Purchases', $firstDoc->that);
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
        $dutyArr = array();
        foreach ($rec->_postingDetailRecs ?? $this->class->getDetailRecs($rec) as $dRec) {
            $dutyArr[$dRec->productId] = ($dutyArr[$dRec->productId] ?? 0) + ($dRec->dutyAmount ?? 0);
        }

        $products = array();
        foreach ($Purchase->getCorrectableProducts($this->class, 'storable') as $productId => $pRec) {
            if (!empty($dutyArr[$productId])) {
                $pRec->amount = $dutyArr[$productId];
                $products[$productId] = $pRec;
            }
        }

        return $products;
    }
}
