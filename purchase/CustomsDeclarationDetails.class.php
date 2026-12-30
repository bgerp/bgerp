<?php


/**
 * Стоки в митническите декларации за внос
 *
 *
 * @category  bgerp
 * @package   purchase
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class purchase_CustomsDeclarationDetails extends deals_CustomsDeclarationDetails
{
    /**
     * Заглавие
     */
    public $title = 'Стоки в митническите декларации за внос';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Стока';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'purchase_Wrapper, plg_RowTools2, plg_RowNumbering, plg_SaveAndNew, store_plg_TransportDataDetail, plg_PrevAndNext';


    /**
     * Полета в листовия изглед
     */
    public $listFields = 'RowNumb=№,description=Описание,measureId=Мярка,quantity=К-во,values=Стойност,taxes=Данъци,weight=ЛЕ->Бруто,netWeight=ЛЕ->Нето';


    /**
     * Кой може да добавя?
     */
    public $canAdd = 'debug';


    /**
     * Кой може да редактира?
     */
    public $canEdit = 'debug';


    /**
     * Кой може да изтрива?
     */
    public $canDelete = 'debug';


    /**
     * Сумите на реда - пазят се в основна валута
     */
    public $amountFields = 'invoiceAmount,additions,customsValue,statisticalValue,postEntryCosts,dutyAmount,vatBase,vatAmount';


    /**
     * Сумите, на които ставката е подсказка (сума => ставка)
     */
    public $amountRateHints = array('dutyAmount' => 'dutyRate', 'vatAmount' => 'vatRate');


    /**
     * Полета, които трябва да са попълнени (може и 0) преди активиране
     */
    public $mandatoryOnActivation = array('dutyRate');


    /**
     * Сумите, показвани една под друга в обща колона (колона => поле => надпис)
     */
    public $amountColumns = array('values' => array('invoiceAmount' => 'Фактурна', 'additions' => 'Добавки', 'customsValue' => 'Митническа', 'postEntryCosts' => 'След въвеждане'), 'taxes' => array('dutyAmount' => 'Мито', 'vatAmount' => 'ДДС'));


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('declarationId', 'key(mvc=purchase_CustomsDeclarations)', 'input=hidden,silent,mandatory');
        self::setDetailFields($this);
        $this->setField('productId', 'removeAndRefreshForm=tariffCode|originCountryId|description|measureId|vatRate');

        // При внос статистическата стойност е митническата
        $this->setField('statisticalValue', 'input=none');

        // Транспортът след въвеждане в ЕС (BA) не е в митническата стойност, но е в основата за ДДС (чл. 55 ЗДДС)
        $this->FLD('postEntryCosts', 'double(decimals=2,min=0)', 'caption=Стойност->След въвеждане,after=customsValue,hint=Добавка BA - транспорт след въвеждане в ЕС|*, |влиза само в основата за ДДС');

        $this->FLD('dutyRate', 'percent(min=0)', 'caption=Данъци->Мито');
        $this->FLD('dutyAmount', 'double(decimals=2,min=0)', 'caption=Мито->Сума,input=none');
        $this->FLD('vatBase', 'double(decimals=2,min=0)', 'caption=ДДС->Основа,input=none');
        $this->FLD('vatRate', 'percent(min=0)', 'caption=Данъци->ДДС');
        $this->FLD('vatAmount', 'double(decimals=2,min=0)', 'caption=ДДС->Сума,input=none');
        self::setAdditionalFields($this);
    }


    /**
     * Извиква се след подготовката на формата
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;

        // Празната ставка е "без ДДС", затова се предлага само на нов ред или при смяна на артикула
        $form->setField('vatRate', array('placeholder' => tr('Без ДДС')));
        if (empty($form->rec->id) || ($form->cmd ?? null) == 'refresh') {
            $form->setDefault('vatRate', self::getDefaultVatRate($form->rec->productId ?? null, $data->masterRec));
        }
    }


    /**
     * ДДС ставката по подразбиране - на артикула (с ДДС изключението на сделката), а без артикул - на периода
     *
     * @param int|null $productId
     * @param stdClass $masterRec - декларацията
     * @return float|null
     */
    protected static function getDefaultVatRate($productId, $masterRec)
    {
        $date = $masterRec->valior ?? null;
        if (!empty($productId)) {
            // ДДС изключението е на сделката на фактурата
            $threadId = !empty($masterRec->invoiceId) ? purchase_Invoices::fetchField($masterRec->invoiceId, 'threadId') : null;
            $vatExceptionId = !empty($threadId) ? cond_VatExceptions::getFromThreadId($threadId) : null;

            return cat_Products::getVat($productId, $date, $vatExceptionId);
        }

        return acc_Periods::fetchByDate($date)->vatRate ?? null;
    }


    /**
     * След преобразуване на записа в четим за хора вид - празното мито се откроява
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (!isset($rec->dutyAmount) && !Mode::isReadOnly()) {
            $row->dutyAmount = ht::createHint("<span class='red nowrap'>N/A</span>", 'Не е въведено мито', 'notice', false, array('aiHint' => 'Duty not entered'));
        }
        if (!isset($rec->vatRate)) {
            $row->vatAmount = "<span class='quiet'>" . tr('Без ДДС') . '</span>';
        }
    }


    /**
     * Наливане от фактурата - ДДС ставката и сумите се смятат, ставката на митото се въвежда
     */
    public function prepareImportedRec($dRec, $masterRec)
    {
        $dRec->vatRate = self::getDefaultVatRate($dRec->productId ?? null, $masterRec);
        foreach (array('dutyAmount', 'vatBase', 'vatAmount') as $fld) {
            $dRec->{$fld} = self::calcAmount($dRec, $fld);
        }
    }


    /**
     * Митото, основата и ДДС-то се смятат наново от ставките, а не се мащабират с курса
     */
    public function recalcAmounts($dRec)
    {
        foreach (array('dutyAmount', 'vatBase', 'vatAmount') as $fld) {
            $dRec->{$fld} = self::calcAmount($dRec, $fld);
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

        // Хукът тук е преди този на родителя, а сумите зависят от митническата стойност
        static::setAmountsFromInput($mvc, $form);

        // Митото, основата и ДДС-то винаги се смятат от стойността и ставките (в основна валута, като при наливането от фактурата)
        $rec = $form->rec;
        foreach (array('dutyAmount', 'vatBase', 'vatAmount') as $fld) {
            $rec->{$fld} = self::calcAmount($rec, $fld);
        }
    }


    /**
     * Изчислената сума на мито, основа или ДДС на реда
     *
     * @param stdClass $rec
     * @param string $fld - dutyAmount, vatBase или vatAmount
     * @return float|null
     */
    protected static function calcAmount($rec, $fld)
    {
        switch ($fld) {
            case 'dutyAmount':
                return isset($rec->dutyRate, $rec->customsValue) ? round($rec->customsValue * $rec->dutyRate, 2) : null;
            case 'vatBase':
                return isset($rec->customsValue) ? round($rec->customsValue + ($rec->dutyAmount ?? 0) + ($rec->postEntryCosts ?? 0), 2) : null;
            case 'vatAmount':
                return isset($rec->vatRate, $rec->vatBase) ? round($rec->vatBase * $rec->vatRate, 2) : null;
        }

        return null;
    }
}
