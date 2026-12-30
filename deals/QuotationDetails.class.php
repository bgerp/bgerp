<?php


/**
 * Мениджър за "Детайли на офертите"
 *
 *
 * @category  bgerp
 * @package   deals
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.11
 */
class deals_QuotationDetails extends doc_Detail
{
    /**
     * Заглавие в единствено число
     *
     * @var string
     */
    public $singleTitle = 'Артикул';


    /**
     * Мастър ключ към дъските
     */
    public $masterKey = 'quotationId';


    /**
     * При колко линка в тулбара на реда да не се показва дропдауна
     *
     * @param int
     */
    public $rowToolsMinLinksToShow = 2;


    /**
     * Кои полета да се извличат при изтриване
     */
    public $fetchFieldsBeforeDelete = 'quotationId';


    /**
     * Полета, които при клониране да не са попълнени
     *
     * @see plg_Clone
     */
    public $fieldsNotToClone = 'price,packPrice,tolerance,term,weight,quantityInPack';


    /**
     * Кой може да променя?
     */
    public $canList = 'no_one';


    /**
     * Полета свързани с цени
     */
    public $priceFields = 'packPrice,discount,amount,vatPackPrice';


    /**
     * Помощен масив за мапиране на полета изпозлвани в deals_Helper
     */
    public $map = array('valior' => 'date');


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'productId, packagingId, quantityInPack, packQuantity=К-во, packPrice, discount=Отст., tolerance, term, weight,optional, amount, discAmount,quantity';


    /**
     * Кой може да маркира за изтриване всички редове
     */
    public $addDeleteSelectRows = false;


    /**
     * Добавяне на нужните полета
     */
    protected function addDetailFields($mvc)
    {
        $mvc->FLD('productId', 'key2(mvc=cat_Products,select=name,selectSourceArr=cat_Products::getProductOptions,allowEmpty,maxSuggestions=100,forceAjax,forceOpen)', 'class=w100,caption=Артикул,notNull,mandatory,silent,removeAndRefreshForm=packPrice|discount|packagingId');

        $mvc->FLD('packagingId', 'key(mvc=cat_UoM, select=shortName)', 'caption=Мярка,mandatory', 'tdClass=small-field nowrap,smartCenter,input=hidden');
        $mvc->FNC('packQuantity', 'double(Min=0)', 'caption=Количество,input=input,smartCenter');
        $mvc->FLD('quantityInPack', 'double(smartRound)', 'input=none');
        $mvc->FNC('packPrice', 'double(minDecimals=2)', 'caption=Цена,input,smartCenter');
        $mvc->FNC('vatPackPrice', 'double(minDecimals=2)', 'caption=Цена с ддс,smartCenter');
        $mvc->FLD('quantity', 'double(Min=0)', 'caption=Количество,input=none');
        $mvc->FLD('price', 'double(minDecimals=2,maxDecimals=4)', 'caption=Ед. цена, input=none');
        $mvc->FLD('discount', 'percent(smartRound,min=0,max=1,suggestions=5 %|10 %|15 %|20 %|25 %|30 %)', 'caption=Отстъпка,smartCenter');
        $mvc->FLD('tolerance', 'percent(min=0,max=1,decimals=0,warningMax=0.1)', 'caption=Толеранс,input=none');
        $mvc->FLD('term', 'time(uom=days,suggestions=1 ден|5 дни|7 дни|10 дни|15 дни|20 дни|30 дни)', 'caption=Срок,input=none');
        $mvc->FLD('weight', 'cat_type_Weight', 'input=none,caption=Тегло');
        $mvc->FLD('vatPercent', 'percent(min=0,max=1,decimals=2)', 'caption=ДДС,input=none');
        $mvc->FLD('optional', 'enum(no=Не,yes=Да)', 'caption=Опционален,maxRadio=2,columns=2,input=hidden,silent,notNull,value=no');
        $mvc->FLD('showMode', 'enum(auto=По подразбиране,detailed=Разширен,short=Съкратен)', 'caption=Изглед,notNull,default=auto');
        $mvc->FLD('notes', 'richtext(rows=3,bucket=Notes)', 'caption=Забележки,formOrder=110001');
        $mvc->setField('packPrice', 'silent');
        $mvc->setFieldTypeParams('discount', array('warningMax' => deals_Setup::get('MAX_WARNING_DISCOUNT')));

        $mvc->setDbIndex('productId,quantity');
    }


    /**
     * @TODO описание
     *
     * След потготовка на формата за добавяне / редактиране.
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     *
     * @return bool|null
     */
    public static function on_AfterPrepareEditForm($mvc, $data)
    {
        $mvc->prepareDetailForm($data);
    }


