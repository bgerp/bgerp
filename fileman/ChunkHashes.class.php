<?php


/**
 * Индекс на частите от записани файлове. Самите байтове остават във fileman_Data.
 *
 * @package fileman
 * @license GPL 3
 */
class fileman_ChunkHashes extends core_Manager
{
    // Ограничаваме размера на индекса и метаданните при много малка настройка за част.
    const MAX_PARTS = 8192;


    public $title = 'SHA-256 на части от файлове';


    public $canRead = 'no_one';


    public $canWrite = 'no_one';


    public function description()
    {
        $this->FLD('dataId', 'key(mvc=fileman_Data)', 'caption=Данни,notNull');
        $this->FLD('chunkSize', 'int', 'caption=Размер на част,notNull');
        $this->FLD('partNo', 'int', 'caption=Номер на част,notNull');
        $this->FLD('sha256', 'varchar(64,collate=ascii_bin)', 'caption=SHA-256,notNull');
        $this->setDbUnique('dataId,chunkSize,partNo');
        $this->setDbIndex('sha256');
    }


    public static function storageReady()
    {
        static $ready;
        if (!isset($ready)) {
            $mvc = cls::get(__CLASS__);
            $ready = $mvc->db->tableExists($mvc->dbTableName);
        }

        return $ready;
    }


    public static function eligible($size, $chunkSize)
    {
        return $chunkSize > 0 && $size > $chunkSize && $size <= self::MAX_PARTS * $chunkSize;
    }


    /** Едно четене на записаните байтове за целия файл и за частите му. */
    public static function indexFile($data, $path, $chunkSize)
    {
        $input = @fopen($path, 'rb');
        if (!$input) return false;
        $whole = hash_init('sha256');
        $rows = array();
        try {
            for ($offset = 0; $offset < $data->fileLen; $offset += $chunkSize) {
                $part = hash_init('sha256');
                $left = min($chunkSize, $data->fileLen - $offset);
                while ($left > 0) {
                    $bytes = fread($input, min(1048576, $left));
                    if ($bytes === false || $bytes === '') return false;
                    hash_update($part, $bytes);
                    hash_update($whole, $bytes);
                    $left -= strlen($bytes);
                }
                // Достатъчно е първото срещане, дори за файл с много еднакви части.
                $digest = hash_final($part);
                if (!isset($rows[$digest])) {
                    $rows[$digest] = (object) array('dataId' => $data->id, 'chunkSize' => $chunkSize,
                        'partNo' => intdiv($offset, $chunkSize), 'sha256' => $digest);
                }
            }
        } finally {
            fclose($input);
        }
        // Част 0 служи за признак за завършен индекс, затова я записваме последна.
        cls::get(__CLASS__)->saveArray(array_reverse($rows), 'dataId,chunkSize,partNo,sha256');

        return hash_final($whole);
    }


    /** За вече индексираните цели файлове попълваме само липсващите части. */
    public static function needsIndex($rows, $chunkSize)
    {
        $needed = array();
        foreach ($rows as $data) {
            if (self::eligible($data->fileLen, $chunkSize)) $needed[$data->id] = true;
        }
        if (!$needed || !self::storageReady()) return array();

        $query = self::getQuery();
        $query->in('dataId', array_keys($needed));
        $query->where(array('#chunkSize = [#1#]', $chunkSize));
        $query->where('#partNo = 0');
        $query->show('dataId');
        while ($rec = $query->fetch()) unset($needed[$rec->dataId]);

        return $needed;
    }


    /** Връщаме само вътрешни адреси в достъпни данни, никога към браузъра. */
    public static function findParts($lengths, $chunkSize)
    {
        $matches = array();
        try {
            if (!$lengths || core_Users::getCurrent() <= 0 || !self::storageReady()) return array();
            $query = self::getQuery();
            $query->in('sha256', array_keys($lengths));
            $query->where(array('#chunkSize = [#1#]', $chunkSize));
            // Едни и същи блокове (например нули) може да се срещат в много файлове.
            $query->limit(256);
            $sources = array();
            while ($row = $query->fetch()) {
                if (isset($matches[$row->sha256])) continue;
                if (!array_key_exists($row->dataId, $sources)) {
                    if (count($sources) >= 16) continue;
                    $sources[$row->dataId] = fileman_DataHashes::readableSource($row->dataId);
                }
                $source = $sources[$row->dataId];
                if (!$source) continue;
                $length = min($chunkSize, $source->size - $row->partNo * $chunkSize);
                if ($length !== $lengths[$row->sha256]) continue;
                $matches[$row->sha256] = array((int) $row->dataId, (int) $row->partNo);
                if (count($matches) === count($lengths)) break;
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // При недостъпен индекс клиентът изпраща байтовете.
            reportException($e);
        }

        return $matches;
    }
}
