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
        $bool = array('type' => 'boolean');
        $list = array('type' => 'array');
        $task = array('title' => $text, 'instructions' => $text, 'skills' => $list, 'scheduleType' => $text, 'runAt' => $text, 'intervalMinutes' => $int,
            'activeFrom' => $text, 'activeTo' => $text, 'activeWeekdays' => $list, 'timeOfDay' => $text, 'weekday' => $int, 'monthDay' => $text, 'timezone' => $text,
            'watchFolders' => $list, 'watchDocTypes' => $list, 'watchMode' => $text, 'watchThreadStart' => $bool, 'watchSearch' => $text, 'watchScope' => $text,
            'watchAuthor' => $text, 'watchStates' => $list, 'watchTags' => $list, 'permissions' => $list, 'extraRoles' => $list, 'docAuthors' => $list,
            'reasoningLevel' => $text, 'maxRuns' => $int, 'expiresOn' => $text);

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
            // Без save само проверява и връща въпроса към собственика. source: номерът на сесията; key: ключ, с който повторение не създава втора задача
            'schedules.create' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => $task + array('save' => $bool, 'source' => $int, 'key' => $text), 'required' => array('title', 'instructions', 'scheduleType')),
            ),
            'schedules.update' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => array('id' => $int, 'revision' => $int) + $task + array('save' => $bool, 'source' => $int), 'required' => array('id', 'revision')),
            ),
            'schedules.stop' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => array('id' => $int), 'required' => array('id')),
            ),
            'schedules.resume' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => array('id' => $int), 'required' => array('id')),
            ),
            'schedules.watch' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => array('docHandle' => $text, 'taskId' => $int, 'expiresOn' => $text), 'required' => array('docHandle')),
            ),
            'schedules.unwatch' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => array('docHandle' => $text, 'taskId' => $int), 'required' => array('docHandle')),
            ),
            'schedules.notifyOwner' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => array('message' => $text, 'kind' => $text, 'eventKey' => $text, 'documentDelivered' => $bool, 'taskId' => $int, 'source' => $int), 'required' => array('message', 'kind', 'eventKey', 'documentDelivered')),
            ),
            'schedules.markDocuments' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => array('items' => $list, 'taskId' => $int, 'source' => $int), 'required' => array('items')),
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

        $isWrite = aida_Commands::get($command)['write'] && (!in_array($command, array('schedules.create', 'schedules.update'), true) || !empty($args['save']));

        return aida_utility_CurrentContext::run(null, function () use ($command, $args, $tasks, $runs) {
            try {
                if ($command === 'schedules.find') return $this->find($tasks);
                if ($command === 'schedules.create') return $this->save($tasks, null, $args);

                return $this->runForTask($command, $args, $tasks, $runs);
            } catch (core_exception_Expect $e) {
                $reason = aida_utility_ScheduledTasks::getReason($e, $tasks);
                if ($reason === null) throw $e;

                return aida_Commands::error('conflict', $reason);
            }
        }, $isWrite);
    }


    /**
     * Командите за една собствена задача
     *
     * @return array
     */
    protected function runForTask($command, $args, $tasks, $runs)
    {
        $byId = in_array($command, array('schedules.update', 'schedules.stop', 'schedules.resume'), true);
        $id = $args[$byId ? 'id' : 'taskId'] ?? null;
        $task = $id ? $tasks::fetch($id, '*', false) : null;
        if (!$task || (int) $task->ownerId !== (int) core_Users::getCurrent()) {
            return aida_Commands::error('not_found', $byId ? 'No owned task with this id.' : 'Supply an owned taskId; ' . aida_Commands::name('schedules.find') . ' can find it.');
        }

        switch ($command) {
            case 'schedules.update':
                return $this->save($tasks, $task, $args);
            case 'schedules.stop':
            case 'schedules.resume':
                return aida_utility_ScheduledTasks::describe($tasks, $tasks::setPaused($task->id, $command === 'schedules.stop'));
            case 'schedules.watch':
            case 'schedules.unwatch':
                return aida_utility_ScheduledTasks::setWatching($tasks, $task, $args, $command === 'schedules.watch');
            case 'schedules.getWatched':
                return aida_utility_ScheduledTasks::getWatched($tasks, $task, $args);
            case 'schedules.notifyOwner':
                return aida_utility_ScheduledTasks::notify($tasks, $runs, $task, $args);
            case 'schedules.markDocuments':
                return $tasks::markDocuments($task, $args['source'] ?? 0, $args['items']);
        }
        if ($task->state === 'rejected') return aida_Commands::error('conflict', 'History unavailable for a rejected task.');

        return aida_utility_ScheduledTasks::getRuns($runs, $task, $args);
    }


    /**
     * Проверява задачата и връща въпроса към собственика; със save я записва
     *
     * @param string        $tasks
     * @param stdClass|null $old
     * @param array         $args
     *
     * @return array question или записаната задача
     */
    protected function save($tasks, $old, $args)
    {
        $input = (object) array_diff_key($args, array('save' => true, 'source' => true, 'key' => true));
        if (!empty($args['save'])) {
            return aida_utility_ScheduledTasks::describe($tasks, $tasks::writeTask($input, $old->id ?? null, $args['key'] ?? null, $args['source'] ?? null));
        }
        list($rec, $errors) = $tasks::prepare($input, $old);
        if ($errors) return aida_Commands::error('invalid_params', implode(' ', $errors));

        return array('question' => aida_utility_ScheduledTasks::getQuestion($tasks, $rec, !$old));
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
