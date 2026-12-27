<?php


/**
 * Команди за счетоводните салда и обороти: оборотна ведомост и хронология на сметка, само за четене.
 * Чете изчислените месечни баланси (acc_Balances) и хронологията от журнала (acc_ActiveShortBalance)
 * със същите права като екраните в интерфейса.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Accounting
{
    /**
     * Редове на страница - по подразбиране и най-много
     */
    const PER_PAGE = 30;

    const MAX_PER_PAGE = 100;


    /**
     * Най-много аналитични обекти във филтъра
     */
    const MAX_ITEMS = 10;


    /**
     * Най-много аналитични редове на една сметка без филтър по пера
     */
    const MAX_BALANCE_ROWS = 50000;


    /**
     * Най-дълъг период на хронологията (дни) и най-много редове от журнала в него
     */
    const MAX_HISTORY_DAYS = 366;

    const MAX_HISTORY_ENTRIES = 20000;


    /**
     * Сумите на ред от баланса: префикс на полето в acc_BalanceDetails => ключ в резултата
     */
    const FIELDS = array('base' => 'opening', 'debit' => 'debit', 'credit' => 'credit', 'bl' => 'closing');


    /**
     * Ид-тата на тайните папки за текущото извикване (null - още не са четени)
     *
     * @var array|null
     */
    protected $secretFolders;


    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');
        $list = array('type' => 'array');
        $common = array('items' => $list, 'itemIds' => $list, 'rows' => array('type' => 'boolean'), 'page' => $int, 'perPage' => $int);

        return array(
            'accounting.getBalance' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'acc',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('account' => $text, 'period' => $text, 'groupBy' => $list, 'orderBy' => $text, 'nonZero' => $text) + $common,
                ),
            ),
            'accounting.getHistory' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'acc',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('account' => $text, 'dateFrom' => $text, 'dateTo' => $text) + $common,
                    'required'   => array('account'),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        $this->secretFolders = null;

        return $command === 'accounting.getHistory' ? $this->getHistory($args) : $this->getBalance($args);
    }


    /**
     * Оборотната ведомост на период - по сметки или по пера на една аналитична сметка
     *
     * @param array $params
     *
     * @return array
     */
    protected function getBalance($params)
    {
        if (!acc_Balances::haveRightFor('list')) {
            return aida_Commands::error('forbidden', 'Turnover sheets are available only to users with the ceo or acc role.');
        }
        $paging = self::paging($params);
        if (isset($paging['error'])) {
            return $paging;
        }
        $orderBy = $params['orderBy'] ?? null;
        if (isset($orderBy) && !in_array($orderBy, array('closing', 'opening', 'debit', 'credit', 'item'), true)) {
            return aida_Commands::error('invalid_params', 'orderBy must be closing, opening, debit, credit or item.');
        }
        $nonZero = $params['nonZero'] ?? null;
        if (isset($nonZero) && !in_array($nonZero, array('closing', 'turnover'), true)) {
            return aida_Commands::error('invalid_params', 'nonZero must be closing or turnover.');
        }

        $balance = $this->findBalance($params['period'] ?? null);
        if (is_array($balance)) {
            return $balance;
        }
        if (!acc_Balances::haveRightFor('single', $balance)) {
            return aida_Commands::error('forbidden', 'The turnover sheet of this period is not accessible.');
        }

        $account = null;
        $positions = array();
        if (!in_array($params['account'] ?? null, array(null, ''), true)) {
            $account = $this->findAccount($params['account']);
            if (is_array($account)) {
                return $account;
            }
            $positions = $this->positions($account);
        }

        $res = array(
            'period' => substr((string) $balance->fromDate, 0, 7),
            'dateFrom' => $balance->fromDate,
            'dateTo' => $balance->toDate,
            'baseCurrency' => acc_Periods::getBaseCurrencyCode($balance->toDate),
            'calculatedOn' => $balance->lastCalculate ?? null,
        );
        if (!empty($balance->lastAlternation) && $balance->lastAlternation > ($balance->lastCalculate ?? '')) {
            $res['changedAfterCalculation'] = true;
        }
        if (!empty($balance->periodId) && acc_Periods::fetchField((int) $balance->periodId, 'state') === 'closed') {
            $res['periodClosed'] = true;
        }
        if ($account) {
            $res['account'] = self::accountInfo($account, $positions);
        }

        if ($positions) {
            return $this->itemsResult($res, $balance, $account, $positions, $params, $orderBy ?? 'closing', $nonZero, $paging);
        }
        foreach (array('items', 'itemIds', 'groupBy') as $key) {
            if (!empty($params[$key])) {
                return aida_Commands::error('invalid_params', "{$key} needs an account with analytics, e.g. 411.");
            }
        }

        // Синтетичните редове: всички сметки или сметката с подсметките ѝ
        $rows = $this->accountRows($balance->id, $account);
        foreach ($rows as $row) {
            if ($account && $row['accountId'] === (int) $account->id) {
                $res['totals'] = self::roundAmounts($row['amounts']);
            }
        }
        $rows = self::filterNonZero($rows, $nonZero, false);
        self::sortRows($rows, $orderBy ?? 'item');
        $res['rowCount'] = count($rows);
        if (self::withRows($params)) {
            $res += self::pageInfo(count($rows), $paging);
            $res['rows'] = array();
            foreach (self::slice($rows, $paging) as $row) {
                $res['rows'][] = array('num' => $row['num'], 'title' => $row['title']) + self::roundAmounts($row['amounts']);
            }
        }

        return $res;
    }


    /**
     * Редовете на аналитична сметка по комбинации от пера
     *
     * @return array
     */
    protected function itemsResult($res, $balance, $account, $positions, $params, $orderBy, $nonZero, $paging)
    {
        $resolved = $this->resolveItems($params, $account, $positions, false);
        if (isset($resolved['error'])) {
            return $resolved;
        }
        $filter = $resolved['filter'];
        $groupBy = self::groupByPositions($params['groupBy'] ?? null, $positions);
        if (isset($groupBy['error'])) {
            return $groupBy;
        }

        // И широк филтър може да обхване цялата сметка.
        $count = $this->countItemRows($balance->id ?? 0, $account->id ?? 0, $filter);
        if ($count > self::MAX_BALANCE_ROWS) {
            return aida_Commands::error('invalid_params', "Account " . ($account->num ?? '') . " has {$count} matching rows in this period; narrow the filter with items or itemIds.");
        }
        $rows = array();
        foreach ($this->itemRows($balance->id, $account->id, $filter) as $rec) {
            $rows[] = self::balanceRow($rec);
        }

        // Пера на обекти в тайни папки не се показват и не влизат в сумите
        $hiddenRows = 0;
        $hidden = $this->hiddenItemIds(self::rowItemIds($rows));
        if ($hidden) {
            foreach ($rows as $i => $row) {
                if (array_intersect_key($hidden, array_flip(array_filter($row['ents'])))) {
                    unset($rows[$i]);
                    $hiddenRows++;
                }
            }
            $rows = array_values($rows);
        }

        // Количествата имат обща мярка само при показано или фиксирано перо на всяка измерима позиция
        $dimensional = self::dimensionalPositions($positions);
        $rowQty = (bool) $dimensional;
        if ($groupBy) {
            $rows = self::groupRows($rows, $groupBy);
            $rowQty = $rowQty && !array_diff($dimensional, $groupBy);
        }
        $totalQty = (bool) $dimensional;
        foreach ($dimensional as $pos) {
            $totalQty = $totalQty && (count($filter[$pos] ?? array()) === 1);
        }
        $rows = self::filterNonZero($rows, $nonZero, $rowQty);

        if ($filter) {
            $res['filter'] = $this->filterInfo($filter);
        }
        if ($groupBy) {
            $res['groupBy'] = $groupBy;
        }
        $sum = self::sumRows($rows);
        $res['totals'] = self::roundAmounts($sum['amounts']);
        if ($totalQty) {
            $res['totals']['qty'] = self::roundQuantities($sum['quantities']);
        }
        $res['rowCount'] = count($rows);
        if ($hiddenRows) {
            $res['hiddenRows'] = $hiddenRows;
            $res['notice'] = 'Rows of objects in secret folders are left out of the rows and the totals.';
        }
        if (!self::withRows($params)) {
            return $res;
        }

        $codes = array();
        if ($orderBy === 'item') {
            foreach ($this->fetchItems(self::rowItemIds($rows)) as $id => $itemRec) {
                $codes[$id] = (string) ($itemRec->num ?? '');
            }
        }
        self::sortRows($rows, $orderBy, $codes);
        $pageRows = self::slice($rows, $paging);
        $items = $this->describeItems(self::rowItemIds($pageRows));
        $res += self::pageInfo(count($rows), $paging);
        $res['rows'] = array();
        foreach ($pageRows as $row) {
            $out = array('items' => array());
            foreach ($row['ents'] as $pos => $itemId) {
                if ($itemId) {
                    $out['items'][] = array('pos' => $pos) + ($items[$itemId] ?? array('id' => $itemId));
                }
            }
            $out += self::roundAmounts($row['amounts']);
            if ($rowQty) {
                $out['qty'] = self::roundQuantities($row['quantities']);
            }
            $res['rows'][] = $out;
        }

        return $res;
    }


    /**
     * Хронология на сметка или аналитична сметка между две дати
     *
     * @param array $params
     *
     * @return array
     */
    protected function getHistory($params)
    {
        if (!acc_BalanceDetails::haveRightFor('history')) {
            return aida_Commands::error('forbidden', 'The account history is available only to users with the ceo or accJournal role.');
        }
        $paging = self::paging($params);
        if (isset($paging['error'])) {
            return $paging;
        }
        if (in_array($params['account'] ?? null, array(null, ''), true)) {
            return aida_Commands::error('invalid_params', 'account is required, e.g. 411.');
        }
        $account = $this->findAccount($params['account']);
        if (is_array($account)) {
            return $account;
        }

        // Разделите и групите на сметкоплана (1 и 2 цифри) нямат собствени записвания
        if (strlen((string) $account->num) < 3) {
            return aida_Commands::error('invalid_params', "{$account->num} is a group of accounts without own postings: ask for one of its accounts, or read the group with " . aida_Commands::name('accounting.getBalance') . '.');
        }
        $positions = $this->positions($account);
        $resolved = $this->resolveItems($params, $account, $positions, true);
        if (isset($resolved['error'])) {
            return $resolved;
        }
        $ents = array(1 => null, 2 => null, 3 => null);
        foreach ($resolved['filter'] as $pos => $ids) {
            $ents[$pos] = reset($ids);
        }
        $dates = self::historyDates($params, dt::today());
        if (isset($dates['error'])) {
            return $dates;
        }
        list($from, $to) = $dates;

        $rec = (object) array('accountId' => (int) $account->id, 'accountNum' => (string) $account->num,
            'ent1Id' => $ents[1], 'ent2Id' => $ents[2], 'ent3Id' => $ents[3]);
        if (!acc_BalanceDetails::haveRightFor('history', $rec)) {
            return aida_Commands::error('forbidden', 'No access to the history of this analytic account: it needs the ceo or acc role, or access to one of its items.');
        }
        $count = $this->countJournalEntries($account, $from, $to, $ents);
        if ($count > self::MAX_HISTORY_ENTRIES) {
            return aida_Commands::error('invalid_params', "The account has {$count} postings in this period, more than " . self::MAX_HISTORY_ENTRIES . ': shorten the dates or fix more items.');
        }

        // Хронологията от ядрото, групирана по документи като в интерфейса
        $history = acc_ActiveShortBalance::getBalanceHistory($account->systemId, $from, $to, $ents[1], $ents[2], $ents[3], true, false);
        $summary = (array) ($history['summary'] ?? array());
        $entries = array_reverse(array_values((array) ($history['history'] ?? array())));

        // Количество с обща мярка има само при фиксирано перо на всяка измерима позиция
        $dimensional = self::dimensionalPositions($positions);
        $withQty = (bool) $dimensional;
        foreach ($dimensional as $pos) {
            $withQty = $withQty && !empty($ents[$pos]);
        }

        $res = array('account' => self::accountInfo($account, $positions));
        if ($resolved['filter']) {
            $res['items'] = $this->filterInfo($resolved['filter']);
        }
        $res += array(
            'dateFrom' => $from,
            'dateTo' => $to,
            'baseCurrency' => acc_Periods::getBaseCurrencyCode($to),
            'opening' => self::amount($summary['baseAmount'] ?? 0),
            'debit' => self::amount($summary['debitAmount'] ?? 0),
            'credit' => self::amount($summary['creditAmount'] ?? 0),
            'closing' => self::amount($summary['blAmount'] ?? 0),
        );
        if ($withQty) {
            $res['qty'] = array();
            foreach (self::FIELDS as $prefix => $field) {
                $res['qty'][$field] = self::quantity($summary["{$prefix}Quantity"] ?? 0);
            }
        }
        $res['entryCount'] = count($entries);

        $refs = $this->documentRefs($entries);
        $hiddenDocs = 0;
        foreach ($entries as $entry) {
            if (!empty($refs[(int) ($entry['docType'] ?? 0)][(int) ($entry['docId'] ?? 0)]['hidden'])) {
                $hiddenDocs++;
            }
        }
        if ($hiddenDocs) {
            $res['hiddenDocuments'] = $hiddenDocs;
            $res['notice'] = 'Entries of documents in secret folders show without document and reason; their amounts stay in the balances.';
        }
        if (!self::withRows($params)) {
            return $res;
        }

        $res += self::pageInfo(count($entries), $paging);
        $res['entries'] = array();
        foreach (self::slice($entries, $paging) as $entry) {
            $ref = $refs[(int) ($entry['docType'] ?? 0)][(int) ($entry['docId'] ?? 0)] ?? array('handle' => null, 'hidden' => false);
            $out = array('date' => $entry['valior'] ?? null);
            if ($ref['hidden']) {
                $out['hidden'] = true;
            } else {
                $out['doc'] = $ref['handle'];
                $out['reason'] = (string) ($entry['reason'] ?? '');
            }
            $out['debit'] = self::amount($entry['debitAmount'] ?? 0);
            $out['credit'] = self::amount($entry['creditAmount'] ?? 0);
            $out['balance'] = self::amount($entry['blAmount'] ?? 0);
            if ($withQty) {
                $out['qty'] = array('debit' => self::quantity($entry['debitQuantity'] ?? 0),
                    'credit' => self::quantity($entry['creditQuantity'] ?? 0), 'balance' => self::quantity($entry['blQuantity'] ?? 0));
            }
            $res['entries'][] = $out;
        }

        return $res;
    }


    /**
     * Перата от items и itemIds по позиции на сметката
     *
     * @param array    $params
     * @param stdClass $account
     * @param array    $positions      позиция => номенклатура
     * @param bool     $onePerPosition най-много едно перо на позиция (аналитична сметка)
     *
     * @return array ['filter' => [позиция => [ид => ид]]] или грешка
     */
    protected function resolveItems($params, $account, $positions, $onePerPosition)
    {
        $handles = $params['items'] ?? array();
        $ids = $params['itemIds'] ?? array();
        if (!is_array($handles) || !is_array($ids)) {
            return aida_Commands::error('invalid_params', 'items and itemIds must be lists.');
        }
        if (count($handles) + count($ids) > self::MAX_ITEMS) {
            return aida_Commands::error('invalid_params', 'At most ' . self::MAX_ITEMS . ' items and itemIds together.');
        }
        if (($handles || $ids) && !$positions) {
            return aida_Commands::error('invalid_params', "Account {$account->num} has no analytics: omit items and itemIds.");
        }

        $found = array();
        foreach ($handles as $handle) {
            $itemRec = $this->itemByHandle($handle);
            if (is_array($itemRec)) {
                return $itemRec;
            }
            $found[] = array($itemRec, trim($handle));
        }
        $byId = array();
        foreach ($ids as $id) {
            $id = self::toInt($id);
            if (!$id) {
                return aida_Commands::error('invalid_params', 'itemIds must be positive integers from an earlier result.');
            }
            $byId[$id] = $id;
        }
        $itemRecs = $byId ? $this->fetchItems($byId) : array();
        foreach ($byId as $id) {
            if (empty($itemRecs[$id])) {
                return aida_Commands::error('not_found', "No item {$id}: use item ids from an earlier result.");
            }
            $found[] = array($itemRecs[$id], (string) $id);
        }

        $hidden = $this->hiddenItemIds(array_map(function ($f) {
            return (int) $f[0]->id;
        }, $found));
        $filter = array();
        foreach ($found as $f) {
            list($itemRec, $ref) = $f;
            $itemId = (int) $itemRec->id;
            if (isset($hidden[$itemId])) {
                return aida_Commands::error('not_found', "{$ref} was not found or is not accessible.");
            }
            $pos = null;
            foreach ($positions as $i => $listRec) {
                if (keylist::isIn($listRec->id, $itemRec->lists ?? '')) {
                    $pos = $i;
                    break;
                }
            }
            if (!$pos) {
                $names = array();
                foreach ($positions as $listRec) {
                    $names[] = (string) ($listRec->name ?? '');
                }

                return aida_Commands::error('invalid_params', "{$ref} is not an item of the analytics of account {$account->num}: " . implode(', ', $names) . '.');
            }
            if ($onePerPosition && !empty($filter[$pos]) && !isset($filter[$pos][$itemId])) {
                return aida_Commands::error('invalid_params', 'Give at most one item per analytic position; ' . ($positions[$pos]->name ?? $pos) . ' is given twice.');
            }
            $filter[$pos][$itemId] = $itemId;
        }
        ksort($filter);

        return array('filter' => $filter);
    }


    /**
     * Перо по хендъл на папка (корица) или документ
     *
     * @param mixed $value
     *
     * @return stdClass|array перото или грешка
     */
    protected function itemByHandle($value)
    {
        $handle = is_string($value) ? trim($value) : '';
        $class = $objectId = null;
        if (preg_match('/^#?F(\d{1,10})$/D', $handle, $m)) {
            $folder = doc_Folders::getByHandle('#F' . $m[1]);
            $class = $folder->coverClass ?? null;
            $objectId = $folder->coverId ?? null;
        } elseif (preg_match('/^#?([A-Za-z]{1,3}\d{1,10})$/D', $handle, $m)) {
            try {
                $doc = doc_Containers::getDocumentByHandle($m[1]);
            } catch (core_exception_Expect $e) {
                $doc = null;
            }
            if ($doc) {
                $class = $doc->getInstance();
                $objectId = $doc->that;
            }
        } else {
            return aida_Commands::error('invalid_params', 'Not a handle: ' . json_encode($value, JSON_UNESCAPED_UNICODE) . '. Use handles such as #F12, #Sal5 or #Art3, and itemIds for item ids.');
        }
        if (!$class || !$objectId) {
            return aida_Commands::error('not_found', "{$handle} was not found or is not accessible.");
        }
        $itemRec = acc_Items::fetchItem($class, (int) $objectId);

        return $itemRec ?: aida_Commands::error('not_found', "{$handle} is not an accounting item: nothing about it has been posted.");
    }


    /**
     * Описанието на перата от филтъра с позициите им
     *
     * @return array
     */
    protected function filterInfo($filter)
    {
        $ids = array();
        foreach ($filter as $posIds) {
            $ids += $posIds;
        }
        $items = $this->describeItems($ids);
        $res = array();
        foreach ($filter as $pos => $posIds) {
            foreach ($posIds as $itemId) {
                $res[] = array('pos' => $pos) + ($items[$itemId] ?? array('id' => $itemId));
            }
        }

        return $res;
    }


    /**
     * Перата, чиито обекти са в тайни папки - Аида не ги показва
     *
     * @param array $itemIds
     *
     * @return array ид => ид
     */
    protected function hiddenItemIds($itemIds)
    {
        $secret = $this->secretFolderIds();
        if (!$secret || !$itemIds) {
            return array();
        }
        $byClass = array();
        foreach ($this->fetchItems($itemIds) as $itemRec) {
            if (!empty($itemRec->classId) && !empty($itemRec->objectId)) {
                $byClass[(int) $itemRec->classId][(int) $itemRec->objectId][] = (int) $itemRec->id;
            }
        }
        $hidden = array();
        foreach ($byClass as $classId => $objects) {
            foreach ($this->objectsInFolders($classId, array_keys($objects), $secret) as $objectId) {
                foreach ($objects[$objectId] ?? array() as $itemId) {
                    $hidden[$itemId] = $itemId;
                }
            }
        }

        return $hidden;
    }


    /**
     * Хендъл и скриване на документите от хронологията
     *
     * @param array $entries
     *
     * @return array клас => ид => ['handle' => ..., 'hidden' => bool]
     */
    protected function documentRefs($entries)
    {
        $byClass = array();
        foreach ($entries as $entry) {
            $classId = (int) ($entry['docType'] ?? 0);
            $docId = (int) ($entry['docId'] ?? 0);
            if ($classId && $docId) {
                $byClass[$classId][$docId] = $docId;
            }
        }
        $secret = $this->secretFolderIds();
        $res = array();
        foreach ($byClass as $classId => $docIds) {
            $hidden = $secret ? array_flip($this->objectsInFolders($classId, array_values($docIds), $secret)) : array();
            $handles = $this->objectHandles($classId, array_values($docIds));
            foreach ($docIds as $docId) {
                $isHidden = isset($hidden[$docId]);
                $res[$classId][$docId] = array('handle' => $isHidden ? null : ($handles[$docId] ?? null), 'hidden' => $isHidden);
            }
        }

        return $res;
    }


    /**
     * Описание на перата: ид, код, наименование, хендъл на обекта и мярка
     *
     * @param array $ids
     *
     * @return array ид => описание
     */
    protected function describeItems($ids)
    {
        $itemRecs = $this->fetchItems($ids);
        $byClass = array();
        foreach ($itemRecs as $itemRec) {
            if (!empty($itemRec->classId) && !empty($itemRec->objectId)) {
                $byClass[(int) $itemRec->classId][(int) $itemRec->objectId] = (int) $itemRec->objectId;
            }
        }
        $handles = array();
        foreach ($byClass as $classId => $objectIds) {
            $handles[$classId] = $this->objectHandles($classId, array_values($objectIds));
        }

        $res = array();
        foreach ($itemRecs as $id => $itemRec) {
            $title = (string) ($itemRec->title ?? '');
            $info = array('id' => (int) $id, 'code' => (string) ($itemRec->num ?? ''), 'title' => (strpos($title, '||') !== false) ? tr($title) : $title);
            $handle = $handles[(int) ($itemRec->classId ?? 0)][(int) ($itemRec->objectId ?? 0)] ?? null;
            if ($handle) {
                $info['handle'] = $handle;
            }
            if (!empty($itemRec->uomId)) {
                $info['unit'] = (string) cat_UoM::getShortName((int) $itemRec->uomId);
            }
            $res[$id] = $info;
        }

        return $res;
    }


    /**
     * Месечният баланс на периода YYYY-MM или последният изчислен
     *
     * @return stdClass|array балансът или грешка
     */
    protected function findBalance($period)
    {
        $query = acc_Balances::getQuery();
        $query->where('#periodId IS NOT NULL');
        if (!in_array($period, array(null, ''), true)) {
            if (!is_string($period) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $period)) {
                return aida_Commands::error('invalid_params', 'period must be a month YYYY-MM.');
            }
            $query->where(array("#fromDate = '[#1#]'", $period . '-01'));
        } else {
            $query->where(array("#fromDate <= '[#1#]'", dt::today()));
        }
        $query->orderBy('toDate', 'DESC');
        $query->limit(1);
        if ($rec = $query->fetch()) {
            return $rec;
        }

        // Наличните месеци помагат да се избере друг период
        $periods = array();
        $query = acc_Balances::getQuery();
        $query->where('#periodId IS NOT NULL');
        $query->orderBy('toDate', 'DESC');
        $query->limit(12);
        $query->show('fromDate');
        while ($rec = $query->fetch()) {
            $periods[] = substr((string) $rec->fromDate, 0, 7);
        }

        return aida_Commands::error('not_found', 'No calculated turnover sheet for ' . (is_string($period) && $period !== '' ? $period : 'the current period') . '.',
            array('availablePeriods' => $periods));
    }


    /**
     * Сметка по номер (или системно ид)
     *
     * @return stdClass|array сметката или грешка
     */
    protected function findAccount($ref)
    {
        $ref = is_int($ref) ? (string) $ref : $ref;
        if (!is_string($ref) || !preg_match('/^\d{1,5}$/D', trim($ref))) {
            return aida_Commands::error('invalid_params', 'account must be an account number, e.g. 411.');
        }
        $ref = trim($ref);
        $rec = acc_Accounts::fetch(array("#num = '[#1#]'", $ref));
        if (!$rec) {
            $rec = acc_Accounts::fetch(array("#systemId = '[#1#]'", $ref));
        }

        return $rec ?: aida_Commands::error('not_found', "There is no account {$ref} in the chart of accounts.");
    }


    /**
     * Номенклатурите на сметката по позиции
     *
     * @return array позиция => запис на номенклатура
     */
    protected function positions($account)
    {
        $res = array();
        foreach (array(1, 2, 3) as $pos) {
            $listId = (int) ($account->{"groupId{$pos}"} ?? 0);
            $listRec = $listId ? acc_Lists::fetch($listId) : null;
            if ($listRec) {
                $res[$pos] = $listRec;
            }
        }

        return $res;
    }


    /**
     * Синтетичните редове на баланса - всички или на сметката и подсметките ѝ
     *
     * @return array
     */
    protected function accountRows($balanceId, $account)
    {
        $query = acc_BalanceDetails::getQuery();
        $query->EXT('accountTitle', 'acc_Accounts', 'externalName=title,externalKey=accountId');
        $query->where(array('#balanceId = [#1#]', (int) $balanceId));
        $query->where('#ent1Id IS NULL AND #ent2Id IS NULL AND #ent3Id IS NULL');
        if ($account) {
            $num = (string) $account->num;
            if (ctype_digit($num)) {
                $query->where(array("#accountNum LIKE '[#1#]%'", $num));
            } else {
                $query->where(array('#accountId = [#1#]', (int) $account->id));
            }
        }
        $query->orderBy('accountNum', 'ASC');
        $query->show('accountId,accountNum,accountTitle,baseAmount,debitAmount,creditAmount,blAmount');

        $rows = array();
        while ($rec = $query->fetch()) {
            $row = array('accountId' => (int) $rec->accountId, 'num' => (string) ($rec->accountNum ?? ''),
                'title' => (string) ($rec->accountTitle ?? ''), 'amounts' => array());
            foreach (self::FIELDS as $prefix => $field) {
                $row['amounts'][$field] = (float) ($rec->{"{$prefix}Amount"} ?? 0);
            }
            $rows[] = $row;
        }

        return $rows;
    }


    /**
     * Броят на аналитичните редове след филтрирането по пера
     *
     * @return int
     */
    protected function countItemRows($balanceId, $accountId, $filter = array())
    {
        return (int) $this->itemQuery($balanceId, $accountId, $filter)->count();
    }


    /**
     * Аналитичните редове на сметката в баланса, филтрирани по перата на позициите
     *
     * @param int   $balanceId
     * @param int   $accountId
     * @param array $filter    позиция => [ид на перо => ид]
     *
     * @return array
     */
    protected function itemRows($balanceId, $accountId, $filter)
    {
        $query = $this->itemQuery($balanceId, $accountId, $filter);
        $query->show('ent1Id,ent2Id,ent3Id,baseQuantity,baseAmount,debitQuantity,debitAmount,creditQuantity,creditAmount,blQuantity,blAmount');

        $rows = array();
        while ($rec = $query->fetch()) {
            $rows[] = $rec;
        }

        return $rows;
    }


    /** Еднакви условия за ограничението и за зареждането на редовете. */
    protected function itemQuery($balanceId, $accountId, $filter)
    {
        $query = acc_BalanceDetails::getQuery();
        $query->where(array('#balanceId = [#1#] AND #accountId = [#2#]', (int) $balanceId, (int) $accountId));
        $query->where('#ent1Id IS NOT NULL OR #ent2Id IS NOT NULL OR #ent3Id IS NOT NULL');
        foreach (array(1, 2, 3) as $pos) {
            if (!empty($filter[$pos])) {
                $query->in("ent{$pos}Id", array_map('intval', array_values($filter[$pos])));
            }
        }
        return $query;
    }


    /**
     * Записите на перата по ид
     *
     * @param array $ids
     *
     * @return array ид => запис
     */
    protected function fetchItems($ids)
    {
        $res = array();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
        foreach (array_chunk($ids, 1000) as $chunk) {
            $query = acc_Items::getQuery();
            $query->in('id', $chunk);
            $query->show('id,num,title,lists,classId,objectId,uomId');
            while ($rec = $query->fetch()) {
                $res[(int) $rec->id] = $rec;
            }
        }

        return $res;
    }


    /**
     * Хендълите на обектите от регистър: папката на корица (#F) или хендълът на документ
     *
     * @param int   $classId
     * @param array $objectIds
     *
     * @return array ид на обект => хендъл
     */
    protected function objectHandles($classId, $objectIds)
    {
        if (!$objectIds || !cls::load($classId, true)) {
            return array();
        }
        $mvc = cls::get($classId);
        $res = array();
        if (cls::haveInterface('doc_FolderIntf', $mvc) && isset($mvc->fields['folderId'])) {
            foreach (array_chunk(array_map('intval', $objectIds), 1000) as $chunk) {
                $query = $mvc->getQuery();
                $query->in('id', $chunk);
                $query->show('id,folderId');
                while ($rec = $query->fetch()) {
                    if (!empty($rec->folderId)) {
                        $res[(int) $rec->id] = '#' . doc_Folders::$folderAbbr . (int) $rec->folderId;
                    }
                }
            }
        } elseif (cls::haveInterface('doc_DocumentIntf', $mvc)) {
            foreach ($objectIds as $objectId) {
                $res[(int) $objectId] = '#' . $mvc->getHandle((int) $objectId);
            }
        }

        return $res;
    }


    /**
     * Ид-тата на тайните папки - само при изпълнение на инструмент от Аида
     *
     * @return array ид => ид
     */
    protected function secretFolderIds()
    {
        if (!isset($this->secretFolders)) {
            $this->secretFolders = array();
            if (Mode::is('aiToolInvocation') && !Mode::is('aiSecretFolderCheck')) {
                Mode::push('aiSecretFolderCheck', true);
                try {
                    $query = doc_Folders::getQuery();
                    $query->where("#access = 'secret'");
                    $query->show('id');
                    while ($rec = $query->fetch()) {
                        $this->secretFolders[(int) $rec->id] = (int) $rec->id;
                    }
                } finally {
                    Mode::pop('aiSecretFolderCheck');
                }
            }
        }

        return $this->secretFolders;
    }


    /**
     * Кои от обектите на класа са в посочените папки
     *
     * @param int   $classId
     * @param array $objectIds
     * @param array $folderIds
     *
     * @return array ид-та на обекти
     */
    protected function objectsInFolders($classId, $objectIds, $folderIds)
    {
        if (!$objectIds || !$folderIds || !cls::load($classId, true)) {
            return array();
        }
        $mvc = cls::get($classId);
        if (!($mvc instanceof core_Mvc) || !isset($mvc->fields['folderId'])) {
            return array();
        }

        // Проверката чете и обектите в тайни папки, които иначе са скрити за Аида
        $res = array();
        Mode::push('aiSecretFolderCheck', true);
        try {
            foreach (array_chunk(array_map('intval', $objectIds), 1000) as $chunk) {
                $query = $mvc->getQuery();
                $query->in('id', $chunk);
                $query->in('folderId', array_map('intval', array_values($folderIds)));
                $query->show('id');
                while ($rec = $query->fetch()) {
                    $res[] = (int) $rec->id;
                }
            }
        } finally {
            Mode::pop('aiSecretFolderCheck');
        }

        return $res;
    }


    /**
     * Броят на редовете от журнала за сметката и перата в периода
     *
     * @return int
     */
    protected function countJournalEntries($account, $from, $to, $ents)
    {
        $query = acc_JournalDetails::getQuery();
        $query->EXT('valior', 'acc_Journal', 'externalKey=journalId');
        $query->EXT('state', 'acc_Journal', 'externalKey=journalId');
        $query->where("#state = 'active'");
        $query->where(array("#valior BETWEEN '[#1#]' AND '[#2#]'", $from, $to));
        $query->where(array('#debitAccId = [#1#] OR #creditAccId = [#1#]', (int) $account->id));
        foreach ($ents as $pos => $itemId) {
            if ($itemId) {
                $query->where(array("#debitItem{$pos} = [#1#] OR #creditItem{$pos} = [#1#]", (int) $itemId));
            }
        }

        return (int) $query->count();
    }


    /**
     * Позициите за групиране, проверени спрямо аналитичностите на сметката
     *
     * @return array позиции или грешка
     */
    protected static function groupByPositions($groupBy, $positions)
    {
        $res = array();
        foreach (in_array($groupBy, array(null, array()), true) ? array() : (array) $groupBy as $pos) {
            $pos = self::toInt($pos);
            if (!$pos || !isset($positions[$pos])) {
                return aida_Commands::error('invalid_params', 'groupBy takes analytic positions of the account: ' . implode(', ', array_keys($positions)) . '.');
            }
            $res[$pos] = $pos;
        }
        ksort($res);

        return array_values($res);
    }


    /**
     * Валидира страницата и броя редове на страница
     *
     * @return array ['page' => ..., 'perPage' => ...] или грешка
     */
    protected static function paging($params)
    {
        $page = self::toInt($params['page'] ?? 0);
        if ($page === null) {
            return aida_Commands::error('invalid_params', 'page must be a non-negative integer.');
        }
        $perPage = self::toInt($params['perPage'] ?? self::PER_PAGE);
        if (!$perPage || $perPage > self::MAX_PER_PAGE) {
            return aida_Commands::error('invalid_params', 'perPage must be an integer from 1 to ' . self::MAX_PER_PAGE . '.');
        }

        return array('page' => $page, 'perPage' => $perPage);
    }


    /**
     * Началото и краят на хронологията
     *
     * @return array [от, до] или грешка
     */
    protected static function historyDates($params, $today)
    {
        $to = $params['dateTo'] ?? null;
        $to = in_array($to, array(null, ''), true) ? $today : $to;
        if (!self::isDate($to)) {
            return aida_Commands::error('invalid_params', 'dateTo must be a valid YYYY-MM-DD date.');
        }
        $from = $params['dateFrom'] ?? null;
        $from = in_array($from, array(null, ''), true) ? substr($to, 0, 8) . '01' : $from;
        if (!self::isDate($from)) {
            return aida_Commands::error('invalid_params', 'dateFrom must be a valid YYYY-MM-DD date.');
        }
        if ($from > $to) {
            return aida_Commands::error('invalid_params', 'dateFrom must not be after dateTo.');
        }
        if ((new DateTime($from))->diff(new DateTime($to))->days >= self::MAX_HISTORY_DAYS) {
            return aida_Commands::error('invalid_params', 'The history covers at most ' . self::MAX_HISTORY_DAYS . ' days: split longer periods.');
        }

        return array($from, $to);
    }


    /**
     * Ред от баланса като масив с пера по позиции, суми и количества
     *
     * @param stdClass $rec
     *
     * @return array
     */
    protected static function balanceRow($rec)
    {
        $row = array('ents' => array(), 'amounts' => array(), 'quantities' => array());
        foreach (array(1, 2, 3) as $pos) {
            $row['ents'][$pos] = !empty($rec->{"ent{$pos}Id"}) ? (int) $rec->{"ent{$pos}Id"} : null;
        }
        foreach (self::FIELDS as $prefix => $field) {
            $row['amounts'][$field] = (float) ($rec->{"{$prefix}Amount"} ?? 0);
            $row['quantities'][$field] = (float) ($rec->{"{$prefix}Quantity"} ?? 0);
        }
        $row['key'] = implode('|', $row['ents']);

        return $row;
    }


    /**
     * Сумира редовете по перата на избраните позиции; другите позиции се обединяват
     *
     * @return array
     */
    protected static function groupRows($rows, $groupBy)
    {
        $groups = array();
        foreach ($rows as $row) {
            $ents = array();
            foreach (array(1, 2, 3) as $pos) {
                $ents[$pos] = in_array($pos, $groupBy, true) ? $row['ents'][$pos] : null;
            }
            $key = implode('|', $ents);
            if (!isset($groups[$key])) {
                $zero = array_fill_keys(self::FIELDS, 0.0);
                $groups[$key] = array('ents' => $ents, 'amounts' => $zero, 'quantities' => $zero, 'key' => $key);
            }
            foreach (self::FIELDS as $field) {
                $groups[$key]['amounts'][$field] += $row['amounts'][$field];
                $groups[$key]['quantities'][$field] += $row['quantities'][$field];
            }
        }

        return array_values($groups);
    }


    /**
     * Само редовете с крайно салдо или с обороти в периода
     *
     * @return array
     */
    protected static function filterNonZero($rows, $nonZero, $withQty)
    {
        if (!$nonZero) {
            return $rows;
        }
        $fields = ($nonZero === 'closing') ? array('closing') : array('debit', 'credit');

        return array_values(array_filter($rows, function ($row) use ($fields, $withQty) {
            foreach ($fields as $field) {
                if (round($row['amounts'][$field], 2) != 0 || ($withQty && round($row['quantities'][$field] ?? 0, 3) != 0)) {
                    return true;
                }
            }

            return false;
        }));
    }


    /**
     * Подрежда редовете - по абсолютна сума низходящо или по кодове
     *
     * @param array  $rows
     * @param string $orderBy
     * @param array  $codes   кодове на перата (ид => код) за подредба по пера
     */
    protected static function sortRows(&$rows, $orderBy, $codes = array())
    {
        usort($rows, function ($a, $b) use ($orderBy, $codes) {
            if ($orderBy !== 'item') {
                $cmp = abs(round($b['amounts'][$orderBy], 2)) <=> abs(round($a['amounts'][$orderBy], 2));
                if ($cmp) {
                    return $cmp;
                }
            }

            // Сметките - в реда на сметкоплана, перата - по кодовете им като в оборотната ведомост
            if (isset($a['num'], $b['num'])) {
                return strcmp($a['num'], $b['num']);
            }
            $keyA = $keyB = '';
            foreach (array(1, 2, 3) as $pos) {
                $keyA .= ($codes[$a['ents'][$pos]] ?? '') . ' ';
                $keyB .= ($codes[$b['ents'][$pos]] ?? '') . ' ';
            }

            return strnatcasecmp($keyA, $keyB) ?: strcmp($a['key'], $b['key']);
        });
    }


    /**
     * Сумите на всички редове
     *
     * @return array ['amounts' => ..., 'quantities' => ...]
     */
    protected static function sumRows($rows)
    {
        $sum = array('amounts' => array_fill_keys(self::FIELDS, 0.0), 'quantities' => array_fill_keys(self::FIELDS, 0.0));
        foreach ($rows as $row) {
            foreach (self::FIELDS as $field) {
                $sum['amounts'][$field] += $row['amounts'][$field];
                $sum['quantities'][$field] += $row['quantities'][$field];
            }
        }

        return $sum;
    }


    /**
     * Ид-тата на перата в редовете
     *
     * @return array ид => ид
     */
    protected static function rowItemIds($rows)
    {
        $ids = array();
        foreach ($rows as $row) {
            foreach ($row['ents'] as $itemId) {
                if ($itemId) {
                    $ids[$itemId] = $itemId;
                }
            }
        }

        return $ids;
    }


    /**
     * Позициите на измеримите номенклатури (с количества)
     *
     * @return array
     */
    protected static function dimensionalPositions($positions)
    {
        $res = array();
        foreach ($positions as $pos => $listRec) {
            if (($listRec->isDimensional ?? null) === 'yes') {
                $res[] = $pos;
            }
        }

        return $res;
    }


    /**
     * Описание на сметката и аналитичностите ѝ
     *
     * @return array
     */
    protected static function accountInfo($account, $positions)
    {
        $res = array('num' => (string) $account->num, 'title' => (string) ($account->title ?? ''));
        if (!empty($account->type)) {
            $res['type'] = $account->type;
        }
        if (($account->state ?? null) === 'closed') {
            $res['closed'] = true;
        }
        foreach ($positions as $pos => $listRec) {
            $analytic = array('pos' => $pos, 'list' => (string) ($listRec->name ?? ''));
            if (($listRec->isDimensional ?? null) === 'yes') {
                $analytic['quantities'] = true;
            }
            $res['analytics'][] = $analytic;
        }

        return $res;
    }


    /**
     * Данни за страницата
     *
     * @return array
     */
    protected static function pageInfo($count, $paging)
    {
        return array('page' => $paging['page'], 'perPage' => $paging['perPage'],
            'hasMore' => $count > ($paging['page'] + 1) * $paging['perPage']);
    }


    /**
     * Редовете на страницата
     *
     * @return array
     */
    protected static function slice($rows, $paging)
    {
        return array_slice($rows, $paging['page'] * $paging['perPage'], $paging['perPage']);
    }


    /**
     * Дали да се върнат редове или само сумите
     *
     * @return bool
     */
    protected static function withRows($params)
    {
        return ($params['rows'] ?? true) !== false;
    }


    /**
     * Закръглени суми
     *
     * @return array
     */
    protected static function roundAmounts($amounts)
    {
        $res = array();
        foreach (self::FIELDS as $field) {
            $res[$field] = self::amount($amounts[$field] ?? 0);
        }

        return $res;
    }


    /**
     * Закръглени количества
     *
     * @return array
     */
    protected static function roundQuantities($quantities)
    {
        $res = array();
        foreach (self::FIELDS as $field) {
            $res[$field] = self::quantity($quantities[$field] ?? 0);
        }

        return $res;
    }


    /**
     * Сума до стотинка, без "-0"
     *
     * @return float
     */
    protected static function amount($value)
    {
        $value = round((float) $value, 2);

        return ($value == 0) ? 0.0 : $value;
    }


    /**
     * Количество до три знака, без "-0"
     *
     * @return float
     */
    protected static function quantity($value)
    {
        $value = round((float) $value, 3);

        return ($value == 0) ? 0.0 : $value;
    }


    /**
     * Неотрицателно цяло число от аргумент (int, цяло float или цифри в текст)
     *
     * @return int|null
     */
    protected static function toInt($value)
    {
        if (is_int($value)) {
            return ($value >= 0) ? $value : null;
        }
        if (is_float($value) && $value >= 0 && $value < 1e10 && floor($value) == $value) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/^\d{1,10}$/D', trim($value))) {
            return (int) trim($value);
        }

        return null;
    }


    /**
     * Дали стойността е дата YYYY-MM-DD
     *
     * @return bool
     */
    protected static function isDate($value)
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
