<?php


/**
 * Плъгин за показване на кода в бизнес документите
 *
 * @category  bgerp
 * @package   bgerp
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class cat_plg_ShowCodes extends core_Plugin
{
    /**
     * След дефиниране на полетата на модела
     *
     * @param core_Mvc $mvc
     */
    public static function on_AfterDescription(core_Mvc $mvc)
    {
        setPartIfNot($mvc, 'showCodeColumn', false);
        setPartIfNot($mvc, 'productFld', 'productId');
        setPartIfNot($mvc, 'showReffCode', false);
    }


    /**
     * Извиква се преди подготовката на колоните
     */
    public static function on_BeforePrepareListFields($mvc, &$res, $data)
    {
        $data->showReffCode = $mvc->showReffCode;
        $data->showCodeColumn = $mvc->showCodeColumn;
    }


    public static function getReffListId($mvc, $contragentClassId, $contragentId, $threadId)
    {
        $firstDocument = doc_Threads::getFirstDocument($threadId);
        if ($firstDocument) {
            $listSysId = ($firstDocument->isInstanceOf('sales_Sales')) ? 'salesList' : 'purchaseList';
        } else {
            $listSysId = ($mvc instanceof sales_SalesDetails) ? 'salesList' : 'purchaseList';
        }

        return cond_Parameters::getParameter($contragentClassId, $contragentId, $listSysId);
    }


    /**
     * Подредбата на детайла според мастъра - "Автоматично" се заменя с настройката по подразбиране
     *
     * @param core_Detail $mvc       - детайлът
     * @param stdClass    $masterRec - записът на мастъра
     * @return string|null
     */
    public static function getDetailOrderBy($mvc, $masterRec)
    {
        if (!isset($mvc->Master->detailOrderByField)) {

            return null;
        }

        $detailOrderBy = $masterRec->{$mvc->Master->detailOrderByField} ?? null;
        if ($detailOrderBy == 'auto') {
            $const = ($mvc instanceof deals_InvoiceDetail) ? 'ORDER_BY_DEFAULT_INVOICE_DOCS' : (($mvc instanceof deals_DealDetail) ? 'ORDER_BY_DEFAULT_DEAL_DOCS' : 'ORDER_BY_DEFAULT_STORE_DOCS');
            $detailOrderBy = doc_Setup::get($const);
        }

        return $detailOrderBy;
    }


    /**
     * Преди подготовка на полетата за показване в списъчния изглед
     */
    public static function on_AfterPrepareListRows($mvc, $data)
    {
        if (!countR($data->recs)) return;

        $masterRec = $data->masterData->rec;
        if ($data->showReffCode === true) {
            $listId = self::getReffListId($mvc, $masterRec->contragentClassId, $masterRec->contragentId, $masterRec->threadId);
        }
        
        foreach ($data->rows as $id => &$row) {
            $rec = $data->recs[$id];
            
            // Показване на вашия реф, ако има
            if (isset($listId)) {
                $row->reff = cat_Listings::getReffByProductId($listId, $rec->productId, $rec->packagingId);
            }
            
            $row->code = cat_Products::getVerbal($rec->{$mvc->productFld}, 'code');
        }

        if(isset($mvc->Master->detailOrderByField)){
            $sortRequest = Request::get('Sort');

            // Ако все пак се сортира по артикула от стрелките да се игнорира зададеното сортиране
            if(!empty($sortRequest) && in_array($sortRequest, array("{$mvc->productFld}|up", "{$mvc->productFld}|down"))) return;

            $detailOrderBy = self::getDetailOrderBy($mvc, $data->masterData->rec);

            if($detailOrderBy == 'code'){
                arr::sortObjects($data->rows, 'code', 'ASC', 'natural');
            } elseif($detailOrderBy == 'reff' && isset($listId)){

                // Ако е избрано филтриране по ваш номер и има ид на лист - филтрира се по него
                arr::sortObjects($data->rows, 'reff', 'ASC', 'natural');
            }
        }
    }
    
    
    /**
     * Преди рендиране на таблицата
     */
    public static function on_BeforeRenderListTable($mvc, &$tpl, $data)
    {
        if ($data->showCodeColumn === true) {
            arr::placeInAssocArray($data->listFields, array('code' => 'Код'), $mvc->productFld);
            $data->listTableMvc->FNC('code', 'varchar', 'tdClass=small-field morePadding nowrap');
        }
        
        if ($data->showReffCode === true) {
            $before = ($data->showCodeColumn === true) ? 'code' : 'productId';
            arr::placeInAssocArray($data->listFields, array('reff' => 'Ваш №'), $before);
            $data->listTableMvc->FNC('reff', 'varchar', 'tdClass=small-field morePadding nowrap');
        }
    }


    /**
     * Метод по подразбиране за извличане на детайлите в правилната подредба за бутоните напред/назад
     *
     * @param core_Detail $DetailMvc
     * @param array $res
     * @param int $detailId
     * @return void
     */
    public static function on_BeforeGetPrevAndNextDetailQuery($DetailMvc, &$res, $detailId)
    {
        // Извличане на записа и мастъра
        $masterId = $DetailMvc->fetchField($detailId, $DetailMvc->masterKey);
        $masterRec = $DetailMvc->Master->fetch($masterId);
        $dQuery = $DetailMvc->getQuery();
        $dQuery->where("#{$DetailMvc->masterKey} = {$masterId}");

        $res = array();

        // Ако в мастъра има посочено поле за сортиране на детайла
        if(isset($DetailMvc->Master->detailOrderByField)) {
            if($masterRec->{$DetailMvc->Master->detailOrderByField} == 'code'){
                if(isset($DetailMvc->productFieldName)){
                    $dRecs = array();

                    // Извличат се кодовете на артикулите, за да може да се сортира по тях
                    $cloneQuery = clone $dQuery;
                    $cloneQuery->EXT('code', 'cat_Products', "externalName=code,externalKey={$DetailMvc->productFieldName}");
                    $cloneQuery->XPR('codeCalc', 'varchar', "COALESCE(#code, CONCAT('Art', #{$DetailMvc->productFieldName}))");
                    while($dRec = $cloneQuery->fetch()){
                        $dRecs[] = array('id' => $dRec->id, 'code' => $dRec->codeCalc);
                    }
                    arr::sortObjects($dRecs, 'code', 'ASC', 'natural');
                    foreach ($dRecs as $dRec1){
                        $res[] = $dRec1['id'];
                    }
                }
            }

            // Иначе ще си се сортират по реда на създаване
            if(!countR($res)){
                if($DetailMvc->hasPlugin('doc_plg_DetailRevisions')){

                    // Редактираният ред си пази мястото, както и в таблицата
                    doc_plg_DetailRevisions::orderByRevisionGroup($dQuery);
                } else {
                    $dQuery->orderBy('id', 'ASC');
                }

                $res = array_values(arr::extractValuesFromArray($dQuery->fetchAll(), 'id'));
            }
        }
    }
}
