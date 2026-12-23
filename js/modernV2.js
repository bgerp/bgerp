/**
 * Поведение на вътрешната тема v2 (core_page_InternalV2):
 * сгъваем ляв панел, падащи менюта в горната лента, търсене.
 * Акордеонът на навигацията и отметките се ползват от modernTheme.js.
 */
function v2Init() {
    var $app = $('#main-container');
    var isNarrow = function () {
        return $('body').hasClass('narrow') || $(window).width() < 900;
    };

    // Запомнено състояние на панела (само в десктоп)
    try {
        if (!isNarrow() && localStorage.getItem('v2SidebarCollapsed') == '1') {
            $app.addClass('v2-sidebar-collapsed');
        }
    } catch (e) {}

    // След първото рендиране включваме анимациите
    setTimeout(function () {
        $app.addClass('v2-ready');
    }, 50);

    $('.v2-sidebar-toggle').on('click', function (e) {
        e.preventDefault();
        if (isNarrow()) {
            $app.toggleClass('v2-sidebar-open');
        } else {
            $app.toggleClass('v2-sidebar-collapsed');
            try {
                localStorage.setItem('v2SidebarCollapsed', $app.hasClass('v2-sidebar-collapsed') ? '1' : '0');
            } catch (e) {}
            setMaxWidth();
        }
    });

    $('.v2-backdrop').on('click', function () {
        $app.removeClass('v2-sidebar-open');
    });

    // Падащи менюта
    $(document).on('click', '.v2-dropdown > .v2-dropdown-toggle', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $dd = $(this).parent();
        var open = $dd.hasClass('open');
        $('.v2-dropdown').removeClass('open');
        if (!open) {
            $dd.addClass('open');
        }
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('.v2-dropdown').length) {
            $('.v2-dropdown').removeClass('open');
        }
        if (!$(e.target).closest('.v2-search').length) {
            $('.v2-search').removeClass('open');
        }
    });

    // Търсене: подсказка в полето и видовете търсене при фокус
    var $search = $('.v2-search');
    if ($search.data('placeholder')) {
        $search.find('input').attr('placeholder', $search.data('placeholder'));
    }

    // Подсказките на браузъра (autocomplete и datalist) скриват падащото меню - последните
    // търсения от datalist-а се показват като част от менюто
    var $searchInput = $search.find('input');
    var $dataList = $('#' + $searchInput.attr('list'));
    $searchInput.attr('autocomplete', 'off').removeAttr('list');
    if ($dataList.find('option').length) {
        var $types = $search.find('.v2-search-types');
        var $recent = $('<div class="v2-search-recent"></div>');
        if ($types.data('recent-title')) {
            $recent.append($('<div class="v2-search-recent-title"></div>').text($types.data('recent-title')));
        }
        $dataList.find('option').slice(0, 6).each(function () {
            $recent.append($('<a href="#"></a>').text($(this).attr('value')));
        });
        $types.append($recent);
        $recent.on('click', 'a', function (e) {
            e.preventDefault();
            $searchInput.val($(this).text());
            var docLink = document.getElementById('modern-doc-search');
            if (docLink) {
                searchInLink(docLink, 'search-input-modern', 'search', false);
            }
        });
    }

    $('.v2-search input').on('focus click', function () {
        var selText = (typeof getSelText == 'function') ? getSelText().trim() : '';
        if (selText && !$(this).val()) {
            $(this).val(selText.substring(0, 32));
        }
        $(this).closest('.v2-search').addClass('open');
    });

    $(document).on('keydown', function (e) {
        if (e.key == 'Escape') {
            $('.v2-search, .v2-dropdown').removeClass('open');
            $app.removeClass('v2-sidebar-open');
        }
        // "/" фокусира търсенето
        if (e.key == '/' && !$(e.target).is('input, textarea, select, [contenteditable]')) {
            e.preventDefault();
            $('.v2-search input').focus();
        }
    });

    // Навигация и отметки (функции от modernTheme.js)
    if (typeof openSubmenus == 'function') openSubmenus();
    if (typeof sidebarAccordeonActions == 'function') sidebarAccordeonActions();
    if (typeof openBookmarkSubmenus == 'function') openBookmarkSubmenus();
    if (typeof sidebarBookmarkActions == 'function') sidebarBookmarkActions();

    $('#nav-panel li a').on('click', function () {
        if (typeof setMenuCookie == 'function') setMenuCookie();
    });

    $(window).focus(function () {
        if (typeof currentMenuInfo != 'undefined' && currentMenuInfo) {
            setCookie('menuInfo', currentMenuInfo);
        }
    });

    // Избраният елемент от менюто да се вижда
    var $selected = $('#nav-panel li.selected > a').first();
    if ($selected.length) {
        var panel = $('#nav-panel')[0];
        var top = $selected.position().top;
        if (top > $(window).height() - 120) {
            panel.scrollTop = top - 120;
        }
    }

    // Панел с Аида: отваря се от потребителското меню, iframe-ът се зарежда при първото отваряне
    var isEmbed = document.documentElement.className.indexOf('v2-embed') > -1;
    var $aida = $('#v2-aida');
    if ($aida.length && !isEmbed) {
        var loadAida = function () {
            var $frame = $aida.find('.v2-aida-frame');
            if (!$frame.attr('src')) {
                $frame.attr('src', $frame.data('src'));
            }
        };
        var setAida = function (open) {
            $app.toggleClass('v2-aida-open', open);
            if (open) loadAida();
            try {
                localStorage.setItem('v2AidaOpen', open ? '1' : '0');
            } catch (e) {}
            setMaxWidth();
        };
        $(document).on('click', '.v2-aida-toggle', function (e) {
            e.preventDefault();
            $('.v2-dropdown').removeClass('open');
            setAida(!$app.hasClass('v2-aida-open'));
        });
        $aida.on('click', '.v2-aida-close', function (e) {
            e.preventDefault();
            setAida(false);
        });
        // Нов разговор: панелът се връща на формата за нов въпрос
        $aida.on('click', '.v2-aida-new', function (e) {
            e.preventDefault();
            var $frame = $aida.find('.v2-aida-frame');
            $frame.attr('src', $frame.data('src'));
        });
        // запомненото отворено състояние се възстановява само на широк екран - на тесен панелът покрива всичко
        try {
            if (!isNarrow() && localStorage.getItem('v2AidaOpen') == '1') {
                setAida(true);
            }
        } catch (e) {}
    }

    // Вграден режим (страница в панела с Аида): линковете извън Аида се отварят в основния прозорец
    if (isEmbed) {
        $(document).on('click', 'a[href]', function () {
            var href = $(this).attr('href') || '';
            if (this.target || href.charAt(0) == '#' || href.indexOf('javascript:') === 0) return;
            if (/\/ai_[A-Za-z]+\//.test(href) || href.indexOf('ai_Dialogs') > -1) return;
            this.target = '_top';
        });
    }

    // Бързо меню с Ctrl+K (от modernTheme.js), без вградения режим - там търсенето би се отворило в панела
    if (!isEmbed && typeof quickMenuActions == 'function') quickMenuActions();

    $(window).smartresize(function () {
        setMaxWidth();
    });

    setMaxWidth();

    if ($('.narrow .alphabet .tab-row .row-holder .tab.selected').length) {
        var scrollLeft = parseInt($('.narrow .alphabet .tab-row .row-holder .tab.selected').offset().left) - 30;
        if (scrollLeft) {
            $('.narrow .alphabet .tab-row .row-holder').scrollLeft(scrollLeft);
        }
    }
}


