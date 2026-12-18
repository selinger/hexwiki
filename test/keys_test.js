// Test which board the keyboard shortcuts of hexboard.js act on, on a
// page produced by render.php (which must include hexboard.js and
// hexboard.css). A and B are two boards with at least two empty cells
// each.
//
// Usage: node keys_test.js PAGE.html CASE_ID_A CASE_ID_B

var playwright = require('playwright');
var path = require('path');
var assert = require('assert');

(async function () {
    var browser = await playwright.chromium.launch();
    var page = await browser.newPage({viewport: {width: 1100, height: 1200}});
    var errors = [];
    page.on('pageerror', function (e) {
        errors.push(e.message);
    });
    await page.goto('file://' + path.resolve(process.argv[2]));
    await page.addStyleTag({content: 'body { padding-bottom: 3000px; }'});
    var ids = [process.argv[3], process.argv[4]];
    var A = 0, B = 1;
    var away = {x: 1090, y: 5};  // a point outside of all boards

    function div(i) {
        return page.locator('#' + ids[i] + ' div.hexboard');
    }
    // The page coordinates of the n-th empty cell of board i.
    async function cell(i, n) {
        return div(i).evaluate(function (el, n) {
            var data = JSON.parse(el.getAttribute('data-hexboard'));
            var k = -1, m;
            for (m = 0; m <= n; m++) {
                k = data.cells.indexOf('e', k + 1);
            }
            var row = Math.floor(k / data.cols), col = k % data.cols;
            var svg = el.querySelector('svg');
            var pt = svg.createSVGPoint();
            pt.x = 71 * (2 * col + row) + data.x0 + 71;
            pt.y = 123 * row + data.y0 + 82;
            pt = pt.matrixTransform(svg.getScreenCTM());
            return {x: pt.x, y: pt.y};
        }, n);
    }
    // A summary of board i's state: current move, number of moves,
    // and whose turn it is, or 'untouched' if it has not been played
    // in.
    async function state(i) {
        return div(i).evaluate(function (el) {
            var b = el.hexboard;
            return b && b.toolbar ? [b.current, b.moves.length, b.toMove].join() : 'untouched';
        });
    }
    async function focused() {
        return page.evaluate(function (ids) {
            var el = document.activeElement;
            var d = el && el.closest ? el.closest('div.hexboard') : null;
            return d ? ids.indexOf(d.parentNode.id) : -1;
        }, ids);
    }
    // The boards whose toolbar is visible, after it has had time to
    // appear or fade.
    async function shown() {
        await page.waitForTimeout(600);
        var result = [];
        for (var i = 0; i < 2; i++) {
            if (await div(i).locator('.hexboard-toolbar-inner').isVisible()) {
                result.push(i);
            }
        }
        return result;
    }
    async function ghost(i) {
        return div(i).evaluate(function (el) {
            var c = el.querySelector('.hexboard-hover circle');
            return c ? c.getAttribute('fill') : null;
        });
    }

    // Scroll A to the top of the window; B must be visible too.
    await div(A).evaluate(function (el) { el.scrollIntoView(); });

    // Play two moves in A.
    var a0 = await cell(A, 0), a1 = await cell(A, 1), b0 = await cell(B, 0);
    await page.mouse.click(a0.x, a0.y);
    await page.mouse.click(a1.x, a1.y);
    var sA = await state(A);
    assert.ok(/^2,2,/.test(sA), 'two moves in A');

    // With the mouse over B, which has not been played in, the
    // navigation keys do nothing (and don't scroll the page).
    var scroll = await page.evaluate(function () { return window.scrollY; });
    await page.mouse.move(b0.x, b0.y);
    for (var key of ['ArrowLeft', 'ArrowRight', 'Home', 'End']) {
        await page.keyboard.press(key);
    }
    assert.strictEqual(await state(A), sA, 'keys over B do not reach A');
    assert.strictEqual(await state(B), 'untouched', 'keys over B do nothing to B');
    assert.strictEqual(await page.evaluate(function () { return window.scrollY; }), scroll, 'no scrolling');
    assert.strictEqual(await focused(), A, 'focus stays on A');
    assert.deepStrictEqual(await shown(), [], 'no toolbar');

    // With the mouse outside of all boards, keys act on A.
    await page.mouse.move(away.x, away.y);
    await page.keyboard.press('ArrowLeft');
    assert.ok(/^1,2,/.test(await state(A)), 'keys outside the boards reach A');

    // Over B, c switches the color of B's ghost stone, and counts as
    // playing in B: B gets a toolbar and the focus.
    await page.mouse.move(b0.x, b0.y);
    var g0 = await ghost(B);
    await page.keyboard.press('c');
    assert.ok(g0 && (await ghost(B)) !== g0, 'ghost color changes');
    assert.deepStrictEqual(await shown(), [B], 'B shows its toolbar');
    assert.strictEqual(await focused(), B, 'focus moves to B');
    var sB = await state(B);
    await page.keyboard.press('ArrowRight');
    assert.strictEqual(await state(B), sB, 'nothing to navigate in B');
    assert.ok(/^1,2,/.test(await state(A)), 'A unchanged');

    // With the mouse outside of all boards, keys now act on B.
    await page.mouse.move(away.x, away.y);
    assert.deepStrictEqual(await shown(), [], 'toolbar hidden');
    await page.keyboard.press(sB.split(',')[2] === 'r' ? 'b' : 'r');
    assert.notStrictEqual(await state(B), sB, 'keys outside the boards reach B');
    assert.deepStrictEqual(await shown(), [], 'keys do not show a toolbar');

    // Over A, keys act on A, and move the focus back to it.
    await page.mouse.move(a0.x, a0.y);
    await page.keyboard.press('ArrowRight');
    assert.ok(/^2,2,/.test(await state(A)), 'keys over A reach A');
    assert.strictEqual(await focused(), A, 'focus moves to A');
    assert.deepStrictEqual(await shown(), [A], 'A shows its toolbar');

    // After clicking elsewhere, keys are ignored.
    await page.mouse.click(away.x, away.y);
    await page.mouse.move(a0.x, a0.y);
    await page.keyboard.press('ArrowLeft');
    assert.ok(/^2,2,/.test(await state(A)), 'keys ignored without focus');

    assert.deepStrictEqual(errors, [], 'no errors');
    await browser.close();
    console.log('keys_test: all checks passed for ' + ids.join(' and '));
})().catch(function (e) {
    console.error(e);
    process.exit(1);
});
