<?php

// php -n docstatus/tests/notes.php - самостоятелен тест без база и приложение.
//
// Статуси на документи (docstatus_Notes): записване с проверки, видимост по споделяне,
// затваряне и правата за него, броене и най-висока сериозност, редовете и блокът под
// документа, инвалидиране на кеша на документа.
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });

$checks = 0;
function check($condition, $message) { global $checks; if (!$condition) throw new RuntimeException($message); $checks++; }
class ExpectationFailed extends RuntimeException {}
function expect($condition, ...$args) { if (!$condition) throw new ExpectationFailed($args[0] ?? 'Expectation failed'); }
function rejected($callback) { try { $callback(); } catch (ExpectationFailed $e) { return $e->getMessage(); } return false; }
function tr($text) { return $text; }
function getRetUrl() { return array(); }
class Request { public static $id; public static function get($name, $type) { return self::$id; } }
class Redirect { public function __construct($url, $message) {} }

class NotesQuery
{
    public $conditions = array(), $rows;
    public function __construct($rows) { $this->rows = array_values($rows); }
    public function where($condition)
    {
        $sql = is_array($condition) ? str_replace('[#1#]', (string) $condition[1], $condition[0]) : $condition;
        $this->conditions[] = $sql;
        if (preg_match('/^#(\w+) = \'?([^\']*?)\'?$/', $sql, $m)) {
            $this->rows = array_values(array_filter($this->rows, function ($r) use ($m) { return (string) ($r->{$m[1]} ?? '') === $m[2]; }));
        }
        return $this;
    }
    public function orderBy($field, $direction) { return $this; }
    public function fetch() { $row = array_shift($this->rows); return $row ? clone $row : null; }
}
class core_Manager
{
    public static $records = array(), $logs = array();
    public $title = 'Статуси на документи';
    public function __call($method, $args) { return $this->{$method . '_'}(...$args); }
    public static function getQuery() { return new NotesQuery(self::$records); }
    public static function fetch($id, $fields = '*', $cache = true) { return isset(self::$records[(int) $id]) ? clone self::$records[(int) $id] : null; }
    public static function save($rec, $fields = null)
    {
        if (empty($rec->id)) { $rec->id = count(self::$records) + 1; $rec->createdOn = date('Y-m-d H:i:s', 1700000000 + $rec->id); $rec->createdBy = core_Users::getCurrent(); }
        $rec->modifiedBy = core_Users::getCurrent();
        $rec->modifiedOn = '2026-10-29 10:00:00';
        $saved = clone (self::$records[$rec->id] ?? (object) array('id' => $rec->id));
        foreach ((array) $rec as $key => $value) {
            if ($fields === null || in_array($key, array_map('trim', explode(',', $fields)), true)) $saved->{$key} = $value;
        }
        self::$records[$rec->id] = $saved;
        static::on_AfterSave(new static(), $rec->id, $rec, $fields);
        return $rec->id;
    }
    public static function getVerbal($rec, $field) { return '<div class="richtext">' . htmlspecialchars($rec->{$field}) . '</div>'; }
    /** Повтаря реда от core_Manager: базовите роли от can*, после собствената кука */
    public function getRequiredRoles($action, $rec = null, $userId = null)
    {
        $roles = $this->{'can' . ucfirst($action)} ?? 'admin';
        static::on_AfterGetRequiredRoles($this, $roles, $action, $rec, $userId);
        return $roles;
    }
    public static function haveRightFor($action, $rec = null, $userId = null)
    {
        return core_Users::haveRole(cls::get(get_called_class())->getRequiredRoles($action, $rec, $userId), $userId);
    }
    public static function requireRightFor($action, $rec = null, $userId = null) { expect(static::haveRightFor($action, $rec, $userId), 'Access denied'); }
    public function logWrite($message, $id) { self::$logs[] = array($message, $id); }
}
class core_Master extends core_Manager {}
class core_RowToolbar
{
    public $links = array();
    public static function createIfNotExists(&$toolbar) { if (!$toolbar) $toolbar = new self(); }
    public function addLink($caption, $url, $attr) { $this->links[$caption] = array($url, $attr); }
}
/** Класовете по id, както core_Classes ги регистрира в приложението */
class cls
{
    public static $byId = array(42 => 'SourceProcess', 43 => 'core_Master_Source');
    public static function get($class) { $class = self::$byId[$class] ?? $class; return new $class(); }
    public static function load($class, $silent = false) { return isset(self::$byId[$class]) || class_exists($class); }
}
class core_Users
{
    public static $current = 7, $rolesByUser = array(3 => array('admin'), 7 => array('powerUser'), 9 => array('powerUser'), 5 => array('powerUser'));
    public static function getCurrent() { return self::$current; }
    public static function haveRole($roles, $userId = null)
    {
        $userId = $userId ?: self::$current;
        foreach (array_map('trim', explode(',', $roles)) as $role) {
            if ($role === 'no_one') return false;
            if (in_array($role, self::$rolesByUser[$userId] ?? array(), true)) return true;
        }
        return false;
    }
}
class type_Keylist { public static function isIn($key, $list) { return strpos((string) $list, '|' . $key . '|') !== false; } }
class keylist { public static function fromArray($ids) { ksort($ids); return '|' . implode('|', array_keys($ids)) . '|'; } }
class core_Classes { public static function getId($name) { return array_search($name, cls::$byId, true) ?: null; } }
class DocumentRef
{
    public $rec;
    public function __construct($rec) { $this->rec = $rec; }
    public function haveRightFor($action, $userId = null) { return !in_array($this->rec->docId, doc_Containers::$denied, true); }
    public function getLink($len) { return '<a>#Doc' . $this->rec->docId . '</a>'; }
}
class doc_Containers
{
    public static $denied = array();
    public static function fetch($id, $fields = '*', $cache = true) { return in_array((int) $id, array(100, 200), true) ? (object) array('id' => (int) $id, 'docId' => (int) $id, 'docClass' => 5) : null; }
    public static function getDocument($rec) { return new DocumentRef(is_object($rec) ? $rec : self::fetch($rec)); }
}
class doc_DocumentCache { public static $invalidated = array(); public static function cacheInvalidation($containerId, $userId = null) { self::$invalidated[] = $containerId; } }
class crm_Profiles { public static function createLink($userId) { return '<a>user' . $userId . '</a>'; } }
class dt { public static function mysql2verbal($value, $format) { return 'at ' . $value; } }
class ht
{
    public static $links = array();
    public static function createLink($body, $url, $warning = false, $attr = array())
    {
        self::$links[] = array($url, $warning, $attr);
        $attr = is_array($attr) ? $attr : array('attr' => $attr);
        return '<a href="' . json_encode($url) . '" class="' . ($attr['class'] ?? '') . '">' . ($body === '' ? ($attr['title'] ?? '') : $body) . '</a>';
    }
}
class ET
{
    public $content;
    public function __construct($content = '') { $this->content = $content; }
    public function append($content) { $this->content .= (string) $content; return $this; }
    public function getContent() { return $this->content; }
    public function __toString() { return $this->content; }
}
/** Източник с описание на статуса и източник без такова */
class SourceProcess { public $title = 'Обработка на фактури'; public function getDocStatusSource($id, $rec) { return 'source-' . $id; } }
class core_Master_Source extends core_Master { public $title = 'Мастер'; }

