<?php


/**
 * Драйвер за работа с .json файлове.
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
class fileman_webdrv_Json extends fileman_webdrv_Code
{
     /**
     * Връща съдържанието на файла
     *
     * @param object $fRec - Запис на архива
     *
     * @return string - Съдържанието на файла, като код
     */
    public static function getContent($fRec)
    {
        $path = fileman_Files::fetchByFh($fRec->fileHnd, 'path');
        $source = $path && is_readable($path) ? file_get_contents($path, false, null, 0, core_JsonView::MAX_BYTES + 1) : false;
        if ($source === false) return new ET(tr('Файлът не може да бъде прочетен'));

        return new ET("<div class='richtext'>" . core_JsonView::render($source) . '</div>');
    }
}
