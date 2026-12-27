<?php


/** Calendar calculations. Persisted datetimes use the installation timezone. */
class ai_utility_Schedule
{
    public static function validate($rec, $minInterval = 15)
    {
        $errors = array();
        $time = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
        if (!in_array($rec->scheduleType ?? '', array('once', 'interval', 'daily', 'weekly', 'workdays', 'monthly'), true)) $errors['scheduleType'] = 'Изберете вид разписание.';
        if (!in_array($rec->timezone ?? '', DateTimeZone::listIdentifiers(), true)) $errors['timezone'] = 'Невалидна часова зона.';
        if (($rec->scheduleType ?? '') === 'once' && !self::validDate($rec->runAt ?? '')) $errors['runAt'] = 'Въведете дата и час.';
        $maxInterval = 525600;
        if (($rec->scheduleType ?? '') === 'interval' && (!ctype_digit((string) ($rec->intervalMinutes ?? '')) || $rec->intervalMinutes < $minInterval || $rec->intervalMinutes > $maxInterval)) {
            $errors['intervalMinutes'] = sprintf(tr('Интервалът трябва да е между %d и %d минути.'), $minInterval, $maxInterval);
        }
        if (in_array($rec->scheduleType ?? '', array('daily', 'weekly', 'workdays', 'monthly'), true) && !preg_match($time, $rec->timeOfDay ?? '')) $errors['timeOfDay'] = 'Въведете час във формат ЧЧ:ММ.';
        if (($rec->scheduleType ?? '') === 'weekly' && !in_array((string) ($rec->weekday ?? ''), array('1','2','3','4','5','6','7'), true)) $errors['weekday'] = 'Изберете ден от седмицата.';
        if (($rec->scheduleType ?? '') === 'monthly') {
            $monthDay = $rec->monthDay ?? null;
            if ((!is_int($monthDay) && !is_string($monthDay)) || !preg_match('/^(?:[1-9]|[12][0-9]|3[01]|last)$/D', (string) $monthDay)) {
                $errors['monthDay'] = 'Изберете ден от 1 до 31 или последния ден на месеца.';
            }
        }
        if (($rec->scheduleType ?? '') === 'interval') {
            $from = (string) ($rec->activeFrom ?? '');
            $to = (string) ($rec->activeTo ?? '');
            if (($from === '') !== ($to === '')) $errors[$from === '' ? 'activeFrom' : 'activeTo'] = 'Задайте и началото, и края на активните часове.';
            foreach (array('activeFrom' => $from, 'activeTo' => $to) as $field => $value) {
                if ($value !== '' && !preg_match($time, $value)) $errors[$field] = 'Въведете час във формат ЧЧ:ММ.';
            }
            if ($from !== '' && $from === $to) $errors['activeTo'] = 'Началото и краят на активните часове трябва да са различни.';
            if (self::normalizeWeekdays($rec->activeWeekdays ?? null) === false) $errors['activeWeekdays'] = 'Невалидни дни от седмицата.';
            if (self::hasWindow($rec) && !isset($errors['intervalMinutes']) && $rec->intervalMinutes > 1440) $errors['intervalMinutes'] = 'При ограничение по часове или дни интервалът е до 1440 минути.';
        }
        if (!empty($rec->expiresOn) && !self::validDate($rec->expiresOn)) $errors['expiresOn'] = 'Невалиден краен срок.';
        if (!empty($rec->maxRuns) && (!ctype_digit((string) $rec->maxRuns) || $rec->maxRuns < 1)) $errors['maxRuns'] = 'Броят изпълнения трябва да е положително цяло число.';

        return $errors;
    }


