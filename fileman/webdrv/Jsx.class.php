<?php


class fileman_webdrv_Jsx extends fileman_webdrv_Js
{
    public static function getTabs($fRec)
    {
        $tabs = parent::getTabs($fRec);
        $tabs['preview'] = $tabs['content'];
        unset($tabs['content']);
        $tabs['preview']->title = 'Преглед';
        $tabs['__defaultTab']->name = 'preview';

        return $tabs;
    }
}
