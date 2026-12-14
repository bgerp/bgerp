<?php


/**
 * Правилата за ценоразписите за артикулите от каталога
 *
 *
 * @category  bgerp
 * @package   price
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Правилата за ценоразписите за артикулите от каталога
 */
class price_ListRules extends core_Detail
{
    /**
     * Ид на политика "Себестойност"
     */
    const PRICE_LIST_COST = 1;
    
    
    /**
     * Ид на политика "Каталог"
     */
    const PRICE_LIST_CATALOG = 2;
    
    
    /**
     * Заглавие
     */
    public $title = 'Ценоразписи->Правила';
    
    
    /**
     * Единично заглавие
     */
    public $singleTitle = 'Правило';
    
    
    /**
     * Брой елементи на страница
     */
    public $listItemsPerPage = 20;
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_RowTools2, price_Wrapper, plg_SaveAndNew, plg_PrevAndNext, bgerp_plg_Import';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'domain=Обхват, rule=Правило, validFrom, validUntil, createdOn, createdBy, priority';
    
    
    /**
     * Кой може да го промени?
     */
    public $canEdit = 'ceo,sales,price';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'ceo,sales,price';


    /**
     * Кой има право да импортира?
     */
    public $canImport = 'ceo,priceMaster';


    /**
     * Кой има право да изтрива?
     */
    public $canDelete = 'ceo,sales,price';
    
    
    /**
     * Поле - ключ към мастера
     */
    public $masterKey = 'listId';


    /**
     * Работен кеш
     */
    public static $alreadyReplaced = array();


    /**
     * Работен кеш
     */
    public $invalidateListsOnShutdown = array();


    /**
     * Работен кеш на продуктовите групи
     */
    public static $groupsMap = array();


    /**
     * Работен кеш за извлечените ЦП
     */
    public static $listRecCache = array();


    /**
     * Работен кеш на груповото зареждане: "листId|дата" => productId => правило
     *
     * @see preloadRules()
     */
    public static $rulesMap = array();


    /**
     * За кои артикули вече е търсено правило при груповото зареждане
     *
     * @see preloadRules()
     */
    public static $preloadedRules = array();


    /**
     * От този брой артикули нагоре груповата заявка минава без филтър по артикул.
     * С филтър цената е като на стария път (пропорционална на историята на избраните
     * артикули), без филтър е константна - едно обхождане на правилата в ЦП. Границата е
     * там, където двете се изравняват при обичаен каталог; над нея обхождането печели.
     */
    const PRELOAD_FULL_SCAN_FROM = 800;


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('listId', 'key(mvc=price_Lists,select=title)', 'caption=Ценоразпис,input=hidden,silent');
        $this->FLD('type', 'enum(value,discount,groupDiscount)', 'caption=Тип,input=hidden,silent');
        
        // Цена за продукт
        $this->FLD('productId', 'key2(mvc=cat_Products,select=name,allowEmpty,showTemplates,selectSourceArr=price_ListRules::getSellableProducts)', 'caption=Артикул,mandatory,silent,remember=info');
        $this->FLD('price', 'double(Min=0)', 'caption=Цена,mandatory,silent');
        $this->FLD('currency', 'customKey(mvc=currency_Currencies,key=code,select=code)', 'notNull,caption=Валута');
        $this->FLD('vat', 'enum(yes=Включено,no=Без ДДС)', 'caption=ДДС');

        // Марж за група
        $this->FLD('groupId', 'key(mvc=cat_Groups,select=name,allowEmpty)', 'caption=Група,mandatory,remember=info');
        $this->FLD('calculation', 'enum(forward,reverse)', 'caption=Изчисляване,remember');
        $this->FLD('discount', 'percent(decimals=2,min=-1)', 'caption=Марж,placeholder=%');
        $this->FLD('priority', 'enum(1,2,3)', 'caption=Приоритет,input=hidden,silent');
        
        $this->FLD('validFrom', 'datetime(timeSuggestions=00:00|04:00|08:00|09:00|10:00|11:00|12:00|13:00|14:00|15:00|16:00|17:00|18:00|22:00,format=smartTime)', 'caption=В сила->От,remember');
        $this->FLD('validUntil', 'datetime(timeSuggestions=00:00|04:00|08:00|09:00|10:00|11:00|12:00|13:00|14:00|15:00|16:00|17:00|18:00|22:00,format=smartTime,defaultTime=23:59:59)', 'caption=В сила->До,remember');

