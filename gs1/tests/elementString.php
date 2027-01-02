<?php

// Разчитане на GS1 кодове. Пуска се с: php gs1/tests/elementString.php. Без база и мрежа.
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
require dirname(__DIR__) . '/ElementString.class.php';

$gs = "\x1D";
$cases = array(
    'артикул и дата' => array('010858800904570011260505', '8588009045700'),
    'само артикул' => array('0108588009045700', '8588009045700'),
    'вид на кода отпред' => array(']C10108588009045700112605', '8588009045700'),
    'разделител отпред' => array("{$gs}010858800904570010AB{$gs}21X", '8588009045700'),
    'печатен вид' => array('(01)08588009045700(11)260505', '8588009045700'),
    'печатен вид, датата е първа' => array('(11)260505(01) 08588009045700', '8588009045700'),
    'артикулът е след датата' => array('112605050108588009045700', '8588009045700'),
    'артикулът е след партидата' => array("10AB01{$gs}0108588009045700", '8588009045700'),
    'палет: SSCC и съдържание' => array('00385880090000000014' . '0208588009045700' . '3740', '8588009045700'),
    'кашон с водеща цифра 1' => array('0118588009045707', '8588009045700'),
    'EAN8' => array('0100000096385074', '96385074'),
    'грешна контролна цифра' => array('0108588009045701112605', null),
    'партида без разделител' => array('10AB0108588009045700', null),
    'обикновен EAN13' => array('8588009045700', null),
    'непълен номер' => array('01085880090457', null),
    'само нули' => array('0100000000000000', null),
    'връзка' => array('https://example.com/01/08588009045700', null),
    'текст' => array('Art528', null),
    'празно' => array('', null),
    'null' => array(null, null),
);
$failed = 0;
foreach ($cases as $name => $case) {
    $res = gs1_ElementString::getEan($case[0]);
    if ($res !== $case[1]) {
        $failed++;
        echo "FAIL {$name}: " . var_export($res, true) . ', очаква се ' . var_export($case[1], true) . "\n";
    }
}
echo $failed ? "{$failed} грешки\n" : 'OK: ' . count($cases) . " случая\n";
exit($failed ? 1 : 0);
