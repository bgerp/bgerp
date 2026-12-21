<?php


/**
 * CLI regression checks for ZTM sensors. Uses temporary tables, even without ztm installed.
 * php index.php bgerp ztm_tests_Sensors Check
 */
class ztm_tests_Sensors extends core_BaseClass
{
    private $checks = 0;


    public function cli_Check()
    {
        $original = array();
        try {
            foreach (array('ztm_Devices', 'ztm_Registers', 'ztm_RegisterValues', 'ztm_LongValues') as $class) {
                $mvc = cls::get($class);
                $table = 'tmp_test_' . $mvc->dbTableName;
                $fields = array('id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY');
                foreach ($mvc->selectFields("#kind == 'FLD'") as $name => $field) {
                    if ($name === 'id') continue;
                    $type = $class === 'ztm_LongValues' && $name === 'value' ? 'LONGBLOB' : 'TEXT';
                    $fields[] = '`' . str::phpToMysqlName($name) . '` ' . $type;
                }
                // Temporary tables have no manager API. Never redirect writes to production names.
                $mvc->db->query("CREATE TEMPORARY TABLE `{$table}` (" . implode(',', $fields) . ')');
                $original[$class] = array($mvc->dbTableName, $mvc->doReplication);
                $mvc->dbTableName = $table;
                $mvc->doReplication = false;
                $mvc->dbTableUpdated();
            }
            $this->checkDevices();
            $this->checkRegisters();
        } finally {
            foreach ($original as $class => $settings) {
                $mvc = cls::get($class);
                list($mvc->dbTableName, $mvc->doReplication) = $settings;
                $mvc->dbTableUpdated();
            }
        }
        echo "OK ({$this->checks} checks)\n";
    }


    private function check($condition, $message)
    {
        if (!$condition) throw new RuntimeException($message);
        $this->checks++;
    }


    private function value($id)
    {
        return ztm_RegisterValues::fetch($id, '*', false)->value;
    }


    private function checkDevices()
    {
        $now = time();
        $devices = array();
        foreach (array(1 => 'Zone', 2 => 'Zone', 3 => 'Other', 4 => 'Duplicate', 5 => 'Duplicate', 6 => 'Draft') as $id => $name) {
            $devices[] = (object) array('id' => $id, 'name' => $name, 'state' => $id === 1 ? 'rejected' : ($id === 6 ? 'draft' : 'active'),
                'lastSync' => $id === 3 ? null : dt::timestamp2Mysql($now - ($id === 2 ? 600 : 1)));
        }
        ztm_Devices::saveArray($devices, 'id,name,state,lastSync');
        $registers = array((object) array('id' => 1, 'name' => 'glob.floor.mode', 'type' => 'int', 'state' => 'active'),
            (object) array('id' => 2, 'name' => 'test.json', 'type' => 'json', 'state' => 'active'));
        ztm_Registers::saveArray($registers, 'id,name,type,state');
        $values = array();
        foreach ($devices as $d) {
            $values[] = (object) array('id' => $d->id, 'deviceId' => $d->id, 'registerId' => 1, 'value' => '1', 'updatedOn' => dt::now());
        }
        ztm_RegisterValues::saveArray($values, 'id,deviceId,registerId,value,updatedOn');
        $driver = cls::get('ztm_SensMonitoring');
        $state = null;
        foreach (array('Missing', 'Duplicate', 'Draft', '') as $name) {
            $driver->driverRec = (object) array('name' => $name);
            $this->check(!$driver->writeOutputs(array('floorMode' => 2), null, $state), 'Unresolved device accepted');
        }
        $this->check(ztm_RegisterValues::count("#value != '1'") == 0, 'Broadcast or wrong device write');
        $driver->driverRec->name = 'Other';
        $r = $driver->readInputs(array('timeSinceLastConnection' => true), null, $state);
        $this->check(array_key_exists('timeSinceLastConnection', $r) && $r['timeSinceLastConnection'] === null, 'Unknown last sync');
        $driver->driverRec->name = 'Zone';
        $r = $driver->readInputs(array('timeSinceLastConnection' => true), null, $state);
        $this->check($r['timeSinceLastConnection'] >= 600 && $r['timeSinceLastConnection'] <= 600 + time() - $now, 'Wrong sync age');
        $result = $driver->writeOutputs(array('floorMode' => 0), null, $state);
        $this->check($result === array('floorMode' => 0) && $this->value(2) === '0' && ztm_RegisterValues::count("#value = '0'") == 1, 'Write only active replacement');
    }


    private function checkRegisters()
    {
        $driver = cls::get('ztm_SensRegisters');
        $state = null;
        $config = (object) array('ztmDevice' => 2);
        $driver->driverRec = (object) array('config' => $config);
        $mapping = function ($reg, $path) {
            return json_encode(array('name' => array('Port'), 'register' => array($reg), 'path' => array($path)));
        };
        $config->read = $mapping(1, '');
        $json = '[{"nested":[{"temp":15,"keep":true}]}]';
        $values = array((object) array('id' => 7, 'deviceId' => 2, 'registerId' => 2, 'value' => ztm_Registers::recordValue(2, $json)));
        ztm_RegisterValues::saveArray($values, 'id,deviceId,registerId,value');
        $original = $this->value(7);
        foreach (array('0|missing', '0|nested|5|temp', '0|nested|0|temp|x', '0||temp', '0|nested') as $path) {
            $config->write = $mapping(2, $path);
            $this->check(!$driver->writeOutputs(array('Port' => 8), $config, $state) && $this->value(7) === $original, 'Invalid path ' . $path);
        }
        $config->write = $mapping(2, '0|nested|0|temp');
        $result = $driver->writeOutputs(array('Port' => 0), $config, $state);
        $this->check($result === array('Port' => 0) && $this->value(2) === '0', 'Crossed read/write mapping');
        $this->check(ztm_LongValues::getValueByHash($this->value(7)) === str_replace('15', '0', $json), 'Sibling changed');
        $config->read = $config->write;
        $this->check($driver->readInputs(array('Port'), $config, $state) === array('Port' => 0), 'Nested zero read');
        foreach (array('invalid', '[12]') as $raw) {
            $values[0]->value = $raw === 'invalid' ? '{broken' : ztm_Registers::recordValue(2, $raw);
            ztm_RegisterValues::saveArray($values, 'id,deviceId,registerId,value');
            $config->write = $mapping(2, '0');
            $r = $driver->writeOutputs(array('Port' => 9), $config, $state);
            $this->check($raw === 'invalid' ? !$r && $this->value(7) === $values[0]->value : ztm_LongValues::getValueByHash($this->value(7)) === '[9]', 'Root index 0 and invalid JSON');
        }
    }
}