    /**
     * Допълнителна подготовка на едит формата
     */
    protected function prepareDetailForm(&$data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        $masterRec = $data->masterRec;
        $form->setDefault('showMode', 'detailed');
        $vatExceptionId = cond_VatExceptions::getFromThreadId($masterRec->threadId);

        $form->setFieldTypeParams('productId', array('customerClass' => $masterRec->contragentClassId, 'customerId' => $masterRec->contragentId, 'hasProperties' => $this->metaProducts, 'hasnotProperties' => 'generic'));
        if (isset($rec->id)) {
            $data->form->setReadOnly('productId');
        }

        if (!empty($rec->packPrice)) {
            if (strtolower(Request::get('Act')) != 'createproduct') {
                $valior = !empty($masterRec->date) ? $masterRec->date : dt::today();
                $vat = cat_Products::getVat($rec->productId, $valior, $vatExceptionId);
            } else {
                $periodRec = acc_Periods::fetchByDate($masterRec->date);
                $vat = $periodRec->vatRate ?? null;
            }

            $rec->packPrice = deals_Helper::getDisplayPrice($rec->packPrice, $vat, $masterRec->currencyRate, $masterRec->chargeVat);
        }

        $form->fields['packPrice']->unit = '|*' . $masterRec->currencyId . ', ' .(($masterRec->chargeVat == 'yes') ? '|с ДДС|*' : '|без ДДС|*');

        if (($form->rec->price ?? null) && $masterRec->currencyRate) {
            if ($masterRec->chargeVat == 'yes') {
                ($rec->vatPercent) ? $vat = $rec->vatPercent : $vat = cat_Products::getVat($rec->productId, $masterRec->date, $vatExceptionId);
                $rec->price = $rec->price * (1 + $vat);
            }

            $rec->price = $rec->price / $masterRec->currencyRate;
        }

        if (empty($rec->id)) {
            $form->setDefault('discount', $this->fetchField("#quotationId = {$masterRec->id} AND #discount IS NOT NULL", 'discount'));
        }

        if (isset($rec->productId)) {
            if (cat_Products::getTolerance($rec->productId, 1)) {
                $form->setField('tolerance', 'input');
            }

            if (cat_Products::getDeliveryTime($rec->productId, 1)) {
                $form->setField('term', 'input');
            }
        }

        // Показваме документа, който е бил източник на мастъра
        if ($masterRec->originId || ($rec->originId ?? null)) {
            $oDocId = $rec->originId ?? null;

            if (!$oDocId) {
                $oDocId = $masterRec->originId;
            }

            if ($oDocId && !Mode::is('stopRenderOrigin')) {
                $document = doc_Containers::getDocument($oDocId);
                if ($document && cls::haveInterface('doc_DocumentIntf', $document->instance)) {
                    $className = '';

                    // Добавяме клас, за да може формата да застане до привюто на документа/файла
                    if (Mode::is('screenMode', 'wide')) {
                        $className = ' floatedElement ';
                        $form->class .= $className;
                    }

                    if ($document->haveRightFor('single')) {
                        $form->layout = $form->renderLayout();
                        $tpl = new ET("<div class='preview-holder {$className}'><div style='margin-top:20px; margin-bottom:-10px; padding:5px;'><b>" . tr('Източник') . "</b></div><div class='scrolling-holder'>[#DOCUMENT#]</div></div><div class='clearfix21'></div>");

                        $docHtml = $document->getInlineDocumentBody();
                        $tpl->append($docHtml, 'DOCUMENT');
                        $form->layout->append($tpl);
                    }
                }
            }
        }
    }


    /**
     * При инпут на формата
     */
    protected static function inputQuoteDetailsForm($mvc, $form)
    {
        $rec = &$form->rec;
        $masterRec = $mvc->Master->fetch($rec->{$mvc->masterKey});
        $vatExceptionId = cond_VatExceptions::getFromThreadId($masterRec->threadId);
        $vat = 0;

        if(isset($rec->productId)) {
            $vat = cat_Products::getVat($rec->productId, $masterRec->date, $vatExceptionId);
            $rec->vatPercent = $vat;
            $packs = cat_Products::getPacks($rec->productId, $rec->packagingId ?? null);
            $form->setOptions('packagingId', $packs);
            $form->setDefault('packagingId', key($packs));
            $form->setField('packagingId', 'input');
        }

        if ($form->isSubmitted()) {
            // Артикулът може още да не е създаден - при създаване на нов артикул от
            // документа (@see cat_plg_CreateProductFromDocument) 'productId' се попълва
            // чак след записа. Затова зависимите от него извиквания са пазени поотделно,
            // а изчисляването на цената трябва да се направи и без избран артикул.
            if (!isset($form->rec->packQuantity)) {
                $form->rec->defQuantity = true;
                $form->setDefault('packQuantity', ($rec->_moq ?? null) ? $rec->_moq : deals_Helper::getDefaultPackQuantity($rec->productId ?? null, $rec->packagingId ?? null));
                if (empty($rec->packQuantity)) {
                    if($rec->optional == 'yes'){
                        $form->setDefault('packQuantity', 1);
                    } else {
                        $form->setError('packQuantity', 'Не е въведено количество');
                    }
                }
            }

            // Ако артикула няма опаковка к-то в опаковка е 1, ако има и вече не е свързана към него е това каквото е било досега, ако още я има опаковката обновяваме к-то в опаковка
            $rec->quantityInPack = 1;
            if(isset($rec->productId)){
                $productInfo = cat_Products::getProductInfo($rec->productId);
                $rec->quantityInPack = (!empty($productInfo->packagings[$rec->packagingId])) ? $productInfo->packagings[$rec->packagingId]->quantity : 1;
            }
            $rec->quantity = $rec->packQuantity * $rec->quantityInPack;

            // Проверка дали к-то е под МКП
            if (isset($rec->productId) || !empty($rec->_moq)) {
                deals_Helper::isQuantityBellowMoq($form, $rec->productId ?? null, $rec->quantity, $rec->quantityInPack);
            }
            $price = null;
            if (!isset($rec->packPrice)) {
                $rec->price = null;
            } else {
                if (!$form->gotErrors()) {
                    $price = $rec->packPrice / $rec->quantityInPack;
                    $rec->packPrice = deals_Helper::getPurePrice($rec->packPrice, $vat, $masterRec->currencyRate, $masterRec->chargeVat);
                }
            }

            // Проверка на цената
            $msg = '';
            if (!deals_Helper::isPriceAllowed($price, $rec->quantity, false, $msg)) {
                $form->setError('packPrice,packQuantity', $msg);
            }

            if (!$form->gotErrors()) {
                if (isset($price)) {
                    $price = deals_Helper::getPurePrice($price, $vat, $masterRec->currencyRate, $masterRec->chargeVat);
                    $rec->price = $price;
                }
            }

            // При редакция, ако е променена опаковката слагаме предупреждение
            if (!empty($rec->id)) {
                $oldRec = $mvc->fetch($rec->id);
                if ($oldRec && $rec->packagingId != $oldRec->packagingId && !empty($rec->packPrice) && round($rec->packPrice, 4) == round($oldRec->packPrice, 4)) {
                    $form->setWarning('packPrice,packagingId', 'Опаковката е променена без да е променена цената|*.<br />|Сигурни ли сте, че зададената цена отговаря на  новата опаковка|*?');
                }
            }

            if (!$form->gotErrors()) {

                if (isset($masterRec->deliveryPlaceId)) {
                    if ($locationId = crm_Locations::fetchField(array("#title = '[#1#]' AND #contragentCls = '[#2#]' AND #contragentId = '[#3#]'", $masterRec->deliveryPlaceId ?? null, $masterRec->contragentClassId ?? null, $masterRec->contragentId ?? null), 'id')) {
                        $masterRec->deliveryPlaceId = $locationId;
                    }
                }

                if (!$form->gotErrors()&& $form->cmd == 'save_new_row') {
                    unset($rec->id);
                }
            }
        }
    }


