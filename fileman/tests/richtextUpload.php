<?php


/**
 * Проверки на поставянето през fileman_Upload без база, мрежа и потребителски файлове.
 *
 * @category  bgerp
 * @package   fileman
 * @author    Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
});
define('EF_SALT', bin2hex(random_bytes(16)));
define('EF_APP_NAME', 'test');
define('EF_INDEX_PATH', __DIR__);
define('EF_SBF', 'sbf');
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function checkPaste($value, $name) {
    if (!$value) throw new RuntimeException($name);
    ++Fixture::$checks;
}
class Fixture
{
    static $checks = 0, $saves = 0, $received = 0, $result, $file, $path, $url;
    static $user = 1, $session = 'one', $role = true, $bucket = true, $add = true, $group = true, $active = true;
    static $time = 100, $name = 'sample.png', $risk = 0, $cms = true;
    static $canUpload = true, $canDelete = false, $sharedTo = '', $roles = '', $initSize = null;
    static $created = false, $download = true, $slick = false;
}
class core_Permanent {
    static $data, $contexts = array();
    static function get($key) { return $key === 'filemanRichtextPaste' ? self::$data : (self::$contexts[$key] ?? null); }
    static function set($key, $data, $ttl) {
        if ($key === 'filemanRichtextPaste') self::$data = $data;
        else self::$contexts[$key] = $data;
        return 1;
    }
}
class core_Locks {
    static $locks = array();
    static function obtain($key) {
        if (isset(self::$locks[$key])) return false;
        return self::$locks[$key] = true;
    }
    static function release($key) { unset(self::$locks[$key]); }
}
class type_Keylist {
    static function toArray($list) { return array_flip(array_filter(explode('|', $list))); }
}
class core_exception_Expect extends Exception {}
class log_System { static function add() {} }
function expect($value, $message = '') { if (!$value) throw new core_exception_Expect($message); }
function reportException($e) { throw $e; }
function haveRole($role) { return $role === 'user' ? Fixture::$role : Fixture::$bucket; }
function tr($text) { return $text; }
function sbf($path, $mode = null) { return $path; }
function getFullPath($file) { return dirname(__DIR__, 2) . '/' . $file; }
function toUrl($url) {
    Fixture::$url = $url;
    if ($url[0] === 'minipaint_Editor' && $url[1] === 'edit') return '/edit/' . $url['fh'];
    if (($url[1] ?? '') === 'edit') return '/' . $url[0] . '/edit/' . $url['fh'];
    if (($url[1] ?? '') === 'Play') return '/play/' . $url['fh'] . '?kind=' . $url['kind'];

    return ($url[1] ?? '') === 'delete' ? '/gallery/delete' : '/upload';
}
class Mode {
    static $modes = array();
    static function getPermanentKey() { return Fixture::$session; }
    static function is($key, $value = true) { return (self::$modes[$key] ?? null) === $value; }
    static function isReadOnly() {
        return self::is('printing') || self::is('pdf') || self::is('text', 'xhtml') || self::is('inlineDocument');
    }
}
class core_Users { static function getCurrent() { return Fixture::$user; } }
class core_Packs {
    static $shares = false;
    static function isInstalled($name) { return $name === 'cms' && Fixture::$cms || $name === 'slick' && Fixture::$slick || $name === 'ai' && self::$shares; }
}
class ai_utility_FileShare {
    static function getService($url) { return $url === 'https://share.example/one' ? 'Share' : null; }
    static function download($url, $limit, $save) {
        checkPaste($limit === 100, 'bucket limit passed to share downloader');
        return array('fileHandle'=>$save('test.pdf', 'pdf bytes', null));
    }
}
class core_BaseClass {}
class slick_Setup { static function get($name) { return '1.9'; } }
class ht {
    static function escapeAttr($value) { return htmlspecialchars($value, ENT_QUOTES); }
    static function createElement($tag, $attr, $text) { return json_encode($attr); }
}
class jquery_Jquery {
    static function run($tpl, $code) { $tpl->push($code); }
    static function runAfterAjax($tpl, $code) { $tpl->push($code); }
}
require getFullPath('slick/Driver.class.php');
class core_HackDetector { static function check($value, $level) {} }
class core_Type {
    public $error;
    static function getByName($type) { return new self(); }
    function fromVerbal($value) { return $value; }
}
class core_App { static function outputJson($value) { Fixture::$result = $value; } }
class dt {
    static function addSecs($s) { return Fixture::$time + $s; }
    static function now() { return Fixture::$time; }
}
class arr {
    static function make($keys) {
        $names = array_map('trim', explode(',', $keys));
        return array_combine($names, $names);
    }
}
class cls {
    static function get($name) { return new $name(); }
    static function load($name, $silent) { return class_exists($name); }
}
class type_Bigint { function toVerbal($value) { return $this->toVerbal_($value); } }
require getFullPath('fileman/FileSize.class.php');
class type_Varchar { static function escape($value) { return htmlspecialchars($value); } }
class ET {
    public $html = '';
    public $assets = array();
    function __construct($html = '') { $this->html = $html; }
    function push($path) { $this->assets[] = $path; }
    function appendOnce($text) { $this->html .= $text; }
    function append($text) { $this->html .= (string) $text; }
    function getContent() { return $this->html; }
    function __toString() { return $this->html; }
}
class core_Mvc {}
class core_Plugin {}
require getFullPath('plg/RowTools2.class.php');
class core_Manager extends core_Mvc
{
    function requireRightFor($action) { expect(static::haveRightFor($action)); }
    static function fetch($id) {
        if (static::class === 'cms_GalleryImages') {
            return ($id[1] ?? '') === 'demo' ? (object) array('groupId'=>12, 'src'=>'file01') : null;
        }
        $gallery = is_array($id) || $id == 7;
        return (object) array('id' => $gallery ? 7 : 9, 'name' => $gallery ? 'gallery_Pictures' : 'Comments',
            'rolesForAdding' => 'upload', 'maxSize' => 100, 'extensions' => $gallery ? 'png,jpg' : '');
    }
    static function fetchField($id, $field) { return self::fetch($id)->{$field}; }
    static function recToVerbal($rec) { return $rec; }
    static function haveRightFor($action, $rec = null) {
        if ($action === 'list') return static::class === 'cms_GalleryImages';
        if ($action === 'delete') return Fixture::$canDelete && static::class === 'cms_GalleryImages' && !empty($rec->id);
        return $action === 'add' && (static::class === 'fileman_Upload' ? Fixture::$canUpload : Fixture::$add);
    }
    function getDeleteUrl($rec) {
        $url = null;
        plg_RowTools2::on_BeforeGetDeleteUrl($this, $url, $rec);
        return $url;
    }
    static function save($rec) {
        checkPaste($rec->src === 'file01' && $rec->groupId === 12, 'gallery source');
        $rec->title = 'demo';
        $rec->id = ++Fixture::$saves;
        return $rec->id;
    }
}
class cms_GalleryGroups {
    static function fetch($id) { return (object) array('roles'=>Fixture::$roles, 'sharedTo'=>Fixture::$sharedTo, 'createdBy'=>1); }
    static function getDefaultGroupId() { return 12; }
    static function fetchField() { return Fixture::$active ? 'active' : 'closed'; }
    static function haveRightFor($action, $id) { return $action === 'usegroup' && $id === 12 && Fixture::$group; }
}
class fileman_DataHashes {
    static $lookups = 0, $indexed;
    static function remember($id) { self::$indexed = $id; }
    static function findReusable($item) {
        ++self::$lookups;
        return (object) array('file'=>(object) array('dataId'=>11), 'path'=>Fixture::$path);
    }
}
class fileman {
    static function absorbData($id, $bucket, $name, $force, &$created, $source) {
        checkPaste($id === 11 && $id === $source->dataId && !$force, 'only verified source');
        $created = Fixture::$created;
        Fixture::$file = (object) array('name'=>$name, 'bucketId'=>$bucket, 'dataId'=>$id, 'id'=>14, 'dangerRate'=>0);
        return 'file01';
    }
    static function getExt($name) { return fileman_Files::getExt($name); }
    static function getLinkToSingle() { return 'link'; }
    static function absorb($path, $bucket, $name, $type, $forceNew, &$created) {
        $created = Fixture::$created;
        Fixture::$file = (object) array('name' => 'stored.png', 'bucketId' => $bucket === 'gallery_Pictures' ? 7 : 9,
            'dataId' => 11, 'id' => 14, 'dangerRate' => Fixture::$risk);
        return 'file01';
    }
}
class fileman_UploadUndo {
    static function offer($rec) { return array('token'=>'undo-' . $rec->id, 'until'=>time() + 300); }
}
class fileman_Files {
    static function isBlank($file) { return ($file->state ?? '') === 'draft' && !empty($file->dataId); }
    static function getLink($fh, $title) { return 'link:' . $fh; }
    static function haveRightFor($action, $rec) { return $action === 'single' || $action === 'download' && Fixture::$download; }
    static function getUrlToSingle($fh) { return '/single/' . $fh; }
    static function getExt($name) { return strtolower(pathinfo($name, PATHINFO_EXTENSION)); }
    static function fetchByFh($fh) { return Fixture::$file; }
    static function fetch() { return false; }
    static function logWrite() {}
    static function logWarning() {}
    static function absorbStr($body, $bucket, $name) {
        Fixture::$file = (object) array('name'=>$name, 'bucket'=>$bucket, 'body'=>$body, 'id'=>14);
        return 'file01';
    }
    static function getMimeTypeFromFilePath($path) { return substr(file_get_contents($path), 1, 3) === 'PNG' ? 'image/png' : 'text/plain'; }
}
class minipaint_Editor {
    static function canEdit($file) { return !empty($file->editable) && fileman_Files::getExt($file->name) === 'png'; }
}
class eurooffice_Sessions {
    static function canOpen($file) { return fileman_Files::getExt($file->name) === 'xlsx'; }
    static function canEdit($file) { return !empty($file->editable); }
}
class textedit_Sessions extends eurooffice_Sessions {
    static function canOpen($file) { return fileman_Files::getExt($file->name) === 'txt'; }
}
class thumb_Img {
    static function isAllowedForThumb($fh) { return $fh === 'file01' || $fh === 'file01-1'; }
    function getUrl($mode) { return '/thumb/' . $mode; }
}
class fancybox_Fancybox {
    static function getImage($fh, $thumb, $full, $base, $attr, $link) {
        return 'image:' . $fh . ':' . $thumb[0] . ':' . (!empty($attr['isAbsolute']) ? 'absolute' : 'local') . ':' . $link['rel'];
    }
}
// Двоичният транспорт има отделни HTTP тестове в raw-upload.mjs.
class fileman_Setup {
    static function get($key) { return $key === 'CHUNK_SIZE' ? 524288 : null; }
}
class fileman_ChunkedUpload {
    const MAX_SECONDS = 43200;
    const DIALOG_SCOPE = 'dialog|';
    const PASTE_SCOPE = 'paste|';
    static function getOwner() { return 'owner' . Fixture::$user; }
    static function getContentType() { return Fixture::$initSize === null ? 'application/octet-stream' : 'application/json'; }
    static function readJson() { return is_array(Fixture::$initSize) ? Fixture::$initSize : array('init'=>1, 'size'=>Fixture::$initSize, 'sha256'=>'test'); }
    static function validateFiles($files) { return $files; }
    static function begin($files, $context, $scope, $beforeCreate = null) {
        if ($beforeCreate) $beforeCreate();
        return array('ok'=>true, 'uploadId'=>'new', 'nextChunkIndex'=>0);
    }
    static function matchParts($scope, $id, $parts, $finish) {
        checkPaste($id === 'test' && $parts === array(array(0, 'digest')), 'pass block requests to managed transport');
        return self::receive($scope, $finish);
    }
    static function completeExisting($scope, $id, $path, $finish) {
        checkPaste($id === 'new', 'reuse after init');
        $bucket = Request::get('rtBucketId') ?: Request::get('bucketId');
        $item = self::readJson();
        $files = array('name'=>array($item['name']), 'error'=>array(0), 'tmp_name'=>array($path));
        return $finish($files, array('bucketId'=>$bucket, 'callback'=>null)) + array('uploadId'=>$id, 'fileHash'=>$item['sha256']);
    }
    static function status($scope, $id, $action) { return array('ok'=>true, 'scope'=>$scope, 'action'=>$action); }
    static function discardOwned($id) { return array('ok'=>true, 'discarded'=>$id); }
    static function undo($id, $token) { return $id === 'test' && $token === 'undo-14'; }
    static function receive($scope, $finish) {
        ++Fixture::$received;
        $expected = Request::get('rtKind') === 'image' ? 'richtext|image|7|12' : (Request::get('rtKind') ? 'richtext|file|9|' : 'fileman|9');
        if (isset($_SERVER['HTTP_X_RICHTEXT_TARGET'])) {
            $expected = str_replace('richtext|', 'paste|', $expected) . '|' . $_SERVER['HTTP_X_RICHTEXT_TARGET'];
        }
        checkPaste($scope === (Request::get('uploadOwner') ? 'dialog|9' : $expected), 'scope');
        return $finish(array('name'=>array(Fixture::$name), 'error'=>array(0), 'tmp_name'=>array(Fixture::$path)),
            array('bucketId'=>Request::get('rtBucketId') ?: Request::get('bucketId'), 'callback'=>Request::get('callback')));
    }
}
require getFullPath('core/Request.class.php');
class_alias('core_Request', 'Request');
require getFullPath('core/Os.class.php');
require getFullPath('fileman/Buckets.class.php');
require getFullPath('fileman/Blanks.class.php');
require getFullPath('fileman/Get.class.php');
require getFullPath('fileman/Mimes.class.php');
require getFullPath('fileman/FileSafety.class.php');
require getFullPath('fileman/Download.class.php');
require getFullPath('fileman/RichtextMedia.class.php');
require getFullPath('fileman/RichTextPlg.class.php');
require getFullPath('fileman/ChunkHashes.class.php');
require getFullPath('fileman/Upload.class.php');
require getFullPath('cms/GalleryImages.class.php');

function uploadResult($params, $token = null) {
    Request::$vars = array('_GET' => array('bucketId'=>9, 'rtBucketId'=>9, 'rtKind'=>'file'), 'protected' => $params);
    if ($token === null) unset($_SERVER['HTTP_X_RICHTEXT_PASTE']);
    else $_SERVER['HTTP_X_RICHTEXT_PASTE'] = $token;
    Fixture::$result = null;
    (new fileman_Upload())->act_Upload();
    return Fixture::$result;
}

$_SERVER['REQUEST_METHOD'] = 'POST';
Fixture::$path = tempnam(sys_get_temp_dir(), 'rt-');
try {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    file_put_contents(Fixture::$path, $png);
    Fixture::$user = 0;
    checkPaste(fileman_Upload::getPasteOptions(9) === array(), 'anonymous options');
    Fixture::$user = 1;
    $parent = new ET();
    fileman_Upload::addPickerUploadAssets($parent);
    checkPaste(!array_diff(array('fileman/js/richtextFiles.js', 'fileman/js/richtextMedia.js', 'fileman/js/pickerUploads.js', 'fileman/js/uploadManager.js', 'fileman/js/sha256.js',
        'fileman/js/chunkedUpload.js', 'fileman/js/uploadCenter.js'), $parent->assets),
        'parent transport and indicator');
    checkPaste(!in_array('fileman/js/largeUpload.js', $parent->assets) &&
        !isset(fileman_Upload::getLargeUploadOptions()['tabUrl']), 'the picker does not load the legacy transfer page');
    checkPaste(strpos($parent->html, 'filemanPicker.configure(') !== false, 'parent picker initialized');
    fileman_Upload::getUploadUrl(9, 'placeFile_body', 4000, 'owner1');
    checkPaste(Fixture::$url === array('fileman_Upload','Upload','bucketId'=>9,'callback'=>'placeFile_body',
        'validUntil'=>4000,'ajax_mode'=>1,'uploadOwner'=>'owner1'), 'managed endpoint bound to owner and field');
    fileman_Upload::getUploadUrl(9, 'placeFile_body', 4000, null);
    checkPaste(!isset(Fixture::$url['uploadOwner']), 'public endpoint remains separate');
    Request::$vars = array('protected' => array('bucketId'=>9, 'callback'=>'placeFile_body', 'validUntil'=>4000));
    foreach (array(false, true) as $multiple) {
        $html = (new fileman_Upload())->getProgressTpl($multiple, 104857600)->getContent();
        checkPaste(strpos($html, 'id="ulfile"') !== false && strpos($html, '"maxSize":104857600') !== false,
            'upload field retains the bucket limit');
        checkPaste(substr_count($html, 'id="uploadBtn"') === 1 && strpos($html, 'uploadTabBtn') === false &&
            strpos($html, '"continues"') === false, 'one upload action with no tab choice or explanation');
        checkPaste(strpos($html, 'uploadCopy') === false && strpos($html, 'checkbox') === false &&
            stripos($html, 'temporary cop') === false, 'no storage controls or copy status in the dialog');
    }
    $image = cms_GalleryImages::getPasteOptions();
    $gallery = Fixture::$url;
    $file = fileman_Upload::getPasteOptions(9);
    $ordinary = Fixture::$url;
    checkPaste(empty($image['sharedGroup']), 'private gallery');
    Fixture::$sharedTo = '|1|2|';
    checkPaste(cms_GalleryImages::getPasteOptions()['sharedGroup'] === 12, 'shared users');
    Fixture::$sharedTo = '';
    Fixture::$roles = '|3|';
    checkPaste(cms_GalleryImages::getPasteOptions()['sharedGroup'] === 12, 'shared roles');
    checkPaste(!uploadResult($gallery, $image['token'])['ok'], 'missing shared group id');
    $_SERVER['HTTP_X_RICHTEXT_SHARED'] = '13';
    checkPaste(!uploadResult($gallery, $image['token'])['ok'], 'shared group id mismatch');
    $_SERVER['HTTP_X_RICHTEXT_SHARED'] = '12';
    Fixture::$canUpload = false;
    checkPaste(!fileman_Upload::getPasteOptions(9) && empty(cms_GalleryImages::getPasteOptions()['token']), 'upload tab denied');
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'] && !uploadResult($gallery, $image['token'])['ok'], 'upload tab revoked');
    Fixture::$canUpload = true;
    foreach (array('user'=>0, 'bucket'=>false, 'session'=>'other', 'role'=>false, 'time'=>3800) as $key=>$value) {
        $old = Fixture::${$key};
        Fixture::${$key} = $value;
        checkPaste(!uploadResult($ordinary, $file['token'])['ok'], 'ordinary ' . $key);
        Fixture::${$key} = $old;
    }
    checkPaste(!in_array($image['token'], $gallery, true), 'header separate from address');
    checkPaste(!uploadResult($gallery)['ok'], 'missing header');
    checkPaste(!uploadResult($gallery, $file['token'])['ok'], 'different purpose');
    checkPaste(!uploadResult($ordinary, $image['token'])['ok'], 'different bucket');
    checkPaste(!uploadResult($gallery + array('callback'=>'test'), $image['token'])['ok'], 'callback');
    foreach (array('user'=>0, 'session'=>'other', 'role'=>false, 'bucket'=>false, 'add'=>false, 'group'=>false,
        'userChange'=>2, 'active'=>false, 'time'=>3800, 'cms'=>false) as $case=>$value) {
        $key = $case === 'userChange' ? 'user' : $case;
        $old = Fixture::${$key};
        Fixture::${$key} = $value;
        checkPaste(!uploadResult($gallery, $image['token'])['ok'], $case);
        Fixture::${$key} = $old;
    }
    $_SERVER['REQUEST_METHOD'] = 'GET';
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'], 'POST only');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    checkPaste(Fixture::$received === 0, 'rejected before receiving data');
    $wrongGallery = fileman_Upload::getPasteOptions(9, 'image');
    checkPaste(!uploadResult(Fixture::$url, $wrongGallery['token'])['ok'], 'fixed gallery bucket');
    checkPaste(!uploadResult(array_replace($gallery, array('rtKind'=>'file')), $image['token'])['ok'], 'kind binding');
    checkPaste(!uploadResult(array_replace($gallery, array('validUntil'=>4000)), $image['token'])['ok'], 'deadline binding');
    $errors = array();
    checkPaste(!fileman_Buckets::isValid($errors, 7, 'sample.bmp', null, 50), 'gallery format');
    $errors = array();
    checkPaste(!fileman_Buckets::isValid($errors, 7, 'sample.png', null, 101), 'gallery size');
    Fixture::$name = 'sample.jpg';
    checkPaste(!uploadResult($gallery, $image['token'])['ok'], 'extension mismatch');
    Fixture::$name = 'sample.png';
    file_put_contents(Fixture::$path, 'plain text');
    checkPaste(!uploadResult($gallery, $image['token'])['ok'], 'not an image');
    file_put_contents(Fixture::$path, $png);
    clearstatcache(true, Fixture::$path);
    Fixture::$risk = 0.01;
    checkPaste(!uploadResult($gallery, $image['token'])['ok'], 'risk in gallery');
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'], 'risk in file');
    checkPaste(Fixture::$saves === 0, 'no gallery writes on refusal');
    Fixture::$risk = 0;
    checkPaste(uploadResult($gallery, $image['token']) === array('ok'=>true, 'title'=>'demo'), 'no delete link without list rights');
    Fixture::$canDelete = true;
    $result = uploadResult($gallery, $image['token']);
    $delete = Fixture::$url;
    checkPaste(($result['deleteUrl'] ?? null) === '/gallery/delete' && ($delete[0] ?? null) instanceof cms_GalleryImages
        && ($delete[1] ?? null) === 'delete' && ($delete['id'] ?? null) === 2 && !empty($delete['ajax_mode'])
        && !isset($delete['ret_url']), 'list delete URL for the new gallery record');
    Request::$vars = array('_GET' => array('Act'=>$delete[1], 'id'=>$delete['id'], 'Cf'=>$delete['Cf']));
    checkPaste(Request::isConfirmed(), 'standard delete confirmation');
    Fixture::$session = 'other';
    checkPaste(!Request::isConfirmed(), 'other session cannot confirm deletion');
    Fixture::$session = 'one';
    checkPaste(uploadResult($ordinary, $file['token']) === array('ok'=>true, 'fh'=>'file01', 'fileName'=>'stored.png'), 'final stored name');
    $dialog = uploadResult(array('bucketId'=>9, 'validUntil'=>4000, 'callback'=>'placeFile_test'));
    checkPaste($dialog['fileName'] === 'sample.png' && strpos($dialog['res'], 'placeFile_test') !== false, 'popup');
    $managed = array('bucketId'=>9, 'validUntil'=>4000, 'callback'=>'placeFile_test', 'uploadOwner'=>'owner1');
    $receipt = uploadResult($managed);
    checkPaste($receipt === array('ok'=>true, 'fh'=>'file01', 'fileName'=>'stored.png', 'url'=>'/single/file01'), 'structured dialog receipt without scripts');
    Fixture::$created = true;
    $undo = uploadResult($managed)['undo'];
    checkPaste($undo['token'] === 'undo-14' && $undo['seconds'] > 0 && $undo['seconds'] <= 300, 'new managed file gets an undo token');
    checkPaste(!isset(uploadResult($ordinary, $file['token'])['undo']), 'legacy upload has no undo');
    Fixture::$created = false;
    checkPaste(!uploadResult($ordinary + array('uploadOwner'=>'owner1'), $file['token'])['ok'], 'cannot mix paste and dialog');
    foreach (array('user'=>0, 'time'=>4100, 'canUpload'=>false, 'bucket'=>false) as $key=>$value) {
        $old = Fixture::${$key};
        Fixture::${$key} = $value;
        checkPaste(!uploadResult($managed)['ok'], 'managed upload checks ' . $key);
        Fixture::${$key} = $old;
    }
    checkPaste(!uploadResult(array_replace($managed, array('uploadOwner'=>'other')))['ok'], 'different upload owner');
    checkPaste(Fixture::$saves === 2, 'one gallery write per image');
    Fixture::$initSize = array('action'=>'status', 'uploadId'=>str_repeat('c', 32));
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'], 'legacy paste cannot inspect managed uploads');
    $_SERVER['HTTP_X_RICHTEXT_TARGET'] = 'bad';
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'], 'invalid target');
    $_SERVER['HTTP_X_RICHTEXT_TARGET'] = $target = str_repeat('a', 32);
    checkPaste(!uploadResult($managed)['ok'], 'dialog cannot restore a paste');
    checkPaste(!uploadResult($ordinary)['ok'], 'no status without paste token');
    checkPaste(uploadResult($ordinary, $file['token'])['scope'] === 'paste|file|9||' . $target, 'file target binding');
    Fixture::$sharedTo = '|1|2|';
    unset($_SERVER['HTTP_X_RICHTEXT_SHARED']);
    checkPaste(!uploadResult($gallery, $image['token'])['ok'], 'no status without shared gallery confirmation');
    $_SERVER['HTTP_X_RICHTEXT_SHARED'] = '12';
    checkPaste(uploadResult($gallery, $image['token'])['scope'] === 'paste|image|7|12|' . $target, 'gallery target binding');
    Fixture::$initSize = null;
    Fixture::$created = true;
    $result = uploadResult($gallery, $image['token']);
    checkPaste(isset($result['title']) && !isset($result['undo']), 'managed gallery keeps separate deletion');
    $result = uploadResult($ordinary, $file['token']);
    checkPaste($result['fh'] === 'file01' && $result['undo']['token'] === 'undo-14', 'managed file receipt');
    Fixture::$created = false;
    Fixture::$initSize = array('uploadId'=>'test');
    (new fileman_Upload())->act_UndoUpload();
    checkPaste(!Fixture::$result['ok'], 'missing undo header');
    $_SERVER['HTTP_X_FILEMAN_UNDO'] = 'undo-14';
    (new fileman_Upload())->act_UndoUpload();
    checkPaste(Fixture::$result['ok'], 'undo header and upload id');
    Fixture::$initSize = null;
    unset($_SERVER['HTTP_X_RICHTEXT_TARGET']);
    checkPaste(fileman_DataHashes::$indexed === 11, 'index stored data on normal upload');
    Fixture::$initSize = array('init'=>1, 'name'=>'renamed.png', 'size'=>strlen($png), 'sha256'=>hash('sha256', $png), 'clientId'=>str_repeat('e', 32));
    checkPaste(!isset(uploadResult(array('bucketId'=>9, 'validUntil'=>4000))['fh']) && !fileman_DataHashes::$lookups, 'public scope skips content lookup');
    $result = uploadResult($managed);
    checkPaste($result['fh'] === 'file01' && $result['fileName'] === 'renamed.png' && $result['url'] === '/single/file01'
        && !isset($result['undo']) && $result['fileHash'] === hash('sha256', $png), 'dialog reuse without undo for existing file');
    $_SERVER['HTTP_X_RICHTEXT_TARGET'] = $target;
    Fixture::$created = true;
    $result = uploadResult($ordinary, $file['token']);
    checkPaste($result['fh'] === 'file01' && !isset($result['undo']), 'new handle for the same data cannot delete shared content');
    unset($_SERVER['HTTP_X_RICHTEXT_SHARED']);
    checkPaste(!uploadResult($gallery, $image['token'])['ok'] && fileman_DataHashes::$lookups === 2, 'shared confirmation before lookup');
    $_SERVER['HTTP_X_RICHTEXT_SHARED'] = '12';
    $result = uploadResult($gallery, $image['token']);
    checkPaste($result['title'] === 'demo' && isset($result['deleteUrl']) && !isset($result['undo']), 'same bytes still create gallery entry');
    Fixture::$initSize['name'] = 'renamed.jpg';
    checkPaste(!uploadResult($gallery, $image['token'])['ok'], 'reuse still checks image bytes against extension');
    Fixture::$initSize = array('action'=>'parts', 'uploadId'=>'test', 'parts'=>array(array(0,'digest')));
    checkPaste(uploadResult($gallery, $image['token'])['title'] === 'demo', 'matched blocks create one gallery entry');
    unset($_SERVER['HTTP_X_RICHTEXT_SHARED']);
    checkPaste(!uploadResult($gallery, $image['token'])['ok'], 'no matching without gallery confirmation');
    $_SERVER['HTTP_X_RICHTEXT_SHARED'] = '12';
    checkPaste(uploadResult($ordinary, $file['token'])['fh'] === 'file01', 'matched blocks return a file to the editor');
    unset($_SERVER['HTTP_X_RICHTEXT_TARGET']);
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'], 'legacy paste cannot match blocks');
    checkPaste(uploadResult($managed)['url'] === '/single/file01', 'matched blocks in dialog');
    checkPaste(!uploadResult(array('bucketId'=>9,'validUntil'=>4000))['ok'], 'no public matching');
    Fixture::$created = false;
    core_Permanent::$data = array();
    Fixture::$initSize = null;
    unset($_SERVER['HTTP_X_RICHTEXT_TARGET']);
    checkPaste(!core_Locks::$locks, 'slots released');
    core_Locks::$locks = array_fill_keys(array('rtPaste|1|0','rtPaste|1|1','rtPaste|1|2'), true);
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'], 'simultaneous uploads');
    core_Locks::$locks = array();
    Fixture::$initSize = 1;
    $_SERVER['HTTP_X_RICHTEXT_TARGET'] = $target;
    for ($i = 0; $i < fileman_Upload::PASTE_MAX_FILES; ++$i) {
        checkPaste(uploadResult($ordinary, $file['token'])['ok'], 'allowed upload');
    }
    $limited = uploadResult($gallery, $image['token']);
    checkPaste(!$limited['ok'] && $limited['retryAfter'] > 0 && $limited['retryAfter'] <= 60, 'shared user limit across buckets');
    unset($_SERVER['HTTP_X_RICHTEXT_TARGET']);
    checkPaste(uploadResult(array('bucketId'=>9, 'validUntil'=>4000))['ok'], 'dialog independent');
    Fixture::$initSize = null;
    checkPaste(uploadResult($ordinary, $file['token'])['ok'], 'existing transfer unaffected');
    core_Permanent::$data = array(array(time() - 61, 1, fileman_Upload::PASTE_MAX_BYTES));
    Fixture::$initSize = fileman_Upload::PASTE_MAX_BYTES;
    checkPaste(uploadResult($ordinary, $file['token'])['ok'], 'exact size and expired entries');
    Fixture::$initSize = 1;
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'], 'cumulative size');
    Fixture::$initSize = fileman_Upload::PASTE_MAX_BYTES + 1;
    $tooLarge = uploadResult($ordinary, $file['token']);
    checkPaste(!$tooLarge['ok'] && !isset($tooLarge['retryAfter']), 'never wait for an impossible reservation');
    Fixture::$initSize = 1;
    core_Permanent::$data = array_fill(0, 10, array(time(), 2, fileman_Upload::PASTE_MAX_BYTES));
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'] && !core_Locks::$locks, 'installation limit');
    $tpl = new ET();
    fileman_Upload::addUploadCenter($tpl);
    checkPaste(preg_match('/filemanUploadCenter\((.+)\);/', $tpl->html, $match), 'upload center settings');
    $settings = json_decode($match[1], true);
    checkPaste($settings['partHashing'] === array('chunkSize'=>524288, 'maxParts'=>fileman_ChunkHashes::MAX_PARTS),
        'upload center advertises configured part size and index limit before init');
    $controller = new fileman_Upload();
    $resume = function ($id) use ($controller) {
        Fixture::$initSize = array('continuation'=>$id, 'bucketId'=>77, 'callback'=>'wrong');
        $controller->act_Resume();
        return Fixture::$result;
    };
    $_SERVER['HTTP_X_FILEMAN_RESUME'] = $settings['resumeToken'];
    Fixture::$initSize = array('action'=>'continuation');
    checkPaste(!uploadResult($ordinary, $file['token'])['ok'], 'no continuation without paste target');
    $continuation = uploadResult($managed);
    checkPaste($continuation['ok'] && !isset($continuation['url']), 'queue receives only an id');
    $id = $continuation['continuation'];
    $options = $resume($id);
    checkPaste($options['ok'] && $options['bucket'] === 9 && empty(Fixture::$url['callback']) &&
        Fixture::$url['validUntil'] === 4000 && Fixture::$url['uploadOwner'] === 'owner1', 'same bucket and deadline, no target');
    checkPaste(!$resume(str_repeat('b', 32))['ok'], 'unknown continuation');
    foreach (array('bucket'=>false, 'time'=>4100, 'session'=>'another', 'user'=>2) as $key=>$value) {
        $old = Fixture::${$key};
        Fixture::${$key} = $value;
        $changed = new ET();
        fileman_Upload::addUploadCenter($changed);
        preg_match('/filemanUploadCenter\((.+)\);/', $changed->html, $m);
        $_SERVER['HTTP_X_FILEMAN_RESUME'] = json_decode($m[1], true)['resumeToken'];
        checkPaste(!$resume($id)['ok'], 'new page cannot reuse a queue after change of ' . $key);
        Fixture::${$key} = $old;
    }
    $_SERVER['HTTP_X_FILEMAN_RESUME'] = $settings['token'];
    $denied = false;
    try { $resume($id); } catch (core_exception_Expect $e) { $denied = true; }
    checkPaste($denied, 'discard header cannot authorize continuation');
    $_SERVER['HTTP_X_FILEMAN_RESUME'] = $settings['resumeToken'];
    $_SERVER['HTTP_X_RICHTEXT_TARGET'] = $target;
    Fixture::$initSize = array('action'=>'continuation');
    $pasteId = uploadResult($ordinary, $file['token'])['continuation'];
    $imageId = uploadResult($gallery, $image['token'])['continuation'];
    $options = $resume($pasteId);
    checkPaste($options['ok'] && !$options['image'] && $options['token'] === $file['token'] &&
        $options['target'] === $target && Fixture::$url['validUntil'] === $ordinary['validUntil'], 'paste target, token and expiry');
    $options = $resume($imageId);
    checkPaste($options['ok'] && $options['image'] && $options['sharedGroup'] === 12 &&
        $options['target'] === $target && Fixture::$url['rtGroupId'] === 12, 'preserve explicit shared group');
    Fixture::$active = false;
    checkPaste(!$resume($imageId)['ok'], 'inactive gallery');
    Fixture::$active = true;
    Fixture::$sharedTo = Fixture::$roles = '';
    checkPaste(!$resume($imageId)['ok'], 'changed gallery visibility');
    Fixture::$initSize = array('action'=>'status', 'uploadId'=>'test');
    checkPaste(!uploadResult($gallery + array('rtGroupId'=>13), $image['token'])['ok'], 'changed gallery while resuming');
    unset($_SERVER['HTTP_X_RICHTEXT_TARGET'], $_SERVER['HTTP_X_FILEMAN_RESUME']);
    Fixture::$initSize = array('uploadId'=>str_repeat('a', 32));
    $_SERVER['HTTP_X_FILEMAN_DISCARD'] = $settings['token'];
    foreach (array(array('user', 0), array('user', 2), array('session', 'another'), array('canUpload', false)) as list($key, $value)) {
        $old = Fixture::${$key};
        Fixture::${$key} = $value;
        $denied = false;
        try {
            $controller->act_Discard();
        } catch (core_exception_Expect $e) {
            $denied = true;
        }
        checkPaste($denied, 'discard rejected ' . $key);
        Fixture::${$key} = $old;
    }
    $controller->act_Discard();
    checkPaste(Fixture::$result['discarded'] === Fixture::$initSize['uploadId'], 'owner can discard after navigation');
    Request::$vars = array('protected'=>array('bucketId'=>9, 'validUntil'=>4000, 'uploadOwner'=>'owner1'));
    Fixture::$file = (object) array('id'=>14, 'dataId'=>11, 'fileLen'=>58, 'name'=>'photo.png');
    Fixture::$initSize = array('file01-2', '#demo', '#absent', '<a>', array());
    $controller->act_RichtextFiles();
    $details = array('ext'=>'PNG', 'size'=>"58\u{00a0}Bytes");
    checkPaste(Fixture::$result === array(array('size'=>58,'url'=>'/single/file01-2','details'=>$details),
        array('size'=>58,'url'=>'/single/file01','details'=>$details,'preview'=>'/thumb/deferred','mediaPreview'=>'/thumb/deferred'), null,null,null),
        'version and allowed gallery preview');
    $render = function ($text, &$assets = null) {
        $mvc = new class {
            public $_htmlBoard = array();
            function getPlace() { return 'img' . count($this->_htmlBoard); }
            function getNotAccessMsg() { return 'no-access'; }
        };
        (new fileman_RichTextPlg())->on_BeforeCatchRichElements($mvc, $text);
        $assets = array();
        foreach ($mvc->_htmlBoard as $key => $block) {
            $assets = array_merge($assets, $block->assets);
            $text = str_replace("[#{$key}#]", (string) $block, $text);
        }
        return $text;
    };
    $recordings = "[file=file01-2]A &amp; B[/file]\n[file=file02]x&lt;y.txt[/file]\n[file=file01-2]Again[/file]";
    foreach (array('audio'=>'voice.M4A', 'video'=>'clip.webm') as $kind => $name) {
        Fixture::$file->name = $name;
        $block = "[media={$kind}]{$recordings}[/media]";
        $controller->act_RichtextFiles();
        checkPaste(Fixture::$result[0]['playback'] === array('kind'=>$kind, 'src'=>"/play/file01-2?kind={$kind}"),
            'playback metadata from stored name and exact version');
        $html = $render($block, $assets);
        checkPaste(substr_count($html, "data-src='/play/file01-2?kind={$kind}'") === 2 &&
            substr_count($html, "data-src='/play/file02?kind={$kind}'") === 1 && strpos($html, 'A &amp; B') !== false &&
            strpos($html, 'x&lt;y.txt') !== false && strpos($html, 'Again') > strpos($html, 'x&lt;y.txt'),
            'playlist keeps repeated versions, escaping and order');
        checkPaste(!array_diff(array('fileman/css/mediaPlaylist.css', 'fileman/js/mediaPlaylist.js',
            'initFilemanMediaPlaylists();', 'initFilemanMediaPlaylists'), $assets), 'playlist assets, including AJAX');
        $wrong = $render(str_replace("media={$kind}", 'media=' . ($kind === 'video' ? 'audio' : 'video'), $block), $assets);
        checkPaste(!$assets && strpos($wrong, 'data-src') === false && substr_count($wrong, 'href=') === 3,
            'wrong kind leaves ordinary links');
        foreach (array(array('text'=>'plain'), array('renderForLlm'=>true), array('text'=>'xhtml'),
            array('printing'=>true), array('pdf'=>true)) as $mode) {
            Mode::$modes = $mode;
            checkPaste($render($block, $assets) === $recordings && !$assets, 'file references survive static output');
        }
        Mode::$modes = array();
        Fixture::$download = false;
        $denied = $render($block, $assets);
        checkPaste(!$assets && substr_count($denied, 'no-access') === 3 && strpos($denied, 'file01') === false &&
            strpos($denied, 'Again') === false, 'no playback metadata or names without file access');
        Fixture::$download = true;
    }
    Fixture::$file->name = 'photo.png';
    $raw = "[file=file01]text.txt[/file]\n[img=#demo]";
    $list = "[media=files]{$recordings}\n[img=#demo][/media]";
    $html = $render($list, $assets);
    checkPaste($assets === array('fileman/css/mediaFiles.css') && substr_count($html, "href='/single/file01-2'") === 2 &&
        substr_count($html, '<small>PNG</small>') === 4 && substr_count($html, $details['size']) === 4 &&
        strpos($html, 'A &amp; B') !== false && strpos($html, 'x&lt;y.txt') !== false &&
        strpos($html, 'Again') < strpos($html, '>demo<'), 'list uses safe labels, real type, size, order, version and gallery');
    checkPaste(strpos($html, 'data-src') === false && strpos($html, 'image:') === false, 'no downloads in file list');
    foreach (array(array('text'=>'plain'), array('renderForLlm'=>true)) as $mode) {
        Mode::$modes = $mode;
        checkPaste($render($list, $assets) === $recordings . "\ndemo" && !$assets, 'file list text keeps references');
    }
    Mode::$modes = array();
    $block = "[media=auto]{$raw}[/media]";
    checkPaste($render($raw) === $raw && $render('[media=unknown]' . $raw . '[/media]') === '[media=unknown]' . $raw . '[/media]',
        'ordinary tags and unknown formatting are unchanged');
    $html = $render('before' . $block . 'after');
    checkPaste(substr_count($html, 'image:file01:620:local:media-img0') === 2 && strpos($html, 'before<div') === 0 &&
        substr($html, -5) === 'after', 'grouped attachment and gallery photo have one zoom group');
    checkPaste(strpos($render('[media=grid][file=file01-2]fake.jpg[/file][/media]'), 'link:file01-2') !== false,
        'a misleading label cannot turn a non-image into a thumbnail');
    checkPaste(strpos($render('[media=grid][img=#demo][/media]'), 'image:file01:150:local') !== false, 'compact thumbnail');
    checkPaste($render('[media=auto]text ' . $raw . '[/media]') === 'text ' . $raw, 'keep intervening text');
    $gallery = str_replace('auto', 'gallery', $block);
    $slider = str_replace('auto', 'slider', $block);
    $html = $render($gallery, $assets);
    checkPaste(!$assets && substr_count($html, 'image:file01') === 2, 'without Slick all photos remain visible');
    Fixture::$slick = true;
    $parent = new ET();
    fileman_Upload::addPickerUploadAssets($parent);
    checkPaste(in_array('fileman/js/mediaSlider.js', $parent->assets) && !in_array('slick/1.9/js/slick.js', $parent->assets) &&
        strpos($parent->html, '"player"') !== false, 'editor loads Slick only for interactive previews');
    $html = $render($slider, $assets);
    checkPaste(substr_count($html, 'image:file01:620:local:media-img0') === 2 && strpos($html, 'fm-media-player') !== false &&
        strpos($html, 'data-thumb') === false, 'slider retains duplicates and zoom group');
    checkPaste(!array_diff(array('slick/1.9/js/slick.js', 'slick/1.9/css/slick.css', 'fileman/js/mediaSlider.js',
        'fileman/css/mediaSlider.css', 'initFilemanMediaSliders();', 'initFilemanMediaSliders'), $assets) &&
        !in_array('slick/1.9/css/slick-theme.css', $assets), 'configured Slick, common controls and AJAX initialization');
    $html = $render($gallery);
    checkPaste(substr_count($html, "data-thumb='/thumb/deferred'") === 2 && strpos($html, 'fm-media-gallery') !== false,
        'gallery has a permitted thumbnail per occurrence');
    $original = Fixture::$file;
    Fixture::$file = clone $original;
    Fixture::$file->fileHnd = 'file01';
    Fixture::$file->state = 'draft';
    Fixture::$file->editable = true;
    $refs = Fixture::$initSize;
    Fixture::$initSize = array('file01', 'file01-1');
    foreach (array('xlsx'=>'/eurooffice_Sessions', 'txt'=>'/textedit_Sessions', 'png'=>'') as $ext => $editor) {
        Fixture::$file->name = 'blank.' . $ext;
        $controller->act_RichtextFiles();
        checkPaste(Fixture::$result[0]['editUrl'] === $editor . '/edit/file01' &&
            Fixture::$result[0]['url'] === '/single/file01' && !isset(Fixture::$result[1]['editUrl']),
            "separate preview and edit links only for the current {$ext} blank");
        Fixture::$file->editable = false;
        $controller->act_RichtextFiles();
        checkPaste(!isset(Fixture::$result[0]['editUrl']), "no {$ext} edit link with view-only access");
        Fixture::$file->editable = true;
    }
    Fixture::$file->name = $original->name;
    $html = $render('[media=auto][file=file01-1]photo.png[/file][/media]', $assets);
    checkPaste(strpos($html, 'image:file01-1:') !== false && strpos($html, '/edit/') === false && !$assets,
        'explicit image versions only offer zoom');
    foreach (array('auto', 'grid', 'stack', 'slider', 'gallery') as $layout) {
        $html = $render(str_replace('auto', $layout, $block), $assets);
        checkPaste(substr_count($html, "href='/edit/file01'") === 2 && substr_count($html, 'image:file01') === 2 &&
            in_array('fileman/css/mediaFiles.css', $assets), "editable blanks keep zoom in {$layout}");
    }
    foreach (array(array('printing'=>true), array('pdf'=>true), array('text'=>'xhtml'), array('readOnly'=>true),
        array('inlineDocument'=>true)) as $mode) {
        Mode::$modes = $mode;
        checkPaste(strpos($render($block, $assets), '/edit/') === false && !$assets, 'no editing in read-only output');
    }
    Mode::$modes = array();
    Fixture::$file->editable = false;
    checkPaste(strpos($render($block, $assets), '/edit/') === false && !$assets, 'no editing without permission');
    Fixture::$file->editable = true;
    Fixture::$file->state = 'active';
    $controller->act_RichtextFiles();
    checkPaste(!isset(Fixture::$result[0]['editUrl']), 'no edit action in picker after first save');
    Fixture::$initSize = $refs;
    checkPaste(strpos($render($block, $assets), '/edit/') === false && !$assets, 'no editing overlay after first save');
    Fixture::$file = $original;
    $html = $render('[media=slider][img=#demo][/media]', $assets);
    checkPaste(!$assets && substr_count($html, 'image:file01') === 1, 'last remaining picture renders without controls');
    $html = $render('[media=slider][img=#demo][file=file01-2]fake.jpg[/file][/media]', $assets);
    checkPaste(!$assets && strpos($html, 'link:file01-2') !== false, 'non-images keep their links outside the slider');
    Mode::$modes = array('text'=>'plain');
    checkPaste($render($gallery) === $render($block), 'plain gallery preserves original markers');
    checkPaste($render($block) === "[file=file01]text.txt[/file]\ndemo", 'plain text keeps the link and image title');
    foreach (array(array('text'=>'xhtml'), array('pdf'=>true), array('printing'=>true)) as $mode) {
        Mode::$modes = $mode;
        $html = $render($gallery, $assets);
        checkPaste(!$assets && substr_count($html, ':absolute:') === 2 && strpos($html, 'data-thumb') === false,
            'gallery prints all photos without scripts');
        $html = $render($list, $assets);
        checkPaste(!$assets && substr_count($html, 'link:') === 4 && substr_count($html, 'link:file01-2') === 2,
            'file list prints ordinary links including versioned files');
        $html = $render(str_replace('auto', 'stack', $block));
        checkPaste(substr_count($html, ':absolute:') === 2 && strpos($html, 'display:grid') === false, 'static image layout');
    }
    Mode::$modes = array();
    Fixture::$group = false;
    $html = $render($list, $assets);
    checkPaste(substr_count($html, 'no-access') === 1 && strpos($html, 'demo') === false && substr_count($html, 'href=') === 3,
        'file list enforces gallery rights per row');
    $html = $render($gallery, $assets);
    checkPaste(!$assets && strpos($html, 'data-thumb') === false && substr_count($html, 'no-access') === 1 && substr_count($html, 'image:') === 1,
        'missing gallery rights keep permitted files visible without interactive controls');
    checkPaste(substr_count($render($block), 'no-access') === 1, 'gallery access checked again when rendering');
    $controller->act_RichtextFiles();
    checkPaste(Fixture::$result[0] && !Fixture::$result[1], 'no metadata for inaccessible gallery');
    Fixture::$group = true;
    Fixture::$download = false;
    $html = $render($list, $assets);
    checkPaste(substr_count($html, 'no-access') === 4 && !preg_match('/href=|small|Again|demo/', $html),
        'no file list links, sizes, extensions or captions after losing access');
    checkPaste(substr_count($render($block), 'no-access') === 2, 'no media on denied download');
    $controller->act_RichtextFiles();
    checkPaste(!array_filter(Fixture::$result), 'no preview without file rights');
    Fixture::$download = true;
    Fixture::$file->dangerRate = 0.1;
    checkPaste(substr_count($render($list), 'no-access') === 4, 'list rejects unsafe files');
    checkPaste(substr_count($render($block), 'no-access') === 2, 'no media for unsafe files');
    $html = $render($gallery, $assets);
    checkPaste(!$assets && strpos($html, 'data-thumb') === false && substr_count($html, 'no-access') === 2,
        'unsafe files do not provide thumbnails');
    $controller->act_RichtextFiles();
    checkPaste(!array_filter(Fixture::$result), 'no preview for unsafe files');
    foreach (array('user'=>2, 'time'=>4100, 'canUpload'=>false, 'initSize'=>array_fill(0, 33, 'file01')) as $key=>$value) {
        $old = Fixture::${$key};
        Fixture::${$key} = $value;
        $denied = false;
        try {
            $controller->act_RichtextFiles();
        } catch (core_exception_Expect $e) {
            $denied = true;
        }
        checkPaste($denied, 'metadata rejected ' . $key);
        Fixture::${$key} = $old;
    }
    $rec = (object) array('bucketId'=>9, 'url'=>Fixture::$path, 'name'=>'photo.png');
    checkPaste(fileman_Get::getFile($rec) === 'file01' && Fixture::$file->body === file_get_contents(Fixture::$path),
        'direct download still works without the sharing package');
    core_Packs::$shares = true;
    $rec = (object) array('bucketId'=>9, 'url'=>'https://share.example/one', 'callback'=>'placeFile_body');
    $restricted = clone $rec;
    $restricted->bucketId = 7;
    $err = array();
    checkPaste(fileman_Get::getFile($rec, $add, $err) === 'file01' && !$err && $rec->url === ''
        && Fixture::$file->bucket === 'Comments' && Fixture::$file->body === 'pdf bytes'
        && strpos((string) $add, 'placeFile_body') !== false && strpos((string) $add, 'test.pdf') !== false,
        'shared file stored in the destination bucket and attached through the field callback');
    $saved = Fixture::$file;
    checkPaste(!fileman_Get::getFile($restricted, $add, $err) && $err && Fixture::$file === $saved
        && strpos((string) $add, 'fileman-url-result') === false, 'extension rejected before saving or attaching');
    echo PHP_VERSION . ' PASS ' . Fixture::$checks . " richtext upload checks\n";
} finally {
    unlink(Fixture::$path);
}
