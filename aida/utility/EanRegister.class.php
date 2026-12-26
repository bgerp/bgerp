<?php


/**
 * Регистърът на собствените EAN номера (GS1): диапазоните, къде е даден номер и баркодовете на артикул.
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
}
