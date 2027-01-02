<?php


/**
 *
 *
 * @category  bgerp
 * @package   ai
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_Dialogs extends core_Master
{


    /**
     * Заглавие на мениджъра
     */
    public $title = 'Диалози';


    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'core_ManagerIntf, fileman_CameraIntf';


    /**
     * Заглавие на мениджъра
     */
    public $singleTitle = 'Диалог';


    /**
     * Плъгини за зареждане
     *
     * plg_Rejected е най-отпред, защото core_BaseClass::invoke() върви в обратен ред -
     * така той се включва последен и добавя кошчето към вече описаното от plg_State2 поле.
     */
    public $loadList = 'plg_Rejected, plg_Created, plg_Modified, ai_Wrapper, plg_Sorting, plg_Search, plg_RowTools2, plg_State2, plg_RefreshRows';


    /** Check the visible list for changes every 20 seconds. */
    public $refreshRowsTime = 20000;


    /** Keep state colors without grouping conversations by state. */
    public $state2PreventOrderingByState = true;


    /**
     * Кой може да променя състоянието на кандидатите по дадено запитване
     */
    var $canChangestate = 'aiMaster, admin';


    /**
     * Кой може да оттегля разговорите?
     */
    public $canReject = 'aiMaster, admin';


    /**
     * Кой може да възстановява оттеглените разговори?
     */
    public $canRestore = 'aiMaster, admin';


    /**
     * Кой има право да го променя?
     */
    public $canEdit = 'no_one';


    /**
     * Старата форма за добавяне през промпт (ai_Prompts) е оттеглена - нов разговор се
     * започва през act_Ask() (виж canAsk)
     */
    public $canAdd = 'no_one';


    /**
     * Кой може да започне разговор с Аида (act_Ask без id); в съществуващ разговор пита само
     * собственикът (виж on_AfterGetRequiredRoles())
     */
    public $canAsk = 'ai';

    /** Granted per chat to its owner and explicitly shared users. */
    public $canComment = 'no_one';

    const SHARING_LOCK_PREFIX = 'aiDialogSharing_';


    /**
     * Кой може да започне разговор с дебъг лог (само в режим „При поискване“ - виж AI_DEBUG)
     */
    public $canStartdebug = 'aiMaster, admin';


    /**
     * След колко секунди без мишка и клавиатура потребителят се смята за „не пред екрана“ -
     * тогава готовият отговор не презарежда страницата, за да остане известието (виж
     * act_AjaxRefresh())
     */
    const IDLE_RELOAD_SECS = 60;


    /**
     * Потребителят е „пред разговора“, ако страницата го е обновила преди до WATCHING_SECS секунди
     * след не повече от WATCHING_IDLE_SECS секунди без мишка и клавиатура - тогава въпросът на
     * Аида не праща известие веднага (виж ai_DialogTurns::notifyQuestion())
     */
    const WATCHING_SECS = 25;
    const WATCHING_IDLE_SECS = 30;


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ai';


    /**
     * Кой може да разглежда отделен диалог?
     */
    public $canSingle = 'ai';


    /**
     * Кой има право да изтрива?
     */
    public $canDelete = 'no_one';


    /**
     * Кой може да редактира системните роли
     */
    public $canEditsysdata = 'aiMaster, admin';


    /**
     * Кой има право да изтрива потребителите, създадени от системата?
     */
    public $canDeletesysdata = 'aiMaster, admin';


    /**
     * Полета по които се прави пълнотекстово търсене от плъгина plg_Search
     */
    public $searchFields = 'promptId, question, answer, result, data, classId, objectId, object, briefQuestion, subject, lastMessagePreview';


    /**
     * Шаблон за единичния изглед
     */
    public $singleLayoutFile = 'ai/tpl/SingleLayoutDialog.shtml';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'subject=Тема, createdBy=Автор, resourceUsage=Ресурс, sessionDuration=Време, lastActivityOn=Последно';


    /**
     * Хипервръзка на даденото поле и поставяне на икона за индивидуален изглед пред него
     */
    public $rowToolsSingleField = 'subject';


     /**
     * Описание на модела
     */
    public function description()
    {
        // Архивен промпт или агент (текущ флоу през
        // ai_Agents - вижте sessionId по-долу) - точно едно от двете е налично за даден ред
        $this->FLD('promptId', 'int', 'caption=Промпт,input=none');
        $this->FLD('sessionId', ai_DialogEngine::getKeyType('session'), 'caption=LLM сесия, input=none');
        $this->FLD('briefQuestion', 'text', 'caption=Въпрос->Съкратен');
        $this->FLD('question', 'text(100000000)', 'caption=Въпрос->Пълен, input=none');
        $this->FLD('answer', 'text(100000000)', 'caption=Отговор, input=none');
        $this->FLD('result', 'blob(serialize, compress)', 'caption=Резултат, input=none');
        $this->FLD('data', 'blob(serialize, compress)', 'caption=Данни, input=none');
        $this->FLD('classId', 'class', 'caption=Документ клас, input=none,column=none, single=none, silent');
        $this->FLD('objectId', 'int', 'caption=Ид на документ, input=none,column=none, single=none, silent');
        $this->FNC('object', 'varchar', 'caption=Обект, input=none');
        $this->FNC('resourceUsage', 'varchar', 'caption=Ресурс, input=none, single=none, smartCenter');

        // Разговор с Аида (kind=chat, ходовете са в ai_DialogTurns) или запис от стария поток
        // през промпт (kind=docAssist - виж get()). Полетата по-долу
        // се попълват от кода, не от формата; правата и видимостта зависят от kind (виж
        // on_AfterGetRequiredRoles() и getVisibilityCondition())
        $this->FLD('kind', 'enum(docAssist=Помощ при документ, chat=Разговор)', 'caption=Вид, notNull, value=docAssist, input=none');
        $this->FLD('state', 'enum(draft=Чернова,active=Активно,closed=Затворено,stopped=Спряно,rejected=Оттеглено,pending=Заявка)', 'caption=Състояние,input=none,notNull,value=active,smartCenter');
        $this->FLD('subject', 'varchar(255)', 'caption=Тема, input=none');
        // Ръчно преименуван разговор - агентът вече не сменя темата
        $this->FLD('subjectByUser', 'enum(no=Не, yes=Да)', 'caption=Тема от потребителя, notNull, value=no, input=none, column=none');
        $this->FLD('sharedUsers', 'userList(showClosedUsers=no)', 'caption=Споделяне, input=none');
        $this->FLD('lastActivityOn', 'datetime(format=smartTime)', 'caption=Последна активност, input=none');
        $this->FLD('lastMessagePreview', 'varchar(500)', 'caption=Последно съобщение, input=none, column=none');
        // Разговорът, от който този е продължение
        $this->FLD('parentDialogId', 'key(mvc=ai_Dialogs, allowEmpty)', 'caption=Продължение на, input=none, column=none');
        // Indexed starting context; documents read later do not change the topic.
        $this->FLD('originContainerId', 'key(mvc=doc_Containers,allowEmpty)', 'caption=Начален документ,input=none,column=none,single=none');
        $this->FLD('originThreadId', 'key(mvc=doc_Threads,allowEmpty)', 'caption=Начална нишка,input=none,column=none,single=none');
        $this->FLD('originFolderId', 'key(mvc=doc_Folders,allowEmpty)', 'caption=Начална папка,input=none,column=none,single=none');
        // Започнат с „Дебъг“: сесията му пише дебъг лог (виж ai_DialogEngine::runTurn())
        $this->FLD('debug', 'enum(no=Не, yes=Да)', 'caption=Дебъг, notNull, value=no, input=none, column=none');

        $this->setDbIndex('classId, objectId');
        $this->setDbIndex('promptId');
        $this->setDbIndex('sessionId');
        $this->setDbIndex('kind');
        $this->setDbIndex('originContainerId');
        $this->setDbIndex('originThreadId');
        $this->setDbIndex('originFolderId');
    }


    /**
     * Кратка тема от произволен текст - първият непразен ред без bbCode тагове, ограничен по
     * дължина. Временно заглавие на разговор, докато агентът не зададе тема, и тема на старите
     * записи от документните форми (от краткия въпрос).
     *
     * @param string $text
     * @param int    $maxLen  Максимална дължина в символи (с многоточието)
     *
     * @return string
     */
    public static function makeSubject($text, $maxLen = 120)
    {
        $subject = '';
        foreach (preg_split('/\R+/u', self::stripMarkup($text)) as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line));
            if ($line !== '') {
                $subject = $line;
                break;
            }
        }

        return self::cutText($subject, $maxLen);
    }


    /**
     * Кратък откъс от произволен текст за списъка с разговори - целият текст без bbCode тагове
     * и нови редове, ограничен по дължина
     *
     * @param string $text
     * @param int    $maxLen
     *
     * @return string
     */
    public static function makePreview($text, $maxLen = 200)
    {
        return self::cutText(trim(preg_replace('/\s+/u', ' ', self::stripMarkup($text))), $maxLen);
    }


    /**
     * Текстът без HTML и bbCode тагове (таговете най-често обвиват думи в изречение - махат се
     * без интервал, за да не се получи "2+3 ?")
     */
    protected static function stripMarkup($text)
    {
        return preg_replace('/\[\/?[a-z][^\]]*\]/i', '', strip_tags((string) $text));
    }


    /**
     * Ограничава текста до $maxLen символа с многоточие. PCRE с модификатор u брои символи,
     * не байтове - без зависимост от mbstring
     */
    protected static function cutText($text, $maxLen)
    {
        if (preg_match('/^(.{' . max(1, (int) $maxLen - 1) . '}).+$/us', $text, $matches)) {
            $text = rtrim($matches[1]) . '…';
        }

        return $text;
    }


    /**
     * Споделен ли е разговорът изрично с потребителя (собственикът не е "споделен")
     *
     * @param stdClass $rec
     * @param int      $userId
     *
     * @return bool
     */
    public static function isSharedWith($rec, $userId)
    {
        return $userId > 0 && type_Keylist::isIn($userId, $rec->sharedUsers ?? '');
    }


    /** The owner can receive replies without being added to the dialog's sharing list. */
    public static function getParticipants($rec)
    {
        $users = keylist::toArray($rec->sharedUsers ?? '');
        $owner = (int) ($rec->createdBy ?? 0);
        if ($owner > 0) {
            $users[$owner] = $owner;
        }

        return $users;
    }


    /** Допълнително право само за преглед на чатове на ръководители. */
    public static function canReviewCeoChats($userId = null)
    {
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();
        $allowed = false;
        if ($userId > 0 && core_Users::haveRole('ai', $userId)) {
            cls::get(__CLASS__)->invoke('CanReviewCeoChats', array(&$allowed, $userId));
        }

        return $allowed;
    }


    /** Документните помощници и самостоятелните сесии не са разговори с Аида. */
    public static function isCeoChat($rec)
    {
        return ($rec->kind ?? null) === 'chat' && (int) ($rec->createdBy ?? 0) > 0
            && core_Users::haveRole('ceo', (int) $rec->createdBy);
    }


    /**
     * Разговорите са видими за автора, споделените потребители и aiMaster.
     * Старите записи от документните форми се включват в списъка само за aiMaster/admin.
     *
     * @param int|null $userId  По подразбиране текущият потребител
     * @param array    $fields  Имена на полетата в заявката, когато условието се прилага през
     *                          EXT полета от друг модел: id, kind, createdBy, sharedUsers
     * @param bool     $reviewCeoChats Включва служебния преглед само в екраните, които го поддържат.
     *
     * @return string  Условие за where(); '1 = 2', ако потребителят не вижда нищо
     */
    public static function getVisibilityCondition($userId = null, $fields = array(), $reviewCeoChats = false)
    {
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();
        $f = array_merge(array('id' => 'id', 'kind' => 'kind', 'createdBy' => 'createdBy', 'sharedUsers' => 'sharedUsers'), (array) $fields);

        $conditions = array();
        if ($userId > 0) {
            if (core_Users::haveRole('aiMaster', $userId)) {
                $conditions[] = "(#{$f['kind']} = 'chat')";
            } else {
                $conditions[] = "(#{$f['kind']} = 'chat' AND (#{$f['createdBy']} = {$userId} OR LOCATE('|{$userId}|', #{$f['sharedUsers']})))";
            }
        }
        if (core_Users::haveRole('aiMaster,admin', $userId)) {
            $conditions[] = "(#{$f['kind']} IS NULL OR #{$f['kind']} != 'chat')";
        }

        $visible = countR($conditions) ? implode(' OR ', $conditions) : '1 = 2';
        $ceos = array_keys(core_Users::getUsersByRoles('ceo', null, 'active,blocked,closed,draft,rejected'));
        if ($ceos) {
            $visible = '(' . $visible . ") AND (#{$f['createdBy']} NOT IN (" . implode(',', $ceos)
                . ") OR #{$f['createdBy']} = {$userId} OR LOCATE('|{$userId}|', #{$f['sharedUsers']}))";
            if ($reviewCeoChats && self::canReviewCeoChats($userId)) {
                $visible = '(' . $visible . " OR (#{$f['kind']} = 'chat' AND #{$f['createdBy']} IN (" . implode(',', $ceos) . ')))';
            }
        }
        // Партньорските разговори са само за aiMaster, а тези с непознат режим - за никого
        if ($visible !== '1 = 2' && ($access = ai_DialogAccess::getCondition($f['id'], core_Users::haveRole('aiMaster', $userId)))) {
            $visible = '(' . $visible . ') AND ' . $access;
        }

        return $visible;
    }


    /** Enforce denial before requireRole(), which permits debug overrides. */
    public static function requireRightFor($action, $rec = null, $userId = null, $retUrl = null)
    {
        if (!static::haveRightFor($action, $rec, $userId) && parent::haveRightFor($action, $rec, $userId)) error('403 Недостъпен ресурс');

        return parent::requireRightFor($action, $rec, $userId, $retUrl);
    }

    /** CEO privacy is checked before framework roles, including debug and cached rights. */
    public static function haveRightFor($action, $rec = null, $userId = null)
    {
        $record = is_object($rec) ? $rec : ($rec ? self::fetch($rec, '*', false) : null);
        if ($record && !self::canAccessCeoDialog($record, $userId)) {
            if (!in_array(strtolower($action), array('single', 'read'), true)
                || !self::isCeoChat($record) || !self::canReviewCeoChats($userId)) return false;
        }
        // Режимът на достъп също е преди ролите: debug не го заобикаля
        if ($record && !ai_DialogAccess::allows($record->id ?? null, $action, $userId)) return false;

        return parent::haveRightFor($action, $rec, $userId);
    }


    public static function canAccessCeoDialog($rec, $userId = null)
    {
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();
        $owner = (int) ($rec->createdBy ?? 0);

        return $owner <= 0 || !core_Users::haveRole('ceo', $owner)
            || ($userId > 0 && ($owner === $userId || self::isSharedWith($rec, $userId)));
    }


    /** За единична сесия служебното четене минава и през правата за техническия екран. */
    public static function canAccessCeoSession($session, $userId = null, $sessions = null, $dialogs = null, $reviewCeoChats = false)
    {
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();

        return self::checkCeoSessionOwners($session, $userId, $sessions, $dialogs, $reviewCeoChats && self::canReviewCeoSessions($userId));
    }


    /** При обхождане на списък записите и правото за преглед са заредени веднъж за всички сесии. */
    private static function checkCeoSessionOwners($session, $userId, $sessions, $dialogs, $reviewCeoChats)
    {
        $first = is_object($session) ? $session : ($sessions !== null ? ($sessions[(int) $session] ?? null) : ai_DialogEngine::getOwnership($session));
        $rootId = (int) ($first->rootSessionId ?? 0);
        if (!$reviewCeoChats) {
            // Собственикът може да отвори сесиите на задача и за управляващите я.
            $root = $rootId ? ($sessions !== null ? ($sessions[$rootId] ?? null) : ai_DialogEngine::getOwnership($rootId)) : $first;
            if (!empty($root->scheduledTaskId) && ai_DialogExtras::taskSessionsOpenTo($root->scheduledTaskId, $userId)) return true;
        }
        $pending = $first ? array($first) : array();
        $seen = array();
        $restricted = $hasCeoChat = false;
        while ($pending) {
            $rec = array_pop($pending);
            $rec = is_object($rec) ? $rec : ($sessions !== null ? ($sessions[(int) $rec] ?? null) : ai_DialogEngine::getOwnership($rec));
            if (!$rec || isset($seen[$rec->id ?? 0])) continue;
            $seen[$rec->id ?? 0] = true;
            // Служебният преглед обхваща и изпълненията по разписание и техните подагенти.
            if ($reviewCeoChats && !empty($rec->scheduledTaskId)) return true;
            $dialog = $dialogs !== null ? ($dialogs[(int) ($rec->id ?? 0)] ?? null)
                : self::fetch(array('#sessionId = [#1#]', (int) ($rec->id ?? 0)), '*', false);
            $sharedDialog = $dialog;
            if ($reviewCeoChats && !$hasCeoChat && self::isCeoChat($dialog)) $hasCeoChat = true;
            if (!$sharedDialog && !empty($rec->rootSessionId)) {
                $sharedDialog = $dialogs !== null ? ($dialogs[(int) $rec->rootSessionId] ?? null)
                    : self::fetch(array('#sessionId = [#1#]', (int) $rec->rootSessionId), '*', false);
            }
            $owners = array((int) ($rec->executionUserId ?? 0), (int) ($rec->createdBy ?? 0));
            if ($dialog) $owners[] = (int) ($dialog->createdBy ?? 0);
            foreach (array_unique($owners) as $owner) {
                if ($owner > 0 && core_Users::haveRole('ceo', $owner) && $owner !== $userId) {
                    if (!$sharedDialog || (int) ($sharedDialog->createdBy ?? 0) !== $owner
                        || !self::isSharedWith($sharedDialog, $userId) || !core_Users::haveRole('aiMaster', $userId)) {
                        if (!$reviewCeoChats) return false;
                        $restricted = true;
                    }
                }
            }
            foreach (array('rootSessionId', 'parentSessionId') as $field) {
                if (!empty($rec->{$field})) $pending[] = (int) $rec->{$field};
            }
        }

        if (!$restricted) return true;
        if ($hasCeoChat) return true;

        // Темата се генерира в отделна коренова сесия, преди да е създадена сесията на чата.
        return empty($first->parentSessionId) && (!$rootId || $rootId === (int) $first->id)
            && !$dialog && ai_DialogEngine::isSubjectAgent($first->agentId ?? null);
    }


    /** За технически преглед на чат се изискват и обичайните роли на Сесии. */
    protected static function canReviewCeoSessions($userId = null)
    {
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();

        return $userId > 0 && core_Users::haveRole('aiMaster,admin', $userId) && self::canReviewCeoChats($userId);
    }


    /**
     * Стеснява заявка към диалозите до видимите за потребителя (виж getVisibilityCondition()).
     * Прилага се към списъка и търсенето независимо от филтъра - скриването на бутон или
     * колона само по себе си не е защита.
     *
     * @param core_Query $query
     * @param int|null   $userId
     * @param array      $fields
     *
     * @return core_Query
     */
    public static function restrictToVisible($query, $userId = null, $fields = array())
    {
        $query->where(self::getVisibilityCondition($userId, $fields));

        return $query;
    }


    /**
     * Разговорът, чиято главна LLM сесия е $sessionId (за подагентска сесия се подава
     * главната ѝ - rootSessionId); null, ако сесията не е на разговор с Аида
     *
     * @param int|null $sessionId
     *
     * @return stdClass|null
     */
    public static function fetchBySession($sessionId)
    {
        $sessionId = (int) $sessionId;
        if ($sessionId <= 0) {

            return null;
        }

        return self::fetch(array("#kind = 'chat' AND #sessionId = [#1#]", $sessionId), '*', false) ?: null;
    }


    /**
     * Разговорът, на който принадлежи LLM сесията - пряко или като подагентска сесия
     *
     * @param stdClass|int $session  Запис на llm_Sessions или id
     *
     * @return stdClass|null
     */
    public static function getDialogOfSession($session)
    {
        if (!is_object($session)) {
            $session = ai_DialogEngine::getOwnership($session);
        }
        if (!$session) {

            return null;
        }

        return self::fetchBySession(!empty($session->rootSessionId) ? $session->rootSessionId : ($session->id ?? null));
    }


    /** Keep the list time current for activity in the root session or any child session. */
    public static function touchSessionActivity($sessionId, $activityOn = null)
    {
        $dialog = self::getDialogOfSession((int) $sessionId);
        if (!$dialog) {

            return;
        }

        $activityOn = $activityOn ?: dt::now();
        if (!empty($dialog->lastActivityOn) && $dialog->lastActivityOn >= $activityOn) {

            return;
        }

        $dialog->lastActivityOn = $activityOn;
        self::save($dialog, 'lastActivityOn');
    }


    /**
     * Може ли потребителят да работи с LLM сесия от гледна точка на разговорите с Аида:
     * сесиите на разговор следват правата на разговора (single - четене, ask - спиране),
     * останалите сесии не се ограничават оттук. Това правило не отменя отделния
     * технически достъп за четене на llm_Sessions от aiMaster/admin.
     *
     * @param stdClass|int $session
     * @param string       $action  single|ask
     * @param int|null     $userId
     *
     * @return bool  true и когато сесията не е на разговор
     */
    public static function canAccessSession($session, $action = 'single', $userId = null)
    {
        $dialog = self::getDialogOfSession($session);
        if (!$dialog) {

            return true;
        }

        return self::haveRightFor($action, $dialog, $userId);
    }


    /**
     * Ид-та на LLM сесиите на чуждите разговори - главните и подагентските им - за скриване
     * в техническите списъци. Кешира се в рамките на заявката.
     *
     * @param int|null $userId
     * @param bool     $reviewCeoChats Проверява допълнителното право само за техническите екрани на разговора.
     *
     * @return array
     */
    public static function getHiddenSessionIds($userId = null, $reviewCeoChats = false)
    {
        static $cache = array();

        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();
        $reviewCeoChats = $reviewCeoChats && self::canReviewCeoSessions($userId);
        $cacheKey = $userId . '|' . (int) $reviewCeoChats;
        if (isset($cache[$cacheKey])) {

            return $cache[$cacheKey];
        }

        $ids = array();
        $sessions = ai_DialogEngine::getAllOwnership();
        $dialogs = array();
        $dialogQuery = self::getQuery();
        $dialogQuery->where('#sessionId IS NOT NULL');
        $dialogQuery->show('sessionId,kind,createdBy,sharedUsers');
        while ($dialog = $dialogQuery->fetch()) $dialogs[(int) $dialog->sessionId] = $dialog;
        foreach ($sessions as $session) {
            if (!self::checkCeoSessionOwners($session, $userId, $sessions, $dialogs, $reviewCeoChats)) $ids[(int) $session->id] = (int) $session->id;
        }
        $query = self::getQuery();
        $query->where("#kind = 'chat' AND #sessionId IS NOT NULL");
        $query->where('NOT (' . self::getVisibilityCondition($userId, array(), $reviewCeoChats) . ')');
        $query->show('sessionId');
        while ($rec = $query->fetch()) {
            $ids[(int) $rec->sessionId] = (int) $rec->sessionId;
        }

        // Извън служебния преглед важат ограниченията по собственик на задачата.
        if (!$reviewCeoChats) $ids += ai_DialogExtras::getHiddenTaskSessionIds($userId);
        if ($ids) {
            $ids += ai_DialogEngine::getDescendantSessionIds($ids);
        }

        return $cache[$cacheKey] = array_values($ids);
    }


    /**
     * SQL условие, което изключва редовете със сесия от $hiddenIds (ред без сесия остава)
     *
     * @param array  $hiddenIds
     * @param string $field  Полето със сесията в заявката
     *
     * @return string|null  null, ако няма какво да се скрива
     */
    public static function getSessionsCondition($hiddenIds, $field = 'sessionId')
    {
        $ids = array();
        foreach ((array) $hiddenIds as $id) {
            if ((int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        if (!$ids) {

            return null;
        }

        return "(#{$field} IS NULL OR #{$field} NOT IN (" . implode(',', $ids) . '))';
    }


    /**
     * Скрива в заявка редовете, принадлежащи на сесии на чужди разговори
     * (виж getHiddenSessionIds())
     *
     * @param core_Query $query
     * @param string     $field   Полето със сесията в заявката
     * @param int|null   $userId
     * @param bool       $reviewCeoChats Дали екранът поддържа допълнителното служебно четене.
     *
     * @return core_Query
     */
    public static function restrictSessions($query, $field = 'sessionId', $userId = null, $reviewCeoChats = false)
    {
        $cond = self::getSessionsCondition(self::getHiddenSessionIds($userId, $reviewCeoChats), $field);
        if ($cond !== null) {
            $query->where($cond);
        }

        return $query;
    }


    /**
     * Описание на разговора като източник на статус на документ (виж
     * docstatus_Notes): „Аида · тема“ - Аида с връзка към профила си, темата с връзка към
     * разговора, ако потребителят го вижда
     *
     * @param int           $id
     * @param stdClass|null $statusRec
     *
     * @return string
     */
    public static function getDocStatusSource($id, $statusRec = null)
    {
        $dialog = self::fetch((int) $id, '*', false);
        if (!$dialog || !self::haveRightFor('single', $dialog)) {

            return ai_DialogExtras::getAidaLink();
        }
        $subject = trim((string) ($dialog->subject ?? '')) !== '' ? $dialog->subject : tr('Разговор');

        return ai_DialogExtras::getAidaLink() . ' · ' . ht::createLink(type_Varchar::escape($subject), array('ai_Dialogs', 'single', $dialog->id));
    }


    /**
     * Темата, споделянето и активността на разговора се показват над свързаните с него
     * документи (виж ai_plg_DocStatusRows) - кешът им се инвалидира при промяна
     */
    public static function on_AfterSave($mvc, &$id, $rec, $saveFields = null)
    {
        if (empty($id)) {

            return;
        }
        $kind = $rec->kind ?? self::fetchField($id, 'kind');
        if ($kind === 'chat') {
            try {
                ai_DialogReferences::invalidateDialogDocuments($id);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
            }
        }
    }


    /**
     * Чете авторът, споделеният потребител и aiMaster; оттегля авторът или aiMaster.
     * Participants may comment and invite others. Only the owner controls the conversation with Aida.
     * Работещ или чакащ ход блокира оттеглянето. Старите документни диалози пазят правата си.
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action === 'startdebug') {
            if (!ai_DialogEngine::isDebugOnDemand() || !$mvc->haveRightFor('ask', null, $userId)) {
                $requiredRoles = 'no_one';
            }

            return;
        }
        if (is_object($rec) && !ai_DialogAccess::allows($rec->id ?? null, $action, $userId)) {
            $requiredRoles = 'no_one';

            return;
        }
        if (!is_object($rec) || ($rec->kind ?? null) !== 'chat') {
            if (is_object($rec) && $action === 'single') {
                // Документните диалози запазват досегашните права за четене.
                $requiredRoles = $mvc->getRequiredRoles('read', $rec, $userId);
            }

            return;
        }

        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();
        $isOwner = $userId > 0 && (int) ($rec->createdBy ?? 0) === $userId;
        $isMaster = $userId > 0 && core_Users::haveRole('aiMaster', $userId);

        // Всичко за разговорите е зад ролята ai, докато чатът се изпробва от избрани потребители
        $isRejected = ($rec->state ?? null) === 'rejected';

        if (in_array($action, array('single', 'read'), true)) {
            $canRead = $isOwner || $isMaster || self::isSharedWith($rec, $userId)
                || (self::isCeoChat($rec) && self::canReviewCeoChats($userId));
            $requiredRoles = $canRead ? 'ai' : 'no_one';
        } elseif (in_array($action, array('ask', 'rename', 'share'), true)) {
            $requiredRoles = ($isOwner && !$isRejected) ? 'ai' : 'no_one';
        } elseif ($action === 'comment') {
            $requiredRoles = !$isRejected && ($isOwner || self::isSharedWith($rec, $userId)) ? 'ai' : 'no_one';
        } elseif ($action == 'reject') {
            $canReject = ($isOwner || $isMaster) && !$isRejected;
            $hasOpenTurn = $canReject
                && (ai_DialogTurns::getActiveTurn($rec->id) || ai_DialogTurns::getWaitingTurn($rec->id));
            $requiredRoles = ($canReject && !$hasOpenTurn) ? 'ai' : 'no_one';
        } elseif ($action == 'restore') {
            $requiredRoles = ($isOwner && $isRejected) ? 'ai' : 'no_one';
        } elseif ($action == 'changestate') {
            $requiredRoles = 'no_one';
        } elseif ($action == 'edit') {
            $requiredRoles = 'no_one';
        }
    }


    /**
     * Разговорите имат свой шаблон и показват ходовете си (ai_DialogTurns) като чат; старите
     * записи от документните форми нямат ходове и сингълът им остава непроменен.
     */
    public static function on_BeforePrepareSingle($mvc, &$res, $data)
    {
        if (($data->rec->kind ?? null) === 'chat') {
            // core_Master вече провери правото за този запис. Валидираме преди
            // подготовката на детайла, richtext, формата и обвивката на страницата.
            $data->panelTag = self::getPanelTag($data->rec);
            if ($data->panelTag && self::matchesPanelTag($data->panelTag, $_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) {
                header('Cache-Control: private, no-cache, must-revalidate');
                header('ETag: ' . $data->panelTag);
                http_response_code(304);
                exit;
            }
            // Увиснал ход се приключва още тук, без да се чака кронът
            if (self::canAccessCeoDialog($data->rec)) ai_DialogTurns::maintainDialog($data->rec->id);
            $data->details = array('ai_DialogTurns' => 'ai_DialogTurns');
            $mvc->singleLayoutFile = 'ai/tpl/SingleLayoutChat.shtml';
        } else {
            $mvc->singleLayoutFile = 'ai/tpl/SingleLayoutDialog.shtml';
        }
    }


    /** Отпечатъкът е за конкретната сесия и изглед. Подновяваме и външните за чата данни поне веднъж в минута. */
    private static function getPanelTag($rec)
    {
        if (($rec->state ?? null) !== 'closed' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
            || ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') !== 'iframe' || Request::get('aidaPanel') !== '1'
            || strtolower((string) Request::get('Ctr')) !== 'ai_dialogs' || strtolower((string) Request::get('Act')) !== 'single'
            || (int) Request::get('id', 'int') !== (int) $rec->id || Request::get('ajax_mode')
            || Mode::isReadOnly() || !self::canAccessCeoDialog($rec)) {
            return null;
        }
        $signature = ai_DialogTurns::getSignature($rec->id, true);
        if (!$signature) return null;

        $version = array($signature, $rec, core_Users::getCurrent(), core_Users::getCurrent('roles'),
            Mode::getPermanentKey(), Mode::get('screenMode'), core_Lg::getCurrent(), haveRole('debug'),
            ai_DialogContext::getSessionOwnCompanyId(), ai_DialogContext::getSessionDomainId(),
            self::haveRightFor('ask', $rec), self::getQuestionBlock(), intdiv(time(), 60));

        return 'W/"' . hash('sha256', serialize($version)) . '"';
    }


    /** Както при proofview_Viewer, Apache може да добави суфикс при компресиране. */
    private static function matchesPanelTag($etag, $header)
    {
        foreach (explode(',', $header) as $tag) {
            if (preg_replace('/-(?:gzip|br)(?="$)/', '', trim($tag)) === $etag) return true;
        }

        return false;
    }


    /** Началната папка/нишка под заглавието, само при текущ достъп до нея. */
    public static function on_AfterPrepareSingle($mvc, &$res, $data)
    {
        if (($data->rec->kind ?? null) === 'chat') {
            $links = ai_DialogContext::getOriginLinks(array($data->rec->id), core_Users::getCurrent());
            $data->row->chatContext = $links[$data->rec->id] ?? '';
        }
    }


    /**
     * Стилът на чата и обновяването без презареждане, докато има изпълняван ход
     * (виж act_AjaxRefresh()) - само за разговорите
     */
    public static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        if (($data->rec->kind ?? null) !== 'chat') {

            return;
        }
        Mode::set('faviconDotColor', '#267D83');
        $tpl->push('ai/css/chat.css', 'CSS');
        $tpl->push('ai/js/chat.js', 'JS');
        if (!self::canAccessCeoDialog($data->rec)) {
            // Служебният преглед не изпълнява ходове и не активира гласовите услуги.
            if (!Request::get('ajax_mode') && ($data->rec->state ?? null) === 'active') {
                $url = array($mvc, 'ajaxRefresh', $data->rec->id, 'forecastOnly' => 1, 'forecastSig' => md5($data->row->chatForecast ?? ''));
                core_Ajax::subscribe($tpl, $url, 'aiDialogRefresh' . $data->rec->id, 6000);
            }
            jquery_Jquery::run($tpl, 'aiChatInitMessages(); aiChatScrollToLatestOnEntry();', true);
            return;
        }
        ai_DialogExtras::attachVoice($tpl, $data->rec ?? null);
        jquery_Jquery::run($tpl, 'aiChatInitMessages(); aiChatInitLive();', true);

        if (!Request::get('ajax_mode')) {
            jquery_Jquery::run($tpl, 'aiChatScrollToLatestOnEntry();', true);
            // Полето за нов въпрос под разговора; известията за разговора са прочетени
            $tpl->replace(self::renderAskForm($mvc, $data->rec), 'askForm');
            self::markWatching($data->rec->id);
            ai_DialogVisits::markOpened($data->rec->id, core_Users::getCurrent());
            if (class_exists('bgerp_Notifications')) {
                bgerp_Notifications::clear(array($mvc, 'single', $data->rec->id));
                ai_DialogExtras::clearReport(array($mvc, 'single', $data->rec->id ?? null));
            }
        }
        // Докато Аида работи или чака отговор със срок, след който продължава сама
        if (!Request::get('ajax_mode') && ($polling = ai_DialogTurns::getPollingTurn($data->rec->id ?? null))) {
            $url = array($mvc, 'ajaxRefresh', $data->rec->id ?? null, 'sig' => ai_DialogTurns::getSignature($data->rec->id ?? null),
                'forecastSig' => md5($data->row->chatForecast ?? ''),
                'waitingId' => ($polling->state ?? null) === 'waiting' ? (int) ($polling->id ?? 0) : 0,
                'statusSig' => md5(ai_DialogTurns::getWorkingStatus($data->rec, $polling)));
            // На 6 секунди - колкото и известията на bgERP
            core_Ajax::subscribe($tpl, $url, 'aiDialogRefresh' . $data->rec->id, 6000);
            // efae разрежда запитванията с всяка секунда без мишка и клавиатура (до 15 минути); докато
            // потребителят чака пред екрана, чатът държи интервала на 5-6 секунди (виж ai/js/chat.js)
            jquery_Jquery::run($tpl, 'aiChatKeepPolling(' . (self::WATCHING_IDLE_SECS + 1) . ');', true);
        } elseif (!empty($data->panelTag)) {
            $tpl->push('Cache-Control: private, no-cache, must-revalidate', 'HTTP_HEADER');
            $tpl->push('ETag: ' . $data->panelTag, 'HTTP_HEADER');
        }
    }


    /**
     * Причина временно да не се изпраща въпрос. Повторението има собствена
     * оценка. Кешът е само за текущото изрисуване, записът проверява отново.
     */
    public static function getQuestionBlock($repeatTurn = null, $fresh = false, &$retryHint = null)
    {
        static $notices = array();
        $userId = (int) core_Users::getCurrent();
        $key = $userId . ':' . (int) ($repeatTurn->id ?? 0);
        if ($fresh || !array_key_exists($key, $notices)) {
            $message = $hint = null;
            cls::get(__CLASS__)->invoke('GetQuestionBlock', array(&$message, $userId, $repeatTurn, &$hint));
            $notices[$key] = array($message, $hint);
        }
        list($message, $retryHint) = $notices[$key];

        return $message;
    }


    /** Отказът стои вместо формата и не засяга прочитането на разговора. */
    public static function renderQuestionBlock($message)
    {
        return new ET("<div class='formNotice' role='status'>" . type_Varchar::escape(tr($message)) . '</div>');
    }


    /**
     * Рамката на полето под разговора, обща с портала за партньори (виж ai_PartnerDialogs): етикетът е над полето
     * (layout - рамката, fieldsLayout - полетата по име)
     */
    public static function setFollowUpLayout($form, $label)
    {
        $form->layout = new ET("<form <!--ET_BEGIN CLASS-->class='[#CLASS#]'<!--ET_END CLASS--> [#FORM_ATTR#] <!--ET_BEGIN ON_SUBMIT-->onSubmit=\"[#ON_SUBMIT#]\"<!--ET_END ON_SUBMIT-->>"
            . "<div class='aiChat-ask'>[#FORM_INFO#]<!--ET_BEGIN FORM_ERROR-->[#FORM_ERROR#]<!--ET_END FORM_ERROR-->[#FORM_HIDDEN#]"
            . "<div class='aiChat-composer'><div class='aiChat-askFields'>[#FORM_FIELDS#]</div>"
            . "<!--ET_BEGIN FORM_TOOLBAR--><div class='aiChat-askToolbar'>[#RUN_SETTINGS#][#FORM_TOOLBAR#]</div><!--ET_END FORM_TOOLBAR--></div></div></form>");
        $form->fieldsLayout = new ET("<label class='aiChat-askLabel'>" . tr($label) . '</label>[#question#]');
    }


    /** Рамката на формата за нов разговор, обща с портала за партньори */
    public static function setStartLayout($form)
    {
        $form->layout = new ET("<form class='{$form->class}' [#FORM_ATTR#] <!--ET_BEGIN ON_SUBMIT-->onSubmit=\"[#ON_SUBMIT#]\"<!--ET_END ON_SUBMIT-->>"
            . "<div class='aiChat-start'><div class='aiChat-startCaption'>[#FORM_TITLE#]</div>[#FORM_INFO#]"
            . "<!--ET_BEGIN FORM_ERROR-->[#FORM_ERROR#]<!--ET_END FORM_ERROR-->[#FORM_HIDDEN#]"
            . "<div class='aiChat-composer'>[#FORM_FIELDS#]<div class='aiChat-askToolbar'>[#RUN_SETTINGS#][#FORM_TOOLBAR#]</div></div></div></form>");
        $form->fieldsLayout = new ET("<div class='aiChat-askFields'><label class='aiChat-askLabel'>"
            . tr('Въпрос') . '</label>[#question#]</div>');
    }


    /**
     * Приветствието над формата за нов разговор, обща с портала за партньори
     *
     * @param string $title    Готов HTML
     * @param string $subtitle Готов HTML
     */
    public static function renderWelcomeHeader($title, $subtitle)
    {
        return "<div class='aiChat-welcomeHeader'>" . self::renderAidaAvatar() . "<div><div class='aiChat-welcomeTitle'>{$title}</div>"
            . "<div class='aiChat-welcomeSubtitle'>{$subtitle}</div></div></div>";
    }


    /** Картинката от профила на Аида; без нея - първата буква */
    public static function renderAidaAvatar($size = 56)
    {
        $aidaId = ai_DialogExtras::getAidaId();
        $aidaUser = $aidaId > 0 ? core_Users::fetch($aidaId) : null;
        $avatar = !empty($aidaUser->avatar) ? (string) avatar_Plugin::getImg($aidaId, null, $size, $size) : 'А';

        return "<span class='aiChat-welcomeAvatar' aria-hidden='true'>{$avatar}</span>";
    }


    /**
     * Полето за нов въпрос под разговора - като в чат; изпраща към act_Ask. Липсва, докато
     * Аида работи (лентата има „Спри“), и за потребители без право да питат
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return core_ET|string
     */
    public static function renderAskForm($mvc, $rec)
    {
        if (!$mvc->haveRightFor('ask', $rec) || ai_DialogTurns::getActiveTurn($rec->id)) {

            return '';
        }
        if ($message = self::getQuestionBlock()) return self::renderQuestionBlock($message);
        // Отворен въпрос на Аида: нов въпрос не може да се задава; полето е поле за отговор и се
        // показва само когато се очаква свободен текст (без опции или с разрешен свободен отговор)
        $waiting = ai_DialogTurns::getWaitingTurn($rec->id);
        if ($waiting) {
            $ask = (array) ($waiting->ask ?? array());
            if (!empty($ask['options']) && empty($ask['allowFreeText'])) {

                return '';
            }
        }
        $label = $waiting ? 'Отговор' : 'Въпрос';
        $form = cls::get('core_Form');
        $form->mvc = $mvc;
        $form->action = toUrl(array($mvc, 'ask', $rec->id));
        $form->FLD('question', 'richtext(rows=4, bucket=aiDialogs, passage)', "caption={$label},mandatory");
        // Повторно изпращане на същата форма не създава втори ход
        $form->FLD('inputMode', 'enum(text=Текст,voice=Глас)', 'input=hidden');
        $form->setDefault('inputMode', 'text');
        $form->FLD('speechReply', 'enum(no=Не,yes=Да)', 'input=hidden');
        $form->setDefault('speechReply', 'no');
        $form->FLD('voiceSessionIds', 'varchar(1024)', 'input=hidden');
        $form->FLD('clientKey', 'varchar(64)', 'input=hidden');
        $form->setDefault('clientKey', md5(uniqid('', true)));
        // Отговорът принадлежи на показания въпрос, дори разговорът да напредне в друг таб.
        $form->FLD('answerTo', 'int', 'input=hidden');
        $form->setDefault('answerTo', (int) ($waiting->id ?? 0));
        self::addQuestionSubmit($form, $waiting);

        self::setFollowUpLayout($form, $label);
        self::prepareRunSettings($form, $rec->id ?? null);
        $form->layout->replace(self::renderRunSettings($form), 'RUN_SETTINGS');
        if (!$waiting) $mvc->invoke('PrepareFollowUpForm', array($form, $rec));

        return $form->renderHtml();
    }


    /** По-старите инсталации нямат избор на вътрешна тема. */
    public static function usesV2Theme()
    {
        return method_exists('core_page_Wrapper', 'getInternalTheme') && core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2';
    }


    /** Началното състояние отчита и предварително попълнен въпрос. */
    private static function addQuestionSubmit($form, $waiting = null, $debug = false)
    {
        $attr = array();
        if (!$waiting && self::usesV2Theme()) {
            $attr['data-require-question'] = '1';
            if (trim((string) ($form->rec->question ?? '')) === '') $attr['disabled'] = 'disabled';
        }
        $form->toolbar->addSbBtn($waiting ? 'Отговори' : 'Изпращане', 'save', $attr + array('ef_icon' => 'img/16/chat.png',
            'title' => $waiting ? 'Отговор на въпроса на Аида' : 'Изпращане на въпроса към Аида'));
        if ($debug) {
            $form->toolbar->addSbBtn('Дебъг', 'debug', $attr + array('ef_icon' => 'img/16/bug.png', 'title' => 'Изпращане с дебъг лог в сесията на разговора'));
        }
    }


    /** Запазеният избор е за разговора; началното време следва настройките на чата и агента. */
    protected static function prepareRunSettings($form, $dialogId = null)
    {
        if (!core_Users::haveRole('ai')) return;
        $last = $dialogId ? ai_DialogTurns::getLastTurn($dialogId) : null;
        foreach (array('time' => ai_DialogTurns::getDefaultTimeStep(), 'effort' => 2) as $key => $default) {
            $max = $key === 'time' ? count(ai_DialogTurns::RUN_MINUTES) - 1 : 4;
            $form->FLD($key . 'Step', "int(min=0,max={$max})", 'input=hidden,runDefaultStep=' . $default);
            $form->setDefault($key . 'Step', $last->runSettings[$key] ?? $default);
        }
    }


    /** Compact drop-up, shared by the initial and follow-up composers. */
    protected static function renderRunSettings($form)
    {
        if (!core_Users::haveRole('ai')) return '';
        $defaultTime = (int) ($form->fields['timeStep']->runDefaultStep ?? 3);
        $timeOptions = ai_DialogTurns::getTimeOptions($defaultTime, (int) ($form->rec->timeStep ?? $defaultTime));
        $title = type_Varchar::escape(tr('Настройки на отговора'));
        $html = "<div class='aiChat-settings'><button type='button' class='button aiChat-settingsButton' title='{$title}' aria-label='{$title}' aria-expanded='false' aria-controls='aiChat-settingsPanel'>"
            . "<svg width='18' height='18' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' aria-hidden='true'><path d='M4 7h7m4 0h5M4 17h3m4 0h9'/><circle cx='13' cy='7' r='2'/><circle cx='9' cy='17' r='2'/></svg></button>"
            . "<div class='aiChat-settingsPanel' id='aiChat-settingsPanel' role='group' aria-label='{$title}' hidden>";
        $controls = array(
            'effort' => array('Усилие', array('Минимално', 'Намалено', 'Средно', 'Увеличено', 'Максимално')),
            'time' => array('Време', array_map(function ($minutes) {
                return $minutes < 1 ? (int) ($minutes * 60) . ' ' . tr('сек.') : $minutes . ' ' . tr('мин.');
            }, $timeOptions)),
        );
        foreach ($controls as $key => $control) {
            $labels = array_values(array_map('tr', $control[1]));
            $values = array_keys($control[1]);
            $default = (int) ($form->fields[$key . 'Step']->runDefaultStep ?? ($key === 'time' ? $defaultTime : 2));
            $value = array_search((int) ($form->rec->{$key . 'Step'} ?? $default), $values, true);
            if ($value === false) $value = array_search($default, $values, true);
            $max = count($values) - 1;
            $encodedValues = type_Varchar::escape(json_encode($values));
            $encoded = type_Varchar::escape(json_encode($labels, JSON_UNESCAPED_UNICODE));
            $caption = tr($control[0]);
            $selected = type_Varchar::escape($labels[$value]);
            $html .= "<div class='aiChat-setting'><div class='aiChat-settingHeading'><label for='aiChat-{$key}'>{$caption}</label>"
                . "<output for='aiChat-{$key}'>{$selected}</output></div>"
                . "<input id='aiChat-{$key}' type='range' min='0' max='{$max}' step='1' value='{$value}' data-default='{$default}' data-values='{$encodedValues}' data-field='{$key}Step' data-labels='{$encoded}' aria-valuetext='{$selected}'>"
                . "<div class='aiChat-settingScale' aria-hidden='true'>";
            foreach ($key === 'time' ? $timeOptions : array('−', '', '', '', '+') as $tick) {
                $html .= "<span>{$tick}</span>";
            }
            $html .= '</div></div>';
        }
        $tpl = new ET($html . '</div></div>');
        $tpl->push('ai/js/chat.js', 'JS');
        jquery_Jquery::run($tpl, 'aiChatInitSettings();', true);

        return $tpl;
    }


    /** Гласовият транспорт използва правата и формата на същия разговор. */
    public function act_Voice()
    {
        $id = Request::get('id', 'int');
        if ($id && !self::canAccessCeoDialog($this->fetch($id))) error('403 Недостъпен ресурс');
        ai_DialogExtras::respondVoice($this);
    }


    /**
     * Обновяване на разговора без презареждане, докато Аида работи: връща ходовете при
     * промяна на състоянието им, а при приключване презарежда страницата - така бутоните се
     * сменят и абонаментът отпада. Отпечатъкът на последно изпратеното състояние се пази за
     * конкретния хит, за да не се праща едно и също съдържание при всяко запитване.
     */
    public function act_AjaxRefresh()
    {
        expect(Request::get('ajax_mode'));
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('single', $rec);
        $cacheKey = "refresh_{$id}_" . Request::get('hitId') . '_' . core_Users::getCurrent();
        if (Request::get('forecastOnly')) {
            // Служебният преглед само обновява подсказката, без да стартира ходове или известия.
            if (($rec->state ?? null) !== 'active') return array((object) array('func' => 'reload'));
            return $this->refreshCostForecast($rec, $cacheKey);
        }
        if (!self::canAccessCeoDialog($rec)) error('403 Недостъпен ресурс');
        $idle = (int) Request::get('idleTime', 'int');
        if ($idle <= self::WATCHING_IDLE_SECS) {
            self::markWatching($id);
        } else {
            // Скрит таб или бездействие - въпросът на Аида да се известява веднага
            self::unmarkWatching($id);
        }
        ai_DialogTurns::maintainDialog($id);

        $signature = ai_DialogTurns::getSignature($id);
        $known = core_Cache::get('ai_Dialogs', $cacheKey) ?: Request::get('sig');
        $status = ai_DialogTurns::getWorkingStatus($rec);
        $statusSig = md5($status);
        $statusKey = $cacheKey . '_status';
        $knownStatus = core_Cache::get('ai_Dialogs', $statusKey) ?: (Request::get('statusSig') ?: $statusSig);
        $polling = ai_DialogTurns::getPollingTurn($id);
        $finished = !$polling;
        // Нов въпрос със срок също изисква заглавието и формата; вече показаният не презарежда въведения отговор.
        $newQuestion = $polling && ($polling->state ?? null) === 'waiting'
            && (int) ($polling->id ?? 0) !== (int) Request::get('waitingId', 'int');

        // Потребителят не е пред екрана (без мишка и клавиатура от IDLE_RELOAD_SECS секунди - скрит
        // таб или отишъл си): отговорът се показва без презареждане, за да остане известието
        // „Аида ви отговори“, докато се върне; при първата му активност страницата се презарежда
        $away = $idle > self::IDLE_RELOAD_SECS;
        if (($finished || $newQuestion) && !$away) {
            // Разговорът е продължен в нов - потребителят отива там
            $last = ai_DialogTurns::getLastTurn($id);
            $forkedId = $last ? ai_DialogTurns::getForkedDialogId($last->id) : null;
            if ($forkedId && $this->haveRightFor('single', $forkedId)) {

                return array((object) array('func' => 'redirect', 'arg' => array('url' => toUrl(array($this, 'single', $forkedId, '#' => 'aiChatEnd')))));
            }

            // Презареждане, не пренасочване: адресът на страницата е същият (само с котва) и
            // document.location = url не презарежда при разлика само в котвата
            return array((object) array('func' => 'js', 'arg' => array('js' => 'if (window.aiVoiceCanRefresh ? window.aiVoiceCanRefresh('
                . json_encode($signature) . ') : !window.aiVoiceInlineActive) document.location.reload();')));
        }
        $updates = $this->refreshCostForecast($rec, $cacheKey);
        if ($signature === $known) {
            if ($statusSig === $knownStatus) {
                return $updates;
            }
            core_Cache::set('ai_Dialogs', $statusKey, $statusSig, 60);

            $updates[] = (object) array('func' => 'js', 'arg' => array('js' => 'aiChatSetWorkingStatus(' . json_encode(tr($status), JSON_UNESCAPED_UNICODE) . ');'));

            return $updates;
        }
        core_Cache::set('ai_Dialogs', $cacheKey, $signature, 60);
        core_Cache::set('ai_Dialogs', $statusKey, $statusSig, 60);
        $stateClass = json_encode('aiChat-meta state-' . self::fetchField($id, 'state', false));

        return array_merge(array(
            (object) array('func' => 'html', 'arg' => array('id' => 'aiChatTurns', 'html' => $this->renderTurns($rec)->getContent(), 'replace' => true)),
            (object) array('func' => 'js', 'arg' => array('js' => "$('.aiChat-meta').attr('class', {$stateClass}); aiChatInitMessages(); aiChatInitLive();")),
        ), $updates);
    }


    /**
     * Текущият потребител е пред разговора (виж WATCHING_SECS). В базата, за да го вижда и CLI
     * работникът; записва се най-много на 10 секунди - обновяването върви на 6
     *
     * @param int $dialogId
     */
    public static function markWatching($dialogId)
    {
        $userId = (int) core_Users::getCurrent();
        if ($userId <= 0 || !class_exists('core_Permanent')) {

            return;
        }
        $key = 'ai_Dialogs_watching_' . (int) $dialogId . '_' . $userId;
        $last = (int) core_Permanent::get($key);
        if (time() - $last >= 10) {
            core_Permanent::set($key, time(), 1);
        }
    }


    /**
     * Текущият потребител вече не е пред разговора (скрит таб или бездействие)
     *
     * @param int $dialogId
     */
    public static function unmarkWatching($dialogId)
    {
        $userId = (int) core_Users::getCurrent();
        if ($userId <= 0 || !class_exists('core_Permanent')) {

            return;
        }
        $key = 'ai_Dialogs_watching_' . (int) $dialogId . '_' . $userId;
        if (core_Permanent::get($key)) {
            core_Permanent::remove($key);
        }
    }


    /**
     * Пред разговора ли е потребителят - обновявал го е скоро, без да е бездействал (виж markWatching())
     *
     * @param int $dialogId
     * @param int $userId
     *
     * @return bool
     */
    public static function isWatching($dialogId, $userId)
    {
        if (!class_exists('core_Permanent')) {

            return false;
        }
        $last = (int) core_Permanent::get('ai_Dialogs_watching_' . (int) $dialogId . '_' . (int) $userId);

        return $last > 0 && time() - $last <= self::WATCHING_SECS;
    }


    /**
     * Ходовете на разговора като чат - както в сингъла (виж ai_DialogTurns::renderDetail_())
     *
     * @param stdClass $rec
     *
     * @return core_ET
     */
    public function renderTurns($rec)
    {
        $Turns = cls::get('ai_DialogTurns');
        $data = new stdClass();
        $data->masterMvc = $this;
        $data->masterId = $rec->id;
        $data->masterData = (object) array('rec' => $rec);
        $Turns->prepareDetail($data);

        return $Turns->renderDetail($data);
    }


    /**
     * Спиране на текущия въпрос: чакащият се отказва направо, изпълняваният - при следващата
     * безопасна стъпка на Аида (виж ai_DialogTurns::cancel()); извършеното дотук не се отменя
     */
    public function act_Stop()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('ask', $rec);

        try {
            $turnId = Request::get('turnId', 'int');
            if (!$turnId) {
                error('Липсва въпросът за спиране. Отворете разговора отново и използвайте текущия бутон "Спри"');
            }
            $turn = ai_DialogTurns::cancel($id, $turnId);
        } catch (core_exception_Expect $e) {
            reportException($e);

            return new Redirect(array($this, 'single', $id, '#' => 'aiChatEnd'), '|' . $e->getMessage(), 'error');
        }
        if (!$turn) {
            $msg = '|Няма изпълняван въпрос';
        } elseif (($turn->state ?? null) === 'cancelled') {
            $msg = '|Въпросът е спрян';
        } elseif (($turn->state ?? null) === 'completed') {
            $msg = '|Отговорът вече беше готов и е показан';
        } elseif (($turn->state ?? null) === 'failed') {
            $msg = '|Въпросът е приключен с грешка';
        } else {
            $msg = '|Поискано е спиране - Аида ще спре при следващата безопасна стъпка';
        }

        return new Redirect(array($this, 'single', $id, '#' => 'aiChatEnd'), $msg);
    }


    /**
     * Преименуване на разговора от собственика; след това агентът не сменя темата
     */
    public function act_Rename()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('rename', $rec);

        $form = cls::get('core_Form');
        $form->title = 'Преименуване на|* ' . $this->getFormTitleLink($id);
        $form->FLD('subject', 'varchar(120)', 'caption=Тема,mandatory');
        $form->setDefault('subject', $rec->subject);
        $form->input();

        if ($form->isSubmitted()) {
            $subject = self::makeSubject($form->rec->subject, 120);
            if ($subject === '') {
                $form->setError('subject', 'Липсва тема');
            } else {
                $rec->subject = $subject;
                $rec->subjectByUser = 'yes';
                $this->save($rec, 'subject,subjectByUser');

                return new Redirect(array($this, 'single', $id), '|Темата е променена');
            }
        }

        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon=img/16/disk.png,title=Запис на темата');
        $form->toolbar->addBtn('Отказ', array($this, 'single', $id), 'ef_icon=img/16/close-red.png,title=Прекратяване на действията');

        return $this->renderWrapping($form->renderHtml());
    }


    /**
     * Коментар и споделяне на разговора; всеки избран получател получава известие.
     */
    public function act_Share()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('comment', $rec);

        $form = cls::get('core_Form');
        $form->title = 'Коментар към|* ' . $this->getFormTitleLink($id);
        $form->FLD('comment', 'richtext(rows=6,bucket=aiDialogs,shareUsersRoles=ai)', 'caption=Коментар');
        $form->FLD('sharedUsers', 'userList(roles=ai, showClosedUsers=no)', 'caption=Споделено с,hint=Получатели на този запис');
        $form->info = tr('Всички участници виждат коментара. Избраните тук или споменатите с @nick потребители получават известие и достъп до целия диалог.');
        $eligibleUsers = core_Users::getUsersByRoles('ai');
        $otherParticipants = array_intersect_key(self::getParticipants($rec), $eligibleUsers);
        unset($otherParticipants[core_Users::getCurrent()]);
        $replyToUser = Request::get('replyToUser', 'int');
        if (isset($replyToUser)) {
            $otherParticipants = array_intersect_key($otherParticipants, array($replyToUser => true));
        }
        $form->setDefault('sharedUsers', keylist::fromArray($otherParticipants));
        $form->input();

        $comment = trim((string) ($form->rec->comment ?? ''));
        $recipients = keylist::toArray($form->rec->sharedUsers ?? '');
        if ($form->isSubmitted()) {
            if ($comment === '' && !$recipients) {
                $form->setError('comment,sharedUsers', 'Въведете коментар или изберете потребител за споделяне');
            } elseif (array_diff_key($recipients, $eligibleUsers)) {
                $form->setError('sharedUsers', 'Изберете активни потребители с достъп до Аида');
            }
            $idsByNick = array_change_key_case(array_flip($eligibleUsers), CASE_LOWER);
            foreach (rtac_Plugin::getNicksArr($comment) as $nick) {
                if (isset($idsByNick[$nick])) {
                    $userId = $idsByNick[$nick];
                    $recipients[$userId] = $userId;
                }
            }
        }

        $lock = self::SHARING_LOCK_PREFIX . $id;
        if ($form->isSubmitted() && !core_Locks::obtain($lock, 30, 3, 3)) {
            $form->setError('sharedUsers', 'В момента се записва друго споделяне. Опитайте отново.');
        }
        if ($form->isSubmitted()) {
            try {
                $rec = $this->fetch($id, '*', false);
                $this->requireRightFor('comment', $rec);
                $before = self::getParticipants($rec);
                $newUsers = array_diff_key($recipients, $before);
                if ($newUsers) {
                    $rec->sharedUsers = keylist::merge($rec->sharedUsers ?? '', $newUsers);
                    $this->save($rec, 'sharedUsers');
                }
                ai_DialogComments::addToDialog($id, $comment, keylist::fromArray($recipients));
            } finally {
                core_Locks::release($lock);
            }
            $this->logWrite($comment !== '' ? 'Добавяне на коментар' : 'Споделяне на диалог', $id);

            self::notifySharedUsers($rec, $before, $recipients);

            return new Redirect(array($this, 'single', $id), $comment !== '' ? '|Коментарът е записан' : '|Споделянето е записано');
        }

        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon=img/16/disk.png,title=Запис на коментара и споделянето');
        $form->toolbar->addBtn('Отказ', array($this, 'single', $id), 'ef_icon=img/16/close-red.png,title=Прекратяване на действията');

        return $this->renderWrapping($form->renderHtml());
    }


    /** Notify newly added readers from the AI tool without repeating its earlier notifications. */
    public static function notifyNewShares($rec, $before)
    {
        $newUsers = array_diff(array_map('intval', (array) keylist::toArray($rec->sharedUsers ?? '')), array_map('intval', (array) $before));
        self::notifySharedUsers($rec, $before, $newUsers);
    }


    /** Notify this entry's recipients, distinguishing first sharing from a later comment. */
    protected static function notifySharedUsers($rec, $before, $sharedUsers)
    {
        $before = array_map('intval', (array) $before);
        $subject = trim($rec->subject ?? '') !== '' ? $rec->subject : tr('Разговор');
        $author = core_Users::getNick(core_Users::getCurrent());
        foreach (array_unique(array_map('intval', (array) $sharedUsers)) as $userId) {
            if ($userId > 0 && $userId != core_Users::getCurrent() && class_exists('bgerp_Notifications')) {
                $action = in_array($userId, $before, true) ? 'коментира' : 'сподели';
                ai_DialogExtras::notify("{$author} |{$action}|* |разговор с Аида|*: „{$subject}“", array('ai_Dialogs', 'single', $rec->id ?? null), $userId);
            }
        }
    }


    /**
     * „Опитай пак“: същият въпрос като нов ход след неуспешен или спрян последен ход
     */
    public function act_Retry()
    {
        expect($turnId = Request::get('id', 'int'));
        expect($turn = ai_DialogTurns::fetch($turnId));
        expect($rec = $this->fetch($turn->dialogId));
        $this->requireRightFor('ask', $rec);

        try {
            ai_DialogTurns::retry($turnId);
        } catch (core_exception_Expect $e) {
            if (ai_DialogEngine::isRefusal($e)) {

                return new Redirect(array($this, 'single', $rec->id, '#' => 'aiChatEnd'), '|' . $e->getMessage(), 'warning');
            }
            reportException($e);

            return new Redirect(array($this, 'single', $rec->id, '#' => 'aiChatEnd'), '|' . $e->getMessage(), 'error');
        }

        return new Redirect(array($this, 'single', $rec->id, '#' => 'aiChatEnd'));
    }


    /** Данните, от които зависи празният редактор в тази сесия. */
    public static function getEmptyPanelVersion()
    {
        return hash('sha256', serialize(array(filemtime(__FILE__), Mode::getPermanentKey(), core_Users::getCurrent(),
            core_Users::getCurrent('roles'), self::haveRightFor('startdebug'), core_Lg::getCurrent(), Mode::get('screenMode'),
            Mode::get('currentPlg_holding_Companies')->id ?? null, Mode::get('currentPlg_cms_Domains')->id ?? null)));
    }


    /** Празна форма за панела. Не четем входа, командата или контекста на основната страница. */
    public function renderEmptyPanel()
    {
        $this->requireRightFor('ask');
        if ($message = self::getQuestionBlock()) return self::renderQuestionBlock($message);

        $form = $this->prepareQuestionForm();
        $form->action = toUrl(array($this, 'ask'));

        return $this->renderQuestionForm($form, true);
    }


    /** Общите полета и началните стойности за панела и самостоятелната форма. */
    private function prepareQuestionForm($context = array(), $rec = null, $waiting = null)
    {
        $id = $rec->id ?? null;
        $form = cls::get('core_Form');
        $form->class = 'aiChat-dialogForm';
        $form->title = $rec ? 'Нов въпрос към Аида в|* ' . $this->getFormTitleLink($id) : 'Нов разговор с Аида';
        if (!$rec) {
            $form->class = 'aiChat-newDialog';
            $company = class_exists('crm_Companies') ? crm_Companies::fetchOurCompany() : null;
            $companyName = trim((string) ($company->name ?? ''));
            $place = $companyName !== '' ? 'в системата на <strong>' . type_Varchar::escape($companyName) . '</strong>' : 'в системата';
            $showWelcomeDetails = self::count(array("#kind = 'chat' AND #createdBy = [#1#]", core_Users::getCurrent()), 10) < 10;
            $form->info = "<div class='aiChat-welcome'>"
                . self::renderWelcomeHeader('Здравейте, аз съм Аида.', "Вашият помощник {$place}.");
            $form->info .= ai_DialogContext::renderRecentDialogs($context);
            if ($showWelcomeDetails) {
                $form->info .= "<p class='aiChat-welcomeLead'>Попитайте ме или ми възложете задача. Мога да:</p>"
                    . "<ul class='aiChat-welcomeFeatures'>"
                    . '<li><strong>Търся и намирам</strong><span>информация в системата и интернет</span></li>'
                    . '<li><strong>Създавам и редактирам</strong><span>документи и папки; правя справки и анализи</span></li>'
                    . '<li><strong>Помня важното</strong><span>и изпълнявам задачи по график</span></li>'
                    . '</ul>'
                    . "<div class='aiChat-welcomeExamples'><strong>Опитайте например:</strong>"
                    . "<span>„Какво ново има в системата?“</span>"
                    . "<span>„Обобщи работните ми теми.“</span></div>";
            }
            $form->info .= '</div>';
        }
        self::setStartLayout($form);
        if ($contextLink = ai_DialogContext::getLink($context)) {
            // Заглавието се превежда на части, разделени с „|“
            $form->title .= ' |за|* ' . str_replace('|', '&#124;', $contextLink);
        }
        $form->FLD('question', 'richtext(rows=6, bucket=aiDialogs, passage)', 'caption=Въпрос,mandatory');
        // Повторно изпращане на същата форма (двойно натискане, презареждане) не създава втори ход
        $form->FLD('inputMode', 'enum(text=Текст,voice=Глас)', 'input=hidden');
        $form->setDefault('inputMode', 'text');
        $form->FLD('speechReply', 'enum(no=Не,yes=Да)', 'input=hidden');
        $form->setDefault('speechReply', 'no');
        $form->FLD('voiceSessionIds', 'varchar(1024)', 'input=hidden');
        $form->FLD('clientKey', 'varchar(64)', 'input=hidden');
        $form->setDefault('clientKey', md5(uniqid('', true)));
        $form->FLD('answerTo', 'int', 'input=hidden');
        $form->setDefault('answerTo', (int) ($waiting->id ?? 0));
        foreach (ai_DialogContext::KEYS as $key) {
            // Пазим и отказаните идентификатори, за да не се изпрати повторно без контекст.
            $value = $context === null ? Request::get($key, 'int') : ($context[$key] ?? null);
            if ($value) {
                $form->FLD($key, 'int', 'input=hidden');
                $form->setDefault($key, $value);
            }
        }
        self::prepareRunSettings($form, $id);

        return $form;
    }


    /** Нов разговор с Аида (без id) или нов въпрос в съществуващ разговор (с id). */
    public function act_Ask()
    {
        $voiceAjax = (bool) Request::get('voiceAjax', 'int');
        if ($voiceAjax) ai_DialogExtras::requireVoiceToken();
        $id = Request::get('id', 'int');
        $rec = $id ? $this->fetch($id) : null;
        if ($id) {
            expect($rec);
        }
        $this->requireRightFor('ask', $rec);

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && ($message = self::getQuestionBlock())) {
            return $this->renderWrapping(self::renderQuestionBlock($message));
        }

        // Отказаният контекст оставя въпроса във формата, вместо да прекъсва страницата.
        $context = null;
        try {
            $context = ai_DialogContext::fromRequest();
        } catch (core_exception_Expect $e) {
            reportException($e);
        }

        // При отложено отваряне темата иска същия чист шаблон, който вгражда в страницата.
        if (!$id && !$voiceAjax && $context === array() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            && ($key = Request::get('emptyPanel', 'varchar')) && !Request::get('copyTurn') && !Request::get('question')
            && cls::load('core_page_InternalV2', true) && method_exists('core_page_InternalV2', 'getEmptyAidaTemplate')
            && self::usesV2Theme()) {
            core_App::outputJson(cls::get('core_page_InternalV2')->getEmptyAidaTemplate($key));
        }

        $waiting = $id ? ai_DialogTurns::getWaitingTurn($id) : null;
        // Страницата, от която се пита, идва с всяко изпращане и не става избран контекст на формата.
        $form = $this->prepareQuestionForm(isset($context['view']) ? array() : $context, $rec, $waiting);
        // Нов разговор със същия въпрос като първия ход на друг разговор
        if (!$rec && ($copyTurnId = Request::get('copyTurn', 'int'))) {
            $copyTurn = ai_DialogTurns::fetch($copyTurnId);
            $copyDialog = $copyTurn ? self::fetch((int) $copyTurn->dialogId) : null;
            if ($copyDialog && $this->haveRightFor('single', $copyDialog)) {
                $form->setDefault('question', $copyTurn->question ?? '');
            }
        }
        // Снимката от екрана „Камера“ чака въпроса към нея
        if (!$rec && cls::load('fileman_Camera', true) && ($fileTag = fileman_Camera::getFileTag(Request::get('fh', 'varchar')))) {
            $form->setDefault('question', $fileTag);
        }
        $form->input();
        if ($context === null) {
            $form->setError('question', 'Обектът, от който е зададен въпросът, липсва или нямате достъп до него. Въпросът не е изпратен');
        }

        if ($form->isSubmitted()) {
            $turn = null;
            try {
                if (!isset($form->rec->answerTo)) {
                    error('Формата е остаряла. Текстът не е изпратен. Отворете разговора отново');
                }
                $askOptions = array('answerTo' => $form->rec->answerTo ?? 0, 'inputMode' => $form->rec->inputMode ?? 'text', 'speechReply' => $form->rec->speechReply ?? 'no');
                if (!empty($form->rec->voiceSessionIds)) $askOptions['voiceSessionIds'] = $form->rec->voiceSessionIds;
                if (core_Users::haveRole('ai')) {
                    $askOptions['runSettings'] = array('time' => $form->rec->timeStep ?? 3, 'effort' => $form->rec->effortStep ?? 2);
                }
                if (!$rec && ($form->cmd ?? null) === 'debug' && $this->haveRightFor('startdebug')) {
                    $askOptions['debug'] = true;
                }
                $turn = ai_DialogTurns::ask($id, $form->rec->question ?? '', $context, $form->rec->clientKey ?? null, $askOptions);
            } catch (core_exception_Expect $e) {
                if (ai_DialogEngine::isRefusal($e)) {
                    if ($voiceAjax) core_App::outputJson(array('error' => tr($e->getMessage())));
                    $form->setError('question', $e->getMessage());
                } else {
                    reportException($e);
                    $form->setError('question', ai_DialogTurns::getDisplayText((object) array('error' => $e->getMessage()), 'error'));
                }
            }
            if ($turn) {
                if ($voiceAjax) ai_DialogExtras::sendVoiceSnapshot($this, $this->fetch($turn->dialogId));
                if ($turn->state == 'failed') {

                    return new Redirect(array($this, 'single', $turn->dialogId, '#' => 'aiChatEnd'), '|Аида не успя да отговори|*: ' . core_Type::escape(ai_DialogTurns::getDisplayText($turn, 'error')), 'error');
                }

                // Към края на разговора - там е въпросът и там ще дойде отговорът
                return new Redirect(array($this, 'single', $turn->dialogId, '#' => 'aiChatEnd'));
            }
        }

        if ($message = self::getQuestionBlock()) {
            if ($voiceAjax) core_App::outputJson(array('error' => tr($message)));
            return $this->renderWrapping(self::renderQuestionBlock($message));
        }

        if ($voiceAjax) {
            core_App::outputJson(array('error' => tr('Въпросът не е изпратен. Проверете текста и отворете разговора отново')));
        }

        Mode::set('faviconDotColor', '#267D83');

        return $this->renderQuestionForm($form, false, $rec, $waiting);
    }


    private function renderQuestionForm($form, $panel, $rec = null, $waiting = null)
    {
        $modern = self::usesV2Theme();
        self::addQuestionSubmit($form, null, !$rec && $this->haveRightFor('startdebug'));
        if (!$modern) {
            $cancel = $panel ? null : getRetUrl();
            $cancel = $cancel ?: ($rec ? array($this, 'single', $rec->id ?? null) : array($this, 'list'));
            $form->toolbar->addBtn('Отказ', $cancel, 'ef_icon=img/16/close-red.png,title=Прекратяване на действията,data-aida-cancel=1');
        }

        $form->layout->replace(self::renderRunSettings($form), 'RUN_SETTINGS');
        if ($rec && !$waiting) $this->invoke('PrepareFollowUpForm', array($form, $rec));
        $tpl = $form->renderHtml();
        if (!$panel) $tpl = $this->renderWrapping($tpl);
        ai_DialogExtras::attachVoice($tpl, $rec);
        if ($tpl instanceof core_ET) {
            $tpl->push('ai/css/chat.css', 'CSS');
            // Гласовият режим може да добави първия въпрос без презареждане на формата.
            if ($modern) {
                $context = cls::get('context_Setup');
                $tpl->push($context->getCommonCss(), 'CSS');
                $tpl->push($context->getCommonJs(), 'JS');
            }
        }

        return $tpl;
    }


    /** Ръчно затваряне само на статуса за текущия получател, без отговор на въпроса. */
    public function act_DismissQuestionStatus()
    {
        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
        expect($turnId = Request::get('id', 'int'));
        ai_DialogExtras::dismissQuestionStatus($turnId, Request::get('token', 'varchar'));
        core_App::outputJson(array('dismissed' => $turnId));
    }


    /**
     * Отговор с бутон от картата с въпрос на Аида: опцията става следващият ход -
     * отговор на чакащия (виж ai_DialogTurns::ask())
     */
    public function act_Answer()
    {
        expect($turnId = Request::get('id', 'int'));
        expect($turn = ai_DialogTurns::fetch($turnId));
        expect($rec = $this->fetch($turn->dialogId));
        $this->requireRightFor('ask', $rec);
        if ($message = self::getQuestionBlock()) return new Redirect(array($this, 'single', $rec->id), '|' . $message, 'warning');
        $option = (int) Request::get('option', 'int');
        $options = array_values((array) ($turn->ask['options'] ?? array()));

        // Прието предложение за нов разговор: новият се създава веднага и потребителят отива там;
        // старият получава отговора на заден план и приключва с един ред с връзка
        $forked = null;
        try {
            if (!isset($options[$option])) {
                error('Няма такъв отговор');
            }
            if (!empty($turn->ask['fork']) && $option === 0) {
                $forked = ai_DialogTurns::forkFrom($turn, $rec);
            }
            ai_DialogTurns::ask($rec->id, $options[$option], array(), "answer-{$turnId}-{$option}", array('answerTo' => $turnId, 'skipUserLimit' => (bool) $forked));
        } catch (core_exception_Expect $e) {
            if (ai_DialogEngine::isRefusal($e)) {

                return new Redirect(array($this, 'single', $forked->id ?? $rec->id, '#' => 'aiChatEnd'), '|' . $e->getMessage(), 'warning');
            }
            reportException($e);
            if (!$forked) {

                return new Redirect(array($this, 'single', $rec->id, '#' => 'aiChatEnd'), '|' . $e->getMessage(), 'error');
            }
        }
        if ($forked) {

            return new Redirect(array($this, 'single', $forked->id, '#' => 'aiChatEnd'), '|Разговорът продължава тук');
        }

        return new Redirect(array($this, 'single', $rec->id, '#' => 'aiChatEnd'));
    }


    /**
     * Бутон за нов разговор в списъка
     */
    protected static function on_AfterPrepareListToolbar($mvc, &$data)
    {
        if ($mvc->haveRightFor('ask')) {
            if ($data->questionBlock = self::getQuestionBlock()) return;
            $data->toolbar->addBtn('Нов разговор', array($mvc, 'ask', 'ret_url' => true), 'ef_icon=img/16/chat.png,title=Нов разговор с Аида,data-aida-new=1');
            if (countR($data->recs ?? array()) >= 10) {
                $data->listFilter->toolbar->addBtn('Нов диалог', array($mvc, 'ask', 'ret_url' => true), 'id=btnNewDialog,ef_icon=img/16/chat.png,title=Нов диалог с Аида,data-aida-new=1');
            }
        }
    }


    public static function on_AfterRenderList($mvc, &$tpl, $data)
    {
        if (!empty($data->questionBlock)) $tpl->prepend(self::renderQuestionBlock($data->questionBlock));
        $tpl->push('ai/css/chat.css', 'CSS');
    }


    /**
     * Дебъг: bp() на суровите question/answer/result на диалога
     */
    public function act_Debug()
    {
        requireRole('debug');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('single', $rec);

        bp($rec->question, $rec->answer, $rec->result);
    }


    /**
     * Ключовите думи на разговора включват и въпросите и отговорите на ходовете му, не само
     * полетата на записа (темата, прегледа) - plg_Search ги генерира при всеки запис, а
     * ходовете опресняват записа след всеки въпрос и отговор (виж updateKeywords())
     */
    public static function on_AfterGetSearchKeywords($mvc, &$searchKeywords, $rec)
    {
        if (($rec->kind ?? null) !== 'chat' || empty($rec->id)) {

            return;
        }
        $text = '';
        $query = ai_DialogTurns::getQuery();
        $query->where(array('#dialogId = [#1#]', (int) $rec->id));
        $query->show('question,answer');
        while ($turn = $query->fetch()) {
            $text .= ' ' . $turn->question . ' ' . ($turn->answer ?? '');
        }
        if (trim($text) !== '') {
            $searchKeywords .= ' ' . plg_Search::normalizeText(self::stripMarkup($text));
        }
    }


    /**
     * Опреснява ключовите думи на разговора (тема, въпроси, отговори) - след всеки въпрос и
     * отговор, за търсенето в списъка
     *
     * @param int $dialogId
     */
    public static function updateKeywords($dialogId)
    {
        if ($rec = self::fetch((int) $dialogId, '*', false)) {
            self::save($rec, 'searchKeywords');
        }
    }


    /**
     * Лента на единичния изглед на разговора
     */
    public static function on_AfterPrepareSingleToolbar($mvc, $data)
    {
        if (($data->rec->kind ?? null) === 'chat') {
            // Чатът не се вгражда в сайта - бутонът „Вграждане“ на cms_ObjectPlg отпада
            $data->toolbar->removeBtn('Вграждане');
            // Въпросите се пишат в полето под разговора; лентата има „Спри“, докато Аида работи
            // или чака отговор на свой въпрос
            if ($mvc->haveRightFor('ask', $data->rec) && ($turn = ai_DialogTurns::getActiveTurn($data->rec->id) ?: ai_DialogTurns::getWaitingTurn($data->rec->id))) {
                $data->toolbar->addBtn('Спри', array($mvc, 'stop', $data->rec->id, 'turnId' => $turn->id, 'ret_url' => true), 'ef_icon=img/16/stop.png,title=Спиране на Аида при следващата безопасна стъпка - извършеното дотук не се отменя,warning=Да се спре ли работата на Аида по текущия въпрос?');
            }
            if ($mvc->haveRightFor('comment', $data->rec)) {
                $data->toolbar->addBtn('Коментар', array($mvc, 'share', $data->rec->id, 'ret_url' => true), 'ef_icon=img/16/comment.png,title=Коментар и споделяне на диалога');
            }
            if ($mvc->haveRightFor('rename', $data->rec)) {
                $data->toolbar->addBtn('Преименуване', array($mvc, 'rename', $data->rec->id, 'ret_url' => true), 'ef_icon=img/16/edit.png,title=Промяна на темата на разговора');
            }
            if ($sessionUrl = ai_DialogEngine::getSessionUrl($data->rec->sessionId ?? null)) {
                $data->toolbar->addBtn('Сесия', $sessionUrl, 'ef_icon=img/16/memo.png,title=Техническата сесия на разговора');
            }
            if (!empty($data->rec->sessionId)) {
                ai_DialogEngine::addExportBtns($data->toolbar, $data->rec->sessionId);
            }
        }
    }


    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Mvc $mvc
     * @param stdClass $row Това ще се покаже
     * @param stdClass $rec Това е записа в машинно представяне
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        // Обектът, промптът и сесията са за сингъла.
        if (isset($fields['-list'])) {
            self::verbalListRow($mvc, $row, $rec);
            $mvc->invoke('AfterPrepareClientRow', array(&$row, $rec));

            return;
        }

        if ($rec->classId && $rec->objectId) {
            if (cls::load($rec->classId, true)) {
                $inst = cls::get($rec->classId);
                if ($inst instanceOf core_Master) {
                    $row->object = $inst->getLinkToSingle($rec->objectId);
                } else {
                    $row->object = $inst->getTitle($rec->objectId);
                }
            }
        }

        if (!empty($rec->promptId)) {
            if ($prompt = ai_DialogEngine::getPromptLink($rec->promptId)) {
                $row->promptId = ht::createLink($prompt['name'], $prompt['url']);
            }
        } elseif (!empty($rec->sessionId)) {
            // Агентски диалог (без promptId) - показваме кой агент е ползван, вместо промпт
            if ($agent = ai_DialogEngine::getAgentLink($rec->sessionId)) {
                $row->promptId = ht::createLink($agent['name'], $agent['url'], false, "ef_icon=img/16/agents.png");
            }
        }

        if ($sessionUrl = ai_DialogEngine::getSessionUrl($rec->sessionId)) {
            $row->sessionId = ht::createLink($row->sessionId, $sessionUrl);
        }

        // Разговор: темата и метаданните в сингъла
        if (($rec->kind ?? null) === 'chat') {
            $row->subject = trim((string) ($row->subject ?? '')) !== '' ? $row->subject : tr('Без тема');
            $meta = array(tr('Потребител') . ': ' . $row->createdBy, tr('Последно') . ': ' . ($row->lastActivityOn ?? $row->createdOn));
            if (ai_DialogAccess::getMode($rec->id ?? null) === ai_DialogAccess::PARTNER) array_unshift($meta, tr('Партньорски разговор'));
            if (!empty($rec->sharedUsers)) {
                $meta[] = tr('Споделен с') . ': ' . $row->sharedUsers;
            }
            $row->chatMeta = implode(' · ', $meta);
            if (isset($fields['-single'])) {
                $cost = $totals = null;
                if (!empty($rec->sessionId) && ($personalUserId = ai_DialogEngine::getPersonalCostUserId())) {
                    $cost = self::getDialogCostInEur($rec->sessionId, $totals, $personalUserId);
                    if (!empty($totals['ownExternalCosts']) && $cost !== null) {
                        $row->chatMeta .= ' · ' . self::formatResourceCost($cost);
                    }
                }
                $row->chatForecast = $mvc->renderCostForecast($rec, $cost, $totals);
            }
        }
        $mvc->invoke('AfterPrepareClientRow', array(&$row, $rec));
    }


    /**
     * Редът в списъка - като чат: темата (plg_RowTools2 я прави връзка към сингъла), авторът и
     * ресурса и последната активност. За ролята debug има връзка към техническата сесия.
     */
    protected static function verbalListRow($mvc, &$row, $rec)
    {
        $row->subject = trim((string) ($row->subject ?? '')) !== '' ? $row->subject : tr('Без тема');
        if (empty($rec->lastActivityOn)) {
            $row->lastActivityOn = $row->createdOn;
        }
        $row->sessionDuration = isset($rec->sessionDuration) ? cls::get('type_Time')->toVerbal((int) round($rec->sessionDuration)) : '';
        $row->resourceUsage = '';
        if (!empty($rec->sessionId)) {
            $allowEstimate = true;
            $estimateLabel = '';
            $mvc->invoke('PrepareListContextEstimate', array(&$allowEstimate, &$estimateLabel));
            $usage = ai_DialogEngine::getContextUsage($rec->sessionId, $allowEstimate);
            $percent = (int) round(($usage['ratio'] ?? 0) * 100);
            $showCost = core_Users::haveRole('aiMaster', core_Users::getCurrent());
            $totals = array();
            $personalUserId = ai_DialogEngine::getPersonalCostUserId();
            $cost = $showCost || $personalUserId ? self::getDialogCostInEur($rec->sessionId, $totals, $personalUserId) : null;
            $showCost = $showCost || !empty($totals['ownExternalCosts']);
            if ($percent || ($showCost && !empty($totals['costByCurrency']))) {
                $context = $percent ? sprintf('%02d%%', $percent) : '--%';
                if (!$allowEstimate && $usage === null) $context = '';
                if ($percent && !empty($usage['estimated']) && $estimateLabel !== '') {
                    $context .= ' (' . $estimateLabel . ')';
                }
                $hint = $context !== '' ? tr('Процентът показва запълването на контекста на диалога.') : '';
                if ($showCost) {
                    $context .= ($context !== '' ? ' · ' : '') . ($cost === null ? '--' : self::formatResourceCost($cost));
                    $hint .= ' ' . tr('Разходът включва подагентите и е в EUR по последните записани курсове.');
                    if ($cost === null) {
                        $hint .= ' ' . (!empty($totals['costByCurrency']) ? tr('Липсва валутен курс за изчисляване на общия разход.') : tr('-- означава липсващи данни за разхода.'));
                    }
                    if (!empty($totals['pricedCalls']) && empty($totals['costComplete'])) {
                        $hint .= ' ' . tr('Разходът е непълен: включени са само извикванията с налични данни и цени.');
                    }
                }
                if (!empty($usage['estimated'])) {
                    $hint .= ' ' . tr('Запълването на контекста е приблизително.');
                }
                $row->resourceUsage = ht::createElement('span', array('title' => trim($hint), 'style' => 'white-space:nowrap;font-family:Consolas,monospace;font-size:0.8em'),
                    htmlspecialchars($context, ENT_QUOTES, 'UTF-8'), true, false);
            }
            $forecast = $mvc->renderCostForecast($rec, $cost, $totals);
            if ($forecast !== '') $row->resourceUsage = '<span style="white-space:nowrap">' . $row->resourceUsage . $forecast . '</span>';
        }
        if ($mvc->haveRightFor('reject', $rec)) {
            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Оттегляне', array($mvc, 'reject', $rec->id, 'ret_url' => true),
                'ef_icon=img/16/reject.png,warning=Наистина ли желаете да оттеглите записа?,title=Оттегляне на диалога');
        }
        if (!empty($rec->sessionId) && haveRole('debug') && ($sessionUrl = ai_DialogEngine::getSessionUrl($rec->sessionId))) {
            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Сесия', $sessionUrl, 'ef_icon=img/16/memo.png,title=Техническата сесия на разговора');
        }
    }


    /** При активен диалог плъгинът може да предостави прогнозите, видими за текущия потребител. */
    private function renderCostForecast($rec, $cost = null, $totals = null)
    {
        if (($rec->kind ?? null) !== 'chat' || ($rec->state ?? null) !== 'active') return '';
        $amounts = array();
        $this->invoke('GetDialogForecast', array(&$amounts, $rec));
        if (!$amounts) return '';
        if ($totals === null && !empty($rec->sessionId)) {
            $cost = self::getDialogCostInEur($rec->sessionId, $totals, ai_DialogEngine::getPersonalCostUserId());
        }
        $values = array();
        foreach ($amounts as $currency => $amount) $values[] = self::formatResourceCost($amount, $currency);
        $estimate = implode(' + ', $values);
        $actual = $cost === null ? tr('няма данни') : self::formatResourceCost($cost);
        if ($cost !== null && empty($totals['costComplete'])) $actual .= ' (' . tr('частични данни') . ')';
        $hint = tr('Отчетено дотук') . ': ' . $actual . '. ' . tr('Прогноза за текущата заявка') . ': ' . $estimate . '.';

        return (string) ht::createHint('', '|*' . $hint);
    }


    /** Изпраща промяна на оценката и между две обновявания на състоянието на хода. */
    private function refreshCostForecast($rec, $cacheKey)
    {
        $html = $this->renderCostForecast($rec);
        $key = $cacheKey . '_forecast';
        $known = core_Cache::get('ai_Dialogs', $key) ?: (Request::get('forecastSig') ?: md5(''));
        $signature = md5($html);
        if ($signature === $known) return array();
        core_Cache::set('ai_Dialogs', $key, $signature, 60);

        return array((object) array('func' => 'html', 'arg' => array('id' => 'aiChatForecast', 'html' => $html ?: ' ', 'replace' => true)));
    }


    /** В ресурса положителният разход се вижда поне като един цент. */
    private static function formatResourceCost($cost, $currency = 'EUR')
    {
        return core_Type::getByName('double(decimals=2)')->toVerbal($cost > 0 ? max(0.01, $cost) : $cost) . ' ' . $currency;
    }


    /**
     * Натрупаната клиентска сума за разговора и подагентите по последните записани курсове.
     *
     * @param int $sessionId Сесия на достъпен разговор.
     * @param array|null $totals Клиентското обобщение, включително пълнотата на цената.
     * @param int|null $personalUserId Добавя собствените външни заявки за интерактивния изглед.
     * @return float|null EUR, или null при липсваща цена или валутен курс.
     */
    public static function getDialogCostInEur($sessionId, &$totals = null, $personalUserId = null)
    {
        $context = $personalUserId ? (core_Users::haveRole('aiMaster', $personalUserId) ? 'personal' : 'personalOnly') : 'client';
        $totals = ai_DialogEngine::getCosts($sessionId, $personalUserId, $context);
        $costByCurrency = $totals['costByCurrency'] ?? array();
        if (!$costByCurrency) return null;

        $total = 0.0;
        foreach ($costByCurrency as $currency => $amount) {
            if ($currency !== 'EUR' && $amount != 0) {
                $rate = currency_Currencies::fetchField(array("#code = '[#1#]'", $currency), 'lastRate');
                if ($rate <= 0) return null;

                $amount /= $rate;
            }
            $total += $amount;
        }

        return $total;
    }


    /** Служебните грешки не попадат и в откъса от историята за потребители без debug. */
    protected static function on_AfterPrepareHistoryPreview($mvc, &$preview, $rec)
    {
        if (!core_Users::haveRole('debug')) $preview = self::getPublicHistoryPreview($preview, $rec);
    }


    /** Общ откъс без диагностика, включително при допълнителни ограничения от плъгин. */
    public static function getPublicHistoryPreview($preview, $rec)
    {
        $error = tr(ai_DialogTurns::PUBLIC_ERROR);
        if ($preview === '' || $preview === $error || empty($rec->id)) return $preview;
        $query = ai_DialogTurns::getQuery();
        $query->where(array('#dialogId = [#1#]', (int) $rec->id));
        $query->show('state');
        $query->orderBy('no', 'DESC');
        $query->orderBy('id', 'DESC');
        $query->limit(1);
        $turn = $query->fetch();
        if (($turn->state ?? null) === 'failed' || strpos($preview, '｜DSML｜') !== false) {
            return $error;
        }

        return $preview;
    }


    /** Режимите на достъп на страницата се зареждат наведнъж, преди проверките на правата по редове. */
    public static function on_AfterPrepareListRecs($mvc, &$res, $data)
    {
        ai_DialogAccess::preload(array_keys((array) ($data->recs ?? null)));
    }


    /** Непрочетени разговори, състояние на последния ход и контекст на диалога. */
    public static function on_AfterPrepareListRows($mvc, &$res, $data)
    {
        $userId = (int) core_Users::getCurrent();
        if ($userId <= 0 || empty($data->recs)) {

            return;
        }

        ai_DialogVisits::highlightUnread($data->rows, $data->recs, $userId);
        $chatIds = array_keys(array_filter($data->recs, function ($rec) { return ($rec->kind ?? null) === 'chat'; }));
        foreach (ai_DialogContext::getOriginLinks($chatIds, $userId) as $id => $link) {
            if ($link && isset($data->rows[$id])) {
                $data->rows[$id]->subject .= "<div class='threadSubTitle'>{$link}</div>";
            }
        }
        // ai_DialogTurns::getDialogState() вече е записал състоянието в самия диалог.
        $labels = array(
            'active' => 'Аида работи||Aida is working',
            'pending' => 'Чака отговор||Waiting for a reply',
            'stopped' => 'Прекъснат||Interrupted',
        );
        foreach ($chatIds as $id) {
            if (!isset($data->rows[$id])) continue;
            $row = $data->rows[$id];
            $state = $data->recs[$id]->state ?? null;
            if (isset($labels[$state])) {
                // Връзката и <strong> остават преки деца на клетката за страничния панел на Аида.
                $row->subject = "<span class='aiChat-listStatus aiChat-listStatus-{$state}'>" . tr($labels[$state]) . '</span> ' . $row->subject;
            }
            if (ai_DialogAccess::getMode($id) === ai_DialogAccess::PARTNER) {
                $row->subject .= "<div class='threadSubTitle'>" . tr('Партньорски разговор') . '</div>';
            }
        }
    }


    /** Показва активната нишка, без тежък списък за избор на нишки. */
    public static function on_AfterPrepareListTitle($mvc, &$res, $data)
    {
        $filter = $data->listFilter;
        if (!empty($filter->rec->threadId) && !$filter->gotErrors()) {
            $link = ai_DialogContext::getOriginLink(array('threadId' => $filter->rec->threadId), core_Users::getCurrent());
            if ($link) {
                $data->title = new ET('[#1#]', tr($data->title));
                $data->title->append(" <small> / {$link}</small>");
            }
        }
    }


    /**
     * След порготвяне на формата за филтриране
     *
     * @param blast_Emails $mvc
     * @param object       $data
     */
    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        // Списъкът е на разговорите; старите документни диалози се виждат от документите си
        // (или с ?kind=docAssist за програмистите)
        $filter = $data->listFilter;
        $currentUser = (int) core_Users::getCurrent();
        $reviewCeoChats = self::canReviewCeoChats($currentUser);
        $canFilterOthers = core_Users::haveRole('aiMaster', $currentUser) || $reviewCeoChats;
        // Изборът и заявката използват актуалните роли, а не остарелите от сесията.
        $rolesForAll = $canFilterOthers ? 'every_one' : 'no_one';
        $filter->FNC('folderId', 'key2(mvc=doc_Folders,allowEmpty,restrictViewAccess=yes,forceAjax,savePrevSearch=no)', 'caption=Папка,silent,placeholderType=all,width=250px,refreshForm');
        $filter->FNC('userId', "user(roles=ai,rolesForAll={$rolesForAll},rolesForTeams=no_one,showClosedGroups,allowEmpty)", 'caption=Потребител,silent,placeholderType=all,width=150px,refreshForm,alwaysShowInListFilter');
        $filter->FNC('threadId', 'int(min=1)', 'caption=Нишка,input=hidden,silent');
        $filter->FNC('originOnly', 'int(min=0,max=1)', 'input=hidden,silent');
        if (!$canFilterOthers) {
            $filter->setDefault('userId', $currentUser);
        }
        $data->listFilter->showFields = 'search,userId,folderId';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $filter->input(null, 'silent');
        $filter->input('threadId', 'silent');
        $filter->input('originOnly', 'silent');

        $threadId = (int) ($filter->rec->threadId ?? 0);
        if ($threadId) {
            $thread = doc_Threads::fetch($threadId, '*', false);
            if (!$thread || !doc_Threads::haveRightFor('single', $thread, $currentUser)
                || ai_DialogExtras::isSecretFolder($thread->folderId)) {
                $filter->setError('threadId', 'Недостъпна нишка');
            }
        }
        $userId = (int) ($filter->rec->userId ?? 0);
        if ($userId && !$canFilterOthers && $userId !== $currentUser) {
            $filter->setError('userId', 'Недостъпен потребител');
            $filter->rec->userId = null;
        }

        $data->query->where(array("#kind = '[#1#]'", Request::get('kind', 'varchar') === 'docAssist' ? 'docAssist' : 'chat'));

        // Подзаявка, а не EXT: EXT свързва с вътрешен join и скрива диалозите без сесия
        $data->query->XPR('sessionDuration', 'double', ai_DialogEngine::getDurationSql('#sessionId'));

        // Чуждите лични разговори не се виждат независимо от търсенето
        $data->query->where(self::getVisibilityCondition($currentUser, array(), $reviewCeoChats));

        // Невалиден или недостъпен избор не трябва да се превръща в празен филтър.
        if ($filter->gotErrors()) {
            $data->query->where('1 = 2');
        } else {
            if ($userId) {
                $data->query->where(array('#createdBy = [#1#]', $userId));
            }
            if (!empty($filter->rec->originOnly)) {
                $data->query->where("#createdBy = {$currentUser} OR LOCATE('|{$currentUser}|', #sharedUsers)");
                ai_DialogContext::filterByOrigin($data->query, array('folderId' => $filter->rec->folderId ?? null, 'threadId' => $threadId));
            } else {
                ai_DialogReferences::filterDialogsQuery($data->query, $filter->rec->folderId ?? null, $threadId);
            }
        }

        if (Request::get('Rejected')) {
            // Току-що оттегленият разговор е най-отгоре в кошчето, независимо кога е бил активен
            $data->query->orderBy('modifiedOn', 'DESC', 100);
        } else {
            self::orderByLastQuestion($data->query);
        }
        $data->query->orderBy('id', 'DESC');
    }


    /** Отговорите и служебната активност не изместват по-новите въпроси. */
    public static function orderByLastQuestion($query)
    {
        $turns = cls::get('ai_DialogTurns');
        $createdOn = str::phpToMysqlName('createdOn');
        $dialogId = str::phpToMysqlName('dialogId');
        $query->XPR('lastQuestionOn', 'datetime', "COALESCE((SELECT MAX(`{$createdOn}`) FROM `{$turns->dbTableName}` WHERE `{$dialogId}` = #id), #createdOn)");
        $query->orderBy('lastQuestionOn', 'DESC');
    }


    /**
     * Нов разговор с Аида за снимката
     *
     * @see fileman_CameraIntf
     */
    public function getCameraActions()
    {
        $url = null;
        if ($this->haveRightFor('ask')) {
            $url = array($this, 'ask', 'fh' => fileman_Camera::FILE);
        } elseif (core_Users::isContractor() && cls::load('ai_PartnerDialogs', true) && ai_PartnerDialogs::canAsk()) {
            $url = array('ai_PartnerDialogs', 'list', 'fh' => fileman_Camera::FILE);
        }

        return $url ? array('aida' => array('title' => 'Попитай Аида||Ask Aida', 'icon' => 'img/16/chat.png', 'url' => $url, 'order' => 10)) : array();
    }
}
