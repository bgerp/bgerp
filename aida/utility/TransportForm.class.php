<?php


/**
 * Формата „Транспорт“ на складов или касов документ (trans_plg_LinesPlugin):
 * схема, промяна на транспортната линия, теглата, обема, логистичните единици и датите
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
class aida_utility_TransportForm extends aida_utility_FormSimulation
{
    /**
     * Контекст в токените за опции: trans:<хендъл на документа>
     */
    const CONTEXT_PREFIX = 'trans:';


    /**
     * Аргументите на командите с тази форма
     */
    const ARGS = 'params, fields, expectedVersion and force';


    /**
     * Най-много линии в схемата от всички папки
     */
    const MAX_AVAILABLE_LINES = 100;


    /**
     * Документът, ако потребителят може да променя транспорта му
     *
     * @param string $docHandle
     *
     * @return object {mvc, rec, handle} | {error, reason}
     */
    public static function resolve($docHandle)
    {
        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {

            return $resolved;
        }

        $mvc = $resolved->mvc;
        if (!$mvc->hasPlugin('trans_plg_LinesPlugin')) {

            return (object) array('error' => 'Transport data are kept only on warehouse documents (shipment orders, receipts, transfers, consignment protocols) and cash documents.', 'reason' => 'not_supported');
        }
        if (!method_exists('trans_plg_LinesPlugin', 'prepareChangeLineForm')) {

            return (object) array('error' => 'This bgERP version cannot change transport data from a command; bgERP must be updated.', 'reason' => 'not_supported');
        }

        // haveRightFor() пази отговора до края на процеса, а линията може да е сменила състоянието си
        $rec = $mvc->fetch($resolved->masterId);
        if (!core_Users::haveRole($mvc->getRequiredRoles('changeline', $rec))) {

            return (object) array('error' => self::getRightsBlocker($mvc, $rec), 'reason' => 'no_rights');
        }

        return (object) array('mvc' => $mvc, 'rec' => $rec, 'handle' => '#' . $resolved->doc->getHandle());
    }


    /**
     * Защо потребителят не може да отвори формата „Транспорт“ на документа
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return string
     */
    protected static function getRightsBlocker($mvc, $rec)
    {
        if ($rec->state == 'rejected') {

            return 'The document is rejected: its transport data cannot be changed.';
        }
        if (!$mvc->haveRightFor('changeline')) {
            $roles = $mvc->canChangeline ?? '';

            return "The user lacks a role needed to change transport data of this document type ({$roles}).";
        }

        $lineId = $rec->{$mvc->lineFieldName} ?? null;
        if (!empty($lineId)) {
            $lineState = trans_Lines::fetchField($lineId, 'state');
            if (!in_array($lineState, array('pending', 'active', 'closed'))) {

                return 'The document is on transport line #' . trans_Lines::getHandle($lineId) . " in state {$lineState}: transport data can be changed only while that line is pending, active or closed.";
            }
        }

        return 'The user cannot change transport data of this document.';
    }


    /**
     * Схемата на формата „Транспорт“: стойностите, опциите и текущата линия
     *
     * @param object $target от resolve()
     * @param array  $params променените стойности
     * @param array  $fields само тези полета; празно - всички
     *
     * @return array
     */
    public static function buildSchema($target, $params, $fields = array())
    {
        $params = self::normalizeParams($target, $params);
        if (isset($params['error'])) {

            return array('docHandle' => $target->handle) + $params;
        }

        $sim = self::simulate($target, $params);
        if (isset($sim['error'])) {

            return $sim + array('docHandle' => $target->handle, 'reason' => 'unknown');
        }
        $form = $sim['form'];
        $params = $sim['params'];
        $fieldsSchema = self::buildFieldsSchema($target->mvc, $form, $target->mvc->className, self::CONTEXT_PREFIX . $target->handle, $params);
        list($availableLines, $otherLineFolders) = self::listAvailableLines($form);

        $result = array(
            'docHandle'          => $target->handle,
            'documentState'      => $target->rec->state,
            'deliveryAddress'    => self::getDeliveryAddress($target),
            'currentLine'        => self::describeLine($target->rec->{$target->mvc->lineFieldName} ?? null),
            'availableLines'     => $availableLines,
            'otherLineFolders'   => $otherLineFolders,
            'expectedVersion'    => self::transportVersion($target->mvc, $target->rec),
            'hasRefreshTriggers' => false,
            'providedParams'     => array_keys($params),
            'fields'             => $fieldsSchema['fields'],
        );
        foreach ($fieldsSchema['fields'] as $f) {
            if (!empty($f['refreshesSchema'])) {
                $result['hasRefreshTriggers'] = true;
                break;
            }
        }
        if (!empty($form->info)) {
            $result['info'] = self::htmlToText($form->info);
        }
        $parameterErrors = self::collectNonWritableProvidedParams($form, $params, $target->mvc);
        if ($parameterErrors) {
            $result['parameterErrors'] = $parameterErrors;
        }

        // Списъкът с линии е нужен само при избор на линия
        if ($fields) {
            $result['fields'] = array_intersect_key($result['fields'], array_flip($fields));
            if (!array_intersect($fields, array('lineId', 'lineFolderId'))) {
                unset($result['availableLines'], $result['otherLineFolders']);
            }
        }

        return $result;
    }


    /**
     * Записва формата „Транспорт“ с променените стойности, както бутонът „Запис“
     *
     * @param object $target от resolve()
     * @param array  $params променените стойности
     * @param string $expectedVersion от buildSchema()
     * @param bool   $force  записване въпреки предупрежденията
     *
     * @return array docHandle, saved, line, previousLine и expectedVersion; needsConfirmation и warnings; или error и reason
     */
    public static function submit($target, $params, $expectedVersion, $force = false)
    {
        $notSaved = ' Nothing was saved.';
        $params = self::normalizeParams($target, $params);
        if (isset($params['error'])) {

            return array('docHandle' => $target->handle) + $params;
        }

        // Без версия - само в полета, които сега са празни: няма чужда стойност за презаписване
        $withoutVersion = ($expectedVersion === null || $expectedVersion === '');
        if ($withoutVersion && countR($params) && self::onlyEmptyFields($target->mvc, $target->rec, $params)) {
            $expectedVersion = self::transportVersion($target->mvc, $target->rec);
        }
        if (!aida_utility_ShortCode::matches(self::transportVersion($target->mvc, $target->rec), $expectedVersion)) {
            $error = $withoutVersion ? 'Without expectedVersion only fields that are empty now can be set. Read ' . aida_Commands::name('documents.getEditForm') . ' with form=transport and decide with the current values.'
                : 'The transport data changed since the schema. Read ' . aida_Commands::name('documents.getEditForm') . ' with form=transport again and decide with the current values.';

            return array('docHandle' => $target->handle, 'reason' => 'stale_document', 'error' => $error . $notSaved);
        }

        if (!countR($params)) {

            return array('docHandle' => $target->handle, 'error' => 'Nothing to change: pass the changed fields in params.', 'reason' => 'invalid_params');
        }

        // Чернова или затворена линия не е сред опциите: казва се защо, вместо „невалидна стойност“
        if (!empty($params['lineId'])) {
            $lineState = trans_Lines::fetchField((int) $params['lineId'], 'state');
            if (!in_array($lineState, array('pending', 'active'))) {

                return array('docHandle' => $target->handle, 'reason' => 'invalid_params', 'error' => 'Transport line #' . trans_Lines::getHandle((int) $params['lineId']) . " is {$lineState}: only pending (Заявка) or active lines can take documents." . $notSaved);
            }
        }

        $mvc = $target->mvc;
        $rec = $target->rec;
        $exLineId = $rec->{$mvc->lineFieldName} ?? null;
        $sim = self::simulate($target, $params, $force, function ($form, $params) use ($mvc, $rec, $exLineId, $force, $expectedVersion, $notSaved) {
            $parameterErrors = self::collectNonWritableProvidedParams($form, $params, $mvc);
            if ($parameterErrors) {

                return array('error' => implode(' ', array_column($parameterErrors, 'message')) . $notSaved, 'reason' => 'not_writable');
            }

            // Проверките на бутона вървят само при изпратена форма, както в браузъра
            if ($form->isSubmitted()) {
                trans_plg_LinesPlugin::checkChangeLineForm($mvc, $rec, $form);
            }
            $problem = self::getSubmitProblem($form, $params, $mvc, $force);
            if ($problem !== null) {
                if (isset($problem['error'])) $problem['error'] .= $notSaved;

                return $problem;
            }

            // Колега може да е променил транспорта, докато формата се е подготвяла
            $current = $mvc->fetch($rec->id, '*', false);
            if (!$current || !aida_utility_ShortCode::matches(self::transportVersion($mvc, $current), $expectedVersion)) {

                return array('reason' => 'stale_document', 'error' => 'The transport data changed before saving. Read the schema again and decide with the current values.' . $notSaved);
            }

            // След началото на записа резултатът при грешка е неизвестен: не се повтаря наслуки
            // Записва се прочетеният сега запис, за да не се върнат чужди промени в другите полета
            try {
                trans_plg_LinesPlugin::saveChangeLineForm($mvc, $current, $form, $exLineId);

                // Детайлът на линията иначе се обновява чак в края на заявката
                $lineId = $current->{$mvc->lineFieldName} ?? null;
                if (!empty($lineId)) {
                    trans_LineDetails::sync($lineId, $current->containerId);

                    // sync() вече преизчисли линията: без повторното ѝ обновяване при спирането
                    unset($mvc->syncLineDetails[$current->containerId], $mvc->updateLines[$lineId]);
                }

                // Редакторът в журнала получава известията за следващите промени: записва се сега,
                // докато текущ е колегата от author, а не при спирането на работника
                log_Data::flush();
            } catch (core_exception_Redirect $e) {

                return aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true);
            } catch (Throwable $e) {
                reportException($e);

                return array('error' => 'The save did not finish normally: ' . self::debugExceptionMsg($e, 'transportForm/save'), 'reason' => 'save_failed', 'outcomeUnknown' => true);
            }

            return array('saved' => true);
        });

        if (isset($sim['error'])) {
            $sim['error'] .= $notSaved;

            return $sim + array('docHandle' => $target->handle);
        }
        if (empty($sim['submit']['saved'])) {

            return $sim['submit'] + array('docHandle' => $target->handle);
        }

        $rec = $mvc->fetch($rec->id);
        $result = array(
            'docHandle' => $target->handle,
            'saved'     => true,
            'line'      => self::describeLine($rec->{$mvc->lineFieldName} ?? null),
            'expectedVersion' => self::transportVersion($mvc, $rec),
        );
        if ($exLineId && $exLineId != ($rec->{$mvc->lineFieldName} ?? null)) {
            $result['previousLine'] = '#' . trans_Lines::getHandle($exLineId);
        }

        return $result;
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

        return self::simulate($target, (array) $params);
    }


    /**
     * Отпечатък на транспортните данни на документа, за да не се запише върху чужда промяна
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return string
     */
    protected static function transportVersion($mvc, $rec)
    {
        $fields = array('state', $mvc->lineFieldName, 'lineNotes', 'weightInput', 'netWeightInput', 'tareWeightInput', 'volumeInput', 'transUnitsInput');
        if (cls::haveInterface('store_iface_DocumentIntf', $mvc)) {
            $fields = array_merge($fields, array_keys($mvc->getShipmentDateFields()));
        }

        $values = array();
        foreach ($fields as $name) {
            $values[$name] = $rec->{$name} ?? null;
        }

        return aida_utility_ShortCode::format(hash('sha256', serialize($values)));
    }


    /**
     * Дали всички подадени полета са празни в документа; непознато поле не се приема за празно
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     * @param array    $params нормализираните стойности на формата
     *
     * @return bool
     */
    protected static function onlyEmptyFields($mvc, $rec, $params)
    {
        $fields = array('lineId' => $mvc->lineFieldName, 'lineNotes' => 'lineNotes', 'weight' => 'weightInput', 'netWeight' => 'netWeightInput',
            'tareWeight' => 'tareWeightInput', 'volume' => 'volumeInput', 'transUnitsInput' => 'transUnitsInput');
        if (cls::haveInterface('store_iface_DocumentIntf', $mvc)) {
            foreach (array_keys($mvc->getShipmentDateFields()) as $name) {
                $fields[$name] = $name;
            }
        }
        foreach (array_keys($params) as $name) {
            // Папката следва линията и не се пази в документа
            if ($name === 'lineFolderId') continue;
            if (!isset($fields[$name]) || !empty($rec->{$fields[$name]})) {

                return false;
            }
        }

        return true;
    }


    /**
     * Мястото на разтоварване на документа, с което се сравняват дестинациите на линиите
     *
     * @param object $target
     *
     * @return array|null
     */
    protected static function getDeliveryAddress($target)
    {
        if (!cls::existsMethod($target->mvc, 'getLogisticData')) {

            return null;
        }
        try {
            $data = (array) $target->mvc->getLogisticData($target->rec);
        } catch (core_exception_Expect $e) {

            return null;
        }

        $res = array();
        foreach (array('toCountry' => 'country', 'toPCode' => 'postCode', 'toPlace' => 'place', 'toAddress' => 'address', 'toCompany' => 'company') as $key => $name) {
            if (!empty($data[$key])) {
                $res[$name] = $data[$key];
            }
        }

        return countR($res) ? $res : null;
    }


    /**
     * Годните линии от избраната папка, а останалите папки само с броя на линиите си.
     * Всички линии наведнъж струваха десетки хиляди знака на всяко четене на формата
     *
     * @param core_Form $form
     *
     * @return array [линиите от избраната папка, другите папки]
     */
    protected static function listAvailableLines($form)
    {
        $folders = $form->fields['lineFolderId']->options ?? array();
        if (!is_array($folders) || !countR($folders)) {

            return array(array(), array());
        }

        $selectedFolderId = $form->rec->lineFolderId ?? null;
        if (empty($selectedFolderId) || !isset($folders[$selectedFolderId])) {
            $selectedFolderId = key($folders);
        }

        $res = $otherFolders = array();
        foreach ($folders as $folderId => $folderTitle) {
            if (!is_numeric($folderId)) continue;

            $folderName = self::htmlToText(is_object($folderTitle) ? ($folderTitle->title ?? '') : $folderTitle);
            $selectable = array_filter(array_keys(trans_Lines::getSelectableLines($folderId)), 'is_numeric');
            if ($folderId != $selectedFolderId) {
                if (countR($selectable)) {
                    $otherFolders[] = array('lineFolderId' => (int) $folderId, 'folder' => $folderName, 'lines' => countR($selectable));
                }
                continue;
            }

            foreach ($selectable as $lineId) {
                if (countR($res) >= self::MAX_AVAILABLE_LINES) break;

                $lineRec = trans_Lines::fetch($lineId);
                $line = self::describeLine($lineId);
                $line['folder'] = $folderName;
                $line['shipmentOn'] = $lineRec->shipmentOn ?? null;
                $line['destinations'] = trim(self::htmlToText(trans_Lines::getVerbal($lineRec, 'countries')) . '; ' . ($lineRec->places ?? ''), '; ');
                $line['vehicle'] = $lineRec->vehicle ?? null;
                $line['documents'] = (int) ($lineRec->countStoreDocuments ?? 0);
                $res[] = array_filter($line, function ($v) { return $v !== null && $v !== ''; });
            }
        }

        return array($res, $otherFolders);
    }


    /**
     * Линията като хендъл, заглавие и състояние, за да се види къде е документът
     *
     * @param int|null $lineId
     *
     * @return array|null
     */
    protected static function describeLine($lineId)
    {
        if (empty($lineId)) {

            return null;
        }
        $lineRec = trans_Lines::fetch($lineId);

        return array('handle' => '#' . trans_Lines::getHandle($lineId), 'title' => $lineRec->title, 'start' => $lineRec->start,
            'state' => $lineRec->state, 'hasResponsiblePerson' => !empty($lineRec->forwarderPersonId));
    }


    /**
     * Хендъл на линия става ид, а папката ѝ се избира сама; ЛЕ се подават като списък
     *
     * @param object $target
     * @param array  $params
     *
     * @return array параметрите или ['error' => ...]
     */
    protected static function normalizeParams($target, $params)
    {
        $params = (array) $params;
        $lineId = $params['lineId'] ?? null;
        if (is_string($lineId) && preg_match('/^#?Tl(\d+)$/i', trim($lineId))) {
            $resolved = aida_utility_Handles::getDocument(trim($lineId));
            if (isset($resolved->error) || !($resolved->mvc instanceof trans_Lines)) {

                return array('error' => "Unknown transport line {$lineId}.", 'reason' => 'invalid_params');
            }
            $params['lineId'] = $resolved->masterId;
        }
        if (!empty($params['lineId']) && !array_key_exists('lineFolderId', $params)) {
            $params['lineFolderId'] = trans_Lines::fetchField((int) $params['lineId'], 'folderId');
        }
        if (array_key_exists('lineId', $params) && ($params['lineId'] === null || $params['lineId'] === 0)) {
            $params['lineId'] = '';
        }

        // [{unitId, quantity}] -> таблицата на полето {unitId: [...], quantity: [...]}
        $units = $params['transUnitsInput'] ?? null;
        if (is_array($units) && !array_key_exists('unitId', $units)) {
            $table = array('unitId' => array(), 'quantity' => array());
            foreach ($units as $row) {
                $row = (array) $row;
                $table['unitId'][] = $row['unitId'] ?? '';
                $table['quantity'][] = $row['quantity'] ?? '';
            }
            $params['transUnitsInput'] = $table;
        }
        if (is_array($params['transUnitsInput'] ?? null)) {
            $params['transUnitsInput'] = json_encode($params['transUnitsInput']);
        }

        return $params;
    }


    /**
     * Симулира формата като браузъра: отваряне, refresh с подадените стойности и запис.
     * $onSubmit се вика в симулацията, защото core_Form::isSubmitted() иска POST заявка
     *
     * @param object        $target
     * @param array         $params
     * @param bool          $force    потвърждава предупрежденията
     * @param callable|null $onSubmit function(core_Form $form, array $params): array
     *
     * @return array ['form' => core_Form, 'params' => array, 'submit' => mixed] | ['error' => ..., 'reason' => ...]
     */
    protected static function simulate($target, $params, $force = false, $onSubmit = null)
    {
        return self::runIsolatedForm(function () use ($target, $params, $force, $onSubmit) {
            try {
                $form = self::prepareForm($target, array(), '', false);

                // Свободният текст (бележката) се нормализира едва при готовата форма, само подаденият
                $params = self::normalizeKeylistParams($target->mvc, $params, $form);
                if (countR($params) || isset($onSubmit)) {
                    $values = self::collectFormValuesForResubmit($form);
                    foreach (self::collectClearedFieldsForProvidedTriggers($form, $params) as $name => $dummy) {
                        if (!array_key_exists($name, $params)) {
                            unset($values[$name]);
                        }
                    }

                    // Refresh преподготвя зависимите полета за схемата; записът ги подготвя сам от Request
                    if (isset($onSubmit)) {
                        $form = self::prepareForm($target, $params + $values, 'save', $force);
                    } else {
                        $form = self::prepareForm($target, $params + $values, 'refresh', false);
                    }
                }

                $result = array('form' => $form, 'params' => $params);
                if (isset($onSubmit)) {
                    $result['submit'] = call_user_func($onSubmit, $form, $params);
                }

                return $result;
            } catch (core_exception_Redirect $e) {

                return self::interrupted($e);
            } catch (Throwable $e) {

                return array('error' => self::debugExceptionMsg($e, 'transportForm'), 'reason' => 'exception');
            }
        }, array(self::AI_TOOL_DOC_FORM_MODE => true), 'POST');
    }


    /**
     * Подготвя формата на плъгина със стойностите в Request, както при отваряне от бутона
     */
    protected static function prepareForm($target, $values, $cmd, $force)
    {
        self::resetRequest();
        foreach ((array) $values as $name => $value) {
            Request::push(array($name => $value ?? ''));
        }
        Request::push(array('id' => $target->rec->id, 'Cmd' => $cmd, 'Ignore' => $force ? '1' : ''));

        // Записът се чете наново, защото подготовката на формата го променя
        $rec = $target->mvc->fetch($target->rec->id);

        return trans_plg_LinesPlugin::prepareChangeLineForm($target->mvc, $rec);
    }

}