    /**
     * Изчисляване на цена за опаковка на реда
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     */
    protected static function on_CalcPackPrice(core_Mvc $mvc, $rec)
    {
        if (!isset($rec->price) || empty($rec->quantityInPack)) {

            return;
        }

        $rec->packPrice = $rec->price * $rec->quantityInPack;
    }


    /**
     * Изчисляване на количеството на реда в брой опаковки
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     */
    protected static function on_CalcPackQuantity(core_Mvc $mvc, $rec)
    {
        if (empty($rec->quantity) || empty($rec->quantityInPack)) {

            return;
        }

        $rec->packQuantity = $rec->quantity / $rec->quantityInPack;
    }


    /**
     * Проверява дали има вариация на продукт
     */
    protected function checkUnique($recs, $productId, $id, $isOptional, $notes)
    {
        $other = array_values(array_filter($recs, function ($val) use ($productId, $id, $isOptional, $notes) {
            if ($val->optional == $isOptional && $val->productId == $productId && $val->id != $id && md5((string) $notes) == md5((string) $val->notes)) {

                return $val;
            }
        }));

        return countR($other);
    }


    /**
     * Преди подготвяне на едит формата
     */
    protected static function on_BeforePrepareEditForm($mvc, &$res, $data)
    {
        if ($optional = Request::get('optional')) {
            $prepend = ($optional == 'no') ? 'задължителен' : 'опционален';
            $mvc->singleTitle = "|{$prepend}|* |{$mvc->singleTitle}|*";
        }
    }


