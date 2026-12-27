<?php


/**
 * Команди за библиотеката с визуални примери. Връщат данни
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Visuals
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
        $list = array('root' => $text, 'recursive' => array('type' => 'boolean'), 'limit' => $int, 'offset' => $int);
        $material = array_fill_keys(array('code', 'root', 'title', 'fileHnd', 'beforeFile', 'kind', 'description', 'principle',
            'usageNotes', 'tags', 'sourceUrl', 'rights', 'rightsNotes'), $text) + array('materialId' => $int);

        return array(
            'visuals.listGroups' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => $list, 'required' => array()),
            ),
            'visuals.search' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => $list + array('query' => $text), 'required' => array('root')),
            ),
            'visuals.read' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => array('materialId' => $int), 'required' => array('materialId')),
            ),
            // Без materialId записът с вече използван code не се променя
            'visuals.save' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => $material,
                    'required' => array('code', 'root', 'title', 'fileHnd', 'kind', 'description', 'principle', 'rights')),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context visuals - виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        if (empty($context['visuals'])) return aida_Commands::error('unavailable', 'The visual library is not available.');
        $args = array_filter($args, function ($value) { return $value !== null; });

        return aida_utility_CurrentContext::run(null, function () use ($command, $args, $context) {
            return aida_Commands::fromRefusal(aida_utility_VisualLibrary::run($context['visuals'], explode('.', $command)[1], $args));
        }, $command === 'visuals.save');
    }
}
