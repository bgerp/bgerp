<?php


/**
 * Запис на редовете на документ през родните им форми: добавяне, редакция и изтриване с правата на текущия потребител.
 * Ред на Заявка се променя като в чернова (виж aida_utility_PendingEdit).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_RowEdit extends aida_utility_DocumentRows
{
    /** Deferred master/thread updates for an existing draft's product import. */
    protected static $detailBatches = array();


    /**
     * Симулира формата на бутона "Създаване": нов нестандартен артикул и редът му
     *
     * Без $save само подготвя формата за проверка; със $save записва артикула и реда,
     * докато Request е този на формата, както екшънът на плъгина.
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     * @param array       $params
     * @param bool        $force
     * @param bool        $save
     *
     * @return array ['form' => core_Form, 'dRec' => stdClass|null] | ['error' => ..., 'reason' => ...]
     */
    protected static function simulateCreateProductForm($Detail, $masterId, $params, $force = false, $save = false)
    {
        $contextInject = self::detailMasterFields($Detail, $masterId);
        $modes = array(self::AI_TOOL_DOC_FORM_MODE => true);

        // PASS 1: дефолтите и преподготовката по драйвера, както в схемата
        $initial = self::simulateManagedForm($Detail, $contextInject, $params, $modes, self::createProductPrepareCb($masterId));
        if (isset($initial['error'])) {
            return $initial;
        }

        $saveValues = self::collectFormValuesForResubmit($initial['form']);
        foreach ((array) $params as $pName => $pVal) {
            $saveValues[$pName] = $pVal;
        }

        $backupVars = Request::$vars;
        $backupRequestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $modeStackDepth = countR(Mode::$stack);

        try {
            self::resetRequest();
            $_SERVER['REQUEST_METHOD'] = 'POST';
            Mode::push('stopRenderOrigin', true);
            Mode::push(self::AI_TOOL_DOC_FORM_MODE, true);

            // PASS 2: събмит; при force=true се игнорират предупрежденията (МКП и др.)
            foreach ($saveValues as $k => $v) {
                Request::push(array($k => $v ?? ''));
            }
            Request::push($contextInject + array('Cmd' => 'save', 'Ignore' => $force ? 1 : '', 'Act' => 'CreateProduct'));

            self::restoreTypes($Detail);
            $masterRec = $Detail->Master->fetch($masterId);
            expect(is_object($masterRec));
            $state = cat_plg_CreateProductFromDocument::prepareCreateProductForm($Detail, $masterRec);
            $form = $state->form;

            $dRec = null;
            if ($save && $form->isSubmitted()) {
                $dRec = cat_plg_CreateProductFromDocument::saveCreateProductForm($Detail, $state);
            }

            return array('form' => $form, 'dRec' => $dRec);
        } catch (core_exception_Expect $e) {
            return array('error' => self::debugExceptionMsg($e, 'simulateCreateProductForm'), 'reason' => 'expect_exception');
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return array('error' => self::debugExceptionMsg($e, 'simulateCreateProductForm/Throwable'), 'reason' => 'exception');
        } finally {
            while (countR(Mode::$stack) > $modeStackDepth) Mode::pop();
            Request::$vars = $backupVars;
            if ($backupRequestMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $backupRequestMethod;
            }
        }
    }


    /**
     * Подготвя edit-форма като submit за създаване на детайл, без да я записва.
     * Следва същата двупасова логика като simulateDocCreateForm(), но вместо
     * threadId/folderId инжектира masterKey => masterId.
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     * @param array       $params
     * @param bool        $force
     * @param array       $recProps - служебни свойства на записа преди проверките (напр. _moq)
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    protected static function simulateDetailCreateForm($Detail, $masterId, $params = array(), $force = false, $Master = null, $recProps = array())
    {
        $backupVars = Request::$vars;
        $backupRequestMethod = $_SERVER['REQUEST_METHOD'] ?? null;

        $_SERVER['REQUEST_METHOD'] = 'POST';

        // Изчистваме Request по същата причина като в simulateDocCreateForm —
        // URL параметрите на викащия екшън не трябва да са видими по време на симулацията.
        self::resetRequest();

        $modeStackDepth = count(Mode::$stack);
        Mode::push('stopRenderOrigin', true);
        Mode::push(self::AI_TOOL_DOC_FORM_MODE, true);

        $params = self::resolveKeyTitleParams($Detail, $params);

        try {
            // PASS 1: чиста подготовка на формата, за да се материализират дефолтите.
            $prepInjectVars = self::detailMasterFields($Detail, $masterId, $Master);
            $prepInjectVars += (array) $params;

            foreach ($prepInjectVars as $k => $v) {
                if ($v === null) {
                    continue;
                }
                Request::push(array($k => $v));
            }

            $prepData = new stdClass();
            $prepData->action = 'manage';
            Request::push(array('Act' => 'manage'));
            // Чисти типове като при документите: грешка от предишно извикване в процеса не остава
            self::restoreTypes($Detail);
            $Detail->prepareEditForm($prepData);

            if (!is_object($prepData->form ?? null)) {
                return array('error' => 'The form was not created', 'reason' => 'no_form');
            }

            $prepForm = $prepData->form;

            // Аналогично на simulateDocCreateForm(): динамично добавени полета
            // (напр. от ембеднат driver) се виждат едва в $prepForm->fields.
            $params = self::normalizeKeylistParams($Detail, $params, $prepForm);

            self::inputFormWithChoiceDefaults($prepForm);

            // ВАЖНО: при детайлите част от hidden/silent задължителните полета
            // се появяват/попълват като default чак в AfterInputEditForm(), след
            // като е подаден refresh-тригерът (напр. productId -> packagingId).
            // Ако не извикаме събитието и в първия pass, collectFormValuesForResubmit()
            // няма да види тези стойности и вторият save pass ще върне грешка от
            // типа "Непопълнено задължително поле 'Мярка'".
            $Detail->invoke('AfterInputEditForm', array($prepForm));

            self::resetRequest();
            $_SERVER['REQUEST_METHOD'] = 'POST';

            $defaultsFromForm = self::collectFormValuesForResubmit($prepForm);
            $saveValues = $defaultsFromForm;
            foreach ((array) $params as $pName => $pVal) {
                $saveValues[$pName] = $pVal;
            }

            // PASS 2: същински save pass.
            $injectVars = self::detailMasterFields($Detail, $masterId, $Master) + array('Cmd' => 'save');

            // core_Form и детайлите проверяват Request::get('Ignore') за
            // игнорируеми предупреждения (напр. МКП/MOQ). При force=true
            // симулираме натискане на стандартното "Игнорирай и запиши";
            // иначе го зануляваме, за да не изтече от амбиентната заявка.
            $injectVars['Ignore'] = $force ? 1 : '';

            foreach ($saveValues as $k => $v) {
                if ($v === null) {
                    $v = '';
                }
                Request::push(array($k => $v));
            }
            foreach ($injectVars as $k => $v) {
                if ($v === null) {
                    continue;
                }
                Request::push(array($k => $v));
            }

            $data = new stdClass();
            $data->action = 'manage';

            Request::push(array('Act' => 'manage'));
            self::restoreTypes($Detail);
            $Detail->prepareEditForm($data);
            if (!is_object($data->form ?? null)) {
                return array('error' => 'The form was not created', 'reason' => 'no_form');
            }

            $form = $data->form;

            $fieldsH = $Detail->selectFields("#input == 'hidden'");
            if (self::hasHardFormErrors($form, array_keys((array) $fieldsH))) {
                $hiddenErrors = implode(' ', self::collectFormMessages($form, 'error'));
                if (!strlen($hiddenErrors)) {
                    $hiddenErrors = 'There are errors in the silent/hidden fields of the form';
                }

                return array(
                    'error'  => $hiddenErrors,
                    'reason' => 'hidden_field_errors',
                );
            }

            self::inputFormWithChoiceDefaults($form);
            $rec = &$form->rec;
            // Служебни свойства извън полетата (напр. _moq), както ги задават плъгините на bgERP
            foreach ((array) $recProps as $prop => $value) {
                if (is_object($rec)) $rec->{$prop} = $value;
            }

            if ($rec && self::isAiFormSubmitted($form)) {
                $fields = null;
                if (method_exists($Detail, 'isUnique') && !$Detail->isUnique($rec, $fields)) {
                    $form->setError($fields, 'A record with the same data already exists');
                }
            }

            $Detail->invoke('AfterInputEditForm', array($form));

            return array('form' => $form);
        } catch (core_exception_Expect $e) {
            return array('error' => self::debugExceptionMsg($e, 'simulateDetailCreateForm'), 'reason' => 'expect_exception');

        } catch (Error $e) {
            return array('error' => self::debugExceptionMsg($e, 'simulateDetailCreateForm/Error'), 'reason' => 'internal_error');
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return array('error' => self::debugExceptionMsg($e, 'simulateDetailCreateForm/Throwable'), 'reason' => 'exception');
        } finally {
            while (count(Mode::$stack) > $modeStackDepth) Mode::pop();
            Request::$vars = $backupVars;
            if ($backupRequestMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $backupRequestMethod;
            }
        }
    }


    /**
     * Добавя ред към документ през формата от getDocDetailCreateSchema()
     *
     * @param string $docHandle   хендлър на мастър документа
     * @param string $detailType  PHP клас на детайла
     * @param array  $params      стойности на полетата + variant params
     * @param bool   $force       true = игнорира предупрежденията
     * @param string|null $batch  нормализирана партида, която да се разпише на реда
     * @param array  $recProps    служебни свойства на записа във формата, напр. _moq от листа
     *
     * @param array|null $writeReceipt status: not_saved, uncertain или saved (с id и batch)
     *
     * @return array docHandle, detailType, detailId и productId на нов артикул; needsConfirmation и warnings; или error и reason
     */
    public static function addRow($docHandle, $detailType, $params, $force = false, &$writeReceipt = null, $batch = null, $recProps = array())
    {
        $writeReceipt = array('status' => 'not_saved');
        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {
            return self::refuse($resolved->error, $resolved->reason ?? 'missing_document');
        }

        // Ред на Заявка се добавя като в чернова (@see aida_utility_PendingEdit)
        return aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($docHandle, $detailType, $params, $force, &$writeReceipt, $batch, $recProps) {

            return self::saveNewRow($docHandle, $detailType, $params, $force, $writeReceipt, $batch, $recProps);
        }, self::refuse(aida_utility_PendingEdit::BUSY_TEXT, 'busy'));
    }


    /**
     * addRow() след отварянето на Заявката
     */
    protected static function saveNewRow($docHandle, $detailType, $params, $force = false, &$writeReceipt = null, $batch = null, $recProps = array())
    {
        // Distinguish validation failure from a save whose outcome requires inspection.
        $writeReceipt = array('status' => 'not_saved');
        $docHandle  = trim((string) $docHandle);
        $detailType = trim((string) $detailType);
        $params     = is_array($params) ? $params : array();
        $force      = (bool) $force;

        if (!strlen($docHandle)) {
            return self::refuse('missing parameter "docHandle".', 'invalid_params');
        }
        if (!strlen($detailType)) {
            return self::refuse('missing parameter "detailType".', 'invalid_params');
        }

        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {
            return self::refuse($resolved->error, $resolved->reason ?? 'missing_document');
        }

        $masterId = $resolved->masterId;
        $masterHandle = (strpos($docHandle, '#') === 0) ? $docHandle : ('#' . $docHandle);

        $allowed = self::getDocDetailTypes($docHandle);
        if (isset($allowed['error'])) {
            return self::refuse($allowed['error'], $allowed['reason'] ?? 'missing_document');
        }
        if (!isset($allowed[$detailType])) {
            return self::refuse("detail '{$detailType}' cannot be added to this document.", 'detail_not_allowed');
        }
        $variants = $allowed[$detailType]['variants'] ?? array();
        $variantRes = self::completeVariantParams($variants, $params, $detailType);
        if (isset($variantRes['error'])) {
            return self::refuse($variantRes['error'] . '.', $variantRes['reason'] ?? 'variant_required');
        }
        $params = $variantRes['params'];
        $createProduct = (($params[self::CREATE_PRODUCT_PARAM] ?? null) === 'yes');
        unset($params[self::CREATE_PRODUCT_PARAM]);
        if ($createProduct && isset($batch) && $batch !== '') {
            return self::refuse('a new product has no batches: create the row without batch.', 'invalid_params');
        }

        if (!cls::load($detailType, true)) {
            return self::refuse("unknown detail class: {$detailType}.", 'invalid_detail_type');
        }

        $Detail = cls::get($detailType);
        if (!($Detail instanceof core_Detail) || empty($Detail->masterKey)) {
            return self::refuse("class {$detailType} is not a detail or is missing masterKey.", 'invalid_detail_type');
        }
        if (!is_string($Detail->masterKey) || !strlen($Detail->masterKey)) {
            return self::refuse("class {$detailType} has a composite masterKey - unsupported.", 'invalid_detail_type');
        }

        $params = self::normalizeKeylistParams($Detail, $params);

        if ($createProduct) {
            $sim = self::simulateCreateProductForm($Detail, $masterId, $params, $force);
        } else {
            $sim = self::simulateDetailCreateForm($Detail, $masterId, $params, $force, $resolved->mvc, $recProps);
        }
        if (isset($sim['error'])) {
            $variantHint = self::missingVariantHint($variants, $params);
            return self::refuse($variantHint !== '' ? "{$variantHint}. Without one the form failed: {$sim['error']}" : $sim['error'], $sim['reason'] ?? 'unknown');
        }

        $form = $sim['form'];

        $reason = null;
        $canCreate = $createProduct ? self::canCreateProductInDetail($Detail, $masterId) : self::schemaCanCreate($Detail, $form->rec, $reason);
        if (!$canCreate) {
            $msg = 'you do not have rights to create this detail for the given document.';
            if ($reason) {
                $msg .= " Reason: {$reason}.";
                if ($reasonDetail = self::schemaNoRightsDetail($Detail, $form->rec, $reason)) {
                    $msg .= " Cause: {$reasonDetail}";
                }
            }

            return self::refuse($msg, 'no_rights');
        }

        $problem = self::getSubmitProblem($form, $params, $Detail, $force);
        if ($problem !== null) {
            return $problem;
        }

        try {
            $rec = $form->rec;
            $writeReceipt = array('status' => 'uncertain');
            $batchKey = get_class($resolved->mvc) . ':' . (int) $masterId;
            if (isset(self::$detailBatches[$batchKey])) {
                self::$detailBatches[$batchKey] = true;
            }
            $withBatch = isset($batch) && $batch !== '' && core_Packs::isInstalled('batch');
            // Изрично зададената партида заменя автоматичното разпределяне
            if ($withBatch) {
                $rec->autoAllocate = false;
                $rec->_clonedWithBatches = true;
            }
            if ($createProduct) {
                $saved = self::simulateCreateProductForm($Detail, $masterId, $params, $force, true);
                if (isset($saved['error'])) {
                    $writeReceipt = array('status' => 'not_saved');

                    return self::refuse($saved['error'], $saved['reason'] ?? 'unknown');
                }
                if (!is_object($saved['dRec'] ?? null)) {
                    $writeReceipt = array('status' => 'not_saved');
                    $problems = self::collectFormMessages($saved['form'], 'error');
                    if (!countR($problems) && countR($warnings = self::collectFormMessages($saved['form'], 'warning'))) {

                        // Предупреждение от самия запис (напр. същият артикул вече е на ред)
                        return array('needsConfirmation' => true, 'warnings' => self::cleanMessagesText($warnings));
                    }

                    return self::refuse(countR($problems) ? self::cleanMessagesText($problems) : 'the product and its row were not saved.', 'invalid_values');
                }
                $rec = $saved['dRec'];
                $id = $rec->id ?? null;
            } else {
                $id = $Detail->save($rec);
            }
            if (!empty($id) || !empty($rec->id)) $writeReceipt = array('status' => 'saved', 'id' => (int) ($id ?: $rec->id));
            if ($withBatch && !empty($writeReceipt['id'])) {
                $quantity = $Detail->fetchField($writeReceipt['id'], 'quantity', false);
                batch_BatchesInDocuments::saveBatches($Detail, $writeReceipt['id'], array($batch => $quantity), true);
                $writeReceipt['batch'] = $batch;
            }
            self::flushMasterUpdate($resolved->mvc, $masterId);
            if (!empty($id)) {
                $rec->id = $id;
            } elseif (!empty($rec->id)) {
                $id = $rec->id;
            }

            if (empty($id)) {
                return self::refuse('the detail was not saved.', 'not_saved');
            }

            $writeReceipt = array('status' => 'saved', 'id' => (int) $id) + ($withBatch ? array('batch' => $batch) : array());
            $freshRec = $Detail->fetch($id);
            if (is_object($freshRec)) {
                $rec = $freshRec;
            }

            $resolved->mvc->logWrite('Създаден детайл от AI', $masterId);

            $masterRec = $resolved->doc->fetch();
            if (!isset(self::$detailBatches[$batchKey]) && !empty($masterRec->threadId)) {
                doc_Threads::doUpdateThread($masterRec->threadId);
            }
            if (!isset(self::$detailBatches[$batchKey])) log_Data::flush();

            return array('docHandle' => $masterHandle, 'detailType' => $detailType, 'detailId' => (int) $id,
                'productId' => ($createProduct && !empty($rec->productId)) ? (int) $rec->productId : null);
        } catch (core_exception_Redirect $e) {
            if (!empty($rec->id) && empty($writeReceipt['id'])) $writeReceipt = array('status' => 'saved', 'id' => (int) $rec->id);

            return aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true, 'writeReceipt' => $writeReceipt);
        } catch (Throwable $e) {
            return self::refuse(self::debugExceptionMsg($e, 'addRow/save'), 'save_failed') + array('outcomeUnknown' => true, 'writeReceipt' => $writeReceipt);
        }
    }


    /**
     * Резултатът от добавянето на ред като изречение
     *
     * @param array  $res   от addRow()
     * @param string $retry как да се повтори заявката при предупреждение
     *
     * @return string
     */
    public static function getAddMessage($res, $retry)
    {
        if (!empty($res['needsConfirmation'])) {
            $text = "Warning: {$res['warnings']} If you want the detail to be created despite the warning, {$retry} with force=true. The detail was not saved.";
        } elseif (isset($res['error'])) {
            $text = (($res['reason'] ?? null) === 'save_failed' ? 'Error saving the detail: ' : 'Error: ') . preg_replace('/^Error:\s*/i', '', trim($res['error']));
        } else {
            $text = "Detail {$res['detailType']} was created for {$res['docHandle']} with id {$res['detailId']}."
                . (empty($res['productId']) ? '' : " Its product is #Art{$res['productId']}.");
        }

        return aida_utility_Text::clean(tr($text));
    }


    /**
     * Изтрива детайл ред от документ.
     *
     * Проверява:
     *   - мастър документът съществува и потребителят има достъп до него
     *   - детайл класът е сред позволените за документа
     *   - редът с $detailId съществува и принадлежи на мастъра
     *   - потребителят има права за изтриване ('delete') върху реда
     *
     * @param string $docHandle   хендлър на мастър документа (напр. #Sal1200)
     * @param string $detailType  PHP клас на детайла (напр. sales_SalesDetails)
     * @param int    $detailId    id на детайл реда
     *
     * @return array docHandle, detailType, detailId, outcome (deleted или withdrawn) или error и reason
     */
    public static function deleteRow($docHandle, $detailType, $detailId)
    {
        $docHandle  = trim((string) $docHandle);
        $detailType = trim((string) $detailType);
        $detailId   = self::deletionRowId($detailId);

        if (!strlen($docHandle)) {
            return self::refuse('missing parameter "docHandle".', 'invalid_params');
        }
        if (!strlen($detailType)) {
            return self::refuse('missing parameter "detailType".', 'invalid_params');
        }
        if ($detailId <= 0) {
            return self::refuse('invalid "detailId" — a positive integer is expected.', 'invalid_params');
        }

        $row = self::resolveDocDetailRow($docHandle, $detailType, $detailId);
        if (isset($row->error)) {
            return self::refuse($row->error, $row->reason ?? 'missing_row');
        }
        $resolved = $row->resolved;

        // Ред на Заявка се трие като в чернова (@see aida_utility_PendingEdit)
        return aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($row, $resolved) {
            return self::removeRow($row, aida_utility_PendingEdit::isTemporarilyOpen($resolved->mvc, $resolved->masterId));
        }, self::refuse(aida_utility_PendingEdit::BUSY_TEXT, 'busy'));
    }


    /**
     * Изтрива няколко реда на един документ: Заявката се отваря и документът се преизчислява веднъж
     *
     * @param string $docHandle
     * @param string $detailType
     * @param array  $detailIds
     *
     * @return array counts (deleted, withdrawn) и rows - по ред като от deleteRow(); или error и reason, без нито едно изтриване
     */
    public static function deleteRows($docHandle, $detailType, $detailIds)
    {
        $ids = array();
        foreach ((array) $detailIds as $value) {
            $id = self::deletionRowId($value);
            if (!$id) {
                return self::refuse('invalid "detailIds" - positive integers are expected.', 'invalid_params');
            }
            $ids[$id] = $id;
        }
        if (!$ids) {
            return self::refuse('missing parameter "detailIds".', 'invalid_params');
        }

        // Всички редове се проверяват преди първото изтриване
        $rows = array();
        foreach ($ids as $id) {
            $row = self::resolveDocDetailRow($docHandle, $detailType, $id);
            if (isset($row->error)) {
                return self::refuse($row->error . ' Nothing was deleted.', $row->reason ?? 'missing_row');
            }
            $rows[$id] = $row;
        }
        $resolved = reset($rows)->resolved;

        return aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($rows, $resolved) {
            $wasRequest = aida_utility_PendingEdit::isTemporarilyOpen($resolved->mvc, $resolved->masterId);
            if ($wasRequest && count($rows) > 1) {
                $error = self::requestDeletionError(reset($rows), array_keys($rows));
                if ($error !== null) return self::refuse($error . ' Nothing was deleted.', 'last_row');
            }

            return self::withDetailBatch($resolved->mvc, $resolved->masterId, function () use ($rows, $wasRequest) {
                $results = array();
                $counts = array('deleted' => 0, 'withdrawn' => 0);
                foreach ($rows as $row) {
                    $results[] = $res = self::removeRow($row, $wasRequest) + array('detailId' => $row->detailId);
                    if (isset($res['outcome'])) $counts[$res['outcome']]++;
                }

                return array('counts' => $counts, 'rows' => $results);
            });
        }, self::refuse(aida_utility_PendingEdit::BUSY_TEXT, 'busy'));
    }


    /** Проверява дали след изтриване на избраните редове в Заявката ще остане основен ред. */
    protected static function requestDeletionError($row, $ids)
    {
        $resolved = $row->resolved;
        if ($row->detailType !== trim((string) ($resolved->mvc->mainDetail ?? ''))) return null;

        $query = $row->Detail->getQuery();
        foreach (self::detailMasterFields($row->Detail, $resolved->masterId, $resolved->mvc) as $field => $value) {
            $query->where(array("#{$field} = [#1#]", $value));
        }
        $query->notIn('id', $ids);
        $query->show('id');
        $query->limit(1);
        if ($query->fetch()) return null;

        return "{$row->masterHandle} is a request (Заявка) and must keep at least one row. Change the selection or ask the user to return the request to draft.";
    }


    /**
     * deleteRow() след отварянето на Заявката
     *
     * @param object $row        от resolveDocDetailRow()
     * @param bool   $wasRequest документът е Заявка, отворена за промяната
     *
     * @return array виж deleteRow()
     */
    protected static function removeRow($row, $wasRequest)
    {
        $resolved = $row->resolved;
        $Detail = $row->Detail;
        $rec = $row->rec;
        $detailId = $row->detailId;
        $detailType = $row->detailType;
        $masterId = $resolved->masterId;
        $masterHandle = $row->masterHandle;

        // 6) Права за изтриване. Ред, който моделът не трие, а оттегля (напр. прогрес на операция),
        //    се оттегля като с бутона в интерфейса - иначе грешен ред не може да се поправи.
        $reject = !$Detail->haveRightFor('delete', $rec) && $Detail->hasPlugin('plg_Rejected') && ($rec->state ?? null) !== 'rejected'
            && $Detail->haveRightFor('reject', $rec);
        if (!$reject && !$Detail->haveRightFor('delete', $rec)) {
            if ($Detail->hasPlugin('plg_Rejected') && ($rec->state ?? null) === 'rejected') {

                return self::refuse("row {$detailId} of {$detailType} is already rejected (withdrawn).", 'already_withdrawn');
            }

            // Кой може, за да не остане само „нямам права“ (напр. ред на чужда разписка)
            $masterRec = $resolved->mvc->fetch($masterId);
            $creator = !empty($masterRec->createdBy) && $masterRec->createdBy > 0 ? (string) core_Users::fetchField($masterRec->createdBy, 'nick') : '';
            $who = $creator !== '' ? "the document's creator ({$creator}) or a user with more rights" : 'a user with more rights';

            return self::refuse("you do not have rights to delete row {$detailId} from {$detailType}.", 'no_rights') + array('whoCan' => $who);
        }

        // Заявка без редове не става: в UI тя се изпразва само като чернова
        if ($wasRequest) {
            $error = self::requestDeletionError($row, array($detailId));
            if ($error !== null) return self::refuse($error, 'last_row');
        }

        // 7) Изтриване или оттегляне
        try {
            $changed = $reject ? $Detail->reject($rec) : $Detail->delete($detailId);
            if (!$changed) {
                $operation = $reject ? 'withdrawal' : 'deletion';

                return self::refuse("{$detailType} did not confirm {$operation} of row {$detailId} from {$masterHandle}.", 'not_confirmed');
            }
            self::flushMasterUpdate($resolved->mvc, $masterId);
            $resolved->mvc->logWrite($reject ? 'Оттеглен детайл от AI' : 'Изтрит детайл от AI', $masterId);

            // В партида нишката и логът се обновяват веднъж накрая (@see withDetailBatch)
            if (!isset(self::$detailBatches[get_class($resolved->mvc) . ':' . (int) $masterId])) {
                $masterRec = $resolved->doc->fetch();
                if (!empty($masterRec->threadId)) {
                    doc_Threads::doUpdateThread($masterRec->threadId);
                }
                log_Data::flush();
            }

            return array('docHandle' => $masterHandle, 'detailType' => $detailType, 'detailId' => $detailId, 'outcome' => $reject ? 'withdrawn' : 'deleted');
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return self::refuse('error while deleting: ' . self::debugExceptionMsg($e, 'deleteRow/delete'), 'save_failed') + array('outcomeUnknown' => true);
        }
    }


    /**
     * Записва промени в няколко реда на един документ: Заявката се отваря и документът се
     * преизчислява веднъж. Версиите се проверяват заедно преди първия запис и после за всеки ред.
     *
     * @param string $docHandle
     * @param string $detailType
     * @param array  $changes     [['detailId' => int, 'params' => array, 'expectedVersion' => string]]
     * @param bool   $force
     *
     * @return array rows - по ред като от editRow(); или error и reason, без нито един запис
     */
    public static function editRows($docHandle, $detailType, $changes, $force = false)
    {
        $rows = array();
        $resolved = null;
        foreach ($changes as $change) {
            $change = is_object($change) ? (array) $change : $change;
            $id = is_array($change) ? self::deletionRowId($change['detailId'] ?? null) : 0;
            if (!$id || isset($rows[$id])) {
                return self::refuse('each item of "rows" needs its own detailId. Nothing was saved.', 'invalid_params');
            }
            $params = $change['params'] ?? null;
            $params = is_object($params) ? (array) $params : $params;
            if (!is_array($params) || !$params) {
                return self::refuse("row {$id} has no params to change. Nothing was saved.", 'invalid_params');
            }
            $row = self::resolveDocDetailRow($docHandle, $detailType, $id);
            if (isset($row->error)) {
                return self::refuse($row->error . ' Nothing was saved.', $row->reason ?? 'missing_row');
            }
            $version = $change['expectedVersion'] ?? null;
            $expectedVersion = self::editVersion($row->rec ?? null);
            // 12 знака имаха кодовете на редовете в по-старите сесии
            if (!aida_utility_ShortCode::matches($expectedVersion, $version, 12)) {
                return self::refuse("stale_row: Row {$id} changed since " . aida_Commands::name('documents.getRowEditForm') . '. Request a new schema. Nothing was saved.', 'stale_row');
            }
            $resolved = $row->resolved;
            $rows[$id] = array($params, $expectedVersion);
        }
        if (!$rows) {
            return self::refuse('missing parameter "rows".', 'invalid_params');
        }

        return aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($rows, $resolved, $docHandle, $detailType, $force) {

            return self::withDetailBatch($resolved->mvc, $resolved->masterId, function () use ($rows, $docHandle, $detailType, $force) {
                $results = array();
                foreach ($rows as $id => list($params, $expectedVersion)) {
                    try {
                        // При повторното четене сравняваме с версията от началната проверка.
                        $row = self::resolveDocDetailRow($docHandle, $detailType, $id);
                        if (isset($row->error)) {
                            $res = self::refuse($row->error, $row->reason ?? 'missing_row');
                        } elseif (!aida_utility_ShortCode::matches(self::editVersion($row->rec ?? null), $expectedVersion)) {
                            $res = self::refuse('stale_row: This row changed during the batch and was not saved. Request a new schema for this row.', 'stale_row');
                        } else {
                            $res = self::saveRowEdit($row, $params, (bool) $force, $expectedVersion);
                        }
                    } catch (core_exception_Redirect $e) {
                        $res = aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true);
                    } catch (Throwable $e) {
                        $res = self::refuse(self::debugExceptionMsg($e, 'editRows'), 'failed') + array('outcomeUnknown' => true);
                    }
                    $results[] = $res + array('detailId' => $id);
                }

                return array('rows' => $results);
            });
        }, self::refuse(aida_utility_PendingEdit::BUSY_TEXT, 'busy'));
    }


    /**
     * Записва промени в ред от документ през формата му, както act_Manage() на детайла:
     * права, валидация, предупреждения, партидите и мастърът се обновяват от хуковете
     *
     * @param string      $docHandle
     * @param string      $detailType
     * @param int         $detailId
     * @param array       $params          само променените полета
     * @param bool        $force           записва въпреки предупрежденията
     * @param string|null $expectedVersion от getDocDetailEditSchema()
     * @param string|null $replaceWith     заместител от "Заместване" на реда вместо $params
     * @param string|null $generic         генеричният на заместителя, само при няколко
     *
     * @return array docHandle, detailType, detailId, changed и batchProblem; при заместване виж aida_utility_ReplaceProducts;
     *               needsConfirmation и warnings; или error и reason
     */
    public static function editRow($docHandle, $detailType, $detailId, $params, $force = false, $expectedVersion = null, $replaceWith = null, $generic = null)
    {
        $params = is_array($params) ? $params : array();
        $row = self::resolveDocDetailRow($docHandle, $detailType, $detailId);
        if (isset($row->error)) {
            return self::refuse($row->error, $row->reason ?? 'missing_row');
        }
        if (!aida_utility_ShortCode::matches(self::editVersion($row->rec), $expectedVersion)) {
            return self::refuse('stale_row: The row changed since ' . aida_Commands::name('documents.getRowEditForm') . '. Request a new schema. Nothing was saved.', 'stale_row');
        }
        $resolved = $row->resolved;
        if (!empty($replaceWith)) {
            if (countR($params)) {
                return self::refuse('replaceWith replaces the product only: send params in a separate ' . aida_Commands::name('documents.editRow') . ' call. Nothing was saved.', 'invalid_params');
            }

            return aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($row, $replaceWith, $generic, $force) {

                return aida_utility_ReplaceProducts::replace($row->Detail, $row->rec, $replaceWith, $generic, (bool) $force, $row->resolved);
            }, self::refuse(aida_utility_PendingEdit::BUSY_TEXT, 'busy'));
        }
        if (!countR($params)) {
            return self::refuse('params contains no fields to change.', 'invalid_params');
        }

        // Ред на Заявка се редактира като в чернова (@see aida_utility_PendingEdit)
        return aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($row, $params, $force, $expectedVersion) {

            return self::saveRowEdit($row, $params, (bool) $force, $expectedVersion);
        }, self::refuse(aida_utility_PendingEdit::BUSY_TEXT, 'busy'));
    }


    /**
     * editRow() след отварянето на Заявката
     *
     * @return array виж editRow()
     */
    protected static function saveRowEdit($row, $params, $force, $expectedVersion)
    {
        $Detail = $row->Detail;
        $masterId = (int) $row->resolved->masterId;
        $about = array('docHandle' => $row->masterHandle, 'detailType' => $row->detailType, 'detailId' => (int) $row->detailId);
        if (!$Detail->haveRightFor('edit', $row->rec)) {
            return self::refuse("you do not have rights to edit row {$row->detailId} of {$row->masterHandle}.", 'no_rights');
        }

        $params = self::normalizeKeylistParams($Detail, $params);
        $sim = self::simulateDocCreateForm($Detail, self::detailEditContext($row), $params, $force);
        if (isset($sim['error'])) {
            return self::refuse($sim['error'], $sim['reason'] ?? 'unknown');
        }
        $form = $sim['form'];
        $parameterErrors = self::collectNonEditableParams($form, $params, $Detail);
        if ($parameterErrors) {
            return self::refuse(implode(' ', array_column($parameterErrors, 'message')), 'invalid_params');
        }

        // Както act_Manage(): правата се проверяват и върху въведения запис
        $masterKey = $Detail->masterKey;
        if ((int) ($form->rec->id ?? 0) !== (int) $row->detailId || (int) ($form->rec->{$masterKey} ?? 0) !== $masterId
            || !$Detail->haveRightFor('edit', $form->rec)) {
            return self::refuse("you do not have rights to save these changes to row {$row->detailId} of {$row->masterHandle}.", 'no_rights');
        }

        $problem = self::getSubmitProblem($form, $params, $Detail, $force);
        if ($problem !== null) {
            return $problem;
        }

        try {
            $rec = $form->rec;
            $previousBatches = aida_utility_RowBatches::beforeQuantityEdit($Detail, $row->rec ?? null, $rec);
            $current = $Detail->fetch($rec->id, '*', false);
            if (!$current || !aida_utility_ShortCode::matches(self::editVersion($current), $expectedVersion)) {
                return self::refuse('stale_row: The row changed before saving. Request a new schema. Nothing was saved.', 'stale_row');
            }
            $Detail->save($rec);
            self::flushMasterUpdate($row->resolved->mvc, $masterId);

            $fresh = $Detail->fetch($rec->id, '*', false);
            $changed = self::getDetailChangedFields($Detail, $form, $row->rec, $fresh);

            $row->resolved->mvc->logWrite($changed ? 'Редактиран детайл от AI' : 'Запис на детайл без промяна от AI', $masterId);
            $masterRec = $row->resolved->doc->fetch();
            if (!empty($masterRec->threadId)) {
                doc_Threads::doUpdateThread($masterRec->threadId);
            }
            log_Data::flush();

            return $about + array('changed' => $changed, 'batchProblem' => $changed ? aida_utility_RowBatches::getQuantityEditProblem($Detail, $fresh, $previousBatches) : null);
        } catch (core_exception_Redirect $e) {
            return aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true) + $about;
        } catch (Throwable $e) {
            return self::refuse(self::debugExceptionMsg($e, 'editRow/save'), 'save_failed') + array('outcomeUnknown' => true) + $about;
        }
    }


    /**
     * Сравнява записаните полета на реда, включително преизчислените от модела.
     */
    protected static function getDetailChangedFields($Detail, $form, $before, $after)
    {
        $changed = array();
        foreach ((array) $after as $name => $value) {
            if ($name === 'modifiedOn') {
                continue;
            }
            $old = $before->{$name} ?? null;
            $type = $Detail->fields[$name]->type ?? $form->fields[$name]->type ?? null;
            if (!self::valuesDiffer($old, $value, $type)) {
                continue;
            }
            // При число старата и новата стойност показват дали системата е преизчислила реда
            $changed[] = (is_numeric($old) && is_numeric($value)) ? "{$name} (" . self::formatChangedNumber($old, $type) . ' → ' . self::formatChangedNumber($value, $type) . ')' : $name;
        }

        return $changed;
    }


    /**
     * Число за отговора, без шума в последните знаци
     *
     * @param mixed $value
     * @param core_Type|null $type
     *
     * @return string
     */
    protected static function formatChangedNumber($value, $type)
    {
        if ($type instanceof type_Double && !($type instanceof type_Decimal)) {
            return json_encode(round((float) $value, 10));
        }

        return (string) $value;
    }


    /**
     * Keep native row validation and receipts, but recalculate a draft once per import.
     * Pending documents retain their per-row close/recalculation lifecycle.
     */
    public static function withDetailBatch($mvc, $id, $callback)
    {
        $key = get_class($mvc) . ':' . (int) $id;
        $rec = $mvc->fetch($id, '*', false);
        if (($rec->state ?? null) !== 'draft' || isset(self::$detailBatches[$key])) {
            return $callback();
        }

        self::$detailBatches[$key] = false;
        try {
            return $callback();
        } finally {
            $changed = self::$detailBatches[$key];
            unset(self::$detailBatches[$key]);
            if ($changed) {
                self::flushMasterUpdate($mvc, $id);
                if (!empty($rec->threadId)) doc_Threads::doUpdateThread($rec->threadId);
                log_Data::flush();
            }
        }
    }


    /**
     * Преизчислява мастъра веднага, вместо на shutdown след отговора на инструмента
     *
     * @param core_Mvc $mvc
     * @param int      $id
     */
    public static function flushMasterUpdate($mvc, $id)
    {
        if (!($mvc instanceof core_Master) || empty($id)) {

            return;
        }
        $key = get_class($mvc) . ':' . (int) $id;
        if (isset(self::$detailBatches[$key])) {
            self::$detailBatches[$key] = true;
            return;
        }

        // Временната чернова на Заявка се преизчислява след връщането ѝ, с hook-овете на Заявката
        aida_utility_PendingEdit::whenClosed($mvc, $id, 'flushMasterUpdate', function () use ($mvc, $id) {
            $mvc->flushUpdateQueue($id);
        });
    }
}
