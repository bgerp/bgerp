<?php


/**
 * Драйвер за работа с .eps файлове.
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
class fileman_webdrv_Eps extends fileman_webdrv_Inkscape
{
    // The old PNG index can contain a fully transparent oversized render.
    public static $fileType = 'epsPreview';

    public $fconvProgramPaths = array('gs' => 'fileman_Setup::FILEMAN_GHOSTSCRIPT_PATH');

    public $previewCommand = 'gs -q -dSAFER -dBATCH -dNOPAUSE -dFIXEDMEDIA -sDEVICE=pngalpha -g[#PIXELS#] [#SCALE#] -sOutputFile=[#OUTPUTF#] -c [#OFFSET#] -f [#INPUTF#]';


    public static function getInfoContentByFh($fileHnd, $type)
    {
        return parent::getInfoContentByFh($fileHnd, $type === 'png' ? 'jpg' : $type);
    }


    protected static function addPngPreviewCommand($Script, $fRec, $errFilePath)
    {
        $limit = static::$pngExportHeight;
        $box = self::readBoundingBox(fileman_Files::fetchByFh($fRec->fileHnd, 'path'));
        $w = $h = $limit;
        $left = $bottom = 0;
        $scaleOption = '-dEPSFitPage';
        if ($box) {
            list($left, $bottom, $right, $top) = $box;
            $width = $right - $left;
            $height = $top - $bottom;
            $scale = $limit / max($width, $height);
            $w = max(1, (int) round($width * $scale));
            $h = max(1, (int) round($height * $scale));
            $scaleOption = sprintf('-r%.10F', 72 * $scale);
        }

        $Script->setParam('PIXELS', "{$w}x{$h}");
        $Script->setParam('SCALE', $scaleOption);
        // Ghostscript measures the device's vertical offset downwards.
        $Script->setParam('OFFSET', sprintf('<</PageOffset [%.10F %.10F]>> setpagedevice', -$left, $bottom));
        $Script->setProgram('gs', fileman_Setup::get('GHOSTSCRIPT_PATH'));
        $Script->setProgramPath(get_called_class(), 'fconvProgramPaths');
        $Script->setCheckProgramsArr('gs');
        $Script->lineExec(get_called_class() . '::previewCommand', array('errFilePath' => $errFilePath, 'logStdout' => true));
    }


    /** Read DSC bounds from the PostScript section, including EPS with a binary preview. */
    private static function readBoundingBox($path)
    {
        if (!$path || !($stream = @fopen($path, 'rb'))) {
            return null;
        }

        try {
            $size = fstat($stream)['size'];
            $offset = 0;
            $length = $size;
            $header = fread($stream, 12);
            if (substr($header, 0, 4) === "\xC5\xD0\xD3\xC6") {
                if (strlen($header) < 12) {
                    return null;
                }
                $section = unpack('Voffset/Vlength', substr($header, 4));
                $offset = $section['offset'];
                $length = $section['length'];
            }
            if ($length <= 0 || $offset + $length > $size || fseek($stream, $offset) !== 0) {
                return null;
            }
            $head = fread($stream, min($length, 65536));
            // Ignore nested documents and resources that declare their own bounds.
            $comments = preg_split('/[\r\n](?:%%(?:EndComments|Begin\w+|Page:)|[^%\r\n])/', $head, 2)[0];
            if (preg_match('/(?:^|[\r\n])%%(?:HiRes)?BoundingBox:[ \t]*\(atend\)/', $comments)) {
                $tailSize = min($length, 65536);
                fseek($stream, $offset + $length - $tailSize);
                $tail = fread($stream, $tailSize);
                $trailer = strrpos($tail, '%%Trailer');
                if ($trailer !== false) {
                    $comments .= "\n" . substr($tail, $trailer);
                }
            }
            foreach (array('HiResBoundingBox', 'BoundingBox') as $tag) {
                preg_match_all('/(?:^|[\r\n])%%' . $tag . ':[ \t]*([^\r\n]+)/', $comments, $matches);
                foreach ($matches[1] as $line) {
                    $values = preg_split('/[ \t]+/', trim($line));
                    if (count($values) !== 4 || count(array_filter($values, 'is_numeric')) !== 4) continue;
                    $box = array_map('floatval', $values);
                    $width = $box[2] - $box[0];
                    $height = $box[3] - $box[1];
                    if ($width > 0 && $height > 0 && is_finite($width) && is_finite($height)) {
                        return $box;
                    }
                }
            }
        } finally {
            fclose($stream);
        }

        return null;
    }
}
