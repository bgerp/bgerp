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
        fileman_webdrv_Image::startProcessing($fRec);
        static::getInfoContentByFh($fRec->fileHnd, 'jpg');
    }


    public static function getInfoContentByFh($fileHnd, $type)
    {
        if ($type !== 'jpg') return false;
        $rec = fileman_Files::fetchByFh($fileHnd);
        if (!$rec || !$rec->dataId) return false;

        // Older JPEG indexes contain ImageMagick's fixed Latin specimen. Replace them on demand.
        $stem = 'font-specimen-v1-' . $rec->dataId;
        $where = array("#dataId = '[#1#]' AND #type = 'jpg'", $rec->dataId);
        $index = fileman_Indexes::fetch($where, 'content', false);
        $old = $index ? fileman_Indexes::decodeContent($index->content) : false;
        $first = is_array($old) ? reset($old) : false;
        if (is_string($first) && ($file = fileman_Files::fetchByFh($first)) && strpos($file->name, $stem) === 0) return $old;
        $lock = static::getLockId('jpg', $rec->dataId);
        if (!core_Locks::obtain($lock, 120, 0, 0)) return false;
        try {
            $path = fileman_Files::fetchByFh($fileHnd, 'path');
            $jpeg = fileman_preview_FontSpecimen::jpeg($path, fileman_preview_FontSpecimen::forFile($rec));
            if ($jpeg && ($fh = fileman_Files::absorbStr($jpeg, 'fileIndex', $stem . '.jpg'))) {
                $pages = array($fh => $fh);
                fileman_Indexes::saveContent(array('dataId' => $rec->dataId, 'type' => 'jpg', 'content' => $pages,
                    'createdBy' => core_Users::getCurrent('id')));

                return $pages;
            }
        } catch (core_exception_Expect $e) {
            reportException($e);
        } finally {
            core_Locks::release($lock);
        }

        // Retain the previous thumbnail path on installations without a working GD/FreeType renderer.
        if (!$old) fileman_webdrv_Image::convertToJpg($rec);

        return $old;
    }
}
