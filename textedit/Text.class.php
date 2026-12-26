<?php


/**
 * Преобразуване без загуба на символи. Форматът остава на сървъра за цялата сесия.
 */
class textedit_Text
{
    const BOM = "\xEF\xBB\xBF";


    public static function decode($bytes, &$format)
    {
        $format = array('encoding' => 'UTF-8', 'bom' => '', 'eol' => "\n", 'mixed' => false);
        foreach (array(self::BOM => 'UTF-8', "\xFF\xFE" => 'UTF-16LE', "\xFE\xFF" => 'UTF-16BE') as $bom => $encoding) {
            if (strncmp($bytes, $bom, strlen($bom)) === 0) {
                $format['bom'] = $bom;
                $format['encoding'] = $encoding;
                $bytes = substr($bytes, strlen($bom));
                break;
            }
        }

        if (!$format['bom'] && !mb_check_encoding($bytes, 'UTF-8')) {
            $format['encoding'] = 'Windows-1251';
        }
        $text = self::convert($bytes, $format['encoding'], 'UTF-8');
        if ($text === null || !self::isText($text)) {

            return null;
        }

        $pairs = substr_count($text, "\r\n");
        $counts = array("\n" => substr_count($text, "\n") - $pairs, "\r\n" => $pairs, "\r" => substr_count($text, "\r") - $pairs);
        $format['eol'] = array_search(max($counts), $counts, true);
        $format['mixed'] = count(array_filter($counts)) > 1;
        if ($format['mixed']) {
            // Редакторът следи всеки разделител и използва най-честия само за нов ред.
            return $text;
        }

        return str_replace(array("\r\n", "\r"), "\n", $text);
    }


    public static function encode($text, $format)
    {
        if (!self::isText($text) || (!$format['mixed'] && strpos($text, "\r") !== false)) {

            return null;
        }
        if (!$format['mixed']) {
            $text = str_replace("\n", $format['eol'], $text);
        }
        $bytes = self::convert($text, 'UTF-8', $format['encoding']);

        return $bytes === null ? null : $format['bom'] . $bytes;
    }


    private static function isText($text)
    {
        return mb_check_encoding($text, 'UTF-8') && !preg_match('/[\x00-\x08\x0B\x0E-\x1F\x7F]/', $text);
    }


    private static function convert($value, $from, $to)
    {
        if ($from === $to) {

            return $value;
        }
        $converted = @iconv($from, $to, $value);
        if ($converted === false || @iconv($to, $from, $converted) !== $value) {

            return null;
        }

        return $converted;
    }
}
