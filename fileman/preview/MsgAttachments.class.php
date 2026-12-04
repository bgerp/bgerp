<?php


/** Import Outlook's by-value attachments from the original compound file. */
class fileman_preview_MsgAttachments
{
    const INDEX_TYPE = 'msgAttachments';


    public static function getFiles($dataId)
    {
        expect($dataId);
        $files = self::getIndexedFiles($dataId);
        if (is_array($files)) {
            return $files;
        }

        $lock = self::INDEX_TYPE . '|' . $dataId;
        if (!core_Locks::obtain($lock, 300, 10, 10)) {
            throw new fileman_Exception('Attachment extraction is in progress');
        }
        try {
            $files = self::getIndexedFiles($dataId);
            if (!is_array($files)) {
                fileman_webdrv_Generic::checkArchiveLen($dataId);
                $files = self::extract(fileman_Data::fetch($dataId)->path ?? null);
                fileman_Indexes::saveContent(array('dataId' => $dataId, 'type' => self::INDEX_TYPE,
                    'content' => $files, 'createdBy' => core_Users::getCurrent()));
            }

            return $files;
        } finally {
            core_Locks::release($lock);
        }
    }


    private static function getIndexedFiles($dataId)
    {
        $index = fileman_Indexes::fetch(array("#dataId = [#1#] AND #type = '[#2#]'", $dataId, self::INDEX_TYPE), 'content', false);

        return isset($index->content) ? fileman_Indexes::decodeContent($index->content) : null;
    }


    private static function extract($path)
    {
        if (!$path || !is_readable($path) || file_get_contents($path, false, null, 0, 8) !== "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1") {
            throw new fileman_Exception('Invalid Outlook compound file');
        }
        if (!function_exists('exec') || !function_exists('proc_open')) {
            throw new fileman_Exception('Cannot start 7-Zip');
        }
        $archive = cls::get('archive_Adapter', array('path' => $path));
        $streams = $attachments = array();
        $size = 0;
        foreach ($archive->getEntries() as $entry) {
            $name = str_replace('\\', '/', $entry->getPath());
            if (!ctype_digit((string) $entry->getSize())) {
                continue;
            }
            if (strcasecmp($name, '__properties_version1.0') === 0) {
                $properties = $name;
            } elseif (preg_match('~^__attach_version1\.0_#([0-9a-f]{8})/__substg1\.0_(37010102|(?:3707|3704|3001)(?:001f|001e))$~iD', $name, $match)) {
                $attachments[strtolower($match[1])][strtoupper($match[2])] = $name;
            } else {
                continue;
            }
            $streams[$name] = (int) $entry->getSize();
            $size += $streams[$name];
        }
        // Compound streams are uncompressed. Their total cannot exceed the source file.
        if (!isset($properties) || $size > filesize($path)) {
            throw new fileman_Exception('Invalid Outlook property streams');
        }
        if (!$attachments) {
            return array();
        }

        $tmp = fileman_Files::getTempPath();
        try {
            self::extractStreams($path, $tmp, $streams);
            $charset = self::getCodepage($tmp . '/' . $properties);
            $files = array();
            foreach ($attachments as $id => $fields) {
                if (isset($fields['37010102'])) {
                    $name = self::getName($tmp, $fields, $charset);
                    $files[$id] = fileman::absorb($tmp . '/' . $fields['37010102'], 'archive', $name !== '' ? $name : 'attachment-' . $id);
                }
            }

            return $files;
        } finally {
            core_Os::deleteDir($tmp);
        }
    }


    private static function extractStreams($path, $tmp, $streams)
    {
        // Select only the validated property paths and read all attachments in one pass.
        $list = $tmp . '/streams.txt';
        $selection = implode("\n", array_keys($streams));
        if (file_put_contents($list, $selection) !== strlen($selection)) {
            throw new fileman_Exception('Cannot write the Outlook stream list');
        }
        $command = array(trim(archive_Setup::get_ARCHIVE_7Z_PATH() ?? '', '"'), 'x', '-tCompound', '-r-', '-spd', '-y',
            '-o' . $tmp, $path, '@' . $list);
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $io = array(0 => array('file', $null, 'r'), 1 => array('file', $null, 'w'), 2 => array('file', $null, 'w'));
        $process = @proc_open($command, $io, $pipes);
        if (!is_resource($process) || proc_close($process) !== 0) {
            throw new fileman_Exception('Cannot extract Outlook attachments with 7-Zip');
        }
        foreach ($streams as $name => $size) {
            $file = $tmp . '/' . $name;
            if (!is_file($file) || filesize($file) !== $size) {
                throw new fileman_Exception('Incomplete Outlook attachment stream');
            }
        }
    }


    private static function getCodepage($path)
    {
        $charset = 'Windows-1252';
        $props = fopen($path, 'rb');
        fseek($props, 32);
        while (strlen($property = fread($props, 16)) === 16) {
            $value = unpack('Vtag/x4/Vcodepage', $property);
            if (in_array($value['tag'], array(0x3fde0003, 0x3ffd0003), true)) {
                $candidate = $value['codepage'] === 65001 ? 'UTF-8' : 'CP' . $value['codepage'];
                if (@iconv($candidate, 'UTF-8', '') !== false) {
                    $charset = $candidate;
                }
            }
        }
        fclose($props);

        return $charset;
    }


    private static function getName($tmp, $fields, $charset)
    {
        foreach (array('3707001F', '3707001E', '3704001F', '3704001E', '3001001F', '3001001E') as $tag) {
            if (!isset($fields[$tag])) {
                continue;
            }
            $raw = file_get_contents($tmp . '/' . $fields[$tag], false, null, 0, 8192);
            $encoding = substr($tag, -4) === '001F' ? 'UTF-16LE' : $charset;
            $decoded = @iconv($encoding, 'UTF-8//IGNORE', $raw);
            $parts = explode('/', str_replace('\\', '/', (string) $decoded));
            $name = trim(preg_replace('/[\x00-\x1f\x7f]/', '', end($parts)));
            if ($name !== '' && $name !== '.' && $name !== '..') {
                return $name;
            }
        }

        return '';
    }
}
