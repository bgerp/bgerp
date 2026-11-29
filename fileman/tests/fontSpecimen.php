<?php

// Run with PHP CLI from any directory. The fixtures are fonts shipped with bgERP.
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/preview/FontSpecimen.class.php';
function getFullPath($path) { return dirname(__DIR__, 2) . '/' . $path; }
function checkSpecimen($ok, $message) { if (!$ok) throw new RuntimeException($message); }

$fromRanges = new ReflectionMethod('fileman_preview_FontSpecimen', 'fromRanges');
$fromRanges->setAccessible(true);
$cyrillic = $fromRanges->invoke(null, '20 30-39 410-44f');
checkSpecimen(preg_match('/\p{Cyrillic}/u', $cyrillic['text']) && !preg_match('/[a-z]/i', implode('', $cyrillic['lines'])), 'Cyrillic sample');
$digits = $fromRanges->invoke(null, '30-39');
checkSpecimen($digits['text'] === '0123456789', 'Numeric font without letters');

$icon = fileman_preview_FontSpecimen::read(getFullPath('cms/boxicons/fonts/boxicons.ttf'));
checkSpecimen($icon && preg_match('/^\p{Co}+$/u', $icon['text']), 'Use the private-use icon map');
$web = fileman_preview_FontSpecimen::read(getFullPath('cms/bootstrap-icons/fonts/bootstrap-icons.woff2'));
checkSpecimen($web && preg_match('/^\p{Co}+$/u', $web['text']), 'Compressed icon font');

$path = getFullPath('captcha/fonts/arial.ttf');
$sample = array('text' => 'Wide type', 'lines' => array(str_repeat('W', 64), 'gjpqy', '0123456789'));
$image = imagecreatefromstring(fileman_preview_FontSpecimen::jpeg($path, $sample));
checkSpecimen($image && imagesx($image) === 960, 'Readable JPEG');
$bands = 0;
$previous = false;
for ($y = 0; $y < imagesy($image); $y++) {
    $ink = false;
    for ($x = 0; $x < imagesx($image); $x++) {
        if ((imagecolorat($image, $x, $y) & 255) >= 160) continue;
        checkSpecimen($x >= 33 && $x < imagesx($image) - 33 && $y >= 33 && $y < imagesy($image) - 33, 'Glyph crossed a margin');
        $ink = true;
    }
    if ($ink && !$previous) $bands++;
    $previous = $ink;
}
checkSpecimen($bands >= 4, 'Each specimen row has its own band of ink');
echo "Font specimen checks passed\n";
