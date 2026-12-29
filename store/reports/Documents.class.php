<?php


/**
 * Драйвер за складови документи
 *
 *
 * @category  bgerp
 * @package   store
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Логистика » Складови документи
 */
class store_reports_Documents extends frame2_driver_TableData
{
    /**
     * Кой може да избира драйвъра
     */
    public $canSelectDriver = 'ceo, store';
    
    
    /**
     * Полета за хеширане на таговете
     *
     * @see uiext_Labels
     *
     * @var string
     */
    protected $hashField = 'containerId';
    
    
    /**
     * Полета от таблицата за скриване, ако са празни
     *
     * @var int
     */
    protected $filterEmptyListFields = 'pallets,lineId';
    
    
    /**
     * Кои полета може да се променят от потребител споделен към справката, но нямащ права за нея
     */
    protected $changeableFields = 'storeId,documentType,horizon';
    
    
    /**
     * Кои полета от листовия изглед да може да се сортират
     *
     * @var int
     */
    protected $sortableListFields = 'stores,dueDate,folderId';
    
    
    /**
     * Добавя полетата на драйвера към Fieldset
     *
     * @param core_Fieldset $fieldset
     */
    public function addFields(core_Fieldset &$fieldset)
    {
        $fieldset->FLD('typeOfWorker', 'enum(stWorker=Складов работник,logWorker=Логистик)', 'caption=Тип потребител,removeAndRefreshForm,silent,after=title');

        $fieldset->FLD('storeId', 'key(mvc=store_Stores,select=name,allowEmpty)', 'caption=Склад,placeholderType=all,after=typeOfWorker');
        $fieldset->FLD('documentType', 'class(select=title)', 'caption=Документи,placeholderType=all,after=storeId');
        $fieldset->FLD('horizon', 'time', 'caption=Хоризонт,after=documentType');
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param frame2_driver_Proto $Driver   $Driver
     * @param embed_Manager       $Embedder
     * @param stdClass            $data
     */
    protected static function on_AfterPrepareEditForm(frame2_driver_Proto $Driver, embed_Manager $Embedder, &$data)
    {
        $form = &$data->form;

        $form->setDefault('typeOfWorker', 'stWorker');
        $cu = (!empty($form->rec->createdBy)) ? $form->rec->createdBy : core_Users::getCurrent();
        if (!haveRole('trans',$cu)){
            $form->setReadOnly('typeOfWorker');
        }

        $stores = self::getContableStores($form->rec);
        if (!countR($stores)) {
            // Създател без складове (напр. Аида) иначе не може да избере нито един склад
            $stores = self::getContableStores((object) array('typeOfWorker' => 'logWorker'));
        }
        $form->setOptions('storeId', array('' => '') + $stores);
        $documents = array('planning_ConsumptionNotes', 'planning_ReturnNotes', 'store_Transfers', 'store_ShipmentOrders', 'store_Receipts', 'planning_DirectProductionNote', 'store_ConsignmentProtocols');
        
        $docOptions = array();
        foreach ($documents as $className) {
            $classId = $className::getClassId();
            $docOptions[$classId] = core_Classes::getTitleById($classId, false);
        }
        $form->setOptions('documentType', array('' => '') + $docOptions);
    }
    
    
    /**
     * Връща складовете, в които може да контира потребителя
     *
     * @return array $res
     */
    public static function getContableStores($rec)
    {
        $res = array();
        $cu = (!empty($rec->createdBy)) ? $rec->createdBy : core_Users::getCurrent();
        
        $sQuery = store_Stores::getQuery();
        $sQuery->where("#state != 'rejected'");
        while ($sRec = $sQuery->fetch()) {
            if ($rec->typeOfWorker == 'stWorker' && bgerp_plg_FLB::canUse('store_Stores', $sRec, $cu)) {
                $res[$sRec->id] = store_Stores::getTitleById($sRec->id, false);
            }elseif ($rec->typeOfWorker == 'logWorker'){
                $res[$sRec->id] = store_Stores::getTitleById($sRec->id, false);
            }
        }
        
        return $res;
    }
    
    
    /**
     * Кои записи ще се показват в таблицата
     *
     * @param stdClass $rec
     * @param stdClass $data
     *
     * @return array
     */
    protected function prepareRecs($rec, &$data = null)
    {
        $recs = array();
        $storeIds = isset($rec->storeId) ? array($rec->storeId => $rec->storeId) : array_keys(self::getContableStores($rec));
        if (!countR($storeIds)) {
            
            return $recs;
        }
        $documentFld = ($rec->documentType) ? 'documentType' : 'document';
        $lineContainers = array();
        $documentCnt = 0;
        core_App::setTimeLimit(200);
        
        foreach (array('planning_ConsumptionNotes', 'planning_ReturnNotes') as $pDoc) {
            if (empty($rec->{$documentFld}) || ($rec->{$documentFld} == $pDoc::getClassId())) {
                $cQuery = $pDoc::getQuery();
                self::applyFilters($cQuery, $storeIds, $pDoc, $rec, 'deadline');
                $cQuery->show('containerId,storeId,deadline,folderId,createdOn,createdBy,modifiedOn');
                $cQuery->selectOnReplica();
                while ($cRec = $cQuery->fetch()) {
                    $recs[$cRec->containerId] = (object) array('containerId' => $cRec->containerId,
                        'stores' => array($cRec->storeId),
                        'dueDate' => $cRec->deadline,
                        'weight' => null,
                        'pallets' => null,
                        'linked' => array(),
                        'folderId' => $cRec->folderId,
                        'createdOn' => $cRec->createdOn,
                        'createdBy' => $cRec->createdBy,
                        'modifiedOn' => $cRec->modifiedOn,
                    );
                }
            }
        }
        
        foreach (array('store_ShipmentOrders', 'store_Receipts', 'store_Transfers', 'store_ConsignmentProtocols') as $pDoc) {
            if (empty($rec->{$documentFld}) || ($rec->{$documentFld} == $pDoc::getClassId())) {
                $Document = cls::get($pDoc);
                $deadlineFld = ($pDoc != 'store_ConsignmentProtocols') ? 'deliveryTime' : 'valior';
                $weightFld = $Document->totalWeightFieldName;
                
                $sQuery = $Document->getQuery();
                self::applyFilters($sQuery, $storeIds, $pDoc, $rec, $deadlineFld);
                $sQuery->selectOnReplica();

                $documentRecs = array();
                while ($sRec = $sQuery->fetch()) {
                    $documentRecs[$sRec->id] = $sRec;
                    if (!empty($sRec->lineId)) {
                        $lineContainers[$sRec->containerId] = $sRec->lineId;
                    }
                }

                // Лимитът се вдига според натрупаните документи, преди да се смятат теглата
                $documentCnt += countR($documentRecs);
                core_App::setTimeLimit(0.2 * $documentCnt, false, 200);

                // Теглата на всички документи от този тип с едно четене на детайлите им
                $weights = $this->getDocumentWeights($Document, $documentRecs);

                foreach ($documentRecs as $sRec) {
                    $stores = ($pDoc != 'store_Transfers') ? array($sRec->storeId) : array($sRec->fromStore, $sRec->toStore);
                    
                    setIfNot($sRec->{$weightFld}, $weights[$sRec->id] ?? null);
                    $sRec->{$weightFld} = ($sRec->weightInput) ? $sRec->weightInput : $sRec->{$weightFld};
                    
                    $recs[$sRec->containerId] = (object) array('containerId' => $sRec->containerId,
                        'stores' => $stores,
                        'dueDate' => $sRec->deliveryTime,
                        'weight' => $sRec->{$weightFld},
                        'pallets' => null, // @TODO
                        'linked' => array(),
                        'folderId' => $sRec->folderId,
                        'createdOn' => $sRec->createdOn,
                        'createdBy' => $sRec->createdBy,
                        'modifiedOn' => $sRec->modifiedOn,
                    );
                }
            }
        }
        
        if (empty($rec->{$documentFld}) || ($rec->{$documentFld} == planning_DirectProductionNote::getClassId())) {
            $pQuery = planning_DirectProductionNote::getQuery();
            self::applyFilters($pQuery, $storeIds, 'planning_DirectProductionNote', $rec, 'deadline');
            $pQuery->show('containerId,storeId,deadline,folderId,createdOn,createdBy,modifiedOn');
            $pQuery->selectOnReplica();

            while ($pRec = $pQuery->fetch()) {
                $recs[$pRec->containerId] = (object) array('containerId' => $pRec->containerId,
                    'stores' => array($pRec->storeId),
                    'dueDate' => $pRec->deadline,
                    'weight' => null,
                    'pallets' => null,
                    'linked' => array(),
                    'folderId' => $pRec->folderId,
                    'createdOn' => $pRec->createdOn,
                    'createdBy' => $pRec->createdBy,
                    'modifiedOn' => $pRec->modifiedOn,
                );
            }
        }

        // Свързаните документи на всички контейнери наведнъж
        $linkedArr = $this->getLinkedDocuments(array_keys($recs));
        $lineCids = $this->getLineContainers($lineContainers);

        foreach ($recs as $containerId => $obj) {
            $obj->linked = $linkedArr[$containerId] ?? array();

            if (isset($lineCids[$containerId])) {
                $lineCid = $lineCids[$containerId];
                $obj->linked[$lineCid] = $lineCid;
            }
        }

        $dueDateArr = $noDueDateArr = array();
        if (countR($recs)) {
            $dueDateArr = array_filter($recs, function ($a) {
                
                return !empty($a->dueDate);
            });
            $noDueDateArr = array_filter($recs, function ($a) {
                
                return empty($a->dueDate);
            });
            
            uasort($dueDateArr, function ($a, $b) {
                if ($a->dueDate === $b->dueDate) {
                    
                    return ($a->modifiedOn < $b->modifiedOn) ? -1 : 1;
                }
                
                return ($a->dueDate < $b->dueDate) ? -1 : 1;
            });
        }
        
        $recs = $dueDateArr + $noDueDateArr;
        
        return $recs;
    }
    
    
    /**
     * Бруто теглото на подадените документи
     *
     * Сумира само теглото - за разлика от getTotalTransportInfo(), който смята и обем, нето,
     * тара и логистични единици, а справката ги изхвърля
     *
     * @param core_Master $Document
     * @param array $documentRecs
     *
     * @return array - ид на документ => тегло
     */
    private function getDocumentWeights($Document, $documentRecs)
    {
        $res = array();
        if (!countR($documentRecs)) return $res;

        // Протоколите нямат основен детайл - теглото им се сумира от два, със своя логика
        if (empty($Document->mainDetail)) {
            foreach ($documentRecs as $id => $dRec) {
                $measures = $Document->getTotalTransportInfo($id);
                $res[$id] = $measures->weight;
            }

            return $res;
        }

        $Detail = cls::get($Document->mainDetail);
        $productFld = $Detail->productFld;
        $packagingFld = $Detail->packagingFld;
        $quantityFld = $Detail->quantityFld;
        $weightField = $Detail->weightField;

        $dQuery = $Detail->getQuery();
        $dQuery->in($Detail->masterKey, array_keys($documentRecs));
        $dQuery->show("{$Detail->masterKey},{$productFld},{$packagingFld},{$quantityFld},{$weightField}");
        $dQuery->selectOnReplica();

        $detailRecs = $productIds = array();
        while ($dRec = $dQuery->fetch()) {
            $detailRecs[] = $dRec;
            $productIds[$dRec->{$productFld}] = $dRec->{$productFld};
        }

        // Иначе всеки ред чете артикула си с отделна заявка
        $this->preloadProducts($productIds);

        $sums = array();
        foreach ($detailRecs as $dRec) {
            $masterId = $dRec->{$Detail->masterKey};
            if (!isset($documentRecs[$masterId])) continue;

            if (cat_Products::fetchField($dRec->{$productFld}, 'canStore') != 'yes') continue;

            // Както в store_plg_TransportDataDetail - на живо за чернова и заявка
            $masterState = $documentRecs[$masterId]->state;
            if (in_array($masterState, array('draft', 'pending'))) {
                $w = $Detail->getWeight($dRec->{$productFld}, $dRec->{$packagingFld}, $dRec->{$quantityFld}, $dRec->{$weightField});
            } else {
                $w = $dRec->{$weightField};
            }

            if (!array_key_exists($masterId, $sums)) {
                $sums[$masterId] = 0;
            }

            if (empty($dRec->{$quantityFld}) || (!empty($w) && !is_null($sums[$masterId]))) {
                $sums[$masterId] += $w;
            } else {
                $sums[$masterId] = null;
            }
        }

        foreach ($sums as $masterId => $sum) {
            $res[$masterId] = (!empty($sum)) ? $sum : null;
        }

        // Документите с отговорно пазене се смятат като за транспортната линия - може да се сумира с тях
        if ($Document instanceof store_DocumentMaster) {
            $pQuery = store_DocumentPackagingDetail::getQuery();
            $pQuery->where("#documentClassId = {$Document->getClassId()}");
            $pQuery->in('documentId', array_keys($documentRecs));
            $pQuery->show('documentId');
            $pQuery->groupBy('documentId');
            $pQuery->selectOnReplica();
            $weightFld = $Document->totalWeightFieldName ?? 'weight';
            while ($pRec = $pQuery->fetch()) {
                $dRec = $documentRecs[$pRec->documentId];

                // Записаното тегло е с предимство
                if (isset($dRec->{$weightFld})) continue;
                $res[$dRec->id] = $Document->getTotalTransportInfo($dRec)->weight;
            }
        }

        return $res;
    }


    /**
     * Зарежда артикулите в кеша на модела, за да не се четат един по един
     *
     * @param array $productIds
     *
     * @return void
     */
    private function preloadProducts($productIds)
    {
        if (!countR($productIds)) return;

        // Нарочно от основната база - кешът е общ за заявката и се ползва и след справката,
        // затова трябва да съдържа същото, което би върнал fetchRec() за всеки артикул
        $Products = cls::get('cat_Products');
        $pQuery = cat_Products::getQuery();
        $pQuery->in('id', $productIds);

        // Ключът е същият, който ползва core_Query::fetchAndCache()
        while ($pRec = $pQuery->fetch()) {
            $Products->_cachedRecords[$pRec->id . '|*'] = $pRec;
        }
    }


    /**
     * Свързаните документи на посочените контейнери
     *
     * @param array $containerIds
     *
     * @return array - ид на контейнер => (ид на свързан контейнер => същото)
     */
    private function getLinkedDocuments($containerIds)
    {
        $res = array();
        if (!countR($containerIds)) return $res;

        $cQuery = doc_Linked::getQuery();
        $cQuery->in('outVal', $containerIds);
        $cQuery->where("#outType = 'doc'");
        $cQuery->where("#inType = 'doc'");
        $cQuery->where("#state != 'rejected'");

        $cQuery->EXT('cState', 'doc_Containers', 'externalName=state,externalKey=inVal');
        $cQuery->where("#cState != 'rejected'");

        $cQuery->show('outVal,inVal');
        $cQuery->orderBy('createdOn', 'DESC');
        $cQuery->selectOnReplica();

        while ($cRec = $cQuery->fetch()) {
            $res[$cRec->outVal][$cRec->inVal] = $cRec->inVal;
        }

        return $res;
    }


    /**
     * Контейнерите на транспортните линии
     *
     * @param array $lineContainers - ид на контейнер => ид на линия
     *
     * @return array - ид на контейнер => ид на контейнера на линията
     */
    private function getLineContainers($lineContainers)
    {
        $res = array();
        if (!countR($lineContainers)) return $res;

        $lQuery = trans_Lines::getQuery();
        $lQuery->in('id', $lineContainers);
        $lQuery->show('id,containerId');
        $lQuery->selectOnReplica();

        $byLine = array();
        while ($lRec = $lQuery->fetch()) {
            $byLine[$lRec->id] = $lRec->containerId;
        }

        foreach ($lineContainers as $containerId => $lineId) {
            if (isset($byLine[$lineId])) {
                $res[$containerId] = $byLine[$lineId];
            }
        }

        return $res;
    }
    
    
    /**
     * Добавя филтър към зааявката на документите
     */
    protected function applyFilters(&$query, $storeIds, $mvc, $rec, $termDateField)
    {
        if ($mvc == 'store_Transfers') {
            $storeIds = implode(',', $storeIds);
            $query->where("#fromStore IN ({$storeIds}) OR #toStore IN ({$storeIds})");
        } else {
            $query->in('storeId', $storeIds);
        }
        $query->where("#state = 'pending'");
        
        if (!empty($rec->horizon)) {
            $horizon = dt::addSecs($rec->horizon, dt::today(), false);
            $query->setUnion("#{$termDateField} IS NOT NULL AND #{$termDateField} <= '{$horizon} 23:59:59'");
            $query->setUnion("#{$termDateField} IS NULL");
        }
    }
    
    
    /**
     * Вербализиране на редовете, които ще се показват на текущата страница в отчета
     *
     * @param stdClass $rec  - записа
     * @param stdClass $dRec - чистия запис
     *
     * @return stdClass $row - вербалния запис
     */
    protected function detailRecToVerbal($rec, &$dRec)
    {
        $row = new stdClass();
        
        $Document = doc_Containers::getDocument($dRec->containerId);
        $row->createdBy = crm_Profiles::createLink($dRec->createdBy);
        
        $handle = $Document->getHandle();
        $row->documentType = "#{$handle}";
        
        if (!Mode::isReadOnly()) {
            $singleUrl = $Document->getSingleUrlArray();
            if(core_Users::isPowerUser()){
                if (frame2_Reports::haveRightFor('single', $rec->id) && $rec->state != 'rejected') {
                    $singleUrl = $Document->getUrlWithAccess($Document->getInstance(), $Document->that);
                }
            }

            $row->documentType = ht::createLink("#{$handle}", $singleUrl, false, "ef_icon={$Document->getSingleIcon()}");
        }
        
        if (!Mode::isReadOnly()) {
            $row->ROW_ATTR['class'] = "state-{$Document->fetchField('state')}";
        }
        
        if (!empty($dRec->dueDate)) {
            $DeliveryDate = new DateTime($dRec->dueDate);
            $delYear = $DeliveryDate->format('Y');
            $curYear = date('Y');
            $mask = ($delYear == $curYear) ? 'd.M H:i' : 'd.M.y H:i';
            $row->dueDate = dt::mysql2verbal($dRec->dueDate, $mask);
        }
        
        $row->createdOn = core_Type::getByName('datetime(format=smartTime)')->toVerbal($dRec->createdOn);
        
        if (!empty($dRec->weight)) {
            $row->weight = core_Type::getByName('cat_type_Weight')->toVerbal($dRec->weight);
        }
        
        if (!empty($dRec->pallets)) {
            $row->pallets = core_Type::getByName('double(smartRound)')->toVerbal($dRec->pallets);
        }
        
        if (!empty($dRec->lineId)) {
            $row->lineId = trans_Lines::getHyperlink($dRec->lineId);
        }
        
        $row->created = "{$row->createdOn} " . tr('от') . " {$row->createdBy}";
        $row->folderId = doc_Folders::recToVerbal(doc_Folders::fetch($dRec->folderId))->title;
        
        if (is_array($dRec->linked ?? null) && countR($dRec->linked)) {
            $row->linked = self::getLinked($dRec);
        }
        
        if (is_array($dRec->stores ?? null)) {
            $row->stores = self::getStores($dRec);
        }
        
        return $row;
    }
    
    
    /**
     * Свързаните документи
     *
     * @param stdClass $dRec
     * @param bool     $html
     *
     * @return string
     */
    private static function getLinked($dRec, $html = true)
    {
        $linkedArr = array();
        foreach ($dRec->linked as $cId) {
            $Document = doc_Containers::getDocument($cId);
            $link = ($html !== true) ? '#' .$Document->getHandle() : $Document->getLink(0)->getContent();
            $linkedArr[] = ($html !== true) ? $link : "<tr><td>{$link}<td></tr>";
        }
        
        return ($html !== true) ? implode(', ', $linkedArr) : "<table class='small no-border'>" . implode('', $linkedArr) . '</table>';
    }
    
    
    /**
     * Връща складовете
     *
     * @param stdClass $dRec
     * @param bool     $html
     *
     * @return string
     */
    private static function getStores($dRec, $links = true)
    {
        $stores = array();
        foreach ($dRec->stores as $storeId) {
            $stores[] = ($links === false) ? store_Stores::getTitleById($storeId) : store_Stores::getHyperlink($storeId, true);
        }
        
        return implode(' » ', $stores);
    }
    
    
    /**
     * След подготовка на реда за експорт
     *
     * @param frame2_driver_Proto $Driver      - драйвер
     * @param stdClass            $res         - резултатен запис
     * @param stdClass            $rec         - запис на справката
     * @param stdClass            $dRec        - запис на реда
     * @param core_BaseClass      $ExportClass - клас за експорт (@see export_ExportTypeIntf)
     */
    protected static function on_AfterGetExportRec(frame2_driver_Proto $Driver, &$res, $rec, $dRec, $ExportClass)
    {
        $res->documentType = '#' . doc_Containers::getDocument($dRec->containerId)->getHandle();
        if (is_array($dRec->stores ?? null)) {
            $res->stores = self::getStores($dRec, false);
        }
        
        if (is_array($dRec->linked ?? null)) {
            $res->linked = self::getLinked($dRec, false);
        }
    }
    
    
    /**
     * Връща фийлдсета на таблицата, която ще се рендира
     *
     * @param stdClass $rec    - записа
     * @param bool     $export - таблицата за експорт ли е
     *
     * @return core_FieldSet - полетата
     */
    protected function getTableFieldSet($rec, $export = false)
    {
        $fld = cls::get('core_FieldSet');
        
        $fld->FLD('documentType', 'varchar', 'caption=Документ');
        if (empty($rec->storeId)) {
            $fld->FLD('stores', 'varchar', 'caption=Склад,tdClass=small');
        }
        
        if ($export === false) {
            $fld->FLD('dueDate', 'datetime', 'tdClass=small nowrap,caption=Срок');
            $fld->FLD('weight', 'varchar', 'caption=Тегло,tdClass=small nowrap');
            $fld->FLD('pallets', 'varchar', 'caption=Палети');
            $fld->FLD('linked', 'varchar', 'caption=Задачи');
            $fld->FLD('folderId', 'varchar', 'tdClass=small,caption=Папка');
            $fld->FLD('created', 'varchar', 'caption=Създаване,tdClass=small nowrap');
        } else {
            $fld->FLD('dueDate', 'datetime', 'caption=Срок');
            $fld->FLD('weight', 'cat_type_Weight', 'caption=Тегло');
            $fld->FLD('pallets', 'varchar', 'caption=Палети');
            $fld->FLD('linked', 'varchar', 'caption=Задачи');
            $fld->FLD('folderId', 'key(mvc=doc_Folders,select=title)', 'tdClass=small,caption=Папка');
            $fld->FLD('createdOn', 'datetime', 'caption=Създаване->На');
            $fld->FLD('createdBy', 'key(mvc=core_Users,select=nick)', 'caption=Създаване->От');
        }
        
        return $fld;
    }
    
    
    /**
     * След вербализирането на данните
     *
     * @param frame2_driver_Proto $Driver
     * @param embed_Manager       $Embedder
     * @param stdClass            $row
     * @param stdClass            $rec
     * @param array               $fields
     */
    protected static function on_AfterRecToVerbal(frame2_driver_Proto $Driver, embed_Manager $Embedder, $row, $rec, $fields = array())
    {
        if (isset($rec->storeId)) {
            $row->storeId = store_Stores::getHyperlink($rec->storeId, true);
        }
    }


    /**
     * След рендиране на единичния изглед
     *
     * @param frame2_driver_Proto $Driver
     * @param embed_Manager       $Embedder
     * @param core_ET             $tpl
     * @param stdClass            $data
     */
    protected static function on_AfterRenderSingle(frame2_driver_Proto $Driver, embed_Manager $Embedder, &$tpl, $data)
    {
        $rec = $data->rec;

        // Без избран склад се показват само складовете на създателя - обясняваме празния резултат
        if (!isset($rec->storeId) && ($rec->typeOfWorker ?? null) != 'logWorker' && !countR(self::getContableStores($rec))) {
            $msg = tr('Създателят на справката няма складове, в които да контира. Изберете склад.');
            $tpl->append("<div class='richtext-message richtext-warning'>{$msg}</div>", 'DRIVER_FIELDS');
        }
    }
    
    
    /**
     * Да се изпраща ли нова нотификация на споделените потребители, при опресняване на отчета
     *
     * @param stdClass $rec
     *
     * @return bool $res
     */
    public function canSendNotificationOnRefresh($rec)
    {
        // Намира се последните две версии
        $query = frame2_ReportVersions::getQuery();
        $query->where("#reportId = {$rec->id}");
        $query->orderBy('id', 'DESC');
        $query->limit(2);
        
        // Маха се последната
        $all = $query->fetchAll();
        unset($all[key($all)]);
        
        // Ако няма предпоследна, бие се нотификация
        if (!countR($all)) {
            
            return true;
        }
        $oldRec = $all[key($all)]->oldRec;
        $dataRecsNew = $rec->data->recs ?? null;
        $dataRecsOld = $oldRec->data->recs ?? null;
        
        if (!is_array($dataRecsOld)) {
            
            return true;
        }
        
        if (is_array($dataRecsNew)) {
            foreach ($dataRecsNew as $index => $new) {
                $old = $dataRecsNew[$index];
                
                // Ако има нов документ - известяване
                if (!array_key_exists($index, $dataRecsOld)) {
                    
                    return true;
                }
                
                // Ако има промяна в крайния срок - известяване
                if ($new->dueDate != $old->dueDate) {
                    
                    return true;
                }
            }
        }
        
        return false;
    }
    
    
    /**
     * Връща следващите три дати, когато да се актуализира справката
     *
     * @param stdClass $rec - запис
     *
     * @return array|FALSE - масив с три дати или FALSE ако не може да се обновява
     */
    public function getNextRefreshDates($rec)
    {
        $date = new DateTime();
        $date->add(new DateInterval('PT15M'));
        $d1 = $date->format('Y-m-d H:i:s');

        $date->add(new DateInterval('PT15M'));
        $d2 = $date->format('Y-m-d H:i:s');

        $date->add(new DateInterval('PT15M'));
        $d3 = $date->format('Y-m-d H:i:s');

        return array($d1, $d2, $d3);
    }


    /**
     * Дали при автоматичното обновяване по крон да се обновява справката
     *
     * @param stdClass $rec
     * @return bool
     */
    public function tryToAutoRefresh($rec)
    {
        if(!$rec->documentType){
            $documents = array(planning_ConsumptionNotes::getClassId(), planning_ReturnNotes::getClassId(), store_Transfers::getClassId(), store_ShipmentOrders::getClassId(), store_Receipts::getClassId(), planning_DirectProductionNote::getClassId(), store_ConsignmentProtocols::getClassId());
        } else {
            $documents = arr::make($rec->documentType);
        }

        // Ако няма модифицирани складори документи за последните 5 минути да не се обновява автоматично справката
        $query = doc_Containers::getQuery();
        $query->in('docClass', $documents);
        $query->where("#modifiedOn >= '{$rec->lastRefreshed}'");
        $modifiedCount = $query->count();

        return !empty($modifiedCount);
    }
}
