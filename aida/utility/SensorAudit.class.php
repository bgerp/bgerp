<?php


/**
 * Преглед на портовете, автоматизациите и измерванията на сензорите.
 * Само чете записаното: не изпълнява изрази от автоматизациите и не се обръща към устройствата.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_SensorAudit
{
    const PAGE = 20;
    const SAMPLES = 240;
    const EVENTS = 3000;

    private $controllers = array(), $nodes = array(), $indicators = array(), $aliases = array();
    private $variables = array(), $scripts = array(), $rows = array(), $reads = array(), $writes = array();
    private $events = array(), $partial = array(), $from, $to;


    private static function invalid($message)
    {
        return array('reason' => 'invalid_parameters', 'error' => $message);
    }


    /**
     * @param string $operation inventory, dependencies или diagnose
     * @param array  $params
     *
     * @return array данните или error и reason
     */
    public function review($operation, $params)
    {
        $p = array_filter($params, function ($v) { return $v !== null; });
        foreach ($p as $key => $v) {
            if ($key === 'target') {
                if (!is_string($v) || !strlen(trim($v)) || strlen($v) > 512) return self::invalid('Expected an exact target.');
            } elseif (in_array($key, array('minValue', 'maxValue', 'tolerance'), true)) {
                if (!is_numeric($v) || !is_finite((float) $v) || ($key === 'tolerance' && $v < 0)) return self::invalid("Invalid {$key}.");
            } else {
                $min = in_array($key, array('offset', 'graceSeconds', 'maxSwitches'), true) ? 0 : 1;
                if ((!is_int($v) && !is_string($v)) || filter_var($v, FILTER_VALIDATE_INT) === false || $v < $min || $v > 2147483647) {
                    return self::invalid("Invalid {$key}.");
                }
                $p[$key] = (int) $v;
            }
        }
        $minutes = $p['lastMinutes'] ?? 60;
        if ($minutes > 10080) return self::invalid('Use up to seven days.');
        $focus = (int) isset($p['controllerId']) + (int) isset($p['indicatorId']) + (int) (isset($p['scriptId']) || isset($p['target']));
        if ($focus > 1 || (!$focus && $operation === 'dependencies')) return self::invalid('Select one focus.');
        if ((isset($p['minValue']) || isset($p['maxValue'])) && (!isset($p['indicatorId']) || ($p['minValue'] ?? -INF) > ($p['maxValue'] ?? INF))) {
            return self::invalid('Use ordered limits for one indicatorId.');
        }
        if ((isset($p['graceSeconds']) || isset($p['tolerance'])) && !isset($p['feedbackIndicatorId'])) return self::invalid('Specify feedbackIndicatorId.');
        $this->to = dt::now();
        $this->from = dt::addSecs(-60 * $minutes, $this->to);
        $classes = array('sens2_Controllers', 'sens2_Indicators', 'sens2_DriverDescriptions', 'sens2_Scripts', 'sens2_script_Actions', 'sens2_script_DefinedVars');
        if ($operation !== 'dependencies') $classes[] = 'sens2_DataLogs';
        if ($operation === 'diagnose') $classes[] = 'sens2_script_Logs';
        foreach ($classes as $class) {
            if (!$class::haveRightFor('list')) return array('reason' => 'no_rights', 'error' => 'Insufficient monitoring permissions.');
        }
        $this->loadPorts();
        $this->loadScripts();
        $keys = $this->select($p);
        if (!$keys && $focus) return self::invalid('Unknown or ambiguous focus. Check exact names and ids.');
        if ($operation === 'dependencies') return $this->trace($keys, $p);
        $result = array('from' => $this->from, 'to' => $this->to, 'controllers' => array(), 'items' => array());
        if ($operation === 'inventory') {
            $keys = array_filter($keys, function ($k) { return isset($this->nodes[$k]['controllerId']); });
        } else {
            $this->loadEvents();
            if (isset($p['feedbackIndicatorId'])) {
                $target = reset($keys);
                $feedback = $this->indicators[$p['feedbackIndicatorId']] ?? null;
                if (!isset($p['target']) || !$feedback || $feedback === $target || empty($this->nodes[$target]['output'])
                    || empty($this->nodes[$feedback]['input']) || !empty($this->nodes[$feedback]['output'])) {
                    return self::invalid('Select an output target and a separate read-only feedback input.');
                }
                $result['feedback'] = $this->feedback($target, $this->nodes[$feedback], $p);
            }
        }
        foreach ($this->page($keys, $p, $result) as $key) {
            $node = $this->nodes[$key];
            if (isset($node['controllerId'])) {
                $id = $node['controllerId'];
                $result['controllers'][$id] = $this->controllers[$id];
            }
            $node['readBy'] = $this->reads[$key] ?? array();
            $node['writtenBy'] = $this->writes[$key] ?? array();
            if (isset($node['indicatorId'])) $node['history'] = $this->history($node['indicatorId']);
            if ($operation === 'diagnose') {
                $node['findings'] = $this->diagnose($key, $node, $p);
                if (!$node['findings']) continue;
            }
            foreach (array_merge($node['readBy'], $node['writtenBy']) as $rowId) {
                $result['actions'][$rowId] = $this->rows[$rowId];
            }
            $result['items'][] = $node;
        }
        $result['partial'] = array_keys($this->partial);
        if ($operation === 'diagnose') $result['feedbackCoverage'] = isset($result['feedback']) ? 'specified_pair_only' : 'no_mapping_supplied';

        return $result;
    }


    private function page($keys, $p, &$result)
    {
        $offset = $p['offset'] ?? 0;
        $result['totalCandidates'] = count($keys);
        if ($offset + self::PAGE < count($keys)) $result['nextOffset'] = $offset + self::PAGE;

        return array_slice($keys, $offset, self::PAGE);
    }


    private function records($class, $fields = '*', $filter = null)
    {
        $q = $class::getQuery();
        if ($fields !== '*') $q->show($fields);
        if ($filter) $q->where($filter);
        $q->orderBy('id', 'ASC');
        while ($rec = $q->fetch()) {
            if ($class::haveRightFor('single', $rec)) yield $rec;
            else $this->partial['restrictedRows'] = true;
        }
    }


    private function loadPorts()
    {
        $drivers = array();
        foreach ($this->records('sens2_DriverDescriptions', 'driver,description,notes') as $d) {
            $drivers[strtolower($d->driver)] = array('purpose' => $d->description, 'notes' => $d->notes);
        }
        $indicators = array();
        foreach ($this->records('sens2_Indicators', 'controllerId,port,name,description,uom,value,lastValue,lastUpdate,error,state', "#state = 'active'") as $rec) {
            $indicators[$rec->controllerId][$rec->port] = $rec;
        }
        foreach ($this->records('sens2_Controllers', 'name,driver,config,description,state') as $c) {
            $id = (int) $c->id;
            $driver = core_Classes::getName($c->driver);
            $info = $drivers[strtolower((string) $driver)] ?? array();
            $this->controllers[$id] = array('name' => $c->name, 'state' => $c->state, 'driver' => $driver,
                'description' => $c->description, 'needsDescription' => trim((string) $c->description) === '') + $info;
            $inputs = $outputs = $audit = array();
            try {
                $drv = aida_utility_SensorLogging::localDriver($c);
                if ($drv) {
                    $inputs = (array) $drv->getInputPorts($c->config);
                    $outputs = (array) $drv->getOutputPorts($c->config);
                    // Optional driver details: controller fields and per-port fields, including 'issues'.
                    if (method_exists($drv, 'getAuditInfo')) $audit = (array) $drv->getAuditInfo($c, $inputs, $outputs);
                } else {
                    $this->partial["ports:$id"] = true;
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                $this->partial["ports:$id"] = true;
            }
            $this->controllers[$id] += $audit['controller'] ?? array();
            $ports = $inputs + $outputs + ($indicators[$id] ?? array());
            if (!$ports) {
                $this->nodes["controller:$id"] = array('controllerId' => $id, 'kind' => 'controller');
            }
            foreach ($ports as $port => $def) {
                $rec = $indicators[$id][$port] ?? null;
                $key = '$' . $c->name . '.' . $port;
                $alias = '$' . $c->name . '.' . (($c->config->{$port . '_name'} ?? '') ?: $port);
                if ($port === 'OutDummy') continue;
                $this->aliases[$key][$key] = $this->aliases[$alias][$key] = true;
                $node = array('kind' => 'port', 'controllerId' => $id, 'port' => $port, 'target' => $key, 'alias' => $alias,
                    'input' => isset($inputs[$port]), 'output' => isset($outputs[$port]),
                    'unit' => $rec->uom ?? $c->config->{$port . '_uom'} ?? $def->uom ?? '',
                    'readSeconds' => (int) ($inputs[$port]->readPeriod ?? 0), 'logSeconds' => (int) ($inputs[$port]->logPeriod ?? 0));
                $node += $audit['ports'][$port] ?? array();
                if ($rec) {
                    $title = '$' . sens2_Indicators::getRecTitle($rec, false, $c);
                    $this->aliases[$title][$key] = true;
                    $this->indicators[$rec->id] = $key;
                    $node += array('indicatorId' => (int) $rec->id, 'indicator' => $title, 'description' => $rec->description,
                        'value' => $rec->value, 'lastValue' => $rec->lastValue, 'lastUpdate' => $rec->lastUpdate,
                        'hasError' => strlen((string) $rec->error) > 0);
                }
                $this->nodes[$key] = $node;
            }
        }
    }


    private function resolve($token, $scriptId = null)
    {
        $matches = $this->aliases[$token] ?? array();
        if ($matches) return count($matches) === 1 ? key($matches) : null;

        return $this->variables[$scriptId][$token] ?? null;
    }


    // sens2 substitutes whole known names, so a hyphen is either part of one ($ZTM-HP1.x) or a minus ($a.b-1).
    private function reference($token, $scriptId)
    {
        $name = $token;
        while (!isset($this->aliases[$name]) && !isset($this->variables[$scriptId][$name])) {
            $cut = strrpos($name, '-');
            if ($cut === false) return $token;
            $name = substr($name, 0, $cut);
        }

        return $name;
    }


    // sens2 writes to output ports only, so an input with the same name does not make a write ambiguous.
    private function outputKeys($token)
    {
        $keys = array();
        foreach (array_keys($this->aliases[$token] ?? array()) as $key) {
            if (!empty($this->nodes[$key]['output'])) $keys[] = $key;
        }

        return $keys;
    }


    private function loadScripts()
    {
        foreach ($this->records('sens2_Scripts', 'name,state,period,lastRun') as $s) {
            $this->scripts[$s->id] = $s;
            $this->nodes["script:$s->id"] = array('kind' => 'script', 'scriptId' => (int) $s->id, 'name' => $s->name,
                'enabled' => $s->state === 'active', 'lastRun' => $s->lastRun, 'period' => (int) $s->period);
        }
        foreach ($this->records('sens2_script_DefinedVars', 'scriptId,name,scope') as $var) {
            if (!isset($this->scripts[$var->scriptId])) continue;
            $name = '$' . $var->name;
            $key = ($var->scope === 'global' ? 'global' : 'script:' . $var->scriptId) . ':' . $name;
            $this->variables[$var->scriptId][$name] = $key;
            $this->nodes[$key]['kind'] = 'variable';
            $this->nodes[$key]['target'] = $key;
            $this->nodes[$key]['scriptIds'][] = (int) $var->scriptId;
        }
        foreach ($this->records('sens2_script_Actions') as $a) {
            $s = $this->scripts[$a->scriptId] ?? null;
            if (!$s) continue;
            $d = $a->data;
            $id = (int) $a->id;
            $button = sens2_script_Actions::extractButton($d->cond ?? '');
            $row = array('id' => $id, 'scriptId' => (int) $s->id, 'script' => $s->name, 'order' => $a->order,
                'enabled' => $s->state === 'active', 'button' => $button, 'state' => $a->state,
                'action' => core_Classes::getName($a->action), 'comment' => $a->comment,
                'condition' => $d->cond ?? '', 'expression' => $d->expr ?? '', 'reads' => array());
            // Recognize explicit off switches without evaluating any user-supplied expression.
            $condition = trim($row['condition']);
            $row['disabledCondition'] = $condition === '0';
            if (preg_match('/^(-?\d{1,9})\s*(==|!=)\s*(-?\d{1,9})$/D', $condition, $literal)) {
                $equal = (int) $literal[1] === (int) $literal[3];
                $row['disabledCondition'] = $literal[2] === '==' ? !$equal : $equal;
            }
            $message = $row['action'] === 'sens2_script_ActionNotify' ? ($d->message ?? '') : '';
            $text = implode(' ', array($button === null ? $row['condition'] : '', $row['expression'], $message));
            preg_match_all('/\$[\pL\pN_-]+(?:\.[\pL\pN_-]+)*/u', $text, $matches);
            $tokens = array();
            foreach ($matches[0] as $token) $tokens[] = $this->reference($token, $s->id);
            foreach (array_unique($tokens) as $token) {
                $key = $this->resolve($token, $s->id);
                if (!$key) {
                    $row[count($this->aliases[$token] ?? array()) > 1 ? 'ambiguous' : 'unresolved'][] = $token;
                    continue;
                }
                $row['reads'][$key] = $key;
                $this->reads[$key][$id] = $id;
            }
            $row['reads'] = array_values($row['reads']);
            $write = $d->output ?? $d->varId ?? null;
            if ($write !== null) {
                $token = '$' . ltrim($write, '$');
                $outputs = isset($d->output) ? $this->outputKeys($token) : array();
                $key = isset($d->output) ? (count($outputs) === 1 ? $outputs[0] : null) : ($this->variables[$s->id][$token] ?? null);
                if ($key) {
                    $this->writes[$key][] = $id;
                    $row['writes'] = $key;
                } else {
                    $row[count($outputs) > 1 ? 'ambiguous' : 'unresolved'][] = $token;
                }
            }
            $this->rows[$id] = $row;
            $this->nodes["row:$id"] = array('kind' => 'action', 'id' => $id, 'scriptId' => (int) $s->id, 'order' => $a->order);
        }
        foreach ($this->reads as $key => $ids) $this->reads[$key] = array_values($ids);
    }


    private function select($p)
    {
        if (isset($p['indicatorId'])) return array_filter(array($this->indicators[$p['indicatorId']] ?? null));
        if (isset($p['target'])) {
            $token = '$' . ltrim(trim($p['target']), '$');
            return array_filter(array($this->resolve($token, $p['scriptId'] ?? null)));
        }
        $keys = array();
        foreach ($this->nodes as $k => $node) {
            if (isset($p['controllerId']) && ($node['controllerId'] ?? null) !== $p['controllerId']) continue;
            if (isset($p['scriptId']) && ($node['scriptId'] ?? null) !== $p['scriptId'] && !in_array($p['scriptId'], $node['scriptIds'] ?? array(), true)) continue;
            $keys[] = $k;
        }

        return $keys;
    }


    // Follow assignments in each direction separately, including cycles and shared globals.
    private function trace($keys, $p)
    {
        $result = array('items' => array(), 'partial' => array_keys($this->partial));
        if (count($keys) === 1) $result['focus'] = reset($keys);
        $paths = array();
        foreach (array('upstream', 'downstream') as $direction) {
            $queue = $keys;
            $seen = array();
            for ($i = 0; $i < count($queue); $i++) {
                $key = $queue[$i];
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $ids = $direction === 'upstream' ? ($this->writes[$key] ?? array()) : ($this->reads[$key] ?? array());
                if (($this->nodes[$key]['kind'] ?? null) === 'action') $ids = array($this->nodes[$key]['id']);
                foreach ($ids as $id) {
                    if (isset($paths[$id][$direction])) continue;
                    $paths[$id][$direction] = true;
                    $row = $this->rows[$id];
                    if ($direction === 'upstream') {
                        foreach ($row['reads'] as $input) $queue[] = $input;
                    } elseif (isset($row['writes'])) {
                        $queue[] = $row['writes'];
                    }
                }
            }
        }
        foreach ($this->page(array_keys($paths), $p, $result) as $id) {
            $row = $this->rows[$id];
            $row['directions'] = array_keys($paths[$id]);
            if (isset($row['writes'])) $row['allWriterIds'] = $this->writes[$row['writes']];
            $result['items'][] = $row;
        }

        return $result;
    }


    private function history($id)
    {
        $q = sens2_DataLogs::getQuery();
        $q->where(array("#indicatorId = [#1#] AND #time >= '[#2#]' AND #time <= '[#3#]'", $id, $this->from, $this->to));
        $q->show('time,value');
        $q->orderBy('time,id', 'DESC');
        $q->limit(self::SAMPLES + 1);
        $values = array();
        $stats = array();
        while ($r = $q->fetch()) {
            if (count($values) === self::SAMPLES) {
                $stats['truncated'] = true;
                break;
            }
            if (!is_numeric($r->value)) continue;
            $values[] = (float) $r->value;
            $stats['last'] ??= $r->time;
            $stats['first'] = $r->time;
        }
        if ($values) $stats += array('min' => min($values), 'max' => max($values));

        return array('samples' => count($values)) + $stats;
    }


    private function loadEvents()
    {
        $q = sens2_script_Logs::getQuery();
        $q->where(array("#createdOn >= '[#1#]' AND #createdOn <= '[#2#]' AND #type = 'setOut'", $this->from, $this->to));
        $q->orderBy('createdOn,id', 'DESC');
        $q->limit(self::EVENTS + 1);
        $n = 0;
        while ($e = $q->fetch()) {
            if (++$n > self::EVENTS) {
                $this->partial['commandWindowTruncated'] = true;
                break;
            }
            if (!isset($this->scripts[$e->scriptId]) || !sens2_script_Logs::haveRightFor('single', $e)) continue;
            $name = '$' . ltrim((string) $e->name, '$');
            $keys = $this->outputKeys($name);
            // Ports of a controller without a local driver are not known as outputs.
            $key = count($keys) === 1 ? $keys[0] : ($keys ? null : $this->resolve($name));
            if (!$key) continue;
            $this->events[$key][] = array('time' => $e->createdOn, 'value' => $e->value, 'scriptId' => (int) $e->scriptId,
                'order' => $this->rows[(int) $e->actionId]['order'] ?? null, 'error' => !empty($e->error));
        }
    }


    private function feedback($key, $input, $p)
    {
        $result = array('indicatorId' => $input['indicatorId'], 'lastValue' => $input['lastValue'], 'value' => $input['value']);
        $last = $this->events[$key][0] ?? null;
        if (!$last) return $result + array('status' => 'no_command_in_sample');
        $result['command'] = $last;
        $ready = dt::addSecs($p['graceSeconds'] ?? 60, $last['time']);
        if ($last['error'] || !is_numeric($last['value'])) $status = 'command_error';
        elseif ($this->to < $ready) $status = 'pending';
        elseif ($input['hasError'] || !is_numeric($input['value']) || $input['lastValue'] < $ready || $input['lastValue'] > $this->to) $status = 'no_fresh_feedback';
        else $status = abs($input['value'] - $last['value']) <= ($p['tolerance'] ?? 0) ? 'matches' : 'mismatch';

        return $result + array('status' => $status);
    }


    private function diagnose($key, $node, $p)
    {
        $issues = array();
        if ($node['kind'] === 'script') {
            if ($node['enabled']) {
                $threshold = max(180, 3 * $node['period']);
                if (!$node['lastRun']) $issues['noRecordedRun'] = true;
                elseif (dt::mysql2timestamp($this->to) - dt::mysql2timestamp($node['lastRun']) > $threshold) $issues['lateScriptAfterSeconds'] = $threshold;
            }

            return $issues;
        }
        if ($node['kind'] === 'action') {
            $row = $this->rows[$node['id']];
            if ($row['state'] === 'stopped') $issues['actionError'] = $row;
            if (!empty($row['unresolved'])) $issues['unresolvedReferences'] = $row;
            if (!empty($row['ambiguous'])) $issues['ambiguousReferences'] = $row;

            return $issues;
        }
        if ($node['kind'] === 'variable') {
            if (!$node['readBy']) $issues['noScriptReaders'] = true;
        } elseif ($this->controllers[$node['controllerId']]['state'] !== 'active') {
            return $issues;
        } elseif ($node['kind'] === 'controller') {
            $issues['noKnownPorts'] = true;
        } else {
            if (!empty($node['hasError'])) $issues['readingError'] = true;
            foreach ($node['issues'] ?? array() as $issue) $issues[$issue] = true;
            if ($node['input'] && !$node['readBy']) $issues['noScriptReaders'] = true;
            if ($node['output'] && !$node['writtenBy']) $issues['noScriptWriters'] = true;
            $periods = array_filter(array($node['readSeconds'], $node['logSeconds']));
            $threshold = isset($p['staleMinutes']) ? 60 * $p['staleMinutes'] : ($periods ? max(180, 3 * min($periods)) : null);
            if ($threshold && ($node['input'] || !$node['output'])) {
                if (empty($node['lastValue'])) $issues['neverMeasured'] = true;
                elseif (dt::mysql2timestamp($this->to) - dt::mysql2timestamp($node['lastValue']) > $threshold) $issues['staleAfterSeconds'] = $threshold;
            }
            $stats = $node['history'] ?? array('samples' => 0);
            if ($stats['samples'] >= 5 && $stats['min'] == $stats['max'] && $stats['first'] < $stats['last']) {
                $issues['constantSamples'] = $stats['samples'];
            }
            $bounds = null;
            if (isset($p['minValue']) || isset($p['maxValue'])) {
                $bounds = array($p['minValue'] ?? null, $p['maxValue'] ?? null);
            } elseif (in_array($node['unit'], array('°C', 'ºC'), true)) {
                $bounds = array(-273.15, null);
            } elseif (in_array(strtolower($node['unit']), array('%rh', 'rh%'), true)) {
                $bounds = array(0, 100);
            }
            if ($bounds) {
                foreach (array($node['value'] ?? null, $stats['min'] ?? null, $stats['max'] ?? null) as $v) {
                    if (is_numeric($v) && ($v < ($bounds[0] ?? -INF) || $v > ($bounds[1] ?? INF))) {
                        $issues['outsideBounds'] = array('value' => $v, 'bounds' => $bounds);
                        break;
                    }
                }
            }
            $changes = 0;
            $previous = null;
            foreach ($this->events[$key] ?? array() as $event) {
                if ($event['error']) {
                    $issues['lastCommandError'] ??= $event;
                    continue;
                }
                $value = is_numeric($event['value']) && in_array((float) $event['value'], array(0.0, 1.0), true) ? (int) $event['value'] : null;
                if ($previous !== null && $value !== null && $value !== $previous) $changes++;
                $previous = $value;
            }
            if ($changes > ($p['maxSwitches'] ?? 10)) $issues['binaryCommandChanges'] = $changes;
        }
        if (isset($p['controllerId']) || isset($p['indicatorId']) || isset($p['target'])) {
            foreach (array_unique(array_merge($node['readBy'], $node['writtenBy'])) as $id) {
                if ($this->rows[$id]['state'] === 'stopped') $issues['failedRowIds'][] = $id;
            }
        }
        $automatic = array();
        foreach ($node['writtenBy'] as $id) {
            $row = $this->rows[$id];
            if ($row['enabled'] && $row['button'] === null && !$row['disabledCondition']) $automatic[] = $id;
        }
        if (count($automatic) > 1) $issues['multipleAutomaticWriters'] = $automatic;

        return $issues;
    }
}
