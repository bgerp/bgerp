<?php


/**
 * Общото за командите, които търсят: състоянията, списъците от текст и търсенето по думи.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Query
{
    /** Измервания само в процеса, който ги е поискал. Не влизат в отговора на командата. */
    public static $listTrace = null;


    /** Начало на етап от каталога или листа, например преди заявката за редовете. */
    public static function markListStage($stage)
    {
        if (self::$listTrace !== null) self::$listTrace->marks[$stage] ??= hrtime(true);
    }


    /**
     * Състоянието от заявката, проверено срещу позволените
     *
     * @return array array('state' => ...) или array('error' => текст)
     */
    public static function normalizeState($state, $allowedStates, $multiple = false): array
    {
        if (!$multiple) {
            if ($state !== null && !is_string($state)) {
                return array('error' => 'state must be a string or null.');
            }
            $state = trim($state ?? '');
            if ($state !== '' && !array_key_exists($state, $allowedStates)) {
                return array('error' => "Invalid state: '{$state}'. Allowed: " . implode(', ', array_keys($allowedStates)));
            }

            return array('state' => $state === '' ? null : $state);
        }

        $states = self::normalizeTextList($state, 'state');
        if (isset($states['error'])) return $states;
        foreach ($states as $one) {
            if (!array_key_exists($one, $allowedStates)) {
                return array('error' => "Invalid state: '{$one}'. Allowed: " . implode(', ', array_keys($allowedStates)));
            }
        }

        return array('state' => $states ?: null);
    }


    /**
     * Една стойност, списък със запетаи или масив от низове - уникални и без празните
     *
     * @return array списък или array('error' => ...)
     */
    public static function normalizeTextList($value, $name): array
    {
        if ($value === null) return array();
        if (is_string($value)) {
            // Моделите понякога подават масива като JSON стринг: ["#F1", "#F2"]
            $decoded = (substr(ltrim($value), 0, 1) === '[') ? json_decode($value, true) : null;
            $value = is_array($decoded) ? $decoded : explode(',', $value);
        } elseif (!is_array($value) || array_values($value) !== $value) {
            return array('error' => "{$name} must be a string, a comma-separated list or an array of strings.");
        }
        $list = array();
        foreach ($value as $item) {
            if (!is_string($item)) {
                return array('error' => "{$name} must be a string, a comma-separated list or an array of strings.");
            }
            $item = trim($item);
            if ($item !== '') $list[$item] = $item;
        }

        return array_values($list);
    }


    /**
     * Условие "полето е една от стойностите" с екранирани позиционни стойности
     */
    public static function whereFieldIn($query, $field, $values)
    {
        $values = array_values((array) $values);
        if (count($values) === 1) {
            $query->where(array("#{$field} = '[#1#]'", $values[0]));

            return;
        }
        $places = array();
        foreach ($values as $i => $value) {
            $places[] = "'[#" . ($i + 1) . "#]'";
        }
        $query->where(array_merge(array("#{$field} IN (" . implode(', ', $places) . ')'), $values));
    }


    /**
     * Филтър по състояние; без състояние се пропускат оттеглените
     */
    public static function filterState($query, $state)
    {
        // Старите записи без състояние не са оттеглени
        if ($state !== null && $state !== '' && $state !== array()) {
            self::whereFieldIn($query, 'state', $state);
        } else {
            $query->where("(#state != 'rejected' OR #state IS NULL)");
        }
    }


    /**
     * Дали таблицата е голяма - по оценката на базата за нея, а не по видимите записи
     */
    public static function isBigTable($query)
    {
        Mode::push('aiSecretFolderCheck', true);
        try {
            return plg_Search::isBigTable($query);
        } finally {
            Mode::pop('aiSecretFolderCheck');
        }
    }


    /**
     * Търсене по думи. Оценката за размера се взема преди него и без границата за секретни папки, самото търсене - с нея
     */
    public static function applySearch($search, $query, $field = null, $strict = 2, $limit = null)
    {
        self::isBigTable($query);

        return plg_Search::applySearch($search, $query, $field, $strict, $limit);
    }


    /**
     * Общи дати и избираеми колони за инструментите за списъци.
     */
    public static function normalizeListOptions($params, $allowedColumns, $allowedStates = array(), $multipleStates = false)
    {
        $state = self::normalizeState($params['state'] ?? null, $allowedStates, $multipleStates);
        if (isset($state['error'])) return $state;
        $dates = self::normalizeDates($params, 'modifiedFrom', 'modifiedTo');
        if (isset($dates['error'])) return $dates;
        $modifiedFrom = $dates['modifiedFrom'];
        $modifiedTo = $dates['modifiedTo'];

        $additionalColumns = $params['additionalColumns'] ?? array();
        if (!is_array($additionalColumns)) {

            return array('error' => 'additionalColumns must be an array of column names.');
        }
        foreach ($additionalColumns as $column) {
            if (!is_string($column) || !array_key_exists($column, $allowedColumns)) {

                return array('error' => 'Allowed additionalColumns: ' . implode(', ', array_keys($allowedColumns)) . '.');
            }
        }
        $additionalColumns = array_values(array_unique($additionalColumns));

        return array('modifiedFrom' => $modifiedFrom, 'modifiedTo' => $modifiedTo, 'additionalColumns' => $additionalColumns, 'state' => $state['state']);
    }


    /**
     * Период по две дати YYYY-MM-DD включително; началото не е след края (или днес).
     */
    public static function normalizeDates($params, $fromParam, $toParam)
    {
        $dates = array();
        foreach (array($fromParam, $toParam) as $dateParam) {
            $value = $params[$dateParam] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($value === null || $value === '') {
                $dates[$dateParam] = null;
                continue;
            }
            if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
                || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {

                return array('error' => "{$dateParam} must be a valid date in YYYY-MM-DD format.");
            }
            $dates[$dateParam] = $value;
        }
        if ($dates[$fromParam] !== null && $dates[$fromParam] > ($dates[$toParam] ?? dt::now(false))) {

            return array('error' => "{$fromParam} must not be after {$toParam} (or today when {$toParam} is omitted).");
        }

        return $dates;
    }


    /**
     * Чете от репликата, ако има. С $seconds заявката се прекъсва след толкова секунди; без него
     * таван или няма, или вече е сложен на връзката
     *
     * @throws aida_exception_Timeout
     */
    public static function readOnReplica($query, $read = null, $seconds = null)
    {
        $mvc = $query->mvc;
        $read = $read ?? array($query, 'select');
        if ($seconds) {

            return $mvc->callOnReplica(function () use ($mvc, $read, $seconds) {
                return self::withTimeLimit($mvc->db, $read, $seconds);
            });
        }
        try {
            return $mvc->callOnReplica($read);
        } catch (core_exception_Db $e) {
            $code = aida_utility_Handles::getTimeoutCode($e);
            if ($code !== null) throw new aida_exception_Timeout($e->getMessage(), (int) $code, $e);
            throw $e;
        }
    }


    /**
     * Изпълнява заявките с таван на времето за сесията на връзката
     *
     * @param core_Db  $db
     * @param callable $callback
     * @param int      $seconds
     * @param bool     $useElapsedTime грешка близо до тавана се брои за прекъсване и без код от базата
     *
     * @throws aida_exception_Timeout
     */
    public static function withTimeLimit($db, $callback, $seconds, $useElapsedTime = false)
    {
        $seconds = max(1, (int) $seconds);
        $version = self::fetchValue($db, 'SELECT VERSION()');
        $isMaria = stripos((string) $version, 'mariadb') !== false;
        $var = $isMaria ? 'max_statement_time' : 'max_execution_time';
        $old = self::fetchValue($db, "SELECT @@SESSION.{$var}");
        if (!is_numeric($old)) throw new RuntimeException("Could not read the session limit {$var}.");
        $limit = $isMaria ? $seconds : $seconds * 1000;
        $changeLimit = $old <= 0 || $old > $limit;
        if ($changeLimit) $db->query("SET SESSION {$var} = {$limit}");

        $start = microtime(true);
        try {
            return call_user_func($callback);
        } catch (aida_exception_Timeout $e) {
            throw $e;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $code = aida_utility_Handles::getTimeoutCode($e);
            if ($code !== null || ($useElapsedTime && $e->getCode() !== 1040 && (microtime(true) - $start) >= $seconds * 0.9)) {
                throw new aida_exception_Timeout($e->getMessage(), (int) $code, $e);
            }
            throw $e;
        } finally {
            if ($changeLimit) {
                $db->query("SET SESSION {$var} = " . (0 + $old));
            }
        }
    }


    /**
     * Една стойност от служебна заявка
     */
    protected static function fetchValue($db, $sql)
    {
        $res = $db->query($sql);
        $row = ($res === false || $res === null) ? null : $db->fetchArray($res);

        return is_array($row) ? reset($row) : null;
    }


    /** Physical scope size chooses a search strategy; it is never returned as a result count. */
    public static function isSmallScope($mvc, $condition, $limit)
    {
        return core_Cache::remember(__METHOD__, array($mvc, $condition, $limit), function () use ($mvc, $condition, $limit) {
            Mode::push('aiSecretFolderCheck', true);
            try {
                return cls::get($mvc)->count($condition, $limit + 1) <= $limit;
            } finally {
                Mode::pop('aiSecretFolderCheck');
            }
        }, array($mvc), 24 * 60);
    }
}
