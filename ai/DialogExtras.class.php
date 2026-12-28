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

    /** Дали потребителят (по подразбиране текущият) може да ползва Аида */
    public static function canUseAi($userId = null)
    {
        if (isset($userId) ? (int) $userId === (int) core_Users::SYSTEM_USER : core_Users::isSystemUser()) return true;

        return core_Users::haveRole('ai', $userId);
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


    /** Заявката не връща документи и папки, които са секретни */
    public static function restrictQuery($query)
    {
        aida_SecretFolders::restrictQuery($query, true);
    }


    // Потребителят на Аида и известията

    /** Служебният потребител на Аида; 0, ако го няма */
    public static function getAidaId()
    {
        return aida_ServiceUser::getId();
    }


    /** Името на Аида като връзка към профила ѝ */
    public static function getAidaLink()
    {
        return aida_ServiceUser::getId() ? aida_ServiceUser::getLink() : tr('Аида');
    }


    /** Аида работи: никът ѝ се оцветява като на активен потребител */
    public static function touchAida()
    {
        aida_ServiceUser::touchActivity();
    }


    /** Известие за разговора; false, ако потребителят не трябва да го получи */
    public static function notify($message, $url, $userId, $priority = null)
    {
        return ai_Reports::notify($message, $url, $userId, $priority);
    }


    /** Известието за отчета от разговора е прочетено */
    public static function clearReport($url)
    {
        ai_Reports::clearForSource($url);
    }


    /** Затваря статуса с въпроса на Аида за текущия потребител */
    public static function dismissQuestionStatus($turnId, $token)
    {
    }


    // Задачи по разписание

    /** Дали управляващите задачата виждат сесиите ѝ */
    public static function taskSessionsOpenTo($taskId, $userId)
    {
        return class_exists('ai_ScheduledTasks') && ai_ScheduledTasks::sessionsOpenTo($taskId, $userId);
    }


    /** Сесиите на задачи, които потребителят не вижда */
    public static function getHiddenTaskSessionIds($userId)
    {
        if (!class_exists('ai_ScheduledTasks')) return array();
        $eligible = ai_ScheduledTasks::eligible($userId);
        if ($eligible && core_Users::haveRole('admin', $userId)) return array();

        return ai_DialogEngine::getScheduledSessionIds($eligible ? $userId : null);
    }


    /** Класът с документите на задачите; null, ако го няма */
    public static function getTaskReferencesClass()
    {
        return class_exists('ai_ScheduledTaskReferences') ? 'ai_ScheduledTaskReferences' : null;
    }


    /**
     * Изпълненията на задачи, създали или променили документа, които потребителят вижда под него
     *
     * @return array  [{sessionId, title, ownerId, createdOn, url - отчетът или задачата; null без права}]
     */
    public static function getDocumentTasks($containerId, $userId)
    {
        $res = array();
        foreach (ai_ScheduledTaskReferences::getTasksFor($containerId, $userId) as $item) {
            $url = null;
            if (ai_ScheduledTasks::haveRightFor('single', $item->task, $userId)) {
                $url = array('ai_ScheduledTasks', 'single', $item->task->id ?? null);
                $url = ai_Reports::getUrlForSource($url, $userId, $item->rec->sessionId) ?? $url;
            }
            $res[] = (object) array('sessionId' => $item->rec->sessionId, 'title' => (string) ($item->task->title ?? ''),
                'ownerId' => $item->task->ownerId, 'createdOn' => $item->rec->createdOn ?? null, 'url' => $url);
        }

        return $res;
    }


    /** Създава потвърдената от потребителя задача */
    public static function completeTaskProposal($turn, $dialog)
    {
        return aida_TaskProposals::complete($turn, $dialog);
    }


    // Глас

    /** Микрофонът и говорителите на страницата */
    public static function attachVoice($tpl, $dialog = null)
    {
        aida_Voice::attach($tpl, $dialog);
    }


    /** Гласовата заявка е от отворена от потребителя страница */
    public static function requireVoiceToken()
    {
        ai_utility_VoicePanel::requireToken();
    }


    /** Отговаря на гласова заявка */
    public static function respondVoice($mvc)
    {
        aida_Voice::respond($mvc);
    }


    /** Връща състоянието на разговора на гласовия изглед */
    public static function sendVoiceSnapshot($mvc, $dialog)
    {
        ai_utility_VoicePanel::snapshot($mvc, $dialog);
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
        return aida_Skills::getKeys();
    }


    /** Името, под което се пазят бележките за умението; null, ако няма такова */
    public static function findSkillKey($name)
    {
        return in_array($name, aida_Skills::getKeys(), true) ? $name : null;
    }


    /** Името на умението за показване. За уменията на сървъра тук има само номер */
    public static function getSkillTitle($key)
    {
        $prefix = aida_utility_SkillSet::PREFIX;

        return strpos($key, $prefix) === 0 ? substr($key, strlen($prefix)) : tr('Умение на Аида');
    }


    /** Типът на полето с уменията на задача по разписание: само собствените. Общите Аида намира сама при изпълнението */
    public static function getSkillsType()
    {
        return 'aida_type_Skills';
    }


    /** Уменията за зареждане при старт: стойността за записа и грешка */
    public static function parseSkills($value)
    {
        $keys = aida_Skills::getKeys();
        $res = array();
        foreach (is_array($value) ? $value : explode(',', (string) $value) as $name) {
            $name = trim((string) $name);
            if ($name === '') continue;
            $key = in_array($name, $keys, true) ? $name : aida_utility_SkillSet::PREFIX . $name;
            if (!in_array($key, $keys, true)) return array(null, "Няма собствено умение {$name}. Общите умения не се избират: Аида ги намира сама при всяко изпълнение.");
            $res[$key] = $key;
        }

        return array($res ? implode(',', $res) : null, null);
    }


    /** Имената на записаните умения */
    public static function getSkillNames($value)
    {
        return array_values(array_intersect(explode(',', (string) $value), aida_Skills::getKeys()));
    }


    /** Уменията за избор във формата */
    public static function getSkillOptions($value)
    {
        $keys = aida_Skills::getKeys();

        return array('options' => $keys ? array_combine($keys, array_map(array(__CLASS__, 'getSkillTitle'), $keys)) : array(),
            'value' => implode(',', self::getSkillNames($value)) ?: null);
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
        $target = aida_utility_ObjectNotes::resolve('#F' . (int) $folderId);
        $notes = $target ? aida_utility_ObjectNotes::collect(array($target), array(array('ai_Briefs', 'getNotes')), array(), true) : array();

        return aida_utility_ObjectNotes::formatFolder($folderId, $notes[$target['key'] ?? ''] ?? array());
    }


    /** Бележките за контрагентите с тези папки */
    public static function getCounterpartyNotes($folderIds, $limit)
    {
        $sections = array_filter(array_map(array(__CLASS__, 'getFolderNotes'), aida_utility_ObjectNotes::filterCounterparties($folderIds)));

        return implode('', array_slice($sections, 0, $limit));
    }


    /** Дали за обекта има бележки */
    public static function hasNotes($handle)
    {
        $target = aida_utility_ObjectNotes::resolve($handle);

        return $target && aida_utility_ObjectNotes::collect(array($target), array(array('ai_Briefs', 'getNotes'), array('ai_Memories', 'getNotes'), array('aida_utility_ObjectNotes', 'getStatusNotes')));
    }


    /** Описва връзките към системата в текста */
    public static function describeLinks($text)
    {
        return aida_ContextLinks::describeText($text);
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


    /** Свободен текст от модела за показване и запис */
    public static function normalizeText($text)
    {
        return aida_utility_GeneratedText::normalize($text);
    }


    /** Отговорът на модела като richtext на bgERP */
    public static function normalizeAnswer($text)
    {
        return aida_utility_Richtext::normalize($text);
    }
}
