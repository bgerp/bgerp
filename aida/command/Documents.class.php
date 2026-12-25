<?php


/**
 * Команди за документите. Връщат данни; сглобяването на текста за модела е в smart (ai_toolbox_Documents).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Documents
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
        $list = array('type' => 'array');

        return array(
            'documents.get' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'withJobs' => $bool, 'withDocuments' => $bool, 'withJournal' => $bool,
                        'fresh' => $bool, 'tab' => $text, 'page' => $int, 'perPage' => $int, 'rowFilter' => array('type' => 'object'),
                        // Връзките, експортите, картинката и следващите документи; папката. При четене на цяла нишка не са нужни
                        'withRelated' => $bool, 'withFolder' => $bool),
                    'required'   => array('docHandle'),
                ),
            ),
            'documents.search' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('search' => $text, 'author' => $text, 'type' => $text, 'folderHandle' => $list, 'state' => $list, 'tags' => $list,
                        'modifiedFrom' => $text, 'modifiedTo' => $text, 'createdFrom' => $text, 'createdTo' => $text, 'valiorFrom' => $text, 'valiorTo' => $text,
                        'additionalColumns' => $list, 'page' => $int, 'itemsPerPage' => $int, 'orderBy' => $text, 'countByYear' => $bool,
                        'throughAida' => $text, 'sharedWithMe' => $bool, 'likedByMe' => $bool, 'force' => $bool,
                        // requireScope: без думи и обхват да откаже и когато няма вид документ; maxSeconds: таван за всяка заявка
                        'requireScope' => $bool, 'maxSeconds' => array('type' => 'number')),
                ),
            ),
            // Документите от нишката на порции; питащият казва колко знака и секунди му остават
            'documents.getThread' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'afterContainerId' => $int, 'snapshotContainerId' => $int,
                        'perPage' => $int, 'maxChars' => $int, 'maxSeconds' => array('type' => 'number'), 'withFolder' => $bool),
                    'required'   => array('docHandle'),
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
        switch ($command) {
            case 'documents.search':

                return aida_utility_DocumentSearch::search($args, $context);
            case 'documents.getThread':

                return aida_utility_ThreadReader::read($args);
            default:

                return aida_utility_DocumentReader::read($args);
        }
    }
}
