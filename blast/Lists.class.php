<?php


/**
 * Клас 'blast_Lists' -
 *
 * Списъци за масово разпращане
 *
 *
 * @category  bgerp
 * @package   blast
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Списъци с контакти
 */
class blast_Lists extends core_Master
{
    /**
     * Име на папката по подразбиране при създаване на нови документи от този тип.
     * Ако стойноста е 'FALSE', нови документи от този тип се създават в основната папка на потребителя
     */
    public $defaultFolder = 'Списъци за разпращане';
    
    
    /**
     * Записите от кои детайли на мениджъра да се клонират, при клониране на записа
     *
     * @see plg_Clone
     */
    public $cloneDetails = 'blast_ListDetails';
    
    
    /**
     * Кой има право да клонира?
     */
    public $canClonerec = 'ceo, blast, admin';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'blast_Wrapper,plg_RowTools2,doc_DocumentPlg, plg_Search, 
                     bgerp_plg_Blank, plg_Clone, doc_SharablePlg, change_Plugin';
    
    
    /**
     * Кой може да вижда прайвит сингъла?
     */
    public $canViewpsingle = 'ceo, blast';
    
    
    /**
     * Дали може да бъде само в началото на нишка
     */
    public $onlyFirstInThread = true;
    
    
    /**
     * Заглавие
     */
    public $title = 'Списъци за изпращане на циркулярни имейли, писма, SMS-и, факсове и др.';
    
    
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Списък с контакти';
    
    
    /**
     * Какви интерфейси поддържа този мениджър
     */
    public $interfaces = 'bgerp_PersonalizationSourceIntf, doc_DocumentIntf';
    
    
    /**
     * Кой може да чете?
     */
    public $canRead = 'blast,ceo,admin';
    
    
    /**
     * Кой може да пише?
     */
    public $canWrite = 'blast,ceo,admin';
    
    
    /**
     * Кой може да го отхвърли?
     */
    public $canReject = 'blast,ceo,admin';
    
    
    /**
     * Кой може да го възстанови?
     */
    public $canRestore = 'blast,ceo,admin';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'blast,ceo,admin';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'blast,ceo,admin';
    
    
    /**
     * Хипервръзка на даденото поле и поставяне на икона за индивидуален изглед пред него
     */
    public $rowToolsSingleField = 'title';
    
    
    /**
     * Детайла, на модела
     */
    public $details = 'blast_ListDetails';
    
    
    /**
     * Икона за единичния изглед
     */
    public $singleIcon = 'img/16/address-book.png';
    
    
    /**
     * Абревиатура
     */
    public $abbr = 'Bls';
    
    
    /**
     * Нов темплейт за показване
     */
    public $singleLayoutFile = 'blast/tpl/SingleLayoutLists.shtml';
    
    
    /**
     * Поле за търсене
     */
    public $searchFields = 'title, keyField, contactsCnt, folderId, threadId, containerId ';
    
    
    /**
     * Групиране на документите
     */
    public $newBtnGroup = '2.1|Циркулярни';
    
    
    /**
     * Да се показва антетка
     */
    public $showLetterHead = true;
    
    
    /**
     * Масив, където се записват списъците с ID-та за обновяване
     */
    protected $mustUpdate = array();


    /**
     * Масив, където се записват списъците с ID-та за обновяване
     */
    protected $listFields = 'id, title, keyField, contactsCnt, lg, negativeList=Игнориране, sharedUsers=Споделяне, createdOn=Създадено->От, createdBy=Създадено->На';


    /**
     * Полетата, които могат да се променят с change_Plugin
     */
    public $changableFields = 'title, negativeList, lg, sharedUsers, priority, keyField';

    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        // Информация за папката
        $this->FLD('title', 'varchar', 'caption=Заглавие,width=100%,mandatory');
        $this->FLD('keyField', 'enum(email=Имейл,mobile=Мобилен,fax=Факс,names=Лице,company=Фирма,uniqId=№)', 'caption=Ключ,width=100%,mandatory,hint=Ключовото поле за списъка, removeAndRefreshForm=negativeList');
        $this->FLD('fields', 'text', 'caption=Полета,width=100%,mandatory,hint=Напишете името на всяко поле на отделен ред,column=none');
        $this->FNC('allFields', 'text', 'column=none,input=none');
        
