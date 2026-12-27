<?php


/**
 * Хост по подразбиране за изпращач
 */
defIfNot('SENDER_HOST', 'localhost');


/**
 * Стандартен и-мейл на изпращача
 */
defIfNot('SENDER_EMAIL', 'team@example.com');


/**
 * Стандартен код на държавата
 */
defIfNot('COUNTRY_PHONE_CODE', '359');


/**
 * Избягвани под-стрингове при парсиране на вход. писма
 */
defIfNot('DRDATA_AVOID_IN_EXT_ADDRESS', '');


/**
 * Хипервръзки за телефоните -> Desktop устройства
 */
defIfNot('TEL_LINK_WIDE', 'yes');


/**
 * Хипервръзки за телефоните -> Mobile устройства
 */
defIfNot('TEL_LINK_NARROW', 'yes');


/**
 * Кеширане на информацията за VAT номерата
 */
defIfNot('DRDATA_VAT_TTL', 2 * core_DateTime::SECONDS_IN_MONTH);


/**
 * Кеширане на информацията за EORI номерата
 */
defIfNot('DRDATA_EORI_TTL', 2 * core_DateTime::SECONDS_IN_MONTH);


/**
 * До колко време след последното използване да се проверяват
 */
defIfNot('DRDATA_LAST_USED_EXP', core_DateTime::SECONDS_IN_MONTH);


