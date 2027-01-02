<?php


/**
 * Данните на артикула за командата products.get: опаковки, наличности, прогноза, партиди и цените,
 * които текущият потребител може да вижда.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ProductInfo
{
    /**
     * Най-много толкова продукта в едно извикване
     */
    const MAX_PRODUCTS = 100;

    /**
     * Най-много еквиваленти на генеричен артикул в наличностите към хоризонт
     */
    const MAX_EQUIVALENTS = 30;

    /** Колко документа зад очакваното и запазеното се изброяват за един артикул */
    const MAX_PLAN_SOURCES = 10;

    /**
     * Най-много изброени партиди на артикул; сборовете са по всички
     */
    const MAX_BATCHES = 100;


    /**
     * Най-малкото количество за поръчка на вида изделие и мярката му
     *
     * @param array $params
     *
     * @return array празно, ако видът още не е избран
     */
    public static function getOrderQuantity($params)
    {
        $driver = $params['innerClass'] ?? null;
        if (!is_scalar($driver) || !cls::load($driver, true)) return array();
        $Driver = cls::get($driver);
        if (!($Driver instanceof cat_ProductDriver)) return array();
        $moq = $Driver->getMoq(null, 'sell', $params);
        $uomId = $Driver->getDefaultUomId();

        return ($moq > 0 ? array('minQuantity' => (float) $moq) : array()) + ($uomId ? array('quantityMeasure' => cat_UoM::getShortName($uomId)) : array());
    }


    /**
     * Информация за артикул или за списък от артикули по ид, код, баркод или хендлър
     *
     * @param array $params
     *
     * @return array данните за артикула; за списък - products, с грешката на всеки ненамерен като текст
     */
    public static function get($params)
    {
        $listId = null;
        $priceListHandle = trim((string) ($params['priceList'] ?? ''));
        if ($priceListHandle !== '') {
            $resolved = aida_utility_Handles::getDocument($priceListHandle);
            if (isset($resolved->error)) {
                return aida_Commands::error('not_found', $resolved->error);
            }
            if (!($resolved->mvc instanceof price_Lists)) {
                return aida_Commands::error('invalid_params', 'priceList must be a price list handle (#Pl...)');
            }
            $listId = (int) $resolved->masterId;
        }

        $horizon = null;
        if (trim((string) ($params['horizon'] ?? '')) !== '') {
            $horizon = self::parseHorizon($params['horizon'], dt::today());
            if (isset($horizon['error'])) {
                return aida_Commands::error('invalid_params', $horizon['error']);
            }
            $horizon = $horizon['date'];
        }
        $withBatches = !empty($params['batches']);
        // false или моментът на обяснението: дата - към края на деня като в документите, без нея - точно сега
        $explainPrice = false;
        if (!empty($params['explainPrice'])) {
            if (!isset($listId) && empty($params['customer'])) {
                return aida_Commands::error('invalid_params', 'explainPrice needs priceList or customer');
            }
            $date = $params['priceDate'] ?? null;
            $explainPrice = array('at' => $date === '' ? null : $date);
            // При подаден клиент getCustomerContext проверява същата дата и за клиентската цена.
            if (empty($params['customer']) && $explainPrice['at'] !== null) {
                if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                    return aida_Commands::error('invalid_params', 'priceDate must be a date YYYY-MM-DD');
                }
                unset($params['priceDate']);
            }
        }

        $packaging = trim((string) ($params['packaging'] ?? ''));
        $packaging = ($packaging === '') ? null : $packaging;

        $customer = self::getCustomerContext($params);
        if (isset($customer['error'])) {
            return $customer;
        }

        $priceAccess = array(
            'catalogPrice' => self::canSeePriceList(price_ListRules::PRICE_LIST_CATALOG),
            'primeCost' => self::canSeePriceList(price_ListRules::PRICE_LIST_COST),
        );
        if (isset($listId)) {
            $priceAccess['policyPrice'] = self::canSeePriceList($listId);
        }
        if (isset($customer)) {
            $priceAccess['customerPrice'] = self::canSeeCustomerPrice($customer['folderId']);
            if ($priceAccess['customerPrice']) {
                $date = $customer['date'];
                $customerListId = price_ListToCustomers::getListForCustomer($customer['classId'], $customer['id'], $date);
                $customer['priceList'] = $customerListId ? '#' . price_Lists::getHandle($customerListId) : null;
                $customer['priceListId'] = $customerListId;
                // Основната валута зависи от датата (BGN до 2026, след това EUR)
                $customer['currency'] = acc_Periods::getBaseCurrencyCode($customer['date']);
            }
        }

        $productIds = $params['productIds'] ?? null;
        $codes = $params['codes'] ?? null;
        if ($productIds === null && $codes === null) {

            return self::getOneProductInfo($params['productId'] ?? null, $params['code'] ?? null, $listId, $priceAccess, $horizon, $customer, $packaging, $withBatches, $explainPrice);
        }

        if (($params['productId'] ?? null) !== null || trim((string) ($params['code'] ?? '')) !== '') {
            return aida_Commands::error('invalid_params', 'Supply either productId/code or productIds/codes, not both');
        }
        $productIds = array_values(array_unique((array) $productIds, SORT_REGULAR));
        $codes = array_values(array_unique((array) $codes, SORT_REGULAR));
        $total = count($productIds) + count($codes);
        if (!$total) {
            return aida_Commands::error('invalid_params', 'Supply productIds or codes');
        }
        if ($total > self::MAX_PRODUCTS) {
            return aida_Commands::error('invalid_params', 'At most ' . self::MAX_PRODUCTS . ' products per call, got ' . $total);
        }

        $products = array();
        foreach ($productIds as $productId) {
            $info = self::getOneProductInfo($productId, null, $listId, $priceAccess, $horizon, $customer, $packaging, $withBatches, $explainPrice);
            $products[] = isset($info['error']) ? array('productId' => $productId, 'error' => $info['error']['message']) : $info;
        }
        foreach ($codes as $code) {
            $code = is_scalar($code) ? (string) $code : '';
            $info = self::getOneProductInfo(null, $code, $listId, $priceAccess, $horizon, $customer, $packaging, $withBatches, $explainPrice);
            $products[] = array('requestedCode' => $code) + (isset($info['error']) ? array('error' => $info['error']['message']) : $info);
        }

        return array('products' => $products);
    }


    /**
     * Клиентът, количеството и датата за customerPrice; null без customer
     *
     * @param array $params
     * @return array|null
     */
    protected static function getCustomerContext($params)
    {
        $handle = $params['customer'] ?? null;
        $quantity = $params['quantity'] ?? null;
        $date = $params['priceDate'] ?? null;
        if (trim((string) $handle) === '') {
            if ($quantity !== null || ($date !== null && $date !== '')) {
                return aida_Commands::error('invalid_params', 'quantity and priceDate are for customerPrice; pass customer too');
            }

            return null;
        }

        // Само фирма или лице, чиято корица потребителят може да отвори
        $contragent = aida_utility_Handles::getFolderCover(trim($handle));
        if (isset($contragent->error)) {
            return aida_Commands::error('not_found', $contragent->error, array('reason' => $contragent->reason));
        }
        if (!cls::haveInterface('crm_ContragentAccRegIntf', $contragent->mvc)) {
            return aida_Commands::error('invalid_params', 'folderHandle must be the folder of a company or a person (#F...).', array('reason' => 'not_a_contragent'));
        }
        $classId = (int) $contragent->mvc->getClassId();
        $id = (int) $contragent->rec->id;

        $quantity = $quantity ?? 1;
        if (!is_finite((float) $quantity) || (float) $quantity <= 0) {
            return aida_Commands::error('invalid_params', 'quantity must be a positive number');
        }
        if ($date === null || $date === '') {
            $date = dt::today();
        } elseif (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return aida_Commands::error('invalid_params', 'priceDate must be a date YYYY-MM-DD');
        }

        return array(
            'classId' => $classId,
            'id' => $id,
            'folderId' => (int) ($contragent->folderRec->id ?? 0),
            'folderHandle' => $contragent->handle,
            'quantity' => (float) $quantity,
            'date' => $date,
            'listId' => aida_utility_CustomerListing::getListId($classId, $id),
        );
    }


    /**
     * Информация за един продукт по ид или по код/баркод/хендлър
     *
     * @param int|null    $requestedId
     * @param string|null $code
     * @param int|null    $listId - ценова политика за policyPrice
     * @param array       $priceAccess - видимост на всяко ценово поле за текущия потребител
     * @param string|null $horizon - дата, към която се дават наличностите, или null
     * @param array|null  $customer - клиентът за customerPrice (@see getCustomerContext)
     * @param string|null $packaging - име на опаковка, в която са цените и наличностите
     * @param bool        $withBatches - да се добавят ли наличностите по партиди
     * @param false|array $explainPrice - false или ['at' => дата/null]: как политиката образува цената
     * @return array
     */
    protected static function getOneProductInfo($requestedId, $code, $listId, $priceAccess, $horizon = null, $customer = null, $packaging = null, $withBatches = false, $explainPrice = false)
    {
        $productCode = trim(trim((string) ($code ?? '')), '#');
        if ($requestedId !== null) {
            if ($productCode !== '') {
                return aida_Commands::error('invalid_params', 'Supply either productId or code, not both');
            }
            if (!is_scalar($requestedId) || !ctype_digit((string) $requestedId) || (int) $requestedId < 1) {
                return aida_Commands::error('invalid_params', 'productId must be a positive integer');
            }
            $productRec = cat_Products::fetch((int) $requestedId);
            $productInfo = $productRec ? (object) array('productId' => $productRec->id, 'packagingId' => null) : null;
            $productCode = $productRec ? ($productRec->code ?: 'Art' . $productRec->id) : '';
        } else {
            if ($productCode === '') {
                return aida_Commands::error('invalid_params', 'Supply productId, productIds or code');
            }
            // С клиент кодът може да е техният от листа му („Ваш №“) - с опаковката от листа
            $listed = !empty($customer['listId']) ? aida_utility_CustomerListing::getLines($customer['listId'], null, $productCode) : array();
            if ($listed) {
                $productInfo = (object) array('productId' => $listed[0]->productId, 'packagingId' => $listed[0]->packagingId);
                $productCode = cat_Products::fetchField($listed[0]->productId, 'code') ?: 'Art' . $listed[0]->productId;
            } else {
                $productInfo = cat_Products::getByCode($productCode);
            }
        }
        if (empty($productInfo)) {
            // Без клиент кодът от поръчката му (неговият артикулен №) не може да се намери по листа
            if ($requestedId === null && !isset($customer)) {

                return aida_Commands::error('not_found', 'Product not found by our code or barcode. If it is the customer\'s own code, repeat with customer (#F...).');
            }

            return aida_Commands::error('not_found', 'Product not found');
        }

        // ид на продукт
        $productId = $productInfo->productId;
        if (!cat_Products::haveRightFor('single', $productId)) {
            return aida_Commands::error('forbidden', 'No access to this product');
        }

        // име на продукт
        $productName = cat_Products::getTitleById($productId);
        $productState = cat_Products::fetchField((int) $productId, 'state');
        $isPublic = cat_Products::fetchField((int) $productId, 'isPublic');

        $properties = array();
        foreach (aida_command_Products::PROPERTIES as $property) {
            if (cat_Products::fetchField((int) $productId, $property) == 'yes') $properties[] = $property;
        }

        // Основната мярка е допустима и без отделен запис в опаковките.
        $baseMeasureId = cat_Products::fetchField((int) $productId, 'measureId');
        $baseMeasureName = cat_UoM::getVerbal($baseMeasureId, 'name');
        $packagings = array($baseMeasureName => 1.0);
        $packagingIds = array(mb_strtolower((string) $baseMeasureName) => $baseMeasureId);
        $packagingDetails = array();
        $unitNetKg = false;
        $packQuery = cat_products_Packagings::getQuery();
        $packQuery->where(array('#productId = [#1#]', (int) $productId));
        $packQuery->show('packagingId,quantity,sizeWidth,sizeHeight,sizeDepth,tareWeight');
        while ($packRec = $packQuery->fetch()) {
            $packName = cat_UoM::getVerbal($packRec->packagingId, 'name');
            $packagings[$packName] = (float) $packRec->quantity;
            $packagingIds[mb_strtolower((string) $packName)] = $packRec->packagingId;

            $details = array();
            foreach (aida_command_Products::PACK_SIZE_FIELDS as $param => $field) {
                if (!empty($packRec->{$field})) {
                    $details[$param] = round(cat_UoM::convertValue($packRec->{$field}, 'm', 'cm'), 9);
                }
            }
            if (!empty($packRec->tareWeight)) {
                $details['tareKg'] = round((float) $packRec->tareWeight, 3);
            }
            if (!$details) continue;

            // Нетото е като в картата на артикула: теглото на мярката по количеството
            if ($unitNetKg === false) {
                try {
                    $unitNetKg = cat_Products::convertToUom($productId, 'kg');
                } catch (ErrorException $e) {
                    $unitNetKg = null;
                }
            }
            if (is_numeric($unitNetKg) && $unitNetKg > 0) {
                $details['netKg'] = round($unitNetKg * $packRec->quantity, 3);
            }
            $packagingDetails[$packName] = $details;
        }

        // опаковка: подадената по име, иначе тази на баркода
        $quantityInPack = 1;
        $packagingId = $productInfo->packagingId ?? null;
        if (isset($packaging)) {
            $packagingId = $packagingIds[mb_strtolower($packaging)] ?? null;
            if (!isset($packagingId)) {
                return aida_Commands::error('invalid_params', "No packaging '{$packaging}'; packagings: " . (implode(', ', array_keys($packagings)) ?: 'none'));
            }
        }
        $isPackaging = !empty($packagingId) && $packagingId != $baseMeasureId;
        if ($isPackaging) {
            $fetchedQuantity = cat_products_Packagings::getPack($productId, $packagingId, 'quantity');
            if (!empty($fetchedQuantity)) {
                $quantityInPack = $fetchedQuantity;
            }
        }
        
        // Запазваме числото за смятане на наличности и цени.
        $quantityInPackVerbal = str::getPlural($quantityInPack, $baseMeasureName);

        if ($isPackaging) {
            $measureId = $packagingId;
            $measureName = cat_UoM::getVerbal($measureId, 'name');
        } else {
            $measureId = $baseMeasureId;
            $measureName = $baseMeasureName;
        }
                
        // Същото право като за детайла "Наличности" в артикула.
        $stockAccess = store_Products::haveRightFor('list');
        $inStock = null;
        $quantitiesIds = array();
        if ($stockAccess && (!isset($horizon) || $withBatches)) {
            $quantitiesIds = store_Products::getQuantitiesByStore($productId);
        }
        if ($stockAccess && !isset($horizon)) {
            $inStock = array();
            foreach ($quantitiesIds as $id => $stock) {
                if ((float) $stock === 0.0) continue;
                $storeName = store_Stores::getTitlebyId($id, false);
                $inStock[$storeName] = $stock / $quantityInPack;
            }
        }

        // себестойност
        $primeCost = $priceAccess['primeCost']
            ? round(cat_Products::getPrimeCost($productId) * $quantityInPack, 6) : null;
        
        // каталожна цена
        $catalogId = price_ListRules::PRICE_LIST_CATALOG;
        $catalogPrice = $priceAccess['catalogPrice']
            ? round(price_ListRules::getPrice($catalogId, $productId) * $quantityInPack, 6) : null;

        // валута
        $currency = acc_periods::getBaseCurrencyCode();

        $returnArr = array(
            'productId'          => $productId,
            'handle'             => '#' . cat_Products::getHandle($productId),
            'productCode'        => $productCode,
            'productName'        => $productName,
            'state'              => $productState,
            'properties'         => $properties,
            'isStandard'         => ($isPublic == 'yes'),
            'measureName'        => $measureName,
            'isPackaging'        => $isPackaging,
            'quantityInPack'     => $quantityInPackVerbal,
            'packagings'         => $packagings,
            'packagingDetails'   => $packagingDetails,
        );
        // Генеричният е само заместител в рецепти и планове: не се влага и не се контира
        if (cat_Products::fetchField((int) $productId, 'generic') == 'yes') {
            $returnArr['generic'] = true;
        }
        // С хоризонт наличността е в stock, затова не се повтаря
        if (!isset($horizon)) {
            $returnArr['inStock'] = $inStock;
        }
        $returnArr += array(
            'stockAccess'        => $stockAccess,
            'catalogPrice'       => $catalogPrice,
            'primeCost'          => $primeCost,
            'priceAccess'        => $priceAccess,
            'currency'           => $currency
        ); 

        // Цена по подадената политика, изчислена от системата
        if (isset($listId)) {
            $policyPrice = $priceAccess['policyPrice'] ? price_ListRules::getPrice($listId, $productId) : null;
            $returnArr['priceList'] = '#' . price_Lists::getHandle($listId);
            $returnArr['policyPrice'] = isset($policyPrice) ? round($policyPrice * $quantityInPack, 6) : null;
            if ($explainPrice && $priceAccess['policyPrice']) {
                $returnArr['priceTrace'] = self::getPriceTrace($listId, $productId, $quantityInPack, $isPublic == 'yes', $explainPrice['at']);
            }
        }

        // Цената, която би получил ред на нова продажба към клиента
        if (isset($customer)) {
            $returnArr['customerPrice'] = $priceAccess['customerPrice']
                ? self::getCustomerPrice($productId, $packagingId, $quantityInPack, $isPublic, $customer) : null;
            if (!empty($customer['listId'])) {
                $listing = self::getCustomerListing($customer['listId'], $productId, $priceAccess['customerPrice']);
                if ($listing) $returnArr['customerListing'] = $listing;
            }
            if ($explainPrice && $priceAccess['customerPrice'] && !empty($customer['priceListId'])) {
                $returnArr['customerPriceTrace'] = self::getPriceTrace($customer['priceListId'], $productId, $quantityInPack, $isPublic == 'yes', $customer['date']);
            }
        }

        if (isset($horizon)) {
            $returnArr['stock'] = $stockAccess ? self::getStockAtHorizon($productId, $horizon, $quantityInPack) : null;
        }

        if ($withBatches) {
            if (!core_Packs::isInstalled('batch')) {
                $returnArr['batches'] = array('error' => 'Batches are not used in this system');
            } else {
                $returnArr['batches'] = ($stockAccess && batch_Items::haveRightFor('list'))
                    ? self::getBatchStock($productId, $quantitiesIds, $quantityInPack) : null;
            }
        }

        return $returnArr;
    }


    /**
     * Цената за клиент се вижда като в ред на нова негова продажба: достъп до папката,
     * право за продажба в нея и видими цени в редовете (ceo/seePriceSale, без noPrice - като в оферта)
     *
     * @param int $folderId
     * @return bool
     */
    protected static function canSeeCustomerPrice($folderId)
    {
        return doc_Folders::haveRightToFolder($folderId)
            && sales_Sales::haveRightFor('add', (object) array('folderId' => $folderId))
            && doc_plg_HidePrices::canSeePriceFields('sales_Quotations', null);
    }


    /**
     * Стъпките, по които политиката образува цената; цените на невидимите политики са скрити
     *
     * @param int   $listId
     * @param int   $productId
     * @param float $quantityInPack
     * @param bool  $isPublic
     * @param string|null $date - към края на тази дата или null за точно сега
     * @return array
     */
    protected static function getPriceTrace($listId, $productId, $quantityInPack, $isPublic, $date = null)
    {
        $res = array();
        if (!$isPublic) {
            $res['note'] = 'Made-to-order product: policies price it by surcharges on cost, not by rules';
        }
        $explained = price_ListRules::explainPrice($listId, $productId, $date);
        $res['priceAt'] = $explained['datetime'];
        foreach ($explained['steps'] as $step) {
            $row = array('priceList' => '#' . price_Lists::getHandle($step['listId']),
                'title' => price_Lists::getVerbal($step['listId'], 'title'), 'source' => $step['source']);
            if (!empty($step['variationId'])) {
                $row['variation'] = '#' . price_Lists::getHandle($step['variationId']) . ' ' . price_Lists::getVerbal($step['variationId'], 'title');
            }
            if (!empty($step['groupId'])) {
                $row['group'] = cat_Groups::getVerbal($step['groupId'], 'name');
            }
            foreach (array('validFrom', 'validUntil', 'calculation', 'currency', 'vat') as $field) {
                if (!empty($step[$field])) $row[$field] = $step[$field];
            }
            if (self::canSeePriceList($step['listId'])) {
                if (isset($step['discount'])) $row[$step['source'] == 'productRule' ? 'ruleDiscount' : 'margin'] = (float) $step['discount'];
                if (isset($step['rulePrice'])) $row['rulePrice'] = (float) $step['rulePrice'];
                $row['price'] = isset($step['price']) ? round($step['price'] * $quantityInPack, 6) : null;
            } else {
                $row['pricesHidden'] = true;
            }
            $res['steps'][] = $row;
        }

        return $res;
    }


    /**
     * Видимост на цените според документа и правилото на price_ListRules::canSeeRules().
     */
    protected static function canSeePriceList($listId)
    {
        $rec = price_Lists::fetch($listId);
        if (!$rec || !price_Lists::haveRightFor('single', $rec)) {
            return false;
        }

        return $rec->visiblePricesByAnyone == 'yes'
            || price_Lists::haveRightFor('edit', $rec)
            || doc_plg_HidePrices::canSeePriceFields('price_Lists', $rec);
    }


    /**
     * Текущите наличности по партиди и складове и частта без партида, в мярката на резултата
     *
     * @param int   $productId
     * @param array $quantitiesIds - наличност по склад (store_Products::getQuantitiesByStore)
     * @param float $quantityInPack
     *
     * @return array
     */
    protected static function getBatchStock($productId, $quantitiesIds, $quantityInPack)
    {
        $Def = batch_Defs::getBatchDef($productId);
        if (!is_object($Def)) {
            return array('type' => null);
        }
        $divider = $quantityInPack ?: 1;
        $template = batch_Templates::fetch(batch_Defs::fetchField(array('#productId = [#1#]', (int) $productId), 'templateId'));

        // Партидите само в складовете от наличностите (без закритите), за да се връзват сборовете
        $byStore = array();
        $query = batch_Items::getQuery();
        $query->where(array('#productId = [#1#] AND #quantity != 0', (int) $productId));
        $query->show('batch,storeId,quantity');
        $query->orderBy('quantity', 'DESC');
        while ($rec = $query->fetch()) {
            if (!array_key_exists($rec->storeId, $quantitiesIds)) continue;
            $byStore[$rec->storeId][$rec->batch] = (float) $rec->quantity;
        }

        $stores = array();
        $listed = $omitted = 0;
        foreach ($quantitiesIds as $storeId => $onHand) {
            $batches = $byStore[$storeId] ?? array();
            if ((float) $onHand === 0.0 && !$batches) continue;

            $rows = array();
            foreach ($batches as $batch => $quantity) {
                if ($listed >= self::MAX_BATCHES) {
                    $omitted++;
                    continue;
                }
                $rows[] = self::batchText($Def, $batch) + array('quantity' => round($quantity / $divider, 4));
                $listed++;
            }
            $stores[] = array(
                'store' => store_Stores::getTitleById($storeId, false),
                'onHand' => round($onHand / $divider, 4),
                'withoutBatch' => round(($onHand - array_sum($batches)) / $divider, 4),
                'batches' => $rows,
            );
        }

        $res = array('type' => is_object($template) ? $template->name : null, 'stores' => $stores);
        if ($omitted) {
            $res['batchesOmitted'] = $omitted;
        }

        return $res;
    }


    /**
     * Цената като в ред на нова продажба (price_ListToCustomers::getPriceInfo): последната валидна оферта
     * за количеството, иначе политиката на клиента или драйверът на нестандартния артикул
     *
     * @param int      $productId
     * @param int|null $packagingId
     * @param float    $quantityInPack
     * @param string   $isPublic
     * @param array    $customer - @see getCustomerContext
     * @return array
     */
    protected static function getCustomerPrice($productId, $packagingId, $quantityInPack, $isPublic, $customer)
    {
        $res = array(
            'customer' => $customer['folderHandle'],
            'priceList' => $customer['priceList'] ?? null,
            'date' => $customer['date'],
            'quantity' => $customer['quantity'],
        );
        if (cat_Products::fetchField((int) $productId, 'canSell') != 'yes') {
            return $res + array('error' => 'The product is not sellable');
        }

        // В основна валута без ДДС; количеството е в основна мярка, както в реда на продажбата
        $info = cls::get('price_ListToCustomers')->getPriceInfo($customer['classId'], $customer['id'], $productId, $packagingId,
            $customer['quantity'] * $quantityInPack, $customer['date'], 1, 'no');
        $price = isset($info->price) ? (float) $info->price : null;
        $discount = !empty($info->discount) ? (float) $info->discount : 0.0;
        $source = null;
        if (isset($price)) {
            // Само цената от оферта идва с нишката на офертата
            $source = isset($info->threadId) ? 'quotation' : (($isPublic == 'yes') ? 'priceList' : 'madeToOrder');
        }
        // Цената от оферта не зависи от политиката - без нея моделът не ги смесва
        if ($source === 'quotation') {
            unset($res['priceList']);
        }

        return $res + array(
            'source' => $source,
            'price' => isset($price) ? round($price * $quantityInPack, 6) : null,
            'discountPercent' => $discount ? round($discount * 100, 4) : null,
            'netPrice' => isset($price) ? round($price * (1 - $discount) * $quantityInPack, 6) : null,
            'currency' => $customer['currency'] ?? null,
            'vatIncluded' => false,
        );
    }


    /**
     * Редовете на артикула в листа на клиента по опаковка: техният код, цената (основна валута,
     * без ДДС, за опаковката), МКП и кратност в опаковката
     *
     * @param int  $listId
     * @param int  $productId
     * @param bool $withPrice - цената се вижда при същото право като customerPrice
     * @return array
     */
    protected static function getCustomerListing($listId, $productId, $withPrice)
    {
        $res = array();
        foreach (aida_utility_CustomerListing::getLines($listId, $productId) as $line) {
            $item = array('packaging' => cat_UoM::getVerbal($line->packagingId, 'name'));
            if (isset($line->theirCode)) $item['theirCode'] = $line->theirCode;
            if (isset($line->price) && $withPrice) $item['price'] = round($line->price, 6);
            if (isset($line->moq)) $item['moq'] = $line->moq;
            if (isset($line->multiplicity)) $item['multiplicity'] = $line->multiplicity;
            $res[] = $item;
        }

        return $res;
    }


    /**
     * Дата на хоризонта: точна (YYYY-MM-DD) или период от днес (3d, 2w, 1m)
     *
     * @param mixed  $value
     * @param string $today - днешна дата YYYY-MM-DD
     * @return array date или error
     */
    public static function parseHorizon($value, $today)
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        $error = array('error' => 'horizon must be a date YYYY-MM-DD (not before today) or a period like 3d, 2w, 1m');

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $value < $today) {
                return $error;
            }

            return array('date' => $value);
        }

        // 0d е днес - същото като днешната дата
        if (preg_match('/^(\d{1,3})\s*([dwm])$/i', $value, $m)) {
            $units = array('d' => 'days', 'w' => 'weeks', 'm' => 'months');
            $date = new DateTime($today);
            if (strtolower($m[2]) === 'm') {
                // Краят на месеца не прелива в следващия: 31.01 + 1m е последният ден на февруари
                $day = (int) $date->format('j');
                $date->modify('first day of this month')->modify('+' . (int) $m[1] . ' months');
                $date->setDate((int) $date->format('Y'), (int) $date->format('n'), min($day, (int) $date->format('t')));
            } else {
                $date->modify('+' . (int) $m[1] . ' ' . $units[strtolower($m[2])]);
            }

            return array('date' => $date->format('Y-m-d'));
        }

        return $error;
    }


    /**
     * Наличности към дата: наличност, запазено, очаквано и разполагаемо.
     * По склад за обикновен артикул, по еквивалент за генеричен (за него планирането не се води).
     */
    protected static function getStockAtHorizon($productId, $date, $quantityInPack)
    {
        $divider = $quantityInPack ?: 1;
        $values = function ($q, $ratio = 1) use ($divider) {
            return array(
                'onHand' => round(($q->quantity ?? 0) * $ratio / $divider, 4),
                'reserved' => round(($q->reserved ?? 0) * $ratio / $divider, 4),
                'expected' => round(($q->expected ?? 0) * $ratio / $divider, 4),
                'free' => round(($q->free ?? 0) * $ratio / $divider, 4),
            );
        };
        $isEmpty = function ($v) {
            return !$v['onHand'] && !$v['reserved'] && !$v['expected'];
        };

        $res = array('date' => $date);

        if (cat_Products::fetchField((int) $productId, 'generic') == 'yes') {
            $measureId = cat_Products::fetchField((int) $productId, 'measureId');
            $ids = planning_GenericMapper::getEquivalentProducts($productId, $productId, false);
            unset($ids[$productId]);
            $rows = array();
            $total = array('onHand' => 0, 'reserved' => 0, 'expected' => 0, 'free' => 0);
            foreach ($ids as $id) {
                // Съответствието допуска основна/допълнителна мярка и в двете посоки.
                $ratio = cat_Products::convertToUom($id, $measureId);
                if (!$ratio) {
                    $reverseRatio = cat_Products::convertToUom($productId, cat_Products::fetchField((int) $id, 'measureId'));
                    $ratio = $reverseRatio ? 1 / $reverseRatio : null;
                }
                if (!is_numeric($ratio) || !is_finite((float) $ratio) || $ratio <= 0) {
                    return array('date' => $date, 'error' => 'Cannot convert equivalent quantities to the product measure; stock total is unavailable');
                }
                $v = $values(store_Products::getQuantities($id, null, $date), $ratio);
                foreach ($total as $key => $sum) {
                    $total[$key] = round($sum + $v[$key], 4);
                }
                if (!$isEmpty($v)) {
                    $rows[] = array('handle' => '#' . cat_Products::getHandle($id), 'name' => cat_Products::getTitleById($id)) + $v;
                }
            }
            usort($rows, function ($a, $b) {
                return $b['free'] <=> $a['free'];
            });
            $res['equivalentsCount'] = count($ids);
            $res['equivalents'] = array_slice($rows, 0, self::MAX_EQUIVALENTS);
            $res['total'] = $total;

            return $res;
        }

        // Закритите складове с наличност или резерви също се показват, за да се връзва сборът с редовете
        $stores = store_Stores::getQuery();
        $stores->where("#state != 'rejected'");
        $stores->show('id,state');
        $rows = array();
        $sum = (object) array('quantity' => 0, 'reserved' => 0, 'expected' => 0, 'free' => 0);
        while ($store = $stores->fetch()) {
            $q = store_Products::getQuantities($productId, $store->id, $date);
            foreach ($sum as $key => $total) {
                $sum->{$key} = $total + ($q->{$key} ?? 0);
            }
            $v = $values($q);
            if (!$isEmpty($v)) {
                $row = array('store' => store_Stores::getTitlebyId($store->id, false)) + $v;
                if (($store->state ?? null) == 'closed') {
                    $row['closed'] = true;
                }
                $rows[] = $row;
            }
        }
        // Резервираното и очакваното без склад или в оттеглен склад е само в общия сбор - показва се отделно
        $all = store_Products::getQuantities($productId, null, $date);
        $rest = (object) array();
        foreach ($sum as $key => $total) {
            $rest->{$key} = ($all->{$key} ?? 0) - $total;
        }
        $restValues = $values($rest);
        if (!$isEmpty($restValues)) {
            $rows[] = array('store' => '(no or rejected warehouse)') + $restValues;
        }
        $res['stores'] = $rows;
        $res['total'] = $values($all);
        $res += self::getPlanSources($productId, $date, $divider);

        return $res;
    }


    /**
     * Документите зад очакваното и запазеното до датата: без тях сборът не казва дали идва
     * от заявка, от просрочена доставка или от активен документ.
     */
    protected static function getPlanSources($productId, $date, $divider)
    {
        $query = store_StockPlanning::getQuery();
        $query->where(array("#productId = [#1#] AND #date <= '[#2#]'", (int) $productId, $date . ' 23:59:59'));
        $query->orderBy('date', 'ASC');
        $today = dt::today();
        $plans = array();
        $more = 0;
        while ($rec = $query->fetch()) {
            $in = (float) ($rec->quantityIn ?? 0);
            $out = (float) ($rec->quantityOut ?? 0);
            if (!$in && !$out) continue;
            if (count($plans) >= self::MAX_PLAN_SOURCES) {
                $more++;
                continue;
            }
            $day = substr((string) ($rec->date ?? ''), 0, 10);
            $row = array('date' => $day);
            if ($in) $row['expected'] = round($in / $divider, 4);
            if ($out) $row['reserved'] = round($out / $divider, 4);
            $row['store'] = !empty($rec->storeId) ? store_Stores::getTitlebyId($rec->storeId, false) : null;
            $row += self::describePlanSource($rec->sourceClassId ?? null, $rec->sourceId ?? null);
            if ($day !== '' && $day < $today) $row['overdue'] = true;
            $plans[] = $row;
        }
        if (!$plans) return array();
        $res = array('plans' => $plans);
        if ($more) $res['plansMore'] = $more;

        return $res;
    }


    /** Документът източник на план: с манипулатор и състояние само при право да се види. */
    protected static function describePlanSource($classId, $id)
    {
        if (empty($classId) || empty($id)) return array('source' => null);
        try {
            $mvc = cls::get($classId);
        } catch (core_exception_Expect $e) {
            return array('source' => null);
        }
        $rec = cls::haveInterface('doc_DocumentIntf', $mvc) ? $mvc->fetch($id) : null;
        if (!$rec || !$mvc->haveRightFor('single', $rec)) {
            return array('source' => null, 'sourceType' => $mvc->className ?? null);
        }

        return array('source' => '#' . $mvc->getHandle($id), 'state' => $rec->state ?? null);
    }


    /**
     * Партидата като текст и отделно бележката за нея (изтекъл срок и др.), която иначе е само хинт
     *
     * @param batch_definitions_Proto $Def
     * @param string                  $batch
     *
     * @return array ['batch' => string] и 'note' => string, ако има бележка
     */
    public static function batchText($Def, $batch)
    {
        $notes = new ArrayObject();
        Mode::push('renderForLlm', true);
        Mode::push('llmHintNotes', $notes);
        try {
            $verbal = strip_tags((string) $Def->toVerbal($batch));
        } finally {
            Mode::pop('llmHintNotes');
            Mode::pop('renderForLlm');
        }

        $res = array('batch' => trim(html_entity_decode($verbal, ENT_QUOTES, 'UTF-8')));
        if (count($notes)) {
            $res['note'] = implode('; ', $notes->getArrayCopy());
        }

        return $res;
    }
}
