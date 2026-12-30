<?php


/**
 * Справки за сензорите, автоматизациите и измерванията им, пускане на бутон и смяна на записването
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Sensors
{
    /** Съвпадения с описания на страница */
    const FIND_LIMIT = 25;

    /** Най-много измервания или интервали на страница */
    const HISTORY_LIMIT = 500;


    /**
     * @param string $operation частта от името на командата след точката
     * @param array  $params
     *
     * @return array данните или error и reason
     */
    public static function run($operation, $params)
    {
        switch ($operation) {
            case 'getInventory': return (new aida_utility_SensorAudit())->review('inventory', $params);
            case 'getDependencies': return (new aida_utility_SensorAudit())->review('dependencies', $params);
            case 'diagnose': return (new aida_utility_SensorAudit())->review('diagnose', $params);
            case 'listScripts': return self::scripts(false, $params);
            case 'getScript': return self::scripts(true, $params);
            case 'find': return self::findSensors($params);
            case 'getMeterReadings': return self::meterReadings($params);
            case 'pressButton':
                if (!self::positiveInt($params['scriptId']) || !self::positiveInt($params['rowId']) || !is_string($params['buttonVersion']) || $params['buttonVersion'] === '') {
                    return self::invalid('Copy scriptId, rowId and buttonVersion from the selected button in ' . aida_Commands::name('sensors.getScript') . '.');
                }
                if (!method_exists('sens2_script_Actions', 'runButton')) {
                    return array('reason' => 'unavailable', 'error' => 'Update sens2 to support manual buttons.');
                }

                // sens2 сравнява целия отпечатък
                $row = sens2_script_Actions::fetch((int) $params['rowId'], '*', false);
                $full = $row ? sens2_script_Actions::buttonVersion($row) : '';
                $version = aida_utility_ShortCode::matches(aida_utility_ShortCode::format($full), $params['buttonVersion']) ? $full : $params['buttonVersion'];

                return sens2_script_Actions::runButton($params['scriptId'], $params['rowId'], $version);
            case 'setLogging':
                if (!self::positiveInt($params['indicatorId']) || !self::positiveInt($params['minutes']) || $params['minutes'] > intdiv(2147483647, 60)) {
                    return self::invalid('Use a positive indicatorId and whole minutes within the supported seconds range.');
                }

                return aida_utility_SensorLogging::change($params['indicatorId'], $params['minutes']);
        }
        try {
            return self::getHistory($params);
        } catch (aida_exception_Timeout $e) {
            return array('error' => aida_Commands::name('sensors.getHistory') . ' timed out aggregating measurements. Use a shorter interval.',
                'reason' => 'timeout', 'code' => $e->getCode());
        }
    }


    /**
     * Невалиден филтър не бива да се тълкува като липса на ограничение.
     *
     * @param string $message
     * @return array
     */
    private static function invalid($message)
    {
        return array('error' => $message, 'reason' => 'invalid_parameters');
    }


    /**
     * Проверява идентификатори и лимити преди преобразуването им в цели числа.
     *
     * @param mixed $value
     * @return bool
     */
    private static function positiveInt($value)
    {
        return (is_int($value) || is_string($value)) && filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) !== false;
    }


    /**
     * Връща достъпните автоматизации по име или един блок с детайлите му по ID.
     */
    private static function scripts($single, $params)
    {
        $id = $params['scriptId'] ?? null;
        $text = $params['query'] ?? '';
        if ($single && !self::positiveInt($id)) return self::invalid('scriptId must be a positive integer.');
        if (!is_string($text) || mb_strlen($text) > 256) return self::invalid('query must be text of up to 256 characters.');
        $text = trim($text);
        $details = array('variables' => 'sens2_script_DefinedVars', 'actions' => 'sens2_script_Actions');
        foreach (array_merge(array('sens2_Scripts'), $single ? $details : array()) as $class) {
            if (!$class::haveRightFor('list')) {
                return array('error' => "No list rights for {$class}.", 'reason' => 'no_rights');
            }
        }

        $query = sens2_Scripts::getQuery();
        if ($single) $query->where('#id = ' . (int) $id);
        $query->orderBy('#order', 'ASC');
        $items = array();
        while ($rec = $query->fetch()) {
            if (!sens2_Scripts::haveRightFor('single', $rec)) {
                if ($single) return array('error' => 'No access to this block.', 'reason' => 'no_rights');
                continue;
            }
            if ($text !== '' && mb_stripos($rec->name ?? '', $text) === false) continue;
            $block = array('scriptId' => (int) $rec->id, 'name' => $rec->name, 'order' => $rec->order,
                'state' => $rec->state, 'period' => $rec->period, 'offset' => $rec->offset, 'lastRun' => $rec->lastRun);
            if (!$single) {
                $items[] = $block;
                continue;
            }
            $block['expectedVersion'] = aida_utility_RecordAccess::getVersion($rec);
            foreach ($details as $key => $class) {
                $rows = $class::getQuery();
                $rows->where('#scriptId = ' . (int) $rec->id);
                $rows->orderBy($key === 'actions' ? '#order' : '#name', 'ASC');
                $block[$key] = array();
                while ($row = $rows->fetch()) {
                    if (!$class::haveRightFor('single', $row)) {
                        return array('error' => "Cannot read all {$key} of block {$id}.", 'reason' => 'no_rights');
                    }
                    $item = array('detail' => array('type' => $class, 'id' => (int) $row->id),
                        'expectedVersion' => aida_utility_RecordAccess::getVersion($row));
                    $fields = $key === 'actions' ? array('order', 'state', 'comment', 'data') : array('name', 'scope', 'value');
                    foreach ($fields as $field) $item[$field] = $row->{$field} ?? null;
                    if ($key === 'actions') {
                        $item['actionId'] = $row->action;
                        $item['action'] = core_Classes::getName($row->action);
                        $label = sens2_script_Actions::extractButton($row->data->cond ?? '');
                        if ($label && trim($label) !== '' && method_exists('sens2_script_Actions', 'runButton')) {
                            $item['buttonLabel'] = $label;
                            $item['button'] = array('scriptId' => (int) $rec->id, 'rowId' => (int) $row->id,
                                'buttonVersion' => aida_utility_ShortCode::format(sens2_script_Actions::buttonVersion($row)));
                        }
                    }
                    $block[$key][] = $item;
                }
            }

            return $block;
        }

        return $single ? array('error' => "No block with scriptId {$id}.", 'reason' => 'missing_record') : array('items' => $items);
    }


    /** Описанието на контролера, ако потребителят го вижда */
    private static function controllerContext($ctrl)
    {
        $description = $ctrl->description ?? '';

        return trim($description) === '' || !sens2_Controllers::haveRightFor('single', $ctrl) ? array() : array('description' => $description);
    }


    /**
     * Четем само записаните данни. Откриването на портове от драйвера може да се обърне към устройство.
     *
     * @param array $params
     * @return array Страница с резултати и общите им описания без повторения
     */
    private static function findSensors($params)
    {
        $scope = $params['scope'] ?? 'indicators';
        $models = array('indicators' => 'sens2_Indicators', 'controllers' => 'sens2_Controllers', 'drivers' => 'sens2_DriverDescriptions');
        if (!is_string($scope) || !isset($models[$scope])) return self::invalid('scope must be indicators, controllers or drivers.');
        $controllerId = $params['controllerId'] ?? null;
        if ($controllerId !== null && ($scope === 'drivers' || !self::positiveInt($controllerId))) {
            return self::invalid('controllerId must be a positive integer for indicators or controllers.');
        }
        $indicatorId = $params['indicatorId'] ?? null;
        if ($indicatorId !== null && ($scope !== 'indicators' || !self::positiveInt($indicatorId))) {
            return self::invalid('indicatorId requires scope indicators and a positive integer.');
        }
        $availability = $params['availability'] ?? null;
        if ($availability !== null && ($scope !== 'drivers' || !in_array($availability, array('installed', 'available', 'missing'), true))) {
            return self::invalid('availability requires scope drivers and must be installed, available or missing.');
        }
        $class = $models[$scope];
        if (!$class::haveRightFor('list')) {
            return array('error' => "No rights to list {$scope}.", 'reason' => 'no_rights');
        }

        $text = $params['query'] ?? '';
        if (!is_string($text) || mb_strlen($text) > 256) return self::invalid('query must be text of up to 256 characters.');
        if (isset($params['afterId']) && !self::positiveInt($params['afterId'])) return self::invalid('afterId must be a positive integer.');
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        // Правата за четене допускат и потребители с достъп само до показанията и историята.
        $showControllers = $scope === 'controllers' || ($scope === 'indicators' && sens2_Controllers::haveRightFor('list'));
        $showDrivers = $scope === 'drivers' || ($showControllers && sens2_DriverDescriptions::haveRightFor('list'));
        $titles = $showDrivers ? sens2_DriverDescriptions::getRegisteredDrivers() : array();
        $drivers = array();
        if ($showDrivers && $scope !== 'drivers') {
            $query = sens2_DriverDescriptions::getQuery();
            $query->show('driver,description,notes');
            while ($rec = $query->fetch()) {
                $drivers[$rec->driver ?? ''] = $rec;
            }
        }

        $controllers = array();
        $query = $class::getQuery();
        if ($controllerId !== null) $query->where(($scope === 'controllers' ? '#id' : '#controllerId') . ' = ' . (int) $controllerId);
        if ($scope === 'indicators') {
            // Еднократно за имената на портовете. Самата конфигурация не влиза в резултата.
            $fields = $showControllers ? 'name,driver,config,description,state' : 'name,config';
            $settings = array();
            if ($indicatorId !== null) $query->where('#id = ' . (int) $indicatorId);
            $filter = "#state = 'active'" . ($controllerId !== null ? ' AND #id = ' . (int) $controllerId : '');
            $controllers = sens2_Controllers::getQuery()->fetchAll($filter, $fields);
            $query->where("#state = 'active'");
            $query->show('controllerId,name,port,description,uom,value,lastValue,lastUpdate,error,state,format');
        } elseif ($scope === 'controllers') {
            $query->show('driver,description,name,state');
        } else {
            $query->show('driver,description,notes');
            if ($availability !== null) sens2_DriverDescriptions::filterByAvailability($query, $availability);
        }

        $query->orderBy('id', 'ASC');
        if (isset($params['afterId'])) $query->where(array("#id > [#1#]", (int) $params['afterId']));
        if (!$words && $scope !== 'indicators') $query->limit(self::FIND_LIMIT + 1);
        $result = array('items' => array(), 'hasMore' => false);
        $lastId = null;
        while ($rec = $query->fetch()) {
            $ctrl = $rec;
            if ($scope === 'indicators') {
                if (!sens2_Indicators::haveRightFor('single', $rec)) continue;
                $ctrl = $controllers[$rec->controllerId ?? 0] ?? null;
                if (!$ctrl) continue;
            }
            $controller = array();
            if ($scope === 'drivers') {
                $driver = $rec->driver ?? '';
                $driverRec = $rec;
            } else {
                $driver = $showControllers ? core_Classes::getName((int) ($ctrl->driver ?? 0)) : '';
                $driverRec = $drivers[$driver] ?? null;
                $controller = array('controller' => $ctrl->name ?? '', 'state' => $ctrl->state ?? '', 'description' => $ctrl->description ?? '');
            }
            $info = array('title' => $titles[$driver] ?? $driver, 'description' => $driverRec->description ?? '', 'notes' => $driverRec->notes ?? '');
            if ($scope === 'drivers') {
                $item = array('driver' => $driver, 'availability' => sens2_DriverDescriptions::getAvailability($driver)) + $info;
            } elseif ($scope === 'controllers') {
                if (!sens2_Controllers::haveRightFor('single', $ctrl)) continue;
                $item = array('driver' => $driver, 'controllerId' => (int) $ctrl->id) + $controller;
            } else {
                $item = array(
                    'indicatorId' => (int) ($rec->id ?? 0), 'name' => sens2_Indicators::getRecTitle($rec, false, $ctrl),
                    'controller' => $controller['controller'], 'port' => $rec->port ?? '', 'description' => $rec->description ?? '',
                    'unit' => $rec->uom ?? '', 'value' => isset($rec->value) ? (float) $rec->value : null,
                    'lastValue' => $rec->lastValue ?? null, 'lastUpdate' => $rec->lastUpdate ?? null,
                    'hasError' => strlen($rec->error ?? '') > 0, 'state' => $rec->state ?? '',
                );
            }

            if ($words) {
                $haystack = implode(' ', array_merge(array_values($info), array_values($controller),
                    array($driver, $item['name'] ?? '', $item['port'] ?? '', $item['description'] ?? '', $item['unit'] ?? '')));
                foreach ($words as $word) {
                    if (mb_stripos($haystack, $word) === false) continue 2;
                }
            }
            if (count($result['items']) === self::FIND_LIMIT) {
                $result['hasMore'] = true;
                $result['nextAfterId'] = $lastId;
                break;
            }

            if ($scope === 'indicators') {
                if ($showControllers) {
                    $item['controllerId'] = (int) $rec->controllerId;
                    if (sens2_Controllers::haveRightFor('single', $ctrl)) {
                        $settings[$ctrl->id] ??= aida_utility_SensorLogging::inputs($ctrl);
                        $input = $settings[$ctrl->id][$rec->port] ?? null;
                        if ($input) $item['logMinutes'] = (int) abs(round(($input->logPeriod ?? 0) / 60));
                    }
                    if (!isset($result['controllers'][$item['controller']])) {
                        $result['controllers'][$item['controller']] = array('driver' => $driver) + self::controllerContext($ctrl);
                    }
                }
                foreach (type_Table::toArray($rec->format ?? null) as $rule) {
                    $item['format'][] = array('condition' => $rule->cond ?? '', 'value' => $rule->value ?? null,
                        'label' => $rule->statusText ?? '', 'status' => $rule->statusType ?? '');
                }
            }
            if ($scope === 'controllers') {
                unset($item['description']);
                $item += self::controllerContext($ctrl);
                if ($controllerId !== null) {
                    foreach (array('inputs', 'outputs') as $kind) {
                        $item[$kind] = array();
                        foreach (sens2_Controllers::getActivePorts($ctrl->id, $kind) as $port => $info) {
                            $item[$kind][] = array('port' => $port, 'target' => $info->title, 'unit' => $info->uom);
                        }
                    }
                }
            }
            if ($scope !== 'drivers' && $showDrivers && $driver) $result['drivers'][$driver] = $info;
            $result['items'][] = $item;
            $lastId = (int) ($rec->id ?? 0);
        }

        return $result;
    }


    /**
     * Датите са в часовата зона на записите в bgERP.
     *
     * @param mixed $value
     * @param bool $end Краят на деня при дата без час
     * @return string|null
     */
    private static function dateTime($value, $end = false)
    {
        if (!is_string($value)) return null;
        if (strlen($value) === 10) $value .= $end ? ' 23:59:59' : ' 00:00:00';
        if (!preg_match('/^[1-9]\d{3}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $value)) return null;
        $date = DateTime::createFromFormat('Y-m-d H:i:s', $value);

        return $date && $date->format('Y-m-d H:i:s') === $value ? $value : null;
    }


    /**
     * Ограничава историята по индикатор, период и позиция на последния върнат запис.
     *
     * @param array $params
     * @return array
     */
    private static function getHistory($params, $compact = false)
    {
        if (!sens2_Indicators::haveRightFor('list') || !sens2_DataLogs::haveRightFor('list')) {
            return array('error' => 'No rights to read sensor measurements.', 'reason' => 'no_rights');
        }
        if (!self::positiveInt($params['indicatorId'] ?? null)) return self::invalid('indicatorId must be a positive integer.');
        $id = (int) $params['indicatorId'];
        $limit = $params['limit'] ?? 100;
        if (!self::positiveInt($limit) || $limit > self::HISTORY_LIMIT) return self::invalid('limit must be between 1 and ' . self::HISTORY_LIMIT . '.');
        $mode = $params['mode'] ?? 'values';
        $group = $params['groupBy'] ?? 'none';
        if (!in_array($mode, array('values', 'summary'), true)) return self::invalid('mode must be values or summary.');
        if (!in_array($group, array('none', 'hour', 'day'), true)) return self::invalid('groupBy must be none, hour or day.');

        $before = $params['before'] ?? null;
        $asOf = null;
        if ($before !== null) {
            if (!is_string($before) || ($mode === 'summary' && $group === 'none')) return self::invalid('Unexpected before cursor.');
            // При относителен период пазим момента на първата страница. Старите курсори нямат тази част.
            list($before, $asOf) = explode('@', $before, 2) + array(1 => null);
            if ($asOf !== null && (strlen($asOf) !== 19 || !self::dateTime($asOf))) return self::invalid('Invalid nextBefore period timestamp.');
        }

        $from = $to = null;
        $period = $params['period'] ?? null;
        if (isset($params['lastMinutes'])) {
            $minutes = $params['lastMinutes'];
            if ($period !== null || isset($params['from']) || isset($params['to']) || !self::positiveInt($minutes) || $minutes > intdiv(2147483647, 60)) {
                return self::invalid('Use positive lastMinutes alone, without period or from/to.');
            }
            $asOf = $asOf ?? dt::now();
            $to = $asOf;
            $from = dt::timestamp2Mysql(dt::mysql2timestamp($to) - 60 * (int) $minutes);
        } elseif (isset($params['from']) || isset($params['to'])) {
            if ($period !== null) return self::invalid('Choose period or from and to.');
            $from = self::dateTime($params['from'] ?? null);
            $to = self::dateTime($params['to'] ?? null, true);
            if (!$from || !$to || $from > $to) return self::invalid('Use from <= to, both YYYY-MM-DD or YYYY-MM-DD HH:MM:SS.');
        } elseif ($period !== null || $mode === 'summary' || $group !== 'none') {
            $period = $period ?? 'today';
            $asOf = $asOf ?? dt::now();
            if ($period === 'today' || $period === 'yesterday') {
                $day = dt::addDays($period === 'today' ? 0 : -1, $asOf, false);
                $from = $day . ' 00:00:00';
                $to = $day . ' 23:59:59';
            } elseif ($period === 'last24h' || $period === 'last7days') {
                $from = dt::timestamp2Mysql(dt::mysql2timestamp($asOf) - ($period === 'last24h' ? 86400 : 604800));
                $to = $asOf;
            } else {
                return self::invalid('period must be today, yesterday, last24h or last7days.');
            }
        }

        // Изрично избраните полета пропускат isOutput, което извиква драйвера.
        $rec = sens2_Indicators::fetch($id, 'name,controllerId,port,uom,state');
        if (!$rec || ($rec->state ?? '') !== 'active') {
            return array('error' => "No active indicator with indicatorId {$id}.", 'reason' => 'missing_indicator');
        }
        if (!sens2_Indicators::haveRightFor('single', $rec)) {
            return array('error' => 'No rights to read this indicator.', 'reason' => 'no_rights');
        }

        $query = sens2_DataLogs::getQuery();
        $query->where(array('#indicatorId = [#1#]', $id));
        if ($from !== null) $query->where(array("#time >= '[#1#]' AND #time <= '[#2#]'", $from, $to));
        if ($before !== null) {
            list($time, $rowId) = explode('|', $before, 2) + array('', '');
            if (!self::dateTime($time) || strlen($time) !== 19) return self::invalid('Invalid nextBefore timestamp.');
            if ($group === 'none') {
                if (!self::positiveInt($rowId)) return self::invalid('Invalid nextBefore row id.');
                // Отделната граница по време запазва диапазона по индекса и при еднакви времена.
                $query->where(array("#time <= '[#1#]' AND (#time, #id) < ('[#1#]', [#2#])", $time, (int) $rowId));
            } else {
                if ($rowId !== '' || substr($time, -6) !== ':00:00' || ($group === 'day' && substr($time, -8) !== '00:00:00')) {
                    return self::invalid('Use the group boundary returned as nextBefore.');
                }
                $query->where(array("#time < '[#1#]'", $time));
            }
        }

        $result = array('indicatorId' => $id, 'indicator' => sens2_Indicators::getRecTitle($rec, false), 'unit' => $rec->uom ?? '',
            'from' => $from, 'to' => $to, 'mode' => $mode, 'groupBy' => $group);
        $read = function () use ($query, $mode, $group, $limit) {
            return self::readMeasurements($query, $mode, $group, (int) $limit);
        };

        // При суровите данни четенето спира след една страница от индекса.
        $result += $mode === 'values' && $group === 'none' ? $read() : aida_utility_ListView::withStatementTimeout($query->mvc->db, $read);
        if (!$compact && sens2_Controllers::haveRightFor('list') && ($ctrl = sens2_Controllers::fetch($rec->controllerId))) {
            $result['controller'] = array('controllerId' => (int) $ctrl->id, 'name' => $ctrl->name) + self::controllerContext($ctrl);
        }
        if ($asOf !== null && isset($result['nextBefore'])) $result['nextBefore'] .= '@' . $asOf;

        return $result;
    }


    /**
     * Reuse history permissions and indexed lookups without loading controller notes twice.
     */
    private static function meterReadings($params)
    {
        $ids = $params['indicatorIds'] ?? null;
        if (!is_array($ids) || !$ids || count($ids) > 50 || count(array_filter($ids, array(self::class, 'positiveInt'))) !== count($ids)) {
            return self::invalid('Supply 1 to 50 positive indicator IDs.');
        }
        $from = self::dateTime($params['from'] ?? null);
        $to = self::dateTime($params['to'] ?? null);
        if (!$from || !$to || $from !== $params['from'] || $to !== $params['to'] || $from >= $to || $to > dt::now()) {
            return self::invalid('Use two increasing local timestamps YYYY-MM-DD HH:MM:SS up to now.');
        }
        $windows = array();
        foreach (array('opening' => $from, 'closing' => $to) as $key => $time) {
            $windows[$key] = array('from' => date('Y-m-d H:i:s', strtotime($time) - 86400), 'to' => $time, 'limit' => 1);
        }
        $rows = array();
        foreach (array_unique($ids) as $id) {
            $row = array('indicatorId' => (int) $id);
            foreach ($windows as $key => $window) {
                $data = self::getHistory(array('indicatorId' => $id) + $window, true);
                if (isset($data['error'])) {
                    $rows[] = array('indicatorId' => (int) $id, 'reason' => $data['reason']);
                    continue 2;
                }
                $row['indicator'] = $data['indicator'];
                $row['unit'] = $data['unit'];
                $row[$key] = $data['values'][0] ?? null;
                $row[$key . 'AgeSeconds'] = $row[$key] ? strtotime($window['to']) - strtotime($row[$key][0]) : null;
            }
            $a = $row['opening'][1] ?? null;
            $b = $row['closing'][1] ?? null;
            if ($a === null || $b === null) {
                $row['reason'] = 'missing_sample';
            } elseif ($row['closing'][0] <= $row['opening'][0]) {
                $row['reason'] = 'no_new_sample';
            } elseif ($b < $a) {
                $row['reason'] = 'counter_decreased';
            } else {
                $row['difference'] = $b - $a;
            }
            $rows[] = $row;
        }

        return array('from' => $from, 'to' => $to, 'rows' => $rows);
    }


    /**
     * Изчислява статистиката в базата върху целия интервал преди ограничаването на страницата.
     *
     * @param core_Query $query
     * @param string $mode
     * @param string $group
     * @param int $limit
     * @return array
     */
    private static function readMeasurements($query, $mode, $group, $limit)
    {
        if ($group === 'none') {
            $latest = clone $query;
            $latest->show('time,value');
            $latest->orderBy('time,id', 'DESC');
            if ($mode === 'values') $query = $latest;
        }

        if ($group !== 'none' || $mode === 'summary') {
            // core_Query автоматично добавя id, което не участва в групирането.
            unset($query->fields['id']);
            $query->XPR('sampleCount', 'int', 'COUNT(#value)');
            $query->XPR('sampleMin', 'double', 'MIN(#value)');
            $query->XPR('sampleMax', 'double', 'MAX(#value)');
            $query->XPR('sampleAvg', 'double', 'AVG(#value)');
            $query->show('sampleCount,sampleMin,sampleMax,sampleAvg');
            if ($group === 'none') {
                $stats = self::statistics($query->fetch());
                $latest->limit(1);
                $last = $latest->fetch();

                return $stats + array('last' => isset($last->value) ? (float) $last->value : null, 'lastTime' => $last->time ?? null);
            }
            $query->XPR('bucket', 'varchar', $group === 'hour' ? "DATE_FORMAT(#time, '%Y-%m-%d %H:00:00')" : "DATE_FORMAT(#time, '%Y-%m-%d 00:00:00')");
            $query->show('bucket');
            $query->groupBy('bucket');
            $query->orderBy('bucket', 'DESC');
        }

        $query->limit($limit + 1);
        $result = array('values' => array(), 'hasMore' => false);
        $cursor = null;
        while ($rec = $query->fetch()) {
            if (count($result['values']) === $limit) {
                $result['hasMore'] = true;
                $result['nextBefore'] = $cursor;
                break;
            }
            if ($group === 'none') {
                $result['values'][] = array($rec->time ?? null, isset($rec->value) ? (float) $rec->value : null);
                $cursor = ($rec->time ?? '') . '|' . ($rec->id ?? '');
            } else {
                $cursor = $rec->bucket ?? '';
                $stats = self::statistics($rec);
                $result['values'][] = $mode === 'summary' ? array('time' => $cursor) + $stats : array($cursor, $stats['avg']);
            }
        }

        return $result;
    }


    /**
     * Запазва разликата между липсващи измервания и измерена нула.
     *
     * @param stdClass|false $rec
     * @return array
     */
    private static function statistics($rec)
    {
        return array('count' => (int) ($rec->sampleCount ?? 0),
            'min' => isset($rec->sampleMin) ? (float) $rec->sampleMin : null,
            'max' => isset($rec->sampleMax) ? (float) $rec->sampleMax : null,
            'avg' => isset($rec->sampleAvg) ? (float) $rec->sampleAvg : null);
    }
}
