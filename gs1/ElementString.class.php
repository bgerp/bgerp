<?php


/**
 * Клас 'gs1_ElementString' - Разчитане на GS1 кодове (GS1-128, GS1 DataMatrix), в които
 * номерът на артикула е заедно с дата, партида, количество и др.
 *
 * @category  bgerp
 * @package   gs1
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2027 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class gs1_ElementString
{
    /**
     * Разделител след полетата с променлива дължина (FNC1)
     */
    const SEPARATOR = "\x1D";


    /**
     * Дължина на полетата заедно с идентификатора им, според първите му две цифри.
     * Останалите са с променлива дължина и свършват с разделител
     */
    protected static $lengths = array('00' => 20, '01' => 16, '02' => 16, '03' => 16, '04' => 18,
        '11' => 8, '12' => 8, '13' => 8, '14' => 8, '15' => 8, '16' => 8, '17' => 8, '18' => 8, '19' => 8, '20' => 4,
        '31' => 10, '32' => 10, '33' => 10, '34' => 10, '35' => 10, '36' => 10, '41' => 16);


    /**
     * Номерът на артикула (GTIN-14): поле 01, а при палет - 02 (съдържанието му)
     *
     * @param string|null $code
     *
     * @return string|null null - не е GS1 код или няма валиден номер
     */
    public static function getGtin($code)
    {
        // Скенерът може да добави вида на кода отпред, напр. ]C1
        $code = preg_replace('/^\](C1|e0|d2|Q3|J1)/', '', trim((string) $code));

        // Печатният вид под баркода: (01)08588009045700(11)260505
        if (preg_match('/^\(\d{2,4}\)/', $code)) {
            $gtin = preg_match('/\(0[12]\)\s*(\d{14})(?!\d)/', $code, $m) ? $m[1] : null;

            return self::isValidGtin($gtin) ? $gtin : null;
        }

        while (($code = ltrim($code, self::SEPARATOR)) !== '') {
            if (!preg_match('/^\d{2}/', $code, $m)) return null;

            if ($m[0] == '01' || $m[0] == '02') {
                $gtin = substr($code, 2, 14);

                return self::isValidGtin($gtin) ? $gtin : null;
            }

            $length = self::$lengths[$m[0]] ?? strpos($code, self::SEPARATOR);
            if (!$length) return null;
            $code = (string) substr($code, $length);
        }

        return null;
    }


    /**
     * EAN номерът на артикула в GS1 код, както се пази в опаковките
     *
     * @param string|null $code
     *
     * @return string|null
     */
    public static function getEan($code)
    {
        $gtin = self::getGtin($code);
        if (!$gtin) return null;

        if (substr($gtin, 0, 6) == '000000') return substr($gtin, 6);
        if ($gtin[0] == '0') return substr($gtin, 1);

        // Кашон: първата цифра е за вида на опаковката, а контролната е сметната с нея
        $digits = substr($gtin, 1, 12);

        return $digits . self::getCheckDigit($digits);
    }


    /**
     * Дали е 14-цифрен номер с вярна контролна цифра
     */
    protected static function isValidGtin($gtin)
    {
        return preg_match('/^\d{14}$/', (string) $gtin) && trim($gtin, '0') !== ''
            && self::getCheckDigit(substr($gtin, 0, 13)) === (int) $gtin[13];
    }


    /**
     * Контролната цифра: отдясно наляво цифрите се умножават по 3 и 1
     */
    protected static function getCheckDigit($digits)
    {
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $i => $digit) {
            $sum += $digit * ($i % 2 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10;
    }
}
