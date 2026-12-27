<?php


/**
 * Издадените товарителници към куриерите (cond_CourierApiIntf) с данните, с които са изпратени.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Waybills
{
    /**
     * Колко от последните товарителници се връщат без документ и колко се преглеждат първоначално от всеки куриер
     */
    const LAST_WAYBILLS = 5;
    const LAST_WAYBILLS_SCAN = 20;


    /**
     * Максимален преглед на куриер, когато първите записи не дават достатъчно достъпни резултати
     */
    const LAST_WAYBILLS_MAX_SCAN = 200;


    /**
     * Данните, с които са издадени товарителниците на документа, при всички куриери;
     * без документ - последните издадени в папката или в системата, до които потребителят има достъп
     *
     * @param string|null $docHandle    хендъл на документа
     * @param string|null $folderHandle хендъл на папка, когато няма документ
     *
     * @return array
     */
    public static function find($docHandle, $folderHandle = null)
    {
        if (!strlen(trim((string) $docHandle))) {
            if (!strlen(trim((string) $folderHandle))) {

                return self::findLast();
            }
            $folderRec = doc_Folders::getByHandle(trim((string) $folderHandle));
            if (empty($folderRec)) {

                return array('error' => 'No folder found with this handle.', 'reason' => 'invalid_folder');
            }
            if (!doc_Folders::haveRightFor('single', $folderRec)) {

                return array('error' => 'The user does not have access to the folder.', 'reason' => 'no_access');
            }

            return array('folderHandle' => doc_Folders::getHandle($folderRec->id)) + self::findLast($folderRec->id);
        }

        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {

            return array('error' => $resolved->error, 'reason' => $resolved->reason ?? null);
        }
        $mvc = $resolved->mvc;
        if (!$mvc->hasPlugin('store_plg_CourierApiShipment')) {

            return array('error' => 'Waybills are created only from shipment orders and quick sales with shipping.', 'reason' => 'not_supported');
        }
        $rec = $mvc->fetch($resolved->masterId);
        $containerId = $rec->containerId ?? null;
        $handle = '#' . $resolved->doc->getHandle();

        // Старата товарителница може да е от друг куриер, а не от избрания сега
        $res = array();
        foreach (core_Classes::getOptionsByInterface('cond_CourierApiIntf', 'title') as $classId => $title) {
            $Driver = cls::getInterface('cond_CourierApiIntf', $classId);
            foreach ((array) $Driver->getWayBills($containerId) as $bill) {
                $res[] = self::describe($Driver, $title, $containerId, $bill);
            }
        }
        if (!countR($res)) {

            return array('docHandle' => $handle, 'error' => 'The document has no waybills.', 'reason' => 'not_found');
        }

        return array('docHandle' => $handle, 'waybills' => $res);
    }


    /**
     * Последните издадени товарителници от всички куриери, до чиито документи потребителят има достъп
     *
     * @param int|null $folderId само към документи от тази папка
     *
     * @return array
     */
    protected static function findLast($folderId = null)
    {
        $bills = array();
        $cu = core_Users::getCurrent();
        $truncated = false;
        foreach (core_Classes::getOptionsByInterface('cond_CourierApiIntf', 'title') as $classId => $title) {
            $Driver = cls::getInterface('cond_CourierApiIntf', $classId);
            $checked = 0;
            foreach (array(self::LAST_WAYBILLS_SCAN, self::LAST_WAYBILLS_MAX_SCAN + 1) as $limit) {
                $latest = (array) $Driver->getLastWayBills($limit, $folderId);
                // Интерфейсът връща начало на списъка; вече проверените записи не се обхождат отново
                $batch = array_slice($latest, $checked, self::LAST_WAYBILLS_MAX_SCAN - $checked);
                usort($batch, function ($a, $b) {

                    return strcmp((string) ($b->createdOn ?? ''), (string) ($a->createdOn ?? ''));
                });
                $found = 0;
                foreach ($batch as $bill) {
                    $checked++;
                    try {
                        $doc = doc_Containers::getDocument($bill->containerId ?? null);
                    } catch (core_exception_Expect $e) {
                        continue;
                    }
                    if (!$doc || !$doc->haveRightFor('single', $cu)) continue;

                    $bills[] = array('Driver' => $Driver, 'courier' => $title, 'bill' => $bill, 'docHandle' => '#' . $doc->getHandle());
                    if (++$found >= self::LAST_WAYBILLS) break;
                }
                if ($found >= self::LAST_WAYBILLS || countR($latest) < $limit) break;
                if ($checked >= self::LAST_WAYBILLS_MAX_SCAN) $truncated = true;
            }
        }
        usort($bills, function ($a, $b) {

            return strcmp((string) ($b['bill']->createdOn ?? ''), (string) ($a['bill']->createdOn ?? ''));
        });

        $res = array();
        foreach (array_slice($bills, 0, self::LAST_WAYBILLS) as $item) {
            $bill = $item['bill'];
            $res[] = array('docHandle' => $item['docHandle']) + self::describe($item['Driver'], $item['courier'], $bill->containerId ?? null, $bill);
        }
        if ($truncated) {

            return array('waybills' => $res, 'truncated' => true, 'checkedPerCourier' => self::LAST_WAYBILLS_MAX_SCAN);
        }
        if (!countR($res)) {

            return array('error' => 'No issued waybills of accessible documents.', 'reason' => 'not_found');
        }

        return array('waybills' => $res);
    }


    /**
     * Една издадена товарителница с данните, с които е изпратена
     */
    protected static function describe($Driver, $courier, $containerId, $bill)
    {
        $number = (string) ($bill->number ?? '');
        $row = array('courier' => $courier, 'number' => $number, 'state' => $bill->state ?? null);
        if (!empty($bill->stateVerbal)) {
            $row['stateVerbal'] = $bill->stateVerbal;
        }
        if (!empty($bill->date)) {
            $row['date'] = $bill->date;
        }
        if (!empty($bill->createdOn)) {
            $row['issuedOn'] = $bill->createdOn;
        }
        if (!empty($bill->file)) {
            $row['file'] = self::getFileTag($bill->file);
        }
        $data = $Driver->getWayBillData($containerId, $number);
        $row['data'] = is_array($data) ? $data : null;

        return $row;
    }


    /**
     * Издадените товарителници към документа; null, ако куриерът не поддържа проверката
     */
    public static function getIssued($Driver, $containerId)
    {
        $bills = $Driver->getWayBills($containerId);
        if (!is_array($bills)) {

            return null;
        }

        $res = array();
        foreach ($bills as $bill) {
            $row = array('number' => $bill->number ?? null, 'date' => $bill->date ?? null, 'state' => $bill->state ?? null);
            if (!empty($bill->file)) {
                $row['file'] = self::getFileTag($bill->file);
            }
            $res[] = $row;
        }

        return $res;
    }


    /**
     * Маркер на файла с името му, както го показва системата
     */
    public static function getFileTag($fh)
    {
        $name = fileman::fetchByFh($fh, 'name');

        return "[file={$fh}]{$name}[/file]";
    }
}
