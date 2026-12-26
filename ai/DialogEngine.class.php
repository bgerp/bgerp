<?php


/**
 * Клас 'ai_DialogEngine' - връзката на разговора с модела при инсталация без smart
 *
 * Със smart работи неговият клас със същото име. Тук Аида още не е свързана с отдалечена услуга:
 * въпрос не се приема, а записаните разговори се отварят. Функциите са същите като в smart.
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
    /** Защо не може да се зададе въпрос */
    const NOT_CONNECTED = 'Аида още не е свързана. Записаните разговори могат да се четат.';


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
        self::refuse(self::NOT_CONNECTED);
    }


    /** Общият срок на агента в секунди; 0 - без собствен срок */
    public static function getAgentRunSeconds()
    {
        return 0;
    }


    /** Собствената фирма за промпта */
    public static function ownCompanyValues()
    {
        return array();
    }


    // Сесията на разговора

    /** Състоянието на сесията; null - няма я */
    public static function getSession($sessionId)
    {
        return null;
    }


    /** Изпълнява един ход и връща отговора му */
    public static function runTurn($request, $onStep = null)
    {
        return self::getTurnReply($request['sessionId'] ?? null, self::NOT_CONNECTED);
    }


    /**
     * Отговорът на последния ход в сесията
     *
     * @return array  state, sessionId, content, error, ask, questionMessageId, answerMessageId
     */
    public static function getTurnReply($sessionId, $error = null)
    {
        return array('state' => 'failed', 'sessionId' => (int) $sessionId ?: null, 'content' => null, 'error' => $error ?? self::NOT_CONNECTED,
            'ask' => null, 'questionMessageId' => null, 'answerMessageId' => null);
    }


    /** Спира хода; тук никой ход не работи */
    public static function cancelTurn($turnKey, $sessionId, $withChildren = true)
    {
        return 'cancelled';
    }


    /** Приключва с грешка сесия с умрял изпълнител */
    public static function failSession($sessionId, $error)
    {
    }


    /** Секундите работа, които не се броят в срока на хода */
    public static function getDelegationCredit($sessionId, $turnKey)
    {
        return 0;
    }


    /** С какво се занимава сесията в момента */
    public static function getActivity($sessionId, $since = null)
    {
        return array('step' => 'none');
    }


    /** Запълването на контекста на модела; null - неизвестно */
    public static function getContextUsage($sessionId, $allowEstimate = true)
    {
        return null;
    }


    /** Пуска отделна задача; null - не е тръгнала */
    public static function startDetached($agentName, $values, $timeout)
    {
        return null;
    }


    /** Отговорът на отделната задача; празен текст - приключила е без отговор */
    public static function getDetachedAnswer($sessionId)
    {
        return '';
    }


    /** Публичните страници, които отговорът е ползвал */
    public static function getSources($messageId)
    {
        return array();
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
        return array();
    }


    // Чия е сесията - за правата върху чуждите разговори. Тук сесии няма

    /** Собствеността на сесия */
    public static function getOwnership($sessionId)
    {
        return null;
    }


    /** Сесията, в която се изпълнява текущото действие на Аида */
    public static function getCurrentSession()
    {
        return null;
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
        core_App::setTimeLimit($timeout + 60);
    }
}
