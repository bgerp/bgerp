<?php


/** Link the folder toolbar to its own presentations without listing other customers. */
class presentation_plg_FolderPresentations extends core_Plugin
{
    public static function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        if (empty($data->folderId) || !presentation_Register::haveRightFor('list')) return;

        $query = presentation_Register::getQuery();
        presentation_Register::restrictList($query, (int) $data->folderId);
        $query->show('id');
        if (!$query->fetch()) return;

        $data->toolbar->addBtn('Презентации', array('presentation_Register', 'list', 'folderId' => $data->folderId),
            'id=btnFolderPresentations,ef_icon=img/16/picture.png,title=Презентации за тази папка');
    }
}
