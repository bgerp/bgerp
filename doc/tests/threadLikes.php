<?php

/**
 * CLI проверка на харесванията в нишка без БД и изпращане на известия.
 *
 * @category  bgerp
 * @package   doc
 * @license   GPL 3
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");

error_reporting(E_ALL);
set_error_handler(function ($level, $msg, $file, $line) {
    throw new ErrorException($msg, 0, $level, $file, $line);
});
function expect($value, $message = 'Invalid action') { if (!$value) throw new RuntimeException($message); }
function countR($value) { return count($value ?? array()); }
function tr($text) { return $text; }
function getFullPath($file) { return $file; }
function sbf($file) { return '/' . $file; }
function toUrl($url, $type = null)
{
    return '/' . $url[1] . '/' . $url[2] . (!empty($url['likesOnly']) ? '?likesOnly=1' : '');
}

$root = dirname(__DIR__, 2);
require $root . '/core/BaseClass.class.php';
require $root . '/core/Plugin.class.php';
require $root . '/core/ET.class.php';
require $root . '/core/Html.class.php';
require $root . '/doc/LikesPlg.class.php';
class ET extends core_ET {}
class ht extends core_Html {}
class arr { public static function make($a) { return $a; } }
class log_Browsers { public static function isRetina() { return false; } }
function haveRole($role) { return false; }
class core_Users { public static function getCurrent() { return 7; } }
class jquery_Jquery { public static function runAfterAjax() {} }
class Mode { public static function is($key) { return false; } public static function get($key) { return null; } }
class Request
{
    public static $data = array('id' => 5, 'ajax_mode' => 1);
    public static function get($key) { return self::$data[$key] ?? null; }
}
class doc_Likes
{
    public static $liked = false;
    public static function isLiked() { return self::$liked; }
    public static function getLikesCnt() { return (int) self::$liked; }
    public static function like() { self::$liked = true; return true; }
    public static function dislike() { self::$liked = false; return true; }
}
class bgerp_Notifications { public static function setHidden() {} }
class doc_DocumentCache { public static function cacheInvalidation() {} }
class doc_Threads { public static function getFirstContainerId() { return 42; } }
class doc_HiddenContainers
{
    public static $hidden = false;
    public static function isHidden() { return self::$hidden; }
    public static function showOrHideDocument($id, $hide)
    {
        expect($id != 42, 'Changed visibility of first document');
        self::$hidden = $hide;
    }
}
class doc_Containers
{
    public static function getDocumentForAjaxShow($id)
    {
        expect($id != 42, 'Replaced first document without its thread controls');

        return 'full row';
    }
}
class LikesTestDocument
{
    public $rec;
    public function fetch($id) { return $this->rec; }
    public function haveRightFor($action) { return $action === (doc_Likes::$liked ? 'dislike' : 'like'); }
    public function requireRightFor($action) { expect($this->haveRightFor($action)); }
    public function notifyUsersForLike() {}
    public function logWrite() {}
}

$plugin = new doc_LikesPlg();
$mvc = new LikesTestDocument();
$mvc->rec = (object) array('id' => 5, 'threadId' => 10, 'containerId' => 42, 'state' => 'active');
$row = new stdClass();
$plugin->on_AfterRecToVerbal($mvc, $row, $mvc->rec, array('-single' => true));
$initial = (string) $row->DocumentSettingsLeft;
if (strpos($initial, 'likesOnly=1') !== false) {
    Request::$data['likesOnly'] = 1;
}
$plugin->on_BeforeAction($mvc, $like, 'likeDocument');
$plugin->on_BeforeAction($mvc, $unlike, 'dislikeDocument');
foreach (array($like, $unlike) as $response) {
    $change = $response[0];
    $actions = array_column($response, 'func');
    expect($change->func == 'html' && $change->arg['replace'], 'Missing update');
    expect(strpos($initial, "id='{$change->arg['id']}'") !== false, 'Missing target in header');
    expect(count(array_keys($actions, 'html')) === 1, 'Replaced more than the likes');
    expect(!in_array('reload', $actions), 'Reloaded the thread');
    expect(strpos($change->arg['html'], 'likesOnly=1') !== false, 'Missing next AJAX action');
}
expect(strpos($like[0]->arg['html'], 'dislikeDocument') !== false, 'Missing unlike action');
expect(strpos($like[0]->arg['html'], 'showLikes_42') !== false, 'Missing likes tooltip');
expect(strpos($unlike[0]->arg['html'], '/likeDocument/') !== false, 'Missing like action');
expect(strpos($unlike[0]->arg['html'], 'showLikes_42') === false, 'Stale count after unlike');

// Заглавие, кеширано преди добавянето на отделния бутон.
unset(Request::$data['likesOnly']);
$plugin->on_BeforeAction($mvc, $legacy, 'likeDocument');
expect($legacy[0]->func == 'reload', 'Missing fallback for cached markup');

// При свит следващ документ се запазва показването на целия ред.
$mvc->rec->containerId = 43;
doc_Likes::$liked = true;
doc_HiddenContainers::$hidden = true;
$row = new stdClass();
$plugin->on_AfterRecToVerbal($mvc, $row, $mvc->rec, array('-single' => true));
expect(strpos((string) $row->DocumentSettingsLeft, 'likesOnly') === false, 'Hidden document needs full row');
$plugin->on_BeforeAction($mvc, $expanded, 'dislikeDocument');
expect(!doc_HiddenContainers::$hidden && $expanded == 'full row', 'Document should expand');

echo "Thread likes OK\n";
