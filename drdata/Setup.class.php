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
        $oldClassNames = array('bglocal_HScode', 'saft_HScode');
        $newClassName = 'drdata_HScode';
        
        // Използвайте 'cnCode' за самия код или 'title' за описанието на стоката
        $newSelectField = 'cnCode';
        $oldSelectFields = array('name', 'code');
        
        $Classes = cls::get('core_Classes');
        $newClassId = core_Classes::getId($newClassName);
        if (!$newClassId) {
            return;
        }
        
        $oldClassIds = array();
        foreach ($oldClassNames as $name) {
            $id = $Classes->fetchField(array("#name = '[#1#]'", $name), 'id');
            if ($id) {
                $oldClassIds[] = (int) $id;
            }
        }
        
        $Params = cls::get('cat_Params');
        $query = $Params->getQuery();
        $query->where(array("#driverClass = [#1#]", cond_type_Key::getClassId()));
        
        while ($rec = $query->fetch()) {
            $changed = false;
            $isHsCode = ($rec->sysId === 'hsCode' || stripos($rec->name, 'HS') !== false);
            
            // 1. Проверка и подмяна на класа (mvc / class / classId)
            $targetFields = array('mvc', 'class', 'classId');
            foreach ($targetFields as $f) {
                if (isset($rec->{$f})) {
                    $val = $rec->{$f};
                    if (in_array((int) $val, $oldClassIds, true) || in_array($val, $oldClassNames, true)) {
                        $rec->{$f} = is_numeric($val) ? $newClassId : $newClassName;
                        $changed = true;
                        $isHsCode = true;
                    } elseif ((int) $val === (int) $newClassId || $val === $newClassName) {
                        $isHsCode = true;
                    }
                }
            }
            
            // 2. Подмяна на полето за избор (select) в директното поле
            if ($isHsCode && isset($rec->select) && in_array($rec->select, $oldSelectFields, true)) {
                $rec->select = $newSelectField;
                $changed = true;
            }
            
            // 3. Подмяна вътре в сериализирани масиви (params / options / driverData)
            foreach (array('params', 'options', 'driverData') as $container) {
                if (!empty($rec->{$container}) && is_array($rec->{$container})) {
                    $arrIsHsCode = $isHsCode;
                    
                    foreach ($targetFields as $f) {
                        if (isset($rec->{$container}[$f])) {
                            $val = $rec->{$container}[$f];
                            if (in_array((int) $val, $oldClassIds, true) || in_array($val, $oldClassNames, true)) {
                                $rec->{$container}[$f] = is_numeric($val) ? $newClassId : $newClassName;
                                $changed = true;
                                $arrIsHsCode = true;
                            } elseif ((int) $val === (int) $newClassId || $val === $newClassName) {
                                $arrIsHsCode = true;
                            }
                        }
                    }
                    
                    if ($arrIsHsCode && isset($rec->{$container}['select']) && in_array($rec->{$container}['select'], $oldSelectFields, true)) {
                        $rec->{$container}['select'] = $newSelectField;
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
}
