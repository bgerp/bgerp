// Run with Node.js, playwright-core and CHROMIUM_PATH. No application or data needed.
const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright-core');

const template = name => fs.readFileSync(path.resolve(__dirname, '../tpl/SingleProfile' + name + 'Layout.shtml'), 'utf8');

test('Mobile profiles and covers keep short values together and wide tables scrollable', async () => {
    const login = template('LoginLog')
        .replace('[#createdOn#]', 'Днес 09:29')
        .replace('[#status#]', 'Успешно логване')
        .replace('[#brid#]', '<a href="#"><span class="vislog-browser">Mob|And</span></a>')
        .replace('[#ip#]', '<div class="vislog">BG&nbsp;192.168.201.111&nbsp;6/6</div>')
        .replace(/\[#\w+#\]/g, '');
    const folders = template('ColabFolders').replace('[#folderName#]', 'Споделена папка');
    const balances = fs.readFileSync(path.resolve(__dirname, '../../acc/tpl/BalanceRefDetail.shtml'), 'utf8')
        .replace('[#CONTENT#]', `<div class="summary-group">
            <span class="accTitle">411. Вземания от клиенти</span>
            <table class="listTable">
                <thead><tr><th>Сделки</th><th>Валути</th><th>К-во</th><th>Сума</th></tr></thead>
                <tbody><tr><td>Sal340537/Trade/Transport/Samples</td><td>Евро</td><td class="accCell">30.00</td><td class="accCell">58.67</td></tr>
                <tr><th colspan="3" style="text-align:right">Общо:</th><th><span class="totalCol accCell">58.67</span></th></tr></tbody>
            </table></div>`)
        .replace(/\[#\w+#\]/g, '');
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH});
    try {
        const page = await browser.newPage({isMobile: true, hasTouch: true});
        const client = await page.context().newCDPSession(page);
        await page.route('**/*', route => route.abort());
        await page.setContent(`<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
            <body class="modern-theme modern-v2 narrow"><main class="v2-content">
                <div class="singleView"><div class="scrolling-holder"><div class="user-profile">
                    <fieldset class="detail-info">${login}</fieldset>
                    <fieldset class="detail-info">${folders}</fieldset>
                    <fieldset class="detail-info"><div class="groupList" id="contacts">
                        <table><tr><td class="dt">Имейл</td><td>${'long'.repeat(12)}@example.test</td></tr></table>
                    </div></fieldset>
                </div></div></div>
                <div class="folder-cover"><div class="groupList"><table><tr>
                    <td class="dt"><span>Контрагент</span></td>
                    <td class="nowrap">Фирма с дълго име и филиали в страната</td>
                </tr></table></div>${balances}</div>
            </main></body>`);
        for (const file of ['common.css', 'Application.css', 'modern-v2.css']) {
            await page.addStyleTag({path: path.resolve(__dirname, '../../css', file)});
        }
        for (const width of [320, 390]) {
            await page.setViewportSize({width, height: 800});
            for (const dark of [true, false]) {
                await page.evaluate(on => document.documentElement.classList.toggle('v2-dark', on), dark);
                for (const selector of ['.vislog-browser', '.folder-cover .dt span']) {
                    assert.equal(await page.locator(selector).evaluate(el => el.getClientRects().length), 1, selector);
                }
                for (const selector of ['html', '.user-profile', '.colabFolders', '#contacts']) {
                    assert.ok(await page.locator(selector).evaluate(el => el.scrollWidth <= el.clientWidth), selector);
                }
                assert.ok(await page.locator('#profileLoginLog').evaluate(el => {
                    el.scrollLeft = 100;
                    return el.scrollLeft > 0;
                }));
                await checkBalanceSwipe(page, client);
            }
        }
    } finally {
        await browser.close();
    }
});

async function checkBalanceSwipe(page, client) {
    // Setting scrollLeft alone would also work on a clipped (overflow: hidden) table.
    const account = page.locator('.summary-group');
    await account.evaluate(el => { el.scrollLeft = 0; el.scrollIntoView({block: 'center'}); });
    const group = await account.boundingBox();
    const y = group.y + group.height * 0.6;
    for (let i = 0; i <= 8; i++) {
        const x = group.x + group.width - 20 - i * (group.width - 40) / 8;
        await client.send('Input.dispatchTouchEvent', {type: i ? 'touchMove' : 'touchStart', touchPoints: [{x, y}]});
    }
    await client.send('Input.dispatchTouchEvent', {type: 'touchEnd', touchPoints: []});
    await page.waitForFunction(() => {
        const el = document.querySelector('.summary-group');
        return el.scrollLeft > 0 && el.scrollLeft + el.clientWidth >= el.scrollWidth - 1;
    }, null, {timeout: 2000});
    const total = await page.locator('.totalCol').boundingBox();
    const title = await page.locator('.accTitle').boundingBox();
    assert.ok(total.x >= group.x && total.x + total.width <= group.x + group.width);
    assert.ok(title.x >= group.x && title.x + title.width <= group.x + group.width);
}
