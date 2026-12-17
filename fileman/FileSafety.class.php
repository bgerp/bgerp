<?php


/**
 * Проверка преди автоматично четене, редактиране или публикуване на файл.
 *
 * @category  bgerp
 * @package   fileman
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class fileman_FileSafety
{
    /**
     * Оценката е за данните. Копие или стара версия може да няма собствена оценка.
     * Не кешираме присъдата - тя може да се промени и в отворена сесия.
     */
    public static function isMarked($dataId, $fileId = null)
    {
        $dataId = (int) $dataId;
        // Старата версия носи id на основния файл. Без файл проверяваме всички копия на данните.
        $cond = $fileId ? array('#id = [#1#] AND #dangerRate > 0', (int) $fileId)
            : array('#dataId = [#1#] AND #dangerRate > 0', $dataId);

        return $dataId < 1 || fileman_Files::fetch($cond, 'id', false) || self::getVtRisk($dataId) > 0;
    }


    /** Непозната оценка сама по себе си не е засичане. */
    public static function isBlocked($file)
    {
        return ($file->dangerRate ?? 0) > 0 || self::isMarked($file->dataId ?? null, $file->id ?? null);
    }


    /** Към друг fileHnd пренасяме само оценка на конкретните данни. */
    public static function getDataRisk($dataId)
    {
        $dataId = (int) $dataId;
        $rate = self::getVtRisk($dataId);
        if ($rate > 0) {

            return $rate;
        }
        $files = fileman_Files::getQuery();
        $files->where(array('#dataId = [#1#] AND #dangerRate > 0', $dataId));
        $files->show('fileHnd,dangerRate');
        while ($file = $files->fetch()) {
            // При различни данни в историята рискът може да е наследен от друга версия.
            if (!fileman_Versions::fetch(array("#fileHnd = '[#1#]' AND #dataId != [#2#]", $file->fileHnd ?? '', $dataId), 'id', false)) {

                return $file->dangerRate ?? 0;
            }
        }

        return 0;
    }


    private static function getVtRisk($dataId)
    {
        if (core_Packs::isInstalled('vtotal')) {
            $check = vtotal_Checks::fetch(array('#filemanDataId = [#1#]', $dataId), 'rateByVT', false);

            return self::vtRate($check->rateByVT ?? '');
        }

        return 0;
    }


    public static function vtRate($rate)
    {
        list($positive, $total) = explode('|', (string) $rate) + array('', '');

        return (int) $positive > 0 ? (int) $positive / max(1, (int) $total) : 0;
    }


    /** Сигналът може да пристигне, когато проверените данни вече са стара версия. */
    public static function markData($dataId, $rate)
    {
        $dataId = (int) $dataId;
        if ($dataId < 1 || $rate <= 0) {

            return;
        }

        $versions = fileman_Versions::getQuery();
        $versions->where(array('#dataId = [#1#]', $dataId));
        $versions->show('fileHnd');
        $handles = array();
        while ($version = $versions->fetch()) {
            $fh = $version->fileHnd ?? '';
            if ($fh !== '') {
                $handles[$fh] = $fh;
            }
        }
        $files = fileman_Files::getQuery();
        $files->where(array('#dataId = [#1#]', $dataId));
        $files->in('fileHnd', $handles, false, true);
        $files->show('fileHnd,dangerRate');
        while ($file = $files->fetch()) {
            if (($file->dangerRate ?? 0) <= 0) {
                $file->_inheritedRisk = true;
                $file->dangerRate = $rate;
                expect(fileman_Files::save($file, 'dangerRate'));
            }
            fileman_Download::revokePublicFile((int) ($file->id ?? 0), true);
        }
    }


    /**
     * Непозната оценка (NULL или -1) не отменя проверката на офис пакета.
     * Старите двоични формати запазват досегашния преглед във fileman.
     */
    public static function canProcess($file, $preview = false)
    {
        return self::reason($file, $preview) === null;
    }


    public static function reason($file, $preview = false)
    {
        $dataId = (int) ($file->dataId ?? 0);
        if (!$dataId) {

            return 'missing_data';
        }
        if (self::isBlocked($file)) {

            return 'malware_risk';
        }
        // Настройката е само за прегледа и индексирането. Инструментите и редакторът проверяват винаги.
        if ($preview && fileman_Setup::get('CHECK_OFFICE_PREVIEW') === 'no') {

            return null;
        }
        $ext = fileman_Files::getExt(rtrim((string) ($file->name ?? ''), " .\t\r\n"));
        if (in_array($ext, array('doc', 'dot', 'xls', 'xlt', 'ppt', 'pot', 'pps', 'xlsb', 'rtf'), true)) {

            return $preview ? null : 'unsafe_office';
        }
        if (in_array($ext, array('docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'xla', 'pptm', 'potm', 'ppsm', 'ppam', 'ppa'), true)) {

            return 'unsafe_office';
        }
        if (!isset(fileman_OfficeSafety::PARTS[$ext]) && !in_array($ext, fileman_OfficeSafety::FLAT, true)) {

            return null;
        }

        // Само резултатът от анализа на неизменяемите байтове може да се използва повторно.
        $ok = core_Cache::remember(__METHOD__, array(3, $dataId, $ext), function () use ($dataId, $ext) {
            return fileman_OfficeSafety::check(fileman_Data::fetchField($dataId, 'path'), $ext);
        }, array(), 60);

        return $ok ? null : 'unsafe_office';
    }


    public static function requireAllowed($file, $output = false)
    {
        $reason = self::reason($file, false);
        if ($reason !== null) {
            throw new fileman_exception_UnsafeFile($reason);
        }
        // CSV се чете като текст, но получателят може да го отвори като електронна таблица.
        if ($output && in_array(fileman_Files::getExt($file->name ?? ''), array('csv', 'tsv'), true)
            && !fileman_OfficeSafety::checkDelimited(fileman_Data::fetchField($file->dataId, 'path'))) {
            throw new fileman_exception_UnsafeFile('unsafe_spreadsheet');
        }
    }
}
