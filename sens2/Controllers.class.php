<?php


/**
 * Мениджър на входно-изходни контролери
 *
 *
 * @category  bgerp
 * @package   sens2
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class sens2_Controllers extends core_Master
{
    /**
     * Необходими плъгини
     */
    public $loadList = 'plg_Created, plg_Rejected, plg_RowTools2, plg_State2, plg_Rejected, plg_RefreshRows, sens2_Wrapper';
    
    
    /**
     * Заглавие
     */
    public $title = 'Контролери';
    
    
    /**
     * Полето "Наименование" да е хипервръзка към единичния изглед
     */
    public $rowToolsSingleField = 'name';
    
    
    /**
     * Заглавие в единичния изглед
     */
    public $singleTitle = 'Контролер';
    
    
    /**
     * Икона за единичния изглед
     */
    public $singleIcon = 'img/16/network-ethernet-icon.png';
    
    
    /**
     * Единичен изглед за контролера
     */
    public $singleLayoutFile = 'sens2/tpl/SingleLayout.shtml';
    
    
    /**
     * Права за писане
     */
    public $canWrite = 'ceo,sens,admin';
    
    
    /**
     * Права за запис
     */
    public $canRead = 'ceo, sens, admin';
    
    
    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'debug';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo,admin,sens';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo,admin,sens';
    
    
    /**
     * Кой може да обновява състоянието на дайвера
     */
    public $canUpdate = 'ceo,admin,sens';
    
    
    /**
     * Кой може да променя състоянието на Условията на доставка
     */
    public $canChangestate = 'sens,admin';
    
    
    /**
     * Масиви за кеширане пер хит на инсталираните портове
     */
    public static $inputs;
    public static $outputs;
    
    
    /**
     * Детайл за входно-изходните портове
     */
    public $details = 'sens2_IOPorts,sens2_Indicators';


    /**
     * Кои полета ще извличаме, преди изтриване на заявката
     */
    public $fetchFieldsBeforeDelete = 'id, name, driver, config, persistentState';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('name', 'identifier(64,utf8)', 'caption=Наименование, mandatory,notConfig');
        $this->FLD('driver', 'class(interface=sens2_ControllerIntf, allowEmpty, select=title)', 'caption=Драйвер,silent,mandatory,notConfig,placeholder=Драйвер');
        $this->FLD('description', 'text(rows=5)', 'caption=Предназначение,notConfig,column=none,hint=Какво следи или управлява контролерът и къде. Видимо за Аида при справки за показанията. Не въвеждайте данни за достъп.');
        $this->FLD('config', 'blob(serialize, compress)', 'caption=Конфигурация,input=none,single=none,column=none');
        $this->FLD('state', 'enum(active=Активен, closed=Спрян)', 'caption=Състояние,input=none');
        $this->FLD('persistentState', 'blob(serialize)', 'caption=Персистентно състояние,input=none,single=none,column=none');
        
        $this->setDbUnique('name');
    }
    
    
    /**
     * Връща инстанция на драйвера за посочения контролер
     */
    public static function getDriver($controllerId, $silent = false)
    {
        static $drivers = array();
        
        if (!isset($drivers[$controllerId])) {
            $rec = self::fetch($controllerId);

            if (!$rec || empty($rec->driver) || !cls::load($rec->driver, true)) {
                if ($silent === true) {

                    return false;
                }

                expect(false, $controllerId, $rec->driver ?? null);
            }

            $drivers[$controllerId] = cls::get($rec->driver);
            $drivers[$controllerId]->driverRec = $rec;
        }
        
        return $drivers[$controllerId];
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = $data->form;
        $rec = $form->rec;
        $exFields = $form->selectFields();
        
        if (!empty($rec->driver)) {
            self::prepareConfigForm($form, $rec);
            $info = sens2_DriverDescriptions::getInfo($rec->driver);
            if ($info !== '') {
                $form->setInfoBeforeField('description', ET::escape($info));
            }
        }
        
        if (!empty($rec->id)) {
            $form->setReadOnly('driver');
            $config = (array) self::fetch($rec->id)->config;
            if (is_array($config)) {
                foreach ($config as $key => $value) {
                    $rec->{$key} = $value;
                }
            }
        } else {
            $fldList = '';
            $newFields = $form->selectFields();
            foreach ($newFields as $name => $fld) {
                if (empty($exFields[$name])) {
                    $fldList .= ($fldList ? '|' : '') . $name;
                }
            }
            if ($fldList) {
                $form->setField('driver', "removeAndRefreshForm={$fldList}");
            } else {
                $form->setField('driver', 'refreshForm');
            }
        }
    }
    
    
    /**
     * Връща активните портове на посочения контролер
     */
    public static function getActivePorts($controllerId, $type = 'all')
    {
        static $ap = array();

        if (empty($ap[$controllerId . '_' . $type])) {
            $ap[$controllerId . '_' . $type] = array();
            $rec = self::fetch($controllerId);
            $drv = self::getDriver($controllerId, true);
            if (!$rec || !$drv) {

                return array();
            }
            
            $ports = array();
            $config = $rec->config ?? null;
            $name = $rec->name ?? '';
            
            if ($type != 'outputs') {
                $ports = $drv->getInputPorts($config);
            }
            
            if ($type != 'inputs') {
                $ports += $drv->getOutputPorts($config);
            }
            
            foreach ($ports as $port => $params) {
                $partName = $port . '_name';
                $partNameValue = $config->{$partName} ?? null;
                if ($partNameValue) {
                    $caption = $port . ' ('. $partNameValue . ')';
                    $title = '$' . $name . '.' . $partNameValue;
                } else {
                    $caption = new stdClass();
                    $caption->title = $port;
                    $portCaption = $params->caption ?? $port;
                    if ($port != $portCaption) {
                        $caption->title .= ' ('. $portCaption . ')';
                    }
                    $caption->attr = array('style' => 'color:#999;');
                    $title = '$' . $name . '.' . $port;
                }
                $partUom = $port . '_uom';
                $res = (object) array('caption' => $caption, 'uom' => $config->{$partUom} ?? null, 'title' => $title);
                $res->uom = $res->uom ?? ($params->uom ?? null);
                
                $ap[$controllerId . '_' . $type][$port] = $res;
            }
        }
        
        return  $ap[$controllerId . '_' . $type];
    }
    
    
    /**
     * Преди подготовка на сингъла
     */
    protected static function on_BeforePrepareSingle(core_Mvc $mvc, &$res, $data)
    {
        $driver = cls::get($data->rec->driver);
        
        if (!$driver->hasDetail) {
            $data->details = arr::make($data->details, true);
            $mvc->details = arr::make($mvc->details, true);
            unset($mvc->details['sens2_IOPorts'], $data->details['sens2_IOPorts']);
        }
    }
    
    
    /**
     * Подготвя конфигурационната форма на посочения драйвер
     */
    public static function prepareConfigForm($form, $rec)
    {
        if (empty($rec->id) && !empty($rec->driver)) {
            $drv = cls::get($rec->driver);
        } else {
            $drv = self::getDriver($rec->id);
        }
        
        $drv->prepareConfigForm($form);
        
        if (!$drv->hasDetail && !$drv->notExpandForm) {
            $ports = $drv->getInputPorts();
            
            if (!$ports) {
                $ports = array();
            }
            
            expect(is_array($ports));
            
            foreach ($ports as $port => $params) {
                $caption = tr($params->caption ?? '');
                $uom = $params->uom ?? '';
                $prefix = $port . ($caption ? " ({$caption})" : '');
                
                $form->FLD($port . '_name', 'identifier(32,utf8)', "caption={$prefix}->Наименование");
                $form->FLD($port . '_uom', 'varchar(16)', "caption={$prefix}->Единица");
                $form->FLD($port . '_scale', 'varchar(255,valid=sens2_Controllers::isValidExpr)', "caption={$prefix}->Скалиране,hint=Въведете функция на X с която да се скалира стойността на входа. Например: `X*|*50|` или `|*X/2`");
                $form->FLD($port . '_update', 'time(suggestions=1 min|2 min|5 min|10 min|30 min,uom=minutes)', "caption={$prefix}->Четене през");
                $form->FLD($port . '_log', 'time(suggestions=1 min|2 min|5 min|10 min|30 min,uom=minutes)', "caption={$prefix}->Логване през");
                if (trim($uom)) {
                    $form->setSuggestions($port . '_uom', arr::combine(array('' => ''), arr::make($uom, true)));
                }
            }
            
            $ports = $drv->getOutputPorts();
            
            if (!$ports) {
                $ports = array();
            }
            
            foreach ($ports as $port => $params) {
                $caption = tr($params->caption ?? '');
                $uom = $params->uom ?? '';
                $prefix = $port . ($caption ? " ({$caption})" : '');
                
                $form->FLD($port . '_name', 'identifier(32,utf8)', "caption={$prefix}->Наименование");
                $form->FLD($port . '_uom', 'varchar(16)', "caption={$prefix}->Единица");
                if (trim($uom)) {
                    $form->setSuggestions($port . '_uom', arr::combine(array('' => ''), arr::make($uom, true)));
                }
            }
        }
    }
    
    
    /**
     * Валидира дали е правилен израза
     */
    public static function isValidExpr($value, &$res)
    {
        if (!trim($value)) {
            
            return;
        }
        
        $value = strtolower(str_replace(' ', '', $value));
        $value = preg_replace('/(^|[^a-z0-9])x([^a-z0-9]|$)/', '$1X$2', $value);
        
        if (strpos($value, 'X') === false) {
            $res['error'] = 'В израза трябва да се съдържа променливата `X`';
        } elseif (preg_match('/ХХ/', $value)) {
            $res['error'] = 'Между променливите трябва да има аритметични операции';
        } elseif (!str::prepareMathExpr(str_replace('X', '1', $value))) {
            $res['error'] = 'Невалиден израз за скалиране';
        } else {
            $res['value'] = str_replace(array('+', '-', '*', '/'), array(' + ', ' - ', ' * ', ' / '), $value);
        }
    }
    
    
    /**
     * Изпълнява се след въвеждането на данните от заявката във формата
     */
    public function on_AfterInputEditForm($mvc, $form)
    {
        if ($form->isSubmitted() && !empty($form->rec->driver)) {
            $drv = cls::get($form->rec->driver);
            $drv->checkConfigform($form);
            if (!$form->gotErrors()) {
                $configFields = array_keys($form->selectFields("(#input == 'input' || #input == '') && !#notConfig"));
                $form->rec->config = new stdClass();
                foreach ($configFields as $field) {
                    $form->rec->config->{$field} = $form->rec->{$field};
                }
            }
        }
    }


    /**
     * Изпълнява се след запис на перо
     * Предизвиква обновяване на обобщената информация за перата
     */
    protected static function on_AfterSave($mvc, $id, $rec)
    {
        if (!empty($rec->driver)) {
            $drv = cls::get($rec->driver);
            $drv->afterUpdateController($rec, false);
        }
    }


    /**
     * След изтриване в детайла извиква събитието 'AfterUpdateDetail' в мастъра
     */
    public static function on_AfterDelete($mvc, &$numRows, $query, $cond)
    {
        // След изтриване, форсираме преизчисляването на консумациите
        foreach ($query->getDeletedRecs() as $rec) {
            if (!empty($rec->driver)) {
                $drv = cls::get($rec->driver);
                $drv->afterUpdateController($rec, true);
            }
        }
    }

    

    /**
     * Изпълнява се след подготовката на единичния тулбар
     */
    public function on_AfterPrepareSingleToolbar($mvc, $res, $data)
    {
        if ($mvc->haveRightFor('update', $data->rec)) {
            $data->toolbar->addBtn('Обновяване', array($mvc, 'updateInputs', $data->rec->id), 'ef_icon=img/16/arrow_refresh.png,title=Обновяване на състоянието');
            $drv = self::getDriver($data->rec->id);
            if(cls::existsMethod($drv, 'showState')) {
                $data->toolbar->addBtn('Състояние', array($mvc, 'showState', $data->rec->id), 'ef_icon=img/16/Business-Survey-icon.png,title=Показване на състоянието');
            }
        }
    }


    /**
     *
     */
    public function act_ShowState()
    {
        $this->requireRightFor('update');
        
        expect($id = Request::get('id', 'int'));
        
        expect($rec = self::fetch($id));
        
        $drv = self::getDriver($id);

        return $drv->showState($rec->config);
    }
    
    
    /**
     * Обновява стойностите на посочения контролер
     */
    public function act_UpdateInputs()
    {
        $this->requireRightFor('update');
        
        expect($id = Request::get('id', 'int'));
        
        expect($rec = self::fetch($id));
        
        $drv = self::getDriver($id);
        
        $ports = $drv->getInputPorts($rec->config);
        $force = array();
        
        foreach ($ports as $name => $def) {
            if ((($def->readPeriod ?? 0) > 0) || (($def->logPeriod ?? 0) > 0)) {
                $force[$name] = $name;
            }
        }
        
        $res = $this->updateInputs($id, $force, false);
        
        return new Redirect(array($this, 'Single', $id), "|Обновени са|* <b>{$res}</b> |входа на контролера");
    }
    
    
    /**
     * Обновява стойностите на входовете за посочения контролер
     * Новите стойности се записват в sens2_Ports, а тези, за които е дошло време се логват
     *
     * @param $id       int    id на контролер
     * @param $force    array  Масив с портове, които задължително трябва да бъдат обновени
     * @param $sav      bool   Дали да се запишат стойностите в dataLog
     */
    public function updateInputs($id, $force = array(), $save = true)
    {
        $save = true;
        
        expect($rec = self::fetch($id));
        
        $Driver = self::getDriver($id, true);

        if (!$Driver) {
            self::logWarning('Липсва или не може да бъде зареден драйверът на контролера', $id);

            return 0;
        }
        
        $ports = $Driver->getInputPorts($rec->config);
        
        $nowMinutes = round(time() / 60) + $id;
        
        $inputs = $force;

        $log = array();
        
        $updatedCnt = 0;
        
        if (is_array($ports)) {
            foreach ($ports as $port => $params) {
                $updateMinutes = abs(round(($params->readPeriod ?? 0) / 60));
                if ($updateMinutes && ($nowMinutes % $updateMinutes) == 0) {
                    $inputs[$port] = $port;
                }
                
                $logMinutes = abs(round(($params->logPeriod ?? 0) / 60));
                if ($logMinutes && ($nowMinutes % $logMinutes) == 0) {
                    $inputs[$port] = $port;
                    $log[$port] = $port;
                }
            }
        }
        
        if (is_array($inputs) && countR($inputs)) {
            
            // Прочитаме състоянието на входовете от драйвера
            if (!empty($rec->persistentState)) {
                $hash = md5(serialize($rec->persistentState));
            }
            
 
            // Вземаме лок, ако е IP
            $lockKey = self::getLockKey($rec);
            if($lockKey) {
                    if(core_Locks::obtain($lockKey, 3, 15, 5)) {
                        $values = $Driver->readInputs($inputs, $rec->config, $rec->persistentState);
                        core_Locks::release($lockKey);
                    } else {
                        $values = self::setLockError($inputs);
                    }
            } else {
               $values = $Driver->readInputs($inputs, $rec->config, $rec->persistentState);
            }
            
 
            // Ако перманентното състояние е променено - записва го
            if (!empty($rec->persistentState) && ($hash != md5(serialize($rec->persistentState)))) {
                self::save($rec, 'persistentState');
            }
            
            foreach ($inputs as $port) {
                
                // Текущото време
                $time = dt::now();
                
                if (is_array($values)) {
                    $value = $values[$port] ?? null;
                    if (is_object($value)) {
                        $time = $value->lastValue ?? $time;
                        $value = $value->value ?? null;
                    }
                } else {
                    // Ако не получим масив със стойности, приемаме, че сме получили грешка
                    // и размножаваме грешката за всички входове на контролера
                    $value = $values;
                }
                
                // Скалиране на стойността
                if (($expr = ($ports[$port]->scale ?? null)) && is_numeric($value)) {
                    $expr = str_replace(array('X', 'x', 'Х', 'х'), array($value, $value, $value, $value), $expr);
                    $value = str::calcMathExpr($expr);
                }
                
                // Обновяваме индикатора за стойността на текущия контролерен порт
                $indicatorId = sens2_Indicators::setValue($rec->id, $port, $value, $time);
                
                if ($indicatorId) {
                    $updatedCnt++;
                }
                
                // Ако е необходимо, записваме стойноста на входа в дата-лог-а
                if (!empty($log[$port]) && $indicatorId && $save) {
                    sens2_DataLogs::addValue($indicatorId, $value, $time);
                }
            }
        }
        
        return $updatedCnt;
    }
    
    /**
     * Връща масив с грешки, поради невъзможност за заключване
     */
    public static function setErrorLock($inputs)
    {
        $values = array();
        foreach($inputs as $port => $dummy)
        {
            $values[$port] = "#Unable to obtine a lock for $lockKey";
        }

        return $values;
    }
    
    
    /**
     * Задава стойност на физически изход. Те се записва и в модела.
     */
    public static function setOutput($output, $value)
    {
        // Тестовата инсталация не управлява истинските контролери
        if (defined('DEV_SERVER') && (DEV_SERVER === true)) {
            return 'Тестова инсталация - изходът не е зададен';
        }

        $value = round($value, 4);
        
        // Парсраме входа и получаваме името на контролера и изхода
        list($ctrName, $name) = array_pad(explode('.', ltrim((string) $output, '$'), 2), 2, '');
        
        // Вземаме записа на контролера
        $rec = self::fetch(array("#name = '[#1#]'", $ctrName));
        
        if ($rec) {
            // Вземаме драйвера
            $drv = self::getDriver($rec->id);
            
            // Вземаме му всички изходни портове
            $ports = $drv->getOutputPorts($rec->config);
            
            foreach ($ports as $p => $pObj) {
                $part = $p . '_name';
                if ($p == $name || ($rec->config->{$part} ?? null) == $name) {
                    $portName = $p;
                    break;
                }
            }
            
            if ($portName) {
                $sets = array($portName => $value);
                
                if (!empty($rec->persistentState)) {
                    $hash = md5(serialize($rec->persistentState));
                }

                // Вземаме лок, ако е IP
                $lockKey = self::getLockKey($rec);
                
                if($lockKey) {
                    if(core_Locks::obtain($lockKey, 3, 15, 5)) {
                        $res = $drv->writeOutputs($sets, $rec->config, $rec->persistentState);
                        core_Locks::release($lockKey);
                    } else {

                        return "Unable to get lock for {$lockKey}";
                    }
                } else {
                    $res = $drv->writeOutputs($sets, $rec->config, $rec->persistentState);
                }

                if (!empty($rec->persistentState) && $hash != md5(serialize($rec->persistentState))) {
                    self::save($rec, 'persistentState');
                }
            }
        }

        $value = true;
        
        // Връщаме грешка, ако има
        if (!isset($res[$portName])) {
            $value = "Output setting error";
        } elseif (($res[$portName] !== true && $res[$portName] !== 1)) {
            $value = $res[$portName];
        }
        
        // Записване стойността в индикаторите
        if (!empty($rec->id) && $portName) {
            sens2_Indicators::setValue($rec->id, $portName, $value, dt::verbal2mysql());
        }
        
        // За да връщаме true при числени стойности
        if(is_numeric($value)) {
            $value = true;
        }
        
        return $value;
    }

    /**
     * Взема клуча за заключване, ако е дефинирано ИП
     */
    public static function getLockKey($rec)
    {
        $lockKey = null;

        if(isset($rec->config->ip)) {
            $lockKey = 'IP:' . $rec->config->ip;
        }

        return $lockKey;
    }
    
    
    /**
     * Показваме актуални данни за всеки от параметрите
     *
     * @param core_Mvc $mvc
     * @param stdClass $row
     * @param stdClass $rec
     */
    public static function on_AfterRecToVerbal($mvc, $row, $rec, $fields)
    {
        if (isset($fields['-single'])) {
            $row->driverInfo = sens2_DriverDescriptions::getInfo($rec->driver ?? null);
            $Driver = cls::get($rec->driver);
            $path = $Driver->getPicture($rec->config);
            if (!$path) {
                $path = 'sens2/img/generic-plc.png';
            }
            $path = getFullPath($path);
            $pic = new thumb_Img($path, 600, 360, 'path');
            $row->picture = $pic->createImg();
        }
    }
    
    
    /**
     * Стартира се на всяка минута от cron-a
     * Извиква по http sens2_Sensors->act_Process
     * за всеки 1 драйвер като предава id и key - ключ,
     * базиран на id на драйвера и сол
     */
    public function cron_Update()
    {
        $query = self::getQuery();
        $query->where("#state = 'active'");
        $cnt = $query->count();
        $mustSleep = false;

        if (!$cnt) {
            
            return ;
        }
        
        $sleepNanoSec = round(min(0.5, 35 / $cnt) * 1000000000); // 1000_000_000

        $res = '';
        while ($rec = $query->fetch("#state = 'active'")) {
            if ($mustSleep) {
                time_nanosleep(0, $sleepNanoSec);
            }
            
            $url = toUrl(array($this, 'Update', str::addHash($rec->id)), 'absolute');
            
            $curl = curl_init();
            curl_setopt($curl, CURLOPT_URL, $url);
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_HEADER, false);
            curl_setopt($curl, CURLOPT_FORBID_REUSE, true);
            curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($curl, CURLOPT_HTTPHEADER, array('Connection: close'));
            $data = @curl_exec($curl);
            @curl_close($curl);
            
            // $data = file_get_contents($url);
            if ($data !== false) {
                $res .= '<li>' . $data . '</li>';
            } else {
                $res .= '<li style="color: red;">Грешка при обновяване на контролер #' . $rec->id . '</li>';
            }

            $mustSleep = true;
        }
        
        if (Request::get('forced')) {
            echo $res;
        }
    }
    
    
    /**
     * За да не могат да се изтриват активните контролери
     */
    public static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if ($action == 'delete') {
            if ($rec && $rec->state != 'closed') {
                $res = 'no_one';
            }
        }
    }
    
    
    /**
     * Филтър на on_AfterPrepareListFilter()
     * Малко манипулации след подготвянето на формата за филтриране
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    public static function on_BeforePrepareListRecs($mvc, &$res, $data)
    {
        $data->query->orderBy('#createdOn', 'DESC');
    }


    /**
     * Подготовка на филтър формата
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->view = 'horizontal';
        $data->listFilter->setField('driver', 'placeholderType=all');
        $data->listFilter->showFields = 'name, driver';
        $data->listFilter->input(null, 'silent');

        if (isset($data->listFilter->rec->driver)) {
            $data->query->where(array("#driver = '[#1#]'", $data->listFilter->rec->driver));
        }

        if (isset($data->listFilter->rec->name)) {
            $data->query->where(array("LOWER(#name) LIKE '%[#1#]%'", mb_strtolower($data->listFilter->rec->name)));
        }

        $data->listFilter->fields['driver']->refreshForm = 'refreshForm';

        $data->query->orderBy('id', "DESC");
    }
    
    
    /**
     * Приема id и key - базиран на драйвера и сол
     * Затваря връзката с извикващия преждевременно.
     * Инициализира обект $driver
     * и извиква $driver->process().
     */
    public function act_Update()
    {
        $id = str::checkHash(Request::get('id', 'varchar'));
        
        if (!$id && haveRole('debug')) {
            $id = Request::get('device', 'int');
        }
        
        if (!$id) {
            echo 'Controllers::Update - miss id on ' . dt::now();
            core_App::shutdown();
        }
        
        echo "Controllers::Update for device with id={$id} started on " . dt::now();
        
        if (!haveRole('debug')) {
            core_App::flushAndClose();
        }
        
        if (!defined('BGERP_MYSQL_SESSION') || BGERP_MYSQL_SESSION !== true) {
            // Освобождава манипулатора на сесията. Ако трябва да се правят
            // записи в сесията, то те трябва да се направят преди shutdown()
            core_Session::pause();
        }
        
        
        if ($id) {
            echo ' Starting...';
            
            // Извършваме обновяването "на сянка""
            $this->updateInputs($id);
        }
        
        core_App::shutdown();
    }


    /**
     * Извиква се от крона. Премахва изтеклите връзки
     */
    public function cron_RemoveExpiredRecords()
    {
        // Датата към момента от когато на сетне пазим индикаторите
        $dateToKeepIndicators = dt::addSecs(-sens2_Setup::get('TIME_TO_KEEP_INDICATORS'));
        
        // Изтриваме всички изтекли записи на индикаторите
        $delInd = sens2_DataLogs::delete("#time < '{$dateToKeepIndicators}'");

        // Датата към момента от която пазим логовете
        $dateToKeepLogs = dt::addSecs(-sens2_Setup::get('TIME_TO_KEEP_LOGS'));

        // Изтриваме всички изтекли записи на индикаторите
        $delLog = sens2_script_Logs::delete("#createdOn < '{$dateToKeepLogs}'");

        
        return "Бяха изтрити {$delInd} записа на индикатори и {$delLog} записа в логовете на sens2";
    }
}
