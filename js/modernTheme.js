var currentMenuInfo = getCookie('menuInfo');
var currentBookmarkInfo = getCookie('bookmarkInfo');

function slidebars(){
	initElements();
	openSubmenus();
	openBookmarkSubmenus();
	changePinIcon();
	userMenuActions();
	sidebarAccordeonActions();
	sidebarBookmarkActions();
	quickMenuActions();
	setMaxWidth();
}

/**
 * Създава лентите и задава необходините опции спрямо ширината на страницата
 */
function initElements() {

	if($('.narrow .vertical .formTable').length) {
		$('#main-container').addClass('unbeddedHeader');
	}

	var viewportWidth = $(window).width();

	if(viewportWidth > 600){
		 $('.btn-sidemenu').jPushMenu({closeOnClickOutside: false, closeOnClickInside: false});
	} else {
		$('.btn-sidemenu').jPushMenu();
	}

    if($('#main-container > .tab-control > .tab-row').length == 0) {
        $('#framecontentTop').css('border-bottom', '1px solid #ccc');
    }

    var cookie = getCookie('menuInfo');

    // отваря менютата, спрямо ширината (ако няма инфо в бисквитката)
	if(cookie == null && viewportWidth > 1280 && !isTouchDevice()) {
		$('.btn-menu-left ').click();
		setMaxWidth();
		if(viewportWidth > 1604){
			$('.btn-menu-right ').click();
			setMaxWidth();
		}
	}

	// отваря менютата от бисквитките
	if(cookie && viewportWidth > 700) {
		if(cookie.indexOf('l') != "-1" && !$('.sidemenu-left').hasClass('sidemenu-open')) {
			openSubmenus();
			$('.btn-menu-left ').click();
			setMaxWidth();
		}
		if(cookie.indexOf('r') != "-1" && !$('.sidemenu-right').hasClass('sidemenu-open')) {
			$('.btn-menu-right ').click();
			setMaxWidth();
		}
	}

	// за плавни анимации на менютата
	$('.sidemenu,  #main-container,  .narrow #packWrapper , #framecontentTop, .tab-row').addClass('transition');

    $('.btn-sidemenu').off('click.filterWidth').on('click.filterWidth', function () {
        if ($('body').hasClass('wide')) setMaxWidth();
    });
    // Окончателното място за филтъра е известно едва след анимацията на менютата.
    $('#main-container').off('transitionend.filterWidth').on('transitionend.filterWidth', function (event) {
        if (event.target === this && $('body').hasClass('wide') &&
            /^(margin-left|margin-right|width)$/.test(event.originalEvent.propertyName) &&
            typeof scheduleTwoColsFilterModeUpdate == 'function') {
            scheduleTwoColsFilterModeUpdate();
        }
    });

	// задава динамично ширина на елементи
	if($('body').hasClass('narrow')){
		if(viewportWidth <= 800) {
			setViewportWidth(viewportWidth);
			$(window).smartresize(function(){
				viewportWidth = $(window).width();
	            setViewportWidth(viewportWidth);
	        });
		}
	} else {
		$(window).smartresize(function(){
			setMaxWidth();
        });
	}

	// за всяко кликане на линк, ще променяме бисквитката
	$('#nav-panel li a').on('click', function(e){
		setMenuCookie();
	});

	$(window).focus(function() {
		setCookie('menuInfo', currentMenuInfo);
	});

	if($('.narrow .alphabet .tab-row .row-holder .tab.selected').length) {
		var scrollLeft =  parseInt($('.narrow .alphabet .tab-row .row-holder .tab.selected').offset().left) - 30;
		if(scrollLeft) {
			$('.narrow .alphabet .tab-row .row-holder').scrollLeft( scrollLeft);
		}
	}
}


/**
 * Пренаписване на функция, която извиква подготвянето на setThreadElemWidth и setMaxWidth
 * Може да се комбинира с efae
 */
