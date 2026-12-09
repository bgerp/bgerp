<?php


/**
 * Мениджър на складове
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
 */
class store_Stores extends core_Master
{
    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'store_AccRegIntf, acc_RegisterIntf, store_iface_TransferFolderCoverIntf';
    
    
    /**
     * Заглавие
     */
    public $title = 'Складове';
    
    
    /**
     * Наименование на единичния обект
     */
    public $singleTitle = 'Склад';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_RowTools2, plg_Created, acc_plg_Registry, bgerp_plg_FLB, store_Wrapper, plg_Current, plg_Rejected, doc_FolderPlg, plg_State, plg_Modified, doc_plg_Close, deals_plg_AdditionalConditions, plg_EditSections, core_UserTranslatePlg';


    /**
     * Секции, които могат да се редактират самостоятелно от single изгледа
     *
     * @see plg_EditSections
     */
    public $editSections = array(
        'posting' => array(
            'caption' => 'Кой може да контира документи, в които е избран склада',
            'fields' => 'chiefs,activateRoles',
        ),
        'selection' => array(
            'caption' => 'Кой може да избира склада в документи и филтри',
            'fields' => 'selectUsers,selectRoles',
        ),
    );


    /**
     * Полета за допълнителни условие към документи
     * @see deals_plg_AdditionalConditions
     */
    public $additionalConditionsToDocuments = 'sales_Sales,purchase_Purchases,store_ShipmentOrders';


    /**
     * Кой има право да променя?
     */
    public $canEdit = 'ceo,admin';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'ceo,admin';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo,storeWorker,storeAll';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canSelect = 'ceo,store,storeWorker';
    
    
    /**
     * Кой може да пише
     */
    public $canReject = 'ceo, admin';
    
    
    /**
     * Кой може да пише
     */
    public $canRestore = 'ceo, admin';
    
    
    /**
     * Детайла, на модела
     */
    public $details = 'AccReports=acc_ReportDetails,store_Products';
    
    
    /**
     * Клас за елемента на обграждащия <div>
     */
    public $cssClass = 'folder-cover';
    
    
    /**
     * Да се показват ли в репортите нулевите редове
     */
    public $balanceRefShowZeroRows = true;
    
    
    /**
     * По кои сметки ще се правят справки
     */
    public $balanceRefAccounts = '302, 304, 305, 306, 309';
    
    
    /**
     * По кой итнерфейс ще се групират сметките
     */
    public $balanceRefGroupBy = 'store_AccRegIntf';
    
    
    /**
     * Кой  може да вижда счетоводните справки?
     */
    public $canReports = 'ceo,store,acc';
    
    
    /**
     * Кой  може да вижда счетоводните справки?
     */
    public $canAddacclimits = 'ceo,storeMaster,accMaster,accLimits';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo,storeWorker';
    
    
    /**
     * Да се създаде папка при създаване на нов запис
     */
    public $autoCreateFolder = 'instant';
    
    
    /**
     * Кой може да пише
     */
    public $canWrite = 'ceo, admin';
    
    
    /**
     * Кой може да пише
     */
    public $canClose = 'ceo, admin';
    
    
    /**
     * Кой може да активира?
     */
    public $canActivate = 'ceo, store, production';
    
    
    /**
     * Поле за избор на потребителите, които могат да активират обекта
     *
     * @see bgerp_plg_FLB
     */
    public $canActivateUserFld = 'chiefs';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'name=Наименование,chiefs,activateRoles,selectUsers,selectRoles,workersIds=Товарачи';
    
    
    /**
     * Хипервръзка на даденото поле и поставяне на икона за индивидуален изглед пред него
     */
    public $rowToolsSingleField = 'name';
    
    
    /**
     * В коя номенкалтура, автоматично да влизат записите
     */
    public $autoList = 'stores';
    
    
    /**
     * Икона за единичен изглед
     */
    public $singleIcon = 'img/16/home-icon.png';
    
    
    /**
     * Файл с шаблон за единичен изглед
     */
    public $singleLayoutFile = 'store/tpl/SingleLayoutStore.shtml';
    
    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('name', 'varchar(128)', 'caption=Наименование,mandatory,remember=info,translate=user|tr|transliterate');
        $this->FLD('comment', 'varchar(256)', 'caption=Коментар');
        $this->FLD('displayStockMeasure', 'enum(productMeasureId=От артикула,basePack=Избраната за "основна")', 'caption=Мярка,notNull,value=productMeasureId', "unit= (|за показване на наличностите|*)");
        $this->FLD('preparationBeforeShipment', 'time(suggestions=1 ден|2 дена|3 дена|1 седмица)', 'caption=Подготовка преди експедиция->Време');

