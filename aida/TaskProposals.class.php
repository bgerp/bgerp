<?php


/**
 * Клас 'aida_TaskProposals' - предложените в разговора задачи по разписание
 *
 * Сървърът само предлага: командата връща въпроса към потребителя, а задачата се записва тук след неговото „Да“.
 * Записва се предложеното с показания текст, а не нещо, върнато от сървъра с въпроса.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_TaskProposals
{
    /** Командите, които без save само проверяват и връщат въпроса */
    const COMMANDS = array('schedules.create', 'schedules.update');


    /** Помни предложението към хода, в който е направено */
    public static function remember($turnId, $command, $version, $args, $question)
    {
        $known = (array) aida_Turns::fetchField($turnId, 'task', false);
        $known['proposals'][self::getKey($question)] = array('command' => $command, 'version' => (int) $version, 'args' => array_diff_key($args, array('save' => 1, 'source' => 1, 'key' => 1)));
        aida_Turns::save((object) array('id' => $turnId, 'task' => $known), 'task');
    }


    /**
     * Добавя предложението към въпроса от сървъра, ако текстът им е един и същ
     *
     * @param int   $turnId
     * @param array $ask
     *
     * @return array
     */
    public static function attach($turnId, $ask)
    {
        unset($ask['scheduledTaskProposal']);
        $known = (array) aida_Turns::fetchField($turnId, 'task', false);
        $proposal = $known['proposals'][self::getKey($ask['question'] ?? '')] ?? null;

        return $ask + ($proposal ? array('scheduledTaskProposal' => $proposal) : array());
    }


    /**
     * Записва потвърдената задача. Повторен опит на същия отговор връща вече записаното
     *
     * @param stdClass $turn   отговорът на потребителя
     * @param stdClass $dialog
     *
     * @return array|null saved и задачата, cancelled или error; null - въпросът не е бил за задача
     */
    public static function complete($turn, $dialog)
    {
        $turn = ai_DialogTurns::fetch((int) $turn->id, '*', false);
        $asked = $turn && $turn->answerTo ? ai_DialogTurns::fetch((int) $turn->answerTo, '*', false) : null;
        $proposal = $asked->ask['scheduledTaskProposal'] ?? null;
        if (!is_array($proposal)) return null;

        $userId = (int) core_Users::getCurrent();
        $dialog = ai_Dialogs::fetch((int) $dialog->id, '*', false);
        $isOwn = $dialog && (int) $dialog->createdBy === $userId && ai_Dialogs::haveRightFor('ask', $dialog);
        foreach (array($turn, $asked) as $rec) $isOwn = $isOwn && (int) $rec->dialogId === (int) $dialog->id && (int) $rec->createdBy === $userId;
        if (!$isOwn) return self::refuse('Only the owner of the conversation can confirm this task.');
        if (($asked->ask['answeredBy'] ?? '') === 'default' || !preg_match('/^(?:да|yes|потвърждавам|confirm)[.!\s]*$/iu', trim(strip_tags((string) $turn->question)))) {
            return array('saved' => false, 'cancelled' => true);
        }
        $active = ai_DialogTurns::getActiveTurn($dialog->id);
        if (!$active || (int) $active->id !== (int) $turn->id) return self::refuse('The conversation was stopped.');

        $command = $proposal['command'];
        if (!in_array($command, self::COMMANDS, true) || !isset(aida_CommandRuns::getAvailable()[$command])) return self::refuse('This system does not allow it.');
        $key = hash('sha256', "taskProposal:{$userId}:{$asked->id}:" . json_encode($proposal));
        $args = array('save' => true) + ($command === 'schedules.create' ? array('key' => $key) : array()) + $proposal['args'];
        $context = array('userId' => $userId, 'requestKey' => 'proposal|' . $key, 'scheduledTasks' => array('ai_ScheduledTasks', 'ai_ScheduledTaskRuns'));
        try {
            $res = aida_Commands::fromProtection(aida_Protection::run($command, function () use ($command, $proposal, $args, $context) {
                return aida_Commands::run($command, $proposal['version'], $args, $context);
            }));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            $res = aida_Commands::error('internal', 'The task could not be saved.', array('writeOutcome' => 'unknown'));
        }

        return array('saved' => !isset($res['error'])) + $res;
    }


    protected static function refuse($message)
    {
        return array('saved' => false) + aida_Commands::error('forbidden', $message);
    }


    /** Връзката може да смени само краищата на редовете */
    protected static function getKey($question)
    {
        return md5(trim(str_replace("\r\n", "\n", (string) $question)));
    }
}
