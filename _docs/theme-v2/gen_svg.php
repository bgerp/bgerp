<?php

/**
 * Генерира SVG файловете на съвременната тема до PNG иконите със същото име, напр. img/16/add.svg.
 * Източник са js/modernV2Icons.js и цветовете за тъмен режим в js/modernV2.js. Изпълнява се след gen_icons.py.
 *
 * Употреба: php _docs/theme-v2/gen_svg.php
 */
$root = dirname(__DIR__, 2);

// Икони на бутони за изпращане. Върху цветния фон на темата им трябва бял вариант (*.white.svg).
$submitIcons = 'accept add add1-16 application_view_columns application_view_xp_terminal arrow_join arrow_refresh arrow_right bin_closed
    briefcase bug calculator cart_go chart_bar chart_line chat color_swatch_1 copy16 debug_bug delete disk distro doc_resize
    duplicate edit email_go export eye find funnel hammer_screwdriver import lightning link magnifier move preview print_go
    printer reject save_and_new sms_icon star_2 stock_new_meeting sum2 table-import-icon testing tick-circle-frame ticket
    toggle1 toggle2 view world_link';
$submitIcons = array_flip(preg_split('/\s+/', $submitIcons));

$js = file_get_contents($root . '/js/modernV2Icons.js');
$json = substr($js, strpos($js, '['), strrpos($js, ']') - strpos($js, '[') + 1);
$groups = json_decode(preg_replace('/,(\s*\])$/', '$1', $json), true);
if (!$groups) exit("Нечетим js/modernV2Icons.js\n");

$dark = array();
if (!preg_match('/darkStrokes = \{(.*?)\};/s', file_get_contents($root . '/js/modernV2.js'), $m)) exit("Липсва darkStrokes\n");
preg_match_all("/'(#[0-9a-f]{6})': '(#[0-9a-f]{6})'/", $m[1], $pairs, PREG_SET_ORDER);
foreach ($pairs as $pair) $dark[$pair[1]] = $pair[2];

$byName = array();
foreach ($groups as $id => $group) {
    foreach ($group['names'] as $name) $byName[$name] = $id;
}

/** Групата за името. Съвпаденията по префикс са като в v2InitIcons(). */
function findGroup($key, $byName)
{
    $id = $byName[$key] ?? null;
    while (strpos($key, '_') !== false) {
        $key = substr($key, 0, strrpos($key, '_'));
        if (isset($byName[$key]) && ($id === null || $byName[$key] > $id)) $id = $byName[$key];
    }

    return $id;
}

/** Файлът съдържа и двата набора цветове. Браузърът избира според color-scheme на страницата. */
function renderSvg($group, $size, $dark, $white = false)
{
    $shapes = $group['shapes'];
    $attr = " stroke='#fff'";
    $style = '';
    if ($white) {
        $shapes = preg_replace("/ stroke='[^']*'/", '', $shapes);
    } else {
        preg_match_all("/ stroke='(#[0-9a-f]{6})'/", $shapes, $m);
        $light = $night = '';
        foreach (array_values(array_unique(array_merge(array($group['color']), $m[1]))) as $i => $color) {
            $light .= ".c{$i}{stroke:{$color}}";
            $night .= ".c{$i}{stroke:" . ($dark[$color] ?? $color) . '}';
            $shapes = str_replace(" stroke='{$color}'", " class='c{$i}'", $shapes);
        }
        $style = "<style>{$light}@media (prefers-color-scheme:dark){{$night}}</style>";
        $attr = " class='c0'";
    }

    return "<svg xmlns='http://www.w3.org/2000/svg' width='{$size}' height='{$size}' viewBox='0 0 24 24' fill='none' " .
        "stroke-width='2' stroke-linecap='round' stroke-linejoin='round'>{$style}<g{$attr}>{$shapes}</g></svg>\n";
}

$count = $whiteCount = 0;
foreach (array('img/16' => array('img/16', 'img/32'), 'img/24' => array('img/24'), 'fileman/icons/16' => array('fileman/icons/16')) as $dir => $sources) {
    $names = array();
    foreach ($sources as $source) {
        foreach (glob("{$root}/{$source}/*.png") as $file) $names[basename($file, '.png')] = true;
    }
    foreach ($names as $name => $true) {
        $id = findGroup("{$dir}/{$name}", $byName);
        if ($id === null) continue;
        $size = ($dir == 'img/24') ? 24 : 16;
        file_put_contents("{$root}/{$dir}/{$name}.svg", renderSvg($groups[$id], $size, $dark));
        $count++;
        if ($dir == 'img/16' && isset($submitIcons[$name])) {
            file_put_contents("{$root}/{$dir}/{$name}.white.svg", renderSvg($groups[$id], $size, $dark, true));
            $whiteCount++;
        }
    }
}
echo "SVG икони: {$count}, бели варианти: {$whiteCount}\n";
