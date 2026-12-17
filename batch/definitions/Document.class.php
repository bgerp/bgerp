<?php


/**
 * Базов драйвер за вид партида 'хендлър на документ с дата'
 *
 *
 * @category  bgerp
 * @package   batch
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title Хендлър на документ с дата
 */
class batch_definitions_Document extends batch_definitions_Proto
{
    /**
     * Плейсхолдър на полето
     *
     * @param string
     */
    public $fieldPlaceholder = 'yyyymmdd-abbr№';


    /**
     * Дали в подсказките на полето за партида да са само активните партиди
     *
     * @param bool
     */
    public $suggestOnlyActiveBatches = true;
    
    
    /**
     * Връща автоматичния партиден номер според класа
     *
     * @param mixed         $documentClass - класа за който ще връщаме партидата
     * @param int           $id            - ид на документа за който ще връщаме партидата
     * @param int           $storeId       - склад
     * @param datetime|NULL $date          - дата
     *
     * @return mixed $value        - автоматичния партиден номер, ако може да се генерира
     */
    public function getAutoValue($documentClass, $id, $storeId, $date = null)
    {
        $Class = cls::get($documentClass);
        expect($dRec = $Class->fetchRec($id));

        $handle = mb_strtoupper($Class->getHandle($dRec->id));
        $date = isset($Class->valiorFld) ? $dRec->{$Class->valiorFld} : null;
        $date = (!empty($date)) ? $date : dt::today();
        $date = str_replace('-', '', $date);
        
        $res = "{$date}-{$handle}";

        return $res;
    }
    
    
    /**
     * Проверява дали стойността е невалидна
     *
     * @param string $value    - стойноста, която ще проверяваме
     * @param float  $quantity - количеството
     * @param string &$msg     - текста на грешката ако има
     *
     * @return bool - валиден ли е кода на партидата според дефиницията или не
     */
    public function isValid($value, $quantity, &$msg)
    {
        // Ако артикула вече има партида за този артикул с тази стойност, се приема че е валидна
        if (batch_Items::fetchField(array("#productId = {$this->rec->productId} AND #batch = '[#1#]'", $value))) {

            return true;
        }

        if (!preg_match("/^[0-9]{8}[\-]{1}[A-Z]{1,3}[0-9]+/", $value)) {
            $date = str_replace('-', '', dt::today());
            $msg = "Формата трябва да е във вида на|* {$date}-SAL1";
            
            return false;
        }
        
        return parent::isValid($value, $quantity, $msg);
    }
    
    
    /**
     * Какви са свойствата на партидата
     *
     * @param string $value - номер на партидара
     *
     * @return array - свойства на партидата
     *               o name    - заглавие
     *               o classId - клас
     *               o value   - стойност
     */
    public function getFeatures($value)
    {
        list($date, $string) = array_pad(explode('-', $value), 2, null);
        
        $res = array();
        $res[] = (object) array('name' => 'Документ', 'classId' => batch_definitions_Varchar::getClassId(), 'value' => $string);
        $res[] = (object) array('name' => 'Дата', 'classId' => batch_definitions_ExpirationDate::getClassId(), 'value' => $date);
        
        return $res;
    }
    
    
    /**
     * Подрежда подадените партиди
     *
     * @param array         $batches - наличните партиди
     *                               ['batch_name'] => ['quantity']
     * @param datetime|NULL $date
     *                               return void
     */
    public function orderBatchesInStore(&$batches, $storeId, $date = null)
    {
        ksort($batches);
    }
    
    
    /**
     * Може ли потребителя да сменя уникалноста на партида/артикул
     *
     * @return bool
     */
    public function canChangeBatchUniquePerProduct()
    {
        return false;
    }
}
