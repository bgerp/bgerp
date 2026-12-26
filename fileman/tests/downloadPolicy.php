<?php

/**
 * Public download extension points and scoped revocation with synthetic files.
 *
 * @category  bgerp
 * @package   fileman
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */

// php fileman/tests/downloadPolicy.php. Uses only a temporary directory; no DB or network.
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) throw new ErrorException($message, 0, $severity, $file, $line);
});
$framework = dirname(__DIR__, 2);
$fixtureRoot = sys_get_temp_dir() . '/bgerp-download-policy-' . bin2hex(random_bytes(6));
mkdir($fixtureRoot, 0700);
define('EF_DOWNLOAD_DIR', $fixtureRoot . '/downloads');
define('EF_INDEX_PATH', $fixtureRoot);
define('EF_SBF', 'sbf');
define('EF_APP_NAME', 'synthetic');
$checks = 0;
function verifyDownload($condition, $message) { global $checks; if (!$condition) throw new RuntimeException($message); $checks++; }
function expect($condition, $message = '') { if (!$condition) throw new RuntimeException($message); }
function expect404($condition) { expect($condition, 'Unavailable'); }
function countR($value) { return is_array($value) ? count($value) : 0; }
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function getFullPath($path) { global $framework; return $framework . '/' . $path; }
function sbf($path, $unused = '', $absolute = false) { return ($absolute ? 'https://example.invalid' : '') . '/sbf/' . $path; }
require $framework . '/core/BaseClass.class.php';
class core_Mvc extends core_BaseClass {}
require $framework . '/mejs/Stream.class.php';
class core_Manager extends core_BaseClass
{
    public static $records = array(), $fetchCalls = 0, $markOnSave = false;
    public $Files, $db;
    public function __construct($plugins = array())
    {
        $this->_plugins = $plugins;
        $this->Files = new fileman_Files();
        $this->db = new DownloadDb();
    }
    public static function fetch($condition)
    {
        self::$fetchCalls++;
        expect(is_array($condition) && $condition[0] === "#prefix = '[#1#]'", 'Look up the requested prefix');
        foreach (self::$records as $rec) if (($rec->prefix ?? '') === $condition[1]) return clone $rec;

        return false;
    }
    public static function save($rec)
    {
        if (empty($rec->id)) $rec->id = self::$records ? max(array_keys(self::$records)) + 1 : 1;
        $rec->createdOn ??= dt::timestamp2Mysql(time());
        self::$records[$rec->id] = clone $rec;
        if (self::$markOnSave) fileman_Files::$blockedId = 11;

        return $rec->id;
    }
    public static function getQuery() { return new DownloadQuery(); }
    public static function delete($condition)
    {
        expect(is_array($condition) && $condition[0] === "#id = '[#1#]'", 'Revocation uses a parameterized row identity');
        $id = $condition[1];
        if (!isset(self::$records[$id])) return 0;
        unset(self::$records[$id]);

        return 1;
    }
}
class DownloadDb { public function escape($value) { return $value; } }
class DownloadQuery
{
    private $rows = array(), $position = 0;
    public function __construct() { foreach (core_Manager::$records as $rec) $this->rows[] = clone $rec; }
    public function where($condition)
    {
        if ($condition[0] === "#expireOn > '[#1#]'") {
            $this->rows = array_values(array_filter($this->rows, function ($rec) use ($condition) {
                return ($rec->expireOn ?? '') > $condition[1];
            }));

            return;
        }
        expect(is_array($condition) && $condition[0] === "#fileId = '[#1#]'", 'Filter the canonical file identity');
        $this->rows = array_values(array_filter($this->rows, function ($rec) use ($condition) {
            return (string) $rec->fileId === $condition[1];
        }));
    }
    public function orderBy($field, $direction)
    {
        expect($field === 'id' && $direction === 'ASC');
        usort($this->rows, function ($a, $b) { return ($a->id ?? 0) <=> ($b->id ?? 0); });
    }
    public function orWhere($condition)
    {
        expect($condition[0] === "#fileId LIKE '[#1#]'" && preg_match('/^[1-9][0-9]*v%$/D', $condition[1]), 'Version prefix');
        foreach (core_Manager::$records as $rec) {
            if (strpos((string) $rec->fileId, substr($condition[1], 0, -1)) === 0) $this->rows[] = clone $rec;
        }
    }
    public function show($fields) { expect(in_array($fields, array('id,prefix,fileName', 'fileId,prefix,fileName'), true), 'Read only revocation metadata'); }
    public function fetch() { return $this->rows[$this->position++] ?? false; }
}
class cls
{
    public static $instance;
    public static function get($class) { return self::$instance ?? (self::$instance = new $class()); }
}
class dt { public static function timestamp2Mysql($stamp) { return date('Y-m-d H:i:s', $stamp); } }
class str
{
    private static $sequence = 0;
    public static function getRand($pattern) { return 'A' . str_pad((string) ++self::$sequence, 5, '0', STR_PAD_LEFT); }
}
class core_Os
{
    public static function requireDir($path) { if (!is_dir($path)) mkdir($path, 0700, true); }
}
class fileman_Files
{
    public static $records = array(), $fetchCalls = 0, $blockedId = 0;
    public static function haveRightFor($action, $file) {
        return in_array($action, array('single', 'download'), true) && fileman_Versions::canReadVersion($file);
    }
    public static function fetch($condition, $fields, $cache)
    {
        expect(!$cache, 'Read the current risk');
        if (is_int($condition)) {
            foreach (self::$records as $file) {
                if (($file->id ?? 0) === $condition && empty($file->_version)) return clone $file;
            }

            return false;
        }

        return self::$blockedId && self::$blockedId == ($condition[1] ?? null) ? (object) array('dangerRate' => 0.000001) : false;
    }
    public static function fetchByFh($fh, $field = null)
    {
        self::$fetchCalls++;
        $rec = self::$records[$fh] ?? null;

        return $field ? ($rec->{$field} ?? null) : ($rec ? clone $rec : false);
    }
}
class core_Packs { public static function isInstalled($name) { return false; } }
require $framework . '/fileman/FileSafety.class.php';
class fileman_Data
{
    public static $records = array();
    public static function fetch($id) { return self::$records[$id] ?? false; }
    public static function getGoodFilePath($data, $createDir) { return $data->path ?? ''; }
}
require $framework . '/fileman/Versions.class.php';
class DownloadVersions extends fileman_Versions
{
    public static function setVersions($versions) { self::$listCache['synthetic-handler'] = $versions; }
}
class core_Users
{
    const SYSTEM_USER = -1;
    public static $role = 'partner';
    public static $current = 2;
    public static function getCurrent() { return self::$current; }
    public static function isPowerUser($userId = null) { return ($userId ?? self::getCurrent()) === 1; }
}

