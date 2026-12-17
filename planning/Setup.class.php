<?php


/**
 *  Стартов сериен номер при производствените операции
 */
defIfNot('PLANNING_TASK_SERIAL_COUNTER', 1000);


/**
 * Широчина на превюто на артикула в етикета
 */
defIfNot('PLANNING_TASK_LABEL_PREVIEW_WIDTH', 90);


/**
 * Допустим толеранс за втората мярка в протокола за производство
 */
defIfNot('PLANNING_PNOTE_SECOND_MEASURE_TOLERANCE_WARNING', 0.1);


/**
 * Отчитане на теглото в ПО->Режим
 */
defIfNot('PLANNING_TASK_WEIGHT_MODE', 'yes');


/**
 * Отчитане на теглото в ПО->Режим
 */
defIfNot('PLANNING_TASK_FAST_PROGRESS_BTN', 'no');


/**
 * Височина на превюто на артикула в етикета
 */
defIfNot('PLANNING_TASK_LABEL_PREVIEW_HEIGHT', 170);


/**
 * Детайлно влагане по подразбиране
 */
defIfNot('PLANNING_CONSUMPTION_USE_AS_RESOURCE', 'yes');


/**
 * Може ли да се оттеглят старите протоколи за производство, ако има нови
 */
defIfNot('PLANNING_PRODUCTION_NOTE_REJECTION', 'no');


/**
 * Име за показване на неопределения център на дейност
 */
defIfNot('PLANNING_UNDEFINED_CENTER_DISPLAY_NAME', 'Неопределен');


/**
 * Автоматично приключване на активни задания към затворени артикули->При Заскладено/Планирано
 */
defIfNot('PLANNING_JOB_AUTO_COMPLETION_PERCENT', '');


/**
 * Автоматично приключване на активни задания към затворени артикули->Без нови контиращи документи в нишката
 */
defIfNot('PLANNING_JOB_AUTO_COMPLETION_DELAY', dt::SECONDS_IN_MONTH);


/**
 * За колко време напред да се планират производствените операции към машината
 */
defIfNot('PLANNING_ASSET_HORIZON', 3 * dt::SECONDS_IN_MONTH);


/**
 * Приоритет при попълване на количеството в протокола за производство
 */
defIfNot('PLANNING_PRODUCTION_NOTE_PRIORITY', 'bom');


/**
 * Дефолтна производствена мярка на нормата
 */
defIfNot('PLANNING_PRODUCTION_RATE_DEFAULT_MEASURE', '');


/**
 * Дефолтна папка за създаване на нови производствени етапи
 */
defIfNot('PLANNING_DEFAULT_PRODUCTION_STEP_FOLDER_ID', '');


/**
 * Минимално време за продължителност на ПО
 */
defIfNot('PLANNING_MIN_TASK_DURATION', 5*60);


/**
 * Показване на предишно задание в ПО
 */
defIfNot('PLANNING_SHOW_PREVIOUS_JOB_FIELD_IN_TASK', 'yes');


/**
 * Колко време след приключване на ПО може да се въвежда прогрес по нея
 */
defIfNot('PLANNING_TASK_PROGRESS_ALLOWED_AFTER_CLOSURE', 60 * 60 * 24 * 5);


/**
 * Колко време след приключване на ПО може да се произведе ДРУГ артикул
 */
defIfNot('PLANNING_TASK_PRODUCTION_PROGRESS_ALLOWED_AFTER_CLOSURE', 60 * 60 * 24 * 30);


/**
 * Да се показва ли предупреждение при дублирани серийни номера в ПО
 */
defIfNot('PLANNING_WARNING_DUPLICATE_TASK_PROGRESS_SERIALS', 'yes');


/**
 * Използване на един производствен номер в различни Операции
 */
defIfNot('PLANNING_ALLOW_SERIAL_IN_DIFF_TASKS', 'yes');


/**
 * Показване на статус при разминаване на нетото в ПО->Предупреждение
 */
defIfNot('PLANNING_TASK_NET_WEIGHT_WARNING', 0.05);


/**
 * Задаване на оператори в прогреса на ПО
 */
defIfNot('PLANNING_TASK_PROGRESS_OPERATOR', 'lastAndMandatory');


/**
 * Макс бруто тегло при въвеждане на прогрес в ПО
 */
defIfNot('PLANNING_TASK_PROGRESS_MAX_BRUT_WEIGHT', '100000');


/**
 * Поле което да определя опресняване на кеширането на артикула в заданието
 */
defIfNot('PLANNING_JOB_DEFAULT_INVALIDATE_PRODUCT_CACHE_ON_CHANGE', 'yes');


