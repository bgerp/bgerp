<?php


/**
 * Събира съобщенията на действието с документ и записа на обновената справка. Закача се временно.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_plg_StateActionStatus extends core_Plugin
{
    /**
     * Прихваща статус от core_Statuses за текущото документно действие.
     *
     * @param core_Mvc $mvc
     * @param mixed    $res
     * @param string   $text
     * @param string   $type
     * @param int|null $userId
     * @param int      $lifeTime
     * @param string|null $hitId
     */
    public static function on_AfterNewStatus($mvc, &$res, $text, $type, $userId = null, $lifeTime = 60, $hitId = null)
    {
        self::capture($text, $type, $userId);
    }


    /**
     * Прихваща статус, записан през status_Messages.
     *
     * @param core_Mvc $mvc
     * @param int      $id
     * @param stdClass $rec
     * @param mixed    $fields
     */
    public static function on_AfterSave($mvc, &$id, $rec, $fields = null)
    {
        if ($mvc instanceof frame2_Reports) return;
        self::capture($rec->text ?? '', $rec->type ?? 'notice', $rec->userId ?? null);
    }


    /**
     * Отчита реалния запис от refresh(), който използва save_() без AfterSave.
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     * @param array $fields
     * @param string|null $mode
     * @return void
     */
    public static function on_AfterUpdate($mvc, $rec, $fields, $mode = null)
    {
        $context = Mode::get('aiDocumentStateAction');
        if (!($mvc instanceof frame2_Reports) || !Mode::is('aiDocumentStateWorker')
            || empty($context->started) || ($context->mvc ?? null) !== $mvc
            || ($context->transition['action'] ?? null) !== 'refresh'
            || (int) ($rec->id ?? 0) !== (int) ($context->rec->id ?? 0)
            || !isset($fields['data'], $fields['lastRefreshed']) || empty($rec->lastRefreshed)) return;

        $context->transition['_refreshSaved'] = ($rec->data ?? null) !== frame2_Reports::DATA_ERROR_STATE;
    }


    /**
     * Превежда статуса за изпълняващия потребител и премахва дублиращите съобщения.
     *
     * @param string   $text
     * @param string   $type
     * @param int|null $userId
     * @return void
     */
    private static function capture($text, $type, $userId)
    {
        $context = Mode::get('aiDocumentStateAction');
        if (is_object($context) && ($userId === null || $userId == core_Users::getCurrent())) {
            $message = array('type' => $type, 'text' => aida_utility_Text::clean(tr('|*' . $text)));
            if (!in_array($message, $context->messages ?? array(), true)) $context->messages[] = $message;
        }
    }
}
