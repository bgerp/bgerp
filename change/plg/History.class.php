<?php


/**
 * Клас 'change_plg_History' - Плъгин за логване на промяна в записите
 *
 * @category  bgerp
 * @package   change
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class change_plg_History extends core_Plugin
{
    /**
     * След дефиниране на полетата на модела
     *
     * @param core_Mvc $mvc
     */
    public static function on_AfterDescription(core_Mvc $mvc)
    {
        setPartIfNot($mvc, 'loggableFields', '');
        setPartIfNot($mvc, 'loggableAdditionalComparableFields', '');
        setPartIfNot($mvc, 'canEditcurrentversion', 'powerUser');

        $mvc->FLD('validFrom', 'datetime', 'caption=Валидност->От,input=none');
        $mvc->FLD('validTo', 'datetime', 'caption=Валидност->До,input=none');
    }


    /**
     * Преди показване на форма за добавяне/промяна
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = $data->form;
        if(isset($form->rec->id)){
            $form->FLD("newValidFrom", 'date', 'input,caption=Валидност->От,autohide');
        }
    }


    /**
     * Стойността за сравнение - формата презаписва разделителя между имейлите, а това не е промяна
     *
     * @param core_Mvc $mvc
     * @param string $field
     * @param string $value
     * @return string
     */
    private static function getComparableValue($mvc, $field, $value)
    {
        $type = $mvc->fields[$field]->type ?? null;
        if ($type instanceof type_Emails) {
            return type_Emails::fromArray(type_Emails::toArray($value, type_Emails::ALL));
        }

        return $value;
    }


    /**
     * Връща хеша на новите полета
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     * @return string
     */
    protected static function getNewRecHash($mvc, $rec, $warning = false)
    {
        // Попълване на река с наблюдаваните полета
        $fieldArr = array();
        setIfNot($loggableWarningFields, $mvc->loggableField4Warning, $mvc->loggableFields);
        $fieldsToCheck = $warning ? $loggableWarningFields : $mvc->loggableFields;
        $loggableFields = arr::make($fieldsToCheck, true);
        $exRec = ($rec->id) ? $mvc->fetch($rec->id, $loggableFields, false) : null;
        foreach ($loggableFields as $field){
            $fieldArr[$field] = property_exists($rec, $field) ? trim($rec->{$field} ?? '') : tr($exRec->{$field});
            $noArr[$field] = $fieldArr[$field];

            $fieldArr[$field] = self::getComparableValue($mvc, $field, (string) $fieldArr[$field]);
            $fieldArr[$field] = str_replace("\n\r", '', $fieldArr[$field]);
            $fieldArr[$field] = str_replace("\r\n", '', $fieldArr[$field]);
            $fieldArr[$field] = str_replace("\n", '', $fieldArr[$field]);
        }
        ksort($fieldArr);

        return md5(arr::fromArray($fieldArr));
    }


    /**
     * Връща хеша на старите полета
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     * @return string
     */
    protected static function getOldRecHash($mvc, &$rec, $warning = false)
    {
        $fieldArr = $noArr = array();
        if(isset($rec->id)){
            setIfNot($loggableWarningFields, $mvc->loggableField4Warning, $mvc->loggableFields);
            $fieldsToCheck = $warning ? $loggableWarningFields : $mvc->loggableFields;
            $loggableFields = arr::make($fieldsToCheck, true);
            $exRec = $mvc->fetch($rec->id, '*', false);
            if ($exRec) {
                foreach ($loggableFields as $field){
                    $fieldArr[$field] = self::getComparableValue($mvc, $field, trim($exRec->{$field} ?? ''));
                    $noArr[$field] = $fieldArr[$field];
                    $fieldArr[$field] = str_replace("\n\r", '', $fieldArr[$field]);
                    $fieldArr[$field] = str_replace("\r\n", '', $fieldArr[$field]);
                    $fieldArr[$field] = str_replace("\n", '', $fieldArr[$field]);
                }
            }
            $rec->_oldRec = $exRec;
        }
        ksort($fieldArr);

        return md5(arr::fromArray($fieldArr));
    }


    /**
     * Извиква се преди запис в модела
     *
     * @param core_Mvc $mvc Мениджър, в който възниква събитието
     * @param int $id Тук се връща първичния ключ на записа, след като бъде направен
     * @param stdClass $rec Съдържащ стойностите, които трябва да бъдат записани
     * @param string|array $fields Имена на полетата, които трябва да бъдат записани
     * @param string $mode Режим на записа: replace, ignore
     */
    public static function on_BeforeSave(core_Mvc $mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        $rec->_oldFieldHash = self::getOldRecHash($mvc, $rec);
    }


    /**
     * Генериране на searchKeywords когато плъгинът е ново-инсталиран на модел в който е имало записи
     */
    public static function on_AfterSetupMVC($mvc, &$res)
    {
        if(!$mvc->count("#validFrom IS NULL")) return;

        $validFromColName = str::phpToMysqlName('validFrom');
        $createdOnColName = str::phpToMysqlName('createdOn');
        $query = "UPDATE {$mvc->dbTableName} SET {$validFromColName} = {$createdOnColName} WHERE {$validFromColName} IS NULL";
        $mvc->db->query($query);
    }


    /**
     * След всеки запис в журнала
     *
     * @param core_Mvc $mvc
     * @param int      $id
     * @param stdClass $rec
     */
    public static function on_AfterSave(core_Mvc $mvc, &$id, $rec, $fields = null, $mode = null)
    {
        // Ако има промяна в наблюдаваните полета
        $newFieldHash = self::getNewRecHash($mvc, $rec);
        if(($rec->_oldFieldHash ?? null) == $newFieldHash) return;

        $rec->validFrom = !empty($rec->validFrom) ? $rec->validFrom : dt::now();
        $sync = false;
        if(!empty($rec->newValidFrom)){
            $sync = true;
        } else {
            $oldRec = $rec->_oldRec ?? null;
            $modifiedBy = $rec->modifiedBy ?? ($oldRec ? $oldRec->modifiedBy : null);
            $time = change_Setup::get('LOG_VERSION_AFTER_LAST');
            $before2hours = dt::addSecs(-1 * $time);
            if(($oldRec ? $oldRec->modifiedOn : null) < $before2hours || $modifiedBy != core_Users::getCurrent()){
                $sync = true;
            }
        }

        if(!$sync) return;
        $rec->validFrom = !empty($rec->newValidFrom) ? $rec->newValidFrom : dt::today();
        $rec->validFrom = "{$rec->validFrom} 00:00:00";

        $updateFields = array();
        $currentRecData = change_History::getCurrentRec($mvc->getClassId(), $rec->id, $rec->_oldRec ?? null, $rec, $updateFields);

        if(countR($updateFields)){
            foreach ((array)$currentRecData as $cFld => $cVal){
                $rec->{$cFld} = $cVal;
            }
            $mvc->save_($rec, $updateFields);
            $msg = "Текущият запис ще е в сила до|*: " . dt::mysql2verbal($rec->validTo, 'd.m.Y H:i');
            core_Statuses::newStatus($msg);
        } else {
            $rec->validTo = $currentRecData->validTo;
            $mvc->save_($rec, 'validFrom,validTo');
        }
    }


    /**
     * Изпълнява се след извличане на запис чрез ->fetch()
     */
    protected static function on_AfterRead($mvc, $rec)
    {
        // Ако записа е валиде до конкретна дата
        if(empty($rec->validTo)) return;
        $now = dt::now();

        // и СЕГА сме след тази дата
        if($rec->validTo <= $now){
            $updateFields = array();

            // Проверка има ли нова версия влязла в сила
            $replaceRec = change_History::getCurrentRec($mvc, $rec->id, $rec, null, $updateFields);
            if(countR($updateFields)){

                // Ако има - редактират се данните от река и се заместват
                foreach ((array)$replaceRec as $cFld => $cVal){
                    $rec->{$cFld} = $cVal;
                }

                $cancelSysUserId = false;
                if (!core_Users::isSystemUser()) {
                    core_Users::forceSystemUser();
                    $cancelSysUserId = true;
                }

                // Подмяна на записа, логване на действието
                $rec->modifiedBy = core_Users::getCurrent();
                $rec->modifiedOn = $now;
                $updateFields['modifiedOn'] = 'modifiedOn';
                $updateFields['modifiedBy'] = 'modifiedBy';
                $mvc->save_($rec, $updateFields);
                $mvc->logWrite('Сменена версия с бъдеща', $rec->id, 360, core_Users::getCurrent());

                if (cls::haveInterface('doc_FolderIntf', $mvc)) {
                    bgerp_Notifications::add("Влязла в сила версия на|*: {$mvc->getTitleById($rec->id)}", array($mvc, 'single', $rec->id), $rec->inCharge);
                }

                if($cancelSysUserId){
                    core_Users::cancelSystemUser();
                }
            }
        }
    }


    /**
     * След рендиране на единичния изглед
     *
     * @param core_Master $mvc
     * @param core_ET     $tpl
     * @param object      $data
     */
    public static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        bgerp_Notifications::clear(array($mvc, 'single', $data->rec->id));
    }


    /**
     * Изпълнява се след закачане на детайлите
     */
    public static function on_AfterAttachDetails(core_Mvc $mvc, &$res, $details)
    {
        $details = arr::make($mvc->details);
        $details['change_History'] = 'change_History';
        $mvc->details = $details;
    }


    /**
     * След подготовка на сингъла
     *
     * @param $mvc
     * @param $res
     * @param $data
     * @return void
     */
    public static function on_AfterPrepareSingle($mvc, &$res, &$data)
    {
        if($data->skip ?? null) return;

        $rec = &$data->rec;
        $row = &$data->row;

        if(isset($rec->validFrom)){
            $oneMonthAgo = dt::addMonths(-1);
            if($rec->validFrom < $oneMonthAgo || $rec->validFrom == $rec->createdOn){
                unset($row->validFrom);
            }
        }

        $loggableFields = arr::make($mvc->loggableFields, true) + arr::make($mvc->loggableAdditionalComparableFields, true);
        $loggableFields['validFrom'] = 'validFrom';
        $loggableFields['validTo'] = 'validTo';

        // Кои са избраните версии за преглед от сингъла
        $selected = change_History::getSelectedVersionsArr($mvc->getClassId(), $rec->id);

        $count = countR($selected);

        // Ако е само една
        if($count == 1){

            // Ако е текущата - нищо не се прави
            $versionId = key($selected);
            if($versionId == change_History::CURRENT_VERSION_ID) return;

            // Ако не е текущата зареждат се данните от избрания рек
            $clone = static::getVersionRec($mvc, $rec, $versionId, $loggableFields);
            $res->row = $mvc->recToVerbal($clone, arr::combine($data->singleFields, '-single'));
            $res->row->VERSION_STRING = $selected[$versionId]['verString'];
            $res->row->VERSION_STRING_HINT = tr('Показване на записа към версията от|* ') . dt::mysql2verbal($selected[$versionId]['date']);
        } elseif($count == 2) {

            // Ако има избрани две различни версии
            $firstVersionId = key($selected);
            $lastVersionId = key(array_slice($selected, -1, 1, true));

            if($firstVersionId == $lastVersionId) return;

            // Подготвят се записите спрямо версиите от историята
            $firstRec = static::getVersionRec($mvc, $rec, $firstVersionId, $loggableFields);
            $lastRec = static::getVersionRec($mvc, $rec, $lastVersionId, $loggableFields);

            // Подготвяне на вербалните данни на двете версии
            $mvc->prepareSingleFields($data);
            $data->singleFields['-compare'] = true;
            $firstRow = $mvc->recToVerbal($firstRec, arr::combine($data->singleFields, '-single'));
            $lastRow = $mvc->recToVerbal($lastRec, arr::combine($data->singleFields, '-single'));

            // Сравняват се двата варианта
            foreach ($loggableFields as $fld){
                $firstVal = $firstRow->{$fld} ?? null;
                $lastVal = $lastRow->{$fld} ?? null;
                $newFieldVal = lib_Diff::getDiff($firstVal, $lastVal);

                // Добавяне на pending полетата от новия запис
                if ($firstVal instanceof core_ET) {
                    $newFieldVal = new ET($newFieldVal);
                    foreach ((array) ($firstVal->pending ?? null) as $pending) {
                        $newFieldVal->addSubstitution($pending->str, $pending->place, $pending->once, $pending->mode);
                    }
                }

                // Добавяне на pending полетата от стария запис
                if ($lastVal instanceof core_ET) {
                    $newFieldVal = new ET($newFieldVal);
                    foreach ((array) ($lastVal->pending ?? null) as $pending) {
                        $newFieldVal->addSubstitution($pending->str, $pending->place, $pending->once, $pending->mode);
                    }
                }

                $res->row->{$fld} = $newFieldVal;
                $res->row->VERSION_STRING = $selected[$firstVersionId]['verString'] . "/" . $selected[$lastVersionId]['verString'];
                $res->row->VERSION_STRING_HINT = tr('Сравняване на версиите|*: ') . dt::mysql2verbal($selected[$firstVersionId]['date']) . " - " . dt::mysql2verbal($selected[$lastVersionId]['date']);
            }
        } else {
            if(!empty($rec->validTo)){
                $res->row->VALID_TO_HINT = ht::createImg(array('title' => "Има нова версия, влизаща в сила от|*: {$res->row->validTo}", 'src' => sbf('img/32/clock_history.png', '')));
            }
        }
    }


    /**
     * Връща клонинг на записа с подменени полета от версията
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     * @param int $versionId
     * @param array $fields
     * @return stdClass
     */
    private static function getVersionRec($mvc, $rec, $versionId , $fields)
    {
        $clone = clone $rec;
        $versionRec = ($versionId == change_History::CURRENT_VERSION_ID) ? $rec : change_History::fetch($versionId);
        if (empty($versionRec)) {
            
            return $clone;
        }
        
        foreach ($fields as $fld){
            $clone->{$fld} = ($versionId == change_History::CURRENT_VERSION_ID) ? ($versionRec->{$fld} ?? null) : (is_object($versionRec->data) && property_exists($versionRec->data, $fld) ? $versionRec->data->{$fld} : ($versionRec->{$fld} ?? null));
        }

        return $clone;
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     *
     * Забранява изтриването на вече използвани сметки
     *
     * @param core_Mvc      $mvc
     * @param string        $requiredRoles
     * @param string        $action
     * @param stdClass|NULL $rec
     * @param int|NULL      $userId
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if($action == 'editcurrentversion' && isset($rec)){
            if(!$mvc->haveRightFor('edit', $rec->id)){
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * Извиква се преди изпълняването на екшън
     *
     * @param core_Mvc $mvc
     * @param mixed    $res
     * @param string   $action
     */
    public static function on_BeforeAction($mvc, &$res, $action)
    {
        if($action == 'editcurrentversion'){
            $mvc->requireRightFor('editcurrentversion');
            expect($id = Request::get('id', 'int'));
            expect($rec = $mvc->fetch($id));
            $mvc->requireRightFor('editcurrentversion', $rec);

            $form = cls::get('core_Form');
            $form->title = "Промяна на валидността на текущата версия|* " . $mvc->getFormTitleLink($rec->id);
            $validTo = !empty($rec->validTo) ? dt::mysql2verbal($rec->validTo, 'd.m.y') : '|сега|*';
            $form->FLD('validFrom', 'date', "caption=Валидно от,unit=до| {$validTo}");
            $date = date('Y-m-d', strtotime($rec->validFrom));
            $form->setDefault('validFrom', $date);

            $versions = array();
            $vQuery = change_History::getQuery();
            $vQuery->where("#classId = {$mvc->getClassId()} AND #objectId = {$rec->id} AND #state != 'rejected'");
            $vQuery->show('id,validFrom,validTo');
            $vQuery->orderBy("validFrom", 'ASC');
            while($vRec = $vQuery->fetch()) {
                $versions[dt::mysql2timestamp($vRec->validFrom)] = $vRec;
            }

            $data = self::getPrevAndNextByDate($versions, $rec->validFrom);
            $info = '';
            if(!empty($data['prev'])){
                $prevValidFromVerbal = dt::mysql2verbal($data['prev']->validFrom, 'd.m.Y');
                $info .= "|Предишна версия от|*: <b>{$prevValidFromVerbal}</b>";
            }

            if(!empty($data['next'])){
                $nextValidFromVerbal = dt::mysql2verbal($data['next']->validFrom, 'd.m.y');
                $info .= (!empty($info) ? "<br>" : "") . "|Следваща версия от|*: <b>{$nextValidFromVerbal}</b>";
            }

            if(!empty($info)){
                $form->info .= "<div class='formNotice'>" . tr($info) . '</div>';
            }

            $form->input();

            if ($form->isSubmitted()) {
                $formRec = $form->rec;
                $newValidFrom = "{$formRec->validFrom} 00:00:00";

                if (!empty($data['prev'])) {
                    $prevCompareDate = date('Y-m-d 00:00:00', strtotime($data['prev']->validFrom));
                    if ($newValidFrom <= $prevCompareDate) {
                        $prevValidFromVerbal = dt::mysql2verbal($data['prev']->validFrom, 'd.m.y');
                        $form->setError('validFrom', "Новата валидност трябва да е по-голяма от валидността на предишната версия|*: <b>{$prevValidFromVerbal}</b>");
                    }
                }

                if (strtotime($newValidFrom) > strtotime(dt::today() . ' 00:00:00')) {
                    $form->setError('validFrom', "Валидността на текущата версия не може да е в бъдещето|*!");
                }

                if(!$form->gotErrors()){
                    $rec->validFrom = $newValidFrom;
                    $mvc->save_($rec, 'validFrom');

                    if (!empty($data['prev'])) {
                        $data['prev']->validTo = $newValidFrom;
                        cls::get('change_History')->save_($data['prev'], 'validTo');
                    }

                    $newValidFromVerbal = dt::mysql2verbal($newValidFrom, 'd.m.y');
                    $mvc->logWrite("Промяна на валидността на текущия запис", $rec->id);
                    followRetUrl(null, "Текущата версия е с нова валидност от|*: <b>{$newValidFromVerbal}</b>");
                }
            }

            // Добавяне на бутони
            $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon = img/16/disk.png, title = Запис на документа');
            $form->toolbar->addBtn('Отказ', getRetUrl(), 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');

            // Записваме, че потребителя е разглеждал този списък
            $mvc->logInfo('Преглед на формата за промяна на валидност на текущата версия');
            $res = $mvc->renderWrapping($form->renderHtml());

            return false;
        }
    }


    /**
     * Връща:
     * - 'prev' => записът с най-голям key < подадената дата
     * - 'next' => записът с най-малък key > подадената дата
     *
     * Ако липсва такъв запис, стойността е null
     *
     * @param array $items Масив, сортиран по key във възходящ ред
     * @param string $dateTime Дата във формат datetime string
     * @return array{prev:?stdClass,next:?stdClass}
     */
    public static function getPrevAndNextByDate(array $items, string $dateTime): array
    {
        $targetTs = strtotime($dateTime);

        $prev = null;
        $next = null;
        foreach ($items as $ts => $row) {
            $ts = (int) $ts;

            if ($ts < $targetTs) {
                $prev = $row;
                continue;
            }

            if ($ts > $targetTs) {
                $next = $row;
                break;
            }

            // ако ts == targetTs, не го взимаме нито за prev, нито за next
        }

        return array('prev' => $prev, 'next' => $next);
    }
}