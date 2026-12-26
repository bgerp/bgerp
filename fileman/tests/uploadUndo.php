<?php
// php fileman/tests/uploadUndo.php — временни разписки и модели в паметта.
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException($message, 0, $level, $file, $line);
});
define('EF_APP_NAME', 'undo-test');
define('EF_SALT', 'test-only');
require dirname(__DIR__) . '/ChunkedUpload.class.php';
require dirname(__DIR__) . '/UploadUndo.class.php';

function expect($value, $message = 'Unexpected state') {
    if (!$value) throw new RuntimeException($message);
}
class core_Users {
    static $id = 7;
    static function getCurrent() { return self::$id; }
}
class log_Browsers {
    static $browser = 'browser';
    static function getBrid() { return self::$browser; }
}
class Mode {
    static $key = 'session';
    static function getPermanentKey() { return self::$key; }
}
class core_Permanent {
    static $values = array();
    static function get($key) { return self::$values[$key] ?? null; }
    static function set($key, $value, $ttl) { return self::$values[$key] = $value; }
    static function remove($key) { unset(self::$values[$key]); }
}
class core_Locks {
    static $locks = array();
    static function obtain($key) {
        expect(!isset(self::$locks[$key]));
        return self::$locks[$key] = true;
    }
    static function release($key) { unset(self::$locks[$key]); }
}
class cls {
    static function get($name) { return new $name(); }
    static function load($name) {}
}
class core_Plugin {}
class arr { static function make($value) { return explode(',', $value); } }
class type_Varchar { function toMysql($value, $db, $notNull, $defValue) { return $value; } }
class type_Keylist { static function fromArray($items) { return implode(',', $items); } }
define('FILEMAN_HANDLER_LEN', 6);
require dirname(__DIR__) . '/RichTextPlg.class.php';
require dirname(__DIR__) . '/FileType.class.php';
require dirname(__DIR__) . '/type/Files.class.php';
class core_Packs { static function isInstalled($name) { return true; } }
class fileman_Upload {
    static $allowed = true;
    static function haveRightFor($action) { return self::$allowed && $action === 'add'; }
}
class fileman_Buckets {
    static $allowed = true;
    static function canAddFileToBucket($id) { return self::$allowed && $id === 9; }
}
class fileman_Data {
    static $links = 1;
    static function fetchField($id, $field) {
        expect($field === 'links');
        return self::$links;
    }
    function decreaseLinks($id) {
        expect($id === 11 && self::$links === 1);
        --self::$links;
    }
}
class Reference {
    static $used;
    static function fetch() { return self::$used === static::class; }
}
class fileman_Versions extends Reference {
    static function getLockKey($fh) { return 'version|' . $fh; }
}
class doc_Files extends Reference {}
class doc_Linked extends Reference {}
class cms_GalleryImages extends Reference {}
class fileman_Download extends Reference {}
class fileman_Log extends Reference {
    static $log, $deleted = 0;
    static function fetch($where = null) {
        return strpos($where[0], '#action') !== false ? self::$log : parent::fetch();
    }
    static function delete($where, $limit) {
        expect($limit === 1 && $where[1] === self::$log->id && $where[2] === 12 && $where[3] === 7);
        ++self::$deleted;
    }
}
class fileman_Files extends Reference {
    static $temp, $rec, $deleted = 0, $allowDelete = true;
    static function getTempDir() { return self::$temp; }
    static function fetchByFh($fh, $field = null) { return $field ? self::$rec->$field : self::$rec; }
    static function fetch($where = null) {
        return strpos($where[0], '#fileHnd') !== false ? self::$rec : parent::fetch();
    }
    static function delete($where, $limit) {
        expect(count(core_Locks::$locks) === 2 && $limit === 1 && $where[1] === 12 && $where[2] === 'file01');
        if (!self::$allowDelete) return 0;
        self::$rec = null;
        return ++self::$deleted;
    }
    static function logWrite() {}
}
class_alias('fileman_Files', 'fileman');

