<?php


/**
 * Интерфейс за документи източници на данни за митнически декларации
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
 * @title     Интерфейс за документи източници на данни за митнически декларации
 */
class deals_CustomsDeclarationSourceIntf
{
    /**
     * Клас имплементиращ мениджъра
     */
    public $class;


    /**
     * Данни за мастъра на митническата декларация
     *
     * @param int|stdClass $id - ид или запис на документа
     *
     * @return array|null - null, ако от документа не може да се създаде декларация
     *               o partnerClassId   - класът на контрагента: crm_Companies или crm_Persons
     *               o partnerId        - ид на контрагента в класа
     *               o partnerName      - име на контрагента
     *               o partnerCountryId - държава на контрагента
     *               o partnerVatNo     - ДДС/EORI № на контрагента
     *               o partnerAddress   - адрес на контрагента
     *               o deliveryTermId   - условие на доставка
     *               o currencyId       - валута на документа
     */
    public function getCustomsDeclarationData($id)
    {
        return $this->class->getCustomsDeclarationData($id);
    }


    /**
     * Стоките за редовете на митническата декларация
     *
     * @param int|stdClass $id - ид или запис на документа
     *
     * @return array - масив от обекти
     *               o productId     - ид на артикул
     *               o quantity      - количество в основна мярка
     *               o invoiceAmount - стойност във валутата на документа
     *               o baseAmount    - стойност в основната валута
     */
    public function getCustomsDeclarationGoods($id)
    {
        return $this->class->getCustomsDeclarationGoods($id);
    }


    /**
     * Стойността на услугите (нескладируемите артикули) в документа
     *
     * @param int|stdClass $id - ид или запис на документа
     *
     * @return stdClass
     *               o invoiceAmount - стойност във валутата на документа
     *               o baseAmount    - стойност в основната валута
     */
    public function getCustomsDeclarationServicesAmount($id)
    {
        return $this->class->getCustomsDeclarationServicesAmount($id);
    }
}
