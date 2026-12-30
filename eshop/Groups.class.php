<?php


/**
 * Мениджър на групи с артикули.
 *
 *
 * @category  bgerp
 * @package   eshop
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class eshop_Groups extends core_Master
{
    /**
     * Служебна група с резултатите от търсенето
     */
    const SEARCH_SYSTEM_ID = -3;


    /**
     * Заглавие
     */
    public $title = 'Онлайн магазин';
    
    
    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'cms_SourceIntf';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_Modified, plg_RowTools2, cms_plg_ContentSharable, eshop_Wrapper,plg_Clone, plg_State2, cms_VerbalIdPlg,plg_Search,plg_StructureAndOrder';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'name=Име,menuId=Меню->Основно,sharedMenus=Меню->Споделяне||Shared,productCnt=Артикули,state=Видимост,createdOn,createdBy';
    
    
    /**
     * Полета по които се прави пълнотекстово търсене от плъгина plg_Search
     */
    public $searchFields = 'name,info';
    
    
    /**
     * Наименование на единичния обект
     */
    public $singleTitle = 'Група';
    
    
    /**
     * Икона за единичен изглед
     */
    public $singleIcon = 'img/16/category-icon.png';
    
    
    /**
     * Кой има право да променя системните данни?
     */
    public $canEditsysdata = 'eshop,ceo';
    
    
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
     * Кой може да качва файлове
     */
    public $canWrite = 'eshop,ceo';
    
    
    /**
     * Кой има право да го изтрие?
     */
    public $canDelete = 'eshop,ceo';
    
    
    /**
     * Кой може да променя състоянието
     */
    public $canChangestate = 'eshop,ceo';
    
    
    /**
     * Нов темплейт за показване
     */
    public $singleLayoutFile = 'eshop/tpl/SingleLayoutGroup.shtml';


    /**
     * Полета, които при клониране да не са попълнени
     */
    public $fieldsNotToClone = 'menuId,sharedMenus,vid,saoRelative,saoPosition,saoParentId,saoOrder,saoLevel';


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('menuId', 'key(mvc=cms_Content,select=menu, allowEmpty)', 'caption=Меню->Основно,silent,removeAndRefreshForm,mandatory');
        $this->FLD('sharedMenus', 'keylist(mvc=cms_Content,select=menu, allowEmpty)', 'caption=Меню->Споделяне в,silent,removeAndRefreshForm');
        
        $this->FLD('name', 'varchar(64)', 'caption=Група->Наименование, mandatory,width=100%');
        $this->FLD('info', 'richtext(bucket=Notes,trustedHtml=yes)', 'caption=Група->Описание');
        $this->FLD('showParams', 'keylist(mvc=cat_Params,select=typeExt)', 'caption=Група->Параметри (Изглед),optionsFunc=cat_Params::getPublic');
        $this->FLD('showListParams', 'keylist(mvc=cat_Params,select=typeExt)', 'caption=Група->Параметри (Списък),optionsFunc=cat_Params::getPublic');
        $this->FLD('showPacks', 'keylist(mvc=cat_UoM,select=name)', 'caption=Група->Опаковки/Мерки');
        $this->FLD('order', 'double', 'caption=Група->Подредба,hint=Важи само за менютата, където групата е споделена');
        $this->FLD('perPage', 'int(Min=0)', 'caption=Група->Страниране,unit=артикули на страница');
        $this->FLD('showProductsWithoutPrices', 'enum(auto=Автоматично,yes=Показване,no=Скриване)', 'caption=Показване на артикулите за купуване без цени->Избор,notNull,value=auto');
        $this->FLD('icon', 'fileman_FileType(bucket=eshopImages)', "caption=Картинка->Малка,hint=задължително пейзаж с поне 600px ширина");
        $this->FLD('image', 'fileman_FileType(bucket=eshopImages)', "caption=Картинка->Голяма,hint=препоръчително пейзаж с поне 1200px широчина");
        $this->FLD('productCnt', 'int', 'input=none,single=none');
        
        $this->setDbIndex('menuId');
    }
    
    
    /**
     * Изпълнява се след подготовката на формата за единичен запис
     */
    protected function on_AfterPrepareEditForm($mvc, $res, $data)
    {
        $form = &$data->form;
        $rec = $form->rec;
        $form->setField('perPage', 'placeholder=' . eshop_Setup::get('PRODUCTS_PER_PAGE'));

        // Форсиране на домейна на групата при редакция
        if(isset($rec->id)){
            $menuId = $mvc->fetchField($rec->id, 'menuId', false);
            $domainId = cms_Content::fetchField($menuId, 'domainId');
            cms_Domains::selectCurrent($domainId);
        }

        if(($data->action ?? null) == 'clone'){
            $form->FLD('domainId', 'key(mvc=cms_Domains,select=domain)', 'silent,removeAndRefreshForm=menuId|sharedMenus|cloneProducts,input,mandatory,caption=Меню->Домейн,before=menuId');
            $domainOptions = cms_Domains::getDomainOptions();
            unset($domainOptions[cms_Domains::getCurrent()]);

            $form->input('domainId', 'silent');
            if(countR($domainOptions) == 1){
                $form->setOptions('domainId', $domainOptions);
                $form->setDefault('domainId', key($domainOptions));
            } else {
                $form->setOptions('domainId', array('' => '') + $domainOptions);
            }

            if(isset($rec->domainId)){
                $currentMenuOpt = cms_Content::getMenuOpt($mvc, $rec->domainId);

                $sharedMenuOpt = cms_Content::getMenuOpt($mvc, null, $rec->domainId);
                $form->setOptions('menuId', $currentMenuOpt);
                if (countR($currentMenuOpt) == 1) {
                    $form->setReadOnly('menuId', key($currentMenuOpt));
                }
                $form->setSuggestions('sharedMenus', $sharedMenuOpt);

                $productSuggestions = array();
                $pQuery = eshop_Products::getQuery();
                $pQuery->where("#groupId = {$rec->id}");
                while($pRec = $pQuery->fetch()){
                    $pTitle = eshop_Products::getRecTitle($pRec, false);
                    $pTitle = str_replace(',', ' ', $pTitle);
                    $productSuggestions[$pRec->id] = $pTitle;
                }
                $form->setReadOnly('menuId', key($currentMenuOpt));
                if(countR($productSuggestions)){
                    $productSuggestionsImploded = arr::fromArray($productSuggestions);
                    $form->FLD('cloneProducts', "set({$productSuggestionsImploded})", 'silent,removeAndRefreshForm=menuId|sharedMenus,input,mandatory,caption=Меню->Артикули,before=name');

                    //$productSuggestionsImploded = implode(',', array_keys($productSuggestions));
                    $form->setDefault('cloneProducts', array_keys($productSuggestions));
                }

            } else {
                $form->setField('menuId', 'input=none');
                $form->setField('sharedMenus', 'input=none');
            }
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
        if ($form->isSubmitted()) {
            $rec = $form->rec;
            $id = $rec->id ?? 0;

            // Дали в същото меню има група със същото име
            if (eshop_Groups::fetchField(array("#menuId = {$rec->menuId} && #id != '{$id}' && #name = '[#1#]' COLLATE {$mvc->db->dbCharset}_general_ci", $rec->name))) {
                $form->setError('name', 'В същото основно меню, има група със същото име');
            }
            
            // Ако има споделени менюта
            if (!empty($rec->sharedMenus)) {
               
                // Проверка дали в някои от тях има група със същото име
                $menuesWithSameGroup = array();
                $arr = keylist::toArray($rec->sharedMenus);
                foreach ($arr as $menuId) {
                    if (eshop_Groups::fetch(array("#menuId = {$menuId} && #id != '{$id}' && #name = '[#1#]' COLLATE {$mvc->db->dbCharset}_general_ci", $rec->name))) {
                        $title = cms_Content::getVerbal($menuId, 'menu') . ' (' . cms_Content::getVerbal($menuId, 'domainId') . ')';
                        $menuesWithSameGroup[$menuId] = "<b>{$title}</b>";
                    }
                }
                
                // Ако има група със същото име, сетва се грешка
                if (countR($menuesWithSameGroup)) {
                    $menuStrings = implode(', ', $menuesWithSameGroup);
                    $errorMsg = "В следните менюта, има група със същото име|*: {$menuStrings}";
                    $form->setError('name,sharedMenus', $errorMsg);
                }
            }
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на вербалните стойности за всеки запис
     */
    protected function on_AfterRecToVerbal($mvc, $row, $rec, $fields = array())
    {
        if (isset($fields['-list'])) {
            $row->name = $mvc->getHyperlink($rec, true);
            $row->name = $mvc->saoGetTitle($rec, $row->name, '&nbsp;&nbsp;');
            
            if (haveRole('powerUser') && $rec->state != 'closed') {
                core_RowToolbar::createIfNotExists($row->_rowTools);
                $row->_rowTools->addLink('Преглед', self::getUrl($rec), 'alwaysShow,ef_icon=img/16/monitor.png,title=Преглед във външната част');
            }
            
            if (($rec->_isShared ?? null) == 'yes') {
                $row->name = ht::createHint($row->name, 'Групата е споделена към менюто', 'notice', false);
                $otherDomainId = cms_Content::fetchField($rec->menuId, 'domainId');
                $otherDomainName = cms_Domains::getTitleById($otherDomainId);
                $row->menuId = ($row->menuId ?? '') . " [<span style='color:green'>{$otherDomainName}</span>]";
            }
        }
        
        $row->SingleIcon = ht::createElement('img', array('src' => sbf($mvc->getSingleIcon($rec->id), ''), 'alt' => ''));
        $productCnt = eshop_Products::count("#groupId = {$rec->id} OR #sharedInGroups LIKE '%|{$rec->id}|%'");
        $row->productCnt = $mvc->getFieldType('productCnt')->toVerbal($productCnt);
        $row->productCnt = ht::createLinkRef($row->productCnt, array('eshop_Products', 'list', 'groupId' => $rec->id));
        
        foreach (array('showPacks', 'showParams') as $fld) {
            $hint = null;
            $showPacks = eshop_Products::getSettingField(null, $rec->id, $fld, $hint);
            if (countR($showPacks)) {
                $row->{$fld} = $mvc->getFieldType($fld)->toVerbal(keylist::fromArray($showPacks));
                if (!empty($hint)) {
                    $row->{$fld} = ht::createHint($row->{$fld}, $hint, 'notice', false);
                }
            }
        }
        
        $row->perPage = !empty($rec->perPage) ? ($row->perPage ?? $mvc->getVerbal($rec, 'perPage')) : ht::createHint(eshop_Setup::get('PRODUCTS_PER_PAGE'), 'Стойност по подразбиране', 'notice', false);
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
            $domainName = cms_Domains::getTitleById(cms_Content::fetchField($data->rec->menuId, 'domainId'));
            $title = "Преглед|* [{$domainName}]";
            $data->toolbar->addBtn($title, self::getUrl($data->rec), null, 'ef_icon=img/16/monitor.png,title=Преглед във външната част');
        }

        if (eshop_Products::haveRightFor('add', (object)array('groupId' => $data->rec->id))) {
            $data->toolbar->addBtn('Нов е-артикул', array('eshop_Products', 'add', 'groupId' => $data->rec->id, 'ret_url' => true), null, 'ef_icon=img/16/star_2.png,title=Добавяне на нов е-артикул');
        }
    }
    
    
    /**
     * Показва списъка с всички групи
     */
    public function act_ShowAll()
    {
        // Търсенето е по всички външни страници; само избор във филтъра показва намерените е-артикули като група.
        // Менюто се задава първо, иначе настройките са на друг домейн
        $q = trim((string) Request::get('q', 'varchar'));
        $hasFilter = strlen((string) Request::get(eshop_ParamFilter::URL_VAR, 'varchar')) || strlen((string) Request::get(eshop_ParamFilter::GROUP_URL_VAR, 'varchar'));
        if (strlen($q) || $hasFilter) {
            $menuId = Request::get('cMenuId', 'int');
            cms_Content::setCurrent($menuId ? $menuId : cms_Content::getDefaultMenuId($this));

            // Изборът в хоризонталните филтри на каталога също показва намерените
            if (eshop_ParamFilter::isEnabled() && $hasFilter && (strlen($q) || !self::mustShowSideNavigation() || self::getFilterPosition() == 'top')) {
                Request::push(array('id' => self::SEARCH_SYSTEM_ID));

                return $this->act_Show();
            }
        }

        // Поставя временно външният език, за език на интерфейса
        $lang = cms_Domains::getPublicDomain('lang');
        core_Lg::push($lang);

        $data = new stdClass();
        $data->menuId = Request::get('cMenuId', 'int');
        
        if (empty($data->menuId)) {
            $data->menuId = cms_Content::getDefaultMenuId($this);
        }

        // Изтрито меню (стар линк) или домейн без меню на е-магазина
        expect404($data->menuId && cms_Content::fetch($data->menuId));

        $menuId = $data->menuId;

        cms_Content::setCurrent($data->menuId);

        $layout = $this->getLayout();
 
        // Филтрите са по намерените е-артикули - изборът в тях води към списъка им като група
        $searchFilterData = null;
        if (($q = Request::get('q', 'varchar')) && $menuId > 0) {
            $resultsTpl = cms_Content::renderSearchResults($menuId, $q, null, $effectiveQuery);

            if (eshop_ParamFilter::isEnabled()) {
                $searchFilterData = (object) array('groupId' => self::SEARCH_SYSTEM_ID, 'menuId' => $menuId, 'q' => $effectiveQuery, 'withParamFilter' => true, 'onlyParamFilter' => true);
                eshop_Products::prepareGroupList($searchFilterData);

                // Без навигация филтрите са лента над резултатите - след replace() мястото не приема добавяне
                if (!self::mustShowSideNavigation() || self::getFilterPosition() == 'top') {
                    $resultsTpl = new ET('[#1#][#2#]', eshop_ParamFilter::renderTop($searchFilterData), $resultsTpl);
                }
            }
 
            $layout->replace($resultsTpl, 'PAGE_CONTENT');
            
            vislog_History::add("Търсене в продуктите: {$q}");
        }

        if (self::mustShowSideNavigation()) {
            // Ако имаме поне 4-ри групи артикули
            $this->prepareNavigation($data);
            $this->prepareAllGroups($data);

            if (!strlen((string) $q) && ($singleLink = $this->getSingleNavigationLink($data))) {
                redirect($singleLink->url);
            }

            $filtersTpl = isset($searchFilterData) ? eshop_ParamFilter::renderNavigation($searchFilterData) : eshop_ParamFilter::renderHint('Изберете група или потърсете в търсачката, за да се покажат филтрите');
            self::renderSideNavigation($layout, $data, $filtersTpl);

            $seoRec = new stdClass();
            $cRec = cms_Content::fetch($data->menuId);
            $menuTitle = $cRec->title ?? '';
            $seoRec->seoTitle = $menuTitle;
            cms_Content::prepareSeo($seoRec);
            $layout->append('<h1 class="eshop-catalog-title">' . type_Varchar::escape($menuTitle) . '</h1>', 'PAGE_CONTENT');
            if (self::getFilterPosition() == 'top' && eshop_ParamFilter::isEnabled() && !isset($searchFilterData)) {
                $filterData = (object) array('groupId' => self::SEARCH_SYSTEM_ID, 'menuId' => $menuId, 'withParamFilter' => true, 'onlyParamFilter' => true);
                eshop_Products::prepareGroupList($filterData);
                $layout->append(eshop_ParamFilter::renderTop($filterData), 'PAGE_CONTENT');
            }
            $layout->append($this->renderAllGroups($data), 'PAGE_CONTENT');
            cms_Content::renderSeo($layout, $seoRec);
        } else {
            if (cms_Domains::getNavigationPosition() == 'none') {
                $menuRec = cms_Content::fetch($data->menuId);
                $layout->append('<h1 class="eshop-catalog-title">' . type_Varchar::escape($menuRec->title ?? '') . '</h1>', 'PAGE_CONTENT');
                cms_Content::prepareSeo($menuRec);
                cms_Content::renderSeo($layout, $menuRec);
            }
            eshop_Products::prepareAllProducts($data);

            $contentFilters = '';
            if (eshop_ParamFilter::isEnabled() && !isset($searchFilterData)) {
                $filterData = (object) array('groupId' => self::SEARCH_SYSTEM_ID, 'menuId' => $data->menuId, 'withParamFilter' => true, 'onlyParamFilter' => true);
                eshop_Products::prepareGroupList($filterData);
                $contentFilters = eshop_ParamFilter::renderTop($filterData);
            }
            if (self::getFilterPosition() != 'below') {
                $layout->append($contentFilters, 'PAGE_CONTENT');
            }
            $layout->append(eshop_Products::renderAllProducts($data), 'PAGE_CONTENT');
            if (self::getFilterPosition() == 'below') {
                $layout->append($contentFilters, 'PAGE_CONTENT');
            }
        }
        
        // Добавя канонично URL
        $url = toUrl($this->getUrlByMenuId($data->menuId), 'absolute');
        cms_Content::addCanonicalUrl($url, $layout);
        
        // Колко време страницата да се кешира в браузъра
        $conf = core_Packs::getConfig('eshop');
        Mode::set('BrowserCacheExpires', $conf->ESHOP_BROWSER_CACHE_EXPIRES);
        
        // Записваме в посетителския лог
        if (core_Packs::fetch("#name = 'vislog'")) {
            if (!empty($data->menuId)) {
                $cRec = cms_Content::fetch($data->menuId);
            }
            vislog_History::add("Всички групи «{$cRec->menu}»");
        }
        
        // Премахва зададения временно текущ език
        core_Lg::pop();
        
        $layout->push('css/no-sass.css', 'CSS');

        return $layout;
    }
    
    
    /** Действителното място на филтрите, включително за старите настройки. */
    public static function getFilterPosition()
    {
        $position = cms_Domains::getSettings()->filterPosition ?? 'auto';

        return in_array($position, array('above', 'below', 'top'))
            ? $position : (self::mustShowSideNavigation() ? 'below' : 'top');
    }


    /**
     * Връща дали е необходимо да се показва навигация на групите
     */
    public static function mustShowSideNavigation()
    {
        if (cms_Domains::getNavigationPosition() == 'dropdown') {
            return true;
        }
        if (cms_Domains::getNavigationPosition() == 'none') {
            return false;
        }

        $menuId = Mode::get('cMenuId');
        
        if (!$menuId) {
            $menuId = cms_Content::getDefaultMenuId('eshop_Groups');
        }
        
        $settings = cms_Domains::getSettings();
        $showNavigation = (($settings->showNavigation ?? 'no') == 'yes');
       
        return $showNavigation;
    }


    /**
     * Единствената група в страничната навигация на менюто - каталогът води направо към нея
     *
     * @param stdClass $data - с menuId; навигацията се подготвя, ако липсва
     * @return stdClass|null
     */
    public function getSingleNavigationLink($data)
    {
        if (!self::mustShowSideNavigation()) {
            return null;
        }

        if (!isset($data->links)) {
            $this->prepareNavigation($data);
        }

        // Връзката към самото меню (без групи) би пренасочвала към себе си
        return (countR($data->links) == 1 && !empty($data->links[0]->groupId)) ? $data->links[0] : null;
    }

    
    /**
     * Екшън за единичен изглед на групата във витрината
     */
    public function act_Show()
    {
        // Поставя временно външният език, за език на интерфейса
        $lang = cms_Domains::getPublicDomain('lang');
        core_Lg::push($lang);
        
        $data = new stdClass();
        
        $data->groupId = Request::get('id', 'int');

        if (empty($data->groupId)) {
            return $this->act_ShowAll();
        }

        if($data->groupId > 0){
            expect($groupRec = self::fetch($data->groupId));

            if (!($data->menuId = Request::get('cMenuId', 'int')) || ($groupRec->menuId != $data->menuId && strpos($groupRec->sharedMenus, "|{$data->menuId}|") === false)) {
                $data->menuId = cms_Content::getMainMenuId($groupRec->menuId, $groupRec->sharedMenus);
            }
        } else {
            $data->menuId = Request::get('cMenuId', 'int');
            if(empty($data->menuId)){
                $data->menuId = cms_Content::getDefaultMenuId($this);
            }
        }

        cms_Content::setCurrent($data->menuId);

        $this->prepareGroup($data);
        $this->prepareNavigation($data);

        plg_AlignDecimals2::alignDecimals(cls::get('eshop_Products'), $data->products->recs, $data->products->rows);
        
        $layout = $this->getLayout();
        if (self::mustShowSideNavigation()) {
            self::renderSideNavigation($layout, $data, eshop_ParamFilter::renderNavigation($data->products));
        }
        $layout->append($this->renderGroup($data), 'PAGE_CONTENT');
        
        // Добавя канонично URL
        if($data->groupId > 0){
            $url = toUrl(self::getUrl($data->rec, true), 'absolute');
            cms_Content::addCanonicalUrl($url, $layout, true);
        }
        
        // Страницата да се кешира в браузъра
        $conf = core_Packs::getConfig('eshop');
        Mode::set('BrowserCacheExpires', $conf->ESHOP_BROWSER_CACHE_EXPIRES);

        if (core_Packs::fetch("#name = 'vislog'")) {
            if (isset($groupRec)) {
                vislog_History::add('Група «' . $groupRec->name . '»');
            } elseif ($data->groupId == self::SEARCH_SYSTEM_ID) {
                vislog_History::add('Търсене в продуктите: ' . ($data->q ?? ''));
            }
        }
        
        // Премахва зададения временно текущ език
        core_Lg::pop();
        
        $layout->push('css/no-sass.css', 'CSS');
        
        return $layout;
    }
    
    
    /**
     * Задава подредбата на групите
     */
    public static function setOrder($query, $menuId)
    {
        if(empty($menuId)){
            wp($query, getCurrentUrl());
        }
        $query->XPR('orderCalc', 'double', "IF(#menuId = {$menuId}, #saoOrder, IF(#order > 0, #order, #id+1000))");
        $query->orderBy('orderCalc');
    }
    
    
    /**
     * Активните подгрупи от всички нива под групата, видими в менюто
     *
     * @param int $groupId
     * @param int $menuId
     *
     * @return array - ид => запис с id и showProductsWithoutPrices
     */
    public static function getSubgroups($groupId, $menuId)
    {
        $res = array();
        $parentIds = array($groupId => $groupId);
        while (countR($parentIds)) {
            $query = self::getQuery();
            $query->where(array("#state = 'active' AND (#menuId = '[#1#]' OR LOCATE('|[#1#]|', #sharedMenus))", $menuId));
            $query->in('saoParentId', $parentIds);
            $query->show('id,showProductsWithoutPrices');

            // Без вече обходените - при сгрешена структура да не се зацикли
            $recs = array_diff_key($query->fetchAll(), $res, array($groupId => $groupId));
            $res += $recs;
            $parentIds = arr::extractValuesFromArray($recs, 'id');
        }

        return $res;
    }


    /**
     * Подготвя данните за показването на страницата със всички групи
     */
    public function prepareAllGroups($data, $groupId = null)
    {
        $data->recs = array();
        $query = self::getQuery();
        self::setOrder($query, $data->menuId);
        
        if ($groupId && $groupId != eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID) {
            $query->where("#state = 'active' AND #saoParentId = {$groupId} AND (#menuId = {$data->menuId} OR LOCATE('|{$data->menuId}|', #sharedMenus))");
        } else {
            $query->where("#state = 'active' AND (#menuId = {$data->menuId} OR LOCATE('|{$data->menuId}|', #sharedMenus)) AND #saoLevel <= 1");
        }
        
        while ($rec = $query->fetch()) {
            if ($rec->menuId != $data->menuId) {
                $rec->altMenuId = $data->menuId;
            }
            $rec->url = self::getUrl($rec);
            $data->recs[] = $rec;
        }
    }
    
    
    /**
     * Подготвя данните за показването на една група
     */
    public function prepareGroup_($data)
    {
        if($data->groupId > 0){
            expect($rec = $data->rec = $this->fetch($data->groupId), $data);
        }

        $row = $data->row = new stdClass();

        if($data->groupId == eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID){
            $settings = cms_Domains::getSettings();
            $row->name = str::mbUcfirst($settings->favouriteProductBtnCaption);
        } elseif($data->groupId == eshop_Carts::LAST_SALES_SYSTEM_ID){
            $settings = cms_Domains::getSettings();
            $row->name = str::mbUcfirst($settings->lastOrderedProductBtnCaption);
        } elseif($data->groupId == self::SEARCH_SYSTEM_ID){
            $data->q = trim((string) Request::get('q', 'varchar'));
            if (strlen($data->q)) {
                $row->name = tr('Търсене на') . ' „' . type_Varchar::escape($data->q) . '“';
            } else {
                $row->name = type_Varchar::escape(cms_Content::fetchField($data->menuId, 'title'));
            }
        } else {
            $row->name = $this->getVerbal($rec, 'name');
            if ($rec->image) {
                $row->image = fancybox_Fancybox::getImage($rec->image, array(960, 960), array(1200, 1200), $row->name);
            }

            $row->description = $this->getVerbal($rec, 'info');
            Mode::set('SOC_SUMMARY', $row->info ?? null);
        }

        Mode::set('SOC_TITLE', $row->name);

        $data->products = new stdClass();
        $data->products->groupId = $data->groupId;
        $data->products->menuId = $data->menuId;
        $data->products->q = $data->q ?? null;
        $data->products->withParamFilter = ($data->groupId > 0 || $data->groupId == self::SEARCH_SYSTEM_ID);
        // Групата показва и е-артикулите от подгрупите си, освен ако не е изключено в настройките
        $settings = cms_Domains::getSettings();
        $data->products->withSubgroups = ($data->groupId > 0 && ($settings->showSubgroupProducts ?? 'yes') != 'no');

        if($data->groupId > 0){
            $this->prepareAllGroups($data, $data->groupId);
        }

        eshop_Products::prepareGroupList($data->products);
        if (isset($data->products->correctedQuery)) {
            $row->name .= ' · ' . tr('Показани резултати за||Showing results for') . ' „' . type_Varchar::escape($data->products->correctedQuery) . '“';
        }

        // При избор по параметри се показват само намерените, без плочките на подгрупите
        if (!empty($data->products->paramFilter->selected)) {
            $data->recs = array();
        }
    }
    
    
    /**
     * Добавя бутони за разглеждане във витрината на групите с артикули
     */
    protected function on_AfterPrepareListToolbar($mvc, $data)
    {
        $currentDomainId = cms_Domains::getCurrent();
        $cQuery = cms_Content::getQuery();
        $cQuery->XPR('_domainOrder', 'int', "(CASE #domainId WHEN {$currentDomainId} THEN 1 ELSE 2 END)");
        $cQuery->orderBy('_domainOrder', 'ASC');
        
        $classId = core_Classes::getId($mvc->className);
        while ($rec = $cQuery->fetch("#source = {$classId} AND #state = 'active'")) {
            $menuName = cms_Content::getVerbal($rec, 'menu');
            if ($rec->domainId != $currentDomainId) {
                $domainName = cms_Content::getVerbal($rec, 'domainId');
                $menuName .= " [{$domainName}]";
            }
            
            $data->toolbar->addBtn($menuName, array('eshop_Groups', 'ShowAll', 'cMenuId' => $rec->id, 'PU' => 1), 'ef_icon=img/16/monitor.png,title=Преглед на артикулите в менюто');
        }
    }
    
    
    /**
     * Подготовка на групата
     */
    public function renderAllGroups_($data)
    {
        if (cms_Domains::getNavigationPosition() == 'none') {
            $expanded = (object) array('links' => array());
            foreach (($data->recs ?? array()) as $rec) {
                $expanded->links[] = (object) array('level' => 1, 'title' => $this->getVerbal($rec, 'name'), 'url' => $rec->url);
            }

            return new ET('<div class="eshop-expanded-groups">[#1#]</div>', self::renderTopNavigation($expanded));
        }
        $all = new ET('<div class="productHolder">');
        
        if (is_array($data->recs ?? null)) {
            foreach ($data->recs as $rec) {
                $tpl = getTplFromFile(cms_ProtoTheme::getCurrent()->getTemplate('eshop/tpl/GroupButton.shtml'));
                
                if (!empty($rec->icon)) {
                    $img = new thumb_Img($rec->icon, 600, 450, 'fileman');
                    $tpl->replace(ht::createLink($img->createImg(array('alt' => tr($rec->name ?? ''))), $rec->url, false, array('title' => $rec->seoTitle ?? null)), 'img');
                } else {
                    continue;
                }
                $name = ht::createLink($this->getVerbal($rec, 'name', false, array('title' => $rec->seoTitle ?? null)), $rec->url);
                $tpl->replace($name, 'name');
                $all->append($tpl);
            }
        }

        $all .= "</div>";
        return $all;
    }
    
    
    /**
     * Рендиране на групата
     */
    public function renderGroup_($data)
    {
        $groupTpl = getTplFromFile('eshop/tpl/SingleGroupShow.shtml');
        $groupTpl->setRemovableBlocks(array('PRODUCT'));
        if (in_array($data->groupId, array(eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID, eshop_Carts::LAST_SALES_SYSTEM_ID))) {
            $groupTpl->replace('eshop-personal-group', 'groupClass');
        } elseif ($data->groupId == self::SEARCH_SYSTEM_ID) {
            $groupTpl->replace('eshop-search-group', 'groupClass');
        }
        $groupTpl->placeArray($data->row);
        
        // Без навигация филтрите са над подгрупите и артикулите
        $showContentFilters = !self::mustShowSideNavigation() || self::getFilterPosition() == 'top';
        $filtersBelow = self::getFilterPosition() == 'below';
        if ($showContentFilters && !$filtersBelow) {
            $groupTpl->append(eshop_ParamFilter::renderTop($data->products), 'PRODUCTS');
        }

        // Добавяне на подгрупите
        if (isset($data->recs) && countR($data->recs)) {
            $groupTpl->append("<div class='subgroups clearfix21'>", 'PRODUCTS');
            $groupTpl->append(self::renderAllGroups($data), 'PRODUCTS');
            $groupTpl->append('</div>', 'PRODUCTS');
        }
        
        if ($showContentFilters && $filtersBelow) {
            $groupTpl->append(eshop_ParamFilter::renderTop($data->products), 'PRODUCTS');
        }

        $rec = $data->rec ?? null;
        
        // Подготвяме данните за SEO
        if($data->groupId > 0){
            cms_Content::prepareSeo($rec, array('seoTitle' => $rec->name, 'seoDescription' => $rec->info, 'seoThumb' => $rec->image ? $rec->image : $rec->icon));
        }

        $groupTpl->append(eshop_Products::renderGroupList($data->products), 'PRODUCTS');
        if ($data->groupId == self::SEARCH_SYSTEM_ID && !countR($data->products->rows)) {
            $groupTpl->append("<p class='eshop-search-empty'>" . tr('Няма намерени артикули') . '</p>', 'PRODUCTS');
        }
        
        // Рендираме данните за seo
        if($data->groupId > 0){
            cms_Content::renderSeo($groupTpl, $rec);
        } elseif($data->groupId == self::SEARCH_SYSTEM_ID) {
            $groupTpl->prependOnce(strip_tags($data->row->name) . ' » ', 'PAGE_TITLE');
        } elseif(in_array($data->groupId, array(eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID, eshop_Carts::LAST_SALES_SYSTEM_ID))) {
            $settings = cms_Domains::getSettings();
            $seoTitle = ($data->groupId == eshop_Favourites::FAVOURITE_SYSTEM_GROUP_ID) ? $settings->favouriteProductBtnCaption : $settings->lastOrderedProductBtnCaption;
            $groupTpl->prependOnce(str::mbUcfirst($seoTitle) . ' » ', 'PAGE_TITLE');
        }
        
        return $groupTpl;
    }
    
    
    /**
     * Връща лейаута за единичния изглед на групата
     */
    public static function getLayout()
    {
        Mode::set('wrapper', 'cms_page_External');
        
        if (self::mustShowSideNavigation()) {
            if (Mode::is('screenMode', 'narrow')) {
                $layout = 'eshop/tpl/ProductGroupsNarrow.shtml';
            } else {
                $layout = 'eshop/tpl/ProductGroups.shtml';
            }
        } else {
            $layout = 'eshop/tpl/AllProducts.shtml';
        }
        
        Mode::set('cmsLayout', cms_ProtoTheme::getCurrent()->getTemplate($layout));
        
        $tpl = new ET();
        cms_ProtoTheme::getCurrent()->addAssets($tpl, 'shop');
        $tpl->append('eshop-navigation-' . cms_Domains::getNavigationPosition(), 'ESHOP_LAYOUT_CLASS');
        $tpl->push('eshop/css/layout.css', 'CSS');

        // Без навигация търсачката е над съдържанието, иначе я няма никъде
        $menuId = Mode::get('cMenuId');
        if (!self::mustShowSideNavigation() && $menuId > 0) {
            $searchTpl = cms_Articles::renderSearchForm($menuId, 'eshop_Groups', 'ShowAll', Request::get('q', 'varchar'), 'cMenuId');
            $tpl->append(ht::createElement('div', array('class' => 'eshop-top-search'), $searchTpl), 'PAGE_CONTENT');
        }

        return $tpl;
    }
    
    
    /**
     * Рендира страничния панел с навигацията
     *
     * @param core_ET  $layout
     * @param stdClass $navData    - данните от prepareNavigation()
     * @param core_ET  $filtersTpl - филтрите по параметри или подсказката на мястото им
     */
    public static function renderSideNavigation($layout, $navData, $filtersTpl)
    {
        $layout->append(eshop_Favourites::renderFavouritesBtnInNavigation(), 'NAVIGATION_FAV');
        $layout->append(eshop_Carts::renderLastOrderedProductsBtnInNavigation(), 'NAVIGATION_OTHER_BTNS');
        $position = self::getFilterPosition();
        if ($position == 'below') {
            $layout->append($filtersTpl, 'NAVIGATION_FILTERS');
        } elseif ($position == 'above') {
            $layout->append($filtersTpl, 'NAVIGATION');
        }
        $groups = cms_Domains::getNavigationPosition() == 'top' ? self::renderTopNavigation($navData) : cms_Articles::renderNavigation($navData);
        $layout->append(new ET('<div class="eshop-group-navigation">[#1#]</div>', $groups), 'NAVIGATION');
    }


    /** Компактни колони с подгрупите непосредствено под основната група. */
    private static function renderTopNavigation($data)
    {
        $searchData = clone $data;
        $searchData->links = array();
        unset($searchData->addLink);
        $tpl = cms_Articles::renderNavigation($searchData);
        $tpl->append(new ET('<div class="eshop-category-panel">[#OVERVIEW#]<nav class="eshop-category-columns" aria-label="' . ht::escapeAttr(tr('Категории')) . '">'));
        $rootLevel = !empty($data->hasRootNavigation) ? 2 : 1;
        $branchOpen = false;
        foreach (($data->links ?? array()) as $link) {
            $level = (int) ($link->level ?? $rootLevel);
            $attr = array('title' => $link->seoTitle ?? null);
            if (!empty($link->selected)) $attr['aria-current'] = 'page';
            $item = ht::createLink($link->title ?? '', $link->url ?? null, null, $attr);
            if (!empty($link->editLink)) $item->append($link->editLink);
            if ($level < $rootLevel) {
                $tpl->append(new ET('<div class="eshop-category-overview">[#1#]</div>', $item), 'OVERVIEW');
                continue;
            }
            if ($level == $rootLevel || !$branchOpen) {
                if ($branchOpen) $tpl->append('</div>');
                $tpl->append('<div class="eshop-category-section">');
                $branchOpen = true;
            }
            $class = $level == $rootLevel ? 'eshop-category-title' : 'eshop-category-link';
            $indent = max(0, $level - $rootLevel - 1) * 12;
            $tpl->append(new ET('<div class="' . $class . '" style="padding-left:' . $indent . 'px">[#1#]</div>', $item));
        }
        if ($branchOpen) $tpl->append('</div>');
        $tpl->append('</nav></div>');
        if (!empty($data->addLink)) $tpl->append($data->addLink);

        return $tpl;
    }


    /**
     * Подготвя данните за навигацията
     */
    public function prepareNavigation_($data)
    {
        $data->links = array();
        $query = $this->getQuery();
        self::setOrder($query, $data->menuId);
        
        $query->where("#state = 'active'");

        $productId = $data->productId ?? null;
        $menuId = $data->menuId ?? null;

        if (empty($data->groupId) && $productId) {
            $pRec = eshop_Products::fetch("#id = {$productId} AND #state = 'active'");
            $groupId = $pRec->groupId ?? null;
        } else {
            $groupId = $data->groupId ?? null;
        }


        $showAll = in_array(cms_Domains::getNavigationPosition(), array('top', 'dropdown', 'none')) || eshop_Setup::get('SHOW_EXPANDED_GROUPS_IN_NAV') == 'yes';
        if(!$showAll){
            if ($groupId && $groupId > 0) {
                $fRec = self::fetch($groupId);

                $parentGroupsArr = array($fRec->id);

                $sisCond = '';
                if ($fRec->saoParentId) {
                    $sisCond = " OR #saoParentId = {$fRec->saoParentId} ";
                }
                while ($fRec->saoLevel > 1) {
                    $parentGroupsArr[] = $fRec->id;
                    $fRec = self::fetch($fRec->saoParentId);
                }
                $parentGroupsList = implode(',', $parentGroupsArr);
                $query->where("#id IN ({$parentGroupsList}) OR #saoParentId IN ({$parentGroupsList}) {$sisCond} OR #saoLevel <= 1");
            } else {
                $query->where('#saoLevel <= 1');
            }
        }
        
        $query->where("#menuId = '{$menuId}' OR LOCATE('|{$menuId}|', #sharedMenus)");
        
        $l = new stdClass();
        $l->selected = ($groupId == null && $productId == null);
        
        $l->url = $this->getUrlByMenuId($menuId);
        
        if (haveRole('powerUser')) {
            $l->url['PU'] = 1;
        }
        $settings = cms_Domains::getSettings();

        $data->hasRootNavigation = (($settings->showRootNavigation ?? 'no') == 'yes');
        if($data->hasRootNavigation){
            $l->title = $settings->rootNavigationName ?? '';
            $l->level = 1;
            $data->links[] = $l;
        }
        
        $editSbf = sbf('img/16/edit.png', '');
        $editImg = ht::createElement('img', array('src' => $editSbf, 'width' => 16, 'height' => 16));

        while ($rec = $query->fetch()) {
            $l = new stdClass();
            if ($rec->menuId != $menuId) {
                $rec->altMenuId = $menuId;
            }
            $l->url = self::getUrl($rec);
            $l->groupId = $rec->id;
            $l->title = $this->getVerbal($rec, 'name');
            $l->level = $rec->saoLevel;
            if($data->hasRootNavigation){
                $l->level += 1;
            }
            
            $l->selected = ($groupId == $rec->id);
            
            if ($this->haveRightFor('edit', $rec)) {
                $l->editLink = ht::createLink($editImg, array('eshop_Groups', 'edit', $rec->id, 'ret_url' => true), null, array('class' => 'eshop-edit-link', 'title' => 'Редактиране на групата'));
            }

            if(isset($rec->seoTitle)) {
                $l->seoTitle = $rec->seoTitle;
            }
            
            $data->links[] = $l;
        }
        
        $data->searchCtr = 'eshop_Groups';
        $data->searchAct = 'ShowAll';

    }
    
    
    /**
     * Връща каноничното URL на статията за външния изглед
     */
    public static function getUrl($rec, $canonical = false)
    {
        if (!$rec->menuId) {

            return null;
        }

        $mRec = cms_Content::fetch($rec->menuId);
        $url = array('A', 'g', $rec->vid ? $rec->vid : $rec->id, 'PU' => (haveRole('powerUser') && !$canonical) ? 1 : null);
        
        if (!empty($rec->altMenuId)) {
            $url['cMenuId'] = $rec->altMenuId;
        }
        
        return $url;
    }
    
    
    /**
     * Връща кратко URL към продуктова група
     */
    public static function getShortUrl($url)
    {
        $vid = urldecode($url['id'] ?? '');
        $act = strtolower($url['Act'] ?? '');
        
        if ($vid && $act == 'show') {
            $id = cms_VerbalId::fetchId($vid, 'eshop_Groups');
            
            if (!$id) {
                $id = self::fetchField(array("#vid = '[#1#]'", $vid), 'id');
            }
            
            if (!$id && is_numeric($vid)) {
                $id = $vid;
            }
            
            if ($id) {
                $url['Ctr'] = 'A';
                $url['Act'] = 'g';
                $url['id'] = $id;
            }
        }
        
        unset($url['PU']);
        
        return $url;
    }
    
    // Интерфейс cms_SourceIntf
    
    
    
    /**
     * Връща URL към себе си
     */
    public function getUrlByMenuId($cMenuId)
    {
        $cDefaultMenuId = cms_Content::getDefaultMenuId($this);
        $lang = cms_Domains::getPublicDomain('lang');
        $url = array();
        if ($cDefaultMenuId == $cMenuId && ($lang == 'bg' || $lang == 'en')) {
            $url = array(ucfirst($lang), 'Products');
        }
        
        if (!$url) {
            $url = array('eshop_Groups', 'ShowAll', 'cMenuId' => $cMenuId);
        }
        
        return $url;
    }
    
    
    /**
     * Връща елементите за футър менюто
     *
     * @param stdClass $menuRec
     * @return array
     */
    public function getFooterMenuItems($menuRec)
    {
        $items = array();
        $query = self::getQuery();
        $query->where("#state = 'active' AND (#menuId = {$menuRec->id} OR LOCATE('|{$menuRec->id}|', #sharedMenus))");
        $query->where('#saoLevel <= 1');
        $query->orderBy('#saoLevel', 'ASC');
        $query->orderBy('#saoOrder', 'ASC');
        $query->orderBy('#id', 'ASC');

        while ($rec = $query->fetch()) {
            if ($rec->menuId != $menuRec->id) {
                $rec->altMenuId = $menuRec->id;
            }

            $items[] = (object) array(
                'id' => $rec->id,
                'parentId' => 0,
                'title' => self::getVerbal($rec, 'name'),
                'url' => self::getUrl($rec),
            );
        }

        return $items;
    }
    
    
    /**
     * Добавя полетата за настройки на менюто, специфични за източника
     *
     * @param core_FieldSet $fieldset
     * @return void
     */
    public function addContentSettingsFields($fieldset)
    {
    }


    /**
     * Връща URL към съдържание в публичната част, което отговаря на посочения запис
     */
    public function getUrlByRec($rec)
    {
        $url = self::getUrl($rec);
        
        return $url;
    }
    
    
    /**
     * Връща връща масив със заглавия и URL-ta, които отговарят на търсенето
     */
    public static function getSearchResults($menuId, $q, $maxResults = 15)
    {
        $res = array();
        $query = self::getQuery();
        $query->where("#menuId = {$menuId} AND #state = 'active'");

        $queryG = clone($query);
        plg_Search::applySearch($q, $queryG, null, 5, 64);
        while($r = $queryG->fetch()) {
            $title = tr("Група") . ' "' . self::getVerbal($r, 'name') . '"';
            $url = self::getUrl($r);
            $url['q'] = $q;
            $res[toUrl($url)] = (object) array('title' => $title, 'url' => $url);
        }
       
        $recs = array();
        $groups = array();
        while ($rec = $query->fetch()) {
            $groups[$rec->id] = $rec->id;
        }
        
        if (!empty($groups)) {
            $queryM = eshop_Products::getQuery();
            $queryM->where("#state = 'active'");
            $queryM->where('#groupId IN (' . implode(',', $groups) . ')');
            
            $eshopClassId = eshop_Products::getClassId();
            $queryM->EXT('rating', 'sales_ProductRatings', array('externalName' => 'value', 'onCond' => "#sales_ProductRatings.classId = {$eshopClassId} AND #sales_ProductRatings.objectId = #id", 'join' => 'right'));
            $queryM->orderBy('rating,createdOn', 'DESC');
            $queryM->limit($maxResults);
            
            $query = clone($queryM);
            plg_Search::applySearch($q, $query, null, 5, 64);
            $recs += $query->fetchAll();
            
            
            if (countR($res) < $maxResults) {
                $query = clone($queryM);
                plg_Search::applySearch($q, $query, null, 9);
                $recs += $query->fetchAll();
            }
            
            if (countR($res) < $maxResults) {
                $query = clone($queryM);
                plg_Search::applySearch($q, $query, null, 3);
                $recs += $query->fetchAll();
            }
            
            // Цената и наличността са по настройките на текущия домейн - на чужд може да са други
            $infos = array();
            if (countR($recs) && cms_Content::fetchField($menuId, 'domainId') == cms_Domains::getPublicDomain('id')) {
                $infos = self::getSearchResultsInfo($recs);
            }

            foreach ($recs as $r) {
                $title = eshop_Products::getDisplayTitle($r);
                $url = eshop_Products::getUrl($r);
                $url['q'] = $q;

                $res[toUrl($url)] = (object) array('title' => $title, 'url' => $url, 'img' => eshop_Products::getProductThumb($r, 60, 60), 'info' => $infos[$r->id] ?? null);
            }
        }
        
        return $res;
    }
    
    
    /**
     * Код, най-ниска цена и наличност на намерените е-артикули - видими без отваряне на артикула
     *
     * @param array $recs записи на е-артикули
     *
     * @return array ид на е-артикул => HTML
     */
    protected static function getSearchResultsInfo($recs)
    {
        $dQuery = eshop_ProductDetails::getQuery();
        $dQuery->in('eshopProductId', array_keys($recs));
        $dQuery->where("#state = 'active'");
        $dRecs = $dQuery->fetchAll();
        if (!countR($dRecs)) return array();

        eshop_ProductDetails::preloadPublicPrices(arr::extractValuesFromArray($dRecs, 'productId'));

        $byProduct = array();
        foreach ($dRecs as $dRec) {
            $byProduct[$dRec->eshopProductId][] = $dRec;
        }

        $settings = cms_Domains::getSettings();
        $res = array();
        foreach ($byProduct as $eProductId => $options) {
            $best = null;
            $inStock = $stockChecked = false;
            foreach ($options as $dRec) {
                $minData = eshop_ProductDetails::getMinPackagingAndQuantity($dRec);
                if (!isset($minData['packagingId'])) continue;

                $pRec = clone $dRec;
                $pRec->packagingId = $minData['packagingId'];
                $pRec->quantityInPack = $minData['quantity'];
                $availability = eshop_ProductDetails::getPublicAvailability($pRec);

                if ($availability->stockChecked) {
                    $stockChecked = true;
                    $inStock = $inStock || in_array($availability->stockState, array('local', 'remote', 'mixed'));
                }

                if (!$availability->showPrice || !$availability->hasPublicPrice || $availability->saleStopped) continue;
                if (!isset($best) || $availability->priceInfo->price < $best->price) {
                    $best = (object) array('price' => $availability->priceInfo->price, 'rec' => $pRec);
                }
            }

            $parts = array();

            // Кодът е само при една опция - иначе е различен за всяка
            if (countR($options) == 1) {
                $parts[] = tr('код') . ': ' . cat_Products::getVerbal($options[0]->productId, 'code');
            }

            if (isset($best)) {
                $price = core_Type::getByName('double(smartRound,minDecimals=2)')->toVerbal($best->price);
                $price = currency_Currencies::decorate($price, $settings->currencyId ?? null, true);
                $pack = cat_UoM::getShortName($best->rec->packagingId);
                deals_Helper::getPackInfo($pack, $best->rec->productId, $best->rec->packagingId, $best->rec->quantityInPack);
                $vat = (($settings->chargeVat ?? 'no') == 'yes') ? tr('с ДДС') : tr('без ДДС');
                $parts[] = (countR($options) > 1 ? tr('от||from') . ' ' : '') . "{$price} / {$pack}, {$vat}";
            }

            // Липсата не се пише - може да се очаква доставка
            if ($stockChecked && $inStock) {
                $parts[] = tr('в наличност');
            }

            if (countR($parts)) {
                $res[$eProductId] = implode(' · ', $parts);
            }
        }

        return $res;
    }


    /**
     * Добавя ключовите думи от обектите в менюто към масива
     */
    public static function getAllSearchKeywords($menuId, &$labels = null)
    {
        $words = $ids = array();
        $query = self::getQuery();
        $query->where(array("#menuId = [#1#] AND #state = 'active'", (int) $menuId));
        $query->show('name,searchKeywords');
        while ($rec = $query->fetch()) {
            $ids[] = $rec->id;
            cms_Search::addWords($words, $rec->searchKeywords, $rec->name, $labels);
        }
        if ($ids) {
            $products = eshop_Products::getQuery();
            $products->where("#state = 'active'");
            $products->in('groupId', $ids);
            $products->show('name,searchKeywords');
            while ($rec = $products->fetch()) {
                cms_Search::addWords($words, $rec->searchKeywords, $rec->name, $labels);
            }
        }

        return $words;
    }
    
    
    /**
     * Връща URL към вътрешната част (работилницата), отговарящо на посочената точка в менюто
     */
    public function getWorkshopUrl($menuId)
    {
        $url = array('eshop_Groups', 'list');
        
        return $url;
    }
    
    
    /**
     * Титлата за листовия изглед
     * Съдържа и текущия домейн
     */
    protected static function on_AfterPrepareListTitle($mvc, $res, $data)
    {
        $data->title .= cms_Domains::getCurrentDomainInTitle($data);
    }
    
    
    /**
     * Имплементация на метод, необходим за plg_StructureAndOrder
     */
    public function saoCanHaveSublevel($rec, $newRec = null)
    {
        return $rec->saoLevel <= 3;
    }
    
    
    /**
     * Необходим метод за подреждането
     */
    public static function getSaoItems($rec)
    {
        $res = array();
        $query = self::getQuery();
        $menuId = Request::get('menuId', 'int');
        $sharedMenus = $rec->sharedMenus ?? '';
        if (!$menuId || strpos($sharedMenus, "|{$menuId}|") === false) {
            $menuId = (int) ($rec->menuId ?? 0);
        }
        if (!$menuId) {
            $menuId = cms_Content::getDefaultMenuId('eshop_Groups');
        }
        if (!$menuId) {
            return $res;
        }
        $query->where("#menuId = {$menuId}");
        while ($rec = $query->fetch()) {
            $res[$rec->id] = $rec;
        }
        
        return $res;
    }
    
    
    /**
     * Връща групите в избрания домейн
     *
     * @param int|NULL $domainId
     *
     * @return array $res
     */
    public static function getByDomain($domainId = null)
    {
        $me = cls::get(get_called_class());
        $res = array();
        $domainId = isset($domainId) ? $domainId : cms_Domains::getPublicDomain('id');
        
        // Всички менщта от този домейн
        $cQuery = cms_Content::getQuery();
        $cQuery->where("#domainId = {$domainId}");
        $cQuery->show('id');
        $menuIds = arr::extractValuesFromArray($cQuery->fetchAll(), 'id');
        if (!countR($menuIds)) {
            return $res;
        }
        
        // Извличат се всички групи, които са към тези менюта или са споделени в тях
        $query = self::getQuery();
        $query->in('menuId', $menuIds);
        $query->orLikeKeylist('sharedMenus', $menuIds);
        $query->show('id,name,saoLevel');
        
        $res = array();
        while ($rec = $query->fetch()) {
            $res[$rec->id] = $me->saoGetTitle($rec, $rec->name);
        }
        
        return $res;
    }
    
    
    /**
     * Връща връща масив със обекти, съдържащи връзки към публичните страници, генерирани от този обект
     */
    public function getSitemapEntries($menuId)
    {
        $query = self::getQuery();
        $query->where("#state = 'active' AND #menuId = {$menuId}");
        
        $res = array();
        
        while ($rec = $query->fetch()) {
            $resObj = new stdClass();
            $resObj->loc = $this->getUrl($rec, true);
            
            $modifiedOn = $rec->modifiedOn ? $rec->modifiedOn : $rec->createdOn;
            
            $resObj->lastmod = date('c', dt::mysql2timestamp($modifiedOn));
            $resObj->priority = 1;
            $res[] = $resObj;
            
            $Products = cls::get('eshop_Products');
            $pQuery = eshop_Products::getQuery();
            $pQuery->where("#state = 'active' AND #groupId = {$rec->id}");
            while ($pRec = $pQuery->fetch()) {
                $resObj = new stdClass();
                $resObj->loc = $Products->getUrl($pRec, true);
                $modifiedOn = $pRec->modifiedOn ? $pRec->modifiedOn : $pRec->createdOn;
                $resObj->lastmod = date('c', dt::mysql2timestamp($modifiedOn));
                $resObj->priority = 0.9;
                $res[] = $resObj;
            }
        }
        
        return $res;
    }
    
    
    /**
     * Връща връзките към групите на менюто и техните е-артикули за llms.txt
     *
     * Включва и споделените, с адреси в контекста на менюто, както ги показва сайтът.
     *
     * @param int $menuId
     *
     * @return array
     */
    public function getLlmsEntries($menuId)
    {
        $menuId = (int) $menuId;
        $settings = cms_Domains::getSettings(cms_Content::fetchField($menuId, 'domainId'));
        $query = self::getQuery();
        $query->where(array("#state = 'active' AND (#menuId = [#1#] OR LOCATE('|[#1#]|', #sharedMenus))", $menuId));
        $query->orderBy('order');
        $query->orderBy('name');

        $res = $usedProducts = array();
        while ($rec = $query->fetch()) {
            $groupId = (int) ($rec->id ?? 0);
            if (($rec->menuId ?? null) != $menuId) {
                $rec->altMenuId = $menuId;
            }
            $res[] = (object) array('title' => $rec->name ?? null, 'loc' => $this->getUrl($rec, true), 'description' => $rec->seoDescription ?? null, 'richtext' => $rec->info ?? null, 'level' => 0,
                'sourceClass' => __CLASS__, 'sourceId' => $rec->id ?? null, 'seoTitle' => $rec->seoTitle ?? null);

            $showWithoutPrices = $rec->showProductsWithoutPrices ?? 'auto';
            if ($showWithoutPrices == 'auto') {
                $showWithoutPrices = $settings->showProductsWithoutPrices ?? 'yes';
            }

            $pQuery = eshop_Products::getQuery();
            $pQuery->where(array("#state = 'active' AND #saleState != 'closed' AND (#groupId = [#1#] OR LOCATE('|[#1#]|', #sharedInGroups))", $groupId));
            $pQuery->orderBy('name');
            while ($pRec = $pQuery->fetch()) {
                $pRec->showProductsWithoutPrices = $showWithoutPrices;
                if (eshop_Products::isHiddenWithoutPrices($pRec)) {
                    continue;
                }

                // Е-артикул в няколко групи на менюто е само под първата
                $productId = (int) ($pRec->id ?? 0);
                if (!empty($usedProducts[$productId])) {
                    continue;
                }
                $usedProducts[$productId] = true;

                if (($pRec->groupId ?? null) != $groupId) {
                    $pRec->altGroupId = $groupId;
                }
                $res[] = (object) array('title' => $pRec->name ?? null, 'loc' => eshop_Products::getUrl($pRec, true), 'description' => $pRec->seoDescription ?? null, 'richtext' => $pRec->info ?? null, 'level' => 1,
                    'sourceClass' => 'eshop_Products', 'sourceId' => $pRec->id ?? null, 'seoTitle' => $pRec->seoTitle ?? null);
            }
        }

        return $res;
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
        if ($newState == 'closed' && eshop_Products::fetchField("#groupId = {$rec->id} AND #state = 'active'")) {
            $msg = tr('Наистина ли желаете да деактивирате групата|*? |В нея има добавени артикули|*.');

            return $msg;
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'delete' && isset($rec)) {
            if (eshop_Products::fetchField("#groupId = {$rec->id} OR LOCATE('|{$rec->id}|', #sharedInGroups)")) {
                $requiredRoles = 'no_one';
            }
        }
        
        if ($action == 'changestate' && isset($rec)) {
            if ($mvc->haveRightFor('delete', $rec)) {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * След клониране на записа
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec  - клонирания запис
     * @param stdClass $nRec - новия запис
     */
    protected static function on_AfterSaveCloneRec($mvc, $rec, $nRec)
    {
        $cloneProducts = type_Set::toArray($nRec->cloneProducts);
        if(!countR($cloneProducts)) return;

        // Кои артикули са вързани към групата, и са избрани за клониране
        $Products = cls::get('eshop_Products');
        $PDetails = cls::get('eshop_ProductDetails');

        $pQuery = $Products->getQuery();
        $pQuery->where("#groupId = {$rec->id}");
        $pQuery->in('id', $cloneProducts);

        // Прехвърлят се към новата група
        while($pRec = $pQuery->fetch()){
            $newRec = clone $pRec;
            unset($newRec->id, $newRec->modifiedOn, $newRec->modifiedBy, $newRec->createdOn, $newRec->createdBy, $newRec->nearProducts);
            $newRec->groupId = $nRec->id;
            $newRec->domainId = cms_Content::fetchField($nRec->menuId, 'domainId');

            // Прехвърлят се и детайлите към нея
            $pId = $Products->save($newRec);
            $dQuery = $PDetails->getQuery();
            $dQuery->where("#eshopProductId = {$pRec->id}");
            while($dRec = $dQuery->fetch()){
                unset($dRec->id, $dRec->modifiedOn, $dRec->modifiedBy, $dRec->createdOn, $dRec->createdBy);
                $dRec->eshopProductId = $pId;
                $PDetails->save($dRec);
            }
        }
    }
}
