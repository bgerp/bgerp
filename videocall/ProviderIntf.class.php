<?php


/**
 * Доставчик на видео разговори.
 *
 * @category  bgerp
 * @package   videocall
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 * @title     Видео разговори
 */
class videocall_ProviderIntf
{
    public $class;


    /** @return string Име на нова стая, което не може да се отгатне. */
    public function createRoom()
    {
        return $this->class->createRoom();
    }


    /**
     * Адресът на стаята без достъп на конкретен човек - за външни участници.
     * Изчислява се при всяко показване, така че смяна на сървъра важи и за старите срещи.
     *
     * @param string $room
     * @return string|null HTTPS адрес или null при грешна настройка
     */
    public function getUrl($room)
    {
        return $this->class->getUrl($room);
    }


    /**
     * Адресът, с който текущият потребител влиза - с подпис, ако услугата го поддържа.
     *
     * @param string $room
     * @return string|null
     */
    public function getJoinUrl($room)
    {
        return $this->class->getJoinUrl($room);
    }
}
