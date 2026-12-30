<?php


/**
 * Разделите на Библиотеката
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class library_Wrapper extends plg_ProtoWrapper
{
    public function description()
    {
        $this->TAB('library_Files', 'Файлове', library_Files::READERS);
        $this->TAB('library_Groups', 'Групи', library_Files::READERS);
        $this->TAB('library_Kinds', 'Видове', library_Files::MASTERS);
        $this->title = 'Библиотека';
        Mode::set('menuPage', 'Документи:Библиотека');
    }
}
