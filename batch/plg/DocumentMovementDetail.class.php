<?php


/**
 * Клас 'batch_plg_DocumentMovementDetail' - За генериране на партидни движения от документите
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
 */
class batch_plg_DocumentMovementDetail extends core_Plugin
{
    /**
     * След дефиниране на полетата на модела
     *
     * @param core_Mvc $mvc
     */
    public static function on_AfterDescription(core_Mvc $mvc)
    {
        setPartIfNot($mvc, 'productFieldName', 'productId');
        setPartIfNot($mvc, 'storeFieldName', 'storeId');
        setPartIfNot($mvc, 'batchMovementDocument', 'out');
        setPartIfNot($mvc, 'canReceiveNewBatch', true);
        setPartIfNot($mvc, 'canSplitbatches', 'no_one');

        $mvc->declareInterface('batch_MovementSourceIntf');
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $rec = &$form->rec;

        // Ако за реда вече има разписани партиди, складът не бива да се сменя -
        // иначе партидите остават разписани към склад, различен от този на реда
        if (isset($rec->id) && isset($form->fields[$mvc->storeFieldName]) && batch_BatchesInDocuments::fetch("#detailClassId = {$mvc->getClassId()} AND #detailRecId = {$rec->id} AND #batch IS NOT NULL AND #batch != ''")) {
            $form->setField($mvc->storeFieldName, array('hint' => 'Склада не може да се смени, защото има разпределени партиди от него'));
            $form->setReadOnly($mvc->storeFieldName);
        }

        $storeId = ($mvc instanceof core_Detail) ? ($mvc->Master->fetchField($rec->{$mvc->masterKey}, $mvc->Master->storeFieldName)) : $rec->{$mvc->storeFieldName};
        if (!$storeId) {

            return;
        }

        if ($mvc->getBatchMovementDocument($rec) == 'out') {
            
            return;
        }
        if (isset($rec->id) && ($data->action ?? null) != 'clone') {

            return;
        }
        $form->FNC('batch', 'text', 'caption=Партида,after=productId,input=none');

        // Задаване на типа на партидата на полето
        if (isset($rec->{$mvc->productFieldName})) {
            $BatchClass = batch_Defs::getBatchDef($rec->{$mvc->productFieldName});
            if ($BatchClass) {
                $valiorFld = isset($mvc->Master) ? $mvc->Master->valiorFld : $mvc->valiorFld;
                if ($BatchClass->isDocumentDateDependent() && isset($valiorFld)) {
                    if($form->getField($valiorFld, false)){
                        $form->setField($valiorFld, 'removeAndRefreshForm=batch');
                        $requestValior = Request::get($valiorFld, 'date');
                        if (isset($requestValior)) {
                            $rec->{$valiorFld} = $requestValior;
                        }
                    }
                }

                $folderId = ($mvc instanceof core_Detail) ? $mvc->Master->fetchField($rec->{$mvc->masterKey}, 'folderId') : $rec->folderId;
                $form->setField('batch', 'input');
                $form->setFieldType('batch', $BatchClass->getBatchClassType($mvc, $rec));

                // Ако има само позволени опции само тях
                $allowedOptions = $mvc->getAllowedInBatches($rec);
                if(is_array($allowedOptions)){
                    if(countR($allowedOptions) == 1){
                        $form->setOptions('batch', $allowedOptions);
                        $form->setDefault('batch', key($allowedOptions));
                    } else {
                        $form->setOptions('batch', array('' => '') + $allowedOptions);
                    }
                }

                if (isset($BatchClass->fieldPlaceholder)) {
                    $form->setField('batch', "placeholder={$BatchClass->fieldPlaceholder}");
                }
                
                // Ако има налични партиди в склада да се показват като предложения
                $exBatches = batch_Items::getBatchQuantitiesInStore($rec->{$mvc->productFieldName}, $storeId, null, null, array(), $BatchClass->suggestOnlyActiveBatches);

                $canReceiveNewBatch = $mvc->canReceiveNewBatch($rec);
                if (countR($exBatches)) {
                    $suggestions = array();
                    foreach ($exBatches as $b => $q) {
                        $verbal = strip_tags($BatchClass->toVerbal($b));
                        $suggestions[$verbal] = $verbal;
                    }


                    if($canReceiveNewBatch === false){
                        $form->setOptions('batch', $suggestions);
                    } else {
                        $form->setSuggestions('batch', array('' => '') + $suggestions);
                    }
                } elseif($canReceiveNewBatch === false){
                    $form->setReadOnly('batch');
                }
                
                $fieldCaption = $BatchClass->getFieldCaption();
                if (!empty($fieldCaption)) {
                    $form->setField('batch', "caption={$fieldCaption}");
                }
                
                if (isset($rec->id)) {
                    $bQuery = batch_BatchesInDocuments::getQuery();
                    $bQuery->where("#detailClassId = {$mvc->getClassId()} AND #detailRecId = {$rec->id}", 'batch');
                    $batches = arr::extractValuesFromArray($bQuery->fetchAll(), 'batch');
                    if(countR($batches) == 1){
                        $form->setDefault('batch', key($batches));
                    }
                }
            }
        }
    }


