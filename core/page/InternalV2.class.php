<?php


/**
 * Клас 'core_page_InternalV2' - Вътрешна страница с нов лейаут
 *
 * Постоянен сгъваем ляв панел (лого, навигация, отметки), тънка горна лента
 * (меню, търсене, известия, потребител) и светъл или тъмен изглед.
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
        $this->applyTheme($this);
    }


    /**
     * По избор инсталацията предоставя v2CustomIconGroups във формата на v2IconGroups.
     * Същите икони се ползват и във вградения изглед.
     */
    private static function pushThemeScripts($page)
    {
        $page->push('js/modernV2Icons.js', 'JS');
        if (getFullPath('js/modernV2CustomIcons.js')) {
            $page->push('js/modernV2CustomIcons.js', 'JS');
        }
        $page->push('js/modernV2.js', 'JS');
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
    
    
    /** Изглед без навигация и скриптове за управление на панелите, включително при печат. */
    public function applyTheme($page, $allowDarkMode = true)
    {
        $page->push('css/modern-v2.css', 'CSS');
        $page->prepend(' ' . $this->bodyClass, 'BODY_CLASS_NAME');
        $this->applyThemeColors($page);
        if ($allowDarkMode) {
            $page->append("<script>try { if (localStorage.getItem('v2DarkMode') === '1') document.documentElement.classList.add('v2-dark'); } catch (e) {}</script>", 'HEAD');
        }
    }


    /** Темата за форма в отделен прозорец (page_Dialog), без навигация и панели. */
    public function applyDialogTheme($page)
    {
        $page->push('css/Application.css', 'CSS');
        $page->prepend(' v2-dialog ', 'BODY_CLASS_NAME');
        $this->applyTheme($page);
        self::pushThemeScripts($page);
        jquery_Jquery::run($page, 'v2InitIcons();');
    }


    /** Цветовете на инсталацията и за самостоятелни страници със собствени стилове. */
    public function applyThemeColors($page)
    {
        $themeColor = $this->getThemeColor();
        $page->appendOnce("\n<meta name=\"theme-color\" content=\"{$themeColor}\">", 'HEAD');
        $page->append($this->getThemeStyles($themeColor), 'STYLES');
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
        
        // Титла на страницата
        $conf = core_Packs::getConfig('core');
        $this->prepend($conf->EF_APP_TITLE, 'PAGE_TITLE');
        
        // Забраняваме мащабирането
        if (Mode::is('screenMode', 'narrow')) {
            $this->append('disableScale();', 'SCRIPTS');
        }
        
        // Вкарваме съдържанието
        $this->replace(static::getTemplate(), 'PAGE_CONTENT');
        self::initPage($this);
        jquery_Jquery::run($this, 'scrollToHash();');

        if (Mode::is('screenMode', 'narrow')) {
            jquery_Jquery::run($this, 'checkForElementWidthChange();');
            jquery_Jquery::run($this, 'sumOfChildrenWidth();');
        }

        $this->prepareNotifications();

        $hasAida = $this->canUseAida();
        $menu = bgerp_Menu::getMenuObject();
        // Скриваме диалозите от „Документи“ само когато са достъпни от панела.
        if ($hasAida) {
            foreach ($menu as $key => $item) {
                if ($item->ctr === 'ai_Dialogs') unset($menu[$key]);
            }
        }
        $this->replace(self::renderMenu($menu), 'V2_MENU');
        $this->prepareSidePanel($hasAida);
    }


    /** Скриптове и преводи за вътрешната страница и партньорския портал. */
    public static function initPage($page)
    {
        self::pushThemeScripts($page);
        $comboLabels = array(
            'clear' => tr('Изчисти||Clear'),
            'searching' => tr('Търсене…||Searching…'),
            'empty' => tr('Няма съвпадения||No matches'),
        );
        $cellLabels = array(
            'show' => tr('Покажи целия текст||Show full text'),
            'close' => tr('Затваряне||Close'),
            'copy' => tr('Копирай||Copy'),
            'copied' => tr('Копирано||Copied'),
            'selected' => tr('Текстът е маркиран||Text selected'),
        );
        $uiLabels = array(
            'undo' => tr('Върни||Restore'),
            'empty' => tr('Изчистване||Clear'),
            'collapse' => tr('Свий блока||Collapse block'),
            'expand' => tr('Разгъни блока||Expand block'),
            'active' => tr('Активни известия на тази страница||Active notifications on this page'),
        );
        jquery_Jquery::run($page, 'v2Init(' . json_encode($comboLabels) . ', ' . json_encode($cellLabels) . ', ' . sbf('css/modern-v2-editor.css') . ', ' . json_encode($uiLabels) . ');');
    }


    /** Само броячът е в #nCntLink, защото се подменя периодично от efae. */
    protected function prepareNotifications()
    {
        $count = (int) bgerp_Notifications::getOpenCnt();
        $portal = array('bgerp_Portal', 'Show', '#' => 'notificationsPortal');
        $pending = tr('Неразгледани известия');
        $none = tr('Няма неразгледани известия||No pending notifications');
        $listTitle = ht::escapeAttr(tr('Списък с известия||Notification list'));
        $title = $count ? $pending : $none;
        if ($count) {
            $this->append("({$count}) ", 'PAGE_TITLE');
        }

        $bell = ht::createLink((string) $count, $portal, null, array(
            'id' => 'nCntLink', 'class' => $count ? 'haveNtf' : 'noNtf',
            'title' => $title, 'aria-label' => $count ? "{$title} ({$count})" : $title,
            'data-pending' => $pending, 'data-none' => $none,
            'data-recent' => tr('Последни известия||Recent notifications'),
            'data-loading' => tr('Зареждане') . '…',
            'data-empty' => tr('Няма известия||No notifications'),
            'data-error' => tr('Известията не могат да се заредят||Could not load notifications'),
            'data-timeout' => tr('Сървърът не отговори навреме||The server did not respond in time'),
            'data-retry' => tr('Опитай отново||Try again'),
            'data-bell-url' => toUrl(array('bgerp_Notifications', 'Bell')),
        ));
        $menu = new ET("[#BELL#]
            <button type='button' class='v2-dropdown-toggle' title='{$listTitle}' aria-label='{$listTitle}'
                    aria-controls='v2-notifications' aria-expanded='false'></button>
            <section id='v2-notifications' aria-labelledby='v2-notifications-title'>
                <div class='v2-notify-head' aria-live='polite'>
                    <button type='button' class='v2-notify-new' hidden><span aria-hidden='true'>&#8593;</span> |Нови известия||New notifications|*</button>
                    <strong id='v2-notifications-title'></strong>
                    <button type='button' class='v2-notify-close v2-icon-btn' aria-label='|Затвори|*'>&#x2715;</button>
                </div>
                <div class='v2-notify-list'>
                    <div class='v2-notify-items'></div>
                    <div class='v2-notify-actions'>
                        <div class='v2-notify-status' role='status'></div>
                        <button type='button' class='v2-notify-more' hidden>|Още|*</button>
                    </div>
                </div>
                [#PORTAL_LINK#]
            </section>");
        $menu->translate();
        $menu->replace($bell, 'BELL');
        $menu->replace(ht::createLink(tr('Към портала||Go to portal'), $portal, null, array('class' => 'v2-notify-portal')), 'PORTAL_LINK');
        $this->replace($menu, 'NOTIFICATIONS_CNT');
    }


    /**
     * Панелът зависи от пакета и правата. Отказ за конкретен въпрос не променя навигацията.
     */
    protected function canUseAida()
    {
        // Без smart разговорите са от пакета aida
        $isReady = core_Packs::isInstalled('ai') ? cls::load('ai_Setup', true) && ai_Setup::canUseAi() : core_Packs::isInstalled('aida');

        return $isReady && cls::load('ai_Dialogs', true) && ai_Dialogs::haveRightFor('ask');
    }
    
    
    /**
     * Съдържанието на панела зависи от потребителя и страницата.
     * Избира се след зареждането на общия кеширан шаблон.
     */
    protected function prepareSidePanel($hasAida)
    {
        $bookmarks = new ET("<div class='v2-bookmarks'>[#bgerp_Bookmark::renderBookmarks#]</div>");
        $closeTitle = tr('Затваряне');
        $close = "<a href='#' class='v2-icon-btn v2-panel-close' title='{$closeTitle}' aria-label='{$closeTitle}'>&#x2715;</a>";

        if (!$hasAida) {
            $title = tr('Отметки');
            $empty = tr('Все още нямате отметки.');
            $hint = tr('Със звездата горе можете да добавите текущата страница.');
            $this->replace(new ET("<aside id='v2-bookmark-panel' class='v2-side-panel v2-bookmark-panel' aria-label='{$title}'>
                                {$close}[#RIGHT_BOOKMARKS#]
                                <div class='v2-bookmarks-empty'>{$empty}<span>{$hint}</span></div>
                            </aside>"), 'SIDE_PANEL');
            $this->replace($bookmarks, 'RIGHT_BOOKMARKS');
            $this->replace(ht::createLink($title, '#', null, array('class' => 'v2-panel-toggle',
                'ef_icon' => 'img/16/star_2.png', 'title' => 'Отметки', 'aria-controls' => 'v2-bookmark-panel')), 'PANEL_TOGGLE');

            return;
        }

        $this->replace($bookmarks, 'LEFT_BOOKMARKS');
        // Пълният разговор и неговият iframe нямат втори панел.
        $isDialogs = strtolower((string) Request::get('Ctr')) === 'ai_dialogs';
        $action = strtolower((string) Request::get('Act'));
        if ($isDialogs && in_array($action, array('ask', 'single'), true)) {
            return;
        }
        $dialogList = $isDialogs && in_array($action, array('', 'default', 'list'), true) && Request::get('kind', 'varchar') !== 'docAssist';
        $panelClass = $dialogList ? ' v2-aida-list' : '';

        $url = toUrl(array('ai_Dialogs', 'ask'));
        $context = cls::load('ai_DialogContext', true) && method_exists('ai_DialogContext', 'getPageContext')
            ? ai_DialogContext::getPageContext() : array();
        $pageHint = $context ? ht::escapeAttr(json_encode($context)) : '';
        $single = ht::escapeAttr(rtrim(toUrl(array('ai_Dialogs', 'single')), '/') . '/');
        $session = hash('sha256', 'v2Aida|' . core_Users::getCurrent() . '|' . Mode::getPermanentKey());
        $title = tr('Аида');
        $this->replace(ht::createLink($title, '#', null, array('class' => 'v2-panel-toggle v2-aida-toggle',
            'ef_icon' => 'img/16/chat.png', 'title' => 'Разговор с Аида в страничен панел', 'aria-controls' => 'v2-aida')), 'PANEL_TOGGLE');

        $newTitle = tr('Нов диалог||New dialog');
        $newDialog = ht::createLink(ht::createElement('img', array('src' => sbf('img/16/plus.png', ''), 'alt' => '')), '#', null,
            array('class' => 'v2-icon-btn v2-aida-new', 'title' => $newTitle, 'aria-label' => $newTitle, 'data-aida-new' => '1', 'hidden' => 'hidden'));
        $allDialogs = '';
        if (ai_Dialogs::haveRightFor('list')) {
            $allTitle = tr('Всички диалози||All dialogs');
            $listIcon = ht::createElement('img', array('src' => sbf('img/16/application_view_list.png', ''), 'alt' => ''));
            $allDialogs = ht::createLink($listIcon . "<span>{$allTitle}</span>", array('ai_Dialogs', 'list'), null,
                array('class' => 'v2-icon-btn v2-aida-all', 'title' => $allTitle, 'aria-label' => $allTitle));
        }

        $fullSubject = ht::escapeAttr(tr('Пълна тема на разговора||Full conversation subject'));
        $expand = ht::escapeAttr(tr('Разширяване на цял екран||Expand to full screen'));
        $shrink = ht::escapeAttr(tr('Връщане в страничния панел||Return to side panel'));
        $discard = ht::escapeAttr(tr('Имате неизпратен въпрос. Да го изтрием и да сменим разговора?'));
        $question = ht::escapeAttr(tr('Какво искате да попитате?'));
        $urlEsc = ht::escapeAttr($url);
        $emptyKey = $this->getEmptyAidaKey();
        $cached = $emptyKey && $emptyKey === ($_COOKIE['v2AidaTemplate'] ?? null);
        $embed = !$cached && $this->shouldEmbedAida($dialogList);
        // Не кешираме временен отказ. Без шаблон и със скрит панел проверката остава за самото отваряне.
        if ($emptyKey && ($cached || $embed) && ai_Dialogs::getQuestionBlock()) $emptyKey = '';
        $template = $embed ? $this->prepareEmptyAidaTemplate($emptyKey) : array();
        $emptyPanel = ht::escapeAttr($template['html'] ?? '');
        $emptyTtl = $template['ttl'] ?? 0;
        
        $panel = "<aside id='v2-aida' class='v2-side-panel v2-aida{$panelClass}' data-discard='{$discard}'>
                    <div class='v2-aida-head'>
                        <span class='v2-aida-title'>
                            <span id='v2-aida-subject' aria-live='polite'>{$title}</span>
                            <button type='button' hidden aria-label='{$fullSubject}' aria-controls='v2-aida-subject' aria-expanded='false'></button>
                        </span>
                        {$allDialogs}
                        {$newDialog}
                        <button type='button' class='v2-icon-btn v2-aida-expand' title='{$expand}' aria-label='{$expand}'
                                data-expand='{$expand}' data-shrink='{$shrink}' aria-pressed='false'>
                            <svg width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='currentColor'
                                 stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>
                                <path d='M4 9V4h5 M15 4h5v5 M20 15v5h-5 M9 20H4v-5'/>
                                <path d='M9 4v5H4 M20 9h-5V4 M15 20v-5h5 M4 15h5v5'/>
                            </svg>
                        </button>
                        {$close}
                    </div>
                    <iframe name='v2AidaFrame' class='v2-aida-frame' data-dialog-host='parent' data-src='{$urlEsc}' data-single='{$single}'
                            data-session='{$session}' data-page-hint='{$pageHint}'
                            data-placeholder='{$question}' title='{$title}' data-empty-key='{$emptyKey}'
                            data-empty-ttl='{$emptyTtl}' data-empty='{$emptyPanel}'></iframe>
                </aside>";
        $this->replace($panel, 'SIDE_PANEL');
        // Диалозите и транспортът остават в страницата и при смяна на разговора.
        $this->push('css/frameDialog.css', 'CSS', true);
        fileman_Upload::addTransportAssets($this);
    }


    /** Версията е различна за всяка сесия, потребител и изглед. */
    private function getEmptyAidaKey()
    {
        if (!method_exists('ai_Dialogs', 'getEmptyPanelVersion')) return '';
        return hash('sha256', ai_Dialogs::getEmptyPanelVersion() . '|' . filemtime(__FILE__) . '|' . $this->getThemeColor());
    }


    /** При пропуск в браузърния кеш проверяваме отново сесията и правата преди зареждане. */
    public function getEmptyAidaTemplate($key)
    {
        if (!$key || !$this->canUseAida() || $key !== $this->getEmptyAidaKey() || ai_Dialogs::getQuestionBlock()) return array();

        return $this->prepareEmptyAidaTemplate($key);
    }


    /**
     * Едно копие за разделите в сесията. В HTML може да има сесиен токен за гласов режим.
     * Браузърът получава оставащия срок, за да не подновява кеша при всяко отваряне.
     */
    private function prepareEmptyAidaTemplate($key)
    {
        $cached = $key ? core_Session::get('v2AidaTemplate') : null;
        $ttl = ($cached['until'] ?? 0) - time();
        if ($ttl > 0 && ($cached['key'] ?? null) === $key && !empty($cached['html'])) {
            $html = gzuncompress($cached['html']);
            if ($html !== false) return array('key' => $key, 'html' => $html, 'ttl' => $ttl);
        }

        $html = $this->renderEmptyAidaPanel();
        $ttl = 24 * 60 * 60;
        if ($key && $html !== '' && ($compressed = gzcompress($html))) {
            core_Session::set('v2AidaTemplate', array('key' => $key, 'html' => $compressed, 'until' => time() + $ttl));
        }

        return array('key' => $key, 'html' => $html, 'ttl' => $ttl);
    }


    private function shouldEmbedAida($dialogList)
    {
        // Запомненият избор важи за всички табове. Без избор панелът се
        // отваря автоматично само в списъка с диалози.
        $hint = $_COOKIE['v2AidaPanel'] ?? null;

        return Mode::is('screenMode', 'wide') && ($hint === 'open' || ($dialogList && $hint === 'auto'))
            && method_exists('ai_Dialogs', 'renderEmptyPanel');
    }


    /** Само формата и ресурсите на редактора, без второ меню, известия и AJAX абонаменти. */
    private function renderEmptyAidaPanel()
    {
        // Редакторът и плъгините му четат параметри и защитават свои адреси за прикачване.
        $vars = Request::$vars;
        $protected = Request::$protected;
        try {
            Request::$vars = array('_GET' => array('Ctr' => 'ai_Dialogs', 'Act' => 'ask'), '_POST' => array());
            Request::$protected = array();
            $form = cls::get('ai_Dialogs')->renderEmptyPanel();
            $page = cls::get('page_Empty');
            $page->replace(' class="v2-embed"', 'HTML_ATTR');
            $page->replace('', 'page_Html::addJs');
            $page->push('css/Application.css', 'CSS');
            $page->push('css/internalTheme.css', 'CSS');
            $this->applyTheme($page);
            self::pushThemeScripts($page);
            jquery_Jquery::run($page, 'v2Init();');
            $page->replace(new ET("<main id='main-container' class='v2-content'>[#1#]</main>", $form), 'PAGE_CONTENT');

            return $page->getContent(null, 'CONTENT', true);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return '';
        } finally {
            Request::$vars = $vars;
            Request::$protected = $protected;
        }
    }
    
    
    /** Превключвател за светъл и тъмен изглед. */
    public static function getThemeToggle()
    {
        return ht::createElement('button', array(
            'type' => 'button', 'class' => 'v2-theme-toggle v2-icon-btn',
            'data-dark' => tr('Включване на тъмната тема||Switch to dark theme'),
            'data-light' => tr('Включване на светлата тема||Switch to light theme'),
        ), "<svg width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>
                <path class='v2-moon' d='M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z'/>
                <g class='v2-sun'><circle cx='12' cy='12' r='4'/><path d='M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5'/></g>
            </svg>");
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
        $data->themeToggle = self::getThemeToggle();
        // Общият шаблон се използва от всички езици.
        $data->menuTitle = ht::escapeAttr(tr('Меню'));
        $data->searchTitle = ht::escapeAttr(tr('Търсене'));
        $data->recentTitle = ht::escapeAttr(tr('Последни търсения'));
        
        $key = 'intrnalV2Tpl-' . filemtime(__FILE__);
        
        if (($tpl = core_Cache::get($key, 'page')) === false) {
            $menuImg = ht::createElement('img', array('src' => sbf('img/menu.png', ''), 'class' => 'menuIcon', 'alt' => 'menu'));
            $searchImg = ht::createElement('img', array('src' => sbf(ht::getThemeIcon('img/32/search.png'), ''), 'alt' => 'search', 'width' => '18', 'height' => '18'));
            
            $sidebar = "<aside id='nav-panel' class='v2-sidebar'>
                            <div class='v2-brand'>
                                <div class='logoText'>[#PORTAL#]</div>
                                <a class='v2-sidebar-toggle v2-icon-btn v2-sidebar-close' title='[#menuTitle#]'>" . $menuImg . "</a>
                            </div>
                            <nav class='v2-nav'>[#V2_MENU#]</nav>
                            [#LEFT_BOOKMARKS#]
                        </aside>";
            
            $topbar = "<header id='framecontentTop' class='v2-topbar'>
                            <a class='v2-sidebar-toggle v2-icon-btn' title='[#menuTitle#]'>" . $menuImg . "</a>
                            <div class='v2-topbar-brand logoText'>[#PORTAL#]</div>
                            <div class='v2-search' data-placeholder='[#searchTitle#]'>
                                <span class='v2-search-icon'>" . $searchImg . "</span>
                                [#SEARCH_INPUT#]
                                <div class='v2-search-types' data-recent-title='[#recentTitle#]'>[#SEARCH_LINK#]</div>
                            </div>
                            <div class='v2-topbar-spacer'></div>
                            <div class='v2-dropdown v2-notify'>[#NOTIFICATIONS_CNT#]</div>
                            <div class='v2-dropdown v2-user'>
                                <a href='#' class='v2-dropdown-toggle' aria-label='[#menuTitle#]'>[#avatar#]</a>
                                <div class='v2-dropdown-menu'>
                                    [#USERLINK#]
                                    <div class='v2-display-mode'>[#CHANGE_MODE#][#themeToggle#]</div>
                                    [#LANG_CHANGE#]
                                    [#SIGNAL#]
                                    [#ABOUT_BTN#]
                                    [#DEBUG_BTN#]
                                    [#PROFILE_MENU_ITEM#]
                                    <div class='menuDivider'></div>
                                    [#SIGN_OUT#]
                                </div>
                            </div>
                            [#PANEL_TOGGLE#]
                        </header>";
            
            // Във вградения режим (iframe на панела с Аида) оформлението се скрива още преди рендирането
            $embedScript = "<script>try { if (window.frameElement && (' ' + window.frameElement.className + ' ').indexOf(' v2-aida-frame ') > -1) { document.documentElement.className += ' v2-embed'; } } catch (e) {}</script>";
            
            $tpl = new ET(
                $embedScript .
                "<div id='main-container' class='v2-app clearfix21 [#HAS_SCROLL_SUPPORT#]'>" .
                    "<div class='v2-backdrop'></div>" .
                    $sidebar .
                    // Излишен затварящ таг в съдържанието не трябва да извади панела от #main-container.
                    '[#SIDE_PANEL#]' .
                    "<div class='v2-main'>" .
                        $topbar .
                        "<!--ET_BEGIN NAV_BAR--><div id=\"navBar\">[#NAV_BAR#]</div>\n<!--ET_END NAV_BAR-->" .
                        "<div id='statuses'>[#STATUSES#]</div>" .
                        "<main class='v2-content'>[#PAGE_CONTENT#]</main>" .
                        '[#DEBUG#]' .
                    '</div>' .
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
