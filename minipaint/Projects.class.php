<?php


/**
 * Редактируемите данни са частни за файла. Две еднакви снимки може да имат
 * различни скрити слоеве. Възстановяването на версия връща и нейния проект.
 *
 * @package   minipaint
 * @license   GPL 3
 */
class minipaint_Projects extends core_Manager
{
    public $title = 'Проекти на miniPaint';

    public $canRead = 'no_one';
    public $canWrite = 'no_one';
    public $canList = 'no_one';
    public $canSingle = 'no_one';


    public function description()
    {
        $this->FLD('fileHnd', 'varchar(' . strlen(fileman_Setup::get('HANDLER_PTR')) . ')', 'caption=Файл,notNull');
        $this->FLD('imageId', 'key(mvc=fileman_Data,select=id)', 'caption=Изображение,notNull');
        $this->FLD('projectId', 'key(mvc=fileman_Data,select=id)', 'caption=Слоеве,notNull');
        $this->setDbUnique('fileHnd,imageId');
    }


    public static function forImage($file)
    {
        return self::fetch(array("#fileHnd = '[#1#]' AND #imageId = [#2#]", $file->fileHnd, $file->dataId), '*', false);
    }


    /**
     * Държим компресирания JSON във fileman_Data, без да публикуваме втори файл.
     */
    public static function attach($file, $projectId, $previous)
    {
        $record = self::forImage($file);
        $old = $record->projectId ?? null;
        if ($old != $projectId) {
            $record = $record ?: (object) array('fileHnd' => $file->fileHnd, 'imageId' => $file->dataId);
            $record->projectId = $projectId;
            expect(self::save($record));
            fileman_Data::increaseLinks($projectId);
            if ($old) {
                cls::get('fileman_Data')->decreaseLinks($old);
            }
        }

        // При повторен запис в една сесия fileman може да обнови версията на място.
        if ($previous && $previous->imageId != $file->dataId) {
            self::releaseUnused($file->fileHnd, $previous->imageId);
        }
    }


    /** При изтриване на файл или версия освобождаваме само ненужните вече слоеве. */
    public static function releaseUnused($fh, $imageId = null)
    {
        $query = self::getQuery();
        $query->where(array("#fileHnd = '[#1#]'", $fh));
        if ($imageId) {
            $query->where(array('#imageId = [#1#]', $imageId));
        }
        while ($rec = $query->fetch()) {
            $file = fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), 'dataId', false);
            if ($file && ($file->dataId == $rec->imageId || !$imageId ||
                fileman_Versions::fetch(array("#fileHnd = '[#1#]' AND #dataId = [#2#]", $fh, $rec->imageId), 'id', false))) {
                continue;
            }
            if (self::delete($rec->id)) {
                cls::get('fileman_Data')->decreaseLinks($rec->projectId);
            }
        }
    }
}
