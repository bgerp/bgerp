<?php

/**
 * CLI проверки на прегледа на свързани документи, без база данни
 *
 * @category  bgerp
 * @package   doc
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException($message, 0, $level, $file, $line);
});

/** Проверява резултата на сценарий. */
function check($condition, $message) { global $checks; if (!$condition) throw new RuntimeException($message); $checks++; }
/** Прекратява отказаните заявки в изолирания тест. */
function expect($condition, ...$args) { if (!$condition) throw new DomainException('Denied'); }
/** Брой елементи за реалния диспечер на hooks. */
function countR($value) { return is_countable($value) ? count($value) : 0; }
/** Тестовият език не променя надписите. */
function tr($text) { return $text; }
/** Прилага синтетичните роли на текущия потребител. */
function haveRole($roles, $userId = null) { return core_Users::haveRole($roles, $userId); }

require dirname(__DIR__, 2) . '/core/BaseClass.class.php';
class core_Mvc extends core_BaseClass
{
    public static $records = array();
    /** Чете синтетичните записи. */
    public static function fetch($id) { return self::$records[$id] ?? false; }
    public static function fetchField($id, $field) { return self::$records[$id]->{$field} ?? null; }
    /** Разрешава id или вече зареден запис за реалните проверки на права. */
    public static function fetchRec($rec) { return is_object($rec) ? $rec : static::fetch($rec); }
}
require dirname(__DIR__, 2) . '/core/Manager.class.php';
require dirname(__DIR__, 2) . '/core/Master.class.php';
require dirname(__DIR__, 2) . '/core/Plugin.class.php';
require dirname(__DIR__) . '/DocumentPlg.class.php';
require dirname(__DIR__) . '/Linked.class.php';
class core_Users
{
    /** Синтетичният потребител е вътрешен потребител без специални роли. */
    public static function getCurrent() { return 11; }
    /** Проверява единствено обичайните вътрешни роли. */
    public static function haveRole($roles, $userId = null) { return in_array($roles, array('user', 'powerUser')); }
    /** Запазва отказите на реалния requireRightFor(). */
    public static function requireRole($roles, ...$args) { expect(self::haveRole($roles)); }
}
class Users extends core_Users {}
class Redirect { public function __construct($url) { expect($url[1] === 'single'); } }
class core_Cache
{
    public static $entries = array();
    public static function get($type, $key) { return self::$entries[$type][$key] ?? false; }
    public static function set($type, $key, $value, $minutes) { self::$entries[$type][$key] = $value; }
}
class core_Packs
{
    /** Не зарежда незасегнати пакети. */
    public static function isInstalled($pack) { return false; }
}
class doc_Threads
{
    public static $allowed = array(101 => true);
    public static $checks = 0;
    /** Разделя нормалния достъп до нишката от pSingle. */
    public static function haveRightFor($action, $id, $userId = null) { self::$checks++; return self::$allowed[$id] ?? false; }
}
class Mode
{
    public static $values = array();
    /** Чете запомненото разрешение. */
    public static function get($key) { return self::$values[$key] ?? null; }
    /** Запомня стойност за следваща заявка в същата тестова сесия. */
    public static function setPermanent($key, $value) { self::$values[$key] = $value; }
    /** Не активира допълнителни режими. */
    public static function is($key, $value = true) { return self::get($key) === $value; }
}
class Request
{
    public static $values = array(), $stack = array();
    public static function setProtected($key) { expect($key === 'pUrl'); }
    /** Връща подготвените параметри. */
    public static function get($key, $type = null) { return self::$values[$key] ?? null; }
    /** Запазва обкръжението за рендирането. */
    public static function push($values, $name) { self::$stack[$name] = self::$values; self::$values = $values + self::$values; }
    /** Възстановява обкръжението след рендирането. */
    public static function pop($name) { self::$values = self::$stack[$name]; unset(self::$stack[$name]); }
}
class core_Request extends Request {}
class str
{
    /** Изолира подписа; проверката на източника и потребителя остава реална. */
    public static function checkHash($hash, $length) { return $hash === 'invalid' ? false : $hash; }
}
class core_ET
{
    private $html;
    /** Запазва шаблона. */
    public function __construct($html) { $this->html = $html; }
    /** Поставя визуализираното съдържание. */
    public function replace($html, $place) { $this->html = str_replace('[#' . $place . '#]', $html, $this->html); }
    /** Връща крайния HTML. */
    public function getContent() { return $this->html; }
}
class ET extends core_ET {}
class cls
{
    public static $instances = array();
    public static function load($id, $silent) { return $id == 15; }
    /** Използва тестовите модели без bootstrap. */
    public static function get($name) { return self::$instances[$name]; }
}
class LinkedPreviewDocument extends core_Master
{
    public $canSingle = 'powerUser', $canPsingle = 'user', $canViewpsingle = 'user';
    public static $denied = array();
    public static function getClassId() { return 15; }
    /** Използва реалния документен плъгин и реалния кеш за права. */
    public function __construct() { $this->_plugins = array(new doc_DocumentPlg()); }
    /** Името е общо за текущата сесия, както в core_Master. */
    public function getAllowedContainerName() { return 'allowedContainers'; }
    /** Конкретният документ може да има допълнителна забрана. */
    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if (isset(self::$denied[$rec->id ?? null])) $roles = 'no_one';
    }
}
class LinkedPreviewReference
{
    public $instance, $that;
    public static $renders = array(), $throwOnRender = false;
    /** Свързва контейнера със синтетичния документ. */
    public function __construct($id) { $this->instance = cls::get('LinkedPreviewDocument'); $this->that = $id; }
    /** Чете реалния за теста запис. */
    public function fetch() { return $this->instance->fetch($this->that); }
    /** Проверява през реалния Manager и DocumentPlg. */
    public function haveRightFor($action) { return $this->instance->haveRightFor($action, $this->that); }
    /** Рендира маркер само след успешното разрешение. */
    public function getInlineDocumentBody()
    {
        check(Request::get('ajax_mode') === false, 'Document rendering leaves AJAX mode');
        if (self::$throwOnRender) throw new RuntimeException('Synthetic render failure');
        self::$renders[] = $this->that;

        return 'BODY:' . $this->that;
    }
}
class doc_Containers
{
    /** Не допуска файлов идентификатор да се използва като контейнер. */
    public static function getDocument($id) { expect(isset(core_Mvc::$records[$id]->containerId)); return new LinkedPreviewReference($id); }
}
class fileman_Files
{
    /** Чете само синтетичния файл. */
    public static function fetch($id) { return $id == 201 ? (object) array('id' => 201) : false; }
    /** Файловият източник използва собствената си проверка. */
    public function requireRightFor($action, $id) { expect($id == 201); }
}

