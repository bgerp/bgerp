<?php


/** Render the bounded gzip member as its native Windows metafile. */
class fileman_webdrv_Emz extends fileman_webdrv_ImageT
{
    public static function startConvertingToJpg($fRec, $params)
    {
        $tmp = null;
        $preview = null;
        try {
            $path = fileman_Files::fetchByFh($fRec->fileHnd ?? '', 'path');
            if ($path && is_readable($path) && filesize($path) <= 32 * 1024 * 1024) {
                $compressed = file_get_contents($path);
                $bytes = $compressed !== false ? @gzdecode($compressed, 64 * 1024 * 1024) : false;
                unset($compressed);
                $ext = self::metafileType($bytes);
                if ($ext) {
                    $tmp = fileman_Files::getTempPath();
                    $name = 'drawing.' . $ext;
                    $input = $tmp . '/' . $name;
                    if (file_put_contents($input, $bytes) === strlen($bytes)) {
                        unset($bytes);
                        $preview = fileman_webdrv_Inkscape::toPng($input, 'path', $name);
                    }
                }
            }
            if ($preview) {
                $params['content'] = array($preview => $preview);
                fileman_Indexes::saveContent($params);
            } else {
                fileman_Indexes::createError($params);
            }
        } catch (core_exception_Expect $e) {
            fileman_Indexes::createError($params);
            reportException($e);
        } finally {
            if ($tmp) core_Os::deleteDir($tmp);
            core_Locks::release($params['lockId']);
        }
    }


    private static function metafileType($bytes)
    {
        if (!is_string($bytes) || strlen($bytes) < 18) return null;
        if (substr($bytes, 0, 4) === "\x01\0\0\0" && substr($bytes, 40, 4) === ' EMF') return 'emf';
        if (substr($bytes, 0, 4) === "\xd7\xcd\xc6\x9a") return 'wmf';
        if (preg_match('/^[\x01\x02]\x00\x09\x00\x00[\x01\x03]/', $bytes)) return 'wmf';

        return null;
    }
}
