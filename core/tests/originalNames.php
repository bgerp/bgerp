<?php

// core_Lg::pushOriginalNames(): имената остават оригинални само докато важи езикът, с който са поискани.
if (PHP_SAPI !== 'cli') exit("Run from CLI.\n");
$root = dirname(__DIR__, 2);
function expect($ok, ...$a) { if (!$ok) throw new RuntimeException(is_string($a[0] ?? null) ? $a[0] : 'expect'); }
function defIfNot($n, $v) { if (!defined($n)) define($n, $v); }
function countR($v) { return is_array($v) ? count($v) : 0; }
class core_Manager {}
class core_Session { public static $mute = false; public static function getDecoratePrefix() { return "t"; } public static function get($n) { return null; } public static function set($n, $v) {} }
class str { public static function utf2ascii($s) { return strtr($s, array('Ц'=>'Ts','е'=>'e','н'=>'n','т'=>'t','р'=>'r','а'=>'a','л'=>'l')); } }
require $root . '/core/Mode.class.php';
class_alias('core_Mode', 'Mode');
require $root . '/core/Lg.class.php';
$n = 0;
function check($ok, $msg) { global $n; if (!$ok) { echo "FAIL: $msg\n"; exit(1); } $n++; }
Mode::set('lg', 'bg');
check(core_Lg::transliterate('Централен') === 'Централен', 'Cyrillic language keeps the name');
core_Lg::push('en');
check(core_Lg::transliterate('Централен') === 'Tsentralen', 'English transliterates by default');
core_Lg::pushOriginalNames();
check(core_Lg::transliterate('Централен') === 'Централен', 'Original names are kept while requested');
core_Lg::push('en');
check(core_Lg::transliterate('Централен') === 'Tsentralen', 'A nested language change transliterates again');
core_Lg::pop();
check(core_Lg::transliterate('Централен') === 'Централен', 'Back in the requesting scope the names are original');
core_Lg::popOriginalNames();
check(core_Lg::transliterate('Централен') === 'Tsentralen', 'After the scope ends transliteration returns');
core_Lg::pop();
check(!count(Mode::$stack) && core_Lg::transliterate('Централен') === 'Централен', 'The Mode stack is balanced');
echo "Original names: $n checks passed.\n";
