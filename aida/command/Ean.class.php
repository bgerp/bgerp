<?php


/**
 * Команди за регистъра на EAN номерата. Връща данни; поясненията за модела са в smart (ai_toolbox_Ean).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Ean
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
            'ean.getRegister' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'cat',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('code' => $text, 'docHandle' => $text, 'status' => $text, 'search' => $text, 'start' => $int, 'limit' => $int),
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
        return aida_utility_EanRegister::get($args);
    }
}
