<?php

/**
 * Проверки на имената и линейните чертежи без база данни и външен конвертор.
 *
 * @category  tests
 * @package   fileman
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') exit;
function expect($ok, $message = 'Check failed') { if (!$ok) throw new RuntimeException($message); }
function getFullPath($path) { return dirname(__DIR__, 2) . '/' . $path; }
function countR($items) { return count($items); }
class core_Mvc {}
class core_Master {}
class fileman_webdrv_ImageT {}
foreach (array('Files', 'Mimes', 'webdrv/Inkscape', 'webdrv/Hpgl', 'webdrv/Plt') as $class) {
    require dirname(__DIR__) . '/' . $class . '.class.php';
}

$mime = 'application/vnd.hp-hpgl';
foreach (array('PLT', 'plt', 'PlT', 'hpgl') as $ext) {
    $name = 'drawing.1.' . $ext;
    expect(fileman_Files::getType($name) === $mime, $name);
    expect(fileman_Mimes::isCorrectExt($mime, $ext), $ext);
    expect(fileman_Mimes::addCorrectFileExt($name, $mime) === $name, $name);
}
expect(fileman_Mimes::addCorrectFileExt('drawing', $mime) === 'drawing.hpgl');
expect(fileman_Mimes::addCorrectFileExt('drawing.plt', 'application/pdf') === 'drawing.plt.pdf');
expect(is_subclass_of('fileman_webdrv_Plt', 'fileman_webdrv_Hpgl'));

$draw = new ReflectionMethod('fileman_webdrv_Hpgl', 'lineDrawing');
$draw->setAccessible(true);
$source = tempnam(sys_get_temp_dir(), 'plot-');
try {
    $width = false;
    $plot = "IN;SP1;PU-10,0;PD10,0,10,5;\nPU;PA20,5;PD;PA30,0;PU;SP0;";
    file_put_contents($source, $plot);
    $svg = $draw->invokeArgs(null, array($source, &$width));
    expect($width && strpos($svg ?? '', 'd="M-10,0L10,0L10,5M20,5L30,0"') !== false, 'Pen-up must not draw');
    file_put_contents($source, 'in;pu0,0;pd0,1500;');
    expect($draw->invokeArgs(null, array($source, &$width)) !== null && !$width, 'Vertical drawing');
    foreach (array('IN;PU1,1;', $plot . 'CI100;', $plot . 'PD1,2,3;', $plot . 'PD1,2<svg>;', $plot . "\0") as $invalid) {
        file_put_contents($source, $invalid);
        expect($draw->invokeArgs(null, array($source, &$width)) === null, 'Never return a partial drawing');
    }
} finally {
    unlink($source);
}
echo "Plotter checks passed\n";
