<?php


/**
 * Модел за делти при продажби
 *
 *
 * @category  bgerp
 * @package   sales
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class sales_PrimeCostByDocument extends core_Manager
{
    /**
     * Себестойности към документ
     */
    public $title = 'Делти в нишки на продажба';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'sales_Wrapper,plg_AlignDecimals2,plg_Sorting,plg_SelectPeriod';
    
    
    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'hr_IndicatorsSourceIntf';
    
    
    /**
     * Кой може да добавя?
     */
    public $canAdd = 'no_one';
    
    
    /**
     * Кой може да редактира?
     */
    public $canEdit = 'no_one';
    
    
    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'no_one';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin,ceo,debug';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'id,valior=Вальор,containerId,productId,quantity,sellCost,primeCost,delta,expenses,sellCostWithOriginalDiscount,autoDiscountAmount,dealerId,initiatorId,state,isPublic,folderId,storeId,activatedOn';
    
    
    /**
     * Работен кеш
     */
    public static $cache = array();


    /**
     * Работен кеш
     */
    public static $productGroupsCache = array();


    /**
     * Работен кеш
     */
    public static $clientGroupsCache = array();


    /**
     * Работен кеш
     */
    public static $groupNames = array();


    /**
     * Работен кеш
     */
    public static $contragentIndicatorGroupNames = array();


    /**
     * Работен кеш
     */
    public static $productIndicatorGroupNames = array();


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('valior', 'date(format=smartTime)', 'caption=Вальор,mandatory');
        $this->FLD('detailClassId', 'class(interface=core_ManagerIntf)', 'caption=Детайл,mandatory');
        $this->FLD('detailRecId', 'int', 'caption=Ред от детайл,mandatory, tdClass=leftCol');
        $this->FLD('containerId', 'int', 'caption=Документ,mandatory');
        $this->FLD('productId', 'key2(mvc=cat_Products,select=name,selectSourceArr=cat_Products::getProductOptions,allowEmpty,maxSuggestions=10,forceAjax)', 'caption=Артикул,mandatory, tdClass=productCell leftCol wrap');
        $this->FLD('quantity', 'double', 'caption=Количество,mandatory');
        $this->FLD('sellCost', 'double', 'caption=Цени->Продажна,mandatory');
        $this->FLD('autoDiscountAmount', 'double', 'caption=Цени->Прил. отст.,mandatory');
        $this->FLD('sellCostWithOriginalDiscount', 'double', 'caption=Цени->Без авт.отс.,mandatory');

        $this->FLD('primeCost', 'double', 'caption=Цени->Себестойност,mandatory');
        $this->FNC('delta', 'double', 'caption=Цени->Делта,mandatory');
        $this->FLD('dealerId', 'user', 'caption=Дилър,mandatory');
        $this->FLD('initiatorId', 'user', 'caption=Инициатор,mandatory');
        $this->FLD('state', 'enum(draft=Чернова, active=Контиран, rejected=Оттеглен,stopped=Спряно,pending=Заявка,closed=Затворено)', 'caption=Статус, input=none');
        $this->FLD('folderId', 'int', 'caption=Папка,tdClass=leftCol');
        $this->FLD('threadId', 'int', 'caption=Нишка,tdClass=leftCol');
        $this->FLD('isPublic', 'enum(no=Частен,yes=Публичен)', 'caption=Публичен');
        $this->FLD('contragentId', 'int', 'caption=Контрагент,tdClass=leftCol');
        $this->FLD('contragentClassId', 'int', 'caption=Контрагент');
        $this->FLD('expenses', 'double', 'caption=Разходи,mandatory');
        $this->FLD('storeId', 'key(mvc=store_Stores,select=name)', 'caption=Склад');
        $this->FLD('activatedOn', 'datetime(format=smartTime)', 'caption=Активиране');

        $this->setDbIndex('productId,containerId');
        $this->setDbIndex('productId');
        $this->setDbIndex('containerId');
        $this->setDbIndex('folderId');
        $this->setDbIndex('valior');
        $this->setDbIndex('dealerId,valior');
        $this->setDbIndex('activatedOn');
        $this->setDbIndex('detailClassId,detailRecId,productId');
    }
    
    
    /**
     * Изчисляване на цена за опаковка на реда
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     */
    protected static function on_CalcDelta(core_Mvc $mvc, $rec)
    {
        if (isset($rec->primeCost, $rec->sellCost, $rec->quantity)) {
            $delta = $rec->sellCost - $rec->primeCost;
            $rec->delta = $delta * $rec->quantity;
        }
    }
    
    
    /**
     * Изтрива кешираните записи за документа
     *
     * @param mixed $class
     * @param int   $id
     *
     * @return void
     */
    public static function removeByDoc($class, $id)
    {
        $Class = cls::get($class);
        expect($Detail = cls::get($Class->mainDetail));
        
        $query = $Detail->getQuery();
        $query->where("#{$Detail->masterKey} = {$id}");
        $query->show('id');
        $ids = arr::extractValuesFromArray($query->fetchAll(), 'id');
        if (!countR($ids)) {
            
            return;
        }
        
        $ids = implode(',', $ids);
        self::delete("#detailClassId = {$Detail->getClassId()} AND #detailRecId IN ({$ids})");
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Mvc $mvc
     * @param stdClass $row    Това ще се покаже
     * @param stdClass $rec    Това е записа в машинно представяне
     * @param array    $fields - полета
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $row->ROW_ATTR = $row->ROW_ATTR ?? array();
        $row->ROW_ATTR['class'] = "state-{$rec->state}";
        
        $row->productId = cat_Products::getHyperlink($rec->productId, true);
        try {
             $row->containerId = doc_Containers::getDocument($rec->containerId)->getLink(0);
        } catch (core_exception_Expect $e) {
             $row->containerId = "<span class='red'>" . tr('Проблем с показването') . '</span>';
        }
        
        $row->delta = ht::styleIfNegative($row->delta ?? null, $rec->delta ?? null);
        
        if(isset($rec->folderId)){
            $folderRec = doc_Folders::fetch($rec->folderId);
            if ($folderRec) {
                $row->folderId = doc_Folders::recToVerbal($folderRec)->title;
            }
        }
        
        if(isset($rec->storeId)){
            $row->storeId = store_Stores::getHyperlink($rec->storeId, true);
        }
    }
    
    
    /**
     * Намиране на дилъра и инициатора на документа, данните се кешират
     *
     * @param int $containerId - контейнер на документ
     *
     * @return array
     *               ['dealerId']    - Ид на визитката на дилъра
     *               ['initiatorId'] - Ид на визитката на инициатора
     */
    public static function getDealerAndInitiatorId($containerId)
    {
        // Ако няма кеширани данни
        if (!isset(static::$cache[$containerId])) {
            try {
                $Document = doc_Containers::getDocument($containerId);
            } catch (core_exception_Expect $e) {
                
                return array();
            }
            
            // Кой е първия документ в нишката
            $threadId = $Document->fetchField('threadId');
            $firstDoc = doc_Threads::getFirstDocument($threadId);

            $fields = 'folderId';
            $Instance = $firstDoc->getInstance();
            if($Instance->getField('dealerId', false)){
                $fields .= ", dealerId";
            } else {
                wp("Няма дилър", $containerId, $threadId, $firstDoc);
            }
            if($Instance->getField('initiatorId', false)){
                $fields .= ", initiatorId";
            }
            $firstDocRec = $firstDoc->fetch($fields);
            
            // Ако няма дилър това е отговорника на папката ако има права `sales`
            if (empty($firstDocRec->dealerId) && isset($firstDocRec->folderId)) {
                $inCharge = doc_Folders::fetchField($firstDocRec->folderId, 'inCharge');
                if (core_Users::haveRole('sales', $inCharge)) {
                    $firstDocRec->dealerId = $inCharge;
                }
            }
            
            // Ид-та на визитките на дилъра и инициатора
            $dealerId = $initiatorId = null;
            if (isset($firstDocRec->dealerId)) {
                $dealerId = $firstDocRec->dealerId;
            }
            
            // Партньорът като инициатор не получава делта
            if (isset($firstDocRec->initiatorId) && !core_Users::haveRole('partner', $firstDocRec->initiatorId)) {
                $initiatorId = $firstDocRec->initiatorId;
            }
            
            // Кеширане на дилъра и инициатора на документа
            static::$cache[$containerId] = array('dealerId' => $dealerId, 'initiatorId' => $initiatorId);
        }
        
        // Връщане на кешираните данни
        return static::$cache[$containerId];
    }
    
    
    /**
     * Заявката към записите от модела, чиито документи са променяни след $timeline
     *
     * @param datetime $timeline - времева линия след който ще се филтрират документите
     * @param array    $masters  - помощен масив
     *
     * @return core_Query $iQuery - подготвената заявка
     */
    public static function getIndicatorQuery($timeline, &$masters)
    {
        $iQuery = self::getQuery();
        
        // Кои документи ще се проверяват дали са променяни
        $documents = array('sales_Sales' => 'sales_SalesDetails', 'sales_Services' => 'sales_ServicesDetails', 'purchase_Services' => 'purchase_ServicesDetails', 'store_ShipmentOrders' => 'store_ShipmentOrderDetails', 'store_Receipts' => 'store_ReceiptDetails');
        $or = false;
        
        $masters = array();
        
        // Обхождане на всички документи за продажба
        foreach ($documents as $Master => $Detail) {
            $Detail = cls::get($Detail);
            
            // За всеки документ, му извличаме детайлите ако той е променян след $timeline
            $dQuery = $Detail->getQuery();
            $dQuery->EXT('state', $Master, "externalName=state,externalKey={$Detail->masterKey}");
            $dQuery->EXT('containerId', $Master, "externalName=containerId,externalKey={$Detail->masterKey}");
            $dQuery->EXT('modifiedOn', $Master, "externalName=modifiedOn,externalKey={$Detail->masterKey}");
            $dQuery->EXT('chargeVat', $Master, "externalName=chargeVat,externalKey={$Detail->masterKey}");
            
            $dQuery->where("#modifiedOn >= '{$timeline}'");
            $dQuery->where("#state != 'draft' AND #state != 'pending' AND #state != 'stopped'");
            
            $fields = 'modifiedOn,state,containerId,amountDiscount,chargeVat';
            if ($Master != 'sales_Sales') {
                $dQuery->EXT('isReverse', $Master, "externalName=isReverse,externalKey={$Detail->masterKey}");
                $dQuery->EXT('amountDelivered', $Master, "externalName=amountDelivered,externalKey={$Detail->masterKey}");
                $dQuery->EXT('amountDeliveredVat', $Master, "externalName=amountDeliveredVat,externalKey={$Detail->masterKey}");
                $dQuery->EXT('amountDiscount', $Master, "externalName=amountDiscount,externalKey={$Detail->masterKey}");
                $fields .= ',isReverse,amountDeliveredVat,amountDelivered';
            } else {
                $dQuery->EXT('amountDeal', $Master, "externalName=amountDeal,externalKey={$Detail->masterKey}");
                $dQuery->EXT('amountVat', $Master, "externalName=amountVat,externalKey={$Detail->masterKey}");
                $dQuery->EXT('amountDiscount', $Master, "externalName=amountDiscount,externalKey={$Detail->masterKey}");
                $fields .= ',amountVat,amountDeal';
            }
            
            $ids = array();
            $dQuery->show($fields);
            
            // Извличане на ид-та на детайлите му и кеш на мастър данните
            while ($dRec = $dQuery->fetch()) {
                if (!isset($masters[$dRec->containerId])) {
                    try {
                        $Document = doc_Containers::getDocument($dRec->containerId);
                        $masters[$dRec->containerId] = array($Document, $dRec->state, $dRec->isReverse ?? null);
                        $masters[$dRec->containerId]['chargeVat'] = $dRec->chargeVat;
                        if($Document->isInstanceOf('sales_Sales')){
                            $masters[$dRec->containerId]['total'] = $dRec->amountDeal;
                        } else {
                            $masters[$dRec->containerId]['total'] = $dRec->amountDelivered;
                        }
                    } catch (core_exception_Expect $e) {
                        reportException($e);
                        continue;
                    }
                }
                
                $ids[$dRec->id] = $dRec->id;
            }
            
            // Ако има детайли от модела ще търсим точно записите от детайли на документи променяни след timeline
            if (countR($ids)) {
                $ids = implode(',', $ids);
                $iQuery->where("#detailClassId = {$Detail->getClassId()} AND #detailRecId IN ({$ids})", $or);
                $or = true;
            }
        }
    
        // Добаване и на ПОС отчетите
        $posIds = array();
        $posQuery = pos_Reports::getQuery();
        $posQuery->where("#modifiedOn >= '{$timeline}'");
        $posQuery->show('modifiedOn,state,containerId,details,total,chargeVat');
        while ($pRec = $posQuery->fetch()) {
            $masters[$pRec->containerId] = array(doc_Containers::getDocument($pRec->containerId), $pRec->state, null);
            $masters[$pRec->containerId]['total'] = $pRec->total;
            $masters[$pRec->containerId]['chargeVat'] = $pRec->chargeVat;

            if(is_array($pRec->details['receiptDetails'] ?? null)){
                foreach ($pRec->details['receiptDetails'] as $pdRec){
                    if(($pdRec->action ?? null) != 'sale' || !isset($pdRec->value)) continue;
                    $key = "{$pRec->id}000{$pdRec->value}";
                    $posIds[$key] = $key;
                }
            }
        }
        
        if (countR($posIds)) {
            $posIds = implode(',', $posIds);
            $iQuery->where("#detailClassId = " . pos_Reports::getClassId() . " AND #detailRecId IN ($posIds)", $or);
        }
        
        // Връщане на готовата заявка
        return $iQuery;
    }
    
    
    /**
     * Връща индикаторите за делта на търговеца и инициаторът
     *
     * @param array $indicatorRecs - филтрираните записи
     * @param array $masters       - помощен масив
     * @param array $personIds     - масив с ид-та на визитките на дилърите
     *
     * @return array $result       - @see hr_IndicatorsSourceIntf::getIndicatorValues($timeline)
     */
    private static function getDeltaIndicators($indicatorRecs, $masters, &$personIds)
    {
        $result = $personIds = array();
        if (!countR($indicatorRecs)) return $result;
        
        $deltaRec = hr_IndicatorNames::force('Delta', __CLASS__, 1);
        $deltaIRec = hr_IndicatorNames::force('DeltaI', __CLASS__, 2);
        if($deltaRec->state == 'closed' && $deltaIRec->state == 'closed') return $result;

        $deltaId = $deltaRec->id;
        $deltaIId = $deltaIRec->id;
        foreach ($indicatorRecs as $rec) {
            
            // Намиране на дилъра, инициатора и взимане на данните на мастъра на детайла
            $Document = $masters[$rec->containerId][0];
            
            // За дилъра и инициатора, ако има ще се подават делтите
            foreach (array('dealerId', 'initiatorId') as $personFld) {
                if (!isset($rec->{$personFld})) {
                    continue;
                }

                $deltaFullRec = ($personFld == 'dealerId') ? $deltaRec : $deltaIRec;
                if($deltaFullRec->state == 'closed') continue;

                // Намиране на визитката на потребителя
                if (!isset($personIds[$rec->{$personFld}])) {
                    $personIds[$rec->{$personFld}] = crm_Profiles::fetchField("#userId = '{$rec->{$personFld}}'", 'personId');
                }
                
                $personFldValue = $personIds[$rec->{$personFld}];
                $indicatorId = ($personFld == 'dealerId') ? $deltaId : $deltaIId;

                // Ключа по който ще събираме е лицето, документа и вальора
                $key = "{$personFldValue}|{$Document->getClassId()}|{$Document->that}|{$rec->valior}|{$indicatorId}";
                
                // Ако документа е обратен
                $sign = ($masters[$rec->containerId][2] == 'yes') ? -1 : 1;
                $delta = round($sign * $rec->delta, 2);
                $delta = self::addSurchargeToDelta($delta, $rec->productId);
                
                // Ако няма данни, добавят се
                if (!array_key_exists($key, $result)) {
                    $result[$key] = (object) array('date' => $rec->valior,
                        'personId' => $personFldValue,
                        'docId' => $Document->that,
                        'docClass' => $Document->getClassId(),
                        'indicatorId' => $indicatorId,
                        'value' => $delta,
                        'isRejected' => ($masters[$rec->containerId][1] == 'rejected'),);
                } else {
                     
                     // Ако има вече се сумират
                    $ref = &$result[$key];
                    $ref->value += $delta;
                }
            }
        }
        
        // Връщане на записите
        return $result;
    }
    
    
    /**
     * Добавя надценка от артикула към делтата
     *
     * @param float $delta
     * @param int   $productId
     *
     * @return float $delta
     */
    public static function addSurchargeToDelta($delta, $productId)
    {
        $surcharge = 1;
        if ($Driver = cat_Products::getDriver($productId)) {
            $surcharge = $Driver->getDeltaSurcharge($productId);
        }
        $delta = $delta * $surcharge;
        
        return $delta;
    }
    
    
    /**
     * Метод за вземане на резултатност на хората. За определена дата се изчислява
     * успеваемостта на човека спрямо ресурса, които е изпозлвал
     *
     * @param datetime $timeline - Времето, след което да се вземат всички модифицирани/създадени записи
     *
     * @return array $result  - масив с обекти
     *
     * 			o date        - дата на стайноста
     * 		    o personId    - ид на лицето
     *          o docId       - ид на документа
     *          o docClass    - клас ид на документа
     *          o indicatorId - ид на индикатора
     *          o value       - стойноста на индикатора
     *          o isRejected  - оттеглена или не. Ако е оттеглена се изтрива от индикаторите
     */
    public static function getIndicatorValues($timeline)
    {
        $result = $masters = array();
        
        // Подготовка на заявката
        $iQuery = self::getIndicatorQuery($timeline, $masters);

        // Ако не е намерен променен документ, връща се празен масив
        $wh = $iQuery->getWhereAndHaving();

        if (empty($wh->w)) {
            
            return array();
        }
        
        // Всички записи
        $indicatorRecs = $iQuery->fetchAll();
        core_App::setTimeLimit(countR($indicatorRecs) * 0.9, false, 120);

        // Ако няма делта се пропуска
        foreach ($indicatorRecs as $k => $r2) {
            if (!isset($r2->delta)) {
                unset($indicatorRecs[$k]);
            }
        }
        
        if ($dPercent = sales_Setup::get('DELTA_MIN_PERCENT')) {
            foreach ($indicatorRecs as &$r1) {
                if (isset($r1->delta)) {
                    $r1->delta = max($r1->delta, ($r1->sellCost * $r1->quantity * $dPercent));
                }
            }
        }
        
        // Връщане на индикаторите за делта на търговеца и инициатора
        $result1 = self::getDeltaIndicators($indicatorRecs, $masters, $personIds);
        if (countR($result1)) {
            $result = array_merge($result1, $result);
        }
        
        // Връщане на индикаторите за сумата на продадените артикули по групи
        $result2 = self::getProductGroupIndicators($indicatorRecs, $masters, $personIds);
        if (countR($result2)) {
            $result = array_merge($result2, $result);
        }

        $result3 = self::getOtherGroupIndicators($indicatorRecs, $masters, $personIds);
        if (countR($result3)) {
            $result = array_merge($result3, $result);
        }

        $result4 = self::getDeltaNewProducts($indicatorRecs, $masters, $personIds);
        if (countR($result4)) {
            $result = array_merge($result4, $result);
        }

        // Връщане на всички индикатори
        return $result;
    }


    /**
     * Връща делтата за новите продукти
     *
     * @param array $indicatorRecs - филтрираните записи
     * @param array $masters       - помощен масив
     * @param array $personIds     - масив с ид-та на визитките на дилърите
     *
     * @return array $result       - @see hr_IndicatorsSourceIntf::getIndicatorValues($timeline)
     */
    private static function getDeltaNewProducts($indicatorRecs, $masters, $personIds)
    {
        $result = array();
        if (!countR($indicatorRecs)) return $result;

        $indicatorRec = hr_IndicatorNames::force('Delta_new_products', __CLASS__, 'newDeltaProducts');
        if($indicatorRec->state == 'closed') return $result;

        $lastDateArr = array();
        $folderIds = arr::extractValuesFromArray($indicatorRecs, 'folderId');
        $lastQuery = sales_LastSaleByContragents::getQuery();
        $lastQuery->in('folderId', $folderIds);
        while($lRec = $lastQuery->fetch()){
            $lastDateArr[$lRec->productId][$lRec->folderId] = $lRec->lastDate;
        }

        $from = sales_Setup::get('DELTA_NEW_PRODUCT_FROM');
        $months = sales_Setup::get('DELTA_NEW_PRODUCT_TO');

        $now = dt::now();

        // трябва да намираш последния ден на предишния месец преди СЕГА, и от него да вадиш
        // константата Х месеца. Така ще се обхванат случаите, когато договорът и ЕН са в различни месеци.
        $lastDayPrevMonth = dt::getLastDayOfMonth(dt::addMonths(-1, $now));
        $thresholdTo = dt::verbal2mysql(dt::addMonths(-1 * $months, $lastDayPrevMonth), false);

        $thresholdFrom = dt::verbal2mysql(dt::addSecs(-1 * $from, $thresholdTo), false);

        foreach($indicatorRecs as $iRec){
            if (!isset($iRec->dealerId))  continue;
            if(($iRec->isPublic ?? null) != 'yes') continue;

            // Ако датата на последната продажба е в интервала между константите - няма да се начислява
            $lDate = $lastDateArr[$iRec->productId][$iRec->folderId] ?? null;
            if(isset($lDate)){
                if($lDate < $thresholdTo && $lDate >= $thresholdFrom) continue;
            }

            $Document = $masters[$iRec->containerId][0];
            $personFldValue = $personIds[$iRec->dealerId] ?? null;
            if (!isset($personFldValue)) continue;
            $isRejected = ($masters[$iRec->containerId][1] == 'rejected');
            $sign = ($masters[$iRec->containerId][2] == 'yes') ? -1 : 1;
            $value = round($sign * $iRec->delta, 2);

            hr_Indicators::addIndicatorToArray($result, $iRec->valior, $personFldValue, $Document->that, $Document->getClassId(), $indicatorRec->id, $value, $isRejected);
        }

        return $result;
    }


    /**
     * Връща по посочените за следени продуктови и клиентски групи
     *
     * @param array $indicatorRecs - филтрираните записи
     * @param array $masters       - помощен масив
     * @param array $personIds     - масив с ид-та на визитките на дилърите
     *
     * @return array $result       - @see hr_IndicatorsSourceIntf::getIndicatorValues($timeline)
     */
    private static function getOtherGroupIndicators($indicatorRecs, $masters, $personIds)
    {
        $result = array();
        if (!countR($indicatorRecs)) return $result;

        // Извличане и кеш на индикаторите за групи и групите на клиента
        $crmGroupMap = $catGroupMap = array();
        $clientGroupNames = static::cacheIndicatorGroupNames('crm_Groups');
        $clientGroups = static::getAllClientGroups($indicatorRecs);
        array_walk($clientGroupNames, function($a) use (&$crmGroupMap) {
            if($a->state != 'closed'){
                $groupId = str_replace('crm_Groups', '', $a->uniqueId);
                $crmGroupMap[$groupId] = $a->id;
            }
        });

        // Извличане и кеш на индикаторите за групи и групите на артикула
        $productGroupNames = static::cacheIndicatorGroupNames('cat_Groups');
        $productGroups = static::getAllProductGroups($indicatorRecs);
        array_walk($productGroupNames, function($a) use (&$catGroupMap) {
            if($a->state != 'closed'){
                $groupId = str_replace('cat_Groups', '', $a->uniqueId);
                $catGroupMap[$groupId] = $a->id;
            }
        });

        // Ако няма никакви активни индикатори по групи
        if(!countR($crmGroupMap) && !countR($catGroupMap)) return $result;

        // Обхождане на индикаторите
        foreach ($indicatorRecs as $iRec) {
            if (empty($iRec->dealerId))  continue;
            $personId = $personIds[$iRec->dealerId] ?? null;
            if (!isset($personId)) continue;
            $Document = $masters[$iRec->containerId][0];

            $isRejected = ($masters[$iRec->containerId][1] == 'rejected');
            $sign = ($masters[$iRec->containerId][2] == 'yes') ? -1 : 1;
            $value = round($sign * $iRec->delta, 2);

            $pGroup = is_array($productGroups[$iRec->productId] ?? null) ? $productGroups[$iRec->productId] : array();
            $cGroups = is_array($clientGroups[$iRec->folderId] ?? null) ? $clientGroups[$iRec->folderId] : array();

            // За всяка от клиентските групи, която е от посочените ще се натрупва отделен индикатор
            if($intersectedClientGroups = array_intersect_key($cGroups, $crmGroupMap)){
                foreach ($intersectedClientGroups as $clientGroupId){
                    $indicatorId = $crmGroupMap[$clientGroupId];
                    hr_Indicators::addIndicatorToArray($result, $iRec->valior, $personId, $Document->that, $Document->getClassId(), $indicatorId, $value, $isRejected);
                }
            }

            // За всяка от продуктовите групи, която е от посочените ще се натрупва отделен индикатор
            if($intersectedProductGroups = array_intersect_key($pGroup, $catGroupMap)){
                foreach ($intersectedProductGroups as $pGroupId){
                    $indicatorId = $catGroupMap[$pGroupId];
                    hr_Indicators::addIndicatorToArray($result, $iRec->valior, $personId, $Document->that, $Document->getClassId(), $indicatorId, $value, $isRejected);
                }
            }
        }

        return $result;
    }


    /**
     * Връща индикаторите за сумата на продадените артикули по групи
     *
     * @param array $indicatorRecs - филтрираните записи
     * @param array $masters       - помощен масив
     * @param array $personIds     - масив с ид-та на визитките на дилърите
     *
     * @return array $result       - @see hr_IndicatorsSourceIntf::getIndicatorValues($timeline)
     */
    private static function getProductGroupIndicators($indicatorRecs, $masters, $personIds)
    {
        $result = array();
        if (!countR($indicatorRecs)) {
            
            return $result;
        }
        
        $selectedGroups = self::cacheGroupNames();
        if (!countR($selectedGroups)) {
            
            return $result;
        }
        
        $productGroups = self::getAllProductGroups($indicatorRecs);

        $groupSumRec = hr_IndicatorNames::force('GroupSum', __CLASS__, 3);
        $noGroupSumRec = hr_IndicatorNames::force('NoGroupSum', __CLASS__, 4);

        $groupSumId = $groupSumRec->id;
        $noGroupSumId = $noGroupSumRec->id;

        // За всеки запис
        foreach ($indicatorRecs as $rec) {
            if (empty($rec->dealerId)) continue;
            
            // Намира се в колко от търсените групи участва
            $groups = (isset($productGroups[$rec->productId]) && is_array($productGroups[$rec->productId]))
                ? $productGroups[$rec->productId]
                : array();

            $diff = array_intersect_key($selectedGroups, $groups);
            $delimiter = countR($diff);
            
            $Document = $masters[$rec->containerId][0];
            $personFldValue = $personIds[$rec->dealerId] ?? null;
            if (!isset($personFldValue)) continue;
            $isRejected = ($masters[$rec->containerId][1] == 'rejected');
            $sign = ($masters[$rec->containerId][2] == 'yes') ? -1 : 1;

            if (!empty($delimiter)) {
                foreach ($diff as $groupId => $obj) {
                    // Сумата е X / броя на групите в които се среща от тези, които се следят
                    $indicatorId = $selectedGroups[$groupId]->groupRec->id;
                    $value = $sign * (round(($rec->quantity * $rec->sellCost) / $delimiter, 2));
                    if($selectedGroups[$groupId]->groupRec->state != 'closed') {
                        hr_Indicators::addIndicatorToArray($result, $rec->valior, $personFldValue, $Document->that, $Document->getClassId(), $indicatorId, $value, $isRejected);
                    }
                    
                    // Индикатор за делта по групите
                    if($selectedGroups[$groupId]->deltaRec->state != 'closed') {
                        $indicatorDeltaId = $selectedGroups[$groupId]->deltaRec->id;
                        $delta = $sign * (round($rec->delta / $delimiter, 2));
                        $delta = self::addSurchargeToDelta($delta, $rec->productId);
                        hr_Indicators::addIndicatorToArray($result, $rec->valior, $personFldValue, $Document->that, $Document->getClassId(), $indicatorDeltaId, $delta, $isRejected);
                    }

                    
                    // Сумиране по индикатор на общата сума на групите
                    if($groupSumRec->state != 'closed'){
                        hr_Indicators::addIndicatorToArray($result, $rec->valior, $personFldValue, $Document->that, $Document->getClassId(), $groupSumId, $value, $isRejected);
                    }
                }
            } else {
                
                // Сумиране на индикатор без група
                if($noGroupSumRec->state != 'closed') {
                    $value = $sign * (round(($rec->quantity * $rec->sellCost), 2));
                    hr_Indicators::addIndicatorToArray($result, $rec->valior, $personFldValue, $Document->that, $Document->getClassId(), $noGroupSumId, $value, $isRejected);
                }
            }
        }
        
        // Връщане на индикаторите
        return $result;
    }
    
    
    /**
     * Интерфейсен метод на hr_IndicatorsSourceIntf
     *
     * @return array $result
     */
    public static function getIndicatorNames()
    {
        $result = array();
        
        // Индикатор за делта на търговеца
        $rec = hr_IndicatorNames::force('Delta', __CLASS__, 1);
        if($rec->state != 'closed') {
            $result[$rec->id] = $rec->name;
        }
        
        // Индикатор за делта на инициатора
        $rec = hr_IndicatorNames::force('DeltaI', __CLASS__, 2);
        if($rec->state != 'closed') {
            $result[$rec->id] = $rec->name;
        }
        
        // Индикатори за избраните артикулни групи
        $groupNames = self::cacheGroupNames();
        if (countR($groupNames)) {
            foreach ($groupNames as $indRec) {
                if($indRec->groupRec->state != 'closed'){
                    $result[$indRec->groupRec->id] = $indRec->groupRec->name;
                }
                if($indRec->deltaRec->state != 'closed') {
                    $result[$indRec->deltaRec->id] = $indRec->deltaRec->name;
                }
            }
            
            $rec = hr_IndicatorNames::force('GroupSum', __CLASS__, 3);
            if($rec->state != 'closed'){
                $result[$rec->id] = $rec->name;
            }
            
            $rec = hr_IndicatorNames::force('NoGroupSum', __CLASS__, 4);
            if($rec->state != 'closed') {
                $result[$rec->id] = $rec->name;
            }
        }

        $indicatorGroupNames = static::cacheIndicatorGroupNames('crm_Groups') + static::cacheIndicatorGroupNames('cat_Groups');
        foreach ($indicatorGroupNames as $iRec){
            if($iRec->state != 'closed') {
                $result[$iRec->id] = $iRec->name;
            }
        }

        $rec = hr_IndicatorNames::force('Delta_new_products', __CLASS__, 'newDeltaProducts');
        if($rec->state != 'closed') {
            $result[$rec->id] = $rec->name;
        }


        // Връщане на всички индикатори
        return $result;
    }
    
    
    /**
     * Връща и кешира имената на груповите индикатори
     *
     * @return array
     */
    private static function cacheGroupNames()
    {
        if (!countR(self::$groupNames)) {
            
            // Ако има селектирани групи
            $selectedGroups = sales_Setup::get('DELTA_CAT_GROUPS');
            $selectedGroups = keylist::toArray($selectedGroups);
            if (countR($selectedGroups)) {
                
                // Форсират им се индикатори
                foreach ($selectedGroups as $groupId) {
                    $groupName = cat_Groups::getVerbal($groupId, 'name');
                    $rec = hr_IndicatorNames::force($groupName, __CLASS__, "group{$groupId}");
                    
                    $groupName2 = 'Delta ' . $groupName;
                    $rec2 = hr_IndicatorNames::force($groupName2, __CLASS__, "dgroup{$groupId}");
                    self::$groupNames[$groupId] = (object) array('groupRec' => $rec, 'deltaRec' => $rec2);
                }
            }
        }
        
        // Връщане на кешираните групи
        return self::$groupNames;
    }


    /**
     * Кешира ид-та на индикаторите за продуктови/клиентски групи
     *
     * @param string $class
     * @return array
     */
    private static function cacheIndicatorGroupNames($class)
    {
        $varName = ($class == 'crm_Groups') ? 'contragentIndicatorGroupNames' : 'productIndicatorGroupNames';
        if (!countR(self::${"$varName"})) {
            $mvc = cls::get($class);
            $parentGroupSysId = ($class == 'crm_Groups') ? $mvc::getIdFromSysId('indicators') : cat_Groups::fetchField("#sysId = 'indicators'");
            $prefix = ($class == 'crm_Groups') ? 'Визитник' : 'Артикули';
            $iDescendants = $mvc->getDescendantArray($parentGroupSysId);
            foreach ($iDescendants as $descendantId){
                $groupName = str::mbUcfirst($prefix . " » " . $mvc->getVerbal($descendantId, 'name'));
                $rec = hr_IndicatorNames::force($groupName, __CLASS__, "{$class}{$descendantId}");
                self::${"$varName"}[$rec->id] = $rec;
            }
        }

        return self::${"$varName"};
    }


    /**
     * Помощна ф-я връщаща всички  групи на артикулите
     *
     * @param array $indicatorRecs
     *
     * @return array $groups
     */
    private static function getAllProductGroups($indicatorRecs)
    {
        if (!is_array(static::$productGroupsCache)) {
            static::$productGroupsCache = array();
        }

        $productArr = arr::extractValuesFromArray($indicatorRecs, 'productId');
        $productArr = array_filter($productArr);
        $productArr = array_unique($productArr);

        // Търсим кои продукти още не са кеширани
        $missingProductIds = array();
        foreach ($productArr as $productId) {
            if (!array_key_exists($productId, static::$productGroupsCache)) {
                $missingProductIds[] = $productId;
            }
        }

        if (countR($missingProductIds)) {
            $pQuery = cat_Products::getQuery();
            $pQuery->show('id,groups');
            $pQuery->in('id', $missingProductIds);

            while ($pRec = $pQuery->fetch()) {
                static::$productGroupsCache[$pRec->id] = keylist::toArray($pRec->groups);
            }

            // За всеки случай: ако някой productId не се върне от заявката,
            // да се маркира с празен масив, за да не се търси пак
            foreach ($missingProductIds as $productId) {
                if (!array_key_exists($productId, static::$productGroupsCache)) {
                    static::$productGroupsCache[$productId] = array();
                }
            }
        }

        return static::$productGroupsCache;
    }


    /**
     * Връща кеширайки, всички групи на клиентите
     *
     * @param array $indicatorRecs
     * @return array
     */
    private static function getAllClientGroups($indicatorRecs)
    {
        if(!countR(static::$clientGroupsCache)){
            $groups = array();

            $folderIds = arr::extractValuesFromArray($indicatorRecs, 'folderId');
            foreach (array('crm_Companies', 'crm_Persons') as $contrMvc)
            {
                $cQuery = $contrMvc::getQuery();
                $cQuery->in('folderId', $folderIds);
                $cQuery->show('groupList,folderId');
                while ($cRec = $cQuery->fetch()){
                    $groups[$cRec->folderId] = keylist::toArray($cRec->groupList);
                }
            }

            static::$clientGroupsCache = $groups;
        }

        return static::$clientGroupsCache;
    }


    /**
     * Подготовка на филтър формата
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->listFilter->FLD('productDriverClassId', 'class(interface=cat_ProductDriverIntf, allowEmpty, select=title)', 'caption=Вид,placeholderType=all');
        $data->listFilter->setOptions('productDriverClassId', cat_Products::getAvailableDriverOptions());
        $data->listFilter->FLD('documentId', 'varchar', 'caption=Документ/Контейнер, silent');
        $data->listFilter->FLD('folder', 'key2(mvc=doc_Folders,select=title,allowEmpty,coverInterface=crm_ContragentAccRegIntf)', 'caption=Папка,placeholderType=all');
        $data->listFilter->FLD('primeCostType', 'enum(all=Със себестойност,positive=Положителна себестойност,negative=Отрицателна себестойност,zero=Нулева себестойност,empty=Без себестойност)', 'caption=Вид себестойност, silent');
        $data->listFilter->FLD('from', 'date', 'caption=От,silent');
        $data->listFilter->FLD('to', 'date', 'caption=До,silent');
        $data->listFilter->setField('productId', 'placeholderType=all');
        $data->listFilter->showFields = 'documentId,productId,productDriverClassId,primeCostType,folder,selectPeriod,from,to';
        $data->listFilter->class = 'simpleForm';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', array($mvc, 'list'), 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->setDefault('primeCostType', 'all');
        $data->listFilter->input(null, 'silent');
        $data->listFilter->input();

        $orderByValior = true;
        if ($rec = $data->listFilter->rec) {

            // Филтър по вальор - периодът идва от plg_SelectPeriod
            if (!empty($rec->from)) {
                $data->query->where(array("#valior >= '[#1#]'", $rec->from));
            }

            if (!empty($rec->to)) {
                $data->query->where(array("#valior <= '[#1#]'", $rec->to));
            }

            if (!empty($rec->productId)){
                $data->query->where("#productId={$rec->productId}");
            }

            if (!empty($rec->productDriverClassId)){
                $data->query->EXT('productDriverClassId', 'cat_Products', "externalName=innerClass,externalKey=productId");
                $data->query->where("#productDriverClassId = {$rec->productDriverClassId}");
            }

            $primeCostType = $rec->primeCostType ?? 'all';
            if ($primeCostType != 'all') {
                if($primeCostType == 'positive'){
                    $data->query->where("#primeCost > 0");
                } elseif($primeCostType == 'negative') {
                    $data->query->where("#primeCost < 0");
                } elseif($primeCostType == 'empty') {
                    $data->query->where("#primeCost IS NULL");
                } elseif($primeCostType == 'zero') {
                    $data->query->where("#primeCost = 0");
                }
            }

            if (!empty($rec->documentId)) {
                
                // Търсене и на последващите документи
                if ($document = doc_Containers::getDocumentByHandle($rec->documentId)) {
                    $in = array($document->fetchField('containerId'));
                    if ($document->isInstanceOf('sales_Sales')) {
                        $descendants = $document->getDescendants();
                        $descendantArr = array_values(array_map(function ($obj) {
                            
                            return $obj->fetchField('containerId');
                        }, $descendants));
                        $in = array_merge($in, $descendantArr);
                        $data->query->orderBy('id', 'ASC');
                    }
                    $data->query->in('containerId', $in);
                } elseif(type_Int::isInt($rec->documentId)){
                    $data->query->where("#containerId = {$rec->documentId}");
                }
            }

            if (!empty($rec->folder)) {
                $data->query->where("#folderId = {$rec->folder}");
            }

            if($orderByValior) {
                $data->query->orderBy('valior', 'DESC');
            }
        }
    }
    
    
    /**
     * Обновява дилърите и инциаторите на подадените документи
     *
     * @param array $containerIds
     *
     * @return void
     */
    public static function updatePersons($containerIds)
    {
        $containerIds = arr::make($containerIds);
        if (!countR($containerIds)) {
            
            return;
        }
        
        $touchedDocuments = array();
        $query = self::getQuery();
        $query->in('containerId', $containerIds);
        while ($rec = $query->fetch()) {
            $persons = self::getDealerAndInitiatorId($rec->containerId);
            $dealerId = $persons['dealerId'] ?? null;
            $initiatorId = $persons['initiatorId'] ?? null;
            if (($rec->dealerId ?? null) != $dealerId || ($rec->initiatorId ?? null) != $initiatorId) {
                $rec->dealerId = $dealerId;
                $rec->initiatorId = $initiatorId;
                self::save($rec);
                
                if(!array_key_exists($rec->containerId, $touchedDocuments)){
                    $touchedDocuments[$rec->containerId] = doc_Containers::getDocument($rec->containerId);
                }
            }
        }
        
        // Нотифициране на контейнерите че са променени делтите
        foreach ($touchedDocuments as $doc){
            $doc->touchRec();
            $doc->getInstance()->logInAct('Сменен дилър и/или инициатор на делтата', $doc->that);
        }
    }
    
    
    /**
     * Колко е себестойноста на продажбата
     *
     * @param int      $productId
     * @param int      $packagingId
     * @param float    $quantity
     * @param stdClass $saleRec
     * @param int      $deltaListId
     * @param string   $notes
     *
     * @return NULL|float $primeCost
     */
    public static function getPrimeCostInSale($productId, $packagingId, $quantity, $saleRec, $deltaListId, $notes = null)
    {
        $productRec = cat_Products::fetch($productId, 'isPublic,code');

        // Ако има зададена политика за делта, връща се цената по нея
        if(isset($deltaListId)){
            $primeCost = price_ListRules::getPrice($deltaListId, $productId, $packagingId, $saleRec->activatedOn ?? null);
            
            return $primeCost;
        }

        $primeCost = null;

        // Ако договора е обединяващ
        if(!empty($saleRec->closedDocuments)){
            $closedSales = keylist::toArray($saleRec->closedDocuments);

            // Гледа се в обединените договори общото к-во и себестойност записана в тях към момента им на активиране
            foreach ($closedSales as $closedSaleId){
                $closedSaleContainerId = sales_Sales::fetchField($closedSaleId, 'containerId');

                $totalQuantity = $totalDealAmount = 0;
                $query = self::getQuery();
                $query->where("#productId = {$productId} AND #containerId = {$closedSaleContainerId}");
                $query->where("#primeCost IS NOT NULL");
                $query->show('quantity,primeCost,detailClassId,detailRecId');

                while ($cRec = $query->fetch()) {
                    $cNotes = cls::get($cRec->detailClassId)->fetchField($cRec->detailRecId, 'notes');
                    if(!empty($notes) && $cNotes != $notes) continue;
                    if(empty($notes) && !empty($cNotes)) continue;

                    $totalDealAmount += $cRec->quantity * $cRec->primeCost;
                    $totalQuantity += $cRec->quantity;
                }

                if($totalQuantity){
                    $primeCost += $totalDealAmount;
                }
            }

            // Ако има изчислена обща сума на себестойността за к-то в обединените договори
            if(isset($primeCost) && $quantity){
                $primeCost /= $quantity;

                return $primeCost;
            }
        }

        // Ако няма намерена себестойност
        $primeCost = cat_Products::getPrimeCost($productId, $packagingId, $quantity, $saleRec->activatedOn ?? null, price_ListRules::PRICE_LIST_COST);
        if (isset($primeCost)) {
            $costs = isset($saleRec->threadId) ? sales_Sales::getCalcedTransports($saleRec->threadId) : array();
            if (isset($costs[$productId]) && !empty($costs[$productId]->quantity)) {
                $primeCost += ($costs[$productId]->fee ?? 0) / $costs[$productId]->quantity;
            }
        }

        // Ако артикулът е 'Надценка' няма себестойност
        if (($productRec->code ?? null) == 'surcharge') {
            $primeCost = 0;
        }
        
        return $primeCost;
    }
    
    
    /**
     * Колко е себестойноста на документа според продажбата към която е
     *
     * @param int      $productId
     * @param int      $packagingId
     * @param float    $quantity
     * @param int      $containerId
     * @param int|NULL $deltaListId
     *
     * @return NULL|float
     */
    public static function getPrimeCostFromSale($productId, $packagingId, $quantity, $containerId, $deltaListId = null)
    {
        $threadId = doc_Containers::fetchField($containerId, 'threadId');
        if (empty($threadId)) {
            
            return;
        }
        
        $firstDoc = doc_Threads::getFirstDocument($threadId);
        if (!$firstDoc->isInstanceOf('sales_Sales')) {
            
            return;
        }
        
        $containerId = $firstDoc->fetchField('containerId');
        $query = self::getQuery();
        $query->where("#productId = {$productId} AND #containerId = {$containerId}");
        $query->where("#primeCost IS NOT NULL");
        $query->show('quantity,primeCost');
        $sum = $totalQ = 0;
        
        while ($rec = $query->fetch()) {
            $sum += $rec->quantity * $rec->primeCost;
            $totalQ += $rec->quantity;
        }
       
        // Сумата на себестойноста е среднопритеглената себестойност
        if ($totalQ) {
            
            return $sum / $totalQ;
        }
        
        if (isset($deltaListId)) {
            
            return self::getPrimeCostInSale($productId, $packagingId, $quantity, $firstDoc->fetch(), $deltaListId);
        }
    }
    
    
    /**
     * Дали цената е под себестойноста на артикула в продажбата
     * 
     * @param double $price
     * @param int $productId
     * @param int $packagingId
     * @param double $quantity
     * @param int $containerId
     * @param datetime $valior
     * @param datetime $Mvc
     * @param datetime $recId
     * @return stdClass
     */
    public static function comparePriceWithPrimeCost($price, $productId, $packagingId, $quantity, $containerId, $valior, $Mvc, $recId)
    {
        core_Debug::startTimer("CALC_COMPARE_PRICE_{$containerId}");
        $threadId = doc_Containers::fetchField($containerId, 'threadId');
        $firstDoc = doc_Threads::getFirstDocument($threadId);
        $firstDocState = $firstDoc->fetchField('state');

        // Ако първия документ в нишката е затворен
        if($firstDocState == 'closed'){

            // Кешира се моментната стойност дали цената е под сб-ст
            $resObj = core_Permanent::get("bCost|{$threadId}|{$Mvc->getClassId()}|{$recId}");
            core_Debug::stopTimer("CALC_COMPARE_PRICE_{$containerId}");

            if(is_object($resObj)) return $resObj;
        }

        $calcLiveSoDelta = sales_Setup::get('LIVE_CALC_SO_DELTAS');
        if($calcLiveSoDelta != 'yes') {
            $primeCost = self::getPrimeCostFromSale($productId, $packagingId, $quantity, $containerId);
            if(isset($primeCost)) {
                $primeCost = deals_Helper::getSmartBaseCurrency($primeCost, dt::now(), $valior);
            }
        }

        static $useBomVal;
        if(empty($useBomVal)){
            $useBomVal = cat_Setup::get('USE_BOM_PRICE_OF_NON_STANDART_GP');
        }

        if(empty($primeCost)){
            Mode::push('calcCompareBomPrice', $useBomVal);
            $primeCost = cat_Products::getPrimeCost($productId, $packagingId, $quantity, $valior);
            Mode::pop('calcCompareBomPrice');
        }

        $bellowPrimeCost = isset($price, $primeCost) && round($price, 4) < round($primeCost, 4);
        $resObj = (object)array('bellowPrimeCost' => $bellowPrimeCost, 'primeCost' => $primeCost);
        if($firstDocState == 'closed') {
            $resObj->isCache = true;
            core_Permanent::set("bCost|{$threadId}|{$Mvc->getClassId()}|{$recId}", $resObj, core_Permanent::FOREVER_VALUE);
        }

        core_Debug::stopTimer("CALC_COMPARE_PRICE_{$containerId}");

        return $resObj;
    }
    
    
    /**
     * Помощна ф-я връщаща дилъра и инциатора за артикула от обединения договор с най-голямо количество
     * 
     * @param int $productId
     * @param mixed $closedSales
     * @return array|null
     */
    public static function getDealerAndInitiatorFromCombinedDeals($productId, $closedSales)
    {
        $quantities = array();
        
        // Търсене в обединените договори, където се среща количеството
        $closedSales = keylist::toArray($closedSales);
        foreach ($closedSales as $saleId){
            $dQuery = sales_SalesDetails::getQuery();
            $dQuery->XPR('sum', 'double', 'SUM(#quantity)');
            $dQuery->where("#saleId = {$saleId} AND #productId = {$productId}");
            $sumRec = $dQuery->fetch();
            if($sum = $sumRec->sum ?? null){
                $quantities[$saleId] = $sum;
            }
        }
        
        // Сортира се по най-голямо количество
        if(!countR($quantities)) return null;
        arsort($quantities);
        $quantities = array_keys($quantities);
        
        if(isset($quantities[0])){
            $containerId = sales_Sales::fetchField($quantities[0], 'containerId');
            $persons = sales_PrimeCostByDocument::getDealerAndInitiatorId($containerId);
            
            return $persons;
        }
    }



    public function act_Test()
    {
        requireTestMode();

        requireRole('debug');

        static::callback_SyncActivatedOn();
    }


    /**
     * Миграция на датата за активиране
     */
    public static function callback_SyncActivatedOn()
    {
        $Costs = cls::get('sales_PrimeCostByDocument');
        $Costs->setupMvc();

        $activatedArr = $save = $grouped = array();
        $query = $Costs->getQuery();
        $query->EXT('docClass', 'doc_Containers', "externalName=docClass,externalKey=containerId");
        $query->EXT('docId', 'doc_Containers', "externalName=docId,externalKey=containerId");
        $query->where("#state != 'rejected'");
        $query->orderBy('id', 'DESC');
        $query->where("#activatedOn IS NULL");

        $clone = clone $query;
        $query->show('docClass,docId,containerId,valior');
        $query->limit(20000);

        $maxTime = dt::addSecs(40);
        $recs = $query->fetchAll();
        foreach ($recs as $rec) {
            $grouped[$rec->docClass][$rec->docId] = $rec->docId;
        }

        foreach ($grouped as $classId => $ids) {

            $Class = cls::get($classId);
            $dQuery = $Class->getQuery();
            $dQuery->in('id', $ids);
            $dQuery->show("activatedOn,modifiedOn,containerId,{$Class->valiorFld}");
            while($dRec = $dQuery->fetch()) {
                if(!array_key_exists($dRec->containerId, $activatedArr)) {
                    $valior = $dRec->{$Class->valiorFld} ?? null;
                    $activatedArr[$dRec->containerId] = !empty($dRec->activatedOn) ? $dRec->activatedOn : ($valior ? "{$valior} 23:59:59" : (!empty($dRec->modifiedOn) ? $dRec->modifiedOn : '1970-01-01 00:00:00'));
                }

                if (dt::now() >= $maxTime) break;
            }

            $filterArr = array_filter($recs, function($a) use ($classId){ return $a->docClass == $classId; });
            foreach ($filterArr as &$fRec) {
                $fRec->activatedOn = $activatedArr[$fRec->containerId] ?? null;
            }

            if(countR($filterArr)) {
                $Costs->saveArray($filterArr, 'id,activatedOn');
            }
        }

        if($clone->fetch()){
            $callOn = dt::addSecs(20);
            core_CallOnTime::setCall('sales_PrimeCostByDocument', 'SyncActivatedOn', null, $callOn);
        }
    }
}
