<?php


/**
 * Бутон „Аида“ - въпрос към Аида с контекст: в лентата на всеки документ (веднага след
 * „Редакция“) и след „Нов“ под списъка с нишки на папката. Води към формата за въпрос (ai_Dialogs::act_Ask)
 * с containerId или folderId, които се проверяват срещу правата на питащия (ai_DialogContext).
 * Показва се на потребители с право за разговори с Аида (ai_Dialogs, canAsk) и с роля за AI
 * (ai_DialogExtras::canUseAi()).
 *
 * Инсталира се като family плъгин на core_Master (документите) и върху doc_Threads (папките) -
 * виж ai_Setup::loadSetupData().
 *
 * @category  bgerp
 * @package   ai
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_plg_AidaButton extends core_Plugin
{


    /**
     * Може ли текущият потребител да пита Аида
     *
     * @return bool
     */
    protected static function canAsk()
    {
        return ai_DialogExtras::canUseAi() && ai_Dialogs::haveRightFor('ask');
    }


    /**
     * Бутонът в лентата на документа - веднага след „Редакция“ (или първи, ако я няма)
     */
    public static function on_AfterPrepareSingleToolbar($mvc, $data)
    {
        if (empty($data->rec->containerId) || !$mvc->hasPlugin('doc_DocumentPlg') || !self::canAsk()
            || ai_DialogExtras::isSecretFolder($data->rec->folderId ?? doc_Containers::fetchField($data->rec->containerId, 'folderId'))) {

            return;
        }
        $data->toolbar->addBtn('Аида', array('ai_Dialogs', 'ask', 'containerId' => $data->rec->containerId, 'ret_url' => true),
            'id=btnAida,ef_icon=img/16/chat.png,title=Въпрос към Аида за този документ,data-aida-container=' . (int) $data->rec->containerId);
        $data->toolbar->setBtnOrder('btnAida', (float) ($data->toolbar->buttons['btnEdit']->order ?? 9.999) + 0.00001);
    }


    /**
     * Бутоните под списъка с нишки на папката
     */
    public static function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        if (!($mvc instanceof doc_Threads) || empty($data->folderId) || !self::canAsk()
            || ai_DialogExtras::isSecretFolder($data->folderId) || !doc_Folders::haveRightFor('single', $data->folderId)) {

            return;
        }
        $data->toolbar->addBtn('Аида', array('ai_Dialogs', 'ask', 'folderId' => $data->folderId, 'ret_url' => true),
            'id=btnAida,ef_icon=img/16/chat.png,title=Въпрос към Аида за тази папка,data-aida-folder=' . (int) $data->folderId);
    }


    /** Подрежда бутона след „Нов“, който doc_Threads добавя след плъгините. */
    public static function on_BeforeRenderList($mvc, &$res, $data)
    {
        if ($mvc instanceof doc_Threads && isset($data->toolbar->buttons['btnAida'], $data->toolbar->buttons['btnAdd'])) {
            $data->toolbar->setBtnOrder('btnAida', (float) $data->toolbar->buttons['btnAdd']->order + 0.00001);
        }
    }
}