    /**
     * Групираме резултатите спрямо продукта
     *
     * @var stdClass $data
     */
    protected function groupResultData(&$data)
    {
        $newRows = array();
        $error = '';

        // Подготвяме бутоните за добавяне на нов артикул. В запазен изглед (doc_View) и при печат ги няма.
        $showBtns = !Mode::isReadOnly();
        if ($showBtns && $this->haveRightFor('add', (object) array('quotationId' => $data->masterId))) {
            $data->addNotOptionalBtn = ht::createBtn('Артикул', array($this, 'add', 'quotationId' => $data->masterId, 'optional' => 'no', 'ret_url' => true), false, false, "{$error} ef_icon = img/16/shopping.png, title=Добавяне на артикул към офертата");
            $data->addOptionalBtn = ht::createBtn('Опционален артикул', array($this, 'add', 'quotationId' => $data->masterId, 'optional' => 'yes', 'ret_url' => true), false, false, "{$error} ef_icon = img/16/shopping.png, title=Добавяне на опционален артикул към офертата");

            if ($this->haveRightFor('createProduct', (object) array('quotationId' => $data->masterId))) {
                $data->addNewProductBtn = ht::createBtn('Създаване', array($this, 'CreateProduct', 'quotationId' => $data->masterId, 'optional' => 'no', 'ret_url' => true), false, false, 'id=btnNewProduct,title=Създаване на нов нестандартен артикул,ef_icon = img/16/bag-new.png,order=12');
                $data->addNewProductOptionalBtn = ht::createBtn('Създаване', array($this, 'CreateProduct', 'quotationId' => $data->masterId, 'optional' => 'yes', 'ret_url' => true), false, false, 'id=btnNewProduct,title=Създаване на нов нестандартен артикул,ef_icon = img/16/bag-new.png,order=12');
            }
        }

        if ($showBtns && $this->haveRightFor('import', (object) array("quotationId" => $data->masterId))) {
            $data->addImportProductBtn = ht::createBtn('Импортиране', array($this, 'import', 'quotationId' => $data->masterId, 'optional' => 'no', 'ret_url' => true), false, false, 'id=btnAdd-import,title=Импортиране на артикули,ef_icon=img/16/import.png');
            $data->addImportProductOptionalBtn = ht::createBtn('Импортиране', array($this, 'import', 'quotationId' => $data->masterId, 'optional' => 'yes', 'ret_url' => true), false, false, 'id=btnAdd-import,title=Импортиране на артикули,ef_icon = img/16/import.png');
        }

        // Ако няма записи не правим нищо
        if (empty($data->rows)) {

            return;
        }

        // Заределяме рековете и роуовете на опционални и неопционални
        $optionalRows = $notOptionalRows = $optionalRecs = $notOptionalRecs = array();
        if($data->masterData->rec->detailOrderBy == 'auto'){
            ksort($data->rows);
        }

        foreach ($data->rows as $ind => $ro) {
            $r = $data->recs[$ind];
            if ($r->optional == 'no') {
                $notOptionalRecs[$ind] = $r;
                $notOptionalRows[$ind] = $data->rows[$ind];
            } else {
                $optionalRecs[$ind] = $r;
                $optionalRows[$ind] = $data->rows[$ind];
            }
        }

        // Подравняваме ги спрямо едни други
        plg_AlignDecimals2::alignDecimals($this, $optionalRecs, $optionalRows);
        plg_AlignDecimals2::alignDecimals($this, $notOptionalRecs, $notOptionalRows);

        // Подменяме записите за показване с подравнените
        $data->rows = $notOptionalRows + $optionalRows;

        $masterRec = $data->masterData->rec;
        $countryId = $data->cData->countryId;

        // Дали цените са заличени за текущия потребител от doc_plg_HidePrices - тогава не показваме и еквивалента в другата валута
        $pricesHidden = !doc_plg_HidePrices::canSeePriceFields($data->masterMvc, $masterRec) && ($data->dontHidePrices ?? null) !== true;

        // Групираме записите за по-лесно показване
        foreach ($data->rows as $i => $row) {
            $rec = $data->recs[$i];

            if($data->masterMvc->showDualPrices($masterRec->folderId)){
                $row->packPrice = deals_Helper::displayDualAmount($row->packPrice, $rec->packPrice, $masterRec->activatedOn, $masterRec->currencyId, $countryId, "<br />", false, $pricesHidden);
                if($masterRec->chargeVat == 'separate' && !empty($row->vatPackPrice)){
                    $row->vatPackPrice = deals_Helper::displayDualAmount($row->vatPackPrice, $rec->vatPackPrice, $masterRec->activatedOn, $masterRec->currencyId, $countryId, "<br />", false, $pricesHidden);
                }
            }

            if($data->masterMvc->showDualPrices($masterRec->folderId)){
                $row->amount = deals_Helper::displayDualAmount($row->amount, $rec->amount, $masterRec->activatedOn, $masterRec->currencyId, $countryId, "<br />", false, $pricesHidden);
            }

            if (($rec->livePrice ?? null) === true) {
                $row->packPrice = "<span class='blueText'>{$row->packPrice}</span>";
                $row->packPrice = ht::createHint($row->packPrice, 'Цената е динамично изчислена. Ще бъде записана при активиране', 'notice', false);
            }

            if (!isset($data->recs[$i]->price) && haveRole('seePrice,ceo')) {
                $row->packPrice = '???';
                $row->amount = '???';
            }

            $pId = $data->recs[$i]->productId;
            $optional = $data->recs[$i]->optional;

            // Създава се специален индекс на записа productId|optional, така
            // резултатите са разделени по продукти и дали са опционални или не
            $pId = $pId . "|{$optional}|" . md5((string) $rec->notes);

            $newRows[$pId][$i] = $row;
        }

        // Подреждане на груприаните записи по к-ва
        $zebra = 'zebra1';
        foreach ($newRows as $groupKey => &$group) {

            // Сортиране по к-вото от записа: вербалното зависи от разделителите и се сравнява като текст
            uksort($group, function ($a, $b) use ($data) {

                return $data->recs[$a]->quantity <=> $data->recs[$b]->quantity;
            });

            $group = array_values($group);
            $group[0]->rowspan = countR($group);

            foreach ($group as $index => $row) {
                if ($index != 0) {
                    unset($row->productId);
                    $row->rowspanId = $group[0]->rowspanId;
                    $row->TR_CLASS = $group[0]->TR_CLASS;
                } else {
                    // Едно описание за всички количества, независимо от височината на ценовите редове.
                    $row->productId = new ET("<div class='dealProductDescription'>[#1#]</div>", $row->productId ?? '');
                    $prot = md5($groupKey . $data->masterData->rec->id);
                    $row->rowspanId = $row->rowspanpId = "product-row{$prot}";
                    $zebra = $row->TR_CLASS = ($zebra == 'zebra0') ? 'zebra1' :'zebra0';
                }
            }
        }

        // Така имаме масив в който резултатите са групирани
        // по продукти, и това дали са опционални или не,
        $data->rows = $newRows;
    }


    /**
     * След подготовка на детайлите, изчислява се общата цена
     * и данните се групират
     */
    protected static function on_AfterPrepareDetail($mvc, $res, $data)
    {
        // Групираме резултатите по продукти и дали са опционални или не
        $mvc->groupResultData($data);
    }


