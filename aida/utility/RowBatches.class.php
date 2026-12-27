<?php


/**
 * Партидите по редове на документ, с правата и проверките на родната форма (batch_BatchesInDocuments::act_Modify).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_RowBatches
{
    /**
     * Най-много редове в един отговор на rows()
     */
    const MAX_ROWS = 200;


    /**
     * Най-много партиди в един ред
     */
    const MAX_BATCHES = 100;


    /**
     * Редовете на документа, които могат да имат партиди, и разпределените към тях партиди
     *
     * @param array $params docHandle
     *
     * @return array
     */
    public static function getRows($params)
    {
        $resolved = aida_utility_Handles::getDocument($params['docHandle'] ?? null);
        if (isset($resolved->error)) {
            return array('success' => false, 'error' => $resolved->error, 'reason' => $resolved->reason ?? 'missing_document');
        }

        // canModify на Заявка е като на чернова, а състоянието - истинското
        $state = $resolved->mvc->fetch($resolved->masterId, 'id,state', false)->state ?? null;
        $truncated = false;
        $rows = aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($resolved, &$truncated) {
            $rows = array();
            foreach (self::getSources($resolved) as $detailType => $Source) {
                $query = $Source->getQuery();
                if ($Source instanceof core_Detail) {
                    $query->where(array("#{$Source->masterKey} = [#1#]", $resolved->masterId));
                } else {
                    $query->where(array('#id = [#1#]', $resolved->masterId));
                }
                $query->orderBy('id', 'ASC');
                $query->limit(self::MAX_ROWS + 1);
                while ($rec = $query->fetch()) {
                    if (count($rows) >= self::MAX_ROWS) {
                        $truncated = true;
                        break 2;
                    }
                    if ($row = self::describeRow($Source, $detailType, $rec)) {
                        $rows[] = $row;
                    }
                }
            }

            return $rows;
        });
        if (!is_array($rows)) {
            return self::refuse('busy', aida_utility_PendingEdit::BUSY_TEXT);
        }
        if ($state === 'pending') {
            foreach ($rows as &$row) {
                $row['state'] = $state;
            }
            unset($row);
        }

        return array('docHandle' => '#' . $resolved->mvc->getHandle($resolved->masterId), 'rows' => $rows, 'truncated' => $truncated);
    }


    /**
     * Задава партидите на един ред от чернова или заявка: всяка посочена партида получава
     * количеството си (0 я маха, липсващата се добавя), останалите остават; с replace списъкът е
     * цялото разпределение
     *
     * @param array $params      docHandle, detailType и detailId или product, batches[{batch, quantity}], replace, force
     * @param array $skipUserIds кои да не се броят сред отворилите Заявката
     *
     * @return array
     */
    public static function setRows($params, $skipUserIds = array())
    {
        $detailType = $params['detailType'] ?? null;
        $detailId = $params['detailId'] ?? null;
        if (empty($detailId) && !empty($params['product'])) {
            $found = self::findProductRow($params['docHandle'] ?? null, $params['product']);
            if (isset($found['error'])) {
                return $found;
            }
            list($detailType, $detailId) = $found;
        }
        $row = self::resolveRow($params['docHandle'] ?? null, $detailType, $detailId);
        if (isset($row['error'])) {
            return $row;
        }
        $force = !empty($params['force']);
        $replace = !empty($params['replace']);

        $items = $params['batches'] ?? null;
        if (!is_array($items) || count($items) > self::MAX_BATCHES || (!$replace && !$items)) {
            return self::refuse('invalid_batches', 'batches must be an array of {batch, quantity}, at most ' . self::MAX_BATCHES . '; with replace=true an empty array removes all batches of the row.');
        }

        // Партидите на ред от Заявка се сменят като в чернова
        $res = aida_utility_PendingEdit::run($row['master'], $row['masterId'], function () use ($row, $items, $force, $replace) {

            return self::changeRowBatches($row, $items, $force, $replace);
        }, self::refuse('busy', aida_utility_PendingEdit::BUSY_TEXT));
        if (!empty($res['success']) && ($request = aida_utility_PendingEdit::describe($row['master'], $row['masterId'], $skipUserIds))) {
            $res['request'] = $request;
        }

        return $res;
    }


    /**
     * setRows() след отварянето на Заявката
     *
     * @param array $row     от resolveRow()
     * @param array $items   [{batch, quantity}]: 0 маха партидата
     * @param bool  $force
     * @param bool  $replace списъкът е цялото разпределение
     *
     * @return array
     */
    protected static function changeRowBatches($row, $items, $force, $replace)
    {
        $Detail = $row['detail'];
        $detailRec = $row['rec'];
        $detailClassId = $Detail->getClassId();
        $detailRecId = (int) $detailRec->id;

        $info = $Detail->getRowInfo($detailRec);
        $operations = is_object($info) && is_array($info->operation ?? null) ? $info->operation : array();
        $summaryReturn = $Detail instanceof planning_ReturnNoteDetails && !empty($operations['in']) && empty($operations['out']);
        $storeId = $summaryReturn ? $operations['in'] : reset($operations);
        if (empty($storeId)) {
            return self::refuse('no_store', 'The row has no warehouse yet; set the warehouse before assigning batches.');
        }
        if (!in_array($info->state ?? null, array('draft', 'pending'), true)) {
            return self::refuse('state_not_editable', 'Batches are changed by this tool only in a draft or pending document.');
        }

        $Def = batch_Defs::getBatchDef($info->productId);
        if (!is_object($Def)) {
            return self::refuse('no_batch_definition', 'The product of this row has no batch type. Set one with ' . aida_Commands::name('batches.setDefinition') . ' first.');
        }
        if ($Def instanceof batch_definitions_Serial) {
            return self::refuse('unsupported', 'Serial numbers are assigned in the row UI (Партиди).');
        }

        $check = (object) array('detailClassId' => $detailClassId, 'detailRecId' => $detailRecId);
        if (!batch_BatchesInDocuments::haveRightFor('modify', $check)) {
            $roles = batch_BatchesInDocuments::getRequiredRoles('modify', $check);

            return self::refuse('no_rights', 'You cannot change the batches of this row.' . ($roles && $roles !== 'no_one' ? " Required roles: {$roles}." : ' It is not allowed for this row or document state.'));
        }

        $quantityInPack = empty($info->quantityInPack) ? 1 : $info->quantityInPack;
        $isIn = $summaryReturn || $Detail->getBatchMovementDocument($detailRec) == 'in';
        $canReceiveNew = $isIn ? $Detail->canReceiveNewBatch($detailRec) : false;
        $allowedIn = $isIn ? $Detail->getAllowedInBatches($detailRecId) : null;
        $existing = batch_Items::getBatchQuantitiesInStore($info->productId, $storeId, $info->date ?? null, null, array(), true);

        // Исканите количества по партида; 0 маха партидата
        $changes = array();
        $warnings = array();
        foreach ($items as $i => $item) {
            $n = $i + 1;
            $batch = is_array($item) ? ($item['batch'] ?? null) : null;
            $quantity = is_array($item) ? ($item['quantity'] ?? null) : null;
            if (!is_string($batch) || trim($batch) === '' || !is_numeric($quantity) || $quantity < 0) {
                return self::refuse('invalid_batches', "Batch {$n}: pass a non-empty batch and a quantity in the row's packaging (0 removes the batch).");
            }
            $normalized = $Def->normalize(trim($batch));
            if (isset($changes[$normalized])) {
                return self::refuse('duplicate_batch', "Batch '{$batch}' is listed twice; give one quantity per batch.");
            }
            $changes[$normalized] = (float) $quantity;
            if ($quantity == 0) {
                continue;
            }

            $msg = null;
            if (!$Def->isValid(trim($batch), $quantity, $msg)) {
                return self::refuse('invalid_batch', "Batch '{$batch}': " . aida_utility_Text::plain(tr((string) $msg)));
            }
            $isNew = !array_key_exists($normalized, $existing);
            if ($isIn && ($isNew || $summaryReturn)) {
                if (is_array($allowedIn) && !in_array($normalized, $allowedIn) && !in_array(trim($batch), $allowedIn)) {
                    return self::refuse('batch_not_allowed', "Batch '{$batch}' is not among the allowed batches of this row: " . implode(', ', $allowedIn) . '.');
                }
                if (!$summaryReturn && $canReceiveNew === false) {
                    return self::refuse('new_batch_not_allowed', "This document cannot create the new batch '{$batch}'; use one that is already in the warehouse.");
                }
            }
            if (!$isIn && ($existing[$normalized] ?? 0) < $quantity * $quantityInPack) {
                $warnings[] = "Batch '{$batch}': quantity in " . self::getPlaceName($storeId) . (empty($info->date) ? '' : " on the document date {$info->date}") . ' is less than requested.'
                    . self::getUnknownBatchNote($info->productId, $normalized);
            }

            $warning = null;
            if (!deals_Helper::checkQuantity($info->packagingId, $quantity, $warning)) {
                $warnings[] = "Batch '{$batch}': " . aida_utility_Text::plain(tr((string) $warning));
            }
        }

        $lock = 'aida_rowbatches_' . $detailClassId . '_' . $detailRecId;
        if (!core_Locks::obtain($lock, 60, 2, 1)) {
            return self::refuse('busy', 'The batches of this row are being changed. Read ' . aida_Commands::name('batches.getRows') . ' before retrying.');
        }
        try {
            // Новото разпределение се смята от записаното под заключването
            $current = self::getRowBatches($detailClassId, $detailRecId);
            if ($summaryReturn && $canReceiveNew === false && $changes) {
                $options = self::getReturnBatchOptions($Detail, $detailRecId, $info, $existing, $current);
                foreach ($changes as $batch => $quantity) {
                    if ($quantity > 0 && !array_key_exists($batch, $options)) {
                        return self::refuse('new_batch_not_allowed', "Batch '{$batch}' is not selectable for this return row. Choose an existing batch offered for this product in the return note.");
                    }
                }
            }
            $final = array();
            if (!$replace) {
                foreach ($current as $batch => $quantity) {
                    $final[$batch] = $quantity / $quantityInPack;
                }
            }
            foreach ($changes as $batch => $quantity) {
                if ($quantity > 0) {
                    $final[$batch] = $quantity;
                } else {
                    unset($final[$batch]);
                }
            }

            $round = (int) cat_UoM::fetchField($info->packagingId, 'round');
            $expected = round($info->quantity / $quantityInPack, $round);
            $total = array_sum($final);
            if (round($total, $round) > $expected) {
                return self::refuse('quantity_too_large', "The batches would add up to {$total}, more than the row quantity {$expected}. Change the row quantity first (" . aida_Commands::name('documents.editRow') . ').');
            }
            if ($warnings && !$force) {
                return self::refuse('warnings', 'Nothing saved. Warnings: ' . implode(' ', $warnings) . ' Repeat with force=true only if the user accepts them.') + array('warnings' => $warnings);
            }

            $storeBatches = array();
            foreach ($final as $batch => $quantity) {
                $storeBatches[$batch] = $quantity * $quantityInPack;
            }
            $remove = array_diff(array_keys($current), array_keys($storeBatches));

            // Само реално сменените партиди: от, до (в опаковката на реда)
            $changed = array();
            foreach (array_unique(array_merge(array_keys($current), array_keys($final))) as $batch) {
                $from = round(($current[$batch] ?? 0) / $quantityInPack, 6);
                $to = round($final[$batch] ?? 0, 6);
                if ($from != $to) {
                    $changed[] = aida_utility_ProductInfo::batchText($Def, $batch) + array('from' => $from, 'to' => $to);
                }
            }
            if (!$changed) {

                return array('success' => true, 'detailType' => $row['detailType'], 'detailId' => $detailRecId, 'changed' => array(),
                    'batches' => self::verbalBatches($Def, $current, $quantityInPack), 'unallocated' => max(0.0, round($expected - $total, 6)),
                    'removed' => 0, 'warnings' => $warnings);
            }

            try {
                // Записът на реда обновява документа както при ръчната промяна
                $detailRec->_skipDetailRevision = true;
                $Detail->save($detailRec);
                batch_BatchesInDocuments::saveBatches($detailClassId, $detailRecId, $storeBatches);
                foreach ($remove as $batch) {
                    batch_BatchesInDocuments::delete(array("#detailClassId = {$detailClassId} AND #detailRecId = {$detailRecId} AND #batch = '[#1#]'", $batch));
                }
                if ($Detail instanceof core_Detail) {
                    $Detail->Master->logWrite('Ръчна промяна на партидите на детайл от AI', $detailRec->{$Detail->masterKey});
                    $master = $row['master'];
                    $masterId = $row['masterId'];
                    if ($master instanceof core_Master && $master->isInUpdateQueue($masterId)) {
                        // Разговорът запомня окончателната версия, след връщането на евентуална Заявка.
                        aida_utility_PendingEdit::whenClosed($master, $masterId, 'flushBatchUpdate', function () use ($master, $masterId) {
                            $master->flushUpdateQueue($masterId);
                            $master->invoke('FlushPendingModification', array($masterId));
                        });
                    }
                } else {
                    $Detail->logWrite('Ръчна промяна на партидите от AI', $detailRecId);
                }
                log_Data::flush();
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);

                return array('success' => false, 'outcomeUnknown' => true, 'error' => 'The write failed; read ' . aida_Commands::name('batches.getRows') . ' before any retry.', 'detailType' => $row['detailType'], 'detailId' => $detailRecId);
            }
        } finally {
            core_Locks::release($lock);
        }

        return array(
            'success' => true,
            'detailType' => $row['detailType'],
            'detailId' => $detailRecId,
            'changed' => $changed,
            'batches' => self::verbalBatches($Def, self::getRowBatches($detailClassId, $detailRecId), $quantityInPack),
            'unallocated' => max(0.0, round($expected - $total, 6)),
            'removed' => count($remove),
            'warnings' => $warnings,
        );
    }


    /**
     * Единственият ред на артикула в документа, по хендъла му (#Art...)
     *
     * @param string $docHandle
     * @param string $product
     *
     * @return array [detailType, detailId] или грешка
     */
    protected static function findProductRow($docHandle, $product)
    {
        $rows = self::getRows(array('docHandle' => $docHandle));
        if (!empty($rows['error'])) {
            return $rows;
        }
        if (!empty($rows['truncated'])) {
            return self::refuse('incomplete_rows',
                'The row list is incomplete, so a unique product row cannot be determined. Pass detailType and detailId from the document. Nothing was changed.');
        }
        $handle = '#' . strtolower(ltrim(trim((string) $product), '#'));
        $found = array();
        foreach ($rows['rows'] as $row) {
            if (strtolower((string) $row['product']) === $handle) {
                $found[] = $row;
            }
        }
        if (count($found) !== 1) {
            $ids = implode(', ', array_column($found, 'detailId'));

            return self::refuse($found ? 'ambiguous_row' : 'unknown_row', $found
                ? "The document has several rows of {$product} (detailId {$ids}); pass detailType and detailId."
                : "No row of {$product} in this document. Use " . aida_Commands::name('batches.getRows') . ' for the rows.');
        }

        return array($found[0]['detailType'], $found[0]['detailId']);
    }


    /**
     * Класовете, които могат да имат партиди по редове: детайлите на документа и самият той
     *
     * @return array [класът => инстанция]
     */
    protected static function getSources($resolved)
    {
        $master = $resolved->mvc;
        $classes = array();
        if (self::isBatchSource($master)) {
            $classes[get_class($master)] = $master;
        }

        $names = array();
        if (!empty($master->mainDetail)) {
            $names[] = trim($master->mainDetail);
        }
        foreach (arr::make($master->details ?? array(), true) as $v) {
            $names[] = trim((string) $v);
        }
        foreach ($names as $name) {
            if ($name === '' || isset($classes[$name]) || !cls::load($name, true)) {
                continue;
            }
            $Detail = cls::get($name);
            if ($Detail instanceof core_Detail && !empty($Detail->masterKey) && self::isBatchSource($Detail)) {
                $classes[$name] = $Detail;
            }
        }

        return $classes;
    }


    protected static function isBatchSource($mvc)
    {
        try {
            return cls::haveInterface('batch_MovementSourceIntf', $mvc);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return false;
        }
    }


    /**
     * Ред от документ, достъпен за изпълняващия потребител
     *
     * @return array {detail, rec, master, masterId, detailType} или грешка
     */
    protected static function resolveRow($docHandle, $detailType, $detailId)
    {
        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {
            return array('success' => false, 'error' => $resolved->error, 'reason' => $resolved->reason ?? 'missing_document');
        }

        $detailType = trim((string) $detailType);
        $detailId = ctype_digit((string) $detailId) ? (int) $detailId : 0;
        $sources = self::getSources($resolved);
        if ($detailId < 1 || !isset($sources[$detailType])) {
            return self::refuse('unknown_row', 'The row is not found in this document. Use ' . aida_Commands::name('batches.getRows') . ' for detailType and detailId.');
        }

        $Detail = $sources[$detailType];
        $rec = $Detail->fetch($detailId, '*', false);
        $ownerId = ($Detail instanceof core_Detail) ? (int) ($rec->{$Detail->masterKey} ?? 0) : (int) ($rec->id ?? 0);
        if (!is_object($rec) || $ownerId !== (int) $resolved->masterId) {
            return self::refuse('unknown_row', 'The row is not found in this document. Use ' . aida_Commands::name('batches.getRows') . ' for detailType and detailId.');
        }

        return array('detail' => $Detail, 'rec' => $rec, 'master' => $resolved->mvc, 'masterId' => $resolved->masterId, 'detailType' => $detailType);
    }


    /**
     * Бележка, ако изходящата партида не съществува за артикула никъде - най-често грешно изписан номер
     *
     * @param int    $productId
     * @param string $batch     нормализираният номер
     *
     * @return string празен низ, ако партидата съществува
     */
    public static function getUnknownBatchNote($productId, $batch)
    {
        $known = batch_Items::getBatchQuantitiesInStore($productId, null, null, null, array(), true);
        if (array_key_exists($batch, $known)) {
            return '';
        }
        $names = array_slice(array_map('strval', array_keys($known)), 0, 5);

        return ' This batch does not exist for the product anywhere - check its spelling' . ($names ? ('; existing batches: ' . implode(', ', $names)) : '') . '.';
    }


    /**
     * Име на мястото на движението: склад или незавършеното производство
     */
    protected static function getPlaceName($storeId)
    {
        // Незавършеното производство е псевдо-склад без запис в store_Stores
        if ($storeId == batch_Items::WORK_IN_PROGRESS_ID) {
            return 'work in progress';
        }

        return aida_utility_Text::plain(store_Stores::getTitleById($storeId));
    }


    /**
     * Описание на ред с партидите му или null, ако не е за склад
     */
    protected static function describeRow($Detail, $detailType, $rec)
    {
        $info = $Detail->getRowInfo($rec);
        if (!is_object($info) || empty($info->productId)) {
            return null;
        }
        $operations = is_array($info->operation ?? null) ? $info->operation : array();
        if (cat_Products::fetchField($info->productId, 'canStore') !== 'yes') {
            return null;
        }

        $quantityInPack = empty($info->quantityInPack) ? 1 : $info->quantityInPack;
        $storeId = $operations ? reset($operations) : null;
        $Def = batch_Defs::getBatchDef($info->productId);
        $row = array(
            'detailType' => $detailType,
            'detailId' => (int) $rec->id,
            'product' => '#' . cls::get('cat_Products')->getHandle($info->productId),
            'productName' => cat_Products::getTitleById($info->productId, false),
            'quantity' => round($info->quantity / $quantityInPack, 6),
            'packaging' => $info->packagingId ? cat_UoM::getShortName($info->packagingId) : null,
            'operation' => $operations ? key($operations) : null,
            'store' => $storeId ? self::getPlaceName($storeId) : null,
            'state' => $info->state ?? null,
            'batchDefinition' => null,
            'canModify' => false,
            'batches' => array(),
        );
        if (!is_object($Def)) {
            return $row;
        }

        $row['batchDefinition'] = $Def->getName();
        $row['canModify'] = (bool) batch_BatchesInDocuments::haveRightFor('modify', (object) array('detailClassId' => $Detail->getClassId(), 'detailRecId' => $rec->id));
        $stored = self::getRowBatches($Detail->getClassId(), $rec->id);
        $row['batches'] = self::verbalBatches($Def, $stored, $quantityInPack);
        $row['unallocated'] = max(0.0, round($row['quantity'] - array_sum(array_column($row['batches'], 'quantity')), 6));

        return $row;
    }


    /**
     * Допустимите партиди при обобщено връщане, както в batch_BatchesInDocuments::act_Modify().
     * Наличността в приемащия склад не ограничава количеството за връщане.
     */
    private static function getReturnBatchOptions($Detail, $detailId, $info, $options, $current)
    {
        $options += $current;
        $threadId = doc_Containers::fetchField($info->containerId, 'threadId');
        if ($threadId) {
            $query = batch_BatchesInDocuments::getQuery();
            $query->EXT('threadId', 'doc_Containers', 'externalName=threadId,externalKey=containerId');
            $query->where(array("#threadId = [#1#] AND #containerId != [#2#] AND #productId = [#3#] AND #batch != ''",
                $threadId, $info->containerId, $info->productId));
            $query->show('batch');
            while ($rec = $query->fetch()) {
                $options[$rec->batch] = $options[$rec->batch] ?? 0;
            }
        }
        if (round($info->quantity - array_sum($current), 3) > 0) {
            foreach (batch_Items::getLastClosedBatches($info->productId, $info->operation['in'], null, 5) as $batch) {
                $options[$batch] = $options[$batch] ?? 0;
            }
        }
        $Detail->filterBatches($detailId, $options);

        return $options;
    }


    /**
     * Запомня партидите на разрешен за редакция ред само ако формата променя количеството.
     *
     * @return array Партида => количество в основна мярка
     */
    public static function beforeQuantityEdit($Detail, $before, $rec)
    {
        if (!isset($before->id, $before->quantity) || !$Detail->hasPlugin('batch_plg_DocumentMovementDetail')) {
            return array();
        }

        // Както в batch_plg_DocumentMovementDetail::on_BeforeSave().
        $quantity = $rec->quantity ?? null;
        if (!isset($quantity) && isset($rec->packQuantity, $rec->quantityInPack)) {
            $quantity = $rec->packQuantity * $rec->quantityInPack;
        }
        if (!isset($quantity) || $before->quantity == $quantity) {
            return array();
        }

        return self::getRowBatches($Detail->getClassId(), $before->id);
    }


    /**
     * Какво не е наред с партидите след успешна редакция: сменени са или не покриват новото количество.
     * Една партида, обновена до цялото ново количество, не изисква намеса.
     *
     * @return string|null unverified, когато не могат да се прочетат
     */
    public static function getQuantityEditProblem($Detail, $rec, $previous)
    {
        if (!$previous || !isset($rec->id, $rec->quantity)) {
            return null;
        }

        try {
            $current = self::getRowBatches($Detail->getClassId(), $rec->id);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return 'unverified';
        }

        $difference = round($rec->quantity - array_sum($current), 6);
        if (!$current) {
            $reason = 'no batches remain assigned';
        } elseif ($difference > 0) {
            $reason = 'part of the quantity is unallocated';
        } elseif ($difference < 0) {
            $reason = 'assigned batches exceed the row quantity';
        } elseif ($current == $previous || (count($current) === 1 && array_keys($current) === array_keys($previous))) {
            return null;
        } else {
            $reason = 'batch allocation changed';
        }

        return $reason;
    }


    /**
     * Разпределените към реда партиди [партида => количество в основна мярка]
     */
    protected static function getRowBatches($detailClassId, $detailRecId)
    {
        $res = array();
        $query = batch_BatchesInDocuments::getQuery();
        $query->where(array('#detailClassId = [#1#] AND #detailRecId = [#2#]', $detailClassId, $detailRecId));
        $query->orderBy('id', 'ASC');
        while ($rec = $query->fetch()) {
            if ($rec->batch === null || $rec->batch === '') {
                continue;
            }
            // Както в renderBatches(): входът и изходът на трансфера са една партида.
            if (!array_key_exists($rec->batch, $res)) {
                $res[$rec->batch] = $rec->quantity;
            }
        }

        return $res;
    }


    /**
     * Партидите във вид за показване, с количество в опаковката на реда
     */
    protected static function verbalBatches($Def, $stored, $quantityInPack)
    {
        $res = array();
        foreach ($stored as $batch => $quantity) {
            $res[] = aida_utility_ProductInfo::batchText($Def, $batch) + array(
                'quantity' => round($quantity / $quantityInPack, 6),
            );
        }

        return $res;
    }


    /** Отказ с причината */
    protected static function refuse($reason, $message)
    {
        return array('success' => false, 'error' => $message, 'reason' => $reason);
    }
}
