<?php


/** Read the same public entries and visibility rules used by the CMS, independently of llms.txt. */
class seo_Content
{
    const SOURCES = array('cms_Articles'=>'Статия', 'blogm_Articles'=>'Публикация',
        'eshop_Groups'=>'Група', 'eshop_Products'=>'Продукт', 'blogm_Categories'=>'Категория');


    public static function scan($site, $search = '')
    {
        $domain = cms_Domains::fetch((int) $site->cmsDomainId);
        if (!$domain || $domain->state !== 'active') throw new DomainException('Неактивна езикова версия.');
        $query = cms_Content::getQuery();
        $query->where(array("#state = 'active' AND #domainId = [#1#]", (int) $domain->id));
        $query->orderBy('order');
        $rows = $unsupported = array();
        $menus = 0;
        Mode::push('BGERP_CURRENT_DOMAIN', seo_Rules::authority($site->baseUrl));
        core_Lg::push($domain->lang);
        try {
            while ($menu = $query->fetch()) {
                ++$menus;
                $class = cls::getClassName($menu->source ?? null, true);
                if (!$class || !cls::load($class, true) || !cls::existsMethod($class, 'getLlmsEntries')) {
                    $unsupported[] = $menu->menu ?? '';
                    continue;
                }
                $entries = cls::get($class)->getLlmsEntries((int) $menu->id);
                $home = $menus === 1 ? cms_Content::getContentUrl($menu) : null;
                $home = $home ? self::canonical($site, $home) : null;
                foreach ((array) $entries as $entry) {
                    if (empty($entry->loc)) continue;
                    $url = self::canonical($site, $entry->loc);
                    if (!$url) continue;
                    $isHome = $url === $home;
                    $row = self::page($entry, $domain, $url, $isHome);
                    $identity = $row['object'] ?: $url;
                    if (isset($rows[$identity])) continue;
                    $row['menu'] = cms_Content::getCleanText($menu->menu ?? '') ?? '';
                    $row['menuId'] = (int) $menu->id;
                    if ($search !== '') $row['bodyMatch'] = mb_stripos(strip_tags($entry->richtext ?? ''), $search) !== false;
                    $rows[$identity] = $row;
                }
            }
        } finally {
            core_Lg::pop();
            Mode::pop('BGERP_CURRENT_DOMAIN');
        }

        return self::summarize($rows, $menus, $unsupported);
    }


    private static function canonical($site, $loc)
    {
        $url = cms_Content::getPublicCanonicalUrl($loc, $site->cmsDomainId);
        if (!$url) return null;
        try {
            return seo_Rules::pageUrl($site, $url);
        } catch (InvalidArgumentException $e) {
            return null;
        }
    }


    public static function page($entry, $domain, $url, $isHome = false)
    {
        $class = $entry->sourceClass ?? '';
        $id = (int) ($entry->sourceId ?? 0);
        $object = $id && isset(self::SOURCES[$class]) ? $class . ':' . $id : '';
        $name = cms_Content::getCleanText($entry->title ?? '') ?? '';
        $explicit = cms_Content::getCleanText($entry->seoTitle ?? '');
        $title = cms_Domains::getPageTitle($explicit ?? $name, $isHome, $domain);
        $titleOrigin = $explicit ? 'Собствено' : ($name ? 'От името' : 'Липсва');
        if ($isHome && cms_Domains::getSiteIdentity($domain)->homeTitle !== '') $titleOrigin = 'От началната страница';
        $description = cms_Content::getCleanText($entry->description ?? '');
        $body = $entry->richtext ?? '';
        $origin = 'Собствено';
        if (!$description) {
            $description = $body ? cms_Content::getCleanText(cms_Content::getSeoDescription($body)) : null;
            $origin = 'От текста';
            if (!$description) {
                $description = cms_Content::getCleanText($domain->seoDescription ?? '');
                $origin = $description ? 'От домейна' : 'Липсва';
            }
        }
        $plain = preg_replace('~\[/?[a-z][^\]]*\]~iu', ' ', strip_tags($body));
        $words = preg_match_all('~[\p{L}\p{N}]+~u', $plain, $matches);
        $images = preg_match_all('~\[(?:img|image|gimg|photo)(?:=|\s|\])|<img\b~iu', $body, $matches);
        $links = preg_match_all('~\[link(?:=|\s|\])|<a\b[^>]*\bhref\s*=~iu', $body, $matches);

        return array('key'=>$url, 'name'=>$name, 'title'=>$title, 'description'=>$description,
            'titleOrigin'=>$titleOrigin, 'origin'=>$origin,
            'type'=>self::SOURCES[$class] ?? 'Страница', 'object'=>$object,
            'words'=>$words, 'links'=>$links, 'images'=>$images, 'hasTextField'=>property_exists($entry, 'richtext'));
    }


