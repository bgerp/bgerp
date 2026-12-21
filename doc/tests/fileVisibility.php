<?php

/**
 * Видимост на приложенията при оттегляне през инструмент на Аида, без база и файлове.
 *
 * @category  bgerp
 * @package   doc
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException($message, 0, $level, $file, $line);
});

function countR($items) { return count($items); }
class Mode { public static function is($key) { return $key === 'aiToolInvocation'; } }
class cls { public static function get($class) { return new $class(); } }
class core_Manager {}
class core_Master extends core_Manager
{
    public static $name;

    public static function fetch($cond)
    {
        if (($cond[1] ?? null) !== 'Test01') throw new RuntimeException('Unexpected file');

        return (object) array('dataId' => 42, 'name' => self::$name, 'dangerRate' => 0.001);
    }

    public static function fetchField($cond, $field)
    {
        if ($field !== 'name') throw new RuntimeException('Only the name is needed');

        return self::fetch($cond)->name ?? null;
    }
}

$root = dirname(__DIR__, 2);
require $root . '/fileman/exception/UnsafeFile.class.php';
require $root . '/fileman/FileSafety.class.php';
require $root . '/fileman/Versions.class.php';
require $root . '/fileman/Files.class.php';
class_alias('fileman_Files', 'fileman');
require dirname(__DIR__) . '/Files.class.php';

// При прехвърляне на видимостта към друго писмо recalcFiles() записва show=yes.
$mvc = new doc_Files();
$id = 1;
foreach (array('report.xls' => 'yes', 'message.EML' => 'isSearch', '12_abcdef.HTML' => 'isSearch', 'page.html' => 'yes') as $name => $expected) {
    core_Master::$name = $name;
    $rec = (object) array('fileHnd' => 'Test01', 'show' => 'yes');
    doc_Files::on_BeforeSave($mvc, $id, $rec);
    if (($rec->show ?? null) !== $expected) throw new RuntimeException($name);
}

try {
    fileman_Files::fetchByFh('Test01');
    throw new RuntimeException('Expected blocked file');
} catch (fileman_exception_UnsafeFile $e) {
    if ($e->getMessage() !== 'malware_risk') throw $e;
}
echo "PASS: attachment visibility and malware refusal\n";
