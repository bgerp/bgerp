<?php


/**
 * Run only with two dedicated products in a test database. The test retains its file history.
 * php index.php APP prodfiles_tests_Registry run USER_ID PRODUCT_ID OTHER_PRODUCT_ID
 */
class prodfiles_tests_Registry
{
    private static function check($ok, $message)
    {
        if (!$ok) {
            throw new RuntimeException($message);
        }
    }


    public function cli_Run()
    {
        global $argv;
        $userId = (int) ($argv[4] ?? 0);
        $first = (int) ($argv[5] ?? 0);
        $second = (int) ($argv[6] ?? 0);
        self::check($userId > 0 && $first > 0 && $second > 0 && $first !== $second, 'Supply a test user and two different test product IDs');
        self::check(prodfiles_Files::isEnabled() && core_Users::fetch($userId), 'Install prodfiles and select a valid user');
        $sudo = core_Users::sudo($userId);
        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        try {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $this->checkVersions($first, $second);
        } finally {
            $_SERVER['REQUEST_METHOD'] = $method;
            core_Users::exitSudo($sudo);
        }
        echo "prodfiles: registry checks passed\n";
    }


    private static function uploadForm($files, $params)
    {
        Request::push($params + array('Cmd' => 'save'), 'prodfilesTest');
        try {
            $data = (object) array('action' => 'manage');
            $files->prepareEditForm($data);
            $form = $data->form;
            $files->requireRightFor('add', $form->rec);
            $form->input();
            $files->invoke('AfterInputEditForm', array($form));

            return $form;
        } finally {
            Request::pop('prodfilesTest');
        }
    }


    private static function upload($files, $params)
    {
        $form = self::uploadForm($files, $params);
        self::check($form->isSubmitted(), 'Upload failed: ' . implode(',', array_keys($form->errors ?? array())));
        $files->requireRightFor('add', $form->rec);
        $id = $files->save($form->rec);
        self::check($id, 'File not saved');

        return $files->fetch($id);
    }


    private function checkVersions($first, $second)
    {
        $products = cls::get('cat_Products');
        $files = cls::get('prodfiles_Files');
        foreach (array($first, $second) as $id) {
            $product = $products->fetch($id);
            self::check($product && $products->haveRightFor('single', $product), 'Select accessible test products');
        }
        $stamp = bin2hex(random_bytes(5));
        $types = array('Registry test drawing', 'Registry test specification');
        $group = array('classId' => $products->getClassId(), 'objectId' => $first, 'detail' => $stamp, 'typeName' => $types[0]);
        $ids = array();
        try {
            foreach ($types as $name) {
                $before = prodfiles_FileTypes::fetchByName($name);
                $id = prodfiles_FileTypes::force($name);
                $type = prodfiles_FileTypes::fetch($id);
                $ids[$id] = $before->state ?? 'closed';
                self::check(($type->rejectOld ?? '') === 'ask', 'Test types must use the ask policy');
                prodfiles_FileTypes::save((object) array('id' => $id, 'state' => 'active'), 'state');
            }
            $handles = array();
            foreach (range(1, 4) as $n) {
                $handles[$n] = fileman_Files::absorbStr("Part $stamp, revision $n", prodfiles_Files::BUCKET, "part-$stamp-$n.txt");
            }
            $v1 = self::upload($files, array('files' => $handles[1]) + $group);
            self::check((int) ($v1->version ?? 0) === 1 && ($v1->state ?? '') === 'draft', 'Initial draft');
            self::check($files->haveRightFor('activate', $v1) && prodfiles_Files::activate($v1), 'Activate the first version');
            $again = self::uploadForm($files, array('files' => $handles[1], 'rejectOld' => 'no') + $group);
            self::check($again->gotErrors('files'), 'Duplicate file accepted');
            $v2 = self::upload($files, array('files' => $handles[2], 'rejectOld' => 'no') + $group);
            self::check((int) ($v2->version ?? 0) === 2 && $files->fetchField($v1->id, 'state') === 'active', 'Keep the earlier version');

            $others = array();
            foreach (array('objectId' => $second, 'typeName' => $types[1], 'detail' => $stamp . 'B', 'ink' => 'B') as $field => $value) {
                $other = self::upload($files, array('files' => $handles[1], $field => $value) + $group);
                self::check((int) ($other->version ?? 0) === 1, 'Independent versions for ' . $field);
                $others[] = $other->id;
            }
            $v3 = self::upload($files, array('files' => $handles[3], 'rejectOld' => 'yes') + $group);
            self::check((int) ($v3->version ?? 0) === 3 && $files->fetchField($v1->id, 'state') === 'rejected'
                && $files->fetchField($v2->id, 'state') === 'rejected', 'Withdraw previous versions');
            foreach ($others as $id) {
                self::check($files->fetchField($id, 'state') === 'draft', 'Unrelated version changed');
            }
            self::check($files->reject($v3), 'Withdraw the latest draft');
            $v4 = self::upload($files, array('files' => $handles[4]) + $group);
            self::check((int) ($v4->version ?? 0) === 4, 'Withdrawn version number reused');
            self::check($files->restore($v2->id) && $files->fetchField($v2->id, 'state') === 'draft', 'Restore a draft');
        } finally {
            foreach ($ids as $id => $state) {
                prodfiles_FileTypes::save((object) array('id' => $id, 'state' => $state), 'state');
            }
        }
    }
}
