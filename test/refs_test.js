// Test links to cells and frames ({{cell}} and {{frame}}) on a page
// produced by render.php from frames.json (see README). The links are
// inserted into the page by this script, as the templates would
// produce them.
//
// Usage: node refs_test.js PAGE.html

const { chromium } = require('playwright');

let failures = 0;
function check(cond, msg) {
    if (!cond) {
        failures++;
        console.log('FAIL: ' + msg);
    }
}

(async () => {
    const browser = await chromium.launch();
    const page = await browser.newPage({ viewport: { width: 1000, height: 800 } });
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.goto('file://' + require('path').resolve(process.argv[2]));

    // d3 is a 4x4 diagram with frames, d4 a 6x12 diagram, and d5 a
    // 3x3 diagram with frames. Name d5, and add links between d3 and
    // d4.
    await page.evaluate(() => {
        function link(attrs, text) {
            const s = document.createElement('span');
            s.className = 'hexboard-ref';
            for (const k in attrs) s.setAttribute(k, attrs[k]);
            s.textContent = text;
            return s;
        }
        document.querySelector('#d5 div.hexboard').setAttribute('data-name', 'num');
        const p = document.createElement('p');
        p.id = 'links';
        p.append(
            link({ 'data-cells': 'a1 b2', 'data-board': '' }, 'above'), ' ',
            link({ 'data-cells': 'a6', 'data-board': 'below' }, 'below'), ' ',
            link({ 'data-cells': 'a1', 'data-board': 'num' }, 'named'), ' ',
            link({ 'data-frame': '2', 'data-board': '' }, 'frame2'), ' ',
            link({ 'data-frame': 'last', 'data-board': 'num' }, 'numlast'), ' ',
            link({ 'data-cells': 'z9', 'data-board': '' }, 'nocell'), ' ',
            link({ 'data-cells': 'a1', 'data-board': 'nosuch' }, 'noboard'));
        document.getElementById('d4').before(p);
    });
    // The links are added after the page has loaded, so run the
    // check for broken links again.
    await page.evaluate(() => window.hexboardInitRefs());

    const highlights = () => page.evaluate(() =>
        Array.from(document.querySelectorAll('div.case')).map(c => {
            const n = c.querySelectorAll('g.hexboard-highlight path').length;
            return n ? c.id + ':' + n : '';
        }).filter(s => s).join(' '));
    const ref = text => page.locator('#links .hexboard-ref').filter({ hasText: new RegExp('^' + text + '$') });
    const counter = id => page.locator('#' + id + ' .hexboard-counter').textContent();
    const away = async () => { await page.mouse.move(995, 5); await page.waitForTimeout(30); };

    const broken = await page.evaluate(() =>
        Array.from(document.querySelectorAll('#links .hexboard-ref-none')).map(e => e.textContent).join(' '));
    check(broken === 'nocell noboard', 'broken links: ' + broken);

    // Hovering highlights the cells (fill and outline: 2 paths per
    // cell) on the right board, and leaving removes the highlight.
    for (const [text, want] of [['above', 'd3:4'], ['below', 'd4:2'], ['named', 'd5:2'], ['nocell', ''], ['noboard', '']]) {
        await away();
        await ref(text).scrollIntoViewIfNeeded();
        await ref(text).hover();
        await page.waitForTimeout(30);
        const got = await highlights();
        check(got === want, `hover ${text}: highlights ${got}, expected ${want}`);
    }
    await away();
    check(await highlights() === '', 'highlight removed after leaving');

    // A click keeps the highlight for a while, then removes it.
    await ref('above').click();
    await away();
    check(await highlights() === 'd3:4', 'highlight kept after click');
    await page.waitForTimeout(2800);
    check(await highlights() === '', 'highlight removed after click timeout');

    // Frame links go to the frame of the main line, removing the
    // user's moves.
    await ref('frame2').click();
    await page.waitForTimeout(50);
    const end3 = (await counter('d3')).split('/')[1];
    check(await counter('d3') === '2/' + end3, 'frame link: ' + await counter('d3'));
    const svg = page.locator('#d3 svg').first();
    const data = JSON.parse(await page.locator('#d3 div.hexboard').getAttribute('data-hexboard'));
    const box = await svg.boundingBox();
    const vb = (await svg.getAttribute('viewBox')).split(' ').map(Number);
    const scale = box.width / vb[2];
    // Play on an empty cell of frame 2.
    const cells = await page.evaluate(() => document.querySelector('#d3 div.hexboard').hexboard.cells.join(''));
    const idx = cells.indexOf('e');
    const row = Math.floor(idx / data.cols), col = idx % data.cols;
    await svg.click({ position: {
        x: (71 * (2 * col + row) + data.x0 + 71) * scale,
        y: (123 * row + data.y0 + 82) * scale } });
    check(await counter('d3') === '3/3', 'after playing: ' + await counter('d3'));
    await ref('frame2').click();
    await page.waitForTimeout(50);
    check(await counter('d3') === '2/' + end3, 'frame link after playing: ' + await counter('d3'));
    await ref('numlast').click();
    await page.waitForTimeout(50);
    const c5 = await counter('d5');
    check(c5.split('/')[0] === c5.split('/')[1], 'frame link "last": ' + c5);

    check(errors.length === 0, 'page errors: ' + errors.join('; '));
    await browser.close();
    if (failures) {
        console.log(`refs_test: ${failures} failure(s)`);
        process.exit(1);
    }
    console.log('refs_test: all checks passed');
})();