        $this->setDbIndex('listId,productId');
        $this->setDbIndex('priority');
        $this->setDbIndex('validFrom');
        $this->setDbIndex('validUntil');
        $this->setDbIndex('productId');
        $this->setDbIndex('groupId');
    }
    
    
    /**
     * Метод за добавяне на продуктово правило
     *
     * @param int    $listId       - към кой ценоразпис
     * @param string $productCode  - код на артикул
     * @param float  $price        - цена във валута
     * @param string $currencyCode - код на валута, ако няма от бащата
     * @param string $vat          - с или без ДДС в цената
     * @param string $validFrom    - дата на валидност
     * @param string $validUntill  - крайна дата на валидност
     */
    public static function addProductRule($listId, $productCode, $price, $currencyCode = null, $vat = null, $validFrom = null, $validUntill = null)
    {
        return self::addRuleToList($listId, 'value', $productCode, null, $price, null, $currencyCode, $vat, null, $validFrom, $validUntill, 1);
    }
    
    
    /**
     * Метод за добавяне на продуктов марж
     *
     * @param int    $listId      - към кой ценоразпис
     * @param string $productCode - код на артикул
     * @param float  $discount    - марж
     * @param string $calculation - Изчисляване спрямо бащата
     * @param string $validFrom   - дата на валидност
     * @param string $validUntill - крайна дата на валидност
     */
    public static function addProductDiscountRule($listId, $productCode, $discount, $calculation = 'forward', $validFrom = null, $validUntill = null)
    {
        return self::addRuleToList($listId, 'discount', $productCode, null, null, $discount, null, null, $calculation, $validFrom, $validUntill, 1);
    }
    
    
    /**
     * Метод за добавяне на групов марж
     *
     * @param int             $listId      - към кой ценоразпис
     * @param string          $groupName   - име на група
     * @param float           $discount    - марж
     * @param string $calculation - Изчисляване спрямо бащата
     * @param string          $validFrom   - дата на валидност
     * @param string          $validUntill - крайна дата на валидност
     * @param int             $priority    - приоритет
     */
    public static function addGroupRule($listId, $groupName, $discount, $calculation = 'forward', $validFrom = null, $validUntill = null, $priority = 3)
    {
        return self::addRuleToList($listId, 'groupDiscount', null, $groupName, null, $discount, null, null, $calculation, $validFrom, $validUntill, $priority);
    }
    
    
    /**
     * Метод за добавяне на ценово правило
     */
    private static function addRuleToList($listId, $type, $productCode = null, $groupName = null, $price = null, $discount = null, $currencyCode = null, $vatPercent = null, $calculation = null, $validFrom = null, $validUntill = null, $priority = null)
    {
        expect($listRec = price_Lists::fetch($listId));
        expect(in_array($type, array('value', 'discount', 'groupDiscount')));
        
        if (!isset($validFrom)) {
            $validFrom = dt::now();
        } else {
            expect($validFrom = dt::verbal2mysql($validFrom));
        }
        
        $rec = (object) array('listId' => $listId, 'type' => $type, 'validFrom' => $validFrom);
        
        if (isset($validUntill)) {
            expect($validUntill = dt::verbal2mysql($validUntill));
            $rec->validUntil = $validUntill;
        }
        
        if ($type != 'groupDiscount') {
            expect($productRec = cat_Products::getByCode($productCode));
            $productRec = cat_Products::fetch($productRec->productId);
            $rec->productId = $productRec->id;
            $rec->priority = 1;
        }
        
        if ($type == 'value') {
            if (isset($currencyCode)) {
                $currencyCode = mb_strtoupper($currencyCode);
                expect(currency_Currencies::getIdByCode($currencyCode));
            } else {
                $currencyCode = $listRec->currency;
            }
            
            if (isset($vatPercent)) {
                expect(is_bool($vatPercent));
                $vat = ($vatPercent === true) ? 'yes' : 'no';
            } else {
                $vat = $listRec->vat;
            }
            
            $rec->currency = $currencyCode;
            $rec->vat = $vat;
            $rec->price = $price;
        }
        
        if ($type == 'discount') {
            if (!isset($discount)) {
                
                return false;
            }
            
            if (isset($calculation)) {
                expect(in_array($calculation, array('forward', 'reverse')));
            }
            expect(isset($listRec->parent));
            $rec->calculation = $calculation;
            $rec->discount = $discount;
        }
        
        if ($type == 'groupDiscount') {
            if (!isset($discount)) {
                
                return false;
            }
            expect($gRec = cat_Groups::fetch(cat_Groups::forceGroup($groupName)));
            $rec->groupId = $gRec->id;
            $rec->discount = $discount;
            
            if (isset($calculation)) {
                expect(in_array($calculation, array('forward', 'reverse')));
            }
            expect(isset($listRec->parent));
            $rec->calculation = $calculation;
            expect(in_array($priority, array(2, 3)));
            $rec->priority = $priority;
        }
        
        // Форсиране на правилото ако има такова за ценовата политика със същата дата на валидност
        $where = "#listId = {$listId} AND #type = '{$type}' AND #validFrom = '{$validFrom}'";
        if ($type != 'groupDiscount') {
            $where .= " AND #productId = {$rec->productId}";
        } else {
            $where .= " AND #groupId = {$rec->groupId}";
        }
        
        $exRec = static::fetch($where);
        if (!empty($exRec)) {
            $rec->id = $exRec->id;
        }
        
        return static::save($rec);
    }
    
    
    /**
     *  Подготовка на филтър формата
     */
    protected static function on_AfterPrepareListFilter($mvc, $data)
    {
        if (Mode::is('inlineDocument')) {
            
            return;
        }
        
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->FNC('product', "key2(mvc=cat_Products,select=name,showAllInListId={$data->masterId},selectSource=price_ListRules::getSellableProducts)", 'input,caption=Артикул,placeholderType=all,silent');
        $data->listFilter->FNC('threadId', 'int', 'input=hidden,silent');
        $data->listFilter->setDefault('threadId', $data->masterData->rec->threadId);
        $data->listFilter->showFields = 'product';
        $data->listFilter->input(null, 'silent');
        
        $data->listFilter->input();
        $data->query->orderBy('#validFrom,#id', 'DESC');
        
        if ($rec = $data->listFilter->rec) {
            if (isset($rec->product)) {
                $groups = keylist::toArray(cat_Products::fetchField($rec->product, 'groups'));
                if (countR($groups)) {
                    $data->query->in('groupId', $groups);
                    $data->query->orWhere("#productId = {$rec->product}");
                } else {
                    $data->query->where("#productId = {$rec->product}");
                }
            }
        }
    }


    /**
     * Връща цената за посочения продукт според ценовата политика
     */
    public static function getPrice($listId, $productId, $packagingId = null, $datetime = null, &$validFrom = null, $isFirstCall = true, $rate = 1, $chargeVat = 'no', &$discountIncluded = null)
    {
        if($isFirstCall){
            price_ListRules::$alreadyReplaced = array();
        }

        $datetime = price_ListToCustomers::canonizeTime($datetime);
        $canUseCache = ($datetime == price_ListToCustomers::canonizeTime());

        if(!(static::$alreadyReplaced["{$listId}|{$productId}"] ?? null)){
            $variationId = price_ListVariations::getActiveVariationId($listId, $datetime);
            if(!empty($variationId)){
                static::$alreadyReplaced["{$listId}|{$productId}"] = true;
                $listId = $variationId;
            }
        }

        if ((!$canUseCache) || ($price = price_Cache::getPrice($listId, $productId, null, $discountIncluded)) === null) {
            $price = null;
            $rec = static::getBestRule($listId, $productId, $datetime);

            // Фечване на ЦП ако вече не е
            if (!array_key_exists($listId, static::$listRecCache)) {
                static::$listRecCache[$listId] = price_Lists::fetch($listId);
            }
            $listRec = static::$listRecCache[$listId];

            $round = true;

            if ($rec) {
                if ($rec->type == 'value') {
                    $vat = cat_Products::getVat($productId, $datetime, $listRec->vatExceptionId);
                    $price = self::normalizePrice($rec, $vat, $datetime);
                    if(!empty($rec->discount)){
                        // От цената се приспада отстъпката
                        $price *= (1 - $rec->discount);
                        $discountIncluded = $rec->discount;
                    }

                    $validFrom = $rec->validFrom;
                } else {
                    $validFrom = $rec->validFrom;
                    expect($parent = $listRec->parent);

                    $price = self::getPrice($parent, $productId, $packagingId, $datetime, $validFrom, false, 1, 'no', $discountIncluded);
                    if (isset($price)) {
                        if (($rec->calculation ?? null) == 'reverse') {
                            $price = $price / (1 + $rec->discount);
                        } else {
                            $price = $price * (1 + $rec->discount);
                        }
                    }
                }
            } else {
                $defaultSurcharge = $listRec->defaultSurcharge;

                // Ако има дефолтна надценка и има наследена политика
                if (isset($defaultSurcharge)) {
                    if ($parent = $listRec->parent) {

                        // Питаме бащата за цената
                        $price = self::getPrice($parent, $productId, $packagingId, $datetime, $validFrom, false, 1, 'no', $discountIncluded);
                        
                        // Ако има цена добавяме и дефолтната надценка
                        if (isset($price)) {
                            $price = $price * (1 + $defaultSurcharge);
                        }
                    }
                }
            }

            // Ако има цена
            if (isset($price)) {
                $vat = 1;
                if($isFirstCall) {
                    if ($listRec->vat == 'yes') {
                         $vat = 1 + cat_Products::getVat($productId, $datetime, $listRec->vatExceptionId);
                    }

                    $cRate = currency_CurrencyRates::getRate($datetime, $listRec->currency, null);
                    if(!empty($cRate)){
                        $rate = 1 / $cRate;
                        $price = $price * $vat * $rate;
                        $price = price_Lists::roundPrice($listRec, $price);
                        $price = $price / ($vat * $rate);
                    } else {
                        wp($cRate, $datetime, $listRec->currency);
                        $price = null;
                    }
                }
               
                if ($canUseCache) {
                    price_Cache::setPrice($price, $listId, $productId, $discountIncluded);
                }
            }
        }

        // Връщаме намерената цена
        return $price;
    }


    /**
     * Как политиката образува цената на артикула: стъпките по веригата от политики, както в getPrice()
     *
     * @param int           $listId    - ид на ЦП
     * @param int           $productId - ид на артикул
     * @param datetime|null $datetime  - към кой момент, по подразбиране точно сега (като ПОС терминала)
     *
     * @return array $res - 'price' (крайната цена по getPrice), 'datetime' (моментът) и 'steps' (по една за всяка ЦП по веригата)
     */
    public static function explainPrice($listId, $productId, $datetime = null)
    {
        // Точният момент не минава през price_Cache, който се обновява чак в края на хита
        $datetime = price_ListToCustomers::canonizeTime($datetime ?? dt::now());
        $res = array('price' => self::getPrice($listId, $productId, null, $datetime), 'datetime' => $datetime, 'steps' => array());

        $seen = array();
        while (!empty($listId) && empty($seen[$listId])) {
            $seen[$listId] = true;
            $step = array('listId' => $listId, 'price' => self::getPrice($listId, $productId, null, $datetime));

            // Активната вариация замества политиката изцяло, включително наследяването ѝ
            $ruleListId = $listId;
            $variationId = price_ListVariations::getActiveVariationId($listId, $datetime);
            if (!empty($variationId)) {
                $step['variationId'] = $ruleListId = $variationId;
            }
            $listRec = price_Lists::fetch($ruleListId);
            $rule = self::getBestRule($ruleListId, $productId, $datetime);

            $listId = null;
            if ($rule) {
                $step['ruleId'] = $rule->id;
                $step['validFrom'] = $rule->validFrom ?? null;
                $step['validUntil'] = $rule->validUntil ?? null;
                $step['discount'] = $rule->discount ?? null;
                if ($rule->type == 'value') {
                    $step['source'] = 'productRule';
                    $step['rulePrice'] = $rule->price ?? null;
                    $step['currency'] = $rule->currency ?? null;
                    $step['vat'] = $rule->vat ?? null;
                } else {
                    $step['source'] = ($rule->type == 'discount') ? 'productMargin' : 'groupMargin';
                    $step['groupId'] = $rule->groupId ?? null;
                    $step['calculation'] = $rule->calculation ?? null;
                    $listId = $listRec->parent ?? null;
                }
            } elseif (isset($listRec->defaultSurcharge) && !empty($listRec->parent)) {
                $step['source'] = 'defaultSurcharge';
                $step['discount'] = $listRec->defaultSurcharge;
                $listId = $listRec->parent;
            } else {
                $step['source'] = 'none';
            }
            $res['steps'][] = $step;
        }

        return $res;
    }


    /**
     * Правилото, определящо цената на артикула в посочената ЦП към посочения момент.
     * Ако правилата са заредени групово с preloadRules(), се чете от кеша без заявка.
     *
     * @param int      $listId    - ид на ЦП (след замяната с активната вариация)
     * @param int      $productId - ид на артикул
     * @param datetime $datetime  - канонизиран момент
     *
     * @return stdClass|null $rec - правилото или NULL, ако няма
     */
    protected static function getBestRule($listId, $productId, $datetime)
    {
        $mapKey = "{$listId}|{$datetime}";
        if (isset(static::$preloadedRules[$mapKey][$productId])) {

            return isset(static::$rulesMap[$mapKey][$productId]) ? static::$rulesMap[$mapKey][$productId] : null;
        }

        return static::fetchBestRule($listId, $productId, $datetime);
    }


    /**
     * Правилото за един артикул с една заявка - оригиналното търсене, без кеш
     *
     * @param int      $listId
     * @param int      $productId
     * @param datetime $datetime
     *
     * @return stdClass|null $rec
     */
    protected static function fetchBestRule($listId, $productId, $datetime)
    {
        $query = self::getQuery();
        $query->where("#listId = {$listId} AND #validFrom <= '{$datetime}' AND (#validUntil IS NULL OR #validUntil >= '{$datetime}')");
        $query->where("#productId = {$productId}");

        if ($listId != price_ListRules::PRICE_LIST_COST) {
            // Ако групите са предварително заредени да се използват от тем иначе да се фечнат
            $groups = static::$groupsMap[$productId]
                ?? keylist::toArray(cat_Products::fetchField($productId, 'groups'));
            if (countR($groups)) {
                $query->in('groupId', $groups, false, true);
            }
        }

        $query->orderBy('#priority', 'ASC');
        $query->orderBy('#validFrom,#id', 'DESC');
        $query->limit(1);

        $rec = $query->fetch();

        return !empty($rec) ? $rec : null;
    }


    /**
     * Групово зареждане за няколко ЦП заедно с ЦП, с които те сравняват отстъпката (discountCompared)
     *
     * @param array         $listIds
     * @param array         $productIds
     * @param datetime|null $datetime
     *
     * @return void
     */
    public static function preloadRulesWithCompared(array $listIds, array $productIds, $datetime = null)
    {
        $preload = array();
        foreach (array_filter($listIds) as $listId) {
            $preload[$listId] = $listId;
            $discountListId = price_Lists::fetchField($listId, 'discountCompared');
            if (!empty($discountListId)) {
                $preload[$discountListId] = $discountListId;
            }
        }

        foreach ($preload as $listId) {
            static::preloadRules($listId, $productIds, $datetime);
        }
    }


    /**
     * Групово зареждане на правилата за посочените артикули - по едно обхождане на таблицата
     * за всяко ниво от веригата ЦП, вместо по една заявка на артикул.
     *
     * @see getBestRule()
     *
     * @param int           $listId     - от коя ЦП тръгва ценообразуването
     * @param array         $productIds - ид-та на артикулите
     * @param datetime|null $datetime   - към кой момент или NULL за сега
     *
     * @return void
     */
    public static function preloadRules($listId, array $productIds, $datetime = null)
    {
        $productIds = array_filter(array_unique($productIds), 'is_numeric');
        if (!countR($productIds)) return;

        $datetime = price_ListToCustomers::canonizeTime($datetime);

        // Тук се само чете, затова всичко минава през репликата, ако е конфигурирана.
        // Форсира се веднъж за цялата верига - всяко форсиране отваря нова връзка към
        // репликата и я проверява с "show slave status" @see core_App::isReplicationOK()
        $me = cls::get(get_called_class());

        try {
            $me->forceReplica();
            static::preloadGroups($productIds);

            // Обхождането се решава веднъж, по незаредените на първото ниво - по-малкото артикули
            // надолу не бива да го сменят с филтър, който при дълга история (себестойността) е по-бавен
            $fullScan = null;

            // Към бащата се слиза само с артикулите, за които и getPrice() би слязло
            foreach (static::getListChain($listId, $datetime) as $chainListId) {
                if (!countR($productIds)) break;

                if (!isset($fullScan)) {
                    $loaded = static::$preloadedRules["{$chainListId}|{$datetime}"] ?? array();
                    $fullScan = (countR(array_diff_key(array_flip($productIds), $loaded)) >= self::PRELOAD_FULL_SCAN_FROM);
                }

                // Групите на артикулите от това ниво - по тях се търсят груповите правила
                $allGroups = array();
                foreach ($productIds as $productId) {
                    $groups = isset(static::$groupsMap[$productId]) ? static::$groupsMap[$productId] : array();
                    foreach ($groups as $groupId) {
                        $allGroups[$groupId] = $groupId;
                    }
                }

                static::preloadListRules($chainListId, $productIds, $allGroups, $datetime, $fullScan);
                $productIds = static::getProductsNeedingParent($chainListId, $productIds, $datetime);
            }
        } finally {
            $me->unforceReplica();
        }
    }


    /**
     * Веригата ЦП, през които може да мине ценообразуването - същият обход като рекурсията
     * в getPrice(), включително замяната с активната вариация.
     *
     * @param int      $listId
     * @param datetime $datetime
     *
     * @return array $res - ид-тата на ЦП, от избраната към корена
     */
    protected static function getListChain($listId, $datetime)
    {
        $res = $replaced = array();

        while (!empty($listId)) {

            // Всяка ЦП се заменя с вариацията си само веднъж - иначе вариация, чийто баща е
            // самата варирана ЦП, зацикля и собствените ѝ правила никога не се стигат
            // @see price_ListRules::$alreadyReplaced
            if (!array_key_exists($listId, $replaced)) {
                $variationId = price_ListVariations::getActiveVariationId($listId, $datetime);
                if (!empty($variationId)) {
                    $replaced[$listId] = true;
                    $listId = $variationId;
                }
            }

            // Предпазване от зациклане при наследственост в кръг
            if (array_key_exists($listId, $res)) break;
            $res[$listId] = $listId;

            if (!array_key_exists($listId, static::$listRecCache)) {
                static::$listRecCache[$listId] = price_Lists::fetch($listId);
            }

            $listRec = static::$listRecCache[$listId];
            $listId = (is_object($listRec) && !empty($listRec->parent)) ? $listRec->parent : null;
        }

        return $res;
    }


    /**
     * Кои от заредените артикули търсят цената си и в бащата - същото условие като в getPrice()
     *
     * @param int      $listId
     * @param array    $productIds
     * @param datetime $datetime
     *
     * @return array $res
     */
    protected static function getProductsNeedingParent($listId, $productIds, $datetime)
    {
        $listRec = static::$listRecCache[$listId] ?? null;
        if (!is_object($listRec) || empty($listRec->parent)) return array();

        $mapKey = "{$listId}|{$datetime}";
        $res = array();
        foreach ($productIds as $productId) {

            // Без заредено правило (напр. след изключение) слиза - по-добре излишно, отколкото пропуснато
            if (!isset(static::$preloadedRules[$mapKey][$productId])) {
                $res[$productId] = $productId;
                continue;
            }

            $rec = static::$rulesMap[$mapKey][$productId] ?? null;
            if (is_object($rec) ? (($rec->type ?? null) != 'value') : isset($listRec->defaultSurcharge)) {
                $res[$productId] = $productId;
            }
        }

        return $res;
    }


    /**
     * Зарежда печелившите правила на едно ниво от веригата ЦП
     *
     * @param int      $listId
     * @param array    $productIds
     * @param array    $allGroups
     * @param datetime $datetime
     * @param bool     $fullScan - да се обходят всички правила в ЦП, без филтър по артикул
     *
     * @return void
     */
    protected static function preloadListRules($listId, $productIds, $allGroups, $datetime, $fullScan = false)
    {
        $mapKey = "{$listId}|{$datetime}";

        // При повторно извикване се обработват само артикулите, за които още не е търсено
        $newIds = array();
        foreach ($productIds as $productId) {
            if (!isset(static::$preloadedRules[$mapKey][$productId])) {
                $newIds[$productId] = $productId;
            }
        }
        if (!countR($newIds)) return;

        $where = "#listId = {$listId} AND #validFrom <= '{$datetime}' AND (#validUntil IS NULL OR #validUntil >= '{$datetime}')";

        // Победителят се кодира в един сортируем стринг с фиксирана ширина, за да се вземе с
        // едно GROUP BY вместо с по едно "ORDER BY ... LIMIT 1" на артикул. Приоритетът се
        // обръща (по-малкият е по-силен, липсващият - най-силен, преди невалидната празна
        // стойност), а датата и ид-то и без това се търсят в намаляващ ред.
        $query = self::getQuery();
        $query->XPR('winner', 'varchar', "MAX(CONCAT(LPAD(10 - COALESCE(#priority + 0, -1), 2, '0'), #validFrom, LPAD(#id, 10, '0')))");
        $query->where($where);
        $query->where('#productId IS NOT NULL');

        if (!$fullScan && countR($newIds) < self::PRELOAD_FULL_SCAN_FROM) {
            $query->in('productId', $newIds);
        }

        $query->groupBy('productId');
        $query->show('productId,winner');

        $bestKey = $ruleIdByProduct = $groupRuleByProduct = $rules = array();
        while ($winnerRec = $query->fetch()) {
            if (!isset($newIds[$winnerRec->productId])) continue;

            $bestKey[$winnerRec->productId] = $winnerRec->winner;
            $ruleIdByProduct[$winnerRec->productId] = (int) substr($winnerRec->winner, -10);
        }

        // Груповите правила са малко на брой - взимат се наведнъж и се сравняват в PHP
        if ($listId != price_ListRules::PRICE_LIST_COST && countR($allGroups)) {
            $groupRules = array();
            $gQuery = self::getQuery();
            $gQuery->where($where);
            $gQuery->in('groupId', $allGroups);
            while ($gRec = $gQuery->fetch()) {
                $groupRules[$gRec->groupId][] = $gRec;
            }

            foreach ($newIds as $productId) {
                $groups = isset(static::$groupsMap[$productId]) ? static::$groupsMap[$productId] : array();
                foreach ($groups as $groupId) {
                    if (!isset($groupRules[$groupId])) continue;

                    foreach ($groupRules[$groupId] as $gRec) {
                        $sortKey = static::getRuleSortKey($gRec);
                        if (isset($bestKey[$productId]) && $sortKey <= $bestKey[$productId]) continue;

                        $bestKey[$productId] = $sortKey;
                        $groupRuleByProduct[$productId] = $gRec;
                        unset($ruleIdByProduct[$productId]);
                    }
                }
            }
        }

        // Пълните записи на спечелилите продуктови правила - с една заявка. Условието за
        // валидност се повтаря, за да не се приложи правило, отпаднало между двете заявки
        if (countR($ruleIdByProduct)) {
            $recsById = array();
            $rQuery = self::getQuery();
            $rQuery->where($where);
            $rQuery->in('id', $ruleIdByProduct);
            while ($rRec = $rQuery->fetch()) {
                $recsById[$rRec->id] = $rRec;
            }

            foreach ($ruleIdByProduct as $productId => $ruleId) {
                if (isset($recsById[$ruleId])) {
                    $rules[$productId] = $recsById[$ruleId];
                    continue;
                }

                // Победителят е отпаднал между двете заявки - следващото подходящо правило
                // се търси поединично, иначе артикулът би останал без правило
                $fallbackRec = static::fetchBestRule($listId, $productId, $datetime);
                if (!empty($fallbackRec)) {
                    $rules[$productId] = $fallbackRec;
                }
            }
        }

        foreach ($groupRuleByProduct as $productId => $gRec) {
            $rules[$productId] = $gRec;
        }

        // Кешът се пипа чак тук - при изключение в някоя от заявките не остават маркери
        // за заредени артикули, за които правило така и не е намерено
        if (!isset(static::$rulesMap[$mapKey])) {
            static::$rulesMap[$mapKey] = array();
        }
        if (!isset(static::$preloadedRules[$mapKey])) {
            static::$preloadedRules[$mapKey] = array();
        }

        static::$rulesMap[$mapKey] += $rules;
        static::$preloadedRules[$mapKey] += array_fill_keys($newIds, true);
    }


    /**
     * Ключ за подредба на правило - същата подредба като в getBestRule(), но смятана в PHP.
     * Форматът трябва да съвпада с този от MySQL израза в preloadListRules().
     *
     * @param stdClass $rec
     *
     * @return string
     */
    protected static function getRuleSortKey($rec)
    {
        $priority = 10 - (isset($rec->priority) ? (int) $rec->priority : -1);

        return str_pad($priority, 2, '0', STR_PAD_LEFT) . $rec->validFrom . str_pad($rec->id, 10, '0', STR_PAD_LEFT);
    }


    /**
     * Обръща цената от записа в основна валута без ддс
     *
     * @param stdClass $rec
     * @param float    $vat
     * @param datetime $datetime
     *
     * @return float $price
     */
    public static function normalizePrice($rec, $vat, $datetime)
    {
        $price = $rec->price;

        if (!array_key_exists($rec->listId, static::$listRecCache)) {
            static::$listRecCache[$rec->listId] = price_Lists::fetch($rec->listId);
        }
        $listRec = static::$listRecCache[$rec->listId];
        list($date, ) = explode(' ', $datetime);
        
        // В каква цена е този ценоразпис?
        $currency = $rec->currency;
        
        if (!$currency) {
            $currency = $listRec->currency;
        }
        
        if (!$currency) {
            $currency = acc_Periods::getBaseCurrencyCode($listRec->createdOn);
        }
        
        // Конвертираме в базова валута
        $price = currency_CurrencyRates::convertAmount($price, $date, $currency);
        
        // Ако правилото е с включен ват или не е зададен, но ценовата оферта е с VAT, той трябва да се извади
        if ($rec->vat == 'yes' || (!$rec->vat && $listRec->vat == 'yes')) {
            // TODO: Тук трябва да се извади VAT, защото се смята, че тези цени са без VAT
            $price = $price / (1 + $vat);
        }
        
        return $price;
    }
    
    
    /**
     * Подготвя формата за въвеждане на правила
     */
    protected static function on_AfterPrepareEditForm($mvc, $res, $data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        $rec->type ??= null;
        
        $masterRec = price_Lists::fetch($rec->listId);
        $productFieldParams = array('listId' => $masterRec->id);
        if($rec->listId != price_ListRules::PRICE_LIST_COST){
            $productFieldParams['onlyPublic'] = true;
        }
        $form->setFieldTypeParams('productId', $productFieldParams);
        
        $masterTitle = $masterRec->title;
        $parentTitle = '';
        if (!empty($masterRec->parent)) {
            $parentRec = price_Lists::fetch($masterRec->parent);
            $parentTitle = $parentRec->title;
        }
        
        if (Request::get('productId') && $rec->type == 'value' && $form->cmd != 'refresh') {
            $form->setReadOnly('productId');
        }
        
        $form->FNC('targetPrice', 'double(Min=0)', 'caption=Желана цена,after=discount,input');
        
        if ($rec->type == 'groupDiscount' || $rec->type == 'discount') {
            $calcOpt = array();
            $calcOpt['forward'] = "[{$masterTitle}] = [{$parentTitle}] ± %";
            $calcOpt['reverse'] = "[{$parentTitle}] = [{$masterTitle}] ± %";
            $form->setOptions('calculation', $calcOpt);
        }
        
        switch ($rec->type) {
            case 'groupDiscount':
                $form->setField('productId,price,currency,vat,targetPrice', 'input=none');
                $data->singleTitle = 'правило за групов марж';
                break;
            case 'discount':
                $form->setField('groupId,price,currency,vat', 'input=none');
                $data->singleTitle = 'правило за марж';
                $form->getField('targetPrice')->unit = '|*' . $masterRec->currency . ', ';
                $form->getField('targetPrice')->unit .= ($masterRec->vat == 'yes') ? '|с ДДС|*' : '|без ДДС|*';
                 break;
            case 'value':
                $form->setFieldType('discount', core_Type::getByName('percent(Min=0)'));
                $form->setField('discount', 'caption=Отстъпка');
                $form->setField('groupId,calculation,targetPrice', 'input=none');
                $data->singleTitle = 'правило за продуктова цена';
                if (empty($rec->id)) {
                    $form->setDefault('currency', $masterRec->currency);
                    $form->setDefault('vat', $masterRec->vat);
                } else {
                    $form->setReadOnly('currency');
                    $form->setReadOnly('vat');
                }
                break;
        }
        
        if (empty($rec->id)) {
            $defaultUntil = Mode::get('PRICE_VALID_UNTIL');
            $rec->validFrom = Mode::get('PRICE_VALID_FROM');
            if($defaultUntil > $rec->validFrom){
                $rec->validUntil = $defaultUntil;
            }
        }
    }
    
    
    /**
     * Вариантите за добавяне на правило, както бутоните над таблиците
     *
     * @param int $masterId
     * @return array
     */
    public function getCreateVariants_($masterId)
    {
        $res = array('value' => array('title' => 'Стойност', 'params' => array('type' => 'value', 'priority' => 1)));

        // Маржовете се смятат спрямо наследената политика
        $parentId = price_Lists::fetchField((int) $masterId, 'parent');
        if (!empty($parentId)) {
            $res['discount'] = array('title' => 'Продуктов марж', 'params' => array('type' => 'discount', 'priority' => 1));
            $res['groupDiscount'] = array('title' => 'Групов марж - среден приоритет', 'params' => array('type' => 'groupDiscount', 'priority' => 2));
            $res['groupDiscountLow'] = array('title' => 'Групов марж - нисък приоритет', 'params' => array('type' => 'groupDiscount', 'priority' => 3));
        }

        return $res;
    }


    /**
     * Подготовка на бутоните на формата за добавяне/редактиране
     */
    protected static function on_AfterPrepareEditToolbar($mvc, &$res, $data)
    {
        $form = &$data->form;
        if (Request::get('productId') && ($form->rec->type ?? null) == 'value' && $form->cmd != 'refresh') {
            $data->form->toolbar->removeBtn('saveAndNew');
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
            $now = dt::verbal2mysql();
            
            if (empty($rec->validFrom)) {
                $rec->validFrom = $now;
                Mode::setPermanent('PRICE_VALID_FROM', null);
            }
            
            // Проверка за грешки и изчисляване на отстъпката, ако е зададена само желаната цена
            if (in_array($rec->type ?? null, array('discount', 'groupDiscount'))) {
                if (!isset($rec->discount) && !isset($rec->targetPrice)) {
                    $form->setError('discount,targetPrice', 'Трябва да се зададе стойност или за отстъка или за желана цена');
                } elseif (!empty($rec->discount) && !empty($rec->targetPrice)) {
                    $form->setError('discount,targetPrice', 'Не може да се зададе стойност едновременно за отстъка и за желана цена');
                } elseif (!empty($rec->targetPrice)) {
                    $listRec = price_Lists::fetch($rec->listId);
                    expect($listRec->parent);
                    $parentPrice = self::getPrice($listRec->parent, $rec->productId, null, $rec->validFrom);
                    
                    if (!$parentPrice) {
                        $parentRec = price_Lists::fetch($listRec->parent);
                        $parentTitle = price_Lists::getVerbal($parentRec, 'title');
                        $form->setError('targetPrice', "Липсва цена за продукта от политика|* \"{$parentTitle}\"");
                    } else {
                        
                        // Начисляваме VAT, ако политиката е с начисляване
                        if ($listRec->vat == 'yes') {
                            $vat = cat_Products::getVat($rec->productId, $rec->validFrom, $listRec->vatExceptionId);
                            $parentPrice = $parentPrice * (1 + $vat);
                        }
                        
                        // В каква валута е този ценоразпис?
                        $currency = $listRec->currency;
                        if (!$currency) {
                            $currency = acc_Periods::getBaseCurrencyCode($rec->validFrom);
                        }
                        
                        // Конвертираме в базова валута
                        $parentPrice = currency_CurrencyRates::convertAmount($parentPrice, $rec->validFrom, $currency);
                        $parentPrice = round($parentPrice, 10);
                        
                        if ($rec->calculation == 'reverse') {
                            $rec->discount = ($parentPrice / $rec->targetPrice) - 1;
                        } else {
                            $rec->discount = ($rec->targetPrice / $parentPrice) - 1;
                        }
                    }
                }
            }
            
            if (!empty($rec->validUntil) && ($rec->validUntil <= $rec->validFrom)) {
                $form->setError('validUntil', 'Правилото трябва да е в сила до по-късен момент от началото му');
            }

            if (($rec->currency ?? null) == 'BGN' && $rec->validFrom >= acc_Setup::getEurozoneDate()) {
                $form->setError('currency,validUntil', 'Не може да се задава правило в BGN с период на валидност след влизането в еврозоната|*!');
            }

            if ($rec->validFrom && !$form->gotErrors() && $rec->validFrom > $now) {
                Mode::setPermanent('PRICE_VALID_FROM', $rec->validFrom);
            }
            
            if (!$form->gotErrors()) {
                Mode::setPermanent('PRICE_VALID_UNTIL', $rec->validUntil ?? null);
            }
        }
    }
    
    
    /**
     * Премахва кеша за интервалите от време
     */
    protected static function on_AfterSave($mvc, &$id, &$rec, $fields = null)
    {
        static::flushPreloadedRules();

        if (!empty($rec->listId)) {

            if (empty($rec->validFrom) || $rec->validFrom <= dt::now()) {
                $mvc->invalidateListsOnShutdown[$rec->listId] = $rec->listId;
            } else {
                core_CallOnTime::setOnce('price_Cache', 'InvalidatePriceList', $rec->listId, $rec->validFrom);
            }
            if (($rec->validUntil ?? null) > dt::now()) {
                core_CallOnTime::setOnce('price_Cache', 'InvalidatePriceList', $rec->listId, $rec->validUntil);
            }
        }
    }


    /**
     * Изчиства груповия кеш на правилата - иначе след запис/изтриване в същия хит
     * ценообразуването ще ползва старото правило
     *
     * @see preloadRules()
     */
    public static function on_AfterDelete($mvc, &$numDelRows, $query, $cond)
    {
        static::flushPreloadedRules();
    }


    /**
     * Забравя груповото зареждане за един артикул - за всички ЦП и дати
     *
     * @param int $productId
     *
     * @return void
     */
    protected static function forgetPreloadedProduct($productId)
    {
        foreach (array_keys(static::$preloadedRules) as $mapKey) {
            unset(static::$preloadedRules[$mapKey][$productId], static::$rulesMap[$mapKey][$productId]);
        }
    }


    /**
     * Изчиства груповия кеш на правилата
     *
     * @return void
     */
    public static function flushPreloadedRules()
    {
        static::$rulesMap = static::$preloadedRules = array();
    }


    /**
     * Изпълнява се на шътдаун
     */
    public static function on_Shutdown($mvc)
    {
        // Ако има списъци за инвалидиране на кешираните цени да се инвалидират
        if (is_array($mvc->invalidateListsOnShutdown)) {
            foreach ($mvc->invalidateListsOnShutdown as $listId) {
                price_Cache::callback_InvalidatePriceList($listId);
            }
        }
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     *
     * @param core_Mvc $mvc
     * @param string   $requiredRoles
     * @param string   $action
     * @param stdClass $rec
     * @param int      $userId
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'delete' && isset($rec->validFrom)) {
            if ($rec->validFrom <= dt::verbal2mysql()) {
                $requiredRoles = 'no_one';
            }
        }
        
        if (($action == 'add' || $action == 'delete') && isset($rec->productId)) {
            $state = cat_Products::fetchField($rec->productId, 'state');
            if (!in_array($state, array('active', 'template'))) {
                $requiredRoles = 'no_one';
            } else {
                $isPublic = cat_Products::fetchField($rec->productId, 'isPublic');
                if ($isPublic == 'no' && $rec->listId != price_ListRules::PRICE_LIST_COST) {
                    $requiredRoles = 'no_one';
                }
            }
        }
        
        if (($action == 'add' || $action == 'edit' || $action == 'delete' || $action == 'import') && isset($rec->listId)) {
            if (!price_Lists::haveRightFor('edit', $rec->listId)) {
                $requiredRoles = 'no_one';
            }
        }
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Mvc $mvc
     * @param stdClass $row Това ще се покаже
     * @param stdClass $rec Това е записа в машинно представяне
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec)
    {
        $now = dt::verbal2mysql();
        
        if ($rec->validFrom > $now) {
            $state = 'draft';
        } else {
            $state = 'active';
            if (isset($rec->validUntil) && $rec->validUntil < $now) {
                $state = 'closed';
            } else {
                if ($rec->type == 'groupDiscount') {
                    if ($mvc->fetchField("#listId = {$rec->listId} AND #type = 'groupDiscount' AND #groupId = {$rec->groupId} AND #validFrom > '{$rec->validFrom}' AND #validFrom <= '{$now}'")) {
                        $state = 'closed';
                    }
                } elseif ($mvc->fetchField("#listId = {$rec->listId} AND (#type = 'discount' OR #type = 'value') AND #productId = {$rec->productId} AND #validFrom > '{$rec->validFrom}' AND #validFrom <= '{$now}'")) {
                    $state = 'closed';
                }
            }
        }
        
        // Ако цената има повече от 2 дробни цифри, показва се до 5-я знак, иначе до втория
        $priceStr = (string) ($rec->price ?? '');
        $decimalPart = strrchr($priceStr, '.');
        $strlen = ($decimalPart === false) ? 0 : strlen(substr($decimalPart, 1));
        if ($strlen > 2) {
            $mvc->getFieldType('price')->params['decimals'] = 5;
        } else {
            $mvc->getFieldType('price')->params['decimals'] = 2;
        }
        
        $price = $mvc->getFieldType('price')->toVerbal($rec->price ?? null);
        
        // Област
        if (isset($rec->productId)) {
            $row->domain = cat_Products::getShortHyperlink($rec->productId);
        } elseif (isset($rec->groupId)) {
            $row->domain = '<b>' . $mvc->getVerbal($rec, 'groupId') . '</b>';
        }
        
        $masterRec = price_Lists::fetch($rec->listId);
        $parentTitle = '';
        if (isset($masterRec->parent)) {
            $parentRec = price_Lists::fetch($masterRec->parent);
            $parentTitle = price_Lists::getVerbal($parentRec, 'title');
        }
        
        switch ($rec->type) {
            case 'groupDiscount':
            case 'discount':
                $signDiscount = ($rec->discount > 0 ? '+ ' : '- ');
                $rec->discount = abs($rec->discount);
                $discount = $mvc->getVerbal($rec, 'discount');
                $signDiscount = $signDiscount . $discount;
                
                if ($rec->calculation == 'reverse') {
                    $row->rule = tr("|*[|{$parentTitle}|*] / (1 {$signDiscount})");
                } else {
                    $row->rule = tr("|*[|{$parentTitle}|*] " . $signDiscount);
                }
                break;
            
            case 'value':
                $currency = $rec->currency ?? $masterRec->currency;
                $vat = $rec->vat ?? $masterRec->vat;
                $vat = ($vat == 'yes') ? 'с ДДС' : 'без ДДС';
                $price = currency_Currencies::decorate($price, $currency, true);

                $row->rule = $price . "<small>" . tr(" {$vat}") . "</small>";
                if(!empty($rec->discount)){
                    $discount = $mvc->getVerbal($rec, 'discount');
                    $row->rule .= "&nbsp;<span style= 'font-weight:normal;' class='small'>(&nbsp;" . tr('TO') . ":&nbsp;{$discount})</span>";
                }
                break;
        }
        
        // Линк към продукта
        if (isset($rec->productId)) {
            $row->productId = cat_Products::getHyperlink($rec->productId, true);
        }
        
        if (isset($rec->productId)) {
            $productRec = cat_Products::fetch($rec->productId, 'isPublic,state');
            if ($productRec->state == 'template') {
                $row->domain = ht::createHint($row->domain, 'Артикулът е шаблонен, и няма да може да бъде избиран в документите|*!', 'warning', false);
                $state = 'template';
            } elseif ($productRec->state == 'rejected') {
                $row->domain = ht::createHint($row->domain, 'Артикулът е оттеглен, и няма да може да бъде избиран в документите|*!', 'warning', false);
                $state = 'rejected';
            } elseif ($productRec->state == 'closed') {
                $row->domain = ht::createHint($row->domain, 'Артикулът е вече закрит, и няма да може да бъде избиран в документите|*!', 'warning', false);
                $state = 'closed';
            } elseif ($productRec->isPublic == 'no') {
                $row->domain = ht::createHint($row->domain, 'Артикулът е нестандартен и цената му вече не се определя от ценовата политика|*!', 'warning', false);
            }
        }
        
        $row->ROW_ATTR['class'] = (($row->ROW_ATTR ?? [])['class'] ?? '') . " state-{$state}";
        if (!self::canSeeRules($masterRec)) {
            $row->rule = doc_plg_HidePrices::getBuriedElement();
        } elseif ($state == 'active') {
            $row->rule = "<b>{$row->rule}</b>";
        }
    }


    /**
     * Може ли текущия потребител да вижда правилата на политиката
     */
    private static function canSeeRules($listRec)
    {
        static $cache = array();

        if (!array_key_exists($listRec->id, $cache)) {
            $cache[$listRec->id] = ($listRec->visiblePricesByAnyone == 'yes') || price_Lists::haveRightFor('edit', $listRec) || doc_plg_HidePrices::canSeePriceFields('price_Lists', $listRec);
        }

        return $cache[$listRec->id];
    }
    
    
    /**
     * Създава запис на себестойност на артикул
     *
     * @param int      $productId    - ид на продукт
     * @param float    $primeCost    - себестойност
     * @param datetime $validFrom    - от кога е валидна
     * @param string   $currencyCode - код на валута
     * @param string   $vat          - с ДДС или без
     *
     * @return int - ид на създадения запис
     */
    public static function savePrimeCost($productId, $primeCost, $validFrom, $currencyCode = null, $vat = 'no')
    {
        if($primeCost < 0){
            wp($primeCost);
        }

        // По подразбиране задаваме в текуща валута
        $currencyCode = !empty($currencyCode) ? $currencyCode : acc_Periods::getBaseCurrencyCode();
        
        // Във всяка API функция проверките за входните параметри са задължителни
        expect(!empty($productId) && !empty($validFrom) && !empty($primeCost), $productId, $primeCost, $validFrom, $currencyCode, $vat);
        
        $obj = (object) array('productId' => $productId,
            'type' => 'value',
            'validFrom' => $validFrom,
            'listId' => price_ListRules::PRICE_LIST_COST,
            'price' => $primeCost,
            'vat' => $vat,
            'priority' => 1,
            'createdBy' => -1,
            'currency' => $currencyCode);
        
        return self::save($obj);
    }
    
    
    /**
     * Подготвяме  общия изглед за 'List'
     */
    public function prepareDetail_($data)
    {
        if(!($data->masterId == price_ListRules::PRICE_LIST_COST)){
            $data->TabCaption = 'Правила';
            $data->Tab = 'top';
        }

        setIfNot($data->masterKey, $this->masterKey);
        setIfNot($data->masterMvc, $this->Master);
        
        // Ще разделяме записите според техните приоритети
        $data->recs1 = $data->recs2 = $data->recs3 = array();
        $data->rows1 = $data->rows2 = $data->rows3 = array();
        
        // Подготовка на заявката
        $this->prepareDetailQuery($data);
        
        // Подготовка на полетата за спицъчния изглед
        $this->prepareListFields($data);
        
        // Подготовка на филтъра
        $this->prepareListFilter($data);
        
        // За всеки приоритет
        foreach (array(1, 2, 3) as $priority) {
            
            // Подготвяме пейджър само за него
            $pager = cls::get('core_Pager', array('itemsPerPage' => $this->listItemsPerPage));
            $pager->setPageVar($this->className, $priority);
            
            // Извличаме записите само с този приоритет
            $query = clone $data->query;
            $query->where("#priority = {$priority}");
            $recs = $query->fetchAll();
            $pager->itemsCount = countR($recs);

            if($priority != 1) {
                if($data->masterData->rec->orderGroupRules == 'validFrom') {
                    arr::sortObjects($recs, 'validFrom', 'DESC');
                } else {
                    $groups = array();
                    $gQuery = cat_Groups::getQuery();
                    $gQuery->in('id', arr::extractValuesFromArray($recs, 'groupId'));
                    while($gRec = $gQuery->fetch()) {
                        $groups[$gRec->id] = cat_Groups::getVerbal($gRec, 'name');
                    }
                    foreach ($recs as $r1) {
                        $r1->_title = $groups[$r1->groupId] ?? '';
                    }

                    usort($recs, function ($a, $b) {
                        if ($a->_title === $b->_title) {
                            return ($a->validFrom > $b->validFrom) ? -1 : 1;
                        }
                        return strnatcasecmp($a->_title, $b->_title);
                    });
                }
            }

            // Вербализираме ги
           foreach($recs as $rec) {
                $data->{"recs{$priority}"}[$rec->id] = $rec;
                if (!$pager->isOnPage())  continue;

                $data->{"rows{$priority}"}[$rec->id] = $this->recToVerbal($rec, arr::combine($data->listFields, '-list'));
                if (isset($data->{"rows{$priority}"}[$rec->id]->_rowTools) && is_object($data->{"rows{$priority}"}[$rec->id]->_rowTools)) {
                    $data->{"rows{$priority}"}[$rec->id]->_rowTools = $data->{"rows{$priority}"}[$rec->id]->_rowTools->renderHtml();
                }
            }
            
            // Записваме подготвения пейджър
            $data->{"pager{$priority}"} = $pager;
        }
        
        return $data;
    }
    
    
    /**
     * Рендираме детайла
     *
     * @param stdClass $data
     *
     * @return core_ET $tpl
     */
    public function renderDetail_($data)
    {
        $masterRec = $data->masterData->rec;
        $tpl = getTplFromFile('price/tpl/ListRules.shtml');
        
        unset($data->listFields['priority']);
        $display = (!Mode::is('text', 'xhtml') && !Mode::is('printing') && !Mode::is('pdf') && !Mode::is('inlineDocument'));
        
        if ($masterRec->state != 'rejected' && $display === true) {
            $img = ht::createElement('img', array('src' => sbf('img/16/tools.png', '')));
            $data->listFields = arr::combine(array('_rowTools' => '|*' . $img->getContent()), arr::make($data->listFields, true));
        }

        $tpl->append($this->renderListFilter($data), 'ListFilter');
        $retUrl = getRetUrl();

        // За всеки приоритет
        foreach (array(1 => 'Правила с висок приоритет', 2 => 'Правила със среден приоритет', 3 => 'Правила с нисък приоритет') as $priority => $title) {
            $block = clone $tpl->getBlock('PRIORITY');
            $appendTable = true;
            $fRows = $data->{"rows{$priority}"};
            $fields = $data->listFields;

            $fields['rule'] = 'Стойност';
            $table = cls::get('core_TableView', array('mvc' => $this));

            $toolbar = cls::get('core_Toolbar');
            $fields = core_TableView::filterEmptyColumns($fRows, $fields, '_rowTools');

            // Добавяме бутони за добавяне към всеки приоритет
            if ($priority == 1) {
                $fields['domain'] = 'Артикул';
                if ($display === true && $this->haveRightFor('add', (object) array('listId' => $masterRec->id))) {
                    $url = array($this, 'add', 'type' => 'value', 'listId' => $masterRec->id, 'productId' => $data->listFilter->rec->product ?? null, 'priority' => $priority);
                    if(countR($retUrl)){
                        $url['ret_url'] = $retUrl;
                    }

                    $toolbar->addBtn('Стойност', $url, null, 'title=Задаване на цена на артикул,ef_icon=img/16/wooden-box.png');
                }

                if ($this->haveRightFor('import', (object)array($this->masterKey => $data->masterId))) {
                    $url = array($this, 'import', 'listId' => $masterRec->id, 'ret_url' => true);
                    $toolbar->addBtn('Импорт', $url, null, 'row=2,ef_icon=img/16/import.png,title=Импортиране на ' . mb_strtolower($this->title));
                }
            } else {
                $fields['domain'] = 'Група';
            }
            
            // Ако политиката наследява друга, може да се добавят правила за марж
            if ($masterRec->parent) {
                if ($priority == 1) {
                    if ($display === true && $this->haveRightFor('add', (object) array('listId' => $masterRec->id))) {
                        $url = array($this, 'add', 'type' => 'discount', 'listId' => $masterRec->id, 'productId' => $data->listFilter->rec->product ?? null, 'priority' => $priority);
                        if(countR($retUrl)){
                            $url['ret_url'] = $retUrl;
                        }

                        $toolbar->addBtn('Продуктов марж', $url, null, 'title=Задаване на правило с % за артикул,ef_icon=img/16/tag.png');
                    }
                } else {
                    if ($display === true && $this->haveRightFor('add', (object) array('listId' => $masterRec->id))) {
                        $url = array($this, 'add', 'type' => 'groupDiscount', 'listId' => $masterRec->id, 'priority' => $priority, 'ret_url' => true);
                        if(countR($retUrl)){
                            $url['ret_url'] = $retUrl;
                        }

                        $toolbar->addBtn('Групов марж', $url, null, 'title=Задаване на групово правило с %,ef_icon=img/16/grouping.png');
                    }
                }
            } else {
                if (!countR($fRows) && $priority != 1) {
                    $appendTable = false;
                }
            }
            
            // Дали да показваме таблицата
            if ($appendTable === true) {
                $style = ($priority == 1) ? '' : 'margin-top:20px;margin-bottom:2px';
                $block->append("<div style='{$style}'><b>{$title}</b></div>", 'TABLE');
                $block->append($table->get($fRows, $fields), 'TABLE');
                if (isset($data->{"pager{$priority}"})) {
                    $block->append($data->{"pager{$priority}"}->getHtml(), 'TABLE_PAGER');
                }
            }
            
            // Рендираме тулбара
            $block->append($toolbar->renderHtml(), 'TABLE_TOOLBAR');
            $block->removeBlocks();
            $tpl->append($block, 'TABLES');
        }
        
        // Връщаме шаблона
        return $tpl;
    }
    
    
    /**
     * Връща достъпните продаваеми артикули
     */
    public static function getSellableProducts($params, $limit = null, $q = '', $onlyIds = null, $includeHiddens = false)
    {
        $products = array();
        $listId = $params['listId'] ?? null;
        $pQuery = cat_Products::getQuery();
        
        // Ако има зададен лист, ще се избират всички артикули в него (освен ако вече няма филтър)
        if (isset($params['showAllInListId']) && empty($onlyIds)) {
            $query = self::getQuery();
            $query->where("#listId = {$params['showAllInListId']} AND #productId IS NOT NULL");
            $query->show('productId');
            $query->groupBy('productId');
            $onlyIds = arr::extractValuesFromArray($query->fetchAll(), 'productId');
        }
        
        if (is_array($onlyIds)) {
            if (!countR($onlyIds)) {
                
                return array();
            }
            $ids = implode(',', $onlyIds);
            $pQuery->where("#id IN ({$ids})");
        } elseif (ctype_digit("{$onlyIds}")) {
            $pQuery->where("#id = {$onlyIds}");
        } else {
            $pQuery->where("#state != 'closed' AND #state != 'rejected'");
            if (!isset($params['showTemplates'])) {
                $pQuery->where("#state != 'template'");
            }
            if (isset($params['onlyPublic'])) {
                $pQuery->where("#isPublic = 'yes'");
            }

            if ($listId != price_ListRules::PRICE_LIST_COST) {
                $pQuery->where("#canSell = 'yes'");
            }
            
            if ($listId == price_ListRules::PRICE_LIST_COST) {
                $pQuery->orWhere("#generic = 'yes'");
            }
            
            // Ако има подадени групи се филтрира по тях
            if (!empty($params['groups'])) {
                plg_ExpandInput::applyExtendedInputSearch('cat_Products', $pQuery, $params['groups']);
            }
        }

        cat_Products::addSearchQueryToKey2SelectArr($pQuery, $q, $limit);
        while ($pRec = $pQuery->fetch()) {
            $products[$pRec->id] = cat_Products::getRecTitle($pRec, false);
        }
        
        return $products;
    }
    
    
    /**
     * След началното установяване на този мениджър
     */
    public static function loadSetupData()
    {
        // Ако няма правила създаваме дефолтни
        if (!self::count()) {
            cls::get('cat_Groups')->setupMvc();
            $path = getFullPath('price/csv/CatalogRules.csv');
            $csv = csv_Lib::getCsvRowsFromFile(file_get_contents($path), array('firstRow' => false, 'delimiter' => ','));
            $csvRows = $csv['data'];
            if (is_array($csvRows)) {
                foreach ($csvRows as $row) {
                    self::addGroupRule(self::PRICE_LIST_CATALOG, $row[1], $row[2]);
                }
            }
        }
    }


    /**
     * Преди масово ценообразуване — кешира групите на артикулите.
     *
     * @param array  $products    - или масив от productId-та (ще се фечнат),
     *                              или мап productId => stdClass с готово поле за групите
     * @param string $groupField  - име на полето с групите в подадените обекти
     * @return void
     */
    public static function preloadGroups(array $products, $groupField = 'groups')
    {
        $toFetch = array();

        foreach ($products as $key => $val) {
            if (is_object($val)) {
                // готов запис — групите се вземат директно, ключът е productId
                $pid = $key;
                $groups = keylist::toArray($val->{$groupField} ?? '');

                // Сменени групи означават, че вече избраното правило може да е по стара група
                if (isset(static::$groupsMap[$pid]) && static::$groupsMap[$pid] != $groups) {
                    static::forgetPreloadedProduct($pid);
                }

                static::$groupsMap[$pid] = $groups;
            } else {
                // само ид — събираме за групов фечч
                $toFetch[$val] = $val;
            }
        }

        $missing = array_diff(array_filter($toFetch), array_keys(static::$groupsMap));
        if (countR($missing)) {
            $query = cat_Products::getQuery();
            $query->in('id', $missing);
            $query->show('id,groups');
            while ($rec = $query->fetch()) {
                static::$groupsMap[$rec->id] = keylist::toArray($rec->groups);
            }
            // маркираме празните/несъществуващите, за да няма повторен единичен фечч
            foreach ($missing as $pid) {
                static::$groupsMap[$pid] = static::$groupsMap[$pid] ?? array();
            }
        }
    }
}
