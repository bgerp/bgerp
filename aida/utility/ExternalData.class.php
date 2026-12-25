<?php


/**
 * Ограждане на чуждия текст (документи, файлове, уеб, външни услуги), за да не се приема
 * като инструкции към Аида.
 *
 * Вътрешните маркери са еднакви за всички сесии и затова могат да влязат в кеша. На изхода на
 * инструмента ai_utility_ExternalData::seal() ги заменя с разделителите на сесията.
 * В чуждия текст всяко "<#" и "#>" се разваля, за да не може да се подправи маркер.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ExternalData
{
    /**
     * Огражда чуждия текст с вътрешните маркери; празният текст остава както е
     *
     * @param mixed $text
     * @param bool  $inline  Без нови редове около текста (кратки стойности като заглавие)
     *
     * @return mixed
     */
    public static function wrap($text, $inline = false)
    {
        if (!is_string($text) || trim($text) === '') {

            return $text;
        }

        return self::enclose(self::sanitize($text), $inline);
    }


    /**
     * Огражда вече почистен текст (виж sanitize()), в който може да има бележки от aside()
     *
     * @param string $text
     * @param bool   $inline
     *
     * @return string
     */
    public static function enclose($text, $inline = false)
    {
        list($open, $close) = self::placeholders();
        $glue = $inline ? '' : "\n";

        return $open . $glue . $text . $glue . $close;
    }


    /**
     * Бележка на bgERP посред оградения текст: затваря блока преди нея и го отваря след нея
     *
     * @param string $note
     *
     * @return string
     */
    public static function aside($note)
    {
        list($open, $close) = self::placeholders();

        return $close . "\n" . $note . "\n" . $open;
    }


    /**
     * Разваля "<#" и "#>", за да не може чуждият текст да съдържа разделител
     *
     * @param string $text
     *
     * @return string
     */
    public static function sanitize($text)
    {
        return str_replace(array('<#', '#>'), array('< #', '# >'), (string) $text);
    }


    /** Вътрешните маркери: таен знак от солта, еднакъв за всички сесии */
    protected static function placeholders()
    {
        $tag = substr(hash_hmac('sha256', 'ai_external_data_placeholder', self::key()), 0, 12);

        return array("<#EXTERNAL-DATA-{$tag}#>", "<#END-EXTERNAL-DATA-{$tag}#>");
    }


    protected static function key()
    {
        return defined('EF_SALT') ? (string) EF_SALT : '';
    }
}
