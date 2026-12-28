function tooltipCustom(closeUrl){
	if($('.tooltip-button').length){
		$('.tooltip-button').css("display","inline");
		var checkVisibility = $('.tooltip-text');
		if(checkVisibility.hasClass('show-tooltip')){
			$('.tooltip-text').css("display","block");
		}
	
		var positionHelp = setArrowPosition;
		var button = $('.modern-v2 .tab-row .tooltip-button');
		if (button.length && checkVisibility.length) {
			// Панелът е широк колкото съдържанието. Стрелката следва центъра на „?“.
			var arrow = checkVisibility.children('.tooltip-arrow');
			positionHelp = function () {
				var icon = button[0].getBoundingClientRect();
				var panel = checkVisibility[0].getBoundingClientRect();
				var center = icon.left + icon.width / 2 - panel.left;
				arrow.css('left', center).toggle(center > 14 && center < panel.width - 14);
			};

			// Основните табове и минитабовете се превъртат в различни контейнери.
			button.parents('.tab-row, .row-holder').on('scroll', positionHelp);
			if (window.ResizeObserver) {
				new ResizeObserver(positionHelp).observe(button.closest('.tab-row')[0]);
			} else {
				$(window).on('resize', positionHelp);
			}
		} else {
			setTooltipMaxWidth();
			$(window).on('resize', function () {
				setArrowPosition();
				setTooltipMaxWidth();
			});
		}
		positionHelp();

		//при клик на бутона, да се скрива и показва инфото и да се изчисли позицията на стрелката
		 $('.tooltip-button').click(function(e) {
		     $('.tooltip-text').fadeToggle("slow");
		     positionHelp();
		     e.stopPropagation();
		 });
		
		//при клик на `x` да се скрива тултипа
		 $('.close-tooltip').click(function() {
			 			 
			 $('.tooltip-text').fadeOut("slow");
			 $.get(closeUrl);
		 });
		 
	}
}

function setTooltipMaxWidth(){
	var tooltip = $('.tooltip-button');
	var mwidth = tooltip.offset().left;
	if(mwidth > 700){
		$('.tooltip-text').css('maxWidth', mwidth);
	}
}

function setArrowPosition(){
	
	var leftOffet = $('.tooltip-button').offset().left;
	var leftOffetBlock = $('.tooltip-text').offset().left;
	
	//заради разликата в големината на картинката в двата изгледа
	var offset = 2;
	if($('body').hasClass('narrow')) {
		offset=2;
	}
	
	leftOffet = parseInt(leftOffet) - parseInt(leftOffetBlock) - offset;
	$('.tooltip-arrow').css("left",leftOffet ) ;
	
}
