<?php

/**
 *
 *
 * @category  bgerp
 * @package   support
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2013 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class support_Systems extends core_Master
{
    /**
     * За конвертиране на съществуващи MySQL таблици от предишни версии
     */
    public $oldClassName = 'issue_Systems';


    /**
     * Заглавие на модела
     */
    public $title = 'Поддържани системи';


    public $singleTitle = 'Система';


    /**
     * Път към картинка 16x16
     */
    public $singleIcon = 'img/16/system-monitor.png';


    /**
     * Шаблон за единичния изглед
     */
    public $singleLayoutFile = 'support/tpl/SingleLayoutSystem.shtml';


    /**
     * Кой има право да променя?
     */
    public $canEdit = 'admin, support';


    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'admin, supportMaster';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'support, ceo, admin';


    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'powerUser';


    /**
     * Необходими роли за оттегляне на документа
     */
    public $canReject = 'admin, supportMaster';


    /**
     * Кой има право да го изтрие?
     */
    public $canDelete = 'no_one';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'support_Wrapper, doc_FolderPlg, plg_Created, plg_Rejected, doc_plg_CanSelectSteps, plg_RowTools2, plg_Search, plg_State, plg_Modified';


    /**
     * Да се създаде папка при създаване на нов запис
     */
    public $autoCreateFolder = 'instant';


    /**
     * Интерфейси, поддържани от този мениджър
     */
    public $interfaces = 'doc_FolderIntf, support_IssueIntf, fileman_CameraIntf';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'name=Система, prototype, folderId, description';


    /**
     * Кои документи могат да се добавят като бързо бутони
     */
    public $defaultDefaultDocuments = 'cal_Tasks';


    /**
     * Полето в което автоматично се показват иконките за редакция и изтриване на реда от таблицата
     */
    public $rowToolsField = 'id';


    /**
     * Хипервръзка на даденото поле и поставяне на икона за индивидуален изглед пред него
     */
    public $rowToolsSingleField = 'name';


    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'name, description, defaultTitle';


    /**
     * Кое поле да се използва за линк към нишките на папката
     */
    public $listFieldForFolderLink = 'folder=Папка';


    /**
     * Кои полета от листовия изглед да се скриват ако няма записи в тях
     */
    public $hideListFieldsIfEmpty = 'prototype';


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('name', 'varchar', 'caption=Наименование,mandatory, width=100%');
        $this->FLD('prototype', 'key(mvc=support_Systems, select=name, allowEmpty)', 'caption=Прототип, width=100%');
        $this->FLD('description', 'richtext(rows=10,bucket=Support)', 'caption=Описание');
        $this->FLD('allowedTypes', 'keylist(mvc=support_IssueTypes, select=type)', 'caption=Сигнали->Използвани, width=100%, maxColumns=3');
        $this->FLD('defaultType', 'key(mvc=support_IssueTypes, select=type, allowEmpty)', 'caption=Сигнали->По подразбиране');
        $this->FLD('addFromEveryOne', 'enum(no=Не,yes=Да)', 'caption=Добавяне от външната част->Избор, removeAndRefreshForm=defaultTitle|addContragentValues');
        $this->FLD('defaultTitle', 'varchar', 'caption=Заглавие на формата->Заглавие, input=none');
        $this->FLD('defaultTitleEn', 'varchar', 'caption=Заглавие на формата->Английски||English, input=none,autohide');
        $this->FLD('addContragentValues', 'enum(mandatory=Задължително, yes=Да, no=Не)', 'caption=Попълване на контрагент данни от нерегистрирани->Избор, input=none');
        $this->FLD('showConsumptionBtnsInSupportTask', 'enum(auto=Автоматично,firstRow=На първи ред,secondRow=На втори ред,no=Скриване)', 'caption=Бутони за влагане/връщане в сигналите->Избор,notNull,value=auto');

        // Varchar запазва режима и когато доставчикът на оценката е изключен.
        $this->FLD('reviewMode', 'varchar(32)', 'caption=Публичен отзив||Public review->Покана||Invitation,value=off,notNull,mandatory,silent,refreshForm,class=w100');
        $this->FLD('reviewUrl', 'url', 'caption=Публичен отзив||Public review->Връзка||URL,input=none');
        $this->FLD('reviewButtonBg', 'varchar(128)', 'caption=Публичен отзив||Public review->Бутон BG||Button BG,input=none');
        $this->FLD('reviewButtonEn', 'varchar(128)', 'caption=Публичен отзив||Public review->Бутон EN||Button EN,input=none');
        $this->FLD('reviewTextBg', 'text(rows=3)', 'caption=Публичен отзив||Public review->Покана BG||Invitation BG,input=none');
        $this->FLD('reviewTextEn', 'text(rows=3)', 'caption=Публичен отзив||Public review->Покана EN||Invitation EN,input=none');
        $this->setOptions('reviewMode', $this->getReviewModes());

        $this->setDbUnique('name');
    }


    /**
     * Връща масив с всички типове на системата и на родителите
     *
     * @param int|array $id
     *
     * @return array
     */
    public static function getAllowedFieldsArr($id)
    {
        if (is_array($id)) {
            $allSystemsArr = $id;
        } else {
            $allSystemsArr = support_Systems::getSystems($id);
        }

        // Запитване за извличане на системите
        $sQuery = support_Systems::getQuery();

        // Обхождаме всики наследени системи
        foreach ($allSystemsArr as $allSystemId) {

            // Добавяме OR
            $sQuery->orWhere($allSystemId);
        }

        $allowedTypes = null;

        // Обхождаме всички открити записи
        while ($sRec = $sQuery->fetch()) {

            // Обединяваме всички позволени типове
            $allowedTypes = keylist::merge($sRec->allowedTypes, $allowedTypes);
        }

        $allowedTypesArr = keylist::toArray($allowedTypes);

        return $allowedTypesArr;
    }


    /**
     * Връща всички системи и компоненти, които се използват
     *
     * @param int $systemId - id на система
     *
     * @return array $arr - Масив с всички системи
     */
    public static function getSystems($systemId)
    {
        $arr = array();

        // Ако не е зададена система връщаме
        if (!$systemId) {

            return $arr;
        }

        // Добавяме в масива
        $arr[$systemId] = $systemId;

        // Вземаме записа
        $sRec = static::fetch($systemId);

        // Ако има прототип
        if (!empty($sRec->prototype)) {

            // Вземаме системата
            $arr += static::getSystems($sRec->prototype);
        }

        return $arr;
    }


    /**
     * Извиква се след конвертирането на реда ($rec) към вербални стойности ($row)
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec)
    {
        // Ако имаме създадена папка
        if ($rec->folderId) {

            // Записите за папката
            $folderRec = doc_Folders::fetch($rec->folderId);

            // Вземаме линка към папката
            $row->folderId = doc_Folders::recToVerbal($folderRec)->title;
        } else {

            // Заглавието на папката
            $title = $mvc->getFolderTitle($rec->id);

            // Добавяме бутон за създаване на папка
            $row->folderId = ht::createBtn(
                'Папка',
                array($mvc, 'createFolder', $rec->id),
                "Наистина ли желаете да създадете папка за документи към|* \"{$title}\"?",
                             false,
                'ef_icon = img/16/folder_new.png'
            );
        }

        if (($rec->addFromEveryOne ?? null) == 'yes') {
            $row->linkFromOutside = "<div onmouseup='selectInnerText(this);'>" . toUrl(array('cal_Tasks', 'New', $rec->id), 'absolute') . "</div>";
        }

        $row->reviewMode = $mvc->getReviewModes()[!empty($rec->reviewMode) ? $rec->reviewMode : 'off']
            ?? tr('Недостъпен режим||Unavailable mode');
        if (empty($rec->reviewMode) || $rec->reviewMode === 'off') {
            foreach (array('reviewUrl', 'reviewButtonBg', 'reviewButtonEn', 'reviewTextBg', 'reviewTextEn') as $field) {
                unset($row->{$field});
            }
        }
    }


    /**
     * Интерфейсен метод за определяне името на папката
     */
    public function getFolderTitle($id)
    {
        $rec = self::fetch($id);

        $title = tr('Поддръжка на') . ' "' . self::getVerbal($rec, 'name') . '"';

        return $title;
    }


    /**
     * След създаване на папка, сменяма състоянието на активно
     */
    public function on_AfterForceCoverAndFolder($mvc, &$folderId, &$rec, $bForce = true)
    {
        $rec->state = 'active';
        $mvc->save($rec, 'state');
    }


    /**
     * Извиква се след изчисляването на необходимите роли за това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'edit') {
            if (($rec->state ?? null) == 'active') {
//                $requiredRoles = 'no_one';
            }
        }

        // Ако листваме
        if ($action == 'list') {

            // Ако е активен
            if (($rec->state ?? null) == 'active') {

                // Ако няма папка
                if (!$folderId = $rec->folderId) {

                    // Вземаме id' то на папката
                    $folderId = support_Systems::forceCoverAndFolder($rec);
                }

                // Проверяваме дали имаме права в папката
                if (!doc_Folders::haveRightFor('single', $folderId, $userId)) {

                    // Ако няма права в папката няма права и за листване
                    $requiredRoles = 'no_one';
                }
            }
        }
    }


    /**
     * Връща масив с допустимите системи
     *
     * @param core_Users $userId - id' то на потребителя
     *
     * @return array $accessedArr - Масив с допустимите ситеми
     */
    public static function getAccessed($userId = null)
    {
        // Масив с допустимите
        $accessedArr = array();

        $query = static::getQuery();

        // Обхождаме записите
        while ($rec = $query->fetch()) {

            // Ако има права за листване
            if (support_Systems::haveRightFor('list', $rec, $userId)) {

                // Добавяме към допустимите
                $accessedArr[$rec->id] = support_Systems::getVerbal($rec, 'name');
            }
        }

        return $accessedArr;
    }


    public static function on_AfterInputEditForm($mvc, $form)
    {
        $id = $form->rec->id ?? null;
        $prototype = $form->rec->prototype ?? null;
        $allowedTypes = $form->rec->allowedTypes ?? null;
        $defaultType = $form->rec->defaultType ?? null;

        if ($form->isSubmitted() && haveRole('admin, supportMaster')) {
            $mode = $form->rec->reviewMode ?? 'off';
            $modes = $mvc->getReviewModes();
            $old = $id ? $mvc->fetch($id) : null;
            if (!isset($modes[$mode]) && $mode !== ($old->reviewMode ?? null)) {
                $form->setError('reviewMode', 'Неподдържан режим на поканата||Unsupported invitation mode');
            }
            if ($mode !== 'off' && !support_ReviewInvitation::isValidUrl($form->rec->reviewUrl ?? '')) {
                $form->setError('reviewUrl', 'Въведете пълна HTTP или HTTPS връзка||Enter a complete HTTP or HTTPS URL');
            }
        }

        // Ако формата е изпратена успешно
        if ($form->isSubmitted()) {

            // Ако е въведен прототип
            if ($id) {

                // Ако сме избрали протип на същата система
                if ($prototype == $id) {

                    // Сетваме грешката
                    $form->setError('prototype', 'Не може да се използва същата система.');
                }
            }

            // Ако сме избрали прототип
            if (!$prototype) {

                // Ако не сме избрали тип
                if (!$allowedTypes) {

                    // Сетваме грешка, ако няма родител и няма позволен тип
                    $form->setError('allowedTypes', "Ако не сте избрали '{$form->fields['prototype']->caption}', трябва да изберете тип.");
                }
            } else {

                // Вземаме всички прототипи
                $prototypesArr = static::getSystems($prototype);

                // Ако сме избрали за прототип някой от наследниците
                if (!empty($prototypesArr[$id])) {

                    // Сетваме грешка
                    $form->setError('prototype', 'Не може да се използва наследника като родител.');
                }
            }
        }

        if ($form->isSubmitted()) {
            if ($defaultType) {
                $parentAllowed = '';
                if ($prototype) {
                    $parentAllowed = $mvc->getAllowedFieldsArr($prototype);
                }

                $allAllowed = type_Keylist::merge($parentAllowed, $allowedTypes);

                if (!type_Keylist::isIn($defaultType, $allAllowed)) {
                    $form->setError('defaultType', 'Сигналът по подразбиране трябва да е добавен в използвани');
                }
            }
        }
    }


    /**
     * Модифициране на edit формата
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $data
     */
    public static function on_AfterPrepareEditForm($mvc, &$res, $data)
    {
        $form = &$data->form;

        // Ако сме в тесен режим
        if (Mode::is('screenMode', 'narrow')) {

            // Да има само 1 колони
            $form->setField('allowedTypes', array('maxColumns' => 1));
        }

        $query = support_IssueTypes::getQuery();
        $options = array();
        while ($rec = $query->fetch("#state = 'active'")) {
            $options[$rec->id] = $rec->type;
        }

        $form->setSuggestions('allowedTypes', $options);
        $form->input('addFromEveryOne');

        if (($form->rec->addFromEveryOne ?? null) == 'yes') {
            $form->setField('defaultTitle', array('input' => 'input'));
            $form->setField('defaultTitleEn', array('input' => 'input'));
            $form->setField('addContragentValues', array('input' => 'input'));
        }

        $form->setField('steps', 'caption=Настройки на сигналите в системата->Етапи');
        $form->setField('addSubSteps', 'caption=Настройки на сигналите в системата->Добави подетапи');

        $modes = $mvc->getReviewModes();
        if (empty($form->rec->reviewMode)) {
            $form->rec->reviewMode = 'off';
        }
        $mode = $form->rec->reviewMode;
        if (!isset($modes[$mode])) {
            $modes[$mode] = tr('Недостъпен модул за оценка||Evaluation module unavailable');
            $form->info = ($form->info ?? '') . tr('|*<p>|Поканата няма да се показва, докато модулът за оценка е недостъпен.||The invitation is disabled while the evaluation module is unavailable.|*</p>');
        }
        $form->setOptions('reviewMode', $modes);
        $form->input('reviewMode', 'silent');
        if (($form->rec->reviewMode ?? 'off') !== 'off') {
            $form->setField('reviewUrl,reviewButtonBg,reviewButtonEn,reviewTextBg,reviewTextEn', 'input=input,mandatory');
        }
        self::preserveReviewFormFields($mvc, $form, array('reviewUrl', 'reviewButtonBg', 'reviewButtonEn', 'reviewTextBg', 'reviewTextEn'));

        if(!haveRole('admin, supportMaster')){
            $form->info = tr("|*<div class='formCustomInfo'><b>Може да редактирате само полетата за достъп|*!</b></div>");

            $form->setReadOnly('name');
            $fieldsToHide = $form->selectFields("#input != 'hidden' AND #input != 'none' AND #name != 'inCharge' AND #name != 'access' AND #name != 'shared' AND #name != 'name'");
            $fieldsToHide = array_keys($fieldsToHide);
            foreach ($fieldsToHide as $field) {
                $form->setField($field, 'input=none');
            }
        }
    }


    /** Запазва временните настройки при скриване, без да ги валидира или записва. */
    public static function preserveReviewFormFields($mvc, $form, $fields)
    {
        if (!haveRole('admin, supportMaster')) {
            return;
        }
        $refresh = ($form->cmd ?? null) === 'refresh';
        $stored = $refresh && !empty($form->rec->id) ? $mvc->fetch((int) $form->rec->id) : null;
        foreach ($fields as $name) {
            $draft = $name . 'FormValue';
            $value = Request::get($name) ?? Request::get($draft) ?? $form->rec->{$name} ?? $stored->{$name} ?? null;
            if ($value === null || !is_scalar($value)) {
                continue;
            }
            if (($form->fields[$name]->input ?? null) === 'none') {
                $form->FNC($draft, 'text', 'input=hidden');
                $form->setDefault($draft, $value);
            } elseif ($refresh) {
                $form->setDefault($name, $value);
            }
        }
    }


    /** Режимите с оценка се добавят от незадължителни плъгини. */
    public function getReviewModes_()
    {
        return array('off' => tr('Изключено||Disabled'), 'always' => tr('Винаги за външни посетители||Always for external visitors'));
    }


    /**
     * След подготовка на тулбара на единичен изглед.
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $data->rec->allowedTypes = type_Keylist::fromArray($mvc->getAllowedFieldsArr($data->rec->id));
    }


    /**
     * Какви видове ресурси може да се добавят към модела
     *
     * @param stdClass $rec
     *
     * @return array - празен масив ако няма позволени ресурси
     *               ['assets'] - оборудване
     *               ['hr']     - служители
     */
    public function getResourceTypeArray_($rec)
    {
        return arr::make('assets', true);
    }


    /**
     * Променяме данните, които да се показват в ресурсите
     *
     * @param support_Systems $mvc
     * @param stdClass        $data
     * @param string          $detailName
     */
    public static function on_AfterPrepareResourceData($mvc, $data, $detailName)
    {
        if ($detailName != 'planning_AssetResources') {

            return ;
        }

        $priorityLevelMap = array('normal' => 1, 'low' => 2, 'high' => 3, 'critical' => 4);

        $folderId = $data->masterData->rec->folderId;

        $detailInst = cls::get($detailName);

        $Tasks = cls::get('cal_Tasks');
        $taskField = $Tasks->driverClassField;
        $supportTaskId = support_TaskType::getClassId();

        $assertResourceArr = array();
        if (doc_Folders::haveRightFor('single', $folderId)) {
            $tQuery = cal_Tasks::getQuery();
            $tQuery->where(array("#folderId = '[#1#]'", $folderId));
            $tQuery->where(array("#{$taskField} = '[#1#]'", $supportTaskId));

            $tLastQuery = clone $tQuery;

            $tQuery->EXT('threadState', 'doc_Threads', 'externalName=state,externalKey=threadId');
            $tQuery->where("#threadState = 'opened'");

            while ($tRec = $tQuery->fetch()) {
                $resourceId = (int) $tRec->assetResourceId;
                if (!isset($assertResourceArr[$resourceId])) {
                    $assertResourceArr[$resourceId] = array('openedCnt' => 0, 'priority' => null, 'modifiedOn' => null, 'modifiedBy' => null);
                }
                $assertResourceArr[$resourceId]['openedCnt']++;

                if (!$assertResourceArr[$resourceId]['priority']) {
                    $assertResourceArr[$resourceId]['priority'] = $tRec->priority;
                } else {
                    $maxPriorityVal = $priorityLevelMap[$assertResourceArr[$resourceId]['priority']];
                    $currPriorityVal = $priorityLevelMap[$tRec->priority];
                    if ($currPriorityVal > $maxPriorityVal) {
                        $assertResourceArr[$resourceId]['priority'] = $tRec->priority;
                    }
                }
            }

            while ($tLastRec = $tLastQuery->fetch()) {
                $resourceId = (int) $tLastRec->assetResourceId;
                if (!isset($assertResourceArr[$resourceId])) {
                    $assertResourceArr[$resourceId] = array('openedCnt' => 0, 'priority' => null, 'modifiedOn' => null, 'modifiedBy' => null);
                }
                if ($assertResourceArr[$resourceId]['modifiedOn'] < $tLastRec->modifiedOn) {
                    $assertResourceArr[$resourceId]['modifiedOn'] = $tLastRec->modifiedOn;
                    $assertResourceArr[$resourceId]['modifiedBy'] = $tLastRec->modifiedBy;
                }
            }
        }

        // Ресурс, когато няма избран
        if (isset($assertResourceArr[0])) {
            $data->rows[0] = new stdClass();
            $data->rows[0]->code = '';
            $data->rows[0]->name = tr('Без ресурс');
            $data->rows[0]->ROW_ATTR = array('class' => 'state-active');
        }

        foreach ((array) $data->rows as $id => $row) {
            $resourceData = $assertResourceArr[$id] ?? array('openedCnt' => 0, 'priority' => null, 'modifiedOn' => null, 'modifiedBy' => null);
            $nameLink = ($row->code ?? '') . ' ';
            if ($id) {
                $nameLink .= str::limitLen(type_Varchar::escape($data->recs[$id]->name), 32);
                $urlArr = $detailInst->getSingleUrlArray($id);
            } else {
                $nameLink = $row->name;
                $urlArr = array();
            }

            $nameLink = ht::createLink($nameLink, $urlArr, null, array('ef_icon' => $detailInst->getIcon($id)));

            $row->name = '';
            $row->btns = '';
            $listUrl = array();
            if (!$mvc->haveRightFor('single', $data->masterData->rec)) {
                continue;
            }

            // Бутон за нов сигнал към съответния ресурс
            if (cal_Tasks::haveRightFor('add')) {
                $row->btns .= ht::createLink('', array($Tasks, 'add', $taskField => $supportTaskId, 'folderId' => $folderId, 'assetResourceId' => $id, 'ret_url' => true), false, array('ef_icon' => 'img/16/support.png', 'title' => 'Създаване на сигнал'));
            }

            if (cal_Tasks::haveRightFor('listsupporttasks')) {
                if ($id) {
                    $search = $data->recs[$id]->code . ' ' . $data->recs[$id]->name;
                } else {
                    $search = cls::get('cal_Tasks')->withoutResStr;
                }

                $folderId = $data->masterMvc->fetchField($data->masterData->rec->id, 'folderId');
                $listUrl = array('cal_Tasks', 'listsupporttasks', 'folder' => $folderId, 'assetResourceId' => $id);
            }

            // Бутон към филтриране на изгледа и броя на отворените нишки
            if ($resourceData['openedCnt']) {
                $class = $resourceData['priority'] . '_priority';
                $opendCntLink = ht::createLink($resourceData['openedCnt'], $listUrl, false, array('title' => 'Разглеждане на сигналите'));
                $row->btns .= "<span class='systemFlag {$class}'>{$opendCntLink}</span>";
            } else {
                $row->btns .= ht::createLink('', $listUrl, false, array('ef_icon' => 'img/16/page_white_text.png', 'title' => 'Разглеждане на сигналите'));
            }

            // Времето на последната промяна
            if ($resourceData['modifiedOn']) {
                $row->modified = dt::mysql2verbal($resourceData['modifiedOn'], 'smartTime');
                $row->modified .= ' ' . tr('от') . ' ' . crm_Profiles::createLink($resourceData['modifiedBy']);
            }

            $row->_modifiedOnOrder = $resourceData['modifiedOn'];
            $row->name .= $nameLink;
        }

        core_Array::sortObjects($data->rows, '_modifiedOnOrder', 'desc');
        $data->listFields = arr::make($data->listFields);
        unset($data->listFields['code']);
        unset($data->listFields['created']);
        $data->listFields['modified'] = 'Последно';
        $data->listTableMvc->FNC('btns', 'varchar', 'tdClass=leftCol');
        arr::placeInAssocArray($data->listFields, array('btns' => 'Сигнали'), null, 'groupId');
    }


    /**
     * Сигнал за поддръжка от снимка
     *
     * @see fileman_CameraIntf
     */
    public function getCameraActions()
    {
        if (!self::getSystemsForSignal()) return array();

        return array('signal' => array('title' => 'Сигнал за поддръжка||Support issue', 'icon' => 'img/16/support.png',
            'url' => array($this, 'newSignal', 'fh' => fileman_Camera::FILE), 'order' => 20));
    }


    /**
     * Системите, в които текущият потребител може да пусне сигнал
     *
     * @return array - id => име
     */
    private static function getSystemsForSignal()
    {
        $res = array();
        if (!cal_Tasks::haveRightFor('add')) return $res;

        $query = self::getQuery();
        $query->where("#state != 'rejected' AND #folderId IS NOT NULL");
        $query->orderBy('name');
        while ($rec = $query->fetch()) {
            if (doc_Folders::haveRightFor('single', $rec->folderId) && cal_Tasks::haveRightFor('add', (object) array('folderId' => $rec->folderId))) {
                $res[$rec->id] = $rec->name;
            }
        }

        return $res;
    }


    /**
     * Избор на система за сигнал със снимка. При само една достъпна се отваря направо сигналът
     */
    public function act_NewSignal()
    {
        requireRole('powerUser');
        $systems = self::getSystemsForSignal();
        expect($systems, 'Няма система за поддръжка, в която да пуснете сигнал');
        $lastKey = 'supportLastSignalSystem|' . core_Users::getCurrent();

        $form = cls::get('core_Form');
        $form->title = 'Сигнал за поддръжка||Support issue';
        $form->FNC('fh', 'varchar(255)', 'input=hidden,silent');
        $form->FNC('systemId', 'int(maxRadio=30,columns=1)', 'caption=Система,input,mandatory');
        $form->setOptions('systemId', $systems);
        $form->input(null, 'silent');
        $last = core_Permanent::get($lastKey);
        $form->setDefault('systemId', isset($systems[$last]) ? $last : key($systems));
        $form->input();

        if (countR($systems) == 1 || $form->isSubmitted()) {
            $systemId = countR($systems) == 1 ? key($systems) : $form->rec->systemId;
            expect(isset($systems[$systemId]));
            core_Permanent::set($lastKey, $systemId, 60 * 24 * 365);

            return new Redirect(array('cal_Tasks', 'add', cls::get('cal_Tasks')->driverClassField => support_TaskType::getClassId(),
                'folderId' => self::fetchField($systemId, 'folderId'), 'fh' => $form->rec->fh ?? null));
        }

        $form->toolbar->addSbBtn('Напред||Next', 'default', 'id=save, class=btn-next fright, ef_icon=img/16/arrow_right.png');
        $form->toolbar->addBtn('Отказ', getRetUrl() ?: array('fileman_Camera'), 'ef_icon=img/16/close-red.png');

        return $this->renderWrapping($form->renderHtml());
    }
}
