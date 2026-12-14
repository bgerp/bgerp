<?php


/**
 * Файловете на документа (prodfiles_Files) като табче „Файлове“ в изгледа на документ - артикул, запитване
 *
 * @category  bgerp
 * @package   prodfiles
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class prodfiles_plg_DocumentFiles extends core_Plugin
{
    /**
     * Детайлът се добавя към детайлите на документа
     */
    public static function on_BeforeAttachDetails(core_Mvc $mvc, &$res, &$details)
    {
        $details = arr::make($details);
        $details['ProdFiles'] = 'prodfiles_Files';
        $details = arr::fromArray($details);
    }
}
