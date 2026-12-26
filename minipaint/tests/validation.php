<?php

// Самостоятелна проверка на формата, ограниченията и входа на редактора.
require_once dirname(__DIR__, 2) . '/core/BaseClass.class.php';
require_once dirname(__DIR__) . '/Editor.class.php';

function checkMiniPaint($condition, $case)
{
    if (!$condition) {
        throw new RuntimeException($case);
    }
}

$pixel = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIW2P4//8/AwAI/AL+KDv0NQAAAABJRU5ErkJggg==';
$path = tempnam(sys_get_temp_dir(), 'mp-');
try {
    file_put_contents($path, base64_decode($pixel));
    $size = minipaint_Editor::imageInfo($path, 'image/png');
    checkMiniPaint($size && $size[0] === 1 && $size[1] === 1, 'PNG dimensions');
    checkMiniPaint(!minipaint_Editor::imageInfo($path, 'image/jpeg'), 'Wrong format');
    file_put_contents($path, 'invalid');
    checkMiniPaint(!minipaint_Editor::imageInfo($path, 'image/png'), 'Invalid image');
} finally {
    unlink($path);
}

$project = array(
    'info' => array('width' => 1, 'height' => 1),
    'layers' => array(array('id' => 1, 'type' => 'image'), array('id' => 2, 'type' => 'text')),
    'data' => array(array('id' => 1, 'data' => 'data:image/png;base64,' . $pixel)),
);
checkMiniPaint(minipaint_Editor::validProject(json_encode($project), $size), 'Layered image');
checkMiniPaint(!minipaint_Editor::validProject(json_encode($project), array(1, 2)), 'Wrong dimensions');
checkMiniPaint(!minipaint_Editor::validProject('{', $size), 'Invalid JSON');
$project['data'][0]['mask'] = 'https://example.invalid/mask.png';
checkMiniPaint(!minipaint_Editor::validProject(json_encode($project), $size), 'External mask');
$project['layers'] = array();
$project['data'] = array();
checkMiniPaint(!minipaint_Editor::validProject(json_encode($project), $size), 'No layers');
checkMiniPaint(!minipaint_Editor::canEdit((object) array('fileHnd' => 'abc-1', '_version' => 1, 'name' => 'test.png')), 'Historical file');
checkMiniPaint(!minipaint_Editor::canEdit((object) array('fileHnd' => 'abc', 'state' => 'rejected')), 'Rejected file');
echo "OK\n";