require dirname(__DIR__) . '/Notes.class.php';

$Notes = new docstatus_Notes();

// Записване с проверки
foreach (array(array(0, 'message', 'x'), array(999, 'message', 'x'), array(100, 'fatal', 'x'), array(100, 'error', "  \n "), array(100, 'error', str_repeat('я', 1001))) as $args) {
    check(rejected(function () use ($args) { docstatus_Notes::add(...$args); }) !== false, 'Invalid status is rejected: ' . json_encode($args));
}
check(!core_Manager::$records && !doc_DocumentCache::$invalidated, 'Rejected statuses leave nothing behind');
$id = docstatus_Notes::add(100, 'message', "  Обработен, създадена #Inv123  ", array('sourceClass' => 'SourceProcess', 'sourceId' => 8));
$rec = core_Manager::$records[$id];
check($rec->containerId === 100 && $rec->severity === 'message' && $rec->text === 'Обработен, създадена #Inv123' && $rec->state === 'active' && $rec->createdBy === 7, 'The status is stored trimmed and active');
check($rec->sourceClass === 42 && $rec->sourceId === 8 && !isset($rec->sharedUsers), 'The source class name resolves to its id');
check(array_unique(doc_DocumentCache::$invalidated) === array(100), 'Adding a status invalidates the document cache');
check(docstatus_Notes::add(100, 'error', 'Липсва доставчик', array('sharedUsers' => array(9), 'sourceClass' => 42)) === 2 && core_Manager::$records[2]->sharedUsers === '|9|' && core_Manager::$records[2]->sourceClass === 42 && !isset(core_Manager::$records[2]->sourceId), 'Shared users and a numeric source class are accepted');
check(docstatus_Notes::add(100, 'warning', 'Проверете сумата', array('sharedUsers' => '|5|')) === 3 && docstatus_Notes::add(200, 'error', 'Друг документ') === 4, 'More statuses');

