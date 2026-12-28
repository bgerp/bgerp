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
        $form = array('type' => $text, 'contextHandle' => $text, 'sourceHandle' => $text, 'sourceAction' => $text, 'clone' => $bool, 'params' => array('type' => 'object'), 'current' => $list);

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
            // sourceHandle и sourceAction - документ-източник и бутонът му; clone - "Клониране" на sourceHandle; от оферта към сделката ѝ params са само rows и intoDealHandle; params - вече избраните стойности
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
            // Чернова на бележка в нова нишка; sharedWith - никове, sourceHandle - документът-произход
            'documents.createNote' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('folderHandle' => $text, 'title' => $text, 'body' => $text, 'author' => $text, 'sharedWith' => $list, 'sourceHandle' => $text),
                    'required'   => array('folderHandle', 'title', 'body'),
                ),
            ),
            // Чернова на коментар към документ или нишка; progress - прогрес по задача, 0-100
            'documents.createComment' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('where' => $text, 'body' => $text, 'author' => $text, 'sharedWith' => $list, 'progress' => array('type' => 'number')),
                    'required'   => array('where', 'body'),
                ),
            ),
            // Формата на черновата или заявката, а при издаден документ - на "Промяна". docHandle може да е и папка (корицата ѝ).
            // form - форма на друг бутон: transport, template или signatures
            'documents.getEditForm' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'form' => $text, 'params' => array('type' => 'object'), 'fields' => $list, 'textView' => $text,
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
                    'properties' => array('docHandle' => $text, 'form' => $text, 'params' => array('type' => 'object'), 'textEdits' => array('type' => 'object'),
                        'expectedVersion' => $text, 'force' => $bool, 'current' => $list, 'author' => $text),
                    'required'   => array('docHandle'),
                ),
            ),
            // Детайлите на документа, вариантите за добавяне и по 100 реда от вид; rowsAfterId - следващите
            'documents.getRowTypes' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'detailType' => $text, 'rowsAfterId' => $int),
                    'required'   => array('docHandle'),
                ),
            ),
            'documents.getRowForm' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'detailType' => $text, 'params' => array('type' => 'object')),
                    'required'   => array('docHandle', 'detailType'),
                ),
            ),
            // detailId - един ред; detailIds и fields - само тези полета на няколко реда
            'documents.getRowEditForm' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'detailType' => $text, 'detailId' => $int, 'detailIds' => $list,
                        'params' => array('type' => 'object'), 'fields' => $list),
                    'required'   => array('docHandle', 'detailType'),
                ),
            ),
            'documents.addRow' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'detailType' => $text, 'params' => array('type' => 'object'), 'force' => $bool),
                    'required'   => array('docHandle', 'detailType', 'params'),
                ),
            ),
            // detailId с params (или replaceWith) и expectedVersion - един ред; rows - няколко, всеки със своите
            'documents.editRow' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'detailType' => $text, 'detailId' => $int, 'params' => array('type' => 'object'), 'replaceWith' => $text,
                        'generic' => $text, 'expectedVersion' => $text, 'rows' => $list, 'force' => $bool),
                    'required'   => array('docHandle', 'detailType'),
                ),
            ),
            'documents.deleteRow' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'detailType' => $text, 'detailId' => $int, 'detailIds' => $list),
                    'required'   => array('docHandle', 'detailType'),
                ),
            ),
            // Съществуващи артикули; rowKey на реда пази от повторен запис
            'documents.addProducts' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'rows' => $list),
                    'required'   => array('docHandle', 'rows'),
                ),
            ),
            // Действията от екрана на документа; само с docHandle - какво предлага той. expectedState - прочетеното състояние
            'documents.changeState' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'action' => $text, 'expectedState' => $text, 'confirmWarnings' => $bool, 'includeThread' => $bool,
                        'postingActions' => $list, 'unitPrimeCost' => array('type' => 'number'), 'reopenClosedDeals' => $bool, 'reason' => $text, 'author' => $text),
                    'required'   => array('docHandle'),
                ),
            ),
            // Обединяване на договори в docHandle; без mergeWith - кои могат да се обединят
            'documents.merge' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'mergeWith' => $list, 'expectedState' => $text, 'confirmWarnings' => $bool),
                    'required'   => array('docHandle'),
                ),
            ),
            // Без addTagIds и removeTagIds - сегашните и наличните етикети
            'documents.tag' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'addTagIds' => $list, 'removeTagIds' => $list),
                    'required'   => array('docHandle'),
                ),
            ),
            // token - от поле на коя да е форма; folderHandle - само локациите на този контрагент
            'documents.findFieldOptions' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('token' => $text, 'query' => $text, 'limit' => $int, 'folderHandle' => $text),
                    'required'   => array('token', 'query'),
                ),
            ),
            // Точно едно от targetDocHandle и fh
            'documents.link' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'targetDocHandle' => $text, 'fh' => $text, 'comment' => $text),
                    'required'   => array('docHandle'),
                ),
            ),
            // Както от бутона „Експорт“; params - полетата на формата за вида
            'documents.export' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'type' => $text, 'params' => array('type' => 'object')),
                    'required'   => array('docHandle', 'type'),
                ),
            ),
            // Само с docHandle - редовете и отнасянията им към разходни обекти
            'documents.allocateExpense' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'costObjectHandle' => $text, 'rows' => $list, 'allocationBy' => $text, 'allocationFilter' => $text,
                        'products' => $list, 'change' => $list, 'remove' => $list, 'confirmWarnings' => $bool),
                    'required'   => array('docHandle'),
                ),
            ),
            // Само с docHandle - сегашното разпределение на плащането и възможните фактури
            'documents.distributeToInvoices' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'invoices' => $list, 'clear' => $bool, 'confirmWarnings' => $bool),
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
            case 'documents.getRowTypes':
            case 'documents.getRowForm':
            case 'documents.getRowEditForm':
            case 'documents.findFieldOptions':
            case 'documents.addRow':
            case 'documents.editRow':
            case 'documents.deleteRow':
            case 'documents.addProducts':

                return $this->runForm($command, $args, $context);
            case 'documents.createNote':

                return aida_Commands::fromRefusal(aida_utility_QuickDocument::createNote($args, $context['identity'] ?? array()));
            case 'documents.createComment':

                return aida_Commands::fromRefusal(aida_utility_QuickDocument::createComment($args, $context['identity'] ?? array()));
            case 'documents.changeState':

                return aida_Commands::fromRefusal(aida_DocumentStateRunner::call($args, $context));
            case 'documents.merge':
                // Без избрани договори само показва кои могат; действието е „Обединяване“ на основния
                $args = isset($args['mergeWith']) ? array('action' => 'merge') + $args : array('docHandle' => $args['docHandle']);

                return aida_Commands::fromRefusal(aida_DocumentStateRunner::call($args + array('_merge' => true), $context));
            case 'documents.tag':

                return aida_Commands::fromRefusal(aida_utility_DocumentTags::change($args));
            case 'documents.link':

                return aida_Commands::fromRefusal(aida_utility_DocumentLinks::create($args));
            case 'documents.export':

                return aida_Commands::fromRefusal(aida_utility_DocumentExport::export($args));
            case 'documents.allocateExpense':

                return aida_Commands::fromRefusal(aida_utility_ExpenseAllocation::allocate($args));
            case 'documents.distributeToInvoices':

                return aida_Commands::fromRefusal(aida_utility_InvoiceDistribution::distribute($args));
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
     * Командите за формите на документ и на редовете му, с избраните от потребителя текущи обекти
     */
    protected function runForm($command, $args, $context)
    {
        $isWrite = $this->getCommands()[$command]['write'];
        try {
            return aida_utility_CurrentContext::run($args['current'] ?? null, function () use ($command, $args, $context) {
                $identity = $context['identity'] ?? array();
                switch ($command) {
                    case 'documents.getCreatableTypes':
                        $res = aida_utility_DocumentForm::getCreatableTypes($args['contextHandle']);
                        break;
                    case 'documents.getCreateForm':
                        $res = empty($args['clone']) ? $this->runCreate($args, false, $identity)
                            : aida_utility_CloneForm::buildSchema($args['sourceHandle'] ?? '', $args['params'] ?? array(), $args['type']);
                        break;
                    case 'documents.create':
                        $res = empty($args['clone']) ? $this->runCreate($args, true, $identity)
                            : aida_utility_CloneForm::create($args['sourceHandle'] ?? '', $args['params'], !empty($args['force']), $args['author'] ?? null, $identity, $args['type']);
                        break;
                    case 'documents.getEditForm':
                        $res = isset($args['form']) ? $this->runButtonForm($args, false) : aida_utility_DocumentEdit::buildDocEditSchema(trim($args['docHandle']), $args['params'] ?? array(), $args);
                        break;
                    case 'documents.edit':
                        $res = isset($args['form']) ? $this->runButtonForm($args, true) : aida_utility_DocumentEdit::edit($args, $identity);
                        break;
                    case 'documents.getRowTypes':
                        $detailType = trim($args['detailType'] ?? '');
                        $res = aida_utility_DocumentRows::getDocDetailTypes(trim($args['docHandle']), array('detailType' => $detailType, 'afterId' => $args['rowsAfterId'] ?? 0));
                        if ($detailType !== '' && !isset($res['error'])) $res = array_intersect_key($res, array($detailType => true));
                        break;
                    case 'documents.getRowForm':
                        $res = aida_utility_DocumentRows::getDocDetailCreateSchema($args['docHandle'], $args['detailType'], $args['params'] ?? array());
                        break;
                    case 'documents.getRowEditForm':
                        $res = aida_utility_DocumentRows::getRowEditForm($args);
                        break;
                    case 'documents.addProducts':
                        $res = aida_utility_ProductRows::create($args, $context);
                        break;
                    case 'documents.addRow':
                    case 'documents.editRow':
                    case 'documents.deleteRow':
                        $res = $this->writeRow($command, $args, $identity);
                        break;
                    default:
                        $res = aida_utility_FieldOptions::searchFieldOptions(trim($args['token']), trim($args['query']) ?: null, !empty($args['limit']) ? $args['limit'] : aida_utility_FieldOptions::FIELD_OPTIONS_DEFAULT_LIMIT,
                            $args['folderHandle'] ?? null, $context['conversation'] ?? null);
                }

                return aida_Commands::fromRefusal($res);
            }, $isWrite);
        } catch (core_exception_Expect $e) {
            wp('AIDA_DOCUMENTS_ERR', $e);
            log_System::logErr('AIDA_DOCUMENTS_ERR:' . $e->getMessage());

            return aida_Commands::error('failed', $isWrite ? 'A problem occurred while saving the document' : 'A problem occurred while retrieving the information');
        }
    }


    /**
     * Създаване на документ. Офертата като източник прави сделката си, както бутонът ѝ
     *
     * @param array $args
     * @param bool  $isWrite  false - само формата
     * @param array $identity
     *
     * @return array
     */
    protected function runCreate($args, $isWrite, $identity)
    {
        $sourceHandle = trim($args['sourceHandle'] ?? '');
        $lookupError = null;
        if ($sourceHandle !== '' && aida_utility_QuotationDeal::isDealFromQuotation($args['type'], $sourceHandle, $lookupError)) {
            $args['sourceHandle'] = $sourceHandle;

            return $isWrite ? aida_utility_QuotationDeal::create($args, $identity) : aida_utility_QuotationDeal::getForm($args);
        }
        if ($lookupError) return $lookupError;

        return $isWrite ? aida_utility_DocumentForm::create($args, $identity) : aida_utility_DocumentForm::getCreateForm($args);
    }


    /**
     * Формата на бутона „Транспорт“, „Шаблон“ или „Подпис“ на документа
     *
     * @param array $args
     * @param bool  $isWrite false - само схемата
     *
     * @return array
     */
    protected function runButtonForm($args, $isWrite)
    {
        $classes = array('transport' => 'aida_utility_TransportForm', 'template' => 'aida_utility_TemplateForm', 'signatures' => 'aida_utility_SignatureForm');
        $class = $classes[$args['form']] ?? null;
        if (!$class) return array('error' => 'Unknown form: omit form for the edit form.', 'reason' => 'invalid_params');
        if (!empty($args['textEdits']) || !empty($args['textView']) || !empty($args['textRange'])) {
            return array('error' => "form={$args['form']} takes only " . $class::ARGS . '.', 'reason' => 'invalid_params');
        }

        $target = $class::resolve(trim($args['docHandle']));
        if (isset($target->error)) return array('error' => $target->error, 'reason' => $target->reason ?? 'invalid_document');
        $params = $args['params'] ?? array();

        return $isWrite ? $class::submit($target, $params, $args['expectedVersion'] ?? null, !empty($args['force'])) : $class::buildSchema($target, $params, $args['fields'] ?? array());
    }


    /**
     * Добавяне, редакция и изтриване на редове. След запис в Заявка - и кой друг я е отварял
     *
     * @return array
     */
    protected function writeRow($command, $args, $identity)
    {
        $docHandle = trim($args['docHandle']);
        $detailType = trim($args['detailType']);
        $force = !empty($args['force']);
        if ($command === 'documents.addRow') {
            $res = aida_utility_RowEdit::addRow($docHandle, $detailType, $args['params'] ?? array(), $force, $receipt);
            $written = $receipt['status'] === 'saved';
        } elseif ($command === 'documents.editRow') {
            if (!empty($args['rows'])) {
                if (count($args['rows']) > 100 || !empty($args['detailId']) || !empty($args['params']) || !empty($args['replaceWith'])) {
                    return array('error' => 'pass either detailId with params or up to 100 rows. Nothing was saved.', 'reason' => 'invalid_params');
                }
                $res = aida_utility_RowEdit::editRows($docHandle, $detailType, $args['rows'], $force);
            } else {
                $res = aida_utility_RowEdit::editRow($docHandle, $detailType, $args['detailId'] ?? 0, $args['params'] ?? array(), $force, $args['expectedVersion'] ?? null, $args['replaceWith'] ?? null, $args['generic'] ?? null);
            }
            $written = !empty($res['changed']) || array_filter(array_column($res['rows'] ?? array(), 'changed'));
        } elseif (!empty($args['detailIds'])) {
            if (isset($args['detailId']) || count($args['detailIds']) > 100) return array('error' => 'pass either detailId or up to 100 detailIds', 'reason' => 'invalid_params');
            $res = aida_utility_RowEdit::deleteRows($docHandle, $detailType, $args['detailIds']);
            $written = array_sum($res['counts'] ?? array()) > 0;
        } else {
            $res = aida_utility_RowEdit::deleteRow($docHandle, $detailType, $args['detailId'] ?? 0);
            $written = isset($res['outcome']);
        }
        if (!$written) return $res;

        $target = aida_utility_Handles::getDocument($docHandle);
        $request = isset($target->error) ? null : aida_utility_PendingEdit::describe($target->mvc, $target->masterId, array(aida_utility_DocumentAuthor::getAidaId($identity)));

        return $request ? $res + array('request' => $request + array('docHandle' => '#' . $target->mvc->getHandle($target->masterId))) : $res;
    }
}
