<?php


/**
 * Клас 'ai_DialogExtras' - какво има около разговора с Аида при инсталация без smart
 *
 * Със smart работи неговият клас със същото име. Тук няма глас, бележки, задачи по разписание и отчети;
 * достъпът, известията и границата за секретни папки работят. Функциите са същите като в smart.
 *
 * @category  bgerp
 * @package   ai
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_DialogExtras
{
    // Достъп и настройки

    /** Дали текущият потребител може да ползва Аида */
    public static function canUseAi()
    {
        return core_Users::isSystemUser() || core_Users::haveRole('ai');
    }


    /** Лична настройка на потребителя */
    public static function getUserConfig($name, $userId = null)
    {
        return null;
    }


    /** Дали токънът на външен агент още важи за потребителя */
    public static function isTokenUsable($tokenId, $userId)
    {
        return false;
    }


    /** Дали папката е секретна */
    public static function isSecretFolder($folderId)
    {
        return aida_SecretFolders::isSecret($folderId);
    }


    /** Дали Аида може да чете документа, нишката или папката от контекста */
    public static function allowsContext($context)
    {
        return aida_SecretFolders::allowsContext($context);
    }


    // Потребителят на Аида и известията

    /** Служебният потребител на Аида; 0, ако го няма */
    public static function getAidaId()
    {
        return 0;
    }


    /** Името на Аида */
    public static function getAidaLink()
    {
        return tr('Аида');
    }


    /** Аида работи: никът ѝ се оцветява като на активен потребител */
    public static function touchAida()
    {
    }


    /** Известие за разговора; false, ако потребителят не трябва да го получи */
    public static function notify($message, $url, $userId, $priority = null)
    {
        $userId = (int) $userId;
        if ($userId < 1 || $userId === (int) core_Users::getCurrent() || Mode::is('preventNotifications') || !core_Users::isActiveUserId($userId)) return false;
        $dialog = ($url[0] ?? null) === 'ai_Dialogs' && !empty($url[2]) ? ai_Dialogs::fetch((int) $url[2], '*', false) : null;
        if (!$dialog || !ai_Dialogs::haveRightFor('single', $dialog, $userId)) return false;
        $message = aida_utility_GeneratedText::normalize((string) $message);
        bgerp_Notifications::add($message, array('ai_Dialogs', 'single', $dialog->id), $userId, $priority);

        return true;
    }


    /** Известието за отчета от разговора е прочетено */
    public static function clearReport($url)
    {
    }


    /** Затваря статуса с въпроса на Аида за текущия потребител */
    public static function dismissQuestionStatus($turnId, $token)
    {
    }


    // Задачи по разписание

    /** Дали управляващите задачата виждат сесиите ѝ */
    public static function taskSessionsOpenTo($taskId, $userId)
    {
        return false;
    }


    /** Сесиите на задачи, които потребителят не вижда */
    public static function getHiddenTaskSessionIds($userId)
    {
        return array();
    }


    /** Класът с документите на задачите; null, ако го няма */
    public static function getTaskReferencesClass()
    {
        return null;
    }


    /** Изпълненията на задачи, създали или променили документа */
    public static function getDocumentTasks($containerId, $userId)
    {
        return array();
    }


    /** Създава потвърдената от потребителя задача */
    public static function completeTaskProposal($turn, $dialog)
    {
        return ai_DialogEngine::refuse('Задачите по разписание не са налични в тази инсталация.');
    }


    // Глас

    /** Микрофонът и говорителите на страницата */
    public static function attachVoice($tpl, $dialog = null)
    {
    }


    /** Гласовата заявка е от отворена от потребителя страница */
    public static function requireVoiceToken()
    {
        expect404(false);
    }


    /** Отговаря на гласова заявка */
    public static function respondVoice($mvc)
    {
        expect404(false);
    }


    /** Връща състоянието на разговора на гласовия изглед */
    public static function sendVoiceSnapshot($mvc, $dialog)
    {
        expect404(false);
    }


    /** Собствените диктовки на потребителя от изброените сесии */
    public static function getDictationSessions($ids)
    {
        return array();
    }


    /** Диктовката минава към сесията на разговора */
    public static function linkDictation($id, $sessionId, $turnId)
    {
    }


    // Паметта, брифовете и визуалните материали

    /** Обектът на бележка, ако потребителят и Аида имат достъп до него; иначе null (виж aida_utility_ObjectNotes::resolve()) */
    public static function resolveObject($handle, $userId = null)
    {
        return aida_utility_ObjectNotes::resolve($handle, $userId);
    }


    /** Имената на уменията, към които може да се върже бележка */
    public static function getSkillKeys()
    {
        return array();
    }


    /** Името, под което се пазят бележките за умението; null, ако няма такова */
    public static function findSkillKey($name)
    {
        return null;
    }


    /** Дали умение ползва визуалната група */
    public static function isVisualGroupUsed($groupId)
    {
        return false;
    }


    /** Дали тук могат да се събират автоматични брифове */
    public static function canCollectBriefs()
    {
        return false;
    }


    /** Адресът на сесиите, събрали брифовете; null, ако потребителят не ги вижда */
    public static function getBriefReviewsUrl()
    {
        return null;
    }


    // Текстът за модела и отговорът му

    /** Бележките за папката */
    public static function getFolderNotes($folderId)
    {
        return '';
    }


    /** Бележките за контрагентите с тези папки */
    public static function getCounterpartyNotes($folderIds, $limit)
    {
        return '';
    }


    /** Дали за обекта има бележки */
    public static function hasNotes($handle)
    {
        return false;
    }


    /** Описва връзките към системата в текста: не е нужно, докато въпросите не се изпращат */
    public static function describeLinks($text)
    {
        return '';
    }


    /** Дали списъкът на модела е достъпен за Аида */
    public static function canListType($type)
    {
        return aida_utility_TypeCatalog::canList($type);
    }


    /** Дали записите на модела са достъпни за Аида */
    public static function canReadRecordType($type)
    {
        return aida_utility_TypeCatalog::getRecordBlock($type) === null;
    }


    /** Стойностите на формата, както се подават при повторно изпращане */
    public static function collectFormValues($form)
    {
        return aida_utility_FormValues::collectFormValuesForResubmit($form);
    }


    /** Отговорът на модела като richtext на bgERP */
    public static function normalizeAnswer($text)
    {
        return aida_utility_Richtext::normalize($text);
    }
}
