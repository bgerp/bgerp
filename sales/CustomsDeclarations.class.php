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
    public $abbr = 'Cde';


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
    public $canList = 'ceo, acc, sales';


    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo, acc, sales';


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
    public $listFields = 'date=Дата,title=Документ,mrn=MRN,originId=Фактура,partnerName=Получател,currencyId=Валута,customsValue=Суми->Митническа,statisticalValue=Суми->Статистическа,folderId=Папка,state=Състояние,createdOn=Създаване->На,createdBy=Създаване->От';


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

        $this->FLD('declarationType', 'enum(B1=B1 Износ и реекспорт,B2=B2 Пасивно усъвършенстване,B3=B3 Митническо складиране,B4=B4 Специални данъчни територии)', 'caption=Декларация->Вид,after=date,notNull,value=B1');
        $this->FLD('exitDate', 'date', 'caption=Декларация->Дата на излизане,after=declarationType,hint=Дата на потвърждаване на излизането на стоките от ЕС');
        $this->setField('partnerName', 'caption=Получател->Име');
        $this->setField('partnerCountryId', 'caption=Получател->Държава');
        $this->setField('partnerVatNo', 'caption=Получател->ДДС/EORI №');
        $this->setField('partnerAddress', 'caption=Получател->Адрес');

        $this->FLD('statisticalValue', 'double(decimals=2)', 'caption=Статистическа стойност,input=none');
    }
}
