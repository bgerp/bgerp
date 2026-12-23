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
     * ДДС-то по внос е купено като услуга (60201) - сторнира се оттам и се прехвърля
     * през 482 и 457 като ДДС за покупките:
     *
     *    Dt: 60201. Разходи за (нескладируеми) услуги и консумативи (Неразпределени разходи, ДДС по внос)   - сумата с минус
     *    Ct: 482. Транзитна по сделки                                     (Контрагент, Сделка, Валута)
     *
     *    Dt: 457. Разчети с митници                                       (Фирма, Сделка, Валута)
     *    Ct: 482. Транзитна по сделки                                     (Контрагент, Сделка, Валута)
     *
     *    Dt: 4531. Начислен ДДС за покупките
     *    Ct: 457. Разчети с митници                                       (Фирма, Сделка, Валута)
     *
     * @param int|stdClass $id
     * @return stdClass
     */
    public function getTransaction($id)
    {
        $rec = $this->class->fetchRec($id);
        $rec->date = empty($rec->date) ? dt::today() : $rec->date;
        // Редовете се проверяват само при самото контиране, не и при изчисляване преди запис
        if (acc_Journal::throwErrorsIfFoundWhenTryingToPost()) {
            acc_journal_RejectRedirect::expect(!empty($rec->id) && $this->class->areDetailsComplete($rec->id), 'Има непопълнени редове (код по КН, произход, стойност или мито)|*!');
        }

        $entries = array();
        $amount = round($rec->vatAmount ?? 0, 2);
        if (!empty($amount)) {
            $entries = $this->getVatEntries($rec, $amount);
        }

        return (object) array(
            'reason' => "{$this->class->singleTitle} {$rec->mrn}",
            'valior' => $rec->date,
            'entries' => $entries,
        );
    }


    /**
     * Редовете за ДДС-то по внос
     *
     * @param stdClass $rec
     * @param float    $amount - ДДС-то в основната валута
     * @return array
     */
    private function getVatEntries($rec, $amount)
    {
        $productId = purchase_Setup::get('IMPORT_VAT_PRODUCT_ID');
        acc_journal_Exception::expect(!empty($productId), 'Не е избран артикул "ДДС по внос" в настройките на покупките');

        $firstDoc = doc_Threads::getFirstDocument($rec->threadId);
        acc_journal_Exception::expect(is_object($firstDoc) && $firstDoc->isInstanceOf('purchase_Purchases'), 'Декларацията трябва да е в нишка на покупка');

        $dealRec = $firstDoc->fetch('contragentClassId,contragentId');

        $contragent = array($dealRec->contragentClassId, $dealRec->contragentId);

        $customsCompanyId = purchase_Setup::get('CUSTOMS_COMPANY_ID');
        acc_journal_Exception::expect(!empty($customsCompanyId), 'Не е избрана митница в настройките на покупките');
        $customs = array('crm_Companies', $customsCompanyId);
        $deal = array($firstDoc->className, $firstDoc->that);
        $currency = array('currency_Currencies', acc_Periods::getBaseCurrencyId($rec->date));

        $entries = array();
        $entries[] = array(
            'amount' => -1 * $amount,
            'debit' => array('60201', acc_CostAllocations::getUnallocatedItemId(), array('cat_Products', $productId), 'quantity' => 0),
            'credit' => array('482', $contragent, $deal, $currency, 'quantity' => -1 * $amount),
            'reason' => 'Сторно на ДДС по внос от разходите',
        );

        $entries[] = array(
            'amount' => $amount,
            'debit' => array('457', $customs, $deal, $currency, 'quantity' => $amount),
            'credit' => array('482', $contragent, $deal, $currency, 'quantity' => $amount),
            'reason' => 'ДДС по внос към митниците',
        );

        $entries[] = array(
            'amount' => $amount,
            'debit' => array('4531'),
            'credit' => array('457', $customs, $deal, $currency, 'quantity' => $amount),
            'reason' => 'ДДС по внос за данъчен кредит',
        );

        return $entries;
    }
}