    /**
     * Метод по подразбиране за позволени партиди за заприхождаване
     */
    public static function on_AfterGetAllowedInBatches($mvc, &$res, $rec)
    {

    }


    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     *
     * @param core_Mvc  $mvc
     * @param core_Form $form
     */
    public static function on_AfterInputEditForm($mvc, &$form)
    {
        $rec = &$form->rec;
        $storeId = ($mvc instanceof core_Detail) ? ($mvc->Master->fetchField($rec->{$mvc->masterKey}, $mvc->Master->storeFieldName)) : $rec->{$mvc->storeFieldName};
        if (haveRole('partner')) {
            
            return;
        }
        
        if ($mvc->getBatchMovementDocument($rec) == 'out') {
            $rec->isEdited = true;
            
            return;
        }

        if (isset($rec->id) && !($form->_cloneForm ?? false)) {
            
            return;
        }
        
        if (!$storeId) {
            
            return;
        }
        
        if (isset($rec->{$mvc->productFieldName})) {
            $BatchClass = batch_Defs::getBatchDef($rec->{$mvc->productFieldName});
            if ($BatchClass) {
                $form->setField('batch', 'input,class=w50');
                if (!empty($rec->batch)) {
                    $rec->batch = $BatchClass->denormalize($rec->batch);
                }
            } else {
                $form->setField('batch', 'input=none');
                unset($rec->batch);
            }
            
            if ($form->isSubmitted()) {
                $rec->isEdited = true;
                if (is_object($BatchClass)) {
                    if (!empty($rec->batch)) {
                        $productInfo = cat_Products::getProductInfo($rec->{$mvc->productFieldName});
                        $quantityInPack = !empty($productInfo->packagings[$rec->packagingId]) ? $productInfo->packagings[$rec->packagingId]->quantity : 1;
                        $quantity = !empty($rec->packQuantity) ? $rec->packQuantity * $quantityInPack : $quantityInPack;

                        $msg = null;
                        if (!$BatchClass->isValid($rec->batch, $quantity, $msg)) {
                            $form->setError('batch', $msg);
                        }
                    }
                }
            }
        }
    }
    
    
    /**
     * Преразпределяне на партидите
     */
    public static function autoAllocate($mvc, $rec)
    {
        // След създаване се прави опит за разпределяне на количествата според наличните партиди
        $BatchClass = batch_Defs::getBatchDef($rec->{$mvc->productFieldName});
        if (is_object($BatchClass)) {
            if (!$BatchClass->canAutoAllocate()) {

                return;
            }
            
            $info = $mvc->getRowInfo($rec);

            if (isset($info->operation['out'])) {
                Mode::push('autoAllocateIn', array('detailRecId' => $mvc->getClassId(), 'detailClassId' => $rec->id));
                $batches = $BatchClass->allocateQuantityToBatches($info->quantity, $info->operation['out'], $mvc, $rec->id, $info->date);
                Mode::pop('autoAllocateIn');
                batch_BatchesInDocuments::saveBatches($mvc, $rec->id, $batches);
            }
        }
    }
    
    
    /**
     * Изпълнява се след създаване на нов запис
     */
    public static function on_AfterCreate($mvc, $rec)
    {
        if ($mvc->getBatchMovementDocument($rec) == 'out') {
            if (($rec->_clonedWithBatches ?? null) !== true) {
                self::autoAllocate($mvc, $rec);
            }
        } else {

            // Ако се създава нова партида, прави се опит за автоматичното и създаване
            self::generateAutoInBatch($mvc, $rec);
        }
    }


