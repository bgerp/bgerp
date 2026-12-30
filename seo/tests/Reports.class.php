<?php


/** CLI integration tests for an installation with CMS content, with or without smart. */
class seo_tests_Reports
{
    private $checks = 0;


    private function check($ok, $what)
    {
        if (!$ok) throw new RuntimeException($what);
        ++$this->checks;
    }


    private function checkVersions($id, $data, $admin)
    {
        foreach ($data['rows'] as $row) {
            if (strpos($row['object'], 'cms_Articles:') !== 0) continue;
            $articleId = (int) substr($row['object'], strlen('cms_Articles:'));
            $rec = cms_Articles::fetch($articleId);
            if (empty($rec->changeModifiedOn) || !change_Log::getRec(cms_Articles::getClassId(), $articleId, 'title')) continue;
            $date = substr($rec->changeModifiedOn, 0, 10);
            $params = array('siteId'=>(int) $id, 'page'=>$row['key'], 'from'=>$date, 'to'=>$date);
            $result = aida_Commands::run('seo.changes', 1, $params, array('userId'=>$admin));
            $revision = $result['rows'][0] ?? array();
            $this->check(($revision['object'] ?? null) === $row['object'], 'Article history through Aida');
            $this->check($revision['date'] === $rec->changeModifiedOn && $revision['author'] === core_Users::getNick($rec->changeModifiedBy),
                'Edits belong to the author and date of the new version');
            $this->check(strpos($revision['version'], ' → ' . change_Log::getVersionStr($rec->version, $rec->subVersion)) !== false, 'Latest version');
            $past = seo_Rules::shift($date, 1);
            $later = seo_Analytics::compare($id, array('view'=>'changes', 'page'=>$row['key'], 'from'=>$past, 'to'=>$past));
            $this->check(!$later['count'], 'No edits after the latest version');

            return;
        }
    }


