<?php


/**
 * Мениджър за известявания
 *
 *
 * @category  bgerp
 * @package   bgerp
 *
 * @author    Dimiter Minekov <mitko@extrapack.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Известявания
 */
class bgerp_Notifications extends core_Manager
{
    /**
     * Максимална дължина на показваните заглавия
     */
    const maxLenTitle = 120;
    
    
    /**
     * Необходими мениджъри
     */
    public $loadList = 'plg_Modified, bgerp_Wrapper, plg_RowTools2, plg_GroupByDate, plg_Select, plg_Sorting, plg_Search, bgerp_RefreshRowsPlg';
    
    
    /**
     * @see bgerp_RefreshRowsPlg
     */
    public $bgerpRefreshRowsTime = 5000;
    
    
    /**
     * Името на полето, по което плъгина GroupByDate ще групира редовете
     */
    public $groupByDateField = 'modifiedOn';
    
    
    /**
     * Заглавие
     */
    public $title = 'Известия';
    
    
    /**
     * Заглавие
     */
    public $singleTitle = 'Известие';


    /**
     *
     * @see plg_Select
     */
    public $doWithSelected = 'groupmark=Маркиране,groupunmark=Отмаркиране';


    /**
     * Права за писане
     */
    public $canWrite = 'admin';


    /**
     * Кой може да маркирва/отмаркирва групово
     */
    public $cangroupmark = 'admin';


    /**
     * Брой записи на страница
     */
    public $listItemsPerPage = 100;


    /**
     * Полета, които се извличат преди изтриване на записите
     */
    public $fetchFieldsBeforeDelete = 'userId';
    
    
    /**
     * Кой има право да чете?
     */
    public $canRead = 'admin';
    
    
    /**
     * Полета по които ще се търси
     */
    public $searchFields = 'msg';
    
    
    /**
     * Как се казва полето за пълнотекстово търсене
     */
    public $searchInputField = 'noticeSearch';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin';
    
    
    /**
     * Офсет преди текущото време при липса на 'Затворено на' в нотификациите
     */
    const NOTIFICATIONS_LAST_CLOSED_BEFORE = 60;

    
/**
     * На участъци от по колко записа да се бекъпва?
     */
    public $backupMaxRows = 100000;
    
    
    /**
     * Кои полета да определят рзличността при backup
     */
    public $backupDiffFields = 'modifiedOn,lastTime';


    /**
     * Масив със съобщениеята за известяване на заместниците
     */
    protected $alternateMessages = array();


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('msg', 'varchar(255)', 'caption=Съобщение, mandatory');
        $this->FLD('state', 'enum(active=Активно, closed=Затворено)', 'caption=Състояние');
        $this->FLD('userId', 'key(mvc=core_Users)', 'caption=Отговорник');
        $this->FLD('priority', 'enum(normal, warning, alert)', 'caption=Приоритет');
        $this->FLD('cnt', 'int', 'caption=Брой');
        $this->FLD('url', 'varchar(ci)', 'caption=URL->Ключ');
        $this->FLD('customUrl', 'varchar(ci)', 'caption=URL->Обект');
        $this->FLD('hidden', 'enum(no,yes)', 'caption=Скрито,notNull');
        $this->FLD('closedOn', 'datetime', 'caption=Затворено на');
        $this->FLD('lastTime', 'datetime', 'caption=Предишното време, input=none');
        $this->FLD('activatedOn', 'datetime', 'caption=Последно активиране, input=none');
        $this->FLD('urlId', 'bigint', 'caption=URL номера от URL, input=none,column=none,single=none');
        $this->FLD('customUrlId', 'bigint', 'caption=URL номера от обект, input=none,column=none,single=none');
        
