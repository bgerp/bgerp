<?php


/**
 * Команди за документите. Връщат данни.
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
        $form = array('type' => $text, 'contextHandle' => $text, 'sourceHandle' => $text, 'sourceAction' => $text, 'params' => array('type' => 'object'), 'current' => $list);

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
            // Списъкът на документите в нишката. headOnly: само самата нишка, без документите
            'documents.getThreadSummary' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('threadId' => $int, 'docHandle' => $text, 'headOnly' => $bool),
                ),
            ),
            'documents.getCreatableTypes' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('contextHandle' => $text),
                    'required'   => array('contextHandle'),
                ),
            ),
            // sourceHandle и sourceAction - документ-източник и бутонът му; params - вече избраните стойности
            'documents.getCreateForm' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => $form, 'required' => array('type')),
            ),
            // Създава чернова или корица на папка. force - въпреки предупрежденията; author - ai, user или ник на разрешен колега
            'documents.create' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array('type' => 'object', 'properties' => $form + array('force' => $bool, 'author' => $text), 'required' => array('type', 'params')),
            ),
            // Формата на черновата или заявката, а при издаден документ - на "Промяна". docHandle може да е и папка (корицата ѝ)
            'documents.getEditForm' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'params' => array('type' => 'object'), 'fields' => $list, 'textView' => $text,
                        'textRange' => array('type' => 'object'), 'current' => $list),
                    'required'   => array('docHandle'),
                ),
            ),
            // expectedVersion - от documents.getEditForm; textEdits - точкови поправки по полета (виж aida_utility_TextEdits)
            'documents.edit' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'params' => array('type' => 'object'), 'textEdits' => array('type' => 'object'),
                        'expectedVersion' => $text, 'force' => $bool, 'current' => $list),
                    'required'   => array('docHandle'),
                ),
            ),
            'documents.getLinks' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'afterId' => $int),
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
            case 'documents.getThreadSummary':

                return aida_utility_ThreadReader::getSummary($args);
            case 'documents.getCreatableTypes':
            case 'documents.getCreateForm':
            case 'documents.create':
            case 'documents.getEditForm':
            case 'documents.edit':

                return $this->runForm($command, $args, $context);
            case 'documents.getLinks':
                $res = aida_utility_DocumentLinks::read($args);
                if (!isset($res['error'])) return $res;
                $codes = array('no_access' => 'forbidden', 'timeout' => 'unavailable', 'read_failed' => 'failed');

                return aida_Commands::error($codes[$res['errorCode']] ?? 'invalid_params', $res['error'],
                    array_intersect_key($res, array('errorCode' => true, 'reason' => true, 'dbErrorCode' => true)));
            default:

                return aida_utility_DocumentReader::read($args);
        }
    }


    /**
     * Командите за нов документ и за редакция, с избраните от потребителя текущи обекти
     */
    protected function runForm($command, $args, $context)
    {
        $isWrite = in_array($command, array('documents.create', 'documents.edit'), true);
        try {
            return aida_utility_CurrentContext::run($args['current'] ?? null, function () use ($command, $args, $context) {
                $identity = $context['identity'] ?? array();
                switch ($command) {
                    case 'documents.getCreatableTypes':
                        $res = aida_utility_DocumentForm::getCreatableTypes($args['contextHandle']);
                        break;
                    case 'documents.getCreateForm':
                        $res = aida_utility_DocumentForm::getCreateForm($args);
                        break;
                    case 'documents.create':
                        $res = aida_utility_DocumentForm::create($args, $identity);
                        break;
                    case 'documents.getEditForm':
                        $res = aida_utility_DocumentEdit::buildDocEditSchema(trim($args['docHandle']), $args['params'] ?? array(), $args);
                        break;
                    default:
                        $res = aida_utility_DocumentEdit::edit($args, $identity);
                }

                return aida_Commands::fromRefusal($res);
            }, $isWrite);
        } catch (core_exception_Expect $e) {
            wp('AIDA_DOCUMENTS_ERR', $e);
            log_System::logErr('AIDA_DOCUMENTS_ERR:' . $e->getMessage());

            return aida_Commands::error('failed', $isWrite ? 'A problem occurred while saving the document' : 'A problem occurred while retrieving the information');
        }
    }
}
