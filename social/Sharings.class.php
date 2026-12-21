<?php 

/**
 * Споделяне в социалните мрежи
 *
 *
 * @category  bgerp
 * @package   social
 *
 * @author    Gabriela Petrova <gab4eto@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class social_Sharings extends core_Master
{
    /**
     * Заглавие
     */
    public $title = 'Бутони за споделяне в социални мрежи';
    
    
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Споделяне';
    
    
    /**
     * Разглеждане на листов изглед
     */
    public $canSingle = 'no_one';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'social_Wrapper, plg_Created, plg_State2, plg_RowTools2';
    
    
    /**
     * Полета за листовия изглед
     */
    public $listFields = 'name,url,icon,sharedCnt,state,order';
    
    
    /**
     * Кой има право да чете?
     */
    public $canRead = 'cms, social, admin, ceo';
    
    
    /**
     * Кой може да пише?
     */
    public $canWrite = 'cms, social, admin, ceo';
    
    
    public $canChangestate = 'cms, social, admin, ceo';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('name', 'varchar(32)', 'caption=Услуга,mandatory');
        $this->FLD('url', 'varchar(128)', 'caption=URL, hint=URL за споделяне,mandatory');
        $this->FLD('icon', 'fileman_FileType(bucket=social)', 'caption=Икона');
        $this->FLD('sharedCnt', 'int', 'caption=Споделяния, input=none,notNull');
        $this->FLD('order', 'int(3)', 'caption=Подредба');
        
        // Уникално име на бутона
        $this->setDbUnique('name');
    }
    
    
    /**
     * Създаване на бутони за споделяне
     */
    public static function getButtons()
    {
        
        // Правим заявка към базата
        $query = static::getQuery();
        $query->orderBy('#order');
        $socialNetworks = $query->fetchAll("#state = 'active'");
        
        if (!countR($socialNetworks)) {
            return;
        }
        
        // Споделя се каноничният адрес - същият като в canonical и og:url
        $cntUrl = cms_Content::getPageUrl();

        // По-старите споделяния са преброени по краткия адрес на страницата
        $cnts = self::getSharedCnts(array($cntUrl, toUrl(cms_Content::getShortUrl(), 'absolute')));

        // Подготвяме кодирани параметри
        $selfUrl     = substr(rawurlencode($cntUrl), 4);
        $selfTitle   = rawurlencode(html_entity_decode(Mode::get('SOC_TITLE') ?? ''));
        $selfSummary = rawurlencode(str::truncate(html_entity_decode(Mode::get('SOC_SUMMARY') ?? ''), 200));
        
        $tpl = new ET('');
        
        foreach ($socialNetworks as $socialNetwork) {
            
            // Икона
            if ($socialNetwork->icon) {
                $imgInst = new thumb_Img(array(
                    $socialNetwork->icon,
                    16, 16,
                    'fileman',
                    'isAbsolute' => true,
                    'mode' => 'small-no-change',
                    'verbalName' => $socialNetwork->name ?? ''
                ));
                $icon = $imgInst->getUrl('forced');
            } else {
                $name = self::getServiceNameByUrl($socialNetwork->url);
                $icon = sbf("cms/img/16/{$name}.png", '');
            }
            
            $img = ht::createElement('img', [
                'src' => $icon,
                'alt' => $socialNetwork->name
            ]);
            
            // Генерираме истинския абсолютен URL (ВАЖНО!)
            $url = toUrl([
                'social_Sharings',
                'Redirect',
                $socialNetwork->id,
                'socUrl'     => $selfUrl,
                'socTitle'   => $selfTitle,
                'socSummary' => $selfSummary
            ], 'absolute');
            
            $socCntP = $cnts[$socialNetwork->id] ?? 0;
            $linkContent = cms_ProtoTheme::getCurrent()->getSharingLinkContent($img, $socCntP);
            
            // ✔ ЛИНК БЕЗ onclick и javascript:void(0)
            $link = ht::createLink(
                $linkContent,
                $url,
                null,
                [
                    'class'  => 'soc-sharing',
                    'title'  => 'Споделете в|* ' . $socialNetwork->name,
                    'rel'    => 'external nofollow noopener noreferrer',
                    'target' => '_blank'
                ]
                );
            
            $tpl->append($link);
        }
        
        return "<div class='soc-sharing-holder noSelect'>" . $tpl->getContent() . "</div>";
    }
    
    
    /**
     * Функция за споделяне
     */
    public function act_Redirect()
    {
        $id = core_Request::get('id', 'int');
        
        // Намираме нейния запис
        expect($rec = self::fetch($id));
        
        // URL към обекта който ще споделяме
        expect($url = Request::get('socUrl'));
        $url = 'http' . $url;
        $urlDecoded = urldecode($url);
        
        // Очакваме в началото на url-то за споделяне да има валиден протокол
        expect(strpos($urlDecoded, 'http://') === 0 || strpos($urlDecoded, 'https://') === 0, $urlDecoded, $rec);
        
        // Заглавието на обекта
        $title = Request::get('socTitle');
        
        // Описание на обекта
        $summary = Request::get('socSummary');
        
        // Стойностите може да пристигнат декодирани (напр. от ботове) - нов ред в Location чупи пренасочването
        $url = rawurlencode(rawurldecode($url));
        $title = rawurlencode(rawurldecode($title ?? ''));
        $summary = rawurlencode(rawurldecode($summary ?? ''));
        
        // Заместваме данните в URL за редиректване
        $redUrl = str_replace('[#URL#]', $url, $rec->url);
        $redUrl = str_replace('[#TITLE#]', $title, $redUrl);
        $redUrl = str_replace('[#SUMMARY#]', $summary, $redUrl);
        
        // Записваме в историята, че сме направели споделяне
        if (core_Packs::fetch("#name = 'vislog'") &&
            vislog_History::add('Споделяне в ' . $rec->name . ' на ' . $urlDecoded)) {
            if (!Mode::is('javascript', 'no') && !log_Browsers::detectBot()) {
                
                // Увеличаване на брояча на споделянията
                $rec->sharedCnt++;
                self::save($rec, 'sharedCnt');
                
                // Увеличаваме брояча на споделянията за конкретната страница
                social_SharingCnts::addHit($rec->id, $urlDecoded);
            }
        }
        
        // Връщаме URL-то
        return new Redirect($redUrl);
    }
    
    
    /**
     * Функцията сравнява подаденото URL с масив
     * от начално заредените URL в пакета
     * и връща като резултат името на услугата
     *
     */
    public static function getServiceNameByUrl($url)
    {
        // Масив от домейни => имена на услуги
        // заредени при началното инициализиране
        $services = array('plus.google.com' => 'google-plus',
            'svejo.net' => 'svejo',
            'twitter.com' => 'twitter',
            'digg.com' => 'digg',
            'facebook.com' => 'facebook',
            'instagram.com' => 'instagram',
            'stumbleupon.com' => 'stumbleupon',
            'delicious.com' => 'delicious',
            'google.com' => 'google-buzz',
            'linkedin.com' => 'linkedin',
            'slashdot.org' => 'slashdot',
            'technorati.com' => 'technorati',
            'posterous.com' => 'posterous',
            'tumblr.com' => 'tumblr',
            'reddit.com' => 'reddit',
            'google.com/bookmarks' => 'google-bookmarks',
            'newsvine.com' => 'newsvine',
            'ping.fm' => 'pingfm',
            'evernote.com' => 'evernote',
            'youtube.com' => 'youtube',
            'friendfeed.com' => 'friendfeed');
        
        foreach ($services as $servic => $nameServic) {
            // Проверява URL-to за първия срещнат домейн
            if (strpos($url, $servic)) {
                // и връща името на услугата
                return $nameServic;
            }
        }
    }
    
    
    /**
     * Преди запис
     */
    public static function on_BeforeSave($mvc, $res, $rec)
    {
        if (empty($rec->csv_order)) {
            static $i;
            
            if (!$i) {
                $i = 1;
            } else {
                $i = $i + 1;
            }
            
            $rec->order = $i;
        }
    }
    
    
    /**
     * Извиква се след SetUp-а на таблицата за модела
     */
    public static function on_AfterSetupMvc($mvc, &$res)
    {
        // Подготвяме пътя до файла с данните
        $file = 'social/data/Sharings.csv';
        
        // Кои колонки ще вкарваме
        $fields = array(
            0 => 'name',
            1 => 'url',
            2 => 'icon',
            3 => 'sharedCnt',
            4 => 'state',
            5 => 'csv_order',
        );
        
        // Импортираме данните от CSV файла.
        // Ако той не е променян - няма да се импортират повторно
        $cntObj = csv_Lib::importOnce($mvc, $file, $fields, null, null);
        
        // Записваме в лога вербалното представяне на резултата от импортирането
        $res .= $cntObj->html;
    }
    
    
    /**
     * Пренасочва URL за връщане след запис към лист изгледа
     */
    public function on_AfterPrepareRetUrl($mvc, $res, $data)
    {
        // Ако е субмитната формата
        if ($data->form && $data->form->isSubmitted()) {
            
            // Променяма да сочи към single'a
            $data->retUrl = toUrl(array($mvc, 'list'));
        }
    }
    
    
    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     */
    public static function on_AfterInputEditForm($mvc, &$form)
    {
        if ($form->isSubmitted()) {
            if (empty($form->rec->name)) {
                
                // Сетваме грешката
                $form->setError('name', 'Непопълнено име на социалната мрежа');
            }
            
            if (empty($form->rec->url)) {
                
                // Сетваме грешката
                $form->setError('url', 'Непопълнено URL за споделяне');
            }
        }
    }
    
    
    /**
     * Филтър на on_AfterPrepareListFilter()
     * Малко манипулации след подготвянето на формата за филтриране
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    public static function on_AfterPrepareListFilter($mvc, $data)
    {
        $data->query->orderBy('#order');
    }
    
    
    /**
     * Броят споделяния по мрежи на страница, позната с някой от посочените адреси
     *
     * @param array $urls
     *
     * @return array networkId => брой
     */
    protected static function getSharedCnts($urls)
    {
        $pages = array();
        foreach ($urls as $url) {
            $pages[self::getCanonicUrlPage($url)] = true;
        }

        $cnts = array();
        $query = social_SharingCnts::getQuery();
        foreach (array_keys($pages) as $page) {
            $query->orWhere(array("LOWER(#url) LIKE '%[#1#]' OR LOWER(#url) LIKE '%[#1#]/' OR LOWER(#url) LIKE '%[#1#]?%' OR LOWER(#url) LIKE '%[#1#]/?%'", $page));
        }

        // Пред адреса може да има друг хост - остават само записите на същата страница
        while ($rec = $query->fetch()) {
            if (isset($pages[self::getCanonicUrlPage($rec->url)])) {
                $cnts[$rec->networkId] = ($cnts[$rec->networkId] ?? 0) + $rec->cnt;
            }
        }

        return $cnts;
    }


    /**
     * Страницата от адреса - без схемата, www, параметрите и последната наклонена черта
     *
     * @param string $url
     *
     * @return string
     */
    protected static function getCanonicUrlPage($url)
    {
        $page = preg_replace('/\?.*$/', '', self::getCanonicUrlPart(urldecode((string) $url)));

        return rtrim($page, '/');
    }


    /**
     * Връща канонична част от URL-to
     */
    public static function getCanonicUrlPart($url)
    {
        $url = strtolower(trim($url));
        $url = str_replace('://www.', '://', $url);
        $url = str_replace('http://', '', $url);
        $url = str_replace('https://', '', $url);
        
        return $url;
    }
}