    /**
     * Връща последната цена за посочения продукт направена от оферта към контрагента
     *
     * @return object $rec->price  - цена
     *                $rec->discount - отстъпка
     */
    public static function getPriceInfo($customerClass, $customerId, $date, $productId, $packagingId = null, $quantity = 1)
    {
        $me = cls::get(get_called_class());
        $Master = $me->Master->className;
        $dateFilter = empty($date) ? '0000-00-00' : $date;

        $query = $me->getQuery();
        $query->EXT('contragentClassId', $Master, 'externalName=contragentClassId,externalKey=quotationId');
        $query->EXT('contragentId', $Master, 'externalName=contragentId,externalKey=quotationId');
        $query->EXT('mState', $Master, 'externalName=state,externalKey=quotationId');
        $query->EXT('date', $Master, 'externalName=date,externalKey=quotationId');
        $query->EXT('validFor', $Master, 'externalName=validFor,externalKey=quotationId');
        $query->EXT('threadId', $Master, 'externalName=threadId,externalKey=quotationId');
        $query->XPR('expireOn', 'datetime', 'CAST(DATE_ADD(#date, INTERVAL #validFor SECOND) AS DATE)');

        // Филтрираме офертите за да намерим на каква цена последно сме оферирали артикула за посоченото количество
        $query->where("#contragentClassId = {$customerClass} AND #contragentId = {$customerId}");
        $query->where("#mState = 'active'");
        $query->where("(#expireOn IS NULL AND #date >= '{$dateFilter}') OR (#expireOn IS NOT NULL AND #expireOn >= '{$dateFilter}')");
        $query->limit(1);

        $cloneQuery = clone $query;
        $query->where("#productId = {$productId} AND #quantity = '{$quantity}'");
        $query->orderBy('date=DESC,quotationId=DESC,quantity=ASC');

        $cloneQuery->where("#productId = {$productId} AND #quantity < '{$quantity}'");
        $cloneQuery->orderBy('date,quotationId,quantity', 'DESC');

        $rec1 = $query->fetch();
        $rec = is_object($rec1) ? $rec1 : $cloneQuery->fetch();

        $res = (object)array('price' => null, 'discount' => null);
        if ($rec) {
            $res->price = $rec->price;
            $res->threadId = $rec->threadId;
            if($me instanceof sales_QuotationsDetails){
                $fee = sales_TransportValues::get('sales_Quotations', $rec->quotationId, $rec->id);
                if (is_object($fee) && $fee->fee > 0) {
                    $res->price -= round($fee->fee / $rec->quantity, 4);
                }
            }

            if ($rec->discount) {
                $res->discount = $rec->discount;
            }

            $res->price = deals_Helper::getSmartBaseCurrency($res->price, $rec->date, $date);
        }

        return $res;
    }


    /**
     * Импортиране на артикул генериран от ред на csv файл
     *
     * @param int   $masterId - ид на мастъра на детайла
     * @param array $row      - Обект представляващ артикула за импортиране
     *                        ->code - код/баркод на артикула
     *                        ->quantity - К-во на опаковката или в основна мярка
     *                        ->price - цената във валутата на мастъра, ако няма се изчислява директно
     *                        ->pack - Опаковката
     *
     * @return mixed - резултата от експорта
     */
    public function import($masterId, $row)
    {
        $Master = $this->Master;
        $pRec = cat_Products::getByCode($row->code);
        $pRec->packagingId = (isset($pRec->packagingId)) ? $pRec->packagingId : $row->pack;
        $metaFld = ($this instanceof purchase_QuotationDetails) ? 'canBuy' : 'canSell';
        $meta = cat_Products::fetchField($pRec->productId, $metaFld);
        if($meta != 'yes') return;

        $price = null;
        $vatExceptionId = cond_VatExceptions::getFromThreadId($Master->fetchField($masterId, 'threadId'));

        // Ако има цена я обръщаме в основна валута без ддс, спрямо мастъра на детайла
        if ($row->price) {
            $packRec = cat_products_Packagings::getPack($pRec->productId, $pRec->packagingId);
            $quantityInPack = is_object($packRec) ? $packRec->quantity : 1;
            $row->price /= $quantityInPack;

            $masterRec = $Master->fetch($masterId);
            $price = deals_Helper::getPurePrice($row->price, cat_Products::getVat($pRec->productId, null, $vatExceptionId), $masterRec->currencyRate, $masterRec->chargeVat);
        }

        $optionalReq = Request::get('optional');
        $optional = ($optionalReq == 'yes');

        return $Master::addRow($masterId, $pRec->productId, $row->quantity, $row->pack, $price, $optional);
    }


    /**
     * След проверка на ролите
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if (($action == 'add' || $action == 'delete' || $action == 'edit') && isset($rec)) {
            $quoteState = $mvc->Master->fetchField($rec->quotationId, 'state');
            if (!in_array($quoteState, array('draft'))) {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * Подготовка на бутоните за добавяне на нови редове на фактурата
     */
    protected static function on_AfterPrepareListToolbar($mvc, $data)
    {
        unset($data->toolbar->buttons['btnAdd']);
        unset($data->toolbar->buttons['btnNewProduct']);
        unset($data->toolbar->buttons['btnAdd-import']);
    }


    /**
     * Конвертира един запис в разбираем за човека вид
     * Входният параметър $rec е оригиналният запис от модела
     * резултата е вербалният еквивалент, получен до тук
     */
    public static function recToVerbal_($rec, &$fields = array())
    {
        $row = parent::recToVerbal_($rec, $fields);

        $Double = cls::get('type_Double');
        $Double->params['decimals'] = 2;

        if ($rec->quantityInPack != 1) {
            $measureId = cat_Products::fetchField($rec->productId, 'measureId');
            $totalQuantity = cat_UoM::round($measureId, $rec->quantity);

            // Показване на к-то в основна мярка, само ако тя е различна от мярката/опаковката на показване
            if($measureId != $rec->packagingId){
                $row->totalQuantity = core_Type::getByName('double(smartRound)')->toVerbal($totalQuantity);
                $shortUom = cat_UoM::getShortName($measureId);
                $row->totalQuantity .= ' ' . tr($shortUom);
            }
        }

        // Показваме подробната информация за опаковката при нужда
        deals_Helper::getPackInfo($row->packagingId, $rec->productId, $rec->packagingId, $rec->quantityInPack);
        $row->amount = $Double->toVerbal($rec->amount);

        return $row;
    }