/** Проверява ролята на тестовия потребител и при списък от допустими роли. */
function haveRole($roles, $userId = null)
{
    return ($userId ?? core_Users::getCurrent()) === core_Users::getCurrent()
        && in_array(core_Users::$role, array_map('trim', explode(',', $roles)), true);
}
class doc_Files
{
    public static function getDocsTimes($fh) { return array(10 => '2025-01-02', 20 => '2025-01-04'); }
}
class doc_Containers
{
    public static $documents = array();
    public static function getDocument($cid) { return self::$documents[$cid]; }
}
class DownloadDocument
{
    public $state = 'active', $reader;
    public function __construct($reader) { $this->reader = $reader; }
    public function fetch() { return $this; }
    public function haveRightFor($action, $userId) { return $action === 'single' && $userId === $this->reader; }
}
class ServeBodyReached extends RuntimeException {}
// Спираме в началото на sendDownload(), преди изхода и приключването на PHP.
class core_Session { public static function pause() { throw new ServeBodyReached(); } }
class Redirect { public $url; public function __construct($url) { $this->url = $url; } }
class fileman_Log
{
    public static $recent = array();
    public static function updateLogInfo($file, $action) { self::$recent[] = array($file->fileHnd ?? null, $action); }
}
class fileman
{
    public static $lastUse = array(), $extracted = array();
    public static function getExt($name) { return pathinfo($name, PATHINFO_EXTENSION); }
    public static function getType($name) { return 'text/plain'; }
    public static function updateLastUse($rec) { self::$lastUse[] = $rec->id; }
    public static function logRead($action, $id) { expect($id === 11, 'Selected file logged'); }
    public static function extract($fh) { self::$extracted[] = $fh; throw new ServeBodyReached(); }
}
class Request { public static $values = array(); public static function get($name) { return self::$values[$name] ?? null; } }
class log_Browsers { public static function checkUserAgent($name) { return false; } }
class DownloadPolicy
{
    public static $override = false, $result, $calls = array(), $headers, $private = false, $deny = false;
    public static function on_BeforeGetDownloadUrl($mvc, &$result, $src, $lifeTime, $type, $absolute)
    {
        self::$calls[] = array($src, $lifeTime, $type, $absolute);
        if (self::$override) { $result = self::$result; return false; }
    }
    public static function on_BeforeServeFile($mvc, $rec, &$headers)
    {
        if (self::$deny) throw new RuntimeException('Synthetic denial');
        if (self::$private) {
            $headers['Cache-Control'] = 'private, no-store';
            $headers['Pragma'] = 'no-cache';
        }
        self::$headers = $headers;
    }
}
require $framework . '/fileman/Download.class.php';
require $framework . '/fileman/RichtextMedia.class.php';
function failedDownloadOperation($call, $message)
{
    $failed = false;
    try { $call(); } catch (RuntimeException $error) { $failed = true; }
    verifyDownload($failed, $message);
}
function serveDownloadFixture()
{
    try { cls::$instance->act_Serve(); } catch (ServeBodyReached $done) { return; }
    throw new RuntimeException('Serve did not reach the file body');
}
function removeDownloadFixture($path)
{
    if (is_link($path) || !is_dir($path)) { @unlink($path); return; }
    foreach (scandir($path) as $name) if ($name !== '.' && $name !== '..') removeDownloadFixture($path . '/' . $name);
    rmdir($path);
}
try {
    $original = $fixtureRoot . '/source.txt';
    file_put_contents($original, 'Synthetic report content');
    fileman_Data::$records[101] = (object) array('path' => $original, 'fileLen' => filesize($original), 'md5' => md5_file($original));
    fileman_Files::$records['synthetic-handler'] = (object) array('id' => 11, 'fileHnd' => 'synthetic-handler',
        'name' => 'report.txt', 'path' => $original, 'fileLen' => filesize($original), 'dataId' => 101, 'state' => 'active',
        'modifiedOn' => '2025-01-01 00:00:00');
    // Бутонът „Сваляне“ не трябва да отваря публично изображение в текущия прозорец.
    cls::$instance = new fileman_Download(array(new DownloadPolicy()));
    core_Users::$current = 1;
    $image = clone fileman_Files::$records['synthetic-handler'];
    $image->name = 'preview.webp';
    $image->fileHnd = $imageFh = 'synthetic-image';
    fileman_Files::$records[$imageFh] = $image;
    Request::$values = array('fh' => $imageFh, 'forceDownload' => 1);
    $streamed = false;
    try {
        cls::$instance->act_Download();
    } catch (ServeBodyReached $done) {
        unset($done); // Стекът на изключението задържа отворения файл под Windows.
        $streamed = true;
    }
    verifyDownload($streamed && !core_Manager::$records && (DownloadPolicy::$headers['Content-Type'] ?? '') === 'image/webp'
        && strpos(DownloadPolicy::$headers['Content-Disposition'] ?? '', 'attachment; filename="preview.webp"') === 0
        && fileman_Log::$recent === array(array('synthetic-image', 'preview')), 'An explicit download streams an attachment for internal readers');
    DownloadPolicy::$override = true;
    DownloadPolicy::$result = '/authenticated/image';
    verifyDownload((cls::$instance->act_Download()->url ?? null) === DownloadPolicy::$result && !core_Manager::$records,
        'An explicit download honors a protected address from a plugin');
    DownloadPolicy::$result = false;
    failedDownloadOperation(function () { cls::$instance->act_Download(); }, 'A plugin may refuse an explicit download');
    DownloadPolicy::$override = false;
    unset(fileman_Files::$records[$imageFh]);
    Request::$values = array();
    core_Users::$current = 2;
    cls::$instance = new fileman_Download();
    verifyDownload(fileman_Download::getDownloadUrl('https://example.invalid/plain', 1, 'url') === 'https://example.invalid/plain',
        'A URL source remains unchanged without a plugin');
    $url = fileman_Download::getDownloadUrl('synthetic-handler');
    $first = clone core_Manager::$records[1];
    $publicPath = EF_DOWNLOAD_DIR . '/' . $first->prefix . '/' . $first->fileName;
    verifyDownload($url === 'https://example.invalid/sbf/_dl_/' . $first->prefix . '/report.txt'
        && file_get_contents($publicPath) === file_get_contents($original), 'Unmodified native publication retains its URL and byte content');
    verifyDownload(fileman_Download::getDownloadUrl('synthetic-handler', 3) === $url && count(core_Manager::$records) === 1,
        'Existing public copies are still reused');
    $expires = core_Manager::$records[1]->expireOn ?? null;
    unlink($publicPath);
    rmdir(dirname($publicPath));
    verifyDownload(fileman_Download::getDownloadUrl('synthetic-handler') === $url
        && count(core_Manager::$records) === 1 && (core_Manager::$records[1]->expireOn ?? null) === $expires
        && file_get_contents($publicPath) === file_get_contents($original), 'Restore the original prefix, lifetime and data');
    $relative = ($first->prefix ?? '') . '/report.txt';
    $publication = clone core_Manager::$records[1];
    unlink($publicPath);
    foreach (array('X00009/report.txt', '../report.txt', $relative . '.zip', $relative . '/extra', $relative . '%2Fextra') as $bad) {
        verifyDownload(!fileman_Download::openPublicDownload($bad) && !file_exists($publicPath), 'Require the exact published path');
    }
    core_Manager::$records[1]->expireOn = dt::timestamp2Mysql(time() - 1);
    verifyDownload(!fileman_Download::openPublicDownload($relative) && !file_exists($publicPath), 'Expired link stays missing');
    core_Manager::$records[1] = clone $publication;
    core_Manager::$records[1]->createdOn = '2026-01-02 00:00:00';
    fileman_Files::$records['synthetic-handler']->modifiedOn = '2026-01-03 00:00:00';
    $current = (object) array('version' => 1, 'dataId' => 101, 'from' => '2026-01-01 00:00:00');
    DownloadVersions::setVersions(array());
    verifyDownload(!fileman_Download::openPublicDownload($relative) && !file_exists($publicPath), 'Do not guess a changed source without history');
    DownloadVersions::setVersions(array(1 => $current));
    fileman_Files::$records['synthetic-handler']->dataId = 102;
    verifyDownload(!fileman_Download::openPublicDownload($relative) && !file_exists($publicPath), 'Never restore different data for the same handle');
    fileman_Files::$records['synthetic-handler']->dataId = 101;
    $current->editedOn = '2026-01-03 00:00:00';
    verifyDownload(!fileman_Download::openPublicDownload($relative) && !file_exists($publicPath), 'Reject an in-place edit after publication');
    $current->editedOn = '2026-01-01 00:00:00';
    $rows = serialize(core_Manager::$records);
    $restored = fileman_Download::openPublicDownload($relative);
    verifyDownload(stream_get_contents($restored['stream']) === file_get_contents($original)
        && file_get_contents($publicPath) === file_get_contents($original) && $rows === serialize(core_Manager::$records),
        'A metadata change alone does not prevent restoration of the original address');
    fclose($restored['stream']);
    DownloadVersions::setVersions(array());
    fileman_Files::$records['synthetic-handler']->modifiedOn = '2026-01-01 00:00:00';
    core_Manager::$records[1] = $publication;
    unlink($publicPath);
    fileman_Files::$blockedId = 11;
    failedDownloadOperation(function () use ($relative) { fileman_Download::openPublicDownload($relative); }, 'Deny blocked restoration');
    core_Users::$role = 'admin';
    failedDownloadOperation(function () use ($relative) { fileman_Download::openPublicDownload($relative); }, 'Deny blocked restoration even for an administrator');
    verifyDownload(!file_exists($publicPath), 'No public copy of a blocked file');
    core_Users::$role = 'partner';
    fileman_Files::$blockedId = 0;
    rename($original, $fixtureRoot . '/away.txt');
    verifyDownload(!fileman_Download::getDownloadUrl('synthetic-handler') && !file_exists($publicPath)
        && count(core_Manager::$records) === 1, 'Keep a valid address when the original is temporarily missing');
    rename($fixtureRoot . '/away.txt', $original);
    symlink($original, $publicPath);
    verifyDownload(!fileman_Download::getDownloadUrl('synthetic-handler') && is_link($publicPath)
        && count(core_Manager::$records) === 1, 'Never follow a symlink during restoration');
    unlink($publicPath);
    fileman_Data::$records[101]->md5 = md5('other');
    verifyDownload(!fileman_Download::getDownloadUrl('synthetic-handler') && !file_exists($publicPath)
        && count(core_Manager::$records) === 1, 'Do not republish damaged source bytes');
    fileman_Data::$records[101]->md5 = md5_file($original);
    verifyDownload(fileman_Download::getDownloadUrl('synthetic-handler', 5) === $url && count(core_Manager::$records) === 1
        && (core_Manager::$records[1]->expireOn ?? '') > $expires, 'Explicit renewal after restoration extends only the existing record');
    $pathUrl = fileman_Download::getDownloadUrl($original, 1, 'path');
    $pathCopy = core_Manager::$records[2];
    verifyDownload($pathCopy->fileId === md5($original . filemtime($original))
        && $pathUrl === 'https://example.invalid/sbf/_dl_/' . $pathCopy->prefix . '/source.txt',
        'Native path publication retains its identity and URL');
    $nativePath = ($pathCopy->prefix ?? '') . '/source.txt';
    unlink(EF_DOWNLOAD_DIR . '/' . $nativePath);
    verifyDownload(!fileman_Download::openPublicDownload($nativePath) && !file_exists(EF_DOWNLOAD_DIR . '/' . $nativePath),
        'A path hash alone cannot identify a source file');
    verifyDownload(fileman_Download::getDownloadUrl($original, 1, 'path') === $pathUrl
        && count(core_Manager::$records) === 2 && is_file(EF_DOWNLOAD_DIR . '/' . $nativePath), 'The original path and mtime can restore their copy');
    verifyDownload(fileman_Download::revokePublicFile($pathCopy->fileId) === 1 && is_file($original)
        && !file_exists(EF_DOWNLOAD_DIR . '/' . $pathCopy->prefix . '/source.txt'),
        'Revocation also removes a native path publication without touching its source');
    $duringCopy = clone fileman_Files::$records['synthetic-handler'];
    $duringCopy->_version = 1;
    $duringCopy->fileHnd = 'synthetic-handler-1';
    fileman_Files::$records[$duringCopy->fileHnd] = $duringCopy;
    core_Manager::$markOnSave = true;
    verifyDownload(!fileman_Download::getDownloadUrl($duringCopy->fileHnd) && count(core_Manager::$records) === 1
        && count(glob(EF_DOWNLOAD_DIR . '/*/report.txt')) === 1, 'A verdict during publication also revokes the new version URL');
    core_Manager::$markOnSave = false;
    fileman_Files::$blockedId = 0;
    cls::$instance = new fileman_Download(array(new DownloadPolicy()));
    verifyDownload(fileman_Download::getDownloadUrl('synthetic-handler', 1, 'handler', false) === '/sbf/_dl_/' . $first->prefix . '/report.txt',
        'An observing hook preserves the native relative URL');
    DownloadPolicy::$override = true;
    DownloadPolicy::$result = '/authenticated/file';
    $before = fileman_Files::$fetchCalls + core_Manager::$fetchCalls;
    $rows = serialize(core_Manager::$records);
    foreach (array('handler', 'path', 'url') as $type) {
        verifyDownload(fileman_Download::getDownloadUrl('synthetic-source', 7, $type, false) === '/authenticated/file',
            'The hook can replace each source type before public lookup or publication');
        verifyDownload(end(DownloadPolicy::$calls) === array('synthetic-source', 7, $type, false), 'Hook receives all download arguments');
    }
    verifyDownload($before === fileman_Files::$fetchCalls + core_Manager::$fetchCalls && $rows === serialize(core_Manager::$records),
        'Replacement creates no file metadata and performs no public-source lookup');
    DownloadPolicy::$result = false;
    verifyDownload(fileman_Download::getDownloadUrl('synthetic-handler') === false, 'A hook may explicitly decline publication');
    unlink($publicPath);
    failedDownloadOperation(function () use ($relative) { fileman_Download::openPublicDownload($relative); }, 'Policy also applies to an existing address');
    verifyDownload(!file_exists($publicPath), 'A denied request has no public side effect');
    DownloadPolicy::$override = false;
    fileman_Download::getDownloadUrl('synthetic-handler');
    Request::$values = array('fh' => 'synthetic-handler');
    $versions = array(
        1 => (object) array('version' => 1, 'dataId' => 101, 'from' => '2025-01-01'),
        2 => (object) array('version' => 2, 'dataId' => 102, 'from' => '2025-01-03'),
    );
    DownloadVersions::setVersions($versions);
    doc_Containers::$documents = array(10 => new DownloadDocument(2), 20 => new DownloadDocument(1));
    $file = fileman_Files::$records['synthetic-handler'];
    $file->dataId = 102;
    $old = clone $file;
    $old->_version = 1;
    $old->dataId = 101;
    verifyDownload(fileman_Versions::canReadVersion($old) && !fileman_Versions::canReadVersion($file),
        'The first document grants just its own version');
    verifyDownload(!fileman_Versions::canReadVersion($old, 0) && fileman_Versions::canReadVersion($file, 1),
        'Anonymous and internal readers have different access');
    $before = count(DownloadPolicy::$calls);
    failedDownloadOperation(function () { cls::$instance->act_Download(); }, 'Download requires the selected version');
    failedDownloadOperation(function () { cls::$instance->act_Serve(); }, 'Inline serving requires the selected version');
    verifyDownload(!fileman::$lastUse && !fileman::$extracted && count(DownloadPolicy::$calls) == $before,
        'An unavailable version is neither logged, published nor extracted');
    doc_Containers::$documents[20]->reader = 2;
    verifyDownload(fileman_Versions::canReadVersion($old) && fileman_Versions::canReadVersion($file),
        'A second share independently grants the second version');
    $second = clone $file;
    $second->_version = 2;
    $versions[3] = (object) array('version' => 3, 'dataId' => 103, 'from' => '2025-01-05');
    DownloadVersions::setVersions($versions);
    $file->dataId = 103;
    verifyDownload(fileman_Versions::canReadVersion($old) && fileman_Versions::canReadVersion($second)
        && !fileman_Versions::canReadVersion($file), 'A third, unshared version stays private');
    foreach (array('rejected', 'draft', 'pending') as $state) {
        doc_Containers::$documents[10]->state = $state;
        verifyDownload(!fileman_Versions::canReadVersion($old) && fileman_Versions::canReadVersion($second),
            'Only an eligible document grants its version: ' . $state);
    }
    DownloadVersions::setVersions(array());
    serveDownloadFixture();
    $expectedHeaders = array('Content-Type' => 'text/plain', 'Content-Length' => filesize($original),
        'Content-Disposition' => 'inline; filename="report.txt"', 'Cache-Control' => 'public, max-age=3600', 'Pragma' => 'public');
    verifyDownload(DownloadPolicy::$headers === $expectedHeaders, 'Unmodified serve headers retain every native value');
    $expectedHeaders['Cache-Control'] = 'private, no-store';
    $expectedHeaders['Pragma'] = 'no-cache';
    Request::$values['preview'] = 1;
    serveDownloadFixture();
    verifyDownload(DownloadPolicy::$headers === $expectedHeaders, 'The first inline preview cannot outlive an edit of the same handle');
    unset(Request::$values['preview']);
    DownloadVersions::setVersions(array_slice($versions, 0, 2, true));
    $file->dataId = 102;
    serveDownloadFixture();
    verifyDownload(DownloadPolicy::$headers === $expectedHeaders, 'A versioned inline response is private');
    DownloadVersions::setVersions(array());
    DownloadPolicy::$private = true;
    serveDownloadFixture();
    verifyDownload(DownloadPolicy::$headers === $expectedHeaders, 'A policy changes only the requested serve headers');
    DownloadPolicy::$deny = true;
    $before = count(fileman::$extracted);
    failedDownloadOperation(function () { cls::$instance->act_Serve(); }, 'A serve policy may refuse before reading file content');
    verifyDownload(count(fileman::$extracted) === $before, 'Denied serve does not extract the source file');
    DownloadPolicy::$deny = false;

    // Външното сваляне използва разрешения dataId, дори манипулаторът вече да сочи други данни.
    $snapshot = $fixtureRoot . '/old.txt';
    file_put_contents($snapshot, 'Shared revision');
    fileman_Data::$records[101] = (object) array('path' => $snapshot, 'fileLen' => filesize($snapshot), 'md5' => md5_file($snapshot));
    $old->fileHnd = 'synthetic-handler-1';
    $old->_fileHnd = 'synthetic-handler';
    $rows = serialize(core_Manager::$records);
    $download = fileman_Download::openDownload($old);
    verifyDownload(stream_get_contents($download['stream']) === 'Shared revision', 'Stream the granted bytes');
    fclose($download['stream']);
    $headers = $download['headers'];
    verifyDownload(($headers['Content-Length'] ?? null) === filesize($snapshot)
        && strpos($headers['Content-Disposition'] ?? '', 'attachment; filename="report.txt"') === 0
        && ($headers['Cache-Control'] ?? '') === 'private, no-store' && !isset($headers['Location']),
        'Send an attachment without caching or redirecting');
    verifyDownload($rows === serialize(core_Manager::$records) && file_get_contents($publicPath) === 'Synthetic report content',
        'A direct download neither creates nor refreshes public copies');
    $tag = $headers['ETag'] ?? '';
    verifyDownload(($headers['Accept-Ranges'] ?? '') === 'bytes' && $tag !== '' && $tag[0] === '"', 'Offer a validator for resuming the selected version');
    $size = filesize($snapshot);
    $server = $_SERVER;
    foreach (array(
        array('GET', 'bytes=7-', $tag, 206, 7, 8, 'bytes 7-14/15'),
        array('GET', 'bytes=1-3', null, 206, 1, 3, 'bytes 1-3/15'),
        array('GET', 'bytes=-4', null, 206, 11, 4, 'bytes 11-14/15'),
        array('GET', 'bytes=12-99', null, 206, 12, 3, 'bytes 12-14/15'),
        array('GET', 'bytes=15-', null, 416, 0, 0, 'bytes */15'),
        array('GET', 'bytes=7-', '"other"', 200, 0, $size, null),
        array('GET', 'bytes=7-', 'W/' . $tag, 200, 0, $size, null),
        array('GET', 'bytes=0-1,4-7', null, 200, 0, $size, null),
        array('HEAD', 'bytes=1-', null, 200, 0, $size, null),
    ) as list($method, $range, $validator, $status, $offset, $length, $contentRange)) {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['HTTP_RANGE'] = $range;
        $_SERVER['HTTP_IF_RANGE'] = $validator;
        $download = fileman_Download::openDownload($old);
        fclose($download['stream']);
        $headers = $download['headers'];
        verifyDownload($download['status'] === $status && $download['offset'] === $offset && $headers['Content-Length'] === $length
            && ($headers['Content-Range'] ?? null) === $contentRange && $headers['ETag'] === $tag
            && $headers['Cache-Control'] === 'private, no-store', $method . ' ' . $range);
    }
    $_SERVER = $server;
    foreach (array('png' => 'image/png', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'mp4' => 'video/mp4',
        'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'aac' => 'audio/aac', 'html' => 'application/octet-stream',
        'svg' => 'application/octet-stream', 'docx' => 'application/octet-stream') as $ext => $type) {
        $media = clone $old;
        $media->name = 'sample.' . $ext;
        $download = fileman_Download::openDownload($media);
        fclose($download['stream']);
        $headers = $download['headers'];
        verifyDownload(($headers['Content-Type'] ?? '') === $type && strpos($headers['Content-Disposition'] ?? '', 'attachment;') === 0
            && ($headers['Cache-Control'] ?? '') === 'private, no-store', 'Download type and disposition: ' . $ext);
    }
    doc_Containers::$documents[10]->state = 'active';
    $recording = clone $old;
    $recording->name = 'clip.mp4';
    fileman_Files::$records['clip01-1'] = $recording;
    DownloadVersions::setVersions($versions);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_RANGE'] = 'bytes=2-5';
    $play = fileman_Download::openPlayback('clip01-1', 'video');
    verifyDownload($play['status'] === 206 && $play['headers']['Content-Type'] === 'video/mp4'
        && $play['headers']['Content-Length'] === 4 && $play['headers']['Accept-Ranges'] === 'bytes'
        && strpos($play['headers']['Content-Disposition'], 'inline;') === 0
        && stream_get_contents($play['stream'], 4, $play['offset']) === 'ared',
        'Playback seeks in the exact shared version without publishing it');
    fclose($play['stream']);
    doc_Containers::$documents[10]->state = 'rejected';
    failedDownloadOperation(function () { fileman_Download::openPlayback('clip01-1', 'video'); }, 'Recheck rights on every range');
    doc_Containers::$documents[10]->state = 'active';
    failedDownloadOperation(function () { fileman_Download::openPlayback('clip01-1', 'audio'); }, 'Reject a different media type');
    $recording->name = 'clip.html';
    failedDownloadOperation(function () { fileman_Download::openPlayback('clip01-1', 'video'); }, 'Never serve arbitrary files inline');
    $recording->name = 'clip.m4a';
    $_SERVER['REQUEST_METHOD'] = 'HEAD';
    $play = fileman_Download::openPlayback('clip01-1', 'audio');
    verifyDownload($play['status'] === 200 && $play['headers']['Content-Type'] === 'audio/mp4'
        && $play['headers']['Content-Length'] === filesize($snapshot) && $rows === serialize(core_Manager::$records),
        'HEAD uses audio type without making a public link');
    fclose($play['stream']);
    $_SERVER = $server;
    DownloadPolicy::$deny = true;
    failedDownloadOperation(function () { fileman_Download::openPlayback('clip01-1', 'audio'); }, 'Playback honors the serving policy');
    DownloadPolicy::$deny = false;
    $recording->dangerRate = 1;
    failedDownloadOperation(function () { fileman_Download::openPlayback('clip01-1', 'audio'); }, 'A late risk verdict stops playback');
    unset(fileman_Files::$records['clip01-1']);
    doc_Containers::$documents[10]->state = 'pending';
    DownloadVersions::setVersions(array());
    DownloadPolicy::$override = true;
    DownloadPolicy::$result = false;
    failedDownloadOperation(function () use ($old) { fileman_Download::openDownload($old); }, 'Honor the download policy');
    DownloadPolicy::$override = false;
    DownloadPolicy::$deny = true;
    failedDownloadOperation(function () use ($old) { fileman_Download::openDownload($old); }, 'Honor the serving policy');
    DownloadPolicy::$deny = false;
    foreach (array('state' => 'rejected', 'dangerRate' => 0.000001, 'dataId' => 999) as $field => $value) {
        $blocked = clone $old;
        $blocked->{$field} = $value;
        failedDownloadOperation(function () use ($blocked) { fileman_Download::openDownload($blocked); }, 'Refuse unavailable content: ' . $field);
    }

    fileman_Files::$blockedId = 11;
    $before = count(fileman::$extracted);
    failedDownloadOperation(function () use ($old) { fileman_Download::openDownload($old); }, 'Late verdict on a shared revision');
    failedDownloadOperation(function () { cls::$instance->act_Serve(); }, 'Late verdict on inline content');
    failedDownloadOperation(function () { cls::$instance->act_Download(); }, 'Late verdict on direct download');
    verifyDownload(!fileman_Download::getDownloadUrl('synthetic-handler'), 'A blocked file cannot renew an existing publication');
    failedDownloadOperation(function () use ($old) { fileman_Download::openDownload($old, true); }, 'A partner cannot request risk review');
    $rows = serialize(core_Manager::$records);
    foreach (array('admin', 'debug') as $role) {
        core_Users::$role = $role;
        failedDownloadOperation(function () { cls::$instance->act_Serve(); }, 'Risk review does not permit inline content: ' . $role);
        verifyDownload(count(fileman::$extracted) === $before, 'Blocked content was not extracted: ' . $role);
        failedDownloadOperation(function () use ($old) { fileman_Download::openDownload($old); }, 'Review must be explicit: ' . $role);
        $download = fileman_Download::openDownload($old, true);
        verifyDownload(stream_get_contents($download['stream']) === 'Shared revision'
            && $download['headers']['Cache-Control'] === 'private, no-store' && !isset($download['headers']['Location'])
            && $rows === serialize(core_Manager::$records) && file_get_contents($publicPath) === 'Synthetic report content',
            'Risk review streams only the requested revision without publishing it: ' . $role);
        fclose($download['stream']);
    }
    $rejected = clone $old;
    $rejected->state = 'rejected';
    failedDownloadOperation(function () use ($rejected) { fileman_Download::openDownload($rejected, true); }, 'Review excludes rejected files');
    DownloadPolicy::$deny = true;
    failedDownloadOperation(function () use ($old) { fileman_Download::openDownload($old, true); }, 'Review respects the serving policy');
    DownloadPolicy::$deny = false;
    core_Users::$role = 'partner';
    fileman_Files::$blockedId = 0;

    $duplicate = (object) array('id' => 2, 'fileId' => 11, 'prefix' => 'B00002', 'fileName' => 'copy.txt');
    core_Manager::$records[2] = $duplicate;
    mkdir(EF_DOWNLOAD_DIR . '/B00002');
    file_put_contents(EF_DOWNLOAD_DIR . '/B00002/copy.txt', 'Synthetic report content');
    file_put_contents(EF_DOWNLOAD_DIR . '/B00002/keep.txt', 'Unrelated file');
    $unrelated = (object) array('id' => 3, 'fileId' => 22, 'prefix' => 'C00003', 'fileName' => 'public.txt');
    core_Manager::$records[3] = $unrelated;
    mkdir(EF_DOWNLOAD_DIR . '/C00003');
    file_put_contents(EF_DOWNLOAD_DIR . '/C00003/public.txt', 'Public fixture');
    core_Manager::$records[8] = (object) array('id' => 8, 'fileId' => '11v2', 'prefix' => 'V00008', 'fileName' => 'old.txt');
    core_Manager::$records[9] = (object) array('id' => 9, 'fileId' => '111v2', 'prefix' => 'V00009', 'fileName' => 'other.txt');
    verifyDownload(fileman_Download::revokePublicFile(11, true) === 3 && !isset(core_Manager::$records[8])
        && isset(core_Manager::$records[9]), 'Revoke the handle and its own versions only');
    verifyDownload(fileman_Download::revokePublicFile('111v2') === 1, 'A version identity can be revoked separately');
    verifyDownload(is_file($original) && !file_exists($publicPath) && !file_exists(EF_DOWNLOAD_DIR . '/B00002/copy.txt')
        && is_file(EF_DOWNLOAD_DIR . '/B00002/keep.txt') && is_file(EF_DOWNLOAD_DIR . '/C00003/public.txt')
        && isset(core_Manager::$records[3]), 'Revocation preserves source, unrelated files and unrelated addresses');
    verifyDownload(!is_dir(EF_DOWNLOAD_DIR . '/' . $first->prefix) && is_dir(EF_DOWNLOAD_DIR . '/B00002'),
        'Only empty generated directories are removed');
    verifyDownload(fileman_Download::revokePublicFile(11) === 0, 'Revocation is idempotent');

    $hash = md5('synthetic-path-source');
    core_Manager::$records[4] = (object) array('id' => 4, 'fileId' => $hash, 'prefix' => 'D00004', 'fileName' => 'missing.txt');
    verifyDownload(fileman_Download::revokePublicFile($hash) === 1, 'Path-hash records and already absent copies are supported');
    foreach (array(null, array(), 0, -1, '0', '../source', "11' OR 1", 'xyz') as $bad) {
        failedDownloadOperation(function () use ($bad) { fileman_Download::revokePublicFile($bad); }, 'Invalid source identities are rejected');
    }
    foreach (array(array('../bad', 'x.txt'), array('A00005', '../source.txt'), array('A00005', 'nested\\file.txt'),
        array('A00005', "bad\0.txt"), array('A00005', '.'), array('A00005', '..')) as $bad) {
        core_Manager::$records[5] = (object) array('id' => 5, 'fileId' => 33, 'prefix' => $bad[0], 'fileName' => $bad[1]);
        failedDownloadOperation(function () { fileman_Download::revokePublicFile(33); }, 'Unsafe stored paths cannot escape the public-copy root');
        verifyDownload(isset(core_Manager::$records[5]) && is_file($original), 'Rejected paths preserve metadata and source files');
    }
    $outside = $fixtureRoot . '/outside';
    mkdir($outside);
    file_put_contents($outside . '/source.txt', 'Outside fixture');
    symlink($outside, EF_DOWNLOAD_DIR . '/E00005');
    core_Manager::$records[5] = (object) array('id' => 5, 'fileId' => 33, 'prefix' => 'E00005', 'fileName' => 'source.txt');
    failedDownloadOperation(function () { fileman_Download::revokePublicFile(33); }, 'Directory symlinks cannot redirect cleanup');
    verifyDownload(is_file($outside . '/source.txt') && isset(core_Manager::$records[5]), 'Outside symlink targets remain untouched');
    unlink(EF_DOWNLOAD_DIR . '/E00005');
    mkdir(EF_DOWNLOAD_DIR . '/E00005');
    mkdir(EF_DOWNLOAD_DIR . '/E00005/source.txt');
    failedDownloadOperation(function () { fileman_Download::revokePublicFile(33); }, 'Unexpected directories are reported as cleanup failures');
    verifyDownload(isset(core_Manager::$records[5]), 'Failed cleanup retains metadata for retry');
    rmdir(EF_DOWNLOAD_DIR . '/E00005/source.txt');
    symlink($outside . '/source.txt', EF_DOWNLOAD_DIR . '/E00005/source.txt');
    verifyDownload(fileman_Download::revokePublicFile(33) === 1 && is_file($outside . '/source.txt'),
        'A generated file symlink is removed without following it to the original');

    // A former temporary source has a different path/mtime identity, but identical bytes.
    $ordinaryContent = str_repeat('x', filesize($original));
    file_put_contents(EF_DOWNLOAD_DIR . '/C00003/public.txt', $ordinaryContent);
    $aliasId = md5('/no-longer-existing/temporary-source.txt' . '123456');
    core_Manager::$records[6] = (object) array('id' => 6, 'fileId' => $aliasId, 'prefix' => 'F00006', 'fileName' => 'renamed.txt');
    mkdir(EF_DOWNLOAD_DIR . '/F00006');
    $alias = EF_DOWNLOAD_DIR . '/F00006/renamed.txt';
    copy($original, $alias);
    core_Manager::$records[7] = (object) array('id' => 7, 'fileId' => 44, 'prefix' => 'G00007', 'fileName' => 'other-name.txt');
    mkdir(EF_DOWNLOAD_DIR . '/G00007');
    copy($original, EF_DOWNLOAD_DIR . '/G00007/other-name.txt');
    failedDownloadOperation(function () use ($alias) { fileman_Download::revokePublicContent($alias); },
        'Content cleanup refuses an original inside the public-copy directory');
    verifyDownload(fileman_Download::revokePublicContent($original) === 2 && !file_exists($alias)
        && !isset(core_Manager::$records[6]) && !isset(core_Manager::$records[7]),
        'Matching content revokes old alias-path and handler copies regardless of filename');
    verifyDownload(isset(core_Manager::$records[3]) && file_get_contents(EF_DOWNLOAD_DIR . '/C00003/public.txt') === $ordinaryContent
        && file_get_contents($original) === 'Synthetic report content', 'Content cleanup preserves different bytes of the same length and the source');
    verifyDownload(fileman_Download::revokePublicContent($original) === 0, 'Content cleanup is idempotent');

    core_Manager::$records[6] = (object) array('id' => 6, 'fileId' => $aliasId, 'prefix' => 'F00006', 'fileName' => 'renamed.txt');
    mkdir(EF_DOWNLOAD_DIR . '/F00006');
    symlink($original, $alias);
    failedDownloadOperation(function () use ($original) { fileman_Download::revokePublicContent($original); },
        'Content matching refuses symlinks without following the source');
    verifyDownload(isset(core_Manager::$records[6]) && is_link($alias) && is_file($original), 'Failed symlink inspection preserves metadata and source');
    unlink($alias);
    mkdir($alias);
    failedDownloadOperation(function () use ($original) { fileman_Download::revokePublicContent($original); },
        'Invalid public copy types are reported instead of silently losing retry metadata');
    verifyDownload(isset(core_Manager::$records[6]), 'Failed content cleanup retains metadata for retry');
    rmdir($alias);
    copy($original, $alias);
    core_Manager::$records[6]->fileName = '../source.txt';
    failedDownloadOperation(function () use ($original) { fileman_Download::revokePublicContent($original); },
        'Content matching validates paths before opening files');
    core_Manager::$records[6]->fileName = 'renamed.txt';
    verifyDownload(fileman_Download::revokePublicContent($original) === 1 && !file_exists($alias),
        'A retry succeeds after invalid metadata is repaired');
    verifyDownload(file_get_contents($original) === 'Synthetic report content', 'All checks leave the source bytes unchanged');

    $historyUrl = fileman_Download::getDownloadUrl('synthetic-handler-1');
    $history = end(core_Manager::$records);
    $historyPath = EF_DOWNLOAD_DIR . '/' . ($history->prefix ?? '') . '/report.txt';
    unlink($historyPath);
    verifyDownload(($history->fileId ?? '') === '11v1' && fileman_Download::getDownloadUrl('synthetic-handler-1') === $historyUrl
        && file_get_contents($historyPath) === 'Shared revision', 'Only the requested historical revision restores its own address');
    unlink($historyPath);
    $history->expireOn = dt::timestamp2Mysql(time() - 1);
    verifyDownload(fileman_Download::getDownloadUrl('synthetic-handler-1') !== $historyUrl && !file_exists($historyPath),
        'An expired prefix is never reissued');
    $count = count(core_Manager::$records);
    $renewed = fileman_Download::getDownloadUrl('synthetic-handler-1');
    verifyDownload(count(core_Manager::$records) === $count && $renewed !== $historyUrl, 'Skip expired duplicates on later requests');
} finally {
    removeDownloadFixture($fixtureRoot);
}
echo "PASS: {$checks} download policy checks\n";
