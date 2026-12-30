<?php


/**
 * Мениджър на домейни на които отговаря CSM подсистемата
 *
 *
 * @category  bgerp
 * @package   cms
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class cms_Domains extends core_Embedder
{
    /**
     * Име под което записваме в сесията текущия език на CMS изгледа
     */
    const CMS_CURRENT_LANG = 'CMS_CURRENT_LANG';
    
    
    /**
     * Име под което записваме в сесията текущия домейн на CMS изгледа
     */
    const CMS_CURRENT_DOMAIN_REC = 'CMS_CURRENT_DOMAIN_REC';
    
    
    /**
     * Име за sitemap.xml, когато се показва в robots.txt. 
     * Ако името е различно, няма да се показва в robots.txt. 
     */
    const CMS_PUBLIC_SITEMAP_NAME = 'public-sitemap.xml';


    // Имена на файловете, които core_App::run() сервира от корена на сайта.
    const WEBROOT_FILE_PATTERN = '/^[a-z0-9_-]+\.[a-z0-9]{2,11}$/D';


    const EDIT_FAVICON_HEADERS = 'Cache-Control: public, max-age=31536000, immutable';


    /**
     * Разделител между темата на страницата и името на сайта в заглавието
     */
    const TITLE_SEPARATOR = ' – ';


    /**
     * Полетата с името на сайта, които не влизат в автоматичните заявки
     */
    protected static $siteNameFields = array('siteName', 'siteAltNames', 'homeTitle');


    /**
     * Заредените в хита полета с името на сайта по домейн; null - полетата още ги няма в БД
     */
    protected static $siteNameCache = array();


    
    /**
     * Необходими плъгини
     */
    public $loadList = 'plg_RowTools2, cms_Wrapper, plg_Created, plg_Current, plg_State2, plg_Select, plg_PrevAndNext, change_Plugin';
    
    
    /**
     * Заглавие
     */
    public $singleTitle = 'Домейн';
    
    
    /**
     * Заглавие на мениджъра
     */
    public $title = 'Домейни';
    
    
    /**
     * Права за писане
     */
    public $canWrite = 'ceo, admin, cms';
    
    
    /**
     * Права за писане
     */
    public $canEdit = 'no_one';
    public $canChangerec = 'ceo, admin, cms';


    /** Само настройките на домейна. Без ключове, кешове и сериализирано състояние на драйвера. */
    public $changableFields = 'domain,lang,theme,navigationPosition,searchPosition,shared,mandatoryAgreeText,siteName,siteAltNames,homeTitle,seoTitle,seoDescription,seoKeywords,sitemap,llmsTxt,favicon,editFavicon,wrFiles';
    
    
    /**
     * Кой може да редактира системните данни
     */
    public $canEditsysdata = 'ceo,admin,cms';
    
    
    /**
     * Кой може да изтрива системните данни
     */
    public $canDeletesysdata = 'ceo,admin,cms';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo, cms, admin';


    /**
     * Кой може да деселектира
     */
    public $canDeselectcurrent = 'no_one';


    /**
     * Кой може да избира текущ домейн
     */
    public $canSelect = 'ceo, admin, cms';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo, cms, admin';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canChangestate = 'admin';
    
    
    /**
     * Икона по подразбиране за единичния обект
     */
    public $singleIcon = 'img/16/domain_names_advanced.png';
    
    
    /**
     * Поле за единичен изглед
     */
    public $rowToolsSingleField = 'domain';
    
    
    /**
     * Свойство, което указва интерфейса на вътрешните обекти
     */
    public $innerObjectInterface = 'cms_ThemeIntf';
    
    
    /**
     * Как се казва полето за избор на вътрешния клас
     */
    public $innerClassField = 'theme';
    
    
    /**
     * Как се казва полето за данните от формата на драйвъра
     */
    public $innerFormField = 'form';
    
    
    /**
     * Как се казва полето за записване на вътрешните данни
     */
    public $innerStateField = 'innerState';
    
    
    /**
     * Текущият публичен домейн
     */
    public static $publicDomainRec;
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'domain,lang,theme,themePalette,createdOn,createdBy';


    /** Избраната палитра се съхранява във вградените настройки на темата. */
    public static function on_AfterRecToVerbal($mvc, $row, $rec, $fields = array())
    {
        if (($rec->domain ?? '') === 'localhost' && (isset($fields['-list']) || isset($fields['-single']))) {
            $row->domain = type_Varchar::escape(cms_DomainHost::display($rec->domain));
        }
        if (isset($fields['-single'])) {
            $stored = self::fetchSiteNameFields($rec->id);
            foreach (self::$siteNameFields as $name) {
                $row->{$name} = $mvc->getFieldType($name)->toVerbal($stored->{$name} ?? null);
            }
            $row->editFavicon = $mvc->getFieldType('editFavicon')->toVerbal(self::fetchEditFavicon($rec->id));
            self::prepareSiteNameRows($row, $rec);
        }

        if (!isset($fields['-list'])) {
            return;
        }
        $driver = $mvc->getDriver($rec);
        if ($driver instanceof cms_themes_cards_Theme) {
            $themeFields = new core_FieldSet();
            $driver->addEmbeddedFields($themeFields);
            $palette = $rec->form->colorPalette ?? 'default';
            $row->themePalette = $themeFields->getFieldType('colorPalette')->toVerbal($palette);
        }
    }

    
    
    /**
     * Възможна ли е смяната на вече избран драйвер?
     */
    public $allowDriverChange = true;


    /**
     * Шаблон за единичния изглед
     */
    public $singleLayoutFile = 'cms/tpl/SingleLayoutDomain.shtml';


    /**
     * Описание на модела
     */
    public function description()
    {
        // Домейн
        $this->FLD('domain', 'varchar(64)', 'caption=Домейн,mandatory');
        
        // Език
        $this->FLD('lang', 'varchar(2)', 'caption=Език');
        
        // Заглавие
        $default = cms_DomainHost::display('localhost');
        $label = $default === 'localhost' ? '#domain' : "IF(#domain = 'localhost', '{$default}', #domain)";
        $this->XPR('titleExt', 'varchar(270)', "CONCAT({$label}, ', ', #lang)");
        
        // Singleton клас - източник на данните
        $this->FLD('theme', 'class(interface=cms_ThemeIntf, allowEmpty, select=title)', 'caption=Кожа,silent,mandatory,notFilter,refreshForm');
        
        $this->FNC('themePalette', 'varchar', 'caption=Цветова палитра,input=none,single=none,dependFromFields=form');

        $this->FLD('navigationPosition', 'enum(left=Лява лента,right=Дясна лента,top=Над съдържанието,dropdown=Падащи менюта под основното меню,none=Без навигация — разгърнат списък с подгрупи)', 'caption=Оформление->Положение на навигацията,allowEmpty');
        $this->FLD('searchPosition', 'enum(content=В съдържанието,menu=В основното меню)', 'caption=Оформление->Позиция на търсачката,value=content');

        // Поле за настройките за филтриране на данните, които потребителят е посочил във формата
        $this->FLD('form', 'blob(1000000, serialize, compress)', 'caption=Филтър,input=none,single=none,column=none');
        
        // Извлечените данни за отчета. "Снимка" на състоянието на източника.
        $this->FLD('innerState', 'blob(1000000, serialize, compress)', 'caption=Данни,input=none,single=none,column=none');

        // Споделяне
        $this->FLD('shared', 'userList(roles=cms|admin|ceo)', 'caption=Споделяне');
        
        $this->setDbUnique('domain,lang');
        
        // Съгласие с ОУ
        $this->FLD('mandatoryAgreeText', 'richtext(rows=1)', 'caption=Задължителен текст за съгласие->Текст,autohide');
        
        // Името и другите имена са общи за езиковите версии на домейна. Полетата се зареждат изрично,
        // за да работи сайтът и преди инициализацията на пакета.
        $this->FLD('siteName', 'varchar(128)', 'caption=Име и заглавия->Име на сайта,dbAutoselectExcluded', array('hint' => 'Кратко публично име на сайта – обикновено марката, а не юридическото име на фирмата. Например „Extrapack“, а не „Екстрапак АД“. Google го показва над адреса в резултатите, а CMS го добавя в края на заглавията на страниците. Общо е за всички езикови версии на домейна. Отделен магазин или каталог може да има свое име, например „Екстрапак Магазин“. Добре е същото име да се вижда и в шапката на сайта.'));
        $this->FLD('siteAltNames', 'text(rows=2)', 'caption=Име и заглавия->Други имена,dbAutoselectExcluded', array('hint' => 'Незадължително. Други изписвания, по които хората познават сайта – по едно на ред. Например „Екстрапак“ за „Extrapack“. Домейнът не е нужно да се пише. Общо е за всички езикови версии на домейна.'));
        $this->FLD('homeTitle', 'varchar(128)', 'caption=Име и заглавия->Заглавие на началната страница,dbAutoselectExcluded', array('hint' => 'Какво предлага сайтът – на езика на тази версия. Например „Чанти и опаковки по поръчка“. Името на сайта се добавя автоматично след тире. Ако е празно, се използва заглавието на първото меню.'));
        $this->FLD('seoTitle', 'varchar(128)', 'caption=Име и заглавия->Подпис в заглавията,autohide', array('hint' => 'Текстът след тирето в заглавието на всяка страница, например „Хартиени пликове – Extrapack“. Ако е празно, се използва името на сайта. Попълнете само ако на този език е нужна друга или по-кратка форма.'));

        // SEO Описание
        $this->FLD('seoDescription', 'text(255,rows=3)', 'caption=SEO->Description,autohide');
        
        // SEO Ключови думи
        $this->FLD('seoKeywords', 'text(255,rows=3)', 'caption=SEO->Keywords,autohide');
        
        // Sitemap.xml
        $this->FLD('sitemap', 'varchar(64)', 'caption=Статични файлове->SiteMap.xml,placeholder=Няма,suggestions=|' . self::CMS_PUBLIC_SITEMAP_NAME);

        // Описание на сайта за езиковите модели
        $this->FLD('llmsTxt', 'enum(no=Не,yes=Да)', 'caption=Статични файлове->llms.txt,notNull,value=no');
        
        // Икона за сайта
        $this->FLD('favicon', 'fileman_FileType(bucket=gallery_Pictures)', 'caption=Статични файлове->Икона за сайта');

        // Зарежда се изрично само когато трябва да се определи иконата на таба.
        $this->FLD('editFavicon', 'fileman_FileType(bucket=gallery_Pictures)', 'caption=Статични файлове->Икона за редактиране,dbAutoselectExcluded');
        
        // Други
        $this->FLD('wrFiles', 'fileman_FileType(bucket=cmsFiles)', 'caption=Статични файлове->Други(zip)');
        
        // Други
        $this->FLD('toRemove', 'blob(serialize)', 'caption=Статични файлове->За премахване,input=none,column=none');
    }
    
    
    /** Публичните страници остават достъпни и между обновяването на кода и инициализацията на cms. */
    public static function on_AfterDescription(core_Master &$mvc)
    {
        if (!$mvc->db->isFieldExists($mvc->dbTableName, 'change_modified_by')) {
            $mvc->setField('version,subVersion,changeModifiedBy,changeModifiedOn', 'dbAutoselectExcluded');
        }
    }


    /** Старите връзки към редакция минават през същата проверка и запис на версия. */
    public function act_Edit()
    {
        return $this->action('changeFields');
    }


    /** change_Plugin получава пълната стара версия, включително полетата извън автоматичния SELECT. */
    public static function on_AfterInputChanges($mvc, $old, $new)
    {
        self::completeRevision($mvc, $old);
    }


    private static function completeRevision($mvc, $rec)
    {
        $extra = self::fetch($rec->id, 'siteName,siteAltNames,homeTitle,editFavicon', false);
        foreach (array('siteName', 'siteAltNames', 'homeTitle', 'editFavicon') as $name) {
            $rec->{$name} = $extra->{$name} ?? null;
        }
        $theme = new core_FieldSet();
        if ($driver = $mvc->getDriver($rec)) {
            $driver->addEmbeddedFields($theme);
        }
        $fields = self::themeFields($mvc, $theme);
        foreach ($fields as $name=>$field) {
            $rec->{$name} = $rec->form->{$name} ?? null;
        }

        return array_keys($fields);
    }


    /** Настройки, въведени от потребителя, без служебните полета на драйвера. */
    private static function themeFields($mvc, $form)
    {
        return array_filter(array_diff_key($form->fields, $mvc->fields), function ($field) {
            return $field->kind === 'FLD' && !in_array($field->input ?? '', array('hidden', 'none'), true);
        });
    }


    /**
     * Вземаме всички публични домейни
     */
    public static function findPublicDomainRecs()
    {
        // Вземаме домейна от текущото URL
        $serverName = $_SERVER['SERVER_NAME'] ?? '';
        $domain = strtolower(trim($serverName));
        
        // Най-добре е да имаме запис за точно този домейн
        $query = self::getQuery();
        $domainRecs = $query->fetchAll(array("#domain = '[#1#]'", $domain));
        
        if (!$domainRecs || countR($domainRecs) == 0) {
            
            // Намираме и алтернативния домейн
            if (strpos($domain, 'www.') === 0) {
                $altDomain = substr($domain, 4);
            } else {
                $altDomain = 'www.' . $domain;
            }
            
            $query = self::getQuery();
            $domainRecs = $query->fetchAll(array("#domain = '[#1#]'", $altDomain));
        }
        
        if (!$domainRecs || countR($domainRecs) == 0) {
            $query = self::getQuery();
            $domainRecs = $query->fetchAll(array("#domain = '[#1#]'", 'localhost'));
        }
        
        return $domainRecs;
    }
    
    
    /**
     * Връща id към текущия домейн
     */
    public static function getPublicDomain($part = null, $lang = null, $getCurrentDomainId = true)
    {
        $domainRec = Mode::get(self::CMS_CURRENT_DOMAIN_REC);

        if ($getCurrentDomainId) {
            $domainId = cms_Domains::getCurrent('id', false);
        }

        if (isset($domainId) && (!isset($domainRec) || ($domainRec->id != $domainId))) {
            self::setPublicDomain($domainId);
            $domainRec = Mode::get(self::CMS_CURRENT_DOMAIN_REC);
        }
        
        // Вземаме домейна от текущото URL
        $serverName = $_SERVER['SERVER_NAME'] ?? '';
        $domain = strtolower(trim($serverName));
        
        if (!$domainRec || (isset($lang) && $domainRec->lang != $lang) || (($domainRec->actualDomain ?? null) != $domain)) {
            $domainRecs = self::findPublicDomainRecs();
            
            $cmsLangs = self::getCmsLangs($domainRecs);
            
            // Определяме езика, ако не е зададен или е зададен неправилно
            if (!$lang || !isset($cmsLangs[$lang])) {
                $lang = self::detectLang($cmsLangs);
            }
            
            // Определяме домейна, който отговаря на езика
            $domainRecsCnt = countR($domainRecs);
            foreach ($domainRecs as $dRec) {
                if ($dRec->lang == $lang || !$domainRec || ($domainRecsCnt == 1)) {
                    $domainRec = $dRec;
                }
            }
            
            if ($domainRec) {
                
                // Задаваме действителния домейн, на който е намерен този
                $domainRec->actualDomain = $domain;
                
                Mode::setPermanent(self::CMS_CURRENT_DOMAIN_REC, $domainRec);
                
                if ($domainRec->id) {
                    self::selectCurrent($domainRec->id);
                }
            }
        }
        
        if (!$domainRec || ($part == 'id' && !$domainRec->{$part})) {
            wp($domainRec);
        }
        
        if ($part) {

            return $domainRec->{$part} ?? null;
        }
        
        return $domainRec;
    }


    /**
     * Връща указаната част (по подразбиране - id-то) на текущия за сесията запис
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param string   $part   поле от модела-домакин
     * @param bool|int $bForce Дали да редирект към мениджъра ако не е избран текущ обект. Ако е int и няма избран мениджър, автоматично се избира
     */
    public static function on_AfterGetCurrent($mvc, &$res, $part = 'id', $bForce = true)
    {
        if (!isset($res)) {
            if (Mode::get('getPublicDomain') !== false) {
                $res = $mvc->getPublicDomain($part, null, false);
            }
        }
    }
    
    
    /**
     * Дали хитът е вътрешен (крон, CLI), а не заявка от браузър към публичния сайт
     *
     * @return bool
     */
    private static function isInternalHit()
    {
        if (php_sapi_name() === 'cli' || empty($_SERVER['HTTP_HOST'])) {

            return true;
        }

        return (bool) core_Cron::getCurrentRec();
    }


    /**
     * Задава текущия публичен домейн
     */
    public static function setPublicDomain($id)
    {
        $rec = self::fetch($id);
        
        if (empty($rec)) {
            
            return;
        }

        // Задаваме действителния домейн, на който е намерен този
        $rec->actualDomain = strtolower(trim($_SERVER['SERVER_NAME'] ?? ''));

        if(defined('BGERP_ABSOLUTE_HTTP_HOST')) {
            $mainHost = BGERP_ABSOLUTE_HTTP_HOST;
        } else {
            $mainHost = $rec->actualDomain;
        }

        $newHost = ($rec->domain == 'localhost') ? $mainHost : $rec->domain;
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        // При крон и CLI хостът е служебен и несъответствието с домейна е нормално -
        // redirect() би прекратил хита с exit() насред работата му (@see core_App::redirect)
        if(($newHost != $rec->actualDomain) && $requestMethod === 'GET' && !self::isInternalHit()) {
            $httpHost = $_SERVER['HTTP_HOST'] ?? '';
            $requestUri = $_SERVER['REQUEST_URI'] ?? '/';
            $url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://{$httpHost}{$requestUri}";
            $newUrl = core_Url::change($url, array(), $newHost);
            
            redirect($newUrl, false, null,'notice', true);
        }
        
        Mode::setPermanent(self::CMS_CURRENT_DOMAIN_REC, $rec);
    }
    
    
    /**
     * Връща активните езици за подадените домейни или за текущия публичен домейн
     */
    public static function getCmsLangs($domainRecs = null)
    {
        if ($domainRecs === null) {
            $domainRecs = self::findPublicDomainRecs();
        }
        
        $cmsLangs = array();
        foreach ($domainRecs as $rec) {
            if ($rec->state != 'active') {
                continue;
            }

            $cmsLangs[$rec->lang] = $rec->lang;
        }
        
        return $cmsLangs;
    }
    
    
    /**
     * Подготвя поле за въвеждане на домейн
     */
    public static function setFormField($form, $field = 'domainId')
    {
        $opt = array();
        $query = self::getQuery();
        while ($rec = $query->fetch()) {
            if (self::haveRightfor('select', $rec)) {
                $opt[$rec->id] = self::getRecTitle($rec);
            }
        }
        
        expect($form instanceof core_Form);
        $form->setOptions($field, $opt);
        $form->setDefault($field, self::getCurrent('id', false));
    }
    
    
    /**
     * Определя най-добрия език за този потребител за тази сесия
     */
    public static function detectLang($cmsLangs)
    {
        // Ако имаме само един език - избираме него
        if (is_array($cmsLangs) && countR($cmsLangs) == 1) {
            
            return key($cmsLangs);
        }
        
        $langParse = array();
        $acceptLanguage = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';

        // Парсираме Accept-Language съгласно:
        // http://www.w3.org/Protocols/rfc2616/rfc2616-sec14.html#sec14.4
        preg_match_all(
           '/([a-z]{1,8})' .       // M1 - First part of language e.g en
           '(-[a-z]{1,8})*\s*' .   // M2 -other parts of language e.g -us
           // Optional quality factor M3 ;q=, M4 - Quality Factor
           '(;\s*q\s*=\s*((1(\.0{0,3}))|(0(\.[0-9]{0,3}))))?/i',
            $acceptLanguage,
           $langParse
        );
        
        $langs = $langParse[1]; // M1 - First part of language
        $quals = $langParse[4]; // M4 - Quality Factor
        
        $numLanguages = countR($langs);
        $langArr = array();
        
        for ($num = 0; $num < $numLanguages; $num++) {
            $newLang = strtolower($langs[$num]);
            $newQual = isset($quals[$num]) ? ((empty($quals[$num]) ? 1.0 : floatval($quals[$num]))) : 0.0;
            
            // Choose whether to upgrade or set the quality factor for the
            // primary language.
            $langArr[$newLang] = (isset($langArr[$newLang])) ? max($langArr[$newLang], $newQual) : $newQual;
        }
        
        if ($countryCode2 = drdata_IpToCountry::get()) {
            $langsInCountry = arr::make(drdata_Countries::fetchField("#letterCode2 = '{$countryCode2}'", 'languages'));
            
            if (countR($langsInCountry)) {
                foreach ($langsInCountry as $lg) {
                    $langArr[$lg] = ($langArr[$lg] ?? 0) + 1;
                }
            }
        }
        $langArr['en'] = $langArr['en'] ?? 0.01;

        if (isset($langArr['en'])) {
            $langArr['en'] *= 0.99;
        }
        if (isset($langArr['bg'])) {
            $langArr['bg'] *= 1.80;
        }
        
        // sort list based on value
        // langArr will now be an array like: array('EN' => 1, 'ES' => 0.5)
        arsort($langArr, SORT_NUMERIC);
        
        foreach ($langArr as $lg => $q) {
            if (isset($cmsLangs[$lg])) {
                
                return $lg;
            }
        }
        
        // Ако не сме определили езика - връщаме първия срещнат
        return key($langArr);
    }
    
    
    /**
     * Връща темата за външния изглед
     */
    public static function getCmsSkin()
    {
        $driver = null;
        $dRec = self::getPublicDomain();
        if (is_object($dRec)) {
            $driver = self::getDriver($dRec->id);
        }
        
        // Вложените шаблони минават през темата, докато кожата не се определи отново
        core_ET::$includePathResolver = ($driver instanceof cms_ProtoTheme) ? array($driver, 'resolveIncludePath') : null;
        
        return $driver;
    }


    /**
     * Връща URL на иконата за страници с форма за въвеждане
     *
     * @param bool $addIndicator Дали върху върнатата икона да се добави индикатор
     *
     * @return string
     */
    public static function getEditFaviconUrl(&$addIndicator = null)
    {
        $addIndicator = true;
        $domainId = self::getPublicDomain('id');
        if ($domainId) {
            $cacheType = get_called_class();
            $cacheKey = "faviconSources|{$domainId}";
            $cached = core_Cache::get($cacheType, $cacheKey, 1440);

            if ($cached === false) {
                $faviconData = self::fetchInputFavicons($domainId, $isAvailable);
                $cached = array(
                    'favicon' => $faviconData->favicon ?? null,
                    'editFavicon' => $faviconData->editFavicon ?? null,
                    'wrFiles' => $faviconData->wrFiles ?? null,
                );

                // Не кешираме резултат от все още неинициализирана БД. След
                // инициализацията следващата заявка трябва веднага да опита пак.
                if ($isAvailable) {
                    core_Cache::set($cacheType, $cacheKey, $cached, 1440);
                }
            }

            if (!empty($cached['editFavicon'])) {
                $addIndicator = false;

                return getBoot(true, true, true) . '/favicon-edit.ico?v=' . substr(md5($cached['editFavicon']), 0, 12);
            }

            // Същият приоритет като при публикуването на стандартната икона:
            // „Икона за сайта“, след това „Други (zip)“.
            if (!empty($cached['favicon'])) {
                return getBoot(true, true, true) . '/favicon.ico?v=' . substr(md5($cached['favicon']), 0, 12);
            }

            if (!empty($cached['wrFiles'])) {
                return getBoot(true, true, true) . '/favicon.ico?v=' . substr(md5($cached['wrFiles']), 0, 12);
            }
        }

        return getBoot(true, true, true) . '/favicon.ico';
    }


    /**
     * Зарежда източниците за основната и персоналната редакционна икона
     *
     * @param int  $domainId
     * @param bool $isAvailable Дали полето за редакционна икона съществува в БД
     *
     * @return stdClass
     */
    protected static function fetchInputFavicons($domainId, &$isAvailable = null)
    {
        $isAvailable = true;
        try {
            $domainRec = self::fetch((int) $domainId, 'favicon,editFavicon,wrFiles', false);
        } catch (core_exception_Db $e) {
            if (!$e->isNotInitializedDB()) {
                throw $e;
            }

            $isAvailable = false;
            try {
                $domainRec = self::fetch((int) $domainId, 'favicon,wrFiles', false);
            } catch (core_exception_Db $fallbackException) {
                if (!$fallbackException->isNotInitializedDB()) {
                    throw $fallbackException;
                }

                $domainRec = null;
            }
        }

        return $domainRec ?: new stdClass();
    }


    /**
     * Зарежда редакционната икона само при нужда
     *
     * @param int  $domainId
     * @param bool $isAvailable Дали полето вече съществува в БД
     *
     * @return string|null
     */
    protected static function fetchEditFavicon($domainId, &$isAvailable = null)
    {
        $domainRec = self::fetchInputFavicons($domainId, $isAvailable);

        return $domainRec->editFavicon ?? null;
    }
    
    
    /**
     * Проверка за коректност на входната форма
     */
    public static function on_AfterInputeditForm($mvc, &$form)
    {
        if ($form->isSubmitted()) {
            $form->rec->domain = trim(strtolower($form->rec->domain));
            if (!core_Url::isValiddomainName($form->rec->domain)) {
                $form->setError('domain', 'Невалидно име на домейн');
            }

            // Сравнението на плъгина само с автоматично заредените полета пропуска и изчистване на име.
            if (!empty($form->rec->id)) {
                $old = clone self::fetch($form->rec->id);
                self::completeRevision($mvc, $old);
                $old->navigationPosition = self::getNavigationPosition($old);
                $form->rec->__noChange = true;
                foreach (change_Plugin::getAllowedFields($form, $mvc->changableFields) as $name) {
                    if (($form->rec->{$name} ?? null) != ($old->{$name} ?? null)) {
                        $form->rec->__noChange = false;
                        break;
                    }
                }
            }

            // Без собствено име Google показва името на системата или домейна
            $siteNameField = $form->fields['siteName'] ?? null;
            if (is_object($siteNameField) && ($siteNameField->input ?? null) != 'none' && !$form->gotErrors()) {
                $identity = self::getSiteIdentity($form->rec);
                if (in_array($identity->source, array('appTitle', 'domain'))) {
                    $form->setWarning('siteName', 'Сайтът ще се показва в Google като|* „' . type_Varchar::escape($identity->name) . '“. |Попълнете името, с което клиентите познават сайта.');
                }
            }
        }
    }


    /**
     * Новата езикова версия наследява общото име на домейна
     */
    public static function on_BeforeSave($mvc, &$id, $rec, $fields = null, $mode = null)
    {
        if (!empty($rec->id) || empty($rec->domain) || !property_exists($rec, 'siteName')) {

            return;
        }

        if (trim($rec->siteName ?? '') !== '' || trim($rec->siteAltNames ?? '') !== '') {

            return;
        }

        $sibling = self::fetch(array("#domain = '[#1#]'", $rec->domain));
        if ($sibling) {
            $shared = self::fetchSiteNameFields($sibling->id);
            $rec->siteName = $shared->siteName ?? null;
            $rec->siteAltNames = $shared->siteAltNames ?? null;
        }
    }


    /**
     * Разнася общото име до другите езикови версии на домейна
     *
     * @param core_Mvc     $mvc
     * @param stdClass     $rec
     * @param string|array|null $fields - записаните полета
     */
    protected static function shareSiteName($mvc, $rec, $fields)
    {
        self::$siteNameCache = array();
        $fields = isset($fields) ? arr::make($fields, true) : null;
        $shared = array();
        foreach (array('siteName', 'siteAltNames') as $name) {
            if (property_exists($rec, $name) && (!$fields || isset($fields[$name]))) {
                $shared[$name] = $rec->{$name};
            }
        }

        if (!countR($shared) || empty($rec->domain) || empty($rec->id)) {

            return;
        }

        $query = self::getQuery();
        $query->where(array("#domain = '[#1#]' AND #id != '[#2#]'", $rec->domain, $rec->id));
        while ($sibling = $query->fetch()) {
            $themeFields = self::completeRevision($mvc, $sibling);
            $old = clone $sibling;
            $changed = false;
            foreach ($shared as $name => $value) {
                if ((string) $sibling->{$name} !== (string) $value) $changed = true;
                $sibling->{$name} = $value;
            }
            if (!$changed) continue;

            // Не влизаме повторно в разнасянето и генерирането на статичните файлове.
            $sibling->version = $old->version ?? '0';
            $sibling->subVersion = ($old->subVersion ?? 1) + 1;
            $sibling->changeModifiedOn = dt::now();
            $sibling->changeModifiedBy = core_Users::getCurrent();
            $save = array_merge(array_keys($shared), array('version', 'subVersion', 'changeModifiedOn', 'changeModifiedBy'));
            if ($mvc->save_($sibling, $save)) {
                $logFields = array_merge(arr::make($mvc->changableFields), $themeFields);
                change_Log::create($mvc->className, $logFields, $old, $sibling);
            }
        }
    }


    /**
     * Зарежда името и заглавията във формата и показва какво ще се използва при празни полета
     */
    protected static function prepareSiteNameFields(core_Form $form)
    {
        $rec = $form->rec;
        $isAvailable = true;
        $domainId = $rec->id ?? self::getPublicDomain('id');
        $stored = $domainId ? self::fetchSiteNameFields($domainId, $isAvailable) : new stdClass();
        if (!$isAvailable) {
            $form->setField(implode(',', self::$siteNameFields), 'input=none');

            return;
        }

        if (!empty($rec->id)) {
            foreach (self::$siteNameFields as $name) {
                $form->setDefault($name, $stored->{$name} ?? null);
            }
        }

        // Сивият текст показва какво ще се използва при празно поле
        $withoutName = clone $rec;
        $withoutName->siteName = '';
        $form->setField('siteName', array('placeholder' => self::getSiteIdentity($withoutName)->name));
        $form->setField('seoTitle', array('placeholder' => self::getSiteIdentity($rec)->name));

        // Кои езикови версии засяга общото име
        if (!empty($rec->domain)) {
            $langs = array();
            $query = self::getQuery();
            $query->where(array("#domain = '[#1#]'", $rec->domain));
            $query->show('lang');
            while ($lRec = $query->fetch()) {
                $langs[$lRec->lang] = $lRec->lang;
            }

            if (countR($langs) > 1) {
                $note = ' |Езикови версии|*: ' . type_Varchar::escape(implode(', ', $langs)) . '.';
                foreach (array('siteName', 'siteAltNames') as $name) {
                    $form->setField($name, array('hint' => ($form->getField($name)->hint ?? '') . $note));
                }
            }
        }
    }
    
    
    /**
     * Функция, която се извиква след активирането на документа
     */
    public static function on_AfterActivation($mvc, &$rec)
    {
        $Driver = $mvc->getDriver($rec->id);
        
        $Driver->invoke('AfterActivation', array(&$rec->data, &$rec));
    }
    
    
    /**
     * Функция, която се извиква след активирането на документа
     */
    public static function on_AfterReject($mvc, &$res, &$rec)
    {
        $Driver = $mvc->getDriver($rec->id);
        
        $Driver->invoke('AfterReject', array(&$rec->data, &$rec));
    }
    
    
    /**
     * Функция, която се извиква след активирането на документа
     */
    public static function on_AfterRestore($mvc, &$res, &$rec)
    {
        $Driver = $mvc->getDriver($rec->id);
        
        $Driver->invoke('AfterRestore', array(&$rec->data, &$rec));
    }
    
    
    /**
     * Подготвя формата
     * - Прави списъка с езиците
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $data->form->setField('domain', 'focus');
        self::on_AfterPrepareEmbeddedForm($mvc, $data->form);
        $data->form->setDefault('navigationPosition', self::getNavigationPosition($data->form->rec));
        $langQuery = drdata_Languages::getQuery();
        $langOpt = array();
        while ($lRec = $langQuery->fetch()) {
            $langOpt[$lRec->code] = $lRec->languageName;
        }
        $data->form->setOptions('lang', $langOpt);

        // Полето е изключено от автоматичните SELECT-и и се зарежда отделно.
        $domainId = $data->form->rec->id ?? self::getPublicDomain('id');
        if ($domainId) {
            $editFavicon = self::fetchEditFavicon($domainId, $isAvailable);
            if (!empty($data->form->rec->id)) {
                $data->form->rec->editFavicon = $editFavicon;
            }
            if (!$isAvailable) {
                $data->form->setField('editFavicon', 'input=none');
            }
        }

        self::prepareSiteNameFields($data->form);
    }
    
    
    /** Подрежда настройките след добавянето на полетата от темата. */
    public static function on_AfterPrepareEmbeddedForm($mvc, &$form)
    {
        $fieldOrder = array(
            'domain', 'lang', 'theme', 'siteName', 'siteAltNames', 'homeTitle', 'seoTitle',
            'navigationPosition', 'searchPosition', 'menuPosition', 'colorPalette', 'bannerBgColor',
            'headerColor', 'baseColor', 'activeColor', 'bgColor',
            'buttonEffect', 'productHoverEffect', 'imageRevealEffect', 'productRevealEffect',
            'wImg1', 'wImg2', 'wImg3', 'wImg4', 'wImg5', 'wImg6', 'wImg7', 'wImg8',
            'interframeImage', 'colabImg', 'fadeDelay', 'fadeTransition', 'nImg',
            'title', 'subtitle', 'titleColor', 'innerColor',
            'mandatoryAgreeText', 'seoDescription', 'seoKeywords',
            'sitemap', 'llmsTxt', 'favicon', 'editFavicon', 'wrFiles', 'shared',
        );
        $orderedFields = array();
        foreach ($fieldOrder as $name) {
            if (isset($form->fields[$name])) {
                $orderedFields[$name] = $form->fields[$name];
            }
        }
        $form->fields = $orderedFields + $form->fields;

        // Полетата на избраната тема се добавят след описанието на модела.
        foreach (self::themeFields($mvc, $form) as $name=>$field) {
            $form->setField($name, 'changable=ifInput');
        }

        // Бутоните за файлове не трябва да превъртат формата при отваряне.
        foreach ($form->selectFields() as $name => $field) {
            if ($field->type instanceof fileman_FileType) {
                $form->setFieldTypeParams($name, array('focus' => 'none'));
            }
        }
    }


    /**
     * След подготовка на тулбара на единичен изглед.
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        if (!core_Packs::isInstalled('eshop')) {

            return;
        }

        // Текущите настройки на онлайн магазина за домейна, а ако няма - нови
        $settingRec = eshop_Settings::getSettings('cms_Domains', $data->rec->id);
        if (is_object($settingRec) && !empty($settingRec->id)) {
            if (eshop_Settings::haveRightFor('edit', $settingRec->id)) {
                $data->toolbar->addBtn('Настройки (Е-маг)', array('eshop_Settings', 'edit', $settingRec->id, 'ret_url' => true), 'ef_icon=img/16/edit-icon.png,title=Редактиране на настройките на онлайн магазина');
            }
        } elseif (eshop_Settings::haveRightFor('add')) {
            $data->toolbar->addBtn('Настройки (Е-маг)', array('eshop_Settings', 'add', 'classId' => $mvc->getClassId(), 'objectId' => $data->rec->id, 'ret_url' => true), 'ef_icon=img/16/cart.png,title=Добавяне на настройки на онлайн магазина');
        }
    }


    /**
     * Подготвя текущите настройки на онлайн магазина за показване в домейна
     *
     * @param core_Mvc $mvc
     * @param mixed    $res
     * @param stdClass $data
     */
    public static function on_AfterPrepareSingle($mvc, &$res, $data)
    {
        // При сравнение се показват версиите на полетата, а не днешният преглед на заглавието.
        if (!empty($data->row->FirstSelectedVersion)) {
            $data->row->siteNameInfo = $data->row->siteName ?? '';
            $data->row->siteAltNamesInfo = $data->row->siteAltNames ?? '';
            $data->row->homeTitlePreview = $data->row->homeTitle ?? '';
            $data->row->pageTitlePreview = null;
            $data->row->LastVersion = $data->row->FirstSelectedVersion;
            if (!empty($data->row->LastSelectedVersion)) $data->row->LastVersion .= ' → ' . $data->row->LastSelectedVersion;
        }

        if (!core_Packs::isInstalled('eshop') || empty($data->rec->id)) {

            return;
        }

        $settingRec = eshop_Settings::getSettings('cms_Domains', $data->rec->id);
        if (!is_object($settingRec) || empty($settingRec->id) || !eshop_Settings::haveRightFor('single', $settingRec->id)) {

            return;
        }

        // Бутонът за редакция е в лентата на домейна
        $sData = new stdClass();
        $sData->rec = eshop_Settings::fetch($settingRec->id);
        $sData->noToolbar = true;
        cls::get('eshop_Settings')->prepareSingle($sData);

        // Домейнът е ясен от изгледа - заглавието на настройките се заменя с общ надпис
        unset($sData->row->objectId);
        $data->eshopSettingsData = $sData;
    }


    /**
     * Показва настройките на онлайн магазина под данните на домейна
     *
     * @param core_Mvc $mvc
     * @param core_ET  $tpl
     * @param stdClass $data
     */
    public static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        if (!empty($data->eshopSettingsData)) {
            $state = $data->eshopSettingsData->rec->state ?? null;
            $stateClass = !empty($state) ? "state-{$state}" : '';
            $title = "<h3 style='padding: 5px; color:green;' class='{$stateClass}'><b>" . tr('Настройки (Е-маг)') . '</b></h3>';
            $tpl->append($title, 'DETAILS');
            $tpl->append(cls::get('eshop_Settings')->renderSingle($data->eshopSettingsData), 'DETAILS');
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     *
     * @param core_Mvc $mvc
     * @param string   $requiredRoles
     * @param string   $action
     * @param stdClass $rec
     * @param int      $userId
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'delete') {
            if (isset($rec, $rec->id) && cms_Content::fetch("#domainId = {$rec->id}")) {
                $requiredRoles = 'no_one';
            }
        }
        
        if ($action == 'select') {
            if(isset($rec)) {
                if($rec->state == 'closed'){
                    $requiredRoles = 'no_one';
                } elseif(!keylist::isIn($userId, $rec->shared)) {
                    $requiredRoles = 'ceo,admin';
                }
            }
        }
    }
    
    
    /**
     * Връща заглавието на дадения запис (името на параметъра)
     */
    public static function getRecTitle($rec, $escape = true)
    {
        if (empty($rec->domain) || empty($rec->lang)) {
            $rec = self::fetch($rec->id);
            
            if (empty($rec)) {
                
                return '';
            }
        }
        
        $title = cms_DomainHost::display($rec->domain) . ", {$rec->lang}";
        
        if ($escape) {
            $title = type_Varchar::escape($title);
        }
        
        return $title;
    }
    
    
    /**
     * Връща добавка за домейна в листовия изглед на други модели
     *
     * @param stdClass|null $data - данните на списъка, ако филтърът му е по домейн
     */
    public static function getCurrentDomainInTitle($data = null)
    {
        // Филтърът е за всички домейни - текущият не се показва
        $filter = is_object($data) ? ($data->listFilter ?? null) : null;
        if (is_object($filter) && isset($filter->fields['domainId'])) {
            $filterRec = $filter->rec ?? null;
            if (!is_object($filterRec) || empty($filterRec->domainId)) {

                return '';
            }
        }

        // Без текущ домейн заглавието е без добавка, вместо да се иска избор
        $domain = self::getCurrent('domain', false);
        if (empty($domain)) {

            return '';
        }

        $res = '|* [<span style="color:green">' . cms_DomainHost::display($domain) . '</span>, <span style="color:green">' . self::getCurrent('lang', false) . '</span>]';

        return $res;
    }
    
    
    /**
     * Унищожава кеша след запис
     */
    public static function on_AfterSave(core_Mvc $mvc, &$id, $rec, $fields = null, $mode = null)
    {
        // Инвалидираме сесийния кеш за текущия домейн
        Mode::setPermanent(self::CMS_CURRENT_DOMAIN_REC, null);
        self::shareSiteName($mvc, $rec, $fields);

        if (isset($rec->toRemove) && is_array($rec->toRemove) && countR($rec->toRemove)) {
            foreach($rec->toRemove as $filename) {
                core_Webroot::remove($filename, $id);
            }
        }
        $rec->toRemove = array();
        
        if($rec->domain != 'localhost') {
            Mode::push('BGERP_CURRENT_DOMAIN', $rec->domain);
        }
        
        $fiContent = $mvc->getRobotsFile($rec);
        
        if(!empty($rec->sitemap)) {
            // Регистриране на sitemap.xml
            cms_Content::registerSitemap($rec);
            
            $rec->toRemove[$rec->sitemap] = $rec->sitemap;
        }

        $fiContentToRemove = null;
        
        core_Webroot::register($fiContent, '', 'robots.txt', $id);
        $rec->toRemove['robots.txt'] = 'robots.txt';

        // llms.txt е общ за хоста - пресъздава се отделно от всички негови езикови версии
        cms_Content::requestLlmsTxtUpdate($id);
        
        // Всички останали файлове
        if(!empty($rec->wrFiles)) {
            
            $inst = cls::get('archive_Adapter', array('fileHnd' => $rec->wrFiles));
            
            $entries = $inst->getEntries();
            
            if(is_array($entries) && countR($entries)) {
                foreach($entries as $i => $e) {
                    if(preg_match("/[a-z0-9\\-\\_\\.]+/i", $e->path)) {
                        $fh = $inst->getFile($i);
                        $fiContent = fileman_Files::getContent($fh);
                        core_Webroot::register($fiContent, '', strtolower($e->path), $id);
                        $rec->toRemove[$e->path] = $e->path;
                        if ($e->path == 'favicon.ico') {
                            $fiContentToRemove = $e->path;
                        }
                    }
                }
            }
        }
        
        $fiContent = $iconContent = null;

        // favicon.ico
        if (!empty($rec->favicon)) {
            $iconContent = $fiContent = fileman_Files::getContent($rec->favicon);
            $fName = fileman::fetchByFh($rec->favicon, 'name');
            $fExt = fileman::getExt($fName);
            if ($fExt && $fExt != 'ico' && $fExt != 'png') {
                core_Webroot::register($fiContent, '', 'favicon.' . $fExt, $id);
            }
//            core_Webroot::register($fiContent, '', 'favicon.png', $id);
//            core_Webroot::register($iconContent, '', 'favicon.ico', $id);

        } elseif(!in_array('favicon.ico', $rec->toRemove)) {
            $iconContent = getFileContent('img/favicon.png');
            $fiContent = getFileContent('img/favicon.ico');
        }

        if (core_Webroot::isExists('android-chrome-512x512.png', $id)) {
            $iconContent = core_Webroot::getContents('android-chrome-512x512.png', $id);
        }
        
        if ($iconContent) {
            core_Webroot::register($iconContent, '', 'favicon.png', $id);
        }

        if ($fiContent) {
            core_Webroot::register($fiContent, '', 'favicon.ico', $id);
            if (isset($fiContentToRemove)) {
                $rec->toRemove[$fiContentToRemove] = $fiContentToRemove;
            }
        }

        // Персонална икона за формите за въвеждане. При липса браузърът
        // добавя индикатор върху основната икона на домейна.
        // Записите извън формата я нямат, защото полето не се зарежда автоматично.
        $editFavicon = property_exists($rec, 'editFavicon') ? $rec->editFavicon : self::fetchEditFavicon($id);
        if (!empty($editFavicon)) {
            $editIconContent = fileman_Files::getContent($editFavicon);
            core_Webroot::register($editIconContent, self::EDIT_FAVICON_HEADERS, 'favicon-edit.ico', $id);
            $rec->toRemove['favicon-edit.ico'] = 'favicon-edit.ico';
        }

        if ($iconContent || $fiContent) {
            if (defined('EF_INDEX_PATH')) {
                // Иконата
                $dest = rtrim(EF_INDEX_PATH, '/') . '/favicon.ico';
                if (file_exists($dest)) {
                    @unlink($dest);
                }
            }
        }
        
        if (countR($rec->toRemove)) {
            $mvc->save_($rec, 'toRemove');
        }
        
        if ($rec->domain != 'localhost') {
            Mode::pop('BGERP_CURRENT_DOMAIN');
        }

        // Общият кеш се използва от всички потребителски сесии.
        core_Cache::remove(get_called_class(), "faviconSources|{$id}");
    }


    /**
     * robots.txt включва само публичната карта на сайта.
     */
    private function getRobotsFile($rec)
    {
        $text = $this->getRobotsTxt($rec);
        if (($rec->sitemap ?? '') == self::CMS_PUBLIC_SITEMAP_NAME) {
            $text .= "\nSitemap: " . rtrim(toUrl(array(self::CMS_PUBLIC_SITEMAP_NAME), 'absolute'), '/');
        }

        return $text;
    }


    /**
     * След преместване на сървър езиковите версии допълват общия webroot на хоста.
     */
    public function restoreMissingFiles()
    {
        $query = self::getQuery();
        $query->show('id,domain,lang,state,sitemap,llmsTxt,favicon,editFavicon,wrFiles');
        $query->orderBy('state', 'ASC');
        $query->orderBy('id', 'ASC');
        $hosts = array();
        while ($rec = $query->fetch()) {
            if (!empty($rec->domain)) {
                $hosts[self::getReal($rec->domain ?? '')][] = $rec;
            }
        }

        $html = '';
        foreach ($hosts as $host => $records) {
            $restored = 0;
            $errors = array();
            $headers = array(
                'favicon-edit.ico' => self::EDIT_FAVICON_HEADERS,
                'site.webmanifest' => 'Content-Type: application/manifest+json',
            );
            $depth = countR(Mode::$stack);
            try {
                if ($host != 'localhost') {
                    Mode::push('BGERP_CURRENT_DOMAIN', $host);
                }
                list($files, $llms) = $this->getHostFiles($host, $records, $errors);
                foreach ($files as $name => $source) {
                    try {
                        $restored += (int) core_Webroot::register($source, $headers[$name] ?? '', $name, $host, true);
                    } catch (core_exception_Redirect $e) {
                        throw $e;
                    } catch (Throwable $e) {
                        reportException($e);
                        $errors[] = $name;
                    }
                }
                if ($llms && !isset($files['llms.txt'])) {
                    $restored += (int) cms_Content::registerLlmsTxt($llms, true);
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
                $errors[] = 'webroot';
            } finally {
                while (countR(Mode::$stack) > $depth) {
                    Mode::pop();
                }
            }

            if ($restored) {
                $html .= '<li class="debug-info">Възстановени статични файлове или заглавки за ' . core_Type::escape($host) . ' - ' . $restored . '</li>';
            }
            if ($errors) {
                $html .= '<li class="debug-error">Неуспешно възстановяване за ' . core_Type::escape($host . ' - ' . implode(', ', $errors)) . '</li>';
            }
        }

        return $html;
    }


    /**
     * Качените икони имат предимство пред ZIP, а ZIP пред стандартните файлове.
     */
    private function getHostFiles($host, $records, &$errors)
    {
        $files = $sitemaps = array();
        $archiveFailed = false;
        $robots = reset($records);
        $favicon = $editFavicon = $llms = null;
        foreach ($records as $rec) {
            $favicon ??= ($rec->favicon ?? '') ?: null;
            $editFavicon ??= ($rec->editFavicon ?? '') ?: null;
            if (($rec->llmsTxt ?? '') == 'yes' && ($rec->state ?? '') == 'active') {
                $llms ??= $rec;
            }
            $sitemap = strtolower($rec->sitemap ?? '');
            if ($sitemap !== '' && !preg_match(self::WEBROOT_FILE_PATTERN, $sitemap)) {
                $errors[] = $sitemap;
            } elseif ($sitemap !== '') {
                $sitemaps[$sitemap] ??= fn() => cms_Content::getSitemapXml($rec);
                if ($sitemap == self::CMS_PUBLIC_SITEMAP_NAME) {
                    $robots = $rec;
                }
            }
            if (!empty($rec->wrFiles)) {
                try {
                    $files += self::getArchiveFiles($rec->wrFiles ?? '');
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Throwable $e) {
                    reportException($e);
                    $archiveFailed = true;
                    $errors[] = 'ZIP (' . ($rec->lang ?? '') . ')';
                }
            }
        }

        // Не запълваме с фабрична икона, ако архивът временно е недостъпен.
        if ($favicon) {
            $files['favicon.ico'] = $files['favicon.png'] = static function () use ($favicon) {
                static $contents;

                return $contents ??= fileman_Files::getContent($favicon);
            };
            $ext = fileman_Files::getExt(fileman_Files::fetchByFh($favicon, 'name') ?: '');
            if ($ext) {
                $files['favicon.' . $ext] = $files['favicon.ico'];
            }
        } elseif (!isset($files['favicon.ico']) && !$archiveFailed) {
            $files['favicon.ico'] = fn() => getFileContent('img/favicon.ico');
            $files['favicon.png'] ??= fn() => getFileContent('img/favicon.png');
        }
        if ($editFavicon) {
            $files['favicon-edit.ico'] = fn() => fileman_Files::getContent($editFavicon);
        }

        $files += $sitemaps;
        $files['robots.txt'] ??= fn() => $this->getRobotsFile($robots);
        $android = 'android-chrome-512x512.png';
        if (isset($files[$android]) || core_Webroot::isExists($android, $host)) {
            // Използваме действителния файл след възстановяването му от архива.
            unset($files['favicon.png']);
            $files['favicon.png'] = function () use ($android, $host) {
                expect(core_Webroot::isExists($android, $host));

                return core_Webroot::getContents($android, $host);
            };
        }

        return array($files, $llms);
    }


    /**
     * Четем само липсващите файлове от корена на ZIP, без повторно качване във fileman.
     */
    private static function getArchiveFiles($fh)
    {
        $path = fileman_Files::fetchByFh($fh, 'path');
        expect($path && is_readable($path), 'Липсва архив със статични файлове');
        $archive = cls::get('archive_Adapter', array('path' => $path));
        $maxSize = (int) archive_Setup::get('MAX_LEN');
        $files = array();
        foreach ($archive->getEntries() as $entry) {
            $name = strtolower($entry->getPath() ?? '');
            $size = (int) $entry->getSize();
            if (!preg_match(self::WEBROOT_FILE_PATTERN, $name) || $entry->isDirectory() || $size <= 0) {
                continue;
            }
            $files[$name] = function () use ($entry, $size, $maxSize) {
                expect(!$maxSize || $size < $maxSize);
                $data = $entry->getContent();
                expect(is_string($data) && strlen($data) === $size);

                return $data;
            };
        }

        return $files;
    }
    
    
    /**
     * Замества хост
     */
    public static function getReal($domain)
    {
        if($domain == 'localhost') {
            $serverName = $_SERVER['SERVER_NAME'] ?? '';
            $host = strtolower($serverName);
            
            if(self::fetch(array("#domain = '[#1#]'", $host))) {
                
                if(defined('BGERP_ABSOLUTE_HTTP_HOST')) {
                    $host = parse_url(BGERP_ABSOLUTE_HTTP_HOST, PHP_URL_HOST);
                } else {
                    $host = '';
                }
            }
            
            if($host && !preg_match("/^[0-9\\.]+$/", $host)) {
                $domain = $host;
            }
        }
        
        return $domain;
    }
    
    
    /**
     * Генерира съдържанието за robots.txt
     */
    public function getRobotsTxt_($rec)
    {
        $res = "\nUser-agent: *";
        $res .= "\nAllow: /";
        
        return trim($res);
    }
    
    
    /**
     * Поне един домейн
     */
    public function on_AfterSetupMVC()
    {
        if (!self::count()) {
            core_Classes::add('cms_DefaultTheme');
            $rec = (object) array('domain' => 'localhost', 'theme' => core_Classes::getId('cms_DefaultTheme'), 'lang' => 'bg');
            self::save($rec);
        }
    }
    
    
    /**
     * Връща подписа в заглавията на текущия домейн
     */
    public static function getSeoTitle()
    {
        return type_Varchar::escape(self::getSiteIdentity()->suffix);
    }


    /**
     * Името на сайта и подписът в заглавията - едни и същи за HTML, JSON-LD, Open Graph и llms.txt
     *
     * @param stdClass|int|null $domainRec - по подразбиране текущият публичен домейн
     *
     * @return stdClass name, altNames, homeTitle, suffix и source - откъде е взето името
     */
    public static function getSiteIdentity($domainRec = null)
    {
        $rec = isset($domainRec) ? self::fetchRec($domainRec) : self::getPublicDomain();
        $rec = is_object($rec) ? clone $rec : new stdClass();
        if (!empty($rec->id) && !property_exists($rec, 'siteName')) {
            $stored = self::fetchSiteNameFields($rec->id);
            foreach (self::$siteNameFields as $name) {
                $rec->{$name} = $stored->{$name} ?? null;
            }
        }

        // Старото SEO заглавие остава име, докато не се попълни „Име на сайта“
        $candidates = array(
            'siteName' => fn() => $rec->siteName ?? null,
            'seoTitle' => fn() => $rec->seoTitle ?? null,
            'appTitle' => fn() => core_Setup::get('EF_APP_TITLE', true),
            'domain' => fn() => preg_replace('/^www\./i', '', self::getReal($rec->domain ?? '')),
        );
        $res = (object) array('name' => '', 'source' => null);
        foreach ($candidates as $source => $getName) {
            $name = cms_Content::getCleanText($getName());
            if ($name !== null) {
                $res->name = $name;
                $res->source = $source;
                break;
            }
        }

        $res->suffix = cms_Content::getCleanText($rec->seoTitle ?? null) ?? $res->name;
        $res->homeTitle = cms_Content::getCleanText($rec->homeTitle ?? null) ?? '';

        $altNames = array();
        foreach (preg_split('/\R/u', (string) ($rec->siteAltNames ?? '')) as $name) {
            $name = cms_Content::getCleanText($name);
            if ($name !== null && mb_strtolower($name) !== mb_strtolower($res->name)) {
                $altNames[mb_strtolower($name)] = $name;
            }
        }
        $res->altNames = array_values($altNames);

        return $res;
    }


    /**
     * Сглобява заглавието на публична страница - тема и подпис на сайта
     *
     * @param string|null       $topic      - чист текст; частите, слепени с » или «, се разделят
     * @param bool              $isHomePage - началната страница взема заглавието от домейна
     * @param stdClass|int|null $domainRec  - по подразбиране текущият публичен домейн
     *
     * @return string чист текст
     */
    public static function getPageTitle($topic, $isHomePage = false, $domainRec = null)
    {
        $identity = self::getSiteIdentity($domainRec);
        if ($isHomePage && $identity->homeTitle !== '') {
            $topic = $identity->homeTitle;
        }

        $parts = array();
        foreach (preg_split('/[»«]/u', (string) $topic) as $part) {
            $part = cms_Content::getCleanText($part);
            if ($part !== null) {
                $parts[mb_strtolower($part)] = $part;
            }
        }
        $topic = implode(self::TITLE_SEPARATOR, $parts);

        if ($topic === '') {

            return $identity->suffix;
        }

        // Тема, в която вече има името или подписа, не се повтаря
        foreach (array($identity->suffix, $identity->name) as $phrase) {
            if ($phrase !== '' && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($phrase, '/') . '(?![\p{L}\p{N}])/iu', $topic)) {

                return $topic;
            }
        }

        return ($identity->suffix !== '') ? $topic . self::TITLE_SEPARATOR . $identity->suffix : $topic;
    }



    /**
     * Зарежда полетата с името на сайта, които не влизат в автоматичните заявки
     *
     * @param int  $domainId
     * @param bool $isAvailable Дали полетата вече съществуват в БД
     *
     * @return stdClass
     */
    protected static function fetchSiteNameFields($domainId, &$isAvailable = null)
    {
        $domainId = (int) $domainId;
        if (!array_key_exists($domainId, self::$siteNameCache)) {
            try {
                $rec = self::fetch($domainId, implode(',', self::$siteNameFields), false);
                self::$siteNameCache[$domainId] = $rec ?: new stdClass();
            } catch (core_exception_Db $e) {
                if (!$e->isNotInitializedDB()) {
                    throw $e;
                }

                self::$siteNameCache[$domainId] = null;
            }
        }

        $isAvailable = (self::$siteNameCache[$domainId] !== null);

        return clone (self::$siteNameCache[$domainId] ?? new stdClass());
    }


    /**
     * Показва в единичния изглед как ще изглеждат името и заглавията
     */
    protected static function prepareSiteNameRows($row, $rec)
    {
        $identity = self::getSiteIdentity($rec);
        $notes = array(
            'seoTitle' => 'от „Подпис в заглавията“',
            'appTitle' => 'името на системата – попълнете „Име на сайта“',
            'domain' => 'домейнът – попълнете „Име на сайта“',
        );
        $row->siteNameInfo = type_Varchar::escape($identity->name);
        if (isset($notes[$identity->source])) {
            $class = ($identity->source == 'seoTitle') ? '' : " class='red'";
            $row->siteNameInfo .= " <span{$class}>(" . tr($notes[$identity->source]) . ')</span>';
        }

        if (countR($identity->altNames)) {
            $row->siteAltNamesInfo = type_Varchar::escape(implode(', ', $identity->altNames));
        }

        $homeMenu = cms_Content::getHomeMenuRec($rec->id ?? null);
        $row->homeTitlePreview = type_Varchar::escape(self::getPageTitle($homeMenu->menu ?? '', true, $rec));
        $row->pageTitlePreview = type_Varchar::escape(self::getPageTitle(tr('Тема на страницата'), false, $rec));
    }
    
    
    /**
     * Поле за домейн в лист филтър: текущият по подразбиране, празно за всички
     */
    public static function inputListFilterField(core_Form $form, $defaultDomainId = null)
    {
        $domains = self::getDomainOptions(false, core_Users::getCurrent());
        $form->FLD('domainId', 'key(mvc=cms_Domains,select=titleExt)', 'caption=Домейн,silent,autoFilter,forceField');
        
        // Полето може да идва от модела, затова изрично се разрешава празно
        $form->setField('domainId', 'mandatory=,placeholderType=all');
        $form->setFieldTypeParams('domainId', array('allowEmpty' => 'allowEmpty'));
        if (countR($domains) == 1) {
            $form->setField('domainId', 'input=hidden');
        } else {
            $form->setOptions('domainId', $domains);
        }
        $form->input('domainId', 'silent');
        
        // Празно изпратено поле означава всички домейни
        if (Request::get('domainId') === null) {
            $form->rec->domainId = $defaultDomainId ?? self::getCurrent('id', false);
        } elseif (!empty($form->rec->domainId)) {
            
            // Избраният във филтъра домейн става тихо текущ
            self::selectCurrent($form->rec->domainId, true);
        }
        
        return !empty($form->rec->domainId) ? $form->rec->domainId : null;
    }
    
    
    /**
     * Опции от наличните домейни
     * 
     * @param boolean $uniqDomains - уникални домейни
     * @param int|null $cu         - текущ потребител, ако има
     * 
     * @return array $options      - намерените домейни
     */
    public static function getDomainOptions($uniqDomains = false, $cu = null)
    {
        $cacheKey = 'getDomainOptions|' . $uniqDomains . '|' . $cu;
        if (!$uniqDomains) $cacheKey .= '|' . cms_DomainHost::display('localhost');
        $cacheType = get_called_class();

        $optArr = core_Cache::get($cacheType, $cacheKey, 1440, array('cms_Domains'));
        if ($optArr !== false) return $optArr;

        $options = $domains = array();
        $query = self::getQuery();
        while ($rec = $query->fetch()) {
            if(isset($cu)){
                if(!self::haveRightFor('select', $rec, $cu)) continue;
            }
            
            if($uniqDomains) {
                if (isset($domains[$rec->domain])) continue;
                
                $domains[$rec->domain] = true;
                $options[$rec->id] = $rec->domain;
            } else {
                $options[$rec->id] = cms_DomainHost::display($rec->domain) . " ({$rec->lang})";
            }
        }

        core_Cache::set($cacheType, $cacheKey, $options, 1440, array('cms_Domains'));

        return $options;
    }
    
    
    /** Общата позиция на навигацията; старите настройки на магазина са резервен източник. */
    public static function getNavigationPosition($domainRec = null)
    {
        $domainRec = $domainRec ?? self::getPublicDomain();
        $position = $domainRec->navigationPosition ?? null;
        if (!$position && !empty($domainRec->id) && core_Packs::isInstalled('eshop')) {
            $settings = self::getSettings($domainRec->id);
            $position = $settings->navigationPosition ?? null;
        }

        return in_array($position, array('left', 'right', 'top', 'dropdown', 'none')) ? $position : 'left';
    }


    /**
     * Какви са настройките на домейна
     *
     * @param int           $domainId
     * @param datetime|NULL $date     - към коя дата
     *
     * @return array
     */
    public static function getSettings($domainId = null, $date = null)
    {
        if (!core_Packs::isInstalled('eshop')) {
            
            return array();
        }

        if(!isset($domainId)) {
            $publicDomain = self::getPublicDomain();
            if(is_object($publicDomain)){
                $domainId = $publicDomain->id;
            }
        }
        expect($domainId, 'Няма домейн');

        return eshop_Settings::getSettings('cms_Domains', $domainId, $date);
    }
    
    
    /**
     * Добавя задължителенно поле за съгласяване с въведените условия
     *
     * @param core_FieldSet $form
     * @param int|NULL $domainId
     * @return void
     */
    public static function addMandatoryText2Form(core_FieldSet &$form, $domainId = NULL)
    {
        $domainId = ($domainId) ? $domainId : cms_Domains::getPublicDomain()->id;
        $mandatoryAgreeText = self::fetchField($domainId, 'mandatoryAgreeText');
        
        if(empty($mandatoryAgreeText)) {
            
            return;
        }
        
        $form->FLD('mandatoryAgreeText', cls::get('type_Check', array('params' => array('label' => "|*" . $mandatoryAgreeText, 'displayAsRichtext' => true, 'errorIfNotChecked' => 'За да продължите, трябва да сте съгласни с общите условия'))), 'mandatory,displayInBottom,noCaption');
    }
    
    
    /**
     * Връща абсолютното урл към домейна
     * 
     * @param int $id           - ид на домейна
     * @param string|null $name - името на домейна
     * @return string $url      - урл-то към домейна
     */
    public static function getAbsoluteUrl($id, &$name = null)
    {
        $s = empty($_SERVER['HTTPS']) ? '' : (($_SERVER['HTTPS'] == 'on') ? 's' : '');
        $serverProtocol = $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1';
        $slashPos = strpos($serverProtocol, '/');
        $protocol = strtolower(($slashPos !== false) ? substr($serverProtocol, 0, $slashPos) : 'http') . $s;
        
        $name = cms_Domains::fetchField($id, 'domain');
        if($name == 'localhost'){
            $name = defined('BGERP_ABSOLUTE_HTTP_HOST') ? BGERP_ABSOLUTE_HTTP_HOST : ($_SERVER['HTTP_HOST'] ?? '');
        }
        
        $url = "{$protocol}://{$name}";
        
        return $url;
    }
}
