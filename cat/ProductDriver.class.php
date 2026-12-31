<?php


/**
 * Базов драйвер за драйвер на артикул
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
 * @title     Базов драйвер за драйвер на артикул
 */
abstract class cat_ProductDriver extends core_BaseClass
{

    /**
     * Обект с информация за ембедъра
     */
    public $Embedder;


    /**
     * Записът на продукта, подаден от embed manager-а
     */
    public $driverRec;


    /**
     * Кой може да избира драйвъра
     */
    public $canSelectDriver = 'user';


    /**
     * Може ли към артикула да се добавят ръчно параметри
     */
    public $allowCustomParams = false;


    /**
     * Дали артикулите наследяват параметрите на групите си
     */
    public $inheritGroupParams = true;
    
    
    /**
     * Интерфейси които имплементира
     */
    public $interfaces = 'cat_ProductDriverIntf';
    
    
    /**
     * Мета данни по подразбиране
     *
     * @param string $defaultMetaData
     */
    protected $defaultMetaData;
    
    
    /**
     * Икона за единичния изглед
     */
    protected $icon = 'img/16/wooden-box.png';
    
    
    /**
     * Кои полета да се добавят към ключовите думи на артикула
     */
    protected $searchFields;
    
    
    /**
     * Добавя полетата на драйвера към Fieldset
     *
     * @param core_Fieldset $fieldset
     */
    public function addFields(core_Fieldset &$fieldset)
    {
    }
    
    
    /**
     * Кой може да избере драйвера
     */
    public function canSelectDriver($userId = null)
    {
        return core_Users::haveRole($this->canSelectDriver, $userId);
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
        $driverFields = array_keys($Embedder->getDriverFields($Driver));
        
        $driverRefreshedFields = $form->getFieldParam($Embedder->driverClassField, 'removeAndRefreshForm');
        $driverRefreshedFields = explode('|', $driverRefreshedFields);
        
        $refreshFieldsDriver = array_unique(array_merge($driverFields, $driverRefreshedFields));
        $driverRefreshFields = implode('|', $refreshFieldsDriver);
        
        if ($unIndex = array_search('proto', $refreshFieldsDriver)) {
            unset($refreshFieldsDriver[$unIndex]);
        }
        
        $protoRefreshFields = implode('|', $refreshFieldsDriver);
        
        // Добавяме при смяна на драйвева или на прототип полетата от драйвера да се рефрешват и те
        $form->setField($Embedder->driverClassField, "removeAndRefreshForm={$driverRefreshFields}");
        $form->setField('proto', "removeAndRefreshForm={$protoRefreshFields}");
        
        // Намираме полетата на формата
        $fields = $form->selectFields();
        
        // Ако има полета
        if (countR($fields)) {
            
            // За всички полета
            $fields = array_keys($fields);
            foreach ($fields as $name) {
                
                // Ако има атрибут display
                $display = $form->getFieldParam($name, 'display');
                
                // Ако е 'hidden' и има зададена стойност, правим полето скрито
                if ($display === 'hidden') {
                    if (isset($form->rec->{$name})) {
                        $form->setField($name, 'input=hidden');
                    }
                } elseif ($display === 'readOnly') {

                    // Ако е 'readOnly' и има зададена стойност, правим го 'само за четене'
                    if (isset($form->rec->{$name})) {
                        $form->setReadOnly($name);
                    }
                }
            }
        }
    }
    
    
    /**
     * Връща счетоводните свойства на обекта
     */
    public function getFeatures($productId)
    {
        return array();
    }


