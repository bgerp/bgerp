<?php


class fileman_webdrv_Otc extends fileman_preview_Font
{
    public static function getTabs($fRec)
    {
        // OpenDocument chart templates also use .otc.
        $path = fileman_Files::fetchByFh($fRec->fileHnd, 'path');
        if (!$path || !is_readable($path) || file_get_contents($path, false, null, 0, 4) !== 'ttcf') {
            return fileman_webdrv_Generic::getTabs($fRec);
        }

        return parent::getTabs($fRec);
    }
}