$id = bin2hex(random_bytes(16));
$owner = fileman_ChunkedUpload::getOwner();
$root = fileman_Files::$temp = sys_get_temp_dir() . '/upload-undo-' . $id;
$dir = $root . '/raw-' . $owner . '/' . $id;
mkdir($dir, 0700, true);
$path = $dir . '/meta.json';
try {
    $rec = fileman_Files::$rec = (object) array('id'=>12, 'fileHnd'=>'file01', 'name'=>'report.txt',
        'bucketId'=>9, 'createdBy'=>7, 'createdOn'=>date('Y-m-d H:i:s'), 'dataId'=>11, 'state'=>'active');
    fileman_Log::$log = (object) array('id'=>13, 'lastOn'=>'2026-01-01 12:00:00');
    fileman_Data::$links = 2;
    expect(!fileman_UploadUndo::offer($rec), 'No offer for shared data');
    fileman_Data::$links = 1;
    foreach (array('fileman_Files', 'fileman_Versions') as $class) {
        Reference::$used = $class;
        expect(!fileman_UploadUndo::offer($rec), 'No offer with a stale count and a reference in ' . $class);
    }
    Reference::$used = null;
    fileman_UploadUndo::claim($rec->fileHnd, true);
    expect(!fileman_UploadUndo::offer($rec), 'Parallel reuse before the first receipt');
    core_Permanent::$values = array();
    $undo = fileman_UploadUndo::offer($rec);
    $token = $undo['token'];
    $scope = 'paste|file|9||' . $id;
    $meta = array('scope'=>$scope, 'owner'=>$owner, 'expires'=>time() + 1800, 'acknowledged'=>true,
        'context'=>array('bucketId'=>9), 'result'=>array('fh'=>'file01', 'undo'=>$undo),
        'files'=>array(array('sha256'=>'hash')), 'chunkSize'=>100);
    file_put_contents($path, json_encode($meta));
    $tryUndo = function () use ($id, $token) { return fileman_ChunkedUpload::undo($id, $token); };
    expect(!fileman_ChunkedUpload::undo('../' . $id, $token), 'Invalid id');
    expect(!fileman_ChunkedUpload::undo($id, str_repeat('0', 64)), 'Wrong token');
    core_Users::$id = 8;
    expect(!$tryUndo(), 'Other user');
    core_Users::$id = 7;
    log_Browsers::$browser = 'other';
    expect(!$tryUndo(), 'Other browser');
    log_Browsers::$browser = 'browser';
    Mode::$key = 'other';
    expect(!$tryUndo(), 'Other session');
    Mode::$key = 'session';
    fileman_Buckets::$allowed = false;
    expect(!$tryUndo(), 'Lost bucket access');
    fileman_Buckets::$allowed = true;
    fileman_Upload::$allowed = false;
    expect(!$tryUndo(), 'Lost upload rights');
    fileman_Upload::$allowed = true;
    foreach (array('name'=>'renamed', 'createdBy'=>5, 'dataId'=>90, 'bucketId'=>10, 'state'=>'rejected',
        'modifiedOn'=>'later', 'extractedOn'=>'later') as $field=>$value) {
        $old = $rec->$field ?? null;
        $rec->$field = $value;
        expect(!$tryUndo(), 'Changed ' . $field);
        $rec->$field = $old;
    }
    $expired = $meta;
    $expired['result']['undo']['until'] = time() - 1;
    file_put_contents($path, json_encode($expired));
    expect(!$tryUndo(), 'Expired');
    file_put_contents($path, json_encode($meta));
    foreach (array('fileman_Files','fileman_Versions','fileman_Log','fileman_Download',
        'doc_Files','doc_Linked','cms_GalleryImages') as $class) {
        Reference::$used = $class;
        expect(!$tryUndo(), 'In use by ' . $class);
    }
    Reference::$used = null;
    fileman_Data::$links = 2;
    expect(!$tryUndo(), 'Another link');
    fileman_Data::$links = 1;
    fileman_Files::$allowDelete = false;
    expect(!$tryUndo(), 'Lost conditional delete');
    fileman_Files::$allowDelete = true;
    fileman_UploadUndo::claim($rec->fileHnd, true);
    expect(!$tryUndo(), 'A second use revokes the first receipt');
    foreach (array('single','multiple','richtext') as $type) {
        core_Permanent::$values = array();
        $undo = fileman_UploadUndo::offer($rec);
        $meta['result']['undo'] = $undo;
        file_put_contents($path, json_encode($meta));
        if ($type === 'single') {
            expect((new fileman_FileType())->toMysql('file01', null, false, null) === 'file01');
        } elseif ($type === 'multiple') {
            expect((new fileman_type_Files())->fromVerbal_('file01') === '12');
        } else {
            $text = 'Body [file=file01]report.txt[/file]';
            fileman_RichTextPlg::on_AfterFromVerbal(null, $text);
        }
        expect(!fileman_ChunkedUpload::undo($id, $undo['token']), 'Claimed by ' . $type);
    }
    expect(!fileman_Files::$deleted && !fileman_Log::$deleted && fileman_Data::$links === 1, 'No side effects on refusal');
    expect(fileman_ChunkedUpload::status($scope, $id)['fh'] === 'file01', 'Original receipt intact');

    core_Permanent::$values = array();
    $undo = fileman_UploadUndo::offer($rec);
    $meta['result']['undo'] = $undo;
    $meta['scope'] = $scope = 'dialog|9';
    file_put_contents($path, json_encode($meta));
    expect(fileman_ChunkedUpload::undo($id, $undo['token']), 'Delete after attachment');
    expect(fileman_ChunkedUpload::undo($id, $undo['token']), 'Repeat after lost response');
    Mode::$key = 'new session';
    expect(!fileman_ChunkedUpload::undo($id, $undo['token']), 'Retry needs the original session');
    Mode::$key = 'session';
    expect(!fileman_ChunkedUpload::undo($id, str_repeat('0', 64)), 'Wrong token on retry');
    expect(fileman_Files::$deleted === 1 && fileman_Log::$deleted === 1 && fileman_Data::$links === 0, 'Exactly once');
    expect(!fileman_ChunkedUpload::pending($scope), 'No pending receipt');
    $state = fileman_ChunkedUpload::status($scope, $id);
    expect(!$state['ok'] && !empty($state['undone']) && !isset($state['fh']), 'No stale attachment');
    $_SERVER['CONTENT_TYPE'] = 'application/octet-stream';
    $_SERVER['HTTP_X_UPLOAD_ID'] = $id;
    $_SERVER['HTTP_X_CHUNK_INDEX'] = '0';
    expect(fileman_ChunkedUpload::receive($scope, null) === $state, 'Repeated last chunk');
    file_put_contents($path, json_encode($meta));
    expect(fileman_ChunkedUpload::status($scope, $id) === $state, 'No stale receipt on interrupted metadata write');
    expect(fileman_ChunkedUpload::receive($scope, null) === $state, 'No replay on interrupted metadata write');
    expect(fileman_ChunkedUpload::undo($id, $undo['token']) && fileman_Files::$deleted === 1, 'Repair interrupted metadata write');
    expect(!core_Locks::$locks && !core_Permanent::$values, 'No leaked locks or tokens');
    echo "Upload undo OK\n";
} finally {
    if (is_file($path)) unlink($path);
    rmdir($dir);
    rmdir(dirname($dir));
    rmdir($root);
}
