<?php


/**
 * Клас 'core_page_InternalV2' - Вътрешна страница с нов лейаут
 *
 * Постоянен сгъваем ляв панел (лого, навигация, отметки), тънка горна лента
 * (меню, търсене, известия, потребител) и съдържание в карта върху светъл фон.
 * Стилът е css/modern-v2.css, поведението - js/modernV2.js (помощните функции
 * за навигацията и търсенето са от js/modernTheme.js). Менюто и отметките се
 * рендират от core_page_InternalModern и bgerp_Bookmark.
 *
 * Избира се от настройката "Вътрешен изглед -> Тема" (CORE_INTERNAL_THEME).
 *
 * @category  bgerp
 * @package   page
 *
 * @author    Experta EOOD
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Вътрешна страница v2
 */
class core_page_InternalV2 extends core_page_InternalModern
{
    public $interfaces = 'core_page_WrapperIntf';
    
    
    /**
     * Цвят на темата по подразбиране, когато домейнът няма зададен цвят
     */
    protected $defaultThemeColor = '#2a6db0';
    
    
    /**
     * CSS клас(ове), които се добавят към body
     */
    protected $bodyClass = 'modern-theme modern-v2';
    
    
    /**
     * Добавя CSS файловете на темата
     */
    protected function pushThemeStyles()
    {
        $this->push('css/modern-v2.css', 'CSS');
        
        // Плоски SVG иконки вместо най-ползваните PNG (генериран файл, виж _docs/theme-v2/gen_icons.py)
        $this->push('css/modern-v2-icons.css', 'CSS');
    }
    
    
    /**
     * Връща инлайн стиловете, които зависят от цвета на темата
     *
     * Цветът на домейна е акцент: линия над горната лента, маркер пред логото,
     * избрани елементи и основния бутон. При светъл цвят запълнените елементи
     * ползват затъмнен вариант, за да остане белият текст четлив.
     *
     * @param string $themeColor
     *
     * @return string
     */
    protected function getThemeStyles($themeColor)
    {
        $isLight = phpcolor_Adapter::checkColor($themeColor);
        
        $strong = $isLight ? '#' . phpcolor_Adapter::changeColor($themeColor, 'darken', 35) : $themeColor;
        $dark = '#' . phpcolor_Adapter::changeColor($strong, 'darken', 12);
        
        $css = "\n :root {" .
            " --theme-color: {$themeColor};" .
            " --ui-accent: {$themeColor};" .
            " --ui-accent-strong: {$strong};" .
            " --ui-accent-dark: {$dark};" .
            " }";
        
        return $css;
    }
    
    
    /**
     * Подготовка на шаблона за вътрешна страница
     */
    public function prepare()
    {
        bgerp_Notifications::subscribeCounter($this);
        
        // Стилове за темата
        $this->pushThemeStyles();
        
        // Добавяне на стил само за дефоултния андроидски браузър
        $browserInfo = (string) Mode::get('getUserAgent');
        if (strPos($browserInfo, 'Mozilla/5.0') !== false && strPos($browserInfo, 'Android') !== false &&
        strPos($browserInfo, 'AppleWebKit') !== false && strPos($browserInfo, 'Chrome') === false) {
            $this->append("\n select {padding-left: 0.2em !important;}", 'STYLES');
        }
        
        // JS: помощните функции от старата тема + поведението на новия лейаут
        $this->push('js/modernTheme.js', 'JS');
        $this->push('js/modernV2.js', 'JS');
        
        // Хедъри за контрол на кеша
        $this->push('Cache-Control: private, max-age=0', 'HTTP_HEADER');
        $this->push('Expires: Sun, 19 Nov 1978 05:00:00 GMT', 'HTTP_HEADER');
        
        // Добавяме допълнителните хедъри
        $aHeadersArr = core_App::getAdditionalHeadersArr();
        foreach ($aHeadersArr as $hStr) {
            $this->push($hStr, 'HTTP_HEADER');
        }
        
        // Мета данни
        $this->prepend("\n<meta name=\"robots\" content=\"noindex,nofollow\">", 'HEAD');
        $this->prepend("\n<meta name=\"format-detection\" content=\"telephone=no\">", 'HEAD');
        $this->prepend("\n<meta name=\"google\" content=\"notranslate\">", 'HEAD');
        
        // Цвят на темата и зависещите от него стилове
        $themeColor = $this->getThemeColor();
        $this->appendOnce("\n<meta  name=\"theme-color\" content=\"{$themeColor}\">", 'HEAD');
        $this->append($this->getThemeStyles($themeColor), 'STYLES');
        
        // Титла на страницата и клас на body
        $conf = core_Packs::getConfig('core');
        $this->prepend($conf->EF_APP_TITLE, 'PAGE_TITLE');
        $this->prepend(' ' . $this->bodyClass, 'BODY_CLASS_NAME');
        
        // Забраняваме мащабирането
        if (Mode::is('screenMode', 'narrow')) {
            $this->append('disableScale();', 'SCRIPTS');
        }
        
        // Вкарваме съдържанието
        $this->replace(static::getTemplate(), 'PAGE_CONTENT');
        
        jquery_Jquery::run($this, 'v2Init();');
        jquery_Jquery::run($this, 'scrollToHash();');
        
        if (Mode::is('screenMode', 'narrow')) {
            jquery_Jquery::run($this, 'checkForElementWidthChange();');
            jquery_Jquery::run($this, 'sumOfChildrenWidth();');
        }
        
        // Броят на неразгледаните известия - в горната лента
        $openNotifications = bgerp_Notifications::getOpenCnt();
        $url = toUrl(array('bgerp_Portal', 'Show', '#' => 'notificationsPortal'));
        
        $attr = array('id' => 'nCntLink', 'title' => 'Неразгледани известия', 'onClick' => 'openCurrentTab();');
        
        if ($openNotifications > 0) {
            $attr['class'] = 'haveNtf';
            $this->append("({$openNotifications}) ", 'PAGE_TITLE');
        } else {
            $attr['class'] = 'noNtf';
        }
        $nLink = ht::createLink("{$openNotifications}", $url, null, $attr);
        // Един линк: камбанката е фон на линка с броя (#nCntLink), който efae обновява
        $this->replace($nLink, 'NOTIFICATIONS_CNT');
        
        // Панел за разговор с Аида (отваря се от потребителското меню)
        $this->prepareAidaPanel();
    }
    
    
    /**
     * Добавя линк "Аида" в потребителското меню и страничен панел с чата,
     * ако пакетът ai е инсталиран и потребителят има право на разговори
     */
    protected function prepareAidaPanel()
    {
        if (!core_Packs::isInstalled('ai') || !cls::load('ai_Dialogs', true) || !cls::load('ai_Setup', true)) {
            
            return;
        }
        
        if (!ai_Setup::canUseAi() || !ai_Dialogs::haveRightFor('ask')) {
            
            return;
        }
        
        // Панелът отваря нов разговор; списъкът с разговорите се отваря в цял прозорец
        $url = toUrl(array('ai_Dialogs', 'ask'));
        $listUrl = toUrl(array('ai_Dialogs', 'default'));
        
        $link = ht::createLink(tr('Аида'), '#', null, array('class' => 'v2-aida-toggle', 'ef_icon' => 'img/16/chat.png', 'title' => 'Разговор с Аида в страничен панел'));
        $this->replace($link, 'AIDA_LINK');
        
        $title = tr('Аида');
        $newTitle = tr('Нов разговор');
        $openTitle = tr('Всички разговори в цял прозорец');
        $closeTitle = tr('Затваряне');
        $urlEsc = ht::escapeAttr($url);
        $listUrlEsc = ht::escapeAttr($listUrl);
        
        $panel = "<aside id='v2-aida' class='v2-aida'>
                    <div class='v2-aida-head'>
                        <span class='v2-aida-title'>{$title}</span>
                        <a class='v2-icon-btn v2-aida-new' title='{$newTitle}'>&#x2b;</a>
                        <a class='v2-icon-btn v2-aida-full' href='{$listUrlEsc}' target='_blank' title='{$openTitle}'>&#x2197;</a>
                        <a class='v2-icon-btn v2-aida-close' title='{$closeTitle}'>&#x2715;</a>
                    </div>
                    <iframe name='v2AidaFrame' class='v2-aida-frame' data-src='{$urlEsc}' title='{$title}'></iframe>
                </aside>";
        $this->replace($panel, 'AIDA_PANEL');
    }
    
    
    /**
     * Връща шаблона за страницата
     *
     * Запазени са #main-container, #nav-panel, #framecontentTop и класовете на
     * менюто/отметките, които ползват modernTheme.js и efCommon.js.
     */
    public static function getTemplate()
    {
        debug::log('StartTemplate');
        
        $data = new stdClass();
        $data->avatar = avatar_Plugin::getImg(core_Users::getCurrent(), null, 32);
        
        $key = 'intrnalV2Tpl-' . filemtime(__FILE__);
        
        if (($tpl = core_Cache::get($key, 'page')) === false) {
            $menuImg = ht::createElement('img', array('src' => sbf('img/menu.png', ''), 'class' => 'menuIcon', 'alt' => 'menu'));
            $searchImg = ht::createElement('img', array('src' => sbf('img/32/search.png', ''), 'alt' => 'search', 'width' => '18', 'height' => '18'));
            
            $menuTitle = tr('Меню');
            $searchTitle = tr('Търсене');
            $recentTitle = tr('Последни търсения');
            
            $sidebar = "<aside id='nav-panel' class='v2-sidebar'>
                            <div class='v2-brand'>
                                <div class='logoText'>[#PORTAL#]</div>
                                <a class='v2-sidebar-toggle v2-icon-btn v2-sidebar-close' title='{$menuTitle}'>" . $menuImg . "</a>
                            </div>
                            <nav class='v2-nav'>[#core_page_InternalModern::renderMenu#]</nav>
                            <div class='v2-bookmarks'>[#bgerp_Bookmark::renderBookmarks#]</div>
                        </aside>";
            
            $topbar = "<header id='framecontentTop' class='v2-topbar'>
                            <a class='v2-sidebar-toggle v2-icon-btn' title='{$menuTitle}'>" . $menuImg . "</a>
                            <div class='v2-topbar-brand logoText'>[#PORTAL#]</div>
                            <div class='v2-search' data-placeholder='{$searchTitle}'>
                                <span class='v2-search-icon'>" . $searchImg . "</span>
                                [#SEARCH_INPUT#]
                                <div class='v2-search-types' data-recent-title='{$recentTitle}'>[#SEARCH_LINK#]</div>
                            </div>
                            <div class='v2-topbar-spacer'></div>
                            <span class='v2-notify'>[#NOTIFICATIONS_CNT#]</span>
                            <div class='v2-dropdown v2-user'>
                                <a class='v2-dropdown-toggle'>[#avatar#]</a>
                                <div class='v2-dropdown-menu'>
                                    [#USERLINK#]
                                    [#CHANGE_MODE#]
                                    [#LANG_CHANGE#]
                                    [#SIGNAL#]
                                    [#ABOUT_BTN#]
                                    [#DEBUG_BTN#]
                                    [#PROFILE_MENU_ITEM#]
                                    <!--ET_BEGIN AIDA_LINK-->[#AIDA_LINK#]<!--ET_END AIDA_LINK-->
                                    <div class='menuDivider'></div>
                                    [#SIGN_OUT#]
                                </div>
                            </div>
                        </header>";
            
            // Във вградения режим (iframe на панела с Аида) оформлението се скрива още преди рендирането
            $embedScript = "<script>try { if (window.frameElement && (' ' + window.frameElement.className + ' ').indexOf(' v2-aida-frame ') > -1) { document.documentElement.className += ' v2-embed'; } } catch (e) {}</script>";
            
            $tpl = new ET(
                $embedScript .
                "<div id='main-container' class='v2-app clearfix21 [#HAS_SCROLL_SUPPORT#]'>" .
                    "<div class='v2-backdrop'></div>" .
                    $sidebar .
                    "<div class='v2-main'>" .
                        $topbar .
                        "<!--ET_BEGIN NAV_BAR--><div id=\"navBar\">[#NAV_BAR#]</div>\n<!--ET_END NAV_BAR-->" .
                        "<div id='statuses'>[#STATUSES#]</div>" .
                        "<main class='v2-content'>[#PAGE_CONTENT#]</main>" .
                        '[#DEBUG#]' .
                    '</div>' .
                    '<!--ET_BEGIN AIDA_PANEL-->[#AIDA_PANEL#]<!--ET_END AIDA_PANEL-->' .
                '</div>'
            );
            
            // Добавяме кода, за определяне параметрите на браузъра
            $Browser = cls::get('log_Browsers');
            $tpl->append($Browser->renderBrowserDetectingCode(), 'BROWSER_DETECT');
            
            core_Cache::set($key, 'page', $tpl, 10000);
        }
        
        if (isDebug() && !log_Debug::haveRightFor('list')) {
            $tpl->prepend(new ET("<div id='debug_info' style='margin:5px; display:none;overflow-x: hidden'>
                                         Време за изпълнение: [#DEBUG::getExecutionTime#]
                                         [#Debug::getLog#]</div>"), 'DEBUG');
        }
        
        $tpl->placeObject($data);
        
        debug::log('EndTemplate');
        
        return $tpl;
    }
}
