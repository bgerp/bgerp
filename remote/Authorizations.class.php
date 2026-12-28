<?php 

/**
 * Оторизации от и към външни услуги
 *
 *
 * @category  bgerp
 * @package   remote
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 20165 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class remote_Authorizations extends embed_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Оторизации на отдалечени системи';
    
    
    /**
     * Интерфейс на драйверите
     */
    public $driverInterface = 'remote_ServiceDriverIntf';
    
    
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Оторизация';
    
    
    /**
     * Разглеждане на листов изглед
     */
    public $canSingle = 'powerUser';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'crm_Wrapper, plg_Created, plg_State2, plg_RowTools2';
    
    
    /**
     * Текущ таб
     */
    public $currentTab = 'Профили';
    
    
    /**
     * Кой има право да чете?
     */
    public $canRead = 'powerUser';
    
    
    /**
     * Кой може да пише?
     */
    public $canWrite = 'powerUser';
    
    
    /**
     * Кой може да променя състоянието?
     */
    public $canChangestate = 'powerUser';
    
    
    /**
     * Колонки в листовия изглед
     */
    public $listFields = 'userId,url,auth=Оторизация,state,createdOn,createdBy';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('userId', 'user', 'caption=Потребител,mandatory,smartCenter');
        $this->FLD('url', 'url', 'caption=Услуга,mandatory,smartCenter');
        $this->FLD('data', 'blob(serialize,compress)', 'caption=Състояние,column=none,single=none,input=none');
        $this->FNC('auth', 'varchar', 'caption=Оторизация,smartCenter');
        
        $this->setDbUnique('url,userId');
    }
    
    
    /**
     * Class API
     * Връща заявка за модела remote_Authorizations, настоена да филтрира активните записи
     */
    public static function getFiltredQuery($classes = array(), $userId = null)
    {
        if (is_scalar($classes)) {
            $classes = array(core_Classes::getId($classes) => $classes);
        }
        
        $query = remote_Authorizations::getQuery();
        if (countR($classes)) {
            $query->where('#driverClass IN (' . implode(',', array_keys($classes)) . ')');
        }
        $query->where('#state = "active"');
        if ($userId !== null) {
            $query->where('#userId = ' . (int) $userId);
        }
        
        return $query;
    }
    
    
    public static function on_BeforeSave($mvc, &$id, $rec)
    {
        $rec->url = self::canonizeUrl($rec->url);
    }
    
    
    /**
     * Изпълнява се след подготовката на формата за филтриране
     */
    public static function on_AfterPrepareEditform($mvc, $res, $data)
    {
        $form = $data->form; // bp($form);
        $rec = $form->rec;
        
        $form->setDefault('userId', core_Users::getCurrent());
        
        if (!haveRole('admin')) {
            $form->setReadonly('userId');
        }
        
        if (empty($rec->driverClass)) {
            $form->setField('url', 'input=none');
        }
        
        $form->setField('url', 'caption=URL');
        
        $form->setField('driverClass', 'removeAndRefreshForm=url');
    }
    
    
    /**
     * След подготовката на заглавието на формата
     */
    public static function on_AfterPrepareEditTitle($mvc, &$res, &$data)
    {
        $data->form->title = 'Свързване на онлайн услуга';
    }
    
    
    /**
     * Подготовка на филтър формата
     */
    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        if (!haveRole('admin, ceo')) {
            $cu = core_Users::getCurrent();
            $data->query->where(array("#userId = '[#1#]'", $cu));
        }
    }
    
    
    /**
     * Връща канонично URL
     */
    public static function canonizeUrl($url)
    {
        return trim(strtolower(rtrim($url, '/')));
    }
    
    
    /**
     * Подготвя детайла с оторизациите в профила
     */
    public static function prepareAuthorizationsList($data)
    {
        $userId = $data->masterData->rec->userId;
        
        if ($userId != core_Users::getCurrent()) {
            if (!haveRole('admin, ceo')) {
                
                return ;
            }
        }
        
        $data->action = 'list';
        
        $mvc = cls::get(__CLASS__);
        
        // Създаваме заявката
        $data->query = $mvc->getQuery();
        $data->query->where("#userId = {$userId}");
        
        // Подготвяме полетата за показване
        $data->listFields = arr::make('url=Услуга,auth=Оторизация,state=Състояние');
        
        // Подготвяме навигацията по страници
        $mvc->prepareListPager($data);
        
        // Подготвяме записите за таблицата
        $mvc->prepareListRecs($data);
        
        // Подготвяме редовете на таблицата
        $mvc->prepareListRows($data);
        
        if (haveRole('powerUser') && (core_Users::getCurrent() == $data->masterData->rec->userId)) {
            $data->masterData->toolbar->addbtn(
                'Свързване',
                array('remote_Authorizations', 'add', 'ret_url' => true),
                'row=2,ef_icon=img/16/checked-blue.png,title=Свързване на онлайн услуги'
            );
        }
    }
    
    
    /**
     * Рендира детайла с оторизациите в профила
     */
    public static function renderAuthorizationsList($data)
    {
        if (arr::count($data->recs ?? null)) {
            $mvc = cls::get(__CLASS__);
            
            $tpl = $mvc->renderList($data);
            
            return $tpl;
        }
    }


    /**
     * Връща наличните оторизирани системи, като опции
     *
     * @param string $driver  - системи с кой драйвер
     * @param null $userId    - ид на потребител
     * @return array $options - опции за избор
     */
    public static function getSystemOptions($driver = 'remote_BgerpDriver', $userId = null)
    {
        $options = array();

        // Ако не е инсталиран пакета, или няма потребител не се прави нищо
        if (!core_Packs::isInstalled('remote')) return $options;
        $userId = isset($userId) ? $userId : core_Users::getCurrent();
        if(!isset($userId)) return $options;

        // Филтър на оторизираните системи по драйвер и потребител
        $Driver = cls::get($driver);
        $query = self::getQuery();
        $query->where("#userId = {$userId} AND #driverClass = {$Driver->getClassId()}");

        // Ако има такива с даден достъп, добавят се към опциите
        while ($rec = $query->fetch()){
            if(is_object($rec->data) && !empty($rec->data->lKeyCC)) {
                $options[$rec->id] = type_Varchar::escape($rec->url);
            }
        }

        return $options;
    }


    /**
     * Връща първата система, за която посочения потребител има оторизация и тя отговаря на критериите
     */
    public static function getSystemId($url = '', $driver = 'remote_BgerpDriver', $userId = null)
    {
        if (core_Packs::isInstalled('remote')) {
            if (!$userId) {
                $userId = core_Users::getCurrent();
            }
            
            if (!$userId) {
                
                return;
            }
            
            $query = self::getQuery();
            
            while ($rec = $query->fetch(array("#url LIKE '%[#1#]%' AND #userId = {$userId}", $url))) {
                if (is_object($rec->data) && !empty($rec->data->lKeyCC)) {
                    
                    return $rec->id;
                }
            }
        }
    }
    
    
    /**
     * Връща URL към отдалечена машина, което изпълнява логване и след него - подаденото URL
     */
    public static function getRemoteUrl($systemId, $url)
    {
        $url = toUrl($url);
        
        $rec = self::fetch($systemId);
        if (strpos($url, EF_APP_NAME)) {
            list($p, $url) = explode(EF_APP_NAME, $url, 2);
        }
        $url = rtrim($rec->url, '/') . '/' . ltrim($url, '/');
        
        $res = array('remote_BgerpDriver', 'Autologin', $systemId, 'url' => $url);
        
        return $res;
    }
    
    
    /**
     * Изпраща съобщения за непрочетени известия на потребителите
     */
    public function cron_AlertForNotifications()
    {
        // Тестовата инсталация не праща до истинските потребители
        if (defined('DEV_SERVER') && (DEV_SERVER === true)) {
            return ;
        }

        // Имена за различните видове нотификации
        $mapNames = array('normal' => '', 'warning' => 'urgent', 'alert' => 'critical');
        
        // Извличаме, кои потребители имат гейтове за изпращане на съобщения
        $classes = core_Classes::getOptionsByInterface('remote_SendMessageIntf');

        if (!countR($classes)) {
            
            return;
        }

        $remoteDrivers = $remoteNoDriversArr = array();

        // Подреждаме с по-голям приоритет, класовете, които нямат remote_ServiceDriverIntf
        foreach ($classes as $classId => $className) {
            if (cls::haveInterface('remote_ServiceDriverIntf', $classId)) {
                $remoteDrivers[$classId] = $className;
            } else {
                $remoteNoDriversArr[$classId] = $className;
            }
        }
        $newClassesArr = $remoteNoDriversArr + $remoteDrivers;

        foreach ($newClassesArr as $classId => $className) {

            $haveRemote = !array_key_exists($classId, $remoteNoDriversArr);

            if ($haveRemote) {
                $userSenders = array();
                $query = self::getFiltredQuery($classes);
                while ($rec = $query->fetch()) {
                    $userSenders[$rec->userId][] = $rec;
                }
                if (!countR($userSenders)) {
                    log_System::add('remote_Authorizations', 'Няма потребители с услуги за изпращане на съобщения', null, 'info');

                    continue;
                }
            } else {
                $userSenders = core_Users::getByRole('powerUser');
                foreach ($userSenders as $uId) {
                    $userSenders[$uId] = array();
                    $userSenders[$uId][] = $uId;

                }
            }

            $lastPortalSeen = array();

            // Махаме тези потребители, които са били активни допреди 2 минути
            $before2min = dt::addSecs(-180);
            foreach ($userSenders as $userId => $rec) {
                $uRec = core_Users::fetch($userId);
                if ($uRec->lastActivityTime > $before2min) {
                    unset($userSenders[$userId]);
                } else {
                    $lastPortalSeen[$userId] = bgerp_LastTouch::get('portal', $userId);
                }
            }
            if (!countR($userSenders)) {
                log_System::add('remote_Authorizations', 'Няма потребители с услуги за изпращане на съобщения, които не са били активни в последните 3 минути.', null, 'info');

                continue;
            }

            // Обикаля по всички известия от последните 48 часа, което не са затворени
            $ntfs = $ntfsMsg = array();
            $nQuery = bgerp_Notifications::getQuery();
            $last48hours = dt::addSecs(-48 * 3600);
            $nQuery->where("#state = 'active' AND #activatedOn > '{$last48hours}' AND #userId IN (" . implode(',', array_keys($userSenders)) . ')');
            while ($nRec = $nQuery->fetch()) {

                // Прескачаме тези, които са по-стари от последното виждане на портала
                if ($lastPortalSeen[$nRec->userId] > $nRec->activatedOn) {
                    continue;
                }

                // Правим масив по потребители, приоритети и време на най-старото известие
                if (!isset($ntfs[$nRec->userId][$nRec->priority])) {
                    $ntfs[$nRec->userId][$nRec->priority] = $nRec->activatedOn;
                } else {
                    $ntfs[$nRec->userId][$nRec->priority] = min($nRec->activatedOn, $ntfs[$nRec->userId][$nRec->priority]);
                }
                $ntfsMsg[$nRec->userId][$nRec->priority] = tr("|*{$nRec->msg}");
            }
            if (!countR($ntfs)) {
                log_System::add('remote_Authorizations', 'Няма невидени нотификации', null, 'info');

                continue;
            }

            list($d, $t) = explode(' ', dt::now());

            if ($t > '22:00:00' || $t < '08:00:00') {
                $dayTime = 'night';
            } elseif ($t > '18:00:00' || $t < '09:00:00' || cal_Calendar::isDayType($d . ' 12:00:00', 'nonworking')) {
                $dayTime = 'nonworking';
            } else {
                $dayTime = 'working';
            }

            foreach ($ntfs as $userId => $nArr) {
                $lastSent['alert'] = bgerp_LastTouch::get('sent_alert', $userId);
                $lastSent['warning'] = bgerp_LastTouch::get('sent_warning', $userId);
                $lastSent['normal'] = bgerp_LastTouch::get('sent_normal', $userId);

                $alreadySent['alert'] = ($lastPortalSeen[$userId] < $lastSent['alert']);
                $alreadySent['warning'] = ($lastPortalSeen[$userId] < $lastSent['warning']) || $alreadySent['alert'];
                $alreadySent['normal'] = ($lastPortalSeen[$userId] < $lastSent['normal']) || $alreadySent['warning'];

                // За да изпратим известие на дадения потребител, искаме от последното му показване на портала, да няма
                // изпращане на известие за същия или по-малък приоритет налични известия
                foreach ($nArr as $priority => $time) {

                    // Ако вече сме изпращали този тип известие и след това потребителят
                    // все-още не е влизал в системата, пропускаме го
                    if ($alreadySent[$priority]) {
                        // log_System::add('remote_Authorizations', "За нотификацията {$userId} {$time} {$priority} вече е изпращано съобщение", NULL, 'info');

                        continue;
                    }

                    // Поне колко трябва да е старо известието, за да се изпрати
                    $sendIfOlderThan = dt::addSecs(-bgerp_Setup::get('NOTIFY_' . strtoupper($priority), false, $userId));

                    if ($time < $sendIfOlderThan) {
                        $config = bgerp_Setup::get('BLOCK_' . strtoupper($priority), false, $userId);
                        if (in_array($dayTime, explode('|', $config))) {
                            //log_System::add('remote_Authorizations', "За нотификацията {$userId} {$time} {$priority} не е подходящо времето {$config}", null, 'info');

                            continue;
                        }

                        $msg = $haveRemote ? 'There is ' . $mapNames[$priority] . ' notifications on ' . toUrl(array('bgerp_Portal', 'Show'), 'absolute') . ' : ' : '';

                        $msg .= $ntfsMsg[$userId][$priority];

                        // Изпращаме нотификацията
                        foreach ($userSenders[$userId] as $rec) {
                            if ($haveRemote) {
                                $driver = self::getDriver($rec);
                            } else {
                                $driver = core_Cls::getInterface('remote_SendMessageIntf', $className);
                            }

                            $sent = $driver->sendMessage($userId, $msg);
                            if ($sent) {
                                bgerp_LastTouch::set('sent_' . $priority, $userId);
                                break;
                            } else {
                                if ($haveRemote) {
                                    log_System::add('remote_Authorizations', "Неуспешно изпращане на нотификацията {$userId} {$time} {$priority}", null, 'info');
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    
    
    /**
     * Връща урл за автоматично логване в оторизираната система
     * 
     * @param string $url  - урл, което ще се проверява за оторизация
     * @param int|null $cu - ид на потребители, или null за текущия
     * @return array|null  - масив с урл за оторизиране, или null ако няма оторизация за урл-то
     */
    public static function getAutoLoginUrl($url, $cu = null)
    {
        static $auths;
        $cu = isset($cu) ? $cu : core_Users::getCurrent();
        
        if (!$auths) {
            $aQuery = remote_Authorizations::getQuery();
            $aQuery->where("#userId = {$cu}");
            
            while ($aRec = $aQuery->fetch()) {
                if (is_object($aRec->data) && $aRec->data->lKeyCC) {
                    $aUrl = rtrim(strtolower($aRec->url), '/ ');
                    $auths[$aRec->id] = $aUrl;
                }
            }
        }
        
        if ($auths && is_array($auths)) {
            foreach ($auths as $id => $aUrl) {
                if (strpos($url, $aUrl) === 0) {
                    $url = array('remote_BgerpDriver', 'Autologin', $id, 'url' => $url);
                    
                    return $url;
                }
            }
        }
        
        return null;
    }
}
