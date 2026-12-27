<?php


/**
 * Формата на бутона „Шаблон“ на документ (doc_Prototypes): за коя папка, роли и потребители документът
 * се предлага като шаблон за нов документ от същия вид. Записът не е в менюто - само през документа.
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
class aida_utility_TemplateForm extends aida_utility_FormSimulation
{
    /**
     * Контекст в токените за опции: tpl:<хендъл на документа>
     */
    const CONTEXT_PREFIX = 'tpl:';


    /**
     * Аргументите на командите с тази форма
     */
    const ARGS = 'params and expectedVersion';


    /**
     * Документът и шаблонът му, ако потребителят може да отвори бутона „Шаблон“
     *
     * @param string $docHandle
     *
     * @return object {mvc, containerId, pRec, handle} | {error, reason}
     */
    public static function resolve($docHandle)
    {
        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {

            return $resolved;
        }
        if (!$resolved->doc->haveInterface('doc_PrototypeSourceIntf')) {

            return (object) array('error' => 'This document type cannot be a template (button „Шаблон“).', 'reason' => 'not_supported');
        }

        $mvc = cls::get('doc_Prototypes');
        $containerId = (int) $resolved->doc->fetchField('containerId');
        $pRec = doc_Prototypes::fetch(array('#originId = [#1#]', $containerId), '*', false);
        $handle = '#' . $resolved->doc->getHandle();
        $allowed = is_object($pRec) ? $mvc->haveRightFor('edit', $pRec) : $mvc->haveRightFor('add', (object) array('originId' => $containerId));
        if (!$allowed) {

            return (object) array('error' => "The button „Шаблон“ is not available on {$handle}: the document is posted, closed or rejected, or the user has no rights.", 'reason' => 'no_rights');
        }

        return (object) array('mvc' => $mvc, 'containerId' => $containerId, 'pRec' => $pRec ?: null, 'handle' => $handle);
    }


    /**
     * Схемата на формата „Шаблон“: празна при нов шаблон, със запазените стойности при съществуващ
     *
     * @param object $target от resolve()
     * @param array  $params променените стойности
     *
     * @return array
     */
    public static function buildSchema($target, $params)
    {
        $sim = self::simulate($target, (array) $params, false);
        if (isset($sim['error'])) {

            return $sim + array('docHandle' => $target->handle, 'reason' => 'unknown');
        }
        $fieldsSchema = self::buildTitledFieldsSchema($target->mvc, $sim['form'], $target->mvc->className, self::CONTEXT_PREFIX . $target->handle, (array) $params);

        return array(
            'docHandle'       => $target->handle,
            'isTemplate'      => is_object($target->pRec),
            'expectedVersion' => is_object($target->pRec) ? self::editVersion($target->pRec) : null,
            'providedParams'  => array_keys((array) $params),
            'fields'          => $fieldsSchema['fields'],
        );
    }


    /**
     * Записва формата „Шаблон“ като бутона: нов шаблон или промяна на съществуващия
     *
     * @return array
     */
    public static function submit($target, $params, $expectedVersion)
    {
        $params = is_array($params) ? $params : array();
        $mvc = $target->mvc;
        $isNew = !is_object($target->pRec);
        if (!$isNew && (!is_string($expectedVersion) || !hash_equals(self::editVersion($target->pRec), $expectedVersion))) {

            return array('error' => 'The template setting changed since the schema. Read ' . aida_Commands::name('documents.getEditForm') . ' with form=template again. Nothing was saved.', 'reason' => 'stale_document');
        }
        if (!$isNew && !countR($params)) {

            return array('error' => 'params contains no fields to change.', 'reason' => 'invalid_params');
        }

        $sim = self::simulate($target, $params, true);
        if (isset($sim['error'])) {

            return $sim + array('reason' => 'unknown');
        }
        $form = $sim['form'];
        $parameterErrors = self::collectNonEditableParams($form, $params, $mvc);
        if ($parameterErrors) {

            return array('error' => implode(' ', array_column($parameterErrors, 'message')), 'reason' => 'invalid_params');
        }
        if ((int) ($form->rec->originId ?? 0) !== $target->containerId || !$mvc->haveRightFor($isNew ? 'add' : 'edit', $form->rec)) {

            return array('error' => "You do not have rights to save the template of {$target->handle}.", 'reason' => 'no_rights');
        }
        $problem = self::getSubmitProblem($form, $params, $mvc, false);
        if ($problem !== null) {

            return array('error' => ($problem['error'] ?? $problem['warnings']) . ' Nothing was saved.', 'reason' => $problem['reason'] ?? 'form_warning');
        }

        $rec = $form->rec;
        $mvc->save($rec);
        if (empty($rec->id)) {

            return array('error' => 'The template setting was not saved.', 'reason' => 'not_saved');
        }
        $mvc->logInAct($isNew ? 'Създаден от AI' : 'Редактиран от AI', $rec);
        log_Data::flush();

        $fresh = $mvc->fetch($rec->id, '*', false);

        // Кои полета реално са сменени
        $changed = array();
        foreach (array('sharedFolders', 'sharedWithRoles', 'sharedWithUsers') as $field) {
            if ($isNew || (string) ($target->pRec->{$field} ?? '') !== (string) ($fresh->{$field} ?? '')) {
                $changed[] = $field;
            }
        }

        return array('success' => true, 'created' => $isNew, 'changed' => $changed, 'docHandle' => $target->handle, 'expectedVersion' => self::editVersion($fresh));
    }


    /**
     * Наново симулира формата от токена за опции (виж aida_utility_FieldOptions) с проверка на правата
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    public static function simulateForToken($contextHandle, $params)
    {
        $target = self::resolve(substr((string) $contextHandle, strlen(self::CONTEXT_PREFIX)));
        if (isset($target->error)) {

            return array('error' => $target->error, 'reason' => $target->reason ?? 'invalid_context');
        }

        return self::simulate($target, (array) $params, false);
    }


    /**
     * Родната форма на doc_Prototypes: нова с документа като originId или редакция на съществуващия запис
     */
    protected static function simulate($target, $params, $submit)
    {
        $ctx = is_object($target->pRec) ? (object) array('recId' => $target->pRec->id, 'formMode' => 'edit', 'submitCmd' => 'save')
            : (object) array('inject' => array('originId' => $target->containerId));
        $params = self::normalizeKeylistParams($target->mvc, $params);

        return $submit ? self::simulateDocCreateForm($target->mvc, $ctx, $params) : self::simulateDocForm($target->mvc, $ctx, $params);
    }
}
