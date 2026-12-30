// Run with Node.js, playwright-core and CHROMIUM_PATH. No application or data needed.
const {test} = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright-core');

test('Modern file actions and confirmation from a toolbar menu', async () => {
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH});
    try {
        const action = label => `<input type="button" class="button" value="${label}">`;
        for (const width of [320, 390, 1200]) {
            const page = await browser.newPage({viewport: {width, height: 640}});
            page.setDefaultTimeout(3000);
            await page.route('**/*', route => route.abort());
            await page.setContent(`<!doctype html><html class="v2-dark">
                <body class="modern-theme modern-v2 ${width < 600 ? 'narrow' : 'wide'}">
                <div class="toolbar"><div class="toolbar-first">
                    <input type="button" class="button more-btn arrowDown">
                    <div class="modal-toolbar twoColsContext">
                        <span class="context-column">
                            ${['Детайли', 'Вграждане', 'Препращане', 'Експорт', 'Печат', 'Статус'].map(action).join('')}
                            <input type="button" class="button fright" id="btnDelete123" value="Оттегляне"
                                onclick="if (!efConfirmClick(event, this, 'Continue?')) return false; window.calls++;">
                        </span>
                        <span class="context-column sideBorder">
                            ${['Всички', 'Логове', 'Правило', 'Отписване ЦЕ', 'Пренасочване', 'Промяна на папката'].map(action).join('')}
                        </span>
                    </div>
                </div></div>
                <span class="fileHolder"><a class="ajaxContext" data-id="fileActions" href="#">File</a></span>`);
            for (const file of ['css/common.css', 'css/modern-v2.css', 'context/1.4.0/contextMenu.css']) {
                await page.addStyleTag({path: path.resolve(__dirname, '../..', file)});
            }
            await page.addStyleTag({content: '* { transition: none !important }'});
            for (const file of ['jquery/3.7.1/jquery.min.js', 'js/efCommon.js', 'context/1.4.0/contextMenu.js']) {
                await page.addScriptTag({path: path.resolve(__dirname, '../..', file)});
            }
            await page.evaluate(() => {
                window.calls = 0;
                const ajax = {};
                window.getEfae = () => ajax;
                prepareContextMenu();
                getContextMenuFromAjax();
            });
            for (const answer of ['cancel', 'ok']) {
                if (answer === 'ok') {
                    await page.locator('.sideBorder input').last().evaluate(el => el.style.display = 'none');
                }
                await page.locator('.more-btn').click();
                if (width < 600) {
                    const menu = page.locator('.twoColsContext');
                    const bounds = await menu.boundingBox();
                    assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width);
                    assert.ok(await menu.evaluate(el => el.scrollHeight === el.clientHeight));
                    const buttons = await menu.locator('.button:visible').evaluateAll(elements => elements.map(el => {
                        const {x, y, bottom} = el.getBoundingClientRect();
                        const second = el.parentElement.classList.contains('sideBorder');
                        return {id: el.id, second, x, y, bottom, clipped: el.scrollWidth > el.clientWidth || el.scrollHeight > el.clientHeight};
                    }));
                    const columns = new Set(buttons.map(b => b.x));
                    assert.equal(columns.size, 2);
                    assert.equal(new Set(buttons.map(b => b.y)).size, answer === 'cancel' ? 7 : 6);
                    assert.ok(!buttons.some(b => b.clipped));
                    const reject = buttons.find(b => b.id === 'btnDelete123');
                    for (const button of buttons) {
                        assert.equal(button.x, button.second || button === reject ? Math.max(...columns) : Math.min(...columns),
                            'Each action keeps its assigned column except for the bottom-right reject button');
                    }
                    assert.equal(reject.bottom, Math.max(...buttons.map(b => b.bottom)));
                } else {
                    assert.equal(await page.locator('.iw-two-columns').count(), 0);
                }
                await page.locator('#btnDelete123').click();
                assert.equal(await page.locator('.iw-dropdown-open').count(), 0);
                assert.equal(await page.evaluate(() => getEfae().waitPeriodicAjaxCall), 0);
                await page.locator('.ef-confirm-' + answer).click();
                assert.equal(await page.evaluate(() => window.calls), answer === 'ok' ? 1 : 0);
            }

            if (width < 600) {
                const menu = page.locator('.twoColsContext');
                // A toolbar can also hide all actions in the second group.
                await menu.locator('.sideBorder input').evaluateAll(elements => elements.forEach(el => el.style.display = 'none'));
                await page.locator('.more-btn').click();
                assert.equal(await menu.locator('.button:visible').count(), 7);
                assert.ok((await menu.boundingBox()).width < 280);
                await page.keyboard.press('Escape');

                // Company cards have only ROW2, even though the menu is called twoColsContext.
                await menu.evaluate((el, actions) => {
                    el.querySelector('.sideBorder').remove();
                    el.querySelector('.context-column').innerHTML = actions;
                }, ['Превод', 'Вграждане', 'Печат', 'Закриване'].map(action).join(''));
                await page.locator('.more-btn').click();
                const positions = await menu.locator('.button:visible').evaluateAll(elements =>
                    elements.map(el => el.getBoundingClientRect().x));
                assert.equal(positions.length, 4);
                assert.equal(new Set(positions).size, 1);
                assert.ok((await menu.boundingBox()).width < 280);
                await page.keyboard.press('Escape');
            }

            // The menu opens near the edge before its actions arrive.
            await page.evaluate(() => $('.ajaxContext').trigger($.Event('contextmenu', {
                clientX: innerWidth - 10, clientY: innerHeight - 10
            })));
            await page.evaluate(() => {
                $('#fileActions').html('<a class="button linkWithIcon" href="#">Download 2.51 MB</a>'.repeat(6));
            });
            await page.waitForFunction(() => {
                const rect = document.getElementById('fileActions').getBoundingClientRect();
                return rect.height > 150 && rect.right <= innerWidth && rect.bottom <= innerHeight;
            });
            const link = page.locator('#fileActions > a').first();
            await link.hover();
            for (const dark of [true, false]) {
                await page.evaluate(value => document.documentElement.classList.toggle('v2-dark', value), dark);
                const themed = await link.evaluate(el => {
                    const sample = document.body.appendChild(document.createElement('span'));
                    sample.style.cssText = 'color: var(--ui-heading); background: var(--ui-bg-hover)';
                    const actual = getComputedStyle(el), expected = getComputedStyle(sample);
                    const matches = actual.color === expected.color && actual.backgroundColor === expected.backgroundColor;
                    sample.remove();
                    return matches;
                });
                assert.ok(themed, 'File action hover follows the active palette');
            }
            await page.keyboard.press('Escape');
            assert.equal(await page.locator('#fileActions').isVisible(), false);
            await page.close();
        }
    } finally {
        await browser.close();
    }
});
