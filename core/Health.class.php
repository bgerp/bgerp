<?php


/**
 * Състояние на инсталацията за външно наблюдение
 *
 * Отговаря с JSON само на заявка с правилния ключ в хедъра X-Bgerp-Health.
 * Без настроен CORE_HEALTH_TOKEN адресът не съществува за външния свят.
 *
 * @category  ef
 * @package   core
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class core_Health extends core_Mvc
{
    /**
     * Най-малка дължина на ключа
     */
    const MIN_TOKEN_LEN = 24;


    /**
     * Подредба на състоянията по тежест
     */
    const LEVELS = array('ok' => 0, 'warning' => 1, 'alert' => 2);


    /**
     * Проверките, които се изпълняват: ключ => метод
     */
    protected static $checks = array(
        'db' => 'checkDb',
        'cron' => 'checkCron',
        'backup' => 'checkBackup',
        'disk' => 'checkDisk',
        'errors' => 'checkErrors',
        'mail' => 'checkMail',
        'version' => 'checkVersion',
    );


    /**
     * Адрес: /core_Health/
     */
    public function act_Default()
    {
        core_Session::$mute = true;

        if (!self::isAuthorized($_SERVER['HTTP_X_BGERP_HEALTH'] ?? '', core_Setup::get('HEALTH_TOKEN'))) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Not Found';
            core_App::shutdown();
        }

        core_App::outputJson($this->getReport());
    }


    /**
     * Дали подаденият ключ е настроеният
     */
    public static function isAuthorized($given, $token)
    {
        $token = trim((string) $token);

        return strlen($token) >= self::MIN_TOKEN_LEN && hash_equals($token, (string) $given);
    }


    /**
     * Събира всички проверки. Счупена проверка не спира останалите
     *
     * @return array
     */
    public function getReport()
    {
        $res = array('status' => 'ok', 'time' => gmdate('Y-m-d\TH:i:s\Z'), 'checks' => array());

        foreach (static::$checks as $name => $method) {
            try {
                $check = $this->{$method}();
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Текстът на грешката може да съдържа заявка или път, затова остава само в лога
                reportException($e);
                $check = array('status' => 'warning', 'messages' => array('Проверката не успя'));
            }

            if (!$check) continue;

            $res['checks'][$name] = $check;
            $res['status'] = self::worse($res['status'], $check['status']);
        }

        return $res;
    }


    /**
     * По-тежкото от две състояния
     */
    public static function worse($a, $b)
    {
        return self::LEVELS[$b] > self::LEVELS[$a] ? $b : $a;
    }


    /**
     * Добавя проблем към проверка
     */
    protected static function addProblem(&$check, $status, $message)
    {
        $check['status'] = self::worse($check['status'], $status);
        $check['messages'][] = $message;
    }


    /**
     * Нова проверка без проблеми
     */
    protected static function newCheck($values = array())
    {
        return array('status' => 'ok', 'messages' => array(), 'values' => $values);
    }


    /**
     * Връзки, чакащи и дълги заявки в MySQL
     */
    protected function checkDb()
    {
        $db = cls::get('core_Db');

        $vars = array();
        foreach (array("SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected', 'Threads_running', 'Uptime')",
            "SHOW GLOBAL VARIABLES WHERE Variable_name = 'max_connections'") as $sql) {
            $dbRes = $db->query($sql);
            while ($rec = $db->fetchObject($dbRes)) {
                $vars[strtolower($rec->Variable_name)] = (int) $rec->Value;
            }
            $db->freeResult($dbRes);
        }

        $processes = array();
        $dbRes = $db->query('SHOW PROCESSLIST');
        while ($rec = $db->fetchObject($dbRes)) {
            $processes[] = $rec;
        }
        $db->freeResult($dbRes);

        $stat = self::countProcesses($processes);
        $check = self::newCheck(array(
            'connections' => $vars['threads_connected'] ?? null,
            'maxConnections' => $vars['max_connections'] ?? null,
            'running' => $vars['threads_running'] ?? null,
            'waiting' => $stat['waiting'],
            'longest' => $stat['longest'],
            'uptime' => $vars['uptime'] ?? null,
            'sizeMb' => $this->getDbSize(),
        ));

        if (!empty($vars['max_connections'])) {
            $percent = round(100 * ($vars['threads_connected'] ?? 0) / $vars['max_connections']);
            if ($percent >= 80) {
                self::addProblem($check, $percent >= 90 ? 'alert' : 'warning', "Заети са {$percent}% от връзките към MySQL");
            }
        }
        if ($stat['waiting'] >= 5) {
            self::addProblem($check, $stat['waiting'] >= 15 ? 'alert' : 'warning', "{$stat['waiting']} заявки към MySQL чакат заключване");
        }
        if ($stat['longest'] >= 300) {
            self::addProblem($check, $stat['longest'] >= 1800 ? 'alert' : 'warning', "Заявка към MySQL работи от {$stat['longest']} секунди");
        }

        return $check;
    }


    /**
     * Чакащите заключване заявки и времето на най-дългата
     */
    public static function countProcesses($processes)
    {
        $waiting = $longest = 0;
        foreach ($processes as $rec) {
            if (!in_array($rec->Command ?? '', array('Query', 'Execute'), true)) continue;
            if (($rec->User ?? '') === 'system user') continue;

            if (preg_match('/(?<!system )(?<!user )\block|locked/i', (string) ($rec->State ?? ''))) {
                $waiting++;
            }
            $longest = max($longest, (int) ($rec->Time ?? 0));
        }

        return array('waiting' => $waiting, 'longest' => $longest);
    }


    /**
     * Размер на базата в MB. Обхожда всички таблици, затова се смята веднъж на 6 часа
     */
    protected function getDbSize()
    {
        $size = core_Cache::get('core_Health', 'dbSize');
        if ($size === false || $size === null) {
            $db = cls::get('core_Db');
            $dbRes = $db->query('SELECT ROUND(SUM(DATA_LENGTH + INDEX_LENGTH) / 1048576) AS size
                FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
            $size = (int) ($db->fetchObject($dbRes)->size ?? 0);
            $db->freeResult($dbRes);
            core_Cache::set('core_Health', 'dbSize', $size, 360);
        }

        return (int) $size;
    }


    /**
     * Дали крон работи и кои процеси изостават
     */
    protected function checkCron()
    {
        $recs = array();
        $query = core_Cron::getQuery();
        $query->where("#state != 'stopped'");
        $query->show('systemId,period,timeLimit,state,lastStart,lastDone');
        while ($rec = $query->fetch()) {
            $recs[] = $rec;
        }

        $stat = self::analyzeCron($recs, time());
        $check = self::newCheck(array(
            'lastStartAge' => $stat['lastStartAge'],
            'overdueCnt' => countR($stat['overdue']),
            'overdue' => array_slice($stat['overdue'], 0, 20),
            'stuck' => array_slice($stat['stuck'], 0, 20),
        ));

        if ($stat['lastStartAge'] === null || $stat['lastStartAge'] > 300) {
            self::addProblem($check, 'alert', 'Процесите по разписание не се стартират');
        } elseif ($stat['overdue']) {
            self::addProblem($check, 'warning', 'Изостават процеси по разписание: ' . implode(', ', array_slice($stat['overdue'], 0, 5)));
        }
        if ($stat['stuck']) {
            self::addProblem($check, 'warning', 'Прекъснати или увиснали процеси по разписание: ' . implode(', ', array_slice($stat['stuck'], 0, 5)));
        }

        return $check;
    }


    /**
     * Изоставащи и увиснали процеси по разписание
     *
     * @param stdClass[] $recs
     * @param int        $now  - текущият момент като timestamp
     *
     * @return array - lastStartAge в секунди, overdue и stuck със системни имена
     */
    public static function analyzeCron($recs, $now)
    {
        $last = null;
        $overdue = $stuck = array();
        foreach ($recs as $rec) {
            // Процес, който още не е пускан, може току-що да е добавен
            if (empty($rec->lastStart)) continue;

            $start = strtotime($rec->lastStart);
            $last = max($last ?? 0, $start);

            // Периодът е в минути. Допуска се закъснение от една четвърт, но поне 10 минути
            $period = max(1, (int) $rec->period) * 60;
            if ($now - $start > $period + max(600, $period / 4)) {
                $overdue[] = $rec->systemId;
            }

            $timeLimit = max(60, (int) ($rec->timeLimit ?? 0));
            $isDone = !empty($rec->lastDone) && strtotime($rec->lastDone) >= $start;
            if (!$isDone && $now - $start > $timeLimit + 120) {
                $stuck[] = $rec->systemId;
            }
        }

        return array('lastStartAge' => $last === null ? null : max(0, $now - $last), 'overdue' => $overdue, 'stuck' => $stuck);
    }


    /**
     * Възраст на последния архив, ако вграденото архивиране е включено
     */
    protected function checkBackup()
    {
        if (core_Setup::get('BACKUP_ENABLED') != 'yes') {

            return self::newCheck(array('enabled' => false));
        }

        // Файлът с описанието се записва последен, затова доказва завършен архив
        $last = null;
        foreach ((array) glob(core_Backup::getBackupPath('description.*.json.7z')) as $path) {
            $last = max($last ?? 0, (int) @filemtime($path));
        }

        $age = $last ? time() - $last : null;
        $check = self::newCheck(array('enabled' => true, 'age' => $age));
        $period = max(3600, (int) core_Setup::get('BACKUP_CREATE_FULL_PERIOD'));

        if ($age === null) {
            self::addProblem($check, 'alert', 'Няма нито един завършен архив');
        } elseif ($age > 1.5 * $period) {
            self::addProblem($check, $age > 3 * $period ? 'alert' : 'warning', 'Последният архив е отпреди ' . round($age / 3600) . ' часа');
        }

        return $check;
    }


    /**
     * Свободно място в работните директории
     */
    protected function checkDisk()
    {
        $check = self::newCheck();
        $paths = array('uploads' => defined('EF_UPLOADS_PATH') ? EF_UPLOADS_PATH : null,
            'temp' => defined('EF_TEMP_PATH') ? EF_TEMP_PATH : null,
            'tmp' => sys_get_temp_dir());

        foreach ($paths as $name => $path) {
            if (!$path || !($total = @disk_total_space($path))) continue;

            $free = @disk_free_space($path);
            $percent = round(100 * $free / $total, 1);
            $check['values'][$name] = array('freeMb' => round($free / 1048576), 'freePercent' => $percent);

            if ($percent < 10) {
                self::addProblem($check, $percent < 5 ? 'alert' : 'warning', "Свободни са само {$percent}% от мястото за „{$name}“");
            }
        }

        return $check;
    }


    /**
     * Грешки в системния лог за последния час: само брой и класове, без текста им
     */
    protected function checkErrors()
    {
        $count = 0;
        $classes = array();
        $query = log_System::getQuery();
        $query->where(array("#lastSaved >= '[#1#]'", dt::addSecs(-3600)));
        $query->where("#type IN ('alert', 'err', 'logErr')");
        $query->show('className');
        $query->limit(1000);
        while ($rec = $query->fetch()) {
            $count++;
            $classes[$rec->className] = ($classes[$rec->className] ?? 0) + 1;
        }
        arsort($classes);

        $check = self::newCheck(array('lastHour' => $count, 'classes' => array_slice($classes, 0, 5, true)));
        if ($count >= 20) {
            self::addProblem($check, 'warning', "{$count} грешки в системния лог за последния час");
        }

        return $check;
    }


    /**
     * Отложени писма, които не са тръгнали навреме
     */
    protected function checkMail()
    {
        if (!core_Packs::isInstalled('email')) return null;

        $count = email_SendOnTime::count(array("#state = 'waiting' AND #delaySendOn < '[#1#]'", dt::addSecs(-1800)));
        $check = self::newCheck(array('delayed' => $count));
        if ($count) {
            self::addProblem($check, 'warning', "{$count} отложени писма не са изпратени навреме");
        }

        return $check;
    }


    /**
     * Версии. Разлика между кода и базата значи незавършено обновяване
     */
    protected function checkVersion()
    {
        $code = core_Setup::get('CODE_VERSION');
        $dbVersion = core_Setup::get('LAST_DB_VERSION');
        $check = self::newCheck(array('code' => $code, 'db' => $dbVersion, 'php' => PHP_VERSION));
        if ($code != $dbVersion) {
            self::addProblem($check, 'warning', 'Базата не е обновена до версията на кода');
        }

        return $check;
    }
}
