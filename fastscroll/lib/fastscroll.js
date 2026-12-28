/**
 * Скролиране надолу и нагоре
 */
function fastScroll(hideAfterSec, activateRatio, topLabel, bottomLabel)
{
	var bodyHeight = $(document).height();
	var screenHeight = $(window).height();
    var hideAfterMilisec = hideAfterSec * 1000;
	if ($('.scroll-btn-container').length) return;
	if(bodyHeight / screenHeight > activateRatio){
        var buttons = $('<div class="scroll-btn-container"></div>');
        var topButton = $('<button type="button" id="scroll-to-top"></button>')
            .attr({'aria-label': topLabel || 'Scroll to top', title: topLabel || 'Scroll to top'}).appendTo(buttons);
        var bottomButton = $('<button type="button" id="scroll-to-bottom"></button>')
            .attr({'aria-label': bottomLabel || 'Scroll to bottom', title: bottomLabel || 'Scroll to bottom'}).appendTo(buttons);
        if($("#main-container").length && !$('.narrow .vertical .formTable').length){
            $("#main-container").append(buttons);
        } else if ( $(".background-holder").length) {
            $(".background-holder").css('position', 'relative');
            $(".background-holder").append(buttons);
        } else {
            return;
        }

		topButton.on('click', function(){
			$("html, body").animate({ 
				scrollTop: 0 
				}, 500);
			return false;
	     });
		
		bottomButton.on('click', function(){
			$("html,body").animate({ 
				scrollTop: $(document).height()  
				}, 500 );
			return false;
	     });
		
        var scrollTimeout;
        $(window).on('scroll.fastscroll resize.fastscroll', function(event) {
            if (event.type === 'resize' && !scrollTimeout) return;

            bodyHeight = $(document).height();
            screenHeight = $(window).height();
            var scrollTop = $(window).scrollTop();
            var remaining = bodyHeight - screenHeight - scrollTop;
            var active = bodyHeight > screenHeight * activateRatio;

            // Стрелка има само ако в съответната посока остава поне един цял екран.
            var showTop = active && scrollTop >= screenHeight;
            var showBottom = active && remaining >= screenHeight;
            topButton.stop(true, true).toggle(showTop);
            bottomButton.stop(true, true).toggle(showBottom);

            if (event.type === 'resize') return;
            clearTimeout(scrollTimeout);
            scrollTimeout = setTimeout(function() {
                scrollTimeout = null;
                topButton.add(bottomButton).stop(true, true).fadeOut('fast');
            }, hideAfterMilisec);

            if ($('.toast-item-wrapper').length) {
                $('.toast-type-success, .toast-type-notice').parent().fadeOut('slow');
            }
        });
	}
}
