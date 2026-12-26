<?php


/**
 * Регистърът на собствените EAN номера (GS1): диапазоните, къде е даден номер, баркодовете на артикул и записът на номера извън опаковките.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_EanRegister
{
    /**
     * Най-много редове от регистъра в един отговор
     */
    const MAX_ROWS = 200;


    /**
     * Най-много номера за запис в едно извикване
     */
    const MAX_ENTRIES = 100;


    /**
     * Общ лок за даването на номера: следващият свободен не трябва да се даде два пъти
     */
    const LOCK = 'aida_EanRegister';


    /**
     * Наличност, зададена отвън (тестове); null - проверява се в bgerp
     */
    public static $isAvailable;


    /**
     * Регистърът качен ли е в bgerp
     *
     * @return bool
     */
    public static function isAvailable()
    {
        if (isset(self::$isAvailable)) {

            return self::$isAvailable;
        }

        static $res;
        if (!isset($res)) {
            $available = false;
            if (cls::load('cat_EanPrefixes', true) && cls::load('cat_EanCodes', true)) {
                try {
                    $available = true;
                    foreach (array('cat_EanPrefixes', 'cat_EanCodes') as $class) {
                        $mvc = cls::get($class);
                        $available = $available && $mvc->db->tableExists($mvc->dbTableName);
                    }
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Throwable $e) {
                    $available = false;
                }
            }
            $res = $available;
        }

        return $res;
    }


    /**
     * Справка от регистъра
     */
    public static function get($params)
    {
        if (!self::isAvailable()) {

            return aida_Commands::error('unavailable', 'The EAN register is not installed in this bgERP yet.', array('reason' => 'not_available'));
        }
        if (!cat_EanPrefixes::haveRightFor('list')) {

            return aida_Commands::error('forbidden', 'The user has no access to the EAN register.', array('reason' => 'no_access'));
        }

        $code = trim((string) ($params['code'] ?? ''));
        if ($code !== '') {

            return self::lookupCode($code);
        }

        $docHandle = trim((string) ($params['docHandle'] ?? ''));
        if ($docHandle !== '') {

            return self::productCodes($docHandle);
        }

        $res = array('ranges' => array());
        foreach (cat_EanPrefixes::getAll() as $pRec) {
            $capacity = cat_EanPrefixes::getCapacity($pRec);
            $inProducts = cat_EanPrefixes::countInProducts($pRec);
            $occupied = cat_EanCodes::count(array("#prefixId = '[#1#]' AND #state != 'rejected'", $pRec->id));
            $res['ranges'][] = array(
                'prefix' => $pRec->prefix,
                'active' => $pRec->state == 'active',
                'numbers' => $capacity,
                'onProducts' => $inProducts,
                'takenOutsideProducts' => $occupied,
                'free' => max(0, $capacity - $inProducts - $occupied),
                'nextFree' => ($pRec->state == 'active') ? cat_EanPrefixes::getNextCode($pRec) : null,
            );
        }
        if (!countR($res['ranges'])) {
            $res['note'] = 'No EAN ranges are entered in the catalogue (Баркодове > Диапазони).';
        }

        $status = $params['status'] ?? null;
        $search = trim((string) ($params['search'] ?? ''));
        if ($status === null && $search === '') {

            return $res;
        }
        if (!cat_EanCodes::haveRightFor('list')) {

            return aida_Commands::error('forbidden', 'The user has no access to the register rows.', array('reason' => 'no_access'));
        }

        $limit = min(self::MAX_ROWS, max(1, (int) ($params['limit'] ?? 50)));
        $start = max(0, (int) ($params['start'] ?? 0));
        $query = cat_EanCodes::getQuery();
        $query->where("#state != 'rejected'");
        if ($status == 'noProduct') {
            $query->where('#productId IS NULL');
        } elseif (in_array($status, array('legacy', 'reserved', 'retired'), true)) {
            $query->where(array("#status = '[#1#]'", $status));
        }
        if ($search !== '') {
            plg_Search::applySearch($search, $query);
        }
        $total = $query->count();
        $query->orderBy('code', 'ASC');
        $query->limit($limit);
        $query->startFrom($start);

        $res['rows'] = array();
        while ($rec = $query->fetch()) {
            $res['rows'][] = self::codeRow($rec);
        }
        $res['total'] = $total;
        if ($start + $limit < $total) {
            $res['nextStart'] = $start + $limit;
        }

        return $res;
    }


    /**
     * Къде е даден баркод
     */
    protected static function lookupCode($code)
    {
        $Ean = cls::get('gs1_TypeEan');
        if (!preg_match('/^[0-9]{8}$|^[0-9]{13}$/', $code)) {

            return aida_Commands::error('invalid_params', 'An EAN has 8 or 13 digits.', array('reason' => 'invalid_code', 'data' => array('code' => $code)));
        }
        if (!$Ean->isValidEan($code, strlen($code))) {

            return aida_Commands::error('invalid_params', 'Wrong check digit.', array('reason' => 'invalid_code', 'data' => array('code' => $code, 'validCode' => $Ean->eanCheckDigit(substr($code, 0, -1), strlen($code)))));
        }

        $pRec = cat_EanPrefixes::getByCode($code);
        $res = array('code' => $code, 'ours' => (bool) $pRec, 'prefix' => $pRec ? $pRec->prefix : null);

        $packRec = cat_products_Packagings::fetch(array("#eanCode = '[#1#]'", $code));
        if (is_object($packRec)) {
            $res['where'] = 'product';
            $res['product'] = self::productHandle($packRec->productId);
            $res['productName'] = cat_Products::getTitleById($packRec->productId, false);
            $res['packaging'] = cat_UoM::getVerbal($packRec->packagingId, 'name');
            $res['rowState'] = $packRec->state;

            return $res;
        }

        $cRec = cat_EanCodes::fetch(array("#code = '[#1#]'", $code));
        if (is_object($cRec) && $cRec->state != 'rejected') {
            $res['where'] = 'register';

            return $res + self::codeRow($cRec);
        }

        $res['where'] = $pRec ? 'free' : 'notOurs';

        return $res;
    }


    /**
     * Баркодовете на опаковките на артикул
     */
    protected static function productCodes($docHandle)
    {
        $product = aida_utility_ProductParams::resolveProduct($docHandle);
        if (isset($product['error'])) {

            return $product;
        }

        $rows = array();
        $query = cat_products_Packagings::getQuery();
        $query->where(array("#productId = '[#1#]'", $product['id']));
        $query->orderBy('quantity', 'ASC');
        while ($rec = $query->fetch()) {
            $rows[] = array(
                'packaging' => cat_UoM::getVerbal($rec->packagingId, 'name'),
                'quantity' => (float) $rec->quantity,
                'eanCode' => !empty($rec->eanCode) ? $rec->eanCode : null,
                'ours' => !empty($rec->eanCode) && (bool) cat_EanPrefixes::getByCode($rec->eanCode),
                'rowState' => $rec->state,
            );
        }

        $retired = array();
        $cQuery = cat_EanCodes::getQuery();
        $cQuery->where(array("#productId = '[#1#]' AND #state != 'rejected'", $product['id']));
        while ($cRec = $cQuery->fetch()) {
            $retired[] = self::codeRow($cRec);
        }

        return array(
            'product' => $product['docHandle'],
            'canManufacture' => cat_Products::fetchField($product['id'], 'canManifacture') == 'yes',
            'packagings' => $rows,
            'registerRows' => $retired,
        );
    }


    /**
     * Хендълът на артикул
     */
    public static function productHandle($productId)
    {
        return $productId ? '#' . cls::get('cat_Products')->getHandle($productId) : null;
    }


    /**
     * Ред от регистъра извън опаковките
     */
    public static function codeRow($rec)
    {
        return array(
            'code' => $rec->code,
            'status' => $rec->status,
            'product' => self::productHandle($rec->productId ?? null),
            'packaging' => !empty($rec->packagingId) ? cat_UoM::getVerbal($rec->packagingId, 'name') : null,
            'note' => $rec->note ?? null,
            'createdOn' => $rec->createdOn ?? null,
            'createdBy' => !empty($rec->createdBy) ? core_Users::getNick($rec->createdBy) : null,
            'freed' => ($rec->state ?? null) == 'rejected',
        );
    }


    /**
     * Записва наши номера извън опаковките - от нишки или поотделно
     */
    public static function save($params)
    {
        $threads = trim((string) ($params['threads'] ?? ''));
        $entries = is_array($params['entries'] ?? null) ? array_values($params['entries']) : array();
        if (!self::isAvailable()) {

            return self::refuse('not_available', 'The EAN register is not installed in this bgERP yet.');
        }
        if ($threads === '' && !countR($entries)) {

            return self::refuse('nothing_to_save', 'Pass threads or entries.');
        }
        if (countR($entries) > self::MAX_ENTRIES) {

            return self::refuse('too_many_entries', 'At most ' . self::MAX_ENTRIES . ' entries per call; nothing was saved.', array('entries' => countR($entries)));
        }
        if (!countR(cat_EanPrefixes::getAll())) {

            return self::refuse('no_range', 'No EAN ranges are entered in the catalogue (Баркодове > Диапазони).');
        }

        $res = array('success' => true);
        if ($threads !== '') {
            $import = self::importThreads($threads);
            if (isset($import['error'])) {

                return $import + array('saved' => 'nothing');
            }
            $res['threads'] = $import;
        }

        if (countR($entries)) {
            if (!core_Locks::obtain(self::LOCK, 60, 5, 1)) {
                $busy = self::refuse('busy', 'Another EAN is being assigned; the entries were not saved. Retry them.');

                return isset($res['threads']) ? $busy + array('threads' => $res['threads']) : $busy;
            }

            try {
                $res['entries'] = array();
                foreach ($entries as $entry) {
                    $row = self::saveEntry(is_array($entry) ? $entry : array());
                    $res['success'] = $res['success'] && !isset($row['error']);
                    $res['entries'][] = $row;
                }
            } finally {
                core_Locks::release(self::LOCK);
            }
        }

        return $res;
    }


    /**
     * Внася номерата от нишките така, както бутонът "Импорт" на регистъра
     */
    protected static function importThreads($threads)
    {
        if (!cat_EanCodes::haveRightFor('import')) {

            return self::refuse('no_rights', 'The user may not import numbers into the EAN register.');
        }

        $handles = preg_split('/[\s,;]+/', $threads, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($handles as $handle) {
            $Doc = doc_Containers::getDocumentByHandle(ltrim($handle, '#'));
            if (!$Doc || !$Doc->haveRightFor('single')) {

                return self::refuse('no_access', "No document {$handle} or no access to it.", array('handle' => $handle));
            }
        }

        // Редовете се четат с метода на бутона, за да е резултатът същият; той няма публичен достъп
        if (!method_exists('cat_EanCodes', 'getThreadLines')) {

            return self::refuse('not_available', 'This bgERP cannot read threads for the EAN register; pass the numbers as entries.');
        }
        $EanCodes = cls::get('cat_EanCodes');
        $form = cls::get('core_Form');
        $reader = new ReflectionMethod('cat_EanCodes', 'getThreadLines');
        $reader->setAccessible(true);
        $lines = $reader->invoke($EanCodes, implode(' ', $handles), $form);
        if ($form->gotErrors()) {

            return self::refuse('no_access', 'A thread could not be read.', array('threads' => $handles));
        }

        $counts = $EanCodes->importLines($lines);
        cat_EanCodes::logWrite('Импорт на стари номера');

        return array('documents' => $handles) + $counts;
    }


    /**
     * Записва един номер в регистъра или допълва реда му
     */
    protected static function saveEntry($entry)
    {
        $code = trim((string) ($entry['code'] ?? ''));
        $out = array('code' => ($code === '') ? null : $code);
        $status = $entry['status'] ?? null;
        if ($status !== null && !in_array($status, array('legacy', 'reserved'), true)) {

            return self::refuse('invalid_status', 'status is legacy or reserved.', $out + array('status' => $status));
        }

        $productId = null;
        $docHandle = trim((string) ($entry['docHandle'] ?? ''));
        if ($docHandle !== '') {
            $product = aida_utility_ProductParams::resolveProduct($docHandle);
            if (isset($product['error'])) {

                return array('success' => false) + self::refuse($product['error']['reason'], $product['error']['message']) + $out + array('docHandle' => $docHandle);
            }
            $productId = $product['id'];
        }

        $packagingId = null;
        $packName = trim((string) ($entry['packaging'] ?? ''));
        if ($packName !== '') {
            $uom = cat_UoM::fetchBySinonim($packName);
            if (!$uom) {

                return self::refuse('unknown_packaging', "No packaging or measure '{$packName}'.", $out + array('packaging' => $packName));
            }
            $packagingId = $uom->id;
        }

        $note = trim((string) aida_utility_GeneratedText::normalize((string) ($entry['note'] ?? '')));

        if ($code === '') {
            if ($status === 'legacy') {

                return self::refuse('code_required', 'An old number needs its code.', $out);
            }
            $code = cat_EanPrefixes::getNextFreeCode();
            if (!$code) {

                return self::refuse('no_free_number', 'No active EAN range has a free number.', $out);
            }
            $status = 'reserved';
        } elseif (!preg_match('/^[0-9]{13}$/', $code)) {

            return self::refuse('invalid_code', 'An EAN-13 has 13 digits.', $out);
        } elseif (!cls::get('gs1_TypeEan')->isValidEan($code)) {

            return self::refuse('invalid_code', 'Wrong check digit: check the number in its source.', $out);
        }
        $out['code'] = $code;

        $pRec = cat_EanPrefixes::getByCode($code);
        if (!$pRec) {

            return self::refuse('not_ours', 'The number is not from our ranges.', $out);
        }

        $packRec = cat_products_Packagings::fetch(array("#eanCode = '[#1#]'", $code));
        if (is_object($packRec)) {

            return self::refuse('on_product', 'The number is on a product, not outside it.', $out + array(
                'product' => self::productHandle($packRec->productId),
                'packaging' => cat_UoM::getVerbal($packRec->packagingId, 'name'),
            ));
        }

        $rec = cat_EanCodes::fetch(array("#code = '[#1#]'", $code));
        $isNew = !is_object($rec) || $rec->state == 'rejected';
        if ($isNew) {
            if (!cat_EanCodes::haveRightFor('add', (object) array('prefixId' => $pRec->id))) {

                return self::refuse('no_rights', 'The user may not add numbers to the EAN register.', $out);
            }

            // Освободен номер става пак зает, както при импорта
            $rec = is_object($rec) ? $rec : (object) array('code' => $code);
            $rec->prefixId = $pRec->id;
            $rec->status = $status ?? 'legacy';
            $rec->productId = $productId;
            $rec->packagingId = $packagingId;
            $rec->note = ($note === '') ? null : $note;
            $rec->state = 'active';
            $fields = null;
        } else {
            if (!cat_EanCodes::haveRightFor('edit', $rec)) {

                return self::refuse('no_rights', 'The user may not edit this register row.', $out);
            }

            $fields = array();
            if ($status !== null && $status != $rec->status) {
                if ($rec->status == 'retired') {

                    return self::refuse('retired', 'The number was on a product and stays retired.', $out + self::codeRow($rec));
                }
                $rec->status = $status;
                $fields[] = 'status';
            }
            if ($productId && $productId != ($rec->productId ?? null)) {
                $rec->productId = $productId;
                $fields[] = 'productId';
            }
            if ($packagingId && $packagingId != ($rec->packagingId ?? null)) {
                $rec->packagingId = $packagingId;
                $fields[] = 'packagingId';
            }
            $oldNote = trim((string) ($rec->note ?? ''));
            if ($note !== '' && strpos($oldNote, $note) === false) {
                $rec->note = ($oldNote === '') ? $note : $oldNote . "\n" . $note;
                $fields[] = 'note';
            }
            if (!$fields) {

                return array('result' => 'unchanged') + self::codeRow($rec);
            }
        }

        try {
            cat_EanCodes::save($rec, $fields ? implode(',', $fields) : null);
        } catch (core_exception_Expect $e) {

            return self::refuse('write_failed', 'The row was not saved: ' . str::limitLen($e->getMessage(), 200), $out);
        }
        $saved = cat_EanCodes::fetch(array("#code = '[#1#]' AND #state = 'active'", $code), '*', false);
        if (!is_object($saved)) {

            return self::refuse('write_failed', 'The row was not saved; read the register before any retry.', $out);
        }
        cat_EanCodes::logWrite($isNew ? 'Добавен номер' : 'Променен номер', $saved->id);

        return array('result' => $isNew ? 'added' : 'updated') + self::codeRow($saved);
    }


    /**
     * Дава наш номер на опаковка на артикул. Предупреждението се връща с needsConfirmation, без запис;
     * потвърденото извикване е нова заявка
     *
     * @param array $params docHandle, packaging, code, replace, confirm
     *
     * @return array
     */
    public static function assign($params)
    {
        $product = aida_utility_ProductParams::resolveProduct($params['docHandle'] ?? '');
        if (isset($product['error'])) {

            return self::refuse($product['error']['reason'], $product['error']['message']);
        }

        // Опаковката на артикула
        $packs = array();
        $query = cat_products_Packagings::getQuery();
        $query->where(array("#productId = '[#1#]'", $product['id']));
        while ($rec = $query->fetch()) {
            $packs[$rec->id] = $rec;
        }
        $names = array();
        foreach ($packs as $rec) {
            $names[] = cat_UoM::getVerbal($rec->packagingId, 'name');
        }

        $packName = trim((string) ($params['packaging'] ?? ''));
        $packRec = null;
        if ($packName === '') {
            if (countR($packs) != 1) {

                return self::refuse('packaging_required', 'Name the packaging row.', array('packagings' => $names));
            }
            $packRec = reset($packs);
        } else {
            $uom = cat_UoM::fetchBySinonim($packName);
            foreach ($packs as $rec) {
                if ($uom && $rec->packagingId == $uom->id) {
                    $packRec = $rec;
                }
            }
            if (!$packRec) {

                return self::refuse('no_such_row', "The product has no packaging row '{$packName}'. Add the row first.", array('packagings' => $names));
            }
        }
        $packaging = cat_UoM::getVerbal($packRec->packagingId, 'name');

        if (!cat_products_Packagings::haveRightFor('edit', $packRec)) {

            return self::refuse('no_rights', 'The user may not edit this packaging row (rights, product state or a closed row).');
        }

        $old = !empty($packRec->eanCode) ? $packRec->eanCode : null;
        $code = trim((string) ($params['code'] ?? ''));
        if ($old !== null && $old === $code) {

            return array('success' => true, 'changed' => false, 'product' => $product['docHandle'], 'packaging' => $packaging, 'eanCode' => $old);
        }
        if ($old !== null && empty($params['replace'])) {

            return self::refuse('row_has_code', "The row already has barcode {$old}. Pass replace=true to change it.", array('eanCode' => $old, 'ours' => (bool) cat_EanPrefixes::getByCode($old)));
        }

        $lock = self::LOCK;
        if (!core_Locks::obtain($lock, 60, 5, 1)) {

            return self::refuse('busy', 'Another EAN is being assigned. Retry.');
        }

        try {
            if ($code === '') {
                if (!cat_EanPrefixes::haveActive()) {

                    return self::refuse('no_range', 'No active EAN range is entered in the catalogue (Баркодове > Диапазони).');
                }
                $code = cat_EanPrefixes::getNextFreeCode();
                if (!$code) {

                    return self::refuse('range_full', 'There is no free number in the active ranges.');
                }
            } else {
                if (!preg_match('/^[0-9]{13}$/', $code) || !cls::get('gs1_TypeEan')->isValidEan($code)) {

                    return self::refuse('invalid_code', 'Not a valid EAN-13.', array('code' => $code));
                }
                if (!cat_EanPrefixes::getByCode($code)) {

                    return self::refuse('not_ours', 'The number is not from our ranges. A supplier barcode is entered in the packaging row itself.', array('code' => $code));
                }
            }

            $taken = cat_Products::getByCode($code);
            if (is_object($taken) && ($taken->productId != $product['id'] || $taken->packagingId != $packRec->packagingId)) {

                return self::refuse('code_taken', 'The number is already on another product or row.', array('code' => $code, 'product' => self::productHandle($taken->productId)));
            }

            $warning = null;
            $err = cat_EanPrefixes::checkProductCode($code, $product['id'], $packRec->packagingId, $warning);
            $cRec = cat_EanCodes::fetch(array("#code = '[#1#]' AND #state != 'rejected'", $code));
            $registry = is_object($cRec) ? self::codeRow($cRec) : null;
            if ($err) {

                return self::refuse('code_not_allowed', strip_tags(tr($err)), array('code' => $code, 'register' => $registry));
            }
            if ($warning && empty($params['confirm'])) {

                return array('success' => false, 'needsConfirmation' => true, 'warning' => strip_tags(tr($warning)), 'code' => $code, 'register' => $registry);
            }

            try {
                $packRec->eanCode = $code;
                cat_products_Packagings::save($packRec, 'eanCode');
                cat_products_Packagings::logWrite('Даден EAN код', $packRec->id);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);

                return self::refuse('write_failed', 'The write failed; read the product before any retry.', array('outcomeUnknown' => true, 'product' => $product['docHandle'], 'packaging' => $packaging, 'code' => $code));
            }
        } finally {
            core_Locks::release($lock);
        }

        $saved = cat_products_Packagings::fetchField($packRec->id, 'eanCode', false);
        if ($saved !== $code) {

            return self::refuse('write_failed', 'The barcode was not saved; read the product before any retry.', array('product' => $product['docHandle'], 'packaging' => $packaging));
        }

        return array(
            'success' => true,
            'changed' => true,
            'product' => $product['docHandle'],
            'packaging' => $packaging,
            'eanCode' => $code,
            'previousCode' => $old,
            'previousRetired' => $old !== null && (bool) cat_EanPrefixes::getByCode($old),
        );
    }


    /**
     * Отказ с причина
     */
    protected static function refuse($reason, $message, $extra = array())
    {
        return array('error' => $message, 'reason' => $reason) + $extra;
    }
}
