<?php


/**
 * Движения в палетния склад
 *
 *
 * @category  bgerp
 * @package   rack
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2023 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class rack_Movements extends rack_MovementAbstract
{
    /**
     * Заглавие
     */
    public $title = 'Движения на палети в склад';
    
    
    /**
     * Единично заглавие
     */
    public $singleTitle = 'Движение на палет в склад';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_RowTools2, plg_Created, rack_Wrapper, plg_SaveAndNew, plg_State, plg_Sorting,plg_SelectPeriod,plg_Search,plg_AlignDecimals2,plg_Modified';
    
    
    /**
     * Кой има право да променя?
     */
    public $canEdit = 'ceo,rack';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'ceo,rack';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo,rackSee';
    
    
    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'ceo,rack';
    
    
    /**
     * Кой може да приключи движение
     */
    public $canDone = 'ceo,rack';
    
    
    /**
     * Кой може да заяви движение
     */
    public $canToggle = 'ceo,rack';


    /**
     * Кой може да възстановява липсващи движения от историята?
     */
    public $canRestoremissing = 'ceo,rackMaster';


    /**
     * Полета за листовия изглед
     */
    public $listFields = 'productId,movement=Движение,leftColBtns=Зап.,rightColBtns=Д-ие,workerId=Изп.,documents=Документ,createdOn=Създаване->На,createdBy=Създаване->От,modifiedOn,modifiedBy';


    /**
     * Кой има право да променя системните данни?
     */
    public $canEditsysdata = 'ceo,rack';
    
    
    /**
     * Кой има право да изтрива системните данни?
     */
    public $canDeletesysdata = 'ceo,rack';


    /**
     * Кои полета ще извличаме, преди изтриване на заявката
     */
    public $fetchFieldsBeforeDelete = 'id,zoneList';


    /**
     * Кеш на продуктовите опаковки
     */
    public $packCache = array();


    /**
     * Кеш за броя липсващи архивни движения по контейнер
     */
    protected static $missingArchiveCnt = array();


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        parent::setFields($this);
        
        $this->setDbIndex('storeId,state');        // филтрите по склад/статус
        $this->setDbIndex('storeId,modifiedOn');   // за getContentHash (ORDER BY modifiedOn DESC LIMIT 1)
        $this->setDbIndex('storeId,createdBy');    // за почистване на pending от system
        $this->setDbIndex('storeId,modifiedBy');   // за префетча на user-modified
        $this->setDbIndex('productId,packagingId,batch'); // за филтри по продукт/опаковка/партида
        $this->setDbIndex('storeId,state,productId');
    }
    
    /**
     * URL за редактиране на движение
     *
     * Използва се от plg_RowTools2 за бутона "Редактиране".
     * Допълваме стандартния URL с currentZoneId, ако е наличен.
     *
     * @param int|stdClass $rec
     * @return array|null
     */
    public function getEditUrl($rec)
    {
        // Първо оставяме базовата логика (права, състояния и т.н.)
        // от родителския клас / core_Master.
        $url = parent::getEditUrl($rec);

        // Ако родителят върне NULL или празно -> няма права / не е позволено
        if (empty($url)) {
            return $url;
        }

        // Ако имаме _currentZoneId в записа (когато сме в контекста на зона),
        // добавяме го като параметър към URL-то.
        if (is_object($rec) && !empty($rec->_currentZoneId)) {
            $url['currentZoneId'] = $rec->_currentZoneId;
        }

        return $url;
    }
    
    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     *
     * @param core_Mvc  $mvc
     * @param core_Form $form
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        $rec = &$form->rec;
        
        if ($form->isSubmitted()) {
            if(isset($rec->palletId)){
                $rec->position = rack_Pallets::fetchField($rec->palletId, 'position');
            } else {
                $rec->position = rack_PositionType::FLOOR;
                $rec->palletId = null;
            }
            
            $quantityInZones = 0;
            static::getZoneArr($rec, $quantityInZones);
            if (empty($rec->packQuantity) && empty($rec->defaultPackQuantity) && $quantityInZones >= 0) {
                $form->setError('packQuantity', 'Въведете количество');
            }
            
            if (!empty($rec->packQuantity)) {
                $warning = null;
                if (!deals_Helper::checkQuantity($rec->packagingId ?? null, $rec->packQuantity, $warning, 'uom')) {
                    $form->setWarning('packQuantity', $warning);
                }
            }
            
            if (!$form->gotErrors()) {
                if (empty($rec->positionTo)) {
                    $rec->positionTo = $rec->position;
                }
                
                // Симулиране дали транзакцията е валидна
                $clone = clone $rec;
                $clone->packQuantity = isset($rec->packQuantity) ? $rec->packQuantity : ($rec->defaultPackQuantity ?? null);
                
                $clone->quantity = $clone->quantityInPack * $clone->packQuantity;
                $transaction = $mvc->getTransaction($clone);
                $transaction = $mvc->validateTransaction($transaction);
               
                if($rec->state == 'pending' && $rec->fromIncomingDocument == 'yes'){
                  
                    // Полетата може да са както масив, така и стринг с изброени полета
                    $errorFields = arr::make($transaction->errorFields);
                    $warningFields = arr::make($transaction->warningFields);
                    $transaction->warningFields = implode(',', array_merge($errorFields, $warningFields));
                    if (!empty($transaction->errors)) {
                        $transaction->warnings[] = $transaction->errors;
                    }
                    
                    unset($transaction->errors);
                    unset($transaction->errorFields);
                }
       
                if (!empty($transaction->errors)) {
                    $form->setError($transaction->errorFields, $transaction->errors);
                }
                
                if (!empty($transaction->warnings)) {
                    $form->setWarning($transaction->warningFields, implode(',', $transaction->warnings));
                }

                if (!$form->gotErrors()) {
                    $rec->packQuantity = isset($rec->packQuantity) ? $rec->packQuantity : ($rec->defaultPackQuantity ?? null);
                    $rec->quantity = $rec->quantityInPack * $rec->packQuantity;
                    $rec->_isEdited = true;

                    if ($rec->state == 'closed') {
                        $rec->_isCreatedClosed = true;
                    }
                    
                    if(!empty($rec->containerId)){
                        $rec->documents = keylist::addKey($rec->documents ?? null, $rec->containerId);
                    }

                    $counterKey = "saveAndNewPalletMovement_" . core_Users::getCurrent() . "_{$rec->productId}";
                    Mode::setPermanent($counterKey, null);

                    if($form->cmd == 'save_n_new'){
                        if(isset($form->rec->liveCounter)){
                            $form->rec->liveCounter -= $rec->quantity;
                            $counterKey = "saveAndNewPalletMovement_" . core_Users::getCurrent() . "_{$rec->productId}";
                            Mode::setPermanent($counterKey, $form->rec->liveCounter);
                        }
                    }
                }
            }
        }
    }


    /**
     * Връща кешираните продуктови опаковки към момента на викане
     *
     * @param int $productId
     * @return array
     */
    public function getCurrentPackagings($productId)
    {
        if(!array_key_exists($productId, $this->packCache)){
            $measureId = cat_Products::fetchField($productId, 'measureId');
            $pcsId = cat_UoM::fetchBySysId('pcs')->id;
            $thPcsId = cat_UoM::fetchBySysId('K pcs')->id;

            $packagings = array();
            if($measureId == $pcsId || $measureId == $thPcsId){
                $pQuery = cat_products_Packagings::getQuery();
                $pQuery->EXT('type', 'cat_UoM', 'externalName=type,externalKey=packagingId');
                $pQuery->where("#productId = {$productId} AND #type = 'packaging' AND #state != 'closed'");
                $pQuery->show('quantity,packagingId');
                while($pRec = $pQuery->fetch()){
                    $packagings[] = array('id' => $pRec->id, 'packagingId' => $pRec->packagingId, 'quantity' => $pRec->quantity);
                }
            }

            $this->packCache[$productId] = $packagings;
        }

        return $this->packCache[$productId];
    }


    /**
     * Извиква се преди запис в модела
     *
     * @param core_Mvc     $mvc    Мениджър, в който възниква събитието
     * @param int          $id     Тук се връща първичния ключ на записа, след като бъде направен
     * @param stdClass     $rec    Съдържащ стойностите, които трябва да бъдат записани
     * @param string|array $fields Имена на полетата, които трябва да бъдат записани
     * @param string       $mode   Режим на записа: replace, ignore
     */
    protected static function on_BeforeSave(core_Mvc $mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        if (!empty($rec->id) && !Mode::is('rackRestoreMissing')) {
            if (!static::fetch($rec->id, 'id', false)) {
                core_Statuses::newStatus('Движението вече липсва от активния списък. Операцията е прекъсната.', 'error');
                static::logDebug("RACK SAVE STOPPED - missing active movement {$rec->id}", $rec->id);

                return false;
            }
        }

        // Кеш на засегнатите зони за бързодействие
        $zonesArr = arr::extractValuesFromArray(static::getZoneArr($rec), 'zone');
        $rec->zoneList = (countR($zonesArr)) ? keylist::fromArray($zonesArr) : null;
        
        if ($rec->state == 'active' || ($rec->_canceled ?? false) === true || ($rec->_isCreatedClosed ?? false) === true) {
            if ($rec->state == 'active' && !empty($rec->palletId) && $rec->position != rack_PositionType::FLOOR) {
                $positionInfo = rack_Pallets::getPositionQuantityInfo($rec->position, $rec->storeId, $rec->productId);
                $palletQuantity = rack_Pallets::fetchField($rec->palletId, 'quantity');
                $rec->_palletStartDiagnostic = (object) array(
                    'movementQuantity' => (float) $rec->quantity,
                    'palletId' => $rec->palletId,
                    'palletQuantity' => isset($palletQuantity) ? (float) $palletQuantity : null,
                    'positionQuantity' => (float) $positionInfo->totalQuantity,
                    'positionRows' => $positionInfo->rows,
                );
            }

            // Изпълнение на транзакцията
            $reverse = (($rec->_canceled ?? false) === true);
            $transaction = $mvc->getTransaction($rec, $reverse);
            $result = $mvc->doTransaction($transaction);
            
            // Ако има проблем при изпълнението записа се спира
            if ($result !== true) {
                core_Statuses::newStatus('Проблем при записа на движението');
                
                return false;
            }
        }
        
        if ($rec->state == 'active' || ($rec->_isCreatedClosed ?? false) === true){
            if(is_array($zonesArr)){
                $documents = array();
                foreach ($zonesArr as $zoneId){
                    $zoneContainerId = rack_Zones::fetchField($zoneId, 'containerId');
                    $documents[$zoneContainerId] = $zoneContainerId;
                }
                
                $documents = (countR($documents)) ? keylist::fromArray($documents) : null;
                $rec->documents = keylist::merge($rec->documents ?? null, $documents);
                $rec->workerId = core_Users::getCurrent();
            }
        }

        if($rec->state == 'pending' && isset($rec->workerId)){
            $rec->state = 'waiting';
            $rec->brState = 'pending';
        }

        if(empty($rec->id)){
            $rec->_isCreated = true;
        }

        $currentPacks = $mvc->getCurrentPackagings($rec->productId);
        $rec->packagings = countR($currentPacks) ? $currentPacks : null;
    }
    
    
    /**
     * Извиква се след успешен запис в модела
     */
    protected static function on_AfterSave(core_Mvc $mvc, &$id, $rec)
    {
        // Ако се създава запис в чернова със зони, в зоните се създава празен запис
        $zonesQuantityArr = static::getZoneArr($rec);
        if($rec->state == 'pending' && ($rec->_canceled ?? false) !== true){
            $batch = $rec->batch ?? null;
            if(empty($batch) && isset($rec->palletId)){
                $palletBatch = rack_Pallets::fetchField($rec->palletId, 'batch');
                if(!empty($palletBatch)){
                    $batch = $palletBatch;
                }
            }
            
            $batch = empty($batch) ? '' : $batch;
            foreach ($zonesQuantityArr as $zoneRec){

                // Ако за тази зона има заявка (documentQuantity), лепим „празния“ ред към нейната опаковка,
                // вместо към packagingId на движението (което при комбинирани може да е по-малка опаковка).
                $reqPackId = rack_ZoneDetails::getRequestedPackagingId($zoneRec->zone, $rec->productId, $batch);
                $packIdToUse = $reqPackId ? $reqPackId : $rec->packagingId;

                rack_ZoneDetails::recordMovement($zoneRec->zone, $rec->productId, $packIdToUse, 0, $batch);
            }
        }

        // Синхронизиране на записа
        if(isset($rec->id)){
            if (!static::fetch($rec->id, 'id', false)) {
                static::logDebug("RACK AFTER SAVE SKIP SYNC - missing active movement {$rec->id}", $rec->id);

                return;
            }

            foreach ($zonesQuantityArr as $zoneRec){
                core_Cache::removeByType("rack_Zones_{$zoneRec->zone}");
            }

            rack_OldMovements::sync($rec);

            // Позицията и предишното състояние се ползват само за логване
            // - може да липсват при частично създаден запис
            $position = $rec->position ?? null;
            $brState = $rec->brState ?? null;
            if($rec->_isCreated ?? null){
                rack_Logs::add($rec->storeId, $rec->productId, 'create', $position, $rec->id,"Създаване на движение #{$rec->id}");
            } elseif($rec->_isEdited ?? null){
                rack_Logs::add($rec->storeId, $rec->productId, 'edit', $position, $rec->id, "Редактиране на движение #{$rec->id}");
            }

            if($rec->state == 'waiting' && $brState == 'pending'){
                rack_Logs::add($rec->storeId, $rec->productId, 'waiting', $position, $rec->id, "Запазване на движение #{$rec->id}");
            } elseif($rec->state == 'active'){
                $message = "Започване на движение #{$rec->id}";
                if (isset($rec->_palletStartDiagnostic)) {
                    $diagnostic = $rec->_palletStartDiagnostic;
                    $positionRows = array();
                    foreach ($diagnostic->positionRows as $palletRec) {
                        $batch = !empty($palletRec->batch) ? ", партида={$palletRec->batch}" : '';
                        $positionRows[] = "#{$palletRec->id}=" . round($palletRec->quantity, 5) . $batch;
                    }
                    $positionRows = countR($positionRows) ? implode(', ', $positionRows) : 'няма';
                    $palletQuantity = isset($diagnostic->palletQuantity) ? round($diagnostic->palletQuantity, 5) : 'липсва';
                    $markerBeforeStart = isset($diagnostic->palletQuantity)
                        && abs($diagnostic->movementQuantity - $diagnostic->palletQuantity) < 0.0001;
                    $markerBeforeStart = $markerBeforeStart ? 'да' : 'не';
                    $message .= " / Диагностика преди започване: движение=" . round($diagnostic->movementQuantity, 5)
                        . "; свързан палет #{$diagnostic->palletId}={$palletQuantity}"
                        . "; общо на позицията=" . round($diagnostic->positionQuantity, 5)
                        . "; активни записи={$positionRows}"
                        . "; условие за балон={$markerBeforeStart}";
                }
                rack_Logs::add($rec->storeId, $rec->productId, 'start', $position, $rec->id, $message);
            } elseif($brState == 'active' && ($rec->state == 'pending' || $rec->state == 'waiting')){
                rack_Logs::add($rec->storeId, $rec->productId, 'return', $position, $rec->id, "Връщане на движение #{$rec->id}");
            } elseif($rec->state == 'pending' && $brState == 'waiting'){
                rack_Logs::add($rec->storeId, $rec->productId, 'reject', $position, $rec->id, "Отказване на движение #{$rec->id}");
            } elseif($rec->state == 'closed'){
                rack_Logs::add($rec->storeId, $rec->productId, 'close', $rec->positionTo ?? null, $rec->id, "Приключване на движение #{$rec->id}");
            }
        }
    }


    /**
     * Преди изтриване се обновяват свойствата на перата
     */
    protected static function on_AfterDelete($mvc, &$res, $query)
    {
        // Ако записите се изтриват по крон, няма да се трият от архива
        if(Mode::is('movementDeleteByCron')) return;
        $deletedRecs = $query->getDeletedRecs();

        $deletedIds = $zones = array();
        foreach($deletedRecs as $rec){
            $deletedIds[$rec->id] = $rec->id;
            $zones += keylist::toArray($rec->zoneList);
        }
        foreach ($zones as $zoneId) {
            core_Cache::removeByType("rack_Zones_{$zoneId}");
        }

        if(countR($deletedIds)){
            $deletedIdInline = implode(',', $deletedIds);
            rack_OldMovements::delete("#movementId IN ({$deletedIdInline})");
            rack_Logs::delete("#movementId IN ({$deletedIdInline})");
        }
    }


    /**
     * Изпълнява посоченото движение
     */
    private function doTransaction($transaction)
    { 
        $rMvc = cls::get('rack_Racks');
        
        // Ако има начална позиция и тя не е пода обновява се палета на нея
        if (!empty($transaction->from) && $transaction->from != rack_PositionType::FLOOR) {
            try {
                rack_Pallets::increment($transaction->productId, $transaction->storeId, $transaction->from, -1 * $transaction->quantity, $transaction->batch);
            } catch (core_exception_Expect $e) {
                reportException($e);
                
                return false;
            }
            $rMvc->updateRacks[$transaction->storeId . '-' . $transaction->from] = true;
        }
        
        // Ако има крайна позиция и тя не е пода обновява се палета на нея
        if (!empty($transaction->to) && $transaction->to != rack_PositionType::FLOOR) {
            try {
                $restQuantity = $transaction->quantity - $transaction->zonesQuantityTotal;
                rack_Pallets::increment($transaction->productId, $transaction->storeId, $transaction->to, $restQuantity, $transaction->batch);
            } catch (core_exception_Expect $e) {
                reportException($e);
                
                // Ако има проблем ревърт на предното движение
                if($transaction->from != rack_PositionType::FLOOR){
                    rack_Pallets::increment($transaction->productId, $transaction->storeId, $transaction->from, $transaction->quantity, $transaction->batch);
                }
                
                return false;
            }
            
            $rMvc->updateRacks[$transaction->storeId . '-' . $transaction->to] = true;
        }
        
        if (is_array($transaction->zonesQuantityArr)) {
            foreach ($transaction->zonesQuantityArr as $obj) {
                $batch = empty($transaction->batch) ? '' : $transaction->batch;

                // Ако за тази зона има заявка (documentQuantity), лепим movement-а към нейната опаковка
                $reqPackId = rack_ZoneDetails::getRequestedPackagingId($obj->zone, $transaction->productId, $batch);
                $packIdToUse = $reqPackId ? $reqPackId : $transaction->packagingId;

                rack_ZoneDetails::recordMovement($obj->zone, $transaction->productId, $packIdToUse, $obj->quantity, $batch);
            }
        }
       
        $cacheType = 'UsedRacksPositions' . $transaction->storeId;
        core_Cache::removeByType($cacheType);

        return true;
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = $data->form;
        $rec = &$form->rec;
        
        if (!empty($rec->id) && ($currentZoneId = Request::get('currentZoneId', 'int'))) {
            $form->setHidden('currentZoneId', $currentZoneId);
        }

        // Нормализиране на движението за редакция във вер.3 –
        // мярката/опаковката да е тази от заявката/документа,
        // а количествата да са конвертирани към нея
        rack_Ver3Base::normalizeMovementForEdit($rec);

        // Форсиране на склада от урл-то ако може
        if ($forceStoreId = Request::get('forceStoreId', 'key(mvc=store_Stores)')) {
            store_Stores::selectCurrent($forceStoreId);
        }
        $form->setDefault('storeId', store_Stores::getCurrent());
        $form->setDefault('fromIncomingDocument', 'no');
        $form->setField('storeId', 'input=hidden');
        $form->FNC('liveCounter', 'double', 'silent,input=hidden');

        $defZones = Request::get('defaultZones', 'varchar');
        if (($rec->fromIncomingDocument ?? null) == 'yes') {
            $form->setReadOnly('productId');
        }

        if (isset($rec->productId)) {
            
            // Оригиналната опаковка от URL / записа – преди да я сменим
            $originalPackagingId = !empty($rec->packagingId) ? (int)$rec->packagingId : null;
            
            $form->setField('packagingId', 'input');
            
            $packs = cat_Products::getPacks($rec->productId, $rec->packagingId ?? null);
            $form->setOptions('packagingId', $packs);
            
            // ------------------------------
            // Избор на "правилната" опаковка
            // ------------------------------
            $preferredPackId = null;

            // 1) Ако сме във ver.3 и има defaultZones (типично при "Корекция"),
            //    опитваме да вземем опаковката от заявката в съответната зона.
            if (rack_Setup::get('PICKUP_STRATEGY') == 'ver3' && !empty($defZones)) {
                $zonesArr = @json_decode($defZones, true);
                if (is_array($zonesArr) && !empty($zonesArr['zone']) && is_array($zonesArr['zone'])) {
                    // В defaultZones зоните са подадени като ["12", ...]
                    // При корекция от терминала обикновено има само една зона.
                    $zoneId = (int) $zonesArr['zone'][0];

                    $q = rack_ZoneDetails::getQuery();
                    $q->where("#zoneId = {$zoneId} AND #productId = {$rec->productId}");

                    $batch = isset($rec->batch) ? $rec->batch : null;
                    if ($batch === null || $batch === '') {
                        $q->where("#batch IS NULL OR #batch = ''");
                    } else {
                        $q->where(array("#batch = '[#1#]'", $batch));
                    }

                    // Заявки с документно количество – опаковката от документа
                    $q->where('#documentQuantity IS NOT NULL AND #documentQuantity <> 0');

                    $q->orderBy('#id', 'DESC');
                    $q->limit(1);
                    $q->show('packagingId');

                    if ($zRec = $q->fetch()) {
                        if (!empty($zRec->packagingId) && isset($packs[$zRec->packagingId])) {
                            $preferredPackId = (int) $zRec->packagingId;
                        }
                    }
                }
            }

            // 2) Ако helper-логиката не върне нищо, ползваме текущата опаковка
            if (!$preferredPackId && !empty($rec->packagingId) && isset($packs[$rec->packagingId])) {
                $preferredPackId = $rec->packagingId;
            }

            // 3) Ако пак няма – първата опаковка от списъка
            if (!$preferredPackId && count($packs)) {
                $preferredPackId = key($packs);
            }

            if ($preferredPackId) {
                $form->setDefault('packagingId', $preferredPackId);
                // За да е консистентно и за type params / зони
                $rec->packagingId = $preferredPackId;
            }
            $rec->packagingId = $rec->packagingId ?? null;

            // Дали реално сме сменили опаковката спрямо тази от URL/записа?
            $changedPackaging = ($originalPackagingId && $preferredPackId && $originalPackagingId != $preferredPackId);
            
            // ---- Колко базови единици има в една опаковка? ----
            $packRec = cat_products_Packagings::getPack($rec->productId, $rec->packagingId);
            $rec->quantityInPack = is_object($packRec) ? $packRec->quantity : 1;
            $measureId = cat_Products::fetchField($rec->productId, 'measureId');
            $round = cat_UoM::fetchField($measureId, 'round');

            $form->setField('palletId', 'input');
            $form->setField('positionTo', 'input');
            $form->setField('packQuantity', 'input');
            
            $zones = rack_Zones::getZones($rec->storeId);
            if (countR($zones)) {
                $form->setFieldTypeParams('zones', array(
                    'zone_opt'    => array('' => '') + $zones,
                    'packagingId' => $rec->packagingId
                ));
                $form->setField('zones', 'input');

                if (!empty($defZones)) {
                    if (rack_Setup::get('PICKUP_STRATEGY') == 'ver3') {
                        $zonesArr = @json_decode($defZones, true);
                        if (is_array($zonesArr)
                            && !empty($zonesArr['quantity'])
                            && is_array($zonesArr['quantity'])
                            && !empty($rec->quantityInPack)) {

                            $totalPackQty = 0;

                            foreach ($zonesArr['quantity'] as $i => $q) {
                                $packQty = (double) $q;

                                // Ако сме сменили опаковката (напр. от "брой" към "кашон"),
                                // значи q е в базова мярка -> конвертираме към опаковки.
                                if ($changedPackaging) {
                                    $packQty = $packQty / $rec->quantityInPack;
                                }

                                $zonesArr['quantity'][$i] = $packQty;
                                $totalPackQty += $packQty;
                            }

                            // Записваме обратно променените количества
                            $defZones = json_encode($zonesArr);

                            // Основното поле "Количество" да е сумата в опаковки
                            $form->setDefault('packQuantity', abs($totalPackQty));
                            $rec->packQuantity = abs($totalPackQty);
                        }
                    }

                    $form->setDefault('zones', $defZones);
                }
            } else {
                $form->setField('zones', 'input=none');
            }
            
            // Възможния избор на палети от склада
            $exPositions = array();
            $pallets = rack_Pallets::getPalletOptions($rec->productId, $rec->storeId, $exPositions);
            $form->setOptions('palletId', array('' => tr('Под||Floor')) + $pallets);

            // Ако е от входящ документ
            $availableQuantity = null;
            if ($rec->fromIncomingDocument == 'yes') {

                // Показване колко има заскладено от документа досега
                $documents = keylist::toArray($rec->documents ?? null);
                if (countR($documents) == 1 || isset($rec->containerId)) {
                    $fromDocumentId = $rec->containerId ?? key($documents);
                    $createdByNowQuantity = rack_Movements::getQuantitiesByContainerId($rec->storeId, $rec->productId, $rec->batch ?? null, $fromDocumentId);
                    $createdByNowQuantity = $createdByNowQuantity ?? 0;
                    $createdByNowQuantity = $createdByNowQuantity / $rec->quantityInPack;
                    $createdByNowQuantityVerbal = core_Type::getByName('int')->toVerbal($createdByNowQuantity);
                    $packName = cat_UoM::getSmartName($rec->packagingId, $createdByNowQuantity);
                    $packName = "{$createdByNowQuantityVerbal} {$packName}";
                    if (rack_Movements::haveRightFor('list')) {
                        $packName = ht::createLinkRef($packName, array('rack_Movements', 'list', 'documentHnd' => doc_Containers::getDocument($fromDocumentId)->getHandle()));
                    }
                    $form->info = "<div class='formCustomInfo'>" . tr("Създадени движения от документа за сега|*: <b>{$packName}</b>") . "</div>";

                    // Приспадане на създаденото досега от документа
                    $availableQuantity = ($rec->maxPackQuantity ?? 0) * $rec->quantityInPack;
                    $availableQuantity -= $createdByNowQuantity;
                    $availableQuantity = round($availableQuantity, $round);
                }
            } else {
                $counterKey = "saveAndNewPalletMovement_" . core_Users::getCurrent() . "_{$rec->productId}";
                $availableQuantity = Mode::get($counterKey);
                if (!isset($availableQuantity)) {
                    $availableQuantity = rack_Pallets::getAvailableQuantity($rec->palletId ?? null, $rec->productId, $rec->storeId, $rec->batch ?? null);
                    $availableQuantity = round($availableQuantity, $round);
                }
                $form->setDefault('liveCounter', $availableQuantity);
            }

            if (empty($rec->palletId)) {
                if ($defQuantity = rack_Pallets::getDefaultQuantity($rec->productId, $rec->storeId)) {
                    $availableQuantity = min($availableQuantity, $defQuantity);
                }

                $BatchClass = batch_Defs::getBatchDef($rec->productId);
                if ($BatchClass) {
                    $form->setField('batch', 'input,placeholder=Без партида');
                    $batches = batch_Items::getBatches($rec->productId, $rec->storeId, true);
                    if (!empty($rec->batch) && !array_key_exists($rec->batch, $batches)) {
                        $batches[$rec->batch] = $rec->batch;
                    }
                    
                    // Ако е фиксиран артикула, фиксира се и партидата
                    if ($rec->fromIncomingDocument) {
                        if (Request::get('batch', 'varchar')) {
                            $form->setReadOnly('batch');
                        }
                    }

                    $form->setOptions('batch', array('' => '') + $batches);
                    $fieldCaption = $BatchClass->getFieldCaption();
                    $fieldCaption = ($fieldCaption) ? $fieldCaption : 'Партида';
                    $form->setField('batch', "caption=Движение->{$fieldCaption}");
                }
            } else {
                $form->setField('batch', 'input=none');
            }
            
            if ($availableQuantity > 0) {
                $availableQuantity /= $rec->quantityInPack;
                Mode::push('text', 'plain');
                $placeholderPackQuantity = core_Type::getByName('double(smartRound)')->toVerbal($availableQuantity);
                Mode::pop('text');
                $form->setField('packQuantity', "placeholder=|*{$placeholderPackQuantity}");
                $form->rec->defaultPackQuantity = $availableQuantity;
            }
            
            // На коя позиция е палета?
            if (isset($rec->palletId)) {
                $form->setField('positionTo', 'placeholder=Остава');
            } else {
                $form->setField('positionTo', 'placeholder=Остава');
            }

            // Добавяне на предложения за нова позиция
            $positionSuggestions = array(tr('Под') => tr('Под'));
            if ($bestPos = static::getRecommendedPosition($rec->productId, $rec->storeId)) {
                $positionSuggestions +=  array($bestPos => $bestPos);
            }
            if ($lastPosition = rack_Pallets::getLastPalletPosition($rec->productId, $rec->storeId)) {
                if ($lastPosition != rack_PositionType::FLOOR) {
                    $positionSuggestions += array('pr' => (object) array('group' => true, 'title' => tr('Последно от'))) + array($lastPosition => $lastPosition);
                }
            }

            if (countR($exPositions)) {
                $positionSuggestions += array('pp' => (object) array('group' => true, 'title' => tr('Наличен на'))) + $exPositions;
            }

            if (countR($positionSuggestions)) {
                $form->setSuggestions('positionTo', array('' => '') + $positionSuggestions);
            }
        } else {
            $form->setField('packagingId', 'input=none');
        }

        // Състоянието е последното избрано от текущия потребител
        $lQuery = self::getQuery();
        $lQuery->where('#createdBy = ' . core_Users::getCurrent());
        $lQuery->orderBy('id', 'DESC');
        if ($lastState = ($lQuery->fetch()->state ?? null)) {
            $form->setDefault('state', $lastState);
        }

        if ($form->getField('batch')->input != 'none') {
            $form->setField('batch', "caption=Движение->Партида");
            $middleCaptionFld = 'batch';
        } else {
            $form->setField('positionTo', "caption=Движение->Към");
            $middleCaptionFld = 'positionTo';
        }

        // Замаскиране на формата според избрания тип движение
        if ($movementType = Request::get('movementType')) {
            switch ($movementType) {
                case 'floor2rack':
                    $form->setField('zones', 'input=none');
                    $form->setField('palletId', 'input=none');

                    if (isset($bestPos)) {
                        $form->setDefault('positionTo', $bestPos);
                    }
                    break;
                case 'rack2floor':
                    $form->setField('zones', 'input=none');
                    $form->setReadOnly('palletId');
                    $form->setReadOnly('productId');
                    $form->setField('positionTo', 'input=hidden');
                    $form->setField('palletId', 'caption=Сваляне на пода->Палет');
                    $form->setField('note', 'caption=Сваляне на пода->Забележка');
                    $form->setField('batch', 'caption=Сваляне на пода->Партида');
                    $form->setDefault('positionTo', rack_PositionType::FLOOR);
                    break;
                case 'rack2rack':
                    $form->setField('zones', 'input=none');
                    $form->setReadOnly('productId');
                    $form->setReadOnly('palletId');

                    $form->setField('positionTo', 'caption=Преместване на нова позиция->Позиция');
                    $form->setField('note', 'caption=Преместване на нова позиция->Забележка');
                    $form->setField('palletId', "caption=Преместване на нова позиция->Палет");

                    if (isset($bestPos)) {
                        $form->setDefault('positionTo', $bestPos);
                    }
                    break;
            }
        }

        $form->layout = $data->form->renderLayout();
        $formId = $form->formAttr['id'];
        jquery_Jquery::run($form->layout, "var form = $('#{$formId}'); var holder = form.children('.vertical'); holder.css({'display':'flex','align-items':'flex-start','gap':'20px','flex-wrap':'wrap'}); holder.children('table.formTable').css({'flex':'0 0 auto'}); holder.children('.palletInfoBlock').css({'flex':'0 0 auto'});", false);
        if (isset($rec->productId)) {
            if ($middleCaption = $mvc->getMovementProductInfo($rec->productId, $rec->storeId)) {
                $infoBlockStyle = 'flex:0 0 auto; margin-top:-10px;';
                $scrollingHolderStyle = 'margin-top:10px; display:block !important; width:auto !important; overflow-x:visible !important;';
                $tpl = new ET("<div class='palletInfoBlock' style='{$infoBlockStyle}'><div style='margin-top:10px; margin-bottom:-10px; padding:5px;'><b>" . tr('Информация') . "</b></div><div class='scrolling-holder' style='{$scrollingHolderStyle}'>[#PALLET_INFO#]</div></div>");
                $tpl->replace($middleCaption, 'PALLET_INFO');
                $form->layout->replace($tpl, 'AFTER_MAIN_TABLE');
            }
        }

        if ($form->cmd == 'refresh' && Request::get('ajax_mode')) {
            jquery_Jquery::run($form->layout, "var form = $('#{$formId}'); $('.palletInfoBlock').not(form.find('.palletInfoBlock')).remove();", false);
        }
    }


    /**
     * Показване на наличните позиции на артикула към движението
     *
     * @param int $productId
     * @param int $storeId
     * @return null|string
     */
    private static function getMovementProductInfo($productId, $storeId)
    {
        $foundRecs = array();
        $pQuery = rack_Pallets::getQuery();
        $pQuery->where("#productId = {$productId} AND #storeId = {$storeId} AND #state = 'active'");
        $pQuery->show('position,quantity,batch,createdOn');
        $pQuery->orderBy('createdOn=ASC,position=ASC');
        while($pRec = $pQuery->fetch()){
            $foundRecs['PALLET_BLOCK'][] = (object)array('position' => $pRec->position, 'quantity' => $pRec->quantity, 'batch' => $pRec->batch, 'createdOn' => $pRec->createdOn);
        }
        if (isset($foundRecs['PALLET_BLOCK'])) {
            usort($foundRecs['PALLET_BLOCK'], function($a, $b) {
                $aTime = !empty($a->createdOn) ? @strtotime($a->createdOn) : PHP_INT_MAX;
                $bTime = !empty($b->createdOn) ? @strtotime($b->createdOn) : PHP_INT_MAX;
                $aTime = ($aTime !== false && $aTime !== -1) ? (int)$aTime : PHP_INT_MAX;
                $bTime = ($bTime !== false && $bTime !== -1) ? (int)$bTime : PHP_INT_MAX;
                if ($aTime != $bTime) {
                    return ($aTime < $bTime) ? -1 : 1;
                }

                return strcmp($a->position, $b->position);
            });
        }
        $palletPositionOrder = array();
        if (isset($foundRecs['PALLET_BLOCK'])) {
            foreach ($foundRecs['PALLET_BLOCK'] as $pRec) {
                if (!isset($palletPositionOrder[$pRec->position])) {
                    $palletPositionOrder[$pRec->position] = countR($palletPositionOrder);
                }
            }
        }

        $measureName = cat_UoM::getShortName(cat_Products::fetchField($productId, 'measureId'));
        $middleCaptionStyle = 'display:inline-table; width:auto;';
        $sectionTableStyle = 'width:100%;';
        $noDataRow = "<tr><td colspan='2' style='color:#666;'>" . "--- " . tr('няма') . " ---" . "</td></tr>";
        $tpl = new core_ET(tr("|*<div class='formMiddleCaption' style='{$middleCaptionStyle}'><small><!--ET_BEGIN PALLET_BLOCK--><table style='{$sectionTableStyle}'><tr><td colspan='2'><b>|На палети|*</b>:</td></tr>[#PALLET_BLOCK#]</table><!--ET_END PALLET_BLOCK--><!--ET_BEGIN LAST--><table style='{$sectionTableStyle}'><tr><td colspan='2'><hr></td></tr>[#LAST#]</table><!--ET_END LAST--><!--ET_BEGIN MOVEMENT_BLOCK--><table style='{$sectionTableStyle}'><tr><td colspan='2'><hr></td></tr><tr><td colspan='2'><b>|Чакащи от|*</b>:</td></tr>[#MOVEMENT_BLOCK#]</table><!--ET_END MOVEMENT_BLOCK--><!--ET_BEGIN RESERVED_BLOCK--><table style='{$sectionTableStyle}'><tr><td colspan='2'><hr></td></tr><tr><td colspan='2'><b>[#RESERVED_TITLE#]</b>:</td></tr>[#RESERVED_BLOCK#]</table><!--ET_END RESERVED_BLOCK--><!--ET_BEGIN FLOOR_BLOCK--><table style='{$sectionTableStyle}'><tr><td colspan='2'><hr></td></tr>[#FLOOR_BLOCK#]</table><!--ET_END FLOOR_BLOCK--></small></div>"));
        $reservedTitle = tr('Запаз. "за утре" - "В зони"');
        $reservedTitleHint = tr('Запазените с хоризонт "Утре" количества, намалени с количествата, които вече са в зони');
        $reservedTitleHint = str_replace('"', '&quot;', strip_tags($reservedTitleHint));
        $reservedTitleHint = "<span title=\"{$reservedTitleHint}\" rel=\"tooltip\">{$reservedTitle}</span>";
        $tpl->replace($reservedTitleHint, 'RESERVED_TITLE');
        $batchDef = batch_Defs::getBatchDef($productId);

        // Показване на чакащите движения от палетмясто или от пода
        $haveWhatToShow = false;
        $mQuery = rack_Movements::getQuery();
        $mQuery->where("#productId = {$productId} AND #storeId = {$storeId} AND #state = 'pending'");
        $mQuery->show('position,quantity');
        $pendingQuantities = array();
        while($mRec = $mQuery->fetch()){
            if (empty($mRec->quantity)) {
                continue;
            }

            $position = empty($mRec->position) ? rack_PositionType::FLOOR : $mRec->position;
            $pendingQuantities[$position] = ($pendingQuantities[$position] ?? 0) + $mRec->quantity;
        }
        foreach ($pendingQuantities as $position => $quantity) {
            $foundRecs['MOVEMENT_BLOCK'][] = (object)array('position' => $position, 'quantity' => $quantity);
        }
        if (isset($foundRecs['MOVEMENT_BLOCK'])) {
            usort($foundRecs['MOVEMENT_BLOCK'], function($a, $b) use ($palletPositionOrder) {
                $aOrder = ($a->position == rack_PositionType::FLOOR) ? PHP_INT_MAX : (isset($palletPositionOrder[$a->position]) ? $palletPositionOrder[$a->position] : PHP_INT_MAX - 1);
                $bOrder = ($b->position == rack_PositionType::FLOOR) ? PHP_INT_MAX : (isset($palletPositionOrder[$b->position]) ? $palletPositionOrder[$b->position] : PHP_INT_MAX - 1);
                if ($aOrder != $bOrder) {
                    return ($aOrder < $bOrder) ? -1 : 1;
                }

                return strcmp($a->position, $b->position);
            });
        }

        // Наличните активни палети за този артикул в склада
        if(countR($foundRecs)){
            $haveWhatToShow = true;

            // Показване на информацията
            foreach ($foundRecs as $placeholder => $pData){
                $positionArr = array();
                $fromVerbal = tr('от');
                foreach($pData as $pRec){

                    // Групиране на партидите по позиции
                    $quantityVerbal = core_Type::getByName('double(smartRound)')->toVerbal($pRec->quantity);
                    $positionVerbal = ($pRec->position == rack_PositionType::FLOOR) ? tr('Под') : core_Type::getByName('varchar')->toVerbal($pRec->position);
                    $string = "<b>{$quantityVerbal}</b>";
                    if ($batchDef && $placeholder == 'PALLET_BLOCK') {
                        if (!empty($pRec->batch)) {
                            $batchVerbal = $batchDef->toVerbal($pRec->batch);
                        } else {
                            $batchVerbal = tr('Без партида');
                        }
                        $string = "{$batchVerbal} <b>{$quantityVerbal}</b>";
                    }
                    $string .= " {$measureName}";
                    if ($placeholder == 'PALLET_BLOCK' && !empty($pRec->createdOn)) {
                        $dateVerbal = static::getPalletInfoDateVerbal($pRec->createdOn);
                        $string .= " <span style='color:#666;'>{$fromVerbal} {$dateVerbal}</span>";
                    }
                    $positionArr[$positionVerbal][] = $string;
                }

                // Показват се на съответното място
                foreach ($positionArr as $position => $batchArr){
                    $tpl->append("<tr><td style='white-space:nowrap; padding-right:8px; text-align:left; width:1%;'><b>{$position}</b>: </td><td style='text-align:left;'>" . implode(' / ', $batchArr) . "</td></tr>", $placeholder);
                }
            }
        }
        if (!isset($foundRecs['PALLET_BLOCK']) || !countR($foundRecs['PALLET_BLOCK'])) {
            $tpl->append($noDataRow, 'PALLET_BLOCK');
            $haveWhatToShow = true;
        }
        if (!isset($foundRecs['MOVEMENT_BLOCK']) || !countR($foundRecs['MOVEMENT_BLOCK'])) {
            $tpl->append($noDataRow, 'MOVEMENT_BLOCK');
            $haveWhatToShow = true;
        }

        $rackRec = rack_Products::fetch("#productId = $productId AND #storeId = $storeId");
        $tomorrow = dt::addDays(1, dt::today(), false);
        $plannedQuantities = store_StockPlanning::getPlannedQuantities($tomorrow, array($productId), array($storeId));
        $reservedTomorrow = $plannedQuantities[$storeId][$productId]->reserved ?? 0;
        $quantityOnZones = isset($rackRec->quantityOnZones) ? $rackRec->quantityOnZones : 0;
        $reservedNotInZones = max(0, $reservedTomorrow - $quantityOnZones);
        if (round($reservedTomorrow, 6) > 0) {
            $quantityVerbal = core_Type::getByName('double(smartRound)')->toVerbal($reservedNotInZones);
            $quantityVerbal = "<b>{$quantityVerbal}</b> {$measureName}";
            $reservedInfoIcon = static::getReservedTomorrowInfoIcon($productId, $storeId, $tomorrow);
            $tpl->append("<tr><td colspan='2'>{$reservedInfoIcon} {$quantityVerbal}</td></tr>", 'RESERVED_BLOCK');
            $haveWhatToShow = true;
        } else {
            $tpl->append($noDataRow, 'RESERVED_BLOCK');
            $haveWhatToShow = true;
        }

        $tpl->append(tr("|*<tr><td colspan='2'><b>|Последно смъкнат от|*</b>:</td></tr>"), 'LAST');
        $onVerbal = tr('на');
        if(countR($lastPositions = rack_Pallets::getLastPalletPositions($productId, $storeId))){
            foreach($lastPositions as $i => $lastPositionRec){
                $position = $lastPositionRec->position;
                $positionVerbal = ($position == rack_PositionType::FLOOR) ? tr('Под') : core_Type::getByName('varchar')->toVerbal($position);
                $dateVerbal = static::getPalletInfoDateVerbal($lastPositionRec->lastOn);
                $rowStyle = ($i) ? " style='color:#666;'" : '';
                $tpl->append("<tr{$rowStyle}><td colspan='2'><b style='font-size:1.1em;'>{$positionVerbal}</b> {$onVerbal} {$dateVerbal}</td></tr>", 'LAST');
            }
            $haveWhatToShow = true;
        } else {
            $tpl->append($noDataRow, 'LAST');
            $haveWhatToShow = true;
        }

        if($rackRec){
            $quantityVerbal = core_Type::getByName('double(smartRound)')->toVerbal($rackRec->quantityNotOnPallets);
            $quantityVerbal = "<b>{$quantityVerbal}</b> {$measureName}";
            $tpl->append(tr("|*<tr><td style='white-space:nowrap; padding-right:8px; text-align:left; width:1%;'>|На пода|*:</td><td style='text-align:left;'>{$quantityVerbal}</td></tr>"), 'FLOOR_BLOCK');
        } else {
            $tpl->append(tr("|*<tr><td style='white-space:nowrap; padding-right:8px; text-align:left; width:1%;'>|На пода|*:</td><td style='color:#666; text-align:left;'>--- |няма|* ---</td></tr>"), 'FLOOR_BLOCK');
        }

        return ($haveWhatToShow) ? $tpl->getContent() : null;
    }


    /**
     * Вербализира дата за помощната информация без часа от smartDate формата
     *
     * @param string $date
     *
     * @return string
     */
    private static function getPalletInfoDateVerbal($date)
    {
        return dt::mysql2verbal($date, 'smartDate', null, false, false);
    }


    /**
     * Връща иконка с документите, формиращи запазеното количество за утре
     *
     * @param int    $productId
     * @param int    $storeId
     * @param string $date
     *
     * @return string
     */
    private static function getReservedTomorrowInfoIcon($productId, $storeId, $date)
    {
        $tooltipUrl = array(
            'store_Products',
            'ShowReservedDocs',
            'productId' => $productId,
            'stores' => keylist::addKey('', $storeId),
            'field' => 'reserved',
            'date' => $date
        );

        $hintAttr = array('url' => $tooltipUrl,
                          'id' => "rackReservedTomorrow{$productId}_{$storeId}",
                          'style' => 'white-space:nowrap;',
                          'iconAttr' => array('height' => 16, 'width' => 16, 'style' => 'vertical-align:middle; position:relative; top:-1px;'));

        return ht::createHint('', 'От кои документи е сформирано количеството', 'notice', false, $hintAttr)->getContent();
    }


    /**
     * Проверка на таблицата със зоните
     *
     * @param mixed     $tableData
     * @param core_Type $Type
     *
     * @return array $res
     */
    public static function validateZonesTable($tableData, $Type)
    {
        $tableData = (array) $tableData;
        if (empty($tableData)) {
            
            return;
        }
        
        $res = $zones = $error = $errorFields = array();
        $packagingId = $Type->params['packagingId'];
        
        foreach ($tableData['zone'] as $key => $zone) {
            if (!empty($zone) && empty($tableData['quantity'][$key])) {
                $error[] = 'Липсва количество при избрана зона';
                $errorFields['quantity'][$key] = 'Липсва количество при избрана зона';
            }
            
            if (array_key_exists($zone, $zones)) {
                $error[] = 'Повтаряща се зона';
                $errorFields['zone'][$key] = 'Повтаряща се зона';
            } else {
                $zones[$zone] = $zone;
            }
        }
        
        foreach ($tableData['quantity'] as $key => $quantity) {
            if (!empty($quantity) && empty($tableData['zone'][$key])) {
                $error[] = 'Зададено количество без зона';
                $errorFields['zone'][$key] = 'Зададено количество без зона';
            }
            
            if (empty($quantity)) {
                $error[] = 'Количеството не може да е 0';
                $errorFields['quantity'][$key] = 'Количеството не може да е 0';
            }
            
            $Double = core_Type::getByName('double');
            $q2 = $Double->fromVerbal($quantity);
            if (!$q2) {
                $error[] = 'Невалидно количество';
                $errorFields['quantity'][$key] = 'Невалидно количество';
            } else {
                $warning = null;
                if(!deals_Helper::checkQuantity($packagingId, $q2, $warning, 'uom')){
                    $error[] = $warning;
                    $errorFields['quantity'][$key] = $warning;
                }
            }
        }
        
        if (countR($error)) {
            $error = implode('|*<li>|', $error);
            $res['error'] = $error;
        }
        
        if (countR($errorFields)) {
            $res['errorFields'] = $errorFields;
        }
        
        return $res;
    }
    
    
    /**
     * След подготовката на заглавието на формата
     */
    protected static function on_AfterPrepareEditTitle($mvc, &$res, &$data)
    {
        // По-хубаво заглавие на формата
        $rec = $data->form->rec;
        
        switch ($rec->movementType ?? null) {
            case 'floor2rack':
                $title = core_Detail::getEditTitle('store_Stores', $rec->storeId, 'нов палет', $rec->id ?? null, tr('в'));
                break;
            case 'rack2floor':
                $title = 'Сваляне на палет на пода в склад|* ' . cls::get('store_Stores')->getFormTitleLink($rec->storeId);
                break;
            default:
                $title = core_Detail::getEditTitle('store_Stores', $rec->storeId, $mvc->singleTitle, $rec->id ?? null, tr('в'));
                break;
        }
        
        $data->form->title = $title;
    }
    
    
    /**
     * Екшън за започване на движението
     */
    public function act_Toggle()
    {
        $startTime = microtime(true);
        $ajaxMode = Request::get('ajax_mode');
        $action = Request::get('type', 'varchar');
        $additional = Request::get('additional', 'varchar');
        $type = 'notice';

        $cu = core_Users::getCurrent();
        $url = toUrl(getCurrentUrl(), 'local');

        $resArr = array();

        // Операцията се проверява преди правата - иначе празен тип стига до getRequiredRoles()
        if(!in_array($action, array('start', 'reject', 'load', 'unload'))){
            if($ajaxMode){
                core_Statuses::newStatus('|Невалидна операция|*!', 'error');
                wp("RACK: невалидна операция", $cu, $url, $action);

                return status_Messages::returnStatusesArray();
            }
            expect(false, $action);
        }

        if($ajaxMode){
            if(!$this->haveRightFor($action)){
                core_Statuses::newStatus('|Нямате права|*!', 'error');

                wp("RACK: Няма права: {$cu}|{$url}|{$action}");
                log_System::logDebug("RACK: Няма права: {$cu}|{$url}|{$action}");

                return array_merge($resArr, status_Messages::returnStatusesArray());
            }
        } else {
            $this->requireRightFor($action);
        }
       
        // Ид-то се подава като собствен параметър, а не като позиционно 'id',
        // защото при forward от core_Ajax 'id' може да е разкодирано втори път
        $id = Request::get('moveId', 'int');
        if (empty($id)) {
            $id = Request::get('id', 'int');
        }
        expect($id, $id, $action, getCurrentUrl(), Request::$vars);

        $resObj = new stdClass();
        $resObj->func = 'enableBtn';
        $resObj->arg = array('moveId' => $id);
        $resArr[] = $resObj;

        $rId = Request::get('_rid', 'varchar');
        $ts = Request::get('_ts', 'varchar');
        $tab = Request::get('_tab', 'varchar');

        rack_Movements::logDebug("RACK TOGGLE '{$id}' -> '{$action}'/Rid:{$rId}|ts:{$ts}|tab:{$tab}", $id);

        // Заключване на екшъна
        if (!core_Locks::obtain("movement{$id}", 120, 0, 0)) {
            core_Statuses::newStatus('Друг потребител работи по движението|*!', 'warning');

            wp("RACK: друг работи", $cu, $url, $action, $id);
            rack_Movements::logDebug("RACK: друг работи: {$cu}|{$url}|{$action}", $id);

            if($ajaxMode){
                return array_merge($resArr, status_Messages::returnStatusesArray());
            }
            followretUrl(array($this));
        }

        $rec = $this->fetch($id, '*', false);

        if(empty($rec)){
            core_Statuses::newStatus('|Записът вече е изтрит|*!', 'error');
            core_Locks::release("movement{$id}");

            wp("RACK: изтрит запис", $cu, $url, $action, $id);
            rack_Movements::logDebug("RACK: изтрит запис: {$cu}|{$url}|{$action}", $id);

            if($ajaxMode){
                return array_merge($resArr, status_Messages::returnStatusesArray());
            }

            followretUrl(null, 'Движението вече е изтрито', 'error');
        }
        
        if($ajaxMode){
            if(!$this->haveRightFor($action, $rec)){
                core_Locks::release("movement{$rec->id}");

                // Ако отново се прави опит за стартиране на стартирано движение от същия потребител в рамките на минута да не дава грешка
                $checkDate = dt::addSecs(180, $rec->modifiedOn);
                if($action == 'start' && $rec->modifiedBy == $cu && $rec->state == 'active' && dt::now() <= $checkDate){
                    $rec->modifiedOn = dt::now();
                    $this->save_($rec, 'modifiedOn');
                    wp("RACK: Нямате права (2) Мутнато", $cu, $url, $action, $rec, $rId, $ts, $tab);
                    rack_Movements::logDebug("RACK TOGGLE ERROR: Нямате права (2) Мутнато: {$cu}|{$action}|Rid:{$rId}|ts:{$ts}|tab:{$tab}|{$url}", $rec->id);

                    return self::forwardRefreshUrl();
                } else {

                    wp("RACK: Нямате права (2)", $cu, $url, $action, $rec, $rId, $ts, $tab);
                    rack_Movements::logDebug("RACK TOGGLE ERROR: Нямате права (2): {$cu}|{$action}|Rid:{$rId}|ts:{$ts}|tab:{$tab}|{$url}", $rec->id);
                    core_Statuses::newStatus('|Нямате права|*!', 'error');
                }

                return array_merge($resArr, status_Messages::returnStatusesArray());
            }
        } else {
            expect($rec);
            $this->requireRightFor($action, $rec);
        }

        $reverse = false;
        if($action == 'start'){
            $rec->brState = $rec->state;
            $rec->state = 'active';
            $rec->workerId = core_Users::getCurrent();
        } elseif($action == 'load'){
            $rec->state = 'waiting';
            $rec->brState = 'pending';
            $rec->workerId = core_Users::getCurrent();
        } elseif($action == 'unload'){
            $rec->state = 'pending';
            $rec->brState = 'waiting';
            $rec->workerId = null;
        } else {
            $rec->state = ($rec->brState) ? $rec->brState : 'pending';
            $rec->brState = 'active';
            if($rec->state == 'pending'){
                $rec->workerId = null;
            }
            $rec->_canceled = true;
            $rec->canceledOn = dt::now();
            $rec->canceledBy = core_Users::getCurrent();
            $reverse = true;
        }

        $msg = null;
        if(in_array($action, array('load', 'unload'))){

            // Ако записа вече е изтрит не се прави нищо и се показва статус
            if(!$this->fetch($rec->id, 'id', false)){
                wp('Опит за промяна на изтрит запис', $rec);
                core_Locks::release("movement{$rec->id}");
                if($ajaxMode){
                    core_Statuses::newStatus('Движението вече е изтрито', 'error');
                    rack_Movements::logDebug("RACK TOGGLE ERROR {$rec->id} -> '{$action}'", $rec->id);

                    return array_merge($resArr, status_Messages::returnStatusesArray());
                } else {
                followretUrl(null, 'Движението вече е изтрито', 'error');
            }
        }
        $this->save($rec);

        } else {
            // Проверка може ли транзакцията да мине
            $transaction = $this->getTransaction($rec, $reverse);
            $transaction = $this->validateTransaction($transaction);

            $errorMsg = $transaction->errors;

            // Ако записа в изтрит не се прави нищо
            if(!$this->fetch($rec->id, 'id', false)){
                wp('Опит за промяна на изтрит запис', $rec);
                $errorMsg = 'Движението вече е изтрито';
            }

            if (!empty($errorMsg)) {
                core_Locks::release("movement{$rec->id}");
                if($ajaxMode){
                    core_Statuses::newStatus($errorMsg, 'error');
                    return array_merge($resArr, status_Messages::returnStatusesArray());
                } else {
                    followretUrl(null, $errorMsg, 'error');
                }
            }

            // Записва се служителя и се обновява движението
            $this->save($rec, 'state,brState,workerId,modifiedOn,modifiedBy,documents,canceledOn,canceledBy,packagings');

            $msg = (countR($transaction->warnings)) ? implode(', ', $transaction->warnings) : null;
            $type = (countR($transaction->warnings)) ? 'warning' : 'notice';
        }

        core_Locks::release("movement{$rec->id}");
        $zones = keylist::toArray($rec->zoneList);
        foreach ($zones as $zoneId) {
            core_Cache::removeByType("rack_Zones_{$zoneId}");
        }

        // Ако се обновява по Ajax
        if($ajaxMode){
            self::logSuccessTime($startTime, "RACK TOGGLE SUCCESS {$rec->id} -> '{$action}'/Rid:{$rId}|ts:{$ts}|tab:{$tab}", $rec->id);

            return self::getAjaxSuccessRes($rec->id);
        }
        
        followretUrl(null, $msg, $type);
    }


    /**
     * Възстановява липсващи активни/запазени/приключени движения от историята за документ.
     */
    public function act_Restoremissing()
    {
        $this->requireRightFor('restoremissing');
        expect($containerId = Request::get('containerId', 'int'));

        $containerState = doc_Containers::fetchField($containerId, 'state');
        if (!in_array($containerState, array('draft', 'pending'))) {
            followRetUrl(null, 'Възстановяване е позволено само за неконтирани документи', 'error');
        }

        $res = static::restoreMissingFromArchive($containerId);

        if ($res === false) {
            followRetUrl(null, 'В момента се изпълнява друго възстановяване за документа', 'warning');
        }

        $Document = doc_Containers::getDocument($containerId);
        $Document->getInstance()->logWrite("Възстановени липсващи движения от историята: {$res->restored}", $Document->that);

        followRetUrl(null, "Възстановени движения|*: {$res->restored}");
    }


    /**
     * Брой липсващи активни движения в историята за контейнер.
     *
     * @param int $containerId
     * @return int
     */
    public static function countMissingInArchive($containerId)
    {
        if (array_key_exists($containerId, static::$missingArchiveCnt)) {
            return static::$missingArchiveCnt[$containerId];
        }

        $query = rack_OldMovements::getQuery();
        $query->where("LOCATE('|{$containerId}|', #documents)");
        $query->in('state', array('waiting', 'active', 'closed'));
        $query->show('movementId');

        $count = 0;
        while ($rec = $query->fetch()) {
            if (!empty($rec->movementId) && !static::fetch($rec->movementId, 'id', false)) {
                $count++;
            }
        }

        static::$missingArchiveCnt[$containerId] = $count;

        return $count;
    }


    /**
     * Връща липсващите движения от rack_OldMovements без повторно изпълнение на складова транзакция.
     *
     * @param int $containerId
     * @return stdClass|false
     */
    public static function restoreMissingFromArchive($containerId)
    {
        if (!core_Locks::obtain("rackRestoreMissing{$containerId}", 120, 0, 0)) {
            return false;
        }

        $res = (object) array('restored' => 0, 'skipped' => 0, 'ids' => array());
        $Movements = cls::get('rack_Movements');

        $query = rack_OldMovements::getQuery();
        $query->where("LOCATE('|{$containerId}|', #documents)");
        $query->in('state', array('waiting', 'active', 'closed'));
        $query->orderBy('movementId', 'ASC');

        Mode::push('rackRestoreMissing', true);
        while ($oldRec = $query->fetch()) {
            if (empty($oldRec->movementId)) {
                $res->skipped++;
                continue;
            }

            $lockId = "movement{$oldRec->movementId}";
            if (!core_Locks::obtain($lockId, 120, 0, 0)) {
                $res->skipped++;
                continue;
            }

            if (static::fetch($oldRec->movementId, 'id', false)) {
                core_Locks::release($lockId);
                $res->skipped++;
                continue;
            }

            $movementRec = clone $oldRec;
            $movementRec->id = $oldRec->movementId;
            unset($movementRec->movementId);

            $Movements->save_($movementRec, null, 'replace');

            foreach (keylist::toArray($movementRec->zoneList) as $zoneId) {
                core_Cache::removeByType("rack_Zones_{$zoneId}");
            }

            rack_Logs::add($movementRec->storeId, $movementRec->productId, 'revision', $movementRec->position, $movementRec->id, "Възстановяване на движение #{$movementRec->id} от историята");
            static::logDebug("RACK RESTORE MISSING {$movementRec->id} FROM ARCHIVE", $movementRec->id);

            $res->restored++;
            $res->ids[$movementRec->id] = $movementRec->id;
            core_Locks::release($lockId);
        }
        Mode::pop('rackRestoreMissing');

        core_Locks::release("rackRestoreMissing{$containerId}");

        return $res;
    }
    
    
    /**
     * Форуърд на рефрешването на урл-то
     * 
     * @return array $res
     */
    private static function forwardRefreshUrl()
    {
        $refreshUrl = cls::get('rack_Zones')->prepareRefreshRowsUrl(getCurrentUrl());

        $refreshUrlLocal = toUrl($refreshUrl, 'local');
        $divId = Request::get('divId');
        
        // Зануляване на ид-то за да не се обърква Forward-а
        Request::push(array('id' => false));

        // Форсира се обновяването на записите
        $res = Request::forward(array('Ctr' => 'rack_Zones', 'Act' => 'ajaxrefreshrows', 'divId' => $divId, 'refreshUrl' => $refreshUrlLocal));

        return $res;
    }


    /**
     * AJAX отговор при успешно действие: изрично потвърждение за терминала, който сам обновява редовете
     */
    private static function getAjaxSuccessRes($id)
    {
        $resObj = new stdClass();
        $resObj->func = 'movementDone';
        $resObj->arg = array('moveId' => $id);

        return array_merge(array($resObj), status_Messages::returnStatusesArray());
    }


    /**
     * Логва колко ms са отнели стартът на хита и самото действие
     */
    private static function logSuccessTime($startTime, $msg, $id)
    {
        $requestTime = $_SERVER['REQUEST_TIME_FLOAT'] ?? $startTime;
        $bootMs = round(($startTime - $requestTime) * 1000);
        $actionMs = round((microtime(true) - $startTime) * 1000);

        rack_Movements::logDebug("{$msg}|boot:{$bootMs}ms|action:{$actionMs}ms", $id);
    }


    /**
     * Екшън за приключване на движението
     */
    public function act_Done()
    {
        $startTime = microtime(true);
        $ajaxMode = Request::get('ajax_mode');
        
        if($ajaxMode){
            if(!$this->haveRightFor('done')){
                core_Statuses::newStatus('|Нямате права|*!', 'error');
                return status_Messages::returnStatusesArray();
            }
        } else {
            $this->requireRightFor('done');
        }
        
        // Виж бележката в act_Toggle() защо ид-то не се взима от 'id'
        $id = Request::get('moveId', 'int');
        if (empty($id)) {
            $id = Request::get('id', 'int');
        }
        expect($rec = $this->fetch($id));

        $resObj = new stdClass();
        $resObj->func = 'enableBtn';
        $resObj->arg = array('moveId' => $rec->id);
        $resArr[] = $resObj;

        // Заключване на екшъна
        if (!core_Locks::obtain("movement{$rec->id}", 120, 0, 0)) {

            core_Statuses::newStatus('Друг потребител работи по движението|*!', 'warning');
            if($ajaxMode){

                return array_merge($resArr, status_Messages::returnStatusesArray());
            }

            followretUrl(array($this));
        }

        $cu = core_Users::getCurrent();
        $url = toUrl(getCurrentUrl(), 'local');
        if($ajaxMode){
            if(!$this->haveRightFor('done', $rec)){
                core_Locks::release("movement{$rec->id}");
                core_Statuses::newStatus('|Нямате права|*!', 'error');

                $checkDate = dt::addSecs(180, $rec->modifiedOn);
                if($rec->modifiedBy == $cu && $rec->state == 'closed' && dt::now() <= $checkDate){
                    $rec->modifiedOn = dt::now();
                    $this->save_($rec, 'modifiedOn');
                    wp("RACK: Нямате права (2) Мутнато DONE", $cu, $url, $rec);
                    rack_Movements::logDebug("RACK: Нямате права (2) Мутнато DONE: {$cu}|{$url}", $rec->id);

                    return array_merge($resArr, self::forwardRefreshUrl());
                } else {
                    wp("RACK: Нямате права (2)", $cu, $url, $rec);
                    rack_Movements::logDebug("RACK: Нямате права (2) DONE: {$cu}|{$url}", $rec->id);
                    core_Statuses::newStatus('|Нямате права|*!', 'error');

                    return array_merge($resArr, status_Messages::returnStatusesArray());
                }
            }
        } else {
            $this->requireRightFor('done', $rec);
        }

        $skip = false;

        // Ако в урл-то има текуща зона
        $currentZoneId = Request::get('currentZoneId', 'int');

        // Дали ако има текуща зона да се приключва движението на части
        if($currentZoneId){
            $closeCombinedMovementsAtOnce = store_Stores::fetchField($rec->storeId, 'closeCombinedMovementsAtOnce');
            $closeCombinedMovementsAtOnce = empty($closeCombinedMovementsAtOnce) ? rack_Setup::get('CLOSE_COMBINED_MOVEMENTS_AT_ONCE') : $closeCombinedMovementsAtOnce;
            if($closeCombinedMovementsAtOnce == 'yes'){
                $currentZoneId = null;
            }
        }

        if($currentZoneId && !empty($rec->zones)){
            $zoneArr = @json_decode($rec->zones, true);

            // И движението е към повече от една зона
            if(is_array($zoneArr) && countR($zoneArr['zone']) > 1){
                $newZoneArr = $zoneArr;
                $currentZoneKey = array_search($currentZoneId, $newZoneArr['zone']);
                $quantityInZoneInPack = $newZoneArr['quantity'][$currentZoneKey];
                $quantityToRemove = $quantityInZoneInPack * $rec->quantityInPack;
                unset($newZoneArr['zone'][$currentZoneKey]);
                unset($newZoneArr['quantity'][$currentZoneKey]);

                $newZoneArr['zone'] = array_values($newZoneArr['zone']);
                $newZoneArr['quantity'] = array_values($newZoneArr['quantity']);

                $newRec = clone $rec;
                unset($newRec->id, $newRec->positionTo);
                $newRec->quantity = $quantityToRemove;
                $newRec->workerId = $newRec->modifiedBy = $newRec->createdBy = core_Users::getCurrent();
                $newRec->modifiedOn = dt::now();
                $newRec->zoneList = keylist::addKey('', $currentZoneId);
                $newRec->packQuantity = $quantityInZoneInPack;
                $zoneDocumentContainerId = rack_Zones::fetchField($currentZoneId, 'containerId');

                $newRec->documents = keylist::addKey('', $zoneDocumentContainerId);
                $newZoneObj = array('zone' => array(0 => $currentZoneId), 'quantity' => array(0 => $quantityInZoneInPack));
                $newRec->zones = @json_encode($newZoneObj);
                $newRec->state = 'closed';
                $newRec->brState = 'active';

                // Отделя се само к-то за тази зона, като ново приключено движение
                $this->save_($newRec);
                core_Cache::removeByType("rack_Zones_{$currentZoneId}");
                rack_OldMovements::sync($newRec);
                rack_Logs::add($newRec->storeId, $newRec->productId, 'create', $newRec->positionTo ?? null, $newRec->id, "Отделяне на движение #{$newRec->id} от #{$rec->id}");
                rack_Logs::add($newRec->storeId, $newRec->productId, 'close', $newRec->positionTo ?? null, $newRec->id, "Приключване на движение #{$newRec->id}");

                // Оригиналното движение се редактира, премахвайки тази част, която е отделена като ново
                $rec->zones = @json_encode($newZoneArr);
                $rec->zoneList = keylist::removeKey($rec->zoneList, $currentZoneId);
                $rec->documents = keylist::removeKey($rec->documents, $zoneDocumentContainerId);
                $rec->quantity -= $quantityToRemove;
                $this->save_($rec);
                rack_OldMovements::sync($rec);

                $skip = true;
            }
        }

        // Ако движението е без зони или е само към една зона просто се приключва
        if(!$skip){
            $rec->workerId = core_Users::getCurrent();
            $rec->state = 'closed';
            $rec->brState = 'active';
            $this->save($rec, 'state,brState,packagings,workerId,modifiedOn,modifiedBy');
        }
        
        core_Locks::release("movement{$rec->id}");

        $zones = keylist::toArray($rec->zoneList);
        foreach ($zones as $zoneId) {
            core_Cache::removeByType("rack_Zones_{$zoneId}");
        }

        // Ако се обновява по Ajax
        if($ajaxMode) {
            self::logSuccessTime($startTime, "RACK DONE SUCCESS {$rec->id}", $rec->id);

            return self::getAjaxSuccessRes($rec->id);
        }
        
        followretUrl(array($this));
    }
    
    
    /**
     * Връща масив с всички използвани палети
     */
    public static function getExpected($storeId = null)
    {
        $storeId = isset($storeId) ? $storeId : store_Stores::getCurrent();
        $res = array(0 => array(), 1 => array());
        
        $floorValue = rack_PositionType::FLOOR;
        $query = self::getQuery();
        $query->where("#storeId = {$storeId} AND #state != 'closed' AND (#position != '{$floorValue}' OR #positionTo != '{$floorValue}')");
        
        while ($rec = $query->fetch()) {
            if (!empty($rec->position) && $rec->position != $floorValue) {
                $res[0][$rec->position] = $rec->productId;
            }
            
            if (!empty($rec->positionTo) && $rec->positionTo != $floorValue) {
                $res[1][$rec->positionTo] = $rec->productId;
            }
        }
        
        return $res;
    }
    
    
    /**
     * Валидира транзакционния обект според зададените правила
     *
     * @param stdClass $transaction
     *
     * @return stdClass $res
     */
    public function validateTransaction($transaction)
    {
        $res = (object) array('transaction' => $transaction, 'errors' => array(), 'errorFields' => array(), 'warnings' => array(), 'warningFields' => array());
        
        if ($transaction->from == $transaction->to && empty($transaction->zonesQuantityTotal)) {
            $res->errors = 'Не може да се направи празно движение';
            $res->errorFields = 'positionTo,zones';
            
            return $res;
        }

        if (empty($transaction->from) && empty($transaction->to) && empty($transaction->zonesQuantityTotal)) {
            $res->errors = 'Не може да се направи празно движение';
            $res->errorFields = 'positionTo,zones';
            
            return $res;
        }

        if (countR($transaction->zonesQuantityArr) && !empty($transaction->quantity) && abs(round($transaction->quantity, 4)) < abs(round($transaction->zonesQuantityTotal, 4)) && $transaction->zonesQuantityTotal > 0) {
            $res->errors = 'Недостатъчно количество за оставяне в зоните';
            $res->errorFields = 'packQuantity,zones';
            
            return $res;
        }

        if (empty($transaction->quantity) && empty($transaction->zonesQuantityTotal)) {
            $res->errors = 'Не може да се направи празно движение';
            $res->errorFields = 'positionTo,zones';
            
            return $res;
        }
        
        $quantityOnPallet = rack_Pallets::getDefaultQuantity($transaction->productId, $transaction->storeId, $transaction->from);

        $fromPallet = $fromQuantity = $toQuantity = null;
        if (!empty($transaction->from) && $transaction->from != rack_PositionType::FLOOR) {
            if($transaction->quantity > 0){
                $fromPallet = rack_Pallets::getByPosition($transaction->from, $transaction->storeId, $transaction->productId, $transaction->batch, true);
                if (empty($fromPallet)) {
                    $res->errors = 'Палетът вече не е активен';
                    $res->errorFields[] = 'palletId';

                    return $res;
                }
            }
            
            if (!empty($fromPallet)) {
                $fromQuantity = $fromPallet->quantity;

                if ($fromPallet->quantity - $transaction->quantity < 0) {
                    $res->errors = 'Няма достатъчна наличност на изходящия палет';
                    $res->errorFields[] = 'packQuantity,palletId';

                    return $res;
                }
            }
        }
        
        $toPallet = $toProductId = $error = null;
        if (!empty($transaction->to) && $transaction->to != rack_PositionType::FLOOR) {
            if (!rack_Racks::checkPosition($transaction->to, $transaction->productId, $transaction->storeId, $transaction->batch, $error)) {
                $res->errors = $error;
                $res->errorFields[] = 'positionTo,productId';
                
                return $res;
            }

            $storeId = $transaction->storeId;
            $samePosPallets = rack_Pallets::canHaveMultipleOnOnePosition($storeId);

            if ($toPallet = rack_Pallets::getByPosition($transaction->to, $transaction->storeId, $transaction->productId, $transaction->batch, true)) {
                $toProductId = $toPallet->productId;
                $toQuantity = $toPallet->quantity;

                if($toProductId == $transaction->productId && $transaction->batch != $toPallet->batch){
                    if($samePosPallets == 'no'){
                        $res->errors = " На позицията вече има друга партида от артикула";
                        $res->errorFields[] = 'positionTo,productId';
                    } elseif($samePosPallets == 'yes'){
                        $res->warnings[] = " На позицията вече има друга партида от артикула";
                        $res->warningFields[] = 'positionTo,productId';
                    }
                }
            }

            // Ако има нова позиция и тя е заета от различен продукт - грешка
            if (isset($toProductId) && $toProductId != $transaction->productId) {
                if($samePosPallets == 'no'){
                    $res->errors = "|* <b>{$transaction->to}</b> |е заета от артикул|*: <b>" . cat_Products::getTitleById($toProductId, false) . '</b>';
                    $res->errorFields[] = 'positionTo,productId';
                } elseif($samePosPallets == 'yes'){
                    $res->warnings[] = "|* <b>{$transaction->to}</b> |е заета от артикул|*: <b>" . cat_Products::getTitleById($toProductId, false) . '</b>';
                    $res->warningFields[] = 'positionTo,productId';
                }
                
                return $res;
            }
            
            // Ако се мести от склада, и количеството е над наличното, се показва предупреждение
            if($transaction->from == rack_PositionType::FLOOR){
                $availableQuantity = rack_Products::getQuantities($transaction->productId, $transaction->storeId)->free;

                if(round($transaction->quantity, 4) > round($availableQuantity, 4)){
                    $res->warnings[] = "|Въведеното количество е над наличното в склада|*!";
                    $res->warningFields[] = 'quantity';
                }
            }
            
            // Ако към новата позиция има чакащо движение
            if (self::fetchField("#positionTo = '{$transaction->to}' AND #storeId = {$transaction->storeId} AND #state = 'pending' AND #id != '{$transaction->id}'")) {
                $res->warnings[] = "Към новата позиция|* <b>{$transaction->to}</b> |има насочено друго чакащо движение|*";
                $res->warningFields[] = 'positionTo';
            }
            
            // Ако от новата позиция има чакащо движение
            if (self::fetchField("#position = '{$transaction->to}' AND #storeId = {$transaction->storeId} AND #state = 'pending' AND #id != '{$transaction->id}'")) {
                $res->warnings[] = "От новата позиция|* <b>{$transaction->to}</b> |има насочено друго чакащо движение|*";
                $res->warningFields[] = 'positionTo';
            }
            
            // Ако Към позицията е забранена за използване
            $unusableAndReserved = rack_RackDetails::getUnusableAndReserved($transaction->storeId);
            if (array_key_exists($transaction->to, $unusableAndReserved[0])) {
                $res->errors = "|*<b>{$transaction->to}</b> |е забранена за използване|*";
                $res->errorFields[] = 'positionTo';
                
                return $res;
            }

            // Ако Към позицията е запазена за друг артикул
            if (array_key_exists($transaction->to, $unusableAndReserved[1])) {
                if ($transaction->productId != $unusableAndReserved[1][$transaction->to]) {
                    $res->errors = "|*<b>{$transaction->to}</b> |е запазена за|*: <b>" . cat_Products::getTitleById($unusableAndReserved[1][$transaction->to], false) . '</b>';
                    $res->errorFields[] = 'positionTo';
                    
                    return $res;
                }
            }

            if (array_key_exists($transaction->to, $unusableAndReserved[2])) {
                if ($transaction->productId != $unusableAndReserved[2][$transaction->to]) {
                    $res->warnings[] = "|*<b>{$transaction->to}</b> |е запазена за|*: <b>" . cat_Products::getTitleById($unusableAndReserved[2][$transaction->to], false) . '</b>';
                    $res->warningFields[] = 'positionTo';

                    return $res;
                }
            }
        }
        
        if ((!empty($transaction->to) && $transaction->to != rack_PositionType::FLOOR) && $toQuantity + $transaction->quantity - $transaction->zonesQuantityTotal < 0) {
            $res->errors = 'Недостатъчно количество за изходящия палет';
            $res->errorFields[] = 'packQuantity,zones';
            
            return $res;
        }
        
        // Проверяване и на движенията по зоните
        //
        // Работим изцяло в базовата мярка на артикула:
        //  - в rack_ZoneDetails movementQuantity/documentQuantity са в базова мярка
        //  - $zone->quantity (от $transaction->zonesQuantityArr) също е в базова мярка
        //
        // За всяка зона сумираме наличното movementQuantity и заявеното
        // documentQuantity по ВСИЧКИ опаковки за даден продукт+партида,
        // за да няма разминаване при смесени опаковки (чувал, клетка и т.н.).
        $zoneErrors = $zoneWarnings = array();

        foreach ($transaction->zonesQuantityArr as $zone) {

            // Сумиране по всички опаковки в зоната за този продукт/партида
            $zQuery = rack_ZoneDetails::getQuery();
            $zQuery->where("#zoneId = {$zone->zone}");
            $zQuery->where("#productId = {$transaction->productId}");

            if ($transaction->batch !== null && $transaction->batch !== '') {
                $zQuery->where(array("#batch = '[#1#]'", $transaction->batch));
            } else {
                $zQuery->where("#batch IS NULL OR #batch = ''");
            }

            // Всички суми са в базова мярка
            $zQuery->XPR('movementSum', 'double', 'SUM(COALESCE(#movementQuantity, 0))');
            $zQuery->XPR('documentSum', 'double', 'SUM(COALESCE(#documentQuantity, 0))');

            $zRec = $zQuery->fetch();

            $movementQuantity = $zRec ? (float) $zRec->movementSum : 0.0;
            $documentQuantity = $zRec ? (float) $zRec->documentSum : 0.0;

            // Какво ще стане в зоната след изпълнение на текущото движение (в базова мярка)
            $diff = round($movementQuantity, 4) + round($zone->quantity, 4);

            // Не допускаме да паднем под 0 – отрицателна наличност
            if ($diff < 0) {
                $zoneErrors[] = rack_Zones::getHyperlink($zone->zone, false);
            }

            // Ако има заявено количество по документи и го надхвърляме – предупреждение
            if ($documentQuantity > 0 && $diff > $documentQuantity) {
                $zoneWarnings[] = rack_Zones::getHyperlink($zone->zone, false);
            }
        }

        if (countR($zoneErrors)) {
            $res->errors = 'В зони|*: <b>' . implode(', ', $zoneErrors) . '</b> |се получава отрицателно количество|*';
            $res->errorFields[] = 'zones';

            return $res;
        }

        if (countR($zoneWarnings)) {
            $res->warnings[] = 'В зони|*: <b>' . implode(', ', $zoneWarnings) . '</b> |се получава по-голямо количество от необходимото|*';
            $res->warningFields[] = 'zones';
        }
        
        // Предупреждение: В новия палет се получава по-голямо количество от стандартното
        if (!empty($toPallet) && $transaction->from != $transaction->to && !empty($toQuantity) && !empty($quantityOnPallet)) {

            if($toPallet->batch == $transaction->batch){
                if ($toQuantity + $transaction->quantity - $transaction->zonesQuantityTotal > $quantityOnPallet) {
                    $quantityOnPalletV = core_Type::getByName('double(smartRound)')->toVerbal($quantityOnPallet);
                    $res->warnings[] = "В новия палет се получава по-голямо количество от стандартното|*: <b>{$quantityOnPalletV}</b>";
                    $res->warningFields[] = 'positionTo';
                    $res->warningFields[] = 'packQuantity';
                    $res->warningFields[] = 'zonesQuantityTotal';
                }
            }
        }
        
        // Предупреждение: В началния палет се получава по-голямо количество от стандартното
        if (!empty($fromPallet) && $transaction->quantity < 0 && ($fromQuantity - $transaction->quantity > $quantityOnPallet)) {
            if($toPallet->batch == $transaction->batch){
                $quantityOnPalletV = core_Type::getByName('double(smartRound)')->toVerbal($quantityOnPallet);
                $res->warnings[] = "В началния палет се получава по-голямо количество от стандартното|*: <b>{$quantityOnPalletV}</b>";
                $res->warningFields[] = 'positionTo';
                $res->warningFields[] = 'packQuantity';
                $res->warningFields[] = 'zonesQuantityTotal';
            }
        }
        
        // Ако се палетира от пода проверява се дали е налично количеството
        if($transaction->from == rack_PositionType::FLOOR){
            $availableQuantity = rack_Products::getFloorQuantity($transaction->productId, $transaction->batch, $transaction->storeId);

            if($availableQuantity < $transaction->quantity && isset($transaction->batch)){
                $availableQuantityV = core_Type::getByName('double(smartRound)')->toVerbal($availableQuantity);
                $res->errors = "Количеството на партидата е над наличното|*: <b>{$availableQuantityV}</b>";
                $res->errorFields[] = 'packQuantity';
                $res->errorFields[] = 'batch';
            }
        }

        return $res;
    }
    
    
    /**
     * Връща транзакцията на движението
     *
     * @param stdClass $rec - запис
     *
     * @return stdClass $transaction       - обекта на транзакцията
     *                  o id                    - ид
     *                  o storeId               - ид на склад
     *                  o productId             - продукта на "От" палета/пода
     *                  o quantity              - к-во в основната опаковка за преместване
     *                  o packagingId           - ид на опаковката на движението
     *                  o from                  - от коя позиция или NULL за пода
     *                  o to                    - към коя позиция, същата, друга или NULL за пода
     *                  array $zonesQuantityArr - масив със зоните
     *                  o $zonesQuantityTotal   - всичкото оставено в зоните количество
     *
     */
    public function getTransaction($rec, $reverse = false)
    {
        $sign = ($reverse === true) ? -1 : 1;
        
        $transaction = new stdClass();
        $transaction->id = $rec->id;
        $transaction->storeId = $rec->storeId;
        $transaction->productId = $rec->productId;
        
        $BatchClass = batch_Defs::getBatchDef($rec->productId);
        if(is_object($BatchClass)){
            $transaction->batch = !empty($rec->batch) ? $rec->batch : '';
        } else {
            $transaction->batch = null;
        }
        
        if(empty($transaction->batch) && isset($rec->palletId)){
            $palletBatch = rack_Pallets::fetchField($rec->palletId, 'batch');
            if(!empty($palletBatch)){
                $transaction->batch = $palletBatch;
            }
        }
        
        $transaction->quantity = $sign * $rec->quantity;
        $transaction->packagingId = $rec->packagingId;
        $transaction->from = $rec->position;
        $transaction->to = $rec->positionTo;
        $transaction->zonesQuantityTotal = 0;
        
        $transaction->zonesQuantityArr = self::getZoneArr($rec, $transaction->zonesQuantityTotal);
        $transaction->zonesQuantityTotal *= $sign * $rec->quantityInPack;
        foreach ($transaction->zonesQuantityArr as &$zoneRec) {
            $zoneRec->quantity *= $sign * $rec->quantityInPack;
        }
        
        return $transaction;
    }
    
    
    /**
     * Затваря всички незатворени движение към зоната
     *
     * @param int $zoneId
     *
     * @return void
     */
    public static function closeByZoneId($zoneId)
    {
        $query = self::getQuery();
        $query->where("LOCATE('|{$zoneId}|', #zoneList) AND #state != 'closed'");
        while ($rec = $query->fetch()) {
            $rec->state = 'closed';
            static::save($rec, 'state');
        }
    }
    
    
    /**
     * Изтриване на минали движения
     *
     * @param datetime $olderThan
     * @return void
     */
    private function deleteOldMovements()
    {
        if($olderThan = rack_Setup::get('DELETE_OLD_MOVEMENTS')){

            // Всички движения модифицирани преди X време
            $createdBefore = dt::addSecs(-1 * $olderThan);

            Mode::push('movementDeleteByCron', true);

            $deleteWhere = "#modifiedOn <= '{$createdBefore}' AND #state = 'closed'";

            // Зони, които в момента имат закачен документ
            $zQuery = rack_Zones::getQuery();
            $zQuery->where("#containerId IS NOT NULL");
            $zQuery->show('id,containerId');

            $protect = array();
            while ($zRec = $zQuery->fetch()) {
                $zoneId = (int)$zRec->id;
                $containerId = (int)$zRec->containerId;

                // Ако движението е към тази зона и е вързано към този документ – НЕ го трием от rack_Movements
                $protect[] = "(LOCATE('|{$zoneId}|', #zoneList) AND LOCATE('|{$containerId}|', #documents))";
            }

            if (countR($protect)) {
                $deleteWhere .= " AND NOT (" . implode(" OR ", $protect) . ")";
            }

            rack_Movements::delete($deleteWhere);

            Mode::pop('movementDeleteByCron');
        }

        // Изтриване и на прекалено старите архивирани движения
        if($olderThan = rack_Setup::get('DELETE_ARCHIVED_MOVEMENTS')){
            $createdBefore = dt::addSecs(-1 * $olderThan);
            rack_OldMovements::delete("#createdOn <= '{$createdBefore}'");
            rack_Logs::delete("#createdOn <= '{$createdBefore}'");
        }

        // Зоните с поне едно останало движение - с едно обхождане, а не с пълно сканиране за всяка зона
        $usedZoneIds = array();
        $omQuery = rack_OldMovements::getQuery();
        $omQuery->where("#zoneList IS NOT NULL AND #zoneList != ''");
        $omQuery->groupBy('zoneList');
        $omQuery->show('zoneList');
        while($omRec = $omQuery->fetch()){
            $usedZoneIds += keylist::toArray($omRec->zoneList);
        }

        $Zones = cls::get('rack_Zones');
        $saveZones = array();
        $zQuery = $Zones->getQuery();
        while($zRec = $zQuery->fetch()){
            $zRec->isUsed = isset($usedZoneIds[$zRec->id]) ? 'yes' : 'no';
            $saveZones[$zRec->id] = $zRec;
        }

        if(countR($saveZones)){
            $Zones->saveArray($saveZones, 'id,isUsed');
        }
    }
    
    
    /**
     * Изтриване на затворени палети
     * 
     * @param datetime $olderThan
     * @return void
     */
    private function deleteClosedPallets($olderThan)
    {
        if(empty($olderThan)) return;
        
        $closedBefore = dt::addSecs(-1 * $olderThan);
        
        // Кои палети са затворени преди указаното време
        $pQuery = rack_Pallets::getQuery();
        $pQuery->where("#state = 'closed'");
        $pQuery->where("#closedOn <= '{$closedBefore}'");
        $pQuery->show('id,storeId,productId');
        $allPalletsRecs = $pQuery->fetchAll();

        $palletsToDelete = arr::extractValuesFromArray($allPalletsRecs, 'id');
        if(!countR($palletsToDelete)) return;


        // От тези палети, кои от тях все още участват в движения
        $query = rack_Movements::getQuery();
        $query->in('palletId', $palletsToDelete);
        $query->show('palletId, productId,storeId');

        $palletsInMovements = arr::extractValuesFromArray($query->fetchAll(), 'palletId');
        $palletsLeftToDelete = array_diff_key($palletsToDelete, $palletsInMovements);

        // Всички стари палети
        foreach ($allPalletsRecs as $palletRec) {

            // Изтриват се тези палети, към които вече няма движения
            if(array_key_exists($palletRec->id, $palletsLeftToDelete)){
                rack_Pallets::delete($palletRec->id);
                rack_Pallets::recalc($palletRec->productId, $palletRec->storeId);
            }
        }
    }
    
    
    /**
     * Изтриване на стари движения по разписание
     */
    public function cron_DeleteOldMovementsAndPallets()
    {
        // Изтриване на старите движения
        $this->deleteOldMovements();
        
        // Изтриване на затворените палети
        $palletsOlderThan = rack_Pallets::DELETE_CLOSED_PALLETS_OLDER_THAN;
        $this->deleteClosedPallets($palletsOlderThan);
    }


    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Mvc $mvc
     * @param stdClass $row Това ще се покаже
     * @param stdClass $rec Това е записа в машинно представяне
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        core_RowToolbar::createIfNotExists($row->_rowTools);
        $row->rightColBtns = '';
        $additional = Request::get('additional', 'varchar');

        if ($mvc->haveRightFor('load', $rec)) {
            $loadUrl = array($mvc, 'toggle', 'moveId' => $rec->id, 'type' => 'load', 'additional' => $additional, 'ret_url' => true);

            if(isset($fields['-inline']) && !isset($fields['-inline-single'])){
                unset($loadUrl['ret_url']);
                $loadUrl = toUrl($loadUrl, 'local');
                $row->leftColBtns = ht::createFnBtn('Запазване', '', null, array('id' => "ajLoad{$rec->id}", 'class' => 'toggle-movement', 'data-url' => $loadUrl, 'title' => 'Запазване на движението', 'ef_icon' => 'img/16/checkbox_no.png', 'data-moveid' => $rec->id));
            } else {
                $img = ht::createImg(array('src' => sbf('img/16/checkbox_no.png', '')));
                $row->leftColBtns = ht::createLink($img, $loadUrl, false, 'title=Запазване на движението');
            }
        }

        if ($mvc->haveRightFor('unload', $rec)) {
            $unloadUrl = array($mvc, 'toggle', 'moveId' => $rec->id, 'type' => 'unload', 'additional' => $additional, 'ret_url' => true);
            $row->_rowTools->addLink('Отказване', $unloadUrl, 'ef_icon=img/16/checked.png,title=Отказване на движението');
        }

        $isDifferentWarning = isset($rec->workerId) && $rec->workerId != core_Users::getCurrent();
        $startWarning = $isDifferentWarning  ? 'Сигурни ли сте, че искате да започнете движение от друг потребител|*?' : null;
        $returnWarning = $isDifferentWarning  ? 'Сигурни ли сте, че искате да върнете движение от друг потребител|*?' : 'Наистина ли искате да върнете движението|*?';
        $doneWarning = $isDifferentWarning  ? 'Сигурни ли сте, че искате да приключите движение от друг потребител|*?' : null;

        if ($mvc->haveRightFor('start', $rec)) {
            $startUrl = array($mvc, 'toggle', 'moveId' => $rec->id, 'type' => 'start', 'additional' => $additional, 'ret_url' => true);
            $row->_rowTools->addLink('Започване', $startUrl, array('warning' => $startWarning, 'id' => "start{$rec->id}", 'ef_icon' => 'img/16/control_play.png', 'title' => 'Започване на движението'));

            if(isset($fields['-inline']) && !isset($fields['-inline-single'])){
                unset($startUrl['ret_url']);
                $startUrl = toUrl($startUrl, 'local');
                $row->rightColBtns = ht::createFnBtn('Започване', '', $startWarning, array('id' => "ajStart{$rec->id}", 'class' => 'toggle-movement', 'data-url' => $startUrl, 'title' => 'Започване на движението', 'ef_icon' => 'img/16/control_play.png', 'data-moveid' => $rec->id));
            } else {
                $img = ht::createImg(array('src' => sbf('img/16/control_play.png', '')));
                $row->rightColBtns = ht::createLink($img, $startUrl, $startWarning, 'title=Започване на движението');
            }
        }

        if ($mvc->haveRightFor('done', $rec)) {
            $doneUrl = array($mvc, 'done', 'moveId' => $rec->id, 'additional' => $additional, 'ret_url' => true);
            if(isset($rec->_currentZoneId)){
                $doneUrl['currentZoneId'] = $rec->_currentZoneId;
            }

            $row->_rowTools->addLink('Приключване', $doneUrl, array('id' => "done{$rec->id}", 'warning' => $doneWarning, 'ef_icon' => 'img/16/gray-close.png', 'title' => 'Приключване на движението'));
            if(isset($fields['-inline']) && !isset($fields['-inline-single'])){
                unset($doneUrl['ret_url']);
                $doneUrl = toUrl($doneUrl, 'local');
                $row->rightColBtns .= ht::createFnBtn('Приключване', '', $doneWarning, array('id' => "ajDone{$rec->id}", 'class' => 'toggle-movement', 'data-url' => $doneUrl, 'title' => 'Приключване на движението', 'ef_icon' => 'img/16/gray-close.png', 'data-moveid' => $rec->id));
            } else {
                $img = ht::createImg(array('src' => sbf('img/16/gray-close.png', '')));
                $row->rightColBtns .= ht::createLink($img, $doneUrl, $doneWarning, 'title=Приключване на движението');
            }
        }

        if ($mvc->haveRightFor('reject', $rec)) {
            $row->_rowTools->addLink('Връщане', array($mvc, 'toggle', 'moveId' => $rec->id, 'type' => 'reject', 'ret_url' => true), array('warning' => $returnWarning, 'id' => "return{$rec->id}", 'ef_icon' => 'img/16/red-back.png', 'title' => 'Връщане на движението'));
        }

        if(rack_Logs::haveRightFor('list')){
            $row->_rowTools->addLink('Логове', array('rack_Logs', 'list', "movementId" => $rec->id), 'ef_icon=img/16/clock_history.png,title=Логове на потребителските действия с движението');
        }

        if($rec->state == 'closed' && rack_Movements::haveRightFor('add')){
            $zonesArr = @json_decode($rec->zones, true);
            if(is_array($zonesArr) && is_array($zonesArr['quantity'] ?? null)){
                array_walk($zonesArr['quantity'], function(&$a) {$a *= -1;});
                $ZoneType = core_Type::getByName('table(columns=zone|quantity,captions=Зона|Количество)');
                $zonesDefault = $ZoneType->fromVerbal($zonesArr);
                $correctUrl = array('rack_Movements', 'add', 'productId' => $rec->productId, 'batch' => $rec->batch, 'packagingId' => $rec->packagingId, 'defaultZones' => $zonesDefault, 'ret_url' => true);
                $row->_rowTools->addLink('Корекция', $correctUrl, 'ef_icon=img/16/red-back.png,title=Създаване на обратно движение');
            }
        }

        if(isset($rec->palletId) && empty($rec->batch)){
            $rec->batch = rack_Pallets::fetchField($rec->palletId, 'batch');
        }
    }


    /**
     * Какво количество има в движения към документа
     *
     * @param int $storeId       - ид на склад
     * @param int $productId     - ид на артикул
     * @param null|string $batch - партида
     * @param int $containerId   - ид на контейнер на документ
     * @return double|null
     */
    public static function getQuantitiesByContainerId($storeId, $productId, $batch = null, $containerId = null, $states = array())
    {
        $query = rack_Movements::getQuery();
        $query->where("#storeId = {$storeId} AND #productId = {$productId}");
        if(isset($containerId)){
            $query->where("LOCATE('|{$containerId}|', #documents)");
        } else {
            $query->where("#documents IS NULL OR #documents = ''");
        }

        if(countR($states)){
            $states = arr::make($states, true);
            $query->in("state", $states);
        }
        $query->XPR('totalQuantity', 'double', 'ROUND(SUM(#quantity), 4)');
        $batchDef = batch_Defs::getBatchDef($productId);
        if(!is_null($batch)){
            $query->where(array("#batch = '[#1#]'", $batch));
        } elseif($batchDef){
            $query->where("#batch = ''");
        }
        $rec = $query->fetch();

        return is_object($rec) ? $rec->totalQuantity : null;
    }


    /**
     * Коя е препоръчителната позиция на която да се палетира артикула
     *
     * @param int $productId
     * @param int $storeId
     * @return string|null
     */
    private static function getRecommendedPosition($productId, $storeId)
    {
        // Гледа се избраната стратегия за склада/системата
        $palletBestPositionStrategy =  store_Stores::fetchField($storeId, 'palletBestPositionStrategy');
        $palletBestPositionStrategy = empty($palletBestPositionStrategy) ? rack_Setup::get('POSITION_TO_STRATEGY') : $palletBestPositionStrategy;
        $lastPosition = rack_Pallets::getLastPalletPosition($productId, $storeId, 'up');

        // Ако е най-добрата позиция - нея
        if($palletBestPositionStrategy == 'bestPos') return rack_Pallets::getBestPos($productId, $storeId, $lastPosition);

        // Ако е последната, на която е палетирана - нея
        if($palletBestPositionStrategy == 'lastUp') return $lastPosition;

        return null;
    }


    /**
     * Преди рендиране на таблицата
     */
    protected static function on_BeforeRenderListTable($mvc, &$tpl, $data)
    {
        $data->listTableMvc->setField('createdOn', 'tdClass=small');
        $data->listTableMvc->setField('createdBy', 'tdClass=small');
        $data->listTableMvc->setField('modifiedOn', 'tdClass=small');
        $data->listTableMvc->setField('modifiedBy', 'tdClass=small');
    }


    /**
     * Реализация по подразбиране на метода getDeleteUrl()
     *
     * @param core_Mvc $mvc
     * @param array    $deleteUrl
     * @param stdClass $rec
     */
    public static function on_AfterGetDeleteUrl($mvc, &$deleteUrl, $rec)
    {
        // Ако сме в терминала се добавя котвата до която да се скролне
        if(is_array($deleteUrl) && countR($deleteUrl)){
            if(Request::get('terminal') && isset($rec->_currentZoneId)) {
                $retUrl = getCurrentUrl();
                $retUrl["#"] = "zone{$rec->_currentZoneId}";
                $deleteUrl['ret_url'] = $retUrl;
            }
        }
    }


    /**
     * Реализация по подразбиране на метода getEditUrl()
     *
     * @param core_Mvc $mvc
     * @param array    $editUrl
     * @param stdClass $rec
     */
    public static function on_AfterGetEditUrl($mvc, &$editUrl, $rec)
    {
        // Ако сме в терминала се добавя котвата до която да се скролне
        if(is_array($editUrl) && countR($editUrl)){
            if(Request::get('terminal') && isset($rec->_currentZoneId)) {
                $retUrl = getCurrentUrl();
                $retUrl["#"] = "zone{$rec->_currentZoneId}";
                $editUrl['ret_url'] = $retUrl;
            }
        }
    }
}