    /**
     * Преди подготовка на полетата за показване в списъчния изглед
     */
    protected static function on_AfterPrepareListRows($mvc, $data)
    {
        if (!countR($data->recs)) return;

        $recs = &$data->recs;
        $rows = &$data->rows;
        $data->discountsOptional = $data->discounts = array();
        $data->hasDiscounts = false;
        $masterRec = $data->masterData->rec;

        core_Lg::push($masterRec->tplLang);
        $date = cat_ProductTplCache::getDocumentCacheDate($masterRec);
        $vatExceptionId = cond_VatExceptions::getFromThreadId($masterRec->threadId);

        foreach ($rows as $id => &$row) {
            $rec = $recs[$id];
            core_RowToolbar::createIfNotExists($row->_rowTools);
            cat_Products::addButtonsToDocToolbar($rec->productId, $row->_rowTools, $mvc->className, $id);

            if ($rec->discount) {
                $data->hasDiscounts = true;
            }

            if ($rec->optional == 'no') {
                $data->discounts[$rec->discount] = $row->discount;
            } else {
                $data->discountsOptional[$rec->discount] = $row->discount;
            }

            $row->productId = cat_Products::getAutoProductDesc($rec->productId, $date, $rec->showMode, 'public', $masterRec->tplLang);
            deals_Helper::addNotesToProductRow($row->productId, $rec->notes);

            // Ако е имало проблем при изчисляването на скрития транспорт, показва се хинт
            $fee = sales_TransportValues::get($mvc->Master, $rec->quotationId, $rec->id);

            $vat = cat_Products::getVat($rec->productId, $masterRec->date, $vatExceptionId);
            $row->amount = sales_TransportValues::getAmountHint($row->amount, ($fee->fee ?? null), $vat, $masterRec->currencyRate, $masterRec->chargeVat, $masterRec->currencyId, ($fee->explain ?? null));

            if(isset($rec->vatPackPrice) && $data->renderVatPriceInRec){
                $row->vatPackPrice = $mvc->getFieldType('vatPackPrice')->toVerbal($rec->vatPackPrice);
            }
        }

        core_Lg::pop();
    }


    /**
     * След преобразуване на записа в четим за хора вид.
     */
    protected static function on_AfterPrepareListRecs($mvc, $data)
    {
        $recs = &$data->recs;

        $masterRec = $data->masterData->rec;

        $Cover = doc_Folders::getCover($masterRec->folderId);
        $data->cData = $Cover->getContragentData();

        $notOptional = $optional = array();
        $total = new stdClass();
        $total->discAmount = 0;
        $data->notOptionalHaveOneQuantity = true;
        $data->optionalHaveOneQuantity = true;
        $pcsUom = cat_UoM::fetchBySinonim('pcs')->id;

        if (countR($recs)) {
            $vatExceptionId = cond_VatExceptions::getFromThreadId($masterRec->threadId);
            foreach ($recs as $id => $rec) {
                if (!isset($rec->price)) {
                    $mvc::calcLivePrice($rec, $masterRec);
                    if (isset($rec->price)) {
                        $rec->packPrice = $rec->price * $rec->quantityInPack;
                        $rec->amount = $rec->packPrice * $rec->packQuantity;
                        $rec->livePrice = true;
                    } else {
                        $data->noTotal = true;
                    }
                }

                if(isset($rec->price)) {
                    $vat = cat_Products::getVat($rec->productId, $masterRec->date, $vatExceptionId);
                    $rec->vatPackPrice = ($rec->packPrice * (1 + $vat) / $masterRec->currencyRate);
                }

                if ($rec->optional == 'no') {
                    if ($rec->packQuantity != 1 || $rec->packagingId != $pcsUom) {
                        $data->notOptionalHaveOneQuantity = false;
                    }

                    $notOptional[$id] = $rec;
                } else {
                    if ($rec->packQuantity != 1 || $rec->packagingId != $pcsUom) {
                        $data->optionalHaveOneQuantity = false;
                    }

                    $optional[$id] = $rec;
                }
            }
        }

        $data->countNotOptional = countR($notOptional);
        $data->countOptional = countR($optional);

        // Подготовка за показване на задължителнтие продукти
        deals_Helper::fillRecs($mvc, $notOptional, $masterRec, $mvc->map);

        $notDefinedAmount = false;
        $onlyNotOptionalRec = null;

        if ($data->countNotOptional == 1 && $data->notOptionalHaveOneQuantity) {
            unset($data->noTotal);
            list($firstKey) = array_keys($notOptional);
            $onlyNotOptionalRec = $notOptional[$firstKey];
            if (!isset($onlyNotOptionalRec->price)) {
                $notDefinedAmount = true;
            }
        }

        if (!doc_plg_HidePrices::canSeePriceFields($data->masterMvc, $data->masterData->rec)) {
            $data->noTotal = true;
        }

        if (empty($data->noTotal) && countR($notOptional)) {

            // Запомня се стойноста и ддс-то само на опционалните продукти
            $dualSummaryData = array();
            if($data->masterMvc->showDualPrices($masterRec->folderId)){
                $dualSummaryData = array('date' => $masterRec->activatedOn, 'countryId' => $data->cData->countryId);
            }
            $data->summary = deals_Helper::prepareSummary($mvc->_total, $masterRec->date, $masterRec->currencyRate, $masterRec->currencyId, $masterRec->chargeVat, false, $masterRec->tplLang, $dualSummaryData);

            if(countR($mvc->_total->vats) == 1){
                $onlyVatPercent = key($mvc->_total->vats);
                $percentVal = str_replace('.', '', $onlyVatPercent);
                if (isset($data->summary->{"vat{$percentVal}"})) {
                    $data->summary->onlyVat = $data->summary->{"vat{$percentVal}"};
                    unset($data->summary->{"vat{$percentVal}"});
                }
            }

            // Обработваме сумарните данни
            if ($data->masterData->rec->chargeVat != 'separate') {
                $data->summary->chargeVat = $data->masterData->row->chargeVat;
            }

            if (empty($data->summary->discountValue)) {
                $data->summary->discountValue = '-';
                $data->summary->discountTitle = '-';
            } else {
                $data->summary->discountTitle = 'Отстъпка';
                $data->summary->discountValue = "- {$data->summary->discountValue}";
            }

            if (empty($data->summary->neto)) {
                $data->summary->neto = '-';
                $data->summary->netTitle = '-';
            } else {
                $data->summary->netTitle = 'Нето';
            }

            if ($notDefinedAmount === true) {
                $data->summary->value = '???';
                $data->summary->total = "<span class='quiet'>???</span>";
            }

            // Ако има само 1 артикул и той е в 1 бройка и няма опционални и цената му е динамично изчислена
            if (is_object($onlyNotOptionalRec)) {
                if (($onlyNotOptionalRec->livePrice ?? null) === true) {

                    $data->summary->value = "<span class='blueText'>{$data->summary->value}</span>";
                    $data->summary->value = ht::createHint($data->summary->value, 'Сумата е динамично изчислена. Ще бъде записана при активиране', 'notice', false, array('iconAttr' => 'width=14px,height=14px'));

                    $data->summary->total = "<span class='blueText'>{$data->summary->total}</span>";
                    $data->summary->total = ht::createHint($data->summary->total, 'Сумата е динамично изчислена. Ще бъде записана при активиране', 'notice', false, array('iconAttr' => 'width=14px,height=14px'));
                }
            }
        }
        if(isset($mvc->_total) && is_object($mvc->_total)){
            $data->_total = clone $mvc->_total;
        }

        // Подготовка за показване на опционалните продукти
        deals_Helper::fillRecs($mvc, $optional, $masterRec, $mvc->map);
        $recs = $notOptional + $optional;

        // Една проверка на групите вместо обхождане на всички редове за всеки артикул.
        $seenProducts = array();
        foreach ($recs as $id => $rec) {
            if (($rec->optional ?? null) == 'no') {
                $key = (int) $rec->productId . '|' . md5((string) ($rec->notes ?? ''));
                if (isset($seenProducts[$key]) && $seenProducts[$key] != $rec->id) {
                    unset($data->summary);
                    break;
                }
                $seenProducts[$key] = $rec->id;
            }
        }

        $data->renderVatPriceInRec = ($masterRec->chargeVat == 'separate' && (empty($data->summary) || countR($recs) == 1));
    }

