<?php


/**
 * Мениджър за технологични рецепти на артикули
 *
 *
 * @category  bgerp
 * @package   cat
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class cat_Boms extends core_Master
{
    /**
     * Какви интерфейси поддържа този мениджър
     */
    public $interfaces = 'doc_DocumentIntf, export_DetailExportCsvIntf';
    
    
    /**
     * Заглавие на мениджъра
     */
    public $title = 'Технологични рецепти';
    
    
    /**
     * Неща, подлежащи на начално зареждане
     */
    public $loadList = 'plg_RowTools2, cat_Wrapper, doc_DocumentPlg, plg_Printing, doc_plg_Close, doc_plg_Prototype, acc_plg_DocumentSummary, doc_ActivatePlg, doc_plg_SingleActiveDoc, plg_Clone, cat_plg_AddSearchKeywords, plg_Search, change_Plugin, plg_Sorting,plg_Select';
    
    
    /**
     * Полетата, които могат да се променят с change_Plugin
     */
    public $changableFields = 'title,showInProduct,expenses,isComplete,transferNotes,transferBomNotes,notes';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'title=Документ,productId=За артикул,state,expenses=Реж.,createdOn,createdBy,modifiedOn,modifiedBy';
    
    
    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'productId,notes';
    
    
    /**
     * Детайла, на модела
     */
    public $details = 'cat_BomDetails';


    /**
     * Полето в което автоматично се показват иконките за редакция и изтриване на реда от таблицата
     */
    public $rowToolsSingleField = 'name';

    
    /**
     * Кой е основния детайл
     */
    public $mainDetail = 'cat_BomDetails';
    
    
    /**
     * Записите от кои детайли на мениджъра да се клонират, при клониране на записа
     *
     * @see plg_Clone
     */
    public $cloneDetails = 'cat_BomDetails';


    /**
     * Кои полета да не бъдат презаписвани от шаблона
     */
    public $fieldsNotToCopyFromTemplate = 'type,productId,regeneratedFromId';


    /**
     * Заглавие на единичен документ
     */
    public $singleTitle = 'Технологична рецепта';
    
    
    /**
     * Икона на единичния изглед на търговската рецепта
     */
    public $singleIcon = 'img/16/article2.png';
    
    
    /**
     * Икона на единичния изглед на работната рецепта
     */
    public $singleProductionBomIcon = 'img/16/article.png';
    
    
    /**
     * Абревиатура
     */
    public $abbr = 'Bom';
    
    
    /**
     * Кой може да пише?
     */
    public $canEdit = 'cat,ceo,sales,planning';


    /**
     * Кой може да променя активирани записи
     *
     * @see change_Plugin
     */
    public $canChangerec = 'cat,ceo,sales,planning';
    
    
    /**
     * Кой може да добавя?
     */
    public $canAdd = 'cat,ceo,sales,planning';
    
    
    /**
     * Кой може да преизчислява себестойността?
     */
    public $canRecalcselfvalue = 'ceo, acc, cat, price';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'cat,ceo,sales,purchase,planning';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'cat,ceo,sales,purchase,planning';


    /**
     * Кой може да го регенерира рецептата?
     */
    public $canRegenerate = 'cat,ceo,sales,planning';


    /**
     * Кой може да затваря?
     */
    public $canClose = 'cat,ceo,sales,planning';
    
    
    /**
     * Файл с шаблон за единичен изглед
     */
    public $singleLayoutFile = 'cat/tpl/SingleLayoutBom.shtml';
    
    
    /**
     * Поле за филтриране по дата
     */
    public $filterDateField = 'createdOn,lastUpdatedDetailOn,modifiedOn';
    
    
    /**
     * Искаме ли в листовия филтър да е попълнен филтъра по дата
     *
     * @see acc_plg_DocumentSummary
     */
    public $filterAutoDate = false;
    
    
    /**
     * Кой има право да променя системните данни?
     */
    public $canEditsysdata = 'cat,ceo';
    
    
    /**
     * Коефициент за изчисляване на минималния и максималния тираж
     */
    const PRICE_COEFFICIENT = 0.5;
    
    
    /**
     * Дали в листовия изглед да се показва бутона за добавяне
     */
    public $listAddBtn = false;


    /**
     * Полета, определящи групата за затваряне на "конкурентните" активни
     * рецепти - само 1 активна рецепта за даден артикул и вид рецепта
     *
     * @see doc_plg_SingleActiveDoc
     */
    public $singleActiveDocRefField = 'productId,type';
    

    /**
     * Полета, които при клониране да не са попълнени
     *
     * @see plg_Clone
     */
    public $fieldsNotToClone = 'title,hash,regeneratedFromId,lastUpdatedDetailOn,lastUpdatedDetailBy';


    /**
     * Брояч
     */
    public static $calcPriceCounter = array();


    /**
     * На каква дълбочина е текущото изчисление на рецепта
     */
    protected static $calcPriceDepth = 0;


    /**
     * Кеш на формулните параметри на артикулите
     */
    protected static $productParamsCache = array();


    /**
     * Да се показва ли антетката
     */
    public $showLetterHead = true;


    /**
     * Дали да се показват последно видяните документи при избора на шаблонен
     */
    public $showInPrototypesLastVisited = true;


    /**
     * Кой може да синхронизира параметрите?
     */
    public $canSyncparams = 'cat,ceo';


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('title', 'varchar(124,nullIfEmpty)', 'caption=Заглавие,tdClass=nameCell');
        $this->FLD('quantity', 'double(smartRound,Min=0)', 'caption=За,silent,mandatory');
        $this->FLD('type', 'enum(sales=Търговска,production=Работна,instant=Моментна)', 'caption=Вид,input=hidden,silent');

        $this->FLD('expenses', 'percent(min=0)', 'caption=Общи режийни,changeable,placeholder=Автоматично');
        $this->FLD('isComplete', 'enum(auto=Автоматично,yes=Без допълване (рецептата е Пълна),no=Допълване до "Себестойност" (рецептата е Непълна))', 'caption=Себестойност,notNull,value=auto,mandatory,width=100%');
        $transferCaption = 'Пренасяне от Рецептата в Заданието и Протокола за производство';
        $this->FLD('transferNotes', 'enum(auto=Автоматично,job=в Заданието,production=в Протокола за производство,yes=в Заданието и Протокола,no=Не се пренасят)', "caption={$transferCaption}->Описанията на артикулите,notNull,value=auto,maxRadio=5,autohide=any");
        $this->FLD('transferBomNotes', 'enum(auto=Автоматично,job=в Заданието,production=в Протокола за производство,yes=в Заданието и Протокола,no=Не се пренася)', "caption={$transferCaption}->Забележките от рецептата,notNull,value=auto,maxRadio=5,autohide=any");
        $this->FLD('state', 'enum(draft=Чернова, active=Активиран, rejected=Оттеглен, closed=Затворен,template=Шаблон)', 'caption=Статус, input=none');
        $this->FLD('productId', 'key(mvc=cat_Products,select=name)', 'input=hidden,silent');
        $this->FLD('showInProduct', 'enum(,auto=Автоматично,product=В артикула,job=В заданието,yes=Навсякъде,no=Никъде)', 'caption=Показване в артикула,changeable');
        $this->FLD('notes', 'richtext(rows=4,bucket=Notes)', 'caption=Забележки');
        $this->FLD('quantityForPrice', 'double(smartRound,min=0)', 'caption=Изчисляване на себестойност->При тираж,silent');
        $this->FLD('hash', 'varchar', 'input=none');
        $this->FLD('regeneratedFromId', 'key(mvc=cat_Boms,select=id)', 'input=none');
        $this->FLD('lastUpdatedDetailOn', 'datetime(format=smartTime)', 'caption=Промяна на детайла->На,silent,input=none');
        $this->FLD('lastUpdatedDetailBy', 'key(mvc=core_Users,select=nick)', 'caption=Промяна на детайла->От,input=none');

        $this->setDbIndex('productId');
        $this->setDbIndex('productId,state,type');
        $this->setDbUnique('productId,title');
    }
    
    
    /**
     * Показване на рецептата в артикула
     *
     * @param int      $id
     * @param core_Mvc $className
     *
     * @return bool
     */
    public static function showIn($id, $className)
    {
        $rec = self::fetchRec($id);
        $showInProduct = !empty($rec->showInProduct) ? $rec->showInProduct : cat_Setup::get('SHOW_BOM_IN_PRODUCT');
        
        switch ($showInProduct) {
            case 'auto':
                $res = (cat_Products::fetchField($rec->productId, 'fixedAsset') == 'yes');
                break;
            case 'yes':
                $res = true;
                break;
            case 'product':
                $res = ($className == 'cat_Products');
                break;
            case 'job':
                $res = ($className == 'planning_Jobs');
                break;
            default:
                $res = false;
        }
        
        return $res;
    }


    /**
     * Дали съответната информация от рецептата се пренася в дадения документ
     *
     * @param mixed  $id          - ид или запис на рецепта
     * @param string $field       - transferNotes|transferBomNotes
     * @param string $destination - job|production
     *
     * @return bool
     */
    public static function shouldTransferNotes($id, $field, $destination)
    {
        $rec = static::fetchRec($id);
        $configKey = ($field == 'transferBomNotes') ? 'BOM_TRANSFER_RECIPE_NOTES' : 'BOM_TRANSFER_NOTES';
        $value = (($rec->{$field} ?? 'auto') == 'auto') ? planning_Setup::get($configKey) : $rec->{$field};

        if (in_array($value, array('yes', 'both'))) {
            $value = 'both';
        }

        return $value == 'both' || $value == $destination;
    }


    /**
     * Връща забележките от рецептата, ако са избрани за дадения документ
     *
     * @param mixed  $id          - ид или запис на рецепта
     * @param string $destination - job|production
     *
     * @return string|null
     */
    public static function getRecipeNotesForDocument($id, $destination)
    {
        $rec = static::fetchRec($id);
        if (!static::shouldTransferNotes($rec, 'transferBomNotes', $destination) || empty($rec->notes)) return null;

        return "[i]От рецептата:[/i]\n{$rec->notes}";
    }


    /**
     * Добавя пренесените забележки, ако вече не се съдържат в текста
     *
     * @param string|null $notes
     * @param string|null $transferredNotes
     *
     * @return string|null
     */
    public static function appendTransferredNotes($notes, $transferredNotes)
    {
        if (empty($transferredNotes)) return $notes;

        $normalizedNotes = str_replace(array("\r\n", "\r"), "\n", (string) $notes);
        $normalizedTransferredNotes = str_replace(array("\r\n", "\r"), "\n", $transferredNotes);
        if (strpos($normalizedNotes, $normalizedTransferredNotes) !== false) return $notes;

        return !empty($notes) ? "{$notes}\n\n{$transferredNotes}" : $transferredNotes;
    }

    
    /**
     * Връща ефективната стойност на настройка за пренасяне от рецептата
     */
    private static function getTransferSettingValue($rec, $field, $configKey)
    {
        $value = $rec->{$field} ?? 'auto';
        $value = ($value == 'auto') ? planning_Setup::get($configKey) : $value;

        return ($value == 'both') ? 'yes' : $value;
    }
    
    
    /**
     * Преди подготвяне на едит формата
     */
    protected static function on_BeforePrepareEditForm($mvc, &$res, $data)
    {
        $type = Request::get('type');
        if (!$type) return;
        
        $mvc->singleTitle = ($type == 'sales') ? 'Търговска рецепта' : (($type == 'instant') ? 'Моментна рецепта' : 'Работна рецепта');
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

        // Без артикул рецепта не се добавя (@see on_AfterGetRequiredRoles)
        if (empty($rec->productId)) return;

        $productInfo = cat_Products::getProductInfo($rec->productId);
        $shortUom = cat_UoM::getShortName($productInfo->productRec->measureId);
        $form->setField('quantity', "unit={$shortUom}");
        $form->setField('quantityForPrice', "unit={$shortUom}");
        
        // К-то е дефолтното от заданието
        if (isset($rec->originId)) {
            $origin = doc_Containers::getDocument($rec->originId);
            if ($origin->isInstanceOf('planning_Jobs')) {
                $form->setDefault('quantity', $origin->fetchField('quantity'));
            }
        }
        $form->setDefault('quantity', 1);
        $defaultOverheadCost = cat_Products::getDefaultOverheadCost($rec->productId);
        if(!empty($defaultOverheadCost)){
            $defaultOverheadCostPlaceholder = $mvc->getFieldType('expenses')->toVerbal($defaultOverheadCost['overheadCost']);
            $form->setField('expenses', "placeholder={$defaultOverheadCostPlaceholder}");
        }
    }
    
    
    /**
     * Преди запис
     */
    protected static function on_BeforeSave(core_Manager $mvc, $res, $rec)
    {
        if (isset($rec->threadId)) {
            if(empty($rec->type)){
                $rec->type = 'sales';
                
                $firstDocument = doc_Containers::getDocument($rec->originId);
                if ($firstDocument->isInstanceOf('planning_Jobs')) {
                    $rec->type = 'production';
                }
            }
        }
    }
    
    
    /**
     * Преди запис на клониран запис
     */
    protected static function on_BeforeSaveCloneRec($mvc, $rec, &$nRec)
    {
        $nRec->cloneDetails = true;
    }
    
    
    /**
     * Изпълнява се след създаване на нов запис
     */
    protected static function on_AfterCreate($mvc, $rec)
    {
        if (($rec->cloneDetails ?? false) === true || !empty($rec->prototypeId) || ($rec->_regenerate ?? false) === true) return;
        $activeBom = null;
        cat_BomDetails::addProductComponents($rec->productId, $rec->id, null, $activeBom, true);
    }
    
    
    /**
     * Ако има задания към артикула, при активиране на рецепта се обновяват
     * запазените им количества (@see doc_plg_SingleActiveDoc::on_Shutdown)
     */
    protected static function on_AfterSingleActiveDocActivated($mvc, $rec)
    {
        $jQuery = planning_Jobs::getQuery();
        $jQuery->where("#productId = {$rec->productId} AND #state IN ('active', 'stopped', 'wakeup')");
        $jQuery->show('id');
        while($jRec = $jQuery->fetch()){
            store_StockPlanning::updateByDocument('planning_Jobs', $jRec->id);
        }
    }


    /**
     * Рецептите, чиито ключови думи да се генерират наново при обновяването на мастъра
     */
    protected $keywordsUpdateQueue = array();


    /**
     * След промяна в детайла - ключовите думи се генерират наново, освен при кеширане на себестойността
     */
    protected static function on_AfterUpdateDetail(core_Master $mvc, $id, core_Manager $detailMvc)
    {
        if (isset($id) && !Mode::is('dontUpdateKeywords')) {
            $mvc->keywordsUpdateQueue[$id] = $id;
        }
    }


    /**
     * Ако по изключената рецепта е имало запазени количества, рекалкулират
     * се запазените по заданията (@see doc_plg_SingleActiveDoc::on_Shutdown)
     */
    protected static function on_AfterSingleActiveDocStopped($mvc, $rec)
    {
        store_StockPlanning::recalcByReff($mvc, $rec->id);
    }
    
    
    /**
     * Извиква се след успешен запис в модела
     *
     * @param core_Mvc $mvc
     * @param int      $id  първичния ключ на направения запис
     * @param stdClass $rec всички полета, които току-що са били записани
     */
    protected static function on_AfterSave(core_Mvc $mvc, &$id, $rec)
    {
        //  При активацията на рецептата променяме датата на модифициране на артикула
        $type = (isset($rec->type)) ? $rec->type : $mvc->fetchField($rec->id, 'type');
        if ($type == 'sales' && $rec->state != 'draft') {
            $productId = (isset($rec->productId)) ? $rec->productId : $mvc->fetchField($rec->id, 'productId');
            cat_Products::touchRec($productId);
        }
    }
    
    
    /**
     * Обновява данни в мастъра
     *
     * @param int $id първичен ключ на статия
     * @return int $id ид-то на обновения запис
     */
    public function updateMaster_($id)
    {
        $rec = $this->fetchRec($id);
        
        // Обновяваме датата на модифициране на артикула след промяна по рецептата
        if ($rec->productId) {
            $bRec = cat_Products::getLastActiveBom($rec->productId, 'sales');
            if (($rec->type == 'sales' && !$bRec) || (is_object($bRec) && $bRec->id == $rec->id)) {
                cat_Products::touchRec($rec->productId);
            }
        }
        
        doc_DocumentCache::cacheInvalidation($rec->containerId);
        $rec->lastUpdatedDetailOn = dt::now();
        $rec->lastUpdatedDetailBy = core_Users::getCurrent();

        $id = $this->save_($rec, 'lastUpdatedDetailOn,lastUpdatedDetailBy,modifiedOn,modifiedBy');

        // Ключовите думи не са в заредения запис - генерират се наново, заедно с контейнера
        if (isset($this->keywordsUpdateQueue[$rec->id])) {
            unset($this->keywordsUpdateQueue[$rec->id]);
            plg_Search::forceUpdateKeywords($this, $rec, true);
        }

        return $id;
    }
    
    
    /**
     * Подготовка на бутоните на формата за добавяне/редактиране
     */
    protected static function on_AfterPrepareEditToolbar($mvc, &$res, $data)
    {
        // Документа не може да се създава  в нова нишка, ако е възоснова на друг
        if (!empty($data->form->toolbar->buttons['btnNewThread'])) {
            $data->form->toolbar->removeBtn('btnNewThread');
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if (in_array($action, array('add', 'edit', 'regenerate')) && isset($rec)) {
            
            // Може да се добавя само ако има ориджин
            if (empty($rec->productId)) {
                $res = 'no_one';
            } else {
                $productRec = cat_Products::fetch($rec->productId, 'state,canManifacture,threadId');
                if (($rec->type ?? null) != 'production' && !doc_Threads::haveRightFor('single', $productRec->threadId)) {
                    $res = 'no_one';
                } else {
                    
                    // Трябва да е активиран
                    if ($productRec->state != 'active' && $productRec->state != 'template') {
                        $res = 'no_one';
                    } else {
                        if ($productRec->canManifacture == 'no') {
                            $res = 'no_one';
                        }
                    }
                }
            }
        }
        
        if ($action == 'add' && isset($rec->originId)) {
            $origin = doc_Containers::getDocument($rec->originId);
            $threadId = $origin->fetchField('threadId');

            if($origin->isInstanceOf('planning_Tasks')){
                $res = 'no_one';
            } elseif(in_array($origin->fetchField('state'), array('draft', 'rejected')) || ($origin->isInstanceOf('planning_Jobs') && $origin->fetchField('state') == 'pending')) {
                $res = 'no_one';
            } elseif(!doc_Threads::haveRightFor('single', $threadId)){
                $res = 'no_one';
            }
        }
        
        if (($action == 'add' || $action == 'edit' || $action == 'reject' || $action == 'restore' || $action == 'changerec') && isset($rec)) {
            if (($rec->type ?? null) == 'production') {
                if (!haveRole('cat,planning,ceo', $userId)) {
                    $res = 'no_one';
                }
            }
        }
        
        // Ако няма ид, не може да се активира
        if ($action == 'activate' && empty($rec->id)) {
            $res = 'no_one';
        } elseif ($action == 'activate' && isset($rec->id)) {
            if (!cat_BomDetails::fetchField("#bomId = {$rec->id}", 'id')) {
                $res = 'no_one';
            }
        }
        
        // Кой може да оттегля и възстановява
        if (($action == 'reject' || $action == 'restore')) {
            if (!haveRole($mvc->getRequiredRoles('edit'))) {
                $res = 'no_one';
            }
        }
        
        if($action == 'recalcselfvalue' && isset($rec)){
            if(Mode::isReadOnly() || $rec->state == 'rejected'){
                $res = 'no_one';
            }
        }

        if ($action == 'close' && isset($rec)) {
            if(!in_array($rec->state, array('active', 'closed'))){
                $res = 'no_one';
            }
        }

        if ($action == 'regenerate' && isset($rec)) {
            if($rec->state != 'active'){
                $res = 'no_one';
            } elseif(!cat_BomDetails::count("#bomId={$rec->id} AND #type = 'stage'")) {
                $res = 'no_one';
            }
        }

        // Само на активните производими артикули с универсален драйвер, може да им се агрегират параметрите
        if($action == 'syncparams' && isset($rec)){
            if(!cat_Products::haveDriver($rec->productId, 'cat_GeneralProductDriver')){
                $res = 'no_one';
            } else{
                $productRec = cat_Products::fetch($rec->productId, 'state,canManifacture');
                if($productRec->canManifacture != 'yes' || $productRec->state != 'active'){
                    $res = 'no_one';
                }
            }
        }
    }
    
    
    /**
     * Имплементиране на интерфейсен метод (@see doc_DocumentIntf)
     */
    public function getDocumentRow_($id)
    {
        $rec = $this->fetchRec($id);
        
        $row = new stdClass();
        $row->title = $this->getRecTitle($rec);
        $row->authorId = $rec->createdBy;
        $row->author = $this->getVerbal($rec, 'createdBy');
        $row->state = $rec->state;
        $row->recTitle = $rec->title;
        
        return $row;
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (empty($rec->showInProduct)) {
            $showInProduct = cat_Setup::get('SHOW_BOM_IN_PRODUCT');
            $row->showInProduct = $mvc->getFieldType('showInProduct')->toVerbal($showInProduct);
            $row->showInProduct = "<span class='blueText'>{$row->showInProduct}</span>";
            $row->showInProduct = ht::createHint($row->showInProduct, 'По подразбиране', 'notice', false);
        }
        
        $row->productId = cat_Products::getShortHyperlink($rec->productId);
        $row->title = $mvc->getLink($rec->id, 0);
        $row->singleTitle = ($rec->type == 'sales') ? tr('Търговска рецепта') : (($rec->type == 'instant') ? tr('Моментна рецепта') : ('Работна рецепта'));
        $measureId = cat_Products::fetchField($rec->productId, 'measureId');

        $shortUom = cat_UoM::getShortName($measureId);
        $row->quantity = ($row->quantity ?? '') . ' ' . $shortUom;

        $row->title = $mvc->getHyperlink($rec, true);
        if (isset($fields['-single'])) {
            if(!doc_HiddenContainers::isHidden($rec->containerId)) {
                $row->title = empty($rec->title) ? null : $mvc->getVerbal($rec, 'title');
                $rec->quantityForPrice = $rec->quantityForPrice ?? $rec->quantity;

                try {
                    $jobQuantity = null;
                    if($firstDoc = doc_Threads::getFirstDocument($rec->threadId)){
                        if($firstDoc->isInstanceOf('planning_Jobs')){
                            $jobQuantity = $firstDoc->fetchField('quantity');
                        }
                    }

                    $materials = array();
                    $price = cat_Boms::getBomPrice($rec->id, $rec->quantityForPrice, 0, 0, dt::now(), price_ListRules::PRICE_LIST_COST, $materials, $jobQuantity);
                } catch (core_exception_Expect $e) {
                    core_Statuses::newStatus($e->getMessage(), 'error');
                    reportException($e);
                    $price = 0;
                }

                $overheadCost = $rec->expenses ?? null;
                if (!isset($rec->expenses)) {
                    $defaultOverheadCost = cat_Products::getDefaultOverheadCost($rec->productId);
                    if (!empty($defaultOverheadCost)) {
                        $overheadCost = $defaultOverheadCost['overheadCost'];
                        $defaultOverheadCostVerbal = $mvc->getFieldType('expenses')->toVerbal($defaultOverheadCost['overheadCost']);
                        $row->expenses = ht::createHint("<span class='blueText'>{$defaultOverheadCostVerbal}</span>", "Автоматично|* {$defaultOverheadCost['hint']}", 'notice', false, array('isHtml' => true));
                    } else {
                        $row->expenses = ht::createHint("<span class='blueText nowrap'>n/a</span>", "Не може да се определи автоматично|*!");
                    }
                }

                if (haveRole('ceo, acc, cat, price')) {
                    $row->quantityForPrice = $mvc->getFieldType('quantity')->toVerbal($rec->quantityForPrice);
                    $rec->primeCost = ($price) ? $price : 0;

                    $baseCurrencyCode = acc_Periods::getBaseCurrencyCode();
                    $Double = cls::get('type_Double', array('params' => array('decimals' => 2)));
                    $row->primeCost = $Double->toVerbal($rec->primeCost);

                    if ($rec->primeCost === 0 && cat_BomDetails::fetchField("#bomId = {$rec->id}", 'id')) {
                        $row->primeCost = "<span class='red'>???</span>";
                    } else {
                        $row->primeCost = ht::styleNumber($row->primeCost, $rec->primeCost);
                        $row->primeCost = "<b>{$row->primeCost}</b>";

                        if(isset($overheadCost) && !empty($rec->primeCost)){
                            $rec->primeCostWithOverheadCost = $rec->primeCost * (1 + $overheadCost);
                            $row->primeCostWithOverheadCost = $Double->toVerbal($rec->primeCostWithOverheadCost);
                            $row->primeCostWithOverheadCost = ht::styleNumber($row->primeCostWithOverheadCost, $rec->primeCostWithOverheadCost);
                        }
                    }

                    $row->primeCost = currency_Currencies::decorate($row->primeCost, $baseCurrencyCode, true);
                    $row->primeCost = ($rec->primeCost === 0 && cat_BomDetails::fetchField("#bomId = {$rec->id}", 'id')) ? "<b class='red'>???</b>" : "<b>{$row->primeCost}</b>";
                    $row->primeCost .= tr("|*, <i>|при тираж|* {$row->quantityForPrice} {$shortUom}</i>");
                    if(!empty($row->primeCostWithOverheadCost)){
                        $row->primeCostWithOverheadCost = currency_Currencies::decorate($row->primeCostWithOverheadCost, $baseCurrencyCode, true);
                    }
                }

                if ($mvc->haveRightFor('recalcselfvalue', $rec)) {
                    $row->primeCost .= ht::createLink('', array($mvc, 'RecalcSelfValue', $rec->id), false, 'ef_icon=img/16/arrow_refresh.png,title=Преизчисляване на себестойността');
                }

                if ($rec->isComplete == 'auto') {
                    $autoValue = cat_Setup::get('DEFAULT_BOM_IS_COMPLETE');
                    $row->isComplete = $mvc->getFieldType('isComplete')->toVerbal($autoValue);
                    $row->isComplete = "<span class='blueText'>{$row->isComplete}</span>";
                    $row->isComplete = ht::createHint($row->isComplete, 'Стойността е автоматично определена', 'notice', false);
                }

                $transferValues = $transferHint = array();
                foreach (array('transferNotes' => 'BOM_TRANSFER_NOTES', 'transferBomNotes' => 'BOM_TRANSFER_RECIPE_NOTES') as $field => $configKey) {
                    $transferValues[$field] = static::getTransferSettingValue($rec, $field, $configKey);
                    $transferHint[$field] = "<b>{$mvc->getFieldType($field)->toVerbal($transferValues[$field])}</b>";
                    if (($rec->{$field} ?? 'auto') == 'auto') {
                        $transferHint[$field] = "<span class='blueText'>{$transferHint[$field]} <span style='font-weight:normal'>(" . tr('автом.') . ')</span></span>';
                    }
                }

                if (!Mode::is('printing') && !Mode::is('pdf') && !Mode::is('text', 'xhtml') && !Mode::is('text', 'plain')) {
                    $hint = new core_ET(tr("|*<table>
                        <tr><td class='aright' style='font-weight:normal'>|Описанията на артикулите|*:</td><td>[#transferNotes#]</td></tr>
                        <tr><td class='aright' style='font-weight:normal'>|Забележката от рецептата|*:</td><td>[#transferBomNotes#]</td></tr>
                    </table>"));
                    $hint->placeArray($transferHint);

                    // Ако и двете настройки са с една и съща стойност, тя се показва до иконата
                    $commonVerbal = '';
                    if (countR(array_unique($transferValues)) == 1) {
                        $commonValue = reset($transferValues);
                        $commonVerbal = $mvc->getFieldType('transferNotes')->toVerbal($commonValue);
                        if (($rec->transferNotes ?? 'auto') == 'auto' && ($rec->transferBomNotes ?? 'auto') == 'auto') {
                            $commonVerbal = "<span class='blueText'>{$commonVerbal}</span>";
                        }
                    }

                    $holderAttr = array('style' => 'margin-left:2px;margin-right:4px');
                    $row->transferInfo = ht::createHint($commonVerbal, $hint, 'notice', false, array('isHtml' => true, 'class' => 'left'), $holderAttr);
                }

                if(isset($rec->regeneratedFromId)){
                    $row->regeneratedFromId = cat_Boms::getLink($rec->regeneratedFromId, 0);
                }

                if(isset($rec->clonedFromId) && empty($rec->prototypeId)){
                    $row->clonedFromId = cat_Boms::getLink($rec->clonedFromId, 0);
                }

                if(isset($rec->prototypeId)){
                    $row->prototypeId = cat_Boms::getLink($rec->prototypeId, 0);
                    unset($row->clonedFromId);
                }
            }
        }
    }
    
    
    /**
     * Връща информация с ресурсите използвани в технологичната рецепта
     *
     * @param mixed $id - ид или запис
     * @param double $quantity - ид или запис
     * @param datetime $date - ид или запис
     * @param double|null $jobQuantity - к-во от заданието
     * @param bool $calcPrimeCost - дали да се смята и себестойността, или само материалите
     *
     * @return array $res - Информация за рецептата
     *               ->quantity - к-во
     *               ->resources
     *               o $res->productId      - ид на материала
     *               o $res->type           - вложим или отпаден материал
     *               o $res->baseQuantity   - начално количество наматериала (к-во в опаковка по брой опаковки)
     *               o $res->propQuantity   - пропорционално количество на ресурса (к-во в опаковка по брой опаковки)
     */
    public static function getResourceInfo($id, $quantity, $date, $jobQuantity = null, $calcPrimeCost = true)
    {
        $resources = $materials = array();
        
        expect($rec = static::fetchRec($id));
        $resources['quantity'] = ($rec->quantity) ? $rec->quantity : 1;
        $resources['expenses'] = null;

        try{
            $jQuantity = !empty($jobQuantity) ? $jobQuantity : $quantity;
            $resources['primeCost'] = static::getBomPrice($id, $quantity, 0, 0, $date, price_ListRules::PRICE_LIST_COST, $materials, $jQuantity, $calcPrimeCost);
        } catch(core_exception_Expect $e){
            reportException($e);
            $resources['primeCost'] = null;
        }

        $resources['resources'] = array_values($materials);

        if (is_array($materials)) {
            $uRecs = array();
            $uQuery = cat_UoM::getQuery();
            $uQuery->in('id', arr::extractValuesFromArray($materials, 'packagingId'));
            $uQuery->show('id,round');
            while($uRec = $uQuery->fetch()) {
                $uRecs[$uRec->id] = $uRec->round;
            }

            foreach ($materials as &$m) {
                if ($m->propQuantity != cat_BomDetails::CALC_ERROR) {
                    $m->propQuantity /= $m->quantityInPack;
                }

                if ($m->propQuantity != cat_BomDetails::CALC_ERROR) {
                    $round = isset($uRecs[$m->packagingId]) ? $uRecs[$m->packagingId] : 0;
                    $m->propQuantity = round($m->propQuantity, $round);
                }
            }
        }

        $expenses = $rec->expenses;
        if(!$expenses){
            $defaultOverheadCost = cat_Products::getDefaultOverheadCost($rec->productId);
            $expenses = $defaultOverheadCost['overheadCost'];
        }

        if ($expenses) {
            $resources['expenses'] = $expenses;
        }
        
        // Връщаме намерените ресурси
        return $resources;
    }
    
    
    /**
     * Функция, която се извиква преди активирането на документа
     */
    protected static function on_BeforeActivation($mvc, $res)
    {
        if ($res->id) {
            if (!cat_BomDetails::count("#bomId = {$res->id} AND (#type = 'input' || #type = 'stage')")) {
                core_Statuses::newStatus('Рецептатата не може да се активира, докато няма поне един вложим ресурс или етап', 'warning');
                
                return false;
            }
        }
    }
    
    
    /**
     * Ф-я за добавяне на нова рецепта към артикул
     *
     * @param mixed   $productId - ид или запис на производим артикул
     * @param int   $quantity    - количество за което е рецептата
     * @param array $details     - масив с обекти за детайли
     *                        ->productId   - ид на ресурс
     *                        ->type         - действие с ресурса: влагане/отпадък, ако не е подаден значи е влагане
     *                        ->stageId      - опционално, към кой производствен етап е детайла
     *                        ->baseQuantity - начално количество на ресурса
     *                        ->propQuantity - пропорционално количество на ресурса
     * @param string  $notes   - забележки
     * @param float $expenses  - процент режийни разходи
     *
     * @return int $id         - ид на новосъздадената рецепта
     */
    public static function createNewDraft($productId, $quantity, $originId, $details = array(), $notes = null, $expenses = null)
    {
        // Проверка на подадените данни
        expect($pRec = cat_Products::fetchRec($productId));
        expect($pRec->canManifacture == 'yes', $pRec);
        $origin = doc_Containers::getDocument($originId);
        $type = ($origin->isInstanceOf('planning_Jobs')) ? 'production' : 'sales';
        
        $Double = cls::get('type_Double');
        $Richtext = cls::get('type_Richtext');

        $originRec = $origin->rec();
        $rec = (object) array('productId' => $productId,
            'type' => $type,
            'originId' => $originId,
            'folderId' => $originRec->folderId ?? null,
            'threadId' => $originRec->threadId ?? null,
            'quantity' => $Double->fromVerbal($quantity),
            'expenses' => $expenses);
        if ($notes) {
            $rec->notes = $Richtext->fromVerbal($notes);
        }
        
        // Ако има данни за детайли, проверяваме дали са валидни
        if (countR($details)) {
            foreach ($details as &$d) {
                expect(!empty($d->productId));
                expect(cat_Products::fetch($d->productId));
                $d->type = !empty($d->type) ? $d->type : 'input';
                expect(in_array($d->type, array('input', 'pop', 'subProduct')));
                
                $d->baseQuantity = $Double->fromVerbal($d->baseQuantity ?? null);
                $d->propQuantity = $Double->fromVerbal($d->propQuantity ?? null);
                $d->quantityInPack = $Double->fromVerbal($d->quantityInPack ?? null);
                expect($d->baseQuantity || $d->propQuantity);
            }
        }
        
        // Ако всичко е наред, записваме мастъра на рецептата
        $rec->cloneDetails = true;
        $id = self::save($rec);
        
        // За всеки детайл, добавяме го към рецептата
        if (countR($details)) {
            foreach ($details as $d1) {
                $d1->bomId = $id;
                $fields = array();
                if (cls::get('cat_BomDetails')->isUnique($d1, $fields)) {
                    cat_BomDetails::save($d1);
                }
            }
        }
        
        // Връщаме ид-то на новосъздадената рецепта
        return $id;
    }
    
    
    /**
     * Форсира изчисляването на себестойността по рецептата
     */
    public function act_RecalcSelfValue()
    {
        $this->requireRightFor('recalcselfvalue');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('recalcselfvalue');
        
        $rec->modifiedOn = dt::now();
        $this->save_($rec, 'modifiedOn');
        
        return new Redirect(array($this, 'single', $id), '|Себестойността е преизчислена|*!');
    }
    
    
    /**
     * Създава дефолтната рецепта за артикула.
     * Проверява за артикула може ли да се създаде дефолтна рецепта,
     * ако може затваря предишната дефолтна рецепта (ако е различна) и създава нова
     * активна рецепта с подадените данни.
     *
     * @param mixed $productId - ид на артикул
     *
     * @return null|int
     */
    public static function createDefault($productId)
    {
        $pRec = cat_Products::fetchRec($productId);
        $Driver = cat_Products::getDriver($productId);
        $bomInfo = $Driver->getDefaultBom($pRec);
       
        // Ако има информация за дефолтна рецепта
        if ($bomInfo) {
            $hash = md5(serialize($bomInfo));
            $details = array();
            $error = array();
            $hasInputMats = false;
            
            // И има материали
            if (is_array($bomInfo['materials'])) {
                foreach ($bomInfo['materials'] as $matRec) {
                    
                    // Имали артикул с такъв код
                    if (!$prod = cat_Products::getByCode($matRec->code)) {
                        $error[$matRec->code] = $matRec->code;
                        continue;
                    }
                    
                    // Подготвяме детайлите на рецептата
                    $nRec = new stdClass();
                    $nRec->productId = $prod->productId;
                    $nRec->baseQuantity = $matRec->baseQuantity;
                    $nRec->propQuantity = $matRec->propQuantity;
                    $nRec->quantityInPack = 1;
                    $nRec->type = ($matRec->waste) ? 'pop' : (($matRec->isSubProduct) ? 'subProduct' : 'input');
                    $nRec->packagingId = cat_Products::fetchField($prod->productId, 'measureId');
                    if (isset($prod->packagingId)) {
                        $nRec->packagingId = $prod->packagingId;
                        if ($packRec = cat_products_Packagings::getPack($prod->productId, $prod->packagingId)) {
                            $nRec->quantityInPack = $packRec->quantity;
                        }
                    }
                    
                    // Форсираме производствения етап
                    $details[] = $nRec;
                    
                    if ($nRec->type == 'input') {
                        $hasInputMats = true;
                    }
                }
            }
            
            // Ако някой от артикулите липсва, не създаваме нищо
            if (countR($error)) {
                $string = implode(',', $error);
                $error = "Базовата рецепта не може да бъде създадена|*, |защото материалите с кодове|*: <b>{$string}</b> |не са въведени в системата|*";
                expect(false, $error);
                
                return;
            }
            
            // Ако няма вложими материали, не създаваме рецепта
            if ($hasInputMats === false) {
                $error = 'Базовата рецепта не може да бъде създадена|*, |защото не са подадени вложими материали|*, |а само отпадаци|*';
                expect(false, $error);
                
                return;
            }
            
            // Ако има стара активна дефолтна рецепта със същите данни не правим нищо
            if ($oldRec = static::fetch("#productId = {$pRec->id} AND #state = 'active'  AND #hash IS NOT NULL")) {
                
                // Ако дефолтната рецепта е различна от текущата дефолтна затваряме я
                if ($oldRec->hash != $hash) {
                    $oldRec->state = 'closed';
                    static::save($oldRec);
                }
            }
            
            // Създаваме нова дефолтна рецепта от системния потребител
            core_Users::forceSystemUser();
            $bomId = static::createNewDraft($pRec->id, $bomInfo['quantity'], $pRec->containerId, $details, 'Автоматична рецепта', $bomInfo['expenses']);
            $bomRec = static::fetchRec($bomId);
            $bomRec->state = 'active';
            $bomRec->hash = $hash;
            static::save($bomRec);
            core_Users::cancelSystemUser();
            doc_Threads::doUpdateThread($bomRec->threadId);
            
            return $bomRec->id;
            
        }
        
        return null;
    }
    
    
    /**
     * Балонче за вида на рецептата/заданието - червеникаво за разпад,
     * зеленикаво за производството. Ползва се и от двата таба
     * (@see planning_GenericMapper), и от заданията (@see planning_Jobs)
     *
     * Кой от двата стила важи, се определя от класа - рецептата за разпад е
     * винаги разпад. Заданията обаче са и за производство, и за разпад, затова
     * за тях решава видът в записа
     *
     * @param string|null   $typeVerbal - какво да пише в балончето
     * @param mixed         $mvc        - клас (име или инстанция), чийто вид се показва
     * @param stdClass|null $rec        - записът; нужен е само за класовете,
     *                                    които са и за производство, и за разпад
     *
     * @return string|null
     */
    public static function renderTypeBadge($typeVerbal, $mvc = null, $rec = null)
    {
        if (empty($typeVerbal)) return $typeVerbal;

        $Mvc = (is_object($mvc) || is_string($mvc)) ? cls::get($mvc) : null;
        $isDisassembly = ($Mvc instanceof cat_DisassemblyBoms) || (($rec->type ?? null) == 'disassembly');

        return static::renderBadge($typeVerbal, $isDisassembly);
    }


    /**
     * Балонче с текст - зеленикаво или червеникаво. Единственото място, което
     * слага класовете му (@see .type-badge в css/common.scss)
     *
     * @param string|null $text
     * @param bool        $isRed
     * @param string|null $color - друг цвят: blue, amber, purple, teal или gray
     *
     * @return string|null
     */
    public static function renderBadge($text, $isRed = false, $color = null)
    {
        if (empty($text)) return $text;

        $class = $isRed ? 'type-badge type-badge-red' : 'type-badge';
        if (!$isRed && in_array($color, array('blue', 'amber', 'purple', 'teal', 'gray'), true)) {
            $class .= " type-badge-{$color}";
        }

        return "<span class='{$class}'>{$text}</span>";
    }


    /**
     * Подготвяне на рецептите за един артикул
     *
     * @param stdClass $data
     *
     * @return void
     */
    public function prepareBoms(&$data)
    {
        // Технологичните рецепти и тези за разпад (@see #Tsk9167) вървят в една
        // таблица - разликата се вижда в колонката "Вид". Ключовете се префиксират,
        // защото ид-тата на двата мениджъра се застъпват, а plg_RowTools2 търси
        // записа в $data->recs по ключа на реда
        $data->rows = $data->recs = array();
        $bomSections = array(array('mvc'    => $this,
                                   'prefix' => 'b',
                                   'type'   => null,
                                   'isDisassembly' => false,
            ), array('mvc'    => cls::get('cat_DisassemblyBoms'),
                    'prefix' => 'd',
                    'type'   => 'Разпад',
                    'isDisassembly' => true,),
        );

        // Първо се събират записите от двата мениджъра - лимит на ниво заявка не
        // може да обхване две отделни таблици, затова пейджърът се прилага после
        // върху общия списък (@see core_Pager::isOnPage)
        $allRecs = array();
        foreach ($bomSections as $section) {
            $query = $section['mvc']->getQuery();
            $query->where("#productId = {$data->masterId}");
            $query->where("#state != 'rejected'");
            $query->XPR('orderByState', 'int', "(CASE #state WHEN 'active' THEN 1 WHEN 'closed' THEN 2 ELSE 3 END)");
            $query->orderBy('orderByState', 'ASC');

            while ($rec = $query->fetch()) {
                $allRecs[] = array('rec' => $rec, 'section' => $section);
            }
        }

        $data->Pager = cls::get('core_Pager', array('itemsPerPage' => 20));
        $data->Pager->setPageVar('cat_Products', $data->masterId, 'cat_Boms');
        $data->Pager->itemsCount = countR($allRecs);

        foreach ($allRecs as $item) {

            // isOnPage() брои по едно извикване на запис - вика се точно веднъж
            // за всеки, преди по-скъпото recToVerbal()
            if (!$data->Pager->isOnPage()) continue;

            $rec = $item['rec'];
            $section = $item['section'];
            $key = $section['prefix'] . $rec->id;
            $row = $section['mvc']->recToVerbal($rec);

            $typeVerbal = isset($section['type']) ? tr($section['type']) : ($row->type ?? null);
            $row->type = static::renderTypeBadge($typeVerbal, $section['mvc'], $rec);

            // Състоянието се вижда само по цвета на реда, който не стига до LLM
            if (Mode::is('renderForLlm')) {
                $row->title = $row->title . ' ' . doc_plg_LlmExportable::systemNote('state ' . ($rec->state ?? ''));
            }

            $data->recs[$key] = $rec;
            $data->rows[$key] = $row;
        }

        $masterRec = $data->masterData->rec;
        if ($masterRec->canManifacture != 'yes') {
            $data->notManifacturable = true;
        }

        // Табът се показва, ако артикулът е производим и/или складируем+вложим
        // (т.е. може да се разпада), или ако вече има някакви рецепти
        $data->canBeDisassembled = $masterRec->canStore == 'yes' && $masterRec->canConvert == 'yes';
        $showTab = (($data->notManifacturable ?? false) !== true) || $data->canBeDisassembled || countR($data->rows);

        if (!haveRole('ceo,sales,cat,planning') || !$showTab) {
            $data->hide = true;

            return;
        }

        $data->TabCaption = 'Рецепти';
        $data->Tab = 'top';

        // Проверяваме можем ли да добавяме нови рецепти
        if ($this->haveRightFor('add', (object) array('productId' => $data->masterId, 'originId' => $data->masterData->rec->containerId))) {
            $data->addUrl1 = array('cat_Boms', 'add', 'productId' => $data->masterData->rec->id, 'originId' => $data->masterData->rec->containerId, 'type' => 'sales', 'ret_url' => true);
            $data->addUrl2 = array('cat_Boms', 'add', 'productId' => $data->masterData->rec->id, 'originId' => $data->masterData->rec->containerId, 'type' => 'instant', 'ret_url' => true);
        }

        // Рецепта за разпад - на артикула, който се разпада (@see #Tsk9167)
        if (cat_DisassemblyBoms::haveRightFor('add', (object) array('productId' => $data->masterId, 'originId' => $data->masterData->rec->containerId))) {
            $data->addUrlDisassembly = array('cat_DisassemblyBoms', 'add', 'productId' => $data->masterData->rec->id, 'originId' => $data->masterData->rec->containerId, 'ret_url' => true);
        }
    }
    
    
    /**
     * Рендиране на рецептите на един артикул
     *
     * @param stdClass $data
     * @return core_ET
     */
    public function renderBoms($data)
    {
        if (!empty($data->hide)) return;
        
        $tpl = getTplFromFile('crm/tpl/ContragentDetail.shtml');

        // В таб 'Употреба' заглавието се слага от planning_GenericMapper::renderResources,
        // защото там таблицата е с друг смисъл - рецептите, в които артикулът участва
        if (empty($data->fromConvertable)) {
            $tpl->append(tr('Всички рецепти'), 'title');
        }

        // Ако артикула не е производим, показваме в детайла. При вложим+складируем
        // артикул табът е там заради рецептите за разпад, а не по погрешка -
        // затова не го маркираме като проблемен (@see #Tsk9167)
        if (!empty($data->notManifacturable) && empty($data->canBeDisassembled)) {
            $tpl->append(" <span class='red small'>(" . tr('Артикулът не е производим') . ')</span>', 'title');
            $tpl->append('state-rejected', 'TAB_STATE');
        }

        // Технологичните рецепти и тези за разпад са в обща таблица - различават
        // се по колонката "Вид" (@see #Tsk9167)
        $data->listFields = arr::make('title=Рецепта,type=Вид,action=Като,quantity=К-во,createdBy=От||By,createdOn=На');
        $table = cls::get('core_TableView', array('mvc' => $this));
        $this->invoke('BeforeRenderListTable', array($tpl, &$data));
        $details = $table->get($data->rows, $data->listFields);
        if (!empty($data->Pager)) {
            $details->append($data->Pager->getHtml());
        }
        $tpl->append($details, 'content');

        if(!Mode::isReadOnly()){
            if (isset($data->addUrl1)) {
                $addBtn = ht::createBtn('Търговска', $data->addUrl1, false, false, "ef_icon={$this->singleIcon},title=Добавяне на нова търговска технологична рецепта");
                $tpl->append($addBtn, 'toolbar');
            }
            
            if (isset($data->addUrl2)) {
                $addBtn = ht::createBtn('Моментна', $data->addUrl2, false, false, "ef_icon={$this->singleIcon},title=Добавяне на нова моментна технологична рецепта");
                $tpl->append($addBtn, 'toolbar');
            }

            if (isset($data->addUrlDisassembly)) {
                $addBtn = ht::createBtn('За разпад', $data->addUrlDisassembly, false, false, 'ef_icon=img/16/article_decay.png,title=Добавяне на нова рецепта за разпад');
                $tpl->append($addBtn, 'toolbar');
            }
        }
        
        return $tpl;
    }
    
    
    /**
     * Параметрите за нова рецепта от документ-източник, като бутона в таба "Рецепти" на артикула
     *
     * @param int $containerId - контейнер на източника
     *
     * @return array|null - null, ако източникът не е артикул
     */
    public static function getAddParamsFromSource($containerId)
    {
        $Source = doc_Containers::getDocument($containerId);
        if (!$Source->isInstanceOf('cat_Products')) {

            return null;
        }

        return array('productId' => $Source->that, 'originId' => $containerId, 'type' => 'sales');
    }


    /**
     * Клонира и разпъва рецептата на един артикул към друг
     *
     * @param int $fromProductId
     * @param int $toProductId
     * 
     * @return int|null
     */
    public static function cloneBom($fromProductId, $toProductId)
    {
        $toProductRec = cat_Products::fetchRec($toProductId);
        $activeBom = cat_Products::getLastActiveBom($fromProductId, 'sales');
        
        // Ако има рецепта за клониране
        if ($activeBom) {
            $nRec = clone $activeBom;
            $nRec->folderId = $toProductRec->folderId;
            $nRec->threadId = $toProductRec->threadId;
            $nRec->productId = $toProductRec->id;
            $nRec->originId = $toProductRec->containerId;
            $nRec->state = 'draft';
            $nRec->clonedFromId = $activeBom->id;
            // Като при бутона за клониране: без данните за активирането и полетата, които рецептата не клонира
            $skipFields = array('id', 'modifiedOn', 'modifiedBy', 'createdOn', 'createdBy', 'containerId', 'prototypeId', 'activatedOn', 'activatedBy');
            $skipFields = array_merge($skipFields, arr::make(cls::get('cat_Boms')->fieldsNotToClone));
            foreach ($skipFields as $fld) {
                unset($nRec->{$fld});
            }

            if (static::save($nRec)) {
                cls::get('cat_Boms')->invoke('AfterSaveCloneRec', array($activeBom, &$nRec));
                self::replaceClonedBomProducts($nRec, $activeBom);
            } else {
                core_Statuses::newStatus('|Грешка при клониране на запис', 'warning');
            }
            
            return $nRec->id;
        }
        
        return null;
    }
    
    
    /**
     * Връща допустимите параметри за формулите
     *
     * @param int $productId - запис
     * @return array $res    - допустимите параметри с техните стойностти
     */
    public static function getProductParams($productId)
    {
        // Параметрите на артикула не се променят в рамките на един хит
        if (array_key_exists($productId, static::$productParamsCache)) {

            return static::$productParamsCache[$productId];
        }

        $params = cat_Products::getParams($productId);
        $params = cond_type_Formula::tryToCalcAllFormulas($params);
        $res = cat_Params::getFormulaParamMap($params);

        if (countR($res)) {
            $res = array($productId => $res);
        }
        static::$productParamsCache[$productId] = $res;

        return $res;
    }


    /**
     * Изчиства кеша на формулните параметри
     *
     * @param int|null $productId - ид на артикул или NULL за всички
     *
     * @return void
     */
    public static function clearProductParamsCache($productId = null)
    {
        if (isset($productId)) {
            unset(static::$productParamsCache[$productId]);
        } else {
            static::$productParamsCache = array();
        }
    }
    
    
    /**
     * Пушва параметри в началото на масива
     *
     * @param array $array
     * @param array $params
     *
     * @return void
     */
    public static function pushParams(&$array, $params)
    {
        if (is_array($params) && countR($params)) {
            $array = $params + $array;
        }
    }
    
    
    /**
     * Маха параметър от масива
     *
     * @param array  $array
     * @param string $key
     *
     * @return void
     */
    public static function popParams(&$array, $key)
    {
        unset($array[$key]);
    }
    
    
    /**
     * Връща контекста на параметрите
     *
     * @param array $params
     * @return array $scope
     */
    public static function getScope($params)
    {
        $scope = array();
        
        if (is_array($params)) {
            foreach ($params as $arr) {
                if (is_array($arr)) {
                    foreach ($arr as $k => $v) {
                        if (!isset($scope[$k])) {
                            $scope[$k] = $v;
                        }
                    }
                }
            }
        }
        
        return $scope;
    }


    /**
     * Връща цената на материала за рецептата
     *
     * @param string       $type        - типа за която рецепта ще проверяваме
     * @param int          $productId   - ид на артикула
     * @param float        $quantity    - количество за което искаме цената
     * @param datetime     $date        - към коя дата
     * @param int          $priceListId - по кой ценоразпис
     *
     * @return float|FALSE $price   - намерената цена или FALSE ако няма
     */
    private static function getPriceForBom($type, $productId, $quantity, $date, $priceListId)
    {
        // Ако търсим цената за търговска рецепта
        if ($type == 'sales') {
            
            // Първо проверяваме имали цена по политиката
            $price = price_ListRules::getPrice($priceListId, $productId, null, $date);
            $pRec = cat_Products::fetch($productId, 'generic,canStore');
            if (!isset($price)) {
                
                // Ако няма, търсим по последната търговска рецепта, ако има
                if ($salesBom = cat_Products::getLastActiveBom($productId, 'sales')) {
                    $price = static::getBomPrice($salesBom, $quantity, 0, 0, $date, $priceListId);
                }
            }
            
            if (!isset($price)) {
                if($pRec->generic == 'yes'){
                    $price = planning_GenericMapper::getAvgPriceEquivalentProducts($productId, $date);
                }
            }
            
            // Ако и по рецепта няма тогава да гледа по складова
            if (!isset($price)) {
                
                // Ако артикула е складируем търсим средната му цена във всички складове, иначе търсим в незавършеното производство
                if ($pRec->canStore == 'yes') {
                    $price = cat_Products::getWacAmountInStore(1, $productId, $date);
                } else {
                    $price = planning_GenericMapper::getWacAmountInProduction(1, $productId, $date);
                }
                
                if (isset($price) && $price < 0) {
                    $price = null;
                }
            }
        } else {
            // Ако артикула е складируем търсим средната му цена във всички складове, иначе търсим в незавършеното производство
            $pRec = cat_Products::fetch($productId, 'generic,canStore');
            if ($pRec->canStore == 'yes') {
                $price = cat_Products::getWacAmountInStore(1, $productId, $date);
            } else {
                $price = planning_GenericMapper::getWacAmountInProduction(1, $productId, $date);
            }
            
            if (!isset($price)) {
                // Ако няма такава, търсим по последната работна рецепта, ако има
                if ($prodBom = cat_Products::getLastActiveBom($productId, 'production,instant,sales')) {
                    $price = static::getBomPrice($prodBom, $quantity, 0, 0, $date, $priceListId);
                }
            }
            
            if (!isset($price)) {
                if ($pRec->generic == 'yes') {
                    $price = planning_GenericMapper::getAvgPriceEquivalentProducts($productId, $date);
                }
            }
            
            // В краен случай взимаме мениджърската себестойност
            if (!isset($price)) {
                $price = price_ListRules::getPrice($priceListId, $productId, null, $date);
            }
        }
        
        // Ако няма цена връщаме FALSE
        if (!isset($price)) return false;
        if (!$quantity) return false;
        
        // Умножаваме цената по количеството
        if($quantity != cat_BomDetails::CALC_ERROR){
            $price *= $quantity;
        } else {
            return false;
        }

        // Връщаме намерената цена
        return $price;
    }
    
    
    /**
     * Изчислява сумата на реда и я записва
     *
     * @param stdClass $rec           - Записа на реда
     * @param array    $params        - Параметрите за реда
     * @param float    $t             - Тиража
     * @param float    $q             - Изчислимото количество
     * @param datetime     $date          - Към коя дата
     * @param int      $priceListId   - ид на ценоразпис
     * @param bool     $savePriceCost - дали да кешираме изчислената цена
     * @param array    $materials     - масив със сумираните вложени материали
     * @param bool     $calcPrice     - дали да се търси цена, или само да се съберат материалите
     *
     * @return float|FALSE $price   - намерената цена или FALSE ако не можем
     */
    private static function getRowCost($rec, $params, $t, $q, $date, $priceListId, $savePriceCost = false, &$materials = array(), $collectMaterials = false, $calcPrice = true)
    {
        // Изчисляваме количеството ако можем
        $rowParams = self::getProductParams($rec->productId);
        self::pushParams($params, $rowParams);
        $doTouchRec = !(($rec->state ?? null) == 'rejected');

        $scope = self::getScope($params);
        $rQuantity = cat_BomDetails::calcExpr($rec->propQuantity, $scope);
        if ($rQuantity != cat_BomDetails::CALC_ERROR) {
            
            // Искаме количеството да е за единица, не за опаковка
            $rQuantity *= $rec->quantityInPack;
        }

        // Сумираме какви количества ще вложим към материалите
        if ($collectMaterials === true && $rec->type != 'stage') {
            $index = "{$rec->productId}|{$rec->type}";
            if (!isset($materials[$index])) {
                $materials[$index] = (object) array('productId' => $rec->productId,
                    'notes' => array(),
                    'packagingId' => $rec->packagingId,
                    'quantityInPack' => $rec->quantityInPack,
                    'type' => $rec->type,
                    'genericProductId' => planning_GenericProductPerDocuments::getRec('cat_BomDetails', $rec->id),
                );

                if ($rQuantity != cat_BomDetails::CALC_ERROR) {
                    $materials[$index]->propQuantity = $t * $rQuantity;
                } else {
                    $materials[$index]->propQuantity = $rQuantity;
                }
            } else {
                $d = &$materials[$index];

                if ($rQuantity != cat_BomDetails::CALC_ERROR) {
                    $d->propQuantity += $t * $rQuantity;
                } else {
                    $d->propQuantity = $rQuantity;
                }
            }

            // Добавят се и забележките при нужда
            if(!empty($rec->description) && array_key_exists($index, $materials)){
                if(!empty($rec->_transferNotes)){
                    $materials[$index]->notes[] = $rec->description;
                }
            }
        }
        
        // Какъв е типа на рецептата
        $type = static::fetchField($rec->bomId, 'type');
        
        // Ако реда не е етап а е материал или отпадък
        if ($rec->type != 'stage' && $calcPrice === false) {
            $price = null;
        } elseif ($rec->type != 'stage') {
            if (in_array($rec->type, array('pop', 'subProduct'))) {
                
                // Ако е отпадък или субпродукт търсим твърдо мениджърската себестойност
                $price = price_ListRules::getPrice(price_ListRules::PRICE_LIST_COST, $rec->productId, $rec->packagingId, $date);
                if (!isset($price)) {
                    $price = false;
                } else {
                    $price *= $q * $rQuantity;
                }
            } else {
                if ($rQuantity != cat_BomDetails::CALC_ERROR) {
                    $q1 = $q * $rQuantity;
                } else {
                    $q1 = $rQuantity;
                }

                // Ако не е търсим най-подходящата цена за рецептата
                $price = self::getPriceForBom($type, $rec->productId, $q1, $date, $priceListId);
            }
            
            // Записваме намерената цена
            if ($savePriceCost === true) {
                $primeCost = ($price === false) ? null : $price;
                $params1 = $scope;
                
                // Ъпдейтваме кешираните стойност и параметри само при промяна
                if (trim((string) ($rec->primeCost ?? '')) != trim((string) $primeCost) || serialize($rec->params ?? null) != serialize($params1)) {
                    $rec->primeCost = $primeCost;
                    $rec->params = $params1;
                    
                    Mode::push("touchRec{$rec->bomId}", $doTouchRec);
                    Mode::push('dontUpdateKeywords', true);
                    cls::get('cat_BomDetails')->save_($rec, 'primeCost,params');
                    Mode::pop('dontUpdateKeywords');
                    Mode::pop("touchRec{$rec->bomId}");
                }
            }
        } else {
            $price = null;
            if (isset($rec->coefficient)) {
                if ($rQuantity != cat_BomDetails::CALC_ERROR) {
                    $rQuantity /= $rec->coefficient;
                } else {
                    $rQuantity = 0;
                }
            }
            
            // Ако е етап, новите параметри са неговите данни + количестото му по тиража
            $flag = false;
            if (!array_key_exists($rec->productId, $params)) {
                $empty = array($rec->productId => array());
                self::pushParams($params, $empty);
                $flag = true;
            }
            $params[$rec->productId]['$T'] = ($rQuantity == cat_BomDetails::CALC_ERROR) ? $rQuantity : $t * $rQuantity;
            
            // Намираме кои редове са му детайли
            $query = cat_BomDetails::getQuery();
            $query->where("#parentId = {$rec->id} AND #bomId = {$rec->bomId}");
            $query->EXT('state', 'cat_Boms', 'externalName=state,externalKey=bomId');
            $query->orderBy("position", 'ASC');

            // За всеки детайл
            while ($dRec = $query->fetch()) {
                $dRec->_transferNotes = $rec->_transferNotes;

                // Опитваме се да намерим цената му
                if($rQuantity != cat_BomDetails::CALC_ERROR){
                    $dRec->primeCost = self::getRowCost($dRec, $params, $t * $rQuantity, $q * $rQuantity, $date, $priceListId, $savePriceCost, $materials, $collectMaterials, $calcPrice);
                } else {
                    $dRec->primeCost = null;

                    if($collectMaterials === true && $dRec->type != 'stage'){
                        $index = "{$dRec->productId}|{$dRec->type}";
                        if (!isset($materials[$index])) {
                            $materials[$index] = (object) array('productId' => $dRec->productId,
                                'packagingId' => $dRec->packagingId,
                                'quantityInPack' => $dRec->quantityInPack,
                                'type' => $dRec->type,
                                'genericProductId' => planning_GenericProductPerDocuments::getRec('cat_BomDetails', $dRec->id),
                            );
                            $materials[$index]->propQuantity = 0;
                        } else {
                            $d = &$materials[$index];
                            $d->propQuantity += 0;
                        }
                    }
                }

                // Ако няма цена връщаме FALSE
                if ($dRec->primeCost === false) {
                    $price = false;
                }
                
                // Добавяме цената на реда към цената на етапа
                if ($dRec->primeCost !== false && $price !== false) {
                    $price += $dRec->primeCost;
                }
            }
            
            // Попваме данните, за да кешираме оригиналните
            if ($flag === true) {
                self::popParams($params, $rec->productId);
            }
            
            // Кешираме параметрите само при нужда
            if ($savePriceCost === true) {
                $scope = static::getScope($params);
                $params1 = $scope;
                
                if (serialize($rec->params) != serialize($params1)) {
                    $rec->params = $params1;
                    
                    Mode::push("touchRec{$rec->bomId}", $doTouchRec);
                    Mode::push('dontUpdateKeywords', true);
                    cls::get('cat_BomDetails')->save_($rec, 'params');
                    Mode::pop('dontUpdateKeywords');
                    Mode::pop("touchRec{$rec->bomId}");
                }
            }
        }
        
        // Ако реда е отпадък то ще извадим цената му от себестойността
        if (in_array($rec->type, array('pop', 'subProduct')) && $price !== false) {
            $price *= -1;
        }
        
        self::popParams($params, $rec->productId);

        // Връщаме намерената цена
        return $price;
    }
    
    
    /**
     * Връща цената на артикул по рецепта
     *
     * @param int   $id          - ид на рецепта
     * @param float $quantity    - количеството
     * @param float $minDelta    - минималната търговска отстъпка
     * @param float $maxDelta    - максималната търговска надценка
     * @param datetime  $date        - към коя дата
     * @param int   $priceListId - ид на ценоразпис
     * @param array $materials   - какви материали са вложени
     * @param array $jobQuantity   - тираж на заданието
     * @param bool  $calcPrice     - false само събира материалите, без да търси цени
     *
     * @return FALSE|float - намерената цена или FALSE ако няма
     */
    public static function getBomPrice($id, $quantity, $minDelta, $maxDelta, $date, $priceListId, &$materials = array(), $jobQuantity = null, $calcPrice = true)
    {
        // Брояча против зацикляне важи само в рамките на едно изчисление от горно ниво
        if (static::$calcPriceDepth == 0) {
            static::$calcPriceCounter = array();
        }

        // Материалите се събират само ако извикващия ги иска
        $collectMaterials = (func_num_args() >= 7);

        static::$calcPriceDepth++;
        try {
            $price = static::calcBomPrice($id, $quantity, $minDelta, $maxDelta, $date, $priceListId, $materials, $collectMaterials, $jobQuantity, $calcPrice);
        } finally {
            static::$calcPriceDepth--;
        }

        return $price;
    }


    /**
     * Същинското изчисление на цената по рецепта
     *
     * @see cat_Boms::getBomPrice()
     *
     * @param bool $collectMaterials - дали да се събират вложените материали
     * @param bool $calcPrice        - false само събира материалите, без да търси цени
     *
     * @return FALSE|float - намерената цена или FALSE ако няма
     */
    protected static function calcBomPrice($id, $quantity, $minDelta, $maxDelta, $date, $priceListId, &$materials, $collectMaterials, $jobQuantity, $calcPrice = true)
    {
        $primeCost1 = $primeCost2 = null;
        
        // Трябва да има такъв запис
        expect($rec = static::fetchRec($id));

        if(!array_key_exists($rec->id, static::$calcPriceCounter)){
            static::$calcPriceCounter[$rec->id] = 1;
        } else {
            static::$calcPriceCounter[$rec->id]++;
        }

        // Ако случайно изчисляването на рецептата е зациклило да се прекъсне да не върти вечно
        if(static::$calcPriceCounter[$rec->id] > 500){

            throw new core_exception_Expect("Има проблем при изчисляването на рецептата:|* #Bom{$rec->id}", 'Несъответствие');
        }

        $savePrimeCost = false;
        $bomQuantity = ($rec->quantityForPrice) ? $rec->quantityForPrice : $rec->quantity;
        
        if ($calcPrice === true && $minDelta === 0 && $maxDelta === 0 && $priceListId == price_ListRules::PRICE_LIST_COST && $bomQuantity == $quantity) {
            $savePrimeCost = true;
        }
        
        if (!$rec->quantity) {
            $rec->quantity = 1;
        }
        
        $quantity /= $rec->quantity;

        // Количеството за което изчисляваме е 1-ца
        $q = 1;
        
        // Изчисляваме двата тиража (минимум и максимум)
        $t1 = $quantity / self::PRICE_COEFFICIENT;
        $t2 = $quantity * self::PRICE_COEFFICIENT;
        
        // Намираме всички детайли от първи етап
        $query = cat_BomDetails::getQuery();
        $query->where("#bomId = {$rec->id}");
        $query->where('#parentId IS NULL');
        $query->orderBy("position", 'ASC');
        $query->EXT('state', 'cat_Boms', 'externalName=state,externalKey=bomId');
        $details = $query->fetchAll();
        
        // Ако изчисляваме цената на рецептата по себестойност, ще кешираме изчислените цени на редовете
        $canCalcPrimeCost = true;

        $transferNotes = static::shouldTransferNotes($rec, 'transferNotes', 'production');

        // Параметрите са на продукта на рецептата - едни и същи са за всички редове
        $bomProductParams = static::getProductParams($rec->productId);

        // За всеки от тях
        if (is_array($details)) {
            foreach ($details as $dRec) {
                $dRec->_transferNotes = $transferNotes;

                $params = array();
                $pushParams = $bomProductParams;
                $pushParams[$rec->productId]['$T'] = $quantity;

                $jQuantity = !empty($jobQuantity) ? $jobQuantity : $rec->quantityForPrice;
                $pushParams[$rec->productId]['$тираж_задание'] = $jQuantity;
                $pushParams[$rec->productId]['$T'] = $quantity;
                self::pushParams($params, $pushParams);

                // Опитваме се да намерим себестойността за основното количество
                $rowCost1 = self::getRowCost($dRec, $params, $quantity, $q, $date, $priceListId, $savePrimeCost, $materials, $collectMaterials, $calcPrice);

                // Ако няма връщаме FALSE
                if ($rowCost1 === false) {
                    $canCalcPrimeCost = false;
                }
                
                // Ако мин и макс делта са различни изчисляваме редовете за двата тиража
                if ($calcPrice === true && $minDelta != $maxDelta) {
                    $params[$rec->productId]['$T'] = $t1;
                    $rowCost1 = self::getRowCost($dRec, $params, $t1, $q, $date, $priceListId);
                    
                    if ($rowCost1 === false) {
                        $canCalcPrimeCost = false;
                    }
                    $primeCost1 += $rowCost1;
                    
                    $params[$rec->productId]['$T'] = $t2;
                    $rowCost2 = self::getRowCost($dRec, $params, $t2, $q, $date, $priceListId);
                    if ($rowCost2 === false) {
                        $canCalcPrimeCost = false;
                    }
                    $primeCost2 += $rowCost2;
                } else {
                    if ($rowCost1 === false) {
                        $canCalcPrimeCost = false;
                    }
                    $primeCost1 += $rowCost1;
                }
            }
        }
        
        if ($canCalcPrimeCost === false || $calcPrice === false) {
            
            return;
        }
        
        // Ако са равни връщаме себестойността
        if ($minDelta == $maxDelta) {
            $price = $primeCost1 * (1 + $minDelta);
        } else {
            $primeCost1 *= $t1;
            $primeCost2 *= $t2;
            
            // Изчисляваме началната и пропорционалната сума
            $basePrice = ($primeCost2 * $t1 - $primeCost1 * $t2) / ($t1 - $t2);
            $propPrice = ($primeCost1 - $primeCost2) / ($t1 - $t2);
            
            // Прилагаме и максималната надценка и минималната отстъпка
            $price = $basePrice * (1 + $maxDelta) / $quantity + $propPrice * (1 + $minDelta);
        }
        
        $price /= $rec->quantity;
        
        // Връщаме намерената цена
        return $price;
    }
    
    
    /**
     * Връща иконата за сметката
     */
    public function getIcon($id)
    {
        $rec = $this->fetch($id);
        $icon = ($rec->type == 'sales') ? $this->singleIcon : $this->singleProductionBomIcon;
        
        return $icon;
    }
    
    
    /**
     * След подготовка на филтър формата
     */
    protected static function on_AfterPrepareListFilter(core_Mvc $mvc, $data)
    {
        $data->listFilter->setField('type', 'input=none');
        $data->listFilter->FLD('typeF', 'enum(all=Всички,sales=Търговски,instant=Моментни,production=Работни)','caption=Вид,silent');
        $data->listFilter->setDefault('typeF', 'all');
        $data->listFilter->showFields .= ',typeF';
        
        $data->listFilter->input();
        if ($filter = $data->listFilter->rec) {
            if ($filter->typeF != 'all') {
                $data->query->where("#type = '{$filter->typeF}'");
            }
        }
    }

    /**
     * След рендиране на еденичния изглед
     */
    protected static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        jquery_Jquery::run($tpl,"toggleDisplayBomStepDetails();", TRUE);
        jquery_Jquery::run($tpl,"openBoomRows();", TRUE);
        jquery_Jquery::runAfterAjax($tpl, 'toggleDisplayBomStepDetails');
        jquery_Jquery::runAfterAjax($tpl, 'openBoomRows');
    }


    /**
     * Опит за връщане на масив със задачи за производство от рецептата
     *
     * @param mixed $id       - ид на рецепта
     * @param float $quantity - количество
     *
     * @return array $tasks - масив със задачи за производство за генерирането на всеки етап
     */
    public static function getTasksFromBom($id, $quantity = 1)
    {
        expect($rec = self::fetchRec($id));
        if (!$rec->quantity) {
            $rec->quantity = 1;
        }
        $Details = cls::get('cat_BomDetails');
        $productStepClassId = planning_interface_StepProductDriver::getClassId();

        // Едно извличане на всички детайли на рецептата; разделяме ги в масиви според предназначението
        $onlySteps = $allStages = $stageParentCache = array();
        $query = cat_BomDetails::getQuery();
        $query->EXT('innerClass', 'cat_Products', "externalName=innerClass,externalKey=productId");
        $query->where("#bomId = {$rec->id}");
        $query->orderBy('parentId,position', 'ASC');
        while($dRec1 = $query->fetch()){
            // Cache за parent lookup - всички детайли (parent винаги е stage, но няма вреда да са всички)
            $stageParentCache[$dRec1->id] = $dRec1;

            // Само етапите с productStepClass генерират задачи
            if($dRec1->type == 'stage' && $dRec1->innerClass == $productStepClassId){
                $allStages[$dRec1->id] = $dRec1;
                $onlySteps[$dRec1->id] = $dRec1;
            }
        }

        // За всеки етап намираме подетапите му
        $tasks = array();
        foreach ($allStages as $dRec) {
            $dRec->params = (array) ($dRec->params ?? array());
            $dRec->params['$T'] = $quantity;
            $dRec->params['$тираж_задание'] = $quantity;
            $quantityP = cat_BomDetails::calcExpr($dRec->propQuantity, $dRec->params);
            if ($quantityP == cat_BomDetails::CALC_ERROR) {
                $quantityP = 0;
            }

            $parent = $dRec->parentId;
            while ($parent && isset($stageParentCache[$parent])) {
                $bRec = $stageParentCache[$parent];
                $bRec->params = (array) ($bRec->params ?? array());
                $bRec->params['$T'] = $quantity;
                $bRec->params['$тираж_задание'] = $quantity;
                $q = cat_BomDetails::calcExpr($bRec->propQuantity, $bRec->params);
                if ($q == cat_BomDetails::CALC_ERROR) {
                    $q = 0;
                }
                $quantityP *= $q;
                $parent = $bRec->parentId;
            }

            $quantityP = (($quantityP) / $rec->quantity) * $quantity;
            $q1 = round($quantityP * $dRec->quantityInPack, 5);

            $productRec = cat_Products::fetch($dRec->productId);
            $obj = (object) array('title' => cat_Products::getTitleById($dRec->productId, false),
                'plannedQuantity' => $q1,
                'measureId' => $productRec->measureId,
                'productId' => $dRec->productId,
                'packagingId' => $dRec->packagingId,
                'quantityInPack' => $dRec->quantityInPack,
                'storeId' => $dRec->storeIn,
                'centerId' => $dRec->centerId,
                'fixedAssets' => $dRec->fixedAssets,
                'employees' => $dRec->employees,
                'indTime' => $dRec->norm,
                '_inputPreviousSteps' => (($dRec->inputPreviousSteps == 'auto') ? planning_Setup::get('INPUT_PREVIOUS_BOM_STEP') : $dRec->inputPreviousSteps),
                '_dId' => $dRec->id,
                '_parentId' => $dRec->parentId,
                '_position' => $dRec->position,
                'subTitle' => $dRec->subTitle,
                'description' => $dRec->description,
                'labelPackagingId' => $dRec->labelPackagingId,
                'labelQuantityInPack' => $dRec->labelQuantityInPack,
                'labelType' => $dRec->labelType,
                'labelTemplate' => $dRec->labelTemplate,
                'showadditionalUom' => (($productRec->planning_Steps_calcWeightMode ?? null) == 'auto') ? planning_Setup::get('TASK_WEIGHT_MODE') : ($productRec->planning_Steps_calcWeightMode ?? null),
                'params' => array(),
                'wasteProductId' => !empty($dRec->wasteProductId) ? $dRec->wasteProductId : ($productRec->planning_Steps_wasteProductId ?? null),
                'wasteStart' => !empty($dRec->wasteStart) ? $dRec->wasteStart : ($productRec->planning_Steps_wasteStart ?? null),
                'wastePercent' => !empty($dRec->wastePercent) ? $dRec->wastePercent : ($productRec->planning_Steps_wastePercent ?? null),
                'products' => array('input' => array(), 'waste' => array(), 'production' => array()));

            $pQuery = cat_products_Params::getQuery();
            $pQuery->where("#classId = '{$Details->getClassId()}' AND #productId = {$dRec->id}");
            $pQuery->show('paramId,paramValue');
            while($paramRec = $pQuery->fetch()){
                $obj->params[$paramRec->paramId] = $paramRec->paramValue;
            }

            // Добавяме директните наследници на етапа като материали за влагане/отпадък
            foreach ($stageParentCache as $cRec) {
                if ($cRec->parentId != $dRec->id) continue;
                if ($cRec->innerClass == $productStepClassId) continue;

                $quantityS = cat_BomDetails::calcExpr($cRec->propQuantity, (array) ($cRec->params ?? array()));
                if ($quantityS == cat_BomDetails::CALC_ERROR) {
                    $quantityS = 0;
                }

                $place = ($cRec->type == 'pop') ? 'waste' : ($cRec->type == 'subProduct' ? 'production': 'input');
                $obj->products[$place][] = array('productName' => cat_Products::getTitleById($cRec->productId), 'productId' => $cRec->productId, 'packagingId' => $cRec->packagingId, 'packQuantity' => $quantityS, 'quantityInPack' => $cRec->quantityInPack);
            }

            // Събираме задачите
            $tasks[] = $obj;
        }

        foreach ($tasks as $defTask){
            if ($defTask->_inputPreviousSteps != 'yes') continue;

            $siblingSteps = array_filter($onlySteps, function($a) use ($defTask) { return $a->parentId == $defTask->_parentId && $a->position < $defTask->_position;});
            $childrenSteps = array_filter($onlySteps, function($a) use ($defTask) { return $a->parentId == $defTask->_dId;});

            foreach (array($siblingSteps, $childrenSteps) as $arr){
                if(!countR($arr)) continue;
                arr::sortObjects($arr, 'position', 'DESC');
                $foundStepId = key($arr);
                if(!$foundStepId) continue;

                $foundStepArr = array_filter($tasks, function($b) use ($foundStepId) { return $b->_dId == $foundStepId;});
                if(!countR($foundStepArr)) continue;
                $foundStepTask = reset($foundStepArr);

                $defTask->products['input'][] = array('productName' => cat_Products::getTitleById($foundStepTask->productId), 'productId' => $foundStepTask->productId, 'packagingId' => $foundStepTask->packagingId, 'packQuantity' => $foundStepTask->plannedQuantity, 'quantityInPack' => $foundStepTask->quantityInPack, 'isPrevStep' => true);
            }
        }

        // Връщаме масива с готовите задачи
        return $tasks;
    }
    
    
    /**
     * Проверка след изпращането на формата
     */
    protected static function on_AfterInputEditForm($mvc, $form)
    {
        $rec = &$form->rec;
        if ($form->isSubmitted()) {
            
            // Проверка на к-то
            $measureId = cat_Products::fetchField($rec->productId, 'measureId');
            $warning = '';
            if (!deals_Helper::checkQuantity($measureId, $rec->quantity, $warning)) {
                $form->setWarning('quantity', $warning);
            }
            
            $firstDocument = doc_Containers::getDocument($rec->originId);
            if (empty($rec->id) && $firstDocument->isInstanceOf('planning_Jobs')) {
                
                // Ако има търговска рецепта за друго количество, при създаване на работната
                // се добавя предупреждение, ако има разминаване в к-та
                $bRec = cat_Products::getLastActiveBom($rec->productId, 'sales');
                if (!empty($bRec)) {
                    if ($bRec->quantity != $rec->quantity) {
                        $q1 = cls::get('type_Double', array('params' => array('smartRound' => true)))->toVerbal($bRec->quantity);
                        $q2 = cls::get('type_Double', array('params' => array('smartRound' => true)))->toVerbal($rec->quantity);
                        $uom = cat_Uom::getShortName(cat_Products::fetchField($rec->productId, 'measureId'));
                        $handle = cat_Boms::getLink($bRec->id, 0);
                        
                        $form->setWarning('quantity', "|Данните от търговската рецепта|* {$handle} |няма да се прехвърлят защото тя е за|* <b>{$q1} {$uom}</b>, |а работната рецепта е за|* <b>{$q2} {$uom}</b>");
                    }
                }
            }
        }
    }
    
    
    /**
     * Връща складируемите материали по-рецепта, ако е подаден склад се
     * отсяват само ненулевите количества
     *
     * @param int        $bomId                   - ид на рецепта
     * @param double     $quantity                - к-во в рецептата
     * @param int|null   $storeId                 - ид на склад (или null) за всички
     * @param bool       $onlyStorable            - дали да са само складируемите
     * @param array|null $ignoreReservedByDocsArr - запазените к-ва от кои документи да се игнорират
     * @param bool $jobQuantity - киоличество от заданието
     * @return array $res
     *               ['productId']      - ид на артикул
     *               ['packagingId']    - ид на опаковка
     *               ['quantity']       - к-во
     *               ['quantityInPack'] - к-во в опаковка
     */
    public static function getBomMaterials($bomId, $quantity, $storeId = null, $onlyStorable = true, $ignoreReservedByDocsArr = array(), $jobQuantity = null)
    {
        $res = array();
        $bomInfo = cat_Boms::getResourceInfo($bomId, $quantity, dt::now(), $jobQuantity);

        if (!countR($bomInfo['resources'] ?? null)) return $res;

        foreach ($bomInfo['resources'] as $pRec) {
            $productRec = cat_Products::fetch($pRec->productId, 'canStore,generic');
            if($pRec->type != 'input') continue;
            if($onlyStorable && $productRec->canStore != 'yes') continue;

            // Ако има склад се отсяват артикулите, които имат нулева наличност
            if (isset($storeId) && $productRec->canStore == 'yes') {

                // Ако артикула или някой от заместителите му са налични в склада остава
                $productArr = array_keys(planning_GenericMapper::getEquivalentProducts($pRec->productId, $pRec->genericProductId, true));
                if(!countR($productArr)){
                    $productArr = array($pRec->productId);
                }

                // Ако има подадени документи от които да се игнорират запазените/очакваните к-ва да се извлекат
                $reservedByJobs = array();
                if(countR($ignoreReservedByDocsArr)){
                    $sQuery = store_StockPlanning::getQuery();
                    $sQuery->where("#storeId = {$storeId}");
                    foreach ($ignoreReservedByDocsArr as $ignoreArr){
                        if (!isset($ignoreArr[0], $ignoreArr[1])) {
                            continue;
                        }
                        $sQuery->where("#sourceClassId = {$ignoreArr[0]} AND #sourceId = {$ignoreArr[1]}");
                    }
                    while($sRec = $sQuery->fetch()) {
                        $reservedByJobs[$sRec->productId] = $sRec;
                    }
                }

                // Ако разполагаемото е очакваното - няма да се върне
                $quantity = 0;
                array_walk($productArr, function($pId) use (&$quantity, $storeId, $reservedByJobs) {
                    $quantity += store_Products::getQuantities($pId, $storeId)->free;
                    if(array_key_exists($pId, $reservedByJobs)){
                        $quantity += $reservedByJobs[$pId]->quantityOut ?? 0;
                        $quantity -= $reservedByJobs[$pId]->quantityIn ?? 0;
                    }
                });

                $found = round($quantity / $pRec->quantityInPack, 6);

                if ($found < $pRec->propQuantity) continue;
            }

            $r = (object) array('productId' => $pRec->productId,
                                'packagingId' => $pRec->packagingId,
                                'quantity' => $pRec->propQuantity,
                                'canStore' => $productRec->canStore,
                                'quantityInPack' => $pRec->quantityInPack);
            if(isset($pRec->genericProductId)){
                $r->genericProductId = $pRec->genericProductId;
            }
            $res[] = $r;
        }

        return $res;
    }


    /**
     * Връща разбираемо за човека заглавие, отговарящо на записа
     */
    public static function getRecTitle($rec, $escaped = true)
    {
        $rec = static::fetchRec($rec);
        $title = static::getHandle($rec);
        if(!empty($rec->title)){
            $title .= "/" . static::getVerbal($rec, 'title');
        }
        $title .= "/" . cat_Products::getTitleById($rec->productId);
        $title = str::limitLen($title, 94);

        return $title;
    }


    /**
     * Дали рецептата е ОК - тоест няма да предизвика рекурсивно зацикляне
     *
     * @param $rec
     * @return bool
     */
    private function isOk($rec)
    {
        $Detail = cls::get('cat_BomDetails');

        // Проверка дали активирането на рецептата ще предизвика зацикляне
        $dQuery = $Detail->getQuery();
        $dQuery->where("#bomId = {$rec->id}");
        while($dRec = $dQuery->fetch()){
            $notAllowed = array();
            $Detail->findNotAllowedProducts($dRec->productId, $rec->productId, $notAllowed);

            if (isset($notAllowed[$dRec->productId])) return false;
        }

        return true;
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    protected static function on_BeforeChangeState($mvc, &$rec, $state)
    {
        if($state == 'active' && !$mvc->isOk($rec)){
            followRetUrl(null, '|Рецептата не може да се активира, защото артикулът се съдържа в рецептата на някой от вложените в него|*!', 'error');
        }
    }


    /**
     * След подготовка на тулбара на единичен изглед.
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    public static function on_AfterPrepareSingleToolbar($mvc, $data)
    {
        if ($mvc->haveRightFor('regenerate', $data->rec)) {
            $data->toolbar->addBtn('Подновяване', array($mvc, 'regenerate', $data->rec->id, 'ret_url' => true), 'title=Създаване на нова подновена рецепта,ef_icon=img/16/arrow_refresh.png,row=2');
        }

        if ($mvc->haveRightFor('syncparams', $data->rec)) {
            $data->toolbar->addBtn('Синх. параметри', array($mvc, 'syncparams', $data->rec->id, 'ret_url' => true), 'title=Обновяване на параметрите на крайния артикул на база материалите в рецептата,ef_icon=img/16/arrow_refresh.png');
        }
    }


    /**
     * Екшън за регенериране на рецептата
     */
    public function act_Regenerate()
    {
        $this->requireRightFor('regenerate');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('regenerate', $rec);

        $form = cls::get('core_Form');
        $form->info = "<div class='richtext-info-no-image'>Ще се създаде нова рецепта, където ще са обновени поднивата на етапите</div>";
        $form->title = "Подновяване на детайлите на|* " . cls::get('cat_Boms')->getFormTitleLink($rec->id);
        $form->FNC('select', 'enum(yes=Да,no=Не)', 'caption=Да се регенерерират само при по-нова рецепта->Избор,input');
        $form->setDefault('select', 'yes');
        $form->input();
        if($form->isSubmitted()){
            $selected = ($form->rec->select == 'yes');

            $clone = clone $rec;
            plg_Clone::unsetFieldsNotToClone($this, $clone, $rec);
            unset($clone->id, $clone->changeModifiedOn, $clone->changeModifiedBy, $clone->containerId, $clone->modifiedOn, $clone->modifiedBy, $clone->activatedOn, $clone->activatedBy, $clone->clonedFromId, $clone->createdBy, $clone->createdOn);
            $clone->state = 'draft';
            $clone->_regenerate = true;
            $clone->regeneratedFromId = $rec->id;

            $newBomId = $this->save($clone);
            $newBomRec = static::fetch($newBomId);

            $dQuery = cat_BomDetails::getQuery();
            $dQuery->where("#bomId = {$rec->id} AND #parentId IS NULL");
            $dQuery->orderBy('position', 'ASC');
            while($dRec = $dQuery->fetch()){
                $this->regenDetailRec($dRec, $newBomRec, $rec, $selected);
            }

            return new Redirect(array($this, 'single', $newBomRec->id), '|Създадена е нова обновена рецепта|*!');
        }

        // Добавяне на бутони
        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon = img/16/disk.png, title = Запис на документа');
        $form->toolbar->addBtn('Отказ', getRetUrl(), 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');
        $tpl = $form->renderHtml();

        return $tpl;
    }


    /**
     * Регенерира запис на детайла
     *
     * @param stdClass $dRec - запис за регенериране
     * @param stdClass $newBomRec - нова рецепта
     * @param stdClass $oldBomRec - стара рецепта
     * @param bool $cloneIfDetailsAreNewer - дали да се регенерират само ако рецептата е по-нова
     *
     * @return void
     */
    private function regenDetailRec($dRec, $newBomRec, $oldBomRec, $cloneIfDetailsAreNewer)
    {
        if($dRec->type == 'stage'){
            $Driver = cat_Products::getDriver($dRec->productId);
            $productionData = $Driver->getProductionData($dRec->productId);
            foreach (array('centerId', 'norm', 'storeIn', 'inputStores', 'fixedAssets', 'employees', 'labelPackagingId', 'labelQuantityInPack', 'labelType', 'labelTemplate') as $productionFld) {
                $productionValue = $productionData[$productionFld] ?? null;
                $defaultValue = is_array($productionValue) ? keylist::fromArray($productionValue) : $productionValue;
                $dRec->{$productionFld} = $defaultValue;
            }
        }

        $Details = cls::get('cat_BomDetails');
        $dRec->params = $Details->getProductParamScope($dRec, $newBomRec->productId);
        $originRec = clone $dRec;
        unset($dRec->id, $dRec->modifiedOn, $dRec->modifiedBy, $dRec->createdOn, $dRec->createdBy);
        $dRec->bomId = $newBomRec->id;
        $dRec->coefficient = $newBomRec->quantity;

        Mode::push('dontAutoAddStepDetails', true);
        $Details->save($dRec);
        Mode::pop('dontAutoAddStepDetails');

        if($dRec->type == 'stage'){
            cat_BomDetails::addParamsToStepRec($newBomRec->productId, $dRec);
            $bomOrder = (($newBomRec->type == 'production') ? 'production,instant,sales' : (($newBomRec->type == 'instant') ? 'instant,sales' : 'sales'));
            $activeBom = cat_Products::getLastActiveBom($dRec->productId, $bomOrder);

            $dRecs = array();
            if($activeBom){
                if(!$cloneIfDetailsAreNewer || $oldBomRec->lastUpdatedDetailOn <= $activeBom->lastUpdatedDetailOn){
                    $bQuery = cat_BomDetails::getQuery();
                    $bQuery->where("#parentId IS NULL AND #bomId = {$activeBom->id}");
                    $dRecs = $bQuery->fetchAll();
                }
            }

            if(!countR($dRecs)){
                $dQuery = cat_BomDetails::getQuery();
                $dQuery->where("#parentId = {$originRec->id}");
                $dRecs = $dQuery->fetchAll();
            }

            foreach ($dRecs as $bRec){
                $bRec->parentId = $dRec->id;
                $bRec->coefficient = $activeBom ? $activeBom->quantity : $oldBomRec->quantity;
                $this->regenDetailRec($bRec, $newBomRec, $oldBomRec, $cloneIfDetailsAreNewer);
            }
        }
    }


    /**
     * Добавя допълнителни полетата в антетката
     *
     * @param core_Master $mvc
     * @param NULL|array  $resArr
     * @param object      $rec
     * @param object      $row
     */
    public static function on_AfterGetFieldForLetterHead($mvc, &$resArr, $rec, $row)
    {
        $resArr = arr::make($resArr);

        $resArr['price'] = array('name' => tr('Себестойност'), 'val' => tr("|*<table class='docHeaderVal'>
                <tr><td style='font-weight:normal'>|Себестойност|*:</td><td>[#primeCost#]</td></tr>
                <!--ET_BEGIN primeCostWithOverheadCost--><tr><td style='font-weight:normal'>|С реж. разходи|*:</td><td>[#primeCostWithOverheadCost#]</td></tr><!--ET_END primeCostWithOverheadCost-->
                <!--ET_BEGIN expenses--><tr><td style='font-weight:normal'>|Режийни разходи|*:</td><td>[#expenses#]</td></tr><!--ET_END expenses-->
                <tr><td style='font-weight:normal' colspan='2'><b>[#isComplete#]</b></td></tr>
                </table>"));

        $resArr['info'] = array('name' => tr('Информация'), 'val' => tr("|*<table class='docHeaderVal'>
                <!--ET_BEGIN showInProduct--><tr><td style='font-weight:normal'>|Показване в артикула|*:</td><td>[#showInProduct#]</td></tr><!--ET_END showInProduct-->
                <!--ET_BEGIN transferInfo--><tr><td style='font-weight:normal'>|Пренасяне от рецептата|*:</td><td>[#transferInfo#]</td></tr><!--ET_END transferInfo-->
                <tr><td style='font-weight:normal'>|Модифициранe|*:</td><td>[#modifiedOn#]</b> |от|* [#modifiedBy#]</td></tr>
                <!--ET_BEGIN lastUpdatedDetailOn--><tr><td style='font-weight:normal'>|Промяна на детайл|*:</td><td>[#lastUpdatedDetailOn#]</td></tr><!--ET_END lastUpdatedDetailOn-->
                <!--ET_BEGIN prototypeId--><tr><td style='font-weight:normal'>|Базирано на|*:</td><td>[#prototypeId#]</td></tr><!--ET_END prototypeId-->
                <!--ET_BEGIN clonedFromId--><tr><td style='font-weight:normal'>|Клонирано от|*:</td><td>[#clonedFromId#]</td></tr><!--ET_END clonedFromId-->
                <!--ET_BEGIN regeneratedFromId--><tr><td style='font-weight:normal'>|Регенерирано от|*:</td><td>[#regeneratedFromId#]</td></tr><!--ET_END regeneratedFromId-->
                </table>"));
    }


    /**
     * Синхронизиране на параметрите на артикула от рецептата
     */
    public function act_Syncparams()
    {
        $this->requireRightFor('syncparams');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetchRec($id));
        $this->requireRightFor('syncparams', $rec);

        $bomRec = cat_Products::getLastActiveBom($rec->productId, 'production,instant,sales');
        if(is_object($bomRec)){

            $params = array();
            $materials = cat_Boms::getBomMaterials($bomRec, 1);
            $classes = core_Classes::getOptionsByInterface('cat_ParamAggregateIntf');

            foreach ($classes as $classId){
                $Interface = cls::getInterface('cat_ParamAggregateIntf', $classId);
                $paramArr = $Interface->getAggregatedParams($rec->productId, $materials);
                foreach($paramArr as $k => $v){
                    $params[$k] = $v;
                }
            }

            if(countR($params)){
                cat_products_Params::syncParams('cat_Products', $rec->productId, $params);
            }
        }

        followRetUrl(null, '|Параметрите на артикула са синхронизирани от рецептата');
    }


    /**
     * Опитва да подмени материала на един ред от рецептата с нова стойност
     *
     * @param stdClass $dRec               - ред от cat_BomDetails (мутира се)
     * @param int      $newValue           - id на новия материал
     *                                       обновява се при успешна подмяна
     * @return string|null                 - null при успех, иначе текст на грешката
     */
    public static function tryReplaceBomMaterial($dRec, $newValue)
    {
        $matRec = cat_Products::fetch($newValue, 'canConvert,measureId');
        $bomProductId = cat_Boms::fetchField($dRec->bomId, 'productId');

        if ($matRec->canConvert != 'yes') return "Избраният материал не е вложим";

        $notAllowed = array();
        $BomDetails = cls::get('cat_BomDetails');
        $BomDetails->findNotAllowedProducts($newValue, $bomProductId, $notAllowed);
        if (isset($notAllowed[$newValue])) {
            core_Permanent::set("receiptErrReplace_{$dRec->id}", $newValue, 1440);
            return "Участва в някоя от рецептите на другите материали";
        }
        core_Permanent::remove("receiptErrReplace_{$dRec->id}");

        $dRec->productId     = $newValue;
        $dRec->packagingId    = $matRec->measureId;
        $dRec->quantityInPack = 1;
        $dRec->modifiedOn = dt::now();
        $dRec->modifiedBy = core_Users::getCurrent();
        $dRec->params = $BomDetails->getProductParamScope($dRec, $bomProductId);
        $BomDetails->save($dRec, 'productId,packagingId,quantityInPack,params,modifiedOn,modifiedBy');

        return null;
    }


    /**
     * При клониране на рецепта да се подменят артикулите от зависими параметри
     *
     * @param stdClass $rec
     * @param stdClass $clonedFromRec
     * @return void
     */
    public static function replaceClonedBomProducts($rec, $clonedFromRec)
    {
        // Ако е чисто клониране няма да се прави нищо
        $dQuery = cat_BomDetails::getQuery();
        $dQuery->where("#bomId = {$rec->id}");

        // Групиране на детайлите по етапи
        $dRecs = $paramsInBom = array();
        while ($dRec = $dQuery->fetch()) {
            $dRecs[$dRec->id] = $dRec;
            if(!empty($dRec->paramId)){
                $paramsInBom[$dRec->paramId] = $dRec->paramId;
            }
        }
        if (!countR($dRecs)) return;

        // Ако няма детайли зависими от параметри - пропуска се
        if (!countR($paramsInBom)) return;

        // Извличане на параметрите на артикула
        Mode::push('doNotCalculate', true);
        $params = cat_Products::getParams($rec->productId);
        Mode::pop('doNotCalculate');

        $errors = array();
        $count  = 0;

        foreach ($dRecs as $dRec) {
            // Ако реда зависи от параметър проверява се има ли нова стойност
            if (empty($dRec->paramId)) continue;
            if (!array_key_exists($dRec->paramId, $params)) continue;

            $val = $params[$dRec->paramId];
            if (!strlen((string) $val)) continue;

            // Опит за подмяна на материала
            $err = self::tryReplaceBomMaterial($dRec, $val);
            if ($err === null) {
                $count++;
            } else {
                $errors[] = $err;
            }
        }

        if ($count) {
            core_Statuses::newStatus("Сменени материали на спрямо нова стойност на параметър|*: {$count}");
        }
        if (countR($errors)) {
            core_Statuses::newStatus("Материалът не може да бъде подменен|*: " . implode(',', $errors) . "!", 'warning');
        }
    }


    /**
     * Кое поле на детайла сочи към мастъра, при експорт в CSV
     *
     * @see export_DetailExportCsvIntf
     *
     * @param string $class - клас на детайла
     *
     * @return string|NULL
     */
    public function getExportMasterFieldName($class)
    {
        return (cls::getClassName($class) == 'cat_BomDetails') ? 'bomId' : null;
    }


    /**
     * Кои полета от детайла да се експортират
     *
     * @see export_DetailExportCsvIntf
     *
     * @return array
     */
    public function getExportFieldsNameFromMaster()
    {
        return array('position', 'type', 'code', 'packagingId', 'propQuantity', 'paramId', 'description');
    }


    /**
     * Записите на детайлите за експорт в CSV
     *
     * @see export_DetailExportCsvIntf
     *
     * @param core_Master   $masterMvc
     * @param stdClass      $mRec
     * @param core_FieldSet $csvFields
     * @param int           $activatedBy
     *
     * @return array
     */
    public function getRecsForExportInDetails($masterMvc, $mRec, &$csvFields, $activatedBy)
    {
        // Обработват се само рецептите, останалите документи се експортват от cat_Products
        if (!($masterMvc instanceof cat_Boms)) return array();
        expect($mRec);

        $Detail = cls::get('cat_BomDetails');

        // Артикулът и мярката се вербализират с пълните си имена, а не със съкратените от детайла
        $csvFields->FLD('position', 'varchar', 'caption=Позиция');
        $csvFields->FLD('type', 'enum(input=Влаг.,pop=Отп.,stage=Етап,subProduct=Субпр.)', 'caption=Действие');
        $csvFields->FLD('code', 'varchar', 'caption=Код');
        $csvFields->FLD('packagingId', 'key(mvc=cat_UoM,select=name)', 'caption=Мярка');
        $csvFields->FLD('propQuantity', 'text', 'caption=Количество');
        $csvFields->FLD('description', 'text', 'caption=Описание');
        $csvFields->FLD('paramId', 'key(mvc=cat_Params,select=typeExt)', 'caption=Параметър');

        // Забележката е richtext - обръща се в чист текст, за да е годна за CSV
        $descriptionType = $Detail->getFieldType('description');
        Mode::push('text', 'plain');
        $recs = array();
        $bomRecs = cat_BomDetails::getOrderedBomDetails($mRec->id);
        foreach ($bomRecs as $dRec) {
            $rec = new stdClass();
            $rec->position = implode('.', $Detail->getProductPath($dRec, true));
            $rec->type = $dRec->type;
            $code = cat_Products::fetchField($dRec->productId, 'code');
            $rec->code = !empty($code) ? $code : "Art{$dRec->productId}";
            $rec->packagingId = $dRec->packagingId;
            $rec->propQuantity = $dRec->propQuantity;
            $rec->paramId = $dRec->paramId;
            $rec->description = !empty($dRec->description) ? $descriptionType->toVerbal($dRec->description) : null;
            $recs[$dRec->id] = $rec;
        }
        Mode::pop('text');

        return $recs;
    }
}