/** Подготвя независима заявка със синтетична връзка. */
function previewFixture($source = 'doc_101_11')
{
    $cache = new ReflectionProperty('core_Manager', 'cacheRights');
    $cache->setAccessible(true);
    $cache->setValue(null, array());
    Mode::$values = array('allowedContainers' => array(999 => 999));
    Request::$values = array('hash' => $source, 'rId' => 1, 'ajax_mode' => true);
    Request::$stack = array();
    doc_Threads::$allowed = array(101 => true);
    LinkedPreviewDocument::$denied = LinkedPreviewReference::$renders = array();
    LinkedPreviewReference::$throwOnRender = false;
    core_Mvc::$records[1] = (object) array('id' => 1, 'outType' => 'doc', 'outVal' => 101, 'inType' => 'doc', 'inVal' => 102, 'state' => 'active');
}

$checks = 0;
cls::$instances['LinkedPreviewDocument'] = new LinkedPreviewDocument();
cls::$instances['fileman_Files'] = new fileman_Files();
foreach (array(101, 102) as $id) {
    core_Mvc::$records[$id] = (object) array('id' => $id, 'containerId' => $id, 'threadId' => $id, 'createdBy' => 12, 'state' => 'active');
}
$mvc = new doc_Linked();
previewFixture();
check(!LinkedPreviewDocument::haveRightFor('single', 102), 'The target initially has no single access');
$result = $mvc->act_RenderView();
check(strpos($result[0]->arg['html'], 'BODY:102') !== false, 'An active link previews the target without opening pSingle separately');
check(isset(Mode::$values['allowedContainers'][102], Mode::$values['allowedContainers'][999]), 'The pSingle grant preserves earlier session grants');
check(Request::get('ajax_mode') === true && !Request::$stack, 'AJAX context is restored');

previewFixture('doc_102_11');
doc_Threads::$allowed = array(102 => true);
$result = $mvc->act_RenderView();
check(strpos($result[0]->arg['html'], 'BODY:101') !== false, 'The reverse direction also previews the linked document');

previewFixture();
doc_Threads::$allowed[102] = true;
$mvc->act_RenderView();
check(Mode::$values['allowedContainers'] === array(999 => 999), 'Ordinary access does not add a session grant');

previewFixture('file_201_11');
core_Mvc::$records[1]->outType = 'file';
core_Mvc::$records[1]->outVal = 201;
$result = $mvc->act_RenderView();
check(strpos($result[0]->arg['html'], 'BODY:102') !== false, 'An accessible linked file retains document preview access');

