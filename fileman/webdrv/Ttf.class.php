<?php


/**
 * Драйвер за работа с .ttf файлове.
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2013 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_webdrv_Ttf extends fileman_preview_Font
{
    public static function startProcessing($fRec)
    {
        // Keep generating the JPEG index for existing thumbnail consumers.
        fileman_webdrv_ImageT::startProcessing($fRec);
    }
}
