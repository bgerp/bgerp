<?php

/**
 * Съвременна тема за публичен каталог и онлайн магазин.
 *
 * @title Карти и заоблени панели
 * @package cms
 * @copyright 2026 - 2026 Experta EOOD
 */
class cms_themes_cards_Theme extends cms_FancyTheme
{
    /** Собствена подредба на навигацията и банера. */
    public $layout = 'cms/themes/cards/tpl/Page.shtml';


    /** Папка с шаблоните; наследникът задава своя и държи в нея само различните. */
    public $tplDir = 'cms/themes/cards/tpl';


    /** Шаблоните на модулите, които темата подменя със свои от tplDir; наследникът добавя своите. */
    protected $templateMap = array(
        'eshop/tpl/AllProducts.shtml' => 'AllProducts',
        'eshop/tpl/GroupButton.shtml' => 'GroupButton',
        'eshop/tpl/ProductGroups.shtml' => 'ProductGroups',
        'eshop/tpl/ProductGroupsNarrow.shtml' => 'ProductGroupsNarrow',
        'eshop/tpl/SingleLayoutCartExternal.shtml' => 'SingleLayoutCartExternal',
        'eshop/tpl/ProductListGroup.shtml' => 'ProductListGroup',
        'eshop/tpl/ProductListGroupNarrow.shtml' => 'ProductListGroupNarrow',
        'eshop/tpl/ProductShow.shtml' => 'ProductShow',
        'eshop/tpl/ProductShowNarrow.shtml' => 'ProductShowNarrow',
        'blogm/tpl/Layout.shtml' => 'BlogLayout',
        'blogm/tpl/LayoutNarrow.shtml' => 'BlogLayoutNarrow',
        'blogm/tpl/Browse.shtml' => 'BlogBrowse',
        'blogm/tpl/Article.shtml' => 'BlogArticle',
        'cms/themes/default/Articles.shtml' => 'Articles',
        'cms/themes/default/ArticlesNarrow.shtml' => 'Articles',
        'cms/themes/default/WideArticles.shtml' => 'WideArticles',
        'cms/tpl/Feeds.shtml' => 'Feeds',
    );


    /** Ресурсите по раздели; page е за всяка страница, а CommerceCheckout.css е там, защото стилизира и формите за вход. */
    public $assets = array(
        'page' => array(
            'css' => array('cms/themes/cards/css/CommerceColors.css', 'cms/themes/cards/css/CommerceMenu.css', 'cms/themes/cards/css/CommerceCheckout.css', 'cms/themes/cards/css/CommerceMobile.css', 'cms/themes/cards/css/CommerceColab.css'),
            'js' => array('cms/themes/cards/js/CommerceForms.js'),
            'body' => 'commerce-theme',
        ),
        'shop' => array('css' => array('cms/themes/cards/css/CommerceShop.css'), 'body' => 'eshop-public'),
        'checkout' => array('css' => array('cms/themes/cards/css/CommerceShop.css'), 'body' => 'eshop-public commerce-checkout'),
        'forum' => array('css' => array('cms/themes/cards/css/CommerceForum.css'), 'body' => 'commerce-forum'),
        'blog' => array('css' => array('cms/themes/cards/css/CommerceBlog.css'), 'body' => 'commerce-blog'),
        'article' => array('css' => array('cms/themes/cards/css/CommerceBlog.css', 'cms/themes/cards/css/CommerceArticles.css'), 'body' => 'commerce-blog commerce-article'),
        'feeds' => array('css' => array('cms/themes/cards/css/CommerceFeeds.css'), 'body' => 'commerce-feeds'),
    );


    /** Не наследяваме старото име на широката тема. */
    public $oldClassName = 'cms_themes_commerce_Theme';


    /** Фиксирани цветове за наследеното генериране на стилове. */
    protected $defaultColors = array(
        'titleColor' => '#ffffff',
        'headerColor' => '#142d38',
        'baseColor' => '#142d38',
        'activeColor' => '#145b73',
    );


    /** Препоръчителен размер на банера за десктоп. */
    protected $desktopBannerSize = '1400×180';


