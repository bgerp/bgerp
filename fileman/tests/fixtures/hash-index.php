<?php
// Общ индекс в паметта за изолираните тестове на правата и HTTP протокола.
if (PHP_SAPI !== 'cli' && (PHP_SAPI !== 'cli-server' || !getenv('RAW_UPLOAD_TEST_DIR'))) exit;

class HashRows {
    private $rows;
    function __construct($rows) { $this->rows = $rows; }
    function where($cond) {
        foreach ($this->rows as $id => $r) {
            if ($cond === '#partNo = 0') {
                if ($r->partNo !== 0) unset($this->rows[$id]);
                continue;
            }
            if (is_string($cond)) {
                if ($cond !== "#bucketId = '{$r->bucketId}' AND #dataId = '{$r->dataId}'") unset($this->rows[$id]);
                continue;
            }
            if (strpos($cond[0], '#chunkSize') !== false && $r->chunkSize !== $cond[1]) unset($this->rows[$id]);
            if (strpos($cond[0], '#fileHnd') !== false && $r->fileHnd !== $cond[1]) unset($this->rows[$id]);
            if (strpos($cond[0], 'REGEXP') !== false && !preg_match('/' . $cond[1] . '/i', $r->name)) unset($this->rows[$id]);
            if (isset($cond[2]) && ($r->dataId != $cond[1] || $r->createdBy != $cond[2])) unset($this->rows[$id]);
            if (strpos($cond[0], '#id >') !== false && $id <= $cond[1]) unset($this->rows[$id]);
        }
    }
    function limit($n) { $this->rows = array_slice($this->rows, 0, $n, true); }
    function show() {}
    function orderBy() {}
    function in($field, $values) {
        foreach ($this->rows as $id=>$row) if (!in_array($row->$field, $values, true)) unset($this->rows[$id]);
    }
    function fetch() { return array_shift($this->rows); }
    function fetchAll() { return $this->rows; }
}

class cls { static function get($class) { return new $class(); } }
class core_Manager {
    public $db, $dbTableName = 'hashes';
    static $rows = array();
    function __construct() { $this->db = $this; }
    function tableExists() { return true; }
    static $chunks = array();
    static function getQuery() { return new HashRows(static::class === 'fileman_ChunkHashes' ? self::$chunks : self::$rows); }
    function saveArray($rows, $fields) {
        foreach ($rows as $r) self::$chunks[$r->dataId . '-' . $r->chunkSize . '-' . $r->partNo] = $r;
        return true;
    }
    static function fetchField($cond, $field = 'id') {
        if ($field === 'id') return isset(self::$rows[$cond[1]]) ? $cond[1] : null;
        foreach (self::$rows as $row) if ($row->sha256 === $cond[1]) return $row->dataId;
    }
    static function save($rec, $fields, $mode) {
        expect($mode === 'IGNORE' && empty(self::$rows[$rec->dataId]), 'index each data record once');
        self::$rows[$rec->dataId] = $rec;
        return $rec->dataId;
    }
}

require dirname(__DIR__, 2) . '/ChunkHashes.class.php';
