<?php


/**
 * Сваляне на риска от вирус: чиста присъда, риск от стара версия и ръчно отблокиране.
 * Изолирани проверки със симулирани записи, без база и без мрежа.
 *
 * @category  bgerp
 * @package   fileman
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

class core_Packs
{
    public static function isInstalled($name) { return $name === 'vtotal'; }
}

/** Заявка върху записи в паметта: само условията, които ползва fileman_FileSafety. */
class riskTestQuery
{
    private $rows;
    private $dataId;
    private $handles = array();
    private $positive = false;
    private $inField;
    private $inValues = array();

    public function __construct($rows) { $this->rows = $rows; }

    public function where($cond)
    {
        if (is_array($cond)) {
            $this->dataId = (int) $cond[1];
        } elseif ($cond === '#dangerRate > 0') {
            $this->positive = true;
        } else {
            throw new RuntimeException('Unexpected condition ' . $cond);
        }
    }

    public function in($field, $values, $not = false, $or = false)
    {
        if ($field === 'fileHnd' && $or) {
            $this->handles = array_values((array) $values);
        } else {
            $this->inField = $field;
            $this->inValues = array_map('intval', (array) $values);
        }
    }

    public function show($fields) {}

    public function fetch()
    {
        while ($row = array_shift($this->rows)) {
            if ($this->dataId !== null && (int) ($row->dataId ?? 0) !== $this->dataId && !in_array($row->fileHnd ?? '', $this->handles, true)) continue;
            if ($this->positive && ($row->dangerRate ?? 0) <= 0) continue;
            if ($this->inField && !in_array((int) ($row->{$this->inField} ?? 0), $this->inValues, true)) continue;

            return clone $row;
        }

        return false;
    }
}

class vtotal_Checks
{
    public static $rows = array();

    public static function fetch($cond, $fields, $cache)
    {
        foreach (self::$rows as $row) {
            if ((int) $row->filemanDataId === (int) $cond[1]) return clone $row;
        }

        return false;
    }

    public static function getQuery() { return new riskTestQuery(self::$rows); }

    public static function save($rec, $fields)
    {
        self::$rows[$rec->id] = clone $rec;
        // Както vtotal_Checks::on_AfterSave
        if (fileman_FileSafety::vtRate($rec->rateByVT) > 0) {
            fileman_FileSafety::markData($rec->filemanDataId, fileman_FileSafety::vtRate($rec->rateByVT));
        } else {
            fileman_FileSafety::recheckData($rec->filemanDataId);
        }
    }
}

class fileman_Files
{
    public static $rows = array();

    public static function fetch($cond, $fields, $cache)
    {
        $byId = strpos($cond[0], '#id') === 0;
        foreach (self::$rows as $row) {
            if (($byId ? $row->id : $row->dataId) == $cond[1] && $row->dangerRate > 0) return clone $row;
        }

        return false;
    }

    public static function getQuery() { return new riskTestQuery(self::$rows); }

    /** Както fileman_Files::on_BeforeSaveFields: обикновеният запис не сваля риска. */
    public static function save($rec, $fields)
    {
        $old = self::$rows[$rec->id]->dangerRate ?? 0;
        if ($old > 0 && $old >= $rec->dangerRate && empty($rec->_riskRecheck)) return $rec->id;
        self::$rows[$rec->id]->dangerRate = $rec->dangerRate;

        return $rec->id;
    }
}

class fileman_Versions
{
    public static $rows = array();

    public static function getQuery() { return new riskTestQuery(self::$rows); }

    public static function getList($fh)
    {
        return array_filter(self::$rows, function ($row) use ($fh) { return $row->fileHnd === $fh; });
    }
}

class fileman_Download
{
    public static function revokePublicFile($id, $force) {}
}

function expect($cond)
{
    if (!$cond) throw new RuntimeException('expect');
}

function checkRisk($ok, $name)
{
    global $checks;
    if (!$ok) throw new RuntimeException($name);
    $checks++;
}

function riskFile($id)
{
    return fileman_Files::$rows[$id];
}

$checks = 0;
// a: текущи данни 2, стара версия с данни 1; b: копие с данни 1; c: независим файл
fileman_Files::$rows = array(
    1 => (object) array('id' => 1, 'fileHnd' => 'aaa', 'dataId' => 2, 'dangerRate' => null),
    2 => (object) array('id' => 2, 'fileHnd' => 'bbb', 'dataId' => 1, 'dangerRate' => null),
    3 => (object) array('id' => 3, 'fileHnd' => 'ccc', 'dataId' => 3, 'dangerRate' => null),
);
fileman_Versions::$rows = array(
    1 => (object) array('fileHnd' => 'aaa', 'version' => 1, 'dataId' => 1),
    2 => (object) array('fileHnd' => 'aaa', 'version' => 2, 'dataId' => 2),
);

vtotal_Checks::save((object) array('id' => 1, 'filemanDataId' => 1, 'rateByVT' => '1|80'), 'rateByVT');
checkRisk(fileman_FileSafety::isBlocked(riskFile(1)) && fileman_FileSafety::isBlocked(riskFile(2)), 'Detection marks copies and history');
checkRisk(!fileman_FileSafety::isBlocked(riskFile(3)), 'Independent file untouched');

vtotal_Checks::save((object) array('id' => 2, 'filemanDataId' => 2, 'rateByVT' => '0|80'), 'rateByVT');
checkRisk(fileman_FileSafety::isBlocked(riskFile(1)), 'Clean current data keeps the risk from an old version');

vtotal_Checks::save((object) array('id' => 1, 'filemanDataId' => 1, 'rateByVT' => '0|80'), 'rateByVT');
checkRisk(!fileman_FileSafety::isBlocked(riskFile(1)) && !fileman_FileSafety::isBlocked(riskFile(2)), 'Clean rescan clears the risk');

vtotal_Checks::save((object) array('id' => 1, 'filemanDataId' => 1, 'rateByVT' => '2|80'), 'rateByVT');
checkRisk(fileman_FileSafety::isBlocked(riskFile(1)), 'New detection blocks again');
fileman_FileSafety::clearRisk(riskFile(1));
checkRisk(vtotal_Checks::$rows[1]->rateByVT === '!2|80', 'Verdict kept as reviewed');
checkRisk(!fileman_FileSafety::isBlocked(riskFile(1)) && !fileman_FileSafety::isBlocked(riskFile(2)), 'Manual unblock');
checkRisk(fileman_FileSafety::vtRate('!2|80') == 0, 'Reviewed verdict is not a risk');

// Риск без присъда във VirusTotal (напр. Avast) се сваля ръчно
fileman_Files::$rows[3]->dangerRate = 0.5;
checkRisk(fileman_FileSafety::isBlocked(riskFile(3)), 'Risk without a VT verdict');
fileman_FileSafety::clearRisk(riskFile(3));
checkRisk(!fileman_FileSafety::isBlocked(riskFile(3)), 'Manual unblock without a VT verdict');
echo "Risk recheck: {$checks} checks passed.\n";
