<?php


/**
 * Добавяне, промяна и изтриване на запис от менюто или на ред от детайла му през нативната форма:
 * правата, проверките, предупрежденията и логът са като в екрана. Връща данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_RecordForm extends aida_utility_FormSimulation
{
    /**
     * Контекст в токените за опции: record:<клас>:<id или new>
     */
    const RECORD_CONTEXT_PREFIX = 'record:';


    /**
     * Редът (или новият ред) от детайла на запис от менюто. Детайлът трябва да е деклариран в
     * $details на мастъра (не е нужно да е в менюто), а редът - да принадлежи на този запис.
     *
     * @param string     $type   типът на записа (мастъра)
     * @param int        $id     id на записа
     * @param array|null $detail {type: клас на детайла, id: ред; без id - нов ред}
     *
     * @return object {mvc, rec, id, masterKey, masterId, master, addRec} | {error, reason}
     */
    public static function resolveDetail($type, $id, $detail)
    {
        $master = aida_utility_RecordAccess::resolve($type, $id);
        if (isset($master->error)) {

            return $master;
        }
        if ($master->id === null) {

            return (object) array('error' => 'A detail row belongs to an existing record: pass its id.', 'reason' => 'missing_record');
        }
        $detailType = (is_array($detail) && is_string($detail['type'] ?? null)) ? trim($detail['type']) : '';
        $rowId = is_array($detail) ? ($detail['id'] ?? null) : null;
        if ($detailType === '' || ($rowId !== null && (!is_numeric($rowId) || (int) $rowId < 1))) {

            return (object) array('error' => 'detail must be {type: the detail class from ' . aida_Commands::name('records.get') . ', id: the row id}; omit id for a new row.', 'reason' => 'invalid_detail');
        }
        $masterMvc = $master->mvc;
        if (!$masterMvc->haveRightFor('single', $master->rec)) {

            return (object) array('error' => "You do not have rights to view {$masterMvc->className} #{$master->id}.", 'reason' => 'no_rights');
        }
        if (!in_array($detailType, self::getDeclaredDetails($masterMvc), true) || !cls::load($detailType, true)) {

            return (object) array('error' => "{$detailType} is not a detail of {$masterMvc->className}. Take it from " . aida_Commands::name('records.get') . '.', 'reason' => 'invalid_detail');
        }
        $Detail = cls::get($detailType);
        $masterKey = $Detail->masterKey ?? null;
        if (!($Detail instanceof core_Detail) || !is_string($masterKey) || $masterKey === '') {

            return (object) array('error' => "{$detailType} cannot be changed here: it is not a detail with a single master key.", 'reason' => 'unsupported_detail');
        }

        $res = (object) array('mvc' => $Detail, 'rec' => null, 'id' => null, 'masterKey' => $masterKey, 'master' => $master, 'masterId' => $master->id,
            'addRec' => (object) array($masterKey => $master->id));
        if ($rowId !== null) {
            $rec = $Detail->fetch((int) $rowId, '*', false);
            if (!is_object($rec) || (int) ($rec->{$masterKey} ?? 0) !== $master->id) {

                return (object) array('error' => "No {$detailType} row {$rowId} in {$masterMvc->className} #{$master->id}.", 'reason' => 'missing_record');
            }
            $res->rec = $rec;
            $res->id = (int) $rec->id;
        }

        return $res;
    }


    /**
     * Преизчислява мастъра на реда веднага, за да го види следващото четене, а не след shutdown
     */
    protected static function flushMaster($target)
    {
        $masterMvc = isset($target->masterKey) ? ($target->master->mvc ?? null) : null;
        if ($masterMvc instanceof core_Master) {
            $masterMvc->flushUpdateQueue($target->masterId);
        }
    }


    /**
     * Класовете на детайлите, декларирани в $details на мастъра
     *
     * @return array
     */
    protected static function getDeclaredDetails($mvc)
    {
        $classes = array();
        foreach (array_values(arr::make($mvc->details ?? null, true)) as $class) {
            if (is_string($class) && trim($class) !== '') {
                $classes[] = trim($class);
            }
        }

        return $classes;
    }


    /**
     * Записът или редът от детайла му, според подаденото detail
     */
    protected static function resolveTarget($type, $id, $detail)
    {
        if ($detail === null || $detail === array()) {

            return aida_utility_RecordAccess::resolve($type, $id);
        }

        return self::resolveDetail($type, $id, $detail);
    }


    /**
     * Описание на записа или реда за съобщенията
     */
    protected static function targetLabel($target)
    {
        $mvc = $target->mvc;
        if (isset($target->masterKey)) {
            $in = $target->master->mvc->className . " #{$target->masterId}";

            return ($target->id === null) ? "a new {$mvc->className} row in {$in}" : "{$mvc->className} #{$target->id} ({$in})";
        }

        return ($target->id === null) ? tr($mvc->singleTitle ?? $mvc->title ?? $mvc->className) : "{$mvc->className} #{$target->id}";
    }


    /**
     * Схемата на формата за добавяне (без id) или редакция на запис
     *
     * @return array
     */
    public static function buildSchema($type, $id = null, $params = array(), $detail = null)
    {
        $target = self::resolveForWrite($type, $id, $detail);
        if (isset($target->error)) {

            return self::refusal($target);
        }
        $mvc = $target->mvc;
        $params = self::normalizeKeylistParams($mvc, (array) $params);

        $sim = self::simulateDocForm($mvc, self::formContext($target), $params);
        if (isset($sim['error'])) {

            return array('type' => $type, 'id' => $id, 'error' => $sim['error'], 'reason' => $sim['reason'] ?? 'unknown') + self::simulationGuidance($sim);
        }
        $form = $sim['form'];
        $parameterErrors = self::collectNonEditableParams($form, $params, $mvc, $target->id === null);
        $fieldsSchema = self::buildTitledFieldsSchema($mvc, $form, $mvc->className, self::contextHandle($mvc, $target->id, $target), $params);

        $result = array(
            'type'               => isset($target->masterKey) ? $target->master->mvc->className : $mvc->className,
            'id'                 => isset($target->masterKey) ? $target->masterId : $target->id,
            'detail'             => isset($target->masterKey) ? array('type' => $mvc->className, 'id' => $target->id) : null,
            'singleTitle'        => tr($mvc->singleTitle ?? $mvc->title ?? ''),
            'action'             => ($target->id === null) ? 'add' : $target->formMode,
            'hasRefreshTriggers' => $fieldsSchema['hasRefreshTriggers'],
            'providedParams'     => array_keys($params),
            'fields'             => $fieldsSchema['fields'],
        );
        if ($target->id !== null) {
            $result['expectedVersion'] = self::editVersion($target->rec);
        } elseif ($states = aida_utility_RecordAccess::state2States($mvc)) {
            // Новият запис е активен, освен ако при записа не се поиска затворен
            $result['state'] = array('default' => 'active', 'options' => array_keys($states));
        }
        if ($parameterErrors) {
            $result['parameterErrors'] = $parameterErrors;
        }

        return $result;
    }


    /**
     * Отказът на resolve() като резултат
     */
    protected static function refusal($target)
    {
        return array_intersect_key((array) $target + array('reason' => 'invalid_record'), array_flip(array('error', 'reason', 'hint', 'hintType')));
    }


    /**
     * Записва нов или променен запис през формата, както act_Manage(): права, валидация, предупреждения, лог
     *
     * @param string|null $state active|closed - състоянието на нов запис с plg_State2; null - по подразбиране
     *
     * @return array type, id, detail, action (add|edit|change), label, state, changed, url | needsConfirmation, warnings | error, reason...
     */
    public static function save($type, $id, $params, $force = false, $expectedVersion = null, $detail = null, $state = null)
    {
        $target = self::resolveForWrite($type, $id, $detail);
        if (isset($target->error)) return self::refusal($target);

        $form = aida_Commands::name('records.getForm');
        $isNew = ($target->id === null);
        if (!$isNew && (!is_string($expectedVersion) || !hash_equals(self::editVersion($target->rec), $expectedVersion))) {

            return self::schemaErr("stale_record: The record changed since {$form}. Request a new schema. Nothing was saved.", 'stale_record');
        }
        if (!countR($params)) {

            return self::schemaErr('params contains no fields to ' . ($isNew ? 'fill' : 'change') . '.', 'no_params');
        }

        $mvc = $target->mvc;
        $states = ($state === null) ? null : aida_utility_RecordAccess::state2States($mvc);
        if ($state !== null && (!$isNew || !isset($states[$state]))) {

            return self::schemaErr("state applies only to a new record whose {$form} lists it, with one of its options. Nothing was saved.", 'invalid_state');
        }
        $label = self::targetLabel($target);
        $params = self::normalizeKeylistParams($mvc, $params);
        $sim = self::simulateDocCreateForm($mvc, self::formContext($target), $params, $force);
        if (isset($sim['error'])) {

            return self::schemaErr($sim['error'], $sim['reason'] ?? 'unknown') + self::simulationGuidance($sim);
        }
        $form = $sim['form'];

        // И при добавяне само видимите полета: непознато име не бива да създаде празен запис
        $parameterErrors = self::collectNonEditableParams($form, $params, $mvc, $isNew);
        if ($parameterErrors) {

            return self::schemaErr(implode(' ', array_column($parameterErrors, 'message')), 'not_writable');
        }

        // Както act_Manage()/act_ChangeFields: правата се проверяват и върху въведения запис
        $isChange = (($target->formMode ?? null) === 'change');
        $rightAction = $isNew ? 'add' : ($isChange ? 'changerec' : 'edit');
        $strayRow = isset($target->masterKey) && (int) ($form->rec->{$target->masterKey} ?? 0) !== $target->masterId;
        if ($strayRow || (!$isNew && (int) ($form->rec->id ?? 0) !== $target->id) || ($isNew && !empty($form->rec->id)) || !$mvc->haveRightFor($rightAction, $form->rec)) {

            return self::schemaErr("you do not have rights to save {$label}.", 'no_rights');
        }

        $problem = self::getSubmitProblem($form, $params, $mvc, $force);
        if ($problem !== null) {

            return $problem;
        }

        try {
            $rec = $form->rec;
            if (!$isNew) {
                $current = $mvc->fetch($rec->id, '*', false);
                if (!$current || !hash_equals($expectedVersion, self::editVersion($current))) {

                    return self::schemaErr('stale_record: The record changed before saving. Request a new schema. Nothing was saved.', 'stale_record');
                }
            }
            // plg_State2 дава активно състояние само на нов запис без състояние
            if ($states !== null) {
                $rec->state = $states[$state];
            }
            if ($isChange) {
                // Нова подверсия и запис в change_Log, както бутона "Промяна"
                aida_utility_ChangeForm::save($mvc, clone $target->rec, $rec, $form->aiChangeLogFields ?? array());
            } else {
                $mvc->save($rec);
            }
            if (empty($rec->id)) {

                return self::schemaErr('the record was not saved.', 'not_saved');
            }
            self::flushMaster($target);
            // Както в act_Manage(): при ред от детайл логът е и в мастъра
            $mvc->logInAct($isNew ? 'Създаден от AI' : ($isChange ? 'Променен от AI' : 'Редактиран от AI'), $rec);
            log_Data::flush();

            $isRow = isset($target->masterKey);
            $res = array(
                'type'   => $isRow ? $target->master->mvc->className : $mvc->className,
                'id'     => $isRow ? $target->masterId : (int) $rec->id,
                'detail' => $isRow ? array('type' => $mvc->className, 'id' => (int) $rec->id) : null,
                'action' => $isNew ? 'add' : ($isChange ? 'change' : 'edit'),
                // При ред от детайл линкът е към мастъра - редът няма собствен изглед
                'url'    => $isRow ? aida_utility_RecordAccess::getSingleUrl($target->master->mvc, $target->masterId) : aida_utility_RecordAccess::getSingleUrl($mvc, $rec->id),
            );
            if ($isNew) {
                $res['state'] = (aida_utility_RecordAccess::state2States($mvc) && is_string($rec->state ?? null)) ? $rec->state : null;

                return $res;
            }
            $fresh = $mvc->fetch($rec->id, '*', false);

            return $res + array('label' => $label,
                'changed' => array_values(self::getChangedFields($mvc, $form, $target->rec, $fresh, ($isChange && !array_key_exists('version', $params)) ? array('version') : array())));
        } catch (Throwable $e) {

            return self::interruptedWrite($e, $mvc, $rec->id ?? $target->id, 'Error saving the record: ', 'saveRecord/save');
        }
    }


    /**
     * Прекъснатият запис: не се знае дали е станал
     *
     * @return array
     */
    protected static function interruptedWrite($e, $mvc, $id, $message, $stage)
    {
        $res = $e instanceof core_exception_Redirect ? aida_utility_CurrentContext::interrupt($e, true)
            : self::schemaErr($message . self::debugExceptionMsg($e, $stage), 'exception');

        return $res + array('outcomeUnknown' => true, 'type' => $mvc->className, 'id' => $id);
    }


    /**
     * Изтрива запис като act_Delete(): права върху записа, лог, delete() с хуковете на модела
     *
     * @return array deleted, label | error, reason...
     */
    public static function delete($type, $id, $expectedVersion = null, $detail = null)
    {
        $target = self::resolveTarget($type, $id ?? 0, $detail);
        if (isset($target->error)) return self::refusal($target);

        $isRow = isset($target->masterKey);
        if ($isRow && $target->id === null) {

            return self::schemaErr('detail.id is required to delete a row.', 'invalid_detail');
        }
        $mvc = $target->mvc;
        $label = self::targetLabel($target);
        if (!$mvc->haveRightFor('delete', $target->rec)) {

            return self::schemaErr("you do not have rights to delete {$label}.", 'no_rights');
        }
        // Редът се трие по id от прочетения запис: версията му е по желание (от схемата за редакция)
        if (!($isRow && $expectedVersion === null) && (!is_string($expectedVersion) || !hash_equals(self::editVersion($target->rec), $expectedVersion))) {

            return self::schemaErr('stale_record: The record changed since ' . aida_Commands::name('records.get') . '. Read it again. Nothing was deleted.', 'stale_record');
        }

        try {
            $mvc->logInAct('Изтриване от AI', $target->id);
            $mvc->delete($target->id);
            self::flushMaster($target);
            log_Data::flush();
        } catch (Throwable $e) {

            return self::interruptedWrite($e, $mvc, $target->id, 'Error deleting the record: ', 'deleteRecord');
        }

        return array('deleted' => !$mvc->fetch($target->id, '*', false), 'label' => $label);
    }


    /**
     * Наново симулира формата от токена за опции с проверка на правата
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    public static function simulateForToken($contextHandle, $params)
    {
        // record:<клас>:<id|new> или record:<мастър>:<id>:<детайл>:<ред|new>
        $parts = explode(':', substr((string) $contextHandle, strlen(self::RECORD_CONTEXT_PREFIX)));
        $id = (($parts[1] ?? 'new') === 'new') ? null : (int) $parts[1];
        $detail = isset($parts[2]) ? array('type' => $parts[2], 'id' => (($parts[3] ?? 'new') === 'new') ? null : (int) $parts[3]) : null;
        $target = self::resolveForWrite($parts[0] ?? '', $id, $detail);
        if (isset($target->error)) {

            return self::refusal($target);
        }
        $sim = self::simulateDocForm($target->mvc, self::formContext($target), (array) $params);
        if (isset($target->masterKey) && !isset($sim['error'])) {
            $sim['masterMvc'] = $target->master->mvc;
            $sim['masterId'] = $target->masterId;
        }

        return $sim;
    }


    /**
     * Записът (или редът от детайла му) и правото да се добавя (без id) или редактира
     */
    protected static function resolveForWrite($type, $id, $detail = null)
    {
        $target = self::resolveTarget($type, $id, $detail);
        if (isset($target->error)) {

            return $target;
        }
        if ($target->id !== null) {
            $target->formMode = aida_utility_RecordAccess::getEditMode($target->mvc, $target->rec);
        }
        // Нов ред се проверява с мастъра в записа - както формата на детайла
        if (($target->id === null) ? !$target->mvc->haveRightFor('add', $target->addRec ?? null) : ($target->formMode === null)) {
            $what = ($target->id === null) ? 'add ' . $target->mvc->className . (isset($target->masterKey) ? ' rows' : ' records') : "edit {$target->mvc->className} #{$target->id}";

            return (object) array('error' => "You do not have rights to {$what}.", 'reason' => 'no_rights');
        }

        return $target;
    }


    /**
     * Контекст на симулираната форма: редакция по id, нов ред на детайл с ключа към мастъра
     * или нов запис без контекст
     */
    protected static function formContext($target)
    {
        if ($target->id === null) {

            return isset($target->masterKey) ? (object) array('inject' => array($target->masterKey => $target->masterId)) : new stdClass();
        }

        return (object) array('recId' => $target->id, 'formMode' => $target->formMode ?? 'edit', 'submitCmd' => 'save');
    }


    /**
     * Контекстът в токените за опции на полетата: записът или реда от детайла му ($target)
     */
    protected static function contextHandle($mvc, $id, $target = null)
    {
        $row = ($id === null ? 'new' : (int) $id);
        if (isset($target->masterKey)) {

            return self::RECORD_CONTEXT_PREFIX . $target->master->mvc->className . ':' . $target->masterId . ':' . $mvc->className . ':' . $row;
        }

        return self::RECORD_CONTEXT_PREFIX . $mvc->className . ':' . $row;
    }
}
