<?php


/**
 * Митнически декларации за внос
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
class purchase_CustomsDeclarations extends deals_CustomsDeclarationMaster
{
    /**
     * Заглавие
     */
    public $title = 'Митнически декларации за внос';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Митническа декларация за внос';


    /**
     * Абревиатура
     */
    public $abbr = 'Cdi';


    /**
     * Икона на документа
     */
    public $singleIcon = 'img/16/customs_import.png';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'purchase_Wrapper, plg_RowTools2, acc_plg_Contable, deals_plg_SaveValiorOnActivation, doc_DocumentPlg, plg_Printing, doc_plg_TplManager, acc_plg_DocumentSummary, plg_Search, doc_SharablePlg';


    /**
     * Интерфейси, поддържани от този мениджър
     */
    public $interfaces = 'doc_DocumentIntf, acc_TransactionSourceIntf=purchase_transaction_CustomsDeclaration';


    /**
     * Детайла, на модела
     */
    public $details = 'purchase_CustomsDeclarationDetails';


    /**
     * Основен детайл на модела
     */
    public $mainDetail = 'purchase_CustomsDeclarationDetails';


    /**
     * Кои полета ще виждаме в листовия изглед
     */
    public $listFields = 'date=Дата,title=Документ,mrn=MRN,originId=Фактура,currencyId=Валута,customsValue=Суми->Митническа,dutyAmount=Суми->Мито,vatAmount=Суми->ДДС,totalAmount=Суми->Общо мито и ДДС,folderId=Папка,state=Състояние,createdOn=Създаване->На,createdBy=Създаване->От';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo, acc, purchase';


    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo, acc, purchase';


    /**
     * Кой може да създава?
     */
    public $canAdd = 'debug';


    /**
     * Кой може да редактира?
     */
    public $canEdit = 'debug';


    /**
     * Кой може да активира?
     */
    public $canActivate = 'debug';


    /**
     * Кой може да контира?
     */
    public $canConto = 'debug';


    /**
     * Посока на декларацията
     */
    public $direction = 'import';


    /**
     * Полета на детайла, чиито суми се пазят в мастъра
     */
    protected $totalFields = 'customsValue,dutyAmount,vatAmount';


    /**
     * Как се казва контрагентът в декларацията
     */
    protected $partnerCaption = 'Износител';


    /**
     * Предложения за митническия режим
     */
    protected $procedureSuggestions = '4000,4200,5100';


    /**
     * Описание на модела
     */
    public function description()
    {
        self::setDeclarationFields($this);

        $this->FLD('declarationType', 'enum(H1=H1 Допускане за свободно обращение,H2=H2 Митническо складиране,H3=H3 Временен внос,H4=H4 Активно усъвършенстване,H5=H5 Специални данъчни територии,H6=H6 Пощенски пратки,H7=H7 Пратки с незначителна стойност)', 'caption=Декларация->Вид,after=date,notNull,value=H1');
        $this->FLD('journalDate', 'date', 'caption=Декларация->Данъчен период,after=declarationType,hint=Дата|*, |с която декларацията влиза в дневника за покупките');
        $this->setField('partnerName', 'caption=Износител->Име');
        $this->setField('partnerCountryId', 'caption=Износител->Държава');
        $this->setField('partnerVatNo', 'caption=Износител->ДДС/EORI №');
        $this->setField('partnerAddress', 'caption=Износител->Адрес');

        $this->FLD('dutyAmount', 'double(decimals=2)', 'caption=Мито,input=none');
        $this->FLD('vatAmount', 'double(decimals=2)', 'caption=ДДС,input=none');
        $this->XPR('totalAmount', 'double(decimals=2)', 'COALESCE(#dutyAmount, 0) + COALESCE(#vatAmount, 0)', 'caption=Общо мито и ДДС,input=none,summary=amount');
    }


    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if ($form->isSubmitted() && empty($form->rec->journalDate)) {
            $form->rec->journalDate = $form->rec->date;
        }
    }


    /**
     * Преди запис - данъчният период е по датата, която се записва при контиране
     */
    protected static function on_BeforeSave($mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        if (($rec->state ?? null) == 'active' && empty($rec->journalDate)) {
            $rec->journalDate = !empty($rec->date) ? $rec->date : dt::today();
        }
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($fields['-single']) || isset($fields['-list'])) {
            $total = (($rec->dutyAmount ?? 0) + ($rec->vatAmount ?? 0)) / deals_CustomsDeclarationMaster::getAmountRate($rec);
            $row->totalAmount = ht::styleNumber($mvc->getFieldType('totalAmount')->toVerbal($total), $total);
        }

        if (isset($fields['-single'])) {

            // Данъчната основа - на редовете с ДДС
            $dQuery = purchase_CustomsDeclarationDetails::getQuery();
            $dQuery->where(array("#declarationId = [#1#] AND #vatRate IS NOT NULL", $rec->id));
            $dQuery->XPR('sumVatBase', 'double', 'SUM(#vatBase)');
            $dQuery->show('sumVatBase');
            $vatBase = ($dQuery->fetch()->sumVatBase ?? 0) / deals_CustomsDeclarationMaster::getAmountRate($rec);
            $row->vatBase = ht::styleNumber($mvc->getFieldType('vatAmount')->toVerbal($vatBase), $vatBase);
            $row->vatBaseCurrencyId = !empty($rec->currencyId) ? $rec->currencyId : acc_Periods::getBaseCurrencyCode($rec->date);
            if (!empty($rec->journalDate)) {
                $row->journalDate = dt::mysql2verbal($rec->journalDate, 'm.Y');
            }
        }
    }
}
