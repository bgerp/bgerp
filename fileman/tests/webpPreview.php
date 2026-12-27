<?php

/**
 * Преглед на WebP без thumb_Img, конвертор и индекси. Изпълнява се и с php -n.
 */
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);

function expect($ok) { if (!$ok) throw new RuntimeException('Unexpected preview request'); }
function expect404($ok) { if (!$ok) throw new DomainException('Unavailable'); }
function sbf($path) { return '/' . $path; }
function toUrl($url)
{
    expect($url[0] === 'fileman_Download' && $url[1] === 'serve' && !empty($url['preview']));

    return '/serve/' . $url['fh'];
}
class Request { public static function get($name) { return $name === 'id' ? 'image-1' : null; } }
class Mode
{
    public static $printing = false;
    public static function set($name, $value) { expect($name === 'wrapper' && $value === 'page_Empty'); }
    public static function is($key, $value = null) { return $key === 'printing' && self::$printing; }
}
class core_Manager
{
    public function requireRightFor($action, $file = null) { expect($action === 'view'); }
}
class core_ET
{
    public $content;
    public function __construct($tpl, $html = null) { $this->content = $html ?? $tpl; }
    public function append($html, $place) { $this->content = str_replace('[#' . $place . '#]', (string) $html, $this->content); }
    public function __toString() { return $this->content; }
}
class ET extends core_ET {}
require dirname(__DIR__, 2) . '/core/Html.class.php';
class ht extends core_Html {}
class fileman_Setup { public static function get($key) { expect($key === 'WEBDRV_PREVIEW_MULTIPLIER'); return 2; } }
class cls { public static function get($name) { expect($name === 'fileman_Files'); return new fileman_Files(); } }
class fileman_Files
{
    public static $override;
    public static function fetchByFh($fh) { return (object) array('fileHnd' => $fh, 'name' => 'photo.webp'); }
    public static function getExt($name) { return pathinfo($name, PATHINFO_EXTENSION); }
    public function invoke($event, $args)
    {
        expect($event === 'BeforeGetPreviewUrl' && array_slice($args, 1) === array('image-1', 'fileman', false));
        if (self::$override !== null) {
            $args[0] = self::$override;

            return false;
        }
    }
}

foreach (array('Generic', 'Image', 'Webp') as $driver) {
    require dirname(__DIR__) . '/webdrv/' . $driver . '.class.php';
}
class WebpPreviewProbe extends fileman_webdrv_Webp
{
    public static function getMetaData($file) {}
    public static function extractMarkdown($file) {}
    public static function extractText($file) {}
    public static function convertToJpg($file, $callback = null) { throw new RuntimeException('Unexpected conversion'); }
}

$file = fileman_Files::fetchByFh('image-1');
$driver = new WebpPreviewProbe();
$driver::startProcessing($file);
$html = (string) $driver->act_Preview();
expect(strpos($html, 'src="/serve/image-1"') !== false && strpos($html, 'href="/serve/image-1"') !== false);
expect(strpos($html, 'srcset') === false && strpos($html, 'max-width: 100%') !== false);
expect($driver::getInfoContentByFh('image-1', 'jpg') === array('image-1'));
expect($driver::getInfoContentByFh('image-1', 'text') === false);
expect(fileman_webdrv_Image::getOriginalPreview($file, array()) === null);

Mode::$printing = true;
$print = (string) $driver::getOriginalPreview($file, array());
expect(strpos($print, 'src="/serve/image-1"') !== false && strpos($print, 'href=') === false);
Mode::$printing = false;
fileman_Files::$override = '/protected';
$html = (string) $driver->act_Preview();
expect(substr_count($html, '="/protected"') === 2 && strpos($html, '/serve/') === false);
fileman_Files::$override = false;
try {
    $driver->act_Preview();
    throw new RuntimeException('A refused preview must not expose the original');
} catch (DomainException $denied) {
    echo "PASS: direct WebP preview, zoom, print and access policy\n";
}