/**
 * Замества setMaxWidth() от modernTheme.js: ширината на съдържанието
 * се определя от главната колона, а не от "избутващите" менюта.
 */
function setMaxWidth() {
    if ($('body').hasClass('narrow')) {
        $('.folder-cover .scrolling-holder').css('max-width', $(window).width() - 45);
    } else {
        if ($('.single-thread .listTable').length) return;

        $('#packWrapper').css('width', '');
        // Без display:table - иначе блокът се свива до таблицата и филтърът излиза от панела си
        $('.listBlock').css({'max-width': '', 'overflow-x': '', 'display': ''});
        $('.listRows > .listTable > tbody > tr > td:last-child').css('min-width', '');
        $('.document').css('width', '');
        $('.document .scrolling-holder').removeClass('overflow-scroll');

        // Налична ширина за съдържанието: колоната без отстъпите ѝ и без отстъпите/рамката на картата
        var $content = $('.v2-content');
        var $card = $('#packWrapper');
        var contentWidth;
        if ($content.length) {
            contentWidth = $content.width();
            if ($card.length) {
                contentWidth -= ($card.outerWidth() - $card.width());
            }
        } else {
            contentWidth = $(window).width() - 100;
        }
        if (contentWidth < $('.listTable').first().width()) {
            $('#packWrapper').width(contentWidth);
            $('.listBlock').css({
                'max-width': contentWidth,
                'overflow-x': 'auto',
                'display': 'block'
            });
            $('.listRows > .listTable > tbody > tr > td:last-child').css('min-width', 0);
            $('.document').css('width', contentWidth - 3);
            $('.document .scrolling-holder').addClass('overflow-scroll');
        }
    }

    if (typeof scheduleTwoColsFilterModeUpdate == 'function') {
        scheduleTwoColsFilterModeUpdate();
    }
}
