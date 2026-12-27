<?php


/**
 * Помощен индекс на съдържанието за повторно качване.
 *
 * @package fileman
 * @license GPL 3
 */
class fileman_DataHashes extends core_Manager
{
    public $title = 'SHA-256 на файловите данни';


    public $canRead = 'no_one';


    public $canWrite = 'no_one';


    public function description()
    {
        $this->FLD('dataId', 'key(mvc=fileman_Data)', 'caption=Данни,notNull');
        $this->FLD('sha256', 'varchar(64)', 'caption=SHA-256,notNull');
        $this->setDbUnique('dataId');
        $this->setDbIndex('sha256');
    }


    /** До setup на fileman качването работи без индекса. */
    private static function storageReady()
    {
        static $ready;
        if (!isset($ready)) {
            $mvc = cls::get(__CLASS__);
            $ready = $mvc->db->tableExists($mvc->dbTableName);
        }

        return $ready;
    }


    /** Хешираме действително записаните данни, включително при съвпадение по MD5 и размер. */
    public static function remember($dataId)
    {
        try {
            if (!$dataId || !self::storageReady()) return;
            $data = fileman_Data::fetch($dataId);
            if (!$data) return;
            $chunkSize = (int) fileman_Setup::get('CHUNK_SIZE');
            $known = self::fetchField(array('#dataId = [#1#]', (int) $dataId));
            if (!$known || fileman_ChunkHashes::needsIndex(array($data), $chunkSize)) {
                self::indexData($data, $chunkSize, $known);
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // След успешен запис грешка в помощния индекс не отменя качването.
            reportException($e);
        }
    }


    private static function validPath($data)
    {
        $path = fileman_Data::getGoodFilePath($data, false);
        if (!is_file($path) || !is_readable($path) || @filesize($path) !== (int) $data->fileLen) return null;

        return $path;
    }


    private static function indexData($data, $chunkSize, $known)
    {
        $path = self::validPath($data);
        if (!$path) return false;
        $hash = fileman_ChunkHashes::eligible($data->fileLen, $chunkSize) && fileman_ChunkHashes::storageReady()
            ? fileman_ChunkHashes::indexFile($data, $path, $chunkSize) : @hash_file('sha256', $path);
        if (!$hash || $known) return (bool) $hash;

        $rec = (object) array('dataId' => $data->id, 'sha256' => $hash);

        return self::save($rec, null, 'IGNORE');
    }


    /** Еднаква проверка за цял файл и за част, включително при сглобяване след пауза. */
    public static function readableSource($dataId, $size = null)
    {
        $userId = (int) core_Users::getCurrent();
        if ($userId <= 0 || !$dataId) return null;
        $data = fileman_Data::fetch($dataId);
        if (!$data || (isset($size) && (int) $data->fileLen !== $size)) return null;
        $file = self::accessibleFile($dataId, $userId);
        if (!$file || fileman_FileSafety::getDataRisk($dataId) > 0) return null;
        $path = self::validPath($data);
        if (!$path) return null;

        return (object) array('file' => $file, 'path' => $path, 'size' => (int) $data->fileLen);
    }


    /** Хешът е само ключ за търсене. Изискваме достъпен файл с точно тези данни. */
    public static function findReusable($item)
    {
        try {
            $userId = (int) core_Users::getCurrent();
            if ($userId <= 0 || !self::storageReady()) return null;
            $dataId = self::fetchField(array("#sha256 = '[#1#]'", $item['sha256']), 'dataId');
            $source = self::readableSource($dataId, $item['size']);
            if (!$source || @hash_file('sha256', $source->path) !== $item['sha256']) return null;

            return $source;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return null;
        }
    }


    private static function canUse($file, $dataId)
    {
        return $file && ($file->dataId ?? null) == $dataId && ($file->state ?? null) === 'active'
            && fileman_Files::haveRightFor('single', $file) && fileman_Files::haveRightFor('download', $file)
            && fileman_FileSafety::canProcess($file);
    }


    /** Правата върху кофата сами по себе си не дават достъп по хеш. */
    private static function accessibleFile($dataId, $userId)
    {
        $id = fileman_Log::fetchField(array('#dataId = [#1#] AND #userId = [#2#]', $dataId, $userId), 'fileId');
        if ($id && self::canUse($file = fileman_Files::fetch($id), $dataId)) return $file;

        $own = fileman_Files::getQuery();
        $own->where(array("#dataId = [#1#] AND #createdBy = [#2#] AND #state = 'active'", $dataId, $userId));
        while ($file = $own->fetch()) {
            if (self::canUse($file, $dataId)) return $file;
        }

        if (!core_Packs::isInstalled('doc')) return null;
        $query = doc_Files::getQuery();
        $query->where(array('#dataId = [#1#]', $dataId));
        doc_Threads::restrictAccess($query, $userId, true);
        $query->limit(50);
        while ($link = $query->fetch()) {
            try {
                $doc = doc_Containers::getDocument($link->containerId);
                $rec = $doc->fetch();
                if (!$rec || ($rec->state ?? null) === 'rejected' || !$doc->haveRightFor('single', $userId)) continue;
                $file = fileman_Files::fetchByFh($link->fileHnd, null, doc_Files::getFilesTime($rec));
                if (self::canUse($file, $dataId)) return $file;
            } catch (core_exception_Expect $e) {
                continue;
            }
        }

        return null;
    }


    /** Обхождаме по първичен ключ. Липсващ файл не спира следващите партиди. */
    public function cron_IndexData()
    {
        $chunkSize = (int) fileman_Setup::get('CHUNK_SIZE');
        $key = 'filemanDataHashesLastId' . (fileman_ChunkHashes::storageReady() ? '|' . $chunkSize : '');
        $lastId = (int) core_Permanent::get($key);
        $end = microtime(true) + 15;
        $bytes = 0;
        $query = fileman_Data::getQuery();
        $query->where(array('#id > [#1#]', $lastId));
        $query->orderBy('id', 'ASC');
        $query->show('id,md5,fileLen');
        $query->limit(200);
        $rows = $query->fetchAll();
        if (!$rows) return;

        $indexed = self::getQuery();
        $indexed->in('dataId', array_keys($rows));
        $indexed->show('dataId');
        $known = array();
        while ($rec = $indexed->fetch()) $known[$rec->dataId] = true;

        $needed = fileman_ChunkHashes::needsIndex($rows, $chunkSize);
        foreach ($rows as $data) {
            if (microtime(true) >= $end || $bytes >= 128 * 1024 * 1024) break;
            $hasHash = isset($known[$data->id]);
            if ((!$hasHash || isset($needed[$data->id])) && self::indexData($data, $chunkSize, $hasHash)) {
                $bytes += $data->fileLen;
            }
            $lastId = $data->id;
        }
        core_Permanent::set($key, $lastId, core_Permanent::FOREVER_VALUE);
    }


    public static function on_AfterSetupMVC($mvc, &$res)
    {
        $rec = (object) array('systemId' => 'filemanIndexDataHashes', 'controller' => $mvc->className,
            'description' => 'Индексиране на файловите данни по SHA-256', 'action' => 'IndexData',
            'period' => 2, 'offset' => 1, 'timeLimit' => 30);
        $res .= core_Cron::addOnce($rec);
    }
}
