<?php


/**
 * Клас 'aida_SendConsent' - съгласието писмо да тръгне оттук
 *
 * Сървърът на Аида само поръчва изпращането. Дали потребителят го е поискал, се проверява тук, в неговата база: в чата -
 * по думите му в последното съобщение, а в задача - по разрешението на собственика (виж ai_TaskEngine::authorizeTool()).
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_SendConsent
{
    /** Колко минути се помни, че писмото вече е опитано */
    const REMEMBER_MINUTES = 10080;


    /**
     * Спира поръчка, която изпраща писмо без съгласие. Извиква се като питащия потребител
     *
     * @param stdClass $turn     запис от aida_Turns
     * @param int|null $dialogId разговорът на въпроса
     * @param string   $command
     * @param array    $args
     *
     * @throws aida_exception_Refusal
     */
    public static function check($turn, $dialogId, $command, $args)
    {
        $isTask = $turn->kind === 'task';
        if ($command === 'companyUpdates.confirm') {
            if (!empty($args['send']) && !$isTask) throw new aida_exception_Refusal('Only a scheduled run can send this confirmation.');

            return;
        }
        // Без expectedVersion командата само показва какво ще тръгне
        if ($command !== 'emails.send' || !isset($args['expectedVersion'])) return;
        if (!$isTask) self::checkWords($dialogId, $args['userWords'] ?? null);
        self::remember(($isTask ? 'run' . $turn->id : 'dialog' . $dialogId) . '_' . hash('sha256', (string) $args['expectedVersion']));
    }


    /** Последното съобщение е на питащия и в него са думите, с които иска изпращането */
    protected static function checkWords($dialogId, $words)
    {
        $userId = (int) core_Users::getCurrent();
        $dialog = $dialogId ? ai_Dialogs::fetch((int) $dialogId, '*', false) : null;
        $asked = $dialog ? ai_DialogTurns::getActiveTurn($dialog->id) : null;
        if (!$asked || (int) $asked->createdBy !== $userId || !ai_Dialogs::haveRightFor('ask', $dialog)) {
            throw new aida_exception_Refusal('Only the owner of the conversation can confirm sending, in the current question.');
        }
        if (ai_DialogTurns::isDefaultAnswer($asked)) {
            throw new aida_exception_Refusal('The current message is the default answer of an expired question, not the consent of the user.');
        }
        if (!aida_utility_UserWords::isQuoted($words, $asked->question ?? '')) {
            throw new aida_exception_Refusal('userWords are not in the latest message of the user.');
        }
    }


    /** Отбелязва опита преди изпращането: прекъснато изпращане не се повтаря */
    protected static function remember($key)
    {
        $key = 'aidaSend_' . $key;
        if (!core_Locks::obtain($key, 60, 1, 1)) throw new aida_exception_Refusal('This email is already being sent.');
        try {
            if (core_Permanent::get($key)) {
                throw new aida_exception_Refusal('This email was already sent or attempted. Inspect the outgoing email; do not send it again.');
            }
            core_Permanent::set($key, true, self::REMEMBER_MINUTES);
        } finally {
            core_Locks::release($key);
        }
    }
}
