<?php


/**
 * Локално връщане на кода. Не зарежда класове от обновяваните пакети.
 * За един цикъл пазим първата версия на всяко променено хранилище.
 */
class core_SetupRollback
{
    private static function git($config, $path, $args)
    {
        $command = array_merge(array($config['git'], '-C', $path), $args);
        $null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        @exec(implode(' ', array_map('escapeshellarg', $command)) . " <{$null} 2>{$null}", $lines, $code);

        return $code === 0 ? trim(implode("\n", $lines)) : false;
    }


    private static function version($config, $path)
    {
        if (!is_dir($path . '/.git') || is_link($path . '/.git') || realpath($path) !== $path) return false;
        $head = self::git($config, $path, array('rev-parse', '--verify', 'HEAD'));
        $branch = self::git($config, $path, array('rev-parse', '--abbrev-ref', 'HEAD'));
        if (!$branch || !$head || !preg_match('/^[0-9a-f]{40}([0-9a-f]{24})?$/D', $head)) return false;

        return array('branch' => $branch, 'head' => $head);
    }


    private static function clean($config, $path)
    {
        foreach (array('MERGE_HEAD', 'CHERRY_PICK_HEAD', 'REVERT_HEAD', 'rebase-apply', 'rebase-merge', 'index.lock') as $marker) {
            if (file_exists($path . '/.git/' . $marker)) return false;
        }

        return self::git($config, $path, array('status', '--porcelain', '--untracked-files=no')) === '';
    }


    private static function pin($config, $path, $head)
    {
        // Отделна препратка за всеки комит. Следващо обновяване и git gc не го изтриват.
        $ref = 'refs/bgerp/' . basename(core_SetupRecovery::directory()) . '/versions/' . $head;

        return self::git($config, $path, array('update-ref', $ref, $head)) !== false;
    }


    // При стари index.php и самият boot.inc.php трябва да може да се компилира.
    // Проверяваме локалните Git обекти преди първата промяна на основния код.
    private static function checkRecoveryFiles($config, $path, $target)
    {
        if ($path !== realpath(EF_APP_PATH)) return;
        $files = array('boot.inc.php' => 'BackReset', 'SetupRecovery.class.php' => 'class core_SetupRecovery',
            'SetupRollback.class.php' => 'class core_SetupRollback');
        foreach ($files as $file => $marker) {
            $source = self::git($config, $path, array('cat-file', 'blob', $target . ':core/' . $file));
            if (!$source || strpos($source, $marker) === false) {
                throw new RuntimeException("Новата версия не съдържа вход за връщане в core/{$file}.");
            }
            if (function_exists('token_get_all')) {
                try {
                    token_get_all($source, TOKEN_PARSE);
                } catch (ParseError $e) {
                    throw new RuntimeException("Синтактична грешка в новия core/{$file}.");
                }
            }
        }
    }


    private static function save($point)
    {
        // Потвърждение от стара страница никога не се отнася за нов набор версии.
        $point['id'] = bin2hex(random_bytes(16));
        core_SetupRecovery::write('point.json', $point);
    }


    private static function historyFile($id)
    {
        if (!is_string($id) || !preg_match('/^[0-9a-f]{32}$/D', $id)) {
            throw new RuntimeException('Невалиден запис за предишно обновяване.');
        }

        return 'history-' . $id . '.json';
    }


    // В point.json е само последният комплект, независимо от дължината на историята.
    private static function newPoint($previous)
    {
        $point = array('time' => time(), 'repos' => array());
        if (!empty($previous['repos'])) {
            $point['older'] = $previous['id'];
            core_SetupRecovery::write(self::historyFile($point['older']), $previous);
        }

        return $point;
    }


    // При A → B → A връщането към B оставя локалния A на по-нов комит.
    // Допускаме го при следващото връщане само по непрекъсната верига от наши промени.
    private static function recordMove(&$point, $path, $branch, $from, $to)
    {
        if ($branch === 'HEAD' || !$from || $from === $to) return;
        $last = $point['moves'][$path][$branch] ?? null;
        if ($last && $last['to'] === $from) $from = $last['from'];
        $point['moves'][$path][$branch] = array('from' => $from, 'to' => $to);
    }


