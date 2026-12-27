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
 * Артикул "ДДС по внос" за митническите декларации
 */
defIfNot('PURCHASE_IMPORT_VAT_PRODUCT_ID', '');


/**
 * Митницата в контировката на митническите декларации
 */
defIfNot('PURCHASE_CUSTOMS_COMPANY_ID', '');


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
        'migrate::fixInvoices2824',
        'migrate::forceIsPurchaseOverdue2451',
        'migrate::clearMergedPurchasesOverdue2650',
        'migrate::moveVopsToInvoices2651',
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
        'PURCHASE_CLOSE_OLDER_THAN' => array('time(uom=days,suggestions=1 ден|2 дена|3 дена)', 'caption=Изчакване преди автоматично приключване на покупки->Дни'),
        'PURCHASE_CLOSE_OLDER_NUM' => array('int', 'caption=По колко покупки да се приключват автоматично на опит->Брой'),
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
        'PURCHASE_IMPORT_VAT_PRODUCT_ID' => array('key(mvc=cat_Products,select=name,allowEmpty)', 'caption=Митнически декларации за внос->Артикул "ДДС по внос",optionsFunc=sales_Setup::getPossibleTransportProducts'),
        'PURCHASE_CUSTOMS_COMPANY_ID' => array('key2(mvc=crm_Companies,select=name,allowEmpty)', 'caption=Митнически декларации за внос->Митница'),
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
    );


    /**
     * Инсталиране на пакета
     */
    public function install()
    {
        $html = parent::install();
        $config = core_Packs::getConfig('purchase');
        if (!purchase_VopGenerator::isNumberingSet() && purchase_Invoices::fetchField('#vopNumber > 0', 'id')) {
            $html .= "<li class='debug-warning'>Има номерирани протоколи за ВОП. Генерирането е изключено, докато не зададете последния ръчно издаден номер в настройките на Покупки.</li>";
        }
        
        // Добавяне на дефолтни роли за бутоните
        foreach (array('PURCHASE_ADD_BY_PRODUCT_BTN', 'PURCHASE_ADD_BY_LIST_BTN') as $const) {
            if (strlen($config->{$const}) === 0) {
                $keylist = core_Roles::getRolesAsKeylist('purchase,ceo');
                core_Packs::setConfig('purchase', array($const => $keylist));
            }
        }

        $Bucket = cls::get('fileman_Buckets');
        $html .= $Bucket->createBucket('purQuoteFiles', 'Прикачени файлове в офертите от доставчици', null, '104857600', 'user', 'user');

        return $html;
    }


    /**
     * Зареждане на данни - след тези на cat, където е системният артикул "ДДС по внос"
     */
    public function loadSetupData($itr = '')
    {
        $res = parent::loadSetupData($itr);

        // Системният артикул "ДДС по внос" по подразбиране за митническите декларации
        $config = core_Packs::getConfig('purchase');
        if (empty($config->PURCHASE_IMPORT_VAT_PRODUCT_ID)) {
            $importVatId = cat_Products::fetchField("#code = 'importVat'", 'id');
            if ($importVatId) {
                core_Packs::setConfig('purchase', array('PURCHASE_IMPORT_VAT_PRODUCT_ID' => $importVatId));
                $res .= "<li style='color:green'>Зададен е артикул \"ДДС по внос\" за митническите декларации</li>";
            }
        }

        return $res;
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
            return "<li class='debug-warning'>Пропуснати са {$count} стари протокола за ВОП (под 10 записа). Проверете дали са тестови, преди да включите генерирането.</li>";
        }
        if (!$count) {

            return;
        }

        $dbRes = $db->query("SELECT `invoice_id`, `vod_number`, `vod_date`, `vod_issue_reason`, `vod_vat_reason` FROM `{$table}` ORDER BY `vod_number`");
        $lastNumber = 0;
        $lastDate = null;
        $matched = 0;
        while ($vRec = $db->fetchObject($dbRes)) {
            $invoiceId = (int) ($vRec->invoice_id ?? 0);
            $number = (int) ($vRec->vod_number ?? 0);
            if ($invoiceId <= 0 || $number <= 0) {
                continue;
            }
            $rec = $Invoices->fetch($invoiceId);
            if (!$rec) {
                continue;
            }
            if (empty($rec->vopNumber)) {
                $usedBy = $Invoices->fetchField("#vopNumber = {$number}", 'id');
                if ($usedBy) {
                    $Invoices->logErr("Протокол за ВОП №{$number} не е пренесен - номерът е зает от фактура #{$usedBy}", $invoiceId);
                    continue;
                }

                $rec->vopIssue = 'yes';
                $rec->vopNumber = $number;
                $rec->vopDate = $vRec->vod_date;
                $rec->vopIssueReason = $vRec->vod_issue_reason;
                $rec->vopVatReason = $vRec->vod_vat_reason;
                purchase_VopGenerator::saveVopFields($Invoices, $rec, purchase_VopGenerator::FIELDS);
                $rec = $Invoices->fetch($invoiceId, purchase_VopGenerator::FIELDS, false);
            }

            // Проверяваме както новия запис, така и вече пренесените при предишен опит.
            if ((int) ($rec->vopNumber ?? 0) !== $number || ($rec->vopIssue ?? null) !== 'yes'
                || ($rec->vopDate ?? null) != $vRec->vod_date
                || ($rec->vopIssueReason ?? null) != $vRec->vod_issue_reason
                || ($rec->vopVatReason ?? null) != $vRec->vod_vat_reason) {
                $Invoices->logErr("Протокол за ВОП №{$number} не съвпада със записания във фактура #{$invoiceId}", $invoiceId);
                continue;
            }

            $matched++;
            $lastNumber = $number;
            $lastDate = $vRec->vod_date;
        }

        // При несъответствие callMigrate не поставя маркер и следващият init може да довърши пренасянето.
        if ($matched !== $count) {
            throw new core_exception_Expect("Пренесени или съвпадащи протоколи за ВОП: {$matched} от {$count}. Проверете фактурите и заетите номера. Номерацията не е променена.");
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
    }
}
