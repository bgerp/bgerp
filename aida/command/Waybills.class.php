<?php


/**
 * Команди за товарителниците към куриер от експедиционно нареждане или бърза продажба. Връщат данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Waybills
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $flag = array('type' => 'boolean');
        $fields = array('type' => 'object');

        return array(
            // Нищо не изпраща. issuedData - вместо формата издадените товарителници с данните им
            'waybills.getForm' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'params' => $fields, 'courier' => $text, 'folderHandle' => $text, 'issuedData' => $flag),
                    'required'   => array(),
                ),
            ),
            // action: calculate - само цената, без запис; create - истинска товарителница, която фирмата плаща.
            // additional - още една, макар че документът вече има
            'waybills.submit' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'action' => $text, 'params' => $fields, 'courier' => $text, 'additional' => $flag),
                    'required'   => array('docHandle', 'action'),
                ),
            ),
            // Необратимо
            'waybills.cancel' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'number' => $text, 'reason' => $text),
                    'required'   => array('docHandle', 'number', 'reason'),
                ),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        return aida_Commands::fromRefusal(self::execute($command, $args));
    }


    /**
     * Резултатът или отказът с error, reason и данни
     */
    protected static function execute($command, $args)
    {
        if ($command === 'waybills.getForm' && !empty($args['issuedData'])) {

            return aida_utility_Waybills::find($args['docHandle'] ?? '', $args['folderHandle'] ?? null);
        }
        if ($command === 'waybills.submit' && !in_array($args['action'], array('calculate', 'create'), true)) {

            return array('error' => 'action must be calculate or create.', 'reason' => 'invalid_params');
        }

        $target = aida_utility_WaybillForm::resolve($args['docHandle'] ?? '', $args['courier'] ?? null);
        if (isset($target->error)) return array_intersect_key((array) $target, array('error' => true, 'reason' => true, 'couriers' => true));

        if ($command === 'waybills.getForm') return aida_utility_WaybillForm::getForm($target, $args['params'] ?? array());
        if ($command === 'waybills.cancel') return aida_utility_WaybillForm::cancel($target, $args['number'], $args['reason']);

        return aida_utility_WaybillForm::submit($target, $args['params'] ?? array(), $args['action'] === 'create' ? 'save' : 'calc', !empty($args['additional']));
    }
}
