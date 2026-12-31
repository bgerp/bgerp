<?php


/**
 * Да се показвали рецептата в описанието на артикула
 */
defIfNot('CAT_SHOW_BOM_IN_PRODUCT', 'auto');


/**
 * Коя да е основната мярка на универсалните артикули
 */
defIfNot('CAT_DEFAULT_MEASURE_ID', '');


/**
 * Показване на компонентите при вложени рецепти, Макс. брой
 */
defIfNot('CAT_BOM_MAX_COMPONENTS_LEVEL', 3);


/**
 * Колко от последно вложените ресурси да се показват в мастъра на рецептите
 */
defIfNot('CAT_BOM_REMEMBERED_RESOURCES', 20);


/**
 * Неизползваните от колко време частни артикули да се затварят
 */
defIfNot('CAT_CLOSE_UNUSED_PRIVATE_PRODUCTS_OLDER_THEN', 7776000);


/**
 * Неизползваните от колко време стандартни артикули да се затварят
 */
defIfNot('CAT_CLOSE_UNUSED_PUBLIC_PRODUCTS_OLDER_THEN', 31104000);

/**
 * Дефолт свойства на нови артикули в папките на клиенти
 */
defIfNot('CAT_DEFAULT_META_IN_CONTRAGENT_FOLDER', 'canSell,canManifacture,canStore');


/**
 * Неизползваните от колко време нестандартни артикули в активни оферти да се затварят
 */
defIfNot('CAT_CLOSE_UNUSED_PRIVATE_IN_ACTIVE_QUOTES_OLDER_THAN', 63113904);


/**
 * Дефолт свойства на нови артикули в папките на доставчици
 */
defIfNot('CAT_DEFAULT_META_IN_SUPPLIER_FOLDER', 'canBuy,canConvert,canStore');


/**
 * Ценова политика по подразбиране
 */
defIfNot('CAT_DEFAULT_PRICELIST', price_ListRules::PRICE_LIST_CATALOG);


/**
 * Брой артикули в автоматичните списъци
 */
defIfNot('CAT_AUTO_LIST_PRODUCT_COUNT', 30);


/**
 * Артикулите от кои групи да влизат в последните продажби
 */
defIfNot('CAT_AUTO_LIST_ALLOWED_GROUPS', '');


/**
 * Начален брояч на баркодовете
 */
defIfNot('CAT_PACKAGING_AUTO_BARCODE_BEGIN', '');


/**
 * Краен брояч на баркодовете
 */
defIfNot('CAT_PACKAGING_AUTO_BARCODE_END', '');


/**
 * Резерва при печат на етикети
 */
defIfNot('CAT_LABEL_RESERVE_COUNT', '0');


/**
 * Дефолтни папки в които да се затварят автоматично нестандартните артикули
 */
defIfNot('CAT_CLOSE_UNUSED_PUBLIC_PRODUCTS_FOLDERS', '');


/**
 * Дали дефолтно рецептите да са пълни или не
 */
defIfNot('CAT_DEFAULT_BOM_IS_COMPLETE', 'no');


/**
 * Стратегия за изчисляване на транспортния обем
 */
defIfNot('CAT_TRANSPORT_WEIGHT_STRATEGY', 'paramFirst');


/**
 * Код на артикула позволени символи
 */
defIfNot('CAT_PRODUCT_CODE_TYPE', 'default');


/**
 * Продуктови групи, които могат да имат правила за обновяване на себестойностти
 */
defIfNot('CAT_GROUPS_WITH_PRICE_UPDATE_RULES', '');


/**
 * Продуктови групи, в които могат да се задава процент режийни разходи
 */
defIfNot('CAT_GROUPS_WITH_OVERHEAD_COSTS', '');


/**
 * Дефолтни режийни разходи за производимите артикули
 */
defIfNot('CAT_DEFAULT_PRODUCT_OVERHEAD_COST', '0');


/**
 * Кои продуктови опаковки да се пропускат при търсене на опаковката с най-голям обем
 */
