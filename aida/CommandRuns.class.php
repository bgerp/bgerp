<?php


/**
 * Командите, които сървърът на Аида поръчва, докато отговаря на въпрос: журнал и изпълнение
 *
 * Поръчките идват с проверката на въпроса (виж aida_Turns). Изпълнява ги един работник за въпроса, който се зарежда веднъж
 * и чака следващата. Правата са на питащия, записан в хода тук, а аргументите се проверяват по нашия договор (aida_Commands).
 * Администраторът ограничава какво изобщо се изпълнява (виж aida_Setup). Поръчка с познат номер не се изпълнява втори път.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_CommandRuns extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Какво е правила Аида в системата';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Команда на Аида';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_Sorting, ai_Wrapper';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'id,userId,command,state,objects,error,resultSize,duration,createdOn';


    /**
     * Права
     */
    public $canList = 'admin';
    public $canSingle = 'no_one';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';


    /** Командите, които действат извън системата, и тези, които изтриват; другите записващи са промяна */
    const SENDING = array('emails.send', 'waybills.submit', 'waybills.cancel', 'transport.createAuction', 'companyUpdates.confirm', 'sensors.pressButton');
    const DELETING = array('records.delete', 'documents.deleteRow');


    /** С кои настройки се разрешават и как се обяснява отказът */
    const LIMITS = array('CHANGE' => 'creating and changing records', 'DELETE' => 'deleting', 'SEND' => 'sending and actions outside the system');


    /** Командите за една задача: в нейно изпълнение тя се определя тук, каквото и да е поискал сървърът */
    const TASK_COMMANDS = array('schedules.getRuns', 'schedules.getWatched', 'schedules.watch', 'schedules.unwatch', 'schedules.notifyOwner', 'schedules.markDocuments');


    /** Командите, които съществуват само в изпълнение на задача */
    const RUN_COMMANDS = array('schedules.notifyOwner', 'schedules.markDocuments');


    /** Командите за самия разговор; в задача по разписание ги спира ai_TaskEngine::FORBIDDEN */
    const DIALOG_COMMANDS = array('dialogs.notify', 'dialogs.share');


    /** Командите, които свързват документ с разговора: прочетен, създаден или променен */
    const LINKS = array('documents.get' => 'source', 'documents.create' => 'created', 'documents.createNote' => 'created', 'documents.createComment' => 'created', 'emails.create' => 'created',
        'documents.addRow' => 'modified', 'documents.addProducts' => 'modified', 'documents.editRow' => 'modified', 'documents.deleteRow' => 'modified', 'documents.edit' => 'modified',
        'batches.setRow' => 'modified', 'documents.changeState' => 'modified', 'documents.merge' => 'modified', 'documents.allocateExpense' => 'modified',
        'documents.distributeToInvoices' => 'modified', 'documents.tag' => 'modified', 'documents.link' => 'modified', 'emails.send' => 'modified',
        'docStatuses.add' => 'modified', 'docStatuses.close' => 'modified');


    /** Секунди без поръчка, след които работникът спира; следващата пуска нов */
    const IDLE = 60;


    /** Най-дългият живот на работника в секунди */
    const MAX_LIFE = 3600;


    /** Паметта, след която се сменя с нов */
    const MAX_MEMORY = 268435456;


    /** Най-големият резултат в байтове; сървърът приема до 4 MB */
    const MAX_RESULT = 2097152;


    /** Дни, в които се пази журналът */
    const KEEP_DAYS = 90;


    /** Хук за тестове: вика се вместо пускането на работник */
    public static $spawnHandler;


    /** Секунди, за които работникът заключва; подновява го, докато работи. Убитият спира опашката най-много толкова */
    const LEASE = 90;


    /** Изпълняваната в този процес поръчка */
    protected static $current;


    /** Въпросът, чиято опашка държи този процес */
    protected static $heldTurnId;


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('turnId', 'key(mvc=aida_Turns,select=id)', 'caption=Въпрос');
        $this->FLD('ref', 'varchar(64)', 'caption=Номер при сървъра,input=none,column=none');
        $this->FLD('userId', 'key(mvc=core_Users,select=nick)', 'caption=Питащ');
        $this->FLD('command', 'varchar(64)', 'caption=Команда');
        $this->FLD('version', 'int', 'caption=Версия,column=none');
        $this->FLD('args', 'blob(16777215,compress)', 'caption=Аргументи,input=none,column=none');
        $this->FLD('state', 'enum(new=Получена,running=Изпълнява се,done=Изпълнена,refused=Отказана)', 'caption=Състояние,notNull,value=new');
        $this->FLD('objects', 'varchar(255)', 'caption=Документи');
        $this->FLD('error', 'varchar(255)', 'caption=Отказ');
        // Само докато сървърът потвърди, че го е получил
        $this->FLD('result', 'blob(16777215,compress)', 'caption=Резултат,input=none,column=none');
        $this->FLD('resultSize', 'fileman_FileSize', 'caption=Обем');
        $this->FLD('duration', 'double(decimals=3)', 'caption=Време (сек.)');
        $this->FLD('deadline', 'datetime', 'caption=Срок,column=none');
        $this->FLD('startedOn', 'datetime', 'caption=Започната');
        $this->FLD('sentOn', 'datetime', 'caption=Предадена');

        $this->setDbUnique('ref');
        $this->setDbIndex('turnId');
        $this->setDbIndex('createdOn');
    }


    // Получаване

    /**
     * Записва поръчките от сървъра и пуска работника, ако има неприключени
     *
     * @param stdClass $turn   записът от aida_Turns
     * @param mixed    $orders списък от ref, command, version, args (JSON) и seconds
     */
    public static function accept($turn, $orders)
    {
        if (!is_array($orders) || !$orders) return;
        foreach ($orders as $order) {
            if (!is_array($order) || !is_string($order['ref'] ?? null) || !preg_match('/^[0-9a-f]{32}$/D', $order['ref'])) continue;
            if (self::fetch(array("#ref = '[#1#]'", $order['ref']), 'id', false)) continue;
            $rec = (object) array('turnId' => $turn->id, 'ref' => $order['ref'], 'userId' => (int) ($turn->params['initiatorId'] ?? 0), 'command' => mb_substr((string) ($order['command'] ?? ''), 0, 64),
                'version' => (int) ($order['version'] ?? 0), 'args' => is_string($order['args'] ?? null) ? $order['args'] : '', 'state' => 'new',
                'deadline' => date('Y-m-d H:i:s', time() + min(3600, max(1, (int) ($order['seconds'] ?? 0)))));
            // Проверката и от друг процес може да я е записала току-що
            self::save($rec, null, 'IGNORE');
        }
        if (self::hasOpen($turn->id)) self::ensureWorker($turn);
    }


    /** Има ли поръчки за изпълнение или резултати за предаване */
    protected static function hasOpen($turnId)
    {
        return (bool) self::fetch(array('#turnId = [#1#] AND #sentOn IS NULL', (int) $turnId), 'id', false);
    }


    /** Изпълнява ли се в момента команда на въпроса */
    public static function isWorking($turnId)
    {
        return (bool) self::fetch(array("#turnId = [#1#] AND #state = 'running'", (int) $turnId), 'id', false) && core_Locks::isLocked(self::getLock($turnId));
    }


    /** Пуска работник, ако няма */
    protected static function ensureWorker($turn)
    {
        if (core_Locks::isLocked(self::getLock($turn->id))) return;
        if (self::$spawnHandler) {
            call_user_func(self::$spawnHandler, (int) $turn->id);

            return;
        }
        try {
            aida_utility_BackgroundRequest::start(toUrl(array(__CLASS__, 'Work', 'turnId' => $turn->id, 'token' => self::getToken($turn)), 'absolute-force'));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Следващата проверка на въпроса опитва пак
            reportException($e);
        }
    }


    protected static function getLock($turnId)
    {
        return 'aida_commands_' . (int) $turnId;
    }


    /** Ключът на хода не излиза в адреса */
    protected static function getToken($turn)
    {
        return hash_hmac('sha256', 'aida_CommandRuns', $turn->turnKey);
    }


    // Работникът

    /** Вход през уеб сървъра: заявката се освобождава веднага */
    public function act_Work()
    {
        $turn = aida_Turns::fetch((int) Request::get('turnId', 'int'), '*', false);
        expect($turn && hash_equals(self::getToken($turn), (string) Request::get('token', 'varchar')));
        core_Session::$mute = true;
        core_App::flushAndClose(false);
        $isChanged = self::work($turn->id);
        // След запис отложените обновявания вече са изпълнени (виж finishWrites())
        if ($isChanged) core_App::exitScript();
        core_App::shutdown(false);
    }


    /**
     * Изпълнява поръчките на въпроса, докато той не приключи
     *
     * @param int $turnId
     *
     * @return bool спрял ли е след запис
     */
    public static function work($turnId)
    {
        if (!self::hold($turnId)) return false;
        self::$heldTurnId = (int) $turnId;
        register_shutdown_function(array(__CLASS__, 'failInterrupted'), (int) $turnId);
        $start = $last = $checked = microtime(true);
        $isChanged = false;
        while (microtime(true) - $start < self::MAX_LIFE && memory_get_usage(true) < self::MAX_MEMORY) {
            if ($rec = self::getNext($turnId)) {
                $isChanged = self::process($rec);
                $last = microtime(true);
                // Отложената работа е свършена и кешовете са стари: продължава нов процес
                if ($isChanged) break;
                continue;
            }
            $now = microtime(true);
            if ($now - $last > self::IDLE) break;
            if ($now - $checked > 1) {
                $checked = $now;
                self::hold($turnId);
                if (aida_Turns::isFinal(aida_Turns::fetch($turnId, 'state', false))) break;
            }
            core_App::setTimeLimit(120);
            // Поръчките идват една след друга; после чакането не бива да товари базата
            usleep($now - $last < 10 ? 50000 : 200000);
        }
        self::release();
        $turn = aida_Turns::fetch($turnId, '*', false);
        // След запис новият работник се зарежда предварително; иначе - само за току-що дошла поръчка
        if ($turn && ($isChanged ? !aida_Turns::isFinal($turn) : self::hasOpen($turnId))) self::ensureWorker($turn);

        return $isChanged;
    }


    /** Заключва опашката на въпроса. Остава и след отложената работа (виж finishWrites()): освобождава се изрично */
    protected static function hold($turnId, $seconds = self::LEASE)
    {
        return core_Locks::obtain(self::getLock($turnId), $seconds, 0, 0, false);
    }


    protected static function release()
    {
        if (!self::$heldTurnId) return;
        core_Locks::release(self::getLock(self::$heldTurnId));
        self::$heldTurnId = null;
    }


    /** Първата неприключена поръчка */
    protected static function getNext($turnId)
    {
        $query = self::getQuery();
        $query->where(array('#turnId = [#1#] AND #sentOn IS NULL', (int) $turnId));
        $query->orderBy('id', 'ASC');
        $query->limit(1);

        return $query->fetch() ?: null;
    }


    /**
     * Изпълнява една поръчка и предава резултата ѝ
     *
     * @return bool променени ли са данни
     */
    protected static function process($rec)
    {
        $isWrite = false;
        if ($rec->state === 'new') {
            $contract = aida_Commands::get($rec->command);
            $isWrite = !empty($contract['write']);
            self::forgetRead();
            $result = self::getRefusal($rec, $contract);
            $isRefused = $result !== null;
            $rec->state = 'running';
            $rec->startedOn = dt::now();
            self::save($rec, 'state,startedOn');
            self::$current = $rec;
            $start = microtime(true);
            if (!$isRefused) {
                $seconds = max(60, strtotime($rec->deadline) - time() + 60);
                core_App::setTimeLimit($seconds);
                self::hold($rec->turnId, $seconds + self::LEASE);
                $result = self::execute($rec);
            }
            $rec->duration = round(microtime(true) - $start, 3);
            $isWrite = $isWrite && !$isRefused;
            if ($isWrite) self::finishWrites($rec);
            self::store($rec, $result, $isRefused);
            self::$current = null;
        } elseif ($rec->state === 'running') {
            // Предишният работник е убит по средата
            self::store($rec, self::getInterrupted($rec));
        }
        self::send($rec);

        return $isWrite;
    }


    /** Отложеното за края на заявката (суми, нишки, индекси) се изпълнява, преди Аида да прочете документа пак */
    protected static function finishWrites($rec)
    {
        if (self::$spawnHandler) return;
        $sudo = core_Users::sudo($rec->userId);
        try {
            core_Cls::shutdown();
        } catch (Throwable $e) {
            // Записът е направен: неуспешното обновяване не го отменя
            reportException($e);
        } finally {
            core_Users::exitSudo($sudo);
        }
    }


    /** Прочетеното при предишната команда може вече да е променено от друг */
    protected static function forgetRead()
    {
        foreach ((array) cls::getSingletons() as $mvc) {
            if ($mvc instanceof core_Mvc) $mvc->_cachedRecords = array();
        }
    }


    /** Причината поръчката да не се изпълни; null - няма */
    protected static function getRefusal($rec, $contract)
    {
        $turn = aida_Turns::fetch($rec->turnId, '*', false);
        if (!$turn || $turn->cancelOn || aida_Turns::isFinal($turn)) return aida_Commands::error('unavailable', 'The question was stopped. Nothing was executed.');
        if (strtotime($rec->deadline) <= time()) return aida_Commands::error('unavailable', 'The command came too late. Nothing was executed.');
        if (($limit = self::getLimit($rec->command, $contract)) !== null) {
            return aida_Commands::error('forbidden', 'The administrator of this system does not allow Aida ' . self::LIMITS[$limit] . '. Nothing was executed.', array('reason' => 'not_allowed_here'));
        }
        // Задача се записва само с потвърждение от собственика в самия разговор
        if ($contract && in_array($rec->command, aida_TaskProposals::COMMANDS, true) && !empty(json_decode($rec->args, true)['save'])) {
            return aida_Commands::error('forbidden', 'A task is saved only after its owner confirms it. Nothing was executed.');
        }
        if ($turn->kind !== 'task' && in_array($rec->command, self::RUN_COMMANDS, true)) return aida_Commands::error('forbidden', 'Only a scheduled run can do this. Nothing was executed.');
        $user = core_Users::fetch($rec->userId);

        return $user && $user->state === 'active' ? null : aida_Commands::error('forbidden', 'The asking user is not active. Nothing was executed.');
    }


    /** Настройката, която забранява командата; null - разрешена е */
    protected static function getLimit($command, $contract)
    {
        if (empty($contract['write'])) return null;
        $limit = in_array($command, self::SENDING, true) || !empty($contract['sends']) ? 'SEND' : (in_array($command, self::DELETING, true) ? 'DELETE' : 'CHANGE');

        return aida_Setup::get('ALLOW_' . $limit) === 'no' ? $limit : null;
    }


    /**
     * Командите, които тук може да се изпълнят, с версиите им - без липсващите пакети и забраненото
     *
     * @return int[]
     */
    public static function getAvailable()
    {
        $commands = array();
        foreach (glob(__DIR__ . '/command/*.class.php') as $file) {
            $class = 'aida_command_' . basename($file, '.class.php');
            if (!cls::load($class, true)) continue;
            foreach (array_keys(cls::get($class)->getCommands()) as $name) {
                $contract = aida_Commands::get($name);
                if (self::getLimit($name, $contract) !== null) continue;
                foreach (arr::make($contract['packs'] ?? '', true) as $pack) {
                    if (!core_Packs::isInstalled($pack)) continue 2;
                }
                $commands[$name] = (int) $contract['version'];
            }
        }
        ksort($commands);

        return $commands;
    }


    /** Самото изпълнение с правата на питащия */
    protected static function execute($rec)
    {
        $args = json_decode($rec->args, true);
        if (!is_array($args)) return aida_Commands::error('invalid_params', 'The arguments are not valid JSON.');
        self::nameCommands();
        $actorSudo = null;
        $sudo = core_Users::sudo($rec->userId);
        try {
            $turn = aida_Turns::fetch($rec->turnId, '*', false);
            if ($turn->kind === 'task') ai_TaskEngine::authorizeTool($turn->id, $rec->command, $args);
            aida_SendConsent::check($turn, self::getDialogId($turn), $rec->command, $args);
            if ($turn->kind === 'task') {
                if (in_array($rec->command, self::TASK_COMMANDS, true)) $args = array('taskId' => (int) $turn->taskId) + $args;
                if (in_array($rec->command, self::RUN_COMMANDS, true)) $args = array('source' => (int) $turn->id) + $args;
                // Резултатът на задачата стига до колегите със самия статус
                if ($rec->command === 'docStatuses.add') $args['quiet'] = true;
                aida_TaskGrants::set(aida_TaskGrants::forRun($turn));
                $actor = aida_TaskGrants::actorFor($rec->command, $args);
                if ($actor === false) return aida_Commands::error('forbidden', 'author: not a colleague that the scheduled task allows. Nothing was executed.');
                if ($actor) $actorSudo = core_Users::sudo($actor);
            } elseif ($rec->command === 'docStatuses.add') {
                $args += array_filter(array('dialogId' => self::getDialogId($turn)));
            } elseif (in_array($rec->command, self::DIALOG_COMMANDS, true)) {
                // Само разговорът на въпроса, каквото и да е поискал сървърът
                $args = array('dialogId' => self::getDialogId($turn), 'key' => $rec->ref) + $args;
            } elseif (in_array($rec->command, array('presentations.find', 'presentations.archive'), true)) {
                $args = array('folderId' => self::getFolderId($turn)) + $args;
            }
            $res = aida_Commands::fromProtection(aida_Protection::run($rec->command, function () use ($rec, $args, $turn) {
                return aida_Commands::run($rec->command, (int) $rec->version, $args, self::getContext($rec, $turn));
            }));
            if (!is_array($res)) return aida_Commands::error('internal', 'The command returned no data.', self::getOutcome($rec));
            if (isset($res['question']) && in_array($rec->command, aida_TaskProposals::COMMANDS, true)) {
                aida_TaskProposals::remember($turn->id, $rec->command, $rec->version, $args, $res['question']);
            }
            aida_utility_DeferredUpdates::flush();
            if ($actorSudo !== null) {
                core_Users::exitSudo($actorSudo);
                $actorSudo = null;
            }
            self::link($rec, $turn, $args, $res);

            return self::describeFile($res);
        } catch (aida_exception_Refusal $e) {
            return aida_Commands::error('forbidden', $e->getMessage() . ' Nothing was executed.');
        } catch (core_exception_Redirect $e) {
            return aida_Commands::error('failed', 'The system asked for another screen instead of finishing the command.', self::getOutcome($rec));
        } catch (Throwable $e) {
            reportException($e);

            // Текстът на вътрешна грешка може да носи данни, до които питащият няма достъп
            return aida_Commands::error('internal', 'The command failed in the system of the user (' . get_class($e) . ').', self::getOutcome($rec));
        } finally {
            if ($actorSudo !== null) core_Users::exitSudo($actorSudo);
            aida_TaskGrants::set(null);
            core_Users::exitSudo($sudo);
        }
    }


    /** Каквото командите получават от самата инсталация, а не от сървъра (виж aida_Commands::run()) */
    protected static function getContext($rec, $turn)
    {
        $source = function () use ($turn) {
            $dialogId = self::getDialogId($turn);
            $active = $dialogId ? ai_DialogTurns::getActiveTurn($dialogId) : null;

            return array('sourceSessionId' => null, 'sourceDialogId' => $dialogId, 'sourceTurnId' => $active->id ?? null);
        };

        return array('userId' => (int) $rec->userId, 'addedRoles' => aida_ReadAccess::addedRoles(), 'requestKey' => 'order|' . $rec->ref,
            'types' => array('readOnlyTypes' => array('aida_ReadAccess', 'readOnlyListTypes'), 'withoutReadOnly' => array('aida_ReadAccess', 'withoutReadOnly'),
                'masterTypes' => array('ai_Dialogs', 'ai_Memories', 'ai_ScheduledTasks')),
            'throughAida' => array('ai_DialogReferences', 'restrictToAida'), 'reactivationChecks' => 'ai_CompanyReactivations',
            'conversation' => function () use ($turn) {
                $dialogId = self::getDialogId($turn);
                if (!$dialogId) return array('error' => 'No current conversation.', 'reason' => 'not_available');

                return array('classId' => (int) core_Classes::getId('ai_Dialogs'), 'objectId' => $dialogId);
            },
            // Файловете минават по връзката на самия въпрос
            'transfer' => function ($operation, $params) use ($turn) { return aida_Servers::call($operation, array('turnKey' => $turn->turnKey) + $params, $turn->serverId ?? null); },
            'fileDrafts' => 'ai_FileDrafts', 'memories' => 'ai_Memories', 'memorySource' => $source, 'noteSources' => array(array('ai_Briefs', 'getNotes'), array('ai_Memories', 'getNotes'), array('aida_utility_ObjectNotes', 'getStatusNotes')),
            'scheduledTasks' => array('ai_ScheduledTasks', 'ai_ScheduledTaskRuns'), 'dialogs' => array('ai_Dialogs', 'ai_DialogTurns', 'ai_DialogComments', 'ai_Reports'),
            'identity' => array('aidaId' => array('aida_ServiceUser', 'getId'), 'authorId' => array('aida_TaskGrants', 'authorId')),
            'visuals' => array('ai_VisualGroups', 'ai_VisualMaterials'), 'presentations' => 'presentation_Register', 'rowImports' => 'ai_DealDetailImports',
            // Остава време и за сумите, и за отговора
            'stopAt' => microtime(true) + min(180, max(1, strtotime($rec->deadline) - time() - 30)));
    }


    /** Сесията на въпроса, чиято команда се изпълнява в този процес, с номера ѝ при сървъра */
    public static function getCurrentSessionId()
    {
        return self::$current ? (int) aida_Turns::fetchField(self::$current->turnId, 'sessionId', false) ?: null : null;
    }


    /** Разговорът на въпроса */
    protected static function getDialogId($turn)
    {
        $dialog = $turn->sessionId ? ai_Dialogs::fetchBySession($turn->sessionId) : null;

        return (int) ($dialog->id ?? 0) ?: null;
    }


    /** Папката, от която е зададен въпросът */
    protected static function getFolderId($turn)
    {
        $dialogId = self::getDialogId($turn);
        $active = $dialogId ? ai_DialogTurns::getActiveTurn($dialogId) : null;

        return (int) ($active->context['folderId'] ?? 0) ?: null;
    }


    /** Съветите в текстовете наричат другите команди така, че сървърът да ги познае (виж aida_Commands::name()) */
    protected static function nameCommands()
    {
        if (aida_Commands::$names) return;
        foreach (array_keys(self::getAvailable()) as $command) aida_Commands::$names[$command] = '{{cmd:' . $command . '}}';
        aida_Commands::$names['files.view'] = '{{cmd:files.view}}';
    }


    /** Името и размерът на създадения файл: сървърът няма откъде да ги вземе */
    protected static function describeFile($res)
    {
        if (is_string($res['fileHandle'] ?? null) && ($file = fileman_Files::fetchByFh($res['fileHandle']))) {
            $res += array('fileName' => $file->name, 'size' => isset($file->fileLen) ? (int) $file->fileLen : null);
        }

        return $res;
    }


    /** Записва документите в журнала и ги свързва с разговора */
    protected static function link($rec, $turn, $args, $res)
    {
        $handles = array();
        foreach (array($args, $res, $res['document'] ?? null, $res['error']['data']['document'] ?? null) as $data) {
            foreach (array('docHandle', 'masterHandle', 'handle') as $key) {
                if (is_string($data[$key] ?? null) && trim($data[$key]) !== '') $handles[trim($data[$key])] = trim($data[$key]);
            }
        }
        $rec->objects = mb_substr(implode(', ', $handles), 0, 255) ?: null;
        $kind = self::LINKS[$rec->command] ?? null;
        $isCreated = isset($res['error']['data']['document']);
        if (!$kind || (isset($res['error']) && !$isCreated) || ($kind === 'modified' && ($res['changed'] ?? null) === false)
            || (!empty($res['needsConfirmation']) && $kind !== 'source')) return;
        try {
            if ($turn->kind === 'task') {
                ai_TaskEngine::collectReferences($turn->id, $kind, array_values($handles), $args);

                return;
            }
            if (!$turn->sessionId) return;
            if ($kind === 'source') {
                ai_DialogReferences::observeContainer($turn->sessionId, $res['containerId'] ?? null, $res['version'] ?? null);
            }
            $related = $rec->command === 'documents.link' && is_string($res['targetDocHandle'] ?? null) ? array($res['targetDocHandle']) : array();
            ai_DialogReferences::collect($turn->sessionId, $kind, array_values($handles), $kind !== 'source', $args, $related);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Командата е изпълнена: липсващата връзка не я прави неуспешна
            reportException($e);
        }
    }


    /** Прекъсната или неуспешна записваща команда може да е записала нещо */
    protected static function getOutcome($rec)
    {
        $contract = aida_Commands::get($rec->command);

        return empty($contract['write']) ? array() : array('writeOutcome' => 'unknown');
    }


    protected static function getInterrupted($rec)
    {
        $outcome = self::getOutcome($rec);

        return aida_Commands::error('internal', 'The command was interrupted.' . ($outcome ? ' It may have saved something. Read the current state before any new write.' : ''), $outcome);
    }


    /** Записва резултата, преди да е изпратен */
    protected static function store($rec, $result, $isRefused = false)
    {
        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false || strlen($json) > self::MAX_RESULT) {
            $result = aida_Commands::error('failed', $json === false ? 'The result cannot be sent.' : 'The result is too large to be sent. Ask for a smaller part of the data.', self::getOutcome($rec));
            $json = json_encode($result);
        }
        $rec->state = $isRefused ? 'refused' : 'done';
        $rec->result = $json;
        $rec->resultSize = strlen($json);
        $rec->error = isset($result['error']) ? mb_substr((string) ($result['error']['message'] ?? ''), 0, 255) : null;
        self::save($rec, 'state,result,resultSize,error,objects,duration');
    }


    /** Предава резултата на сървъра и след потвърждението маха копието му */
    protected static function send($rec, $retry = aida_Turns::RETRY)
    {
        $turn = aida_Turns::fetch($rec->turnId, 'turnKey,serverId', false);
        $result = array('ref' => $rec->ref, 'result' => $rec->result) + self::getFolderMemory($rec);
        for ($attempt = 0; ; $attempt++) {
            $res = aida_Servers::call('commands.results', array('turnKey' => $turn->turnKey ?? '', 'results' => array($result)), $turn->serverId ?? null);
            // Окончателен отказ: сървърът вече не чака резултата
            if (empty($res['error']['retryable'])) break;
            if ($attempt >= count($retry)) return;
            core_App::setTimeLimit(120);
            sleep($retry[$attempt]);
        }
        $rec->sentOn = dt::now();
        $rec->result = null;
        $args = json_decode((string) $rec->args, true);
        // Паролата на архив не остава в журнала
        if (isset($args['password'])) $rec->args = json_encode(array_diff_key($args, array('password' => 1)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::save($rec, 'sentOn,result,args');
    }


    /** Бележките за папка, чиято корица Аида е прочела */
    protected static function getFolderMemory($rec)
    {
        if ($rec->command !== 'folders.getCover' || $rec->error !== null || $rec->state !== 'done') return array();
        $handle = json_decode($rec->args, true)['folderHandle'] ?? '';
        if (!preg_match('/^#F([1-9][0-9]*)$/iD', trim($handle), $match)) return array();
        try {
            $memory = aida_Turns::addFolder($rec->turnId, (int) $match[1]);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Без бележките резултатът пак е верен
            reportException($e);
            $memory = array();
        }

        return $memory ? array('memory' => $memory) : array();
    }


    /** Спрял по средата процес връща отговор, вместо сървърът да чака до срока (shutdown функция) */
    public static function failInterrupted($turnId)
    {
        if (self::$heldTurnId !== $turnId) return;
        if ($rec = self::$current) {
            self::$current = null;
            self::store($rec, self::getInterrupted($rec));
            self::send($rec, array());
        }
        self::release();
    }


    // Списъкът

    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->query->orderBy('id', 'DESC');
    }


    /** Документите са с имената си; номерът остава само за недостъпните */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (empty($rec->objects)) return;
        $links = array();
        foreach (explode(', ', $rec->objects) as $handle) {
            $document = preg_match('/^#[A-Za-z]+\d+$/D', $handle) ? doc_Containers::getDocumentByHandle($handle) : null;
            $links[] = $document && $document->haveRightFor('single') ? (string) $document->getLink(false) : type_Varchar::escape($handle);
        }
        $row->objects = implode('<br>', $links);
    }


    // Поддръжка

    /** Чисти стария журнал и резултатите, които никой вече не чака */
    public function cron_Maintain()
    {
        $query = self::getQuery();
        $query->where(array("#sentOn IS NULL AND #deadline < '[#1#]'", dt::addDays(-1)));
        $query->limit(500);
        while ($rec = $query->fetch()) {
            if ($rec->state === 'new' || $rec->state === 'running') $rec->state = 'refused';
            $rec->sentOn = dt::now();
            $rec->result = null;
            self::save($rec, 'state,sentOn,result');
        }
        self::delete(array("#createdOn < '[#1#]'", dt::addDays(-self::KEEP_DAYS)));
    }
}
