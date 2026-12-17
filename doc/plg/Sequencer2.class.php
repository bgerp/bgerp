<?php


/**
 * Плъгин за генериране на номера на документите според зададен диапазон
 * @see cond_Ranges
 * 
 * @category  bgerp
 * @package   doc
 * 
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.11
 */
class doc_plg_Sequencer2 extends core_Plugin
{
    

    /**
     * След инициализирането на модела
     *
     * @param core_Mvc $mvc
     * @param core_Mvc $data
     */
    public static function on_AfterDescription(core_Mvc $mvc)
    {
        setPartIfNot($mvc, 'rangeNumFld', 'numberRange');
        setPartIfNot($mvc, 'numberFld', 'number');
        setPartIfNot($mvc, 'addNumberOnActivation', false);
        
        if (!isset($mvc->fields[$mvc->rangeNumFld])) {
            $mvc->FLD($mvc->rangeNumFld, "key(mvc=cond_Ranges,select=id)", 'caption=Диапазон,input=hidden');
        }
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = $data->form;
        $options = cond_Ranges::getAvailableRanges($mvc);
        $mvc->invoke('afterGetAvailableRanges', array(&$options, $data));

        if(countR($options)){
            $form->setField($mvc->rangeNumFld, 'input');
            $form->setOptions($mvc->rangeNumFld, $options);
        }
        
        $form->setDefault($mvc->rangeNumFld, cond_Ranges::getDefaultRangeId($mvc));
    }
    
    
    /**
     * Преди запис в модела
     */
    public static function on_BeforeSave($mvc, $id, $rec)
    {
        $rec = $mvc->fetchRec($rec);
        
        if($mvc->addNumberOnActivation === true){
            
            if (($rec->state ?? null) == 'active') {
                if (empty($rec->{$mvc->numberFld})) {
                    // Вече активиран документ не се номерира, а контировката му не се връща - тя е отпреди
                    if(isset($rec->id)){
                        $exRec = $mvc->fetch("#id = {$rec->id}", 'state', false);
                        if(($exRec->state ?? null) == 'active'){
                            $mvc->logErr('Документа е вече активиран', $rec->id);

                            // При реконтиране записът е същият, иначе повторното активиране се прекъсва
                            if(Mode::is('recontoTransaction')){

                                return;
                            }
                            expect(false, 'Документа е вече активиран');
                        }
                    }

                    try{
                        $rec->{$mvc->numberFld} = cond_Ranges::getNextNumber($rec->{$mvc->rangeNumFld}, $mvc, $mvc->numberFld);
                        $rec->_isNumberGenerated = true;
                    } catch(core_exception_Expect $e){
                        core_Statuses::newStatus('Изберете друг диапазон, този е запълнен', 'error');

                        // Върнат Redirect не спира записа - хвърля се, за да се върне контирането
                        $rec->_numberNotGenerated = true;
                        throw $e;
                    }
                }
            }
        }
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
        
        // Добавяне на кода към ключовите думи
        if(!empty($rec->{$mvc->numberFld})){
            $res .= ' ' . plg_Search::normalizeText($rec->{$mvc->numberFld});
            
            // Ако вербалния код е различен от този в базата добавя се и вербалния
            $numberVerbal = $mvc->getVerbal($rec, $mvc->numberFld);
            $numberVerbal = plg_Search::normalizeText($numberVerbal);
            if(strpos($res, ' ' . $numberVerbal) === false){
                $res .= ' ' . $numberVerbal;
            }
        }
    }
    
    
    /**
     * Извиква се след успешен запис в модела
     *
     * @param core_Mvc     $mvc     Мениджър, в който възниква събитието
     * @param int          $id      Първичния ключ на направения запис
     * @param stdClass     $rec     Всички полета, които току-що са били записани
     * @param string|array $fields  Имена на полетата, които sa записани
     * @param string       $mode    Режим на записа: replace, ignore
     */
    public static function on_AfterSave(core_Mvc $mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        if(($rec->_isNumberGenerated ?? false) === true){
            if(($rec->_rollback ?? false) !== true){
                
                // Маркиране на диапазона, като използван
                cond_Ranges::updateRange($rec->{$mvc->rangeNumFld});
            
                // Обновяване на ключовите думи, да се добави номера към тях
                if($mvc->hasPlugin('plg_Search')){
                    plg_Search::forceUpdateKeywords($mvc, $rec);
                }
            }
        }
    }
}