defIfNot('CAT_PACKAGINGS_NOT_TO_USE_FOR_VOLUME_CALC', '');


/**
 * Показване на изображението на универсалния артикул във външни документи
 */
defIfNot('CAT_SHOW_GENERAL_PRODUCT_IMG_IN_PUBLIC', 'yes');


/**
 *
 */
defIfNot('CAT_EXPORTABLE_FIELDS', '');


/**
 * Колко назад да се броят използванията на продуктовите опаковки->Месеци
 */
defIfNot('CAT_LAST_PACK_USAGES', 12);


/**
 * Проверките за цената/Сб-ста на нестандартните универсални артикули да се търси от рецепта->Избор
 */
defIfNot('CAT_USE_BOM_PRICE_OF_NON_STANDART_GP', 'yes');


/**
 * class cat_Setup
 *
 * Инсталиране/Деинсталиране на
 * мениджъри свързани с продуктите
 *
 *
 * @category  bgerp
 * @package   cat
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class cat_Setup extends core_ProtoSetup
{
    /**
     * Версията на пакета
     */
    public $version = '0.1';


    /**
     * Мениджър - входна точка в пакета
     */
    public $startCtr = 'cat_Products';
    
    
    /**
     * Екшън - входна точка в пакета
     */
    public $startAct = 'default';
    
    
    /**
     * Описание на модула
     */
    public $info = 'Каталог на стандартните артикули';
    
    
    /**
     * Необходими пакети
     */
    public $depends = 'cond=0.1';
    
    
    /**
     * Списък с мениджърите, които съдържа пакета
     */
    public $managers = array(
        'cat_UoM',
        'cat_Groups',
        'cat_Categories',
        'cat_Products',
        'cat_products_Params',
        'cat_GroupParams',
        'cat_products_Packagings',
        'cat_products_VatGroups',
        'cat_products_SharedInFolders',
        'cat_Serials',
        'cat_Params',
        'cat_Boms',
        'cat_BomDetails',
        'cat_DisassemblyBoms',
        'cat_DisassemblyBomDetails',
        'cat_ProductTplCache',
        'cat_Listings',
        'cat_ListingDetails',
        'cat_PackParams',
        'cat_ParamFormulaVersions',
        'cat_products_Relations',
        'cat_RelationTypes',
        'cat_products_ParamIndex',
        'cat_products_ParamIndexState',
        'cat_products_EshopParamIndex',
        'cat_EanPrefixes',
        'cat_EanCodes',
        'migrate::repairSearchKeywords2536',
        'migrate::calcExpand36Field2445v2',
        'migrate::updateFiltersCreatedBy2625',
        'migrate::deleteHsCode2609',
        'migrate::dropOldBomDetailsProductId2609',
        'migrate::setFilterableParams2639',
        'migrate::markProductsForParamIndex2639',
        'migrate::setDefaultFilterableParams2640v2',
        'migrate::markEshopProductsForParamIndex2640',
        'migrate::deleteParamIndexStateWithoutProduct2640',
        'migrate::deleteProductUsedMeasures2643',
        'migrate::fillBaseMeasureUsages2643',
        'migrate::fillEmptyExpand36Field2646',
        'migrate::repairBomSearchKeywords2652',
    );
    
    
    /**
     * Роли за достъп до модула
     */
    public $roles = array(
        array('listArt'),
        array('sales', 'listArt'),
        array('purchase'),
        array('packEdit'),
        array('catEdit', 'packEdit'),
        array('cat', 'catEdit'),
        array('catImpEx'),
    );
    
    
    /**
     * Връзки от менюто, сочещи към модула
     */
    public $menuItems = array(
        array(1.42, 'Артикули', 'Каталог', 'cat_Products', 'default', 'powerUser'),
    );
    
    
    /**
     * Дефинирани класове, които имат интерфейси
     */
    public $defClasses = 'cat_GeneralProductDriver,cat_ImportedProductDriver,cat_interface_BomDetailImport,cat_interface_DisassemblyBomDetailImport,cat_interface_AllergensParamAggregateImpl,cat_interface_EnergyValueAggregateImpl, cat_RepairProductDriver';
    
    
    /**
     * Описание на конфигурационните константи
     */
    public $configDescription = array(
        'CAT_PRODUCT_CODE_TYPE' => array('enum(default=Букви (латиница) + цифри + тире + интервал + долна черта,all=Букви (латиница и кирилица) + цифри + тире + интервал + долна черта,alphanumeric=Букви (латиница) и цифри,numbers=Само цифри,allExtended=Букви (латиница и кирилица) + цифри + тире + интервал + долна черта + наклонена + точка)', 'caption=Код на артикула позволени символи->Допустими'),
        'CAT_BOM_REMEMBERED_RESOURCES' => array('int', 'caption=Колко от последно изпозлваните ресурси да се показват в рецептите->Брой'),
        'CAT_DEFAULT_META_IN_CONTRAGENT_FOLDER' => array('set(canSell=Продаваем,canBuy=Купуваем,canStore=Складируем,canConvert=Вложим,fixedAsset=Дълготраен актив,canManifacture=Производим)', 'caption=Свойства по подразбиране в папка->На клиент,columns=2'),
        'CAT_DEFAULT_META_IN_SUPPLIER_FOLDER' => array('set(canSell=Продаваем,canBuy=Купуваем,canStore=Складируем,canConvert=Вложим,fixedAsset=Дълготраен актив,canManifacture=Производим)', 'caption=Свойства по подразбиране в папка->На доставчик,columns=2'),
        'CAT_DEFAULT_MEASURE_ID' => array('key(mvc=cat_UoM,select=name,allowEmpty)', 'optionsFunc=cat_UoM::getUomOptions,caption=Основна мярка на артикулите->Мярка'),
        'CAT_BOM_MAX_COMPONENTS_LEVEL' => array('int(min=0)', 'caption=Вложени рецепти - нива с показване на компонентите->Макс. брой'),
        'CAT_DEFAULT_PRICELIST' => array('key(mvc=price_Lists,select=title,allowEmpty)', 'caption=Ценова политика по подразбиране->Избор,mandatory'),
        'CAT_AUTO_LIST_PRODUCT_COUNT' => array('int(min=1)', 'caption=Списъци от последно продавани артикули->Брой,customizeBy=label'),
        'CAT_AUTO_LIST_ALLOWED_GROUPS' => array('keylist(mvc=cat_Groups,select=name)', 'caption=Списъци от последно продавани артикули->Групи'),
        'CAT_SHOW_BOM_IN_PRODUCT' => array('enum(auto=Автоматично,product=В артикула,job=В заданието,yes=Навсякъде,no=Никъде)', 'caption=Показване на рецептата в описанието на артикула->Показване'),
        'CAT_PACKAGING_AUTO_BARCODE_BEGIN' => array('gs1_TypeEan', 'caption=Автоматични баркодове на опаковките->Начало'),
        'CAT_PACKAGING_AUTO_BARCODE_END' => array('gs1_TypeEan', 'caption=Автоматични баркодове на опаковките->Край'),
        'CAT_LABEL_RESERVE_COUNT' => array('percent(min=0,max=1)', 'caption=Печат на етикети на опаковки->Резерва'),
        'CAT_CLOSE_UNUSED_PRIVATE_PRODUCTS_OLDER_THEN' => array('time', 'caption=Затваряне на стари нестандартни артикули->Неизползвани от'),
        'CAT_CLOSE_UNUSED_PRIVATE_IN_ACTIVE_QUOTES_OLDER_THAN' => array('time', 'caption=Затваряне на стари нестандартни артикули->В оферти отпреди'),
        'CAT_CLOSE_UNUSED_PUBLIC_PRODUCTS_OLDER_THEN' => array('time', 'caption=Затваряне на неизползвани стандартни артикули->Създадени преди'),
        'CAT_CLOSE_UNUSED_PUBLIC_PRODUCTS_FOLDERS' => array('keylist(mvc=doc_Folders,select=title)', 'caption=Затваряне на неизползвани стандартни артикули->Само в папките'),
        'CAT_TRANSPORT_WEIGHT_STRATEGY' => array('enum(paramFirst=Първо параметър после опаковка,packFirst=Първо опаковка после параметър)', 'caption=Стратегия за изчисляване на транспортния обем->Избор,customizeBy=debug'),
        'CAT_GROUPS_WITH_PRICE_UPDATE_RULES' => array('keylist(mvc=cat_Groups,select=name)', 'caption=Продуктови групи които могат да имат правила за обновяване на себестойностти->Избор'),
        'CAT_DEFAULT_BOM_IS_COMPLETE' => array('enum(yes=Без допълване (рецептите са Пълни),no=С допълване до "Себестойност" (рецептите са Непълни))', 'caption=Производство - допълване на себестойността до очакваната по политика "Себестойност"->Избор'),
        'CAT_DEFAULT_PRODUCT_OVERHEAD_COST' => array('percent(min=0)', array('caption' => 'Рецепти: режийни разходи - % по подразбиране и продуктови групи, в които може да се задава->Режийни разходи'), 'unit= по подразбиране общо за системата'),
        'CAT_GROUPS_WITH_OVERHEAD_COSTS' => array('keylist(mvc=cat_Groups,select=name)', array('caption' => 'Рецепти: режийни разходи - % по подразбиране и продуктови групи, в които може да се задава->Задаване в групи')),
        'CAT_PACKAGINGS_NOT_TO_USE_FOR_VOLUME_CALC' => array('keylist(mvc=cat_UoM,select=name)', array('caption' => 'Кои опаковки да се пропускат при избор на опаковка за транспортен обем->Избор')),
        'CAT_SHOW_GENERAL_PRODUCT_IMG_IN_PUBLIC' => array('enum(yes=Да,no=Не)', array('caption' => 'Показване на изображението на универсалния артикул във външните документи->Избор')),
        'CAT_LAST_PACK_USAGES' => array('int(Min=1)', array('caption' => 'Колко назад да се броят използванията на продуктовите опаковки->Месеци')),
        'CAT_EXPORTABLE_FIELDS' => array('keylist(mvc=cat_Params, select=typeExt)', array('caption' => 'Полета, които могат да се експортират->Избор')),
        'CAT_USE_BOM_PRICE_OF_NON_STANDART_GP' => array('enum(yes=Да,no=Не)', array('caption' => 'Цена / Себестойност на нестандартните универсални артикули да се търси от рецепта->Избор')),
    );


    /**
     * Настройки за Cron
     */
    public $cronSettings = array(
        array(
            'systemId' => 'Close Old Private Products',
            'description' => 'Затваряне на неизползваните нестандартни артикули',
            'controller' => 'cat_Products',
            'action' => 'closePrivateProducts',
            'period' => 21600,
            'offset' => 60,
            'timeLimit' => 900
        ),
        
        array(
            'systemId' => 'Update Auto Sales List',
            'description' => 'Обновяване на листовете с продажби',
            'controller' => 'cat_Listings',
            'action' => 'UpdateAutoLists',
            'period' => 1440,
            'offset' => 60,
            'timeLimit' => 200
        ),
        
        array(
            'systemId' => 'Update Groups Cnt',
            'description' => 'Обновяване броячите на групите',
            'controller' => 'cat_Groups',
            'action' => 'UpdateGroupsCnt',
            'period' => 1440,
            'offset' => 1327,
            'timeLimit' => 20
        ),
        array(
            'systemId' => 'Update Touched Groups Cnt',
            'description' => 'Обновяване на брояча на последно използваните групи',
            'controller' => 'cat_Groups',
            'action' => 'UpdateTouchedGroupsCnt',
            'period' => 60,
            'offset' => 10,
            'timeLimit' => 300
        ),
        array(
            'systemId' => 'Update Param Index',
            'description' => 'Обновяване на индекса на параметрите за филтриране',
            'controller' => 'cat_products_ParamIndex',
            'action' => 'UpdateDirty',
            'period' => 5,
            'offset' => 2,
            'timeLimit' => 240
        ),
        array(
            'systemId' => 'Mark Stale Param Index',
            'description' => 'Маркиране на остарелия индекс на параметрите',
            'controller' => 'cat_products_ParamIndex',
            'action' => 'MarkStale',
            'period' => 1440,
            'offset' => 180,
            'timeLimit' => 60
        ),
        array(
            'systemId' => 'Recalc Last Used Packs',
            'description' => 'Обновяване на последните използвания на опаковките',
            'controller' => 'cat_products_Packagings',
            'action' => 'recalcLastUsedPacks',
            'period' => 1440,
            'offset' => 60,
            'timeLimit' => 300
        ),
    );
    
    
    /**
     * Инсталиране на пакета
     */
    public function install()
    {
        $html = parent::install();
        
        // Кофа за снимки
        $Bucket = cls::get('fileman_Buckets');
        $html .= $Bucket->createBucket('productsImages', 'Илюстрация на продукта', 'jpg,jpeg,png,bmp,gif,image/*,webp', '3MB', 'user', 'every_one');
        
        return $html;
    }
    
    
    /**
     * Менижиране на формата формата за настройките
     *
     * @param core_Form $configForm
     * @return void
     */
    public function manageConfigDescriptionForm(&$configForm)
    {
        if($configForm->getField('BULMAR_BANK_DOCUMENT_OWN_ACCOUNT_MAP', false)) {
            $suggestions = doc_Folders::getOptionsByCoverInterface('cat_ProductFolderCoverIntf');
            $configForm->setSuggestions('CAT_CLOSE_UNUSED_PUBLIC_PRODUCTS_FOLDERS', $suggestions);
        }

        if($configForm->getField('BULMAR_BANK_DOCUMENT_OWN_ACCOUNT_MAP', false)) {
            $packSuggestions = cat_UoM::getPackagingOptions();
            $configForm->setSuggestions('CAT_PACKAGINGS_NOT_TO_USE_FOR_VOLUME_CALC', $packSuggestions);
        }
    }




    /**
     * Проверка дали кода на артикула е допустим
     *
     * @param string $code     - код за проверка
     * @param null|string $msg - съобщение за грешка
     * @return boolean $res    - валиден ли е кода или не
     */
    public static function checkProductCode($code, &$msg)
    {
        if (preg_match('/^art[0-9]+$/ui', $code)) {
            $msg = 'Полето не може да започва с|* <b>Art</b> |и последвано от цифри|*!';
            return false;
        }

        $res = true;
        $productCodeType = static::get('PRODUCT_CODE_TYPE');
        switch($productCodeType) {
            case 'default':
                if (preg_match('/[^0-9a-z\- _]/iu', $code)) {
                    $msg = 'Полето може да съдържа само латински букви, цифри, тирета, интервали и долна черта|*!';
                    $res = false;
                }
                break;
            case 'all':
                if (preg_match('/[^0-9a-zа-я\- _]/iu', $code)) {
                    $msg = 'Полето може да съдържа само букви, цифри, тирета, интервали и долна черта|*!';
                    $res = false;
                }
                break;
            case 'allExtended':
                if (preg_match( '/[^0-9a-zа-я\- _\/\.]/iu', $code)) {
                    $msg = 'Полето може да съдържа само букви, цифри, тирета, интервали, долна черта, наклонена и точка|*!';
                    $res = false;
                }
                break;
            case 'alphanumeric':
                if (preg_match('/[^a-z_\-0-9]/i', $code)) {
                    $msg = 'Полето може да съдържа само латински букви и цифри|*!';
                    $res = false;
                }
                break;
            case 'numbers':
                if (preg_match('/[^0-9]/i', $code)) {
                    $msg = 'Полето може да съдържа само цифри|*!';
                    $res = false;
                }
                break;
        }

        return $res;
    }


    /**
     * Позволените знаци в кода на артикула според настройката - за подсказка във формата
     *
     * @return string
     */
    public static function getProductCodeHint()
    {
        $hints = array(
            'default' => 'Латински букви, цифри, тирета, интервали и долна черта',
            'all' => 'Букви, цифри, тирета, интервали и долна черта',
            'allExtended' => 'Букви, цифри, тирета, интервали, долна черта, наклонена черта и точка',
            'alphanumeric' => 'Латински букви, цифри, тирета и долна черта',
            'numbers' => 'Само цифри',
        );
        $hint = $hints[static::get('PRODUCT_CODE_TYPE')] ?? null;

        return $hint ? $hint . '|*; |без "Art" и цифри след него' : 'Без "Art" и цифри след него';
    }


    /**
     * Зареждане на данните
     */
    public function loadSetupData($itr = '')
    {
        $res = parent::loadSetupData($itr);

        $arr = array('GROUPS_WITH_PRICE_UPDATE_RULES' => array('msg' => 'Дефолтна продуктова група за ценови правила', 'sysId' => 'priceGroup'),
                     'GROUPS_WITH_OVERHEAD_COSTS' => array('msg' => 'Дефолтна продуктова група за режийни разходи', 'sysId' => 'products'));
        $config = core_Packs::getConfig('cat');
        foreach ($arr as $const => $constArr){

            // Ако константата няма стойност
            if (!$config->isConfigured("CAT_{$const}")) {

                // Има ли запис на дефолтната група
                if($priceGroupRec = cat_Groups::fetch("#sysId = '{$constArr['sysId']}'", 'name,id')){
                    $defaultGroupKeylist = keylist::addKey('', $priceGroupRec->id);

                    // Ако да записва се като дефолтно избрана
                    core_Packs::setConfig('cat', array("CAT_{$const}" => $defaultGroupKeylist));
                    $res .= "<li style='color:green'>{$constArr['msg']}: <b>{$priceGroupRec->name}</b></li>";
                }
            }
        }

        return $res;
    }


    /**
     * Миграция за регенериране на ключовите думи
     */
    public static function repairSearchKeywords2536()
    {
        $callOn = dt::addSecs(120);
        core_CallOnTime::setCall('plg_Search', 'repairSearchKeywords', 'cat_Products', $callOn);
    }


    /**
     * Попълване на празното поле за пълнотекстово търсене по групи при артикулите с групи
     */
    public static function fillEmptyExpand36Field2646()
    {
        plg_ExpandInput::scheduleRebuild('cat_Products');
    }


    /**
     * Рекалкулиране на групите във вид за лесно търсене
     */
    public static function calcExpand36Field2445v2()
    {
        $newData = (object)array('mvc' => 'cat_Products', 'lastId' => null);
        $callOn = dt::addSecs(60);
        core_CallOnTime::setOnce('plg_ExpandInput', 'recalcExpand36Input', $newData, $callOn);
    }


    /**
     * Изтриване на тестови филтри
     */
    public function updateFiltersCreatedBy2625()
    {
        $Filters = cls::get('bgerp_Filters');
        $Filters->setupMvc();

        $createdByColName = str::phpToMysqlName('createdBy');
        $systemUserId = core_Users::SYSTEM_USER;
        $query = "UPDATE {$Filters->dbTableName} SET {$createdByColName} = {$systemUserId} WHERE {$createdByColName} IS NULL OR {$createdByColName} = 0";
        $Filters->db->query($query);
    }


    /**
     * Изтриване на премахнат продуктов параметър
     */
    public function deleteHsCode2609()
    {
        $hsCodeId = cat_Params::fetchIdBySysId('hsCode');
        if(!empty($hsCodeId)){
            cat_products_Params::delete("#paramId = {$hsCodeId}");
        }
    }


    /**
     * Стара празна колона '#productId' спира преименуването на '#resourceId' (@see core_Mvc::setupMVC)
     */
    public function dropOldBomDetailsProductId2609()
    {
        $Detail = cls::get('cat_BomDetails');
        $tbl = $Detail->dbTableName;
        $col = str::phpToMysqlName('productId');
        $oldCol = str::phpToMysqlName('resourceId');

        // Ако старата колона я няма, преименуването е минало нормално
        if (!$Detail->db->isFieldExists($tbl, $oldCol) || !$Detail->db->isFieldExists($tbl, $col)) {

            return;
        }

        // Артикулът е останал в старата колона - пренася се само където няма записан
        $Detail->db->query("UPDATE `{$tbl}` SET `{$col}` = `{$oldCol}` WHERE (`{$col}` IS NULL OR `{$col}` = 0) AND `{$oldCol}` IS NOT NULL");
        $Detail->db->query("ALTER TABLE `{$tbl}` DROP COLUMN `{$oldCol}`");
    }


    /**
     * Параметрите, показвани в е-магазина, стават филтрируеми
     */
    public function setFilterableParams2639()
    {
        cls::get('cat_Params')->setupMvc();
        cat_products_ParamIndex::setEshopParamsFilterable();
    }


    /**
     * Параметрите, чийто тип по подразбиране е филтрируем, стават филтрируеми
     */
    public function setDefaultFilterableParams2640v2()
    {
        cls::get('cat_Params')->setupMvc();
        cls::get('cat_products_ParamIndex')->setupMvc();
        cls::get('cat_products_ParamIndexState')->setupMvc();
        cat_products_ParamIndex::setDefaultFilterableParams();
    }


    /**
     * Маркиране на артикулите от е-артикулите за пълнене на индекса на е-магазина
     */
    public function markEshopProductsForParamIndex2640()
    {
        cls::get('cat_products_ParamIndexState')->setupMvc();
        cls::get('cat_products_EshopParamIndex')->setupMvc();
        cat_products_ParamIndexState::markEshopChanged();
    }


    /**
     * Изтриване на състоянията на индекса без артикул (от е-артикули без артикул)
     */
    public function deleteParamIndexStateWithoutProduct2640()
    {
        $State = cls::get('cat_products_ParamIndexState');

        // Ако моделът още не е създаден, няма какво да се чисти
        if (!$State->db->tableExists($State->dbTableName)) {

            return;
        }

        cat_products_ParamIndexState::delete('#productId IS NULL OR #productId <= 0');
    }


    /**
     * Изтриване на стария кеш на използваните основни мерки
     */
    public function deleteProductUsedMeasures2643()
    {
        core_Permanent::remove('productUsedMeasures|', true);
    }


    /**
     * Първоначално преброяване на използванията с основната мярка в артикулите
     */
    public function fillBaseMeasureUsages2643()
    {
        $callOn = dt::addSecs(120);
        core_CallOnTime::setOnce('core_Cron', 'forceProcess', 'Recalc Last Used Packs', $callOn);
    }


    /**
     * Маркиране на всички артикули за първоначално пълнене на индекса на параметрите
     */
    public function markProductsForParamIndex2639()
    {
        cls::get('cat_products_ParamIndex')->setupMvc();
        cls::get('cat_products_ParamIndexState')->setupMvc();
        cat_products_ParamIndexState::markMissing();
    }


    /**
     * Регенериране на ключовите думи на рецептите, изтрити при обновяване на мастъра
     */
    public function repairBomSearchKeywords2652()
    {
        $secs = 120;
        foreach (array('cat_Boms', 'cat_DisassemblyBoms') as $clsName) {
            core_Permanent::remove($clsName . '|repairSearchKeywords');
            core_CallOnTime::setCall('plg_Search', 'repairSearchKeywords', $clsName, dt::addSecs($secs));
            $secs += 60;
        }
    }
}