function render_setThreadElemWidth() {
	setThreadElemWidth();
	setMaxWidth();
}


/**
 * Максимална ширина на елементи в новата вътрешна тема
 */
function setMaxWidth() {
	var viewportWidth = $(window).width();
	if ($('body').hasClass('narrow')) {
		$('.folder-cover .scrolling-holder').css('max-width', viewportWidth - 45);
	} else {
		if($('.single-thread .listTable').length) return;
		// Първо се премахват ограниченията от предишен тесен изглед, за да се измери естествената ширина
		$('#packWrapper').css('width', '');
		$('.listBlock').css({'max-width': '', 'overflow-x': '', 'display': 'table'});
		$('.listRows > .listTable > tbody > tr > td:last-child').css('min-width', '');
		$('.document').css('width', '');
		$('.document .scrolling-holder').removeClass('overflow-scroll');
		var contentWidth = viewportWidth - $('.sidemenu-open').length * $('.sidemenu-open').outerWidth() - 30;
		if(contentWidth < $('.listTable').first().width()){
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

	// Филтърът се проверява след окончателното възстановяване на ширините от темата
	if (typeof scheduleTwoColsFilterModeUpdate == 'function') {
		scheduleTwoColsFilterModeUpdate();
	}
}


/**
 * Задава ширини, които е необходимо да се изчислят, спрямо ширината
 * @param viewportWidth
 */
function setViewportWidth(viewportWidth) {
    $('.narrow .sidemenu-push #framecontentTop').css('width', viewportWidth);
    $('.narrow .sidemenu-push #maincontent > .tab-control > .tab-row').css('width', viewportWidth);
    $('.narrow .sidemenu-push #maincontent').css('width', viewportWidth -1);
}


/**
 * Записваме информацията за състоянието на менютата в бисквитка
 */
function setMenuCookie(){
	var menuState = $(window).width() + ":";

	if($('.sidemenu-left').hasClass('sidemenu-open')){
		menuState += 'l';
	}
	if($('.sidemenu-right').hasClass('sidemenu-open')){
		menuState += "r";
	}

	// ако е над 700пх, записваме кои подменюта са били отворени
	if($(window).width() > 700) {
		var openMenus = '';
		$('#nav-panel > ul > li.open').each(function() {
			if ($(this).attr('data-menuid') != 'undefined')
				openMenus += $(this).attr('data-menuId') + ",";
		});

		var verticalOffset = $('#nav-panel').scrollTop();
		menuState += " " + openMenus +  ":"  + verticalOffset;
	}

	currentMenuInfo = menuState;
	setCookie('menuInfo', menuState);
}

/**
 * Записваме информацията за състоянието на букмарките в бисквитка
 */
function setBookmarkCookie(){
	// На тесен екран остава досегашното състояние
	var bookmarkState = currentBookmarkInfo || '';

	// ако е над 700пх, записваме кои подменюта са били отворени
	if($(window).width() > 700) {
		var openGroups = '';
		$('.ul-group.open').each(function() {
			if ($(this).attr('id') != 'undefined')
				openGroups += $(this).attr('id') + ",";
		});
		bookmarkState = openGroups;
	}

	currentBookmarkInfo = bookmarkState;
	setCookie('bookmarkInfo', bookmarkState);
}


/**
 * кои подменюта трябва да са отворени след зареждане
 */
function openSubmenus() {
	if ($(window).width() < 700) return;

	var menuInfo = getCookie('menuInfo');

    if (menuInfo!==null && menuInfo.length > 1) {
    	var startPos = menuInfo.indexOf(' ');
    	var endPos = menuInfo.lastIndexOf(':');
    	menuScroll = menuInfo.substring(endPos+1);
    	menuInfo = menuInfo.substring(startPos, endPos);
    	menuArray = menuInfo.split(',');

        $.each(menuArray, function( index, value ) {
        	value = parseInt(value);
			if(value) {
				$("li[data-menuid='" + value + "']").addClass('open');
			}
		});
		if(menuScroll){
			$('#nav-panel').scrollTop(menuScroll);
		}
	}

}

/**
 * кои подменюта на отметките трябва да са отворени след зареждане
 */
function openBookmarkSubmenus() {
	if ($(window).width() < 700) return;

	var bookmarkInfo = getCookie('bookmarkInfo');

	if (bookmarkInfo!==null && bookmarkInfo.length > 1) {
		bookmarkArray = bookmarkInfo.split(',');
		$.each(bookmarkArray, function( index, value ) {
			if(value) {
				$('#' + value ).addClass('open');
			}
		});
	}
}


/**
 * състояние на иконката за пинването
 */
function changePinIcon(){
    $('.btn-menu-right').on('click', function(e){
    	if ($('.btn-menu-right').hasClass('menu-active')) {
    		$('.pin').addClass('hidden');
    		$('.pinned').removeClass('hidden');
    	} else {
    		$('.pinned').addClass('hidden');
    		$('.pin').removeClass('hidden');
    	}
	});
}


/**
 * действия за потребителското меню
 */
function userMenuActions() {
	$('body').on('click', function(e){
    	if($(e.target).is('.menu-options') || $(e.target).is('.menu-options > img') ) {
			var marked = getMarkedForSearch();
            var element = $(e.target).parent().find('.menu-holder');
            if ( $(element).css('display') == 'none' ){
                $('.menu-holder').css('display', 'none');
                $(element).css('display', 'table');
            } else {
                $(element).css('display', 'none');
            }

            // При отваряне да се фокусира input полето
            var input = $(e.target).parent().find('.menu-holder > input');
            if (input) {
            	input.focus();
            }
            if (input.is('.search-input-modern:visible')) {
            	searchMarked(input, marked);
            }
    	}
    	else{
            if (!($(e.target).is('.menu-holder > input')) ) {
                $('.menu-holder').hide();
            }
    	}
    });
}


/**
 * Действия на акордеона в меюто
 */
function sidebarAccordeonActions() {
	$('#nav-panel li:not(.open,.selected) ul').css('display', 'none');
	$('#nav-panel li.selected').addClass('open');
	setMenuCookie();

	$("#nav-panel li div").click( function() {
		$(this).parent().toggleClass('open');
		$(this).parent().find('ul').slideToggle(
            function () {
                if($(this).parent().hasClass('open')) {
                    var scrollTo = $(this).parent().find('ul li:last');
                    if (scrollTo.offset().top + $(this).parent().height()> $(window).height() + $('#nav-panel').scrollTop()){
                        var position = $('#nav-panel').scrollTop() + $(this).height();
                        $('#nav-panel').animate({
                            scrollTop:  position
                        }, 500)
                    }
                }
            }
        );
		setMenuCookie();
	});
}


/**
 * Действия на акордеона в меюто
 */
function sidebarBookmarkActions() {
	$('.ul-group:not(.open) ul').css('display', 'none');

	$(".ul-group .bookmark-group").click( function() {
		$(this).parent().toggleClass('open');
		$(this).parent().find('ul').slideToggle();
		setBookmarkCookie();
	});
}


/**
 * Маркираният в страницата текст, ако става за търсене - на един ред, от 3 до 14 символа
 */
function getMarkedForSearch() {
	var text = getSelText().trim();

	return text.length >= 3 && text.length < 15 && !/[\r\n]/.test(text) ? text : '';
}


/**
 * Попълва маркирания текст в търсенето и го търси
 */
function searchMarked(input, text) {
	if (text) input.val(text).trigger('input');
}


/**
 * Бързо търсене: докато се пише в търсенето, най-отдолу излизат намерените менюта, табове и класове.
 * Enter търси в документите, а стрелка надолу отива на най-близкото до търсеното меню
 */
function quickMenuActions() {
	var texts = $('#quick-menu-texts');
	var input = $('.search-input-modern').first();
	var holder = input.closest('.v2-search, .menu-holder');
	if (!texts.length || !holder.length) return;

	var minLetters = 3, maxRows = 3;
	var key = texts.attr('data-key');
	var classesUrl = texts.attr('data-classes-url');
	var isV2 = holder.is('.v2-search');
	var datalist = input.attr('list');
	var docs = $('#modern-doc-search');
	var section = $('<div class="quick-search"></div>').appendTo(isV2 ? holder.find('.v2-search-types') : holder);
	var classes = {}, moved = false, searched = '', best, returnTo, timer, tabs, loading;

	// На мобилен няма клавиатура - клавишът не се показва
	if (key != 'none' && !$('body').hasClass('narrow')) {
		var title = texts.attr('data-search') + ' ' + key;
		input.attr({placeholder: title, title: title});
		if (!isV2) holder.closest('.menu-options').attr('title', title);
	}

	// Enter се обработва тук, за да отваря избрания ред
	input.attr('autocomplete', 'off').removeAttr('onkeyup').on('focus', function() {
		if (getText() != searched) reset();
	}).on('input', function() {
		moved = false;
		if (getText()) loadTabs();
		loadClasses();
		render();
	}).on('keydown', function(e) {
		if (e.originalEvent.isComposing) return;
		var rows = holder.find('a:visible');
		var index = rows.index(rows.filter('.selected'));
		if (e.key == 'ArrowDown' || (e.key == 'ArrowUp' && index != -1)) {
			// Без въведен текст стрелките са за подсказките на браузъра
			if (!getText() && input.attr('list')) return;
			e.preventDefault();
			if (!moved && best && e.key == 'ArrowDown') {
				select($(best));
			} else {
				select(rows.eq((index + (e.key == 'ArrowDown' ? 1 : -1)) % rows.length));
			}
			moved = true;
		} else if (e.key == 'Enter') {
			e.preventDefault();
			if (index != -1) {
				rows[index].click();
			} else if (getText()) {
				docs.click();
			}
		} else if (e.key == 'Escape' && !e.isDefaultPrevented()) {
			e.preventDefault();
			close();
		}
	});

	// Останалото от предишно търсене не се търси, докато не се пише
	function reset() {
		moved = false;
		best = null;
		searched = '';
		section.empty();
		select($());
		holder.removeClass('quick-typing quick-found');
		if (datalist && !isV2) input.attr('list', datalist);
	}

	function getText() {
		return input.val().trim();
	}

	// Думите от търсеното. Манипулаторите (#Inv123) се отварят от търсенето в документите
	function getWords() {
		var text = getText().toLowerCase();
		return text.length < minLetters || text.charAt(0) == '#' ? [] : split(text);
	}

	function split(text) {
		return text.toLowerCase().split(/[^\p{L}\p{N}]+/u).filter(Boolean);
	}

	function select(row) {
		holder.find('a.selected').removeClass('selected');
		if (row.length) {
			row.addClass('selected');
			row[0].scrollIntoView({block: 'nearest'});
		}
	}

	// Табовете ги няма в страницата, затова се теглят веднъж, при първото писане
	function loadTabs() {
		if (tabs || loading) return;
		loading = true;
		$.ajax({url: texts.attr('data-tabs-url'), dataType: 'json'}).done(function(res) {
			tabs = res;
		}).always(function() {
			loading = false;
			render();
		});
	}

	// Класовете се търсят на сървъра след кратка пауза в писането
	function loadClasses() {
		clearTimeout(timer);
		var query = getWords().join(' ');
		if (!classesUrl || !query || classes[query]) return;
		timer = setTimeout(function() {
			$.ajax({url: classesUrl, data: {q: query}, dataType: 'json'}).done(function(res) {
				classes[query] = res;
				if (query == getWords().join(' ')) render();
			});
		}, 300);
	}

	/**
	 * Намерените менюта и табове - първо тези, чието име започва с търсеното, после менютата преди табовете
	 */
	function findMenus(words) {
		var found = [];

		function add(item, path) {
			var parts = split(path + ' ' + item.title);
			var ok = words.every(function(word) {
				return parts.some(function(part) { return part.indexOf(word) == 0; });
			});
			if (!ok) return;
			var names = split(item.title);
			item.path = path;
			// 0 - името започва с търсеното, 1 - съдържа го, 2 - съвпадението е в пътя до него
			item.score = (names[0] || '').indexOf(words[0]) == 0 ? 0 :
				(names.some(function(name) { return name.indexOf(words[0]) == 0; }) ? 1 : 2);
			found.push(item);
		}

		$('#nav-panel .submenuBlock').each(function() {
			var name = $(this).siblings('div').text().trim();
			$(this).find('a').each(function() {
				var title = $(this).text().trim();
				var url = $(this).attr('href');
				add({href: url, title: title, cls: 'quick-search-menu'}, name);
				$.each((tabs && tabs[url]) || [], function() {
					if (this.url == url && this.title == title) return;
					add({href: this.url, title: this.title, cls: 'quick-search-tab'}, name + ' > ' + title);
				});
			});
		});

		return found.sort(function(a, b) {
			return a.score - b.score || (a.cls > b.cls ? 1 : (a.cls < b.cls ? -1 : 0));
		});
	}

	// Списъкът може да е адресиран и без действие
	function getListUrl(url) {
		return url.toLowerCase().replace(/\/(list|default)?\/?$/, '');
	}

	function addRow(item) {
		return $('<a></a>').attr('href', item.href).addClass(item.cls)
			.append($('<span></span>').text(item.title), $('<small></small>').text(item.path))
			.appendTo(section);
	}

	function addTitle(text) {
		$('<div class="quick-search-title"></div>').text(text).appendTo(section);
	}

	function render() {
		var text = searched = getText();
		var words = getWords();
		// Избраният със стрелките ред се запазва, когато резултатите дойдат след това
		var current = moved ? holder.find('a.selected').attr('href') : null;

		holder.toggleClass('quick-typing', !!text).toggleClass('quick-found', !!words.length);
		// Подсказките на браузъра биха закрили резултатите
		if (datalist && !isV2) input.attr('list', words.length ? null : datalist);

		// Най-близкото до търсеното - може да е таб, въпреки че менютата са по-нагоре
		best = null;
		section.empty();
		if (words.length) {
			var menus = findMenus(words);
			var shown = {};
			menus = menus.filter(function(item) {
				shown[item.cls] = (shown[item.cls] || 0) + 1;
				return shown[item.cls] <= maxRows;
			});
			var urls = menus.map(function(item) { return getListUrl(item.href); });
			// Клас, който води към вече показан таб, не се повтаря
			var found = (classes[words.join(' ')] || []).filter(function(item) {
				return urls.indexOf(getListUrl(item.url)) == -1;
			}).slice(0, maxRows);

			$.each({menus: 'quick-search-menu', tabs: 'quick-search-tab'}, function(name, cls) {
				var items = menus.filter(function(item) { return item.cls == cls; });
				if (items.length) addTitle(texts.attr('data-' + name));
				$.each(items, function() {
					var row = addRow(this);
					if (this == menus[0]) best = row;
				});
			});
			if (loading && !menus.length && !found.length) {
				$('<div class="quick-search-empty"></div>').text(texts.attr('data-loading')).appendTo(section);
			}
			if (found.length) addTitle(texts.attr('data-classes'));
			$.each(found, function() {
				addRow({href: this.url, title: this.name, path: this.title, cls: 'quick-search-class'});
			});
		}

		var row = $();
		if (current) row = holder.find('a').filter(function() { return $(this).attr('href') == current; }).first();
		best = best || section.children('a')[0];
		if (!row.length && text) row = docs;
		select(row);
	}

	function isOpen() {
		return isV2 ? holder.hasClass('open') : holder.is(':visible');
	}

	function open() {
		returnTo = document.activeElement;
		var marked = getMarkedForSearch();
		$('.menu-holder').hide();
		if (isV2) {
			v2CloseDropdowns();
			holder.addClass('open');
		} else {
			holder.css('display', 'table');
		}
		input.trigger('focus');
		reset();
		searchMarked(input, marked);
		// С клавиша текстът е избран - Enter го търси, а писането го заменя
		input[0].select();
	}

	function close() {
		if (isV2) {
			holder.removeClass('open');
		} else {
			holder.hide();
		}
		input.trigger('blur');
		if (returnTo && returnTo != input[0]) returnTo.focus();
		returnTo = null;
	}

	$(document).off('keydown.quickMenu').on('keydown.quickMenu', function(e) {
		// Ако редактор вече е използвал комбинацията (напр. за линк), остава за него
		if (key == 'none' || e.isDefaultPrevented() || getHotkey(e.originalEvent) != key) return;

		e.preventDefault();
		if (isOpen()) {
			close();
		} else {
			open();
		}
	});
}


/**
 * Оправаря текущия таб в мобилния портал
 * @param lastNotifyTime
 */
function openNewCurrentTab(lastNotifyTime){
	if(!$('body').hasClass('modern-theme') || $('body').hasClass('wide')) return;

	// взимаме данните за портала в бисквитката
	var portalTabs = getCookie('newPortalTabs');
	var $tabs = $('.swipe-tabs .swipe-tab');
	var current = $tabs.filter(function () {
		return this.id === portalTabs;
	}).first();
	var lastLoggedNotification = getCookie('notifyTime');

	var fromBell = window.location.hash === '#notificationsPortal' && $('body').hasClass('modern-v2');
	if (fromBell || (typeof lastLoggedNotification !== 'undefined' && lastLoggedNotification < lastNotifyTime)) {
		current = $tabs.filter('.bgerp_drivers_Notifications').first();
	}
	if (!current.length) {
		// първия таб да е активен
		current = $tabs.first();
	}
	if (!current.length) return;
	if(current.hasClass('bgerp_drivers_Notifications')) {
		setCookie('notifyTime', lastNotifyTime);
		// Камбанката избира таба еднократно. При презареждане важи последният избор.
		if (fromBell) {
			history.replaceState(history.state, '', location.pathname + location.search);
		}
	}

	var id = $(current).attr('id');
	setCookie('newPortalTabs', id);



	prepareTabs(current, lastNotifyTime);
}


/**
 * подготвя табовете в мобилен
 */
function prepareTabs(currentTab, lastNotifyTime){

	var $swipeTabsContainer = $('.swipe-tabs'),
		$swipeTabs = $('.swipe-tab'),
		$swipeTabsContentContainer = $('.swipe-tabs-container'),
		currentIndex = 0,
		activeTabClassName = 'active-tab';

	$swipeTabsContainer.on('init', function(event, slick) {
		$swipeTabsContentContainer.removeClass('invisible');
		$swipeTabsContainer.removeClass('invisible');

		currentIndex = slick.getCurrent();
		$swipeTabs.removeClass(activeTabClassName);
		$('.swipe-tab[data-index=' + currentIndex + ']').addClass(activeTabClassName);
	});

	var indexNum = parseInt(currentTab.attr('data-index'), 10);
	if (isNaN(indexNum) || indexNum < 0 || indexNum >= $swipeTabs.length) {
		indexNum = 0;
	}

	$swipeTabsContainer.slick({
		rows: 0,
		slidesToShow: 2.4,
		waitForAnimate: false,
		slidesToScroll: 1,
		arrows: false,
		infinite: false,
		swipeToSlide: true,
		touchThreshold: 10,
		initialSlide: indexNum
	});

	$swipeTabsContentContainer.slick({
		rows: 0,
		asNavFor: $swipeTabsContainer,
		waitForAnimate: false,
		slidesToShow: 1,
		slidesToScroll: 1,
		arrows: false,
		infinite: false,
		adaptiveHeight: true,
		swipeToSlide: true,
		draggable: false,
		touchThreshold: 10,
		initialSlide: indexNum
	});


	$swipeTabs.on('click', function(event) {
		// след влачене с мишка браузърът изпраща и клик върху таба под нея
		if (event.originalEvent && $swipeTabsContainer.slick('getSlick').shouldClick === false) return;

		// gets index of clicked tab
		currentIndex = $(this).data('index');
		$swipeTabs.removeClass(activeTabClassName);
		$('.swipe-tab[data-index=' + currentIndex +']').addClass(activeTabClassName);
		$swipeTabsContainer.slick('slickGoTo', currentIndex);
		$swipeTabsContentContainer.slick('slickGoTo', currentIndex);
	});

	//initializes slick navigation tabs swipe handler
	$swipeTabsContentContainer.on('swipe', function(event, slick, direction) {
		currentIndex = $(this).slick('slickCurrentSlide');
		$swipeTabs.removeClass(activeTabClassName);
		$('.swipe-tab[data-index=' + currentIndex + ']').addClass(activeTabClassName);


	});

	// след смяна на таба да запишем в бискритката последния таб
	$swipeTabsContentContainer.on('afterChange', function(event, slick, direction) {
		currentIndex = $(this).slick('slickCurrentSlide');

		var el = $(".swipe-tab[data-index='" + currentIndex + "']");
		$swipeTabs.removeClass(activeTabClassName);
		el.addClass(activeTabClassName);
		if(el.hasClass('bgerp_drivers_Notifications')) {
			setCookie('notifyTime', lastNotifyTime);
		}
		setCookie('newPortalTabs', el.attr('id'));
	});
}

/**
 * Скролира listTable, ако е необходимо
 */
function scrollLongListTable() {
    if ($('body').hasClass('wide') && !$('.listBlock').hasClass('doc_Containers')) {
        var winWidth = parseInt($('#maincontent').width()) - 45;
        var tableWidth = parseInt($('.listBlock .listTable').width());
        if (winWidth < tableWidth) {
            $('.listBlock .listRows').addClass('overflow-scroll');
            $('.main-container').css('display', 'block');
            $('.listBlock').css('display', 'block');
        }
    }
}

/**
 * Скролиране до елемента с id
 * */
function scrollToElem(docId) {
	$('html, body').animate({
        scrollTop: $("#" + docId).offset().top - $(window).height() + $(this).height() - 75
    }, 500);
}

/**
 * Скролиране до елемента с #
 * */
function scrollToHash(){
	var hash = window.location.hash;
	hash = clearHashStr(hash);
	
	if($(hash).length) {
        setTimeout(function() {
			var scrollTo = parseInt($(hash).offset().top) - 70;
			if (scrollTo < 400) {
				scrollTo = 0;
			}
			
			$('html, body').scrollTop(scrollTo);
		}, 1);
	}
}

/**
 * При touch устройства, махаме скалирането
 */
function disableScale() {
    if (isTouchDevice()) {
        $('meta[name=viewport]').remove();
        $('head').append('<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">');
    }
}


/**
 *
 * @param obj
 * @param inputClassName
 * @param fieldName
 */
function searchInLink(obj, inputClassName, fieldName, haveGet)
{
	var inputVal = $('.' + inputClassName).val();
	if (inputVal) {

		var amp = '&';
		if (!haveGet) {
			amp = '?';
		}

		window.location.href = obj.href + amp + fieldName + '=' + encodeURIComponent(inputVal) + '&force=force';

		return false;
	}
}


/**
 * При натискане на ентер симулира натискане на линка
 *
 * @param obj
 */
function onSearchEnter(obj, id, inp)
{
	if (obj.keyCode == 13) {
		if (!inp || (inp && $(inp).val().trim())) {
			$('#' + id).click();
		}
    }
}
