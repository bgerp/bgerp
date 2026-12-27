<?php


/**
 * Команди за работните и почивните дни от календара и за прогнозата за времето.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Calendar
{
    /**
     * Максимален период за една заявка към календара
     */
    const MAX_DAYS = 92;


    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');

        return array(
            'calendar.getDays' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('countries' => array('type' => 'array'), 'dateFrom' => $text, 'dateTo' => $text,
                        'isoYear' => $int, 'isoWeek' => $int, 'observances' => array('type' => 'boolean')),
                    'required'   => array('countries'),
                ),
            ),
            'calendar.getWeather' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'visualcrossing',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('place' => $text, 'dateFrom' => $text, 'dateTo' => $text),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context
     *
     * @return array
     */
    public function run($command, $args, $context)
    {

        return $command === 'calendar.getWeather' ? self::getWeather($args) : self::getCalendarDays($args);
    }


    /**
     * Дните по държави от cal_Calendar::getDayStatus()
     */
    protected static function getCalendarDays($params)
    {
        $period = self::getCalendarPeriod($params);
        if (isset($period['error'])) {

            return $period;
        }
        list($from, $to) = $period;

        $countries = $params['countries'] ?? array();
        $res = array('dateFrom' => $from, 'dateTo' => $to, 'countries' => array());
        $res['days'] = array();
        for ($date = $from; $date <= $to; $date = dt::addDays(1, $date, false)) {
            $res['days'][] = self::getDateInfo($date);
        }
        foreach (array_unique(array_filter(array_map('trim', array_map('strval', array_filter($countries, 'is_scalar'))))) as $country) {
            $countryId = drdata_Countries::getIdByName($country);
            if (!$countryId || !drdata_Countries::fetchField($countryId, 'letterCode2')) {
                $res['countries'][] = array('country' => $country, 'error' => 'Unknown country; pass an ISO 3166-1 alpha-2 code such as DE.');
                continue;
            }

            $res['countries'][] = self::getCountryDays($countryId, $from, $to, !empty($params['observances']));
        }

        if (empty($res['countries'])) {

            return aida_Commands::error('invalid_params', 'Pass at least one country.');
        }

        return $res;
    }


    /**
     * Приема период с дати или точно съществуваща ISO седмица.
     */
    protected static function getCalendarPeriod($params)
    {
        $from = $params['dateFrom'] ?? null;
        $to = $params['dateTo'] ?? null;
        if (isset($params['isoYear']) || isset($params['isoWeek'])) {
            if (($from !== null && $from !== '') || ($to !== null && $to !== '')) {

                return aida_Commands::error('invalid_params', 'Pass dateFrom/dateTo OR isoYear/isoWeek, not both.');
            }
            $values = array();
            foreach (array('isoYear' => 9999, 'isoWeek' => 53) as $field => $max) {
                $value = $params[$field] ?? null;
                $value = (is_int($value) || is_string($value)) ? filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1, 'max_range' => $max))) : false;
                if ($value === false) {

                    return aida_Commands::error('invalid_params', 'Pass both isoYear (1-9999) and isoWeek (1-53) as integers.');
                }
                $values[$field] = $value;
            }
            $monday = (new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC')))->setISODate($values['isoYear'], $values['isoWeek'], 1);
            if ((int) $monday->format('o') !== $values['isoYear'] || (int) $monday->format('W') !== $values['isoWeek']) {

                return aida_Commands::error('invalid_params', 'This ISO week does not exist in the specified ISO year.');
            }
            $from = $monday->format('Y-m-d');
            $to = $monday->modify('+6 days')->format('Y-m-d');
        }

        return aida_utility_Period::get($from, $to, self::MAX_DAYS, false);
    }


    /**
     * Календарни характеристики; първата седмица на месеца съдържа първо число.
     */
    protected static function getDateInfo($date)
    {
        // Датите нямат часова зона; UTC избягва преходите към лятно часово време.
        $day = new DateTimeImmutable($date, new DateTimeZone('UTC'));
        $weekday = (int) $day->format('N');
        $monthStart = $day->modify('first day of this month');
        $weekStart = $day->modify('-' . ($weekday - 1) . ' days');

        return array(
            'date' => $date,
            'weekday' => $day->format('l'),
            'weekdayNumber' => $weekday,
            'isoYear' => (int) $day->format('o'),
            'isoWeek' => (int) $day->format('W'),
            'weekOfMonth' => intdiv((int) $day->format('j') + (int) $monthStart->format('N') - 2, 7) + 1,
            'weekStart' => $weekStart->format('Y-m-d'),
            'weekEnd' => $weekStart->modify('+6 days')->format('Y-m-d'),
        );
    }


    /**
     * Работните и почивните дни на една държава от cal_Calendar::getDayStatus()
     *
     * @param int    $countryId   - id от drdata_Countries
     * @param string $from        - Y-m-d
     * @param string $to          - Y-m-d
     * @param bool   $observances - и църковните/международните дни с имениците (само за България)
     *
     * @return array
     */
    public static function getCountryDays($countryId, $from, $to, $observances = false)
    {
        $code = drdata_Countries::fetchField($countryId, 'letterCode2');
        $res = array('country' => $code, 'countryName' => drdata_Countries::getTitleById($countryId, false), 'workingDays' => 0, 'nonWorkingDays' => array());
        for ($date = $from; $date <= $to; $date = dt::addDays(1, $date, false)) {
            $status = cal_Calendar::getDayStatus($date, $code);
            $title = $status->title ?? $status->stitle ?? null;
            $day = array_filter(array('date' => $date, 'weekday' => date('l', strtotime($date)), 'reason' => $status->specialDay ?? '', 'name' => $title));
            if (!empty($status->isHoliday)) {
                $res['nonWorkingDays'][] = $day;
            } else {
                $res['workingDays']++;
                if (($status->specialDay ?? '') == 'workday') {
                    $res['specialWorkingDays'][] = $day;
                }
            }
        }

        // Чуждите държави имат отделни национални дни, а не пълен календар на празниците.
        // getDayStatus() приема всеки друг делничен ден за работен, което не е потвърждение.
        $res['source'] = 'Installed bgERP calendar';
        if ($code != 'BG') {
            $res['coverage'] = 'partial';
            $res['calendarWorkingDays'] = $res['workingDays'];
            $res['workingDays'] = null;
            $res['warning'] = 'Foreign holidays are incomplete. calendarWorkingDays counts weekdays without a registered holiday, not confirmed working days. Weekend entries assume Saturday/Sunday. Verify the local calendar before confirming a working date, deadline or working-day count.';
        }
        if ($code != 'BG' || !$observances) {

            return $res;
        }

        // Имениците са в cal_Holidays, а id-то е в url-а на събитието
        $query = cal_Calendar::getQuery();
        $query->where(array("#time >= '[#1#]' AND #time <= '[#2#]'", "{$from} 00:00:00", "{$to} 23:59:59"));
        $query->where("#key LIKE 'HOLIDAY-%'");
        $query->in('type', array('orthodox', 'international', 'BG'));
        $query->show('time,type,title,url');
        while ($rec = $query->fetch()) {
            // Тип BG са национални дни, които не са почивни (1 ноември); заглавието е „България: ...“
            $name = ($rec->type ?? '') == 'BG' ? preg_replace('/^[^:]+:\s*/u', '', $rec->title ?? '') : ($rec->title ?? '');
            $day = array('date' => substr($rec->time ?? '', 0, 10), 'name' => trim($name));
            if (preg_match('/cal_Holidays\/single\/(\d+)/i', $rec->url ?? '', $m)) {
                $nameDays = trim(preg_replace('/\s+/u', ' ', (string) cal_Holidays::fetchField($m[1], 'nameday')));
                if ($nameDays !== '') {
                    $day['nameDays'] = $nameDays;
                }
            }
            $res['observances'][] = $day;
        }

        return $res;
    }


    /**
     * Прогнозата по дни от visualcrossing_Forecasts::getForecast()
     */
    protected static function getWeather($params)
    {
        $period = aida_utility_Period::get($params['dateFrom'] ?? null, $params['dateTo'] ?? null, 16, true);
        if (isset($period['error'])) {

            return $period;
        }
        list($from, $to) = $period;
        $place = trim((string) ($params['place'] ?? ''));

        $days = array();
        for ($date = $from; $date <= $to; $date = dt::addDays(1, $date, false)) {
            $rec = visualcrossing_Forecasts::getForecast($date, '', $place === '' ? null : $place);
            if (!$rec) {
                continue;
            }
            $place = $rec->location;
            $days[] = array('date' => $date, 'minC' => $rec->low, 'maxC' => $rec->high, 'humidity' => round($rec->rh * 100), 'windKmh' => $rec->wind, 'precipitationMm' => $rec->precip, 'conditions' => $rec->icon);
        }

        if (empty($days)) {
            $query = visualcrossing_Forecasts::getQuery();
            $query->where(array("#date >= '[#1#]'", $from));
            $query->groupBy('location');
            $query->show('location');
            $places = array();
            while ($rec = $query->fetch()) {
                $places[] = $rec->location;
            }

            return aida_Commands::error('not_found', 'No forecast for this place and period in the system.', array('trackedPlaces' => $places));
        }

        return array('place' => $place, 'days' => $days);
    }
}