// Видимост
$shared = core_Manager::$records[2];
check(docstatus_Notes::canSee(core_Manager::$records[1], 5) && docstatus_Notes::canSee(core_Manager::$records[1], 0), 'A status without sharing is visible to everyone who sees the document');
check(docstatus_Notes::canSee($shared, 9) && docstatus_Notes::canSee($shared, 7) && docstatus_Notes::canSee($shared, 3), 'A shared status is visible to the listed users, the author and admins');
check(!docstatus_Notes::canSee($shared, 5) && !docstatus_Notes::canSee($shared, 0), 'Others and anonymous users do not see it');
check(array_keys(docstatus_Notes::getFor(100, 5)) === array(1, 3) && array_keys(docstatus_Notes::getFor(100, 9)) === array(1, 2) && array_keys(docstatus_Notes::getFor(100, 7)) === array(1, 2, 3) && array_keys(docstatus_Notes::getFor(100, 0)) === array(1), 'getFor() filters by visibility');
check(docstatus_Notes::getVisibilityCondition(3) === null, 'Admins need no SQL restriction');
check(docstatus_Notes::getVisibilityCondition(7) === "(#sharedUsers IS NULL OR #sharedUsers = '' OR #createdBy = 7 OR LOCATE('|7|', #sharedUsers))", 'The list restriction matches canSee()');
check(docstatus_Notes::getVisibilityCondition(0) === "(#sharedUsers IS NULL OR #sharedUsers = '')", 'Anonymous users see only unshared statuses');

// Броене и най-висока сериозност
check(docstatus_Notes::countActive(100, 7) === array(3, 'error') && docstatus_Notes::countActive(100, 5) === array(2, 'warning') && docstatus_Notes::countActive(100, 0) === array(1, 'message') && docstatus_Notes::countActive(300, 7) === array(0, null), 'Count and top severity follow visibility');

// Затваряне и правата за него
$roles = function ($action, $rec, $userId) use ($Notes) { return $Notes->getRequiredRoles($action, $rec, $userId); };
check($roles('close', $shared, 7) === 'powerUser' && $roles('close', $shared, 3) === 'powerUser', 'The author and an admin may close');
check($roles('close', $shared, 9) === 'no_one' && $roles('close', $shared, 5) === 'no_one', 'A shared user or a stranger may not close');
check(docstatus_Notes::haveRightFor('close', $shared, 7) && !docstatus_Notes::haveRightFor('close', $shared, 9), 'haveRightFor() composes the roles');
doc_DocumentCache::$invalidated = array();
$closed = docstatus_Notes::close(2);
check($closed->state === 'closed' && core_Manager::$records[2]->state === 'closed' && array_unique(doc_DocumentCache::$invalidated) === array(100), 'Closing stores the state and invalidates the cache');
$invalidated = doc_DocumentCache::$invalidated;
check(docstatus_Notes::close(2)->state === 'closed' && doc_DocumentCache::$invalidated === $invalidated, 'Closing again changes nothing');
check($roles('close', core_Manager::$records[2], 7) === 'no_one', 'A closed status cannot be closed again');
check(array_keys(docstatus_Notes::getFor(100, 7)) === array(1, 3) && array_keys(docstatus_Notes::getFor(100, 7, false)) === array(1, 2, 3), 'Closed statuses leave the document but stay in the history');
check(docstatus_Notes::countActive(100, 7) === array(2, 'warning'), 'The top severity follows the active statuses');
check(rejected(function () { docstatus_Notes::close(999); }) !== false, 'A missing status cannot be closed');

// Добавяне - само с достъп до документа
check($roles('add', (object) array('containerId' => 100), 7) === 'powerUser' && $roles('add', null, 7) === 'powerUser', 'Adding needs the base role');
check($roles('add', (object) array('containerId' => 999), 7) === 'no_one' && $roles('add', (object) array(), 7) === 'no_one', 'A missing document refuses statuses - no generic add form');
check($Notes->listAddBtn === false, 'The list has no generic add button');
doc_Containers::$denied = array(100);
check($roles('add', (object) array('containerId' => 100), 7) === 'no_one' && !docstatus_Notes::canAccessDocument(100), 'Without access to the document there is no adding');
doc_Containers::$denied = array();

