<?php


/**
 * Клас 'ai_Wrapper' - табовете на разговорите с Аида при инсталация без smart
 *
 * Със smart работи неговият клас със същото име.
 *
 * @category  bgerp
 * @package   ai
 *
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_Wrapper extends plg_ProtoWrapper
{
    /** Общ клас на екраните на Аида */
    public $htmlClass = 'ai-workspace';


    /**
     * Описание на табовете
     */
    public function description()
    {
        $this->TAB('ai_Dialogs', 'Диалози', 'ai');

        $this->TAB('ai_Memories', 'Памет->Бележки', 'ai,aiMaster,admin');
        $this->TAB('ai_Briefs', 'Памет->Бриф информация', 'aiMaster,admin');
        $this->TAB('presentation_Register', 'Памет->Презентации', 'ai,aiMaster,ceo,admin');
        $this->TAB('ai_VisualMaterials', 'Визуални->Материали', 'ai,aiMaster,admin');
        $this->TAB('ai_VisualGroups', 'Визуални->Групи', 'ai,aiMaster,admin');

        $this->TAB('ai_ScheduledTasks', 'По разписание->Задачи', 'admin,aiMaster');
        $this->TAB('ai_Reports', 'По разписание->Отчети', 'user');
        $this->TAB('aida_Usage', 'Потребление', 'aiMaster,admin');

        $this->TAB('aida_Skills', 'Настройки->Умения', 'aiMaster,admin');
        $this->TAB('aida_Servers', 'Настройки->Връзка', 'admin');
        $this->TAB('aida_CommandRuns', 'Настройки->Какво е правила', 'admin');

        // Вътрешните модели - за програмисти (роля debug)
        $this->TAB('ai_DialogTurns', 'Дебъг->Ходове', 'debug');
        $this->TAB('aida_Turns', 'Дебъг->Въпроси до сървъра', 'debug');
        $this->TAB('ai_DialogReferences', 'Дебъг->Връзки', 'debug');
        $this->TAB('ai_ScheduledTaskWatches', 'Дебъг->Следени документи', 'debug');
        $this->TAB('ai_DealDetailImports', 'Дебъг->Импорт на редове', 'debug');
        $this->TAB('ai_FileDrafts', 'Дебъг->Файлови чернови', 'debug');
        $this->TAB('ai_CompanyReactivations', 'Дебъг->Реактивация', 'debug');
    }


    /** Разговорът продължава на сървъра, на който е започнал: вижда се, когато е резервният */
    public static function on_AfterPrepareClientRow($mvc, &$row, $rec)
    {
        if (isset($row->chatMeta) && aida_Servers::isBackupNumber($rec->sessionId ?? null)) $row->chatMeta .= ' · ' . tr('На резервния сървър');
    }


    /** Само авторът вижда указанията за връзка, обслужване, място и абонамент. Другите откази и диагностиката остават скрити. */
    public static function on_AfterPrepareDisplayText($mvc, &$text, $field, $rec)
    {
        if (!($mvc instanceof ai_DialogTurns) || $field !== 'error' || ($rec->state ?? null) !== 'failed') return;

        $userId = (int) core_Users::getCurrent();
        if ($userId <= 0 || $userId !== (int) ($rec->createdBy ?? 0) || core_Users::haveRole('debug')) return;

        // Кодът no_subscription се използва и за други ограничения, включително лични лимити.
        $reason = $rec->error ?? null;
        $noSeat = 'Нямате активно място за Аида. Обърнете се към администратора.';
        if ($reason === $noSeat || $reason === aida_Turns::ERRORS['not_serving'] || in_array($reason, aida_Turns::CONNECTION_ERRORS, true)) {
            $text = tr($reason);
        } elseif ($reason === aida_Turns::ERRORS['no_subscription']
            || $reason === 'Няма наличен ресурс за Аида. Необходимо е добавяне на ресурс или подновяване на абонамента.') {
            $text = tr('Няма наличен ресурс за Аида. Обърнете се към администратора за подновяване на абонамента или добавяне на ресурс.');
        }
    }


    /** Вместо формата за въпрос се показва защо Аида не отговаря */
    public static function on_GetQuestionBlock($mvc, &$message, $userId = null, $repeatTurn = null, &$retryHint = null)
    {
        if ($message === null) $message = aida_Servers::getProblem();
    }
}
