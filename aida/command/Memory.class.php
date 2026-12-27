<?php


/**
 * Команди за паметта: бележките към обект и записът на знание. Връщат данни
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Memory
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');

        return array(
            // skills - имената на заредените умения: бележка само за умение излиза, когато то е заредено
            'memory.getNotes' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => array('handle' => $text, 'skills' => array('type' => 'array')), 'required' => array('handle')),
            ),
            // Празен text с memoId оттегля бележката; skill е проверен от викащия
            'memory.save' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('text' => $text, 'memoId' => array('type' => 'integer'), 'forUser' => array('type' => 'boolean'), 'folderHandle' => $text, 'skill' => $text),
                    'required'   => array('text'),
                ),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context memories, memorySource, noteSources - виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        aida_utility_TypeCatalog::$access = $context['types'] ?? array();
        $isWrite = $command === 'memory.save';

        return aida_utility_CurrentContext::run(null, function () use ($isWrite, $args, $context) {
            if (!$isWrite) return $this->getNotes($args, $context['noteSources'] ?? array());
            if (empty($context['memories'])) return aida_Commands::error('unavailable', 'The memory is not available.');

            return aida_Commands::fromRefusal($context['memories']::remember($args, $context['memorySource'] ?? null));
        }, $isWrite);
    }


    /**
     * @return array handle, notes; или грешка
     */
    protected function getNotes($args, $sources)
    {
        $target = aida_utility_ObjectNotes::resolve($args['handle']);
        if (!$target) return aida_Commands::error('not_found', 'Object reference is invalid or inaccessible.', array('reason' => 'unavailable_object'));
        $notes = aida_utility_ObjectNotes::collect(array($target), $sources, $args['skills'] ?? array(), true);

        return array('handle' => $args['handle'], 'notes' => $notes[$target['key']] ?? array());
    }
}
