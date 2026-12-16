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
    public static function isMarked($dataId)
    {
        $dataId = (int) $dataId;
        if ($dataId < 1 || fileman_Files::fetch(array('#dataId = [#1#] AND #dangerRate > 0', $dataId), 'id', false)) {

            return true;
        }

        if (core_Packs::isInstalled('vtotal')) {
            $check = vtotal_Checks::fetch(array('#filemanDataId = [#1#]', $dataId), 'rateByVT', false);

            return (int) ($check->rateByVT ?? 0) > 0;
        }

        return false;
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
        if (($file->dangerRate ?? 0) > 0 || self::isMarked($dataId)) {

            return 'malware_risk';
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
        $ok = core_Cache::remember(__METHOD__, array(2, $dataId, $ext), function () use ($dataId, $ext) {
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
