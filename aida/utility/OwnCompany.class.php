<?php


/**
 * Собствената фирма на инсталацията, а с пакета holding - и другите „Наши фирми“
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_OwnCompany
{
    /**
     * @return string[]  ownCompany - името с папката; ownCompanyNotes - бележките в картата;
     *                   otherCompanies - другите фирми по същия начин, през запетая
     */
    public static function getValues()
    {
        $company = class_exists('crm_Companies') ? crm_Companies::fetchOurCompany() : null;
        $name = self::describe($company);
        $others = array();
        if ($name !== '' && class_exists('holding_Companies') && core_Packs::isInstalled('holding')) {
            $query = holding_Companies::getQuery();
            $query->where("#state = 'active'");
            $query->orderBy('id', 'ASC');
            while ($rec = $query->fetch()) {
                $other = self::describe(crm_Companies::fetch($rec->companyId ?? 0));
                if ($other !== '') $others[] = $other;
            }
        }

        return array('ownCompany' => $name, 'ownCompanyNotes' => (string) ($company->info ?? ''), 'otherCompanies' => implode(', ', $others));
    }


    /**
     * Име на фирма с хендъла на папката ѝ
     *
     * @param stdClass|null $company
     *
     * @return string
     */
    protected static function describe($company)
    {
        $name = trim((string) ($company->name ?? ''));
        if ($name === '') return '';
        $notes = array();
        if (!empty($company->folderId)) $notes[] = '#F' . (int) $company->folderId;
        // За текстове на латиница и подписа на Аида в писмата
        $latin = self::getLatinName($company);
        if ($latin !== '' && $latin !== $name) $notes[] = 'in Latin: ' . $latin;

        return $notes ? $name . ' (' . implode('; ', $notes) . ')' : $name;
    }


    /** Името на фирмата, както bgERP го показва на английски: преводът от картата ѝ, иначе транслитерация. */
    protected static function getLatinName($company)
    {
        if (empty($company->id) || !class_exists('core_Lg') || !method_exists('crm_Companies', 'getVerbal_')) return '';
        core_Lg::push('en');
        Mode::push('text', 'plain');
        try {
            // По id: преводът се записва в подадения запис, а името на $company трябва да остане
            $name = crm_Companies::getVerbal((int) $company->id, 'name');
        } finally {
            Mode::pop('text');
            core_Lg::pop();
        }

        return trim(html_entity_decode(strip_tags((string) $name), ENT_QUOTES, 'UTF-8'));
    }
}
