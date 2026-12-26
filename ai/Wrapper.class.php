<?php


/**
 * Клас 'ai_Wrapper' - табовете на разговорите с Аида при инсталация без smart
 *
 * Със smart работи неговият клас със същото име.
 *
 * @category  bgerp
 * @package   ai
 *
 * @copyright 2006 - 2026 Experta OOD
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

        // Вътрешните модели - за програмисти (роля debug)
        $this->TAB('ai_DialogTurns', 'Дебъг->Ходове', 'debug');
        $this->TAB('ai_DialogReferences', 'Дебъг->Връзки', 'debug');
        $this->TAB('ai_DealDetailImports', 'Дебъг->Импорт на редове', 'debug');
        $this->TAB('ai_FileDrafts', 'Дебъг->Файлови чернови', 'debug');
        $this->TAB('ai_CompanyReactivations', 'Дебъг->Реактивация', 'debug');
    }


    /** Вместо формата за въпрос се показва защо Аида не отговаря */
    public static function on_GetQuestionBlock($mvc, &$message, $userId = null, $repeatTurn = null, &$retryHint = null)
    {
        if ($message === null) $message = ai_DialogEngine::NOT_CONNECTED;
    }
}
