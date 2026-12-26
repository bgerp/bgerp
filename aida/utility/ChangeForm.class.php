<?php


/**
 * Формата и записът на действието "Промяна" (change_Plugin) извън екрана
 *
 * Ползва методите на change_Plugin, когато bgERP ги има; за по-стар bgERP
 * изпълнява тяхно копие.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_ChangeForm
{
    /**
     * Подготвя формата за промяна като change_Plugin::prepareChangeForm()
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     *
     * @return array полетата, чиито промени се записват в лога
     */
    public static function prepare($mvc, $data)
    {
        if (method_exists('change_Plugin', 'prepareChangeForm')) {
            return change_Plugin::prepareChangeForm($mvc, $data);
        }

        $data->action = 'changefields';
        $mvc->prepareEditForm($data);
        $form = $data->form;

        $allowedFieldsArr = change_Plugin::getAllowedFields($form, $mvc->changableFields ?? null);
        expect(countR($allowedFieldsArr));

        foreach ($allowedFieldsArr + array('version' => 'version') as $f) {
            expect(is_object($form->fields[$f] ?? null), "Липсващо поле '{$f}'", $form->fields);
            $form->fields[$f]->input = 'input';
        }

        return $allowedFieldsArr;
    }


    /**
     * Записва промените като нова подверсия с лог, като change_Plugin::saveChanges()
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec              записът преди промяната
     * @param stdClass $fRec             записът от формата
     * @param array    $fieldsArrLogSave полетата за лога (от prepare)
     *
     * @return bool дали има записана промяна
     */
    public static function save($mvc, $rec, $fRec, $fieldsArrLogSave)
    {
        if (method_exists('change_Plugin', 'saveChanges')) {
            return (bool) change_Plugin::saveChanges($mvc, $rec, $fRec, $fieldsArrLogSave);
        }

        if (($rec->version ?? null) === null && ($rec->subVersion ?? null) === null) {
            $rec->version = 0;
            $rec->subVersion = 1;
        }

        if (empty($fRec->version)) {
            $fRec->version = '0';
        }

        if ((string) $fRec->version != (string) ($rec->version ?? null)) {
            // Смяна на версията: подверсията продължава от последната за тази версия
            $fRec->__noChange = false;
            $lastSubVersionsArr = !empty($rec->id) ? change_Log::getLastSubVersionsArr($mvc, $rec->id) : array();
            $subVersion = $lastSubVersionsArr[$fRec->version] ?? 0;
        } else {
            $subVersion = $rec->subVersion ?? 0;
        }

        if ($fRec->__noChange ?? false) {
            return false;
        }

        $fRec->subVersion = $subVersion + 1;
        $mvc->invoke('AfterInputChanges', array($rec, $fRec));

        $fRec->changeModifiedBy = null;
        $fRec->changeModifiedOn = null;
        $mvc->save($fRec);
        $mvc->logInAct('Промяна', $fRec);

        $savedRecsArr = change_Log::create($mvc->className, $fieldsArrLogSave, $rec, $fRec);
        $mvc->invoke('AfterSaveLogChange', array($savedRecsArr));

        return true;
    }
}
