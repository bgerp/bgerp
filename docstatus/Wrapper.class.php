<?php


/**
 * Клас 'docstatus_Wrapper'
 *
 * Поддържа системното меню и табовете на пакета 'docstatus'
 *
 * @category  smart
 * @package   docstatus
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class docstatus_Wrapper extends plg_ProtoWrapper
{


    /**
     * Описание на табовете
     */
    public function description()
    {
        $this->TAB('docstatus_Notes', 'Статуси', 'ceo, admin');
    }
}
