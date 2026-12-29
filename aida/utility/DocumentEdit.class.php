<?php


/**
 * Редакция на документ или корица на папка през родната форма, с правата на текущия потребител.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentEdit extends aida_utility_DocumentForm
{
    /**
     * Префикс на контекста в токените за опции от формата за редакция
     */
    const EDIT_CONTEXT_PREFIX = 'edit:';


    /**
     * Резолва документ, който текущият потребител може да промени, и начина като в UI:
     * чернова и заявка - формата за редакция (заявката се записва като заявка);
     * документ с change_Plugin - формата "Промяна" с версия в историята;
     * активен документ с canEditActivated - обичайната форма за редакция.
     *
     * @param string $docHandle
     *
     * @return object {doc, mvc, rec, handle, formMode, submitCmd} ИЛИ {error, reason}
     */
    public static function resolveEditableDoc($docHandle)
    {
        // Хендъл на папка - редактира се корицата ѝ през същата форма
        if (aida_utility_Handles::isFolder($docHandle)) {
            return aida_utility_FolderCover::getEditable($docHandle);
        }

        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {
            return $resolved;
        }

        $mvc = $resolved->mvc;
        $rec = $mvc->fetch($resolved->masterId, '*', false);
        if (!is_object($rec)) {
            return (object) array('error' => 'No document found with this handle', 'reason' => 'missing_document');
        }

        $handle = '#' . $mvc->getHandle($rec);
        $state = (string) ($rec->state ?? '');
        $res = (object) array('doc' => $resolved->doc, 'mvc' => $mvc, 'rec' => $rec, 'handle' => $handle);

        if (in_array($state, array('draft', 'pending'), true)) {
            if (!$mvc->haveRightFor('edit', $rec)) {
                return (object) array('error' => "You do not have rights to edit {$handle}.", 'reason' => 'no_rights');
            }
            $res->formMode = 'edit';
            $res->submitCmd = ($state === 'pending') ? 'save_pending' : 'save';

            return $res;
        }

        if ($mvc->hasPlugin('change_Plugin') && $mvc->haveRightFor('changerec', $rec)) {
            $res->formMode = 'change';
            $res->submitCmd = 'save';

            return $res;
        }

        if (in_array($state, array('active', 'template', 'waiting', 'wakeup'), true)
            && ($mvc->canEditActivated ?? null) === true) {
            if (!$mvc->haveRightFor('edit', $rec)) {
                return (object) array('error' => "You do not have rights to edit {$handle}.", 'reason' => 'no_rights');
            }
            $res->formMode = 'edit';
            $res->submitCmd = 'save';

            return $res;
        }

        if ($mvc->hasPlugin('change_Plugin')) {
            if (!$mvc->canChangeRec($rec)) {
                return (object) array(
                    'error' => "The Change action is not available for {$handle} in state '{$state}'.",
                    'reason' => 'action_unavailable',
                );
            }

            return (object) array('error' => "You do not have rights to change {$handle}.", 'reason' => 'no_rights');
        }

        return (object) array(
            'error' => "{$handle} cannot be edited in state '{$state}': its document type has no Edit or Change action for this state.",
            'reason' => 'state_not_editable',
        );
    }


    /**
     * Контекст за симулиране на формата за редакция/промяна на съществуващ запис.
     */
    protected static function editContext($target)
    {
        return (object) array('recId' => (int) $target->rec->id, 'formMode' => $target->formMode, 'submitCmd' => $target->submitCmd);
    }


    /**
     * Схема на формата за редакция/промяна на документ: текущите стойности на
     * записа плюс подадените промени, в същия формат като buildDocCreateSchema().
     *
     * @param string $docHandle
     * @param array  $params     променените стойности (за refresh-пасове)
     * @param array  $options    fields, textView (raw или lines) и textRange (from, to)
     *
     * @return array
     */
    public static function buildDocEditSchema($docHandle, $params = array(), $options = array())
    {
        $target = self::resolveEditableDoc($docHandle);
        if (isset($target->error)) {
            return self::schemaErr($target->error, $target->reason ?? 'invalid_document');
        }

        $mvc = $target->mvc;
        $type = $mvc->className;
        $params = self::normalizeKeylistParams($mvc, (array) $params);

        $sim = self::simulateDocForm($mvc, self::editContext($target), $params);
        if (isset($sim['error'])) {
            return array(
                'documentType' => $type,
                'docHandle'    => $target->handle,
                'canEdit'      => false,
                'error'        => $sim['error'],
                'reason'       => $sim['reason'] ?? 'unknown',
            ) + self::simulationGuidance($sim);
        }

        $form = $sim['form'];
        $parameterErrors = self::collectNonEditableParams($form, $params, $mvc);
        $requestedFields = $options['fields'] ?? null;
        $unknownFields = '';
        if ($requestedFields !== null) {
            if (!is_array($requestedFields) || !$requestedFields) return self::schemaErr('fields must be a non-empty list of field names.', 'invalid_params');
            $unknownFields = self::dropMissingFields($requestedFields, self::getFormInputFields($form));
            if (isset($unknownFields['error'])) return $unknownFields;
            $form = clone $form;
            $form->showFields = array_combine($requestedFields, $requestedFields);
        }
        $textView = $options['textView'] ?? 'raw';
        $textRange = $options['textRange'] ?? array();
        if (!in_array($textView, array('raw', 'lines'), true) || !is_array($textRange)
            || array_diff(array_keys($textRange), array('from', 'to')) || ($textRange && $textView !== 'lines')) {
            return self::schemaErr('Use textView=raw or lines; textRange with from/to requires lines.', 'invalid_params');
        }
        $fieldsSchema = self::buildTitledFieldsSchema($mvc, $form, $type, self::EDIT_CONTEXT_PREFIX . $target->handle, $params);
        if (aida_utility_EmailSignature::isEmail($mvc)) {
            aida_utility_EmailSignature::describeEditInSchema($fieldsSchema['fields'], $target->rec);
        }
        foreach ($fieldsSchema['fields'] as $name => &$fieldSchema) {
            // Записан потребител може вече да не е избираем. Показваме го, без да го предлагаме за нов избор.
            if (($fieldSchema['valueSource'] ?? null) === 'empty' && !empty($target->rec->{$name})
                && self::isSingleUserType($form->fields[$name]->type ?? null)
                && ($form->rec->{$name} ?? null) == $target->rec->{$name}) {
                $fieldSchema['value'] = $target->rec->{$name};
                $fieldSchema['valueVerbal'] = self::schemaSafeVerbal($form->fields[$name]->type, $fieldSchema['value']);
                $fieldSchema['valueSource'] = 'default';
                $fieldSchema['valueIsValid'] = false;
            }
            // Попълнената от формата стойност не е записана: без редакция документът остава без нея
            if (($fieldSchema['valueSource'] ?? null) === 'default' && property_exists($target->rec, $name)
                && ($target->rec->{$name} === null || $target->rec->{$name} === '')) {
                $fieldSchema['valueSource'] = 'notSaved';
            }
            if (!self::isEditableTextField($form, $name)) continue;
            $fieldSchema['textEdits'] = true;
            if (!array_key_exists($name, $params)) {
                $fieldSchema['value'] = self::textEditSource($mvc, $form, $target->rec, $name);
            }
            unset($fieldSchema['valueVerbal']);
            if ($textView === 'lines') {
                $lines = aida_utility_TextEdits::readLines((string) ($fieldSchema['value'] ?? ''), $textRange['from'] ?? 1, $textRange['to'] ?? null);
                if (isset($lines['error'])) return self::schemaErr($name . ': ' . $lines['error'], 'invalid_params');
                $fieldSchema['lines'] = $lines;
                unset($fieldSchema['value']);
            }
        }
        unset($fieldSchema);
        if ($requestedFields !== null) $fieldsSchema['fields'] = array_intersect_key($fieldsSchema['fields'], array_flip($requestedFields));

        $result = array(
            'documentType'       => $type,
            'docHandle'          => $target->handle,
            'singleTitle'        => tr($mvc->singleTitle ?? $mvc->title ?? ''),
            'action'             => $target->formMode,
            'state'              => $target->rec->state ?? null,
            'canEdit'            => true,
            'expectedVersion'    => self::editVersion($target->rec),
            'hasRefreshTriggers' => $fieldsSchema['hasRefreshTriggers'],
            'providedParams'     => array_keys($params),
            'fields'             => $fieldsSchema['fields'],
        );
        if ($parameterErrors) $result['parameterErrors'] = $parameterErrors;
        if (!empty($unknownFields)) $result['unknownFields'] = $unknownFields;

        return $result;
    }


    /**
     * Суровият текст, който се чете и поправя; подписът на имейла остава отделен
     */
    protected static function textEditSource($mvc, $form, $rec, $name)
    {
        $value = (string) ($rec->{$name} ?? $form->rec->{$name} ?? '');
        if ($name === 'body' && aida_utility_EmailSignature::isEmail($mvc)) {
            $fields = array('body' => array('value' => $value));
            aida_utility_EmailSignature::describeEditInSchema($fields, $rec);
            $value = $fields['body']['value'];
        }

        return $value;
    }


    /**
     * Прилага точковите поправки върху записания текст
     *
     * @return array values и applied или error
     */
    protected static function prepareTextEdits($mvc, $target, $params, $textEdits)
    {
        if (!is_array($textEdits) || !$textEdits) return array('error' => 'textEdits must map field names to non-empty operation lists.');
        if (array_intersect_key($params, $textEdits)) return array('error' => 'A field cannot occur in both params and textEdits.');
        $sim = self::simulateDocForm($mvc, self::editContext($target), array());
        if (isset($sim['error'])) return $sim;
        $values = array();
        $applied = 0;
        foreach ($textEdits as $name => $operations) {
            if (!is_string($name) || !self::isEditableTextField($sim['form'], $name)) {
                return array('error' => "Field '{$name}' does not allow textEdits in the current edit form.");
            }
            if (!is_array($operations)) return array('error' => "Field '{$name}' requires a list of operations.");
            $source = self::textEditSource($mvc, $sim['form'], $target->rec, $name);
            $normalizeProse = self::isProseField($sim['form']->fields[$name], $name);
            foreach ($operations as &$operation) {
                if ($normalizeProse && is_array($operation) && is_string($operation['text'] ?? null)) {
                    $operation['text'] = static::normalizeText($operation['text'], $source);
                }
            }
            unset($operation);
            $result = aida_utility_TextEdits::apply($source, $operations);
            if (isset($result['error'])) return array('error' => $name . ': ' . $result['error']);
            $values[$name] = $result['text'];
            $applied += $result['applied'];
        }

        return array('values' => $values, 'applied' => $applied);
    }


    /**
     * Записаните стойности на параметрите от формата (paramcat), по име на полето
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return array|null null, когато формата няма параметри
     */
    protected static function readCategoryParams($mvc, $rec)
    {
        $fields = $rec->_params ?? null;
        if (!is_array($fields) || empty($rec->id)) return null;

        $names = array();
        foreach ($fields as $name => $o) {
            $paramId = (int) (is_object($o) ? ($o->paramId ?? 0) : 0);
            if ($paramId > 0) {
                $names[$paramId] = $name;
            }
        }
        if (!countR($names)) return null;

        $values = array_fill_keys(array_values($names), null);
        $query = cat_products_Params::getQuery();
        $query->where(array("#classId = '[#1#]' AND #productId = '[#2#]'", $mvc->getClassId(), (int) $rec->id));
        $query->in('paramId', array_keys($names));
        while ($pRec = $query->fetch()) {
            $name = $names[(int) $pRec->paramId] ?? null;
            if ($name !== null) {
                $values[$name] = $pRec->paramValue ?? null;
            }
        }

        return $values;
    }


    /**
     * Променя документ през формата, която UI дава за състоянието му (виж resolveEditableDoc):
     * подадените params заместват текущите стойности, останалите полета се запазват.
     *
     * @param array $args     docHandle, params, textEdits, expectedVersion, force
     * @param array $identity виж aida_utility_DocumentAuthor
     *
     * @return array docHandle, action, isCover, changed (имената на полетата), state, version, applied и expectedVersion;
     *               needsConfirmation и warnings; или error и reason
     */
    public static function edit($args, $identity = array())
    {
        $docHandle = trim($args['docHandle']);
        $params = $args['params'] ?? array();
        $force = !empty($args['force']);
        $expectedVersion = $args['expectedVersion'] ?? null;
        $textEdits = $args['textEdits'] ?? null;
        $target = self::resolveEditableDoc($docHandle);
        if (isset($target->error)) {
            return self::refuse($target->error, $target->reason ?? 'invalid_document');
        }
        if (!aida_utility_ShortCode::matches(self::editVersion($target->rec), $expectedVersion)) {
            return self::refuse('stale_document: The document changed since ' . aida_Commands::name('documents.getEditForm') . '. Read it again and request a new edit schema. Nothing was saved.', 'stale_document');
        }
        // Редакцията променя само нашия запис. Получателите може да са сменени във формата за изпращане.
        $sentOn = aida_utility_EmailSignature::isEmail($target->mvc) ? ($target->rec->lastSendedOn ?? null) : null;
        if (!$force && !empty($sentOn)) {
            return array('needsConfirmation' => true, 'reason' => 'already_sent', 'sentOn' => $sentOn,
                'warnings' => "{$target->handle} was last sent on {$sentOn}. Check its sending history for recipients. "
                    . 'Editing changes only the local record. To send a correction or addition, write a new email in the thread.');
        }
        $textResult = null;
        if ($textEdits !== null) {
            $textResult = self::prepareTextEdits($target->mvc, $target, $params, $textEdits);
            if (isset($textResult['error'])) {
                return self::refuse($textResult['error'] . ' Nothing was saved.', $textResult['reason'] ?? 'invalid_params') + self::simulationGuidance($textResult);
            }
            $params += $textResult['values'];
        }
        if (!countR($params)) {
            return self::refuse('params contains no fields to change.', 'invalid_params');
        }

        $mvc = $target->mvc;
        $handle = $target->handle;
        $isChange = ($target->formMode === 'change');
        $params = self::normalizeKeylistParams($mvc, $params);
        if (aida_utility_EmailSignature::isEmail($mvc)) {
            $params = aida_utility_EmailSignature::applyToEdit($params, $target->rec);
            if (is_string($params)) {
                return self::refuse($params, 'invalid_params');
            }
        }

        $preservedText = $textResult === null ? array() : array_intersect_key($params, $textResult['values']);

        // Редакцията презарежда записа върху тихите полета: при сменен тригер (напр. сметка)
        // зависимите полета и стойностите им идват от refresh, както ги праща браузърът
        $refreshForm = null;
        $createDefaults = null;
        $refresh = self::simulateDocForm($mvc, self::editContext($target), $params, $preservedText);
        $refreshed = $refresh['form'] ?? null;
        if (!isset($refresh['error']) && is_object($refreshed) && ($refreshed->cmd ?? null) === 'refresh') {
            $refreshForm = $refreshed;
            $params = self::normalizeKeylistParams($mvc, $params, $refreshForm, $preservedText);
            $createDefaults = self::collectFormValuesForResubmit($refreshForm);
        }

        $sim = self::simulateDocCreateForm($mvc, self::editContext($target), $params, $force, $createDefaults, $preservedText);
        if (isset($sim['error'])) {
            return self::simulationRefusal($sim);
        }
        $form = $sim['form'];

        foreach ($preservedText as $name => $value) {
            if (!self::isEditableTextField($form, $name)) return self::refuse("Field '{$name}' no longer allows textEdits. Nothing was saved.", 'invalid_params');
        }

        $parameterErrors = self::collectNonEditableParams($refreshForm ?? $form, $params, $mvc);
        if ($parameterErrors) {
            return self::refuse(implode(' ', array_column($parameterErrors, 'message')), 'invalid_params') + array('parameterErrors' => $parameterErrors);
        }

        // Както act_Manage()/act_ChangeFields: правата се проверяват и върху въведения запис
        $rightAction = $isChange ? 'changerec' : 'edit';
        if ((int) ($form->rec->id ?? 0) !== (int) $target->rec->id || !$mvc->haveRightFor($rightAction, $form->rec)) {
            return self::refuse("you do not have rights to save these changes to {$handle}.", 'no_rights');
        }

        $problem = self::getSubmitProblem($form, $params, $mvc, $force);
        if ($problem !== null) {
            return $problem;
        }
        // При редакция изрични са и вече записаните споделяния
        $explicitShared = array_merge((array) self::extractKeylistIds($target->rec->sharedUsers ?? ''), (array) self::extractKeylistIds($params['sharedUsers'] ?? ''));
        self::setPartnerVisibility($form->rec, aida_utility_DocumentAuthor::isAida((int) ($target->rec->createdBy ?? 0), $identity), ($target->rec->visibleForPartners ?? null) === 'yes', $explicitShared, $form->fields);

        $saveStarted = false;
        try {
            $rec = $form->rec;
            $current = $mvc->fetch($rec->id, '*', false);
            if (!$current || !aida_utility_ShortCode::matches(self::editVersion($current), $expectedVersion)) {
                return self::refuse('stale_document: The document changed before saving. Read it again and request a new edit schema. Nothing was saved.', 'stale_document');
            }
            self::trace($mvc, 'saving edit');
            $paramsBefore = self::readCategoryParams($mvc, $rec);
            $saveStarted = true;
            aida_utility_ReportContext::withCalculationLanguage($mvc, $rec, function () use ($isChange, $mvc, $target, $rec, $form) {
                if (!$isChange) return $mvc->save($rec);

                // Нова подверсия и запис в change_Log, както бутона "Промяна"
                return aida_utility_ChangeForm::save($mvc, clone $target->rec, $rec, $form->aiChangeLogFields ?? array());
            });

            $fresh = $mvc->fetch($rec->id, '*', false);
            $changed = self::getChangedFields($mvc, $refreshForm ?? $form, $target->rec, $fresh,
                array_key_exists('version', $params) ? array() : array('version'));
            // Параметрите (paramcat) не са колони на записа - пазят се в cat_products_Params
            if (is_array($paramsBefore)) {
                $paramsAfter = self::readCategoryParams($mvc, $rec);
                foreach ($paramsBefore as $name => $value) {
                    $type = $form->fields[$name]->type ?? null;
                    if (!in_array($name, $changed, true) && self::valuesDiffer($value, $paramsAfter[$name] ?? null, $type)) {
                        $changed[] = $name;
                    }
                }
            }

            $mvc->logWrite($isChange ? 'Променен от AI' : 'Редактиран от AI', $rec->id);
            if (!empty($fresh->threadId)) {
                doc_Threads::doUpdateThread($fresh->threadId);
            }
            log_Data::flush();

            return array('docHandle' => $handle, 'action' => $target->formMode, 'isCover' => !empty($target->isCover), 'changed' => $changed,
                'state' => $fresh->state ?? null, 'version' => $isChange ? ($fresh->version ?? '0') . '.' . ($fresh->subVersion ?? '') : null,
                'applied' => $textResult['applied'] ?? null, 'expectedVersion' => self::editVersion($fresh));
        } catch (core_exception_Redirect $e) {

            return aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true, 'docHandle' => $handle);
        } catch (Throwable $e) {

            return self::refuse(self::debugExceptionMsg($e, 'editDoc/save'), 'save_failed') + array('outcomeUnknown' => $saveStarted, 'docHandle' => $handle);
        }
    }


    /**
     * Грешка с липсващите и наличните полета, ако някое поискано поле го няма във формата
     *
     * @param array $fields  поисканите имена
     * @param array $visible полетата на формата, по име
     * @return array|null
     */
    protected static function missingFieldsErr($fields, $visible)
    {
        $missing = array();
        foreach ($fields as $name) {
            if (!is_string($name) || !isset($visible[$name])) {
                $missing[] = is_scalar($name) ? (string) $name : gettype($name);
            }
        }
        if (!$missing) {

            return null;
        }

        return self::schemaErr('Not in the current edit form: ' . implode(', ', $missing) . '. Its fields are: ' . implode(', ', array_keys($visible)) . '.', 'invalid_params');
    }


    /**
     * Маха непознатите от поисканите полета; грешка само ако не остане нито едно
     *
     * @param array $fields  поисканите имена, без непознатите след извикването
     * @param array $visible полетата на формата, по име
     * @return array|string грешка, бележка за махнатите или '' ако всички са налични
     */
    protected static function dropMissingFields(&$fields, $visible)
    {
        $missing = self::missingFieldsErr($fields, $visible);
        if (!$missing) return '';

        $fields = array_values(array_filter($fields, function ($name) use ($visible) {
            return is_string($name) && isset($visible[$name]);
        }));
        if (!$fields) return $missing;

        return $missing['error'] . ' The schema shows the others.';
    }
}