    /**
     * Прави опит да генерира автоматична партида за входящ ред и я записва в $rec->batch.
     * Използва се при създаване, както и еднократно при редакция - когато редът е
     * получил склад, но още няма разписана партида. Без склад партида не се генерира.
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return void
     */
    private static function generateAutoInBatch($mvc, $rec)
    {
        if (!empty($rec->batch) || !$mvc->canReceiveNewBatch($rec)) {

            return;
        }

        // Ако има позволени опции не се генерира автоматично партида
        if (is_array($mvc->getAllowedInBatches($rec))) {

            return;
        }

        $BatchClass = batch_Defs::getBatchDef($rec->{$mvc->productFieldName});
        if (!is_object($BatchClass)) {

            return;
        }

        // Без склад не се генерира партида (складът може да е на реда или на мастъра)
        $info = $mvc->getRowInfo($rec);
        $hasStore = false;
        foreach ((array) ($info->operation ?? array()) as $storeId) {
            if (!empty($storeId)) {
                $hasStore = true;
                break;
            }
        }

        if (!$hasStore) {

            return;
        }

        if ($mvc instanceof core_Master) {
            $rec->batch = $BatchClass->getAutoValue($mvc, $rec->id, $rec->{$mvc->storeFieldName}, $rec->{$mvc->valiorFld});
        } else {
            $masterRec = $mvc->Master->fetch($rec->{$mvc->masterKey}, "{$mvc->Master->storeFieldName},{$mvc->Master->valiorFld}");
            $rec->batch = $BatchClass->getAutoValue($mvc->Master, $rec->{$mvc->masterKey}, $masterRec->{$mvc->Master->storeFieldName}, $masterRec->{$mvc->Master->valiorFld});
        }
    }

    
    /**
     * Преди запис на документ
     */
    public static function on_BeforeSave(core_Manager $mvc, $res, $rec)
    {
        // Нормализираме полето за партидата
        if (!empty($rec->batch)) {
            $BatchClass = batch_Defs::getBatchDef($rec->{$mvc->productFieldName});
            if (is_object($BatchClass)) {
                $rec->batch = $BatchClass->normalize($rec->batch);
            }
        } else {
            $rec->batch = null;
        }

        // Ако записа е редактиран и к-то е променено
        if (($rec->isEdited ?? null) === true && isset($rec->id)) {
            $quantity = $rec->quantity ?? null;
            if (!isset($quantity) && isset($rec->packQuantity, $rec->quantityInPack)) {
                $quantity = $rec->packQuantity * $rec->quantityInPack;
            }

            if (isset($quantity) && $quantity != $mvc->fetchField($rec->id, 'quantity')) {
                if($BatchClass = batch_Defs::getBatchDef($rec->{$mvc->productFieldName})){
                    if ($BatchClass->canAutoAllocate()) {
                        $rec->autoAllocate = true;
                    }
                }
            }
        }

        // При редакция на входящ ред запомня се новото к-во, ако е променено
        if (isset($rec->id) && $mvc->getBatchMovementDocument($rec) != 'out') {
            $newQuantity = $rec->quantity ?? null;
            if (!isset($newQuantity) && isset($rec->packQuantity, $rec->quantityInPack)) {
                $newQuantity = $rec->packQuantity * $rec->quantityInPack;
            }

            if (isset($newQuantity) && $newQuantity != $mvc->fetchField($rec->id, 'quantity')) {
                $rec->_updateSingleInBatch = $newQuantity;
            }
        }

        // Отбелязваме прехода "без склад" -> "със склад" на реда (само за документи със
        // склад на реда), за да се генерира автоматична партида само при ПЪРВО задаване
        // на склад, а не при смяна на вече наличен склад (напр. след ръчно занулена партида).
        $rec->_storeJustAdded = false;
        if (isset($rec->id)
                && isset($mvc->fields[$mvc->storeFieldName])
                && $mvc->getBatchMovementDocument($rec) != 'out') {
            $newStoreId = $rec->{$mvc->storeFieldName} ?? null;
            if (!empty($newStoreId) && empty($mvc->fetchField($rec->id, $mvc->storeFieldName))) {
                $rec->_storeJustAdded = true;
            }
        }
    }
    
    
    /**
     * Изчиства кеша на обновения ред преди разпределянето на партидите в AfterSave.
     */
    public static function on_AfterUpdate(core_Mvc $mvc, $rec)
    {
        if (isset($rec->id)) {
            unset($mvc->rowInfo[$rec->id]);
        }
    }


