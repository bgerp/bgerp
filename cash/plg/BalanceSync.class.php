<?php


/**
 * Клас 'cash_plg_BalanceSync'
 * Плъгин който след изчисляването на горещия баланс го синхронизира с cash_Cases
 *
 *
 * @category  bgerp
 * @package   cash
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @see 	  acc_Balances
 */
class cash_plg_BalanceSync extends core_Plugin
{

    /**
     * След изчисляване на баланса синхронизира касовите наличности
     */
    public static function on_AfterRecalcBalances(acc_Balances $mvc, &$data)
    {
        // Подготовка на салдата на касите от баланса
        $cashBalanceArr = self::prepareCashBalanceData();
        cash_Cases::sync($cashBalanceArr);
    }


    /**
     * Извлича информацията нужна за ъпдейт на касата
     */
    private static function prepareCashBalanceData()
    {
        $arr = $iRecs = array();
        $balanceRec = acc_Balances::getLastBalance();

        // Ако няма баланс няма какво да подготвяме
        if (empty($balanceRec)) return $arr;


        // Филтриране да се показват само за 501 сметка
        $dQuery = acc_BalanceDetails::getQuery();
        $accRec = acc_Accounts::getRecBySystemId(501);
        $dQuery->in("accountId", array($accRec->id => $accRec->id));
        $dQuery->where("#balanceId = {$balanceRec->id} AND #ent1Id IS NOT NULL");
        $recs = $dQuery->fetchAll();

        // Кои са ид-та на перата от баланса
        $itemIds = arr::extractValuesFromArray($recs, "ent1Id");
        $itemIds += arr::extractValuesFromArray($recs, "ent2Id");
        if(countR($itemIds)){
            $itemQuery = acc_Items::getQuery();
            $itemQuery->in('id', $itemIds);
            $itemQuery->show('classId,objectId');
            $iRecs = $itemQuery->fetchAll();
        }

        // За всеки запис от баланса
        foreach ($recs as $rec) {
            $pItem = $iRecs[$rec->ent1Id];
            $cItem = $iRecs[$rec->ent2Id];
            if(!array_key_exists($pItem->objectId, $arr)) {
                $arr[$pItem->objectId] = (object)array('id' => $pItem->objectId, 'currencies' => array());
            }
            if(!array_key_exists($cItem->objectId, $arr[$pItem->objectId]->currencies)) {
                $arr[$pItem->objectId]->currencies[$cItem->objectId] = (object)array('currencyId' => $cItem->objectId,
                                                                                     'quantity' => 0, 'amount' => 0);
            }
            $arr[$pItem->objectId]->currencies[$cItem->objectId]->quantity += $rec->blQuantity;
            $arr[$pItem->objectId]->currencies[$cItem->objectId]->amount += $rec->blAmount;
        }

        self::prepareDayData($arr, $balanceRec);

        // Връщане на групираните крайни суми
        return $arr;
    }


