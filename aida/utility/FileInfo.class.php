<?php


/**
 * Описание на записан файл: име, вид, размер, има ли макроси и откъде е изтеглен.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FileInfo extends core_BaseClass
{
    /** Най-дългото име на създаден файл, с разширението */
    const MAX_NAME_LEN = 120;


    /**
     * Файлът, ако текущият потребител го вижда и не е от секретна папка
     *
     * @param string $fh
     *
     * @return stdClass|null
     */
    public static function fetchReadable($fh)
    {
        $rec = fileman_Files::fetchByFh($fh);
        if (!$rec || !fileman_Files::haveRightFor('single', $rec)) return null;

        return aida_SecretFolders::allowsContext(array('objectClassId' => fileman_Files::getClassId(), 'objectId' => $rec->id)) ? $rec : null;
    }


    /**
     * Файлът за списък: хендлър, име, размер и маркер
     *
     * @param string $fh
     *
     * @return array|null
     */
    public static function getReference($fh)
    {
        $rec = $fh ? fileman_Files::fetchByFh($fh) : null;
        if (!$rec) return null;
        $size = isset($rec->fileLen) ? (int) $rec->fileLen : null;

        return array('fileHandle' => $fh, 'fileName' => $rec->name, 'size' => $size,
            'marker' => fileman_RichTextPlg::getLlmTag($fh, str_replace(array('[', ']'), '', (string) $rec->name), $size));
    }


    public static function describe($rec)
    {
        $fh = $rec->fileHnd ?? '';
        $name = $rec->name ?? '';
        $ext = fileman_Files::getExt($name);
        $mime = (string) fileman_Mimes::getMimeByExt($ext);
        $kind = strpos($mime, 'image/') === 0 ? 'image' : 'document';
        foreach (fileman_Indexes::getDriver($ext, $name) as $driver) {
            if ($driver instanceof fileman_webdrv_Archive) $kind = 'archive';
        }
        $result = array('fileHandle' => $fh, 'name' => $name, 'mimeType' => $mime,
            'sizeBytes' => (int) ($rec->fileLen ?? 0), 'kind' => $kind);
        if (self::hasMacros($rec, $ext)) $result['macros'] = 'The file contains macros.';
        $source = core_Permanent::get('ai_webSource_' . core_Users::getCurrent() . '_' . $fh);
        if (is_array($source)) $result += $source;

        return $result;
    }


    /**
     * Macros do not block a file, but they matter for judging it: found by extension and in the data.
     * Legacy binary formats are searched for the VBA project; Excel 4.0 macro sheets there are not detected.
     */
    public static function hasMacros($rec, $ext)
    {
        if (in_array($ext, array('xlsm', 'xltm', 'xlam', 'docm', 'dotm', 'pptm', 'potm', 'ppsm', 'ppam'), true)) return true;
        $office = array('xlsx', 'xltx', 'xls', 'xlt', 'xla', 'docx', 'dotx', 'doc', 'dot', 'pptx', 'potx', 'ppsx', 'ppt', 'pot', 'pps',
            'ods', 'ots', 'odt', 'ott', 'odp', 'otp', 'odg', 'otg');
        $dataId = (int) ($rec->dataId ?? 0);
        if (!$dataId || !in_array($ext, $office, true)) return false;

        // The bytes of a dataId never change. Reading pages of one file scans it once per request.
        static $seen = array();
        if (!isset($seen[$dataId])) $seen[$dataId] = self::dataHasMacros((string) fileman_Data::fetchField($dataId, 'path'));

        return $seen[$dataId];
    }


    private static function dataHasMacros($path)
    {
        if ($path === '' || !is_file($path) || !($stream = fopen($path, 'rb'))) return false;
        try {
            $magic = (string) fread($stream, 8);
            if (strpos($magic, "PK\x03\x04") === 0) {
                fclose($stream);
                $stream = null;
                $zip = class_exists('ZipArchive') ? new ZipArchive() : null;
                if (!$zip || $zip->open($path) !== true) return false;
                try {
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $name = strtolower((string) $zip->getNameIndex($i));
                        // OOXML: VBA project and macro sheets. OpenDocument: Basic modules and scripts.
                        if (preg_match('~(?:^|/)vbaproject\.bin$|(?:^|/)macrosheets/|^basic/[^/]+/(?!script-lb\.xml$|dialog-lb\.xml$)[^/]+\.xml$|^scripts/.~', $name)) {

                            return true;
                        }
                    }
                } finally {
                    $zip->close();
                }

                return false;
            }
            if ($magic !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") return false;

            // The OLE directory stores the VBA stream name in UTF-16LE.
            $needle = "_\0V\0B\0A\0_\0P\0R\0O\0J\0E\0C\0T\0";
            $tail = '';
            for ($read = 0; $read < 64 * 1024 * 1024 && ($chunk = fread($stream, 1024 * 1024)) !== false && $chunk !== '';) {
                $read += strlen($chunk);
                if (strpos($tail . $chunk, $needle) !== false) return true;
                $tail = substr($chunk, 1 - strlen($needle));
            }

            return false;
        } finally {
            if ($stream) fclose($stream);
        }
    }


    /**
     * Почиства име на файл и осигурява разширение
     *
     * @param string $name
     * @param string $defaultExt
     * @param string $kind
     * @param bool   $forceExt - разширението да е точно $defaultExt
     *
     * @return string|array - името или ['error' => ...]
     */
    public static function cleanName($name, $defaultExt, $kind, $forceExt = false)
    {
        if (!preg_match('//u', (string) $name)) return array('error' => 'file_name must be valid UTF-8 text.');
        // Само последният елемент на пътя (basename() е зависима от локала и реже кирилица)
        $parts = preg_split('~[\\\\/]+~', (string) $name);
        $name = trim(preg_replace('/[\x00-\x1F:*?"<>|]+/u', ' ', end($parts)));
        $name = trim($name, '. ');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $base = pathinfo($name, PATHINFO_FILENAME);
        if ($base === '') $base = $kind === 'spreadsheet' ? 'table' : 'file';
        if ($forceExt || $ext === '' || ($kind === 'spreadsheet' && !in_array($ext, array('xlsx', 'csv'), true))) {
            $ext = $defaultExt;
        }
        $base = mb_substr($base, 0, self::MAX_NAME_LEN - strlen($ext) - 1);

        return $base . '.' . $ext;
    }
}
