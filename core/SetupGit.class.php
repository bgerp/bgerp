<?php


/**
 * Ограничаваме само мрежовата операция. Checkout и merge не се прекъсват по таймер.
 * Използва се и в самостоятелния инструмент за възстановяване, без bootstrap и база.
 */
class core_SetupGit
{
    /**
     * @return int|null Код на Git, 124 при изтекло време или null без достъпен контрол на процеса.
     */
    public static function fetch($git, $repo, $args, $seconds)
    {
        $seconds = max(1, (int) $seconds);
        $windows = DIRECTORY_SEPARATOR === '\\';
        $git = trim(trim($git), "'\"");
        $command = array_merge(array($git, '--git-dir=' . $repo . '/.git', '-c', 'gc.auto=0',
            '-c', 'http.lowSpeedLimit=1', '-c', 'http.lowSpeedTime=' . $seconds, 'fetch'), $args);

        // На някои хостинги proc_open е забранен, а exec е разрешен.
        if (PHP_VERSION_ID < 70400 || !function_exists('hrtime') || !function_exists('proc_open') || !function_exists('proc_get_status')
            || !function_exists('proc_terminate') || !function_exists('proc_close')) {
            if (!$windows && @is_executable('/usr/bin/timeout') && function_exists('exec')) {
                @exec('GIT_TERMINAL_PROMPT=0 /usr/bin/timeout -k 2 ' . $seconds . ' '
                    . implode(' ', array_map('escapeshellarg', $command)) . ' >/dev/null 2>&1', $unused, $code);

                return $code;
            }

            return null;
        }

        // Без shell и без pipe, който би останал отворен в чакащия SSH или HTTP процес.
        $null = $windows ? 'NUL' : '/dev/null';
        $io = array(array('file', $null, 'r'), array('file', $null, 'w'), array('file', $null, 'w'));
        $env = getenv();
        $env['GIT_TERMINAL_PROMPT'] = '0';
        $env['GCM_INTERACTIVE'] = 'Never';
        $group = !$windows && function_exists('posix_kill') && @is_executable('/usr/bin/setsid');
        if ($group) {
            array_unshift($command, '/usr/bin/setsid');
        }
        $process = @proc_open($command, $io, $pipes, null, $env, array('bypass_shell' => true));
        if (!is_resource($process)) {
            return null;
        }

        $start = hrtime(true);
        try {
            do {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    // При PHP < 8.3 кодът е наличен само при първото прочитане.
                    return $status['exitcode'];
                }
                if (hrtime(true) - $start >= $seconds * 1000000000) {
                    $pid = (int) $status['pid'];
                    if ($group && $pid > 1) {
                        @posix_kill(-$pid, 9);
                    } elseif ($windows && $pid > 0) {
                        $kill = getenv('SystemRoot') . '/System32/taskkill.exe';
                        if (is_file($kill)) {
                            $stop = @proc_open(array($kill, '/T', '/F', '/PID', (string) $pid), $io, $pipes);
                            if (is_resource($stop)) {
                                proc_close($stop);
                            }
                        }
                    }

                    return 124;
                }
                usleep(50000);
            } while (true);
        } finally {
            if (empty($status) || $status['running']) {
                @proc_terminate($process, 9);
            }
            proc_close($process);
        }
    }
}
