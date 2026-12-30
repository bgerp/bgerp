<?php


/**
 * Търсенето в нашия сайт (е-магазин и статии) отвътре, както го вижда посетител: публичните страници
 * нямат права, затова го ползва и служител без роли за CMS и е-магазина.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_PublicPage
{
    /**
     * Източниците на съдържание, чиито страници се четат отвътре
     */
    const SOURCES = array('eshop_Groups', 'cms_Articles');


    /**
     * Най-много толкова резултата от търсенето във всяко меню на сайта
     */
    const SEARCH_LIMIT = 10;


    /**
     * Търси в сайта, както търсачката му: е-артикули, групи и статии с публичните им адреси
     *
     * @param string $q
     *
     * @return array title, url, section
     */
    public static function search($q)
    {
        $classIds = array();
        foreach (self::SOURCES as $class) {
            // Файлът може да го има и без инсталиран пакет, а тогава класът не е регистриран
            if (core_Packs::isInstalled(strtok($class, '_')) && cls::load($class, true)) {
                $classIds[] = core_Classes::getId($class);
            }
        }
        if (!countR($classIds)) {

            return array();
        }

        $res = array();
        $query = cms_Content::getQuery();
        $query->where("#state = 'active'");
        $query->in('source', $classIds);
        $query->orderBy('domainId', 'ASC');
        $query->orderBy('order', 'ASC');
        $byDomain = array();
        while ($menuRec = $query->fetch()) {
            $byDomain[$menuRec->domainId][] = $menuRec;
        }
        foreach ($byDomain as $menus) {
            $res = array_merge($res, self::searchMenus($menus, $q));
        }
        // Earlier clients do not support domain-scoped correction. Keep their original search.
        if (!$res && method_exists('cms_Content', 'findSearchResults')) {
            foreach ($byDomain as $domainId=>$menus) {
                $term = self::inMenu($menus[0], array(), function () use ($domainId, $q) {
                    return cms_Content::reduceSearch($q, $domainId);
                });
                if ($term && $term !== $q) $res = array_merge($res, self::searchMenus($menus, $term));
            }
        }

        return $res;
    }


    private static function searchMenus($menus, $q)
    {
        $res = array();
        foreach ($menus as $menuRec) {
            try {
                $found = (array) self::inMenu($menuRec, array(), function () use ($menuRec, $q) {
                    $rows = array();
                    $section = self::plain(cms_Content::getVerbal($menuRec, 'menu'));
                    foreach ((array) cls::get($menuRec->source)->getSearchResults($menuRec->id, $q, self::SEARCH_LIMIT) as $o) {
                        $rows[] = array('title' => self::plain($o->title ?? ''), 'url' => self::absoluteUrl($o->url ?? ''), 'section' => $section);
                    }

                    return $rows;
                });
                $res = array_merge($res, $found);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Грешка в един раздел не спира търсенето в останалите
                reportException($e);
            }
        }

        return $res;
    }


    /**
     * Изпълнява рендирането в контекста на менюто и домейна му, както при посещение на сайта
     *
     * @param int|stdClass $menu
     * @param array        $request  Параметрите на заявката - от тях са текущият адрес и страницата на списъка
     * @param callable     $callback
     *
     * @return mixed резултатът на $callback; null - менюто или домейнът му не са публикувани
     */
    protected static function inMenu($menu, $request, $callback)
    {
        $menuRec = is_object($menu) ? $menu : ($menu ? cms_Content::fetch($menu) : null);
        $domainRec = $menuRec ? cms_Domains::fetch($menuRec->domainId ?? null) : null;
        if (!$domainRec || ($menuRec->state ?? null) != 'active' || ($domainRec->state ?? null) != 'active') {

            return null;
        }

        // Публичният домейн се задава в Mode, не със setPublicDomain(): той пише в сесията и може да пренасочи хита
        $domainRec->actualDomain = strtolower(trim($_SERVER['SERVER_NAME'] ?? ''));
        $modes = array(
            'currentUserRec'                    => null,  // Като анонимен посетител: без служебните връзки и настройки
            cms_Domains::CMS_CURRENT_DOMAIN_REC => $domainRec,
            'currentPlg_cms_Domains'             => $domainRec,
            'cMenuId'                           => $menuRec->id,
            'screenMode'                        => 'wide',
            'lastActiveContragentFolder'        => null,  // Цените на посетителя, не на клиент от портала
        );
        $domain = $domainRec->domain ?? '';
        if ($domain !== '' && $domain != 'localhost') {
            $modes['BGERP_CURRENT_DOMAIN'] = $domain;
        }
        foreach ($modes as $name => $value) {
            Mode::push($name, $value);
        }
        core_Lg::push($domainRec->lang ?? 'bg');
        Request::push($request, 'aiPublicPage');
        try {

            return $callback();
        } finally {
            Request::pop('aiPublicPage');
            core_Lg::pop();
            foreach (array_reverse(array_keys($modes)) as $name) {
                Mode::pop($name);
            }
        }
    }


    /**
     * Абсолютният публичен адрес; без параметрите за служители (PU) и маркирането на търсенето (q)
     */
    protected static function absoluteUrl($url)
    {
        if (!is_array($url)) {

            return (string) $url;
        }
        unset($url['PU'], $url['q']);

        return toUrl($url, 'absolute');
    }


    /**
     * Текст без HTML
     */
    protected static function plain($value)
    {
        return trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES, 'UTF-8'));
    }
}
