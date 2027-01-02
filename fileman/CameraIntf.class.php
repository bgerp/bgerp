<?php


/**
 * Клас 'fileman_CameraIntf' - Действия с кадъра от екрана „Камера“
 *
 * @category  bgerp
 * @package   fileman
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2027 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Действия с кадъра от екрана „Камера“
 */
class fileman_CameraIntf
{
    /**
     * Инстанция на класа, имплементиращ интерфейса
     */
    public $class;


    /**
     * Действията, които текущият потребител може да извърши
     *
     * @return array - ключ => масив:
     *               ['title'] - име на действието
     *               ['icon']  - икона, напр. img/16/add.png
     *               ['url']   - масив с адреса. Стойността fileman_Camera::FILE се заменя с манипулатора
     *                           на снимката, а fileman_Camera::CODE - с разпознатия баркод
     *               ['type']  - photo (по подразбиране) за снимка или code за баркод
     *               ['pages'] - при няколко снимки: files (по подразбиране) ги качва отделно и изрежда манипулаторите
     *                           със запетая, pdf ги събира в един файл
     *               ['crop']  - avatar: само за снимка от предната камера, с квадратно изрязване преди качването
     *               ['order'] - подредба, по-малкото е по-напред
     */
    public function getCameraActions()
    {
        return $this->class->getCameraActions();
    }
}
