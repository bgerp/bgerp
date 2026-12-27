<?php


/**
 * Показва статусите на документа (docstatus_Notes): редовете под хендъла и бутон „Статус“ в
 * скритата част (▽) на лентата. Закача се на всички мениджъри (family) и действа само за
 * документи, само на екран - не в печат, PDF, имейл и текстов експорт.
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
class docstatus_plg_Document extends core_Plugin
{


    /**
     * Документ ли е мениджърът и показва ли се на екран
     *
     * @param core_Mvc $mvc
     *
     * @return bool
     */
    protected static function isApplicable($mvc)
    {
        if (!$mvc->hasPlugin('doc_DocumentPlg')) {

            return false;
        }

        return !Mode::is('text', 'xhtml') && !Mode::is('printing') && !Mode::is('pdf') && !Mode::is('text', 'plain') && !Mode::is('renderForLlm');
    }


    /**
     * Редовете за единичния изглед
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (!isset($fields['-single']) || empty($rec->containerId) || !self::isApplicable($mvc)) {

            return;
        }
        if ($block = docstatus_Notes::renderBlock($rec->containerId)) {
            $row->__docStatusBlock = $block;
        }
    }


    /**
     * Редовете влизат под хендъла на документа
     */
    public static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        if (!empty($data->row->__docStatusBlock)) {
            $tpl->append($data->row->__docStatusBlock, 'ABOVE_LETTER_HEAD');
            $tpl->push('docstatus/css/notes.css', 'CSS');
        }
    }


    /**
     * Бутон за нов статус в лентата на документа
     */
    public static function on_AfterPrepareSingleToolbar($mvc, $data)
    {
        if (empty($data->rec->containerId) || !self::isApplicable($mvc)) {

            return;
        }
        if (docstatus_Notes::haveRightFor('add', (object) array('containerId' => $data->rec->containerId))) {
            $data->toolbar->addBtn('Статус', array('docstatus_Notes', 'add', 'containerId' => $data->rec->containerId, 'ret_url' => true),
                'ef_icon=img/16/star_2.png,title=Нов статус под документа - съобщение или предупреждение или грешка,row=2,order=38');
        }
    }
}
