<?php


/**
 * Адреси на клетки и колони в електронна таблица
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Cells
{
    /**
     * Максимален брой колони (ограничение на Excel - XFD)
     */
    const MAX_COLS = 16384;


    /**
     * Максимален брой редове (ограничение на Excel)
     */
    const MAX_ROWS = 1048576;


    /**
     * Индекс на колона от буквите й ("A" => 1, "AB" => 28)
     *
     * @param string $letters
     *
     * @return int|null
     */
    public static function colToIndex($letters)
    {
        $letters = strtoupper((string) $letters);
        if (!preg_match('/^[A-Z]{1,3}$/', $letters)) return null;
        $n = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $n = $n * 26 + (ord($letters[$i]) - 64);
        }

        return $n <= self::MAX_COLS ? $n : null;
    }


    /**
     * Буквите на колона от индекса й (1 => "A", 28 => "AB")
     *
     * @param int $index
     *
     * @return string
     */
    public static function indexToCol($index)
    {
        $res = '';
        $index = (int) $index;
        while ($index > 0) {
            $index--;
            $res = chr(65 + $index % 26) . $res;
            $index = intdiv($index, 26);
        }

        return $res;
    }


    /**
     * Адрес на клетка ("B3") към [колона, ред]
     *
     * @param string $cell
     *
     * @return array|null
     */
    public static function parseCell($cell)
    {
        if (!is_string($cell) || !preg_match('/^\$?([A-Za-z]{1,3})\$?(\d{1,7})$/', trim($cell), $m)) return null;
        $col = self::colToIndex($m[1]);
        $row = (int) $m[2];
        if (!$col || $row < 1 || $row > self::MAX_ROWS) return null;

        return array($col, $row);
    }
}