        $this->FLD('chiefs', 'userList(roles=store|ceo|production,showClosedUsers=no)', 'caption=Контиране на документи->Потребители');
        $this->FLD('locationId', 'key2(mvc=crm_Locations,select=title,selectSource=crm_Locations::getSelectOptions,forceAjax,allowEmpty)', 'caption=Допълнително->Локация,class=w50');
        $this->FLD('productGroups', 'keylist(mvc=cat_Groups,select=name)', 'caption=Допълнително->Продуктови групи');
        $this->FLD('workersIds', 'userList(roles=storeWorker,showClosedUsers=no)', 'caption=Допълнително->Товарачи');

        $this->FLD('lastUsedOn', 'datetime', 'caption=Последено използване,input=none');
        $this->FLD('state', 'enum(active=Активирано,rejected=Оттеглено,closed=Затворено)', 'caption=Състояние,notNull,default=active,input=none');
        $this->FLD('autoShare', 'enum(yes=Да,no=Не)', 'caption=Споделяне на сделките с другите отговорници->Избор,notNull,default=yes,maxRadio=2');

        if(core_Packs::isInstalled('rack', true)){
            $this->FLD('samePosPallets', 'enum(,no=Не,yes=Да (с предупреждение),yesWithoutWarning=Да (без предупреждение))', 'caption=Палетен склад->Различни палети на една позиция->Разрешаване,maxRadio=2,placeholder=Автоматично');
            $this->FLD('prioritizeRackGroups', 'enum(,yes=Да,no=Не)', 'caption=Палетен склад->Използване на приоритетни стелажи->Разрешаване,maxRadio=2,placeholder=Автоматично');
            $this->FLD('palletBestPositionStrategy', 'enum(,bestPos=Най-добра позиция,lastUp=Последно качено палет място,empty=Без предложение)', 'caption=Палетен склад->Стратегия за предлагане на позиция за палетиране->Избор,placeholder=Автоматично');
            $this->FLD('allowSmartReturnPos', 'enum(yes=Да,no=Не)', 'caption=Палетен склад->Връщане на палет на най-добра позиция->Избор,notNull,value=yes');
            $this->FLD('closeCombinedMovementsAtOnce', 'enum(,yes=Еднократно за цялото движение,no=Зона по зона)', 'caption=Палетен склад->Приключване на комбинирани движения в терминала->Приключване,maxRadio=2,placeholder=Автоматично');
            $this->FLD('fullPalletStrategy', "enum(oldest=Най-стария,lowest=Най-ниския,closest=Най-близкия)",'caption=Палетен склад->Вземане / разбутване на цял палет (само за ver3)->Първо,notNull,value=oldest');
            $this->FLD('minKeepPct', 'percent','caption=Палетен склад->Минимален остатък по позиции (само за ver3)->Процент от палет,unit=%');
            $this->FLD('requireZoneInDocuments', 'enum(yes=Да,no=Не)','caption=Палетен склад->Избор на зона в експедиращи документи->Задължително,notNull,value=no');
        }