    private static function pop($point)
    {
        if (empty($point['older'])) {
            self::save(array('repos' => array()));

            return;
        }
        $id = $point['older'];
        $older = core_SetupRecovery::read(self::historyFile($id));
        if (empty($older['repos']) || $older['id'] !== $id || empty($older['complete'])) {
            throw new RuntimeException('Не може да се прочете предишното обновяване.');
        }
        foreach ($point['moves'] ?? array() as $path => $branches) {
            foreach ($branches as $branch => $move) {
                if ((string) $branch === ($point['repos'][$path]['before']['branch'] ?? null)) continue;
                self::recordMove($older, $path, $branch, $move['from'], $move['to']);
            }
        }
        // Ново потвърждение дори когато операторът е преглеждал същите версии по-рано.
        self::save($older);
    }


    /**
     * Извиква се под ключалката на помощника, преди checkout/merge, включително
     * автоматично превключване на клона при проверка. Няма действие при обикновен fetch.
     */
    public static function begin($config, $repo, $revision, $branch)
    {
        $path = realpath($repo);
        $version = $path ? self::version($config, $path) : false;
        if (!$version || !self::clean($config, $path)) {
            throw new RuntimeException('Проверете клона и локалните промени.');
        }
        $target = self::git($config, $path, array('rev-parse', '--verify', $revision . '^{commit}'));
        if (!$target || !preg_match('/^[0-9a-f]{40}([0-9a-f]{24})?$/D', $target)) {
            throw new RuntimeException('Невалидна версия.');
        }
        if ($target === $version['head'] && $version['branch'] === $branch) return null;
        self::checkRecoveryFiles($config, $path, $target);
        $point = core_SetupRecovery::read('point.json');
        $previous = $point;
        if (empty($point['repos']) || !empty($point['complete'])) {
            $point = self::newPoint($previous);
        }
        $entry = $point['repos'][$path] ?? array('before' => $version, 'after' => $version);
        if (!self::knownVersion($entry, $version)) {
            throw new RuntimeException('Версията е сменена извън помощника.');
        }
        if (!self::pin($config, $path, $entry['before']['head'])) {
            throw new RuntimeException('Не може да се запази предишният комит.');
        }
        // Ако PHP прекъсне веднага след checkout, знаем предварително разрешената цел.
        $entry['after'] = $version;
        $entry['target'] = array('branch' => $branch, 'head' => $target);
        $entry['base'] = $version['head'];
        if ($branch !== $version['branch']) {
            $entry['base'] = $branch === 'HEAD' ? false :
                self::git($config, $path, array('rev-parse', '--verify', 'refs/heads/' . $branch));
        }
        $point['repos'][$path] = $entry;
        self::save($point);

        return array($config, $path, $point, $previous);
    }


    public static function finish($change)
    {
        list($config, $path, $point, $previous) = $change;
        $version = self::version($config, $path);
        if (!$version) throw new RuntimeException('Не може да се прочете резултатът от Git.');
        if ($version === $point['repos'][$path]['after'] && $previous) {
            // Неуспешен checkout или сливане без промяна не изтрива последната работеща версия.
            core_SetupRecovery::write('point.json', $previous);

            return;
        }
        // При сливане с локални комити действителният HEAD е нов комит.
        if ($version['branch'] === $point['repos'][$path]['target']['branch']) {
            self::recordMove($point, $path, $version['branch'], $point['repos'][$path]['base'], $version['head']);
        }
        $point['repos'][$path]['after'] = $version;
        unset($point['repos'][$path]['target'], $point['repos'][$path]['base']);
        if ($version === $point['repos'][$path]['before']) unset($point['repos'][$path]);
        if ($point['repos']) {
            self::save($point);
        } else {
            self::pop($point);
        }
    }


    public static function initialization($success)
    {
        $point = core_SetupRecovery::read('point.json');
        if (empty($point['repos']) || !empty($point['complete'])) return;
        $point['initialized'] = true;
        $point['complete'] = $success;
        self::save($point);
    }


