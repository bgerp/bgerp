<?php


/**
 * Отнасяне на разходи от редовете на документ към разходен обект - логиката на „Отнасяне на разходи“ (acc_CostAllocations).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_ExpenseAllocation
{
    /**
     * Проверява, добавя, сменя или премахва отнасянията на редовете на документ
     *
     * @param array $params - docHandle; costObjectHandle с rows, allocationBy, allocationFilter, products; change; remove; confirmWarnings
     * @return array
     */
    public static function allocate($params)
    {
        $params = (array) $params;
        if (!core_Packs::isInstalled('acc')) return self::error('unsupported', 'Accounting is not installed.');

        $doc = self::resolveDoc($params['docHandle'] ?? null);
        if (isset($doc['error'])) return $doc;

        $hasAdd = trim((string) ($params['costObjectHandle'] ?? '')) !== '';
        if (!$hasAdd && !countR($params['change'] ?? null) && !countR($params['remove'] ?? null)) return self::describe($doc);

        $lock = "aida_expense_allocation_{$doc['rec']->containerId}";
        if (!core_Locks::obtain($lock, 60, 10, 1)) return self::error('busy', 'The cost allocation of this document is being changed. Read it again before retrying.');
        try {
            $state = self::describe($doc);
            $plan = self::plan($doc, $params, $hasAdd);
            if (isset($plan['error'])) return $plan + $state;

            if (countR($plan['warnings']) && empty($params['confirmWarnings'])) {
                return array('needsConfirmation' => true, 'warnings' => $plan['warnings']) + $state;
            }

            // Премахването е първо, за да освободи количеството за смените и новите
            $done = array('removed' => array(), 'changed' => array(), 'added' => array());
            foreach ($plan['remove'] as $rec) {
                acc_CostAllocations::delete($rec->id);
                $done['removed'][] = (int) $rec->id;
            }
            foreach ($plan['change'] as $rec) {
                acc_CostAllocations::save($rec);
                $done['changed'][] = self::savedRow($rec);
            }
            foreach ($plan['add'] as $rec) {
                acc_CostAllocations::save($rec);
                $done['added'][] = self::savedRow($rec);
            }
        } finally {
            core_Locks::release($lock);
        }
        aida_utility_DocumentState::forgetRecords();

        $res = array('success' => true) + array_filter($done, 'countR')
            + array('reposted' => in_array($doc['rec']->state, array('active', 'closed'), true)) + self::describe($doc);
        if (countR($plan['warnings'])) $res['acceptedWarnings'] = $plan['warnings'];

        return $res;
    }


    /**
     * Документът, чиито редове носят разхода
     */
    protected static function resolveDoc($handle)
    {
        if (!is_string($handle) || trim($handle) === '') return self::error('invalid_handle', 'A document handle is required.');
        $resolved = aida_utility_Handles::getDocument($handle);
        $mvc = empty($resolved->error) ? ($resolved->mvc ?? null) : null;
        $rec = $mvc ? $mvc->fetch($resolved->masterId ?? null, '*', false) : null;
        if (empty($rec->containerId) || !$mvc->haveRightFor('single', $rec)) return self::error('no_access', 'Document not found or not accessible.');

        $docHandle = '#' . $mvc->getHandle($rec->id);
        $details = array();
        foreach (arr::make($mvc->details ?? null, true) as $class) {
            if (!cls::load($class, true)) continue;
            $Detail = cls::get($class);
            if ($Detail instanceof core_Detail && $Detail->hasPlugin('acc_plg_ExpenseAllocation')) {
                $details[] = $Detail;
            }
        }
        if (!countR($details)) return self::error('not_supported', "Costs cannot be allocated from the rows of {$docHandle}; allocation is made from purchases, acceptance protocols, receipts, shipment orders and advance reports.");

        return array('mvc' => $mvc, 'rec' => $rec, 'docHandle' => $docHandle, 'details' => $details);
    }


    /**
     * Перото на разходния обект по хендъла на документа
     */
    protected static function resolveCostObject($handle)
    {
        try {
            $cDoc = doc_Containers::getDocumentByHandle(ltrim(trim((string) $handle), '#'));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $cDoc = null;
        }
        if (!$cDoc || !$cDoc->haveRightFor('single')) return self::error('invalid_cost_object', "{$handle} was not found or is not accessible.");

        $cHandle = '#' . $cDoc->getHandle();
        if (!acc_Items::isItemInList($cDoc->getInstance(), $cDoc->that, 'costObjects')) {
            return self::error('not_cost_object', "{$cHandle} is not a cost object; make it one with " . aida_Commands::name('documents.changeState') . ' action makeCostObject first.');
        }

        return array('itemRec' => acc_Items::fetchItem($cDoc->getInstance(), $cDoc->that), 'handle' => $cHandle);
    }


    /**
     * Всички записи за премахване, смяна и добавяне, проверени преди първия запис
     *
     * @return array remove, change, add, warnings - или грешка
     */
    protected static function plan($doc, $params, $hasAdd)
    {
        $rows = self::collectRows($doc);
        $existing = self::existingAllocations($doc);
        $plan = array('remove' => array(), 'change' => array(), 'add' => array(), 'warnings' => array());

        // Отнесеното по ред след всички промени, за проверката на максималното к-во
        $allocated = array();
        foreach ($rows as $detailId => $row) {
            $allocated[$detailId] = $row['allocated'];
        }

        $touched = array();
        foreach ((array) ($params['remove'] ?? array()) as $allocationId) {
            $aRec = $existing[(int) $allocationId] ?? null;
            if (!$aRec) return self::error('invalid_allocation_id', "Allocation {$allocationId} is not an allocation of {$doc['docHandle']}; use allocationId from the inspection.");
            if (isset($touched[$aRec->id])) return self::error('duplicate_allocation', 'Each allocation may be removed or changed once.');
            if (!acc_CostAllocations::haveRightFor('delete', $aRec)) return self::error('not_allowed', "Allocation {$aRec->id} cannot be removed now (the document's state, a closed accounting period, or the user's rights).");
            $touched[$aRec->id] = true;
            $allocated[$aRec->detailRecId] = ($allocated[$aRec->detailRecId] ?? 0) - $aRec->quantity;
            $plan['remove'][] = $aRec;
        }

        foreach ((array) ($params['change'] ?? array()) as $c) {
            $c = (array) $c;
            $aRec = $existing[(int) ($c['allocationId'] ?? 0)] ?? null;
            if (!$aRec) return self::error('invalid_allocation_id', 'Each change needs allocationId of an allocation of ' . $doc['docHandle'] . ' from the inspection.');
            if (isset($touched[$aRec->id])) return self::error('duplicate_allocation', 'Each allocation may be removed or changed once.');
            if (!acc_CostAllocations::haveRightFor('edit', $aRec)) return self::error('not_allowed', "Allocation {$aRec->id} cannot be changed now (the document's state, a closed accounting period, or the user's rights).");
            $row = $rows[$aRec->detailRecId] ?? null;
            if (!$row) return self::error('invalid_allocation_id', "Allocation {$aRec->id} belongs to a row that no longer exists.");
            $touched[$aRec->id] = true;

            // Без нов обект остават перото и начинът на разпределяне на записа
            $newHandle = trim((string) ($c['costObjectHandle'] ?? ''));
            if ($newHandle !== '') {
                $item = self::resolveCostObject($newHandle);
                if (isset($item['error'])) return $item;
            } else {
                $item = array('itemRec' => acc_Items::fetch($aRec->expenseItemId), 'handle' => self::itemTitle($aRec->expenseItemId));
            }
            $sameItem = ($item['itemRec']->id == $aRec->expenseItemId);
            $keep = ($sameItem && !array_key_exists('allocationBy', $c)) ? $aRec : null;
            $c['allocationBy'] = $c['allocationBy'] ?? ($keep ? ($keep->allocationBy ?? 'no') : null);
            $c['allocationFilter'] = $c['allocationFilter'] ?? ($keep->allocationFilter ?? null);

            $quantity = $c['quantity'] ?? $aRec->quantity;
            if (!is_numeric($quantity) || $quantity <= 0) return self::error('invalid_quantity', 'quantity must be a positive number; use remove to take the allocation off.');
            $allocated[$aRec->detailRecId] += $quantity - $aRec->quantity;

            $rec = self::buildRec($doc, $aRec->detailRecId, $row, $item, (float) $quantity, $c, $aRec, $plan['warnings']);
            if (is_array($rec)) return $rec;
            $plan['change'][] = $rec;
        }

        if ($hasAdd) {
            $item = self::resolveCostObject($params['costObjectHandle']);
            if (isset($item['error'])) return $item;

            $selected = array();
            if (countR($params['rows'] ?? null)) {
                foreach ((array) $params['rows'] as $r) {
                    $r = (array) $r;
                    $detailId = (int) ($r['detailId'] ?? 0);
                    if (!isset($rows[$detailId])) return self::error('invalid_row', "Row {$detailId} is not a row of {$doc['docHandle']}; use detailId from the inspection.");
                    if (array_key_exists($detailId, $selected)) return self::error('duplicate_row', 'Each row may be listed once.');
                    $quantity = $r['quantity'] ?? null;
                    if (isset($quantity) && (!is_numeric($quantity) || $quantity <= 0)) return self::error('invalid_quantity', 'quantity must be a positive number.');
                    $selected[$detailId] = isset($quantity) ? (float) $quantity : null;
                }
            } else {
                foreach ($rows as $detailId => $row) {
                    if (in_array($row['reason'] ?? null, array('goods_row', 'on_delivery', 'not_allowed'), true)) continue;
                    if (round($row['quantity'] - $allocated[$detailId], 6) > 0) $selected[$detailId] = null;
                }
                if (!countR($selected)) {
                    // Една обща причина за всички редове се казва направо
                    $reasons = array_unique(array_filter(array_column($rows, 'reason')));
                    if (countR($reasons) == 1 && countR($rows) == countR(array_filter(array_column($rows, 'reason')))) {
                        $reason = reset($reasons);

                        return self::error($reason, "{$doc['docHandle']}: " . self::reasonText($reason));
                    }

                    return self::error('nothing_to_allocate', "{$doc['docHandle']} has no row whose cost can still be allocated.");
                }
            }

            foreach ($selected as $detailId => $quantity) {
                $row = $rows[$detailId];
                if (in_array($row['reason'] ?? null, array('goods_row', 'on_delivery', 'not_allowed'), true)) return self::error($row['reason'], "Row {$detailId}: " . self::reasonText($row['reason']));

                // Остатъкът се смята след премахванията и смените в същото извикване
                $rest = round($row['quantity'] - $allocated[$detailId], 6);
                if ($rest <= 0) return self::error('fully_allocated', "Row {$detailId}: " . self::reasonText('fully_allocated'));
                $quantity = $quantity ?? $rest;
                $allocated[$detailId] += $quantity;

                $rec = self::buildRec($doc, $detailId, $row, $item, $quantity, $params, null, $plan['warnings']);
                if (is_array($rec)) return $rec;
                $plan['add'][] = $rec;
            }
        }

        foreach ($allocated as $detailId => $total) {
            if (round($total, 5) > round($rows[$detailId]['quantity'], 5)) {
                return self::error('over_quantity', "Row {$detailId}: at most {$rows[$detailId]['quantity']} {$rows[$detailId]['uom']} can be allocated in total.");
            }
        }

        return $plan;
    }


    /**
     * Запис за отнасяне с дефолтите и проверките на формата
     *
     * @param array         $opt      - allocationBy, allocationFilter, products
     * @param stdClass|null $existing - записът при смяна
     * @param array         $warnings
     *
     * @return stdClass|array
     */
    protected static function buildRec($doc, $detailId, $row, $item, $quantity, $opt, $existing, &$warnings)
    {
        $itemRec = $item['itemRec'];
        $canCorrect = cls::haveInterface('acc_AllowArticlesCostCorrectionDocsIntf', $itemRec->classId);

        // Разпределянето по артикули е като във формата: автоматично за сделки, иначе без
        $allocationBy = $opt['allocationBy'] ?? null;
        if (!isset($allocationBy)) {
            $byDeal = in_array($itemRec->classId, array(sales_Sales::getClassId(), purchase_Purchases::getClassId()));
            $allocationBy = ($canCorrect && $byDeal) ? 'auto' : 'no';
        }
        if (!in_array($allocationBy, array('auto', 'no', 'value', 'quantity', 'weight', 'volume'), true)) return self::error('invalid_allocation', 'allocationBy must be auto, no, value, quantity, weight or volume.');
        if (!$canCorrect && $allocationBy != 'no') return self::error('allocation_not_allowed', "The cost of {$item['handle']} cannot be spread over products; use allocationBy=no or omit it.");

        $allocationFilter = null;
        if ($allocationBy == 'auto') {
            // Разход върху същия документ не може да е върху всички артикули
            $isSelf = ($itemRec->classId == $doc['mvc']->getClassId() && $itemRec->objectId == $doc['rec']->id);
            $allocationFilter = $opt['allocationFilter'] ?? ($isSelf ? 'storable' : 'all');
            if (!in_array($allocationFilter, array('all', 'storable'), true)) return self::error('invalid_filter', 'allocationFilter must be all or storable.');
        }
        if (countR($opt['products'] ?? null) && in_array($allocationBy, array('auto', 'no'), true)) {
            return self::error('products_not_allowed', 'products is used only with allocationBy value, quantity, weight or volume.');
        }

        $Detail = $row['Detail'];
        $error = null;
        if (!acc_CostAllocations::checkSelectedExpenseItem($itemRec->id, $allocationFilter, $Detail->getClassId(), $detailId, $error)) {
            return self::error('invalid_cost_object', "Row {$detailId}: " . self::text($error));
        }

        // Артикулите се вземат наново, както при запис на формата
        $productsData = null;
        if ($allocationBy != 'no') {
            $Origin = new core_ObjectReference($itemRec->classId, $itemRec->objectId);
            if ($allocationBy == 'auto') {
                $productsData = $Origin->getCorrectableProducts($Detail->Master, $allocationFilter);
            } else {
                $all = $Origin->getCorrectableProducts($Detail->Master);
                $keepIds = (!countR($opt['products'] ?? null) && $existing && $existing->expenseItemId == $itemRec->id && is_array($existing->productsData ?? null))
                    ? array_intersect_key($all, $existing->productsData) : array();
                $productsData = countR($keepIds) ? $keepIds : self::chooseProducts($all, $opt['products'] ?? null);
                if (isset($productsData['error'])) return $productsData;
                if (!countR($productsData)) return self::error('no_products', "{$item['handle']} has no shipped or received products to spread the cost over.");
            }

            $copy = $productsData;
            if ($msg = acc_ValueCorrections::allocateAmount($copy, $quantity, $allocationBy)) {
                return self::error('invalid_allocation', "Row {$detailId}: " . self::text($msg));
            }
        }

        // Предупреждението за дробно к-во е като във формата - не и за ред от 1 брой (процент)
        if (!$row['isShare']) {
            $warning = null;
            if (!deals_Helper::checkQuantity($row['uomId'], $quantity, $warning)) {
                $warnings[] = "Row {$detailId}: " . self::text($warning);
            }
        }

        $rec = $existing ? clone $existing : (object) array('detailClassId' => $Detail->getClassId(), 'detailRecId' => $detailId,
            'productId' => $row['productId'], 'containerId' => $doc['rec']->containerId);
        if ($existing) {
            $rec->_oldExpenceItemId = $existing->expenseItemId;
        }
        $rec->quantity = $quantity;
        $rec->expenseItemId = $itemRec->id;
        $rec->allocationBy = $allocationBy;
        $rec->allocationFilter = $allocationFilter;
        $rec->productsData = $productsData;

        return $rec;
    }


    /**
     * Избраните артикули от сделката; без избор - всички, както е по подразбиране във формата
     */
    protected static function chooseProducts($all, $refs)
    {
        if (!countR($refs)) return $all;

        $chosen = array();
        foreach ((array) $refs as $ref) {
            $productId = self::productIdByRef($all, $ref);
            if (is_array($productId)) return $productId;
            if (!$productId) {
                return self::error('invalid_product', "{$ref} is not among the shipped or received products of the cost object; choose from available.") + array('available' => self::productList($all));
            }
            $chosen[$productId] = $all[$productId];
        }

        return $chosen;
    }


    /**
     * Ид на артикул сред артикулите на сделката по хендъл, код или ид - числото може да е и двете
     *
     * @return int|array ид, 0 при липса или грешка при два различни артикула
     */
    protected static function productIdByRef($all, $ref)
    {
        $ref = trim((string) $ref);
        if ($ref === '') return 0;

        $matches = array();
        $plain = ltrim($ref, '#');
        if (preg_match('/^Art(\d+)$/i', $plain, $m) && isset($all[$m[1]])) {
            $matches[(int) $m[1]] = true;
        }
        if (ctype_digit($plain) && isset($all[$plain])) {
            $matches[(int) $plain] = true;
        }
        foreach ($all as $productId => $p) {
            $code = (string) cat_Products::fetchField($productId, 'code');
            if ($code !== '' && mb_strtolower(trim($code)) === mb_strtolower($plain)) {
                $matches[(int) $productId] = true;
            }
        }

        if (countR($matches) > 1) {
            return self::error('ambiguous_product', "{$ref} matches more than one product of the cost object (by code and by id); choose from available.") + array('available' => self::productList($all));
        }

        return countR($matches) ? (int) key($matches) : 0;
    }


    /**
     * Артикулите, по които може да се разпредели разходът
     */
    protected static function productList($all)
    {
        $res = array();
        foreach ($all as $productId => $p) {
            $pRec = cat_Products::fetch($productId, 'code,containerId');
            $res[] = array('product' => !empty($pRec->containerId) ? '#' . doc_Containers::getDocument($pRec->containerId)->getHandle() : null,
                'code' => $pRec->code ?? null, 'name' => $p->name ?? cat_Products::getTitleById($productId, false), 'quantity' => (float) ($p->quantity ?? 0));
        }

        return $res;
    }


    /**
     * Редовете на документа, от които може да се отнася разход
     *
     * @return array detailId => данни за реда
     */
    protected static function collectRows($doc)
    {
        // Покупка без бързо приемане отнася разхода от приемателния протокол или разписката си, както във формата
        $onDelivery = ($doc['mvc'] instanceof purchase_Purchases) && ($doc['rec']->state ?? null) != 'draft'
            && !isset(type_Set::toArray($doc['rec']->contoActions ?? '')['ship']);

        $rows = array();
        foreach ($doc['details'] as $Detail) {
            $productFld = $Detail->productFld ?? 'productId';
            $query = $Detail->getQuery();
            $query->where(array("#{$Detail->masterKey} = [#1#]", $doc['rec']->id));
            while ($dRec = $query->fetch()) {
                $productId = $dRec->{$productFld} ?? null;
                if (empty($productId)) continue;

                $max = (float) $Detail->getMaxQuantity($dRec->id);
                $allocated = (float) acc_CostAllocations::getAllocatedInDocument($Detail->getClassId(), $dRec->id);
                $uomId = key(cat_Products::getPacks($productId));
                $row = array('Detail' => $Detail, 'productId' => $productId, 'uomId' => $uomId,
                    'uom' => cat_UoM::getShortName($uomId), 'quantity' => $max, 'allocated' => $allocated,
                    'toAllocate' => round($max - $allocated, 6), 'isShare' => ($max == 1 && $uomId == cat_UoM::fetchBySinonim('pcs')->id));

                // Правата за добавяне без проверката за изчерпано к-во, която идва отделно
                $base = (object) array('detailClassId' => $Detail->getClassId(), 'detailRecId' => $dRec->id,
                    'containerId' => $doc['rec']->containerId, 'productId' => $productId);
                $meta = cat_Products::getProductInfo($productId)->meta ?? array();
                if (isset($meta['canStore']) || isset($meta['canConvert']) || isset($meta['fixedAsset'])) {
                    $row['reason'] = 'goods_row';
                } elseif ($onDelivery) {
                    $row['reason'] = 'on_delivery';
                } elseif (!acc_CostAllocations::haveRightFor('edit', $base)) {
                    $row['reason'] = 'not_allowed';
                } elseif ($row['toAllocate'] <= 0) {
                    $row['reason'] = 'fully_allocated';
                }
                $rows[(int) $dRec->id] = $row;
            }
        }

        return $rows;
    }


    /**
     * Отнасянията на документа по ид
     */
    protected static function existingAllocations($doc)
    {
        $res = array();
        $query = acc_CostAllocations::getQuery();
        $query->where(array('#containerId = [#1#]', $doc['rec']->containerId));
        while ($aRec = $query->fetch()) {
            $res[(int) $aRec->id] = $aRec;
        }

        return $res;
    }


    /**
     * Редовете и досегашните им отнасяния за проверката
     */
    protected static function describe($doc)
    {
        $byRow = array();
        foreach (self::existingAllocations($doc) as $aRec) {
            $a = array('allocationId' => (int) $aRec->id, 'costObject' => self::itemTitle($aRec->expenseItemId),
                'quantity' => (float) $aRec->quantity, 'allocationBy' => $aRec->allocationBy ?? 'no');
            if (!acc_CostAllocations::haveRightFor('edit', $aRec)) $a['canChange'] = false;
            $byRow[$aRec->detailRecId][] = $a;
        }

        $res = array();
        foreach (self::collectRows($doc) as $detailId => $row) {
            $pRec = cat_Products::fetch($row['productId'], 'containerId');
            $r = array('detailId' => $detailId,
                'product' => !empty($pRec->containerId) ? '#' . doc_Containers::getDocument($pRec->containerId)->getHandle() : null,
                'productName' => cat_Products::getTitleById($row['productId'], false),
                'quantity' => $row['quantity'], 'uom' => $row['uom'], 'allocated' => $row['allocated'], 'toAllocate' => $row['toAllocate']);
            if ($row['isShare']) $r['quantityIsShare'] = true;
            $r['canAllocate'] = empty($row['reason']);
            if (!empty($row['reason'])) $r['reason'] = $row['reason'];
            if (isset($byRow[$detailId])) $r['allocations'] = $byRow[$detailId];
            $res[] = $r;
        }

        return array('docHandle' => $doc['docHandle'], 'state' => $doc['rec']->state, 'rows' => $res);
    }


    /**
     * Записаното отнасяне за отговора
     */
    protected static function savedRow($rec)
    {
        return array('allocationId' => (int) $rec->id, 'detailId' => (int) $rec->detailRecId, 'costObject' => self::itemTitle($rec->expenseItemId),
            'quantity' => (float) $rec->quantity, 'allocationBy' => $rec->allocationBy);
    }


    /**
     * Хендълът на документа на перото, иначе името му
     */
    protected static function itemTitle($itemId)
    {
        $iRec = acc_Items::fetch($itemId, 'classId,objectId');
        if (!empty($iRec->classId) && cls::haveInterface('doc_DocumentIntf', $iRec->classId)) {
            $handle = cls::get($iRec->classId)->getHandle($iRec->objectId);
            if ($handle) return '#' . $handle;
        }

        return self::text(acc_Items::getVerbal($itemId, 'titleNum'));
    }


    /**
     * Обяснение на причината ред да не може да се отнесе
     */
    protected static function reasonText($reason)
    {
        $texts = array(
            'goods_row'       => 'goods (storable, convertible or fixed-asset products) are not allocated; only services and non-storable consumables are.',
            'fully_allocated' => 'its whole quantity is already allocated; change or remove an existing allocation instead.',
            'on_delivery'     => 'the purchase was not posted with fast acceptance, so its cost is allocated from its acceptance protocol or receipt in the same thread.',
            'not_allowed'     => 'the document does not allow cost allocation now (its state, a closed accounting period, the thread, or the user\'s rights).',
        );

        return $texts[$reason] ?? $reason;
    }


    /**
     * Текст на съобщение от формата без маркировката за превод и HTML
     */
    protected static function text($msg)
    {
        return trim(strip_tags(aida_utility_DocumentState::text($msg)));
    }


    protected static function error($code, $message)
    {
        return array('success' => false, 'errorCode' => $code, 'error' => $message);
    }
}