    /** Only compare distinct published objects of the same CMS domain and language. */
    public static function summarize($rows, $menus, $unsupported)
    {
        $index = array();
        foreach ($rows as $row) {
            foreach (array('title','description','key') as $field) {
                $value = $row[$field] ?? '';
                if ($value === '') continue;
                $key = $field === 'key' ? $value : mb_strtolower($value);
                $index[$field][$key] = ($index[$field][$key] ?? 0) + 1;
            }
        }
        $issues = $missing = $duplicates = 0;
        $empty = array('pages'=>0, 'missingTitle'=>0, 'missingDescription'=>0, 'domainDescription'=>0,
            'duplicateUrl'=>0, 'duplicateTitle'=>0, 'duplicateDescription'=>0);
        $totals = $empty;
        $byType = array();
        foreach ($rows as &$row) {
            $type = $row['type'];
            $byType[$type] = $byType[$type] ?? $empty;
            $flags = array(
                'missingTitle'=>!$row['title'] || $row['titleOrigin'] === 'Липсва',
                'missingDescription'=>!$row['description'],
                'domainDescription'=>$row['origin'] === 'От домейна',
                'duplicateUrl'=>($index['key'][$row['key']] ?? 0) > 1,
                'duplicateTitle'=>($index['title'][mb_strtolower($row['title'] ?? '')] ?? 0) > 1,
                'duplicateDescription'=>($index['description'][mb_strtolower($row['description'] ?? '')] ?? 0) > 1,
            );
            foreach (array('pages'=>true) + $flags as $field=>$set) {
                if (!$set) continue;
                ++$totals[$field];
                ++$byType[$type][$field];
            }
            $warnings = array();
            if ($flags['missingTitle']) $warnings[] = 'Липсва заглавие';
            if ($flags['missingDescription']) $warnings[] = 'Липсва описание';
            if ($warnings) ++$missing;
            $repeat = array();
            if ($flags['duplicateUrl']) $repeat[] = 'Еднакъв адрес';
            if ($flags['duplicateTitle']) $repeat[] = 'Повторено заглавие';
            if ($flags['duplicateDescription']) $repeat[] = 'Повторено описание';
            if ($repeat) ++$duplicates;
            $warnings = array_merge($warnings, $repeat);
            if ($flags['domainDescription']) $warnings[] = 'Общо описание на сайта';
            if ($row['hasTextField'] && !$row['words']) $warnings[] = 'Без текст в съдържанието';
            $row['issues'] = implode(' · ', $warnings);
            $row['priority'] = count($warnings) + 2 * count($repeat) + (!$row['title'] || !$row['description'] ? 6 : 0);
            if ($warnings) ++$issues;
        }
        unset($row);
        $notice = 'Менюта: ' . $menus;
        if ($unsupported) $notice .= ' · без източник на страници: ' . count($unsupported);

        return array('rows'=>$rows, 'issues'=>$issues, 'missing'=>$missing, 'duplicates'=>$duplicates,
            'menus'=>$menus, 'unsupported'=>$unsupported, 'notice'=>$notice, 'byType'=>$byType) + $totals;
    }
}