    /**
     * Помощна ф-я за лайв изчисляване на цената
     *
     * @param stdClass $rec
     * @param stdClass $masterRec
     *
     * @return void;
     */
    public static function calcLivePrice($rec, $masterRec, $force = false)
    {

    }


    /**
     * Променяме рендирането на детайлите
     */
    public function renderDetail_($data)
    {
        $tpl = new ET('');
        $masterRec = $data->masterData->rec;

        // Шаблон за задължителните продукти
        $shortest = false;
        $templateFile = ($data->countNotOptional && $data->notOptionalHaveOneQuantity) ? $this->shortDetailFile : $this->normalDetailFile;
        if ($data->countNotOptional == 1 && $data->notOptionalHaveOneQuantity) {
            $templateFile = $this->shortestDetailFile;
            $shortest = true;
        }

        $dTpl = getTplFromFile($templateFile);
        if (!empty($data->countNotOptional)) {
            $dTpl->replace(1, 'DATA_COL_ATTR');
            $dTpl->replace(2, 'DATA_COL_ATTR_AMOUNT');
        }

        if ($shortest === true) {
            if ($masterRec->state != 'draft') {
                $dTpl->replace('display:none;', 'none');
            }
        }

        if(!empty($data->summary)){
            deals_Helper::renderVatDataLayout($dTpl, $this, $data->_total->vats, $data->summary);
        }

        // Шаблон за опционалните продукти
        $optionalTemplateFile = ($data->countOptional && $data->optionalHaveOneQuantity) ? 'sales/tpl/LayoutQuoteDetailsShort.shtml' : 'sales/tpl/LayoutQuoteDetails.shtml';

        $oTpl = getTplFromFile($optionalTemplateFile);
        if (!empty($data->countOptional)) {
            $oTpl->replace(3, 'DATA_COL_ATTR');
            $oTpl->replace(4, 'DATA_COL_ATTR_AMOUNT');
        }

        $oTpl->removeBlock('totalPlace');

        $oCount = $dCount = 1;

        // Променливи за определяне да се скриват ли някои колони
        $hasQuantityColOpt = false;
        $hasQuantityVariants = false;
        if (!empty($data->rows)) {
            foreach ($data->rows as $index => $arr) {
                if (countR($arr) > 1) {
                    $hasQuantityVariants = true;
                }
                list(, $optional) = explode('|', $index);
                foreach ($arr as $row) {
                    core_RowToolbar::createIfNotExists($row->_rowTools);
                    $row->tools = $row->_rowTools->renderHtml($this->rowToolsMinLinksToShow);

                    // Взависимост дали е опционален продукта го добавяме към определения шаблон
                    if ($optional == 'no') {
                        $rowTpl = $dTpl->getBlock('ROW');
                        $id = &$dCount;
                    } else {
                        $rowTpl = $oTpl->getBlock('ROW');

                        // Слага се 'opt' в класа на колоната да се отличава
                        $rowTpl->replace("-opt{$masterRec->id}", 'OPT');
                        if (!empty($row->productId)) {
                            $rowTpl->replace('-opt-product', 'OPTP');
                        }
                        $oTpl->replace("-opt{$masterRec->id}", 'OPT');
                        $id = &$oCount;
                        if ($hasQuantityColOpt !== true && !empty($row->quantity)) {
                            $hasQuantityColOpt = true;
                        }
                    }

                    $row->index = $id++;
                    $rowTpl->placeObject($row);
                    $rowTpl->removeBlocksAndPlaces();
                    $rowTpl->append2master();
                }
            }
        }

        if ($dCount <= 1) {
            $dTpl->replace('<tr><td colspan="6">' . tr('Няма записи') . '</td></tr>', 'ROWS');
        }

        if ($oCount <= 1) {
            $oTpl->replace('<tr><td colspan="6">' . tr('Няма записи') . '</td></tr>', 'ROWS');
        }

        if ($summary = ($data->summary ?? null)) {
            if ($summary->discountTitle != '-') {
                $summary->discountTitle = tr($summary->discountTitle);
            }

            if ($summary->netTitle != '-') {
                $summary->netTitle = tr($summary->netTitle);
            }

            if ($masterRec->chargeVat != 'separate') {
                $summary->vatAmount = tr($summary->vatAmount ?? null);
            }

            $dTpl->placeObject($summary, 'SUMMARY');
            $dTpl->replace($summary->sayWords ?? null, 'sayWords');

            // Ако всички артикули имат валидна отстъпка показваме я в обобщената информация
            if (isset($summary) && countR($data->discounts) == 1) {
                if (key($data->discounts)) {
                    $dTpl->replace($data->discounts[key($data->discounts)], 'discountPercent');
                }
            }
        } else {
            $dTpl->removeBlock('totalPlace');
        }

        $vatRow = " " . (($masterRec->chargeVat == 'yes') ? tr('с ДДС') : (($masterRec->chargeVat == 'separate') ? "<b>" . tr('без ДДС') . "</b>" : tr('без ДДС')));


        $miscMandatory = $masterRec->currencyId . $vatRow;
        $miscOptional = $masterRec->currencyId . $vatRow;
        if (countR($data->discounts ?? null) && ($data->hasDiscounts ?? null) === true) {
            $miscMandatory .= ', ' . tr('без извадени отстъпки');
        }

        if (countR($data->discountsOptional ?? null) && ($data->hasDiscounts ?? null) === true) {
            $miscOptional .= ', ' . tr('без извадени отстъпки');
        }

        // Ако сме чернова или има поне един задължителен артикул, рендираме таблицата му
        if ($masterRec->state == 'draft' || $dCount > 1) {
            $tpl->append($this->renderListToolbar($data), 'ListToolbar');
            $dTpl->append(tr('Оферирани'), 'TITLE');
            $dTpl->append($miscMandatory, 'MISC');

            if (isset($data->addNotOptionalBtn)) {
                $dTpl->append($data->addNotOptionalBtn, 'ADD_BTN');
            }

            if (isset($data->addNewProductBtn)) {
                $dTpl->append($data->addNewProductBtn, 'ADD_BTN');
            }

            if (isset($data->addImportProductBtn)) {
                $dTpl->append($data->addImportProductBtn, 'ADD_BTN');
            }

            $dTpl->removeBlocks();
            deals_Helper::addProductDescriptionLayout($dTpl);
            $tpl->append($dTpl, 'MANDATORY');
        }

        // Ако сме чернова и има поне един опционален артикул, рендираме таблицата за артикули
        if ($masterRec->state == 'draft' || $oCount > 1) {
            $oTpl->append(tr('Опционални'), 'TITLE');
            $oTpl->append($miscOptional, 'MISC');
            if (isset($data->addOptionalBtn)) {
                $oTpl->append($data->addOptionalBtn, 'ADD_BTN');
            }

            if (isset($data->addNewProductOptionalBtn)) {
                $oTpl->append($data->addNewProductOptionalBtn, 'ADD_BTN');
            }

            if (isset($data->addImportProductOptionalBtn)) {
                $oTpl->append($data->addImportProductOptionalBtn, 'ADD_BTN');
            }

            $oTpl->removePlaces();
            $oTpl->removeBlocks();
            deals_Helper::addProductDescriptionLayout($oTpl);
            $tpl->append($oTpl, 'OPTIONAL');
        }

        if (!$hasQuantityColOpt) {
            $tpl->append(".quote-col-opt{$masterRec->id} {display:none;} .product-id-opt-product {width:65%;}", 'STYLES');
        }

        // Изравняване на редовете е нужно само при няколко количества за едно описание.
        if ($hasQuantityVariants) {
            $tpl->push('sales/js/ResizeQuoteTable.js', 'JS');
            jquery_Jquery::run($tpl, 'resizeQuoteTable();');
            jquery_Jquery::runAfterAjax($tpl, 'resizeQuoteTable');
        }

        return $tpl;
    }


    /**
     * Връща вариантите за добавяне на детайл към мастъра.
     *
     * @param int             $masterId
     * @return array
     */
    public function getCreateVariants_($masterId)
    {
        return array(
            'default' => array(
                'title' => 'Добавяне на артикул',
                'params' => array('optional' => 'no'),
            ),
            'optional' => array(
                'title' => 'Добавяне на опционален артикул',
                'params' => array('optional' => 'yes'),
            ),
        );
    }
}
