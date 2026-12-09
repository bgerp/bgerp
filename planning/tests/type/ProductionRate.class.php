<?php


/**
 * Проверки за въвеждане на производствена норма.
 *
 * @category  bgerp
 * @package   planning
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class planning_tests_type_ProductionRate extends unit_Class
{
    /**
     * Структурираната норма изисква изрично посочена мярка.
     */
    public static function test_RequiresUnit(planning_type_ProductionRate $type)
    {
        foreach (array(array(), array('cL' => 20), array('cL' => 20, 'cR' => null),
                       array('cL' => 20, 'cR' => ' '), array('cL' => 20, 'cR' => array())) as $input) {
            $rate = clone $type;
            ut::expectEqual($rate->fromVerbal($input) === false, true);
            ut::expectEqual($rate->error, 'Посочете мерна единица за производствената норма');
        }
    }


    /**
     * Изричната мярка, числото в секунди и празното поле запазват значението си.
     */
    public static function test_ValidInput(planning_type_ProductionRate $type)
    {
        ut::expectEqual($type->fromVerbal(array('cL' => 2)) === false, true);
        ut::expectEqual($type->fromVerbal(array('cL' => 2, 'cR' => 'minPer10')), '120|minPer10');
        ut::expectEqual($type->error, '');
        ut::expectEqual($type->fromVerbal('20'), 20);
        ut::expectEqual($type->fromVerbal(array('cL' => '', 'cR' => 'secsPer1')) === null, true);
        ut::expectEqual($type->fromVerbal(null) === null, true);
        ut::expectEqual($type->fromVerbal(array('cR' => 'secsPer1')) === false, true);
    }
}
