<?php


/**
 * Краткотрайна отмяна на нов файлов запис преди първата му употреба.
 * Достъпна само чрез разписката на качването, без общо право за изтриване.
 *
 * @category  bgerp
 * @package   fileman
 */
class fileman_UploadUndo
{
    const SECONDS = 300;


    private static function key($fh)
    {
        return 'filemanUploadUndo|' . $fh;
    }


    /** Повторна употреба на манипулатора отнема възможността за отмяна. */
    public static function claim($fh, $reused = false)
    {
        if (!is_string($fh) || !preg_match('/^[a-z0-9]{4,32}$/iD', $fh)) return;
        $key = self::key($fh);
        if ($reused) {
            // Второто качване може да намери записа преди първото да е издало разписка.
            expect($rec = fileman_Files::fetchByFh($fh), 'Качването е отменено');
            if (strtotime($rec->createdOn ?? '') + self::SECONDS < time() && !core_Permanent::get($key)) return;
        } else {
            $token = core_Permanent::get($key);
            if (!$token || $token === 'reused') return;
        }
        $lock = fileman_Versions::getLockKey($fh);
        expect(core_Locks::obtain($lock), 'Зает файл');
        try {
            expect(fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), 'id', false), 'Качването е отменено');
            expect(core_Permanent::set($key, 'reused', self::SECONDS / 60));
        } finally {
            core_Locks::release($lock);
        }
    }


    private static function signature($rec, $log, $until)
    {
        $parts = array(fileman_ChunkedUpload::getOwner(), (int) $rec->id, $rec->fileHnd, (int) $rec->dataId,
            (int) $rec->bucketId, $rec->name, (int) $rec->createdBy, $rec->createdOn, $rec->modifiedOn ?? null,
            (int) $log->id, $log->lastOn, $until);

        return hash_hmac('sha256', json_encode($parts), EF_SALT . Mode::getPermanentKey());
    }


    private static function uploadLog($rec)
    {
        return fileman_Log::fetch(array("#dataId = [#1#] AND #userId = [#2#] AND #fileId = [#3#] AND #action = 'upload'",
            $rec->dataId, $rec->createdBy, $rec->id), '*', false);
    }


    /** Извиква се единствено при създаден от това качване запис. */
    public static function offer($rec)
    {
        $user = core_Users::getCurrent();
        if ($user <= 0 || empty($rec->fileHnd) || (int) $rec->createdBy !== (int) $user ||
            $rec->state !== 'active' || !$rec->dataId || !empty($rec->extractedOn) ||
            self::sharedData($rec) || !($log = self::uploadLog($rec))) return null;

        $lock = fileman_Versions::getLockKey($rec->fileHnd);
        if (!core_Locks::obtain($lock)) return null;
        try {
            $key = self::key($rec->fileHnd);
            if (core_Permanent::get($key)) return null;
            $until = time() + self::SECONDS;
            $token = self::signature($rec, $log, $until);
            if (!core_Permanent::set($key, $token, self::SECONDS / 60)) return null;

            return array('token' => $token, 'until' => $until);
        } finally {
            core_Locks::release($lock);
        }
    }


    /** По-стари записи могат да имат занижен брояч. Проверяваме и действителните връзки. */
    private static function sharedData($rec)
    {
        $dataId = (int) $rec->dataId;

        return (int) fileman_Data::fetchField($dataId, 'links', false) !== 1 ||
            fileman_Files::fetch(array('#dataId = [#1#] AND #id != [#2#]', $dataId, (int) $rec->id), 'id', false) ||
            fileman_Versions::fetch(array("#fileHnd = '[#1#]' OR #dataId = [#2#]", $rec->fileHnd, $dataId), 'id', false);
    }


    /** Допълнителните проверки са без филтър за видимост, включително за чужди чернови. */
    private static function used($rec)
    {
        $fh = $rec->fileHnd;
        $id = (int) $rec->id;
        $dataId = (int) $rec->dataId;

        return self::sharedData($rec) ||
            fileman_Log::fetch(array('#dataId = [#1#] AND #userId != [#2#]', $dataId, $rec->createdBy), 'id', false) ||
            fileman_Download::fetch(array("#fileId = '[#1#]'", $id), 'id', false) ||
            doc_Files::fetch(array("#fileHnd = '[#1#]' OR #dataId = [#2#]", $fh, $dataId), 'id', false) ||
            doc_Linked::fetch(array("(#inType = 'file' AND #inVal = [#1#]) OR (#outType = 'file' AND #outVal = [#1#])", $id), 'id', false) ||
            (core_Packs::isInstalled('cms') && cms_GalleryImages::fetch(array("#src = '[#1#]'", $fh), 'id', false));
    }


    /** Под заключването на качването и на версиите проверяваме наново идентичността и употребата. */
    public static function remove($fh, $bucketId, $undo)
    {
        $user = core_Users::getCurrent();
        if ($user <= 0 || empty($undo['token']) || ($undo['until'] ?? 0) < time() ||
            !fileman_Upload::haveRightFor('add') || !fileman_Buckets::canAddFileToBucket($bucketId)) return false;
        $lock = fileman_Versions::getLockKey($fh);
        if (!core_Locks::obtain($lock)) return false;
        try {
            $rec = fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), '*', false);
            if (!$rec || (int) $rec->createdBy !== (int) $user || (int) $rec->bucketId !== (int) $bucketId ||
                $rec->state !== 'active' || !empty($rec->extractedOn) || !($log = self::uploadLog($rec)) ||
                !hash_equals(self::signature($rec, $log, $undo['until']), $undo['token']) ||
                !hash_equals((string) core_Permanent::get(self::key($fh)), $undo['token']) || self::used($rec)) return false;

            $where = array("#id = [#1#] AND #fileHnd = '[#2#]' AND #dataId = [#3#] AND #bucketId = [#4#] AND #createdBy = [#5#] AND #state = 'active' AND #name = '[#6#]'",
                $rec->id, $fh, $rec->dataId, $bucketId, $user, $rec->name);
            if (!fileman_Files::delete($where, 1)) return false;

            // Както при pwa_Share, байтовете остават под управлението на fileman_Data.
            cls::get('fileman_Data')->decreaseLinks($rec->dataId);
            fileman_Log::delete(array("#id = [#1#] AND #fileId = [#2#] AND #userId = [#3#] AND #action = 'upload'",
                $log->id, $rec->id, $user), 1);
            core_Permanent::remove(self::key($fh));
            fileman_Files::logWrite('Отменено качване', $rec->id);

            return true;
        } finally {
            core_Locks::release($lock);
        }
    }
}
