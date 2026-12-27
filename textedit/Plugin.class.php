<?php


/**
 * Редакторът е достъпен от изгледа и от контекстното меню на файла.
 */
class textedit_Plugin extends core_Plugin
{
    public static function on_AfterIsBeingEdited($mvc, &$res, $fh)
    {
        if (!$res && textedit_Sessions::isOpen($fh)) {
            $res = true;
        }
    }


    public static function on_AfterPrepareSingleToolbar($mvc, &$res, $data)
    {
        if (!empty($data->toolbar) && ($button = self::button($data->rec ?? null))) {
            list($title, $url, $attr) = $button;
            $attr['id'] = 'btn-textedit';
            $data->toolbar->addBtn($title, $url, $attr, array('order' => 7));
        }
    }


    public static function on_AfterPrepareContextMenu($mvc, $tpl, $fRec)
    {
        if ($button = self::button($fRec)) {
            list($title, $url, $attr) = $button;
            $attr['class'] = 'button';
            $tpl->append(ht::createLink(tr($title), $url, null, $attr));
        }
    }


    private static function button($file)
    {
        if (!textedit_Sessions::canOpen($file)) {

            return null;
        }
        $fh = $file->fileHnd ?? '';
        $url = array('textedit_Sessions', 'edit', 'fh' => $fh);
        $attr = array('target' => '_blank', 'ef_icon' => 'img/16/page_white_edit.png',
            'title' => 'Редактиране на текста в нов таб');

        return array('Редактиране', $url, $attr);
    }
}