        $this->FLD('contactsCnt', 'int', 'caption=Записи,input=none');
        
        cls::get('core_Lg');
        
        $this->FLD('lg', 'enum(, ' . EF_LANGUAGES . ')', 'caption=Език,changable,notNull,allowEmpty');
        
        $this->FLD('negativeList', 'keylist(mvc=blast_Lists, select=title, where=#state !\\= \\\'rejected\\\')', 'caption=Списък->Игнориране');
        
        $this->setDbUnique('title');
        $this->setDbIndex('keyField,createdOn');
    }
    
    
    /**
     * Проверка дали нов документ може да бъде добавен в
     * посочената папка като начало на нишка
     *
     * @param int $folderId - id на папката
     *
     * @return bool
     */
    public static function canAddToFolder($folderId)
    {
        // Името на класа
        $coverClassName = strtolower(doc_Folders::fetchCoverClassName($folderId));
        
        // Ако не е папка проект или контрагент, не може да се добави
        if (($coverClassName != 'doc_unsortedfolders')) {
            
            return false;
        }
    }
    
    
    /**
     * Прибавя ключовото поле към другите за да получи всичко
     */
    public static function on_CalcAllFields($mvc, $rec)
    {
        $rec->allFields = $rec->keyField . '=' . $mvc->getFieldType('keyField')->options[$rec->keyField] . "\n" . $mvc->clearFields($rec->fields);
    }
    
    
    /**
     * Изчиства празния ред.
     * Премахва едноредовите коментари.
     */
    public function clearFields($rec)
    {
        $delimiter = '[#newLine#]';
        
        //Заместваме празните редове
        $fields = str_ireplace(array("\n", "\r\n", "\n\r"), $delimiter, $rec);
        $fieldsArr = explode($delimiter, $fields);
        $newFields = null;
        
        //Премахва редове, които започват с #
        foreach ($fieldsArr as $value) {
            
            //Премахваме празните интервали
            $value = trim($value);
            
            //Проверяваме дали е коментар
            if ((strpos($value, '#') !== 0) && (strlen($value))) {
                
                //Разделяме стринга на части
                $valueArr = explode('=', $value, 2);
                
                //Вземаме името на полето
                $fieldName = $valueArr[0];
                
                //Превръщаме името на полето в малки букви
                $fieldName = strtolower($fieldName);
                
                //Премахваме празните интервали в края и в началото в името на полето
                $fieldName = trim($fieldName);
                
                //Заместваме всички стойности различни от латински букви и цифри в долна черта
                $fieldName = preg_replace('/[^a-z0-9]/', '_', $fieldName);
                
                //Премахваме празните интервали в края и в началото в заглавието на полето
                $caption = trim($valueArr[1] ?? '');
                
                //Ескейпваме заглавието
                //                $caption = htmlspecialchars($caption, ENT_COMPAT | ENT_HTML401, 'UTF-8');
                //                $caption = core_Type::escape($caption);
                
                //Ескейпваме непозволените символи в заглавието
                //                $caption = str_replace(array('=', '\'', '$', '|'), array('&#61;', '&#39;', '&#36;', '&#124;'), $caption);
                
                //Изчистваме заглавието на полето и го съединяваме със заглавието
                $newValue = $fieldName . '=' . $caption;
                
                //Създаваме нова променлива, в която ще се съхраняват всички полета
                ($newFields) ? ($newFields .= "\n" . $newValue) : $newFields = $newValue;
            }
        }
        
        return $newFields;
    }
    
    
    /**
     * Поддържа точна информацията за записите в детайла
     */
    protected static function on_AfterUpdateDetail(core_Master $mvc, $id, core_Manager $detailMvc)
    {
        $mvc->mustUpdate[$id] = $detailMvc;
    }
    
    
    public static function on_Shutdown($mvc)
    {
        if (countR($mvc->mustUpdate)) {
            foreach ($mvc->mustUpdate as $id => $detailMvc) {
                $rec = $mvc->fetch($id);
                $dQuery = $detailMvc->getQuery();
                $dQuery->where("#listId = {$id}");
                $rec->contactsCnt = $dQuery->count();
                
                // Определяме състоянието на база на количеството записи (контакти)
                if ($rec->state == 'draft' && $rec->contactsCnt > 0) {
                    $rec->state = 'closed';
                } elseif ($rec->state == 'closed' && $rec->contactsCnt == 0) {
                    $rec->state = 'draft';
                }
                
                $mvc->save($rec);
            }
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, необходимо за това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if (($action == 'edit' || $action == 'delete') && isset($rec->state) && $rec->state != 'draft') {
            $roles = 'no_one';
        }

        if (($action == 'add') && $roles != 'no_one') {
            if (!($rec->folderId ?? null)) {
                $defFolderId = $mvc->getDefaultFolder($userId);
                if (!blast_Lists::haveRightFor('add', (object)array('folderId' => $defFolderId), $userId)) {
                    $roles = 'no_one';
                }
            }
        }
    }
    
    
    /**
     * Добавя помощен шаблон за попълване на полетата
     */
    public static function on_AfterPrepareEditForm($mvc, $data)
    {
        if (!empty($data->form->rec->id)) {
            $data->form->setReadonly('keyField');
        }

        if (empty($data->form->rec->fields)) {
            $template = new ET(getFileContent('blast/tpl/ListsEditFormTemplates.txt'));
            $data->form->rec->fields = $template->getContent();
        }

        if (empty($data->form->rec->id)) {
            $data->form->setDefault('lg', core_Lg::getCurrent());
        }
        $data->form->input('keyField');

        //Добавя в лист само списъци с имейли
        $query = $mvc->getQuery();
        $kField = 'email';
        $kField = !empty($data->form->rec->keyField) ? $data->form->rec->keyField : 'email';
        $query->where(array("#keyField = '[#1#]'", $kField));
        $query->where("#state != 'rejected'");
        $query->orderBy('createdOn', 'DESC');
        if (!empty($data->form->rec->id)) {
            $query->where(array("#id != '[#1#]'", $data->form->rec->id));
        }
        $lists = array();
        while ($rec = $query->fetch()) {
            $lists[$rec->id] = $mvc->getVerbal($rec, 'title');
        }
        
        if (empty($lists)) {
            $data->form->setField('negativeList', 'input=none');
        } else {
            $data->form->setSuggestions('negativeList', $lists);
        }
    }
    
    
    /**
     * След порготвяне на формата за филтриране
     *
     * @param blast_Emails $mvc
     * @param object       $data
     */
    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->query->orderBy('modifiedOn', 'DESC');
        $data->query->orderBy('id', 'DESC');
    }
    
    
    /**
     * След подготовка на тулбара на единичен изглед.
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$res, $data)
    {
        $rec = $data->rec;
        if (in_array($rec->state ?? null, array('draft', 'rejected'), true)) {
            return;
        }

        Request::setProtected(array('perSrcObjectId', 'perSrcClassId'));
        $source = array('perSrcClassId' => $mvc->getClassId(), 'perSrcObjectId' => $rec->id, 'ret_url' => true);
        $fields = $mvc->getPersonalizationDescr($rec->id);
        if ((isset($fields['email']) || isset($fields['emails'])) && blast_Emails::haveRightFor('add')) {
            $data->toolbar->addBtn('Циркулярен имейл', array('blast_Emails', 'add') + $source, 'id=btnEmails', 'ef_icon=img/16/emails.png,title=Създаване на циркулярен имейл');
        }
        if ((isset($fields['mobile']) || isset($fields['tel']) || isset($fields['phone'])) && callcenter_SMS::haveRightFor('send')) {
            $data->toolbar->addBtn('Циркулярен SMS', array('callcenter_SMS', 'blastSms') + $source, 'id=btnSms', 'ef_icon=img/16/sms.png,title=Създаване на циркулярен SMS');
        }
    }
    
    
    /**
     * Интерфейсен метод на doc_DocumentIntf
     */
    public function getDocumentRow_($id)
    {
        $rec = $this->fetch($id);
        
        $row = new stdClass();
        
        //Заглавие
        $row->title = $this->getVerbal($rec, 'title');
        
        //Създателя
        $row->author = $this->getVerbal($rec, 'createdBy');
        
        //Състояние
        $row->state = $rec->state;
        
        //id на създателя
        $row->authorId = $rec->createdBy;
        
        $row->recTitle = $rec->title;
        
        return $row;
    }
    
    
    /**
     * Връща CSV представяне на данните в списъка
     */
    public static function importCsvFromLists($listId)
    {
        $rec = self::fetch($listId);
        $fieldsArr = blast_ListDetails::getFncFieldsArr($rec->allFields);
        
        $csv = '';
        
        self::addCsvRow($csv, $fieldsArr);
        
        $dQuery = blast_ListDetails::getQuery();
        $dQuery->where("#listId = {$rec->id}");
        
        $listDetails = cls::get('blast_ListDetails');
        $listDetails->addFNC($rec->allFields);
        
        while ($r = $dQuery->fetch()) {
            $data = unserialize($r->data);
            
            $row = array();
            
            foreach ($fieldsArr as $key => $caption) {
                $row[$key] = $data[$key] ?? null;
            }
            
            self::addCsvRow($csv, $row);
        }
        
        return $csv;
    }
    
    
    /**
     * Добавя един ред в CSV структура
     */
    public static function addCsvRow(&$csv, $row)
    {
        $div = '';
        
        foreach ($row as $value) {
            
            // escape
            if (preg_match('/\\r|\\n|,|"/', $value)) {
                $value = '"' . str_replace('"', '""', $value) . '"';
            }
            
            $csv .= $div . $value;
            
            $div = ',';
        }
        
        $csv .= "\n";
        
        return $csv;
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Manager $mvc
     * @param stdClass     $row Това ще се покаже
     * @param stdClass     $rec Това е записа в машинно представяне
     */
    public static function on_AfterRecToVerbal($mvc, $row, $rec)
    {
        $cnt = blast_ListDetails::getCnt($rec->id);
        
        $Int = cls::get('type_Int');
        $row->DetailsCnt = $Int->toVerbal($cnt);
    }
    
    
    /**
     * Преобразува стринга с полета в масив с инстанции на класовете
     *
     * @param string $fields
     *
     * @return array
     */
    protected static function getFieldsArr($fields)
    {
        $fields = trim($fields);
        
        $fields = str_replace(array("\n", "\r\n", "\n\r"), array(',', ',', ','), $fields);
        
        // Преобразуваме в масив
        $fieldsArr = arr::make($fields, true);
        
        // Обхождаме масива и за всеки плейсхолдер, добавяме съответния му тип
        foreach ($fieldsArr as $name => $caption) {
            $name = strtolower($name);
            $paramArr = array('caption' => $caption);
            
            switch ($name) {
                
                case 'email':
                    $type = 'type_Email';
                    break;
                
                case 'emails':
                    $type = 'type_Emails';
                    break;
                
                case 'vat':
                    $type = 'drdata_VatType';
                    break;
                
                case 'fax':
                case 'mobile':
                case 'tel':
                case 'phone':
                    $type = 'drdata_PhoneType';
                    break;
                
                case 'country':
                    $type = 'type_Varchar';
                    $paramArr['remember'] = 'remember';
                    break;
                
                default:
                $type = 'type_Varchar';
                break;
            }
            $fieldsArr[$name] = cls::get($type, $paramArr);
        }
        
        return $fieldsArr;
    }
    
    
    /**
     * Връща масив с ключове имената на плейсхолдърите и съдържание - типовете им
     *
     * @see bgerp_PersonalizationSourceIntf
     *
     * @param int $id
     *
     * @return array
     */
    public function getPersonalizationDescr($id)
    {
        $fieldsArr = array();
        $rec = $this->fetch($id);
        
        if (!$rec) {
            
            return $fieldsArr;
        }
        
        // Масив с ключове плейсхолдерите и стойности класовете им
        $fieldsArr = $this->getFieldsArr($rec->allFields);
        
        return $fieldsArr;
    }
    
    
    /**
     * Връща масив с ключове - уникални id-та и ключове - масиви с данни от типа place => value
     *
     * @see bgerp_PersonalizationSourceIntf
     *
     * @param int $id
     * @param int $limit
     *
     * @return array
     */
    public function getPresonalizationArr($id, $limit = 0)
    {
        static $maxIter;
        
        $checkLimit = (boolean)$limit;
        
        $resArr = array();
        
        $rec = $this->fetchRec($id, '*', false);
        if (!$rec) {
            return $resArr;
        }
        
        $nArr = array();
        if (!empty($rec->negativeList) && $maxIter++ < 100) {
            $negativeListArr = type_Keylist::toArray($rec->negativeList);
            foreach ($negativeListArr as $nId) {
                Mode::push('isGettingNegative', true);
                $nArr += $this->getPresonalizationArr($nId);
                Mode::pop('isGettingNegative');
            }
        }
        
        $nValArr = array();
        
        // Когото вземаме отрицателния списък, да не се махат отрицателния от бащата 
        if (!Mode::is('isGettingNegative')) {
            foreach ($nArr as $nArrVal) {
                $nKeyValStr = trim((string) ($nArrVal[$rec->keyField] ?? ''));
                if (!$nKeyValStr) continue;
                $nKeyValStr = strtolower($nKeyValStr);
                $nValArr[$nKeyValStr] = $nKeyValStr;
            }
        }
        
        // Всички списъци, които не са спредни или оттеглени
        $detailQuery = blast_ListDetails::getQuery();
        $detailQuery->where("#listId = '{$id}'");
        $detailQuery->where("#state != 'stopped'");
        $detailQuery->where("#state != 'rejected'");
        
        $cnt = 0;
        
        while ($dRec = $detailQuery->fetch()) {
            $nData = unserialize($dRec->data);
            $nDataValStr = trim((string) ($nData[$rec->keyField] ?? ''));
            $nDataValStr = strtolower($nDataValStr);
            
            if (!empty($nValArr[$nDataValStr])) {
                continue;
            }
            
            if ($checkLimit && !$limit--) break;
            
            $resArr[$dRec->id] = unserialize($dRec->data);
        }
        
        return $resArr;
    }
    
    
    /**
     * Връща вербално представяне на заглавието на дадения източник за персонализирани данни
     *
     * @see bgerp_PersonalizationSourceIntf
     *
     * @param int|object $id
     * @param bool       $verbal
     *
     * @return string
     */
    public function getPersonalizationTitle($id, $verbal = true)
    {
        if (is_object($id)) {
            $rec = $id;
        } else {
            $rec = $this->fetch($id);
        }
        
        // Ако трябва да е вебална стойност
        if ($verbal) {
            $title = $this->getVerbal($rec, 'title');
        } else {
            $title = $rec->title;
        }
        
        return $title;
    }


    /**
     * Връща вербално представяне на събщението на дадения източник за персонализирани данни
     *
     * @param int  $id
     * @param bool $verbal
     *
     * @return string
     */
    public function getPersonalizationBody($id, $verbal = false)
    {

        return '';
    }
    
    
    /**
     * Дали потребителя може да използва дадения източник на персонализация
     *
     * @see bgerp_PersonalizationSourceIntf
     *
     * @param int $id
     * @param int $userId
     *
     * @return bool
     */
    public function canUsePersonalization($id, $userId = null)
    {
        // Всеки който има права до сингъла на записа, може да го използва
        if (($id > 0) && ($this->haveRightFor('single', $id, $userId))) {
            
            return true;
        }
        
        return false;
    }
    
    
    /**
     * Връща масив за SELECT с всички възможни източници за персонализация от даден клас, които са достъпни за посочения потребител
     *
     * @see bgerp_PersonalizationSourceIntf
     *
     * @param int $userId
     *
     * @return array
     */
    public function getPersonalizationOptions($userId = null)
    {
        $resArr = array();
        
        if (!$userId) {
            $userId = core_Users::getCurrent();
        }
        
        //Добавя в лист само списъци с имейли
        $query = $this->getQuery();
        $query->where("#state != 'rejected'");
        $query->orderBy('createdOn', 'DESC');
        
        // Обхождаме откритите резултати
        while ($rec = $query->fetch()) {
            
            // Ако няма права за персонализиране, да не се връща
            if (!$this->canUsePersonalization($rec->id, $userId)) {
                continue;
            }
            
            // Добавяме в масива
            $resArr[$rec->id] = $this->getPersonalizationTitle($rec, false);
        }
        
        return $resArr;
    }
    
    
    /**
     * Връща масив за SELECT с всички възможни източници за персонализация от даден клас,
     * за съответния запис,
     * които са достъпни за посочения потребител
     *
     * @param int $id
     *
     * @return array
     */
    public function getPersonalizationOptionsForId($id)
    {
        $resArr = $this->getPersonalizationOptions();
        
        return $resArr;
    }
    
    
    /**
     * Връща линк, който сочи към източника за персонализация
     *
     * @see bgerp_PersonalizationSourceIntf
     *
     * @param int $id
     *
     * @return core_ET
     */
    public function getPersonalizationSrcLink($id)
    {
        // Създаваме линк към сингъла листа
        $title = $this->getPersonalizationTitle($id, true);
        $link = ht::createLink($title, array($this, 'single', $id));
        
        return $link;
    }
    
    
    /**
     * Връща езика за източника на персонализация
     *
     * @see bgerp_PersonalizationSourceIntf
     *
     * @param int $id
     *
     * @return string
     */
    public function getPersonalizationLg($id)
    {
        $rec = $this->fetch($id);
        
        return $rec->lg;
    }
    
    
    /**
     * Добавя допълнителни полетата в антетката
     *
     * @param core_Master $mvc
     * @param NULL|array  $res
     * @param object      $rec
     * @param object      $row
     */
    public static function on_AfterGetFieldForLetterHead($mvc, &$resArr, $rec, $row)
    {
        $resArr = arr::make($resArr);
        
        $allFieldsArr = array('title' => 'Заглавие',
            'keyField' => 'Ключово поле',
            'allFields' => 'Всички полета',
            'DetailsCnt' => 'Брой абонати',
            'lg' => 'Език',
            'negativeList' => 'Списък за игнориране',
            'lastUsedOn' => 'Последна употреба'
        );
        foreach ($allFieldsArr as $fieldName => $val) {
            if ($row->{$fieldName} ?? null) {
                $resArr[$fieldName] = array('name' => tr($val), 'val' => "[#{$fieldName}#]");
            }
        }
        
        $resArr['created'] = array('name' => tr('Създаване'), 'val' => '[#createdBy#], [#createdOn#]');
    }
    
    
    /**
     * Кои полета да са скрити във вътрешното показване
     *
     * @param core_Master $mvc
     * @param NULL|array  $res
     * @param object      $rec
     * @param object      $row
     */
    public static function on_AfterGetHideArrForLetterHead($mvc, &$res, $rec, $row)
    {
        $res = arr::make($res);
        
        $res['external']['created'] = true;
    }


    /**
     * @param array $paramsArr
     * * title => Име на списъка
     * ifExist => Какво да се прави, ако има такъв списък (полето `title`) - update, ignore, truncateAndUpdate
     * keyField => Ключово поле - email=Имейл,mobile=Мобилен,fax=Факс,names=Лице,company=Фирма,uniqId=№
     * fieldsArr => списък на всички полета - ключ и вербално представяне. Може и да не се подаде и ще ги извлече от listFieldsArr
     * state => Състояние на документа, след създаване - closed, draft
     * folderId => В коя папка да се създаде, ако е нов запис
     * lg => Език на списъка
     * sharedUsers => споделени потребители - array|false|null
     * listFieldsDetArr => многомерен масив с контакти за циркулярния имейл - ключ стойността за keyField и масив с опциите от fieldsArr
     *
     * @return integer
     */
    public static function createList($paramsArr)
    {
        $paramsArr += array('title' => '', 'folderId' => null, 'lg' => null, 'sharedUsers' => null, 'fieldsArr' => array(), 'listFieldsDetArr' => array());
        $paramsArr['title'] = trim($paramsArr['title']);

        setIfNot($paramsArr['ifExist'], 'update');
        setIfNot($paramsArr['state'], 'closed');
        setIfNot($paramsArr['keyField'], 'email');

        expect($paramsArr['title']);

        $rec = self::fetch(array("#title = '[#1#]'", $paramsArr['title']));

        if ($rec) {
            if ($rec->state != $paramsArr['state']) {
                $rec->brState = $rec->state;
                $rec->state = $paramsArr['state'];

                self::save($rec, 'state, brState');
            }

            expect($rec->keyField == $paramsArr['keyField']);

            if ($paramsArr['ifExist'] == 'ignore') {

                return array($rec->id => $rec);
            }

            if (($paramsArr['ifExist'] == 'truncateAndUpdate') && !empty($rec->id)) {
                blast_ListDetails::delete(array("#listId = '[#1#]'", $rec->id));
            }
        } else {
            setIfNot($paramsArr['folderId'], self::getDefaultFolder());

            $rec = new stdClass();
            $rec->folderId = $paramsArr['folderId'];
            $rec->state = $paramsArr['state'];
            if ($rec->state == 'active') {
                $rec->brState = 'draft';
            }

            $rec->title = $paramsArr['title'];

            $rec->keyField = $paramsArr['keyField'];
        }

        if ($paramsArr['lg']) {
            $rec->lg = $paramsArr['lg'];
        }

        foreach ((array) $paramsArr['listFieldsDetArr'] as $fKey => $fVlassArr) {
            foreach ($fVlassArr as $k => $v) {
                setIfNot($paramsArr['fieldsArr'][$k], $k);
            }
        }

        if ($paramsArr['fieldsArr']) {

            unset($paramsArr['fieldsArr'][$paramsArr['keyField']]);

            $rec->fields = '';
            foreach ($paramsArr['fieldsArr'] as $k => $v) {
                $rec->fields .= $rec->fields ? "\n" : '';
                $rec->fields .= $k . '=' . $v;
            }
        }

        if ($paramsArr['sharedUsers'] !== false) {
            if (is_null($paramsArr['sharedUsers'])) {
                $cu = core_Users::getCurrent();
                $paramsArr['sharedUsers'][$cu] = $cu;
            }

            $rec->sharedUsers = type_UserList::fromArray($paramsArr['sharedUsers']);
        }

        self::save($rec);

        expect($rec->id);

        foreach ((array) $paramsArr['listFieldsDetArr'] as $fKey => $fVlassArr) {
            $dRec = new stdClass();
            $dRec->listId = $rec->id;
            $dRec->key = $fKey;
            $fVlassArr[$paramsArr['keyField']] = $fKey;
            $dRec->data = serialize($fVlassArr);

            blast_ListDetails::save($dRec, null, 'REPLACE');
        }

        if ($rec->containerId && $rec->threadId && $paramsArr['sharedUsers']) {
            doc_ThreadUsers::addShared($rec->threadId, $rec->containerId, $paramsArr['sharedUsers']);
        }

        return $rec->id;
    }
}
