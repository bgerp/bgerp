<?php


/**
 * Клас 'aida_Turns' - въпросите и задачите по разписание, изпратени до сървъра на Аида, и полученото за тях
 *
 * Изпращачът чака отговора със заявки от тук към сървъра. Ключът на хода е случаен и е записан преди изпращането:
 * след прекъсване същият ключ намира същия ход и нищо не се изпълнява втори път.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_Turns extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Въпроси до сървъра на Аида';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Въпрос до сървъра';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_Sorting, ai_Wrapper';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'id,kind,taskId,dialogKey,sessionId,state,lastError,createdOn,createdBy,lastPollOn,finishedOn';


    /**
     * Права
     */
    public $canList = 'debug';
    public $canSingle = 'no_one';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';


    /** Приключилите състояния */
    const FINAL_STATES = array('completed', 'waiting', 'cancelled', 'failed');


    /** Колко секунди сървърът да задържи проверката, докато няма промяна */
    const WAIT = 20;


    /** Без проверка толкова секунди изпращачът се смята за прекъснат и ходът се проверява при преглед */
    const STALE = 45;


    /** Секундите след срока на хода, в които отговорът още се чака */
    const OVERRUN_GRACE = 240;


    /** Най-многото бележки от паметта към един въпрос */
    const MAX_MEMORIES = 300;


    /** Най-дългото изпълнение на задача по разписание в секунди; сървърът може да определи по-кратко */
    const TASK_SECONDS = 3600;


    /** Толкова секунди без връзка задачата чака изпращането си; после изпълнението е неуспешно */
    const TASK_SUBMIT_SECONDS = 600;


    /** Толкова секунди въпросът чака сървърът да го приеме; после питащият получава отказ */
    const CHAT_SUBMIT_SECONDS = 30;


    /** За колко секунди чакащият процес заключва изпълнението; подновява го при всяка проверка */
    const WAIT_LEASE = 150;


    /** Хук за тестове: вика се вместо пускането на чакащ процес */
    public static $waitHandler;


    /** Паузите между опитите при прекъсната връзка */
    const RETRY = array(2, 4, 8, 15, 30);


    /** Дни, в които се пази съдържанието на приключилите; източниците на отговора остават */
    const KEEP_DAYS = 7;


    /** Обясненията на отказите за питащия */
    const ERRORS = array(
        'no_subscription' => 'Няма наличен абонамент за Аида.',
        'not_serving' => 'Сървърът на Аида в момента не обслужва други инсталации. Обърнете се към администратора.',
        'conflict' => 'Разговорът е променен междувременно. Отворете го отново.',
        'not_found' => 'Сървърът вече няма този разговор. Започнете нов.',
        'invalid_params' => 'Въпросът не може да бъде изпратен до сървъра на Аида.',
        'rate_limited' => 'Има твърде много въпроси към Аида. Опитайте след малко.',
        'busy' => 'Сървърът на Аида е зает. Опитайте след малко.',
    );


    /** Само тези съобщения за прекъсната връзка могат да се показват на автора в чата. */
    const CONNECTION_ERRORS = array(
        'retry' => 'Няма връзка със сървъра на Аида. Опитайте след малко.',
        'new_dialog' => 'Няма връзка със сървъра на Аида. Започнете нов разговор или опитайте след малко.',
        'not_repeated' => 'Няма връзка със сървъра на Аида. Въпросът не е повторен автоматично.',
    );


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('turnKey', 'varchar(64)', 'caption=Ключ,input=none,column=none');
        // Ключът на хода в разговора (виж ai_DialogTurns::getTurnKey()); празен при темата на разговора
        $this->FLD('dialogKey', 'varchar(64)', 'caption=Ход');
        $this->FLD('kind', 'enum(chat=Въпрос,subject=Тема,task=Задача по разписание)', 'caption=Вид,notNull,value=chat');
        $this->FLD('taskId', 'key(mvc=ai_ScheduledTasks,select=title,allowEmpty)', 'caption=Задача');
        // Каквото задачата трябва да знае за изпълнението и не отива при сървъра (виж ai_TaskEngine::open())
        // При въпрос от разговор: предложените в него задачи (виж aida_TaskProposals)
        $this->FLD('task', 'blob(serialize,compress)', 'caption=Изпълнение,input=none,column=none');
        // Празно - основният сървър. Номерата от резервния са изместени (виж aida_Servers::BACKUP_BASE)
        $this->FLD('serverId', 'key(mvc=aida_Servers,select=name,allowEmpty)', 'caption=Сървър');
        $this->FLD('sessionId', 'int', 'caption=Сесия при сървъра');
        $this->FLD('state', 'enum(new=Неизпратен,accepted=Приет,running=Изпълнява се,completed=Готов,waiting=Чака потребителя,cancelled=Спрян,failed=Провален)', 'caption=Състояние,notNull,value=new');
        $this->FLD('params', 'blob(serialize,compress)', 'caption=Заявка,input=none,column=none');
        $this->FLD('folders', 'blob(serialize)', 'caption=Папки на разговора,input=none,column=none');
        $this->FLD('deadline', 'datetime', 'caption=Срок');
        $this->FLD('cancelOn', 'datetime', 'caption=Поискано спиране');
        $this->FLD('questionMessageId', 'int', 'caption=Въпрос при сървъра,column=none');
        $this->FLD('answerMessageId', 'int', 'caption=Отговор при сървъра,column=none');
        $this->FLD('progress', 'blob(serialize,compress)', 'caption=Напредък,input=none,column=none');
        $this->FLD('reply', 'blob(serialize,compress)', 'caption=Отговор,input=none,column=none');
        $this->FLD('sources', 'blob(serialize,compress)', 'caption=Източници,input=none,column=none');
        $this->FLD('lastError', 'varchar(32)', 'caption=Проблем');
        $this->FLD('lastPollOn', 'datetime', 'caption=Последна проверка');
        $this->FLD('finishedOn', 'datetime', 'caption=Приключен');

        $this->setDbUnique('turnKey');
        $this->setDbUnique('dialogKey');
        $this->setDbIndex('sessionId');
        $this->setDbIndex('answerMessageId');
        $this->setDbIndex('state');
        $this->setDbIndex('taskId');
    }


    // Изпращане и чакане

    /**
     * Изпраща хода и чака отговора му. За ход със същия ключ връща каквото е известно
     *
     * @param array         $request виж ai_DialogEngine::runTurn()
     * @param callable|null $onStep  opened - сесията е открита; accepted - въпросът е записан
     *
     * @return array state, sessionId, content, error, ask, questionMessageId, answerMessageId, speech, summary
     */
    public static function run($request, $onStep = null)
    {
        $rec = self::fetchByDialogKey($request['turnKey']);
        if ($rec) return self::getReply(self::refresh($rec));

        return self::wait(self::create('chat', $request, $request['deadline'], $request['turnKey']), $onStep);
    }


    /** Чака края на хода; при прекъсната връзка опитва пак до срока му */
    protected static function wait($rec, $onStep = null)
    {
        $wasOpen = !empty($rec->sessionId);
        $isAccepted = false;
        $attempt = 0;
        while (!self::isFinal($rec)) {
            if ($rec->kind === 'task') {
                core_App::setTimeLimit(self::WAIT_LEASE + 60);
                if (!self::holdWait($rec->id)) break;
            }
            $error = self::exchange($rec, self::WAIT);
            if ($onStep && !$wasOpen && $rec->sessionId) {
                $wasOpen = true;
                call_user_func($onStep, array('step' => 'opened', 'sessionId' => (int) $rec->sessionId));
            }
            if ($onStep && !$isAccepted && $rec->questionMessageId) {
                $isAccepted = true;
                call_user_func($onStep, array('step' => 'accepted', 'messageId' => (int) $rec->questionMessageId));
            }
            if (self::isFinal($rec)) break;
            if ($error === null) {
                $attempt = 0;
                continue;
            }
            // При „not_found“ сървърът е бил приел хода: изпраща се пак
            $submitUntil = $rec->state === 'new' && $error !== 'not_found' ? strtotime($rec->createdOn) + ($rec->kind === 'task' ? self::TASK_SUBMIT_SECONDS : self::CHAT_SUBMIT_SECONDS) : null;
            if ($submitUntil && time() > $submitUntil) {
                self::finish($rec, 'failed', self::getSubmitError($rec));
                break;
            }
            if (time() > strtotime($rec->deadline) + self::OVERRUN_GRACE + (int) ($rec->progress['credit'] ?? 0)) {
                self::finish($rec, 'failed', $rec->kind === 'task' ? 'Няма връзка със сървъра на Аида.' : self::CONNECTION_ERRORS['not_repeated']);
                break;
            }
            $pause = self::RETRY[min($attempt++, count(self::RETRY) - 1)];
            sleep($submitUntil ? min($pause, $submitUntil + 1 - time()) : $pause);
        }

        return self::getReply($rec);
    }


    /** Защо въпросът не е приет, след като срокът за това мина */
    protected static function getSubmitError($rec)
    {
        if (in_array($rec->lastError, array('busy', 'rate_limited'), true)) return self::ERRORS[$rec->lastError];
        if ($rec->kind === 'task') return 'Няма връзка със сървъра на Аида.';
        // Започнатият разговор е само на своя сървър
        $canStartNew = $rec->sessionId && aida_Servers::getOtherId($rec->serverId) != $rec->serverId;

        return self::CONNECTION_ERRORS[$canStartNew ? 'new_dialog' : 'retry'];
    }


    /**
     * Пуска кратката задача за темата на нов разговор, без да я чака
     *
     * @return int|null номерът на записа; null - не е тръгнала
     */
    public static function startSubject($request, $timeout)
    {
        $rec = self::create('subject', $request, time() + $timeout);
        self::exchange($rec, 0);

        return $rec->state === 'failed' ? null : (int) $rec->id;
    }


    // Задачите по разписание (виж ai_TaskEngine)

    /**
     * Записва изпълнение на задача, без да го изпраща
     *
     * @param string $key       срещу двойно стартиране
     * @param array  $request   за сървъра: values и task
     * @param array  $task      само за тази инсталация: taskId, userId и описаното в ai_TaskEngine::open()
     * @param int[]  $folderIds папките, чиито бележки важат
     *
     * @return stdClass
     */
    public static function openTask($key, $request, $task, $folderIds)
    {
        return self::create('task', $request + array('userId' => $task['userId'], 'folderIds' => $folderIds), time() + self::TASK_SECONDS, $key, $task);
    }


    /** Пуска процеса, който изпраща изпълнението и чака края му */
    public static function startTask($rec)
    {
        if (self::isFinal($rec) || core_Locks::isLocked(self::getWaitLock($rec->id))) return;
        if (self::$waitHandler) {
            call_user_func(self::$waitHandler, (int) $rec->id);

            return;
        }
        try {
            aida_utility_BackgroundRequest::start(toUrl(array(__CLASS__, 'Wait', 'turnId' => $rec->id, 'token' => self::getWaitToken($rec)), 'absolute-force'));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Следващото минаване по разписание опитва пак (виж cron_Maintain())
            reportException($e);
        }
    }


    /** Вход през уеб сървъра: заявката се освобождава веднага */
    public function act_Wait()
    {
        $rec = self::fetch((int) Request::get('turnId', 'int'), '*', false);
        expect($rec && $rec->kind === 'task' && hash_equals(self::getWaitToken($rec), (string) Request::get('token', 'varchar')));
        core_Session::$mute = true;
        core_App::flushAndClose(false);
        self::waitTask($rec->id);
        core_App::shutdown(false);
    }


    /** Изпраща изпълнението и чака края му; вторият процес за същото не прави нищо */
    public static function waitTask($id)
    {
        if (core_Locks::isLocked(self::getWaitLock($id)) || !self::holdWait($id)) return;
        try {
            self::wait(self::fetch($id, '*', false));
        } finally {
            core_Locks::release(self::getWaitLock($id));
        }
    }


    protected static function holdWait($id)
    {
        return core_Locks::obtain(self::getWaitLock($id), self::WAIT_LEASE, 0, 0, false);
    }


    protected static function getWaitLock($id)
    {
        return 'aida_wait_' . (int) $id;
    }


    /** Ключът на хода не излиза в адреса */
    protected static function getWaitToken($rec)
    {
        return hash_hmac('sha256', 'aida_Turns', $rec->turnKey);
    }


    /** Готовата тема; null - още се работи, празен текст - няма да има */
    public static function getSubject($id)
    {
        $rec = self::fetch((int) $id, '*', false);
        if (!$rec) return '';
        if (!self::isFinal($rec)) self::exchange($rec, 1);
        if (!self::isFinal($rec)) return null;

        return $rec->state === 'completed' ? (string) ($rec->reply['content'] ?? '') : '';
    }


    /** Нов запис със случаен ключ, преди да се изпрати каквото и да е */
    protected static function create($kind, $request, $deadline, $dialogKey = null, $task = null)
    {
        // Сървърът определя модела, агента и правата; папките и „Дебъг“ нямат смисъл там
        $data = array_diff_key($request, array_flip(array('turnKey', 'deadline', 'folderIds', 'userId', 'debug', 'maxRunSeconds')));
        $rec = (object) array('turnKey' => bin2hex(random_bytes(32)), 'dialogKey' => $dialogKey, 'kind' => $kind, 'state' => 'new',
            'sessionId' => $request['sessionId'] ?? null, 'serverId' => !empty($request['sessionId']) ? aida_Servers::getIdBySession($request['sessionId']) : aida_Servers::getIdForNew(), 'deadline' => date('Y-m-d H:i:s', $deadline), 'progress' => array(),
            'params' => array('initiatorId' => (int) ($request['userId'] ?? core_Users::getCurrent()), 'request' => $data));
        if ($task) {
            $rec->taskId = $task['taskId'];
            $rec->task = $task;
        }
        if ($kind !== 'subject') {
            $rec->folders = self::getFolders($rec->sessionId, $request['folderIds'] ?? array());
            $rec->params['request']['memory'] = self::getMemory($rec->params['initiatorId'], $rec->folders);
        }
        self::save($rec);

        return self::fetch($rec->id, '*', false);
    }


    // Паметта

    /** Папките, чиито бележки важат в разговора: от въпроса или от предишните въпроси, и прочетените от Аида */
    protected static function getFolders($sessionId, $folderIds)
    {
        $last = $sessionId ? self::getLast($sessionId) : null;
        $known = (array) ($last->folders ?? array());

        return array('question' => array_map('intval', $folderIds ?: (array) ($known['question'] ?? array())), 'read' => (array) ($known['read'] ?? array()));
    }


    /**
     * Бележките от паметта, които важат за питащия. Тези за умения отиват всички: кое е заредено, знае сървърът
     *
     * @param int   $userId
     * @param array $folders виж getFolders()
     *
     * @return array
     */
    protected static function getMemory($userId, $folders)
    {
        $folderIds = array_merge($folders['question'], $folders['read']);
        $recs = ai_Memories::getMatching($userId, $folderIds, array()) + ai_Memories::getMatching($userId, $folderIds, null, self::MAX_MEMORIES);
        $res = array();
        foreach (array_slice($recs, 0, self::MAX_MEMORIES, true) as $rec) {
            $res[] = array('id' => (int) $rec->id, 'text' => (string) $rec->text, 'personal' => !empty($rec->userId), 'folderId' => (int) $rec->folderId ?: null,
                'skill' => $rec->skillKey ?: null, 'modifiedOn' => $rec->modifiedOn ?: $rec->createdOn);
        }

        return $res;
    }


    /**
     * Аида е прочела корицата на папка: бележките ѝ важат до края на разговора
     *
     * @return array бележките за нея и общите (виж getMemory())
     */
    public static function addFolder($id, $folderId)
    {
        $rec = self::fetch($id, '*', false);
        $userId = (int) ($rec->params['initiatorId'] ?? 0);
        if (!$rec || !doc_Folders::haveRightFor('single', $folderId, $userId)) return array();
        $folders = (array) ($rec->folders ?? array()) + array('question' => array(), 'read' => array());
        if (!in_array((int) $folderId, $folders['read'], true)) {
            $folders['read'][] = (int) $folderId;
            $rec->folders = $folders;
            self::save($rec, 'folders');
        }

        return self::getMemory($userId, $folders);
    }


    // Обмен

    /**
     * Една заявка за хода: изпращане, спиране или проверка според състоянието му
     *
     * @param stdClass $rec  обновява се
     * @param int      $wait колко секунди сървърът да изчака промяна
     *
     * @return string|null кодът на временен отказ; null - има отговор или ходът е приключен
     */
    protected static function exchange($rec, $wait)
    {
        // Спирането идва от друга заявка
        $now = self::fetch($rec->id, 'cancelOn,progress', false);
        $rec->cancelOn = $now->cancelOn;
        $rec->progress = $now->progress;
        $rec->lastPollOn = dt::now();
        self::save($rec, 'lastPollOn');
        $params = array('turnKey' => $rec->turnKey);
        if ($rec->cancelOn && empty($rec->progress['cancelSent'])) {
            $operation = 'turn.cancel';
        } elseif ($rec->state === 'new') {
            $operation = 'turn.submit';
            $params += array('kind' => $rec->kind, 'timeout' => max(30, strtotime($rec->deadline) - time())) + (array) $rec->params;
            if (!empty($params['request']['sessionId'])) $params['request']['sessionId'] = aida_Servers::toServerNumber($params['request']['sessionId']);
        } else {
            $operation = 'turn.poll';
            $params += array('wait' => $wait, 'known' => (string) ($rec->progress['version'] ?? ''));
        }
        $res = $operation === 'turn.submit' ? self::submit($rec, $params) : aida_Servers::call($operation, $params, $rec->serverId);
        if (isset($res['result'])) {
            self::apply($rec, $res['result'], $operation === 'turn.cancel');

            return null;
        }

        $error = $res['error'];
        $rec->lastError = $error['code'];
        if ($operation === 'turn.poll' && $error['code'] === 'not_found') {
            // Сървърът не познава хода, например след връщане на архив: изпраща се пак със същия ключ
            $rec->state = 'new';
            $rec->progress = array('maybeSent' => true) + (array) $rec->progress;
            self::save($rec, 'state,lastError,progress');

            return $error['code'];
        }
        // При спряно обслужване не чакаме неприет въпрос или тема. Задачите по разписание опитват пак.
        $refused = $operation === 'turn.submit' && $error['code'] === 'not_serving'
            && in_array($rec->kind, array('chat', 'subject'), true) && empty($rec->progress['maybeSent']);
        if (!$refused && !empty($error['retryable'])) {
            self::save($rec, 'lastError');

            return $error['code'];
        }
        $text = $error['code'] === 'no_subscription' && is_string($error['details'] ?? null) ? $error['details'] : (self::ERRORS[$error['code']] ?? aida_Servers::getErrorText($error['code']));
        self::finish($rec, 'failed', $text);

        return null;
    }


    /** Изпраща хода. Нов разговор минава на другия сървър, ако е сигурно, че този не го е приел */
    protected static function submit($rec, $params)
    {
        $res = self::submitTo($rec, $params);
        if ($rec->sessionId || !empty($rec->progress['maybeSent'])) return $res;
        // При спряно обслужване основният отказва още преди да приеме въпроса или темата.
        $code = $res['error']['code'] ?? null;
        $stopped = $code === 'not_serving' && !$rec->serverId && in_array($rec->kind, array('chat', 'subject'), true);
        if (empty($res['error']['notSent']) && $code !== 'busy' && !$stopped) return $res;
        $otherId = aida_Servers::getOtherId($rec->serverId);
        if ($otherId == $rec->serverId) return $res;
        $rec->serverId = $otherId;
        self::save($rec, 'serverId');

        return self::submitTo($rec, $params);
    }


    protected static function submitTo($rec, $params)
    {
        // Уменията на фирмата: само отпечатъкът им, а при разлика първо се качват
        $withSkills = $rec->kind !== 'subject';
        if ($withSkills) $params['skills'] = aida_Skills::getSetHash();
        $res = aida_Servers::call('turn.submit', $params, $rec->serverId);
        if ($withSkills && ($res['error']['code'] ?? null) === 'sync_required') {
            // И без качените умения въпросът получава отговор
            $params['skills'] = aida_Skills::sync($rec->serverId) ? aida_Skills::getSetHash() : null;
            $res = aida_Servers::call('turn.submit', $params, $rec->serverId);
            // Променени са точно сега: следващият опит ги качва пак
            if (($res['error']['code'] ?? null) === 'sync_required') $res['error']['retryable'] = true;
        }
        if (empty($res['error']['notSent']) && in_array($res['error']['code'] ?? null, array('unreachable', 'bad_response', 'internal'), true)) {
            // Може да е приет, без да сме получили отговора
            $rec->progress = array('maybeSent' => true) + (array) $rec->progress;
            self::save($rec, 'progress');
        }

        return $res;
    }


    /** Записва каквото сървърът казва за хода */
    protected static function apply($rec, $res, $isCancel = false)
    {
        $state = in_array($res['state'] ?? null, array('accepted', 'running', 'completed', 'waiting', 'cancelled', 'failed'), true) ? $res['state'] : 'failed';
        $rec->lastError = null;
        if (!empty($res['sessionId'])) $rec->sessionId = aida_Servers::toLocalNumber($rec->serverId, $res['sessionId']);
        if (!empty($res['questionMessageId'])) $rec->questionMessageId = aida_Servers::toLocalNumber($rec->serverId, $res['questionMessageId']);
        $rec->progress = array('cancelSent' => $isCancel || !empty(self::fetchField($rec->id, 'progress', false)['cancelSent']), 'version' => (string) ($res['version'] ?? ''), 'credit' => (int) ($res['credit'] ?? 0),
            'answered' => !empty($res['answered']), 'activity' => is_array($res['activity'] ?? null) ? $res['activity'] : array('step' => 'none'), 'continuable' => !empty($res['continuable']),
            'context' => is_array($res['context'] ?? null) ? $res['context'] : null, 'costs' => is_array($res['costs'] ?? null) ? $res['costs'] : array());
        if (!in_array($state, self::FINAL_STATES, true)) {
            $rec->state = $state;
            self::save($rec, 'state,sessionId,questionMessageId,progress,lastError');
            aida_CommandRuns::accept($rec, $res['commands'] ?? null);

            return;
        }
        $reply = is_array($res['reply'] ?? null) ? $res['reply'] : array();
        if (is_array($reply['ask'] ?? null)) $reply['ask'] = aida_TaskProposals::attach($rec->id, $reply['ask']);
        $rec->answerMessageId = !empty($reply['answerMessageId']) ? aida_Servers::toLocalNumber($rec->serverId, $reply['answerMessageId']) : null;
        $rec->sources = is_array($reply['sources'] ?? null) ? $reply['sources'] : null;
        unset($reply['sources']);
        self::finish($rec, $state, $reply['error'] ?? null, $reply);
    }


    /** Записва края на хода и освобождава сървъра от копието му */
    protected static function finish($rec, $state, $error = null, $reply = array())
    {
        // Другият процес може вече да го е приключил
        if (self::isFinal(self::fetch($rec->id, 'state', false))) {
            $rec->state = self::fetchField($rec->id, 'state', false);
            $rec->reply = self::fetchField($rec->id, 'reply', false);

            return;
        }
        // Неприетият въпрос не променя разговора: може да се продължи оттам, където е
        if ($rec->state === 'new' && $state === 'failed' && $rec->sessionId && !in_array($rec->lastError, array('conflict', 'not_found', 'invalid_params'), true)) {
            $rec->progress = self::getPreviousProgress($rec);
        }
        $rec->state = $state;
        $rec->reply = array('error' => $state === 'failed' ? ($error ?: ($rec->kind === 'task' ? 'Аида не успя да изпълни задачата.' : 'Аида не успя да отговори. Задайте въпроса отново.')) : null) + $reply;
        $rec->finishedOn = dt::now();
        self::save($rec, 'state,sessionId,questionMessageId,answerMessageId,progress,reply,sources,lastError,finishedOn');
        // Без потвърждение сървърът сам изчиства хода след няколко дни
        if ($reply) aida_Servers::call('turn.ack', array('turnKey' => $rec->turnKey), $rec->serverId);
    }


    protected static function getPreviousProgress($rec)
    {
        $query = self::getQuery();
        $query->where(array("#sessionId = [#1#] AND #id < [#2#] AND #kind = 'chat'", (int) $rec->sessionId, (int) $rec->id));
        $query->orderBy('id', 'DESC');
        $query->limit(1);
        $last = $query->fetch();

        return $last ? array_intersect_key((array) $last->progress, array('continuable' => 1, 'context' => 1, 'costs' => 1)) : array();
    }


    // Преглед

    /** Записът на хода от разговора; null - не е изпращан */
    public static function fetchByDialogKey($dialogKey, $refresh = false)
    {
        $rec = self::fetch(array("#dialogKey = '[#1#]'", $dialogKey), '*', false) ?: null;

        return $rec && $refresh ? self::refresh($rec) : $rec;
    }


    /** Последният ход в сесията; ако изпращачът му е прекъснат, се проверява при сървъра */
    public static function getLast($sessionId, $refresh = false)
    {
        if (!$sessionId) return null;
        $query = self::getQuery();
        $query->where(array('#sessionId = [#1#]', (int) $sessionId));
        $query->where("#kind = 'chat'");
        $query->orderBy('id', 'DESC');
        $query->limit(1);
        $rec = $query->fetch();

        return $rec ? ($refresh ? self::refresh($rec) : $rec) : null;
    }


    /** Прекъснат изпращач не губи отговора: проверка без чакане, най-много веднъж за STALE секунди */
    protected static function refresh($rec)
    {
        if (!self::isFinal($rec) && time() - strtotime($rec->lastPollOn ?: $rec->createdOn) > self::STALE) {
            // Неизпратен навреме въпрос не тръгва със закъснение
            if ($rec->state === 'new' && time() > strtotime($rec->deadline)) self::finish($rec, 'failed');
            else self::exchange($rec, 0);
        }

        return $rec;
    }


    public static function isFinal($rec)
    {
        return in_array($rec->state ?? null, self::FINAL_STATES, true);
    }


    /** Отговорът във вида на ai_DialogEngine::getTurnReply() */
    public static function getReply($rec)
    {
        $reply = (array) $rec->reply;

        return array('state' => self::isFinal($rec) ? $rec->state : 'running', 'sessionId' => (int) $rec->sessionId ?: null, 'content' => $reply['content'] ?? null,
            'error' => $reply['error'] ?? null, 'ask' => $reply['ask'] ?? null, 'questionMessageId' => (int) $rec->questionMessageId ?: null,
            'answerMessageId' => (int) $rec->answerMessageId ?: null, 'speech' => $reply['speech'] ?? null, 'summary' => $reply['summary'] ?? null);
    }


    /**
     * Спира хода; може да изпревари изпращането му
     *
     * @return string cancelled - няма да започне; cancelling - спира; finished - вече е приключил
     */
    public static function cancel($dialogKey)
    {
        $rec = self::fetchByDialogKey($dialogKey);
        if (!$rec) {
            self::save((object) array('turnKey' => bin2hex(random_bytes(32)), 'dialogKey' => $dialogKey, 'kind' => 'chat', 'state' => 'cancelled', 'cancelOn' => dt::now(), 'finishedOn' => dt::now()));

            return 'cancelled';
        }
        if (self::isFinal($rec)) {
            // Отворен въпрос към потребителя: сесията при сървъра вече не го чака
            if ($rec->state === 'waiting') {
                $res = aida_Servers::call('turn.cancel', array('turnKey' => $rec->turnKey), $rec->serverId);
                if (isset($res['result'])) {
                    $rec->progress = array('continuable' => !empty($res['result']['continuable'])) + (array) $rec->progress;
                    $rec->state = 'cancelled';
                    self::save($rec, 'progress,state');
                }
            }

            return 'finished';
        }
        if (!$rec->cancelOn) {
            $rec->cancelOn = dt::now();
            self::save($rec, 'cancelOn');
        }
        self::exchange($rec, 0);
        if (!self::isFinal($rec)) return 'cancelling';

        return $rec->state === 'cancelled' && !$rec->sessionId ? 'cancelled' : 'finished';
    }


    /** Приключва ход, чийто отговор вече не се чака */
    public static function abandon($sessionId, $error)
    {
        $rec = self::getLast($sessionId);
        if (!$rec || self::isFinal($rec)) return;
        aida_Servers::call('turn.cancel', array('turnKey' => $rec->turnKey), $rec->serverId);
        self::finish($rec, 'failed', $error);
    }


    /** Публичните страници, ползвани в отговора */
    public static function getSources($messageId)
    {
        return self::filterSources($messageId ? self::fetch(array('#answerMessageId = [#1#]', (int) $messageId), 'id,sources') : null);
    }


    /** Източниците на записан ход, които могат да се покажат като връзки */
    public static function filterSources($rec)
    {
        return array_values(array_filter((array) ($rec->sources ?? array()), function ($source) {
            return is_array($source) && is_string($source['title'] ?? null) && is_string($source['url'] ?? null) && preg_match('~^https?://~i', $source['url']);
        }));
    }


    /** Прекъснатите ходове и съдържанието на старите */
    public function cron_Maintain()
    {
        $query = self::getQuery();
        $query->in('state', array('new', 'accepted', 'running'));
        $query->limit(20);
        while ($rec = $query->fetch()) {
            // Изпълнението на задача има нужда от чакащ процес: командите му идват една след друга
            if ($rec->kind === 'task' && time() <= strtotime($rec->deadline) + self::OVERRUN_GRACE) {
                if (time() - strtotime($rec->lastPollOn ?: $rec->createdOn) > self::STALE) self::startTask($rec);
                continue;
            }
            self::refresh($rec);
            // Изгубена връзка за дълго: разговорът вече е приключил хода
            if (!self::isFinal($rec) && time() > strtotime($rec->deadline) + 86400) self::finish($rec, 'failed');
        }
        $query = self::getQuery();
        $query->where(array("#finishedOn < '[#1#]' AND #params IS NOT NULL", dt::addDays(-self::KEEP_DAYS)));
        $query->limit(500);
        while ($rec = $query->fetch()) {
            $rec->params = $rec->reply = null;
            self::save($rec, 'params,reply');
        }
    }
}
