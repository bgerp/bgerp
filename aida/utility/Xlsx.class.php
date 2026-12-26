<?php


/**
 * Минимален писач на .xlsx файлове (Office Open XML) върху ZipArchive
 *
 * Рендира листовете на aida_utility_SpreadsheetDraft: стойности (числа, текст като inline
 * strings, булеви, формули), стилове (удебелен, курсив, запълване, числов формат,
 * подравняване, пренасяне), ширини на колони, слети области и замразени редове/колони.
 * Формулите се записват без кеширан резултат и Excel ги преизчислява при отваряне.
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_Xlsx
{
    const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';


    /**
     * Има ли поддръжка за писане на zip архиви
     *
     * @return bool
     */
    public static function isAvailable()
    {
        return class_exists('ZipArchive');
    }


    /**
     * Рендира листовете в двоично съдържание на .xlsx файл
     *
     * @param array $sheets - листове във формата на aida_utility_SpreadsheetDraft
     *
     * @return string
     */
    public static function render($sheets)
    {
        expect(self::isAvailable(), 'ZipArchive is not available');
        expect(countR($sheets), 'No sheets to render');

        $styles = new aida_utility_XlsxStyles();
        $files = array();
        $sheetEntries = '';
        $rels = '';
        $overrides = '';
        foreach (array_values($sheets) as $i => $sheet) {
            $n = $i + 1;
            $files["xl/worksheets/sheet{$n}.xml"] = self::renderSheet($sheet, $styles, $i === 0);
            $sheetEntries .= '<sheet name="' . self::esc($sheet['name']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $stylesRelId = 'rId' . (countR($sheets) + 1);
        $rels .= '<Relationship Id="' . $stylesRelId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $overrides
            . '</Types>';
        $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
        $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="' . self::NS_MAIN . '" xmlns:r="' . self::NS_REL . '">'
            . '<sheets>' . $sheetEntries . '</sheets>'
            . '<calcPr fullCalcOnLoad="1"/>'
            . '</workbook>';
        $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>';
        $files['xl/styles.xml'] = $styles->render();

        return self::zip($files);
    }


    /**
     * XML на един лист
     *
     * @param array                 $sheet
     * @param aida_utility_XlsxStyles $styles
     * @param bool                  $selected
     *
     * @return string
     */
    protected static function renderSheet($sheet, $styles, $selected)
    {
        list($lastRow, $lastCol) = aida_utility_SpreadsheetDraft::dimension($sheet);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="' . self::NS_MAIN . '" xmlns:r="' . self::NS_REL . '">'
            . '<dimension ref="A1:' . aida_utility_SpreadsheetDraft::indexToCol(max(1, $lastCol)) . max(1, $lastRow) . '"/>';

        // Изглед и замразяване
        $xml .= '<sheetViews><sheetView workbookViewId="0"' . ($selected ? ' tabSelected="1"' : '') . '>';
        list($freezeRows, $freezeCols) = $sheet['freeze'] ?? array(0, 0);
        if ($freezeRows || $freezeCols) {
            $pane = $freezeRows && $freezeCols ? 'bottomRight' : ($freezeRows ? 'bottomLeft' : 'topRight');
            $xml .= '<pane' . ($freezeCols ? ' xSplit="' . $freezeCols . '"' : '') . ($freezeRows ? ' ySplit="' . $freezeRows . '"' : '')
                . ' topLeftCell="' . aida_utility_SpreadsheetDraft::indexToCol($freezeCols + 1) . ($freezeRows + 1) . '" activePane="' . $pane . '" state="frozen"/>';
        }
        $xml .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';

        // Ширини на колони
        if (!empty($sheet['widths'])) {
            ksort($sheet['widths']);
            $xml .= '<cols>';
            foreach ($sheet['widths'] as $c => $width) {
                $xml .= '<col min="' . $c . '" max="' . $c . '" width="' . $width . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        // Данни: минават се редовете, които имат стойности или стилове
        $rowNumbers = array_unique(array_merge(array_keys($sheet['rows']), array_keys($sheet['styles'] ?? array())));
        sort($rowNumbers);
        $xml .= '<sheetData>';
        foreach ($rowNumbers as $r) {
            $cols = array_unique(array_merge(array_keys($sheet['rows'][$r] ?? array()), array_keys($sheet['styles'][$r] ?? array())));
            sort($cols);
            $xml .= '<row r="' . $r . '">';
            foreach ($cols as $c) {
                $ref = aida_utility_SpreadsheetDraft::indexToCol($c) . $r;
                $styleId = $styles->id($sheet['styles'][$r][$c] ?? null);
                $sAttr = $styleId ? ' s="' . $styleId . '"' : '';
                list($type, $value) = self::cellValue($sheet['rows'][$r][$c] ?? null);
                if ($type === null) {
                    $xml .= '<c r="' . $ref . '"' . $sAttr . '/>';
                } elseif ($type === 'inlineStr') {
                    $xml .= '<c r="' . $ref . '" t="inlineStr"' . $sAttr . '><is><t xml:space="preserve">' . self::esc($value) . '</t></is></c>';
                } else {
                    $tag = $type === 'formula' ? 'f' : 'v';
                    $xml .= '<c r="' . $ref . '"' . ($type === 'b' ? ' t="b"' : '') . $sAttr . '><' . $tag . '>' . self::esc($value) . '</' . $tag . '></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';

        if (!empty($sheet['merges'])) {
            $xml .= '<mergeCells count="' . countR($sheet['merges']) . '">';
            foreach ($sheet['merges'] as $area) {
                $xml .= '<mergeCell ref="' . aida_utility_SpreadsheetDraft::indexToCol($area[0]) . $area[1] . ':' . aida_utility_SpreadsheetDraft::indexToCol($area[2]) . $area[3] . '"/>';
            }
            $xml .= '</mergeCells>';
        }

        return $xml . '</worksheet>';
    }


    /** Еднакви типове и запис на стойностите в нова и в отворена книга. */
    protected static function cellValue($value)
    {
        if ($value === null) return array(null, '');
        if (is_bool($value)) return array('b', $value ? '1' : '0');
        if (is_int($value)) return array('n', (string) $value);
        if (is_float($value) && is_finite($value)) return array('n', aida_utility_SpreadsheetDraft::floatToString($value));
        if (aida_utility_SpreadsheetDraft::isFormula($value)) return array('formula', substr($value, 1));

        return array('inlineStr', aida_utility_SpreadsheetDraft::literalText($value));
    }


    /**
     * Екранира текст за XML и маха недопустимите контролни знаци
     *
     * @param string $text
     *
     * @return string
     */
    public static function esc($text)
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $text);

        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }


    /**
     * Опакова файловете в zip и връща двоичното съдържание (ползва се и за файловете с умения)
     *
     * @param array $files - път в архива => съдържание
     *
     * @return string
     */
    public static function zip($files)
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $opened = $zip->open($path, ZipArchive::OVERWRITE);
        expect($opened === true, 'Cannot create the zip archive');
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $data = file_get_contents($path);
        @unlink($path);
        expect($data !== false && strlen($data), 'Empty zip archive');

        return $data;
    }
}