    public static function validDate($value)
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) $value);

        return $date && $date->format('Y-m-d H:i:s') === $value;
    }


    /** Days as sorted "1,5" (Monday=1), null for none, false for an invalid value. */
    public static function normalizeWeekdays($value)
    {
        $days = is_array($value) ? $value : explode(',', (string) $value);
        $days = array_unique(array_filter(array_map(function ($day) { return trim((string) $day); }, $days), 'strlen'));
        if (!$days) return null;
        if (array_diff($days, array('1','2','3','4','5','6','7'))) return false;
        sort($days);

        return implode(',', $days);
    }


    public static function hasWindow($rec)
    {
        return !empty($rec->activeFrom) || !empty($rec->activeWeekdays);
    }


    /** Short Bulgarian description of the active hours/days of an interval. */
    public static function describeWindow($rec)
    {
        $parts = array();
        if (!empty($rec->activeFrom)) $parts[] = "от {$rec->activeFrom} до {$rec->activeTo}";
        if (!empty($rec->activeWeekdays)) {
            $names = array(1 => 'пн', 2 => 'вт', 3 => 'ср', 4 => 'чт', 5 => 'пт', 6 => 'сб', 7 => 'нд');
            $parts[] = implode(', ', array_intersect_key($names, array_flip(explode(',', $rec->activeWeekdays))));
        }

        return implode(', ', $parts);
    }


    /** Strictly after $after; an interval stays anchored to its previous planned time. */
    public static function next($rec, $after, $anchor = null)
    {
        $afterTs = strtotime($after);
        if (($rec->scheduleType ?? '') === 'once') {
            $next = $rec->runAt;
            if (strtotime($next) <= $afterTs) return null;
        } elseif ($rec->scheduleType === 'interval' && self::hasWindow($rec)) {
            $next = self::nextInWindow($rec, $afterTs);
        } elseif ($rec->scheduleType === 'interval') {
            $seconds = (int) $rec->intervalMinutes * 60;
            $base = $anchor ? strtotime($anchor) : $afterTs;
            $next = date('Y-m-d H:i:s', $base > $afterTs ? $base : $base + ((int) floor(($afterTs - $base) / $seconds) + 1) * $seconds);
        } else {
            $type = $rec->scheduleType ?? '';
            $zone = new DateTimeZone($rec->timezone ?? '');
            $day = (new DateTimeImmutable('@' . $afterTs))->setTimezone($zone)->setTime(12, 0);
            $monthly = $type === 'monthly';
            if ($monthly) $day = $day->modify('first day of this month');
            $limit = $monthly ? 2 : ($type === 'workdays' ? 366 : 9);
            $next = null;
            for ($i = 0; $i < $limit; $i++, $day = $day->modify($monthly ? '+1 month' : '+1 day')) {
                if ($type === 'weekly' && (int) $day->format('N') !== (int) ($rec->weekday ?? 0)) continue;
                // Общият календар отчита празници и отработвания, без лични отсъствия.
                if ($type === 'workdays' && cal_Calendar::isHoliday($day->format('Y-m-d'))) continue;
                $scheduledDay = $day;
                if ($monthly) {
                    $lastDay = (int) $day->format('t');
                    $monthDay = ($rec->monthDay ?? '') === 'last' ? $lastDay : min((int) ($rec->monthDay ?? 0), $lastDay);
                    $scheduledDay = $day->setDate((int) $day->format('Y'), (int) $day->format('m'), $monthDay);
                }
                $candidate = self::localInstant($scheduledDay, $rec->timeOfDay ?? '', $zone);
                if ($candidate > $afterTs) {
                    $next = date('Y-m-d H:i:s', $candidate);
                    break;
                }
            }
        }
        if ($next && !empty($rec->expiresOn) && $next > $rec->expiresOn) return null;

        return $next;
    }


    /**
     * Each active window restarts the interval at its local start; the end is inclusive.
     * A window crossing midnight (22:00-06:00) belongs to the weekday it starts on.
     */
    protected static function nextInWindow($rec, $afterTs)
    {
        $zone = new DateTimeZone($rec->timezone);
        $seconds = (int) $rec->intervalMinutes * 60;
        $days = !empty($rec->activeWeekdays) ? explode(',', $rec->activeWeekdays) : null;
        $from = !empty($rec->activeFrom) ? $rec->activeFrom : '00:00';
        $day = (new DateTimeImmutable('@' . $afterTs))->setTimezone($zone)->setTime(12, 0)->modify('-1 day');
        for ($i = 0; $i < 9; $i++, $day = $day->modify('+1 day')) {
            if ($days && !in_array($day->format('N'), $days, true)) continue;
            $start = self::localInstant($day, $from, $zone);
            if (empty($rec->activeTo)) {
                $end = self::localInstant($day->modify('+1 day'), '00:00', $zone) - 1;
            } else {
                $end = self::localInstant($rec->activeTo > $from ? $day : $day->modify('+1 day'), $rec->activeTo, $zone);
            }
            if ($end <= $afterTs) continue;
            $candidate = $start > $afterTs ? $start : $start + ((int) floor(($afterTs - $start) / $seconds) + 1) * $seconds;
            if ($candidate <= $end) return date('Y-m-d H:i:s', $candidate);
        }

        return null;
    }


    /** Timestamp of a local HH:MM on the given day in $zone. */
    protected static function localInstant(DateTimeImmutable $day, $time, DateTimeZone $zone)
    {
        $local = $day->format('Y-m-d') . ' ' . $time;
        $candidate = new DateTimeImmutable($local, $zone);
        // A missing DST hour runs at the transition, the first valid local instant.
        if ($candidate->format('Y-m-d H:i') !== $local) {
            foreach ($zone->getTransitions($candidate->getTimestamp() - 7200, $candidate->getTimestamp()) ?: array() as $transition) {
                $instant = (new DateTimeImmutable('@' . $transition['ts']))->setTimezone($zone);
                if ($instant->format('Y-m-d H:i') > $local) $candidate = $instant;
            }
        }

        return $candidate->getTimestamp();
    }
}
