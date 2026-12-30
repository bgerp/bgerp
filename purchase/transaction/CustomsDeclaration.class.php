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
     * Приетите с покупка от посредник мито и ДДС се начисляват в нея, а не тук
     *
     * Митото (@see getDutyEntries):
     *
     *    Dt: 60201. Разходи за (нескладируеми) услуги и консумативи       (Покупка, Мито)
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
        $accepted = $rec->_acceptedByAgent ?? $this->class->getAcceptedByAgent($rec);
        $duty = round(($rec->dutyAmount ?? 0) - $accepted['duty'], 2);
        $vat = round(($rec->vatAmount ?? 0) - $accepted['vat'], 2);
        if (!empty($duty) || !empty($vat)) {
            acc_journal_Exception::expect(!empty($rec->customsCompanyId), 'Не е избрана митница');
            $deal = array($this->class->className, $rec->id);
            $currency = array('currency_Currencies', acc_Periods::getBaseCurrencyId($rec->valior));
            $customs = array('457', array('crm_Companies', $rec->customsCompanyId), $deal, $currency);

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
     * Митото - разход по покупката на фактурата, който увеличава стойността на стоките ѝ в склада
     *
     * Количеството е сумата (цена 1), за да не се осредняват митата на различни декларации към една покупка
     *
     *    Dt: 321. Суровини, материали, продукция, стоки                   (Склад, Артикул)
     *    Ct: 60201. Разходи за (нескладируеми) услуги и консумативи       (Покупка, Мито)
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

        // Сделката на фактурата, а ако не е покупка - неразпределени разходи
        list($firstDoc, $itemRec) = $this->getInvoicePurchase($rec);
        $expenseItemId = is_object($itemRec) ? $itemRec->id : acc_CostAllocations::getUnallocatedItemId();

        $entries = array();
        $entries[] = array(
            'amount' => $duty,
            'debit' => array('60201', $expenseItemId, array('cat_Products', $dutyProductId), 'quantity' => $duty),
            'credit' => $customs + array('quantity' => $duty),
            'reason' => 'Мито при внос',
        );

        if (is_object($itemRec)) {
            $products = $this->getDutyByProducts($rec, $firstDoc);
            if (countR($products)) {
                $entries = array_merge($entries, acc_transaction_ValueCorrection::getCorrectionEntries($products, $dutyProductId, $expenseItemId, $duty, 'value'));
            }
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
     * Пренасочва приетите от посредника мито и ДДС там, където щяха да са по самата декларация
     *
     * ДДС-то:
     *
     *    Dt: 4531. Начислен ДДС за покупките
     *    Ct: 401. Задължения към доставчици                               (Посредник, Покупка от него, Валута)
     *
     * Митото, след което се разпределя към стоките (Dt 321 / Ct 60201):
     *
     *    Dt: 60201. Разходи за (нескладируеми) услуги и консумативи       (Покупка по фактурата, Мито)
     *    Ct: 401. Задължения към доставчици                               (Посредник, Покупка от него, Валута)
     *
     * Ръчно отнесеното към друг разходен обект не се променя.
     *
     * @param array $entries - записите на покупката или на протокола
     * @param stdClass $purchaseRec - покупката от посредника
     * @return array
     */
    public function redirectAgentEntries($entries, $purchaseRec)
    {
        $rec = !empty($purchaseRec->customsDeclarationId) ? $this->class->fetch($purchaseRec->customsDeclarationId, '*', false) : null;
        if (!is_object($rec)) {

            return $entries;
        }

        $res = array();
        $products = purchase_CustomsDeclarations::getAgentProducts($rec);
        $unallocatedId = acc_CostAllocations::getUnallocatedItemId();
        foreach ($entries as $entry) {
            $productId = ($entry['debit'][0] == '60201' && $entry['credit'][0] == '401' && $entry['debit'][1] == $unallocatedId) ? $entry['debit'][2][1] : null;
            $type = isset($productId) ? ($products[$productId] ?? null) : null;

            if ($type == 'vat') {
                $entry['debit'] = array('4531');
                $entry['reason'] = 'ДДС при внос, платен от посредник';
            } elseif ($type == 'duty') {
                list($firstDoc, $itemRec) = $this->getInvoicePurchase($rec);
                if (is_object($itemRec)) {
                    $entry['debit'][1] = $itemRec->id;
                    $entry['debit']['quantity'] = $entry['amount'];
                    $entry['reason'] = 'Мито при внос, платено от посредник';
                    $res[] = $entry;

                    $goods = $this->getDutyByProducts($rec, $firstDoc);
                    if (countR($goods)) {
                        $amount = abs($entry['amount']);
                        $res = array_merge($res, acc_transaction_ValueCorrection::getExactCorrectionEntries($goods, $productId, $itemRec->id, $amount, $amount, 'value', $entry['amount'] < 0));
                    }
                    continue;
                }
            }
            $res[] = $entry;
        }

        return $res;
    }


    /**
     * Заприходените артикули от покупката, със стойност (amount) - митото, което се пада на всеки
     *
     * @param stdClass $rec
     * @param core_ObjectReference $Purchase
     * @return array
     */
    private function getDutyByProducts($rec, $Purchase)
    {
        $products = $Purchase->getCorrectableProducts($this->class, 'storable');
        if (!countR($products)) {

            return array();
        }

        $dutyArr = array();
        $restDuty = 0;
        foreach ($rec->_postingDetailRecs ?? $this->class->getDetailRecs($rec) as $dRec) {
            if (isset($products[$dRec->productId])) {
                $dutyArr[$dRec->productId] = ($dutyArr[$dRec->productId] ?? 0) + $dRec->dutyAmount;
            } else {
                $restDuty += $dRec->dutyAmount;
            }
        }

        // Митото на артикулите, които не са от покупката, се разпределя по стойност
        $total = array_sum(array_column($products, 'amount'));
        foreach ($products as $productId => $pRec) {
            $share = !empty($total) ? $pRec->amount / $total : 1 / countR($products);
            $pRec->amount = ($dutyArr[$productId] ?? 0) + $restDuty * $share;
            if (empty($pRec->amount)) {
                unset($products[$productId]);
            }
        }

        return $products;
    }
}