/**
 * class drdata_Setup
 *
 * Инсталиране/Деинсталиране на
 * доктор за адресни данни
 *
 *
 * @category  vendors
 * @package   drdata
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class drdata_Setup extends core_ProtoSetup
{
    /**
     * Версия на пакета
     */
    public $version = '0.1';
    
    
    /**
     * Мениджър - входна точка в пакета
     */
    public $startCtr = 'drdata_Countries';
    
    
    /**
     * Екшън - входна точка в пакета
     */
    public $startAct = 'default';
    
    
    /**
     * Описание на модула
     */
    public $info = 'Готови данни и типове от различни области';
    
    
    /**
     * Описание на конфигурационните константи
     */
    public $configDescription = array(
        'SENDER_HOST' => array('identifier', 'mandatory, caption=Настройки на проверителя на имейл адреси->Хост'),
        'SENDER_EMAIL' => array('email', 'mandatory, caption=Настройки на проверителя на имейл адреси->`От` имейл'),
        'COUNTRY_PHONE_CODE' => array('int', 'mandatory, caption=Код на държава по подразбиране->Код'),
        'DRDATA_AVOID_IN_EXT_ADDRESS' => array('text', 'caption=Избягвани думи при извличане на адресни данни от текст->Стрингове'),
        'TEL_LINK_WIDE' => array('enum(none=Няма,
                                                   yes=Да,)', 'caption=Хипервръзки за телефоните->Desktop'),
        
        'TEL_LINK_NARROW' => array('enum(none=Няма,
                                                   yes=Да,)', 'caption=Хипервръзки за телефоните->Mobile'),
        'DRDATA_VAT_TTL' => array('time(suggestions=1 месец|2 месеца|3 месеца|4 месеца|6 месеца|12 месеца)', 'mandatory, caption=Кеширане на информацията за VAT номерата->Време'),
        'DRDATA_EORI_TTL' => array('time(suggestions=1 месец|2 месеца|3 месеца|4 месеца|6 месеца|12 месеца)', 'mandatory, caption=Кеширане на информацията за EORI номерата->Време'),
        'DRDATA_LAST_USED_EXP' => array('time(suggestions=1 месец|2 месеца|3 месеца|4 месеца|6 месеца|12 месеца)', 'mandatory, caption=Ограничение за проверка след последно използване->Време'),
    
    );
    
    
    /**
     * Списък с мениджърите, които съдържа пакета
     */
    public $managers = array(
        'drdata_CountryGroups',
        'drdata_Countries',
        'drdata_IpToCountry',
        'drdata_DialCodes',
        'drdata_PhoneCache',
        'drdata_Vats',
        'drdata_Eori',
        'drdata_Domains',
        'drdata_Languages',
        'drdata_bg_Places',
        'drdata_CanonizedStrings',
        'drdata_VatRegister',
        'drdata_HScode',
        'migrate::fixPhoneCachePartialNumbers2637',
        'migrate::forceSyncVatRegister2647',
        'migrate::fixHScodeSelect2613',
        
    );


    /**
     * Настройки за Cron
     */
    public $cronSettings = array(
        array(
            'systemId' => 'SyncVatRegisterWithNra',
            'description' => 'Синхронизиране на регистрираните по ЗДДС лица с бюлетина на НАП',
            'controller' => 'drdata_VatRegister',
            'action' => 'SyncWithNra',
            'period' => 1440,
            'offset' => 660,
            'timeLimit' => 900
        ),
    );


    /**
     * Изчиства и старите частични резултати без регионален код по подразбиране
     */
    public static function fixPhoneCachePartialNumbers2637()
    {
        drdata_PhoneCache::delete('1=1');
    }


    /**
     * Първоначално зареждане на регистъра по ЗДДС, без да се чака дневното пускане
     */
    public static function forceSyncVatRegister2647()
    {
        $callOn = dt::addSecs(120);
        core_CallOnTime::setOnce('core_Cron', 'forceProcess', 'SyncVatRegisterWithNra', $callOn);
    }


    /**
     * Миграция за подмяна на старите HScode класове и полета в параметрите
     */
    public function fixHScodeSelect2613()
    {
        // drdata се инсталира преди cat и cond. При липсващ каталог няма стари параметри.
        $Params = cls::get('cat_Params');
        $driverId = cond_type_Key::getClassId();
        if (!$driverId || !$Params->db->tableExists($Params->dbTableName)) {
            return;
        }

        $newClassName = 'drdata_HScode';
        $newClassId = core_Classes::getIdByClassName($newClassName);
        expect($newClassId, 'Липсва регистрация на drdata_HScode');
        $classes = array($newClassName => $newClassName, $newClassId => $newClassId);
        foreach (array('bglocal_HScode', 'saft_HScode') as $name) {
            $classes[$name] = $newClassName;
            $id = core_Classes::fetchField(array("#name = '[#1#]'", $name), 'id');
            if ($id) {
                $classes[$id] = $newClassId;
            }
        }

        $query = $Params->getQuery();
        $query->where(array("#driverClass = [#1#]", $driverId));
        
        while ($rec = $query->fetch()) {
            // Имена като RoHS не са доказателство за връзка с митнически код.
            $isHsCode = ($rec->sysId ?? null) === 'hsCode';
            $changed = $this->updateHsCodeFields($rec, $isHsCode, $classes);
            foreach (array('params', 'options', 'driverData') as $container) {
                if (!empty($rec->{$container}) && is_array($rec->{$container})) {
                    $fields = (object) $rec->{$container};
                    $nestedHsCode = $isHsCode;
                    if ($this->updateHsCodeFields($fields, $nestedHsCode, $classes)) {
                        $rec->{$container} = (array) $fields;
                        $changed = true;
                    }
                }
            }

            if ($changed) {
                $Params->save($rec);
            }
        }

        // Изчистване на кеша на параметрите
        core_Cache::removeByType('cat_Params');
    }

    /**
     * Изричният клас има предимство пред наследеното от параметъра предназначение.
     */
    private function updateHsCodeFields($fields, &$isHsCode, $classes)
    {
        $changed = false;
        $recognized = null;
        foreach (array('mvc', 'class', 'classId') as $key) {
            $value = $fields->{$key} ?? null;
            if (empty($value) || !is_scalar($value)) {
                continue;
            }
            if (!isset($classes[$value])) {
                $recognized = $recognized ?? false;
                continue;
            }
            $recognized = true;
            if ((string) $classes[$value] !== (string) $value) {
                $fields->{$key} = $classes[$value];
                $changed = true;
            }
        }

        $isHsCode = $recognized ?? $isHsCode;
        if ($isHsCode && in_array($fields->select ?? null, array('name', 'code'), true)) {
            $fields->select = 'cnCode';
            $changed = true;
        }

        return $changed;
    }
}
