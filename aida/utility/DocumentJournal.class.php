<?php


/**
 * Счетоводните статии на документ за documents.get (withJournal=true): дебит и кредит с перата, сума и операция.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     AI журнал на документ
 */
class aida_utility_DocumentJournal
{
    /**
     * Най-много редове от журнала за един документ
     */
    const MAX_LINES = 100;


    /**
     * Най-много показани редове за сделка; салдата по сметки са от всички
     */
    const MAX_DEAL_LINES = 200;


    /**
     * Текстът с активните статии на документа, а за сделка - всички редове с перото ѝ
     *
     * @param core_Mvc $mvc
     * @param int      $id
     *
     * @return string
     */
    public static function section($mvc, $id)
    {
        $res = '## Accounting entries' . "\n";
        if (!acc_Journal::haveRightFor('list')) {

            return $res . 'No access to the accounting journal (needs the ceo or acc role).';
        }
        if ($mvc instanceof deals_DealBase) {

            return $res . self::dealEntries($mvc, $id);
        }
        if (!cls::haveInterface('acc_TransactionSourceIntf', $mvc)) {

            return $res . 'This document type does not post to the accounting journal.';
        }

        $query = acc_Journal::getQuery();
        $query->where(array("#docType = [#1#] AND #docId = [#2#] AND #state = 'active'", $mvc->getClassId(), (int) $id));
        $query->orderBy('id', 'ASC');
        $jRecs = $query->fetchAll();
        $dealNote = self::dealNote($mvc, $id);
        if (!countR($jRecs)) {

            return $res . 'No posted entries.' . self::projected($mvc, $id) . $dealNote;
        }

        $labels = array();
        $hasStorno = false;
        foreach ($jRecs as $jRec) {
            $currency = acc_Periods::getBaseCurrencyCode($jRec->valior);
            $reason = trim((string) ($jRec->reason ?? ''));
            $res .= "\nEntry of {$jRec->valior}" . ($reason !== '' ? ": {$reason}" : '') . "; turnover " . self::amount($jRec->totalAmount ?? 0) . " {$currency}\n";
            $res .= self::tableHead($currency);

            $dQuery = acc_JournalDetails::getQuery();
            $dQuery->where(array('#journalId = [#1#]', (int) $jRec->id));
            $dQuery->orderBy('id', 'ASC');
            $count = $dQuery->count();
            $dQuery->limit(self::MAX_LINES);
            while ($dRec = $dQuery->fetch()) {
                $res .= self::row($dRec, $labels, $hasStorno);
            }
            if ($count > self::MAX_LINES) {
                $res .= 'Only the first ' . self::MAX_LINES . " of {$count} lines are shown.\n";
            }
        }

        return rtrim($res . self::stornoNote($hasStorno)) . $dealNote;
    }


