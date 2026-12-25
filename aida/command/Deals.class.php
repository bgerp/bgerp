<?php


/**
 * Команда за сделките: търсене със записаните суми и класиране на контрагентите. Връща данни; поясненията за модела
 * са в smart (ai_toolbox_Deals). Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Deals
{
    const PAGE_SIZE = 10;
    const SOURCE_LIMIT = 50;


    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');
        $number = array('type' => 'number');

        return array(
            'deals.search' => array(
                'version' => 1,
                'write'   => false,
                // Сделките минават през много хора и външно счетоводство - на практика не са в секретни папки
                'secretFolders' => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('kind' => $text, 'contragent' => $text, 'contragentClassId' => $int, 'contragentId' => $int,
                        'dateFrom' => $text, 'dateTo' => $text, 'state' => $text, 'states' => array('type' => 'array'), 'groupBy' => $text, 'groupLimit' => $int,
                        'amountMin' => $number, 'amountMax' => $number, 'text' => $text, 'page' => $int),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context - userId: кой пита; addedRoles: виж aida_Commands::run()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        return $this->search($args, (int) $context['userId'], $context['addedRoles'] ?? array());
    }


    /**
     * Намира сделките или класира контрагентите им
     *
     * @param array $params
     * @param int   $userId     - кой пита
     * @param array $addedRoles - ролите, добавени на питащия само за четене
     *
     * @return array
     */
    protected function search($params, $userId, $addedRoles)
    {
        if ($userId <= 0) return aida_Commands::error('forbidden', 'Deal searches require an authenticated executing user.');
        if (core_Users::haveRole('noPrice', $userId)) {
            return aida_Commands::error('forbidden', 'Deal amounts are not accessible to this user.', array('reason' => 'price_access_denied'));
        }
        $classes = array('sales' => 'sales_Sales', 'purchases' => 'purchase_Purchases', 'financial' => 'findeals_Deals');
        $kind = $params['kind'] ?? 'all';
        if (!is_string($kind) || ($kind !== 'all' && !isset($classes[$kind]))) return aida_Commands::error('invalid_params', 'Invalid kind.');
        if ($kind !== 'all') $classes = array($kind => $classes[$kind]);
        $page = $params['page'] ?? 0;
        if (!is_int($page) || $page < 0) return aida_Commands::error('invalid_params', 'page must be a non-negative integer.');
        foreach (array('contragent', 'text', 'state', 'dateFrom', 'dateTo') as $field) {
            if (isset($params[$field]) && !is_string($params[$field])) return aida_Commands::error('invalid_params', "{$field} must be text.");
        }
        foreach (array('dateFrom', 'dateTo') as $field) {
            if (!isset($params[$field])) continue;
            $date = $params[$field];
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return aida_Commands::error('invalid_params', "{$field} must be a valid YYYY-MM-DD date.");
        }
        if (isset($params['dateFrom'], $params['dateTo']) && $params['dateFrom'] > $params['dateTo']) return aida_Commands::error('invalid_params', 'dateFrom must not be after dateTo.');
        if (isset($params['contragentClassId']) || isset($params['contragentId'])) {
            foreach (array('contragentClassId', 'contragentId') as $field) {
                if (!isset($params[$field]) || !is_int($params[$field]) || $params[$field] <= 0) return aida_Commands::error('invalid_params', 'contragentClassId and contragentId must both be positive integers.');
            }
        }
        $grouped = isset($params['groupBy']);
        $groupLimit = $params['groupLimit'] ?? 10;
        if ($grouped) {
            if ($params['groupBy'] !== 'contragent' || !in_array($kind, array('sales', 'purchases'), true)) return aida_Commands::error('invalid_params', 'groupBy=contragent requires kind=sales or purchases.');
            if (!isset($params['dateFrom'], $params['dateTo'])) return aida_Commands::error('invalid_params', 'Counterparty rankings require dateFrom and dateTo.');
            if ($page !== 0) return aida_Commands::error('invalid_params', 'Counterparty rankings use groupLimit, not deal pages.');
            if (!is_int($groupLimit) || $groupLimit < 1 || $groupLimit > 100) return aida_Commands::error('invalid_params', 'groupLimit must be an integer from 1 to 100.');
            if (!isset($params['state']) && !isset($params['states'])) $params['states'] = array('active', 'closed');
        } elseif (isset($params['groupLimit'])) {
            return aida_Commands::error('invalid_params', 'groupLimit requires groupBy=contragent.');
        }
        if (isset($params['states'])) {
            if (isset($params['state'])) return aida_Commands::error('invalid_params', 'Use state or states, not both.');
            if (!is_array($params['states']) || !$params['states']) return aida_Commands::error('invalid_params', 'states must be a non-empty array of state names.');
            foreach ($params['states'] as $state) {
                if (!is_string($state)) return aida_Commands::error('invalid_params', 'Every state must be text.');
            }
        }
        foreach (array('amountMin', 'amountMax') as $field) {
            if (isset($params[$field]) && ((!is_int($params[$field]) && !is_float($params[$field])) || !is_finite((float) $params[$field]))) return aida_Commands::error('invalid_params', "{$field} must be a finite number.");
        }
        if (isset($params['amountMin'], $params['amountMax']) && $params['amountMin'] > $params['amountMax']) return aida_Commands::error('invalid_params', 'amountMin must not exceed amountMax.');
        $folderId = null;
        $contragent = trim($params['contragent'] ?? '');
        if (strpos($contragent, '#') === 0) {
            if (preg_match('/^#F\d+$/D', $contragent)) {
                $folder = doc_Folders::getByHandle($contragent);
                if (!$folder || !doc_Folders::haveRightToObject($folder, $userId)) return aida_Commands::error('not_found', 'Counterparty folder not found or not accessible.');
                $folderId = $folder->id;
            } else {
                $doc = doc_Containers::getDocumentByHandle($contragent);
                if (!$doc || !$doc->haveRightFor('single') || (!$doc->isInstanceOf('crm_Companies') && !$doc->isInstanceOf('crm_Persons'))) return aida_Commands::error('not_found', 'Counterparty contact not found or not accessible.');
                $folderId = $doc->fetchField('folderId');
                if (!$folderId) return aida_Commands::error('not_found', 'The contact has no folder with deals.');
            }
        }
        $states = null;
        $allowedStates = array();
        if (isset($params['state']) || isset($params['states'])) {
            $states = array_values(array_unique($params['states'] ?? array($params['state'])));
            foreach ($classes as $dealKind => $class) {
                $allowedStates[$dealKind] = array_keys(cls::get($class)->getFieldType('state')->options ?? array());
            }
            $allAllowed = array_values(array_unique(array_merge(...array_values($allowedStates))));
            $invalid = array_diff($states, $allAllowed);
            if ($invalid) return aida_Commands::error('invalid_params', 'Invalid state: ' . implode(', ', $invalid) . '. Allowed for ' . implode('/', array_keys($classes)) . ': ' . implode(', ', $allAllowed) . '.');
        }
        $rows = $totals = $accessScope = $groups = array();
        $baseCurrencyDate = $grouped ? dt::today() : null;
        $count = 0;
        $take = ($page + 1) * self::PAGE_SIZE;
        foreach ($classes as $dealKind => $class) {
            $mvc = cls::get($class);
            if (!$mvc->haveRightFor('list')) {
                $accessScope[$dealKind] = array('scope' => 'notAllowed');
                continue;
            }
            $query = $mvc->getQuery();
            // Same folder/thread restriction as the web list. Apply it before filters because
            // the framework combines its permission alternatives.
            doc_Threads::restrictAccess($query, $userId, $mvc->haveRightFor('viewpsingle', null, $userId));
            $accessScope[$dealKind] = self::restrictToVisibleUsers($mvc, $query, $userId, $addedRoles);
            if ($states !== null) {
                // При kind=all видът без нито едно от поисканите състояния не се търси
                $kindStates = array_values(array_intersect($states, $allowedStates[$dealKind]));
                if (!$kindStates) continue;
                $query->in('state', $kindStates);
            } else {
                $query->where("#state NOT IN ('rejected', 'template')");
            }
            if ($folderId) $query->where(array('#folderId = [#1#]', (int) $folderId));
            elseif ($contragent !== '') {
                $query->EXT('counterpartyTitle', 'doc_Folders', 'externalName=title,externalKey=folderId');
                $query->where(array("LOCATE(LOWER('[#1#]'), LOWER(#counterpartyTitle)) > 0", $contragent));
            }
            if (isset($params['contragentId'])) $query->where(array('#contragentClassId = [#1#] AND #contragentId = [#2#]', $params['contragentClassId'], $params['contragentId']));
            foreach (array('dateFrom' => '>=', 'dateTo' => '<=') as $field => $operator) {
                if (isset($params[$field])) $query->where(array("#valior {$operator} '[#1#]'", $params[$field]));
            }
            if (trim($params['text'] ?? '') !== '') {
                aida_utility_Query::applySearch(plg_Search::normalizeText($params['text']), $query);
            }
            $query->show(self::showFields($mvc));
            $query->orderBy('valior', 'DESC');
            $query->orderBy('id', 'DESC');
            $kept = 0;
            // Обхватът е в заявката, но видимостта на цените може да зависи от отделната нишка.
            while ($rec = $query->fetch()) {
                if ($dealKind !== 'financial' && !doc_plg_HidePrices::canSeePriceFields($mvc, $rec)) continue;
                $row = self::row($mvc, $rec, $dealKind);
                // Amount filters use the same currency as the output, never hidden base
                // amounts or a guessed exchange rate.
                if (isset($params['amountMin']) && ($row['amountDeal'] === null || $row['amountDeal'] < $params['amountMin'])) continue;
                if (isset($params['amountMax']) && ($row['amountDeal'] === null || $row['amountDeal'] > $params['amountMax'])) continue;
                $count++;
                $key = $dealKind . ':' . $row['currency'];
                if (!isset($totals[$key])) $totals[$key] = array('kind' => $dealKind, 'currency' => $row['currency'], 'count' => 0, 'amounts' => array(), 'unknownCounts' => array());
                $totals[$key]['count']++;
                foreach (self::amountFields() as $field) {
                    if ($row[$field] === null) $totals[$key]['unknownCounts'][$field] = ($totals[$key]['unknownCounts'][$field] ?? 0) + 1;
                    else $totals[$key]['amounts'][$field] = ($totals[$key]['amounts'][$field] ?? 0) + $row[$field];
                }
                if ($grouped) {
                    self::addToGroup($groups, $row, $rec, $baseCurrencyDate);
                } elseif ($kept++ < $take) {
                    $row['contragent'] = doc_Folders::getTitleById($rec->folderId);
                    $rows[] = $row + array('_id' => (int) ($rec->id ?? 0));
                }
            }
        }
        usort($rows, function ($a, $b) {
            return strcmp($b['date'] ?? '', $a['date'] ?? '') ?: (strcmp($a['kind'], $b['kind']) ?: ($b['_id'] <=> $a['_id']));
        });
        $rows = array_slice($rows, $page * self::PAGE_SIZE, self::PAGE_SIZE);
        foreach ($rows as &$row) unset($row['_id']);
        unset($row);
        foreach ($totals as &$total) {
            foreach (self::amountFields() as $field) {
                // A partial sum must never look like a complete debt amount.
                $total['amounts'][$field] = !empty($total['unknownCounts'][$field]) ? null : round($total['amounts'][$field] ?? 0, 2);
            }
        }
        unset($total);
        if ($grouped) {
            $rankingComplete = true;
            foreach ($groups as &$group) {
                if ($group['unknownBaseAmounts']) $rankingComplete = false;
                $group['amountDealBase'] = $group['unknownBaseAmounts'] ? null : round($group['amountDealBase'], 2);
            }
            unset($group);
            usort($groups, function ($a, $b) {
                if (($a['amountDealBase'] === null) !== ($b['amountDealBase'] === null)) return ($a['amountDealBase'] === null) <=> ($b['amountDealBase'] === null);

                return ($b['amountDealBase'] <=> $a['amountDealBase'])
                    ?: strcmp((string) $a['contragentClassId'] . ':' . (string) $a['contragentId'], (string) $b['contragentClassId'] . ':' . (string) $b['contragentId'])
                    ?: (array_key_first($a['folderHandles']) <=> array_key_first($b['folderHandles']));
            });
            $top = array_slice($groups, 0, $groupLimit);
            // Имената и манипулаторите се четат само за върнатите контрагенти
            foreach ($top as &$group) {
                $group['contragent'] = $group['contragentClassId'] && $group['contragentId'] ? cls::get($group['contragentClassId'])->getTitleById($group['contragentId'], false)
                    : doc_Folders::getTitleById(array_key_first($group['folderHandles']));
                foreach ($group['totalsByCurrency'] as &$currency) {
                    $currency['amountDeal'] = $currency['unknownAmounts'] ? null : round($currency['amountDeal'], 2);
                }
                unset($currency);
                $group['totalsByCurrency'] = array_values($group['totalsByCurrency']);
                $group['folderHandles'] = array_values(array_map(array('doc_Folders', 'getHandle'), $group['folderHandles']));
                $group['sourceSearches'] = array();
                foreach ($group['folderHandles'] as $handle) {
                    $sourceParams = $params;
                    unset($sourceParams['groupBy'], $sourceParams['groupLimit'], $sourceParams['page']);
                    $sourceParams['contragent'] = $handle;
                    if ($group['contragentClassId'] && $group['contragentId']) {
                        $sourceParams['contragentClassId'] = (int) $group['contragentClassId'];
                        $sourceParams['contragentId'] = (int) $group['contragentId'];
                    }
                    $group['sourceSearches'][] = $sourceParams;
                }
                $group['sourcesComplete'] = $group['count'] <= self::SOURCE_LIMIT;
            }
            unset($group);

            return array('groups' => $top, 'totalGroups' => count($groups),
                'hasMoreGroups' => count($groups) > $groupLimit, 'total' => $count, 'totals' => array_values($totals),
                'rankingComplete' => $rankingComplete, 'baseCurrency' => acc_Periods::getBaseCurrencyCode($baseCurrencyDate), 'baseCurrencyDate' => $baseCurrencyDate,
                'metric' => 'amountDeal', 'dateBasis' => 'valior', 'states' => $params['states'] ?? array($params['state']),
                'accessScope' => $accessScope);
        }

        return array('rows' => $rows, 'page' => $page, 'pageSize' => self::PAGE_SIZE, 'total' => $count,
            'hasMore' => ($page + 1) * self::PAGE_SIZE < $count, 'totals' => array_values($totals),
            'accessScope' => $accessScope);
    }


    /** Keep each counterparty's amounts, currencies and evidence together. */
    protected static function addToGroup(&$groups, $row, $rec, $baseCurrencyDate)
    {
        $classId = $rec->contragentClassId ?? null;
        $contragentId = $rec->contragentId ?? null;
        $folderId = $rec->folderId ?? null;
        $key = $classId && $contragentId ? $classId . ':' . $contragentId : 'folder:' . $folderId;
        if (!isset($groups[$key])) {
            // Името и манипулаторите на папките - след класирането (folderHandles държи id-тата дотогава)
            $groups[$key] = array('contragent' => null, 'contragentClassId' => $classId, 'contragentId' => $contragentId,
                'folderHandles' => array(), 'count' => 0, 'amountDealBase' => 0.0, 'unknownBaseAmounts' => 0,
                'totalsByCurrency' => array(), 'sourceDocHandles' => array());
        }
        $group = &$groups[$key];
        $group['count']++;
        if ($folderId) $group['folderHandles'][$folderId] = $folderId;
        if (count($group['sourceDocHandles']) < self::SOURCE_LIMIT) $group['sourceDocHandles'][] = $row['docHandle'];
        $date = $rec->valior ?? null;
        $amount = $date && isset($rec->amountDeal) ? deals_Helper::getSmartBaseCurrency($rec->amountDeal, $date, $baseCurrencyDate) : null;
        if (is_numeric($amount) && is_finite((float) $amount)) $group['amountDealBase'] += $amount;
        else $group['unknownBaseAmounts']++;
        $currency = $row['currency'];
        if (!isset($group['totalsByCurrency'][$currency])) $group['totalsByCurrency'][$currency] = array('currency' => $currency, 'count' => 0, 'amountDeal' => 0.0, 'unknownAmounts' => 0);
        $group['totalsByCurrency'][$currency]['count']++;
        if ($row['amountDeal'] === null) $group['totalsByCurrency'][$currency]['unknownAmounts']++;
        else $group['totalsByCurrency'][$currency]['amountDeal'] += $row['amountDeal'];
    }


    /**
     * The users of the web list filter (DocumentSummary metadata, including package and class-specific
     * roles): everyone for the all-users roles, the user's teams for the team roles, otherwise own deals.
     */
    protected static function restrictToVisibleUsers($mvc, $query, $userId, $addedRoles)
    {
        // DocumentSummary stores these role names separated by pipes for type_Users.
        $roles = str_replace('|', ',', $mvc->filterRolesForAll ?? '');
        if (trim($roles, ', ') !== '' && core_Users::haveRole($roles, $userId)) {
            return array('scope' => 'allAccessible');
        }
        // Плановиците виждат в Аида всички покупки с цените им (виж addedRoles в контекста)
        if ($mvc instanceof purchase_Purchases && in_array('seePricePurchase', $addedRoles, true)) {
            return array('scope' => 'allAccessible');
        }

        // The native valior filter uses dealerId for sales/purchases, createdBy for findeals.
        $field = $mvc->filterFieldUsers ?? 'createdBy';
        if (!is_string($field) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $field)) {
            throw new RuntimeException('Cannot determine the document class\'s ownership field; deal search is unavailable.');
        }
        $roles = str_replace('|', ',', $mvc->filterRolesForTeam ?? '');
        if (trim($roles, ', ') !== '' && core_Users::haveRole($roles, $userId)) {
            $query->in($field, self::teamUsers($userId));

            return array('scope' => 'team', 'ownershipField' => $field);
        }
        $query->where(array("#{$field} = [#1#]", $userId));

        return array('scope' => 'own', 'ownershipField' => $field);
    }


    /** The user and the members of their teams, closed teams included as in the deals list filter. */
    protected static function teamUsers($userId)
    {
        $users = array($userId => $userId);
        $teams = core_Users::getUserRolesByType($userId, 'team', 'keylist', false);
        if ($teams) {
            $query = core_Users::getQuery();
            $query->likeKeylist('roles', $teams);
            $query->show('id');
            while ($rec = $query->fetch()) $users[$rec->id] = (int) $rec->id;
        }

        return array_values($users);
    }


    /** Only the fields the results use: the full deal record is wide and is read for every match. */
    protected static function showFields($mvc)
    {
        $fields = array_merge(array('threadId', 'folderId', 'valior', 'state', 'currencyId', 'currencyRate', 'contragentClassId', 'contragentId',
            'amountInvoicedDownpayment'), self::amountFields());

        return implode(',', array_filter($fields, function ($field) use ($mvc) {
            return (bool) $mvc->getField($field, false);
        }));
    }


    protected static function amountFields()
    {
        return array('amountDeal', 'amountDelivered', 'amountAdvance', 'amountInvoiced', 'amountPaid', 'amountBl');
    }


    protected static function row($mvc, $rec, $kind)
    {
        $row = array('docHandle' => '#' . $mvc->getHandle($rec), 'kind' => $kind,
            'contragent' => null, 'date' => $rec->valior ?? null,
            'state' => $rec->state ?? null, 'currency' => $rec->currencyId ?? 'unknown');
        $rate = (float) ($rec->currencyRate ?? 0);
        foreach (self::amountFields() as $field) {
            $source = $field === 'amountAdvance' ? 'amountInvoicedDownpayment' : $field;
            if ($kind === 'financial') $source = in_array($field, array('amountDeal', 'amountBl'), true) ? 'amountDeal' : null;
            $row[$field] = $source && isset($rec->{$source}) && $rate > 0 ? round($rec->{$source} / $rate, 2) : null;
        }

        return $row;
    }
}
