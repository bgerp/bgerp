<?php

/**
 * Проверява core_Composer с локални метапакети и реален Composer 2.
 * Стартиране с php core/tests/composerDependencies.php /path/to/composer.phar
 *
 * @category  ef
 * @package   core
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
if (PHP_SAPI !== 'cli') {
    exit;
}

function checkComposer($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$phar = $argv[1] ?? '';
checkComposer(is_file($phar) && is_readable($phar), 'Pass a local composer.phar');
define('EF_ROOT_PATH', sys_get_temp_dir() . '/bgerp-composer-' . bin2hex(random_bytes(8)));
define('EF_VENDOR_PATH', EF_ROOT_PATH);
checkComposer(mkdir(EF_ROOT_PATH, 0700), 'Cannot create test directory');

// Само локалният PHAR, без инсталиране, самообновяване или достъп до общия кеш.
class core_Mvc {}
class core_Os
{
    /** @return string */
    public static function getPhpCmd() { return PHP_BINARY; }
}
class core_Cache
{
    /** @return string|false */
    public static function get($type, $key) { return $key === 'PATH' ? EF_ROOT_PATH . '/composer.phar' : false; }
    /** @return void */
    public static function set($type, $key, $value, $minutes) {}
    /** @return void */
    public static function remove($type, $key) {}
}
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function countR($value) { return is_array($value) ? count($value) : 0; }

require dirname(__DIR__) . '/Composer.class.php';

function composerVersions()
{
    $lock = json_decode(file_get_contents(EF_ROOT_PATH . '/composer.lock'), true);

    return array_column($lock['packages'], 'version', 'name');
}

try {
    checkComposer(copy($phar, EF_ROOT_PATH . '/composer.phar'), 'Cannot copy Composer');
    putenv('COMPOSER=composer.json');
    putenv('COMPOSER_DISABLE_NETWORK=1');
    putenv('COMPOSER_NO_INTERACTION=1');
    putenv('COMPOSER_ALLOW_SUPERUSER=1');
    foreach (array('COMPOSER_VENDOR_DIR', 'COMPOSER_BIN_DIR', 'COMPOSER_CACHE_DIR', 'COMPOSER_WITH_ALL_DEPENDENCIES', 'COMPOSER_WITH_DEPENDENCIES') as $key) {
        putenv($key);
    }
    $version = implode("\n", core_Composer::run('--version --no-ansi') ?: array());
    checkComposer(preg_match('/Composer version (2\.\d+\.\d+)/', $version, $matches), 'Expected Composer 2');
    $legacy = version_compare($matches[1], '2.7.0', '<');

    // Само needed трябва да се обнови. shared има по-нова версия и се използва и от other.
    $packages = array();
    $add = function ($name, $version, $requires = array()) use (&$packages) {
        $packages[] = array('name' => 'demo/' . $name, 'type' => 'metapackage', 'version' => $version, 'require' => (object) $requires);
    };
    foreach (array('needed', 'shared', 'direct') as $name) {
        $add($name, '1.0.0');
        $add($name, '2.0.0');
    }
    $add('other', '1.0.0', array('demo/shared' => '*'));
    foreach (array('1.0.0', '1.0.1') as $release) {
        $add('target', $release, array('demo/needed' => '^1', 'demo/shared' => '^1', 'demo/direct' => '^1'));
    }
    $add('target', '2.0.0', array('demo/needed' => '^2', 'demo/shared' => '*', 'demo/direct' => '*'));
    $add('target', '3.0.0', array('demo/needed' => '*', 'demo/shared' => '*', 'demo/direct' => '^2'));
    $json = EF_ROOT_PATH . '/composer.json';
    $lock = EF_ROOT_PATH . '/composer.lock';
    file_put_contents($json, json_encode(array(
        'name' => 'demo/project', 'version' => '1.0.0',
        'repositories' => array(array('type' => 'package', 'package' => $packages), array('packagist.org' => false)),
        'require' => array('demo/target' => '1.0.0', 'demo/other' => '1.0.0', 'demo/direct' => '*'),
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    checkComposer(core_Composer::run('install --no-plugins --no-scripts') !== false, 'Fixture installation failed');
    $expected = composerVersions();
    core_Composer::install('demo/target', '1.0.1', true);
    $expected['demo/target'] = '1.0.1';
    checkComposer(empty(core_Composer::$error) && composerVersions() === $expected, 'Normal upgrade failed');
    core_Composer::install('demo/target', '1.0.0', true);
    $expected['demo/target'] = '1.0.0';
    checkComposer(empty(core_Composer::$error) && composerVersions() === $expected, 'Exact downgrade failed');

    $before = array(file_get_contents($json), file_get_contents($lock));
    $result = core_Composer::install('demo/target', '2.0.0', true);
    if ($legacy) {
        checkComposer(strpos($result, 'Composer 2.7') !== false && strpos($result, 'demo/needed') !== false, 'Missing upgrade advice or original conflict');
        checkComposer($before === array(file_get_contents($json), file_get_contents($lock)), 'Legacy retry changed the project');
    } else {
        $expected['demo/target'] = $expected['demo/needed'] = '2.0.0';
        checkComposer(empty(core_Composer::$error) && composerVersions() === $expected, 'Retry changed a compatible dependency or left a stale error');
    }

    $before = array(file_get_contents($json), file_get_contents($lock));
    core_Composer::install('demo/target', '3.0.0', true);
    checkComposer(!empty(core_Composer::$error) && $before === array(file_get_contents($json), file_get_contents($lock)), 'A root requirement was unlocked');
    core_Composer::install('demo/target', $expected['demo/target'], true);
    checkComposer(empty(core_Composer::$error), 'Cached package retained the last error');
    echo 'PASS PHP ' . PHP_VERSION . ' Composer ' . $matches[1] . ($legacy ? ' (legacy)' : ' (minimal changes)') . "\n";
} finally {
    $files = new RecursiveDirectoryIterator(EF_ROOT_PATH, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($files, RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir(EF_ROOT_PATH);
}
