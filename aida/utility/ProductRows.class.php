<?php


/**
 * Няколко съществуващи артикула като редове на чернова или Заявка: продажба, покупка, оферта, складова разписка,
 * експедиционно нареждане, протокол за влагане или за връщане. Записват се през родните форми, с разписка за всеки ред от източника.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ProductRows
{
    const MAX_ROWS = 50;


    /**
     * Добавя редове през стандартните форми и връща резултат според правата за документа.
     *
     * @param array $args
     * @param array $context rowImports: класът с разписките, които пазят от повторен запис; stopAt; identity
     *
     * @return array
     */
    public static function create($args, $context)
    {
        $handle = $args['docHandle'] ?? null;
        $rows = $args['rows'] ?? null;
        if (!is_string($handle) || !is_array($rows) || !$rows || count($rows) > self::MAX_ROWS) {
            return self::refuse('Provide docHandle and 1 to 50 rows.', 'invalid_params');
        }
        $imports = $context['rowImports'] ?? null;
        if (!$imports) return self::refuse('Adding several products at once is not available in this installation. Add the rows one by one.', 'not_available');
        // Reject malformed/duplicate keys before any write in this batch.
        $keys = array();
        foreach ($rows as $row) {
            $key = is_array($row) ? ($row['rowKey'] ?? null) : null;
            if (!is_string($key) || !preg_match('/^[A-Za-z0-9_.:#-]{1,128}$/D', $key) || isset($keys[$key])) {
                return self::refuse('Every row needs a unique, stable rowKey (1-128 ASCII letters, digits or _ . : # -).', 'invalid_params');
            }
            $keys[$key] = true;
        }
        $resolved = aida_utility_Handles::getDocument($handle);
        if (isset($resolved->error)) return self::refuse($resolved->error, $resolved->reason ?? 'missing_document');
        $mvc = $resolved->mvc ?? null;
        $types = array('sales_Sales' => 'sales_SalesDetails', 'purchase_Purchases' => 'purchase_PurchasesDetails',
            'sales_Quotations' => 'sales_QuotationsDetails', 'purchase_Quotations' => 'purchase_QuotationDetails',
            'store_Receipts' => 'store_ReceiptDetails', 'store_ShipmentOrders' => 'store_ShipmentOrderDetails',
            'planning_ConsumptionNotes' => 'planning_ConsumptionNoteDetails', 'planning_ReturnNotes' => 'planning_ReturnNoteDetails');
        $masterType = is_object($mvc) ? get_class($mvc) : '';
        if (!isset($types[$masterType])) {
            return self::refuse('Only Sales, Purchases, Quotations, Warehouse receipts, Shipment orders, Consumption notes and Return notes are supported. Use the generic detail tools for other documents.', 'unsupported');
        }
        $isQuotation = $mvc instanceof deals_QuotationMaster;
        $masterRec = $resolved->doc->fetch();
        $containerId = $masterRec->containerId ?? null;
        // Заявката се отваря за всеки ред поотделно (виж aida_utility_PendingEdit)
        if (!in_array($masterRec->state ?? null, array('draft', 'pending'), true) || !$containerId) {
            return self::refuse('The document must be an existing draft or request (Заявка).', 'state_not_editable');
        }
        // Партидите се записват само за документ със склад
        $storeField = $mvc->storeFieldName ?? null;
        $storeId = $storeField ? ($masterRec->{$storeField} ?? null) : null;
        // Откъде излиза партидата (null при входящ ред) - наличността ѝ се проверява там
        $outStoreId = ((cls::get($types[$masterType])->batchMovementDocument ?? 'out') === 'out') ? $storeId : null;
        if ($masterType === 'planning_ReturnNotes') {
            // Детайлното връщане изписва от незавършеното производство, сумарното само внася в склада
            $outStoreId = (($masterRec->useResourceAccounts ?? null) == 'yes') ? batch_Items::WORK_IN_PROGRESS_ID : null;
        }
        // Наличността се гледа към вальора, като при ръчното разписване на партиди
        $valiorFld = $mvc->valiorFld ?? null;
        $stockDate = $valiorFld ? ($masterRec->{$valiorFld} ?? null) : null;
        // Протоколите за влагане и връщане нямат цена и отстъпка на реда
        $hasPrices = !in_array($masterType, array('planning_ConsumptionNotes', 'planning_ReturnNotes'), true);
        // Сделките предлагат само артикулите, достъпни за контрагента на папката
        $folderId = ($mvc instanceof deals_DealMaster) ? ($masterRec->folderId ?? null) : null;
        $handle = '#' . $mvc->getHandle($masterRec);
        $detailType = $types[$masterType];
        $allowed = aida_utility_RowEdit::getDocDetailTypes($handle);
        if (!isset($allowed[$detailType])) return self::refuse('The executing user cannot add product rows to this document.', 'no_rights');
        $listing = self::getListing($detailType, $masterRec);

        // Serialize batches for this master. A pending receipt also blocks replay after lock expiry.
        $lock = 'aiDealDetails:' . $containerId;
        if (!core_Locks::obtain($lock, 300, 1, 1)) return self::refuse('Another import is working on this document. Retry the same row keys later.', 'busy');
        try {
            $results = array();
            $stopAt = $context['stopAt'] ?? microtime(true) + 180;
            $results = aida_utility_RowEdit::withDetailBatch($mvc, $resolved->masterId, function () use ($rows, $resolved, $stopAt, $handle, $detailType, $containerId, $storeId, $outStoreId, $folderId, $isQuotation, $listing, $hasPrices, $stockDate, $imports) {
                $results = array();
                $rowSeconds = 0;
                foreach ($rows as $row) {
                    if (microtime(true) + $rowSeconds >= $stopAt) {
                        $results[] = array('rowKey' => $row['rowKey'], 'status' => 'not_saved', 'reason' => 'time_budget',
                            'message' => 'Not started: batch time budget reached. Continue with this same rowKey only; saved rows remain in the document.');
                        continue;
                    }
                    // Recheck the state between rows; this tool never activates or reopens a document.
                    $current = $resolved->doc->fetch();
                    if (!in_array($current->state ?? null, array('draft', 'pending'), true)) {
                        $results[] = array('rowKey' => $row['rowKey'], 'status' => 'not_saved', 'message' => 'The document is no longer a draft or request.');
                        continue;
                    }
                    $started = microtime(true);
                    $results[] = self::createRow($handle, $detailType, $resolved->masterId ?? null, $containerId, $storeId, $outStoreId, $row, $imports, $folderId, $isQuotation, $listing, $hasPrices, $stockDate);
                    $rowSeconds = max($rowSeconds, microtime(true) - $started);
                }
                return $results;
            });
            // Ред, записан без поисканата партида, не е довършен
            $done = 0;
            $canSeePrices = doc_plg_HidePrices::canSeePriceFields($mvc, $masterRec);
            foreach ($results as $key => $res) {
                // Разписките пазят пълния резултат, а видимостта се определя от текущите права.
                if (!$canSeePrices) {
                    unset($results[$key]['price'], $results[$key]['discount']);
                }
                if (in_array($res['status'], array('saved', 'already_saved'), true) && ($res['batchSaved'] ?? true) !== false) $done++;
            }
            $counts = array_count_values(array_column($results, 'status'));
            $res = array('docHandle' => $handle, 'complete' => count($results) === $done, 'counts' => $counts, 'rows' => $results);
            if (!empty($counts['saved']) && ($request = aida_utility_PendingEdit::describe($mvc, $resolved->masterId, array(aida_utility_DocumentAuthor::getAidaId($context['identity'] ?? array()))))) {
                $res['request'] = $request;
            }

            return $res;
        } finally {
            core_Locks::release($lock);
        }
    }


    protected static function createRow($handle, $detailType, $masterId, $containerId, $storeId, $outStoreId, $row, $imports, $folderId = null, $isQuotation = false, $listing = null, $hasPrices = true, $stockDate = null)
    {
        $result = array('rowKey' => $row['rowKey'], 'status' => 'not_saved');
        $receipt = null;
        $write = array('status' => 'not_saved');
        try {
            $prepared = self::prepareRow($row, $storeId, $outStoreId, $folderId, $isQuotation, $listing, $hasPrices, $stockDate);
            if (isset($prepared['error'])) return $result + $prepared;
            $params = $prepared['params'];
            $batch = $prepared['batch'] ?? null;
            // Партидата влиза в отпечатъка само когато е подадена, за да важат старите разписки
            $hashData = isset($batch) ? $params + array('batch' => $batch) : $params;
            $hash = hash('sha256', json_encode($hashData, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
            $rowKeyHash = hash('sha256', $row['rowKey']);
            $receipt = $imports::fetch(array("#containerId = [#1#] AND #rowKeyHash = '[#2#]'", $containerId, $rowKeyHash), '*', false);
            if ($receipt && ($receipt->state ?? null) !== 'not_saved') {
                if (($receipt->paramsHash ?? '') !== $hash) {
                    return array('rowKey' => $row['rowKey'], 'status' => 'conflict', 'message' => 'This key was used with different values. Inspect the existing row; do not use a new key to repeat an uncertain write.');
                }
                if (($receipt->state ?? null) !== 'saved') {
                    return array('rowKey' => $row['rowKey'], 'status' => 'uncertain', 'message' => 'An earlier save may have completed. Inspect the document before any retry or replacement.');
                }
                $Detail = cls::get($detailType);
                $saved = $Detail->fetch($receipt->detailId ?? null);
                $masterKey = $Detail->masterKey ?? '';
                if (!$saved || !$masterKey || ($saved->{$masterKey} ?? null) != $masterId
                    || ($saved->productId ?? null) != $params['productId'] || ($saved->packagingId ?? null) != $params['packagingId']
                    || abs((float) ($saved->quantity ?? 0) - $params['packQuantity'] * (float) ($saved->quantityInPack ?? 0)) > 0.000001
                    || (isset($params['optional']) && ($saved->optional ?? 'no') !== $params['optional'])) {
                    return array('rowKey' => $row['rowKey'], 'status' => 'conflict', 'message' => 'The saved row was removed or changed. It will not be recreated automatically.');
                }
                $prior = (array) ($receipt->result ?? array());
                $prior['status'] = 'already_saved';
                if (isset($batch)) {
                    // Партидата е част от заявката: сверява се и тя, не само редът
                    $matches = self::matchesSavedBatch($Detail, $receipt->detailId, $batch, (float) ($saved->quantity ?? 0));
                    if ($matches) {
                        unset($prior['batchSaved'], $prior['hint']);
                    } elseif ($matches === false || ($prior['batchSaved'] ?? true) !== false) {
                        return array('rowKey' => $row['rowKey'], 'status' => 'conflict', 'detailId' => (int) $receipt->detailId,
                            'message' => 'The saved row has other batches than requested. Inspect it with ' . aida_Commands::name('batches.getRows') . '; it will not be changed automatically.');
                    }
                }
                return $prior;
            }
            $receipt = $receipt ?: new stdClass();
            $receipt->containerId = $containerId;
            $receipt->rowKey = $row['rowKey'];
            $receipt->rowKeyHash = $rowKeyHash;
            $receipt->paramsHash = $hash;
            $receipt->detailType = $detailType;
            $receipt->state = 'pending';
            // Persist intent before entering save: a crash cannot cause a blind duplicate retry.
            expect($imports::save($receipt), 'Cannot persist import receipt');
            $added = aida_utility_RowEdit::addRow($handle, $detailType, $params, $row['force'] ?? false, $write, $batch, $prepared['recProps'] ?? array());
            $result['status'] = $write['status'] ?? 'uncertain';
            $result['productId'] = $params['productId'];
            $result['packagingId'] = $params['packagingId'];
            $result['quantity'] = $params['packQuantity'];
            if (isset($params['packPrice'])) $result['price'] = (float) $params['packPrice'];
            if (isset($params['discount'])) $result['discount'] = (float) $params['discount'];
            foreach (array('priceFrom', 'theirCode', 'listingHint') as $key) {
                if (isset($prepared[$key])) $result[$key] = $prepared[$key];
            }
            if (isset($batch)) $result['batch'] = $row['batch'];
            $result['message'] = aida_utility_RowEdit::getAddMessage($added, 'retry this rowKey');
            if (isset($added['redirect'])) $result['redirectUrl'] = $added['redirect']['url'];
            if (!empty($write['id'])) $result['detailId'] = $write['id'];

            // Нов ред в оферта взема отстъпката на другите редове - моделът трябва да я види (сесия 834)
            if (!isset($params['discount']) && $result['status'] === 'saved' && !empty($write['id'])) {
                $savedRow = cls::get($detailType)->fetch($write['id']);
                if (is_object($savedRow) && !empty($savedRow->discount)) {
                    $result['discount'] = round($savedRow->discount * 100, 2);
                    $result['discountHint'] = 'Default discount taken from the document; edit the row if it is not wanted.';
                }
            }
            if (isset($batch) && $result['status'] === 'saved' && !isset($write['batch'])) {
                $result['batchSaved'] = false;
                $result['hint'] = 'The row was saved without its batch. Set it with ' . aida_Commands::name('batches.getRows') . ' and ' . aida_Commands::name('batches.setRow') . '; do not add the row again.';
            }
            if ($result['status'] === 'not_saved') {
                $result['hint'] = 'Correct the reported values and retry this rowKey with ' . aida_Commands::name('documents.addProducts') . ' (force=true only to accept a reported warning). If more fields are needed, use ' . aida_Commands::name('documents.getRowForm') . ' and the generic detail tools for this row.';
            }
            $receipt->state = $result['status'];
            $receipt->detailId = $write['id'] ?? null;
            $receipt->result = $result;
            expect($imports::save($receipt), 'Cannot persist import result');
            return $result;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            // A persisted pending receipt is deliberately retained if writing its outcome failed.
            $result['status'] = !empty($write['id']) ? 'saved' : ($write['status'] ?? 'uncertain');
            if ($receipt && !empty($receipt->id) && ($receipt->state ?? null) === 'pending') $result['status'] = 'uncertain';
            if (!empty($write['id'])) $result['detailId'] = $write['id'];
            $result['message'] = 'Import interrupted. Inspect this row before retrying; previously saved rows remain in the document.';
            return $result;
        }
    }


    protected static function prepareRow($row, $storeId = null, $outStoreId = null, $folderId = null, $isQuotation = false, $listing = null, $hasPrices = true, $stockDate = null)
    {
        $unknown = array_diff(array_keys($row), array('rowKey', 'productCode', 'packaging', 'quantity', 'price', 'discount', 'batch', 'optional', 'force'));
        if ($unknown) return array('error' => 'Unsupported row fields: ' . implode(', ', $unknown) . '. Use the generic detail workflow for additional fields.');
        if (!$hasPrices && (isset($row['price']) || isset($row['discount']))) {
            return array('error' => 'Consumption and return note rows have no price or discount; omit them.');
        }
        $optional = $row['optional'] ?? null;
        if ($optional !== null && (!$isQuotation || !is_bool($optional))) {
            return array('error' => 'optional is a boolean and only applies to quotation rows.');
        }
        $code = $row['productCode'] ?? null;
        $unit = $row['packaging'] ?? null;
        $quantity = $row['quantity'] ?? null;
        if (!is_string($code) || trim($code) === '' || !is_string($unit) || trim($unit) === ''
            || !(is_int($quantity) || is_float($quantity)) || !is_finite((float) $quantity) || $quantity <= 0
            || (isset($row['force']) && !is_bool($row['force']))) {
            return array('error' => 'Provide productCode and packaging as strings, a positive numeric quantity and optional boolean force.');
        }
        // Цена и отстъпка само когато източникът или потребителят ги определя; иначе редът взима ценовата политика
        $price = $row['price'] ?? null;
        $discount = $row['discount'] ?? null;
        if ($price !== null && (!(is_int($price) || is_float($price)) || !is_finite((float) $price) || $price < 0)) {
            return array('error' => 'price must be a non-negative number per packaging unit in the document currency; omit it to apply the price policy.');
        }
        if ($discount !== null && (!(is_int($discount) || is_float($discount)) || !is_finite((float) $discount) || $discount < 0 || $discount > 100)) {
            return array('error' => 'discount must be a percent between 0 and 100.');
        }
        // Приема и хендлъра #Art123, както другите инструменти за артикули
        $lookupCode = trim(ltrim(trim($code), '#'));
        // getByCode() изисква код, различен от празен низ и "0".
        if ($lookupCode === '' || $lookupCode === '0') {
            return array('error' => 'Invalid productCode. Provide a product code, a packaging barcode or a full handle such as #Art123.');
        }
        $product = cat_Products::getByCode($lookupCode);
        $productId = $product->productId ?? null;
        if (!$productId) return array('error' => 'Unknown product code: ' . $code);
        $rec = cat_Products::fetch($productId);
        // Преди състоянието: повторното активиране не помага за артикул на друг контрагент
        if ($folderId) {
            $query = cat_Products::getQuery();
            $query->where(array("#id = '[#1#]'", $productId));
            cat_products_SharedInFolders::limitQuery($query, $folderId);
            if (!$query->count()) {
                return array('error' => "The product is a custom product of another counterparty and is not offered in this deal's folder. Reopening it does not help; create a new product with the same parameters in this folder and link it to the original.");
            }
        }
        if (($rec->generic ?? null) === 'yes') return array('error' => 'The product is generic; choose a concrete product.');
        if (($rec->state ?? null) === 'closed') return array('error' => 'The product is closed. Reopen it with ' . aida_Commands::name('documents.changeState') . ' when the user asked for this product, then retry this rowKey.');
        if (($rec->state ?? null) !== 'active') return array('error' => 'The product is not active (state: ' . ($rec->state ?? '') . ').');
        // Do not pass the requested ID as exPackId: getPacks can include a closed pack that way.
        $packs = cat_Products::getPacks($productId);
        $matches = array();
        $needle = mb_strtolower(trim($unit));
        foreach ($packs as $id => $label) {
            $measure = cat_UoM::fetch($id);
            if (!$measure || ($measure->state ?? null) === 'closed') { unset($packs[$id]); continue; }
            $names = array((string) $id, (string) $label, $measure->name ?? '', $measure->shortName ?? '', $measure->sysId ?? '');
            $names = array_merge($names, explode('|', $measure->sinonims ?? ''));
            // И преведените имена, които се виждат в данните на артикула
            $names[] = (string) cat_UoM::getVerbal($measure, 'name');
            $names[] = (string) cat_UoM::getVerbal($measure, 'shortName');
            foreach ($names as $name) {
                if ($needle === mb_strtolower(trim($name))) { $matches[$id] = $id; break; }
            }
        }
        if (count($matches) !== 1) return array('error' => 'Packaging is not uniquely recognized for this product. Choose an allowed ID without converting the quantity.', 'packagingOptions' => $packs);
        $packagingId = (int) reset($matches);
        if (!empty($product->packagingId) && (int) $product->packagingId !== $packagingId) {
            return array('error' => 'The code identifies a different packaging. Clarify the source unit; no automatic conversion was made.', 'codePackagingId' => (int) $product->packagingId);
        }
        $params = array('productId' => (int) $productId, 'packagingId' => $packagingId, 'packQuantity' => (float) $quantity);
        // Формата чете стойностите като въведени от потребител: цената с точка, отстъпката в проценти
        if ($price !== null) $params['packPrice'] = self::formatNumber($price);
        if ($discount !== null) $params['discount'] = self::formatNumber($discount);
        // Офертите имат задължителни и опционални редове, както двата бутона в изгледа
        if ($isQuotation) $params['optional'] = $optional ? 'yes' : 'no';
        $res = array();

        // Ред от листа на контрагента - като бутона „Списък“: цената, МКП и кратността са от листа
        if (isset($listing)) {
            $line = aida_utility_CustomerListing::getLine($listing['listId'], $productId, $packagingId);
            if ($line) {
                if (isset($line->multiplicity) && core_Math::fmod((float) $quantity, $line->multiplicity) != 0) {
                    $multiple = self::formatNumber($line->multiplicity);
                    if (!haveRole('salesMaster,ceo')) {
                        return array('error' => "The listing requires a quantity in multiples of {$multiple} in this packaging.");
                    }
                    if (empty($row['force'])) {
                        return array('error' => "Warning: the quantity is not a multiple of {$multiple}, as the listing requires. The row was not saved; retry this rowKey with force=true only if the user accepts it.");
                    }
                }
                if ($price === null && isset($line->price)) {
                    $vat = cat_Products::getVat($productId, $listing['valior'], $listing['vatExceptionId']);
                    $params['packPrice'] = self::formatNumber(deals_Helper::getDisplayPrice($line->price, $vat, $listing['currencyRate'], $listing['chargeVat']));
                    $res['priceFrom'] = 'listing';
                }
                // МКП на листа е в опаковката на реда, а формата го сравнява в основна мярка
                if (isset($line->moq)) {
                    $pack = cat_products_Packagings::getPack($productId, $packagingId);
                    $res['recProps'] = array('_moq' => $line->moq * (is_object($pack) && !empty($pack->quantity) ? $pack->quantity : 1));
                }
                if (isset($line->theirCode)) $res['theirCode'] = $line->theirCode;
            } elseif ($lines = aida_utility_CustomerListing::getLines($listing['listId'], $productId)) {
                $listed = array();
                foreach ($lines as $other) {
                    $listed[] = cat_UoM::getVerbal($other->packagingId, 'name') . (isset($other->theirCode) ? " (their code {$other->theirCode})" : '');
                }
                $res['listingHint'] = 'The listing has this product only as ' . implode(', ', $listed) . '; rows in another packaging show no their code and do not take the listing price and MOQ.';
            }
        }
        $res = array('params' => $params) + $res;

        $batch = $row['batch'] ?? null;
        if ($batch !== null) {
            $batch = self::prepareBatch($batch, $productId, $packagingId, (float) $quantity, $storeId, $outStoreId, !empty($row['force']), $stockDate);
            if (is_array($batch)) return $batch;
            $res['batch'] = $batch;
        }

        return $res;
    }


    /**
     * Листът на контрагента за редовете на продажба или покупка и данните за цената в документа
     *
     * @param string   $detailType
     * @param stdClass $masterRec
     *
     * @return array|null
     */
    protected static function getListing($detailType, $masterRec)
    {
        // Бутонът „Списък“ е само в продажбите и покупките
        if (!in_array($detailType, array('sales_SalesDetails', 'purchase_PurchasesDetails'), true)) {

            return null;
        }
        $listId = aida_utility_CustomerListing::getListId($masterRec->contragentClassId ?? null, $masterRec->contragentId ?? null, $detailType === 'purchase_PurchasesDetails');
        if (!$listId) {

            return null;
        }

        return array(
            'listId' => $listId,
            'valior' => $masterRec->valior ?? null,
            'currencyRate' => !empty($masterRec->currencyRate) ? $masterRec->currencyRate : 1,
            'chargeVat' => $masterRec->chargeVat ?? 'no',
            'vatExceptionId' => !empty($masterRec->threadId) ? cond_VatExceptions::getFromThreadId($masterRec->threadId) : null,
        );
    }


    /**
     * Сверява партидата и количеството в основна мярка за всяко движение на реда.
     *
     * @return bool|null null, ако за реда още няма разписана партида
     */
    protected static function matchesSavedBatch($Detail, $detailId, $batch, $quantity)
    {
        $totals = array();
        $query = batch_BatchesInDocuments::getQuery();
        $query->where(array('#detailClassId = [#1#] AND #detailRecId = [#2#]', $Detail->getClassId(), $detailId));
        while ($rec = $query->fetch()) {
            if ((string) $rec->batch !== (string) $batch) return false;
            $totals[$rec->operation] = ($totals[$rec->operation] ?? 0) + $rec->quantity;
        }
        if (!$totals) return null;

        // Както при saveBatches(), движение има само за операция със склад.
        $operations = array_filter($Detail->getRowInfo($detailId)->operation ?? array());
        if (count($operations) !== count($totals)) return false;
        foreach ($totals as $operation => $total) {
            if (!isset($operations[$operation]) || abs($total - $quantity) > 0.000001) return false;
        }

        return true;
    }


    /**
     * Проверява подадената партида по вида на артикула и я връща нормализирана
     *
     * @return string|array нормализираната партида или грешка
     */
    protected static function prepareBatch($batch, $productId, $packagingId, $quantity, $storeId, $outStoreId, $force, $stockDate = null)
    {
        if (!is_string($batch) || trim($batch) === '') {
            return array('error' => 'batch must be a non-empty string; omit it when the source gives no batch.');
        }
        if (!core_Packs::isInstalled('batch')) {
            return array('error' => 'Batches are not used in this system; omit batch.');
        }
        if (empty($storeId)) {
            return array('error' => 'The document has no warehouse, so a batch cannot be recorded. Omit batch or set the warehouse first.');
        }
        $Def = batch_Defs::getBatchDef($productId);
        if (!is_object($Def)) {
            return array('error' => 'The product has no batch type. Omit batch, or give the product a type with ' . aida_Commands::name('batches.setDefinition') . ' first.');
        }
        if ($Def instanceof batch_definitions_Serial) {
            return array('error' => 'Serial numbers are assigned in the row UI (Партиди); omit batch for this row.');
        }
        $pack = cat_products_Packagings::getPack($productId, $packagingId);
        $quantityInPack = is_object($pack) && !empty($pack->quantity) ? $pack->quantity : 1;
        $msg = null;
        if (!$Def->isValid(trim($batch), $quantity * $quantityInPack, $msg)) {
            return array('error' => "Batch '{$batch}' is not valid for the product's batch type: " . aida_utility_Text::plain(tr((string) $msg)));
        }

        $batch = $Def->normalize(trim($batch));

        // Изходящата партида трябва да е налична там, откъдето излиза - като при ръчното разписване
        if (isset($outStoreId) && !$force) {
            $inStore = batch_Items::getBatchQuantitiesInStore($productId, $outStoreId, $stockDate, null, array(), true);
            if (($inStore[$batch] ?? 0) < $quantity * $quantityInPack) {
                $place = ($outStoreId == batch_Items::WORK_IN_PROGRESS_ID) ? 'work in progress' : 'the warehouse';
                $place .= empty($stockDate) ? '' : " on the document date {$stockDate}";
                $unknown = aida_utility_RowBatches::getUnknownBatchNote($productId, $batch);
                return array('error' => "Warning: batch '{$batch}' has less in {$place} than the row quantity.{$unknown} The row was not saved; retry this rowKey with force=true only if the user accepts it.",
                    'batchInStore' => (float) ($inStore[$batch] ?? 0));
            }
        }

        return $batch;
    }


    /**
     * Число за вход във формата: без експонента, без излишни нули, с десетична точка
     *
     * @param int|float $value
     *
     * @return string
     */
    protected static function formatNumber($value)
    {
        $text = rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');

        return $text === '' || $text === '-0' ? '0' : $text;
    }


    /** Отказ на цялата заявка с причината */
    protected static function refuse($message, $reason)
    {
        return array('error' => $message, 'reason' => $reason);
    }
}