    public function cli_Run()
    {
        $admin = $viewer = 0;
        foreach (core_Users::getByRole('powerUser') as $id=>$unused) {
            if (core_Users::fetchField($id, 'state') !== 'active') continue;
            if (haveRole('admin', $id)) $admin = $id;
            elseif (!haveRole('cms,ceo', $id)) $viewer = $id;
            if ($admin && $viewer) break;
        }
        $this->check($admin && $viewer, 'Need an administrator and a regular power user.');
        $sudo = core_Users::sudo($admin);
        try {
            $sites = seo_Sites::allowed();
            $this->check(count($sites) && count($sites) === cms_Domains::count("#state = 'active'"), 'One site per active CMS domain and language');
            $driver = cls::get('seo_reports_Performance');
            $fields = frame2_Reports::getDriverFields($driver);
            $this->check(isset($fields['seoSiteId'], $fields['view']) && $driver->canSelectDriver(), 'Standard frame2 driver');
            $reports = cls::get('frame2_Reports');
            $views = array('inventory', 'changes');
            if (isset(seo_Analytics::views()['referrals'])) $views[] = 'referrals';
            if (isset(seo_Analytics::views()['searches'])) $views[] = 'searches';
            foreach ($views as $view) {
                $request = array('Ctr'=>'frame2_Reports', 'Act'=>'add', 'driverClass'=>core_Classes::getId('seo_reports_Performance'),
                    'view'=>$view, 'seoSiteId'=>array_key_first($sites));
                if ($view === 'inventory') $request['Cmd'] = array('save'=>1);
                Request::push($request);
                try {
                    $form = $reports->prepareEditForm(new stdClass())->form;
                    $this->check($form->rec->view === $view && (($form->getField('channel')->input ?? '') === 'none') === ($view !== 'referrals'), 'Only relevant filters');
                    if ($view === 'referrals') {
                        $this->check($form->rec->selectPeriod === 'last_month', 'Completed month for referrals');
                    } elseif ($view === 'changes' || $view === 'searches') {
                        $this->check($form->rec->selectPeriod === 'last30', 'Bounded default period');
                        if ($view === 'searches') {
                            foreach (array('query','page','comparison') as $field) {
                                $this->check($form->getField($field)->input === 'none', 'Only domain and period for searches');
                            }
                        }
                    } else {
                        $this->check(!$form->getField('selectPeriod', false), 'Live content has no period');
                        $form->input();
                        $reports->invoke('AfterInputEditForm', array(&$form));
                        $this->check($form->isSubmitted() && !empty($form->rec->title), 'A report can be submitted without hidden dates');
                    }
                } finally {
                    Request::pop();
                }
            }
            $this->check(!bgerp_Menu::count("#ctr = 'seo_Sites'") && !seo_Sites::haveRightFor('list') && !seo_Sites::haveRightFor('edit'), 'No separate SEO UI');
            $this->check(!core_Plugins::count("#plugin = 'seo_Observer'") && !isset(seo_Analytics::views()['goal']), 'No additional tracking');
            $seen = array();
            $host = Mode::get('BGERP_CURRENT_DOMAIN');
            $lang = core_Lg::getCurrent();
            foreach ($sites as $id=>$label) {
                $context = seo_Analytics::context($id);
                $this->check(!isset($seen[$context['domainId']]), 'No repeated language scope');
                $seen[$context['domainId']] = true;
                $this->check($label === $context['site'] && $context['lang'] === cms_Domains::fetchField($context['domainId'], 'lang'), 'Language identity');
                $this->check($context['isDefault'] === ($context['cmsDomain'] === 'localhost'), 'Default site visible in context');
                $domain = cms_Domains::fetch($context['domainId'], 'id,domain,lang,titleExt', false);
                $this->check(cms_Domains::getRecTitle($domain, false) === $domain->titleExt
                    && strpos($label, cms_DomainHost::display($domain->domain) . ' (') === 0, 'CMS and SEO labels agree');
                $data = seo_Analytics::compare($id);
                $this->check($data['view'] === 'inventory' && $data['count'] === $data['pages'], 'Default is live CMS');
                $this->check(array_sum(array_column($data['byType'], 'pages')) === $data['pages'], 'Inventory grouped by type');
                $this->check($host === Mode::get('BGERP_CURRENT_DOMAIN') && $lang === core_Lg::getCurrent(), 'Context restored');
                $this->check(seo_Analytics::compare($id, array('view'=>'opportunities'))['count'] === $data['issues'], 'Priorities');
                $this->check(isset(seo_Analytics::compare($id, array('view'=>'history'))['count']), 'History');
                $changes = seo_Analytics::compare($id, array('view'=>'changes'));
                $this->check(isset($changes['count']) && $changes['source'] === 'change_Log, log_Data', 'Native CMS history');
                $this->checkVersions($id, $data, $admin);
                if (isset(seo_Analytics::views()['referrals'])) {
                    $ref = seo_Analytics::compare($id, array('view'=>'referrals'));
                    $landing = seo_Analytics::compare($id, array('view'=>'landing', 'channel'=>'google'));
                    $this->check($landing['source'] === 'vislog' && $landing['metric'] === 'referrals', 'Existing resource log');
                    $this->check($ref['source'] === 'vislog' && $ref['to'] === seo_Rules::shift(dt::today(), -1), 'Completed days by default');
                    $today = seo_Analytics::compare($id, array('view'=>'referrals', 'to'=>dt::today()));
                    $this->check(!$today['comparable'] && !array_column($today['rows'], 'previous'), 'No comparison for incomplete days');
                }
                $report = (object) array('seoSiteId'=>$id, 'view'=>'inventory');
                $this->check(strpos($driver->getTitle($report, true), $label) !== false, 'Report name includes the CMS language');
                $html = (string) $driver->renderData($report);
                $this->check(strpos($html, 'seo-report') !== false && strpos($html, 'Search Console') === false, 'Report without external setup');
                if (!$data['rows']) continue;
                $url = $data['rows'][0]['key'];
                if ($context['cmsDomain'] === 'localhost' && !cms_DomainHost::configured()) {
                    $this->check($context['host'] === null && $url[0] === '/' && substr($url, 0, 2) !== '//', 'No invented public host');
                    $this->check(strpos($html, 'href="http://localhost/') === false && strpos($html, 'href="https://localhost/') === false, 'No placeholder links');
                    $filter = array('page'=>$url);
                    $this->check(seo_Analytics::compare($id, $filter)['count'] > 0, 'Root-relative page filter');
                } elseif ($context['cmsDomain'] === 'localhost') {
                    $this->check($context['host'] === cms_DomainHost::display('localhost')
                        && seo_Rules::authority($url) === $context['host'], 'Configured CMS default in the report');
                }
                $this->check(seo_Analytics::inspect($id, $url)['available'], 'Published page');
                $this->check(strpos($html, 'seo-content') !== false, 'Content table');
                $this->check(!isset($data['rows'][0]['bodyHash']), 'No internal fingerprints');
                $command = aida_Commands::run('seo.compare', 1, array('siteId'=>(int) $id, 'view'=>'inventory'), array('userId'=>$admin));
                $this->check(($command['count'] ?? -1) === $data['count'], 'Local Aida command');
                $this->check(($command['rows'][0]['key'] ?? null) === $url, 'Aida receives the report address');
                $inspection = aida_Commands::run('seo.inspect', 1, array('siteId'=>(int) $id, 'url'=>$url), array('userId'=>$admin));
                $this->check(!empty($inspection['available']) && $inspection['url'] === $url, 'Aida can reuse returned address');
                $report->view = 'menu';
                $this->check(strpos((string) $driver->renderData($report), 'seo-content') === false, 'Report filters');
            }
            $report = (object) array('seoSiteId'=>array_key_first($sites));
            $this->check(!isset($driver->prepareData($report)->rows), 'No privileged data in report cache');
            $asViewer = core_Users::sudo($viewer);
            try {
                $this->check(!seo_Sites::allowed() && !$driver->canSelectDriver(), 'CMS selection rights');
                $refused = aida_Commands::run('seo.changes', 1, array('siteId'=>(int) $report->seoSiteId), array('userId'=>$viewer));
                $this->check(isset($refused['error']), 'Aida cannot read another user’s history');
                $refused = aida_Commands::run('seo.compare', 1, array('siteId'=>(int) $report->seoSiteId, 'view'=>'searches'), array('userId'=>$viewer));
                $this->check(isset($refused['error']), 'Aida cannot read searches outside the user’s sites');
                $this->check(strpos((string) $driver->renderData($report), 'Липсва достъп') !== false, 'Shared frame2 report');
                try {
                    seo_Analytics::context($report->seoSiteId);
                    throw new RuntimeException('Unexpected access');
                } catch (DomainException $e) {
                    $this->check(true, 'Direct lookup denied');
                }
            } finally {
                core_Users::exitSudo($asViewer);
            }
        } finally {
            core_Users::exitSudo($sudo);
        }
        echo "SEO integration OK ({$this->checks})\n";
    }
}
