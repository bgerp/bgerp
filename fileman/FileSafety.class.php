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
     * Спира само отчетен риск от вирус. Форматът и макросите не са причина за отказ.
     */
    public static function canProcess($file)
    {
        return self::reason($file) === null;
    }


    public static function reason($file)
    {
        $dataId = (int) ($file->dataId ?? 0);
        if (!$dataId) {

            return 'missing_data';
        }

        return self::isBlocked($file) ? 'malware_risk' : null;
    }


    public static function requireAllowed($file)
    {
        $reason = self::reason($file);
        if ($reason !== null) {
            throw new fileman_exception_UnsafeFile($reason);
        }
    }
}