// Редовете под документа
$rows = $Notes->prepareRows(100, 7);
check(count($rows) === 2 && $rows[0]->severity === 'message' && $rows[0]->text === '<div class="richtext">Обработен, създадена #Inv123</div>' && $rows[0]->author === '<a>user7</a>' && strpos($rows[0]->time, 'at ') === 0, 'Rows carry the verbal text, the author and the time');
check($rows[0]->source === 'source-8' && $rows[1]->source === '', 'The source describes itself when it can');
check($rows[0]->closeUrl === array('docstatus_Notes', 'close', 1, 'ret_url' => true) && $rows[0]->createdOn === core_Manager::$records[1]->createdOn, 'The author gets a close link');
check($Notes->prepareRows(100, 5)[0]->closeUrl === null, 'A stranger gets no close link');
$html = docstatus_Notes::renderBlock(100, 7)->getContent();
check(strpos($html, "<div class='docstatus-block'>") === 0 && substr_count($html, "class='docstatus-row") === 2, 'The block renders one row per status');
check(strpos($html, "docstatus-row docstatus-message'><span class='docstatus-text'><div class=\"richtext\">Обработен, създадена #Inv123</div></span><span class='docstatus-meta'><a>user7</a> · at ") !== false && strpos($html, '· source-8</span>') !== false, 'A row shows text, author, time and source');
check(strpos($html, 'docstatus-warning') !== false && strpos($html, 'docstatus-close') !== false && strpos($html, 'docstatus-more') === false, 'Severity classes, the close link and no "more" link');
check(docstatus_Notes::renderBlock(300, 7) === null, 'No block without statuses');

// Повече от MAX_ROWS реда - последните, плюс връзка „Още“
for ($i = 1; $i <= 6; $i++) docstatus_Notes::add(200, 'message', 'Ред ' . $i);
$html = docstatus_Notes::renderBlock(200, 7)->getContent();
check(substr_count($html, "class='docstatus-row") === docstatus_Notes::MAX_ROWS && strpos($html, 'Ред 1</div>') === false && strpos($html, 'Ред 6</div>') !== false && strpos($html, 'Още (2)') !== false, 'Only the last rows are shown with a link to the rest');

// Източник без описание - заглавието на класа
$rec = core_Manager::$records[docstatus_Notes::add(100, 'message', 'От мастер', array('sourceClass' => 'core_Master_Source', 'sourceId' => 0))];
check(docstatus_Notes::getSourceVerbal($rec) === 'Мастер' && docstatus_Notes::getSourceVerbal((object) array('sourceClass' => null)) === '', 'A source without a link shows its title');
check(docstatus_Notes::getSeverities() === array('message', 'warning', 'error'), 'Severities in ascending order');

