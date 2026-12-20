<?php


/**
 * Проверки на подсказката при недостиг на движения към зона.
 *
 * @category  bgerp
 * @package   rack
 *
 * @author    Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class rack_tests_ZoneDetails extends unit_Class
{
    public static function test_MovementShortageHint(rack_ZoneDetails $mvc)
    {
        $method = new ReflectionMethod($mvc, 'getMovementShortageHint');
        $method->setAccessible(true);

        core_Lg::push('bg');
        try {
            $pcs = cat_UoM::fetchBySysId('pcs');
            $rec = (object) array('packagingId' => $pcs->id ?? null, 'quantityInPack' => 1);
            $stock = (object) array('quantity' => 1050, 'quantityOnZones' => 1050);
            $hint = $method->invoke(null, $rec, $stock, 400, 0, 0, 3)->getContent();
            ut::expectEqual(strpos($hint, 'вече е в зони') !== false, true);
            ut::expectEqual(strpos($hint, 'За заявените 400') !== false, true);
            ut::expectEqual(strpos($hint, 'няма генерирани движения') !== false, true);
            ut::expectEqual(strpos($hint, '[#'), false);

            $hint = $method->invoke(null, $rec, null, 400, 0, 0, 3)->getContent();
            ut::expectEqual(strpos($hint, 'Няма наличност в склада') !== false, true);

            // Дори всичко да е преместено в текущата зона, общото количество не покрива заявката.
            $stock->quantity = $stock->quantityOnZones = 250;
            $hint = $method->invoke(null, $rec, $stock, 400, 250, 250, 3)->getContent();
            ut::expectEqual(strpos($hint, 'Наличността в склада (250') !== false, true);
            ut::expectEqual(strpos($hint, '250 от 400') !== false, true);
            ut::expectEqual(strpos($hint, 'За още 150') !== false, true);

            // От 350 бр. с движения 250 вече са в зоната и 100 още чакат вземане.
            $stock->quantity = 1050;
            $stock->quantityOnZones = 950;
            $hint = $method->invoke(null, $rec, $stock, 400, 350, 250, 3)->getContent();
            ut::expectEqual(strpos($hint, 'по палетместата и на пода') !== false, true);
            ut::expectEqual(strpos($hint, 'За още 50') !== false, true);
        } finally {
            core_Lg::pop();
        }
    }
}
