<?php


/** CLI integration test. Only connection-local temporary tables receive the edits. */
class seo_tests_DomainHistory extends core_Plugin
{
    /** Run the real cross-language update, but do not publish files to the web root. */
    public static function on_AfterSave($mvc, &$id, $rec, $fields = null)
    {
        $share = new ReflectionMethod('cms_Domains', 'shareSiteName');
        $share->setAccessible(true);
        $share->invoke(null, $mvc, $rec, $fields);

        return false;
    }


    private static function check($ok, $message)
    {
        if (!$ok) throw new RuntimeException($message);
    }


    private static function edit($mvc, $id, $values)
    {
        Request::push(array('Ctr'=>'cms_Domains', 'Act'=>'changefields', 'id'=>$id));
        try {
            $old = $mvc->fetch($id, '*', false);
            $mvc->requireRightFor('changerec', $old);
            $data = new stdClass();
            $fields = change_Plugin::prepareChangeForm($mvc, $data);
            self::check(!array_intersect($fields, array('privateKey','publicKey','form','innerState','toRemove')), 'Internal fields');
            self::check(!array_diff_key($values, $fields), 'Editable fields');
            $form = $data->form;
            foreach ($values as $name=>$value) $form->rec->{$name} = $value;
            $form->rec->__isBeingChanged = true;
            $form->cmd = 'save';
            $mvc->invoke('AfterInputEditForm', array($form));
            self::check($form->isSubmitted(), 'Domain form rejected');

            return change_Plugin::saveChanges($mvc, $old, $form->rec, $fields);
        } finally {
            Request::pop();
        }
    }


    private static function compare($mvc, $id)
    {
        $classId = $mvc->getClassId();
        $selected = change_Log::getSelectedVersionsArr($classId, $id);
        Request::push(array('Ctr'=>'cms_Domains', 'Act'=>'single', 'id'=>$id, 'showChanges'=>1));
        try {
            change_Log::updateSelectedVersion($classId, $id, array(change_Log::getVersionId($classId, $id, 1)=>true,
                change_Log::getLastVersionIdFromDoc($classId, $id)=>true));
            $data = $mvc->prepareSingle((object) array('rec'=>$mvc->fetch($id, '*', false), 'id'=>$id));
            $html = (string) $mvc->renderSingle($data);
            self::check(strpos($html, 'change-log') !== false && strpos($html, 'Alpha') !== false && strpos($html, 'Beta') !== false, 'Single view diff');
        } finally {
            change_Log::updateSelectedVersion($classId, $id, $selected);
            Request::pop();
        }
    }


    public function cli_Run()
    {
        self::check(PHP_SAPI === 'cli', 'CLI only');
        $admins = array();
        foreach (core_Users::getByRole('admin') as $id=>$unused) {
            if (core_Users::fetchField($id, 'state') === 'active') $admins[] = $id;
        }
        self::check($admins, 'Need an administrator');
        $user = $admins[0];
        $editor = $admins[1] ?? $user;
        $sudo = core_Users::sudo($user);
        $domains = cls::get('cms_Domains');
        $log = cls::get('change_Log');
        $db = $domains->db;
        $source = $domains->dbTableName;
        $versions = $log->dbTableName;
        $queue = new ReflectionProperty('log_Data', 'toAdd');
        $queue->setAccessible(true);
        $original = $queue->getValue();
        try {
            $db->query("CREATE TEMPORARY TABLE seo_test_domains LIKE `{$source}`");
            $db->query("INSERT INTO seo_test_domains SELECT * FROM `{$source}`");
            $db->query("CREATE TEMPORARY TABLE seo_test_versions LIKE `{$versions}`");
            $domains->dbTableName = 'seo_test_domains';
            $log->dbTableName = 'seo_test_versions';
            $domains->loadSingle(__CLASS__);
            self::check($domains->hasPlugin(__CLASS__) && cms_Domains::getQuery()->mvc->dbTableName === 'seo_test_domains'
                && change_Log::getQuery()->mvc->dbTableName === 'seo_test_versions', 'Isolation');

            $sites = seo_Sites::allowed();
            self::check($sites, 'Need an active CMS site');
            $siteId = array_key_first($sites);
            $id = (int) seo_Sites::authorized($siteId)->cmsDomainId;
            $record = $domains->fetch($id, '*', false);
            $other = $domains->fetch(array("#id != {$id} AND #domain = '[#1#]'", $record->domain));
            $name = 'Test ' . str::getRand('********');
            self::check(self::edit($domains, $id, array('siteName'=>$name, 'homeTitle'=>'CMS Alpha')), 'First revision');
            $asEditor = core_Users::sudo($editor);
            try {
                self::check(self::edit($domains, $id, array('homeTitle'=>'CMS Beta')), 'Second revision');
                self::check(!self::edit($domains, $id, array()), 'No-op must not create a revision');
            } finally {
                core_Users::exitSudo($asEditor);
            }
            self::check(count(change_Log::prepareLogRow('cms_Domains', $id)) === 3, 'Version count');
            self::compare($domains, $id);
            $params = array('siteId'=>$siteId, 'from'=>dt::today(), 'to'=>dt::today(), 'limit'=>50);
            $result = aida_Commands::run('seo.changes', 1, $params, array('userId'=>$user));
            $found = array();
            foreach ($result['rows'] as $row) {
                if (!isset($row['version']) || $row['object'] !== 'cms_Domains:' . $id) continue;
                $found[$row['after'] ?? ''] = $row;
            }
            self::check($found[$name]['author'] === core_Users::getNick($user) && $found['CMS Alpha']['author'] === core_Users::getNick($user), 'First author');
            self::check($found['CMS Beta']['author'] === core_Users::getNick($editor) && $found['CMS Beta']['before'] === 'CMS Alpha'
                && $found['CMS Beta']['date'] === $domains->fetchField($id, 'changeModifiedOn'), 'Editor, time and values');
            if ($other) {
                $changes = change_Log::getRec($domains->getClassId(), $other->id, '*');
                self::check(count($changes['domain']->value) === 1 && $domains->fetchField($other->id, 'siteName') === $name
                    && $changes['homeTitle']->value[0]->value === $domains->fetchField($other->id, 'homeTitle'), 'Shared name only');
            }
            self::check(self::edit($domains, $id, array('homeTitle'=>'')), 'Clear title');
            $rows = seo_Analytics::compare($siteId, array('view'=>'changes'))['rows'];
            self::check(array_filter($rows, function ($row) {
                return ($row['before'] ?? null) === 'CMS Beta' && $row['after'] === '';
            }), 'Cleared title is visible');
            self::check(!array_filter($rows, function ($row) use ($id) {
                return strpos($row['object'], 'cms_Domains:') === 0 && $row['object'] !== 'cms_Domains:' . $id;
            }), 'Only the requested language');
        } finally {
            $domains->unloadPlugin(__CLASS__);
            $domains->dbTableName = $source;
            $log->dbTableName = $versions;
            $queue->setValue(null, $original);
            core_Users::exitSudo($sudo);
        }
        echo "PASS: domain history, CMS comparison and SEO command\n";
    }
}
