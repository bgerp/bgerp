<?php


/**
 * Драйвер за наблюдение стойностите на ZTM
 *
 * @category  bgerp
 * @package   ztm
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2014 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Наблюдение на ZTM
 */
class ztm_SensMonitoring extends sens2_ProtoDriver
{
    /**
     * Заглавие на драйвера
     */
    public $title = 'Наблюдение на ZTM';


    /**
     * Входове на контролера
     */
    public $inputs = array(
        'kWhImport' => array('caption' => 'Входяща енергия', 'uom' => 'kWh', 'logPeriod' => 3600),
        'kWhImportDelta' => array('caption' => 'Делта входяща енергия', 'uom' => 'kWh', 'logPeriod' => 3600),
        'coldWater' => array('caption' => 'Студена вода', 'uom' => 'm³', 'logPeriod' => 3600),
        'hotWater' => array('caption' => 'Топла вода', 'uom' => 'm³', 'logPeriod' => 3600),
//        'airTempLower' => array('caption' => 'Температура долу', 'uom' => 'ºC', 'logPeriod' => 3600, 'readPeriod' => 60),
        'airTempCent' => array('caption' => 'Температура център', 'uom' => 'ºC', 'logPeriod' => 3600, 'readPeriod' => 60),
        'timeSinceLastConnection' => array('caption' => 'Последно свързване', 'uom' => 'sec', 'logPeriod' => 3600, 'readPeriod' => 60),
//        'airTempUpper' => array('caption' => 'Температура горе', 'uom' => 'ºC', 'logPeriod' => 3600, 'readPeriod' => 60),
//        'ventLowerFan' => array('caption' => 'Вентилатор долу', 'uom' => '%', 'logPeriod' => 0, 'readPeriod' => 60),
//        'ventUpperFan' => array('caption' => 'Вентилатор горе', 'uom' => '%', 'logPeriod' => 0, 'readPeriod' => 60),
    );


    /**
     * Изходи на контролера
     */
    public $outputs = array(
        'goalBuildingTemp' => array('caption' => 'Температура на сградата', 'uom' => 'ºC', 'logPeriod' => 3600, 'readPeriod' => 60),
        'floorMode' => array('caption' => 'Мод на отоплението на пода', 'uom' => 'ENUM', 'logPeriod' => 3600, 'readPeriod' => 60),
        'convMode' => array('caption' => 'Мод на отоплението на конвекторите', 'uom' => 'ENUM', 'logPeriod' => 3600, 'readPeriod' => 60),
        'illuminationEast' => array('caption' => 'Осветеност изток', 'uom' => 'ENUM', 'logPeriod' => 3600, 'readPeriod' => 60),
        'illuminationWest' => array('caption' => 'Осветеност запад', 'uom' => 'ENUM', 'logPeriod' => 3600, 'readPeriod' => 60)
    );


    /**
     * Мапинг на входовете и регистрите
     */
    protected $inputRegistryMaps = array('kWhImport|ImportActiveEnergy' => 'monitoring.pa.measurements',
                                         'kWhImportDelta|ImportActiveEnergy|delta' => 'monitoring.pa.measurements',
                                         'coldWater|CumulativeTraffic' => 'monitoring.cw.measurements',
                                         'hotWater|CumulativeTraffic' => 'monitoring.hw.measurements',
                                         'airTempLower' => 'hvac.air_temp_lower_1.value',
                                         'airTempCent' => 'hvac.air_temp_cent_1.value',
                                         'airTempUpper' => 'hvac.air_temp_upper_1.value',
                                         'ventLowerFan' => 'vent.lower_1.fan.speed',
                                         'ventUpperFan' => 'vent.upper_1.fan.speed');


    /**
     * A missing device ID would turn forceSync into a broadcast.
     * Ignore retired tablets with the same name and reject ambiguous matches.
     */
    private function activeDevice()
    {
        $name = $this->driverRec->name ?? '';
        if (trim($name) === '') return null;

        $query = ztm_Devices::getQuery();
        $query->where(array("#name = '[#1#]' AND #state = 'active'", $name));
        $query->show('id,lastSync');
        $query->limit(2);
        $device = $query->fetch();
        if (empty($device->id) || $query->fetch()) {
            ztm_Devices::logNotice("Няма еднозначно активно устройство с име {$name}");

            return null;
        }

        return $device;
    }