    /**
     * Движението по касите за днес и салдото в началото на деня
     */
    private static function prepareDayData(&$arr, $balanceRec)
    {
        $today = dt::today();
        $cashAccId = acc_Accounts::getRecBySystemId('501')->id;
        $nonCashAccId = acc_Accounts::getRecBySystemId('502')->id;

        // От днес до края на баланса, за да се извадят от салдото и по-късните вальори
        $jQuery = acc_JournalDetails::getQuery();
        acc_JournalDetails::filterQuery($jQuery, $today, $balanceRec->toDate);
        $jQuery->EXT('journalCreatedOn', 'acc_Journal', 'externalName=createdOn,externalKey=journalId');
        $jQuery->where("#debitAccId IN ({$cashAccId}, {$nonCashAccId}) OR #creditAccId IN ({$cashAccId}, {$nonCashAccId})");
        $jQuery->addOption('STRAIGHT_JOIN');
        $jRecs = $jQuery->fetchAll();
        if(!countR($jRecs)) return;

        $itemIds = array();
        foreach ($jRecs as $jRec) {
            foreach (array('debitItem1', 'debitItem2', 'creditItem1', 'creditItem2') as $fld) {
                if(!empty($jRec->{$fld})) {
                    $itemIds[$jRec->{$fld}] = $jRec->{$fld};
                }
            }
        }
        $itemQuery = acc_Items::getQuery();
        $itemQuery->in('id', $itemIds);
        $itemQuery->show('classId,objectId');
        $iRecs = $itemQuery->fetchAll();

        $caseClassId = cash_Cases::getClassId();
        $inBalance = array();
        foreach ($jRecs as $jRec) {
            foreach (array('debit' => 1, 'credit' => -1) as $side => $sign) {
                $accId = $jRec->{"{$side}AccId"};
                if($accId != $cashAccId && $accId != $nonCashAccId) continue;

                $caseItem = $iRecs[$jRec->{"{$side}Item1"}] ?? null;
                $keyItem = $iRecs[$jRec->{"{$side}Item2"}] ?? null;
                if(!is_object($caseItem) || !is_object($keyItem) || $caseItem->classId != $caseClassId) continue;

                $caseId = $caseItem->objectId;
                $key = $keyItem->objectId;
                $isCash = ($accId == $cashAccId);
                $quantity = $sign * ($jRec->{"{$side}Quantity"} ?? 0);
                $amount = $sign * ($jRec->amount ?? 0);

                // Влезлите в баланса движения по касата, за изчисляване на салдото в началото на деня
                if($isCash && $jRec->journalCreatedOn <= $balanceRec->lastCalculate) {
                    $inBalance[$caseId][$key] = ($inBalance[$caseId][$key] ?? 0) + $quantity;
                }
                if($jRec->valior != $today) continue;

                if(!array_key_exists($caseId, $arr)) {
                    $arr[$caseId] = (object)array('id' => $caseId, 'currencies' => array());
                }
                if(!isset($arr[$caseId]->day)) {
                    $arr[$caseId]->day = (object)array('date' => $today, 'amount' => 0, 'cash' => array(), 'nonCash' => array());
                }
                $day = $arr[$caseId]->day;
                $day->amount += $amount;

                $group = $isCash ? 'cash' : 'nonCash';
                if(!array_key_exists($key, $day->{$group})) {
                    $day->{$group}[$key] = (object)array('start' => null, 'quantity' => 0, 'docs' => array());
                }
                $kData = $day->{$group}[$key];
                $kData->quantity += $isCash ? $quantity : $amount;

                if(!array_key_exists($jRec->docType, $kData->docs)) {
                    $kData->docs[$jRec->docType] = (object)array('quantity' => 0, 'docs' => array());
                }
                $docQuantity = $isCash ? $quantity : $amount;
                $kData->docs[$jRec->docType]->quantity += $docQuantity;
                $kData->docs[$jRec->docType]->docs[$jRec->docId] = ($kData->docs[$jRec->docType]->docs[$jRec->docId] ?? 0) + $docQuantity;
            }
        }

        // Салдото в началото на деня е текущото без влезлите в баланса движения от днес нататък
        foreach ($arr as $caseId => $cData) {
            if(!isset($cData->day)) continue;

            $currencyIds = array_keys($cData->currencies + $cData->day->cash);
            foreach ($currencyIds as $currencyId) {
                if(!array_key_exists($currencyId, $cData->day->cash)) {
                    $cData->day->cash[$currencyId] = (object)array('start' => null, 'quantity' => 0, 'docs' => array());
                }
                $blQuantity = isset($cData->currencies[$currencyId]) ? $cData->currencies[$currencyId]->quantity : 0;
                $cData->day->cash[$currencyId]->start = $blQuantity - ($inBalance[$caseId][$currencyId] ?? 0);
            }
        }
    }
}