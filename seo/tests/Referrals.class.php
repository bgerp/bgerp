<?php


/** CLI fixture. Temporary tables shadow the three live tables on this connection only. */
class seo_tests_Referrals
{
    private static function check($ok, $what)
    {
        if (!$ok) throw new RuntimeException($what);
    }


    public function cli_Run()
    {
        self::check(PHP_SAPI === 'cli' && core_Packs::isInstalled('vislog'), 'CLI with vislog required');
        foreach (core_Users::getByRole('admin') as $id=>$unused) {
            if (core_Users::fetchField($id, 'state') === 'active') {
                $admin = $id;
                break;
            }
        }
        self::check(!empty($admin), 'Administrator required');
        $sudo = core_Users::sudo($admin);
        $summary = cls::get('seo_Referrals');
        $db = $summary->db;
        $log = vislog_Referer::getDbTableName();
        $resources = vislog_HistoryResources::getDbTableName();
        $temporary = array();
        try {
            $site = array_key_first(seo_Sites::allowed());
            $domain = (int) seo_Sites::authorized($site)->cmsDomainId;
            foreach (array($log, $resources, $summary->dbTableName) as $table) {
                $db->query("CREATE TEMPORARY TABLE seo_test_copy LIKE `{$table}`");
                $db->query("ALTER TABLE seo_test_copy RENAME TO `{$table}`");
                $temporary[] = $table;
            }
            $params = array('view'=>'referrals', 'from'=>'2024-02-01', 'to'=>'2024-02-10');
            $read = function ($options = array()) use ($site, $params) {
                return seo_Analytics::compare($site, $options + $params);
            };
            self::check(!$read()['comparable'], 'Empty log');
            $db->query("INSERT INTO `{$resources}` (id,query,query_hash) VALUES (1,'Page A','a'), (2,'Page B','b')");
            $insert = "INSERT INTO `{$log}` (id,domain_id,created_on,referer,search_log_resource_id,search_keywords,created_by) ";
            $digits = '(SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5'
                . ' UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9)';
            $db->query($insert . "SELECT num+2, {$domain}, IF(num < 30000,'2024-01-26','2024-02-06'),
                    'https://www.google.com/', IF(num < 10000,2,1),'',0
                FROM (SELECT a.n+10*b.n+100*c.n+1000*d.n+10000*e.n num
                    FROM {$digits} a, {$digits} b, {$digits} c, {$digits} d, {$digits} e WHERE e.n < 6) seq");
            $db->query($insert . "VALUES (1,{$domain},'2023-01-01','https://example.org/',1,'',0),
                (70001,0,'2024-02-06','https://www.google.com/',1,'',0),
                (70002,{$domain},'2024-02-06','https://www.bing.com/',1,'',0),
                (70003,{$domain},'2024-03-01','https://www.google.com/',1,'',0)");
            $initial = $read();
            self::check(!$initial['comparable'] && !$initial['indexComplete'] && !isset($initial['rows'][0]['previous']), 'No guess before backfill');
            $summary->cron_Aggregate();
            $partial = $read();
            self::check(!$partial['comparable'] && $partial['rows'][0]['referrals'] < 30000, 'Bounded backfill');
            for ($i = 0; $i < 10 && !$read()['indexComplete']; ++$i) $summary->cron_Aggregate();
            $result = $read();
            self::check($result['comparable'] && $result['count'] === 2, 'Covered windows');
            self::check($result['rows'][0] === array('key'=>'google', 'referrals'=>30000, 'previous'=>30000), 'Both windows beyond 50000');
            self::check($result['rows'][1] === array('key'=>'search', 'referrals'=>1, 'previous'=>0), 'Channel, domain and zero previous');
            self::check(seo_Referrals::count() < 100, 'Compact summaries');
            $summary->cron_Aggregate();
            self::check($result === $read(), 'Resuming must be idempotent');
            $landing = array('view'=>'landing', 'channel'=>'google', 'limit'=>1);
            $page = $read($landing);
            self::check($page['count'] === 2 && $page['rows'][0] === array('key'=>'Page A','referrals'=>30000,'previous'=>20000), 'Resource totals');
            self::check($read($landing + array('offset'=>1))['rows'][0] === array('key'=>'Page B','referrals'=>0,'previous'=>10000), 'Previous-only resource');
            $db->query($insert . "VALUES (90005,{$domain},'2024-02-04','https://www.google.com/',1,'',0)");
            $tail = $read();
            self::check($tail['rows'][0]['referrals'] === 30001, 'Unprocessed tail and non-monotone times');
            $summary->cron_Aggregate();
            self::check($tail === $read(), 'No duplicate after processing new entries');
            $short = $read(array('from'=>'2023-01-01', 'to'=>'2023-01-03'));
            self::check(!$short['comparable'] && !isset($short['rows'][0]['previous']), 'Insufficient history');
            self::check(!$read(array('from'=>dt::today(), 'to'=>dt::today()))['comparable'], 'Incomplete day');
            self::check(!$read(array('from'=>'2024-02-28','to'=>'2024-03-01','comparison'=>'year'))['comparable'], 'Leap day');
            $html = (string) seo_View::render($site, $params);
            self::check(strpos($html, '30001') !== false && strpos($html, 'Предходен период') !== false, 'Rendered comparison');
            echo "SEO referrals OK (60005 source records)\n";
        } finally {
            foreach ($temporary as $table) $db->query("DROP TEMPORARY TABLE `{$table}`");
            core_Users::exitSudo($sudo);
        }
    }
}