    /**
     * Прочитане на входовете
     */
    public function readInputs($inputs, $config, &$persistentState)
    {
        $res = array();

        $device = $this->activeDevice();
        if (!$device) return $res;
        $dId = $device->id;

        foreach ($this->inputRegistryMaps as $iVal => $registry) {

            // Ключът е с една, две или три части - "вход|поле|delta"
            list($input, $reg, $delta) = explode('|', $iVal) + array('', '', '');
            if (!empty($inputs[$input])) {
                $regId = ztm_Registers::fetchField(array("#name = '[#1#]'", $registry));

                if ($rRec = ztm_RegisterValues::get($dId, $regId)) {
                    $val = $rRec->value;
                    // Ако е подадена стойност, търсим в масива иначе приемаме, че е стринг
                    if ($reg) {
                        $valArr = @json_decode($val);
                        if ($valArr === false) {
                            ztm_RegisterValues::logErr('Невалидна стойност на регистъра', $rRec);

                            continue;
                        }

                        if (!isset($valArr)) {
                            ztm_RegisterValues::logWarning('Празна стойност на регистъра', $rRec);

                            continue;
                        }

                        if (!is_array($valArr)) {
                            ztm_RegisterValues::logWarning('В регистъра се очаква валиден масив', $rRec);

                            continue;
                        }

                        if (empty($valArr)) {
//                            ztm_RegisterValues::logDebug('В регистъра се очаква попълнен масив', $rRec);

                            continue;
                        }
                        $valObj = end($valArr);
                        $res[$input] = $valObj->{$reg};

                        // Вземаме делта с предишната стойност
                        if ($delta) {
                            $key = key($valArr);
                            $key--;
                            if ($prevVal = $valArr[$key]) {
                                if (isset($res[$input]) && isset($prevVal->{$reg})) {
                                    $res[$input] -= $prevVal->{$reg};
                                } else {
                                    $res[$input] = null;
                                }
                            } else {
                                $res[$input] = null;
                            }
                        }
                    } else {
                        $res[$input] = $val;
                    }
                }
            }
        }

        $lastSync = !empty($device->lastSync) ? strtotime($device->lastSync) : false;
        $now = time();
        $res['timeSinceLastConnection'] = $lastSync !== false && $lastSync > 0 && $lastSync <= $now ? $now - $lastSync : null;

        return $res;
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
        $device = $this->activeDevice();
        if (!$device) return $resArr;

        $registers = array(
            'goalBuildingTemp' => 'hvac.goal_building_temp',
            'floorMode' => 'glob.floor.mode',
            'convMode' => 'glob.conv.mode',
            'illuminationEast' => 'glob.illumination.east',
            'illuminationWest' => 'glob.illumination.west',
        );
        foreach ($outputs as $oKey => $oVal) {
            if (!isset($registers[$oKey])) continue;
            $regId = ztm_Registers::fetchField(array("#name = '[#1#]' AND #state = 'active'", $registers[$oKey]));
            if (!$regId || !ztm_RegisterValues::fetch(array("#deviceId = [#1#] AND #registerId = [#2#]", $device->id, $regId), 'id', false)) continue;

            ztm_RegisterValues::forceSync($regId, $oVal, $device->id);
            $resArr[$oKey] = $oVal;
        }

        return $resArr;
    }


    /**
     * Добавя нов сензор
     *
     * @param string $name
     *
     * @return int
     */
    public static function addSens($name)
    {
        $me = get_called_class();

        $dInst = cls::get($me);
        expect($dInst);
        $dId = $dInst->getClassId();
        expect($dId);

        $nRec = new stdClass();
        $nRec->name = $name;
        $nRec->driver = $dId;
        $nRec->state = 'active';

        return sens2_Controllers::save($nRec, null, 'IGNORE');
    }
}
