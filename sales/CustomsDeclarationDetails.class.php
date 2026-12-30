<?php


/**
 * Стоки в митническите декларации за износ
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
class sales_CustomsDeclarationDetails extends deals_CustomsDeclarationDetails
{
    /**
     * Заглавие
     */
    public $title = 'Стоки в митническите декларации за износ';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Стока';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'sales_Wrapper, plg_RowTools2, plg_RowNumbering, plg_SaveAndNew, store_plg_TransportDataDetail, plg_PrevAndNext';


    /**
     * Полета в листовия изглед
     */
    public $listFields = 'RowNumb=№,description=Описание,measureId=Мярка,quantity=К-во,values=Стойност,statisticalValue=Статистическа,weight=ЛЕ->Бруто,netWeight=ЛЕ->Нето';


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
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('declarationId', 'key(mvc=sales_CustomsDeclarations)', 'input=hidden,silent,mandatory');
        self::setDetailFields($this);
        self::setAdditionalFields($this);
    }
}
