function portalSearch() {
	var narrow = document.body.classList.contains('narrow');
	$('.portal-filter').each(function () {
		var field = this.querySelector('.hFormField');
		var input = field && field.querySelector('input');
		var button = this.querySelector('.SearchBtnPortal');
		if (!input || !button || this.dataset.portalSearch) return;
		this.dataset.portalSearch = '1';

		function show(open) {
			$(field).toggle(open);
			button.setAttribute('aria-expanded', String(open));
		}

		if (!narrow) show(!!input.value.trim() || input === document.activeElement);

		// Един и същ път за лупата и Enter. Празна заявка има смисъл само за изчистване.
		$(this).on('submit', function (e) {
			input.value = input.value.trim();
			if (input.value || input.defaultValue.trim()) return;
			e.preventDefault();
			if (narrow) return;
			var open = field.style.display === 'none';
			show(open);
			(open ? input : button).focus();
		});

		$(input).on('keydown', function (e) {
			if (e.key !== 'Escape') return;
			e.preventDefault();
			input.value = input.defaultValue;
			if (!narrow && !input.value) {
				show(false);
				button.focus();
			}
		});
	});
}

function render_portalSearch() {
	portalSearch();
}
