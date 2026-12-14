<?php 

/**
 * Шаблон за писма за масово разпращане
 *
 *
 * @category  bgerp
 * @package   blast
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.11
 *
 * @method string getHandle(integer $id)
 * @method string getVerbalSizesFromArray(array $arr)
 * @method bool checkMaxAttachedSize(array $attachSizeArr)
 * @method array getFilesSizes(array $sizeArr)
 * @method array getDocumentsSizes(array $docsArr)
 * @method array getAttachments(object $aRec)
 * @method array getPossibleTypeConvertings(object $cRec)
 */
class blast_Emails extends core_Master
{
    /**
     * Име на папката по подразбиране при създаване на нови документи от този тип.
     * Ако стойноста е 'FALSE', нови документи от този тип се създават в основната папка на потребителя
     */
    public $defaultFolder = 'Циркулярни имейли';
    
    /**
     * Спиране на известията за виждане от рискова зона
     */
    public $stopRiskIpNotfications = true;
    
    
    /**
     * Заглавие на таблицата
     */
    public $title = 'Циркулярни имейли';
    
    
    /**
     * Наименование на единичния обект
     */
    public $singleTitle = 'Циркулярен имейл';
    
    
    /**
     * Икона за единичния изглед
     */
    public $singleIcon = 'img/16/emails.png';
    
    
    /**
     * Абревиатура
     */
    public $abbr = 'Inf';
    
    
    /**
     * Полето "Относно" да е хипервръзка към единичния изглед
     */
    public $rowToolsSingleField = 'subject';
    
    
    /**
     * Дали може да бъде само в началото на нишка
     */
    public $onlyFirstInThread = true;
    
    
    /**
     * Кой има право да чете?
     */
    protected $canRead = 'ceo, blast';
    
    
    /**
     * Кой има право да променя?
     */
    protected $canEdit = 'ceo, blast';
    
    
    /**
     * Кой има право да клонира?
     */
    public $canClonerec = 'ceo, blast';
    
    
    /**
     * Кой има право да добавя?
     */
    protected $canAdd = 'ceo, blast';
    
    
    /**
     * Кой може да го види?
     */
    protected $canView = 'ceo, blast';
    
    
    /**
     * Кой може да го разглежда?
     */
    protected $canList = 'ceo, blast';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    protected $canSingle = 'ceo, blast';
    
    
    /**
     * Кой може да оттелгя имейла
     */
    protected $canReject = 'ceo, blast';
    
    
    /**
     * Кой може да активира имейла
     */
    protected $canActivate = 'ceo, blast';
    
    
    /**
     * Кой може да обновява списъка с детайлите
     */
    protected $canUpdate = 'ceo, blast';
    
    
    /**
     * Кой може да спира имейла
     */
    protected $canStop = 'ceo, blast';
    
    
    /**
     * Кой може да затваря имейла
     */
    protected $canClose = 'ceo, blast';
    
    
    /**
     * Кой може да го изтрие?
     */
    protected $canDelete = 'no_one';
    
    
    /**
     * Кой може да праша информационните съобщения?
     */
    protected $canBlast = 'ceo, blast';
    
    
    /**
     * Кой може да променя активирани записи
     *
     * @see change_Plugin
     */
    protected $canChangerec = 'blast, ceo';


