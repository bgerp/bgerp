<?php

/**
 * Проверки на core_Health без база
 *
 * php bgerp/core/tests/health.php
 */
error_reporting(E_ALL);
class core_Mvc {}
require dirname(__DIR__) . '/Health.class.php';

$cnt = 0;
function same($expected, $actual, $label)
{
    global $cnt;
    $cnt++;
    if ($expected !== $actual) {
        echo "ГРЕШКА {$label}: очаква се ", var_export($expected, true), ', получено ', var_export($actual, true), "\n";
        exit(1);
    }
}

// Ключ
$token = str_repeat('a', 24);
same(true, core_Health::isAuthorized($token, $token), 'верен ключ');
same(false, core_Health::isAuthorized($token . 'b', $token), 'грешен ключ');
same(false, core_Health::isAuthorized('', ''), 'празен ключ изключва адреса');
same(false, core_Health::isAuthorized('abc', 'abc'), 'къс ключ');
same(false, core_Health::isAuthorized(null, null), 'липсващ ключ');

// Заявки
$p = function ($command, $state, $time, $user = 'web') { return (object) array('Command' => $command, 'State' => $state, 'Time' => $time, 'User' => $user); };
same(array('waiting' => 3, 'longest' => 40), core_Health::countProcesses(array(
    $p('Query', 'Waiting for table metadata lock', 40), $p('Query', 'Locked', 5), $p('Execute', 'Waiting for table level lock', 1),
    $p('Query', 'User lock', 3), $p('Query', 'System lock', 3), $p('Query', 'Sending data', 9),
    $p('Sleep', '', 9000), $p('Query', 'x', 9000, 'system user'), (object) array('Command' => 'Query', 'State' => null, 'Time' => null),
)), 'заявки');

// Крон
$now = strtotime('2026-12-25 12:00:00');
$c = function ($id, $period, $startAgo, $doneAgo, $limit = 50) use ($now) {
    $d = function ($ago) use ($now) { return $ago === null ? null : date('Y-m-d H:i:s', $now - $ago); };

    return (object) array('systemId' => $id, 'period' => $period, 'timeLimit' => $limit, 'lastStart' => $d($startAgo), 'lastDone' => $d($doneAgo));
};
same(array('lastStartAge' => 30, 'overdue' => array('late', 'daily'), 'stuck' => array('hung')), core_Health::analyzeCron(array(
    $c('fresh', 1, 30, 29), $c('late', 1, 3600, 3599), $c('daily', 1440, 86400 * 2, 86400 * 2 - 5), $c('dailyOk', 1440, 86400 + 600, 86400 + 500),
    $c('new', 5, null, null), $c('hung', 60, 1000, 5000), $c('running', 5, 40, 340),
), $now), 'процеси по разписание');
same(null, core_Health::analyzeCron(array(), $now)['lastStartAge'], 'без процеси');

echo PHP_VERSION, ": {$cnt} проверки, всичко е наред\n";
