<?php


/** Existing visitor log and an independent, on-demand check against the public CMS. */
class seo_Searches
{
    /** Group the three entry points together. The log describes submissions, not their outcomes. */
    public static function history($site, $base, $from, $to, $offset, $limit, $pager)
    {
        $query = vislog_History::getQuery();
        $query->EXT('resource', 'vislog_HistoryResources', 'externalName=query,externalKey=HistoryResourceId');
        $query->where('#domainId = ' . (int) $site->cmsDomainId);
        $query->where(array("#createdOn >= '[#1#] 00:00:00' AND #createdOn < '[#2#] 00:00:00'", $from, seo_Rules::shift($to, 1)));
        $query->where("(#resource LIKE 'Търсене в продуктите:%' OR #resource LIKE 'Търсене в статиите:%' OR #resource LIKE 'Търсене в блога:%')");
        $phrase = "TRIM(SUBSTRING(#resource, LOCATE(':', #resource) + 1))";
        $query->where("{$phrase} <> ''");
        $query->XPR('normalized', 'varchar(255)', "LOWER({$phrase})");
        $query->XPR('phrase', 'varchar(255)', "MIN({$phrase})");
        $query->XPR('searches', 'int', 'COUNT(*)');
        $query->show('normalized,phrase,searches');
        $query->groupBy('normalized');
        $query->orderBy('searches', 'DESC');
        $query->orderBy('phrase', 'ASC');
        // This is a grouped query. Paging history IDs would split a single expression across pages.
        if ($pager) {
            $pager->itemsCount = PHP_INT_MAX;
            $pager->calc();
            $offset = max(0, $pager->rangeStart);
            $limit = $pager->itemsPerPage;
        }
        $query->startFrom($offset);
        $query->limit($limit);
        $query->addOption('SQL_CALC_FOUND_ROWS');
        $query->select();
        $db = $query->mvc->db;
        $count = (int) $db->fetchArray($db->query('SELECT FOUND_ROWS()'), MYSQLI_NUM)[0];
        if ($pager) {
            $pager->itemsCount = $count;
            $pager->calc();
            if ($count && $offset !== $pager->rangeStart) {
                $offset = $pager->rangeStart;
                $query->startFrom($offset);
                $query->select();
            }
        }
        $rows = array();
        $template = self::template($site);
        while ($rec = $query->fetch()) {
            $rows[] = array('key'=>$rec->phrase, 'searches'=>(int) $rec->searches,
                'url'=>$template ? str_replace('{query}', rawurlencode($rec->phrase), $template) : null);
        }
        $base['source'] = 'vislog_History';

        return $base + array('from'=>$from, 'to'=>$to, 'count'=>$count, 'offset'=>$offset, 'rows'=>$rows);
    }


    private static function template($site, &$menuId = null)
    {
        $host = seo_Rules::authority($site->baseUrl);
        Mode::push('BGERP_CURRENT_DOMAIN', $host);
        try {
            $url = cms_Content::getSearchUrlTemplate($site->cmsDomainId, '{query}', $menuId);
        } finally {
            Mode::pop('BGERP_CURRENT_DOMAIN');
        }
        if (!$url || seo_Rules::authority($url) !== $host) return null;
        $path = preg_replace('~^https?://[^/]+~i', '', $url);

        return $host === 'localhost' ? $path : rtrim($site->baseUrl, '/') . $path;
    }


    /** Search as a visitor. Do not enter a public controller, change the session or generate a visit. */
    public static function check($site, $term)
    {
        if (!self::template($site, $menuId)) throw new InvalidArgumentException('За този сайт няма публична търсачка.');
        $domain = clone cms_Domains::fetch((int) $site->cmsDomainId);
        $domain->actualDomain = strtolower(trim($_SERVER['SERVER_NAME'] ?? ''));
        $modes = array('currentUserRec'=>null, 'lastActiveContragentFolder'=>null,
            cms_Domains::CMS_CURRENT_DOMAIN_REC=>$domain, 'currentPlg_cms_Domains'=>$domain,
            'BGERP_CURRENT_DOMAIN'=>seo_Rules::authority($site->baseUrl), 'cMenuId'=>$menuId);
        foreach ($modes as $name=>$value) Mode::push($name, $value);
        core_Lg::push($domain->lang);
        Request::push(array('q'=>$term), 'seoSearch');
        try {
            $found = cms_Content::findSearchResults($menuId, $term);
            $rows = array();
            foreach ($found['groups'] as list($menu, $items)) {
                $host = $menu->domainId == $domain->id ? seo_Rules::authority($site->baseUrl)
                    : cms_DomainHost::display(cms_Domains::fetchField($menu->domainId, 'domain'));
                Mode::push('BGERP_CURRENT_DOMAIN', $host);
                try {
                    foreach ($items as $item) {
                        $url = $item->url ?? null;
                        if (is_array($url)) {
                            unset($url['q'], $url['PU']);
                            $url = toUrl($url, 'absolute');
                        }
                        $url = seo_Rules::url($url);
                        if ($url && $host === 'localhost') $url = parse_url($url, PHP_URL_PATH);
                        $rows[] = array('title'=>cms_Content::getCleanText($item->title ?? ''),
                            'menu'=>cms_Content::getCleanText($menu->menu ?? ''), 'url'=>$url);
                    }
                } finally {
                    Mode::pop('BGERP_CURRENT_DOMAIN');
                }
            }

            return array('query'=>$term, 'effectiveQuery'=>$found['query'], 'suggestions'=>$found['suggestions'],
                'foundNow'=>count($rows), 'rows'=>$rows);
        } finally {
            Request::pop('seoSearch');
            core_Lg::pop();
            foreach (array_reverse(array_keys($modes)) as $name) Mode::pop($name);
        }
    }
}
