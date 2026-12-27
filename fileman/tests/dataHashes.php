<?php
// php fileman/tests/dataHashes.php — отделни потребители, записи и временен файл без инсталация.
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
});
function reportException($e) { throw $e; }
function expect($value, $message = 'failed') { if (!$value) throw new RuntimeException($message); }

require __DIR__ . '/fixtures/hash-index.php';
class fileman_Setup { static function get($key) { return 4; } }
class core_Users { static $id = 1; static function getCurrent() { return self::$id; } }
class core_Packs { static function isInstalled($name) { return $name === 'doc'; } }
class core_Permanent {
    const FOREVER_VALUE = 0;
    static $cursor = 0;
    static function get($key) { return self::$cursor; }
    static function set($key, $id, $ttl) { self::$cursor = $id; }
}
class fileman_Data {
    static $rows = array(), $links = 0;
    static function getQuery() { return new HashRows(self::$rows); }
    static function fetch($id) { return self::$rows[$id] ?? null; }
    static function getGoodFilePath($data, $createDir) { expect(!$createDir); return $data->path; }
    static function increaseLinks($id) { expect($id === 11); ++self::$links; }
}
class fileman_Log {
    static $recent, $uploads = array();
    static function fetchField($cond, $field) { return self::$recent[$cond[2]][$cond[1]] ?? null; }
    static function updateLogInfo($fh, $action) { expect($action === 'upload'); self::$uploads[] = $fh; }
}
class fileman_UploadUndo {
    static $claimed;
    static function claim($fh, $again) { expect($again); self::$claimed = $fh; }
}
class fileman_FileSafety {
    static $risk = 0;
    static function getDataRisk($id) { return self::$risk; }
    static function canProcess($file) { return empty($file->dangerRate); }
}
class core_Master {
    static $file, $saved, $denied, $events = array();
    static function fetch($id) { return self::$file; }
    static function fetchField() { return null; }
    static function getQuery() { return new HashRows(array(self::$file)); }
    static function haveRightFor($action, $file) { return self::$denied !== $action; }
    static function save($rec) { $rec->id = 2; $rec->fileHnd = 'copy'; self::$saved = $rec; }
    function invoke($name, $args) { self::$events[] = $name; }
}
class str { static function utf2ascii($value) { return $value; } }
class Mode { static function is($key) { return false; } }
class doc_Threads { static function restrictAccess($query, $userId, $view) { expect($userId === 2 && $view); } }
class doc_Files {
    static $links = array();
    static function getQuery() { return new HashRows(self::$links); }
    static function getFilesTime($doc) { return $doc->createdOn; }
}
class doc_Containers {
    static $allowed = false, $state = 'active';
    static function getDocument($id) { return new self(); }
    function fetch() { return (object) array('state'=>self::$state, 'createdOn'=>'past'); }
    function haveRightFor($action, $userId) { return self::$allowed && $action === 'single' && $userId === 2; }
}
class fileman_Versions {
    static $past;
    static function getHnd($fh, $time) { expect($time === 'past'); return $fh . '-1'; }
    static function parseHnd($fh) { return explode('-', $fh); }
    static function getFileRec($fh, $version) { return self::$past; }
}

require dirname(__DIR__) . '/DataHashes.class.php';
require dirname(__DIR__) . '/Files.class.php';

