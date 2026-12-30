<?php


/**
 * Митнически декларации за износ
 *
 *
 * @category  bgerp
 * @package   sales
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class sales_CustomsDeclarations extends deals_CustomsDeclarationMaster
{
    /**
     * Заглавие
     */
    public $title = 'Митнически декларации за износ';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Митническа декларация за износ';


    /**
     * Абревиатура
     */
    public $abbr = 'Mde';


    /**
     * Икона на документа
     */
    public $singleIcon = 'img/16/customs_export.png';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'sales_Wrapper, plg_RowTools2, doc_DocumentPlg, doc_ActivatePlg, deals_plg_SaveValiorOnActivation, plg_Printing, doc_plg_TplManager, acc_plg_DocumentSummary, plg_Search, doc_SharablePlg';


    /**
     * Детайла, на модела
     */
    public $details = 'sales_CustomsDeclarationDetails';


    /**
     * Основен детайл на модела
     */
    public $mainDetail = 'sales_CustomsDeclarationDetails';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'no_one';


    /**
     * Да не се показва в бутона "Нов..." - износът засега е спрян
     */
    public $newBtnGroup = false;


    /**
     * Клас на фактурите, с които се свързва декларацията
     */
    public $invoiceClass = 'sales_Invoices';


    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'no_one';


    /**
     * Кой може да създава?
     */
    public $canAdd = 'no_one';


    /**
     * Кой може да редактира?
     */
    public $canEdit = 'no_one';


    /**
     * Кой може да активира?
     */
    public $canActivate = 'no_one';


    /**
     * Посока на декларацията
     */
    public $direction = 'export';


    /**
     * Полета на детайла, чиито суми се пазят в мастъра
     */
    protected $totalFields = 'customsValue,statisticalValue';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'valior=Дата,title=Документ,mrn=MRN,invoiceId=Фактура,partnerName=Получател,invoiceCurrencyId=Валута,customsValue=Суми->Митническа,statisticalValue=Суми->Статистическа,folderId=Папка,state=Състояние,createdOn=Създаване->На,createdBy=Създаване->От';


    /**
     * Как се казва контрагентът в декларацията
     */
    protected $partnerCaption = 'Получател';


    /**
     * Предложения за митническия режим
     */
    protected $procedureSuggestions = '1000,3151,3171';


    /**
     * Описание на модела
     */
    public function description()
    {
        self::setDeclarationFields($this);

        $this->FLD('declarationType', 'enum(B1=B1 Износ и реекспорт,B2=B2 Пасивно усъвършенстване,B3=B3 Митническо складиране,B4=B4 Специални данъчни територии)', 'caption=Декларация->Вид,after=valior,notNull,value=B1');
        $this->FLD('exitDate', 'date', 'caption=Декларация->Дата на излизане,after=declarationType,hint=Дата на потвърждаване на излизането на стоките от ЕС');

        $this->FLD('statisticalValue', 'double(decimals=2)', 'caption=Статистическа стойност,input=none');
    }
}
