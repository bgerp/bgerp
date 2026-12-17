<?php


/**
 * Генериране на протоколи за ВОП към входящите фактури
 *
 *
 * @category  bgerp
 * @package   purchase
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class purchase_VopGenerator
{
    /**
     * Ключ за заключване на номерацията
     */
    const LOCK_KEY = 'purchaseVopNumbering';


    /**
     * Полетата за ВОП във входящата фактура
     */
    const FIELDS = 'vopIssue,vopNumber,vopDate,vopIssueReason,vopVatReason';


    /**
     * Издава ли се протокол за ВОП към фактурата - доставчик от ЕС извън нашата държава, без начислен ДДС
     *
     * @param stdClass $rec
     *
     * @return bool
     */
    public static function isInScope($rec)
    {
        $countryId = $rec->contragentCountryId ?? null;
        if (empty($countryId) || !in_array($rec->vatRate ?? null, array('no', 'exempt'))) {

            return false;
        }

        $ownCompany = crm_Companies::fetchOwnCompany();
        if ($countryId == ($ownCompany->countryId ?? null)) {

            return false;
        }

        return drdata_Countries::isEu($countryId);
    }


    /**
     * Дата на протокола по подразбиране - датата на доставката
     *
     * За фактура: най-ранната доставка по сделката; без доставка - датата на фактурата, ако е само за услуги,
     * иначе null (протокол не се издава).
     * За известие: документът за връщане/заприхождаване към него, а без такъв - датата на известието.
     *
     * @param stdClass $rec
     * @param bool     $fromDocument - дали датата е от документ за доставка
     *
     * @return string|null
     */
    public static function getDefaultDate($rec, &$fromDocument = false)
    {
        $fromDocument = false;
        $isNote = in_array($rec->type ?? null, array('dc_note', 'credit_note', 'debit_note'));
        $isCredit = ($rec->type ?? null) == 'credit_note' || (($rec->type ?? null) == 'dc_note' && ($rec->dealValue ?? 0) <= 0);
        $noteDate = dt::verbal2mysql($rec->date ?? dt::today(), false);
        $threads = self::getDealThreads($rec);

        if (!$isNote) {
            // Най-ранната от складовите разписки, приемателните протоколи и бързото експедиране на сделката
            $dates = array();
            foreach (array('store_Receipts', 'purchase_Services') as $class) {
                $date = self::findDocDate($class, $threads, $rec, false, 'ASC', null);
                if (!empty($date)) {
                    $dates[] = $date;
                }
            }
            foreach ($threads as $threadId) {
                $firstDoc = doc_Threads::getFirstDocument($threadId);
                if (is_object($firstDoc) && $firstDoc->isInstanceOf('deals_DealMaster')) {
                    $dealRec = $firstDoc->fetch('contoActions,valior,state');
                    if (is_object($dealRec) && in_array($dealRec->state ?? null, array('active', 'closed')) && !empty($dealRec->valior) && strpos($dealRec->contoActions ?? '', 'ship') !== false) {
                        $dates[] = dt::verbal2mysql($dealRec->valior, false);
                    }
                }
            }

            if (!countR($dates)) {

                // Фактура само за услуги няма какво да се достави - протоколът е с нейната дата
                return (self::getProductsKind($rec) == 'services') ? $noteDate : null;
            }
            $fromDocument = true;

            return min($dates);
        }

        if ($isCredit) {
            // Експедиционното нареждане за връщането: създаденото от известието, иначе последното несвързано до датата му, иначе първото несвързано
            $tries = array(array('store_ShipmentOrders', true, 'ASC', null), array('store_ShipmentOrders', false, 'DESC', $noteDate), array('store_ShipmentOrders', false, 'ASC', null));
        } else {
            $tries = array(array('store_Receipts', true, 'ASC', null));
        }

        foreach ($tries as $try) {
            list($class, $linked, $direction, $until) = $try;
            $date = self::findDocDate($class, $threads, $rec, $linked, $direction, $until);
            if (!empty($date)) {
                $fromDocument = true;

                return $date;
            }
        }

        return $noteDate;
    }


    /**
     * Вальорът на контиран документ от нишките на сделката
     *
     * @param string      $class
     * @param array       $threads
     * @param stdClass    $rec       - фактурата/известието
     * @param bool        $linked    - само документ, създаден от известието
     * @param string      $direction - ASC за най-ранния, DESC за най-късния
     * @param string|null $until     - само с вальор до тази дата
     *
     * @return string|null
     */
    protected static function findDocDate($class, $threads, $rec, $linked, $direction, $until)
    {
        if (!countR($threads)) {

            return null;
        }

        $isNote = ($rec->type ?? null) != 'invoice';
        $Class = cls::get($class);
        $hasLink = (bool) $Class->getField('fromContainerId', false);
        if ($linked && (!$hasLink || empty($rec->containerId))) {

            return null;
        }

        $query = $Class->getQuery();
        $query->in('threadId', $threads);
        $query->where("#state = 'active' AND #valior IS NOT NULL");
        if ($linked) {
            $query->where(array('#fromContainerId = [#1#]', (int) $rec->containerId));
        } elseif ($isNote && $hasLink) {
            // Нареждане, създадено от друго известие в сделката, не се взима
            $otherNotes = self::getOtherNoteContainers($rec);
            if (countR($otherNotes)) {
                $query->where('#fromContainerId IS NULL OR #fromContainerId NOT IN (' . implode(',', $otherNotes) . ')');
            }
        }
        if (isset($until)) {
            $query->where(array("#valior <= '[#1#]'", $until));
        }

        $query->orderBy('valior', $direction);
        $query->orderBy('id', $direction);
        $query->show('valior');
        $query->limit(1);
        $docRec = $query->fetch();

        return $docRec ? dt::verbal2mysql($docRec->valior, false) : null;
    }


    /**
     * Нишките на сделката на фактурата - при обединена покупка и нишките на обединените в нея
     *
     * @param stdClass $rec
     *
     * @return array - цели числа
     */
    protected static function getDealThreads($rec)
    {
        if (empty($rec->threadId)) {

            return array();
        }

        $threads = deals_Helper::getCombinedThreads($rec->threadId);
        if (!is_array($threads) || !countR($threads)) {
            $threads = array($rec->threadId);
        }

        return array_values(array_unique(array_map('intval', $threads)));
    }


    /**
     * Контейнерите на останалите известия в нишката на сделката
     *
     * @param stdClass $rec
     *
     * @return array - цели числа
     */
    protected static function getOtherNoteContainers($rec)
    {
        $res = array();
        $threads = self::getDealThreads($rec);
        if (!countR($threads)) {

            return $res;
        }

        $query = purchase_Invoices::getQuery();
        $query->in('threadId', $threads);
        $query->where("#type != 'invoice' AND #containerId IS NOT NULL");
        $query->show('containerId');
        while ($nRec = $query->fetch()) {
            if ($nRec->containerId != ($rec->containerId ?? null)) {
                $res[] = (int) $nRec->containerId;
            }
        }

        return $res;
    }


    /**
     * Основание за начисляване на ДДС по подразбиране - според това дали артикулите са услуги
     *
     * @param stdClass $rec
     *
     * @return string
     */
    public static function getDefaultVatReason($rec)
    {
        $kind = self::getProductsKind($rec);

        // Известие без редове взима основанието от оригиналната фактура
        if (!isset($kind) && !empty($rec->originId)) {
            $originReason = purchase_Invoices::fetchField(array('#containerId = [#1#]', (int) $rec->originId), 'vopVatReason');
            if (!empty($originReason)) {

                return $originReason;
            }
        }

        return purchase_Setup::get($kind == 'services' ? 'VOP_VAT_REASON_SERVICES' : 'VOP_VAT_REASON_GOODS');
    }


    /**
     * Какво има в редовете на фактурата
     *
     * @param stdClass $rec
     *
     * @return string|null - goods при поне един складируем артикул, services при само услуги, null без редове
     */
    protected static function getProductsKind($rec)
    {
        $dQuery = purchase_InvoiceDetails::getQuery();
        $dQuery->where(array('#invoiceId = [#1#]', (int) ($rec->id ?? 0)));
        $dQuery->show('productId');

        $kind = null;
        while ($dRec = $dQuery->fetch()) {
            if (cat_Products::fetchField($dRec->productId, 'canStore') == 'yes') {

                return 'goods';
            }
            $kind = 'services';
        }

        return $kind;
    }


    /**
     * Издадените протоколи с дата в периода
     *
     * @param string $from
     * @param string $to
     *
     * @return array - [ид на фактура => номер на протокола], по номер
     */
    public static function getIssued($from, $to)
    {
        $query = purchase_Invoices::getQuery();
        $query->where('#vopNumber IS NOT NULL');
        $query->where(array("#vopDate >= '[#1#]' AND #vopDate <= '[#2#]'", $from, $to));
        $query->orderBy('vopNumber', 'ASC');
        $query->show('vopNumber');

        $res = array();
        while ($rec = $query->fetch()) {
            $res[$rec->id] = $rec->vopNumber;
        }

        return $res;
    }


    /**
     * Ограничава заявката до контираните фактури, към които трябва да се издаде протокол, но още нямат
     *
     * Обхватът е като в isInScope(), но в заявката - "Издаване" може да е празно при по-стари фактури
     *
     * @param core_Query $query
     *
     * @return void
     */
    public static function addPendingWhere(core_Query $query)
    {
        $query->where("#state = 'active' AND #vopNumber IS NULL");
        self::addScopeWhere($query);

        // Преди началната дата протоколите са издавани извън системата; без дата на протокола се гледа датата на фактурата
        $startDate = purchase_Setup::get('VOP_START_DATE');
        if (!empty($startDate)) {
            $startDate = dt::verbal2mysql($startDate, false);
            $query->where(array("#vopDate >= '[#1#]' OR (#vopDate IS NULL AND #date >= '[#1#]')", $startDate));
        }
    }


    /**
     * Ограничава заявката до фактурите, към които може да се издава протокол за ВОП - обхватът на isInScope()
     *
     * @param core_Query $query
     *
     * @return void
     */
    public static function addScopeWhere(core_Query $query)
    {
        $query->where("#vatRate IN ('no', 'exempt')");

        // Държавите от ЕС без нашата - Великобритания вече не е в ЕС, както в drdata_Countries::isEu()
        $cQuery = drdata_Countries::getQuery();
        $cQuery->in('letterCode2', array_diff(drdata_Countries::$euCountries, array('GB')));
        $cQuery->show('id');
        $countryIds = array();
        while ($cRec = $cQuery->fetch()) {
            $countryIds[$cRec->id] = $cRec->id;
        }
        $ownCountryId = crm_Companies::fetchOwnCompany()->countryId ?? null;
        unset($countryIds[$ownCountryId]);
        if (!countR($countryIds)) {
            $query->where('1 = 0');

            return;
        }
        $query->in('contragentCountryId', $countryIds);
    }


    /**
     * Дали е зададен последният ръчно издаден номер - без него не се генерират протоколи
     *
     * @return bool
     */
    public static function isNumberingSet()
    {
        $lastManual = purchase_Setup::get('VOP_LAST_MANUAL_NUMBER');

        return isset($lastManual) && $lastManual !== '';
    }


    /**
     * Следващият свободен номер на протокол
     *
     * @return int
     */
    public static function getNextNumber()
    {
        $query = purchase_Invoices::getQuery();
        $query->XPR('maxVopNumber', 'int', 'MAX(#vopNumber)');
        $query->show('maxVopNumber');
        $maxRec = $query->fetch();

        $max = (int) ($maxRec->maxVopNumber ?? 0);
        $lastManual = (int) purchase_Setup::get('VOP_LAST_MANUAL_NUMBER');

        return max($max, $lastManual) + 1;
    }


    /**
     * Празен резултат от подготовката
     *
     * @param string|null $error
     *
     * @return stdClass
     */
    protected static function emptyResult($error = null)
    {
        return (object) array('recs' => array(), 'noDoc' => array(), 'noDelivery' => array(), 'earlier' => 0, 'error' => $error, 'firstNumber' => null, 'lastNumber' => null);
    }


    /**
     * Подготвя протоколите, които ще се генерират, без да записва
     *
     * @param string|null $from   - начало на периода по дата на протокола
     * @param string|null $to     - край на периода
     * @param int|null    $onlyId - само за тази фактура
     *
     * @return stdClass
     *                  ['recs']      - фактурите с попълнени vopNumber и vopDate, в реда на номерата
     *                  ['noDoc']      - ид-та на известията без документ за връщане - датата им е на известието
     *                  ['noDelivery'] - ид-та на фактурите с дата в периода, но без доставка - не получават протокол
     *                  ['earlier']   - брой чакащи с дата преди периода
     *                  ['error']     - причина да не може да се генерира
     *                  ['firstNumber'], ['lastNumber']
     */
    public static function prepare($from = null, $to = null, $onlyId = null)
    {
        $res = self::emptyResult();

        $query = purchase_Invoices::getQuery();
        // Дали се издава протокол се решава по държавата и ДДС-то на фактурата, не по записаното "Издаване"
        $query->where("#state = 'active' AND #vopNumber IS NULL AND #vatRate IN ('no', 'exempt')");
        if (isset($onlyId)) {
            $query->where(array('#id = [#1#]', (int) $onlyId));
        }

        // Преди началната дата протоколите са издавани извън системата
        $startDate = purchase_Setup::get('VOP_START_DATE');
        $startDate = !empty($startDate) ? dt::verbal2mysql($startDate, false) : null;

        $recs = array();
        while ($rec = $query->fetch()) {
            if (!self::isInScope($rec)) {
                continue;
            }

            $fromDocument = true;
            if (empty($rec->vopDate)) {
                $rec->vopDate = self::getDefaultDate($rec, $fromDocument);

                // Фактура без доставка не получава протокол - излиза при генерирането за месеца на доставката
                if (empty($rec->vopDate)) {
                    $invoiceDate = dt::verbal2mysql($rec->date ?? dt::today(), false);
                    $inPeriod = (!isset($from) || $invoiceDate >= $from) && (!isset($to) || $invoiceDate <= $to);
                    if ($inPeriod && (!isset($startDate) || $invoiceDate >= $startDate)) {
                        $res->noDelivery[$rec->id] = $rec->id;
                    }
                    continue;
                }
            }

            if (isset($startDate) && $rec->vopDate < $startDate) {
                continue;
            }

            if (isset($from) && $rec->vopDate < $from) {
                $res->earlier++;
                continue;
            }
            if (isset($to) && $rec->vopDate > $to) {
                continue;
            }

            // Предупреждение само за известията - фактурата за услуги по правило е със своята дата
            if (!$fromDocument && ($rec->type ?? null) != 'invoice') {
                $res->noDoc[$rec->id] = $rec->id;
            }
            $recs[$rec->id] = $rec;
        }

        if (!countR($recs)) {

            return $res;
        }

        uasort($recs, function ($a, $b) {
            if ($a->vopDate == $b->vopDate) {

                return $a->id <=> $b->id;
            }

            return strcmp($a->vopDate, $b->vopDate);
        });

        $number = self::getNextNumber();
        $res->firstNumber = $number;
        foreach ($recs as $rec) {
            $rec->vopNumber = $number;
            $res->lastNumber = $number;
            $number++;
        }
        $res->recs = $recs;

        return $res;
    }


    /**
     * Генерира протоколите и записва номерата и датите им
     *
     * @param string|null $from
     * @param string|null $to
     * @param int|null    $onlyId
     *
     * @return stdClass - резултатът от prepare()
     */
    public static function generate($from = null, $to = null, $onlyId = null)
    {
        if (!core_Locks::obtain(self::LOCK_KEY, 300, 10, 5)) {

            return self::emptyResult('В момента друг потребител генерира протоколи за ВОП|*!');
        }

        try {
            $res = self::prepare($from, $to, $onlyId);
            if (empty($res->error)) {
                self::saveGenerated($res->recs);
            }
        } finally {
            core_Locks::release(self::LOCK_KEY);
        }

        return $res;
    }


    /**
     * Изтрива номерата и датите на всички протоколи и ги генерира отначало
     *
     * @return stdClass - резултатът от prepare()
     */
    public static function reset()
    {
        if (!core_Locks::obtain(self::LOCK_KEY, 600, 10, 5)) {

            return self::emptyResult('В момента друг потребител генерира протоколи за ВОП|*!');
        }

        try {
            $Invoices = cls::get('purchase_Invoices');
            $query = $Invoices->getQuery();
            $query->where('#vopNumber IS NOT NULL OR #vopDate IS NOT NULL');
            while ($rec = $query->fetch()) {
                $rec->vopNumber = null;
                $rec->vopDate = null;
                self::saveVopFields($Invoices, $rec, 'vopNumber,vopDate');
            }

            $res = self::prepare();
            if (empty($res->error)) {
                self::saveGenerated($res->recs);
            }
        } finally {
            core_Locks::release(self::LOCK_KEY);
        }

        return $res;
    }


    /**
     * Записва генерираните протоколи
     *
     * @param array $recs
     *
     * @return void
     */
    protected static function saveGenerated($recs)
    {
        $Invoices = cls::get('purchase_Invoices');
        foreach ($recs as $rec) {
            $rec->vopIssue = 'yes';
            if (empty($rec->vopIssueReason)) {
                $rec->vopIssueReason = purchase_Setup::get('VOP_ISSUE_REASON');
            }
            if (empty($rec->vopVatReason)) {
                $rec->vopVatReason = self::getDefaultVatReason($rec);
            }

            self::saveVopFields($Invoices, $rec, self::FIELDS);
            $Invoices->logWrite('Генериране на протокол за ВОП', $rec->id);
        }
    }


    /**
     * Записва само полетата за ВОП и ключовите думи, без да минава през контирането
     *
     * @param purchase_Invoices $Invoices
     * @param stdClass          $rec
     * @param string            $fields
     *
     * @return void
     */
    public static function saveVopFields($Invoices, $rec, $fields)
    {
        $Invoices->save_($rec, $fields);
        plg_Search::forceUpdateKeywords($Invoices, $rec);

        if (!empty($rec->containerId)) {
            doc_DocumentCache::cacheInvalidation($rec->containerId);
        }
    }
}
