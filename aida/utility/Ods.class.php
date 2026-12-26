<?php


/**
 * Чете стойности от OpenDocument таблици за файловите чернови.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Ods
{
    const OFFICE_NS = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';
    const TABLE_NS = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    const TEXT_NS = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';
    const MAX_XML_BYTES = 16777216;


    /**
     * @param string $path
     * @param bool   $flat - FODS е XML без ZIP контейнер
     * @return array - ['content' => чернова] или ['error' => съобщение]
     */
    public static function read($path, $flat = false)
    {
        if (!class_exists('DOMDocument') || (!$flat && !class_exists('ZipArchive'))) {
            return array('error' => 'OpenDocument import requires the PHP XML and ZIP extensions.');
        }
        if (!is_file($path) || !is_readable($path)) return array('error' => 'The file content could not be read.');

        if ($flat) {
            if (filesize($path) > self::MAX_XML_BYTES) return array('error' => 'The spreadsheet XML is too large.');
            $xml = file_get_contents($path);
        } else {
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) return array('error' => 'The OpenDocument file is not a readable ZIP archive.');
            try {
                $stat = $zip->statName('content.xml');
                if (!$stat || ($stat['size'] ?? 0) > self::MAX_XML_BYTES) {
                    return array('error' => 'The OpenDocument content.xml is missing or too large.');
                }
                $xml = $zip->getFromName('content.xml', self::MAX_XML_BYTES + 1);
            } finally {
                $zip->close();
            }
        }
        if (!is_string($xml) || $xml === '' || strlen($xml) > self::MAX_XML_BYTES) {
            return array('error' => 'The OpenDocument content could not be read; encrypted files are not supported.');
        }

        $previousErrors = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument();
            // Без DTD и разгръщане на външни обекти от качения файл.
            if (!$doc->loadXML($xml, LIBXML_NONET) || !empty($doc->doctype)) {
                return array('error' => 'Invalid OpenDocument XML or unsupported document type declaration.');
            }
            $xpath = new DOMXPath($doc);
            $xpath->registerNamespace('office', self::OFFICE_NS);
            $xpath->registerNamespace('table', self::TABLE_NS);
            $xpath->registerNamespace('text', self::TEXT_NS);
            $tables = $xpath->query('/*/office:body/office:spreadsheet/table:table');
            $sheetCount = $tables->length ?? 0;
            if (!$sheetCount || $sheetCount > aida_utility_SpreadsheetDraft::MAX_SHEETS) {
                return array('error' => 'The file must contain between 1 and ' . aida_utility_SpreadsheetDraft::MAX_SHEETS . ' spreadsheet sheets.');
            }
            $sheets = array();
            $cellCount = $textBytes = 0;
            foreach ($tables as $table) {
                $name = $table->getAttributeNS(self::TABLE_NS, 'name');
                if (array_key_exists($name, $sheets)) throw new RuntimeException('Duplicate sheet names are not supported.');
                $rows = array();
                $rowIndex = 0;
                foreach ($xpath->query('.//table:table-row', $table) as $row) {
                    // Вложена таблица в клетка не е част от редовете на работния лист.
                    $owner = $xpath->query('ancestor::table:table[1]', $row)->item(0);
                    if (!$owner || !$owner->isSameNode($table)) continue;
                    $repeatRows = self::repeat($row, 'number-rows-repeated');
                    $values = array();
                    $column = 0;
                    foreach ($xpath->query('./table:table-cell | ./table:covered-table-cell', $row) as $cell) {
                        $repeatCols = self::repeat($cell, 'number-columns-repeated');
                        $value = self::value($cell, $xpath);
                        if ($value !== null && $value !== '') {
                            if ($column + $repeatCols > aida_utility_SpreadsheetDraft::MAX_COLS
                                || (countR($values) + $repeatCols) * $repeatRows + $cellCount > aida_utility_SpreadsheetDraft::MAX_CELLS) {
                                throw new RuntimeException('The spreadsheet exceeds the draft cell or column limit.');
                            }
                            $textBytes += (is_string($value) ? strlen($value) : 8) * $repeatCols * $repeatRows;
                            if ($textBytes > self::MAX_XML_BYTES) throw new RuntimeException('The expanded spreadsheet content is too large.');
                            for ($c = 0; $c < $repeatCols; $c++) $values[$column + $c] = $value;
                        }
                        $column = min(aida_utility_SpreadsheetDraft::MAX_COLS + 1, $column + $repeatCols);
                    }
                    if ($values) {
                        if ($rowIndex + $repeatRows > aida_utility_SpreadsheetDraft::MAX_ROWS) throw new RuntimeException('The spreadsheet exceeds the draft row limit.');
                        for ($r = 0; $r < $repeatRows; $r++) $rows[$rowIndex + $r] = $values;
                        $cellCount += countR($values) * $repeatRows;
                    }
                    // Празните повторения пазят позициите, без да запълват паметта с празни клетки.
                    $rowIndex = min(aida_utility_SpreadsheetDraft::MAX_ROWS + 1, $rowIndex + $repeatRows);
                }
                $sheets[$name] = $rows;
            }

            return array('content' => aida_utility_SpreadsheetDraft::fromRows($sheets, false));
        } catch (RuntimeException $e) {
            return array('error' => $e->getMessage());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }


    /**
     * Повторенията са положителни цели числа, ограничени преди разгръщане.
     */
    protected static function repeat($node, $attribute)
    {
        $value = $node->getAttributeNS(self::TABLE_NS, $attribute);
        if ($value === '') return 1;
        if (!ctype_digit($value) || (float) $value < 1 || (float) $value > 2147483647) {
            throw new RuntimeException('Invalid spreadsheet repetition count.');
        }

        return (int) $value;
    }


    /**
     * Формулите се импортират като записаните им резултати, както при XLSX.
     */
    protected static function value($cell, $xpath)
    {
        $type = $cell->getAttributeNS(self::OFFICE_NS, 'value-type');
        if (in_array($type, array('float', 'currency', 'percentage'), true)) {
            $number = $cell->getAttributeNS(self::OFFICE_NS, 'value');
            if (!is_numeric($number) || !is_finite((float) $number)) throw new RuntimeException('A numeric cell has no readable cached value. Recalculate and save the source spreadsheet first.');

            return $number + 0;
        }
        if ($type === 'boolean') {
            $value = $cell->getAttributeNS(self::OFFICE_NS, 'boolean-value');
            if (!in_array($value, array('true', 'false', '1', '0'), true)) throw new RuntimeException('Invalid spreadsheet boolean value.');

            return $value === 'true' || $value === '1';
        }
        if ($type === 'date' || $type === 'time') return $cell->getAttributeNS(self::OFFICE_NS, $type . '-value');
        if ($cell->hasAttributeNS(self::OFFICE_NS, 'string-value')) return $cell->getAttributeNS(self::OFFICE_NS, 'string-value');
        $paragraphs = array();
        foreach ($xpath->query('./text:p | ./text:list//text:p', $cell) as $p) $paragraphs[] = self::text($p);
        if ($type === '' && $cell->hasAttributeNS(self::TABLE_NS, 'formula') && !$paragraphs) {
            throw new RuntimeException('A formula has no cached result. Recalculate and save the source spreadsheet first.');
        }

        return implode("\n", $paragraphs);
    }


    /**
     * Запазва абзаци, табулации и изрично повторени интервали от ODF текста.
     */
    protected static function text($node)
    {
        $text = '';
        foreach ($node->childNodes ?? array() as $child) {
            if (($child->nodeType ?? null) === XML_TEXT_NODE || ($child->nodeType ?? null) === XML_CDATA_SECTION_NODE) {
                $text .= $child->nodeValue ?? '';
            } elseif (($child->namespaceURI ?? '') === self::TEXT_NS && ($child->localName ?? '') === 's') {
                $spaces = $child->getAttributeNS(self::TEXT_NS, 'c');
                if ($spaces !== '' && (!ctype_digit($spaces) || (float) $spaces < 1 || (float) $spaces > 32767)) throw new RuntimeException('Invalid or excessive repeated spaces in a cell.');
                $text .= str_repeat(' ', $spaces === '' ? 1 : (int) $spaces);
            } elseif (($child->namespaceURI ?? '') === self::TEXT_NS && in_array($child->localName ?? '', array('tab', 'line-break'), true)) {
                $text .= ($child->localName ?? '') === 'tab' ? "\t" : "\n";
            } else {
                $text .= self::text($child);
            }
            if (strlen($text) > self::MAX_XML_BYTES) throw new RuntimeException('The cell text is too large.');
        }

        return $text;
    }
}
