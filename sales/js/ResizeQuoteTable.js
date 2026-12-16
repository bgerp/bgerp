function resizeQuoteTable() {
    $('td[id^=product-row]').each(function () {
        if (this.rowSpan < 2 || this.quoteRowsObserver) return;

        var product = $(this);
        var rows = product.closest('table').find('td.' + this.id);
        function fitRows() {
            // Махаме предишната височина, за да може описанието и да се свива.
            rows.css('height', '');
            rows.outerHeight(product.outerHeight() / rows.length);
        }

        // Наблюдаваме само съдържанието. Височината на самата клетка зависи и от редовете с цените.
        var description = product.children('.dealProductDescription')[0];
        if (description && window.ResizeObserver) {
            this.quoteRowsObserver = new ResizeObserver(fitRows);
            this.quoteRowsObserver.observe(description);
        } else {
            fitRows();
        }
    });
}

function render_resizeQuoteTable() {
    resizeQuoteTable();
}
