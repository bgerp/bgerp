<?php


/**
 * Отваряне на офис файлове в Euro-Office от изгледа на файла и от контекстното му меню
 *
 * @category  vendors
 * @package   eurooffice
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class eurooffice_Plugin extends core_Plugin
{
    /**
     * Бутон в изгледа на файла
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$res, $data)
    {
        $rec = $data->rec ?? null;
        $toolbar = $data->toolbar ?? null;
        if (!is_object($rec) || !$toolbar || !eurooffice_Sessions::canOpen($rec)) {

            return;
        }

        list($title, $hint) = self::getCaption($rec);
        $toolbar->addBtn($title, array('eurooffice_Sessions', 'edit', 'fh' => $rec->fileHnd), "id=btn-eurooffice,ef_icon=img/16/page_white_edit.png,title={$hint}", array('target' => '_blank', 'order' => 7));
    }


    /**
     * Бутон в контекстното меню на файла
     */
    public static function on_AfterPrepareContextMenu($mvc, $tpl, $fRec)
    {
        if (!eurooffice_Sessions::canOpen($fRec)) {

            return;
        }

        list($title, $hint) = self::getCaption($fRec);
        $tpl->append(ht::createLink(tr($title), array('eurooffice_Sessions', 'edit', 'fh' => $fRec->fileHnd), null, array('ef_icon' => 'img/16/page_white_edit.png', 'target' => '_blank', 'title' => $hint, 'class' => 'button')));
    }


    /**
     * Надписът и подсказката: редакция или само четене
     *
     * @return array
     */
    protected static function getCaption($fRec)
    {
        if (eurooffice_Sessions::canEdit($fRec)) {

            return array('Редактиране', 'Редактиране на файла в нов таб');
        }

        return array('Отваряне', 'Отваряне на файла за четене в нов таб');
    }
}
