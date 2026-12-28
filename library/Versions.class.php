<?php


/**
 * Версиите на файловете в Библиотеката. Не се променят и се виждат само през записа на файла
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class library_Versions extends core_Manager
{
    public $title = 'Версии на файловете в Библиотеката';
    public $loadList = 'plg_Created';
    public $canRead = 'no_one';
    public $canWrite = 'no_one';
    public $canAdmin = 'no_one';
    public $canList = 'no_one';


    public function description()
    {
        $this->FLD('fileId', 'key(mvc=library_Files,select=title)', 'caption=Файл,mandatory');
        $this->FLD('version', 'int', 'caption=Версия,mandatory');
        $this->FLD('fileHnd', 'varchar(32)', 'caption=Манипулатор,mandatory');
        $this->FLD('dataId', 'key(mvc=fileman_Data)', 'caption=Данни,mandatory');
        $this->FLD('note', 'varchar(255)', 'caption=Бележка');
        $this->setDbUnique('fileId,version');
        $this->setDbIndex('fileHnd');
        $this->setDbIndex('dataId');
    }


    /** Версиите на файла, най-новата първа */
    public static function getAll($fileId)
    {
        $query = self::getQuery();
        $query->where(array("#fileId = [#1#]", (int) $fileId));
        $query->orderBy('version', 'DESC');

        return $query->fetchAll();
    }
}