/**
 * Добавяне на бърз прогрес за оставащото в листа на ПО->Избор
 */
defIfNot('PLANNING_SHOW_SALE_IN_TASK_LIST', 'no');


/**
 * До колко предходни операции да се показват в сингъла и листа
 */
defIfNot('PLANNING_SHOW_PREVIOUS_TASK_BLOCKS', '2');


/**
 * Стратегия за подреждане на операциите в заданието
 */
defIfNot('PLANNING_SORT_TASKS_IN_JOB_STRATEGY', '');


/**
 * Операция от Етап в рецепта - Влагане на предходния и вложените Етапи->Планиране
 */
defIfNot('PLANNING_INPUT_PREVIOUS_BOM_STEP', 'yes');


/**
 * Настройки на полета за получил/предал в ПВ и ПВР
 */
defIfNot('PLANNING_SHOW_SENDER_AND_RECEIVER_SETTINGS', 'no');


/**
 * Дефолтен хоризонт на показването резервните части
 */
defIfNot('PLANNING_SPARE_PARTS_HORIZON_IN_LIST', 3);


/**
 * Дефолтен хоризонт на показването резервните части
 */
defIfNot('PLANNING_SPARE_PARTS_HORIZON_IN_LIST', 3);


/**
 * Състояние на ПО след автоматично създаване от Рецепта
 */
defIfNot('PLANNING_AUTO_CREATE_TASK_STATE', 'pending');


/**
 * Подредба на колонки в листа на операциите->Падредба
 */
defIfNot('PLANNING_ORDER_TASK_PARAMS_IN_LIST', '');


/**
 * Подредба на колонки в листа на операциите->Скриване
 */
defIfNot('PLANNING_ORDER_TASK_PARAMS_HIDE_IN_LIST', '');


/**
 * Колко да е изчакването между предходни операции->В една локация
 */
defIfNot('PLANNING_TASK_OFFSET_IN_SAME_LOCATION', '7200');


/**
 * Колко да е изчакването между предходни операции->В различна локация
 */
defIfNot('PLANNING_TASK_OFFSET_IN_OTHER_LOCATION', '86400');


/**
 * Минимално време между задачите смятащо се за дупка
 */
defIfNot('PLANNING_MIN_TIME_FOR_GAP', 3600);


/**
 * Изтриване на редове от ПП с очаквано количество по рецепта/за влагане->Избор
 */
defIfNot('PLANNING_PRODUCTION_DELETE_SYSTEM_DETAILS', 'no');


/**
 * САМО ръчно подреждане на операциите на оборудването->Избор
 */
defIfNot('PLANNING_MANUAL_ORDER_IN_ASSET', 'no');


/**
 * Минимално сходство на планиращите параметри за автоматично групиране
 */
defIfNot('PLANNING_TASK_PARAM_GROUP_SIMILARITY', 0.75);


/**
 * Максимална разлика между падежите за автоматично групиране по планиращи параметри->Дни
 */
defIfNot('PLANNING_TASK_PARAM_GROUP_DAYS', 7);


/**
 * Колко индивидуални бутони за субпродукти да се показват в ПО->Брой
 */
defIfNot('PLANNING_TASK_SUB_PRODUCT_MIN_BUTTONS', '5');


/**
 * До кога след приключване на заданието да се контират протоколи за влагане и връщане->Време
 */
defIfNot('PLANNING_ALLOW_STORE_DOCS_IN_JOB', '0');


/**
 * Автоматично добавяне на артикули от Протокол за влагане (на Заявка) в ПО->Избор
 */
defIfNot('PLANNING_AUTO_ADD_CONVERTABLE_TO_TASK', 'yes');


/**
 * При печат на ПП да се показва изображението на артикула->Избор
 */
defIfNot('PLANNING_PRODUCT_IMAGE_IN_PRODUCTION_NOTE_PRINTING', 'no');


/**
 * Пренасяне на описанията на артикулите от рецептата
 */
defIfNot('PLANNING_BOM_TRANSFER_NOTES', 'no');


/**
 * Пренасяне на забележките от рецептата
 */
defIfNot('PLANNING_BOM_TRANSFER_RECIPE_NOTES', 'no');


/**
 * Роли, които виждат начислените минути за заработка
 */
defIfNot('PLANNING_SHOW_IND_TIME_ROLES', '');


/**
 * Известие за липса на първа продукция по задание->Толеранс
 */
defIfNot('PLANNING_JOB_FIRST_OUTPUT_TOLERANCE', 3 * 24 * 60 * 60);


/**
 * Известие за липса на първа продукция по задание->Роли/екипи
 */
