<?php


/**
 * Локални проверки с инсталиран textedit и потребител с право за редактиране.
 */
class textedit_tests_Sessions extends unit_Class
{
    const BUCKET = 'texteditTests';


    public function __construct()
    {
        if (!fileman_Buckets::fetchByName(self::BUCKET)) {
            cls::get('fileman_Buckets')->createBucket(self::BUCKET, 'Тест на текстов редактор', '', '4MB', 'user', 'user');
        }
    }


    public static function test_lockAndVersions($mvc)
    {
        $original = textedit_Text::BOM . "Заглавие\r\n\r\n";
        $fh = fileman::absorbStr($original, self::BUCKET, 'textedit.md', true);
        $open = self::request($fh, 'open', 'active');
        $token = $open['token'];
        expect($open['text'] === "Заглавие\n\n" && fileman_Files::isBeingEdited($fh), 'active lease');
        $locked = self::request($fh, 'open', 'locked');
        $check = self::request($fh, 'check', 'locked');
        expect(!isset($check['text']) && !isset($check['editor']), 'lock status only');
        expect(!empty($locked['ownTab']) === (bool) core_Users::isPowerUser(), 'own tab');
        expect(($locked['ownTab'] ?? false) === ($check['ownTab'] ?? false));
        self::request($fh, 'save', 'expired', 'another tab', 'wrong', 1);
        self::request($fh, 'close', 'expired', 'another tab');

        Mode::push('permanentKey', str::getRand());
        try {
            self::request($fh, 'ping', 'expired', $token);
        } finally {
            Mode::pop('permanentKey');
        }
        self::request($fh, 'ping', 'active', $token);
        $base = fileman_Files::fetchByFh($fh, 'dataId');
        expect(!fileman_Files::saveDraftVersion($fh, 'other', $base, $conflict) && $conflict === 'editing', 'draft blocked');

        self::request($fh, 'save', 'saved', $token, 'a', 1);
        self::request($fh, 'save', 'saved', $token, "б\n", 2);
        self::request($fh, 'save', 'saved', $token, "б\n", 2);
        self::request($fh, 'save', 'stale', $token, 'a', 1);
        self::request($fh, 'save', 'stale', $token, 'other', 2);
        expect(fileman_Files::getContent($fh) === textedit_Text::BOM . "б\r\n", 'exact bytes');
        expect(count(fileman_Versions::getList($fh)) === 2, 'one version per session');
        expect(fileman_Files::getContent($fh . '-1') === $original, 'original kept');
        $old = self::request($fh . '-1', 'open', 'historical');
        expect($old['version'] === 1);
        self::request($fh . '-1', 'check', 'denied');
        self::request($fh . '-1', 'save', 'denied', $token, 'old', 3);
        self::request($fh, 'close', 'closed', $token);
        self::request($fh, 'check', 'available');
        expect(!fileman_Files::isBeingEdited($fh), 'released');

        $next = self::request($fh, 'open', 'active');
        self::request($fh, 'close', 'expired', $token);
        self::request($fh, 'save', 'saved', $next['token'], '', 1);
        self::request($fh, 'close', 'closed', $next['token']);
        expect(count(fileman_Versions::getList($fh)) === 3, 'new session starts another version');
        expect(fileman_Files::getContent($fh) === textedit_Text::BOM, 'empty text with BOM');
    }


    public static function test_expiryAndConflict($mvc)
    {
        $fh = fileman::absorbStr('initial', self::BUCKET, 'expiry.md', true);
        $old = self::request($fh, 'open', 'active');
        $key = 'textedit_' . $fh;
        core_Permanent::set($key, core_Permanent::get($key), -2);
        self::request($fh, 'check', 'available');
        expect(!fileman_Files::isBeingEdited($fh), 'lease expired');
        $next = self::request($fh, 'open', 'active');
        self::request($fh, 'save', 'expired', $old['token'], 'old', 1);
        self::request($fh, 'ping', 'active', $next['token']);

        $id = fileman_Data::absorb('outside', 'string')->id ?? null;
        expect(fileman_Versions::saveData($fh, $id, 'external'));
        self::request($fh, 'save', 'changed', $next['token'], 'overwrite', 1);
        expect(fileman_Files::getContent($fh) === 'outside' && !fileman_Files::isBeingEdited($fh), 'conflict kept');
    }


    public static function test_content($mvc)
    {
        $fh = fileman::absorbStr(iconv('UTF-8', 'Windows-1251', "Проба\r\n"), self::BUCKET, 'encoding.md', true);
        $open = self::request($fh, 'open', 'active');
        expect($open['encoding'] === 'Windows-1251' && $open['text'] === "Проба\n");
        self::request($fh, 'save', 'encoding', $open['token'], '😀', 1);
        $limit = min(textedit_Setup::get('MAX_SIZE'), fileman_Buckets::fetchField(fileman_Buckets::fetchByName(self::BUCKET), 'maxSize'));
        self::request($fh, 'save', 'size', $open['token'], str_repeat('a', $limit + 1), 2);
        self::request($fh, 'save', 'saved', $open['token'], "Запис\n", 3);
        self::request($fh, 'close', 'closed', $open['token']);
        expect(fileman_Files::getContent($fh) === iconv('UTF-8', 'Windows-1251', "Запис\r\n"));

        $file = clone fileman_Files::fetchByFh($fh);
        $file->dangerRate = 1;
        expect(!textedit_Sessions::canOpen($file), 'blocked file');
        $file->dangerRate = null;
        $file->name = 'test.pdf';
        expect(!textedit_Sessions::canOpen($file), 'unsupported extension');
        $file->name = 'test.md';
        $file->state = 'rejected';
        expect(!textedit_Sessions::canOpen($file), 'rejected file');

        $binary = fileman::absorbStr("x\0y", self::BUCKET, 'binary.md', true);
        self::request($binary, 'open', 'binary');
        $mixed = fileman::absorbStr("a\r\nb\nc\n", self::BUCKET, 'mixed.md', true);
        $open = self::request($mixed, 'open', 'active');
        expect($open['text'] === "a\r\nb\nc\n" && $open['mixedEol'] === "\n");
        self::request($mixed, 'save', 'saved', $open['token'], "a\r\nB\nc\n", 1);
        self::request($mixed, 'close', 'closed', $open['token']);
        expect(fileman_Files::getContent($mixed) === "a\r\nB\nc\n");
        expect(!fileman_Files::isBeingEdited($binary) && !fileman_Files::isBeingEdited($mixed));
    }


    private static function request($fh, $action, $expected, $token = null, $text = null, $seq = null)
    {
        $result = textedit_Sessions::handle($fh, compact('action', 'token', 'text', 'seq'));
        expect($result['status'] === $expected, $action, $expected, $result['status']);
        expect(($expected === 'active' && $action === 'open') === isset($result['token']), 'token only for the writer');

        return $result;
    }
}