    /**
     * Връща свойствата на артикула според драйвера
     *
     * @param null|stdClass $rec - текущи мета данни
     * @return array $metas - кои са дефолтните мета данни
     */
    public function getDefaultMetas($rec = null)
    {
        if (!empty($rec->meta)) {
            
            return arr::make($rec->meta, true);
        }
        
        // Ако за драйвера има дефолтни мета данни, добавяме ги към тези от ембедъра
        $metas = array();
        if (!empty($this->defaultMetaData)) {
            $metas = $metas + arr::make($this->defaultMetaData, true);
        }
        
        return $metas;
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
        if (empty($this->allowCustomParams)) {
            if ($name) {

                return false;
            }

            return array();
        }

        if (isset($name)) {

            return cat_products_Params::fetchParamValue($classId, $id, $name, $verbal);
        }

        $params = array();
        $classId = cat_Products::getClassId();
        $pQuery = cat_products_Params::getQuery();
        $pQuery->where("#productId = {$id}");
        $pQuery->where("#classId = {$classId} AND #paramValue != ''");
        $pQuery->show('paramId,paramValue');
        while ($pRec = $pQuery->fetch()) {
            if ($verbal === true) {
                $pRec->paramValue = cat_Params::toVerbal($pRec->paramId, $classId, $id, $pRec->paramValue);
            }
            $params[$pRec->paramId] = $pRec->paramValue;
        }

        return $params;
    }
    
    
    /**
     * Подготовка за рендиране на единичния изглед
     *
     * @param cat_ProductDriver $Driver
     * @param embed_Manager     $Embedder
     * @param stdClass          $res
     * @param stdClass          $data
     */
    public static function on_AfterPrepareSingle(cat_ProductDriver $Driver, embed_Manager $Embedder, &$res, &$data)
    {
        $data->Embedder = $Embedder;
        $data->isSingle = true;
        $data->documentType = 'internal';
        $Driver->prepareProductDescription($data);
    }
    
    
    /**
     * Подготвя данните за показване на описанието на драйвера
     *
     * @param stdClass $data
     *
     * @return void
     */
    public function prepareProductDescription(&$data)
    {
        if (!empty($this->allowCustomParams)) {
            $data->masterId = $data->rec->id;
            $data->masterClassId = cls::get($data->Embedder)->getClassId();
            cat_products_Params::prepareParams($data);
        }
    }


    /**
     * Рендира ръчно добавените параметри, ако драйверът ги позволява
     *
     * @param stdClass $data
     *
     * @return core_ET|null
     */
    protected function renderCustomParams($data)
    {
        if (empty($this->allowCustomParams)) {

            return null;
        }

        // Ако ембедъра няма интерфейса за артикул, то към него немогат да се променят параметрите
        if (!cls::haveInterface('cat_ProductAccRegIntf', $data->Embedder)) {
            $data->noChange = true;
        }

        // Рендираме параметрите винаги ако сме към артикул или ако има записи
        if (($data->noChange ?? null) !== true || countR($data->params ?? array())) {

            return cat_products_Params::renderParams($data);
        }

        return null;
    }
    
    
    /**
     * Кои документи са използвани в полетата на драйвера
     */
    public function getUsedDocs()
    {
        return false;
    }


    /**
     * Връща задължителната основна мярка
     *
     * @param stdClass|null $rec
     * @return int|NULL - ид на мярката, или NULL ако може да е всяка
     */
    public function getDefaultUomId($rec = null)
    {
        return null;
    }


    /**
     * Връща материалите, необходими за производството на посоченото количество
     *
     * @param int $id
     * @param double $quantity
     *
     * @return array()
     */
    public function getMaterialsForProduction($id, $quantity)
    {
        $res = array();

        return $res;
    }


