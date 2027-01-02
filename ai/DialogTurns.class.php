<?php


/**
 * Ходове на диалозите с Аида: един ход е въпрос на потребителя, изпълнението му и отговорът.
 *
 * Записът се създава още при изпращането на въпроса (ask()), преди старта на изпълнението,
 * затова при прекъсване въпросът и състоянието му остават видими. Изпълнението върви на фон
 * - в отделен PHP процес или в HTTP заявка към сървъра (настройка AI_CHAT_TRANSPORT) - с
 * правата на питащия потребител (execute()). Пълната техническа история (системни промптове,
 * инструменти, подагенти) е в llm_Sessions/llm_Messages на диалога - questionMessageId/
 * answerMessageId сочат точните съобщения на въпроса и отговора, за да може отговорът да се
 * възстанови оттам без евристики по ролята на съобщението (като потребителски се записват и
 * заредените умения, и резултатите от подагентите).
 *
 * Жизнен цикъл на хода: pending (записан, чака работник) → running → completed | failed |
 * cancelled. Спирането (cancel()) отказва LLM сесията - работникът спира при следващата
 * безопасна стъпка; cron_Maintain() приключва ходове с умрял или нестартирал работник и
 * възстановява отговора от сесията, ако тя е завършила без ходът да бъде приключен.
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
class ai_DialogTurns extends core_Detail
{
    const PUBLIC_ERROR = 'Възникна проблем при изпълнението. Свържете се с поддръжката.';

    /** Enforce denial before requireRole(), which permits debug overrides. */
    public static function requireRightFor($action, $rec = null, $userId = null, $retUrl = null)
    {
        if (!static::haveRightFor($action, $rec, $userId) && parent::haveRightFor($action, $rec, $userId)) error('403 Недостъпен ресурс');

        return parent::requireRightFor($action, $rec, $userId, $retUrl);
    }

    public static function haveRightFor($action, $rec = null, $userId = null)
    {
        $record = is_object($rec) ? $rec : ($rec ? self::fetch($rec, '*', false) : null);
        $dialog = !empty($record->dialogId) ? ai_Dialogs::fetch($record->dialogId, '*', false) : null;
        if ($dialog && !ai_Dialogs::canAccessCeoDialog($dialog, $userId)) return false;

        return parent::haveRightFor($action, $rec, $userId);
    }



    /**
     * Секунди, в които работникът трябва да е поел ход "чака изпълнение"
     */
    const START_TIMEOUT = 180;


    /**
     * Секунди след края на сесията, след които ход "изпълнява се" се приключва от нея
     */
    const FINISH_GRACE = 60;


    /**
     * Секунди над срока на хода, след които работещ ход без приключила сесия се смята за прекъснат
     */
    const OVERRUN_GRACE = 300;


    /**
     * Агентът, който дава тема на нов разговор паралелно с отговора (виж startSubject())
     */
    const SUBJECT_AGENT = 'DialogSubjectAgent';


    /**
     * Секунди за цялото изпълнение на агента за темата
     */
    const SUBJECT_TIMEOUT = 60;


    /**
     * Секунди, които се чакат за темата след готов отговор, преди ходът да приключи без нея
     */
    const SUBJECT_WAIT = 3;


    /**
     * Полетата, чийто текст може да е много дълъг (напр. поставен цял файл)
     */
    const LONG_TEXT_FIELDS = array('question', 'answer', 'error');


    /**
     * Стартиране на работника от тестовете: callable($turn) вместо реален процес/заявка
     */
    public static $spawnHandler;


    /**
     * Име на поле от модела, външен ключ към мастър записа
     */
    public $masterKey = 'dialogId';


    /**
     * Заглавие на мениджъра
     */
    public $title = 'Ходове на диалози';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Ход';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_Modified, ai_Wrapper, plg_Sorting';


    /**
     * Кой може да разглежда списъка - самостоятелно само видимите диалози (виж
     * on_AfterPrepareListFilter()), в сингъла на диалога правата са проверени от мастера
     */
    public $canList = 'debug';


    /**
     * Ходовете се създават само от кода (виж ask())
     */
    public $canAdd = 'no_one';


    /**
     * Ходовете се променят само от кода
     */
    public $canEdit = 'no_one';


    /**
     * Ходовете не се трият
     */
    public $canDelete = 'no_one';


    /**
     * Без бутон "Нов запис" в детайла
     */
    public $listAddBtn = false;


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'dialogId, no, state, question, answer, error, createdBy, createdOn=Времена, waitSecs, runSecs';


    /**
     * Над толкова знака се показва само началото на текста (виж on_BeforeGetVerbal())
     */
    public $textLimit = 20000;


    /** Ключовете се пазят в ходовете: първите пет запазват досегашното си значение. */
    const RUN_MINUTES = array(2, 3, 5, 10, 15, 0.5, 1, 20, 30, 60, 90);


    /** Закръгля общия лимит нагоре; без настройка в агента избира 10 минути. */
    public static function getDefaultTimeStep()
    {
        $agentTimeout = ai_DialogEngine::getAgentRunSeconds();
        if ($agentTimeout <= 0) return 3;
        // Поне минута по подразбиране, за да има и по-кратък избор от 30 секунди.
        $timeout = max(60, min(self::getTurnTimeout(null), $agentTimeout));
        $options = self::RUN_MINUTES;
        asort($options, SORT_NUMERIC);
        foreach ($options as $step => $minutes) {
            if ($minutes * 60 >= $timeout) return $step;
        }

        return count(self::RUN_MINUTES) - 1;
    }


    /** Разширява обичайната скала само за съседите на началния или запазения избор. */
    public static function getTimeOptions($defaultStep, $selectedStep = null)
    {
        $options = self::RUN_MINUTES;
        $selectedStep = isset($options[$selectedStep]) ? (int) $selectedStep : $defaultStep;
        // При 10 минути запазваме пет позиции с избора по средата.
        if ($selectedStep === 3) return array(0 => 2, 2 => 5, 3 => 10, 4 => 15, 7 => 20);
        asort($options, SORT_NUMERIC);
        $keys = array_keys($options);
        $position = array_search($selectedStep, $keys, true);
        $min = min(2, $options[$keys[max(0, $position - 1)]]);
        $max = max(15, $options[$keys[min(count($keys) - 1, $position + 1)]]);

        return array_filter($options, function ($minutes) use ($min, $max) { return $minutes >= $min && $minutes <= $max; });
    }


    /** Проверява допустимите стойности, преди да запише избора на потребителя. */
    public static function normalizeRunSettings($settings)
    {
        $result = array();
        foreach (array('time', 'effort') as $key) {
            $value = is_array($settings) ? ($settings[$key] ?? ($key === 'time' ? 3 : 2)) : null;
            $allowed = $key === 'time' ? array_keys(self::RUN_MINUTES) : array(0, 1, 2, 3, 4);
            if (!in_array($value, $allowed, true) && !in_array($value, array_map('strval', $allowed), true)) {
                error('Невалидни настройки за време или усилие');
            }
            $result[$key] = (int) $value;
        }

        return $result;
    }


    /** The worker and stale-turn recovery must use the same selected budget. */
    public static function getTurnTimeout($turn, $default = null)
    {
        $step = $turn->runSettings['time'] ?? null;
        if ($step !== null && isset(self::RUN_MINUTES[$step])) return (int) (self::RUN_MINUTES[$step] * 60);

        return $default ?? max(60, (int) ai_DialogEngine::getConfig('CHAT_TURN_TIMEOUT', 600));
    }


    /** Описание на модела */
    public function description()
    {
        $this->FLD('dialogId', 'key(mvc=ai_Dialogs)', 'caption=Диалог, input=none, silent');
        $this->FLD('no', 'int', 'caption=№, input=none');
        $this->FLD('externalUsage', 'enum(yes=Да)', 'caption=Външно потребление,input=none,column=none,single=none');
        $this->FLD('question', 'richtext(rows=6, bucket=aiDialogs, libraryMediaFrames=yes)', 'caption=Въпрос, input=none');
        $this->FLD('answer', 'richtext(rows=10, bucket=aiDialogs, libraryMediaFrames=yes)', 'caption=Отговор, input=none');
        $this->FLD('suggestion', 'text', 'caption=Следващи въпроси,input=none,column=none');
        $this->FLD('speech', 'text', 'caption=Отговор за слушане,input=none,column=none');
        $this->FLD('inputMode', 'enum(text=Текст,voice=Глас)', 'caption=Вход,input=none,column=none,notNull,value=text');
        $this->FLD('speechReply', 'enum(no=Не,yes=Да)', 'caption=Озвучаване на отговора,input=none,column=none,notNull,value=no');
        $this->FLD('changeNotice', 'text', 'caption=Променени документи,input=none,column=none');
        // waiting - Аида е задала въпрос и чака отговора на потребителя; отговорът
        // е следващият ход (answerTo сочи този)
        $this->FLD('state', 'enum(pending=Чака изпълнение, running=Изпълнява се, waiting=Чака отговор, completed=Готов, failed=Грешка, cancelled=Спрян)', 'caption=Състояние, notNull, value=pending, input=none');
        $this->FLD('error', 'text', 'caption=Грешка, input=none');

        // Въпросът към потребителя: question, options, allowFreeText, toolCallId
        // (незатвореното извикване, което отговорът затваря)
        $this->FLD('ask', 'blob(serialize, compress)', 'caption=Въпрос към потребителя, input=none, column=none');

        // Ходът с въпроса на Аида, на който този ход отговаря
        $this->FLD('answerTo', 'key(mvc=ai_DialogTurns, allowEmpty)', 'caption=Отговор на, input=none, column=none');

        // Резюмето, с което Аида е компактирала историята в този ход
        $this->FLD('summary', 'text', 'caption=Резюме, input=none, column=none');

        // The API credential is independent of the worker's internal claim secret.
        $this->FLD('mcpTokenId', ai_DialogEngine::getKeyType('token'), 'caption=MCP токън,input=none,column=none,single=none');

        // Ключ от формата - повторно изпращане (двойно натискане, повторена мрежова заявка)
        // намира съществуващия ход, вместо да създаде втори (виж setDbUnique по-долу)
        $this->FLD('clientKey', 'varchar(64)', 'caption=Ключ на заявката, input=none, column=none');

        // Непредвидим ключ, с който работникът поема хода (виж act_Run()/cli_run())
        $this->FLD('runToken', 'varchar(64)', 'input=none, column=none, single=none');

        // Проверените идентификатори (документ, нишка, папка, екран), с които е зададен
        // въпросът - пазят се към всеки ход, защото контекстът може да се смени в разговора
        $this->FLD('context', 'blob(serialize, compress)', 'caption=Контекст, input=none, column=none');
        $this->FLD('runSettings', 'blob(serialize, compress)', 'caption=Настройки на изпълнението,input=none,column=none');

        // Точните технически съобщения на въпроса и отговора в llm_Messages
        $this->FLD('questionMessageId', ai_DialogEngine::getKeyType('message'), 'caption=Съобщение->Въпрос, input=none, column=none');
        $this->FLD('answerMessageId', ai_DialogEngine::getKeyType('message'), 'caption=Съобщение->Отговор, input=none, column=none');

        $this->FLD('startedOn', 'datetime(format=smartTime)', 'caption=Начало, input=none');
        $this->FLD('finishedOn', 'datetime(format=smartTime)', 'caption=Край, input=none');
        // За дебъг списъка: секунди от записа на въпроса до старта на работника и на самото изпълнение
        $this->FNC('waitSecs', 'int', 'caption=Изчакване (s), column=none');
        $this->FNC('runSecs', 'int', 'caption=Изпълнение (s), column=none');

        $this->setDbUnique('dialogId, no');
        $this->setDbUnique('dialogId, clientKey');
        $this->setDbIndex('clientKey');
        $this->setDbIndex('state');
    }


    /**
     * Общ обхват за броячите в портала и отчета, без автоматични ходове и разклонения.
     * Извикващият проверява правата за личното или фирменото обобщение.
     *
     * @param string $from Начало, включително
     * @param string $to Край, изключително
     * @param int|null $userId null за всички потребители
     * @param bool $companyOnly Само въпроси, отнесени към фирмата при създаването.
     * @return core_Query
     */
    public static function getQuestionsQuery($from, $to, $userId = null, $companyOnly = false)
    {
        $query = self::getQuery();
        $query->where(array("#createdOn >= '[#1#]' AND #createdOn < '[#2#]'", $from, $to));
        $query->where('#createdBy > 0');
        if ($companyOnly) $query->where('#externalUsage IS NULL');
        if ($userId !== null) $query->where(array('#createdBy = [#1#]', (int) $userId));
        $query->where("(#clientKey IS NULL OR (#clientKey NOT LIKE 'default-%' AND #clientKey NOT LIKE 'fork-%'))");

        return $query;
    }


    private const TERMINAL_STATES = array('completed', 'failed', 'cancelled', 'waiting');


    /**
     * Приключил ли е ходът - никой работник не работи по него: успешно, неуспешно, спрян
     * или спрял на въпрос към потребителя (waiting - отговорът е нов ход)
     *
     * @param string|null $state
     *
     * @return bool
     */
    public static function isTerminal($state)
    {
        return in_array($state, self::TERMINAL_STATES, true);
    }


    /**
     * Отвореният въпрос на Аида към потребителя: последният ход на разговора, ако чака отговор
     *
     * @param int $dialogId
     *
     * @return stdClass|null
     */
    public static function getWaitingTurn($dialogId)
    {
        $last = self::getLastTurn($dialogId);

        return ($last && ($last->state ?? null) === 'waiting') ? $last : null;
    }


    /**
     * Ходовете на диалога по реда им
     *
     * @param int $dialogId
     *
     * @return array  id => запис
     */
    public static function getTurns($dialogId)
    {
        $turns = array();
        $query = self::getQuery();
        $query->where(array('#dialogId = [#1#]', (int) $dialogId));
        $query->orderBy('no', 'ASC');
        while ($rec = $query->fetch()) {
            $turns[$rec->id] = $rec;
        }

        return $turns;
    }


    /**
     * Следващият пореден номер на ход в диалога
     *
     * @param int $dialogId
     *
     * @return int
     */
    public static function getNextNo($dialogId)
    {
        $max = 0;
        foreach (self::getTurns($dialogId) as $rec) {
            $max = max($max, (int) ($rec->no ?? 0));
        }

        return $max + 1;
    }


    /**
     * Последният ход на разговора (по номер)
     *
     * @param int $dialogId
     *
     * @return stdClass|null
     */
    public static function getLastTurn($dialogId)
    {
        $query = self::getQuery();
        $query->where(array('#dialogId = [#1#]', (int) $dialogId));
        $query->orderBy('no', 'DESC');
        $query->orderBy('id', 'DESC');
        $query->limit(1);

        return $query->fetch() ?: null;
    }


    /**
     * Повторен опит: същият въпрос и контекст като нов ход - само за последния ход на
     * разговора и само ако той е неуспешен или спрян
     *
     * @param int $turnId
     *
     * @return stdClass  Новият ход
     */
    public static function retry($turnId)
    {
        $turn = self::fetch((int) $turnId, '*', false);
        if (!$turn) {
            error('Липсва ход');
        }
        if (!in_array($turn->state ?? null, array('failed', 'cancelled'), true)) {
            error('Само неуспешен или спрян въпрос може да се повтори');
        }
        $last = self::getLastTurn($turn->dialogId ?? null);
        if (!$last || (int) ($last->id ?? 0) !== (int) ($turn->id ?? 0)) {
            error('Може да се повтори само последният въпрос');
        }

        // Отговор на въпрос на Аида се повтаря пак като отговор на същия въпрос
        return self::ask($turn->dialogId ?? null, $turn->question ?? '', (array) ($turn->context ?? array()), 'retry-' . ($turn->id ?? ''), array('answerTo' => $turn->answerTo ?? null, 'forceAnswer' => true, 'inputMode' => $turn->inputMode ?? 'text', 'speechReply' => $turn->speechReply ?? 'no', 'runSettings' => $turn->runSettings ?? null));
    }


    /**
     * Известие до собственика и споделените потребители, че Аида е отговорила (или не е
     * успяла). bgerp_Notifications пропуска текущия потребител, затова под sudo (в работника)
     * питащият остава за notifyOwner() след излизането от sudo
     *
     * @param stdClass $turn
     * @param stdClass $dialog
     * @param bool     $onlyOwner
     * @param array    $skipUsers  Без тези потребители
     *
     * @return array  Потребителите, до които е изпратено известие
     */
    protected static function notify($turn, $dialog, $onlyOwner = false, $skipUsers = array())
    {
        $sent = array();
        if (!class_exists('bgerp_Notifications') || !$dialog || !in_array($turn->state ?? null, array('completed', 'failed', 'waiting'), true)) {

            return $sent;
        }
        $subject = trim((string) ($dialog->subject ?? '')) !== '' ? $dialog->subject : tr('Разговор');
        $failed = $turn->state === 'failed';
        $asking = $turn->state === 'waiting';
        $owner = (int) ($dialog->createdBy ?? 0);
        if (ai_DialogAccess::isPartner($dialog->id ?? null)) {
            // Партньорът отваря разговора си в портала; причината за неуспеха не е за него
            if (in_array($owner, array_map('intval', $skipUsers), true)) return $sent;
            bgerp_Notifications::add(($asking ? '|Аида има въпрос към вас в|*' : '|Аида ви отговори в|*') . " „{$subject}“", array('ai_PartnerDialogs', 'single', $dialog->id), $owner);

            return array($owner);
        }
        foreach (self::getRecipients($dialog, $onlyOwner) as $userId) {
            if (in_array($userId, array_map('intval', $skipUsers), true)) {
                continue;
            }
            // На питащия - „ви отговори“; на споделените - „отговори“
            if ($userId === $owner) {
                $msg = $failed ? '|Аида не успя да ви отговори в|*' : ($asking ? '|Аида има въпрос към вас в|*' : '|Аида ви отговори в|*');
            } else {
                $msg = $failed ? '|Аида не успя да отговори в|*' : ($asking ? '|Аида има въпрос в|*' : '|Аида отговори в|*');
            }
            if (ai_DialogExtras::notify($msg . " „{$subject}“", array('ai_Dialogs', 'single', $dialog->id ?? null), $userId, $failed ? 'warning' : null)) {
                $sent[] = $userId;
            }
        }

        return $sent;
    }


    /**
     * Получателите на известията за разговора: собственикът и (без $onlyOwner) споделените
     *
     * @param stdClass $dialog
     * @param bool     $onlyOwner
     *
     * @return array
     */
    protected static function getRecipients($dialog, $onlyOwner = false)
    {
        $users = array((int) ($dialog->createdBy ?? 0));
        if (!$onlyOwner && !empty($dialog->sharedUsers)) {
            $users = array_merge($users, array_map('intval', (array) keylist::toArray($dialog->sharedUsers)));
        }

        return array_values(array_filter(array_unique($users)));
    }


    /**
     * Известието „Аида има въпрос“ до получателите, които още не са го получили; всеки веднъж
     * (ask.notified). Веднага след въпроса - само до тези, които не са пред разговора (виж
     * ai_Dialogs::isWatching()); след AI_CHAT_ASK_NOTIFY_DELAY без отговор - до всички
     *
     * @param stdClass $turn    Ходът с въпроса
     * @param stdClass $dialog
     * @param bool     $onlyAway
     */
    protected static function notifyQuestion($turn, $dialog, $onlyAway)
    {
        $ask = (array) ($turn->ask ?? array());
        $notified = (array) ($ask['notified'] ?? array());
        $skip = array_keys($notified);
        foreach (self::getRecipients($dialog) as $userId) {
            // Известията пропускат текущия потребител - той остава за следващия опит
            if ($userId === (int) core_Users::getCurrent() || ($onlyAway && ai_Dialogs::isWatching($dialog->id, $userId))) {
                $skip[] = $userId;
            }
        }
        $sent = self::notify($turn, $dialog, false, $skip);
        if (!$sent) {

            return;
        }
        foreach ($sent as $userId) {
            $notified[$userId] = dt::now();
        }
        $turn->ask = array('notified' => $notified) + $ask;
        self::save($turn, 'ask');
    }


    /**
     * Известието до питащия след края на хода - извън sudo (виж notify()); за въпрос на Аида -
     * до всички, които не са пред разговора
     *
     * @param int $turnId
     */
    protected static function notifyOwner($turnId)
    {
        $turn = self::fetch((int) $turnId, '*', false);
        if (!$turn || !self::isTerminal($turn->state ?? null) || !($dialog = ai_Dialogs::fetch($turn->dialogId, '*', false))) {

            return;
        }
        if ($turn->state === 'waiting') {
            self::notifyQuestion($turn, $dialog, true);
        } else {
            self::notify($turn, $dialog, true);
        }
    }


    /**
     * Аида е „активна“, докато работи по ход, и след като отговори - никът ѝ се оцветява като на
     * работещ потребител (виж ai_VirtualUser::touchActivity()); грешка тук не спира хода
     */
    protected static function markAidaActive()
    {
        try {
            ai_DialogExtras::touchAida();
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
        }
    }


    /**
     * Ходът в диалога, който още не е приключил
     *
     * @param int $dialogId
     *
     * @return stdClass|null
     */
    public static function getActiveTurn($dialogId)
    {
        $query = self::getQuery();
        $query->where(array('#dialogId = [#1#]', (int) $dialogId));
        $query->notIn('state', self::TERMINAL_STATES);
        $query->orderBy('no', 'ASC');
        $query->limit(1);

        return $query->fetch() ?: null;
    }


    /**
     * Дали ходът е отговорът по подразбиране на изтекъл въпрос, а не писан от потребителя
     *
     * @param stdClass $turn
     *
     * @return bool
     */
    public static function isDefaultAnswer($turn)
    {
        $asked = !empty($turn->answerTo) ? self::fetch((int) $turn->answerTo, '*', false) : null;

        return $asked && (($asked->ask['answeredBy'] ?? null) === 'default');
    }


    /**
     * Ходът, изпратен с този ключ от формата (повторно изпращане)
     *
     * @param int    $dialogId
     * @param string $clientKey
     *
     * @return stdClass|null
     */
    public static function fetchByClientKey($dialogId, $clientKey)
    {
        $clientKey = trim((string) $clientKey);
        if ($clientKey === '') {

            return null;
        }

        return self::fetch(array("#dialogId = [#1#] AND #clientKey = '[#2#]'", (int) $dialogId, $clientKey), '*', false) ?: null;
    }


    /**
     * Отпечатък на състоянието на разговора - за обновяването без презареждане (виж
     * ai_Dialogs::act_AjaxRefresh()): променя се при нов ход, смяна на състояние или на отговор
     *
     * @param int  $dialogId
     * @param bool $forPanel За панела само приключил разговор има версия за повторна употреба.
     *
     * @return string|null
     */
    public static function getSignature($dialogId, $forPanel = false)
    {
        $parts = array();
        $turns = self::getTurns($dialogId);
        if ($forPanel && (end($turns)->state ?? null) !== 'completed') return null;
        foreach ($turns as $rec) {
            if ($forPanel && !self::isTerminal($rec->state ?? null)) return null;
            // Only rendered turn data invalidates the chat. Technical timestamps and
            // session progress must not replace identical messages during polling.
            $visible = array();
            foreach (array('id', 'state', 'question', 'answer', 'ask', 'error', 'summary',
                'changeNotice', 'speech', 'inputMode', 'context', 'createdBy', 'createdOn', 'startedOn', 'finishedOn', 'answerTo') as $field) {
                $visible[$field] = $rec->{$field} ?? null;
            }
            $parts[] = serialize($visible);
            if ($forPanel) {
                $parts[] = serialize(array($rec->answerMessageId ?? null, $rec->suggestion ?? null, $rec->runSettings ?? null));
            }
        }
        $dialog = ai_Dialogs::fetch((int) $dialogId, '*', false);
        if ($forPanel && ($dialog->state ?? null) !== 'closed') return null;
        $parts[] = 'dialog:' . ($dialog->state ?? '');
        $parts[] = serialize(ai_DialogComments::getForDialog($dialogId));
        $parts[] = 'shared:' . ($dialog->sharedUsers ?? '');

        return md5(implode('|', $parts));
    }



    /** A short, content-free description of the current work, including child sessions. */
    public static function getWorkingStatus($dialog, $turn = null)
    {
        $turn = $turn ?: (!empty($dialog->id) ? self::getActiveTurn($dialog->id) : null);
        if (!$turn) {
            return '';
        }
        if (($turn->state ?? null) === 'pending') {
            return 'Аида подготвя изпълнението…';
        }

        $sessionId = (int) ($dialog->sessionId ?? 0);
        $activity = ai_DialogEngine::getActivity($sessionId, $turn->startedOn ?? null);
        switch ($activity['step']) {
            case 'cancelled':
                return 'Спира се…';
            case 'subagents':
                return $activity['subagents'] === 1 ? 'Аида работи по подзадача…' : "Аида работи по {$activity['subagents']} подзадачи…";
            case 'retrying':
                return 'AI услугата временно не отговаря, Аида опитва отново…';
            case 'tool':
                return 'Аида изпълнява стъпка по задачата…';
            case 'toolResult':
                return 'Аида преглежда получените резултати…';
        }

        return 'Аида подготвя отговора…';
    }


    /**
     * Активните ходове (чакащи или изпълнявани) - общо или на потребител
     *
     * @param int|null $userId
     *
     * @return int
     */
    public static function countActive($userId = null)
    {
        $count = 0;
        $query = self::getQuery();
        $query->in('state', array('pending', 'running'));
        if (isset($userId)) {
            $query->where(array('#createdBy = [#1#]', (int) $userId));
        }
        while ($query->fetch()) {
            $count++;
        }

        return $count;
    }


    /**
     * Лимити на едновременните ходове - на потребител и общо (настройки AI_CHAT_MAX_ACTIVE_PER_USER
     * и AI_CHAT_MAX_ACTIVE). При достигнат лимит въпросът се отказва с ясно съобщение, вместо
     * да чака мълчаливо.
     *
     * @param int $userId
     */
    protected static function checkLimits($userId, $skipUserLimit = false)
    {
        $perUser = max(1, (int) ai_DialogEngine::getConfig('CHAT_MAX_ACTIVE_PER_USER', 3));
        $total = max(1, (int) ai_DialogEngine::getConfig('CHAT_MAX_ACTIVE', 10));
        if (!$skipUserLimit && self::countActive($userId) >= $perUser) {
            error('Аида още работи по ваши въпроси - изчакайте отговор');
        }
        if (self::countActive() >= $total) {
            error('Аида е заета с други разговори - опитайте след малко');
        }
    }


    /**
     * Нов въпрос към Аида - в нов разговор (без $dialogId) или в съществуващ.
     *
     * Записва въпроса като ход в състояние "чака изпълнение" и стартира фонов работник
     * (spawn()); връща веднага, без да чака отговора. Работникът (execute()) изпълнява хода
     * с правата на питащия: първият ход отваря LLM сесията на разговора, следващите я
     * продължават с цялата история. Повторно изпращане със същия $clientKey връща вече
     * записания ход, вместо да създаде втори. Ако фонов процес не може да се стартира, ходът
     * се изпълнява в заявката.
     *
     * Когато последният ход чака отговор на въпрос на Аида, новият ход е отговорът
     * му - от бутон на картата или свободен текст - и се подава на модела като резултат от
     * инструмента, не като ново съобщение.
     *
     * @param int|null    $dialogId   null - нов разговор
     * @param string      $question   Въпросът (bbCode от ричтекст полето)
     * @param array       $context    Контекстът на въпроса - виж ai_DialogContext::KEYS; проверява се и се допълва (ai_DialogContext::verify())
     * @param string|null $clientKey  Ключ на заявката от формата
     * @param array       $options    answerTo - очакваният отворен въпрос на Аида; 0 - не се отговаря на въпрос;
     *                                skipUserLimit - без лимита на потребителя (ход, пуснат от инструмент на Аида в друг разговор);
     *                                forceAnswer - answerTo се записва без проверка (повторен отговор);
     *                                partnerFolderId - нов партньорски разговор в тази папка (виж ai_PartnerDialogs)
     *
     * @return stdClass  Записът на хода - обикновено в състояние 'pending'
     */
    public static function ask($dialogId, $question, $context = array(), $clientKey = null, $options = array())
    {
        // Папката на партньорски разговор идва от записа му, а на нов - от страницата му в портала
        $partnerFolderId = $dialogId ? ai_DialogAccess::getFolderId($dialogId) : (int) ($options['partnerFolderId'] ?? 0);
        if ($partnerFolderId) {
            ai_PartnerDialogs::requireUse($partnerFolderId);
            $options = array_diff_key($options, array('partnerFolderId' => true, 'debug' => true, 'skipUserLimit' => true, 'runSettings' => true));
            $context = array();
        } elseif (!ai_DialogExtras::canUseAi()) {
            error('Нямате право да ползвате AI');
        }
        $question = trim((string) $question);
        if ($question === '') {
            error('Липсва въпрос');
        }
        if (!$partnerFolderId) {
            ai_DialogEngine::checkReady();
            if (empty($context['domainId'])) {
                $context['domainId'] = ai_DialogContext::getSessionDomainId();
            }
            if (empty($context['ownCompanyId'])) {
                $context['ownCompanyId'] = ai_DialogContext::getSessionOwnCompanyId();
            }
            $context = ai_DialogContext::verify($context);
        }
        $canAsk = function ($dialog = null) use ($partnerFolderId) {
            return $partnerFolderId ? ai_PartnerDialogs::canAsk($dialog) : ai_Dialogs::haveRightFor('ask', $dialog);
        };

        $userId = core_Users::getCurrent();
        // Only the owner can submit. One admission lock covers retries and the user's parallel limit across dialogs.
        $lock = 'ai_chat_new_' . $userId;
        if (!core_Locks::obtain($lock, 30, 5, 5)) {
            error('Изпращането още се обработва. Изчакайте малко и изпратете формата отново');
        }
        try {
            $dialog = null;
            $answerTo = null;
            if (!$dialogId && !$canAsk()) {
                error('Нямате право на разговори с Аида');
            }
            if ($dialogId) {
                $dialog = ai_Dialogs::fetch((int) $dialogId, '*', false);
                if (!$dialog || ($dialog->kind ?? null) !== 'chat') {
                    error('Няма такъв разговор');
                }
                if (!$canAsk($dialog)) {
                    error('Само собственикът може да задава въпроси в разговора');
                }
                if ($existing = self::fetchByClientKey($dialog->id, $clientKey)) {

                    return $existing;
                }
                $waiting = self::getWaitingTurn($dialog->id);
                if (!empty($options['forceAnswer'])) {
                    $answerTo = (int) ($options['answerTo'] ?? 0) ?: null;
                } elseif (isset($options['answerTo'])) {
                    $expectedQuestion = (int) $options['answerTo'];
                    if ($expectedQuestion !== (int) ($waiting->id ?? 0)) {
                        error('Разговорът е променен. Текстът не е изпратен. Отворете разговора отново, за да видите текущия въпрос');
                    }
                    $answerTo = $expectedQuestion ?: null;
                } elseif ($waiting) {
                    $answerTo = (int) ($waiting->id ?? 0);
                }
                if (self::getActiveTurn($dialog->id ?? null)) {
                    error('Аида още работи по предишния въпрос');
                }
                if (!empty($dialog->sessionId)) {
                    $session = ai_DialogEngine::getSession($dialog->sessionId);
                    if (!$session || !$session->continuable) {
                        error('Сесията на разговора не може да бъде продължена');
                    }
                }
            }
            $runSettings = null;
            $lastTurn = $dialog ? self::getLastTurn($dialog->id) : null;
            if (core_Users::haveRole('ai', $userId)) {
                $settings = $options['runSettings'] ?? ($lastTurn->runSettings ?? null);
                if ($settings !== null) $runSettings = self::normalizeRunSettings($settings);
            }
            $clientKey = trim((string) $clientKey) ?: null;
            if (!$dialog && $clientKey !== null) {
                $existing = self::fetch(array("#createdBy = [#1#] AND #no = 1 AND #clientKey = '[#2#]'", (int) $userId, $clientKey), '*', false);
                if ($existing) {
                    $existingDialog = ai_Dialogs::fetch($existing->dialogId ?? null, '*', false);
                    if (!$existingDialog || ($existingDialog->kind ?? null) !== 'chat' || !$canAsk($existingDialog)) {
                        error('Нямате право на въпроси в разговора');
                    }

                    return $existing;
                }
            }
            $repeat = ($lastTurn->state ?? null) === 'failed' && trim((string) $lastTurn->question) === $question ? $lastTurn : null;
            if ($message = ai_Dialogs::getQuestionBlock($repeat, true)) ai_DialogEngine::refuse($message);
            self::checkLimits($userId, !empty($options['skipUserLimit']));
            if (!$dialog) {
                $dialog = (object) array('kind' => 'chat', 'subject' => ai_Dialogs::makeSubject($question), 'state' => 'active',
                    'createdBy' => $userId, 'lastActivityOn' => dt::now());
                if (!empty($options['debug']) && ai_Dialogs::haveRightFor('startdebug')) {
                    $dialog->debug = 'yes';
                }
                ai_Dialogs::save($dialog);
                // Преди първия ход: без записан режим разговорът би бил вътрешен
                if ($partnerFolderId) ai_DialogAccess::setMode($dialog->id, ai_DialogAccess::PARTNER, $partnerFolderId);
            }

            $turn = (object) array('dialogId' => $dialog->id ?? null, 'no' => self::getNextNo($dialog->id ?? null), 'question' => $question,
                'state' => 'pending', 'inputMode' => ($options['inputMode'] ?? null) === 'voice' ? 'voice' : 'text', 'speechReply' => ($options['speechReply'] ?? null) === 'yes' ? 'yes' : 'no', 'clientKey' => $clientKey, 'context' => $context ?: null, 'runSettings' => $runSettings,
                'answerTo' => $answerTo, 'runToken' => bin2hex(random_bytes(32)), 'createdBy' => $userId);
            if (!empty($options['mcpTokenId'])) $turn->mcpTokenId = (int) $options['mcpTokenId'];
            if (ai_DialogEngine::isExternalUsage($userId)) $turn->externalUsage = 'yes';
            if (!empty($options['voiceSessionIds'])) $turn->context['voiceSessionIds'] = ai_DialogExtras::getDictationSessions($options['voiceSessionIds']);
            self::save($turn);
            if (($dialog->state ?? null) !== 'active') {
                $dialog = ai_Dialogs::fetch($dialog->id, '*', false) ?: $dialog;
                if (($dialog->state ?? null) !== 'rejected') {
                    $dialog->state = 'active';
                }
            }
            $dialog->lastActivityOn = dt::now();
            $dialog->lastMessagePreview = ai_Dialogs::makePreview($question);
            $dialogFields = 'state,lastActivityOn,lastMessagePreview';
            if ((int) $turn->no === 1) {
                ai_DialogContext::applyOrigin($dialog, $context);
                $dialogFields .= ',originContainerId,originThreadId,originFolderId';
            }
            ai_Dialogs::save($dialog, $dialogFields);
        } finally {
            core_Locks::release($lock);
        }
        // Търсенето в списъка на разговорите вижда и новия въпрос
        ai_Dialogs::updateKeywords($dialog->id);

        // Документът или папката, от които е зададен въпросът - връзка „споменат“. Документ, който само
        // е бил на екрана, не е посочен от потребителя и разговорът не се показва под него
        if (($context['view']['by'] ?? null) !== 'visible' && (!empty($context['containerId']) || !empty($context['folderId'])) && class_exists('ai_DialogReferences')) {
            try {
                ai_DialogReferences::add($dialog->id, 'mentioned', $context['containerId'] ?? null, $context['folderId'] ?? null, $turn->id);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
            }
        }

        if (!self::spawn($turn)) {
            // External clients need an immediate receipt even if the worker cannot be started.
            if (!empty($turn->mcpTokenId)) {
                self::finish($turn, $dialog, array('error' => 'Фоновият работник не може да стартира'));
            } else {
                self::execute($turn->id, $turn->runToken);
            }
            $turn = self::fetch($turn->id, '*', false) ?: $turn;
        }

        return $turn;
    }


    /**
     * Стартира работника за хода според AI_CHAT_TRANSPORT: cli - отделен PHP процес (по образеца
     * на ai_ToolRuns), http - заявка към сървъра с непредвидим ключ (по образеца на ai_Subagents)
     *
     * @param stdClass $turn
     *
     * @return bool  false - няма как да се стартира; извикващият изпълнява хода сам
     */
    protected static function spawn($turn)
    {
        if (self::$spawnHandler) {
            call_user_func(self::$spawnHandler, $turn);

            return true;
        }

        try {
            if (ai_DialogEngine::getConfig('CHAT_TRANSPORT', 'http') === 'cli' && self::spawnCli($turn)) {

                return true;
            }
            aida_utility_BackgroundRequest::start(toUrl(array('ai_DialogTurns', 'Run', 'turnId' => $turn->id, 'token' => $turn->runToken), 'absolute-force'));

            return true;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return false;
        }
    }


    /**
     * Отделен PHP процес за хода
     *
     * @param stdClass $turn
     *
     * @return bool  false - няма PHP CLI бинарник
     */
    protected static function spawnCli($turn)
    {
        $php = ai_DialogEngine::getPhpBin();
        if (!$php || !defined('EF_INDEX_PATH') || !defined('EF_APP_NAME')) {

            return false;
        }

        // Пътят до php се ескейпва само при нужда - както в ai_ToolRuns::spawnWorker()
        $phpArg = preg_match('/\s/', $php) ? escapeshellarg($php) : $php;
        $cmd = $phpArg . ' ' . escapeshellarg(EF_INDEX_PATH . '/index.php') . ' ' . EF_APP_NAME
             . ' ai_DialogTurns run ' . escapeshellarg($turn->id . ':' . $turn->runToken);
        core_Os::startCmd($cmd);

        return true;
    }


    /**
     * HTTP вход на работника: URL съдържа единствено идентификатор и непредвидим ключ за хода.
     * Заявката се освобождава веднага, а изпълнението продължава на сървъра.
     */
    public function act_Run()
    {
        $id = Request::get('turnId', 'int');
        $token = Request::get('token', 'varchar');
        $rec = self::fetch($id, '*', false);
        expect($rec && !empty($rec->runToken) && hash_equals((string) $rec->runToken, (string) $token));
        core_Session::$mute = true;
        core_App::flushAndClose(false);
        // Заглавията са изпратени: от тук нататък грешка би спряла процеса без следа
        ai_DialogEngine::watchWorker();
        self::execute($id, $token);

        // The HTTP response is already closed; run shutdown hooks without rendering a page.
        core_App::shutdown(false);
    }


    /**
     * CLI вход на работника: index.php <app> ai_DialogTurns run <id>:<token>
     */
    public function cli_run()
    {
        global $argv;

        ai_DialogEngine::prepareCliWorker();
        core_Debug::$isLogging = false;

        list($id, $token) = array_pad(explode(':', (string) ($argv[4] ?? ''), 2), 2, '');
        $rec = $id ? self::fetch((int) $id, '*', false) : null;
        if (!$rec || empty($rec->runToken) || !hash_equals((string) $rec->runToken, (string) $token)) {

            return 1;
        }
        self::execute((int) $id, $token);

        return 0;
    }


    /**
     * Изпълнява чакащ ход с правата на питащия потребител. Един ход има само един изпълнител
     * (заключване); ход, който не е "чака изпълнение", не се изпълнява повторно.
     *
     * @param int    $id
     * @param string $token  Ключът на хода (runToken)
     */
    public static function execute($id, $token)
    {
        $lock = 'ai_dialog_turn_' . (int) $id;
        if (!core_Locks::obtain($lock, 3700, 0, 0)) {

            return;
        }
        $sudo = null;
        $turn = $dialog = null;
        try {
            $turn = self::fetch((int) $id, '*', false);
            if (!$turn || empty($turn->runToken) || !hash_equals((string) $turn->runToken, (string) $token) || ($turn->state ?? null) !== 'pending') {

                return;
            }
            $dialog = ai_Dialogs::fetch($turn->dialogId, '*', false);
            expect($dialog, 'Липсва разговорът на хода');
            $partnerFolderId = ai_DialogAccess::getFolderId($dialog->id);
            if (!$partnerFolderId) ai_DialogAccess::requireInternal($dialog->id);
            $user = core_Users::fetch($turn->createdBy);
            if (!$user || ($user->state ?? null) !== 'active') {
                error('Потребителят на разговора не е активен');
            }

            $sudo = core_Users::sudo($turn->createdBy);
            // Достъпът може да е отнет след изпращането
            if ($partnerFolderId) ai_PartnerDialogs::requireUse($partnerFolderId);
            if (!empty($turn->mcpTokenId)) {
                if (!ai_DialogExtras::isTokenUsable($turn->mcpTokenId, $turn->createdBy)) {
                    self::finish($turn, $dialog, array('error' => 'MCP токънът вече няма достъп'));
                    return;
                }
            }
            $turn->state = 'running';
            $turn->startedOn = dt::now();
            self::save($turn, 'state,startedOn');
            self::markAidaActive();

            $timeout = self::getTurnTimeout($turn);
            ai_DialogEngine::limitWorker($timeout);
            register_shutdown_function(array(__CLASS__, 'failInterrupted'), (int) $id);

            // Темата на нов разговор се определя паралелно с отговора, в отделна сесия
            $subjectSessionId = self::startSubject($turn, $dialog);
            $result = self::run($turn, $dialog, time() + $timeout);
            self::applySubject($dialog, $subjectSessionId, self::SUBJECT_WAIT, $turn->question);
            self::finish($turn, $dialog, $result);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            if ($turn && !self::isTerminal($turn->state ?? null)) {
                self::applySubject($dialog, $subjectSessionId ?? null, 0, $turn->question);
                self::finish($turn, $dialog, array('error' => $e->getMessage()));
            }
        } finally {
            if ($sudo !== null) {
                core_Users::exitSudo($sudo);
            }
            core_Locks::release($lock);
        }

        // Известието до питащия - след sudo, иначе bgerp_Notifications го пропуска като текущ потребител
        self::notifyOwner($id);
    }


    /**
     * Пуска отделна сесия, която дава тема на нов разговор, докато чат агентът отговаря.
     * Не се пуска за следващи ходове, за тема от потребителя и за разговор с вече зададена тема
     * (напр. отделен от друг); грешка тук не спира хода - остава първият ред на въпроса.
     *
     * @param stdClass $turn
     * @param stdClass $dialog
     *
     * @return int|null  Сесията на агента за темата
     */
    protected static function startSubject($turn, $dialog)
    {
        $question = (string) ($turn->question ?? '');
        // Темата на партньорски разговор остава началото на въпроса
        if ((int) ($turn->no ?? 0) !== 1 || ai_DialogAccess::isPartner($dialog->id) || ($dialog->subjectByUser ?? 'no') === 'yes'
            || (string) ($dialog->subject ?? '') !== ai_Dialogs::makeSubject($question)) {

            return null;
        }
        try {
            $values = array('question' => mb_substr($question, 0, 8000), 'context' => self::getTurnContext($turn));

            return ai_DialogEngine::startDetached(self::SUBJECT_AGENT, $values, self::SUBJECT_TIMEOUT);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return null;
        }
    }


    /**
     * Записва темата от агента, ако е готова: чака я най-много $waitSeconds. Тема, зададена
     * междувременно от потребителя, се пази.
     *
     * @param stdClass|null $dialog
     * @param int|null      $sessionId    Сесията от startSubject()
     * @param int|float     $waitSeconds
     * @param string        $question     Целият първоначален въпрос, включително след първия ред
     */
    protected static function applySubject($dialog, $sessionId, $waitSeconds, $question)
    {
        if (!$sessionId || !$dialog) {

            return;
        }
        try {
            $until = microtime(true) + $waitSeconds;
            while (($answer = ai_DialogEngine::getDetachedAnswer($sessionId)) === null) {
                if (microtime(true) >= $until) {

                    return;
                }
                usleep(250000);
            }
            $subject = self::cleanSubject($answer);
            $current = ai_Dialogs::fetch($dialog->id, '*', false);
            if ($subject === '' || ($current->subjectByUser ?? 'no') === 'yes'
                || self::hasForeignScript($subject, (string) $question)) {

                return;
            }
            $dialog->subject = $subject;
            ai_Dialogs::save((object) array('id' => $dialog->id, 'subject' => $subject), 'subject');
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
        }
    }


    /**
     * Дали темата съдържа писменост, която я няма в изходния текст (латиницата е позволена заради кодовете)
     *
     * @param string $subject
     * @param string $source  Целият първоначален въпрос
     *
     * @return bool
     */
    public static function hasForeignScript($subject, $source)
    {
        $scripts = array('Cyrillic', 'Greek', 'Armenian', 'Georgian', 'Hebrew', 'Arabic', 'Devanagari', 'Bengali',
            'Gurmukhi', 'Gujarati', 'Oriya', 'Tamil', 'Telugu', 'Kannada', 'Malayalam', 'Sinhala', 'Thai', 'Lao',
            'Tibetan', 'Myanmar', 'Khmer', 'Ethiopic', 'Hangul', 'Hiragana', 'Katakana', 'Han');
        foreach ($scripts as $script) {
            $re = "/\\p{{$script}}/u";
            if (preg_match($re, $subject) && !preg_match($re, $source)) {

                return true;
            }
        }

        return false;
    }


    /**
     * Темата от отговора на агента като чист текст: първи ред без маркиране, кавички, точка и префикс "Тема:"
     *
     * @param string $text
     *
     * @return string
     */
    public static function cleanSubject($text)
    {
        $subject = ai_Dialogs::makeSubject(str_replace('**', '', (string) $text));
        $subject = preg_replace('/^(subject|тема)\s*:\s*/iu', '', $subject);
        $subject = preg_replace('/^[\s"\'„“”«»‘’*]+|[\s"\'„“”«»‘’*.]+$/u', '', $subject);

        return trim((string) $subject);
    }


    /**
     * Самото изпълнение: първият ход отваря сесията на разговора и я изпълнява с чат агента,
     * следващите продължават сесията с цялата история. Сесията се записва в разговора още
     * преди старта, за да може "Спри" да я откаже.
     *
     * @param stdClass $turn
     * @param stdClass $dialog
     * @param int      $deadlineTs
     *
     * @return array  Отговорът от ai_DialogEngine::runTurn()
     */
    protected static function run($turn, $dialog, $deadlineTs)
    {
        // Папката, от която е зададен въпросът - за бележките от паметта с обхват папка
        $folderIds = empty($turn->context['containerId']) && empty($turn->context['threadId']) && !empty($turn->context['folderId']) ? array((int) $turn->context['folderId']) : array();
        $request = array('turnKey' => self::getTurnKey($turn), 'sessionId' => (int) ($dialog->sessionId ?? 0) ?: null,
            'deadline' => $deadlineTs, 'folderIds' => $folderIds);
        if (!empty($turn->runSettings)) {
            $request['reasoningOffset'] = (int) ($turn->runSettings['effort'] ?? 2) - 2;
            $request['maxRunSeconds'] = self::getTurnTimeout($turn);
        }
        if (!empty($dialog->sessionId)) {
            self::linkDictations($turn, $dialog->sessionId);
            $request += self::getQuestionData($turn);
            // Отговор на въпрос на Аида: затваря чакащото ѝ извикване
            $asked = !empty($turn->answerTo) ? self::fetch((int) $turn->answerTo, '*', false) : null;
            if ($asked && !empty($asked->ask['toolCallId'])) {
                $request['toolCallId'] = $asked->ask['toolCallId'];
                $request['toolName'] = $asked->ask['toolName'] ?? null;
                $request['answer'] = self::getAnswerData($asked->ask, $turn->question);
                if (!empty($asked->ask['scheduledTaskProposal'])) {
                    // Complete the saved proposal before the model resumes; never ask it to reproduce the payload.
                    $request['answer']['result'] = ai_DialogExtras::completeTaskProposal($turn, $dialog);
                }
            }
            $changes = ai_DialogAccess::isPartner($dialog->id) ? array('versions' => array(), 'handles' => array()) : ai_DialogReferences::getChangedReads($dialog->id);
            $noticeVersions = $changes['versions'];
            if ($changes['handles']) {
                $request['changes'] = array('documents' => $changes['states'], 'more' => $changes['more']);
                $turn->changeNotice = '[!bgERP: Нужен е повторен прочит от Аида на: '
                    . implode(', ', $changes['handles']) . '.]';
                self::save($turn, 'changeNotice');
            }

            return ai_DialogEngine::runTurn($request, function ($step) use ($noticeVersions) {
                // Преди моделът да прочете документите наново
                if ($step['step'] === 'accepted' && $noticeVersions) {
                    ai_DialogReferences::acknowledgeChangeNotice($noticeVersions);
                }
            });
        }

        $partnerFolderId = ai_DialogAccess::getFolderId($dialog->id);
        if ($partnerFolderId) $request['partner'] = true;
        $request += array('userId' => (int) $turn->createdBy, 'debug' => ($dialog->debug ?? 'no') === 'yes',
            'values' => $partnerFolderId ? ai_PartnerDialogs::getPromptValues($partnerFolderId) : self::buildValues())
            + self::getQuestionData($turn, (int) ($turn->no ?? 0) === 1);

        return ai_DialogEngine::runTurn($request, function ($step) use ($turn, $dialog) {
            if ($step['step'] === 'opened') {
                $dialog->sessionId = $step['sessionId'];
                ai_Dialogs::save($dialog, 'sessionId');
                self::linkDictations($turn, $dialog->sessionId);
            }
        });
    }


    /** Отчетът остава върху първоначалната услуга и се включва в дървото на разговора. */
    private static function linkDictations($turn, $sessionId)
    {
        foreach (keylist::toArray($turn->context['voiceSessionIds'] ?? '') as $id) ai_DialogExtras::linkDictation($id, $sessionId, $turn->id);
    }


    /**
     * Записва резултата от изпълнението в хода и в разговора
     *
     * @param stdClass      $turn
     * @param stdClass|null $dialog
     * @param array         $reply   Отговорът от ai_DialogEngine или ['error' => ...] при грешка извън него
     */
    protected static function finish($turn, $dialog, $reply)
    {
        $turn = self::fetch($turn->id, '*', false) ?: $turn;
        if (self::isTerminal($turn->state ?? null)) {

            return;
        }
        $dialog = $dialog ?: ai_Dialogs::fetch($turn->dialogId, '*', false);
        if (!isset($reply['state'])) {
            $reply = ai_DialogEngine::getTurnReply($dialog->sessionId ?? null, $reply['error']);
        }
        if ($reply['state'] === 'running') {
            // Повторена заявка за ход, който още работи - приключва го изпълнителят му или кронът

            return;
        }

        $turn->finishedOn = dt::now();
        // От отдалечен сървър текстът за слушане и резюмето идват с отговора; иначе са записани в хода, докато Аида работи
        if (isset($reply['speech'])) $turn->speech = (string) $reply['speech'];
        if (isset($reply['summary'])) {
            $turn->summary = (string) $reply['summary'];
            self::save($turn, 'summary');
        }
        $spoken = trim((string) ($turn->speech ?? '')) !== '';
        $turn->suggestion = null;
        $turn->state = $reply['state'];
        if ($reply['state'] === 'completed') {
            list($content, $suggestion) = self::splitSuggestion($reply['content']);
            list($read, $speech) = self::splitVoiceResponse($content);
            $turn->answer = ai_DialogExtras::normalizeAnswer($read);
            $suggestions = self::getChatSuggestions($suggestion, $turn->createdBy ?? null, $turn);
            $turn->suggestion = $suggestions ? implode("\n", $suggestions) : null;
            if (!$spoken) $turn->speech = $speech;
            $turn->error = null;
            if (trim($read) === '') {
                $turn->state = 'failed';
                $turn->suggestion = null;
                $turn->error = 'Няма отговор от модела';
            }
        } elseif ($reply['state'] === 'waiting') {
            // Въпрос към потребителя: ходът чака отговора му
            list($content) = self::splitSuggestion($reply['content']);
            list($content, $speech) = self::splitVoiceResponse($content);
            if (!$spoken) $turn->speech = $speech;
            $turn->answer = $content !== '' ? ai_DialogExtras::normalizeAnswer($content) : null;
            $turn->error = null;
            $turn->ask = $reply['ask'];
            // Срок за отговор по подразбиране (виж cron_Maintain())
            if (!empty($turn->ask['timeout']) && isset($turn->ask['defaultAnswer'])) {
                $turn->ask['answerBy'] = date('Y-m-d H:i:s', time() + (int) $turn->ask['timeout']);
            }
        } elseif ($reply['state'] === 'cancelled') {
            $turn->answer = null;
            $turn->speech = null;
            $turn->error = null;
        } else {
            list($content) = self::splitSuggestion($reply['content']);
            list($content) = self::splitVoiceResponse($content);
            $turn->answer = $content !== '' ? ai_DialogExtras::normalizeAnswer($content) : null;
            $turn->speech = null;
            $turn->error = $reply['error'];
        }
        if (!empty($reply['sessionId'])) {
            $turn->questionMessageId = $reply['questionMessageId'];
            $turn->answerMessageId = $reply['answerMessageId'];
        }
        self::save($turn, 'state,answer,speech,suggestion,error,ask,finishedOn,questionMessageId,answerMessageId');
        self::touchDialog($dialog, $turn);
        // Въпрос към потребителя: известието е до всички, които не са пред разговора (виж notifyOwner())
        if ($turn->state !== 'waiting') {
            self::notify($turn, $dialog);
        }
        self::markAidaActive();

        // Цитираните във въпроса документи - връзки „споменат“ (виж ai_DialogReferences). Документите
        // в отговора не са връзки: Аида често изброява много документи, без разговорът да е за тях
        if (class_exists('ai_DialogReferences') && !ai_DialogAccess::isPartner($turn->dialogId)) {
            ai_DialogReferences::collectFromText($turn->dialogId, $turn->id, $turn->question);
        }
    }


    /**
     * Последна активност и откъс за списъка след промяна на ход
     *
     * @param stdClass|null $dialog
     * @param stdClass      $turn
     */
    protected static function touchDialog($dialog, $turn)
    {
        if (!$dialog) {

            return;
        }
        $dialog = ai_Dialogs::fetch($dialog->id, '*', false) ?: $dialog;
        $preview = $turn->state === 'completed' ? $turn->answer : ($turn->state === 'cancelled' ? 'Спрян' : ($turn->state === 'waiting' ? ($turn->ask['question'] ?? '') : ($turn->error ?? '')));
        $dialog->lastActivityOn = dt::now();
        $dialog->lastMessagePreview = ai_Dialogs::makePreview($preview);
        if (($dialog->state ?? null) !== 'rejected') {
            $dialog->state = self::getDialogState($turn->state);
        }
        // searchKeywords - ключовите думи включват и отговора (виж ai_Dialogs::on_AfterGetSearchKeywords())
        ai_Dialogs::save($dialog, 'state,lastActivityOn,lastMessagePreview,searchKeywords');
    }


    /** Състоянието на разговора след последния му ход. */
    public static function getDialogState($turnState)
    {
        if ($turnState === 'completed') return 'closed';
        if ($turnState === 'waiting') return 'pending';
        if (in_array($turnState, array('failed', 'cancelled'), true)) return 'stopped';

        return 'active';
    }


    /**
     * Прекъснат работник не оставя ход "изпълнява се" завинаги (shutdown функция)
     *
     * @param int $id
     */
    public static function failInterrupted($id)
    {
        $turn = self::fetch((int) $id, '*', false);
        if ($turn && !self::isTerminal($turn->state ?? null)) {
            self::finish($turn, null, array('error' => 'Изпълнението е прекъснато; въпросът не е повторен автоматично'));
        }
    }


    /**
     * Спира текущия ход на разговора: чакащ ход се отказва направо, изпълняван - чрез отказ
     * на LLM сесията (и подагентите ѝ), който работникът зачита при следващата безопасна
     * стъпка. Вече извършените действия не се отменят.
     *
     * @param int $dialogId
     * @param int|null $expectedTurnId Показаният ход при натискане на "Спри"; null за вътрешни извиквания
     *
     * @return stdClass|null  Спираният ход
     */
    public static function cancel($dialogId, $expectedTurnId = null)
    {
        $dialog = ai_Dialogs::fetch((int) $dialogId, '*', false);
        $turn = self::getActiveTurn($dialogId) ?: self::getWaitingTurn($dialogId);
        if (isset($expectedTurnId) && (int) $expectedTurnId !== (int) ($turn->id ?? 0)) {
            error('Разговорът е променен. Не е изпратено спиране. Отворете разговора отново, за да видите текущия въпрос');
        }
        if (!$turn) {

            return null;
        }
        if (($turn->state ?? null) === 'waiting') {
            // Отворен въпрос на Аида: отказва се и незатвореното извикване се приключва служебно
            // в историята при следващия ход
            $turn->state = 'cancelled';
            $turn->finishedOn = dt::now();
            self::save($turn, 'state,finishedOn');
            self::touchDialog($dialog, $turn);
            if (!empty($dialog->sessionId)) {
                ai_DialogEngine::cancelTurn(self::getTurnKey($turn), $dialog->sessionId, false);
            }

            return $turn;
        }

        $lock = 'ai_dialog_turn_' . (int) $turn->id;
        if (($turn->state ?? null) === 'pending' && core_Locks::obtain($lock, 10, 0, 0)) {
            try {
                $turn = self::fetch($turn->id, '*', false);
                if (($turn->state ?? null) === 'pending') {
                    $turn->state = 'cancelled';
                    $turn->finishedOn = dt::now();
                    self::save($turn, 'state,finishedOn');
                    self::touchDialog($dialog, $turn);

                    return $turn;
                }
            } finally {
                core_Locks::release($lock);
            }
        }

        // Ход, който още не е стигнал до модела, и ход с приключила сесия приключват веднага,
        // вместо да въртят „Аида работи…“ до крона
        $sessionId = $dialog->sessionId ?? null;
        $state = ai_DialogEngine::cancelTurn(self::getTurnKey($turn), $sessionId);
        if (!$sessionId && ($sessionId = ai_Dialogs::fetch($dialog->id, '*', false)->sessionId ?? null)) {
            // Сесията на нов разговор се е отворила междувременно
            $state = ai_DialogEngine::cancelTurn(self::getTurnKey($turn), $sessionId);
        }
        if ($state === 'cancelled') {
            $turn->state = 'cancelled';
            $turn->finishedOn = dt::now();
            self::save($turn, 'state,finishedOn');
            self::touchDialog($dialog, $turn);

            return $turn;
        }
        if ($state === 'finished') {
            self::finish($turn, $dialog, ai_DialogEngine::getTurnReply($sessionId));

            return self::fetch($turn->id, '*', false) ?: $turn;
        }

        return $turn;
    }


    /**
     * Приключва ходове с нестартирал или умрял работник и възстановява отговора от сесията,
     * ако тя е завършила без ходът да бъде приключен (виж cron настройките на ai_Setup)
     */
    public function cron_Maintain()
    {
        $now = time();
        $timeout = max(60, (int) ai_DialogEngine::getConfig('CHAT_TURN_TIMEOUT', 600));
        $query = self::getQuery();
        $query->in('state', array('pending', 'running', 'waiting'));
        while ($turn = $query->fetch()) {
            try {
                $dialog = ai_Dialogs::fetch($turn->dialogId, '*', false);
                $session = self::getTurnSession($turn, $dialog);

                if (($turn->state ?? null) === 'waiting') {
                    self::maintainQuestion($turn, $dialog, $now);

                    continue;
                }

                self::maintainTurn($turn, $dialog, $session, $now, $timeout);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
            }
        }
    }


    /** Сесията на хода; номерът ѝ се записва в разговора, ако изпълнителят е прекъснат преди това */
    protected static function getTurnSession($turn, $dialog)
    {
        $session = ai_DialogEngine::getSession($dialog->sessionId ?? null, self::getTurnKey($turn));
        if ($session && $dialog && empty($dialog->sessionId)) {
            $dialog->sessionId = $session->id;
            ai_Dialogs::save($dialog, 'sessionId');
        }

        return $session;
    }


    /** Ключът, по който моделът познава хода */
    protected static function getTurnKey($turn)
    {
        return 'dialogTurn:' . $turn->id;
    }


    /**
     * Правилата за един неприключен ход: нестартирал работник - грешка след START_TIMEOUT;
     * приключила сесия без приключен ход - възстановяване след FINISH_GRACE; изпълняван ход
     * далеч над срока - грешка. Ползва се от крона и от страницата на разговора
     *
     * @param stdClass      $turn
     * @param stdClass|null $dialog
     * @param stdClass|null $session
     * @param int           $now
     * @param int           $timeout  Срокът на един ход в секунди
     */
    protected static function maintainTurn($turn, $dialog, $session, $now, $timeout)
    {
        $timeout = self::getTurnTimeout($turn, $timeout);
        if (($turn->state ?? null) === 'pending') {
            if ($now - (strtotime($turn->createdOn ?? '') ?: $now) > self::START_TIMEOUT) {
                self::finish($turn, $dialog, array('error' => 'Фоновото изпълнение не стартира - проверете настройката за транспорт на разговорите'));
            }

            return;
        }
        if (($turn->state ?? null) !== 'running') {

            return;
        }
        $started = strtotime($turn->startedOn ?? '') ?: (strtotime($turn->createdOn ?? '') ?: $now);
        $terminal = $session && $session->terminal;
        $finished = strtotime($session->finishedOn ?? '') ?: $started;
        // Спряла е на въпрос към потребителя, но работникът не е стигнал да го покаже
        if (!empty($session->askedOn) && $session->turnKey === self::getTurnKey($turn)) {
            $terminal = true;
            $finished = max($started, strtotime($session->askedOn));
        }
        // Сесия, приключила преди хода, е от предишния ход - работникът още не я е продължил
        if ($terminal && $finished >= $started) {
            if ($now - $finished > self::FINISH_GRACE) {
                self::finish($turn, $dialog, ai_DialogEngine::getTurnReply($session->id));
            }
        } elseif ($now - $started > $timeout + self::OVERRUN_GRACE
            && $now - $started > $timeout + self::OVERRUN_GRACE + ($session
                ? ai_DialogEngine::getDelegationCredit($session->id, self::getTurnKey($turn)) : 0)) {
            if ($session && !$terminal) {
                ai_DialogEngine::failSession($session->id, 'Изпълнителят е прекъснат');
            }
            self::finish($turn, $dialog, array('error' => 'Изпълнението е прекъснато; въпросът не е повторен автоматично'));
        }
    }


    /**
     * Поддръжка на активния ход при отваряне и обновяване на страницата на разговора - без да
     * се чака кронът, за да не върти увиснал ход „Аида работи…“ вечно
     *
     * @param int $dialogId
     *
     * @return stdClass|null  Активният ход след поддръжката (null - няма)
     */
    public static function maintainDialog($dialogId)
    {
        $turn = self::getPollingTurn($dialogId);
        if (!$turn) {

            return null;
        }
        try {
            $dialog = ai_Dialogs::fetch($turn->dialogId, '*', false);
            if (($turn->state ?? null) === 'waiting') {
                // Въпрос на Аида със срок: след срока отговорът по подразбиране се приема и тук
                self::maintainQuestion($turn, $dialog, time());
            } else {
                $session = self::getTurnSession($turn, $dialog);
                self::maintainTurn($turn, $dialog, $session, time(), max(60, (int) ai_DialogEngine::getConfig('CHAT_TURN_TIMEOUT', 600)));
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
        }

        return self::getActiveTurn($dialogId);
    }


    /**
     * Отворен въпрос на Аида без отговор: след AI_CHAT_ASK_NOTIFY_DELAY секунди „Аида има въпрос“
     * получават и тези, които са били пред разговора при въпроса (виж notifyQuestion()); след
     * срока за отговор по подразбиране (ask.answerBy) отговорът по подразбиране се приема като
     * отговор на потребителя и работата продължава - нов ход от името на потребителя,
     * отбелязан в ask.answeredBy
     *
     * @param stdClass      $turn
     * @param stdClass|null $dialog
     * @param int           $now
     */
    protected static function maintainQuestion($turn, $dialog, $now)
    {
        $ask = (array) ($turn->ask ?? array());
        $open = $dialog && ($waiting = self::getWaitingTurn($dialog->id)) && (int) $waiting->id === (int) $turn->id;
        if (!$open) {

            return;
        }
        if (!empty($ask['answerBy']) && strtotime($ask['answerBy']) <= $now) {
            self::answerByDefault($turn, $dialog);

            return;
        }
        $delay = (int) ai_DialogEngine::getConfig('CHAT_ASK_NOTIFY_DELAY', 120);
        $asked = strtotime($turn->finishedOn ?? '') ?: (strtotime($turn->createdOn ?? '') ?: $now);
        if ($now - $asked >= $delay) {
            self::notifyQuestion($turn, $dialog, false);
        }
    }


    /**
     * Приема отговора по подразбиране на отворен въпрос: новият ход е от името на потребителя
     * (собственика на разговора), а въпросът е отбелязан като отговорен по подразбиране, за да
     * се подаде така на модела и да се покаже така в разговора
     *
     * @param stdClass $turn    Ходът с въпроса
     * @param stdClass $dialog
     *
     * @return stdClass|null  Ходът с отговора
     */
    protected static function answerByDefault($turn, $dialog)
    {
        $ask = (array) ($turn->ask ?? array());
        if (!isset($ask['defaultAnswer'])) {

            return null;
        }
        $turn->ask = array('answeredBy' => 'default', 'answeredOn' => dt::now()) + $ask;
        self::save($turn, 'ask');

        $sudo = core_Users::sudo($turn->createdBy);
        try {

            $options = array('answerTo' => $turn->id);
            if (!empty($turn->mcpTokenId)) $options['mcpTokenId'] = $turn->mcpTokenId;
            return self::ask($dialog->id, $ask['defaultAnswer'], array(), 'default-' . $turn->id, $options);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Не тръгна (напр. лимит) - въпросът остава отворен за следващия опит
            if (!ai_DialogEngine::isRefusal($e)) reportException($e);
            unset($ask['answeredBy'], $ask['answeredOn']);
            $turn->ask = $ask;
            self::save($turn, 'ask');

            return null;
        } finally {
            core_Users::exitSudo($sudo);
        }
    }


    /**
     * Разговорът, започнат от този ход (първият ход на новия разговор носи ключ
     * fork-<ход>); null, ако ходът не е форкнал разговор
     *
     * @param int $turnId
     *
     * @return int|null
     */
    public static function getForkedDialogId($turnId)
    {
        $first = self::fetch(array("#clientKey = '[#1#]'", 'fork-' . (int) $turnId), '*', false);
        if ($first) {

            return (int) $first->dialogId;
        }
        // Прието предложение: новият разговор е записан в предложението, на което ходът отговаря
        $turn = self::fetch((int) $turnId, '*', false);
        $offer = ($turn && !empty($turn->answerTo)) ? self::fetch((int) $turn->answerTo, '*', false) : $turn;

        return ((int) ($offer->ask['forkedDialogId'] ?? 0)) ?: null;
    }


    /**
     * Новият разговор при прието предложение за нов разговор: същият собственик и
     * споделяне, връзка към стария, първи ход с въпроса и скрит контекст. Създава се веднага при
     * натискане на бутона, без ход на модела; id-то му остава в предложението
     *
     * @param stdClass $offerTurn  Чакащият ход с предложението (ask['fork'])
     * @param stdClass $dialog     Старият разговор
     *
     * @return stdClass  Новият разговор
     */
    public static function forkFrom($offerTurn, $dialog)
    {
        $lock = 'ai_dialog_fork_' . (int) ($offerTurn->id ?? 0);
        if (!core_Locks::obtain($lock, 3700, 5, 5)) {
            error('Предложението вече се обработва. Изчакайте и отворете разговора отново');
        }
        try {
            // Стар таб или повторена заявка може да носи вече отказано/прието предложение.
            $offerTurn = self::fetch((int) ($offerTurn->id ?? 0), '*', false);
            if (!$offerTurn || (int) ($offerTurn->dialogId ?? 0) !== (int) ($dialog->id ?? 0)) {
                error('Липсва предложение за този разговор');
            }
            $fork = (array) ($offerTurn->ask['fork'] ?? array());
            if (empty($fork['subject']) || empty($fork['question'])) {
                error('Липсва предложение за нов разговор');
            }
            if (!empty($offerTurn->ask['forkedDialogId']) && ($existing = ai_Dialogs::fetch((int) $offerTurn->ask['forkedDialogId'], '*', false))) {

                return $existing;
            }
            $waiting = self::getWaitingTurn($dialog->id ?? null);
            if (!$waiting || (int) ($waiting->id ?? 0) !== (int) ($offerTurn->id ?? 0)) {
                error('Предложението вече не е активно. Не е създаден нов разговор');
            }
            $new = self::createFork($dialog, $fork, $offerTurn->id ?? null);
            $offerTurn->ask['forkedDialogId'] = (int) ($new->id ?? 0);
            self::save($offerTurn, 'ask');

            return $new;
        } finally {
            core_Locks::release($lock);
        }
    }


    /**
     * Създава новия разговор: същият собственик и споделяне, връзка към стария, първи ход с
     * въпроса и скрит контекст с проверените документи на стария; clientKey fork-<ход>
     *
     * @param stdClass $dialog  Старият разговор
     * @param array    $fork    subject, question, context
     * @param int      $turnId  Ходът, от който тръгва разклонението (предложението или отговорът)
     *
     * @return stdClass  Новият разговор
     */
    public static function createFork($dialog, $fork, $turnId)
    {
        // Режимът не се пренася: новият разговор е вътрешен
        ai_DialogAccess::requireInternal($dialog->id);
        $context = (string) ($fork['context'] ?? '');
        if (class_exists('ai_DialogReferences') && ($documents = ai_DialogReferences::describeForDialog($dialog->id))) {
            $context .= "\n\nDocuments and folders referenced in the previous conversation (verified):\n" . $documents;
        }
        $subjectOf = trim((string) ($dialog->subject ?? '')) !== '' ? $dialog->subject : tr('Разговор');
        $context = 'Previous conversation: „' . $subjectOf . '“ (#' . $dialog->id . ").\n" . $context;
        $new = (object) array('kind' => 'chat', 'subject' => $fork['subject'], 'state' => 'active', 'createdBy' => $dialog->createdBy,
            'sharedUsers' => $dialog->sharedUsers ?? null, 'parentDialogId' => $dialog->id, 'lastActivityOn' => dt::now(),
            'debug' => ($dialog->debug ?? 'no') === 'yes' ? 'yes' : 'no');
        ai_Dialogs::save($new);
        // Ходът на новия разговор върви успоредно със стария - лимитът на потребителя не важи
        self::ask($new->id, $fork['question'], array('handover' => $context), 'fork-' . (int) $turnId, array('skipUserLimit' => true));

        return $new;
    }



    /**
     * Ходът, заради който страницата на разговора се обновява сама: изпълняван ход или отворен
     * въпрос със срок, след който Аида продължава сама
     *
     * @param int $dialogId
     *
     * @return stdClass|null
     */
    public static function getPollingTurn($dialogId)
    {
        if ($turn = self::getActiveTurn($dialogId)) {

            return $turn;
        }
        $waiting = self::getWaitingTurn($dialogId);

        return ($waiting && !empty($waiting->ask['answerBy'])) ? $waiting : null;
    }


    /**
     * Въпросът на хода като данни: текста към модела съставя ai_DialogEngine
     *
     * @param stdClass $turn
     * @param bool     $isFirst  С първия въпрос вървят и брифът на контрагента, и последните разговори
     *
     * @return array  question, context - обектът, от който се пита (getTurnContext(), brief, dialogs); dictated, readAloud; suggestions - колко предложения
     */
    protected static function getQuestionData($turn, $isFirst = false)
    {
        // Партньорът няма вътрешен контекст, бриф и настройки за предложения
        if (ai_DialogAccess::isPartner($turn->dialogId ?? null)) {

            return array('question' => (string) ($turn->question ?? ''), 'context' => array(), 'dictated' => false, 'readAloud' => false, 'suggestions' => 0);
        }
        $context = self::getTurnContext($turn);
        if ($isFirst) {
            $context['brief'] = ai_DialogContext::describeBrief($turn->context ?? null);
            $context['dialogs'] = ai_DialogContext::getRecentData($turn->context ?? null, $turn->dialogId ?? 0);
        }

        return array('question' => (string) ($turn->question ?? ''), 'context' => $context,
            'dictated' => ($turn->inputMode ?? 'text') === 'voice', 'readAloud' => ($turn->speechReply ?? 'no') === 'yes',
            'suggestions' => self::getSuggestionLimit($turn, $turn->createdBy ?? null));
    }


    /**
     * Отговорът на потребителя на въпрос на Аида като данни
     *
     * @param array  $ask     Данните на въпроса (question, options, allowFreeText)
     * @param string $answer  Текстът на потребителя
     *
     * @return array  text; option - избраната опция или null; freeText - дали свободният отговор е очакван;
     *                byDefault - срокът е изтекъл; dialog - новият разговор (id, subject, url) при прието предложение
     */
    public static function getAnswerData($ask, $answer)
    {
        $picked = self::pickedOption($ask, $answer);
        $forked = !empty($ask['forkedDialogId']) ? ai_Dialogs::fetch((int) $ask['forkedDialogId'], '*', false) : null;
        $url = $forked ? toUrl(array('ai_Dialogs', 'single', $forked->id), 'absolute') : null;

        return array('text' => (string) $answer, 'option' => $picked !== null ? $ask['options'][$picked] : null,
            'freeText' => !empty($ask['allowFreeText']) || empty($ask['options']), 'byDefault' => ($ask['answeredBy'] ?? null) === 'default',
            'dialog' => $forked ? array('id' => (int) $forked->id, 'subject' => (string) $forked->subject, 'url' => is_string($url) ? $url : null) : null);
    }


    /**
     * Приложният контекст на чат агента за първия ход (потребител, собствена фирма) - същите имена
     * на плейсхолдъри, които ползват и другите пакетни агенти
     *
     * @return array  Име => текст
     */
    protected static function buildValues()
    {
        $user = core_Users::fetch(core_Users::getCurrent());

        return array('nick' => $user->nick ?? '', 'userName' => $user->names ?? '') + ai_DialogEngine::ownCompanyValues();
    }


    /**
     * Отделя блока [[AIDA_SPEECH]] от отговор на стар разговор: моделът може да го повтори от
     * историята си, а той не бива да се вижда в чата. Новите ходове подават текста за слушане
     * отделно.
     */
    public static function splitVoiceResponse($content)
    {
        $content = trim((string) $content);
        if (preg_match('~\A(.+?)\s*\[\[AIDA_SPEECH\]\]\s*(.*?)\s*\[\[/AIDA_SPEECH\]\]\s*\z~s', $content, $parts)
            && trim($parts[1]) !== '' && trim($parts[2]) !== '') {

            return array(trim($parts[1]), trim($parts[2]));
        }

        return array($content, null);
    }


    /** Отделя вече нормализираните метаданни; повреден блок не разваля основния отговор. */
    public static function splitSuggestion($content)
    {
        $content = trim((string) $content);
        if (!preg_match('~(?:\A|\n)[ \t]*\[\[AIDA_SUGGESTION\]\](.*)\z~su', $content, $match, PREG_OFFSET_CAPTURE)) {
            return array($content, null);
        }
        $answer = rtrim(substr($content, 0, $match[0][1]));
        // Буквалните примери в код не са метаданни.
        if (preg_match_all('/^[ \t]*(?:`{3,}|~{3,})/m', $answer) % 2
            || preg_match_all('~\[code(?:=[^\]]*)?\]~i', $answer) > preg_match_all('~\[/code\]~i', $answer)) {
            return array($content, null);
        }
        $suggestions = array();
        foreach (explode("\n", trim($match[0][0])) as $line) {
            // Моделите понякога затварят с една скоба ([/AIDA_SUGGESTION]]): иначе предложението се губи
            if (preg_match('~\A[ \t]*\[\[AIDA_SUGGESTION\]\]([^\r\n]*?)\[\[?/AIDA_SUGGESTION\]\]?[ \t\r]*\z~u', $line, $parts)) {
                $text = trim($parts[1]);
                if ($answer !== '' && $text !== '' && mb_strlen($text) <= 240 && !preg_match('~[<>\[\]\x00-\x1f\x7f]~u', $text)) {
                    $suggestions[] = $text;
                }
            }
        }

        return array($answer, $suggestions ? implode("\n", array_unique($suggestions)) : null);
    }


    /** Само по-ранните успешни отговори изразходват стъпка, включително при възстановяване. */
    public static function getSuggestionLimit($turn = null, $userId = null)
    {
        $count = max(0, min(7, (int) ai_DialogExtras::getUserConfig('CHAT_SUGGESTIONS', $userId)));
        if (!$count || empty($turn->dialogId) || empty($turn->no)) return $count;

        $query = self::getQuery();
        $query->where(array("#dialogId = [#1#] AND #no < [#2#] AND #state = 'completed'", (int) ($turn->dialogId ?? 0), (int) ($turn->no ?? 0)));
        $query->show('id');
        $query->limit($count);
        while ($count && $query->fetch()) $count--;

        return $count;
    }


    /** Съхраняват се по едно на ред; лимитът е този за конкретния отговор. */
    public static function getChatSuggestions($text, $userId = null, $turn = null)
    {
        $count = self::getSuggestionLimit($turn, $userId);
        $text = trim((string) $text);

        return $count && $text !== '' ? array_slice(explode("\n", $text), 0, $count) : array();
    }


    /**
     * Индексът на опцията, която съвпада с отговора (без значение на регистъра); null - никоя
     *
     * @param array  $ask
     * @param string $answer
     *
     * @return int|null
     */
    public static function pickedOption($ask, $answer)
    {
        $answer = mb_strtolower(trim((string) $answer));
        foreach ((array) ($ask['options'] ?? array()) as $i => $option) {
            if (mb_strtolower(trim((string) $option)) === $answer) {

                return $i;
            }
        }

        return null;
    }


    /**
     * Провереният контекст на хода: обектът, от който се пита, и връзките към системата във
     * въпроса - те не се теглят през мрежата
     *
     * @param stdClass $turn
     *
     * @return array  items - виж ai_DialogContext::getData(); links - описанието на връзките
     */
    protected static function getTurnContext($turn)
    {
        $res = array('items' => ai_DialogContext::getData($turn->context ?? null));
        $question = (string) ($turn->question ?? '');
        if (stripos($question, 'http') !== false) {
            try {
                $res['links'] = ai_DialogExtras::describeLinks($question);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
            }
        }

        return $res;
    }


    /**
     * Самостоятелният списък вижда само ходовете на видимите за потребителя диалози
     * (виж ai_Dialogs::getVisibilityCondition()). Като детайл в сингъла на диалога
     * правата вече са проверени от мастера и ходовете се подреждат по реда си.
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $mvc->setField('createdOn', 'tdClass=vtop');
        if (!empty($data->masterId)) {
            $data->query->orderBy('no', 'ASC');

            return;
        }

        $data->query->EXT('dialogKind', 'ai_Dialogs', 'externalName=kind,externalKey=dialogId');
        $data->query->EXT('dialogOwner', 'ai_Dialogs', 'externalName=createdBy,externalKey=dialogId');
        $data->query->EXT('dialogSharedUsers', 'ai_Dialogs', 'externalName=sharedUsers,externalKey=dialogId');
        ai_Dialogs::restrictToVisible($data->query, null, array('id' => 'dialogId', 'kind' => 'dialogKind', 'createdBy' => 'dialogOwner', 'sharedUsers' => 'dialogSharedUsers'));
        $data->query->orderBy('id', 'DESC');
    }


    /**
     * Самостоятелният списък показва по-малко ходове на страница и по-кратки текстове от
     * чата - иначе при много или дълги ходове страницата не се отваря
     */
    protected static function on_BeforePrepareListPager($mvc, &$res, $data)
    {
        if (empty($data->masterId)) {
            $mvc->listItemsPerPage = 20;
            $mvc->textLimit = 1000;
        }
    }


    /**
     * В сингъла на разговора ходовете се показват като чат - въпрос и отговор един под друг,
     * с автор и час; таблицата остава за самостоятелния административен списък
     */
    public function renderDetail_($data)
    {
        $dialog = $data->masterData->rec ?? null;
        // „Опитай пак“ - само за последния ход, когато собственикът може да пита и нищо не се изпълнява
        $canRetry = $dialog && ai_Dialogs::haveRightFor('ask', $dialog) && !self::getActiveTurn($dialog->id);
        $lastTurn = $canRetry ? self::getLastTurn($dialog->id ?? null) : null;
        $lastId = (int) ($lastTurn->id ?? 0);

        // Отговорените въпроси на Аида: ходът с въпроса => ходът с отговора
        $answered = array();
        foreach ((array) ($data->recs ?? array()) as $rec) {
            if (!empty($rec->answerTo)) {
                $answered[(int) $rec->answerTo] = $rec;
            }
        }

        // При обновяване на ходовете и при гласов въпрос темата може да се смени без презареждане.
        $tpl = new ET("<div class='aiChat-turns' data-subject='[#1#]'>", ht::escapeAttr($dialog->subject ?? ''));
        $comments = array();
        foreach (ai_DialogComments::getForDialog($dialog->id ?? 0) as $comment) {
            $comments[(int) ($comment->turnId ?? 0)][] = $comment;
        }
        if (!empty($comments[0]) && (empty($data->recs) || (int) (reset($data->recs)->no ?? 0) === 1)) {
            $tpl->append(ai_DialogComments::renderBefore($comments[0], null, $dialog));
        }
        if (!empty($dialog->parentDialogId) && ($parent = ai_Dialogs::fetch((int) $dialog->parentDialogId, '*', false)) && ai_Dialogs::haveRightFor('single', $parent)) {
            $tpl->append("<div class='aiChat-note'>" . tr('Продължение на') . ' ' . ht::createLink('„' . type_Varchar::escape(ai_Dialogs::makeSubject($parent->subject, 80)) . '“', array('ai_Dialogs', 'single', $parent->id)) . '</div>');
        }
        foreach ((array) ($data->rows ?? array()) as $id => $row) {
            $rec = $data->recs[$id];
            // Chat timestamps use the field's smart format; the diagnostic list keeps seconds.
            $head = $row->createdBy . ' · ' . $this->getVerbal($rec, 'createdOn');
            if ($link = ai_DialogContext::getLink($rec->context ?? null)) {
                $head .= " · {$link}";
            }
            // Отговор по подразбиране след изтекъл срок - не е писан от потребителя
            $asked = !empty($rec->answerTo) ? ($data->recs[$rec->answerTo] ?? self::fetch((int) $rec->answerTo, '*', false)) : null;
            if ($asked && (($asked->ask['answeredBy'] ?? null) === 'default')) {
                $tpl->append("<div class='aiChat-note'>" . tr('Без отговор в срок - прието по подразбиране') . ': „' . type_Varchar::escape((string) $rec->question) . '“</div>');
            } else {
                $questionId = 'aiChatQuestion' . (int) $id;
                $question = $row->question ?? '';
                $question = self::renderMessageBody($questionId, $question);
                $actions = self::renderQuestionActions($rec, $dialog);
                $tpl->append("<div class='aiChat-msg aiChat-user aiChat-entry'><div class='aiChat-head'>{$head}");
                $tpl->append($actions);
                $tpl->append("</div>{$question}</div>");
            }
            if (!empty($rec->changeNotice) && (int) $rec->createdBy === (int) core_Users::getCurrent()) {
                $tpl->append("<div class='aiChat-note'>" . type_Varchar::escape($rec->changeNotice) . '</div>');
            }

            // Компактирана история: сив ред, който се разгъва до резюмето
            if ($summary = self::getDisplayText($rec, 'summary')) {
                $tpl->append("<details class='aiChat-note aiChat-summary'><summary>" . tr('Разговорът е обобщен') . '</summary><div>' . nl2br(type_Varchar::escape($summary)) . '</div></details>');
            }

            $state = $rec->state ?? null;
            if ($state === 'completed') {
                $body = $row->answer;
            } elseif ($state === 'waiting' || ($state === 'cancelled' && !empty($rec->ask))) {
                $body = ($row->answer ?? '') . self::renderAskCard($rec, $dialog, $answered[(int) $rec->id] ?? null, $state === 'cancelled');
            } elseif ($state === 'failed' || $state === 'cancelled') {
                $body = $state === 'failed' ? "<div class='aiChat-error'>" . tr('Аида не успя да отговори') . ': ' . $row->error . '</div>' : "<div class='aiChat-pending'>" . tr('Спрян') . '</div>';
                if ($state === 'failed' && !empty($row->answer)) {
                    $body .= "<div class='aiChat-note'>" . tr('Частичен отговор - изпълнението е прекъснато') . '</div>' . ($row->answer ?? '');
                }
                if ($lastId && (int) $rec->id === $lastId) {
                    $generalBlock = ai_Dialogs::getQuestionBlock();
                    $block = $generalBlock ?: ai_Dialogs::getQuestionBlock($rec, false, $retryHint);
                    if ($block && !$generalBlock && ($row->error ?? '') !== type_Varchar::escape(tr($block))) {
                        $body .= ai_Dialogs::renderQuestionBlock($block)->getContent();
                    } elseif (!$block) {
                        if ($retryHint) $body .= "<div class='aiChat-note'>" . type_Varchar::escape(tr($retryHint)) . '</div>';
                        $body .= "<div class='aiChat-retry'>" . ht::createLink(tr('Опитай пак'), array('ai_Dialogs', 'retry', $rec->id, 'ret_url' => true), false, 'ef_icon=img/16/arrow_refresh.png,title=Същият въпрос отново') . '</div>';
                    }
                }
            } else {
                $body = self::renderWorking($dialog, $rec);
            }
            if (in_array($state, array('pending', 'running'), true)) {
                $time = self::renderElapsed($rec);
            } else {
                $time = $this->getVerbal($rec, !empty($rec->finishedOn) ? 'finishedOn' : 'startedOn');
            }
            $isReply = in_array($state, array('completed', 'waiting', 'failed', 'cancelled'), true);
            if (!empty($comments[$id])) {
                $tpl->append(ai_DialogComments::renderBefore($comments[$id], $isReply ? ($rec->finishedOn ?? $rec->startedOn ?? '') : null, $dialog));
            }
            $entryClass = $isReply ? ' aiChat-entry' : '';
            $body = $isReply ? self::renderMessageBody('aiChatAnswer' . (int) $id, $body, true) : "<div class='aiChat-body'>{$body}</div>";
            $voiceTurn = in_array($state, array('completed', 'waiting'), true) ? (int) $id : 0;
            $copy = $isReply ? self::renderCopyButton() : '';
            $tpl->append("<div class='aiChat-msg aiChat-aida{$entryClass}' data-voice-turn='{$voiceTurn}'><div class='aiChat-head'>" . ai_DialogExtras::getAidaLink() . " · {$time}{$copy}</div>{$body}</div>");
            if (!empty($comments[$id])) {
                $tpl->append(ai_DialogComments::renderBefore($comments[$id], null, $dialog));
            }
        }
        $tpl->append('</div>');
        $tpl->append($this->renderListPager($data));
        $suggestions = self::getChatSuggestions($lastTurn->suggestion ?? null, null, $lastTurn);
        if ($lastId && isset($data->recs[$lastId]) && ($lastTurn->state ?? null) === 'completed'
            && $suggestions && !self::getWaitingTurn($dialog->id ?? null)) {
            $title = type_Varchar::escape(tr('Попълване без изпращане. Tab/Shift+Tab сменят предложението напред/назад до редакция на текста; Esc скрива предложенията.'));
            $tpl->append("<div class='aiChat-suggestion' data-turn='{$lastId}' hidden><span>" . tr('Следващ въпрос') . ":</span><div class='aiChat-suggestionOptions'>");
            foreach ($suggestions as $suggestion) {
                $text = type_Varchar::escape($suggestion);
                $tpl->append("<button type='button' title='{$title}'>{$text}</button>");
            }
            $tpl->append('</div><span><kbd>Tab</kbd> - ' . tr('следващо предложение') . ' · <kbd>Shift+Tab</kbd> - ' . tr('предишно') . ' · <kbd>Esc</kbd> - ' . tr('скриване') . '</span></div>');
        }

        return $tpl;
    }


    /** Действията за целия разговор са при първия въпрос, включително при AJAX обновяване. */
    protected static function renderQuestionActions($rec, $dialog)
    {
        if ((int) ($rec->no ?? 0) !== 1) return self::renderCopyButton();
        if (Mode::isReadOnly() || Mode::is('printing') || Mode::is('text', 'plain')) return '';

        $reuse = array();
        if (ai_Dialogs::haveRightFor('ask')) {
            $reuse = array('ai_Dialogs', 'ask', 'copyTurn' => (int) ($rec->id ?? 0), 'ret_url' => true);
            $context = is_array($rec->context ?? null) ? $rec->context : array();
            foreach (ai_DialogContext::KEYS as $key) {
                if (!empty($context[$key])) $reuse[$key] = (int) $context[$key];
            }
        }
        $title = tr('Нов разговор със същия въпрос');
        if (!ai_Dialogs::usesV2Theme()) {
            return self::renderCopyButton() . ($reuse ? ht::createLink('', $reuse, false, array('class' => 'aiChat-fork', 'title' => $title, 'aria-label' => $title)) : '');
        }

        $tools = cls::get('core_RowToolbar');
        // Лентата на сингъла не се вижда в панела и не се обновява с AJAX - тук „Спри“ следва
        // състоянието на хода (то е в отпечатъка getSignature(), затова менюто се подменя)
        if (!empty($dialog->id) && ai_Dialogs::haveRightFor('ask', $dialog)
            && ($turn = self::getActiveTurn($dialog->id) ?: self::getWaitingTurn($dialog->id))) {
            $tools->addLink('Спри', array('ai_Dialogs', 'stop', $dialog->id, 'turnId' => $turn->id, 'ret_url' => true),
                array('ef_icon' => 'img/16/stop.png', 'title' => 'Спиране на Аида при следващата безопасна стъпка - извършеното дотук не се отменя',
                    'warning' => 'Да се спре ли работата на Аида по текущия въпрос?'));
        }
        $tools->addFnLink('Копиране', 'aiChatCopyMessage(this); return false;', array('ef_icon' => 'img/16/duplicate.png', 'class' => 'aiChat-copy', 'href' => '#'));
        if ($reuse) {
            $tools->addLink('Преизползване||Reuse', $reuse, array('class' => 'aiChat-fork', 'title' => $title, 'ef_icon' => 'img/16/comment_add.png'));
        }
        if (!empty($dialog->sessionId)) {
            ai_DialogEngine::addExportBtns($tools, $dialog->sessionId);
        }
        if (!empty($dialog->id) && ai_Dialogs::haveRightFor('reject', $dialog)) {
            $tools->addLink('Оттегляне', array('ai_Dialogs', 'reject', $dialog->id, 'ret_url' => array('ai_Dialogs', 'single', $dialog->id)),
                array('class' => 'aiChat-reject', 'ef_icon' => 'img/16/reject.png', 'warning' => 'Наистина ли желаете да оттеглите записа?'));
        }

        return new ET("<div class='aiChat-actions' data-label='[#1#]'>[#2#]</div>", ht::escapeAttr(tr('Действия за разговора||Conversation actions')), $tools->renderHtml(0));
    }


    /** Какво прави Аида в момента; обновява се от aiChatSetWorkingStatus(). Общо с портала за партньори */
    public static function renderWorking($dialog, $rec)
    {
        return "<div class='aiChat-working'><span class='aiChat-workingText'>" . tr(self::getWorkingStatus($dialog, $rec)) . '</span></div>';
    }


    /** Часовникът на изпълнявания въпрос; върви от aiChatInitLive(). Общ с портала за партньори */
    public static function renderElapsed($rec)
    {
        $elapsed = max(0, dt::secsBetween(dt::now(), $rec->createdOn ?? $rec->startedOn ?? null));
        $min = ht::escapeAttr(tr('мин.'));
        $sec = ht::escapeAttr(tr('сек.'));
        $duration = ($elapsed >= 60 ? intdiv($elapsed, 60) . " {$min} " : '') . ($elapsed % 60) . " {$sec}";

        return "<span class='aiChat-elapsed' data-elapsed='{$elapsed}' data-min='{$min}' data-sec='{$sec}'>{$duration}</span>";
    }


    /** Бутон за копиране на балончето извън менюто. */
    public static function renderCopyButton()
    {
        if (Mode::isReadOnly() || Mode::is('printing') || Mode::is('text', 'plain')) return '';

        $title = tr('Копиране в клипборда');

        return (string) ht::createElement('button', array('type' => 'button', 'class' => 'aiChat-copy', 'title' => $title, 'aria-label' => $title, 'onclick' => 'aiChatCopyMessage(this)'), '', true, false);
    }


    /** Shared expansion control for user questions and Aida replies. */
    public static function renderMessageBody($id, $body, $isAnswer = false)
    {
        // Repair each fragment before it can consume the next message's closing tags.
        // libxml's HTML4 parser leaves divs open across </li>; neutral tags close at list boundaries.
        $body = preg_replace_callback('~<!--.*?-->|<(?:"[^"]*"|\'[^\']*\'|[^\'">])*>~s', function ($match) {
            return preg_replace('~^<(/?)div(?=[\s/>])~i', '<$1ai-chat-block', $match[0]);
        }, (string) $body);
        $dom = new DOMDocument();
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8"><html><body>' . $body . '</body></html>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
        $body = '';
        foreach (($dom->getElementsByTagName('body')->item(0)->childNodes ?? array()) as $node) {
            $body .= $dom->saveHTML($node);
        }
        $body = preg_replace('~<(/?)ai-chat-block(?=[\s/>])~i', '<$1div', $body);

        $answerClass = $isAnswer ? ' aiChat-answer' : '';
        $toggle = ht::createElement('button', array('type' => 'button', 'class' => 'aiChat-messageToggle', 'hidden' => 'hidden', 'aria-expanded' => 'false', 'aria-controls' => $id, 'data-more' => tr('Покажи повече'), 'data-less' => tr('Покажи по-малко')), tr('Покажи повече'));

        return "<div class='aiChat-body aiChat-collapsible{$answerClass}' id='{$id}'>{$body}</div>{$toggle}";
    }


    /**
     * Картата с въпроса на Аида към потребителя: въпросът и бутон за всяка опция, докато
     * въпросът е отворен и потребителят може да отговаря; след отговор - изборът е отбелязан,
     * без бутони. Свободният отговор се пише в полето под разговора
     *
     * @param stdClass      $rec        Ходът с въпроса
     * @param stdClass|null $dialog
     * @param stdClass|null $answer     Ходът с отговора, ако има
     * @param bool          $cancelled  Въпросът е отказан със „Спри“
     * @param callable|null $renderBtn  Порталът за партньори сам е проверил, че въпросът е отворен, и дава своите бутони
     *
     * @return string
     */
    public static function renderAskCard($rec, $dialog, $answer = null, $cancelled = false, $renderBtn = null)
    {
        $ask = (array) ($rec->ask ?? array());
        $options = array_values((array) ($ask['options'] ?? array()));
        $question = core_Type::getByName('richtext')->toVerbal((string) ($ask['question'] ?? ''));

        // Приет отговор по подразбиране: картата се скрива, остава само въпросът в сиво
        if (($ask['answeredBy'] ?? null) === 'default') {

            return "<div class='aiChat-pending'>{$question}</div>";
        }
        $open = $renderBtn || !$cancelled && !$answer && $dialog && ai_Dialogs::haveRightFor('ask', $dialog) && ($waiting = self::getWaitingTurn($dialog->id)) && (int) $waiting->id === (int) $rec->id && !ai_Dialogs::getQuestionBlock();
        $picked = $answer ? self::pickedOption($ask, $answer->question) : null;

        $html = "<div class='aiChat-card'><div class='aiChat-cardQuestion'>{$question}</div>";
        if ($options) {
            $html .= "<div class='aiChat-cardOptions'>";
            foreach ($options as $i => $option) {
                $label = type_Varchar::escape((string) $option);
                if ($renderBtn) {
                    $html .= $renderBtn($i, $label);
                } elseif ($open) {
                    $html .= ht::createBtn($label, array('ai_Dialogs', 'answer', $rec->id, 'option' => $i, 'ret_url' => true), false, false, array('class' => 'aiChat-cardBtn', 'title' => tr('Отговор на Аида')));
                } else {
                    $html .= "<span class='aiChat-cardOption" . ($picked === $i ? ' aiChat-cardChosen' : '') . "'>{$label}</span>";
                }
            }
            $html .= '</div>';
        }
        $hints = array();
        if ($open && (!empty($ask['allowFreeText']) || !$options)) {
            $hints[] = tr('или свободен отговор в полето по-долу');
        }
        if ($open && !empty($ask['answerBy']) && isset($ask['defaultAnswer'])) {
            $hints[] = tr('Без отговор до') . ' ' . dt::mysql2verbal($ask['answerBy'], 'smartTime') . ' ' . tr('се приема') . ' „' . type_Varchar::escape($ask['defaultAnswer']) . '“';
        }
        if ($cancelled) {
            $hints[] = tr('Спрян');
        }
        foreach ($hints as $hint) {
            $html .= "<div class='aiChat-cardHint'>{$hint}</div>";
        }

        return $html . '</div>';
    }


    /**
     * Дълъг въпрос, отговор или грешка се показва до $textLimit знака, срязан на край на ред,
     * с връзка за сваляне на целия текст (виж act_ExportText())
     */
    protected static function on_BeforeGetVerbal($mvc, &$res, $rec, $field)
    {
        $text = is_object($rec) && in_array($field, self::LONG_TEXT_FIELDS, true) ? (string) ($rec->{$field} ?? '') : '';
        $limit = (int) $mvc->textLimit;
        if (mb_strlen($text) <= $limit) {

            return;
        }
        $cut = mb_substr($text, 0, $limit);
        $lineEnd = mb_strrpos($cut, "\n");
        if ($lineEnd > $limit / 2) {
            $cut = mb_substr($cut, 0, $lineEnd);
        }
        $res = $mvc->fields[$field]->type->toVerbal($cut . "\n…");
        if ($mvc->haveRightFor('exporttext', $rec)) {
            $link = '<div>' . ht::createLink(tr('Свали целия текст'), array($mvc, 'exportText', $rec->id, 'field' => $field), false, 'ef_icon=img/16/download.png') . '</div>';
            if ($res instanceof core_ET) {
                $res->append($link);
            } else {
                $res .= $link;
            }
        }

        return false;
    }


    /**
     * Сваля целия въпрос, отговор или грешка на хода като TXT
     */
    public function act_ExportText()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        expect(in_array($field = Request::get('field'), self::LONG_TEXT_FIELDS, true));
        $this->requireRightFor('exporttext', $rec);

        $content = self::getDisplayText($rec, $field);
        $filename = 'aida_dialog_' . (int) ($rec->dialogId ?? 0) . '_' . (int) ($rec->no ?? 0) . "_{$field}.txt";
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: no-cache');

        echo $content;
        // flush() преди shutdown(false) - иначе рамката подменя отговора (виж llm_Sessions::act_ExportMessages())
        flush();
        core_App::shutdown(false);
    }


    /**
     * Текст за визуализация или сваляне, без промяна на записаното съдържание.
     *
     * @param object $rec Ход на разговора.
     * @param string $field question, answer, error или summary.
     * @return string
     */
    public static function getDisplayText($rec, $field)
    {
        $text = (string) ($rec->{$field} ?? '');
        if (!core_Users::haveRole('debug')) {
            if ($field === 'summary') $text = '';
            if ($text !== '' && ($field === 'error' || ($field === 'answer' && strpos($text, '｜DSML｜') !== false))) {
                $text = tr(self::PUBLIC_ERROR);
            }
        }
        cls::get(__CLASS__)->invoke('AfterPrepareDisplayText', array(&$text, $field, $rec));

        return $text;
    }


    /**
     * Целият текст на хода се сваля с правото да се чете разговорът му
     */
    protected static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action === 'exporttext') {
            $dialog = !empty($rec->dialogId) ? ai_Dialogs::fetch($rec->dialogId, '*', false) : null;
            $requiredRoles = $dialog ? cls::get('ai_Dialogs')->getRequiredRoles('single', $dialog, $userId) : 'no_one';
        }
    }


    /** Източниците под отговора; адресите идват от модела, затова само http(s) става връзка */
    public static function renderSources($sources)
    {
        $items = '';
        foreach ($sources as $source) {
            if (!preg_match('~^https?://~i', $source['url'])) continue;
            $items .= '<li><a target="_blank" rel="noopener noreferrer" href="' . htmlspecialchars($source['url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
                . htmlspecialchars($source['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a></li>';
        }

        return $items === '' ? '' : '<div class="llm-source-refs"><strong>' . tr('Източници от справките') . '</strong><ul>' . $items . '</ul></div>';
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        foreach (array('answer', 'error', 'summary') as $field) {
            if (!isset($row->{$field})) continue;
            $text = self::getDisplayText($rec, $field);
            if ($text !== (string) ($rec->{$field} ?? '')) {
                $row->{$field} = core_Type::escape($text);
            }
        }
        if (isset($row->answer)) $row->answer .= self::renderSources(ai_DialogEngine::getSources($rec->answerMessageId ?? null));
        if (!empty($rec->dialogId) && ai_Dialogs::haveRightFor('single', $rec->dialogId)) {
            $row->dialogId = ht::createLink('#' . $rec->dialogId, array('ai_Dialogs', 'single', $rec->dialogId));
        }
        // Дебъг списъкът: точни часове и колко секунди са минали до старта на работника и в изпълнението
        if (isset($fields['-list'])) {
            $times = array();
            foreach (array('createdOn' => 'Създаване', 'startedOn' => 'Начало', 'finishedOn' => 'Край') as $field => $caption) {
                if (!empty($rec->{$field})) {
                    $times[] = "<span class='quiet' style='text-align:right;white-space:nowrap'>" . tr($caption)
                        . ":</span><span style='white-space:nowrap'>" . dt::mysql2verbal($rec->{$field}, 'd.m.Y H:i:s') . '</span>';
                }
            }
            $row->createdOn = $times ? "<div style='display:grid;grid-template-columns:max-content max-content;column-gap:0.4em;line-height:1.7'>" . implode('', $times) . '</div>' : '';
            if (!empty($rec->startedOn) && !empty($rec->createdOn)) {
                $row->waitSecs = max(0, strtotime($rec->startedOn) - strtotime($rec->createdOn));
            }
            if (!empty($rec->finishedOn) && !empty($rec->startedOn)) {
                $row->runSecs = max(0, strtotime($rec->finishedOn) - strtotime($rec->startedOn));
            }
        }
        $mvc->invoke('AfterPrepareClientRow', array(&$row, $rec));
    }
}
