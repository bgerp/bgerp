<?php


/**
 * Абстрактен клас за наследяване от оферти
 *
 *
 * @category  bgerp
 * @package   deals
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
abstract class deals_QuotationMaster extends core_Master
{
    /**
     * Клас за сделка, който последва офертата
     */
    protected $dealClass;


    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'doc_DocumentIntf, doc_ContragentDataIntf, email_DocumentIntf';


    /**
     * Поле за търсене по дата
     */
    public $filterDateField = 'createdOn, date, modifiedOn';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'date, title=Документ, currencyId, folderId, state, createdOn, createdBy';


    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'paymentMethodId, reff, company, person, email, folderId';


    /**
     * Списък с корици и интерфейси, където може да се създава нов документ от този клас
     */
    public $coversAndInterfacesForNewDoc = 'crm_ContragentAccRegIntf';


    /**
     * Стратегии за дефолт стойностти
     */
    public static $defaultStrategies = array(
        'paymentMethodId' => 'clientCondition|lastDocUser|lastDoc',
        'currencyId' => 'lastDocUser|lastDoc|CoverMethod',
        'chargeVat' => 'defMethod',
        'others' => 'lastDocUser|lastDoc',
        'deliveryTermId' => 'clientCondition|lastDocUser|lastDoc',
        'deliveryPlaceId' => 'lastDocUser|lastDoc|',
        'company' => 'clientData',
        'pCode' => 'clientData',
        'place' => 'clientData',
        'address' => 'clientData',
        'person' => 'clientData',
        'email' => 'clientData',
        'tel' => 'clientData',
        'fax' => 'clientData',
        'contragentCountryId' => 'clientData',
        'contragentVatNo' => 'clientData',
        'uicNo' => 'clientData',
        'template' => 'lastDocUser|lastDoc|defMethod',
    );


    /**
     * Кои полета ако не са попълнени във визитката на контрагента да се попълнят след запис
     */
    public static $updateContragentdataField = array(
        'email' => 'email',
        'tel' => 'tel',
        'fax' => 'fax',
        'pCode' => 'pCode',
        'place' => 'place',
        'address' => 'address',
    );


    /**
     * Полета, които при клониране да не са попълнени
     *
     * @see plg_Clone
     */
    public $fieldsNotToClone = 'reff, date, expectedTransportCost, validFor';


    /**
     * Кои ключове да се тракват, кога за последно са използвани
     */
    public $lastUsedKeys = 'deliveryTermId, paymentMethodId, vatExceptionId';


    /**
     * Кои полета да са нередактируеми, ако има вече детайли
     */
    protected $readOnlyFieldsIfHaveDetail;


    /**
     * Поле за филтриране по дата
     */
    public $valiorFld = 'date';


    /**
     * Кое поле ще се оказва за подредбата на детайла
     */
    public $detailOrderByField = 'detailOrderBy';


    /**
     * Поле за валутен курс
     */
    public $rateFldName = 'currencyRate';


    /**
     * Задължителни полета на модела
     */
    protected static function setQuotationFields($mvc)
    {
        $mvc->FLD('date', 'date', 'caption=Дата');
        $mvc->FLD('reff', 'varchar(255,nullIfEmpty)', 'caption=Ваш реф.,class=contactData');
        $mvc->FLD('qPlace', 'varchar(255,nullIfEmpty)', 'caption=Място');

        $mvc->FLD('contragentClassId', 'class(interface=crm_ContragentAccRegIntf)', 'input=hidden,caption=Клиент');
        $mvc->FLD('contragentId', 'int', 'input=hidden');
        $mvc->FLD('paymentMethodId', 'key(mvc=cond_PaymentMethods,select=title,allowEmpty)', 'caption=Плащане->Метод');
        $mvc->FLD('currencyId', 'customKey(mvc=currency_Currencies,key=code,select=code)', 'caption=Плащане->Валута,silent,removeAndRefreshForm=currencyRate');
        $mvc->FLD('currencyRate', 'double(decimals=5)', 'caption=Плащане->Курс,input=hidden');
        $mvc->FLD('chargeVat', 'enum(separate=Отделен ред за ДДС, yes=Включено ДДС в цените, exempt=Освободено от ДДС, no=Без начисляване на ДДС)', 'caption=Плащане->ДДС');
        $mvc->FLD('vatExceptionId', 'key(mvc=cond_VatExceptions,select=title,allowEmpty)', 'caption=Плащане->ДДС изключение');
        $mvc->FLD('deliveryTermId', 'key(mvc=cond_DeliveryTerms,select=codeName,allowEmpty)', 'caption=Доставка->Условие,silent,removeAndRefreshForm=deliveryData|deliveryPlaceId|deliveryAdress|deliveryCalcTransport');

        $mvc->FLD('deliveryPlaceId', 'varchar(126)', 'caption=Доставка->Обект,hint=Изберете обект');
        $mvc->FLD('deliveryAdress', 'varchar', 'caption=Доставка->Място');
        $mvc->FLD('deliveryTime', 'datetime', 'caption=Доставка->Срок до');
        $mvc->FLD('deliveryTermTime', 'time(uom=days,suggestions=1 ден|5 дни|10 дни|1 седмица|2 седмици|1 месец)', 'caption=Доставка->Срок дни');
        $mvc->FLD('deliveryData', 'blob(serialize, compress)', 'input=none');

        $mvc->FLD('company', 'varchar', 'caption=Получател->Фирма, changable, class=contactData');
        $mvc->FLD('person', 'varchar', 'caption=Име, changable, class=contactData,after=reff');
        $mvc->FLD('email', 'varchar', 'caption=Имейл, changable, class=contactData,after=person');
        $mvc->FLD('tel', 'drdata_PhoneType(type=tel)', 'caption=Тел., changable, class=contactData,after=email');
        $mvc->FLD('fax', 'drdata_PhoneType(type=fax)', 'caption=Факс, changable, class=contactData,after=tel');
        $mvc->FLD('contragentCountryId', 'key(mvc=drdata_Countries,select=commonName,selectBg=commonNameBg,allowEmpty)', 'caption=Получател->Държава,mandatory,contactData,contragentDataField=countryId');
        $mvc->FLD('contragentVatNo', 'drdata_VatType', 'caption=Получател->VAT №, changable, class=contactData,contragentDataField=vatNo');
        $mvc->FLD('uicNo', 'drdata_type_Uic(26)', 'caption=Получател->Национален №, changable, class=contactData,contragentDataField=uicId');
        $mvc->FLD('pCode', 'varchar', 'caption=Получател->П. код, changable, class=contactData');
        $mvc->FLD('place', 'varchar', 'caption=Получател->Град/с, changable, class=contactData');
        $mvc->FLD('address', 'varchar', 'caption=Получател->Адрес, changable, class=contactData');

        $mvc->FLD('validFor', 'time(uom=days,suggestions=10 дни|15 дни|30 дни|45 дни|60 дни|90 дни)', 'caption=Допълнително->Валидност,mandatory');
        $mvc->FLD('detailOrderBy', 'enum(auto=Ред на създаване,code=Код)', 'caption=Допълнително->Подреждане по,notNull,value=auto');
    }


    /**
     * Подготвя формата за редактиране
     */
    public function prepareEditForm_($data)
    {
        parent::prepareEditForm_($data);
        $form = $data->form;
        $form->setField('deliveryAdress', array('placeholder' => '|Държава|*, |Пощенски код|*'));
        $form->setFieldTypeParams('deliveryTime', array('defaultTime' => trans_Setup::get('END_WORK_TIME')));
        $rec = &$data->form->rec;

        $folderId = $rec->folderId ?? null;
        if(empty($rec->folderId)){
            if(isset($rec->originId)){
                $folderId = doc_Containers::fetchField($rec->originId, 'folderId');
            } elseif(!empty($rec->threadId)){
                $folderId = doc_Threads::fetchField($rec->threadId, 'folderId');
            }
        }

        $contragentClassId = doc_Folders::fetchCoverClassId($folderId);
        $contragentId = doc_Folders::fetchCoverId($folderId);
        $form->setDefault('contragentClassId', $contragentClassId);
        $form->setDefault('contragentId', $contragentId);

        $locations = crm_Locations::getContragentOptions($rec->contragentClassId, $rec->contragentId, false);
        if (countR($locations)) {
            $form->setOptions('deliveryPlaceId', array('' => '') + $locations);
        }

        if (isset($form->rec->id)) {
            if (cls::get($this->mainDetail)->fetch("#quotationId = {$form->rec->id}")) {
                $readOnlyFields = arr::make($this->readOnlyFieldsIfHaveDetail, true);
                if(empty($form->rec->deliveryCalcTransport)){
                    unset($readOnlyFields['deliveryCalcTransport']);
                }
                foreach ($readOnlyFields as $fld) {
                    $form->setReadOnly($fld);
                }
            }
        }

        if (empty($rec->person)) {
            $form->setSuggestions('person', crm_Companies::getPersonOptions($rec->contragentId, false));
        }

        return $data;
    }


    /**
     * Изпълнява се преди преобразуването към вербални стойности на полетата на записа
     *
     * Националният номер на лице е ЕГН, а на фирма - ЕИК, чиято валидност зависи
     * от държавата на контрагента (@see deals_InvoiceMaster)
     */
    protected static function on_BeforeRecToVerbal($mvc, &$row, $rec)
    {
        if (!is_object($rec) || empty($rec->contragentClassId)) return;

        if ($rec->contragentClassId == crm_Persons::getClassId()) {
            $mvc->setFieldType('uicNo', 'bglocal_EgnType(onlyString)');
        } elseif (!empty($rec->contragentCountryId)) {
            $mvc->setFieldType('uicNo', "drdata_type_Uic(countryId={$rec->contragentCountryId})");
        }
    }


    /**
     * Преди показване на форма за добавяне/промяна.
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        $Cover = doc_Folders::getCover($rec->folderId);

        if(!$mvc->isOwnCompanyVatRegistered($rec) || $Cover->isInstanceOf('crm_Persons')) {
            $form->setReadOnly('chargeVat');
        }

        // Националният номер на лице е ЕГН, а на фирма - ЕИК, чиято валидност
        // зависи от държавата (@see deals_InvoiceMaster)
        if (($rec->contragentClassId ?? null) == crm_Persons::getClassId()) {
            $form->setField('uicNo', 'caption=Получател->ЕГН');
            $form->setFieldType('uicNo', 'bglocal_EgnType');
        } elseif (!empty($rec->contragentCountryId)) {
            $form->setFieldType('uicNo', "drdata_type_Uic(countryId={$rec->contragentCountryId})");
        }

        $form->input('deliveryTermId');
        if(isset($rec->deliveryTermId)){
            if(cond_DeliveryTerms::getTransportCalculator($rec->deliveryTermId)){
                $calcCost = cond_DeliveryTerms::fetchField($rec->deliveryTermId, 'calcCost');
                if($form->getField('deliveryCalcTransport', false)){
                    $form->setField('deliveryCalcTransport', 'input');
                    $form->setDefault('deliveryCalcTransport', $calcCost);
                }
            }

            cond_DeliveryTerms::prepareDocumentForm($rec->deliveryTermId, $form, $mvc);
        }
    }


    /**
     * Извиква се след въвеждането на данните от Request във формата
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if ($form->isSubmitted()) {
            $rec = &$form->rec;

            if (isset($rec->date, $rec->validFor)) {
                $expireOn = dt::verbal2mysql(dt::addSecs($rec->validFor, $rec->date), false);
                if ($expireOn < dt::today()) {
                    $form->setWarning('date,validFor', 'Валидността на офертата е преди текущата дата');
                }
            }

            // Избрания ДДС режим съответства ли на дефолтния
            $defVat = deals_Helper::getDefaultChargeVat($mvc, $rec, $mvc->getFieldParam('chargeVat', 'salecondSysId'));
            if ($vatWarning = deals_Helper::getVatWarning($defVat, $rec->chargeVat)) {
                $form->setWarning('chargeVat', $vatWarning);
            }

            // Избраната валута съответства ли на дефолтната
            $defCurrency = cls::get($rec->contragentClassId)->getDefaultCurrencyId($rec->contragentId);
            $currencyState = currency_Currencies::fetchField("#code = '{$defCurrency}'", 'state');
            if ($defCurrency != $rec->currencyId && $currencyState != 'active') {
                $form->setWarning('currencyId', "Избрана e различна валута от очакваната|* <b>{$defCurrency}</b>");
            }

            $currencyError = null;
            if(!currency_Currencies::checkCurrency($rec->currencyId, $rec->date, $currencyError)){
                $form->setError('currencyId', $currencyError);
            }

            if (isset($rec->deliveryTermTime, $rec->deliveryTime)) {
                $form->setError('deliveryTime,deliveryTermTime', 'Трябва да е избран само един срок на доставка');
            }

            // Проверка за валидност на адресите
            if (!empty($rec->deliveryPlaceId) && !empty($rec->deliveryAdress)) {
                $form->setError('deliveryPlaceId,deliveryAdress', 'Не може двете полета да са едновременно попълнени');
            } elseif (!empty($rec->deliveryAdress)) {
                if (!drdata_Address::parsePlace($rec->deliveryAdress)) {
                    $form->setError('deliveryAdress', 'Адресът трябва да съдържа държава и пощенски код');
                }
            }

            if(isset($rec->deliveryTermId)){
                cond_DeliveryTerms::inputDocumentForm($rec->deliveryTermId, $form, $mvc);
            }

            if(!$form->gotErrors()){
                $oldDate = isset($rec->id) ? $mvc->fetchField($rec->id, 'date', false) : null;
                $calcRate = empty($rec->id) || (isset($oldDate) && acc_Periods::getBaseCurrencyCode($rec->date) != acc_Periods::getBaseCurrencyCode($oldDate));

                if (empty($rec->currencyRate) || $calcRate) {
                    $rec->currencyRate = currency_CurrencyRates::getRate($rec->date, $rec->currencyId, null);
                    if (empty($rec->currencyRate)) {
                        $form->setError('currencyRate', 'Не може да се изчисли курс');
                    }
                }
            }
        }
    }


    /**
     * Дали да се начислява ДДС
     */
    public function getDefaultChargeVat($rec)
    {
        // Ako "Моята фирма" е без ДДС номер - без начисляване
        if(!$this->isOwnCompanyVatRegistered($rec)) return 'no';

        $Cover = doc_Folders::getCover($rec->folderId);

        if($this instanceof sales_Quotations){
            if($Cover->isInstanceOf('crm_Persons')){
                if($Cover->getInstance()->shouldChargeVat($Cover->that, $this)){
                    return 'yes';
                }
            }
        }

        // После се търси по приоритет
        foreach (array('clientCondition', 'lastDocUser', 'lastDoc') as $strategy){
            $chargeVat = cond_plg_DefaultValues::getDefValueByStrategy($this, $rec, 'chargeVat', $strategy);
            if(!empty($chargeVat)) return $chargeVat;
        }

        return deals_Helper::getDefaultChargeVat($this, $rec);
    }


    /**
     * Имплементиране на интерфейсен метод (@see doc_DocumentIntf)
     */
    public function getDocumentRow_($id)
    {
        $rec = $this->fetch($id);
        $row = new stdClass();

        $row->title = self::getRecTitle($rec);
        $row->authorId = $rec->createdBy;
        $row->author = $this->getVerbal($rec, 'createdBy');
        $row->state = $rec->state;
        $row->recTitle = $row->title;

        return $row;
    }


    /**
     * Проверка дали нов документ може да бъде добавен в
     * посочената нишка
     *
     * @param int $threadId key(mvc=doc_Threads)
     *
     * @return bool
     */
    public static function canAddToThread($threadId)
    {
        $threadRec = doc_Threads::fetch($threadId);
        $coverClass = doc_Folders::fetchCoverClassName($threadRec->folderId);

        return cls::haveInterface('crm_ContragentAccRegIntf', $coverClass);
    }


    /**
     * Връща масив от използваните документи в офертата
     *
     * @param int $id - ид на оферта
     *
     * @return array $res - масив с използваните документи
     *               ['class'] - Инстанция на документа
     *               ['id'] - ид на документа
     */
    public function getUsedDocs_($id)
    {
        return deals_Helper::getUsedDocs($this, $id);
    }


    /**
     * Връща разбираемо за човека заглавие, отговарящо на записа
     */
    public static function getRecTitle($rec, $escaped = true)
    {
        $mvc = cls::get(get_called_class());
        $rec = static::fetchRec($rec);

        $abbr = $mvc->abbr;
        $abbr[0] = strtoupper($abbr[0]);

        $date = dt::mysql2verbal($rec->date, 'd.m.year');
        $titleArr = array("{$abbr}{$rec->id}", $date);
        if(!Mode::is('documentPortalShortName')) {
            $crm = cls::get($rec->contragentClassId);
            $cRec = $crm->getContragentData($rec->contragentId);
            $contragent = str::limitLen($cRec->company ? $cRec->company : $cRec->person, 32);

            if ($escaped) {
                $contragent = type_Varchar::escape($contragent);
            }
            $titleArr[] = $contragent;
        }

        if (!empty($rec->reff)) {
            $titleArr[] = $rec->reff;
        }

        return implode('/', $titleArr);
    }


    /**
     * След извличане на името на документа за показване в RichText-а
     */
    protected static function on_AfterGetDocNameInRichtext($mvc, &$docName, $id)
    {
        // Ако има реф да се показва към името му
        $reff = $mvc->getVerbal($id, 'reff');
        if (strlen((string) $reff) != 0) {
            $docName .= "({$reff})";
        }
    }


    /**
     * Обновява данни в мастъра
     *
     * @param int $id първичен ключ на статия
     *
     * @return int $id ид-то на обновения запис
     */
    public function updateMaster_($id)
    {
        $rec = $this->fetchRec($id);

        return $this->save($rec, 'modifiedOn,modifiedBy,searchKeywords');
    }


    /**
     * Състояние на нишката
     */
    public static function getThreadState($id)
    {
        $createdBy = self::fetchField($id, 'createdBy');

        return ($createdBy == core_Users::SYSTEM_USER) ? 'opened' : null;
    }


    /**
     * Конвертира един запис в разбираем за човека вид
     * Входният параметър $rec е оригиналният запис от модела
     * резултата е вербалният еквивалент, получен до тук
     */
    public static function recToVerbal_($rec, &$fields = '*')
    {
        $row = parent::recToVerbal_($rec, $fields);
        $mvc = cls::get(get_called_class());

        if (empty($rec->date)) {
            $row->date = ht::createHint('', 'Датата ще бъде записана при активиране');
        }

        if (isset($fields['-single'])) {

            // Линк към от коя оферта е клонирано
            if(isset($rec->clonedFromId)){
                $row->clonedFromId = "#" . self::getHandle($rec->clonedFromId);
                if(!Mode::isReadOnly()){
                    $row->clonedFromId = ht::createLink($row->clonedFromId, self::getSingleUrlArray($rec->clonedFromId));
                }
            }

            if (isset($rec->validFor)) {
                // До коя дата е валидна
                $validDate = dt::addSecs($rec->validFor, $rec->date);
                $row->validDate = $mvc->getFieldType('date')->toVerbal($validDate);

                $date = dt::verbal2mysql($validDate, false);
                if ($date < dt::today()) {
                    if (!Mode::isReadOnly() && !Mode::is('text', 'plain')) {
                        $row->validDate = "<span class='red'>{$row->validDate}</span>";

                        if ($rec->state == 'draft') {
                            $row->validDate = ht::createHint($row->validDate, 'Валидността на офертата е преди текущата дата', 'warning');
                        } elseif ($rec->state != 'rejected') {
                            $row->validDate = ht::createHint($row->validDate, 'Офертата е изтекла', 'warning');
                        }
                    }
                }
            }

            if(!Mode::isReadOnly() && !Mode::is('text', 'plain')){
                $folderCover = doc_Folders::getCover($rec->folderId);
                if(!empty($row->company) && ($folderCover->that != $rec->contragentId || $folderCover->getClassId() != $rec->contragentClassId)){
                    $row->company = "<span class ='red'>{$row->company}</span>";
                    $row->company = ht::createHint($row->company, 'Контрагента в офертата, се различава от този в папката', 'error', false);
                }
            }

            $row->number = $mvc->getHandle($rec->id);
            $profRec = crm_Profiles::fetchRec("#userId = {$rec->createdBy}");

            // Името от визитката на автора минава през потребителските ѝ преводи
            $personId = $profRec->personId ?? null;
            if (!empty($personId)) {
                $row->username = transliterate(crm_Persons::getVerbal($personId, 'name'));
            } else {
                $row->username = core_Users::recToVerbal(core_Users::fetch($rec->createdBy), 'names')->names;
                $row->username = transliterate(tr($row->username));
            }

            if (!empty($profRec)) {
                if ($position = crm_Persons::fetchField($profRec->personId, 'buzPosition')) {
                    $row->position = cls::get('type_Varchar')->toVerbal($position);
                }
            }

            $ownCompanyId = core_Packs::isInstalled('holding') ? ($rec->ownCompanyId ?? null) : null;
            $dateFromWhichToGetName = !empty($rec->date) ? $rec->date : dt::now();
            $dateFromWhichToGetName = dt::mysql2verbal($dateFromWhichToGetName, 'Y-m-d 00:00:00');
            $ownCompanyData = crm_Companies::fetchOwnCompany($ownCompanyId, $dateFromWhichToGetName);

            $Varchar = cls::get('type_Varchar');
            $row->MyCompany = $Varchar->toVerbal($ownCompanyData->companyVerb);

            $contragent = new core_ObjectReference($rec->contragentClassId, $rec->contragentId);
            $cData = $contragent->getContragentData($dateFromWhichToGetName);

            $fld = (($rec->tplLang ?? null) == 'bg') ? 'commonNameBg' : 'commonName';
            $row->mycompanyCountryId = drdata_Countries::getVerbal($ownCompanyData->countryId, $fld);
            $row->contragentCountryId = drdata_Countries::getVerbal($rec->contragentCountryId ?? $cData->countryId, $fld);

            // Адресните данни се показват както са записани в офертата, защото
            // потребителят може да ги е коригирал за конкретния документ. Само
            // ако липсват в записа, се пада на визитката
            foreach (array('pCode', 'place', 'address') as $fld) {
                $contragentValue = !empty($rec->{$fld}) ? $rec->{$fld} : $cData->{$fld};
                if ($contragentValue) {
                    $row->{"contragent{$fld}"} = $Varchar->toVerbal($contragentValue);
                }

                if ($ownCompanyData->{$fld}) {
                    $row->{"mycompany{$fld}"} = $Varchar->toVerbal($ownCompanyData->{$fld});
                    $row->{"mycompany{$fld}"} = transliterate(tr($row->{"mycompany{$fld}"}));
                }
            }

            // Националният номер на фирма и на лице се казва различно
            $isPerson = $contragent->getInstance() instanceof crm_Persons;
            if (!empty($rec->uicNo)) {
                $row->contragentUicCaption = $isPerson ? tr('|ЕГН|*') : tr('ЕИК||TAX ID');
            }

            // Имената на 'Моята фирма' и на контрагента са линкове към визитките
            // им, но не и в разпечатка/текстов вид (@see deals_Helper)
            $makeLink = (!Mode::is('pdf') && !Mode::is('text', 'xhtml') && !Mode::is('text', 'plain'));
            if ($makeLink === true) {
                $row->MyCompany = ht::createLink($row->MyCompany, crm_Companies::getSingleUrlArray($ownCompanyData->companyId))->getContent();

                // При контрагент лице името му е в 'person', а в 'company' стои
                // фирмата, в която работи - тя сочи другаде и не се линква
                $nameFld = $isPerson ? 'person' : 'company';
                if (!empty($row->{$nameFld})) {
                    $row->{$nameFld} = ht::createLink($row->{$nameFld}, $contragent->getInstance()->getSingleUrlArray($rec->contragentId))->getContent();
                }
            }

            // ДДС и националният номер на 'Моята фирма' - ДДС номерът се показва
            // само ако се различава от националния (@see deals_Helper)
            $myUic = $ownCompanyData->uicId ?? drdata_Vats::getUicByVatNo($ownCompanyData->vatNo);
            if (!empty($ownCompanyData->vatNo) && $myUic != $ownCompanyData->vatNo) {
                $row->MyCompanyVatNo = core_Type::getByName('drdata_VatType')->toVerbal($ownCompanyData->vatNo);
            }

            if (!empty($myUic)) {
                $row->uicId = $myUic;
            }

            if (($rec->currencyRate ?? null) == 1) {
                unset($row->currencyRate);
            }

            $isPlain = Mode::is('text', 'plain');
            $row->others = $row->others ?? '';
            if (!empty($rec->others)) {
                $others = explode('<br>', $row->others);
                $row->others = '';
                foreach ($others as $other) {
                    $row->others .= (!$isPlain) ? "<li>{$other}</li>" : strip_tags($other) . ',';
                }
            }

            if(isset($rec->deliveryTermId)){
                if ($Driver = cond_DeliveryTerms::getTransportCalculator($rec->deliveryTermId)) {
                    $deliveryDataArr = $Driver->getVerbalDeliveryData($rec->deliveryTermId, $rec->deliveryData, get_called_class());
                    foreach ($deliveryDataArr as $delObj){
                        $row->deliveryBlock = ($row->deliveryBlock ?? '') . "<li>{$delObj->caption}: {$delObj->value}</li>";
                    }
                }
            }

            // Показване на допълнителните условия от артикулите
            $additionalConditions = deals_Helper::getConditionsFromProducts($mvc->mainDetail, $mvc, $rec->id, $rec->tplLang);
            if (is_array($additionalConditions)) {
                foreach ($additionalConditions as $cond) {
                    $row->others .= (!$isPlain) ? "<li>{$cond}</li>" : strip_tags($cond) . ", ";
                }
            }

            $deliveryAdress = '';
            if (!empty($rec->deliveryAdress)) {
                $deliveryAdress .= $mvc->getFieldType('deliveryAdress')->toVerbal($rec->deliveryAdress);
            } else {
                $placeId = (!empty($rec->deliveryPlaceId)) ? crm_Locations::fetchField(array("#title = '[#1#]' AND #contragentCls = '{$rec->contragentClassId}' AND #contragentId = '{$rec->contragentId}'", $rec->deliveryPlaceId), 'id') : null;
                $deliveryAdress .= cond_DeliveryTerms::addDeliveryTermLocation($rec->deliveryTermId, $rec->contragentClassId, $rec->contragentId, null, $placeId, $rec->deliveryData, doc_Containers::getDocument($rec->containerId));
            }

            if(isset($rec->deliveryTermId) && !empty($row->deliveryTermId) && !Mode::isReadOnly() && !Mode::is('text', 'plain')){
                $row->deliveryTermId = ht::createLink($row->deliveryTermId, cond_DeliveryTerms::getSingleUrlArray($rec->deliveryTermId));
            }

            if (!empty($deliveryAdress)) {
                if(isset($rec->deliveryTermId)){
                    $row->deliveryTermId = !empty($row->deliveryTermId) ? "{$row->deliveryTermId}, {$deliveryAdress}" : $deliveryAdress;
                } else {
                    $row->deliveryPlaceId = $deliveryAdress;
                }
            }

            // Ако няма място - това е мястото на "Моята фирма"
            if (empty($rec->qPlace)) {
                $qPlaceVerbal = cls::get('type_Varchar')->toVerbal($ownCompanyData->place);
                $row->qPlace = core_Lg::transliterate($qPlaceVerbal);
            }

            if(!empty($row->deliveryPlaceId)){
                $row->deliveryPlaceCaption = isset($rec->deliveryTermId) ? tr('Място на доставка') : tr('За адрес');
            }
        }

        if (isset($fields['-list'])) {
            $row->title = $mvc->getLink($rec->id, 0);
        }

        return $row;
    }


    /**
     * Помощна ф-я за връщане на всички продукти от офертата.
     * Ако има вариации на даден продукт и не може да се
     * изчисли общата сума ф-ята връща NULL
     *
     * @param int  $id           - ид на оферта
     * @param bool $onlyStorable - дали да са само складируемите
     *
     * @return array|NULL - продуктите
     */
    public function getItems($id, $onlyStorable = false, $groupByProduct = false)
    {
        $Detail = cls::get($this->mainDetail);
        $query = $Detail->getQuery();
        $query->where("#{$Detail->masterKey} = {$id} AND #optional = 'no'");

        if ($onlyStorable === true) {
            $query->EXT('canStore', 'cat_Products', 'externalName=canStore,externalKey=productId');
            $query->where("#canStore = 'yes'");
        }

        $products = array();
        while ($detail = $query->fetch()) {
            $index = ($groupByProduct === true) ? $detail->productId : "{$detail->productId}|{$detail->packagingId}";

            if (array_key_exists($index, $products) || !$detail->quantity) return;
            $products[$index] = $detail;
        }

        return (countR($products)) ? array_values($products) : null;
    }


    /**
     * Метод за бързо създаване на чернова сделка към контрагент
     *
     * @param mixed $contragentClass - ид/инстанция/име на класа на котрагента
     * @param int   $contragentId    - ид на контрагента
     * @param int   $date            - дата
     * @param array $fields          - стойности на полетата на сделката
     *
     *   o $fields['originId']              - вальор (ако няма е текущата дата)
     *   o $fields['reff']                  - вашия реф на продажбата
     *   o $fields['currencyCode']          - код на валута (ако няма е основната за периода)
     * 	 o $fields['rate']                  - курс към валутата (ако няма е този към основната валута)
     * 	 o $fields['paymentMethodId']       - ид на платежен метод (Ако няма е плащане в брой, @see cond_PaymentMethods)
     * 	 o $fields['chargeVat']             - да се начислява ли ДДС - separate=Отделен ред за ДДС, yes=Да, exempt=Освободено,no=Без начисляване(ако няма, се определя според контрагента)
     * 	 o $fields['deliveryTermId']        - ид на метод на доставка (@see cond_DeliveryTerms)
     *   o $fields['deliveryCalcTransport'] - дали да се начислява скрит или явен транспорт (@see cond_DeliveryTerms)
     * 	 o $fields['validFor']              - срок на годност
     *   o $fields['company']               - фирма
     *   o $fields['person']                - лице
     *   o $fields['email']                 - имейли
     *   o $fields['tel']                   - телефон
     *   o $fields['fax']                   - факс
     *   o $fields['pCode']                 - пощенски код
     *   o $fields['place']                 - град
     *   o $fields['address']               - адрес
     *   o $fields['deliveryAdress']        - адрес за доставка
     *   o $fields['requestedBy']           - ид на партньора, поискал офертата (само за изходящи оферти)
     *
     * @return mixed - ид на запис или FALSE
     */
    public static function createNewDraft($contragentClass, $contragentId, $date = null, $fields = array())
    {
        // Проверки
        $me = cls::get(get_called_class());
        expect($Cover = cls::get($contragentClass), 'Невалиден клас');
        expect(cls::haveInterface('crm_ContragentAccRegIntf', $Cover), 'Класа не е на контрагент');
        expect($Cover->fetch($contragentId), 'Няма такъв контрагент');
        expect($data = $Cover->getContragentData($contragentId), 'Няма данни за контрагента');

        // Подготовка на мастъра
        $newRec = new stdClass();
        $newRec->date = (isset($date)) ? $date : null;
        $newRec->reff = (isset($fields['reff'])) ? $fields['reff'] : null;
        $newRec->contragentClassId = $Cover->getClassId();
        $newRec->contragentId = $contragentId;
        $newRec->originId = (isset($fields['originId'])) ? $fields['originId'] : null;

        if (!empty($fields['deliveryAdress'])) {
            expect(drdata_Address::parsePlace($fields['deliveryAdress']), 'Адресът трябва да съдържа държава и пощенски код');
            $newRec->deliveryAdress = $fields['deliveryAdress'];
        }

        if (isset($newRec->originId)) {
            $origin = doc_Containers::getDocument($newRec->originId);
            $newRec->folderId = $origin->fetchField('folderId');
            $newRec->threadId = $origin->fetchField('threadId');
        } else {
            $newRec->folderId = $Cover->forceCoverAndFolder($contragentId);
        }

        $newRec->currencyId = (isset($fields['currencyCode'])) ? $fields['currencyCode'] : cond_plg_DefaultValues::getDefaultValue($me, $newRec->folderId, 'currencyId');
        expect(currency_Currencies::getIdByCode($newRec->currencyId), 'Невалиден код');

        $newRec->currencyRate = (isset($fields['rate'])) ? $fields['rate'] : currency_CurrencyRates::getRate($newRec->date, $newRec->currencyId, null);
        expect(cls::get('type_Double')->fromVerbal($newRec->currencyRate), 'Невалиден курс');

        $newRec->chargeVat = (isset($fields['chargeVat'])) ? $fields['chargeVat'] : cond_plg_DefaultValues::getDefaultValue($me, $newRec->folderId, 'chargeVat');
        expect(in_array($newRec->chargeVat, array('yes', 'no', 'exempt', 'separate')), 'Невалидно ДДС');

        // Намиране на метода за плащане
        $newRec->paymentMethodId = (isset($fields['paymentMethodId'])) ? $fields['paymentMethodId'] : cond_plg_DefaultValues::getDefaultValue($me, $newRec->folderId, 'paymentMethodId');
        if (isset($newRec->paymentMethodId)) {
            expect(cond_PaymentMethods::fetch($newRec->paymentMethodId), 'Невалиден метод за плащане');
        }

        // Условието на доставка
        $newRec->deliveryTermId = (isset($fields['deliveryTermId'])) ? $fields['deliveryTermId'] : cond_plg_DefaultValues::getDefaultValue($me, $newRec->folderId, 'deliveryTermId');
        if (isset($newRec->deliveryTermId)) {
            expect(cond_DeliveryTerms::fetch($newRec->deliveryTermId), 'Невалидно условие на доставка');
        }

        // Срока на валидност, ако не е зададен е дефолтния
        $newRec->validFor = (isset($fields['validFor'])) ? $fields['validFor'] : sales_Setup::get('DEFAULT_VALIDITY_OF_QUOTATION');
        if (isset($newRec->validFor)) {
            expect(type_Int::isInt($newRec->validFor), 'Срока на валидност трябва да е в секунди');
        }

        // Адресните данни
        foreach (array('company', 'person', 'email', 'tel', 'fax', 'pCode', 'place', 'address') as $fld) {
            if (isset($fields[$fld])) {
                expect($newRec->{$fld} = cls::get('type_Varchar')->fromVerbal($fields[$fld]), 'Невалидни адресни данни');
            } else {
                if (($Cover instanceof crm_Persons) && $fld == 'address') {
                    $fld = 'p'.ucfirst($fld);
                }
                if (!empty($data->{$fld})) {
                    $value = $data->{$fld};
                    if ($fld == 'email') {
                        $emails = type_Emails::toArray($data->{$fld});
                        $value = isset($emails[0]) ? $emails[0] : null;
                    } elseif ($fld == 'tel') {
                        $tels = drdata_PhoneType::toArray($data->{$fld});
                        if(isset($tels[0]) && is_object($tels[0])){
                            $value = '+' . $tels[0]->countryCode . $tels[0]->areaCode . $tels[0]->number;
                        } else {
                            $value = null;
                        }
                    }

                    $newRec->{$fld} = $value;
                }
            }
        }

        // Държавата
        $newRec->contragentCountryId = (isset($fields['countryId'])) ? $fields['countryId'] : $data->countryId;
        expect(drdata_Countries::fetch($newRec->contragentCountryId), 'Невалидна държава');

        // ДДС и националният номер - извън горния цикъл, защото имената на
        // полетата не съвпадат с тези в данните на контрагента
        $newRec->contragentVatNo = (isset($fields['vatNo'])) ? $fields['vatNo'] : $data->vatNo;
        $newRec->uicNo = (isset($fields['uicId'])) ? $fields['uicId'] : $data->uicId;
        $newRec->template = static::getDefaultTemplate($newRec);

        if(!empty($fields['others'])){
            $newRec->others = $fields['others'];
        }

        if (!empty($fields['requestedBy'])) {
            expect(core_Users::fetch($fields['requestedBy']), 'Невалиден инициатор');
            $newRec->requestedBy = $fields['requestedBy'];
        }

        if(isset($newRec->deliveryTermId)){
            if(cond_DeliveryTerms::getTransportCalculator($newRec->deliveryTermId)){
                $newRec->deliveryCalcTransport = isset($fields['deliveryCalcTransport']) ? $fields['deliveryCalcTransport'] : cond_DeliveryTerms::fetchField($newRec->deliveryTermId, 'calcCost');
            }
        }

        // Подмяна на същесъвуващ документ върху който да се запише
        //@todo след рилийз да се махне
        if(isset($fields['_replaceContainerId'])){
            $cRec = doc_Containers::fetch($fields['_replaceContainerId']);
            $newRec->containerId = $fields['_replaceContainerId'];
            $newRec->folderId = $cRec->folderId;
            $newRec->threadId = $cRec->threadId;
            $newRec->createdOn = $cRec->createdOn;
            $newRec->modifiedOn = $cRec->modifiedOn;
        } else {
            // Създаване на запис
            static::route($newRec);
        }

        // Опиваме се да запишем мастъра на офертата
        if ($id = static::save($newRec)) {
            doc_ThreadUsers::addShared($newRec->threadId, $newRec->containerId, core_Users::getCurrent());

            return $id;
        }

        return false;
    }


    /**
     * Добавя нов ред в главния детайл на чернова сделка.
     * Ако има вече такъв артикул добавен към сделката, наслагва к-то, цената и отстъпката
     * на новия запис към съществуващия (цените и отстъпките стават по средно притеглени)
     *
     * @param int   $id           - ид на сделка
     * @param int   $productId    - ид на артикул
     * @param float $packQuantity - количество продадени опаковки (ако няма опаковки е цялото количество)
     * @param int   $packagingId  - ид на опаковка (не е задължителна)
     * @param float $price        - цена на единична бройка, без ДДС в основна валута
     * @param bool  $optional     - дали артикула е опционален или не
     * @param array $other        - масив с допълнителни параметри
     *                            double ['discount']       - отстъпка (опционална)
     *                            double ['tolerance']      - толеранс (опционален)
     *                            mixed  ['term']           - срок на доставка (опционален)
     *                            html   ['notes']          - забележки (опционален)
     *                            double ['quantityInPack'] - к-во в опаковка (опционален)
     *
     * @return mixed $id/FALSE     - ид на запис или FALSE
     */
    public static function addRow($id, $productId, $packQuantity, $packagingId = null, $price = null, $optional = false, $other = array())
    {
        // Проверка на параметрите
        $me = cls::get(get_called_class());
        $Detail = cls::get($me->mainDetail);
        expect($rec = static::fetch($id), 'Няма такава оферта');
        expect($rec->state == 'draft', 'Офертата трябва да е чернова');
        expect($productId, 'Трябва да е подаден артикул');

        $metaFld = ($Detail instanceof purchase_QuotationDetails) ? 'canBuy' : 'canSell';
        expect($productRec = cat_Products::fetch($productId, "id,{$metaFld},measureId"), 'Няма такъв артикул');
        expect($productRec->{$metaFld} == 'yes', 'Артикулът не е продаваем');
        expect($packQuantity = cls::get('type_Double')->fromVerbal($packQuantity), 'Невалидно количество');

        // Подготовка на записа
        $newRec = new stdClass();
        $newRec->quotationId = $rec->id;
        $newRec->productId = $productId;
        $newRec->showMode = 'auto';

        $vatExceptionId = cond_VatExceptions::getFromThreadId($rec->threadId);
        $newRec->vatPercent = cat_Products::getVat($productId, $rec->date, $vatExceptionId);
        $newRec->optional = ($optional === true) ? 'yes' : 'no';

        // Проверка на опаковката
        $newRec->packagingId = isset($packagingId) ? $packagingId : $productRec->measureId;
        $packs = cat_Products::getPacks($productId);
        expect(array_key_exists($newRec->packagingId, $packs), 'Артикулът няма такава опаковка');

        // Намиране на к-то в опаковка
        $pack = cat_products_Packagings::getPack($productId, $packagingId);
        $newRec->quantityInPack = (isset($other['quantityInPack'])) ? $other['quantityInPack'] : ((is_object($pack)) ? $pack->quantity : 1);
        expect($newRec->quantityInPack = cls::get('type_Double')->fromVerbal($newRec->quantityInPack), 'Проблем с количеството в опаковка');

        // Колко е общото количество
        $newRec->quantity = $newRec->quantityInPack * $packQuantity;

        // Дали отстъпката е между 0 и 1
        if (isset($other['discount'])) {
            expect($newRec->discount = cls::get('type_Double')->fromVerbal($other['discount']));
            expect($newRec->discount >= 0 && $newRec->discount <= 1, 'Отстъпката трябва да е между 0 и 1');
        }

        // Дали толеранса е между 0 и 1
        if (isset($other['tolerance'])) {
            expect($newRec->tolerance = cls::get('type_Double')->fromVerbal($other['tolerance']));
            expect($newRec->tolerance >= 0 && $newRec->tolerance <= 1);
        }

        if (isset($other['term'])) {
            expect($newRec->term = cls::get('type_Time')->fromVerbal($other['term']));
        }

        if (isset($other['notes'])) {
            $newRec->notes = cls::get('type_Richtext')->fromVerbal($other['notes']);
        }

        // Ако няма цена, прави се опит да се намери
        if (isset($price)) {
            $newRec->price = $price;
            expect($newRec->price = cls::get('type_Double')->fromVerbal($newRec->price), 'Невалидна цена');
        }

        // Изчисляване на транспортните разходи
        if (core_Packs::isInstalled('tcost') && $me instanceof sales_Quotations) {
            $form = $Detail::getForm();
            $clone = clone $rec;
            $clone->deliveryPlaceId = (!empty($rec->deliveryPlaceId)) ? crm_Locations::fetchField(array("#title = '[#1#]' AND #contragentCls = '{$rec->contragentClassId}' AND #contragentId = '{$rec->contragentId}'", $rec->deliveryPlaceId), 'id') : null;

            sales_TransportValues::prepareFee($newRec, $form, $clone, array('masterMvc' => 'sales_Quotations', 'deliveryLocationId' => 'deliveryPlaceId', 'deliveryData' => 'deliveryData'));
        }

        if ($Detail->fetch("#{$Detail->masterKey} = {$newRec->quotationId} AND #productId = {$newRec->productId}  AND #quantity='{$newRec->quantity}'")) {
            expect(false, 'Избрания продукт вече фигурира с това количество');
        }

        // Запис на детайла
        return $Detail->save($newRec);
    }


    /**
     * Създаване на продажба от оферта
     *
     * @param stdClass $rec
     *
     * @return int $dealId
     */
    protected function createDeal($rec, &$dealId = null)
    {
        $DealClass = cls::get($this->dealClass);
        $templateId = cond_plg_DefaultValues::getFromLastDocument($DealClass, $rec->folderId, 'template');

        if (empty($templateId)) {
            $templateId = cond_plg_DefaultValues::getFromLastDocument($DealClass, $rec->folderId, 'template', false);
        }

        if (empty($templateId)) {
            $templateId = $DealClass::getDefaultTemplate((object) array('folderId' => $rec->folderId));
        }

        // Подготвяме данните на мастъра на генерираната продажба
        $fields = array('currencyId' => $rec->currencyId,
            'currencyRate' => $rec->currencyRate,
            'paymentMethodId' => $rec->paymentMethodId,
            'deliveryTermId' => $rec->deliveryTermId,
            'caseId' => cash_Cases::getCurrent('id', false),
            'chargeVat' => $rec->chargeVat,
            'note' => $rec->others,
            'originId' => $rec->containerId,
            'template' => $templateId,
            'deliveryAdress' => $rec->deliveryAdress,
            'deliveryTime' => $rec->deliveryTime,
            'deliveryTermTime' => $rec->deliveryTermTime,
            'deliveryData' => $rec->deliveryData,
            'deliveryCalcTransport' => $rec->deliveryCalcTransport ?? null,
            'vatExceptionId' => $rec->vatExceptionId,
            'deliveryLocationId' => crm_Locations::fetchField(array("#title = '[#1#]' AND #contragentCls = '{$rec->contragentClassId}' AND #contragentId = '{$rec->contragentId}'", $rec->deliveryPlaceId), 'id'),
        );

        // Ценовата политика на офертата остава и в сделката
        if (!empty($rec->priceListId) && isset($DealClass->fields['priceListId'])) {
            $fields['priceListId'] = $rec->priceListId;
        }

        // Ако е инсталирана многофирменоста - продажбата ще е за същата избрана наша фирма
        if(core_Packs::isInstalled('holding')  && isset($this->ownCompanyFieldName)){
            $fields[$DealClass->ownCompanyFieldName] = $rec->{$this->ownCompanyFieldName};
        }

        $folderId = cls::get($rec->contragentClassId)->forceCoverAndFolder($rec->contragentId);
        if($DealClass instanceof sales_Sales){
            $fields['dealerId'] = $DealClass::getDefaultDealerId($folderId, $fields['deliveryLocationId']);
            if ($requestedBy = sales_QuotationRequesters::getUserId($rec->id)) {
                $fields['initiatorId'] = $requestedBy;
            }
            if(!empty($rec->bankAccountId)){
                $fields['bankAccountId'] = bank_OwnAccounts::fetchField($rec->bankAccountId, 'bankAccountId');
            }
        } else {
            if(!empty($rec->bankAccountId)){
                $fields['bankAccountId'] = $rec->bankAccountId;
            }
        }

        // Ако офертата е в лева, но сме след еврозоната - ще е в евро вече продажбата
        if(dt::today() >= acc_Setup::getEurozoneDate()){
            if($fields['currencyId'] == 'BGN'){
                $fields['currencyId'] = "EUR";
            }
        }

        if(acc_Periods::getBaseCurrencyCode($rec->date) != acc_Periods::getBaseCurrencyCode()){
            $fields['currencyRate'] = currency_CurrencyRates::getRate(dt::today(), $fields['currencyId'], null);
        }

        // Създаваме нова продажба от офертата; ид-то идва и при прекъсване след записа
        $DealClass::createNewDraft($rec->contragentClassId, $rec->contragentId, $fields, $dealId);

        return $dealId;
    }


    /**
     * След проверка на ролите
     */
    public static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if ($action == 'activate') {
            if (!isset($rec) || empty($rec->id)) {

                // Ако документа се създава, то не може да се активира
                $res = 'no_one';
            } else {
                $Detail = cls::get($mvc->mainDetail);

                // За да се активира, трябва да има детайли
                if (!$Detail::fetchField("#{$Detail->masterKey} = {$rec->id}")) {
                    $res = 'no_one';
                }
            }
        }

        // Ако офертата е изтекла и е затврорена, не може да се отваря
        if ($action == 'close' && isset($rec)) {
            if ($rec->state == 'closed' && isset($rec->validFor, $rec->date)) {
                $validTill = dt::verbal2mysql(dt::addSecs($rec->validFor, $rec->date), false);
                if ($validTill < dt::today()) {
                    $res = 'no_one';
                }
            }
        }

        if ($action == 'dealfromquotation') {

            $sRec = isset($rec->folderId) ? (object)array('folderId' => $rec->folderId) : null;
            $res = cls::get($mvc->dealClass)->getRequiredRoles('add', $sRec, $userId);

            if(isset($rec)){
                $Detail = cls::get($mvc->mainDetail);
                if($res != 'no_one'){
                    if(!$Detail->count("#{$Detail->masterKey} = {$rec->id}")){
                        $res = 'no_one';
                    } else {
                        // Ако има разминаване между контрагента в офертата и данните от папката, забранява се създаване на сделката
                        $folderCover = doc_Folders::getCover($rec->folderId);
                        if($folderCover->that != $rec->contragentId || $folderCover->getClassId() != $rec->contragentClassId){
                            $res = 'no_one';
                        }
                    }
                }
            }
        }
    }


    /**
     * Класът на сделката, която се създава от офертата
     *
     * @return string|null
     */
    public function getDealClass()
    {
        return $this->dealClass;
    }


    /**
     * Дали сделката от офертата минава през формата за избор на редовете
     *
     * @param int $id - ид на оферта
     *
     * @return bool
     */
    public function isDealRowSelectionNeeded($id)
    {
        $Detail = cls::get($this->mainDetail);

        return $Detail->fetch("#quotationId = {$id} AND #optional = 'yes'") || !$this->getItems($id);
    }


    /**
     * Редовете на офертата, избрани във формата за създаване на сделка
     *
     * @param stdClass $rec      - запис на офертата
     * @param array    $products - стойностите по полета на формата от filterProducts()
     * @param array    $errors   - грешки по полета [поле => съобщение]
     *
     * @return array $saveRecs   - редовете за прехвърляне
     */
    public function getSelectedDealRows($rec, $products, &$errors = array())
    {
        $setError = true;
        $errFields = array();
        foreach ($products as $index1 => $quantity1) {
            if (!empty($quantity1)) {
                $setError = false;
            } else {
                $errFields[] = $index1;
            }
        }

        if ($setError === true) {
            $errors[implode(',', $errFields)] = 'Не са зададени количества';

            return array();
        }

        $saveRecs = array();
        $Detail = cls::get($this->mainDetail);
        foreach ($products as $key => $val) {
            if (empty($val)) continue;

            list($pId, $optional, $packId) = explode('|', $key) + array('', '', '');
            $dQuery = $Detail->getQuery();
            $dQuery->where(array("#quotationId = {$rec->id} AND #productId = '[#1#]' AND #packagingId = '[#2#]' AND #optional = '[#3#]'", $pId, $packId, $optional));
            $dQuery->orderBy('#quantity', 'ASC');

            if ($optional == 'yes') {
                if (strpos($val, '#') !== false) {
                    $valArr = explode(':', $val);
                    $pureId = (int) str_replace('#', '', $valArr[0]);
                    $dQuery->where("#id = {$pureId}");
                    $dRec = $dQuery->fetch();
                } else {
                    if (!core_Type::getByName('double')->fromVerbal($val)) {
                        $errors[$key] = 'Невалидно к-во';
                        continue;
                    }
                    $packRec = cat_products_Packagings::getPack($pId, $packId);
                    $quantityInPack = is_object($packRec) ? $packRec->quantity : 1;

                    $dQuery2 = clone $dQuery;
                    $q = $quantityInPack * $val;
                    $dQuery2->where("#quantity = {$q}");
                    $dRec = $dQuery2->fetch();
                    if (empty($dRec)) {
                        $dRec = $dQuery->fetch();
                        if (is_object($dRec)) {
                            $dRec->packQuantity = $val;
                        }
                    }
                }
            } else {
                $dRec = $dQuery->fetch((int) $val);
            }

            if (!is_object($dRec)) {
                $errors[$key] = 'Неразпознат ред';
                continue;
            }

            $saveRecs[] = $dRec;
        }

        return $saveRecs;
    }


    /**
     * Прехвърля редовете на офертата с цените им в нова или съществуваща чернова сделка
     *
     * @param stdClass $rec    - запис на офертата
     * @param array    $dRecs  - редовете на офертата за прехвърляне
     * @param int|null $dealId - ид на чернова сделка; ако е празно, се създава нова и тук се връща ид-то ѝ (0 - записът е опитан без ид)
     *
     * @return int $dealId
     */
    public function transferToDeal($rec, $dRecs, &$dealId = null)
    {
        $DealClass = cls::get($this->dealClass);
        $dealSingleTitle = mb_strtolower($DealClass->singleTitle);
        if (empty($dealId)) {
            $this->createDeal($rec, $dealId);
            expect($dealId, "Проблем при създаване на {$dealSingleTitle} от оферта");
            $DealClass->logWrite('Създаване от оферта', $dealId);
        }

        $dealRec = $DealClass->fetch($dealId);
        foreach ($dRecs as $dRec) {

            // Ако основната валута е сменена - прави се преизчисляване
            if (dt::today() >= acc_Setup::getEurozoneDate()) {
                if (($rec->currencyId ?? null) == 'BGN') {
                    $dRec->price = deals_Helper::getSmartBaseCurrency($dRec->price, $rec->date, $dealRec->valior);
                } else {
                    $dRec->price = ($dRec->price / ($rec->currencyRate ?? 1)) * $dealRec->currencyRate;
                }
            }

            $addedRecId = $DealClass::addRow($dealId, $dRec->productId, $dRec->packQuantity, $dRec->price, $dRec->packagingId, $dRec->discount, $dRec->tolerance, $dRec->term, $dRec->notes);

            // Копира се и транспорта, ако има
            if ($DealClass instanceof sales_Sales) {
                $tRec = sales_TransportValues::get($this, $rec->id, $dRec->id);
                if (isset($tRec)) {
                    if (($tRec->fee ?? null) > 0) {
                        $tRec->fee = deals_Helper::getSmartBaseCurrency($tRec->fee, $rec->date, $dealRec->valior);
                    }
                    sales_TransportValues::sync('sales_Sales', $dealId, $addedRecId, $tRec->fee ?? null, $tRec->deliveryTime ?? null, $tRec->explain ?? null);
                }
            }
        }

        $this->logWrite("Създаване на {$dealSingleTitle} от оферта", $rec->id);

        return $dealId;
    }


    /**
     * Екшън за създаване на чернова сделка от оферта
     */
    public function act_FilterProductsForDeal()
    {
        $this->requireRightFor('dealfromquotation');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        expect($rec->state == 'active');
        $this->requireRightFor('dealfromquotation', $rec);

        // Подготовка на формата за филтриране на данните
        $form = $this->getFilterForm($rec->id);
        $form->input();

        if ($form->isSubmitted()) {
            $errors = array();
            $saveRecs = $this->getSelectedDealRows($rec, (array) $form->rec, $errors);
            foreach ($errors as $field => $msg) {
                $form->setError($field, $msg);
            }

            if (!$form->gotErrors()) {
                $sId = null;
                try {
                    $this->transferToDeal($rec, $saveRecs, $sId);
                } catch (core_exception_Expect $e) {
                    if (!empty($sId)) {
                        throw $e;
                    }
                    reportException($e);
                    $this->logErr($e->getMessage(), $rec->id);
                    followRetUrl(null, 'Проблем при създаването на сделка', 'error');
                }

                // Редирект към сингъла на новосъздадената сделка
                return new Redirect(array($this->dealClass, 'single', $sId));
            }
        }

        if (core_Users::haveRole('partner')) {
            plg_ProtoWrapper::changeWrapper($this, 'cms_ExternalWrapper');
        }

        // Рендиране на обвивката
        return $this->renderWrapping($form->renderHtml());
    }


    /**
     * След подготовка на тулбара на единичен изглед
     */
    protected static function on_AfterPrepareSingle($mvc, &$res, &$data)
    {
        $dData = $data->{$mvc->mainDetail} ?? null;
        if (!empty($dData->summary)) {
            $data->row = (object) ((array)$data->row + (array)$dData->summary);
        }

        if (!empty($dData->countNotOptional) && !empty($dData->notOptionalHaveOneQuantity) && !empty($dData->rows)) {
            core_Lg::push($data->rec->tplLang);
            $keys = array_keys($dData->rows);
            $firstProductRow = $dData->rows[$keys[0]][0] ?? null;

            if ($firstProductRow->tolerance ?? null) {
                $data->row->others = ($data->row->others ?? '') . '<li>' . tr('Толеранс к-во') .": {$firstProductRow->tolerance}</li>";
            }

            if (isset($firstProductRow->term)) {
                $data->row->others = ($data->row->others ?? '') . '<li>' . tr('Срок за д-ка') .": {$firstProductRow->term}</li>";
            }

            if (isset($firstProductRow->weight)) {
                $data->row->others = ($data->row->others ?? '') . '<li>' . tr('Транспортно тегло') .": {$firstProductRow->weight}</li>";
            }
            core_Lg::pop();
        }
    }


    /**
     * След подготовка на тулбара на единичен изглед
     */
    protected static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $rec = $data->rec;

        if (($rec->state ?? null) == 'active') {

            if(isset($mvc->dealClass)){
                $Detail = cls::get($mvc->mainDetail);
                $DealClass = cls::get($mvc->dealClass);
                $singleTitle = mb_strtolower($DealClass->singleTitle);
                if ($mvc->haveRightFor('dealfromquotation', (object) array('id' => $rec->id, 'folderId' => $rec->folderId, 'contragentClassId' => $rec->contragentClassId, 'contragentId' => $rec->contragentId))) {
                    // Ако има поне един опционален артикул или има варианти на задължителните, бутона сочи към екшън за определяне на количествата
                    if ($mvc->isDealRowSelectionNeeded($rec->id)) {
                        $data->toolbar->addBtn($DealClass->singleTitle, array($mvc, 'FilterProductsForDeal', $rec->id, 'ret_url' => true), false, "ef_icon=img/16/star_2.png,title=Създаване на {$singleTitle} по офертата");

                        // Иначе, към създаването на нова сделка
                    } else {
                        $warning = '';
                        $title = "Прехвърляне на артикулите в съществуваща|* |{$DealClass->singleTitle}|*";
                        if (!$DealClass::count("#state = 'draft' AND #contragentId = {$rec->contragentId} AND #contragentClassId = {$rec->contragentClassId}")) {
                            $warning = "Сигурни ли сте, че искате да създадете нова|* |{$singleTitle}|*?";
                            $title = "Създаване на {$singleTitle} от офертата";
                            $efIcon = 'img/16/star_2.png';
                        } else {
                            $efIcon = $DealClass->singleIcon;
                        }

                        $data->toolbar->addBtn($DealClass->singleTitle, array($mvc, 'CreateDeal', $rec->id, 'ret_url' => true), array('warning' => $warning), "ef_icon={$efIcon},title={$title}");
                    }
                }
            }
        }
    }


    /**
     * Връща форма за уточняване на к-та на продуктите, За всеки
     * продукт се показва поле с опции посочените к-ва от офертата
     * Трябва на всеки един продукт да съответства точно едно к-во
     *
     * @param int $id - ид на записа
     *
     * @return core_Form - готовата форма
     */
    protected function getFilterForm($id)
    {
        $form = cls::get('core_Form');
        $DealClass = cls::get($this->dealClass);
        $singleTitle = mb_strtolower($DealClass->singleTitle);
        $form->title = "Създаване на {$singleTitle} от|* " . $this->getFormTitleLink($id);
        $form->info = tr('Моля уточнете, кои редове ще се прехвърлят в сделката');
        $filteredProducts = $this->filterProducts($id);

        foreach ($filteredProducts as $index => $product) {
            $default = null;
            if ($product->optional == 'yes') {
                $product->title = "Опционални->{$product->title}";
                $product->options = array('' => '') + $product->options;
                $mandatory = '';
            } else {
                $product->title = "Оферирани->{$product->title}";
                $mandatory = '';
                if (countR($product->options) > 1) {
                    $product->options = array('' => '') + $product->options;
                    $mandatory = 'mandatory';
                }
            }
            $form->FNC($index, 'varchar', "input,caption={$product->title},hint={$product->hint},{$mandatory},class=w50");
            if (countR($product->options) == 1) {
                $default = key($product->options);
            }

            $product->options = $product->options + array('0' => '0');
            if($product->suggestions){
                $form->setSuggestions($index, $product->options);
            } else {
                $form->setOptions($index, $product->options);
            }

            $form->setDefault($index, $default);
        }

        $form->toolbar->addSbBtn('Създаване', 'save', 'ef_icon = img/16/disk.png, title = Прехвърляне в документа');
        $form->toolbar->addBtn('Отказ', getRetUrl(), 'ef_icon = img/16/close-red.png, title = Прекратяване на действията');

        return $form;
    }


    /**
     * Групира продуктите от офертата с техните к-ва
     *
     * @param int $id - ид на оферта
     *
     * @return array $products - филтрираните продукти
     */
    public function filterProducts($id)
    {
        $Detail = clone cls::get($this->mainDetail);

        $rec = $this->fetchRec($id);
        $products = array();
        $query = $Detail->getQuery();
        $query->where("#quotationId = {$id}");
        $query->orderBy('optional=ASC,id=ASC');
        $dRecs = $query->fetchAll();

        deals_Helper::fillRecs($Detail, $dRecs, $rec, $Detail->map);

        foreach ($dRecs as $dRec) {
            $index = "{$dRec->productId}|{$dRec->optional}|{$dRec->packagingId}|" . md5((string) $dRec->notes);

            if (!array_key_exists($index, $products)) {
                $title = cat_Products::getTitleById($dRec->productId);
                $title = str_replace(',', '.', $title);
                if (isset($dRec->packagingId)) {
                    $title .= ' / ' . cat_UoM::getShortName($dRec->packagingId);
                }

                $hint = null;
                if (!empty($dRec->notes)) {
                    $title .= ' / ' . str::limitLen(strip_tags(core_Type::getByName('richtext')->toVerbal($dRec->notes)), 10);
                    $hint = $dRec->notes;
                }
                $products[$index] = (object) array('title' => $title, 'options' => array(), 'optional' => $dRec->optional, 'suggestions' => false, 'hint' => $hint);
            }

            if ($dRec->optional == 'yes') {
                $products[$index]->suggestions = true;
            }

            if ($dRec->quantity) {
                core_Mode::push('text', 'plain');
                $packQuantity = core_Type::getByName('double(smartRound)')->toVerbal($dRec->packQuantity);
                $packPrice = core_Type::getByName('double(smartRound)')->toVerbal($dRec->packPrice);

                $val = "{$packQuantity} / {$packPrice} " . $rec->currencyId;
                foreach (array('discount', 'tolerance', 'term') as $fld){
                    if(!empty($dRec->{$fld})){
                        $Type = ($fld != 'term') ? core_Type::getByName('percent') : core_Type::getByName('time');
                        $val .= " / " . $Type->toVerbal($dRec->{$fld});
                    }
                }
                core_Mode::pop('text');
                $key = ($dRec->optional == 'yes') ? "#{$dRec->id} : {$val}" : $dRec->id;
                $products[$index]->options[$key] = $val;
            }
        }

        return $products;
    }


    /**
     * Екшън генериращ продажба от оферта
     */
    public function act_CreateDeal()
    {
        $this->requireRightFor('dealfromquotation');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetchRec($id));
        expect($rec->state == 'active');
        expect($items = $this->getItems($id));
        $this->requireRightFor('dealfromquotation', $rec);
        $force = Request::get('force', 'int');
        $DealClass = cls::get($this->dealClass);
        $dealSingleTitle = mb_strtolower($DealClass->singleTitle);

        // Ако не форсираме нова продажба
        if (!$force && !core_Users::isContractor()) {

            // Опит да се намери съществуваща чернова сделка
            if (!Request::get('dealId', "key(mvc={$DealClass->className})") && !Request::get('stop')) {

                return new Redirect(array($DealClass, 'ChooseDraft', 'contragentClassId' => $rec->contragentClassId, 'contragentId' => $rec->contragentId, 'currencyId' => $rec->currencyId, 'ret_url' => true, 'quotationId' => $rec->id));
            }
        }

        $sId = Request::get('dealId', "key(mvc={$DealClass->className})");
        try {
            $this->transferToDeal($rec, $items, $sId);
        } catch (core_exception_Expect $e) {
            if (!empty($sId)) {
                throw $e;
            }
            reportException($e);
            $this->logErr($e->dump[0] ?? $e->getMessage(), $rec->id);
            followRetUrl(null, "Проблем при създаване на {$dealSingleTitle} от оферта", 'error');
        }

        // Редирект към новата сделка
        return new Redirect(array($DealClass, 'single', $sId), "|Успешно е създадена {$dealSingleTitle} от офертата|*!");
    }


    /**
     * Затваряне на изтекли оферти по крон
     */
    public function cron_CloseQuotations()
    {
        $today = dt::today();

        // Селектиране на тези оферти, с изтекла валидност
        $query = $this->getQuery();
        $query->where("#state = 'active'");
        $query->where('#validFor IS NOT NULL');
        $query->XPR('expireOn', 'datetime', 'CAST(DATE_ADD(#date, INTERVAL #validFor SECOND) AS DATE)');
        $query->where("#expireOn < '{$today}'");
        $query->show('id');

        // Затварят се
        while ($rec = $query->fetch()) {
            try {
                $rec->state = 'closed';
                $this->save_($rec, 'state');
                $this->logWrite("Затваряне на изтекла " . mb_strtolower($this->singleTitle), $rec->id);
            } catch (core_exception_Expect $e) {
                reportException($e);
            }
        }
    }


    /**
     * Екшън за автоматичен редирект към създаване на детайл
     */
    function act_autoCreateInFolder()
    {
        $this->requireRightFor('add');
        expect($folderId = Request::get('folderId', 'int'));
        $this->requireRightFor('add', (object)array('folderId' => $folderId));
        expect(doc_Folders::haveRightToFolder($folderId));

        // Има ли избрана константа
        list($pack,) = explode('_', $this->className);
        $packClass = "{$pack}_Setup";
        $constValue = $packClass::get('NEW_QUOTATION_AUTO_ACTION_BTN');

        if($constValue == 'form') {

            return Redirect(array($this, 'add', 'folderId' => $folderId, 'ret_url' => getRetUrl()));
        }

        // Генерира дефолтите според папката
        $Cover = doc_Folders::getCover($folderId);
        $fields = array();
        $fieldsWithStrategy = array_keys(static::$defaultStrategies);
        foreach ($fieldsWithStrategy as $field){
            $fields[$field] = cond_plg_DefaultValues::getDefaultValue($this, $folderId, $field);
        }

        // Създаване на мастър на документа
        try{
            $masterId = static::createNewDraft($Cover->getClassId(), $Cover->that, null, $fields);
            if(isset($productId)){
                static::logWrite('Създаване от артикул', $masterId);
            } else {
                static::logWrite('Създаване', $masterId);
            }
        } catch(core_exception_Expect $e){
            reportException($e);

            followRetUrl(null, "Проблем при създаване на оферта");
        }

        $redirectUrl = array($this, 'single', $masterId);
        $Detail = cls::get($this->mainDetail);

        // Редирект към добавянето на детайл
        if($constValue == 'addProduct') {
            if($Detail->haveRightFor('add', (object)array("{$Detail->masterKey}" => $masterId))){
                $redirectUrl = array($Detail, 'add', "{$Detail->masterKey}" => $masterId, 'optional' => 'no', 'ret_url' => array($this, 'single', $masterId));
            }
        } elseif($constValue == 'createProduct'){
            if($Detail->haveRightFor('createproduct', (object)array("{$Detail->masterKey}" => $masterId))){
                $redirectUrl = array($Detail, 'createproduct', "{$Detail->masterKey}" => $masterId, 'optional' => 'no', 'ret_url' => array($this, 'single', $masterId));
            }
        }

        return Redirect($redirectUrl);
    }


    /**
     * Връща файла, който се използва в документа
     *
     * @param object $rec
     * @return array
     */
    public function getLinkedFiles($rec)
    {
        $files = deals_Helper::getLinkedFilesInDocument($this, $rec, 'others', 'notes');

        return $files;
    }


    /**
     * Да се показват ли двойни цени в офертите
     *
     * @param int $folderId
     * @return bool
     */
    public function showDualPrices($folderId)
    {
        return false;
    }


    /**
     * Функция, която се извиква преди активирането на документа
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     */
    protected static function on_BeforeActivation($mvc, $res)
    {
        // Оферти създадени преди ЕЗ да не могат да се активират
        $rec = $mvc->fetch($res->id);
        $date = $rec->date ?? dt::today();

        if(is_object($rec) && ($rec->createdOn ?? null) < acc_Setup::getEurozoneDate() && $date >= acc_Setup::getEurozoneDate()){
            core_Statuses::newStatus('Не може да се активира оферта създадена преди Еврозоната с дата след нея|*!', 'error');

            return false;
        }
    }
}
