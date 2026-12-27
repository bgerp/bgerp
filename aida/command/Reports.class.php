<?php


/**
 * Команди за справките: видовете, които потребителят може да създава, и вече създадените. Не изчисляват справки.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Reports
{
    /**
     * Fields read for the candidates of reports.find; the report data blob stays untouched.
     * Driver fields such as listItemsPerPage are not columns: they are unpacked from driverRec on read.
     */
    const FIND_FIELDS = 'id,driverClass,driverRec,title,state,createdBy,createdOn,lastRefreshed,lastRefreshDuration,updateDays,updateTime,folderId,threadId,containerId,sharedUsers,changeFields';


    /**
     * Default and maximum number of reports returned by reports.find
     */
    const FIND_DEFAULT_LIMIT = 10;

    const FIND_MAX_LIMIT = 50;


    /**
     * Default age window of reports.find in days
     */
    const FIND_DEFAULT_MAX_AGE_DAYS = 60;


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
            'reports.getTypes' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('reportClass' => $text),
                ),
            ),
            'reports.find' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('driverClass' => $text, 'maxAgeDays' => $int, 'search' => $text, 'mine' => array('type' => 'boolean'), 'limit' => $int),
                    'required'   => array('driverClass'),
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

        return $command === 'reports.find' ? $this->findReports($args) : $this->getTypes(trim($args['reportClass'] ?? ''));
    }


    /**
     * Видовете справки, достъпни за потребителя. С $class - само той и полетата му, а ако не е достъпен - всички
     *
     * @param string $class
     *
     * @return array
     */
    protected function getTypes($class)
    {
        core_Lg::push('en');
        try {
            $reports = aida_utility_ReportCatalog::available();
            if ($class === '' || !isset($reports[$class])) {

                return array('reports' => array_values($reports));
            }

            return array('reports' => array($reports[$class]), 'definition' => aida_utility_ReportCatalog::getDefinition($class));
        } finally {
            core_Lg::pop();
        }
    }


    /**
     * Existing reports of one driver that the current user may read, newest refresh first.
     *
     * @param array $params
     *
     * @return array
     */
    protected function findReports($params)
    {
        $driverClass = trim((string) ($params['driverClass'] ?? ''));
        if ($driverClass === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $driverClass)) {
            return aida_Commands::error('invalid_params', 'driverClass is required: an exact report driver class from ' . aida_Commands::name('reports.getTypes') . '.');
        }
        $maxAgeDays = $params['maxAgeDays'] ?? null;
        if ($maxAgeDays === null) {
            $maxAgeDays = self::FIND_DEFAULT_MAX_AGE_DAYS;
        }
        if ($maxAgeDays < 0) {
            return aida_Commands::error('invalid_params', 'maxAgeDays must be a non-negative integer; 0 means any age.');
        }
        $search = trim((string) ($params['search'] ?? ''));
        $mine = !empty($params['mine']);
        $limit = min(self::FIND_MAX_LIMIT, max(1, $params['limit'] ?? self::FIND_DEFAULT_LIMIT));

        if (!cls::load($driverClass, true)) {
            return aida_Commands::error('not_found', "Unknown report driver class: {$driverClass}. Use an exact class name from " . aida_Commands::name('reports.getTypes') . '.');
        }
        $classId = $this->driverClassId($driverClass);
        if (!$classId) {
            return aida_Commands::error('not_found', "The report driver {$driverClass} is not registered in this installation.");
        }

        $userId = core_Users::getCurrent();
        $reports = array();
        // Readability is decided per record, so more candidates are fetched than returned.
        foreach ($this->fetchReports($classId, $maxAgeDays, $search, $limit * 3) as $rec) {
            if (!$this->canRead($rec)) {
                continue;
            }
            $isMine = ((int) ($rec->createdBy ?? 0) === (int) $userId);
            if ($mine && !$isMine) {
                continue;
            }
            $reports[] = $this->describe($rec, $isMine);
            if (count($reports) >= $limit) {
                break;
            }
        }

        return array(
            'driverClass' => $driverClass,
            'maxAgeDays'  => $maxAgeDays,
            'count'       => count($reports),
            'reports'     => $reports,
        );
    }


    /**
     * @param string $class
     *
     * @return int|null
     */
    protected function driverClassId($class)
    {
        $id = core_Classes::getId($class, true);

        return $id ? (int) $id : null;
    }


    /**
     * Candidate report records of a driver, without the data blob
     *
     * @param int    $classId
     * @param int    $maxAgeDays  0 - any age
     * @param string $search      Substring of the title
     * @param int    $limit
     *
     * @return array
     */
    protected function fetchReports($classId, $maxAgeDays, $search, $limit)
    {
        $query = cls::get('frame2_Reports')->getQuery();
        $query->where("#driverClass = " . (int) $classId);
        $query->where("#state != 'rejected'");
        if ($maxAgeDays > 0) {
            $since = date('Y-m-d H:i:s', time() - $maxAgeDays * 86400);
            $query->where("(#lastRefreshed >= '{$since}' OR (#lastRefreshed IS NULL AND #createdOn >= '{$since}'))");
        }
        if ($search !== '') {
            $query->where(array("#title LIKE '%[#1#]%'", $search));
        }
        $query->orderBy('lastRefreshed', 'DESC');
        $query->limit((int) $limit);
        $query->show(self::FIND_FIELDS);

        $res = array();
        while ($rec = $query->fetch()) {
            $res[] = $rec;
        }

        return $res;
    }


    /**
     * @param stdClass $rec
     *
     * @return bool
     */
    protected function canRead($rec)
    {
        return (bool) cls::get('frame2_Reports')->haveRightFor('single', $rec);
    }


    /**
     * @param stdClass $rec
     *
     * @return string
     */
    protected function handleOf($rec)
    {
        return '#' . cls::get('frame2_Reports')->getHandle($rec->id);
    }


    /**
     * What the model needs to judge whether a report serves the task
     *
     * @param stdClass $rec
     * @param bool     $isMine
     *
     * @return array
     */
    protected function describe($rec, $isMine)
    {
        $lastRefreshed = !empty($rec->lastRefreshed) ? $rec->lastRefreshed : null;
        $reference = $lastRefreshed ?: ($rec->createdOn ?? null);
        $schedule = trim(str_replace(',', ', ', (string) ($rec->updateDays ?? '')) . ' ' . str_replace(',', ', ', (string) ($rec->updateTime ?? '')));

        return array(
            'docHandle'       => $this->handleOf($rec),
            'title'           => (string) ($rec->title ?? ''),
            'state'           => $rec->state ?? null,
            'mine'            => $isMine,
            'createdBy'       => $this->nickOf($rec->createdBy ?? null),
            'createdOn'       => $rec->createdOn ?? null,
            'lastRefreshed'   => $lastRefreshed,
            'ageDays'         => $reference ? (int) floor(max(0, time() - strtotime($reference)) / 86400) : null,
            'refreshSeconds'  => isset($rec->lastRefreshDuration) ? round((float) $rec->lastRefreshDuration, 1) : null,
            'pageSize'        => isset($rec->listItemsPerPage) ? (int) $rec->listItemsPerPage : null,
            'refreshSchedule' => $schedule !== '' ? $schedule : null,
            'params'          => $this->describeParams($rec),
        );
    }


    /**
     * @param int|null $userId
     *
     * @return string|null
     */
    protected function nickOf($userId)
    {
        if ($userId === null) {
            return null;
        }
        if ((int) $userId < 1) {
            return 'system';
        }
        $nick = core_Users::fetchField($userId, 'nick');

        return $nick ? (string) $nick : (string) $userId;
    }


    /**
     * The saved driver parameters as caption/value pairs
     *
     * @param stdClass $rec
     *
     * @return array  name => ['caption' => ..., 'value' => ...]
     */
    protected function describeParams($rec)
    {
        $mvc = cls::get('frame2_Reports');
        $driver = $mvc->getDriver($rec);
        if (!$driver) {
            return array();
        }

        $params = array();
        foreach (frame2_Reports::getDriverFields($driver, false, true) as $name => $field) {
            $value = $rec->{$name} ?? null;
            if ($value === null || $value === '' || $name === 'showLetterHeadWhenSending') {
                continue;
            }
            $caption = (string) ($field->caption ?? $name);
            if (strpos($caption, '->') !== false) {
                $caption = substr($caption, strrpos($caption, '->') + 2);
            }
            $caption = trim(str_replace('|*', '', $caption));
            $params[$name] = array('caption' => $caption, 'value' => $this->verbalValue($field, $value));
        }

        return $params;
    }


    /**
     * Plain-text value of a driver field, shortened for the model
     *
     * @param object $field
     * @param mixed  $value
     *
     * @return string
     */
    protected function verbalValue($field, $value)
    {
        $type = $field->type ?? null;
        $text = null;
        if (is_object($type) && method_exists($type, 'toVerbal')) {
            try {
                if (class_exists('Mode')) {
                    Mode::push('text', 'plain');
                }
                try {
                    $verbal = $type->toVerbal($value);
                } finally {
                    if (class_exists('Mode')) {
                        Mode::pop('text');
                    }
                }
                if (is_scalar($verbal) || (is_object($verbal) && method_exists($verbal, '__toString'))) {
                    $text = (string) $verbal;
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                $text = null;
            }
        }
        if ($text === null) {
            $text = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
        }
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')));

        $limit = 300;
        $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
        if ($length > $limit) {
            $text = (function_exists('mb_substr') ? mb_substr($text, 0, $limit, 'UTF-8') : substr($text, 0, $limit)) . ' …';
        }
        if (is_object($type) && $type instanceof type_Keylist) {
            $text .= ' (' . count(keylist::toArray($value)) . ' selected)';
        }

        return $text;
    }
}