        $this->FLD('notifyUsers', 'userList(roles=storeWorker,showClosedUsers=no)', 'caption=Нотифициране при промяна на Транспортна линия->Потребители,autohide');
        $this->setDbUnique('name');
    }


    /**
     * След подготовка на тулбара на единичен изглед.
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    protected static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $rec = $data->rec;
        
        if ($rec->state != 'rejected') {
            if (store_InventoryNotes::haveRightFor('add', (object) array('folderId' => $rec->folderId))) {
                $data->toolbar->addBtn('Инвентаризация', array('store_InventoryNotes', 'add', 'folderId' => $rec->folderId, 'ret_url' => true), 'ef_icon=img/16/inventory.png,title = Създаване на протокол за инвентаризация');
            }
            
            if (store_Transfers::haveRightFor('add', (object) array('folderId' => $rec->folderId))) {
                $data->toolbar->addBtn('Трансфер', array('store_Transfers', 'add', 'folderId' => $rec->folderId, 'ret_url' => true), 'ef_icon=img/16/transfers.png,title=Създаване на нов междускладов трансфер');
            }
        }
    }
    
    
    /**
     * @see crm_ContragentAccRegIntf::getItemRec
     *
     * @param int $objectId
     */
    public static function getItemRec($objectId)
    {
        $self = cls::get(__CLASS__);
        $result = null;
        
        if ($rec = $self->fetch($objectId)) {
            $result = (object) array(
                'num' => $rec->id . ' st',
                'title' => $rec->name,
                'features' => 'foobar' // @todo!
            );
        }
        
        return $result;
    }
    
    
    /**
     * @see crm_ContragentAccRegIntf::itemInUse
     *
     * @param int $objectId
     */
    public static function itemInUse($objectId)
    {
        // @todo!
    }
    
    
    /**
     * След показване на едит формата
     */
    protected static function on_AfterPrepareEditForm($mvc, &$res, $data)
    {
        $company = crm_Companies::fetchOwnCompany();
        $data->form->setFieldTypeParams('locationId', array('contragentClass' => crm_Companies::getClassId(), 'contragentId' => $company->companyId));
        
        // Ако сме в тесен режим
        if (Mode::is('screenMode', 'narrow')) {
            $data->form->setField('workersIds', array('maxColumns' => 2));
        }

        $preparationShipmentPlaceholder = $mvc->getFieldType('preparationBeforeShipment')->toVerbal(store_Setup::get('PREPARATION_BEFORE_SHIPMENT'));
        $data->form->setField('preparationBeforeShipment', "placeholder={$preparationShipmentPlaceholder}");
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if ($action == 'select' && $rec) {
            
            // Ако не може да избира склада, проверяваме дали е складов работник
            $cu = core_Users::getCurrent();
            if (keylist::isIn($cu, $rec->workersIds)) {
                $res = $mvc->canSelect;
            }
        }
    }
    
    
    /**
     * Изпълнява се преди преобразуването към вербални стойности на полетата на записа
     */
    protected static function on_BeforeRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (is_object($rec)) {
            if (isset($fields['-list'])) {
                $rec->name = $mvc->singleTitle . " \"{$rec->name}\"";
            }
        }
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($fields['-single'])) {
            if ($rec->locationId) {
                $row->locationId = crm_Locations::getHyperLink($rec->locationId, true);
            }

            if(!isset($rec->preparationBeforeShipment)){
                if($defaultBeforeShipmentTime = store_Setup::get('PREPARATION_BEFORE_SHIPMENT')){
                    $row->preparationBeforeShipment = $mvc->getFieldType('preparationBeforeShipment')->toVerbal($defaultBeforeShipmentTime);
                    $row->preparationBeforeShipment = ht::createHint($row->preparationBeforeShipment, 'По подразбиране от пакета', 'notice', false);
                } else {
                    $row->preparationBeforeShipment = tr("Няма");
                }
            }

            if(core_Packs::isInstalled('rack')){
                if(empty($rec->samePosPallets)){
                    $row->samePosPallets = $mvc->getFieldType('samePosPallets')->toVerbal(rack_Setup::get('DIFF_PALLETS_IN_SAME_POS'));
                    $row->samePosPallets = ht::createHint($row->samePosPallets, 'Автоматично за системата', 'notice', false);
                }

                if(empty($rec->closeCombinedMovementsAtOnce)){
                    $row->closeCombinedMovementsAtOnce = $mvc->getFieldType('closeCombinedMovementsAtOnce')->toVerbal(rack_Setup::get('CLOSE_COMBINED_MOVEMENTS_AT_ONCE'));
                    $row->closeCombinedMovementsAtOnce = ht::createHint($row->closeCombinedMovementsAtOnce, 'Автоматично за системата', 'notice', false);
                }

                if(empty($rec->prioritizeRackGroups)){
                    $row->prioritizeRackGroups = $mvc->getFieldType('prioritizeRackGroups')->toVerbal(rack_Setup::get('ENABLE_PRIORITY_RACKS'));
                    $row->prioritizeRackGroups = ht::createHint($row->prioritizeRackGroups, 'Автоматично за системата', 'notice', false);
                }

                if(empty($rec->palletBestPositionStrategy)){
                    $row->palletBestPositionStrategy = $mvc->getFieldType('palletBestPositionStrategy')->toVerbal(rack_Setup::get('POSITION_TO_STRATEGY'));
                    $row->palletBestPositionStrategy = ht::createHint($row->palletBestPositionStrategy, 'Автоматично за системата', 'notice', false);
                }
            }

        } else if (isset($fields['-list']) && doc_Setup::get('LIST_FIELDS_EXTRA_LINE') != 'no') {
            $row->name = "<b style='position:relative; top: 5px;'>" . $row->name . "</b>";
            $row->name .= "    <span class='fright'>" . $row->currentPlg . "</span>";
            unset($row->currentPlg);
        }
        
       
        if(isset($rec->productGroups)){
            $groupLinks = cat_Groups::getLinks($rec->productGroups);
            $row->productGroups = implode(' ', $groupLinks);
        }
    }
    
    
    /**
     * Връща разбираемо за човека заглавие, отговарящо на записа
     */
    public static function getRecTitle($rec, $escaped = true)
    {
        $me = cls::get(get_called_class());
        $rec = $me->fetchRec($rec);

        // При ескейпване се взима преведеното име, за да се показва то в документите на чужд език
        if ($escaped) {

            return $me->getVerbal(clone $rec, 'name');
        }

        return $rec->name;
    }


    /**
     * Кои документи да се показват като бързи бутони в папката на корицата
     *
     * @param int $id - ид на корицата
     *
     * @return array $res - възможните класове
     */
    public function getDocButtonsInFolder_($id)
    {
        $res = array();
        $res[] = (object)array('class' => 'planning_ConsumptionNotes', 'caption' => 'Влагане');
        $res[] = (object)array('class' => 'store_Transfers', 'caption' => 'Трансфер');
        $res[] = (object)array('class' => 'store_InventoryNotes', 'caption' => 'Инвентаризация');
        
        return $res;
    }
    
    
    /**
     * Преди рендиране на таблицата
     */
    protected static function on_BeforeRenderListTable($mvc, &$tpl, $data)
    {
        if (doc_Setup::get('LIST_FIELDS_EXTRA_LINE') != 'no') {
            unset($data->listFields['currentPlg']);
        }
    }
    
    
    /**
     * Извиква се преди подготовката на колоните
     */
    protected static function on_AfterPrepareListFields($mvc, &$res, $data)
    {
        if (doc_Setup::get('LIST_FIELDS_EXTRA_LINE') != 'no') {
            $data->listFields['name'] = '@' . $data->listFields['name'];
            $mvc->tableRowTpl = "<tbody class='rowBlock'>[#ADD_ROWS#][#ROW#]</tbody>";
        }
    }


    /**
     * Поставя изискване да се избират за предложения само активните записи
     */
    protected static function on_BeforePrepareSuggestions($mvc, &$suggestions, core_Type $type)
    {
        $type->params['where'] = ($type->params['where'] ?? '') . (($type->params['where'] ?? '') ? ' AND ' : '') . " (#state != 'closed' AND #state != 'rejected')";
    }


    /**
     * Колко време е нужна за подготовка на склада преди експедиция
     *
     * @param int|null $storeId - ид на склад, или null ако няма
     * @return int     $secs    - времето за подготовка в секунди
     */
    public static function getShipmentPreparationTime($storeId = null)
    {
        $secs = store_Setup::get('PREPARATION_BEFORE_SHIPMENT');
        if(isset($storeId)){
            $storeBeforeShipmentTimeSecs = store_Stores::fetchField($storeId, 'preparationBeforeShipment');
            $secs = ($storeBeforeShipmentTimeSecs) ? $storeBeforeShipmentTimeSecs : $secs;
        }

        return (int)$secs;
    }


    /**
     * Какво е времето за подговотка, при подадената дата на доставка
     *
     * @param int $storeId
     * @param datetime|null $deliveryDate
     * @return null|datetime
     */
    public static function calcLoadingDate($storeId, $deliveryDate)
    {
        // Ако няма дата нищо не се прави
        if(!isset($deliveryDate)) return null;

        // Приспада се времето за подготовка на склада
        $preparationTime = store_Stores::getShipmentPreparationTime($storeId);
        $res = dt::addSecs(-1 * $preparationTime, $deliveryDate);

        // Ако датата е в миналото, подменя се с края на работния ден на текущата дата
        if($res < dt::now()){
            $res = dt::today() . " " . trans_Setup::get('END_WORK_TIME') . ":00";
        }

        return $res;
    }


    /**
     * Връщане на наличните складове, при поискване
     * от оторизирана отдалечена система
     *
     * @param int|stdClass $authId - ид на аутентикация
     * @param array|null $arg      - параметри
     * @return array $storeData    - масив с достъпните складове
     *              ['id']   - ид на склада
     *              ['name'] - име на склада
     * @throws core_exception_Expect
     */
    function remote_getStoresData($authId, $arg = null)
    {
        expect(remote_Authorizations::fetch($authId));

        $storeData = array();
        $query = static::getQuery();
        $query->where("#state = 'active'");
        while($rec = $query->fetch()){
            $storeData[] = array('id' => $rec->id, 'name' => $rec->name);
        }

        return $storeData;
    }


    /**
     * Извлича масив с експедираните артикули от склада от записи на транзакция
     *
     * @param array $entries     - записи на транзакцията
     * @param array $skipArr     - кои артикули да се скипват
     * @param bool $oneDimension - дали масива да е едномерен или двумерен
     * @return array $res
     */
    public static function getShippedProductsByStoresFromTransactionEntries($entries, $skipArr, $oneDimension = true)
    {
        $res = array();
        foreach ($entries as $d){

            // Извличат се артикулите, които се изписват от склад в транзакцията
            if(!empty($d['credit']) && ($d['credit'][0] ?? null) == '321') {
                $productId = $d['credit'][2][1];
                $storeId = $d['credit'][1][1];
                if(!array_key_exists($productId, $skipArr)){
                    if($oneDimension){
                        if(!array_key_exists($productId, $res)){
                            $res[$productId] = (object)array('productId' => $d['credit'][2][1], 'quantity' => 0);
                        }
                        $res[$productId]->quantity += ($d['credit']['quantity'] ?? 0);
                    } else {
                        if(!isset($res[$storeId]) || !array_key_exists($productId, $res[$storeId])){
                            $res[$storeId][$productId] = (object)array('productId' => $d['credit'][2][1], 'quantity' => 0);
                        }
                        $res[$storeId][$productId]->quantity += ($d['credit']['quantity'] ?? 0);
                    }
                }
            }
        }

        return $res;
    }


    /**
     * Тестов екшън за проверка на type_Keylist2
     */
    public function act_Test()
    {
        requireTestMode();

        requireRole('debug');

        $form = cls::get('core_Form');
        $form->title = "Тест на кейлист2";
        $form->FLD('folders', 'keylist2(mvc=doc_Folders,select=name,maxSuggestions=100)', 'caption=Папки,class=w100');//,

        $form->FLD('products2Id', 'keylist2(mvc=cat_Products,select=name,maxSuggestions=100,selectSourceArr=cat_Products::getProductOptions)', 'caption=Артикули,class=w100');//,
        //$form->setFieldTypeParams('products2Id', array('hasProperties' => 'canStore'));
        //$wasteSysId = cat_Groups::getKeylistBySysIds('waste');
        //$form->setFieldTypeParams("products2Id", array('hasnotProperties' => 'canStore'));

        $form->input();

        if ($form->isSubmitted()) {
            bp($form->rec);

            return $tpl;
        }

        $form->toolbar->addSbBtn('Изпрати', 'save', 'id=save,class=btn-primary');

        return $this->renderWrapping($form->renderHtml());
    }
}
