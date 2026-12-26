<?php


/**
 * Опциите на поле от форма, чийто пълен списък не е в схемата: търсят се по токена от нея.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FieldOptions extends aida_utility_DocumentRows
{
    /**
     * Търси опции в key/key2/keylist поле, чийто пълен набор е бил отрязан в схемата.
     * Токенът е получен от 'optionsToken' на полето в getDocCreateSchema.
     *
     * @param string $token  непрозрачен токен от схемата
     * @param string $query  текст за търсене
     * @param int    $limit  максимален брой резултати
     * @param string|null $folderHandle само локациите на контрагента от тази папка
     * @param callable|null $extraForms подготвя форма извън тези на модела: function($contextHandle, $params, $type, $fieldName),
     *                                  връща като simulateDocForm() плюс modes и withoutTitle, или null, ако токенът не е неин
     *
     * @return array
     */
    public static function searchFieldOptions($token, $query, $limit = self::FIELD_OPTIONS_DEFAULT_LIMIT, $folderHandle = null, $extraForms = null)
    {
        $token = trim((string) $token);
        if (!strlen($token)) {
            return array('error' => 'Missing token', 'reason' => 'no_token');
        }

        // Токенът сочи към запис в core_Permanent с координатите на полето
        $meta = core_Permanent::get($token);

        if (empty($meta) || !is_array($meta)) {
            return array(
                'error'  => 'Expired or invalid token. Call ' . aida_Commands::name('documents.getCreateForm') . ' again.',
                'reason' => 'expired_token',
            );
        }

        // Формата се пресъздава със същия текущ обект като схемата, от която е токенът
        return aida_utility_CurrentContext::run($meta['current'] ?? null, function () use ($meta, $query, $limit, $folderHandle, $extraForms) {
            return self::searchTokenOptions($meta, $query, $limit, $folderHandle, $extraForms);
        });
    }


    /**
     * Класът на формата, която се отваря от свой бутон (товарителница, транспорт, шаблон, клониране), по контекста на токена
     *
     * @param string $contextHandle
     *
     * @return string|null
     */
    protected static function getButtonForm($contextHandle)
    {
        foreach (array('aida_utility_WaybillForm', 'aida_utility_TransportForm', 'aida_utility_TemplateForm', 'aida_utility_CloneForm') as $class) {
            if (strpos((string) $contextHandle, $class::CONTEXT_PREFIX) === 0) return $class;
        }

        return null;
    }


    /**
     * Търси опциите на полето от токена (виж searchFieldOptions()).
     *
     * @param array  $meta  координатите на полето от токена
     * @param string $query
     * @param int    $limit
     * @param string|null $folderHandle само локациите на контрагента от тази папка
     * @param callable|null $extraForms подготвя форма извън тези на модела: function($contextHandle, $params, $type, $fieldName),
     *                                  връща като simulateDocForm() плюс modes и withoutTitle, или null, ако токенът не е неин
     *
     * @return array
     */
    protected static function searchTokenOptions($meta, $query, $limit, $folderHandle = null, $extraForms = null)
    {
        $type        = $meta['documentType'] ?? null;
        $contextHnd  = $meta['contextHandle'] ?? null;
        $fieldName   = $meta['fieldName'] ?? null;
        $savedParams = $meta['params'] ?? array();

        if (!$type || !$fieldName) {
            return array('error' => 'Corrupted token', 'reason' => 'bad_token');
        }

        if (!cls::load($type, true)) {
            return array('error' => "Unknown class: {$type}", 'reason' => 'invalid_type');
        }

        $mvc = cls::get($type);

        // Детайл клон: за core_Detail токенът пази хендлъра на МАСТЪРА в contextHandle
        // (не thread/folder). Ресимулираме детайл формата, иначе simulateDocForm
        // на детайл клас без masterKey би гръмнала на expect($data->masterId...).
        $masterMvc = null;
        $masterId  = null;
        $recordContext = strpos((string) $contextHnd, aida_utility_RecordForm::RECORD_CONTEXT_PREFIX) === 0;
        $extra = $extraForms ? call_user_func($extraForms, $contextHnd, $savedParams, $type, $fieldName) : null;
        if ($extra !== null) {
            $sim = $extra;
        } elseif ($formClass = self::getButtonForm($contextHnd)) {
            // Форма на бутон: документът и правата се проверяват наново
            $sim = $formClass::simulateForToken($contextHnd, $savedParams);
        } elseif ($mvc instanceof core_Detail && !$recordContext) {
            $resolved = aida_utility_Handles::getDocument($contextHnd);
            if (isset($resolved->error)) {
                return array('error' => $resolved->error, 'reason' => $resolved->reason ?? 'invalid_context');
            }
            $masterMvc = $resolved->mvc;
            $masterId  = $resolved->masterId;

            // Ресимулираме формата при същите условия, за да получим същия тип на полето
            if (($savedParams[self::CREATE_PRODUCT_PARAM] ?? null) === 'yes') {
                unset($savedParams[self::CREATE_PRODUCT_PARAM]);
                if (!self::canCreateProductInDetail($mvc, $masterId)) {
                    return array('error' => 'No rights to create a product in this document.', 'reason' => 'no_rights');
                }
                $sim = self::simulateManagedForm($mvc, self::detailMasterFields($mvc, $masterId), $savedParams,
                    array(self::AI_TOOL_DOC_FORM_MODE => true), self::createProductPrepareCb($masterId));
            } else {
                $sim = self::simulateDetailForm($mvc, $masterId, $savedParams, $masterMvc);
            }
        } elseif (strpos((string) $contextHnd, self::EDIT_CONTEXT_PREFIX) === 0) {
            // Форма за редакция: черновата и правата се проверяват наново
            $target = self::resolveEditableDoc(substr($contextHnd, strlen(self::EDIT_CONTEXT_PREFIX)));
            if (isset($target->error)) {
                return array('error' => $target->error, 'reason' => $target->reason ?? 'invalid_context');
            }
            $sim = self::simulateDocForm($target->mvc, self::editContext($target), $savedParams);
        } elseif (strpos((string) $contextHnd, self::SOURCE_CONTEXT_PREFIX) === 0) {
            $sourceMeta = json_decode(substr($contextHnd, strlen(self::SOURCE_CONTEXT_PREFIX)), true);
            if (!is_array($sourceMeta) || count($sourceMeta) !== 3) return array('error' => 'Corrupted source token', 'reason' => 'bad_token');
            list($sourceContext, $sourceHandle, $sourceAction) = $sourceMeta;
            $source = self::applySourceHandle($sourceHandle, $savedParams, $sourceContext, $sourceError, $type, $sourceAction);
            if ($sourceError) return is_array($sourceError) ? $sourceError : array('error' => $sourceError);
            $ctx = aida_utility_Handles::getContext($sourceContext);
            if (!is_object($ctx) || ($ctx->type ?? null) === 'error') {
                return array('error' => 'The source context is no longer accessible.', 'reason' => 'invalid_context');
            }
            $ctx->sourceParams = $source->params;
            $sim = self::simulateDocForm($mvc, $ctx, $savedParams);
        } elseif ($recordContext) {
            // Форма на запис от менюто или на ред от детайла му: типът и правата се проверяват наново
            $sim = aida_utility_RecordForm::simulateForToken($contextHnd, $savedParams);
            $masterMvc = $sim['masterMvc'] ?? null;
            $masterId = $sim['masterId'] ?? null;
        } elseif ($contextHnd === aida_utility_FolderCover::NEW_COVER_CONTEXT) {
            // Нова корица - формата няма контекст
            $sim = self::simulateDocForm($mvc, new stdClass(), $savedParams);
        } else {
            $ctx = aida_utility_Handles::getContext($contextHnd);
            if (!is_object($ctx) || ($ctx->type ?? null) === 'error') {
                return array('error' => 'Invalid context in the token', 'reason' => 'invalid_context');
            }

            // Ресимулираме формата при същите условия, за да получим същия тип на полето
            $sim = self::simulateDocForm($mvc, $ctx, $savedParams);
        }

        if (isset($sim['error'])) {
            return array('error' => $sim['error'], 'reason' => $sim['reason'] ?? 'sim_failed') + array_intersect_key($sim, array('hint' => true, 'hintType' => true));
        }

        $form = $sim['form'];

        // За reference опции, които се стесняват от prepareEditTitle() чрез
        // Mode::<Class>_selectIds/notSelectIds, държим тези Mode флагове активни
        // докато материализираме/търсим опциите по token.
        $modeStackDepth = countR(core_Mode::$stack);
        try {
            foreach ($sim['modes'] ?? array() as $name => $value) Mode::push($name, $value);
            try {
                Mode::push(self::AI_TOOL_DOC_FORM_MODE, true);
                $titleData = new stdClass();
                $titleData->form = $form;
                $titleData->action = 'manage';
                $titleData->singleTitle = $mvc->singleTitle ?? null;
                // Детайлният prepareEditTitle иска masterMvc/masterId, иначе гърми.
                if ($mvc instanceof core_Detail) {
                    $titleData->masterMvc = $masterMvc;
                    $titleData->masterId  = $masterId;
                    $titleData->masterKey = $mvc->masterKey;
                }
                if (empty($sim['withoutTitle'])) {
                    $mvc->prepareEditTitle($titleData);
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Не е критично - продължаваме без допълнително стеснение
            }

            $field = $form->fields[$fieldName] ?? null;

            if (!is_object($field)) {
                return array('error' => "Field {$fieldName} is no longer present in the form", 'reason' => 'field_gone');
            }

            $contragent = null;
            if ($folderHandle !== null && trim((string) $folderHandle) !== '') {
                if (!self::isLocationField($field)) {

                    return array('error' => 'folderHandle filters only counterparty location fields; search without it.', 'reason' => 'not_location_field');
                }
                $contragent = self::getFolderContragent((string) $folderHandle);
                if (isset($contragent['error'])) {

                    return $contragent;
                }
                $field = self::restrictLocationsToContragent($field, $contragent);
            }

            $limit = max(1, min(self::FIELD_OPTIONS_MAX_LIMIT, (int) $limit));
            $options = self::searchOptionsForField($field, (string) $query, $limit);

            // Търсене по id на току-що създаден запис, който репликата още не съдържа
            $id = trim((string) $query);
            if (ctype_digit($id) && self::isLazyReferenceField($field) && !array_key_exists($id, (array) $options)
                && self::isFreshKey2Value($field, $id)) {
                $options = array($id => self::schemaSafeVerbal($field->type, $id) ?? $id) + (array) $options;
            }

            // Материализираните опции на формата не минават през филтъра на типа
            if ($contragent !== null && countR($options)) {
                $options = array_intersect_key((array) $options, self::locationIdsOfContragent(array_keys((array) $options), $contragent));
            }

        } finally {
            while (countR(core_Mode::$stack) > $modeStackDepth) {
                Mode::pop();
            }
        }

        return array(
            'documentType' => $type,
            'fieldName'    => $fieldName,
            'query'        => $query,
            'options'      => $options,
            'limit'        => $limit,
        );
    }


    /**
     * Дали полето е препратка към локациите на контрагентите
     */
    protected static function isLocationField($field)
    {
        $refClass = strtolower((string) ($field->type->params['mvc'] ?? ''));

        return ($field->type instanceof type_Key || $field->type instanceof type_Key2) && $refClass === 'crm_locations';
    }


    /**
     * Контрагентът от корицата на папката
     *
     * @return array {classId, id} ИЛИ {error, reason}
     */
    protected static function getFolderContragent($folderHandle)
    {
        $target = aida_utility_Handles::getFolderCover($folderHandle);
        if (isset($target->error)) {

            return array('error' => $target->error, 'reason' => $target->reason ?? 'invalid_folder');
        }
        if (!cls::haveInterface('crm_ContragentAccRegIntf', $target->mvc)) {

            return array('error' => "{$target->handle} is not a company or person folder.", 'reason' => 'not_contragent_folder');
        }

        return array('classId' => (int) $target->mvc->getClassId(), 'id' => (int) $target->rec->id);
    }


    /**
     * Копие на полето, чийто тип предлага само локациите на контрагента
     */
    protected static function restrictLocationsToContragent($field, $contragent)
    {
        $field = clone $field;
        $field->type = clone $field->type;
        if ($field->type instanceof type_Key2) {
            // crm_Locations::getSelectOptions() филтрира по тези параметри на типа
            $field->type->params['contragentClass'] = $contragent['classId'];
            $field->type->params['contragentId'] = $contragent['id'];
        } else {
            $where = "#contragentCls = {$contragent['classId']} AND #contragentId = {$contragent['id']}";
            $prev = trim((string) ($field->type->params['where'] ?? ''));
            $field->type->params['where'] = ($prev !== '') ? "({$prev}) AND {$where}" : $where;
        }

        return $field;
    }


    /**
     * Кои от дадените локации са на контрагента
     *
     * @return array id => id
     */
    protected static function locationIdsOfContragent($ids, $contragent)
    {
        $ids = array_filter($ids, function ($id) {
            return ctype_digit((string) $id);
        });
        if (!countR($ids)) {

            return array();
        }
        $query = crm_Locations::getQuery();
        $query->in('id', $ids);
        $query->where("#contragentCls = {$contragent['classId']} AND #contragentId = {$contragent['id']}");
        $query->show('id');
        $res = array();
        while ($rec = $query->fetch()) {
            $res[$rec->id] = $rec->id;
        }

        return $res;
    }
}
