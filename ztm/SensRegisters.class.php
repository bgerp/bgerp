<?php


/**
 * Драйвер за регистрите на ZTM
 *
 * @category  bgerp
 * @package   ztm
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2024 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     ЗТМ->Регистри
 */
class ztm_SensRegisters extends sens2_ProtoDriver
{
    /**
     * Заглавие на драйвера
     */
    public $title = 'ЗТМ->Регистри';


    /**
     * Входове на контролера
     */
    public $inputs = array(
    );


    /**
     * Изходи на контролера
     */
    public $outputs = array(
    );


    /**
     * Подготвя форма с настройки на контролера, като добавя полета с $form->FLD(....)
     *
     * @see  sens2_ControllerIntf
     *
     * @param core_Form
     */
    public function prepareConfigForm($form)
    {
        $typeTable = 'table(columns=name|register|path|period|uom,captions=Име|Регистър|Път|Време|Мярка,widths=12em|15em|15em|3em|3em,mandatory=register|name)';

        $form->FNC('ztmDevice', 'key(mvc=ztm_Devices, select=name, find=everywhere)', 'caption=Контролер, input, mandatory');
        $form->FNC('read', $typeTable, 'caption=Четене, input');
        $form->FNC('write', $typeTable, 'caption=Запис, input');

        $readOptArr = ztm_Registers::getRegisters();
        $form->setFieldTypeParams('read', array('register_opt' => array('' => '') + $readOptArr));

        $writeOptArr = ztm_Registers::getRegisters(array('device'));
        $form->setFieldTypeParams('write', array('register_opt' => array('' => '') + $writeOptArr));
    }


    /**
     * Прочитане на входовете
     */
    public function readInputs($inputs, $config, &$persistentState)
    {
        $resArr = array();

        $device = $this->activeDevice($config);
        if (!$device) return $resArr;

        foreach ($this->mappedPorts('read') as $name => $port) {
            if (!in_array((string) $name, $inputs, true) && !in_array($name, $inputs, true)) continue;
            $rec = self::registerValue($device->id, $port);
            if (!$rec) continue;

            $value = ztm_LongValues::getValueByHash($rec->value);
            if (isset($port->path) && !self::jsonPath($value, $port->path)) $value = null;
            $resArr[$name] = $value;
        }

        return $resArr;
    }


    /**
     * Записва стойностите на изходите на контролера
     *
     * @param array $outputs         масив със системните имена на изходите и стойностите, които трябва да бъдат записани
     * @param array $config          конфигурациони параметри
     * @param array $persistentState персистентно състояние на контролера от базата данни
     *
     * @return array Масив със системните имена на изходите и статус (TRUE/FALSE) на операцията с него
     */
    public function writeOutputs($outputs, $config, &$persistentState)
    {
        $resArr = array();

        $device = $this->activeDevice($config);
        if (!$device) return $resArr;

        $ports = $this->mappedPorts('write');
        foreach ($outputs as $name => $output) {
            if (!isset($ports[$name]) || !is_scalar($output)) continue;
            $port = $ports[$name];
            $rec = self::registerValue($device->id, $port);
            if (!$rec) continue;

            $value = $output;
            if (isset($port->path)) {
                $value = ztm_LongValues::getValueByHash($rec->value);
                if (!self::jsonPath($value, $port->path, $output)) {
                    ztm_RegisterValues::logWarning('Невалиден JSON или път за запис', $rec->id);
                    continue;
                }
            }

            ztm_RegisterValues::forceSync($port->registerId, $value, $device->id);
            $resArr[$name] = $output;
        }

        return $resArr;
    }


    private function activeDevice($config)
    {
        $id = filter_var($config->ztmDevice ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) return null;
        $device = ztm_Devices::fetch($id, 'id,state', false);

        return !empty($device->id) && $device->state === 'active' ? $device : null;
    }


    // Never use a read mapping for a write, even if the two names coincide.
    private function mappedPorts($direction)
    {
        $flag = $direction === 'read' ? 'readable' : 'writable';
        $ports = array();
        foreach ($this->discovery() as $port) {
            if (empty($port->{$flag})) continue;
            $ports[$port->name] = array_key_exists($port->name, $ports) ? null : $port;
        }

        return array_filter($ports);
    }


    private static function registerValue($deviceId, $port)
    {
        if (empty($port->registerId)) return null;

        return ztm_RegisterValues::fetch(array("#deviceId = [#1#] AND #registerId = [#2#]", $deviceId, $port->registerId), '*', false);
    }


    // Walk exactly one existing key per step. Only publish a complete update.
    private static function jsonPath(&$value, $path, $output = null)
    {
        if (!is_string($value)) return false;
        $root = json_decode($value);
        $cursor = &$root;
        foreach (explode('|', $path) as $key) {
            if ($key === '') return false;
            if (is_array($cursor) && isset($cursor[$key])) {
                $cursor = &$cursor[$key];
            } elseif (is_object($cursor) && isset($cursor->{$key})) {
                $cursor = &$cursor->{$key};
            } else {
                return false;
            }
        }

        if ($output === null) {
            $value = $cursor;
        } else {
            if (!is_scalar($cursor)) return false;
            $cursor = $output;
            $encoded = json_encode($root, JSON_PRESERVE_ZERO_FRACTION);
            if ($encoded === false) return false;
            $value = $encoded;
        }

        return true;
    }


    /**
     * Връша информация за наличните портове
     *
     * @return array масив с обекти имащи следните полета:
     *               o name     - име на променливата
     *               о slot     - име на слота
     *               о uom      - стринг, който се изписва след променливата (%, V, W, ...)
     *               o prefix   - стринг, който се изписва преди променливата
     *               о options  - масив с възможни стоийнисти
     *               о min      - минимална стойност
     *               о max      - максимална стойност
     *               о readable - дали порта може да се чете
     *               о writable - дали порта може да се записва
     */
    public function discovery()
    {
        $res = array();
        foreach (array('read', 'write') as $field) {
            $arr = type_Table::toArray($this->driverRec->config->{$field} ?? null);
            foreach ($arr as $v) {
                if (!$v) {

                    continue;
                }

                $rObj = new stdClass();
                $rObj->name = $v->name;
                $rObj->registerId = filter_var($v->register ?? null, FILTER_VALIDATE_INT);
                if (!$rObj->registerId || $rObj->registerId < 1) continue;
                $rObj->slot = $rObj->registerId;
                if (isset($v->path) && $v->path !== '') {
                    $rObj->path = $v->path;
                    $rObj->slot .= '|' . $v->path;
                }
                if (!empty($v->uom)) {
                    $rObj->uom = $v->uom;
                }
                if (empty($v->period)) {
                    $v->period = 3600;
                }
                if ($field == 'read') {
                    $rObj->readable = true;
                    if ($v->period) {
                        $rObj->readPeriod = $v->period;
                    }
                }

                if ($field == 'write') {
                    $rObj->writable = true;
                    if ($v->period) {
                        $rObj->logPeriod = $v->period;
                    }
                }

                $res[] = $rObj;
            }
        }

        return $res;
    }
}
