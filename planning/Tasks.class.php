<?php


/**
 * Мениджър на Производствени операции
 *
 *
 * @category  bgerp
 * @package   planning
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Производствени операции
 */
class planning_Tasks extends core_Master
{
    const LIST_FILTER_KEY = 'planningTasksListFilter';
    const LIST_FILTER_SPECIFIC_FIELDS = 'folders,productId,assetId,state,isFinalSelect,prevProgress';

    /**
     * Дали може да бъде само в началото на нишка
     */
    public $onlyFirstInThread = true;


    /**
     * Шаблон за единичен изглед
     */
    public $singleLayoutFile = 'planning/tpl/SingleLayoutTask.shtml';


    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'title,assetId,employees,description,productId';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'doc_plg_Prototype, doc_SharablePlg, cat_plg_LogPackUsage, doc_DocumentPlg, plg_RowTools2, planning_plg_StateManager, plg_Sorting, planning_Wrapper, acc_plg_DocumentSummary, plg_Search, plg_Clone, plg_Printing, plg_RefreshRows, plg_LastUsedKeys, support_plg_IssueSource, bgerp_plg_Blank';


    /**
     * На колко време да се рефрешва лист изгледа
     */
    public $refreshRowsTime = 15000;


    /**
     * Хешът за обновяване не зависи от съдържанието - plg_RefreshRows го сверява преди рендирането
     */
    public $refreshRowsHashWithoutContent = true;


    /**
     * Операциите са в малко на брой папки - достъпът се ограничава по тях, без JOIN към папки и нишки
     *
     * @see doc_Threads::restrictAccessByUsedFolders()
     */
    public $restrictAccessByUsedFolders = true;


    /**
     * Приложените стойности на филтъра за периодичното AJAX обновяване
     */
    protected $refreshRowsListFilterValues = array();


    /**
     * Заглавие
     */
    public $title = 'Производствени операции';


    /**
     * Скриваме полето папка
     */
    public $showFilterFolderField = false;


    /**
     * Скриване на полето за споделени потребители
     */
    public $hideSharedUsersFld = true;


    /**
     * Допълнителни полета в стандартния листов филтър
     */
    public $toggableFieldsInVerticalListFilter = 'purchaseId';


    /**
     * Единично заглавие
     */
    public $singleTitle = 'Производствена операция';


    /**
     * Абревиатура
     */
    public $abbr = 'Opr';


    /**
     * Клас обграждащ горния таб
     */
    public $tabTopClass = 'portal planning';


    /**
     * Дали да се подреждат по дата
     */
    public $orderByDateField = false;


    /**
     * Икона за единичния изглед
     */
    public $singleIcon = 'img/16/task-normal.png';


    /**
     * Да не се кешира документа
     */
    public $preventCache = true;


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'firstProgress=Начало,lastProgressProduction=Край,dependantProgress=Пред.,prevExpectedTimeEnd=Пред. край,expectedTimeStart=Тек. начало,title=Текуща,progress=Про-грес,expectedTimeEnd=Тек. край,nextExpectedTimeStart=Следв. начало,nextId=Следв.,dueDate=Падеж,originId=Задание,jobQuantity=Тираж (Зад.),plannedQuantity=Тираж (ПО),folderId,assetId,saleId=Доставка,notes=Забележка,gaps=@';


    /**
     * Поле за търсене по потребител
     */
    public $filterFieldUsers = false;


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo, taskSee, planningAll';


    /**
     * Кой може да записва преподредените задачи?
     */
    public $canSavereordertasks = 'ceo, planning';


    /**
     * Кой може да записва персоналните ширини на колоните при подреждане?
     */
    public $canSavereordercolumnwidths = 'ceo, planning';


    /**
     * Кой може да записва преподредените задачи?
     */
    public $canPasteselected = 'ceo, taskSee';


    /**
     * Кой може да го добавя?
     */
    public $canAdd = 'ceo, task';


    /**
     * Кой може да ги създава от задания?
     */
    public $canCreatejobtasks = 'ceo, task';


    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo, taskSee';


    /**
     * Кой може да преизчислява заработките на прогреса на операцията?
     */
    public $canRecalcindtime = 'ceo,task';


    /**
     * Блок за тейбъл роу
     */
    public $tableRowTpl = "<tbody class='rowBlock' [#TBODY_ROW_ATTR#]>[#ADD_ROWS#][#ROW#]</tbody>";


    /**
     * Кой може да го активира?
     */
    public $canActivate = 'ceo, task';


    /**
     * Кой може да променя състоянието?
     */
    public $canChangestate = 'ceo, taskWorker';


    /**
     * Кой може да го редактира?
     */
    public $canEdit = 'ceo, task';


    /**
     * Кой може да го прави на заявка?
     */
    public $canPending = 'ceo, task';


    /**
     * Може ли да се редактират активирани документи
     */
    public $canEditActivated = true;


    /**
     * Да се показва антетка
     */
    public $showLetterHead = true;


    /**
     * Поле за филтриране по дата
     */
    public $filterDateField = 'expectedTimeStart,activatedOn,createdOn,dueDate,lastChangeStateOn,timeClosed,firstProgress,lastProgress,lastProgressProduction';


    /**
     * Дали в листовия изглед да се показва бутона за добавяне
     */
    public $listAddBtn = false;


    /**
     * Кои са детайлите на класа
     */
    public $details = 'planning_ProductionTaskDetails,planning_ProductionTaskProducts';


    /**
     * Записите от кои детайли на мениджъра да се клонират, при клониране на записа
     *
     * @see plg_Clone
     */
    public $cloneDetails = 'planning_ProductionTaskProducts';


    /**
     * Полета, които при клониране да не са попълнени
     *
     * @see plg_Clone
     */
    public $fieldsNotToClone = 'progress,totalWeight,totalNetWeight,scrappedQuantity,producedQuantity,totalQuantity,plannedQuantity,timeStart,timeDuration,systemId,jobOrderMode,cloneScope,previousTask,saoOrder,orderByAssetId,prevAssetId,expectedTimeStart,expectedTimeEnd,timeClosed,lastProgressProduction,lastProgress,firstProgress,actualStart,targetStartConflict,targetStartBy';


    /**
     * Кои ключове да се тракват, кога за последно са използвани
     */
    public $lastUsedKeys = 'assetId';


    /**
     * Интерфейси, поддържани от този мениджър
     */
    public $interfaces = 'barcode_SearchIntf,label_SequenceIntf=planning_interface_TaskLabel';


    /**
     * Да се проверява ли дали има разминаване с к-то в опаковката
     */
    public $dontCheckQuantityInPack = true;


    /**
     * Дали в лист изгледа да се показва полето за филтър по състояние
     * @param bool
     * @see acc_plg_DocumentSummary
     */
    public $filterAllowState = false;


    /**
     * Опашка за оборудванията на, които да се преподредят машините
     */
    protected $forceCalcTimes = false;


    /**
     * Ресурси, чиято свободна опашка може да се преподреди автоматично при следващото изчисляване.
     */
    protected $optimizeAssetIds = array();


    /**
     * Ресурси, за които след оптимизацията се фиксира първата операция след активната.
     */
    protected $commitAfterOptimizeAssetIds = array();


    /**
     * Моментна снимка на престоите по ресурси преди запис на ръчно преподреждане.
     */
    protected $reorderIdleBaseline;


    /**
     * На кои операции трябва да се преизчисли нормата на детайлите
     */
    protected $recalcProducedDetailIndTime = array();


    /**
     * Опашка за ПО-та, които трябва да се преподредят в рамките на заданието
     */
    protected $reorderTasksByJobIds = array();

    /** @var array Задания с променени съседи за синхронизиране на времената. */
    private $syncTaskOrderJobs = array();

    /** @var array Променени технологични етапи по задания. */
    private $changedOrderSteps = array();


    /**
     * Кеш на заглавията на етапите за текущия хит
     */
    protected $stepTitles = array();


    /**
     * Брой записи на страница
     */
    public $listItemsPerPage = 20;


    /**
     * Да се показват ли бъдещи периоди в лист изгледа
     */
    public $filterFutureOptions = true;


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('title', 'varchar(128)', 'caption=Заглавие,width=100%,silent,input=hidden,tdClass=small');
        $this->FLD('productId', 'key2(mvc=cat_Products,forceReplica,select=name,selectSourceArr=planning_Steps::getSelectableSteps,allowEmpty,forceAjax)', 'mandatory,class=w100,caption=Операция,removeAndRefreshForm=packagingId|measureId|quantityInPack|paramcat|plannedQuantity|indPackagingId|storeId|assetId|employees|labelPackagingId|labelQuantityInPack|labelType|labelTemplate|indTime|isFinal|paramcat|isFinal|wasteProductId|wasteStart|wastePercent|indTimeAllocation|showadditionalUom|description,silent');
        $this->FLD('measureId', 'key(mvc=cat_UoM,select=name,select=shortName)', 'mandatory,caption=Мярка,removeAndRefreshForm=quantityInPack|plannedQuantity|labelPackagingId|indPackagingId,silent,input=hidden');
        $this->FLD('totalWeight', 'cat_type_Weight(smartRound=no)', 'caption=Общо Бруто,input=none');
        $this->FLD('totalNetWeight', 'cat_type_Weight(smartRound=no)', 'caption=Общо Нето,input=none');
        $this->FLD('plannedQuantity', 'double(smartRound,Min=0)', 'mandatory,caption=Планирано');
        $this->FLD('isFinal', 'enum(yes=Да,no=Не)', 'input=hidden,caption=Финална,silent');
        $this->FLD('quantityInPack', 'double', 'mandatory,caption=К-во в мярка,input=none');
        $this->FLD('storeId', 'key(mvc=store_Stores,select=name,allowEmpty)', 'caption=Склад,input=none');
        $this->FLD('assetId', 'key(mvc=planning_AssetResources,select=name,allowEmpty)', 'caption=Оборудване,silent,removeAndRefreshForm=orderByAssetId|simultaneity,alwaysShowInListFilter,tdClass=small');
        $this->FLD('simultaneity', 'double(min=0)', 'caption=Едновременност,input=hidden');
        $this->FLD('prevAssetId', 'key(mvc=planning_AssetResources,select=name)', 'caption=Оборудване (Старо),input=none');
        $this->FLD('employees', 'keylist(mvc=crm_Persons,select=id,makeLinks,select2MinItems=0)', 'caption=Оператори,silent');
        $this->FLD('showadditionalUom', 'enum(no=Изключено,yes=Включено)', 'caption=Отчитане на тегло,notNull,value=yes,autohide,class=w100');
        if (core_Packs::isInstalled('batch', true)) {
            $this->FLD('followBatchesForFinalProduct', 'enum(yes=На производство по партида,no=Без отчитане)', 'caption=Партида,input=none');
        }

        $this->FLD('previousTask', 'key(mvc=planning_Tasks,select=title)', 'caption=Предходна операция,input=none,oldFieldName=manualPreviousTask');
        $this->FLD('mandatoryDocuments', 'classes(select=title)', 'caption=Задължителни,hint=Задължително изискуеми документи (поне един от всеки избран тип) за да може да бъде приключена операцията');
        $this->FLD('indPackagingId', 'key(mvc=cat_UoM,select=name)', 'silent,class=w25,removeAndRefreshForm,class=w25,caption=Нормиране->Мярка,input=hidden,tdClass=small-field nowrap');
        $this->FLD('indTimeAllocation', 'enum(common=Общо,individual=Поотделно)', 'caption=Нормиране->Разпределяне,smartCenter,notNull,value=individual');
        $this->FLD('indTime', 'planning_type_ProductionRate', 'caption=Нормиране->Норма,smartCenter');
        $this->FLD('labelPackagingId', 'key(mvc=cat_UoM,select=name)', 'caption=Етикиране->Опаковка,input=hidden,tdClass=small-field nowrap,placeholder=Няма,silent,removeAndRefreshForm=labelQuantityInPack|labelTemplate,oldFieldName=packagingId');
        $this->FLD('labelQuantityInPack', 'double(smartRound,Min=0)', 'caption=Етикиране->В опаковка,tdClass=small-field nowrap,input=hidden,oldFieldName=packagingQuantityInPack');
        $this->FLD('labelType', 'enum(print=Генериране,scan=Въвеждане,both=Комбинирано,autoPrint=Генериране и Печат)', 'caption=Етикиране->Производ. №,tdClass=small-field nowrap,notNull,value=both,input=hidden');
        $this->FLD('labelTemplate', 'key(mvc=label_Templates,select=title)', 'caption=Етикиране->Шаблон,tdClass=small-field nowrap,input=hidden');
        $this->FLD('timeStart', 'datetime(timeSuggestions=08:00|09:00|10:00|11:00|12:00|13:00|14:00|15:00|16:00|17:00|18:00,format=smartTime)', 'caption=Целеви времена->Начало, changable, tdClass=leftColImportant');
        $this->FLD('timeDuration', 'time', 'caption=Целеви времена->Продължителност,changable');
        $this->setField('timeDuration', array('unit' => 'обща (цялата), без планиращите действия'));
        $this->FLD('targetStartConflict', 'blob(serialize,compress)', 'caption=Конфликт на целево начало,input=none,column=none');
        $this->FLD('targetStartBy', 'key(mvc=core_Users)', 'caption=Целево начало от,input=none,column=none');
        $this->FLD('calcedDuration', 'time', 'caption=Целеви времена->Нетна продължителност,input=none');
        $this->FLD('calcedCurrentDuration', 'time', 'caption=Целеви времена->Изчислена продължителност,input=none');
        $this->FLD('wasteProductId', 'key2(mvc=cat_Products,forceReplica,select=name,selectSourceArr=cat_Products::getProductOptions,allowEmpty,maxSuggestions=100,forceAjax)', 'caption=Отпадък->Артикул,silent,class=w100,removeAndRefreshForm=wasteStart|wastePercent,autohide');
        $this->FLD('wasteStart', 'double(smartRound)', 'caption=Отпадък->Начален,autohide');
        $this->FLD('wastePercent', 'percent(Min=0)', 'caption=Отпадък->Допустим,autohide');
        $this->FLD('expectedTimeStart', 'datetime', 'caption=Планирани времена->Начало,input=none,tdClass=leftCol');
        $this->FLD('expectedTimeEnd', 'datetime', 'caption=Планирани времена->Край,input=none,tdClass=leftCol');

        $this->FLD('totalQuantity', 'double(smartRound)', 'mandatory,caption=Произвеждане->Количество,after=labelPackagingId,input=none');
        $this->FLD('scrappedQuantity', 'double(smartRound)', 'mandatory,caption=Произвеждане->Брак,input=none');
        $this->FLD('producedQuantity', 'double(smartRound)', 'mandatory,caption=Произвеждане->Заскладено,input=none');

        $this->FLD('progress', 'percent', 'caption=Прогрес,input=none,notNull,value=0');
        $this->FLD('systemId', 'int', 'silent,input=hidden');
        $this->FLD('jobOrderMode', 'enum(auto=По предходни етапи,recipe=По рецепта,fixed=Фиксиран,fixedFinal=Фиксирана финална извън рецепта)', 'caption=Подредба в заданието,input=none,column=none');
        $this->FLD('cloneScope', 'enum(single=Поединично,group=В група)', 'caption=Начин на клониране,input=none,column=none,single=none');

        $this->FLD('deviationNettoNotice', 'percent(Min=0,smartRound)', 'caption=Прагове при разминаване на нетото в прогреса->Информация,autohide');
        $this->FLD('deviationNettoWarning', 'percent(Min=0,smartRound)', 'caption=Прагове при разминаване на нетото в прогреса->Предупреждение,autohide');
        $this->FLD('deviationNettoCritical', 'percent(Min=0,smartRound)', 'caption=Прагове при разминаване на нетото в прогреса->Критично,autohide');

        $this->FLD('subTitle', 'varchar(24)', 'caption=Допълнително->Подзаглавие,width=100%,recently');
        $this->FLD('description', 'richtext(rows=2,bucket=Notes,passage)', 'caption=Допълнително->Описание,autoHide');
        $this->FLD('notes', 'varchar(255)', 'caption=Допълнително->Забележка');
        $this->FLD('offsetAfter', 'time', 'caption=Допълнително->Изчакване след,hint=Колко време да се изчака след изпълнение на операцията за етапа');
        $this->FLD('orderByAssetId', 'double(smartRound)', 'silent,input=hidden,caption=Подредба,smartCenter');
        $this->FLD('saoOrder', 'double(smartRound)', 'caption=Структура и подредба->Подредба,input=none,column=none,order=100000');

        $this->FLD('actualStart', 'datetime(format=smartTime)', 'caption=Фактическо начало, tdClass=leftColImportant,input=none');
        $this->FLD('firstProgress', 'datetime(format=smartTime)', 'caption=Първи Прогрес (всички), tdClass=leftColImportant,input=none');
        $this->FLD('lastProgress', 'datetime(format=smartTime)', 'caption=Последен Прогрес (всички), tdClass=leftColImportant,input=none');
        $this->FLD('lastProgressProduction', 'datetime(format=smartTime)', 'caption=Последен Прогрес (произвеждане), tdClass=leftColImportant,input=none');
        $this->FLD('planningError', 'enum(no=Не,outsideSchedule=Извън графика,error=Грешка)', 'caption=Грешка при планиране,input=none,notNull,value=no');
        $this->FLD('gapData', 'blob(serialize, compress)', 'caption=Информация за дупки и престой,input=none,notNull');

