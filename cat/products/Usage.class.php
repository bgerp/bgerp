<?php


/**
 * Помощен детайл подготвящ и обединяващ заедно детайлите за изпозлванията на артикула в документа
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
class cat_products_Usage extends core_Manager
{
    /**
     * Колко да са на страница заданията
     */
    public $listJobsPerPage = 10;
    
    
    /**
     * Колко да са на страница другите документи
     */
    public $listOtherDocumentsPerPage = 10;


    /**
     * До колко записа да се разлиства през пейджъра на другите документи - над това само линк към пълния филтриран списък
     */
    public $maxOtherDocumentsForPaging = 500;


    /**
     * Подготвя ценовата информация за артикула
     */
    public function prepareUsage($data)
    {
        $masterRec = $data->masterData->rec;
        $data->isPublic = ($masterRec->isPublic == 'yes');
        $tabParam = $data->masterData->tabTopParam;
        $prepareTab = Request::get($tabParam);

        $data->jobData = clone $data;
        $data->jobData->Jobs = cls::get('planning_Jobs');
        $this->prepareJobs($data->jobData);

        // Само брой задачи — нужен за tab логиката, без да се зареждат всичките редове
        $countTasks = haveRole('ceo,planning,jobSee') ? $this->countTaskDocuments($data->masterId) : 0;

        // Промяна на таба взависимост дали артикула е стандартен или не
        if ($data->isPublic === true) {
            if ((($masterRec->state == 'template') || (($data->jobData->notManifacturable ?? false) === true)) && !countR($data->jobData->rows) && !$countTasks) {

                return;
            }
            if (!haveRole('ceo,planning,jobSee')) {

                return;
            }

            if($data->masterData->rec->innerClass == planning_interface_StepProductDriver::getClassId() && !$countTasks){

                return;
            }
            $data->Tab = 'top';
            $data->TabCaption = $countTasks ? 'Документи' : 'Задания';

            if (!$prepareTab || $prepareTab != 'Usage') {

                return;
            }
        } else {
            $data->Tab = 'top';
            $data->TabCaption = 'Документи';
            $data->Order = 2;
            if ($prepareTab && $prepareTab != 'Usage') {

                return;
            }
        }

        // Пълното зареждане на задачите — само когато табът реално се рендира
        if (haveRole('ceo,planning,jobSee')) {
            $data->taskData = clone $data;
            $data->taskData->_useMasterField = 'productId';
            $this->prepareDocuments('planning_Tasks', 'planning_ProductionTaskProducts', $data->taskData);
        }

        // Ако артикула е нестандартен тогава се показват и документите, в които се използват
        if ($data->isPublic === false) {
            $data->saleData = clone $data;
            $this->prepareDocuments('sales_Sales', 'sales_SalesDetails', $data->saleData);

            $data->purData = clone $data;
            $this->prepareDocuments('purchase_Purchases', 'purchase_PurchasesDetails', $data->purData);

            $data->quoteData = clone $data;
            $this->prepareDocuments('sales_Quotations', 'sales_QuotationsDetails', $data->quoteData);

            $data->purQuoteData = clone $data;
            $this->prepareDocuments('purchase_Quotations', 'purchase_QuotationDetails', $data->purQuoteData);
        }
    }
    
    
    /**
     * Рендира ценовата информация за артикула
     */
    public function renderUsage($data)
    {
        $tpl = new core_ET('');
        $tpl->append($this->renderJobs($data->jobData));
        
        if ($data->isPublic === false && !empty($data->saleData)) {
            $renderEvenIfEmpty = (($data->jobData->notManifacturable ?? null) === true);
            $tpl->append($this->renderDocuments($data->saleData, $renderEvenIfEmpty));
            $tpl->append($this->renderDocuments($data->purData));
            $tpl->append($this->renderDocuments($data->quoteData));
            $tpl->append($this->renderDocuments($data->purQuoteData));
        }
        if (!empty($data->taskData)) {

            // Търсене по име, а не филтър по productId - артикулът може да не е реализиран като етап,
            // а само избран в детайл на операцията (planning_ProductionTaskProducts)
            $taskFilterUrl = array('planning_Tasks', 'list', 'search' => $data->masterData->rec->name, 'state' => 'all', 'ret_url' => true);
            $tpl->append($this->renderDocuments($data->taskData, false, $taskFilterUrl));
        }

        return $tpl;
    }
    
    
    /**
     * Бърза проверка дали за артикула има поне една задача (без да зарежда всички редове)
     *
     * @param int $masterId
     * @return int
     */
    private function countTaskDocuments($masterId)
    {
        $Detail = cls::get('planning_ProductionTaskProducts');
        $dQuery = $Detail->getQuery();
        $dQuery->EXT('stateMaster', 'planning_Tasks', "externalName=state,externalKey={$Detail->masterKey}");
        $dQuery->where("#productId = {$masterId} AND #stateMaster != 'rejected'");
        $dQuery->show($Detail->masterKey);
        $dQuery->limit(1);
        $ids = arr::extractValuesFromArray($dQuery->fetchAll(), $Detail->masterKey);

        if (countR($ids)) {

            return 1;
        }

        $query2 = cls::get('planning_Tasks')->getQuery();
        $query2->where("#productId = {$masterId} AND #state != 'rejected'");
        $query2->limit(1);

        return countR($query2->fetchAll());
    }


    /**
     * Подготовка на използвания в документ
     *
     * @param mixed    $Document       - Документ
     * @param mixed    $DocumentDetail - Детайл на документ
     * @param stdClass $data           - Данни
     */
    private function prepareDocuments($Document, $DocumentDetail, &$data)
    {
        $data->Document = clone cls::get($Document);
        $data->Document->FNC('title', 'varchar', 'tdClass=leftCol,forceField');

        $Detail = cls::get($DocumentDetail);
        $data->recs = $data->rows = array();
        
        // Извличане на документите в чиито детайл се среща
        $dQuery = $Detail->getQuery();
        $dQuery->EXT('stateMaster', $Document, "externalName=state,externalKey={$Detail->masterKey}");
        $dQuery->where("#productId = {$data->masterId} AND #stateMaster != 'rejected'");
        $dQuery->show($Detail->masterKey);

        $ids = arr::extractValuesFromArray($dQuery->fetchAll(), $Detail->masterKey);

        if($data->_useMasterField ?? null){
            $query2 = $data->Document->getQuery();
            $query2->where("#{$data->_useMasterField} = {$data->masterId} AND #state != 'rejected'");
            $ids += arr::extractValuesFromArray($query2->fetchAll(), 'id');
        }

        $data->Pager = cls::get('core_Pager', array('itemsPerPage' => $this->listOtherDocumentsPerPage));
        $data->Pager->setPageVar('cat_Products', $data->masterId, $Document);

        // Общият брой вече е известен от намерените id-та - не е нужна отделна COUNT/пълна заявка.
        // Пейджърът се разлиства само до maxOtherDocumentsForPaging - над това се показва линк към пълния филтриран списък
        $data->totalCount = countR($ids);
        $data->Pager->itemsCount = min($data->totalCount, $this->maxOtherDocumentsForPaging);
        $data->Pager->calc();

        if ($data->Pager->itemsCount) {

            // Ограничаване на заявката - тегли се само текущата страница
            $query = $data->Document->getQuery();
            $query->XPR('orderByState', 'int', "(CASE #state WHEN 'active' THEN 1 WHEN 'closed' THEN 2  WHEN 'pending' THEN '3' ELSE 4 END)");
            $query->orderBy('#orderByState=ASC,#id=DESC');
            $query->in('id', $ids);
            // Броят е по диапазона на пейджъра, а не по itemsPerPage - при неточното страниране
            // последната страница поема остатъка и е по-дълга от една страница
            $query->limit($data->Pager->getRangeLength());
            $query->startFrom($data->Pager->rangeStart);

            $fields = $data->Document->selectFields();
            $fields['-list'] = true;

            while ($dRec = $query->fetch()) {
                $data->recs[$dRec->id] = $dRec;
                $row = $data->Document->recToVerbal($dRec, $fields);
                $row->title = $data->Document->getHyperlink($dRec->id, true);
                $row->created = "{$row->createdOn} " . tr('от||by') . " {$row->createdBy}";
                $data->rows[$dRec->id] = $row;
            }
        }
    }
    
    
    /**
     * Рендира таблицата с документите
     *
     * @param stdClass $data
     * @param bool     $evenIfEmpty
     * @param array|null $filterUrl - url към пълния филтриран списък, показван като линк при много резултати
     *
     * @return void|core_ET
     */
    private function renderDocuments($data, $evenIfEmpty = false, $filterUrl = null)
    {
        if (!countR($data->rows) && $evenIfEmpty === false) {

            return;
        }

        $tpl = getTplFromFile('crm/tpl/ContragentDetail.shtml');
        $tpl->replace("style='margin-top:10px'", 'STYLE');

        // Котва - за да не скача страницата в началото при кликане по пейджъра.
        // Включва containerId на мастъра, защото в една нишка може да има няколко артикула
        $anchorId = 'usage_' . get_class($data->Document) . '_' . $data->masterData->rec->containerId;
        $tpl->append("<span id='{$anchorId}'></span>", 'title');

        $title = tr($data->Document->title);
        $tpl->append($title, 'title');

        $data->listFields = arr::make("title={$data->Document->singleTitle},folderId=Папка,created=Създадено");
        $data->listTableMvc = clone $data->Document;
        if ($data->Document instanceof planning_Tasks) {
            // planning_Tasks няма поле "вальор" - вместо това показваме заданието му
            arr::placeInAssocArray($data->listFields, array('originId' => 'Задание'), null, 'title');
            $data->listTableMvc->setField('originId', 'tdClass=leftCol standart-field');
        } else {
            $dateArr = ($data->Document instanceof sales_Quotations) ? array('date' => 'Дата') : array('valior' => 'Вальор');
            arr::placeInAssocArray($data->listFields, $dateArr, null, 'title');
        }

        $data->Document->invoke('BeforeRenderListTable', array($tpl, &$data));

        $data->Document->setFieldType('title', 'varchar');
        $titleTdClass = 'leftCell';
        if ($data->Document instanceof sales_Sales) {
            $titleTdClass .= ' standart-field';
        }
        $data->Document->setField('title', array('tdClass' => $titleTdClass));

        $table = cls::get('core_TableView', array('mvc' => $data->Document));
        $details = $table->get($data->rows, $data->listFields);

        $tpl->append($details, 'content');
        if (isset($data->Pager)) {
            $data->Pager->addToUrl = array('#' => $anchorId);
            $tpl->append($data->Pager->getHtml(), 'content');
        }

        // При много резултати (над разлистваните от пейджъра) - допълнителен линк към пълния филтриран списък
        if (isset($filterUrl) && ($data->totalCount > $data->Pager->itemsCount)) {
            $filterLink = ht::createLink(tr('Виж всички||View all') . " ({$data->totalCount})", $filterUrl);
            $tpl->append("<div style='margin-top:5px'>{$filterLink}</div>", 'content');
        }

        $tpl->removePlaces();
        $tpl->removeBlocks();

        return $tpl;
    }
    
    
    /**
     * Рендиране на заданията към артикул
     *
     * @param stdClass $data
     *
     * @return core_ET $tpl - шаблон на детайла
     */
    private function renderJobs($data)
    {
        if (($data->hide ?? null) === true) return;

        $tpl = getTplFromFile('crm/tpl/ContragentDetail.shtml');

        // Котва - за да не скача страницата в началото при кликане по пейджъра.
        // Включва containerId на мастъра, защото в една нишка може да има няколко артикула
        $anchorId = 'usage_' . get_class($data->Jobs) . '_' . $data->masterData->rec->containerId;
        $tpl->append("<span id='{$anchorId}'></span>", 'title');

        $title = tr('Задание');
        $tpl->append($title, 'title');

        $addBtns = '';
        if (isset($data->addUrls)) {
            // Линкове с вид на бутон, за да могат да се отварят в нов таб
            $btnAttr = Mode::is('screenMode', 'narrow') ? 'class=button' : 'ef_icon=img/16/add.png,class=button';
            if (isset($data->addUrls['manifacture'])) {
                $addBtns .= ht::createLink('Производство', $data->addUrls['manifacture'], false, "{$btnAttr},title=Добавяне на ново задание за производство");
            }

            if (isset($data->addUrls['disassembly'])) {
                $addBtns .= ht::createLink('Разпад', $data->addUrls['disassembly'], false, "{$btnAttr},title=Добавяне на ново задание за разпад");
            }
        }
        
        $listFields = arr::make('title=Задание,type=Вид,productId=Артикул,dueDate=Падеж,dealId=Сделка,packQuantity=Планирано,quantityProduced=Заскладено,packagingId=Мярка');
        $listFields = core_TableView::filterEmptyColumns($data->rows, $listFields, 'dealId');
        $data->listFields = $listFields;
        $data->Jobs->invoke('BeforeRenderListTable', array($tpl, &$data));
        
        $listTableMvc = clone $data->Jobs;
        $listTableMvc->FLD('title', 'varchar', 'tdClass=leftCell');
        $listTableMvc->FNC('dealId', 'varchar');
        
        $table = cls::get('core_TableView', array('mvc' => $listTableMvc));
        $details = $table->get($data->rows, $data->listFields);
        
        // Ако артикула не е производим, показваме в детайла
        if (($data->notManifacturable ?? null) === true) {
            $tpl->append(" <span class='red small'>(" . tr('Артикулът не е производим и не е едновременно вложим и складируем') . ')</span>', 'title');
            $tpl->append('state-rejected', 'TAB_STATE');
        }
        
        $tpl->append($addBtns, 'content');
        $tpl->append($details, 'content');
        if (isset($data->Pager)) {
            $data->Pager->addToUrl = array('#' => $anchorId);
            $tpl->append($data->Pager->getHtml(), 'content');
        }

        $tpl->removePlaces();
        $tpl->removeBlocks();
        
        return $tpl;
    }
    
    
    /**
     * Подготовка на заданията за артикула
     *
     * @param stdClass $data
     */
    private function prepareJobs(&$data)
    {
        if($data->masterData->rec->innerClass == planning_interface_StepProductDriver::getClassId()){
            $data->hide = true;
            return;
        }

        $masterRec = $data->masterData->rec;
        $data->rows = $data->recs = array();
        
        $fields = $data->Jobs->selectFields();
        $fields['__isDetail'] = $fields['-list'] = true;
        
        $data->Pager = cls::get('core_Pager', array('itemsPerPage' => $this->listJobsPerPage));
        $data->Pager->setPageVar('cat_Products', $data->masterId, 'planning_Jobs');
        
        // Намираме неоттеглените задания
        $query = $data->Jobs->getQuery();
        $query->where("#productId = {$data->masterId}");
        $query->where("#state != 'rejected'");
        $query->orderBy('#id=DESC');
        
        while ($rec = $query->fetch()) {
            $data->recs[$rec->id] = $rec;
        }
        
        if($Driver = cat_Products::getDriver($masterRec)){
            $data->recs += $Driver->getLinkedJobRecs($masterRec->id);
        }
        $data->Pager->itemsCount = countR($data->recs);
        
        foreach ($data->recs as $id => $rec){
            if ($data->Pager->isOnPage()) {
                $data->rows[$id] = $data->Jobs->recToVerbal($rec, $fields);
                $data->rows[$id]->dealId = $data->rows[$id]->sourceId ?? null;
            }
        }
        
        $canManifacture = ($masterRec->canManifacture == 'yes');
        $canDisassemble = ($masterRec->canConvert == 'yes' && $masterRec->canStore == 'yes');

        if ((!$canManifacture && !$canDisassemble) || $masterRec->generic == 'yes') {
            $data->notManifacturable = true;
        }
        
        if (!haveRole('ceo,planning,jobSee') || (($data->notManifacturable ?? false) === true && !countR($data->rows)) || $masterRec->state == 'template' || $masterRec->brState == 'template') {
            $data->hide = true;
            
            return;
        }

        // Проверяваме можем ли да добавяме нови задания
        foreach (array('manifacture' => $canManifacture, 'disassembly' => $canDisassemble) as $jobType => $isAllowed) {
            $jobRec = (object) array('productId' => $data->masterId, 'type' => $jobType);

            if (!$data->Jobs->haveRightFor('add', $jobRec)) {
                continue;
            }

            $data->addUrls[$jobType] = array('planning_Jobs', 'add', 'productId' => $data->masterId, 'type' => $jobType, 'foreignId' => $masterRec->containerId, 'ret_url' => true);
            if($Driver = cat_Products::getDriver($data->masterId)) {
                $productionData = $Driver->getProductionData($data->masterId);
                if(isset($productionData['centerId'])){
                    $data->addUrls[$jobType]['folderId'] = planning_Centers::fetchField($productionData['centerId'], 'folderId');
                }
            }
        }
    }
}
