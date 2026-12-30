<?php

/**
 * Работен график, описан по дни от седмицата: застъпване, почивки, нощни смени, празници и наследяване.
 *
 * Пуска се с: php hr/tests/scheduleRules.php
 *
 * @category  bgerp
 * @package   hr
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */

if (PHP_SAPI !== 'cli') exit("Run from CLI.\n");
error_reporting(E_ALL);
date_default_timezone_set('Europe/Sofia');
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

class core_Detail {}
class type_Set
{
    public static function toArray($set)
    {
        $res = array();
        foreach (explode(',', $set ?? '') as $v) {
            if ($v !== '') $res[$v] = $v;
        }

        return $res;
    }
}
require __DIR__ . '/../ScheduleRules.class.php';

function rule($type, $days = null, $hours = null, $from = null, $to = null)
{
    list($hourFrom, $hourTo) = $hours ? explode('-', $hours) : array(null, null);

    return (object) array('type' => $type, 'days' => $days, 'hourFrom' => $hourFrom, 'hourTo' => $hourTo, 'fromDate' => $from, 'toDate' => $to);
}
function ints($rules, $day, $special = '', $base = array(), $stat = false)
{
    $week = array(1 => 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun');
    $types = array($week[date('N', strtotime($day))], $special);
    $res = array();
    foreach (hr_ScheduleRules::applyRules($rules, $day, $types, $base, $stat) as $int) {
        // Плюсът е за час от следващия ден
        $res[] = implode('-', array_map(function ($ts) use ($day) {
            return (date('Y-m-d', $ts) == $day ? '' : '+') . date('H:i', $ts);
        }, $int));
    }

    return implode(' ', $res);
}
$failed = 0;
function check($name, $real, $expected)
{
    global $failed;
    if ($real !== $expected) {
        $failed++;
        echo "FAIL {$name}: '{$real}' вместо '{$expected}'\n";
    }
}

$week = 'mon,tue,wed,thu,fri';
$rules = array(
    rule('working', $week, '08:30-18:00'),
    rule('working', 'sat', '09:00-14:00'),
    rule('working', $week, '08:00-17:00', '2027-06-01', '2027-08-31'),
    rule('non-working', $week, '12:00-13:00'),
    rule('non-working', 'holiday,non-working'),
    rule('working', null, '08:30-13:00', '2027-12-24', '2027-12-24'),
);
check('Делник', ints($rules, '2027-03-03'), '08:30-12:00 13:00-18:00');
check('Събота', ints($rules, '2027-03-06'), '09:00-14:00');
check('Неделя', ints($rules, '2027-03-07'), '');
check('Първи ден от лятото', ints($rules, '2027-06-01'), '08:00-12:00 13:00-17:00');
check('Последен ден от лятото', ints($rules, '2027-08-31'), '08:00-12:00 13:00-17:00');
check('След лятото', ints($rules, '2027-09-01'), '08:30-12:00 13:00-18:00');
check('Празник в делник', ints($rules, '2027-03-03', 'holiday'), '');
check('Неработен ден', ints($rules, '2027-03-05', 'non-working'), '');
check('Еднократен ред върху празник', ints($rules, '2027-12-24', 'holiday'), '08:30-13:00');
check('Празникът влиза в нормата', ints($rules, '2027-03-03', 'holiday', array(), true), '08:30-12:00 13:00-18:00');

// Подредбата решава
$day = '2027-03-03';
check('Почивка над работа не важи', ints(array(rule('non-working'), rule('working', $week, '09:00-17:00')), $day), '09:00-17:00');
check('Почивка под работа', ints(array(rule('working', $week, '09:00-17:00'), rule('non-working')), $day), '');
check('Отработван ден', ints(array(rule('working', 'workday', '09:00-17:00')), '2027-03-06', 'workday'), '09:00-17:00');

// Краища на почивката
$work = rule('working', null, '09:00-17:00');
check('Почивка в началото', ints(array($work, rule('non-working', null, '08:00-10:00')), $day), '10:00-17:00');
check('Почивка до края', ints(array($work, rule('non-working', null, '16:00-17:00')), $day), '09:00-16:00');
check('Почивка след работа', ints(array($work, rule('non-working', null, '17:00-18:00')), $day), '09:00-17:00');
check('Почивка върху цялата работа', ints(array($work, rule('non-working', null, '09:00-17:00')), $day), '');
check('Две почивки', ints(array($work, rule('non-working', null, '11:00-11:15'), rule('non-working', null, '13:00-14:00')), $day), '09:00-11:00 11:15-13:00 14:00-17:00');

// Полунощ и нощни смени
$night = rule('working', $week, '22:00-06:00');
check('Нощна смяна', ints(array($night), $day), '22:00-+06:00');
check('Почивка след полунощ', ints(array($night, rule('non-working', $week, '02:00-02:30')), '2027-03-05'), '22:00-+02:00 +02:30-+06:00');
check('Почивка през полунощ', ints(array($night, rule('non-working', null, '23:30-00:30')), $day), '22:00-23:30 +00:30-+06:00');
check('До полунощ', ints(array(rule('working', null, '16:00-00:00')), $day), '16:00-23:59');
check('Почивка до полунощ', ints(array(rule('working'), rule('non-working', null, '20:00-00:00')), $day), '00:00-20:00');
check('Цял ден', ints(array(rule('working')), $day), '00:00-23:59');

// Смяна на часовото време: 28.03.2027 и 31.10.2027
check('Лятно часово време', ints(array($work), '2027-03-28'), '09:00-17:00');
check('Зимно часово време', ints(array($work), '2027-10-31'), '09:00-17:00');
check('Нощна при смяна на времето', ints(array(rule('working', null, '22:00-06:00')), '2027-03-27'), '22:00-+06:00');

// Наследяване
$base = array(array(strtotime("{$day} 08:00"), strtotime("{$day} 16:00")));
check('Без ред остава наследеното', ints(array(rule('working', 'sat', '09:00-12:00')), $day, '', $base), '08:00-16:00');
check('Работа заменя наследеното', ints(array(rule('working', null, '10:00-19:00')), $day, '', $base), '10:00-19:00');
check('Почивка вади от наследеното', ints(array(rule('non-working', null, '12:00-13:00')), $day, '', $base), '08:00-12:00 13:00-16:00');

$split = hr_ScheduleRules::splitByDay(array(
    array(strtotime('2027-03-01 22:00'), strtotime('2027-03-02 06:00')),
    array(strtotime('2027-03-03 00:00'), strtotime('2027-03-05 06:00')),
));
check('Делене по дни', implode(',', array_keys($split)), '2027-03-01,2027-03-03,2027-03-04,2027-03-05');
check('Нощната смяна остава цяла', date('d H:i', $split['2027-03-01'][0][1]), '02 06:00');

echo $failed ? "{$failed} failed\n" : "OK\n";
exit($failed ? 1 : 0);
