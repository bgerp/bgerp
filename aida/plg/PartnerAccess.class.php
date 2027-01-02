<?php


/**
 * Правата на партньора за документите от разговора му с Аида (виж aida_PartnerAccess::grants()).
 * Закача се само докато работи командата; менюто и бутоните в портала не се променят.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2027 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_plg_PartnerAccess extends core_Plugin
{
    public static function on_BeforeGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if (aida_PartnerAccess::grants($mvc, $action, $rec, $userId) !== 'single') return;
        $res = 'partner';

        return false;
    }


    /** Забраните на самия документ (затворена папка, неподходяща нишка) остават */
    public static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if ($res === 'no_one' || aida_PartnerAccess::grants($mvc, $action, $rec, $userId) !== 'add') return;
        $res = trim($res . ',partner', ',');
    }
}
