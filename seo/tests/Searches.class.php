<?php


/** CLI fixture. Only the two temporary tables on this connection receive visitor records. */
class seo_tests_Searches
{
    private static function check($ok, $what)
    {
        if (!$ok) throw new RuntimeException($what);
    }


    private static function spelling()
    {
        $words = $labels = $dictionary = array();
        foreach (array('филтър', 'воден', 'принтер', 'акумулатор', 'ключови', 'думи', 'стол', 'стил', 'printer') as $title) {
            cms_Search::addWords($words, plg_Search::normalizeText($title), $title, $labels);
        }
        foreach ($words as $word=>$unused) $dictionary[$word[0]][strlen($word)][] = $word;
        $examples = array('филтр'=>'филтър', 'флитър'=>'филтър', 'воден гилтър'=>'воден филтър',
            "кл'чови думи"=>'ключови думи', 'прин тер'=>'принтер', 'акумуалтро'=>'акумулатор',
            'принетр ZX-404'=>'принтер ZX-404', 'prniter'=>'printer', 'филтър'=>null, 'PRINTER'=>null,
            'PRIN TER'=>null, 'принтер ZX-404'=>null, '"гилтър"'=>null, '-гилтър'=>null, 'воден несъществуващ'=>null);
        foreach ($examples as $query=>$expected) {
            self::check(cms_Search::correct($query, $dictionary, $labels, $choices) === $expected && !$choices, $query);
        }
        $result = cms_Search::correct('стел', $dictionary, $labels, $choices);
        self::check($result === null && count($choices) === 2 && !array_diff(array('стол', 'стил'), $choices), 'Ambiguous spelling');
    }


    public function cli_Run()
    {
        self::check(PHP_SAPI === 'cli' && core_Packs::isInstalled('vislog'), 'CLI with vislog required');
        self::spelling();
        foreach (core_Users::getByRole('admin') as $id=>$unused) {
            if (core_Users::fetchField($id, 'state') === 'active') {
                $admin = $id;
                break;
            }
        }
        self::check(!empty($admin), 'Administrator required');
        $sudo = core_Users::sudo($admin);
        $db = cls::get('vislog_History')->db;
        $log = vislog_History::getDbTableName();
        $resources = vislog_HistoryResources::getDbTableName();
        $temporary = array();
        try {
            foreach (seo_Sites::allowed() as $site=>$name) {
                $domain = (int) seo_Sites::authorized($site)->cmsDomainId;
                if (cms_Content::getSearchUrlTemplate($domain, '{query}', $menu)) break;
            }
            self::check(!empty($menu), 'Need an active public search menu');
            foreach (array($log, $resources) as $table) {
                $db->query("CREATE TEMPORARY TABLE seo_test_copy LIKE `{$table}`");
                $db->query("ALTER TABLE seo_test_copy RENAME TO `{$table}`");
                $temporary[] = $table;
            }
            $params = array('view'=>'searches', 'from'=>'2024-02-01', 'to'=>'2024-02-10');
            $read = function ($options = array()) use ($site, $params) {
                return seo_Analytics::compare($site, $options + $params);
            };
            self::check($read()['count'] === 0, 'Empty log');
            $db->query("INSERT INTO `{$resources}` (id,query,query_hash) VALUES
                (1,'Търсене в статиите: Филтър','a'), (2,'Търсене в продуктите: филтър','b'),
                (3,'Търсене в блога:  филтър  ','c'), (4,'Търсене в продуктите: X: A&B <test>','d'),
                (5,'Търсене в статиите:  ','e'), (6,'Продукт: филтър','f')");
            $other = $domain + 1;
            $db->query("INSERT INTO `{$log}` (domain_id,created_on,history_resource_id,created_by) VALUES
                ($domain,'2024-02-01 00:00:00',1,0), ($domain,'2024-02-05',2,0), ($domain,'2024-02-10 23:59:59',3,0),
                ($domain,'2024-02-05',4,0), ($domain,'2024-02-04',5,0), ($domain,'2024-02-04',6,0),
                ($domain,'2024-02-11',1,0), ($other,'2024-02-01',2,0)");
            $first = $read(array('limit'=>1));
            self::check($first['count'] === 2 && count($first['rows']) === 1 && $first['rows'][0]['searches'] === 3
                && mb_strtolower($first['rows'][0]['key']) === 'филтър', 'Date, domain, ordering and grouping');
            $next = $read(array('offset'=>1))['rows'][0];
            self::check($next['key'] === 'X: A&B <test>' && strpos($next['url'], rawurlencode($next['key'])) !== false, 'Encoded search URL');
            $args = $params + array('siteId'=>(int) $site, 'offset'=>1);
            $command = aida_Commands::run('seo.compare', 1, $args, array('userId'=>$admin));
            self::check(($command['rows'] ?? null) === array($next), 'Aida sees the same expressions and counts');
            $pager = cls::get('core_Pager', array('page'=>9, 'itemsPerPage'=>1, 'exactPaging'=>true));
            $last = seo_Analytics::compare($site, $params, $pager);
            self::check($last['rows'] === array($next) && $pager->itemsCount === 2, 'Clamp to the final page');
            $key = md5('914|' . $site . '|' . $next['key']);
            $before = array(core_Users::getCurrent(), Mode::get('cMenuId'), Mode::get('currentPlg_cms_Domains'), core_Lg::getCurrent());
            Request::push(array('Ctr'=>'frame2_Reports', 'Act'=>'single', 'id'=>914, 'seoCheck'=>$key, 'q'=>'outer'), 'searchFixture');
            try {
                $result = $read(array('query'=>$next['key']));
                $args = array('siteId'=>(int) $site, 'view'=>'searches', 'query'=>$next['key']);
                $command = aida_Commands::run('seo.compare', 1, $args, array('userId'=>$admin));
                self::check(($command['foundNow'] ?? null) === $result['foundNow'], 'Aida sees the same visitor result count');
                $html = (string) seo_View::render($site, $params, 914);
                self::check(strpos($html, '<test>') === false && strpos($html, '&lt;test&gt;') !== false
                    && strpos($html, '<td>' . $result['foundNow'] . '</td>') !== false, 'Escaped report and on-demand count');
                self::check(Request::get('q') === 'outer' && $before === array(core_Users::getCurrent(), Mode::get('cMenuId'),
                    Mode::get('currentPlg_cms_Domains'), core_Lg::getCurrent()), 'Visitor context restored');
            } finally {
                Request::pop('searchFixture');
            }
            self::check(vislog_History::count() === 8, 'Checks must not create visits');
        } finally {
            foreach ($temporary as $table) $db->query("DROP TEMPORARY TABLE `{$table}`");
            core_Users::exitSudo($sudo);
        }
        echo "SEO search history, spelling and current public results OK\n";
    }
}
