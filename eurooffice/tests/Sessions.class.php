<?php


/**
 * Клас 'eurooffice_tests_Sessions' - тестове на подписа и записа от редактора
 *
 *
 * @category  vendors
 * @package   tests
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class eurooffice_tests_Sessions extends unit_Class
{
    /**
     * Името на кофата
     */
    public static $bucket = 'tests';


    public function __construct()
    {
        cls::get('fileman_Buckets')->createBucket(self::$bucket, 'Тестови файлове', null, null, 'user', 'user');
    }


    /**
     * Подписът се приема само непроменен и със същата тайна
     */
    public static function test_jwt($mvc)
    {
        $data = array('key' => 'e-abc', 'status' => 2, 'title' => 'Оферта.docx', 'url' => 'http://x/y?a=1&b=2');
        $token = eurooffice_Jwt::encode($data, 'secret-1');

        self::check(eurooffice_Jwt::decode($token, 'secret-1') === $data, 'round trip');
        self::check(eurooffice_Jwt::decode($token, 'secret-2') === null, 'other secret refused');
        self::check(eurooffice_Jwt::decode($token, '') === null, 'empty secret refused');

        list($head, $body, $sign) = explode('.', $token);
        $other = rtrim(strtr(base64_encode(json_encode(array('key' => 'e-abc', 'status' => 6))), '+/', '-_'), '=');
        self::check(eurooffice_Jwt::decode("{$head}.{$other}.{$sign}", 'secret-1') === null, 'changed data refused');

        $none = rtrim(strtr(base64_encode(json_encode(array('alg' => 'none'))), '+/', '-_'), '=');
        self::check(eurooffice_Jwt::decode("{$none}.{$body}.", 'secret-1') === null, 'alg none refused');
        self::check(eurooffice_Jwt::decode('abc', 'secret-1') === null, 'garbage refused');
        foreach (array(array('exp' => time() - 1), array('nbf' => time() + 60), array('exp' => null)) as $invalid) {
            $token = eurooffice_Jwt::encode($invalid + $data, 'secret-1');
            self::check(eurooffice_Jwt::decode($token, 'secret-1') === null, 'invalid time refused');
        }
    }


    /**
     * Данните идват от подписа - в тялото или в заглавката, като „payload“
     */
    public static function test_readCallback($mvc)
    {
        $data = array('key' => 'e-abc', 'status' => 6, 'url' => 'http://eo/file');

        $body = json_encode(array('key' => 'e-abc', 'status' => 2, 'token' => eurooffice_Jwt::encode($data, 's')));
        self::check(eurooffice_Sessions::readCallback($body, '', 's') === $data, 'token in body; data from the token');

        $header = 'Bearer ' . eurooffice_Jwt::encode(array('payload' => $data), 's');
        self::check(eurooffice_Sessions::readCallback(json_encode($data), $header, 's') === $data, 'token in header');

        self::check(eurooffice_Sessions::readCallback(json_encode($data), '', 's') === null, 'no token refused');
        self::check(eurooffice_Sessions::readCallback(json_encode($data), $header, 'other') === null, 'wrong secret refused');
    }


    /**
     * Една сесия на редактора е една версия; след затваряне - нова сесия
     */
    public static function test_session($mvc)
    {
        $fh = fileman::absorbStr(self::docx(), self::$bucket, 'eurooffice-test.docx');
        $fRec = fileman_Files::fetchByFh($fh);

        // Отварящите по едно и също време са в една сесия
        $s = eurooffice_Sessions::forceSession($fRec);
        self::check($s->docKey == eurooffice_Sessions::forceSession($fRec)->docKey, 'same session for the same data');

        // Самото отваряне не е авторство
        self::check(eurooffice_Sessions::processCallback($s, array('status' => 1, 'users' => array('1'))), 'status 1 accepted');
        self::check(empty($s->authors), 'no author on connect');
        self::check(fileman_Versions::count(array("#fileHnd = '[#1#]'", $fh)) == 0, 'no version on connect');

        // Два записа в сесията: една нова версия
        $risky = self::docx();
        $marked = fileman_Files::fetchByFh(fileman::absorbStr($risky, self::$bucket, 'eurooffice-risk.docx'));
        $marked->dangerRate = 0.000001;
        fileman_Files::save($marked, 'dangerRate');
        self::check(!eurooffice_Sessions::saveContent($s, $risky, array(1)), 'content with a virus risk refused');
        self::check(fileman_Versions::count(array("#fileHnd = '[#1#]'", $fh)) == 0, 'refusal did not create a version');
        eurooffice_Sessions::saveContent($s, self::docx(), array(1));
        $v = $s->versionId;
        eurooffice_Sessions::saveContent($s, self::docx(), array(1));
        self::check($v && $s->versionId == $v, 'saves in one session update one version');
        self::check(fileman_Versions::fetch($v)->version == 2, 'the original is version 1');
        self::check(fileman_Files::fetchByFh($fh, 'dataId') == $s->dataId, 'file has the last save');
        self::save($s);

        // Отваряне след запис с Ctrl+S: същата сесия, защото данните са нейните
        $fRec = fileman_Files::fetchByFh($fh);
        self::check(eurooffice_Sessions::forceSession($fRec)->docKey == $s->docKey, 'reopen after force save joins the session');

        // Затворен без промени: следващото отваряне е нова сесия и нова версия
        self::check(eurooffice_Sessions::processCallback($s, array('status' => 4)), 'status 4 accepted');
        self::check(eurooffice_Sessions::fetch($s->id)->state == 'closed', 'status 4 closes the session');
        $s2 = eurooffice_Sessions::forceSession($fRec);
        self::check($s2->docKey != $s->docKey, 'new session after close');
        eurooffice_Sessions::saveContent($s2, self::docx(), array(1));
        self::check(fileman_Versions::fetch($s2->versionId)->version == 3, 'new session makes a new version');

        // Друго съдържание на файла: сесията със старите данни не се ползва
        fileman_Versions::saveData($fh, fileman_Data::absorb(self::docx(), 'string')->id, 'outside');
        $s3 = eurooffice_Sessions::forceSession(fileman_Files::fetchByFh($fh));
        self::check($s3->docKey != $s2->docKey, 'stale session not reused');
        eurooffice_Sessions::processCallback($s2, array('status' => 4));
        eurooffice_Sessions::processCallback($s3, array('status' => 4));
    }


    /**
     * Авторството се установява от подписаните промени, поотделно за всеки вход
     */
    public static function test_authors($mvc)
    {
        $fh = fileman::absorbStr(self::docx(), self::$bucket, 'eurooffice-authors.docx');
        $session = eurooffice_Sessions::forceSession(fileman_Files::fetchByFh($fh));
        try {
            $key = $session->docKey ?? '';
            $member = eurooffice_Access::current();
            $actor = eurooffice_Access::actor($key, $member);
            $uid = (int) core_Users::getCurrent();
            $other = eurooffice_Access::actor($key, array('userId' => $uid, 'login' => 'another-login'));
            self::check($actor !== $other && isset($session->members[$actor]), 'separate logins');
            $session->members[$other] = $member;
            $session->members[$other]['until'] = time() - 1;
            $data = array('users' => array($actor));
            $expected = array($uid => $uid);
            self::check(eurooffice_Sessions::getAuthors($session, $data) === $expected, 'only confirmed writer');
            self::check(!eurooffice_Sessions::getAuthors($session, array('users' => array('unknown'))), 'unknown writer refused');
            self::check(!eurooffice_Sessions::getAuthors($session, array('users' => array($other))), 'expired writer refused');

            $change = array('user' => array('id' => $other));
            $data['history']['changes'] = array($change);
            self::check(!eurooffice_Sessions::getAuthors($session, $data, $history), 'new change by expired login refused');
            $session->members[$other] = array('saved' => $history[$other] ?? '');
            self::check(eurooffice_Sessions::getAuthors($session, $data) === $expected, 'previously saved history allowed');
            $data['history']['changes'][] = $change;
            self::check(!eurooffice_Sessions::getAuthors($session, $data), 'subsequent change by expired login refused');
        } finally {
            eurooffice_Sessions::processCallback($session, array('status' => 4));
        }
    }


    /**
     * Изоставеният редактор не блокира нова редакция или запис на чернова
     */
    public static function test_expiry($mvc)
    {
        $fh = fileman::absorbStr(self::docx(), self::$bucket, 'eurooffice-expiry.docx');
        $file = fileman_Files::fetchByFh($fh);
        $session = eurooffice_Sessions::forceSession($file);
        try {
            $rejected = clone $file;
            $rejected->state = 'rejected';
            self::check(!eurooffice_Sessions::canOpen($rejected), 'withdrawn file refused');
            self::check(!empty($session->lastSeenOn) && fileman_Files::isBeingEdited($fh), 'active lease');
            $oldKey = $session->docKey ?? '';
            $oldId = (int) ($session->id ?? 0);
            $actor = eurooffice_Access::actor($oldKey, eurooffice_Access::current());
            $session->members[$actor]['until'] = time() - 1;
            eurooffice_Sessions::save($session, 'members');
            self::check(!fileman_Files::isBeingEdited($fh), 'released without waiting for cron');
            $late = array('status' => 6, 'users' => array($actor), 'url' => 'https://example.invalid/late');
            self::check(!eurooffice_Sessions::processCallback($session, $late), 'late save refused');
            $session = eurooffice_Sessions::forceSession($file);
            $old = eurooffice_Sessions::fetch($oldId, '*', false);
            self::check(($session->docKey ?? '') !== $oldKey && ($old->state ?? '') === 'closed' && empty($old->members), 'fresh session');
            self::check(!eurooffice_Sessions::processCallback($old, $late), 'closed session cannot save');
            self::check(fileman_Versions::count(array("#fileHnd = '[#1#]'", $fh)) == 0, 'no late version');
        } finally {
            eurooffice_Sessions::processCallback($session, array('status' => 4));
        }
    }


    /**
     * Външна промяна при отворен редактор - последващите записи отиват в отделно копие
     */
    public static function test_conflict($mvc)
    {
        $fh = fileman::absorbStr(self::docx(), self::$bucket, 'eurooffice-conflict.docx');
        $file = fileman_Files::fetchByFh($fh);
        $session = eurooffice_Sessions::forceSession($file);
        $users = array(core_Users::getCurrent());
        $copy = null;
        Mode::push('preventNotifications', true);
        try {
            self::check(!eurooffice_Sessions::processCallback($session, array('status' => 2)) && ($session->state ?? null) === 'active', 'a missing download cannot confirm a save');
            $outside = self::docx();
            $dataId = fileman_Data::absorb($outside, 'string')->id ?? null;
            $reason = null;
            $res = fileman_Versions::saveData($fh, $dataId, null, $users, $file->dataId ?? null, $reason);
            self::check(!$res && $reason === 'editing', 'draft cannot overwrite an open editor');
            fileman_Versions::saveData($fh, $dataId, 'external');
            $local = self::docx();
            self::check(eurooffice_Sessions::saveContent($session, $local, $users), 'recovered');
            $copy = $session->conflictFh ?? null;
            self::check($copy && $copy !== $fh && fileman_Files::extractStr($copy) === $local, 'separate recovery file');
            eurooffice_Sessions::processCallback($session, array('status' => 1));
            self::check(!fileman_Files::isBeingEdited($fh) && fileman_Files::isBeingEdited($copy), 'only the copy is still being edited');
            $final = self::docx();
            self::check(eurooffice_Sessions::saveContent($session, $final, $users), 'second save');
            self::check(($session->conflictFh ?? null) === $copy && fileman_Files::extractStr($copy) === $final, 'same recovery file');
            self::check(fileman_Files::extractStr($fh) === $outside, 'external change kept');
        } finally {
            Mode::pop('preventNotifications');
            eurooffice_Sessions::processCallback($session, array('status' => 4));
        }
        self::check(!fileman_Files::isBeingEdited($copy), 'copy released on close');
    }


    /** Преоценка на връзката при закъснял сигнал и при смяна на съдържанието. */
    public static function test_source($mvc)
    {
        $bytes = self::docx();
        $fh = fileman::absorbStr($bytes, self::$bucket, 'eurooffice-source.docx');
        $file = fileman_Files::fetchByFh($fh);
        $member = eurooffice_Access::current(true);
        $ticket = eurooffice_Access::sourceTicket($file, $member);
        $download = eurooffice_Access::openSource($ticket);
        self::check($download && stream_get_contents($download['stream']) === $bytes, 'source bytes');
        if ($download) {
            fclose($download['stream']);
        }
        $expired = array('until' => time() - 1) + $member;
        self::check(!eurooffice_Access::openSource(eurooffice_Access::sourceTicket($file, $expired)), 'expired login');
        self::check(!eurooffice_Access::openSource(str_repeat('0', 48)), 'unknown source');

        fileman_Versions::saveData($fh, fileman_Data::absorb(self::docx(), 'string')->id, 'source-test');
        self::check(!eurooffice_Access::openSource($ticket), 'changed source');
        $file = fileman_Files::fetchByFh($fh);
        $ticket = eurooffice_Access::sourceTicket($file, $member);
        $file->dangerRate = 0.000001;
        fileman_Files::save($file, 'dangerRate');
        self::check(!eurooffice_Access::openSource($ticket), 'positive risk after issuing the ticket');
    }


    /** Картинката се дава само с връзка за картинка, а другите файлове не могат да се вмъкнат. */
    public static function test_insertImage($mvc)
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $image = fileman_Files::fetchByFh(fileman::absorbStr($bytes, self::$bucket, 'eurooffice-image.png'));
        $doc = fileman_Files::fetchByFh(fileman::absorbStr(self::docx(), self::$bucket, 'eurooffice-image.docx'));
        $member = eurooffice_Access::current(true);

        self::check(eurooffice_Sessions::canInsertImage($image), 'image accepted');
        self::check(!eurooffice_Sessions::canInsertImage($doc), 'document refused as an image');
        $rejected = clone $image;
        $rejected->state = 'rejected';
        self::check(!eurooffice_Sessions::canInsertImage($rejected), 'withdrawn image refused');

        $data = eurooffice_Sessions::getImageData($image, 'fill', $member);
        $signed = eurooffice_Jwt::decode($data['token'], eurooffice_Setup::get('SECRET'));
        self::check($data['c'] === 'fill' && $data['images'][0]['fileType'] === 'png', 'image parameters');
        self::check(($signed['images'] ?? null) === $data['images'] && ($signed['exp'] ?? 0) === $member['until'], 'signed parameters');
        $other = eurooffice_Sessions::getImageData($image, 'unknown', $member);
        self::check($other['c'] === 'add', 'unknown command replaced');

        self::check(preg_match('/[a-f0-9]{48}/', $data['images'][0]['url'], $match), 'ticket in the address');
        $download = eurooffice_Access::openSource($match[0] ?? '');
        self::check($download && stream_get_contents($download['stream']) === $bytes, 'image bytes');
        if ($download) {
            fclose($download['stream']);
        }
        self::check(!eurooffice_Access::openSource(eurooffice_Access::sourceTicket($image, $member)), 'image refused as a document source');
        self::check(!eurooffice_Access::openSource(eurooffice_Access::sourceTicket($doc, $member, true)), 'document refused as an image source');
        $expired = array('until' => time() - 1) + $member;
        self::check(!eurooffice_Access::openSource(eurooffice_Access::sourceTicket($image, $expired, true)), 'expired login');
    }


    /**
     * Подписани настройки; старата версия е само за четене, без обратно извикване
     */
    public static function test_editorConfig($mvc)
    {
        $fh = fileman::absorbStr(self::docx(), self::$bucket, 'eurooffice-test.docx');
        fileman_Versions::saveData($fh, fileman_Data::absorb(self::docx(), 'string')->id, 'config-test');

        $edit = eurooffice_Sessions::getEditorConfig(fileman_Files::fetchByFh($fh), true);
        $token = $edit['token'];
        unset($edit['token']);
        self::check(eurooffice_Jwt::decode($token, eurooffice_Setup::get('SECRET')) == $edit, 'config is signed');
        self::check(($edit['exp'] ?? 0) > time() && $edit['exp'] <= time() + eurooffice_Access::TIMEOUT, 'short-lived configuration');
        self::check($edit['editorConfig']['mode'] == 'edit' && !empty($edit['editorConfig']['callbackUrl']), 'edit config');
        self::check($edit['documentType'] == 'word', 'document type');
        $custom = $edit['editorConfig']['customization'] ?? array();
        self::check(($custom['macros'] ?? true) === false && ($custom['macrosMode'] ?? '') === 'disable', 'signed macro settings');

        $view = eurooffice_Sessions::getEditorConfig(fileman_Files::fetchByFh($fh . '-1'), false);
        self::check($view['editorConfig']['mode'] == 'view' && !isset($view['editorConfig']['callbackUrl']), 'old version is read only');
        self::check($view['document']['key'] != $edit['document']['key'], 'version has its own key');
        self::check(!eurooffice_Sessions::canEdit(fileman_Files::fetchByFh($fh . '-1')), 'old version cannot be edited');
        $session = eurooffice_Sessions::fetch(array("#docKey = '[#1#]'", $edit['document']['key']));
        eurooffice_Sessions::processCallback($session, array('status' => 4));
    }


    /** Изборът на бланка ползва текущите данни и не променя записаните настройки. */
    public static function test_wordTemplate($mvc)
    {
        $bucket = fileman_Buckets::fetchByName('euroofficeWordTemplates');
        $fh = fileman::absorbStr(self::docx(), self::$bucket, 'template.docx');
        $source = fileman_Files::fetchByFh($fh);
        $conf = eurooffice_Setup::getConfig();
        $saved = $conf->_data;
        $stop = core_ObjectConfiguration::$stopInvoke;
        try {
            core_ObjectConfiguration::$stopInvoke = true;
            $conf->_data['EUROOFFICE_URL'] = 'https://office.example.com';
            $conf->_data['EUROOFFICE_EXTENSIONS'] = 'docx,xlsx';
            $conf->_data['EUROOFFICE_WORD_TEMPLATE'] = $fh;
            $templates = fileman_Blanks::templates($bucket, 'placeFile_body');
            self::check(array_keys($templates) === array('docx'), 'only the permitted format');
            self::check($templates['docx']->dataId == $source->dataId && $templates['docx']->size == $source->fileLen, 'custom template');

            $newId = fileman_Data::absorb(self::docx(), 'string')->id;
            fileman_Versions::saveData($fh, $newId, 'template-edit');
            self::check(eurooffice_Sessions::getWordTemplateData()->id == $newId, 'latest template version');
            $text = fileman::absorbStr('text', self::$bucket, 'template.txt');
            foreach (array('', $text) as $invalid) {
                $conf->_data['EUROOFFICE_WORD_TEMPLATE'] = $invalid;
                $template = fileman_Blanks::templates($bucket, 'placeFile_body')['docx'];
                self::check(!$template->dataId && $template->path === getFullPath('fileman/tpl/blank/blank.docx'), 'built-in template');
            }
        } finally {
            $conf->_data = $saved;
            core_ObjectConfiguration::$stopInvoke = $stop;
        }
    }


    /**
     * Преводът трябва да остави HTML на редактора и диалога за запис непокътнат
     */
    public static function test_editorTemplate($mvc)
    {
        foreach (array('bg', 'en') as $lg) {
            core_Lg::push($lg);
            try {
                $tpl = getTplFromFile('eurooffice/tpl/Editor.shtml');
                $tpl->replace(eurooffice_Sessions::FRAME_ID, 'FRAME_ID');
                $tpl->replace('/check', 'CHECK_URL');
                $tpl->replace(eurooffice_Access::TIMEOUT, 'TIMEOUT');
                $html = $tpl->getContent();
                self::check(strpos($html, 'data-check="/check" data-timeout="' . eurooffice_Access::TIMEOUT . '"') !== false, "session check ({$lg})");
                self::check(strpos($html, '<div id="' . eurooffice_Sessions::FRAME_ID . '"></div>') !== false, "editor frame ({$lg})");
                self::check(strpos($html, '<div id="eurooffice-saveas"') !== false && strpos($html, '<button type="button" class="ok">') !== false, "save dialog ({$lg})");
            } finally {
                core_Lg::pop();
            }
        }
    }


    /**
     * Липсващите зависимости при инсталиране; мрежовите случаи - само ако настроеният сървър работи
     */
    public static function test_dependencies($mvc)
    {
        $Setup = cls::get('eurooffice_Setup');
        $saved = array();
        foreach (array('URL', 'BGERP_URL', 'SECRET') as $name) {
            $saved['EUROOFFICE_' . $name] = eurooffice_Setup::get($name);
        }
        $set = function ($data) {
            core_Packs::setConfig('eurooffice', $data);
        };

        try {
            $online = $saved['EUROOFFICE_URL'] && !countR($Setup->getMissingDependencies());

            // Без адрес: указания за сървъра с генерирана тайна
            $set(array('EUROOFFICE_URL' => '', 'EUROOFFICE_SECRET' => ''));
            $missing = $Setup->getMissingDependencies();
            $secret = eurooffice_Setup::get('SECRET');
            self::check(array_keys($missing) == array('server') && strlen($secret) == 32, 'no address: server item, secret generated');
            self::check(strpos($missing['server']['commands'], 'JWT_SECRET=' . $secret) !== false, 'command has the secret');
            self::check(preg_match("/NODE_CONFIG='([^']+)'/", $missing['server']['commands'], $match), 'outbound request configuration');
            $rules = json_decode($match[1], true)['externalRequest'] ?? array();
            $paths = array();
            foreach (array('source' => 'ticket', 'callback' => 'key') as $action => $param) {
                $url = eurooffice_Sessions::toServerUrl(toUrl(array('eurooffice_Sessions', $action, $param => 'demo'), 'absolute'));
                $paths[] = explode('?', $url, 2)[0];
            }
            self::check(($rules['directIfIn']['allowList'] ?? null) === $paths, 'only source and callback');
            self::check(($rules['directIfIn']['jwtToken'] ?? null) === false && ($rules['action']['allow'] ?? null) === false,
                'deny other requests with or without a signature');
            self::check($missing['server']['fields'] == 'EUROOFFICE_URL,EUROOFFICE_BGERP_URL', 'address fields');
            self::check(strpos((string) $Setup->checkConfig(), 'адресът') !== false, 'list check without requests');

            // Адресът на Euro-Office, въведен и за bgERP
            $set(array('EUROOFFICE_URL' => 'https://office.example.com/', 'EUROOFFICE_BGERP_URL' => 'https://office.example.com'));
            self::check(array_keys($Setup->getMissingDependencies()) == array('address'), 'same address for both');

            if (!$online) {

                return;
            }

            $set($saved);
            self::check(!countR($Setup->getMissingDependencies()) && $Setup->checkConfig(true) === null, 'working server: nothing missing');

            $set(array('EUROOFFICE_SECRET' => 'wrong-' . str::getRand()));
            self::check(array_keys($Setup->getMissingDependencies()) == array('secret'), 'other secret');

            $set(array('EUROOFFICE_SECRET' => $saved['EUROOFFICE_SECRET'], 'EUROOFFICE_URL' => 'http://bgerp.localhost/'));
            self::check(array_keys($Setup->getMissingDependencies()) == array('server'), 'address of something else');

            $set(array('EUROOFFICE_URL' => $saved['EUROOFFICE_URL'], 'EUROOFFICE_BGERP_URL' => 'http://nosuchhost.invalid/'));
            self::check(array_keys($Setup->getMissingDependencies()) == array('reach'), 'server cannot reach bgERP');
        } finally {
            $set($saved);
        }
    }


    /**
     * Кои файлове се отварят и как
     */
    public static function test_docType($mvc)
    {
        self::check(eurooffice_Sessions::getDocType('docx') == 'word', 'docx');
        self::check(eurooffice_Sessions::getDocType('ods') == 'cell', 'ods');
        self::check(eurooffice_Sessions::getDocType('pptx') == 'slide', 'pptx');
        self::check(eurooffice_Sessions::getDocType('pdf') === null, 'pdf');
    }


    /** Минимален документ с уникално съдържание за всеки запис. */
    private static function docx()
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        try {
            $zip = new ZipArchive();
            expect($zip->open($path, ZipArchive::OVERWRITE) === true);
            $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
            $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
                . '<w:body><w:p><w:r><w:t>' . str::getRand() . '</w:t></w:r></w:p></w:body></w:document>');
            $zip->close();

            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }


    private static function save($rec)
    {
        eurooffice_Sessions::save($rec, 'editors,state,dataId,versionId,lastSaveOn');
    }


    private static function check($condition, $message)
    {
        ut::expectEqual($condition ? 'OK' : $message, 'OK');
    }
}