    /**
     * Статиите, които черновата би контирала сега: без тях моделът ги преписва от други документи
     *
     * @param core_Mvc $mvc
     * @param int      $id
     *
     * @return string
     */
    protected static function projected($mvc, $id)
    {
        $state = (string) $mvc->fetchField((int) $id, 'state');
        if (!in_array($state, array('draft', 'pending'), true)) return '';

        try {

            return self::projectedEntries(cls::getInterface('acc_TransactionSourceIntf', $mvc)->getTransaction((int) $id));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (core_exception_Expect $e) {

            return "\nThe entries it would post could not be computed: " . $e->getMessage();
        }
    }


    /**
     * Таблицата от резултата на getTransaction()
     *
     * @param stdClass $transaction
     *
     * @return string
     */
    protected static function projectedEntries($transaction)
    {
        $entries = (array) ($transaction->entries ?? array());
        if (!countR($entries)) {

            return "\nPosting it now would make no entries.";
        }

        $valior = $transaction->valior ?? dt::today();
        $currency = acc_Periods::getBaseCurrencyCode($valior);
        $labels = array();
        $hasStorno = $hasEstimate = $hasUnknown = false;
        $total = 0;
        $rows = '';
        $line = 0;
        // Лимитът е само за таблицата. Оборотът и поясненията обхващат всички редове.
        foreach ($entries as $entry) {
            $show = ++$line <= self::MAX_LINES;
            $amount = $entry['amount'] ?? null;
            $estimate = false;
            $creditData = (array) ($entry['credit'] ?? array());
            if ($show || ($amount === null && isset($creditData['quantity']))) {
                $dRec = new stdClass();
                if ($show) {
                    self::projectedSide($entry['debit'] ?? array(), 'debit', $dRec, $labels);
                }
                $credit = self::projectedSide($creditData, 'credit', $dRec, $labels, $show);
                // Сметките със стратегия се оценяват при контирането, тук по средната цена сега.
                if ($amount === null && !empty($credit['accRec']->strategy) && !empty($credit['complete']) && isset($dRec->creditQuantity, $credit['accRec']->systemId)) {
                    $amount = acc_strategy_WAC::getAmount($dRec->creditQuantity, $valior, $credit['accRec']->systemId, $credit['items'][0], $credit['items'][1], $credit['items'][2], 12);
                    $estimate = ($amount !== null);
                }
            }
            $hasEstimate = $hasEstimate || $estimate;
            $hasUnknown = $hasUnknown || ($amount === null);
            $hasStorno = $hasStorno || ((float) $amount < 0);
            $total += (float) $amount;
            if (!$show) continue;

            $dRec->amount = $amount;
            $amountText = ($amount === null) ? 'set at posting' : (($estimate ? '~' : '') . self::amount($amount));
            $rows .= '| ' . self::side($dRec, 'debit', $labels) . ' | ' . self::side($dRec, 'credit', $labels) . ' | ' . $amountText . ' | ' . self::cell($entry['reason'] ?? '') . " |\n";
        }

        $res = "\nNot posted yet. Posting it now would make these entries (valior {$valior}); turnover " . ($hasEstimate ? '~' : '') . self::amount($total) . " {$currency}" . ($hasUnknown ? ' without the lines set at posting' : '') . "\n";
        $res .= self::tableHead($currency) . $rows;
        if (countR($entries) > self::MAX_LINES) {
            $res .= 'Only the first ' . self::MAX_LINES . ' of ' . countR($entries) . " lines are shown.\n";
        }
        if ($hasEstimate) {
            $res .= "~ Stock and other cost lines are valued at posting by the average cost then; shown at today's average. Do not copy them from other documents.\n";
        }

        return rtrim($res . self::stornoNote($hasStorno));
    }


    /**
     * Страната от реда на getTransaction() като полетата на журнала; липсващите пера получават временен ключ
     *
     * @param array    $data   [сметка, перо1, перо2, перо3, 'quantity' => ...]
     * @param string   $side   debit|credit
     * @param stdClass $dRec
     * @param array    $labels кеш на перата
     * @param bool     $show   дали редът се показва в таблицата
     *
     * @return array|null сметката, ид-тата на перата и дали всички пера ги има
     */
    protected static function projectedSide($data, $side, $dRec, &$labels, $show = true)
    {
        $data = (array) $data;
        $accRec = is_string($data[0] ?? null) ? acc_Accounts::getRecBySystemId($data[0]) : null;
        if (!is_object($accRec) || (!$show && empty($accRec->strategy))) return null;
        $dRec->{"{$side}AccId"} = $accRec->id;
        if (array_key_exists('quantity', $data)) {
            $dRec->{"{$side}Quantity"} = $data['quantity'];
        }

        $items = array(null, null, null);
        $complete = true;
        foreach (array(1, 2, 3) as $pos) {
            $value = $data[$pos] ?? null;
            if ($value === null) continue;
            $itemId = null;
            if (is_array($value) && countR($value) == 2) {
                list($class, $objectId) = array_values($value);
                $iRec = cls::load($class, true) ? acc_Items::fetchItem($class, (int) $objectId) : null;
                if (is_object($iRec)) {
                    $itemId = (int) $iRec->id;
                } else {
                    if (!$show) return null;
                    // Перо, което ще се създаде при контирането
                    $itemId = -(countR($labels) + 1);
                    $labels[$itemId] = array('label' => cls::load($class, true) ? self::cell(strip_tags((string) cls::get($class)->getTitleById((int) $objectId, false))) : "{$class} {$objectId}", 'unit' => '');
                    $complete = false;
                }
            } elseif (is_numeric($value)) {
                $itemId = (int) $value;
            }
            $dRec->{"{$side}Item{$pos}"} = $itemId;
            $items[$pos - 1] = ($itemId > 0) ? $itemId : null;
        }

        return array('accRec' => $accRec, 'items' => $items, 'complete' => $complete);
    }


    /**
     * Насока към сделката на нишката: салдото и движенията ѝ са в едно четене на нея
     *
     * @param core_Mvc $mvc
     * @param int      $id
     *
     * @return string
     */
    protected static function dealNote($mvc, $id)
    {
        if (!isset($mvc->fields['threadId'])) return '';
        $threadId = (int) $mvc->fetchField((int) $id, 'threadId');
        $firstDoc = $threadId ? doc_Threads::getFirstDocument($threadId) : null;
        if (!is_object($firstDoc) || !($firstDoc->getInstance() instanceof deals_DealBase)) return '';
        $handle = '#' . $firstDoc->getHandle();

        return "\nThis document is in the thread of deal {$handle}: for the deal's balance, turnover or all its postings call " . aida_Commands::name('documents.get') . " on {$handle} with withJournal=true instead of reading each document.";
    }


    /**
     * Всички редове от журнала с перото на сделката, по документи, и салдото ѝ по сметки
     *
     * @param core_Mvc $mvc
     * @param int      $id
     *
     * @return string
     */
    protected static function dealEntries($mvc, $id)
    {
        $itemRec = acc_Items::fetchItem($mvc->getClassId(), (int) $id);
        if (!is_object($itemRec)) {

            return 'Nothing is posted for this deal yet.';
        }
        try {
            $dRecs = acc_Journal::getEntries($itemRec->id);
        } catch (core_exception_Expect $e) {

            return 'The journal of this deal could not be read.';
        }
        if (!countR($dRecs)) {

            return 'Nothing is posted for this deal yet.';
        }
        usort($dRecs, function ($a, $b) {
            return array((int) ($a->jid ?? $a->journalId), (int) $a->id) <=> array((int) ($b->jid ?? $b->journalId), (int) $b->id);
        });

        // Салдото на сделката по сметки: само страната, на която е перото; валутата е базовата за вальора
        $itemId = (int) $itemRec->id;
        $totals = array();
        foreach ($dRecs as $dRec) {
            $currency = acc_Periods::getBaseCurrencyCode($dRec->valior);
            foreach (array('debit', 'credit') as $side) {
                if (!in_array($itemId, array((int) ($dRec->{"{$side}Item1"} ?? 0), (int) ($dRec->{"{$side}Item2"} ?? 0), (int) ($dRec->{"{$side}Item3"} ?? 0)), true)) continue;
                $key = (int) $dRec->{"{$side}AccId"} . '|' . $currency;
                $totals[$key] = $totals[$key] ?? array('debit' => 0, 'credit' => 0);
                $totals[$key][$side] += (float) ($dRec->amount ?? 0);
            }
        }

        $count = countR($dRecs);
        $res = "All {$count} journal lines where this deal is an item, from every document (also transfers from other deals).\n";
        $res .= "\nDeal balance per account (debit - credit; a credit balance is negative)\n| Account | Currency | Debit | Credit | Balance |\n| --- | --- | --- | --- | --- |\n";
        $revenueNote = '';
        foreach ($totals as $key => $sum) {
            list($accId, $currency) = explode('|', $key) + array('', '');
            $accRec = acc_Accounts::fetch((int) $accId, 'num,title');
            $account = is_object($accRec) ? trim(($accRec->num ?? '') . ' ' . self::title($accRec->title ?? '')) : '?';

            // Себестойността и разпределените разходи се дебитират в приходната сметка
            if (is_object($accRec) && strpos((string) ($accRec->num ?? ''), '70') === 0 && round($sum['debit'], 2) != 0) {
                $revenueNote = "\nRevenue accounts (70x): credit is the sales revenue; debit is the cost of goods sold (70x/321) and costs allocated to the deal (70x/60x), not revenue; the balance is the gross profit (negative = profit).";
            }
            $res .= '| ' . self::cell($account) . " | {$currency} | " . self::amount($sum['debit']) . ' | ' . self::amount($sum['credit']) . ' | ' . self::amount($sum['debit'] - $sum['credit']) . " |\n";
        }

        $labels = $docs = array();
        $hasStorno = false;
        $lastJournal = null;
        foreach (array_slice($dRecs, 0, self::MAX_DEAL_LINES) as $dRec) {
            $journalId = (int) ($dRec->jid ?? $dRec->journalId);
            if ($journalId !== $lastJournal) {
                $lastJournal = $journalId;
                $currency = acc_Periods::getBaseCurrencyCode($dRec->valior);
                $reason = trim((string) ($dRec->reason ?? ''));
                $res .= "\n" . self::docLabel($dRec->docType ?? null, $dRec->docId ?? null, $docs) . ", {$dRec->valior}" . ($reason !== '' ? ": {$reason}" : '') . "\n";
                $res .= self::tableHead($currency);
            }
            $res .= self::row($dRec, $labels, $hasStorno);
        }
        if ($count > self::MAX_DEAL_LINES) {
            $res .= "\nOnly the first " . self::MAX_DEAL_LINES . " of {$count} lines are shown; the balances above cover all of them.\n";
        }

        return rtrim($res . self::stornoNote($hasStorno) . $revenueNote . self::noteNote($dRecs));
    }


    /**
     * Бележка за известията: осчетоводяват само ДДС, сумата идва с последващ документ
     *
     * @param array $dRecs редовете на сделката
     *
     * @return string
     */
    protected static function noteNote($dRecs)
    {
        $checked = array();
        foreach ($dRecs as $dRec) {
            $classId = (int) ($dRec->docType ?? 0);
            $docId = (int) ($dRec->docId ?? 0);
            if (!$classId || !$docId || isset($checked["{$classId}|{$docId}"])) continue;
            $checked["{$classId}|{$docId}"] = true;
            if (!cls::load($classId, true) || !(cls::get($classId) instanceof deals_InvoiceMaster)) continue;
            if (cls::get($classId)->fetchField($docId, 'type') == 'dc_note') {

                return "\nInvoices and credit/debit notes post only VAT. A credit note reaches 411/401 and stock only through its follow-up document in the deal: a value correction (#Vcr) for an amount, a return receipt (#Sr) in a sale or a return shipment order (#Exp) in a purchase for a quantity. Without it the note's gross amount stays as balance on 411/401 and its amount without VAT stays in revenue (sale) or stock (purchase), although the invoices are paid: that is a missing document, not money owed.";
            }
        }

        return '';
    }


    /**
     * Хендълът на документа на статията; документ от тайна папка остава скрит
     *
     * @param int|null $classId
     * @param int|null $docId
     * @param array    $docs кеш
     *
     * @return string
     */
    protected static function docLabel($classId, $docId, &$docs)
    {
        $key = (int) $classId . '|' . (int) $docId;
        if (!isset($docs[$key])) {
            $docs[$key] = 'Document in a secret folder (hidden)';
            if ((int) $classId && (int) $docId && cls::load((int) $classId, true)) {
                // Заявките при Аида не връщат документи от тайни папки
                $Doc = cls::get((int) $classId);
                if (cls::haveInterface('doc_DocumentIntf', $Doc) && is_object($Doc->fetch((int) $docId))) {
                    $docs[$key] = '#' . $Doc->getHandle((int) $docId);
                }
            }
        }

        return $docs[$key];
    }


    /**
     * Заглавният ред на таблицата със статии
     */
    protected static function tableHead($currency)
    {
        return "| Debit | Credit | Amount, {$currency} | Operation |\n| --- | --- | --- | --- |\n";
    }


    /**
     * Ред от таблицата със статии
     *
     * @param stdClass $dRec
     * @param array    $labels    кеш на перата
     * @param bool     $hasStorno има ли отрицателна сума досега
     *
     * @return string
     */
    protected static function row($dRec, &$labels, &$hasStorno)
    {
        $hasStorno = $hasStorno || ((float) ($dRec->amount ?? 0) < 0);
        $operation = empty($dRec->reasonCode) ? '' : (string) acc_Operations::fetchField((int) $dRec->reasonCode, 'title');

        return '| ' . self::side($dRec, 'debit', $labels) . ' | ' . self::side($dRec, 'credit', $labels) . ' | ' . self::amount($dRec->amount ?? 0) . ' | ' . self::cell($operation) . " |\n";
    }


    /**
     * Червеното сторно лесно се чете обратно: дебитът си остава дебит, само с минус
     */
    protected static function stornoNote($hasStorno)
    {
        return $hasStorno ? "\nA negative amount is a red reversal (storno): it reduces the debit turnover of the debit account and the credit turnover of the credit account; it does not swap the sides." : '';
    }


    /**
     * Сметката с перата и количеството от едната страна на реда
     *
     * @param stdClass $dRec
     * @param string   $side   debit|credit
     * @param array    $labels кеш на перата
     *
     * @return string
     */
    protected static function side($dRec, $side, &$labels)
    {
        $accRec = acc_Accounts::fetch((int) ($dRec->{"{$side}AccId"} ?? 0), 'num,title');
        $text = is_object($accRec) ? trim(($accRec->num ?? '') . ' ' . self::title($accRec->title ?? '')) : '?';

        $items = array();
        $unit = '';
        foreach (array(1, 2, 3) as $pos) {
            $itemId = (int) ($dRec->{"{$side}Item{$pos}"} ?? 0);
            if (!$itemId) continue;
            if (!isset($labels[$itemId])) {
                $labels[$itemId] = self::item($itemId);
            }
            $items[] = $labels[$itemId]['label'];
            if ($labels[$itemId]['unit'] !== '') {
                $unit = $labels[$itemId]['unit'];
            }
        }
        if ($items) {
            $text .= ': ' . implode(' / ', $items);
        }

        // Количеството е нужно, когато не съвпада със сумата: артикули и чужда валута
        $quantity = $dRec->{"{$side}Quantity"} ?? null;
        if ($quantity !== null && round((float) $quantity, 4) != 0 && round((float) $quantity, 2) != round((float) ($dRec->amount ?? 0), 2)) {
            $text .= ', qty ' . rtrim(rtrim(number_format((float) $quantity, 4, '.', ''), '0'), '.') . ($unit !== '' ? " {$unit}" : '');
        }

        return self::cell($text);
    }


    /**
     * Описание на перо: хендъл на документа, или наименованието с папката
     *
     * @param int $itemId
     *
     * @return array ['label' => ..., 'unit' => ...]
     */
    protected static function item($itemId)
    {
        $iRec = acc_Items::fetch($itemId, 'title,classId,objectId,uomId');
        if (!is_object($iRec)) {

            return array('label' => "item {$itemId}", 'unit' => '');
        }
        $title = self::title($iRec->title ?? '');
        $unit = empty($iRec->uomId) ? '' : (string) cat_UoM::getShortName((int) $iRec->uomId);
        $classId = (int) ($iRec->classId ?? 0);
        $objectId = (int) ($iRec->objectId ?? 0);
        if (!$classId || !$objectId || !cls::load($classId, true)) {

            return array('label' => $title, 'unit' => $unit);
        }

        // Заявките при Аида не връщат обекти от тайни папки, затова те остават без хендъл
        $mvc = cls::get($classId);
        $handle = null;
        if (cls::haveInterface('doc_FolderIntf', $mvc) && isset($mvc->fields['folderId'])) {
            $folderId = (int) $mvc->fetchField($objectId, 'folderId');
            if ($folderId) {
                $handle = '#' . doc_Folders::$folderAbbr . $folderId;
            }
        } elseif (cls::haveInterface('doc_DocumentIntf', $mvc)) {
            $oRec = $mvc->fetch($objectId);
            if (is_object($oRec) && $mvc->haveRightFor('single', $oRec)) {
                $handle = '#' . $mvc->getHandle($objectId);

                // Сделките и другите документи се познават по хендъла; артикулите и по името
                if (!($mvc instanceof cat_Products)) {

                    return array('label' => $handle, 'unit' => $unit);
                }
            }
        }

        return array('label' => $handle ? "{$title} ({$handle})" : $title, 'unit' => $unit);
    }


    /**
     * Заглавие с вграден превод
     */
    protected static function title($title)
    {
        $title = (string) $title;

        return (strpos($title, '||') !== false) ? tr($title) : $title;
    }


    /**
     * Сума с две десетични и интервал за хилядите
     */
    protected static function amount($value)
    {
        return number_format((float) $value, 2, '.', ' ');
    }


    /**
     * Текст за клетка от таблица
     */
    protected static function cell($text)
    {
        return str_replace(array('|', "\n", "\r"), array('/', ' ', ' '), (string) $text);
    }
}
