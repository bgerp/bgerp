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
    
    
    /** Формата се подготвя преди да се зададе partnerPortalV2 при рендирането на табовете. */
    public static function isPartnerPortalV2($mvc)
    {
        return $mvc->hasPlugin(__CLASS__)
            && !Mode::isReadOnly() && !Mode::is('text', 'plain') && !Mode::is('exporting') && !Mode::is('renderForLlm')
            && (!Mode::get('wrapper') || Mode::is('wrapper', 'cms_page_External'))
            && haveRole('partner') && core_Users::isContractor()
            && core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2';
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
        
        $v2 = self::isPartnerPortalV2($invoker);
        if ($v2) {
            $this->htmlClass = 'partner-tabs';
        }

        // Рендиране на обвивката от бащата
        Mode::push('externalWrapper', true);
        parent::on_AfterRenderWrapping($invoker, $tpl, $blankTpl, $data);
        
        // Обграждаме обвивката със div
        if ($tpl instanceof core_ET) {
            // Същият партньор може да разглежда и публичния сайт без тези табове.
            Mode::set('partnerPortal');
            if ($v2) {
                Mode::set('partnerPortalV2');
                $tpl->prepend(new ET("<div id='main-container' class='v2-content'><span class='v2-display-mode'>[#1#]</span>",
                    core_page_InternalV2::getThemeToggle()));
            } else {
                $tpl->prepend("<div class = 'contractorExtHolder'>");
            }
            $tpl->append('</div>');
        }
        Mode::pop('externalWrapper');
    }
}
