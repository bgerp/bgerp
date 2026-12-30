<?php

/**
 * Изборът между PNG и SVG икона според темата и начина на показване: php core/tests/themeIcons.php
 *
 * @category  bgerp
 * @package   core
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 */
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) { throw new ErrorException($message, 0, $level, $file, $line); });

$root = dirname(__DIR__, 2);
$checks = 0;
$modes = array();
$user = 1;
$roles = $themes = array();

function check($expected, $actual, $message)
{
    if ($expected !== $actual) {
        echo "FAIL: {$message}: " . var_export($actual, true) . "\n";
        exit(1);
    }
    $GLOBALS['checks']++;
}
function getFullPath($path) { return is_file($GLOBALS['root'] . '/' . $path) ? $GLOBALS['root'] . '/' . $path : false; }
function sbf($path, $qt = '"', $absolute = false) { return $qt . '/sbf/' . $path . $qt; }
function haveRole($role) { return $GLOBALS['roles'][$GLOBALS['user']] ?? true; }
class Mode
{
    public static function get($name) { return $GLOBALS['modes'][$name] ?? null; }
    public static function is($name, $value = true) { return ($GLOBALS['modes'][$name] ?? null) == $value; }
}
class log_Browsers { public static function isRetina() { return !empty($GLOBALS['retina']); } }
class core_Users { public static function getCurrent() { return $GLOBALS['user']; } }
class core_page_Wrapper { public static function getInternalTheme() { return $GLOBALS['themes'][$GLOBALS['user']] ?? 'core_page_InternalV2'; } }
require $root . '/core/Html.class.php';

check('img/16/add.svg', core_Html::getThemeIcon('img/16/add.png'), 'modern theme');
check('img/16/add.svg', core_Html::getThemeIcon('img/32/add.png'), 'retina name uses the same icon');
check('img/16/disk.white.svg', core_Html::getThemeIcon('img/16/disk.png', '.white'), 'white variant');
check('fileman/icons/16/pdf.svg', core_Html::getThemeIcon('fileman/icons/16/pdf.png'), 'file type');
foreach (array('img/16/no-such-icon.png', 'cal/icons/holiday.png', 'img/16/../16/add.png', 'img/16/add.gif', '', null) as $icon) {
    check($icon, core_Html::getThemeIcon($icon), 'unchanged ' . var_export($icon, true));
}

foreach (array(array('text' => 'xhtml'), array('text' => 'plain'), array('printing' => true), array('pdf' => true),
    array('renderForLlm' => true), array('wrapper' => 'cms_page_External'), array('wrapper' => 'page_Dialog')) as $modes) {
    check('img/16/add.png', core_Html::getThemeIcon('img/16/add.png'), 'PNG in ' . json_encode($modes));
}
$modes = array();

$style = core_Html::getIconStyle('img/16/disk.png', 'color:red', true);
check("color:red; --icon-white:url('/sbf/img/16/disk.white.svg'); background-image:url('/sbf/img/16/disk.svg');", $style, 'submit button');
check("background-image:url('/sbf/img/16/disk.svg');", core_Html::getIconStyle('img/16/disk.png', null), 'link');
// Без бял вариант остава PNG и скриптът на темата го оцветява
check("background-image:url('/sbf/img/16/folder-icon.png');", core_Html::getIconStyle('img/16/folder-icon.png', '', true), 'submit without white variant');

foreach (array(2 => 'other theme', 3 => 'no internal role', 0 => 'visitor') as $user => $message) {
    $themes[2] = 'core_page_InternalModern';
    $roles[3] = false;
    check('img/16/add.png', core_Html::getThemeIcon('img/16/add.png'), $message);
    check("background-image:url('/sbf/img/16/add.png');", core_Html::getIconStyle('img/16/add.png', ''), $message . ' style');
}

// Всеки файл е валиден, а цветните имат двата набора цветове
foreach (array('img/16', 'img/24', 'fileman/icons/16') as $dir) {
    foreach (glob("{$root}/{$dir}/*.png") as $png) {
        $file = substr($png, 0, -4) . '.svg';
        if (!is_file($file)) continue;
        $svg = file_get_contents($file);
        check(true, simplexml_load_string($svg) !== false && strpos($svg, 'prefers-color-scheme:dark') !== false, $file);
    }
}

echo "PASS: {$checks} theme icon checks, PHP " . PHP_VERSION . "\n";
