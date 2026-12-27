<?php


/**
 * Пускане на външна програма без shell, със срок и ограничен изход
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Process
{
    /**
     * Най-много байта стандартен изход и грешки
     */
    const MAX_OUTPUT_BYTES = 4194304;


    /**
     * Пуска програмата с argv масив, за да може при изтичане да се спре самият процес
     *
     * @param array  $command - програмата и аргументите ѝ
     * @param int    $timeout - секунди
     * @param string $label   - името на програмата в грешките
     *
     * @return array - ['exitCode', 'stdout', 'stderr'] или ['error', 'code']
     */
    public static function runProcess($command, $timeout, $label, $environment = null, $cwd = null, $outputFile = null, $outputLimit = self::MAX_OUTPUT_BYTES)
    {
        $timeout = (int) $timeout;
        if (!function_exists('proc_open') || !strlen((string) ($command[0] ?? '')) || $timeout < 1) {

            return array('error' => "{$label} cannot run: PHP proc_open is disabled or the program is not configured.", 'code' => 'configuration');
        }
        core_App::setTimeLimit($timeout + 30);
        $dir = fileman_Files::getTempPath();
        $stdout = $outputFile ?? $dir . '/stdout.log';
        $stderr = $dir . '/stderr.log';
        // На Windows липсващата програма дава предупреждение, което @ не спира при CORE_ENABLE_SUPRESS_ERRORS=false
        $startError = '';
        set_error_handler(function ($errno, $errstr) use (&$startError) {
            $startError = $errstr;

            return true;
        }, E_WARNING);
        try {
            $process = proc_open(array_map('strval', $command), array(0 => array('pipe', 'r'), 1 => array('file', $stdout, 'wb'), 2 => array('file', $stderr, 'w')),
                $pipes, $cwd ?? $dir, $environment, array('bypass_shell' => true));
        } finally {
            restore_error_handler();
        }
        if (!is_resource($process)) {
            self::deleteTempDir($dir);
            $reason = strlen($startError) ? " ({$startError})" : '';

            return array('error' => "{$label} could not start{$reason}. Ask an administrator to check its path in the configuration.", 'code' => 'unavailable');
        }
        fclose($pipes[0]);
        $start = microtime(true);
        $status = null;
        try {
            do {
                // exitcode е верен само при първото прочитане след края на процеса
                $status = proc_get_status($process);
                if (!$status['running']) {
                    break;
                }
                clearstatcache();
                if (@filesize($stdout) > $outputLimit || @filesize($stderr) > self::MAX_OUTPUT_BYTES) {

                    return array('error' => "{$label} exceeded the output size limit.", 'code' => 'output_too_large');
                }
                if (microtime(true) - $start >= $timeout) {

                    return array('error' => "{$label} exceeded the time limit of {$timeout} s.", 'code' => 'timeout');
                }
                usleep(50000);
            } while (true);

            // Процесът може да е записал всичко между две проверки; четенето също е ограничено.
            clearstatcache(true, $stdout);
            if ($outputFile !== null && filesize($stdout) > $outputLimit) {
                return array('error' => "{$label} exceeded the output size limit.", 'code' => 'output_too_large');
            }
            $out = $outputFile !== null ? '' : (string) @file_get_contents($stdout, false, null, 0, self::MAX_OUTPUT_BYTES + 1);
            $err = (string) @file_get_contents($stderr, false, null, 0, self::MAX_OUTPUT_BYTES + 1);
            if (strlen($out) > self::MAX_OUTPUT_BYTES || strlen($err) > self::MAX_OUTPUT_BYTES) {

                return array('error' => "{$label} exceeded the output size limit.", 'code' => 'output_too_large');
            }

            return array('exitCode' => (int) $status['exitcode'], 'stdout' => $out, 'stderr' => $err);
        } finally {
            if (!$status || $status['running']) {
                proc_terminate($process, 9);
            }
            proc_close($process);
            self::deleteTempDir($dir);
        }
    }


    /**
     * Трие временна папка, само ако е пряко във временната директория на fileman
     *
     * @param string $dir
     */
    public static function deleteTempDir($dir)
    {
        $root = realpath(fileman_Files::getTempDir());
        $path = realpath($dir);
        if ($root && $path && dirname($path) === $root) {
            core_Os::deleteDir($path);
        }
    }
}
