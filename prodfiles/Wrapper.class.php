<?php


/**
 * Разделите на файловете на документите: всички файлове и типовете им
 *
 * @category  bgerp
 * @package   prodfiles
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class prodfiles_Wrapper extends plg_ProtoWrapper
{
    /**
     * Разделите
     */
    public function description()
    {
        $this->TAB('prodfiles_Files', 'Файлове', 'admin');
        $this->TAB('prodfiles_FileTypes', 'Типове', 'admin');
        $this->title = 'Файлове';
    }
}
