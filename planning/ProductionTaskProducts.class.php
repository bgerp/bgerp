<?php


/**
 * Клас 'planning_ProductionTaskProducts'
 *
 * Артикули към производствените операции
 *
 * @category  bgerp
 * @package   planning
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class planning_ProductionTaskProducts extends core_Detail
{
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Артикул';
    
    
    /**
     * Заглавие
     */
    public $title = 'Детайл на производствените операции';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'type,productId,plannedQuantity=Количества->План.,limit=Количества->Макс.,totalQuantity=Количества->Изп.,packagingId=Количества->Мярка,totalWeight=Количества->Тегло,netWeight=Количества->Нето (ед.),tareWeight=Количества->Тара (ед.),storeId,indTime=Норма->Ед.,totalTime=Норма->Общо,modified=Промяна';
    
    
    /**
     * Кои полета от листовия изглед да се скриват ако няма записи в тях
     */
    public $hideListFieldsIfEmpty = 'indTime,totalTime,totalWeight,limit,storeId,netWeight,tareWeight';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_RowTools2, plg_AlignDecimals2, cat_plg_LogPackUsage, planning_plg_ReplaceProducts, plg_SaveAndNew, plg_Modified, plg_Created, planning_Wrapper,plg_State2';
    
    
    /**
     * Кой има право да променя?
     */
    public $canEdit = 'task, ceo';
    
    
    /**
     * Кой има право да променя взаимно заменяемите артикули?
     */
    public $canReplaceproduct = 'task, ceo';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'task, ceo';
    
    
    /**
     * Кой има право да добавя артикули към активна операция?
     */
    public $canAddtoactive = 'task, ceo';
    
    
    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'task, ceo';


    /**
     * Кой има право да променя системните данни?
     */
    public $canEditsysdata = 'task, ceo';


    /**
     * Кой има право да променя системните данни?
     */
    public $canDeletesysdata = 'task, ceo';


    /**
     * Кой може да го изтрие?
     */
    public $canList = 'debug';
    
    
    /**
     * Име на поле от модела, външен ключ към мастър записа
     */
    public $masterKey = 'taskId';
    
    
    /**
     * Активен таб на менюто
     */
    public $currentTab = 'Операции';
    
    
    /**
     * Полета, които при клониране да не са попълнени
     *
     * @see plg_Clone
     */
    public $fieldsNotToClone = 'totalQuantity,totalTime';


    /**
     * На кои операции трябва да се преизчисли нормата на детайлите
     */
    protected $recalcProducedDetailIndTime = array();


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('taskId', 'key(mvc=planning_Tasks)', 'input=hidden,silent,mandatory,caption=Операция');
        $this->FLD('type', 'enum(input=Влагане,waste=Отпадък,production=Произвеждане)', 'caption=Операция,remember,silent,input=hidden');
        $this->FLD('productId', 'key2(mvc=cat_Products,select=name,selectSourceArr=cat_Products::getProductOptions,allowEmpty,maxSuggestions=10,forceAjax,titleFld=name)', 'class=w100,silent,mandatory,caption=Артикул,removeAndRefreshForm=packagingId|limit|indTime|netWeight|tareWeight,tdClass=productCell leftCol wrap');
        $this->FLD('packagingId', 'key(mvc=cat_UoM,select=shortName)', 'mandatory,caption=Пр. единица,tdClass=small-field nowrap,silent,removeAndRefreshForm');
        $this->FLD('plannedQuantity', 'double(smartRound,Min=0)', 'mandatory,caption=Планирано к-во');
        $this->FLD('storeId', 'key(mvc=store_Stores,select=name,allowEmpty)', 'caption=Склад');
        $this->FLD('quantityInPack', 'double', 'mandatory,input=none');
        $this->FLD('totalQuantity', 'double(smartRound)', 'caption=Количество->Изпълнено,input=none,notNull');
        $this->FLD('limit', 'double(min=0,smartRound)', 'caption=Макс. к-во,input=none');
        $this->FLD('indTime', 'planning_type_ProductionRate', 'caption=Норма');
        $this->FLD('netWeight', 'cat_type_Weight(smartRound=no)', 'caption=Опаковка->Нето,input=none');
        $this->FLD('tareWeight', 'cat_type_Weight(smartRound=no)', 'caption=Опаковка->Тара,input=none');
        $this->FLD('totalTime', 'time(noSmart)', 'caption=Норма->Общо,input=none');
        $this->FLD('totalWeight', 'cat_type_Weight(smartRound=no)', 'caption=Общо тегло,input=none');

        $this->setDbUnique('taskId,productId');
        $this->setDbIndex('productId');
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        $form->setDefault('type', 'input');
        $masterRec = planning_Tasks::fetch($data->masterId);
        
        // Ако има тип
        if (isset($rec->type)) {
            $meta = ($rec->type == 'input') ? 'canConvert' : (($rec->type == 'waste') ? 'canStore,canConvert' : 'canManifacture');
            $onlyInGroups = ($rec->type == 'waste') ? cat_Groups::getKeylistBySysIds('waste') : null;
            $form->setFieldTypeParams('productId', array('hasProperties' => $meta, 'groups' => $onlyInGroups));
        }
        
        if (isset($rec->productId)) {
            $packs = cat_Products::getPacks($rec->productId, $rec->packagingId ?? null);
            $productInfo = cat_Products::getProductInfo($rec->productId);
            if (!empty($rec->id) && !empty($rec->packagingId) && !isset($packs[$rec->packagingId])) {
                // След замяна редът може да е запазил производна мярка от предишния артикул.
                $saved = $mvc->fetch($rec->id, 'productId,packagingId');
                if ($saved && $saved->productId == $rec->productId && $saved->packagingId == $rec->packagingId
                    && self::getMeasureQuantity($rec->packagingId, $productInfo->productRec->measureId ?? null) !== null) {
                    $packs[$rec->packagingId] = cat_UoM::getTitleById($rec->packagingId, false);
                }
            }
            $form->setOptions('packagingId', $packs);
            $form->setDefault('packagingId', key($packs));
            
            if (!isset($productInfo->meta['canStore'])) {
                $form->setField('storeId', 'input=none');

                if ($rec->type == 'input') {
                    $form->setField('limit', 'input');
                    if (isset($masterRec->assetId)) {
                        
                        // Задаване на дефолтен лимит ако има
                        $normRec = planning_AssetResources::getNormRec($masterRec->assetId, $rec->productId);
                        if (is_object($normRec)) {
                            $form->setDefault('limit', $normRec->limit);
                            $form->setDefault('indTime', $normRec->indTime);
                            $form->setField('indTime', 'mandatory');
                        }
                    }
                }
            } else {
                if($rec->type == 'production'){
                    $uomVerbal = cat_UoM::getSmartName($rec->packagingId, 1);
                    $unit = "|за|* {$uomVerbal}";
                    $form->setField('netWeight', "input,unit={$unit}");
                    $form->setField('tareWeight', "input,unit={$unit}");
                }

                if(empty($rec->id)){
                    $form->setDefault('storeId', $masterRec->storeId);
                }
            }

            // Поле за бързо добавяне на прогрес, ако може
            if (empty($rec->id) && $rec->type != 'waste' && planning_ProductionTaskDetails::haveRightFor('add', (object) array('taskId' => $masterRec->id))) {
                $caption = ($rec->type == 'input') ? 'Бърз Прогрес (на момента)->Вложено' : 'Бърз Прогрес (на момента)->Произведено';
                $form->FLD('inputedQuantity', 'double(Min=0)', "caption={$caption},after=indTime");
                $employees = !empty($masterRec->employees) ? planning_Hr::getPersonsCodesArr($masterRec->employees) : planning_Hr::getByFolderId($masterRec->folderId);
                if (countR($employees)) {
                    $form->FLD('employees', 'keylist(mvc=crm_Persons,select=id,select2MinItems=0)', 'caption=Бърз Прогрес (на момента)->Оператори,after=inputedQuantity');
                    $form->setSuggestions('employees', $employees);
                }
            }
            
            $shortUomId = cat_Products::fetchField($masterRec->productId, 'measureId');
            $shortUom = cat_UoM::getShortName($shortUomId);
            $unit = 'за|* ' . core_Type::getByName('double(smartRound)')->toVerbal($masterRec->plannedQuantity) . ' |' . $shortUom;
            $unit = str_replace('&nbsp;', ' ', $unit);
            $form->setField('plannedQuantity', array('unit' => $unit));
            
            if(isset($rec->id)){
                if(($data->action ?? null) != 'replaceproduct'){
                    $form->setReadOnly('productId');
                    if(planning_ProductionTaskDetails::fetchField("#taskId = {$masterRec->id} AND #productId = {$rec->productId} AND #type = '{$rec->type}'")){
                        $form->setReadOnly('packagingId');
                    }
                }
            }

            $form->setFieldTypeParams('indTime', array('measureId' => $rec->packagingId));
        } else {
            $form->setField('packagingId', 'input=none');
        }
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
            if ($rec->type == 'waste') {
                $selfValue = price_ListRules::getPrice(price_ListRules::PRICE_LIST_COST, $rec->productId);
                if (!isset($selfValue)) {
                    $form->setWarning('productId', 'Отпадъкът няма себестойност');
                }
            }
            
            $pInfo = cat_Products::getProductInfo($rec->productId);
            $packRec = $pInfo->packagings[$rec->packagingId] ?? null;
            $rec->quantityInPack = is_object($packRec) ? $packRec->quantity
                : (self::getMeasureQuantity($rec->packagingId ?? null, $pInfo->productRec->measureId ?? null) ?? 1);

            // Проверка дали артикула може да бъде избран
            $msg = $error = null;
            if (!self::canAddProductToTask($rec, $msg, $error)) {
                $method = ($error === true) ? 'setError' : 'setWarning';
                $form->{$method}('productId', $msg);
            }
            
            if (isset($rec->limit)) {
                if (($rec->plannedQuantity ?? 0) > $rec->limit) {
                    $form->setError('plannedQuantity,limit', 'Планираното количество е повече от зададения лимит');
                }

                if (($rec->inputedQuantity ?? 0) > $rec->limit) {
                    $caption = ($rec->type == 'input') ? 'Вложеното' : (($rec->type == 'waste') ? 'Отпадъкът' : 'Произведеното');
                    $form->setError('inputedQuantity,limit', "{$caption} е повече от зададения лимит");
                }
            }

            if(!empty($rec->inputedQuantity) && empty($rec->employees)){
                $form->setError('inputedQuantity,employees', 'При директно изпълнение, трябва да са посочени оператори');
            }

            $taskRec = planning_Tasks::fetch($rec->taskId);
            if(empty($rec->id) && $rec->productId == $taskRec->wasteProductId && $rec->type != 'waste'){
                $form->setError('productId', 'Артикулът е посочен като планиран отпадък');
            }

            if(!$form->gotErrors()){
                if (!empty($rec->inputedQuantity) && !empty($rec->indTime)){
                    $rec->norm = $rec->indTime;
                }
            }
        }
    }
    
    
    /**
     * Връща количеството в базова мярка за съвместима мерна единица без опаковка на артикула.
     *
     * @return float|int|null
     */
    private static function getMeasureQuantity($packagingId, $measureId)
    {
        if (!$packagingId || !$measureId) {
            return null;
        }
        if ($packagingId == $measureId) {
            return 1;
        }

        $from = cat_UoM::fetch($packagingId);
        $to = cat_UoM::fetch($measureId);
        if (($from->type ?? null) != 'uom' || ($to->type ?? null) != 'uom'
            || ($from->baseUnitRatio ?? 0) <= 0 || ($to->baseUnitRatio ?? 0) <= 0) {
            return null;
        }

        return cat_UoM::convertValue(1, $packagingId, $measureId) ?: null;
    }


    /**
     * Подготвя детайла
     */
    public function prepareDetail_($data)
    {
        $data->TabCaption = 'Планиране';
        if(static::fetchField("#taskId = {$data->masterId} AND #type = 'waste' AND #plannedQuantity IS NULL")){
            $data->TabCaption = ht::createHint($data->TabCaption, 'Планираното к-во на отпадъка не може да бъде изчислено|*!', 'warning');
        }
        $data->Tab = 'top';
        
        parent::prepareDetail_($data);
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $row->productId = cat_Products::getAutoProductDesc($rec->productId, null, 'short', 'internal');
        if($rec->state != 'closed'){
            $row->ROW_ATTR['class'] = ($rec->type == 'input') ? 'row-added' : (($rec->type == 'waste') ? 'row-removed' : 'state-active');
        } else {
            $row->type = ht::createHint($row->type, 'Артикулът е деактивиран да не се добавя повече от прогреса', 'warning');
        }

        deals_Helper::getPackInfo($row->packagingId, $rec->productId, $rec->packagingId, $rec->quantityInPack);
        if (isset($rec->storeId)) {
            $row->storeId = store_Stores::getHyperlink($rec->storeId, true);
        }

        if(isset($rec->indTime)){
            $row->indTime = core_Type::getByName("planning_type_ProductionRate(measureId={$rec->packagingId})")->toVerbal($rec->indTime);
        } else {
            $row->indTime = "<span class='quiet nowrap'>N/A</span>";
        }

        if (!planning_Setup::canSeeIndTime()) {
            if (isset($rec->indTime)) {
                $row->indTime = doc_plg_HidePrices::getBuriedElement();
            }
            if (isset($rec->totalTime)) {
                $row->totalTime = doc_plg_HidePrices::getBuriedElement();
            }
        }

        if(isset($rec->plannedQuantity)){
            $row->plannedQuantity = ht::styleNumber($row->plannedQuantity, $rec->plannedQuantity, 'green');
            if($rec->totalQuantity > $rec->plannedQuantity){
                $row->totalQuantity = "<span class='red'>{$row->totalQuantity}</span>";
                $row->totalQuantity = ht::createHint($row->totalQuantity, 'Изпълнено е повече от планираното', 'warning', false);
            }
        } else {
            $row->plannedQuantity = "<span class='quiet nowrap'>N/A</span>";
        }

        $row->modified = $mvc->getVerbal($rec, 'modifiedOn') . " " . tr('от') . " "  . crm_Profiles::createLink($rec->modifiedBy);
        $canStore = cat_Products::fetchField($rec->productId, 'canStore');
        if($rec->type == 'production' && $canStore == 'yes'){
            $row->type = tr('Субпродукт');
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if (($action == 'add' || $action == 'edit' || $action == 'delete') && isset($rec->taskId)) {
            $tRec = $mvc->Master->fetch($rec->taskId, 'state,isFinal,originId,timeClosed');
            if (in_array($tRec->state, array('active', 'waiting', 'wakeup', 'draft', 'pending'))) {
                if ($action == 'add') {
                    $requiredRoles = $mvc->getRequiredRoles('addtoactive', $rec);
                }
            } elseif($tRec->state == 'closed' && ($rec->type ?? null) == 'production'){
                $howLong = dt::addSecs(planning_Setup::get('TASK_PRODUCTION_PROGRESS_ALLOWED_AFTER_CLOSURE'), $tRec->timeClosed);
                if(dt::now() >= $howLong){
                    $requiredRoles = 'no_one';
                }
            } else {
                $requiredRoles = 'no_one';
            }
        }
        
        if ($action == 'delete' && isset($rec->taskId)) {
            if (planning_ProductionTaskDetails::fetchField("#taskId = {$rec->taskId} AND #state != 'rejected' AND #productId = {$rec->productId}")) {
                $requiredRoles = 'no_one';
            } elseif($rec->type == 'waste'){
                if(planning_Tasks::fetchField($rec->taskId, 'wasteProductId') == $rec->productId){
                    $requiredRoles = 'no_one';
                }
            }
        }

        if($action == 'changestate' && isset($rec->taskId)){
            if($mvc->haveRightFor('delete', $rec) && isset($rec->taskId)){
                $requiredRoles = 'no_one';
            }
        }
        
        if($action == 'replaceproduct' && isset($rec)){
            if($rec->type == 'production' || planning_ProductionTaskDetails::fetchField("#taskId = {$rec->taskId} AND #productId = {$rec->productId}")){
                $requiredRoles = 'no_one';
            }
        }
    }
    
    
    /**
     * Обновяване на изпълненото количество
     *
     * @param int    $taskId    - ид на задача
     * @param int    $productId - ид на артикул
     * @param string $type      - вид на действието
     *
     * @return void
     */
    public static function updateTotalQuantity($taskId, $productId, $type)
    {
        $rec = self::fetch("#taskId = {$taskId} AND #productId = {$productId} AND #type = '{$type}'");
        if (empty($rec) || ($rec->type == 'production' && empty($rec->plannedQuantity))) return;

        $updateFields = 'totalQuantity';
        if(isset($rec->indTime)){
            $updateFields .= ',totalTime';
        }

        $rec->totalQuantity = $rec->totalTime = $rec->totalWeight = 0;
        $query = planning_ProductionTaskDetails::getQuery();
        $query->where("#taskId = {$taskId} AND #productId = {$productId} AND #type = '{$type}' AND #state != 'rejected'");

        while ($dRec = $query->fetch()) {
            if(isset($rec->indTime)){
                $normInSecs = planning_type_ProductionRate::getInSecsByQuantity($dRec->norm, $dRec->quantity);
                $rec->totalTime += $normInSecs;
            }

            if($rec->type == 'production' && !empty($dRec->weight)){
                $rec->totalWeight += $dRec->weight;
                $updateFields .= ',totalWeight';
            }
            $rec->totalQuantity += $dRec->quantity;
        }

        self::save($rec, $updateFields);
    }
    
    
    /**
     * Намира всички допустими артикули от дадения тип за една операция
     *
     * @param int         $taskId
     * @param string      $type
     * @param mixed $inputType
     *
     * @return array
     */
    public static function getOptionsByType($taskId, $type, $inputType = null)
    {
        $taskRec = planning_Tasks::fetchRec($taskId);
        $usedProducts = $options = array();
        expect(in_array($type, array('input', 'waste', 'production', 'scrap')));
        $now = dt::now();
        $horizon1 = dt::addSecs(planning_Setup::get('TASK_PROGRESS_ALLOWED_AFTER_CLOSURE'), $taskRec->timeClosed);
        $horizon2 = dt::addSecs(planning_Setup::get('TASK_PRODUCTION_PROGRESS_ALLOWED_AFTER_CLOSURE'), $taskRec->timeClosed);
        $mainProductId = ($taskRec->isFinal == 'yes') ? planning_Jobs::fetchField("#containerId = {$taskRec->originId}", 'productId') : $taskRec->productId;

        if ($type == 'production' && $taskRec->isFinal != 'yes') {
            if($taskRec->state != 'closed' || $now <= $horizon1){
                $options[$taskRec->productId] = cat_Products::getTitleById($taskRec->productId, false);
            }
        }

        if($type == 'scrap'){
            $query = planning_ProductionTaskDetails::getQuery();
            $query->where("#taskId = {$taskId} AND #state != 'rejected'");
            $query->show('serial,productId');
            $query->where("#type = 'production'");
            while ($rec = $query->fetch()) {
                if($taskRec->state == 'closed' && $now >= $horizon1 && $rec->productId == $mainProductId) continue;

                $options[$rec->serial] = cls::get('planning_ProductionTaskDetails')->getVerbal($rec, 'serial');
            }

        } else {
            $query = self::getQuery();
            $query->where("#taskId = {$taskId} AND #state != 'closed'");
            $query->where("#type = '{$type}'");
            if(isset($inputType)){
                if($inputType == 'subProducts'){
                    $expectProductId = $taskRec->isFinal == 'yes' ? planning_Jobs::fetchField("#containerId = {$taskRec->originId}", 'productId') : $taskRec->productId;
                    $query->where("#productId != {$expectProductId}");
                    unset($options[$taskRec->productId]);
                } elseif($inputType != 'actions'){
                    $query->EXT('canStore', 'cat_Products', "externalName=canStore,externalKey=productId");
                    if($inputType == 'materials'){
                        $query->where("#canStore = 'yes'");
                    } else {
                        $query->where("#canStore = 'no' AND #indTime IS NULL");
                    }
                } else {
                    $query->where("#indTime IS NOT NULL");
                }
            }

            while ($rec = $query->fetch()) {
                if($taskRec->state == 'closed' && $type == 'production'){
                    if(empty($rec->plannedQuantity)){
                        if($now >= $horizon1) continue;
                    } elseif($now >= $horizon2) continue;
                }
                $options[$rec->productId] = cat_Products::getTitleById($rec->productId, false);
                $usedProducts[$rec->productId] = $rec->productId;
            }

            // Ако има избрано оборудване
            if ($type == 'input' && (is_null($inputType) || $inputType == 'actions')) {
                if (!empty($taskRec->assetId)) {
                    $norms = planning_AssetResourcesNorms::getNormOptions($taskRec->assetId, $usedProducts);
                    if (countR($norms)) {
                        $options += $norms;
                    }
                }
            }
        }

        return $options;
    }
    
    
    /**
     * Информация за артикула в операцията
     *
     * @param mixed    $taskId    - ид или запис на операция
     * @param int      $productId - ид на артикул
     * @param string   $type      - вид на действието
     * @param int|NULL $assetId   - конкретно оборудване
     *
     * @return stdClass|false
     *                  o productId       - ид на артикула
     *                  o measureId       - основна мярка на артикула
     *                  o packagingId     - ид на опаковката
     *                  o quantityInPack  - к-во в опаковката
     *                  o plannedQuantity - планирано к-во
     *                  o totalQuantity   - изпълнено к-во
     *                  o producedQuantity - произведено к-во
     *                  o scrappedQuantity - бракувано к-во
     *                  o indTime         - норма
     *                  o limit           - лимит, ако има
     */
    public static function getInfo($taskId, $productId, $type, $assetId = null)
    {
        expect(in_array($type, array('input', 'waste', 'production', 'scrap')), $type);

        if($type == 'scrap') return static::getInfo($taskId, $productId, 'production', $assetId);

        // Ако артикула е същия като от операцията, връща се оттам
        $taskRec = planning_Tasks::fetchRec($taskId, 'totalQuantity,assetId,productId,indTime,labelPackagingId,plannedQuantity,measureId,quantityInPack,isFinal,originId,producedQuantity,scrappedQuantity');
        if($type == 'production'){

            // Ако ПО е финална и артикула за производство е този от заданието - взимат се неговите данни
            $compareTaskProductId = $taskRec->productId;
            if($taskRec->isFinal == 'yes'){
                $compareTaskProductId = planning_Jobs::fetchField("#containerId = {$taskRec->originId}", 'productId');
            }

            if ($compareTaskProductId == $productId) {
                $taskRec->packagingId = $taskRec->measureId;

                return static::normalizeInfo($taskRec, $productId);
            }
        }

        // Ако има запис в артикули за него, връща се оттам
        $query = self::getQuery();
        $query->where("#taskId = {$taskRec->id} AND #productId = {$productId} AND #type = '{$type}'");
        $query->show('productId,indTime,packagingId,quantityInPack,plannedQuantity,totalQuantity,limit,netWeight,tareWeight');
        if ($rec = $query->fetch()) return static::normalizeInfo($rec, $productId);

        if (isset($assetId)) {
            $normRec = planning_AssetResources::getNormRec($assetId, $productId);
            if(!empty($normRec)) return static::normalizeInfo($normRec, $productId);
        }
        
        return false;
    }


    /**
     * Допълва информацията за артикул в операция до общия договор на getInfo().
     *
     * @param stdClass $rec
     * @param int      $productId
     *
     * @return stdClass
     */
    private static function normalizeInfo($rec, $productId)
    {
        $measureId = $rec->measureId ?? cat_Products::fetchField($productId, 'measureId');
        $defaults = array(
            'productId' => $productId,
            'measureId' => $measureId,
            'packagingId' => $measureId,
            'quantityInPack' => 1,
            'plannedQuantity' => 0,
            'totalQuantity' => 0,
            'producedQuantity' => 0,
            'scrappedQuantity' => 0,
            'indTime' => null,
            'limit' => null,
            'netWeight' => null,
            'tareWeight' => null,
        );

        foreach ($defaults as $name => $value) {
            if (!isset($rec->{$name})) {
                $rec->{$name} = $value;
            }
        }

        return $rec;
    }
    
    
    /**
     * Изпълнява се след създаване на нов запис
     */
    protected static function on_AfterCreate($mvc, $rec)
    {
        if (!empty($rec->inputedQuantity)) {
            $dRec = (object) array('taskId' => $rec->taskId, 'productId' => $rec->productId, 'type' => $rec->type, 'quantity' => $rec->inputedQuantity, 'employees' => $rec->employees, 'norm' => $rec->norm ?? null);
            planning_ProductionTaskDetails::save($dRec);
        }
    }
    
    
    /**
     * Извиква се след подготовката на toolbar-а за табличния изглед
     */
    protected static function on_AfterPrepareListToolbar($mvc, &$data)
    {
        // Документа не може да се създава  в нова нишка, ако е възоснова на друг
        $data->toolbar->removeBtn('btnAdd');
        foreach ($mvc->getAddRowTypes($data->masterId) as $type => $t) {
            $data->toolbar->addBtn($t['title'], array($mvc, 'add', 'taskId' => $data->masterId, 'type' => $type, 'ret_url' => true), false, "ef_icon = {$t['icon']},title={$t['hint']}");
        }
    }


    /**
     * Видовете артикули, които потребителят може да добави към операцията
     *
     * @param int $taskId
     *
     * @return array [type => ['title', 'hint', 'icon']]
     */
    private function getAddRowTypes($taskId)
    {
        $types = array(
            'production' => array('title' => 'За произвеждане', 'hint' => 'Добавяне на производим артикул', 'icon' => 'img/16/package.png', 'properties' => 'canManifacture'),
            'input' => array('title' => 'За влагане', 'hint' => 'Добавяне на вложим артикул', 'icon' => 'img/16/wooden-box.png', 'properties' => 'canConvert'),
            'waste' => array('title' => 'За отпадък', 'hint' => 'Добавяне на отпаден артикул', 'icon' => 'img/16/recycle.png', 'properties' => 'canStore,canConvert', 'groups' => 'waste'),
        );
        foreach ($types as $type => $t) {
            $groups = isset($t['groups']) ? cat_Groups::getKeylistBySysIds($t['groups']) : null;

            // Без подходящ артикул в каталога бутонът не се показва
            if (!$this->haveRightFor('add', (object) array('taskId' => $taskId, 'type' => $type))
                || !cat_Products::getByProperty($t['properties'], null, 1, $groups)) {
                unset($types[$type]);
            }
        }

        return $types;
    }


    /**
     * Вариантите за добавяне на артикул, както бутоните над таблицата
     *
     * @param int $masterId
     *
     * @return array
     */
    public function getCreateVariants_($masterId)
    {
        $res = array();
        foreach ($this->getAddRowTypes($masterId) as $type => $t) {
            $res[$type] = array('title' => $t['title'], 'params' => array('type' => $type));
        }

        return $res;
    }
    
    
    /**
     * Преди подготовка на заглавието на формата
     */
    protected static function on_BeforePrepareEditTitle($mvc, &$res, $data)
    {
        $data->singleTitle = ($data->form->rec->type == 'input') ? 'артикул за влагане' : (($data->form->rec->type == 'waste') ? 'отпадъчен артикул' : 'артикул за произвеждане');
    }


    /**
     * Помощна ф-я проверяваща може ли артикула да бъде избран
     *
     * @param $rec
     * @param $msg
     * @param $error
     * @return bool
     */
    private static function canAddProductToTask($rec, &$msg = null, &$error = null)
    {
        $taskRec = planning_Tasks::fetch($rec->taskId);

        // Ако има норма за артикула
        if (isset($taskRec->assetId)) {
            $normRec = planning_AssetResources::getNormRec($taskRec->assetId, $rec->productId);
            if (!empty($normRec->indTime)) {
                if ($rec->indTime != $normRec->indTime) {
                    $defaultIndTime = core_Type::getByName("planning_type_ProductionRate(measureId={$rec->packagingId})")->toVerbal($normRec->indTime);
                    $msg = "Нормата се различава от очакваната|* <b>{$defaultIndTime}</b>";
                    $error = false;
                    
                    return false;
                }
            }
        }
        
        return true;
    }
    
    
    /**
     * Извиква се преди рендирането на 'опаковката'
     */
    protected static function on_BeforeRenderListTable($mvc, &$tpl, $data)
    {
        if($data->masterData->rec->isFinal == 'yes' && countR($data->recs)){
            $jobProductId = planning_Jobs::fetchField("#containerId = {$data->masterData->rec->originId}", 'productId');
            $jobProductRecs = array_filter($data->recs, function($a) use ($jobProductId) {return $a->productId == $jobProductId;});
            $jobProductIdRecId = key($jobProductRecs);
            unset($data->rows[$jobProductIdRecId]);
        }

        $data->listTableMvc->setField('packagingId', 'smartCenter');
        $data->listTableMvc->setField('plannedQuantity', 'smartCenter');
        $data->listTableMvc->setField('totalQuantity', 'smartCenter');
        $data->listTableMvc->setField('indTime', 'smartCenter');
        $data->listTableMvc->setField('totalTime', 'smartCenter');
    }


    /**
     * Кой е основния производим артикул на операцията:
     * ако е финална е този от заданието, иначе е етапа от операцията
     *
     * @param int|stdClass $taskId
     * @param int $productId
     * @return bool
     */
    public static function isProduct4Task($taskId, $productId)
    {
        $taskRec = planning_Tasks::fetchRec($taskId);

        return ($taskRec->isFinal == 'yes') ? ($productId == planning_Jobs::fetchField("#containerId = {$taskRec->originId}", 'productId')) : ($productId == $taskRec->productId);
    }


    /**
     * Изпълнява се преди клониране
     */
    protected static function on_BeforeSaveClonedDetail($mvc, &$rec, $oldRec)
    {
        // При клониране да се пропуска прогнозния отпадъка посочен в операцията (той ще се запише при активиране)
        $newTaskRec = planning_Tasks::fetch($rec->taskId);
        if($rec->type == 'waste' && $rec->productId == $newTaskRec->wasteProductId) return false;
        if($rec->type == 'production' && empty($rec->plannedQuantity)){
            $rec->productId = planning_Jobs::fetchField("#containerId = {$newTaskRec->originId}", 'productId');
        }

        // Преизчисляване на планираните к-ва на базата на новото к-во в мастъра
        $oldTaskRec = planning_Tasks::fetch($oldRec->taskId);
        if($oldTaskRec->plannedQuantity != $newTaskRec->plannedQuantity){
            if(!empty($rec->plannedQuantity)){
                $q = $oldRec->plannedQuantity / $oldTaskRec->plannedQuantity;
                $round = cat_UoM::fetchField($rec->packagingId, 'round');
                $rec->plannedQuantity = round($q * $newTaskRec->plannedQuantity, $round);
            }
        }
    }


    /**
     * Преди запис
     */
    protected static function on_BeforeSave($mvc, &$id, $rec, $fields = null, $mode = null)
    {
        // Преди запис се помни, каква е била старата норма
        if(isset($rec->id)){
            $exRec = $mvc->fetch($rec->id, 'indTime');
            $rec->_exIndTime = $exRec->indTime;
        }
    }


    /**
     * Извиква се след успешен запис в модела
     */
    protected static function on_AfterSave(core_Mvc $mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        // Ако има прогрес и са сменени заработките, преизчисляват се на старите записи
        if (($rec->indTime ?? null) != ($rec->_exIndTime ?? null)) {
            if(planning_ProductionTaskDetails::count("#taskId = {$rec->taskId} AND #type = '{$rec->type}' AND #productId = {$rec->productId}")){
                $mvc->recalcProducedDetailIndTime[$rec->id] = (object)array('taskId' => $rec->taskId, 'type' => $rec->type, 'productId' => $rec->productId);
            }
        }
    }


    /**
     * Рутинни действия, които трябва да се изпълнят в момента преди терминиране на скрипта
     */
    public static function on_Shutdown($mvc)
    {
        if (countR($mvc->recalcProducedDetailIndTime)) {
            foreach ($mvc->recalcProducedDetailIndTime as $rec) {

                // На заопашените редове с променени норми им се преизчисляват заработките
                planning_ProductionTaskDetails::recalcIndTime($rec->taskId, $rec->type, $rec->productId);
                $typeVerbal = mb_strtolower($mvc->getFieldType('type')->toVerbal($rec->type));
                $productName = cat_Products::getTitleById($rec->productId);
                core_Statuses::newStatus("Нормата е променена. Преизчислени са заработките за|* {$typeVerbal} |на|* {$productName}!");
            }
        }
    }


    /**
     * Извлича информация за субпродуктите отчетени в нишката
     *
     * @param int $threadId          - ид на нишка
     * @param bool $subtractProduced - приспадане на вече заскладените количества
     * @return array $res            - масив с резултат за отпадъка
     */
    public static function getSubProductsArr($threadId, $subtractProduced = false)
    {
        $jobId = null;
        $res = $tasks = array();
        $firstDoc = doc_Threads::getFirstDocument($threadId);
        if(!$firstDoc) return $res;

        if($firstDoc->isInstanceOf('planning_Jobs')){
            $tasks = array_keys(planning_Tasks::getTasksByJob($firstDoc->that, 'active,wakeup,closed,stopped'));
            $jobId = $firstDoc->that;
        } elseif($firstDoc->isInstanceOf('planning_Tasks')) {
            $tasks = array($firstDoc->that);
            $jobId = planning_Jobs::fetchField("#containerId={$firstDoc->fetchField('originId')}", 'id');
        }
        if(!countR($tasks)) return $res;

        // Ако ще се приспадат произведените да се сумират
        $producedByStoreArr = $producedAll = array();
        if($subtractProduced){
            $threads = planning_Jobs::getJobLinkedThreads($jobId);
            $nQuery = planning_DirectProductionNote::getQuery();
            $nQuery->where("#state NOT IN ('rejected', 'draft')");
            $nQuery->in("threadId", $threads);
            while($nRec = $nQuery->fetch()) {
                $key = "{$nRec->productId}|{$nRec->packagingId}|{$nRec->storeId}";
                $producedByStoreArr[$key] = ($producedByStoreArr[$key] ?? 0) + $nRec->quantity;

                $keyAll = "{$nRec->productId}|{$nRec->packagingId}";
                $producedAll[$keyAll] = ($producedAll[$keyAll] ?? 0) + $nRec->quantity;
            }

            $dQuery = planning_DirectProductNoteDetails::getQuery();
            $dQuery->EXT('threadId', 'planning_DirectProductionNote', "externalName=threadId,externalKey=noteId");
            $dQuery->EXT('state', 'planning_DirectProductionNote', "externalName=state,externalKey=noteId");
            $dQuery->where("#state NOT IN ('rejected', 'draft') AND #type = 'subProduct'");
            $dQuery->in("threadId", $threads);
            while($dRec1 = $dQuery->fetch()) {
                $key = "{$dRec1->productId}|{$dRec1->packagingId}|{$dRec1->storeId}";
                $producedByStoreArr[$key] = ($producedByStoreArr[$key] ?? 0) + $dRec1->quantity;

                $keyAll = "{$dRec1->productId}|{$dRec1->packagingId}";
                $producedAll[$keyAll] = ($producedAll[$keyAll] ?? 0) + $dRec1->quantity;
            }
        }

        $dQuery = static::getQuery();
        $dQuery->EXT('canStore', 'cat_Products', "externalName=canStore,externalKey=productId");
        $dQuery->where("#type = 'production' AND #plannedQuantity != 0 AND #canStore = 'yes'");
        $dQuery->in('taskId', $tasks);

        while($dRec = $dQuery->fetch()){
            $key = $subtractProduced ? "{$dRec->productId}|{$dRec->packagingId}|{$dRec->storeId}": "{$dRec->productId}|{$dRec->packagingId}";
            if(!array_key_exists($key, $res)){
                $res[$key] = (object)array('packagingId' => $dRec->packagingId, 'quantityInPack' => $dRec->quantityInPack, 'productId' => $dRec->productId, 'productLink' => cat_Products::getHyperlink($dRec->productId), 'quantity' => 0);
                if($subtractProduced){
                    $res[$key]->storeId = $dRec->storeId;
                }
            }
            $res[$key]->quantity += $dRec->totalQuantity;
        }

        foreach ($res as $k => &$rec){
            if($subtractProduced){
                list($pId, $packId,) = explode('|', $k);

                // От всички произведени ще се приспаднат заскладените
                if(array_key_exists($k, $producedByStoreArr)){
                    $rec->quantity -= $producedByStoreArr[$k];
                } else {

                    if(array_key_exists("{$pId}|{$packId}", $producedAll)){
                        $rec->quantity -= $producedAll["{$pId}|{$packId}"];
                    }
                }

                if($rec->quantity <= 0){
                    unset($res[$k]);
                    continue;
                }
            }

            $rec->quantityVerbal = core_Type::getByName('double(smartRound)')->toVerbal($rec->quantity) . " " . cat_UoM::getSmartName($rec->packagingId, $rec->quantity);
        }

        return $res;
    }


    /**
     * Извлича информация за отпадъка отчетен в нишката
     *
     * @param int $threadId               - ид на нишка
     * @param null $totalWastePercent    - сметнатия процент на общия отпадък
     * @return array $res                 - масив с резултат за отпадъка
     */
    public static function getTotalWasteArr($threadId, &$totalWastePercent = null)
    {
        $producedNetWeight = null;
        $res = $tasks = array();
        $firstDoc = doc_Threads::getFirstDocument($threadId);
        if(!$firstDoc) return $res;

        $firstRec = $firstDoc->fetch();
        if($firstDoc->isInstanceOf('planning_Jobs')){
            $tasks = array_keys(planning_Tasks::getTasksByJob($firstDoc->that, 'active,wakeup,closed,stopped'));
            $netWeight = cat_Products::convertToUom($firstRec->productId, 'kg');
            if(!empty($netWeight)){
                $producedNetWeight = $firstRec->quantity * $netWeight;
            }
        } elseif($firstDoc->isInstanceOf('planning_Tasks')) {
            $tasks = array($firstDoc->that);
            $producedNetWeight = $firstRec->totalNetWeight;
            $jobRec = doc_Containers::getDocument($firstRec->originId)->fetch();
            if(empty($producedNetWeight)){
                $netWeight = cat_Products::convertToUom($jobRec->productId, 'kg');
                if(isset($netWeight)){
                    $producedNetWeight = $jobRec->quantity * $netWeight * $firstRec->progress;
                }
            }
        }

        if(!countR($tasks)) return $res;

        // За всеки от отчетените отпадъци
        $query = static::getQuery();
        $query->in('taskId', $tasks);
        $query->where("#type = 'waste' AND #totalQuantity != 0");
        while($rec = $query->fetch()){
            $key = "{$rec->productId}|{$rec->packagingId}";
            if(!array_key_exists($key, $res)){
                $res[$key] = (object)array('packagingId' => $rec->packagingId, 'quantityInPack' => $rec->quantityInPack, 'productId' => $rec->productId, 'productLink' => cat_Products::getHyperlink($rec->productId), 'quantity' => 0, 'class' => '');
            }
            $res[$key]->quantity += $rec->totalQuantity;
        }

        // Ако има отчетени отпадъци - се проверява дали всички имат нето тегло и се смята общ процент
        // на отпадъка спрямо подаденото тегло
        $totalKg = 0;
        if(countR($res)){
            foreach ($res as $r){
                $r->quantityVerbal = core_Type::getByName('double(smartRound)')->toVerbal($r->quantity) . " " . cat_UoM::getSmartName($r->packagingId, $r->quantity);
                if(isset($totalKg)){
                    if($singleNetWeight = cat_Products::convertToUom($r->productId, 'kg')){
                        $totalKg += $singleNetWeight * $r->quantity * $r->quantityInPack;
                    } else {
                        $totalKg = null;
                    }
                }
            }
        } else {
            $totalKg = null;
        }

        if(isset($totalKg)){
            $totalWastePercent = ($producedNetWeight) ? round($totalKg / $producedNetWeight, 2) : 1;
            $percentVerbal = core_Type::getByName('percent')->toVerbal($totalWastePercent);
            $percentVerbal = ($totalWastePercent >= 0.2) ? "<b class='red'>{$percentVerbal}</b>" : ($totalWastePercent >= 0.1 ? "<b style='color:darkorange'>{$percentVerbal}</b>" : $percentVerbal);
            $obj = (object)array('class' => 'wasteWeightPercent', 'productLink' => tr('Общ отпадък'), 'quantityVerbal' => $percentVerbal);
            $res = array('total' => $obj) + $res;
        }

        return $res;
    }
}