    /**
     * Извиква се след успешен запис в модела
     *
     * @param core_Mvc $mvc
     * @param int      $id  първичния ключ на направения запис
     * @param stdClass $rec всички полета, които току-що са били записани
     */
    public static function on_AfterSave(core_Mvc $mvc, &$id, $rec)
    {
        if ($mvc->getBatchMovementDocument($rec) == 'out') {
            if(($rec->_forceBatch ?? false) !== true){
                if (($rec->autoAllocate ?? null) === true) {
                    batch_BatchesInDocuments::delete("#detailClassId = {$mvc->getClassId()} AND #detailRecId = {$rec->id}");
                    self::autoAllocate($mvc, $rec);
                    core_Statuses::newStatus('Преразпределени партиди, поради променено количество');
                }

                return;
            }
        }
        
        // Входящ ред: при ПЪРВО задаване на склад (преход "без склад" -> "със склад")
        // еднократно се генерира и разписва автоматичната партида (както при създаване).
        // Не се генерира при смяна на вече наличен склад, за да не се възстановява ръчно
        // занулена партида. (Не зависи от isEdited - той не се вдига за входящи редове при редакция.)
        if (($rec->_storeJustAdded ?? false)
                && empty($rec->batch)
                && !batch_BatchesInDocuments::fetch("#detailClassId = {$mvc->getClassId()} AND #detailRecId = {$rec->id}")) {
            self::generateAutoInBatch($mvc, $rec);
            if (!empty($rec->batch)) {
                if (!isset($rec->quantity)) {
                    $rec->quantity = ($rec->packQuantity ?? 0) * ($rec->quantityInPack ?? 0);
                }

                batch_BatchesInDocuments::saveBatches($mvc, $rec->id, array($rec->batch => $rec->quantity), true);
            }
        }

        if (($rec->isEdited ?? null) === true) {
            if (empty($rec->batch)) {
                batch_BatchesInDocuments::delete("#detailClassId = {$mvc->getClassId()} AND #detailRecId = {$rec->id}");
            } else {
                if (!isset($rec->quantity)) {
                    $rec->quantity = ($rec->packQuantity ?? 0) * ($rec->quantityInPack ?? 0);
                }

                batch_BatchesInDocuments::saveBatches($mvc, $rec->id, array($rec->batch => $rec->quantity), true);
            }
        }

        // Ако к-то на входящия ред е променено, обновява се и разписаната партида
        if (isset($rec->_updateSingleInBatch)) {
            static::updateSingleInBatch($mvc, $rec);
        }
    }


