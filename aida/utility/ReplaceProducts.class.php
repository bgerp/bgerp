<?php


/**
 * С какво може да се замени артикулът в ред на документ - действието "Заместване" на реда (planning_plg_ReplaceProducts).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ReplaceProducts
{
    /**
     * Има ли редът "Заместване": плъгинът в bgerp вече дава формата и записа му
     *
     * @param core_Mvc $Detail
     * @param string|null $reason Reason the action is unavailable on this core or detail.
     *
     * @return bool
     */
    public static function isAvailable($Detail, &$reason = null)
    {
        if (!($Detail instanceof core_Detail) || !$Detail->hasPlugin('planning_plg_ReplaceProducts')) {
            $reason = 'this detail does not support product replacement';
            return false;
        }
        if (!cls::load('planning_plg_ReplaceProducts', true) || !method_exists('planning_plg_ReplaceProducts', 'replace')) {
            $reason = 'the installed bgERP version does not support product replacement here';
            return false;
        }

        $reason = null;
        return true;
    }


    /**
     * Възможните заместители на реда за схемата му, или null без "Заместване"
     *
     * @param core_Detail $Detail
     * @param stdClass    $rec
     *
     * @return array|null
     */
    public static function describe($Detail, $rec)
    {
        if (!self::isAvailable($Detail) || !$Detail->haveRightFor('replaceproduct', $rec)) {
            return null;
        }

        $productId = $rec->{$Detail->replaceProductFieldName};
        $genericId = planning_GenericProductPerDocuments::getRec($Detail, $rec->id);
        $res = array(
            'product' => self::productText($productId),
            'isGeneric' => cat_Products::fetchField($productId, 'generic') == 'yes',
            'generic' => $genericId ? self::productText($genericId) : null,
            'options' => array(),
        );
        foreach (self::getOptions($Detail, $rec) as $option) {
            $res['options'][] = array('product' => self::productText($option[0]), 'generic' => self::productText($option[1]));
        }

        return $res;
    }


    /**
     * Опциите на формата като ключ => [ид на артикула, ид на генеричния]
     *
     * @return array
     */
    protected static function getOptions($Detail, $rec)
    {
        $res = array();
        $productId = $rec->{$Detail->replaceProductFieldName};
        foreach (planning_plg_ReplaceProducts::getReplaceOptions($Detail, $rec->id, $productId) as $key => $title) {
            if (is_object($title)) continue;
            list($pId, $gId) = explode('|', $key) + array('', '');
            $res[$key] = array((int) $pId, (int) $gId);
        }

        return $res;
    }


    /**
     * Хендъл и име на артикула
     *
     * @param int $productId
     *
     * @return string|null
     */
    protected static function productText($productId)
    {
        if (empty($productId)) {
            return null;
        }

        return '#' . cls::get('cat_Products')->getHandle($productId) . ' ' . cat_Products::getTitleById($productId, false);
    }
}
