<?php


/**
 * Команди за партидностите. Връща данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Batches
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
            'batches.getDefinitions' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'batch',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => array('type' => 'string'), 'docHandles' => array('type' => 'array'), 'templates' => array('type' => 'boolean')),
                ),
            ),
            'batches.setDefinition' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'batch',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'templateId' => array('type' => 'integer'), 'batchCaption' => $text, 'alwaysRequire' => $text, 'onlyExistingBatches' => $text),
                    'required'   => array('docHandle'),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        if ($command === 'batches.setDefinition') return aida_Commands::fromRefusal(aida_utility_Batches::setDefinition($args));

        return aida_utility_Batches::getDefinitions($args);
    }
}
