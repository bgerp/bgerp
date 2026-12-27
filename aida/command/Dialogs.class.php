<?php


/**
 * Команди за разговорите на потребителя. Връщат данни
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Dialogs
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
            'dialogs.readHistory' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => array('action' => $text, 'dialogId' => $int, 'messageId' => $text, 'search' => $text,
                    'includeRejected' => array('type' => 'boolean'), 'cursor' => $text, 'limit' => $int, 'maxChars' => $int), 'required' => array('action')),
            ),
            // key: повторение със същия ключ не известява втори път
            'dialogs.notify' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => array('nick' => $text, 'message' => $text, 'priority' => $text, 'dialogId' => $int, 'key' => $text), 'required' => array('nick', 'message')),
            ),
            'dialogs.share' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => array('nicks' => array('type' => 'array'), 'dialogId' => $int, 'key' => $text), 'required' => array('nicks')),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context dialogs, а при запис и identity - виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        if (empty($context['dialogs'])) return aida_Commands::error('unavailable', 'Conversations are not available.');
        $args = array_filter($args, function ($value) { return $value !== null; });

        return aida_utility_CurrentContext::run(null, function () use ($command, $args, $context) {
            if ($command === 'dialogs.readHistory') {
                $res = aida_utility_DialogHistory::read(array_slice($context['dialogs'], 0, 3), $args);
            } else {
                $aidaId = call_user_func($context['identity']['aidaId']);
                $res = aida_utility_DialogSharing::run($context['dialogs'], $aidaId, $args, $command === 'dialogs.share');
            }

            return aida_Commands::fromRefusal($res);
        }, $command !== 'dialogs.readHistory');
    }
}
