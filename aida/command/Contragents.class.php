<?php


/**
 * Команди за контрагентите: фирми със стари отношения, статистика на отношенията и търговски условия.
 * Къде са проверките за реактивация, идва от контекста (reactivationChecks), ако инсталацията ги пази.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Contragents
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');

        return array(
            'contragents.findDormant' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('inactiveBefore' => $text, 'selectionBasis' => $text, 'search' => $text, 'limit' => $int, 'start' => $int, 'skipCheckedMonths' => $int),
                    'required'   => array('inactiveBefore'),
                ),
            ),
            'contragents.getStats' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('companyId' => $int),
                    'required'   => array('companyId'),
                ),
            ),
            'contragents.getParams' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('folderHandle' => $text),
                    'required'   => array('folderHandle'),
                ),
            ),
            'contragents.setParam' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('folderHandle' => $text, 'paramId' => $int, 'paramName' => $text, 'value' => $text),
                    'required'   => array('folderHandle', 'value'),
                ),
            ),
            // Проверка дали си струва фирмата да се потърси отново
            'contragents.recordCheck' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('companyId' => $int, 'verdict' => $text, 'priority' => $text, 'summary' => $text),
                    'required'   => array('companyId', 'verdict', 'summary'),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context - userId: кой пита; reactivationChecks: виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        $userId = (int) $context['userId'];
        if ($userId <= 0) {
            return aida_Commands::error('forbidden', 'An authenticated user is required');
        }
        $checks = $context['reactivationChecks'] ?? null;
        $getChecks = $checks ? array($checks, 'getLastChecks') : null;

        switch ($command) {
            case 'contragents.findDormant':
                return $this->listDormantCompanies($args, $userId, $getChecks);
            case 'contragents.getStats':
                return $this->getRelationshipStats($args['companyId'], $userId, $getChecks);
            case 'contragents.recordCheck':
                return $this->recordCheck($args, $userId, $checks);
            case 'contragents.setParam':
                return aida_Commands::fromRefusal(aida_utility_ContragentParams::set($args));
            default:
                return aida_utility_ContragentParams::get($args['folderHandle']);
        }
    }


    /**
     * Записва резултата от проверка за реактивация
     */
    protected function recordCheck($params, $cu, $checks)
    {
        if (!$checks) return aida_Commands::error('unavailable', 'This system does not keep reactivation checks.');
        $res = self::getAccessibleCompany($params['companyId'], $cu);
        if (isset($res['error'])) return $res;

        $verdict = $params['verdict'];
        $priority = $params['priority'] ?? null;
        $summary = trim(aida_utility_GeneratedText::normalize($params['summary']));
        if (!in_array($verdict, array('recommended', 'notRecommended', 'conflict', 'inactive', 'unclear'), true)) return aida_Commands::error('invalid_params', 'Invalid verdict');
        if ($priority !== null && !in_array($priority, array('high', 'medium', 'low'), true)) return aida_Commands::error('invalid_params', 'Invalid priority');
        if ($summary === '') return aida_Commands::error('invalid_params', 'summary is required');

        $companyId = (int) $res[0]->id;
        $id = $checks::record($companyId, $verdict, $priority, mb_substr($summary, 0, $checks::MAX_SUMMARY_LEN));
        if (!$id) return aida_Commands::error('failed', 'The check was not recorded');

        return array('recorded' => true, 'checkId' => (int) $id, 'companyId' => $companyId, 'verdict' => $verdict);
    }


    /**
     * Кандидати - фирмени папки със стара история или без скорошна активност
     */
    protected function listDormantCompanies($params, $cu, $getChecks)
    {
        $before = trim((string) ($params['inactiveBefore'] ?? ''));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $before, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || $before > dt::today()) {
            return aida_Commands::error('invalid_params', 'inactiveBefore must be a valid YYYY-MM-DD date, not in the future');
        }

        $limit = max(1, min(50, $params['limit'] ?? 10));
        $start = max(0, $params['start'] ?? 0);
        $search = trim($params['search'] ?? '');
        $basis = $params['selectionBasis'] ?? 'folderActivity';
        if (!in_array($basis, array('folderActivity', 'history'), true)) {
            return aida_Commands::error('invalid_params', 'Invalid selectionBasis');
        }
        $skipMonths = $params['skipCheckedMonths'] ?? null;
        if ($skipMonths !== null) {
            $skipMonths = filter_var($skipMonths, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1, 'max_range' => 120)));
        }
        if ($skipMonths === false) {
            return aida_Commands::error('invalid_params', 'skipCheckedMonths must be an integer from 1 to 120');
        }

        if ($skipMonths && !$getChecks) {
            return aida_Commands::error('unavailable', 'skipCheckedMonths is not available in this system.');
        }

        if ($basis === 'history') {
            $query = doc_Threads::getQuery();
            $query->EXT('companyCoverClass', 'doc_Folders', 'externalName=coverClass,externalKey=folderId');
            $query->EXT('companyFolderState', 'doc_Folders', 'externalName=state,externalKey=folderId');
            $query->where(array('#companyCoverClass = [#1#]', crm_Companies::getClassId()));
            $query->where("#state != 'rejected' AND #companyFolderState != 'rejected'");
            $query->where(array("#createdOn < '[#1#]'", $before . ' 00:00:00'));
            doc_Threads::restrictAccess($query, $cu, true);
            if ($search !== '') {
                $query->EXT('companyFolderSearch', 'doc_Folders', 'externalName=searchKeywords,externalKey=folderId');
                aida_utility_Query::applySearch(plg_Search::normalizeText($search), $query, 'companyFolderSearch');
            }
            $query->XPR('oldestThreadCreatedOn', 'datetime', 'MIN(#createdOn)');
            $query->groupBy('folderId');
            $query->show('folderId,oldestThreadCreatedOn');
            $query->orderBy('oldestThreadCreatedOn', 'ASC');
            $query->orderBy('folderId', 'ASC');
        } else {
            $query = doc_Folders::getQuery();
            $query->where(array('#coverClass = [#1#]', crm_Companies::getClassId()));
            $query->where("#state != 'rejected' AND #allThreadsCnt > 0");
            $query->where(array("#last < '[#1#]'", $before . ' 00:00:00'));
            doc_Folders::restrictAccess($query, $cu, true);
            if ($search !== '') {
                aida_utility_Query::applySearch(plg_Search::normalizeText($search), $query);
            }
            $query->orderBy('last', 'ASC');
            $query->orderBy('id', 'ASC');
        }
        $query->startFrom($start);
        $query->limit($limit + 1);

        $query->selectOnReplica();

        $companies = array();
        $scanned = 0;
        $nextStart = null;
        while ($candidate = $query->fetch()) {
            if ($scanned == $limit) {
                $nextStart = $start + $scanned;
                break;
            }
            $scanned++;
            $folder = $basis === 'history' ? doc_Folders::fetch($candidate->folderId) : $candidate;
            if (!$folder) continue;

            // Проверяваме и конкретния обект преди да върнем данни от визитката.
            if (!doc_Folders::haveRightToObject($folder, $cu)) continue;
            $company = crm_Companies::fetch($folder->coverId);
            if (!$company || $company->state == 'rejected'
                || !crm_Companies::haveRightFor('single', $company, $cu)) continue;

            $companies[] = array(
                'companyId' => (int) $company->id,
                'name' => $company->name,
                'vatId' => $company->vatId,
                'uicId' => $company->uicId,
                'country' => $company->country ? drdata_Countries::fetchField($company->country, 'commonName') : null,
                'place' => $company->place,
                'website' => $company->website,
                'folderHandle' => doc_Folders::getHandle($folder->id),
                'lastFolderActivity' => isset($folder->last) ? substr($folder->last, 0, 10) : null,
                'oldestThreadCreatedOn' => $basis === 'history' && isset($candidate->oldestThreadCreatedOn) ? substr($candidate->oldestThreadCreatedOn, 0, 10) : null,
                'threadCount' => (int) $folder->allThreadsCnt,
            );
        }

        // Проверените наскоро фирми отпадат; страницата пак брои сканираните папки
        $skipped = 0;
        $checks = $getChecks ? call_user_func($getChecks, array_column($companies, 'companyId')) : array();
        $skipFrom = $skipMonths ? dt::addMonths(-$skipMonths) : null;
        foreach ($companies as $i => $company) {
            $check = $checks[$company['companyId']] ?? null;
            if ($check && $skipFrom && $check->createdOn >= $skipFrom) {
                unset($companies[$i]);
                $skipped++;
                continue;
            }
            $companies[$i]['lastReactivationCheck'] = self::verbalCheck($check, false);
        }

        return array(
            'inactiveBefore' => $before,
            'selectionBasis' => $basis,
            'companies' => array_values($companies),
            'skippedRecentlyChecked' => $skipped,
            'nextStart' => $nextStart,
        );
    }


    /**
     * Фирмата и папката ѝ, ако потребителят има достъп до тях
     *
     * @return array [$company, $folder] или грешка
     */
    public static function getAccessibleCompany($companyId, $cu)
    {
        $company = $companyId ? crm_Companies::fetch($companyId) : null;
        if (!$company || $company->state == 'rejected' || !crm_Companies::haveRightFor('single', $company, $cu)) {
            return aida_Commands::error('not_found', 'Company not found or not accessible');
        }

        $folder = !empty($company->folderId) ? doc_Folders::fetch($company->folderId) : null;
        if ($folder && !doc_Folders::haveRightToObject($folder, $cu)) {
            return aida_Commands::error('forbidden', 'Company folder is not accessible');
        }

        return array($company, $folder);
    }


    /**
     * Точна статистика на отношенията с фирмата - документи в папката и сделки
     */
    protected function getRelationshipStats($companyId, $cu, $getChecks)
    {
        $res = self::getAccessibleCompany($companyId, $cu);
        if (isset($res['error'])) {
            return $res;
        }
        list($company, $folder) = $res;

        $dates = $years = $documents = array();
        $totalDocuments = $draftOrPendingDocuments = 0;

        // Черновите и заявките не са реална комуникация с фирмата
        $realStateCond = "#state NOT IN ('draft', 'pending', 'rejected', 'template')";

        if ($folder) {
            $draftOrPendingDocuments = doc_Containers::count(array("#folderId = [#1#] AND #state IN ('draft', 'pending')", $folder->id));

            $query = doc_Containers::getQuery();
            $query->where(array('#folderId = [#1#]', $folder->id));
            $query->where($realStateCond);
            $query->XPR('cnt', 'int', 'COUNT(#id)');
            $query->XPR('firstOn', 'datetime', 'MIN(#createdOn)');
            $query->XPR('lastOn', 'datetime', 'MAX(#createdOn)');
            $query->groupBy('docClass');
            $query->show('docClass,cnt,firstOn,lastOn');
            while ($rec = $query->fetch()) {
                $documents[] = array(
                    'type' => $rec->docClass ? core_Classes::fetchField($rec->docClass, 'title') : null,
                    'count' => (int) $rec->cnt,
                    'first' => substr($rec->firstOn, 0, 10),
                    'last' => substr($rec->lastOn, 0, 10),
                );
                $totalDocuments += $rec->cnt;
                $dates[] = $rec->firstOn;
                $dates[] = $rec->lastOn;
            }
            usort($documents, function ($a, $b) {
                return $b['count'] - $a['count'];
            });

            $yQuery = doc_Containers::getQuery();
            $yQuery->where(array('#folderId = [#1#]', $folder->id));
            $yQuery->where($realStateCond);
            $yQuery->XPR('year', 'int', 'YEAR(#createdOn)');
            $yQuery->groupBy('year');
            $yQuery->show('year');
            while ($rec = $yQuery->fetch()) {
                $years[$rec->year] = (int) $rec->year;
            }
        }

        // Сделките се търсят по контрагент - може да са и извън папката на фирмата
        $deals = array();
        $baseCurrencyDate = dt::today();
        foreach (array('sales' => 'sales_Sales', 'purchases' => 'purchase_Purchases') as $key => $class) {
            $deals[$key] = self::getDealStats($class, (int) ($company->id ?? 0), $baseCurrencyDate);
            foreach (array('first', 'last') as $field) {
                if (!$deals[$key][$field]) continue;
                $dates[] = $deals[$key][$field];
                $years[substr($deals[$key][$field], 0, 4)] = (int) substr($deals[$key][$field], 0, 4);
            }
        }

        $dates = array_filter($dates);
        $first = countR($dates) ? substr(min($dates), 0, 10) : null;
        $last = countR($dates) ? substr(max($dates), 0, 10) : null;
        $spanMonths = null;
        if ($first && $last) {
            $diff = date_diff(date_create($first), date_create($last));
            $spanMonths = $diff->y * 12 + $diff->m;
        }
        ksort($years);

        $checks = $getChecks ? call_user_func($getChecks, array((int) $company->id)) : array();

        return array(
            'companyId' => (int) $company->id,
            'name' => $company->name,
            'folderHandle' => $folder ? doc_Folders::getHandle($folder->id) : null,
            'baseCurrency' => acc_Periods::getBaseCurrencyCode($baseCurrencyDate),
            'baseCurrencyDate' => $baseCurrencyDate,
            'firstInteraction' => $first,
            'lastInteraction' => $last,
            'activeSpanMonths' => $spanMonths,
            'distinctActiveYears' => array_values($years),
            'totalDocuments' => $totalDocuments,
            'draftOrPendingDocuments' => $draftOrPendingDocuments,
            'documentsByType' => $documents,
            'deals' => $deals,
            'lastReactivationCheck' => self::verbalCheck($checks[$company->id] ?? null, true),
        );
    }


    /** Normalize each historical base-currency period before adding deal amounts. */
    protected static function getDealStats($class, $companyId, $baseCurrencyDate)
    {
        $query = $class::getQuery();
        $query->where(array('#contragentClassId = [#1#] AND #contragentId = [#2#]', crm_Companies::getClassId(), $companyId));
        $query->where("#state IN ('active', 'closed')");
        $query->XPR('cnt', 'int', 'COUNT(#id)');
        $query->XPR('total', 'double', 'SUM(#amountDeal)');
        $query->XPR('unknownAmounts', 'int', 'SUM(CASE WHEN #amountDeal IS NULL THEN 1 ELSE 0 END)');
        $query->groupBy('valior');
        $query->show('valior,cnt,total,unknownAmounts');
        $result = array('count' => 0, 'totalAmount' => 0.0, 'first' => null, 'last' => null, 'unknownAmounts' => 0);
        while ($rec = $query->fetch()) {
            $count = (int) ($rec->cnt ?? 0);
            $date = $rec->valior ?? null;
            $result['count'] += $count;
            $unknown = (int) ($rec->unknownAmounts ?? 0);
            $amount = null;
            if ($date && isset($rec->total)) {
                $amount = deals_Helper::getSmartBaseCurrency($rec->total, $date, $baseCurrencyDate);
            }
            $result['unknownAmounts'] += is_numeric($amount) && is_finite((float) $amount) ? $unknown : $count;
            if (is_numeric($amount) && is_finite((float) $amount)) $result['totalAmount'] += $amount;
            if (!$date) continue;
            if ($result['first'] === null || $date < $result['first']) $result['first'] = $date;
            if ($result['last'] === null || $date > $result['last']) $result['last'] = $date;
        }
        $result['totalAmount'] = $result['unknownAmounts'] ? null : round($result['totalAmount'], 2);

        return $result;
    }


    /**
     * Последната проверка за реактивация във вида за модела
     */
    protected static function verbalCheck($check, $withSummary)
    {
        if (!$check) {
            return null;
        }
        $res = array('date' => substr($check->createdOn ?? '', 0, 10), 'verdict' => $check->verdict ?? null);
        if ($withSummary) {
            $res['priority'] = $check->priority ?? null;
            $res['summary'] = $check->summary ?? null;
        }

        return $res;
    }
}