    protected $defaultMenuPosition = 'above';


    /** Палитрата на сайта се прилага върху копие на настройките, споделени с вътрешната тема. */
    public function setInnerForm($form)
    {
        parent::setInnerForm(is_object($form) ? clone $form : $form);
    }


    public function addEmbeddedFields(core_FieldSet &$form)
    {
        parent::addEmbeddedFields($form);
        $form->setFieldType('menuPosition', 'enum(above=Над хедъра,below=Под хедъра)');
        $form->setField('menuPosition', 'caption=Оформление->Положение на меню лентата');
        $form->FLD('colorPalette', 'enum(default=По подразбиране,bordeaux=Бордо,sky=Светлосиньо,navy=Тъмносиньо,teal=Тюркоазено,purple=Лилаво,sand=Пясъчно)', 'caption=Оформление->Цветова палитра');
        $form->FLD('bannerBgColor', 'color_Type', 'caption=Оформление->Фон под банера,hint=Цвят зад и около изображението. При празно поле се използва фонът на темата.');
        $form->setField('titleColor,headerColor,baseColor,activeColor', 'input=none,column=none,single=none');
        for ($i = 1; $i <= 8; $i++) {
            $form->setField('wImg' . $i, 'caption=Банери за десктоп (' . $this->desktopBannerSize . ' px)->Изображение ' . $i . ',hint=Препоръчителен размер ' . $this->desktopBannerSize . ' px. Допускат се и други пропорции — изображението се побира до 100% от ширината с автоматична височина. Ротиращите се банери трябва да имат еднакви пропорции. Без качена снимка се използва банерът на темата.');
        }
        $form->setField('nImg', 'caption=Банер за мобилен екран|* (600×300 px)->Изображение,hint=Препоръчителен размер|* 600×300 |px. Ширината е до|* 100|% от екрана с автоматична височина без изрязване. Използвайте кратък текст и достатъчно големи елементи|*.');
    }


    /**
     * Настройките за изображения остават съвместими с широката тема.
     */
    public function prepareEmbeddedForm(core_Form &$form)
    {
        parent::prepareEmbeddedForm($form);
        if (empty($form->rec->colorPalette)) {
            $form->rec->menuPosition = $this->defaultMenuPosition;
        }
        $form->setDefault('menuPosition', $this->defaultMenuPosition);
        $form->setDefault('colorPalette', 'default');

        // Браузърът сам проверява дали поддържа :has(), на който стъпват стиловете на темата
        $form->FNC('browserSupportsTheme', 'enum(,yes,no)', 'input=hidden,silent');
        $js = new core_ET('');
        jquery_Jquery::run($js, "var themeCss = window.CSS && CSS.supports && CSS.supports('selector(:has(a))'); $('input[name=browserSupportsTheme]').val(themeCss ? 'yes' : 'no');");
        $form->info = empty($form->info) ? $js : new core_ET('[#1#][#2#]', $form->info, $js);
    }


    /**
     * Предупреждава, ако браузърът на потребителя не може да покаже темата
     */
    public function checkEmbeddedForm(core_Form &$form)
    {
        parent::checkEmbeddedForm($form);

        if ($form->isSubmitted() && ($form->rec->browserSupportsTheme ?? null) == 'no') {
            $form->setWarning('theme', 'Браузърът ви е твърде стар за тази тема и сайтът няма да се показва правилно в него. Нужен е Chrome 105, Safari 15.4, Firefox 121 или по-нов|*!');
        }

        // Не е настройка на темата и не се записва
        unset($form->rec->browserSupportsTheme);
    }


