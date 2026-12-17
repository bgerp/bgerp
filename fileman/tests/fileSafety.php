<?php


/**
 * Изолирани проверки със симулирани оценки, без мрежа и без файлове.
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
require dirname(__DIR__) . '/exception/UnsafeFile.class.php';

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
}

function checkSafety($ok, $name)
{
    global $checks;
    if (!$ok) throw new RuntimeException($name);
    $checks++;
}

$checks = 0;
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
checkSafety(!fileman_FileSafety::canProcess($file), 'Any positive risk');
$file->dangerRate = null;
// Само рискът от вирус спира файла; форматът и макросите не са причина.
foreach (array('report.XLSM', 'legacy.xls', 'letter.doc', 'macros.docm', 'data.csv', 'sheet.ods', 'file.txt') as $name) {
    $file->name = $name;
    checkSafety(fileman_FileSafety::canProcess($file), 'Format alone is not refused: ' . $name);
}
$file->dataId = 1;
checkSafety(fileman_FileSafety::reason($file) === 'malware_risk', 'Refusal covers any format');
checkSafety(fileman_FileSafety::reason((object) array()) === 'missing_data', 'Missing data');
echo "File safety: {$checks} checks passed.\n";
