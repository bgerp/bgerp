<?php


/**
 * Драйвър за универсален артикул
 *
 *
 * @category  bgerp
 * @package   cat
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Универсален артикул
 */
class cat_GeneralProductDriver extends cat_ProductDriver
{
    /**
     * Може ли към артикула да се добавят ръчно параметри
     */
    public $allowCustomParams = true;


    /**
     * Добавя полетата на драйвера към Fieldset
     *
     * @param core_Fieldset $fieldset
     */
    public function addFields(core_Fieldset &$fieldset)
    {
        $fieldset->FLD('infoInt', 'richtext(rows=4, bucket=Notes)', 'caption=Описание международно||International description->Подробно||In detail,autohide');
        if (!$fieldset->getField('photo', false)) {
            $fieldset->FLD('photo', 'fileman_FileType(bucket=pictures,focus=none)', 'caption=Изображение');
        } else {
            $fieldset->setField('photo', 'input');
        }
        
        if (!$fieldset->getField('measureId', false)) {
            $fieldset->FLD('measureId', 'key(mvc=cat_UoM, select=name,allowEmpty)', 'caption=Мярка,mandatory');
        } else {
            $fieldset->setField('measureId', 'input');
        }
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param cat_ProductDriver $Driver
     * @param embed_Manager     $Embedder
     * @param stdClass          $data
     */
    public static function on_AfterPrepareEditForm(cat_ProductDriver $Driver, embed_Manager $Embedder, &$data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        $action = $data->action ?? null;
        $recId = $rec->id ?? null;
        
        if(empty($rec->name) && !empty($rec->proto)){
            $form->setDefault('name', cat_Products::fetchField($rec->proto, 'name'));
        }
        
        if(empty($rec->nameEn) && !empty($rec->proto)){
            $form->setDefault('nameEn', cat_Products::fetchField($rec->proto, 'nameEn'));
        }
        
        if (cls::haveInterface('marketing_InquiryEmbedderIntf', $Embedder)) {
            $form->setField('photo', 'input=none');
            $form->setField('measureId', 'display=hidden');
            $form->setField('infoInt', 'input=none');
            
            if ($Embedder instanceof marketing_Inquiries2) {
                $form->setField('inqDescription', 'mandatory');
                $form->setOptions('measureId', cat_UoM::getUomOptions());
            }
        }
        
        // Само при добавянето на нов артикул
        if (empty($recId) || $action == 'clone') {
            $refreshFields = array('param');
           
            // Имали дефолтни параметри
            $defaultParams = $Driver->getDefaultParams($rec, $Embedder->getClassId(), $action);

            if (cls::haveInterface('marketing_InquiryEmbedderIntf', $Embedder) && isset($rec->proto)) {
                $protoState = cat_Products::fetchField($rec->proto, 'state');
                if($protoState != 'template'){
                    $defaultParams = array();
                }
            }

            foreach ($defaultParams as $id => $defaultArr) {

                // Всеки дефолтен параметър го добавяме към формата
                $paramRec = cat_Params::fetch($id);
                if (empty($paramRec)) continue;
                if(in_array($paramRec->state, array('rejected', 'closed'))) continue;

                $name = cat_Params::getVerbal($paramRec, 'name');
                if (!empty($paramRec->group)) {
                    $group = cat_Params::getVerbal($paramRec, 'group');
                    $caption = "Параметри: {$group}->{$name}";
                } else {
                    $caption = "Параметри->{$name}";
                }

                $position = "before=InfoInt";
                if($Driver instanceof planning_interface_StepProductDriver){
                    $position = "after=planning_Steps_wastePercent";
                }
                $value = $defaultArr['value'] ?? null;
                if ($action == 'clone') {
                    $value = cat_Params::getReplacementValueOnClone($id, $Embedder, $recId, $value);
                }

                $form->FLD("paramcat{$id}", 'double', "caption={$caption},categoryParams,{$position}");
                $form->setFieldType("paramcat{$id}", cat_Params::getTypeInstance($id, $Embedder, $recId, $value));

                // Ако параметъра има суфикс, добавяме го след полето
                if (!empty($paramRec->suffix)) {
                    $suffix = cat_Params::getVerbal($paramRec, 'suffix');
                    $form->setField("paramcat{$id}", "unit={$suffix}");
                }

                // Ако има дефолтна стойност, задаваме и нея
                if (strlen($value ?? '')) {
                    $form->setDefault("paramcat{$id}", $value);
                }

                if(($defaultArr['mandatory'] ?? null) === true){
                    $form->setField("paramcat{$id}", 'mandatory');
                } elseif(($defaultArr['isReadOnly'] ?? null) === true){
                    $form->setReadOnly("paramcat{$id}");
                }
                $form->setDefault("paramcat{$id}", cat_Params::getDefaultValue($id, $Embedder, $recId));
            }
            
            $refreshFields = implode('|', $refreshFields);
            $remFields = $form->getFieldParam($Embedder->driverClassField, 'removeAndRefreshForm') . '|' . $refreshFields;
            
            $form->setField($Embedder->driverClassField, "removeAndRefreshForm={$remFields}");
            
            $remFields = $form->getFieldParam('proto', 'removeAndRefreshForm') . '|' . $refreshFields;
            $form->setField('proto', "removeAndRefreshForm={$remFields}");
        }
    }
    
    
    /**
     * Връща масив с дефолтните параметри за записа
     * Ако артикула има прототип взимаме неговите параметри,
     * ако няма тези от корицата му
     *
     * @param stdClass $rec
     *
     * @return array
     */
    private function getDefaultParams($rec, $classId, $action)
    {
        $res = array();
        
        // Ориджина е прототипа (ако има)
        $originRecId = $rec->proto ?? null;
        if (isset($rec->proto)) {
            $classId = cat_Products::getClassId();
        }
        
        // Ако има ордижнин и не клонираме
        if (isset($rec->originId) && $action != 'clone') {
            $document = doc_Containers::getDocument($rec->originId);
            
            // Ако е запитване
            if ($document->isInstanceOf('marketing_Inquiries2')) {
                $originRecId = $document->that;
                $classId = $document->getClassId();
            }
        }
        
        // Ако клонираме артикул
        if ($action == 'clone' && isset($rec->id)) {
            $originRecId = $rec->id;
        }

        // Ако има намерен ордижнин
        if (isset($originRecId)) {
            
            // Ако артикула е прототипен, взимаме неговите параметри с техните стойностти
            $paramQuery = cat_products_Params::getQuery();
            $paramQuery->EXT('group', 'cat_Params', 'externalName=group,externalKey=paramId');
            $paramQuery->EXT('order', 'cat_Params', 'externalName=order,externalKey=paramId');
            $paramQuery->XPR('orderEx', 'varchar', 'COALESCE(#order, 999999)');
            $paramQuery->where("#productId = {$originRecId} AND #classId = {$classId}");
            $paramQuery->orderBy('group,orderEx,id', 'ASC');
            while ($pRec = $paramQuery->fetch()) {
                $res[$pRec->paramId] = array('value' => $pRec->paramValue,
                                             'mandatory' => ($pRec->type == 'mandatory'),
                                             'isReadOnly' => ($pRec->type == 'readOnly'),);
            }

        } else {
            
            // Иначе взимаме параметрите от корицата му, ако можем
            if (isset($rec->folderId)) {
                $cover = doc_Folders::getCover($rec->folderId);
                if ($cover->haveInterface('cat_ProductFolderCoverIntf')) {
                    $coverParams = $cover->getDefaultProductParams();
                    foreach ($coverParams as $pId => $pVal) {
                        $res[$pId] = array('value' => $pVal,
                                           'mandatory' => false,
                                           'isReadOnly' => false);
                    }
                }
            }
        }
        
        // Връщаме намерените параметри (ако има);
        return $res;
    }
    
    
    /**
     * Извиква се след успешен запис в модела
     *
     * @param cat_ProductDriver $Driver
     * @param embed_Manager     $Embedder
     * @param int               $id
     * @param stdClass          $rec
     */
    public static function on_AfterSave(cat_ProductDriver $Driver, embed_Manager $Embedder, &$id, $rec)
    {
        $arr = (array) $rec;
        $classId = $Embedder->getClassId();

        // За всеко поле от записа
        $updateRecs = array();
        foreach ($arr as $key => $value) {
            if (strpos($key, 'paramcat') !== false) {
                $paramId = substr($key, 8);

                if (!isset($value)) continue;
                $paramDriver = cat_Params::getDriver($paramId);
                if(($paramDriver instanceof cond_type_Text || $paramDriver instanceof cond_type_Varchar || $paramDriver instanceof cond_type_File || $paramDriver instanceof cond_type_Html || $paramDriver instanceof cond_type_Image || $paramDriver instanceof cond_type_Files) && empty($value)) continue;

                $dRec = (object) array('productId' => $rec->id, 'classId' => $classId, 'paramId' => $paramId, 'paramValue' => $value);
                $updateRecs[] = $dRec;
            }
        }

        if(!countR($updateRecs)) return;

        core_Debug::startTimer('saveParams');
        core_Debug::log('START SAVE_ALL_PARAMS');

        $exQuery = cat_products_Params::getQuery();
        $exQuery->where("#classId = {$classId} AND #productId = {$rec->id}");
        $exRecs = $exQuery->fetchAll();
        $syncedArr = arr::syncArrays($updateRecs, $exRecs, 'classId,productId,paramId', 'paramValue');

        $Params = cls::get('cat_products_Params');
        if(countR($syncedArr['insert'])){
            $Params->saveArray($syncedArr['insert']);
        }

        if(countR($syncedArr['update'])){
            $Params->saveArray($syncedArr['update'], 'id,paramValue');
        }

        // Както при редакция на един параметър: смененият материал се отразява в рецептите
        foreach (array_merge($syncedArr['insert'], $syncedArr['update']) as $sRec){
            $exValue = isset($sRec->id) ? ($exRecs[$sRec->id]->paramValue ?? null) : null;
            $res = cat_Params::onParamChanged($sRec->paramId, $sRec->classId, $sRec->productId, $sRec->paramValue, $exValue);
            if(!empty($res['msg'])){
                core_Statuses::newStatus($res['msg']);
            }
            if(!empty($res['error'])){
                core_Statuses::newStatus($res['error'], 'error');
            }
        }

        if(countR($syncedArr['delete'])){
            $inStr = implode(',', $syncedArr['delete']);
            $Params->delete("#id IN ({$inStr})");
        }

        if($classId == cat_Products::getClassId()){
            acc_Features::syncFeatures(cat_Products::getClassId(), $rec->id);
        }
        plg_Search::forceUpdateKeywords($Embedder, $rec);

        core_Debug::stopTimer('saveParams');
        core_Debug::log('END SAVE_ALL_PARAMS: ' . round(core_Debug::$timers['saveParams']->workingTime ?? 0, 2));
    }
    
    
    /**
     * Връща счетоводните свойства на обекта
     */
    public function getFeatures($productId)
    {
        return cat_products_Params::getFeatures('cat_Products', $productId);
    }
    
    
    /**
     * Връща стойността на параметъра с това име, или
     * всички параметри с техните стойностти
     *
     * @param int    $classId - ид на клас
     * @param string $id      - ид на записа
     * @param string $name    - име на параметъра, или NULL ако искаме всички
     * @param bool   $verbal  - дали да са вербални стойностите
     *
     * @return mixed $params - стойност или NULL ако няма
     */
    public function getParams($classId, $id, $name = null, $verbal = false)
    {
        $res = parent::getParams($classId, $id, $name, $verbal);

        // Ако няма параметър за изглед, се взима снимката на артикула
        if (isset($name)) {
            if($name == 'preview' && !$res){
                $res = cls::get($classId)->fetch($id)->photo;
            }

            return $res;
        }

        $previewId = cat_Params::force('preview', 'Изглед||Preview', 'cond_type_Image', null, '', true);
        if(!array_key_exists($previewId, $res)){
            $preview = cat_Products::fetch($id)->photo;
            if(!empty($preview)){
                $res[$previewId] = $preview;
            }
        }

        return $res;
    }
    
    
    /**
     * ХТМЛ представяне на артикула (img)
     *
     * @param int   $rec     - запис на артикул
     * @param array $size    - размер на картинката
     * @param array $maxSize - макс размер на картинката
     *
     * @return string|NULL $preview - хтмл представянето
     */
    public function getPreview($rec, embed_Manager $Embedder, $size = array('280', '150'), $maxSize = array('550', '550'))
    {
        $preview = null;
        $previewHandler = ($Embedder instanceof cat_Products) ? cat_Products::getParams($rec->id, 'preview', false, $this) : $this->getParams($Embedder, $rec->id, 'preview');
        $handler = !empty($previewHandler) ? $previewHandler : ($rec->photo ?? null);

        if (!empty($handler)) {
            $Fancybox = cls::get('fancybox_Fancybox');
            $preview = $Fancybox->getImage($handler, $size, $maxSize);
            $preview = $preview->getContent();
        }
        
        return $preview;
    }
    
    
    /**
     * Подготвя данните за показване на описанието на драйвера
     *
     * @param stdClass $data
     *
     * @return stdClass
     */
    public function prepareProductDescription(&$data)
    {
        parent::prepareProductDescription($data);

        $showImgInPublic = cat_Setup::get('SHOW_GENERAL_PRODUCT_IMG_IN_PUBLIC');
        if(($data->documentType ?? null) == 'public' && $showImgInPublic != 'yes'){
            $data->_hidePhoto = true;
        }
    }
    
    
    /**
     * Рендира данните за показване на артикула
     *
     * @param stdClass $data
     *
     * @return core_ET
     */
    public function renderProductDescription($data)
    {
        // Вербализиране на снимката, да е готова за показване
        if(empty($data->_hidePhoto)){
            $Embedder = cls::get($data->Embedder);
            $data->rec->photo = ($Embedder instanceof cat_Products) ? cat_Products::getParams($data->rec->id, 'preview', false, $this) : $this->getParams($Embedder->getClassId(), $data->rec->id, 'preview');
        } else {
            unset($data->rec->photo);
        }

        if (!empty($data->rec->photo)) {
            $size = array(280, 150);
            $Fancybox = cls::get('fancybox_Fancybox');
            $data->row->image = $Fancybox->getImage($data->rec->photo, $size, array(1200, 1200));
        } else {

            // Ако няма изображение, но в сесията се иска да се показва картинка за без изображение - показва се дефолтна
            if(Mode::is('noIconImg')){
                $thumb = new thumb_Img(getFullPath('img/noimage120.gif'), 280, 150, 'path');
                $data->row->image = $thumb->createImg(array('class' => 'noIconImg', 'title' => 'Артикулът все още няма изображение'))->getContent();
            }
        }
        
        // @TODO ревербализиране на описанието
        $lg = core_Lg::getCurrent();
        $info = ($lg == 'en') ? (!empty($data->rec->infoInt) ? $data->rec->infoInt : ($data->rec->info ?? null)) : ($data->rec->info ?? null);
        if (!empty($info)) {
            $data->row->info = core_Type::getByName('richtext')->toVerbal($info);
        }
        
        // Ако не е зададен шаблон, взимаме дефолтния
        $isSingle = ($data->isSingle ?? false) === true;
        $layout = !$isSingle ? 'cat/tpl/SingleLayoutBaseDriverShort.shtml' : 'cat/tpl/SingleLayoutBaseDriver.shtml';
        $tpl = getTplFromFile($layout);
        $tpl->placeObject($data->row);
        
        $paramTpl = $this->renderCustomParams($data);
        if ($paramTpl) {
            $tpl->append($paramTpl, 'PARAMS');
        }
        
        if (!$isSingle) {
            $wrapTpl = new ET("<!--ET_BEGIN paramBody--><div class='general-product-description'>[#paramBody#][#COMPONENTS#]</div><!--ET_END paramBody-->");
            if (strlen(trim($tpl->getContent()))) {
                $wrapTpl->append($tpl, 'paramBody');
            }
            
            return $wrapTpl;
        }
        
        return $tpl;
    }
    
    
    /**
     * Колко е толеранса
     *
     * @param int   $id       - ид на артикул
     * @param float $quantity - к-во
     *
     * @return float|NULL - толеранс или NULL, ако няма
     */
    public function getTolerance($id, $quantity)
    {
        return cat_Products::getParams($id, 'tolerance', false, $this);
    }
    
    
    /**
     * Колко е срока на доставка
     *
     * @param int   $id       - ид на артикул
     * @param float $quantity - к-во
     *
     * @return float|NULL - срока на доставка в секунди или NULL, ако няма
     */
    public function getDeliveryTime($id, $quantity)
    {
        return cat_Products::getParams($id, 'term', false, $this);
    }
    
    
    /**
     * Връща масив с допълнителните плейсхолдъри при печат на етикети
     *
     * @param mixed $rec              - ид или запис на артикул
     * @param mixed $labelSourceClass - клас източник на етикета
     *
     * @return array - Допълнителните полета при печат на етикети
     *               [Плейсхолдър] => [Стойност]
     */
    public function getAdditionalLabelData($rec, $labelSourceClass = null)
    {
        $res = array();
        
        $preview = cat_Products::getParams($rec, 'preview');
        if (!empty($preview)) {
            $res['PREVIEW'] = $preview;
        }
        
        $labelText = null;
        $lg = core_Lg::getCurrent();
        if ($lg != 'bg') {
            $labelText = cat_Products::getParams($rec, 'labelTextEn');
        }
        if (empty($labelText)) {
            $labelText = cat_Products::getParams($rec, 'labelText');
        }
        
        if (!empty($labelText)) {
            $res['OTHER'] = $labelText;
        }
        
        return $res;
    }
    
    
    /**
     * Връща транспортното тегло за подаденото количество
     *
     * @param mixed $rec      - ид или запис на продукт
     * @param int   $quantity - общо количество
     *
     * @return float|NULL - транспортното тегло на общото количество
     */
    public function getTransportWeight($rec, $quantity)
    {
        $weight = cat_Products::getParams($rec->id, 'transportWeight', false, $this);
        if ($weight) {
            $weight *= $quantity;
            
            return round($weight, 3);
        }
    }
    
    
    /**
     * Връща транспортния обем за подаденото количество
     *
     * @param mixed $rec      - ид или запис на артикул
     * @param int   $quantity - общо количество
     *
     * @return float - транспортния обем на общото количество
     */
    public function getTransportVolume($rec, $quantity)
    {
        $volume = cat_Products::getParams($rec->id, 'transportVolume', false, $this);
        if ($volume) {
            $volume *= $quantity;
            
            return round($volume / 1000, 6);
        }
    }
    
    
    /**
     * Добавя ключови думи за пълнотекстово търсене
     */
    public static function on_AfterGetSearchKeywords(cat_ProductDriver $Driver, embed_Manager $Embedder, &$res, $rec)
    {
        // Добавяне на параметрите към ключовите думи
        if(isset($rec->id)){
            $params = ($Embedder instanceof cat_Products) ? cat_Products::getParams($rec->id, null, true, $Driver) : $Driver->getParams(cat_Products::getClassId(), $rec->id, null, true);
            if(is_array($params)){
                foreach ($params as $paramId => $value){
                    $paramName = cat_Params::getTitleById($paramId, false);
                    $res .= ' ' . plg_Search::normalizeText($paramName) . ' ' . plg_Search::normalizeText(strip_tags($value));
                }
            }
        }
    }


    /**
     * Връща масив с файловете цитирани в артикула
     *
     * @param int|stdClass $id - ид или запис
     * @return array           - масив от файл хендлъри и имена
     */
    public function getLinkedFiles($id)
    {
        $fhArr = array();
        $rec = cat_Products::fetchRec($id);
        if(!empty($rec->info)){
            $fhArr += fileman_RichTextPlg::getFiles($rec->info);
        }
        if(!empty($rec->infoInt)){
            $fhArr += fileman_RichTextPlg::getFiles($rec->infoInt);
        }

        return $fhArr;
    }


    /**
     * Връща цената за посочения продукт към посочения клиент на посочената дата
     *
     * @param mixed                                                                              $productId - ид на артикул
     * @param int                                                                                $quantity  - к-во
     * @param float                                                                              $minDelta  - минималната отстъпка
     * @param float                                                                              $maxDelta  - максималната надценка
     * @param datetime                                                                           $datetime  - дата
     * @param float                                                                              $rate      - валутен курс
     * @param string $chargeVat - начин на начисляване на ддс
     *
     * @return stdClass|float|NULL $price  - обект с цена и отстъпка, или само цена, или NULL ако няма
     */
    public function getPrice($productId, $quantity, $minDelta, $maxDelta, $datetime = null, $rate = 1, $chargeVat = 'no')
    {
        // Ако има рецепта връщаме по нея
        $priceFound = null;
        $calcBomPrice =  Mode::get('calcCompareBomPrice');

        if($calcBomPrice != 'no'){
            core_Debug::startTimer("GET_PRICE_FROM_BOM");
            if ($bomRec = $this->getBomForPrice($productId)) {

                // Рецептата ще се преизчисли за текущия артикул, В случай че че рецептата му всъщност идва от генеричния му артикул (ако има)
                $bomRec->productId = $productId;
                $price = cat_Boms::getBomPrice($bomRec, $quantity, $minDelta, $maxDelta, $datetime, price_ListRules::PRICE_LIST_COST);
                if(!empty($price)){
                    $priceFound = $price;
                }
            }
            core_Debug::stopTimer("GET_PRICE_FROM_BOM");
        }

        if(empty($priceFound)){
            core_Debug::startTimer("GET_PRICE_FROM_PRIME_COST");
            $price = price_ListRules::getPrice(price_ListRules::PRICE_LIST_COST, $productId, null, $datetime);
            core_Debug::stopTimer("GET_PRICE_FROM_PRIME_COST");
            if(isset($price)){
                $priceFound = $price;
            }
        }

        if(isset($priceFound)){
            $res = (object)array('price' => $priceFound, 'discount' => null);

            return $res;
        }

        return null;
    }
}
