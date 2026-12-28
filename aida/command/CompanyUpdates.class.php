<?php


/**
 * Команди за исканията от имейл за промяна на фирмени данни. Връщат данни
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_CompanyUpdates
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
            'companyUpdates.process' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'crm',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('mailHandle' => $text, 'companyId' => $int) + array_fill_keys(aida_utility_CompanyUpdates::FIELDS, $text)
                        + array('effectiveOn' => $text, 'reviewNote' => $text),
                    'required'   => array('mailHandle', 'companyId'),
                ),
            ),
            // Без send само казва може ли да се потвърди и дали вече е потвърдено. От версия 2 клиентът иска за send разрешение на задачата
            'companyUpdates.confirm' => array(
                'version' => 2,
                'write'   => true,
                'packs'   => 'crm',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('requestId' => $int, 'body' => $text, 'send' => array('type' => 'boolean')),
                    'required'   => array('requestId', 'body'),
                ),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context identity - виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        if (!cls::load('crm_CompanyUpdates', true) || !cls::load('crm_CompanyRegistry', true)) {
            return aida_Commands::error('unavailable', 'Update bgERP to process company update requests.');
        }
        $args = array_filter($args, function ($value) { return $value !== null; });

        return aida_utility_CurrentContext::run(null, function () use ($command, $args, $context) {
            return aida_Commands::fromRefusal($command === 'companyUpdates.process' ? aida_utility_CompanyUpdates::process($args)
                : aida_utility_CompanyUpdates::confirm($args, $context['identity'] ?? array()));
        }, true);
    }
}
