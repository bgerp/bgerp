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
			var selText = getSelText().trim();
			if (selText) {
				$('.search-input-modern').val(selText.substring(0,32));
			}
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
 * Бързо меню с Ctrl+K: дърво от лявото меню и табовете под него
 */
function quickMenuActions() {
	var texts = $('#quick-menu-texts');
	if (!texts.length || !window.HTMLDialogElement) return;

	var dialog, input, list, tabs, loading, moved;

	function build() {
		input = $('<input type="text" class="quick-menu-input" autocomplete="off" spellcheck="false" role="combobox" aria-expanded="true" aria-controls="quick-menu-list">')
			.attr({placeholder: texts.attr('data-placeholder'), 'aria-label': texts.attr('data-placeholder')});
		list = $('<div id="quick-menu-list" role="listbox"></div>');
		dialog = $('<dialog id="quick-menu"></dialog>').append(input, list).appendTo('body');

		input.on('input', function() {
			moved = false;
			if (input.val().trim()) loadTabs();
			render();
		}).on('keydown', function(e) {
			if (e.originalEvent.isComposing) return;
			if (e.key == 'ArrowDown' || e.key == 'ArrowUp') {
				e.preventDefault();
				moved = true;
				var rows = list.children('a');
				var index = rows.index(rows.filter('.selected')) + (e.key == 'ArrowDown' ? 1 : -1);
				select(rows.eq(index % rows.length));
			} else if (e.key == 'Enter') {
				e.preventDefault();
				var row = list.children('a.selected')[0];
				if (row) row.click();
			}
		});
		// Цел е самият dialog само при клик извън съдържанието му
		dialog.on('click', function(e) {
			if (e.target === this) this.close();
		});
	}

	function select(row) {
		list.children('a').removeClass('selected').attr('aria-selected', 'false');
		if (!row.length) {
			input.removeAttr('aria-activedescendant');
			return;
		}
		row.addClass('selected').attr('aria-selected', 'true');
		input.attr('aria-activedescendant', row.attr('id'));
		row[0].scrollIntoView({block: 'nearest'});
	}

	// Табовете ги няма в страницата, затова се теглят веднъж, при първото писане
	function loadTabs() {
		if (tabs || loading) return;
		loading = true;
		$.ajax({url: texts.attr('data-tabs-url'), dataType: 'json'}).done(function(res) {
			tabs = res;
		}).always(function() {
			loading = false;
			if (dialog[0].open && input.val().trim()) render();
		});
	}

	function addRow(item) {
		return $('<a role="option" tabindex="-1"></a>')
			.attr({href: item.href, id: 'quick-menu-row-' + list.children('a').length, 'aria-label': item.path})
			.addClass(item.cls)
			.append($('<span></span>').text(item.title))
			.appendTo(list);
	}

	/**
	 * Групите с намерените в тях менюта и табове, най-близките до търсеното са първи
	 */
	function find(query) {
		var words = query.split(/\s+/);
		var groups = [];

		function matches(path) {
			path = path.toLowerCase();
			return words.every(function(word) { return path.indexOf(word) != -1; });
		}

		// 0 - име, което започва с търсеното, 1 - съдържа го, 2 - съвпадението е в пътя до него
		function getScore(title) {
			return Math.min.apply(null, title.toLowerCase().split(' > ').map(function(name) {
				var pos = name.indexOf(query);
				return pos == 0 ? 0 : (pos > 0 ? 1 : 2);
			}));
		}

		$('#nav-panel .submenuBlock').each(function() {
			var name = $(this).siblings('div').text().trim();
			var group = {title: name, score: getScore(name), items: []};

			$(this).find('a').each(function() {
				var link = this;
				var title = $(link).text().trim();
				var path = name + ' > ' + title;
				var url = $(link).attr('href');
				var found = [];

				// Без търсене се показват само менютата
				$.each((query && tabs && tabs[url]) || [], function() {
					var tabPath = path + ' > ' + this.title;
					if ((this.url == url && this.title == title) || !matches(tabPath)) return;
					found.push({href: this.url, title: this.title, path: tabPath, score: getScore(this.title), cls: 'quick-menu-tab'});
				});
				if (!found.length && !matches(path)) return;

				group.items.push({href: url, title: title, path: path, score: getScore(title), cls: 'quick-menu-item'});
				group.items = group.items.concat(found);
			});
			if (!group.items.length) return;

			$.each(group.items, function() {
				group.score = Math.min(group.score, this.score);
			});
			groups.push(group);
		});

		return groups.sort(function(a, b) { return a.score - b.score; });
	}

	function render() {
		var text = input.val().trim();
		var groups = find(text.toLowerCase());
		// Избраният със стрелките ред се запазва, когато табовете дойдат след това
		var current = moved ? list.children('a.selected').attr('href') : null;
		var best, bestScore = 3;

		list.empty();
		$.each(groups, function() {
			$('<div class="quick-menu-group" role="presentation"></div>').text(this.title).appendTo(list);
			$.each(this.items, function() {
				var row = addRow(this);
				var score = current && this.href == current ? -1 : this.score;
				if (score < bestScore) {
					best = row;
					bestScore = score;
				}
			});
		});
		if (!groups.length) {
			$('<div class="quick-menu-empty"></div>').text(texts.attr(loading ? 'data-loading' : 'data-empty')).appendTo(list);
		}

		var docs = $('#modern-doc-search')[0];
		if (text && docs) {
			var row = addRow({href: docs.href, title: text, path: texts.attr('data-docs') + ': ' + text, cls: 'quick-menu-docs'})
				.append($('<small></small>').text(texts.attr('data-docs')))
				.on('click', function() {
					return searchInLink(this, 'quick-menu-input', 'search', false);
				});
			// Търсенето е тежка заявка, затова не се избира само, а със стрелките или с клик
			if (current && current == docs.href) best = row;
		}

		list.scrollTop(0);
		select(best || $());
	}

	$(document).off('keydown.quickMenu').on('keydown.quickMenu', function(e) {
		// Физическият клавиш, за да работи и на кирилица
		if (e.originalEvent.code != 'KeyK' || !(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey) return;
		// В текстовите редактори комбинацията има друго значение
		if ($(e.target).is('textarea') || e.target.isContentEditable) return;

		e.preventDefault();
		if (!dialog) build();
		if (dialog[0].open) {
			dialog[0].close();
			return;
		}
		input.val('');
		moved = false;
		dialog[0].showModal();
		render();
		input.trigger('focus');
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

	if(typeof lastLoggedNotification !== 'undefined' && lastLoggedNotification < lastNotifyTime) {
		current = $tabs.filter('.bgerp_drivers_Notifications').first();
	}
	if (!current.length) {
		// първия таб да е активен
		current = $tabs.first();
	}
	if (!current.length) return;
	if(current.hasClass('bgerp_drivers_Notifications')) {
		setCookie('notifyTime', lastNotifyTime);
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
