<?php


/**
 * Клас 'cms_ExternalWrapper'
 *
 * Обвивка за външни потребители
 *
 *
 * @category  bgerp
 * @package   cms
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2016 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class cms_ExternalWrapper extends plg_ProtoWrapper
{
    /**
     * HTML клас за табовете на обвивката
     */
    protected $htmlClass = 'foldertabs';
    
    
    /**
     * Описание на табовете
     */
    public function description()
    {
        $orderedTabs = array();

        // Извличане на наличните блокове
        $tabBlocks = core_Classes::getOptionsByInterface('colab_BlockIntf');

        foreach ($tabBlocks as $className){
            $Intf = cls::getInterface('colab_BlockIntf', $className);
            if($Intf->displayTab()){
                $orderedTabs[$Intf->getTabOrder()] = $Intf;
            }
        }
        ksort($orderedTabs);

        // Показването им в таба
        foreach ($orderedTabs as $tabIntf){
            $tabUrl = $tabIntf->getBlockTabUrl();
            $this->TAB($tabUrl, $tabIntf->getBlockTabName(), 'partner');
        }
    }
    
    
    /**
     * Извиква се след рендирането на 'опаковката' на мениджъра
     */
    public function on_AfterRenderWrapping($invoker, &$tpl, $blankTpl, $data = null)
    {
        static $i;
        $i++;
        if ($i > 1) {
            
            return;
        }
        
        // Само страниците с партньорските табове следват вътрешната тема.
        $v2 = !Mode::isReadOnly() && !Mode::is('text', 'plain') && !Mode::is('exporting') && !Mode::is('renderForLlm')
            && (!Mode::get('wrapper') || Mode::is('wrapper', 'cms_page_External'))
            && haveRole('partner') && core_Users::isContractor()
            && core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2';
        if ($v2) {
            $this->htmlClass = 'partner-tabs';
        }

        // Рендиране на обвивката от бащата
        Mode::push('externalWrapper', true);
        parent::on_AfterRenderWrapping($invoker, $tpl, $blankTpl, $data);
        
        // Обграждаме обвивката със div
        if ($tpl instanceof core_ET) {
            if ($v2) {
                Mode::set('partnerPortalV2');
                $tpl->prepend("<div id='main-container' class='v2-content'>");
            } else {
                $tpl->prepend("<div class = 'contractorExtHolder'>");
            }
            $tpl->append('</div>');
        }
        Mode::pop('externalWrapper');
    }
}
