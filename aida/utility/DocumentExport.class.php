<?php


/**
 * Експорт на документ във файл за AI, както от бутона „Експорт“ на документа.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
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
class aida_utility_DocumentExport extends aida_utility_FormSimulation
{
    /**
     * Експортира документа с този хендлър
     *
     * @param array $args docHandle, type и params
     *
     * @return array
     */
    public static function export($args)
    {
        $document = aida_utility_Handles::findDocument($args['docHandle']);
        if (!$document) return array('error' => 'No document found with this handle', 'reason' => 'missing_document');
        if (!$document->haveRightFor('single', core_Users::getCurrent())) return array('error' => 'The user does not have access to the document', 'reason' => 'no_access');

        return static::run($document->getInstance(), $document->that, trim($args['docHandle']), $args['type'], $args['params'] ?? null);
    }


    /**
     * Експортира документа във файл през формата на избрания вид
     *
     * @param core_Mvc   $Doc
     * @param int        $id
     * @param string     $handle
     * @param mixed      $type   - видът от export.type
     * @param mixed      $params - полетата на формата от export.params
     *
     * @return array
     */
    public static function run($Doc, $id, $handle, $type, $params)
    {
        $types = aida_utility_DocumentReader::getExportTypes($Doc, $id);
        if (!countR($types)) {

            return array('error' => 'This document cannot be exported: it is a draft or rejected, or the user has no export rights.');
        }
        $type = is_string($type) ? strtolower(trim($type)) : '';
        if (!isset($types[$type])) {

            return array('error' => 'Unknown export type. Types of this document: ' . implode(', ', array_keys($types)) . '.');
        }
        $params = $params ?? array();
        if (!is_array($params)) {

            return array('error' => 'export.params must be an object.');
        }

        $Exporter = cls::getInterface('export_ExportTypeIntf', $types[$type]->clsId);

        return self::runIsolatedForm(function () use ($Exporter, $Doc, $id, $handle, $type, $params) {
            $form = cls::get('export_Export')->getForm();
            $Exporter->addParamFields($form, $Doc->getClassId(), $id);
            $fields = self::getFormInputFields($form);

            $unknown = array_diff(array_keys($params), array_keys($fields));
            if ($unknown) {

                return array('error' => 'Unknown export.params: ' . implode(', ', $unknown) . '.', 'fields' => self::describeFields($form, $fields));
            }

            // Като браузъра: изпращат се и стойностите по подразбиране на полетата
            foreach ($fields as $name => $field) {
                $value = array_key_exists($name, $params) ? $params[$name] : ($form->rec->{$name} ?? null);
                if (is_bool($value)) {
                    $value = $value ? 'yes' : 'no';
                }
                if ($value !== null && is_scalar($value)) {
                    Request::push(array($name => (string) $value));
                }
            }
            Request::push(array('Cmd' => 'save'));
            $form->input();

            if (!$form->isSubmitted()) {
                $errors = array();
                foreach ((array) ($form->errors ?? array()) as $name => $errRec) {
                    $errors[] = $name . ': ' . strip_tags(tr((string) ($errRec->msg ?? '')));
                }

                return array('error' => 'Invalid export.params. ' . implode(' ', $errors), 'fields' => self::describeFields($form, $fields));
            }

            // Файлът е само за Аида: без връзка към документа и без ред в историята му
            log_Data::flush();
            try {
                $eRes = $Exporter->makeExport($form, $Doc->getClassId(), $id);
            } finally {
                self::dropPendingLog();
            }
            $fileRec = is_string($eRes) ? fileman::fetchByFh($eRes) : null;
            if (!$fileRec) {

                return array('error' => 'The export produced no file: the document has no data for this type.');
            }

            return array('fileHandle' => $eRes, 'fileName' => $fileRec->name ?? '', 'size' => isset($fileRec->fileLen) ? (int) $fileRec->fileLen : null, 'docHandle' => $handle, 'export' => $type);
        }, array('exporting' => true), 'POST');
    }


    /**
     * Изпуска чакащите редове на log_Data: буферът му няма публичен достъп
     */
    protected static function dropPendingLog()
    {
        if (!property_exists('log_Data', 'toAdd')) return;
        $buffer = new ReflectionProperty('log_Data', 'toAdd');
        $buffer->setAccessible(true);
        $buffer->setValue(null, array());
    }


    /**
     * Полетата на формата с опциите и стойностите им по подразбиране
     *
     * @param core_Form $form
     * @param array     $fields
     *
     * @return array
     */
    protected static function describeFields($form, $fields)
    {
        $res = array();
        foreach ($fields as $name => $field) {
            $caption = strip_tags(tr(str_replace('->', '|* » |', (string) ($field->caption ?? $name))));
            $desc = array('caption' => $caption, 'value' => $form->rec->{$name} ?? null);
            $options = !empty($field->options) ? $field->options : ($field->type->options ?? null);
            if (is_array($options) && countR($options)) {
                $desc['options'] = array();
                foreach ($options as $key => $title) {
                    $title = is_object($title) ? ($title->title ?? $key) : $title;
                    $desc['options'][(string) $key] = strip_tags(tr((string) $title));
                }
            }
            $res[$name] = $desc;
        }

        return $res;
    }
}
