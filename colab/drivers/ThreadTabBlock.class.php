<?php


/**
 * Блок за Изглед на нишки в папка на партньор
 *
 *
 * @category  bgerp
 * @package   colab
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2023 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Изглед на нишки в папка на партньор
 */
class colab_drivers_ThreadTabBlock extends core_BaseClass
{
    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'colab_BlockIntf';


    /**
     * Подредба на таба
     * @return int
     */
    public function getTabOrder()
    {
        return 3;
    }


    /**
     * Подготвя данните
     * @return array
     */
    public function getBlockTabUrl()
    {
        $folderId = Request::get('folderId', 'key(mvc=doc_Folders,select=title)');
        $folderId = $folderId ?? Mode::get('lastFolderId');
        if ($folderId && colab_Threads::haveRightFor('list', (object) array('folderId' => $folderId))) {

            return array('colab_Threads', 'list', 'folderId' => $folderId);
        }

        return array();
    }


    /**
     * Връща заглавието за таба на съответния блок
     * @return string
     */
    public function getBlockTabName()
    {
        return 'Теми||Threads';
    }


    /**
     * Може ли да се избира блока
     * @return bool
     */
    public function displayTab()
    {
        if(core_Packs::isInstalled('colab')) return true;

        return false;
    }


    /** Темите в папката на отворената нишка, иначе в последно отворената папка */
    public function getPanelItem()
    {
        $threadId = Request::get('threadId', 'key(mvc=doc_Threads)');
        $folderId = $threadId ? doc_Threads::fetchField($threadId, 'folderId') : null;
        if ($folderId && colab_Threads::haveRightFor('list', (object) array('folderId' => $folderId))) {
            Mode::setPermanent('lastFolderId', $folderId);
            $url = array('colab_Threads', 'list', 'folderId' => $folderId);
        } else {
            $url = $this->getBlockTabUrl();
            if (!$url && ($folderId = colab_Folders::getDefaultFolderId())) $url = array('colab_Threads', 'list', 'folderId' => $folderId);
        }

        return $url ? array('title' => 'Документи||Documents', 'url' => $url, 'icon' => 'img/16/page_white_text.png', 'order' => 2, 'forDocuments' => true) : null;
    }
}
