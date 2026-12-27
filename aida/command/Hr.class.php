<?php


/**
 * Команди за персонала: смените на операторите по работния им график.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Hr
{
    /**
     * Максимален период за една заявка (месечен регистър)
     */
    const MAX_DAYS = 31;


    /**
     * Максимален брой оператори в една заявка
     */
    const MAX_OPERATORS = 50;


    /**
     * Максимален брой кандидати при нееднозначно търсене
     */
    const MAX_CANDIDATES = 10;


    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');

        return array(
            'hr.getShifts' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'hr,planning',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('operators' => array('type' => 'array'), 'center' => $text, 'dateFrom' => $text, 'dateTo' => $text),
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

        return self::getWorkShifts($args);
    }


    /**
     * Смените на операторите по дни от hr_Shifts::getShift()
     */
    protected static function getWorkShifts($params)
    {
        // Като в родните екрани: списъкът на операторите или проверката на смяна
        if (!planning_Hr::haveRightFor('list') && !hr_Shifts::haveRightFor('check')) {

            return aida_Commands::error('forbidden', 'No rights to read operator shifts: the user needs access to Оператори (planning_Hr) or to "Проверка на смяна" in Работни смени.');
        }

        $period = aida_utility_Period::get($params['dateFrom'] ?? null, $params['dateTo'] ?? null, self::MAX_DAYS, true);
        if (isset($period['error'])) {

            return $period;
        }
        list($from, $to) = $period;

        $terms = $params['operators'] ?? array();
        $terms = array_values(array_unique(array_filter(array_map('trim', array_map('strval', array_filter($terms, 'is_scalar'))), 'strlen')));
        $center = trim($params['center'] ?? '');
        if (countR($terms) && $center !== '') {

            return aida_Commands::error('invalid_params', 'Pass operators OR center, not both.');
        }
        if (!countR($terms) && $center === '') {

            return aida_Commands::error('invalid_params', 'Pass operators (codes or names) or center.');
        }

        $found = ($center !== '') ? self::getCenterOperators($center) : self::findOperators($terms);
        if (isset($found['error'])) {

            return $found;
        }

        $res = array('dateFrom' => $from, 'dateTo' => $to);
        if (isset($found['center'])) {
            $res['center'] = $found['center'];
        }
        foreach (array('notFound', 'ambiguous') as $key) {
            if (!empty($found[$key])) {
                $res[$key] = $found[$key];
            }
        }
        if (empty($found['operators'])) {
            $res['operators'] = array();
            if (isset($found['center'])) {
                $res['note'] = 'No active operators are assigned to this center.';
            }

            return $res;
        }

        $shifts = self::getActiveShifts();
        if (empty($shifts)) {

            return aida_Commands::error('unavailable', 'No active shifts in Работни смени (hr_Shifts): the system cannot determine a shift.');
        }
        $res['shifts'] = array_values($shifts);

        $res['operators'] = array();
        $notOwn = false;
        foreach ($found['operators'] as $personId => $hrRec) {
            $row = self::getOperatorShifts($personId, $hrRec, $from, $to, $shifts);
            $notOwn = $notOwn || (isset($row['scheduleSource']) && $row['scheduleSource'] != 'operator');
            $res['operators'][] = $row;
        }
        if ($notOwn) {
            $res['warning'] = 'Operators with scheduleSource center or default have no own schedule on the operator card: their shifts follow a shared schedule and may not match their real brigade.';
        }

        return $res;
    }


    /**
     * Смяната на един оператор за всеки ден от периода
     */
    protected static function getOperatorShifts($personId, $hrRec, $from, $to, $shifts)
    {
        $row = array('operator' => crm_Persons::fetchField($personId, 'name'), 'code' => $hrRec->code ?? null);

        // Графикът се избира от planning_Hr::getSchedule(), тук се определя само откъде идва
        $scheduleId = planning_Hr::getSchedule($personId);
        if (empty($scheduleId)) {
            $row['error'] = 'No working schedule: none on the operator card, none on the center of the active employment contract and no default schedule.';

            return $row;
        }
        $row['schedule'] = hr_Schedules::fetchField($scheduleId, 'name');
        $row['scheduleSource'] = 'default';
        if (isset($hrRec->scheduleId)) {
            $row['scheduleSource'] = 'operator';
        } else {
            $cQuery = hr_EmployeeContracts::getQuery();
            $cQuery->where(array("#personId = '[#1#]' AND #state = 'active'", $personId));
            $cQuery->show('departmentId');
            $contract = $cQuery->fetch();
            $centerId = is_object($contract) ? ($contract->departmentId ?? null) : null;
            $centerRec = $centerId ? planning_Centers::fetch($centerId, 'name,scheduleId') : null;
            if (is_object($centerRec) && ($centerRec->scheduleId ?? null) == $scheduleId) {
                $row['scheduleSource'] = 'center';
                $row['center'] = $centerRec->name ?? null;
            }
        }

        $row['days'] = array();
        for ($date = $from; $date <= $to; $date = dt::addDays(1, $date, false)) {
            $shiftId = hr_Shifts::getShift($date, $personId, $scheduleId);
            $row['days'][] = array('date' => $date, 'shift' => $shiftId ? ($shifts[$shiftId]['name'] ?? hr_Shifts::fetchField($shiftId, 'name')) : null);
        }

        return $row;
    }


    /**
     * Активните смени [id => име, начало, край], както ги ползва hr_Shifts::getShiftByInterval()
     */
    protected static function getActiveShifts()
    {
        $query = hr_Shifts::getQuery();
        $query->where("#state = 'active'");
        $query->show('name,start,duration');
        $query->orderBy('start', 'ASC');
        $shifts = array();
        while ($rec = $query->fetch()) {
            list($h, $m) = explode(':', (string) ($rec->start ?? '')) + array('0', '0');
            $end = ((int) $h * 60 + (int) $m + intdiv((int) ($rec->duration ?? 0), 60)) % 1440;
            $shifts[$rec->id] = array('name' => $rec->name, 'start' => sprintf('%02d:%02d', $h, $m), 'end' => sprintf('%02d:%02d', intdiv($end, 60), $end % 60));
        }

        return $shifts;
    }


    /**
     * Операторите по кодове или имена [personId => запис от planning_Hr]
     */
    protected static function findOperators($terms)
    {
        $operators = $notFound = $ambiguous = array();
        foreach ($terms as $term) {
            $personId = planning_Hr::getPersonIdByCode($term);
            $matches = $personId ? array($personId => planning_Hr::fetch(array("#personId = '[#1#]'", $personId))) : self::findOperatorsByName($term);
            if (countR($matches) == 1) {
                $operators += $matches;
            } elseif (!countR($matches)) {
                $notFound[] = $term;
            } else {
                $candidates = array();
                foreach ($matches as $id => $rec) {
                    $candidates[] = array('operator' => crm_Persons::fetchField($id, 'name'), 'code' => $rec->code ?? null);
                }
                $ambiguous[] = array('search' => $term, 'candidates' => $candidates);
            }
        }

        if (countR($operators) > self::MAX_OPERATORS) {

            return aida_Commands::error('invalid_params', 'Up to ' . self::MAX_OPERATORS . ' operators per call; split the list.');
        }
        if (!countR($operators) && !countR($ambiguous)) {

            return aida_Commands::error('not_found', 'No operator (Оператори) has these codes or names: ' . implode(', ', $notFound) . '.');
        }

        return array('operators' => $operators, 'notFound' => $notFound, 'ambiguous' => $ambiguous);
    }


    /**
     * До десет кандидати, с предимство за точните имена без разлика в регистъра
     */
    protected static function findOperatorsByName($term)
    {
        $query = planning_Hr::getQuery();
        $query->EXT('name', 'crm_Persons', 'externalName=name,externalKey=personId');
        $query->EXT('personState', 'crm_Persons', 'externalName=state,externalKey=personId');
        $query->where("#personState != 'rejected'");
        $query->show('personId,code,scheduleId,name');
        $query->orderBy('name', 'ASC');
        $query->limit(self::MAX_CANDIDATES);

        // Точните имена се търсят преди ограничаването на сходните; съименниците остават нееднозначни.
        $exactQuery = clone $query;
        $exactQuery->where(array("BINARY LOWER(TRIM(#name)) = '[#1#]'", mb_strtolower($term)));
        $matches = array();
        while ($rec = $exactQuery->fetch()) {
            if (!empty($rec->personId)) {
                $matches[$rec->personId] = $rec;
            }
        }
        if (countR($matches)) {

            return $matches;
        }

        foreach (preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->like('name', $word);
        }
        while ($rec = $query->fetch()) {
            if (!empty($rec->personId)) {
                $matches[$rec->personId] = $rec;
            }
        }

        return $matches;
    }


    /**
     * Активните оператори на център на дейност, както ги предлагат формите
     */
    protected static function getCenterOperators($center)
    {
        // Центровете са малко, а името им е с двоично сравнение - търси се без регистър в PHP
        $query = planning_Centers::getQuery();
        $query->where("#state != 'rejected'");
        $query->show('name,folderId');
        $query->orderBy('name', 'ASC');
        $needle = mb_strtolower($center);
        $centers = $names = array();
        while ($rec = $query->fetch()) {
            $name = mb_strtolower(trim((string) ($rec->name ?? '')));
            $names[] = $rec->name;
            if ($name === $needle) {
                $centers = array($rec->id => $rec);
                break;
            }
            if (mb_strpos($name, $needle) !== false) {
                $centers[$rec->id] = $rec;
            }
        }
        if (!countR($centers)) {

            return aida_Commands::error('not_found', "No production center (Центрове на дейност) is named like \"{$center}\".", array('centers' => array_slice($names, 0, 2 * self::MAX_CANDIDATES)));
        }
        if (countR($centers) > 1) {

            return aida_Commands::error('invalid_params', "Several production centers match \"{$center}\"; pass the exact name.", array('candidates' => array_slice(array_values(arr::extractValuesFromArray($centers, 'name')), 0, self::MAX_CANDIDATES)));
        }

        $centerRec = reset($centers);
        $res = array('center' => $centerRec->name, 'operators' => array());

        // Без папка getByFolderId() би върнал всички оператори
        if (empty($centerRec->folderId)) {

            return $res;
        }
        $personIds = array_keys(planning_Hr::getByFolderId($centerRec->folderId));
        if (countR($personIds) > self::MAX_OPERATORS) {

            return aida_Commands::error('invalid_params', "The center {$centerRec->name} has " . countR($personIds) . ' active operators; the limit is ' . self::MAX_OPERATORS . ' per call - pass operators (codes) in groups.');
        }
        foreach ($personIds as $personId) {
            $res['operators'][$personId] = planning_Hr::fetch(array("#personId = '[#1#]'", $personId));
        }

        return $res;
    }
}