    /**
     * Връща иконата на драйвера
     *
     * @return string - пътя към иконата
     */
    public function getIcon()
    {
        return $this->icon;
    }
    
    
    /**
     * След рендиране на единичния изглед
     *
     * @param cat_ProductDriver $Driver
     * @param embed_Manager     $Embedder
     * @param core_ET           $tpl
     * @param stdClass          $data
     */
    public static function on_AfterRenderSingle(cat_ProductDriver $Driver, embed_Manager $Embedder, &$tpl, $data)
    {
        $nTpl = $Driver->renderProductDescription($data);
        $rec = $data->rec;

        // Ако режима е за показване на сравнения при клониране
        if(!empty($data->_showDiff) && !empty($rec->clonedFromId)){

            // Подготвя се изгледа на оригиналния артикул и се показват разликите спрямо него
            $clonedRec = $Embedder->fetch($rec->clonedFromId);
            $cloneData = (object)array('rec' => $clonedRec);
            $Embedder->prepareSingle($cloneData);
            $cTpl = $Driver->renderProductDescription($cloneData);
            $nTpl = lib_Diff::getDiff($cTpl->getContent(), $nTpl->getContent());
        }

        $tpl->append($nTpl, 'innerState');
    }
    
    
    /**
     * Рендиране на описанието на драйвера
     *
     * @param stdClass $data
     *
     * @return core_ET $tpl
     */
    public function renderProductDescription($data)
    {
        if (empty($data->defaultTpl)) {
            $tpl = new ET(tr("|*
                    <div class='groupList'>
                        <div class='richtext' style='margin-top: 5px; font-weight:bold;'>[#title#]</div>
                        <!--ET_BEGIN info-->
                        <div style='margin-top:5px;'>[#info#]</div>
                        <!--ET_END info-->
						<table class = 'no-border small-padding' style='margin-bottom: 5px;'>
							[#INFO#]
						</table>
					</div>
					[#ROW_AFTER#]
					[#COMPONENTS#]
				"));
        } else {
            $tpl = $data->defaultTpl;
        }
        $title = tr($this->singleTitle ?? $this->title ?? '');
        $tpl->append($title, 'title');

        $form = cls::get('core_Form');
        $this->addFields($form);
        $driverFields = $form->fields;
        $tpl->replace($data->row->info ?? null, 'info');

        if (is_array($driverFields)) {
            $usedGroups = core_Form::getUsedGroups($form, $driverFields, $data->rec, $data->row, 'single');
            $lastGroup = null;
            
            foreach ($driverFields as $name => $field) {
                if (($field->single ?? null) != 'none' && isset($data->row->{$name})) {
                    $caption = $field->caption;
                    
                    if (strpos($caption, '->')) {
                        list($group, $caption) = explode('->', $caption);
                        
                        // Групите, които не се използват - не се показват
                        if (!isset($usedGroups[$group])) {
                            continue;
                        }
                        
                        $group = tr($group);
                        if ($group != $lastGroup) {
                            $dhtml = "<tr><td colspan='3' class='productGroupInfo'>{$group}</td></tr>";
                            $tpl->append($dhtml, 'INFO');
                        }
                        
                        $lastGroup = $group;
                    }
                    
                    $caption = tr($caption);
                    $unit = tr($field->unit ?? '');
                    
                    if ($inlineTo = ($field->inlineTo ?? null)) {
                        $dhtml = new ET(" {$caption} " . $data->row->{$name} . " {$unit}");
                        $tpl->prepend($dhtml, $inlineTo);
                    } else {
                        if (($field->singleCaption ?? null) == '@') {
                            $dhtml = new ET("<tr><td>&nbsp;&nbsp;</td><td colspan=2 style='padding-left:5px; font-weight:bold;'>" . $data->row->{$name} . " {$unit}[#{$name}#]</td></tr>");
                        } elseif (($field->singleCaption ?? null)) {
                            $caption = tr(($field->singleCaption ?? null));
                        } else {
                            $dhtml = new ET("<tr><td class='nowrap'>&nbsp;-&nbsp;</td> <td> {$caption}:</td><td style='padding-left:5px; font-weight:bold;'>" . $data->row->{$name} . " {$unit}[#{$name}#]</td></tr>");
                        }
                        $tpl->append($dhtml, 'INFO');
                    }
                }
            }
        }
        
        $paramTpl = $this->renderCustomParams($data);
        if ($paramTpl) {
            $tpl->append($paramTpl, 'ROW_AFTER');
        }

        return $tpl;
    }


    /**
     * Връща информация за какви дефолт задачи за производство могат да се създават по артикула
     *
     * @param mixed $jobRec   - ид или запис на задание
     * @param float $quantity - к-во за произвеждане
     *
     * @return array $drivers - масив с информация за драйверите, с ключ името на масива
     *               o title                          - дефолт име на задачата, най добре да е името на крайния артикул / името заготовката
     *               o plannedQuantity                - планирано к-во в основна опаковка
     *               o productId                      - ид на артикул
     *               o packagingId                    - ид на опаковка
     *               o quantityInPack                 - к-во в 1 опаковка
     *               o products                       - масив от масиви с продуктите за влагане/произвеждане/отпадане
     *               o timeStart                      - начало
     *               o timeDuration                   - продължителност
     *               o timeEnd                        - край
     *               o fixedAssets                    - списък (кейлист) от оборудвания
     *               o employees                      - списък (кейлист) от служители
     *               o storeId                        - склад
     *               o indTime                        - норма
     *               o centerId                       - център на производство
     *               o indPackagingId                 - опаковка/мярка за норма
     *               o indTimeAllocation              - начин на отчитане на нормата
     *               o showadditionalUom              - какъв е режима за изчисляване на теглото
     *               o description                    - забележки
     *               o wasteProductId             - ид на шаблон за етикет
     *               o wasteStart                 - ид на шаблон за етикет
     *               o wastePercent                 - ид на шаблон за етикет
     *               - array input        - масив отматериали за влагане
     *                  o productId      - ид на материал
     *                  o packagingId    - ид на опаковка
     *                  o quantityInPack - к-во в 1 опаковка
     *                  o packQuantity   - общо количество от опаковката
     *               - array production   - масив от производими артикули
     *                  o productId      - ид на заготовка
     *                  o packagingId    - ид на опаковка
     *                  o quantityInPack - к-во в 1 опаковка
     *                  o packQuantity   - общо количество от опаковката
     *               - array waste        - масив от отпадъци
     *                  o productId      - ид на отпадък
     *                  o packagingId    - ид на опаковка
     *                  o quantityInPack - к-во в 1 опаковка
     *                  o packQuantity   - общо количество от опаковката
     */
    public function getDefaultProductionTasks($jobRec, $quantity = 1)
    {
        return array();
    }
    
    
    /**
     * Връща дефолтното име на артикула
     *
     * @param stdClass $rec
     *
     * @return NULL|string
     */
    public function getProductTitle($rec)
    {
    }
    
    
    /**
     * Връща данни за дефолтната рецепта за артикула
     *
     * @param stdClass $rec - запис
     *
     * @return FALSE|array
     *                     ['quantity'] - К-во за което е рецептата
     *                     ['expenses'] - % режийни разходи
     *                     ['materials'] array
     *                     o code              string          - Код на материала
     *                     o baseQuantity      double          - Начално количество на вложения материал
     *                     o propQuantity      double          - Пропорционално количество на вложения материал
     *                     o type              input|pop|stage - вида на записа материал|отпадък|етап
     *                     o parentResourceId  string          - ид на артикула на етапа
     *                     o expenses          double          - % режийни разходи
     *
     */
    public function getDefaultBom($rec)
    {
        return false;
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
        return null;
    }
    
    
    /**
     * Записа на рецептата на артикула, ако няма на прототипния, ако има
     * 
     * @param int|stdClass $productId - ид на артикул
     * 
     * @return boolean|stdClass $bomRec - запис на рецепта
     */
    public function getBomForPrice($productId)
    {
        // Търсим първо активната търговска рецепта, ако няма търсим активната работна
        $bomRec = false;
        $productRec = cat_Products::fetchRec($productId, 'proto,id');
        
        if(isset($productRec->id)){
            $bomRec = cat_Products::getLastActiveBom($productRec->id, 'sales,production');
        }
       
        if (empty($bomRec) && isset($productRec->proto)) {
            $bomRec = $this->getBomForPrice($productRec->proto);
        }
        
        return $bomRec;
    }
    
    
    /**
     * Може ли драйвера автоматично да си изчисли себестойността
     *
     * @param mixed $productId - запис или ид
     *
     * @return bool
     */
    public function canAutoCalcPrimeCost($productId)
    {
        if(isset($productId)){
            
            // Ако има рецепта, може да се сметне цената
            $bomRec = $this->getBomForPrice($productId);
            if(is_object($bomRec)){
                
                return true;
            }
            
            // Ако няма рецепта, но артикула има прототип и той има цена по каталог
            $productRec = cat_Products::fetchRec($productId, 'proto,id');
            if(!empty($productRec->proto)){
                if(price_ListRules::getPrice(price_ListRules::PRICE_LIST_CATALOG, $productRec->proto)){
                    
                    return true;
                }
            }
            
            return is_object($bomRec);
        }
        
        return false;
    }
    
    
    /**
     * Връща дефолтната дефиниция за шаблон на партидна дефиниция
     *
     * @param mixed $id - ид или запис на артикул
     *
     * @return int - ид към batch_Templates
     */
    public function getDefaultBatchTemplate($id)
    {
    }
    
    
    /**
     * ХТМЛ представяне на артикула (img)
     *
     * @param int           $rec      - запис на артикул
     * @param embed_Manager $Embedder
     * @param array         $size     - размер на картинката
     * @param array         $maxSize  - макс размер на картинката
     *
     * @return string|NULL $preview - хтмл представянето
     */
    public function getPreview($rec, embed_Manager $Embedder, $size = array('280', '150'), $maxSize = array('550', '550'))
    {
    }
    
    
    /**
     * Добавя полетата на задачата за производство на артикула
     *
     * @param int           $id       - ид на артикул
     * @param core_Fieldset $fieldset - форма на задание
     */
    public function addTaskFields($id, core_Fieldset &$fieldset)
    {
    }
    
    
    /**
     * Метод позволяващ на артикула да добавя бутони към rowtools-а на документ
     *
     * @param int             $id          - ид на артикул
     * @param core_RowToolbar $toolbar     - тулбара
     * @param mixed           $detailClass - класа детаила на документа
     * @param int             $detailId    - ид на детайла на документа
     *
     * @return void
     */
    public function addButtonsToDocToolbar($id, core_RowToolbar &$toolbar, $detailClass, $detailId)
    {
        if (Mode::is('text', 'xhtml') || Mode::is('text', 'plain') || Mode::is('pdf') || Mode::is('printing') || $detailClass == 'pos_ReceiptDetails') return;

        $Detail = cls::get($detailClass);
        $Master = cls::get($detailClass)->Master;
        $dRec = $Detail->fetch($detailId);
        $packQuantity = $dRec->packQuantity ?? null;
        if($Detail instanceof deals_InvoiceDetail){
            $packQuantity = $dRec->quantity;
        }

        $folderId = $Master->fetchField($dRec->{$Detail->masterKey}, 'folderId');
        if(haveRole('partner') && marketing_Inquiries2::haveRightFor('add', (object)array('folderId' => $folderId, 'innerClass' => $this->getClassId()))){
            $hint = 'Ново запитване за този артикул||New inquiry about this product';
            $toolbar->addLink('Ново запитване||New inquiry', array('marketing_Inquiries2', 'add', 'folderId' => $folderId, 'innerClass' => $this->getClassId(), 'proto' => $id, 'quantity1' => $packQuantity, 'ret_url' => true),
                array('ef_icon' => 'img/16/comment_add.png', 'title' => $hint, 'aria-label' => tr($hint)));
        }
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
    }


    /**
     * Връща минималното количество за поръчка
     *
     * @param int|NULL $id   - ид на артикул
     * @param string $action - дали да е за продажба или покупка
     * @param array $params  - масив от параметри
     *
     * @return float|NULL - минималното количество в основна мярка, или NULL ако няма
     */
    public function getMoq($id = null, $action = 'sell', $params = array())
    {
    }
    
    
    /**
     * Връща броя на количествата, които ще се показват в запитването
     *
     * @return int|NULL - броя на количествата в запитването
     */
    public function getInquiryQuantities()
    {
    }
    
    
    /**
     * Връща дефолтните опаковки за артикула
     *
     * @param mixed $rec - запис на артикула
     *
     * @return array - масив с дефолтни данни за опаковките
     *
     * 		o boolean justGuess   - дали е задължителна
     * 		o int     packagingId - ид на мярка/опаковка
     * 		o double  quantity    - количество
     * 		o boolean isBase      - дали опаковката е основна
     * 		o double  tareWeight  - тара тегло
     * 		o double  sizeWidth   - широчина на опаковката
     * 		o double  sizeHeight  - височина на опаковката
     * 		o double  sizeDepth   - дълбочина на опаковката
     */
    public function getDefaultPackagings($rec)
    {
        return array();
    }
    
    
    /**
     * Допълнителните условия за дадения продукт,
     * които автоматично се добавят към условията на договора
     *
     * @param stdClass    $rec     - ид/запис на артикул
     * @param string      $docType - тип на документа sale/purchase/quotation
     * @param string|NULL $lg      - език
     */
    public function getConditions($rec, $docType, $lg = null)
    {
        return array();
    }
    
    
    /**
     * Връща хеша на артикула (стойност която показва дали е уникален)
     *
     * @param embed_Manager $Embedder - Ембедър
     * @param mixed         $rec      - Ид или запис на артикул
     *
     * @return NULL|string - Допълнителните условия за дадения продукт
     */
    public function getHash(embed_Manager $Embedder, $rec)
    {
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
        return array();
    }
    
    
    /**
     * Връща допълнителен текст, който да се показва към забележките на показването на артикула в документ
     *
     * @param mixed  $productId    - ид или запис на артикул
     * @param string $documentType - public или internal или invoice
     *
     * @return string - допълнителния текст, специфичен за документа
     */
    public function getAdditionalNotesToDocument($productId, $documentType)
    {
    }


    /**
     * Групи свързани артикули, през които могат да се добавят артикули в документите
     *
     * @param int $productId - ид на артикул
     *
     * @return array - [ключ на група] => заглавие на групата
     */
    public function getRelatedProductGroups($productId)
    {
        return array();
    }


    /**
     * Свързаните артикули от избраната група
     *
     * @param int    $productId - ид на артикул
     * @param string $groupKey  - ключ на група от getRelatedProductGroups()
     *
     * @return array - [ид на артикул] => заглавие
     */
    public function getRelatedProductsByGroup($productId, $groupKey)
    {
        return array();
    }
    
    
    /**
     * Може ли в артикула да се начислява транспорт към цената му
     *
     * @param mixed $productId - ид или запис на артикул
     *
     * @return bool
     */
    public function canCalcTransportFee($productId)
    {
        return true;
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
    }
    
    
    /**
     * Връща сериен номер според източника
     *
     * @param mixed $id             - ид или запис на артикул
     * @param mixed $sourceClassId  - клас
     * @param mixed $sourceObjectId - ид на обект
     *
     * @return string|null $serial  - генериран сериен номер или null ако не може
     */
    public function generateSerial($id, $sourceClassId = null, $sourceObjectId = null)
    {
        return cat_Serials::generateSerial($sourceClassId, $sourceObjectId);
    }
    
    
    /**
     * Регистрира дадения сериен номер, към обекта (ако има)
     *
     * @param mixed    $id             - ид или запис на артикул
     * @param mixed    $serial         - сериен номер
     * @param mixed    $sourceClassId  - клас на обекта
     * @param int|NULL $sourceObjectId - ид на обекта
     */
    public function assignSerial($id, $serial, $sourceClassId = null, $sourceObjectId = null)
    {
        cat_Serials::assignSerial($serial, $sourceClassId, $sourceObjectId);

        return $serial;
    }
    
    
    /**
     * Записа на артикула отговарящ на серийния номер
     *
     * @param int $serial
     *
     * @return stdClass|NULL
     */
    public function getRecBySerial($serial)
    {
        if ($sRec = cat_Serials::getRecBySerial($serial)) {
            if (cls::load($sRec->sourceClassId, true)) {
                $Source = cls::get($sRec->sourceClassId);
                if ($Source->getField('productId', false)) {
                    $sourceRec = $Source->fetch($sRec->sourceObjectId);
                    $productId = $sourceRec->productId;
                    if($Source instanceof planning_Tasks){
                        if($sourceRec->isFinal == 'yes'){
                            $productId = planning_Jobs::fetchField("#containerId = {$sourceRec->originId}", 'productId');
                        }

                        // Ако серийния номер е от оттеглен прогрес - все едно го няма
                        $dRec = planning_ProductionTaskDetails::getQuery();
                        $dRec->where(array("#serial = '[#1#]' AND #taskId = {$sourceRec->id} AND #productId = {$productId} AND #state != 'rejected'", $serial));
                        if(!$dRec->count()){
                            $productId = null;
                        }
                    }

                    if ($productId) return cat_Products::fetch($productId);
                }
            }
        }
    }
    
    
    /**
     * Канонизиране генерирания номер
     *
     * @param string $serial
     *
     * @return string
     */
    public function canonizeSerial($id, $serial)
    {
        return cat_Serials::canonize($serial);
    }
    
    
    /**
     * Проверяване на серийния номер
     *
     * @param string $serial
     *
     * @return string
     */
    public function checkSerial($id, $serial, &$error)
    {
        return cat_Serials::check($serial, $error);
    }
    
    
    /**
     * Връща сложността на артикула
     *
     * @param mixed $rec
     *
     * @return int
     */
    public function getDifficulty($rec)
    {
        return 1;
    }
    
    
    /**
     * Надценка на делтата
     *
     * @param mixed $rec
     *
     * @return int
     */
    public function getDeltaSurcharge($rec)
    {
        return 1;
    }
    
    
    /**
     * Добавя ключови думи за пълнотекстово търсене
     */
    public static function on_AfterGetSearchKeywords(cat_ProductDriver $Driver, embed_Manager $Embedder, &$res, $rec)
    {
        $searchFields = arr::make($Driver->searchFields, true);
        if(countR($searchFields)){
            $fieldRows = $Embedder->recToVerbal($rec, $searchFields);
            
            foreach ($searchFields as $field){
                if(!empty($rec->{$field})){
                    $verbalVal = $fieldRows->{$field};
                    $res .= ' ' . plg_Search::normalizeText(strip_tags($verbalVal));
                }
            }
        }

        if(!empty($res)){
            if (preg_match('/(\\d{1,6})[xh](\\d{1,6})([xh](\\d{1,6})|) /i', $res, $matches)) {
                $res .= ' ' . $matches[1] . ' ' . $matches[2] . ' ' . ($matches[4] ?? '');
            }
        }
    }
    
    
    /**
     * Какви са дефолтните количества на артикула за офертата
     * 
     * @param embed_Manager $Embedder
     * @param stdClass $rec
     * @return array $res
     */
    public function getQuantitiesForQuotation($Embedder, $rec)
    {
        $res = array();
        
        if(cls::haveInterface('cat_ProductAccRegIntf', $Embedder)){
            if(isset($rec->originId)){
                $origin = doc_Containers::getDocument($rec->originId);
                if($origin->haveInterface('marketing_InquiryEmbedderIntf')){
                    $originRec = $origin->fetch("quantity1,quantity2,quantity3");
                    
                    foreach (range(1, 3) as $i){
                        if(!empty($originRec->{"quantity{$i}"})){
                            $res[] = $originRec->{"quantity{$i}"};
                        }
                    }
                }
            }
        }
        
        return $res;
    }
    
    
    /**
     * Кои са свързаните задания за други артикули с този артикул
     * 
     * @param mixed $rec
     * 
     * @return array 
     */
    public function getLinkedJobRecs($id)
    {
        return array();
    }


    /**
     * Добавя полета към формата за запитване
     *
     * @param int $protoProductId
     * @param core_FieldSet $fieldset
     * @param array $existingFields
     *
     * @return void
     */
    public function addInquiryFields($protoProductId, core_FieldSet &$fieldset, $existingFields = array())
    {
        
    }
    
    
    /**
     * Взима шаблона за показване на допълнителните данни от запитването
     *
     * @param stdClass $rec
     *
     * @return core_ET
     */
    public function getInquiryDataTpl($rec)
    {
        return new core_ET("");
    }


    /**
     * Коя е втората мярка на артикула, ако има
     *
     * @param int $id   - ид
     * @return int|null - ид на втора мяркя или null, ако няма
     */
    public function getSecondMeasureId($id)
    {
        return null;
    }


    /**
     * Какъв текст да излиза в имейла за изходяща оферта за артикула
     *
     * @param int $productId
     * @param int $quotationId
     * @param string|null $lang
     * @return null|string
     */
    public function getQuotationEmailText($productId, $quotationId, $lang = null)
    {
        return null;
    }


    /**
     * Връща информация за данните за производството на артикула
     *
     * @param int $productId
     * @return array
     *          int|null    ['name']                  - наименование
     *          int|null    ['centerId']              - ид на център на дейност
     *          int|null    ['storeIn']               - ид на склад за засклаждане (ако е складируем)
     *          int|null    ['inputStores']           - ид на складове за влагане (ако е складируем)
     *          array|null  ['fixedAssets']           - масив от ид-та на оборудвания (@see planning_AssetResources)
     *          array|null  ['employees']             - масив от ид-та на оператори (@see planning_Hr)
     *          int|null    ['norm']                  - норма за производство
     *          int|null    ['normPackagingId']       - ид на опаковката/мярката на нормата
     *          int|null    ['labelPackagingId']      - ид на опаковка за етикет
     *          double|null ['labelQuantityInPack']   - к-во в опаковка за етикет
     *          string|null ['labelType']             - тип на етикета
     *          int|null    ['labelTemplate']         - шаблон за етикет
     *          array|null  ['planningParams']        - параметри за планиране
     *          array|null  ['actions']               - операции за планиране
     *          string      ['isFinal']               - дали е финална
     *          string      ['showPreviousJobField']  - дали да се изисква предходно задание
     *          string      ['wasteProductId']        - ид на отпадък
     *          string      ['wasteStart']            - начално количество отпадък
     *          string      ['wastePercent']          - процент отпадък
     *          string      ['calcWeightMode']        - изчисляване на тегло или не
     *          string      ['fastProgressBtn']       - да се показва ли бутон за бърз прогрес в листа на ПО
     *          string      ['mandatoryDocuments']    - задължителни документи
     *          text        ['description']           - описание на операцията
     *          int         ['supportSystemFolderId'] - папка за поддръжка
     */
    public function getProductionData($productId)
    {
        return static::getDefaultProductionData();
    }


    /**
     * Връща пълния празен шаблон за производствени данни.
     *
     * @return array
     */
    public static function getDefaultProductionData()
    {
        $res =  array_fill_keys(array(
            'name', 'centerId', 'storeIn', 'inputStores', 'fixedAssets', 'employees',
            'norm', 'normPackagingId', 'labelPackagingId', 'labelQuantityInPack',
            'labelType', 'labelTemplate', 'planningParams', 'actions', 'isFinal',
            'showPreviousJobField', 'wasteProductId', 'wasteStart', 'wastePercent',
            'calcWeightMode', 'fastProgressBtn', 'mandatoryDocuments', 'description',
            'supportSystemFolderId', 'offsetAfter'
        ), null);
        $res['planningParams'] = array();

        return $res;
    }


    /**
     * Връща стойностите по подразбиране за техническа спецификация (TDS) на артикула
     *
     * @param int|stdClass $rec  - ид или запис на артикул
     * @param string       $lang - език на документа (bg|en)
     *
     * @return array
     * @see cat_ProductDriverIntf::getTdsData()
     */
    public function getTdsData($rec, $lang)
    {
        $rec = cat_Products::fetchRec($rec);
        $res = static::getDefaultTdsData();

        // Нетото на 1-ца - от мярката, опаковките или параметрите за тегло
        $weightKg = cat_Products::convertToUom($rec->id, 'kg');
        if (is_numeric($weightKg) && $weightKg > 0) {
            $res['unitWeight'] = round($weightKg * 1000, 2);
        }

        $countryId = cat_Products::getParams($rec->id, 'originCountry');
        if (empty($countryId)) {
            $countryId = crm_Companies::fetchOwnCompany()->countryId ?? null;
        }
        if (!empty($countryId)) {
            $res['originCountry'] = drdata_Countries::fetchField($countryId, ($lang == 'bg') ? 'commonNameBg' : 'commonName');
        }

        $expiryTime = cat_Products::getParams($rec->id, 'expiryTime');
        if (!empty($expiryTime)) {
            $res['storageConditions'] = tr('Срок на годност') . ': ' . core_Type::getByName('time')->toVerbal($expiryTime);
        }

        $res['foodContactStatus'] = 'notSpecified';

        return $res;
    }


    /**
     * Връща празен шаблон с данните за техническа спецификация (TDS)
     *
     * @return array
     */
    public static function getDefaultTdsData()
    {
        return array_fill_keys(array(
            'unitWeight', 'originCountry', 'intendedUse', 'useRestrictions', 'foodContactStatus',
            'countriesOfUse', 'recycledContent', 'recyclability', 'complianceDeclarationIds',
            'certifications', 'complianceDocuments', 'storageConditions', 'packagingDescription',
            'tolerances'
        ), null);
    }


    /**
     * Връща масив с файловете цитирани в артикула
     *
     * @param int|stdClass $id - ид или запис
     * @return array           - масив от файл хендлъри и имена
     */
    public function getLinkedFiles($id)
    {
        return array();
    }


    /**
     * Кои папки да се игнорират при избор на шаблонни артикули
     *
     * @return array
     */
    public function getFoldersToIgnoreTemplates()
    {
        return array();
    }


    /**
     * Достъпните шаблони
     */
    public static function on_AfterGetPrototypes(cat_ProductDriver $Driver, embed_Manager $Embedder, &$res, $rec)
    {
        $ignoreFolderIds = $Driver->getFoldersToIgnoreTemplates();

        if(countR($ignoreFolderIds)){

            // Премахване на шаблоните от избраната категория за създаване на шаблонни артикули с рецепта
            $pQuery = cat_Products::getQuery();
            $pQuery->where("#innerClass={$Driver->getClassId()} AND #state = 'template'");
            $pQuery->in('folderId', $ignoreFolderIds);
            $pQuery->show('id');
            $skipIds = arr::extractValuesFromArray($pQuery->fetchAll(), 'id');
            $res = array_diff_key($res, $skipIds);
        }
    }


    /**
     * Ивент след промяна на състоянието на артикула
     *
     * @param cat_ProductDriver $Driver
     * @param embed_Manager $Embedder
     * @param int $id
     * @param core_Master $masterMvc
     * @param int $masterId
     * @param core_Detail $DetailMvc
     * @param int $detailId
     * @param string $action
     * @return void
     */
    protected static function on_AfterDocumentInWhichIsUsedHasChangedState(cat_ProductDriver $Driver, embed_Manager $Embedder, $id, $masterMvc, $masterId, $DetailMvc, $detailId, $action)
    {

    }


    /**
     * Преди рендиране на сингъла
     *
     * @param cat_ProductDriver $Driver
     * @param embed_Manager $Embedder
     * @param $tpl
     * @param $data
     * @return void
     * @throws core_exception_Break
     */
    protected static function on_BeforeRenderSingle(cat_ProductDriver $Driver, embed_Manager $Embedder, &$tpl, &$data)
    {
        $rec = &$data->rec;
        $row = &$data->row;

        // Ако артикулът е клониран да се показва бутон за сравнение на промените
        if(isset($rec->clonedFromId) && !Mode::isReadOnly()) {
            $cUrl = getCurrentUrl();
            $showDiff = Request::get("cloneDiff{$rec->containerId}");
            if($showDiff){
                $data->_showDiff = true;
                unset($cUrl["cloneDiff{$rec->containerId}"]);
                $changeIcon = "img/16/checked-green.png";
                $changeTitle = 'Скриване на разликите с оригинала';
            } else {
                unset($data->_showDiff);
                $cUrl["cloneDiff{$rec->containerId}"] = true;
                $changeIcon = "img/16/checked-not-green.png";
                $changeTitle = 'Показване на разликите с оригинала';
            }
            $row->clonedFromId = ($row->clonedFromId ?? '') . "&nbsp;" . ht::createLink('', $cUrl, false, "title={$changeTitle},ef_icon={$changeIcon}")->getContent();
        }
    }


    /**
     * Връща стойноста за показване на параметъра cond_type_Product
     *
     * @param mixed $domainClass
     * @param mixed $domainId
     * @param int $value
     * @param string $showVal
     * @return void
     */
    public function getProductParamValueDisplay($domainClass, $domainId, $value, $showVal)
    {
        if($showVal == 'info'){
            Mode::push('text', 'plain');
            $lg = core_Lg::getCurrent();
            if($lg != 'bg'){
                $valueRec = cat_Products::fetch($value);
                if(!empty($valueRec->infoInt)){
                    $title = core_Type::getByName('richtext')->toVerbal(trim($valueRec->infoInt));
                }
            }
            if(empty($title)){
                $title = trim(cat_Products::getVerbal($value, 'info'));
            }
            Mode::pop('text');
        }

        return !empty($title) ? $title : cat_Products::getTitleById($value);
    }
}
