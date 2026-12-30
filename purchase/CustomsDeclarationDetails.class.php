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
     * Полетата, които се записват при активиране, ако не са попълнени (@see setLiveValues)
     */
    public $liveFields = 'tariffCode,originCountryId,dutyRate,dutyAmount,vatBase,vatAmount';


    /**
     * Сумите, показвани една под друга в обща колона (колона => поле => надпис)
     */
    public $amountColumns = array('values' => array('invoiceAmount' => 'Фактурна', 'additions' => 'Добавки', 'customsValue' => 'Митническа', 'postEntryCosts' => 'След въвеждане'), 'taxes' => array('dutyAmount' => 'Мито', 'vatAmount' => 'ДДС'));


    /**
     * Полетата, показвани под описанието (поле => надпис)
     */
    public $descriptionFields = array('tariffCode' => 'Код по КН/TARIC', 'originCountryId' => 'Произход', 'preference' => 'Преференция');


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('declarationId', 'key(mvc=purchase_CustomsDeclarations)', 'input=hidden,silent,mandatory');
        self::setDetailFields($this);
        $this->setField('productId', 'removeAndRefreshForm=tariffCode|originCountryId|preference|description|measureId|vatRate');

        // При внос статистическата стойност е митническата
        $this->setField('statisticalValue', 'input=none');

        // Транспортът след въвеждане в ЕС (BA) не е в митническата стойност, но е в основата за ДДС (чл. 55 ЗДДС)
        $this->FLD('postEntryCosts', 'double(decimals=2,min=0)', 'caption=Стойност->След въвеждане,after=customsValue,hint=Добавка BA - транспорт след въвеждане в ЕС|*, |влиза само в основата за ДДС');

        $this->FLD('dutyRate', 'percent(min=0)', 'caption=Данъци->Мито,hint=Ако е празно се взима от TARIC по кода|*, |произхода и преференцията');
        $this->FLD('dutyAmount', 'double(decimals=2,min=0)', 'caption=Мито->Сума,input=none');
        $this->FLD('vatBase', 'double(decimals=2,min=0)', 'caption=ДДС->Основа,input=none');
        $this->FLD('vatRate', 'percent(min=0)', 'caption=Данъци->ДДС');
        $this->FLD('vatAmount', 'double(decimals=2,min=0)', 'caption=ДДС->Сума,input=none');
        self::setAdditionalFields($this);

        // Ключовете са кодовете от кл. "Преф." на декларацията
        $this->FLD('preference', 'enum(,p100=Без преференция \\(100\\),p300=Тарифна преференция \\(300\\),p400=Митнически съюз \\(400\\))', 'caption=Допълнително->Преференция,after=originCountryId,silent,refreshForm,hint=Кодът от полето "Преф." на декларацията');

        // Предложеното мито зависи от тях, а въведеното остава
        $this->setField('tariffCode', 'refreshForm');
        $this->setField('originCountryId', 'refreshForm');
    }


    /**
     * Извиква се след подготовката на формата
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;

        // Празната ставка е "без ДДС", затова се предлага само на нов ред или при смяна на артикула (тогава липсва в заявката)
        $form->setField('vatRate', array('placeholder' => tr('Без ДДС')));
        if (($form->cmd ?? null) == 'refresh' ? Request::get('vatRate') === null : empty($form->rec->id)) {
            $form->setDefault('vatRate', self::getDefaultVatRate($form->rec->productId ?? null, $data->masterRec));
        }

        // Празното мито е текущото от TARIC
        $liveRec = clone $form->rec;
        unset($liveRec->dutyRate);
        $mvc->setLiveValues($liveRec, $data->masterRec);
        if (isset($liveRec->dutyRate)) {
            $form->setField('dutyRate', array('placeholder' => strip_tags($mvc->getFieldType('dutyRate')->toVerbal($liveRec->dutyRate))));
        }
    }


    /**
     * Допълва непопълнените стойности на реда с текущите - митото е стандартното от TARIC
     *
     * @param stdClass $dRec - ред на декларацията
     * @param stdClass $masterRec - декларацията
     * @return void
     */
    public function setLiveValues($dRec, $masterRec)
    {
        parent::setLiveValues($dRec, $masterRec);
        if (isset($dRec->dutyRate)) {

            return;
        }

        $dRec->_taricDuty = self::getTaricDuty($dRec, $masterRec);
        if (isset($dRec->_taricDuty->rate)) {
            $dRec->dutyRate = $dRec->_taricDuty->rate;
            $this->recalcAmounts($dRec);
        }
    }


    /**
     * Митото от TARIC по кода и произхода на реда, ако пакетът е инсталиран
     *
     * @param stdClass $dRec
     * @param stdClass $masterRec
     * @return stdClass|null - @see taric_Consultation::getDutyRate
     */
    protected static function getTaricDuty($dRec, $masterRec)
    {
        if (empty($dRec->tariffCode) || empty($dRec->originCountryId) || !core_Packs::isInstalled('taric')) {

            return null;
        }
        if (!cls::load('taric_Consultation', true) || !method_exists('taric_Consultation', 'getDutyRate')) {

            return null;
        }

        // Ставките са за внос в ЕС
        if (!empty($masterRec->destinationCountryId) && !drdata_Countries::isEu($masterRec->destinationCountryId)) {

            return (object) array('rate' => null, 'reason' => 'not_eu', 'others' => array());
        }

        $date = !empty($masterRec->valior) ? $masterRec->valior : dt::today();
        $origin = drdata_Countries::fetchField($dRec->originCountryId, 'letterCode2');
        $dispatch = !empty($masterRec->dispatchCountryId) ? drdata_Countries::fetchField($masterRec->dispatchCountryId, 'letterCode2') : null;

        $duty = taric_Consultation::getDutyRate($dRec->tariffCode, $origin, $date, $dispatch);

        return self::applyPreference($duty, $dRec->preference ?? null);
    }


    /**
     * Митото според избраната преференция - без избор не се предполага стандартното, ако е възможно по-ниско
     *
     * @param stdClass $duty - @see taric_Consultation::getDutyRate
     * @param string|null $preference
     * @return stdClass
     */
    protected static function applyPreference($duty, $preference)
    {
        $preferences = $duty->preferences ?? array();
        if ($preference == 'p100' || (empty($preference) && !countR($preferences))) {

            return $duty;
        }

        // Допълнителните мита и липсващите данни важат и при преференция
        if (!isset($duty->rate) && $duty->reason != 'not_percent') {

            return $duty;
        }

        $duty = clone $duty;
        if (!empty($preference)) {
            $code = substr($preference, 1);
            $duty->rate = $preferences[$code] ?? null;
            $duty->reason = isset($duty->rate) ? null : (array_key_exists($code, $preferences) ? 'preference_not_percent' : 'no_preference');

            return $duty;
        }

        foreach ($preferences as $rate) {
            if (!isset($rate, $duty->rate) || $rate < $duty->rate) {
                $duty->rate = null;
                $duty->reason = 'preference_required';
                break;
            }
        }

        return $duty;
    }


    /**
     * Защо задължителното поле не може да се допълни автоматично
     */
    protected function getMissingValueError($fld, $liveRec)
    {
        $errors = array(
            'extra_duty' => 'По кода и произхода има и допълнителни мита (антидъмпингови или други). Въведете общата ставка на митото',
            'not_percent' => 'Стандартното мито по TARIC не е само процент. Въведете ставката на митото',
            'dispatch_required' => 'За митото от TARIC е нужна държавата на изпращане в декларацията. Попълнете я или въведете ставката на митото',
            'dispatch_mismatch' => 'Кодът по TARIC е за друга държава на изпращане. Проверете кода и държавата или въведете ставката на митото',
            'dispatch_unverified' => 'Държавата на изпращане не може да се провери за този код. Въведете ставката на митото',
            'invalid_parameter' => 'За митото от TARIC е нужен 10-цифрен код. Допълнете кода или въведете ставката на митото',
            'not_declarable' => 'Кодът не може да се декларира по TARIC към датата на декларацията. Проверете кода или въведете ставката на митото',
            'no_measures' => 'В TARIC няма заредени мерки към датата на декларацията. Въведете ставката на митото',
            'unknown_area' => 'В TARIC няма мита за този произход. Проверете произхода или въведете ставката на митото',
            'preference_required' => 'За кода и произхода е възможно преференциално мито. Изберете преференцията от декларацията или въведете ставката на митото',
            'no_preference' => 'В TARIC няма такава преференция за кода и произхода. Проверете я или въведете ставката на митото',
            'preference_not_percent' => 'Преференциалното мито по TARIC не е един процент. Въведете ставката на митото',
            'not_eu' => 'Държавата на получаване не е в ЕС и митото не може да се вземе от TARIC. Въведете ставката на митото',
        );
        $reason = $liveRec->_taricDuty->reason ?? '';

        return $fld == 'dutyRate' ? ($errors[$reason] ?? null) : null;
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
        // Докато е чернова, празното мито се показва текущото от TARIC, заедно с ДДС-то върху него
        $liveRec = null;
        $masterRec = !empty($rec->declarationId) ? $mvc->Master->fetch($rec->declarationId) : null;
        if (!isset($rec->dutyRate) && is_object($masterRec) && $mvc->Master->hasLiveValues($masterRec)) {
            $liveRec = clone $rec;
            $mvc->setLiveValues($liveRec, $masterRec);
        }

        if (isset($liveRec->dutyRate, $liveRec->dutyAmount)) {
            $row->dutyAmount = $mvc->getFieldType('dutyAmount')->toVerbal($liveRec->dutyAmount);
            if (isset($liveRec->vatAmount)) {
                $row->vatAmount = $mvc->getFieldType('vatAmount')->toVerbal($liveRec->vatAmount);
            }
            if (!Mode::isReadOnly()) {
                $rateVerbal = strip_tags($mvc->getFieldType('dutyRate')->toVerbal($liveRec->dutyRate));
                $isPreferential = !empty($rec->preference) && $rec->preference != 'p100';
                $hint = '<b>' . tr('Ставка') . ": {$rateVerbal}</b><br>" . tr($isPreferential ? 'Преференциалното мито от TARIC ще се запише към момента на активиране' : 'Стандартното мито от TARIC ще се запише към момента на активиране');
                $aiHint = "Duty rate {$rateVerbal}, live from TARIC, recorded on activation";
                $others = $isPreferential ? array() : ($liveRec->_taricDuty->others ?? array());
                if (countR($others)) {
                    $hint .= '<br><br><b>' . tr('Други възможни ставки') . ':</b>';
                    foreach ($others as $other) {
                        $hint .= '<br>- ' . core_Type::escape($other);
                    }
                    $aiHint .= '. Other possible rates: ' . implode('; ', $others);
                }
                $row->dutyAmount = ht::createHint("<span class='blueText'>{$row->dutyAmount}</span>", new core_ET($hint), 'notice', false, array('isHtml' => true, 'class' => 'left', 'aiHint' => $aiHint));
                if (isset($liveRec->vatAmount)) {
                    $row->vatAmount = "<span class='blueText'>{$row->vatAmount}</span>";
                }
            }
        } elseif (!isset($rec->dutyAmount) && !Mode::isReadOnly()) {
            $error = is_object($liveRec) ? $mvc->getMissingValueError('dutyRate', $liveRec) : null;
            $row->dutyAmount = ht::createHint("<span class='red nowrap'>N/A</span>", !empty($error) ? $error : 'Не е въведено мито', 'notice', false, array('aiHint' => 'Duty not entered'));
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
