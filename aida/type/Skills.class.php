<?php


/**
 * Клас 'aida_type_Skills' - избрани собствени умения на инсталацията, записани с имената си (виж aida_Skills::getKeys())
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_type_Skills extends type_Set
{
    /** Името се показва и без списък с възможните */
    public function getVerbal($k)
    {
        return ai_DialogExtras::getSkillTitle($k);
    }
}
