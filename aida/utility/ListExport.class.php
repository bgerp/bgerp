<?php


/**
 * Експорт на цяла селекция от лист в CSV или XLS с нативния драйвер и неговата форма, с правата на изпълняващия потребител.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ListExport extends aida_utility_FormSimulation
{
    const DRIVERS = array('bgerp_plg_CsvExport', 'bgerp_plg_XlsExport');


    /**
     * Описва драйверите и формата или създава файла
     *
     * @param array $params аргументите на командата
     *
     * @return array описанието, fileHandle с данните за файла или error, reason...
     */
    public static function run($params)
    {
        $action = $params['action'] ?? 'describe';
        if (!in_array($action, array('describe', 'export'), true)) {
            return array('error' => 'action must be describe or export.', 'reason' => 'invalid_params');
        }
        $params['describe'] = $action === 'describe';

        // Търсенето по параметър определя артикулите само: подразбиращият се филтър на списъка (само публичните) не важи
        if (!empty($params['paramSearch']) && ($params['type'] ?? null) === 'cat_Products' && empty($params['filter']['filters'])) {
            $params['filter'] = (array) ($params['filter'] ?? array());
            $params['filter']['filters'] = 'active,templates,closed';
        }

        return aida_utility_ListView::withSelection($params, function ($mvc, $data, $opts) use ($params, $action) {
            if (!$mvc->hasPlugin('bgerp_plg_Export') || !$mvc->haveRightFor('export')) {
                return array('error' => 'The executing user cannot export this list.', 'reason' => 'no_rights');
            }
            if (is_object($data->listFilter ?? null)) {
                $errors = self::collectFormMessages($data->listFilter, 'error');
                if ($errors) return array('error' => implode('; ', $errors), 'reason' => 'invalid_filter');
            }
            $drivers = array();
            foreach (bgerp_plg_Export::getExportDrivers($mvc) as $id => $title) {
                $class = cls::getClassName($id);
                if (in_array($class, self::DRIVERS, true)) $drivers[$class] = tr($title);
            }
            $result = aida_utility_ListView::describeSelection($mvc, $data, $opts);
            // List fields describe conditions; export columns come only from the driver's form.
            if (isset($result['fields'])) {
                $result['conditionFields'] = $result['fields'];
                unset($result['fields']);
            }
            $result['drivers'] = $drivers;
            $result['selection'] = array_intersect_key($opts, array_flip(array('filter', 'search', 'where', 'sort')));
            $result['maxRows'] = (int) core_Setup::get('EF_MAX_EXPORT_CNT', true);
            if (!$drivers) return array('error' => 'No supported CSV/XLS list export is available.', 'reason' => 'unsupported');

            $driver = $params['driver'] ?? null;
            if ($driver === null && $action === 'describe') return $result;
            if (!is_string($driver) || !isset($drivers[$driver])) {
                return array('error' => 'Choose a driver returned by action=describe.', 'reason' => 'invalid_driver') + $result;
            }
            $Driver = clone cls::get($driver);
            $Driver->mvc = clone $mvc;
            $formResult = self::prepareForm($Driver, $params['params'] ?? array(), $action === 'export');
            if (isset($formResult['error'])) return $formResult + $result;
            $form = $formResult['form'];
            $result['driver'] = $driver;
            if ($action === 'describe') {
                $schema = self::buildFieldsSchema($Driver->mvc, $form, $mvc->className, null, $params['params'] ?? array());
                $result['params'] = $schema['fields'];
                return $result;
            }

            $requestedName = $params['fileName'] ?? null;
            if ($requestedName !== null && (!is_string($requestedName) || trim($requestedName) === '' || !preg_match('//u', $requestedName))) {
                return array('error' => 'fileName must be a non-empty UTF-8 name.', 'reason' => 'invalid_params');
            }
            $query = clone $data->query;
            $mvc->invoke('AfterPrepareExportQuery', array(&$query));
            $ids = $params['ids'] ?? null;
            if ($ids !== null) {
                if (!is_array($ids) || !$ids || count($ids) > $result['maxRows']) {
                    return array('error' => 'ids must be a non-empty list within maxRows.', 'reason' => 'invalid_params');
                }
                foreach ($ids as $id) {
                    if (!is_int($id) || $id < 1) return array('error' => 'ids must contain positive integers.', 'reason' => 'invalid_params');
                }
                $ids = array_values(array_unique($ids));
                $query->in('id', $ids);
                $result['selection']['ids'] = $ids;
            }
            // Артикулите по стойност на параметър - същото търсене като в каталога
            if (($params['paramSearch'] ?? null) !== null && ($params['paramSearch'] ?? null) !== array()) {
                if (!($mvc instanceof cat_Products)) {
                    return array('error' => 'paramSearch works only with type cat_Products.', 'reason' => 'invalid_params');
                }
                $paramSearch = aida_command_Products::prepareParamSearch($params['paramSearch']);
                if (isset($paramSearch['error'])) return self::schemaErr($paramSearch['error']['message'], $paramSearch['error']['reason'] ?? 'invalid_params');
                $result['paramCoverage'] = $paramSearch['info'];
                if (isset($paramSearch['exclude'])) {
                    // match=none: без попълнения параметър, в рамките на останалите филтри
                    if (countR($paramSearch['exclude'])) {
                        $query->notIn('id', $paramSearch['exclude']);
                    }
                } else {
                    if (!countR($paramSearch['found'])) {
                        return array('error' => 'No products match paramSearch. Nothing was exported.', 'reason' => 'empty_selection') + $result;
                    }
                    if (countR($paramSearch['found']) > $result['maxRows']) return self::limitError($result['maxRows']);
                    $query->in('id', array_keys($paramSearch['found']));
                }
            }
            $query->limit($result['maxRows'] + 1);
            $recs = $query->fetchAll();
            if (count($recs) > $result['maxRows']) return self::limitError($result['maxRows']);
            if ($ids !== null && count($recs) !== count($ids)) {
                return array('error' => 'Some requested records are unavailable or outside the export filters. Nothing was exported.', 'reason' => 'invalid_selection');
            }
            $allowedIds = array_fill_keys(array_keys($recs), true);
            $mvc->invoke('AfterPrepareExportRecs', array(&$recs));
            if (!$recs) return array('error' => 'No records match the export selection.', 'reason' => 'empty_selection') + $result;
            if (count($recs) > $result['maxRows']) return self::limitError($result['maxRows']);
            $fields = type_Set::toArray($form->rec->fields ?? '');
            foreach ($recs as $rec) {
                if (!isset($allowedIds[$rec->id ?? 0])) {
                    return array('error' => 'The export added records outside the accessible selection.', 'reason' => 'invalid_selection');
                }
                // Native exports include calculated prices not necessarily listed in priceFields.
                if ($mvc->hasPlugin('doc_plg_HidePrices') && !doc_plg_HidePrices::canSeePriceFields($mvc, $rec)) {
                    return array('error' => 'The selection contains records with hidden prices; their native file export is unavailable.', 'reason' => 'no_rights');
                }
                if (isset($fields['ExternalLink']) && cls::haveInterface('doc_DocumentIntf', $mvc) && !$mvc->haveRightFor('single', $rec)) {
                    return array('error' => 'Protected document links require access to every selected document.', 'reason' => 'no_rights');
                }
            }

            $form->rec->_recs = $recs;
            $backupVars = Request::$vars;
            $depth = count(Mode::$stack);
            try {
                // Export may write access tokens; interrupts must not invite a blind retry.
                Request::$vars = array();
                $content = $Driver->export($form->rec);
                if (!$content) return self::exportFailure('The export did not produce a file. Check the configured XLS converter when using XLS.');
                if (($Driver->exportIsFh ?? null) === true) {
                    $fh = $content;
                    $file = fileman_Files::fetchByFh($fh);
                    if (!$file) return self::exportFailure('The export returned an unavailable file.');
                    if ($requestedName !== null) {
                        $name = self::fileName($requestedName, $file->name ?? 'export.xls');
                        // A converter may reuse an existing file; never rename that shared file.
                        $fh = fileman_Files::copy($fh, null, $name);
                    }
                } else {
                    $name = $Driver->getExportedFileName();
                    if ($requestedName !== null) $name = self::fileName($requestedName, $name);
                    $fh = fileman_Files::absorbStr($content, 'exportCsv', $name);
                }
                return array('fileHandle' => $fh,
                    'type' => $mvc->className, 'driver' => $driver, 'recordCount' => count($recs),
                    'rowCount' => $Driver->exportedRowCount, 'fields' => array_keys($fields),
                    'protectedLinks' => isset($fields['ExternalLink']) && cls::haveInterface('doc_DocumentIntf', $mvc),
                    'appliedFilter' => $result['appliedFilter'] ?? '', 'selection' => $result['selection'],
                ) + (isset($result['paramCoverage']) ? array('paramCoverage' => $result['paramCoverage']) : array());
            } catch (core_exception_Redirect $e) {
                return aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true);
            } catch (Throwable $e) {
                reportException($e);
                return self::exportFailure('The export could not be completed. Check the application log.');
            } finally {
                Request::$vars = $backupVars;
                while (count(Mode::$stack) > $depth) Mode::pop();
            }
        });
    }


    /** Validate only native form inputs; internal driver fields cannot be supplied by a tool. */
    protected static function prepareForm($Driver, $params, $submit)
    {
        if (!is_array($params)) return array('error' => 'params must be an object.', 'reason' => 'invalid_params');
        $backupVars = Request::$vars;
        try {
            Request::$vars = array();
            Request::push(array('Cmd' => ''));
            $form = cls::get('core_Form');
            $form->method = 'GET';
            $Driver->prepareExportForm($form);
            $fieldSet = $Driver->getCsvFieldSet($Driver->mvc);
            $blocked = array();
            foreach ($fieldSet->fields as $name => $field) {
                if (aida_utility_ListView::isSensitive($name, $field, $Driver->mvc)) $blocked[$name] = true;
            }
            if ($blocked) {
                // Native defaults may include fields unavailable here. Keep the safe
                // choices and defaults, but refuse an explicitly requested blocked field.
                $options = (array) self::extractFieldOptions($form->fields['fields']);
                $form->setSuggestions('fields', array_diff_key($options, $blocked));
                $form->rec->fields = implode(',', array_keys(array_diff_key(type_Set::toArray($form->rec->fields ?? ''), $blocked)));
            }
            self::inputFormWithChoiceDefaults($form);
            $inputs = self::getFormInputFields($form);
            $unknown = array_diff(array_keys($params), array_keys($inputs));
            if ($unknown) return array('error' => 'Unknown export params: ' . implode(', ', $unknown), 'reason' => 'invalid_params');

            // A set's native fromVerbal accepts arbitrary keys; enforce its prepared choices.
            foreach ($params as $name => $value) {
                $field = $inputs[$name];
                if ($field->type instanceof type_Set) {
                    if (!is_string($value) && !is_array($value)) return array('error' => "{$name} must contain option keys.", 'reason' => 'invalid_params');
                    if (is_array($value)) {
                        foreach ($value as $key) {
                            if (!is_string($key)) return array('error' => "{$name} must contain option keys.", 'reason' => 'invalid_params');
                        }
                        $value = implode(',', $value);
                    }
                    if ($name === 'fields') {
                        foreach (type_Set::toArray($value) as $selected) {
                            if (isset($blocked[$selected])) return array('error' => "Export field {$selected} is not available to Aida.", 'reason' => 'no_rights');
                        }
                    }
                    $options = self::extractFieldOptions($field);
                    if (array_diff_key(type_Set::toArray($value), (array) $options)) {
                        return array('error' => "{$name} contains unknown option keys. Call action=describe with the driver.", 'reason' => 'invalid_params');
                    }
                    $params[$name] = $value;
                } elseif ($value !== null && !is_scalar($value)) {
                    return array('error' => "Invalid value for {$name}.", 'reason' => 'invalid_params');
                }
            }
            $values = array_replace(self::collectFormValuesForResubmit($form), $params);
            foreach ($values as $name => $value) Request::push(array($name => $value ?? ''));
            Request::push(array('Cmd' => $submit ? 'default' : 'refresh'));
            self::inputFormWithChoiceDefaults($form);
            $Driver->checkExportForm($form);
            $errors = self::collectFormMessages($form, 'error');
            $warnings = self::collectFormMessages($form, 'warning');
            if ($errors || ($submit && $warnings)) {
                return array('error' => implode('; ', array_merge($errors, $warnings)), 'reason' => 'invalid_params');
            }
            foreach (type_Set::toArray($form->rec->fields ?? '') as $name) {
                $field = $fieldSet->fields[$name] ?? null;
                if ($field && aida_utility_ListView::isSensitive($name, $field, $Driver->mvc)) {
                    return array('error' => "Export field {$name} is not available to Aida.", 'reason' => 'no_rights');
                }
            }
            return array('form' => $form);
        } finally {
            Request::$vars = $backupVars;
        }
    }


    protected static function fileName($requested, $nativeName)
    {
        return aida_utility_FileInfo::cleanName($requested, strtolower(pathinfo($nativeName, PATHINFO_EXTENSION)), 'spreadsheet', true);
    }


    protected static function limitError($limit)
    {
        return array('error' => "The selection exceeds {$limit} records. Narrow the filters; no partial file was created.", 'reason' => 'limit');
    }


    protected static function exportFailure($message)
    {
        return array('error' => $message, 'reason' => 'export_failed', 'outcomeUnknown' => true);
    }
}