// Оттегляне: авторът остава изпълняващият потребител и при статус с AI източник.
cls::$byId[44] = 'ai_Dialogs';
cls::$byId[45] = 'llm_Sessions';
$ownId = docstatus_Notes::add(100, 'error', 'Тест за оттегляне', array('sharedUsers' => array(9)));
$dialogId = docstatus_Notes::add(100, 'message', 'От Аида в разговор', array('sourceClass' => 'ai_Dialogs', 'sourceId' => 15));
$sessionId = docstatus_Notes::add(100, 'message', 'От Аида в сесия', array('sourceClass' => 'llm_Sessions', 'sourceId' => 20));
foreach (array($ownId, $dialogId, $sessionId) as $id) {
    $rec = core_Manager::$records[$id];
    check(docstatus_Notes::haveRightFor('reject', $rec, 7), 'The author may withdraw a manual, dialog or session status');
    foreach (array(9, 5, 3, 0, -1) as $userId) {
        check(!docstatus_Notes::haveRightFor('reject', $rec, $userId), 'Shared users, other users, admins and non-users cannot withdraw another author status');
    }
}
doc_Containers::$denied = array(100);
check(!docstatus_Notes::haveRightFor('reject', core_Manager::$records[$ownId], 7), 'The author needs current document access');
Request::$id = $ownId;
check(rejected(function () use ($Notes) { $Notes->act_Reject(); }) === 'Access denied', 'The action refuses an author who lost document access');
doc_Containers::$denied = array();
core_Users::$current = 9;
check(rejected(function () use ($Notes) { $Notes->act_Reject(); }) === 'Access denied', 'A direct request by a shared user is refused');
check(core_Manager::$records[$ownId]->state === 'active' && !core_Manager::$logs, 'Refused requests do not mutate or log a withdrawal');
core_Users::$current = 7;
$original = clone core_Manager::$records[$ownId];
doc_DocumentCache::$invalidated = array();
$Notes->act_Reject();
$withdrawn = core_Manager::$records[$ownId];
check($withdrawn->state === 'rejected' && $withdrawn->text === $original->text && $withdrawn->createdBy === $original->createdBy && $withdrawn->createdOn === $original->createdOn, 'Withdrawal preserves the text and original author and date');
check($withdrawn->modifiedBy === 7 && $withdrawn->modifiedOn === '2026-10-29 10:00:00', 'Withdrawal persists its author and date');
check(doc_DocumentCache::$invalidated === array(100) && core_Manager::$logs === array(array('Оттегляне на статус', $ownId)), 'Withdrawal invalidates the document cache and writes an audit log');
check(rejected(function () use ($Notes) { $Notes->act_Reject(); }) === 'Access denied', 'A repeated withdrawal is refused without changing the audit');
check(!isset(docstatus_Notes::getFor(100, 7)[$ownId]) && isset(docstatus_Notes::getFor(100, 7, false)[$ownId]), 'Withdrawn statuses leave the active API but stay in history');
check(docstatus_Notes::close($ownId)->state === 'rejected', 'Closing cannot erase a withdrawal');
$rows = $Notes->prepareRows(100, 7);
$withdrawnRows = array_values(array_filter($rows, function ($row) { return $row->severity === 'rejected'; }));
check(count($withdrawnRows) === 1 && $withdrawnRows[0]->closeUrl === null && $withdrawnRows[0]->rejectUrl === null, 'Withdrawn rows have no mutation actions');
check(strpos($withdrawnRows[0]->rejection, 'Оттеглен от <a>user7</a> · at 2026-10-29 10:00:00') !== false, 'The document row shows the withdrawal author and date');
ht::$links = array();
$html = docstatus_Notes::renderBlock(100, 7)->getContent();
check(strpos($html, 'docstatus-rejected') !== false && strpos($html, 'Тест за оттегляне') !== false && strpos($html, 'Оттеглени статуси (1)') !== false, 'Withdrawal remains visible under the document');
$rejectLinks = array_filter(ht::$links, function ($link) { return ($link[0][1] ?? null) === 'reject'; });
check(count($rejectLinks) > 0 && count(array_filter($rejectLinks, function ($link) { return $link[1] === 'Да се оттегли ли статусът?' && $link[2]['ef_icon'] === 'img/16/reject.png'; })) === count($rejectLinks), 'Every withdrawal icon has the native confirmation warning');
check(strpos(docstatus_Notes::renderBlock(100, 5)->getContent(), 'Оттеглени статуси') === false, 'The withdrawal trace respects status sharing');
foreach (array($dialogId, $sessionId) as $id) {
    Request::$id = $id;
    $Notes->act_Reject();
    check(core_Manager::$records[$id]->state === 'rejected' && core_Manager::$records[$id]->sourceId > 0, 'An AI status can be withdrawn without losing its source');
}
for ($i = 0; $i < docstatus_Notes::MAX_ROWS; $i++) docstatus_Notes::add(100, 'message', 'По-нов статус ' . $i);
$html = docstatus_Notes::renderBlock(100, 7)->getContent();
check(strpos($html, 'Оттеглени статуси (3)') !== false && strpos($html, 'Тест за оттегляне') === false, 'The trace remains visible when newer rows push withdrawn rows out of the preview');
check($roles('reject', core_Manager::$records[2], 7) === 'powerUser', 'The author can also withdraw a closed status from history');
$verbalize = new ReflectionMethod('docstatus_Notes', 'on_AfterRecToVerbal');
$verbalize->setAccessible(true);
$row = (object) array('text' => 'Original text');
$verbalize->invokeArgs(null, array($Notes, &$row, $withdrawn, array('-list' => true)));
check($row->text === '<del>Original text</del>' && strpos($row->state, 'Оттеглен от') === 0 && !isset($row->_rowTools), 'History shows crossed-out text and audit information without actions');
$row = (object) array('text' => 'Active text');
$verbalize->invokeArgs(null, array($Notes, &$row, core_Manager::$records[1], array('-list' => true)));
check(isset($row->_rowTools->links['Оттегляне']) && strpos($row->_rowTools->links['Оттегляне'][1], 'warning=Да се оттегли ли статусът?') !== false, 'The list has the same confirmed withdrawal action');

echo "OK ({$checks} checks)\n";
