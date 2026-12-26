<?php


// Самостоятелна проверка на формата без мрежа и база.
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__) . '/Text.class.php';

function checkText($ok, $case)
{
    if (!$ok) throw new RuntimeException($case);
}

$cases = array(
    array('UTF-8', ''), array('UTF-8', textedit_Text::BOM),
    array('Windows-1251', ''), array('UTF-16LE', "\xFF\xFE"), array('UTF-16BE', "\xFE\xFF"),
);
foreach ($cases as list($encoding, $bom)) {
    foreach (array("\r\n", "\n", "\r") as $eol) {
        $text = " Проба\t{$eol}{$eol}България  {$eol}";
        $bytes = $bom . iconv('UTF-8', $encoding, $text);
        $decoded = textedit_Text::decode($bytes, $format);
        checkText($decoded === " Проба\t\n\nБългария  \n", $encoding . ' text');
        checkText($format['encoding'] === $encoding && !$format['mixed'], $encoding . ' detection');
        checkText(textedit_Text::encode($decoded, $format) === $bytes, $encoding . ' round trip');
        checkText(textedit_Text::encode($decoded . "а\n", $format) === $bytes . iconv('UTF-8', $encoding, "а{$eol}"), $encoding . ' edit');
        $text = "а\r\nб\nв\rг{$eol}д";
        $bytes = $bom . iconv('UTF-8', $encoding, $text);
        $decoded = textedit_Text::decode($bytes, $format);
        checkText($decoded === $text && $format['mixed'] && $format['eol'] === $eol, $encoding . ' mixed endings');
        checkText(textedit_Text::encode($decoded, $format) === $bytes, $encoding . ' mixed round trip');
    }
}
foreach (array('', '0', "\n", "подкрай ", '😀', '</script>[#PLACE#]') as $text) {
    $decoded = textedit_Text::decode($text, $format);
    checkText($decoded === $text && textedit_Text::encode($decoded, $format) === $text, 'literal text');
}
checkText(textedit_Text::decode("bad\x00text", $format) === null, 'binary');
checkText(textedit_Text::decode(textedit_Text::BOM . "\xFF", $format) === null, 'invalid UTF-8 after BOM');
echo "OK text formats\n";
