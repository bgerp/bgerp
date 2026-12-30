<?php


/**
 * SEO reports for CMS content.
 */
class seo_Setup extends core_ProtoSetup
{
    public $version = '0.4';
    public $info = 'SEO на съдържанието в CMS';
    public $depends = 'cms=0.1,frame2=0.1';
    public $managers = array('seo_Sites', 'seo_Audits', 'seo_Referrals');
    public $defClasses = 'seo_reports_Performance';
    public $cronSettings = array(
        array('systemId' => 'SeoRefresh', 'description' => 'Обновяване на SEO данните', 'controller' => 'seo_Sites',
            'action' => 'Refresh', 'period' => 15, 'offset' => 8, 'timeLimit' => 80),
        array('systemId' => 'SeoReferrals', 'description' => 'Обобщаване на рефериранията по сайтове', 'controller' => 'seo_Referrals',
            'action' => 'Aggregate', 'period' => 2, 'offset' => 1, 'timeLimit' => 30),
    );


    public function install()
    {
        $html = parent::install();
        // Remove the separate menu and public observer from early installations.
        if ($removed = bgerp_Menu::remove('seo')) {
            $html .= $removed;
            bgerp_Menu::clearCache();
        }
        cls::get('core_Plugins')->deinstallPlugin('seo_Observer', 'cms_page_External');
        if (cls::load('seo_Aida', true)) $html .= seo_Aida::install();

        return $html;
    }


    public function loadSetupData($itr = '')
    {
        $html = parent::loadSetupData($itr);
        seo_Sites::discover();
        if (cls::load('seo_Aida', true)) $html .= seo_Aida::loadSetupData();

        return $html;
    }


    public function deinstall()
    {
        $html = parent::deinstall();
        if ($this->canDeinstall() && cls::load('seo_Aida', true)) $html .= seo_Aida::deinstall();

        return $html;
    }
}
