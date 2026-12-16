<?php


// Run from the CLI. All fixtures are local, synthetic and temporary.
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
});
require dirname(__DIR__) . '/preview/SheetData.class.php';
require dirname(__DIR__) . '/preview/XlsxFormula.class.php';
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
    checkSheet(empty($data['calculated']), 'No calculation notice without a derived value');
    $data = fileman_preview_SheetData::read($path, 'xlsm', 1);
    checkSheet($data['rows'] === array(array('0001', 'FALSE')), 'Inline string and boolean on the second sheet');

    // Saving an edited XLSX draft drops obsolete formula results on all sheets.
    $xlsx['xl/workbook.xml'] = str_replace('First', 'Продажби', $xlsx['xl/workbook.xml']);
    $xlsx['xl/styles.xml'] = str_replace('numFmtId="14"', 'numFmtId="2"', $xlsx['xl/styles.xml']);
    $xlsx['xl/worksheets/b.xml'] = '<worksheet><sheetData>'
        . '<row r="1"><c r="A1"><v>3</v></c><c r="B1" t="inlineStr"><is><t>100</t></is></c></row>'
        . '<row r="2"><c r="B2"><v>20</v></c><c r="C2" s="1"><f t="shared" ref="C2:C3" si="0">B2*$A$1</f></c></row>'
        . '<row r="3"><c r="B3"><v>11</v></c><c r="C3" s="1"><f t="shared" si="0"/></c></row>'
        . '<row r="4"><c r="C4" s="1"><f>SUM(C2:C3)</f></c><c r="D4"><f>C4*2</f><v>0</v></c></row>'
        . '<row r="5"><c r="A5"><f>ROUND((C4+7)*1.2,2)</f></c><c r="B5"><f>SUM(B1:B3)</f></c>'
        . '<c r="C5"><f>C4-93</f></c><c r="D5"><f>SUM(D4,C5)</f></c></row>'
        . '<row r="6"><c r="A6"><f>average(B1:B3)</f></c><c r="B6"><f>MAX(C2:C3)-MIN(C2:C3)</f></c>'
        . '<c r="C6"><f>COUNT(C2:C5)</f></c><c r="D6"><f>ROUND(1+2*3/4-10%,1)</f></c></row>'
        . '<row r="7"><c r="B7"><f t="shared" si="1" ref="B7:C7">B$2+$A1</f><v>23</v></c>'
        . '<c r="C7"><f t="shared" si="1"/></c><c r="D7"><f t="shared" si="2"/></c></row>'
        . '<row r="8"><c r="A8"><f>IF(B2&gt;0,C2/B2,0)</f></c><c r="B8"><f>IF(C5&gt;0,A1/C5,0)</f></c>'
        . '<c r="C8"><f>2*IF(B2&lt;=B3,0,ROUND(C2/B2,2))</f></c><c r="D8"><f>IF(C5=0,1/0,5)</f></c></row></sheetData></worksheet>';
    $xlsx['xl/worksheets/a.xml'] = '<worksheet><sheetData><row r="1">'
        . '<c r="A1" s="1"><f>Продажби!C4</f></c><c r="B1"><f>SUM(&apos;Продажби&apos;!$C$2:C3)</f></c>'
        . '<c r="C1"><f>Hidden!A1</f></c><c r="D1"><f>[Other.xlsx]First!B2</f></c>'
        . '<c r="E1"><f>UNSUPPORTED(2)</f></c><c r="F1"><f>SUM(E1:E1)</f></c>'
        . '<c r="G1"><f>H1</f></c><c r="H1"><f>G1</f></c><c r="I1"><f>2/0</f></c>'
        . '<c r="J1"><f>SUM(A1:XFD1048576)</f></c><c r="K1"><f>1+2</f><v/></c></row>'
        . '<row r="2"><c r="A2"><f>2+3 trailing</f></c><c r="B2"><f>1E999</f></c>'
        . '<c r="C2"><f>' . str_repeat('(', 80) . '2' . str_repeat(')', 80) . '</f></c>'
        . '<c r="D2"><f t="array" ref="D2">A1*2</f></c><c r="E2"><f>3+4</f></c></row></sheetData></worksheet>';
    $xlsx['xl/worksheets/hidden.xml'] = '<worksheet><sheetData><row><c r="A1"><v>999</v></c></row></sheetData></worksheet>';
    fixtureZip($path, $xlsx);
    $hash = hash_file('sha256', $path);
    $data = fileman_preview_SheetData::read($path, 'xlsx', 0);
    checkSheet(!empty($data['calculated']) && $data['rows'][1][2] === array('60', 2) && $data['rows'][2][2] === array('33', 2), 'Shared formula offsets, fixed references and numeric formats');
    checkSheet($data['rows'][3] === array(2 => array('93', 2), 3 => '0'), 'Recalculate SUM and prefer an existing cached zero');
    checkSheet($data['rows'][4] === array('120', '31', '0', '0'), 'Arithmetic, rounding, numeric cells only and zero results');
    checkSheet($data['rows'][5] === array('15.5', '27', '4', '2.4'), 'Aggregate functions, operator priority and percentages');
    checkSheet($data['rows'][6] === array(1 => '23', 2 => '63', 3 => null), 'Cached shared master, mixed references and a missing master');
    checkSheet($data['rows'][7] === array('3', '0', '6', null), 'Numeric IF evaluates only the selected branch, including nested functions');
    $data = fileman_preview_SheetData::read($path, 'xlsx', 1);
    checkSheet($data['rows'][0] === array(array('93', 2), '93', null, null, null, null, null, null, null, null, '3'),
        'Visible sheets only, no external references, unsupported functions, cycles, division by zero or excessive ranges');
    checkSheet($data['rows'][1] === array(null, null, null, null, '7'), 'Invalid, non-finite, nested and array formulas leave other cells readable');
    checkSheet(strpos(json_encode($data), 'Other.xlsx') === false && hash_file('sha256', $path) === $hash, 'No formulas returned and no writes to the workbook');
    $data = fileman_preview_SheetData::read($path, 'xlsm', 0);
    checkSheet(empty($data['calculated']) && $data['rows'][3] === array(2 => null, 3 => '0'), 'XLSM still shows saved values only');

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