    public function prepareWrapper($tpl)
    {
        if (!is_object($this->innerForm ?? null)) {
            $this->innerForm = new stdClass();
        }
        foreach (array('titleColor', 'headerColor', 'baseColor', 'activeColor') as $field) {
            $this->innerForm->{$field} = $this->defaultColors[$field] ?? null;
        }
        if (empty($this->innerForm->colorPalette) || !in_array($this->innerForm->menuPosition ?? null, array('above', 'below'))) {
            $this->innerForm->menuPosition = $this->defaultMenuPosition;
        }
        if (Mode::is('partnerPortal')) {
            $tpl->appendOnce(' partner-portal', 'BODY_CLASS_NAME');
            $home = cms_Content::getHomeMenuRec();
            if ($home && cms_Content::haveRightFor('show', $home)) {
                $tpl->replace(new ET('<a class="partner-site-link" href="[#HOME_URL#]">[#1#]</a>', tr('Към сайта||Go to site')), 'PARTNER_SITE_LINK');
            }
        } else {
            $tpl->appendOnce(' cms-menu-' . $this->innerForm->menuPosition, 'BODY_CLASS_NAME');
        }
        parent::prepareWrapper($tpl);
        $bannerBgColor = $this->innerForm->bannerBgColor ?? '';
        if (preg_match('/^#[0-9a-f]{6}$/iD', $bannerBgColor)) {
            $tpl->replace($bannerBgColor, 'BANNER_BG_COLOR');
        }
        $palette = $this->innerForm->colorPalette ?? 'default';
        if (in_array($palette, array('bordeaux', 'sky', 'navy', 'teal', 'purple', 'sand'))) {
            $tpl->appendOnce(' cms-palette cms-palette-' . $palette, 'BODY_CLASS_NAME');
        }
    }


    /** Публичното меню и изборът на език са само за сайта. */
    protected function getMenu()
    {
        return Mode::is('partnerPortal') ? false : parent::getMenu();
    }


    /** Порталът на v2 има собствени стилове за формите и партньорските табове. */
    protected function getInheritedValues($name)
    {
        $values = parent::getInheritedValues($name);
        if ($name === 'assets' && Mode::is('partnerPortalV2')) {
            $values[] = array('page' => array('exclude' => array(
                'cms/themes/cards/css/CommerceCheckout.css', 'cms/themes/cards/css/CommerceColab.css',
            )));
        }

        return $values;
    }


    public function addAssets($tpl, $section)
    {
        parent::addAssets($tpl, $section);
        if ($section == 'page') {
            $tpl->push('cms/themes/cards/css/Palettes.css', 'CSS');
        }
    }


    /**
     * Функциите са в CommerceForms.js, затова без него не се викат. Файлът е отложен и в браузъра
     * може да не се зареди (мрежа, блокер) - тогава страницата остава без подобренията, без JS грешка.
     */
    public function getScripts($section, $jsFiles)
    {
        if ($section != 'page' || !in_array('cms/themes/cards/js/CommerceForms.js', $jsFiles)) {

            return array();
        }

        $calls = array(
            'commerceLanguages' => array('initCommerceLanguages', array()),
            'commerceSearch' => array('initCommerceSearch', array(tr('Изчисти търсенето'))),
            'commerceNavigation' => array('initCommerceNavigation', array(tr('Меню'), tr('Категории и филтри'), tr('Категории'))),
            'commerceLogin' => array('initCommerceLogin', array(tr('Покажи паролата'), tr('Скрий паролата'))),
        );
        $scripts = array();
        foreach ($calls as $key => list($function, $args)) {
            $scripts[$key] = "if (typeof {$function} === 'function') {$function}(" . implode(', ', array_map('json_encode', $args)) . ');';
        }

        return $scripts;
    }


    /** Банер по подразбиране; наследникът задава свой. */
    public $defaultBanner = 'cms/themes/cards/img/commerce-banner.png';


    /** В портала и на телефон показваме мобилния или първия наличен десктоп банер. */
    public function getHeaderImg()
    {
        $single = Mode::is('partnerPortal') || Mode::is('screenMode', 'narrow');
        $image = $single ? ($this->innerForm->nImg ?? null) : null;
        for ($i = 1; !$image && $i <= 8; $i++) {
            $image = $this->innerForm->{'wImg' . $i} ?? null;
        }
        if ($image) {
            return $single ? $this->renderSingleHeaderImg($image) : parent::getHeaderImg();
        }

        return ht::createElement('img', array(
            'src' => sbf($this->defaultBanner, ''),
            'alt' => cms_Domains::getSiteIdentity()->name,
            'class' => 'headerImg commerce-default-banner',
        ));
    }