defIfNot('PLANNING_JOB_FIRST_OUTPUT_NOTIFY_ROLES', '');



/**
 * Производствено планиране - инсталиране / деинсталиране
 *
 *
 * @category  bgerp
 * @package   planning
 *
 * @author    Milen Georgiev <milen@download.bg> и Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class planning_Setup extends core_ProtoSetup
{
    /**
     * Версия на пакета
     */
    public $version = '0.1';


    /**
     * Необходими пакети
     */
    public $depends = 'cat=0.1';


    /**
     * Мениджър - входна точка в пакета
     */
    public $startCtr = 'planning_Wrapper';


    /**
     * Екшън - входна точка в пакета
     */
    public $startAct = 'planning_DirectProductionNote';


    /**
     * Описание на модула
     */
    public $info = 'Производствено планиране';


    /**
     * Описание на конфигурационните константи за този модул
     */
    public $configDescription = array(
        'PLANNING_TASK_SERIAL_COUNTER' => array('int', 'caption=Производствени операции->Стартов сериен номер'),
        'PLANNING_TASK_LABEL_PREVIEW_WIDTH' => array('int', 'caption=Превю на артикула в етикета->Широчина,unit=px'),
        'PLANNING_TASK_LABEL_PREVIEW_HEIGHT' => array('int', 'caption=Превю на артикула в етикета->Височина,unit=px'),
        'PLANNING_CONSUMPTION_USE_AS_RESOURCE' => array('enum(yes=Да,no=Не)', 'caption=Детайлно влагане по подразбиране->Избор'),
        'PLANNING_PRODUCTION_NOTE_REJECTION' => array('enum(no=Забранено,yes=Позволено)', 'caption=Оттегляне на стари протоколи за производство ако има нови->Избор'),
        'PLANNING_UNDEFINED_CENTER_DISPLAY_NAME' => array('varchar', 'caption=Неопределен център на дейност->Име'),
        'PLANNING_PNOTE_SECOND_MEASURE_TOLERANCE_WARNING' => array('percent(Min=0,Max=1)', 'caption=Толеранс за разминаване между очакваното съответствие в протоколите за производство->Предупреждение'),
        'PLANNING_TASK_WEIGHT_MODE' => array('enum(no=Изключено,yes=Включено)', 'caption=Отчитане на теглото в ПО->Режим'),
        'PLANNING_JOB_AUTO_COMPLETION_DELAY' => array('time', 'caption=Автоматично приключване на Задание без нови контиращи документи->Повече от'),
        'PLANNING_JOB_AUTO_COMPLETION_PERCENT' => array('percent(Min=0)', 'placeholder=Никога,caption=Автоматично приключване на Задание без нови контиращи документи->И Заскладено над,callOnChange=planning_Setup::setJobAutoClose'),
        'PLANNING_PRODUCTION_NOTE_PRIORITY' => array('enum(bom=Рецепта,expected=Вложено)', 'caption=Приоритет за попълване на количеството на материалите в протокол за производство->Източник'),
        'PLANNING_PRODUCTION_RATE_DEFAULT_MEASURE' => array('set(secsPer10=Секунди за|* 10 (|мярка|*),secsPer100=Секунди за|* 100 (|мярка|*),secsPer1000=Секунди за|* 1000 (|мярка|*),minPer1=Минути за (мярка),per1Min=(Мярка) за минута,minPer10=Минути за|* 10 (|мярка|*),minPer100=Минути за|* 100 (|мярка|*),minPer1000=Минути за|* 1000 (|мярка|*),hoursPer1=Часове за (мярка),per1Hour=(Мярка) за час,per8Hour=|*(|Мярка) за|* 8 |часа)', 'caption=Допълнителни разрешени производствени норми освен "Секунди за (мярка)"->Избор'),
        'PLANNING_DEFAULT_PRODUCTION_STEP_FOLDER_ID' => array('key2(mvc=doc_Folders,select=title,coverClasses=cat_Categories,allowEmpty)', 'caption=Дефолтна папка за създаване на нов производствен етап от рецепта->Избор'),
        'PLANNING_ASSET_HORIZON' => array('time', 'caption=Планиране на производствени операции към оборудване->Хоризонт'),
        'PLANNING_MIN_TASK_DURATION' => array('time', 'caption=Планиране на производствени операции към оборудване->Мин. прод.'),
        'PLANNING_TASK_PROGRESS_OPERATOR' => array('enum(lastAndMandatory=Последно въведен (и задължително),lastAndOptional=Последно въведен (и опционално),emptyAndMandatory=Празно (и задължително),emptyAndOptional=Празно (и опционално),current=Текущ оператор)', 'caption=Задаване на оператори в прогреса на ПО->Оператори,customizeBy=taskWorker|ceo'),
        'PLANNING_SHOW_PREVIOUS_JOB_FIELD_IN_TASK' => array('enum(yes=Показване,no=Скриване)', 'caption=Показване на предишно задание в ПО->Избор'),
        'PLANNING_TASK_PROGRESS_ALLOWED_AFTER_CLOSURE' => array('time', 'caption=Колко време след приключване на ПО може да се въвежда прогрес по нея->Време'),
        'PLANNING_TASK_PRODUCTION_PROGRESS_ALLOWED_AFTER_CLOSURE' => array('time', 'caption=Колко време след приключване на ПО може да се произведе ДРУГ артикул->Време'),
        'PLANNING_WARNING_DUPLICATE_TASK_PROGRESS_SERIALS' => array('enum(yes=Разрешено - с предупреждение,no=Разрешено - без предупреждение)', 'caption=Повторение на един производствен номер в рамките на една Операция->Избор'),
        'PLANNING_ALLOW_SERIAL_IN_DIFF_TASKS' => array('enum(yes=Разрешено,no=Забранено)', 'caption=Използване на един производствен номер в различни Операции->Избор'),
        'PLANNING_TASK_NET_WEIGHT_WARNING' => array('percent(Min=0,Max=1)', 'caption=Показване на статус при разминаване на нетото в ПО->Предупреждение'),
        'PLANNING_TASK_PROGRESS_MAX_BRUT_WEIGHT' => array('int(Min=0)', 'caption=Максимално допустимо бруто тегло в прогреса на ПО->Максимално до,unit=кг'),
        'PLANNING_SHOW_SALE_IN_TASK_LIST' => array('enum(yes=Да,no=Не)', 'caption=Показване на продажбата в списъка на ПО->Избор'),
        'PLANNING_JOB_DEFAULT_INVALIDATE_PRODUCT_CACHE_ON_CHANGE' => array('enum(yes=Да,no=Не)', 'caption=Обновяване на параметрите на артикула в заданието при Пускане/Събуждане->По подразбиране'),
        'PLANNING_SHOW_PREVIOUS_TASK_BLOCKS' => array('int(min=0)', 'caption=За колко от предходните Операции да се визуализира готовността->Брой'),
        'PLANNING_SORT_TASKS_IN_JOB_STRATEGY' => array('class(interface=planning_OrderTasksInJobStrategyIntf,select=title)', 'caption=Подреждане на операциите в заданието->Стратегия'),
        'PLANNING_INPUT_PREVIOUS_BOM_STEP' => array('enum(yes=Влагат се,no=Не се влагат)', 'caption=Операция от Етап в рецепта - Влагане на предходния и вложените Етапи->Планиране'),
        'PLANNING_SHOW_SENDER_AND_RECEIVER_SETTINGS' => array('enum(no=Скриване,yes=Показване,yesDefault=Показване с дефолт)', 'caption=Полета за получил/предал в Протоколите за влагане/връщане->Избор'),
        'PLANNING_SPARE_PARTS_HORIZON_IN_LIST' => array('int(Min=0)', 'caption=Планирани наличности на резервните части->Месеци напред'),
        'PLANNING_AUTO_CREATE_TASK_STATE' => array('enum(pending=Заявка,draft=Чернова)', 'caption=Състояние на ПО след автоматично създаване от Рецепта->Състояние'),
        'PLANNING_ORDER_TASK_PARAMS_IN_LIST' => array('table(columns=paramId,captions=Параметър)', 'caption=Подредба на колонки в листа на операциите->Показване в ред,customizeBy=taskSee|ceo'),
        'PLANNING_ORDER_TASK_PARAMS_HIDE_IN_LIST' => array('table(columns=paramId,captions=Параметър)', 'caption=Подредба на колонки в листа на операциите->Скриване,customizeBy=taskSee|ceo'),
        'PLANNING_TASK_OFFSET_IN_SAME_LOCATION' => array('time', 'caption=Изчакване между последователни в Заданието (но на различни машини) операции->В една локация'),
        'PLANNING_TASK_OFFSET_IN_OTHER_LOCATION' => array('time', 'caption=Изчакване между последователни в Заданието (но на различни машини) операции->В различна локация'),
        'PLANNING_MIN_TIME_FOR_GAP' => array('time', 'caption=Минимално време между ПО на една машина приемащо се за дупка->Време'),
        'PLANNING_PRODUCTION_DELETE_SYSTEM_DETAILS' => array('enum(yes=Да,no=Не)', array('caption' => 'Изтриване на редове от ПП с очаквано количество по рецепта/за влагане->Избор')),
        'PLANNING_MANUAL_ORDER_IN_ASSET' => array('enum(yes=Да,no=Не)', array('caption' => 'САМО ръчно подреждане на операциите на оборудването->Избор')),
        'PLANNING_TASK_PARAM_GROUP_SIMILARITY' => array('percent(Min=0,Max=1,decimals=0)', array('caption' => 'Автоматично групиране по планиращи параметри->Минимално съвпадение')),
        'PLANNING_TASK_PARAM_GROUP_DAYS' => array('int(Min=1)', 'caption=Автоматично групиране по планиращи параметри->Период,unit=дни'),
        'PLANNING_TASK_SUB_PRODUCT_MIN_BUTTONS' => array('int(Min=0)', array('caption' => 'Колко индивидуални бутони за субпродукти да се показват в ПО->Брой')),
        'PLANNING_ALLOW_STORE_DOCS_IN_JOB' => array('time', array('caption' => 'До кога след приключване на заданието да се контират протоколи за влагане и връщане->Време')),
        'PLANNING_AUTO_ADD_CONVERTABLE_TO_TASK' => array('enum(no=Изключено,yes=Включено)', array('caption' => 'Автоматично добавяне на артикули от Протокол за влагане (на Заявка) в ПО->Избор')),
        'PLANNING_PRODUCT_IMAGE_IN_PRODUCTION_NOTE_PRINTING' => array('enum(no=Изключено,yes=Включено)', array('caption' => 'При печат на ПП да се показва изображението на артикула->Избор')),
        'PLANNING_TASK_FAST_PROGRESS_BTN' => array('enum(no=Изключено,yes=Включено)', array('caption' => 'Добавяне на бърз прогрес за оставащото в листа на ПО->Избор')),
        'PLANNING_BOM_TRANSFER_NOTES' => array('enum(job=в Заданието,production=в Протокола за производство,yes=в Заданието и Протокола,no=Не се пренасят)', 'caption=Пренасяне от Рецептата в Заданието и Протокола за производство->Описанията на артикулите'),
        'PLANNING_BOM_TRANSFER_RECIPE_NOTES' => array('enum(job=в Заданието,production=в Протокола за производство,yes=в Заданието и Протокола,no=Не се пренася)', 'caption=Пренасяне от Рецептата в Заданието и Протокола за производство->Забележката от рецептата'),
        'PLANNING_SHOW_IND_TIME_ROLES' => array('keylist(mvc=core_Roles,select=role)', 'caption=Виждане на начислените минути за заработка (празно - всички)->Роли'),
        'PLANNING_JOB_FIRST_OUTPUT_TOLERANCE' => array('time(uom=days,suggestions=1 ден|2 дни|3 дни|5 дни|7 дни)', 'caption=Известие за липса на първа продукция по задание->Толеранс'),
        'PLANNING_JOB_FIRST_OUTPUT_NOTIFY_ROLES' => array('keylist(mvc=core_Roles,select=role,groupBy=type)', 'caption=Известие за липса на първа продукция по задание->Роли/екипи'),
    );


    /**
     * Менижиране на формата формата за настройките
     *
     * @param core_Form $configForm
     * @return void
     */
    public function manageConfigDescriptionForm(&$configForm)
    {
        $options = array();
        $params = cat_Params::getTaskParamOptions();
        foreach ($params as $paramId => $name){
            $options["param_{$paramId}"] = $name;
        }

        $additionalFields = arr::make('dependantProgress=Пред.,prevExpectedTimeEnd=Пред. край,expectedTimeStart=Тек. начало,title=Текуща,progress=Прогрес,expectedTimeEnd=Тек. край,nextExpectedTimeStart=След. начало,nextId=Следв.,dueDate=Падеж,originId=Задание,jobQuantity=Тираж (Зад.),plannedQuantity=Тираж (ПО),notes=Забележка,folderId=Папка', true);
        foreach ($additionalFields as $fld => $caption){
            $options[$fld] =  'Списък->' . tr($caption);
        }

        $configForm->setFieldTypeParams('PLANNING_ORDER_TASK_PARAMS_IN_LIST', array('paramId_opt' => array('' => '') + $options + array('_rest_' => 'Списък->Всички')));
        $configForm->setFieldTypeParams('PLANNING_ORDER_TASK_PARAMS_HIDE_IN_LIST', array('paramId_opt' => array('' => '') + $options));
    }


    /**
     * Настройки за Cron
     */
    public $cronSettings = array(
        array(
            'systemId' => 'Recalc Task Start Times',
            'description' => 'Преизчисляване на началото на производствени операции',
            'controller' => 'planning_AssetResources',
            'action' => 'RecalcTaskTimes',
            'period' => 5,
            'timeLimit' => 600,
        ),

        array(
            'systemId' => 'Check Jobs First Output',
            'description' => 'Известие за задания без първа продукция',
            'controller' => 'planning_Jobs',
            'action' => 'CheckFirstOutput',
            'period' => 1440,
            'offset' => 720,
            'timeLimit' => 120,
        ),

        array(
            'systemId' => 'Recalc Task Durations',
            'description' => 'Преизчисляване на продължителноста на производствените операции',
            'controller' => 'planning_TaskConstraints',
            'action' => 'RecalcTaskDuration',
            'period' => 30,
            'timeLimit' => 60,
        ),

        array(
            'systemId' => 'Recalc Task Constraints',
            'description' => 'Преизчисляване на ограниченията на производствените операции',
            'controller' => 'planning_TaskConstraints',
            'action' => 'RecalcTaskConstraints',
            'period' => 5,
            'timeLimit' => 60,
        ),

    );


    /**
     * Списък с мениджърите, които съдържа пакета
     */
    public $managers = array(
        'planning_Steps',
        'planning_Jobs',
        'planning_ConsumptionNotes',
        'planning_ConsumptionNoteDetails',
        'planning_DirectProductionNote',
        'planning_DirectProductNoteDetails',
        'planning_ReturnNotes',
        'planning_ReturnNoteDetails',
        'planning_DisassemblyNote',
        'planning_DisassemblyNoteDetails',
        'planning_Tasks',
        'planning_AssetResources',
        'planning_AssetResourceFolders',
        'planning_ProductionTaskDetails',
        'planning_ProductionTaskProducts',
        'planning_AssetGroups',
        'planning_AssetResourcesNorms',
        'planning_Centers',
        'planning_Hr',
        'planning_WorkCards',
        'planning_Points',
        'planning_GenericMapper',
        'planning_StepConditions',
        'planning_GenericProductPerDocuments',
        'planning_WorkInProgress',
        'planning_AssetGroupIssueTemplates',
        'planning_AssetSparePartsDetail',
        'planning_TaskConstraints',
        'planning_TaskManualOrderPerAssets',
        'planning_AssetScheduleBreaks',
        'migrate::forceBackfillUsedInTask2628',
        'migrate::normalizeHrCodes2639',
        'migrate::backfillTaskOrder2647',
        'migrate::backfillFixedFinalOrder2648',
        'migrate::syncAssetLinkedFolders2651',
    );


    /**
     * Роли за достъп до модула
     */
    public $roles = array(
        array('jobSee'),
        array('job', 'jobSee'),
        array('jobDisassembly', 'jobSee'),
        array('taskSee'),
        array('taskWorker', 'taskSee'),
        array('taskPostProduction', 'taskWorker'),
        array('task', 'taskPostProduction'),
        array('consumption', 'jobSee, taskSee'),
        array('production', 'jobSee, taskSee'),
        array('planning'),
        array('planningMaster', 'planning'),
    );


    /**
     * Връзки от менюто, сочещи към модула
     */
    public $menuItems = array(
        array(3.21, 'Производство', 'Планиране', 'planning_Centers', 'dispatch', 'ceo,planning,production,jobSee,planningAll'),
    );


    /**
     * Дефинирани класове, които имат интерфейси
     */
    public $defClasses = 'planning_reports_ArticlesWithAssignedTasks,planning_interface_ImportTaskProducts,planning_interface_ImportTaskSerial,
                          planning_interface_ImportFromLastBom,planning_interface_StepProductDriver,planning_reports_Workflows,
                          planning_reports_ArticlesProduced,planning_reports_ConsumedItemsByJob,planning_reports_MaterialPlanning,
                          planning_interface_ImportFromPreviousTasks,planning_interface_TopologicalOrderTasksInJob,planning_interface_ImportStep,
                          planning_interface_ImportFromConsignmentProtocol,planning_reports_WasteAndScrapByJobs, planning_reports_WasteAndScrapByTasks';


    /**
     * Инсталиране на пакета
     */
    public function install()
    {
        $html = parent::install();

        // Кофа за снимки
        $html .= fileman_Buckets::createBucket('planningImages', 'Илюстрации в производство', 'jpg,jpeg,png,bmp,gif,image/*,webp', '10MB', 'every_one', 'powerUser');
        $html .= fileman_Buckets::createBucket('workCards', 'Работни карти', 'pdf,jpg,jpeg,png,webp', '200MB', 'powerUser', 'powerUser');

        $Plugins = cls::get('core_Plugins');
        $html .= $Plugins->installPlugin('Екстендър към драйвера за производствени етапи', 'embed_plg_Extender', 'planning_interface_StepProductDriver', 'private');

        // Закачане на плъгина за прехвърляне на собственотст на системни папки към core_Users
        $Plugins = cls::get('core_Plugins');
        $html .= $Plugins->installPlugin('Синхронизиране на незавършеното производство', 'planning_plg_BalanceSync', 'acc_Balances', 'private');

        $config = core_Packs::getConfig('planning');
        if (strlen($config->PLANNING_SORT_TASKS_IN_JOB_STRATEGY) === 0) {
            core_Classes::add('planning_interface_TopologicalOrderTasksInJob');
            $classId = core_Classes::getId('planning_interface_TopologicalOrderTasksInJob');
            core_Packs::setConfig('planning', array('PLANNING_SORT_TASKS_IN_JOB_STRATEGY' => $classId));
        }

        return $html;
    }


    /**
     * Зареждане на данни
     */
    public function loadSetupData($itr = '')
    {
        $res = parent::loadSetupData($itr);

        $showIndTimeRoles = core_Packs::getConfigValue('planning', 'PLANNING_SHOW_IND_TIME_ROLES') ?? '';
        if (strlen($showIndTimeRoles) === 0) {
            core_Packs::setConfig('planning', array('PLANNING_SHOW_IND_TIME_ROLES' => core_Roles::getRolesAsKeylist('hr,task,manager,ceo')));
        }

        return $res;
    }


    /**
     * Може ли потребителя да вижда начислените минути за заработка
     *
     * @param int|null $userId
     * @return bool
     */
    public static function canSeeIndTime($userId = null)
    {
        $allowedRoles = planning_Setup::get('SHOW_IND_TIME_ROLES');
        if (empty($allowedRoles)) return true;

        return haveRole($allowedRoles, $userId);
    }


    /**
     * След промяна на процента за приключване на задание
     */
    public static function setJobAutoClose($Type, $oldValue, $newValue)
    {
        $exRec = core_Cron::getRecForSystemId('Close Old Jobs');
        if (empty($newValue)) {
            if (is_object($exRec)) {
                $exRec->state = 'stopped';
                core_Cron::save($exRec, 'state');
            }
        } elseif (empty($oldValue)) {
            $exRec = core_Cron::getRecForSystemId('Close Old Jobs');
            if ($exRec->state == 'stopped') {
                $exRec->state = 'free';
                core_Cron::save($exRec, 'state');
            } else {
                $rec = new stdClass();
                $rec->systemId = 'Close Old Jobs';
                $rec->description = 'Затваряне на стари задания';
                $rec->controller = 'planning_Jobs';
                $rec->action = 'CloseOldJobs';
                $rec->period = 720;
                $rec->offset = 60;
                $rec->delay = 0;
                $rec->timeLimit = 120;

                core_Cron::addOnce($rec);
            }
        }
    }


    /**
     * Еднократен бекфил на planning_AssetResources::usedInTask за оборудванията,
     * използвани в ПО отпреди добавянето на полето. Отложен през core_CallOnTime,
     * за да не бави изпълнението на setup-а
     *
     * @see planning_AssetResources::callback_BackfillUsedInTask()
     */
    public function forceBackfillUsedInTask2628()
    {
        core_CallOnTime::setCall('planning_AssetResources', 'BackfillUsedInTask', null, dt::addSecs(120));
    }


    /**
     * Добавя папките от таб "Ресурси" в полетата на оборудването, без да премахва данни.
     * Записва в лога липсващите папки и папките без връзка за ръчна проверка.
     */
    public function syncAssetLinkedFolders2651()
    {
        $query = planning_AssetResources::getQuery();
        $query->show('id,assetFolders,systemFolderId,unsortedFolders');
        while ($rec = $query->fetch()) {
            $assetId = (int) ($rec->id ?? 0);
            $linked = planning_AssetResources::getLinkedFolders($assetId, $missingFolderIds);
            if ($missingFolderIds) {
                planning_AssetResources::logNotice('Връзки към липсващи папки: ' . implode(', ', $missingFolderIds), $assetId);
            }
            $onlyInFields = array();
            foreach ($linked as $field => $data) {
                foreach ($data['folders'] as $folderId) {
                    planning_AssetResources::updateFolderField($assetId, $folderId, true);
                }
                $onlyInFields = array_merge($onlyInFields, array_diff(array_keys(keylist::toArray($rec->{$field} ?? null)), array_keys($data['folders']), $missingFolderIds));
            }
            if (countR($onlyInFields)) {
                planning_AssetResources::logNotice('Папки без връзка в таб "Ресурси": ' . implode(', ', $onlyInFields), $assetId);
            }
        }
    }


    /** Различава заварените фиксирани финални от финалните с рецептурно място. */
    public function backfillFixedFinalOrder2648()
    {
        $query = planning_Tasks::getQuery();
        $query->EXT('jobState', 'planning_Jobs', 'externalName=state,remoteKey=containerId,externalFieldName=originId');
        $query->where("#isFinal = 'yes' AND #jobOrderMode = 'fixed' AND #jobState != 'closed'");
        $query->groupBy('originId');
        $query->show('originId');
        while ($row = $query->fetch()) {
            planning_Tasks::backfillFixedFinalOrder($row->originId ?? null);
            core_App::setTimeLimit(120);
        }
    }


    /** Попълва режима на подредба, без да мести заварените операции. */
    public function backfillTaskOrder2647()
    {
        $tasks = cls::get('planning_Tasks');
        $lastId = 0;
        do {
            $query = $tasks->getQuery();
            $query->where(array("#id > [#1#] AND #jobOrderMode IS NULL", $lastId));
            $query->orderBy('id', 'ASC');
            $query->limit(1000);
            $query->show('id,originId,productId,state,brState,previousTask');
            $rows = $query->fetchAll();
            if (!$rows) break;
            $jobs = planning_Jobs::getQuery();
            $jobs->in('containerId', arr::extractValuesFromArray($rows, 'originId'));
            $jobs->show('id,containerId,state,brState');
            $byJob = $stageProducts = $updates = $predecessors = array();
            while ($job = $jobs->fetch()) $byJob[$job->containerId] = $job;
            $previousIds = array_filter(arr::extractValuesFromArray($rows, 'previousTask'));
            if ($previousIds) {
                $previous = $tasks->getQuery();
                $previous->in('id', $previousIds);
                $previous->show('id,originId');
                $predecessors = $previous->fetchAll();
            }

            foreach ($rows as $id => $row) {
                $job = $byJob[$row->originId ?? 0] ?? null;
                $mode = 'fixed';
                if ($job && $job->state !== 'closed' && !($job->state === 'rejected' && ($job->brState ?? null) === 'closed')
                    && ($row->state ?? null) !== 'closed'
                    && ($row->brState ?? null) !== 'closed'
                    && ($predecessors[$row->previousTask ?? 0]->originId ?? null) != $row->originId) {
                    $originId = $row->originId;
                    if (!isset($stageProducts[$originId])) {
                        $stageProducts[$originId] = array();
                        // Само отворените задания изискват пълен запис за драйвера на артикула.
                        $source = planning_Jobs::fetch($job->id, '*', false);
                        foreach (cat_Products::getDefaultProductionTasks($source, $source->quantity ?? 1) as $stage) {
                            if (!empty($stage->_dId) && isset($stage->productId)) $stageProducts[$originId][$stage->productId] = true;
                        }
                    }
                    $mode = isset($stageProducts[$originId][$row->productId]) ? 'recipe' : 'auto';
                }
                $updates[$mode][] = (int)$id;
                $lastId = (int)$id;
            }

            // Условният запис запазва избора или приключването от паралелна заявка.
            $field = str::phpToMysqlName('jobOrderMode');
            foreach ($updates as $mode => $ids) {
                $list = implode(',', $ids);
                $tasks->db->query("UPDATE `{$tasks->dbTableName}` SET `{$field}` = '{$mode}' WHERE `id` IN ({$list}) AND `{$field}` IS NULL");
            }
            $tasks->dbTableUpdated();
            core_App::setTimeLimit(120);
        } while (count($rows) == 1000);
    }


    /**
     * Кирилските букви в кодовете на операторите, които изглеждат като латински, стават латински
     */
    public function normalizeHrCodes2639()
    {
        $Hr = cls::get('planning_Hr');
        $query = $Hr->getQuery();
        $query->where("#code IS NOT NULL AND #code != ''");
        $query->show('id,personId,code');

        $byCode = array();
        while ($rec = $query->fetch()) {
            $byCode[planning_Hr::normalizeCode($rec->code)][] = $rec;
        }

        foreach ($byCode as $normalized => $recs) {

            // Различни оператори с неразличими кодове - не се избира кой да го запази
            if (countR($recs) > 1) {
                $codes = implode(', ', arr::extractValuesFromArray($recs, 'code'));
                $Hr->logWarning("Кодът {$normalized} не е нормализиран, защото съвпада при няколко оператора: {$codes}");
                continue;
            }

            $rec = reset($recs);
            if ($rec->code === (string) $normalized) continue;

            $rec->code = $normalized;
            $Hr->save_($rec, 'code');
        }
    }
}
