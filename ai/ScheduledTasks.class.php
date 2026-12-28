<?php


/**
 * Owner-managed schedules. Сесиите на изпълненията и заданието към модела са зад ai_TaskEngine.
 *
 * @category  bgerp
 * @package   ai
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class ai_ScheduledTasks extends core_Master
{
    public $title = 'Задачи по разписание';
    public $singleTitle = 'Задача по разписание';
    public $loadList = 'plg_Rejected, plg_Created, plg_Modified, plg_RowTools2, plg_State2, plg_Sorting, ai_Wrapper';
    public $canList = 'admin,aiMaster';
    public $canSingle = 'admin,aiMaster';
    public $canAdd = 'admin,aiMaster';
    public $canEdit = 'admin,aiMaster';
    public $canChangestate = 'admin,aiMaster';
    public $canReject = 'admin,aiMaster';
    public $canRestore = 'admin,aiMaster';
    public $canRunnow = 'admin,aiMaster';
    public $canExport = 'admin,aiMaster';
    public $canImport = 'admin,aiMaster';
    public $canDelete = 'no_one';
    public $details = 'ai_ScheduledTaskWatches,ai_ScheduledTaskDocuments,ai_ScheduledTaskRuns';

    // Лампата превключва пауза/пускане; затворената задача се пуска само след редакция.
    public $activeState = 'active';
    public $closedState = 'stopped';
    public $state2PreventOrderingByState = true;
    public $listFields = 'id,title,ownerId,scheduleType,state,nextRunOn,lastRunOn,runsCount,lastSessionId,pauseReason';
    public $singleLayoutFile = 'ai/tpl/SingleLayoutScheduledTasks.shtml';
    public $rowToolsSingleField = 'title';

    /** Минималният интервал при наблюдение на папки: проверката без промени не стартира сесия. */
    const WATCH_MIN_INTERVAL = 5;

    /** Най-много наблюдавани папки на задача. */
    const WATCH_MAX_FOLDERS = 50;

    /** Най-много документи по филтъра, изброени в бележката към изпълнението. */
    const WATCH_MAX_DOCUMENTS = 20;

    /** Поредните неуспешни изпълнения или стартирания, след които периодичната задача се спира. */
    const PAUSE_AFTER_FAILURES = 3;

    /** Нивата на усилието; адаптерът ги привежда към най-близкото, което поддържа. */
    const REASONING_LEVELS = array('minimal' => 'Минимално', 'low' => 'Понижено', 'medium' => 'Средно', 'high' => 'Повишено', 'max' => 'Максимално');

    /** Разрешенията на собственика - отделно по вид риск: вътрешно съобщаване, изпращане навън, активиране. */
    const PERMISSIONS = array('comments' => 'Активни коментари и бележки', 'send' => 'Изпращане на имейли и товарителници', 'activate' => 'Активиране и контиране на документи');

    /** Форматът на файла от „Експорт (JSON)“; същият файл се приема от „Импорт (JSON)“. */
    const EXPORT_FORMAT = 'bgerp.ai.scheduled-tasks';


    public function description()
    {
        $this->FLD('title', 'varchar(160)', 'caption=Заглавие,mandatory');
        $this->FLD('instructions', 'text(rows=8)', 'caption=Инструкции,mandatory');
        $this->FLD('skills', ai_DialogExtras::getSkillsType(), 'caption=Умения,hint=Подават се изцяло в началото на всяко изпълнение, в текущата им версия');
        $this->FLD('ownerId', 'key(mvc=core_Users,select=nick)', 'caption=Собственик,input=none');
        $this->FLD('scheduleType', 'enum(once=Еднократно,interval=През интервал,daily=Всеки ден,weekly=Всяка седмица,workdays=Всеки работен ден,monthly=Всеки месец)', 'caption=Разписание->Вид,mandatory,silent,removeAndRefreshForm=runAt|intervalMinutes|activeFrom|activeTo|activeWeekdays|timeOfDay|weekday|monthDay|watchFolders|watchDocTypes|watchThreadStart|watchSearch|watchAuthor|watchStates|watchTags');
        $this->FLD('runAt', 'datetime', 'caption=Разписание->Дата и час');
        $this->FLD('intervalMinutes', 'int', 'caption=Разписание->Интервал,unit=мин');
        $this->FLD('activeFrom', 'varchar(5)', 'caption=Разписание->Активно от,hint=ЧЧ:ММ; празно - цялото денонощие');
        $this->FLD('activeTo', 'varchar(5)', 'caption=Разписание->Активно до,hint=ЧЧ:ММ включително; по-ранен от началото - на следващия ден');
        $this->FLD('activeWeekdays', 'set(1=Пн,2=Вт,3=Ср,4=Чт,5=Пт,6=Сб,7=Нд)', 'caption=Разписание->Дни,columns=7,hint=Празно - всеки ден');
        $this->FLD('timeOfDay', 'varchar(5)', 'caption=Разписание->Час,hint=ЧЧ:ММ');
        $this->FLD('weekday', 'enum(1=Понеделник,2=Вторник,3=Сряда,4=Четвъртък,5=Петък,6=Събота,7=Неделя)', 'caption=Разписание->Ден,allowEmpty');
        $this->FLD('monthDay', 'enum(' . implode(',', range(1, 31)) . ',last=Последен ден)', 'caption=Разписание->Ден от месеца,allowEmpty,hint=Ако избраният ден липсва в месеца - последният наличен ден');
        $this->FLD('timezone', 'varchar(64)', 'caption=Разписание->Часова зона,mandatory');
        $this->FLD('watchFolders', 'keylist(mvc=doc_Folders,select=title)', 'caption=Условие->Промени в папки,hint=Хендлъри на папки, напр. #F123, #F456. В уречения момент задачата се стартира само ако някоя папка е променена след последното успешно стартиране. С филтър за документи папките само ограничават търсенето.');
        // Филтър за документи: задачата се стартира само при документи по него, променени след watchSince.
        $this->FLD('watchDocTypes', 'classes(interface=doc_DocumentIntf,select=title)', 'caption=Условие->Видове документи,hint=Само при промяна на документи от тези видове, напр. входящи имейли');
        $this->FLD('watchMode', 'enum(changes=Променени документи,new=Само новопостъпили документи,activated=Само активирани документи)', 'caption=Условие->Обработка,notNull,value=changes,hint=Новопостъпили или активирани - опашка до|* 100 |документа на изпълнение и до|* 3 |опита. Активираните се отсяват по първото активиране');
        $this->FLD('watchScope', 'enum(all=Всички документи,watched=Само следени документи)', 'caption=Условие->Обхват,notNull,value=all,hint=Следенето се включва отделно за всеки документ и задача чрез Аида. Останалите филтри продължават да важат. Без следени документи задачата не се задейства.');
        $this->FLD('watchThreadStart', 'enum(no=Всички документи,yes=Само начало на нишка)', 'caption=Условие->Нишки,notNull,value=no,hint=Само документи, с които започва нишка: напр. ново входящо писмо, а не отговор в съществуваща нишка');
        $this->FLD('watchSearch', 'varchar(255)', 'caption=Условие->Ключови думи,hint=Само при промяна на документи с тези думи');
        $this->FLD('watchAuthor', 'key(mvc=core_Users,select=nick,allowEmpty)', 'caption=Условие->Автор,hint=Само при промяна на документи, създадени от този потребител');
        $states = array();
        foreach (doc_DocumentPlg::$stateArr as $state => $caption) {
            $states[] = "{$state}={$caption}";
        }
        $this->FLD('watchStates', 'set(' . implode(',', $states) . ')', 'caption=Условие->Състояния,columns=4,hint=Само документи в тези състояния; празно - всички без оттеглените');
        $this->FLD('watchTags', 'keylist(mvc=tags_Tags,select=name)', 'caption=Условие->Тагове,hint=Само документи с някой от тези тагове; личните - само поставените от собственика');
        // Промените в наблюдаваните папки след този момент стартират следващото изпълнение.
        $this->FLD('watchSince', 'datetime', 'caption=Условие->Промени след,input=none');
        $permissions = array();
        foreach (self::PERMISSIONS as $permission => $caption) $permissions[] = "{$permission}={$caption}";
        $this->FLD('permissions', 'set(' . implode(',', $permissions) . ')', 'caption=Разрешения->Действия,hint=Само за действията изрично описани в инструкциите. Към коментарите спада и отварянето и затварянето на нишки; към товарителниците - издаване и отказ; към активирането - и промените на активни документи; обединяването на сделки и разнасянето на разходи');
        // Старото общо разрешение - само за пренасянето му в permissions (миграция scheduledTaskPermissions2653)
        $this->FLD('allowIrreversible', 'enum(no=Не,yes=Да)', 'caption=Разрешения->Изпращане и активиране,input=none,column=none,single=none,notNull,value=no');
        // Само при собственик администратор; важат, докато работи инструмент на задачата (виж ai_utility_TaskGrants)
        $this->FLD('extraRoles', 'keylist(mvc=core_Roles,select=role)', 'caption=Разрешения->Допълнителни роли,hint=Само при собственик администратор: модули като courier - задачата ги има само докато работи');
        $this->FLD('docAuthors', 'userList(roles=officer,showClosedUsers=no)', 'caption=Разрешения->Документи от името на,hint=Само при собственик администратор: колеги с ранг officer или по-висок - автори на документите на задачата');
        $this->FLD('sessionAccess', 'enum(default=Стандартен - сесиите на ceo са лични,editors=Всички\, които могат да редактират задачата)', 'caption=Разрешения->Достъп до сесиите,notNull,value=default,hint=Променя се само от собственика');
        $levels = array();
        foreach (self::REASONING_LEVELS as $level => $caption) $levels[] = "{$level}={$caption}";
        $this->FLD('reasoningLevel', 'enum(,' . implode(',', $levels) . ')', 'caption=Изпълнение->Усилие,notNull,value=,hint=Празно - настройката на агента. Нивото се привежда към най-близкото, което поддържа адаптерът');
        $this->FLD('maxRuns', 'int(min=1)', 'caption=Ограничения->Брой изпълнения');
        $this->FLD('expiresOn', 'datetime', 'caption=Ограничения->Краен срок');
        // paused/finished се пазят временно като допустими стойности за безопасно обновяване на стари записи.
        $this->FLD('state', 'enum(active=Активно,closed=Затворено,stopped=Спряно,paused=Спряно,finished=Затворено)', 'caption=Състояние,input=none,notNull,value=active');
        $this->FLD('nextRunOn', 'datetime(format=smartTime)', 'caption=Следващо изпълнение,input=none');
        $this->FLD('lastRunOn', 'datetime(format=smartTime)', 'caption=Последно изпълнение,input=none');
        $this->FLD('lastSuccessOn', 'datetime', 'caption=Последно успешно,input=none');
        $this->FLD('lastSessionId', ai_DialogEngine::getKeyType('session'), 'caption=Последна сесия,input=none');
        $this->FLD('lastAccountedSessionId', ai_DialogEngine::getKeyType('session'), 'caption=Отчетена сесия,input=none,column=none,single=none');
        $this->FLD('runsCount', 'int', 'caption=Изпълнения,input=none,notNull,value=0');
        $this->FLD('consecutiveFailures', 'int', 'caption=Поредни грешки,input=none,notNull,value=0');
        $this->FLD('pauseReason', 'text', 'caption=Причина за пауза,input=none');
        // Финалният текст на последното успешно изпълнение; подава се на следващото.
        $this->FLD('lastResult', 'text', 'caption=Последен резултат,input=none,column=none');
        $this->FLD('revision', 'int', 'caption=Версия,input=none,notNull,value=1');
        $this->FLD('sourceSessionId', ai_DialogEngine::getKeyType('session'), 'caption=Източник,input=none,single=none');
        $this->FLD('creationKey', 'varchar(64)', 'input=none,column=none,single=none');
        $this->setDbIndex('state,nextRunOn');
        $this->setDbIndex('ownerId,state');
        $this->setDbUnique('creationKey');
    }


    public static function eligible($userId)
    {
        $user = $userId > 0 ? core_Users::fetch($userId) : null;

        return $user && ($user->state ?? '') === 'active' && core_Users::haveRole('admin,aiMaster', $userId) && ai_DialogExtras::canUseAi($userId);
    }


    public static function canManage($rec, $userId)
    {
        return self::eligible($userId) && isset($rec->ownerId)
            && ((int) $rec->ownerId === (int) $userId || core_Users::haveRole('admin', $userId));
    }


    /** Съвместимост със старите paused/finished стойности до изпълнението на миграцията. */
    public static function normalizeState($state)
    {
        if ($state === 'paused') return 'stopped';
        if ($state === 'finished') return 'closed';

        return $state;
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        $userId = $userId ?? core_Users::getCurrent();
        // При AJAX refresh формата няма ownerId; правата идват от запазената задача.
        $accessRec = ($action === 'edit' && !empty($rec->id)) ? $mvc->fetch($rec->id) : $rec;
        if (!self::eligible($userId) || ($action !== 'add' && $rec && !self::canManage($accessRec, $userId))) $roles = 'no_one';
        $state = self::normalizeState($accessRec->state ?? null);
        if ($action === 'edit' && $state === 'rejected') $roles = 'no_one';
        if ($rec && $action === 'changestate' && !in_array($state, array('active','stopped'), true)) $roles = 'no_one';
        if ($rec && $action === 'runnow' && ($state !== 'active' || ai_TaskEngine::getProblem() !== null)) $roles = 'no_one';
    }


    /** Database advisory locks serialize claims even on MyISAM and release on disconnect. */
    public static function lock($scope = 'schedules', $wait = 0)
    {
        $db = cls::get(__CLASS__)->db;
        $name = 'aiSchedule:' . hash('sha1', $db->dbName . ':' . $scope);
        $result = $db->fetchObject($db->query("SELECT GET_LOCK('{$name}', " . (int) $wait . ') AS acquired'));

        return !empty($result->acquired) ? $name : false;
    }


    public static function unlock($name)
    {
        if ($name) cls::get(__CLASS__)->db->query("SELECT RELEASE_LOCK('" . cls::get(__CLASS__)->db->escape($name) . "')");
    }


    public static function editableFields()
    {
        return array('title','instructions','skills','scheduleType','runAt','intervalMinutes','activeFrom','activeTo','activeWeekdays','timeOfDay','weekday','monthDay','timezone','watchFolders','watchDocTypes','watchMode','watchScope','watchThreadStart','watchSearch','watchAuthor','watchStates','watchTags','permissions','extraRoles','docAuthors','sessionAccess','reasoningLevel','maxRuns','expiresOn');
    }


    /**
     * Наблюдаваните папки като keylist
     *
     * @param mixed $value  - keylist, хендлъри „#F12, #F15“ от формата или масив от хендлъри от инструмента
     * @param int   $userId - собственикът, който трябва да има достъп до всяка папка
     *
     * @return array - array(keylist|null, грешка|null)
     */
    public static function parseWatchFolders($value, $userId)
    {
        if (is_string($value) && preg_match('/^\|[0-9|]*\|$/D', trim($value))) {
            $items = keylist::toArray(trim($value));
        } else {
            $items = is_array($value) ? $value : preg_split('/[\s,;]+/u', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
        }
        $ids = array();
        foreach ($items as $item) {
            $folder = doc_Folders::getByHandle(trim((string) $item));
            if (!$folder || ai_DialogExtras::isSecretFolder($folder->id) || !doc_Folders::haveRightFor('single', (int) $folder->id, $userId)) {

                return array(null, 'Няма папка или достъп до папка ' . trim((string) $item) . '.');
            }
            $ids[(int) $folder->id] = (int) $folder->id;
        }
        if (count($ids) > self::WATCH_MAX_FOLDERS) return array(null, 'Най-много ' . self::WATCH_MAX_FOLDERS . ' папки.');

        return array($ids ? keylist::fromArray($ids) : null, null);
    }


    /** Хендлърите (#F12) на папките от keylist. */
    public static function folderHandles($keylist)
    {
        $handles = array();
        foreach (keylist::toArray($keylist ?? '') as $id) $handles[] = '#' . doc_Folders::$folderAbbr . $id;

        return $handles;
    }


    /**
     * Видовете документи за наблюдение като keylist от core_Classes
     *
     * @param mixed $value - keylist от формата или имена на класове (email_Incomings) от инструмента
     *
     * @return array - array(keylist|null, грешка|null)
     */
    public static function parseWatchDocTypes($value)
    {
        $value = is_string($value) ? trim($value) : $value;
        if ($value === null || $value === '' || $value === array()) return array(null, null);
        $options = core_Classes::getOptionsByInterface('doc_DocumentIntf', 'name');
        if (is_string($value) && preg_match('/^\|[0-9|]*\|$/D', $value)) {
            $ids = keylist::toArray($value);
            foreach ($ids as $id) {
                if (!isset($options[$id])) return array(null, 'Невалиден вид документ.');
            }

            return array($ids ? keylist::fromArray($ids) : null, null);
        }
        $names = aida_utility_Query::normalizeTextList($value, 'watchDocTypes');
        if (isset($names['error'])) return array(null, 'Видовете документи са имена на класове, напр. email_Incomings.');
        $ids = array();
        foreach ($names as $name) {
            $id = array_search($name, $options, true);
            if ($id === false) return array(null, "Няма вид документ {$name}.");
            $ids[(int) $id] = (int) $id;
        }

        return array($ids ? keylist::fromArray($ids) : null, null);
    }


    /** Имената на класовете (email_Incomings) на наблюдаваните видове документи. */
    public static function docTypeNames($keylist)
    {
        $names = array();
        foreach (keylist::toArray($keylist ?? '') as $id) $names[] = core_Classes::getName($id);

        return $names;
    }


    /** Имената на уменията на задачата, в текущите им версии */
    public static function skillNames($skills)
    {
        return ai_DialogExtras::getSkillNames($skills);
    }


    /** Броят документи в опашката по състояния; null, ако задачата не е за нови документи */
    public static function getQueueCounts($rec)
    {
        return ai_utility_ScheduledDocuments::usesQueue($rec) && !empty($rec->id) ? ai_ScheduledTaskDocuments::counts($rec->id) : null;
    }


    /** Активните часове и дни като текст */
    public static function describeWindow($rec)
    {
        return ai_utility_Schedule::describeWindow($rec);
    }


    /** Следенето на документ в задачата */
    public static function setWatching($taskId, $containerId, $watching, $expiresOn = null)
    {
        return ai_ScheduledTaskWatches::setWatching($taskId, $containerId, $watching, $expiresOn);
    }


    /** Резултатите по документите от партидата на изпълняваната сесия */
    public static function markDocuments($task, $sessionId, $items)
    {
        expect($lock = self::lock('documents:' . $task->id, 5), 'Another outcome is being recorded. Try again.');
        try {
            return ai_utility_ScheduledDocuments::mark($task, (object) array('id' => $sessionId), $items);
        } finally {
            self::unlock($lock);
        }
    }


    /** Задачата следи документи по филтър, а не само промени в папки. */
    public static function hasDocumentFilter($rec)
    {
        return ($rec->watchScope ?? 'all') === 'watched' || ($rec->watchThreadStart ?? 'no') === 'yes' || !empty($rec->watchDocTypes) || trim((string) ($rec->watchSearch ?? '')) !== '' || !empty($rec->watchAuthor) || !empty($rec->watchStates) || !empty($rec->watchTags);
    }


    /**
     * Авторът на наблюдаваните документи като id
     *
     * @param mixed $value - id от формата или ник от инструмента
     *
     * @return array - array(id|null, грешка|null)
     */
    public static function parseWatchAuthor($value)
    {
        if (is_string($value)) $value = trim($value);
        if ($value === null || $value === '' || $value === 0 || $value === '0') return array(null, null);
        // Формата подава id (системният потребител е -1); ник от цифри не се очаква
        if (is_string($value) && preg_match('/^-?\d+$/', $value)) $value = (int) $value;
        $id = aida_utility_UserNicks::resolveFilter($value, 'watchAuthor');
        if (is_array($id)) return array(null, is_string($value) ? "Няма потребител с ник {$value}." : 'Невалиден автор.');

        return array($id, null);
    }


    /**
     * Таговете на наблюдаваните документи като keylist
     *
     * @param mixed $value - keylist от формата или имена/id на тагове от инструмента
     *
     * @return array - array(keylist|null, грешка|null)
     */
    public static function parseWatchTags($value)
    {
        $value = is_string($value) ? trim($value) : $value;
        if ($value === null || $value === '' || $value === array()) return array(null, null);
        $items = (is_string($value) && keylist::isKeylist($value)) ? keylist::toArray($value) : aida_utility_Query::normalizeTextList($value, 'watchTags');
        if (isset($items['error'])) return array(null, 'Таговете са имена.');
        $ids = array();
        foreach ($items as $item) {
            $tag = tags_Tags::fetch(ctype_digit((string) $item) ? (int) $item : array("#name = '[#1#]'", $item));
            if (!$tag || ($tag->state ?? '') === 'closed') return array(null, "Няма активен таг {$item}.");
            $ids[(int) $tag->id] = (int) $tag->id;
        }

        return array(keylist::fromArray($ids), null);
    }


    /** Таговете за филтъра на документите: id => common/personal */
    public static function tagFilter($keylist)
    {
        $ids = keylist::toArray($keylist ?? '');
        if (!$ids) return null;
        $res = array();
        $query = tags_Tags::getQuery();
        $query->in('id', $ids);
        $query->show('id,type');
        while ($tag = $query->fetch()) $res[(int) $tag->id] = $tag->type ?? 'common';

        return $res ?: null;
    }


    /** Имената на таговете от keylist */
    public static function tagNames($keylist)
    {
        $res = array();
        foreach (keylist::toArray($keylist ?? '') as $id) {
            if ($name = tags_Tags::fetchField((int) $id, 'name')) $res[] = $name;
        }

        return $res;
    }


    /**
     * Допълнителните роли като keylist: модули (напр. courier), само за задача на администратор
     *
     * @param mixed $value   - keylist от формата или имена на роли от инструмента
     * @param int   $ownerId
     *
     * @return array - array(keylist|null, грешка|null)
     */
    public static function parseExtraRoles($value, $ownerId)
    {
        $value = is_string($value) ? trim($value) : $value;
        if ($value === null || $value === '' || $value === array()) return array(null, null);
        if (!core_Users::haveRole('admin', $ownerId)) return array(null, 'Допълнителни роли има само задача на администратор.');
        $items = (is_string($value) && keylist::isKeylist($value)) ? keylist::toArray($value) : aida_utility_Query::normalizeTextList($value, 'extraRoles');
        if (isset($items['error'])) return array(null, 'Ролите са имена, напр. courier.');
        $ids = array();
        foreach ($items as $item) {
            $role = core_Roles::fetch(ctype_digit((string) $item) ? (int) $item : array("#role = '[#1#]'", $item));
            if (!$role || ($role->type ?? '') !== 'job' || ($role->state ?? '') === 'closed') return array(null, "Няма роля-модул {$item}.");
            $ids[(int) $role->id] = (int) $role->id;
        }

        return array(keylist::fromArray($ids), null);
    }


    /**
     * Колегите, от чието име задачата може да създава документи, като keylist; само за задача на администратор
     *
     * @param mixed $value   - keylist от формата или ник-ове от инструмента
     * @param int   $ownerId
     *
     * @return array - array(keylist|null, грешка|null)
     */
    public static function parseDocAuthors($value, $ownerId)
    {
        $value = is_string($value) ? trim($value) : $value;
        if ($value === null || $value === '' || $value === array()) return array(null, null);
        if (!core_Users::haveRole('admin', $ownerId)) return array(null, 'Документи от името на колеги създава само задача на администратор.');
        $items = (is_string($value) && keylist::isKeylist($value)) ? keylist::toArray($value) : aida_utility_Query::normalizeTextList($value, 'docAuthors');
        if (isset($items['error'])) return array(null, 'Колегите са ник-ове.');
        $ids = array();
        foreach ($items as $item) {
            $id = ctype_digit((string) $item) ? (int) $item : aida_utility_UserNicks::resolveFilter($item, 'docAuthors');
            // Собственикът е авторът по подразбиране
            if ($id === (int) $ownerId) continue;
            $user = (is_int($id) && $id > 0) ? core_Users::fetch($id) : null;
            if (!$user || ($user->state ?? '') !== 'active' || !core_Users::haveRole('officer', $id) || (int) $id === (int) ai_DialogExtras::getAidaId()) {

                return array(null, "Няма активен служител {$item} с ранг officer или по-висок.");
            }
            $ids[$id] = $id;
        }

        return array($ids ? keylist::fromArray($ids) : null, null);
    }


    /**
     * Разрешенията като set в реда на PERMISSIONS
     *
     * @param mixed $value - „comments,send“ от формата или масив от инструмента
     *
     * @return array - array(set|null, грешка|null)
     */
    public static function parsePermissions($value)
    {
        $items = is_array($value) ? $value : explode(',', (string) ($value ?? ''));
        $items = array_filter(array_map(function ($item) { return is_string($item) ? trim($item) : $item; }, $items), function ($item) { return $item !== ''; });
        foreach ($items as $item) {
            if (!is_string($item) || !isset(self::PERMISSIONS[$item])) return array(null, 'Невалидно разрешение.');
        }
        $keys = array_keys(array_intersect_key(self::PERMISSIONS, array_flip($items)));

        return array($keys ? implode(',', $keys) : null, null);
    }


    /** Имената на допълнителните роли от keylist. */
    public static function roleNames($keylist)
    {
        $names = array();
        foreach (keylist::toArray($keylist ?? '') as $id) $names[] = core_Roles::fetchField((int) $id, 'role');

        return array_values(array_filter($names));
    }


    /** Ник-овете на колегите от keylist: [id => ник]. */
    public static function authorNicks($keylist)
    {
        $nicks = array();
        foreach (keylist::toArray($keylist ?? '') as $id) $nicks[(int) $id] = core_Users::getNick((int) $id);

        return array_filter($nicks);
    }


    /** Shared by the web form and confirmed tool calls. Ownership never comes from input. */
    public static function prepare($input, $old = null, $now = null)
    {
        if (($old->state ?? null) === 'rejected') {
            return array($old, array('title' => 'Първо възстановете задачата от кошчето.'));
        }
        $now = $now ?? dt::now();
        $rec = $old ? clone $old : (object) array('ownerId' => core_Users::getCurrent(), 'state' => 'active', 'revision' => 0,
            'runsCount' => 0, 'consecutiveFailures' => 0, 'timezone' => date_default_timezone_get());
        foreach (self::editableFields() as $field) if (property_exists($input, $field)) $rec->{$field} = $input->{$field};
        $rec->title = trim((string) ($rec->title ?? ''));
        $rec->instructions = trim((string) ($rec->instructions ?? ''));
        list($rec->skills, $skillsError) = ai_DialogExtras::parseSkills($rec->skills ?? null);
        list($rec->extraRoles, $rolesError) = self::parseExtraRoles($rec->extraRoles ?? null, $rec->ownerId ?? null);
        list($rec->docAuthors, $authorsError) = self::parseDocAuthors($rec->docAuthors ?? null, $rec->ownerId ?? null);
        list($rec->permissions, $permissionsError) = self::parsePermissions($rec->permissions ?? null);
        // Иначе администратор би отворил за себе си сесиите на чужд ceo
        if ($old && (int) ($old->ownerId ?? 0) !== (int) core_Users::getCurrent()) $rec->sessionAccess = $old->sessionAccess ?? 'default';
        $rec->sessionAccess = $rec->sessionAccess ?? 'default';
        // Активните часове и дни ограничават само периодичното изпълнение.
        foreach (array('activeFrom','activeTo') as $field) {
            $rec->{$field} = ($rec->scheduleType ?? '') === 'interval' && trim((string) ($rec->{$field} ?? '')) !== '' ? trim((string) $rec->{$field}) : null;
        }
        $days = ($rec->scheduleType ?? '') === 'interval' ? ai_utility_Schedule::normalizeWeekdays($rec->activeWeekdays ?? null) : null;
        if ($days !== false) $rec->activeWeekdays = $days;
        if (($rec->scheduleType ?? '') !== 'monthly') $rec->monthDay = null;
        // Наблюдението на папки е условие за повтарящо се разписание; еднократното го изчиства.
        $watchErrors = array();
        $rec->watchScope = $rec->watchScope ?? 'all';
        // Формата подава yes/no, инструментът - true/false
        $threadStart = $rec->watchThreadStart ?? null;
        if (!in_array($threadStart, array(null, '', true, false, 'yes', 'no'), true)) $watchErrors['watchThreadStart'] = 'Невалидно условие за нишките.';
        $rec->watchThreadStart = ($threadStart === true || $threadStart === 'yes') ? 'yes' : 'no';
        if (($rec->scheduleType ?? '') === 'once') {
            $rec->watchFolders = $rec->watchDocTypes = $rec->watchSearch = $rec->watchAuthor = $rec->watchStates = $rec->watchTags = null;
            $rec->watchScope = 'all';
            $rec->watchThreadStart = 'no';
        } else {
            list($rec->watchFolders, $watchErrors['watchFolders']) = self::parseWatchFolders($rec->watchFolders ?? null, $rec->ownerId ?? null);
            list($rec->watchDocTypes, $watchErrors['watchDocTypes']) = self::parseWatchDocTypes($rec->watchDocTypes ?? null);
            list($rec->watchAuthor, $watchErrors['watchAuthor']) = self::parseWatchAuthor($rec->watchAuthor ?? null);
            $search = $rec->watchSearch ?? null;
            $rec->watchSearch = is_string($search) && trim($search) !== '' ? trim($search) : null;
            if (($search !== null && !is_string($search)) || mb_strlen((string) $rec->watchSearch) > 255) {
                $watchErrors['watchSearch'] = 'Ключовите думи са текст до 255 знака.';
            }
            $states = aida_utility_Query::normalizeState($rec->watchStates ?? null, doc_DocumentPlg::$stateArr, true);
            $watchErrors['watchStates'] = $states['error'] ?? null;
            $rec->watchStates = !empty($states['state']) ? implode(',', $states['state']) : null;
            list($rec->watchTags, $watchErrors['watchTags']) = self::parseWatchTags($rec->watchTags ?? null);
        }
        if (!in_array($rec->watchScope, array('all', 'watched'), true)) $watchErrors['watchScope'] = 'Невалиден обхват на документите.';
        $watching = !empty($rec->watchFolders) || self::hasDocumentFilter($rec);
        // Наблюдението започва от записа; при изчистване курсорът отпада.
        $rec->watchSince = $watching ? ($rec->watchSince ?? $now) : null;
        $rec->watchMode = $rec->watchMode ?? 'changes';
        if (($rec->scheduleType ?? '') === 'once') $rec->watchMode = 'changes';
        if (!in_array($rec->watchMode, array('changes', 'new', 'activated'), true)) {
            $watchErrors['watchMode'] = 'Невалиден режим на обработка.';
        } elseif (ai_utility_ScheduledDocuments::usesQueue($rec) && empty($rec->watchDocTypes)) {
            $watchErrors['watchDocTypes'] = 'Изберете видове документи за обработка.';
        } elseif ($rec->watchMode === 'activated') {
            foreach (self::docTypeNames($rec->watchDocTypes ?? null) as $className) {
                if (!$className || !cls::get($className)->getField('activatedOn', false)) {
                    $watchErrors['watchDocTypes'] = 'Изберете видове документи с дата на активиране.';
                    break;
                }
            }
        }
        if ($rec->watchMode !== ($old->watchMode ?? 'changes')) {
            $rec->watchSince = $watching ? $now : null;
        }
        $minInterval = (int) ai_DialogEngine::getConfig('TASK_MIN_INTERVAL', 15);
        if ($watching) $minInterval = min($minInterval, self::WATCH_MIN_INTERVAL);
        $errors = ai_utility_Schedule::validate($rec, $minInterval) + array_filter($watchErrors);
        if ($rec->title === '' || mb_strlen($rec->title) > 160) $errors['title'] = 'Заглавието трябва да е от 1 до 160 знака.';
        if ($rec->instructions === '' || mb_strlen($rec->instructions) > 30000) $errors['instructions'] = 'Инструкциите трябва да са от 1 до 30000 знака.';
        if ($skillsError) $errors['skills'] = $skillsError;
        if ($rolesError) $errors['extraRoles'] = $rolesError;
        if ($authorsError) $errors['docAuthors'] = $authorsError;
        if ($permissionsError) $errors['permissions'] = $permissionsError;
        if (!in_array($rec->sessionAccess, array('default', 'editors'), true)) $errors['sessionAccess'] = 'Невалиден достъп до сесиите.';
        $rec->reasoningLevel = (string) ($rec->reasoningLevel ?? '');
        if ($rec->reasoningLevel !== '' && !isset(self::REASONING_LEVELS[$rec->reasoningLevel])) $errors['reasoningLevel'] = 'Невалидно усилие.';
        if ($rec->scheduleType === 'once' && !isset($errors['runAt']) && $rec->runAt <= $now) $errors['runAt'] = 'Датата трябва да е в бъдещето.';
        if (!empty($rec->expiresOn) && $rec->expiresOn <= $now) $errors['expiresOn'] = 'Крайният срок трябва да е в бъдещето.';
        if (!$errors) {
            $rec->nextRunOn = ai_utility_Schedule::next($rec, $now);
            if (!$rec->nextRunOn) $errors['expiresOn'] = 'Няма изпълнение преди крайния срок.';
        }

        return array($rec, $errors);
    }


    public static function writeTask($input, $id = null, $creationKey = null, $sourceSessionId = null, $state = null)
    {
        expect($lock = self::lock('schedules', 5), 'Разписанията се обновяват. Опитайте отново.');
        try {
            $userId = core_Users::getCurrent();
            expect(self::eligible($userId), 'Нямате достъп до задачи по разписание.');
            if ($creationKey && ($duplicate = self::fetch(array("#creationKey = '[#1#]'", $creationKey), '*', false))) {
                expect(self::canManage($duplicate, $userId));
                return $duplicate;
            }
            $old = $id ? self::fetch($id, '*', false) : null;
            expect(!$id || ($old && self::canManage($old, $userId)), 'Нямате достъп до задачата.');
            // Текущото изпълнение продължава със записаните си промпт и разрешения; промяната важи за следващите.
            if ($old) {
                expect(isset($input->revision) && (int) $input->revision === (int) $old->revision, 'Задачата е променена. Заредете я отново.');
            }
            if (!empty($input->_scheduleEdit)) {
                $input = clone $input;
                cls::get(__CLASS__)->invoke('BeforePrepareClientInput', array(&$input, $old, $userId));
            }
            list($rec, $errors) = self::prepare($input, $old);
            expect(!$errors, implode(' ', $errors));
            $rec->revision = (int) $rec->revision + 1;
            if (!$old) {
                $rec->creationKey = $creationKey;
                $rec->sourceSessionId = $sourceSessionId;
                $rec->createdBy = $userId;
            }
            $rec->state = self::normalizeState($rec->state);
            if ($rec->state === 'closed' || (!$old && $state === 'stopped')) $rec->state = 'stopped';
            self::save($rec);
            // Наблюдението започва отначало: чакащите от предишния режим не се обработват.
            if ($old && ($old->watchMode ?? 'changes') !== ($rec->watchMode ?? 'changes')) {
                ai_utility_ScheduledDocuments::skipPending($rec->id, 'Режимът на наблюдение е променен.');
            }
            self::logWrite($old ? 'Редактиране на задача' : 'Създаване на задача', $rec->id);

            return $rec;
        } finally {
            self::unlock($lock);
        }
    }


    public static function setPaused($id, $paused)
    {
        expect($lock = self::lock('schedules', 5), 'Разписанията се обновяват.');
        try {
            $rec = self::fetch($id, '*', false);
            expect($rec && self::canManage($rec, core_Users::getCurrent()), 'Нямате достъп до задачата.');
            $rec->state = self::normalizeState($rec->state);
            expect($rec->state !== 'closed', 'Затворената задача трябва първо да бъде редактирана.');
            expect($rec->state !== 'rejected', 'Първо възстановете задачата от кошчето.');
            if (!$paused) {
                expect(self::eligible($rec->ownerId), 'Собственикът няма право за автоматично изпълнение.');
                expect(empty($rec->maxRuns) || $rec->runsCount < $rec->maxRuns, 'Достигнат е броят изпълнения.');
                $rec->nextRunOn = ai_utility_Schedule::next($rec, dt::now());
                expect($rec->nextRunOn, 'Няма бъдещо изпълнение. Редактирайте разписанието.');
                $rec->consecutiveFailures = 0;
            }
            $rec->state = $paused ? 'stopped' : 'active';
            $rec->pauseReason = null;
            self::save($rec, 'state,nextRunOn,pauseReason,consecutiveFailures,modifiedOn,modifiedBy');
            self::logWrite($paused ? 'Пауза на задача' : 'Пускане на задача', $id);

            return $rec;
        } finally {
            self::unlock($lock);
        }
    }


    /** Serialize the bin plugin's read and write with cron, edits and pause/resume. */
    public function __call($method, $args)
    {
        $action = strtolower($method);
        if ($action !== 'reject' && $action !== 'restore') return parent::__call($method, $args);

        expect($lock = self::lock('schedules', 5), 'Разписанията се обновяват. Опитайте отново.');
        try {
            $rec = self::fetchRec($args[0], '*', false);
            if (!$rec) return false;
            return parent::__call($method, array($rec));
        } finally {
            self::unlock($lock);
        }
    }


    protected static function on_AfterPrepareEditForm($mvc, &$res, $data)
    {
        $form = $data->form;
        $form->setDefault('scheduleType', 'once');
        $form->setDefault('timezone', date_default_timezone_get());
        $form->setDefault('watchMode', 'changes');
        $form->setDefault('watchScope', 'all');
        $form->setDefault('watchThreadStart', 'no');
        $form->setField('revision', 'input=hidden');
        $form->FLD('submitKey', 'varchar(64)', 'input=hidden,silent');
        $form->setDefault('submitKey', bin2hex(random_bytes(16)));
        $form->info = (new ET(tr('Задачата се изпълнява с правата на своя създател. Пауза спира бъдещите стартирания; текущото изпълнение може да се спре от сесията. Дата и час са в часовата зона на инсталацията; часът на повтарящите се разписания и активните часове са в избраната зона. При наблюдение интервалът може да е от [#MIN_INTERVAL#] минути. По подразбиране се следят промени след последното успешно изпълнение. Режимът "Само новопостъпили документи" подава новите документи по реда на постъпване, до [#BATCH_SIZE#] на изпълнение; документ от неуспешно изпълнение се предлага отново, до [#ATTEMPTS#] опита общо, а обработеният - никога. Режимът "Само активирани документи" използва същата опашка по датата на първото активиране, включително за по-стари чернови; редакция или оттегляне и възстановяване не го задействат повторно. Проверката е по разписанието. Филтрите ограничават наблюдаваните документи, а без избрани папки се проверяват всички достъпни.')))->placeArray(array('MIN_INTERVAL' => self::WATCH_MIN_INTERVAL, 'BATCH_SIZE' => 100, 'ATTEMPTS' => ai_ScheduledTaskDocuments::MAX_ATTEMPTS));
        if ($problem = ai_TaskEngine::getProblem()) $form->info->prepend('<b>' . tr($problem) . '</b><br>');
        // Предлагат се най-новите активни версии; записаната стара версия се показва като най-новата
        $skills = ai_DialogExtras::getSkillOptions($form->rec->skills ?? null);
        if ($skills['options']) {
            $form->setSuggestions('skills', $skills['options']);
            if ($skills['value']) $form->rec->skills = $skills['value'];
        } else {
            $form->setField('skills', 'input=none');
        }
        // Папките се въвеждат с хендлъри; prepare() ги превръща в keylist.
        $form->setFieldType('watchFolders', 'varchar(1000)');
        if (preg_match('/^\|[0-9|]*\|$/D', (string) ($form->rec->watchFolders ?? ''))) {
            $form->rec->watchFolders = implode(', ', self::folderHandles($form->rec->watchFolders));
        }
        // Системният потребител не е запис в core_Users, а от него са напр. онлайн поръчките
        $form->getFieldType('watchAuthor')->options = cls::get('core_Users')->makeArray4select('nick')
            + array(core_Users::SYSTEM_USER => core_Users::getNick(core_Users::SYSTEM_USER));
        // Допълнителните права се дават само от администратор; ролите са само модули
        if (core_Users::haveRole('admin')) {
            $form->setSuggestions('extraRoles', cls::get('core_Roles')->makeArray4select('role', "#type = 'job' AND #state != 'closed'"));
        } else {
            $form->setField('extraRoles', 'input=none');
            $form->setField('docAuthors', 'input=none');
        }
        if (!empty($form->rec->id) && (int) ($form->rec->ownerId ?? 0) !== (int) core_Users::getCurrent()) $form->setField('sessionAccess', 'input=none');
        $type = $form->rec->scheduleType ?? 'once';
        if ($type === 'workdays') $form->setField('timeOfDay', 'hint=ЧЧ:ММ; работните дни са по общия календар на bgERP без лични отпуски и болнични');
        $recurring = array('interval','daily','weekly','workdays','monthly');
        foreach (array('runAt' => array('once'), 'intervalMinutes' => array('interval'), 'activeFrom' => array('interval'), 'activeTo' => array('interval'), 'activeWeekdays' => array('interval'),'timeOfDay' => array('daily','weekly','workdays','monthly'), 'weekday' => array('weekly'), 'monthDay' => array('monthly'), 'watchFolders' => $recurring,
            'watchDocTypes' => $recurring, 'watchMode' => $recurring, 'watchScope' => $recurring, 'watchThreadStart' => $recurring, 'watchSearch' => $recurring, 'watchAuthor' => $recurring, 'watchStates' => $recurring, 'watchTags' => $recurring) as $field => $types) {
            if (!in_array($type, $types, true)) $form->setField($field, 'input=none');
        }
        $mvc->invoke('AfterPrepareClientForm', array($form));
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) return;
        $old = !empty($form->rec->id) ? self::fetch($form->rec->id, '*', false) : null;
        $mvc->invoke('BeforePrepareClientInput', array(&$form->rec, $old, core_Users::getCurrent()));
        list($rec, $errors) = self::prepare($form->rec, $old);
        foreach ($errors as $field => $message) $form->setError($field, $message);
        $form->rec->_scheduleEdit = true;
    }


    public function save_(&$rec, $fields = null, $mode = null)
    {
        // plg_State2 must not write its earlier snapshot after setPaused releases the lock.
        if (!empty($rec->_manualStateChange)) {
            $rec = self::setPaused($rec->id ?? null, ($rec->state ?? null) === 'stopped');
            return $rec->id;
        }
        if (empty($rec->_scheduleEdit)) return parent::save_($rec, $fields, $mode);
        $key = hash('sha256', 'form:' . core_Users::getCurrent() . ':' . ($rec->submitKey ?? ''));
        $rec = self::writeTask($rec, $rec->id ?? null, empty($rec->id) ? $key : null);
        return $rec->id;
    }


    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        if (!core_Users::haveRole('admin')) $data->query->where(array('#ownerId = [#1#]', core_Users::getCurrent()));
        $data->query->orderBy('id', 'DESC');
    }


    protected static function on_AfterPrepareListToolbar($mvc, &$data)
    {
        $toolbar = $data->toolbar ?? null;
        if ($toolbar && $mvc->haveRightFor('export')) {
            $url = array($mvc, 'export');
            if (Request::get('Rejected', 'int')) $url['Rejected'] = 1;
            $toolbar->addBtn('Експорт (JSON)', $url,
                'ef_icon=img/16/download.png,title=Сваляне на всички достъпни задачи с пълните инструкции и последния резултат');
        }
        if ($toolbar && $mvc->haveRightFor('import')) {
            $toolbar->addBtn('Импорт (JSON)', array($mvc, 'import', 'ret_url' => true),
                'ef_icon=img/16/import.png,title=Създаване на задачи от файл на "Експорт (JSON)"');
        }
    }


    public static function getVisibleOptions($userId = null)
    {
        $userId = $userId ?? core_Users::getCurrent();
        if (!self::eligible($userId)) return array('' => '');
        $query = self::getQuery();
        if (!core_Users::haveRole('admin', $userId)) $query->where(array('#ownerId = [#1#]', $userId));
        $query->show('id,title');
        $options = array('' => '');
        while ($rec = $query->fetch()) $options[$rec->id] = $rec->title;
        return $options;
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (($rec->state ?? null) === 'rejected') unset($row->nextRunOn);
        foreach (array('instructions', 'lastResult') as $field) {
            if (isset($row->{$field})) {
                $row->{$field} = core_Type::getByName('richtext')->toVerbal((string) ($rec->{$field} ?? ''));
            }
        }
        if ($url = ai_DialogEngine::getSessionUrl($rec->lastSessionId ?? null)) $row->lastSessionId = ht::createLink('№' . $rec->lastSessionId, $url);
        if (arr::haveSection($fields, '-single')) {
            // Без филтри за документи режимът и обхватът са само стойности по подразбиране
            if (!self::hasDocumentFilter($rec) && empty($rec->watchFolders)) unset($row->watchMode, $row->watchScope, $row->watchSince);
            if (($rec->watchThreadStart ?? 'no') !== 'yes') unset($row->watchThreadStart);
            if (!empty($rec->watchTags)) $row->watchTags = tags_Tags::decorateTags($rec->watchTags);
            $from = $rec->activeFrom ?? '';
            $to = $rec->activeTo ?? '';
            if ($from !== '' || $to !== '') $row->activeHours = ($from !== '' ? $from : '00:00') . ' - ' . ($to !== '' ? $to : '24:00');
            if (!empty($rec->intervalMinutes)) $row->intervalMinutes .= ' ' . tr('мин');
            if (empty($rec->consecutiveFailures)) unset($row->consecutiveFailures);
            if (($rec->state ?? null) === 'active') unset($row->pauseReason);
        }
        if (arr::haveSection($fields, '-list') && $mvc->haveRightFor('runnow', $rec)) {
            Request::setProtected(array('runKey'));
            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Пусни сега', array($mvc, 'runnow', $rec->id ?? null,
                'runKey' => bin2hex(random_bytes(16)), 'ret_url' => true),
                array('ef_icon' => 'img/16/control_play.png', 'title' => 'Ръчно стартиране по същия ред като Cron',
                    'warning' => 'Наистина ли желаете задачата да бъде изпълнена сега?'));
        }
        $mvc->invoke('AfterPrepareClientRow', array(&$row, $rec));
    }


    protected static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        if ($mvc->haveRightFor('runnow', $data->rec)) {
            Request::setProtected(array('runKey'));
            $data->toolbar->addBtn('Пусни сега', array($mvc, 'runnow', $data->rec->id,
                'runKey' => bin2hex(random_bytes(16)), 'ret_url' => true),
                'ef_icon=img/16/control_play.png,title=Ръчно стартиране по същия ред като Cron');
        }
        $toolbar = $data->toolbar ?? null;
        $rec = $data->rec ?? null;
        if ($toolbar && $rec && ($url = ai_TaskEngine::getRunsUrl($rec->id ?? null))) {
            $toolbar->addBtn('Изпълнения', $url);
        }
        if ($toolbar && $rec && $mvc->haveRightFor('export', $rec)) {
            $toolbar->addBtn('Експорт (JSON)', array($mvc, 'export', $rec->id ?? null),
                'ef_icon=img/16/download.png,title=Сваляне на задачата с пълните инструкции и последния резултат');
        }
    }


    public function act_Export()
    {
        $id = Request::get('id', 'int');
        $content = $this->buildExport($id);
        $filename = 'ai_scheduled_tasks' . ($id ? '_' . (int) $id : '') . '_' . date('Ymd_His') . '.json';

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        echo $content;
        // Flush before shutdown so core_App does not replace the download with "OK".
        flush();
        core_App::shutdown(false);
    }


    /** Export the same task settings as the scheduling tools, with diagnostic metadata. */
    protected function buildExport($id = null)
    {
        $this->requireRightFor('export');
        $query = self::getQuery();
        if ($id !== null) {
            expect($id > 0 && ($rec = self::fetch($id)), 'Липсваща задача по разписание');
            $this->requireRightFor('export', $rec);
            $query->where(array('#id = [#1#]', $id));
        } else {
            $query->where(Request::get('Rejected', 'int') ? "#state = 'rejected'" : "#state != 'rejected'");
        }
        if (!core_Users::haveRole('admin')) $query->where(array('#ownerId = [#1#]', core_Users::getCurrent()));
        $query->orderBy('id', 'DESC');
        $tasks = array();
        while ($rec = $query->fetch()) {
            if (!$this->haveRightFor('export', $rec)) continue;
            $task = aida_utility_ScheduledTasks::describe(__CLASS__, $rec);
            $task['ownerId'] = (int) ($rec->ownerId ?? 0);
            $task['owner'] = core_Users::getNick($task['ownerId']);
            foreach (array('createdOn', 'modifiedOn', 'lastRunOn', 'consecutiveFailures', 'sourceSessionId', 'lastAccountedSessionId') as $field) {
                $task[$field] = $rec->{$field} ?? null;
            }
            $tasks[] = $task;
        }

        return json_encode(array('format' => self::EXPORT_FORMAT, 'version' => 1,
            'exportedOn' => dt::now(), 'serverTimezone' => date_default_timezone_get(),
            'source' => toUrl(array(__CLASS__, 'list'), 'absolute'),
            'count' => count($tasks), 'tasks' => $tasks),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }


    public function act_Import()
    {
        $this->requireRightFor('import');
        $form = cls::get('core_Form');
        $form->title = 'Импорт на задачи по разписание';
        $form->info = tr('Изберете файл от "Експорт (JSON)". С "Проверка" можете да проверите файла без запис. Задача, експортирана от тази система, която можете да управлявате, се обновява, ако не е променяна след експорта. Останалите се създават като нови с вас като собственик и остават спрени, докато не ги пуснете. Ако някоя задача е невалидна, не се записва нищо.');
        $form->FNC('file', 'fileman_FileType(bucket=aiDialogs)', 'caption=Файл,input,mandatory');
        $form->FNC('submitKey', 'varchar(64)', 'input=hidden');
        $form->input();
        $form->setDefault('submitKey', bin2hex(random_bytes(16)));
        if ($form->isSubmitted()) {
            $content = fileman_Files::getContent($form->rec->file ?? '');
            $apply = ($form->cmd ?? null) !== 'check';
            $res = self::importTasks(is_string($content) ? $content : '', $apply, $form->rec->submitKey ?? null);
            // Текстовете са от файла: без HTML и без знаци за превод
            $escape = function ($text) { return str_replace('|', '&#124;', core_Type::escape($text)); };
            $titles = function ($list) use ($escape) { return $escape(implode(', ', array_map(function ($title) { return '„' . $title . '“'; }, $list))); };
            $written = array_merge($res['ids'], $res['updatedIds']);
            if ($res['problems']) {
                $done = $written ? 'Записани преди грешката|*: ' . count($written) . '<br>' : 'Нищо не е записано|*:<br>';
                $form->setError('file', $done . implode('<br>', array_map($escape, $res['problems'])));
            } else {
                $lines = array();
                foreach (array('titles' => $apply ? 'Създадени спрени - пуснете ги след преглед' : 'Ще бъдат създадени спрени',
                    'updated' => $apply ? 'Обновени' : 'Ще бъдат обновени', 'unchanged' => 'Без промени') as $key => $caption) {
                    if ($res[$key]) $lines[] = tr($caption) . ': ' . $titles($res[$key]);
                }
                if ($apply) {
                    $url = count($written) === 1 ? array($this, 'single', $written[0]) : array($this, 'list');

                    return new Redirect($url, '|*' . implode('<br>', $lines));
                }
                $form->info = new ET(tr('Проверката е успешна.') . '<br>[#1#]', implode('<br>', $lines));
            }
        }
        $form->toolbar->addSbBtn('Проверка', 'check', 'ef_icon=img/16/magnifier.png,title=Проверка на файла без запис');
        $form->toolbar->addSbBtn('Импорт', 'save', 'ef_icon=img/16/import.png,title=Създаване на задачите');
        $form->toolbar->addBtn('Отказ', getRetUrl() ?: array($this, 'list'), 'ef_icon=img/16/close-red.png,title=Прекратяване на действията');

        return $this->renderWrapping($form->renderHtml());
    }


    /**
     * Създава или обновява задачите от файл на „Експорт (JSON)“ или само го проверява
     *
     * Взимат се само настройките. Задача от експорт на същата система, която текущият потребител
     * управлява, се обновява, ако версията ѝ е като във файла; другите стават нови спрени задачи
     * на текущия потребител. Всички се проверяват преди записа, затова при проблем не се записва нищо.
     *
     * @param string      $content - съдържанието на файла
     * @param bool        $apply   - false: само проверка
     * @param string|null $key     - ключ на подаването на формата срещу двоен запис
     *
     * @return array - titles и ids на новите, updated и updatedIds на обновените, unchanged, problems
     */
    public static function importTasks($content, $apply, $key = null)
    {
        $res = array('titles' => array(), 'ids' => array(), 'updated' => array(), 'updatedIds' => array(), 'unchanged' => array(), 'problems' => array());
        $userId = core_Users::getCurrent();
        if (!self::eligible($userId)) {
            $res['problems'][] = tr('Нямате достъп до задачи по разписание.');

            return $res;
        }
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', (string) $content), true);
        if (!is_array($data) || ($data['format'] ?? null) !== self::EXPORT_FORMAT || !is_array($data['tasks'] ?? null)) {
            $res['problems'][] = tr('Файлът не е експорт на задачи по разписание.');
        } elseif ((int) ($data['version'] ?? 0) !== 1) {
            $res['problems'][] = tr('Неподдържана версия на файла.');
        } elseif (!$data['tasks']) {
            $res['problems'][] = tr('Във файла няма задачи.');
        }
        if ($res['problems']) return $res;
        // Номерата на задачите важат само в системата на експорта
        $sameSystem = ($data['source'] ?? null) === toUrl(array(__CLASS__, 'list'), 'absolute');
        // Полетата, които се подават като списък; останалите са единични стойности
        $lists = array('skills', 'activeWeekdays', 'watchFolders', 'watchDocTypes', 'watchStates', 'watchTags', 'permissions', 'extraRoles', 'docAuthors');
        $inputs = $targets = array();
        foreach (array_values($data['tasks']) as $i => $task) {
            $label = tr('Задача') . ' ' . ($i + 1);
            if (!is_array($task)) {
                $res['problems'][] = $label . ': ' . tr('невалиден запис.');
                continue;
            }
            if (is_string($task['title'] ?? null)) $label .= ' „' . trim($task['title']) . '“';
            // Номерът, собственикът и резултатите са на източника; пренасят се само настройките
            $input = (object) array_intersect_key($task, array_flip(self::editableFields()));
            foreach ((array) $input as $field => $value) {
                if (is_array($value) ? !in_array($field, $lists, true) : ($value !== null && !is_scalar($value))) {
                    $res['problems'][] = $label . ': ' . sprintf(tr('невалидна стойност на %s.'), $field);
                    continue 2;
                }
            }
            $id = self::importNumber($task['id'] ?? null);
            $old = ($sameSystem && $id) ? self::fetch($id, '*', false) : null;
            if ($old && (($old->state ?? null) === 'rejected' || !self::canManage($old, $userId))) $old = null;
            $input->_scheduleEdit = true;
            $checked = clone $input;
            cls::get(__CLASS__)->invoke('BeforePrepareClientInput', array(&$checked, $old, $userId));
            list($rec, $errors) = self::prepare($checked, $old);
            if ($errors) {
                $res['problems'][] = $label . ': ' . implode(' ', $errors);
                continue;
            }
            if ($old) {
                // Повторното подаване на вече внесен файл не е грешка
                if (!self::changesSettings($rec, $old)) {
                    $res['unchanged'][] = $rec->title;
                    continue;
                }
                $revision = self::importNumber($task['revision'] ?? null);
                if ($revision !== (int) $old->revision) {
                    $res['problems'][] = $label . ': ' . sprintf(tr('задачата е променена след експорта (версия %s, във файла %s). Експортирайте я отново.'), (int) $old->revision, $revision ?: '-');
                    continue;
                }
                $input->revision = (int) $old->revision;
                $targets[$i] = (int) $old->id;
                $res['updated'][] = $rec->title;
            } else {
                $res['titles'][] = $rec->title;
            }
            $inputs[$i] = $input;
        }
        if ($res['problems'] || !$apply) return $res;
        foreach ($inputs as $i => $input) {
            $creationKey = $key ? hash('sha256', 'import:' . $userId . ':' . $key . ':' . $i) : null;
            try {
                if (isset($targets[$i])) {
                    $res['updatedIds'][] = (int) self::writeTask($input, $targets[$i])->id;
                } else {
                    $res['ids'][] = (int) self::writeTask($input, null, $creationKey, null, 'stopped')->id;
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // MyISAM няма транзакции: създадените дотук остават и се съобщават; причината на expect() е в dump-а
                $dump = method_exists($e, 'getDump') ? (array) $e->getDump() : array();
                $res['problems'][] = tr('Задача') . ' ' . ($i + 1) . ': ' . (is_string($dump[0] ?? null) ? $dump[0] : $e->getMessage());
                break;
            }
        }

        return $res;
    }


    /** Цяло положително число от файла (и като текст, ако е редактиран на ръка); иначе 0. */
    private static function importNumber($value)
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) ? (int) $value : 0;
    }


    /** Дали подготвеният от файла запис променя някоя настройка на задачата. */
    private static function changesSettings($rec, $old)
    {
        foreach (self::editableFields() as $field) {
            if ((string) ($rec->{$field} ?? '') !== (string) ($old->{$field} ?? '')) return true;
        }

        return false;
    }


    public function act_RunNow()
    {
        Request::setProtected(array('runKey'));
        $id = Request::get('id', 'int');
        $rec = $id ? self::fetch($id) : null;
        expect($rec);
        $this->requireRightFor('runnow', $rec);
        try {
            self::runNow($id, Request::get('runKey', 'varchar'));

            return new Redirect(getRetUrl() ?: array($this, 'single', $id), '|Ръчното изпълнение е стартирано');
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $message = $e->getMessage();
            $this->invoke('AfterPrepareDisplayText', array(&$message, 'error', $rec));

            return new Redirect(getRetUrl() ?: array($this, 'single', $id), '|Ръчното изпълнение не започна|*: ' . core_Type::escape($message), 'error');
        }
    }


    /** Детайлите в цялата ширина, без общия таван от 915px за таблиците в сингъл изгледите. */
    protected static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        $tpl->appendOnce('.singleView .ai-task-details table.listTable { width: 100%; max-width: none !important; }', 'STYLES');
        // Кратките колони са колкото съдържанието, а текстовата взима останалото място
        $tpl->appendOnce('.ai-task-details td.ai-fit, .ai-task-details th.ai-fit { width: 1%; white-space: nowrap; }', 'STYLES');
    }


    /** Отварянето на задачата прочита и нейния отчет. */
    protected static function on_AfterPrepareSingle($mvc, &$res, $data)
    {
        $taskUrl = array($mvc, 'single', $data->rec->id ?? null);
        bgerp_Notifications::clear($taskUrl);
        if ($reportUrl = ai_Reports::getUrlForSource($taskUrl)) {
            $data->toolbar->addBtn('Отчет', $reportUrl, 'ef_icon=img/16/report.png');
            bgerp_Notifications::clear($reportUrl);
        }
    }


    /** Дали задачата е отворила сесиите си за потребителя - управляващ задачата. */
    public static function sessionsOpenTo($taskId, $userId)
    {
        static $tasks = array();
        $taskId = (int) $taskId;
        if (!array_key_exists($taskId, $tasks)) $tasks[$taskId] = $taskId > 0 ? self::fetch($taskId, 'id,ownerId,sessionAccess', false) : null;
        $task = $tasks[$taskId];

        return $task && ($task->sessionAccess ?? null) === 'editors' && self::canManage($task, $userId);
    }


    public function cron_RunDue()
    {
        if (ai_TaskEngine::getProblem() !== null) return;
        if (!($lock = self::lock())) return;
        try {
            $until = microtime(true) + 40;
            try {
                $snapshot = self::fetchWatchedFolders();
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Грешката се отчита при всяка засегната задача, без да спира останалите.
                reportException($e);
                $snapshot = null;
            }
            $query = self::getQuery();
            // Finish accounting for a run that started before its task was withdrawn.
            $query->in('state', array('active','stopped','paused','rejected'));
            $query->where("#state != 'rejected' OR #lastSessionId > COALESCE(#lastAccountedSessionId, 0)");
            $query->orderBy('nextRunOn', 'ASC');
            while (($rec = $query->fetch()) && microtime(true) < $until) {
                try {
                    self::processTask($rec->id, true, $snapshot);
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Throwable $e) {
                    self::recordStartFailure($rec, $e, $rec->nextRunOn);
                }
            }
        } finally {
            self::unlock($lock);
        }
    }


    /**
     * Моментът на проверката и времената на промяна на папките, наблюдавани от дължимите задачи - с една заявка
     *
     * @param array|null $ids - папките; null - тези на всички активни задачи с настъпил момент
     *
     * @return stdClass - checkedOn и folders (id => запис с id, title, last)
     */
    public static function fetchWatchedFolders($ids = null)
    {
        if ($ids === null) {
            $ids = array();
            $tasks = self::getQuery();
            $tasks->where(array("#state = 'active' AND #watchFolders != '' AND #nextRunOn <= '[#1#]'", dt::now()));
            $tasks->show('watchFolders');
            while ($task = $tasks->fetch()) $ids += keylist::toArray($task->watchFolders);
        }
        $snapshot = (object) array('checkedOn' => dt::now(), 'ids' => $ids, 'folders' => array());
        if (!$ids) return $snapshot;
        $query = doc_Folders::getQuery();
        ai_DialogExtras::restrictQuery($query);
        $query->in('id', array_values($ids));
        $query->show('id,title,last');
        while ($folder = $query->fetch()) $snapshot->folders[$folder->id] = $folder;

        return $snapshot;
    }


    /**
     * Промените след watchSince, заради които задачата се стартира
     *
     * Само с папки - променените наблюдавани папки. С филтър за документи - документите по
     * него, променени между watchSince и проверката; папките, ако са зададени, стесняват
     * търсенето. Промените на собственика по време на последното успешно изпълнение са от
     * самото изпълнение (то започва от watchSince и завършва в lastSuccessOn) и не стартират ново;
     * също и записите му от името на колега.
     *
     * @return stdClass|null - since, until, watched (ids), changed (id => папка), documents
     *                       (записи от doc_Containers; null без филтър) и triggered; null без наблюдение
     */
    public static function changedFolders($rec, $snapshot = null)
    {
        if (ai_utility_ScheduledDocuments::usesQueue($rec)) return ai_utility_ScheduledDocuments::selectBatch($rec);
        $watched = keylist::toArray($rec->watchFolders ?? '');
        $filter = self::hasDocumentFilter($rec);
        if (!$watched && !$filter) return null;
        // Задача, станала дължима след общата заявка, чете своите папки сама.
        if (!$snapshot || array_diff_key($watched, $snapshot->ids)) {
            $snapshot = self::fetchWatchedFolders($watched);
        }
        $since = (string) ($rec->watchSince ?? '');
        $ownUntil = (string) ($rec->lastSuccessOn ?? '');
        $changed = $own = array();
        foreach ($watched as $id) {
            $folder = $snapshot->folders[$id] ?? null;
            $last = (string) ($folder->last ?? '');
            if ($last === '' || $last <= $since) continue;
            if ($ownUntil > $since && $last <= $ownUntil) {
                $own[$id] = $folder;
            } else {
                $changed[$id] = $folder;
            }
        }
        $watch = (object) array('since' => $since, 'until' => $snapshot->checkedOn, 'watched' => $watched, 'changed' => array(), 'documents' => null,
            'taskId' => (int) ($rec->id ?? 0), 'watchScope' => $rec->watchScope ?? 'all');
        if ($filter) {
            // Непроменена папка няма нови документи - търси се само в променените.
            $candidates = array_keys($changed + $own);
            $watch->documents = !$watched || $candidates ? self::matchingDocuments($rec, $candidates, $since, $watch->until) : array();
            $watch->triggered = (bool) $watch->documents;

            return $watch;
        }
        if ($own) {
            $query = doc_Containers::getQuery();
            $query->in('folderId', array_keys($own));
            $query->where(array("#modifiedOn > '[#1#]'", $since));
            self::excludeOwnWrites($query, $rec, $since);
            $query->show('folderId');
            $query->groupBy('folderId');
            while ($container = $query->fetch()) {
                if (isset($own[$container->folderId])) $changed[$container->folderId] = $own[$container->folderId];
            }
        }
        foreach (array_keys($changed) as $id) {
            if (!doc_Folders::haveRightFor('single', (int) $id, $rec->ownerId)) unset($changed[$id]);
        }
        ksort($changed);
        $watch->changed = $changed;
        $watch->triggered = (bool) $changed;

        return $watch;
    }


    /**
     * Документите по филтъра на задачата, променени в (since, until], с достъпа на собственика
     *
     * @param array $folderIds - папките, в които се търси; празно - всички достъпни
     *
     * @return array - до WATCH_MAX_DOCUMENTS + 1 записа от doc_Containers, последно променените първи
     */
    protected static function matchingDocuments($rec, $folderIds, $since, $until)
    {
        $query = self::matchingDocumentsQuery($rec, $folderIds, $since, $until);
        $query->orderBy('modifiedOn', 'DESC');
        $query->orderBy('id', 'DESC');
        $query->limit(self::WATCH_MAX_DOCUMENTS + 1);
        $documents = array();
        while ($container = $query->fetch()) $documents[$container->id] = $container;

        return $documents;
    }


    /** Shared with paginated listing of watched documents; caller checks task access. */
    public static function matchingDocumentsQuery($rec, $folderIds, $since, $until)
    {
        $query = doc_Containers::getQuery();
        ai_DialogExtras::restrictQuery($query);
        ai_ScheduledTaskWatches::applyFilter($query, $rec, $since !== '' ? 'modifiedOn' : null);
        if ($since !== '') $query->where(array("#modifiedOn > '[#1#]'", $since));
        $query->where(array("#modifiedOn <= '[#1#]'", $until));
        self::excludeOwnWrites($query, $rec, $since);
        aida_utility_DocumentSearch::applyFilters($query, array('types' => keylist::toArray($rec->watchDocTypes ?? ''),
            'folderIds' => $folderIds, 'search' => $rec->watchSearch ?? null, 'authorId' => $rec->watchAuthor ?? null,
            'state' => !empty($rec->watchStates) ? explode(',', $rec->watchStates) : null,
            'tags' => self::tagFilter($rec->watchTags ?? null), 'threadStart' => ($rec->watchThreadStart ?? 'no') === 'yes'), (int) $rec->ownerId);
        return $query;
    }


    /**
     * Маха записите на последното успешно изпълнение: на собственика и тези от името на колега
     *
     * Документ, променен от изпълнението в (since, lastSuccessOn] и непроменян след това, не го стартира отново.
     */
    protected static function excludeOwnWrites($query, $rec, $since)
    {
        $ownUntil = (string) ($rec->lastSuccessOn ?? '');
        if ($since === '' || $ownUntil <= $since) return;
        $writers = array((int) $rec->ownerId => array()) + ai_ScheduledTaskReferences::onBehalfOf($rec->lastSessionId ?? null, $rec->ownerId);
        foreach ($writers as $userId => $containerIds) {
            // Колегата може да е променял и други документи сам - изключват се само записаните от задачата.
            $only = $containerIds ? ' OR #id NOT IN (' . implode(',', array_map('intval', $containerIds)) . ')' : '';
            $query->where(array("(#modifiedOn > '[#1#]' OR #modifiedBy != [#2#]{$only})", $ownUntil, (int) $userId));
        }
    }


    /** Runs under the short scheduler lock. No LLM work occurs in this request. */
    public static function processTask($id, $startDue = true, $snapshot = null)
    {
        $rec = self::fetch($id, '*', false);
        $rec->state = self::normalizeState($rec->state);
        $count = ai_TaskEngine::countRuns($id);
        $busy = false;
        $settled = false;
        foreach (ai_TaskEngine::getRunsAfter($id, $rec->lastAccountedSessionId ?? null) as $session) {
            if ($session->busy) {
                $busy = true;
                continue;
            }
            $run = ai_ScheduledTaskRuns::logSession($rec->id, $session);
            if (!empty($run->_reportPending)) {
                $busy = true;
                break;
            }
            ai_utility_ScheduledDocuments::settle($rec, $session, $run);
            $settled = true;
            $rec->lastAccountedSessionId = $session->id;
            // Брои се само провал след отговор на модела; заявка без отговор (мрежа, адаптер, база) не се брои.
            $counted = $session->state === 'failed' && $session->lastAnswered;
            $rec->consecutiveFailures = $session->state === 'completed' ? 0 : (int) $rec->consecutiveFailures + ($counted ? 1 : 0);
            if ($session->state === 'completed') {
                $rec->lastSuccessOn = $session->finishedOn;
                $rec->lastResult = $run->result;
                // Промените до проверката при стартирането са обработени; при неуспех остават за следващото.
                $watchedUntil = $session->watchUntil;
                if ($watchedUntil && !$session->documentBatch && !ai_utility_ScheduledDocuments::usesQueue($rec)
                    && (!empty($rec->watchFolders) || self::hasDocumentFilter($rec))) $rec->watchSince = max((string) ($rec->watchSince ?? ''), $watchedUntil);
            }
            if (($rec->scheduleType ?? null) === 'once') {
                // Старото изпълнение не приключва задача с новонасрочена дата.
                if (empty($rec->nextRunOn) || ($rec->nextRunOn ?? null) === ($session->scheduledFor ?? null)) {
                    $rec->nextRunOn = null;
                    if (($session->state ?? null) === 'completed') {
                        if (($rec->state ?? null) === 'rejected') {
                            $rec->exState = 'closed';
                        } else {
                            $rec->state = 'closed';
                        }
                    }
                    $rec->pauseReason = null;
                }
            } elseif ($session->manual
                && $session->taskRevision == $rec->revision
                && ($rec->nextRunOn ?? null) === ($session->scheduledFor ?? null)) {
                // A recovered manual claim must not let Cron repeat the same due occurrence.
                $rec->nextRunOn = ai_utility_Schedule::next($rec, dt::now(), $session->scheduledFor);
            }
            $rec->lastSessionId = $session->id;
            $rec->lastRunOn = $session->startedOn ?? $session->scheduledFor;
            self::save($rec, 'lastAccountedSessionId,consecutiveFailures,lastSuccessOn,lastResult,watchSince,state,exState,pauseReason,lastSessionId,lastRunOn,nextRunOn');
            if ($session->state === 'failed' && $rec->consecutiveFailures === ($counted ? 1 : 0) && $rec->state === 'active') {
                self::notifyOwner($rec, 'Изпълнение №' . (int) ($run->id ?? 0) . ' завърши с грешка. Вижте полето „Резултат“.', 'warning', $run->id ?? null);
            }
            if ($counted) self::pauseAfterFailures($rec, $run->id ?? null);
        }
        $rec->runsCount = $count;
        self::save($rec, 'runsCount');
        // Недоставеното известие не зависи от нов документ или ново изпълнение.
        if (!$settled && ($rec->state ?? null) === 'active') ai_utility_ScheduledDocuments::notifyFailed($rec);
        if ($busy || $rec->state !== 'active') return $busy;
        if ((!empty($rec->maxRuns) && $count >= $rec->maxRuns) || (!empty($rec->expiresOn) && $rec->expiresOn < dt::now())
            || ($count && empty($rec->nextRunOn) && $rec->scheduleType !== 'once')) {
            $rec->state = 'closed';
            $rec->nextRunOn = null;
            self::save($rec, 'state,nextRunOn');
            return false;
        }
        if (!$startDue) return false;
        // Копие на работещата база не стартира задачите само; ръчното стартиране остава за тестове
        if (defined('DEV_SERVER') && DEV_SERVER === true) return false;
        if (empty($rec->nextRunOn) || $rec->nextRunOn > dt::now()) return;
        expect(self::eligible($rec->ownerId), 'Собственикът е неактивен или няма необходимите права.');
        $watch = self::changedFolders($rec, $snapshot);
        if ($watch && !$watch->triggered) {
            // Без промени моментът се подминава - не е изпълнение и не се брои.
            $rec->nextRunOn = ai_utility_Schedule::next($rec, dt::now(), $rec->nextRunOn);
            self::save($rec, 'nextRunOn,watchSince');

            return false;
        }
        if (!ai_TaskEngine::hasCapacity()) return;
        self::launch($rec, null, null, true, $watch);
    }


    /** A manual start uses the same launch path without skipping a future occurrence. */
    public static function runNow($id, $runKey)
    {
        $lock = null;
        $taskForLog = null;
        try {
            if (!is_string($runKey) || !preg_match('/^[a-f0-9]{32}$/D', $runKey)) {
                error('Невалидно ръчно стартиране.');
            }
            if (!($lock = self::lock('schedules', 5))) {
                error('Разписанията се обработват. Опитайте отново.');
            }
            $rec = self::fetch($id, '*', false);
            if (!$rec || !self::canManage($rec, core_Users::getCurrent()) || self::normalizeState($rec->state ?? null) !== 'active') {
                error('Задачата не е активна или нямате достъп до нея.');
            }
            $taskForLog = $rec;
            if ($problem = ai_TaskEngine::getProblem()) {
                error($problem);
            }
            if ($existing = ai_TaskEngine::findRun(self::getRunKey($rec, null, $runKey))) return $existing;
            $busy = self::processTask($id, false);
            $rec = self::fetch($id, '*', false);
            if ($busy) {
                error('Предишното изпълнение още приключва.');
            }
            if (!$rec || self::normalizeState($rec->state ?? null) !== 'active') {
                error('Задачата вече не е активна.');
            }
            if (!self::eligible($rec->ownerId ?? null)) {
                error('Собственикът няма право за изпълнение.');
            }
            if (!ai_TaskEngine::hasCapacity()) {
                error('Достигнат е дневният или едновременният лимит за задачи.');
            }

            $now = dt::now();
            $due = !empty($rec->nextRunOn) && $rec->nextRunOn <= $now;

            return self::launch($rec, $due ? $rec->nextRunOn : $now, $runKey, $due);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            if ($taskForLog) {
                self::recordStartFailure($taskForLog, $e, dt::now(), true);
            } else {
                reportException($e);
            }
            throw $e;
        } finally {
            if ($lock) self::unlock($lock);
        }
    }


    /** Едно и също изпълнение не се пуска два пъти */
    protected static function getRunKey($rec, $scheduledFor, $manualKey)
    {
        return $manualKey !== null ? 'schedule-manual:' . $rec->id . ':' . $manualKey : 'schedule:' . $rec->id . ':' . $rec->revision . ':' . $scheduledFor;
    }


    /** Данните на задачата за новото изпълнение (виж ai_TaskEngine::open()) */
    protected static function getRunRequest($rec)
    {
        // Допълнителните права - само докато собственикът е администратор (виж ai_utility_TaskGrants)
        $isAdmin = core_Users::haveRole('admin', $rec->ownerId);
        $user = core_Users::fetch($rec->ownerId);

        // processTask() току-що е преброил изпълненията; lastRunOn/lastSessionId още са на предното.
        return array('taskId' => $rec->id, 'title' => $rec->title, 'instructions' => $rec->instructions, 'revision' => $rec->revision, 'userId' => $rec->ownerId,
            'values' => array('nick' => $user->nick ?? '', 'userName' => $user->names ?? '') + ai_DialogEngine::ownCompanyValues(),
            'previousRuns' => (int) ($rec->runsCount ?? 0), 'lastRunOn' => $rec->lastRunOn ?? null, 'lastSessionId' => $rec->lastSessionId ?? null,
            'lastSuccessOn' => $rec->lastSuccessOn ?? null, 'lastResult' => $rec->lastResult ?? null,
            'permissions' => $rec->permissions ?? null, 'reasoningLevel' => $rec->reasoningLevel ?? null, 'skills' => self::skillNames($rec->skills ?? null),
            'roles' => $isAdmin && !empty($rec->extraRoles) ? keylist::fromArray(core_Roles::expand($rec->extraRoles)) : null,
            'roleNames' => $isAdmin ? self::roleNames($rec->extraRoles ?? null) : array(),
            'authors' => $isAdmin ? self::authorNicks($rec->docAuthors ?? null) : array());
    }


    /**
     * Наблюдаваното като данни за заданието. Достъпът се проверява отново: от избора им насам може да е отнет
     *
     * @param stdClass $watch  виж changedFolders(); недостъпното се маха и от него
     *
     * @return array  since, until, taskId, watchScope, watchMode; changed - променените папки: handle, title, last; changedIds;
     *                unchanged - хендлъри; documents - описаните документи или null без филтър за документи; documentIds;
     *                more - има и още; folderIds - папките, по които тръгва изпълнението; при партида от опашката и
     *                documentBatch, attempt, waiting, truncated
     */
    protected static function describeWatch($watch)
    {
        $res = array('since' => $watch->since, 'until' => $watch->until, 'taskId' => (int) ($watch->taskId ?? 0), 'watchScope' => $watch->watchScope ?? 'all',
            'watchMode' => $watch->watchMode ?? 'new', 'changed' => array(), 'unchanged' => array(), 'documents' => null, 'documentIds' => null, 'more' => false);
        if (!empty($watch->documentBatch)) {
            $res['documents'] = ai_utility_ScheduledDocuments::describeBatch($watch);
            $res += array('documentBatch' => true, 'attempt' => (int) ($watch->attempt ?? 1), 'waiting' => (int) ($watch->waiting ?? 0), 'truncated' => $watch->truncated);
        } elseif ($watch->documents !== null) {
            foreach ($watch->documents as $id => $container) {
                if (!ai_DialogExtras::allowsContext(array('containerId' => $id))) unset($watch->documents[$id]);
            }
            $res['documents'] = array();
            foreach (array_slice($watch->documents, 0, self::WATCH_MAX_DOCUMENTS, true) as $id => $container) $res['documents'][] = self::describeDocument($id, $container);
            $res['more'] = count($watch->documents) > self::WATCH_MAX_DOCUMENTS;
        } else {
            foreach ($watch->watched as $id) {
                if (ai_DialogExtras::isSecretFolder($id)) unset($watch->watched[$id], $watch->changed[$id]);
            }
            foreach ($watch->changed as $id => $folder) {
                $res['changed'][] = array('handle' => '#' . doc_Folders::$folderAbbr . $id, 'title' => self::cleanTitle($folder->title ?? ''), 'last' => $folder->last);
            }
            $res['unchanged'] = self::folderHandles(array_diff_key($watch->watched, $watch->changed));
        }
        $res['changedIds'] = $res['folderIds'] = array_keys($watch->changed);
        if ($watch->documents !== null) {
            $res['documentIds'] = array_keys($watch->documents);
            $res['folderIds'] = array();
            foreach (array_slice($watch->documents, 0, self::WATCH_MAX_DOCUMENTS, true) as $container) $res['folderIds'][] = (int) ($container->folderId ?? 0);
        }

        return $res;
    }


    protected static function describeDocument($id, $container)
    {
        try {
            $doc = doc_Containers::getDocument($id);
            $handle = '#' . $doc->getHandle();
            $title = (string) ($doc->getDocumentRow()->title ?? '');
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $handle = 'container ' . $id;
            $title = '';
        }

        return array('handle' => $handle, 'title' => self::cleanTitle(strip_tags($title)),
            'folderHandle' => '#' . doc_Folders::$folderAbbr . ($container->folderId ?? ''), 'modifiedOn' => $container->modifiedOn ?? '');
    }


    /** Заглавието на един ред, без скобите на служебните бележки */
    protected static function cleanTitle($title)
    {
        return mb_substr(trim(preg_replace('/[\[\]\s]+/u', ' ', (string) $title)), 0, 120);
    }


    protected static function launch($rec, $scheduledFor = null, $manualKey = null, $consumeSchedule = true, $watch = null)
    {
        $manual = $manualKey !== null;
        $scheduledFor = $scheduledFor ?? $rec->nextRunOn;
        $sudo = core_Users::sudo($rec->ownerId);
        try {
            // A failed start leaves new documents queued; they are offered by the next launch.
            $watch = $watch ?? self::changedFolders($rec);
            $key = self::getRunKey($rec, $scheduledFor, $manualKey);
            $session = ai_TaskEngine::findRun($key) ?: ai_TaskEngine::open(array('key' => $key, 'scheduledFor' => $scheduledFor, 'manual' => $manual,
                'watch' => $watch ? self::describeWatch($watch) : null) + self::getRunRequest($rec));
            $run = ai_ScheduledTaskRuns::logSession($rec->id, $session);
            ai_TaskEngine::attachRun($session->id, $run->id ?? 0);
            // Before dispatch, so the worker can record outcomes for its own batch.
            if ($session->state === 'queued' && $session->documentBatch) ai_utility_ScheduledDocuments::markOffered($rec, $session, $watch);
            $rec->lastSessionId = $session->id;
            $rec->lastRunOn = $scheduledFor;
            $rec->runsCount = ai_TaskEngine::countRuns($rec->id);
            if ($consumeSchedule) $rec->nextRunOn = $rec->scheduleType === 'once' ? null : ai_utility_Schedule::next($rec, dt::now(), $scheduledFor);
            self::save($rec, 'lastSessionId,lastRunOn,runsCount,nextRunOn');
            ai_TaskEngine::dispatch($session->id);

            return $session;
        } finally {
            core_Users::exitSudo($sudo);
        }
    }


    protected static function recordStartFailure($task, $error, $scheduledFor, $manual = false)
    {
        reportException($error);
        try {
            $run = ai_ScheduledTaskRuns::logStartFailure($task, $error, $scheduledFor, $manual);
            if ($manual) return;
            $rec = self::fetch($task->id, '*', false);
            if (!$rec) return;
            if (self::normalizeState($rec->state) === 'active' && $scheduledFor && ($rec->nextRunOn ?? null) === $scheduledFor
                && $scheduledFor <= dt::now()) {
                $rec->nextRunOn = $rec->scheduleType === 'once' ? null : ai_utility_Schedule::next($rec, dt::now(), $scheduledFor);
            }
            self::save($rec, 'nextRunOn');
            // Без сесия няма отговор от модела: грешката не се брои за паузата.
            if (!(int) $rec->consecutiveFailures) {
                $message = $rec->scheduleType === 'once'
                    ? 'Стартирането не успя. Вижте причината в отчета и повторете ръчно.'
                    : 'Стартирането не успя. Вижте причината в отчета. Задачата ще опита отново по разписание.';
                self::notifyOwner($rec, $message, 'warning', $run->id);
            }
        } catch (core_exception_Redirect $logError) {
            throw $logError;
        } catch (Throwable $logError) {
            reportException($logError);
        }
    }


    /**
     * Спира периодичната задача след PAUSE_AFTER_FAILURES поредни неуспеха с отговор от модела и известява собственика
     *
     * Известието е преди спирането, защото ai_Reports не известява за спряна задача.
     */
    protected static function pauseAfterFailures($rec, $runId = null)
    {
        if (($rec->scheduleType ?? null) === 'once' || self::normalizeState($rec->state ?? null) !== 'active'
            || (int) ($rec->consecutiveFailures ?? 0) < self::PAUSE_AFTER_FAILURES) return;
        $rec->pauseReason = 'Спряна след ' . self::PAUSE_AFTER_FAILURES . ' поредни неуспешни изпълнения. Вижте причината в отчета и пуснете задачата отново.';
        self::notifyOwner($rec, $rec->pauseReason, 'warning', $runId, true);
        $rec->state = 'stopped';
        self::save($rec, 'state,pauseReason');
        self::logWrite('Автоматична пауза на задача', $rec->id ?? null);
    }


    /** Operational messages only update the report; business events explicitly opt in. */
    public static function notifyOwner($rec, $message, $priority = 'warning', $runId = null, $notify = false)
    {
        $aidaId = ai_DialogExtras::getAidaId();
        if (!$aidaId || !core_Users::isActiveUserId($aidaId)) return false;
        $run = $runId ? ai_ScheduledTaskRuns::fetch($runId, '*', false) : null;
        $sudo = core_Users::sudo($aidaId);
        try {
            return ai_Reports::notify('Аида: ' . ($rec->title ?? '') . ' — ' . $message,
                array(__CLASS__, 'single', $rec->id ?? null), $rec->ownerId ?? null, $priority, $run, $notify);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            return false;
        } finally {
            core_Users::exitSudo($sudo);
        }
    }
}
