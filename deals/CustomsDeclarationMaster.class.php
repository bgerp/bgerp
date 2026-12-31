<?php


/**
 * Абстрактен клас за митническите декларации (внос и износ)
 *
 * Декларацията е сделка в папката на митницата или на митническия посредник. Може да се налее от фактура
 * (deals_CustomsDeclarationSourceIntf) или само да се свърже с нея, а митническите данни се дописват ръчно
 *
 *
 * @category  bgerp
 * @package   deals
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
abstract class deals_CustomsDeclarationMaster extends deals_DealBase
{
    /**
     * Интерфейси, поддържани от този мениджър
     */
    public $interfaces = 'acc_RegisterIntf, doc_DocumentIntf, deals_DealsAccRegIntf, bgerp_DealIntf, bgerp_DealAggregatorIntf';


    /**
     * Дали в листовия изглед да се показва бутона за добавяне
     */
    public $listAddBtn = true;


    /**
     * Списък с корици и интерфейси, където може да се създава нов документ от този клас
     */
    public $coversAndInterfacesForNewDoc = 'crm_Companies';


    /**
     * Декларациите не се обединяват
     */
    public $canClosewith = 'no_one';


    /**
     * Кой може да превалутира документите в нишката - валутата е основната
     */
    public $canChangerate = 'no_one';


    /**
     * Кой може да свързва декларацията с фактура
     */
    public $canLinkinvoice = 'no_one';


    /**
     * Платежните операции в нишката на декларацията
     */
    public $allowedPaymentOperations = array();


    /**
     * Клас на фактурите, с които се свързва декларацията
     */
    public $invoiceClass;


    /**
     * Филтър на фактурите за избор (@see deals_InvoiceMaster::getSelectArr_)
     */
    protected $invoiceFilter = 'state=active,type=invoice,outsideEu=yes,exceptCurrencyId=BGN,withoutCustomsDeclaration=yes';


    /**
     * Поле за филтриране по дата
     */
    public $filterDateField = 'valior,createdOn,modifiedOn';


    /**
     * Поле за вальор (@see deals_plg_SaveValiorOnActivation)
     */
    public $valiorFld = 'valior';


    /**
     * Групиране на документите
     */
    public $newBtnGroup = '4.3|Логистика';


    /**
     * Полета, които могат да се променят след активиране (@see change_Plugin)
     */
    public $changableFields = 'mrn,lrn,fileHnd,partnerName,partnerCountryId,partnerVatNo,partnerAddress';


    /**
     * Файл с шаблон за единичен изглед
     */
    public $singleLayoutFile = 'deals/tpl/SingleLayoutCustomsDeclaration.shtml';


    /**
     * Шаблон за единичния изглед в тесен режим
     */
    public $singleLayoutFileNarrow = 'deals/tpl/SingleLayoutCustomsDeclarationNarrow.shtml';


    /**
     * Кои полета ще виждаме в листовия изглед
     */
    public $listFields = 'valior=Дата,title=Документ,mrn=MRN,invoiceId=Фактура,partnerName=Контрагент,invoiceCurrencyId=Валута,customsValue=Митническа стойност,folderId=Папка,state=Състояние,createdOn=Създаване->На,createdBy=Създаване->От';


    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'mrn,lrn,invoiceId,customsOffice,partnerName,partnerVatNo,representativeName,representativeVatNo,documents,notes';


    /**
     * Ключови думи от артикулите в кои детайли да се търсят в модела
     */
    public $addProductKeywordsFromDetails;


    /**
     * Полета, които да не се клонират
     */
    public $fieldsNotToClone = 'mrn,lrn,valior,journalDate,exitDate,fileHnd,packagesCount,weight,netWeight,invoiceId,invoiceCurrencyId,invoiceAmount,rate,customsValue,dutyAmount,vatAmount,partnerName,partnerCountryId,partnerVatNo,partnerAddress,amountDeal,amountPaid,amountBl,agentFolderId,agentPurchaseId,amountAgent,agentDutyProductId,agentVatProductId';


    /**
     * Посока на декларацията: import или export
     */
    public $direction;



    /**
     * Полета на детайла, чиито суми се пазят в мастъра
     */
    protected $totalFields = 'customsValue';


    /**
     * Как се казва контрагентът в декларацията
     */
    protected $partnerCaption;


    /**
     * Предложения за митническия режим
     */
    protected $procedureSuggestions = '';


    /**
     * Полетата на модела
     *
     * @param core_Mvc $mvc
     */
    protected static function setDeclarationFields($mvc)
    {
        $mvc->FLD('contragentClassId', 'class(interface=crm_ContragentAccRegIntf)', 'input=hidden');
        $mvc->FLD('contragentId', 'int', 'input=hidden');
        $mvc->FLD('currencyId', 'customKey(mvc=currency_Currencies,key=code,select=code)', 'caption=Валута,input=none');
        $mvc->FLD('currencyRate', 'double(decimals=5)', 'caption=Курс,input=none,notNull,value=1');

        $mvc->FLD('customsCompanyId', 'int', 'caption=Декларация->Митница,input=hidden');
        $mvc->FLD('mrn', 'varchar(18)', 'caption=Декларация->MRN,hint=Може да се допълни и след контиране');
        $mvc->FLD('valior', 'date', 'caption=Декларация->Дата');
        $mvc->FLD('lrn', 'varchar(22)', 'caption=Декларация->LRN');
        $mvc->FLD('customsOffice', 'varchar(8)', 'caption=Декларация->Код на митн. бюро,hint=8 знака от декларацията - BG и 6 цифри');
        $mvc->FLD('procedure', 'varchar(4)', 'caption=Декларация->Режим,hint=Код от кл. 37 - 4 цифри без интервал (напр. 4000)');
        $mvc->FLD('transactionNature', 'varchar(2)', 'caption=Декларация->Вид сделка,hint=Код от кл. 24 - 2 цифри без интервал (напр. 11)');
        $mvc->FLD('fileHnd', 'fileman_FileType(bucket=Documents)', 'caption=Декларация->Файл');

        $mvc->FLD('partnerClassId', 'enum(crm_Companies=Фирма,crm_Persons=Лице)', "caption={$mvc->partnerCaption}->Вид,silent,notNull,value=crm_Companies,maxRadio=2,removeAndRefreshForm=partnerId|invoiceId|partnerName|partnerCountryId|partnerVatNo|partnerAddress|rate|dispatchCountryId|destinationCountryId|deliveryTermId");
        $mvc->FLD('partnerId', 'int', "caption={$mvc->partnerCaption}->Доставчик,silent,removeAndRefreshForm=invoiceId|partnerName|partnerCountryId|partnerVatNo|partnerAddress|rate|dispatchCountryId|destinationCountryId|deliveryTermId");
        $mvc->FLD('invoiceId', "key2(mvc={$mvc->invoiceClass},select=number,{$mvc->invoiceFilter},allowEmpty)", "caption={$mvc->partnerCaption}->Фактура,mandatory,silent,removeAndRefreshForm=partnerName|partnerCountryId|partnerVatNo|partnerAddress|rate|dispatchCountryId|destinationCountryId|deliveryTermId");
        $mvc->FNC('isFromInvoice', 'enum(no,yes)', 'input=hidden,silent');
        $mvc->FLD('partnerName', 'varchar', "caption={$mvc->partnerCaption}->Име,mandatory");
        $mvc->FLD('partnerCountryId', 'key(mvc=drdata_Countries,select=commonName,selectBg=commonNameBg,allowEmpty)', "caption={$mvc->partnerCaption}->Държава,mandatory");
        $mvc->FLD('partnerVatNo', 'varchar(32)', "caption={$mvc->partnerCaption}->ДДС/EORI №");
        $mvc->FLD('partnerAddress', 'varchar(255)', "caption={$mvc->partnerCaption}->Адрес");

        $mvc->FLD('representationType', 'enum(none=Без представител,direct=Пряко,indirect=Косвено)', 'caption=Представител->Представителство,notNull,value=none');
        $mvc->FLD('representativeName', 'varchar', 'caption=Представител->Име');
        $mvc->FLD('representativeVatNo', 'varchar(32)', 'caption=Представител->ТИН/EORI');

        $mvc->FLD('dispatchCountryId', 'key(mvc=drdata_Countries,select=commonName,selectBg=commonNameBg,allowEmpty)', 'caption=Доставка->Държава на изпращане');
        $mvc->FLD('destinationCountryId', 'key(mvc=drdata_Countries,select=commonName,selectBg=commonNameBg,allowEmpty)', 'caption=Доставка->Държава на получаване');
        $mvc->FLD('deliveryTermId', 'key(mvc=cond_DeliveryTerms,select=codeName,allowEmpty)', 'caption=Доставка->Условие');
        $mvc->FLD('deliveryPlace', 'varchar(64)', 'caption=Доставка->Място');
        $mvc->FLD('transportMode', 'enum(,1=Морски,2=Железопътен,3=Автомобилен,4=Въздушен,5=Пощенски,7=Неподвижни съоръжения,8=Вътрешни водни пътища,9=Собствен ход)', 'caption=Доставка->Вид транспорт');
        $mvc->FLD('packagesCount', 'int(min=0)', 'caption=Доставка->Колети');
        $mvc->FLD('weight', 'cat_type_Weight', 'caption=Доставка->Бруто тегло,input=none');
        $mvc->FLD('netWeight', 'cat_type_Weight', 'caption=Доставка->Нето тегло,input=none');

        $mvc->FLD('invoiceCurrencyId', 'customKey(mvc=currency_Currencies,key=code,select=code,maxRadio=0)', 'caption=Фактура->Валута');
        $mvc->FLD('invoiceAmount', 'double(decimals=2)', 'caption=Фактура->Обща стойност,input=none');
        $mvc->FLD('rate', 'double(decimals=6)', 'caption=Фактура->Курс на митницата,placeholder=Автоматично,hint=Ако е празно се взима митническият курс за датата');

        $mvc->FLD('documents', 'text(rows=2)', 'caption=Допълнително->Представени документи');
        $mvc->FLD('notes', 'richtext(rows=3,bucket=Notes)', 'caption=Допълнително->Бележки');

        $mvc->FLD('state', 'enum(draft=Чернова, active=Контиран, rejected=Оттеглен, closed=Приключен, stopped=Спряно)', 'caption=Състояние, input=none');
        $mvc->FLD('customsValue', 'double(decimals=2)', 'caption=Митническа стойност,input=none');
        $mvc->FLD('amountDeal', 'double(decimals=2)', 'caption=Плащания->Начислено,input=none');
        $mvc->FLD('amountPaid', 'double(decimals=2)', 'caption=Плащания->Платено,input=none');
        $mvc->FLD('amountBl', 'double(decimals=2)', 'caption=Плащания->Салдо,input=none');

        $mvc->setDbIndex('mrn');
        $mvc->setDbIndex('invoiceId');
    }


    /**
     * Фирмата, избрана за митница в настройките на визитника
     *
     * @return int|null
     */
    public static function getCustomsCompanyId()
    {
        $companyId = (int) crm_Setup::get('CUSTOMS_COMPANY');
        $state = !empty($companyId) ? crm_Companies::fetchField($companyId, 'state') : null;

        return (!empty($state) && $state != 'rejected') ? $companyId : null;
    }


    /**
     * След подготовка на заглавието на списъка - показва и избраната митница
     */
    protected static function on_AfterPrepareListTitle($mvc, &$res, $data)
    {
        $companyId = self::getCustomsCompanyId();
        if (!empty($companyId)) {
            $customs = crm_Companies::getVerbal($companyId, 'name');
            $folderId = crm_Companies::fetchField($companyId, 'folderId');
            if (!empty($folderId)) {
                $customs = doc_Folders::getFolderTitle($folderId, $customs);
            }
        } else {
            $customs = "<span class='red'>" . tr('Свържете се с администратор да настрои папка на митницата|*!') . '</span>';
        }

        $data->title = new ET('[#1#]', tr($data->title));
        $data->title->append(" - {$customs}");
    }


    /**
     * Може да е начало на нишка само в папката на фирмата, избрана за митница
     *
     * @param int $folderId - ид на папката
     */
    public static function canAddToFolder($folderId)
    {
        $companyId = self::getCustomsCompanyId();

        return !empty($companyId) && doc_Folders::fetchCoverClassName($folderId) == 'crm_Companies' && doc_Folders::fetchCoverId($folderId) == $companyId;
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        // Към една фактура може да има само една неоттеглена декларация
        // При клониране се подава старият запис, а фактурата се избира наново
        if ($action == 'add' && !empty($rec->invoiceId) && empty($rec->id)) {
            if (!$mvc->canBeCreatedFrom($rec->invoiceId)) {
                $requiredRoles = 'no_one';
            }
        }

        // Без достъп до папката на митницата не се създава декларация, и от фактура
        if ($action == 'add' && isset($rec) && empty($rec->id) && $requiredRoles != 'no_one' && ($companyId = self::getCustomsCompanyId())) {
            if (!doc_Folders::haveRightToObject(crm_Companies::fetch($companyId), $userId)) {
                $requiredRoles = 'no_one';
            }
        }

        // Контирането проверява редовете чак при самото контиране (@see purchase_transaction_CustomsDeclaration)
        if ($action == 'activate' && !empty($rec->id)) {
            if (!$mvc->areDetailsComplete($rec->id)) {
                $requiredRoles = 'no_one';
            }
        }

        // Друга фактура може да се избере само ако свързаната е оттеглена
        if ($action == 'linkinvoice' && isset($rec)) {
            if (!in_array($rec->state ?? null, array('draft', 'active')) || empty($rec->invoiceId) || cls::get($mvc->invoiceClass)->fetchField($rec->invoiceId, 'state') != 'rejected') {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * Може ли декларацията да е към фактурата - същите условия като при избора ѝ (@see $invoiceFilter)
     *
     * @param int $invoiceId - ид на фактурата
     * @return bool
     */
    public function canBeCreatedFrom($invoiceId)
    {
        $params = arr::make($this->invoiceFilter) + array('id' => (int) $invoiceId);

        return countR(cls::get($this->invoiceClass)->getSelectArr($params, 1)) > 0;
    }


    /**
     * Параметрите за нова декларация от документ-източник, като бутона "МД" във фактурата
     *
     * @param int $containerId - контейнер на източника
     * @return array|null - null, ако източникът не е фактура от посоката или не е избрана митница
     */
    public static function getAddParamsFromSource($containerId)
    {
        $Source = doc_Containers::getDocument($containerId);
        $companyId = self::getCustomsCompanyId();
        if (empty($companyId) || !$Source->isInstanceOf(cls::get(get_called_class())->invoiceClass)) {

            return null;
        }

        return self::getAddParams($companyId, $Source->that);
    }


    /**
     * Къде и от какво се създава декларацията - упътване за Аида, когато създаването е отказано
     *
     * @return string
     */
    public static function getAddDestinationHint()
    {
        $companyId = self::getCustomsCompanyId();
        if (empty($companyId)) {

            return 'No customs company is selected in the settings of package "crm", so this document cannot be created in any folder. Do not try other folders or another document type instead: tell the user that an administrator has to select the customs company there.';
        }

        $companyRec = crm_Companies::fetch($companyId);
        if (!doc_Folders::haveRightToObject($companyRec)) {

            return 'It is created only in the folder of the customs company selected in the settings of package "crm", and the executing user has no access to that folder. Do not try other folders or another document type instead: tell the user.';
        }

        $folder = !empty($companyRec->folderId) ? "folder #F{$companyRec->folderId} ({$companyRec->name})" : "the folder of company {$companyRec->name}";
        $invoiceTitle = mb_strtolower(cls::get(cls::get(get_called_class())->invoiceClass)->singleTitle);

        return "It is created only in {$folder}, the customs company selected in the settings of package \"crm\"; no other folder accepts it, even of a company with the same name. "
            . "For a declaration of invoiced goods pass the invoice ({$invoiceTitle}) as the source, not the deal: it must be active, for a counterparty outside the EU, in a currency other than BGN and without another declaration.";
    }


    /**
     * Параметрите на формата за декларация към фактура
     *
     * @param int $companyId - ид на митницата
     * @param int $invoiceId - ид на фактурата
     * @return array
     */
    private static function getAddParams($companyId, $invoiceId)
    {
        return array('folderId' => crm_Companies::forceCoverAndFolder($companyId), 'invoiceId' => $invoiceId, 'isFromInvoice' => 'yes');
    }


    /**
     * Фактурата, от която се взимат данните
     *
     * @param int|null $invoiceId
     * @return core_ObjectReference|null
     */
    protected function getSource($invoiceId)
    {
        if (empty($invoiceId) || !cls::get($this->invoiceClass)->fetchField($invoiceId, 'id')) {

            return null;
        }

        return new core_ObjectReference($this->invoiceClass, $invoiceId);
    }


    /**
     * Данните за мастъра от фактурата
     *
     * @param int $invoiceId - ид на фактурата
     * @return array|null
     */
    protected function getSourceData($invoiceId)
    {
        $Source = $this->getSource($invoiceId);
        if (!$Source) {

            return null;
        }

        return $Source->getCustomsDeclarationData($Source->that);
    }


    /**
     * Курсът на декларацията - фактурните суми се пазят в основна валута, а се показват във валутата
     *
     * @param stdClass $rec - запис на декларацията
     * @return float
     */
    public static function getAmountRate($rec)
    {
        return !empty($rec->rate) ? $rec->rate : 1;
    }


    /**
     * Датата на митническия курс: предпоследната сряда на предходния месец (чл. 146 от Регламент 2015/2447)
     *
     * @param string|null $date - дата на декларацията, без нея - днес
     * @return string
     */
    public static function getCustomsRateDate($date = null)
    {
        $monthStart = date('Y-m-01', strtotime(empty($date) ? dt::today() : $date));
        $lastDay = strtotime("{$monthStart} -1 day");

        // Последната сряда на предходния месец, а после седмица назад
        $daysBack = ((int) date('w', $lastDay) - 3 + 7) % 7;

        return date('Y-m-d', strtotime('-' . ($daysBack + 7) . ' days', $lastDay));
    }


    /**
     * Митническият курс на валутата към основната валута на декларацията
     *
     * Основната валута е по датата на декларацията, а не на курса - иначе при смяна на валутата (BGN -> EUR) курсът е към старата
     *
     * @param string|null $date - дата на декларацията
     * @param string $currencyCode - код на валутата
     * @return float|null
     */
    public static function getCustomsRate($date, $currencyCode)
    {
        // getRate() взима курса от предходния ден, а митницата - обявения в самата сряда
        $rateDate = dt::addDays(1, self::getCustomsRateDate($date), false);

        $rate = currency_CurrencyRates::getRate($rateDate, $currencyCode, acc_Periods::getBaseCurrencyCode($date));

        // Митницата закръгля курса до 4 знака
        return isset($rate) ? round($rate, 4) : null;
    }


    /**
     * Попълва доставчика, валутата и стойността на стоките от фактурата, както и митническия курс
     *
     * @param stdClass $rec
     * @return void
     */
    protected function setInvoiceData($rec)
    {
        $Source = $this->getSource($rec->invoiceId ?? null);
        if (!$Source) {

            return;
        }

        $iRec = $Source->fetch('currencyId,rate,contragentClassId,contragentId');
        $rec->partnerClassId = core_Classes::getName($iRec->contragentClassId);
        $rec->partnerId = $iRec->contragentId;
        $rec->invoiceCurrencyId = $iRec->currencyId;

        // Без въведен курс се взима митническият, а ако няма обявен - този на фактурата
        if (empty($rec->rate)) {
            $rec->rate = self::getCustomsRate($rec->valior ?? null, $iRec->currencyId) ?? $iRec->rate;
        }

        $goods = $Source->getCustomsDeclarationGoods($Source->that);
        $rec->invoiceAmount = countR($goods) ? round(array_sum(array_column($goods, 'invoiceAmount')) * self::getAmountRate($rec), 2) : null;
    }


    /**
     * Попълнени ли са задължителните данни на всички редове
     *
     * @param int $id - ид на декларацията
     * @param array|null $dRecs - редовете, ако вече са извлечени (@see getDetailRecs)
     * @return bool
     */
    public function areDetailsComplete($id, $dRecs = null)
    {
        if (empty($id)) {

            return false;
        }

        $mandatoryFields = array_merge(array('customsValue'), cls::get($this->mainDetail)->mandatoryOnActivation ?? array());
        $dRecs = $dRecs ?? $this->getDetailRecs($this->fetch($id));
        foreach ($dRecs as $dRec) {
            if (empty($dRec->tariffCode) || empty($dRec->originCountryId)) {

                return false;
            }

            foreach ($mandatoryFields as $fld) {
                if (!isset($dRec->{$fld})) {

                    return false;
                }
            }
        }

        return countR($dRecs) > 0;
    }


    /**
     * Показват ли се текущите стойности на непопълнените данни в редовете - записват се при активирането
     *
     * @param stdClass $rec
     * @return bool
     */
    public function hasLiveValues($rec)
    {
        return in_array($rec->state ?? null, array('draft', 'pending'));
    }


    /**
     * Редовете на декларацията - докато е чернова, с текущите стойности на непопълнените данни
     *
     * @param stdClass $rec
     * @param bool $forceLive - с текущите стойности, независимо от състоянието
     * @return array
     */
    public function getDetailRecs($rec, $forceLive = false)
    {
        $Detail = cls::get($this->mainDetail);
        $dQuery = $Detail->getQuery();
        $dQuery->where(array("#{$Detail->masterKey} = [#1#]", $rec->id));
        $dRecs = $dQuery->fetchAll();
        if ($forceLive || $this->hasLiveValues($rec)) {
            foreach ($dRecs as $dRec) {
                $Detail->setLiveValues($dRec, $rec);
            }
        }

        return $dRecs;
    }


    /**
     * Редовете за показване - извличат се веднъж за записа, който се вербализира
     *
     * @param stdClass $rec
     * @return array
     */
    protected function getDisplayDetailRecs($rec)
    {
        if (!isset($rec->_displayDetailRecs)) {
            $rec->_displayDetailRecs = $this->getDetailRecs($rec);
        }

        return $rec->_displayDetailRecs;
    }


    /**
     * Сумите за показване - докато е чернова, с текущите стойности на редовете
     *
     * @param stdClass $rec
     * @return array - поле => сума
     */
    protected function getDisplayTotals($rec)
    {
        return $this->hasLiveValues($rec) ? $this->calcTotals($this->getDisplayDetailRecs($rec)) : (array) $rec;
    }


    /**
     * Записва в редовете непопълнените им стойности и преизчислява сумите на декларацията
     *
     * @param stdClass $rec
     * @param array $liveRecs - редовете с текущите стойности (@see getDetailRecs)
     * @return bool - успешен ли е записът
     */
    protected function saveLiveValues($rec, $liveRecs)
    {
        $Detail = cls::get($this->mainDetail);
        $dQuery = $Detail->getQuery();
        $dQuery->where(array("#{$Detail->masterKey} = [#1#]", $rec->id));
        $oldRecs = $saveRecs = array();
        foreach ($dQuery->fetchAll() as $dRec) {
            $liveRec = $liveRecs[$dRec->id] ?? $dRec;
            foreach (arr::make($Detail->liveFields) as $fld) {
                if (($dRec->{$fld} ?? '') != ($liveRec->{$fld} ?? '') || isset($dRec->{$fld}) != isset($liveRec->{$fld})) {
                    $oldRecs[$dRec->id] = $dRec;
                    $saveRecs[$dRec->id] = $liveRec;
                }
            }
        }

        // Помнят се преди записа, за да се върнат и ако той прекъсне по средата
        $rec->_oldDetailRecs = $oldRecs;

        return !countR($saveRecs) || $this->saveDetailRecs($rec, $saveRecs, $liveRecs);
    }


    /**
     * Записва стойностите на редовете и сумите от тях в декларацията
     *
     * @param stdClass $rec
     * @param array $saveRecs - редовете за запис
     * @param array $allRecs - всички редове
     * @return bool - успешен ли е записът
     */
    private function saveDetailRecs($rec, $saveRecs, $allRecs)
    {
        $Detail = cls::get($this->mainDetail);
        $isSaved = (bool) $Detail->saveArray($saveRecs, 'id,' . implode(',', arr::make($Detail->liveFields)));

        $totals = $this->calcTotals($allRecs);
        foreach ($totals as $fld => $value) {
            $rec->{$fld} = $value;
        }
        $rec->amountDeal = round($this->calcAmountDeal($rec), 2);

        // Без хуковете - те биха проверявали контировката още веднъж
        return $this->save_($rec, implode(',', array_keys($totals)) . ',amountDeal') && $isSaved;
    }


    /**
     * Преди запис в журнала - записват се стойностите, с които е сметната контировката
     */
    public static function on_BeforeSaveJournalTransaction($mvc, $rec)
    {
        if ($mvc->hasLiveValues($rec) && isset($rec->_postingDetailRecs)) {
            acc_journal_RejectRedirect::expect($mvc->saveLiveValues($rec, $rec->_postingDetailRecs), 'Стойностите на редовете не можаха да се запишат и документът не е контиран|*!');
        }
    }


    /**
     * При неуспешно контиране редовете остават непопълнени, както преди него
     */
    public static function on_AfterFailedJournalTransaction($mvc, $rec)
    {
        if (!countR($rec->_oldDetailRecs ?? null) || !$mvc->hasLiveValues($mvc->fetch($rec->id, 'state', false))) {

            return;
        }

        // Грешка тук не бива да скрие причината за неуспешното контиране
        try {
            $isRestored = $mvc->saveDetailRecs($rec, $rec->_oldDetailRecs, $rec->_oldDetailRecs + $rec->_postingDetailRecs);
        } catch (core_exception_Db $e) {
            reportException($e);
            $isRestored = false;
        }
        if (!$isRestored) {
            $mvc->logErr('Предишните стойности на редовете не са върнати след неуспешно контиране', $rec->id);
        }
        unset($rec->_oldDetailRecs);
    }


    /**
     * Сумите на декларацията от редовете ѝ
     *
     * @param array $dRecs
     * @return array - поле => сума или null, ако няма въведени
     */
    public function calcTotals($dRecs)
    {
        $totals = array();
        foreach (arr::make($this->totalFields) as $fld) {
            $values = array_filter(array_column($dRecs, $fld), 'is_numeric');
            $totals[$fld] = countR($values) ? round(array_sum($values), 2) : null;
        }

        return $totals;
    }


    /**
     * Извиква се след подготовката на формата
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $rec = &$form->rec;

        $baseCurrencyCode = acc_Periods::getBaseCurrencyCode($rec->valior ?? null);
        $form->setField('customsValue', "unit={$baseCurrencyCode}");
        $form->setSuggestions('procedure', $mvc->procedureSuggestions);

        // Клонира се без фактурата, затова избраните в момента доставчик и фактура се взимат от формата
        $isClone = ($data->action ?? null) == 'clone';
        if ($isClone) {
            $form->input('partnerClassId,partnerId,invoiceId', 'silent');
        }
        $isSaved = !empty($rec->id) && !$isClone;

        $mvc->prepareContragentFields($form);

        // Доставчикът на избраната фактура е нейният
        if ($sourceData = $mvc->getSourceData($rec->invoiceId ?? null)) {
            $rec->partnerClassId = $sourceData['partnerClassId'];
            $rec->partnerId = $sourceData['partnerId'];
            $rec->invoiceCurrencyId = $sourceData['currencyId'];
        }
        if (!in_array($rec->partnerClassId ?? null, array('crm_Companies', 'crm_Persons'))) {
            $rec->partnerClassId = 'crm_Companies';
        }
        $form->setField('partnerId', 'mandatory');

        // Към записана декларация и при създаване от фактура те не се сменят, защото редовете са от нея (@see act_LinkInvoice)
        $isLocked = $isSaved ? (bool) $mvc->fetchField($rec->id, 'invoiceId') : (!empty($rec->invoiceId) && ($rec->isFromInvoice ?? null) == 'yes');
        $partnerFilter = $isLocked ? '' : ',outsideEu=yes';
        $form->setFieldType('partnerId', core_Type::getByName("key2(mvc={$rec->partnerClassId},select=name,allowEmpty{$partnerFilter})"));
        if ($isLocked) {
            foreach (array('partnerClassId', 'partnerId', 'invoiceId') as $fld) {
                $form->setReadOnly($fld);
            }
        }

        // Първо се избира доставчикът, после негова фактура, а от нея идват валутата и курсът
        if (empty($rec->partnerId)) {
            $form->setField('invoiceId,partnerName,partnerCountryId,partnerVatNo,partnerAddress', 'input=none');
        } elseif (!$isLocked) {
            $partnerClassId = core_Classes::getId($rec->partnerClassId);
            $InvoiceType = core_Type::getByName("key2(mvc={$mvc->invoiceClass},select=number,{$mvc->invoiceFilter},contragentClassId={$partnerClassId},contragentId={$rec->partnerId},allowEmpty)");
            $form->setFieldType('invoiceId', $InvoiceType);
            if (empty($rec->invoiceId) && !countR(cls::get($mvc->invoiceClass)->getSelectArr($InvoiceType->params, 1))) {
                $form->setField('invoiceId', 'input=none');
                $form->setError('partnerId', 'Няма контирани фактури на доставчика без митническа декларация|*!');
            }
        }
        if (empty($rec->invoiceId)) {
            $form->setField('invoiceCurrencyId,rate', 'input=none');
        } else {
            $form->setReadOnly('invoiceCurrencyId');
        }

        // Автоматичната ширина по дължината на името е тясна за шаблона (@see core_Type)
        $form->setField('template', 'class=w75');

        if ($isSaved || empty($rec->partnerId)) {

            return;
        }

        // Данните на доставчика са от фактурата, а преди избора ѝ - от визитката му
        $defaults = !empty($rec->invoiceId) ? $mvc->getDefaultsFromSource($rec->invoiceId) : $mvc->getPartnerData($rec->partnerClassId, $rec->partnerId);
        foreach ($defaults as $fld => $value) {
            $form->setDefault($fld, $value);
        }
    }


    /**
     * Контрагентът по сделката е митницата, в чиято папка е декларацията
     *
     * @param core_Form $form
     * @return void
     */
    protected function prepareContragentFields($form)
    {
        $rec = $form->rec;
        if (empty($rec->folderId)) {

            return;
        }

        $Cover = doc_Folders::getCover($rec->folderId);
        $rec->contragentClassId = $Cover->getClassId();
        $rec->contragentId = $Cover->that;
        $rec->customsCompanyId = $Cover->that;
    }


    /**
     * Адресните данни на избраната фирма или лице за полетата на декларацията
     *
     * @param string $partnerClass - crm_Companies или crm_Persons
     * @param int $partnerId
     * @return array
     */
    protected function getPartnerData($partnerClass, $partnerId)
    {
        $data = cls::get($partnerClass)->getContragentData($partnerId);
        if (!is_object($data)) {

            return array();
        }

        $isPerson = $partnerClass == 'crm_Persons';

        return array(
            'partnerName' => $isPerson ? ($data->person ?? null) : ($data->company ?? null),
            'partnerCountryId' => $data->countryId ?? null,
            'partnerVatNo' => !empty($data->eori) ? $data->eori : ($data->vatNo ?? null),
            'partnerAddress' => trim(implode(' ', array_filter(array($data->pCode ?? '', $data->place ?? '', ($isPerson ? $data->pAddress : $data->address) ?? '')))),
        );
    }


    /**
     * Данните, които се взимат от фактурата
     *
     * @param int $invoiceId
     * @return array
     */
    protected function getDefaultsFromSource($invoiceId)
    {
        $res = $this->getSourceData($invoiceId);
        if (!isset($res)) {

            return array();
        }
        unset($res['currencyId']);

        $ownCountryId = crm_Companies::fetchOwnCompany()->countryId ?? null;
        if ($this->direction == 'import') {
            $res['dispatchCountryId'] = $res['partnerCountryId'];
            $res['destinationCountryId'] = $ownCountryId;
        } else {
            $res['dispatchCountryId'] = $ownCountryId;
            $res['destinationCountryId'] = $res['partnerCountryId'];
        }

        return $res;
    }


    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) {

            return;
        }

        $rec = $form->rec;
        $rec->mrn = strtoupper(trim($rec->mrn ?? ''));
        if ($rec->mrn === '') {
            // Без MRN само се предупреждава в изгледа
            $rec->mrn = null;
        } elseif (!preg_match('/^[0-9]{2}[A-Z]{2}[A-Z0-9]{14}$/', $rec->mrn)) {
            $form->setError('mrn', 'MRN трябва да е от 18 знака - година, код на държава и 14 букви или цифри|*!');
        } elseif ($exRec = $mvc->fetchNotRejected('mrn', $rec->mrn, empty($form->_cloneForm) ? ($rec->id ?? null) : null)) {
            // При чернова потребителят трябва да продължи с нея или да я оттегли
            if ($exRec->state == 'draft') {
                $form->setError('mrn', '|Вече има чернова на декларация с този MRN|*: #' . $mvc->getHandle($exRec->id) . ' - |продължете с нея или я оттеглете|*!');
            } else {
                $form->setError('mrn', '|Вече има декларация с този MRN|*: #' . $mvc->getHandle($exRec->id) . '!');
            }
        }

        // След активиране се сменят само полетата от $changableFields
        if (!empty($rec->__isBeingChanged)) {

            return;
        }

        $rec->currencyId = acc_Periods::getBaseCurrencyCode($rec->valior ?? null);
        $rec->currencyRate = 1;

        if ($rec->representationType != 'none' && empty($rec->representativeName)) {
            $form->setError('representativeName', 'Липсва името на представителя|*!');
        }

        $oldRec = (!empty($rec->id) && empty($form->_cloneForm)) ? $mvc->fetch($rec->id) : null;
        if (!empty($oldRec->invoiceId)) {
            $rec->invoiceId = $oldRec->invoiceId;
        } elseif (empty($rec->invoiceId)) {

            return;
        } elseif (!$mvc->canBeCreatedFrom($rec->invoiceId)) {
            $form->setError('invoiceId', 'Фактурата трябва да е контирана, от доставчик извън ЕС, да не е в лева и да няма друга декларация|*!');

            return;
        }

        // При смяна на датата митническият курс на старата дата се сменя с този на новата
        if (!empty($oldRec->rate) && !empty($oldRec->invoiceCurrencyId) && ($oldRec->valior ?? null) != ($rec->valior ?? null)) {
            if ($rec->rate == self::getCustomsRate($oldRec->valior ?? null, $oldRec->invoiceCurrencyId)) {
                $rec->rate = null;
            }
        }
        $mvc->setInvoiceData($rec);
        if (empty($rec->rate)) {
            $form->setError('rate', 'Няма митнически курс за валутата, въведете го ръчно|*!');
        }
        if (!empty($oldRec)) {
            $rec->_oldRate = self::getAmountRate($oldRec);
        }
    }


    /**
     * Неоттеглена декларация със същия MRN или към същата фактура
     *
     * @param string $field - mrn или invoiceId
     * @param mixed $value
     * @param int|null $exceptId - без тази декларация
     * @return stdClass|false
     */
    public function fetchNotRejected($field, $value, $exceptId = null)
    {
        expect(in_array($field, array('mrn', 'invoiceId')));

        $query = $this->getQuery();
        $query->where(array("#{$field} = '[#1#]' AND #state != 'rejected'", $value));
        if (!empty($exceptId)) {
            $query->where(array('#id != [#1#]', $exceptId));
        }

        return $query->fetch();
    }


    /**
     * Преди възстановяване - MRN или фактурата може да са заети от по-нова декларация
     */
    protected static function on_BeforeRestore($mvc, &$res, $id)
    {
        $rec = $mvc->fetchRec($id);
        if (!empty($rec->mrn) && ($exRec = $mvc->fetchNotRejected('mrn', $rec->mrn, $rec->id))) {
            core_Statuses::newStatus('|Не може да се възстанови, защото има декларация със същия MRN|*: #' . $mvc->getHandle($exRec->id) . '!', 'error');

            return false;
        }

        if (!empty($rec->invoiceId) && ($exRec = $mvc->fetchNotRejected('invoiceId', $rec->invoiceId, $rec->id))) {
            core_Statuses::newStatus('|Не може да се възстанови, защото към документа има друга декларация|*: #' . $mvc->getHandle($exRec->id) . '!', 'error');

            return false;
        }
    }


    /**
     * След запис - MRN се пренася във фактурата-източник
     */
    protected static function on_AfterSave($mvc, &$id, $rec, $saveFields = null)
    {
        $mvc->syncSourceMrn($rec->id);

        // При смяна на курса сумите във валутата остават същите, а сметнатата митническа стойност се смята наново
        $oldRate = $rec->_oldRate ?? null;
        unset($rec->_oldRate);
        if (!empty($oldRate) && $oldRate != self::getAmountRate($rec)) {
            $Detail = cls::get($mvc->mainDetail);
            $amountFields = arr::make($Detail->amountFields);
            $dQuery = $Detail->getQuery();
            $dQuery->where(array("#{$Detail->masterKey} = [#1#]", $rec->id));
            while ($dRec = $dQuery->fetch()) {
                $isCalculated = isset($dRec->customsValue) && $dRec->customsValue == $Detail->calcCustomsValue($dRec);
                $isStatisticalSame = isset($dRec->statisticalValue) && $dRec->statisticalValue == ($dRec->customsValue ?? null);
                foreach (arr::make($Detail->currencyAmountFields) as $fld) {
                    if (isset($dRec->{$fld})) {
                        $dRec->{$fld} = $dRec->{$fld} / $oldRate * self::getAmountRate($rec);
                    }
                }
                if ($isCalculated) {
                    $dRec->customsValue = $Detail->calcCustomsValue($dRec);
                    if ($isStatisticalSame) {
                        $dRec->statisticalValue = $dRec->customsValue;
                    }
                }
                $Detail->recalcAmounts($dRec);
                $Detail->save_($dRec, implode(',', $amountFields));
            }
            $mvc->updateMaster($rec->id);
        }
    }


    /**
     * Преди оттегляне - първо се оттегля приключването
     */
    protected static function on_BeforeReject($mvc, &$res, $id)
    {
        if (!$mvc->checkClosingDocBeforeReject($mvc->fetchRec($id))) {

            return false;
        }
    }


    /**
     * След оттегляне - MRN се изчиства от фактурата
     */
    protected static function on_AfterReject($mvc, &$res, $id)
    {
        $mvc->syncSourceMrn($id);
    }


    /**
     * След възстановяване - MRN отново е във фактурата
     */
    protected static function on_AfterRestore($mvc, &$res, $id)
    {
        $mvc->syncSourceMrn($id);
    }


    /**
     * Записва MRN на декларацията във фактурата-източник, а при оттеглена - го изчиства
     *
     * @param int|stdClass $id - декларация
     * @return void
     */
    protected function syncSourceMrn($id)
    {
        $rec = $this->fetchRec($id);
        $this->setSourceMrn($rec->invoiceId ?? null, ($rec->state == 'rejected') ? null : $rec->mrn);
    }


    /**
     * Записва MRN във фактурата
     *
     * @param int|null $invoiceId
     * @param string|null $mrn - null за изчистване
     * @return void
     */
    protected function setSourceMrn($invoiceId, $mrn)
    {
        $Source = $this->getSource($invoiceId);
        if (!$Source) {

            return;
        }

        $SourceMvc = $Source->getInstance();
        if (!isset($SourceMvc->fields['customsDeclarationMrn'])) {

            return;
        }

        $sourceRec = $Source->fetch('id,customsDeclarationMrn,containerId');

        // Фактурата показва декларацията и без MRN
        doc_DocumentCache::cacheInvalidation($sourceRec->containerId);
        if (($sourceRec->customsDeclarationMrn ?? null) == $mrn) {

            return;
        }

        $sourceRec->customsDeclarationMrn = $mrn;
        $SourceMvc->save_($sourceRec, 'customsDeclarationMrn');
        plg_Search::forceUpdateKeywords($SourceMvc, $sourceRec->id, true);
    }


    /**
     * Изпълнява се след създаване на нов запис - прехвърля редовете от фактурата
     */
    protected static function on_AfterCreate($mvc, $rec)
    {
        $mvc->importFromSource($rec);
    }


    /**
     * Заменя редовете с тези от фактурата-източник
     *
     * @param stdClass $rec - запис на декларацията
     * @return void
     */
    public function importFromSource($rec)
    {
        $Source = $this->getSource($rec->invoiceId ?? null);
        if (!$Source) {

            return;
        }

        $Detail = cls::get($this->mainDetail);
        $Detail->delete(array("#{$Detail->masterKey} = [#1#]", $rec->id));
        $goods = $Source->getCustomsDeclarationGoods($Source->that);
        $servicesAmount = 0;
        if (countR($goods)) {
            // Като стоките - по курса на митницата, а без него - по курса на фактурата
            $services = $Source->getCustomsDeclarationServicesAmount($Source->that);
            $servicesAmount = !empty($rec->rate) ? round($services->invoiceAmount * $rec->rate, 2) : $services->baseAmount;
        }
        $additions = self::allocateServicesAmount($goods, $servicesAmount);

        $products = array();
        if (countR($goods)) {
            $pQuery = cat_Products::getQuery();
            $pQuery->in('id', array_column($goods, 'productId'));
            $pQuery->show('id,name,code,isPublic,nameEn,state,measureId');
            $products = $pQuery->fetchAll();
        }

        foreach ($goods as $i => $goodsRec) {
            $pRec = $products[$goodsRec->productId];

            // Фактурната стойност в основна валута - по курса на митницата (или на фактурата)
            $baseAmount = !empty($rec->rate) ? $goodsRec->invoiceAmount * $rec->rate : ($goodsRec->baseAmount ?? 0);
            $dRec = (object) array(
                $Detail->masterKey => $rec->id,
                'productId' => $goodsRec->productId,
                'description' => $Detail::getDefaultDescription($pRec),
                'quantity' => $goodsRec->quantity,
                'measureId' => $pRec->measureId,
                'invoiceAmount' => $baseAmount,
                'additions' => $additions[$i] ?? null,
            );
            $dRec->customsValue = $Detail->calcCustomsValue($dRec);
            $Detail->prepareImportedRec($dRec, $rec);
            $Detail->save($dRec);
        }

        if (countR($additions)) {
            $amountVerbal = core_Type::getByName('double(decimals=2)')->toVerbal($servicesAmount) . ' ' . acc_Periods::getBaseCurrencyCode($rec->valior);
            core_Statuses::newStatus('|Стойността на услугите от фактурата е разпределена пропорционално в "Добавки" на редовете|*: ' . $amountVerbal);
        }
        $this->updateMaster($rec->id);
    }


    /**
     * Разпределя стойността на услугите в добавките на редовете, пропорционално на фактурната им стойност
     *
     * @param array $goods - стоките (@see deals_CustomsDeclarationSourceIntf::getCustomsDeclarationGoods)
     * @param float $amount - стойността на услугите
     * @return array - добавката по индекса на реда
     */
    protected static function allocateServicesAmount($goods, $amount)
    {
        $res = array();
        if (!countR($goods) || empty($amount)) {

            return $res;
        }

        $lastIndex = max(array_keys($goods));
        $total = array_sum(array_column($goods, 'invoiceAmount'));

        // При нулева фактурна стойност всичко отива на последния ред
        if (!empty($total)) {
            $allocated = 0;
            foreach ($goods as $i => $goodsRec) {
                if ($i == $lastIndex) {
                    break;
                }
                $res[$i] = round($amount * ($goodsRec->invoiceAmount ?? 0) / $total, 2);
                $allocated += $res[$i];
            }
            $res[$lastIndex] = round($amount - $allocated, 2);
        } else {
            $res[$lastIndex] = $amount;
        }

        return $res;
    }


    /**
     * След активиране фирмата от папката влиза в групата, а текущите стойности на редовете се записват
     */
    public static function on_AfterActivation($mvc, &$rec)
    {
        $rec = $mvc->fetchRec($rec);
        if (!empty($rec->contragentId)) {
            crm_Companies::forceGroup($rec->contragentId, 'customsAndAgents');
        }
        $Detail = cls::get($mvc->mainDetail);

        // Контираните вече са записани преди журнала (@see on_BeforeSaveJournalTransaction)
        if (!isset($rec->_postingDetailRecs)) {
            if (!$mvc->saveLiveValues($rec, $mvc->getDetailRecs($rec, true))) {
                $mvc->logErr('Текущите стойности на редовете не са записани при активирането', $rec->id);
            }
        }

        // Теглата на редовете се записват, а сумата им - в мастъра (@see store_plg_TransportDataDetail)
        $transInfo = $Detail->getTransportInfo($rec->id, true);
        $rec->weight = $transInfo->weight;
        $rec->netWeight = $transInfo->netWeight;
        $mvc->save_($rec, 'weight,netWeight');
    }


    /**
     * Обновява сумите в мастъра от редовете
     *
     * @param int $id - ид на декларацията
     * @return int
     */
    public function updateMaster_($id)
    {
        $rec = $this->fetchRec($id);
        $Detail = cls::get($this->mainDetail);
        $fields = arr::make($this->totalFields, true);
        $dQuery = $Detail->getQuery();
        $dQuery->where(array("#{$Detail->masterKey} = [#1#]", $rec->id));
        foreach ($this->calcTotals($dQuery->fetchAll()) as $fld => $value) {
            $rec->{$fld} = $value;
        }
        $rec->amountDeal = round($this->calcAmountDeal($rec), 2);
        $fields[] = 'amountDeal';

        return $this->save($rec, implode(',', $fields));
    }


    /**
     * Дължимото по декларацията към фирмата от папката
     *
     * @param stdClass $rec
     * @return float
     */
    protected function calcAmountDeal($rec)
    {
        return 0;
    }


    /**
     * Сметката за разчетите по декларацията
     *
     * @param stdClass $rec
     * @return string|null
     */
    public function getDealAccountSysId($rec)
    {
        return null;
    }


    /**
     * Имплементация на @link bgerp_DealIntf::getDealInfo()
     *
     * @param int|object $id
     * @param bgerp_iface_DealAggregator $result
     */
    public function pushDealInfo($id, &$result)
    {
        $rec = $this->fetchRec($id);
        $operations = $this->getPaymentOperations($rec);
        $result->set('allowedPaymentOperations', $operations);
        $result->set('allowedShipmentOperations', $this->getShipmentOperations($rec));
        $result->set('involvedContragents', array((object) array('classId' => $rec->contragentClassId, 'id' => $rec->contragentId)));

        $paid = $blAmount = 0;
        $accSysId = $this->getDealAccountSysId($rec);
        if (isset($accSysId)) {
            $entries = acc_Journal::getEntries(array($this->className, $rec->id));
            $paid = acc_Balances::getBlAmounts($entries, $accSysId, null, '501,503,482,481', array(), array(), $rec->valior)->amount;
            $blAmount = acc_Balances::getBlAmounts($entries, $accSysId, null, null, array(), array(), $rec->valior)->amount;
        }

        $result->set('amount', $rec->amountDeal ?? 0);
        $result->set('amountPaid', round($paid, 2));
        $result->set('blAmount', round($blAmount, 4));
        $result->set('expectedPayment', max(0, round(($rec->amountDeal ?? 0) - ($rec->amountAgent ?? 0) - $paid, 2)));
        $result->set('agreedValior', $rec->valior ?? $rec->createdOn);
        $result->set('currency', $rec->currencyId);
        $result->set('rate', 1);
        $result->set('contoActions', false);
        $result->setIfNot('vatType', $rec->chargeVat ?? 'no');

        // Предлага се плащане към контрагента, а не връщане
        foreach ($operations as $sysId => $operation) {
            if ($operation['credit'] == '501') {
                $result->setIfNot('defaultCaseOperation', $sysId);
            } elseif ($operation['credit'] == '503') {
                $result->setIfNot('defaultBankOperation', $sysId);
            }
        }
    }


    /**
     * Позволените платежни операции - тези по сметката на разчетите
     *
     * @param int|stdClass $id
     * @return array
     */
    public function getPaymentOperations($id)
    {
        $accSysId = $this->getDealAccountSysId($this->fetchRec($id));

        return array_filter($this->allowedPaymentOperations, function ($operation) use ($accSysId) {
            return $operation['debit'] == $accSysId || $operation['credit'] == $accSysId;
        });
    }


    /**
     * В нишката не се създават складови документи
     *
     * @param int|stdClass $id
     * @return array
     */
    public function getShipmentOperations($id)
    {
        return array();
    }


    /**
     * След промяна в журнала се обновяват платеното и салдото
     */
    public static function on_AfterJournalItemAffect($mvc, $rec, $item)
    {
        $info = $mvc->getAggregateDealInfo($rec->id);
        $rec = $mvc->fetch($rec->id, '*', false);
        $rec->amountPaid = $info->get('amountPaid');
        $rec->amountBl = round($info->get('blAmount'), 2);
        $mvc->save($rec, 'amountPaid,amountBl');
        doc_DocumentCache::cacheInvalidation($rec->containerId);
    }


    /**
     * Перо в номенклатурите, съответстващо на декларацията (@see acc_RegisterIntf)
     */
    public static function getItemRec($objectId)
    {
        $self = cls::get(get_called_class());
        $rec = $self->fetch($objectId);
        if (!$rec) {

            return null;
        }

        return (object) array(
            'num' => $objectId . ' ' . mb_strtolower($self->abbr),
            'title' => static::getRecTitle($rec, false),
            'features' => array('Контрагент' => cls::get($rec->contragentClassId)->getTitleById($rec->contragentId, false)),
        );
    }


    /**
     * @see acc_RegisterIntf::itemInUse()
     */
    public static function itemInUse($objectId)
    {
    }


    /**
     * Връща разбираемо за човека заглавие, отговарящо на записа
     */
    public static function getRecTitle($rec, $escaped = true)
    {
        $me = cls::get(get_called_class());
        $rec = $me->fetchRec($rec);
        $parts = array($me->getHandle($rec->id), str::limitLen($rec->partnerName ?? '', 16), $rec->mrn ?? null);
        $title = implode('/', array_filter($parts));

        return $escaped ? type_Varchar::escape($title) : $title;
    }


    /**
     * Отваря създаването на декларация към фактурата в папката на избраната митница
     */
    public function act_CreateFromInvoice()
    {
        $this->requireRightFor('add');
        expect($invoiceId = Request::get('invoiceId', 'int'));
        $this->requireRightFor('add', (object) array('invoiceId' => $invoiceId));
        $Source = $this->getSource($invoiceId);
        $Source->getInstance()->requireRightFor('single', $Source->that);

        $retUrl = $Source->getSingleUrlArray();
        $companyId = self::getCustomsCompanyId();
        if (empty($companyId)) {

            return new Redirect($retUrl, '|Не е избрана митница в настройките на пакет|* "crm"!', 'error');
        }

        $params = self::getAddParams($companyId, $invoiceId);
        $this->requireRightFor('add', (object) array('folderId' => $params['folderId'], 'invoiceId' => $invoiceId));

        return new Redirect(array($this, 'add') + $params + array('ret_url' => $retUrl));
    }


    /**
     * Свързва декларацията с фактура на контрагента, без да пипа редовете
     */
    public function act_LinkInvoice()
    {
        $this->requireRightFor('linkinvoice');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('linkinvoice', $rec);

        $retUrl = array($this, 'single', $id);
        // Редовете не се наливат наново, затова валутата трябва да е същата
        $params = arr::make($this->invoiceFilter) + array('currencyId' => $rec->invoiceCurrencyId, 'contragentClassId' => core_Classes::getId($rec->partnerClassId), 'contragentId' => $rec->partnerId);
        $options = cls::get($this->invoiceClass)->getSelectArr($params);
        if (!countR($options)) {

            return new Redirect($retUrl, 'Няма контирани фактури на доставчика в същата валута и без митническа декларация|*!', 'error');
        }

        $form = cls::get('core_Form');
        $form->title = 'Избор на фактура към|* ' . $this->getFormTitleLink($id);
        $form->FLD('invoiceId', 'int', 'caption=Фактура,mandatory');
        $form->setOptions('invoiceId', array('' => '') + $options);
        $form->input();
        if ($form->isSubmitted()) {
            expect(isset($options[$form->rec->invoiceId]));
            $oldInvoiceId = $rec->invoiceId;
            $rec->invoiceId = $form->rec->invoiceId;
            $this->setInvoiceData($rec);

            // Връзката се записва само ако декларацията може да се реконтира с нея
            $isPosted = $rec->state == 'active' && acc_Journal::fetchByDoc($this, $rec->id);
            if ($isPosted && ($error = $this->getRecontoError($rec))) {

                return new Redirect($retUrl, $error, 'error');
            }

            $this->save($rec, 'invoiceId,invoiceAmount');
            $this->setSourceMrn($oldInvoiceId, null);
            $this->logWrite('Свързване с фактура', $id);
            if ($isPosted) {
                acc_Journal::reconto($rec->containerId);
            }

            return new Redirect($retUrl, 'Декларацията е свързана с фактурата|*!');
        }

        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon = img/16/disk.png,title=Свързване с фактурата');
        $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon = img/16/close-red.png,title=Прекратяване на действията');
        $tpl = $form->renderHtml();

        return $this->renderWrapping($tpl);
    }


    /**
     * Защо контираната декларация не може да се реконтира с избраната фактура
     *
     * @param stdClass $rec - записът с новата фактура, още незаписан
     * @return string|null
     */
    protected function getRecontoError($rec)
    {
        if (acc_Periods::isClosed($rec->valior)) {

            return 'Декларацията не може да се реконтира, защото периодът е затворен|*!';
        }

        $firstDoc = doc_Threads::getFirstDocument($this->getSource($rec->invoiceId)->fetchField('threadId'));
        if ($firstDoc->fetchField('state') != 'active') {

            return 'Декларацията не може да се реконтира, защото сделката на фактурата не е активна|*!';
        }

        return $this->getTransactionError($rec);
    }


    /**
     * Защо контировката на записа не е валидна
     *
     * @param stdClass $rec
     * @return string|null
     */
    protected function getTransactionError($rec)
    {
        // Същата проверка като при реконтирането, но преди да е изтрита старата контировка
        Mode::push('saveTransaction', true);
        Mode::push('recontoTransaction', true);
        try {
            $this->getValidatedTransaction($rec);
        } catch (acc_journal_Exception $e) {

            return "|Декларацията не може да се реконтира|*: |{$e->getMessage()}|*!";
        } finally {
            Mode::pop('recontoTransaction');
            Mode::pop('saveTransaction');
        }

        return null;
    }


    /**
     * След подготовка на тулбара на единичен изглед
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $rec = $data->rec;
        if ($mvc->haveRightFor('linkinvoice', $rec)) {
            $data->toolbar->addBtn('Фактура', array($mvc, 'linkInvoice', $rec->id), 'ef_icon=img/16/invoice.png,title=Избор на фактура на доставчика');
        }
        if ($rec->state != 'active') {

            return;
        }

        $buttons = array(
            'cash_Rko' => array('РКО', 'ef_icon=img/16/money_delete.png,title=Създаване на нов разходен касов ордер'),
            'bank_SpendingDocuments' => array('РБД', 'ef_icon=img/16/bank_rem.png,title=Създаване на нов разходен банков документ'),
            'cash_Pko' => array('ПКО', 'ef_icon=img/16/money_add.png,title=Създаване на нов приходен касов ордер,row=2'),
            'bank_IncomeDocuments' => array('ПБД', 'ef_icon=img/16/bank_add.png,title=Създаване на нов приходен банков документ,row=2'),
        );
        if (isset($mvc->closeDealDoc)) {
            $buttons[$mvc->closeDealDoc] = array('Приключване', 'ef_icon=img/16/closeDeal.png,title=Приключване на митническата декларация');
        }
        foreach ($buttons as $class => $button) {
            if ($class::haveRightFor('add', (object) array('threadId' => $rec->threadId))) {
                $data->toolbar->addBtn($button[0], array($class, 'add', 'originId' => $rec->containerId, 'ret_url' => true), $button[1]);
            }
        }
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        // Фактурната стойност се показва във валутата
        if (isset($rec->invoiceAmount)) {
            $row->invoiceAmount = $mvc->getFieldType('invoiceAmount')->toVerbal($rec->invoiceAmount / self::getAmountRate($rec));
        }

        if (isset($fields['-list'])) {
            $row->title = $mvc->getLink($rec->id);

            // Сумите в списъка са в основна валута, както в митническата декларация
            $totals = $mvc->getDisplayTotals($rec);
            foreach (arr::make($mvc->totalFields) as $fld) {
                if (isset($totals[$fld])) {
                    $row->{$fld} = ht::styleNumber($mvc->getFieldType($fld)->toVerbal($totals[$fld]), $totals[$fld]);
                }
            }

            // Без плащания платеното е 0 в сиво
            $amountPaid = round($rec->amountPaid ?? 0, 2);
            $row->amountPaid = ht::styleNumber($mvc->getFieldType('amountPaid')->toVerbal($amountPaid), $amountPaid);
        }

        if (isset($fields['-list']) || isset($fields['-single'])) {
            $row->invoiceId = !empty($rec->invoiceId) ? cls::get($mvc->invoiceClass)->getLink($rec->invoiceId, 0) : null;
            if (empty($rec->mrn)) {
                $row->mrn = ht::createHint("<span class='red'>" . tr('Липсва MRN') . '</span>', 'MRN не е въведен. Може да се допълни и след контиране', 'warning', false, array('aiHint' => 'MRN is missing'));
            }
        }

        if (isset($fields['-single'])) {
            $row->customsCompanyId = !empty($rec->customsCompanyId) ? crm_Companies::getHyperlink($rec->customsCompanyId, true) : null;
            $row->partnerId = !empty($rec->partnerId) ? cls::get($rec->partnerClassId)->getHyperlink($rec->partnerId, true) : null;
            if (isset($rec->rate)) {
                $row->rate = core_Type::getByName('double(smartRound)')->toVerbal($rec->rate);
            }

            // Сумите в мастъра - в основна валута, както в митническата декларация, с 0 ако няма въведени
            $currencyCode = acc_Periods::getBaseCurrencyCode($rec->valior);
            $totals = $mvc->getDisplayTotals($rec);
            foreach (arr::make($mvc->totalFields) as $fld) {
                $amount = $totals[$fld] ?? 0;
                $amountVerbal = ht::styleNumber($mvc->getFieldType($fld)->toVerbal($amount), $amount);
                $row->{$fld} = $amountVerbal;
                $row->{"{$fld}CurrencyId"} = $currencyCode;
            }
            if (isset($row->totalAmount)) {
                $row->totalAmountCurrencyId = $currencyCode;
            }
            $row->partnerCaption = tr($mvc->partnerCaption);

            // Сумите в статистиката
            $Double = $mvc->getFieldType('amountDeal');
            foreach (array('amountDeal' => null, 'amountPaid' => null, 'amountBl' => 'green') as $fld => $color) {
                $amount = round($rec->{$fld} ?? 0, 2);
                $row->{$fld} = ht::styleNumber($Double->toVerbal($amount), $amount, $color);
            }

            // Остатъкът към митницата - надплатеното не е за плащане
            $amountToPay = max(0, -1 * round($rec->amountBl ?? 0, 2));
            $row->amountToPay = ht::styleNumber($Double->toVerbal($amountToPay), $amountToPay);

            $row->currencyId = $currencyCode;

            // Цялата сума на фактурата с услугите и ДДС, във валутата ѝ
            $iRec = !empty($rec->invoiceId) ? cls::get($mvc->invoiceClass)->fetch($rec->invoiceId, 'dealValue,discountAmount,vatAmount,rate,currencyId') : null;
            if (is_object($iRec)) {
                $invoiceTotal = (($iRec->dealValue ?? 0) - ($iRec->discountAmount ?? 0) + ($iRec->vatAmount ?? 0)) / (!empty($iRec->rate) ? $iRec->rate : 1);
                $invoiceTotal = round($invoiceTotal, 2);
                if (!empty($invoiceTotal)) {
                    $row->invoiceTotal = ht::styleNumber($Double->toVerbal($invoiceTotal), $invoiceTotal);
                    $row->invoiceTotalCurrencyId = $iRec->currencyId;
                }
            }

            // Общите тегла - сумата от редовете, както в складовите документи
            // Плейсхолдърите са с други имена, защото колоните на детайла също са weight/netWeight
            $transInfo = cls::get($mvc->mainDetail)->getTransportInfo($rec->id);
            foreach (array('weight' => 'totalWeight', 'netWeight' => 'totalNetWeight') as $fld => $placeholder) {
                $value = $rec->{$fld} ?? $transInfo->{$fld};
                $row->{$placeholder} = isset($value) ? trans_plg_LinesPlugin::getTotalMeasureVerbal($fld, $mvc->getFieldType($fld), $value) : null;
            }

            $ownCompanyData = crm_Companies::fetchOwnCompany(null, $rec->valior);
            $row->MyCompany = $ownCompanyData->companyVerb;
            $row->MyVatNo = $ownCompanyData->vatNo;
            $row->MyEori = $ownCompanyData->eori;

            // Имената на 'Моята фирма' и контрагента са линкове, ако потребителят има права (@see deals_Helper::getDocumentHeaderInfo)
            if (!Mode::is('pdf') && !Mode::is('text', 'xhtml') && !Mode::is('text', 'plain')) {
                $row->MyCompany = ht::createLink($row->MyCompany, crm_Companies::getSingleUrlArray($ownCompanyData->companyId));
                if (!empty($rec->partnerId)) {
                    $row->partnerName = ht::createLink($row->partnerName ?? $mvc->getVerbal($rec, 'partnerName'), cls::get($rec->partnerClassId)->getSingleUrlArray($rec->partnerId));
                }
            }
        }
    }


    /**
     * Извиква се преди рендирането на 'опаковката'
     */
    public static function on_AfterRenderSingleLayout($mvc, &$tpl, &$data)
    {
        // Статистиката е на езика на интерфейса, а не на шаблона
        core_Lg::pop();
        $statisticTpl = getTplFromFile('deals/tpl/CustomsDeclarationStatisticLayout.shtml');
        $tpl->replace($statisticTpl, 'STATISTIC_BAR');
        core_Lg::push($data->rec->tplLang);
    }


    /**
     * Зареждане на шаблона за единичния изглед в doc_TplManager
     */
    public function loadSetupData()
    {
        $tplArr = array();
        $tplArr[] = array('name' => $this->singleTitle, 'content' => $this->singleLayoutFile, 'narrowContent' => $this->singleLayoutFileNarrow, 'lang' => 'bg');

        return doc_TplManager::addOnce($this, $tplArr);
    }


    /**
     * Интерфейсен метод на doc_DocumentInterface
     */
    public function getDocumentRow_($id)
    {
        $rec = $this->fetch($id);
        $row = new stdClass();

        $row->title = static::getRecTitle($rec);
        $row->authorId = $rec->createdBy;
        $row->author = $this->getVerbal($rec, 'createdBy');
        $row->recTitle = $row->title;
        $row->state = $rec->state;

        return $row;
    }
}
