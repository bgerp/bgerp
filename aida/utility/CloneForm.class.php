<?php


/**
 * Клас 'aida_utility_CloneForm'
 * Клониране на документ, както бутона „Клониране“ (plg_Clone)
 *
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_CloneForm extends aida_utility_FormSimulation
{
    /**
     * Контекст в токените за опции: clone:<хендъл на източника>
     */
    const CONTEXT_PREFIX = 'clone:';


    /**
     * Източникът, ако потребителят може да го клонира както с бутона
     *
     * @param string      $sourceHandle
     * @param string|null $type         видът на клонинга, само за проверка
     *
     * @return array ['mvc', 'rec', 'handle'] | ['error', 'reason']
     */
    public static function resolveSource($sourceHandle, $type = null)
    {
        if (trim((string) $sourceHandle) === '') {

            return array('error' => 'clone=true needs sourceHandle: the document to clone.', 'reason' => 'invalid_params');
        }
        $resolved = aida_utility_Handles::getDocument($sourceHandle);
        if (isset($resolved->error)) {

            return array('error' => $resolved->error, 'reason' => $resolved->reason ?? null);
        }

        $mvc = $resolved->mvc;
        $handle = '#' . $resolved->doc->getHandle();
        if (!$mvc->hasPlugin('plg_Clone')) {

            return array('error' => "{$handle} cannot be cloned: this document type has no Clone button.", 'reason' => 'unsupported');
        }

        $rec = $mvc->fetch($resolved->masterId, '*', false);
        if (!$mvc->haveRightFor('clonerec', $rec)) {

            // Както бутонът: липсва роля или документът не допуска клонинг сега
            return array('error' => "The Clone button is not available to you for {$handle}: a missing role, or the document does not allow a clone now (e.g. its deal accepts no more such documents).", 'reason' => 'no_rights');
        }

        if ($type !== null && strcasecmp($mvc->className, trim($type)) !== 0) {

            return array('error' => "A clone has the type of its source: pass type={$mvc->className}.", 'reason' => 'invalid_params');
        }

        return array('mvc' => $mvc, 'rec' => $rec, 'handle' => $handle);
    }


    /**
     * Контекстът на симулираната форма за клониране на записа
     *
     * @param stdClass $rec
     *
     * @return stdClass
     */
    protected static function cloneContext($rec)
    {
        return (object) array('recId' => (int) $rec->id, 'formMode' => 'clone', 'submitCmd' => 'save');
    }


    /**
     * Формата за клониране с текущите стойности, без запис
     *
     * @param string      $sourceHandle
     * @param array       $params
     * @param string|null $type
     *
     * @return array
     */
    public static function buildSchema($sourceHandle, $params = array(), $type = null)
    {
        $source = self::resolveSource($sourceHandle, $type);
        if (isset($source['error'])) {

            return self::schemaErr($source['error'], $source['reason']);
        }

        $mvc = $source['mvc'];
        $params = self::normalizeKeylistParams($mvc, is_array($params) ? $params : array());
        $sim = self::simulateDocForm($mvc, self::cloneContext($source['rec']), $params);
        if (isset($sim['error'])) {

            return $sim + array('sourceHandle' => $source['handle'], 'canClone' => false, 'reason' => 'unknown');
        }

        $form = $sim['form'];
        $parameterErrors = self::collectNonEditableParams($form, $params, $mvc);
        $fieldsSchema = self::buildTitledFieldsSchema($mvc, $form, $mvc->className, self::CONTEXT_PREFIX . $source['handle'], $params);
        $res = array(
            'documentType'       => $mvc->className,
            'sourceHandle'       => $source['handle'],
            'singleTitle'        => tr($mvc->singleTitle ?? $mvc->title ?? ''),
            'action'             => 'clone',
            'canClone'           => true,
            'hasRefreshTriggers' => $fieldsSchema['hasRefreshTriggers'],
            'providedParams'     => array_keys($params),
            'fields'             => $fieldsSchema['fields'],
        );
        if ($parameterErrors) {
            $res['parameterErrors'] = $parameterErrors;
        }

        return $res;
    }


    /**
     * Наново симулира формата от токена за опции (виж aida_utility_FieldOptions) с проверка на правата
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    public static function simulateForToken($contextHandle, $params)
    {
        $source = self::resolveSource(substr((string) $contextHandle, strlen(self::CONTEXT_PREFIX)));
        if (isset($source['error'])) {

            return array('error' => $source['error'], 'reason' => $source['reason'] ?? 'invalid_context');
        }

        return self::simulateDocForm($source['mvc'], self::cloneContext($source['rec']), (array) $params);
    }


    /**
     * Клонира документа през формата и правата на бутона „Клониране“
     *
     * @param string      $sourceHandle
     * @param array       $params   стойности, с които клонингът се различава от източника
     * @param bool        $force    записва въпреки предупрежденията
     * @param string|null $author   виж aida_utility_DocumentAuthor
     * @param array       $identity виж aida_utility_DocumentAuthor
     * @param string|null $type     видът на клонинга, само за проверка
     *
     * @return array document (type, id, docHandle), clonedFrom, state и newThread; needsConfirmation и warnings; или error и reason.
     *               След INSERT отказът пак носи document, за да не се клонира втори път
     */
    public static function create($sourceHandle, $params, $force = false, $author = null, $identity = array(), $type = null)
    {
        $source = self::resolveSource($sourceHandle, $type);
        if (isset($source['error'])) {

            return $source;
        }
        $mvc = $source['mvc'];
        $rec = $source['rec'];
        $clonedFrom = array('clonedFrom' => $source['handle']);

        $params = self::normalizeKeylistParams($mvc, is_array($params) ? $params : array());
        $sim = self::simulateDocCreateForm($mvc, self::cloneContext($rec), $params, $force);
        if (isset($sim['error'])) {

            return $sim;
        }

        $form = $sim['form'];
        $problem = self::getSubmitProblem($form, $params, $mvc, $force);
        if ($problem !== null) {

            return $problem;
        }

        // Записът както в plg_Clone::on_BeforeAction('clonefields')
        $nRec = clone $form->rec;
        unset($nRec->id);
        $mvc->invoke('BeforeSaveCloneRec', array($rec, &$nRec));
        $nRec->_isClone = true;
        $fields = array();
        if (!$mvc->isUnique($nRec, $fields)) {

            return array('error' => 'A record with the same data already exists: ' . implode(', ', (array) $fields) . '.', 'reason' => 'not_unique');
        }

        // Командата създава само чернова, а авторът е както при създаване на документ
        $nRec->state = 'draft';
        try {
            $nRec->createdBy = aida_utility_DocumentAuthor::resolve($mvc, $author, $nRec->driverClass ?? null, $identity);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Exception $e) {

            return array('error' => $e->getMessage(), 'reason' => 'invalid_author');
        }
        $nRec->_aiAuthorId = $nRec->createdBy;

        $document = null;
        $stage = 'saving';
        try {
            try {
                aida_utility_ReportContext::withCalculationLanguage($mvc, $nRec, function () use ($mvc, $nRec) {
                    return $mvc->save($nRec);
                });
            } finally {
                // AfterSave може да хвърли след вмъкването: хендълът се пази
                if (!empty($nRec->id)) {
                    $document = array('type' => get_class($mvc), 'id' => (int) $nRec->id, 'docHandle' => '#' . $mvc->getHandle($nRec->id));
                }
            }
            if (!$document) {

                return array('error' => 'The clone was not saved.', 'reason' => 'not_saved');
            }

            $stage = 'after saving';
            if ($mvc->hasPlugin('doc_FolderPlg') && empty($nRec->folderId)) {
                $nRec->folderId = $mvc->fetchField($nRec->id, 'folderId');
            }

            // Детайлите (редове, обща отстъпка и др.) се клонират тук
            $mvc->invoke('AfterSaveCloneRec', array($rec, &$nRec));
            if ($mvc instanceof core_Master && $mvc->isInUpdateQueue($nRec->id)) $mvc->flushUpdateQueue($nRec->id);
            $mvc->logWrite('Клониране', $rec->id);
            $mvc->logWrite('Създаване с клониране от AI', $nRec->id);
            $newRec = $mvc->fetch($nRec->id, '*', false);
            if (!empty($newRec->threadId)) {
                doc_Threads::doUpdateThread($newRec->threadId);
            }
            log_Data::flush();
        } catch (core_exception_Redirect $e) {

            return aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true, 'document' => $document) + $clonedFrom;
        } catch (Throwable $e) {
            $error = array('error' => "Error {$stage} the clone: " . self::debugExceptionMsg($e, 'cloneDoc/' . ($stage === 'saving' ? 'save' : 'details')), 'reason' => 'exception');

            // Без id вмъкването не е минало и нищо не е записано
            return $document ? $error + array('outcomeUnknown' => true, 'document' => $document) + $clonedFrom : $error;
        }

        return array('document' => $document) + $clonedFrom
            + array('state' => $newRec->state, 'newThread' => ($newRec->threadId ?? null) != ($rec->threadId ?? null));
    }
}
