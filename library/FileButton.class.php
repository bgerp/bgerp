<?php


/**
 * Бутонът „В библиотеката“ на страницата на всеки файл
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 * @title     Файл в Библиотеката
 */
class library_FileButton
{
    public $interfaces = 'fileman_FileActionsIntf';


    public static function getActionsForFile($fRec)
    {
        if (empty($fRec->dataId) || !library_Files::haveRightFor('add')) return array();
        $file = library_Files::byData($fRec->dataId);
        if ($file) {

            return array('library' => array('url' => array('library_Files', 'single', $file->id), 'title' => 'Библиотека', 'icon' => 'img/16/book_open.png',
                'btnParams' => array('title' => 'Файлът е в Библиотеката')));
        }

        return array('library' => array('url' => array('library_Files', 'upload', 'fh' => $fRec->fileHnd, 'ret_url' => true), 'title' => 'В библиотеката',
            'icon' => 'img/16/book.png', 'btnParams' => array('title' => 'Добавяне в Библиотеката на фирмата')));
    }
}
