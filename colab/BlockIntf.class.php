<?php


/**
 * Интерфейс за табове на партньорите
 *
 *
 * @category  bgerp
 * @package   cond
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2023 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class colab_BlockIntf extends core_BaseClass
{
    /**
     * Подредба на таба
     *
     * @return int
     */
    public function getTabOrder()
    {
        return $this->class->getTabOrder();
    }


    /**
     * Подготвя данните
     *
     * @return array
     */
    public function getBlockTabUrl()
    {
        return $this->class->getBlockTabUrl();
    }


    /**
     * Връща заглавието за таба на съответния блок
     *
     * @param stdClass $dRec
     *
     * @return string
     */
    public function getBlockTabName()
    {
        return $this->class->getBlockTabName();
    }


    /**
     * Може ли да се избира блока
     * @return bool
     */
    public function displayTab()
    {
        return $this->class->displayTab();
    }


    /**
     * Как се показва блокът в левия панел на портала (cms_ExternalWrapper::renderPanel()); по желание
     *
     * Ключове: title, url, icon; classes - контролери, при които е избран (по подразбиране този от url); active - изрично;
     * order - ред в панела, без него е след останалите; count - HTML след надписа; place - 'user' за реда на потребителя; section - заглавие на отделна група; list - HTML под връзката в нея.
     *
     * @return array|null null - не се показва
     */
    public function getPanelItem()
    {
        if (method_exists($this->class, 'getPanelItem')) return $this->class->getPanelItem();

        return array('title' => $this->getBlockTabName(), 'url' => $this->getBlockTabUrl());
    }
}
