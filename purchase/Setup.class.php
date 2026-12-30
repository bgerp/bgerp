<?php


/**
 * Покупки до колко дни назад без да са модифицирани да се затварят автоматично
 */
defIfNot('PURCHASE_CLOSE_OLDER_THAN', 60 * 60 * 24 * 3);


/**
 * Колко покупки да се приключват автоматично брой
 */
defIfNot('PURCHASE_CLOSE_OLDER_NUM', 15);


/**
 * Колко време да се изчака след активиране на покупка, преди да се провери дали е просрочена
 */
defIfNot('PURCHASE_OVERDUE_CHECK_DELAY', 60 * 60 * 6);


/**
 * Колко време да се изчака след активиране на покупка, преди да се провери дали е просрочена
 */
defIfNot('PURCHASE_OVERDUE_CHECK_DELAY', 60 * 60 * 6);


/**
 * Дали да се въвежда курс в покупката
 */
defIfNot('PURCHASE_USE_RATE_IN_CONTRACTS', 'no');


/**
 * Срок по подразбиране за плащане на фактурата
 */
defIfNot('PURCHASE_INVOICE_DEFAULT_VALID_FOR', 60 * 60 * 24 * 3);


/**
 * Роли за добавяне на артикул в продажба от бутона 'Артикул'
 */
defIfNot('PURCHASE_ADD_BY_PRODUCT_BTN', '');


/**
 * Роли за добавяне на артикул в продажба от бутона 'Списък'
 */
defIfNot('PURCHASE_ADD_BY_LIST_BTN', '');


/**
 * Дефолтно действие при създаване на нова покупка в папка
 */
defIfNot('PURCHASE_NEW_PURCHASE_AUTO_ACTION_BTN', 'form');


/**
 * Нотификацията за нефактурирани авансови сделки
 */
defIfNot('PURCHASE_NOTIFICATION_FOR_FORGOTTEN_INVOICED_PAYMENT_DAYS', '432000');


/**
 * Дефолтно действие при създаване на нова продажба в папка
 */
defIfNot('PURCHASE_NEW_QUOTATION_AUTO_ACTION_BTN', 'form');


/**
 * Показване на ваш реф в нишката на покупката
 */
defIfNot('PURCHASE_SHOW_REFF_IN_PURCHASE_THREAD', 'no');


/**
 * Дали да се изчислява дефолтен закупчик в покупката
 */
defIfNot('PURCHASE_SET_DEFAULT_DEALER_ID', 'yes');


/**
 * Показване на кода на артикула в покупките в отделна колонка
 */
defIfNot('PURCHASE_SHOW_CODE_IN_SEPARATE_COLUMN', 'no');


/**
 * Над каква сума за покупка на резервни части да се пуска протокол за предаване на ремонт
 */
defIfNot('PURCHASE_ASSET_TRANSFER_REPLACEMENTS_FROM_INVOICE_ABOVE', '1000');


/**
 * Последният ръчно издаден номер на протокол за ВОП
 */
defIfNot('PURCHASE_VOP_LAST_MANUAL_NUMBER', '');


/**
 * От коя дата на протокола се генерират протоколи за ВОП
 */
defIfNot('PURCHASE_VOP_START_DATE', '');


/**
 * Артикул, с който се отчита митото от митническите декларации. Ако е празно - системният "Мито"
 */
defIfNot('PURCHASE_CUSTOMS_DUTY_PRODUCT_ID', '');


/**
 * Артикул, с който ДДС-то по внос влиза в покупката от посредник. Ако е празно - системният "ДДС по внос"
 */
defIfNot('PURCHASE_CUSTOMS_VAT_PRODUCT_ID', '');


/**
 * Основание за издаване на протокол за ВОП
 */
defIfNot('PURCHASE_VOP_ISSUE_REASON', 'чл. 117, ал. 1, т. 1 от ЗДДС');


/**
 * Основание за начисляване на ДДС в протокол за ВОП при стоки
 */
defIfNot('PURCHASE_VOP_VAT_REASON_GOODS', 'чл. 84 от ЗДДС');


/**
 * Основание за начисляване на ДДС в протокол за ВОП при услуги
 */
defIfNot('PURCHASE_VOP_VAT_REASON_SERVICES', 'чл. 82, ал. 2, т. 3 от ЗДДС');


