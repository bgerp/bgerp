<?php


/** Shared read API. Never trust a saved report or an agent to imply authorization. */
class seo_Analytics
{
    const VIEWS = array('inventory'=>'Съдържание', 'opportunities'=>'За преглед', 'menu'=>'По менюта',
        'history'=>'Дневни проверки', 'changes'=>'История в CMS', 'searches'=>'Какво търсят посетителите',
        'referrals'=>'Рефериране по източници', 'landing'=>'Рефериране по ресурси');


    public static function views()
    {
        $views = self::VIEWS;
        if (!core_Packs::isInstalled('vislog') || !vislog_History::haveRightFor('list')) unset($views['searches']);
        if (!core_Packs::isInstalled('vislog') || !vislog_Referer::haveRightFor('list')) unset($views['referrals'], $views['landing']);

        return $views;
    }


    public static function context($siteId)
    {
        $site = seo_Sites::authorized($siteId);
        $domain = cms_Domains::fetch($site->cmsDomainId);
        $host = seo_Rules::authority($site->baseUrl);

        return array('siteId'=>(int) $siteId, 'site'=>$site->name, 'domainId'=>(int) $domain->id,
            'cmsDomain'=>$domain->domain, 'isDefault'=>$site->isDefault, 'host'=>$host === 'localhost' ? null : $host,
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
            unset($row['priority']);

            return array('url'=>$url, 'available'=>true, 'cms'=>$row, 'textMetrics'=>'richtext only');
        }

        return array('url'=>$url, 'available'=>false);
    }


    private static function inventory($site, $view, $params, &$base)
    {
        $report = seo_Content::scan($site, $params['query'] ?? '');
        $base += array('coverage'=>$report['notice'], 'textMetrics'=>'richtext only', 'totalsScope'=>'all published entries')
            + array_diff_key($report, array('rows'=>true, 'notice'=>true));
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
            unset($row['bodyMatch']);
            $rows[] = $row;
        }
        usort($rows, function ($a, $b) {
            return (($b['priority'] ?? $b['issues']) <=> ($a['priority'] ?? $a['issues'])) ?: strcmp($a['key'], $b['key']);
        });

        return $rows;
    }


    public static function compare($id, $params = array(), $pager = null)
    {
        $site = seo_Sites::authorized($id);
        $view = $params['view'] ?? 'inventory';
        if (!isset(self::views()[$view])) throw new InvalidArgumentException('Справката не е достъпна.');
        if (!empty($params['page'])) $params['page'] = seo_Rules::pageUrl($site, $params['page']);
        $content = in_array($view, array('inventory','opportunities','menu'), true);
        $traffic = in_array($view, array('landing','referrals'), true);
        if (!empty($params['query']) && !$content && $view !== 'searches') throw new InvalidArgumentException('Търсенето по текст е за справките за съдържание.');
        if (!empty($params['channel']) && !$traffic) throw new InvalidArgumentException('Каналът се използва само за рефериране.');
        if (isset($params['channel']) && $params['channel'] !== '' && !isset(seo_View::CHANNELS[$params['channel']])) {
            throw new InvalidArgumentException('Непознат източник на рефериране.');
        }
        if (!empty($params['page']) && !$content && $view !== 'changes') throw new InvalidArgumentException('Избраният отчет е за целия сайт.');
        $limit = max(1, min(200, (int) ($params['limit'] ?? 50)));
        $offset = max(0, (int) ($params['offset'] ?? 0));
        $base = array('siteId'=>(int) $id, 'site'=>$site->name, 'domainId'=>(int) $site->cmsDomainId, 'view'=>$view, 'source'=>'bgERP CMS');
        if ($view === 'searches') {
            $term = trim($params['query'] ?? '');
            if ($term === '') {
                list($from, $to) = seo_Rules::period($params);

                return seo_Searches::history($site, $base, $from, $to, $offset, $limit, $pager);
            }
            $result = seo_Searches::check($site, $term);
            $rows = $result['rows'];
            unset($result['rows']);
            $base += $result;
        } elseif ($content) {
            $rows = self::inventory($site, $view, $params, $base);
        } else {
            list($from, $to, $before, $until) = seo_Rules::period($params);
            $base += array('from'=>$from, 'to'=>$to);
            if ($view === 'history') {
                $rows = seo_Audits::history($id, $from, $to);
            } elseif ($view === 'changes') {
                $base['source'] = 'change_Log, log_Data';
                $base['historyScope'] = array('cms_Domains', 'cms_Articles', 'blogm_Articles');
                $rows = seo_History::read($site, $params['page'] ?? '', $from, $to);
            } else {
                $base['source'] = 'vislog';
                $base += array('previousFrom'=>$before, 'previousTo'=>$until);
                $rows = seo_Referrals::report($site, $params, $base);
            }
        }

        if ($pager) {
            $pager->itemsCount = count($rows);
            $pager->calc();
            $offset = $pager->rangeStart;
            $limit = $pager->rangeEnd - $offset;
        }

        $slice = array_slice($rows, $offset, $limit);
        if ($view === 'landing' && $slice) seo_Referrals::labelResources($slice);

        return $base + array('count'=>count($rows), 'offset'=>$offset, 'rows'=>$slice);
    }
}
