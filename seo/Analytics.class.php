<?php


/** Shared read API. Never trust a saved report or an agent to imply authorization. */
class seo_Analytics
{
    const VIEWS = array('inventory'=>'Съдържание', 'opportunities'=>'За преглед', 'menu'=>'По менюта',
        'history'=>'Дневни проверки', 'changes'=>'История в CMS',
        'referrals'=>'Рефериране по източници', 'landing'=>'Рефериране по ресурси');


    public static function views()
    {
        $views = self::VIEWS;
        if (!core_Packs::isInstalled('vislog') || !vislog_Referer::haveRightFor('list')) unset($views['referrals'], $views['landing']);

        return $views;
    }


    public static function context($siteId)
    {
        $site = seo_Sites::authorized($siteId);
        $domain = cms_Domains::fetch($site->cmsDomainId);
        $host = seo_Rules::authority($site->baseUrl);

        return array('siteId'=>(int) $siteId, 'site'=>$site->name, 'domainId'=>(int) $domain->id,
            'cmsDomain'=>$domain->domain, 'host'=>$host === 'localhost' ? null : $host,
            'lang'=>$domain->lang, 'zone'=>date_default_timezone_get(),
            'lastAudit'=>$site->checkedOn ?? null, 'pages'=>$site->pages ?? null, 'issues'=>$site->issues ?? null,
            'status'=>$site->status ?? '', 'views'=>array_keys(self::views()));
    }


    public static function inspect($siteId, $url)
    {
        $site = seo_Sites::authorized($siteId);
        $url = seo_Rules::pageUrl($site, $url);
        $report = seo_Content::scan($site);
        foreach ($report['rows'] as $row) {
            if ($row['key'] !== $url) continue;
            unset($row['hasTextField'], $row['priority']);

            return array('url'=>$url, 'available'=>true, 'cms'=>$row);
        }

        return array('url'=>$url, 'available'=>false);
    }


    private static function inventory($site, $view, $params, &$base)
    {
        $report = seo_Content::scan($site, $params['query'] ?? '');
        $base += array('pages'=>count($report['rows']), 'issues'=>$report['issues'], 'missing'=>$report['missing'],
            'duplicates'=>$report['duplicates'], 'coverage'=>$report['notice'], 'unsupported'=>$report['unsupported']);
        $rows = array();
        foreach ($report['rows'] as $row) {
            if (!empty($params['page']) && $row['key'] !== $params['page']) continue;
            if (!empty($params['query']) && empty($row['bodyMatch']) && mb_stripos(implode(' ', array($row['name'], $row['menu'], $row['title'],
                $row['description'], $row['key'], $row['issues'], $row['object'])), $params['query']) === false) continue;
            if ($view === 'opportunities' && empty($row['issues'])) continue;
            if ($view === 'menu') {
                $label = $row['menu'] ?: 'Без име';
                $group = $row['menuId'];
                if (!isset($rows[$group])) $rows[$group] = array('key'=>$label, 'pages'=>0, 'issues'=>0);
                ++$rows[$group]['pages'];
                if ($row['issues']) ++$rows[$group]['issues'];
                continue;
            }
            unset($row['hasTextField'], $row['bodyMatch']);
            $rows[] = $row;
        }
        usort($rows, function ($a, $b) {
            return (($b['priority'] ?? $b['issues']) <=> ($a['priority'] ?? $a['issues'])) ?: strcmp($a['key'], $b['key']);
        });

        return $rows;
    }


