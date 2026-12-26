<?php


/**
 * Страниране на детайл при четене на документ: точно поисканата страница и подсказка за следващата.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ExportPager extends core_Pager
{
    /** Up to this many rows the first page also offers all of them in one call. */
    const ALL_ROWS_HINT_LIMIT = 50;

    public $requestedPage = 1;
    public $exactPaging = true;
    public $pageVar = 'P';
    public $reportRowsCount;
    public $summaryToken;
    private $leadingReportRows;
    private $summaryEmitted = false;


    public static function create($caption, $defaultItemsPerPage = 10, $detail = null)
    {
        $context = Mode::get('aiDocumentExport');
        $pager = cls::get(__CLASS__, array(
            'requestedPage' => max(1, (int) ($context->page ?? 1)),
            'page' => max(1, (int) ($context->page ?? 1)),
            'itemsPerPage' => max(1, (int) ($context->perPage ?? $defaultItemsPerPage)),
            'exactPaging' => true,
        ));
        $pager->summaryToken = 'AIDOCUMENTPAGER' . spl_object_hash($context) . 'N' . count($context->pagers);
        $context->pagers[] = array('caption' => $caption, 'pager' => $pager, 'detail' => $detail);

        return $pager;
    }


    public function calc()
    {
        if ($this->reportRowsCount !== null) $this->itemsCount = $this->reportRowsCount;
        $this->page = $this->requestedPage;
        Mode::push('printing', false);
        Mode::push('exporting', false);
        try {
            parent::calc();
        } finally {
            Mode::pop('exporting');
            Mode::pop('printing');
        }
        // A shorter detail must not repeat its last page when another detail continues.
        if ($this->requestedPage > max(1, $this->pagesCount)) {
            $this->page = $this->requestedPage;
            $this->rangeStart = $this->rangeEnd = $this->itemsCount;
        }
    }


    public function isOnPage()
    {
        if ($this->reportRowsCount !== null) {
            if ($this->leadingReportRows === null) $this->leadingReportRows = max(0, $this->itemsCount - $this->reportRowsCount);
            $this->currentResult = ($this->currentResult ?? 0) + 1;
            if ($this->currentResult <= $this->leadingReportRows) return true;
            $this->calc();
            $index = $this->currentResult - $this->leadingReportRows;

            return $index > $this->rangeStart && $index <= $this->rangeEnd;
        }

        return parent::isOnPage();
    }


    public function setLimit(&$query)
    {
        $countQuery = clone $query;
        $this->itemsCount = $countQuery->count();
        $this->calc();
        $query->startFrom($this->rangeStart);
        $query->limit($this->rangeEnd - $this->rangeStart);
    }


    public function getHtml($link = null)
    {
        // Resolve this marker after Markdown conversion; emit only once per detail.
        if ($this->summaryEmitted) return '';
        $this->summaryEmitted = true;

        return '<p>' . $this->summaryToken . '</p>';
    }


    /** Добавя навигация със запазени параметри на изгледа и обхват на сумите. */
    public static function getSummary($context, &$body = null)
    {
        $result = '';
        $hiddenTabs = $context->hiddenDetailTabs ?? array();
        foreach ($context->pagers ?? array() as $entry) {
            $pager = $entry['pager'];
            // Детайл от скрит таб не е изнесен - страниците му не са на показаната таблица
            if (isset($entry['detail']) && isset($hiddenTabs[$entry['detail']])) continue;
            $pager->calc();
            // A complete first page needs no navigation, including empty details.
            if ($pager->requestedPage == 1 && $pager->pagesCount <= 1) {
                if ($body !== null && $pager->summaryToken) {
                    $body = str_replace($pager->summaryToken, '', $body);
                }
                continue;
            }
            $caption = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($entry['caption']), ENT_QUOTES, 'UTF-8')));
            $pages = max(1, (int) $pager->pagesCount);
            $range = $pager->rangeEnd > $pager->rangeStart
                ? ($pager->rangeStart + 1) . '-' . $pager->rangeEnd : 'none';
            $page = $pager->requestedPage;
            $next = $page < $pages ? (string) ($page + 1) : 'none';
            $summary = "{$caption}: page {$page}; total pages {$pages}; rows {$range} of {$pager->itemsCount}; perPage {$pager->itemsPerPage}; next page: {$next}. Totals refer to the full document.";
            $view = empty($context->withDocuments) ? array() : array('withDocuments' => true);
            $tab = $context->tab ?? null;
            if ($tab !== null) $view['tab'] = $tab;
            if ($page < $pages && !empty($context->docHandle)) {
                $arguments = array('docHandle' => $context->docHandle, 'page' => $page + 1);
                // Omit perPage when each detail uses its own default page size.
                if ($context->perPage !== null) $arguments['perPage'] = $context->perPage;
                $summary .= "\nRead the next page with " . aida_Commands::name('documents.get') . ': ' . json_encode($arguments + $view, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '.';
                // A short detail at the default page size is cheaper to read whole than page by page.
                if ($page == 1 && $context->perPage === null && $pager->itemsCount <= self::ALL_ROWS_HINT_LIMIT) {
                    $all = array('docHandle' => $context->docHandle, 'perPage' => (int) $pager->itemsCount) + $view;
                    $summary .= "\nRead all {$pager->itemsCount} rows at once with " . aida_Commands::name('documents.get') . ': ' . json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '.';
                }
            }
            // Страница след края при сменен perPage: редовете са на първите страници, не липсват
            if ($page > $pages && $pager->itemsCount > 0 && !empty($context->docHandle)) {
                $first = array('docHandle' => $context->docHandle, 'perPage' => (int) $pager->itemsPerPage) + $view;
                $summary .= "\nThis page is past the end: at perPage {$pager->itemsPerPage} all {$pager->itemsCount} rows are on pages 1-{$pages}, so none were skipped. Read them with " . aida_Commands::name('documents.get') . ': ' . json_encode($first, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '.';
            }
            if ($body !== null && $pager->summaryToken && strpos($body, $pager->summaryToken) !== false) {
                $body = str_replace($pager->summaryToken, $summary, $body);
            } else {
                // Custom layouts may omit the native pager. Keep their navigation visible.
                $result .= $summary . "\n";
            }
        }

        return $result === '' ? '' : "\nDetail pagination (totals refer to the full document):\n{$result}\n";
    }
}
