<?php


// Run from the CLI. All fixtures are local, synthetic and temporary.
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
});
require dirname(__DIR__) . '/preview/SheetData.class.php';
require dirname(__DIR__, 2) . '/csv/Lib.class.php';

function countR($a) { return is_countable($a) ? count($a) : 0; }
class i18n_Charset { public static function convertToUtf8($text) { return $text; } }
class fileman_Indexes { public static function getInfoContentByFh($fh, $type) { return $fh; } }

function checkSheet($ok, $why)
{
    if (!$ok) throw new RuntimeException($why);
}

function fixtureZip($path, $parts)
{
    $zip = new ZipArchive();
    checkSheet($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Open ZIP');
    foreach ($parts as $name => $xml) $zip->addFromString($name, $xml);
    $zip->close();
}

$path = tempnam(sys_get_temp_dir(), 'grid');
try {
    file_put_contents($path, "\xEF\xBB\xBFКод;Бележка;Цена\r\n#Art123;\"първи;\nвтори\";0\r\n\r\n0005;=A1;3,50");
    $data = fileman_preview_SheetData::read($path, 'csv', 0);
    checkSheet($data['rows'][0][0] === 'Код' && $data['rows'][1] === array('#Art123', "първи;\nвтори", '0'), 'CSV quoting, BOM, zero, handle');
    checkSheet($data['rows'][3] === array('0005', '=A1', '3,50'), 'Blank rows, literal formula and leading zeros');
    file_put_contents($path, "\"Field 1\";\"Field 2\"\n" . str_repeat("1;2\n", 130));
    $data = fileman_preview_SheetData::read($path, 'csv', 0);
    checkSheet($data['rows'][0] === array('Field 1', 'Field 2'), 'Only the header is quoted');

    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $xlsx = array(
        'xl/workbook.xml' => '<workbook xmlns:r="' . $rel . '"><workbookPr date1904="1"/><sheets>'
            . '<sheet name="First" r:id="r8"/><sheet name="Hidden" state="veryHidden" r:id="r9"/>'
            . '<sheet name="Second &amp; last" r:id="r7"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<Relationships><Relationship Id="r7" Target="/xl/worksheets/a.xml" Type="' . $rel . '/worksheet"/>'
            . '<Relationship Id="r9" Target="worksheets/hidden.xml" Type="' . $rel . '/worksheet"/>'
            . '<Relationship Id="r8" Target="worksheets/b.xml" Type="' . $rel . '/worksheet"/></Relationships>',
        'xl/sharedStrings.xml' => '<sst><si><r><t>Тест</t></r><r><t>&lt;br&gt;</t></r></si></sst>',
        'xl/styles.xml' => '<styleSheet><cellXfs><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>',
        'xl/worksheets/b.xml' => '<worksheet><sheetData><row r="6"><c r="C6" t="s"><v>0</v></c>'
            . '<c r="E6"><f>SUM(6,7)</f><v>13</v></c><c r="F6"><f>1-1</f><v>0</v></c>'
            . '<c r="G6"><f>A1</f><v/></c><c r="AA6" s="1"><v>4</v></c></row></sheetData></worksheet>',
        'xl/worksheets/a.xml' => '<worksheet><sheetData><row><c t="inlineStr"><is><t>0001</t></is></c>'
            . '<c t="b"><v>0</v></c></row></sheetData></worksheet>',
    );
    fixtureZip($path, $xlsx);
    $data = fileman_preview_SheetData::read($path, 'xlsx', 0);
    checkSheet($data['names'] === array('First', 'Second & last') && $data['date1904'], 'Workbook order, visible sheets and epoch');
    checkSheet($data['rows'] === array(5 => array(2 => 'Тест<br>', 4 => '13', 5 => '0', 6 => null, 26 => array('4', 14))), 'Sparse coordinates, cached values, missing result and date format');
    $data = fileman_preview_SheetData::read($path, 'xlsm', 1);
    checkSheet($data['rows'] === array(array('0001', 'FALSE')), 'Inline string and boolean on the second sheet');

    $ods = '<office:document-content xmlns:office="urn:office" xmlns:table="urn:table" xmlns:text="urn:text">'
        . '<table:table table:name="Лист"><table:table-row table:number-rows-repeated="5"><table:table-cell table:number-columns-repeated="16384"/></table:table-row>'
        . '<table:table-row table:number-rows-repeated="2"><table:table-cell table:number-columns-repeated="2"/>'
        . '<table:table-cell table:formula="of:=1-1" office:value="0"/><table:table-cell table:number-columns-repeated="2">'
        . '<text:p>A<text:s text:c="2"/>B<text:line-break/>C</text:p><text:p>D</text:p></table:table-cell>'
        . '<table:table-cell table:formula="of:=1+1"/></table:table-row></table:table>'
        . '<table:table table:name="Empty"/></office:document-content>';
    fixtureZip($path, array('content.xml' => $ods));
    $data = fileman_preview_SheetData::read($path, 'ods', 0);
    $row = array(2 => '0', 3 => "A  B\nC\nD", 4 => "A  B\nC\nD", 5 => null);
    checkSheet($data['rows'] === array(5 => $row, 6 => $row), 'Repeated ODS rows, columns, spaces and breaks');
    checkSheet(fileman_preview_SheetData::read($path, 'ods', 1)['rows'] === array(), 'Empty sheet');
    fixtureZip($path, array('content.xml' => str_replace('rows-repeated="2"', 'rows-repeated="900000"', $ods)));
    try {
        fileman_preview_SheetData::read($path, 'ods', 0);
        checkSheet(false, 'Excessive expansion accepted');
    } catch (LengthException $expected) {
    }
    fixtureZip($path, array('content.xml' => '<!DOCTYPE test>' . $ods));
    try {
        fileman_preview_SheetData::read($path, 'ods', 0);
        throw new LogicException('DTD accepted');
    } catch (RuntimeException $expected) {
    }
    $data = fileman_preview_SheetData::fromIndex('<h1>Бюджет</h1><table><tr><td/><td>123</td></tr></table>', 0);
    checkSheet($data['indexed'] && $data['names'] === array('Бюджет') && $data['rows'][0][1] === '123', 'Indexed Excel fallback');
    echo "Spreadsheet preview checks passed\n";
} finally {
    unlink($path);
}
