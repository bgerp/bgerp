<?php


/**
 * Къде е използван файл, когато е вътре в друг файл - например снимка в презентация.
 * Употребата в документи се пази от doc_Files и не се записва тук
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class library_Uses extends core_Manager
{
    public $title = 'Употреба на файловете от Библиотеката';
    public $loadList = 'plg_Created';
    public $canRead = 'no_one';
    public $canWrite = 'no_one';
    public $canAdmin = 'no_one';
    public $canList = 'no_one';


    public function description()
    {
        $this->FLD('fileId', 'key(mvc=library_Files,select=title)', 'caption=Файл,mandatory');
        $this->FLD('version', 'int', 'caption=Версия');
        $this->FLD('usedFh', 'varchar(32)', 'caption=В файл,mandatory');
        $this->FLD('note', 'varchar(255)', 'caption=За какво');
        $this->setDbUnique('fileId,usedFh');
    }


    public static function add($file, $usedFh, $note)
    {
        $rec = self::fetch(array("#fileId = [#1#] AND #usedFh = '[#2#]'", (int) $file->id, $usedFh)) ?: (object) array('fileId' => $file->id, 'usedFh' => $usedFh);
        $rec->version = $file->version;
        $rec->note = $note;

        return self::save($rec);
    }


    /**
     * Местата, до които има достъп текущият потребител: документите с файла и файловете, в които е вложен
     *
     * @return array - 'documents' => [containerId => containerId], 'files' => [запис => бележка]
     */
    public static function find($file, $limit = 10)
    {
        $documents = $files = array();
        foreach (library_Versions::getAll($file->id) as $version) {
            $query = doc_Files::getQuery();
            $query->where(array("#dataId = [#1#]", (int) $version->dataId));
            doc_Threads::restrictAccess($query, null, true);
            $query->show('containerId');
            $query->orderBy('id', 'DESC');
            $query->limit(50);
            while (count($documents) < $limit && ($rec = $query->fetch())) {
                if (empty($rec->containerId) || isset($documents[$rec->containerId])) continue;
                $container = doc_Containers::fetch($rec->containerId);
                if (!$container || $container->state === 'rejected') continue;
                try {
                    if (doc_Containers::getDocument($rec->containerId)->haveRightFor('single')) $documents[$rec->containerId] = $rec->containerId;
                } catch (core_exception_Expect $e) {
                    // Контейнер без документ
                }
            }
        }
        $query = self::getQuery();
        $query->where(array("#fileId = [#1#]", (int) $file->id));
        $query->orderBy('id', 'DESC');
        $query->limit(50);
        while (count($files) < $limit && ($rec = $query->fetch())) {
            $used = fileman_Files::fetchByFh($rec->usedFh);
            if ($used && fileman_Files::haveRightFor('single', $used)) $files[$rec->usedFh] = $rec;
        }

        return array('documents' => $documents, 'files' => $files);
    }
}
