<?php


/**
 * Команди за регистъра на презентациите. Връщат данни
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Presentations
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
        $bool = array('type' => 'boolean');

        // folderId: папката, когато няма folderHandle
        return array(
            'presentations.find' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'presentation',
                'params'  => array('type' => 'object', 'properties' => array('kind' => $text, 'folderHandle' => $text, 'folderId' => $int,
                    'query' => $text, 'language' => $text, 'offset' => $int, 'limit' => $int), 'required' => array('kind')),
            ),
            'presentations.archive' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'presentation',
                'params'  => array('type' => 'object', 'properties' => array('title' => $text, 'language' => $text, 'audience' => $text, 'folderHandle' => $text,
                    'folderId' => $int, 'keywords' => $text, 'requested' => $bool, 'final' => $bool, 'pdf_fh' => $text, 'pptx_fh' => $text, 'source_fh' => $text),
                    'required' => array('title', 'language', 'audience', 'final')),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context presentations - виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        $register = $context['presentations'] ?? null;
        if (!$register) return aida_Commands::error('unavailable', 'The presentation register is not available.');
        $isArchive = $command === 'presentations.archive';
        $args = array_filter($args, function ($value) { return $value !== null; });

        return aida_utility_CurrentContext::run(null, function () use ($register, $args, $isArchive) {
            $folderId = isset($args['folderHandle']) ? (doc_Folders::getByHandle($args['folderHandle'])->id ?? null) : ($args['folderId'] ?? null);
            if ($isArchive) {
                $res = $register::archive($args, $args['audience'] === 'individual' ? $folderId : null);
            } else {
                $res = $register::findPresentations($args, max(1, min(12, $args['limit'] ?? 6)), max(0, $args['offset'] ?? 0), $folderId);
            }

            return aida_Commands::fromRefusal($res);
        }, $isArchive);
    }
}