$path = tempnam(sys_get_temp_dir(), 'fileman-hash-');
try {
    file_put_contents($path, 'hello');
    $item = array('size'=>5, 'sha256'=>hash('sha256', 'hello'));
    $data = fileman_Data::$rows[11] = (object) array('id'=>11, 'path'=>$path, 'fileLen'=>5);
    $file = fileman_Files::$file = (object) array('id'=>1, 'dataId'=>11, 'fileHnd'=>'original', 'state'=>'active',
        'bucketId'=>4, 'name'=>'old.txt', 'createdBy'=>1);
    $lookup = function () use ($item) { return fileman_DataHashes::findReusable($item); };
    expect(!$lookup(), 'no index');
    fileman_DataHashes::remember(11);
    fileman_DataHashes::remember(11);
    expect($lookup()->file === $file && $lookup()->path === $path, 'owner');
    $lengths = array(hash('sha256','hell')=>4, hash('sha256','o')=>1);
    $matches = fileman_ChunkHashes::findParts($lengths, 4);
    expect($matches[hash('sha256','hell')] === array(11,0) && $matches[hash('sha256','o')] === array(11,1), 'whole and short parts');
    expect(!fileman_ChunkHashes::findParts($lengths, 3), 'different chunk size');
    expect(!fileman_ChunkHashes::findParts(array(hash('sha256','o')=>4), 4), 'incorrect last length');
    expect(!fileman_DataHashes::findReusable(array_replace($item, array('size'=>6))), 'wrong size');
    expect(!fileman_DataHashes::findReusable(array_replace($item, array('sha256'=>hash('sha256', 'other')))), 'wrong hash');
    file_put_contents($path, 'other');
    expect(!$lookup(), 'changed contents, same length');
    file_put_contents($path, 'hello');
    core_Users::$id = 0;
    expect(!$lookup(), 'anonymous');
    core_Users::$id = 2;
    expect(!$lookup(), 'bucket access alone is insufficient');
    expect(!fileman_ChunkHashes::findParts($lengths, 4), 'no block discovery by hash');
    fileman_Log::$recent[2][11] = 1;
    expect($lookup()->file === $file, 'recent file');
    foreach (array('single','download') as $action) {
        fileman_Files::$denied = $action;
        expect(!$lookup(), $action);
    }
    fileman_Files::$denied = null;
    $file->dangerRate = 0.1;
    expect(!$lookup(), 'unsafe');
    $file->dangerRate = 0;
    fileman_FileSafety::$risk = 1;
    expect(!$lookup(), 'risk in another copy');
    expect(!fileman_ChunkHashes::findParts($lengths, 4), 'blocked source across copies');
    fileman_FileSafety::$risk = 0;
    $file->state = 'rejected';
    expect(!$lookup(), 'rejected');
    $file->state = 'active';
    $past = fileman_Versions::$past = clone $file;
    $past->_version = 1;
    $file->dataId = 12;
    expect(!$lookup(), 'recent handle changed version');
    doc_Files::$links[] = (object) array('fileHnd'=>'original', 'containerId'=>3, 'dataId'=>11);
    expect(!$lookup(), 'inaccessible document');
    doc_Containers::$allowed = true;
    doc_Containers::$state = 'rejected';
    expect(!$lookup(), 'withdrawn document');
    doc_Containers::$state = 'active';
    expect($lookup()->file === $past, 'visible document version');
    expect(fileman_ChunkHashes::findParts($lengths, 4) === $matches, 'readable historic version');
    $past->dataId = 12;
    expect(!$lookup(), 'document sees other data');
    $past->dataId = 11;
    $file->dataId = 11;
    $file->name = 'old_1.txt';
    $handle = fileman_Files::absorbData(11, 4, 'old.txt', false, $created, $file);
    expect(!$created && $handle === 'original' && fileman_UploadUndo::$claimed === $handle, 'claim verified handle');
    $handle = fileman_Files::absorbData(11, 5, 'new.txt', false, $created, $file);
    $new = fileman_Files::$saved;
    expect($created && $handle === 'copy' && $new->dataId === 11 && $new->bucketId === 5 && $new->name === 'new.txt', 'new destination');
    fileman_Files::absorbData(11, 4, 'old.txt', false, $created, $past);
    expect($created && fileman_Data::$links === 2 && fileman_Log::$uploads === array('original','copy','copy'), 'never attach the current version instead');
    expect(count(fileman_Files::$events) === 6, 'preserve file hooks');

    fileman_Data::$rows[12] = (object) array('id'=>12, 'path'=>$path . '.absent', 'fileLen'=>5);
    fileman_Data::$rows[13] = (object) array('id'=>13, 'path'=>$path, 'fileLen'=>5);
    $hashes = new fileman_DataHashes();
    core_Manager::$chunks = array();
    $hashes->cron_IndexData();
    expect(count(core_Manager::$chunks) === 4, 'backfill includes files indexed before chunk support');
    expect(core_Permanent::$cursor === 13 && array_keys($hashes::$rows) === array(11,13), 'backfill skips missing files');
    core_Permanent::$cursor = 12;
    $hashes->cron_IndexData();
    expect(core_Permanent::$cursor === 13, 'backfill advances over already known rows');
    file_put_contents($path, 'aaaaaaaaaaaa');
    core_Manager::$chunks = array();
    $hash = fileman_ChunkHashes::indexFile((object) array('id'=>14, 'fileLen'=>12), $path, 4);
    expect($hash === hash('sha256','aaaaaaaaaaaa') && count(core_Manager::$chunks) === 1, 'one source location per distinct block');
    expect(!fileman_ChunkHashes::eligible(4,4) && !fileman_ChunkHashes::eligible(32769,4), 'single and excessive part count');
    echo PHP_VERSION, " PASS content index, access, versions, safety, file records, backfill\n";
} finally {
    unlink($path);
}
