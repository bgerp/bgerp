<?php


/**
 * Клас 'fileman_tests_Versions' - тестове на версиите на файловете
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
class fileman_tests_Versions extends unit_Class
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
     * Нова версия, обновяване на текущата и правилата за сесия и 4 часа
     *
     * @param fileman_Versions $mvc
     */
    public static function test_saveData($mvc)
    {
        $fh = self::newFile();
        $original = fileman_Files::fetchByFh($fh, 'dataId');
        
        // Без промяна няма нова версия
        $id = fileman_Versions::saveData($fh, $original);
        self::check($id && self::countVersions($fh) == 1, 'unchanged data makes no version');
        
        // Първата промяна пази оригинала като версия 1
        $d1 = self::dataId();
        $v2 = fileman_Versions::saveData($fh, $d1);
        $first = fileman_Versions::fetch(array("#fileHnd = '[#1#]' AND #version = 1", $fh));
        self::check($first->dataId == $original && $first->to, 'original kept as closed version 1');
        self::check(fileman_Versions::fetch($v2)->version == 2, 'first change is version 2');
        self::check(fileman_Files::fetchByFh($fh, 'dataId') == $d1, 'file points to the new data');
        self::check(fileman_Files::fetchByFh($fh, 'fileLen') == fileman_Data::fetch($d1)->fileLen, 'file size follows the data');
        
        // Скоро след нея без сесия: обновява същата версия
        $d2 = self::dataId();
        self::check(fileman_Versions::saveData($fh, $d2) == $v2, 'change within 4 hours updates the version');
        self::check(fileman_Versions::fetch($v2)->dataId == $d2 && self::countVersions($fh) == 2, 'updated in place');
        
        // Друга сесия: нова версия; следващите записи в нея я обновяват
        $v3 = fileman_Versions::saveData($fh, self::dataId(), 'session-a');
        self::check($v3 != $v2 && fileman_Versions::fetch($v3)->version == 3, 'new session makes a new version');
        $d4 = self::dataId();
        self::check(fileman_Versions::saveData($fh, $d4, 'session-a') == $v3, 'same session updates its version');
        
        // Над 4 часа от последната редакция: нова версия и в същата сесия
        $rec = fileman_Versions::fetch($v3);
        $rec->editedOn = dt::addSecs(-fileman_Versions::NEW_VERSION_AFTER - 60);
        fileman_Versions::save($rec, 'editedOn');
        $v4 = fileman_Versions::saveData($fh, self::dataId(), 'session-a');
        self::check($v4 != $v3 && fileman_Versions::fetch($v4)->version == 4, 'edit after 4 hours makes a new version');
        self::check(fileman_Versions::fetch($v3)->dataId == $d4 && fileman_Versions::fetch($v3)->to, 'previous version closed with its data');
        
        // Само текущата е без „до“
        $open = fileman_Versions::count(array("#fileHnd = '[#1#]' AND #to IS NULL", $fh));
        self::check($open == 1, 'one current version');
    }
    
    
    /**
     * Два записа от една основа не могат да се презапишат, дори номерът на версията да е същият
     */
    public static function test_concurrentSave($mvc)
    {
        $fh = self::newFile();
        $base = self::dataId();
        $id = fileman_Versions::saveData($fh, $base);
        $next = self::dataId();
        $reason = null;
        self::check(fileman_Versions::saveData($fh, $next, null, null, $base, $reason) == $id && !$reason, 'same version, new data');
        $result = fileman_Versions::saveData($fh, self::dataId(), null, null, $base, $reason);
        self::check(!$result && $reason === 'changed', 'stale save refused');
        self::check(fileman_Files::fetchByFh($fh, 'dataId') == $next && self::countVersions($fh) == 2, 'winner unchanged');
    }


    /**
     * Данни, сменени извън версиите, стават отделна версия
     *
     * @param fileman_Versions $mvc
     */
    public static function test_externalChange($mvc)
    {
        $fh = self::newFile();
        $v2 = fileman_Versions::saveData($fh, self::dataId());
        
        $fRec = fileman_Files::fetchByFh($fh);
        $fRec->dataId = $external = self::dataId();
        fileman_Files::save($fRec, 'dataId');
        
        $id = fileman_Versions::saveData($fh, self::dataId());
        $v3 = fileman_Versions::fetch(array("#fileHnd = '[#1#]' AND #version = 3", $fh));
        self::check($v3 && $v3->dataId == $external && $v3->to, 'external data kept as version 3');
        self::check(fileman_Versions::fetch($id)->version == 4, 'the change is version 4');
        self::check(fileman_Versions::fetch($v2)->to, 'version 2 closed');
    }
    
    
    /**
     * Версия към даден момент
     *
     * @param fileman_Versions $mvc
     */
    public static function test_fetchByTime($mvc)
    {
        $fh = self::newFile();
        self::check(fileman_Versions::fetchByTime($fh, dt::now()) === null, 'file without versions has none');
        
        self::legacyRec($fh, fileman_Files::fetchByFh($fh, 'dataId'), '2020-01-01 00:00:00', '2021-01-01 00:00:00', '0.1');
        self::legacyRec($fh, self::dataId(), '2021-01-01 00:00:00', '2022-01-01 00:00:00', '0.2');
        self::setFileData($fh, self::dataId());
        fileman_Versions::convertLegacy($fh);
        
        self::check(fileman_Versions::fetchByTime($fh, '2020-06-01 00:00:00')->version == 1, 'time in version 1');
        self::check(fileman_Versions::fetchByTime($fh, '2021-06-01 00:00:00')->version == 2, 'time in version 2');
        self::check(fileman_Versions::fetchByTime($fh, '2022-01-01 00:00:00')->version == 2, 'the second of a change sees the previous version');
        self::check(fileman_Versions::fetchByTime($fh, '2022-01-01 00:00:01')->version == 3, 'after the change: the current version');
        self::check(fileman_Versions::fetchByTime($fh, '2019-01-01 00:00:00')->version == 1, 'time before the file sees version 1');
    }
    
    
    /**
     * Момент, към който документът вижда файловете си
     *
     * @param fileman_Versions $mvc
     */
    public static function test_filesTime($mvc)
    {
        $time = function ($state, $brState = null, $activatedOn = null) {
            return doc_Files::getFilesTime((object) array('state' => $state, 'brState' => $brState, 'activatedOn' => $activatedOn, 'createdOn' => '2024-01-01 00:00:00'));
        };
        
        self::check($time('active', null, '2024-02-01 00:00:00') == '2024-02-01 00:00:00', 'activated: activation time');
        self::check($time('draft') === null && $time('pending') === null, 'draft and pending: latest versions');
        self::check($time('closed') == '2024-01-01 00:00:00', 'born closed: creation time');
        self::check($time('rejected', 'draft') === null, 'rejected draft: latest versions');
        self::check($time('rejected', 'closed') == '2024-01-01 00:00:00', 'rejected closed: creation time');
        self::check($time('rejected', 'active', '2024-02-01 00:00:00') == '2024-02-01 00:00:00', 'rejected after activation keeps it');
    }
    
    
    /**
     * Документ извън чернова заключва версията, която вижда
     *
     * @param fileman_Versions $mvc
     */
    public static function test_lockedByDocument($mvc)
    {
        $fh = self::newFile();
        $v2 = fileman_Versions::saveData($fh, self::dataId());

        // Версията е започнала преди 10 минути, документът е активиран преди 5
        $v2Rec = fileman_Versions::fetch($v2);
        $v2Rec->from = $from = dt::addSecs(-600);
        fileman_Versions::save($v2Rec, 'from');
        $after = dt::addSecs(-300);
        
        $note = self::newNote($fh);
        self::check(doc_Files::fetch(array("#fileHnd = '[#1#]' AND #containerId = '[#2#]'", $fh, $note->containerId)), 'the document lists the file');
        self::check(!doc_Files::isVersionLocked($fh, $from), 'draft does not lock');
        $d = self::dataId();
        self::check(fileman_Versions::saveData($fh, $d) == $v2, 'draft: version updated in place');
        
        // Активиран след началото на версията: заключва я
        self::setNote($note, array('state' => 'active', 'activatedOn' => $after));
        self::check(doc_Files::isVersionLocked($fh, $from), 'active document locks');
        self::check(!doc_Files::isVersionLocked($fh, $after), 'version started at the activation is not locked');
        $v3 = fileman_Versions::saveData($fh, self::dataId());
        self::check($v3 != $v2 && fileman_Versions::fetch($v2)->dataId == $d, 'locked: new version, old data kept');
        self::check(fileman_Versions::fetchByTime($fh, $after)->id == $v2, 'the document still sees its version');
        
        self::setNote($note, array('state' => 'rejected', 'brState' => 'active'));
        self::check(doc_Files::isVersionLocked($fh, $from), 'rejected after activation still locks');
        
        self::setNote($note, array('state' => 'closed', 'activatedOn' => null, 'createdOn' => $after));
        self::check(doc_Files::isVersionLocked($fh, $from), 'born closed locks by creation time');
        
        self::setNote($note, array('state' => 'rejected', 'brState' => 'draft'));
        self::check(!doc_Files::isVersionLocked($fh, $from), 'rejected draft does not lock');
    }
    
    
    /**
     * Старите записи стават номерирани версии
     *
     * @param fileman_Versions $mvc
     */
    public static function test_convertLegacy($mvc)
    {
        // Оригинал, две еднакви замени и текущи данни, различни от последната
        $fh = self::newFile();
        $original = fileman_Files::fetchByFh($fh, 'dataId');
        $d2 = self::dataId();
        self::legacyRec($fh, $original, '2020-01-01 00:00:00', '2021-01-01 00:00:00', '0.1');
        self::legacyRec($fh, $d2, '2021-01-01 00:00:00', '2022-01-01 00:00:00', '0.2');
        $dupId = self::legacyRec($fh, $d2, '2022-01-01 00:00:00', '2023-01-01 00:00:00', '0.3');
        $current = self::setFileData($fh, self::dataId());
        
        fileman_Versions::convertLegacy($fh);
        
        $versions = self::versions($fh);
        self::check(array_keys($versions) == array(1, 2, 3), 'numbered 1, 2, 3');
        self::check($versions[1]->dataId == $original && $versions[1]->to == '2021-01-01 00:00:00', 'version 1 is the original');
        self::check($versions[2]->dataId == $d2 && $versions[2]->to == '2023-01-01 00:00:00', 'equal records merged');
        self::check(!fileman_Versions::fetch($dupId), 'duplicate record removed');
        self::check($versions[3]->dataId == $current && !$versions[3]->to && $versions[3]->from == '2023-01-01 00:00:00', 'current version added');
        
        // Последният стар запис е със същите данни като файла: става текущата версия
        $fh = self::newFile();
        $d2 = self::dataId();
        self::legacyRec($fh, fileman_Files::fetchByFh($fh, 'dataId'), '2020-01-01 00:00:00', '2021-01-01 00:00:00', '0.1');
        self::legacyRec($fh, $d2, '2021-01-01 00:00:00', '2022-01-01 00:00:00', '0.2');
        self::setFileData($fh, $d2);
        
        fileman_Versions::convertLegacy($fh);
        
        $versions = self::versions($fh);
        self::check(array_keys($versions) == array(1, 2) && !$versions[2]->to && $versions[2]->from == '2021-01-01 00:00:00', 'last record becomes current');
        
        // Повторно пускане не променя нищо; промяна след него е следващата версия
        fileman_Versions::convertLegacy($fh);
        self::check(array_keys(self::versions($fh)) == array(1, 2), 'conversion is idempotent');
        $id = fileman_Versions::saveData($fh, self::dataId());
        self::check(fileman_Versions::fetch($id)->version == 3, 'next change continues the numbering');
        
        // Стари записи без миграция се номерират при първата промяна
        $fh = self::newFile();
        self::legacyRec($fh, fileman_Files::fetchByFh($fh, 'dataId'), '2020-01-01 00:00:00', '2021-01-01 00:00:00', '0.1');
        self::setFileData($fh, self::dataId());
        $id = fileman_Versions::saveData($fh, self::dataId());
        self::check(array_keys(self::versions($fh)) == array(1, 2, 3) && fileman_Versions::fetch($id)->version == 3, 'legacy converted on save');
        
        // Старият код не сменяше датата на промяна; след номерирането тя е поне началото на текущата версия
        $fh = self::newFile();
        $fRec = fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), '*', false);
        $fRec->createdOn = $fRec->modifiedOn = dt::addSecs(-3000);
        $fRec->_notModified = true;
        fileman_Files::save($fRec, 'createdOn,modifiedOn');
        $changedOn = dt::addSecs(-1000);
        self::legacyRec($fh, $fRec->dataId, $fRec->createdOn, $changedOn, '0.1');
        self::setFileData($fh, self::dataId());
        
        fileman_Versions::convertLegacy($fh);
        
        self::check(fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), '*', false)->modifiedOn == $changedOn, 'modifiedOn moved to the change');
        self::check(fileman_Versions::getHnd($fh, dt::addSecs(-2000)) == $fh . '-1', 'document before the change sees the old data');
    }
    
    
    /**
     * Манипулатор на стара версия и функциите за съдържание с момент
     *
     * @param fileman_Versions $mvc
     */
    public static function test_versionHnd($mvc)
    {
        list($fh, $before, $old, $new, $oldData) = self::fileWithOldVersion();
        
        self::check(fileman_Versions::getHnd($fh, null) == $fh, 'without time - the file');
        self::check(fileman_Versions::getHnd($fh, dt::now()) == $fh, 'after the change - the file');
        
        $hnd = fileman_Versions::getHnd($fh, $before);
        self::check($hnd == $fh . '-1', 'before the change - handle of version 1');
        self::check(fileman_Versions::parseHnd($hnd) == array($fh, 1) && fileman_Versions::parseHnd($fh) === null, 'handles parsed');
        
        $vRec = fileman_Files::fetchByFh($hnd);
        self::check($vRec->dataId == $oldData && $vRec->fileHnd == $hnd && $vRec->_version == 1, 'record with the old data');
        self::check($vRec->fileLen == fileman_Data::fetch($oldData)->fileLen, 'size of the old data');
        self::check(fileman_Files::fetchByFh($hnd, 'path') == fileman_Data::fetch($oldData)->path, 'path of the old data');
        self::check(fileman_Files::fetchByFh($fh, 'dataId', $before) == $oldData, 'fetchByFh at a time');
        self::check(fileman_Files::extractStr($fh, $before) == $old && fileman_Files::getContent($fh, $before) == $old, 'content at a time');
        self::check(fileman_Files::extractStr($fh) == $new && fileman_Files::getContent($fh) == $new, 'current content without time');
        
        // Номерът на текущата версия дава самия файл; липсващата версия - нищо
        self::check(fileman_Files::fetchByFh($fh . '-2')->fileHnd == $fh, 'current version number gives the file');
        self::check(!fileman_Files::fetchByFh($fh . '-9'), 'missing version');
        
        // Старата версия не заменя файла
        $replaced = true;
        try {
            fileman_Files::save($vRec);
        } catch (core_exception_Expect $e) {
            $replaced = false;
        }
        self::check(!$replaced && fileman_Files::extractStr($fh) == $new, 'old version cannot replace the file');
        
        // Старата версия има свой линк за сваляне
        $url = fileman_Download::getDownloadUrl($hnd);
        self::check($url && $url != fileman_Download::getDownloadUrl($fh), 'own download link');
    }
    
    
    /**
     * Менюто за сваляне и цитатът за LLM следват една и съща версия на документа
     */
    public static function test_documentHandles($mvc)
    {
        self::withPowerUser(array(self::class, 'checkDocumentHandles'));
    }


    private static function checkDocumentHandles()
    {
        list($fh, $before) = self::fileWithOldVersion();
        $notes = cls::get('doc_Notes');
        $files = cls::get('fileman_Files');
        foreach (array('draft', 'active', 'rejected-active', 'rejected-draft') as $case) {
            $note = self::newNote($fh);
            $historical = $case === 'active' || $case === 'rejected-active';
            list($state, $brState) = explode('-', $case) + array(1 => null);
            self::setNote($note, array('state' => $state, 'brState' => $brState, 'activatedOn' => $historical ? $before : null));
            $expected = $historical ? $fh . '-1' : $fh;
            Request::push(array('fileCid' => $note->containerId ?? null, 'fh' => $fh, 'replaceId' => 'fileTest', 'ajax_mode' => 1));
            try {
                $menu = $files->act_getContextMenu();
                self::check(strpos($menu[0]->arg['html'] ?? '', "fh={$expected}&") !== false, "{$case} download");
            } finally {
                Request::pop();
            }

            Mode::push('renderForLlm', true);
            try {
                $body = $notes->getInlineDocumentBody($note->id ?? null, 'plain', (object) array('rec' => $note));
                self::check(strpos($body->getContent(), "[file={$expected}]") !== false, "{$case} LLM tag");
            } finally {
                Mode::pop('renderForLlm');
            }
        }
    }


    /**
     * Прикачените файлове на писмо - към момента му
     *
     * @param fileman_Versions $mvc
     */
    public static function test_attachmentsTime($mvc)
    {
        list($fh, $before) = self::fileWithOldVersion();
        
        $rec = (object) array('state' => 'closed', 'activatedOn' => $before, 'attachmentsFh' => array($fh => $fh));
        email_Outgoings::setAttachmentsTime($rec);
        self::check($rec->attachmentsFh[$fh] == $fh . '-1', 'sent email attaches the version of its time');
        
        $rec = (object) array('state' => 'draft', 'attachmentsFh' => array($fh => $fh));
        email_Outgoings::setAttachmentsTime($rec);
        self::check($rec->attachmentsFh[$fh] == $fh, 'draft attaches the current version');
    }
    
    
    /**
     * Етикетът до файла в документа и разделът с версиите
     *
     * @param fileman_Versions $mvc
     */
    public static function test_docLabel($mvc)
    {
        self::withPowerUser(array(self::class, 'checkDocLabel'));
    }


    private static function checkDocLabel()
    {
        list($fh, $before) = self::fileWithOldVersion();
        $fRec = fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), '*', false);
        $v = tr('в.||v.');
        self::check(fileman_Versions::getDocLabel($fRec) === '', 'outside a document - no label');
        
        $label = function ($note, $file) {
            Mode::push('saveObjectsToCid', $note->containerId ?? null);
            try {
                return fileman_Versions::getDocLabel($file);
            } finally {
                Mode::pop('saveObjectsToCid');
            }
        };
        
        $note = self::newNote($fh);
        self::setNote($note, array('state' => 'active', 'activatedOn' => $before));
        $text = strip_tags($label($note, $fRec));
        self::check(strpos($text, "{$v}1") !== false && strpos($text, "{$v}2") !== false, 'old document: its version and the latest');
        self::check(trim(strip_tags($label(self::newNote($fh), $fRec))) == "{$v}2", 'draft: the latest only');
        
        // Файл с една версия - без етикет и без заявка
        $one = fileman_Files::fetchByFh(self::newFile());
        self::check($label($note, $one) === '', 'single version - no label');
        
        // Разделът „Версии“ с връзка към старата версия
        $html = self::getVersionsHtml($fRec);
        $handle = doc_Containers::getDocument($note->containerId ?? null)->getHandle();
        self::check(strpos($html, "{$fh}-1") !== false && strpos($html, $handle) !== false, 'versions tab with the old version and its document');
        self::check(self::getVersionsHtml($one) === null, 'no tab for a single version');
    }


    private static function getVersionsHtml($fRec)
    {
        $data = (object) array('rec' => $fRec, 'tabs' => array('info' => new stdClass()));
        Request::push(array('currentTab' => 'versions'));
        try {
            fileman_Versions::prepareFileTab($data);
        } finally {
            Request::pop();
        }

        return isset($data->tabs['versions']) ? $data->tabs['versions']->html->getContent() : null;
    }
    
    
    /**
     * Без вход манипулаторът дава само текущите данни, без историята.
     */
    public static function test_versionAccess($mvc)
    {
        self::withPowerUser(array(self::class, 'checkVersionAccess'));
    }


    private static function checkVersionAccess()
    {
        list($fh, $before) = self::fileWithOldVersion();
        $note = self::newNote($fh);
        self::setNote($note, array('state' => 'active', 'activatedOn' => $before));
        $current = fileman_Files::fetchByFh($fh);
        $old = fileman_Files::fetchByFh($fh, null, $before);
        self::check(!empty($old->_version) && $old->_version == 1, 'document selects the first version');
        foreach (array($old, $current) as $file) {
            self::check(fileman_Versions::canReadVersion($file), 'internal user keeps history');
        }
        self::check(!fileman_Versions::canReadVersion($old, core_Users::ANONYMOUS_USER), 'no direct anonymous access to an old version');
        self::check(fileman_Versions::canReadVersion($current, core_Users::ANONYMOUS_USER), 'anonymous handle gives the current data');
        $plainFh = self::newFile();
        $plain = fileman_Files::fetchByFh($plainFh);
        self::check(fileman_Versions::canReadVersion($plain, core_Users::ANONYMOUS_USER), 'ordinary file keeps its download rules');
        fileman_Versions::saveData($plainFh, $plain->dataId ?? null);
        self::check(fileman_Versions::canReadVersion($plain, core_Users::ANONYMOUS_USER), 'current data stays public after the first version');

        Mode::push('currentUserRec', null);
        Mode::push('saveObjectsToCid', $note->containerId ?? null);
        try {
            $data = (object) array('rec' => $old, 'tabs' => array('info' => new stdClass()));
            fileman_Versions::prepareFileTab($data);
            self::check(!isset($data->tabs['versions']), 'no public history tab');
            $label = trim(strip_tags(fileman_Versions::getDocLabel($current)));
            self::check($label == tr('в.||v.') . '1', 'no reference to another version');
        } finally {
            Mode::pop('saveObjectsToCid');
            Mode::pop('currentUserRec');
        }
    }


    /**
     * Печатният изглед използва MID на документа и след приключване на действието за печат.
     */
    public static function test_printLink($mvc)
    {
        list($fh) = self::fileWithOldVersion();
        Request::push(array('Ctr' => 'doc_Notes', 'Act' => 'single', 'Printing' => 'yes'));
        Mode::push('printing', true);
        Mode::push('action', null);
        try {
            $url = fileman_Files::generateUrl($fh, false);
            self::check(strpos($url, doc_DocumentPlg::getMidPlace()) !== false && strpos($url, $fh) === false, 'printed file uses the document link');
        } finally {
            Mode::pop('action');
            Mode::pop('printing');
            Request::pop();
        }
    }


    /**
     * Възстановяването е нова версия със старите данни
     *
     * @param fileman_Versions $mvc
     */
    public static function test_restore($mvc)
    {
        self::withPowerUser(array(self::class, 'checkRestore'));
    }


    private static function checkRestore()
    {
        list($fh, $before, $old, $new, $oldData) = self::fileWithOldVersion();
        
        Request::push(array('fh' => $fh, 'version' => 1));
        try {
            cls::get('fileman_Versions')->act_Restore();
        } finally {
            Request::pop();
        }
        
        $versions = self::versions($fh);
        self::check(array_keys($versions) == array(1, 2, 3) && ($versions[3]->dataId ?? null) == $oldData && empty($versions[3]->to), 'restored as version 3');
        self::check(fileman_Files::extractStr($fh) == $old && fileman_Files::extractStr($fh . '-2') == $new, 'current content is the old one, version 2 kept');
    }
    
    
    /**
     * Без изрично разрешено почистване се пазят и нецитираните версии
     */
    public static function test_keepVersions($mvc)
    {
        $fh = self::newFile();
        $original = fileman_Files::fetchByFh($fh, 'dataId');
        fileman_Versions::saveData($fh, self::dataId(), 'first');
        fileman_Versions::saveData($fh, self::dataId(), 'second');
        $conf = fileman_Setup::getConfig();
        $saved = $conf->_data;
        try {
            foreach (array('no', 'unknown') as $value) {
                $conf->_data['FILEMAN_DELETE_UNUSED_VERSIONS'] = $value;
                self::check(fileman_Versions::deleteUnused($fh) === 0, 'cleanup requires explicit opt-in');
                self::check(array_keys(self::versions($fh)) === array(1, 2, 3), 'all versions retained');
                self::check(fileman_Files::fetchByFh($fh . '-1', 'dataId') == $original, 'old handle still resolves');
            }
        } finally {
            $conf->_data = $saved;
        }
    }


    /**
     * Бележка към точните данни, дори при запис в същата сесия
     */
    public static function test_versionNotes($mvc)
    {
        expect(fileman_VersionNotes::storageReady(), 'Липсва таблицата за бележки към версии. Инициализирайте fileman.');
        self::withPowerUser(array(self::class, 'checkVersionNotes'));
    }


    /**
     * CLI няма сесия, а тестовата база може да е инициализирана с друг ник.
     */
    private static function withPowerUser(callable $test)
    {
        if (PHP_SAPI !== 'cli') {

            return $test();
        }

        $mute = core_Session::$mute;
        $sudo = null;
        try {
            core_Session::$mute = true;
            if (core_Users::getCurrent() <= 0) {
                $user = core_Users::isActiveUser(unit_Setup::get('DEFAULT_USER'));
                $userId = (int) ($user->id ?? 0);
                if (!$userId || !core_Users::isPowerUser($user)) {
                    $userId = (int) array_key_first(core_Users::getByRole('powerUser'));
                }
                expect($userId > 0, 'За тестовете на версиите е необходим активен потребител с роля powerUser');
                $sudo = core_Users::sudo($userId);
            }

            $test();
        } finally {
            core_Session::$mute = $mute;
            core_Users::exitSudo($sudo);
        }
    }


    private static function checkVersionNotes()
    {
        $fh = self::newFile();
        $target = $fh . '-2';
        $id = fileman_Versions::saveData($fh, self::dataId(), 'one');
        $old = fileman_VersionNotes::revision(fileman_Versions::fetch($id));
        $dataId = self::dataId();
        self::check(fileman_Versions::saveData($fh, $dataId, 'one') == $id, 'same number before note');
        $file = fileman_Files::fetchByFh($fh);
        expect(fileman_VersionNotes::canAccess($file, true), 'Липсва право за добавяне на бележка към тестовия файл');
        $v = fileman_Versions::fetch($id);
        $rev = fileman_VersionNotes::revision($v);
        self::check(!fileman_VersionNotes::appendNote($target, $old, 'stale'), 'stale form refused');
        self::check(!fileman_VersionNotes::appendNote($fh . '-1', $rev, 'other'), 'revision belongs to another version');
        self::check(!fileman_VersionNotes::appendNote($target, $rev, '  '), 'empty note refused');
        self::check(!fileman_VersionNotes::appendNote($target, $rev, str_repeat('а', fileman_VersionNotes::MAX_LENGTH + 1)), 'length checked');
        self::check(fileman_VersionNotes::getForFile($file) === array(), 'no partial writes');
        $text = "Review <b>1</b>\n[#TEST#]";
        self::check(fileman_VersionNotes::appendNote($target, $rev, $text), 'first note');
        self::check(fileman_VersionNotes::appendNote($target, $rev, 'Second'), 'second note');
        $notes = fileman_VersionNotes::getForFile($file);
        expect(is_array($notes), 'Липсва достъп до бележките към тестовия файл');
        $first = $notes[2][0] ?? array();
        self::check(array_keys($notes) === array(2) && array_column($notes[2], 'text') === array($text, 'Second'), 'only the target version, both notes');
        self::check(($first['author'] ?? null) === core_Users::getNick(core_Users::getCurrent()) && !empty($first['createdOn']) && ($first['source'] ?? '') === 'user', 'author and date');
        $html = fileman_VersionNotes::renderNotes($v, $notes[2] ?? array(), false);
        self::check(strpos($html, '&lt;b&gt;') !== false && strpos($html, '[#TEST#]') === false, 'plain text in the versions table');
        $tab = self::getVersionsHtml($file);
        self::check(strpos($tab, $html) !== false, 'notes remain visible next to their version');
        $actions = strip_tags($tab);
        $common = tr('Свали||Download') . ' ' . tr('Бележка||Note');
        self::check(substr_count($actions, $common) === 2 && substr_count($actions, tr('Възстанови||Restore')) === 1,
            'labelled download and note actions on both rows and one restore action');
        $rejected = clone $file;
        $rejected->state = 'rejected';
        self::check(fileman_VersionNotes::getForFile($rejected) === null && !fileman_VersionNotes::canAccess($rejected, true), 'rejected file inaccessible');
        self::check(self::countVersions($fh) == 2 && fileman_Files::fetchByFh($fh, 'dataId') == $dataId, 'notes do not change the file');
        self::check(fileman_Versions::saveData($fh, self::dataId(), 'one') != $id && fileman_Files::fetchByFh($target, 'dataId') == $dataId, 'same session preserves noted contents');
        $conf = fileman_Setup::getConfig();
        $saved = $conf->_data;
        try {
            $conf->_data['FILEMAN_DELETE_UNUSED_VERSIONS'] = 'yes';
            self::check(fileman_Versions::deleteUnused($fh) == 1 && array_keys(self::versions($fh)) === array(2, 3), 'cleanup keeps noted version and latest');
            self::check(fileman_VersionNotes::getForFile($file, 2) === $notes && fileman_VersionNotes::getForFile($file, 3) === array(), 'notes stay on version 2');
        } finally {
            $conf->_data = $saved;
        }
    }


    /**
     * При изрично включено почистване остават текущата версия и тези, които документите виждат
     *
     * @param fileman_Versions $mvc
     */
    public static function test_deleteUnused($mvc)
    {
        // Версии 1-4, започнали преди 4000, 3000, 2000 и 1000 секунди
        $fh = self::newFile();
        $data = array(1 => fileman_Files::fetchByFh($fh, 'dataId'));
        foreach (array(2, 3, 4) as $n) {
            fileman_Versions::saveData($fh, $data[$n] = self::dataId(), "session {$n}");
        }
        foreach (array(1 => -4000, 2 => -3000, 3 => -2000, 4 => -1000) as $n => $secs) {
            self::setFrom($fh, $n, $secs);
        }
        
        // Вижда версия 2; активиран преди файла - вижда първата; чернова - нищо
        $seen2 = self::newNote($fh);
        self::setNote($seen2, array('state' => 'active', 'activatedOn' => dt::addSecs(-2500)));
        $seen1 = self::newNote($fh);
        self::setNote($seen1, array('state' => 'active', 'activatedOn' => dt::addSecs(-5000)));
        self::newNote($fh);
        
        // Само в паметта на текущата заявка, без промяна на настройките за cron.
        $conf = fileman_Setup::getConfig();
        $saved = $conf->_data;
        try {
            $conf->_data['FILEMAN_DELETE_UNUSED_VERSIONS'] = 'yes';
            self::check(fileman_Versions::deleteUnused($fh) == 1 && array_keys(self::versions($fh)) == array(1, 2, 4), 'only version 3 deleted');
            self::check((fileman_Versions::fetchByTime($fh, dt::addSecs(-2500))->version ?? null) == 2, 'the document still sees its version');

            // Оттеглена чернова не пази версия. Оттеглен след активиране документ я пази.
            self::setNote($seen1, array('state' => 'rejected', 'brState' => 'draft', 'activatedOn' => null));
            self::setNote($seen2, array('state' => 'rejected', 'brState' => 'active'));
            self::check(fileman_Versions::deleteUnused($fh) == 1 && array_keys(self::versions($fh)) == array(2, 4), 'version 1 deleted');
            self::check((fileman_Versions::fetchByTime($fh, dt::addSecs(-5000))->version ?? null) == 2, 'fallback to the first kept version');
            self::check(fileman_Versions::deleteUnused($fh) == 0, 'nothing more to delete');
        } finally {
            $conf->_data = $saved;
        }
    }
    
    
    /** Положителната оценка на данните важи за цялата история на всеки файл с тези данни. */
    public static function test_historyRisk($mvc)
    {
        list($fh, , $old, $new) = self::fileWithOldVersion();
        $before = fileman_Files::fetchByFh($fh);
        $sameData = fileman::absorbStr($old, self::$bucket, 'versions-shared.txt', true);
        $other = fileman::absorbStr($new, self::$bucket, 'versions-independent.txt', true);
        self::check(!fileman_FileSafety::isBlocked($before), 'unmarked history');

        $source = fileman_Files::fetchByFh($sameData);
        $source->dangerRate = 1 / 80;
        fileman_Files::save($source, 'dangerRate');
        self::check(fileman_FileSafety::isBlocked($before), 'recheck the handle even with an earlier record');
        self::check(!fileman_FileSafety::isBlocked(fileman_Files::fetchByFh($other)), 'independent file with the same clean bytes');

        $next = self::dataId();
        self::check(fileman_Versions::saveData($fh, $next, 'next'), 'new revision under the same handle');
        $file = fileman_Files::fetchByFh($fh);
        $file->dangerRate = 0;
        fileman_Files::save($file, 'dangerRate');
        fileman_Files::renameFile($file, 'versions-renamed.txt');
        foreach (array($fh . '-1', $fh . '-2', $fh) as $hnd) {
            $file = fileman_Files::fetchByFh($hnd);
            self::check(($file->dangerRate ?? 0) > 0, 'persistent history marker');
            self::check(!fileman_FileSafety::canProcess($file) && !fileman_Download::getDownloadUrl($hnd), 'blocked revision');
        }
        self::check(fileman_FileSafety::isMarked($next), 'data without a handle must be checked conservatively');
        self::check(!fileman_FileSafety::getDataRisk($next), 'inherited risk is not a detection for an independent file');
    }


    /** Закъсняла оценка на междинна версия, за която няма текущ файл със същото съдържание. */
    public static function test_lateVersionRisk($mvc)
    {
        list($fh) = self::fileWithOldVersion();
        $middle = fileman_Files::fetchByFh($fh, 'dataId');
        self::check(fileman_Versions::saveData($fh, self::dataId(), 'third'), 'third revision');
        $old = fileman_Files::fetchByFh($fh . '-1');
        self::check(!fileman_FileSafety::isBlocked($old), 'first revision before detection');
        fileman_FileSafety::markData($middle, fileman_FileSafety::vtRate('1|80'));
        self::check(fileman_FileSafety::isBlocked($old), 'first revision after detection');
        self::check(fileman_Versions::saveData($fh, self::dataId(), 'fourth'), 'fourth revision');
        foreach (array($fh . '-1', $fh . '-2', $fh . '-3', $fh) as $hnd) {
            $file = fileman_Files::fetchByFh($hnd);
            self::check(($file->dangerRate ?? 0) > 0 && !fileman_Download::getDownloadUrl($hnd), 'no download after late verdict');
        }
    }


    /** Чиста присъда и ръчно отблокиране свалят риска; рискът от стара версия остава до отблокиране. */
    public static function test_riskRecheck($mvc)
    {
        list($fh, , , , $oldData) = self::fileWithOldVersion();
        $current = (int) fileman_Files::fetchByFh($fh, 'dataId');
        $copyFh = fileman::absorbStr('versions copy ' . str::getRand(), self::$bucket, 'versions-copy.txt');
        $copy = fileman_Files::fetchByFh($copyFh);
        fileman_FileSafety::markData($current, fileman_FileSafety::vtRate('1|80'));
        self::check(fileman_FileSafety::isBlocked(fileman_Files::fetchByFh($fh)), 'marked current data');

        $file = fileman_Files::fetchByFh($fh);
        $file->dangerRate = 0;
        fileman_Files::save($file, 'dangerRate');
        self::check((fileman_Files::fetchByFh($fh)->dangerRate ?? 0) > 0, 'ordinary save keeps the risk');

        fileman_FileSafety::recheckData($current);
        self::check(!fileman_FileSafety::isBlocked(fileman_Files::fetchByFh($fh)), 'clean verdict clears the risk');
        self::check(!fileman_FileSafety::isBlocked(fileman_Files::fetchByFh($fh . '-1')), 'clean verdict clears the old version');
        self::check(!fileman_FileSafety::isBlocked($copy), 'unrelated file untouched');

        if (!core_Packs::isInstalled('vtotal')) {

            return;
        }
        $checkId = vtotal_Checks::save((object) array('filemanDataId' => $oldData, 'md5' => md5('test ' . str::getRand()),
            'timesScanned' => 1, 'rateByVT' => '1|80'));
        try {
            self::check(fileman_FileSafety::isBlocked(fileman_Files::fetchByFh($fh)), 'verdict on the old version marks the file');
            fileman_FileSafety::recheckData($current);
            self::check(fileman_FileSafety::isBlocked(fileman_Files::fetchByFh($fh)), 'clean current data keeps the risk from the old version');

            fileman_FileSafety::clearRisk(fileman_Files::fetchByFh($fh));
            self::check(vtotal_Checks::fetchField($checkId, 'rateByVT') === '!1|80', 'verdict kept as reviewed');
            foreach (array($fh, $fh . '-1') as $hnd) {
                self::check(!fileman_FileSafety::isBlocked(fileman_Files::fetchByFh($hnd)), 'manual unblock');
            }
        } finally {
            vtotal_Checks::delete($checkId);
        }
    }


    /**
     * Нов тестов файл с уникално съдържание
     */
    private static function newFile()
    {
        return fileman::absorbStr('versions ' . str::getRand(), self::$bucket, 'versions-test.txt');
    }
    
    
    /**
     * Файл с две версии; втората е от преди 10 минути
     *
     * @return array - [манипулатор, момент преди втората версия, старо и ново съдържание, старите данни]
     */
    private static function fileWithOldVersion()
    {
        $old = 'versions old ' . str::getRand();
        $new = 'versions new ' . str::getRand();
        $fh = fileman::absorbStr($old, self::$bucket, 'versions-test.txt');
        $oldData = fileman_Files::fetchByFh($fh, 'dataId');
        fileman_Versions::saveData($fh, fileman_Data::absorb($new, 'string')->id);
        
        self::setFrom($fh, 1, -1200);
        self::setFrom($fh, 2, -600);
        
        return array($fh, dt::addSecs(-900), $old, $new, $oldData);
    }
    
    
    /**
     * Мести началото на версията назад; на първата - и създаването на файла
     */
    private static function setFrom($fh, $version, $secs)
    {
        $vRec = fileman_Versions::fetch(array("#fileHnd = '[#1#]' AND #version = '[#2#]'", $fh, $version));
        $vRec->from = dt::addSecs($secs);
        fileman_Versions::save($vRec, 'from');
        
        if ($version == 1) {
            $fRec = fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), '*', false);
            $fRec->createdOn = $vRec->from;
            fileman_Files::save($fRec, 'createdOn');
        }
    }
    
    
    /**
     * Нови уникални данни
     */
    private static function dataId()
    {
        return fileman_Data::absorb('version ' . str::getRand(), 'string')->id;
    }
    
    
    /**
     * Бележка чернова с файла в текста
     */
    private static function newNote($fh)
    {
        $rec = (object) array('folderId' => doc_Folders::getDefaultFolder(), 'subject' => 'Тест на версиите', 'body' => "[file={$fh}]versions-test.txt[/file]", 'state' => 'draft');
        doc_Notes::save($rec);
        
        // Документите записват файловете си в края на хита
        $rec = doc_Notes::fetch($rec->id);
        doc_Files::saveFile(cls::get('doc_Notes'), $rec);
        
        return $rec;
    }
    
    
    /**
     * Сменя полета на бележката без действията на документите
     */
    private static function setNote($rec, $fields)
    {
        foreach ($fields as $name => $value) {
            $rec->{$name} = $value;
        }
        cls::get('doc_Notes')->save_($rec, implode(',', array_keys($fields)));
    }
    
    
    /**
     * Сменя данните на файла без версия, както преди миграцията
     */
    private static function setFileData($fh, $dataId)
    {
        $fRec = fileman_Files::fetchByFh($fh);
        $fRec->dataId = $dataId;
        fileman_Files::save($fRec, 'dataId');
        
        return $dataId;
    }
    
    
    /**
     * Запис във вида отпреди номерата
     */
    private static function legacyRec($fh, $dataId, $from, $to, $versionName)
    {
        $rec = (object) array('fileHnd' => $fh, 'dataId' => $dataId, 'from' => $from, 'to' => $to, 'state' => 'active', 'name' => 'versions-test.txt', 'versionName' => $versionName, 'createdOn' => $to);
        
        return fileman_Versions::save($rec);
    }
    
    
    /**
     * Версиите на файла по номер
     */
    private static function versions($fh)
    {
        $res = array();
        $query = fileman_Versions::getQuery();
        $query->where(array("#fileHnd = '[#1#]'", $fh));
        $query->orderBy('version', 'ASC');
        while ($rec = $query->fetch()) {
            $res[$rec->version] = $rec;
        }
        
        return $res;
    }
    
    
    private static function countVersions($fh)
    {
        return fileman_Versions::count(array("#fileHnd = '[#1#]'", $fh));
    }
    
    
    private static function check($condition, $message)
    {
        // Двата тестови контролера прихващат expect(), но имат отделни дневници за грешките.
        expect($condition, $message);
    }
}
