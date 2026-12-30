<?php


/** Internal mapping preserves report and audit IDs across domain renames. */
class seo_Sites extends seo_Internal
{
    public $title = 'Сайтове за SEO справки';
    public $loadList = 'plg_Created';


    public function description()
    {
        $this->FLD('cmsDomainId', 'key(mvc=cms_Domains,select=titleExt)', 'caption=Домейн,input=none');
        $this->FLD('name', 'varchar(255)', 'caption=Сайт и език,input=none');
        $this->FLD('baseUrl', 'varchar(300)', 'caption=Адрес,input=none');
        $this->FLD('pages', 'int', 'caption=Страници,input=none');
        $this->FLD('issues', 'int', 'caption=За преглед,input=none');
        $this->FLD('status', 'varchar(255)', 'caption=Обхват,input=none');
        $this->FLD('checkedOn', 'datetime', 'caption=Последна проверка,input=none');
        $this->setDbUnique('cmsDomainId');
    }


    /** Keep IDs stable on domain renames. A language is scoped by its CMS domain. */
    public static function discover()
    {
        if (!core_Packs::isInstalled('cms')) return;
        $query = cms_Domains::getQuery();
        $query->where("#state = 'active'");
        $query->show('id,domain,lang');
        $configured = defined('BGERP_ABSOLUTE_HTTP_HOST') ? BGERP_ABSOLUTE_HTTP_HOST : null;
        while ($domain = $query->fetch()) {
            $id = (int) $domain->id;
            $old = self::fetch("#cmsDomainId = {$id}", '*', false);
            $scheme = parse_url($old->baseUrl ?? '', PHP_URL_SCHEME) ?: core_App::getUrlScheme(EF_HTTPS == 'MANDATORY');
            $base = seo_Rules::siteBase($domain->domain, $configured, $scheme);
            $site = (object) array('cmsDomainId'=>$id, 'name'=>seo_Rules::authority($base) . ' (' . $domain->lang . ')',
                'baseUrl'=>$base);
            if (!$old) {
                self::save($site, null, 'IGNORE');
            } elseif ($old->name !== $site->name || $old->baseUrl !== $site->baseUrl) {
                $site->id = $old->id;
                $site->checkedOn = null;
                self::save($site, 'name,baseUrl,checkedOn');
            }
        }
    }


    public static function visible($site, $userId = null)
    {
        $userId = (int) ($userId ?? core_Users::getCurrent());
        if (empty($site->cmsDomainId) || $userId <= 0 || !haveRole('powerUser', $userId) || !core_Packs::isInstalled('cms')) return false;
        $domain = cms_Domains::fetch((int) $site->cmsDomainId, '*', false);

        return $domain && ($domain->state ?? '') === 'active' && cms_Domains::haveRightFor('select', $domain, $userId);
    }


    public static function allowed($userId = null)
    {
        if (!haveRole('powerUser', $userId) || !core_Packs::isInstalled('cms')) return array();
        $query = self::getQuery();
        $query->orderBy('name');
        $sites = array();
        while ($site = $query->fetch()) {
            if (self::visible($site, $userId)) $sites[(int) $site->id] = $site->name;
        }

        return $sites;
    }


    public static function authorized($id)
    {
        $rec = (int) $id > 0 ? self::fetch((int) $id, '*', false) : null;
        if (!self::visible($rec)) throw new DomainException('Липсва достъп до езиковата версия на сайта.');

        return $rec;
    }


    public function cron_Refresh()
    {
        self::discover();
        if (!core_Packs::isInstalled('cms')) return;
        $query = self::getQuery();
        $query->EXT('domainState', 'cms_Domains', 'externalName=state,externalKey=cmsDomainId');
        $query->where("#domainState = 'active'");
        $query->where(array("(#checkedOn IS NULL OR #checkedOn < '[#1#]')", dt::today()));
        $query->orderBy('checkedOn', 'ASC');
        $query->limit(10);
        $start = time();
        while (time() - $start < 45 && ($site = $query->fetch())) {
            $lock = 'seoRefresh' . (int) $site->id;
            if (!core_Locks::get($lock, 100, 0)) continue;
            try {
                $report = seo_Content::scan($site);
                seo_Audits::record($site, $report);
                $site->pages = count($report['rows']);
                $site->issues = $report['issues'];
                $site->status = $report['notice'];
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                $site->status = 'Неуспешна проверка на съдържанието';
                $site->pages = $site->issues = null;
                reportException($e);
            } finally {
                $site->checkedOn = dt::now();
                self::save($site, 'checkedOn,status,pages,issues');
                core_Locks::release($lock);
            }
        }
    }
}
