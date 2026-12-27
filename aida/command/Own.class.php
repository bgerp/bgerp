<?php


/**
 * Собствените инструменти на инсталацията като команди: own.{пакет}.{име} (виж aida_OwnTools)
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Own
{
    public function getCommands()
    {
        $res = array();
        foreach (aida_OwnTools::getAll() as $name => $tool) $res[aida_Commands::OWN . $name] = array('version' => 1, 'write' => $tool['write'], 'sends' => $tool['sends'], 'params' => $tool['params']);

        return $res;
    }


    public function run($command, $args, $context)
    {
        return aida_Commands::fromRefusal(aida_OwnTools::run(substr($command, strlen(aida_Commands::OWN)), $args));
    }
}
