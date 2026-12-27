<?php


/**
 * Рендиране на превю като при печат.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Preview
{
    /**
     * HTML-ът на превюто на артикула в режим за печат; празен низ, ако драйверът не дава картинка
     *
     * @param int $productId
     *
     * @return string
     */
    public static function productHtml($productId)
    {
        $html = (string) self::renderForPrint(function () use ($productId) { return cat_Products::getPreview($productId, array(400, 400), array(800, 800)); });

        return (trim(strip_tags($html, '<img><svg><object><embed>')) === '') ? '' : $html;
    }


    /**
     * Рендира като при печат: в този режим toUrl() дава пълни адреси
     *
     * @param callable $render
     *
     * @return mixed
     */
    public static function renderForPrint($render)
    {
        $modeDepth = count(Mode::$stack);
        Mode::push('text', 'xhtml');
        Mode::push('printing', true);
        try {

            return $render();
        } finally {
            while (count(Mode::$stack) > $modeDepth) Mode::pop();
        }
    }
}
