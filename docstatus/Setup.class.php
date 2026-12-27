<?php


/**
 * Пакет за статуси на документи: кратки редове под хендъла на документа, в които човек,
 * процес или AI отбелязват съобщение, предупреждение или грешка за документа
 * (виж docstatus_Notes и docstatus_plg_Document).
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
class docstatus_Setup extends core_ProtoSetup
{


    /**
     * Версия на пакета
     */
    public $version = '0.1';


    /**
     * Описание на модула
     */
    public $info = 'Статуси на документи - кратки редове под хендъла на документа';


    /**
     * Мениджър - входна точка в пакета
     */
    public $startCtr = 'docstatus_Notes';


    /**
     * Списък с мениджърите, които съдържа пакета
     */
    public $managers = array(
        'docstatus_Notes',
    );


  

    /**
     * Зареждане на данните
     */
    public function loadSetupData($itr = '')
    {
        $res = parent::loadSetupData($itr);

        // Плъгинът се закача на всички мениджъри и действа само за документи (doc_DocumentPlg)
        $Plugins = cls::get('core_Plugins');
        $res .= $Plugins->installPlugin('Статуси на документи', 'docstatus_plg_Document', 'core_Master', 'family');

        return $res;
    }
}
