<?php

// Run from the repository root with php proofview/tests/package.php [legacy].
// Exercise the public package without a DB, optional repositories or external processes.
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function expect($ok) { check($ok, 'Expectation failed'); }
function expect404($ok) { check($ok, 'Unexpected denial'); }
function countR($items) { return count($items); }
function defIfNot($key, $value) { if (!defined($key)) define($key, $value); }
function haveRole($role) { return $role === 'user'; }
function toUrl($parts) { return 'https://test.invalid/' . implode('/', $parts); }
define('EF_SALT', 'test');

$root = dirname(__DIR__, 2);
$core = is_file($root . '/core/BaseClass.class.php') ? $root : dirname($root) . '/bgerp';
require $core . '/core/BaseClass.class.php';
class dt
{
    public static function now() { return self::addSecs(0); }
    public static function addSecs($s) { return self::timestamp2Mysql(time() + $s); }
    public static function timestamp2Mysql($t) { return date('Y-m-d H:i:s', $t); }
}
class str { public static function utf2ascii($value) { return $value; } }
// Stop at the session grant, before the HTTP redirect terminates the CLI process.
class GrantIssued extends Exception {}
class core_Session
{
    public static $grants = array();
    public static function set($name, $value)
    {
        self::$grants[$name] = $value;
        throw new GrantIssued($name);
    }
    public static function get($name) { return self::$grants[$name] ?? null; }
}
class core_Manager extends core_BaseClass
{
    public static $saved;
    public static function save($rec)
    {
        $rec->id = 41;
        $rec->createdOn = dt::now();
        self::$saved = $rec;
        return $rec->id;
    }
    public static function fetch($where)
    {
        if (static::class === 'bgerp_F' || static::class === 'proofview_Links') {
            if (is_int($where)) return $where === self::$saved->id ? self::$saved : null;
            check($where[1] === (self::$saved->digest ?? self::$saved->key), 'The incoming token was not matched by digest');
            return self::$saved;
        }
        check(static::class === 'proofview_Jobs', 'Unexpected query');
        return (object) array('id' => 3, 'ext' => 'pdf', 'status' => 'queued', 'lastUse' => dt::now());
    }
}
class core_ProtoSetup
{
    public static $minMegapixels;
    public static function get($name)
    {
        if ($name === 'MIN_IMAGE_MEGAPIXELS') return self::$minMegapixels ?? PROOFVIEW_MIN_IMAGE_MEGAPIXELS;
        return 'test-python';
    }
}
class core_Packs { public static function isInstalled($name) { return $name === 'proofview'; } }
class core_Users
{
    public static $contractor = false;
    public static function isContractor() { return self::$contractor; }
}
class core_Cache
{
    public static $ready = 0;
    public static $pdfMode = 'proof';
    public static $pixels = false;
    public static function get($type, $key)
    {
        if ($type === 'proofviewPdfKind3') return self::$pdfMode;
        if ($type === 'proofviewPixels') return self::$pixels;
        check($type === 'proofviewRuntime', 'Unexpected cache');
        return self::$ready;
    }
}
class cls
{
    public static function getClassName($name) { return $name; }
    public static function load($name) { return class_exists($name); }
    public static function isSubclass($name, $base) { return is_subclass_of($name, $base); }
    public static function &get($name)
    {
        static $instances = array();
        if (!isset($instances[$name])) $instances[$name] = new $name();
        return $instances[$name];
    }
}
class fileman_webdrv_ImageT extends core_Manager {}
class fileman_Files
{
    public static function getExt($name) { return pathinfo($name, PATHINFO_EXTENSION); }
    public static function isDanger($file) { return false; }
    public static function haveRightFor($action, $file) { return $file->allowed; }
    public static function fetch($id) { return (object) array('id' => $id, 'dataId' => $id + 10, 'fileHnd' => 'test' . $id); }
    public static function logWrite($message, $id) {}
}
class cat_Products extends core_Manager
{
    public static function haveRightFor($action, $product) { return $product->allowed; }
    public static function logWrite($message, $id) {}
}
class core_Plugin {}
class TestCatalog extends core_Plugin
{
    public static function on_GetPpfInkPalette($mvc, &$palette, $inks) { $palette[$inks[0]] = '112233'; }
    public static function on_GetPublicModelProvider($mvc, &$provider) { $provider = __CLASS__; }
    public static function getTemplate($product) { return 'template'; }
    public static function prepare($key) { check($key === 'template', 'Incorrect template'); return fileman_Files::fetch(9); }
}
$legacy = ($argv[1] ?? '') === 'legacy';
if (!$legacy) {
    require $core . '/bgerp/F.class.php';
    $legacy = !method_exists('bgerp_F', 'recordView');
}
foreach (array('proofview/Setup', 'proofview/Jobs', 'proofview/Links', 'proofview/Viewer', 'fileman/webdrv/Ppf', 'v/Index') as $path) {
    require $root . '/' . $path . '.class.php';
}

