<?php


/**
 * Период от дати, подадени на команда.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Period
{
    /**
     * Проверен период [от, до] в Y-m-d или грешка
     */
    public static function get($from, $to, $maxDays, $defaultToday)
    {
        $from = (string) ($from ?? '');
        if ($from === '' && $defaultToday) {
            $from = dt::today();
        }
        $to = (string) ($to ?? '');
        if ($to === '') {
            $to = $from;
        }
        foreach (array($from, $to) as $date) {
            if (!dt::checkByMask($date, 'Y-m-d') || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {

                return aida_Commands::error('invalid_params', 'dateFrom and dateTo must be dates in the format YYYY-MM-DD.');
            }
        }
        if ($to < $from) {
            list($from, $to) = array($to, $from);
        }
        if (dt::daysBetween($to, $from) + 1 > $maxDays) {

            return aida_Commands::error('invalid_params', "The period is limited to {$maxDays} days; split it into several calls.");
        }

        return array($from, $to);
    }
}
