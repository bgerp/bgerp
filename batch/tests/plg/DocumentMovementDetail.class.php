<?php


/**
 * Проверки на кешираната информация за партидните движения на ред.
 *
 * @category  bgerp
 * @package   batch
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class batch_tests_plg_DocumentMovementDetail extends unit_Class
{
    /**
     * След редакция само промененият ред се прочита наново и отново се кешира.
     */
    public function test_RowInfoCache($Plugin)
    {
        $mvc = new core_Mvc();
        $mvc->loadSingle(get_class($Plugin));
        $mvc->invoke('AfterDescription');
        $mvc->valiorFld = 'valior';

        $row = (object) array('id' => 1, 'productId' => 7, 'quantity' => 5, 'storeId' => 2,
            'containerId' => 3, 'valior' => '2026-01-15', 'state' => 'draft');
        $other = clone $row;
        $other->id = 2;
        $firstInfo = $mvc->getRowInfo($row);
        $otherInfo = $mvc->getRowInfo($other);
        ut::expectEqual($mvc->getRowInfo($row) === $firstInfo, true);

        $row->quantity = 6;
        $mvc->invoke('AfterUpdate', array($row, array('quantity' => 'quantity'), null));
        $updated = $mvc->getRowInfo($row);
        ut::expectEqual($updated->quantity ?? null, 6);
        ut::expectEqual($mvc->getRowInfo($row) === $updated, true);
        ut::expectEqual($mvc->getRowInfo($other) === $otherInfo, true);
    }
}
