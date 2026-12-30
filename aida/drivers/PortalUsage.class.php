<?php


/**
 * Лично и фирмено потребление от последната проверка на връзката с Аида.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 * @title     Потребление на Аида
 */
class aida_drivers_PortalUsage extends core_BaseClass
{
    /** Един блок за всички свързани сървъри. */
    public $interfaces = 'bgerp_PortalBlockIntf';
    public $maxCnt = 1;


    /** Заглавието се настройва при персонализиране на портала. */
    public function addFields(core_Fieldset &$fieldset)
    {
        $fieldset->FLD('title', 'varchar(64)', 'caption=Заглавие,mandatory');
    }


    /** Локалният smart има собствен драйвер. */
    public function canSelectDriver($userId = null)
    {
        return core_Packs::isInstalled('aida') && !cls::load('ai_Setup', true) && haveRole('ai', $userId);
    }


    /** Не зарежда чуждо потребление при преглед на персонална подредба. */
    public function prepare($dRec, $userId = null)
    {
        $userId = $userId ?? core_Users::getCurrent();

        return (object) array('userId' => $userId, 'title' => $this->getBlockTabName($dRec),
            'ajax' => !empty($dRec->__cUrl), 'items' => (int) $userId === (int) core_Users::getCurrent() ? aida_Usage::portalData() : array());
    }


    /** Проверява отново правата при показване. Няма мрежови заявки от портала. */
    public function render($data)
    {
        if (empty($data->items) || (int) $data->userId !== (int) core_Users::getCurrent() || !$this->canSelectDriver()) {
            return !empty($data->ajax) ? new ET('') : null;
        }
        $title = $data->title;
        if (haveRole('admin,aiMaster')) $title = ht::createLink($title, array('aida_Usage', 'default'));
        $tpl = new ET("<div class='clearfix21 portal'><div class='legend'>[#TITLE#]</div>[#CONTENT#]</div>");
        $tpl->replace($title, 'TITLE');
        $money = core_Type::getByName('double(smartRound,maxDecimals=4)');
        foreach ($data->items as $item) {
            $tpl->append('<div><b>' . type_Varchar::escape($item['server']) . '</b> · ' . tr('От началото на месеца до')
                . ' ' . dt::mysql2verbal($item['asOf'], 'd.m.Y H:i') . '</div>', 'CONTENT');
            foreach (array('personal' => 'Моето потребление', 'company' => 'Фирмено потребление') as $key => $label) {
                if ($key === 'company' && (!isset($item[$key]) || !haveRole('aiMaster'))) continue;
                $row = $item[$key];
                $text = tr($label) . ' <b>' . $money->toVerbal($row['used']) . ' EUR</b>';
                if ($row['reserved'] > 0) $text .= ' · ' . tr('Резервирано') . ' ' . $money->toVerbal($row['reserved']) . ' EUR';
                if ($key === 'company') $text .= '<br>' . tr('Наличен баланс') . ' <b>' . $money->toVerbal($row['available']) . ' EUR</b>';
                $tpl->append('<div>' . $text . '</div>', 'CONTENT');
            }
        }

        return $tpl;
    }


    /** Име на блока на тесен екран. */
    public function getBlockTabName($dRec)
    {
        return type_Varchar::escape(tr($dRec->title ?? 'Потребление на Аида'));
    }


    /** Единствено данните от връзката се кешират, без споделяне на готовия HTML. */
    public function getCacheKey($dRec, $userId = null)
    {
        return md5(implode('|', bgerp_Portal::getPortalCacheKey($dRec, $userId ?? core_Users::getCurrent())));
    }


    /** Пространство за стандартното изчистване на портала. */
    public function getCacheTypeName($userId = null)
    {
        return 'Portal_AidaUsage';
    }
}
