<?php


/**
 * Текст от HTML към обикновен текст за отговорите на командите.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Text
{
    /**
     * Базова санитизация на текст: HTML (от вербализиране или tr()) към едноредов текст за модела.
     * Клетките на таблица стават „ | “, а редовете, елементите на списък и <br> - „; “ (интервал след изречение).
     * Ползва се за метаданните, съобщенията на формите и като основа на escapeCell.
     *
     * @param mixed $value  стойността за изчистване
     *
     * @return string  изчистен едноредов текст
     */
    public static function clean($value): string
    {
        $value = (string) $value;
        if (strpos($value, '<') !== false) {
            // \x1F - между клетки, \x1D - между редове, \x1E - между блокове; иначе strip_tags слепва „32/37+20</li><li>36/35+22“
            $value = preg_replace(array('/<\/t[dh]>\s*(?=<t[dh][\s>])/i', '/<\/?tr\b[^>]*>/i',
                '/<(?:br|\/?(?:li|ul|ol|dl|dt|dd|table|thead|tbody|tfoot|caption|p|div|h[1-6]|blockquote|pre))\b[^>]*>/i'),
                array("\x1F", "\x1D", "\x1E"), $value);
        }
        // Махаме HTML тагове (хендлър, подзаглавие и др. идват от вербализиране)
        $value = strip_tags($value);
        // tr() ескейпва непреведения текст, затова HTML ентитетите в него стават двойни (&amp;#44;)
        for ($i = 0; $i < 2 && strpos($value, '&') !== false; $i++) {
            $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        // Махаме нови редове, за да не се чупи структурата (ред/таблица)
        $value = str_replace(array("\r\n", "\r", "\n", "\xC2\xA0"), ' ', $value);

        return trim(self::joinSeparated($value));
    }


    /**
     * Маркерите за граници в текст от HTML: \x1F между клетки става „ | “, а \x1D (ред) и \x1E (блок, <br>) - „; “,
     * след препинателен знак - интервал. Блок в клетка не разделя; в началото и края на ред маркерите изчезват.
     * Клетка с надпис („Широчина:“) се слива със стойността си, а клетка-тире в началото на ред (bgERP описания) отпада.
     *
     * @param string $value
     *
     * @return string
     */
    public static function joinSeparated($value)
    {
        $value = (string) $value;
        if (strpbrk($value, "\x1D\x1E\x1F") === false) return $value;

        return preg_replace(array('/^[ \t\x1D\x1E\x1F]+|[ \t\x1D\x1E\x1F]+$/m', '/(^|[\x1D\x1E])[ \t]*[-\x{2013}\x{2022}][ \t]*\x1F[ \t\x1E]*/mu',
            '/:[ \t\x1E]*\x1F[ \t\x1E]*/', '/[ \t\x1E]*\x1F[ \t\x1E]*/', '/([.:;!?,])[ \t]*[\x1D\x1E][ \t\x1D\x1E]*/', '/[ \t]*[\x1D\x1E][ \t\x1D\x1E]*/'),
            array('', '$1', ': ', ' | ', '$1 ', '; '), $value);
    }


    /**
     * Само маха таговете и излишните интервали - за имена и заглавия
     */
    public static function plain($text)
    {
        $text = strip_tags((string) $text);

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
    }
}