$file = fileman_Files::fetch(7);
$file->name = 'proof.pdf';
$file->allowed = true;
check(!proofview_Jobs::useForPreviewTab($file) && !proofview_Links::canShare($file), 'Missing worker must preserve Fileman');
check((bool) (new proofview_Setup())->checkConfig(), 'Missing worker must be reported');
check(fileman_webdrv_Ppf::getInkPalette(array('Spot')) === array(), 'Catalog should be optional');
$product = (object) array('id' => 12, 'name' => 'Box', 'allowed' => true);
check(isset(proofview_Links::issueProduct($product, 60)['error']), 'A model requires a provider');

core_Cache::$ready = 1;
$image = clone $file;
foreach (array('jpg', 'png') as $ext) {
    $image->name = 'image.' . $ext;
    foreach (array(
        array(null, 1000000, false), array(null, 1000001, true),
        array(0.5, 500000, false), array(0.5, 500001, true),
        array(0, 1, true), array(0, false, true), array(2, 1500000, false),
    ) as $case) {
        list(core_ProtoSetup::$minMegapixels, core_Cache::$pixels, $expected) = $case;
        check(proofview_Jobs::useForPreviewTab($image) === $expected, 'Incorrect image preview threshold');
        check(proofview_Links::canShare($image) === $expected, 'Incorrect image link threshold');
    }
    check(proofview_Jobs::supports($image, false), 'A higher threshold must preserve issued links');
}
core_ProtoSetup::$minMegapixels = 0;
foreach (array('svg', 'svgz', 'emf', 'cdr') as $ext) {
    $image->name = 'image.' . $ext;
    check(proofview_Jobs::useForPreviewTab($image), 'Zero must include small graphics');
}
$image->name = 'other.txt';
check(!proofview_Jobs::useForPreviewTab($image) && !proofview_Links::canShare($image), 'Zero must preserve the format list');
core_Cache::$ready = 0;
$image->name = 'image.png';
check(!proofview_Jobs::useForPreviewTab($image) && !proofview_Links::canShare($image), 'Zero still requires the worker');
core_Cache::$ready = 1;
core_ProtoSetup::$minMegapixels = null;
foreach (array('ppt', 'pptx') as $ext) {
    check(proofview_Jobs::previewMode($ext, $file->dataId) === 'slides', 'Missing presentation mode');
}
foreach (array('text', 'fileman', 'proof') as $mode) {
    core_Cache::$pdfMode = $mode;
    check(proofview_Jobs::useForPreviewTab($file) === ($mode !== 'fileman'), 'Incorrect PDF preview route');
    check(proofview_Jobs::previewMode('pdf', $file->dataId) === $mode, 'Incorrect PDF mode');
}
$file->allowed = false;
check(isset(proofview_Links::issue($file, 60)['error']), 'File permission ignored');
$file->allowed = true;
check(isset(proofview_Links::issue($file, 0)['error']), 'Invalid lifetime accepted');
$link = proofview_Viewer::issueFileView($file, 60, $file->name);
check(isset($link['url']) && $link['name'] === $file->name, 'File publication failed');
$rec = core_Manager::$saved;
if ($legacy) {
    check(preg_match('~/v/([a-f0-9]{32})/proof\.pdf$~', $link['url'], $m) && hash('sha256', $m[1]) === $rec->digest, 'Invalid legacy URL');
    $token = $m[1];
} else {
    check(strpos($link['url'], '/F/41-') !== false && $rec->viewer === 'proofview_Viewer', 'Invalid registry URL');
}
check(($rec->viewData ?? $rec)->jobId === 3, 'Wrong raster job');

