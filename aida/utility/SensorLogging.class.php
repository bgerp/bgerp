<?php


/**
 * Интервалът на записване на измерванията от вход на контролер
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_SensorLogging
{
    private const TABLES = array(
        'mqtt_Mqtt' => array('topics', 'log', ' min'),
        'modbus_GenericTCP' => array('ports', 'write', ' мин'),
    );


    public static function inputs($ctrl)
    {
        $driver = self::localDriver($ctrl);

        return $driver ? $driver->getInputPorts($ctrl->config) : array();
    }


    public static function localDriver($ctrl)
    {
        if (empty($ctrl->driver) || !cls::load($ctrl->driver, true)) return null;
        $driver = clone cls::get($ctrl->driver);
        // Custom discovery (notably RemoteDriver) can contact a device.
        if (!($driver instanceof sens2_ProtoDriver)) return null;
        foreach (array('getInputPorts', 'discovery') as $method) {
            $owner = (new ReflectionMethod($driver, $method))->getDeclaringClass()->getName();
            // The driver declares that its discovery only reads the controller's own settings.
            if ($method === 'discovery' && !empty($driver->localDiscovery)) continue;
            if ($owner !== 'sens2_ProtoDriver' && !isset(self::TABLES[$owner])) return null;
        }
        $driver->driverRec = $ctrl;

        return $driver;
    }


    public static function change($id, $minutes)
    {
        $denied = array('reason' => 'no_rights', 'error' => 'Reading the indicator and editing its controller require permission.');
        if (!sens2_Indicators::haveRightFor('list') || !sens2_Controllers::haveRightFor('list')) return $denied;
        $rec = sens2_Indicators::fetch($id, 'controllerId,port,state', false);
        if (!$rec || $rec->state !== 'active') return array('reason' => 'missing_indicator', 'error' => 'No active indicator.');
        if (!sens2_Indicators::haveRightFor('single', $rec)) return $denied;
        $lock = 'sensorLogging_' . $rec->controllerId;
        if (!core_Locks::obtain($lock, 30, 2)) return array('reason' => 'busy', 'error' => 'Retry after the current edit.');
        try {
            $ctrl = sens2_Controllers::fetch($rec->controllerId, '*', false);
            if (!$ctrl || $ctrl->state !== 'active' || !sens2_Controllers::haveRightFor('edit', $ctrl)
                || !sens2_Controllers::haveRightFor('single', $ctrl)) return $denied;
            $port = $rec->port;
            $input = self::inputs($ctrl)[$port] ?? null;
            $unsupported = array('reason' => 'unsupported_port', 'error' => 'No editable logging interval for this input.');
            if (!$input) return $unsupported;
            $previous = (int) abs(round(($input->logPeriod ?? 0) / 60));
            $result = array('indicatorId' => $id, 'previousMinutes' => $previous, 'logMinutes' => $minutes, 'changed' => $previous !== $minutes);
            if (!$result['changed']) return $result;

            $driver = cls::get($ctrl->driver);
            if ($driver->hasDetail) {
                $name = $input->lName ?? '';
                $base = $name !== '' ? substr($port, 0, -strlen('.' . $name)) : $port;
                $row = sens2_IOPorts::fetch(array("#controllerId = [#1#] AND #name = '[#2#]'", $ctrl->id, $base), '*', false);
                if (!$row || $row->name !== $base) return $unsupported;
                if (!sens2_IOPorts::haveRightFor('edit', $row)) return $denied;
                $fields = sens2_IOPorts::getDriverFields(sens2_IOPorts::getDriver($row));
                if (isset($fields['periods'])) {
                    if (!in_array($minutes, array(1, 2, 3, 4, 5, 10, 30, 60), true)) return self::choices('1, 2, 3, 4, 5, 10, 30, 60');
                    $table = json_decode(($row->periods ?? null) ?: '{"param":[],"readPeriod":[],"logPeriod":[]}');
                    if (!is_array($table->param ?? null)) return $unsupported;
                    $keys = array_keys(array_map(function ($v) { return explode(' ', $v)[0]; }, $table->param), $name, true);
                    if (count($keys) > 1) return $unsupported;
                    if (!$keys) {
                        $table->param[] = $name . ' [' . $input->uom . ']';
                        $table->readPeriod[] = '';
                    }
                    $table->logPeriod[$keys[0] ?? array_key_last($table->param)] = $minutes . ' min';
                    $row->periods = json_encode($table, JSON_THROW_ON_ERROR);
                } elseif (isset($fields['logPeriod'])) {
                    $row->logPeriod = $minutes * 60;
                } else {
                    return $unsupported;
                }
                $saved = sens2_IOPorts::save($row);
            } else {
                $config = $ctrl->config ? clone $ctrl->config : new stdClass();
                if (isset(self::TABLES[get_class($driver)])) {
                    if (!in_array($minutes, array(1, 2, 5, 10, 20, 30, 60), true)) return self::choices('1, 2, 5, 10, 20, 30, 60');
                    list($field, $column, $unit) = self::TABLES[get_class($driver)];
                    $table = json_decode($config->{$field});
                    $keys = array_keys($table->name ?? array(), $port, true);
                    if (count($keys) !== 1) return $unsupported;
                    $table->{$column}[$keys[0]] = $minutes . $unit;
                    $config->{$field} = json_encode($table, JSON_THROW_ON_ERROR);
                } elseif (!$driver->notExpandForm && isset($driver->inputs[$port])) {
                    $config->{$port . '_log'} = $minutes * 60;
                } else {
                    return $unsupported;
                }
                $ctrl->config = $config;
                if ((self::inputs($ctrl)[$port]->logPeriod ?? null) != $minutes * 60) return $unsupported;
                $update = (object) array('id' => $ctrl->id, 'config' => $config);
                $saved = sens2_Controllers::save($update, 'config');
            }
            $fresh = sens2_Controllers::fetch($ctrl->id, '*', false);
            if (!$saved || (self::inputs($fresh)[$port]->logPeriod ?? null) != $minutes * 60) {
                return array('reason' => 'unverified', 'error' => 'Could not verify the saved interval. Check configuration before retrying.');
            }
            sens2_Controllers::logWrite("Sensor #{$id} logging: {$previous} -> {$minutes} min", $ctrl->id);

            return $result;
        } finally {
            core_Locks::release($lock);
        }
    }


    private static function choices($list)
    {
        return array('reason' => 'invalid_parameters', 'error' => "Supported minutes: {$list}.");
    }
}
