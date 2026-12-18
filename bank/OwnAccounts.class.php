<?php


/**
 * Банкови сметки на фирмата
 *
 *
 * @category  bgerp
 * @package   bank
 *
 * @author    Milen Georgiev <milen@download.bg> и Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class bank_OwnAccounts extends core_Master
{
    /**
     * Да се създаде папка при създаване на нов запис
     */
    public $autoCreateFolder = 'instant';
    
    
    /**
     * Интерфейси, поддържани от този мениджър
     */
    public $interfaces = 'acc_RegisterIntf, bank_OwnAccRegIntf';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_RowTools2, bank_Wrapper, acc_plg_Registry,
                     plg_Sorting, bgerp_plg_FLB, plg_Current, doc_plg_Close, plg_LastUsedKeys, doc_FolderPlg, plg_Rejected, plg_State, plg_Modified';
    
    
    /**
     * Кои ключове да се тракват, кога за последно са използвани
     */
    public $lastUsedKeys = 'bankAccountId';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'title, bankAccountId, currency=Валута, type, blAmount=Сума';
    
    
    /**
     * Кой може да активира?
     */
    public $canActivate = 'ceo, bank';
    
    
    /**
     * Поле за избор на потребителите, които могат да активират обекта
     *
     * @see bgerp_plg_FLB
     */
    public $canActivateUserFld = 'operators';
    
    
    /**
     * Кой може да оттегля?
     */
    public $canReject = 'ceo, admin';


    /**
     * Кой може да пише
     */
    public $canClose = 'ceo, admin';


    /**
     * Кой може да възстановява?
     */
    public $canRestore = 'ceo, admin';
    
    
    /**
     * Кой може да пише?
     */
    public $canWrite = 'ceo, admin';
    
    
    /**
     * Кой може да редактира?
     */
    public $canEdit = 'ceo, admin, bankMaster';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'bank, ceo, bankAll';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo, bank, bankAll';
    
    
    /**
     * Заглавие
     */
    public $title = 'Банкови сметки на фирмата';
    
    
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Банкова сметка';
    
    
    /**
     * Кой  може да вижда счетоводните справки?
     */
    public $canAddacclimits = 'ceo, bankMaster, accMaster,accLimits';
    
    
    /**
     * Хипервръзка на даденото поле и поставяне на икона за индивидуален изглед пред него
     */
    public $rowToolsSingleField = 'title';
    
    
    /**
     * Всички записи на този мениджър автоматично стават пера в номенклатурата със системно име $autoList
     */
    public $autoList = 'bankAcc';
    
    
    /**
     * Файл с шаблон за единичен изглед
     */
    public $singleLayoutFile = 'bank/tpl/SingleLayoutOwnAccount.shtml';
    
    
    /**
     * Икона за единичен изглед
     */
    public $singleIcon = 'img/16/own-bank.png';
    
    
    /**
     * Детайли на този мастър обект
     *
     * @var string|array
     */
    public $details = 'AccReports=acc_ReportDetails';
    
    
    /**
     * Кой  може да вижда счетоводните справки?
     */
    public $canReports = 'ceo,bank,acc,bankAll';


    /**
     * Кой  може да занулява останалите левови салда?
     */
    public $canConvertbgnquantitytoeuro = 'ceo,accMaster,bankMaster';


    /**
     * По кои сметки ще се правят справки
     */
    public $balanceRefAccounts = '503';
    
    
    /**
     * По кой интерфейс ще се групират сметките
     */
    public $balanceRefGroupBy = 'bank_OwnAccRegIntf';
    
    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('bankAccountId', 'key(mvc=bank_Accounts,select=iban)', 'caption=Сметка,input=none');
        $this->FLD('type', 'enum(current=Разплащателна,
                                 deposit=Депозитна,
                                 loan=Кредитна,
                                 personal=Персонална,
                                 capital=Набирателна)', 'caption=Тип,mandatory');
        $this->FLD('title', 'varchar(128)', 'caption=Наименование');
        $this->FLD('countries', 'keylist(mvc=drdata_Countries,select=commonNameBg)', 'caption=Държави, title=Използване по подразбиране за фирми от съответните държави');
        $this->FLD('comment', 'richtext(bucket=Notes,rows=6)', 'caption=Бележки');
        $this->FLD('operators', 'userList(roles=bank|ceo,showClosedUsers=no)', 'caption=Контиране на документи->Потребители');
        $this->FLD('autoShare', 'enum(yes=Да,no=Не)', 'caption=Споделяне на сделките с другите отговорници->Избор,notNull,default=yes,maxRadio=2');
        $this->FLD('bankAddressCountries', 'enum(none=Никъде,nonEu=Извън ЕС,foreign=Всички чужди държави,all=Всички)', 'caption=Показване на адреса на банката->При контрагенти,notNull,default=none,maxRadio=2');
        $this->FLD('bankAddressDocs', 'set(sales_Quotations=Изходяща оферта,sales_Sales=Договор за продажба,sales_Proformas=Проформа,sales_Invoices=Фактура)', 'caption=Показване на адреса на банката->В документи');
        
        $this->setDbUnique('title');
    }


    /**
     * Връща дефолтната bankAccountId за съответна фирма
     *
     * @param $countryId
     * @param $checkNull
     * @param $ownCompanyId
     * @return false
     */
    public static function getDefaultIdForCountry($countryId, $checkNull = true, $ownCompanyId = null)
    {
        $query = self::getQuery();
        $query->limit(1);
        $query->likeKeylist('countries', $countryId);
        $query->where("#state != 'rejected' AND #state != 'closed'");

        // Ако има многофирменост да се ограничава само до сметката на избраната фирма
        if (core_Packs::isInstalled('holding') && isset($ownCompanyId)) {
            $ownCompanyRec = holding_Companies::getRec($ownCompanyId);
            if(is_object($ownCompanyRec)){
                $ownAccounts = keylist::toArray($ownCompanyRec->ownAccounts);
                if(countR($ownAccounts)){
                    $query->in("id", $ownAccounts);
                } else {
                    $query->where("1=2");
                }
            } else {
                $otherCompanyAccountIds = holding_Companies::getSelectedOptions('ownAccounts');
                if(countR($otherCompanyAccountIds)){
                    $query->notIn('id', $otherCompanyAccountIds);
                }
            }
        }

        if ($checkNull) {
            $query->orWhere('#countries IS NULL');
            $query->orderBy('countries', 'DESC');
        }
        
        $query->show('bankAccountId');
        $query->orderBy('modifiedOn', 'DESC');
        
        if ($rec = $query->fetch()) {
            
            return $rec->bankAccountId;
        }
        
        return false;
    }
    
    
    /**
     * Извиква се след конвертирането на реда ($rec) към вербални стойности ($row)
     */
    protected static function on_AfterRecToVerbal(&$mvc, &$row, &$rec, $fields = array())
    {
        $stateClass = ($rec->state == 'rejected') ? ' state-rejected' : (($rec->state == 'closed' ? ' state-closed': ' state-active'));
        $row->STATE_CLASS = ($row->STATE_CLASS ?? '') . $stateClass;
        if($mvc->getCurrent('id', false) != $rec->id){
            $row->ROW_ATTR['class'] = $stateClass;
        }

        $row->bankAccountId = ht::createLink($row->bankAccountId, array('bank_Accounts', 'single', $rec->bankAccountId));
        
        if (isset($fields['-list'])) {
            if (bgerp_plg_FLB::canUse($mvc, $rec)) {
                $bankItem = acc_Items::fetchItem($mvc->getClassId(), $rec->id);
                $rec->blAmount = 0;
                
                // Намираме всички записи от текущия баланс за това перо
                if ($balRec = acc_Balances::getLastBalance()) {
                    $bQuery = acc_BalanceDetails::getQuery();
                    acc_BalanceDetails::filterQuery($bQuery, $balRec->id, $mvc->balanceRefAccounts, null, $bankItem->id);
                    
                    // Събираме ги да намерим крайното салдо на перото
                    while ($bRec = $bQuery->fetch()) {
                        $rec->blAmount += $bRec->blAmount;
                    }
                }
                
                // Обръщаме го в четим за хората вид
                $row->blAmount = ht::styleNumber(core_Type::getByName('double(decimals=2)')->toVerbal($rec->blAmount), $rec->blAmount);
            }
        }
        
        if ($rec->bankAccountId) {
            $accountRec = bank_Accounts::fetch($rec->bankAccountId);
            $row->currency = bank_Accounts::getDisplayCurrency($accountRec->currencyId);
            $ownAccounts = bank_OwnAccounts::getOwnAccountInfo($rec->id);

            $row->bank = bank_Accounts::getVerbal($ownAccounts, 'bank');
            $row->bankAddress = bank_Accounts::getVerbal($ownAccounts, 'bankAddress');
            if (empty($rec->bankAddressDocs)) {
                unset($row->bankAddressCountries);
            }
            $row->bic = bank_Accounts::getVerbal($ownAccounts, 'bic');
            $row->conditionSaleBg = bank_Accounts::getVerbal($ownAccounts, 'conditionSaleBg');
            $row->conditionSaleEn = bank_Accounts::getVerbal($ownAccounts, 'conditionSaleEn');
        }
    }


    /**
     * Ако няма записи не вади таблицата
     */
    protected static function on_BeforeRenderListTable($mvc, &$res, $data)
    {
        $data->listTableMvc->FLD('blAmount', 'int');
    }


    /**
     * Извиква се след подготовката на колоните ($data->listFields)
     */
    protected static function on_AfterPrepareListFields($mvc, $data)
    {
        $data->listFields['blAmount'] .= '|*, ' . acc_Periods::getBaseCurrencyCode();
    }
    
    
    /**
     * След рендиране на лист таблицата
     */
    protected static function on_AfterRenderListTable($mvc, &$tpl, &$data)
    {
        if (!countR($data->rows)) {
            
            return;
        }
        
        $total = 0;
        $haveAmount = false;

        // blAmount се попълва в on_AfterRecToVerbal само за перата, до които
        // потребителят има достъп през bgerp_plg_FLB - за останалите го няма
        foreach ($data->recs as $rec) {
            if (!isset($rec->blAmount)) {
                continue;
            }

            $total += $rec->blAmount;
            $haveAmount = true;
        }

        // Няма нито едно салдо за сумиране - редът "Общо" би показал подвеждаща нула
        if (!$haveAmount) {

            return;
        }

        $isNegative = ($total < 0);

        $Double = cls::get('type_Double');
        $Double->params['decimals'] = 2;
        $total = $Double->toVerbal($total);

        if ($isNegative) {
            $total = "<span style='color:red'>{$total}</span>";
        }

        $currencyId = acc_Periods::getBaseCurrencyCode();
        $state = (Request::get('Rejected', 'int')) ? 'rejected' : 'closed';
        $colspan = countR($data->listFields) - 1;
        $lastRow = new ET("<tr style='text-align:right' class='state-{$state}'><td colspan='{$colspan}'>[#caption#]:&nbsp;<span class='cCode'>{$currencyId}</span>&nbsp;<b>[#total#]</b></td><td>&nbsp;</td></tr>");
        $lastRow->replace(tr('Общо'), 'caption');
        $lastRow->replace($total, 'total');
        
        $tpl->append($lastRow, 'ROW_AFTER');
    }
    
    
    /**
     * Обработка по формата
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $data
     */
    protected static function on_AfterPrepareEditForm($mvc, &$res, $data)
    {
        $form = &$data->form;
        $form->FNC('iban', 'iban_Type(64)', 'caption=IBAN / №,mandatory,before=type,refreshForm,removeAndRefreshForm=bic|bank|bankAddress,input');
        $form->FNC('currencyId', 'key(mvc=currency_Currencies, select=code,allowEmpty)', 'caption=Валута,mandatory,after=iban,input');
        $form->FNC('bic', 'varchar(12)', 'caption=BIC,after=currencyId,input');
        $form->FNC('bank', 'varchar(64)', 'caption=Банка,after=bic,input');
        $form->FNC('bankAddress', 'varchar(255)', 'caption=Адрес,after=bank,input');
        $form->setField('bankAddressCountries', 'mustOrder,after=bankAddress');
        $form->setField('bankAddressDocs', 'mustOrder,after=bankAddressCountries');
        $form->FNC('conditionSaleBg', 'richtext(rows=2)', 'caption=Допълнителни условия към Продажба->BG,autohide,input,after=comment');
        $form->FNC('conditionSaleEn', 'richtext(rows=2)', 'caption=Допълнителни условия към Продажба->EN,autohide,input,after=conditionSaleBg');
        $form->FNC('fromOurCompany', 'int', 'input=hidden');
        if (Request::get('fromOurCompany', 'int')) {
            $form->rec->fromOurCompany = true;
        }
        
        // При редакция се допълват полетата с тези от сметката
        if ($form->rec->id ?? null) {
            if (isset($form->rec->bankAccountId)) {
                $ibanRec = bank_Accounts::fetch($form->rec->bankAccountId);
                $form->setDefault('iban', $ibanRec->iban);
                $form->setDefault('bank', $ibanRec->bank);
                $form->setDefault('bic', $ibanRec->bic);
                $form->setDefault('bankAddress', $ibanRec->bankAddress ?? null);
                $form->setDefault('currencyId', $ibanRec->currencyId);
                $form->setDefault('conditionSaleBg', $ibanRec->conditionSaleBg);
                $form->setDefault('conditionSaleEn', $ibanRec->conditionSaleEn);
            }
        }
    }
    
    
    /**
     * Пренасочва URL за връщане след запис към сингъл изгледа
     */
    protected static function on_AfterPrepareRetUrl($mvc, $res, $data)
    {
        // Ако има форма, и тя е събмитната и действието е 'запис'
        if ($data->form && $data->form->isSubmitted() && $data->form->cmd == 'save') {
            if (isset($data->form->rec->fromOurCompany)) {
                $ourCompany = crm_Companies::fetchOurCompany();
                $data->retUrl = toUrl(array('crm_Companies', 'single', $ourCompany->id, 'Tab' => 'ContragentBankAccounts'));
            }
        }
    }
    
    
    /**
     * Проверка дали може да се добавя банкова сметка в ownAccounts(Ако броя
     * на собствените сметки отговаря на броя на сметките на Моята компания в
     * bank_Accounts то не можем да добавяме нова сметка от този мениджър
     *
     * @return bool TRUE/FALSE - можем ли да добавяме нова сметка
     */
    public function canAddOwnAccount()
    {
        $ourCompany = crm_Companies::fetchOurCompany();
        
        $accountsQuery = bank_Accounts::getQuery();
        $accountsQuery->where("#contragentId = {$ourCompany->id}");
        $accountsQuery->where("#contragentCls = {$ourCompany->classId}");
        $accountsNumber = $accountsQuery->count();
        $ownAccountsQuery = $this->getQuery();
        $ownAccountsNumber = $ownAccountsQuery->count();
        
        if ($ownAccountsNumber == $accountsNumber) {
            
            return false;
        }
        
        return true;
    }
    
    
    /**
     * Дали адресът на банката да излиза в документа според настройките на нашата сметка
     *
     * @param int      $id        - ид на нашата сметка
     * @param core_Mvc $mvc       - мениджър на документа
     * @param stdClass $rec       - запис на документа
     * @param int|null $countryId - държава на контрагента
     *
     * @return bool
     */
    public static function showBankAddressIn($id, $mvc, $rec, $countryId)
    {
        if (empty($id)) return false;

        $ownRec = static::fetch($id, 'bankAddressDocs,bankAddressCountries');
        if (!is_object($ownRec) || !type_Set::isIn($mvc->className, $ownRec->bankAddressDocs ?? '')) return false;

        $countries = $ownRec->bankAddressCountries ?? 'none';
        if ($countries == 'none') return false;
        if ($countries == 'all') return true;
        if (empty($countryId)) return false;

        if ($countries == 'foreign') {

            // При холдинг се сравнява с държавата на фирмата издател
            $ownCompanyField = $mvc->ownCompanyFieldName ?? null;
            $ownCompanyId = $ownCompanyField ? ($rec->{$ownCompanyField} ?? null) : null;
            $ourCountryId = crm_Companies::fetchOurCompany('*', $ownCompanyId)->country ?? null;

            return $countryId != $ourCountryId;
        }

        return !drdata_Countries::isEu($countryId);
    }


    /**
     * Адресът на банката за документа, ако според настройките на сметката трябва да излиза
     *
     * @param int           $id          - ид на нашата сметка
     * @param core_Mvc      $mvc         - мениджър на документа
     * @param stdClass      $rec         - запис на документа
     * @param int|null      $countryId   - държава на контрагента
     * @param string|null   $lang        - език на шаблона
     * @param stdClass|null $accountInfo - вече извлечената сметка от getOwnAccountInfo()
     *
     * @return string|null
     */
    public static function getBankAddressForDoc($id, $mvc, $rec, $countryId, $lang = null, $accountInfo = null)
    {
        if (!static::showBankAddressIn($id, $mvc, $rec, $countryId)) return null;

        $accountInfo = $accountInfo ?? static::getOwnAccountInfo($id);
        $address = $accountInfo->bankAddress ?? '';
        if ($address === '') return null;

        return core_Type::getByName('varchar')->toVerbal(($lang && $lang != 'bg') ? transliterate($address) : $address);
    }


    /**
     * Извличане на цялата информация за сметката която е активна
     *
     * @return stdClass $acc - записа отговарящ на текущата ни сметка
     */
    public static function getOwnAccountInfo($id = null)
    {
        if ($id) {
            $ownAcc = static::fetch($id);
        } else {
            $ownAcc = static::fetch(static::getCurrent());
        }
        expect($ownAcc);
        
        if (!$ownAcc) {
            
            return false;
        }
        
        $acc = bank_Accounts::fetch($ownAcc->bankAccountId);
        $acc->currencyCode = currency_Currencies::getCodeById($acc->currencyId);
        expect($acc, $ownAcc);
        
        if (!$acc->bank || !$acc->bic || empty($acc->bankAddress)) {
            $bankData = bglocal_Banks::getBankDataFromIban($acc->iban);
            if (!$acc->bank) {
                $acc->bank = $bankData->name ?? null;
            }
            if (!$acc->bic) {
                $acc->bic = $bankData->bic ?? null;
            }
            if (empty($acc->bankAddress)) {
                $acc->bankAddress = $bankData->address ?? null;
            }
        }
        
        return $acc;
    }
    
    
    /**
     * Изпълнява се след въвеждането на данните от формата
     */
    protected static function on_AfterInputEditForm($mvc, $form)
    {
        $rec = &$form->rec;
        
        if (!$form->gotErrors()) {
            if (isset($rec->iban)) {
                $accountRec = bank_Accounts::fetch(array("#iban = '[#1#]'", $rec->iban));

                if (!$accountRec) {
                    $bankData = bglocal_Banks::getBankDataFromIban($rec->iban);
                    $form->setDefault('bank', $bankData->name ?? null);
                    $form->setDefault('bic', $bankData->bic ?? null);
                    $form->setDefault('bankAddress', $bankData->address ?? null);
                } else {
                    $form->setDefault('bank', $accountRec->bank);
                    $form->setDefault('bic', $accountRec->bic);
                    $form->setDefault('bankAddress', $accountRec->bankAddress ?? null);
                    $form->setDefault('currencyId', $accountRec->currencyId);
                    $form->setDefault('conditionSaleBg', $accountRec->conditionSaleBg);
                    $form->setDefault('conditionSaleEn', $accountRec->conditionSaleEn);
                }
            }
        }
        
        if ($form->isSubmitted()) {
            $form->rec->_isSubmitted = true;

            // При редакция се проверява може ли да се смени валутата
            if(isset($rec->id)){
                $exRec = bank_OwnAccounts::fetch($rec->id, '*', false);
                $bankAccountRec = bank_Accounts::fetch($exRec->bankAccountId);

                if($rec->currencyId != $bankAccountRec->currencyId){
                    $cBalance = self::getBalanceTo($form->rec->id, $bankAccountRec->currencyId);
                    if(isset($cBalance->quantity)){
                        $form->setError('currencyId', 'Не може да бъде сменена валутата след като е имало вече салдо по нея|*!');
                    }
                }
            }

            if (empty($rec->bankAccountId)) {
                $accountRec = bank_Accounts::fetch(array("#iban = '[#1#]'", $rec->iban));
                
                // Проверка дали вече нямаме наша сметка с този IBAN
                if ($accountRec && self::fetchField("#bankAccountId = '{$accountRec->id}'")) {
                    $form->setError('iban', 'Вече има наша сметка с този|* IBAN');
                    
                    return;
                }
                
                // Проверка дали няма чужда сметка с този IBAN
                $ourCompany = crm_Companies::fetchOurCompany();
                if (!empty($accountRec)) {
                    if ($accountRec->contragentId != $ourCompany->id || $accountRec->contragentCls != $ourCompany->classId) {
                        $form->setError('iban', 'Подаденият IBAN принадлежи на сметка на друга фирма');
                        return;
                    }
                }
            } else {

                // Ако е редактиран IBAN проверява се дали новия не е вече добавен
                if(bank_Accounts::fetch(array("#iban = '[#1#]' AND #id != {$rec->bankAccountId}", $rec->iban))){
                    $form->setError('iban', 'Вече има наша сметка с този|* IBAN');
                    return;
                }
            }
            
            if (empty($rec->title)) {
                $rec->title = "{$rec->iban}, " . currency_Currencies::getCodeById($rec->currencyId);
            }
        }
    }
    
    
    /**
     * Извиква се преди запис в модела
     */
    protected static function on_BeforeSave(core_Mvc $mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        if (($rec->_isSubmitted ?? null) === true) {
            $rec->bankAccountId = self::syncWithAccount($rec->bankAccountId ?? null, $rec->iban ?? null, $rec->currencyId ?? null, $rec->bank ?? null, $rec->bic ?? null, $rec->bankAddress ?? null, $rec->conditionSaleBg ?? null, $rec->conditionSaleEn ?? null);
        }
    }


    /**
     * Синхронизиране на банкова сметка с наша сметка
     *
     * @param $id
     * @param $iban
     * @param $currencyId
     * @param $bank
     * @param $bic
     * @param $bankAddress
     * @param $commonConditionSaleBg
     * @param $commonConditionSaleEn
     * @return int
     */
    private static function syncWithAccount($id, $iban, $currencyId, $bank, $bic, $bankAddress, $commonConditionSaleBg, $commonConditionSaleEn)
    {
        $save = false;
        $bank = ($bank) ? $bank : null;
        $bic = ($bic) ? $bic : null;
        $bankAddress = ($bankAddress) ? $bankAddress : null;
        $ourCompany = crm_Companies::fetchOurCompany();
        $newRec = (object) array('id' => $id, 'iban' => $iban, 'currencyId' => $currencyId, 'bank' => $bank, 'bic' => $bic, 'bankAddress' => $bankAddress, 'contragentId' => $ourCompany->id, 'contragentCls' => $ourCompany->classId, 'conditionSaleBg' => $commonConditionSaleBg, 'conditionSaleEn' => $commonConditionSaleEn);
        if (isset($id)) {
            $exRec = bank_Accounts::fetch($id);
            if (!is_null($newRec->iban) || !is_null($newRec->currencyId) || !is_null($newRec->bank) || !is_null($newRec->bic) || !is_null($newRec->bankAddress)) {
                foreach (array('iban', 'currencyId', 'bank', 'bic', 'bankAddress', 'conditionSaleBg', 'conditionSaleEn') as $fld) {
                    if ($exRec->{$fld} != $newRec->{$fld}) {
                        $save = true;
                    }
                }
            }
        } else {
            $save = true;
        }
        
        $res = $id;
        if ($save) {
            $res = bank_Accounts::save($newRec);
        }
        
        return $res;
    }
    
    
    /*******************************************************************************************
     *
     * ИМПЛЕМЕНТАЦИЯ на интерфейса @see crm_ContragentAccRegIntf
     *
     ******************************************************************************************/
    
    
    /**
     * @see crm_ContragentAccRegIntf::getItemRec
     *
     * @param int $objectId
     */
    public static function getItemRec($objectId)
    {
        $result = null;
        
        if ($rec = static::fetch($objectId)) {
            $currencyId = bank_Accounts::fetchField($rec->bankAccountId, 'currencyId');
            $cCode = bank_Accounts::getDisplayCurrency($currencyId);

            $result = (object) array(
                'num' => $rec->id  . ' b',
                'title' => $cCode . ' - ' . $rec->title,
                'features' => 'foobar' // @todo!
            );
        }
        
        return $result;
    }
    
    
    /**
     * @see crm_ContragentAccRegIntf::itemInUse
     *
     * @param int $objectId
     */
    public static function itemInUse($objectId)
    {
        // @todo!
    }
    
    
    /**
     * Връща Валутата и IBAN-a на всички наши сметки разделени с "-"
     *
     * @param bool        $selectIban
     * @param string|null $currencyCode
     * @param mixed|null  $onlyIds
     * @param bool  $showCurrency
     *
     * @return array $accounts
     */
    public static function getOwnAccounts($selectIban = true, $currencyCode = null, $onlyIds = null, $showCurrency = true)
    {
        $Varchar = cls::get('type_Varchar');
        $accounts = array();
        $query = static::getQuery();
        $query->where("#state != 'rejected' AND #state != 'closed'");
        if (isset($onlyIds)) {
            $onlyIds = arr::make($onlyIds, true);
            $query->in('id', $onlyIds);
        }
        
        $cu = core_Users::getCurrent();
        
        while ($rec = $query->fetch()) {
            if (!bgerp_plg_FLB::canUse(__CLASS__, $rec, $cu, 'select')) {
                continue;
            }
            
            if (isset($rec->bankAccountId)) {
                $accountRec = bank_Accounts::fetch($rec->bankAccountId);
                $cCode = bank_Accounts::getDisplayCurrency($accountRec->currencyId);
                if (isset($currencyCode) && strtoupper($currencyCode) != $cCode) continue;

                $verbal = ($selectIban === true) ? $Varchar->toVerbal($accountRec->iban) : $rec->title;

                if($showCurrency){
                    $accounts[$rec->id] = "{$cCode} - {$verbal}";
                } else {
                    $accounts[$rec->id] = $verbal;
                }
            }
        }
        
        return $accounts;
    }
    
    
    /**
     * Сметката на папката, ако е на наша банкова сметка и потребителят може да я избира
     *
     * @param int|null $folderId
     * @param int|null $userId
     *
     * @return int|null
     */
    public static function getSelectableByFolder($folderId, $userId = null)
    {
        if (empty($folderId)) {
            
            return null;
        }
        
        $Cover = doc_Folders::getCover($folderId);
        if (!$Cover->isInstanceOf('bank_OwnAccounts') || !bgerp_plg_FLB::canUse('bank_OwnAccounts', $Cover->fetch(), $userId, 'select')) {
            
            return null;
        }
        
        return $Cover->that;
    }
    
    
    /**
     * Подготвя и осъществява търсене по банка, използва се
     * в банковите документи
     *
     * @param stdClass $data
     * @param array    $fields - масив от полета, в които ще се
     *                         търси по bankId
     */
    public static function prepareBankFilter(&$data, $fields = array())
    {
        $data->listFilter->FNC('own', 'key(mvc=bank_OwnAccounts,select=bankAccountId,allowEmpty)', 'caption=Сметка,placeholderType=all,silent');
        $data->listFilter->showFields = ($data->listFilter->showFields ?? '') . ',own';
        $data->listFilter->setDefault('own', static::getCurrent('id', false));
        $data->listFilter->input();
        
        if ($filter = $data->listFilter->rec) {
            if ($filter->own) {
                foreach ($fields as $i => $fld) {
                    $or = ($i === 0) ? false : true;
                    $data->query->where("#{$fld} = {$filter->own}", $or);
                }
            }
        }
    }


    /**
     * Преди затваряне/отваряне на записа
     */
    protected static function on_AfterChangeState(core_Mvc $mvc, &$rec, &$newState)
    {
        $bRec = bank_Accounts::fetch($rec->bankAccountId);
        if($newState == 'closed'){
            $bRec->exState = $bRec->state;
            $bRec->state = 'closed';
        } else {
            $bRec->state = $bRec->exState;
            $bRec->exState = 'closed';
        }
        bank_Accounts::save($bRec, 'state,exState');
    }


    /**
     * Коя е дефолтната валута на сметката към датата
     *
     * @param int|stdClass $id  - ид или запис на наша банкова сметка
     * @param string|null $date - към коя дата, null за сега
     * @param bool $returnCode  - дали да се върне кода или ид-то на валутата
     * @return string|int|null  - коя е валутата (ид или трибуквен код), null при липсваща сметка
     */
    public static function getDefaultCurrency($id, $date = null, $returnCode = false)
    {
        $date = $date ?? dt::today();
        $rec = self::fetchRec($id);
        if (!is_object($rec)) return null;

        $accCurrencyId = bank_Accounts::fetchField($rec->bankAccountId, 'currencyId');

        if($date >= acc_Setup::getEurozoneDate()){
            $bgnCurrencyId = currency_Currencies::getIdByCode('BGN');
            if($accCurrencyId == $bgnCurrencyId) return ($returnCode) ? 'EUR' : currency_Currencies::getIdByCode('EUR');
        }

        return ($returnCode) ? currency_Currencies::getCodeById($accCurrencyId) : $accCurrencyId;
    }


    /**
     * Разрешена ли е подадената валута към вальора, за тази наша банкова сметка
     *
     * @param stdClass|int $id       - ид или запис
     * @param string|null $date      - към коя дата, null за сега
     * @param string|int $currencyId - коя валута (ид или трибуквен код)
     * @param string|null $error     - ако не се допуска каква е грешката
     * @return bool                  - позволена ли е валутата или не
     */
    public static function canAcceptCurrency($id, $date, $currencyId, &$error = null)
    {
        $rec = self::fetchRec($id);
        $defaultCurrencyCode = self::getDefaultCurrency($rec, $date, true);
        $currencyCode = is_numeric($currencyId) ? currency_Currencies::getCodeById($currencyId) : $currencyId;

        // Ако дефолтната валута на сметката към датата е различна от подадената - бие се ерор
        if($defaultCurrencyCode != $currencyCode) {
            $dateVerbal = dt::mysql2verbal($date, 'd.m.Y');
            $error = "Сметката не поддържа избраната валута към вальор|* <b>{$dateVerbal}</b>. |Очаквана валута|* <b>{$defaultCurrencyCode}</b>";

            return false;
        }

        return true;
    }


    /**
     * Добавя бутони за контиране или сторниране към единичния изглед на документа
     */
    protected static function on_AfterPrepareSingleToolbar($mvc, $data)
    {
        $rec = &$data->rec;
        if ($mvc->haveRightFor('convertbgnquantitytoeuro', $rec)) {
            $data->toolbar->addBtn('Обмени BGN', array($mvc, 'convertbgnquantitytoeuro', $rec->id, 'ret_url' => true), 'ef_icon=img/16/arrow_refresh.png,title=Обмяна на останали количества в BGN');
        }
    }


    /**
     * Извиква се след изчисляването на необходимите роли за това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $user = null)
    {
        // Може ли да се зануляват левовите наличности
        if($action == 'convertbgnquantitytoeuro' && isset($rec)) {

            // Само ако сме в ЕЗ
            if(dt::today() < acc_Setup::getEurozoneDate()){
                $requiredRoles = 'no_one';
            } else {
                // И валутата на б.сметка е в лева и има остатъчно салдо на к-во в лева
                if(!bank_ExchangeDocument::haveRightFor('add')){
                    $requiredRoles = 'no_one';
                } else {
                    $balanceRec = self::getBalanceTo($rec->id, currency_Currencies::getIdByCode('BGN'));
                    if(empty($balanceRec->quantity)){
                        $requiredRoles = 'no_one';
                    }
                }
            }
        }
    }


    /**
     * Какви са салдата за сметката+валутата към посочената дата
     *
     * @param int $id           - ид на наща б.сметка
     * @param int $currencyId   - ид на валута
     * @param string|null $date - към коя дата, null за ДНЕС
     * @return object
     *          ->quantity      - салдото за количеството
     *          ->amount        - салдото за сумата
     */
    public static function getBalanceTo($id, $currencyId, $date = null)
    {
        // Изчислява се баланса за наредената тройка към посочената дата
        $accId = acc_Accounts::getRecBySystemId(503)->id;
        $bankItem = acc_Items::fetchItem('bank_OwnAccounts', $id);
        $currencyItem = acc_Items::fetchItem('currency_Currencies', $currencyId);

        $to = $date ?? dt::today();
        $Balance = new acc_ActiveShortBalance(array('from' => $to, 'to' => $to, 'accs' => '503', 'cacheBalance' => true, 'item1' => $bankItem->id, 'item2' => $currencyItem->id));
        $balanceRec = $Balance->getBalance('503', array($accId, $bankItem->id, $currencyItem->id, null));

        return (object)array('quantity' => $balanceRec->blQuantity ?? null, 'amount' => $balanceRec->blAmount ?? null);
    }


    /**
     * Екшън обменящ левовите наличности в еврови
     */
    public function act_convertbgnquantitytoeuro()
    {
        $this->requireRightFor('convertbgnquantitytoeuro');
        expect($id = Request::get('id', 'int'));
        expect($rec = self::fetch($id));
        $this->requireRightFor('convertbgnquantitytoeuro', $rec);
        if($exchangeRec = self::createBgnExchangeDocument($id)){
            redirect(array('bank_ExchangeDocument', 'single', $exchangeRec->id), false, 'Банковата обмяна на валути е успешно създадена|*!');
        }

        followRetUrl(null, 'Проблем при създаването на БОВ', 'warning');
    }


    /**
     * Създава документ за БОВ, който прехвърля левовото салдо в еврово
     *
     * @param int $id
     * @return stdClass|null $exchangeRec
     */
    public static function createBgnExchangeDocument($id)
    {
        $rec = self::fetchRec($id);

        // Ако нашата сметка има салдо в BGN ще се създаде БОВ, който ще го конвертира в евро
        $bgnCurrencyId = currency_Currencies::getIdByCode('BGN');
        $eurCurrencyId = currency_Currencies::getIdByCode('EUR');
        $bgnBalance = self::getBalanceTo($id, $bgnCurrencyId);
        $bgnBalanceQuantity = $bgnBalance->quantity;
        if(round($bgnBalanceQuantity, 4) == 0) return null;

        $euroQuantity = round(abs($bgnBalanceQuantity) / 1.95583, 2);

        if($bgnBalanceQuantity > 0){
            $exchangeRec = bank_ExchangeDocument::create($rec->id, $rec->id, '2026-01-01', $bgnCurrencyId, abs($bgnBalanceQuantity), $eurCurrencyId, $euroQuantity, 'Изчистване на левово салдо за преминаването в еврозоната');
        } else {
            $exchangeRec = bank_ExchangeDocument::create($rec->id, $rec->id, '2026-01-01', $eurCurrencyId, $euroQuantity, $bgnCurrencyId, abs($bgnBalanceQuantity), 'Изчистване на левово салдо за преминаването в еврозоната');
        }

        return $exchangeRec;
    }
}
