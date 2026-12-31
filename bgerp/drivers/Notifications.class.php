<?php


/**
 * Драйвер за показване на нотификациите
 *
 *
 * @category  bgerp
 * @package   bgerp
 *
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2019 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Известия
 */
class bgerp_drivers_Notifications extends core_BaseClass
{
    /**
     * Максимален брой блокове, които да могат да се поакзват в портала
     */
    public $maxCnt = 1;
    
    
    public $interfaces = 'bgerp_PortalBlockIntf';
    
    
    /**
     * Колко време да се показват в началото, вече отворените известия
     */
    protected $showOpenTopTime = 180;
    
    
    /**
     * Добавя полетата на драйвера към Fieldset
     *
     * @param core_Fieldset $fieldset
     */
    public function addFields(core_Fieldset &$fieldset)
    {
        $fieldset->FLD('perPage', 'int(min=1, max=50)', 'caption=Редове, mandatory');
        $fieldset->FLD('showClosed', 'enum(no=Не, yes=Да)', 'caption=Показване на затворените известия в мобилен режим->Избор');
    }
    
    
    /**
     * Може ли вградения обект да се избере
     *
     * @param NULL|int $userId
     *
     * @return bool
     */
    public function canSelectDriver($userId = null)
    {
        return true;
    }
    
    
    /**
     * Подготвя данните
     *
     * @param stdClass $dRec
     * @param null|int $userId
     *
     * @return stdClass
     */
    public function prepare($dRec, $userId = null)
    {
        if (empty($userId)) {
            expect($userId = core_Users::getCurrent());
        }
        
        $resData = new stdClass();
        
        $Notifications = cls::get('bgerp_Notifications');
        
        $resData->cacheKey = $this->getCacheKey($dRec, $userId);
        $resData->cacheType = $this->getCacheTypeName($userId);
        $resData->tpl = core_Cache::get($resData->cacheType, $resData->cacheKey);

        if (!$resData->tpl) {
            
            $modifiedBefore = dt::subtractSecs($this->showOpenTopTime);
            
            $Notifications->searchInputField = bgerp_Portal::getPortalSearchInputFieldName($Notifications->searchInputField, $dRec->originIdCalc);
            
            // Създаваме обекта $data
            $data = new stdClass();
            $data->isPartnerView = $this->isPartnerView();
            
            // Създаваме заявката
            $data->query = $Notifications->getQuery();
            $data->query->where("#userId = {$userId} AND #hidden != 'yes'");

            if (Mode::is('screenMode', 'narrow') && !$data->isPartnerView && !Request::get($Notifications->searchInputField, 'varchar') && ($dRec->showClosed ?? null) != 'yes') {
                $allNotifications = clone $data->query;
                $data->query->where("#state = 'active'");
                $data->query->orWhere("#modifiedOn >= '{$modifiedBefore}'");
                $data->query->orWhere("#lastTime >= '{$modifiedBefore}'");
            }
            
            $data->query->show('msg,state,userId,priority,cnt,url,customUrl,modifiedOn,modifiedBy,searchKeywords');

            // Подготвяме полетата за показване
            $data->listFields = 'modifiedOn=Време,msg=Съобщение';
            
            $data->query->XPR('modifiedOnTop', 'datetime', "IF((((#modifiedOn >= '{$modifiedBefore}') || (#state = 'active') || (#lastTime >= '{$modifiedBefore}'))), IF(((#state = 'active') || (#lastTime > #modifiedOn)), #modifiedOn, #lastTime), NULL)");
            $data->query->orderBy('modifiedOnTop', 'DESC');
            
            $data->query->orderBy('modifiedOn=DESC');

            // Подготвяме филтрирането
            $Notifications->prepareListFilter($data);

            $data->listFilter->showFields = $Notifications->searchInputField;
            bgerp_Portal::prepareSearchForm($Notifications, $data->listFilter);
            
            $Notifications->listItemsPerPage = !empty($dRec->perPage) ? $dRec->perPage : 20;
            
            // Подготвяме навигацията по страници
            $Notifications->prepareListPager($data);
            
            $data->pager->pageVar = $this->getPageVar($dRec->originIdCalc);
            
            // Подготвяме записите за таблицата
            $Notifications->prepareListRecs($data);

            // На телефон търсенето намира и стари известия. Проверяваме за още един запис без COUNT.
            if (isset($allNotifications) && ($data->pager->pagesCount ?? 0) <= 1) {
                $allNotifications->show('id');
                $allNotifications->startFrom(countR($data->recs ?? array()));
                $allNotifications->limit(1);
                $data->searchIncludesOlder = (bool) $allNotifications->fetch();
            }
            
            // Партньорите виждат датата на всеки ред, вместо групиране по дни
            if ($data->isPartnerView) {
                $data->groupByDateField = '';
            }

            // Подготвяме редовете на таблицата
            $Notifications->prepareListRows($data);
            
            // Подготвяме заглавието на таблицата
            $data->title = tr('Известия');
            if ($Notifications->haveRightFor('list', null, $userId)) {
                $data->title = ht::createLink($data->title ?? '', array('bgerp_Notifications', 'list'));
            }
            
            // Подготвяме лентата с инструменти
            $Notifications->prepareListToolbar($data);
            
            $resData->data = $data;
        }
        
        return $resData;
    }
    
    
    /**
     * Рендира данните
     *
     * @param stdClass $data
     *
     * @return core_ET
     */
    public function render($data)
    {
        if (empty($data->tpl)) {
            $Notifications = cls::get('bgerp_Notifications');
            
            // Рендираме изгледа
            $data->tpl = $this->renderPortal($data->data);
            
            $cacheLifetime = doc_Setup::get('CACHE_LIFETIME') ? doc_Setup::get('CACHE_LIFETIME') : 5;
            
            $data->tpl->push('js/PortalSearch.js', 'JS');
            jquery_Jquery::run($data->tpl, 'portalSearch();', true);
            jquery_Jquery::runAfterAjax($data->tpl, 'portalSearch');
            
            core_Cache::set($data->cacheType, $data->cacheKey, $data->tpl, $cacheLifetime);
        }
        
        //Задаваме текущото време, за последно преглеждане на нотификациите
        Mode::setPermanent('lastNotificationTime', time());
        
        return $data->tpl;
    }
    
    
    /**
     * Рендира портала
     */
    protected function renderPortal($data)
    {
        $Notifications = cls::get('bgerp_Notifications');
        if(Mode::is('renderNotificationsInExternalWrapper')) {
            $tpl = getTplFromFile('bgerp/tpl/NotificationBlockExternal.shtml');
        } else {
            $tpl = getTplFromFile('bgerp/tpl/NotificationBlockInternal.shtml');
        }
        
        // Попълваме титлата
        if (!Mode::is('screenMode', 'narrow')) {
            $tpl->append($data->title, 'PortalTitle');
        }
        
        if (bgerp_Portal::shouldShowSearch($Notifications, $data)) {
            $formTpl = $data->listFilter->renderHtml();
            $formTpl->removeBlocks();
            $formTpl->removePlaces();
            $tpl->append($formTpl, 'ListFilter');
        }
        
        // Попълваме долния страньор
        $tpl->append($Notifications->renderListPager($data), 'PortalPagerBottom');
        
        if (!empty($data->isPartnerView)) {
            $tpl->append($this->renderPartnerList($data), 'PortalTable');
        } else {
            // Попълваме таблицата с редовете без инструменти за отделните редове
            Mode::push('hideToolbar', true);
            $tpl->append($Notifications->renderListTable($data), 'PortalTable');
            Mode::pop('hideToolbar');
        }
        jquery_Jquery::runAfterAjax($tpl, 'getContextMenuFromAjax');
        
        return $tpl;
    }
    
    
    /**
     * Дали блокът се показва на партньор със съвременната тема
     *
     * @return bool
     */
    protected function isPartnerView()
    {
        return Mode::is('renderNotificationsInExternalWrapper')
            && cms_ExternalWrapper::isPartnerPortalV2(cls::get('colab_Notifications'));
    }
    
    
    /**
     * Рендира известията на партньора: първо новите, после прочетените
     *
     * @param stdClass $data
     *
     * @return core_ET
     */
    protected function renderPartnerList($data)
    {
        if (empty($data->recs)) {
            $searchField = cls::get('bgerp_Notifications')->searchInputField;
            $isSearch = (string) Request::get($searchField, 'varchar') !== '';
            $msg = $isSearch ? tr('Няма намерени новини||No notifications found') : tr('Няма новини||No notifications');
            
            return new core_ET("<div class='partner-news-empty'>[#1#]</div>", $msg);
        }
        
        $groups = array('new' => new core_ET(), 'old' => new core_ET());
        $cnt = array('new' => 0, 'old' => 0);
        foreach ($data->recs as $id => $rec) {
            $group = (($rec->state ?? null) == 'active') ? 'new' : 'old';
            $time = dt::mysql2verbal($rec->modifiedOn ?? null, 'smartTime');
            $groups[$group]->append(new core_ET("<div class='partner-news-row partner-news-{$group}'>[#1#]<span class='partner-news-time'>[#2#]</span></div>", $data->rows[$id]->msg ?? '', $time));
            $cnt[$group]++;
        }
        
        $tpl = new core_ET("<div class='partner-news'>[#LIST#]</div>");
        if ($cnt['new']) {
            $tpl->append("<h3>" . tr('Нови||New') . '</h3>', 'LIST');
            $tpl->append($groups['new'], 'LIST');
        }
        if ($cnt['old']) {
            // Без нови известия заглавието остава само като място за търсенето
            if ($cnt['new'] || bgerp_Portal::shouldShowSearch(cls::get('bgerp_Notifications'), $data)) {
                $tpl->append("<h3>" . tr('По-ранни||Earlier') . '</h3>', 'LIST');
            }
            $tpl->append($groups['old'], 'LIST');
        }
        
        return $tpl;
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param bgerp_drivers_Recently $Driver
     *                                         $Driver
     * @param embed_Manager          $Embedder
     * @param stdClass               $data
     */
    protected static function on_AfterPrepareEditForm($Driver, embed_Manager $Embedder, &$data)
    {
        $data->form->setDefault('perPage', 20);
    }
    
    
    /**
     * Връща заглавието за таба на съответния блок
     *
     * @param stdClass $dRec
     *
     * @return string
     */
    public function getBlockTabName($dRec)
    {
        return tr('Известия');
    }
    
    
    /**
     * Името на стойността за кеша
     *
     * @param integer $userId
     *
     * @return string
     */
    public function getCacheTypeName($userId = null)
    {
        if (!isset($userId)) {
            $userId = core_Users::getCurrent();
        }
        
        return 'Portal_Notifications_' . $userId;
    }
    
    
    /**
     * Помощна функция за вземане на ключа за кеша
     *
     * @param stdClass $dRec
     * @param null|integer $userId
     *
     * @return string
     */
    public function getCacheKey($dRec, $userId = null)
    {
        if (!isset($userId)) {
            $userId = core_Users::getCurrent();
        }

        $cArr = bgerp_Portal::getPortalCacheKey($dRec, $userId);
        $cArr[] = (int) bgerp_Notifications::haveRightFor('list', null, $userId);
        $cArr[] = (int) $this->isPartnerView();
        
        $pageVar = $this->getPageVar($dRec->originIdCalc);
        $pageVarVal = Request::get($pageVar);
        $pageVarVal = isset($pageVarVal) ? $pageVarVal : 1;
        $cArr[] = $pageVarVal;
        
        $Notifications = cls::get('bgerp_Notifications');
        $cArr[] = bgerp_Portal::getSearchCacheKey($Notifications, $dRec->originIdCalc);
        
        $cArr[] = bgerp_Notifications::getUserVersion($userId);

        // Скорошните известия стоят най-отгоре - кешът се сменя, когато някое излезе от този период
        $modifiedBefore = dt::subtractSecs($this->showOpenTopTime);
        $query = bgerp_Notifications::getQuery();
        $query->where("#userId = {$userId}");
        $query->where(array("#modifiedOn >= '[#1#]'", $modifiedBefore));
        $query->orWhere(array("#lastTime >= '[#1#]'", $modifiedBefore));
        $query->show('id');
        $recentArr = array();
        while ($rec = $query->fetch()) {
            $recentArr[] = $rec->id;
        }
        sort($recentArr);
        $cArr[] = implode(',', $recentArr);
        
        return md5(implode('|', $cArr));
    }
    
    
    /**
     * Помощна функция за вземане на името за страниране
     *
     * @param integer $oIdCalc
     * @return string
     */
    protected function getPageVar($oIdCalc)
    {
        return 'P_' . get_called_class() . '_' . $oIdCalc;
    }
}
