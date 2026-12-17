<?php


/**
 * Интерфейс за генератори на файлове на документ: правят по данните на документа файл (напр. лейаута на изделие -
 * подложката, върху която се прави крайният файл) и го дават на регистъра prodfiles_Files, който го записва като свой
 * тип. Изброени са под „Генерирай“ в табчето „Файлове“.
 *
 * @category  bgerp
 * @package   prodfiles
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 * @title     Генератор на файлове
 */
class prodfiles_FileGeneratorIntf
{
    /**
     * Класът, който имплементира интерфейса
     *
     * @var object
     */
    public $class;


    /**
     * Надписът на бутона, напр. Работен лейаут||Working layout
     *
     * @return string
     */
    public function getFileGeneratorTitle()
    {
        return $this->class->getFileGeneratorTitle();
    }


    /**
     * Какво е файлът, за списъка под „Генерирай“, напр. подложка с разгъвката||a base with the development
     *
     * @return string
     */
    public function getFileGeneratorDescription()
    {
        return $this->class->getFileGeneratorDescription();
    }


    /**
     * Типът на файловете (виж prodfiles_FileTypes::forceBySysId())
     *
     * @return array - ['sysId', 'name', 'rejectOld' => ask|yes|no]
     */
    public function getGeneratedFileType()
    {
        return $this->class->getGeneratedFileType();
    }


    /**
     * Дали генерира файл за документа
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return bool
     */
    public function canGenerateFile($mvc, $rec)
    {
        return $this->class->canGenerateFile($mvc, $rec);
    }


    /**
     * Генерира файла, без да го записва в регистъра
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return array - ['fh', 'pdfFh', 'sourceId' (записът в регистъра, от който е направен), 'note'] или ['error' => ...]
     */
    public function generateFile($mvc, $rec)
    {
        return $this->class->generateFile($mvc, $rec);
    }
}
