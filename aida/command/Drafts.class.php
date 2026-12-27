<?php


/**
 * Команди за черновите на файлове: отваряне, четене, промяна и запис. Връщат данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Drafts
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
        $edit = array(
            'version' => 1,
            'write'   => true,
            'params'  => array(
                'type'       => 'object',
                'properties' => array('draftId' => $int, 'operations' => array('type' => 'array')),
                'required'   => array('draftId', 'operations'),
            ),
        );

        return array(
            // kind: spreadsheet или text; без fh - празна чернова
            'drafts.open' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('kind' => $text, 'file_name' => $text, 'fh' => $text),
                    'required'   => array('kind'),
                ),
            ),
            'drafts.read' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('draftId' => $int, 'sheet' => $text, 'range' => $text, 'max_rows' => $int, 'from_line' => $int, 'to_line' => $int, 'from_char' => $int),
                    'required'   => array('draftId'),
                ),
            ),
            'drafts.editSpreadsheet' => $edit,
            'drafts.editText' => $edit,
            'drafts.editJson' => $edit,
            'drafts.save' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('draftId' => $int, 'file_name' => $text, 'format' => $text, 'as_new_file' => array('type' => 'boolean')),
                    'required'   => array('draftId'),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context - fileDrafts: виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        return aida_utility_CurrentContext::run(null, function () use ($command, $args, $context) {
            return aida_Commands::fromRefusal(aida_utility_FileDrafts::run($command, $args, $context['fileDrafts'] ?? null));
        }, $this->getCommands()[$command]['write']);
    }
}
