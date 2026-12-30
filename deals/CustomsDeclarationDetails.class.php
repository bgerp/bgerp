<?php


/**
 * Абстрактен клас за редовете (стоките) на митническите декларации
 *
 *
 * @category  bgerp
 * @package   deals
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
abstract class deals_CustomsDeclarationDetails extends doc_Detail
{
    /**
     * Ключ към мастъра
     */
    public $masterKey = 'declarationId';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'no_one';


    /**
     * Полето за инструментите на реда
     */
    public $rowToolsField = 'RowNumb';


    /**
     * Поле за мярката - теглата се смятат от store_plg_TransportDataDetail
     */
    public $packagingFld = 'measureId';


    /**
     * Сумите на реда - пазят се в основна валута
     */
    public $amountFields = 'invoiceAmount,additions,customsValue,statisticalValue';


    /**
     * Сумите във валутата на декларацията - във формата са FNC полета "{поле}InCurrency" (@see setAmountsFromInput)
     * Останалите са в основна валута, както са в митническата декларация
     */
    public $currencyAmountFields = 'invoiceAmount';


    /**
     * Сумите, на които ставката е подсказка (сума => ставка)
     */
    public $amountRateHints = array();


    /**
     * Полета, които трябва да са попълнени (може и 0) преди активиране
     */
    public $mandatoryOnActivation = array();


    /**
     * Полетата, които се записват при активиране, ако не са попълнени (@see setLiveValues)
     */
    public $liveFields = 'tariffCode,originCountryId';


    /**
     * Сумите, показвани една под друга в обща колона (колона => поле => надпис)
     */
    public $amountColumns = array('values' => array('invoiceAmount' => 'Фактурна', 'additions' => 'Добавки', 'customsValue' => 'Митническа'));


    /**
     * Полетата, показвани под описанието (поле => надпис)
     */
    public $descriptionFields = array('tariffCode' => 'Код по КН/TARIC', 'originCountryId' => 'Произход');


    /**
     * Копие на реда със сумите във валутата на декларацията (@see $currencyAmountFields)
     *
     * @param stdClass $rec
     * @return stdClass
     */
    public function getRecInCurrency($rec)
    {
        $res = clone $rec;
        $rate = deals_CustomsDeclarationMaster::getAmountRate($this->Master->fetch($rec->{$this->masterKey}));
        foreach (arr::make($this->currencyAmountFields) as $fld) {
            if (isset($res->{$fld})) {
                $res->{$fld} = round($res->{$fld} / $rate, 2);
            }
        }

        return $res;
    }


    /**
     * Допълва непопълнените стойности на реда с текущите - кодът по КН и произходът са от артикула
     *
     * @param stdClass $dRec - ред на декларацията
     * @param stdClass $masterRec - декларацията
     * @return void
     */
    public function setLiveValues($dRec, $masterRec)
    {
        if (empty($dRec->productId)) {

            return;
        }

        foreach (array('tariffCode' => 'customsTariffNumber', 'originCountryId' => 'originCountry') as $fld => $paramSysId) {
            if (empty($dRec->{$fld})) {
                $dRec->{$fld} = cat_Products::getParams($dRec->productId, $paramSysId);
            }
        }
    }


    /**
     * Защо задължителното поле не може да се допълни автоматично
     *
     * @param string $fld
     * @param stdClass $liveRec - ред с текущите стойности (@see setLiveValues)
     * @return string|null
     */
    protected function getMissingValueError($fld, $liveRec)
    {
        return null;
    }


    /**
     * Полетата на модела
     *
     * @param core_Mvc $mvc
     */
    protected static function setDetailFields($mvc)
    {
        $mvc->FLD('productId', 'key2(mvc=cat_Products,select=name,selectSourceArr=cat_Products::getProductOptions,allowEmpty,hasProperties=canStore,maxSuggestions=100,forceAjax)', 'class=w100,caption=Артикул,mandatory,silent,removeAndRefreshForm=tariffCode|originCountryId|description|measureId');
        $mvc->FLD('quantity', 'double(smartRound,min=0)', 'caption=К-во');
        $mvc->FLD('measureId', 'key(mvc=cat_UoM,select=shortName,allowEmpty)', 'caption=Мярка,smartCenter');
        $mvc->FLD('invoiceAmount', 'double(decimals=2)', 'caption=Стойност->Фактурна,input=none');

        // Фактурната стойност се пази в основна валута, а във формата е във валутата на декларацията
        $mvc->FNC('invoiceAmountInCurrency', 'double(decimals=2)', 'caption=Стойност->Фактурна,input');
        $mvc->FLD('additions', 'double(decimals=2)', 'caption=Стойност->Добавки,hint=Добавяния/приспадания - транспорт|*, |застраховка и др|*.');
        $mvc->FLD('customsValue', 'double(decimals=2,min=0)', 'caption=Стойност->Митническа,hint=Ако е празно се смята от фактурната по курса и добавките');
        $mvc->FLD('statisticalValue', 'double(decimals=2,min=0)', 'caption=Стойност->Статистическа');
    }


    /**
     * Допълнителните полета - след сумите на наследника, за да са точно преди логистичната информация
     *
     * @param core_Mvc $mvc
     */
    protected static function setAdditionalFields($mvc)
    {
        $mvc->FLD('description', 'text(rows=2,viewrows=8)', 'caption=Допълнително->Описание,mandatory,hint=Както е в декларацията,tdClass=productCell leftCol wrap customsDescriptionCell');
        $mvc->FLD('tariffCode', 'varchar', 'caption=Допълнително->Код по КН/TARIC,smartCenter,silent');
        $mvc->FLD('originCountryId', 'key(mvc=drdata_Countries,select=commonName,selectBg=commonNameBg,allowEmpty)', 'caption=Допълнително->Произход,smartCenter,silent');
    }


    /**
     * Описанието по подразбиране - името на артикула на български, както се подава декларацията
     *
     * @param int|stdClass $product - ид или запис на артикул
     * @return string
     */
    public static function getDefaultDescription($product)
    {
        core_Lg::push('bg');
        try {

            return cat_Products::getTitleById($product, false);
        } finally {
            core_Lg::pop();
        }
    }


    /**
     * Извиква се след подготовката на формата
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $masterRec = $data->masterRec;

        $baseCurrencyCode = acc_Periods::getBaseCurrencyCode($masterRec->valior);
        $currencyCode = !empty($masterRec->invoiceCurrencyId) ? $masterRec->invoiceCurrencyId : $baseCurrencyCode;
        $currencyRec = !empty($form->rec->id) ? $mvc->getRecInCurrency($form->rec) : null;
        $currencyFields = arr::make($mvc->currencyAmountFields, true);
        foreach (arr::make($mvc->amountFields) as $fld) {
            if (!isset($currencyFields[$fld])) {
                $form->setField($fld, "unit={$baseCurrencyCode}");
                continue;
            }
            $form->setField("{$fld}InCurrency", "unit={$currencyCode}");
            if (is_object($currencyRec)) {
                $form->rec->{"{$fld}InCurrency"} = $currencyRec->{$fld} ?? null;
            }
        }

        // Без въведена митническата стойност се смята от фактурната и добавките (@see setCustomsValueFromInvoice)
        $form->setField('customsValue', array('placeholder' => tr('Автоматично')));

        // Празните код и произход се взимат от артикула при активиране
        if (!empty($form->rec->productId)) {
            $form->setDefault('description', self::getDefaultDescription($form->rec->productId));
            $form->setDefault('measureId', cat_Products::fetchField($form->rec->productId, 'measureId'));

            cat_Params::setFieldTypeFromParam($form, 'tariffCode', 'customsTariffNumber', $form->rec->productId);
            $tariffCode = cat_Products::getParams($form->rec->productId, 'customsTariffNumber');
            if (!empty($tariffCode)) {
                $form->setField('tariffCode', array('placeholder' => $tariffCode));
            }

            $originCountryId = cat_Products::getParams($form->rec->productId, 'originCountry');
            if (!empty($originCountryId)) {
                $form->setField('originCountryId', array('placeholder' => drdata_Countries::getCountryName($originCountryId)));
            }
        }
    }


    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) {

            return;
        }

        $rec = $form->rec;
        $rec->tariffCode = trim($rec->tariffCode ?? '');
        if ($rec->tariffCode === '') {
            $rec->tariffCode = null;
        }

        // Празните код и произход се взимат от артикула - задължителни са, ако и там ги няма
        $emptyFields = array();
        $liveRec = clone $rec;
        $mvc->setLiveValues($liveRec, $mvc->Master->fetch($rec->{$mvc->masterKey}));
        foreach (array('tariffCode', 'originCountryId') as $fld) {
            if (empty($liveRec->{$fld})) {
                $emptyFields[] = $fld;
            }
        }

        // Въведена нула е попълнена стойност
        foreach ($mvc->mandatoryOnActivation as $fld) {
            if (!isset($liveRec->{$fld})) {
                $emptyFields[] = $fld;
            }
        }
        foreach ($emptyFields as $fld) {
            $caption = str_replace('->', '|* » |', $form->getField($fld)->caption);
            $error = $mvc->getMissingValueError($fld, $liveRec);
            $form->setError($fld, !empty($error) ? "{$error}|*!" : "Непопълнено задължително поле|* <b>'|{$caption}|*'</b>!");
        }

        static::setAmountsFromInput($mvc, $form);
    }


    /**
     * Преди запис - когато не се въвежда, статистическата стойност е митническата
     */
    protected static function on_BeforeSave($mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        if (($mvc->getField('statisticalValue')->input ?? null) == 'none') {
            $rec->statisticalValue = $rec->customsValue ?? null;
        }
    }


    /**
     * Сумите от формата във валутата се обръщат в основна валута в полетата на модела
     * Вика се и от наследниците, преди да смятат сумите от тях
     *
     * @param core_Mvc $mvc
     * @param core_Form $form
     * @return void
     */
    protected static function setAmountsFromInput($mvc, $form)
    {
        $rec = $form->rec;
        $rate = deals_CustomsDeclarationMaster::getAmountRate($mvc->Master->fetch($rec->{$mvc->masterKey}));
        $oldRec = !empty($rec->id) ? $mvc->fetch($rec->id) : null;
        $oldCurrencyRec = is_object($oldRec) ? $mvc->getRecInCurrency($oldRec) : null;
        foreach (arr::make($mvc->currencyAmountFields) as $fld) {
            $value = $rec->{"{$fld}InCurrency"} ?? null;
            if (!isset($value)) {
                $rec->{$fld} = null;
                continue;
            }

            // Непроменената сума остава същата, без грешка от закръглянето във валутата
            if (is_object($oldCurrencyRec) && isset($oldRec->{$fld}) && $value == $oldCurrencyRec->{$fld}) {
                $rec->{$fld} = $oldRec->{$fld};
            } else {
                $rec->{$fld} = $value * $rate;
            }
        }

        // Сметнатата и непроменена на ръка митническа стойност следва фактурната и добавките
        if (isset($oldRec->invoiceAmount, $oldRec->customsValue, $rec->invoiceAmount, $rec->customsValue) && $rec->customsValue == $oldRec->customsValue && $oldRec->customsValue == self::calcCustomsValue($oldRec)) {
            if (($rec->statisticalValue ?? null) == $rec->customsValue) {
                $rec->statisticalValue = null;
            }
            $rec->customsValue = null;
        }

        static::setCustomsValueFromInvoice($mvc, $form);
        if (isset($rec->customsValue) && !isset($rec->statisticalValue)) {
            $rec->statisticalValue = $rec->customsValue;
        }
    }


    /**
     * Празната митническа стойност = фактурната по курса + добавките (в основна валута)
     *
     * @param core_Mvc $mvc
     * @param core_Form $form
     * @return void
     */
    protected static function setCustomsValueFromInvoice($mvc, $form)
    {
        $rec = $form->rec;
        if (isset($rec->customsValue)) {

            return;
        }

        if (isset($rec->invoiceAmount)) {
            $rec->customsValue = self::calcCustomsValue($rec);
        } else {
            $form->setError('customsValue,invoiceAmountInCurrency', 'Въведете митническата стойност или фактурната|*!');
        }
    }


    /**
     * Митническата стойност от фактурната и добавките - както я смята митницата
     *
     * @param stdClass $rec - ред на декларацията
     * @return float
     */
    public static function calcCustomsValue($rec)
    {
        return round(round($rec->invoiceAmount ?? 0, 2) + ($rec->additions ?? 0), 2);
    }


    /**
     * Кодът с хинта на митническия код на артикула отпред - описанието или предупреждение (@see cond_type_Varchar::getSelectHint)
     *
     * @param int    $productId - артикул
     * @param string $code      - код
     * @param mixed  $verbal    - показваната стойност
     *
     * @return core_ET|false - false, ако няма хинт
     */
    protected static function getTariffCodeVerbal($productId, $code, $verbal)
    {
        $tariffParamId = cat_Params::fetchIdBySysId('customsTariffNumber');
        $paramRec = !empty($tariffParamId) ? cat_Params::fetch($tariffParamId) : null;
        $Driver = $paramRec ? cat_Params::getDriver($paramRec) : null;
        if (!$Driver || !cls::existsMethod($Driver, 'getSelectHint')) {

            return false;
        }

        $hint = $Driver->getSelectHint($paramRec, cat_Products::getClassId(), $productId, $code);
        if (!$hint) {

            return false;
        }

        if (!empty($hint['html'])) {

            return ht::createHint($verbal, new core_ET("<span class='customsCodeHint'>[#1#]</span>", $hint['html']), $hint['type'], false, array('isHtml' => true, 'aiHint' => $hint['aiHint']));
        }

        return ht::createHint($verbal, $hint['hint'], $hint['type'], false, array('aiHint' => $hint['aiHint']));
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        // Фактурната стойност е във валутата (с кода, ако не е основната), а ставките са подсказки (за Аида - бележки)
        if (!empty($rec->{$mvc->masterKey})) {
            $currencyRec = $mvc->getRecInCurrency($rec);
            $masterRec = $mvc->Master->fetch($rec->{$mvc->masterKey});
            $currencyCode = $masterRec->invoiceCurrencyId ?? null;
            $showCode = !empty($currencyCode) && $currencyCode != acc_Periods::getBaseCurrencyCode($masterRec->valior ?? null);
            foreach (arr::make($mvc->currencyAmountFields) as $fld) {
                if (!isset($rec->{$fld})) {
                    continue;
                }
                $row->{$fld} = $mvc->getFieldType($fld)->toVerbal($currencyRec->{$fld});
                if ($showCode) {
                    $row->{$fld} .= " <span class='cCode'>{$currencyCode}</span>";
                }
            }
        }
        foreach ($mvc->amountRateHints as $fld => $rateFld) {
            if (isset($rec->{$fld}, $rec->{$rateFld})) {
                $amountVerbal = $row->{$fld} ?? $mvc->getVerbal($rec, $fld);
                $rateVerbal = strip_tags((string) $mvc->getVerbal($rec, $rateFld));
                $aiCaption = ($rateFld == 'vatRate') ? 'VAT rate' : 'Duty rate';
                $row->{$fld} = ht::createHint($amountVerbal, "|Ставка|*: {$rateVerbal}", 'notice', false, array('aiHint' => "{$aiCaption} {$rateVerbal}"));
            }
        }

        if (!empty($rec->productId) && !Mode::isReadOnly()) {
            $row->productId = cat_Products::getHyperlink($rec->productId, true);

            // Описанието е с кратък линк към артикула (@see core_Master::getShortHyperlink)
            $productUrl = cat_Products::getSingleUrlArray($rec->productId);
            if (countR($productUrl) && isset($row->description)) {
                $row->description = ht::createLinkRef($row->description, $productUrl);
            }
        }

        // Във формата държавата е с името си, а в декларацията - с двубуквения код
        if (!empty($rec->originCountryId)) {
            $row->originCountryId = drdata_Countries::fetchField($rec->originCountryId, 'letterCode2');
        }

        // Докато е чернова, празните код и произход се показват от артикула
        if (!empty($rec->productId)) {
            $masterState = $mvc->Master->fetchField($rec->{$mvc->masterKey}, 'state');
            if (in_array($masterState, array('draft', 'pending'))) {
                $liveValues = array('tariffCode' => cat_Products::getParams($rec->productId, 'customsTariffNumber'), 'originCountryId' => cat_Products::getParams($rec->productId, 'originCountry'));
                foreach ($liveValues as $fld => $liveValue) {
                    if (empty($rec->{$fld}) && !empty($liveValue)) {
                        $row->{$fld} = ($fld == 'originCountryId') ? drdata_Countries::fetchField($liveValue, 'letterCode2') : $mvc->getFieldType($fld)->toVerbal($liveValue);
                        if (!Mode::isReadOnly()) {
                            // Описанието на кода е в хинт до този за активирането
                            $verbal = ($fld == 'tariffCode') ? static::getTariffCodeVerbal($rec->productId, $liveValue, "<span class='blueText'>{$row->{$fld}}</span>") : null;
                            $verbal = !empty($verbal) ? $verbal : "<span class='blueText'>{$row->{$fld}}</span>";
                            $verbal = ($verbal instanceof core_ET) ? $verbal->getContent() : $verbal;
                            $row->{$fld} = ht::createHint($verbal, 'Текущата стойност ще се запише към момента на активиране', 'notice', false);
                        }
                    }
                }
            }
        }

        // Записаният код - като в артикула, с пълното заглавие или предупреждение
        if (!empty($rec->tariffCode) && !empty($rec->productId) && !Mode::isReadOnly()) {
            $tariffVerbal = static::getTariffCodeVerbal($rec->productId, $rec->tariffCode, $row->tariffCode ?? $mvc->getVerbal($rec, 'tariffCode'));
            if (!empty($tariffVerbal)) {
                $row->tariffCode = $tariffVerbal;
            }
        }

        // Празните задължителни полета се открояват
        $mandatoryFields = array('tariffCode', 'originCountryId', 'customsValue');
        foreach ($mandatoryFields as $fld) {
            if (!empty($row->{$fld})) {
                continue;
            }
            if (empty($rec->{$fld}) && !Mode::isReadOnly()) {
                $row->{$fld} = "<span class='red nowrap'>N/A</span>";
            }
        }

        // Кодът по КН и произходът са под описанието, като във фактурата за митница
        if (isset($row->description)) {
            foreach ($mvc->descriptionFields as $fld => $caption) {
                if (empty($row->{$fld}) && !empty($rec->{$fld})) {
                    $row->{$fld} = $mvc->getVerbal($rec, $fld);
                }
                if (empty($row->{$fld})) {
                    continue;
                }
                $fieldVerbal = "<div class='nowrap'><span class='quiet small'>" . tr($caption) . "</span> {$row->{$fld}}</div>";
                if ($row->description instanceof core_ET) {
                    $row->description->append($fieldVerbal);
                } else {
                    $row->description .= $fieldVerbal;
                }
            }
        }

        // Сумите в общите колони - една под друга, в основна валута (без фактурната)
        // Митническата е сборът на горните, а след нея са данъците
        foreach ($mvc->amountColumns as $column => $captions) {
            $values = '';
            $afterTotal = false;
            foreach ($captions as $fld => $caption) {
                if (empty($row->{$fld}) && isset($rec->{$fld})) {
                    $row->{$fld} = $mvc->getVerbal($rec, $fld);
                }
                if (empty($row->{$fld})) {
                    continue;
                }
                $class = ($fld == 'customsValue') ? 'customsAmountsTotal' : ($afterTotal ? 'customsAmountsTax' : '');
                $afterTotal = ($fld == 'customsValue');
                $values .= "<tr class='{$class}'><td class='customsAmountsCaption'>" . tr($caption) . "</td><td>{$row->{$fld}}</td></tr>";
            }
            $row->{$column} = !empty($values) ? "<table class='customsAmounts'>{$values}</table>" : '';
        }
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if (in_array($action, array('add', 'edit', 'delete')) && isset($rec->{$mvc->masterKey})) {
            $state = $mvc->Master->fetchField($rec->{$mvc->masterKey}, 'state');
            if ($state != 'draft') {
                $requiredRoles = 'no_one';
            }
        }

        // Импортът от фактурата е като добавяне, но само ако декларацията е към фактура
        if ($action == 'importfromsource') {
            $requiredRoles = $mvc->getRequiredRoles('add', $rec, $userId);
            if ($requiredRoles != 'no_one' && isset($rec->{$mvc->masterKey})) {
                if (empty($mvc->Master->fetchField($rec->{$mvc->masterKey}, 'invoiceId'))) {
                    $requiredRoles = 'no_one';
                }
            }
        }
    }


    /**
     * След подготовка на лист тулбара
     */
    protected static function on_AfterPrepareListToolbar($mvc, &$data)
    {
        if ($mvc->haveRightFor('importfromsource', (object) array($mvc->masterKey => $data->masterId))) {
            $data->toolbar->addBtn(
                'От фактурата',
                array($mvc, 'importfromsource', $mvc->masterKey => $data->masterId, 'ret_url' => true),
                'id=btnImportFromSource,order=10,title=Импортиране на артикулите от фактурата',
                array('warning' => 'Редовете на декларацията ще копират точно тези от фактурата|*!', 'ef_icon' => 'img/16/shopping.png')
            );
        }
    }


    /**
     * Импортиране на артикулите от фактурата в декларацията
     */
    public function act_Importfromsource()
    {
        $this->requireRightFor('importfromsource');
        expect($id = Request::get($this->masterKey, 'int'));
        expect($masterRec = $this->Master->fetch($id));
        $this->requireRightFor('importfromsource', (object) array($this->masterKey => $id));

        $this->Master->importFromSource($masterRec);
        $this->Master->logWrite('Импортиране на артикулите от фактурата', $id);

        followRetUrl(array($this->Master, 'single', $id));
    }


    /**
     * Допълва реда, налят от фактурата, преди запис
     *
     * @param stdClass $dRec - ред на декларацията
     * @param stdClass $masterRec - декларацията
     * @return void
     */
    public function prepareImportedRec($dRec, $masterRec)
    {
    }


    /**
     * Преизчислява сумите на реда, които зависят от другите (след смяна на курса)
     *
     * @param stdClass $dRec - ред на декларацията
     * @return void
     */
    public function recalcAmounts($dRec)
    {
    }
}