    /**
     * Обновява к-то на единствената разписана партида на входящ ред
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return void
     */
    private static function updateSingleInBatch($mvc, $rec)
    {
        $query = batch_BatchesInDocuments::getQuery();
        $query->where("#detailClassId = {$mvc->getClassId()} AND #detailRecId = {$rec->id}");
        $bRecs = $query->fetchAll();

        // При повече от една разписана партида, преразпределянето остава ръчно
        if (countR($bRecs) != 1) {

            return;
        }

        $bRec = reset($bRecs);
        $bRec->quantity = $rec->_updateSingleInBatch;
        if (isset($rec->quantityInPack)) {
            $bRec->quantityInPack = $rec->quantityInPack;
        }
        if (isset($rec->packagingId)) {
            $bRec->packagingId = $rec->packagingId;
        }

        batch_BatchesInDocuments::save($bRec, 'quantity,quantityInPack,packagingId');
        core_Statuses::newStatus('Обновено количество на партидата, поради променено количество');
    }
    
    
    /**
     * Преди подготовка на полетата за показване в списъчния изглед
     */
    public static function on_AfterPrepareListRows($mvc, $data)
    {
        // Само за детайли
        if ($mvc instanceof core_Master) {
            
            return;
        }
        
        if (!countR($data->rows) || haveRole('partner')) {
            
            return;
        }
        
        foreach ($data->rows as $id => &$row) {
            $rec = &$data->recs[$id];
            
            $storeId = (isset($rec->{$mvc->storeFieldName})) ? $rec->{$mvc->storeFieldName} : (($mvc->Master->storeFieldName && $data->masterData->rec->{$mvc->Master->storeFieldName}) ? $data->masterData->rec->{$mvc->Master->storeFieldName} : null);
            
            if (batch_BatchesInDocuments::haveRightFor('modify', (object) array('detailClassId' => $mvc->getClassId(), 'detailRecId' => $rec->id, 'storeId' => $storeId))) {
                core_RowToolbar::createIfNotExists($row->_rowTools);
                core_Request::setProtected('detailClassId,detailRecId,storeId');
                $url = array('batch_BatchesInDocuments', 'modify', 'detailClassId' => $mvc->getClassId(), 'detailRecId' => $rec->id, 'storeId' => $storeId, 'ret_url' => true);
                $row->_rowTools->addLink('Партиди', $url, array('ef_icon' => 'img/16/wooden-box.png', 'title' => 'Избор на партиди'));
                core_Request::removeProtected('detailClassId,detailRecId,storeId');
            }

            if (batch_BatchesInDocuments::haveRightFor('splitbatches', (object) array('detailClassId' => $mvc->getClassId(), 'detailRecId' => $rec->id, 'storeId' => $storeId))) {
                core_RowToolbar::createIfNotExists($row->_rowTools);
                core_Request::setProtected('detailClassId,detailRecId,storeId');
                $url = array('batch_BatchesInDocuments', 'splitbatches', 'detailClassId' => $mvc->getClassId(), 'detailRecId' => $rec->id, 'storeId' => $storeId, 'ret_url' => true);
                $row->_rowTools->addLink('Партиди|*->|Ред|*', $url, array('ef_icon' => 'img/16/wooden-box.png', 'title' => 'Избор на партиди'));
                core_Request::removeProtected('detailClassId,detailRecId,storeId');
            }
        }
    }
    
    
    /**
     * Преди рендиране на таблицата
     */
    public static function on_BeforeRenderListTable($mvc, &$res, &$data)
    {
        if ($mvc instanceof core_Master) return;

        if (!countR($data->rows) || haveRole('partner')) return;
        
        $rows = &$data->rows;
        foreach ($rows as $id => &$row) {
            $rec = &$data->recs[$id];
            if(!isset($rec)) continue;

            $recInfo = $mvc->getRowInfo($rec);
            $storeId = $recInfo->operation[key($recInfo->operation)];
            if (!$storeId) continue;

            if (!batch_Defs::getBatchDef($rec->{$mvc->productFieldName})) continue;
            
            $row->{$mvc->productFieldName} = new core_ET($row->{$mvc->productFieldName});
            $row->{$mvc->productFieldName}->append(batch_BatchesInDocuments::renderBatches($mvc, $rec->id, $storeId));
        }
    }
    
    
    /**
     * Метод по реализация на определянето на движението генерирано от реда
     *
     * @param core_Mvc $mvc
     * @param string   $res
     * @param stdClass $rec
     *
     * @return void
     */
    public static function on_AfterGetBatchMovementDocument($mvc, &$res, $rec)
    {
        if (!$res) {
            $res = $mvc->batchMovementDocument;
        }
    }
    
    
    /**
     * Метод по пдоразбиране на getRowInfo за извличане на информацията от реда
     */
    public static function on_AfterGetRowInfo($mvc, &$res, $rec)
    {
        if (isset($res)) return;

        $rec = $mvc->fetchRec($rec);

        if (isset($mvc->rowInfo[$rec->id])) {
            $res = $mvc->rowInfo[$rec->id];
            
            return;
        }
        
        $operation = ($mvc->getBatchMovementDocument($rec) == 'out') ? 'out' : 'in';
        if ($mvc instanceof core_Detail) {
            $Master = $mvc->getMasterMvc($rec);
            $masterRec = $Master->fetch($rec->{$mvc->masterKey}, "{$Master->storeFieldName},containerId,{$Master->valiorFld},state");
        } else {
            $masterRec = $rec;
            $Master = $mvc;
        }
        
        $quantityInPack = $rec->quantityInPack ?? 1;
        $quantity = $rec->quantity ?? (($rec->packQuantity ?? 0) * $quantityInPack);

        $res = (object) array('productId' => $rec->{$mvc->productFieldName},
            'packagingId' => $rec->packagingId ?? null,
            'quantity' => $quantity,
            'quantityInPack' => $quantityInPack,
            'containerId' => $masterRec->containerId,
            'date' => $masterRec->{$Master->valiorFld},
            'state' => $masterRec->state,
            'operation' => array($operation => $masterRec->{$Master->storeFieldName}),
        );
        
        $mvc->rowInfo[$rec->id] = $res;
        $res = $mvc->rowInfo[$rec->id];
    }
    
    
    /**
     * Кои роли могат да променят групово партидите на изходящите документи
     */
    public static function on_AfterGetRolesToModifyBatches($mvc, &$res, $rec)
    {
        $rec = $mvc->fetchRec($rec);
        if (!$rec || !batch_Defs::getBatchDef($rec->{$mvc->productFieldName})) {
            $res = 'no_one';
        } else {
            // Ако има склад и документа е входящ, не може
            $info = $mvc->getRowInfo($rec);

            $storeId = (isset($rec->{$mvc->storeFieldName})) ? $rec->{$mvc->storeFieldName} : (isset($mvc->Master) ? $mvc->Master->fetchField($rec->{$mvc->masterKey}, $mvc->Master->storeFieldName) : null);

            if (!$storeId || !is_array($info->operation) || !countR($info->operation)) {
                $res = 'no_one';
            } else {
                $res = $mvc->getRequiredRoles('edit', $rec);
            }
        }
    }
    
    
    /**
     * Филтриране по подразбиране на наличните партиди
     */
    public static function on_AfterFilterBatches($mvc, &$res, $rec, &$batches)
    {
    }
    
    
    /**
     * След изтриване на запис
     */
    protected static function on_AfterDelete($mvc, &$numDelRows, $query, $cond)
    {
        foreach ($query->getDeletedRecs() as $id => $rec) {
            batch_BatchesInDocuments::delete("#detailClassId = {$mvc->getClassId()} AND #detailRecId = {$id}");
        }
    }
    
    
    /**
     * След подготовка на сингъла
     */
    public static function on_AfterPrepareSingle($mvc, &$res, $data)
    {
        // Ако документа има сингъл добавя му се информацията за партидата
        $row = &$data->row;
        $rec = &$data->rec;

        if (!core_Mode::isReadOnly()) {
            core_RowToolbar::createIfNotExists($row->batchBtn);
            if (batch_BatchesInDocuments::haveRightFor('modify', (object) array('detailClassId' => $mvc->getClassId(), 'detailRecId' => $rec->id, 'storeId' => $rec->{$mvc->storeFieldName}))) {
                core_Request::setProtected('detailClassId,detailRecId,storeId');
                $url = array('batch_BatchesInDocuments', 'modify', 'detailClassId' => $mvc->getClassId(), 'detailRecId' => $rec->id, 'storeId' => $rec->{$mvc->storeFieldName}, 'ret_url' => true);
                $row->batchBtn->addLink('Партиди', $url, array('ef_icon' => 'img/16/wooden-box.png', 'title' => "Промяна на партидите"));
            }

            $row->addBatchBtn = $row->batchBtn->renderHtml();
        }

        if (!batch_Defs::getBatchDef($rec->{$mvc->productFieldName})) return;
        
        if($mvc->batchPlaceholderField){
            $row->{$mvc->batchPlaceholderField} = batch_BatchesInDocuments::renderBatches($mvc, $rec->id, $rec->{$mvc->storeFieldName});
        } else {
            $row->{$mvc->productFieldName} = new core_ET($row->{$mvc->productFieldName});
            $row->{$mvc->productFieldName}->append(batch_BatchesInDocuments::renderBatches($mvc, $rec->id, $rec->{$mvc->storeFieldName}));
        }
    }


    /**
     * Може ли да се създават нови партиди при засклаждане с този документ
     */
    public static function on_AfterCanReceiveNewBatch($mvc, &$res, $rec)
    {
        if(!isset($res)){
            $res = $mvc->canReceiveNewBatch;
        }
    }
}
