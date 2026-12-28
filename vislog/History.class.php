<?php


/**
 * Клас 'vislog_History' -
 *
 *
 * @category  vendors
 * @package   vislog
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2012 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @todo:     Да се документира този клас
 */
class vislog_History extends core_Manager
{
    /**
     * Страница от менюто
     */
    public $pageMenu = 'Система';
    
    
    /**
     * Заглавие
     */
    public $title = 'История на хитовете';
    
    
    /**
     * Брой записи на страница
     */
    public $listItemsPerPage = 40;
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'Countries=drdata_Countries,IpToCountry=drdata_IpToCountry,plg_Created,vislog_Wrapper,HistoryResources=vislog_HistoryResources,plg_RefreshRows';
    
    
    /**
     * На колко време да обновява списъка на екрана
     */
    public $refreshRowsTime = 60000;
    
    
    /**
     * Кой  може да пише?
     */
    public $canWrite = 'no_one';
    
    
    /**
     * Кой може да чете?
     */
    public $canRead = 'cms, ceo, admin';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo, admin, cms';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo, admin, cms';
    
    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('ip', 'ip', 'caption=Ip,tdClass=aright');
        $this->FLD('brid', 'varchar(8)', 'caption=Браузър');
        
        $this->FLD('HistoryResourceId', 'key(mvc=vislog_HistoryResources,select=query,allowEmpty)', 'caption=Ресурс');
        $this->FLD('domainId', 'key(mvc=cms_Domains, select=titleExt,allowEmpty)', 'caption=Домейн,notNull,autoFilter');

        $this->setDbIndex('ip');
        $this->setDbIndex('createdOn');
        $this->setDbIndex('HistoryResourceId');
        $this->setDbIndex('brid');
    }
    

    /**
     * Добавя нов запис в лога
     *
     * @param string $query
     * @param bool   $returnCnt
     */
    public static function add($query, $returnCnt = false)
    {
        // Да не се логва при OPTIONS заявки
        if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {

            return ;
        }

        vislog_Adwords::add();
        
        $rec = new stdClass();
        
        $rec->query = $query;
        
        $History = cls::get('vislog_History');

        $rec->domainId = cms_Domains::getPublicDomain('id');

        $History->save($rec);
        
        if ($returnCnt) {
            if (!empty($rec->id)) {
                
                // Преброяваме и връщаме броя посещения на ресурса
                $historyQuery = $History->getQuery();
                $historyQuery->where("#HistoryResourceId = {$rec->HistoryResourceId}");
                
                return $historyQuery->count();
            }
        } else {
            
            return $rec->id ?? null;
        }
    }
    
    
    /**
     * Извиква се след подготовката на toolbar-а за табличния изглед
     * Форма за търсене по дадена ключова дума
     */
    public static function on_AfterPrepareListFilter($mvc, &$res, $data)
    {
        $data->listFilter->setField('domainId', 'placeholderType=all');
        $data->listFilter->showFields = 'ip, brid,domainId';  //, HistoryResourceId';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->input($data->listFilter->showFields, 'silent');
        
        $domainsCnt = cms_Domains::count();

        // Ако е ясен домейна, махаме колонката
        if(($data->listFilter->rec->domainId ?? null) || $domainsCnt == 1) {
            unset($data->listFields['domainId']);
        }

        if($domainsCnt == 1) {
            $data->listFilter->showFields = 'ip, brid';  //, HistoryResourceId';
        }
        
        if ($ip = ($data->listFilter->rec->ip ?? null)) {
            $ip = str_replace('*', '%', $ip);
            $data->query->where(array("#ip LIKE '[#1#]'", $ip));
        }
        
        if ($brid = ($data->listFilter->rec->brid ?? null)) {
            $data->query->where(array("#brid LIKE '[#1#]'", $brid));
        }

        if ($domainId = ($data->listFilter->rec->domainId ?? null)) {
            $data->query->where(array("#domainId = '[#1#]'", $domainId));
        }

        if ($HistoryResourceId = ($data->listFilter->rec->HistoryResourceId ?? null)) {
            // $data->query->where("#HistoryResourceId = {$HistoryResourceId}");
        }
        
        if (!$ip && !$brid && !$domainId) {
            // Без филтър: последните записи по първичния ключ, без сортиране и броене на цялата таблица
            $data->query->orderBy('#id=DESC');
            $data->query->useCacheForPager = true;
        } else {
            $data->query->orderBy('#createdOn=DESC');
        }
    }
    
    
    /**
     * Извиква се преди вкарване на запис в таблицата на модела
     */
    public static function on_BeforeSave($mvc, $id, &$rec)
    {
        // Поставяме IP ако липсва
        if (empty($rec->ip)) {
            $rec->ip = type_Ip::getRealIp();
        }
        
        if (empty($rec->brid)) {
            $rec->brid = log_Browsers::getBrid();
        }
        
        // Съкращаваме заявката, ако е необходимо
        if (strlen($rec->query) > 255) {
            $i = 0;
            $q = '';
            
            while (strlen($q) <= 255) {
                $q .= mb_substr($rec->query, $i++, 1);
            }
            $rec->query = $q;
        }

        // Ако има вече записан ресурс със същия хеш - връща се той
        $queryHash = md5($rec->query);
        $rec->HistoryResourceId = $mvc->HistoryResources->fetchField(array("#queryHash = '[#1#]'", $queryHash), 'id');

        // Ако няма добавя се нов
        if (empty($rec->HistoryResourceId)) {
            $sRec = new stdClass();
            $sRec->query = $rec->query;
            $rec->HistoryResourceId = $mvc->HistoryResources->save($sRec);
        }
        
        // Ако имаме такъв запис в последните 5 минути - връщаме FALSE, за да не продължи обработката
        $conf = core_Packs::getConfig('vislog');
        $last5 = dt::addSecs(0 - $conf->VISLOG_ALLOW_SAME_IP);
        if ($mvc->fetch(array("#ip = '[#1#]' AND #HistoryResourceId = {$rec->HistoryResourceId} AND #createdOn > '{$last5}'", $rec->ip))) {
            
            return false;
        }
        
        // Записваме данните за Referer-а
        $Referer = cls::get('vislog_Referer');
        $Referer->add($rec->HistoryResourceId);
    }
    
    
    /**
     * Извиква се след конвертирането на реда ($rec) към вербални стойности ($row)
     */
    public static function on_AfterRecToVerbal($mvc, $row, $rec)
    {
        $row->ip = type_Ip::decorateIp($rec->ip, $rec->createdOn, true);
        
        $ref = type_Varchar::escape(vislog_Referer::getReferer($rec->ip, $rec->createdOn));
        
        if ($ref) {
            $row->HistoryResourceId .= "<br><span style='font-size:0.6em;'>{$ref}</span>";
        }
        
        $row->brid = log_Browsers::getLink($rec->brid);
    }
}
