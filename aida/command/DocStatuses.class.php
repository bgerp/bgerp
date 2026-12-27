<?php


/**
 * Команди за статусите под документите (пакет docstatus). Връщат данни
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_DocStatuses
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
        $list = array('type' => 'array');
        $command = function ($write, $fields, $required) {
            return array('version' => 1, 'write' => $write, 'packs' => 'docstatus',
                'params' => array('type' => 'object', 'properties' => $fields, 'required' => $required));
        };

        return array(
            'docStatuses.list'  => $command(false, array('docHandle' => $text), array('docHandle')),
            // dialogId или sessionId - откъде е статусът; quiet - без известяване на notify
            'docStatuses.add'   => $command(true, array('docHandle' => $text, 'severity' => $text, 'text' => $text, 'sharedWith' => $list, 'notify' => $list,
                'dialogId' => $int, 'sessionId' => $int, 'quiet' => array('type' => 'boolean')), array('docHandle', 'severity', 'text')),
            'docStatuses.close' => $command(true, array('statusId' => $int), array('statusId')),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context dialogs, sessions и identity - виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        $args = array_filter($args, function ($value) { return $value !== null; });

        return aida_utility_CurrentContext::run(null, function () use ($command, $args, $context) {
            if ($command === 'docStatuses.list') return aida_Commands::fromRefusal(aida_utility_DocumentStatuses::read($args));
            if ($command === 'docStatuses.close') return aida_Commands::fromRefusal(aida_utility_DocumentStatuses::close($args));

            $dialogs = $context['dialogs'] ?? array();
            $source = array();
            if (!empty($args['dialogId']) && $dialogs) $source = array('sourceClass' => $dialogs[0], 'sourceId' => $args['dialogId']);
            elseif (!empty($args['sessionId']) && !empty($context['sessions'])) $source = array('sourceClass' => $context['sessions'], 'sourceId' => $args['sessionId']);
            $aidaId = isset($context['identity']['aidaId']) ? call_user_func($context['identity']['aidaId']) : null;

            return aida_Commands::fromRefusal(aida_utility_DocumentStatuses::add($args, $source, $aidaId, $dialogs[3] ?? null));
        }, $command !== 'docStatuses.list');
    }
}
