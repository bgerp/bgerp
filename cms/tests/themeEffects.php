<?php
/**
 * Isolated checks for optional theme settings and section assets.
 * Run: php cms/tests/themeEffects.php
 *
 * @category  bgerp
 * @package   cms
 * @author    nevena <nevena@experta.bg>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') exit(1);
error_reporting(E_ALL);
set_error_handler(function ($n, $m, $f, $l) { throw new ErrorException($m, 0, $n, $f, $l); });
class core_BaseClass { public function __construct($params = null) {} }
class Mode {
    public static $partnerPortalV2 = false;
    public static $partnerPortal = false;
    public static $screenMode = 'wide';
    public static function is($key, $value = true) { return (self::${$key} ?? null) === $value; }
}
class core_FieldSet {
    public $fields = array();
    public function FLD($name, $type, $params) { $this->fields[$name] = array($type, $params); }
    public function setFieldType($name, $type) { $this->fields[$name][0] = $type; }
    public function setField($name, $params) {}
}
class EffectTemplate {
    public $assets = array();
    public $scripts = array();
    public function push($file, $type) { $this->assets[$file] = $type; }
    public function appendOnce($value, $place) {}
}
class ET extends EffectTemplate {
    public $html;
    public function __construct($html) { $this->html = $html; }
    public function append($value, $place) {}
}
class cms_Domains {
    public static function getSiteIdentity() { return (object) array('name' => 'Site'); }
}
class thumb_Img {
    private $file;
    public function __construct($params) { $this->file = $params[0]; }
    public function getUrl($mode) { return $this->file; }
}
class ht {
    public static function createElement($tag, $attr) { return $attr['src']; }
}
function sbf($file, $quote) { return $file; }
class jquery_Jquery {
    public static function run($tpl, $script) { $tpl->scripts[] = $script; }
}
function getFullPath($path) { return is_file(dirname(__DIR__, 2) . '/' . $path); }
function tr($value) { return $value; }
function countR($value) { return is_countable($value) ? count($value) : 0; }
require dirname(__DIR__, 2) . '/core/Array.class.php';
class_alias('core_Array', 'arr');
require dirname(__DIR__, 2) . '/core/ProtoInner.class.php';
require dirname(__DIR__) . '/ProtoTheme.class.php';
require dirname(__DIR__) . '/DefaultTheme.class.php';
require dirname(__DIR__) . '/FancyTheme.class.php';
require dirname(__DIR__) . '/themes/cards/Theme.class.php';
require dirname(__DIR__) . '/themes/editorial/Theme.class.php';
require dirname(__DIR__) . '/themes/studio/Theme.class.php';
$checks = 0;
function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}
$sections = array('page', 'shop', 'blog', 'article', 'checkout', 'forum');
foreach (array('cms_DefaultTheme', 'cms_FancyTheme', 'cms_themes_cards_Theme', 'cms_themes_editorial_Theme', 'cms_themes_studio_Theme') as $class) {
    $theme = new $class();
    $form = new core_FieldSet();
    $theme->addEmbeddedFields($form);
    foreach (array('buttonEffect', 'productHoverEffect', 'imageRevealEffect', 'productRevealEffect') as $field) {
        check(strpos($form->fields[$field][1], 'value=none') !== false, "$class default off");
    }
    foreach ($sections as $section) {
        $tpl = new EffectTemplate();
        $theme->addAssets($tpl, $section);
        check(!isset($tpl->assets['cms/js/ThemeEffects.js']), "$class legacy $section has no effects");
    }
}
$innerForm = new ReflectionProperty('core_ProtoInner', 'innerForm');
$innerForm->setAccessible(true);
foreach (array('cms_themes_cards_Theme', 'cms_themes_editorial_Theme') as $class) {
    $theme = new $class();
    $domainForm = (object) array('headerColor' => null, 'innerColor' => '#245ea0');
    $theme->setInnerForm($domainForm);
    $settings = $innerForm->getValue($theme);
    check($settings == $domainForm, "{$class} reads the domain settings");
    $settings->headerColor = '#142d38';
    check($domainForm->headerColor === null, "{$class} public palette leaves the domain colors intact");

    foreach (array(false, true, false) as $v2) {
        Mode::$partnerPortalV2 = $v2;
        $tpl = new EffectTemplate();
        $theme->addAssets($tpl, 'page');
        foreach (array('CommerceCheckout.css', 'CommerceColab.css') as $file) {
            check(isset($tpl->assets["cms/themes/cards/css/{$file}"]) === !$v2, "{$class} partner form styles");
        }
        check(isset($tpl->assets['cms/themes/cards/css/CommerceMenu.css']), "{$class} keeps the shared header styles");
    }
}
// The same visitor can switch between the partner tabs and the public catalog.
$theme = new cms_themes_cards_Theme();
$menu = new ReflectionMethod($theme, 'getMenu');
$menu->setAccessible(true);
$banners = (object) array('wImg3' => 'first.png', 'wImg8' => 'last.png', 'nImg' => 'mobile.png');
foreach (array('wide', 'narrow') as $screen) {
    Mode::$screenMode = $screen;
    foreach (array(false, true) as $v2) {
        Mode::$partnerPortal = true;
        Mode::$partnerPortalV2 = $v2;
        check($menu->invoke($theme) === false, 'Partner tabs omit the public menu and language selector');
        $theme->setInnerForm($banners);
        check($theme->getHeaderImg() === 'mobile.png', 'The mobile banner wins in both portals');
        $theme->setInnerForm((object) array('wImg3' => 'first.png', 'wImg8' => 'last.png'));
        check($theme->getHeaderImg() === 'first.png', 'Use the first nonempty slot without rotation');
        $theme->setInnerForm(new stdClass());
        check($theme->getHeaderImg() === $theme->defaultBanner, 'No uploads uses the theme banner');
    }
    Mode::$partnerPortal = Mode::$partnerPortalV2 = false;
    check(strpos($menu->invoke($theme)->html, '[#CMS_MENU#]') !== false, 'The same partner keeps the menu on the public site');
    $theme->setInnerForm($banners);
    $banner = $theme->getHeaderImg();
    if ($screen === 'wide') {
        check($banner instanceof ET && preg_match('/first\.png.*last\.png/s', $banner->html)
            && strpos($banner->html, 'mobile.png') === false && count($banner->scripts) === 1, 'Public desktop keeps rotation');
    } else {
        check($banner === 'mobile.png', 'Public phone keeps the mobile banner');
    }
}
Mode::$screenMode = 'wide';
$theme = new cms_ProtoTheme();
$values = array('buttonEffect' => 'underline', 'productHoverEffect' => 'border', 'imageRevealEffect' => 'left', 'productRevealEffect' => 'right');
$theme->setInnerForm((object) $values);
foreach ($sections as $section) {
    $tpl = new EffectTemplate();
    $theme->addAssets($tpl, $section);
    $enabled = in_array($section, array('page', 'shop', 'blog', 'article'));
    check(isset($tpl->assets['cms/js/ThemeEffects.js']) === $enabled, "Section $section scoped assets");
    if ($enabled) {
        check(isset($tpl->assets['cms/css/ThemeEffects.css']), 'CSS accompanies JS');
        $prefix = 'if (typeof window.cmsThemeEffects === "function") { window.cmsThemeEffects(';
        check(strpos($tpl->scripts[0], $prefix) === 0, 'Optional effects require a loaded initializer');
        $options = json_decode(substr($tpl->scripts[0], strlen($prefix), -4), true);
        $expected = $section === 'page' ? array('buttonEffect') : ($section === 'shop' ? array('productHoverEffect', 'productRevealEffect') : array('imageRevealEffect'));
        check(array_keys($options) === $expected, "Only $section settings passed");
        foreach ($options as $field => $value) check($value === $values[$field], 'Stored selection preserved');
    }
}
foreach (array('none', '', 'invalid', '\"><script>', null, array('glow')) as $invalid) {
    $theme->setInnerForm((object) array_fill_keys(array_keys($values), $invalid));
    foreach ($sections as $section) {
        $tpl = new EffectTemplate();
        $theme->addAssets($tpl, $section);
        check(!$tpl->assets && !$tpl->scripts, 'Invalid or disabled settings load nothing');
    }
}
echo "$checks checks passed on PHP " . PHP_VERSION . "\n";
