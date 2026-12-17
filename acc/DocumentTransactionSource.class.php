<?php


/**
 * Помощен клас-баща за източник на транзакция на контировката на документ
 *
 * @category  bgerp
 * @package   acc
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @see acc_DocumentTransactionSource
 *
 */
abstract class acc_DocumentTransactionSource
{
    /**
     *
     * @var core_Mvc
     */
    public $class;
    
    
    /**
     * В какво състояние да е документа след финализирането на транзакцията
     *
     * @var string
     */
    protected $finalizedState = 'active';
    
    
    /**
     * Финализиране на транзакцията
     */
    public function finalizeTransaction($id)
    {
        // Извличаме записа
        $rec = $this->class->fetchRec($id);
        
        // Промяна на състоянието на документа
        $rec->brState = $rec->state;
        $rec->state = $this->finalizedState;
        
        try{
            // Запазване на промененото състояние
            if ($id = $this->class->save($rec)) {
                
                // Ако записа е успешен, нотифицираме документа, че е бил активиран
                $this->class->invoke('AfterActivation', array($rec));
            }
        } catch(core_exception_Expect $e){
            // Освен грешките в базата се връща и контирането без генериран номер (doc_plg_Sequencer2)
            if (!($e instanceof core_exception_Db) && empty($rec->_numberNotGenerated)) {
                throw $e;
            }

            reportException($e);
            $this->class->logErr('Грешка при финализиране на транзакция', $rec->id);
            $rec->_rollback = true;
            $this->class->rollbackConto($rec);
            if(haveRole('debug')){
                core_Statuses::newStatus('Грешка при финализиране на транзакция', 'error');
            }
        }
        
        return $id;
    }
}
