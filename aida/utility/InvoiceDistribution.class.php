<?php


/**
 * Разпределяне на платежен документ по фактури - същата логика като бутона „Фактури“ на документа.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_InvoiceDistribution
{
    /**
     * Проверява или записва разпределението на платежен документ по фактури
     *
     * @param array $params - docHandle; invoices и/или clear при запис; confirmWarnings
     * @return array
     */
    public static function distribute($params)
    {
        $params = (array) $params;
        $doc = self::resolvePayment($params['docHandle'] ?? null);
        if (isset($doc['error'])) return $doc;

        $mvc = $doc['mvc'];
        $rec = $doc['rec'];
        $hasInvoices = array_key_exists('invoices', $params) && $params['invoices'] !== null;
        $clear = !empty($params['clear']);
        if (!$hasInvoices && !$clear) return self::describe($rec, deals_InvoicesToDocuments::getSelectionContext($mvc, $rec));
        if ($hasInvoices && $clear) return self::error('invalid_params', 'Pass either invoices or clear, not both.');

        // Общото заключване на сделката с формата; всичко се смята наново под него
        $lock = deals_InvoicesToDocuments::getSelectionLockKey($rec);
        if (!core_Locks::obtain($lock, 60, 10, 1)) return self::error('busy', 'The invoice distribution in this deal is being changed. Read it again before retrying.');
        try {
            $rec = $mvc->fetch($rec->id, '*', false);
            if (($rec->state ?? null) == 'rejected') return self::error('rejected', "{$doc['docHandle']} is rejected.");
            $ctx = deals_InvoicesToDocuments::getSelectionContext($mvc, $rec);
            $state = self::describe($rec, $ctx);

            $invArr = $fullRecs = $warnings = array();
            if (!$clear) {
                $prepared = self::prepare($mvc, $rec, $ctx, $params['invoices']);
                if (isset($prepared['error'])) return $prepared + $state;
                list($invArr, $fullRecs, $warning) = $prepared;
                if ($warning) $warnings[] = self::text($warning);
            }

            $errors = array();
            foreach (deals_InvoicesToDocuments::checkSelection($mvc, $rec, $ctx, $invArr, $fullRecs) as $check) {
                if ($check->type == 'error') {
                    $errors[] = self::text($check->msg);
                } else {
                    $warnings[] = self::text($check->msg);
                }
            }
            $proposal = self::rows($invArr);
            if (countR($errors)) {
                return array('success' => false, 'errorCode' => 'invalid_distribution', 'error' => implode(' ', $errors), 'proposed' => $proposal) + $state;
            }
            if (countR($warnings) && empty($params['confirmWarnings'])) {
                return array('needsConfirmation' => true, 'warnings' => $warnings, 'proposed' => $proposal) + $state;
            }

            $saved = deals_InvoicesToDocuments::saveSelection($mvc, $rec, $invArr);
        } finally {
            core_Locks::release($lock);
        }
        aida_utility_DocumentState::forgetRecords();

        $fresh = $mvc->fetch($rec->id, '*', false);
        $res = array('success' => true, 'changed' => (bool) $saved->changed, 'reposted' => (bool) $saved->reconto,
            'distribution' => self::current($fresh), 'docHandle' => $doc['docHandle'], 'state' => $fresh->state);
        if (countR($warnings)) $res['acceptedWarnings'] = $warnings;

        return $res;
    }


    /**
     * Платежният документ с правата за избор на фактури
     */
    protected static function resolvePayment($handle)
    {
        if (!is_string($handle) || trim($handle) === '') return self::error('invalid_handle', 'A document handle is required.');
        $resolved = aida_utility_Handles::getDocument($handle);
        $mvc = empty($resolved->error) ? ($resolved->mvc ?? null) : null;
        $rec = $mvc ? $mvc->fetch($resolved->masterId ?? null, '*', false) : null;
        if (empty($rec->containerId) || !$mvc->haveRightFor('single', $rec)) return self::error('no_access', 'Document not found or not accessible.');

        $docHandle = '#' . $mvc->getHandle($rec->id);
        if (!($mvc instanceof deals_PaymentDocument) || !$mvc->hasPlugin('deals_plg_SelectInvoicesToDocument')) {
            return self::error('not_payment', "{$docHandle} is not a payment document (cash or bank receipt or payment).");
        }
        if (($rec->state ?? null) == 'rejected') return self::error('rejected', "{$docHandle} is rejected.");

        if (!$mvc->haveRightFor('selectinvoice') || !$mvc->haveRightFor('selectinvoice', $rec)) {
            $options = $mvc->getReasonContainerOptions($rec);
            if (!countR($options)) {

                // Чернова фактура в нишката не се предлага - казваме я, за да не изглежда, че фактура няма
                $drafts = array();
                $cQuery = doc_Containers::getQuery();
                $cQuery->where(array("#threadId = [#1#] AND #state = 'draft'", (int) ($rec->threadId ?? 0)));
                while ($cRec = $cQuery->fetch()) {
                    $Doc = doc_Containers::getDocument($cRec->id);
                    if ($Doc->getInstance() instanceof deals_InvoiceMaster) {
                        $drafts[] = '#' . $Doc->getHandle();
                    }
                }
                if (countR($drafts)) {
                    return self::error('invoice_draft', 'Only posted invoices can take a distribution; draft invoices in this deal: ' . implode(', ', $drafts) . ". Distribute {$docHandle} after posting.");
                }

                return self::error('no_invoices', "There are no invoices to distribute {$docHandle} to in its deal.");
            }

            // Фискалните касови ордери по продажба се отнасят към фактура само при създаването си (bgfisc_plg_CashDocument)
            if ($mvc->hasPlugin('bgfisc_plg_CashDocument') && bgfisc_plg_CashDocument::isApplicable($rec->threadId ?? null)
                && ($mvc instanceof cash_Pko || ($rec->state ?? null) == 'active')) {

                return self::error('fixed_at_creation', "{$docHandle} is a fiscal cash order of a sale: its invoice is set only when it is created from that invoice and cannot be changed afterwards, for anyone. For one invoice create the cash order from it (sourceHandle = the invoice); for several invoices create one cash order from each invoice with its part of the amount.");
            }

            return self::error('no_rights', "The user may not change the invoice distribution of {$docHandle}.");
        }

        return array('mvc' => $mvc, 'rec' => $rec, 'docHandle' => $docHandle);
    }


    /**
     * Състоянието за проверка: сума, режим, възможни фактури и текущо разпределение
     */
    protected static function describe($rec, $ctx)
    {
        $options = array();
        foreach ($ctx->options as $containerId => $title) {
            $iDoc = doc_Containers::getDocument($containerId);
            $iRec = $iDoc->fetch();
            $expected = deals_InvoicesToDocuments::getExpectedAmountToPay($containerId, $rec->containerId, $ctx->subtractPayedByNow);
            $option = array(
                'invoiceHandle' => '#' . $iDoc->getHandle(),
                'title'         => self::text($title),
                'date'          => $iRec->date ?? null,
                'dueDate'       => $iRec->dueDate ?? null,
                'expectedToPay' => round(currency_CurrencyRates::convertAmount($expected->amount, null, $expected->currencyCode, $ctx->currencyCode), 2),
            );
            if (($iRec->type ?? null) == 'dc_note') {
                $option['creditOrDebitNote'] = true;
            }
            $options[] = $option;
        }

        $modes = array(
            'table' => 'several invoices, each with its own amount',
            'one'   => 'one invoice; its amount is computed',
            'list'  => 'whole invoices (cash discount); amounts are the invoice totals',
        );

        return array(
            'docHandle'    => '#' . doc_Containers::getDocument($rec->containerId)->getHandle(),
            'state'        => $rec->state,
            'amount'       => round((float) $ctx->paymentData->amount, 2),
            'currency'     => $ctx->currencyCode,
            'reason'       => str::limitLen(self::text($rec->reason ?? ''), 500),
            'mode'         => $ctx->mode,
            'modeInfo'     => $modes[$ctx->mode],
            'distribution' => self::current($rec),
            'options'      => $options,
        );
    }


    /**
     * Подготвя разпределението от подадените фактури според режима на документа
     *
     * @return array [разпределение, записи на ф-те, предупреждение] или грешка
     */
    protected static function prepare($mvc, $rec, $ctx, $invoices)
    {
        if (!is_array($invoices) || !countR($invoices)) return self::error('invalid_invoices', 'invoices must be a non-empty list; use clear to remove the distribution.');

        $selected = array();
        foreach (array_values($invoices) as $row) {
            $row = (array) $row;
            $containerId = self::resolveInvoice($row['invoiceHandle'] ?? null, $ctx->options);
            if (is_array($containerId)) return $containerId;
            if (array_key_exists($containerId, $selected)) return self::error('duplicate_invoice', 'Each invoice may be listed once.');

            // Нулата във формата значи „изчисли“; тук изчислението е само при пропусната сума
            $amount = $row['amount'] ?? null;
            if (isset($amount) && !is_numeric($amount)) return self::error('invalid_amount', 'amount must be a number.');
            if (isset($amount) && round((float) $amount, 2) == 0) return self::error('invalid_amount', 'amount cannot be 0: leave the invoice out, or omit amount for what it still owes.');
            $selected[$containerId] = isset($amount) ? round((float) $amount, 2) : null;
        }

        $withAmount = countR(array_filter($selected, function ($a) {return isset($a);}));
        if ($ctx->mode == 'one') {
            if (countR($selected) > 1) return self::error('one_invoice_only', 'This document can be distributed to one invoice only.');
            if ($withAmount) return self::error('amount_not_allowed', 'The amount to one invoice is computed by the system; omit amount.');

            return deals_InvoicesToDocuments::prepareOneSelection($mvc, $rec, $ctx, key($selected));
        }

        if ($ctx->mode == 'list') {
            if ($withAmount) return self::error('amount_not_allowed', 'With a cash discount whole invoices are selected; omit amount.');
            list($invArr, $fullRecs) = deals_InvoicesToDocuments::prepareListSelection($selected, $ctx);

            return array($invArr, $fullRecs, null);
        }

        $iData = array('containerId' => array(), 'amount' => array());
        foreach ($selected as $containerId => $amount) {
            $iData['containerId'][] = $containerId;
            $iData['amount'][] = isset($amount) ? (string) $amount : '';
        }
        list($iData, $fullRecs) = deals_InvoicesToDocuments::fillTableSelection($rec, $ctx, $iData);

        return array(type_Table::toArray(@json_encode($iData)), $fullRecs, null);
    }


    /**
     * Контейнерът на фактура, която е сред възможните за документа
     */
    protected static function resolveInvoice($handle, $options)
    {
        if (!is_string($handle) || trim($handle) === '') return self::error('invalid_invoice', 'Each row needs invoiceHandle.');
        try {
            $iDoc = doc_Containers::getDocumentByHandle(ltrim(trim($handle), '#'));
            $containerId = $iDoc ? (int) $iDoc->fetchField('containerId') : 0;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $containerId = 0;
        }
        if (!$containerId || !array_key_exists($containerId, $options)) {
            return self::error('not_offered', "{$handle} is not among the invoices this document can be distributed to; use one from options.");
        }

        return $containerId;
    }


    /**
     * Текущото разпределение на документа
     */
    protected static function current($rec)
    {
        $res = array();
        foreach (deals_InvoicesToDocuments::getInvoiceArr($rec->containerId) as $dRec) {
            $res[] = array('invoiceHandle' => '#' . doc_Containers::getDocument($dRec->containerId)->getHandle(), 'amount' => round((float) $dRec->amount, 2));
        }

        return $res;
    }


    /**
     * Разпределението като редове с хендъли
     */
    protected static function rows($invArr)
    {
        $res = array();
        foreach ($invArr as $obj) {
            $res[] = array('invoiceHandle' => '#' . doc_Containers::getDocument($obj->containerId)->getHandle(), 'amount' => round((float) $obj->amount, 2));
        }

        return $res;
    }


    /**
     * Текст на съобщение от формата без маркировката за превод и HTML
     */
    protected static function text($msg)
    {
        return trim(strip_tags(str_replace('<li>', '; ', aida_utility_DocumentState::text($msg))));
    }


    protected static function error($code, $message)
    {
        return array('success' => false, 'errorCode' => $code, 'error' => $message);
    }
}
