<?php

/**
 * Native thumbnail paths with an optional file preview policy and synthetic sources.
 *
 * @category  bgerp
 * @package   thumb
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */

// php thumb/tests/previewPolicy.php. No database or network is used.
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
});
$checks = 0;
function checkPreview($ok, $message) { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
function expect($ok, ...$args) { if (!$ok) throw new RuntimeException('Expectation failed'); }
function expect404($ok) { expect($ok); }
function countR($value) { return is_array($value) ? count($value) : 0; }
function defIfNot($key, $value) { if (!defined($key)) define($key, $value); }
function sbf($path, $unused = '', $absolute = false) { return ($absolute ? 'https://example.test' : '') . '/sbf/' . $path; }
function toUrl($url, $type = 'relative') { return ($type === 'absolute' ? 'https://example.test' : '') . '/thumb_M/R/?t=' . $url['t']; }
class PreviewDenied extends RuntimeException {}
class PreviewFinished extends RuntimeException {}
class core_exception_Redirect extends RuntimeException { public $url; public function __construct($url) { $this->url = $url; parent::__construct('redirect'); } }
function redirect($url) { throw new core_exception_Redirect($url); }
function shutdown() { throw new PreviewFinished(); }
class Redirect { public $url; public function __construct($url) { $this->url = $url; } }
class arr { public static function make($value) { return array_map('trim', explode(',', $value)); } }
class Mode { public static $text; public static function is($name, $value = true) { return $name === 'text' && self::$text === $value; } }
class Request { public static $values = array(); public static function get($name) { return self::$values[$name] ?? null; } }
class thumb_Setup
{
    public static $config = array('QUALITY' => 80, 'OPTIMIZATORS' => '');
    public static function get($name) { return self::$config[$name] ?? 'no'; }
}
class log_Browsers { public static function getUserAgent() { return ''; } }
class core_Os
{
    public static $memoryLimit = 0;
    public static function getBytesFromMemoryLimit() { return self::$memoryLimit; }
    public static function forceDir($dir) { expect(is_dir($dir)); }
}
class core_Debug { public static function getExecutionTime() { return 0; } }
class core_Locks
{
    public static $busy = false, $held = array(), $attempts = 0;
    public static function obtain($key, $seconds, $retries, $timeout)
    {
        self::$attempts++;
        if (self::$busy || isset(self::$held[$key])) return false;
        return self::$held[$key] = true;
    }
    public static function release($key) { unset(self::$held[$key]); }
}
class log_System { public static $errors = 0; public static function add(...$args) { self::$errors++; } }
class core_Packs
{
    public static $directory;
    public static function getConfig($name) { return (object) array('THUMB_IMG_DIR' => 'thumb', 'THUMB_IMG_PATH' => self::$directory); }
}
class core_Crypt
{
    public static $arguments;
    public static function encodeVar($value, $key) { self::$arguments = $value; return 'synthetic-preview'; }
    public static function decodeVar($value, $key) { return self::$arguments; }
}
define('EF_SALT', 'synthetic-test-salt');
require dirname(__DIR__, 2) . '/core/BaseClass.class.php';
class core_Mvc extends core_BaseClass {}
class fileman_Files extends core_BaseClass
{
    public static $source, $reads = 0, $dataId = 1;
    public function __construct($policy = false) { if ($policy) $this->_plugins = array(new PreviewPolicy()); }
    public static function getExt($name) { return pathinfo($name, PATHINFO_EXTENSION); }
    public static function fetchByFh($fh, $field)
    {
        if ($field === 'dataId') return $fh === 'logo-1' ? 1 : self::$dataId;

        return $field === 'name' ? 'test.png' : self::$source;
    }
    public static function getContent($fh)
    {
        self::$reads++;
        if ($fh === 'failed') throw new RuntimeException('Failed preview');
        return file_get_contents(self::$source);
    }
}
class cls
{
    public static $files, $controller;
    public static function get($name)
    {
        if ($name === 'thumb_M') return self::$controller;
        expect($name === 'fileman_Files');
        return self::$files;
    }
}
class PreviewPolicy
{
    public static $allowed = true, $calls = array();
    public static function on_BeforeGetPreviewUrl($mvc, &$url, $source, $type, $absolute)
    {
        self::$calls[] = array($source, $type, $absolute);
        if ($source !== 'synthetic-private') return;
        if (!self::$allowed) throw new PreviewDenied('403');
        $url = ($absolute ? 'https://example.test' : '') . '/private-preview';

        return false;
    }
}
require dirname(__DIR__) . '/Img.class.php';
require dirname(__DIR__) . '/M.class.php';
class PreviewFixture extends thumb_Img
{
    public $pathCalls = 0;
    public function getThumbPath() { $this->pathCalls++; return parent::getThumbPath(); }
}
$directory = sys_get_temp_dir() . '/bgerp-preview-' . bin2hex(random_bytes(6));
mkdir($directory);
core_Packs::$directory = $directory;
$cache = $directory . '/existing.jpg';
file_put_contents($cache, 'synthetic cached preview');
$arguments = array('source' => 'synthetic-private', 'boxWidth' => 100, 'boxHeight' => 100,
    'sourceType' => 'fileman', 'format' => 'jpg', 'quality' => 80, 'thumbPath' => $cache);
cls::$files = new fileman_Files();
try {
    $plain = new thumb_Img($arguments);
    checkPreview($plain->getPreviewUrlOverride() === null, 'Without a policy there is no override');
    $oldUrl = $plain->getUrl();
    checkPreview(strpos($oldUrl, '/sbf/thumb/') === 0, 'Without a policy existing public cache behavior remains');
    $preview = function ($fh) {
        return (new thumb_Img($fh, 848, 600, 'fileman', null, 'png'))->getThumbPath();
    };
    $original = $preview('logo');
    $history = $preview('logo-1');
    fileman_Files::$dataId = 2;
    $changed = $preview('logo');
    checkPreview($original !== $changed && $changed === $preview('logo'), 'New contents at the same handle get their own stable preview');
    fileman_Files::$dataId = 3;
    checkPreview($changed !== $preview('logo') && $history === $preview('logo-1'), 'Editing in place refreshes only the current preview');
    fileman_Files::$dataId = 1;
    checkPreview($preview('logo') === $original && !fileman_Files::$reads, 'Restoring the original reuses its cache without reading the image');
    cls::$files = new fileman_Files(true);
    foreach (array(false, true) as $absolute) {
        foreach (array('auto', 'deferred', 'forced', 'forceDeferred') as $mode) {
            $image = new PreviewFixture($arguments + array('isAbsolute' => $absolute));
            checkPreview($image->getUrl($mode) === ($absolute ? 'https://example.test' : '') . '/private-preview'
                && $image->pathCalls === 0, 'A policy override precedes every thumbnail cache/generation mode');
        }
    }
    $ordinary = new thumb_Img(array_merge($arguments, array('source' => 'synthetic-ordinary')));
    checkPreview(strpos($ordinary->getUrl(), '/sbf/thumb/') === 0, 'An unrelated source retains its static cache URL');
    $deferred = $ordinary->getUrl('forceDeferred');
    checkPreview(strpos($deferred, '/thumb_M/R/?t=') === 0, 'An unrelated source retains deferred rendering');
    foreach (array(true, false) as $allowed) {
        PreviewPolicy::$allowed = $allowed;
        foreach (array('getUrl', 'forceDownload') as $method) {
            $image = new PreviewFixture($arguments);
            $result = null;
            try {
                $result = $image->{$method}();
                checkPreview($allowed && $method === 'getUrl' && $result === '/private-preview', 'Allowed preview resolves normally');
            } catch (core_exception_Redirect $e) {
                checkPreview($allowed && $method === 'forceDownload' && $e->url === '/private-preview', 'Forced download redirects before thumbnail generation');
            } catch (PreviewDenied $e) {
                checkPreview(!$allowed, 'A denied policy is propagated without reading a cached image');
            }
            checkPreview($image->pathCalls === 0, 'Policy decisions precede public cache access');
        }
        core_Crypt::$arguments = $arguments;
        Request::$values = array('t' => 'synthetic-preview.jpg');
        $controller = new thumb_M();
        ob_start();
        try {
            $result = $controller->act_R();
            checkPreview($allowed && $result instanceof Redirect && $result->url === '/private-preview',
                'A cached deferred request uses the policy URL before reading its existing file');
        } catch (PreviewDenied $e) {
            checkPreview(!$allowed, 'Anonymous deferred requests preserve the policy denial');
        } finally {
            $output = ob_get_clean();
        }
        checkPreview($output === '', 'A protected deferred request never streams public cached bytes');
        $property = new ReflectionProperty('thumb_M', 'thumb');
        $property->setAccessible(true);
        checkPreview($property->getValue($controller) === null, 'Policy-managed requests cannot regenerate public cache during shutdown');
    }
    PreviewPolicy::$allowed = false;
    core_Crypt::$arguments = array_merge($arguments, array('source' => 'synthetic-ordinary'));
    $controller = new thumb_M();
    ob_start();
    try { $controller->act_R(); } catch (PreviewFinished $e) { $completed = true; }
    finally { $output = ob_get_clean(); }
    checkPreview(!empty($completed) && $output === 'synthetic cached preview', 'Unrelated deferred requests still stream the native cached content');
    checkPreview(file_get_contents($cache) === 'synthetic cached preview', 'Policy decisions do not delete unrelated or existing cache files');
    checkPreview(PreviewPolicy::$calls[0] === array('synthetic-private', 'fileman', false), 'The hook receives source identity, source type and absolute URL preference');

    if (function_exists('imagecreatetruecolor')) {
        fileman_Files::$source = $directory . '/original.png';
        $gd = imagecreatetruecolor(1240, 620);
        imagepng($gd, fileman_Files::$source);
        imagedestroy($gd);
        cls::$controller = new thumb_M();
        $small = new thumb_Img('slide', 620, 620);
        $retina = new thumb_Img('slide', 1240, 1240);
        $large = new thumb_Img('slide', 1600, 1600);
        $largePath = $large->getThumbPath();
        checkPreview($largePath === $retina->getThumbPath() && substr($largePath, -9) === '-1240.png',
            'The 1600px link reuses the 1240px cache key for an original of that size');
        checkPreview($small->getThumbPath() === (new thumb_Img('slide', 900, 310))->getThumbPath(),
            'Equivalent scaled results share a cache path even for different aspect ratios');
        list($w, $h) = thumb_Img::scaleSize(1240, 620, 383, 383);
        checkPreview($w == 383 && $h == 192 && (new thumb_Img('slide', 383, 383))->getThumbPath()
            !== (new thumb_Img('slide', 384, 384))->getThumbPath(), 'Rounding must not merge adjacent sizes');
        foreach (array(new thumb_Img('slide', 619, 619), new thumb_Img('slide-2', 620, 620),
            new thumb_Img(array('slide', 620, 620, 'quality' => 75)),
            new thumb_Img(array('slide', 620, 620, 'possibleRotation' => 'right')),
            new thumb_Img(array('slide', 620, 620, 'mode' => 'small-fit'))) as $different) {
            checkPreview($small->getThumbPath() !== $different->getThumbPath(), 'Different output settings must remain distinct');
        }
        $small->getUrl();
        $retina->getUrl();
        $large->getUrl('deferred');
        $deferredState = core_Crypt::$arguments;
        checkPreview(!is_file($largePath) && !is_file($small->getThumbPath()) && !fileman_Files::$reads,
            'Rendering the page does not load or convert the original');
        thumb_M::on_Shutdown(cls::$controller);
        checkPreview(core_Locks::$attempts === 2 && fileman_Files::$reads === 2 && !core_Locks::$held,
            'One job per output path, including the unrequested enlargement');
        checkPreview(array_slice(getimagesize($small->getThumbPath()), 0, 2) === array(620, 310)
            && file_get_contents($largePath) === file_get_contents(fileman_Files::$source), 'Scaled and unscaled images are complete');
        checkPreview(strpos($large->getUrl(), '/sbf/thumb/') === 0 && $retina->getUrl() === $large->getUrl()
            && (new thumb_Img($deferredState))->getUrl('forced') === $large->getUrl(), 'Fresh renders and deferred requests use the same static image');
        $result = (new thumb_M())->act_R();
        checkPreview($result instanceof Redirect && $result->url === $large->getUrl() && fileman_Files::$reads === 2,
            'A link in already cached HTML redirects to the completed static file without converting it again');

        $skip = new thumb_Img('skip', 50, 50);
        $skip->getUrl('forceDeferred');
        Mode::$text = 'xhtml';
        $skip->getUrl('deferred');
        Mode::$text = null;
        cls::$files = new fileman_Files();
        $protected = new thumb_Img('synthetic-private', 100, 100);
        $protected->getUrl();
        cls::$files = new fileman_Files(true);
        PreviewPolicy::$allowed = true;
        thumb_M::on_Shutdown(cls::$controller);
        checkPreview(!is_file($skip->getThumbPath()) && !is_file($protected->getThumbPath()) && fileman_Files::$reads === 2,
            'Forced deferral, XHTML and previews protected after rendering cannot be warmed');

        $skip->getUrl();
        core_Os::$memoryLimit = 1;
        thumb_M::on_Shutdown(cls::$controller);
        core_Os::$memoryLimit = 0;
        checkPreview(!is_file($skip->getThumbPath()), 'The memory guard leaves generation to the image request');
        $skip->getUrl();
        core_Locks::$busy = true;
        thumb_M::on_Shutdown(cls::$controller);
        core_Locks::$busy = false;
        checkPreview(!is_file($skip->getThumbPath()), 'Background jobs do not wait on another converter');
        $result = (new thumb_M())->act_R();
        checkPreview($result instanceof Redirect && is_file($skip->getThumbPath()) && $result->url === $skip->getUrl(),
            'A skipped image is still generated on demand');
        (new thumb_Img('failed', 50, 50))->getUrl();
        $skip = new thumb_Img('later', 50, 50);
        $skip->getUrl();
        thumb_M::on_Shutdown(cls::$controller);
        checkPreview(is_file($skip->getThumbPath()) && !core_Locks::$held && log_System::$errors === 1 && !glob($directory . '/*.tmp'),
            'A failed job releases its lock and later jobs still run');

        if (function_exists('imagewebp')) {
            thumb_Setup::$config['WEBP'] = 'yes';
            $webp = new thumb_Img('slide', 620, 620);
            $webp->getUrl();
            thumb_M::on_Shutdown(cls::$controller);
            checkPreview(getimagesize($webp->getThumbPath())['mime'] === 'image/webp'
                && getimagesize($small->getThumbPath())['mime'] === 'image/png', 'WebP output keeps the native variant intact');
        }
    }
} finally {
    foreach (glob($directory . '/*') as $path) unlink($path);
    rmdir($directory);
}
echo "PASS: {$checks} thumbnail preview policy checks\n";
