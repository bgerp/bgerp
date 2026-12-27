<?php


/**
 * Команди за сензорите и автоматизациите. Връщат данни
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Sensors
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
        $number = array('type' => 'number');
        $scope = array('controllerId' => $int, 'indicatorId' => $int, 'offset' => $int);
        $period = array('lastMinutes' => $int);
        $focus = array('target' => $text, 'scriptId' => $int);
        $command = function ($fields, $required = array(), $write = false) {
            return array('version' => 1, 'write' => $write, 'packs' => 'sens2',
                'params' => array('type' => 'object', 'properties' => $fields, 'required' => $required));
        };

        return array(
            'sensors.getInventory'     => $command($scope + $period),
            'sensors.getDependencies'  => $command($scope + $focus),
            'sensors.diagnose'         => $command($scope + $period + $focus + array('staleMinutes' => $int, 'minValue' => $number, 'maxValue' => $number,
                'maxSwitches' => $int, 'feedbackIndicatorId' => $int, 'graceSeconds' => $int, 'tolerance' => $number)),
            'sensors.listScripts'      => $command(array('query' => $text)),
            'sensors.getScript'        => $command(array('scriptId' => $int), array('scriptId')),
            'sensors.find'             => $command(array('indicatorId' => $int, 'query' => $text, 'controllerId' => $int, 'scope' => $text, 'availability' => $text, 'afterId' => $int)),
            'sensors.getMeterReadings' => $command(array('indicatorIds' => array('type' => 'array'), 'from' => $text, 'to' => $text), array('indicatorIds', 'from', 'to')),
            'sensors.getHistory'       => $command(array('indicatorId' => $int, 'lastMinutes' => $int, 'period' => $text, 'from' => $text, 'to' => $text,
                'mode' => $text, 'groupBy' => $text, 'limit' => $int, 'before' => $text), array('indicatorId')),
            // buttonVersion: бутонът се натиска само ако не е променен след прочитането му
            'sensors.pressButton'      => $command(array('scriptId' => $int, 'rowId' => $int, 'buttonVersion' => $text), array('scriptId', 'rowId', 'buttonVersion'), true),
            'sensors.setLogging'       => $command(array('indicatorId' => $int, 'minutes' => $int), array('indicatorId', 'minutes'), true),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        $args = array_filter($args, function ($value) { return $value !== null; });

        return aida_utility_CurrentContext::run(null, function () use ($command, $args) {
            return aida_Commands::fromRefusal(aida_utility_Sensors::run(explode('.', $command)[1], $args));
        }, in_array($command, array('sensors.pressButton', 'sensors.setLogging'), true));
    }
}
