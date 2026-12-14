<?php


/**
 * Versioned production files for products and inquiries.
 *
 * @category  bgerp
 * @package   prodfiles
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class prodfiles_Setup extends core_ProtoSetup
{
    public $version = '0.1';
    public $startCtr = 'prodfiles_Files';
    public $startAct = 'list';
    public $managers = array('prodfiles_FileTypes', 'prodfiles_Files');
    public $info = 'Производствени файлове към артикули и запитвания с типове и версии';


    public function install()
    {
        $html = parent::install();
        $html .= cls::get('fileman_Buckets')->createBucket(prodfiles_Files::BUCKET, 'Файлове на продуктите', null, '200MB', 'powerUser', 'powerUser');

        return $html;
    }


    public function loadSetupData($itr = '')
    {
        $res = parent::loadSetupData($itr);
        $Plugins = cls::get('core_Plugins');
        foreach (array('cat_Products' => 'артикулите', 'marketing_Inquiries2' => 'запитванията') as $class => $what) {
            if (cls::load($class, true)) {
                $res .= $Plugins->installPlugin("Файлове на продукта в {$what}", 'prodfiles_plg_DocumentFiles', $class, 'private');
            }
        }
        if (cls::load('distro_Group', true)) {
            $res .= $Plugins->installPlugin('Файлове от артикула във файловата група', 'prodfiles_plg_DistroGroup', 'distro_Group', 'private');
        }

        return $res;
    }
}
