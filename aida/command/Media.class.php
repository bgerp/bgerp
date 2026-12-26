<?php


/**
 * Команда за вградените обекти от мултимедийната библиотека. Връща данни.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Media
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
        $fields = array('type' => 'object');

        return array(
            // action: list - видовете; describe - формата; create (по подразбиране); objects - създадените от потребителя;
            // get, image и edit - по tag. image връща файла и секундата на видеото или path на снимката на диаграмата
            'media.embed' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'cms',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('action' => $text, 'tag' => $text, 'limit' => $int, 'beforeId' => $int, 'type' => $text, 'fields' => $fields,
                        'title' => $text, 'fileHandle' => $text, 'chartType' => $text, 'data' => $fields),
                    'required'   => array(),
                ),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context conversation - виж aida_utility_EmbeddedMedia::getContext()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        $isWrite = in_array($args['action'] ?? 'create', array('create', 'edit'), true);

        return aida_utility_CurrentContext::run(null, function () use ($args, $context) {
            return aida_Commands::fromRefusal(aida_utility_EmbeddedMedia::run($args, $context['conversation'] ?? null));
        }, $isWrite);
    }
}
