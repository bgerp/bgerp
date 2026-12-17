<?php


/**
 * Клас 'doc_plg_Approval' - Дефолтни реализации на методите на doc_ApprovalIntf
 *
 * Документите, които ги предефинират, пишат getApprovalMeasure_() и getApprovalValue_()
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @see       doc_ApprovalIntf
 */
class doc_plg_Approval extends core_Plugin
{
    /**
     * Какво се сравнява с прага на правилата за одобрение - по подразбиране нищо
     *
     * @param core_Mvc      $mvc
     * @param stdClass|null $res - обект с caption и unit; null ако документът не поддържа правила
     */
    public static function on_AfterGetApprovalMeasure($mvc, &$res)
    {
    }


    /**
     * Стойността на документа за одобрение - по подразбиране без ограничение
     *
     * @param core_Mvc         $mvc
     * @param float|false|null $res - стойност; false ако не може да се определи; null ако няма ограничение
     * @param int|stdClass     $rec - ид или запис на документа
     */
    public static function on_AfterGetApprovalValue($mvc, &$res, $rec)
    {
    }


    /**
     * Какво още ще се изпълни при одобрението - по подразбиране нищо
     *
     * @param core_Mvc     $mvc
     * @param string|null  $res - текст за одобряващия
     * @param int|stdClass $rec - ид или запис на документа
     */
    public static function on_AfterGetApprovalNote($mvc, &$res, $rec)
    {
    }
}
