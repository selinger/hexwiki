// Compare the diagrams in two HTML pages produced by render.php,
// pixel by pixel. Prints the indices of diagrams that differ.
//
// Usage: node compare.js A.html B.html [--redraw]
//
// With --redraw, A is ignored. Instead, each board in B is redrawn by
// hexboard.js (which B must include), and the SVG markup of its
// stones and labels before and after is compared. This checks that
// the JavaScript drawing code produces the same output as the PHP
// code. (We compare markup rather than pixels here, because the
// browser's antialiasing can differ slightly after a DOM change.)

var playwright = require('playwright');
var path = require('path');

async function shots(page, file, redraw) {
    await page.goto('file://' + path.resolve(file));
    var cases = await page.locator('div.case').all();
    var result = {};
    for (var i = 0; i < cases.length; i++) {
        var c = cases[i];
        var id = await c.getAttribute('id');
        if (redraw) {
            result[id] = await c.evaluate(function (el) {
                var div = el.querySelector('div.hexboard');
                if (!div || !div.getAttribute('data-hexboard')) {
                    return 'same';
                }
                var g = div.querySelector('g.hexboard-pieces');
                var before = g.innerHTML;
                window.hexboardRedraw(div);
                return g.innerHTML === before ? 'same' : 'different';
            });
            continue;
        }
        var svg = c.locator('svg').first();
        result[id] = (await svg.screenshot()).toString('base64');
    }
    return result;
}

(async function () {
    var args = process.argv.slice(2);
    var redraw = args.indexOf('--redraw') >= 0;
    var browser = await playwright.chromium.launch();
    var page = await browser.newPage({deviceScaleFactor: 1});
    var b = await shots(page, args[1], redraw);
    var a = redraw ? {} : await shots(page, args[0], false);
    if (redraw) {
        Object.keys(b).forEach(function (id) { a[id] = 'same'; });
    }
    await browser.close();
    var ids = Object.keys(a);
    var diff = ids.filter(function (id) { return a[id] !== b[id]; });
    console.log('compared ' + ids.length + ' diagrams, ' + diff.length + ' differ');
    if (diff.length) {
        console.log(diff.join(' '));
    }
    process.exit(diff.length ? 1 : 0);
})();
