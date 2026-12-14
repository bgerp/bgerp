<?php


/**
 * Отваряне на офис файлове в Euro-Office от изгледа на файла и от контекстното му меню
 *
 * @category  vendors
 * @package   eurooffice
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class eurooffice_Plugin extends core_Plugin
{
    /**
     * След конфликт редакторът записва само в копието
     */
    public static function on_AfterIsBeingEdited($mvc, &$res, $fh)
    {
        if (!$res) {
            $query = eurooffice_Sessions::getQuery();
            $query->where(array(
                "#state = 'active' AND ((#fileHnd = '[#1#]' AND #conflictFh IS NULL) OR #conflictFh = '[#1#]')", $fh
            ));
            $query->show('fileHnd,conflictFh,members');
            while ($session = $query->fetch()) {
                if (eurooffice_Sessions::hasLiveMember($session)) {
                    $res = true;
                    break;
                }
            }
        }
    }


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
        $fh = $rec->fileHnd ?? '';
        $toolbar->addBtn($title, array('eurooffice_Sessions', 'edit', 'fh' => $fh), "id=btn-eurooffice,ef_icon=img/16/page_white_edit.png,title={$hint}", array('target' => '_blank', 'order' => 7));
        if (eurooffice_Sessions::canEditCopy($rec)) {
            $toolbar->addBtn('Редактиране на копие||Edit a copy', array('eurooffice_Sessions', 'editCopy', 'fh' => $fh), 'ef_icon=img/16/copy16.png', array('target' => '_blank', 'order' => 8));
        }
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
        $fh = $fRec->fileHnd ?? '';
        $tpl->append(ht::createLink(tr($title), array('eurooffice_Sessions', 'edit', 'fh' => $fh), null, array('ef_icon' => 'img/16/page_white_edit.png', 'target' => '_blank', 'title' => $hint, 'class' => 'button')));
        if (eurooffice_Sessions::canEditCopy($fRec)) {
            $tpl->append(ht::createLink(tr('Редактиране на копие||Edit a copy'), array('eurooffice_Sessions', 'editCopy', 'fh' => $fh), null, array('ef_icon' => 'img/16/copy16.png', 'target' => '_blank', 'class' => 'button')));
        }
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
