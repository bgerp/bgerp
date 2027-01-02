<?php


/**
 * Мениджър на артикул от е-магазина.
 *
 *
 * @category  bgerp
 * @package   eshop
 *
 * @author    Milen Georgiev <milen@experta.bg> и Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class eshop_Products extends core_Master
{
    /**
     * Заглавие
     */
    public $title = 'Артикули в е-магазина';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_Modified, plg_RowTools2, eshop_Wrapper, plg_State2, cat_plg_AddSearchKeywords, cms_VerbalIdPlg, plg_Search, plg_Sorting, plg_StructureAndOrder,plg_BulSearch';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'id,code,name=Е-артикул,groupId=Група,saleState,dCount=Опции,state,createdOn,createdBy';
    
    
    /**
     * Наименование на единичния обект
     */
    public $singleTitle = 'Е-артикул';
    
    
    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'marketing_InquirySourceIntf,sales_RatingsSourceIntf';
    
    
    /**
     * Икона за единичен изглед
     */
    public $singleIcon = 'img/16/globe.png';
    
    
    /**
     * Кой има право да променя?
     */
    public $canEdit = 'eshop,ceo';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'eshop,ceo';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'eshop,ceo';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'eshop,ceo';
    
    
    /**
     * Кой има право да го изтрие?
     */
    public $canDelete = 'eshop,ceo';


    /**
     * Кой има право да изтрива създадените от системата?
     */
    public $canDeletesysdata = 'eshop,ceo';


    /**
     * Работен кеш?
     */
    protected static $cacheParams = array();
    
    
    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'code,name,info,longInfo,showParams';
    
    
    /**
     * Детайла, на модела
     */
    public $details = 'eshop_ProductDetails';
    
    
    /**
     * Хипервръзка на даденото поле и поставяне на икона за индивидуален изглед пред него
     */
    public $rowToolsSingleField = 'name';
    
    
    /**
     * Кой може да връзка артикул към ешоп-а
     */
    public $canLinktoeshop = 'eshop,ceo';
    
    
    /**
     * Кой е главния детайл
     */
    public $mainDetail = 'eshop_ProductDetails';
    
    
    /**
     * Кой може да променя състоянието
     */
    public $canChangestate = 'eshop,ceo';
    
    
    /**
     * Нов темплейт за показване
     */
    public $singleLayoutFile = 'eshop/tpl/SingleLayoutProduct.shtml';
    
    
    /**
     * Кои полета ще извличаме, преди изтриване на заявката
     */
    public $fetchFieldsBeforeDelete = 'id';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('code', 'varchar(20)', 'caption=Код');
        $this->FLD('name', 'varchar(100)', 'caption=Артикул, mandatory,width=100%');
        
        $this->FLD('image', 'fileman_FileType(bucket=eshopImages)', 'caption=Илюстрация (1),hint=препоръчително квадрат поне 600х600px');
        $this->FLD('image2', 'fileman_FileType(bucket=eshopImages)', "caption=Илюстрация (2),column=none,hint=препоръчително квадрат поне 600х600px");
        $this->FLD('image3', 'fileman_FileType(bucket=eshopImages)', "caption=Илюстрация (3),column=none,hint=препоръчително квадрат поне 600х600px");
        $this->FLD('image4', 'fileman_FileType(bucket=eshopImages)', "caption=Илюстрация (4),column=none,hint=препоръчително квадрат поне 600х600px");
        $this->FLD('image5', 'fileman_FileType(bucket=eshopImages)', "caption=Илюстрация (5),column=none,hint=препоръчително квадрат поне 600х600px");
        $this->FLD('howToSelectMainImage', 'enum(auto=Автоматично,first=Първата илюстрация,rotation=Ротация на илюстрациите)', 'caption=Основна илюстрация,notNull,value=auto');

        // В кои групи участва продукта
        $this->FLD('groupId', 'key(mvc=eshop_Groups,select=name,allowEmpty)', 'caption=Групи->Основна,mandatory,silent,refreshForm');
        $this->FLD('sharedInGroups', 'keylist(mvc=eshop_Groups,select=name)', 'caption=Групи->Допълнителни');

        // Допълнителна информация
        $this->FLD('info', 'richtext(bucket=Notes,rows=5,trustedHtml=yes)', 'caption=Описание->Кратко');
        $this->FLD('showListParams', 'keylist(mvc=cat_Params,select=typeExt)', 'caption=Описание->Параметри в списъка,optionsFunc=cat_Params::getPublic');
        $this->FLD('longInfo', 'richtext(bucket=Notes,rows=5,trustedHtml=yes)', 'caption=Описание->Разширено');
        $this->FLD('showParams', 'keylist(mvc=cat_Params,select=typeExt)', 'caption=Описание->Параметри в изгледа,optionsFunc=cat_Params::getPublic');
        $this->FLD('showPacks', 'keylist(mvc=cat_UoM,select=name)', 'caption=Описание->Опаковки/Мерки');
        $this->FLD('nearProducts', 'blob(serialize)', 'caption=Описание->Виж също,input=none,single=none,column=none');
        
        $this->FLD('orderByParam', 'varchar', 'caption=Подредба във външната част->Параметър');
        $this->FLD('orderByDir', 'enum(asc=Възходящо,desc=Низходящо)', 'caption=Подредба във външната част->Посока');
        $this->FLD('titleParamId', 'key(mvc=cat_Params,select=typeExt,allowEmpty)', 'caption=Заглавие на артикулите в детайла->Параметър');
        
        // Запитване за нестандартен продукт
        $this->FLD('coDriver', 'class(interface=cat_ProductDriverIntf,allowEmpty,select=title)', 'caption=Запитване->Драйвер,removeAndRefreshForm=coParams|proto|measureId|possibleSpam,silent');
        $this->FLD('possibleSpam', 'check', 'caption=Запитване->Евентуален спам,input=none');

        $this->FLD('proto', 'keylist(mvc=cat_Products,allowEmpty,select=name,select2MinItems=100)', 'caption=Запитване->Прототип,input=hidden,silent,placeholder=Популярни артикули');
        $this->FLD('coMoq', 'double', 'caption=Запитване->МКП,hint=Минимално количество за поръчка,silent');
        $this->FLD('measureId', 'key(mvc=cat_UoM,select=name,allowEmpty)', 'caption=Мярка,tdClass=centerCol');
        $this->FLD('quantityCount', 'enum(,3=3 количества,2=2 количества,1=1 количество)', 'caption=Запитване->Количества,placeholder=Без количество');
        $this->FLD('saleState', 'enum(single=Единичен,multi=Избор,other=Други,closed=Стар артикул,empty=Без опции,stopped=Спряно)', 'caption=Тип,input=none,notNull,value=empty');
        $this->FLD('detailActions', 'enum(none=Без действия,onlyRequests=Само запитвания,onlySell=Само купуване, mixed=Запитвания и купуване)', 'caption=Операции с артикули,input=none,notNull,value=none');
        $this->FLD('haveProductsWithPrice', 'enum(no=Не,yes=Да)', 'caption=Има детайли с цени,input=none,notNull,value=no');
        $this->FLD('domainId', 'key(mvc=cms_Domains, select=titleExt)', 'caption=Домейн,input=none');
        
        $this->setDbIndex('groupId');
        $this->setDbIndex('domainId');
    }
    
    
    /**
     * Връща мярката от драйвера ако има
     *
     * @param stdClass $rec
     *
     * @return int|NULL
     */
    private static function getUomFromDriver($rec)
    {
        $uomId = null;
        if (cls::load($rec->coDriver, true)) {
            if ($Driver = cls::get($rec->coDriver)) {
                $uomId = $Driver->getDefaultUomId($rec);
            }
        }

        return $uomId;
    }
    
    
    /**
     * Връща id на мярката по подразбиране
     */
    private static function getUomId($rec)
    {
        $rec = self::fetchRec($rec);
        
        $uomId = self::getUomFromDriver($rec);
        
        if (!$uomId) {
            $uomId = $rec->measureId;
        }
        
        if (!$uomId) {
            $uomId = cat_Setup::get('DEFAULT_MEASURE_ID');
        }
        
        if (!$uomId) {
            $uomId = cat_UoM::fetchBySysId('pcs')->id;
        }
        
        return $uomId;
    }
    
    
    /**
     * Проверка за дублиран код
     */
    protected static function on_AfterInputEditForm($mvc, $form)
    {
        $rec = $form->rec;
        
        if (!empty($form->rec->coDriver)) {
            $protoProducts = doc_Prototypes::getPrototypes('cat_Products', $form->rec->coDriver);
            
            if (countR($protoProducts)) {
                $form->setField('proto', 'input');
                $form->setSuggestions('proto', $protoProducts);
                
                if ($protoId = Request::get('protoId', 'int')) {
                    $form->setDefault('proto', keylist::addKey('', $protoId));
                }
            }

            // Ако мярката идва от драйвера
            if ($mvc->getUomFromDriver($rec)) {
                $form->setField('measureId', 'input=none');
            }
        }
        
        if ($form->isSubmitted()) {
            if (($rec->possibleSpam ?? null) == 'yes'){
                $form->setWarning('possibleSpam', 'Сигурни ли сте, че искате за този артикул да не се записват направените запитвания|*?');
            }

            $query = self::getQuery();
            $query->EXT('menuId', 'eshop_Groups', 'externalName=menuId,externalKey=groupId');
            if ($rec->id ?? null) {
                $query->where("#id != {$rec->id}");
            }
            
            $menuId = eshop_Groups::fetchField($rec->groupId, 'menuId');
            
            if (strlen($rec->code ?? '') && ($query->fetch(array("#code = '[#1#]' AND #menuId = '[#2#]'", $rec->code, $menuId)))) {
                $form->setError('code', 'Вече има продукт със същия код|*: <strong>' . eshop_Products::getHyperlink($rec, true) . '</strong>');
            }
            
            if (!$form->gotErrors()) {
                $rec->domainId = cms_Content::fetchField($menuId, 'domainId');
            }
        }
    }
    
    
    /**
     * $data->rec, $data->row
     */
    public function prepareGroupList_($data)
    {
        $data->row = $this->recToVerbal($data->rec);
    }
    
    
    /**
     * Колко е МКП, то
     *
     * @param stdClass $rec
     *
     * @return NULL|float $moq
     */
    private function getMoq($rec)
    {
        $moq = $rec->coMoq;
        if (empty($moq) && isset($rec->coDriver)) {
            if (cls::load($rec->coDriver, true)) {
                if ($Driver = cls::get($rec->coDriver)) {
                    $moq = $Driver->getMoq();
                }
            }
        }
        
        $moq = !empty($moq) ? $moq : null;
        
        return $moq;
    }


    /**
     * Връща заглавието на е-артикула
     *
     * @param stdClass $rec
     * @return string $name
     */
    public static function getDisplayTitle($rec)
    {
        $name = static::getVerbal($rec, 'name');

        $dQuery = eshop_ProductDetails::getQuery();
        $dQuery->where("#eshopProductId = {$rec->id}");
        if($dQuery->count() == 1){
            $dRec = $dQuery->fetch();
            if(!empty($dRec->title)){
                $name = eshop_ProductDetails::getVerbal($dRec, 'title');
            }
        }

        return $name;
    }


    /**
     * След обработка на вербалните стойностти
     */
    protected static function on_AfterRecToVerbal($mvc, $row, $rec, $fields = array())
    {
        if(Mode::is('wrapper', 'cms_page_External')){
            $row->name = tr(static::getDisplayTitle($rec));
        }

        if($rec->possibleSpam == 'yes'){
            if(haveRole('powerUser')){
                $row->name = ht::createHint($row->name, 'Запитванията няма да се записват, защото артикулът е отбелязан като евентуален спам|*!', 'warning');
            }
        }
        $uomId = self::getUomId($rec);
        $rec->coMoq = $mvc->getMoq($rec);
        
        // Определяме, ако има мярката на продукта
        $uom = cat_UoM::getShortName($uomId);
        $row->SingleIcon = ht::createElement('img', array('src' => sbf($mvc->getSingleIcon($rec->id), ''), 'alt' => ''));
        
        if ($rec->coMoq) {
            $row->coMoq = core_Type::getByName('double(smartRound)')->toVerbal($rec->coMoq);
            if ($uom) {
                $row->coMoq .= '&nbsp;' . $uom;
            }
        } else {
            $row->coMoq = null;
        }

        $haveInquiryBtn = false;
        if ($rec->coDriver) {
            if (marketing_Inquiries2::haveRightFor('new')) {
                if (cls::load($rec->coDriver, true)) {
                    $title = 'Изпратете запитване за|* ' . tr($rec->name);
                    Request::setProtected('classId,objectId');
                    $url = array('marketing_Inquiries2', 'new', 'classId' => $mvc->getClassId(), 'objectId' => $rec->id, 'ret_url' => true);
                    $row->coInquiry = ht::createLink(tr('Запитване'), $url, null, "ef_icon=img/16/help_contents.png,title={$title},class=productBtn,rel=nofollow");
                    Request::removeProtected('classId,objectId');
                    $haveInquiryBtn = true;
                }
            }
        }
        
        if (isset($rec->coDriver) && !cls::load($rec->coDriver, true)) {
            $row->coDriver = "<span class='red'>" . tr('Несъществуващ клас') . '</span>';
        }

        // Ако няма бутон за запитване - гледа се дали има само един детайл за запитване и се показва и този бутон
        if(!$haveInquiryBtn){
            $dQuery = eshop_ProductDetails::getQuery();
            $dQuery->where("#eshopProductId = {$rec->id} AND #action IN ('inquiry', 'both')");
            if($dQuery->count() == 1){
                $dRec = $dQuery->fetch();
                $dRec->recId = $dRec->id;
                $dRow = eshop_ProductDetails::getExternalRow($dRec);

                if(($dRow->btnInquiry ?? null) instanceof core_ET){
                    $row->coInquiry = $dRow->btnInquiry;
                }
            }
        }

        if (isset($fields['-single'])) {
            $row->orderByParam = ($rec->orderByParam == '_code') ? tr('Код') : (($rec->orderByParam == '_title') ? tr('Заглавие') : (($rec->orderByParam == '_createdOn') ? tr('Създаване') : cat_Params::getVerbal($rec->orderByParam, 'typeExt')));
            
            foreach (array('showPacks', 'showParams', 'showListParams') as $fld) {
                $hint = null;
                $showPacks = eshop_Products::getSettingField($rec->id, null, $fld, $hint);
                if (countR($showPacks)) {
                    $row->{$fld} = $mvc->getFieldType($fld)->toVerbal(keylist::fromArray($showPacks));
                    if (!empty($hint)) {
                        $row->{$fld} = ht::createHint($row->{$fld}, $hint, 'notice', false);
                    }
                }
            }

            if($rec->howToSelectMainImage == 'auto'){
                $howToSelectMainImage = eshop_Setup::get('PRODUCT_IMG_LOGIC');
                $row->howToSelectMainImage = $mvc->getFieldType('howToSelectMainImage')->toVerbal($howToSelectMainImage);
                $row->howToSelectMainImage = ht::createHint("<i class='blueText'>{$row->howToSelectMainImage}</i>", 'Автоматично от настройките на пакета', 'notice', false);
            }
        }
        
        if (isset($fields['-list'])) {
            if (haveRole('powerUser') && $rec->state != 'closed') {
                core_RowToolbar::createIfNotExists($row->_rowTools);
                $row->_rowTools->addLink('Преглед', self::getUrl($rec), 'alwaysShow,ef_icon=img/16/monitor.png,title=Преглед във външната част');
            }
            
            $dCount = eshop_ProductDetails::count("#eshopProductId = {$rec->id}");
            
            $row->dCount = core_Type::getByName('int')->toVerbal($dCount);
            $row->dCount = ht::styleNumber($row->dCount, $dCount);
        }
        
        $row->groupId = eshop_Groups::getHyperlink($rec->groupId, true);
        $row->domainId = cms_Domains::getHyperlink($rec->domainId, true);
        
        if (!empty($rec->nearProducts) && is_array($rec->nearProducts)) {
            if (isset($fields['-external'])) {
                $row->nearRows = $mvc->prepareNearProducts($rec);
            } else {
                $nearProducts = array_keys($rec->nearProducts);
                $linkArr = array();

                array_walk($nearProducts, function ($a) use (&$linkArr) {
                    if(eshop_Products::fetchField($a)){
                        $linkArr[] = eshop_Products::getHyperlink($a, true)->getContent();
                    }
                });
                $row->nearProducts = implode(', ', $linkArr);
            }
        }
    }
    
    
    /**
     * Връща данните за свързаните артикули, за показване във външната час
     *
     * @param stdClass $rec - запис
     *
     * @return array $rows - записи
     */
    private function prepareNearProducts($rec)
    {
        $rows = array();
        
        // Ако няма свързани артикули, се връща празен обект
        if (!is_array($rec->nearProducts)) {
            return $rows;
        }
        
        // За всеки свързан
        $nearProducts = array_keys($rec->nearProducts);
        
        foreach ($nearProducts as $productId) {
            
            // Ако е затворен, се пропуска
            $productRec = eshop_Products::fetch($productId);
            if (!is_object($productRec) || $productRec->state == 'closed' || $productRec->saleState == 'closed') {
                continue;
            }
            
            $row = new stdClass();
            $productUrl = self::getUrl($productRec);
            $productTitle = eshop_Products::getTitleById($productId);
            $row->nearLink = ht::createLink($productTitle, $productUrl, null, 'class=productName');
            
            // Ако има се показва тъмбнейл, към него
            $thumb = static::getProductThumb($productRec, 400, 400);
            if (empty($thumb)) {
                $thumb = new thumb_Img(getFullPath('eshop/img/noimage' . (cms_Content::getLang() == 'bg' ? 'bg' : 'en') .'.png'), 300, 300, 'path');
            }
            
            $thumbHtml = $thumb->createImg(array('class' => 'eshopNearProductThumb', 'title' => $productTitle))->getContent();
            $row->nearThumb = ht::createLink($thumbHtml, $productUrl, null, 'class=productImage');
            $rows[$productId] = $row;
        }
        
        return $rows;
    }
    
    
    /**
     * Какви са дефолтните данни за създаване на запитване
     *
     * @param mixed $id - ид или запис
     *
     * @return array $res
     *               ['title']         - заглавие
     *               ['drvId']         - ид на драйвер
     *               ['lg']            - език
     *               ['protos']        - списък от прототипни артикули
     *               ['possibleSpam']  - дали е потенциален спам
     *               ['quantityCount'] - опционален брой количества
     *               ['moq']           - МКП
     *               ['measureId']     - основна мярка
     *               ['url']           - линк
     */
    public function getInquiryData($id)
    {
        $rec = $this->fetchRec($id);
        expect410($rec, $id);

        $res = array('title' => $rec->name,
            'drvId' => $rec->coDriver,
            'lg' => cms_Content::getLang(),
            'protos' => $rec->proto,
            'quantityCount' => empty($rec->quantityCount) ? 0 : $rec->quantityCount,
            'moq' => $this->getMoq($rec),
            'possibleSpam' => $rec->possibleSpam == 'yes',
            'measureId' => static::getUomId($rec),
            'url' => static::getUrl($rec),
        );
        
        return $res;
    }
    
    
    /**
     * След подготовка на тулбара на единичен изглед.
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    protected static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        if (haveRole('powerUser') && $data->rec->state != 'closed') {
            $title = 'Преглед|* [' . cms_Domains::getTitleById($data->rec->domainId) . ']';
            $data->toolbar->addBtn($title, self::getUrl($data->rec), null, 'ef_icon=img/16/monitor.png,title=Преглед във външната част');
        }
    }
    
    
    /**
     * Подготвя информация за всички артикули от активните групи
     */
    public static function prepareAllProducts($data)
    {   $query = eshop_Groups::getQuery();
        $query->in('menuId', $data->menuId);
        $query->orLikeKeylist('sharedMenus', $data->menuId);
        $query->show('id,name,saoLevel');

        $groups = array();
        while($gRec = $query->fetch()){
            $groups[$gRec->id] = cls::get('eshop_Groups')->saoGetTitle($gRec, $gRec->name);
        }

        if (!countR($groups)) return;

        $expandedCatalog = cms_Domains::getNavigationPosition() == 'none';
        $cu = core_Users::getCurrent();
        $products = $expandedCatalog ? array() : eshop_Favourites::getProducts($cu);

        $data->groups = array();
        if(countR($products)){
            $data->groups[eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID] = new stdClass();
            $data->groups[eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID]->groupId = eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID;
            $data->groups[eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID]->menuId = $data->menuId;
            self::prepareGroupList($data->groups[eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID]);
        }

        $gQuery = eshop_Groups::getQuery();
        $groupList = implode(',', array_keys($groups));
        $gQuery->where("#id IN ({$groupList})");
        if ($expandedCatalog) eshop_Groups::setOrder($gQuery, $data->menuId);

        while ($gRec = $gQuery->fetch("#state = 'active'")) {
            $data->groups[$gRec->id] = new stdClass();
            $data->groups[$gRec->id]->groupId = $gRec->id;
            $data->groups[$gRec->id]->menuId = $data->menuId;
            $data->groups[$gRec->id]->groupRec = $gRec;
            $data->groups[$gRec->id]->showAllProducts = $expandedCatalog;
            self::prepareGroupList($data->groups[$gRec->id]);
        }

        if($cu && !$expandedCatalog){
            $products = eshop_Carts::getLastOrderedProducts($cu);
            if(countR($products)){
                $data->groups[eshop_Carts::LAST_SALES_SYSTEM_ID] = new stdClass();
                $data->groups[eshop_Carts::LAST_SALES_SYSTEM_ID]->groupId = eshop_Carts::LAST_SALES_SYSTEM_ID;
                $data->groups[eshop_Carts::LAST_SALES_SYSTEM_ID]->menuId = $data->menuId;
                self::prepareGroupList($data->groups[eshop_Carts::LAST_SALES_SYSTEM_ID]);
            }
        }

        // Страниците сочат към адреса на каталога (Bg/Products), а не към вътрешния ShowAll
        $pagerUrl = toUrl(cls::get('eshop_Groups')->getUrlByMenuId($data->menuId));
        foreach ($data->groups as $gData) {
            if (isset($gData->Pager)) {
                $gData->Pager->url = $pagerUrl;
            }
        }
    }
    
    
    /** Име на артикула и пореден номер на наличната снимка. */
    private static function getProductImageAlt($rec, $index)
    {
        return tr($rec->name ?? '') . ' - ' . $index;
    }


    /**
     * Показване на тъмбнейла на е-артикула
     *
     * @param stdClass $rec                 - запис на е-артикула
     * @param int      $width               - широчина на тхъмба
     * @param int      $height              - височина на тхъмба
     * @param boolean  $showInternalPreview - дали да се показва вътрешната картинка на артикула
     *
     * @return thumb_Img|NULL
     */
    public static function getProductThumb($rec, $width = 240, $height = 240, $showInternalPreview = false)
    {
        $imageArr = array();
        foreach (array('', '2', '3', '4', '5') as $i) {
            $fh = $rec->{"image{$i}"};
            if (!empty($fh)) {
                $path = fileman::fetchByFh($fh, 'path');
                if (file_exists($path)) {
                    $imageArr[] = $fh;
                }
            }
        }

        // Ако е-артикула няма изображения да се показва превюто на някой от посочените му артикули (ако е посочено да се търси така)
        if($showInternalPreview){
            if(!countR($imageArr)){
                $eQuery = eshop_ProductDetails::getQuery();
                $eQuery->where("#eshopProductId = {$rec->id} AND #state = 'active'");
                $eQuery->show('productId,eshopProductId');
                while($eRec = $eQuery->fetch()){
                    $preview = cat_Products::getParams($eRec->productId, 'preview');
                    if(!empty($preview)){
                        $path = fileman::fetchByFh($preview, 'path');
                        if (file_exists($path)) {
                            $imageArr[] = $preview;
                        }
                    }
                }
            }
        }

        if (countR($imageArr)) {
            $howToSelectMainImage = ($rec->howToSelectMainImage == 'auto') ? eshop_Setup::get('PRODUCT_IMG_LOGIC') : $rec->howToSelectMainImage;
            if($howToSelectMainImage == 'rotation'){
                $tact = abs(crc32($rec->id . round(time() / (24 * 60 * 60 + 537)))) % countR($imageArr);
            } else {
                $tact = key($imageArr);
            }

            $image = $imageArr[$tact];
            $thumb = new thumb_Img($image, $width, $height, 'fileman', static::getProductImageAlt($rec, $tact + 1));
        } else {
            $lang = cms_Content::getLang() == 'bg' ? 'bg' : 'en';
            core_Lg::push($lang);
            $alt = tr('Продуктът няма изображение||This product has no image');
            core_Lg::pop();
            $thumb = new thumb_Img(getFullPath('eshop/img/noimage' . $lang . '.png'), $width, $height, 'path', $alt);
        }
        
        return $thumb;
    }
    
    
    /**
     * Е-артикулите от заявката, без скритите заради липса на цени
     *
     * @param core_Query $pQuery    - заявка по е-артикулите
     * @param int        $groupId   - показваната група
     * @param array      $groupRecs - групите, в които се показват (ид => запис); празно - основната група на е-артикула
     *
     * @return array
     */
    private static function fetchGroupListRecs($pQuery, $groupId, $groupRecs = array())
    {
        $pQuery->XPR('cOrder', 'double', "IF(#groupId = {$groupId}, #saoOrder, 999999999)");
        $pQuery->EXT('showProductsWithoutPrices', 'eshop_Groups', "externalName=showProductsWithoutPrices,externalKey=groupId");
        $pQuery->orderBy('cOrder,code');

        $recs = array();
        $haveDebug = haveRole('debug');
        $settings = cms_Domains::getSettings();
        while($pRec1 = $pQuery->fetch()){
            $showValues = array($pRec1->showProductsWithoutPrices);
            if(countR($groupRecs)){

                // Важи настройката на групата, в която е показан; от няколко подгрупи стига една да го показва
                $inGroups = array($pRec1->groupId => $pRec1->groupId) + keylist::toArray($pRec1->sharedInGroups ?? '');
                $showValues = arr::extractValuesFromArray(array_intersect_key($groupRecs, $inGroups), 'showProductsWithoutPrices');
            }

            $pRec1->showProductsWithoutPrices = 'no';
            foreach ($showValues as $showValue){
                if((($showValue == 'auto') ? ($settings->showProductsWithoutPrices ?? 'yes') : $showValue) != 'no'){
                    $pRec1->showProductsWithoutPrices = 'yes';
                    break;
                }
            }
            if(self::isHiddenWithoutPrices($pRec1) && !$haveDebug) continue;
            $recs[$pRec1->id] = $pRec1;
        }

        return $recs;
    }


    /**
     * Дали е-артикулът е само за купуване, без цени и групата му крие такива
     *
     * @param stdClass $rec
     *
     * @return bool
     */
    public static function isHiddenWithoutPrices($rec)
    {
        return ($rec->showProductsWithoutPrices ?? null) == 'no' && ($rec->detailActions ?? null) == 'onlySell' && ($rec->haveProductsWithPrice ?? null) == 'no' && empty($rec->coDriver);
    }


    /**
     * Подготвя данните за артикулите от една група
     */
    public static function prepareGroupList($data)
    {
        $data->lastOrderedData = $data->recs = $data->rows = array();
        $pQuery = self::getQuery();
        $displayedGroupRec = null;
        if($data->groupId == eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID){
            $pQuery->where("#state = 'active'");

            // Добавяне само на Любимите артикули
            $cu = core_Users::getCurrent();
            $allFavourites = eshop_Favourites::getProducts($cu);
            if(countR($allFavourites)){
                $pQuery->in('id', $allFavourites);
            } else {
                $pQuery->where("1=2");
            }

            $perPage = eshop_Setup::get('PRODUCTS_PER_PAGE');
        } elseif($data->groupId == eshop_Carts::LAST_SALES_SYSTEM_ID){
            $cu = core_Users::getCurrent();
            $data->lastOrderedData = eshop_Carts::getLastOrderedProducts($cu);
            $lastOrderedProducts = arr::extractValuesFromArray($data->lastOrderedData, 'eshopProductId');
            if(countR($lastOrderedProducts)){
                $pQuery->in('id', $lastOrderedProducts);
            } else {
                $pQuery->where("1=2");
            }
            $perPage = null;
        } elseif($data->groupId == eshop_Groups::SEARCH_SYSTEM_ID){

            // Намерените е-артикули от групите на менюто - най-широкото от търсенията в eshop_Groups::getSearchResults()
            $gQuery = eshop_Groups::getQuery();
            $gQuery->where(array("#state = 'active' AND (#menuId = '[#1#]' OR LOCATE('|[#1#]|', #sharedMenus))", $data->menuId));
            $gQuery->show('id');
            $groupIds = arr::extractValuesFromArray($gQuery->fetchAll(), 'id');

            $pQuery->where("#state = 'active' AND #saleState != 'closed'");
            // Без търсене са всички - каталогът без навигация или с хоризонтални филтри
            if (countR($groupIds) && (strlen($data->q ?? '') || !eshop_Groups::mustShowSideNavigation() || eshop_Groups::getFilterPosition() == 'top')) {
                $pQuery->in('groupId', $groupIds);
                $pQuery->orLikeKeylist('sharedInGroups', keylist::fromArray($groupIds));
                if (strlen($data->q ?? '')) {
                    if (empty($data->onlyParamFilter)) $unsearched = clone $pQuery;
                    plg_Search::applySearch($data->q, $pQuery, null, 3);
                }
            } else {
                $pQuery->where("1=2");
            }
            $perPage = eshop_Setup::get('PRODUCTS_PER_PAGE');
        } else {
            $displayedGroupRec = eshop_Groups::fetch($data->groupId);
            $groupRecs = array($data->groupId => $displayedGroupRec);

            // Избраната група показва и е-артикулите от всички нива подгрупи
            if(!empty($data->withSubgroups)){
                $groupRecs += eshop_Groups::getSubgroups($data->groupId, $data->menuId);
            }
            $groupIds = array_keys($groupRecs);
            $pQuery->where("#state = 'active' AND #saleState != 'closed'");
            $pQuery->in('groupId', $groupIds);
            $pQuery->orLikeKeylist('sharedInGroups', keylist::fromArray($groupIds));
            $perPage = eshop_Groups::fetchField($data->groupId, 'perPage');
            $perPage = !empty($perPage) ? $perPage : eshop_Setup::get('PRODUCTS_PER_PAGE');
        }
        $data->recs = self::fetchGroupListRecs($pQuery, $data->groupId, is_object($displayedGroupRec) ? $groupRecs : array());
        if (!$data->recs && isset($unsearched)) {
            $term = cms_Content::reduceSearch($data->q, cms_Content::fetchField($data->menuId, 'domainId'));
            if ($term) {
                plg_Search::applySearch($term, $unsearched, null, 3);
                $data->recs = self::fetchGroupListRecs($unsearched, $data->groupId);
                if ($data->recs) $data->correctedQuery = $term;
            }
        }

        // Намерените се подреждат по рейтинг, както в бързото търсене
        if($data->groupId == eshop_Groups::SEARCH_SYSTEM_ID && countR($data->recs) && empty($data->onlyParamFilter)){
            $rQuery = sales_ProductRatings::getQuery();
            $rQuery->where(array("#classId = '[#1#]'", self::getClassId()));
            $rQuery->in('objectId', array_keys($data->recs));
            $rQuery->show('objectId,value');
            $ratings = array();
            while($rRec = $rQuery->fetch()){
                $ratings[$rRec->objectId] = $rRec->value;
            }
            $positions = array_flip(array_keys($data->recs));
            uksort($data->recs, function($a, $b) use ($ratings, $positions) {
                $res = ($ratings[$b] ?? 0) <=> ($ratings[$a] ?? 0);

                return $res ?: ($positions[$a] <=> $positions[$b]);
            });
        }

        if (!empty($data->withParamFilter)) {
            eshop_ParamFilter::prepare($data);
            if (!empty($data->onlyParamFilter)) return;
        }

        if (!empty($data->showAllProducts)) $perPage = max(1, countR($data->recs));
        $data->Pager = cls::get('core_Pager', array('itemsPerPage' => $perPage));
        $data->Pager->itemsCount = countR($data->recs);

        // При пренасочване от Bg/Products менюто не е в URL-то и страниците отиват в друго меню
        if (!empty($data->menuId)) {
            $data->Pager->addToUrl = array('cMenuId' => $data->menuId);
        }

        // Цените на опциите са към точен момент и заобикалят price_Cache - правилата се зареждат накуп
        if(countR($data->recs)){
            $optQuery = eshop_ProductDetails::getQuery();
            $optQuery->in('eshopProductId', array_keys($data->recs));
            $optQuery->where("#state = 'active'");
            $optQuery->show('productId');
            eshop_ProductDetails::preloadPublicPrices(arr::extractValuesFromArray($optQuery->fetchAll(), 'productId'));
        }

        $haveDebug = haveRole('debug');
        $settings = cms_Domains::getSettings();
        list($thumbWidth, $thumbHeight) = cms_ProtoTheme::getCurrent()->productThumbSize;
        foreach ($data->recs as $pRec) {
            if (!$data->Pager->isOnPage()) continue;

            $pRow = self::recToVerbal($pRec, 'name,info,image,code,coMoq');
            if($haveDebug && self::isHiddenWithoutPrices($pRec)){
                $pRow->CLASS = 'eshopHiddenRow';
            }

            // Показване на тъмбнейл на артикула
            $pRow->_id = $pRec->id;
            $thumb = static::getProductThumb($pRec, $thumbWidth, $thumbHeight);
            $pRow->image = $thumb->createImg(array('class' => 'eshop-product-image'));

            // Кои от детайлите отговарят на разрешените опаковки (ако има)
            $allowedPacks = eshop_Products::getSettingField($pRec->id, null, 'showPacks');
            $dQuery = eshop_ProductDetails::getQuery();
            $dQuery->where("#eshopProductId = {$pRec->id} AND #state != 'closed'");
            if(countR($allowedPacks)){
                $dQuery->likeKeylist('packagings', $allowedPacks);
            }

            $countWithAllowedPacks = $dQuery->count();
            $saleState = $pRec->saleState;

            // Ако е множествен избор но само 1 или 0 детайла ще се покажат
            if($saleState == 'multi'){
                if($countWithAllowedPacks == 1){
                    $saleState = 'single';
                } elseif($countWithAllowedPacks == 0){
                    $saleState = 'empty';
                }
            }

            // Ако е едина опцията, подсигуряване, че ще се покаже
            if($saleState == 'single'){
                if($countWithAllowedPacks == 0){
                    $saleState = 'empty';
                }
            }

            if ($saleState == 'single') {

                // Детайлите на артикула
                $dQuery = eshop_ProductDetails::getQuery();
                $dQuery->where("#eshopProductId = {$pRec->id} AND #state != 'closed'");
                if(countR($allowedPacks)){
                    $dQuery->likeKeylist('packagings', $allowedPacks);
                }

                $dRec = $dQuery->fetch();

                $minData = eshop_ProductDetails::getMinPackagingAndQuantity($dRec);
                $minPackagingId = $minData['packagingId'];
                $minQuantityInPack = $minData['quantity'];

                // Ако мярката е брой и е показано да се показва
                if (isset($minPackagingId)) {
                    if (eshop_ProductDetails::getPublicDisplayPrice($dRec->productId, $minPackagingId, $minQuantityInPack)) {
                        $pRecClone = clone $dRec;
                        $pRecClone->packagingId = $minPackagingId;
                        $pRecClone->quantityInPack = $minQuantityInPack;
                        $pRecClone->_listView = true;
                        $dRow = eshop_ProductDetails::getExternalRow($pRecClone);

                        $pRow->saleInfo = $dRow->saleInfo;
                        $pRow->btn = $dRow->btn ?? '';

                        // ДДС и мярката са само до цена - спряната опция показва етикет вместо нея
                        if (isset($dRow->orderPrice)) {
                            $pRow->singleCurrencyId = $settings->currencyId ?? null;
                            $pRow->chargeVat = (($settings->chargeVat ?? 'no') == 'yes') ? tr('с ДДС') : tr('без ДДС');
                            $pRow->catalogPrice = "<b>" . $dRow->catalogPrice . "</b>";
                            $pRow->packagingId = $dRow->packagingId;
                        } elseif (!empty($dRow->catalogPrice)) {
                            $pRow->btn = $dRow->catalogPrice . $pRow->btn;
                        }
                    }
                }
            } elseif ($saleState == 'multi') {
                $pRow->btn = ht::createBtn(($settings->addToCartBtn ?? tr('Купи')) . '...', self::getUrl($pRec->id), false, false, 'title=Избор на артикул,class=productBtn addToCard,ef_icon=img/16/cart_go.png');
            } elseif ($saleState == 'closed' && empty($pRec->coDriver)) {
                $pRow->saleInfo = "<span class='option-not-in-stock'>" . mb_strtoupper(tr(('Спрян||Not available'))) . '</span>';
            } elseif($saleState == 'stopped'){

                // Ако са други и има само един спрян да излиза инфо
                $dQuery = eshop_ProductDetails::getQuery();
                $dQuery->where("#eshopProductId = {$pRec->id} AND #state != 'closed'");
                $dRow = eshop_ProductDetails::getExternalRow($dQuery->fetch());
                $pRow->btn = $dRow->catalogPrice;
            }

            $commonParams = self::getCommonParams($pRec->id, true);
            $pRow->commonParams = (countR($commonParams)) ? self::renderParams(self::getCommonParams($pRec->id)) : null;
            $data->rows[$pRec->id] = $pRow;
        }

        if(countR($data->lastOrderedData) && countR($data->rows)){
            $newRes = array();
            arr::sortObjects($data->lastOrderedData, 'date', 'DESC');
            foreach($data->lastOrderedData as $obj){
                if(!array_key_exists($obj->date, $newRes)){
                    $newRes[$obj->date] = array();
                }

                $newRes[$obj->date] += array_filter($data->rows, function($a) use ($obj) {return $a->_id == $obj->eshopProductId;});
            }

            $data->rows = $newRes;
        }


        // URL за добавяне на продукт
        if (self::haveRightFor('add')) {
            $data->addUrl = array('eshop_Products', 'add', 'groupId' => $data->groupId, 'ret_url' => true);
        }
    }

    /**
     * Рендира всички артикули
     */
    public static function renderAllProducts_($data)
    {
        $layout = new ET();

        if (is_array($data->groups ?? null)) {
            foreach ($data->groups as $gData) {
                if (!countR($gData->recs)) {
                    continue;
                }

                if($gData->groupId == eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID){
                    $settings = cms_Domains::getSettings();
                    $groupName = str::mbUcfirst($settings->favouriteProductBtnCaption ?? tr('Любими'));
                } elseif($gData->groupId == eshop_Carts::LAST_SALES_SYSTEM_ID){
                    $settings = cms_Domains::getSettings();
                    $groupName = str::mbUcfirst($settings->lastOrderedProductBtnCaption ?? tr('Последно поръчани'));
                } else {
                    $groupName = eshop_Groups::getVerbal($gData->groupRec, 'name');
                }

                $layout->append("<h2 class='eshop-catalog-group'>" . $groupName . '</h2>');

                if (empty($gData->showAllProducts) && !empty($gData->groupRec->image)) {
                    $image = fancybox_Fancybox::getImage($gData->groupRec->image, array(1200,800), array(1600, 1000), $groupName);
                    $layout->append(new core_ET("<div class='eshop-group-image'>[#IMAGE#]</div>"));
                    $layout->replace($image, 'IMAGE');
                }
                $layout->append(self::renderGroupList($gData));
            }
        }
        
        return $layout;
    }


    /**
     * Рендира показването на артикула във външната част
     */
    private function renderGroupListRow($data, $rec, $row)
    {
        $pTpl = getTplFromFile(cms_ProtoTheme::getCurrent()->getTemplate(Mode::is('screenMode', 'narrow') ? 'eshop/tpl/ProductListGroupNarrow.shtml' : 'eshop/tpl/ProductListGroup.shtml'));
        if ($this->haveRightFor('single', $rec)) {
            $row->singleLink = ht::createLink('', array('eshop_Products', 'single', $rec->id, 'ret_url' => true), false, 'ef_icon=img/16/globe.png,title=Разглеждане на Е-артикула');
        }

        if ($this->haveRightFor('edit', $rec)) {
            $row->editLink = ht::createLink('', array('eshop_Products', 'edit', $rec->id, 'ret_url' => true), false, 'ef_icon=img/16/edit.png,title=Редактиране на Е-артикула,class=eshop-edit-link');
        }

        if ($data->groupId != $rec->groupId) {
            $rec->altGroupId = $data->groupId;
        }
        $url = self::getUrl($rec);

        $row->name = ht::createLink($row->name, $url, false, array('title' => $rec->seoTitle ? $rec->seoTitle : null));
        if(($url['groupId'] ?? null) < 0){
            unset($url['groupId']);
        }

        // Само шаблоните с втора снимка използват първите две налични илюстрации.
        if ($pTpl->isPlaceholderExists('hoverImage')) {
            $images = array();
            foreach (array('image', 'image2', 'image3', 'image4', 'image5') as $field) {
                $fh = $rec->{$field} ?? null;
                if (!empty($fh) && !isset($images[$fh]) && is_file(fileman::fetchByFh($fh, 'path') ?? '')) {
                    $images[$fh] = $fh;
                    if (count($images) == 2) break;
                }
            }
            if (count($images) == 2) {
                $theme = cms_ProtoTheme::getCurrent();
                list($width, $height) = $theme->productThumbSize ?? array(240, 240);
                $imageIndex = 1;
                foreach (array_combine(array('image', 'hoverImage'), array_values($images)) as $field => $fh) {
                    $thumb = new thumb_Img($fh, $width, $height);
                    $row->{$field} = $thumb->createImg(array('class' => 'eshop-product-image', 'alt' => static::getProductImageAlt($rec, $imageIndex++), 'loading' => 'lazy'));
                }
            }
        }

        $row->image = ht::createLink($row->image, $url, false, array('class' => 'eshopLink', 'title' => $rec->seoTitle ? $rec->seoTitle : null)); 

        $pTpl->placeObject($row);
        $pTpl->removeBlocksAndPlaces();

        return $pTpl;
    }


    /**
     * Рендира списъка с групите
     *
     * @param stdClass $data
     *
     * @return core_ET $layout
     */
    public function renderGroupList_($data)
    {
        $layout = new ET("<div class='eshop-product-list-holder'>[#BLOCK#]</div>");

        if (is_array($data->rows ?? null)) {
            if(countR($data->lastOrderedData)){
                $layout = new ET("[#BLOCK#]");

                foreach ($data->rows as $date => $products) {
                    $date = dt::mysql2verbal($date, 'd.m.Y');
                    $block = new core_ET("<h2 class='lastOrderProductsDate' style='margin-bottom: 10px'>[#DATE#]</h2><div class='eshop-product-list-holder'>[#PRODUCTS#]</div>");
                    $block->replace($date, 'DATE');

                    foreach ($products as $id => $row){
                        $row1 = clone $row;
                        $rec = $data->recs[$id];
                        $pTpl = static::renderGroupListRow($data, $rec, $row1);
                        $block->append($pTpl, 'PRODUCTS');
                    }
                    $block->removeBlocksAndPlaces();
                    $layout->append($block, 'BLOCK');
                }
            } else {
                foreach ($data->rows as $id => $row) {
                    $row1 = clone $row;
                    $rec = $data->recs[$id];
                    $pTpl = static::renderGroupListRow($data, $rec, $row1);
                    $layout->append($pTpl, 'BLOCK');
                }
            }
        }
        
        if (isset($data->Pager)) {
            $layout->append($data->Pager->getHtml());
        }

        if (!empty($data->addUrl) && $data->groupId > 0) {
            $layout->append(ht::createBtn('Нов продукт', $data->addUrl, null, null, array('class' => 'eshop-new-product', 'style' => 'margin-top:15px;', 'ef_icon' => 'img/16/star_2.png')));
        }
        
        $toggleLink = ht::createLink('', null, null, array('ef_icon' => 'img/menu.png', 'class' => 'toggleLink'));
        $layout->replace($toggleLink, 'TOGGLE_BTN');
        
        return $layout;
    }
    
    
    /**
     * Показва единичен изглед за продукт във външната част
     */
    public function act_Show()
    {
        // Поставя временно външният език, за език на интерфейса
        $lang = cms_Domains::getPublicDomain('lang');
        core_Lg::push($lang);

        $data = new stdClass();
        $data->productId = Request::get('id', 'int');

        if (empty($data->productId)) {
            $domainId = cms_Domains::getPublicDomain('id');
            $opt = cms_Content::getMenuOpt('eshop_Groups', $domainId);
            if (countR($opt)) {
                return new Redirect(array('cms_Content', 'Show', key($opt)));
            }
            
            return new Redirect(array('cms_Content', 'Show'));
        }
        
        expect($data->rec = self::fetch($data->productId), $data->productId);
        if ($data->rec->state == 'closed') {
            $groupRec = eshop_Groups::fetch($data->rec->groupId);
            
            return new Redirect(eshop_Groups::getUrl($groupRec), '|Артикулът, който търсите вече не се предлага|*!', 'warning');
        }
        
        $data->groups = new stdClass();
        $data->groups->groupId = $data->rec->groupId;
        if ($groupId = Request::get('groupId', 'int')) {
            if (strpos($data->rec->sharedInGroups ?? '', "|{$groupId}|") !== false) {
                $data->groups->groupId = $groupId;
            }
        }
        expect($data->groups->groupId, $data->groups, $data);
        $data->groups->rec = eshop_Groups::fetch($data->groups->groupId);

        $settings = cms_Domains::getSettings();
        $groupShowWithoutPrices = $data->groups->rec->showProductsWithoutPrices ?? null;
        $showProductsWithoutPrices = ($groupShowWithoutPrices == 'auto') ? ($settings->showProductsWithoutPrices ?? null) : $groupShowWithoutPrices;
        $data->hideProductIfItIsWithoutPrices = ($showProductsWithoutPrices == 'no' && $data->rec->detailActions == 'onlySell' && $data->rec->haveProductsWithPrice == 'no' && empty($data->rec->coDriver));
        if(!haveRole('debug') && $data->hideProductIfItIsWithoutPrices){
            $groupRec = eshop_Groups::fetch($data->rec->groupId);

            return new Redirect(eshop_Groups::getUrl($groupRec), '|Артикулът, който търсите вече не се предлага|*!', 'warning');
        }

        $data->groups->menuId = cms_Content::getMainMenuId($data->groups->rec->menuId, $data->groups->rec->sharedMenus);
        cms_Content::setCurrent($data->groups->menuId);
        $this->prepareProduct($data);
        
        // Подготвяме SEO данните
        $rec = clone($data->rec);
        cms_Content::prepareSeo($rec, array('seoDescription' => $rec->info, 'seoTitle' => $rec->name, 'seoThumb' => $rec->image));

        eshop_Groups::prepareNavigation($data->groups);
        
        $tpl = eshop_Groups::getLayout();
        eshop_Groups::renderSideNavigation($tpl, $data->groups, eshop_ParamFilter::renderHint('Изберете група или потърсете в търсачката, за да се покажат филтрите'));
        
        // Поставяме SEO данните
        cms_Content::renderSeo($tpl, $rec);
        $tpl->append($this->renderProduct($data), 'PAGE_CONTENT');
        
        // Добавя канонично URL
        $url = toUrl(self::getUrl($data->rec, true), 'absolute');
        cms_Content::addCanonicalUrl($url, $tpl, true);
        
        // Страницата да се кешира в браузъра
        $conf = core_Packs::getConfig('eshop');
        Mode::set('BrowserCacheExpires', $conf->ESHOP_BROWSER_CACHE_EXPIRES);
        
        if (core_Packs::fetch("#name = 'vislog'")) {
            vislog_History::add('Продукт «' . $data->rec->name .'»');
        }
        
        // Премахва зададения временно текущ език
        core_Lg::pop();
        
        return $tpl;
    }
    
    
    /**
     * Подготовка на данните за рендиране на единичния изглед на продукт
     */
    public function prepareProduct($data)
    {
        $data->rec->info = trim($data->rec->info ?? '');
        $data->rec->longInfo = trim($data->rec->longInfo ?? '');
        
        $fields = $this->selectFields();
        $fields['-external'] = true;
        
        $data->row = $this->recToVerbal($data->rec, $fields);
        $settings = cms_Domains::getSettings($data->rec->domainId);

        $data->row->imageArray = array();
        foreach (array('image', 'image2', 'image3', 'image4', 'image5') as $i => $imgFld) {
            if (!empty($data->rec->{$imgFld})) {
                $path = fileman::fetchByFh($data->rec->{$imgFld}, 'path');
                if (file_exists($path)) {
                    $data->row->imageArray[] = fancybox_Fancybox::getImage(
                        $data->rec->{$imgFld},
                        array(400, 300),
                        array(1600, 1200),
                        $data->row->name . " {$i}",
                        array('class' => 'product-image', 'alt' => static::getProductImageAlt($data->rec, count($data->row->imageArray) + 1))
                    );

                } else {
                    unset($data->row->{$imgFld});
                }
            }
        }

        if (!countR($data->row->imageArray)) {
            $data->row->image = new thumb_Img(getFullPath('eshop/img/noimage' . (cms_Content::getLang() == 'bg' ? 'bg' : 'en') . '.png'), 180, 180, 'path');
            $data->row->image = $data->row->image->createImg(array('width' => 160, 'height' => 160, 'class' => 'product-image'));
        }

        // Подменят се имиджите така, че първия намерен да е по-напред
        foreach (array('image', 'image2', 'image3', 'image4', 'image5') as $i => $imgFld1) {
            $data->row->{$imgFld1} = $data->row->imageArray[$i] ?? null;
        }

        if (self::haveRightFor('single', $data->rec)) {
            $data->row->singleLink = ht::createLink('', array('eshop_Products', 'single', $data->rec->id, 'ret_url' => true), false, "ef_icon={$this->singleIcon},title=Разглеждане на Е-артикула");
        }
        
        if (self::haveRightFor('edit', $data->rec)) {
            $data->row->editLink = ht::createLink('', array('eshop_Products', 'edit', $data->rec->id, 'ret_url' => true), false, 'ef_icon=img/16/edit.png,title=Редактиране на Е-артикула,class=eshop-edit-link');
        }
        
        Mode::set('SOC_TITLE', $data->row->name);
        Mode::set('SOC_SUMMARY', $data->row->info ?? null);
        
        $data->detailData = (object) array('rec' => $data->rec, 'hideProductIfItIsWithoutPrices' => $data->hideProductIfItIsWithoutPrices);
        eshop_ProductDetails::prepareExternal($data->detailData);
        
        // Линк към менюто
        $groupRec = eshop_Groups::fetch($data->rec->groupId);
        $menu = cms_Content::getVerbal($groupRec->menuId, 'menu');
        $menuLink = ht::createLink($menu, cms_Content::getContentUrl($groupRec->menuId));
        
        // Линк към групата
        $group = eshop_Groups::getVerbal($groupRec, 'name');
        $groupLink = ht::createLink($group, eshop_Groups::getUrl($groupRec));
        $pgId = $groupRec->saoParentId;
        $used = array();
        
        while ($pgId) {
            if (!empty($used[$pgId])) {
                break;
            }
            $pGroupRec = eshop_Groups::fetch($pgId);
            $groupLink = ht::createLink(eshop_Groups::getVerbal($pGroupRec, 'name'), eshop_Groups::getUrl($pGroupRec)) . ' » ' . $groupLink;
            $pgId = $pGroupRec->saoParentId;
            $used[$pgId] = true;
        }
        
        // Навигация до артикула
        $data->row->productPath = $menuLink . ' » ' . $groupLink . " » <span>" . $data->row->name . "</span>";
        $uniqueProductsArr = arr::extractValuesFromArray($data->detailData->recs, 'productId');

        if(haveRole('debug') && $data->hideProductIfItIsWithoutPrices){
            $data->row->STATE_EXTERNAL = "<span class='option-not-in-stock saleDebug' style='font-size:0.9em !important'>" . tr('Този артикул е без цени и само потребители с права го виждат') . '</span>';
        }

        if ($data->rec->saleState == 'closed') {
            $data->row->STATE_EXTERNAL = "<span class='option-not-in-stock' style='font-size:0.9em !important'>" . tr('Този артикул вече не се предлага') . '</span>';
        } elseif (countR($uniqueProductsArr) == 1) {
            if (!empty($data->detailData->rows[0]->saleInfo)) {
                $data->row->STATE_EXTERNAL = $data->detailData->rows[0]->saleInfo;
            }
        }

        // Ако е само 1 артикул се подтовят релациите му (ако има такива)
        $individualProducts = arr::extractValuesFromArray($data->detailData->recs, 'productId');
        if(countR($individualProducts) == 1){
            $onlyProductId = key($individualProducts);
            $data->relationData = cat_products_Relations::prepareExternalData($onlyProductId, $data->rec);
        }
    }
    
    
    /**
     * След извличане на ключовите думи
     */
    protected function on_AfterGetSearchKeywords($mvc, &$searchKeywords, $rec)
    {
        $rec = $mvc->fetchRec($rec);
        
        if (!isset($searchKeywords)) {
            $searchKeywords = plg_Search::getKeywords($mvc, $rec);
        }
        
        if (isset($rec->groupId)) {
            $gRec = eshop_Groups::fetch($rec->groupId);
            $handleNormalized = plg_Search::normalizeText($gRec->name . ' ' . $gRec->seoKeywords);
            
            if (strpos($searchKeywords, $handleNormalized) === false) {
                $searchKeywords .= ' ' . $handleNormalized;
                cms_VerbalIdPlg::on_AfterGetSearchKeywords($mvc, $searchKeywords, $rec);
            }
        }
        
        // Всички детайли на е-артикула
        if (isset($rec->id)) {
            $dQuery = eshop_ProductDetails::getQuery();
            $dQuery->where("#eshopProductId = {$rec->id} AND #state = 'active'");
            
            while ($dRec = $dQuery->fetch()) {
                $pName = eshop_ProductDetails::getPublicProductTitle($rec->id, $dRec->productId);
                $searchKeywords .= ' ' . plg_Search::normalizeText($pName);
                
                // Извличат се параметрите им и се добавят към ключовите думи
                $params = cat_Products::getParams($dRec->productId, null, true);
                foreach ($params as $paramId => $paramValue) {
                    $paramName = cat_Params::getTitleById($paramId);
                    $searchKeywords .= ' ' . plg_Search::normalizeText($paramName) . ' ' . plg_Search::normalizeText($paramValue);
                }
            }
        }
    }
    
    
    /**
     * Рендира продукта
     */
    public function renderProduct_($data)
    {
        if (Mode::is('screenMode', 'wide')) {
            $tpl = getTplFromFile(cms_ProtoTheme::getCurrent()->getTemplate('eshop/tpl/ProductShow.shtml'));
        } else {
            $tpl = getTplFromFile(cms_ProtoTheme::getCurrent()->getTemplate('eshop/tpl/ProductShowNarrow.shtml'));
        }

        $settings = cms_Domains::getSettings($data->rec->domainId);
        if(($settings->imageDisplayType ?? null) == 'carousel' && countR($data->row->imageArray) > 1){
            $imgTpl = getTplFromFile('eshop/tpl/ProductImagesCarousel.shtml');
        } else {
            $imgTpl = getTplFromFile('eshop/tpl/ProductImagesStandart.shtml');
        }
        $tpl->append($imgTpl, 'IMAGES_BLOCK');
        $tpl->placeObject($data->row);

        if(eshop_Favourites::haveRightFor('toggle', (object)array('eshopProductId' => $data->productId))){
            $favouritesBtn = eshop_Favourites::renderToggleBtn($data->productId);
            $tpl->replace($favouritesBtn, 'FAVOURITES_BTN');
        }

        $tpl->push('css/no-sass.css', 'CSS');
        if (is_array($data->detailData->rows ?? null) && countR($data->detailData->rows)) {
            $tpl->replace(eshop_ProductDetails::renderExternal($data->detailData), 'PRODUCT_OPT');
        }
        
        // Рендиране на свързаните артикули
        if (is_array($data->row->nearRows ?? null)) {
            foreach ($data->row->nearRows as $nearRow) {
                $block = clone $tpl->getBlock('nearLink');
                $block->placeObject($nearRow);
                $block->removeBlocksAndPlaces();
                $tpl->append($block, 'NEAR_ROWS');
            }
        }

        if(!empty($data->relationData)){
            if(($data->relationData->hide ?? false) !== true){
                $Relations = cls::get('cat_products_Relations');
                $relTpl = $Relations->renderRelations($data->relationData);
                $relTpl->removeBlocksAndPlaces();
                $tpl->append($relTpl, 'RELATION_TABS');
            }
        }

        return $tpl;
    }
    
    
    /**
     * Връща каноничното URL на продукта за външния изглед
     */
    public static function getUrl($rec, $canonical = false)
    {
        $rec = self::fetchRec($rec);
        $gRec = eshop_Groups::fetch($rec->groupId);

        if (empty($gRec->menuId)) {
            return array();
        }
        
        //$mRec = cms_Content::fetch($gRec->menuId);
        //$lg = $mRec->lang ?? null;
        
        //$lg[0] = strtoupper($lg[0]);
        
        $url = array('A', 'p', $rec->vid ? $rec->vid : $rec->id, 'PU' => (haveRole('powerUser') && !$canonical) ? 1 : null);
        
        if (!empty($rec->altGroupId)) {
            $url['groupId'] = $rec->altGroupId;
        }
        
        return $url;
    }
    
    
    /**
     * Връща кратко URL към продукт
     */
    public static function getShortUrl($url)
    {
        $vid = urldecode($url['id'] ?? '');
        $act = strtolower($url['Act'] ?? '');
        
        if ($vid && $act == 'show') {
            $id = cms_VerbalId::fetchId($vid, 'eshop_Products');
            
            if (!$id) {
                $id = self::fetchField(array("#vid = '[#1#]'", $vid), 'id');
            }
            
            if (!$id && is_numeric($vid)) {
                $id = $vid;
            }
            
            if ($id) {
                $url['Ctr'] = 'A';
                $url['Act'] = 'p';
                $url['id'] = $id;
            }
        }
        
        unset($url['PU']);
        
        return $url;
    }
    
    
    /**
     * Титлата за листовия изглед
     * Съдържа и текущия домейн
     */
    protected static function on_AfterPrepareListTitle($mvc, $res, $data)
    {
        $data->title .= cms_Domains::getCurrentDomainInTitle();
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
        
        // Добавяне на избор само на драйверите, до които потребителя има достъп
        $driverOptions = marketing_Inquiries2::getAvailableDriverOptions();
        if (!empty($form->rec->coDriver) && !array_key_exists($form->rec->coDriver, $driverOptions)) {
            $name = core_Classes::fetchField($form->rec->coDriver, 'title');
            $driverOptions[$form->rec->coDriver] = core_Classes::translateClassName($name);
        }
        
        $form->setOptions('coDriver', $driverOptions);
        
        $form->FNC('productId', 'int', 'caption=Артикул,silent,input=hidden');
        $form->FNC('packagings', 'keylist(mvc=cat_UoM,select=shortName)', 'caption=Опаковки,silent,after=image5');
        $form->input(null, 'hidden');
        $form->setSuggestions('showParams', cat_Params::getPublic());
        $form->setSuggestions('showListParams', cat_Params::getPublic());

        if ($id = ($form->rec->id ?? null)) {
            $rec = self::fetch($id);
            $gRec = eshop_Groups::fetch($rec->groupId);
            $cRec = cms_Content::fetch($gRec->menuId);
            cms_Domains::selectCurrent($cRec->domainId);
        }
        
        $groups = eshop_Groups::getByDomain();
        $form->setOptions('groupId', array('' => '') + $groups);
        if ($groupId = ($form->rec->groupId ?? null)) {
            unset($groups[$groupId]);
        }
        
        $form->setSuggestions('sharedInGroups', $groups);
        $form->setOptions('measureId', cat_UoM::getUomOptions());
        if (isset($form->rec->productId)) {
            $mvc->setDefaultsFromProductId($form);
        }
        
        // Добавяне на параметрите, като опции за подреждане
        $orderByParamOptions = array('_code' => tr('Код'), '_title' => tr('Заглавие'), '_createdOn' => tr('Създаване'));
        $activeParams = cat_Params::makeArray4Select('#typeExt', "#state = 'active'");
        if (countR($activeParams)) {
            $orderByParamOptions['g'] = (object) array('title' => tr('Параметри'), 'group' => true,);
            $orderByParamOptions += $activeParams;
        }
        $form->setOptions('orderByParam', $orderByParamOptions);

        if(isset($form->rec->coDriver)){
            $form->setField('possibleSpam', 'input');
        }
    }
    
    
    /**
     * Добавя дефолти от артикула
     *
     * @param core_Form $form
     *
     * @return void
     */
    private function setDefaultsFromProductId(core_Form &$form)
    {
        $rec = $form->rec;
        
        $productRec = cat_Products::fetch($rec->productId);
        $form->setDefault('name', $productRec->name);
        $form->setDefault('image', $productRec->photo);
        $form->setDefault('code', ($productRec->code) ? $productRec->code : "Art{$productRec->id}");
        $form->setField('packagings', 'input');
        $form->setSuggestions('packagings', cat_Products::getPacks($productRec->id));

        Mode::push('text', 'plain');
        Mode::push('imageAsFileBbcode', true);
        $description = cat_Products::getDescription($productRec->id, 'public')->getContent();
        Mode::pop('imageAsFileBbcode');
        Mode::pop('text');

        $description = html2text_Converter::toRichText($description);
        $description = cls::get('type_Richtext')->fromVerbal($description);
        $description = str_replace("\n\n", "\n", $description);
        
        $description = str_replace('- ', '* ', $description);
        $form->setDefault('longInfo', $description);
    }
    
    
    /**
     * Изпълнява се след създаване на нов запис
     */
    protected static function on_AfterCreate($mvc, $rec)
    {
        if (isset($rec->productId)) {
            $pState = cat_Products::fetch($rec->productId, 'state');
            
            if ($pState != 'template') {
                $packagings = !empty($rec->packagings) ? $rec->packagings : keylist::addKey('', cat_Products::fetchField($rec->productId, 'measureId'));
                $dRec = (object) array('productId' => $rec->productId, 'packagings' => $packagings, 'eshopProductId' => $rec->id, 'action' => 'buy');
                eshop_ProductDetails::save($dRec);
            }
        }
    }
    
    
    /**
     * След подготовката на заглавието на формата
     */
    protected static function on_AfterPrepareEditTitle($mvc, &$res, &$data)
    {
        $rec = $data->form->rec;
        if (isset($rec->id)) {
            $data->form->title = tr('Редактиране на') . ' |*' . $mvc->getFormTitleLink($rec->id);
        }
    }
    
    
    /**
     * Подготовка на филтър формата
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->listFilter->showFields = 'search,groupId,domainId';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        
        $data->listFilter->setField('groupId', 'placeholderType=all,autoFilter');
        $data->listFilter->setField('domainId', 'autoFilter,silent');
        $data->listFilter->setDefault('domainId', cms_Domains::getCurrent());
        $data->listFilter->input(null, 'silent');
        $mvc->listItemsPerPage = 100;

        // Показване на филтър по домейни
        $domains = cms_Domains::getDomainOptions(false, core_Users::getCurrent());
        if (countR($domains) == 1) {
            $data->listFilter->setField('domainId', 'input=hidden');
        } else {
            $data->listFilter->setOptions('domainId', $domains);
        }
        
        // Показване на групите от избрания домейн
        $groups = eshop_Groups::getByDomain($data->listFilter->rec->domainId);
        if (countR($groups)) {
            $data->listFilter->setOptions('groupId', $groups);
        } else {
            $data->listFilter->setReadOnly('groupId');
        }
        $data->listFilter->input();
        
        if ($filter = $data->listFilter->rec) {
            
            // Избрания домейн се записва
            if (isset($filter->domainId)) {
                cms_Domains::selectCurrent($filter->domainId);
            }
            
            if (isset($filter->groupId)) {
                $data->query->where("#groupId = {$filter->groupId}");
            } else {
                if (countR($groups)) {
                    $data->query->in('groupId', array_keys($groups));
                } else {
                    $data->query->where('1=2');
                }
            }
        }
    }
    
    
    /**
     * Имплементация на метод, необходим за plg_StructureAndOrder
     */
    public function saoCanHaveSublevel($rec, $newRec = null)
    {
        return false;
    }
    
    
    /**
     * Необходим метод за подреждането
     */
    public static function getSaoItems($rec)
    {
        $res = array();
        $groupId = Request::get('groupId', 'int');
        if (!$groupId) {
            $groupId = $rec->groupId ?? null;
        }
        if (!$groupId) {
            return $res;
        }
        
        $query = self::getQuery();
        $query->where("#groupId = {$groupId}");
        while ($rec = $query->fetch()) {
            $res[$rec->id] = $rec;
        }
        
        return $res;
    }
    
    
    /**
     * Връзка на артикул към е-артикул
     */
    public function act_LinkToEshop()
    {
        // Проверки
        $this->requireRightFor('linktoeshop');
        expect($productId = Request::get('productId', 'int'));
        expect($pRec = cat_Products::fetch($productId, 'canStore,measureId,state,innerClass'));
        $this->requireRightFor('linktoeshop', (object) array('productId' => $productId));
        
        // Подготовка на формата
        $form = cls::get('core_Form');
        $form->title = 'Листване в е-магазина|* ' . cls::get('cat_Products')->getFormTitleLink($productId);
        
        $form->FLD('domainId', 'key(mvc=cms_Domains,select=titleExt)', 'caption=Домейн,mandatory,silent,removeAndRefreshForm=eshopProductId|packagings');
        $form->setDefault('domainId', cms_Domains::getCurrent());
        
        $form->FLD('eshopProductId', 'varchar', 'caption=Добавяне към,placeholder=Нов е-артикул');
        $form->FLD('productId', 'int', 'caption=Артикул,mandatory,silent,input=hidden');
        $form->input(null, 'silent');
        
        if ($pRec->state != 'template') {
            
            // Добавяне на наличните опаковки
            $form->FLD('packagings', 'keylist(mvc=cat_UoM,select=name)', 'caption=Опаковка,mandatory');
            $packs = cat_Products::getPacks($productId);
            $form->setSuggestions('packagings', $packs);
            $form->setDefault('packagings', keylist::addKey('', key($packs)));
            $form->setDefault('action', 'buy');
        } else {
            $form->setDefault('action', 'inquiry');
        }
        
        if (isset($form->rec->domainId)) {
            // Наличните е-артикули в домейна
            $filterByDriver = ($pRec->state == 'template') ? $pRec->innerClass : null;
            
            $productOptions = eshop_Products::getInDomain($form->rec->domainId, $filterByDriver);
            $form->setOptions('eshopProductId', array('' => '') + $productOptions);
        }
        
        $form->input();
        
        // Изпращане на формата
        if ($form->isSubmitted()) {
            $formRec = $form->rec;
            
            if (empty($formRec->eshopProductId)) {
                if (eshop_Products::haveRightFor('add', (object) array('productId' => $productId))) {
                    cms_Domains::selectCurrent($formRec->domainId);
                    
                    $url = array($this, 'add', 'productId' => $productId, 'packagings' => keylist::toArray($formRec->packagings));
                    if ($pRec->state == 'template') {
                        unset($url['packagings']);
                        $url['coDriver'] = $pRec->innerClass;
                        $url['protoId'] = $pRec->id;
                        $url['coMoq'] = cat_Products::getMoq($pRec->id);
                    }
                    
                    return redirect($url);
                }
                
                return followRetUrl(null, '|Нямате права да свързвате артикула');
            }
            
            if ($pRec->state == 'template') {
                $eProductRec = $this->fetch($formRec->eshopProductId);
                if (!isset($eProductRec->coDriver)) {
                    $eProductRec->coDriver = $pRec->innerClass;
                }
                
                $eProductRec->proto = keylist::addKey($eProductRec->proto, $pRec->id);
                $eProductRec->coMoq = cat_Products::getMoq($pRec->id);
                $this->save($eProductRec, 'coDriver,proto,coMoq');
            } else {
                $fields = $exRec = null;
                if (!cls::get('eshop_ProductDetails')->isUnique($formRec, $fields, $exRec)) {
                    $form->setError('eshopProductId', 'Артикулът вече е публикуван в избрания е-артикул');
                } else {
                    eshop_ProductDetails::save($formRec);
                }
            }
            
            if (!$form->gotErrors()) {
                return redirect(array($this, 'single', $formRec->eshopProductId), false, '|Артикулът е свързан с онлайн магазина');
            }
        }
        
        // Добавяне на бутони
        $form->toolbar->addSbBtn('Напред', 'save', 'class=btn-next fright, ef_icon=img/16/arrow_right.png, title = Листване на артикула към е-магазина');
        $form->toolbar->addBtn('Отказ', getRetUrl(), 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');
        $tpl = $this->renderWrapping($form->renderHtml());
        
        $this->logInfo('Разглеждане на формата за свързване към е-артикул');
        core_Form::preventDoubleSubmission($tpl, $form);
        
        return $tpl;
    }


    /**
     * Може ли артикула да се добави към онлайн магазина
     *
     * @param $productId
     * @return false
     */
    public static function canProductBeAddedToEshop($productId)
    {
        $pRec = cat_Products::fetch($productId, 'isPublic,canSell,state');
        if ($pRec->isPublic != 'yes' || !in_array($pRec->state, array('active', 'template')) || $pRec->canSell != 'yes') {

            return false;
        }

        return true;
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'linktoeshop' && isset($rec->productId)) {
            if(!static::canProductBeAddedToEshop($rec->productId)){
                $requiredRoles = 'no_one';
            }

            if(eshop_ProductDetails::hasSaleEnded($rec->productId)){
                $requiredRoles = 'no_one';
            }
        }
        
        if ($action == 'delete' && isset($rec)) {
            if (eshop_CartDetails::fetchField("#eshopProductId = {$rec->id}")) {
                $requiredRoles = 'no_one';
            } elseif (marketing_Inquiries2::fetchField("#sourceClassId = {$mvc->getClassId()} AND #sourceId = {$rec->id}")) {
                $requiredRoles = 'no_one';
            }
        }
    }
    
    
    /**
     * След изтриване на запис
     */
    public static function on_AfterDelete($mvc, &$numDelRows, $query, $cond)
    {
        // Ако изтриваме етап, изтриваме всичките редове от този етап
        foreach ($query->getDeletedRecs() as $rec) {
            eshop_ProductDetails::delete("#eshopProductId = {$rec->id}");
        }
    }
    
    
    /**
     * Връща е-артикулите в подадения домейн
     *
     * @param int|NULL $domainId   - ид на домейн
     * @param null|int $withDriver - само тези с избран драйвер или без драйвер
     *
     * @return array $products   - наличните артикули
     */
    public static function getInDomain($domainId = null, $withDriver = null)
    {
        $products = array();
        $domainId = (isset($domainId)) ? $domainId : cms_Domains::getPublicDomain()->id;
        
        $query = self::getQuery();
        $query->where("#domainId = {$domainId}");
        if ($withDriver) {
            $query->where("#coDriver IS NULL OR #coDriver = '{$withDriver}'");
        }
        
        while ($rec = $query->fetch()) {
            $products[$rec->id] = self::getTitleById($rec->id, false);
        }
        
        return $products;
    }
    
    
    /**
     * Връща разбираемо за човека заглавие, отговарящо на записа
     */
    public static function getRecTitle($rec, $escaped = true)
    {
        return tr($rec->name);
    }
    
    
    /**
     * Връща първата намерена стойност на полето в последователността:
     *      1. Ако е заданена в самия е-артикул
     *      2. Ако е зададена в групата на е-артикула
     *      3. Ако е зададена в настройките на домейна, в който е групата
     *
     * @param int|null    $eshopProductId
     * @param int|null    $groupId
     * @param string      $field
     * @param null|string $hint
     *
     * @return array $res
     */
    public static function getSettingField($eshopProductId, $groupId, $field, &$hint = null)
    {
        // Ако има зададен е-артикул търсим първо в него
        if (isset($eshopProductId)) {
            $rec = self::fetchRec($eshopProductId);
            if (!empty($rec->{$field})) {
                $res = keylist::isKeylist($rec->{$field}) ? keylist::toArray($rec->{$field}) : arr::make($rec->{$field}, true);
                
                return $res;
            }
            
            $groupId = $rec->groupId;
        }
        
        // Търсим полето в групата
        $groupRec = eshop_Groups::fetch($groupId, "{$field},menuId");
        if (!empty($groupRec->{$field})) {
            $res = keylist::isKeylist($groupRec->{$field}) ? keylist::toArray($groupRec->{$field}) : arr::make($groupRec->{$field}, true);
            if (isset($eshopProductId)) {
                $hint = 'Стойността е зададена в групата';
            }
            
            return $res;
        }
        
        // В краен случай търсим полето в настройките на домейна
        if ($groupRec->menuId) {
            $domainId = cms_Content::fetchField($groupRec->menuId, 'domainId');
            $settings = cms_Domains::getSettings($domainId);
            $value = $settings->{$field} ?? null;
            $res = keylist::isKeylist($value) ? keylist::toArray($value) : arr::make($value, true);
            $hint = 'Стойността е зададена в настройките на домейна';
        }
        
        return $res;
    }


    /**
     * Връща общите параметри за артикулите, тези които са с еднакви стойности за
     * всички артикули от опциите
     *
     * @param int  $id
     * @param bool $list
     *
     * @return array
     */
    public static function getCommonParams($id, $list = false)
    {
        $rec = self::fetchRec($id);
        $paramField = $list ? 'showListParams' : 'showParams';

        if (!isset(static::$cacheParams[$rec->id])) {
            $res = array();
            $rowParams = array();
            $totalParams = array();

            // Има ли параметри за показване
            $displayParams = eshop_Products::getSettingField($id, null, $paramField);
            if (countR($displayParams)) {

                // Опциите към артикула
                $displayPacks = eshop_Products::getSettingField($id, null, 'showPacks');
                $dQuery = eshop_ProductDetails::getQuery();
                $dQuery->where("#eshopProductId = {$rec->id} AND #state = 'active'");
                $dQuery->show('productId,packagings');

                while ($dRec = $dQuery->fetch()) {
                    $packagings = keylist::toArray($dRec->packagings);

                    // Ако има ограничение за показваните опаковки, оставяме само тях
                    if (countR($displayPacks)) {
                        $packagings = array_intersect_key($packagings, $displayPacks);
                        if (!countR($packagings)) {
                            continue;
                        }
                    }

                    // Ако никоя от оставащите опаковки няма публична цена, игнорираме артикула
                    $hasDisplayPrice = false;
                    foreach ($packagings as $packagingId) {
                        $packRec = cat_products_Packagings::getPack($dRec->productId, $packagingId);
                        $quantityInPack = is_object($packRec) ? $packRec->quantity : 1;

                        if (eshop_ProductDetails::getPublicDisplayPrice($dRec->productId, $packagingId, $quantityInPack)) {
                            $hasDisplayPrice = true;
                            break;
                        }
                    }

                    if (!$hasDisplayPrice) {
                        continue;
                    }

                    // Какви стойности имат избраните параметри
                    $intersect = array();
                    $productParams = cat_Products::getParams($dRec->productId, null, true);
                    foreach ($displayParams as $displayParamId) {
                        $intersect[$displayParamId] = $productParams[$displayParamId] ?? null;
                        $totalParams[$displayParamId] = $displayParamId;
                    }

                    $rowParams[$dRec->productId] = $intersect;
                }

                // За всеки от избраните параметри
                foreach ($totalParams as $paramId) {
                    $isCommon = true;
                    $hasValue = false;
                    $value = null;

                    foreach ($rowParams as $params) {
                        $currentValue = $params[$paramId] ?? null;

                        if (!$hasValue) {
                            $value = $currentValue;
                            $hasValue = true;
                            continue;
                        }

                        if (trim((string) $value) != trim((string) $currentValue)) {
                            $isCommon = false;
                            break;
                        }
                    }

                    // Ако всичките записи имат еднаква стойност, значи параметъра е общ
                    if ($isCommon && $hasValue && isset($value)) {
                        $paramRow = cat_Params::recToVerbal($paramId, 'suffix');
                        if (!empty($paramRow->suffix)) {
                            $value .= " {$paramRow->suffix}";
                        }

                        $res[$paramId] = $value;
                    }
                }
            }

            static::$cacheParams[$rec->id] = $res;
        }

        return static::$cacheParams[$rec->id];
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
        if (empty($rec)) return;

        $metaData = $this->getMetaData($id);
        $rec->saleState = $metaData->saleState;
        $rec->detailActions = $metaData->detailActions;

        return $this->save($rec);
    }
    
    
    /**
     * Какво предупреждение да се показва на бутона за активиране/деактивиране
     *
     * @param stdClass $rec
     * @param string   $newState
     *
     * @return string $msg
     */
    public function getChangeStateWarning($rec, $newState)
    {
        $action = ($newState == 'active') ? 'активирате' : 'деактивирате';
        $msg = tr("Наистина ли желаете да {$action} този е-артикул");
        
        return $msg;
    }


    /**
     * Какво е продажното състояние на артикула
     *
     * @param int $id на е-артикула
     * @return string $saleState
     */
    private function getMetaData($id)
    {
        // Всички детайли към опциите
        $dQuery = eshop_ProductDetails::getQuery();
        $dQuery->where("#eshopProductId = {$id}");
        $dQuery->EXT('pState', 'cat_Products', 'externalName=state,externalKey=productId');
        $dQuery->show('state, pState,action');
        $details = $dQuery->fetchAll();

        // Колко опции има и дали сред тях има затворени
        $countNotClosed = $countClosed = $countBuyable = $countSellable = $countRequests = $countStopped = 0;
        $count = $dQuery->count();
        array_walk($details, function ($a) use (&$countClosed, &$countNotClosed, &$countBuyable, &$countSellable, &$countRequests, &$countStopped) {
            if ($a->state != 'active' || $a->pState != 'active') {
                $countClosed++;
            } else {
                $countNotClosed++;
                if(in_array($a->action, array('buy', 'both'))){
                    $countBuyable++;
                }
                if($a->action == 'stopped'){
                    $countStopped++;
                }
            }

            if($a->state == 'active'){
                if(in_array($a->action, array('buy', 'price'))){
                    $countSellable++;
                } elseif($a->action == 'inquiry'){
                    $countRequests++;
                } elseif($a->action == 'both'){
                    $countSellable++;
                    $countRequests++;
                }
            }
        });

        $res = new stdClass();
        if ($count == 0) {
            $res->saleState = 'empty';
        } elseif ($count > 0 && $count == $countClosed) {
            $res->saleState = 'closed';
        } elseif ($countNotClosed == 1 && $countStopped == 1) {
            $res->saleState = 'stopped';
        }  elseif ($countBuyable == 1 && $countNotClosed >= 1) {
            $res->saleState = 'single';
        } elseif($countNotClosed > 1 && $countBuyable > 1) {
            $res->saleState = 'multi';
        } else {
            $res->saleState = 'other';
        }

        $res->detailActions = 'mixed';
        if(!$countRequests && !$countSellable){
            $res->detailActions = 'none';
        } elseif($countRequests >= 1 && !$countSellable){
            $res->detailActions = 'onlyRequests';
        } elseif($countSellable >= 1 && !$countRequests){
            $res->detailActions = 'onlySell';
        }

        return $res;
    }
    
    
    /**
     * Рендира параметрите на е-артикула
     *
     * @param array $array
     *
     * @return core_ET
     */
    public static function renderParams($array, $isTable = true)
    {
        $tpl = new core_ET('');
        if (!is_array($array)) {
            return $tpl;
        }
        
        if ($isTable) {
            $tpl = new core_ET("<table class='paramsTable'>[#row#]</table>");
            foreach ($array as $paramId => $value) {
                $paramBlock = new core_ET('<tr><td nowrap valign="top"><b>&bull; [#caption#]:<b></td><td>[#value#]</td></tr>');
                $paramBlock->placeArray(array('caption' => str::mbUcfirst(tr(cat_Params::getTitleById($paramId))), 'value' => $value));
                $paramBlock->removeBlocksAndPlaces();
                $tpl->append($paramBlock, 'row');
            }
        } else {
            $tpl = new core_ET("<div class='richtext'><ul>[#row#]</ul></div>");
            foreach ($array as $paramId => $value) {
                $paramBlock = new core_ET('<li>[#caption#] : <b>[#value#]</b></li>');
                $paramBlock->placeArray(array('caption' => str::mbUcfirst(tr(cat_Params::getTitleById($paramId))), 'value' => $value));
                $paramBlock->removeBlocksAndPlaces();
                $tpl->append($paramBlock, 'row');
            }
        }
        
        return $tpl;
    }
    
    
    /**
     * Изчислява подобните артикули
     */
    public static function saveNearProducts()
    {
        $r = $res = $map = array();
        $gQuery = eshop_Groups::getQuery();
        
        $maxNearProducts = eshop_Setup::get('MAX_NEAR_PRODUCTS');
        $classId = static::getClassId();
        
        while ($gRec = $gQuery->fetch("state = 'active'")) {
            $pQuery = eshop_Products::getQuery();
            while ($pRec = $pQuery->fetch("state = 'active' AND #groupId = {$gRec->id}")) {
                $dQuery = eshop_ProductDetails::getQuery();
                $pArr = array();
                
                while ($dRec = $dQuery->fetch("#state = 'active' AND #eshopProductId = {$pRec->id}")) {
                    $pArr[] = $dRec->productId;
                    $map[$gRec->menuId][$dRec->productId] = $pRec->id;
                }
                
                if (countR($pArr)) {
                    $res[$gRec->menuId][$pRec->id] = $pArr;
                }
            }
        }
        
        foreach ($res as $menuId => $eshopProducts) {
            foreach ($eshopProducts as $epId => $pArr) {
                $epRec = eshop_Products::fetch($epId);
                
                foreach ($pArr as $pId) {
                    
                    // Вземаме за този продукт близките му
                    $relData = sales_ProductRelations::fetchField("#productId = {$pId}", 'data');
                    if (is_array($relData)) {
                        foreach ($relData as $relPid => $weight) {
                            $relEshopId = $map[$menuId][$relPid] ?? null;
                            if (isset($relEshopId) && $relEshopId != $epId) {
                                $r[$epId][$relEshopId] = $weight;
                            }
                        }
                    }
                }
                
                // Ключът се създава по-горе само ако е намерен поне един близък е-артикул
                if (is_array($r[$epId] ?? null)) {
                    arsort($r[$epId]);
                    
                    // Оставят се първите $maxNearProducts е-артикула
                    $r[$epId] = array_slice($r[$epId], 0, $maxNearProducts, true);
                    $count = countR($r[$epId]);
                    $alreadyIn = array_keys($r[$epId]);
                    $alreadyIn[] = $epId;
                    
                    // Ако продукта има под $maxNearProducts близки продукта, допълваме с артикули, които са от същите групи,
                    // не са от съществуващите артикули и са подредени по рейтинг на е-шоп артикулите
                    if ($count < $maxNearProducts) {
                        $dQuery = eshop_ProductDetails::getQuery();
                        $dQuery->EXT('groupId', 'eshop_Products', 'externalName=groupId,externalKey=eshopProductId');
                        $dQuery->EXT('pState', 'eshop_Products', 'externalName=state,externalKey=eshopProductId');
                        $dQuery->EXT('rating', 'sales_ProductRatings', array('externalName' => 'value', 'onCond' => "#sales_ProductRatings.classId = {$classId} AND #sales_ProductRatings.objectId = #eshopProductId AND #sales_ProductRatings.objectClassId = {$classId}", 'join' => 'right'));
                        $dQuery->where("#pState = 'active' AND #groupId = {$epRec->groupId}");
                        $dQuery->orderBy('rating', 'DESC');
                        $dQuery->limit($maxNearProducts - $count);
                        $dQuery->show('eshopProductId,rating,pState');
                        $dQuery->notIn('eshopProductId', $alreadyIn);
                       
                        while ($dRec = $dQuery->fetch()) {
                            $weight = (!empty($dRec->rating)) ? $dRec->rating : 0;
                            $r[$epId][$dRec->eshopProductId] = $weight;
                        }
                    }
                }
            }
        }
        
        foreach ($r as $epId => $near) {
            $rec = self::fetch($epId);
            
            if ($rec && ($rec->nearProducts != $near)) {
                $rec->nearProducts = $near;
                self::save($rec, 'nearProducts');
            }
        }
        
        return countR($r);
    }
    
    
    /**
     * Кои артикули са използвани в Е-маг
     *
     * @return array $eProductArr
     */
    public static function getProductsInEshop()
    {
        $query = eshop_ProductDetails::getQuery();
        $query->show('productId');
        $eProductArr = arr::extractValuesFromArray($query->fetchAll(), 'productId');
        
        return $eProductArr;
    }
    
    
    /**
     * Подготовка на рейтингите за продажба на артикулите
     *
     * @see sales_RatingsSourceIntf
     *
     * @return array $res - масив с обекти за върнатите данни
     *               o objectClassId - ид на клас на обект
     *               o objectId      - ид на обект
     *               o classId       - текущия клас
     *               o key           - ключ
     *               o value         - стойност
     */
    public function getSaleRatingsData()
    {
        $res = array();
        $productClassId = self::getClassId();
        $classId = $this->getClassId();
        
        // От коя дата ще се филтрират записите
        $valiorFromTime = eshop_Setup::get('RATINGS_OLDER_THEN');
        $valiorFrom = dt::verbal2mysql(dt::addSecs(-1 * $valiorFromTime), false);
        
        // Има ли е-артикули с избран драйвер за запитване?
        $eProductQuery = eshop_Products::getQuery();
        $eProductQuery->where("#state = 'active' AND #coDriver IS NOT NULL");
        $eProductQuery->show('id,coDriver,name,domainId');
        $eProductArr = $eProductQuery->fetchAll();
        
        // Ако има ще се начисляват рейтинги
        if (countR($eProductArr)) {
            $powerUsers = core_Users::getByRole('powerUser');
            if (countR($powerUsers)) {
                
                // Имали запитвания създадени от не powerUsers
                $mQuery = marketing_Inquiries2::getQuery();
                $mQuery->where("#state = 'active'");
                $mQuery->notIn('createdBy', $powerUsers);
                $mQuery->where("#createdOn >= '{$valiorFrom}'");
                $mQuery->show('id,createdBy,innerClass,title,sourceClassId,sourceId');
                $inquieriesArr = $mQuery->fetchAll();
                
                // Ако има, ще се начисляват рейтинги на е-артикулите
                if (countR($inquieriesArr)) {
                    foreach ($inquieriesArr as $inqRec) {
                        
                        // От е-артикулите, се намират тези, които са със същия продуктов драйвер като запитването
                        $foundEproducts = array_filter($eProductArr, function ($a) use ($inqRec) {
                            return $a->coDriver == $inqRec->innerClass;
                        });
                        foreach ($foundEproducts as $foundEproduct) {
                            $rating = ($inqRec->sourceClassId == $classId && $inqRec->sourceId == $foundEproduct->id) ? 3 : 1;
                            $rating = 100 * $rating;
                            
                            sales_ProductRatings::addRatingToObject($res, $foundEproduct->id, $classId, $productClassId, $foundEproduct->id, $foundEproduct->domainId, $rating);
                        }
                    }
                }
            }
        }
        
        // Съответствие м/у артикулите и е-артикулите
        $details = array();
        $dQuery = eshop_ProductDetails::getQuery();
        $dQuery->EXT('stateE', 'eshop_Products', 'externalName=state,externalKey=eshopProductId');
        $dQuery->EXT('domainId', 'eshop_Products', 'externalName=domainId,externalKey=eshopProductId');
        $dQuery->where("#stateE = 'active'");
        while ($dRec = $dQuery->fetch()) {
            $details[$dRec->productId][$dRec->domainId][] = $dRec->eshopProductId;
        }
        
        if (!countR($details)) {
            return $res;
        }
        
        // Подготовка на заявката за продажбите
        $deltaQuery = sales_PrimeCostByDocument::getQuery();
        $deltaQuery->where("#sellCost IS NOT NULL AND (#state = 'active' OR #state = 'closed') AND #isPublic = 'yes'");
        $deltaQuery->where("#valior >= '{$valiorFrom}'");
        $deltaQuery->show('productId,threadId,valior');
        
        $count = $deltaQuery->count();
        core_App::setTimeLimit($count * 0.4, false, 200);
        $deltaRecs = $deltaQuery->fetchAll();
        $deltaThreads = arr::extractValuesFromArray($deltaRecs, 'threadId');
        
        // Кои са нишките на онлайн продажби
        $onlineSaleThreads = array();
        if (countR($deltaThreads)) {
            $cartQuery = eshop_Carts::getQuery();
            $cartQuery->EXT('threadId', 'sales_Sales', 'externalName=threadId,externalKey=saleId');
            $cartQuery->EXT('valior', 'sales_Sales', 'externalName=valior,externalKey=saleId');
            $cartQuery->where("#saleId IS NOT NULL AND #state != 'rejected'");
            $cartQuery->in('threadId', $deltaThreads);
            $cartQuery->show('threadId, domainId');
            
            array_walk($cartQuery->fetchAll(), function ($a) use (&$onlineSaleThreads) {
                $onlineSaleThreads[$a->threadId] = $a->domainId;
            });
        }
        
        foreach ($deltaRecs as $dRec) {
             
            // Ако реда е в онлайн продажба
            if (array_key_exists($dRec->threadId, $onlineSaleThreads)) {
                
                // Кой е-артикул съответства на този артикул и домейнат
                $domainId = $onlineSaleThreads[$dRec->threadId];
                $eshopProducts = $details[$dRec->productId][$domainId] ?? array();
               
                // Ако има такъв
                if (countR($eshopProducts)) {
                    $monthsBetween = countR(dt::getMonthsBetween($dRec->valior));
                    $rating = round(12 / $monthsBetween);
                    $rating = 100 * $rating;
                    
                    foreach ($eshopProducts as $eshopProductId) {
                        
                        // Добавя се с по-голяма тежест, спрямо разстоянието от вальора до сега
                        sales_ProductRatings::addRatingToObject($res, $eshopProductId, $classId, $productClassId, $eshopProductId, $domainId, $rating);
                    }
                }
            }
           
            // Проверява се във кои други домейни се среща този артикул
            if (array_key_exists($dRec->productId, $details)) {
                
                // Ако се среща в поне един домейн
                $productInDomains = $details[$dRec->productId];
                if (is_array($productInDomains)) {
                    
                    // За всяко срещане се добавя с по-една тежест
                    foreach ($productInDomains as $pDomainId => $eshopProducts) {
                        foreach ($eshopProducts as $eshopProductId) {
                            sales_ProductRatings::addRatingToObject($res, $eshopProductId, $classId, $productClassId, $eshopProductId, $pDomainId, 1);
                        }
                    }
                }
            }
        }
        
        $res = array_values($res);
        
        return $res;
    }


    /**
     * Какво е заглавието на източника
     *
     * @param $id     - ид на запис
     * @return string - заглавие
     */
    public function getSourceTitle($id)
    {
        return $this->getHyperlink($id, true);
    }


    /**
     * Обновяване това дали е-артикула има артикули с цени
     */
    public function cron_UpdateEshopSellableProducts()
    {
        $Products = cls::get('eshop_Products');

        $pQuery = $Products->getQuery();
        $pQuery->where("#detailActions = 'onlySell'");
        $pQuery->show('id,detailActions');
        $productIds = arr::extractValuesFromArray($pQuery->fetchAll(), 'id');
        if(!countR($productIds)) {
            $this->logInfo("Няма е-артикули само с артикули за продажба");
            return;
        }

        $datetime = dt::now();
        if(!price_Lists::areListUpdated($datetime)) {
            $this->logInfo("Няма промяна в ценовите политики");
            return;
        }

        $save = $settings = array();
        $dQuery = eshop_ProductDetails::getQuery();
        $dQuery->in('eshopProductId', $productIds);
        $dQuery->EXT('domainId', 'eshop_Products', 'externalName=domainId,externalKey=eshopProductId');
        while($dRec = $dQuery->fetch()){
            if(!array_key_exists($dRec->eshopProductId, $save)){
                $save[$dRec->eshopProductId] = (object)array('id' => $dRec->eshopProductId, 'haveProductsWithPrice' => 'no');
            }
            if(!array_key_exists($dRec->domainId, $settings)){
                $settings[$dRec->domainId] = cms_Domains::getSettings($dRec->domainId);
            }
            $listId = $settings[$dRec->domainId]->listId;
            if(isset($listId)){
                $price = price_ListRules::getPrice($listId, $dRec->productId, null, $datetime);
                if (isset($price)) {
                    $save[$dRec->eshopProductId]->haveProductsWithPrice = 'yes';
                }
            }
        }

        if(countR($save)){
            $Products->saveArray($save, 'id,haveProductsWithPrice');
        }
    }


    /**
     * Връща вербалното ид на обекта
     *
     * @param stdClass $rec
     * @return string
     */
    public function getDefaultVerbalId_($rec)
    {
        return "{$rec->code} {$rec->name}";
    }
}
