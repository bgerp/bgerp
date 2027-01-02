<?php


/**
 * Табът „Аида“ в портала за партньори
 *
 * @category  bgerp
 * @package   ai
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2027 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 * @title     Аида в изгледа на партньор
 */
class ai_drivers_PartnerTabBlock extends core_BaseClass
{
    public $interfaces = 'colab_BlockIntf';


    public function getTabOrder()
    {
        return 1;
    }


    public function getBlockTabUrl()
    {
        return array('ai_PartnerDialogs', 'list');
    }


    public function getBlockTabName()
    {
        return 'Аида||Aida';
    }


    /** Новият разговор и досегашните в левия панел (colab_BlockIntf::getPanelItem()) */
    public function getPanelItem()
    {
        $act = strtolower((string) Request::get('Act'));

        return array('title' => 'Нов разговор||New conversation', 'url' => $this->getBlockTabUrl(), 'icon' => 'img/16/chat.png',
            'active' => is_a(cls::getClassName(Request::get('Ctr')), 'ai_PartnerDialogs', true) && in_array($act, array('', 'default', 'list'), true),
            'section' => 'Разговори с Аида||Conversations with Aida', 'list' => ai_PartnerDialogs::renderPanelDialogs());
    }


    /** Класът се пита и за анонимен посетител на сайта, затова евтината проверка е първа */
    public function displayTab()
    {
        return core_Users::haveRole('partner') && ai_PartnerDialogs::canAsk();
    }
}
