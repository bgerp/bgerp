<?php


/**
 * Клас 'ai_DialogEngine' - връзката на разговора с модела при инсталация без smart
 *
 * Със smart работи неговият клас със същото име. Тук въпросът се изпраща до отдалечен сървър (виж aida_Turns), а
 * сесията е там: оттук се вижда само каквото той е върнал. Функциите са същите като в smart.
 *
 * @category  bgerp
 * @package   ai
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_DialogEngine
{
    // Настройки и откази

    /** Типът на полетата, които сочат сесия, нейно съобщение или токън: записите им не са в тази инсталация */
    public static function getKeyType($what)
    {
        return 'int';
    }


    /** Настройка на разговорите */
    public static function getConfig($name, $default)
    {
        return $default;
    }


    /** Очакван отказ с причина за потребителя, който не е грешка на системата */
    public static function refuse($message)
    {
        throw new aida_exception_Refusal($message);
    }


    /** Дали изключението е очакван отказ (не се докладва като грешка) */
    public static function isRefusal($e)
    {
        return $e instanceof aida_exception_Refusal;
    }


    /** Дали разговор може да се започне с „Дебъг“ */
    public static function isDebugOnDemand()
    {
        return false;
    }


    /** Спира с причината, ако Аида не може да води разговори */
    public static function checkReady()
    {
        if ($problem = aida_Servers::getProblem()) self::refuse($problem);
    }


    /** Аида в портала за партньори още работи само в инсталация със smart */
    public static function getPartnerSettings()
    {
        return null;
    }


    /** Общият срок на агента в секунди; 0 - без собствен срок */
    public static function getAgentRunSeconds()
    {
        return 0;
    }


    /** Собствената фирма за промпта */
    public static function ownCompanyValues()
    {
        return aida_utility_OwnCompany::getValues();
    }


    // Сесията на разговора

    /** Състоянието на сесията по последния ѝ ход или, без номера ѝ, по $turnKey; null - няма я. Полетата са както в smart */
    public static function getSession($sessionId, $turnKey = null)
    {
        $rec = !$sessionId && $turnKey ? aida_Turns::fetchByDialogKey($turnKey, true) : aida_Turns::getLast($sessionId, true);
        if (!$rec || !$rec->sessionId) return null;
        $isFinal = aida_Turns::isFinal($rec);

        return (object) array('id' => (int) $rec->sessionId, 'state' => $rec->state, 'finishedOn' => $rec->finishedOn, 'result' => (string) ($rec->reply['error'] ?? ''),
            'terminal' => $isFinal && $rec->state !== 'waiting', 'continuable' => $isFinal && !empty($rec->progress['continuable']),
            'turnKey' => $rec->dialogKey, 'askedOn' => $rec->state === 'waiting' ? $rec->finishedOn : null);
    }


    /** Изпълнява един ход и връща отговора му */
    public static function runTurn($request, $onStep = null)
    {
        return aida_Turns::run($request, $onStep);
    }


    /**
     * Отговорът на последния ход в сесията
     *
     * @return array  state, sessionId, content, error, ask, questionMessageId, answerMessageId
     */
    public static function getTurnReply($sessionId, $error = null)
    {
        $rec = $error === null ? aida_Turns::getLast($sessionId, true) : null;
        if ($rec) return aida_Turns::getReply($rec);

        return array('state' => 'failed', 'sessionId' => (int) $sessionId ?: null, 'content' => null, 'error' => $error ?? 'Изпълнението е прекъснато',
            'ask' => null, 'questionMessageId' => null, 'answerMessageId' => null);
    }


    /** Спира хода; подагентите му спира сървърът */
    public static function cancelTurn($turnKey, $sessionId, $withChildren = true)
    {
        return aida_Turns::cancel($turnKey);
    }


    /** Приключва с грешка сесия с умрял изпълнител */
    public static function failSession($sessionId, $error)
    {
        aida_Turns::abandon($sessionId, $error);
    }


    /** Секундите работа, които не се броят в срока на хода */
    public static function getDelegationCredit($sessionId, $turnKey)
    {
        $rec = aida_Turns::fetchByDialogKey($turnKey);

        return $rec ? (int) ($rec->progress['credit'] ?? 0) : 0;
    }


    /** С какво се занимава сесията в момента */
    public static function getActivity($sessionId, $since = null)
    {
        $rec = aida_Turns::getLast($sessionId);
        if (!$rec || aida_Turns::isFinal($rec)) return array('step' => 'none');

        return $rec->cancelOn ? array('step' => 'cancelled') : ($rec->progress['activity'] ?? array('step' => 'none'));
    }


    /** Запълването на контекста на модела; null - неизвестно */
    public static function getContextUsage($sessionId, $allowEstimate = true)
    {
        $usage = aida_Turns::getLast($sessionId)->progress['context'] ?? null;

        return $usage && ($allowEstimate || empty($usage['estimated'])) ? $usage : null;
    }


    /** Пуска отделна задача; единствената е темата на разговора. null - не е тръгнала */
    public static function startDetached($agentName, $values, $timeout)
    {
        return aida_Turns::startSubject($values, $timeout);
    }


    /** Отговорът на отделната задача; празен текст - приключила е без отговор */
    public static function getDetachedAnswer($sessionId)
    {
        return aida_Turns::getSubject($sessionId);
    }


    /** Публичните страници, които отговорът е ползвал */
    public static function getSources($messageId)
    {
        return aida_Turns::getSources($messageId);
    }


    // Цена и отчитане

    /** Дали заявките на потребителя се отчитат като външно потребление */
    public static function isExternalUsage($userId)
    {
        return false;
    }


    /** Текущият потребител, ако вижда собствените си външни разходи; иначе null */
    public static function getPersonalCostUserId()
    {
        return null;
    }


    /** Разходът на сесията за показване */
    public static function getCosts($sessionId, $personalUserId, $context)
    {
        return aida_Turns::getLast($sessionId)->progress['costs'] ?? array();
    }


    // Чия е сесията - за правата върху чуждите разговори. Тук са само номерата на сесиите на разговорите

    /** Собствеността на сесия */
    public static function getOwnership($sessionId)
    {
        $dialog = $sessionId ? ai_Dialogs::fetchBySession((int) $sessionId) : null;

        return $dialog ? (object) array('id' => (int) $sessionId, 'createdBy' => $dialog->createdBy) : null;
    }


    /** Сесията, в която се изпълнява текущото действие на Аида */
    public static function getCurrentSession()
    {
        $id = aida_CommandRuns::getCurrentSessionId();

        return $id ? array('id' => $id, 'rootId' => $id) : null;
    }


    /** Собствеността на всички сесии */
    public static function getAllOwnership()
    {
        return array();
    }


    /** Сесиите на задачите по разписание */
    public static function getScheduledSessionIds($exceptUserId = null)
    {
        return array();
    }


    /** Всички подчинени сесии на дадените главни */
    public static function getDescendantSessionIds($rootIds)
    {
        return array();
    }


    /** Дали агентът определя темите на разговорите */
    public static function isSubjectAgent($agentId)
    {
        return false;
    }


    // Връзки към техническите екрани

    /** Адресът на техническата сесия */
    public static function getSessionUrl($sessionId)
    {
        return null;
    }


    /** Бутоните за сваляне на сесията */
    public static function addExportBtns($toolbar, $sessionId)
    {
    }


    /** Името и адресът на агента на сесията */
    public static function getAgentLink($sessionId)
    {
        return null;
    }


    /** Името и адресът на архивния промпт на стар диалог */
    public static function getPromptLink($promptId)
    {
        return null;
    }


    /** SQL за времетраенето на сесията */
    public static function getDurationSql($sessionField)
    {
        return 'NULL';
    }


    // Процесът на работника

    /** PHP за команден ред; празно - работникът тръгва през уеб сървъра */
    public static function getPhpBin()
    {
        return '';
    }


    /** Грешка в работника вече не стига до браузъра */
    public static function watchWorker()
    {
    }


    /** Подготвя обкръжението на работник от команден ред */
    public static function prepareCliWorker()
    {
    }


    /** Срокът на процеса */
    public static function limitWorker($timeout)
    {
        core_App::setTimeLimit($timeout + aida_Turns::OVERRUN_GRACE + 60);
    }
}
