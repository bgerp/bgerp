<?php


/**
 * Драйвер за работа с .wmz файлове.
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2012 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_webdrv_Wmz extends fileman_webdrv_Emz
{
    // Media Player skins use the same suffix as compressed WMF drawings.
    private static function isSkin($rec)
    {
        $path = fileman_Files::fetchByFh($rec->fileHnd ?? '', 'path');
        return $path && @file_get_contents($path, false, null, 0, 2) === 'PK';
    }


    public static function startProcessing($fRec)
    {
        if (self::isSkin($fRec)) {
            fileman_webdrv_Archive::startProcessing($fRec);
        } else {
            parent::startProcessing($fRec);
        }
    }


    public static function getTabs($fRec)
    {
        return self::isSkin($fRec) ? fileman_webdrv_Archive::getTabs($fRec) : parent::getTabs($fRec);
    }
}
