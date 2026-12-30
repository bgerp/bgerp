<?php


/**
 * Вътрешни бележки на bgERP към версии на файлове
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FileVersionNotes
{
    /**
     * Бележките към една версия; без номер - към текущата
     *
     * @param array $params fh
     *
     * @return array fh, availableVersions, notes, canAdd и versionHandle, revision, current - или error, stage, reason
     */
    public static function read($params)
    {
        $target = self::open($params['fh'] ?? null, false);
        if (isset($target['error'])) return $target;
        list($file, $fh, $number) = $target;
        $versions = fileman_Versions::getList($fh);
        $version = $number ? ($versions[$number] ?? null) : end($versions);
        if (!$version && $number) {

            return self::fail('lookup', 'No such numbered version. Read the base handle to see availableVersions.');
        }
        $result = array('fh' => $fh, 'availableVersions' => array_keys($versions));
        if (!$version) {

            return $result + array('notes' => array(), 'canAdd' => false, 'message' => 'The file has no numbered versions yet.');
        }
        $number = (int) $version->version;
        $notes = fileman_VersionNotes::getForFile($file, $number);
        if ($notes === null) {

            return self::fail('read', 'Access to file version notes was denied.');
        }

        return $result + array('versionHandle' => $fh . fileman_Versions::HND_SEPARATOR . $number,
            'revision' => aida_utility_ShortCode::format(fileman_VersionNotes::revision($version)), 'current' => empty($version->to),
            'canAdd' => fileman_VersionNotes::canAccess($file, true), 'notes' => $notes[$number] ?? array());
    }


    /**
     * Добавя вътрешна бележка към записана версия; самият файл не се променя
     *
     * @param array $params versionHandle, revision, text
     *
     * @return array written, versionHandle, noteId или error, stage, reason
     */
    public static function add($params)
    {
        $handle = $params['versionHandle'] ?? null;
        $target = self::open($handle, true);
        if (isset($target['error'])) return $target;
        $revision = $params['revision'] ?? null;
        if (!is_string($revision) || $revision === '') {

            return self::fail('validation', 'Missing revision from ' . aida_Commands::name('files.getVersionNotes') . '.');
        }
        // Регистърът сравнява целия отпечатък
        $version = fileman_Versions::getList($target[1])[$target[2]] ?? null;
        $full = $version ? fileman_VersionNotes::revision($version) : '';
        if (aida_utility_ShortCode::matches(aida_utility_ShortCode::format($full), $revision)) $revision = $full;
        $id = fileman_VersionNotes::appendNote($handle, $revision, aida_utility_GeneratedText::normalize($params['text'] ?? null), $error, 'aida');
        if (!$id) {

            return self::fail('append', $error);
        }

        return array('written' => true, 'versionHandle' => $handle, 'noteId' => (int) $id);
    }


    /**
     * Проверява хендъла и достъпа до бележките
     *
     * @return array файлът, хендълът без номера и номерът или null; или error, stage, reason
     */
    protected static function open($handle, $isWrite)
    {
        if (!cls::load('fileman_VersionNotes', true) || !fileman_VersionNotes::storageReady()) {

            return self::fail('setup', 'File version notes are unavailable. Update and initialize fileman.');
        }
        if (!is_string($handle) || !preg_match('/^([a-zA-Z0-9]+)(?:-([1-9][0-9]{0,8}))?$/D', $handle, $parts) || ($isWrite && !isset($parts[2]))) {

            return self::fail('validation', $isWrite ? 'Use the exact numbered versionHandle from ' . aida_Commands::name('files.getVersionNotes') . '.' : 'Invalid fh. Use HANDLE or HANDLE-N.');
        }
        $file = aida_utility_FileInfo::fetchReadable($parts[1]);
        if (!$file) {

            return self::fail('access', 'File not found or inaccessible to Aida.');
        }
        if (!fileman_VersionNotes::canAccess($file, $isWrite)) {

            return self::fail('access', 'Access denied for internal file version notes.');
        }

        return array($file, $parts[1], isset($parts[2]) ? (int) $parts[2] : null);
    }


    protected static function fail($stage, $message)
    {
        $reasons = array('setup' => 'not_available', 'access' => 'no_access', 'read' => 'no_access', 'lookup' => 'not_found', 'append' => 'not_saved');

        return array('error' => $message, 'stage' => $stage) + (isset($reasons[$stage]) ? array('reason' => $reasons[$stage]) : array());
    }
}
