<?php


/**
 * Изолирани проверки с временни файлове и симулирани оценки, без мрежа и без изпълним код.
 *
 * @category  bgerp
 * @package   fileman
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
});
require dirname(__DIR__) . '/FileSafety.class.php';
require dirname(__DIR__) . '/OfficeSafety.class.php';
require dirname(__DIR__) . '/exception/UnsafeFile.class.php';

class fileman_Setup
{
    public static $check = 'yes';
    public static function get($name)
    {
        if ($name !== 'CHECK_OFFICE_PREVIEW') throw new RuntimeException('Unexpected fileman setting');

        return self::$check;
    }
}

class core_Packs
{
    public static $installed = false;
    public static function isInstalled($name) { return $name === 'vtotal' && self::$installed; }
}

class vtotal_Checks
{
    public static $rates = array();
    public static function fetch($query, $fields, $cache)
    {
        if (!core_Packs::$installed || $cache) throw new RuntimeException('Unexpected VT lookup');

        return (object) array('rateByVT' => self::$rates[$query[1]] ?? null);
    }
}

class fileman_Files
{
    public static $flagged = array();
    public static function fetch($query, $fields, $cache)
    {
        if ($cache || strpos($query[0], '#dangerRate > 0') === false) throw new RuntimeException('Unexpected risk query');

        return !empty(self::$flagged[$query[1]]);
    }
    public static function getExt($name) { return strtolower(pathinfo($name, PATHINFO_EXTENSION)); }
}

class fileman_Data
{
    public static $path;
    public static $reads = 0;
    public static function fetchField($id, $field) { self::$reads++; return self::$path; }
}

class core_Cache
{
    public static function remember($type, $key, $callback, $depends, $minutes)
    {
        static $cache = array();
        $id = serialize($key);

        return $cache[$id] ?? ($cache[$id] = $callback());
    }
}

function checkSafety($ok, $name)
{
    global $checks;
    if (!$ok) throw new RuntimeException($name);
    $checks++;
}

function packageSafety($parts, $expected, $name, $ext = 'xlsx')
{
    $zip = new ZipArchive();
    $path = fileman_Data::$path;
    if ($zip->open($path, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot write fixture');
    foreach ($parts as $part => $xml) $zip->addFromString($part, $xml);
    $zip->close();
    clearstatcache();

    checkSafety(fileman_OfficeSafety::check($path, $ext) === $expected, $name);
}

$checks = 0;
fileman_Data::$path = tempnam(sys_get_temp_dir(), 'file-safety-');
try {
    $base = array('[Content_Types].xml' => '<Types><Default Extension="bin" ContentType="application/vnd.openxmlformats-officedocument.oleObject"/></Types>',
        '_rels/.rels' => '<Relationships><Relationship Type="officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<workbook/>', 'xl/worksheets/sheet1.xml' => '<worksheet><c><f>SUM(B2:C2)</f></c></worksheet>');
    packageSafety($base, true, 'Ordinary workbook with unused type declaration');
    packageSafety(array('_rels/.rels' => str_replace('xl/workbook', '/xl/workbook', $base['_rels/.rels'])) + $base, true, 'Package root target');
    $file = (object) array('dataId' => 1, 'name' => 'report.xlsx', 'dangerRate' => null);
    checkSafety(fileman_FileSafety::canProcess($file), 'Optional VT absent');
    core_Packs::$installed = true;
    $file->dangerRate = -1;
    checkSafety(fileman_FileSafety::canProcess($file), 'Unknown result');
    $file->dangerRate = 0;
    vtotal_Checks::$rates[1] = '0|80';
    checkSafety(fileman_FileSafety::canProcess($file), 'No detections');
    vtotal_Checks::$rates[1] = '1|80';
    try {
        fileman_FileSafety::requireAllowed($file);
        checkSafety(false, 'Late VT detection ignored');
    } catch (fileman_exception_UnsafeFile $e) {
        checkSafety($e->getMessage() === 'malware_risk', 'One detection after cached check');
    }
    unset(vtotal_Checks::$rates[1]);
    fileman_Files::$flagged[1] = true;
    checkSafety(!fileman_FileSafety::canProcess($file), 'Another handle for flagged data');
    $file->dataId = 2;
    $file->dangerRate = 0.000001;
    checkSafety(!fileman_FileSafety::canProcess($file, true) && fileman_Data::$reads === 1, 'No reads for any positive risk');
    $file->dangerRate = null;
    checkSafety(fileman_FileSafety::canProcess($file) && fileman_Data::$reads === 2, 'Changed data requires its own inspection');
    $file->name = 'report.XLSM';
    checkSafety(!fileman_FileSafety::canProcess($file), 'Macro-enabled extension refused');
    $file->name = 'legacy.xls';
    checkSafety(!fileman_FileSafety::canProcess($file) && fileman_FileSafety::canProcess($file, true), 'Legacy fileman preview only');
    $file->name = 'file.txt';
    checkSafety(fileman_FileSafety::canProcess($file), 'Ordinary text');
    $file->dataId = 1;
    checkSafety(!fileman_FileSafety::canProcess($file), 'Refusal covers non-Office files');

    foreach (array('xl/VbaProject.bin', 'xl/activeX/part.xml', 'xl/embeddings/item.xml', 'xl/connections.xml',
        'xl/externalLinks/item.xml', 'xl/queryTables/item.xml', 'xl/macroSheets/item.xml', 'xl/../part.xml',
        'xl/Workbook.xml', 'Basic/item.xml', 'Scripts/item.xml') as $path) {
        packageSafety(array($path => '<inert/>') + $base, false, $path);
    }
    foreach (array('<broken>', '<!DOCTYPE test><test/>', '<documentMacros/>', '<f>WEBSERVICE()</f>',
        '<f>RTD()</f>', '<f>IMAGE()</f>', '<definedName>HYPERLINK()</definedName>', '<oleObject/>') as $xml) {
        packageSafety(array('xl/extra.xml' => $xml) + $base, false, $xml);
    }
    $link = '<Relationships><Relationship Type="ref/hyperlink" TargetMode="External" Target="https://example.invalid/"/></Relationships>';
    packageSafety(array('xl/_rels/workbook.xml.rels' => $link) + $base, true, 'Ordinary clickable link');
    packageSafety(array('xl/_rels/workbook.xml.rels' => str_replace('hyperlink', 'image', $link)) + $base, false, 'Remote image');
    packageSafety(array('[Content_Types].xml' => '<Types><Override ContentType="macroEnabled"/></Types>') + $base, false, 'Macro content type');
    packageSafety($base, false, 'Mislabeled document', 'docx');
    packageSafety(array('xl/workbook.xml' => '<text/>') + $base, false, 'Incorrect document root');
    $word = array('word/document.xml' => '<document><t>WEBSERVICE()</t></document>',
        '[Content_Types].xml' => '<Types/>', '_rels/.rels' => '<Relationships/>');
    packageSafety($word, true, 'Ordinary Word text', 'docx');
    packageSafety(array('word/document.xml' => '<document><instrText>INCLUDE</instrText><instrText>TEXT</instrText></document>') + $word,
        false, 'Field instruction split across runs', 'docx');
    $odf = array('content.xml' => '<document-content/>', 'META-INF/manifest.xml' => '<manifest/>');
    packageSafety($odf, true, 'Simple ODF', 'ods');
    $keys = 'Configurations2/accelerator/current.xml';
    packageSafety(array($keys => '') + $odf, true, 'Empty ODF keyboard configuration', 'ods');
    $sheet = (object) array('name' => 'example.ods', 'dataId' => 10);
    foreach (array('no', 'yes') as $mode) {
        fileman_Setup::$check = $mode;
        checkSafety(fileman_FileSafety::canProcess($sheet, true) && fileman_FileSafety::canProcess($sheet), 'ODF preview and tools ' . $mode);
        vtotal_Checks::$rates[10] = '1|80';
        checkSafety(fileman_FileSafety::reason($sheet, true) === 'malware_risk', 'ODF risk overrides preview setting ' . $mode);
        unset(vtotal_Checks::$rates[10]);
    }
    packageSafety(array($keys => '<broken>') + $odf, false, 'Malformed ODF keyboard configuration', 'ods');
    packageSafety(array($keys => '<script/>') + $odf, false, 'Nonempty ODF keyboard configuration is checked', 'ods');
    $sheet->dataId = 11;
    checkSafety(fileman_FileSafety::reason($sheet, true) === 'unsafe_office', 'Enabled preview check');
    fileman_Setup::$check = 'no';
    checkSafety(fileman_FileSafety::canProcess($sheet, true) && !fileman_FileSafety::canProcess($sheet), 'Only preview skips the structural check');
    checkSafety(fileman_FileSafety::reason((object) array(), true) === 'missing_data', 'Missing data even with preview check off');
    packageSafety(array('content.xml' => '', $keys => '') + $odf, false, 'Empty ODF document', 'ods');
    packageSafety(array('META-INF/manifest.xml' => '') + $odf, false, 'Empty ODF manifest', 'ods');
    packageSafety(array('other.xml' => '') + $odf, false, 'Other empty XML part', 'ods');
    packageSafety(array($keys => '') + $base, false, 'ODF exception does not apply to OOXML');
    packageSafety(array('content.xml' => '<document-content><cell formula="WEBSERVICE()"/></document-content>') + $odf, false, 'ODF formula', 'ods');
    packageSafety(array('META-INF/manifest.xml' => '<manifest><encryption-data/></manifest>') + $odf, false, 'Encrypted ODF', 'odt');
    file_put_contents(fileman_Data::$path, '<document><table/></document>');
    checkSafety(fileman_OfficeSafety::check(fileman_Data::$path, 'fods'), 'Flat ODF');
    file_put_contents(fileman_Data::$path, '<document><script/></document>');
    checkSafety(!fileman_OfficeSafety::check(fileman_Data::$path, 'fods'), 'Script marker in flat ODF');
    file_put_contents(fileman_Data::$path, 'No document');
    checkSafety(!fileman_OfficeSafety::check(fileman_Data::$path, 'xlsx'), 'Unreadable package');
    file_put_contents(fileman_Data::$path, "Example,-4,=SUM(A1:B1)\nWEBSERVICE(),test\n");
    checkSafety(fileman_OfficeSafety::checkDelimited(fileman_Data::$path), 'Ordinary CSV formula and literal function name');
    file_put_contents(fileman_Data::$path, "Example;\"=WEBSERVICE()\"\n");
    checkSafety(!fileman_OfficeSafety::checkDelimited(fileman_Data::$path), 'Active function in quoted CSV field');
    file_put_contents(fileman_Data::$path, "\xEF\xBB\xBF=RTD()\tTest\n");
    checkSafety(!fileman_OfficeSafety::checkDelimited(fileman_Data::$path), 'Active function in first TSV field');
} finally {
    unlink(fileman_Data::$path);
}
echo "File safety: {$checks} checks passed.\n";