        $this->setDbIndex('labelPackagingId');
        $this->setDbIndex('productId');
        $this->setDbIndex('assetId,orderByAssetId');
        $this->setDbIndex('assetId');
        $this->setDbIndex('modifiedOn');
        // Покрива листа и обобщението - на MyISAM редовете не се четат; id е изрично, защото индексът не съдържа PK
        $this->setDbIndex('expectedTimeStart,state,folderId,threadId,createdOn,timeClosed,id', 'expected_time_start_list');
        $this->setDbIndex('saoOrder');
        $this->setDbIndex('state');
    }


    /**
     * Подготвя формата за филтриране
     */
    public function prepareListFilter_($data)
    {
        // Добавяне на полето за падежа на заданието за да може да се филтрира по него
        $data = parent::prepareListFilter_($data);
        $data->listFilter->EXT('dueDate', 'planning_Jobs', 'externalName=dueDate,remoteKey=containerId,externalFieldName=originId,caption=Задание->Падеж');
        $data->query->fields['dueDate'] = $data->listFilter->getField('dueDate');

        return $data;
    }


    /**
     * След подготовка на сингъла
     */
    protected static function on_AfterPrepareSingle($mvc, &$res, $data)
    {
        $data->paramData = cat_products_Params::prepareClassObjectParams($mvc, $data->rec);

        if ($Driver = cat_Products::getDriver($data->rec->productId)) {
            $pData = $Driver->getProductionData($data->rec->productId);
            $in = $pData['planningParams'] ?? array();
            if (!countR($in)) {
                unset($data->paramData->addUrl);
            }

            if (!empty($pData['showPreviousJobField'])) {
                $originRec = doc_Containers::getDocument($data->rec->originId)->fetch('oldJobId,productId');

                if ($originRec->oldJobId) {
                    $oldJobProductId = planning_Jobs::fetchField($originRec->oldJobId, 'productId');
                    $data->row->previousJob = planning_Jobs::getHyperlink($originRec->oldJobId, true, false, array('limit' => 64));
                    $data->row->previousJobCaption = ($originRec->productId == $oldJobProductId) ? tr('Предходно') : tr('Подобно');
                }
            }
        }

        if(isset($data->rec->assetId)){
            $Assets = cls::get('planning_AssetResources');
            Mode::push('text', 'xhtml');
            $data->assetData = cat_products_Params::prepareClassObjectParams($Assets, $Assets->fetch($data->rec->assetId));
            Mode::pop('text', 'xhtml');
        }
    }


    /**
     * Извиква се преди рендирането на 'опаковката'
     */
    protected static function on_AfterRenderSingleLayout($mvc, &$tpl, $data)
    {
        $tpl->prepend(getTplFromFile('planning/tpl/TaskStatistic.shtml'), 'ABOVE_LETTER_HEAD');
    }


    /**
     * След рендиране на единичния изглед
     *
     * @param core_Mvc $mvc
     * @param core_ET $tpl
     * @param stdClass $data
     */
    protected static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        if (isset($data->paramData)) {
            $paramTpl = cat_products_Params::renderParams($data->paramData);
            $tpl->append($paramTpl, 'PARAMS');
        }

        if(isset($data->assetData) && countR($data->assetData->params ?? array())){
            Mode::push('text', 'xhtml');
            $data->assetData->paramCaption = 'От оборудването';
            $assetTpl = cat_products_Params::renderParams($data->assetData);
            $tpl->append($assetTpl, 'ASSET_PARAMS');
            Mode::pop('text');
        }
        $tpl->append('no-border taskHeaderInfo', 'LETTER_HEAD_TABLE_CLASS');
        $tpl->push('planning/tpl/TaskHeader.css', 'CSS');
        deals_Helper::addProductDescriptionLayout($tpl);

        // Субпродуктите са в клетката с информацията, а не в отделен блок
        $subProductArr = planning_ProductionTaskProducts::getSubProductsArr($data->rec->threadId);
        foreach ($subProductArr as $subRow) {
            $tpl->append("<tr><td class='leftCol'>{$subRow->productLink}</td><td class='rightCol'>{$subRow->quantityVerbal}</td></tr>", 'subProducts');
        }
        
        if (!Mode::is('printing')) {
            jquery_Jquery::enable($tpl);

            $scrollJs = <<<JS
        $('.task-progress-scroll').off('click.taskProgressScroll').on('click.taskProgressScroll', function(e) {
            e.preventDefault();

            var \$target = $('[title*="Добавяне на прогрес по операцията"]').filter(':visible').first();
            if (!\$target.length) {
                return false;
            }

            \$target.get(0).scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });

            return false;
        });
        JS;

            jquery_Jquery::run($tpl, $scrollJs);
        }
    }


    /**
     * Какво е заглавието на етапа в операцията
     *
     * @param int $productId
     * @return mixed|string
     */
    private function getStepTitle($productId)
    {
        // Етапите в списъка се повтарят, а данните за производство правят заявки
        $key = $productId . '|' . core_Lg::getCurrent();
        if (!array_key_exists($key, $this->stepTitles)) {
            $title = null;
            if ($Driver = cat_Products::getDriver($productId)) {
                $pData = $Driver->getProductionData($productId);
                if (!empty($pData['name'])) {
                    $title = $pData['name'];
                }
            }

            $this->stepTitles[$key] = $title ?? cat_Products::getTitleById($productId, false);
        }

        return $this->stepTitles[$key];
    }


    /**
     * Конвертира един запис в разбираем за човека вид
     * Входният параметър $rec е оригиналният запис от модела
     * резултата е вербалният еквивалент, получен до тук
     */
    public static function recToVerbal_($rec, &$fields = '*')
    {
        core_Debug::startTimer('RENDER_VERBAL');
        $row = parent::recToVerbal_($rec, $fields);
        $mvc = cls::get(get_called_class());

        $red = new color_Object('#FF0000');
        $blue = new color_Object('green');
        $grey = new color_Object('#bbb');

        $progressPx = min(170, round(170 * $rec->progress));
        $progressRemainPx = 170 - $progressPx;

        $color = ($rec->progress <= 1) ? $blue : $red;
        $row->progressBar = "<div style='white-space: nowrap; display: inline-block;'><div style='display:inline-block;top:-5px;border-bottom:solid 11px {$color}; width:{$progressPx}px;'> </div><div style='display:inline-block;top:-5px;border-bottom:solid 11px {$grey};width:{$progressRemainPx}px;'></div></div>";
        $grey->setGradient($color, $rec->progress);

        $origin = doc_Containers::getDocument($rec->originId);
        $row->folderId = doc_Folders::getFolderTitle($rec->folderId);

        $row->productId = $mvc->getStepTitle($rec->productId);
        if (!empty($rec->subTitle)) {
            $row->productId .= " <i>{$mvc->getFieldType('subTitle')->toVerbal($rec->subTitle)}</i>";
        }

        if (!Mode::isReadOnly()) {
            $row->productId = ht::createLink($row->productId, cat_Products::getSingleUrlArray($rec->productId));
        }

        if(isset($fields['-detail'])){
            $rec->notConvertedQuantity = $mvc->getLeftOverQuantityInStock($rec);
            $row->notConvertedQuantity = core_Type::getByName('double(smartRound,Min=0)')->toVerbal($rec->notConvertedQuantity);
            $row->notConvertedQuantity = "<b class='red'>{$row->notConvertedQuantity}</b>";
        }

        foreach (array('plannedQuantity', 'totalQuantity', 'scrappedQuantity', 'producedQuantity', 'notConvertedQuantity') as $quantityFld) {
            $quantity = $rec->{$quantityFld} ?? 0;
            $row->{$quantityFld} = $quantity ? ($row->{$quantityFld} ?? 0) : 0;
            $row->{$quantityFld} = ht::styleNumber($row->{$quantityFld}, $quantity);
        }

        if (isset($rec->storeId)) {
            $row->storeId = store_Stores::getHyperlink($rec->storeId, true);
        }

        if (in_array($rec->state ?? null, array('closed', 'rejected'))) {
            if(isset($fields['-detail'])){
                $row->state = ($rec->state == 'closed') ? tr("Прикл.") : ($row->state ?? null);
            }

            // В листовия изглед състоянието може да не е сред вербализираните полета
            $stateVerbal = $row->state ?? null;
            $row->expectedTimeStart = "<i class = 'quiet'>{$stateVerbal}</i>";
            $row->expectedTimeEnd = "<i class = 'quiet'>{$stateVerbal}</i>";
        } elseif(!Mode::is('isReorder')) {

            if (!empty($rec->expectedTimeEnd) && $rec->expectedTimeEnd >= ("{$origin->fetchField('dueDate')} 23:59:59")) {
                $useField = isset($fields['-list']) ? 'expectedTimeStart' : 'expectedTimeEnd';
                $row->{$useField} = ht::createHint($row->{$useField}, "Планирания край е след падежа на заданието|*!", 'img/16/red-warning.png');
            }

            if(isset($fields['-single'])){
                // Проверяване на времената
                foreach (array('expectedTimeStart', 'expectedTimeEnd') as $eTimeField) {
                    $DateTime = core_Type::getByName('datetime(format=smartTime)');
                    $row->{$eTimeField} = '<span class="quiet nowrap">N/A</span>';
                    if (!empty($rec->{$eTimeField})) {
                        $row->{$eTimeField} = $DateTime->toVerbal($rec->{$eTimeField});
                    }
                }

                if(!empty($rec->timeStart)) {
                    $row->timeStart = dt::mysql2verbal($rec->timeStart, 'd.m.Y H:i');
                    $row->expectedTimeStart = ht::createHint($row->expectedTimeStart, planning_TargetTimes::getStartHint($rec), empty($rec->targetStartConflict) ? 'img/16/pin.png' : 'img/16/red-warning.png', false);
                }
            }

            $expectedDuration = dt::secsBetween($rec->expectedTimeEnd, $rec->expectedTimeStart);
            $durationUom = ($expectedDuration < 60) ? 'seconds' : (($expectedDuration < 3600) ? 'minutes' : 'hours');
            $row->expectedDuration = empty($expectedDuration) ? '<span class="quiet nowrap">N/A</span>' : core_Type::getByName("time(uom={$durationUom},noSmart)")->toVerbal($expectedDuration);
        }

        $calcedDurationUom = ($rec->calcedDuration < 60) ? 'seconds' : (($rec->calcedDuration < 3600) ? 'minutes' : 'hours');
        $row->calcedDuration = core_Type::getByName("time(uom={$calcedDurationUom},noSmart)")->toVerbal($rec->calcedDuration);
        if(haveRole('debug')){
            $row->calcedDuration = ht::createHint($row->calcedDuration, "Текуща|* (debug): " . core_Type::getByName("time(uom={$calcedDurationUom},noSmart)")->toVerbal($rec->calcedCurrentDuration), 'noicon');
        }

        if(isset($rec->assetId)){
            if(isset($fields['-single'])) {
                $row->assetId = new core_ET(planning_AssetResources::getTitleById($rec->assetId));
                $assetSingleUrlArray = planning_AssetResources::getSingleUrlArray($rec->assetId);
                if(!Mode::isReadOnly()){
                    if(countR($assetSingleUrlArray)){
                        $assetSingleUrlArray['Tab'] = 'Tasks';
                    }
                    $row->assetId = ht::createLink($row->assetId, $assetSingleUrlArray, false, 'ef_icon=img/16/equipment.png');
                }
            }
            if(planning_Tasks::haveRightFor('list') && !Mode::is('printing')) {
                if(isset($fields['-single'])) {
                    $row->assetId->append(ht::createLink('', array('planning_Tasks', 'list', 'assetId' => $rec->assetId), false, 'ef_icon=img/16/funnel.png,title=Филтър по оборудване'));
                } else {
                    $row->assetId = ht::createLink(planning_AssetResources::getTitleById($rec->assetId), array('planning_Tasks', 'list', 'assetId' => $rec->assetId), false, 'ef_icon=img/16/equipment.png,title=Филтър по оборудване');
                }
            }
        }

        $row->originId = $origin->getHyperlink(true);

        // Показване на разширеното описание на артикула
        if (isset($fields['-single'])) {
            if (!Mode::is('printing')) {
                $row->progressScrollLink = "<a href=\"javascript:void(0)\""
                    . " class=\"task-progress-scroll\""
                    . " title=\"Скролиране до бутона за добавяне на прогрес\""
                    . " style=\"color:#1a5fb4;text-decoration:underline;cursor:pointer;\">"
                    . tr('Прогрес')
                    . "</a>";
            } else {
                $row->progressScrollLink = tr('Прогрес');
            }
            foreach (array('firstProgress', 'actualStart', 'lastProgressProduction', 'lastChangeStateOn', 'lastProgress') as $progressFld){
                if(empty($rec->{$progressFld})) {
                    $row->{$progressFld} = "<span class='quiet nowrap'>n/a</span>";
                }
            }

            $actualStart = $rec->actualStart ?? null;
            $actualStartDate = $actualStart ? dt::mysql2verbal($actualStart, 'd.m.Y H:i:s (l)', null, false, false) : 'n/a';
            $row->actualStartHint = ht::escapeAttr(tr('Фактическо / Реално начало') . ': ' . $actualStartDate);

            $eFields = static::getExpectedDeviations($rec, true);
            $row->deviationNettoNotice = $eFields['notice'];
            $row->deviationNettoWarning = $eFields['warning'];
            $row->deviationNettoCritical = $eFields['critical'];

            $dependantTaskArr = planning_StepConditions::getPrevAndNextTasks($rec);
            if (!empty($dependantTaskArr[$rec->id]['previous'])) {
                $dependantTask = planning_StepConditions::renderTaskBlock($dependantTaskArr[$rec->id]['previous'], 'bigBar');
                $row->dependantProgress = implode("", $dependantTask);
            }

            if (!Mode::is('printing')) {
                $row->toggleBtn = "<a href=\"javascript:toggleDisplay('{$rec->id}inf')\"  style=\"background-image:url(" . sbf('img/16/toggle1.png', "'") . ');" class=" plus-icon more-btn"> </a>';
                $row->productDescriptionStyle = 'display: none;';
            }

            $jobRec = planning_Jobs::fetch("#containerId = {$rec->originId}");
            $row->productDescription = cat_Products::getAutoProductDesc($jobRec->productId, null, 'detailed', 'job');
            Mode::push('text', 'xhtml');
            $packagingData = planning_Jobs::getJobProductPackagingData($jobRec);
            unset($packagingData->listFields['user']);
            unset($packagingData->listFields['eanCode']);
            $packagingTpl = cls::get('cat_products_Packagings')->renderPackagings($packagingData);
            $row->jobProductPackagings = $packagingTpl;
            Mode::pop('text', 'xhtml');

            $row->tId = $rec->id;

            if (core_Packs::isInstalled('batch')) {
                if ($BatchDef = batch_Defs::getBatchDef($rec->productId)) {
                    if ($BatchDef instanceof batch_definitions_Job) {
                        $row->batch = $BatchDef->getDefaultBatchName($origin->that);
                    }
                }
            }

            if (empty($rec->labelPackagingId)) {
                $row->labelPackagingId = "<span class='quiet nowrap'>N/A</span>";
                $row->labelQuantityInPack = "<span class='quiet nowrap'>N/A</span>";
            } else {
                if (empty($rec->labelQuantityInPack)) {
                    $labelProductId = ($rec->isFinal == 'yes') ? $origin->fetchField('productId') : $rec->productId;
                    $quantityInPackDefault = static::getDefaultQuantityInLabelPackagingId($labelProductId, $rec->measureId, $rec->labelPackagingId, $rec->id);
                    $expectedLabelQuantityInPack = $quantityInPackDefault;
                    $quantityInPackDefault = "<span class='blueText'>" . core_Type::getByName('double(smartRound)')->toVerbal($quantityInPackDefault) . "</span>";
                    $quantityInPackHint = ($rec->isFinal == 'yes') ? 'Средно от въведения прогрес или от опаковката/мярката на артикула' : 'От опаковката/мярката на артикула';
                    $quantityInPackDefault = ht::createHint($quantityInPackDefault, $quantityInPackHint);
                    $row->labelQuantityInPack = $quantityInPackDefault;
                } else {
                    $row->labelQuantityInPack .= " {$row->measureId}";
                    $expectedLabelQuantityInPack = $rec->labelQuantityInPack;
                }

                if (cat_UoM::fetchField($rec->labelPackagingId, 'type') != 'uom') {
                    $expectedLabelPacks = core_Type::getByName('double(smartRound,maxDecimals=1)')->toVerbal($rec->plannedQuantity / $expectedLabelQuantityInPack);

                    // Преброяване на уникалните произв. номера
                    $dQuery = planning_ProductionTaskDetails::getQuery();
                    $checkProductId = ($rec->isFinal == 'yes') ? $jobRec->productId : $rec->productId;
                    $dQuery->where("#taskId = {$rec->id} AND #productId = {$checkProductId} AND #type = 'production' AND #state != 'rejected'");
                    $dQuery->XPR('countSerials', 'int', 'COUNT(DISTINCT(#serial))');
                    $producedCountVerbal = core_Type::getByName('int')->toVerbal($dQuery->fetch()->countSerials ?? 0);
                    $expectedLabelPacks = "<span style='color:green'>{$producedCountVerbal}</span> / {$expectedLabelPacks}";
                    $row->labelPackagingId .= ", {$expectedLabelPacks} " . tr('бр.');
                }
            }

            $row->labelTemplate = (isset($rec->labelTemplate)) ? ht::createHint(ht::createLink("№{$rec->labelTemplate}", label_Templates::getSingleUrlArray($rec->labelTemplate)), label_Templates::getTitleById($rec->labelTemplate)) : "<span class='quiet nowrap'>N/A</span>";

            // Линк към отпечаванията ако има
            if (label_Prints::haveRightFor('list')) {
                if ($printCount = label_Prints::count("#classId = {$mvc->getClassId()} AND #objectId = {$rec->id}")) {
                    $row->printCount = core_Type::getByName('int')->toVerbal($printCount);
                    $row->printCount = ht::createLink($row->printCount, array('label_Prints', 'list', 'classId' => $mvc->getClassId(), 'objectId' => $rec->id, 'ret_url' => true));
                }
            }

            if ($rec->isFinal == 'yes') {
                $row->productCaption = tr('Финален етап');
                $row->originProductId = cat_Products::getHyperlink($origin->fetchField('productId'), true);
            } else {
                $row->productCaption = tr('Етап');
                unset($row->isFinal);
            }

            $row->jobState = $origin->fetchField('state');
            $row->originId = planning_plg_StateManager::markStopped($row->originId, $row->jobState);

            if (isset($rec->wasteProductId)) {
                $row->wasteProductId = cat_Products::getHyperlink($rec->wasteProductId, true);
            }

            if (!empty($rec->employees)) {
                $employees = planning_Hr::getPersonsCodesArr($rec->employees, true);
                $row->employees = implode(', ', $employees);
            }

            $compareProductId = (($rec->isFinal ?? null) == 'yes') ? ($jobRec->productId ?? null) : ($rec->productId ?? null);
            $compareMeasureId = cat_Products::fetchField($compareProductId, 'measureId');
            $expectedMeasureQuantityInPack = (($rec->measureId ?? null) == $compareMeasureId) ? 1 : (cat_products_Packagings::getPack($compareProductId, $rec->measureId ?? null)->quantity ?? 1);

            // Ако има разминаване с очакваното к-во в опаковка да се покаже
            if ($rec->quantityInPack != $expectedMeasureQuantityInPack) {
                $dUoms = cat_UoM::getShortName($rec->measureId) . "/" . cat_UoM::getShortName($compareMeasureId);
                $quantityInPackVerbal = core_Type::getByName('double(smartRound)')->toVerbal($rec->quantityInPack);
                $diffMsg = "Отношението на|* |{$dUoms}|* се разминава със записаното при създаването на Операцията|*: {$quantityInPackVerbal}! |Приключете операцията и създайте нова (без да клонирате!), за да продължите с актуалното количество!";
                $row->plannedQuantity = ht::createHint($row->plannedQuantity, $diffMsg, 'img/16/red-warning.png', false);
            }

            $canStore = cat_Products::fetchField($rec->productId, 'canStore');
            $row->producedCaption = ($canStore == 'yes') ? tr('В склад') : tr('Изпълн.');

            // Ако има избрано оборудване
            if (isset($rec->assetId)) {
                $hintSimultaneity = false;
                $assetSimultaneity = $rec->simultaneity;
                if (!isset($assetSimultaneity)) {
                    $assetSimultaneity = planning_AssetResources::fetchField($rec->assetId, 'simultaneity');
                    $hintSimultaneity = true;
                }
                $row->simultaneity = core_Type::getByName('int')->toVerbal($assetSimultaneity);
                if ($hintSimultaneity) {
                    $row->simultaneity = ht::createHint("<span class='blueText'>{$row->simultaneity}</span>", 'Зададено е в оборудването');
                }

                if (isset($rec->prevAssetId)) {
                    $row->assetId = ht::createHint($row->assetId, "Предишно оборудване|*: " . planning_AssetResources::getTitleById($rec->prevAssetId), 'warning', false);
                }

                if (haveRole('debug')) {
                    $row->orderByAssetId = isset($rec->orderByAssetId) ? $row->orderByAssetId : 'n/a';
                    $row->assetId = ht::createHint($row->assetId, "Подредба|*: {$row->orderByAssetId}", 'img/16/bug.png');
                }

                if (!in_array($rec->state, array('closed', 'rejected'))) {

                    // Показва се след коя ще започне
                    $startAfter = $mvc->getPrevOrNextTask($rec);
                    if (isset($startAfter)) {
                        $startAfterTitle = $mvc->getAlternativeTitle($startAfter, true);
                        if(!Mode::isReadOnly()){
                            $singleUrl = planning_Tasks::getSingleUrlArray($startAfter);
                            if(countR($singleUrl)){
                                $startAfterTitle = ht::createLink($startAfterTitle, $singleUrl);
                            }

                            $startAfterTitleFull = $mvc->getAlternativeTitle($startAfter);
                            $startAfterTitle = ht::createHint($startAfterTitle, "|*{$startAfterTitleFull}", 'notice', false);
                        }
                        $row->startAfter = $startAfterTitle;
                    } else {
                        $row->startAfter = tr('Първа за оборудването');
                    }
                }
            } else {
                $row->assetId = "<span class='quiet nowrap'>N/A</span>";
                $row->assetId = ht::createHint($row->assetId, 'Операцията няма да може да стане заявка/да бъде активирана, докато няма избрано оборудване|*!', 'warning');
            }

            if($rec->state != 'rejected'){
                $taskCount = planning_Tasks::count("#originId = {$rec->originId} AND #saoOrder IS NOT NULL AND #state != 'rejected'");
                $row->taskCount = core_Type::getByName('int')->toVerbal($taskCount);
            }

            $prevTaskHint = false;
            $prevTaskId = $rec->previousTask;
            if(empty($row->previousTask)){
                $prevTaskId = key($mvc->getPreviousTaskIds($rec, 1));
                $prevTaskHint = true;
            }
            if(!empty($prevTaskId)){
                $row->previousTask = $mvc->getHyperlink($prevTaskId);
                if($prevTaskHint){
                    $row->previousTask = ht::createHint($row->previousTask, 'Автоматично определена', 'notice', false);
                }
            }

            if(!Mode::isReadOnly()){
                if($mvc->haveRightFor('editprevioustask', $rec)){
                    $rec->_hasManualPreviousTask = true;
                    if(empty($row->previousTask)){
                        $row->previousTask = tr('Няма');
                    }
                    $row->previousTask .= ht::createLink('', array($mvc, 'editprevioustask', $rec->id, 'ret_url' => true), false, 'ef_icon=img/16/edit-icon.png,title=Задаване/промяна на предходен етап|*!');
                }
            }

            // Показване на невложеното от предходна ПО
            $notConvertedFromPreviousTasks = array();
            $previousTaskIds = $mvc->getPreviousTaskIds($rec);
            foreach ($previousTaskIds as $prevTaskId){
                $leftOver = $mvc->getLeftOverQuantityInStock($prevTaskId);
                if(!empty($leftOver)){
                    $prevTaskRec = $mvc->fetch($prevTaskId);
                    $prevRecStepMeasureId = cat_Products::fetchField($prevTaskRec->productId, 'measureId');
                    $prevRecStepMeasureVerbal = cat_UoM::getShortName($prevRecStepMeasureId);
                    $tmpString = "{$prevTaskRec->saoOrder}. " . cat_Products::getTitleById($prevTaskRec->productId) . ": {$leftOver} {$prevRecStepMeasureVerbal}";
                    $notConvertedFromPreviousTasks[] = $tmpString;
                }
            }
            if(countR($notConvertedFromPreviousTasks)){
                $row->notConvertedFromPreviousTasks = implode('<br>', $notConvertedFromPreviousTasks);
                $row->notConvertedFromPreviousTasks = "<b class='red'>{$row->notConvertedFromPreviousTasks}</b>";
            } else {
                if(!empty($row->previousTask)){
                    $row->notConvertedFromPreviousTasks = tr("Няма");
                }
            }

            if(!empty($rec->mandatoryDocuments)){
                $row->mandatoryDocuments = ht::createHint(tr('Има посочени'), $row->mandatoryDocuments);
            } else {
                $row->mandatoryDocuments = tr('Няма');
            }

            $jobNotes = $origin->fetchField('notes');
            if(!empty($jobNotes)){
                $row->jobNotes = core_Type::getByName('richtext(hideTextAfterLength=100)')->toVerbal($jobNotes);
            }

            // Показване на теглото на брака в сингъла на ПО
            if(!empty($rec->scrappedQuantity) && $rec->showadditionalUom == 'yes'){
                if(!cat_UoM::isWeightMeasure($rec->measureId)){
                    $sQuery = planning_ProductionTaskDetails::getQuery();
                    $sQuery->where("#taskId = {$rec->id} AND #type = 'scrap' AND #state != 'rejected' AND #productId = {$rec->productId}");
                    $sQuery->XPR('sum', 'double', 'SUM(#netWeight)');
                    $scrappedNetWeight = $sQuery->fetch()->sum ?? 0;
                    if($scrappedNetWeight){
                        $scrappedNetWeightVerbal = core_Type::getByName('cat_type_Weight')->toVerbal($scrappedNetWeight);
                        $row->scrappedQuantity = "{$row->scrappedQuantity} <small style='font-weight:normal;color:darkblue;font-style:italic;' class='secondMeasure'>({$scrappedNetWeightVerbal}) </small>";
                    }
                }
            }
        }

        if(isset($fields['-list']) && !Mode::is('isReorder')) {
            if(planning_ProductionTaskDetails::haveRightFor('fastprogress', (object)array('taskId' => $rec->id))) {
                core_RowToolbar::createIfNotExists($row->_rowTools);
                $row->_rowTools->addLink('Прогрес', array('planning_ProductionTaskDetails', 'fastprogress', 'taskId' => $rec->id, 'ret_url' => true), 'ef_icon=img/16/package.png, title=Добавяне на оставащия прогрес,alwaysShow');
            }
        }

        if (empty($rec->indTime)) {
            $row->indTime = "<span class='quiet nowrap'>N/A</span>";
        }
        $row->progress = "<span style='color:{$grey};'>{$row->progress}</span>";
        core_Debug::stopTimer('RENDER_VERBAL');

        return $row;
    }


    /**
     * Коя е предходната ПО в рамките на заданието
     *
     * @param stdClass|int $rec
     * @param int|null $limit
     * @return array
     */
    private function getPreviousTaskIds($rec, $limit = null)
    {
        $rec = $this->fetchRec($rec);
        $tQuery = planning_Tasks::getQuery();
        $tQuery->where("#saoOrder < '{$rec->saoOrder}' AND #originId = {$rec->originId} AND #state != 'rejected' AND #id != '{$rec->id}'");
        $tQuery->orderBy('saoOrder', "DESC");

        return arr::extractValuesFromArray($tQuery->fetchAll(), 'id');
    }


    /**
     * Какво е дефолтното количество в опаковката за етикетиране
     *
     * @param int $productId
     * @param int $measureId
     * @param int $labelPackagingId
     * @param int|null $taskId
     * @return float|int $quantityInPackDefault
     */
    public static function getDefaultQuantityInLabelPackagingId($productId, $measureId, $labelPackagingId, $taskId = null)
    {
        $productMeasureId = cat_Products::fetchField($productId, 'measureId');
        if (isset($taskId)) {

            // Показване на средното к-во в опаковка от реалните данни
            $taskRec = planning_Tasks::fetch($taskId);
            if ($taskRec->isFinal != 'yes') {
                $dQuery = planning_ProductionTaskDetails::getQuery();
                $dQuery->where("#taskId = {$taskId} AND #productId = {$productId} AND #type='production' AND #state != 'rejected'");
                $dRecs = array();
                while ($dRec = $dQuery->fetch()) {
                    $dRecs[$dRec->serial] = ($dRecs[$dRec->serial] ?? 0) + $dRec->quantity;
                }
                $detailsCount = countR($dRecs);
                if ($detailsCount) {
                    $round = cat_UoM::fetchField($measureId, 'round');
                    $res = round((array_sum($dRecs) / $detailsCount) / $taskRec->quantityInPack, $round);

                    return $res;
                }
            }
        }

        $packRec = cat_products_Packagings::getPack($productId, $labelPackagingId);
        $quantityInPackDefault = is_object($packRec) ? $packRec->quantity : 1;

        if (isset($measureId) && $productMeasureId != $measureId) {
            $packRec1 = cat_products_Packagings::getPack($productId, $measureId);
            $quantityInSecondMeasure = is_object($packRec1) ? $packRec1->quantity : 1;
            $quantityInPackDefault = (1 / $quantityInSecondMeasure) * $quantityInPackDefault;
            $round = cat_UoM::fetchField($measureId, 'round');
            $quantityInPackDefault = round($quantityInPackDefault, $round);
        }

        return $quantityInPackDefault;
    }


    /**
     * Интерфейсен метод на doc_DocumentInterface
     */
    public function getDocumentRow_($id)
    {
        $rec = $this->fetch($id);
        $row = new stdClass();

        $row->title = self::getRecTitle($rec);
        $row->authorId = $rec->createdBy;
        $row->author = $this->getVerbal($rec, 'createdBy');
        $row->recTitle = $row->title;
        $row->state = $rec->state;
        $row->subTitle = doc_Containers::getDocument($rec->originId)->getShortHyperlink();

        return $row;
    }


    /**
     * Прави заглавие на ПО от данните в записа
     */
    public static function getRecTitle($rec, $escaped = true)
    {
        $me = cls::get(get_called_class());
        $title = "Opr{$rec->id} - {$me->getStepTitle($rec->productId)}";
        if (!empty($rec->subTitle)) {
            $title .= " {$me->getFieldType('subTitle')->toVerbal($rec->subTitle)}";
        }

        return $title;
    }


    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        $rec = &$form->rec;

        if ($form->isSubmitted()) {

            // Ако е финална операция
            $productId = $rec->productId;
            if ($rec->isFinal == 'yes') {
                $productId = doc_Containers::getDocument($rec->originId)->fetchField('productId');
                if ($otherTaskId = planning_Tasks::fetchField("#originId = {$rec->originId} AND #state != 'rejected' AND #isFinal = 'yes' AND #productId != {$rec->productId}")) {
                    $otherTaskLink = planning_Tasks::getHyperlink($otherTaskId, true);
                    $form->setWarning('productId', "По заданието вече има операция за друг финален етап|*: {$otherTaskLink}");
                }
            }

            $packRec = cat_products_Packagings::getPack($productId, $rec->measureId);
            $rec->quantityInPack = (is_object($packRec)) ? $packRec->quantity : 1;
            $rec->title = cat_Products::getTitleById($rec->productId);

            planning_Centers::checkDeviationPercents($form);

            if (in_array($form->cmd, array('save_pending', 'save_pending_new'))) {
                if (empty($rec->indTime) && empty($rec->timeDuration) && empty($rec->timeStart)) {
                    $form->setError('timeDuration,indTime,timeStart', "Необходими са данни за да се изчисли продължителността на операцията|*!");
                }
            }

            if (in_array($rec->state, array('active', 'wakeup', 'stopped')) && empty($form->_cloneForm)) {
                if (empty($rec->timeDuration) && empty($rec->assetId)) {
                    $form->setError('timeDuration,assetId,indTime', "Продължителността/нормата и оборудването са задължителни при започната операция|*!");
                }
            }

            if (empty($form->rec->_editActive)) {
                if (isset($rec->wasteProductId)) {
                    $wasteRec = cat_Products::fetch($rec->wasteProductId, 'measureId,generic');
                    if (($wasteRec->generic ?? null) == 'yes') {
                        $form->setError('wasteProductId', "Избраният отпадък е генеричен (обобщаващ)|*! |Трябва да бъде заместен с конкретния такъв|*!");
                    }

                    if ((($rec->wasteStart ?? 0) + ($rec->wastePercent ?? 0)) <= 0) {
                        $form->setError('wasteStart,wastePercent', "Количеството на отпадъка не може да се сметне|*!");
                    }
                } else {
                    if (isset($rec->wasteStart) || isset($rec->wastePercent)) {
                        $form->setError('wasteProductId,wasteStart,wastePercent', "Не е посочен отпадък|*!");
                    }
                }
            }

            if (!$form->gotErrors()) {
                $rec->_fromForm = true;

                // Ако не е въведено точен час се добавя началото на работното време на машината
                if (!empty($rec->timeStart) && isset($rec->assetId)) {
                    if (strpos($rec->timeStart, ' 00:00:00') !== false) {
                        if ($scheduleId = planning_AssetResources::getScheduleId($rec->assetId)) {
                            $timeStartDate = dt::verbal2mysql($rec->timeStart, false);
                            $startTimes = hr_Schedules::getStartingTimes($scheduleId, $timeStartDate, $timeStartDate);
                            if (isset($startTimes[$timeStartDate])) {
                                $rec->timeStart = str_replace(' 00:00:00', " {$startTimes[$timeStartDate]}", $rec->timeStart);
                            }
                        }
                    }
                }
                planning_TargetTimes::validateForm($mvc, $form);
            }
        }
    }


    /**
     * Добавя допълнителни полетата в антетката
     *
     * @param core_Master $mvc
     * @param NULL|array $resArr
     * @param object $rec
     * @param object $row
     */
    protected static function on_AfterGetFieldForLetterHead($mvc, &$resArr, $rec, $row)
    {
        unset($resArr['ident']);
        unset($resArr['versionAndDate']);
        unset($resArr['createdBy']);
        unset($resArr['createdOn']);

        $display = (in_array($rec->state, array('pending', 'draft', 'waiting', 'rejected', 'stopped')) || haveRole('task,officer')) ? 'block' : 'none';
        $toggleClass = (in_array($rec->state, array('pending', 'draft', 'waiting', 'rejected', 'stopped')) || haveRole('task,officer')) ? 'show-btn' : '';

        if (Mode::is('printing')) {
            $resArr['info'] = array('name' => tr('Операция'), 'val' => tr("|*<table style='display:{$display}' class='docHeaderVal'>
                <tr><td style='font-weight:normal'>№:</td><td>[#ident#]</td></tr>
                <tr><td style='font-weight:normal'>|Създаване от|*:</td><td>[#createdBy#]</td></tr>
                <tr><td style='font-weight:normal'>|Създаване на|*:</td><td>[#createdOn#]</td></tr>
                </table>"));
        }

        if ($rec->showadditionalUom == 'no') {
            unset($row->totalWeight);
            unset($row->totalNetWeight);
            unset($row->totalNetWeight);
        } else {
            $centerRec = planning_Centers::fetch("#folderId = {$rec->folderId}", 'useTareFromParamId,useTareFromPackagings');
            $row->totalWeight = empty($rec->totalWeight) ? "<span class='quiet nowrap'>N/A</span>" : $row->totalWeight;
            if (empty($centerRec->useTareFromParamId) && empty($centerRec->useTareFromPackagings)) {
                unset($row->totalNetWeight);
            } else {
                $row->totalNetWeight = empty($rec->totalNetWeight) ? "<span class='quiet nowrap'>N/A</span>" : $row->totalNetWeight;
            }
        }

        $canStore = cat_Products::fetchField($rec->productId, 'canStore');
        if ($canStore == 'yes') {
            $resArr['additional'] = array('name' => tr('Тегло на произведеното'), 'val' => tr("|*<table style='display:{$display}' class='docHeaderVal'>
                <!--ET_BEGIN totalWeight--><tr><td style='font-weight:normal'>|Общо бруто|*:</td><td>[#totalWeight#]</td></tr><!--ET_END totalWeight-->
                <!--ET_BEGIN totalNetWeight--><tr><td style='font-weight:normal'>|Общо нето|*:</td><td>[#totalNetWeight#]</td></tr><!--ET_END totalNetWeight-->
                <!--ET_BEGIN notifications--><tr><td colspan='2'>[#notifications#]</td></tr><!--ET_END notifications-->
                <tr><td style='font-weight:normal'>|Режим|*:</td><td>[#showadditionalUom#]</td></tr>
                </table>"));

            if ($rec->showadditionalUom == 'yes') {
                $row->notifications = implode(' ', array($row->deviationNettoNotice, $row->deviationNettoWarning, $row->deviationNettoCritical));
            }
        }

        // След активиране избраният отпадък вече е в планираните артикули
        $showWasteProduct = isset($rec->wasteProductId) && !in_array($rec->state, array('active', 'wakeup', 'stopped', 'closed'));
        if (!$showWasteProduct) {
            unset($row->wasteProductId);
        }
        $wasteArr = planning_ProductionTaskProducts::getTotalWasteArr($rec->threadId);
        if ($showWasteProduct || countR($wasteArr)) {
            $wasteRows = '';
            $wasteCaption = tr('Отпадък');
            foreach ($wasteArr as $key => $wasteRow) {
                $wasteProductLink = $wasteRow->productLink ?? '';
                $wasteQuantity = $wasteRow->quantityVerbal ?? '';
                if ($key === 'total') {
                    $wasteCaption = "{$wasteProductLink}: {$wasteQuantity}";
                    continue;
                }
                $wasteRows .= "<tr><td style='font-weight:normal'>{$wasteProductLink}</td><td class='nowrap'><b>{$wasteQuantity}</b></td></tr>";
            }
            $wasteStart = $row->wasteStart ?? 'n/a';
            $wastePercent = $row->wastePercent ?? 'n/a';
            $wasteCaption = ht::createHint($wasteCaption, "Начален|*: {$wasteStart}, |Допустим|*: {$wastePercent}");
            $resArr['waste'] = array('name' => $wasteCaption, 'val' => tr("|*<div style='display:{$display}' class='docHeaderVal'><table class='taskWasteProducts'>
                <!--ET_BEGIN wasteProductId--><tr><td colspan='2'>[#wasteProductId#]</td></tr><!--ET_END wasteProductId-->") . $wasteRows . "</table></div>");
        }

        $labelPrintRow = "<tr><td style='font-weight:normal'>|Шаблон|*:</td><td>[#labelTemplate#]</td></tr>";
        if (!empty($row->printCount)) {
            $labelPrintRow = "<tr><td style='font-weight:normal'>|Отпечатвания|*:</td><td>[#printCount#],&nbsp;&nbsp;<span class='nowrap'><span style='font-weight:normal'>|Шаблон|*:</span> [#labelTemplate#]</span></td></tr>";
        }

        $resArr['labels'] = array('name' => tr('Етикетиране'), 'val' => tr("|*<table style='display:{$display}' class='docHeaderVal'>
                <tr><td style='font-weight:normal'>|Производ. №|*:</td><td>[#labelType#]</td></tr>
                <tr><td style='font-weight:normal'>|Опаковка|*:</td><td>[#labelPackagingId#]</td></tr>
                <tr><td style='font-weight:normal'>|В опаковка|*:</td><td>[#labelQuantityInPack#]</td></tr>
                {$labelPrintRow}
                </table>"));

        $resArr['indTimes'] = array('name' => tr('Заработка'), 'val' => tr("|*<table style='display:{$display}' class='docHeaderVal'>
                <tr><td style='font-weight:normal'>|Норма|*:</td><td>[#indTime#]</td></tr>
                <tr><td style='font-weight:normal'>|Мярка|*:</td><td>[#indPackagingId#]</td></tr>
                <tr><td style='font-weight:normal'>|Разпределяне|*:</td><td>[#indTimeAllocation#]</td></tr>
                <!--ET_BEGIN simultaneity--><tr><td style='font-weight:normal'>|Едновременност|*:</td><td>[#simultaneity#]</td></tr><!--ET_END simultaneity-->
                </table>"));

        if (core_Packs::isInstalled('batch')) {
            if ($rec->followBatchesForFinalProduct != 'no') {
                $batchTpl = planning_ProductionTaskDetails::renderBatchesSummary($rec);
                if ($batchTpl instanceof core_ET) {
                    $resArr['batches'] = array('name' => tr('Партиди'), 'val' => $batchTpl->getContent());
                }
            }
        }

        if (!Mode::is('printing')) {
            $toggleBtnJs = "javascript:toggleDisplayByClass('btnShowHeaderInfo', 'docHeaderVal')";
            $hideBtn = ht::createLink('', $toggleBtnJs, false, array('id' => 'btnShowHeaderInfo', 'class' => "more-btn {$toggleClass}", 'title' => tr('Показване/Скриване на настройките на операцията')));
            $hideBtn = $hideBtn->getContent();
            $resArr['toggle'] = array('name' => "<div style='float:right'>{$hideBtn}</div>", 'val' => tr(""));
        }

        if (isset($rec->indPackagingId) && !empty($rec->indTime)) {
            $row->indTime = core_Type::getByName("planning_type_ProductionRate(measureId={$rec->indPackagingId})")->toVerbal($rec->indTime);
        }
    }


    /**
     * Антетката следва общото ограничение за ширината на секциите.
     */
    protected static function on_AfterGetLetterHead($mvc, &$res, $rec, $row)
    {
        $res->prepend("<div class='scrolling-holder'>");
        $res->append('</div>');
    }


    /**
     * След подготовка на антетката
     */
    protected static function on_AfterPrepareHeaderLines($mvc, &$res, $headerArr)
    {
        $waste = $headerArr['waste'] ?? null;
        unset($headerArr['waste']);
        $isNarrow = Mode::is('screenMode', 'narrow') && !Mode::is('printing');

        if ($isNarrow) {
            $res = new ET("<tr><td><table class='subInfo taskHeaderSections'>");
            foreach ((array)$headerArr as $value) {
                $val = new ET("<td class='antetkaCell' style=\"padding-bottom: 7px;\"><b>{$value['val']}</b></td>");
                $name = new ET("<td class='nowrap' style='width: 1%;border-bottom: 1px solid #ccc; font-weight: bold;'>{$value['name']}</td>");
                $res->append('<tr>');
                $res->append($name);
                $res->append('</tr><tr>');
                $res->append($val);
                $res->append('</tr>');
            }
        } elseif (isset($waste)) {
            // Отпадъкът не участва в разпределянето на ширината на горните колони.
            $res = $mvc->prepareHeaderLines($headerArr);
        }

        if (isset($waste)) {
            $colspan = $isNarrow ? 1 : countR($headerArr);
            $wasteName = $waste['name'] ?? '';
            $wasteValue = $waste['val'] ?? '';
            $res->append(new ET("<tr><td colspan='{$colspan}' style='padding:0;'>
                <div class='taskWasteDivider'></div>
                <div class='taskWasteSummary'>
                    <div class='nowrap'>{$wasteName}</div>
                    <div class='taskWasteItems'>{$wasteValue}</div>
                </div>
                </td></tr>"));
        }

        if ($isNarrow) {
            $res->append("</table></td></tr>");
        }
    }


    /**
     * Обновява данни в мастъра
     *
     * @param int $id първичен ключ на статия
     *
     * @return int $id ид-то на обновения запис
     */
    public function updateMaster_($id)
    {
        core_Debug::startTimer('UPDATE_TASK_MASTER');
        $rec = $this->fetch($id);
        $updateFields = 'totalQuantity,totalWeight,totalNetWeight,scrappedQuantity,producedQuantity,progress,modifiedOn,modifiedBy,prevAssetId,assetId,lastProgress,lastProgressProduction,firstProgress';

        // Ако е записано в сесията, че е подменена машината да се подмени и в операцията
        if ($newAssetId = Mode::get("newAsset{$rec->id}")) {
            $rec->prevAssetId = $rec->assetId;
            $rec->assetId = $newAssetId;
            $rec->orderByAssetId = null;
            Mode::setPermanent("newAsset{$rec->id}", null);

            $this->forceCalcTimes = true;
            $updateFields .= ',orderByAssetId';
            $this->logWrite("Промяна на оборудването ", $rec->id);
        }

        // Колко е общото к-во досега
        $dQuery = planning_ProductionTaskDetails::getQuery();
        $productId = ($rec->isFinal == 'yes') ? planning_Jobs::fetchField("#containerId = {$rec->originId}", 'productId') : $rec->productId;
        $dQuery->where("#taskId = {$rec->id} AND #state != 'rejected'");

        $rec->lastProgressProduction = $rec->lastProgress = $rec->firstProgress = null;
        $rec->totalWeight = $rec->totalQuantity = $rec->scrappedQuantity = $rec->totalNetWeight = 0;
        while ($dRec = $dQuery->fetch()) {
            if($dRec->productId == $productId && in_array($dRec->type, array('production', 'scrap'))){
                if ($dRec->type == 'production') {
                    $quantity = $dRec->quantity / $rec->quantityInPack;
                    $rec->totalQuantity += $quantity;
                    $rec->totalWeight += $dRec->weight;
                    if (isset($dRec->netWeight)) {
                        $rec->totalNetWeight += $dRec->netWeight;
                    }
                } else {
                    $rec->scrappedQuantity += $dRec->quantity / $rec->quantityInPack;
                    $rec->totalWeight -= $dRec->weight;
                    if (isset($dRec->netWeight)) {
                        $rec->totalNetWeight -= $dRec->netWeight;
                    }
                }
            }

            // Преизчисляване на последните/първите прогреси
            $progressDate = $dRec->date ?? $dRec->createdOn;
            if(in_array($dRec->type, array('production', 'scrap'))){
                if($progressDate > $rec->lastProgressProduction){
                    $rec->lastProgressProduction = $progressDate;
                }
            }
            if($progressDate > $rec->lastProgress){
                $rec->lastProgress = $progressDate;
            }
            if(is_null($rec->firstProgress) || $progressDate < $rec->firstProgress){
                $rec->firstProgress = $progressDate;
            }
        }

        // Изчисляваме колко % от зададеното количество е направено
        if (!empty($rec->plannedQuantity)) {
            $percent = ($rec->totalQuantity - $rec->scrappedQuantity) / $rec->plannedQuantity;
            $rec->progress = round($percent, 2);
        }

        $rec->progress = max(array($rec->progress, 0));

        $producedQuantity = 0;
        $noteQuery = planning_DirectProductionNote::getQuery();
        $noteQuery->where("#productId = {$productId} AND #state = 'active' AND #originId = {$rec->containerId}");
        while ($nRec = $noteQuery->fetch()) {
            if ($nRec->packagingId == $rec->measureId) {
                $producedQuantity += $nRec->packQuantity;
            } else {
                $producedQuantity += $nRec->quantity;
            }
        }

        // Обновяване на произведеното по заданието
        if ($producedQuantity != $rec->producedQuantity) {
            planning_Jobs::updateProducedQuantity($rec->originId);
        }
        $rec->producedQuantity = $producedQuantity;

        // Ако има промяна в прогреса (само ако не е приключена операцията)
        $autoActivation = ($rec->state == 'pending' && planning_ProductionTaskDetails::count("#taskId = {$rec->id}"));
        $autoActivationMsg = null;

        // При първо добавяне на прогрес, ако е в заявка - се активира автоматично
        if ($autoActivation) {
            planning_plg_StateManager::changeState($this, $rec, 'activate');
            $this->logWrite('Активиране при прогрес', $rec->id);
            $autoActivationMsg = 'Операцията е активирана след добавяне на прогрес|*!';
        }

        if(Mode::get("autoCloseIfCompleted{$rec->id}")){
            if(in_array($rec->state, array('wakeup', 'active')) && $rec->progress >= 1){
                planning_plg_StateManager::changeState($this, $rec, 'close', 'Приключване при бърз прогрес');
                $autoActivationMsg = "Операцията е приключена";
            }
            Mode::setPermanent("autoCloseIfCompleted{$rec->id}", null);
        }

        if(!empty($autoActivationMsg)){
            core_Statuses::newStatus($autoActivationMsg);
        }

        $res = $this->save_($rec, $updateFields);
        plg_Search::forceUpdateKeywords($this, $rec);
        planning_TaskConstraints::calcTaskDuration($rec->id);

        core_Debug::stopTimer('UPDATE_TASK_MASTER');
        core_Debug::log('END UPDATE_TASK_MASTER: ' . round(core_Debug::$timers['UPDATE_TASK_MASTER']->workingTime ?? 0, 2));

        return $res;
    }


    /**
     * Папката по подразбиране за нова операция по задание: центъра на заданието, иначе неговата папка
     *
     * @param stdClass $jobRec
     *
     * @return int
     */
    public static function getDefaultFolderIdForJob($jobRec)
    {
        $folderId = (!empty($jobRec->department)) ? planning_Centers::fetchField($jobRec->department, 'folderId') : $jobRec->folderId;
        if (!self::canAddToFolder($folderId)) {
            $folderId = planning_Centers::getUndefinedFolderId();
        }

        return $folderId;
    }


    /**
     * Шаблонните операции за артикула на заданието - общи за страницата "Операция" и за Аида
     *
     * @param stdClass $jobRec
     *
     * @return array [systemId => (object) [task, folderId, existing (видимите вече създадени), canAdd]]
     */
    public static function getJobTemplateOptions($jobRec)
    {
        $res = array();
        $defaultTasks = cat_Products::getDefaultProductionTasks($jobRec, $jobRec->quantity);
        if (!countR($defaultTasks)) {

            return $res;
        }

        $defaultFolderId = self::getDefaultFolderIdForJob($jobRec);
        $existingByTemplate = planning_TaskOrder::existingByTemplate($defaultTasks, self::getJobOrderTasks($jobRec->containerId));
        foreach ($defaultTasks as $sysId => $defTask) {
            $folderId = isset($defTask->centerId) ? planning_Centers::fetchField($defTask->centerId, 'folderId') : $defaultFolderId;
            $existing = array();
            foreach ($existingByTemplate[$sysId] ?? array() as $taskId) {
                if (self::haveRightFor('single', $taskId)) {
                    $existing[$taskId] = $taskId;
                }
            }
            $canAdd = self::haveRightFor('add', (object) array('originId' => $jobRec->containerId, 'productId' => $defTask->productId, 'folderId' => $folderId));
            $res[$sysId] = (object) array('task' => $defTask, 'folderId' => $folderId, 'existing' => $existing, 'canAdd' => $canAdd);
        }

        return $res;
    }


    /**
     * Центровете за нова операция по заданието - общи за страницата "Операция" и за Аида
     *
     * @param stdClass $jobRec
     *
     * @return array [folderId => (object) [hasSteps, canAdd]]
     */
    public static function getJobCenterOptions($jobRec)
    {
        $res = array();
        foreach (planning_Centers::getCentersForTasks($jobRec->id) as $folderId => $name) {
            $canAdd = self::haveRightFor('add', (object) array('originId' => $jobRec->containerId, 'folderId' => $folderId));
            $res[$folderId] = (object) array('hasSteps' => (bool) planning_Steps::getCountByCenterFolderId($folderId), 'canAdd' => $canAdd);
        }

        return $res;
    }


    /**
     * Вариантите за нова операция от задание, като страницата на бутона "Операция":
     * шаблонните операции за артикула и нова операция във всеки център с етапи
     *
     * @param int $containerId - контейнер на източника
     *
     * @return array|null - [['title' => ..., 'params' => [...], 'warning' => ...]], null ако източникът не е задание
     */
    public static function getAddVariantsFromSource($containerId)
    {
        $Source = doc_Containers::getDocument($containerId);
        if (!$Source->isInstanceOf('planning_Jobs')) {

            return null;
        }

        $jobRec = $Source->fetch();
        $res = array();
        foreach (self::getJobTemplateOptions($jobRec) as $sysId => $option) {
            if (!$option->canAdd) continue;

            $defTask = $option->task;
            $title = tr('Шаблонна операция') . ': ' . $defTask->title . (!empty($defTask->subTitle) ? " ({$defTask->subTitle})" : '');
            $variant = array('title' => $title, 'params' => array('folderId' => $option->folderId, 'originId' => $containerId, 'title' => $defTask->title, 'systemId' => $sysId));
            if ($option->existing) {
                $handles = array_map(function ($taskId) { return '#' . self::getHandle($taskId); }, $option->existing);
                $variant['warning'] = tr('Вече е създадена') . ': ' . implode(', ', $handles);
            }
            $res[] = $variant;
        }

        foreach (self::getJobCenterOptions($jobRec) as $folderId => $option) {
            if (!$option->hasSteps || !$option->canAdd) continue;

            $title = tr('Нова операция в') . ' ' . doc_Folders::getTitleById($folderId, false);
            $res[] = array('title' => $title, 'params' => array('originId' => $containerId, 'folderId' => $folderId));
        }

        return $res;
    }


    /**
     * Проверка дали нов документ може да бъде добавен в
     * посочената папка като начало на нишка
     *
     * @param $folderId int ид на папката
     */
    public static function canAddToFolder($folderId)
    {
        $Cover = doc_Folders::getCover($folderId);

        return $Cover->isInstanceOf('planning_Centers');
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'add' || $action == 'edit' || $action == 'changestate') {
            if (isset($rec->originId)) {
                $origin = doc_Containers::getDocument($rec->originId);
                $state = $origin->fetchField('state');
                $notAllowedStates = ($action == 'edit') ? array('closed', 'rejected', 'draft', 'pending') : array('closed', 'rejected', 'draft', 'pending', 'stopped');
                if (in_array($state, $notAllowedStates)) {
                    $requiredRoles = 'no_one';
                }
            }
        }

        if ($action == 'add') {
            if (isset($rec->originId)) {
                // Може да се добавя само към активно задание
                if ($origin = doc_Containers::getDocument($rec->originId)) {
                    if (!$origin->isInstanceOf('planning_Jobs')) {
                        $requiredRoles = 'no_one';
                    } elseif ($origin->fetchField('type') == 'disassembly') {
                        $requiredRoles = 'no_one';
                    }
                }
            } elseif (!empty($rec->folderId)) {
                $requiredRoles = 'no_one';
            }
        }

        // Ако има прогрес, операцията не може да се оттегля
        if ($action == 'reject' && isset($rec)) {
            if (empty($rec->id) || planning_ProductionTaskDetails::fetchField("#taskId = {$rec->id} AND #state != 'rejected'")) {
                $requiredRoles = 'no_one';
            } elseif (!haveRole('task,ceo', $userId)) {
                $requiredRoles = 'no_one';
            }
        }

        if ($action == 'restore' && $rec) {
            if (isset($rec->originId)) {
                $origin = doc_Containers::getDocument($rec->originId);
                $state = $origin->fetchField('state');
                if ($state == 'rejected') {
                    $requiredRoles = 'no_one';
                }
            }
        }

        if ($action == 'printlabel' && isset($rec)) {
            if (empty($rec->labelPackagingId)) {
                $requiredRoles = 'no_one';
            }
        }

        if ($action == 'createjobtasks' && isset($rec)) {
            if (empty($rec->type) || empty($rec->jobId)) {
                $requiredRoles = 'no_one';
            } elseif (!in_array($rec->type, array('all', 'clone', 'cloneAll'))) {
                $requiredRoles = 'no_one';
            } else {
                $jobRec = planning_Jobs::fetch($rec->jobId);
                if (!$jobRec || !$mvc->haveRightFor('add', (object)array('folderId' => $rec->folderId ?? null, 'originId' => $jobRec->containerId))) {
                    $requiredRoles = 'no_one';
                } else {
                    if ($rec->type == 'clone') {
                        if (empty($rec->cloneId)) {
                            $requiredRoles = 'no_one';
                        }
                    } elseif ($rec->type == 'all') {
                        $defaultTasks = cat_Products::getDefaultProductionTasks($jobRec, $jobRec->quantity);

                        $defaultTaskCount = countR($defaultTasks);
                        if (!$defaultTaskCount) {
                            $requiredRoles = 'no_one';
                        } else {
                            $existing = planning_TaskOrder::existingByTemplate($defaultTasks, static::getJobOrderTasks($jobRec->containerId));
                            $remainingSystemTasks = array_diff_key($defaultTasks, $existing);
                            if (!countR($remainingSystemTasks) || $defaultTaskCount == 1) {
                                $requiredRoles = 'no_one';
                            }
                        }
                    } elseif($rec->type == 'cloneAll'){
                        if (empty($rec->jobsToCloneTasksFrom)) {
                            $requiredRoles = 'no_one';
                        } else {
                            // Дали може да се клонират неклонираните от предишно задание
                            $oldTasks = planning_Tasks::getTasksByJob($rec->jobsToCloneTasksFrom, array('draft', 'waiting', 'active', 'wakeup', 'stopped', 'closed', 'pending'), false, true);
                            if(!countR($oldTasks)){
                                $requiredRoles = 'no_one';
                            } else {
                                $tQuery = planning_Tasks::getQuery();
                                $tQuery->where("#originId = {$jobRec->containerId} AND #state != 'rejected'");
                                $tQuery->in('clonedFromId', array_keys($oldTasks));
                                $tQuery->show('clonedFromId');
                                $exClonedIds = arr::extractValuesFromArray($tQuery->fetchAll(), 'clonedFromId');
                                $remainingTasksToClone = array_diff_key($oldTasks, $exClonedIds);
                                if (!countR($remainingTasksToClone) || countR($oldTasks) == 1) {
                                    $requiredRoles = 'no_one';
                                }
                            }
                        }
                    }
                }
            }
        }

        if($action == 'editprevioustask'){
            $requiredRoles = $mvc->getRequiredRoles('edit', $rec, $userId);
            if(isset($rec)){
                if(empty($rec->originId) || planning_Tasks::count("#originId = {$rec->originId} AND #state != 'rejected'") <= 1){
                    $requiredRoles = 'no_one';
                }
            }
        }

        if ($action == 'activate' && isset($rec)) {
            $state = $rec->state ?? (!empty($rec->id) ? $mvc->fetchField($rec->id, 'state') : null);
            if ($state != 'pending') {
                $requiredRoles = 'no_one';
            }
        }

        if ($action == 'recalcindtime' && isset($rec)) {
            $state = $rec->state ?? (!empty($rec->id) ? $mvc->fetchField($rec->id, 'state') : null);
            if (empty($rec->id) || !planning_ProductionTaskDetails::count("#taskId = {$rec->id}") || $state == 'rejected') {
                $requiredRoles = 'no_one';
            }
        }

        if (($action == 'stop' || $action == 'wakeup' || $action == 'activateagain' || $action == 'activate') && isset($rec)) {
            if (!haveRole('ceo,task', $userId)) {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * След успешен запис
     */
    protected static function on_AfterCreate($mvc, &$rec)
    {
        $originId = $rec->originId ?? null;
        $isClone = ($rec->_isClone ?? false) === true;
        $originRec = $rec->_orderJob ?? null;
        $defaultTasks = $rec->_orderTemplates ?? array();
        $defaultTask = $defaultTasks[$rec->systemId ?? ''] ?? null;
        if ($originRec && isset($originId) && ($rec->state ?? null) !== 'rejected') {
            $mvc->positionTask($rec, $defaultTasks);
        }

        if (!empty($rec->assetId) && in_array($rec->state ?? null, array('active', 'pending', 'wakeup', 'stopped'))) {
            $mvc->requestAssetOptimization($rec->assetId);
        }

        // Ако записа е създаден с клониране не се прави нищо
        if ($isClone) return;

        $saveProducts = array();
        if ($originRec) {
            // Ако е по източник
            if (isset($rec->systemId)) {
                if (isset($defaultTask)) {
                    // Намираме на коя дефолтна операция отговаря и се извличат продуктите от нея
                    foreach (array('production' => 'production', 'input' => 'input', 'waste' => 'waste') as $var => $type) {
                        if (is_array($defaultTask->products[$var] ?? null)) {
                            foreach ($defaultTask->products[$var] as $p) {
                                $p = (object)$p;
                                $nRec = new stdClass();
                                $nRec->taskId = $rec->id;
                                $nRec->packagingId = $p->packagingId;
                                $nRec->quantityInPack = $p->quantityInPack;
                                if (!empty($p->isPrevStep)) {
                                    $nRec->plannedQuantity = ($p->packQuantity / $originRec->quantity) * $rec->plannedQuantity;
                                } else {
                                    $nRec->plannedQuantity = $p->packQuantity * $rec->plannedQuantity;
                                }

                                $nRec->productId = $p->productId;
                                $nRec->type = $type;
                                $nRec->storeId = $rec->storeId;
                                $saveProducts[] = $nRec;
                            }
                        }
                    }
                }
            } else {
                $lastProductBomRec = cat_Products::getLastActiveBom($rec->productId);
                if(is_object($lastProductBomRec)){
                    $bQuery = cat_BomDetails::getQuery();
                    $bQuery->where("#bomId = {$lastProductBomRec->id} AND #parentId IS NULL");
                    while($bRec = $bQuery->fetch()){
                        $quantityP = cat_BomDetails::calcExpr($bRec->propQuantity, $bRec->params);
                        if ($quantityP == cat_BomDetails::CALC_ERROR) {
                            $quantityP = 0;
                        }

                        $nRec = new stdClass();
                        $nRec->taskId = $rec->id;
                        $nRec->packagingId = $bRec->packagingId;
                        $nRec->quantityInPack = $bRec->quantityInPack;
                        $nRec->plannedQuantity = $quantityP * $rec->plannedQuantity;
                        $nRec->productId = $bRec->productId;
                        $nRec->type = ($bRec->type == 'pop') ? 'waste' : (($bRec->type == 'subProduct' ? 'production': 'input'));

                        $saveProducts[] = $nRec;
                    }
                }
            }

            if ($rec->isFinal == 'yes') {
                $nRec = new stdClass();
                $nRec->taskId = $rec->id;
                $nRec->productId = $originRec->productId;
                $nRec->type = 'production';
                $saveProducts[] = $nRec;
            }
        }

        if(countR($saveProducts)){
            core_Users::forceSystemUser();
            foreach ($saveProducts as $pRec){
                planning_ProductionTaskProducts::save($pRec);
            }
            core_Users::cancelSystemUser();
        }
    }


    /**
     * Подготовка на формата за добавяне/редактиране
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $rec = $form->rec;
        $recId = $rec->id ?? null;

        $form->setField('state', 'input=hidden');
        $form->FNC('targetPreviewHash', 'varchar(40)', 'input=hidden,silent');
        $form->FNC('targetPreviewAccepted', 'enum(no=Не,yes=Да)', 'input=hidden,silent,value=no');
        $form->FNC('targetResolution', 'enum(keep=Без промяна на чужди начала,move=Промени конфликтните начала,nearest=Близко свободно начало)', 'input=hidden,silent,value=keep');
        $form->FNC('targetPackagePolicy', 'enum(keep=Запази пакетите,detach=Извади операцията от пакета,split=Раздели конфликтните пакети,release=Извади операцията и раздели конфликтните пакети)', 'caption=Целеви времена->Пакети при конфликт,input=hidden,silent,value=keep');
        $form->input('targetPreviewHash,targetPreviewAccepted,targetPackagePolicy,targetResolution', 'silent');
        if (($data->action ?? null) != 'clone' && in_array($rec->state ?? null, array('active', 'wakeup', 'closed'))) {
            $form->setReadOnly('timeDuration');
            $form->setReadOnly('timeStart');
        }
        $fixedAssetOptions = array();

        if (isset($rec->systemId)) {
            $form->setField('prototypeId', 'input=none');
        }
        if (!$recId) {
            if ($folderId = Request::get('folderId', 'key(mvc=doc_Folders)')) {
                unset($rec->threadId);
                $rec->folderId = $folderId;
            }
        } else {
            if (($data->action ?? null) != 'clone' && in_array($rec->state ?? null, array('active', 'wakeup', 'stopped'))) {
                $form->setField('wasteProductId', 'input=none');
                $form->setField('wasteStart', 'input=none');
                $form->setField('wastePercent', 'input=none');
                $form->rec->_editActive = true;
            }
        }
        $form->setFieldTypeParams('productId', array('centerFolderId' => $rec->folderId));
        $centerRec = planning_Centers::fetch("#folderId = {$rec->folderId}");
        if (!empty($centerRec->deviationNettoNotice)) {
            $form->setField("deviationNettoNotice", "placeholder=" . $mvc->getFieldType('deviationNettoNotice')->toVerbal($centerRec->deviationNettoNotice));
        }
        if (!empty($centerRec->deviationNettoCritical)) {
            $form->setField("deviationNettoCritical", "placeholder=" . $mvc->getFieldType('deviationNettoCritical')->toVerbal($centerRec->deviationNettoCritical));
        }
        $placeholderNetWarning = !empty($centerRec->deviationNettoWarning) ? $centerRec->deviationNettoWarning : planning_Setup::get('TASK_NET_WEIGHT_WARNING');
        $form->setField("deviationNettoWarning", "placeholder=" . $mvc->getFieldType('deviationNettoWarning')->toVerbal($placeholderNetWarning));

        // За произвеждане може да се избере само артикула от заданието
        $origin = doc_Containers::getDocument($rec->originId);
        $originRec = $origin->fetch();

        // Задаване на дефолти от шаблонни ПО
        $tasks = cat_Products::getDefaultProductionTasks($originRec, $originRec->quantity);
        if (isset($rec->systemId, $tasks[$rec->systemId]) && !$recId) {
            $taskData = (array)$tasks[$rec->systemId];
            unset($taskData['products']);
            foreach ($taskData as $fieldName => $defaultValue) {
                $form->setDefault($fieldName, $defaultValue);
            }
            if (!empty($taskData['fixedAssets'])) {
                $fixedAssetOptions = keylist::toArray($taskData['fixedAssets']);
            }

            if (isset($taskData['productId'])) {
                $stepRec = planning_Steps::getRec('cat_Products', $taskData['productId']);
                $isFinal = $stepRec ? $stepRec->isFinal : null;

                $form->setReadOnly('productId');
                $form->setDefault('isFinal', $isFinal);
            }
        }

        $mandatoryClassOptions = planning_Steps::getMandatoryClassOptions();
        $form->setSuggestions("mandatoryDocuments", array('' => '') + $mandatoryClassOptions);

        if (isset($rec->productId)) {

            $wasteSysId = cat_Groups::getKeylistBySysIds('waste');
            $form->setFieldTypeParams("wasteProductId", array('hasProperties' => 'canStore,canConvert', 'groups' => $wasteSysId));
            $form->setField('labelType', 'input');
            $form->setField('measureId', 'input');

            $eQuery = static::getQuery();
            $eQuery->where("#productId = {$rec->productId}");
            if ($recId) {
                $eQuery->where("#id != {$recId}");
            }
            $eQuery->show('indPackagingId,indTimeAllocation');
            $eQuery->orderBy('id', 'DESC');
            $lastTask4Step = $eQuery->fetch();
            if ($lastTask4Step) {
                foreach (array('indPackagingId', 'indTimeAllocation') as $exFld) {
                    if (!empty($lastTask4Step->{$exFld})) {
                        $form->setDefault($exFld, $lastTask4Step->{$exFld});
                    }
                }
            }

            if (core_Packs::isInstalled('batch')) {
                if (batch_Defs::getBatchDef($originRec->productId)) {
                    $form->setField('followBatchesForFinalProduct', 'input');
                }
            }

            // Ако не е системна, взима се дефолта от драйвера
            $productionData = array();
            if ($Driver = cat_Products::getDriver($rec->productId)) {
                $productionData = $Driver->getProductionData($rec->productId);
            }

            if (!isset($rec->systemId) && !$recId) {
                $defFields = arr::make("employees=employees,labelType=labelType,labelTemplate=labelTemplate,isFinal=isFinal,wasteProductId=wasteProductId,wastePercent=wastePercent,wasteStart=wasteStart,storeId=storeIn,indTime=norm,showadditionalUom=calcWeightMode,mandatoryDocuments=mandatoryDocuments,offsetAfter=offsetAfter");
                foreach ($defFields as $fld => $val) {
                    if (array_key_exists($val, $productionData)) {
                        $form->setDefault($fld, $productionData[$val]);
                    }
                }
            }

            // Ако артикула от етапа е генеричен предлагат се за избор неговите еквивалентни
            if (isset($productionData['wasteProductId'])) {
                $wasteOptions = planning_GenericMapper::getEquivalentProducts($productionData['wasteProductId'], null, true, true);
                if (countR($wasteOptions)) {
                    $form->setFieldType('wasteProductId', 'int');
                    $form->setOptions('wasteProductId', $wasteOptions);
                }
            }

            if (isset($productionData['description'])) {
                $form->setDefault('description', $productionData['description']);
            }
            if (isset($productionData['fixedAssets'])) {
                $fixedAssetOptions = $productionData['fixedAssets'];
            }

            $employeeOptions = planning_Hr::getByFolderId($rec->folderId, $rec->employees ?? null);
            if (countR($employeeOptions)) {
                $form->setSuggestions('employees', array('' => '') + $employeeOptions);
            } else {
                $form->setField('employees', 'input=none');
            }

            $productId4Form = (($rec->isFinal ?? null) == 'yes') ? $originRec->productId : $rec->productId;
            $productRec = cat_Products::fetch($productId4Form, 'canConvert,canStore,measureId');
            $similarMeasures = cat_UoM::getSameTypeMeasures($productRec->measureId);
            if (($rec->isFinal ?? null) == 'yes') {
                $form->info = "<div class='richtext-info-no-image'>" . tr('Финална операция към|* ') . $origin->getHyperlink(true) . "</div>";
                $measureOptions = array();
                $jobPackagingType = cat_UoM::fetchField($originRec->packagingId, 'type');

                // Ако заданието е в мярка тя е по-дефолт първата избрана
                if ($jobPackagingType == 'uom') {
                    $measureOptions[$originRec->packagingId] = cat_UoM::getTitleById($originRec->packagingId, false);
                } else {
                    // Ако е за опаковка, то дефолт е основната мярка
                    $measureOptions[$productRec->measureId] = cat_UoM::getTitleById($productRec->measureId, false);
                }

                // Ако има втора мярка
                if ($originRec->allowSecondMeasure == 'yes') {
                    // добавя се и тя
                    $measureOptions[$originRec->secondMeasureId] = cat_UoM::getTitleById($originRec->secondMeasureId, false);
                }

                // Ако някоя от произовдните на основната му мярка е налична в опциите - добавят се и останалите
                if (countR(array_intersect_key($measureOptions, $similarMeasures)) || $originRec->allowSecondMeasure == 'yes') {
                    // както и производните на основната му мярка, които са опаковки
                    $packMeasures = cat_Products::getPacks($productRec->id, null, true);
                    $leftMeasures = array_intersect_key($similarMeasures, $packMeasures);
                    $leftMeasures = array_keys($leftMeasures);
                    foreach ($leftMeasures as $lMeasureId) {
                        if (!array_key_exists($lMeasureId, $measureOptions)) {
                            $measureOptions[$lMeasureId] = cat_UoM::getTitleById($lMeasureId, false);
                        }
                    }
                }
            } else {
                $measureOptions = cat_Products::getPacks($rec->productId, $rec->measureId ?? null, true);
            }

            $measuresCount = countR($measureOptions);
            $form->setOptions('measureId', $measureOptions);
            $form->setDefault('measureId', key($measureOptions));
            if ($measuresCount == 1) {
                $form->setField('measureId', 'input=hidden');
            }

            $form->setFieldTypeParams("indTime", array('measureId' => $rec->measureId));
            if (($rec->isFinal ?? null) == 'yes') {
                $packType = cat_UoM::fetchField($originRec->packagingId, 'type');
                $defaultPlannedQuantity = $originRec->quantity;
                if ($rec->measureId != $originRec->packagingId) {
                    if ($originRec->allowSecondMeasure == 'yes') {
                        if ($packType == 'uom') {
                            if (!array_key_exists($originRec->packagingId, $similarMeasures)) {
                                if ($pQuantity = cat_products_Packagings::getPack($productRec->id, $originRec->packagingId, 'quantity')) {
                                    $defaultPlannedQuantity *= $pQuantity;
                                }
                            }

                            if (array_key_exists($rec->measureId, $similarMeasures)) {
                                $defaultPlannedQuantity = cat_UoM::convertValue($defaultPlannedQuantity, $productRec->measureId, $rec->measureId);
                            } else {
                                if ($pQuantity = cat_products_Packagings::getPack($productRec->id, $rec->measureId, 'quantity')) {
                                    $defaultPlannedQuantity /= $pQuantity;
                                }
                            }
                        } else {
                            if (!array_key_exists($rec->measureId, $similarMeasures)) {
                                if ($pQuantity = cat_products_Packagings::getPack($productRec->id, $originRec->secondMeasureId, 'quantity')) {
                                    $defaultPlannedQuantity /= $pQuantity;
                                }
                            } else {
                                $defaultPlannedQuantity = cat_UoM::convertValue($defaultPlannedQuantity, $productRec->measureId, $rec->measureId);
                            }
                        }
                    } else {
                        $defaultPlannedQuantity = cat_UoM::convertValue($defaultPlannedQuantity, $productRec->measureId, $rec->measureId);
                    }
                } else {
                    $defaultPlannedQuantity /= $originRec->quantityInPack;
                }

                $round = cat_UoM::fetchField($rec->measureId, 'round');
                $form->setDefault('plannedQuantity', round($defaultPlannedQuantity, $round));
            }

            if (countR($fixedAssetOptions)) {
                $cloneArr = $fixedAssetOptions;
                $fixedAssetOptions = array();
                array_walk($cloneArr, function ($a) use (&$fixedAssetOptions) {
                    $fixedAssetOptions[$a] = planning_AssetResources::getTitleById($a, false);
                });
            }

            cat_products_Params::addProductParamsToForm($mvc, $recId, $originRec->productId, $rec->productId, $form);

            // Ако дефолтите са от шаблонна операция, то нейните параметри са с приоритет
            if (isset($rec->systemId, $tasks[$rec->systemId])) {
                $taskData = (array)$tasks[$rec->systemId];
                if (countR($taskData['params'] ?? array())) {
                    foreach ($taskData['params'] as $pId => $pVal) {
                        $form->rec->{"paramcat{$pId}"} = $pVal;
                    }
                }
            }

            if ($productRec->canStore == 'yes') {
                $packs = planning_Tasks::getAllowedLabelPackagingOptions($rec->measureId, $productId4Form, $rec->labelPackagingId ?? null);
                $form->setOptions('labelPackagingId', array('' => '') + $packs);
                $indPacks = array($rec->measureId => cat_UoM::getTitleById($rec->measureId, false)) + cat_products_Packagings::getOnlyPacks($productId4Form);

                $form->setOptions('indPackagingId', $indPacks);
                if (isset($productionData['normPackagingId']) && array_key_exists($productionData['normPackagingId'], $packs)) {
                    $form->setDefault('indPackagingId', $productionData['normPackagingId']);
                }

                if (($rec->isFinal ?? null) != 'yes') {
                    if (isset($productionData['labelPackagingId']) && array_key_exists($productionData['labelPackagingId'], $packs)) {
                        $form->setDefault('labelPackagingId', $productionData['labelPackagingId']);
                    }
                }

                $form->setField('storeId', 'input');
                $form->setField('labelPackagingId', 'input');
                $form->setField('indPackagingId', 'input');
            } else {
                $form->setField('showadditionalUom', 'input=none');
                $form->setDefault('indPackagingId', $rec->measureId);
            }

            $jobQuantityVerbal = core_Type::getByName('double(smartRound)')->toVerbal($originRec->quantity / $originRec->quantityInPack);
            $jobMeasureVerbal = cat_UoM::getSmartName($originRec->packagingId, $originRec->quantity);
            $unit = "|за количество от заданието|* <b>{$jobQuantityVerbal} {$jobMeasureVerbal}</b>";
            if ($measuresCount == 1) {
                $measureShort = cat_UoM::getShortName($rec->measureId);
                $unit = "{$measureShort} {$unit}";
            }
            $form->setField('plannedQuantity', "unit={$unit}");

            if (isset($rec->labelPackagingId)) {
                $form->setField('labelQuantityInPack', 'input');
                $form->setField('labelTemplate', 'input');

                if (($rec->isFinal ?? null) != 'yes' && $rec->labelPackagingId == ($productionData['labelPackagingId'] ?? null)) {
                    if (!$recId) {
                        $stepMeasureId = cat_Products::fetchField($rec->productId, 'measureId');
                        $stepSimilarMeasures = cat_UoM::getSameTypeMeasures($stepMeasureId);
                        if (isset($productionData['labelQuantityInPack']) && array_key_exists($productRec->measureId, $stepSimilarMeasures)) {
                            $productionData['labelQuantityInPack'] = cat_UoM::convertValue($productionData['labelQuantityInPack'], $stepMeasureId, $productRec->measureId);
                        }
                        if (isset($productionData['labelQuantityInPack'])) {
                            $form->setDefault('labelQuantityInPack', $productionData['labelQuantityInPack']);
                        }
                    }
                }

                $quantityInPackDefault = static::getDefaultQuantityInLabelPackagingId($productId4Form, $rec->measureId, $rec->labelPackagingId, $recId);
                $form->setField('labelQuantityInPack', "placeholder={$quantityInPackDefault}");

                $templateOptions = static::getAllAvailableLabelTemplates($rec->labelTemplate ?? null);
                $form->setOptions('labelTemplate', $templateOptions);
                $form->setDefault('labelTemplate', key($templateOptions));
            } else {
                $form->setField('labelTemplate', 'input=hidden');
            }

            if (!$recId) {
                $form->setDefault('indPackagingId', $rec->measureId);
            }

            if ($rec->productId == $originRec->productId) {
                $toProduce = ($originRec->quantity - $originRec->quantityProduced);
                if ($toProduce > 0) {
                    $packRec = cat_products_Packagings::getPack($rec->productId, $rec->measureId);
                    $quantityInPack = is_object($packRec) ? $packRec->quantity : 1;
                    $round = cat_UoM::fetchField($rec->measureId, 'round');
                    $form->setDefault('plannedQuantity', round($toProduce / $quantityInPack, $round));
                }
            }

            if (isset($rec->indPackagingId)) {
                $form->setFieldTypeParams('indTime', array('measureId' => $rec->indPackagingId));
            }

            if (isset($rec->wasteProductId)) {
                $wasteProductMeasureId = cat_Products::fetchField($rec->wasteProductId, 'measureId');
                $form->setField("wasteStart", "unit=" . cat_UoM::getShortName($wasteProductMeasureId));
            }
        } else {
            $form->setField('employees', 'input=hidden');
        }

        // Добавяне на наличните за избор оборудвания
        $fixedAssetOptions = countR($fixedAssetOptions) ? $fixedAssetOptions : planning_AssetResources::getByFolderId($rec->folderId, $rec->assetId ?? null, 'planning_Tasks', true);
        $countAssets = countR($fixedAssetOptions);

        if ($countAssets) {
            $form->setField('assetId', 'input');
            if ($countAssets == 1 && !$recId) {
                $form->setDefault('assetId', key($fixedAssetOptions));
            } else {
                $fixedAssetOptions = array('' => '') + $fixedAssetOptions;
            }

            $form->setOptions('assetId', $fixedAssetOptions);
        } else {
            $form->setField('assetId', 'input=none');
        }

        // Ако има избрано оборудване се добавя след края на коя операция да започне тази
        $form->input('assetId', 'silent');
        if (isset($rec->assetId)) {
            $assetSimultaneity = planning_AssetResources::fetchField($rec->assetId, 'simultaneity');
            $form->setField('simultaneity', "input,placeholder={$assetSimultaneity}");
        } else {
            $form->setField('simultaneity', 'input=none');
        }

        if (isset($rec->id)) {
            $form->setReadOnly('productId');
            if (($data->action ?? null) != 'clone') {
                if (planning_ProductionTaskDetails::fetchField("#taskId = {$rec->id}")) {
                    $form->setReadOnly('labelPackagingId');
                    if ($form->getFieldParam('labelQuantityInPack', 'input') != 'hidden') {
                        $form->setReadOnly('labelQuantityInPack');
                    }
                    $form->setReadOnly('measureId');
                }

                if (planning_ProductionTaskDetails::fetchField("#taskId = {$rec->id} AND #state != 'rejected'")) {
                    $form->setReadOnly('showadditionalUom');
                }
            }
        }
    }


    /**
     * Връща алтернативно заглавие за операцията
     *
     * @param int|stdClass $taskId
     * @param bool $isShort
     * @return string
     */
    public function getAlternativeTitle($taskId, $isShort = false)
    {
        $taskRec = static::fetchRec($taskId);
        $job = doc_Containers::getDocument($taskRec->originId);
        $jobTitle = cat_Products::fetchField($job->fetchField('productId'), 'name');

        if($isShort){
            $oprTitle = "Opr{$taskRec->id}/";
            $jobTitle = str::limitLen($jobTitle, 36);
        } else {
            $productTitle = str::limitLen(cat_Products::fetchField($taskRec->productId, 'name'), 36);
            $oprTitle = "Opr{$taskRec->id}-{$productTitle} / ";
        }

        $jobTitle = "Job{$job->that}-{$jobTitle}";
        $title = "{$oprTitle}{$jobTitle}";

        return $title;
    }


    /**
     * Връща допустимите за етикетиране мерки/опаковки
     *
     * @param int $selectedMeasureId - мярка на артикул
     * @param int $productId - ид на артикул
     * @param int|null $exId - ид на вече избрана мярка
     * @return array $packs          - допустимите за избор опаковки + мярка "брой"(ако се поддържа)
     */
    public static function getAllowedLabelPackagingOptions($selectedMeasureId, $productId = null, $exId = null)
    {
        $packs = array();
        if ($selectedMeasureId == cat_UoM::fetchBySysId('pcs')->id) {
            $packs[$selectedMeasureId] = cat_UoM::getTitleById($selectedMeasureId, false);
        }

        if (isset($productId)) {
            $packs += cat_products_Packagings::getOnlyPacks($productId);
        } else {
            $packs += cat_UoM::getPackagingOptions();
        }
        if (isset($exId) && !array_key_exists($exId, $packs)) {
            $packs[$exId] = cat_UoM::getTitleById($exId, false);
        }

        if (countR($packs)) {
            $packs = array('' => '') + $packs;
        }

        return $packs;
    }


    /**
     * Изчисляване следващата или предишната операция от тази
     *
     * @param stdClass $rec
     * @param boolean $withProgress
     * @param boolean $next
     * @return null|int
     */
    private function getPrevOrNextTask($rec, $withProgress = false, $next = true)
    {
        if (empty($rec->assetId)) return null;

        $query = planning_Tasks::getQuery();
        $query->where("#assetId = {$rec->assetId} AND #orderByAssetId IS NOT NULL");
        $dir = ($next) ? "DESC" : "ASC";
        $query->orderBy('orderByAssetId', $dir);
        $query->show('id');
        $query->limit(1);

        if ($withProgress) {
            $query->where("#progress != 0");
        }

        if (isset($rec->id) && isset($rec->orderByAssetId)) {
            $sign = ($next) ? "<" : ">";
            $query->where("#orderByAssetId {$sign} {$rec->orderByAssetId}");
        }
        $rec = $query->fetch();

        return $rec ? $rec->id : null;
    }


    /**
     * Показване на остатъчната наличност на невложеното но произведено по операцията
     *
     * @param stdClass $rec
     * @return double|null
     */
    private function getLeftOverQuantityInStock($rec)
    {
        $rec = $this->fetchRec($rec);
        $notConvertedQuantity = null;
        $productRec = cat_Products::fetch($rec->productId, 'canStore');
        if($productRec->canStore == 'yes'){
            if(core_Packs::isInstalled('batch')){
                if($BatchDef = batch_Defs::getBatchDef($rec->productId)){
                    $autoTaskBatchValue = $BatchDef->getAutoValue('planning_Tasks', $rec->id, null, null);

                    if(!empty($autoTaskBatchValue)){
                        $batches = batch_Items::getBatchQuantitiesInStore($rec->productId, null, null, null, array(), false, $autoTaskBatchValue);
                        if(array_key_exists($autoTaskBatchValue, $batches)){
                            $notConvertedQuantity = $batches[$autoTaskBatchValue];
                        }
                    }
                }
            } else {
                $notConvertedQuantity = store_Products::getQuantities($rec->productId)->free;
            }
        }

        return $notConvertedQuantity;
    }


    /**
     * Подготвя задачите към заданията
     */
    public function prepareTasks_($data)
    {
        if (($data->masterMvc ?? null) instanceof planning_Jobs && $data->masterData->rec->type == 'disassembly') {
            $data->hide = true;

            return;
        }

        if (($data->masterMvc ?? null) instanceof planning_AssetResources) {
            if(empty($data->masterData->rec->simultaneity)) {
                $data->hide = true;
                return;
            }
            $data->TabCaption = 'Операции';
        }

        // Плъгин може да подаде свой пейджър (напр. при четене на документа от Аида)
        if (!isset($data->pager)) {
            $data->pager = cls::get('core_Pager', array('itemsPerPage' => 10));
        }
        $data->pager->setPageVar($data->masterMvc->className, $data->masterId);
        $data->recs = $data->rows = array();

        // Всички създадени задачи към заданието
        $query = $this->getQuery();
        $query->XPR('orderByDate', 'datetime', "COALESCE(#expectedTimeStart, 9999999999999)");
        $query->where("#state != 'rejected'");

        if (($data->masterMvc ?? null) instanceof planning_AssetResources) {
            $query->orderBy('orderByDate', 'ASC');
            $query->where("#assetId = {$data->masterId}");
            $query->in("state", array('pending', 'active', 'wakeup', 'stopped'));
        } else {
            $query->orderBy('saoOrder', 'ASC');
            $query->where("#originId = {$data->masterData->rec->containerId}");
        }
        $data->pager->setLimit($query);

        $fields = $this->selectFields();
        $fields['-list'] = $fields['-detail'] = true;

        // Подготвяне на данните
        while ($rec = $query->fetch()) {
            $data->recs[$rec->id] = $rec;
            $row = planning_Tasks::recToVerbal($rec, $fields);
            if (!empty($rec->assetId)) {
                $row->assetId = planning_AssetResources::getShortName($rec->assetId, !Mode::isReadOnly());
            }

            $row->title = ht::createElement("span", array('id' => planning_Tasks::getHandle($rec->id)), $row->title);

            // Показване и колонка с % отпадък
            $taskWastePercent = null;
            planning_ProductionTaskProducts::getTotalWasteArr($rec->threadId, $taskWastePercent);
            if(isset($taskWastePercent)){
                $row->taskWastePercent = core_Type::getByName('percent(smartRound)')->toVerbal($taskWastePercent);
            }

            $row->totalQuantity .= " " . $row->measureId;
            $row->producedQuantity .= " " . $row->measureId;
            if(!empty($rec->notConvertedQuantity)){
                $row->notConvertedQuantity .= " " . $row->measureId;
            } else {
                unset($row->notConvertedQuantity);
            }

            // Показване на протоколите за производство
            $notes = array();
            $nQuery = planning_DirectProductionNote::getQuery();
            $nQuery->where("#originId = {$rec->containerId} AND #state != 'rejected'");
            $nQuery->show('id');
            while ($nRec = $nQuery->fetch()) {
                $notes[] = planning_DirectProductionNote::getLink($nRec->id, 0);
            }
            $countNotes = countR($notes);
            if ($countNotes) {
                // Отделно от заглавието: то се сглобява наново при рендиране на таблицата
                $row->productionNotes = "<div style='padding-bottom:2px;' class='taskInJobListRow pnotes{$rec->id}'>" . implode(' | ', $notes) . "</div>";
                if(!Mode::isReadOnly()){
                    $row->producedQuantity = "{$row->producedQuantity}&nbsp;<a id= 'btn{$rec->id}' href=\"javascript:toggleDisplayByClass('btn{$rec->id}','pnotes{$rec->id}')\"  style=\"background-image:url(" . sbf('img/16/toggle1.png', "'") . ');" class=" plus-icon more-btn" title="' . tr('Показване на протоколи за производство') . "\"></a>";
                }
            }

            // Линк към разходите, ако ПО е разходен обект
            if (acc_Items::isItemInList($this, $rec->id, 'costObjects')) {
                $costsCount = doc_ExpensesSummary::fetchField("#containerId = {$rec->containerId}", 'count');

                $costsCount = !empty($costsCount) ? $costsCount : 0;
                $linkArr = array();
                if (haveRole('ceo, acc, purchase, sales') && $this->haveRightFor('single', $rec->id)) {
                    $linkArr = array($this, 'single', $rec->id, 'Sid' => $rec->containerId);
                }
                $costsCount = core_Type::getByName('int')->toVerbal($costsCount);
                $row->costsCount = ht::createLinkRef($costsCount, $linkArr, false, 'arrowFront,title=Показване на разходите към документа');
            }

            // Показване на ПВ към операцията, групирани по тяхното състояние
            $notesByStates = array();
            $noteQuery = planning_ConsumptionNotes::getQuery();
            $noteQuery->where("#threadId = {$rec->threadId} AND #state != 'rejected'");
            $noteQuery->XPR('count', 'int', 'COUNT(#id)');
            $noteQuery->groupBy('state');
            $noteQuery->show('state,count');
            while($noteRec = $noteQuery->fetch()){
                $noteCountVerbal = core_Type::getByName('int')->toVerbal($noteRec->count);
                $notesByStates[] = " <div class='state-{$noteRec->state} consumptionNoteBubble'>{$noteCountVerbal}</div>";
            }
            if(countR($notesByStates)){
                $row->notes = " <small class='noteInJobTasks fright'><i>" . tr('ПВ') . ":" . implode($notesByStates) . "</i></small>";
            }

            $data->rows[$rec->id] = $row;
        }

        Mode::push('forListRows', true);
        $this->invoke('AfterPrepareListRows', array($data, $data));

        // Ако потребителя може да добавя операция от съответния тип, ще показваме бутон за добавяне
        if (($data->masterMvc ?? null) instanceof planning_Jobs) {
            if ($this->haveRightFor('add', (object)array('originId' => $data->masterData->rec->containerId))) {
                if (!Mode::isReadOnly()) {
                    $data->addUrlArray = array('planning_Jobs', 'selectTaskAction', 'originId' => $data->masterData->rec->containerId, 'ret_url' => true);
                }
            }
        }
    }


    /**
     * Рендира задачите на заданията
     */
    public function renderTasks($data)
    {
        if (($data->hide ?? false) === true) return null;

        $tpl = new ET('');

        if (($data->masterMvc ?? null) instanceof planning_AssetResources) {
            $data->TabCaption = 'Операции';
            $tpl = getTplFromFile('crm/tpl/ContragentDetail.shtml');
        }

        // Рендиране на таблицата с намерените задачи
        $data->listTableMvc = clone $this;
        $data->listTableMvc->FNC('costsCount', 'int');
        $data->listTableMvc->FNC('notConvertedQuantity', 'int');
        $data->listTableMvc->FNC('taskWastePercent', 'int', 'tdClass=small quiet');

        $table = cls::get('core_TableView', array('mvc' => $data->listTableMvc));
        $fields = arr::make('saoOrder=№,expectedTimeStart=Начало,title=Операция,progress=Прогрес,plannedQuantity=План.,totalQuantity=Произв.,producedQuantity=Заскл.,notConvertedQuantity=Невл.,costsCount=Разходи,taskWastePercent=Отп., assetId=Оборудв.,gaps=@gaps');
        $fields['taskWastePercent'] = "|*<small class='quiet'>|Отп.|*</small>";
        if (($data->masterMvc ?? null) instanceof planning_AssetResources) {
            unset($fields['assetId']);
            unset($fields['saoOrder']);
        }

        $data->listFields = core_TableView::filterEmptyColumns($data->rows, $fields, 'assetId,costsCount,taskWastePercent,notConvertedQuantity');
        $this->invoke('BeforeRenderListTable', array($tpl, &$data));
        if (($data->masterMvc ?? null) instanceof planning_Jobs) {
            $data->listFields['expectedTimeStart'] = "|*<span style='color:var(--ui-positive, #176b2c)'>|Начало|*</span>/<span style='color:var(--ui-secondary, #444)'>|Край|*</span>";
            foreach ((array)($data->recs ?? array()) as $id => $rec) {
                if (!isset($data->rows[$id])) continue;
                list($date, $color, $hint) = planning_TargetTimes::getJobTime($rec);
                $value = $date ? dt::mysql2verbal($date, 'd.m.y H:i') : '—';
                $value = ht::createElement('span', array('style' => "color:{$color}"), $value);
                $data->rows[$id]->expectedTimeStart = ht::createHint($value, $hint, 'noicon');
            }
        }
        foreach ($data->rows as $row){
            $row->title = $row->title->append($row->notes);
            $row->title->append($row->productionNotes ?? '');
        }
        $contentTpl = $table->get($data->rows, $data->listFields);
        if (isset($data->pager)) {
            $contentTpl->append($data->pager->getHtml());
        }

        // Имали бутони за добавяне
        if (isset($data->addUrlArray)) {
            $btn = ht::createLink('', $data->addUrlArray, false, "title=Създаване на производствена операция към задание,ef_icon=img/16/add.png");
            $contentTpl->append($btn, 'btnTasks');
        }

        if (($data->masterMvc ?? null) instanceof planning_AssetResources) {
            $tpl->append("Производствени операции (заявки, активни, събудени, спрени)", 'title');
            if(planning_Tasks::haveRightFor('list')){
                $filterLink = ht::createLink('', array('planning_Tasks', 'list', 'assetId' => $data->masterId, 'state' => 'activeAndPending'), false, 'ef_icon=img/16/funnel.png,title=Филтър по център на дейност и оборудване');
                $tpl->append($filterLink, 'title');
            }
            $tpl->append($contentTpl, 'content');
        } else {
            $tpl = $contentTpl;
        }
 
        // Връщаме шаблона
        return $tpl;
    }


    /**
     * Подготовка на филтър формата
     */
    protected static function on_AfterPrepareListFilter($mvc, $data)
    {
        $data->listFilter->FLD('folders', 'keylist(mvc=doc_Folders, select=title, allowEmpty)', 'caption=Центрове,placeholderType=all');
        $data->listFilter->setSuggestions('folders', array('' => '') + doc_Folders::getOptionsByCoverInterface('planning_ActivityCenterIntf', array(), true));
        $data->listFilter->input('folders');
        $orderByField = 'orderByDate';
        $listFilter = $data->listFilter ?? null;
        planning_Jobs::prepareListSourceFilter($listFilter, 'isFinalSelect');
        $data->listFilter->FNC('prevProgress', 'varchar(allowEmpty,maxRadio=0,minimumResultsForSearch=0)', 'caption=Предх. над,placeholderType=all,input,silent,after=folders,hint=Операции без предходна или с прогрес на непосредствено предходната в заданието равен или над посочения');
        $progressOptions = array('' => '') + arr::make('10 %,20 %,30 %,40 %,50 %,60 %,70 %,80 %,90 %,100 %', true);
        $progressInput = Request::get('prevProgress', 'varchar');
        if (strlen($progressInput ?? '')) {
            $progressOptions[$progressInput] = $progressInput;
        }
        $data->listFilter->setOptions('prevProgress', $progressOptions);
        $data->listFilter->setField('prevProgress', array('attr' => array('data-tags' => 'true', 'data-width' => '19em')));
        $listFilter->showFields .= ',folders,prevProgress,productId';
        $data->listFilter->setField('productId','placeholderType=all,before=isFinalSelect');
        $data->listFilter->input('productId,saleId,purchaseId,prevProgress');
        $data->query->isSlowQuery = true;

        // Добавят се за избор само използваните в ПО оборудвания
        $assetInTasks = planning_AssetResources::getUsedAssetsInTasks($data->listFilter->rec->folders ?? null);

        if (countR($assetInTasks)) {
            $data->listFilter->setField('assetId', 'caption=Оборудване,placeholderType=all,silent,autoFilter');
            $data->listFilter->setOptions('assetId', array('' => '') + $assetInTasks);
            $data->listFilter->showFields .= ',assetId';
            $data->listFilter->input('assetId', 'silent');
            $data->listFilter->input('assetId');
        }

        $filter = $data->listFilter->rec;
        if (!Mode::is('isReorder') && (!empty($filter->assetId) || !empty($filter->folders))) {
            $scope = array(
                'taskAssetId' => $filter->assetId ?? null,
                'taskFolders' => $filter->folders ?? null,
                'taskRejected' => (bool) Request::get('Rejected', 'int'),
            );
            $stepField = $data->listFilter->getField('productId');
            $stepField->type = clone $stepField->type;
            $data->listFilter->setFieldTypeParams('productId', $scope + array(
                'selectSourceArr' => 'planning_Tasks::getListStepOptions',
            ));

            // При смяна на машина или център старият етап може вече да не е приложим.
            if (!empty($filter->productId)) {
                $stepQuery = self::getListStepQuery($scope);
                $stepQuery->where("#productId = {$filter->productId}");
                $stepQuery->show('id')->limit(1);
                if (!$stepQuery->fetch()) {
                    unset($filter->productId);
                }
            }
        }

        $mvc->listItemsPerPage = 20;
        if ($filter = $data->listFilter->rec) {
            if (isset($filter->assetId)) {
                $mvc->listItemsPerPage = 2000;
                $data->query->where("#assetId = {$filter->assetId}");
                $data->query->XPR('orderByAssetIdCalc', 'double', "COALESCE(#orderByAssetId, 1000+#id)");
                $orderByField = 'orderByAssetIdCalc';

                $cUrl = getCurrentUrl();
                if (!Mode::get('isReorder') &&
                    $mvc->haveRightFor('savereordertasks', (object) array('assetId' => $filter->assetId))) {
                    $cUrl['assetId'] = $filter->assetId;
                    $cUrl['isFinalSelect'] = 'all';
                    $cUrl['state'] = 'manualOrder';
                    $cUrl['selectPeriod'] = 'gr0';
                    unset($cUrl['folders']);
                    unset($cUrl['search']);
                    $cUrl['reorder'] = true;
                    $cUrl['ret_url'] = true;
                    $data->listFilter->toolbar->addBtn("Подреждане", $cUrl, 'title=Преподреждане на операциите,ef_icon=img/16/arrow_switch2.png');
                }
            }
            if (isset($filter->folders)) {
                $data->query->in("folderId", $filter->folders);
            }
            if(isset($filter->productId)){
                $data->query->where("#productId = {$filter->productId}");
            }
        }

        $orderByDir = 'ASC';
        $stateOptions = arr::make('activeAndPending=Активни+Събудени+Заявки+Спрени,draft=Чернова,draftAndPending=Чернова+Заявка,draftAndPendingAndActive=Чернова+Заявка+Активни,active=Активен,closed=Приключен, stopped=Спрян, wakeup=Събуден,waiting=Чакащо,pending=Заявка,all=Всички,manualOrder=Ръчно подредени,planningError=Проблемно планиране,haveGaps=С бездействие/престой', true);
        if (!Request::get('Rejected', 'int')) {
            if(!Mode::is('isReorder')){
                unset($stateOptions['manualOrder']);
            }
            $data->listFilter->FNC('isFinalSelect', 'enum(all=Всички,yes=Финални,no=Междинни)', 'caption=Вид,input');
            $data->listFilter->setOptions('state', $stateOptions);
            $data->listFilter->showFields .= ',state,isFinalSelect';
            $data->listFilter->input('state,isFinalSelect');
            $data->listFilter->setDefault('state', 'activeAndPending');
            $data->listFilter->setDefault('isFinalSelect', 'all');
            $orderByDateCoalesce = 'COALESCE(#expectedTimeStart, 9999999999999)';

            if ($filter = $data->listFilter->rec) {
                if($filter->isFinalSelect != 'all'){
                    $data->query->where("#isFinal = '{$filter->isFinalSelect}'");
                }

                if (in_array($filter->state, array('activeAndPending', 'manualOrder'))) {
                    $data->query->where("#state IN ('active', 'pending', 'wakeup', 'stopped', 'rejected')");
                } elseif (($filter->state ?? null) == 'draftAndPending') {
                    $listQuery = $data->query ?? null;
                    $listQuery->in('state', array('draft', 'pending'));
                } elseif (($filter->state ?? null) == 'draftAndPendingAndActive') {
                    $listQuery = $data->query ?? null;
                    $listQuery->in('state', array('draft', 'pending', 'active'));
                } elseif($filter->state == 'haveGaps'){
                    $data->query->where("#gapData != '' AND #state IN ('active', 'pending', 'wakeup', 'stopped', 'rejected')");
                } elseif($filter->state == 'planningError') {
                    $data->query->where("#planningError != 'no' AND #state IN ('active', 'pending', 'wakeup', 'stopped', 'rejected')");
                } elseif ($filter->state != 'all') {
                    $data->query->where("#state = '{$filter->state}' OR #state = 'rejected'");
                    if ($filter->state == 'closed') {
                        $orderByField = 'orderByDate';
                        $orderByDir = 'DESC';
                        $orderByDateCoalesce = 'COALESCE(#timeClosed, 0)';
                    }
                }

                if (isset($filter->filterDateField) && $filter->filterDateField == 'dueDate') {
                    if (!isset($filter->assetId)) {
                        $orderByDir = 'ASC';
                        $orderByDateCoalesce = '#dueDate';
                    }
                    arr::placeInAssocArray($data->listFields, array('dueDate' => 'Падеж'), null, 'expectedTimeStart');
                }
            }
        } else {
            $orderByDateCoalesce = 'COALESCE(#expectedTimeStart, 0)';
            $orderByDir = 'DESC';
        }

        $data->query->XPR('orderByDate', 'datetime', $orderByDateCoalesce);
        $data->query->orderBy($orderByField, $orderByDir);

        list(, $jobSourceId, $jobSourceField) = planning_Jobs::getSourceInfo($listFilter->rec);

        if (isset($jobSourceField)) {
            $jQuery = planning_Jobs::getQuery();
            $jQuery->where(array("#{$jobSourceField} = '[#1#]'", $jobSourceId));
            $jQuery->show('containerId');
            $jRecs = $jQuery->fetchAll();
            $containerIds = arr::extractValuesFromArray($jRecs,'containerId');

            if(!empty($containerIds)){
                $data->query->in("originId", $containerIds);
            }else{
                $data->query->where('1=2');
            }
        }

        if (strlen(trim($filter->prevProgress ?? '')) && !$data->listFilter->gotErrors() && !Mode::is('isReorder')) {
            // Select2 пази въведения текст; стандартният тип проверява и преобразува процента за заявката.
            $progressType = core_Type::getByName('percent(min=0)');
            $progress = $progressType->fromVerbal($filter->prevProgress);
            $progressType->isValid($progress);
            if (!empty($progressType->error)) {
                $data->listFilter->setError('prevProgress', $progressType->error);
            } else {
                self::filterByPreviousProgress($data->query, $progress);
            }
        }

        // Падежът е от заданието - JOIN-ът към него е нужен само при филтър или подредба по падеж
        if (($data->listFilter->rec->filterDateField ?? null) != 'dueDate') {
            unset($data->query->fields['dueDate']);
        }

        if (!Mode::is('isReorder') && empty($data->masterMvc)) {
            planning_ListFilter::save($mvc, $data);
            $mvc->refreshRowsListFilterValues = planning_ListFilter::getValues($mvc, $listFilter->rec);
        }

        if(Mode::get('isReorder')){
            $data->listFilter->hide = true;
            $mvc->cacheAssetDataOnShutdown[$filter->assetId] = $filter->assetId;
        }
    }


    /**
     * Пропуска операциите без предходна или с достатъчен прогрес на непосредствено предходната
     */
    private static function filterByPreviousProgress($query, $progress)
    {
        $table = $query->mvc->dbTableName;
        $originColumn = str::phpToMysqlName('originId');
        $orderColumn = str::phpToMysqlName('saoOrder');
        $origin = $query->getMysqlField('originId');
        $order = $query->getMysqlField('saoOrder');
        // При липсваща предходна няма ограничение; връзката по задание не дублира редовете.
        $query->where(array("COALESCE((SELECT COALESCE(`prevTask`.`progress`, 0) FROM `{$table}` AS `prevTask`
            WHERE `prevTask`.`{$originColumn}` = {$origin} AND `prevTask`.`state` != 'rejected'
                AND COALESCE(`prevTask`.`{$orderColumn}`, 0) < {$order}
            ORDER BY COALESCE(`prevTask`.`{$orderColumn}`, 0) DESC, `prevTask`.`id` DESC
            LIMIT 1), [#1#]) >= [#1#]", (double) $progress));
    }


    /**
     * Операции, използвани в документи за избраните оборудване и центрове
     */
    private static function getListStepQuery($scope)
    {
        $query = static::getQuery();
        doc_Threads::restrictAccess($query, null, $query->mvc->haveRightFor('viewpsingle'));
        if (!empty($scope['taskAssetId'])) {
            $query->where(array("#assetId = '[#1#]'", $scope['taskAssetId']));
        }
        $query->in('folderId', $scope['taskFolders'] ?? null);
        $query->where(!empty($scope['taskRejected']) ? "#state = 'rejected'" : "#state != 'rejected'");

        return $query;
    }


    /**
     * Опции и търсене за полето „Операция“ в списъка
     */
    public static function getListStepOptions($params, $limit = null, $q = '', $onlyIds = null, $includeHiddens = false)
    {
        // Текущият избор вече е проверен при подготовката на филтъра.
        if (!(is_int($onlyIds) || (is_string($onlyIds) && ctype_digit($onlyIds)))) {
            $query = self::getListStepQuery($params);
            $query->where('#productId IS NOT NULL')->show('productId')->groupBy('productId');
            $productIds = arr::extractValuesFromArray($query->fetchAll(), 'productId');
            $onlyIds = is_array($onlyIds) ? array_intersect($onlyIds, $productIds) : $productIds;
        }

        return planning_Steps::getSelectableSteps($params, $limit, $q, $onlyIds, $includeHiddens);
    }


    /**
     * Обновява зависимите опции при промяна на центровете
     */
    protected static function on_AfterRenderListFilter($mvc, &$tpl, $data)
    {
        if ($tpl && !Mode::is('isReorder')) {
            jquery_Jquery::run($tpl, <<<'JS'
$("select[name='folders[]'], input[type='checkbox'][name^='folders[']").on('change', function () {
    this.form.submit();
});
JS
            );
        }
    }


    /**
     * Добавя реално приложените филтри към адреса за периодично обновяване
     */
    protected static function on_AfterPrepareRefreshRowsUrl($mvc, &$res, $url)
    {
        if (Mode::is('isReorder') || !countR($mvc->refreshRowsListFilterValues)) {
            return;
        }

        $res = array_merge(is_array($res) ? $res : $url, $mvc->refreshRowsListFilterValues);
        $res['Cmd'] = array('default' => 1);
    }


    /**
     * Обобщение на целия филтриран списък преди странирането
     */
    public function prepareListSummary_(&$data)
    {
        // При AJAX обновяване се връща само таблицата - обобщението не се показва
        if (empty($data->query) || Mode::is('isReorder') || Mode::is('printing') || Request::get('ajax_mode')) {
            return;
        }

        core_Debug::startTimer('RENDER_SUMMARY');
        $query = clone $data->query;
        $query->orderBy = $query->show = array();
        $states = array(
            'active' => 'Активни',
            'wakeup' => 'Събудени',
            'pending' => 'Заявки',
            'waiting' => 'Чакащи',
            'stopped' => 'Спрени',
            'draft' => 'Чернови',
            'closed' => 'Приключени',
        );
        $filter = $data->listFilter->rec;
        if (Request::get('Rejected', 'int')) {
            $query->where("#state = 'rejected'");
            $states = array('rejected' => 'Оттеглено');
        } else {
            $query->where("#state != 'rejected' OR #state IS NULL");
            $state = $filter->state ?? 'activeAndPending';
            if ($state == 'activeAndPending') {
                unset($states['waiting'], $states['draft'], $states['closed']);
            } elseif (isset($states[$state])) {
                $states = array($state => $states[$state]);
            }
        }

        $sumPlannedQuantity = !empty($filter->productId);
        // Броим състоянията в един проход без групиране/сортиране по тях.
        $countFields = array();
        foreach ($states as $state => $caption) {
            $countFields[$state] = $countField = 'taskCount' . ucfirst($state);
            $query->XPR($countField, 'int', "COUNT(CASE WHEN #state = '{$state}' THEN 1 END)");
            $query->show($countField);
        }
        if ($sumPlannedQuantity) {
            $query->XPR('plannedTotal', 'double', 'SUM(#plannedQuantity)');
            $query->show('measureId,plannedTotal')->groupBy($query->getMysqlField('measureId'));
        }

        $counts = array_fill_keys(array_keys($states), 0);
        $quantities = array();
        while ($rec = $query->fetch(null, true)) {
            foreach ($countFields as $state => $countField) {
                $counts[$state] += $rec->{$countField};
            }
            if ($sumPlannedQuantity) {
                $quantities[$rec->measureId] = ($quantities[$rec->measureId] ?? 0) + ($rec->plannedTotal ?? 0);
            }
        }
        if ($sumPlannedQuantity && !$quantities) {
            $quantities[cat_Products::fetchField($filter->productId, 'measureId')] = 0;
        }
        core_Debug::stopTimer('RENDER_SUMMARY');

        $int = core_Type::getByName('int');
        $stateRows = $totalRows = array();
        $pieces = tr('бр') . '.';
        foreach ($states as $state => $caption) {
            $stateRows[] = array(tr($caption), $int->toVerbal($counts[$state]), $pieces);
        }
        if (countR($states) > 1) {
            $totalRows[] = array(tr('Общо'), $int->toVerbal(array_sum($counts)), $pieces, true);
        }
        $quantityType = $this->getFieldType('plannedQuantity');
        $first = true;
        foreach ($quantities as $measureId => $quantity) {
            $totalRows[] = array(tr('Общ Тираж (ПО)'), $quantityType->toVerbal($quantity), cat_UoM::getShortName($measureId), $first);
            $first = false;
        }
        $data->taskSummaryStates = $stateRows;
        $data->taskSummaryTotals = $totalRows;
    }


    /**
     * Показва статистиката вдясно от филтъра
     */
    public function renderListSummary_($data)
    {
        $tpl = new ET('');
        if (empty($data->taskSummaryStates)) {
            return $tpl;
        }

        $states = $data->taskSummaryStates;
        $twoColumns = countR($states) == 7;
        $rowCount = $twoColumns ? 4 : countR($states);
        $columnSpan = $twoColumns ? 4 : 2;
        $renderCells = static function ($row, $isTotal = false, $rightColumn = false) use ($twoColumns) {
            list($caption, $quantity, $measure) = $row;
            $value = "<b>{$quantity}</b> {$measure}";

            if ($twoColumns && $isTotal) {
                return "<td colspan='4' style='text-align:right'><span class='quiet' style='margin-inline-end:2px'>{$caption}:</span> {$value}</td>";
            }

            $captionStart = $rightColumn ? 8 : 0;
            $captionPadding = $twoColumns ? "padding-inline:{$captionStart}px 5px" : 'padding-inline-end:5px';
            $valuePadding = $twoColumns ? ';padding-inline:0' : '';

            return "<td class='quiet' style='text-align:right;{$captionPadding}'>{$caption}:</td>"
                . "<td style='text-align:right;white-space:nowrap{$valuePadding}'>{$value}</td>";
        };

        $tpl->append('<div class="summary-block" style="font-size:0.97em"><table>');
        for ($i = 0; $i < $rowCount; $i++) {
            $cells = $renderCells($states[$i]);
            if ($twoColumns) {
                $right = $states[$i + $rowCount] ?? null;
                $cells .= $right ? $renderCells($right, false, true) : '<td colspan="2"></td>';
            }
            $tpl->append("<tr>{$cells}</tr>");
        }
        foreach ($data->taskSummaryTotals as $row) {
            if ($row[3]) {
                $tpl->append("<tr><td colspan='{$columnSpan}' style='padding:0px 3px'><hr style='margin:0.15em 0'></td></tr>");
            }
            $tpl->append('<tr>' . $renderCells($row, true) . '</tr>');
        }
        $tpl->append('</table></div>');

        return $tpl;
    }


    /**
     * Преди изпълнението на контролерен екшън
     *
     * @param core_Manager $mvc
     * @param core_ET      $res
     * @param string       $action
     */
    protected static function on_BeforeAction(core_Manager $mvc, &$res, $action)
    {
        if (in_array(strtolower($action), array('list', 'default'))) {
            $reorderAssetId = Request::get('assetId', 'int');
            $isReorder = Request::get('reorder', 'int') && !empty($reorderAssetId);
            if ($isReorder) {
                $isReorder = $mvc->haveRightFor('savereordertasks', (object) array('assetId' => $reorderAssetId));
            }
            Mode::set('isReorder', $isReorder);

            if(Mode::is('isReorder')){
                Mode::set('wrapper', 'page_Empty');
                unset($mvc->_plugins['planning_Wrapper']);
            } elseif (planning_ListFilter::restore($mvc)) {
                // Полетата на Операции с input() изискват команда и при отваряне на листа след нов вход.
                $cmd = Request::get('Cmd', false);
                $fullPageRefresh = !Request::get('ajax_mode', 'int') && is_array($cmd) && isset($cmd['refresh']) &&
                    !array_diff_key($cmd, array('default' => true, 'refresh' => true));
                if ($cmd === null || $fullPageRefresh) {
                    Request::push(array('Cmd' => array('default' => 1)));
                }
            }
        }
    }


    /**
     * Връща масив от задачи към дадено задание
     *
     * @param mixed $jobs - ид или масив от задания
     * @param mixed $states - В кои състояния
     * @param boolean $verbal - вербални или записи
     * @param boolean $skipTasksWithClosedParams - да се пропуснат ли операциите с деактивирани параметри
     * @param null|bool $isFinal                 - дали да са само финалните или не
     * @param bool $skipWithClosedSteps          -
     * @return array $res      - масив с намерените задачи
     */
    public static function getTasksByJob($jobs, $states, $verbal = true, $skipTasksWithClosedParams = false, $isFinal = null, $skipWithClosedSteps = false)
    {
        $res = array();

        // Всички ПО към посочените задания
        $jobs = arr::make($jobs);
        $jQuery = planning_Jobs::getQuery();
        $jQuery->in('id', $jobs);
        $jQuery->show('containerId');
        $containers = arr::extractValuesFromArray($jQuery->fetchAll(), 'containerId');
        $query = static::getQuery();
        $query->in("originId", $containers);

        $states = arr::make($states, true);
        $query->in("state", $states);
        $query->EXT('productState', 'cat_Products', 'externalName=state,externalKey=productId');
        $query->orderBy("saoOrder", 'ASC');
        if(isset($isFinal)){
            $isFinalVal = $isFinal ? 'yes' : 'no';
            $query->where("#isFinal = '{$isFinalVal}'");
        }

        $taskClassId = planning_Tasks::getClassId();
        while ($rec = $query->fetch()) {
            if($skipWithClosedSteps){
                if($rec->productState != 'active') continue;
            }
            if($skipTasksWithClosedParams){

                // Ако е посочено че се търсят само ПО с незакрити параметри оставят се само те
                $pQuery = cat_products_Params::getQuery();
                $pQuery->EXT('state', 'cat_Params', 'externalName=state,externalKey=paramId');
                $pQuery->where("#classId = {$taskClassId} AND #productId = {$rec->id} AND #state = 'closed'");
                if($pQuery->count()) continue;
            }

            $res[$rec->id] = ($verbal) ? self::getLink($rec->id, false) : $rec;
        }

        return $res;
    }


    /**
     * Добавя ключови думи за пълнотекстово търсене
     */
    protected static function on_AfterGetSearchKeywords($mvc, &$res, $rec)
    {
        // Ако ПО е към задание по сделка - добавя се хендлъра на сделката в ключовите думи
        if($jobRec = planning_Jobs::fetch("#containerId = '{$rec->originId}'", 'saleId,purchaseId,productId')){
            if (!empty($jobRec->saleId)) {
                $res .= ' ' . plg_Search::normalizeText(sales_Sales::getHandle($jobRec->saleId));
            } elseif (!empty($jobRec->purchaseId)) {
                $res .= ' ' . plg_Search::normalizeText(purchase_Purchases::getHandle($jobRec->purchaseId));
            }

            // Добавяне на драйвера на артикула в ключовите думи
            $productDriverClass = cat_Products::getVerbal($jobRec->productId, 'innerClass');
            $res .= ' ' . plg_Search::normalizeText($productDriverClass);
            $res .= ' ' . plg_Search::normalizeText(planning_Jobs::getTitleById($jobRec->id));
        }

        // Добавяне на всички ключови думи от прогреса
        if(isset($rec->id)){
            $dQuery = planning_ProductionTaskDetails::getQuery();
            $dQuery->XPR('concat', 'varchar', 'GROUP_CONCAT(#searchKeywords)');
            $dQuery->where("#taskId = {$rec->id}");
            $dQuery->limit(1);
            if ($keywords = ($dQuery->fetch()->concat ?? null)) {
                $keywords = str_replace(' , ', ' ', $keywords);
                $res = ' ' . $res . ' ' . $keywords;
            }
        }
    }


    /**
     * Връща количеството произведено по задачи по дадено задание
     *
     * @param int|stdClass $jobId
     * @return double $quantity
     */
    public static function getProducedQuantityForJob($jobId)
    {
        $jobRec = planning_Jobs::fetchRec($jobId);
        $kgDerivitives = cat_UoM::getSameTypeMeasures(cat_UoM::fetchBySysId('kg')->id);

        $sum = 0;
        $tQuery = planning_Tasks::getQuery();
        $tQuery->where("#originId = {$jobRec->containerId} AND (#productId = {$jobRec->productId} OR #isFinal = 'yes')");
        $tQuery->where("#state != 'rejected' AND #state != 'pending'");
        $tQuery->show('totalQuantity,scrappedQuantity,measureId,quantityInPack,showadditionalUom,totalNetWeight,totalWeight');

        while ($tRec = $tQuery->fetch()) {
            // Ако заданието е в мярка производна на кг и ПО е в мярка различна от кг, то ще се взима реалното нето тегло
            if (array_key_exists($jobRec->packagingId, $kgDerivitives) && !array_key_exists($tRec->measureId, $kgDerivitives)) {
                if ($tRec->showadditionalUom == 'yes') {
                    $sum += $tRec->totalNetWeight;
                    continue;
                }
            }

            $sumRec = ($tRec->totalQuantity - $tRec->scrappedQuantity) * $tRec->quantityInPack;
            if ($pQuantity = cat_products_Packagings::getPack($jobRec->productId, $jobRec->packagingId, 'quantity')) {
                $tRec->quantityInPack = $pQuantity;
                $sumRec /= $tRec->quantityInPack;
            }

            $sum += $sumRec;
        }

        $quantity = (!empty($sum)) ? round($sum, 5) : 0;

        return $quantity;
    }


    /**
     * Връща името на операцията готово за партида
     *
     * @param mixed $taskId - ид на операцията
     *
     * @return string $batchName - името на партидата, генерирана от операцията
     */
    public static function getBatchName($taskId)
    {
        $rec = self::fetchRec($taskId);
        $productName = cat_Products::getVerbal($rec->productId, 'name');
        $code = cat_Products::getVerbal($rec->productId, 'code');
        $batchName = "{$productName}/{$code}/Opr{$rec->id}";
        $batchName = str::removeWhiteSpace($batchName);

        return $batchName;
    }


    /**
     * В кои корици може да се вкарва документа
     *
     * @return array - интерфейси, които трябва да имат кориците
     */
    public static function getCoversAndInterfacesForNewDoc()
    {
        return array('folderClass' => 'planning_Centers');
    }


    /**
     * Търси по подадения баркод
     *
     * @param string $str
     *
     * @return array
     * ->title - заглавие на резултата
     * ->url - линк за хипервръзка
     * ->comment - html допълнителна информация
     * ->priority - приоритет
     */
    public function searchByCode($str)
    {
        $resArr = array();
        $str = trim($str);

        $taskDetailQuery = planning_ProductionTaskDetails::getQuery();
        $str = str_pad($str, 13, '0', STR_PAD_LEFT);
        $taskDetailQuery->where(array("#serial = '[#1#]'", $str));

        $isPartner = core_Packs::isInstalled('colab') && core_Users::isContractor();
        $taskDetailQuery->EXT('threadId', 'planning_Tasks', "externalName=threadId,externalKey=taskId");
        while ($dRec = $taskDetailQuery->fetch()) {

            if($isPartner){
                $threadRec = doc_Threads::fetch($dRec->threadId);
                if(!colab_Threads::haveRightFor('single', $threadRec)) continue;
            }

            $res = new stdClass();
            $tRec = $this->fetch($dRec->taskId);
            $res->title = tr('ПО') . ': ' . $tRec->title;

            if ($this->haveRightFor('single', $tRec)) {
                if (doc_Threads::haveRightFor('single', $tRec->threadId)) {
                    $hnd = $this->getHandle($tRec->id);
                    $res->url = array('doc_Containers', 'list', 'threadId' => $tRec->threadId, 'docId' => $hnd, 'Q' => $str, '#' => $dRec->serial);
                } else {
                    $res->url = array('planning_Tasks', 'single', $dRec->taskId, 'Q' => $str);
                }

                $dRow = planning_ProductionTaskDetails::recToVerbal($dRec);
                $res->comment = tr('Артикул') . ': ' . $dRow->productId . ' ' . tr('Количество') . ': ' . $dRow->quantity;
                if ($tRec->progress) {
                    $progress = $this->getVerbal($tRec, 'progress');
                    $res->title .= ' (' . $progress . ')';
                }
            }

            $res->priority = 1;
            if ($dRec->state == 'active') {
                $res->priority = 2;
            } else if ($dRec->state == 'rejected') {
                $res->priority = 0;
            }

            $resArr[] = $res;
        }

        return $resArr;
    }


    /**
     * Поставя бутони за генериране на други банкови документи възоснова
     * на този, само ако документа е "чернова"
     */
    protected static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $rec = $data->rec;

        // Бутон за добавяне на документ за производство
        if (planning_DirectProductionNote::haveRightFor('add', (object)array('originId' => $rec->containerId))) {
            $pUrl = array('planning_DirectProductionNote', 'add', 'originId' => $rec->containerId, 'ret_url' => true);
            $data->toolbar->addBtn('Произвеждане', $pUrl, 'ef_icon = img/16/page_paste.png,title=Създаване на протокол за производство от операцията');
        }

        // Бутон за добавяне на документ за производство
        if (planning_ConsumptionNotes::haveRightFor('add', (object)array('originId' => $rec->containerId))) {
            $pUrl = array('planning_ConsumptionNotes', 'add', 'originId' => $rec->containerId, 'ret_url' => true);
            $data->toolbar->addBtn('Влагане', $pUrl, 'ef_icon = img/16/produce_in.png,title=Създаване на протокол за влагане от операцията');
        }

        // Бутон за добавяне на документ за влагане
        if (planning_ReturnNotes::haveRightFor('add', (object)array('originId' => $rec->containerId))) {
            $pUrl = array('planning_ReturnNotes', 'add', 'originId' => $rec->containerId, 'ret_url' => true);
            $data->toolbar->addBtn('Връщане', $pUrl, 'ef_icon = img/16/produce_out.png,title=Създаване на протокол за връщане към заданието,row=2');
        }

        // Бутон за добавяне на документ за влагане
        if ($mvc->haveRightFor('recalcindtime', $rec)) {
            $data->toolbar->addBtn('Преизч. заработки', array($mvc, 'recalcindtimes', $rec->id, 'ret_url' => true), 'ef_icon = img/16/arrow_refresh.png,title=Преизчисляване на заработките към операцията,row=2,warning=Наистина ли желаете да преизчислите заработките в прогреса|*?');
        }

        // Бутон за добавяне на документ за производство
        if (planning_TaskConstraints::haveRightFor('list')) {
            $data->toolbar->addBtn('Огр.', array('planning_TaskConstraints', 'list', 'documentId' => $rec->id), 'ef_icon = img/16/bug.png,title=Показване на ограниченията на операцията');
        }

        if ($data->toolbar->haveButton('btnActivate')) {
            $data->toolbar->renameBtn('btnActivate', 'Стартиране');
        }
    }


    /**
     * След промяна на състоянието
     */
    protected static function on_AfterChangeState($mvc, &$rec, $action)
    {
        // При затваряне се попълва очаквания край, ако не може да се изчисли
        if (in_array($action, array('active', 'wakeup'))) {
            $rec->actualStart = dt::now();
            $mvc->save_($rec, 'actualStart');
            if (!empty($rec->assetId)) {
                $mvc->forceCalcTimes = true;
                $mvc->optimizeAssetIds[$rec->assetId] = $rec->assetId;
                $mvc->commitAfterOptimizeAssetIds[$rec->assetId] = $rec->assetId;
            }
        }

        if ($action == 'closed') {
            if(doc_Containers::fetchField("#threadId = {$rec->threadId} AND #state IN ('pending', 'draft')")){
                core_Statuses::newStatus('В операцията има документ/и на "Заявка/Чернова"!', 'warning');
            }
        }

        // При промяна на състоянието да се преизчислят последните/първите времена
        if(in_array($rec->state, array('active', 'stopped', 'wakeup', 'closed'))){
            static::recalcTaskLastProgress($rec->id);
        }
    }


    /**
     * Рекалкулиране на прогресите на операцията
     *
     * @param int|null $taskId            - ид на операция, null ако е за всички
     * @param array|null $states          - операциите в кои състояние
     * @param null|int $closedInLastDays  - приключвните в последните колко
     * @return void
     */
    public static function recalcTaskLastProgress($taskId = null, $states = null, $closedInLastDays = null)
    {
        $Tasks = cls::get('planning_Tasks');
        $tQuery = planning_ProductionTaskDetails::getQuery();
        $tQuery->EXT('taskState', 'planning_Tasks', "externalName=state,externalKey=taskId");
        $tQuery->EXT('timeClosed', 'planning_Tasks', "externalName=timeClosed,externalKey=taskId");
        $tQuery->XPR('lastProgress', 'datetime', 'MAX(COALESCE(#date, #createdOn))');
        $tQuery->XPR('firstProgress', 'datetime', 'MIN(COALESCE(#date, #createdOn))');
        $tQuery->XPR('lastProgressProduction', 'datetime', "MAX(CASE #type WHEN 'production' THEN COALESCE(#date, #createdOn) ELSE NULL END)");
        $tQuery->where("#state != 'rejected'");
        $tQuery->show('taskId,lastProgress,firstProgress,lastProgressProduction');
        $tQuery->groupBy('taskId');
        if(isset($taskId)){
            $tQuery->where("#taskId = $taskId");
        }
        if(isset($states)){
            $states = arr::make($states, true);
            $tQuery->in("taskState", $states);
            if(isset($closedInLastDays)){
                $beforeTime = dt::addDays(-1 * $closedInLastDays);
                $tQuery->orWhere("#taskState = 'closed' AND #timeClosed >= '{$beforeTime}'");
            }
        } else {
            if(isset($closedInLastDays)) {
                $beforeTime = dt::addDays(-1 * $closedInLastDays);
                $tQuery->where("(#taskState = 'closed' AND #timeClosed >= '{$beforeTime}') OR #timeClosed IS NULL");
            }
        }

        $taskArr = array();
        while($tRec = $tQuery->fetch()){
            $taskArr[$tRec->taskId] = (object)array('id' => $tRec->taskId, 'lastProgress' => $tRec->lastProgress, 'firstProgress' => $tRec->firstProgress, 'lastProgressProduction' => $tRec->lastProgressProduction);
        }

        if(countR($taskArr)){
            $Tasks->saveArray($taskArr, 'id,lastProgress,firstProgress,lastProgressProduction');
        }
    }


    /**
     * Връща масив от използваните нестандартни артикули в документа
     *
     * @param int $id - ид на документа
     *
     * @return array $res - масив с използваните документи
     *               ['class'] - инстанция на документа
     *               ['id'] - ид на документа
     */
    public function getUsedDocs_($id)
    {
        $rec = $this->fetchRec($id);

        $res = array();
        $cid = cat_Products::fetchField($rec->productId, 'containerId');
        $res[$cid] = $cid;

        $dQuery = planning_ProductionTaskProducts::getQuery();
        $dQuery->where("#taskId = '{$rec->id}'");
        $dQuery->groupBy('productId');
        $dQuery->show('productId');
        while ($dRec = $dQuery->fetch()) {
            $cid = cat_Products::fetchField($dRec->productId, 'containerId');
            $res[$cid] = $cid;
        }

        return $res;
    }


    /**
     * @param int $objectId
     * @see crm_ContragentAccRegIntf::getItemRec
     *
     */
    public static function getItemRec($objectId)
    {
        $self = cls::get(get_called_class());
        $result = null;

        if ($rec = $self->fetch($objectId)) {
            $title = $self->getVerbal($rec, 'productId');
            $origin = doc_Containers::getDocument($rec->originId);
            if ($origin->isInstanceOf('planning_Jobs')) {
                $title = $origin->getVerbal('productId') . " - {$title}";
            }

            $result = (object)array(
                'num' => '#' . $self->getHandle($rec->id),
                'title' => $title,
                'features' => array('Папка' => doc_Folders::getTitleById($rec->folderId))
            );
        }

        return $result;
    }


    /**
     * Екшън за създаване на задачи към задание
     *
     * @return void
     * @throws core_exception_Expect
     */
    public function act_CreateJobTasks()
    {
        planning_Tasks::requireRightFor('createjobtasks');
        expect($type = Request::get('type', 'enum(all,clone,cloneAll)'));
        expect($jobId = Request::get('jobId', 'int'));
        $cloneCn = Request::get('cloneNotes', 'int');
        expect($jobRec = planning_Jobs::fetch($jobId));

        // Ако ще се клонира съществуваща операция или ще се клонират всички от предходното
        if ($type == 'clone' || $type == 'cloneAll') {
            $oldJobRec = isset($jobRec->oldJobId) ? planning_Jobs::fetch($jobRec->oldJobId) : $jobRec;
            $tasksToClone = array();
            $clonedConsumptionNotes = 0;
            if($type == 'clone'){
                expect($cloneId = Request::get('cloneId', 'int'));
                planning_Tasks::requireRightFor('createjobtasks', (object)array('jobId' => $jobRec->id, 'cloneId' => $cloneId, 'type' => 'clone'));
                expect($taskRec = $this->fetch($cloneId));
                $tasksToClone[$taskRec->id] = $taskRec;
            } else {
                $selected = Request::get('selected', 'varchar');
                $selectedArr = empty($selected) ? array() : array_combine(explode('|', $selected), explode('|', $selected));
                $jobsToCloneFrom = Request::get('jobsToCloneTasksFrom', 'varchar');
                $jobsToCloneFrom = !empty($jobsToCloneFrom) ? keylist::toArray($jobsToCloneFrom) : $jobRec->oldJobId;

                if(!countR($selectedArr)) followRetUrl(null, '|Не са избрани шаблонни операции за клониране', 'warning');

                // От предходните ще се клонират САМО избраните
                $oldTasks = planning_Tasks::getTasksByJob($jobsToCloneFrom, array('draft', 'waiting', 'active', 'wakeup', 'stopped', 'closed', 'pending'), false, true);
                $tasksToClone = array_intersect_key($oldTasks, $selectedArr);
            }

            $orderTemplates = cat_Products::getDefaultProductionTasks($jobRec, $jobRec->quantity ?? 1);
            $predecessors = planning_TaskOrder::getClonePredecessors($tasksToClone);
            $cloneScope = count($tasksToClone) > 1 ? 'group' : 'single';
            $copiesBySource = array();
            try {
                foreach ($predecessors as $sourceId => $previousId) {
                    $taskRec = $tasksToClone[$sourceId];
                    $newTask = clone $taskRec;
                    plg_Clone::unsetFieldsNotToClone($this, $newTask, $taskRec);

                    // Преконвертиране на планираното к-во към новото от заданието, да се запази същото отношение
                    $q = $oldJobRec->quantity / $jobRec->quantity;
                    $round = cat_UoM::fetchField($newTask->measureId, 'round');
                    $newTask->plannedQuantity = round($taskRec->plannedQuantity / $q, $round);

                    $newTask->cloneScope = $cloneScope;
                    $newTask->_clonedPreviousTask = $copiesBySource[$previousId]->id ?? null;
                    $newTask->_isClone = true;
                    $newTask->_orderJob = $jobRec;
                    $newTask->_orderTemplates = $orderTemplates;
                    $newTask->originId = $jobRec->containerId;
                    $newTask->state = 'draft';
                    $newTask->clonedFromId = $newTask->id;
                    unset($newTask->id);
                    unset($newTask->threadId);
                    unset($newTask->containerId);
                    unset($newTask->createdOn);
                    unset($newTask->createdBy);
                    unset($newTask->activatedOn);
                    unset($newTask->activatedBy);
                    unset($newTask->systemId);

                    $copiesBySource[$sourceId] = $newTask;
                    if (!$this->save($newTask)) continue;
                    $this->invoke('AfterSaveCloneRec', array($taskRec, &$newTask));
                    $this->logWrite('Клониране от предходна операция', $newTask->id);

                    $pQuery = cat_products_Params::getQuery();
                    $pQuery->where("#classId = {$this->getClassId()} AND #productId = {$taskRec->id}");
                    while($pRec = $pQuery->fetch()){
                        $newParamRec = clone $pRec;
                        unset($newParamRec->id);
                        $newParamRec->productId = $newTask->id;
                        $newParamRec->paramValue = cat_Params::getReplacementValueOnClone($newParamRec->paramId, 'planning_Tasks', $taskRec->id,$newParamRec->paramValue);
                        cat_products_Params::save($newParamRec);
                    }

                    // Клониране и на протоколите за влагане
                    if($cloneCn){
                        $Consumptions = cls::get('planning_ConsumptionNotes');
                        $cQuery = $Consumptions->getQuery();
                        $cQuery->where("#state != 'rejected' AND #threadId = {$taskRec->threadId}");
                        while($consRec = $cQuery->fetch()){
                            $newConsRec = clone $consRec;
                            plg_Clone::unsetFieldsNotToClone($Consumptions, $newConsRec, $consRec);
                            unset($newConsRec->id, $newConsRec->threadId, $newConsRec->containerId, $newConsRec->createdOn, $newConsRec->createdBy, $newConsRec->activatedBy, $newConsRec->activatedOn);

                            $newConsRec->_isClone = true;
                            $newConsRec->originId = $newTask->containerId;
                            $newConsRec->state = 'draft';
                            $newConsRec->threadId = $newTask->threadId;
                            $newConsRec->folderId = $newTask->folderId;
                            $newConsRec->clonedFromId = $consRec->id;

                            if ($Consumptions->save($newConsRec)) {
                                $clonedConsumptionNotes++;
                                $Consumptions->invoke('AfterSaveCloneRec', array($consRec, &$newConsRec));
                            }
                        }
                    }
                }
            } finally {
                // При прекъсната група единственото записано копие се подрежда като единично.
                $clonedIds = array_column($copiesBySource, 'id');
                $count = count($clonedIds);
                if ($cloneScope === 'group' && $count === 1) {
                    $single = (object)array('id' => $clonedIds[0], 'cloneScope' => 'single');
                    expect($this->save_($single, 'cloneScope'));
                    $this->reorderTasksByJobIds[$jobRec->containerId] = $jobRec->containerId;
                }
            }
            $msg = "Успешно клонирани операции|*: {$count}";
            if(!empty($clonedConsumptionNotes)){
                $msg.= ", |Успешно клонирани протоколи за влагане|*: {$clonedConsumptionNotes}";
            }
            followRetUrl(null, $msg);
        } elseif ($type == 'all') {
            $selected = Request::get('selected', 'varchar') ?? '';
            $selectedArr = $selected === '' ? array() : explode('|', $selected);
            if(!countR($selectedArr)) followRetUrl(null, 'Не са избрани шаблонни операции за клониране', 'warning');

            // Ако ще се клонират всички шаблонни операции
            planning_Tasks::requireRightFor('createjobtasks', (object)array('jobId' => $jobRec->id, 'type' => 'all'));
            $msgType = 'notice';
            $msg = 'Успешно създаване на избраните дефолтни операции|*!';
            $defaultTasks = cat_Products::getDefaultProductionTasks($jobRec, $jobRec->quantity);

            $num = 1;
            foreach ($defaultTasks as $sysId => $defaultTask) {
                if(!in_array($sysId, $selectedArr)) continue;
                try {
                    $newTask = clone $defaultTask;
                    unset($newTask->products);
                    $newTask->_orderJob = $jobRec;
                    $newTask->_orderTemplates = $defaultTasks;
                    $newTask->originId = $jobRec->containerId;
                    $newTask->systemId = $sysId;

                    if(empty($defaultTask->plannedQuantity)){
                        $newTask->plannedQuantity = $jobRec->quantity;
                        $newTask->quantityInPack = 1;
                        $newTask->measureId = cat_Products::fetchField($defaultTask->productId, 'measureId');
                    }

                    // Ако има едно оборудване попълва се то по-дефолт
                    $assets = keylist::toArray($defaultTask->fixedAssets);
                    if(countR($assets)){
                        $newTask->assetId = key($assets);
                    }

                    // Клонират се в папката на посочения в тях център, ако няма в центъра от заданието, ако и там няма в Неопределения
                    $folderId = isset($defaultTask->centerId) ? planning_Centers::fetchField($defaultTask->centerId, 'folderId') : ((!empty($jobRec->department)) ? planning_Centers::fetchField($jobRec->department, 'folderId') : null);
                    if (!planning_Tasks::canAddToFolder($folderId)) {
                        $folderId = planning_Centers::getUndefinedFolderId();
                    }

                    $Cover = doc_Folders::getCover($folderId);
                    $autoCreateTaskState = $Cover->fetchField('autoCreateTaskState');
                    $newTask->state = ($autoCreateTaskState == 'auto') ? planning_Setup::get('AUTO_CREATE_TASK_STATE'): $autoCreateTaskState;

                    $newTask->folderId = $folderId;
                    $newTask->saoOrder = $num;
                    $ProductionData = cat_Products::getDriver($newTask->productId)->getProductionData($newTask->productId);
                    $newTask->isFinal = $ProductionData['isFinal'] ?? 'no';

                    $this->save($newTask);

                    // Ако има параметри от рецептата се прехвърлят 1 към 1
                    $saveParams = array();

                    $paramValues = cat_Products::getParams($jobRec->productId);
                    $stepParams = cat_Products::getParams($defaultTask->productId);
                    if($StepDriver = cat_Products::getDriver($defaultTask->productId)) {
                        $pData = $StepDriver->getProductionData($defaultTask->productId);
                        $planningParams = $pData['planningParams'] ?? array();
                        $prevTaskRecs = static::getPrevParamValues($jobRec->containerId, $planningParams);
                        if(is_array($planningParams)){
                            foreach ($planningParams as $pId){
                                if(array_key_exists($pId, $paramValues)){
                                    $v = $paramValues[$pId];
                                } elseif(array_key_exists($pId, $stepParams)){
                                    $v = $stepParams[$pId];
                                } elseif(array_key_exists($pId, $prevTaskRecs)){
                                    $v = $prevTaskRecs[$pId];
                                } else {
                                    $v = cat_Params::getDefaultValue($pId, $this->getClassId(), $newTask->id);
                                }

                                if(isset($v)){
                                    $paramRec = (object)array('classId' => $this->getClassId(), 'productId' => $newTask->id, 'paramId' => $pId, 'paramValue' => $v);
                                    $saveParams[$pId] = $paramRec;
                                }
                            }
                        }
                    }

                    if(is_array($defaultTask->params ?? null)){
                        foreach ($defaultTask->params as $pId => $pVal){
                            $paramRec = (object)array('classId' => $this->getClassId(), 'productId' => $newTask->id, 'paramId' => $pId, 'paramValue' => $pVal);
                            $saveParams[$pId] = $paramRec;
                        }
                    }

                    foreach ($saveParams as $pRec){
                        cat_products_Params::save($pRec);
                    }

                    $this->logWrite('Автоматично създаване от задание', $newTask->id);
                } catch (core_exception_Expect $e) {
                    reportException($e);
                    $msg = 'Проблем при създаване на операция';
                    $msgType = 'error';
                }

                $num++;
            }

            followRetUrl(null, $msg, $msgType);
        }

        followRetUrl(null, '|Имаше проблем', 'error');
    }


    /**
     * Пренасочва URL за връщане след запис към сингъл изгледа
     */
    public static function on_AfterPrepareRetUrl($mvc, $res, $data)
    {
        // Ако се иска директно контиране редирект към екшъна за контиране
        if (isset($data->form) && $data->form->isSubmitted() && !empty($data->form->rec->id)) {

            $retUrl = getRetUrl();
            if (($retUrl['Ctr'] ?? null) == 'planning_Jobs') {
                if (($retUrl['Act'] ?? null) == 'selectTaskAction') {
                    if ($data->form->cmd == 'save_pending_new') {
                        $data->retUrl = $retUrl;
                    }
                } elseif (($retUrl['Act'] ?? null) == 'single') {
                    $jobThreadId = planning_Jobs::fetchField($retUrl['id'] ?? null, 'threadId');
                    if (doc_Threads::haveRightFor('single', $jobThreadId)) {
                        $newRetUrl = array('doc_Containers', 'list', 'threadId' => $jobThreadId, "#" => $mvc->getHandle($data->form->rec->id));
                    } else {
                        $newRetUrl = $retUrl;
                        $newRetUrl["#"] = $mvc->getHandle($data->form->rec->id);
                    }

                    $data->retUrl = $newRetUrl;
                }
            }

            // Новите времена трябва да са записани преди отварянето на сингъла.
            if (!empty($data->form->rec->_targetTimesChanged) && !empty($mvc->forceCalcTimes)) {
                $mvc->recalcTaskTimes();
            }
        }
    }


    /**
     * Връща наличните за избор шаблони за производствени операции
     *
     * @param int|null $exTemplateId - ид на вече избран шаблон ако има да се добави към опциите
     * @return array $options
     */
    public static function getAllAvailableLabelTemplates($exTemplateId = null)
    {
        $options = array();
        $labelTemplateRecs = label_Templates::getTemplatesByClass(get_called_class());
        foreach ($labelTemplateRecs as $templateRec) {
            $options[$templateRec->id] = $templateRec->title;
        }

        if (isset($exTemplateId)) {
            if (!array_key_exists($exTemplateId, $options)) {
                $options[$exTemplateId] = label_Templates::fetchField($exTemplateId, 'title');
            }
        }

        return $options;
    }


    /**
     * Параметрите на бутона за етикетиране
     */
    protected static function on_AfterGetLabelTemplates($mvc, &$res, $rec, $series = 'label', $ignoreWithPeripheralDriver = true)
    {
        $rec = $mvc->fetchRec($rec);
        if (isset($rec->labelTemplate) && !array_key_exists($rec->labelTemplate, $res)) {
            $templateSeries = label_Templates::fetchField($rec->labelTemplate, 'series');
            if ($templateSeries == $series) {
                $res[$rec->labelTemplate] = label_Templates::fetch($rec->labelTemplate);
            }
        }
    }


    /**
     * Изпълнява се след подготовката на листовия изглед
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $data
     *
     * @return bool
     */
    protected static function on_AfterPrepareListTitle($mvc, &$res, $data)
    {
        if(Mode::is('isReorder')){
            unset($data->title);
        }
    }


    /**
     * Преди рендиране на таблицата
     */
    protected static function on_BeforeRenderListTable($mvc, &$tpl, $data)
    {
        unset($data->title);
        $data->listTableId = 'dragTable';

        // Клас за таблицата
        $data->listTableClass = 'fixedHeader';

        core_Debug::startTimer('RENDER_TABLE');
        $rows = &$data->rows;
        if (!countR($rows)) return;

        // В таба "Употреба" на артикул (cat_products_Usage) се показват само title/folderId/created/дата -
        // не са нужни тагове, задания, зависими операции и планиращи параметри
        if (isset($data->masterMvc) && $data->masterMvc instanceof cat_Products) {
            core_Debug::stopTimer('RENDER_TABLE');

            return;
        }

        // Ако е филтрирано по център на дейност
        core_Debug::startTimer('RENDER_HEADER');
        $paramCache = array();
        $fieldsToFilterIfEmpty = array('dependantProgress', 'saleId', 'prevExpectedTimeEnd', 'notes', 'info');

        // Кои ще са планиращите параметри
        $plannedParams = array();
        // Еднократно извличане на таговете на листваните операции и заданията към тях
        $containerIds = arr::extractValuesFromArray($data->recs, 'containerId');
        $containerIds += arr::extractValuesFromArray($data->recs, 'originId');
        $tagsArr = tags_Logs::getTagsFromContainers($containerIds);
        $inlineTags = array();
        foreach ($tagsArr as $cId => $tagArr) {
            $tagsStr = '';
            array_walk($tagArr, function ($a) use (&$tagsStr) {
                $tagsStr .= $a['span'];
            });
            $inlineTags[$cId] = "<span class='documentTags'>{$tagsStr}</span>";
        }

        // Ако има избрано оборудване добавят се параметрите от него и от групата му
        $manualPlanning = planning_Setup::get('MANUAL_ORDER_IN_ASSET');
        $assetRec = null;
        if (isset($data->listFilter->rec->assetId)) {
            $assetRec = planning_AssetResources::fetch($data->listFilter->rec->assetId, 'planningParams,groupId,assetFolders');
            $plannedParams += keylist::toArray($assetRec->planningParams);
            $groupParams = planning_AssetGroups::fetchField($assetRec->groupId, 'planningParams');
            $plannedParams += keylist::toArray($groupParams);
            unset($data->listFields['assetId']);
        } else {
            unset($data->listFields['prev']);
        }
        if (isset($data->listFilter->rec->folder)) {
            unset($data->listFields['folderId']);
        }

        if (Mode::is('isReorder')) {
            $data->stopListRefresh = true;
            unset($data->listFields['_rowTools']);
            $data->listTableMvc->FNC('packageLink', 'varchar', 'tdClass=packageLinkCol small');
            $data->listFields = array('packageLink' => 'С пред.') + $data->listFields;
        }

        // Ако има избран Етап, подготвяме данните му еднократно. Неговият Център
        // участва в наследяването и когато не е избран изрично във филтъра.
        $productionData = $stepCenterRec = null;
        if (!empty($data->listFilter->rec->productId)) {
            $productId = $data->listFilter->rec->productId;
            if ($Driver = cat_Products::getDriver($productId)) {
                $productionData = $Driver->getProductionData($productId);
                $centerId = $productionData['centerId'] ?? null;
                if (isset($centerId)) {
                    $stepCenterRec = planning_Centers::fetch($centerId, 'folderId,showTaskPlanningParams');
                }
            }
        }

        // Центровете се наследяват само от изрично избран Център, Машина или Етап.
        // При напълно празен филтър не се показват динамични планиращи параметри.
        if (empty($data->masterMvc)) {
            $folderIds = array();
            if (!empty($data->listFilter->rec->folders)) {
                $folderIds = keylist::toArray($data->listFilter->rec->folders);
            } elseif (!empty($data->listFilter->rec->assetId)) {
                // Центровете на машината са част от настройките ѝ и не зависят
                // от операциите, попаднали в текущия филтър или период.
                $folderIds = keylist::toArray($assetRec->assetFolders ?? null);
            } elseif (is_object($stepCenterRec) && !empty($stepCenterRec->folderId)) {
                $folderIds[$stepCenterRec->folderId] = $stepCenterRec->folderId;
            }

            if (countR($folderIds)) {
                $cQuery = planning_Centers::getQuery();
                $cQuery->in('folderId', $folderIds);
                $cQuery->where("#planningParams IS NOT NULL");
                $cQuery->show('planningParams');
                while ($cRec = $cQuery->fetch()) {
                    $plannedParams += keylist::toArray($cRec->planningParams);
                }
            }
        } else {
            $data->listFields['info'] = '@';
            $data->listTableMvc->tableRowTpl = "<tbody class='rowBlock' [#TBODY_ROW_ATTR#]>[#ROW#][#ADD_ROWS#]</tbody>";
        }

        // Ако има намерени планиращи параметри - показват се в таблицата
        $firstColumnsIfNotSelected = arr::make(array_keys($data->listFields), true);

        // Параметрите от Етапа да са планиращи (при филтриране по Етап)
        if (is_array($productionData) && is_object($stepCenterRec)) {
            if ($stepCenterRec->showTaskPlanningParams == 'yes') {
                $plannedParams = keylist::toArray($productionData['planningParams'] ?? null);
            } elseif ($stepCenterRec->showTaskPlanningParams == 'yesAdd') {
                $plannedParams += keylist::toArray($productionData['planningParams'] ?? null);
            }
        }

        if (countR($plannedParams)) {
            $pQuery = cat_Params::getQuery();
            $pQuery->in('id', $plannedParams);
            $paramCache = $pQuery->fetchAll();
            $data->listFieldsParams = cat_Params::getOrderedArr($paramCache, 'desc');

            // и той има избрани параметри за планиране, добавят се в таблицата
            $paramFields = array();
            foreach ($data->listFieldsParams as $paramId) {
                $paramRec = $paramCache[$paramId];
                $fullName = cat_Params::getVerbal($paramRec, 'typeExt');
                $paramExt = explode(' » ', $fullName);
                if (countR($paramExt) == 1) {
                    $paramExt[1] = $paramExt[0];
                    $paramExt[0] = " ";
                }
                if ($fullName != $paramExt[1] && !Mode::is('isReorder')) {
                    $paramExt[1] = ht::createHint($paramExt[1], $fullName);
                }
                $paramFields["param_{$paramRec->id}"] = "|*<small>{$paramExt[1]}</small>";
                $data->listTableMvc->FNC("param_{$paramRec->id}", 'varchar', 'tdClass=taskParamCol small');
            }
            $data->listTableMvc->setField("assetId", 'tdClass=small');
            $fieldsToFilterIfEmpty = array_merge($paramFields, $fieldsToFilterIfEmpty);
            $data->listFields += $paramFields;
        }

        $tableClass = '';
        if(empty($data->masterMvc)){
            $tableClass = 'small';
        }

        $data->listTableMvc->FNC('prevExpectedTimeEnd', 'datetime');
        $data->listTableMvc->FNC('nextExpectedTimeStart', 'datetime');
        $data->listTableMvc->FNC('dueDate', 'date');
        $data->listTableMvc->FNC('dependantProgress', 'datetime');
        $data->listTableMvc->FNC('nextId', 'datetime');
        $data->listTableMvc->FNC('saleId', 'varchar');
        $data->listTableMvc->FNC('jobQuantity', 'double', 'smartCenter');
        if (Mode::is('isReorder')){
            $data->listTableMvc->tableRowTpl = "[#ROW#]";
            unset($data->listFields['folderId']);
            $tableClass = 'reorderSmallCol';
        }

        $data->listTableMvc->setField('notes', 'tdClass=notesCol');
        foreach (array('prevExpectedTimeEnd', 'expectedTimeStart', 'expectedTimeEnd', 'nextExpectedTimeStart', 'dueDate', 'dependantProgress', 'nextId', 'title', 'originId', 'progress', 'saleId', 'folderId', 'jobQuantity', 'plannedQuantity') as $fld) {
            $dateClass = $tableClass
                . (in_array($fld, array('expectedTimeStart', 'expectedTimeEnd')) ? ' openModal' : '')
                . (in_array($fld, array('prevExpectedTimeEnd', 'expectedTimeStart', 'expectedTimeEnd', 'nextExpectedTimeStart')) ? ' shortTime' : '')
                . ($fld === 'title' ? ' leftCol titleTags' : '')
                . (in_array($fld, array('prevExpectedTimeEnd', 'nextExpectedTimeStart', 'jobQuantity')) ? ' quiet' : '');

            $data->listTableMvc->setField($fld, "tdClass={$dateClass}");
        }
        $data->listTableMvc->setField('dependantProgress', "tdClass={$tableClass} dependantProgress rightCol");

        core_Debug::stopTimer('RENDER_HEADER');
        $showSaleInList = planning_Setup::get('SHOW_SALE_IN_TASK_LIST');
        $displayPlanningParamsCount = countR($data->listFieldsParams ?? array());

        // Еднократно извличане на специфичните параметри за показваните операции
        $taskSpecificParams = array();
        if ($displayPlanningParamsCount) {

            // Ако в операцията има конкретно избрани параметри - ще се използват те с приоритет
            core_Debug::startTimer('RENDER_VERBAL_PARAM_HEADER');
            $taskParamQuery = cat_products_Params::getQuery();
            $taskParamQuery->where("#classId = {$mvc->getClassId()}");
            $taskParamQuery->in('productId', array_keys($data->recs));
            $taskParamQuery->in('paramId', $data->listFieldsParams);
            while ($taskParamRec = $taskParamQuery->fetch()) {
                Mode::push('taskListMode', true);
                $taskParamVal = cat_Params::toVerbal($paramCache[$taskParamRec->paramId], $mvc->getClassId(), $taskParamRec->productId, $taskParamRec->paramValue);
                Mode::pop('taskListMode');
                $taskSpecificParams[$taskParamRec->productId][$taskParamRec->paramId] = $taskParamVal;
            }
            core_Debug::stopTimer('RENDER_VERBAL_PARAM_HEADER');
        }

        // Еднократно извличане на зависимите предходни операции
        $dependantTaskArr = array();
        if(empty($data->masterMvc)){
            core_Debug::startTimer('RENDER_DEPENDANT');
            $dependantTaskArr = planning_StepConditions::getPrevAndNextTasks($data->recs);
            core_Debug::stopTimer('RENDER_DEPENDANT');
        }

        // Еднократно извличане на заданията за бързодействие
        $jobRecs = array();
        $jQuery = planning_Jobs::getQuery();
        $jQuery->in("containerId", arr::extractValuesFromArray($data->recs, 'originId'));
        $jQuery->show('id,containerId,productId,dueDate,quantityInPack,quantity,packagingId,saleId,state');

        while ($jRec = $jQuery->fetch()) {
            $jobRecs[$jRec->containerId] = $jRec;

            if($showSaleInList != 'no'){
                if(!empty($jRec->saleId)){
                    $jRec->_saleId = sales_Sales::getLink($jRec->saleId, 0);
                    $saleRec = sales_Sales::fetch($jRec->saleId, 'deliveryTermTime,deliveryTime,activatedOn');
                    $deliveryDate = null;
                    if (!empty($saleRec->deliveryTime)) {
                        $deliveryDate = $saleRec->deliveryTime;
                    } elseif (!empty($saleRec->deliveryTermTime)) {
                        $deliveryDate = dt::addSecs($saleRec->deliveryTermTime, $saleRec->activatedOn);
                    }

                    if(!empty($deliveryDate)){
                        $jRec->_saleId .= " [" . dt::mysql2verbal($deliveryDate, 'd.m.y') . "]";
                    } else {
                        $jRec->_saleId .= " <span class='quiet nowrap'>[n/a]</span>";
                    }
                }
            }

            // Взимане с приоритет от кеша на параметрите на артикула от заданието
            if ($displayPlanningParamsCount) {
                $jobParams = core_Permanent::get("taskListJobParams{$jRec->productId}");
                if (!is_array($jobParams)) {
                    if(empty($data->masterMvc)){
                        $jobParams = cat_Products::getParams($jRec->productId, null, true);
                        core_Permanent::set("taskListJobParams{$jRec->productId}", $jobParams, 5);
                    }
                }
                $jobRecs[$jRec->containerId]->params = $jobParams;
            }
        }

        // Дали заданията и операциите са всичките с една мярка
        $jobPacks = arr::extractValuesFromArray($jobRecs, 'packagingId');
        $haveDiffJobPacks = countR($jobPacks) > 1;

        $measuresArr = $productIds = array();
        foreach ($data->recs as $r1){
            $measuresArr[$r1->measureId] = $r1->measureId;
            $productIds[$r1->productId] = $r1->productId;
        }

        $haveDiffMeasure = countR($measuresArr) > 1 || isset($data->masterMvc);
        $haveDiffProductIds = countR($productIds) > 1;
        $reorderAssetId = Mode::is('isReorder') ? (int)($data->listFilter->rec->assetId ?? 0) : 0;
        $requiredPackageLinks = $reorderAssetId
            ? planning_TaskConstraints::getSameResourceJobPackageLinks($data->recs, $reorderAssetId)
            : array();
        $manualPackageLinks = $reorderAssetId
            ? planning_TaskConstraints::mergeRequiredPackageLinks(
                $requiredPackageLinks,
                planning_TaskManualOrderPerAssets::getPackageLinks($reorderAssetId)
            )
            : array();
        $manualAnchorLinks = $reorderAssetId
            ? planning_TaskManualOrderPerAssets::getAnchorLinks(
                $reorderAssetId,
                null,
                $manualPackageLinks
            )
            : array();

        foreach ($rows as $id => $row) {
            core_Debug::startTimer('RENDER_ROW');
            $rec = $data->recs[$id];
            if ($saleIdRow = ($jobRecs[$rec->originId]->_saleId ?? null)) {
                $row->saleId = $saleIdRow;
            }

            // Ако има планирани предходни операции - да се показват с техните прогреси
            if (!empty($dependantTaskArr[$rec->id]['previous'])) {
                $dependantTaskBlocks = planning_StepConditions::renderTaskBlock($dependantTaskArr[$rec->id]['previous'], 'reorderBlocks', null, !Mode::is('isReorder'));
                if(countR($dependantTaskBlocks)){
                    $row->dependantProgress = implode("", $dependantTaskBlocks);
                }
            }

            // Добавяне на дата атрибут за да може с драг и дроп да се преподреждат ПО в списъка
            $row->ROW_ATTR['data-id'] = $rec->id;
            if (Mode::is('isReorder')) {
                $linkedPreviousTaskId = $manualPackageLinks[$rec->id] ?? null;
                $anchoredPreviousTaskId = $manualAnchorLinks[$rec->id] ?? null;
                $requiredPackageLink = isset($requiredPackageLinks[$rec->id]);
                $checked = (isset($linkedPreviousTaskId) || isset($anchoredPreviousTaskId)) ? ' checked' : '';
                $isStartedForReorder = !empty($rec->actualStart) && $rec->state != 'stopped';
                $disabled = (($isStartedForReorder && $manualPlanning == 'no') || $requiredPackageLink) ? ' disabled' : '';
                $packageTitle = ht::escapeAttr(tr($requiredPackageLink
                    ? 'Задължителна пакетна връзка между последователни операции от едно задание на една машина'
                    : 'Изпълни непосредствено след предходната; при първи ред на пакет това е котва и пакетите остават отделни'));
                $movePackageTitle = ht::escapeAttr(tr('Премести целия пакет'));
                $disabledMoveTitle = ht::escapeAttr(tr('Пакет със започната операция не може да бъде преместен'));
                $packageHandle = "<span class='packageDragHandle' data-move-title='{$movePackageTitle}' data-disabled-title='{$disabledMoveTitle}' title='{$movePackageTitle}' aria-label='{$movePackageTitle}'>&#8942;</span>";
                $requiredAttr = $requiredPackageLink ? " data-required='1'" : '';
                $row->packageLink = "{$packageHandle}<input type='checkbox' class='packageLinkToggle inline-checkbox' data-task-id='{$rec->id}'{$requiredAttr}{$checked}{$disabled} title='{$packageTitle}'>";
                if (isset($linkedPreviousTaskId)) {
                    $row->ROW_ATTR['data-package-previous'] = $linkedPreviousTaskId;
                }
                if (isset($anchoredPreviousTaskId)) {
                    $row->ROW_ATTR['data-anchor-previous'] = $anchoredPreviousTaskId;
                }
                if ($requiredPackageLink || in_array($rec->id, $requiredPackageLinks)) {
                    $row->ROW_ATTR['data-required-package'] = '1';
                }
            }

            // За модела хендлърът вместо номера - връзката се губи при експорта
            $titleNum = Mode::is('renderForLlm') ? '#' . $mvc->getHandle($rec->id) : $rec->id;
            if($haveDiffProductIds || isset($data->masterMvc)){
                $stepTitle = str::limitLen($mvc->getStepTitle($rec->productId), 44);
                if (!empty($rec->subTitle)) {
                    $stepTitle .= " - <i>{$mvc->getFieldType('subTitle')->toVerbal($rec->subTitle)}</i>";
                }
                $row->title = "{$titleNum} - {$stepTitle}";
            } else {
                $row->title = $titleNum;
                if(!empty($rec->subTitle)){
                    $row->title .= "|" . $mvc->getFieldType('subTitle')->toVerbal($rec->subTitle);
                }
            }

            $titleAttr = array('title' => "#" . $mvc->getTitleById($rec->id), "id" => "Opr{$rec->id}");
            $singleUrl = static::getSingleUrlArray($rec->id);

            if(Mode::get('isReorder')){
                $titleAttr['data-doubleclick-url'] = toUrl($singleUrl);
                $titleAttr['class'] = 'doubleclicklink';
                $row->title = ht::createElement("span", $titleAttr, $row->title, true);

                $rowNoteAttr = array('class' => 'notesHolder', 'id' => "notesHolder{$rec->id}", 'data-prompt-text' => tr('Забележка на|*: ') . $mvc->getRecTitle($rec));
                $rowNoteAttr['data-url'] = $mvc->haveRightFor('edit', $rec) ? toUrl(array($mvc, 'editnotes', $rec->id), 'local') : null;
                $row->notes = ht::createElement("span", $rowNoteAttr, $row->notes, true);
                if (!empty($rec->timeStart)) {
                    $row->ROW_ATTR['data-target-start-fixed'] = '1';
                    $row->ROW_ATTR['title'] = 'Операцията има точно целево начало. За преместване променете или изчистете целевото време.';
                }
                if ($isStartedForReorder && $manualPlanning == 'no') {
                    $row->ROW_ATTR['data-dragging'] = "false";
                    $row->ROW_ATTR['class'] = ($row->ROW_ATTR['class'] ?? '') . " state-forbidden";
                    $row->ROW_ATTR['style'] = 'opacity:0.7';
                }
            } else {
                $row->title = ht::createLink($row->title, $singleUrl, false, $titleAttr);
            }

            if ($displayPlanningParamsCount) {

                // Кои са параметрите от артикула на заданието за операцията
                $jobParams = $jobRecs[$rec->originId]->params;
                foreach ($data->listFieldsParams as $paramId) {
                    $live = true;
                    $pValue = array_key_exists($paramId, $jobParams) ? $jobParams[$paramId] : null;
                    if (is_array($taskSpecificParams[$rec->id] ?? null) && array_key_exists($paramId, $taskSpecificParams[$rec->id])) {
                        $pValue = $taskSpecificParams[$rec->id][$paramId];
                        $live = false;
                    }

                    if (isset($pValue)) {
                        $pSuffix = cat_Params::getVerbal($paramCache[$paramId], 'suffix');
                        $row->{"param_{$paramId}"} = $pValue;
                        if (!empty($pSuffix)) {
                            $row->{"param_{$paramId}"} .= " {$pSuffix}";
                        }
                        if ($live) {
                            $row->{"param_{$paramId}"} = "<span class='blueText'>{$row->{"param_{$paramId}"}}</span>";
                        }
                    }
                }
            }

            // Допълнителна обработка на показването на заданието в списъка на ПО
            $row->dueDate = core_Type::getByName('datetime(format=smartTime)')->toVerbal($jobRecs[$rec->originId]->dueDate);
            $jobPackQuantity = $jobRecs[$rec->originId]->quantity / $jobRecs[$rec->originId]->quantityInPack;
            $quantityStr = core_Type::getByName('double(smartRound)')->toVerbal($jobPackQuantity) . " " . ($haveDiffJobPacks ? "<span class='small'>" . cat_UoM::getSmartName($jobRecs[$rec->originId]->packagingId, $jobPackQuantity) . "</span>" : '');

            if (!empty($dependantTaskArr[$rec->id]['prevExpectedTimeEnd'])) {
                $rec->prevExpectedTimeEnd = $dependantTaskArr[$rec->id]['prevExpectedTimeEnd'];
            }

            if(!empty($dependantTaskArr[$rec->id]['next'][0])){
                $rec->nextExpectedTimeStart = $dependantTaskArr[$rec->id]['next'][0]->expectedTimeStart;
            } else {
                // Падежът се показва в собствена колона и не е начало на несъществуваща
                // следваща операция. При липса на такава колоната остава празна.
                $rec->nextExpectedTimeStart = null;
            }

            foreach (array('prevExpectedTimeEnd', 'expectedTimeStart', 'expectedTimeEnd', 'nextExpectedTimeStart') as $fld) {
                $row->{$fld} = $mvc->getDateFieldVerbal($rec, $fld, Mode::is('isReorder'));
            }

            if(!Mode::is('isReorder') && in_array($rec->state, array('active', 'pending', 'wakeup', 'stopped'))){
                if($rec->planningError == 'error'){
                    $row->expectedTimeStart = ht::createHint('', 'Операцията не може да бъде планирана', 'img/16/red-warning.png');
                    $row->expectedTimeEnd = ht::createHint('', 'Операцията не може да бъде планирана', 'img/16/red-warning.png');

                } elseif($rec->planningError == 'outsideSchedule') {
                    $row->expectedTimeStart = ht::createHint('', 'Операцията е планирана извън хоризонта на графика', 'img/16/emotion_alert_yellow.png');
                    $row->expectedTimeEnd = ht::createHint('', 'Операцията е планирана извън хоризонта на графика', 'img/16/emotion_alert_yellow.png');
                }
            }

            if(!empty($dependantTaskArr[$rec->id]['next'])){
                $nextArr = planning_StepConditions::renderTaskBlock($dependantTaskArr[$rec->id]['next'], 'reorderBlocks', 1, !Mode::is('isReorder'));
                $row->nextId = $nextArr[key($nextArr)];
            }

            // В листа падежът се JOIN-ва само при филтър по него - иначе е от вече извлечените задания
            $dueDate = $rec->dueDate ?? null;
            if (empty($dueDate) && empty($data->masterMvc)) {
                $dueDate = $jobRecs[$rec->originId]->dueDate ?? null;
            }
            if(!empty($dueDate)){
                $row->dueDate = dt::mysql2verbal($dueDate, 'd.m.y');
                $row->dueDate = ht::createElement("span", array('data-date' => "{$dueDate} 00:00:00", 'class' => "dueDateCol"), $row->dueDate, true)->getContent();
            }

            if(Mode::get('isReorder')){
                $jobTitle = planning_Jobs::getTitleById($jobRecs[$rec->originId]);
                $singleJobUrl = toUrl(planning_Jobs::getSingleUrlArray($jobRecs[$rec->originId]));
                $row->originId = ht::createElement("span", array('class' => 'doubleclicklink', 'data-doubleclick-url' => $singleJobUrl, 'title' => $jobTitle, 'onmouseUp' => 'selectInnerText(this);'), $jobTitle, true);
            } else {
                $row->originId = planning_Jobs::getHyperlink($jobRecs[$rec->originId], true);
                $row->title->append($inlineTags[$rec->containerId] ?? '');
            }

            $row->title = planning_plg_StateManager::markStopped($row->title, $rec->state, $jobRecs[$rec->originId]->state ?? null);
            $row->jobQuantity = $quantityStr;
            $row->plannedQuantity = $row->plannedQuantity . ($haveDiffMeasure ? " <span class='small'>" . cat_UoM::getSmartName($rec->measureId, $rec->plannedQuantity) . "</span>" : '');

            core_Debug::stopTimer('RENDER_ROW');
        }

        // Преподреждане на колонките
        $orderedParamByUser = type_Table::toArray(planning_Setup::get('ORDER_TASK_PARAMS_IN_LIST'));
        if(countR($orderedParamByUser)){
            $selectedParams = arr::extractValuesFromArray($orderedParamByUser, 'paramId');

            if(isset($selectedParams['_rest_'])){
                foreach ($firstColumnsIfNotSelected as $oField){
                    if($oField != '_rowTools'){
                        $selectedParams[$oField] = $oField;
                    }
                }
            }

            $data->listFields = arr::reorderArrayByOrderedKeys($data->listFields, $selectedParams, $firstColumnsIfNotSelected);
        }

        // Скриване на колонките
        $hideColumns = type_Table::toArray(planning_Setup::get('ORDER_TASK_PARAMS_HIDE_IN_LIST'));
        if(countR($hideColumns)) {
            $hideColumns = arr::extractValuesFromArray($hideColumns, 'paramId');
            $data->listFields = array_diff_key($data->listFields, $hideColumns);
        }
        $data->listFields = core_TableView::filterEmptyColumns($rows, $data->listFields, $fieldsToFilterIfEmpty);

        // При показване на приключените да се подмени колонката за датата
        if (($data->listFilter->rec->state ?? null) == 'closed') {
            $modifiedData = array();
            $firstProgressCaption = $data->listFields['firstProgress'];
            $lastProgressProductionCaption = $data->listFields['lastProgressProduction'];
            unset($data->listFields['firstProgress'], $data->listFields['lastProgressProduction']);

            foreach ($data->listFields as $key => $value) {
                if ($key == "expectedTimeStart") {
                    $modifiedData["firstProgress"] = $firstProgressCaption;
                }elseif ($key === "expectedTimeEnd") {
                    $modifiedData["lastProgressProduction"] = $lastProgressProductionCaption;
                } else {
                    $modifiedData[$key] = $value;
                }
            }
            $data->listFields = $modifiedData;
        } else {
            unset($data->listFields['firstProgress'], $data->listFields['lastProgressProduction']);
        }

        // Забележката остава последна и след добавянето и потребителското
        // преподреждане на динамичните колони с планиращи параметри.
        if (isset($data->listFields['notes'])) {
            $notesCaption = $data->listFields['notes'];
            unset($data->listFields['notes']);
            $data->listFields['notes'] = $notesCaption;
        }
        // Ако е филтрирано по машина (или е в сингъла на машината) и не се преподрежда ще се визуализират дупките
        if ((isset($data->listFilter->rec->assetId) || (isset($data->masterId) && (($data->masterMvc ?? null) instanceof planning_AssetResources))) && !Mode::is('isReorder')) {
            $gap = planning_Setup::get('MIN_TIME_FOR_GAP');

            // За всяка ПО ако има
            foreach($data->rows as $id => $row){
                $rec = $data->recs[$id];
                if (!empty($rec->gapData) && is_array($rec->gapData)) {
                    $row->gaps = "<ul class='gapList'>";
                    foreach ($rec->gapData as $gapArr){
                        $caption = $gapArr['type'] == 'idle' ? tr('Престой') : tr('Почивка');
                        $gapVerbal = core_Type::getByName('time(uom=hours,noSmart)')->toVerbal($gapArr['count'] * $gap);
                        $size = $gapArr['type'] == 'idle' ? round(10 * log($gapArr['count'], 2) + 1) : 2;
                        $row->gaps .= "<li class='{$gapArr['type']}' style='height:{$size}px'>{$caption}:&nbsp;&nbsp;{$gapVerbal}</li>";
                    }
                    $row->gaps .= "</ul>";
                }
            }
        }

        core_Debug::stopTimer('RENDER_TABLE');
    }


    /**
     * Вербално представяне на полето
     *
     * @param stdClass $rec
     * @param string $fld
     * @param boolean $isReorder
     * @return $res
     */
    private function getDateFieldVerbal($rec, $fld, $isReorder = false)
    {
        $res = $datePure = null;

        if(!empty($rec->{$fld})) {
            $datePure = strlen($rec->{$fld}) == 10 ? "{$rec->{$fld}} 00:00:00" : $rec->{$fld};
            $res =  dt::mysql2verbal($datePure, 'd.m.y H:i');
        }

        $attr = array('data-date' => "{$datePure}", 'class' => "{$fld}Col", "id" => "{$fld}{$rec->id}");
        if(in_array($fld, array('expectedTimeStart', 'expectedTimeEnd'))){
            $attr['class'] .= " modalDateCol";
            $attr['data-task-id'] = $rec->id;
            $attr['data-task-field'] = $fld;
            if(!empty($rec->timeStart)){
                $icon = empty($rec->targetStartConflict) ? 'img/16/pin.png' : 'img/16/red-warning.png';
                $res = ht::createElement('img', array('style' => 'height:12px;width:12px;', 'src' => sbf($icon, '')))->getContent() . " " . $res;
                $res = ht::createHint($res, planning_TargetTimes::getStartHint($rec), 'noicon');
                $attr['data-have-start-time'] = true;
            }
            $attr['data-modal-caption'] = ($fld == 'expectedTimeStart') ? tr('Ново целево начало за') : tr('Нов целеви край за');
            $attr['data-modal-caption'] .= ": #" . $this->getTitleById($rec->id);
        }

        $res = $isReorder ? ht::createElement("span", $attr, $res, true)->getContent() : $res;

        return $res;
    }


    /**
     * Функция по подразбиране, за връщане на хеша на резултата
     *
     * @param core_Mvc $mvc
     * @param string $res
     * @param string $status
     */
    protected function on_AfterGetContentHash($mvc, &$res, &$status)
    {
        // Хеша е датата на последна модификация на движенията
        $mQuery = $mvc->getQuery();
        $mQuery->orderBy('modifiedOn', 'DESC');
        $mQuery->show('modifiedOn');
        $mQuery->limit(1);

        $assetId = Request::get('assetId');
        if (!empty($assetId)) {
            if(strpos($assetId, '_') !== false){
                // по неясни причини от някъде идва с хеш за това колкото да работи се маха
                list($assetId,) = explode('_', $assetId);
            }
            $mQuery->where(array("#assetId = '[#1#]'", $assetId));
        }

        $folderId = Request::get('folderId');
        if (!empty($folderId)) {
            if(strpos($folderId, '_') !== false){
                // по неясни причини от някъде идва с хеш за това колкото да работи се маха
                list($folderId,) = explode('_', $folderId);
            }
            $mQuery->where(array("#folderId = '[#1#]'", $folderId));
        }

        $mRec = $mQuery->fetch();
        $res = md5(trim($mRec->modifiedOn ?? ''));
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
        if(in_array($rec->state, array('active', 'stopped', 'wakeup', 'pending'))){
            planning_TaskConstraints::sync($rec->id);
        } elseif(in_array($rec->state, array('closed', 'rejected')) || ($rec->state == 'waiting' && ($rec->brState ?? null) == 'pending')) {
            planning_TaskConstraints::delete("#taskId = {$rec->id} OR #previousTaskId = {$rec->id}");
            planning_TaskManualOrderPerAssets::removeTasks($rec->assetId ?? null, $rec->id);
            $rec->orderByAssetId = null;
            $rec->planningError = 'no';
            $rec->gapData = null;
            $mvc->save_($rec, 'orderByAssetId,planningError,gapData');
        }

        if(isset($rec->_exAssetId) && ($rec->assetId ?? null) != $rec->_exAssetId){
            planning_TaskManualOrderPerAssets::removeTasks($rec->_exAssetId, $rec->id);
            $mvc->requestAssetOptimization(array($rec->_exAssetId, $rec->assetId ?? null));
        }

        if ($rec->state == 'pending' && isset($rec->_exState) && $rec->_exState != 'pending' && !empty($rec->assetId)) {
            $mvc->requestAssetOptimization($rec->assetId);
        }

        // Синхронизиране на usedInTask към заопашените промени по оборудването (@see planning_AssetResources::on_Shutdown)
        if(!empty($rec->assetId) && (!isset($rec->_exAssetId) || $rec->assetId != $rec->_exAssetId)){
            planning_AssetResources::markUsedInTask($rec->assetId);
        }
        if(!empty($rec->_exAssetId) && ($rec->assetId ?? null) != $rec->_exAssetId){
            planning_AssetResources::markUsedInTask($rec->_exAssetId, false);
        }

        // Преизчисляване на продължителноста след промяна
        if($rec->_fromForm ?? null){
            planning_TaskConstraints::calcTaskDuration($rec->id);
        }

        // Маркиране на операцията, ако е променена нормата ѝ, да се преизчислят нормите на детайлите ѝ
        if(($rec->_exIndTime ?? null) != ($rec->indTime ?? null)){
            $product4Task = ($rec->isFinal == 'yes') ? planning_Jobs::fetchField("#containerId = {$rec->originId}", 'productId') : $rec->productId;
            if(planning_ProductionTaskDetails::count("#taskId = {$rec->id} AND #type = 'production' AND #productId = {$product4Task}")){
                $mvc->recalcProducedDetailIndTime[$rec->id] = (object)array('id' => $rec->id, 'productId' => $product4Task);
            }
        }

        if($rec->state == 'pending' && in_array($rec->brState ?? null, array('draft', 'waiting'))){
            if($Driver = cat_Products::getDriver($rec->productId)){
                $pData = $Driver->getProductionData($rec->productId);

                // Ако има планиращи действия
                if(is_array($pData['actions'] ?? null)){
                    $actionsWithNorms = isset($rec->assetId) ? planning_AssetResourcesNorms::getNormOptions($rec->assetId, array(), true) : array();
                    $addedPlannedActions = 0;

                    $now = dt::now();
                    foreach ($pData['actions'] as $actionId){
                        if(planning_ProductionTaskProducts::fetchField("#taskId = {$rec->id} AND #type = 'input' AND #productId = {$actionId}")) continue;

                        // Ако няма норма за планираното действие - ще се пропуска
                        if(!in_array($actionId, $actionsWithNorms)) continue;

                        // Ще се създава запис за планираното действие за влагане
                        $inputRec = (object)array('taskId' => $rec->id, 'productId' => $actionId, 'type' => 'input', 'quantityInPack' => 1, 'plannedQuantity' => 1, 'packagingId' => cat_Products::fetchField($actionId, 'measureId'), 'createdOn' => $now, 'modifiedBy' => core_Users::SYSTEM_USER, 'modifiedOn' => $now);
                        if($normRec = planning_AssetResources::getNormRec($rec->assetId, $actionId)){
                            $inputRec->indTime = $normRec->indTime;
                        }
                        planning_ProductionTaskProducts::save($inputRec);
                        $addedPlannedActions++;
                    }

                    if($addedPlannedActions){
                        core_Statuses::newStatus('Добавени са планираните действия за операцията|*!');
                    }
                }
            }
        }

        if (($rec->state ?? null) === 'rejected') {
            $mvc->reorderTasksByJobIds[$rec->originId] = $rec->originId;
        }


        // Копиране на параметрите на артикула към операцията
        if (is_array($rec->_params ?? null)) {
            cat_products_Params::saveParams($mvc, $rec);
        }
        if (!empty($rec->_targetTimesChanged)) {
            planning_TargetTimes::applyPackageChanges($rec);
            planning_TaskConstraints::calcTaskDuration($rec->id);
            $mvc->forceCalcTimes = true;
        }
        if (in_array($rec->state ?? null, array('closed', 'rejected'))) {
            planning_TargetTimes::updateNotification($rec->id);
        }
    }


    /**
     * Възстановяване на оттеглен документ
     *
     * @param core_Mvc $mvc
     * @param mixed    $res
     * @param int      $id
     */
    protected static function on_AfterRestore(core_Mvc $mvc, &$res, $id)
    {
        if (!$res) return;
        $rec = $mvc->fetchRec($id);
        if (empty($rec->originId)) return;
        $job = planning_Jobs::fetch(array("#containerId = '[#1#]'", $rec->originId));
        $templates = $job ? cat_Products::getDefaultProductionTasks($job, $job->quantity ?? 1) : array();
        $mvc->positionTask($rec, $templates, true);
    }


    /**
     * Връща файла, който се използва в документа
     *
     * @param object $rec
     * @return array
     */
    public function getLinkedFiles($rec)
    {
        $fhArr = array();
        $rec = $this->fetchRec($rec);
        if(!empty($rec->description)){
            $fhArr += fileman_RichTextPlg::getFiles($rec->description);
        }

        $productId = $rec->productId ?? null;
        if ($productId && ($Driver = cat_Products::getDriver($productId))) {
            $fhArr += $Driver->getLinkedFiles($productId);
        }

        // Спецификацията показва артикула от заданието, а productId е производственият етап.
        $originId = $rec->originId ?? null;
        if ($originId) {
            $jobProductId = planning_Jobs::fetchField(array("#containerId = '[#1#]'", $originId), 'productId');
            $JobDriver = $jobProductId ? cat_Products::getDriver($jobProductId) : null;
            if ($JobDriver && cls::existsMethod($JobDriver, 'getTaskSpecificationFiles')) {
                $fhArr += $JobDriver->getTaskSpecificationFiles($jobProductId);
            }
        }

        return $fhArr;
    }


    /**
     * Заявява еднократна оптимизация по събитие на свободните опашки на подадените ресурси.
     */
    public function requestAssetOptimization($assetIds, $commitAfter = false)
    {
        foreach ((array)$assetIds as $assetId) {
            $assetId = (int)$assetId;
            if (!$assetId) continue;
            if (!$commitAfter && !planning_TaskManualOrderPerAssets::getCommittedTaskId($assetId)) {
                planning_TaskManualOrderPerAssets::refreshCommittedTask($assetId);
            }
            $this->optimizeAssetIds[$assetId] = $assetId;
            if ($commitAfter) $this->commitAfterOptimizeAssetIds[$assetId] = $assetId;
            $this->forceCalcTimes = true;
        }
    }


    /**
     * При шътдаун на скрипта преизчислява наследените роли и ролите на потребителите
     */
    public static function on_Shutdown($mvc)
    {
        // Преподреждане на операциите в рамките на бутнатите задания
        if (countR($mvc->reorderTasksByJobIds)) {
            core_Debug::startTimer('REORDER_BY_JOB');
            foreach ($mvc->reorderTasksByJobIds as $originId) {
                $mvc->reorderTasksInJob($originId, true, $mvc->changedOrderSteps[$originId] ?? array());
                core_Statuses::newStatus('Преподредени са операциите в заданието|*!');
            }
            core_Debug::stopTimer('REORDER_BY_JOB');
        }

        if ($mvc->syncTaskOrderJobs) {
            $query = $mvc->getQuery();
            $query->in('originId', $mvc->syncTaskOrderJobs);
            $query->in('state', array('active', 'stopped', 'wakeup', 'pending'));
            $query->show('id');
            $ids = array_keys($query->fetchAll());
            if ($ids) planning_TaskConstraints::sync($ids);
        }

        if (countR($mvc->cacheAssetDataOnShutdown ?? null)) {
            core_Debug::startTimer('CACHE_ON_SHUTDOWN');
            foreach ($mvc->cacheAssetDataOnShutdown as $assetId) {
                $cacheData = array('assetId' => planning_AssetResources::fetch($assetId), 'tasks' => planning_AssetResources::getAssetTaskOptions($assetId, true));
                $originIds = arr::extractValuesFromArray($cacheData['tasks'], 'originId');

                $jQuery = planning_Jobs::getQuery();
                $jQuery->in('containerId', $originIds);
                while($jRec = $jQuery->fetch()){
                    $cacheData['jobs'][$jRec->containerId]['tasks'] = array();
                    $taskByJob = planning_Tasks::getTasksByJob($jRec->id, 'active,wakeup,closed,stopped,pending', false);
                    $i = 1;
                    foreach ($taskByJob as $jobTask){
                        $cacheData['jobs'][$jRec->containerId]['tasks'][$i] = $jobTask;
                        $i++;
                    }
                }

                core_Cache::set('planning_Tasks',"reorderAsset{$assetId}", $cacheData, 60);
            }
            core_Debug::stopTimer('CACHE_ON_SHUTDOWN');
        }

        core_Debug::startTimer('AFTER_SESSION_TASKS');

        // Рекалкулиране на времената на задачите, ако е указано
        if (!empty($mvc->forceCalcTimes)) {
            $mvc->recalcTaskTimes();

            if (is_array($mvc->reorderIdleBaseline)) {
                $newIdleTimes = static::getIdleSecondsByAsset();
                $idleChanges = static::getIdleChanges($mvc->reorderIdleBaseline, $newIdleTimes);
                $idleMessage = static::getIdleChangesMessage($idleChanges, 'Подредбата е записана.');
                $idleStatus = countR($idleChanges['increased']) ? 'warning' : 'notice';
                core_Statuses::newStatus($idleMessage, $idleStatus, null, 180);
                unset($mvc->reorderIdleBaseline);
            }
        }

        if (countR($mvc->recalcProducedDetailIndTime)) {
            foreach ($mvc->recalcProducedDetailIndTime as $rec) {
                planning_ProductionTaskDetails::recalcIndTime($rec->id, 'production', $rec->productId);
                core_Statuses::newStatus('Нормата е променена. Преизчислени са заработките на прогреса|*!');
            }
        }

        core_Debug::stopTimer('AFTER_SESSION_TASKS');
    }


    /**
     * Общото преизчисляване се изпълнява само веднъж в текущата заявка.
     */
    private function recalcTaskTimes()
    {
        $calcOptions = array(
            'optimizeAssetIds' => array_values($this->optimizeAssetIds),
            'commitAfterOptimizeAssetIds' => array_values($this->commitAfterOptimizeAssetIds),
        );
        cls::get('planning_AssetResources')->cron_RecalcTaskTimes($calcOptions);
        $this->forceCalcTimes = false;
    }


    /**
     * Връща приблизителната продължителност на престоите в работно време по ресурси от gapData.
     */
    private static function getIdleSecondsByAsset()
    {
        $result = array();
        $gap = max(1, (int)planning_Setup::get('MIN_TIME_FOR_GAP'));
        $query = static::getQuery();
        $query->where("#state IN ('active', 'pending', 'wakeup', 'stopped') AND #assetId IS NOT NULL AND #gapData IS NOT NULL");
        $query->show('assetId,gapData');
        while ($rec = $query->fetch()) {
            foreach ((array)$rec->gapData as $gapPart) {
                if (($gapPart['type'] ?? null) == 'idle') {
                    $result[$rec->assetId] = ($result[$rec->assetId] ?? 0) + max(1, (int)($gapPart['count'] ?? 1)) * $gap;
                }
            }
        }

        return $result;
    }


    /**
     * Изчислява същата квантувана продължителност на престоите в работно време за план в паметта.
     */
    private static function getIdleSecondsFromScheduledData($scheduledData, $now)
    {
        $result = array();
        $gap = max(1, (int)planning_Setup::get('MIN_TIME_FOR_GAP'));
        foreach ((array)$scheduledData->tasks as $assetId => $plannedTasks) {
            if (!isset($scheduledData->calendarIntervals[$assetId])) continue;

            $plannedTasks = array_values((array)$plannedTasks);
            usort($plannedTasks, function($a, $b) {
                $startA = strtotime($a->expectedTimeStart);
                $startB = strtotime($b->expectedTimeStart);
                if ($startA == $startB) return ($a->id < $b->id) ? -1 : 1;

                return ($startA < $startB) ? -1 : 1;
            });

            $previousEnd = $now;
            $Interval = $scheduledData->calendarIntervals[$assetId];
            foreach ($plannedTasks as $task) {
                if (empty($task->expectedTimeStart)
                    || $task->expectedTimeStart == planning_TaskConstraints::NOT_FOUND_DATE
                    || $task->expectedTimeStart == planning_TaskConstraints::NOT_PLANNABLE) {
                    continue;
                }

                $start = strtotime($previousEnd);
                $end = strtotime($task->expectedTimeStart);
                if ($start !== false && $end !== false && ($end - $start) > $gap) {
                    while ($start < $end) {
                        $next = min($start + $gap, $end);
                        $middle = dt::getMiddleDate($start, $next, false);
                        if (is_array($Interval->getByPoint($middle))) {
                            // gapData брои квантите, включително последния непълен квант.
                            $result[$assetId] = ($result[$assetId] ?? 0) + $gap;
                        }
                        $start = $next;
                    }
                }

                if (!empty($task->expectedTimeEnd)
                    && $task->expectedTimeEnd != planning_TaskConstraints::NOT_FOUND_DATE
                    && $task->expectedTimeEnd != planning_TaskConstraints::NOT_PLANNABLE) {
                    $previousEnd = max($previousEnd, $task->expectedTimeEnd);
                }
            }
        }

        return $result;
    }


    /**
     * Връща увеличенията и намаленията на престоя за всеки засегнат ресурс.
     */
    private static function getIdleChanges($before, $after)
    {
        $changes = array('increased' => array(), 'decreased' => array());
        $assetIds = array_unique(array_merge(array_keys((array)$before), array_keys((array)$after)));
        foreach ($assetIds as $assetId) {
            $difference = (int)($after[$assetId] ?? 0) - (int)($before[$assetId] ?? 0);
            if ($difference > 0) {
                $changes['increased'][$assetId] = $difference;
            } elseif ($difference < 0) {
                $changes['decreased'][$assetId] = abs($difference);
            }
        }
        arsort($changes['increased']);
        arsort($changes['decreased']);

        return $changes;
    }


    /**
     * Подготвя кратко потребителско обобщение на всички промени в престоите.
     */
    private static function getIdleChangesMessage($changes, $prefix)
    {
        $parts = array();
        $timeType = core_Type::getByName('time');
        foreach (array('increased' => 'Увеличени престои', 'decreased' => 'Намалени престои') as $type => $caption) {
            if (!countR($changes[$type])) continue;

            $resources = array();
            foreach ($changes[$type] as $assetId => $seconds) {
                $resources[] = planning_AssetResources::getTitleById($assetId) . ' — ' . $timeType->toVerbal($seconds);
            }
            $parts[] = $caption . ': ' . implode('; ', $resources);
        }

        return $prefix . ' ' . (count($parts) ? implode('. ', $parts) : 'Няма промяна в престоите по машините.');
    }


    /**
     * Подготвя структурирано и четимо сравнение на престоите за предварителния преглед на оптимизацията.
     */
    private static function getIdleChangesReport($before, $after, $changes)
    {
        $result = array();
        foreach (array('increased' => 1, 'decreased' => -1) as $type => $direction) {
            foreach ((array)($changes[$type] ?? array()) as $assetId => $difference) {
                $beforeSeconds = max(0, (int)($before[$assetId] ?? 0));
                $afterSeconds = max(0, (int)($after[$assetId] ?? 0));
                $signedDifference = $direction * (int)$difference;
                $verbalDifference = static::getPlanningReportTimeVerbal(abs($signedDifference));

                $result[] = array(
                    'assetId' => (int)$assetId,
                    'assetTitle' => planning_AssetResources::getTitleById($assetId),
                    'before' => static::getPlanningReportTimeVerbal($beforeSeconds),
                    'after' => static::getPlanningReportTimeVerbal($afterSeconds),
                    'change' => ($signedDifference > 0 ? '+' : '−') . $verbalDifference,
                    'changeSeconds' => $signedDifference,
                );
            }
        }

        return $result;
    }


    /**
     * Връща общото увеличение, намаление и нетна промяна на престоя за дадено сравнение.
     */
    private static function getIdleChangesTotals($changes)
    {
        $increasedSeconds = array_sum((array)($changes['increased'] ?? array()));
        $decreasedSeconds = array_sum((array)($changes['decreased'] ?? array()));
        $netSeconds = $increasedSeconds - $decreasedSeconds;

        return array(
            'increased' => static::getPlanningReportTimeVerbal($increasedSeconds),
            'increasedSeconds' => $increasedSeconds,
            'decreased' => static::getPlanningReportTimeVerbal($decreasedSeconds),
            'decreasedSeconds' => $decreasedSeconds,
            'net' => ($netSeconds > 0 ? '+' : ($netSeconds < 0 ? '−' : '')) . static::getPlanningReportTimeVerbal(abs($netSeconds)),
            'netSeconds' => $netSeconds,
        );
    }


    /**
     * Форматира прогнозна продължителност за отчетите на подреждането без секунди.
     */
    private static function getPlanningReportTimeVerbal($seconds)
    {
        $roundedSeconds = (int)round(max(0, (int)$seconds) / 60) * 60;
        if (!$roundedSeconds) return '0 мин.';

        return core_Type::getByName('time')->toVerbal($roundedSeconds);
    }


    /**
     * Преизчислява току-що записана ръчна подредба и връща структурирания отчет за престоите,
     * докато потребителят още е в екрана за подреждане. Преди същото изчисление се изпълняваше
     * по-късно в on_Shutdown и можеше да се покаже само като дълго стандартно статус съобщение.
     */
    private function recalcReorderedTasksAndGetReport()
    {
        $before = is_array($this->reorderIdleBaseline) ? $this->reorderIdleBaseline : array();
        $this->recalcTaskTimes();

        $after = static::getIdleSecondsByAsset();
        $changes = static::getIdleChanges($before, $after);
        unset($this->reorderIdleBaseline);

        return array(
            'idleChanges' => static::getIdleChangesReport($before, $after, $changes),
            'idleTotals' => static::getIdleChangesTotals($changes),
            'hasIdleIncrease' => countR($changes['increased']) > 0,
            'hasNetIdleIncrease' => array_sum($changes['increased']) > array_sum($changes['decreased']),
        );
    }


    /**
     * Изчислява един кандидат за план без странични ефекти и връща реда и показателите му за качество.
     */
    private static function calculateOptimizationCandidate($tasks, $previousTasks, $now, $assetId, $order, $packageLinks, $anchorLinks, $requiredLinks, $forceRegroup = false, $committedTaskIdOverride = false)
    {
        $candidateTasks = array();
        foreach ($tasks as $taskId => $task) $candidateTasks[$taskId] = clone $task;

        $options = array(
            'manualOrderOverrides' => array($assetId => array_values($order)),
            'packageLinkOverrides' => array($assetId => $packageLinks),
            'anchorLinkOverrides' => array($assetId => $anchorLinks),
        );
        if ($forceRegroup) {
            $options['optimizeAssetIds'] = array($assetId);
            $options['regroupAssetIds'] = array($assetId);
        }
        if ($committedTaskIdOverride !== false) {
            $options['committedTaskIdOverrides'] = array($assetId => $committedTaskIdOverride);
        }

        $scheduledData = planning_TaskConstraints::calcScheduledTimes($candidateTasks, $previousTasks, $now, $options);
        $linkCandidates = planning_TaskConstraints::mergeRequiredPackageLinks($requiredLinks, $packageLinks);
        $linkCandidates = planning_TaskConstraints::mergeRequiredPackageLinks(
            $linkCandidates,
            $scheduledData->assets[$assetId]->packageLinks ?? array()
        );
        $anchorCandidates = planning_TaskManualOrderPerAssets::sanitizeAnchorLinks(
            $order,
            $scheduledData->assets[$assetId]->anchorLinks ?? $anchorLinks,
            $linkCandidates
        );
        $positionCandidates = planning_TaskConstraints::mergeRequiredPackageLinks($linkCandidates, $anchorCandidates);
        $plannedTasks = array_values((array)($scheduledData->tasks[$assetId] ?? array()));
        usort($plannedTasks, function($a, $b) {
            $startA = strtotime($a->expectedTimeStart);
            $startB = strtotime($b->expectedTimeStart);
            if ($startA == $startB) return ($a->id < $b->id) ? -1 : 1;

            return ($startA < $startB) ? -1 : 1;
        });

        $plannedTasksById = array();
        foreach ($plannedTasks as $task) $plannedTasksById[$task->id] = $task;
        $plannedTasksById = planning_TaskConstraints::applyPackageLinksOrder($plannedTasksById, $positionCandidates);
        $candidateOrder = array_values(array_map('intval', array_keys($plannedTasksById)));
        $includedTaskIds = array_fill_keys($candidateOrder, true);
        foreach ((array)$order as $taskId) {
            $taskId = (int)$taskId;
            if (!isset($includedTaskIds[$taskId]) && isset($tasks[$taskId]) && $tasks[$taskId]->assetId == $assetId) {
                $candidateOrder[] = $taskId;
                $includedTaskIds[$taskId] = true;
            }
        }
        $candidateOrderObjects = array();
        foreach ($candidateOrder as $taskId) $candidateOrderObjects[$taskId] = $tasks[$taskId] ?? (object)array('id' => $taskId);
        $candidateOrderObjects = planning_TaskConstraints::applyPackageLinksOrder($candidateOrderObjects, $positionCandidates);
        $candidateOrder = array_values(array_map('intval', array_keys($candidateOrderObjects)));
        $candidateLinks = planning_TaskManualOrderPerAssets::sanitizePackageLinks($candidateOrder, $linkCandidates);
        $candidateAnchorLinks = planning_TaskManualOrderPerAssets::sanitizeAnchorLinks($candidateOrder, $anchorCandidates, $candidateLinks);

        return (object)array(
            'order' => $candidateOrder,
            'packageLinks' => $candidateLinks,
            'anchorLinks' => $candidateAnchorLinks,
            'scheduledData' => $scheduledData,
            'metrics' => static::getOptimizationMetrics($scheduledData, $now, $tasks, $assetId),
        );
    }


    /**
     * Представя действително записаните планови времена във формата на изчислен план
     *
     * Така колоната „Преди“ в предварителния отчет измерва текущия видим график,
     * вместо да го симулира отново и евентуално да получи различен резултат.
     *
     * @param array $tasksById
     * @param object $templateData
     * @return object
     */
    private static function getStoredScheduledData($tasksById, $templateData)
    {
        $scheduledData = (object)array(
            'tasks' => array(),
            'notPlanned' => array(),
            'assets' => $templateData->assets ?? array(),
            'intervals' => $templateData->intervals ?? array(),
            'calendarIntervals' => $templateData->calendarIntervals ?? array(),
        );
        foreach ((array)$tasksById as $taskId => $task) {
            $hasValidStart = !empty($task->expectedTimeStart)
                && $task->expectedTimeStart != planning_TaskConstraints::NOT_FOUND_DATE
                && $task->expectedTimeStart != planning_TaskConstraints::NOT_PLANNABLE
                && strtotime($task->expectedTimeStart) !== false;
            $hasValidEnd = !empty($task->expectedTimeEnd)
                && $task->expectedTimeEnd != planning_TaskConstraints::NOT_FOUND_DATE
                && $task->expectedTimeEnd != planning_TaskConstraints::NOT_PLANNABLE
                && strtotime($task->expectedTimeEnd) !== false;
            if (!$hasValidStart || !$hasValidEnd || empty($task->assetId)) {
                $scheduledData->notPlanned[$taskId] = $task;
                continue;
            }

            $scheduledData->tasks[$task->assetId][$taskId] = clone $task;
        }

        return $scheduledData;
    }


    /**
     * Проверява дали подадената форма описва точно текущо записаната подредба
     *
     * @param array $baselineOrder
     * @param array $baselineLinks
     * @param array $baselineAnchorLinks
     * @param array $submittedOrder
     * @param array $submittedLinks
     * @param array $submittedAnchorLinks
     * @param array $manualTimes
     * @return bool
     */
    private static function isUnchangedManualOrderPreview($baselineOrder, $baselineLinks, $baselineAnchorLinks, $submittedOrder, $submittedLinks, $submittedAnchorLinks, $manualTimes)
    {
        $normalizeOrder = function($order) {
            return array_values(array_map('intval', (array)$order));
        };
        $normalizeLinks = function($links) {
            $result = array();
            foreach ((array)$links as $taskId => $previousTaskId) {
                $result[(int)$taskId] = (int)$previousTaskId;
            }
            ksort($result, SORT_NUMERIC);

            return $result;
        };
        $hasManualTimes = countR($manualTimes['expectedTimeStart'] ?? array())
            || countR($manualTimes['expectedTimeEnd'] ?? array());

        return !$hasManualTimes
            && $normalizeOrder($baselineOrder) === $normalizeOrder($submittedOrder)
            && $normalizeLinks($baselineLinks) === $normalizeLinks($submittedLinks)
            && $normalizeLinks($baselineAnchorLinks) === $normalizeLinks($submittedAnchorLinks);
    }


    /**
     * Измерва общия резултат на един кандидат за план.
     */
    private static function getOptimizationMetrics($scheduledData, $now, $tasksById, $targetAssetId = null)
    {
        $nowTimestamp = strtotime($now);
        $latestEnd = $nowTimestamp;
        $latestTaskId = $latestAssetId = null;
        $latestEndDate = null;
        $targetLatestEnd = $nowTimestamp;
        $targetLatestTaskId = null;
        $targetLatestEndDate = null;
        $totalCompletionSeconds = 0;
        $totalTardinessSeconds = 0;
        $lateJobs = 0;
        $missingJobCompletions = 0;
        $overlapCount = 0;
        $targetConflictCount = 0;
        $plannedEndsByTaskId = array();
        $storedEndsByTaskId = array();
        foreach ((array)$scheduledData->tasks as $assetId => $plannedTasks) {
            $assetIntervals = array();
            foreach ((array)$plannedTasks as $task) {
                if (!empty($task->targetStartConflict)) $targetConflictCount++;
                if (empty($task->expectedTimeEnd)
                    || $task->expectedTimeEnd == planning_TaskConstraints::NOT_FOUND_DATE
                    || $task->expectedTimeEnd == planning_TaskConstraints::NOT_PLANNABLE) {
                    continue;
                }

                $endTimestamp = strtotime($task->expectedTimeEnd);
                if ($endTimestamp === false) continue;

                $startTimestamp = !empty($task->expectedTimeStart) ? strtotime($task->expectedTimeStart) : false;
                if ($startTimestamp !== false) {
                    $assetIntervals[] = array($startTimestamp, $endTimestamp);
                }
                $plannedEndsByTaskId[$task->id] = $endTimestamp;

                if ($endTimestamp > $latestEnd) {
                    $latestEnd = $endTimestamp;
                    $latestTaskId = (int)$task->id;
                    $latestAssetId = (int)$assetId;
                    $latestEndDate = $task->expectedTimeEnd;
                }
                if (isset($targetAssetId) && $assetId == $targetAssetId && $endTimestamp > $targetLatestEnd) {
                    $targetLatestEnd = $endTimestamp;
                    $targetLatestTaskId = (int)$task->id;
                    $targetLatestEndDate = $task->expectedTimeEnd;
                }
            }

            usort($assetIntervals, function($a, $b) {
                return ($a[0] < $b[0]) ? -1 : (($a[0] > $b[0]) ? 1 : 0);
            });
            $previousEnd = null;
            foreach ($assetIntervals as $interval) {
                if (isset($previousEnd) && $interval[0] < $previousEnd) $overlapCount++;
                $previousEnd = isset($previousEnd) ? max($previousEnd, $interval[1]) : $interval[1];
            }
        }

        // Започнатите операции са резервирани от планировчика и може да не бъдат върнати
        // сред новопланираните операции. Записаният им край продължава да участва при
        // приключването на заданието и в общия хоризонт/хоризонта на ресурса; иначе
        // закъсняло задание може да изчезне от оценката.
        foreach ((array)$tasksById as $task) {
            if (empty($task->expectedTimeEnd)
                || $task->expectedTimeEnd == planning_TaskConstraints::NOT_FOUND_DATE
                || $task->expectedTimeEnd == planning_TaskConstraints::NOT_PLANNABLE) {
                continue;
            }

            $endTimestamp = strtotime($task->expectedTimeEnd);
            if ($endTimestamp === false) continue;

            $storedEndsByTaskId[$task->id] = $endTimestamp;
            if (isset($plannedEndsByTaskId[$task->id])) continue;

            // Запазваме последния известен хоризонт като консервативна резервна стойност,
            // дори когато предложената подредба не може да изчисли операцията. Липсващият
            // край се отчита отделно и прави кандидата за оптимизация небезопасен.
            if ($endTimestamp > $latestEnd) {
                $latestEnd = $endTimestamp;
                $latestTaskId = (int)$task->id;
                $latestAssetId = (int)$task->assetId;
                $latestEndDate = $task->expectedTimeEnd;
            }
            if (isset($targetAssetId) && $task->assetId == $targetAssetId && $endTimestamp > $targetLatestEnd) {
                $targetLatestEnd = $endTimestamp;
                $targetLatestTaskId = (int)$task->id;
                $targetLatestEndDate = $task->expectedTimeEnd;
            }

            if (empty($task->actualStart) || $task->state == 'stopped') continue;

            $plannedEndsByTaskId[$task->id] = $endTimestamp;
        }

        // Заданието закъснява само когато последната му оставаща технологична операция
        // завършва след падежа. Броенето на всяка операция умножаваше едно и също
        // закъснение на заданието и правеше практически всяко полезно локално
        // преподреждане по-лошо по някой от показателите.
        $lastTaskByJob = array();
        foreach ((array)$tasksById as $task) {
            if (empty($task->originId)) continue;

            $jobId = (int)$task->originId;
            $saoOrder = isset($task->saoOrder) ? (double)$task->saoOrder : 0;
            if (!isset($lastTaskByJob[$jobId])
                || $saoOrder > $lastTaskByJob[$jobId]['saoOrder']
                || ($saoOrder == $lastTaskByJob[$jobId]['saoOrder'] && $task->id > $lastTaskByJob[$jobId]['taskId'])) {
                $lastTaskByJob[$jobId] = array(
                    'taskId' => (int)$task->id,
                    'saoOrder' => $saoOrder,
                    'dueDate' => $task->dueDate ?? null,
                );
            }
        }
        foreach ($lastTaskByJob as $lastTask) {
            $endTimestamp = null;
            if (!isset($plannedEndsByTaskId[$lastTask['taskId']])) {
                $missingJobCompletions++;
                if (isset($storedEndsByTaskId[$lastTask['taskId']])) {
                    $endTimestamp = $storedEndsByTaskId[$lastTask['taskId']];
                }
            } else {
                $endTimestamp = $plannedEndsByTaskId[$lastTask['taskId']];
            }

            // Непланирана последна операция не трябва да премахва вече закъсняло задание
            // от отчета. Когато липсва дори предишният записан край, отчитаме закъснението
            // до „сега“ като минимално известно и показваме липсващия край отделно.
            if (!isset($endTimestamp)) {
                if (empty($lastTask['dueDate'])) continue;

                $dueDate = $lastTask['dueDate'];
                if (strlen($dueDate) <= 10) $dueDate .= ' 23:59:59';
                $dueTimestamp = strtotime($dueDate);
                if ($dueTimestamp === false || $nowTimestamp <= $dueTimestamp) continue;

                $lateJobs++;
                $totalTardinessSeconds += $nowTimestamp - $dueTimestamp;
                continue;
            }

            $totalCompletionSeconds += max(0, $endTimestamp - $nowTimestamp);
            if (empty($lastTask['dueDate'])) continue;

            $dueDate = $lastTask['dueDate'];
            if (strlen($dueDate) <= 10) $dueDate .= ' 23:59:59';
            $dueTimestamp = strtotime($dueDate);
            if ($dueTimestamp === false || $endTimestamp <= $dueTimestamp) continue;

            $lateJobs++;
            $totalTardinessSeconds += $endTimestamp - $dueTimestamp;
        }

        $idleByAsset = static::getIdleSecondsFromScheduledData($scheduledData, $now);

        return array(
            'notPlanned' => countR($scheduledData->notPlanned ?? array()),
            'missingJobCompletions' => $missingJobCompletions,
            'overlapCount' => $overlapCount,
            'targetConflictCount' => $targetConflictCount,
            'lateJobs' => $lateJobs,
            'tardinessSeconds' => $totalTardinessSeconds,
            'makespanSeconds' => max(0, $latestEnd - $nowTimestamp),
            'makespanTaskId' => $latestTaskId,
            'makespanAssetId' => $latestAssetId,
            'makespanEnd' => $latestEndDate,
            'targetAssetId' => isset($targetAssetId) ? (int)$targetAssetId : null,
            'targetMakespanSeconds' => max(0, $targetLatestEnd - $nowTimestamp),
            'targetMakespanTaskId' => $targetLatestTaskId,
            'targetMakespanEnd' => $targetLatestEndDate,
            'completionSeconds' => $totalCompletionSeconds,
            'idleSeconds' => array_sum($idleByAsset),
            'idleByAsset' => $idleByAsset,
        );
    }


    /**
     * Връща стабилния ред на операциите според вече изчисленото им начало.
     */
    private static function getChronologicalTaskOrder($tasks)
    {
        $tasks = (array)$tasks;
        uasort($tasks, function($a, $b) {
            $startA = !empty($a->expectedTimeStart) ? strtotime($a->expectedTimeStart) : false;
            $startB = !empty($b->expectedTimeStart) ? strtotime($b->expectedTimeStart) : false;
            $startA = ($startA === false) ? PHP_INT_MAX : $startA;
            $startB = ($startB === false) ? PHP_INT_MAX : $startB;
            if ($startA != $startB) return ($startA < $startB) ? -1 : 1;

            $orderA = isset($a->orderByAssetId) ? (int)$a->orderByAssetId : PHP_INT_MAX;
            $orderB = isset($b->orderByAssetId) ? (int)$b->orderByAssetId : PHP_INT_MAX;
            if ($orderA != $orderB) return ($orderA < $orderB) ? -1 : 1;

            if ($a->id == $b->id) return 0;

            return ($a->id < $b->id) ? -1 : 1;
        });

        return array_values(array_map('intval', array_keys($tasks)));
    }


    /**
     * Измерва разликата между предложената подредба и вече изчисления хронологичен ред.
     */
    private static function getOptimizationOrderDistance($order, $referenceOrder)
    {
        $referencePositions = array();
        foreach ((array)$referenceOrder as $position => $taskId) {
            $referencePositions[(int)$taskId] = (int)$position;
        }

        $distance = 0;
        $unknownPosition = count($referencePositions);
        foreach ((array)$order as $position => $taskId) {
            $taskId = (int)$taskId;
            $referencePosition = isset($referencePositions[$taskId])
                ? $referencePositions[$taskId]
                : $unknownPosition++;
            $distance += abs((int)$position - $referencePosition);
        }

        return $distance;
    }


    /**
     * Предложеният кандидат не трябва да подобрява една основна производствена цел за сметка
     * на друга: възможността за планиране, застъпванията, закъснелите задания, общото им
     * закъснение, престоят на машините и хоризонтът на приключване не може да се влошават.
     */
    private static function isOptimizationImprovement($candidate, $reference)
    {
        $hasPrimaryImprovement = false;
        foreach (array('notPlanned', 'missingJobCompletions', 'overlapCount', 'targetConflictCount', 'lateJobs', 'tardinessSeconds', 'idleSeconds', 'makespanSeconds', 'targetMakespanSeconds') as $metric) {
            if ($candidate[$metric] > $reference[$metric]) return false;
            if ($candidate[$metric] < $reference[$metric]) $hasPrimaryImprovement = true;
        }
        if ($hasPrimaryImprovement) return true;

        foreach (array('completionSeconds') as $metric) {
            if ($candidate[$metric] == $reference[$metric]) continue;

            return $candidate[$metric] < $reference[$metric];
        }

        if (isset($candidate['orderDistance'], $reference['orderDistance'])
            && $candidate['orderDistance'] != $reference['orderDistance']) {
            return $candidate['orderDistance'] < $reference['orderDistance'];
        }

        return false;
    }


    /**
     * Проверява дали кандидатът е безопасен за използване като междинна точка на търсенето.
     */
    private static function isOptimizationCandidateSafe($candidate, $reference)
    {
        return $candidate['notPlanned'] <= $reference['notPlanned']
            && $candidate['missingJobCompletions'] <= $reference['missingJobCompletions']
            && $candidate['overlapCount'] <= $reference['overlapCount']
            && ($candidate['targetConflictCount'] ?? 0) <= ($reference['targetConflictCount'] ?? 0);
    }


    /**
     * Стабилен приоритет за ограничения фронт на търсене при оптимизацията.
     */
    private static function compareOptimizationMetrics($a, $b)
    {
        foreach (array('notPlanned', 'missingJobCompletions', 'overlapCount', 'targetConflictCount', 'lateJobs', 'tardinessSeconds', 'idleSeconds', 'makespanSeconds', 'targetMakespanSeconds', 'completionSeconds', 'orderDistance') as $metric) {
            if (!isset($a[$metric]) || !isset($b[$metric])) continue;
            if ($a[$metric] == $b[$metric]) continue;

            return ($a[$metric] < $b[$metric]) ? -1 : 1;
        }

        return 0;
    }


    /**
     * Разделя подредбата на неделими пакети и самостоятелни операции.
     */
    private static function getOptimizationBlocks($order, $packageLinks, $tasksById)
    {
        $blocks = array();
        foreach ((array)$order as $taskId) {
            $taskId = (int)$taskId;
            if (!isset($tasksById[$taskId])) continue;

            $lastIndex = count($blocks) - 1;
            if ($lastIndex >= 0 && isset($packageLinks[$taskId])
                && (int)$packageLinks[$taskId] == $blocks[$lastIndex]['tailId']) {
                $blocks[$lastIndex]['taskIds'][] = $taskId;
                $blocks[$lastIndex]['tailId'] = $taskId;
                if (!empty($tasksById[$taskId]->actualStart) && $tasksById[$taskId]->state != 'stopped') {
                    $blocks[$lastIndex]['movable'] = false;
                }
                continue;
            }

            $blocks[] = array(
                'taskIds' => array($taskId),
                'tailId' => $taskId,
                'movable' => empty($tasksById[$taskId]->actualStart) || $tasksById[$taskId]->state == 'stopped',
            );
        }

        return $blocks;
    }


    /**
     * Преобразува блоковете от пакети обратно в подредба от операции.
     */
    private static function flattenOptimizationBlocks($blocks)
    {
        $result = array();
        foreach ($blocks as $block) {
            foreach ($block['taskIds'] as $taskId) $result[] = (int)$taskId;
        }

        return $result;
    }


    /**
     * Генерира детерминирани близки подредби с приоритет на операциите след най-големите прекъсвания.
     */
    private static function getOptimizationNeighbourOrders($candidate, $tasksById, $assetId, $now, $limit = 12, $knownOrderHashes = array())
    {
        // Пакетните връзки са твърди и образуват неделими блокове. Позиционните
        // котви са предпочитание на потребителя за конкретно място и оптимизаторът
        // може да предложи преместването им, без да нарушава самите пакети.
        $blocks = static::getOptimizationBlocks($candidate->order, $candidate->packageLinks, $tasksById);
        if (count($blocks) < 2) return array();

        $limit = max(1, (int)$limit);

        $blockByTask = array();
        foreach ($blocks as $index => $block) {
            foreach ($block['taskIds'] as $taskId) $blockByTask[$taskId] = $index;
        }

        $gapTargets = array();
        $plannedTasks = array_values((array)($candidate->scheduledData->tasks[$assetId] ?? array()));
        usort($plannedTasks, function($a, $b) {
            return strcmp($a->expectedTimeStart, $b->expectedTimeStart);
        });
        $previousEnd = strtotime($now);
        $minGap = max(1, (int)planning_Setup::get('MIN_TIME_FOR_GAP'));
        foreach ($plannedTasks as $task) {
            if (empty($task->expectedTimeStart) || empty($task->expectedTimeEnd)
                || $task->expectedTimeStart >= planning_TaskConstraints::NOT_FOUND_DATE) {
                continue;
            }

            $start = strtotime($task->expectedTimeStart);
            $end = strtotime($task->expectedTimeEnd);
            if ($start !== false && ($start - $previousEnd) > $minGap && isset($blockByTask[$task->id])) {
                $blockIndex = $blockByTask[$task->id];
                $gapTargets[$blockIndex] = max($gapTargets[$blockIndex] ?? 0, $start - $previousEnd);
            }
            if ($end !== false) $previousEnd = max($previousEnd, $end);
        }
        arsort($gapTargets);

        $result = array();
        $seen = (array)$knownOrderHashes;
        $appendOrder = function($candidateBlocks) use (&$result, &$seen) {
            $order = static::flattenOptimizationBlocks($candidateBlocks);
            $hash = implode(',', $order);
            if (isset($seen[$hash])) return;

            $seen[$hash] = true;
            $result[] = $order;
        };
        foreach ($gapTargets as $targetIndex => $gapSeconds) {
            $lastSourceIndex = count($blocks) - 1;
            for ($sourceIndex = $targetIndex + 1; $sourceIndex <= $lastSourceIndex; $sourceIndex++) {
                $canMove = true;
                for ($checkIndex = $targetIndex; $checkIndex <= $sourceIndex; $checkIndex++) {
                    if (!$blocks[$checkIndex]['movable']) {
                        $canMove = false;
                        break;
                    }
                }
                if (!$canMove) continue;

                $newBlocks = $blocks;
                $movedBlock = array_splice($newBlocks, $sourceIndex, 1);
                array_splice($newBlocks, $targetIndex, 0, $movedBlock);
                $appendOrder($newBlocks);
                if (count($result) >= $limit) return $result;
            }
        }

        // Изследваме все по-далечни премествания на блокове, докато не се пресича започнат блок.
        $blockCount = count($blocks);
        for ($distance = 1; $distance < $blockCount && count($result) < $limit; $distance++) {
            for ($sourceIndex = 0; $sourceIndex < $blockCount && count($result) < $limit; $sourceIndex++) {
                foreach (array($sourceIndex - $distance, $sourceIndex + $distance) as $targetIndex) {
                    if ($targetIndex < 0 || $targetIndex >= $blockCount || $targetIndex == $sourceIndex) continue;

                    $canMove = true;
                    $firstIndex = min($sourceIndex, $targetIndex);
                    $lastIndex = max($sourceIndex, $targetIndex);
                    for ($checkIndex = $firstIndex; $checkIndex <= $lastIndex; $checkIndex++) {
                        if (!$blocks[$checkIndex]['movable']) {
                            $canMove = false;
                            break;
                        }
                    }
                    if (!$canMove) continue;

                    $newBlocks = $blocks;
                    $movedBlock = array_splice($newBlocks, $sourceIndex, 1);
                    array_splice($newBlocks, $targetIndex, 0, $movedBlock);
                    $appendOrder($newBlocks);
                    if (count($result) >= $limit) return $result;
                }
            }
        }

        return $result;
    }


    /**
     * Вербално сравнение на общия хоризонт за приключване преди и след оптимизацията.
     */
    private static function getOptimizationMetricsReport($before, $after)
    {
        $reportedAfter = $after;
        $hasNewMissingJobCompletions = (int)($after['missingJobCompletions'] ?? 0)
            > (int)($before['missingJobCompletions'] ?? 0);
        if ($hasNewMissingJobCompletions) {
            // Частично изчислен кандидат не може да докаже подобрение на показател,
            // зависещ от липсващ край на задание. Запазваме базовата стойност като
            // консервативна долна граница и показваме непълните задания отделно.
            foreach (array('lateJobs', 'tardinessSeconds', 'makespanSeconds', 'targetMakespanSeconds', 'completionSeconds') as $metric) {
                $reportedAfter[$metric] = max(
                    (int)($reportedAfter[$metric] ?? 0),
                    (int)($before[$metric] ?? 0)
                );
            }
        }

        $difference = (int)$reportedAfter['makespanSeconds'] - (int)$before['makespanSeconds'];
        $targetDifference = (int)($reportedAfter['targetMakespanSeconds'] ?? 0) - (int)($before['targetMakespanSeconds'] ?? 0);
        $tardinessDifference = (int)($reportedAfter['tardinessSeconds'] ?? 0) - (int)($before['tardinessSeconds'] ?? 0);
        $missingJobCompletionsDifference = (int)($after['missingJobCompletions'] ?? 0)
            - (int)($before['missingJobCompletions'] ?? 0);
        $targetAssetId = (int)($after['targetAssetId'] ?? $before['targetAssetId'] ?? 0);
        $latestTaskId = (int)($after['makespanTaskId'] ?? 0);
        $latestAssetId = (int)($after['makespanAssetId'] ?? 0);
        $improved = array();
        $captions = array(
            'notPlanned' => 'непланирани операции',
            'missingJobCompletions' => 'задания без изчислен край',
            'overlapCount' => 'застъпвания на една машина',
            'targetConflictCount' => 'неизпълними целеви начала',
            'lateJobs' => 'закъснели задания',
            'tardinessSeconds' => 'общо закъснение на заданията',
            'idleSeconds' => 'общ престой',
            'makespanSeconds' => 'край на целия план',
            'completionSeconds' => 'сумарно време до приключване',
            'orderDistance' => 'съответствие с изчисления хронологичен ред',
        );
        foreach ($captions as $metric => $caption) {
            if (!isset($reportedAfter[$metric]) || !isset($before[$metric])) continue;
            if ($reportedAfter[$metric] < $before[$metric]) $improved[] = $caption;
        }

        return array(
            'before' => static::getPlanningReportTimeVerbal($before['makespanSeconds']),
            'after' => static::getPlanningReportTimeVerbal($reportedAfter['makespanSeconds']),
            'change' => ($difference > 0 ? '+' : ($difference < 0 ? '−' : '')) . static::getPlanningReportTimeVerbal(abs($difference)),
            'changeSeconds' => $difference,
            'targetBefore' => static::getPlanningReportTimeVerbal((int)($before['targetMakespanSeconds'] ?? 0)),
            'targetAfter' => static::getPlanningReportTimeVerbal((int)($reportedAfter['targetMakespanSeconds'] ?? 0)),
            'targetChange' => ($targetDifference > 0 ? '+' : ($targetDifference < 0 ? '−' : '')) . static::getPlanningReportTimeVerbal(abs($targetDifference)),
            'targetChangeSeconds' => $targetDifference,
            'targetAssetTitle' => $targetAssetId ? planning_AssetResources::getTitleById($targetAssetId) : '',
            'targetEnd' => !empty($after['targetMakespanEnd']) ? dt::mysql2verbal($after['targetMakespanEnd'], 'd.m.Y H:i') : '',
            'targetLastTask' => !empty($after['targetMakespanTaskId']) ? ($after['targetMakespanTaskId'] < 0 ? 'Новата операция' : '#Opr' . (int)$after['targetMakespanTaskId']) : '',
            'globalEnd' => !empty($after['makespanEnd']) ? dt::mysql2verbal($after['makespanEnd'], 'd.m.Y H:i') : '',
            'globalLastTask' => $latestTaskId ? ($latestTaskId < 0 ? 'Новата операция' : "#Opr{$latestTaskId}") : '',
            'globalLastAssetTitle' => $latestAssetId ? planning_AssetResources::getTitleById($latestAssetId) : '',
            'improved' => implode(', ', $improved),
            'missingJobCompletionsBefore' => (int)($before['missingJobCompletions'] ?? 0),
            'missingJobCompletionsAfter' => (int)($after['missingJobCompletions'] ?? 0),
            'missingJobCompletionsChange' => $missingJobCompletionsDifference,
            'lateJobsBefore' => (int)($before['lateJobs'] ?? 0),
            'lateJobsAfter' => (int)($reportedAfter['lateJobs'] ?? 0),
            'tardinessBefore' => static::getPlanningReportTimeVerbal((int)($before['tardinessSeconds'] ?? 0)),
            'tardinessAfter' => static::getPlanningReportTimeVerbal((int)($reportedAfter['tardinessSeconds'] ?? 0)),
            'tardinessChange' => ($tardinessDifference > 0 ? '+' : ($tardinessDifference < 0 ? '−' : '')) . static::getPlanningReportTimeVerbal(abs($tardinessDifference)),
            'tardinessChangeSeconds' => $tardinessDifference,
            'idleBefore' => static::getPlanningReportTimeVerbal((int)($before['idleSeconds'] ?? 0)),
            'idleAfter' => static::getPlanningReportTimeVerbal((int)($after['idleSeconds'] ?? 0)),
            'idleChangeSeconds' => (int)($after['idleSeconds'] ?? 0) - (int)($before['idleSeconds'] ?? 0),
        );
    }


    /**
     * Изчислява отражението на подадена ръчна подредба, без да променя постоянните данни.
     */
    private static function getManualOrderPreviewReport($assetId, $submittedOrder, $submittedLinks, $submittedAnchorLinks, $manualTimes)
    {
        $tasks = planning_TaskConstraints::getDefaultArr(
            null,
            'actualStart,timeStart,expectedTimeStart,expectedTimeEnd,calcedCurrentDuration,assetId,dueDate,state,modifiedOn,originId,saoOrder,productId,jobProductId,folderId,orderByAssetId'
        );
        core_App::setTimeLimit(countR($tasks) * 0.6, false, 120);

        $tasksById = $targetTasks = array();
        foreach ($tasks as $task) {
            $tasksById[$task->id] = $task;
            if ($task->assetId == $assetId) $targetTasks[$task->id] = $task;
        }

        $requiredLinks = planning_TaskConstraints::getSameResourceJobPackageLinks($tasksById, $assetId);
        $manualRec = planning_TaskManualOrderPerAssets::fetch(
            "#assetId = {$assetId}",
            'data,packageLinks,anchorLinks'
        );
        // Сравняваме с началното състояние на самата форма: хронологичния ред по
        // изчислено начало, след като задължителните технологични пакети са събрани.
        // Записаният ръчен ред може вече да се различава от видимия след преизчисление.
        $chronologicalOrder = static::getChronologicalTaskOrder($targetTasks);
        $baselineOrderObjects = array();
        foreach ($chronologicalOrder as $taskId) {
            if (isset($targetTasks[$taskId])) $baselineOrderObjects[$taskId] = $targetTasks[$taskId];
        }
        $baselineOrderObjects = planning_TaskConstraints::applyPackageLinksOrder($baselineOrderObjects, $requiredLinks);
        $baselineOrder = array_values(array_map('intval', array_keys($baselineOrderObjects)));
        $baselineLinks = planning_TaskConstraints::mergeRequiredPackageLinks(
            $requiredLinks,
            is_object($manualRec) ? (array)($manualRec->packageLinks ?? array()) : array()
        );
        $baselineLinks = planning_TaskManualOrderPerAssets::sanitizePackageLinks($baselineOrder, $baselineLinks);
        $baselineAnchorLinks = planning_TaskManualOrderPerAssets::sanitizeAnchorLinks(
            $baselineOrder,
            is_object($manualRec) ? (array)($manualRec->anchorLinks ?? array()) : array(),
            $baselineLinks
        );

        $previousTasks = array();
        $constraintQuery = planning_TaskConstraints::getQuery();
        $constraintQuery->where("#type = 'prevId'");
        $constraintQuery->show('taskId,previousTaskId,waitingTime,intersect');
        while ($constraint = $constraintQuery->fetch()) {
            if (empty($constraint->previousTaskId)) continue;

            $previousTasks[$constraint->taskId][$constraint->previousTaskId] = (object)array(
                'previousTaskId' => $constraint->previousTaskId,
                'waitingTime' => $constraint->waitingTime,
                'intersect' => $constraint->intersect ?? 'yes',
            );
        }

        $previewTasks = array();
        foreach ($tasksById as $taskId => $task) {
            $previewTask = clone $task;
            if (array_key_exists($taskId, (array)($manualTimes['expectedTimeStart'] ?? array()))) {
                $previewTask->timeStart = $manualTimes['expectedTimeStart'][$taskId];
            } elseif (array_key_exists($taskId, (array)($manualTimes['expectedTimeEnd'] ?? array()))) {
                $manualEnd = $manualTimes['expectedTimeEnd'][$taskId];
                $previewTask->timeStart = $manualEnd ? dt::addSecs(-1 * $previewTask->calcedCurrentDuration, $manualEnd) : null;
            }
            $previewTasks[$taskId] = $previewTask;
        }

        $now = dt::now();
        $isUnchanged = static::isUnchangedManualOrderPreview(
            $baselineOrder,
            $baselineLinks,
            $baselineAnchorLinks,
            $submittedOrder,
            $submittedLinks,
            $submittedAnchorLinks,
            $manualTimes
        );
        if ($isUnchanged) {
            $previewCandidate = static::calculateOptimizationCandidate(
                $tasksById,
                $previousTasks,
                $now,
                $assetId,
                $baselineOrder,
                $baselineLinks,
                $baselineAnchorLinks,
                $requiredLinks
            );
        } else {
            $committedTaskId = planning_TaskManualOrderPerAssets::getCommittedTaskIdForOrder(
                $assetId,
                $submittedOrder,
                $previewTasks
            );
            $previewCandidate = static::calculateOptimizationCandidate(
                $previewTasks,
                $previousTasks,
                $now,
                $assetId,
                $submittedOrder,
                $submittedLinks,
                $submittedAnchorLinks,
                $requiredLinks,
                false,
                $committedTaskId
            );
        }

        // Реалното записване и cron изпълняват планировчика веднъж. Преди тук първо
        // се симулираше базовият план, а след това и предложеният, което можеше да
        // остави временни резервирания/кеширано състояние за второто изчисление и
        // да покаже по-дълъг хоризонт от действително записвания. За базата „Преди“
        // са нужни само свежите календарни структури от единствената симулация.
        $storedScheduledData = static::getStoredScheduledData($tasksById, $previewCandidate->scheduledData);
        $baselineMetrics = static::getOptimizationMetrics($storedScheduledData, $now, $tasksById, $assetId);
        if ($isUnchanged) {
            $previewCandidate = (object)array(
                'scheduledData' => $storedScheduledData,
                'metrics' => $baselineMetrics,
            );
        }

        $report = static::buildSchedulePreviewReport($baselineMetrics, $previewCandidate->metrics);
        $changedIds = array_unique(array_merge(array_keys((array)($manualTimes['expectedTimeStart'] ?? array())), array_keys((array)($manualTimes['expectedTimeEnd'] ?? array()))));
        $report['targetConflicts'] = planning_TargetTimes::collectNewConflicts($previewCandidate->scheduledData, $tasksById, $changedIds);
        $report['targetConflicts'] += planning_TaskConstraints::getManualOrderTimeConflicts(
            $assetId, $submittedOrder, $submittedLinks, $previewTasks, $previewCandidate->scheduledData
        );
        return $report;
    }


    /**
     * Формата за целеви времена използва същите показатели като подреждането.
     */
    public static function getTargetTimesPreviewReport($tasks, $scheduledData, $now, $assetId, $baselineTasks = null, $baselineScheduledData = null)
    {
        $baselineTasks = $baselineTasks ?? $tasks;
        $before = $baselineScheduledData ?? static::getStoredScheduledData($baselineTasks, $scheduledData);
        return static::buildSchedulePreviewReport(
            static::getOptimizationMetrics($before, $now, $baselineTasks, $assetId),
            static::getOptimizationMetrics($scheduledData, $now, $tasks, $assetId)
        );
    }


    private static function buildSchedulePreviewReport($baselineMetrics, $afterMetrics)
    {
        $beforeIdle = $baselineMetrics['idleByAsset'];
        $afterIdle = $afterMetrics['idleByAsset'];
        $idleChanges = static::getIdleChanges($beforeIdle, $afterIdle);
        $hasNegativeImpact = false;
        foreach (array('notPlanned', 'missingJobCompletions', 'overlapCount', 'targetConflictCount', 'lateJobs', 'tardinessSeconds', 'idleSeconds', 'makespanSeconds', 'targetMakespanSeconds') as $metric) {
            if ($afterMetrics[$metric] > $baselineMetrics[$metric]) {
                $hasNegativeImpact = true;
                break;
            }
        }

        return array(
            'idleChanges' => static::getIdleChangesReport($beforeIdle, $afterIdle, $idleChanges),
            'idleTotals' => static::getIdleChangesTotals($idleChanges),
            'hasIdleIncrease' => countR($idleChanges['increased']) > 0,
            'hasNetIdleIncrease' => array_sum($idleChanges['increased']) > array_sum($idleChanges['decreased']),
            'hasNegativeImpact' => $hasNegativeImpact,
            'optimizationMetrics' => static::getOptimizationMetricsReport($baselineMetrics, $afterMetrics),
        );
    }


    /**
     * След рендиране на лист таблицата
     */
    protected static function on_AfterRenderListTable($mvc, &$tpl, &$data)
    {
        // Включване на драг и дроп ако има избрано оборудване
        jquery_Jquery::enable($tpl);

        if(isset($data->listFilter->rec->assetId)){
            $assetId = $data->listFilter->rec->assetId;
            if(Mode::get('isReorder')){
                $headerTpl = new core_ET("<div class='reorderTableHeader'><span id='reorderTableHeaderAssetId'>[#assetId#]</span> [#backBtn#] [#saveBtn#] [#undoChangeBtn#] [#optimizeBtn#] [#undoOptimizeBtn#] [#changeAssetBtn#] [#columnSettings#] <div id='editWatchHolder'>[#editWatchBlock#]</div></div>");
                $headerTpl->append($mvc->getEditWatchHtml($assetId), 'editWatchBlock');
                $headerTpl->append(planning_AssetResources::getHyperlink($assetId), 'assetId');
                $backUrl = toUrl(getRetUrl());

                $hash = str::addHash($assetId, 6, 'RO');
                $saveBtnAttr = array('id' => 'saveBtn', 'title' => 'Запис на направените промени', 'data-on-error' => tr("Няма променена подредба или сменени времена|*!"));
                if ($mvc->haveRightFor('savereordertasks', (object)array('assetId' => $assetId))) {
                    $saveBtnAttr['data-url'] = toUrl(array($mvc, 'savereordertasks', 'assetId' => $assetId, 'hash' => $hash), 'local');
                }

                $optimizeBtnAttr = array('id' => 'optimizeBtn', 'title' => 'Търсене на по-ефективна подредба без запис');
                if ($mvc->haveRightFor('savereordertasks', (object)array('assetId' => $assetId))) {
                    $optimizeHash = str::addHash($assetId, 6, 'OP');
                    $optimizeBtnAttr['data-url'] = toUrl(array($mvc, 'optimizereordertasks', 'assetId' => $assetId, 'hash' => $optimizeHash), 'local');
                }

                $changeBtnArr = array('id' => 'changeBtn', 'title' => 'Преместване на операции на друга машина', 'data-error' => tr('Не са селектирани редове|*!'));
                if ($mvc->haveRightFor('savereordertasks', (object)array('assetId' => $assetId))) {
                    $hash = str::addHash($assetId, 6, 'PT');
                    $changeBtnArr['data-url'] = toUrl(array($mvc, 'changeAsset', 'assetId' => $assetId, 'hash' => $hash, 'ret_url' => true));
                }

                $columnFields = array();
                foreach ($data->listFields as $fieldName => $fieldCaption) {
                    $field = $data->listTableMvc->fields[$fieldName] ?? null;
                    $captionParts = explode('->', (string)$fieldCaption);
                    if (isset($field->singleRow) || (isset($captionParts[0][0]) && $captionParts[0][0] == '@')) {
                        continue;
                    }

                    $columnFields[] = $fieldName;
                }

                $currentUser = core_Users::getCurrent();
                $columnSettings = core_Settings::fetchKeyNoMerge(
                    "planningTaskCols::{$assetId}",
                    $currentUser
                );
                $columnSettingsAttr = array(
                    'id' => 'reorderColumnSettings',
                    'class' => 'hidden',
                    'data-widths' => json_encode((array)($columnSettings['widths'] ?? array())),
                    'data-fields' => json_encode($columnFields),
                    'data-storage-key' => "planningTaskCols::{$currentUser}::{$assetId}",
                );
                if ($mvc->haveRightFor('savereordercolumnwidths', (object)array('assetId' => $assetId))) {
                    $columnWidthHash = str::addHash($assetId, 6, 'CW');
                    $columnSettingsAttr['data-save-url'] = toUrl(
                        array($mvc, 'savereordercolumnwidths', 'assetId' => $assetId, 'hash' => $columnWidthHash),
                        'local'
                    );
                }
                $headerTpl->append(ht::createElement('span', $columnSettingsAttr), 'columnSettings');

                $headerTpl->append(ht::createFnBtn('Запис', '', false, $saveBtnAttr), 'saveBtn');
                $headerTpl->append(ht::createFnBtn('Отмени промяната', '', false, array('id' => 'undoChangeBtn', 'class' => 'btn-disabled', 'disabled' => 'disabled', 'title' => 'Отмяна на последната промяна във формата')), 'undoChangeBtn');
                $headerTpl->append(ht::createFnBtn('Оптимизиране', '', false, $optimizeBtnAttr), 'optimizeBtn');
                $headerTpl->append(ht::createFnBtn('Върни оптимизацията', '', false, array('id' => 'undoOptimizeBtn', 'class' => 'hidden', 'title' => 'Връщане към реда преди оптимизирането')), 'undoOptimizeBtn');
                $headerTpl->append(ht::createFnBtn('Отказ', '', false, array('id' => 'backBtn', 'data-url' => $backUrl, 'title' => 'Връщане назад')), 'assetId');
                $headerTpl->append(ht::createFnBtn('Смяна оборудване', '', false, $changeBtnArr), 'changeAssetBtn');
                $tpl->prepend($headerTpl);

                core_Ajax::subscribe($tpl, array($mvc, 'reorderTaskWatch', 'assetId' => $assetId, 'isReorder' => true), 'editWatchTasks', 5000);

                $scriptUrl = "https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js";
                $tpl->push($scriptUrl, 'JS');

                $scriptUrl = "https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js";
                $tpl->push($scriptUrl, 'JS');

                $scriptUrl = "https://cdnjs.cloudflare.com/ajax/libs/colresizable/1.6.0/colResizable-1.6.min.js";
                $tpl->push($scriptUrl, 'JS');

                $tpl->push('planning/js/TaskOrderReport.js', 'JS');
                $tpl->push('planning/js/Tasks.js', 'JS');
                $tpl->push('planning/tpl/TaskReordering.css', 'CSS');
                $tpl->push('planning/tpl/TaskOrderReport.css', 'CSS');

                jqueryui_Ui::enable($tpl);
                $modalTpl = getTplFromFile('planning/tpl/DatePickerModal.shtml');
                $timeTpl = core_Type::getByName('hour')->renderInput('timePicker', null, array('class' => 'pickerSelect'));
                $modalTpl->replace($timeTpl, 'TIME_PICKER');
                $tpl->append($modalTpl);
            } else{
                jquery_Jquery::runAfterAjax($tpl, 'makeTooltipFromTitle');
            }
        }
    }


    /**
     * Извиква се след подготовката на toolbar-а на формата за редактиране/добавяне
     */
    protected static function on_AfterPrepareEditToolbar($mvc, $data)
    {
        $form = $data->form;
        $rec = $form->rec;
        if($form->toolbar->haveButton('activate')){
            $form->toolbar->removeBtn('activate');
        }

        if($form->toolbar->haveButton('btnPending')){
            if(empty($form->rec->id)){
                $data->form->toolbar->addSbBtn('Запис и Нов', 'save_pending_new', null, array('id' => 'saveAndNew', 'ef_icon' => 'img/16/tick-circle-frame.png', 'title' => 'Записване на операцията и към следващата'));
            }

            $form->toolbar->renameBtn('btnPending', 'Запис');
            $form->toolbar->setBtnOrder('saveAndNew', '2');
            $form->toolbar->setBtnOrder('btnPending', '1');
            $form->toolbar->setBtnOrder('save', '3');
            if(isset($rec->id) && $rec->state != 'draft'){
                $form->toolbar->removeBtn('save');
            }
        }
    }


    protected static function on_AfterRenderPrepareEditForm($mvc, &$tpl, $form)
    {
        if (empty($form->_targetTimesReport)) return;
        $tpl->push('planning/js/TaskOrderReport.js', 'JS');
        $tpl->push('planning/tpl/TaskOrderReport.css', 'CSS');
        $report = $form->_targetTimesReport;
        $report['legendHint'] = ht::createHint('', 'Двата плана са преизчислени към един и същ момент, за да се вижда само ефектът от редакцията. Номерата следват операциите; ↑/↓ показват преместването в реда. Получер: променено време; зелено: по-рано; червено: по-късно. Синята рамка свързва операциите в пакет. Габърчето показва фиксирано начало — посочете го за подробности.',
            'notice', true, array('iconAttr' => array('width' => 16, 'height' => 16, 'alt' => tr('Пояснение на прегледа'))), array('class' => 'targetTimeLegend'))->getContent();
        $data = json_encode($report, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        jquery_Jquery::run($tpl, "showTargetTimesPreview({$data});");
    }


    /**
     * Преди запис
     */
    protected static function on_BeforeSaveFields($mvc, &$rec, &$fields)
    {
        if (empty($rec->id) && !empty($rec->originId)) {
            $rec->_orderJob = $rec->_orderJob ?? planning_Jobs::fetch(array("#containerId = '[#1#]'", $rec->originId));
            $rec->_orderTemplates = $rec->_orderTemplates ?? ($rec->_orderJob ? cat_Products::getDefaultProductionTasks($rec->_orderJob, $rec->_orderJob->quantity ?? 1) : array());
            $match = planning_TaskOrder::matchRecipe($rec->_orderTemplates, array($rec));
            $rec->jobOrderMode = $match ? 'recipe' : 'auto';
            $fields['jobOrderMode'] = 'jobOrderMode';
            if (!empty($rec->clonedFromId)) {
                $rec->cloneScope = $rec->cloneScope ?? 'single';
                $fields['cloneScope'] = 'cloneScope';
            }
            // Преди INSERT, за да не вижда друга заявка все още непозициониран ред.
            if ($rec->_orderJob && ($rec->state ?? null) !== 'rejected') {
                self::lockJobOrder($rec->originId);
                if (planning_Jobs::fetchField($rec->_orderJob->id, 'state', false) === 'closed') $rec->jobOrderMode = 'fixed';
            }
        }
        if (isset($fields['state']) && ($rec->state ?? null) === 'closed') {
            if (!empty($rec->id)) {
                $originId = $rec->originId ?? $mvc->fetchField($rec->id, 'originId');
                if ($originId) $rec->_closeOrderLock = self::lockJobOrder($originId);
            }
            $source = empty($rec->id) ? $rec : $mvc->fetch($rec->id, 'isFinal,jobOrderMode', false);
            $rec->jobOrderMode = planning_TaskOrder::isFinalOutsideRecipe($source) ? 'fixedFinal' : 'fixed';
            $fields['jobOrderMode'] = 'jobOrderMode';
        }
    }


    protected static function on_AfterUpdate($mvc, $rec)
    {
        if (isset($rec->_closeOrderLock)) {
            core_Locks::release($rec->_closeOrderLock);
            unset($rec->_closeOrderLock);
        }
    }


    protected static function on_BeforeSave($mvc, &$id, $rec, $fields = null, $mode = null)
    {
        if (property_exists($rec, 'timeStart') && ($fields === null || isset(arr::make($fields, true)['timeStart']))) {
            $oldStart = !empty($rec->id) ? $mvc->fetchField($rec->id, 'timeStart', false) : null;
            if (($rec->timeStart ?? null) != $oldStart) $rec->targetStartBy = core_Users::getCurrent();
        }
        if(in_array($rec->state, array('waiting', 'pending'))) {

            // Определяне на сътоянието при запис
            if(empty($rec->brState)){
                $rec->brState = 'draft';
            }
            if((empty($rec->timeDuration) && empty($rec->assetId))){
                $rec->brState = ($rec->state == 'pending') ? 'pending' : $rec->brState;
                $rec->state = 'waiting';
                core_Statuses::newStatus('Операцията няма избрано оборудване или продължителност. Преминава в чакащо състояние докато не се уточнят|*!');
            }

            $rec->state =  (empty($rec->timeDuration) && empty($rec->assetId)) ? 'waiting' : 'pending';
        }

        // Запомняне на предишните стойностти на определени полета
        if(isset($rec->id)){
            $exRec = $mvc->fetch($rec->id, 'orderByAssetId,assetId,indTime,plannedQuantity,state', false);

            // Ако е сменено планираното к-во преизчислява се прогреса
            if (!empty($rec->plannedQuantity) && $rec->plannedQuantity != $exRec->plannedQuantity) {
                $percent = ($rec->totalQuantity - $rec->scrappedQuantity) / $rec->plannedQuantity;
                $rec->progress = round($percent, 2);
            }

            $rec->_exAssetId = $exRec->assetId;
            $rec->_exIndTime = $exRec->indTime;
            $rec->_exState = $exRec->state;
            if(isset($rec->assetId) && $rec->assetId != $rec->_exAssetId){
                $rec->prevAssetId = $rec->_exAssetId;
                $rec->orderByAssetId = null;
                $rec->expectedTimeStart = null;
                $rec->expectedTimeEnd = null;
                $rec->planningError = null;
                $rec->gapData = null;
            }
        }
    }


    /**
     * Функция, която прихваща след активирането на документа
     */
    protected static function on_AfterActivation($mvc, &$rec)
    {
        $now = dt::now();

        $Products = cls::get('planning_ProductionTaskProducts');
        if(isset($rec->wasteProductId)){

            // Ако отпадъчният артикул е ръчно добавен - нищо не се прави
            if($exRec = planning_ProductionTaskProducts::fetch("#taskId = {$rec->id} AND #productId = {$rec->wasteProductId}")) {
                wp("Дублирано добавяне на отпадък", $exRec, $rec);

                return;
            }

            // Добавяне на отпадъка при първоначално активиране
            $wasteMeasureId = cat_Products::fetchField($rec->wasteProductId, 'measureId');
            $productId = ($rec->isFinal == 'yes') ? planning_Jobs::fetchField("#containerId = {$rec->originId}", 'productId') : $rec->productId;

            $calcedWasteQuantity = $rec->wasteStart;
            if(isset($rec->wastePercent)){

                // Калкулира се прогнозното количество на отпадъка
                $calcedWasteQuantity = null;
                if($conversionRate = cat_Products::convertToUom($productId, $wasteMeasureId)){
                    $calcedWasteQuantity = $rec->wasteStart + ($rec->plannedQuantity * $rec->quantityInPack * $conversionRate) * $rec->wastePercent;
                    $uomRound = cat_UoM::fetchField($wasteMeasureId, 'round');
                    $calcedWasteQuantity = round($calcedWasteQuantity, $uomRound);
                }
            }

            $wasteRec = (object)array('taskId' => $rec->id, 'productId' => $rec->wasteProductId, 'type' => 'waste', 'quantityInPack' => 1, 'plannedQuantity' => $calcedWasteQuantity, 'packagingId' => $wasteMeasureId, 'createdBy' => core_Users::getCurrent(), 'modifiedOn' => $now, 'createdOn' => $now);

            $fields = array();
            $exRec = null;
            if ($Products->isUnique($wasteRec, $fields, $exRec)) {
                $Products->save($wasteRec);
            }
        }

        // Ако има параметри на ПО-то, които са от тип "Група артикули"
        $convertable = array();
        $pQuery = cat_products_Params::getQuery();
        $pQuery->EXT('driverClass', 'cat_Params', 'externalName=driverClass,externalKey=paramId');
        $pQuery->EXT('canConvert', 'cat_Products', 'externalName=canConvert,externalKey=paramValue');
        $pQuery->EXT('measureId', 'cat_Products', 'externalName=measureId,externalKey=paramValue');
        $pQuery->where("#classId = {$mvc->getClassId()} AND #productId = {$rec->id} AND #canConvert = 'yes'");
        $pQuery->where("#driverClass=" . cond_type_Product::getClassId());
        while($pRec = $pQuery->fetch()){
            if(!array_key_exists($pRec->paramValue, $convertable)){
                $convertable[$pRec->paramValue] = (object)array('taskId' => $rec->id, 'productId' => $pRec->paramValue, 'type' => 'input', 'quantityInPack' => 1, 'plannedQuantity' => 0, 'packagingId' => $pRec->measureId);
            }
            $convertable[$pRec->paramValue]->plannedQuantity += 1;
        }

        // Ще се добавят в таба "Планиране" като такива за влагане
        foreach ($convertable as $convRec){
            $fields = array();
            $exRec = null;
            if ($Products->isUnique($convRec, $fields, $exRec)) {
                $Products->save($convRec);
            }
        }
    }


    /**
     * Извиква се след подготовката на toolbar-а за табличния изглед
     */
    protected static function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        if (Mode::is('isReorder')) {
            $data->toolbar->removeBtn('btnPrint');
            $data->toolbar->removeBtn('binBtn');
        }
    }


    /**
     * Екшън за рекалкулиране на заработките
     */
    function act_Recalcindtimes()
    {
        $this->requireRightFor('recalcindtimes');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('recalcindtimes', $rec);

        planning_ProductionTaskDetails::recalcIndTime($rec->id);
        $this->touchRec($rec);
        $this->logWrite('Преизчисляване на заработките', $rec->id);

        followRetUrl(null, '|Заработките са преизчислени успешно|*!');
    }


    /**
     * Помощен масив за връщане на очакваните стойности на предупрежденията
     *
     * @param stdClass $rec
     * @param boolean $verbal
     * @return array $res
     */
    public static function getExpectedDeviations($rec, $verbal = false)
    {
        $res = array();
        $centerRec = planning_Centers::fetch("#folderId = {$rec->folderId}");
        $res['notice'] = !empty($rec->deviationNettoNotice) ? $rec->deviationNettoNotice : $centerRec->deviationNettoNotice;
        if($verbal && isset($res['notice'])){
            $res['notice'] = core_Type::getByName('percent(smartRound)')->toVerbal($res['notice']);
            $res['notice'] = !empty($rec->deviationNettoNotice) ?  $res['notice'] : "<span class='blueText'>{$res['notice']}</span>";
            $noticeHint = !empty($rec->deviationNettoNotice) ? 'Информация' : 'Информация (от центъра на дейност)';
            $res['notice'] = ht::createHint($res['notice'], $noticeHint, 'img/16/green-info.png', false);
        }

        $res['critical'] = !empty($rec->deviationNettoCritical) ? $rec->deviationNettoCritical : $centerRec->deviationNettoCritical;
        if($verbal && isset($res['critical'])){
            $res['critical'] = core_Type::getByName('percent(smartRound)')->toVerbal($res['critical']);
            $res['critical'] = !empty($rec->deviationNettoCritical) ?  $res['critical'] : "<span class='blueText'>{$res['critical']}</span>";
            $criticalHint = !empty($rec->deviationNettoNotice) ? 'Критично' : 'Критично (от центъра на дейност)';
            $res['critical'] = ht::createHint($res['critical'], $criticalHint, 'img/16/red-warning.png', false);
        }

        $res['warning'] = !empty($rec->deviationNettoWarning) ? $rec->deviationNettoWarning : (($centerRec->deviationNettoWarning) ? $centerRec->deviationNettoWarning : planning_Setup::get('TASK_NET_WEIGHT_WARNING'));
        if($verbal && isset($res['warning'])){
            $res['warning'] = core_Type::getByName('percent(smartRound)')->toVerbal($res['warning']);
            $res['warning'] = !empty($rec->deviationNettoWarning) ?  $res['warning'] : "<span class='blueText'>{$res['warning']}</span>";
            $warningHint = !empty($rec->deviationNettoWarning) ?  'Предупреждение' : (($centerRec->deviationNettoWarning) ? 'Предупреждение (от центъра на дейност)' : 'Предупреждение (от настройката по подразбиране)');
            $res['warning'] = ht::createHint($res['warning'], $warningHint, 'warning', false);
        }

        return $res;
    }


    /**
     * Разрешено ли е на потребителя да произвежда след приключването на дадената ПО
     *
     * @param int $taskId - ид на операция
     * @param int|null $userId - ид на потребител
     * @param string $roles4FirstHorizon - роли, които да има потребителя за първия хоризонт
     * @param string $roles4SecondHorizon - роли, които да има потребителя за втория хоризонт
     * @return bool
     */
    public static function isProductionAfterClosureAllowed($taskId, $userId = null, $roles4FirstHorizon = 'taskPostProduction,ceo', $roles4SecondHorizon = 'taskPostProduction,ceo')
    {
        $now = dt::now();
        $masterRec = static::fetch($taskId, 'timeClosed,state,originId,productId,isFinal');
        $horizon1 = dt::addSecs(planning_Setup::get('TASK_PROGRESS_ALLOWED_AFTER_CLOSURE'), $masterRec->timeClosed);
        $horizon2 = dt::addSecs(planning_Setup::get('TASK_PRODUCTION_PROGRESS_ALLOWED_AFTER_CLOSURE'), $masterRec->timeClosed);

        // Ако времето е след първия хоризонт
        if($now >= $horizon1){

            // И сме след втория никой не може нищо
            if($now >= $horizon2){
                return false;
            } else {

                // Ако сме преди втория и има за произвеждане повече от 1 артикул да може да се произвежда
                $productionCount = planning_ProductionTaskProducts::count("#type = 'production' AND #taskId = {$taskId}");
                $allowedCount = ($masterRec->isFinal == 'yes') ? 1 : 0;
                if($productionCount != $allowedCount){
                    if(!haveRole($roles4SecondHorizon, $userId)){
                        return false;
                    }
                } else {
                    return false;
                }
            }

            // Ако е преди първия хоризонт се изисква роля за пост продукция
        } elseif(!haveRole($roles4FirstHorizon, $userId)){
            return false;
        }

        return true;
    }


    /**
     * Линк към мастъра, подходящ за показване във форма
     *
     * @param int $id - ид на записа
     * @return string $masterTitle - линк заглавие
     */
    public function getFormTitleLink($id)
    {
        $res = parent::getFormTitleLink($id);
        $rec = static::fetchRec($id);

        return $res . " [№:{$rec->saoOrder}]";
    }


    /**
     * Преподреждане на операциите в едно задание
     *
     * @param int $containerId
     * @return null|array
     */
    public function reorderTasksInJob($containerId, $sync = true, $changedSteps = array())
    {
        $debug = array();
        $result = $this->updateJobOrder($containerId, function ($tasks, $conditions) use (&$debug, $changedSteps, $sync) {
            $order = planning_TaskOrder::order($tasks, $conditions, $debug, $changedSteps, $finalsChanged);
            // Кронът проверява резултата и с непланируемите съседи, докато държи заключването.
            if (!$sync && !$finalsChanged && !planning_TaskOrder::improvesOrder($tasks, $order, $conditions)) return null;

            return $order;
        }, $sync);
        $result['debug'] = $debug;

        return $result;
    }


    /** Операциите в текущия им ред, включително приключените съседи. */
    public static function getJobOrderTasks($originId)
    {
        $query = static::getQuery();
        $query->where(array("#originId = '[#1#]' AND #state != 'rejected'", $originId));
        $query->orderBy('saoOrder,id', 'ASC');
        $query->EXT('canStore', 'cat_Products', 'externalName=canStore,externalKey=productId');
        $query->show('id,saoOrder,systemId,clonedFromId,cloneScope,productId,subTitle,previousTask,state,isFinal,canStore,jobOrderMode');

        return $query->fetchAll();
    }


    private static function lockJobOrder($originId)
    {
        $key = "planning_RecipeTaskOrder_{$originId}";
        expect(core_Locks::obtain($key));

        return $key;
    }


    /** Приключеното задание запазва и местата на свободните и оттеглените си операции. */
    public static function freezeJobOrder($originId)
    {
        $mvc = cls::get(get_called_class());
        $key = self::lockJobOrder($originId);
        try {
            $field = str::phpToMysqlName('jobOrderMode');
            $origin = str::phpToMysqlName('originId');
            $originId = (int)$originId;
            $mvc->db->query("UPDATE `{$mvc->dbTableName}` SET `{$field}` = 'fixed' WHERE `{$origin}` = {$originId} AND (`{$field}` IS NULL OR `{$field}` != 'fixed')");
            $mvc->dbTableUpdated();
        } finally {
            core_Locks::release($key);
        }
    }


    /** Класифицира само старите финални с нееднозначен режим, под същото заключване като ръчното подреждане. */
    public static function backfillFixedFinalOrder($originId)
    {
        $key = self::lockJobOrder($originId);
        try {
            $job = planning_Jobs::fetch(array("#containerId = '[#1#]'", $originId), '*', false);
            if (!$job || ($job->state ?? null) === 'closed' || (($job->state ?? null) === 'rejected' && ($job->brState ?? null) === 'closed')) return;
            $query = static::getQuery();
            $query->where(array("#originId = '[#1#]' AND #isFinal = 'yes' AND #jobOrderMode = 'fixed'", $originId));
            // Предишно приключване е замразило и операциите, които тогава са били оттеглени.
            foreach ($job->history ?? array() as $event) {
                if (($event['engaction'] ?? null) === 'closed' && isset($event['date'])) {
                    $query->where(array("#createdOn > '[#1#]'", $event['date']));
                }
            }
            $query->show('id,productId,subTitle,systemId');
            $rows = $query->fetchAll();
            if (!$rows) return;
            $templates = cat_Products::getDefaultProductionTasks($job, $job->quantity ?? 1);
            $updates = array_diff_key($rows, planning_TaskOrder::matchRecipe($templates, $rows));
            foreach ($updates as $row) $row->jobOrderMode = 'fixedFinal';
            if ($updates) expect(static::saveArray($updates, 'id,jobOrderMode'));
        } finally {
            core_Locks::release($key);
        }
    }


    /** Прочитането и записът на подредбата се сериализират за едно задание. */
    private function updateJobOrder($originId, $arrange, $sync = true)
    {
        $lockKey = self::lockJobOrder($originId);
        try {
            $tasks = static::getJobOrderTasks($originId);
            $conditions = $tasks ? planning_StepConditions::getConditionalArr(arr::extractValuesFromArray($tasks, 'productId')) : array();
            $order = $arrange($tasks, $conditions);
            if ($order === null) return array('order' => array_keys($tasks), 'updated' => array());
            $updated = array();
            foreach ($order as $offset => $id) {
                if (($tasks[$id]->saoOrder ?? null) != $offset + 1) {
                    $updated[] = (object)array('id' => $id, 'saoOrder' => $offset + 1);
                }
            }
            if ($updated) expect($this->saveArray($updated, 'id,saoOrder'));
            if ($sync) $this->syncTaskOrderJobs[$originId] = $originId;

            return array('order' => $order, 'updated' => $updated);
        } finally {
            core_Locks::release($lockKey);
        }
    }


    /**
     * Екшън за промяна на предходните етапи на операцията
     */
    public function act_Editprevioustask()
    {
        $this->requireRightFor('editprevioustask');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('editprevioustask', $rec);

        $form = cls::get('core_Form');
        $form->title = 'Избор на предходна операция|* <b>' . planning_Tasks::getHyperlink($id, true) . '</b>';
        $form->FLD('previousTask', 'key(mvc=planning_Tasks,select=name,allowEmpty)', 'caption=Пр. операция');

        $options = array();
        $tQuery = planning_Tasks::getQuery();
        $tQuery->where("#originId = {$rec->originId} AND #state != 'rejected' AND #id != {$rec->id}");
        $tQuery->orderBy('saoOrder', "ASC");
        while($tRec = $tQuery->fetch()){
            $options[$tRec->id] = $this->getTitleById($tRec->id, false);
        }
        $form->setOptions('previousTask', array('' => '') + $options);
        $form->setDefault('previousTask', $rec->previousTask);
        $autoPreviousTaskId = key($this->getPreviousTaskIds($rec, 1));
        if($autoPreviousTaskId){
            $form->setField('previousTask', "placeholder=" . $this->getTitleById($autoPreviousTaskId, false));
        }

        $form->input();
        if ($form->isSubmitted()) {
            $fRec = $form->rec;

            $previous = $fRec->previousTask ?? null;
            if (!$form->gotErrors()) {
                $error = null;
                $this->updateJobOrder($rec->originId, function ($tasks, $conditions) use ($id, $previous, &$error) {
                    $order = array_keys($tasks);
                    if (!isset($tasks[$id]) || (isset($previous) && (!isset($tasks[$previous]) || $id == $previous))) {
                        $error = 'Избраната операция вече не е налична в заданието';
                        return null;
                    }
                    $seen = array($id => true);
                    $ancestor = $previous;
                    while (isset($tasks[$ancestor])) {
                        if (isset($seen[$ancestor])) {
                            $error = 'Изборът създава цикъл между ръчно посочени предходни операции';
                            return null;
                        }
                        $seen[$ancestor] = true;
                        $ancestor = $tasks[$ancestor]->previousTask ?? null;
                    }
                    $others = $tasks;
                    unset($others[$id]);
                    $ids = array_keys($others);
                    $at = isset($previous) ? array_search($previous, $ids) + 1 : 0;
                    array_splice($ids, $at, 0, array($id));
                    $positions = array_flip($ids);
                    $oldPositions = array_flip($order);
                    foreach ($others as $otherId => $other) {
                        $prev = $other->previousTask ?? null;
                        if (isset($positions[$prev]) && $positions[$prev] >= $positions[$otherId] && $oldPositions[$prev] < $oldPositions[$otherId]) {
                            $error = 'Преместването противоречи на ръчно избрана предходна операция';
                            return null;
                        }
                    }
                    $sorted = array();
                    foreach ($ids as $i => $taskId) {
                        $sorted[$taskId] = clone $tasks[$taskId];
                        $sorted[$taskId]->saoOrder = $i + 1;
                    }
                    if (isset($previous) && ($sorted[$previous]->isFinal ?? null) === 'yes') {
                        $finals = planning_TaskOrder::getFinalOrder($sorted, $conditions);
                        if (planning_TaskOrder::conflictsWithFinalOrder($finals, $id, $previous)) {
                            $error = 'Избраната предходна операция противоречи на реда на финалните етапи';
                            return null;
                        }
                    }
                    $mode = planning_TaskOrder::isFinalOutsideRecipe($sorted[$id]) ? 'fixedFinal' : 'fixed';
                    $sRec = (object)array('id' => $id, 'previousTask' => $previous, 'jobOrderMode' => $mode);
                    expect($this->save_($sRec, 'previousTask,jobOrderMode'));
                    $sorted[$id]->previousTask = $previous;
                    $sorted[$id]->jobOrderMode = $mode;
                    return planning_TaskOrder::order($sorted, $conditions);
                });
                if ($error) {
                    $form->setError('previousTask', $error);
                } else {
                    $this->logInAct('Ръчно избиране на предходна операция', $rec);
                    return followRetUrl(null, 'Подредбата на операцията е записана');
                }
            }
        }

        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon = img/16/disk.png, title = Запис на документа');
        $form->toolbar->addBtn('Отказ', getRetUrl(), 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');

        return $this->renderWrapping($form->renderHtml());
    }


    /** Единично и групово добавяне, клониране и възстановяване в същото задание. */
    private function positionTask($rec, $templates, $restoring = false)
    {
        $result = $this->updateJobOrder($rec->originId, function ($tasks, $conditions) use ($rec, $templates, $restoring) {
            if (!isset($tasks[$rec->id])) return null;
            $rec->canStore = $tasks[$rec->id]->canStore ?? null;
            $task = $restoring ? $tasks[$rec->id] : $rec;
            unset($tasks[$rec->id]);
            $withdrawnPrevious = null;
            if ($restoring) {
                $withdrawnPrevious = array();
                if ($tasks && !isset($tasks[$task->previousTask ?? null])) {
                    $query = static::getQuery();
                    $links = $query->fetchAll(array("#originId = '[#1#]' AND #state = 'rejected' AND #previousTask IS NOT NULL", $rec->originId), 'id,previousTask');
                    $withdrawnPrevious = array_column($links, 'previousTask', 'id');
                }
            }
            $oldMode = $task->jobOrderMode ?? null;
            $order = planning_TaskOrder::insert($tasks, $task, $templates, $conditions, $withdrawnPrevious);
            if (isset($rec->_clonedPreviousTask, $task->previousTask)) {
                expect($this->save_($task, 'previousTask,jobOrderMode'));
            } elseif (($task->jobOrderMode ?? null) !== $oldMode) {
                expect($this->save_($task, 'jobOrderMode'));
            }

            return $order;
        });
        $offset = array_search($rec->id, $result['order']);
        if ($offset !== false) $rec->saoOrder = $offset + 1;
    }


    /** При промяна на предходните се засягат само задания със свободна операция от този етап. */
    public static function reorderJobsForStep($stepId)
    {
        $mvc = cls::get(get_called_class());
        $query = $mvc->getQuery();
        $query->where(array("#productId = '[#1#]' AND #state != 'rejected' AND ((#jobOrderMode = 'auto' AND #state != 'closed') OR #jobOrderMode = 'fixedFinal')", $stepId));
        $query->groupBy('originId');
        $query->show('originId');
        while ($row = $query->fetch()) {
            $mvc->reorderTasksByJobIds[$row->originId] = $row->originId;
            $mvc->changedOrderSteps[$row->originId][$stepId] = $stepId;
        }
    }


    /**
     * Помощна ф-я извличаща предишните стойности на параметрите от заданието
     *
     * @param int $originId
     * @param array $params
     * @return array
     */
    public static function getPrevParamValues($originId, $params)
    {
        $prevRecValues = array();
        $tQuery = planning_Tasks::getQuery();
        $tQuery->where("#state NOT IN ('draft', 'rejected') AND #originId = {$originId}");
        $tQuery->show('id');

        $prevTaskIds = arr::extractValuesFromArray($tQuery->fetchAll(), 'id');
        if(countR($prevTaskIds)){

            // Какви са предишните стойности на параметрите от ПО-та за този етап
            $me = cls::get(get_called_class());
            $prevParamQuery = cat_products_Params::getQuery();
            $prevParamQuery->where("#classId = {$me->getClassId()}");
            $prevParamQuery->in('productId', $prevTaskIds);
            $prevParamQuery->in("paramId", $params);
            $prevParamQuery->orderBy('id', 'ASC');
            $prevParamQuery->show('paramValue,paramId');
            while($prevRec = $prevParamQuery->fetch()){
                $prevRecValues[$prevRec->paramId] = $prevRec->paramValue;
            }
        }

        return $prevRecValues;
    }


    /**
     * След намиране на текста за грешка на бутона за 'Приключване'
     *
     * @param stdClass $rec
     * @return null|string
     */
    public function getCloseBtnError($rec)
    {
        if(empty($rec->mandatoryDocuments)) return;

        // Ако няма някой от задължителните документи да не може да се приключи операцията
        $errorArr = array();
        $mandatoryArr = keylist::toArray($rec->mandatoryDocuments);
        foreach ($mandatoryArr as $classId){
            if(!doc_Containers::count("#threadId = {$rec->threadId} AND #state IN ('active', 'pending') AND #docClass = {$classId}")){
                $errorArr[] = tr(cls::get($classId)->singleTitle);
            }
        }

        if(countR($errorArr)){
            $msg = 'Задължително е да има|* създадени на заявка/активни следните документи|*: ' . implode(', ', $errorArr);

            return $msg;
        }
    }


    /**
     * Помощна ф-я извличаща операциите създадени чрез клониране от дадена
     *
     * @param int $cloneFromId
     * @param int$containerId
     * @return array $exLinkArray
     */
    public static function getTasksClonedFromOtherTasks($cloneFromId, $containerId)
    {
        $exLinkArray = array();
        $exQuery = planning_Tasks::getQuery();
        $exQuery->where("#originId = {$containerId} AND #state != 'rejected' AND #clonedFromId = {$cloneFromId}");

        $exQuery->show('id');
        while($exRec = $exQuery->fetch()) {
            if (planning_Tasks::haveRightFor('single', $exRec->id)) {
                $exLinkArray[] = ht::createLinkRef('', planning_Tasks::getSingleUrlArray($exRec->id), false, "title=Към операция|* #" . planning_Tasks::getHandle($exRec->id));
            }
        }

        return $exLinkArray;
    }


    /**
     * Изпълнява се преди възстановяването на документа
     */
    public static function on_BeforeRestore(core_Mvc $mvc, &$res, $id)
    {
        $rec = $mvc->fetchRec($id);
        if($rec->isFinal == 'yes'){
            $jobRec = doc_Containers::getDocument($rec->originId)->fetch();
            if($jobRec->allowSecondMeasure == 'no'){
                $derivativeMeasures = cat_UoM::getSameTypeMeasures(cat_Products::fetchField($jobRec->productId, 'measureId'));
                if(!array_key_exists($rec->measureId, $derivativeMeasures)){
                    core_Statuses::newStatus("Не може да се възстанови операцията, защото заданието вече не поддържа избраната мярка в операцията|*!", 'error');

                    return false;
                }
            }
        }
    }


    /**
     * След подготовка на полетата
     */
    protected static function on_AfterPrepareListFields($mvc, &$res, &$data)
    {
        if(!Mode::is('isReorder')) return;

        $data->sortableTable = false;
    }


    /**
     * Изчислява оптимизиран предварителен преглед без странични ефекти за избрания ресурс.
     */
    public function act_optimizereordertasks()
    {
        $this->requireRightFor('savereordertasks');
        expect($assetId = Request::get('assetId', 'int'));
        expect($hash = Request::get('hash'));
        expect(str::checkHash($hash, 6, 'OP'));

        $orderedTaskIds = json_decode(Request::get('orderedTasks', 'varchar'), true);
        $orderedTaskIds = array_values(array_filter(array_map('intval', (array)$orderedTaskIds)));
        $submittedLinks = json_decode(Request::get('packageLinks', 'varchar'), true);
        $submittedLinks = planning_TaskManualOrderPerAssets::sanitizePackageLinks($orderedTaskIds, $submittedLinks);
        $submittedAnchorLinks = json_decode(Request::get('anchorLinks', 'varchar'), true);
        $submittedAnchorLinks = planning_TaskManualOrderPerAssets::sanitizeAnchorLinks(
            $orderedTaskIds,
            $submittedAnchorLinks,
            $submittedLinks
        );
        $manualTimes = json_decode(Request::get('manualTimes', 'varchar'), true);
        $manualTimes = planning_TargetTimes::normalizeManualTimes($manualTimes);

        $tasks = planning_TaskConstraints::getDefaultArr(null, 'actualStart,timeStart,expectedTimeStart,expectedTimeEnd,calcedCurrentDuration,assetId,dueDate,state,modifiedOn,originId,saoOrder,productId,jobProductId,folderId,orderByAssetId');
        core_App::setTimeLimit(countR($tasks) * 0.6, false, 120);
        $tasksById = $currentTargetTasks = array();
        foreach ($tasks as $task) {
            if (array_key_exists($task->id, (array)($manualTimes['expectedTimeStart'] ?? array()))) {
                $task->timeStart = $manualTimes['expectedTimeStart'][$task->id];
            } elseif (array_key_exists($task->id, (array)($manualTimes['expectedTimeEnd'] ?? array()))) {
                $manualEnd = $manualTimes['expectedTimeEnd'][$task->id];
                $task->timeStart = $manualEnd ? dt::addSecs(-1 * $task->calcedCurrentDuration, $manualEnd) : null;
            }
            $tasksById[$task->id] = $task;
            if ($task->assetId == $assetId) $currentTargetTasks[$task->id] = $task;
        }
        $currentTargetTaskIds = static::getChronologicalTaskOrder($currentTargetTasks);
        $requiredLinks = planning_TaskConstraints::getSameResourceJobPackageLinks($tasksById, $assetId);
        $submittedLinks = planning_TaskManualOrderPerAssets::sanitizePackageLinks(
            $orderedTaskIds,
            planning_TaskConstraints::mergeRequiredPackageLinks($requiredLinks, $submittedLinks)
        );
        $submittedAnchorLinks = planning_TaskManualOrderPerAssets::sanitizeAnchorLinks(
            $orderedTaskIds,
            $submittedAnchorLinks,
            $submittedLinks
        );

        $previousTasks = array();
        $constraintQuery = planning_TaskConstraints::getQuery();
        $constraintQuery->where("#type = 'prevId'");
        $constraintQuery->show('taskId,previousTaskId,waitingTime,intersect');
        while ($constraint = $constraintQuery->fetch()) {
            if (!empty($constraint->previousTaskId)) {
                $previousTasks[$constraint->taskId][$constraint->previousTaskId] = (object)array(
                    'previousTaskId' => $constraint->previousTaskId,
                    'waitingTime' => $constraint->waitingTime,
                    'intersect' => $constraint->intersect ?? 'yes',
                );
            }
        }

        $now = dt::now();
        $optimizationStartedAt = microtime(true);
        $optimizationBudget = 30.0;
        $maxCandidates = 50;
        $testedCandidates = 0;
        $baselineCandidate = static::calculateOptimizationCandidate(
            $tasks,
            $previousTasks,
            $now,
            $assetId,
            $orderedTaskIds,
            $submittedLinks,
            $submittedAnchorLinks,
            $requiredLinks
        );
        // Когато не е намерен по-добър кандидат, формата трябва да остане точно както е подадена.
        $baselineCandidate->order = $orderedTaskIds;
        $baselineCandidate->packageLinks = $submittedLinks;
        $baselineCandidate->anchorLinks = $submittedAnchorLinks;
        $baselineCandidate->metrics['orderDistance'] = static::getOptimizationOrderDistance(
            $baselineCandidate->order,
            $currentTargetTaskIds
        );
        $bestCandidate = $baselineCandidate;
        $testedCandidates++;
        $seenOrders = array(implode(',', $orderedTaskIds) => true);
        $searchFrontier = array($baselineCandidate);

        if ((microtime(true) - $optimizationStartedAt) < $optimizationBudget) {
            $automaticCandidate = static::calculateOptimizationCandidate(
                $tasks,
                $previousTasks,
                $now,
                $assetId,
                $orderedTaskIds,
                $submittedLinks,
                $submittedAnchorLinks,
                $requiredLinks,
                true
            );
            $automaticCandidate->metrics['orderDistance'] = static::getOptimizationOrderDistance(
                $automaticCandidate->order,
                $currentTargetTaskIds
            );
            $testedCandidates++;
            $seenOrders[implode(',', $automaticCandidate->order)] = true;
            if (static::isOptimizationImprovement($automaticCandidate->metrics, $baselineCandidate->metrics)
                && static::compareOptimizationMetrics($automaticCandidate->metrics, $bestCandidate->metrics) < 0) {
                $bestCandidate = $automaticCandidate;
            }
            if (static::isOptimizationCandidateSafe($automaticCandidate->metrics, $baselineCandidate->metrics)) {
                $searchFrontier[] = $automaticCandidate;
            } else {
                unset($automaticCandidate);
            }
        }

        while ($testedCandidates < $maxCandidates
            && (microtime(true) - $optimizationStartedAt) < $optimizationBudget
            && count($searchFrontier)) {
            usort($searchFrontier, function($a, $b) {
                return static::compareOptimizationMetrics($a->metrics, $b->metrics);
            });
            $searchCandidate = array_shift($searchFrontier);
            $batchLimit = min(16, $maxCandidates - $testedCandidates);
            $neighbourOrders = static::getOptimizationNeighbourOrders(
                $searchCandidate,
                $tasksById,
                $assetId,
                $now,
                $batchLimit,
                $seenOrders
            );
            if (count($neighbourOrders) == $batchLimit) {
                // В следваща партида може да има още непроверени съседи на същата подредба.
                $searchFrontier[] = $searchCandidate;
            }
            foreach ($neighbourOrders as $neighbourOrder) {
                $orderHash = implode(',', $neighbourOrder);
                if (isset($seenOrders[$orderHash])) continue;
                if ($testedCandidates >= $maxCandidates
                    || (microtime(true) - $optimizationStartedAt) >= $optimizationBudget) {
                    break;
                }

                $seenOrders[$orderHash] = true;
                $candidate = static::calculateOptimizationCandidate(
                    $tasks,
                    $previousTasks,
                    $now,
                    $assetId,
                    $neighbourOrder,
                    $searchCandidate->packageLinks,
                    $searchCandidate->anchorLinks,
                    $requiredLinks
                );
                $candidate->metrics['orderDistance'] = static::getOptimizationOrderDistance(
                    $candidate->order,
                    $currentTargetTaskIds
                );
                $testedCandidates++;
                $seenOrders[implode(',', $candidate->order)] = true;
                if (static::isOptimizationImprovement($candidate->metrics, $baselineCandidate->metrics)
                    && static::compareOptimizationMetrics($candidate->metrics, $bestCandidate->metrics) < 0) {
                    $bestCandidate = $candidate;
                }
                if (static::isOptimizationCandidateSafe($candidate->metrics, $baselineCandidate->metrics)) {
                    $searchFrontier[] = $candidate;
                } else {
                    unset($candidate);
                }
            }

            // Малкият сноп ограничава паметта и позволява на равностойни безопасни подредби да преминават през плата.
            if (count($searchFrontier) > 6) {
                usort($searchFrontier, function($a, $b) {
                    return static::compareOptimizationMetrics($a->metrics, $b->metrics);
                });
                $searchFrontier = array_slice($searchFrontier, 0, 6);
            }
        }

        $optimizationDuration = round(microtime(true) - $optimizationStartedAt, 1);
        $hasImprovement = static::isOptimizationImprovement($bestCandidate->metrics, $baselineCandidate->metrics);
        $optimizedOrder = $bestCandidate->order;
        $optimizedLinks = $bestCandidate->packageLinks;
        $optimizedAnchorLinks = $bestCandidate->anchorLinks;
        $baselineIdle = $baselineCandidate->metrics['idleByAsset'];
        $optimizedIdle = $bestCandidate->metrics['idleByAsset'];
        $idleChanges = static::getIdleChanges($baselineIdle, $optimizedIdle);

        $resObj = new stdClass();
        $resObj->func = 'applyOptimizedTaskOrder';
        $resObj->arg = array(
            'order' => $optimizedOrder,
            'currentTaskIds' => $currentTargetTaskIds,
            'packageLinks' => $optimizedLinks,
            'anchorLinks' => $optimizedAnchorLinks,
            'idleMessage' => static::getIdleChangesMessage($idleChanges, 'Предварително оптимизиране.'),
            'idleChanges' => static::getIdleChangesReport($baselineIdle, $optimizedIdle, $idleChanges),
            'idleTotals' => static::getIdleChangesTotals($idleChanges),
            'hasIdleIncrease' => countR($idleChanges['increased']) > 0,
            'hasNetIdleIncrease' => array_sum($idleChanges['increased']) > array_sum($idleChanges['decreased']),
            'optimizationMetrics' => static::getOptimizationMetricsReport($baselineCandidate->metrics, $bestCandidate->metrics),
            'optimizationStats' => array(
                'testedCandidates' => $testedCandidates,
                'duration' => $optimizationDuration,
                'hasImprovement' => $hasImprovement,
            ),
        );

        return array($resObj);
    }


    /**
     * Екшън за преподреждане на разместените операции
     */
    public function act_savereordertasks()
    {
        $success = true;
        $assetId = null;
        $saveReport = null;
        $applyChanges = false;
        $keepForm = false;
        try{
            $this->requireRightFor('savereordertasks');
            $assetId = Request::get('assetId', 'int');
            $applyChanges = (bool)Request::get('apply', 'int');
            expect($hash = Request::get('hash'));
            expect(str::checkHash($hash, 6, 'RO'));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Exception $e){
            reportException($e);
            $success = false;
        }

        if($success){
            $inOrderTasks = Request::get('orderedTasks', 'varchar');
            $inOrderTasks = json_decode($inOrderTasks);

            $manualTimes = Request::get('manualTimes', 'varchar');
            $manualTimes = json_decode($manualTimes, true);
            $manualTimes = planning_TargetTimes::normalizeManualTimes($manualTimes);

            $packageLinks = Request::get('packageLinks', 'varchar');
            $packageLinks = json_decode($packageLinks, true);
            $anchorLinks = Request::get('anchorLinks', 'varchar');
            $anchorLinks = json_decode($anchorLinks, true);
            $orderTaskRecs = array();
            if (countR($inOrderTasks)) {
                $orderQuery = $this->getQuery();
                $orderQuery->in('id', $inOrderTasks);
                $orderQuery->show('id,originId,saoOrder,assetId,state,actualStart,timeStart');
                $orderTaskRecs = $orderQuery->fetchAll();
            }
            foreach ($orderTaskRecs as $task) {
                $hasTime = array_key_exists($task->id, $manualTimes['expectedTimeStart']) || array_key_exists($task->id, $manualTimes['expectedTimeEnd']);
                if ($hasTime && ($task->assetId != $assetId || in_array($task->state, array('active', 'wakeup', 'closed')))) {
                    core_Statuses::newStatus("Целевото време на започната/приключена операция Opr{$task->id} или операция на друга машина не може да бъде променяно от тази форма", 'error');
                    $success = false;
                    $keepForm = true;
                }
            }
            $requiredPackageLinks = planning_TaskConstraints::getSameResourceJobPackageLinks($orderTaskRecs, $assetId);
            $packageLinks = planning_TaskManualOrderPerAssets::sanitizePackageLinks(
                $inOrderTasks,
                planning_TaskConstraints::mergeRequiredPackageLinks($requiredPackageLinks, $packageLinks)
            );
            $anchorLinks = planning_TaskManualOrderPerAssets::sanitizeAnchorLinks(
                $inOrderTasks,
                $anchorLinks,
                $packageLinks
            );

            $problemTaskIds = array();
            if (!planning_TaskConstraints::validateManualOrder($assetId, $inOrderTasks, $problemTaskIds, array(), $packageLinks, $anchorLinks)) {
                $problemHandles = array();
                foreach ($problemTaskIds as $problemTaskId) {
                    $problemHandles[] = '#' . $this->getHandle($problemTaskId);
                }
                core_Statuses::newStatus('Подредбата не може да бъде записана, защото операция е поставена пред започната операция или редът/пакетна връзка противоречат на технологична зависимост: ' . implode(', ', $problemHandles), 'error');
                $success = false;
            }

            if ($success) {
                $saveReport = static::getManualOrderPreviewReport(
                    $assetId,
                    $inOrderTasks,
                    $packageLinks,
                    $anchorLinks,
                    $manualTimes
                );
                if (!empty($saveReport['targetConflicts'])) {
                    core_Statuses::newStatus(planning_TargetTimes::formatConflicts($saveReport['targetConflicts']), 'error');
                    $success = false;
                    $keepForm = true;
                }
            }

            if ($success && $applyChanges) {

                // Ако има ръчно зададени желани времена, ще се запишат в операциите
                $Tasks = cls::get('planning_Tasks');
                $countSavedManualTasks = 0;

                foreach ($inOrderTasks as $i => $taskId){
                    $save = false;
                    $rec = $Tasks->fetch($taskId, '*', false);
                    if (!is_object($rec)) continue;
                    if(array_key_exists($taskId, (array) ($manualTimes['expectedTimeStart'] ?? array()))){
                        $rec->timeStart = $manualTimes['expectedTimeStart'][$taskId];
                        $save = true;
                    } elseif(array_key_exists($taskId, (array) ($manualTimes['expectedTimeEnd'] ?? array()))){
                        $rec->timeStart = $manualTimes['expectedTimeEnd'][$taskId] ? dt::addSecs(-1 * $rec->calcedCurrentDuration, $manualTimes['expectedTimeEnd'][$taskId]) : null;
                        $save = true;
                    }

                    if($save){
                        $countSavedManualTasks++;
                        $rec->targetStartBy = core_Users::getCurrent();
                        $Tasks->save_($rec, 'timeStart,targetStartBy');
                        $Tasks->logWrite('Задаване на желано начало', $rec->id);
                    }
                }

                if($countSavedManualTasks){
                    core_Statuses::newStatus("Задаване на желано начало на|*  {$countSavedManualTasks} |операции|*");
                }

                $this->reorderIdleBaseline = static::getIdleSecondsByAsset();
                planning_TaskManualOrderPerAssets::force($assetId, $inOrderTasks, $packageLinks, $anchorLinks);
                planning_TaskManualOrderPerAssets::refreshCommittedTask($assetId, $inOrderTasks, $orderTaskRecs);
                $this->forceCalcTimes = true;

                // Изчислението е синхронно както в стария, така и в новия процес. Изпълнението
                // му тук позволява AJAX отговорът да съдържа четимото сравнение преди пренасочването.
                $saveReport = $this->recalcReorderedTasksAndGetReport();

                core_Cache::remove('planning_Tasks', "reorderAsset{$assetId}");
                $cu = core_Users::getCurrent();
                core_Permanent::remove("folderFilter{$this->className}|{$cu}");
                core_Permanent::remove("isReorderingTasks|{$assetId}|{$cu}");
            }
        } else {
            core_Statuses::newStatus("Нямате права за преподреждане|*!", 'error');
        }

        $res = array();
        $resObj = new stdClass();
        if ($success && !$applyChanges && is_array($saveReport)) {
            $resObj->func = 'previewTaskOrderReport';
            $resObj->arg = $saveReport;
        } elseif ($success && $applyChanges) {
            $resObj->func = 'appliedTaskOrder';
            $resObj->arg = array('url' => toUrl(array($this, 'list', 'assetId' => $assetId)));
        } elseif ($keepForm) {
            $resObj->func = 'taskOrderValidationError';
            $resObj->arg = array();
        } else {
            $resObj->func = 'redirect';
            $resObj->arg = array('url' => toUrl(array($this, 'list', 'assetId' => $assetId)));
        }
        $res[] = $resObj;

        // Показване на статусите веднага
        $hitTime = Request::get('hitTime', 'int');
        $idleTime = Request::get('idleTime', 'int');
        $statusData = status_Messages::getStatusesData($hitTime, $idleTime);
        $res = array_merge($res, (array) $statusData);

        return $res;
    }


    /**
     * Записва персоналните ширини на колоните за конкретното оборудване
     */
    public function act_savereordercolumnwidths()
    {
        expect(Request::get('ajax_mode'));
        $this->requireRightFor('savereordercolumnwidths');
        expect($assetId = Request::get('assetId', 'int'));
        expect($hash = Request::get('hash'));
        expect(str::checkHash($hash, 6, 'CW'));

        $widths = json_decode(Request::get('widths', 'text'), true);
        expect(is_array($widths));
        $safeWidths = array();
        foreach ((array)$widths as $fieldName => $width) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $fieldName)) continue;

            $safeWidths[$fieldName] = max(30, min(3000, (int)$width));
        }
        core_Settings::setValues(
            "planningTaskCols::{$assetId}",
            array('widths' => $safeWidths),
            core_Users::getCurrent()
        );

        return array();
    }


    /**
     * Екшън за редактиране на забележката на операцията
     */
    public function act_editnotes()
    {
        expect(Request::get('ajax_mode'));
        $this->requireRightFor('edit');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('edit', $rec);
        $notes = Request::get('notes', 'varchar');

        $rec->notes = $notes;
        $this->save_($rec, 'notes');
        $this->logWrite('Промяна на забележка', $rec->id);

        // Показване на статусите веднага
        $res = array();
        $resObj = new stdClass();
        $resObj->func = 'html';
        $resObj->arg = array('id' => "notesHolder{$rec->id}", 'html' => core_Type::getByName('varchar')->toVerbal($notes), 'replace' => true);
        $res[] = $resObj;

        return $res;
    }


    /**
     * Връща Хтмл с потребителите разглеждащи преподреждането на операциите
     *
     * @param int $assetId
     * @return string
     */
    private function getEditWatchHtml($assetId)
    {
        $cu = core_Users::getCurrent();
        core_Permanent::set("isReorderingTasks|{$assetId}|{$cu}", $cu, 5);

        $res  = array();
        $editedCache = core_Permanent::getLikeKey("isReorderingTasks|{$assetId}|");
        foreach ($editedCache as $userId){
            $res[$userId] = "<span class='otherEditors'>" . core_Users::getNick($userId) . "</span>";
        }
        unset($res[$cu]);

        return countR($res) ? implode('', $res) : ' ';
    }


    /**
     * Кои потребители текущо са отворили преподреждането на операциите
     *
     * @return array
     */
    public function act_reorderTaskWatch()
    {
        expect(Request::get('isReorder'));
        expect($assetId = Request::get('assetId', 'varchar'));
        $this->requireRightFor('savereordertasks', (object) array('assetId' => (int)$assetId));
        $otherEditorsHtml = $this->getEditWatchHtml($assetId);

        $resObj = new stdClass();
        $resObj->func = 'html';
        $resObj->arg = array('id' => "editWatchHolder", 'html' => $otherEditorsHtml, 'replace' => true);

        return array($resObj);
    }


    /**
     * Връща папките на системите, в които може да се пусне сигнала
     *
     * @param stdClass $rec
     * @return array
     */
    public function getIssueSystemFolders_($rec)
    {
        $rec = $this->fetchRec($rec);
        if ($Driver = cat_Products::getDriver($rec->productId)) {
            $pData = $Driver->getProductionData($rec->productId);

            return isset($pData['supportSystemFolderId']) ? array($pData['supportSystemFolderId']) : array();
        }

        return array();
    }


    /**
     * Връща запис с подразбиращи се данни за сигнала
     *
     * @param int $id Кой е пораждащия комит
     * @return stdClass за cal_Tasks
     * @see support_IssueCreateIntf
     */
    public function getDefaultIssueRec_($id)
    {
        $rec = $this->fetchRec($id);

        return (object)array('title' => tr('Към|*: ') . doc_Containers::getDocument($rec->originId)->getTitleById());
    }


    /**
     * Екшън за смяна на оборудването
     */
    public function act_changeAsset()
    {
        $this->requireRightFor('pasteselected');
        $assetId = Request::get('assetId', 'int');
        expect($hash = Request::get('hash'));
        expect(str::checkHash($hash, 6, 'PT'));

        $selectedIds = Request::get('selectedIds');
        $selectedIds = json_decode($selectedIds);
        expect(countR($selectedIds));

        // Подготовка на формата за избор на дестинация
        $form = cls::get('core_Form');
        $form->title = "Преместване на избрани операции от|* " . cls::get('planning_AssetResources')->getFormTitleLink($assetId);
        $form->info = "<div class='formCustomInfo'>" . tr('Преместване на') . ":<br>";
        foreach ($selectedIds as $selectId){
            $selectedTaskTitle = $this->getAlternativeTitle($selectId);
            $selectedTaskSingleUrl = $this->getSingleUrlArray($selectId);
            $form->info .= (countR($selectedTaskSingleUrl) ? ht::createLink($selectedTaskTitle, $selectedTaskSingleUrl, false, "ef_icon={$this->getSingleIcon($selectId)}") : $selectedTaskTitle) . "<br>";
        }
        $form->info .= "</div>";
        $form->FLD('newAssetId', 'key(mvc=planning_AssetResources,select=shortName, allowEmpty)', 'caption=Към,mandatory,silent,removeAndRefreshForm=afterId');
        $form->FLD('after', 'int', 'caption=След,placeholder=Първа за оборудването,input=hidden,maxRadio=1');

        // В кои центрове участва избраното оборудване
        $assetClassId = planning_AssetResources::getClassId();
        $aQuery = planning_AssetResourceFolders::getQuery();
        $aQuery->where("#objectId = {$assetId} AND #classId = {$assetClassId}");
        $aQuery->show('folderId');
        $folderIds = arr::extractValuesFromArray($aQuery->fetchAll(), 'folderId');

        // Извличане на другите оборудвания към същите центрове на дейност
        $aQuery1 = planning_AssetResourceFolders::getQuery();
        $aQuery1->where("#classId = {$assetClassId} AND #coverClass = " . planning_Centers::getClassId());
        $aQuery1->EXT('coverClass', 'doc_Folders', 'externalKey=folderId');
        $aQuery1->show('objectId');
        if(countR($folderIds)){
            $aQuery1->in('folderId', $folderIds);
        } else {
            $aQuery1->where("1=2");
        }

        // Групиране на оборудванията в секции от същите или от други центрове на дейност
        $options = array();
        $assetsInSameFolder = arr::extractValuesFromArray($aQuery1->fetchAll(), 'objectId');
        foreach($assetsInSameFolder as $aId){
            $options[$aId] = planning_AssetResources::getTitleById($aId);
        }
        $form->setOptions('newAssetId', array('' => '') + $options);
        $form->input(null, 'silent');
        $form->input();

        $rec = $form->rec;
        if(isset($rec->newAssetId)){
            $form->setField('after', 'input');

            $taskOptions = array();
            $taskAssets = planning_AssetResources::getAssetTaskOptions($rec->newAssetId, true);

            $manualPlanning = planning_Setup::get('MANUAL_ORDER_IN_ASSET');
            $placeWithActualStartFirst = ($manualPlanning == 'no');
            $orderedTaskAssets = planning_TaskManualOrderPerAssets::getOrderedRecs($rec->newAssetId, $taskAssets, $placeWithActualStartFirst);
            foreach ($orderedTaskAssets as $tRec){
                $taskOptions[$tRec->id] = $this->getAlternativeTitle($tRec);
            }

            $form->setOptions('after', array('' => '') + $taskOptions);
        }

        if($form->isSubmitted()){

            $tQuery = static::getQuery();
            $tQuery->in('id', $selectedIds);
            $taskFullArr = $tQuery->fetchAll();

            // От избраните ПО се проверява, кои могат да се поставят след посочената
            $tasksToMove = $tasksNotToMove = array();
            array_walk($taskFullArr, function($a) use($rec, &$tasksToMove, &$tasksNotToMove){
                $allowedAssetArr = array();
                if($Driver = cat_Products::getDriver($a->productId)) {
                    $productionData = $Driver->getProductionData($a->productId);
                    if (is_array($productionData['fixedAssets'] ?? null)) {
                        $allowedAssetArr = $productionData['fixedAssets'];
                    }
                }

                // Трябва да са в същия ЦД и машината на операцията да е от позволените
                $allowedAssetArr = countR($allowedAssetArr) ? $allowedAssetArr : array_keys(planning_AssetResources::getByFolderId($a->folderId, $a->assetId, 'planning_Tasks', true));
                if(in_array($rec->newAssetId, $allowedAssetArr)){
                    $tasksToMove[$a->id] = $a;
                } else {
                    $tasksNotToMove[$a->id] = "#" . $this->getHandle($a->id);
                }
            });

            $moveIds = array();
            foreach ($selectedIds as $selectedId) {
                if (isset($tasksToMove[$selectedId])) {
                    $moveIds[] = $selectedId;
                }
            }

            $newManualOrder = array_values(array_diff(array_keys($taskOptions), $moveIds));
            $insertPosition = 0;
            if (isset($rec->after)) {
                $afterKey = array_search($rec->after, $newManualOrder);
                $insertPosition = ($afterKey === false) ? count($newManualOrder) : $afterKey + 1;
            }
            array_splice($newManualOrder, $insertPosition, 0, $moveIds);

            $problemTaskIds = array();
            $taskAssetOverrides = countR($moveIds) ? array_fill_keys($moveIds, $rec->newAssetId) : array();
            if (!planning_TaskConstraints::validateManualOrder($rec->newAssetId, $newManualOrder, $problemTaskIds, $taskAssetOverrides)) {
                $problemHandles = array();
                foreach ($problemTaskIds as $problemTaskId) {
                    $problemHandles[] = '#' . $this->getHandle($problemTaskId);
                }
                $form->setError('after', 'Преместването не може да бъде записано, защото противоречи на технологична зависимост: ' . implode(', ', $problemHandles));
            }

            if (!$form->gotErrors()) {
                $movedArr = array();
                foreach ($tasksToMove as $tRec){
                    $tRec->prevAssetId = $tRec->assetId;
                    $tRec->assetId = $rec->newAssetId;
                    $tRec->modifiedOn = dt::now();
                    $tRec->modifiedBy = core_Users::getCurrent();
                    $tRec->orderByAssetId = null;
                    $tRec->expectedTimeStart = null;
                    $tRec->expectedTimeEnd = null;
                    $tRec->planningError = null;
                    $tRec->gapData = null;

                    $this->save_($tRec, 'assetId,prevAssetId,modifiedBy,modifiedOn,orderByAssetId,expectedTimeStart,expectedTimeEnd,planningError,gapData');
                    $this->logWrite("Преместване на друго оборудване", $tRec->id);
                    $movedArr[] = "#" . $this->getHandle($tRec->id);
                }

                if (countR($movedArr)) {
                    planning_TaskManualOrderPerAssets::force($rec->newAssetId, $newManualOrder);
                    $this->forceCalcTimes = true;
                }

                if(countR($movedArr)){
                    $msgPart = isset($rec->after) ? "|са преместени след|* #{$this->getHandle($rec->after)}" : "са премести като първи за оборудването";
                    $implodedMoved = implode(', ', $movedArr);
                    core_Statuses::newStatus("Операциите|*: {$implodedMoved} {$msgPart}", 'notice', null, 180);
                }

                if(countR($tasksNotToMove)){
                    $implodedNotMoved = implode(', ', $tasksNotToMove);
                    core_Statuses::newStatus("Следните операции не могат да се преместят след избраната|*: {$implodedNotMoved}", 'warning', null, 180);
                }

                if($form->cmd == 'saveAndRed'){
                    $nUrl = getRetUrl();
                    $nUrl['assetId'] = $rec->newAssetId;
                    unset($nUrl['ret_url']);

                    redirect($nUrl, false, 'Отворено е новото оборудване');
                }

                followRetUrl();
            }
        }

        $form->toolbar->addSbBtn('Премести', 'save', 'ef_icon = img/16/move.png, title=Преместване и оставане в текущото оборудване');
        $form->toolbar->addSbBtn('Премести и отиди', 'saveAndRed', 'ef_icon = img/16/move.png, title=Преместване и отваряне на друго оборудване');
        $form->toolbar->addBtn('Отказ', getRetUrl(), 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');

        // Рендиране на опаковката
        $tpl = $this->renderWrapping($form->renderHtml());

        return $tpl;
    }


    /**
     * След извличане на записите от базата данни
     */
    protected static function on_AfterPrepareListRecs(core_Mvc $mvc, $data)
    {
        if(!Mode::is('isReorder') || !countR($data->recs ?? array())) return;

        uasort($data->recs, function($a, $b) {
            $startedA = !empty($a->actualStart) && $a->state != 'stopped';
            $startedB = !empty($b->actualStart) && $b->state != 'stopped';
            if ($startedA != $startedB) return $startedA ? -1 : 1;
            if ($startedA && $a->actualStart != $b->actualStart) {
                return strcmp($a->actualStart, $b->actualStart);
            }

            $startA = !empty($a->expectedTimeStart) ? $a->expectedTimeStart : planning_TaskConstraints::NOT_PLANNABLE;
            $startB = !empty($b->expectedTimeStart) ? $b->expectedTimeStart : planning_TaskConstraints::NOT_PLANNABLE;
            if ($startA != $startB) return strcmp($startA, $startB);

            $endA = !empty($a->expectedTimeEnd) ? $a->expectedTimeEnd : planning_TaskConstraints::NOT_PLANNABLE;
            $endB = !empty($b->expectedTimeEnd) ? $b->expectedTimeEnd : planning_TaskConstraints::NOT_PLANNABLE;
            if ($endA != $endB) return strcmp($endA, $endB);

            $orderA = $a->orderByAssetId ?? PHP_INT_MAX;
            $orderB = $b->orderByAssetId ?? PHP_INT_MAX;
            if ($orderA != $orderB) {
                return ($orderA < $orderB) ? -1 : 1;
            }

            return ($a->id < $b->id) ? -1 : 1;
        });
    }


    /**
     * Кои са полетата за опаковките, за които ще се логва
     *
     * @return array
     */
    public static function getPackagingFields_()
    {
        return array('labelPackagingId' => 'labelPackagingId', 'indPackagingId' => 'indPackagingId');
    }
}