foreach (array('source', 'rejected', 'unrelated', 'user', 'hash') as $case) {
    previewFixture();
    if ($case == 'source') doc_Threads::$allowed = array();
    if ($case == 'rejected') core_Mvc::$records[1]->state = 'rejected';
    if ($case == 'unrelated') Request::$values['hash'] = 'doc_999_11';
    if ($case == 'user') Request::$values['hash'] = 'doc_101_12';
    if ($case == 'hash') Request::$values['hash'] = 'invalid';
    $denied = false;
    try { $mvc->act_RenderView(); } catch (DomainException $e) { $denied = true; }
    check($denied && !LinkedPreviewReference::$renders, "$case is refused before rendering");
    check(!isset(Mode::$values['allowedContainers'][102]), "$case does not grant document access");
}

previewFixture();
LinkedPreviewDocument::$denied[102] = true;
$mvc->act_RenderView();
check(!LinkedPreviewReference::$renders, 'A document-specific denial remains effective');

previewFixture();
LinkedPreviewReference::$throwOnRender = true;
$failed = false;
try { $mvc->act_RenderView(); } catch (RuntimeException $e) { $failed = $e->getMessage() == 'Synthetic render failure'; }
check($failed, 'Rendering errors propagate');
check(Request::get('ajax_mode') === true && !Request::$stack, 'Rendering errors restore AJAX context');

// Две сесии на същия потребител, с общ кеш на правата като при cat_Products.
previewFixture();
$product = cls::get('LinkedPreviewDocument');
$product->cacheRightsDuration = 3600;
$plugin = new doc_DocumentPlg();
Mode::$values['allowedContainers'][102] = 102;
check($product->haveRightFor('single', 102), 'First session can read the referenced product');
check($product->haveRightFor('psingle', 102), 'First session has a temporary grant');
core_Manager::on_Shutdown($product);
check(!core_Cache::$entries, 'The temporary permission is not persisted for the account');
previewFixture();
check(!$product->haveRightFor('single', 102), 'A fresh session does not inherit single access');
check(!$product->haveRightFor('psingle', 102), 'A fresh session does not inherit pSingle access');
$url = $product->getSingleUrlArray(102);
check($url[1] === 'pSingle' && $url['pUrl'] === '15_102_102_0', 'The offer uses the protected preview link');
$redirect = null;
foreach (array(null, '15_101_101_0') as $reference) {
    Request::$values = array('id' => 102, 'pUrl' => $reference);
    $denied = false;
    try { $plugin->on_BeforeAction($product, $redirect, 'psingle'); } catch (DomainException $e) { $denied = true; }
    check($denied && !isset(Mode::$values['allowedContainers'][102]), 'A missing or unrelated reference cannot grant access');
}
Request::$values = array('id' => 102, 'pUrl' => $url['pUrl']);
$plugin->on_BeforeAction($product, $redirect, 'psingle');
check($redirect instanceof Redirect && isset(Mode::$values['allowedContainers'][102]), 'The protected link grants the current session access');
check($product->haveRightFor('single', 102), 'The previous denial no longer applies after a grant');
check($product->hasPsingleGrant((object) array('id' => 102)), 'Partial records resolve the granted container');
check(!$product->hasPsingleGrant(101), 'Other products do not receive the grant');
check(!$product->haveRightFor('single', 102, 13), 'A different user cannot reuse the current grant');
check(!$product->haveRightFor('psingle', 102, 13), 'A different user cannot reuse the preview permission');
check($product->haveRightFor('single', 102, 12), 'The author retains ordinary access');
core_Manager::on_Shutdown($product);
$product->requireRightFor('single', 102);
check($product->haveRightFor('single', 102), 'The redirected request sees the session grant');
Mode::$values['saveObjectsToCid'] = 101;
check($product->getSingleUrlArray(102)[1] === 'pSingle', 'A cached offer keeps a link usable in the next session');
check($product->getSingleUrlArray(101)[1] === 'single', 'Ordinary access keeps a direct link');

// Първият преглед в заявката е временен, следващият разчита на запазените права.
previewFixture();
core_Cache::$entries = array();
check($product->haveRightFor('single', 101), 'Ordinary access is cached for the next request');
core_Manager::on_Shutdown($product);
Mode::$values['allowedContainers'][102] = 102;
check($product->haveRightFor('single', 102), 'A temporary preview can be the first check in the request');
$before = doc_Threads::$checks;
check($product->haveRightFor('single', 101) && doc_Threads::$checks === $before, 'A temporary preview does not bypass cached rights for other products');

echo "OK: {$checks} linked preview checks\n";
