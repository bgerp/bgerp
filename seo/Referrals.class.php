<?php


/** Counts for independent, contiguous batches of the append-only vislog. No visitor data. */
class seo_Referrals extends seo_Internal
{
    const BATCH = 2000;
    public $title = 'Обобщени реферирания';
    public $dbEngine = 'InnoDB';


    public function description()
    {
        // id and lastId are the first and last source IDs contributing to this group in the batch.
        $this->FLD('lastId', 'int');
        $this->FLD('domainId', 'int');
        $this->FLD('day', 'date');
        $this->FLD('channel', 'enum(google=Google,search=Search,internal=Internal,referral=Referral,direct=Unknown)');
        $this->FLD('resourceId', 'int');
        $this->FLD('hits', 'int');
        $this->setDbIndex('lastId');
        $this->setDbIndex('domainId,day,channel,resourceId');
    }


    private static function edge($class, $field, $direction)
    {
        $query = $class::getQuery();
        $query->show($field);
        $query->orderBy($field, $direction);
        $query->limit(1);

        return (int) ($query->fetch()->{$field} ?? 0);
    }


    /** Read one page by primary key, either backwards for history or forwards for new referrals. */
    private static function batch($after, $before, $reverse = false)
    {
        $query = vislog_Referer::getQuery();
        $query->where("#id > {$after} AND #id <= {$before}");
        $query->orderBy('id', $reverse ? 'DESC' : 'ASC');
        $query->show('id,createdOn,domainId,referer,searchLogResourceId');
        $query->limit(self::BATCH);
        $rows = $sites = array();
        while ($rec = $query->fetch()) {
            $id = (int) $rec->id;
            $domainId = (int) $rec->domainId;
            if (!isset($sites[$domainId])) {
                $domain = $domainId ? cms_Domains::fetch($domainId, 'domain,lang') : null;
                $sites[$domainId] = $domain ? seo_Sites::identify($domain) : new stdClass();
            }
            $day = substr($rec->createdOn, 0, 10);
            $channel = seo_Rules::channel($sites[$domainId], $rec->referer ?? '');
            $resourceId = (int) $rec->searchLogResourceId;
            $key = "{$domainId}|{$day}|{$channel}|{$resourceId}";
            if (!isset($rows[$key])) {
                $rows[$key] = (object) array('id'=>$id, 'lastId'=>$id, 'day'=>$day, 'domainId'=>$domainId,
                    'channel'=>$channel, 'resourceId'=>$resourceId, 'hits'=>0);
            }
            $row = $rows[$key];
            $row->id = min($row->id, $id);
            $row->lastId = max($row->lastId, $id);
            ++$row->hits;
        }

        return $rows;
    }


    /** Start with recent records, keep up with incoming traffic, then extend the older end. */
    public function cron_Aggregate()
    {
        if (!core_Packs::isInstalled('vislog') || !core_Locks::get('seoReferrals', 40, 0)) return;
        try {
            $start = microtime(true);
            $latest = self::edge('vislog_Referer', 'id', 'DESC');
            if (!$latest) return;
            $first = self::edge(__CLASS__, 'id', 'ASC');
            $last = self::edge(__CLASS__, 'lastId', 'DESC');
            for ($i = 0; $i < 10 && microtime(true) - $start < 5; ++$i) {
                $new = $last && $last < $latest;
                $rows = $new ? self::batch($last, $latest) : self::batch(0, $first ? $first - 1 : $latest, true);
                if (!$rows) break;
                // saveArray can split the insert. Both cursors must move only after all groups are durable.
                $this->db->query('START TRANSACTION');
                try {
                    if (!$this->saveArray($rows)) throw new RuntimeException('Неуспешен запис на рефериранията.');
                    $this->db->query('COMMIT');
                } catch (Throwable $e) {
                    $this->db->query('ROLLBACK');
                    throw $e;
                }
                if (!$new) $first = min(array_column($rows, 'id'));
                $last = max($last, max(array_column($rows, 'lastId')));
            }
        } finally {
            core_Locks::release('seoReferrals');
        }
    }


    /** The two bounds also pin the report to a consistent set of committed batches during backfill. */
    private static function stored($domainId, $first, $last)
    {
        $query = self::getQuery();
        $query->where("#domainId = {$domainId} AND #id >= {$first} AND #lastId <= {$last}");

        return $query;
    }


    private static function observedDay($domainId, $first, $last, $direction)
    {
        $query = self::stored($domainId, $first, $last);
        $query->show('day');
        $query->orderBy('day', $direction);
        $query->limit(1);

        return $query->fetch()->day ?? null;
    }


