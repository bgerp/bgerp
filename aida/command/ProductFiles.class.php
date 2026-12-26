<?php


/**
 * Команди за файловете на продукта. Връщат данни
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_ProductFiles
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $list = array('type' => 'array');

        return array(
            'productFiles.list' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'prodfiles',
                'params'  => array('type' => 'object', 'properties' => array('docHandle' => $text, 'file' => $text), 'required' => array()),
            ),
            // action: register, activate, reject, restore, generate, send или archive
            'productFiles.change' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'prodfiles',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array_fill_keys(array('action', 'file', 'docHandle', 'kind', 'detail', 'ink', 'pdf', 'source', 'note', 'generator', 'job'), $text)
                        + array('rejectOld' => array('type' => 'boolean'), 'repositories' => $list, 'copies' => $list),
                    'required'   => array('action'),
                ),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context isDrawing - виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        $isChange = $command === 'productFiles.change';
        $args = array_filter($args, function ($value) { return $value !== null; });

        return aida_utility_CurrentContext::run(null, function () use ($args, $isChange, $context) {
            return aida_Commands::fromRefusal(aida_utility_ProductFiles::run($args, $isChange, $context['isDrawing'] ?? null));
        }, $isChange);
    }
}
