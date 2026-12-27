<?php


/**
 * Съдържанието на документ като текст за модела: страници, раздели и филтър по редове.
 * Експортите на bgERP остават както са. Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentContent extends doc_plg_LlmExportable
{
    /** Колко реда от "История" се показват */
    const HISTORY_ROWS = 100;

    /**
     * Регулярен израз за текстовия линк към файл от fileman_Files::getLink в 'plain' режим.
     * Копие на fileman_RichTextPlg::FILE_LINK_PATTERN за bgERP без режим 'renderForLlm'.
     */
    const FILE_LINK_PATTERN = "/(?:Файл|File): (?'name'(?:(?!(?:Файл|File): ).)+?) \\( (?'url'https?:\\/\\/\\S*?(?:[?&]fh=|fileman_Files\\/single\\/)(?'fh'[a-z0-9]{4,32})\\S*?) \\)/iu";

    /** Табовете на детайлите от последното рендиране: tabs (име => заглавие), shown */
    public static $lastDetailTabs = null;


    /** Рендира поисканата страница и запазва избрания раздел в подсказките за продължение. */
    public static function render($mvc, $id, $page, $perPage = null, $rowFilter = null, $withJobs = false, $fresh = false, $withDocuments = false, $tab = null, $detailTab = false, $snapshot = null, $trace = null)
    {
        $rec = clone ($snapshot ?? ($fresh ? $mvc->fetch($id, '*', false) : $mvc->fetchRec($id)));
        // With a row filter the whole report is rendered once and the matching rows are paged afterwards.
        $context = (object) array('mvc' => $mvc, 'id' => $id, 'docHandle' => '#' . $mvc->getHandle($id),
            'page' => $rowFilter ? 1 : $page, 'perPage' => $rowFilter ? null : $perPage, 'pagers' => array(), 'plugins' => array(),
            'withDocuments' => $withDocuments, 'tab' => $tab);
        // core_Master избира поискания таб на детайл и изброява всичките (само за този документ)
        $detailTabs = (object) array('owner' => $mvc->className . '|' . $id, 'select' => $tab, 'tabs' => array(), 'shown' => array());
        self::$lastDetailTabs = $detailTabs;
        $modes = array('text' => 'plain', 'aiDocumentExport' => $context, 'documentExportPaging' => null,
            'ONLY_ATTACHED_FILES' => true, 'renderForTxtExport' => true, 'forceDownload' => true, 'renderForAI' => false, 'renderForLlm' => true,
            'llmDetailTabs' => $detailTabs);
        // Reads must not recalculate articles (EngView); only drafts still need their native live prices.
        if ($mvc instanceof cat_Products || ($rec->state ?? null) !== 'draft') $modes['doNotCalculate'] = true;
        foreach ($modes as $name => $value) Mode::push($name, $value);
        $modeDepth = count(Mode::$stack);
        $requestName = 'aiDocumentExport' . spl_object_hash($context);
        $request = array('frameTab' => 'table' . ($rec->containerId ?? ''), 'Sort' . ($rec->containerId ?? '') => '');
        // Детайли със собствен страньор по документа (напр. операциите на задание) следват page
        if (!$rowFilter && $page > 1) {
            $request[core_Pager::getPageVar($mvc->className, $id)] = $page;
        }
        // Таблицата със заданията на сделка (deals_DealMaster) е екранна и дълга; идва само при поискване
        if (!$withJobs) {
            $request['dealTab'] = 'Document';
        }
        // Изгледът „Подробно“ на транспортната линия (trans_LineDetails) показва и редовете на документите ѝ
        if ($withDocuments) {
            $request['lineTab'] = 'detailed';
        }
        // Раздел, вече проверен срещу getTabs(); разходите (Sid) и историята (Cid) са отделни изгледи
        if ($tab === 'Expenses') {
            $request['Sid'] = $rec->containerId ?? null;
        } elseif ($tab !== null && !$detailTab && !in_array($tab, array('History', 'Used'))) {
            $request['docTab' . ($rec->containerId ?? '')] = $tab;
        }
        // Някои горни табове (напр. "Въвеждане" на инвентаризацията) подготвят данни само ако са избрани в заявката
        if ($detailTab) {
            $request['TabTop' . ($rec->containerId ?? '')] = $tab;
        }
        Request::push($request, $requestName, true);
        try {
            self::attach($mvc);
            $driver = $mvc instanceof frame2_Reports ? $mvc->getDriver($rec) : null;
            if ($driver instanceof frame2_driver_TableData) {
                $rec->data = is_object($rec->data ?? null) ? clone $rec->data : new stdClass();
                $rec->data->recs = is_array($rec->data->recs ?? null) ? $rec->data->recs : array();
                if (!empty($rec->data->recs['_total']->_isSummary)) unset($rec->data->recs['_total']);
                $rowsCount = count($rec->data->recs);
                $pager = aida_utility_ExportPager::create($rec->title ?? 'Report results', $rowFilter ? max(1, $rowsCount) : ($rec->listItemsPerPage ?? 10));
                $pager->reportRowsCount = $rowsCount;
                // Legacy TableData preserves a supplied Pager when rendering in plain mode.
                $rec->data->Pager = $pager;
            }
            if ($trace) $trace->marks['html'] = hrtime(true);
            $html = $mvc->getInlineDocumentBody($id, 'plain', (object) array('rec' => $rec));
            if ($trace) $trace->marks['markdown'] = hrtime(true);
            $body = self::convertHtmlToLlmMarkdown(self::prepareHtmlForMarkitdown($html->getContent()));

            // Показва се само избраният таб на детайлите - останалите се изброяват, за да може да се поискат
            if ($trace) $trace->marks['header'] = hrtime(true);
            $tabsHint = '';
            if (countR($detailTabs->tabs) > 1) {
                $tabList = array();
                foreach ($detailTabs->tabs as $name => $caption) {
                    $tabList[] = "{$name} ({$caption}" . (isset($detailTabs->shown[$name]) ? ', shown' : '') . ')';
                }
                $tabsHint = 'Detail tabs (read another with ' . aida_Commands::name('documents.get') . ' tab=<name>): ' . implode(', ', $tabList) . "\n\n";
            }
            // An unlisted name is a potential detail tab, never an authorized log or expense view.
            if (!$detailTab && $tab === 'Expenses') {
                $body = '## ' . tr('Разходи') . "\n\n" . self::renderExpenses($mvc, $id, $rec) . "\n\n" . $body;
            } elseif (!$detailTab && $tab === 'History') {
                $body = '## ' . tr('История') . "\n\n" . self::renderHistory($mvc, $id) . "\n\n" . $body;
            } elseif (!$detailTab && $tab === 'Used') {
                $body = '## ' . tr('Използване') . "\n\n" . self::renderUsed($rec) . "\n\n" . $body;
            }
            $context->hiddenDetailTabs = array_diff_key($detailTabs->tabs, $detailTabs->shown);
            $pagination = aida_utility_ExportPager::getSummary($context, $body);
            // Съдържанието е чуждо, а подсказките на bgERP за страниците остават извън разделителите
            if ($rowFilter) {
                $body = aida_utility_ExternalData::sanitize($body);
                $body = self::filterTableRows($body, $rowFilter, $page, $perPage ?: ($rec->listItemsPerPage ?? 10), $context->docHandle ?? null, $tab,
                    array('aida_utility_ExternalData', 'aside'));
                $pagination = '';
                $body = aida_utility_ExternalData::enclose($body);
            } else {
                $body = aida_utility_ExternalData::wrap($body);
            }
            $body = $tabsHint . $body;
            // The header needs only the state; the body already verbalized the document.
            $row = (object) array('state' => $mvc->getVerbal($rec, 'state'));
            $author = doc_plg_TxtExportable::getAuthorName($mvc, $rec);
            $rank = $author !== null ? aida_utility_UserRanks::get($rec->createdBy ?? null) : null;
            if ($rank !== null) $author = substr($author, -1) === ')' ? substr($author, 0, -1) . ", {$rank})" : "{$author} ({$rank})";
            $text = doc_plg_TxtExportable::buildInfoHeader($mvc, $id, $row, $author) . aida_utility_UserRanks::annotate($body);
            $text .= "\n" . $pagination;
            $text = cms_GalleryRichTextPlg::replaceImageTagsWithFileTag($text);
            $mvc->invoke('AfterAfterGetLlmExport', array(&$text, $rec, array('page' => $page, 'perPage' => $perPage)));

            // Резервен вариант за bgERP без режим 'renderForLlm'
            return self::replaceFileLinksWithTags($text);
        } finally {
            foreach (array_reverse($context->plugins) as $target) $target->unloadPlugin('aiDocumentExport');
            Request::pop($requestName);
            // Прекъснат native код оставя push-овете си (напр. core_Lg::push) над нашите - иначе pop маскира грешката
            while (count(Mode::$stack) > $modeDepth) Mode::pop();
            foreach (array_reverse(array_keys($modes)) as $name) Mode::pop($name);
        }
    }


    /**
     * Разделите на документа, достъпни за текущия потребител: име => заглавие
     * (doc_plg_Tabs и разходите на разходен обект, които в екрана се отварят от "N разходи")
     */
    public static function getTabs($mvc, $rec)
    {
        $res = array();
        if (empty($rec->containerId)) return $res;

        if ($mvc->hasPlugin('doc_plg_Tabs')) {
            $data = (object) array('rec' => $rec);
            $mvc->prepareDocumentTabs($data);
            $Tabs = $data->tabs ?? null;
            if ($Tabs instanceof core_Tabs && $Tabs->count() > 1) {
                $captions = $Tabs->captions ?? array();
                foreach (array_keys($Tabs->getTabs()) as $name) {
                    $res[$name] = trim(strip_tags(tr($captions[$name] ?? $name)));
                }
            }
        }

        // Всеки разходен обект има запис тук, и преди първото отнасяне; ролите са като на "N разходи"
        if (haveRole('ceo,acc,purchase,sales') && doc_ExpensesSummary::fetchField(array('#containerId = [#1#]', (int) $rec->containerId), 'id')) {
            $res['Expenses'] = tr('Разходи');
        }

        // Advertise available queries without counting rows on every read, including cache hits.
        if (!core_Users::haveRole('partner')) {
            $res['History'] = tr('История');
            $res['Used'] = tr('Използване');
        }

        return $res;
    }


    /**
     * Документите, използвали този (създадени от него или цитиращи го), както в "N използвания"
     */
    protected static function renderUsed($rec)
    {
        $Pager = cls::get('core_Pager', array('itemsPerPage' => self::HISTORY_ROWS));
        $query = doclog_Used::getQuery();
        $query->where(array('#usedContainerId = [#1#]', (int) $rec->containerId));
        $query->orderBy('createdOn', 'DESC');
        $Pager->setLimit($query);

        $rows = array();
        while ($uRec = $query->fetch()) {
            $row = doclog_Used::recToVerbal($uRec);

            // С хендъл, за да може да се цитира; недостъпните остават както в екрана
            try {
                $Doc = doc_Containers::getDocument($uRec->containerId);
                if ($Doc->haveRightFor('single')) {
                    $handle = $Doc->getHandle();
                    $title = (string) $Doc->getTitleById();
                    $row->containerId = '#' . (strpos($title, $handle) === 0 ? $title : "{$handle} {$title}");
                }
            } catch (core_exception_Expect $e) {
            }
            $rows[] = $row;
        }
        if (empty($rows)) return doc_plg_LlmExportable::systemNote('No usage records.');

        $table = cls::get('core_TableView')->get($rows, 'createdOn=Дата,containerId=Документ,createdBy=От');
        $res = self::convertHtmlToLlmMarkdown(self::prepareHtmlForMarkitdown($table->getContent()));
        $total = (int) ($Pager->itemsCount ?? 0);
        if ($total > count($rows)) {
            $res .= "\n\n" . doc_plg_LlmExportable::systemNote('Latest ' . count($rows) . " of {$total} entries");
        }

        return $res;
    }


    /**
     * Действията с документа, както в "История", най-новите първи
     */
    protected static function renderHistory($mvc, $id)
    {
        $Pager = cls::get('core_Pager', array('itemsPerPage' => self::HISTORY_ROWS));
        $recs = log_Data::getRecs($mvc, $id, $Pager);
        if (empty($recs)) return doc_plg_LlmExportable::systemNote('No action log entries.');

        $rows = log_Data::getRows($recs, array('actTime', 'userId', 'actionCrc'));
        $table = cls::get('core_TableView')->get($rows, 'actTime=Дата,userId=Потребител,actionCrc=Действие');
        $res = self::convertHtmlToLlmMarkdown(self::prepareHtmlForMarkitdown($table->getContent()));
        $res = doc_plg_LlmExportable::systemNote('Action log: every row, including document posting, records an action by the listed user/account. Only date, user and action are shown, not accounting journal entries, accounts or amounts.') . "\n\n" . $res;
        $total = (int) ($Pager->itemsCount ?? 0);
        if ($total > count($recs)) {
            $res .= "\n\n" . doc_plg_LlmExportable::systemNote('Latest ' . count($recs) . " of {$total} entries");
        }

        return $res;
    }


    /**
     * Таблицата с отнесените разходи към разходния обект, както в изгледа "N разходи"
     */
    protected static function renderExpenses($mvc, $id, $rec)
    {
        $Expenses = cls::get('doc_ExpensesSummary');
        $data = (object) array('masterMvc' => $mvc, 'masterId' => $id, 'masterData' => (object) array('rec' => $rec));
        $Expenses->prepareExpenses($data);
        $tpl = $Expenses->renderExpenses($data);
        if (!($tpl instanceof core_ET)) return '';

        return self::convertHtmlToLlmMarkdown(self::prepareHtmlForMarkitdown($tpl->getContent()));
    }


    /**
     * Извежда ставките, основите след отстъпки и ДДС от стандартното изчисляване на документа.
     * Сумите са във валутата на документа, включително при фактури с отделна отчетна валута.
     * Не преизчислява цени и не извлича допълнително редове.
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     * @param stdClass|null $total
     * @return string
     */
    public static function renderVatBreakdown($mvc, $rec, $total)
    {
        if (empty($rec->currencyId) || !is_array($total->vats ?? null) || !$total->vats
            || !doc_plg_HidePrices::canSeePriceFields($mvc, $rec)) return '';

        $vatMode = $rec->chargeVat ?? $rec->vatRate ?? null;
        if (!in_array($vatMode, array('yes', 'separate', 'no', 'exempt'), true)) return '';
        $rows = '';
        foreach ($total->vats as $rate => $amounts) {
            if (!is_numeric($rate) || !is_numeric($amounts->sum ?? null) || !is_numeric($amounts->amount ?? null)) continue;
            $rateText = in_array($vatMode, array('no', 'exempt'), true) ? 'Not charged'
                : rtrim(rtrim(number_format($rate * 100, 2, '.', ''), '0'), '.') . '%';
            $rows .= '<tr><td>' . $rateText . '</td><td>' . number_format($amounts->sum, 2, '.', '')
                . '</td><td>' . number_format($amounts->amount, 2, '.', '') . '</td></tr>';
        }
        if ($rows === '') return '';

        return '<h3>VAT breakdown (full document, after discounts; '
            . htmlspecialchars($rec->currencyId, ENT_QUOTES, 'UTF-8') . ')</h3>'
            . '<table><thead><tr><th>VAT rate</th><th>Tax base</th><th>VAT amount</th></tr></thead><tbody>'
            . $rows . '</tbody></table>';
    }


    /**
     * Keeps only the Markdown table rows that match the filter and pages the matches.
     *
     * A row matches when any search term occurs (case-insensitive substring) in its cells,
     * or in the cells of one column when "column" names a header. Every table in the body is
     * filtered; each one is followed by its own summary with the exact next-page call.
     *
     * @param string      $body       Markdown with the whole report rendered on one page
     * @param array       $filter     search (list of terms), column (optional header text)
     * @param int         $page
     * @param int         $perPage
     * @param string|null $docHandle
     * @param string|null $tab        Провереното име на избрания раздел
     * @param callable|null $aside    Огражда бележките на bgERP в оградения текст (aida_utility_ExternalData::aside)
     *
     * @return string
     */
    public static function filterTableRows($body, $filter, $page, $perPage, $docHandle = null, $tab = null, $aside = null)
    {
        $terms = array_values(array_filter(array_map('strval', (array) ($filter['search'] ?? array())), 'strlen'));
        $column = isset($filter['column']) && (string) $filter['column'] !== '' ? (string) $filter['column'] : null;
        $page = max(1, (int) $page);
        $perPage = max(1, (int) $perPage);
        $filterJson = array('search' => $terms);
        if ($column !== null) $filterJson['column'] = $column;

        $lines = explode("\n", $body);
        $count = count($lines);
        $out = array();
        for ($i = 0; $i < $count; $i++) {
            $line = $lines[$i];
            // A table starts with a header row followed by the separator row.
            if (!self::isTableLine($line) || $i + 1 >= $count || !preg_match('/^\|\s*:?-{3,}/', $lines[$i + 1])) {
                $out[] = $line;
                continue;
            }
            $headers = self::tableCells($line);
            $out[] = $line;
            $out[] = $lines[$i + 1];
            $rows = array();
            for ($i += 2; $i < $count && self::isTableLine($lines[$i]); $i++) $rows[] = $lines[$i];
            $i--;

            $target = null;
            if ($column !== null) {
                foreach ($headers as $index => $caption) {
                    if (self::containsText($caption, $column)) { $target = $index; break; }
                }
            }
            $matched = array();
            foreach ($rows as $row) {
                $cells = self::tableCells($row);
                $haystack = $target === null ? implode(' ', $cells) : (string) ($cells[$target] ?? '');
                foreach ($terms as $term) {
                    if (self::containsText($haystack, $term)) { $matched[] = $row; break; }
                }
            }

            $total = count($matched);
            $pages = max(1, (int) ceil($total / $perPage));
            $offset = ($page - 1) * $perPage;
            $slice = array_slice($matched, $offset, $perPage);
            foreach ($slice as $row) $out[] = $row;

            $range = $slice ? ($offset + 1) . '-' . ($offset + count($slice)) : 'none';
            $next = $page < $pages ? (string) ($page + 1) : 'none';
            $summary = 'Row filter ' . json_encode($filterJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                . ": {$total} of " . count($rows) . " table rows match; page {$page}; total pages {$pages}; rows {$range} of {$total}; perPage {$perPage}; next page: {$next}. Totals refer to the full document.";
            if ($column !== null && $target === null) $summary .= " Column \"{$column}\" not found; all columns were searched.";
            if ($page < $pages && $docHandle) {
                $arguments = array('docHandle' => $docHandle, 'page' => $page + 1, 'perPage' => $perPage, 'rowFilter' => $filterJson);
                if ($tab !== null) $arguments['tab'] = $tab;
                $summary .= "\nRead the next page with " . aida_Commands::name('documents.get') . ': ' . json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '.';
            }
            $out[] = '';
            // Бележката е на bgERP: при ограден текст остава извън разделителите
            $out[] = $aside ? call_user_func($aside, $summary) : $summary;
        }

        return implode("\n", $out);
    }


    protected static function isTableLine($line)
    {
        return is_string($line) && isset($line[0]) && $line[0] === '|';
    }


    /** Cells of a Markdown table row, with escaped pipes restored. */
    protected static function tableCells($line)
    {
        $parts = preg_split('/(?<!\\\\)\|/', trim($line));
        array_shift($parts);
        array_pop($parts);

        return array_map(function ($cell) { return trim(str_replace('\\|', '|', $cell)); }, $parts);
    }


    protected static function containsText($haystack, $needle)
    {
        if ($needle === '') return false;
        if (function_exists('mb_stripos')) return mb_stripos($haystack, $needle, 0, 'UTF-8') !== false;

        return stripos($haystack, $needle) !== false;
    }


    public static function attach($mvc)
    {
        $context = Mode::get('aiDocumentExport');
        if (!isset($mvc->getPlugins()['aiDocumentExport'])) {
            $mvc->loadSingle('aiDocumentExport', 'aida_plg_DocumentExport');
            $context->plugins[] = $mvc;
        }
    }


    /** Prime native reference caches using only the IDs present in the selected fields. */
    public static function cacheReferences($mvc, $rec, $fields)
    {
        if (!is_object($rec)) return;
        $fields = $fields === '*' ? ($mvc->fields ?? array()) : arr::make($fields, true);
        $references = array();
        foreach ($fields as $name => $caption) {
            $type = $mvc->fields[$name]->type ?? null;
            $value = $rec->{$name} ?? null;
            if ($value === null || $value === '' || !is_object($type) || empty($type->params['mvc'])) continue;
            // Custom reference types keep their own resolution and virtual records.
            if (get_class($type) === 'type_Key') {
                $ids = array($value);
            } elseif (get_class($type) === 'type_Keylist') {
                $ids = keylist::toArray($value);
            } else {
                continue;
            }
            foreach ($ids as $id) {
                if (ctype_digit((string) $id) && (int) $id > 0) {
                    $references[$type->params['mvc']][(int) $id] = (int) $id;
                }
            }
        }
        foreach ($references as $class => $ids) {
            $target = cls::get($class);
            if (!($target instanceof core_Mvc)
                || (new ReflectionMethod($target, 'fetch'))->getDeclaringClass()->getName() !== 'core_Mvc') continue;
            foreach ($ids as $id) {
                if ($target->fetch($id, '*', 'only')) unset($ids[$id]);
            }
            if (!$ids) continue;
            $query = $target->getQuery();
            $query->in('id', $ids);
            $query->limit(count($ids));
            while ($query->fetchAndCache()) {}
        }
    }


    public static function convertHtmlToLlmMarkdown($html)
    {
        $dom = new DOMDocument();
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
        $tables = array();
        $prefix = 'AIDOCUMENTTABLE' . md5($html);
        // XPath, не getElementsByTagName(): обхождането му на PHP < 8.3 е квадратично
        foreach (array_reverse(iterator_to_array((new DOMXPath($dom))->query('//table'))) as $table) {
            $markdown = self::llmDataTable($table, $prefix);
            if ($markdown === null) {
                // The legacy layout converter skips rowspans, including the invoice number/date cell.
                foreach (self::llmTableRows($table) as $row) {
                    foreach (self::llmRowCells($row) as $cell) {
                        if ((int) $cell->getAttribute('rowspan') <= 1) continue;
                        $block = $dom->createElement('div');
                        while ($cell->firstChild) $block->appendChild($cell->firstChild);
                        $table->parentNode->insertBefore($block, $table);
                        $row->removeChild($cell);
                    }
                }
                continue;
            }
            $token = $prefix . count($tables);
            // Вложените таблици са преобразувани преди външната; strtr не търси в заменения текст
            $tables[$token] = "\n\n" . preg_replace("/\n{3,}/", "\n\n", strtr($markdown, $tables)) . "\n\n";
            $table->parentNode->replaceChild($dom->createTextNode($token), $table);
        }
        $break = $prefix . 'BR';
        self::llmSeparateValueCells($dom, $break);
        // Reuse the established layout, file-handle and caption conversion on older bgERP.
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $body = $dom->getElementsByTagName('body')->item(0);
            $text = parent::convertHtmlToLlmMarkdown($body ? $dom->saveHTML($body) : $html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
        // Маркерът минава през HTML като текст; <br> в стойността става „; “ (след изречение - интервал)
        if (strpos($text, $break) !== false) {
            $text = aida_utility_Text::joinSeparated(str_replace($break, "\x1E", $text));
        }

        return trim(strtr($text, $tables));
    }

    /**
     * bgERP слепва в един ред, без разделители, вложените таблици, списъци и <br> в клетката-стойност след надпис
     * („Участъци:“ + таблицата на топлия печат = „FoilWidth, cmHeight…“). Тук таблиците и списъците стават текст
     * с разделители (aida_utility_Text::clean()), а <br> - $break. Надписът се търси като в llmDomWalk().
     */
    protected static function llmSeparateValueCells(DOMDocument $dom, $break)
    {
        // Заменените възли се пазят, иначе редовете на вложените таблици в списъка вече не съществуват
        $replaced = array();
        foreach (iterator_to_array((new DOMXPath($dom))->query('//tr')) as $row) {
            $cells = array();
            foreach (self::llmRowCells($row) as $cell) {
                if ((int) $cell->getAttribute('rowspan') <= 1) $cells[] = $cell;
            }
            if (count($cells) < 2) continue;
            $capIdx = null;
            if (strtolower($cells[0]->nodeName) === 'th' && self::llmCellIsSimpleCaption($cells[0])) {
                $capIdx = 0;
                foreach (array_slice($cells, 1) as $cell) {
                    if (strtolower($cell->nodeName) !== 'td') $capIdx = null;
                }
            }
            foreach ($cells as $i => $cell) {
                if ($capIdx !== null || !self::llmCellIsSimpleCaption($cell)) break;
                if (substr(trim(preg_replace('/\s+/u', ' ', self::llmNodeText($cell))), -1) === ':') $capIdx = $i;
            }
            if ($capIdx === null) continue;
            foreach (array_slice($cells, $capIdx + 1) as $cell) {
                self::llmSeparateNode($dom, $cell, $break, $replaced);
            }
        }
    }

    /**
     * Едноредовият текст на клетка от таблица с данни: блоковете, елементите на списък, <br> и клетките вътре
     * в нея се разделят (описанието на артикула в ред: „… (H)Материал“ ставаше слепено)
     */
    protected static function llmCellText(DOMNode $cell)
    {
        $copy = $cell->cloneNode(true);
        self::llmMarkBoundaries($copy);

        return trim(aida_utility_Text::joinSeparated(trim(preg_replace('/\s+/u', ' ', self::llmNodeText($copy)))));
    }

    protected static function llmMarkBoundaries(DOMNode $node)
    {
        static $blocks = array('div', 'p', 'li', 'ul', 'ol', 'dl', 'dt', 'dd', 'table', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre');
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $child->nodeValue = self::llmTextBreaks($child->nodeValue, "\x1E");
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) continue;
            $tag = strtolower($child->nodeName);
            if ($tag === 'br') {
                $node->replaceChild($node->ownerDocument->createTextNode("\x1E"), $child);
                continue;
            }
            self::llmMarkBoundaries($child);
            // Маркерите като в aida_utility_Text::clean(): \x1D - ред, \x1E - блок, \x1F - пред следваща клетка
            if ($tag === 'tr' || in_array($tag, $blocks)) {
                $mark = $tag === 'tr' ? "\x1D" : "\x1E";
                $node->insertBefore($node->ownerDocument->createTextNode($mark), $child);
                $node->insertBefore($node->ownerDocument->createTextNode($mark), $child->nextSibling);
            } elseif ($tag === 'td' || $tag === 'th') {
                for ($next = $child->nextSibling; $next && $next->nodeType !== XML_ELEMENT_NODE; $next = $next->nextSibling) {}
                if ($next && in_array(strtolower($next->nodeName), array('td', 'th'))) {
                    $node->insertBefore($node->ownerDocument->createTextNode("\x1F"), $next);
                }
            }
        }
    }

    /** В режим plain bgERP пише нов ред вместо <br> („Black\nГръб:“); празните редове от форматирането не се броят */
    protected static function llmTextBreaks($text, $mark)
    {
        return strpos($text, "\n") === false ? $text : preg_replace('/(?<=\S)[ \t\r]*\n\s*(?=\S)/u', $mark, $text);
    }

    protected static function llmSeparateNode(DOMDocument $dom, DOMNode $node, $break, &$replaced)
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $child->nodeValue = self::llmTextBreaks($child->nodeValue, $break);
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) continue;
            $tag = strtolower($child->nodeName);
            if (in_array($tag, array('table', 'ul', 'ol'))) {
                $replaced[] = $node->replaceChild($dom->createTextNode(' ' . aida_utility_Text::clean($dom->saveHTML($child)) . ' '), $child);
            } elseif ($tag === 'br') {
                $replaced[] = $node->replaceChild($dom->createTextNode($break), $child);
            } else {
                self::llmSeparateNode($dom, $child, $break, $replaced);
            }
        }
    }

    /** Първият ред е само от клетки td.sum-th (поне две) и след него има редове със стойности */
    protected static function llmIsCaptionRow(array $rows)
    {
        if (count($rows) < 2) return false;
        $cells = self::llmRowCells($rows[0]);
        if (count($cells) < 2) return false;
        foreach ($cells as $cell) {
            if (!preg_match('/(^|\s)sum-th(\s|$)/', $cell->getAttribute('class'))) return false;
        }

        return true;
    }

    /**
     * Convert real column headers and merged cells without treating layout tables as data.
     * A row that is only nested tables (their $prefix tokens in one cell) splits the table around them.
     */
    protected static function llmDataTable(DOMNode $table, $prefix = null)
    {
        $rows = self::llmTableRows($table);
        $headersCount = 0;
        foreach ($rows as $row) {
            $cells = self::llmRowCells($row);
            $header = strtolower($row->parentNode->nodeName) === 'thead';
            if (!$header && $cells) {
                $header = true;
                foreach ($cells as $cell) {
                    if (strtolower($cell->nodeName) !== 'th') $header = false;
                }
            }
            if (!$header) break;
            $headersCount++;
        }
        // Обобщаващите блокове на bgERP (операция, задание, сделка) надписват колоните с td.sum-th, не с th
        $captionRow = !$headersCount && self::llmIsCaptionRow($rows);
        if ($captionRow) $headersCount = 1;
        if (!$headersCount) return null;

        $blocks = array();
        if ($prefix !== null && strpos($table->textContent, $prefix) !== false) {
            foreach ($rows as $r => $row) {
                if (strpos($row->textContent, $prefix) === false) continue;
                $cells = self::llmRowCells($row);
                $text = count($cells) === 1 ? $cells[0]->textContent : '';
                // Nested tables beside other text or cells keep the layout conversion.
                if ($r < $headersCount || !preg_match_all("/{$prefix}\\d+/", $text, $tokens)
                    || trim(preg_replace("/{$prefix}\\d+/", '', $text)) !== '') return null;
                $blocks[$r] = implode("\n\n", $tokens[0]);
            }
        }

        $grid = array();
        $width = 0;
        foreach ($rows as $r => $row) {
            $grid[$r] = $grid[$r] ?? array();
            $column = 0;
            foreach (self::llmRowCells($row) as $cell) {
                while (isset($grid[$r][$column])) $column++;
                $colspan = max(1, min(100, (int) $cell->getAttribute('colspan')));
                $rowspan = max(1, min(count($rows) - $r, (int) $cell->getAttribute('rowspan')));
                $value = self::llmCellText($cell);
                $value = str_replace(array('\\', '|', '<', '>'), array('\\\\', '\\|', '&lt;', '&gt;'), $value);
                for ($dr = 0; $dr < $rowspan; $dr++) {
                    for ($dc = 0; $dc < $colspan; $dc++) {
                        // Group captions occupy one cell; parent column headings repeat.
                        // Под td.sum-th клетката с rowspan е страничен блок, не група - не се повтаря по редовете.
                        $repeat = $r < $headersCount || ($dc === 0 && ($dr === 0 || !$captionRow));
                        $grid[$r + $dr][$column + $dc] = $repeat ? $value : '';
                    }
                }
                $column += $colspan;
            }
            $width = max($width, count($grid[$r]) ? max(array_keys($grid[$r])) + 1 : 0);
        }
        if (!$width) return null;

        $headers = array();
        for ($column = 0; $column < $width; $column++) {
            $parts = array();
            for ($r = 0; $r < $headersCount; $r++) {
                $value = $grid[$r][$column] ?? '';
                if ($value !== '' && !in_array($value, $parts, true)) $parts[] = $value;
            }
            $headers[] = implode(' / ', $parts);
        }
        $header = '| ' . implode(' | ', $headers) . " |\n| " . implode(' | ', array_fill(0, $width, '---')) . ' |';
        $result = '';
        $open = false;
        for ($r = $headersCount; $r < count($rows); $r++) {
            if (isset($blocks[$r])) {
                $result .= ($result === '' ? '' : "\n\n") . $blocks[$r];
                $open = false;
                continue;
            }
            // The rows after a nested table continue under the same headers.
            if (!$open) {
                $result .= ($result === '' ? '' : "\n\n") . $header;
                $open = true;
            }
            $values = array();
            for ($column = 0; $column < $width; $column++) $values[] = $grid[$r][$column] ?? '';
            $result .= "\n| " . implode(' | ', $values) . ' |';
        }
        if ($result === '') $result = $header;

        foreach ($table->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE && strtolower($child->nodeName) === 'caption') {
                $caption = trim(preg_replace('/\s+/u', ' ', self::llmNodeText($child)));
                if ($caption !== '') $result = $caption . "\n\n" . $result;
            }
        }

        return $result;
    }


    /**
     * Превръща текстовите линкове "Файл: име ( url )" в [file=XXXXXX]име[/file] (размер) тагове.
     * Нов bgERP ги рендира така директно (режим 'renderForLlm'); това е резервният вариант, когато
     * пакетът на Аида е обновен преди bgERP. Може да отпадне, щом fileman_RichTextPlg::getLlmTag е навсякъде.
     *
     * @param string $text
     *
     * @return string
     */
    public static function replaceFileLinksWithTags($text)
    {
        if (!is_string($text) || strpos($text, 'fileman_') === false) return $text;

        if (method_exists('fileman_RichTextPlg', 'replaceFileLinksWithLlmTags')) {

            return fileman_RichTextPlg::replaceFileLinksWithLlmTags($text);
        }

        return self::replaceFileLinksWithTagsLegacy($text);
    }


    /**
     * Същото като replaceFileLinksWithTags, без да разчита на нов код в bgERP
     *
     * @param string $text
     *
     * @return string
     */
    public static function replaceFileLinksWithTagsLegacy($text)
    {
        if (!is_string($text) || strpos($text, 'fileman_') === false) return $text;

        $text = preg_replace_callback(self::FILE_LINK_PATTERN, function ($match) {
            $res = "[file={$match['fh']}]" . trim($match['name']) . '[/file]';
            $fileLen = fileman_Files::fetchByFh($match['fh'])->fileLen ?? null;
            if (isset($fileLen)) {
                Mode::push('text', 'plain');
                $res .= ' (' . cls::get('fileman_FileSize')->toVerbal($fileLen) . ')';
                Mode::pop('text');
            }

            return $res;
        }, $text);

        // Съседни тагове без разделител (списъкът с прикачени файлове на имейл) - на отделни редове
        return preg_replace('/(\[\/file\](?: \([^()\n]*\))?)(?=\[file=)/', "$1\n", $text);
    }
}
