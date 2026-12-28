// При обновяване на Euro-Office опресняваме само вече кешираните български менюта.
self.addEventListener('activate', event => {
    const editors = ['spreadsheeteditor', 'presentationeditor', 'pdfeditor'];
    event.waitUntil(Promise.allSettled(editors.map(async editor => {
        const url = new URL('web-apps/apps/' + editor + '/main/locale/bg.json', self.registration.scope);
        const cache = await caches.open(g_cacheName);
        if (await cache.match(url)) await cache.add(new Request(url, {cache: 'reload'}));
    })));
});
