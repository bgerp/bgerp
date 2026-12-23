<?php


/**
 * Опаковка на пакета videocall.
 *
 * @category  bgerp
 * @package   videocall
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class videocall_Wrapper extends plg_ProtoWrapper
{
    public function description()
    {
        $this->TAB('videocall_Meetings', 'Срещи', 'powerUser');

        $this->title = 'Видео срещи';
    }
}
