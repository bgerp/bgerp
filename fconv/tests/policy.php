<?php

/**
 * Изолирани проверки на настройките без база, заявки или изпълнение на програми.
 *
 * @category tests
 * @package fconv
 * @author Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license GPL 3
 * @since v 0.1
 */
if (PHP_SAPI !== 'cli') exit;
define('EF_SALT', 'synthetic');
define('EF_TEMP_PATH', sys_get_temp_dir());
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function expect($condition, $message = 'Check failed') { if (!$condition) throw new RuntimeException($message); }
function expect404($condition) { if (!$condition) throw new OutOfBoundsException(); }
function getFullPath($path) { return dirname(__DIR__, 2) . '/' . $path; }
function countR($items) { return count($items); }
class core_Manager {}
class core_ProtoSetup
{
    public static $options = array();
    public static function get($key) { return self::$options[$key] ?? constant('FCONV_' . $key); }
}
class Request
{
    public static function get($key) { throw new UnderflowException($key); }
}
require dirname(__DIR__) . '/Setup.class.php';
require dirname(__DIR__) . '/Remote.class.php';
require dirname(__DIR__) . '/Script.class.php';

// При изключено приемане дори не четем съдържанието на заявката.
foreach (array('no', 'yes') as $mode) {
    if ($mode === 'yes') core_ProtoSetup::$options['ALLOW_REMOTE'] = 'yes';
    try {
        (new fconv_Remote())->act_Convert();
        throw new RuntimeException('Unexpected conversion');
    } catch (OutOfBoundsException $e) {
        expect($mode === 'no');
    } catch (UnderflowException $e) {
        expect($mode === 'yes' && $e->getMessage() === 'script');
    }
}
expect(FCONV_RESTRICT_TESSERACT === 'no' && FCONV_RESTRICT_MARKITDOWN === 'no');
foreach (array('none', 'office', 'tesseract', 'markitdown', 'both') as $mode) {
    core_ProtoSetup::$options['RESTRICT_FILES'] = $mode === 'office' ? 'yes' : 'no';
    foreach (array('tesseract', 'markitdown') as $program) {
        $selected = $mode === $program || $mode === 'both';
        core_ProtoSetup::$options['RESTRICT_' . strtoupper($program)] = $selected ? 'yes' : 'no';
    }
    expect((bool) fconv_Setup::getNetworkGuard(true) === ($mode === 'office'), 'Text settings changed the Office policy');
    foreach (array('tesseract', 'markitdown', 'other') as $program) {
        $job = (new ReflectionClass('fconv_Script'))->newInstanceWithoutConstructor();
        $job->lineExec($program . ' input output');
        $prefix = $mode === $program || ($mode === 'both' && $program !== 'other')
            ? escapeshellarg(getFullPath('fconv/offline.py')) . " --job-{$program} " : '';
        expect(trim($job->script) === $prefix . $program . ' input output', $program . ' / ' . $mode);
    }
}
echo "PASS: incoming jobs and independent text conversion policies\n";
