/* Generate the HTML fixture with Ecostudio's DvrFilecabinetTest and
 * FILECABINET_POPULATION_FIXTURE set. All archive requests are intercepted. */
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pathToFileURL } = require('node:url');

const fixture = process.env.FILECABINET_POPULATION_FIXTURE;
const publicDirectory = process.env.FILECABINET_PUBLIC_DIRECTORY;
const uikitCss = process.env.FILECABINET_UIKIT_CSS;
if (!fixture || !publicDirectory || !uikitCss)
    throw new Error('Set FILECABINET_POPULATION_FIXTURE, FILECABINET_PUBLIC_DIRECTORY and FILECABINET_UIKIT_CSS.');

(async () => {
    const temporaryDirectory = fs.mkdtempSync(path.join(os.tmpdir(), 'population-archive-'));
    const htmlPath = path.join(temporaryDirectory, 'preview.html');
    const url = value => pathToFileURL(value).href;
    const head = `<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
        <meta name="csrf-token" content="preview">
        <link rel="stylesheet" href="${url(uikitCss)}">
        <link rel="stylesheet" href="${url(path.join(publicDirectory, '../node_modules/@fortawesome/fontawesome-free/css/all.min.css'))}">
        <link rel="stylesheet" href="${url(path.join(publicDirectory, 'css/app.css'))}">
        <script src="${url(path.join(publicDirectory, 'js/app.js'))}"></script>
        <style>body{padding:16px}</style></head>`;
    fs.writeFileSync(htmlPath, fs.readFileSync(fixture, 'utf8').replace('<html>', '<html lang="it">' + head));
    const browser = await chromium.launch({headless: true,
        ...(process.env.FILECABINET_BROWSER_EXECUTABLE ? {executablePath: process.env.FILECABINET_BROWSER_EXECUTABLE} : {}),
    });
    try {
        const page = await browser.newPage();
        const requests = [];
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route(/^https?:/, route => route.abort());
        await page.route('**/filecabinet-manager/dossiers/*/delete', async route => {
            requests.push({url: route.request().url(), method: route.request().method(), body: route.request().postData()});
            await route.fulfill({status: 200, contentType: 'text/html', body: '<html><body>Archived</body></html>'});
        });
        for (const width of [1440, 390]) {
            errors.length = 0;
            await page.setViewportSize({width, height: 1000});
            await page.goto(url(htmlPath));
            const table = page.locator('section[data-population-layout="table"]');
            const create = table.locator(':scope > .uk-card-header [data-population-create] a');
            assert.equal(await create.count(), 1);
            assert.equal(await table.locator('tbody a[href*="create-new-instance"]').count(), 0);
            const row = table.locator('tr#dossier10');
            const archive = row.locator('button[data-population-archive]');
            assert.equal(await archive.count(), 1);
            assert.match(await archive.getAttribute('data-archive-url'), /\/dossiers\/10\/delete$/);
            // Archiving must work independently of the editable form's validity.
            await row.locator('input[name="10t"]').evaluate(input => { input.required = true; input.value = ''; });
            const before = requests.length;
            page.once('dialog', async dialog => {
                assert.equal(dialog.type(), 'confirm');
                assert.match(dialog.message(), /Scheda prova.*1/);
                await dialog.dismiss();
            });
            await archive.click();
            assert.equal(requests.length, before);
            assert.equal(await archive.isEnabled(), true);
            assert.equal(await table.locator('.population-input-row').count(), 2);
            const sizes = await row.locator('.population-control-cell').evaluateAll(nodes => nodes.map(node => node.getBoundingClientRect().width));
            sizes.forEach(size => assert.ok(size <= 29, String(size)));
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            if (process.env.FILECABINET_SCREENSHOT_DIRECTORY) {
                fs.mkdirSync(process.env.FILECABINET_SCREENSHOT_DIRECTORY, {recursive: true});
                await page.screenshot({path: path.join(process.env.FILECABINET_SCREENSHOT_DIRECTORY, `population-archive-${width}.png`), fullPage: true});
            }
            page.once('dialog', dialog => dialog.accept());
            const navigation = page.waitForURL('**/filecabinet-manager/dossiers/10/delete');
            await archive.click();
            await navigation;
            assert.equal(requests.length, before + 1);
            const request = requests.at(-1);
            assert.equal(request.method, 'POST');
            const body = new URLSearchParams(request.body);
            assert.equal(body.get('_method'), 'DELETE');
            assert.ok(body.get('_token'));
            assert.deepEqual(Array.from(body.keys()).sort(), ['_method', '_token']);
            assert.deepEqual(errors, []);
            console.log(`PASS ${width}px: one header create control, cancel sends nothing, confirm archives only dossier 10.`);
        }
    } finally {
        await browser.close();
        fs.rmSync(temporaryDirectory, {recursive: true, force: true});
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