    private static function knownVersion($entry, $version)
    {
        if ($version === $entry['before'] || $version === $entry['after'] || $version === ($entry['target'] ?? null)) return true;

        // Прекъсване след checkout на съществуващ клон, преди merge --ff-only.
        return !empty($entry['base']) && $version['branch'] === $entry['target']['branch'] && $version['head'] === $entry['base'];
    }


    private static function canRestore($config, $path, $entry, $current, $point)
    {
        if (!$current || !self::knownVersion($entry, $current) || !self::clean($config, $path)) return false;
        $old = $entry['before'];
        if (!preg_match('/^[0-9a-f]{40}([0-9a-f]{24})?$/D', $old['head'])
            || self::git($config, $path, array('cat-file', '-t', $old['head'])) !== 'commit') return false;
        if ($old['branch'] !== 'HEAD' && $old['branch'] !== $current['branch']) {
            // След превключване на клон не пренаписваме чужда работа на стария клон.
            $local = self::git($config, $path, array('rev-parse', '--verify', 'refs/heads/' . $old['branch']));
            $move = $point['moves'][$path][$old['branch']] ?? null;

            return $local === $old['head'] || ($move && $move['from'] === $old['head'] && $move['to'] === $local);
        }

        return true;
    }


    public static function restore($config, $id)
    {
        $worker = @fopen($config['lock'], 'ce');
        if (!$worker || !flock($worker, LOCK_EX | LOCK_NB)) {
            if ($worker) fclose($worker);

            return 'Ключалката е заета или недостъпна. Изчакайте текущото обновяване.';
        }
        try {
            // Друг администратор може да е спрял поддръжката или да е обновил между двете заявки.
            $access = core_SetupRecovery::settings();
            $point = core_SetupRecovery::read('point.json');
            if (!$access || $access['id'] !== $config['id'] || empty($point['repos']) || $point['id'] !== $id) {
                return 'Списъкът е променен. Прегледайте версиите отново.';
            }
            $pending = array();
            foreach ($point['repos'] as $path => $entry) {
                $current = self::version($config, $path);
                if ($current === $entry['before'] && self::clean($config, $path)) continue;
                if (!self::canRestore($config, $path, $entry, $current, $point)
                    || !self::pin($config, $path, $current['head'])) {
                    return 'Проверката на ' . basename($path) . ' не мина. Проверете за местни промени, друга версия или недостъпно хранилище.';
                }
                if ($current === ($entry['target'] ?? null)) {
                    self::recordMove($point, $path, $current['branch'], $entry['base'] ?? false, $current['head']);
                }
                $pending[$path] = $entry;
            }
            foreach ($pending as $path => $entry) {
                $old = $entry['before'];
                $args = array('checkout', '--no-overwrite-ignore');
                if ($old['branch'] === 'HEAD') {
                    $args[] = '--detach';
                } else {
                    $args[] = '-B';
                    $args[] = $old['branch'];
                }
                $args[] = $old['head'];
                // Никога reset --hard. Git отказва при застрашени непроследявани файлове.
                if (!self::canRestore($config, $path, $entry, self::version($config, $path), $point)
                    || self::git($config, $path, $args) === false || self::version($config, $path) !== $old) {
                    error_log('bgERP BackReset failed: ' . basename($path));

                    return 'Връщането спря при ' . basename($path) . '. Възможно е част от кода вече да е върната. Запазените версии остават за повторен опит.';
                }
                error_log('bgERP BackReset: ' . basename($path) . ' ' . $old['head']);
            }
            try {
                self::pop($point);
            } catch (RuntimeException $e) {
                return 'Кодът е върнат. Базата не е променяна. По-старата история е недостъпна. Проверете локалните данни за възстановяване.';
            }

            return 'Кодът е върнат към запазените версии. Базата не е променяна. Проверете системата преди следващо обновяване.';
        } finally {
            if (function_exists('opcache_reset')) @opcache_reset();
            flock($worker, LOCK_UN);
            fclose($worker);
        }
    }
}
