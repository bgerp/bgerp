<?php


/**
 * Помощен клас-имплементация на интерфейса acc_TransactionSourceIntf за класа purchase_ClosedCustomsDeclarations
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
class purchase_transaction_CloseCustomsDeclaration extends deals_ClosedDealTransaction
{
    /**
     *
     * @var purchase_ClosedCustomsDeclarations
     */
    public $class;


    /**
     * Отписва остатъка по декларацията към митницата
     *
     * Дебитно салдо (надплатено):
     *
     *    Dt: 6913. Отписани вземания по Финансови сделки         (Митница, Декларация)
     *    Ct: 457                                                 (Митница, Декларация, Валута)
     *
     * Кредитно салдо (недоплатено):
     *
     *    Dt: 457                                                 (Митница, Декларация, Валута)
     *    Ct: 7913. Отписани задължения по Финансови сделки       (Митница, Декларация)
     *
     * @param int|stdClass $id
     * @return stdClass
     */
    public function getTransaction($id)
    {
        expect($rec = $this->class->fetchRec($id));
        $firstDoc = doc_Threads::getFirstDocument($rec->threadId);
        $docRec = $firstDoc->fetch();

        $valior = $this->class->getValiorDate($rec);
        if (acc_Journal::throwErrorsIfFoundWhenTryingToPost()) {
            acc_journal_RejectRedirect::expect(!acc_plg_Contable::haveDocumentInThreadWithStates($rec->threadId, 'pending,draft', $rec->containerId), 'Към декларацията има документ в състояние заявка и/или чернова|*!');
            acc_journal_RejectRedirect::expect(!$firstDoc->getInstance()->hasUnreceivedProducts($docRec), 'Има незаприходени стоки, за които е начислено мито|*!');
        }
        if (Mode::is('saveTransaction')) {
            $rec->valior = $valior;
        }

        $result = (object) array('reason' => $rec->notes ?? null, 'valior' => $valior, 'totalAmount' => 0, 'entries' => array());

        // Декларация без мито и ДДС няма записи в журнала
        $itemRec = acc_Items::fetchItem($firstDoc->className, $firstDoc->that);
        if (!is_object($itemRec)) {

            return $result;
        }

        // Без записите на самото приключване и само страната по перото на декларацията
        $jRecs = array();
        $classId = $this->class->getClassId();
        foreach (acc_Journal::getEntries(array($firstDoc->className, $firstDoc->that)) as $jId => $jRec) {
            if ($jRec->docType == $classId && $jRec->docId == ($rec->id ?? null)) {
                continue;
            }

            $jRec = clone $jRec;
            foreach (array('debit', 'credit') as $side) {
                if ($jRec->{"{$side}Item2"} != $itemRec->id) {
                    $jRec->{"{$side}AccId"} = null;
                }
            }
            $jRecs[$jId] = $jRec;
        }

        $deal = array($firstDoc->className, $firstDoc->that);
        $customs = array('crm_Companies', $docRec->customsCompanyId);
        foreach (acc_Balances::getBlQuantities($jRecs, '457', null, null, array(), $valior) as $currencyItemId => $bl) {
            $amount = round($bl->amount, 2);
            if (empty($amount)) {
                continue;
            }

            $account = array('457', $customs, $deal, $currencyItemId, 'quantity' => abs(round($bl->quantity, 9)));
            if ($amount > 0) {
                $entry = array('debit' => array('6913', $customs, $deal), 'credit' => $account, 'reason' => 'Извънредни разходи - надплатени');
            } else {
                $entry = array('debit' => $account, 'credit' => array('7913', $customs, $deal), 'reason' => 'Извънредни приходи - недоплатени');
            }

            $result->entries[] = array('amount' => abs($amount)) + $entry;
            $result->totalAmount += abs($amount);
        }

        return $result;
    }
}