    /**
     * Какви интерфейси поддържа този мениджър
     */
    public $interfaces = 'email_DocumentIntf, doc_DocumentIntf';
    
    
    /**
     * Плъгините и враперите, които ще се използват
     */
    public $loadList = 'blast_Wrapper, doc_DocumentPlg, plg_RowTools2, bgerp_plg_Blank, change_Plugin, plg_Search, plg_Clone, plg_Printing, doc_plg_Close, doc_SharablePlg';
    
    
    /**
     * Полета от които се генерират ключови думи за търсене
     *
     * @see plg_Search
     */
    public $searchFields = 'subject, body';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    protected $listFields = 'id, subject, srcLink, from, progress, allMailCnt';
    
    
    /**
     * Детайла, на модела
     */
    public $details = 'blast_EmailSend';
    
    
    /**
     * Нов темплейт за показване
     */
    protected $singleLayoutFile = 'blast/tpl/SingleLayoutEmails.shtml';
    
    
    /**
     * Групиране на документите
     */
    public $newBtnGroup = '2.2|Циркулярни';
    
    
    /**
     * id на системата в крона
     */
    protected static $cronSytemId = 'SendEmails';
    
    
    /**
     * Описание на модела
     */
    protected function description()
    {
        $this->FLD('perSrcClassId', 'class(interface=bgerp_PersonalizationSourceIntf)', 'caption=Източник на данни->Клас, silent, input=hidden');
        $this->FLD('perSrcObjectId', 'varchar', 'caption=Списък->Източник, mandatory, silent, removeAndRefreshForm=unsubscribe|lg, changable');
        
        $this->FLD('negativeList', 'keylist(mvc=blast_Lists, select=title, where=#state !\\= \\\'rejected\\\')', 'caption=Списък->Игнориране');
        
        $this->FLD('from', 'key(mvc=email_Inboxes, select=email)', 'caption=От, mandatory, changable');
        $this->FLD('subject', 'varchar(autocomplete=off)', 'caption=Относно, width=100%, mandatory, changable');
        $this->FLD('body', 'richtext(rows=15,bucket=Blast,oembed=none)', 'caption=Съобщение,mandatory, changable');
        $this->FLD('unsubscribe', 'text(rows=3,oembed=none)', 'caption=Отписване, changable', array('attr' => array('id' => 'unsId')));

        $this->FLD('canUnsubscribe', 'enum(yes=Да,no=Не)', 'caption=Възможност за отписване->Избор,changable,notNull,removeAndRefreshForm=unsubscribe,silent, hint=Дали потребителя да може да се отписва от циркулярния имейл и ако е отписан да не му се изпраща');

        $this->FLD('sendPerCall', 'int(min=1, max=100)', 'caption=Изпращания заедно, input=none, mandatory, oldFieldName=sendPerMinute, title=Максимален брой изпращания за минута, unit=на мин.');
        
        $this->FLD('sendingFrom', 'time(suggestions=08:00|09:00|10:00|11:00|12:00|13:00|14:00|15:00|16:00|17:00|18:00)', 'caption=Начален час, input=none');
        $this->FLD('sendingTo', 'time(suggestions=08:00|09:00|10:00|11:00|12:00|13:00|14:00|15:00|16:00|17:00|18:00)', 'caption=Краен час, input=none');
        $this->FLD('sendingDay', 'set(1=Пон, 2=Вто, 3=Сря, 4=Чет, 5=Пет, 6=Съб, 0=Нед)', 'caption=Ден, input=none, columns=7');
        
        $this->FLD('activatedBy', 'key(mvc=core_Users)', 'caption=Активирано от, input=none');
        
        $this->FLD('progress', 'percent(min=0,max=1,decimals=0)', 'caption=Прогрес, input=none, notNull');
        $this->FLD('allMailCnt', 'int', 'caption=Брой имейли, input=none, notNull');
        
        //Данни на адресата - антетка
        $this->FLD('recipient', 'varchar', 'caption=Адресат->Фирма,class=contactData, changable');
        $this->FLD('attn', 'varchar', 'caption=Адресат->Име,oldFieldName=attentionOf,class=contactData, changable');
        $this->FLD('email', 'varchar', 'caption=Адресат->Имейл,class=contactData, changable');
        $this->FLD('tel', 'varchar', 'caption=Адресат->Тел.,class=contactData, changable');
        $this->FLD('fax', 'varchar', 'caption=Адресат->Факс,class=contactData, changable');
        $this->FLD('country', 'varchar', 'caption=Адресат->Държава,class=contactData, changable');
        $this->FLD('pcode', 'varchar', 'caption=Адресат->П. код,class=contactData, changable');
        $this->FLD('place', 'varchar', 'caption=Адресат->Град/с,class=contactData, changable');
        $this->FLD('address', 'varchar', 'caption=Адресат->Адрес,class=contactData, changable');
        
        $this->FLD('encoding', 'enum(utf-8=Уникод|* (UTF-8),
                                    cp1251=Windows Cyrillic|* (CP1251),
                                    koi8-r=Rus Cyrillic|* (KOI8-R),
                                    cp2152=Western|* (CP1252),
                                    ascii=Латиница|* (ASCII))', 'caption=Знаци, changable,notNull');
        
        $this->FLD('attachments', 'set(files=Файловете,documents=Документите)', 'caption=Прикачи, changable');
        
        cls::get('core_Lg');
        
        $this->FLD('lg', 'enum(auto=Автоматично, ' . EF_LANGUAGES . ')', 'caption=Език,changable,notNull,removeAndRefreshForm=unsubscribe,silent');

        $this->FLD('errMsg', 'varchar', 'caption=Съобщение за грешка, input=none');
        
        $this->FNC('srcLink', 'varchar', 'caption=Списък');

        $this->setDbIndex('state');
    }
    
    
    /**
     * Създава имейл с посочените данни
     *
     * @param int    $perSrcClassId
     * @param int    $perSrcObjectId
     * @param string $text
     * @param string $subject
     * @param array  $otherFieldParams
     * @param array  $otherParamsArr
     *
     * @return int
     */
    public static function createEmail($perSrcClassId, $perSrcObjectId, $text, $subject, $otherFieldParams = array(), $otherParamsArr = array())
    {
        // Задаваме стойност
        $rec = new stdClass();
        $rec->perSrcClassId = core_Classes::getId($perSrcClassId);
        $rec->perSrcObjectId = $perSrcObjectId;
        $rec->body = $text;
        $rec->subject = $subject;
        $rec->state = 'draft';
        
        expect($rec->perSrcClassId && $rec->perSrcObjectId, $rec);
        
        // Задаваме стойности за останалите полета
        foreach ((array) $otherFieldParams as $fieldName => $value) {
            if (!empty($rec->{$fieldName})) {
                continue;
            }
            $rec->{$fieldName} = $value;
        }
        
        // Ако не е зададен имейл на изпращача, да се използва дефолтният му
        if (empty($rec->from)) {
            $rec->from = email_Outgoings::getDefaultInboxId();
        }
        
        expect($rec->from, 'Не може да се определи имейл по подразбиране за изпращача');

        $rec->canUnsubscribe = !empty($otherParamsArr['canUnsubscribe']) ? $otherParamsArr['canUnsubscribe'] : 'yes';

        if (!empty($otherParamsArr['sharedUsers'])) {
            $rec->sharedUsers = $otherParamsArr['sharedUsers'];
        }

        if (!empty($otherParamsArr['lg'])) {
            $rec->lg = $otherParamsArr['lg'];
        }

        if (!empty($otherParamsArr['folderId'])) {
            $rec->folderId = $otherParamsArr['folderId'];
        }

        // Записваме
        $id = self::save($rec);

        return $id;
    }
    
    
    /**
     * Активира имейла, като добавя и списъка с имейлите
     *
     * @param int|object $id
     * @param int        $sendPerCall
     */
    public static function activateEmail($id, $sendPerCall = 5)
    {
        // Записа
        $rec = self::getRec($id);
        expect($rec, 'Няма такъв запис');

        self::logWrite('Активиран циркулярен имейл', $rec->id);
        
        // Обновяваме списъка с имейлите
        $updateCntArr = self::updateEmailList($id);
        
        // Активираме имейла
        $rec->state = 'active';
        $rec->activatedBy = core_Users::getCurrent();
        $rec->sendPerCall = $sendPerCall;
        self::save($rec);
        
        return $updateCntArr['add'];
    }
    
    
    /**
     * Обновява списъка с имейлите
     *
     * @param int|object $id
     *
     * @return int
     */
    protected static function updateEmailList($id)
    {
        // Записа
        $rec = self::getRec($id);
        
        expect($rec, 'Няма такъв запис');
        
        // Инстанция на класа за персонализация
        $srcClsInst = cls::getInterface('bgerp_PersonalizationSourceIntf', $rec->perSrcClassId);

        // Масива с данните за персонализация
        $personalizationArr = $srcClsInst->getPresonalizationArr($rec->perSrcObjectId);
        
        // Масив с типовете на полетата
        $descArr = $srcClsInst->getPersonalizationDescr($rec->perSrcObjectId);
        
        // Масив с всички имейл полета
        $emailFieldsArr = self::getEmailFields($descArr);

        expect($emailFieldsArr, 'Трябва да има поне едно поле за имейли');
        
        $negativeArr = array();
        if ($rec->negativeList) {
            $listsArr = type_Keylist::toArray($rec->negativeList);
            
            foreach ($listsArr as $listId) {
                $dQuery = blast_ListDetails::getQuery();
                $dQuery->where(array("#listId = '[#1#]'", $listId));
                $dQuery->where("#state != 'rejected'");
                
                while ($dRec = $dQuery->fetch()) {
                    $negativeArr[$dRec->key] = $dRec->key;
                }
            }
        }

        // Обновяваме листа и връщаме броя на обновленията
        $updateCntArr = blast_EmailSend::updateList($rec->id, $personalizationArr, $emailFieldsArr, $negativeArr);
        
        return $updateCntArr;
    }
    
    
    /**
     * Връща записа
     *
     * @param int|object $id
     *
     * @return object
     */
    protected static function getRec($id)
    {
        // Ако е обект, приемаме, че е подаден самия запис
        if (is_object($id)) {
            $rec = $id;
        } else {
            expect($id > 0);
            
            // Ако е id, фечваме записа
            $rec = self::fetch($id);
        }
        
        return $rec;
    }
    
    
    /**
     * Проверява дали не трябва да се спира процеса
     *
     * @return bool
     */
    protected static function checkTimelimit()
    {
        static $deadLine;
        
        if (!isset($deadLine)) {
            $deadLine = time() + blast_Setup::get('EMAILS_CRON_TIME_LIMIT');
            $deadLine -= 2;
        }
        
        if ($deadLine > time()) {
            
            return true;
        }
        
        return false;
    }
    
    
    /**
     * Проверява дали има имейли за изпращане, персонализира ги и ги изпраща
     * Вика се от `cron`
     */
    protected function sendEmails()
    {
        // Всички активни или чакащи имейли, на които им е дошло времето за стартиране
        $query = blast_Emails::getQuery();
        
        $query->where("#state = 'active'");
        $query->orWhere("#state = 'waiting'");
        
        $query->XPR('order', 'double', 'RAND()');
        $query->orderBy('#order');
        
        $conf = core_Packs::getConfig('blast');
        
        // За да получим минути
        $period = $conf->BLAST_EMAILS_CRON_PERIOD;
        
        //Проверяваме дали имаме запис, който не е затворен и му е дошло времето за активиране
        while ($rec = $query->fetch()) {

            $canUnsubscribe = $rec->canUnsubscribe;

            // Ако се изпраща от частна мрежа, спираме процеса
            if (core_App::checkCurrentHostIsPrivate()) {
                $this->logErr('Прекъснато изпращане на циркулярни имейли. Прави се опит за изпращане от частна мрежа', $rec->id);
                
                $rec->state = 'stopped';
                $rec->errMsg = '|Спряно разпращане, поради опит за изпращане от частен адрес.';
                
                $this->save($rec, 'state, errMsg');
                $this->touchRec($rec->id);
                
                break;
            }
            
            // Ако е свършило времето
            if (!$this->checkTimelimit()) {
                $this->logNotice('Прекъснато изпращане на циркулярни имейли', $rec->id);
                
                break;
            }
            
            $now = dt::now();
            $nextStartTime = self::getNextStartTime($rec, $now);
            
            // Вземаме секундите между сегашното време и времето на стартиране
            $sec = dt::secsBetween($nextStartTime, $now);
            
            if ($rec->state == 'waiting') {
                if (($sec <= 0) || ($sec <= $period)) {
                    $rec->state = 'active';
                    $this->save($rec, 'state');
                    $this->touchRec($rec->id);
                    
                    if (!($sec <= 0)) {
                        continue;
                    }
                }
            } elseif ($rec->state == 'active') {
                if ($sec > $period) {
                    $rec->state = 'waiting';
                    $this->save($rec, 'state');
                    $this->touchRec($rec->id);
                } elseif ($sec) {
                    continue ;
                }
            }
            
            // Само активните да се изпращат
            if ($rec->state != 'active') {
                continue;
            }
            
            // Вземаме данните за имейлите, до които ще пращаме
            $recipientArr = array();
            $dataArr = blast_EmailSend::getDataArrForEmailId($rec->id, $rec->sendPerCall, $recipientArr);
            
            // Ако няма данни, затваряме
            if (empty($dataArr)) {
                $rec->state = 'closed';
                $rec->progress = 1;
                $this->save($rec, 'state, progress');
                $this->touchRec($rec->id);
                continue;
            }
            
            // Маркираме имейлите, като изпратени
            blast_EmailSend::markAsSent($dataArr);
            
            $notSendDataArr = $dataArr;
            
            // Обхождаме всички получени данни
            foreach ((array) $dataArr as $detId => $detArr) {
                
                // Ако е свършило времето
                if (!$this->checkTimelimit()) {
                    
                    // Маркираме неизпратените имейли
                    blast_EmailSend::removeMarkAsSent($notSendDataArr);
                    
                    $this->logNotice('Прекъснато изпращане на циркулярни имейли', $rec->id);
                    
                    break;
                }
                
                // Използваме получателя, който е избран и записан при създаването на опашката
                $toEmail = $recipientArr[$detId] ?? '';
                
                // Ако няма имейл, няма до кого да се праща
                if (!$toEmail) {
                    unset($notSendDataArr[$detId]);

                    continue;
                }

                // Блокирането може да е настъпило след създаването на опашката
                if (($canUnsubscribe != 'no') && email_AddressesInfo::isBlocked($toEmail)) {
                    unset($notSendDataArr[$detId]);

                    continue;
                }
                
                // Клонираме записа
                $cRec = clone $rec;
                
                // Имейла да се рендира и да се праща с правата на активатора
                $sudoUser = core_Users::sudo($cRec->activatedBy);
                
                // Задаваме екшъна за изпращането
                doclog_Documents::pushAction(
                    array(
                        'containerId' => $cRec->containerId,
                        'threadId' => $cRec->threadId,
                        'action' => doclog_Documents::ACTION_SEND,
                        'data' => (object) array(
                            'sendedBy' => core_Users::getCurrent(),
                            'from' => $cRec->from,
                            'to' => $toEmail,
                            'detId' => $detId,
                        )
                    )
                );
                
                // Вземаме персонализирания имейл за съответните данни
                $body = $this->getEmailBody($cRec, $detArr, true);
                
                // Деескейпваме шаблоните в текстовата част
                $body->text = core_ET::unEscape($body->text);
                
                // Опитваме се да изпратим имейла
                try {
                    //Извикваме функцията за изпращане на имейли
                    $status = email_Sent::sendOne(
                        $cRec->from,
                        $toEmail,
                        $body->subject,
                        $body,
                        array(
                            'encoding' => $cRec->encoding,
                            'no_thread_hnd' => true
                        )
                    );
                } catch (core_exception_Expect $e) {
                    $status = false;
                }
                
                // Флушваме екшъна
                doclog_Documents::flushActions();
                
                // Връщаме стария потребител
                core_Users::exitSudo($sudoUser);
                
                // Ако имейлът е изпратен успешно, добавяме времето на изпращане
                if ($status) {
                    
                    // Задаваме времето на изпращане и имейла изпращане
                    blast_EmailSend::setTimeAndEmail(array($detId => $toEmail));
                } else {
                    // Ако възникне грешка при изпращане, записваме имейла, като върнат
                    $this->logNotice('Върнато писмо', $rec->id);

                    email_AddressesInfo::addEmail($toEmail, true, 'error');
                }
                
                unset($notSendDataArr[$detId]);
            }
            
            $rec->progress = blast_EmailSend::getSendingProgress($rec->id);
            $this->save($rec, 'progress');
            $this->touchRec($rec->id);
        }
    }
    
    
    /**
     * Преди записване на клонирания запис
     *
     * @param core_Mvc $mvc
     * @param object   $rec
     * @param object   $nRec
     *
     * @see plg_Clone
     */
    public function on_BeforeSaveCloneRec($mvc, $rec, $nRec)
    {
        unset($nRec->progress);
        unset($nRec->activatedBy);
        unset($nRec->errMsg);
    }
    
    
    /**
     * Подготвяме данните в rec'а
     *
     * @param object $rec    - Обект с данните
     * @param array  $detArr
     */
    protected function prepareRec(&$rec, $detArr)
    {
        // Заместваме данните
        $this->replaceAllData($rec, $detArr);
    }
    
    
    /**
     * Замества плейсхолдърите с тяхната стойност
     *
     * @param object $rec
     * @param array  $detArr
     */
    protected function replaceAllData(&$rec, $detArr)
    {
        //Масив с всички полета, които ще се заместят
        $fieldsArr = array();
        $fieldsArr['subject'] = 'subject';
        $fieldsArr['recipient'] = 'recipient';
        $fieldsArr['attn'] = 'attn';
        $fieldsArr['email'] = 'email';
        $fieldsArr['tel'] = 'tel';
        $fieldsArr['fax'] = 'fax';
        $fieldsArr['country'] = 'country';
        $fieldsArr['pcode'] = 'pcode';
        $fieldsArr['place'] = 'place';
        $fieldsArr['address'] = 'address';
        $fieldsArr['body'] = 'body';
        
        //Обхождаме всички данни от антетката
        foreach ($fieldsArr as $header) {
            
            //Ако нямаме въведена стойност, прескачаме
            if (!$rec->$header) {
                continue;
            }
            
            //Заместваме данните в антетката
            $rec->$header = $this->replacePlaces($rec->$header, $detArr);
        }
    }
    
    
    /**
     * Заместваме всички шаблони, с техните стойности
     *
     * @param string $resStr - стринга, който ще се замества
     * @param array  $detArr - масив със стойностите за плейсхолдерите
     *
     * @return string
     */
    protected function replacePlaces($resStr, $detArr)
    {
        // Заместваме плейсхолдерите
        $resStr = new ET($resStr);
        $resStr->placeArray($detArr);
        
        return core_ET::unEscape($resStr->getContent());
    }
    
    
    /**
     * Връща URL за отписване
     *
     * @param int         $id
     * @param string|NULL $lg
     * @param string|NULL $midPlace
     * @param array       $otherParams
     *
     * @return array
     */
    protected static function getUnsubscribeUrl($id, $lg = null, $midPlace = null, $otherParams = array())
    {
        $url = array('B', 'U', $id);
        
        $preParams = array();
        
        if ($midPlace) {
            $url['m'] = $midPlace;
            $preParams['m'] = 'm';
        }
        
        if ($lg) {
            $url['lg'] = $lg;
            $preParams['lg'] = 'lg';
        }
        
        foreach ($otherParams as $name => $val) {
            $url[$name] = $val;
            $preParams[$name] = $name;
        }
        
        $absolute = false;
        
        if (Mode::is('printing') || !Mode::is('text', 'html')) {
            $absolute = true;
        }
        
        return toUrl($url, $absolute, true, $preParams);
    }
    
    
    /**
     * Връща тялото на съобщението
     *
     * @param object $rec     - Данни за имейла
     * @param array  $detArr  - масив с id на детайлите
     * @param bool $sending - Дали ще изпращаме имейла
     *
     * @return object $body - Обект с тялото на съобщението
     *                string $body->html - HTMl частта
     *                string $body->text - Текстовата част
     *                array  $body->attachments - Прикачените файлове
     */
    protected function getEmailBody($rec, $detArr, $sending = false)
    {
        $body = new stdClass();
        
        //Вземаме HTML частта
        $body->html = $this->getEmailHtml($rec, $detArr, $sending);
        
        //Вземаме текстовата част
        $body->text = $this->getEmailText($rec, $detArr);
        
        // Конвертираме към въведения енкодинг
        if ($rec->encoding == 'ascii') {
            $body->html = str::utf2ascii($body->html);
            $body->text = str::utf2ascii($body->text);
        } elseif (!empty($rec->encoding) && $rec->encoding != 'utf-8') {
            $body->html = iconv('UTF-8', $rec->encoding . '//IGNORE', $body->html);
            $body->text = iconv('UTF-8', $rec->encoding . '//IGNORE', $body->text);
        }
        
        $docsArr = array();
        $attFhArr = $docsFhArr = array();
        $attachArr = array();
        
        if ($sending) {
            
            //Дали да прикачим файловете
            if (!empty($rec->attachments)) {
                $attachArr = type_Set::toArray($rec->attachments);
            }
            
            //Ако сме избрали да се добавят документите, като прикачени
            if (!empty($attachArr['documents'])) {
                $nRec = clone $rec;
                
                $this->prepareRec($nRec, $detArr);
                
                //Вземаме манупулаторите на документите
                $docsArr = $this->getDocuments($nRec);
                
                $docsFhArr = array();
                
                foreach ((array) $docsArr as $attachDoc) {
                    try {
                        
                        // Използваме интерфейсен метод doc_DocumentIntf::convertTo за да генерираме
                        // файл със съдържанието на документа в желания формат
                        $fhArr = $attachDoc['doc']->convertTo($attachDoc['ext'], $attachDoc['fileName']);
                    } catch (ErrorException $e) {
                        continue;
                    }
                    $docsFhArr += $fhArr;
                }
            }
            
            //Ако сме избрали да се добавят файловете, като прикачени
            if (!empty($attachArr['files'])) {
                
                //Вземаме манупулаторите на файловете
                $attFhArr = $this->getAttachments($rec);
                
                if (countR($attFhArr)) {
                    // Манипулаторите да са и в стойноситите им
                    $attFhArr = array_keys($attFhArr);
                    $attFhArr = array_combine($attFhArr, $attFhArr);
                    
                    // Версиите към момента на циркулярното писмо
                    $filesTime = doc_Files::getFilesTime($rec);
                    foreach ($attFhArr as $fh => $hnd) {
                        $attFhArr[$fh] = fileman_Versions::getHnd($fh, $filesTime);
                    }
                }
            }
            
            //Манипулаторите на файловете в масив
            $body->attachmentsFh = (array) $attFhArr;
            $body->documentsFh = (array) $docsFhArr;
            
            //id' тата на прикачените файлове с техните
            $body->attachments = keylist::fromArray(fileman::fhKeylistToIds($attFhArr));
            $body->documents = keylist::fromArray(fileman::fhKeylistToIds($docsFhArr));
        }
        
        // Други необходими данни за изпращането на имейла
        $body->containerId = $rec->containerId;
        $body->__mid = $rec->__mid;
        $body->subject = $rec->subject;
        
        return $body;
    }
    
    
    /**
     * Взема HTML частта на имейл-а
     *
     * @param object $rec     - Данни за имейла
     * @param array  $detArr  - Масив с данните
     * @param bool   $sending - Дали се изпраща в момента
     *
     * @return core_ET $res
     */
    protected function getEmailHtml($rec, $detArr, $sending)
    {
        // Опциите за генериране на тялото на имейла
        $options = new stdClass();
        
        // Добавяме обработения rec към опциите
        $options->rec = $rec;
        $options->__detArr = $detArr;
        
        // Вземаме тялото на имейла
        $res = self::getDocumentBody($rec->id, 'xhtml', $options);
        
        if ($res instanceof core_ET) {
            $content = $res->getContent();
        } else {
            $content = $res;
        }
        
        // За да вземем mid'а който се предава на $options
        $rec->__mid = $options->rec->__mid ?? null;

        // За да вземем subject'а със заменените данни
        $rec->subject = $options->rec->subject ?? null;
        
        //Ако изпращаме имейла
        if ($sending) {
            //Добавяме CSS, като inline стилове
            $css = getFileContent('css/common.css') .
            "\n" . getFileContent('css/Application.css') . "\n" . getFileContent('css/email.css');
            
            $content = '<div id="begin">' . $content . '<div id="end">';
            
            // Вземаме пакета
            $conf = core_Packs::getConfig('csstoinline');
            
            // Класа
            $CssToInline = $conf->CSSTOINLINE_CONVERTER_CLASS;
            
            // Инстанция на класа
            $inst = cls::get($CssToInline);
            
            // Стартираме процеса
            $content = $inst->convert($content, $css);
            
            $content = str::cut($content, '<div id="begin">', '<div id="end">');
        }
        
        //Изчистваме HTMl коментарите
        $content = email_Outgoings::clearHtmlComments($content);
        
        if ($res instanceof core_ET) {
            $res->setContent($content);
        } else {
            $res = $content;
        }
        
        return $res;
    }
    
    
    /**
     * Взема текстовата част на имейл-а
     *
     * @param object $rec    - Данни за имейла
     * @param array  $detArr - Масив с данните
     *
     * @return core_ET $res
     */
    protected function getEmailText($rec, $detArr)
    {
        // Опциите за генериране на тялото на имейла
        $options = new stdClass();
        
        // Добавяме обработения rec към опциите
        $options->rec = $rec;
        $options->__detArr = $detArr;
        
        // Вземаме тялото на имейла
        $res = self::getDocumentBody($rec->id, 'plain', $options);
        
        // За да вземем mid'а който се предава на $options
        $rec->__mid = $options->rec->__mid ?? null;

        // За да вземем subject'а със заменените данни
        $rec->subject = $options->rec->subject ?? null;
        
        return $res;
    }
    
    
    /**
     * Намира предполагаемия език на текста
     *
     * @param string        $body - Текста, в който ще се търси
     * @param NULL|string $lang - Език
     *
     * @return string $lg - Двубуквеното означение на предполагаемия език
     */
    public static function getLanguage($body, $lang = null)
    {
        // Масив с всички допустими езици за системата
        $langArr = arr::make(EF_LANGUAGES, true);
        
        // Ако подадения език е в допустимите, да се използва
        if ($lang && !empty($langArr[$lang])) {
            $lg = $lang;
        } else {
            // Масив с всички предполагаеми езици
            $lg = i18n_Language::detect($body);
            
            // Ако езика не е допустимите за системата, да е английски
            if (empty($langArr[$lg])) {
                $lg = 'en';
            }
        }
        
        return $lg;
    }
    
    
    /**
     * Вземаме всички прикачени документи
     *
     * @param object $rec
     *
     * @return array $documents - Масив с прикачените документи
     */
    public function getDocuments($rec)
    {
        $docsArr = $this->getPossibleTypeConvertings($rec);
        $docs = array();
        
        // Обхождаме всички документи
        foreach ($docsArr as $fileName => $checked) {
            
            // Намираме името и разширението на файла
            if (($dotPos = mb_strrpos($fileName, '.')) !== false) {
                $ext = mb_substr($fileName, $dotPos + 1);
                
                $docHandle = mb_substr($fileName, 0, $dotPos);
            } else {
                $docHandle = $fileName;
            }
            
            $doc = doc_Containers::getDocumentByHandle($docHandle);
            expect($doc);
            
            // Масив с манипулаторите на конвертиранети файлове
            $docs[] = compact('doc', 'ext', 'fileName');
        }
        
        return $docs;
    }
    
    
    /**
     * Връща масив с полетата, които са инстанции на type_Email или type_Emails
     *
     * @param array $descArr
     *
     * @return array
     */
    protected static function getEmailFields($descArr)
    {
        $fieldsArr = array();
        
        // Обхождаме всички подадени полета и проверяваме дали не са инстанции на type_Email или type_Emails
        foreach ((array) $descArr as $name => $type) {
            $lName = strtolower($name);
            if (($lName == 'email') || ($lName == 'emails') || ($type instanceof type_Email) || ($type instanceof type_Emails)) {
                $fieldsArr[$name] = $type;
            }
        }
        
        return $fieldsArr;
    }
    
    
    /**
     * Екшън за активиране, съгласно правилата на фреймуърка
     */
    public function act_Activation()
    {
        // Права за работа с екшън-а
        $this->requireRightFor('activate');
        
        $id = Request::get('id', 'int');
        
        $retUrl = getRetUrl();
        
        // URL' то където ще се редиректва при отказ
        $retUrl = ($retUrl) ? ($retUrl) : (array($this, 'single', $id));
        
        // Вземаме формата към този модел
        $form = $this->getForm();
        
        // Въвеждаме id-то (и евентуално други silent параметри, ако има)
        $form->input(null, 'silent');
        
        // Очакваме да има такъв запис
        expect($rec = $this->fetch($form->rec->id));
        
        // Очакваме потребителя да има права за активиране
        $this->requireRightFor('activate', $rec);
        
        // Задаваме да се показват само полетата, които ни интересуват
        $form->showFields = 'sendPerCall, sendingDay, sendingFrom, sendingTo';
        
        // Въвеждаме съдържанието на полетата
        $form->input($form->showFields);
        
        // Инстанция на избрания клас
        $srcClsInst = cls::getInterface('bgerp_PersonalizationSourceIntf', $rec->perSrcClassId);
        
        // Ако формата е изпратена без грешки
        if ($form->isSubmitted()) {
            if (!empty($form->rec->sendingFrom) && !empty($form->rec->sendingTo)) {
                if ($form->rec->sendingFrom >= $form->rec->sendingTo) {
                    $form->setError('sendingTo, sendingFrom', 'Началният час трябва да е преди крайния');
                }
            }
            
            $this->checkHost($form, 'sendPerCall');
        }
        
        // Ако формата е изпратена без грешки, то активираме, ... и редиректваме
        if ($form->isSubmitted()) {
            $form->rec->activatedBy = core_Users::getCurrent();
            
            $nextStartTime = self::getNextStartTime($form->rec);
            
            // Вземаме секундите между сегашното време и времето на стартиране
            $sec = dt::secsBetween($nextStartTime, dt::now());
            
            // Ако са по - малко от 60 секунди
            if ($sec < 60) {
                
                // Активираме
                $form->rec->state = 'active';
            } else {
                
                // Сменя статуса на чакащ
                $form->rec->state = 'waiting';
            }
            
            $form->rec->errMsg = null;
            
            // Упдейтва състоянието и данните за имейл-а
            blast_Emails::save($form->rec, 'state,sendPerCall,activatedBy,modifiedBy,modifiedOn, sendingDay, sendingFrom, sendingTo, errMsg');
            
            $updateCntArr = self::updateEmailList($form->rec->id);
            $updateCnt = $updateCntArr['add'] ?? 0;
            $removeCnt = $updateCntArr['remove'] ?? 0;
            
            // В зависимост от броя на обновления променяме състоянието
            if ($updateCnt) {
                if ($updateCnt == 1) {
                    $msg = 'Добавен е|* ' . $updateCnt . ' |запис';
                } else {
                    $msg = 'Добавени са|* ' . $updateCnt . ' |записа';
                }
            } else {
                $msg = 'Не са добавени нови записи';
            }
            
            if ($removeCnt) {
                if ($removeCnt == 1) {
                    $msg .= '|*. Премахнат е|* ' . $removeCnt . ' |запис';
                } else {
                    $msg .= '|*. Премахнати са|* ' . $removeCnt . ' |записа';
                }
            }
            
            // Добавяме ново съобщени
            status_Messages::newStatus($msg);
            
            // След успешен запис редиректваме
            $link = array('blast_Emails', 'single', $rec->id);
            
            self::logRead('Активиране', $rec->id);
            
            // Редиректваме
            return new Redirect($link, '|Успешно активирахте циркулярния имейл');
        }
        
        // Стойности по подразбиране
        $perMin = $rec->sendPerCall ? $rec->sendPerCall : 5;
        $form->setDefault('sendPerCall', $perMin);
        $form->setDefault('sendingDay', $rec->sendingDay);
        $form->setDefault('sendingFrom', $rec->sendingFrom);
        $form->setDefault('sendingTo', $rec->sendingTo);
        
        // Добавяме бутоните на формата
        $form->toolbar->addSbBtn('Запис', 'save', null, 'ef_icon = img/16/disk.png, title=Запис на документа');
        $form->toolbar->addBtn('Отказ', $retUrl, null, 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');
        
        // Добавяме титлата на формата
        $form->title = 'Стартиране на масово разпращане';
        $subject = $this->getVerbal($rec, 'subject');
        $date = dt::mysql2verbal($rec->createdOn);
        
        // Добавяме във формата информация, за да знаем за кое писмо става дума
        $form->info = new ET('[#1#]', tr("|*<b>|Писмо|*<i class='blueText'>: {$subject} / {$date}</i></b>"));
        
        // Вземаме един запис за персонализиране
        $personalizationArr = $srcClsInst->getPresonalizationArr($rec->perSrcObjectId, 1);
        
        // Вземаме елемента
        $detArr = array_pop($personalizationArr);
        
        // Тялото на съобщението
        $body = $this->getEmailBody($rec, $detArr);
        
        // Деескейпваме плейсхолдерите в текстовата част
        $body->text = core_ET::unEscape($body->text);
        
        // Получаваме изгледа на формата
        $tpl = $form->renderHtml();
        
        // Добавяме превю на първия бласт имейл, който ще изпратим
        $preview = new ET("<div class='preview-holder'><div style='margin-top:20px; margin-bottom:-10px; padding:5px;'><b>" . tr('Примерен имейл') . "</b></div><div class='scrolling-holder'>[#BLAST_HTML#]<div class='clearfix21'></div><pre class=\"document\">[#BLAST_TEXT#]</pre></div></div>");
        
        // Добавяме към шаблона
        $preview->append($body->html, 'BLAST_HTML');
        $preview->append(core_Type::escape($body->text), 'BLAST_TEXT');
        
        // Добавяме изгледа към главния шаблон
        $tpl->append($preview);
        
        return self::renderWrapping($tpl);
    }
    
    
    /**
     * Помощна функция, за проверка дали се изпраща от частна мрежа и линковете ще са коректни
     *
     * @param core_Form $form
     * @param string    $errField
     */
    protected function checkHost($form, $errField)
    {
        if (core_App::checkCurrentHostIsPrivate()) {
            $host = defined('BGERP_ABSOLUTE_HTTP_HOST') ? BGERP_ABSOLUTE_HTTP_HOST : $_SERVER['HTTP_HOST'];
            
            $err = "Внимание|*! |Понеже системата работи на локален адрес|* ({$host}), |то линковете в изходящото писмо няма да са достъпни от други компютри в Интернет|*.";
            
            $form->setWarning($errField, $err);
        }
    }
    
    
    /**
     * Обновява списъка с имейлите
     */
    public function act_Update()
    {
        // Права за работа с екшън-а
        $this->requireRightFor('update');
        
        $id = Request::get('id', 'int');
        
        // Очакваме да има такъв запис
        expect($rec = $this->fetch($id));
        
        // URL' то където ще се редиректва при отказ
        $retUrl = getRetUrl();
        $retUrl = ($retUrl) ? ($retUrl) : (array($this, 'single', $id));
        
        // Очакваме потребителя да има права за обновяване на съответния запис
        $this->requireRightFor('update', $rec);
        
        // Обновяваме списъка с имейлите
        $updateCntArr = blast_Emails::updateEmailList($rec);
        $updateCnt = $updateCntArr['add'];
        $removeCnt = $updateCntArr['remove'];
        
        $updateMsg = '';
        
        // В зависимост от броя на обновления променяме състоянието
        if ($updateCnt || $removeCnt) {
            if ($updateCnt) {
                if ($updateCnt == 1) {
                    $updateMsg = '|Добавен е|* ' . $updateCnt . ' |запис';
                } else {
                    $updateMsg = '|Добавени са|* ' . $updateCnt . ' |записа';
                }
            }
            
            if ($removeCnt) {
                if ($updateMsg) {
                    $updateMsg .= '|*. ';
                }
                if ($removeCnt == 1) {
                    $updateMsg .= 'Премахнат е|* ' . $removeCnt . ' |запис';
                } else {
                    $updateMsg .= 'Премахнати са|* ' . $removeCnt . ' |записа';
                }
            }
            
            $rec->progress = blast_EmailSend::getSendingProgress($rec->id);
            
            // Ако състоянието е затворено, активираме имейла
            if ($rec->state == 'closed') {
                $rec->state = 'active';
            }
            
            $this->save($rec);
        } else {
            $updateMsg = '|Няма нови записи за добавяне';
        }
        
        self::logRead('Обновяване на списъка', $rec->id);
        
        return new Redirect($retUrl, $updateMsg);
    }
    
    
    /**
     * Екшън за спиране
     */
    public function act_Stop()
    {
        $this->requireRightFor('stop');
        
        //Очакваме да има такъв запис
        expect($id = Request::get('id', 'int'));
        
        expect($rec = $this->fetch($id));
        
        // Очакваме да има права за записа
        $this->requireRightFor('stop', $rec);
        
        //Очакваме потребителя да има права за спиране
        $this->haveRightFor('stop', $rec);
        
        $link = array('blast_Emails', 'single', $rec->id);
        
        //Променяме статуса на спрян
        $recUpd = new stdClass();
        $recUpd->id = $rec->id;
        $recUpd->state = 'stopped';
        
        blast_Emails::save($recUpd);
        
        self::logRead('Спиране', $rec->id);
        
        // Редиректваме
        return new Redirect($link, '|Успешно спряхте циркулярния имейл');
    }
    
    
    /**
     * Добавяне или премахване на имейл в блокираните
     */
    public function act_Unsubscribe()
    {
        $conf = core_Packs::getConfig('blast');
        
        // GET променливите от линка
        $mid = Request::get('m');
        $lang = Request::get('lg');
        $id = (int) Request::get('id');
        $uns = Request::get('uns');
        
        expect($id);
        
        $rec = $this->fetch($id);
        expect($rec);
        
        $cid = $rec->containerId;
        
        expect($cid);
        
        if (!core_Users::isPowerUser()) {
            expect($mid);
        }
        
        if (!$lang || ($lang == 'auto')) {
            if (!empty($rec->perSrcClassId)) {
                $perClsInst = cls::getInterface('bgerp_PersonalizationSourceIntf', $rec->perSrcClassId);
                $lang = $perClsInst->getPersonalizationLg($rec->perSrcObjectId ?? null);
            } else {
                $lang = 'en';
            }
        }
        
        $allLangArr = arr::make(EF_LANGUAGES);
        
        $pushedLg = false;
        
        if (!empty($allLangArr[$lang])) {
            // Сменяме езика за да може да  се преведат съобщенията
            core_Lg::push($lang);
            
            $pushedLg = true;
        }
        
        // Шаблон
        $tpl = new ET("<div class='unsubscribe'> [#text#][#link#] </div>");
        
        //Проверяваме дали има такъв имейл
        if (!($hRec = doclog_Documents::fetchHistoryFor($cid, $mid))) {
            
            //Съобщение за грешка, ако няма такъв имейл
            $tpl->append('<p>' . tr($conf->BGERP_BLAST_NO_MAIL) . '</p>', 'text');
            
            if ($pushedLg) {
                // Връщаме предишния език
                core_Lg::pop();
            }
            
            return $tpl;
        }
        
        // Имейла на потребителя
        $email = $hRec->data->to;
        
        // Ако имейл-а е в листата на блокираните имейли или сме натиснали бутона за премахване от листата
        if (($uns == 'del') || ((!$uns) && (email_AddressesInfo::isBlocked($email)))) {
            
            // Какво действие ще правим след натискане на бутона
            $act = 'add';
            
            // Какъв да е текста на бутона
            $click = 'Добави';
            
            // Добавяме имейл-а в листата на блокираните
            if ($uns) {
                email_AddressesInfo::blockEmail($email);
            }
            
            $text = $conf->BGERP_BLAST_SUCCESS_REMOVED;
        } elseif ($uns == 'add') {
            $act = 'del';
            $click = 'Премахване';
            
            // Премахваме имейл-а от листата на блокираните имейли
            email_AddressesInfo::unBlockEmail($email);
            $text = $conf->BGERP_BLAST_SUCCESS_ADD;
        } else {
            $act = 'del';
            $click = 'Блокиране';
            
            $text = $conf->BGERP_BLAST_UNSUBSCRIBE;
        }
        
        $url = self::getUnsubscribeUrl($id, $lang, $mid, array('uns' => $act));
        
        // Генерираме бутон за отписване или вписване
        $link = ht::createBtn($click, $url);
        
        $text = tr($text);
        
        $text = '<p>' . $text . '<p>';
        
        $text = new ET($text);
        $Email = cls::get('type_Email');
        $text->replace($Email->toVerbal($email), 'email');
        
        $tpl->append($text, 'text');
        $tpl->append($link, 'link');
        
        if ($pushedLg) {
            // Връщаме предишния език
            core_Lg::pop();
        }
        
        return $tpl;
    }
    
    
    /**
     * Изпълнява се след подготвяне на формата за редактиране
     *
     * @param blast_Emails $mvc
     * @param object       $res
     * @param object       $data
     */
    public static function on_AfterPrepareEditForm(&$mvc, &$res, &$data)
    {
        $form = $data->form;
        $canUnsubscribe = $form->rec->canUnsubscribe ?? 'yes';
        $form->setDefault('canUnsubscribe', $canUnsubscribe);

        if ($canUnsubscribe == 'no') {
            $form->setField('unsubscribe', 'input=none');
        }

        $defPerSrcClassId = null;
        $currUserId = core_Users::getCurrent();
        
        // Ако не е подаден клас да е blast_List
        $listClassId = blast_Lists::getClassId();

        $cover = null;
        if (isset($form->rec->folderId)) {
            $cover = doc_Folders::getCover($form->rec->folderId);
            
            $coverClassName = strtolower($cover->className);
            
            if ($coverClassName != 'doc_unsortedfolders') {
                $defPerSrcClassId = $cover->getInstance()->getClassId();
            }
        }
        
        if (!isset($defPerSrcClassId)) {
            $defPerSrcClassId = $listClassId;
        }
        
        $data->form->setDefault('perSrcClassId', $defPerSrcClassId);
        
        // Инстанция на източника за персонализация
        $perSrcClassId = $data->form->rec->perSrcClassId ?? $defPerSrcClassId;
        $perClsInst = cls::getInterface('bgerp_PersonalizationSourceIntf', $perSrcClassId);

        // id на обекта на персонализация
        $perSrcObjId = $data->form->rec->perSrcObjectId ?? null;

        $perBody = $perClsInst->getPersonalizationBody($perSrcObjId, false);
        $data->form->setDefault('body', $perBody);
        
        $pFingerPrint = array();

        $perOptArr = array();
        if ($cover) {
            $perOptArr = $perClsInst->getPersonalizationOptionsForId($cover->that);
        }

        // Обхождаме всички опции
        foreach ((array) $perOptArr as $id => $name) {
            
            // Проверяваме дали може да се персонализира
            // Тряба да се проверява в getPersonalizationOptions()
//            if (!$perClsInst->canUsePersonalization($id)) continue;
            
            // Описание на полетата
            $descArr = $perClsInst->getPersonalizationDescr($id);
            
            if (!empty($descArr)) {
                asort($descArr);
                $dKeys = array_keys($descArr);
                $pFingerPrint[$id] = md5(implode('|', $dKeys));
            }
            
            // Ако няма полета за имейл
            if (!self::getEmailFields($descArr)) {
                
                // Премахваме от опциите
                unset($perOptArr[$id]);
            }
        }
        
        if (isset($perSrcObjId)) {
            
            if ($form->cmd != 'refresh') {
                // Очакваме да може да персонализира, ако не се редактира записа
                if (empty($form->rec->id)) {
                    expect($perClsInst->canUsePersonalization($perSrcObjId));
                }
            }
            
            // Заглавието за персонализация
            $perTitle = $perClsInst->getPersonalizationTitle($perSrcObjId, false);
            
            $oHash = $pFingerPrint[$perSrcObjId] ?? null;
            
            if ($oHash) {
                foreach ($pFingerPrint as $id => $hash) {
                    if ($hash != $oHash) {
                        unset($perOptArr[$id]);
                    }
                }
            } else {
                $perOptArr = array();
            }
            
            // Да може да се избере само подадения обект
            $perOptArr[$perSrcObjId] = $perTitle;
            $form->setOptions('perSrcObjectId', $perOptArr);
        } else {
            
            
            if (!$perOptArr) {
                $msg = '|Няма източник, който да може да се използва за персонализация';
                
                $redirectUrl = array();
                
                if (($defPerSrcClassId != $listClassId) && ($cover && $cover->instance)) {
                    if ($cover->instance->haveRightFor('single', $cover->that)) {
                        $redirectUrl = array($cover->instance, 'single', $cover->that);
                    }
                }
                
                // Правата и URL-ът са на модела зад адаптера на интерфейса
                $perSrcMvc = $perClsInst->class;
                if (empty($redirectUrl) && $perSrcMvc->haveRightFor('list')) {
                    $redirectUrl = array($perSrcMvc, 'list');
                }
                
                if (empty($redirectUrl)) {
                    $redirectUrl = getRetUrl();
                }
                
                redirect($redirectUrl, false, $msg);
            }
            
            // Задаваме опциите
            $form->setOptions('perSrcObjectId', $perOptArr);
        }

        if (!$perSrcObjId) {
            $perSrcObjId = key($perOptArr);
        }

        $defLg = $form->rec->lg ?? null;
        if ($defLg == 'auto') {
            unset($defLg);
        }

        if (!isset($defLg)) {
            $defLg = $perClsInst->getPersonalizationLg($perSrcObjId);
        }

        $unsubscribeText = blast_Setup::get('UNSUBSCRIBE_TEXT_FOOTER');

        if (!$defLg || $defLg == 'auto') {
            $defLg = core_Lg::getCurrent();
        }
        core_Lg::push($defLg);
        $unsubscribeText = tr($unsubscribeText);
        core_Lg::pop();

        if ($canUnsubscribe != 'no') {
            $form->setDefault('unsubscribe', $unsubscribeText);
        }

        $form->setDefault('perSrcObjectId', $perSrcObjId);
        $form->setDefault('lg', $defLg);

        if (!empty($form->rec->id)) {
            $form->fields['perSrcObjectId']->removeAndRefreshForm = 'lg';
        }
        
        try {
            // Само имейлите достъпни до потребителя да се показват
            $emailOption = email_Inboxes::getFromEmailOptions($form->rec->folderId ?? null);
        } catch (ErrorException $e) {
            email_Inboxes::redirect();
            $emailOption = array();
        }
        
        $form->setOptions('from', $emailOption);
        
        // Ако създаваме нов, тогава попълва данните за адресата по - подразбиране
        $rec = $data->form->rec;
        
        if (empty($rec->id) && ($data->action ?? null) != 'clone') {
            
            // По подразбиране да е избран текущия имейл на потребителя
            $form->setDefault('from', email_Outgoings::getDefaultInboxId($rec->folderId ?? null));
            
            $fieldsArr = array('company' => 'company',
                'person' => 'person',
                'email' => 'email',
                'tel' => 'tel',
                'fax' => 'fax',
                'country' => 'country',
                'pCode' => 'pCode',
                'place' => 'place',
                'address' => 'address');
            
            if ($perSrcObjId) {
                $fieldsArr = $perClsInst->getPersonalizationDescr($perSrcObjId);
            }
            
            $rec->recipient = !empty($fieldsArr['company']) ? '[#company#]' : '';
            $rec->attn = !empty($fieldsArr['person']) ? '[#person#]' : '';
            $rec->email = !empty($fieldsArr['email']) ? '[#email#]' : '';
            $rec->tel = !empty($fieldsArr['tel']) ? '[#tel#]' : '';
            $rec->fax = !empty($fieldsArr['fax']) ? '[#fax#]' : '';
            $rec->country = !empty($fieldsArr['country']) ? '[#country#]' : '';
            $rec->pcode = !empty($fieldsArr['pCode']) ? '[#pCode#]' : '';
            $rec->place = !empty($fieldsArr['place']) ? '[#place#]' : '';
            $rec->address = !empty($fieldsArr['address']) ? '[#address#]' : '';
        }
        
        //Добавя в лист само списъци с имейли
        $query = blast_Lists::getQuery();
        $query->where("#keyField = 'email'");
        $query->where("#state != 'rejected'");
        $query->orderBy('createdOn', 'DESC');
        
        // Премахваме избрания списък
        if ($perSrcClassId && $perSrcObjId) {
            if (cls::getInterface('bgerp_PersonalizationSourceIntf', $perSrcClassId)->class instanceof blast_Lists) {
                $query->where(array("#id != '[#1#]'", $perSrcObjId));
            }
        }
        
        $lists = array();
        
        // Обхождаме откритите резултати
        while ($rec = $query->fetch()) {
            // Добавяме в масива
            $lists[$rec->id] = blast_Lists::getVerbal($rec, 'title');
        }

        if (empty($lists)) {
            $data->form->setField('negativeList', 'input=none');
        } else {
            $lists = array('' => '') + $lists;

            // Показваме всички списъци
            $form->setSuggestions('negativeList', $lists, $form->rec->id ?? null);
        }
    }
    
    
    /**
     * Изпълнява се след въвеждането на даните от формата
     *
     * @param blast_Emails $mvc
     * @param core_Form    $form
     */
    public function on_AfterInputEditForm($mvc, &$form)
    {
        $rec = $form->rec;

        // Ако сме субмитнали формата
        if ($form->isSubmitted()) {
            
            // "От" идва от заявката - нова стойност само от кутиите, които се предлагат на потребителя в папката
            if (!empty($rec->from) && (empty($rec->id) || $rec->from != $mvc->fetchField($rec->id, 'from', false))) {
                try {
                    $fromOptions = email_Inboxes::getFromEmailOptions($rec->folderId ?? null);
                } catch (core_exception_Expect $e) {
                    $fromOptions = array();
                }
                if (!isset($fromOptions[$rec->from])) {
                    $form->setError('from', 'Нямате право да изпращате от този имейл');
                }
            }
            
            // Ако ще се прикачат документи или файлове
            // Проверяваме разширенията им
            if (!empty($rec->attachments)) {
                $attachArr = type_Set::toArray($rec->attachments);
                $docsSizesArr = $filesSizesArr = array();
                
                if (!empty($attachArr['documents'])) {
                    // Прикачените документи
                    $docsArr = $mvc->getDocuments($rec);
                    $docsSizesArr = $mvc->getDocumentsSizes($docsArr);
                }
                
                if (!empty($attachArr['files'])) {
                    // The container index reflects the saved email. Validate the body being submitted.
                    $attachmentsArr = fileman_RichTextPlg::getFiles($rec->body ?? '');
                    foreach (array_keys($attachmentsArr) as $fh) {
                        $size = fileman_Files::fetchByFh($fh, 'fileLen');
                        if (!is_numeric($size)) {
                            $form->setError('attachments', "Не може да се определи размерът на прикачения файл|* {$fh}.");
                            break;
                        }
                        $filesSizesArr[$fh] = $size;
                    }
                }
                
                // Проверяваме дали размерът им е над допсутимият
                $allAttachmentsArr = array_merge((array) $docsSizesArr, (array) $filesSizesArr);
                
                if (!$mvc->checkMaxAttachedSize($allAttachmentsArr)) {
                    
                    if (!empty($attachArr['documents']) && !empty($attachArr['files'])) {
                        $str = 'файлове и документи';
                    } elseif (!empty($attachArr['documents'])) {
                        $str = 'документи';
                    } else {
                        $str = 'файлове';
                    }
                    
                    Mode::push('text', 'plain');
                    try {
                        $docAndFilesSizeVerbal = $mvc->getVerbalSizesFromArray($allAttachmentsArr);
                        $allowedSize = cls::get('fileman_FileSize')->toVerbal($mvc->getMaxAttachFileSizeLimit());
                    } finally {
                        Mode::pop('text');
                    }
                    
                    $form->setError('attachments', "Максималният разрешен общ размер на прикачените|* {$str} |е|* {$allowedSize}, |а в това писмо те са|* {$docAndFilesSizeVerbal}.");
                }
            }
        }
        
        // Ако сме субмитнали формата
        // Проверява за плейсхолдери, които липсват в източника
        if ($form->isSubmitted()) {
            $classInst = cls::getInterface('bgerp_PersonalizationSourceIntf', $rec->perSrcClassId);
            
            // Масив с всички записи
            $recArr = (array) $form->rec;
            
            // Вземаме Относно и Съобщение
            $bodyAndSubject = ($recArr['body'] ?? '') . ' ' . ($recArr['subject'] ?? '') . ' ' . ($recArr['unsubscribe'] ?? '');
            
            // Масив с данни от плейсхолдера
            $nRecArr = array();
            $nRecArr['recipient'] = $recArr['recipient'] ?? '';
            $nRecArr['attn'] = $recArr['attn'] ?? '';
            $nRecArr['email'] = $recArr['email'] ?? '';
            $nRecArr['tel'] = $recArr['tel'] ?? '';
            $nRecArr['fax'] = $recArr['fax'] ?? '';
            $nRecArr['country'] = $recArr['country'] ?? '';
            $nRecArr['pcode'] = $recArr['pcode'] ?? '';
            $nRecArr['place'] = $recArr['place'] ?? '';
            $nRecArr['address'] = $recArr['address'] ?? '';

            $allRecsWithPlaceHolders = '';
            
            // Обикаляме всички останали стойности в масива
            foreach ($nRecArr as $field) {
                
                // Всички данни ги записваме в една променлива
                $allRecsWithPlaceHolders .= ' ' . $field;
            }
            
            // Създаваме шаблон
            $tpl = new ET($allRecsWithPlaceHolders);
            
            // Вземаме всички шаблони, които се използват
            $allPlaceHolder = $tpl->getPlaceHolders();
            
            // Шаблон на Относно и Съобщение
            $bodyAndSubTpl = new ET($bodyAndSubject);
            
            // Вземаме всички шаблони, които се използват
            $bodyAndSubPlaceHolder = $bodyAndSubTpl->getPlaceHolders();
            
            $fieldsArr = array();
            
            // Полетата и описаниите им, които ще се използва за персонализация
            $onlyAllFieldsArr = $classInst->getPersonalizationDescr($rec->perSrcObjectId);
            
            // Създаваме масив с ключ и стойност имената на полетата, които ще се заместват
            foreach ((array) $onlyAllFieldsArr as $field => $dummy) {
                // Тримваме полето
                $field = trim($field);
                
                // Името в долен регистър
                $field = strtolower($field);
                
                // Добавяме в масива
                $fieldsArr[$field] = $field;
            }
            
            // Премахваме дублиращите се плейсхолдери
            $allPlaceHolder = array_unique($allPlaceHolder);
            
            $warningPlaceHolderArr = array();
            $warning = $error = '';
            
            // Търсим всички полета, които сме въвели, но ги няма в полетата за заместване
            foreach ($allPlaceHolder as $placeHolder) {
                $placeHolderL = strtolower($placeHolder);
                
                // Ако плейсхолдера го няма във листа
                if (empty($fieldsArr[$placeHolderL])) {
                    
                    // Добавяме към съобщението за предупреждение
                    $warning .= ($warning) ? ", {$placeHolder}" : $placeHolder;
                    
                    // Стринг на плейсхолдера
                    $placeHolderStr = '[#' . $placeHolder . '#]';
                    
                    // Добавяме го в масива
                    $warningPlaceHolderArr[$placeHolderStr] = $placeHolderStr;
                }
            }
            
            // Премахваме дублиращите се плейсхолдери
            $bodyAndSubPlaceHolder = array_unique($bodyAndSubPlaceHolder);
            
            // Търсим всички полета, които сме въвели, но ги няма в полетата за заместване
            foreach ($bodyAndSubPlaceHolder as $placeHolder) {
                $placeHolderL = strtolower($placeHolder);
                
                // Ако плейсхолдера го няма във листа
                if (empty($fieldsArr[$placeHolderL])) {
                    
                    // Добавяме към съобщението за грешка
                    $error .= ($error) ? ", {$placeHolder}" : $placeHolder;
                }
            }
            
            // Показваме грешка, ако има шаблони, които сме въвели в повече в Относно и Съощение
            if ($error) {
                $form->setError('*', "|Шаблоните, които сте въвели ги няма в източника|*: {$error}");
            }
            
            // Показваме предупреждение за останалите шаблони
            if ($warning) {
                
                // Сетваме грешката
                $form->setWarning('*', "|Шаблоните, които сте въвели ги няма в източника|*: {$warning}");
                
                // При игнориране на грешката
                if (!$form->gotErrors()) {
                    
                    // Обхождаме масива с стойност
                    foreach ($nRecArr as $field => $val) {
                        
                        // Премахваме всички плейсхолдери, които не се използват
                        $val = str_ireplace((array) $warningPlaceHolderArr, '', $val);
                        
                        // Добавяме към записа
                        $form->rec->{$field} = $val;
                    }
                }
            }
        }
        
        if ($form->isSubmitted()) {
            $mvc->checkHost($form, 'body');
        }
    }
    
    
    /**
     * Връща допустимия размер на прикачените файлове/докумети
     *
     * @return int
     */
    public static function getMaxAttachFileSizeLimit_()
    {
        // 1 МБ
        $res = 1048576;
        
        return $res;
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, необходимо за това действие
     *
     * @param blast_Emails $mvc
     * @param string       $roles
     * @param string       $action
     * @param object       $rec
     */
    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        // Трябва да има права за сингъла на документа, за да може да активира, спира и/или обновява
        if ((($action == 'activate') || ($action == 'stop') || ($action == 'update')) && $rec) {
            if (!$mvc->haveRightFor('single', $rec)) {
                $roles = 'no_one';
            }
        }
        
        if ($action == 'close' && isset($rec) && $roles != 'no_one') {
            if (($rec->state != 'draft') && ($rec->state != 'closed')) {
                $roles = 'no_one';
            }
        }
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид
     *
     * @param blast_Emails $mvc
     * @param object       $row
     * @param object       $rec
     */
    public static function on_AfterRecToVerbal($mvc, $row, $rec)
    {
        $blue = new color_Object('#2244cc');
        $grey = new color_Object('#bbb');
        
        $progressPx = min(100, round(100 * ($rec->progress ?? 0)));
        $progressRemainPx = 100 - $progressPx;
        $row->progressBar = "<div style='white-space: nowrap; display: inline-block;'><div style='display:inline-block;top:-5px;border-bottom:solid 10px {$blue}; width:{$progressPx}px;'> </div><div style='display:inline-block;top:-5px;border-bottom:solid 10px {$grey};width:{$progressRemainPx}px;'></div></div>";
        
        //При рендиране на листовия изглед показваме дали ще се прикачат файловете и/или документите
        $attachArr = type_Set::toArray($rec->attachments ?? null);
        
        if (!empty($attachArr['files'])) {
            $row->Files = tr('Файловете');
        }
        
        if (!empty($attachArr['documents'])) {
            $row->Documents = tr('Документите');
        }
        
        // Манипулатора на документа
        $row->handle = $mvc->getHandle($rec->id);
        
        // Линка към обекта, който се използва за персонализация
        if (!empty($rec->perSrcClassId) && isset($rec->perSrcObjectId)) {
            if (cls::load($rec->perSrcClassId, true)) {
                $inst = cls::getInterface('bgerp_PersonalizationSourceIntf', $rec->perSrcClassId);
                
                if ($inst->canUsePersonalization($rec->perSrcObjectId)) {
                    $row->srcLink = $inst->getPersonalizationSrcLink($rec->perSrcObjectId);
                }
            }
        }
        
        if (!empty($rec->errMsg)) {
            $row->errMsg = tr('|*' . $rec->errMsg);
            $row->errMsg = type_Varchar::escape($row->errMsg);
        }
    }
    
    
    /**
     * Добавя съответните бутони в лентата с инструменти, в зависимост от състоянието
     *
     * @param blast_Emails $mvc
     * @param object       $data
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $rec = $data->rec;
        $state = $data->rec->state;
        
        if (($state == 'draft') || ($state == 'stopped')) {
            
            // Добавяме бутона Активирай, ако състоянието е чернова или спряно
            
            if ($mvc->haveRightFor('activate', $rec)) {
                $data->toolbar->addBtn('Активиране', array($mvc, 'Activation', $rec->id), 'ef_icon = img/16/lightning.png, title=Активирай документа');
            }
        }
        
        if (($state != 'stopped') && ($state != 'draft')) {
            
            // Добавяме бутона Спри, ако състоянието е активно или изчакване
            if (($state == 'waiting') || ($state == 'active')) {
                if ($mvc->haveRightFor('stop', $rec)) {
                    $data->toolbar->addBtn('Спиране', array($mvc, 'Stop', $rec->id), 'ef_icon = img/16/gray-close.png, title=Прекратяване на действието');
                }
            }
            
            // Добавяме бутон за обновяване в, ако състоянието е активно, изчакване или затворено
            if (($state == 'waiting') || ($state == 'active') || ($state == 'closed')) {
                if ($mvc->haveRightFor('update', $rec)) {
                    $data->toolbar->addBtn('Обновяване', array($mvc, 'Update', $rec->id), null, array('ef_icon' => 'img/16/update-icon.png', 'row' => '1', 'title' => 'Добави новите имейли към списъка'));
                }
            }
        }
    }
    
    
    /**
     * Променяме шаблона в зависимост от мода
     *
     * @param blast_Emails $mvc
     * @param core_ET      $tpl
     * @param object       $data
     */
    public function on_BeforeRenderSingleLayout($mvc, &$tpl, $data)
    {
        //Рендираме шаблона
        if (Mode::is('text', 'xhtml') || Mode::is('printing')) {
            //Ако сме в xhtml (изпращане) режим, рендираме шаблона за изпращане
            $mvc->singleLayoutFile = 'blast/tpl/SingleLayoutBlast.shtml';
        } elseif (Mode::is('text', 'plain')) {
            //Ако сме в текстов режим, рендираме txt
            $mvc->singleLayoutFile = 'blast/tpl/SingleLayoutBlast.txt';
        } else {
            $mvc->singleLayoutFile = 'blast/tpl/SingleLayoutEmails.shtml';
        }
    }
    
    
    /**
     * След рендиране на синъл обвивката
     *
     * @param blast_Emails $mvc
     * @param core_ET      $tpl
     * @param object       $data
     */
    public function on_AfterRenderSingleLayout($mvc, &$tpl, $data)
    {
        // Полета До и Към
        $attn = ($data->row->recipient ?? '') . ($data->row->attn ?? '');
        $attn = trim($attn);
        
        // Ако нямаме въведени данни До: и Към:, тогава не показваме имейл-а, и го записваме в полето До:
        if (!$attn) {
            $data->row->recipientEmail = $data->row->email ?? null;
            unset($data->row->email);
        }
        
        // Полета Град и Адрес
        $addrStr = ($data->row->place ?? '') . ($data->row->address ?? '');
        $addrStr = trim($addrStr);
        
        // Ако липсва адреса и града
        if (!$addrStr) {
            
            // Не се показва и пощенския код
            unset($data->row->pcode);
            
            // Ако имаме До: и Държава, и нямаме адресни данни, тогава добавяме държавата след фирмата
            if (!empty($data->row->recipient)) {
                $data->row->firmCountry = $data->row->country ?? null;
            }
            
            // Не се показва и държавата
            unset($data->row->country);
            
            $telFaxStr = ($data->row->tel ?? '') . ($data->row->fax ?? '');
            $telFaxStr = trim($telFaxStr);

            // Имейла е само в дясната част, преместваме в ляво
            if (!$telFaxStr) {
                $data->row->emailLeft = $data->row->email ?? null;
                unset($data->row->email);
            }
        }
        
        // Рендираме шаблона
        if (!Mode::is('text', 'xhtml') && !Mode::is('text', 'plain') && !Mode::is('printing')) {
            
            // Записите
            $rec = $data->rec;
            
            if (empty($data->row->sendingDay)) {
                $data->row->sendingDay = tr('Всеки ден');
            }
            
            // Ако състоянието е активирано или чернов
            if ($rec->state == 'active' || $rec->state == 'waiting') {
                $nextStartTime = self::getNextStartTime($rec, core_Cron::getNextStartTime(self::$cronSytemId));
                
                $data->row->NextStartTime = dt::mysql2verbal($nextStartTime, 'smartTime');
            }
        }
    }
    
    
    /**
     * Връща времето на следващото стартиране
     *
     * @param object              $rec
     * @param NULL|datetime|FALSE $nextStartTime
     *
     * @return datetime|string
     */
    protected static function getNextStartTime($rec, $nextStartTime = null)
    {
        if (!$nextStartTime) {
            $nextStartTime = dt::now();
        }
        
        $nowF = dt::now(false);
        
        $today = dt::mysql2timestamp($nowF);
        
        $sendingFrom = $sendingTo = null;
        if (!empty($rec->sendingFrom)) {
            $sendingFrom = $today + $rec->sendingFrom;
            $sendingFrom = dt::timestamp2Mysql($sendingFrom);
        }
        
        if (!empty($rec->sendingTo)) {
            $sendingTo = $today + $rec->sendingTo;
            $sendingTo = dt::timestamp2Mysql($sendingTo);
        }
        
        $sendingArr = type_Set::toArray($rec->sendingDay ?? null);
        
        $dayOfWeek = date('w');
        
        $haveNextStartTime = false;
        
        if (empty($sendingArr) || !empty($sendingArr[$dayOfWeek])) {
            if ((($nextStartTime >= $sendingFrom) || !$sendingFrom) && (($nextStartTime < $sendingTo) || !$sendingTo)) {
                $haveNextStartTime = true;
            }
        }
        
        if (!$haveNextStartTime) {
            $nextStartDay = null;
            
            foreach ($sendingArr as $sendingDay) {
                if ($sendingDay >= $dayOfWeek) {
                    if ($sendingDay == $dayOfWeek) {
                        if (dt::now() >= $sendingTo) {
                            continue;
                        }
                    }
                    
                    $nextStartDay = $sendingDay;
                    break;
                }
            }
            
            if (!isset($nextStartDay)) {
                if ($dw = ($sendingArr[$dayOfWeek] ?? null)) {
                    if (!$sendingTo || ($nextStartTime < $sendingTo)) {
                        $nextStartDay = $dw;
                    }
                }
                
                if (!isset($nextStartDay)) {
                    if (!empty($sendingArr)) {
                        $nextStartDay = 7 + min($sendingArr);
                    } else {
                        $nextStartDay = $dayOfWeek;
                    }
                }
            }
            
            $nextStartTime = dt::addDays($nextStartDay - $dayOfWeek, $nowF);
            
            if (!empty($rec->sendingFrom)) {
                $nextStartTime = dt::addSecs($rec->sendingFrom, $nextStartTime);
            }
        }
        
        return $nextStartTime;
    }
    
    
    /**
     * След порготвяне на формата за филтриране
     *
     * @param blast_Emails $mvc
     * @param object       $data
     */
    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        // Да се показва полето за търсене
        $data->listFilter->showFields = 'search';
        
        $data->listFilter->view = 'horizontal';
        
        //Добавяме бутон "Филтрирай"
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        
        // Сортиране на записите по състояние и по времето им на започване
        $data->query->orderBy('state', 'ASC');
        $data->query->orderBy('id', 'DESC');
    }
    
    
    /**
     * Преди да подготвим данните за имейла, подготвяме rec
     *
     * @param blast_Emails $mvc
     * @param core_ET      $res
     * @param int          $id
     * @param string       $mode
     * @param object|NULL  $options
     */
    public function on_BeforeGetDocumentBody($mvc, &$res, $id, $mode = 'html', $options = null)
    {
        // Записите за имейла
        $emailRec = $mvc->fetch($id);
        
        // Очакваме да има такъв запис
        expect($emailRec);
        
        // Намираме преполагаемия език на съобщението
        core_Lg::push(self::getLanguage($emailRec->body, $emailRec->lg));
        
        $detDataArr = array();
        
        if (is_null($options)) {
            $options = new stdClass();
        }
        
        // Опитваме се да извлечен масива с данните
        if (!empty($options->__detArr)) {

            // Ако е подаден масива с данните
            $detDataArr = $options->__detArr;
        } elseif (!empty($options->detId)) {
            
            // Ако е подадено id, вместо масива
            $detDataArr = blast_EmailSend::getDataArr($options->detId);
        }
        
        if (trim($emailRec->unsubscribe ?? '')) {
            $unsUrl = self::getUnsubscribeUrl($id, $options->rec->lg ?? $emailRec->lg, doc_DocumentPlg::getMidPlace());
            
            $emailRec->unsubscribe = str_replace('[unsubscribe]', "[link={$unsUrl}]", $emailRec->unsubscribe);
            $emailRec->unsubscribe = str_replace('[/unsubscribe]', '[/link]', $emailRec->unsubscribe);
            
            $emailRec->body .= "\n\n[hr]\n[small]" . $emailRec->unsubscribe . '[/small]';
        }
        
        // Подготвяме данните за съответния имейл
        $mvc->prepareRec($emailRec, $detDataArr);
        
        // Обединяваме рековете и ги добавяме в опциите
        // За да може да запазим ->mid' от река
        $options->rec = (object) ((array) $emailRec + (array) ($options->rec ?? array()));
    }
    
    
    /**
     * HTML или plain text изгледа на документ при изпращане по емайл.
     *
     * Това е реализацията по подразбиране на интерфейсния метод doc_DocumentIntf::getDocumentBody()
     * Използва single view на мениджъра на документа.
     *
     * @param core_Mvc $mvc  мениджър на документа
     * @param core_ET  $res  генерирания текст под формата на core_ET шаблон
     * @param int      $id   първичния ключ на документа - key(mvc=$mvc)
     * @param string   $mode `plain` или `html`
     * @access private
     */
    public function on_AfterGetDocumentBody($mvc, &$res, $id, $mode = 'html', $options = null)
    {
        // Връщаме езика по подразбиране
        core_Lg::pop();
    }
    
    
    /**
     * Извършва се преди вземането на линк за документа
     *
     * @param blast_Emails $mvc
     * @param array        $res
     * @param int          $id
     * @param int          $userId
     * @param object       $data
     */
    public static function on_BeforeGetLinkedDocuments($mvc, &$res, $id, $userId = null, $data = null)
    {
        // id на детайла
        $detId = $data->detId;
        
        if (!$detId) {
            
            return ;
        }
        
        // Масив с данните
        $detArr = blast_EmailSend::getDataArr($detId);
        
        if (is_object($id)) {
            $rec = $id;
        } else {
            $rec = $mvc->fetch($id);
        }
        
        // Подготвяме записите
        $mvc->prepareRec($rec, $detArr);
        
        core_Users::sudo($userId);
        
        try {
            // Вземаме прикачените документи за този детайл с правата на активиралия потребител
            $attachedDocs = (array) doc_RichTextPlg::getAttachedDocs($rec->body);
        } catch (core_exception_Expect $e) {
            core_Users::exitSudo();
            
            return ;
        }
        
        core_Users::exitSudo();
        
        // Ако има прикачени документи
        if (countR($attachedDocs)) {
            $attachedDocs = array_keys($attachedDocs);
            $attachedDocs = array_combine($attachedDocs, $attachedDocs);
            
            $res = array_merge($attachedDocs, (array) $res);
        }
    }
    
    
    /**
     * Интерфейсен метод
     * Проверка дали нов документ може да бъде добавен в посочената папка, като начало на нишка.
     *
     * @see email_DocumentIntf
     *
     * @param int $folderId - id на папката
     *
     * @return bool
     */
    public static function canAddToFolder($folderId)
    {
        // Името на класа
        $coverClassName = strtolower(doc_Folders::fetchCoverClassName($folderId));
        
        // Може да се добавя само в проекти и в групи
        if (($coverClassName != 'doc_unsortedfolders') && ($coverClassName != 'crm_groups')) {
            
            return false;
        }
        
        return true;
    }
    
    
    /**
     * Интерфейсен метод на
     *
     * @see email_DocumentIntf
     *
     * @return object
     */
    public function getDocumentRow_($id)
    {
        $rec = $this->fetch($id);
        
        $row = new stdClass();
        
        $subject = $this->getVerbal($rec, 'subject');
        
        //Ако заглавието е празно, тогава изписва съответния текст
        if (!trim($subject)) {
            $subject = '[' . tr('Липсва заглавие') . ']';
        }
        
        //Заглавие
        $row->title = $subject;
        
        //Създателя
        $row->author = $this->getVerbal($rec, 'createdBy');
        
        //Състояние
        $row->state = $rec->state;
        
        //id на създателя
        $row->authorId = $rec->createdBy;
        
        $row->recTitle = $rec->subject;
        
        return $row;
    }
    
    
    /**
     * Функция, която се изпълнява от крона и стартира процеса на изпращане на blast
     */
    public function cron_SendEmails()
    {
        $this->sendEmails();
    }
    
    
    /**
     * Изпълнява се след създаването на модела
     */
    public static function on_AfterSetupMVC($mvc, &$res)
    {
        $conf = core_Packs::getConfig('blast');
        
        // За да получим минути
        $period = round($conf->BLAST_EMAILS_CRON_PERIOD / 60);
        
        //Данни за работата на cron
        $rec = new stdClass();
        $rec->systemId = self::$cronSytemId;
        $rec->description = 'Изпращане на много имейли';
        $rec->controller = $mvc->className;
        $rec->action = 'SendEmails';
        $rec->period = $period;
        $rec->offset = 0;
        $rec->delay = 0;
        $rec->timeLimit = $conf->BLAST_EMAILS_CRON_TIME_LIMIT;
        $res .= core_Cron::addOnce($rec);
        
        //Създаваме, кофа, където ще държим всички прикачени файлове на blast имейлите
        $Bucket = cls::get('fileman_Buckets');
        $res .= $Bucket->createBucket('Blast', 'Прикачени файлове в масовите имейли', null, '104857600', 'user', 'user');
    }
    
    
    /**
     * Реализация интерфейсния метод ::getUsedDocs()
     * Отбелязва използване на документа в документа за персонализация
     *
     * @param blast_Emails $mvc
     * @param array        $res
     * @param int          $id
     */
    public function on_AfterGetUsedDocs($mvc, &$res, $id)
    {
        $rec = $mvc->fetch($id);
        $srcClsInst = cls::getInterface('bgerp_PersonalizationSourceIntf', $rec->perSrcClassId);
        if (cls::haveInterface('doc_DocumentIntf', $srcClsInst->class)) {
            $cid = $srcClsInst->class->fetchField($rec->perSrcObjectId, 'containerId');
            $res[$cid] = $cid;
        }
    }


    /**
     * Създава списък за масово разпращане и циркулярен имейл с подадените данни
     *
     * @param array $listParams - blast_Lists::createList()
     * @param array $emailParams
     * text => тялото на имейла
     * subject => заглавието на имейла
     * fields => масив със стойности - recipient,attn,email,tel,fax,country,pcode,place,address
     * canUnsubscribe - дали имейла е системен - дали ще може да се отписват от него - yes|no
     * sharedUser - списък със споделените потребители към документа
     * lg - език на циркулярния имейл
     * folderId - език на циркулярния имейл
     *
     * @return array
     * [listId]
     * [blastId]
     */
    public static function createListAndEmail($listParams, $emailParams)
    {
        $emailParams += array('fields' => array(), 'canUnsubscribe' => 'yes', 'sharedUsers' => null, 'lg' => null, 'folderId' => null, 'text' => '', 'subject' => '');
        $listId = blast_Lists::createList($listParams);

        expect($listId);

        setIfNot($emailParams['fields']['email'], '[#email#]');
        setIfNot($emailParams['canUnsubscribe'], 'yes');

        $eParamsArr = array('canUnsubscribe' => $emailParams['canUnsubscribe']);

        if ($emailParams['sharedUsers'] !== false) {
            if (is_null($emailParams['sharedUsers'])) {
                $cu = core_Users::getCurrent();
                $emailParams['sharedUsers'][$cu] = $cu;
            }

            $eParamsArr['sharedUsers'] = type_UserList::fromArray($emailParams['sharedUsers']);
        }

        if ($emailParams['lg']) {
            $eParamsArr['lg'] = $emailParams['lg'];
        }

        if ($emailParams['folderId']) {
            $eParamsArr['folderId'] = $emailParams['folderId'];
        }

        $blId = self::createEmail('blast_Lists', $listId, $emailParams['text'], $emailParams['subject'], $emailParams['fields'], $eParamsArr);

        if ($blId) {
            $rec = self::fetch($blId);

            if ($rec->containerId && $rec->threadId && $rec->sharedUsers) {
                doc_ThreadUsers::addShared($rec->threadId, $rec->containerId, $rec->sharedUsers);
            }
        }

        return array('listId' => $listId, 'blastId' => $blId);
    }
}