    /** По-големи тъмбнейли в магазина. */
    public $productThumbSize = array(640, 360);


    /** Прозорецът за вход побира новата форма. */
    public $loginWindowFeatures = 'width=560,height=560,resizable=yes,scrollbars=yes';


    public function getBlogPagerLabels()
    {
        return array('← ' . tr('По-стари'), tr('По-нови') . ' →');
    }


    public function getArchiveMonthTitle($month, $year)
    {
        return dt::getMonth($month, 'F') . ' ' . $year;
    }


    public function getCartToolbarLabels()
    {
        return array(tr('Към магазина||Back to shop'), tr('Изчисти количката||Clear cart'));
    }


    public function prepareCartLink($tpl, &$className, $cartName, $count)
    {
        $className .= ' commerce-cart-link';
        $tpl = new core_ET('<span class="commerce-cart-label">[#name#]</span><span class="count">[#count#]</span>');
        $tpl->replace($cartName, 'name');
        $tpl->replace($count, 'count');

        return $tpl;
    }


    public function prepareFavouriteBtn(&$attr, $isIn)
    {
        $attr['ef_icon'] = $isIn ? 'cms/img/heart-filled.svg' : 'cms/img/heart-outline.svg';
        $attr['class'] .= $isIn ? ' is-favourite' : '';
        $attr['role'] = 'button';
        $attr['aria-pressed'] = $isIn ? 'true' : 'false';
        $attr['aria-label'] = $attr['title'];
    }


    public function getSharingLinkContent($img, $cnt)
    {
        return $img . ht::createElement('span', array('class' => 'commerce-sharing-count'), (int) $cnt);
    }


    public function prepareLoginNote(&$info, &$loginHtml, $js)
    {
        $info = new ET("<div id='editStatus' class='commerce-login-note'>[#1#] [#link#]</div>", tr('Имате профил?'));
        $loginHtml = ht::createElement('a', array('href' => 'javascript:void(0)', 'onclick' => $js, 'oncontextmenu' => $js), tr('Вход в профила'));
    }


    /**
     * По-старите статии може да имат собствено заглавие в текста
     */
    public function prepareArticleContent($content, $rec)
    {
        if (!empty($rec->title) && !preg_match('/^\s*(?:<div\b[^>]*>\s*)*<h[12]\b/i', $content->content)) {
            $content->prepend('<h1 class="cms-article-title">' . type_Varchar::escape($rec->title) . '</h1>');
        }
    }


    public function getArticleEditLink($mvc, $rec)
    {
        if (core_Users::getCurrent() > 0 && $mvc->haveRightFor('changerec', $rec)) {

            return ht::createLink('', $mvc->getChangeUrl($rec->id), null, 'ef_icon=img/16/edit.png,class=commerce-article-edit,title=Редактиране на статията');
        }

        return null;
    }


    /**
     * Менюто заема TOP_PAGE, а на мобилен се ползват същите места във футъра
     */
    public function getNewsbarPlace($position, $placeholderName, $tpl)
    {
        $positions = array('topPage' => 'COMMERCE_TOP_NEWS', 'beforeFooter' => 'BEFORE_FOOTER', 'afterFooter' => 'AFTER_FOOTER', 'topNav' => 'TOP_CONTENT', 'bottomNav' => 'BOTTOM_CONTENT');
        $placeholderName = $positions[$position] ?? $placeholderName;
        if (in_array($placeholderName, array('TOP_CONTENT', 'BOTTOM_CONTENT')) && !$tpl->isPlaceholderExists($placeholderName)) {
            $placeholderName = 'COMMERCE_' . $placeholderName;
        }

        return $placeholderName;
    }


    /**
     * Темата няма навигация; старите записи там остават редактируеми и се показват в съдържанието
     */
    public function prepareNewsbarPositions(&$positions, $rec)
    {
        unset($positions['topNav'], $positions['bottomNav']);
        $positions['topPage'] = 'Над менюто';
        $positions['bottomHeader'] = 'Под банера';
        if (!empty($rec->id) && in_array($rec->position, array('topNav', 'bottomNav'))) {
            $positions[$rec->position] = 'Стара позиция в навигацията';
        }
    }