    /** Legacy referrals have neither destination protocol nor a reliable session or campaign key. */
    private static function referrals($site, $view, $from, $to, $params)
    {
        $start = $from . ' 00:00:00';
        $end = seo_Rules::shift($to, 1) . ' 00:00:00';
        // The large legacy log has no date index. Bound the scan by its primary key.
        $last = vislog_Referer::getQuery();
        $last->show('id');
        $last->orderBy('id', 'DESC');
        $last->limit(1);
        $high = (int) ($last->fetch()->id ?? 0);
        $low = max(0, $high - 50000);
        $query = vislog_Referer::getQuery();
        $query->where("#id > {$low} AND #id <= {$high}");
        $query->where('#domainId = ' . (int) $site->cmsDomainId);
        $query->where(array("#createdOn >= '[#1#]' AND #createdOn < '[#2#]'", $start, $end));
        if ($view === 'landing') {
            $query->EXT('resource', 'vislog_HistoryResources', 'externalName=query,externalKey=searchLogResourceId,join=left');
            $query->show('referer,resource');
        } else {
            $query->show('referer');
        }
        $rows = array();
        while ($rec = $query->fetch()) {
            $channel = seo_Rules::channel($site, $rec->referer ?? '');
            if (!empty($params['channel']) && $params['channel'] !== $channel) continue;
            $key = $view === 'landing' ? (($rec->resource ?? '') ?: 'Неизвестен ресурс') : $channel;
            $rows[$key]['key'] = (string) $key;
            $rows[$key]['referrals'] = ($rows[$key]['referrals'] ?? 0) + 1;
        }
        $notice = 'Домейн и език от CMS, всички протоколи, възможни реклами и роботи';
        if ($low) $notice .= ' · само последните 50 000 номера в дневника';

        return array($rows, $notice);
    }


    public static function compare($id, $params = array(), $pager = null)
    {
        $site = seo_Sites::authorized($id);
        $view = $params['view'] ?? 'inventory';
        if (!isset(self::views()[$view])) throw new InvalidArgumentException('Справката не е достъпна.');
        if (!empty($params['page'])) $params['page'] = seo_Rules::pageUrl($site, $params['page']);
        $content = in_array($view, array('inventory','opportunities','menu'), true);
        $traffic = in_array($view, array('landing','referrals'), true);
        if (!empty($params['query']) && !$content) throw new InvalidArgumentException('Търсенето по текст е за справките за съдържание.');
        if (!empty($params['channel']) && !$traffic) throw new InvalidArgumentException('Каналът се използва само за рефериране.');
        if (!empty($params['page']) && in_array($view, array('referrals','landing','history'), true)) throw new InvalidArgumentException('Избраният отчет е за целия сайт.');
        $limit = max(1, min(200, (int) ($params['limit'] ?? 50)));
        $offset = max(0, (int) ($params['offset'] ?? 0));
        $base = array('siteId'=>(int) $id, 'site'=>$site->name, 'domainId'=>(int) $site->cmsDomainId, 'view'=>$view, 'source'=>'bgERP CMS');
        if ($content) {
            $rows = self::inventory($site, $view, $params, $base);
        } else {
            list($from, $to, $before, $until) = seo_Rules::period($params);
            $base += array('from'=>$from, 'to'=>$to);
            if ($view === 'history') {
                $rows = seo_Audits::history($id, $from, $to);
            } elseif ($view === 'changes') {
                $base['source'] = 'change_Log, log_Data';
                $rows = seo_History::read($site, $params['page'] ?? '', $from, $to);
            } else {
                list($now, $coverage) = self::referrals($site, $view, $from, $to, $params);
                list($old, $past) = self::referrals($site, $view, $before, $until, $params);
                $base['source'] = 'vislog';
                $base += array('previousFrom'=>$before, 'previousTo'=>$until, 'coverage'=>$coverage,
                    'previousCoverage'=>$past, 'comparable'=>false);
                $rows = array();
                $metric = 'referrals';
                foreach (array_keys($now + $old) as $key) {
                    $row = $now[$key] ?? array('key'=>(string) $key);
                    $row['previous'] = $old[$key][$metric] ?? null;
                    $rows[] = $row;
                }
                usort($rows, function ($a, $b) use ($metric) {
                    return (($b[$metric] ?? 0) <=> ($a[$metric] ?? 0)) ?: strcmp($a['key'], $b['key']);
                });
                $base['metric'] = $metric;
            }
        }

        if ($pager) {
            $pager->itemsCount = count($rows);
            $pager->calc();
            $offset = $pager->rangeStart;
            $limit = $pager->rangeEnd - $offset;
        }

        return $base + array('count'=>count($rows), 'offset'=>$offset, 'rows'=>array_slice($rows, $offset, $limit));
    }
}
