<?php


/**
 * Вход към редактора от файла, последните файлове и диалога за прикачване.
 *
 * @package   minipaint
 * @license   GPL 3
 */
class minipaint_Plugin extends core_Plugin
{
    public static function on_AfterDescription($mvc)
    {
        if ($mvc instanceof fileman_Files || $mvc instanceof fileman_Versions) {
            $mvc->fetchFieldsBeforeDelete = trim($mvc->fetchFieldsBeforeDelete . ',fileHnd,dataId', ',');
        }
    }


    public static function on_AfterDelete($mvc, &$count, $query)
    {
        if ($count && ($mvc instanceof fileman_Files || $mvc instanceof fileman_Versions)) {
            foreach ($query->getDeletedRecs() as $rec) {
                minipaint_Projects::releaseUnused($rec->fileHnd, $mvc instanceof fileman_Files ? null : $rec->dataId);
            }
        }
    }


    public static function on_AfterPrepareSingleToolbar($mvc, &$res, $data)
    {
        if (!empty($data->toolbar) && minipaint_Editor::canEdit($data->rec ?? null)) {
            $data->toolbar->addBtn('Редактиране||Edit', array('minipaint_Editor', 'edit', 'fh' => $data->rec->fileHnd),
                'id=btn-minipaint,ef_icon=img/16/palette.png,title=Редактиране с miniPaint', array('target' => '_blank', 'order' => 7));
        }
    }


    public static function on_AfterPrepareContextMenu($mvc, $tpl, $file)
    {
        if (minipaint_Editor::canEdit($file)) {
            $tpl->append(ht::createLink(tr('Редактиране||Edit'), array('minipaint_Editor', 'edit', 'fh' => $file->fileHnd),
                null, array('ef_icon' => 'img/16/palette.png', 'target' => '_blank', 'title' => 'Редактиране с miniPaint', 'class' => 'button')));
        }
    }


    public static function on_AfterPrepareAddFileTabs($mvc, &$tabs, $bucketId)
    {
        if (Request::get('callback', 'identifier') !== minipaint_Editor::IMAGE_CALLBACK && minipaint_Editor::formatsFor($bucketId)) {
            $tabs['minipaint_Editor'] = 'caption=Ново изображение||New image,Ctr=minipaint_Editor,Act=Dialog';
        }
    }


    public static function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        if ($mvc instanceof fileman_Log && !Mode::is('dialogOpened') && !empty($data->toolbar)
            && minipaint_Editor::formatsFor(fileman_Buckets::fetchByName('Notes'))) {
            $data->toolbar->addBtn('Ново изображение||New image', array('minipaint_Editor', 'new'),
                'ef_icon=img/16/palette.png', array('target' => '_blank'));
        }
    }
}