        $this->setDbUnique('url, userId');
        $this->setDbIndex('userId,activatedOn,modifiedOn');
        $this->setDbIndex('userId,state,hidden');
        $this->setDbIndex('activatedOn');
        $this->setDbIndex('modifiedOn');
        $this->setDbIndex('lastTime');
//        $this->setDbIndex('customUrl');
        $this->setDbIndex('url');
        $this->setDbIndex('customUrlId');
        $this->setDbIndex('urlId');
    }
    
    
    /**
     * Връща максималното id от подаденото url
     *
     * @param string $urlStr
     *
     * @return NULL|string
     */
    public static function prepareUrlId($urlStr)
    {
        $urlStr = trim($urlStr);
        
        if (!$urlStr) {
            
            return;
        }
        
        $res = '';
        
        $urlStr = preg_replace('/[^0-9]+/', ' ', $urlStr);
        
        $urlStr = trim($urlStr);
        
        if (!$urlStr) {
            
            return $res;
        }
        
        $urlStrArr = explode(' ', $urlStr);
        
        $strWord = '';
        $maxStrLen = 0;
        foreach ($urlStrArr as $strVal) {
            $strVal = trim($strVal);
            $strLen = strlen($strVal);
            if ($maxStrLen < $strLen) {
                $maxStrLen = $strLen;
                $strWord = $strVal;
            }
        }
        
        $res = $strWord;
        
        return $res;
    }
    
    
    /**
     * Добавя известие за настъпило събитие
     *
     * @param string      $msg
     * @param array       $url
     * @param int         $userId
     * @param null|string $priority
     *
     * @return null
     */
    public static function add($msg, $urlArr, $userId, $priority = null, $customUrl = null, $addOnce = false)
    {
        if (!isset($userId)) {
            
            return ;
        }
        
        $priorityMap = array(
            'high' => 'warning',
            'critical' => 'alert',
            'warning' => 'warning',
            'alert' => 'alert');
        
        $priority = $priorityMap[$priority] ?? null;
        
        if (!$priority) {
            $priority = 'normal';
        }
        
        // Потребителят не може да си прави нотификации сам на себе си
        // Режима 'preventNotifications' спира задаването на всякакви нотификации
        if (($userId == core_Users::getCurrent()) || Mode::is('preventNotifications')) {
            
            return ;
        }

        // Само активните потребители да получат известие
        if (!core_Users::isActiveUserId($userId)) {

            return ;
        }
        
        $rec = new stdClass();
        $rec->msg = $msg;
        $rec->url = toUrl($urlArr, 'local', false);
        $rec->userId = $userId;
        $rec->priority = $priority;
        $rec->activatedOn = dt::now();
        
        // Ако има такова съобщение - само му вдигаме флага, че е активно
        $r = bgerp_Notifications::fetch(array("#url = '[#1#]' AND #userId = {$rec->userId}", $rec->url));
        
        if (is_object($r)) {
            if ($addOnce && ($r->state == 'active') && ($r->hidden == 'no') && ($r->msg == $rec->msg) && ($r->priority == $rec->priority)) {
                
                // Вече имаме тази нотификация
                return;
            }

            // Известията на заместниците да не презаписват оригиналните
            if (Mode::is('isNotifyAlternateUsers')) {
                if (($r->state == 'active') && ($r->hidden == 'no')) {

                    return ;
                }
            }
            
            $rec->id = $r->id;
            
            // Увеличаваме брояча
            $rec->cnt = $r->cnt + 1;
            
            if ($r->state == 'active' &&
                isset($r->activatedOn) &&
                $r->activatedOn > bgerp_LastTouch::get('portal', $userId)) {
                $rec->activatedOn = $r->activatedOn;
            }

            // Запазваме по-високият приоритет в предишните неотворени известия
            if ($r->state == 'active') {
                if ($priority != $r->priority) {
                    if (($r->priority != 'normal') && ($rec->priority != 'alert')) {
                        $rec->priority = $r->priority;
                    }
                }
            }
        } else {
            $rec->cnt = 1;
        }
        
        $rec->state = 'active';
        $rec->hidden = 'no';
        
        if ($customUrl) {
            $rec->customUrl = toUrl($customUrl, 'local', false);
        } else {
            $rec->customUrl = null;
        }
        
        bgerp_Notifications::save($rec, null, 'low_priority');
        
        // Инвалидиране на кеша
        bgerp_Portal::invalidateCache($userId, 'bgerp_drivers_Notifications');

        if (!Mode::is('isNotifyAlternateUsers')) {
            // Ако потребителят е в отпуск, болничен или комадировка
            // Заместниците също да получават известията му
            // Ако имат достъп до тях
            $msgL = mb_strtolower($msg);
            if ((strpos($msgL, '|добави|') !== false) || (strpos($msgL, '|хареса') !== false) ||
                (strpos($msgL, '|промени|') !== false) || (strpos($msgL, '|сподели') !== false) ||
                (strpos($msgL, '|отворени теми в|') !== false)) {

                $calRec = new stdClass();
                if (cal_Calendar::isAbsent(null, $userId, array('leaves', 'sick', 'working-travel'), $calRec)) {
                    if (!empty($calRec->url)) {
                        $alternateUsersArr = array();
                        $calUrlArr = parseLocalUrl($calRec->url, false);
                        $calId = $calUrlArr['id'] ?? null;
                        $calAct = strtolower($calUrlArr['Act'] ?? '');
                        $calCtr = $calUrlArr['Ctr'] ?? null;
                        if ($calId && $calAct == 'single') {
                            if ($calCtr && cls::load($calCtr, true)) {
                                $cRec = cls::get($calCtr)->fetch($calId);
                                if ($cRec && !empty($cRec->alternatePersons)) {
                                    foreach (type_Keylist::toArray($cRec->alternatePersons) as $aPersonId) {
                                        $alternateUserId = crm_Profiles::fetchField(array("#personId = '[#1#]'", $aPersonId), 'userId');
                                        if ($alternateUserId && !cal_Calendar::isAbsent(null, $alternateUserId, array('leaves', 'sick', 'working-travel'))) {
                                            if (core_Users::getCurrent() == $alternateUserId) {

                                                continue;
                                            }

                                            if ($userId == $alternateUserId) {

                                                continue;
                                            }

                                            if ($alternateUserId < 1) {

                                                continue;
                                            }

                                            // Гледаме настройкит на потребителя, които е задал за известяване
                                            $alternateNotifyType = bgerp_Setup::get('ALTERNATE_PEOPLE_NOTIFICATIONS', false, $alternateUserId);
                                            $canSendToUser = true;
                                            switch ($alternateNotifyType) {
                                                case 'all':
                                                    $canSendToUser = true;
                                                break;

                                                case 'stop':
                                                    $canSendToUser = false;
                                                break;

                                                case 'share':
                                                    if (strpos($msgL, '|сподели') === false) {
                                                        $canSendToUser = false;
                                                    }
                                                break;

                                                case 'open':
                                                    if (strpos($msgL, '|отворени теми в|') === false) {
                                                        $canSendToUser = false;
                                                    }
                                                break;

                                                case 'shareOpen':
                                                    if ((strpos($msgL, '|сподели') === false) && (strpos($msgL, '|отворени теми в|') === false)) {
                                                        $canSendToUser = false;
                                                    }
                                                break;

                                                case 'noOpen':
                                                    if (strpos($msgL, '|отворени теми в|') !== false) {
                                                        $canSendToUser = false;
                                                    }
                                                break;

                                                default:
                                                    expect(false, $alternateNotifyType);
                                                break;
                                            }

                                            if (!$canSendToUser) {

                                                continue;
                                            }

                                            // Ако има права към споделянто, ще получи известие
                                            $lUrlArr = self::getUrl($rec);
                                            $lAct = strtolower($lUrlArr['Act'] ?? '');
                                            $lCtr = $lUrlArr['Ctr'] ?? null;
                                            $lId = $lUrlArr['id'] ?? null;
                                            $lFolderId = $lUrlArr['folderId'] ?? null;

                                            if ($lCtr == 'doc_Threads' && $lFolderId && $lAct == 'list') {
                                                $haveRight = doc_Folders::haveRightFor('single', $lFolderId, $alternateUserId);
                                            } else {
                                                $haveRight = $lCtr && $lAct && $lCtr::haveRightFor($lAct, $lId, $alternateUserId);
                                            }

                                            if ($haveRight) {
                                                $alternateUsersArr[$alternateUserId] = $alternateUserId;
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        unset($alternateUsersArr[$userId]);
                        if (!empty($alternateUsersArr)) {
                            foreach ($alternateUsersArr as $alternateUserId) {
                                $nick = core_Users::fetchField($userId, 'nick');
                                $me = cls::get(get_called_class());
                                $me->alternateMessages[] = array('nick' => $nick, 'msg' => $msg, 'urlArr' => $urlArr,
                                    'alternateUserId' => $alternateUserId, 'priority' => $priority, 'customUrl' => $customUrl, 'addOnce' => $addOnce);
                            }
                        }
                    }
                }
            }
        }
    }


    /**
     * След изпълнение на скрипта, добавяме известията за заместниците
     *
     * @param $mvc
     *
     * @return void
     */
    public static function on_Shutdown($mvc)
    {
        if (!empty($mvc->alternateMessages)) {
            Mode::set('isNotifyAlternateUsers', true);
            foreach ($mvc->alternateMessages as $aMessage) {
                $mvc->add($aMessage['nick'] . ': ' .$aMessage['msg'], $aMessage['urlArr'], $aMessage['alternateUserId'],
                    $aMessage['priority'], $aMessage['customUrl'], $aMessage['addOnce']);
            }
            Mode::set('isNotifyAlternateUsers', false);
        }
    }


    /**
     * Отбелязва съобщение за прочетено
     */
    public static function clear($urlArr, $userId = null)
    {
        // Не изчистваме от опресняващи ajax заявки
        if (Request::get('ajax_mode')) {

            return;
        }
        
        // Ако само се запознава със съдържанието - не се изчиства
        if (Request::get('OnlyMeet')) {

            return ;
        }
        
        if (empty($userId)) {
            $userId = core_Users::getCurrent();
        }
        
        if (empty($userId)) {

            return;
        }
        
        $url = toUrl($urlArr, 'local', false);
        
        $query = bgerp_Notifications::getQuery();
////
//        $urlId = self::prepareUrlId($url);
//        if ($urlId) {
//            $query->where(array("#urlId = '[#1#]'", $urlId));
//        }
        
        if ($userId == '*') {
            $query->where(array("#url = '[#1#]' AND #state = 'active'", $url));
        } else {
            $query->where(array("#url = '[#1#]' AND #userId = {$userId} AND #state = 'active'", $url));
        }
        $query->show('id, state, userId, url');

        while ($rec = $query->fetch()) {
            $rec->state = 'closed';
            $rec->closedOn = dt::now();
            bgerp_Notifications::save($rec, 'state,modifiedOn,closedOn,modifiedBy');

            // Прочитане в същата секунда може да остави ключа на портала непроменен.
            bgerp_Portal::invalidateCache($rec->userId ?? null, 'bgerp_drivers_Notifications');
        }
    }
    
    
    /**
     * Връща кога за последен път е затваряна нотификацията с дадено URL от даден потребител
     */
    public static function getLastClosedTime($urlArr, $userId = null)
    {
        $url = toUrl($urlArr, 'local', false);
        
        $query = self::getQuery();
        
        if (!$userId) {
            $userId = core_Users::getCurrent();
        }
        
//        $urlId = self::prepareUrlId($url);
//        if ($urlId) {
//            $query->where(array("#urlId = '[#1#]'", $urlId));
//        }
        
        $query->where(array("#url = '[#1#]' AND #userId = '[#2#]'", $url, $userId));
        
        $query->limit(1);
        
        if ($rec = $query->fetch()) {
            
            return $rec->closedOn;
        }
    }
    
    
    /**
     * Връща текста на активното съобщение, ако има такова
     */
    public static function getActiveMsgFor($urlArr, $userId, &$customUrl = null, &$messageDate = null)
    {
        $url = toUrl($urlArr, 'local', false);
        
        $query = self::getQuery();
        
//        $urlId = self::prepareUrlId($url);
//        if ($urlId) {
//            $query->where(array("#urlId = '[#1#]'", $urlId));
//        }
        
        
        
        $query->where(array("#url = '[#1#]' AND #userId = '[#2#]'", $url, $userId));
        $query->where("#state = 'active'");
        $query->where("#hidden = 'no'");

        $query->limit(1);
        
        if ($rec = $query->fetch()) {

            $customUrl = $rec->customUrl;

            $messageDate = $rec->modifiedOn;

            return $rec->msg;
        }
    }
    
    
    /**
     * Връща нотифицираните потребители към съответното URL
     *
     * @param array $urlArr
     *
     * @return array
     */
    public static function getNotifiedUserArr($urlArr)
    {
        $url = toUrl($urlArr, 'local', false);
        
        $query = self::getQuery();
        
//        $urlId = self::prepareUrlId($url);
//        if ($urlId) {
//            $query->where(array("#urlId = '[#1#]'", $urlId));
//        }
        
        $query->where(array("#url = '[#1#]'", $url));
        
        $usersArr = array();
        while ($rec = $query->fetch()) {
            $usersArr[$rec->userId] = $rec->hidden;
        }
        
        return $usersArr;
    }
    
    
    /**
     * Скрива посочените записи
     * Обикновено след Reject
     */
    public static function setHidden($urlArr, $hidden = 'yes', $userId = null, $tId = null)
    {
        $url = toUrl($urlArr, 'local', false);
        
        $query = self::getQuery();
        
//        $urlId = self::prepareUrlId($url);
//        if ($urlId) {
//            $query->where(array("#urlId = '[#1#]'", $urlId));
//        }
        
        $query->where(array("#url = '[#1#]'", $url));
        
        if ($userId) {
            $query->where("#userId = '{$userId}'");
        }

        if ($tId) {
            $shareArr = doc_ThreadUsers::getShared($tId);
            $subArr = doc_ThreadUsers::getSubscribed($tId);
        } else {
            $shareArr = $subArr = array();
        }

        while ($rec = $query->fetch()) {
            
            // Ако ще се скрива
            if ($hidden == 'yes') {
                
                // Ако имаме
                if ($rec->cnt > 0) {
                    
                    // Вадим един брой
                    $rec->cnt--;
                }
                
                // Ако няма нито един брой
                if ($rec->cnt == 0) {
                    if (!$tId) {
                        // Скриваме
                        $rec->hidden = $hidden;
                    } else {
                        if ($rec->userId) {
                            if (empty($shareArr[$rec->userId]) && empty($subArr[$rec->userId])) {
                                $rec->hidden = $hidden;
                            } else {
                                $rec->cnt++;
                            }
                        }
                    }
                }
            } elseif ($hidden == 'no') {
                
                // Ако ще се визуализира
                
                if (!$tId) {
                    // Увеличаваме с единица
                    $rec->cnt++;

                    // Показваме
                    $rec->hidden = $hidden;
                } else {
                    if ($rec->userId) {

                        if (!empty($shareArr[$rec->userId]) || !empty($subArr[$rec->userId])) {
                            $rec->hidden = $hidden;
                            $rec->cnt++;
                        } else {
                            $rec->cnt++;
                        }
                    } else {
                        $rec->cnt++;
                    }
                }
            }

            self::save($rec);
        }
    }
    
    
    /**
     * Скрива записите, които са към съответния сингъл на документа
     *
     * @param string $className
     * @param int    $clsId
     */
    public static function hideNotificationsForSingle($className, $clsId, $hidden = 'no')
    {
        $query = self::getQuery();
        $query->where("#hidden = '{$hidden}'");
        $className = strtolower($className);
        
        $query->setUnion(array("(LOWER(#url) LIKE '%/[#1#]/single/[#2#]') AND #urlId = '[#2#]'", $className, $clsId));
        $query->setUnion(array("(LOWER(#url) LIKE '%/[#1#]/single/[#2#]/%') AND #urlId = '[#2#]'", $className, $clsId));
        $query->setUnion(array("(LOWER(#customUrl) LIKE '%/[#1#]/single/[#2#]') AND #customUrlId = '[#2#]'", $className, $clsId));
        $query->setUnion(array("(LOWER(#customUrl) LIKE '%/[#1#]/single/[#2#]/%') AND #customUrlId = '[#2#]'", $className, $clsId));
        
        while ($rec = $query->fetch()) {
            $rec->hidden = ($hidden == 'no') ? 'yes' : 'no';
            
            if ($rec->hidden == 'no') {
                try {
                    $urlArr = self::getUrl($rec);
                    $act = strtolower($urlArr['Act'] ?? '');
                    
                    $ctr = $urlArr['Ctr'] ?? null;
                    $urlId = $urlArr['id'] ?? null;
                    if (!$ctr || !$act || !$ctr::haveRightFor($act, $urlId, $rec->userId)) {
                        continue;
                    }
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Exception $e) {
                    reportException($e);
                }
            }
            
            self::save($rec, 'hidden,modifiedOn,modifiedBy');
            
            $msg = 'Скрита нотификация';
            if ($rec->hidden == 'no') {
                $msg = 'Показана нотификация';
            }
            
            self::logDebug($msg, $rec->id);
        }
    }
    
    
    /**
     * Показва записите, които са към съответния сингъл на документа
     *
     * @param string $className
     * @param int    $clsId
     */
    public static function showNotificationsForSingle($className, $clsId)
    {
        self::hideNotificationsForSingle($className, $clsId, 'yes');
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Manager $mvc
     * @param stdClass     $row Това ще се покаже
     * @param stdClass     $rec Това е записът в машинно представяне
     */
    public static function on_AfterRecToVerbal($mvc, $row, $rec)
    {
        $url = self::getUrl($rec);
        
        if ($rec->cnt > 1) {
            //  $row->msg .= " ({$rec->cnt})";
        }
        
        $attr = array();
        if ($rec->state == 'active') {
            $priority = $rec->priority ?? 'normal';
            if (core_page_Wrapper::isInternalV2()) {
                $attr['class'] = 'notification-active';
                if ($priority == 'alert' || $priority == 'warning') {
                    $attr['class'] .= ' notification-important';
                }
            }
            $attr['style'] = 'font-weight:bold;';
            $attr['onclick'] = 'render_forceReloadAfterBack()';
            if ($priority == 'alert') {
                $attr['style'] .= 'color:#cc0033 !important;';
            } elseif ($priority == 'warning') {
                $attr['style'] .= 'color:#882200 !important;';
            }
        } else {
            $attr['style'] = 'color:#666;';
        }
        
        
        if (!Mode::isReadOnly() && ($rec->userId ?? null) == core_Users::getCurrent()) {
            $attr['class'] = ($attr['class'] ?? '') . ' ajaxContext';
            $attr += self::getContextMenuAttrs($rec->id ?? 0, ht::getUniqId('context-holder'));
        }
        
        // Превеждаме съобщението
        // Спираме превода и вътре, ако има за превеждане, тогава се превежда
        $row->msg = tr("|*{$row->msg}");
        $row->msg = str::limitLen($row->msg, self::maxLenTitle, 20, ' ... ', true);
        
        $row->msg = ht::createLink($row->msg, $url, null, $attr);
    }
    
    
    /** Едно известие може да присъства едновременно в портала и в камбанката. */
    private static function getContextMenuAttrs($id, $replaceId)
    {
        return array(
            'data-id' => $replaceId,
            'data-url' => toUrl(array(get_called_class(), 'getContextMenu', $id, 'replaceId' => $replaceId), 'local'),
        );
    }


    /**
     * Екшън връщащ бутоните за контекстното меню
     */
    public function act_getContextMenu()
    {
        $id = Request::get('id', 'int');
        expect($id);
        
        expect($rec = $this->fetch($id));
        
        // Страницата може да е останала от предишна потребителска сесия.
        if (($rec->userId ?? null) != core_Users::getCurrent()) {
            return array();
        }
        
        expect($replaceId = Request::get('replaceId', 'varchar'));
        
        $tpl = new core_ET();
        
        $url = self::getUrl($rec);
        
        // Отваряне в нов таб
        $newTabBtn = ht::createLink(tr('Отвори в нов таб'), $url, null, array('ef_icon' => 'img/16/tab-new.png', 'title' => 'Отваряне в нов таб', 'class' => 'button', 'target' => '_blank'));
        $tpl->append($newTabBtn);
        
        if ($rec->state == 'active') {
            // Запознаване със съдържанието, но без отмаркиране
            $meetUrl = $url;
            $meetUrl['OnlyMeet'] = true;
            $introBtn = ht::createLink(tr('Запознаване'), $meetUrl, null, array('ef_icon' => 'img/16/see.png', 'title' => 'Запознаване със съдържанието без отмаркиране', 'class' => 'button'));
            $tpl->append($introBtn);
        }
        
        // Маркиране/отмаркиране на текст
        $markUrl = array(get_called_class(), 'mark', $rec->id);
        $markText = 'Маркиране';
        $iconMark = 'img/16/mark.png';
        if ($rec->state == 'active') {
            $markText = 'Отмаркиране';
            $iconMark = 'img/16/unmark.png';
        }
        $attr = array('ef_icon' => $iconMark, 'title' => $markText . ' на нотификацията', 'class' => 'button', 'data-url' => toUrl($markUrl, 'local'));
        $attr['onclick'] = 'return startUrlFromDataAttr(this, true);';
        
        $markBtn = ht::createLink(tr($markText), $markUrl, null, $attr);
        
        $tpl->append($markBtn);
        
        // Ако има записи за отабониране от нотификациите
        $this->getAutoNotifyArr($rec, null, $haveStopped);
        if ($haveStopped) {
            $unsubscribeUrl = array(get_called_class(), 'unsubscribe', $rec->id);
            $attr = array('ef_icon' => 'img/16/no-bell.png', 'title' => 'Автоматично отписване от нотификациите', 'class' => 'button', 'data-url' => toUrl($unsubscribeUrl, 'local'));
            $attr['onclick'] = 'return startUrlFromDataAttr(this, true);';
            $unsubscribeBtn = ht::createLink(tr('Отписване'), $unsubscribeUrl, null, $attr);
            $tpl->append($unsubscribeBtn);
        }
        
        // Бутон за настройки
        $ctr = $url['Ctr'] ?? null;
        if ($ctr) {
            if (cls::load($ctr, true)) {
                $ctrInst = cls::get($ctr);
                $settingsUrl = array(get_called_class(), 'settings', $rec->id, 'ret_url' => true);
                if (($ctrInst instanceof doc_Folders) || ($ctrInst instanceof doc_Threads) || ($ctrInst instanceof doc_Containers) || (cls::haveInterface('doc_DocumentIntf', $ctrInst))) {
                    $settingsBtn = ht::createLink(tr('Настройки'), $settingsUrl, null, array('ef_icon' => 'img/16/cog.png', 'title' => 'Настройки за получаване на нотификация', 'class' => 'button'));
                    $tpl->append($settingsBtn);
                }
            }
        }
        
        // Ако сме в AJAX режим
        if (Request::get('ajax_mode')) {
            $resObj = new stdClass();
            $resObj->func = 'html';
            $resObj->arg = array('id' => $replaceId, 'html' => $tpl->getContent(), 'replace' => true);
            
            $res = array_merge(array($resObj));
            
            return $res;
        }
        
        return $tpl;
    }
    
    
    /**
     * Помощна функция за спиране и пускане на нотификациите
     *
     * @param stdClass|int $rec
     * @param NULL|string  $update
     * @param NULL|array   $haveStopped
     *
     * @return array
     */
    protected static function getAutoNotifyArr($rec, $update = null, &$haveStopped = null)
    {
        $resValsArr = array();
        
        $rec = self::fetchRec($rec);
        
        if (!$rec) {
            
            return $resValsArr;
        }
        
        // Вземаме необходимите параметри от URL-то
        $url = self::getUrl($rec);
        
        $ctr = $url['Ctr'] ?? null;
        $act = $url['Act'] ?? null;
        $dId = $url['id'] ?? null;
        $folderId = $url['folderId'] ?? null;
        $threadId = $url['threadId'] ?? null;
        $containerId = $url['containerId'] ?? null;

        if ($ctr && $act && cls::load($ctr, true)) {
            $clsInst = cls::get($ctr);

            if (($clsInst instanceof core_Manager) && ($clsInst->haveRightFor($act, $dId))) {
                if ($dId) {
                    if (is_numeric($dId) && $dRec = $clsInst->fetch($dId)) {
                        $folderId = $dRec->folderId ?? $folderId;
                        $threadId = $dRec->threadId ?? $threadId;
                        $containerId = $dRec->containerId ?? $containerId;
                    }
                }
                
                $resValsArr['folderId'] = $folderId;
                $resValsArr['threadId'] = $threadId;
                $resValsArr['containerId'] = $containerId;
            }
        }
        
        $stopNotifyArr = array();
        
        // В зависимост от текста определяме нотификациите, които да се изключат
        $msg = mb_strtolower($rec->msg);
        if (strpos($msg, '|отворени теми в|') !== false) {
            $stopNotifyArr['folOpenings'] = 'doc_Folders';
        } elseif ((strpos($msg, '|добави|') !== false) || (strpos($msg, '|хареса') !== false) || (strpos($msg, '|промени|') !== false)) {
            if (strpos($msg, '|входящ имейл|') !== false) {
//                $stopNotifyArr['personalEmailIncoming'] = 'doc_Folders';
            }
            $stopNotifyArr['notify'] = 'doc_Threads';
            
            // Ако е начало на нишка
            if ($threadId && $containerId) {
                $fCid = doc_Threads::getFirstContainerId($threadId);
                if ($fCid == $containerId) {
                    $stopNotifyArr['newThread'] = 'doc_Folders';
                }
            }
        } elseif (strpos($msg, '|създаде заявка за|') !== false) {
            $stopNotifyArr['newPending'] = 'doc_Folders';
        } else {
            // Ако нотификацията е за смяна на състоянието
            if ($containerId) {
                $doc = doc_Containers::getDocument($containerId);
                
                $plugins = arr::make($doc->instance->loadList, true);
                
                if (!empty($plugins['planning_plg_StateManager'])) {
                    if ($nActArr = ($doc->instance->notifyActionNamesArr ?? null)) {
                        foreach ($nActArr as $actName) {
                            $actName = mb_strtolower($actName);
                            
                            if (strpos($msg, "|{$actName} на|* ") !== false) {
                                $stopNotifyArr['stateChange'] = 'doc_Folders';
                                
                                break;
                            }
                        }
                    }
                }
            }
        }
        
        $stoppedArr = $valsArr = array();
        
        $fKey = $tKey = null;
        
        // Определяме стойностите, които трябва да се изключат
        foreach ($stopNotifyArr as $kVal => $kClass) {
            
            // За папките
            if ($kClass == 'doc_Folders') {
                if (!$folderId) {
                    continue;
                }
                
                if (!doc_Folders::haveRightFor('single', $folderId)) {
                    continue;
                }
                
                if (!$fKey) {
                    $fKey = doc_Folders::getSettingsKey($folderId);
                    
                    $valsArr[$fKey] = (array) core_Settings::fetchKeyNoMerge($fKey);
                }
                
                $key = $fKey;
            }
            
            // За нишките
            if ($kClass == 'doc_Threads') {
                if (!$threadId) {
                    continue;
                }
                
                if (!doc_Threads::haveRightFor('single', $threadId)) {
                    continue;
                }
                
                if (!$tKey) {
                    $tKey = doc_Threads::getSettingsKey($threadId);
                    
                    $valsArr[$tKey] = (array) core_Settings::fetchKeyNoMerge($tKey);
                }
                
                $key = $tKey;
            }
            
            // Ако преди това не е била забранена стойност
            if (!($valsArr[$key][$kVal] ?? null) || ($valsArr[$key][$kVal] != 'no')) {
                $stoppedArr[$kClass][$kVal] = $valsArr[$key][$kVal] ?? null;
                $valsArr[$key][$kVal] = 'no';
            }
        }
        
        $modeKey = 'NotifySettings::' . $rec->id;
        
        if ($update == 'revert') {
            $stoppedArr = Mode::get($modeKey);
        }
        
        // В зависимост от състоянието връщаме/спираме настройките за бъдещите нотификации
        if (is_array($stoppedArr) && $update) {
            $notifyVerbMap = array('notify' => 'Нов документ', 'personalEmailIncoming' => 'Личен имейл', 'folOpenings' => 'Отворени теми', 'newPending' => 'Създадена заявка', 'stateChange' => 'Променено състояние на документ', 'newThread' => 'Нова тема', 'newDoc' => 'Нов документ');
            
            $notifyMsg = '';
            
            foreach ($stoppedArr as $cls => $v) {
                if ($cls == 'doc_Folders') {
                    $title = doc_Folders::getLinkForObject($folderId);
                    $key = $fKey;
                } elseif ($cls == 'doc_Threads') {
                    $title = doc_Threads::getLinkForObject($threadId);
                    $key = $tKey;
                }
                
                $notifyMsg .= ($notifyMsg) ? '<br>' : '';
                
                if ($update == 'revert') {
                    $txt = '|Върнати настройки за нотифициране в|*';
                } else {
                    $txt = '|Спряно нотифициране в|*';
                }
                
                $notifyMsg .= "{$txt} \"{$title}\" |за|*:";
                
                $notifyTxt = '';
                foreach ($v as $kVal => $oldVal) {
                    $notifyTxt .= ($notifyTxt) ? ', ' : ' ';
                    $notifyTxt .= $notifyVerbMap[$kVal];
                    
                    if ($update == 'revert') {
                        $valsArr[$key][$kVal] = $oldVal;
                    }
                }
                
                $notifyMsg .= "<span  style='color: #00ff00;'>" . $notifyTxt . '</span>';
                
                $resValsArr['notifyMsg'] = $notifyMsg;
                
                core_Settings::setValues($key, $valsArr[$key]);
                
                if ($update == 'revert') {
                    Mode::setPermanent($modeKey, array());
                } else {
                    Mode::setPermanent($modeKey, $stoppedArr);
                }
            }
        }
        
        if ($stoppedArr) {
            $haveStopped = true;
        }
        
        return $resValsArr;
    }
    
    
    /**
     * Екшън за автоматично отписване от нотификации
     *
     * @return Redirect|array
     */
    public function act_Unsubscribe()
    {
        $id = Request::get('id', 'int');
        expect($id);
        
        expect($rec = $this->fetch($id));
        
        expect($rec->userId == core_Users::getCurrent());
        
        $valsArr = $this->getAutoNotifyArr($rec, 'unsubscribe');
        
        if (!Request::get('ajax_mode')) {
            if ($rec->state == 'active') {
                $retUrl = array(get_called_class(), 'mark', $rec->id);
            } else {
                $retUrl = array('Portal', 'show');
            }
            
            return new Redirect($retUrl, $valsArr['notifyMsg'] ?? null);
        }
        
        $res = array();
        
        if (!empty($valsArr['notifyMsg'])) {
            $hitId = rand();
            status_Messages::newStatus($valsArr['notifyMsg'], 'notice', null, 60, $hitId);
            $res = status_Messages::getStatusesData(Request::get('hitTime', 'int'), 0, $hitId);
        }
        
        $res[] = (object) array('func' => 'closeContextMenu');
        
        // Ако се отписваме от активна нотификация - да не е болд
        if (($rec->state ?? null) == 'active') {
            $res = array_merge(Request::forward(array(get_called_class(), 'mark', $id)), $res);
        } elseif (self::shouldRefreshPortal(parseLocalUrl(Request::get('parentUrl')))) {
            bgerp_LastTouch::set('portal');
        }
        
        return $res;
    }


    /** Камбанката работи и извън портала. Запазваме поведението за партньорите и старите заявки. */
    private static function shouldRefreshPortal($url)
    {
        if (!$url || core_Users::isContractor()) {
            return true;
        }

        return in_array(strtolower($url['Ctr'] ?? ''), array('portal', 'bgerp_portal'), true)
            && strtolower($url['Act'] ?? '') === 'show';
    }
    
    
    /**
     * Екшън за маркиране/отмаркиране на нотификация
     *
     * @return Redirect
     */
    public function act_Mark()
    {
        $id = Request::get('id', 'int');
        expect($id);
        
        expect($rec = $this->fetch($id));
        
        expect($rec->userId == core_Users::getCurrent());
        
        $valsArr = array();
        if ($rec->state == 'active') {
            $rec->state = 'closed';
            $msg = 'отмаркирахте';
            $act = 'Отмаркиране';
        } else {
            $rec->state = 'active';
            $msg = 'маркирахте';
            $act = 'Маркиране';
        }
        
        $rec->lastTime = dt::now();
        
        self::save($rec, 'state, lastTime');
        
        // Ако сме активирали нотификацията, връщаме автоматично нулираните настройки за нотифициране
        if ($rec->state == 'active') {
            $valsArr = $this->getAutoNotifyArr($rec, 'revert');
        }
        
        $this->logWrite($act . ' на нотификация', $rec->id);
        
        $notifyMsg = $valsArr['notifyMsg'] ?? null;
        
        if (!Request::get('ajax_mode')) {
            $notifyMsg = $notifyMsg ? '<br>' . $notifyMsg : '';
            
            return new Redirect(array('Portal', 'show'), "|Успешно {$msg} нотификацията|*{$notifyMsg}");
        }
        
        // Да не прескача страницата - при маркиране/отмаркиране или отписване
        $parentUrlArr = parseLocalUrl(Request::get('parentUrl'));
        $onPortal = self::shouldRefreshPortal($parentUrlArr);
        if ($onPortal && $parentUrlArr) {
            $rArr = array();
            foreach ($parentUrlArr as $fName => $fVal) {
                $r = Request::get($fName);
                if (!isset($r)) {
                    $rArr[$fName] = $fVal;
                }
            }

            if (!empty($rArr)) {
                Request::push($rArr);
            }
        }

        $res = $onPortal ? cls::get('bgerp_Portal')->getPortalBlockForAJAX() : array();

        // Добавяме резултата и броя на нотификациите
        if (is_array($res)) {
            $notifCnt = static::getOpenCnt();

            $obj = new stdClass();
            $obj->func = 'notificationsCnt';
            $obj->arg = array('id' => 'nCntLink', 'cnt' => $notifCnt, 'notifyTime' => 1000 * dt::mysql2timestamp(self::getLastNotificationTime(core_Users::getCurrent())));

            if ($notifyMsg) {
                $hitId = rand();
                status_Messages::newStatus($notifyMsg, 'notice', null, 60, $hitId);
                $res = array_merge($res, status_Messages::getStatusesData(Request::get('hitTime', 'int'), 0, $hitId));
            }
            
            $res[] = $obj;

            if(core_Users::isContractor()){
                $obj1 = new stdClass();
                $obj1->func = 'notificationsCnt';
                $notificationLinkTpl = ht::createLink($notifCnt, array('colab_Notifications', 'Show'), false, "title=Преглед на непрочетените известия,class=selected-external-tab");
                $obj1->arg = array('id' => 'notificationCountStatus', 'cnt' => $notifCnt, 'html' => $notificationLinkTpl->getContent(), 'notifyTime' => 1000 * dt::mysql2timestamp(self::getLastNotificationTime(core_Users::getCurrent())));
                $res[] = $obj1;
            }

            $res[] = (object) array('func' => 'closeContextMenu');
        }
        
        if ($onPortal) {
            bgerp_LastTouch::set('portal');
        }
        
        return $res;
    }
    
    
    /**
     * Промяна на настройките за нотификации към папки/нишки
     */
    public function act_Settings()
    {
        $id = Request::get('id', 'int');
        expect($id);
        
        expect($rec = $this->fetch($id));
        
        expect($rec->userId == core_Users::getCurrent());
        
        $url = self::getUrl($rec);
        
        $ctr = $url['Ctr'] ?? null;
        $act = $url['Act'] ?? null;
        $dId = $url['id'] ?? null;

        $retUrl = getRetUrl();

        if (!$ctr || !$act || !cls::load($ctr, true) || !$ctr::haveRightFor($act, $dId)) {

            return new Redirect($retUrl, '|Не може да се настройва', 'warning');
        }

        $folderId = $url['folderId'] ?? null;
        $threadId = $url['threadId'] ?? null;
        $containerId = $url['containerId'] ?? null;
        
        if ($dId) {
            expect($dRec = $ctr::fetch($dId));
            $folderId = $dRec->folderId;
            $threadId = $dRec->threadId;
            $containerId = $dRec->containerId;
        } elseif ($folderId) {
            expect(doc_Folders::haveRightFor('single', $folderId));
        }
        
        expect($folderId || $threadId || $containerId, $rec, $url);
        
        $ctrInst = cls::get($ctr);
        
        $form = cls::get('core_Form');
        
        $sArr = array();
        
        $enumChoice = 'enum(default=Автоматично, yes=Винаги, no=Никога)';
        $enumTypeArr = array('input' => 'input', 'maxRadio' => 3, 'columns' => 3);
        
        $notifyDefArr = array();
        
        $valsArr = array();
        
        // Настройки за папка
        $cu = core_Users::getCurrent();
        if ($folderId) {
            $fKey = doc_Folders::getSettingsKey($folderId);

            if(core_Users::isContractor($cu) && core_Packs::isInstalled('colab')){
                $folderTitle = doc_Folders::getTitleById($folderId);
                if(colab_Threads::haveRightFor('list', (object)array('folderId' => $folderId))){
                    $folderTitle = ht::createLink($folderTitle, array('colab_Threads', 'list', 'folderId' => $folderId));
                }
            } else {
                $folderTitle = doc_Folders::getLinkForObject($folderId);
            }
            
            $fCaption = "Известяване в|* {$folderTitle} |при";
            
            $enumTypeArr['caption'] = $fCaption . '->Нов документ';
            $form->FNC('newDoc', $enumChoice, $enumTypeArr);
            
            $enumTypeArr['caption'] = $fCaption . '->Нова тема';
            $form->FNC('newThread', $enumChoice, $enumTypeArr);
            
            $enumTypeArr['caption'] = $fCaption . '->Отворени теми';
            $form->FNC('folOpenings', $enumChoice, $enumTypeArr);
            
            $enumTypeArr['caption'] = $fCaption . '->Създадени заявки';
            $form->FNC('newPending', $enumChoice, $enumTypeArr);
            
            $enumTypeArr['caption'] = $fCaption . '->Промяна на състоянието на документ';
            $form->FNC('stateChange', $enumChoice, $enumTypeArr);
            
            $enumTypeArr['caption'] = $fCaption . '->Личен имейл';
            $form->FNC('personalEmailIncoming', $enumChoice, $enumTypeArr);
            
            $sArr[$fKey] = array('newDoc', 'newThread', 'newPending', 'stateChange', 'folOpenings', 'personalEmailIncoming');
            
            // Добавяме стойностите по подразбиране
            $valsArr[$fKey] = (array) core_Settings::fetchKeyNoMerge($fKey);
            setIfNot($valsArr[$fKey]['newDoc'], 'default');
            setIfNot($valsArr[$fKey]['newThread'], 'default');
            setIfNot($valsArr[$fKey]['folOpenings'], 'default');
            setIfNot($valsArr[$fKey]['newPending'], 'default');
            setIfNot($valsArr[$fKey]['stateChange'], 'default');
        }
        
        // Настройки за нишка
        if ($containerId && $threadId) {
            $tKey = doc_Threads::getSettingsKey($threadId);

            if(core_Users::isContractor($cu) && core_Packs::isInstalled('colab')){
                $threadDoc = doc_Threads::getFirstDocument($threadId);
                $threadTitle = $threadDoc->getDocumentRow()->title;
                if(colab_Threads::haveRightFor('single', doc_Threads::fetch($threadId))){
                    $threadTitle = ht::createLink($threadTitle, array('colab_Threads', 'single', 'threadId' => $threadId));
                }
            } else {
                $threadTitle = doc_Threads::getLinkForObject($threadId);
            }

            $tCaption = "Известяване в|* {$threadTitle} |при";
            $enumTypeArr['caption'] = $tCaption . '->Нов документ';
            
            $form->FNC('notify', $enumChoice, $enumTypeArr);
            
            $sArr[$tKey] = array('notify');
            
            // Добавяме стойностите по подразбиране
            $valsArr[$tKey] = (array) core_Settings::fetchKeyNoMerge($tKey);
            setIfNot($valsArr[$tKey]['notify'], 'default');
        }
        
        // Сетваме необходимите стойности
        foreach ($sArr as $fKey => $fArr) {
            foreach ($fArr as $valKey) {
                $val = $valsArr[$fKey][$valKey] ?? null;
                
                setIfNot($val, 'default');
                
                $form->setDefault($valKey, $val);
            }
        }
        
        $form->input();
        
        if ($form->isSubmitted()) {
            foreach ($sArr as $key => $sArr) {
                $vRecArr = $valsArr[$key];
                foreach ($sArr as $rVal) {
                    $vRecArr[$rVal] = $form->rec->{$rVal};
                }
                core_Settings::setValues($key, $vRecArr);
                
                // Записваме в лога
                list(, $objectId) = explode('::', $key);
                $pKey = core_Settings::prepareKey($key);
                if (isset($objectId)) {
                    $sRec = core_Settings::fetch(array("#key = '[#1#]' AND #userOrRole = '[#2#]' AND #objectId = '[#3#]'", $pKey, core_Users::getCurrent(), $objectId));
                } else {
                    $sRec = core_Settings::fetch(array("#key = '[#1#]' AND #userOrRole = '[#2#]'", $pKey, core_Users::getCurrent()));
                }
                
                core_Settings::logWrite('Промяна на настройките', $sRec);
            }
            
            $this->logWrite('Промяна на настройки за нотифициране', $rec->id);
            
            return new Redirect($retUrl);
        }
        
        $form->toolbar->addSbBtn('Запис', 'save', null, 'ef_icon = img/16/disk.png, title=Запис на настройките');
        $form->toolbar->addBtn('Отказ', $retUrl, null, 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');
        
        // Добавяме титлата на формата
        $form->title = 'Настройка за нотифициране';
        if(core_Users::isContractor()){
            plg_ProtoWrapper::changeWrapper($this, 'cms_ExternalWrapper');
        }

        $tpl = $form->renderHtml();
        
        return $this->renderWrapping($tpl);
    }
    
    
    /**
     * Помощна фунцкия за парсиране на URL-то
     *
     * @param mixed $rec
     *
     * @return array
     */
    public static function getUrl($rec)
    {
        $rec = self::fetchRec($rec);
        
        return parseLocalUrl(!empty($rec->customUrl) ? $rec->customUrl : ($rec->url ?? ''), false);
    }


    /** Общ ключ за проверката от брояча и за списъка в камбанката. */
    private static function getBellVersion($userId)
    {
        return md5('v4|' . $userId . '|' . core_Lg::getCurrent() . '|' . dt::today() . '|' . dt::getTimezoneDiff() . '|' . self::getUserVersion($userId));
    }


    /**
     * Списък за камбанката, без да отбелязваме посещение на портала или прочитане.
     */
    public function act_Bell()
    {
        requireRole('powerUser');
        $userId = (int) core_Users::getCurrent();
        $version = self::getBellVersion($userId);
        $offset = max(0, (int) Request::get('offset', 'int'));
        if (Request::get('version', 'varchar') !== $version) {
            // При промяна между две порции започваме отначало, за да няма пропуски и повторения.
            $offset = 0;
        } elseif (!$offset) {
            core_App::outputJson(array('unchanged' => true));
        }

        $key = md5($version . '|' . $offset);
        $result = core_Cache::get('NtfBell', $key);
        if ($result === false) {
            $result = $this->getBellItems($userId, $offset);
            $result['version'] = $version;
            $result['offset'] = $offset;
            if (!$offset || $result['items']) {
                core_Cache::set('NtfBell', $key, $result, 5);
            }
        }

        core_App::outputJson($result);
    }


    /** Само видимите неразгледани известия, а при липса - последните 10 разгледани. */
    private function getBellItems($userId, $offset)
    {
        $limit = 30;

        $query = self::getQuery();
        $query->where(array("#userId = [#1#] AND #hidden = 'no'", $userId));
        $query->show('id,msg,url,customUrl,modifiedOn,priority');
        $query->orderBy('modifiedOn', 'DESC');
        $query->orderBy('id', 'DESC');

        $recs = $query->fetchAll("#state = 'active'", null, array('startFrom' => $offset, 'limit' => $limit + 1));
        $recent = !$offset && !$recs;
        if ($recent) {
            $recs = $query->fetchAll("#state = 'closed'", null, array('limit' => 10));
        }

        $more = count($recs) > $limit;
        if ($more) {
            array_pop($recs);
        }
        $items = array();
        $days = array();
        foreach ($recs as $rec) {
            $local = dt::getDateWithTimeoffeset($rec->modifiedOn ?? '');
            $date = substr($local, 0, 10);
            if (!isset($days[$date])) {
                // Същото заглавие като в широкия изглед на plg_GroupByDate.
                $relative = dt::getRelativeDayName($date);
                $days[$date] = ($relative ? $relative . ', ' : '') . dt::mysql2verbal($date, 'd F-YEAR, l', null, false);
            }
            $id = (string) $this->protectId($rec->id ?? 0);
            $items[] = array(
                'id' => $id,
                'context' => self::getContextMenuAttrs($rec->id ?? 0, 'bell-context-' . $id),
                'msg' => html_entity_decode(tr('|*' . ($rec->msg ?? '')), ENT_QUOTES, 'UTF-8'),
                'url' => toUrl(self::getUrl($rec)),
                'day' => $days[$date],
                'hour' => substr($local, 11, 5),
                'time' => dt::mysql2verbal($local, 'd.m.y H:i', null, false),
                'priority' => $rec->priority ?? 'normal',
                // Същото контекстно меню като в портала (отваряне в нов таб, маркиране, настройки)
                'menuId' => 'v2NtfMenu' . $rec->id,
                'menuUrl' => toUrl(array(get_called_class(), 'getContextMenu', $rec->id, 'replaceId' => 'v2NtfMenu' . $rec->id), 'local'),
            );
        }

        return array('items' => $items, 'recent' => $recent, 'more' => $more);
    }
    
    
    /**
     * Екшън за рендиране блок с нотификации за текущия
     *
     * @deprecated
     */
    public function act_Render()
    {
        requireRole('powerUser');
        
        $userId = core_Users::getCurrent();
        
        return static::render($userId);
    }
    
    
    /**
     * Рендира блок с нотификации за текущия или посочения потребител
     *
     * @deprecated
     */
    public static function render_($userId = null)
    {
        if (empty($userId)) {
            expect($userId = core_Users::getCurrent());
        }
        
        $now = dt::now();
        
        $Notifications = cls::get('bgerp_Notifications');
        
        // Намираме времето на последния запис
        $query = $Notifications->getQuery();
        $query->where("#userId = {$userId}");
        $query->limit(1);
        
        $cQuery = clone $query;
        
        $query->XPR('modifiedOnTop', 'datetime', 'IF((#modifiedOn > #lastTime), #modifiedOn, #lastTime)');
        $query->orderBy('#modifiedOnTop', 'DESC');
        
        $lastRec = $query->fetch();
        if (!$lastRec) {
            return new core_ET('');
        }

        $lRecModifiedOnTop = $lastRec->modifiedOnTop;
        
        // Ако времето на промяна съвпада с текущото
        if ($lRecModifiedOnTop >= $now) {
            $lRecModifiedOnTop = dt::subtractSecs(5, $now);
        }
        
        $lastModifiedOnKey = $lRecModifiedOnTop;
        $lastModifiedOnKey .= '|' . $lastRec->id;
        
        // Инвалидиране на кеша след 5 минути
        $lastModifiedOnKey .= '|' . (int) (dt::mysql2timestamp($lRecModifiedOnTop) / 300);
        
        $modifiedBefore = dt::subtractSecs(180);
        
        // Инвалидиране на кеша след запазване на подредбата - да не стои запазено до следващото инвалидиране
        $cQuery->where(array("#modifiedOn > '[#1#]'", $modifiedBefore));
        $cQuery->orWhere(array("#lastTime > '[#1#]'", $modifiedBefore));
        $cQuery->limit(1);
        $cQuery->orderBy('modifiedOn', 'DESC');
        $cQuery->orderBy('lastTime', 'DESC');
        if ($cLastRec = $cQuery->fetch()) {
            $lRecLastTime = $lastRec->lastTime ?? null;
            
            // Ако времето на промяна съвпада с текущото
            if ($lRecLastTime >= $now) {
                $lRecLastTime = dt::subtractSecs(5, $now);
            }
            
            $lastModifiedOnKey .= '|' . $lRecLastTime;
            $lastModifiedOnKey .= '|' . $cLastRec->id;
        }
        
        $cntQuery = $Notifications->getQuery();
        $cntQuery->where("#userId = {$userId} AND #hidden != 'yes'");
        $cntQuery->show('id');
        $nCnt = $cntQuery->count();
        
        $key = md5($userId . '_' . Request::get('ajax_mode') . '_' . Mode::get('screenMode') . '_' . Request::get('P_bgerp_Notifications') . '_' . Request::get('noticeSearch') . '_' . core_Lg::getCurrent() . '_' . $nCnt . '_' . core_page_Wrapper::getInternalTheme());
        
        list($tpl, $modifiedOnKey) = core_Cache::get('Notifications', $key);
        
        if (!$tpl || $modifiedOnKey != $lastModifiedOnKey) {
            
            // Създаваме обекта $data
            $data = new stdClass();
            
            // Създаваме заявката
            $data->query = $Notifications->getQuery();
            
            $data->query->show('msg,state,userId,priority,cnt,url,customUrl,modifiedOn,modifiedBy,searchKeywords');
            
            // Подготвяме полетата за показване
            $data->listFields = 'modifiedOn=Време,msg=Съобщение';
            
            $data->query->where("#userId = {$userId} AND #hidden != 'yes'");
            
            $data->query->XPR('modifiedOnTop', 'datetime', "IF((((#modifiedOn >= '{$modifiedBefore}') || (#state = 'active') || (#lastTime >= '{$modifiedBefore}'))), IF(((#state = 'active') || (#lastTime > #modifiedOn)), #modifiedOn, #lastTime), NULL)");
            $data->query->orderBy('modifiedOnTop', 'DESC');
            
            $data->query->orderBy('modifiedOn=DESC');
            
            if (Mode::is('screenMode', 'narrow') && !Request::get('noticeSearch')) {
                $data->query->where("#state = 'active'");
                
                // Нотификациите, модифицирани в скоро време да се показват
                $data->query->orWhere("#modifiedOn >= '{$modifiedBefore}'");
                $data->query->orWhere("#lastTime >= '{$modifiedBefore}'");
            }
            
            // Подготвяме филтрирането
            $Notifications->prepareListFilter($data);
            
            // Подготвяме навигацията по страници
            $Notifications->prepareListPager($data);
            
            // Подготвяме записите за таблицата
            $Notifications->prepareListRecs($data);
            
            // Подготвяме редовете на таблицата
            $Notifications->prepareListRows($data);
            
            // Подготвяме заглавието на таблицата
            $data->title = tr('Известия');
            
            // Подготвяме лентата с инструменти
            $Notifications->prepareListToolbar($data);
            
            // Рендираме изгледа
            $tpl = $Notifications->renderPortal($data);
            
            core_Cache::set('Notifications', $key, array($tpl, $lastModifiedOnKey), doc_Setup::get('CACHE_LIFETIME'));
        }
        
        //Задаваме текущото време, за последно преглеждане на нотификациите
        Mode::setPermanent('lastNotificationTime', time());
        
        return $tpl;
    }
    
    
    /**
     * Преброява отворените нотификации за всеки потребител
     */
    public static function getOpenCnt($userId = null)
    {
        if (empty($userId)) {
            $userId = core_Users::getCurrent();
        }
        
        if ($userId > 0) {
            $cnt = core_Cache::get('OpenNtfCnt', $userId);
            if($cnt === false) {
                $query = self::getQuery();
                $cnt = $query->count("#userId = {$userId} AND #state = 'active' AND #hidden = 'no'");
                core_Cache::set('OpenNtfCnt', $userId, $cnt, 10);
            }
        } else {
            $cnt = 0;
        }
        
        return $cnt;
    }
    
    
    /**
     * Връща времето на последната нотификация
     *
     * @userId NULL|integer $userId
     * @$state NULL|string $state
     * @$state boolean $useHidden
     * @$state string $order
     * @$state string $field
     *
     * @return NULL|datetime
     */
    public static function getLastNotificationTime($userId = null, $state = null, $useHidden = false, $order = 'DESC', $field = 'modifiedOn')
    {
        $query = self::getQuery();
        
        if ($userId) {
            $query->where(array("#userId = '[#1#]'", $userId));
        }
        
        if ($state) {
            $query->where(array("#state = '[#1#]'", $state));
        }
        
        if (!$useHidden) {
            $query->where("#hidden = 'no'");
        }
        
        $query->limit(1);
        
        $query->orderBy($field, $order);
        
        $query->show($field);
        
        $resRec = $query->fetch();
        
        if (!$resRec) {
            
            return ;
        }
        
        return $resRec->{$field} ?? null;
    }
    
    
    /**
     * Рендира портала
     *
     * @deprecated
     */
    public function renderPortal($data)
    {
        $Notifications = cls::get('bgerp_Notifications');
        
        // Ако се вика по AJAX
        if (!Request::get('ajax_mode')) {
            $divId = $Notifications->getDivId();
            
            $tpl = new ET("
                <div class='clearfix21 portal'>
                <div class='legend'><div style='float:left'>[#PortalTitle#]</div>
                [#ListFilter#]<div class='clearfix21'></div></div>
                
                <div id='{$divId}'>
                    <!--ET_BEGIN PortalTable-->
                        [#PortalTable#]
                    <!--ET_END PortalTable-->
                </div>
                
                [#PortalPagerBottom#]
                </div>
            ");
            
            // Попълваме титлата
            if (!Mode::is('screenMode', 'narrow')) {
                $tpl->append($data->title, 'PortalTitle');
            }
            
            if ($data->listFilter) {
                $formTpl = $data->listFilter->renderHtml();
                $formTpl->removeBlocks();
                $formTpl->removePlaces();
                $tpl->append($formTpl, 'ListFilter');
            }
            
            // Попълваме долния страньор
            $tpl->append($Notifications->renderListPager($data), 'PortalPagerBottom');
        } else {
            $tpl = new ET('[#PortalTable#]');
        }
        
        // Попълваме таблицата с редовете
        $tpl->append($Notifications->renderListTable($data), 'PortalTable');
        jquery_Jquery::runAfterAjax($tpl, 'getContextMenuFromAjax');
        
        return $tpl;
    }
    
    
    /**
     * Филтър на on_AfterPrepareListFilter()
     * Малко манипулации след подготвянето на формата за филтриране
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    public static function on_AfterPrepareListFilter($mvc, $data)
    {
        $data->listFilter->view = 'horizontal';
        
        if (strtolower(Request::get('Act')) == 'show') {
            $data->listFilter->showFields = $mvc->searchInputField;
            
            bgerp_Portal::prepareSearchForm($mvc, $data->listFilter);
        } else {
            
            // Добавяме поле във формата за търсене
            $data->listFilter->FNC('usersSearch', 'users(rolesForAll=ceo|admin, rolesForTeams=ceo|manager|admin)', 'caption=Потребител,input,silent,autoFilter');
            
            // Кои полета да се показват
            $data->listFilter->showFields = "{$mvc->searchInputField}, usersSearch";
            
            // Инпутваме полетата
            $data->listFilter->input();
            
            // Бутон за филтриране
            $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
            
            // Ако не е избран потребител по подразбиране
            if (empty($data->listFilter->rec->usersSearch)) {
                if (!empty($data->listFilter->rec->id)) {
                    $f = 'all_users';
                } else {
                    $uArr = $data->listFilter->getField('usersSearch')->type->getUserFromTeams();
                    reset($uArr);
                    $f = key($uArr);
                }
                
                $default = $data->listFilter->getField('usersSearch')->type->fitInDomain($f);
                $data->listFilter->setDefault('usersSearch', $default);
            }
            
            // Ако има филтър
            if ($filter = $data->listFilter->rec) {

                // Ако се търси по всички и има права ceo
                if ((strpos($filter->usersSearch ?? '', '|-1|') !== false) && (haveRole('ceo'))) {
                    // Търсим всичко
                } else {
                    if (isset($filter->usersSearch)) {
                        // Масив с потребителите
                        $usersArr = type_Keylist::toArray($filter->usersSearch);

                        // Ако има избрани потребители
                        if (countR((array) $usersArr)) {

                            // Показваме всички потребители
                            $data->query->orWhereArr('userId', $usersArr);
                        } else {

                            // Не показваме нищо
                            $data->query->where('1=2');
                        }
                    }
                }
            }
        }
        
        $data->query->orderBy('#modifiedOn', 'DESC');
    }
    
    
    /**
     * Абонира функцията за промяна на броя на нотификациите по AJAX
     *
     * $param core_ET|NULL $tpl
     *
     * @return core_ET $tpl
     */
    public static function subscribeCounter($tpl = null)
    {
        if (!$tpl) {
            $tpl = new ET("");
        }

        $url = array('bgerp_Notifications', 'notificationsCnt');
        if(core_Users::isContractor()){
            // Ако е събскрайбнато от външния изглед на партньор да се подава и кой е избрания таб
            $url['externalTab'] = Mode::get('currentExternalTab');
        }

        if (core_Users::getCurrent()) {
            core_Ajax::subscribe($tpl, $url, 'notificationsCnt', 5000);
        }

        return $tpl;
    }
    
    
    /**
     * Екшън, който връща броя на нотификациите в efae
     */
    public function act_NotificationsCnt()
    {
        // Ако заявката е по ajax
        if (Request::get('ajax_mode')) {
            
            // Броя на нотификациите
            $notifCnt = (int) static::getOpenCnt();
            
            $res = array();
            
            // Добавяме резултата
            $obj = new stdClass();
            $obj->func = 'notificationsCnt';
            $obj->arg = array('id' => 'nCntLink', 'cnt' => $notifCnt, 'notifyTime' => 1000 * dt::mysql2timestamp(self::getLastNotificationTime(core_Users::getCurrent())));
            if (Request::get('notificationBellOpen', 'int') && haveRole('powerUser')) {
                $obj->arg['bellVersion'] = self::getBellVersion((int) core_Users::getCurrent());
            }
            
            $res[] = $obj;

            // Ако има увеличаване - пускаме звук
            $lastCnt = (int) Mode::get('NotificationsCnt');

            // Ако е партньор да се рефрешне и броя на нотификациите в блока на
            if(core_Users::isContractor()){
                if($lastCnt != $notifCnt){
                    $obj1 = new stdClass();
                    $obj1->func = 'notificationsCnt';
                    $notAttr = Request::get('externalTab') == 'colab_Notifications' ? "title=Преглед на непрочетените известия,class=selected-external-tab" : "title=Преглед на непрочетените известия";
                    $notificationLinkTpl = ht::createLink($notifCnt, array('colab_Notifications', 'Show'), false, $notAttr);
                    $obj1->arg = array('id' => 'notificationCountStatus', 'cnt' => $notifCnt, 'html' => $notificationLinkTpl->getContent(), 'notifyTime' => 1000 * dt::mysql2timestamp(self::getLastNotificationTime(core_Users::getCurrent())));
                    $res[] = $obj1;
                }
            }

            if ($notifCnt > $lastCnt) {
                $newNotifCnt = $notifCnt - $lastCnt;
                
                if ($newNotifCnt == 1) {
                    $notifStr = $newNotifCnt . ' ' . tr('ново известие');
                } else {
                    $notifStr = $newNotifCnt . ' ' . tr('нови известия');
                }

                if ($newNotifCnt > 0) {
                    $notifyArr = array('title' => $notifStr, 'blinkTimes' => 2);

                    // Добавяме и звук, ако е зададено
                    $notifSound = bgerp_Setup::get('SOUND_ON_NOTIFICATION');
                    if ($notifSound != 'none') {
                        $notifyArr['soundOgg'] = sbf("sounds/{$notifSound}.ogg", '');
                        $notifyArr['soundMp3'] = sbf("sounds/{$notifSound}.mp3", '');
                    }

                    $obj = new stdClass();
                    $obj->func = 'Notify';
                    $obj->arg = $notifyArr;
                    $res[] = $obj;
                }
            }
            
            // Записваме в сесията последно изпратените нотификации, ако има промяна
            if ($notifCnt != $lastCnt) {
                if (core_Users::getCurrent()) {
                    Mode::setPermanent('NotificationsCnt', $notifCnt);
                } else {
                    Mode::setPermanent('NotificationsCnt', null);
                }
            }
            
            return $res;
        }
    }
    
    
    /**
     * Колко нови за потребителя нотификации има, след последното разглеждане на портала?
     */
    public static function getNewCntFromLastOpen($userId = null, $arg = null)
    {
        if (!$userId) {
            $userId = core_Users::getCurrent();
        }
        
        $lastTime = bgerp_LastTouch::get('portal', $userId);
        
        if (!$lastTime) {
            $lastTime = '2000-01-01';
        }
        
        $res = self::count("#state = 'active' AND #hidden = 'no' AND #userId = {$userId} AND #modifiedOn >= '{$lastTime}'");
        
        
        if (is_array($arg) && !empty($arg['priority'])) {
            if ($msgRec = self::fetch("#state = 'active' AND #hidden = 'no' AND #userId = {$userId} AND #modifiedOn >= '{$lastTime}' AND #priority = 'alert'")) {
                $priority = 'alert';
            } elseif ($msgRec = self::fetch("#state = 'active' AND #hidden = 'no' AND #userId = {$userId} AND #modifiedOn >= '{$lastTime}' AND #priority = 'warning'")) {
                $priority = 'warning';
            } else {
                $priority = 'normal';
            }
            
            $res = array('cnt' => $res, 'priority' => $priority);
            
            if (is_object($msgRec)) {
                $res['msg'] = $msgRec->msg;
            }
        }
        
        return $res;
    }
    
    
    /**
     * Връща id, което ще се използва за обграждащия div на таблицата, който ще се замества по AJAX
     *
     * @return string
     *
     * @deprecated
     */
    public function getDivId()
    {
        return $this->className . '_PortalTable';
    }
    
    
    /**
     * Връща хеша за листовия изглед. Вика се от bgerp_RefreshRowsPlg
     *
     * @param string $status
     *
     * @return string
     *
     * @see bgerp_RefreshRowsPlg
     */
    public function getContentHash($status)
    {
        // Премахваме всички тагове без 'a'
        // Това е необходимо за да определим когато има промяна в състоянието на някоя нотификация
        // Трябва да се премахват другите тагове, защото цвета се променя през няколко секунди
        // и това би накарало всеки път да се обновяват нотификациите.
        
        $status = strip_tags($status, '<a>');
        
        $status = preg_replace('/context-holder[0-9]{1,4}_[0-9]{1,2}/i', '', $status);
        
        $hash = md5(trim($status));
        
        return $hash;
    }
    
    
    /**
     * Изтрива стари записи в bgerp_Notifications
     */
    public function cron_DeleteOldNotifications()
    {
        $closedBefore = dt::addDays(-1 * (bgerp_Setup::get('NOTIFICATION_KEEP_DAYS') / (24 * 3600)));
        $modifiedBefore = dt::addDays(-1 * ((bgerp_Setup::get('NOTIFICATION_KEEP_DAYS') * 2) / (24 * 3600)));
        
        $res = self::delete("((#closedOn IS NOT NULL) AND (#closedOn < '{$closedBefore}')) OR (#modifiedOn < '{$modifiedBefore}')");
        
        if ($res) {
            $this->logNotice("Бяха изтрити {$res} записа");
            
            return "Бяха изтрити {$res} записа от " . $this->className;
        }
    }
    
    
    /**
     * Изтриваме недостъпните нотификации към съответните потребители
     */
    public function cron_HideInaccesable()
    {
        $query = self::getQuery();
        $before = dt::subtractSecs(180000); // преди 50 часа
        $query->setUnion(array("#modifiedOn >= '[#1#]'", $before));
        $query->setUnion(array("#closedOn >= '[#1#]'", $before));
        $query->setUnion(array("#lastTime >= '[#1#]'", $before));
        $query->setUnion(array("#activatedOn >= '[#1#]'", $before));
        $query->orderBy('modifiedOn', 'DESC');

        $isColabInstalled = core_Packs::isInstalled('colab');
        while ($rec = $query->fetch()) {
            $urlArr = self::getUrl($rec);

            $act = strtolower($urlArr['Act'] ?? 'default');
            $ctr = $urlArr['Ctr'] ?? null;
            $id = $urlArr['id'] ?? null;
            $folderId = $urlArr['folderId'] ?? null;
            $cRec = null;
            
            if ($act == 'default') {
                $act = 'list';
            }
            
            if (($act != 'single') && ($act != 'list')) {
                continue;
            }

            $isPartner = core_Users::isContractor($rec->userId);
            try {
                if (!$ctr) {
                    continue;
                }
                
                if ((!cls::load($ctr, true)) || ($id && !($cRec = $ctr::fetch($id)))) {
                    self::delete($rec->id);
                    self::logInfo('Изтрита нотификация за премахнат ресурс', $rec->id);
                } else {

                    if ($ctr == 'doc_Threads' && $folderId && $act == 'list') {
                        $haveRight = doc_Folders::haveRightFor('single', $folderId, $rec->userId);
                    } else {
                        $haveRight = $ctr::haveRightFor($act, $id, $rec->userId);

                        // Ако е инсталиран пакета `colab` и потребителя е партньор и екшъна е сингъл и няма достъп до него
                        if($isColabInstalled && $act == 'single' && $isPartner && !$haveRight){

                            // Ако сингъла е към документ, който е видим за партньори и нишката му е видима от този партньор
                            if(cls::haveInterface('doc_DocumentIntf', $ctr)){
                                $docRec = $ctr::fetch($id, 'threadId,containerId');
                                $haveRight = colab_Threads::haveRightFor('single', doc_Threads::fetch($docRec->threadId), $rec->userId);

                                // Ако няма достъп до него, да не го вижда
                                if($haveRight){
                                    $visibleForPartners = doc_Containers::fetchField($docRec->containerId, 'visibleForPartners');
                                    if($visibleForPartners != 'yes'){
                                        $haveRight = false;
                                    }
                                }
                            }
                        }
                    }

                    if (!$haveRight && ($rec->hidden == 'no')) {
                        $rec->hidden = 'yes';
                        self::save($rec, 'hidden,modifiedOn,modifiedBy');
                        
                        self::logInfo('Скрит недостъпен ресурс', $rec->id);
                    } elseif ($haveRight && ($rec->hidden == 'yes')) {
                        if (!$rec->cnt) {
                            continue;
                        }
                        
                        if (!$cRec || ($cRec->state == 'rejected')) {
                            continue;
                        }
                        
                        $rec->hidden = 'no';
                        self::save($rec, 'hidden');
                        
                        self::logInfo('Показан достъпен ресурс', $rec->id);
                    }
                }
            } catch (core_exception_Expect $e) {
                reportException($e);
                continue;
            }
        }
    }
    
    
    /**
     * Извиква се след изтриване на записи
     *
     * @author Ivelin Dimov <ivelin_pdimov@abv.bg>
     */
    protected static function on_AfterDelete($mvc, &$res, $query)
    {
        // Премахва кеша за броя на нотификациите на засегнатите потребители
        $users = array();
        foreach ((array) $query->getDeletedRecs() as $dRec) {
            core_Cache::remove('OpenNtfCnt', $dRec->userId);
            $users[$dRec->userId] = $dRec->userId;
        }
        foreach ($users as $userId) {
            self::changeUserVersion($userId);
        }
    }


    /**
     * Извиква се след запис в модела
     */
    protected static function on_AfterSave($mvc, &$id, $rec, $fields = null, $mode = null)
    {
        $userId = $rec->userId ?? (!empty($rec->id) ? self::fetchField($rec->id, 'userId') : null);
        self::changeUserVersion($userId);
    }


    /**
     * Сменя маркера за промяна в известията на потребителя
     *
     * Пази се в базата, а не в core_Cache: CLI процесите не виждат APCu паметта на уеб сървъра.
     */
    protected static function changeUserVersion($userId)
    {
        if (empty($userId)) {

            return;
        }

        core_Permanent::set('NtfVersion_' . $userId, uniqid('', true), core_Permanent::FOREVER_VALUE);
    }


    /**
     * Маркер, който е различен след всяка промяна в известията на потребителя
     *
     * @param int $userId
     *
     * @return string
     */
    public static function getUserVersion($userId)
    {
        return (string) core_Permanent::get('NtfVersion_' . $userId);
    }


    /**
     * Извиква се преди вкарване на запис в таблицата на модела
     */
    public static function on_BeforeSave(&$invoker, &$id, &$rec, &$fields = null)
    {
        // Премахва кеша за броя на нотификациите на този потребител
        $userId = $rec->userId ?? (!empty($rec->id) ? self::fetchField($rec->id, 'userId') : null);
        if (isset($userId)) {
            core_Cache::remove('OpenNtfCnt', $userId);
        }

        if (!empty($rec->id)) {
            if ($fields !== null) {
                $fields = arr::make($fields, true);
            }
            
            // Ако няма да се записва само 'lastTime', сетваме стойността от modifiedOn
            if (!isset($fields) || (!($fields['lastTime'] ?? null) && ($fields['modifiedOn'] ?? null))) {
                $modifiedOn = self::fetchField($rec->id, 'modifiedOn', false);
                $rec->lastTime = $modifiedOn;
                
                if ($fields !== null) {
                    $fields['lastTime'] = 'lastTime';
                }
            }
        }
        
        if (isset($rec->url)) {
            $rec->urlId = self::prepareUrlId($rec->url);
        }
        
        if (isset($rec->customUrl)) {
            $rec->customUrlId = self::prepareUrlId($rec->customUrl);
        }
    }


    /**
     * Извиква се преди изпълняването на екшън
     */
    protected static function on_BeforeAction($mvc, &$res, $action)
    {
        if(!in_array($action, array('groupmark', 'groupunmark'))) return;
        $mvc->requireRightFor('groupmark');
        $selected = Request::get('Selected');
        $selArr = arr::make($selected);
        if(!countR($selArr)) followRetUrl(array(), 'Няма избрани нотификации');

        $nQuery = static::getQuery();
        $nQuery->in('id', $selArr);
        $msg = null;

        // Маркиране/отмаркирване на избраните нотификации
        $count = 0;
        while ($nRec = $nQuery->fetch()){
            if($nRec->state == 'closed' && $action == 'groupunmark') continue;
            if($nRec->state == 'active' && $action == 'groupmark') continue;

            if($action == 'groupunmark'){
                $msg = 'отмаркирахте';
                $nRec->state = 'closed';
            } else {
                $msg = 'маркирахте';
                $nRec->state = 'active';
            }

            $nRec->lastTime = dt::now();
            self::save($nRec, 'state, lastTime');
            $count++;
        }

        followRetUrl(null, "|Успешно {$msg} нотификации|*: {$count}!");
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if($action == 'groupmark' && isset($rec)){
            if($rec->state == 'active'){
                $requiredRoles = 'no_one';
            }
        }

        if($action == 'groupunmark' && isset($rec)){
            if($rec->state == 'closed'){
                $requiredRoles = 'no_one';
            }
        }
    }
}