/**
 * Покупки - инсталиране / деинсталиране
 *
 *
 * @category  bgerp
 * @package   purchase
 *
 * @author    Stefan Stefanov <stefan.bg@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class purchase_Setup extends core_ProtoSetup
{
    /**
     * Версия на пакета
     */
    public $version = '0.1';
    
    
    /**
     * Мениджър - входна точка в пакета
     */
    public $startCtr = 'purchase_Purchases';
    
    
    /**
     * Екшън - входна точка в пакета
     */
    public $startAct = 'default';
    
    
    /**
     * Описание на модула
     */
    public $info = 'Покупки - доставки на стоки, материали и консумативи';
    
    
    /**
     * Списък с мениджърите, които съдържа пакета
     */
    public $managers = array(
        'purchase_Purchases',
        'purchase_PurchasesDetails',
        'purchase_Services',
        'purchase_ServicesDetails',
        'purchase_ClosedDeals',
        'purchase_Invoices',
        'purchase_InvoiceDetails',
        'purchase_PurchasesData',
        'purchase_Quotations',
        'purchase_QuotationDetails',
        'purchase_SparePartsProtocols',
        'purchase_SparePartsProtocolDetails',
        'purchase_SparePartsProtocolReturnedDetails',
        'purchase_CustomsDeclarations',
        'purchase_CustomsDeclarationDetails',
        'purchase_ClosedCustomsDeclarations',
        'migrate::fixInvoices2824',
        'migrate::forceIsPurchaseOverdue2451',
        'migrate::clearMergedPurchasesOverdue2650',
        'migrate::moveVopsToInvoices2651',
        'migrate::setCustomsDutyProduct2653',
    );
    
    
    /**
     * Връзки от менюто, сочещи към модула
     */
    public $menuItems = array(
        array(3.1, 'Логистика', 'Доставки', 'purchase_Purchases', 'default', 'purchase, ceo, acc, purchaseAll'),
    );
    
    
    /**
     * Описание на конфигурационните константи
     */
    public $configDescription = array(
        'PURCHASE_OVERDUE_CHECK_DELAY' => array('time', 'caption=Толеранс за просрочване на покупката->Време'),
        'PURCHASE_CLOSE_OLDER_THAN' => array('time(uom=days,suggestions=1 ден|2 дена|3 дена)', 'caption=Изчакване преди автоматично приключване на покупки и митнически декларации->Дни'),
        'PURCHASE_CLOSE_OLDER_NUM' => array('int', 'caption=По колко покупки и митнически декларации да се приключват автоматично на опит->Брой'),
        'PURCHASE_USE_RATE_IN_CONTRACTS' => array('enum(no=Не,yes=Да)', 'caption=Ръчно въвеждане на курс в покупките->Избор'),
        'PURCHASE_INVOICE_DEFAULT_VALID_FOR' => array('time', 'caption=Срок за плащане по подразбиране->Срок'),
        'PURCHASE_ADD_BY_PRODUCT_BTN' => array('keylist(mvc=core_Roles,select=role,groupBy=type)', 'caption=Необходими роли за добавяне на артикули в покупка от->Артикул'),
        'PURCHASE_ADD_BY_LIST_BTN' => array('keylist(mvc=core_Roles,select=role,groupBy=type)', 'caption=Необходими роли за добавяне на артикули в покупка от->Списък'),
        'PURCHASE_NEW_PURCHASE_AUTO_ACTION_BTN' => array(
            'enum(none=Договор в "Чернова",form=Създаване на договор,addProduct=Добавяне на артикул,createProduct=Създаване на артикул,importlisted=Списък от предишни покупки)',
            'mandatory,caption=Действие на бързия бутон "Покупка" и "Оферта от доставчик" в папките->Покупка,customizeBy=ceo|sales|purchase',
         ),
        'PURCHASE_NEW_QUOTATION_AUTO_ACTION_BTN' => array(
            'enum(none=Оферта в "Чернова",form=Създаване на оферта,addProduct=Добавяне на артикул,createProduct=Създаване на артикул)',
            'mandatory,caption=Действие на бързия бутон "Покупка" и "Оферта от доставчик" в папките->Оферта от доставчик,customizeBy=ceo|sales|purchase',
        ),
        'PURCHASE_NOTIFICATION_FOR_FORGOTTEN_INVOICED_PAYMENT_DAYS' => array('time', 'caption=Нотификация за липсваща фактура за направено плащане->Време'),
        'PURCHASE_SHOW_REFF_IN_PURCHASE_THREAD' => array('enum(no=Скриване,yes=Показване)', 'caption=Показване на "Ваш реф." в документите към покупката->Избор'),
        'PURCHASE_SET_DEFAULT_DEALER_ID' => array('enum(yes=Включено,no=Изключено)', 'caption=Попълване на дефолтен закупчик в покупката->Избор'),
        'PURCHASE_SHOW_CODE_IN_SEPARATE_COLUMN' => array('enum(no=Не,yes=Да)', 'caption=Показване на кода на артикула в покупката в отделна колонка->Избор'),
        'PURCHASE_ASSET_TRANSFER_REPLACEMENTS_FROM_INVOICE_ABOVE' => array('double(Min=0)', 'caption=Над каква сума за покупка на резервни части да се пуска протокол за предаване на ремонт->Сума'),
        'PURCHASE_VOP_LAST_MANUAL_NUMBER' => array('int(Min=0)', 'caption=Протоколи за ВОП->Последен ръчно издаден номер,hint=Докато е празно|*&comma; |протоколи не се генерират'),
        'PURCHASE_VOP_ISSUE_REASON' => array('varchar', 'caption=Протоколи за ВОП->Основание за издаване'),
        'PURCHASE_VOP_VAT_REASON_GOODS' => array('varchar', 'caption=Протоколи за ВОП->Основание за ДДС (стоки)'),
        'PURCHASE_VOP_VAT_REASON_SERVICES' => array('varchar', 'caption=Протоколи за ВОП->Основание за ДДС (услуги)'),
        'PURCHASE_VOP_START_DATE' => array('date', 'caption=Протоколи за ВОП->Генериране от дата,hint=Фактури с по-ранна дата на протокола не получават протокол'),
        'PURCHASE_CUSTOMS_DUTY_PRODUCT_ID' => array('key(mvc=cat_Products,select=name,allowEmpty)', 'caption=Митнически декларации за внос->Артикул за мито,hint=Ако е празно се ползва системният артикул "Мито",optionsFunc=sales_Setup::getPossibleTransportProducts'),
        'PURCHASE_CUSTOMS_VAT_PRODUCT_ID' => array('key(mvc=cat_Products,select=name,allowEmpty)', 'caption=Митнически декларации за внос->Артикул за ДДС,hint=Ако е празно се ползва системният артикул "ДДС по внос",optionsFunc=sales_Setup::getPossibleTransportProducts'),
    );
    
    
    /**
     * Роли за достъп до модула
     */
    public $roles = array(
        array('purchase', 'invoicerPurchase'),
        array('purchaseMaster', 'purchase'),
    );
    
    
    /**
     * Дефинирани класове, които имат интерфейси
     */
    public $defClasses = 'purchase_PurchaseLastPricePolicy,purchase_reports_PurchasedItems,purchase_tpl_PurchaseWithTotalQuantity';


    /**
     * Настройки за Cron
     */
    public $cronSettings = array(
        array(
            'systemId' => 'Close invalid quotations from suppliers',
            'description' => 'Затваряне на остарелите оферти от доставчици',
            'controller' => 'purchase_Quotations',
            'action' => 'CloseQuotations',
            'period' => 1440,
            'timeLimit' => 360
        ),
        array(
            'systemId' => 'Close customs declarations',
            'description' => 'Затваряне на платените митнически декларации за внос',
            'controller' => 'purchase_CustomsDeclarations',
            'action' => 'CloseOldDeclarations',
            'period' => 180,
            'offset' => 45,
            'timeLimit' => 100
        ),
    );


    /**
     * Инсталиране на пакета
     */
    public function install()
    {
        $html = parent::install();
        $config = core_Packs::getConfig('purchase');
        if (!purchase_VopGenerator::isNumberingSet() && purchase_Invoices::fetchField('#vopNumber > 0', 'id')) {
            $html .= $this->setupWarning('Има номерирани протоколи за ВОП. Генерирането е изключено, докато не зададете последния ръчно издаден номер в настройките на Покупки.');
        }
        
        // Добавяне на дефолтни роли за бутоните
        foreach (array('PURCHASE_ADD_BY_PRODUCT_BTN', 'PURCHASE_ADD_BY_LIST_BTN') as $const) {
            if (!$config->isConfigured($const)) {
                $keylist = core_Roles::getRolesAsKeylist('purchase,ceo');
                core_Packs::setConfig('purchase', array($const => $keylist));
            }
        }

        $Bucket = cls::get('fileman_Buckets');
        $html .= $Bucket->createBucket('purQuoteFiles', 'Прикачени файлове в офертите от доставчици', null, '104857600', 'user', 'user');

        return $html;
    }


    /**
     * Зареждане на данни - след тези на cat, където е системният артикул "Мито"
     */
    public function loadSetupData($itr = '')
    {
        $res = parent::loadSetupData($itr);

        // Ако миграцията или потребителят не са избрали артикул - системните
        foreach (array('CUSTOMS_DUTY_PRODUCT_ID' => 'customsDuty', 'CUSTOMS_VAT_PRODUCT_ID' => 'importVat') as $const => $code) {
            $productRec = cat_Products::fetch(array("#code = '[#1#]'", $code), 'id,name');
            if (!$productRec) {
                continue;
            }
            if (empty(self::get($const))) {
                core_Packs::setConfig('purchase', array("PURCHASE_{$const}" => $productRec->id));
                $res .= "<li style='color:green'>Зададен е артикул \"{$productRec->name}\" за митническите декларации</li>";
            }

            // Посредникът не начислява ДДС върху тях, а групата на системен артикул не се сменя от потребител
            $vatGroupId = acc_VatGroups::getIdBySysId('A');
            if (!empty($vatGroupId) && !cat_products_VatGroups::fetchField("#productId = {$productRec->id}", 'id')) {
                $vatRec = (object) array('productId' => $productRec->id, 'vatGroup' => $vatGroupId, 'validFrom' => dt::today(), 'createdOn' => dt::now(), 'createdBy' => core_Users::SYSTEM_USER);
                cls::get('cat_products_VatGroups')->saveArray(array($vatRec));
            }
        }

        return $res;
    }


    /**
     * Миграция: ако вече има артикул "Мито по внос", митото от митническите декларации продължава по него
     */
    public function setCustomsDutyProduct2653()
    {
        if (!empty(self::get('CUSTOMS_DUTY_PRODUCT_ID'))) {

            return;
        }

        $query = cat_Products::getQuery();
        $query->where("#state = 'active' AND #canStore = 'no' AND #name = 'Мито по внос'");
        $query->orderBy('id', 'ASC');
        $query->show('id');
        if ($rec = $query->fetch()) {
            core_Packs::setConfig('purchase', array('PURCHASE_CUSTOMS_DUTY_PRODUCT_ID' => $rec->id));
        }
    }


    /**
     * Поправка на входящите фактури без сч. дата
     */
    public function fixInvoices2824()
    {
        $save = array();
        $Invoices = cls::get('purchase_Invoices');
        $query = $Invoices->getQuery();
        $query->where("#state = 'active' AND #journalDate IS NULL");
        while($rec = $query->fetch()){
            $rec->journalDate = $Invoices->getDefaultAccDate($rec->date);
            $save[$rec->id] = $rec;
        }

        if(countR($save)){
            $Invoices->saveArray($save, 'id,journalDate');
        }
    }


    /**
     * Рекалкулиране на просроченото плащане
     */
    public static function forceIsPurchaseOverdue2451()
    {
        $callOn = dt::addSecs(200);
        core_CallOnTime::setOnce('core_Cron', 'forceProcess', 'IsPurchaseOverdue', $callOn);
    }


    /**
     * Обединените в друга сделка покупки вече не се водят просрочени
     */
    public function clearMergedPurchasesOverdue2650()
    {
        $callOn = dt::addSecs(120);
        core_CallOnTime::setOnce('purchase_Purchases', 'recalcMergedOverduePaymentStates', null, $callOn);
    }


    /**
     * Пренася протоколите от премахнатия модел purchase_Vops във входящите фактури
     */
    public function moveVopsToInvoices2651()
    {
        $Invoices = cls::get('purchase_Invoices');
        $db = $Invoices->db;
        $table = EF_DB_TABLE_PREFIX . 'purchase_vops';
        if (!$db->tableExists($table)) {

            return;
        }

        // Моделът го няма, затова старата таблица се чете директно
        $cntRec = $db->fetchObject($db->query("SELECT COUNT(*) AS `cnt` FROM `{$table}`"));

        // Запазваме прага за тестовите записи, но сигнализираме, ако е необходима ръчна проверка.
        expect(isset($cntRec->cnt));
        $count = (int) $cntRec->cnt;
        if ($count > 0 && $count < 10) {
            return $this->setupWarning("Пропуснати са {$count} стари протокола за ВОП (под 10 записа). Проверете дали са тестови преди генериране.");
        }
        if (!$count) {

            return;
        }

        // Генерирането и нулирането използват същото заключване.
        if (!core_Locks::obtain(purchase_VopGenerator::LOCK_KEY, 600, 10, 5)) {
            return array('defer' => 'Номерацията на ВОП се използва. Повторете инициализацията на Покупки.');
        }

        try {
            return $this->transferVops($Invoices, $table, $count);
        } finally {
            core_Locks::release(purchase_VopGenerator::LOCK_KEY);
        }
    }


    /**
     * Проверява целия стар регистър преди първия запис. При повторение след прекъсване
     * допуска вече пренесените протоколи само ако съвпадат изцяло.
     */
    private function transferVops($Invoices, $table, $count)
    {
        $db = $Invoices->db;
        $dbRes = $db->query("SELECT `invoice_id`, `vod_number`, `vod_date`, `vod_issue_reason`, `vod_vat_reason` FROM `{$table}` ORDER BY `vod_number`");
        $protocols = array();
        $lastNumber = $matched = 0;
        while ($vRec = $db->fetchObject($dbRes)) {
            $invoiceId = (int) $vRec->invoice_id;
            $number = (int) $vRec->vod_number;
            $date = explode('-', $vRec->vod_date ?? '');
            if ($invoiceId <= 0 || isset($protocols[$invoiceId]) || $number <= $lastNumber
                || count($date) != 3 || !checkdate((int) $date[1], (int) $date[2], (int) $date[0])) {
                return array('defer' => "Невалидни или дублирани данни за ВОП №{$number} към фактура #{$invoiceId}. Проверете стария регистър.");
            }
            $rec = $Invoices->fetch($invoiceId, purchase_VopGenerator::FIELDS, false);
            if (!$rec) {
                return array('defer' => "Липсва фактура #{$invoiceId} за ВОП №{$number}. Проверете стария регистър.");
            }

            $protocol = array('vopIssue' => 'yes', 'vopNumber' => $number, 'vopDate' => $vRec->vod_date,
                'vopIssueReason' => $vRec->vod_issue_reason, 'vopVatReason' => $vRec->vod_vat_reason);
            $numbered = isset($rec->vopNumber);
            if (!$this->matchesVop($rec, $protocol, !$numbered)) {
                return array('defer' => "Фактура #{$invoiceId} вече има различни данни за ВОП. Сверете я със стария протокол №{$number}.");
            }

            $protocols[$invoiceId] = $numbered ? array() : $protocol;
            if ($numbered) {
                $matched++;
            }
            $lastNumber = $number;
            $lastDate = $vRec->vod_date;
        }
        expect(countR($protocols) === $count);

        // Дори когато номерата не се застъпват, не смесваме започната нова поредица със старата.
        if ((int) $Invoices->count('#vopNumber IS NOT NULL') !== $matched) {
            return array('defer' => 'Има номерирани ВОП извън стария регистър. Сверете двете поредици преди пренасяне.');
        }

        foreach ($protocols as $invoiceId => $protocol) {
            if (!$protocol) {
                continue;
            }

            $rec = $Invoices->fetch($invoiceId, '*', false);
            if (!$rec || isset($rec->vopNumber) || !$this->matchesVop($rec, $protocol, true)) {
                throw new core_exception_Expect("Фактура #{$invoiceId} е променена по време на пренасянето на ВОП.");
            }
            foreach ($protocol as $field => $value) {
                $rec->{$field} = $value;
            }
            purchase_VopGenerator::saveVopFields($Invoices, $rec, purchase_VopGenerator::FIELDS);
            $saved = $Invoices->fetch($invoiceId, purchase_VopGenerator::FIELDS, false);
            if (!$saved || !$this->matchesVop($saved, $protocol)) {
                throw new core_exception_Expect("Неуспешен запис на ВОП към фактура #{$invoiceId}. Проверени са {$matched} от {$count} протокола.");
            }
            $matched++;
        }

        // Номерацията и генерирането продължават след последния стар протокол, освен ако вече са зададени
        $config = array();
        if (!empty($lastNumber) && !purchase_VopGenerator::isNumberingSet()) {
            $config['PURCHASE_VOP_LAST_MANUAL_NUMBER'] = $lastNumber;
        }
        if (!empty($lastDate) && empty(purchase_Setup::get('VOP_START_DATE'))) {
            $config['PURCHASE_VOP_START_DATE'] = $lastDate;
        }
        if (countR($config)) {
            expect(core_Packs::setConfig('purchase', $config));
        }
        if (isset($config['PURCHASE_VOP_LAST_MANUAL_NUMBER'])) {
            return $this->setupWarning("За последен ръчно издаден ВОП е приет №{$lastNumber} от стария регистър. Сверете номера и началната дата със счетоводството преди генериране.");
        }
    }


    /**
     * Дори преди номериране във фактурата може да има ръчно въведени дата и основания.
     */
    private function matchesVop($rec, $protocol, $allowBlank = false)
    {
        foreach ($protocol as $field => $value) {
            $current = (string) ($rec->{$field} ?? '');
            if ($allowBlank && ($current === '' || $field === 'vopIssue')) {
                continue;
            }
            if ($current !== (string) $value) {
                return false;
            }
        }

        return true;
    }
}
