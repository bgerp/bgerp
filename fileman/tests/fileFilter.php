<?php
// php fileman/tests/fileFilter.php — филтри преди страницирането, без база на приложението.
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
class type_Bigint {
    public function fromVerbal($value) { return $this->fromVerbal_($value); }
}
class cls {
    public static function get($class) { return new $class(); }
}
function tr($text) { return $text === 'Картинки' ? 'Images' : $text; }
class fileman_Log { public $db; }
class fileman_Files { public $db; }
class doc_Files { public $db; }
require dirname(__DIR__) . '/FileSize.class.php';
require dirname(__DIR__) . '/FileFilter.class.php';

class FilterQuery
{
    public $mvc;
    public $where = array();
    public $joins = array();
    function __construct($class = 'fileman_Log') {
        $this->mvc = new $class();
        $this->mvc->db = $this;
    }
    function escape($value) { return addslashes($value); }
    function EXT($field, $table, $params) { $this->joins[$field] = $table; }
    function where($sql) { $this->where[] = $sql; }
}
function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
function recent($search, $type = '', $size = '') {
    $query = new FilterQuery();
    $text = fileman_FileFilter::applyRecent($query, (object) array('search'=>$search, 'fileType'=>$type, 'sizeRange'=>$size));
    check(!$query->joins, 'The recent list already has the name and size');
    return array($text, implode(' AND ', $query->where));
}

list($text, $sql) = recent('фактура .PDF <5 MB');
check($text === 'фактура' && strpos($sql, "IN ('pdf')") !== false && strpos($sql, '#fileSize < 5242880') !== false, 'Combined search');
list($text, $sql) = recent('*.JPG .png >= 1,5 мб <=2MiB', 'Images');
check($text === '' && strpos($sql, "'jpg','png'") !== false && strpos($sql, '#fileSize >= 1572864') !== false &&
    strpos($sql, '#fileSize <= 2097152') !== false, 'Extensions, localized decimal sizes and inclusive bounds');
check(recent('doc.v2.pdf ".png >1 MB"') === array('doc.v2.pdf ".png >1 MB"', ''), 'Names and quoted text');
check(recent('>5KB') === array('', '#fileSize > 5120'), 'KB');
check(recent('=0') === array('', '#fileSize = 0'), 'Zero bytes');
check(recent('.pdf', 'Картинки') === array('', '1 = 0'), 'Contradictory filters');
check(recent('', '  ', 'small') === array('', '#fileSize < 1048576'), 'Below 1 MB');
check(recent('', '', 'medium') === array('', '#fileSize >= 1048576 AND #fileSize < 10485760'), 'From 1 to 10 MB');
check(recent('', '', 'large') === array('', '#fileSize >= 10485760 AND #fileSize < 104857600'), 'From 10 to 100 MB');
check(recent('', '', 'huge') === array('', '#fileSize >= 104857600'), 'From 100 MB');
check(recent('abc', '', 'unknown') === array('abc', ''), 'Unrecognized range');
check(fileman_FileFilter::getExtensions(' .PDF, .docx txt') === array('pdf', 'docx', 'txt'), 'Free type list');
foreach (array('doc_Files', 'fileman_Files') as $class) {
    $query = new FilterQuery($class);
    fileman_FileFilter::apply($query, null, null);
    check(!$query->joins && !$query->where, 'Without filters');
    fileman_FileFilter::apply($query, array('jpg'), 'small');
    check(isset($query->joins['fileName']) === ($class === 'doc_Files') &&
        $query->joins['dataLen'] === 'fileman_Data' && in_array('#dataLen < 1048576', $query->where), 'Original file lists');
}
echo "Recent files, document files and My files filters OK\n";
