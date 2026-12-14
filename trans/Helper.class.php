<?php


/**
 * Помощен клас за транспорта
 *
 *
 * @category  bgerp
 * @package   trans
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
abstract class trans_Helper
{
    /**
     * Конвертира масив към табличен такъв
     *
     * @param mixed $array
     *
     * @return array $res
     */
    public static function convertToUnitTableArr($array)
    {
        $res = array('unitId' => array(), 'quantity' => array());
        $arr = arr::make($array);
        
        foreach ($arr as $unitId => $quantity) {
            $res['unitId'][] = (int) $unitId;
            $res['quantity'][] = (int) $quantity;
        }
        
        return $res;
    }
    
    
    /**
     * Конвертира масив с ЛЕ към такъв удобен за работа на core_Table
     *
     * @param mixed $value
     *
     * @return array $res
     */
    public static function convertTableUnitToTableArr($value)
    {
        $res = array('unitId' => array(), 'quantity' => array());
        $arr = core_Type::getByName('table(columns=unitId|quantity)')->toArray($value);
        foreach ($arr as $i => $obj) {
            $res['unitId'][$i] = (int) $obj->unitId;
            $res['quantity'][$i] = (int) $obj->quantity;
        }
        
        return $res;
    }
    
    
    /**
     * Конвертира таблични данни на ЛЕ към нормален масив
     *
     * @param array $arr
     *
     * @return array|NULL $res
     */
    public static function convertTableToNormalArr($arr)
    {
        if (is_array($arr) && !array_key_exists('unitId', $arr)) {
            
            return $arr;
        }
        $arr = is_array($arr) ? $arr : self::convertTableUnitToTableArr($arr);
        
        $res = array();
        foreach ($arr['unitId'] as $i => $unitId) {
            $res[$unitId] = (int) $arr['quantity'][$i];
        }
        
        $res = (is_array($res) && countR($res)) ? $res : null;
        
        return $res;
    }
    
    
    /**
     * Комбинира транспортните единици
     *
     * @param mixed $transUnits
     * @param mixed $transUnitsTable
     *
     * @return array $combined
     */
    public static function getCombinedTransUnits(&$transUnits, &$transUnitsTable)
    {
        $transUnits = self::convertTableToNormalArr($transUnits);
        $transUnits = empty($transUnits) ? array() : $transUnits;
        
        $transUnitsTable = self::convertTableToNormalArr($transUnitsTable);
        $transUnitsTable = empty($transUnitsTable) ? array() : $transUnitsTable;
        
        $combined = $transUnitsTable + $transUnits;
        ksort($combined);
        
        return $combined;
    }


    /**
     * Показва транспортните единици в документа
     *
     * @param array $transUnits      - масив с логистичните еденици и техните к-ва
     * @param boolean $combineByName - дали да се групират по име или да са подробни
     * @param string $divider        - разделител
     * @return string $str           - готовия стринг за показване
     */
    public static function displayTransUnits($transUnits, $combineByName = true, $divider = ' + ')
    {
        $transUnits = empty($transUnits) ? array() : $transUnits;

        $displayArr = $combined = array();
        foreach ($transUnits as $unitId => $quantity) {
            if (empty($quantity)) continue;

            $unitId = ($unitId) ? $unitId : self::fetchIdByName('load');
            $uRec = trans_TransportUnits::fetch($unitId, 'name,pluralName');

            if($combineByName){
                $nameArr = explode(' [', $uRec->name);
                $pluralNameArr = explode(' [', $uRec->pluralName);
                $nameArr[0] = tr(mb_strtolower($nameArr[0]));
                $pluralNameArr[0] = tr(mb_strtolower($pluralNameArr[0]));
                $key = "{$nameArr[0]}|{$pluralNameArr[0]}";
            } else {
                $name = tr(mb_strtolower($uRec->name));
                $pluralName = tr(mb_strtolower($uRec->pluralName));
                $key = "{$name}|{$pluralName}";
            }

            if (!isset($combined[$key])) {
                $combined[$key] = 0;
            }
            $combined[$key] += $quantity;
        }

        // Вербализиране на к-то спрямо числото на обединената ЛЕ
        foreach ($combined as $key => $quantity) {
            $unitNameArr = explode('|', $key);
            $unitName = ($quantity == 1) ? $unitNameArr[0] : $unitNameArr[1];
            $quantity = core_Type::getByName('int')->toVerbal($quantity);
            $displayArr[] = "<span class='nowrap'><span class='transUnitQuantity'>{$quantity}</span> {$unitName}</span>";
        }

        $str = implode($divider, $displayArr);
        
        return $str;
    }
    
    
    /**
     * Сумира транспортните единици
     *
     * @param array $arr
     * @param mixed $unitTable
     */
    public static function sumTransUnits(&$arr, $unitTable)
    {
        if (empty($unitTable)) {
            
            return;
        }
        
        $readyLu = trans_Helper::convertTableToNormalArr($unitTable);
        foreach ($readyLu as $uId => $qId) {
            if (!array_key_exists($uId, $arr)) {
                $arr[$uId] = (int) 0;
            }
            
            $arr[$uId] += (int) $qId;
        }
    }
    
    
    /**
     * Проверка на транспортните единици
     *
     * @param array $arr1
     * @param array $arr2
     *
     * @return bool
     */
    public static function checkTransUnits($arr1, $arr2)
    {
        $arr1 = arr::make($arr1);
        ksort($arr1);
        foreach ($arr1 as &$v1) {
            $v1 = (int) $v1;
        }
        
        $arr2 = arr::make($arr2);
        ksort($arr2);
        foreach ($arr2 as &$v2) {
            $v2 = (int) $v2;
        }
        
        return (serialize($arr1) == serialize($arr2));
    }


    /**
     * Допълва транспортната информация до пълния договор на trans_TransportableIntf.
     *
     * @param mixed $info
     *
     * @return array
     */
    public static function normalizeTransportLineInfo($info)
    {
        $defaults = array(
            'state' => null,
            'baseAmount' => null,
            'amount' => null,
            'amountVerbal' => null,
            'currencyId' => null,
            'notes' => null,
            'stores' => array(),
            'cases' => array(),
            'zoneId' => null,
            'readiness' => null,
            'weight' => null,
            'volume' => null,
            'transportUnits' => array(),
            'contragentName' => null,
            'address' => null,
            'storeMovement' => null,
            'locationId' => null,
            'addressInfo' => null,
            'countryId' => null,
            'place' => null,
            'features' => array(),
            'deliveryOn' => null,
            'valior' => null,
        );

        $res = array_replace($defaults, (array) $info);
        foreach (array('stores', 'cases', 'transportUnits', 'features') as $arrayField) {
            $res[$arrayField] = (array) $res[$arrayField];
        }

        return $res;
    }


    /**
     * Коя от датите ще се използва за експедиране
     *
     * @param string $valior      - вальор
     * @param int $lineId         - ид на транспортна линия (ако има)
     * @param string $activatedOn - дата на активиране
     * @param string $loadingOn   - дата на товарене
     * @return datetime|null      - изчислената дата за експедиране
     */
    public static function calcShippedOnDate($valior, $lineId, $activatedOn, $loadingOn)
    {
        $shippedDate = null;

        if(!empty($loadingOn)){
            $shippedDate = $loadingOn;
        } elseif(isset($lineId)){
            $shippedDate = trans_Lines::fetchField($lineId, 'start');
        } elseif(!empty($valior)) {
            $startTime = trans_Setup::get('START_WORK_TIME');
            $shippedDate = "{$valior} {$startTime}:00";
        }

        $shippedDate = (!empty($shippedDate) && $shippedDate >= dt::now()) ? $shippedDate :(dt::today() . " " . trans_Setup::get('END_WORK_TIME') . ":00");

        return $shippedDate;
    }


    /**
     * Коя от датите ще се използва за експедиране
     *
     * @param int $threadId   - ид на нишка
     * @param string $valior  - вальор
     * @return datetime|null  - изчислената дата за доставка
     */
    public static function calcDeliveryOnDate($threadId, $valior)
    {
        $deliveryDate = null;
        $firstDoc = doc_Threads::getFirstDocument($threadId);

        if($firstDoc->isInstanceOf('deals_DealMaster') && ($dealRec = $firstDoc->fetch('deliveryTermTime,deliveryTime,valior'))){
            $deliveryCalced = $dealRec->deliveryTime;

            // "Срок до" без час (00:00) включва и самия ден - до края на работния ден
            if (!empty($deliveryCalced) && substr($deliveryCalced, 11) === '00:00:00') {
                $deliveryCalced = substr($deliveryCalced, 0, 10) . ' ' . trans_Setup::get('END_WORK_TIME') . ':00';
            }
            if (!empty($dealRec->deliveryTermTime)) {
                // Срок в цели дни дава дата - до края на работния ден; срок в часове дава и час
                $deliveryCalced = dt::addSecs($dealRec->deliveryTermTime, $valior, false);
                if (strlen($deliveryCalced) == 10) {
                    $deliveryCalced .= ' ' . trans_Setup::get('END_WORK_TIME') . ':00';
                }
            }
            if(!empty($deliveryCalced)){
                $deliveryDate = $deliveryCalced;
            }
        }

        return $deliveryDate;
    }
}
