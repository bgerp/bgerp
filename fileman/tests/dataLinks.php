<?php
// php fileman/tests/dataLinks.php — реалните промени на брояча в изолирана таблица.
if (PHP_SAPI !== 'cli') exit;
if (!class_exists('SQLite3')) exit("SKIP: sqlite3 is not installed\n");
define('EF_UPLOADS_PATH', '/test/uploads');
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
require dirname(__DIR__) . '/Data.class.php';

class core_Manager
{
    public $dbTableName = 'test_data';
    public $db;
    public $doReplication = true;
    public $updates = 0;

    public function dbTableUpdated()
    {
        ++$this->updates;
    }
}

class cls
{
    public static $mvc;
    public static function get($name)
    {
        if ($name !== 'fileman_Data') throw new RuntimeException($name);
        return self::$mvc;
    }
}

class str
{
    public static function phpToMysqlName($name)
    {
        return $name;
    }
}

class LinkTestDb
{
    public $db;
    public function query($sql, $silent, $replicate)
    {
        if ($silent || !$replicate || !$this->db->exec($sql)) throw new RuntimeException($sql);
        return true;
    }
}

$data = cls::$mvc = new fileman_Data();
$data->db = new LinkTestDb();
$db = $data->db->db = new SQLite3(':memory:');
$db->exec("CREATE TABLE test_data (id INTEGER PRIMARY KEY, links INTEGER NOT NULL, processed TEXT)");
$db->exec("INSERT INTO test_data VALUES (11, 0, NULL), (12, 3, 'yes')");
function checkLinks($links, $processed, $updates)
{
    global $db, $data;
    $rec = $db->querySingle('SELECT links, processed FROM test_data WHERE id = 11', true);
    if ($rec['links'] !== $links || $rec['processed'] !== $processed || $data->updates !== $updates ||
        $db->querySingle('SELECT links FROM test_data WHERE id = 12') !== 3) {
        throw new RuntimeException('Unexpected file link count or cache state after update ' . $updates);
    }
}

fileman_Data::increaseLinks(11);
checkLinks(1, null, 1);
$db->exec("UPDATE test_data SET processed = 'yes' WHERE id = 11");
fileman_Data::increaseLinks(11);
checkLinks(2, 'no', 2);
$data->decreaseLinks(11);
checkLinks(1, 'no', 3);
$data->decreaseLinks(11);
checkLinks(0, 'no', 4);
$data->decreaseLinks(11);
checkLinks(0, 'no', 5);
echo "File data link counts OK\n";
