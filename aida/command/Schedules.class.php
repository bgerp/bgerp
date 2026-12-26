<?php


/**
 * Команди за собствените задачи по разписание. Връщат данни
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Schedules
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');

        return array(
            'schedules.find' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => array(), 'required' => array()),
            ),
            'schedules.getRuns' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => array('taskId' => $int, 'limit' => $int, 'fromRunId' => $int, 'resultOffset' => $int), 'required' => array()),
            ),
            'schedules.getWatched' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => array('taskId' => $int, 'afterId' => $int, 'modifiedAfter' => $text, 'modifiedUntil' => $text), 'required' => array()),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context scheduledTasks - виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        if (empty($context['scheduledTasks'])) return aida_Commands::error('unavailable', 'Scheduled tasks are not available.');
        list($tasks, $runs) = $context['scheduledTasks'];
        if (!$tasks::eligible(core_Users::getCurrent())) return aida_Commands::error('forbidden', 'Scheduled tasks require admin or aiMaster and AI access.');

        return aida_utility_CurrentContext::run(null, function () use ($command, $args, $tasks, $runs) {
            if ($command === 'schedules.find') return $this->find($tasks);
            $task = !empty($args['taskId']) ? $tasks::fetch($args['taskId'], '*', false) : null;
            if (!$task || (int) $task->ownerId !== (int) core_Users::getCurrent()) {
                return aida_Commands::error('not_found', 'Supply an owned taskId; ' . aida_Commands::name('schedules.find') . ' can find it.');
            }
            if ($command === 'schedules.getWatched') return aida_utility_ScheduledTasks::getWatched($tasks, $task, $args);
            if ($task->state === 'rejected') return aida_Commands::error('conflict', 'History unavailable for a rejected task.');

            return aida_utility_ScheduledTasks::getRuns($runs, $task, $args);
        });
    }


    /**
     * Собствените задачи без кошчето, новите първи
     *
     * @return array tasks
     */
    protected function find($tasks)
    {
        $query = $tasks::getQuery();
        $query->where(array('#ownerId = [#1#]', core_Users::getCurrent()));
        $query->where("#state != 'rejected'");
        $query->orderBy('id', 'DESC');
        $items = array();
        while ($rec = $query->fetch()) $items[] = aida_utility_ScheduledTasks::describe($tasks, $rec);

        return array('tasks' => $items);
    }
}
