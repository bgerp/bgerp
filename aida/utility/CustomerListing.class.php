<?php


/**
 * Листът на контрагента (търговското условие „Листвани продукти“, бутон „Списък“ в сделката):
 * артикул в опаковка с техния код („Ваш №“), договорена цена, МКП и кратност.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_CustomerListing
{
    /**
     * Листът за продажба или покупка на контрагента, ако има такъв
     *
     * @param int|null $contragentClassId
     * @param int|null $contragentId
     * @param bool     $forPurchase
     *
     * @return int|null
     */
    public static function getListId($contragentClassId, $contragentId, $forPurchase = false)
    {
        $sysId = $forPurchase ? 'purchaseList' : 'salesList';
        // Условието го има само с инсталиран пакет за продажби/покупки; иначе getParameter() хвърля
        if (empty($contragentClassId) || empty($contragentId) || !cond_Parameters::fetchIdBySysId($sysId)) {

            return null;
        }
        $listId = cond_Parameters::getParameter($contragentClassId, $contragentId, $sysId);

        return empty($listId) ? null : (int) $listId;
    }


    /**
     * Какви условия има в листа на контрагента. Само една заявка по листа - ползва се при всяко четене на сделка и корица
     *
     * @param int|null $contragentClassId
     * @param int|null $contragentId
     * @param bool     $forPurchase
     *
     * @return array|null docHandle, forPurchase, terms: codes (техни кодове), prices, moq
     */
    public static function getTerms($contragentClassId, $contragentId, $forPurchase = false)
    {
        $listId = self::getListId($contragentClassId, $contragentId, $forPurchase);
        if (!$listId || cat_Listings::fetchField($listId, 'state') === 'rejected') {

            return null;
        }

        $terms = array('codes' => false, 'prices' => false, 'moq' => false);
        $query = cat_ListingDetails::getQuery();
        $query->EXT('code', 'cat_Products', 'externalName=code,externalKey=productId');
        $query->where(array('#listId = [#1#]', $listId));
        $query->show('reff,code,price,moq,multiplicity');
        while ($rec = $query->fetch()) {
            $reff = (string) ($rec->reff ?? '');
            $terms['codes'] = $terms['codes'] || ($reff !== '' && $reff !== (string) ($rec->code ?? ''));
            $terms['prices'] = $terms['prices'] || isset($rec->price);
            $terms['moq'] = $terms['moq'] || !empty($rec->moq) || !empty($rec->multiplicity);
            if (!in_array(false, $terms, true)) break;
        }
        $terms = array_keys(array_filter($terms));
        if (!$terms) return null;

        return array('docHandle' => '#' . cls::get('cat_Listings')->getHandle($listId), 'forPurchase' => (bool) $forPurchase, 'terms' => $terms);
    }


    /**
     * Редовете на листа като в cat_Listings::getAll(): цена в основна валута без ДДС за опаковката.
     * theirCode е само изрично зададеният техен код, както го показва колоната „Ваш №“.
     * Редове без свой код, цена, МКП и кратност (автоматичният „Списък от предишни продажби“) не носят условия и се пропускат.
     *
     * @param int         $listId
     * @param int|null    $productId
     * @param string|null $theirCode
     *
     * @return array stdClass с productId, packagingId, theirCode, price, moq, multiplicity
     */
    public static function getLines($listId, $productId = null, $theirCode = null)
    {
        $lines = array();
        foreach (cat_Listings::getAll($listId) as $line) {
            $code = ((string) ($line->reff ?? '') !== (string) ($line->code ?? '')) ? (string) $line->reff : null;
            if (!isset($code) && !isset($line->price) && empty($line->moq) && empty($line->multiplicity)) continue;
            if (isset($productId) && $line->productId != $productId) continue;
            if (isset($theirCode) && $code !== $theirCode) continue;
            $lines[] = (object) array(
                'productId' => (int) $line->productId,
                'packagingId' => (int) $line->packagingId,
                'theirCode' => $code,
                'price' => isset($line->price) ? (float) $line->price : null,
                'moq' => !empty($line->moq) ? (float) $line->moq : null,
                'multiplicity' => !empty($line->multiplicity) ? (float) $line->multiplicity : null,
            );
        }

        return $lines;
    }


    /**
     * Редът на листа за артикула в тази опаковка
     *
     * @param int $listId
     * @param int $productId
     * @param int $packagingId
     *
     * @return stdClass|null
     */
    public static function getLine($listId, $productId, $packagingId)
    {
        foreach (self::getLines($listId, $productId) as $line) {
            if ($line->packagingId == $packagingId) {

                return $line;
            }
        }

        return null;
    }
}
