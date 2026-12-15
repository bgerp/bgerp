<?php

/**
 * Отваряне на цитирани документи със синтетични записи в паметта.
 *
 * @category  bgerp
 * @package   doclog
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */

// php doclog/tests/citations.php
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
class core_exception_Expect extends RuntimeException {}
function expect($ok) { if (!$ok) throw new core_exception_Expect(); }
function expect404($ok) { expect($ok); }
class core_Manager {}
class core_Users
{
    public static $internal = false;
    public static function isPowerUser() { return self::$internal; }
}
class Mode
{
    public static $stack = array();
    public static function push($key, $value) { self::$stack[] = $key; }
    public static function pop($key) { if (array_pop(self::$stack) !== $key) throw new RuntimeException('Unexpected mode'); }
}
class CitationDocument
{
    public static $sender = 7;
    public $id, $links, $state = 'active', $canEmailDraft = false;
    public function __construct($id, $links = array()) { $this->id = $id; $this->links = $links; }
    public function fetch() { return $this; }
    public function getHandle() { return 'Doc' . $this->id; }
    public function getLinkedDocuments($userId, $data)
    {
        if ($userId !== self::$sender) throw new RuntimeException('Unexpected sender');
        if ($userId === -1 && !in_array('isSystemCanSingle', Mode::$stack, true)) throw new RuntimeException('System mode');

        return $this->links;
    }
}
class doc_Containers
{
    public static $documents, $author = 7;
    public static function getDocument($cid) { return self::$documents[$cid]; }
    public static function fetch($cid) { return (object) array('createdBy' => self::$author); }
    public static function fetchField($cid, $field) { return self::$author; }
}
require dirname(__DIR__) . '/Documents.class.php';
class CitationHistory extends doclog_Documents
{
    public static $actions, $marked = 0;
    public static function fetchByMid($mid) { return self::$actions[$mid] ?? null; }
    public static function fetch($condition) { return is_array($condition) ? null : (self::$actions[$condition] ?? null); }
    protected static function markAsOpened($action, $parent) { self::$marked++; return $action; }
}
function verifyCitation($cid, $mid, $allowed)
{
    global $checks;
    $before = CitationHistory::$marked;
    try {
        $action = CitationHistory::opened($cid, $mid);
        $ok = ($action->containerId ?? null) === $cid;
    } catch (core_exception_Expect $e) {
        $ok = false;
    }
    if ($ok !== $allowed || CitationHistory::$marked !== $before + (int) $allowed || Mode::$stack) {
        throw new RuntimeException("Unexpected result for document {$cid}, action {$mid}");
    }
    $checks++;
}

$checks = 0;
$letter = new CitationDocument(10, array('Doc20' => 'Doc20'));
$note = new CitationDocument(20, array('Doc30' => 'Doc30'));
doc_Containers::$documents = array(10 => $letter, 20 => $note, 30 => new CitationDocument(30));
foreach (array(1 => array('send', 10, null), 2 => array('open', 20, 1), 3 => array('open', 30, 2), 4 => array('print', 20, null)) as $id => $row) {
    CitationHistory::$actions[$id] = (object) array('id' => $id, 'action' => $row[0], 'containerId' => $row[1],
        'parentId' => $row[2], 'data' => (object) array('sendedBy' => 7));
}
verifyCitation(20, 1, true);
verifyCitation(20, 2, true);
verifyCitation(30, 2, true);
verifyCitation(30, 3, true);
verifyCitation(30, 1, false);
$letter->state = 'rejected';
verifyCitation(20, 1, false);
verifyCitation(20, 2, false);
verifyCitation(30, 2, false);
verifyCitation(30, 3, false);
verifyCitation(20, 4, true);
core_Users::$internal = true;
verifyCitation(20, 2, true);
core_Users::$internal = false;
$letter->state = 'draft';
verifyCitation(20, 2, false);
$letter->canEmailDraft = true;
verifyCitation(20, 2, true);
$letter->state = 'active';
verifyCitation(30, 3, true);
CitationHistory::$actions[4]->data = new stdClass();
verifyCitation(30, 4, true);
doc_Containers::$author = CitationDocument::$sender = -1;
CitationHistory::$actions[1]->data = (object) array('sendedBy' => -1, 'isSystemCanSingle' => true);
verifyCitation(30, 3, true);
$note->links = array();
verifyCitation(30, 3, false);
doc_Containers::$author = CitationDocument::$sender = 7;
CitationHistory::$actions[1]->data = (object) array('sendedBy' => 7);
verifyCitation(20, 2, true);
$letter->links = array();
verifyCitation(20, 2, false);
CitationHistory::$actions[2]->parentId = 99;
verifyCitation(20, 2, false);
CitationHistory::$actions[2]->parentId = 3;
verifyCitation(20, 2, false);
echo "citations: {$checks} checks passed.\n";