    public function wrapMenuTools($tools)
    {
        $res = new core_ET('<span class="cms-menu-tools" role="navigation" aria-label="[#TOOLS_LABEL#]"><span id="cart-external-status">[#USERCART#]</span>[#TOOLS#]</span>');
        $res->replace(ht::escapeAttr(tr('Профил, количка и език||Account, cart and language')), 'TOOLS_LABEL');
        $res->replace($tools, 'TOOLS');

        return $res;
    }


    public function getMenuLoginContent(&$title)
    {
        $title = haveRole('user') ? 'Към системата||Go to system' : 'Вход||Log in';
        $icon = ht::createImg(array('path' => 'cms/img/account.svg', 'alt' => '', 'aria-hidden' => 'true'));
        $label = ht::createElement('span', array('class' => 'cms-menu-label'), tr($title));

        return $icon->getContent() . $label->getContent();
    }


    /**
     * При повече от два езика - падащо меню вместо глобус
     */
    public function renderMenuLangs($tpl, $usedLangsArr)
    {
        if (countR($usedLangsArr) <= 2) {
            parent::renderMenuLangs($tpl, $usedLangsArr);

            return;
        }

        $lang = cms_Content::getLang();
        $currentLabel = htmlspecialchars($lang == 'bg' ? 'БГ' : strtoupper($lang), ENT_QUOTES, 'UTF-8');
        $languageLinks = '';
        foreach ($usedLangsArr as $lg) {
            $nativeName = drdata_Languages::fetchField("#code = '{$lg}'", 'nativeName');
            $label = htmlspecialchars($lg == 'bg' ? 'БГ' : strtoupper($lg), ENT_QUOTES, 'UTF-8');
            $flag = '';
            if (getFullPath('img/flags/' . $lg . '.png')) {
                $flag = ht::createElement('img', array('src' => sbf('img/flags/' . $lg . '.png', ''), 'alt' => ''))->getContent();
            }
            if ($lg == $lang) {
                $currentLabel = $flag . $currentLabel;
            }
            $attr = array('class' => 'commerce-language-link', 'hreflang' => $lg, 'lang' => $lg, 'title' => $nativeName, 'aria-label' => $nativeName ?: strtoupper($lg));
            if ($lg == $lang) {
                $attr['aria-current'] = 'true';
            }
            $languageLinks .= ht::createLink($flag . $label, array('cms_Content', 'SelectLang', 'lang' => $lg), null, $attr);
        }
        $tpl->append('<details class="commerce-languages"><summary aria-label="' . htmlspecialchars(tr('Език||Language'), ENT_QUOTES, 'UTF-8') . '">' . $currentLabel . '</summary><div class="commerce-language-options">' . $languageLinks . '</div></details>');
    }


    public function getMenuLangContent($img, $lg)
    {
        // Кодът на езика вече присъства в текста на връзката.
        $img = preg_replace('/\balt="[^"]*"/', 'alt=""', (string) $img);

        return $img . ht::createElement('span', array('class' => 'cms-menu-label'), $lg == 'bg' ? 'БГ' : strtoupper($lg));
    }


    /**
     * @deprecated cms_ProtoTheme::getCurrent()->getTemplate()
     */
    public static function getShopTemplate($path)
    {
        return cms_ProtoTheme::getCurrent()->getTemplate($path);
    }


    /**
     * @deprecated cms_ProtoTheme::getCurrent()->addAssets($tpl, 'shop')
     */
    public static function prepareShop($tpl)
    {
        cms_ProtoTheme::getCurrent()->addAssets($tpl, 'shop');
    }


    /**
     * @deprecated cms_ProtoTheme::getCurrent()->addAssets($tpl, 'forum')
     */
    public static function prepareForum($tpl)
    {
        cms_ProtoTheme::getCurrent()->addAssets($tpl, 'forum');
    }
}