if (!$legacy) {
    // An imported /v/ link has its original digest in the registry.
    $token = bin2hex(random_bytes(16));
    $rec->key = hash('sha256', $token);
}
try {
    (new v_Index())->action_($token);
    check(false, 'No grant issued');
} catch (GrantIssued $grant) {
    check($grant->getMessage() === ($legacy ? 'proofviewGrant41' : 'fileViewGrant41'), 'Wrong session grant');
}
if ($legacy) {
    check(core_Session::get('proofviewGrant41') === $rec->digest, 'Incorrect legacy grant');
} else {
    check(bgerp_F::getGrantedView(41, 'proofview_Viewer') === $rec, 'Registry grant missing');
    $rec->revokedOn = dt::now();
    check(!bgerp_F::getGrantedView(41, 'proofview_Viewer'), 'Revoked registry grant still active');
}

cls::get('fileman_webdrv_Ppf')->loadSingle('TestCatalog');
cls::get('cat_Products')->loadSingle('TestCatalog');
check(fileman_webdrv_Ppf::getInkPalette(array('Spot')) === array('Spot' => '112233'), 'Missing palette');
$product->allowed = false;
check(isset(proofview_Links::issueProduct($product, 60)['error']), 'Product permission ignored');
$product->allowed = true;
$model = proofview_Links::issueProduct($product, 60, null, $fh);
$context = core_Manager::$saved->viewData ?? core_Manager::$saved;
check(isset($model['url']) && $fh === 'test9' && $context->productId === 12 &&
    $context->fileId === 9 && $context->modelDataId === 19, 'Model snapshot changed');

// Партньорът вижда слоевете като клиентски линк, служителят - всички.
$publicOnly = new ReflectionMethod('proofview_Viewer', 'publicOnly');
if (PHP_VERSION_ID < 80100) $publicOnly->setAccessible(true);
check(!$publicOnly->invoke(null, array('fh' => 'test7')), 'Employee lost the internal layers');
check($publicOnly->invoke(null, array('share' => 'f41')), 'Shared link shows internal layers');
core_Users::$contractor = true;
check($publicOnly->invoke(null, array('fh' => 'test7')), 'Partner sees internal layers');
core_Users::$contractor = false;

// Липсваща плочка от публикувана пирамида се различава от плочка извън страницата.
$cache = sys_get_temp_dir() . '/proofview-test-' . bin2hex(random_bytes(4));
mkdir($cache . '/0/0/10', 0700, true);
touch($cache . '/0/0/10/0_0.webp');
touch($cache . '/empty.webp');
$tiles = (object) array('manifest' => array('tileSize' => 256, 'sparse' => true), 'page' => array('maxLevel' => 10, 'width' => 600, 'height' => 300),
    'view' => json_decode('{"id":0,"empty":{"10":[1]}}', true), 'directory' => $cache . '/0/0', 'root' => $cache, 'format' => 'webp');
$tilePath = new ReflectionMethod('proofview_Viewer', 'tilePath');
if (PHP_VERSION_ID < 80100) $tilePath->setAccessible(true);
try {
    check($tilePath->invoke(null, $tiles, 10, 0, 0) === $cache . '/0/0/10/0_0.webp', 'Stored tile not served');
    check($tilePath->invoke(null, $tiles, 10, 3, 0) === null && $tilePath->invoke(null, $tiles, 11, 0, 0) === null, 'Tile outside the page');
    check($tilePath->invoke(null, $tiles, 10, 1, 0) === $cache . '/empty.webp', 'Transparent tile not shared');
    check($tilePath->invoke(null, $tiles, 10, 2, 1) === false, 'Lost tile not detected');
    unset($tiles->view['empty']);
    check($tilePath->invoke(null, $tiles, 10, 2, 1) === $cache . '/empty.webp', 'Older sparse pyramid changed');
    unlink($cache . '/empty.webp');
    check($tilePath->invoke(null, $tiles, 10, 1, 0) === false, 'Lost transparent tile not detected');
    $tiles->manifest['sparse'] = false;
    check($tilePath->invoke(null, $tiles, 10, 2, 1) === null, 'Complete pyramid changed');
} finally {
    foreach (array('/0/0/10/0_0.webp', '/empty.webp') as $name) {
        if (is_file($cache . $name)) unlink($cache . $name);
    }
    rmdir($cache . '/0/0/10');
    rmdir($cache . '/0/0');
    rmdir($cache . '/0');
    rmdir($cache);
}
echo ($legacy ? 'Legacy' : 'Registry') . " publication checks passed.\n";
