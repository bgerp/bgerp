<?php


/**
 * Команди за регистъра на EAN номерата. Връща данни.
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
            'ean.saveRegister' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'cat',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('threads' => $text, 'entries' => array('type' => 'array')),
                ),
            ),
            'ean.assign' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'cat',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'packaging' => $text, 'code' => $text, 'replace' => array('type' => 'boolean'), 'confirm' => array('type' => 'boolean')),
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
        if ($command === 'ean.assign') return aida_Commands::fromRefusal(aida_utility_EanRegister::assign($args));

        return $command === 'ean.saveRegister' ? aida_Commands::fromRefusal(aida_utility_EanRegister::save($args)) : aida_utility_EanRegister::get($args);
    }
}