    public static function report($site, $params, &$base)
    {
        $mvc = cls::get(__CLASS__);
        $base += array('metric'=>'referrals', 'comparable'=>false,
            'coverage'=>'Реферирания от всички протоколи, включително възможни реклами, роботи и повторения');
        if (!$mvc->db->tableExists($mvc->dbTableName)) {
            $base['previousCoverage'] = 'Необходима е инициализация на пакета seo.';

            return array();
        }

        $first = self::edge(__CLASS__, 'id', 'ASC');
        $last = self::edge(__CLASS__, 'lastId', 'DESC');
        $low = self::edge('vislog_Referer', 'id', 'ASC');
        $high = self::edge('vislog_Referer', 'id', 'DESC');
        $domainId = (int) $site->cmsDomainId;
        $firstDay = $lastDay = null;
        $tail = array();
        if ($first && $first >= $low && $last <= $high) {
            $firstDay = self::observedDay($domainId, $first, $last, 'ASC');
            $lastDay = self::observedDay($domainId, $first, $last, 'DESC');
        } elseif ($first) {
            $base['previousCoverage'] = 'Границите на дневника са променени. Необходима е проверка на обобщенията.';

            return array();
        }
        // Never rescan history on a read. At most one uncommitted page, even on the first run.
        if ($last < $high) $tail = self::batch($last, $high, !$last);
        $earliest = $first ?: ($tail ? min(array_column($tail, 'id')) : 0);
        $latest = $tail ? max(array_column($tail, 'lastId')) : $last;
        foreach ($tail as $row) {
            if ($row->domainId !== $domainId) continue;
            if (!$firstDay || $row->day < $firstDay) $firstDay = $row->day;
            if (!$lastDay || $row->day > $lastDay) $lastDay = $row->day;
        }
        $from = $base['from'];
        $to = $base['to'];
        $before = $base['previousFrom'];
        $until = $base['previousTo'];
        $base['firstObservedDay'] = $firstDay;
        $base['lastObservedDay'] = $lastDay;
        $base['indexComplete'] = $earliest === $low && $latest === $high;
        if (!$base['indexComplete']) {
            $reason = 'Частични данни. Обобщаването на дневника продължава.';
        } elseif ($to >= dt::today()) {
            $reason = 'Периодът включва незавършен ден.';
        } elseif (!$firstDay || $before <= $firstDay || $to >= $lastDay) {
            $reason = 'Недостатъчна история за този сайт и език.';
        } elseif (dt::daysBetween($from, $to) !== dt::daysBetween($before, $until) || $until >= $from) {
            $reason = 'Периодите се застъпват или имат различен брой дни.';
        } else {
            $reason = 'Сравними периоди в наличния дневник';
            $base['comparable'] = true;
        }
        $base['previousCoverage'] = $reason;
        if ($firstDay) $base['coverage'] .= " · наблюдавани записи от {$firstDay} до {$lastDay}";
        if (!$base['indexComplete']) $base['coverage'] .= ' · частични данни';

        return self::counts($domainId, $first, $last, $tail, $params['channel'] ?? '', $base);
    }


    private static function counts($domainId, $first, $last, $tail, $filter, $base)
    {
        $from = $base['from'];
        $to = $base['to'];
        $before = $base['previousFrom'];
        $until = $base['previousTo'];
        $group = $base['view'] === 'landing' ? 'resourceId' : 'channel';
        $counts = array();
        if ($first) {
            $query = self::stored($domainId, $first, $last);
            if ($filter !== '') $query->where(array("#channel = '[#1#]'", $filter));
            $current = "#day BETWEEN '{$from}' AND '{$to}'";
            $prior = "#day BETWEEN '{$before}' AND '{$until}'";
            $query->where($base['comparable'] ? "({$current} OR {$prior})" : $current);
            $query->XPR('referrals', 'int', "SUM(IF({$current}, #hits, 0))");
            $query->XPR('previous', 'int', "SUM(IF({$prior}, #hits, 0))");
            $query->show($group . ',referrals,previous');
            $query->groupBy($group);
            while ($rec = $query->fetch()) {
                $counts[$rec->{$group}] = array((int) $rec->referrals, (int) $rec->previous);
            }
        }
        foreach ($tail as $row) {
            if ($row->domainId !== $domainId || ($filter !== '' && $row->channel !== $filter)) continue;
            if ($row->day >= $from && $row->day <= $to) $i = 0;
            elseif ($base['comparable'] && $row->day >= $before && $row->day <= $until) $i = 1;
            else continue;
            $key = $row->{$group};
            $counts[$key] = $counts[$key] ?? array(0, 0);
            $counts[$key][$i] += $row->hits;
        }
        ksort($counts);
        arsort($counts);
        $rows = array();
        foreach ($counts as $key=>$values) {
            $row = array('key'=>(string) $key, 'referrals'=>$values[0]);
            if ($base['comparable']) $row['previous'] = $values[1];
            $rows[] = $row;
        }

        return $rows;
    }


    /** Resolve labels only for the visible page. */
    public static function labelResources(&$rows)
    {
        $labels = array();
        $query = vislog_HistoryResources::getQuery();
        $query->in('id', array_column($rows, 'key'));
        $query->show('id,query');
        while ($rec = $query->fetch()) $labels[$rec->id] = $rec->query;
        foreach ($rows as &$row) $row['key'] = ($labels[$row['key']] ?? '') ?: 'Неизвестен ресурс';
    }
}
