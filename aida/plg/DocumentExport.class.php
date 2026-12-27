<?php


/**
 * Закача се временно към четения документ и детайлите му (aida_utility_DocumentContent::attach()).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_plg_DocumentExport extends core_Plugin
{
    /** Добавя вече изчисленото ДДС само към AI изгледа на текущия документ. */
    public static function on_AfterRenderSingle($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        if (!$context || ($context->mvc ?? null) !== $mvc || ($data->rec->id ?? null) != ($context->id ?? null)
            || !empty($data->noTotal) || empty($data->summary)) return;

        $res->append(aida_utility_DocumentContent::renderVatBreakdown($mvc, $data->rec, $mvc->_total ?? null));
    }


    /** Офертите пазят отделно сумите без опционалните редове и без количествени алтернативи. */
    public static function on_AfterRenderDetail($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        if (!$context || !($mvc instanceof deals_QuotationDetails) || ($data->masterMvc ?? null) !== ($context->mvc ?? null)
            || ($data->masterId ?? null) != ($context->id ?? null) || !empty($data->noTotal) || empty($data->summary)) return;

        $res->append(aida_utility_DocumentContent::renderVatBreakdown($data->masterMvc, $data->masterData->rec, $data->_total ?? null));
    }


    public static function on_BeforeRecToVerbal($mvc, &$res, $rec, &$fields = '*')
    {
        if (!Mode::get('aiDocumentExport')) return;
        aida_utility_DocumentContent::cacheReferences($mvc, $rec, $fields);
    }


    public static function on_BeforePrepareSingleFields($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        if (!$context || ($context->mvc ?? null) !== $mvc) return;
        foreach (arr::make($data->details ?? $mvc->details ?? array()) as $class) {
            $detail = cls::get($class);
            // Операциите на заданието са документи, а не core_Detail, но се показват като детайл
            if ($detail instanceof core_Detail || $detail instanceof planning_Tasks) aida_utility_DocumentContent::attach($detail);
        }
    }


    /** Операциите на заданието се страницират като другите детайли: с perPage и обобщение. */
    public static function on_BeforePrepareTasks($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        if (!$context || ($data->masterMvc ?? null) !== ($context->mvc ?? null) || ($data->masterId ?? null) != ($context->id ?? null)) return;
        $data->pager = aida_utility_ExportPager::create($mvc->title ?? $mvc->className, 10, $mvc->className);
    }


    /** Справката "Поръчано / Доставено" на сделката има собствен страньор - и той следва page/perPage. */
    public static function on_BeforePrepareDealReport($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        if (!$context || ($context->mvc ?? null) !== $mvc || ($data->rec->id ?? null) != ($context->id ?? null)) return;
        $data->reportPager = aida_utility_ExportPager::create(tr('|Поръчано|* / |Доставено|*'), 10);
    }


    public static function on_BeforePrepareListRecs($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        if (!$context || ($data->masterMvc ?? null) !== ($context->mvc ?? null) || ($data->masterId ?? null) != ($context->id ?? null)) return;
        // Inventory summaries sort, expand and cache their complete rows before rendering.
        if ($mvc instanceof store_InventoryNoteSummary) return;
        $data->pager = aida_utility_ExportPager::create($mvc->title ?? $mvc->className, 10, $mvc->className);
        // Financial details calculate totals and discounts from all records in AfterPrepareListRecs.
        if ($mvc instanceof deals_DealDetail || $mvc instanceof deals_InvoiceDetail
            || $mvc instanceof deals_DeliveryDocumentDetail || $mvc instanceof deals_QuotationDetails) {
            $data->aiExportTotalsPager = $data->pager;
            unset($data->pager);
        }
    }


    public static function on_BeforePrepareListRows($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        $pager = $data->aiExportTotalsPager ?? null;
        if (!$context || $mvc instanceof deals_QuotationDetails || !($pager instanceof aida_utility_ExportPager)
            || ($data->masterMvc ?? null) !== ($context->mvc ?? null) || ($data->masterId ?? null) != ($context->id ?? null)) return;

        // Totals are ready; only the requested rows need verbalization and product descriptions.
        $recs = $data->recs ?? array();
        $pager->itemsCount = count($recs);
        $pager->calc();
        $data->recs = array_slice($recs, $pager->rangeStart, $pager->rangeEnd - $pager->rangeStart, true);
        $data->pager = $pager;
        unset($data->aiExportTotalsPager);
    }


    public static function on_BeforeRenderDetail($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        $pager = $data->aiExportTotalsPager ?? null;
        if (!$context || !($mvc instanceof deals_QuotationDetails) || !($pager instanceof aida_utility_ExportPager)
            || ($data->masterMvc ?? null) !== ($context->mvc ?? null) || ($data->masterId ?? null) != ($context->id ?? null)) return;

        // Quotations group quantity alternatives and prepare the discount legend after verbalization.
        // Keep that native preparation complete, then page the final groups without changing totals.
        $groups = $data->rows ?? array();
        $pager->itemsCount = array_sum(array_map('count', $groups));
        $pager->calc();
        $offset = 0;
        $data->rows = array();
        foreach ($groups as $key => $rows) {
            $start = max(0, $pager->rangeStart - $offset);
            $length = max(0, min(count($rows), $pager->rangeEnd - $offset) - $start);
            $pageRows = array_slice($rows, $start, $length, true);
            if ($pageRows) {
                // A continuation must repeat the product cell, not start inside its original rowspan.
                $firstKey = key($pageRows);
                $first = $pageRows[$firstKey] = clone $pageRows[$firstKey];
                $groupFirst = reset($rows);
                $first->productId = $groupFirst->productId ?? null;
                $first->rowspanpId = $groupFirst->rowspanpId ?? null;
                $first->rowspan = count($pageRows);
                $data->rows[$key] = $pageRows;
            }
            $offset += count($rows);
        }
        $data->pager = $pager;
        unset($data->aiExportTotalsPager);
    }


    public static function on_BeforeRenderListTable($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        if (!$context || !($mvc instanceof store_InventoryNoteSummary) || Mode::get('aiInventoryExportRendering')) return;
        if (($data->masterMvc ?? null) !== ($context->mvc ?? null) || ($data->masterId ?? null) != ($context->id ?? null)) return;
        $data = clone $data;
        $data->pager = aida_utility_ExportPager::create($mvc->title ?? $mvc->className);
        $data->pager->itemsCount = count($data->rows ?? array());
        Mode::push('aiInventoryExportRendering', true);
        Mode::push('printing', true);
        try {
            // Printing suppresses the inventory's UI pager; its row loop uses ours instead.
            $res = $mvc->renderListTable($data);
        } finally {
            Mode::pop('printing');
            Mode::pop('aiInventoryExportRendering');
        }

        return false;
    }


    public static function on_AfterRenderListTable($mvc, &$res, $data)
    {
        $context = Mode::get('aiDocumentExport');
        if (!$context || ($data->masterMvc ?? null) !== ($context->mvc ?? null)
            || ($data->masterId ?? null) != ($context->id ?? null)
            || !(($data->pager ?? null) instanceof aida_utility_ExportPager)) return;

        $pagination = $data->pager->getHtml();
        if ($pagination !== '') {
            if (!($res instanceof core_ET)) $res = new core_ET($res ?? '');
            $res->prepend($pagination);
        }
    }
}
