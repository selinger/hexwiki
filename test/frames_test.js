// Test a diagram with a predefined move sequence, on a page produced
// by render.php with --frames (and with hexboard.js and hexboard.css
// included via --foot). Each frame, as drawn by hexboard.js when
// stepping through the sequence, is compared with the same frame as
// drawn by hexboard.php (the cases CASE_ID-f0, CASE_ID-f1, ...).
// Then the test plays a move in the middle of the sequence and goes
// back to the main line.
//
// Usage: node frames_test.js PAGE.html CASE_ID

var playwright = require('playwright');
var path = require('path');
var assert = require('assert');

(async function () {
    var caseId = process.argv[3];
    var browser = await playwright.chromium.launch();
    var page = await browser.newPage({viewport: {width: 1000, height: 1000}});
    var errors = [];
    page.on('pageerror', function (e) {
        errors.push(e.message);
    });
    await page.goto('file://' + path.resolve(process.argv[2]));
    var div = page.locator('#' + caseId + ' div.hexboard');
    var data = JSON.parse(await div.getAttribute('data-hexboard'));
    var n = data.frames.length;
    var end = n - 1;

    // What is drawn: stones and labels, shading, the visible comment,
    // and whose turn it is.
    async function drawn(sel) {
        return page.locator(sel).evaluate(function (el) {
            var c = el.querySelector('.hexboard-comment-current');
            return {
                pieces: el.querySelector('g.hexboard-pieces').innerHTML,
                shading: el.querySelector('g.hexboard-shading').innerHTML,
                comment: c ? c.innerHTML : null
            };
        });
    }
    async function counter() {
        return div.locator('.hexboard-counter').textContent();
    }
    async function disabled(name) {
        return div.locator('button.hexboard-' + name).isDisabled();
    }
    async function toMove() {
        var title = await div.locator('button.hexboard-color').getAttribute('title');
        return /^Red/.test(title) ? 'r' : 'b';
    }
    async function compareFrame(k, message) {
        var a = await drawn('#' + caseId + ' div.hexboard');
        var b = await drawn('#' + caseId + '-f' + k + ' div.hexboard');
        assert.strictEqual(a.pieces, b.pieces, message + ': stones and labels of frame ' + k);
        assert.strictEqual(a.shading, b.shading, message + ': shading of frame ' + k);
        assert.strictEqual(a.comment, b.comment, message + ': comment of frame ' + k);
    }

    // Click a toolbar button. A dynamic toolbar is visible only while
    // the mouse is over the board, so move the mouse there first (to
    // a corner of the board, which is not a cell).
    async function click(name) {
        if (!data.fixed) {
            await div.locator('svg').first().scrollIntoViewIfNeeded();
            var r = await div.locator('svg').first().boundingBox();
            await page.mouse.move(r.x + 2, r.y + 2);
            await div.locator('.hexboard-toolbar-inner').waitFor({state: 'visible'});
        }
        await div.locator('button.hexboard-' + name).click();
    }

    // The toolbar is there from the start: always visible if it is
    // fixed, and otherwise when the mouse is over the board.
    var inner = div.locator('.hexboard-toolbar-inner');
    if (data.fixed) {
        assert.ok(await inner.isVisible(), 'fixed toolbar visible');
    } else {
        assert.ok(!(await inner.isVisible()), 'dynamic toolbar hidden');
        await div.locator('svg').first().scrollIntoViewIfNeeded();
        var r0 = await div.locator('svg').first().boundingBox();
        await page.mouse.move(r0.x + 2, r0.y + 2);
        await inner.waitFor({state: 'visible', timeout: 2000});
        await page.mouse.move(1, 1);
        await inner.waitFor({state: 'hidden', timeout: 2000});
    }
    assert.strictEqual(await counter(), data.frame + '/' + end, 'initial counter');
    await compareFrame(data.frame, 'initial');

    // Step through all frames with the keyboard.
    var svg = div.locator('svg').first();
    await svg.scrollIntoViewIfNeeded();
    var bb = await svg.boundingBox();
    await page.mouse.click(bb.x + 2, bb.y + 2);  // focus without playing
    await page.mouse.move(1, 1);
    await page.keyboard.press('Home');
    for (var k = 0; k < n; k++) {
        assert.strictEqual(await counter(), k + '/' + end, 'counter');
        await compareFrame(k, 'stepping');
        assert.strictEqual(await toMove(), data.frames[k].tomove, 'whose turn in frame ' + k);
        await page.keyboard.press('ArrowRight');
    }
    assert.strictEqual(await counter(), end + '/' + end, 'stays at the end');
    assert.ok(await disabled('next'), 'forward disabled at the end');
    assert.ok(await disabled('main'), 'main line disabled');

    // Play a move in the middle of the sequence. The later frames
    // become unreachable, and there is no comment.
    var m = Math.floor(end / 2);
    await click('first');
    for (k = 0; k < m; k++) {
        await click('next');
    }
    var color = await toMove();
    await svg.scrollIntoViewIfNeeded();
    var p = await div.evaluate(function (el) {
        var b = el.hexboard;
        var idx = b.cells.indexOf('e');
        var c = b.center(idx);
        var pt = b.svg.createSVGPoint();
        pt.x = c.x;
        pt.y = c.y;
        pt = pt.matrixTransform(b.svg.getScreenCTM());
        return {x: pt.x, y: pt.y};
    });
    await page.mouse.click(p.x, p.y);
    await page.mouse.move(1, 1);
    assert.strictEqual(await counter(), (m + 1) + '/' + (m + 1), 'counter after playing');
    assert.ok(await disabled('next'), 'later frames unreachable');
    assert.ok(!(await disabled('main')), 'main line enabled');
    assert.strictEqual((await drawn('#' + caseId + ' div.hexboard')).comment, null, 'no comment');
    assert.notStrictEqual(await toMove(), color, 'turns alternate');
    await page.keyboard.press('ArrowLeft');
    await compareFrame(m, 'back from the user move');
    await page.keyboard.press('ArrowRight');

    // Back to the main line: the move is gone, we are at the frame
    // where we left the main line, and the frames are reachable again.
    await click('main');
    assert.strictEqual(await counter(), m + '/' + end, 'counter after main line');
    await compareFrame(m, 'main line');
    assert.ok(await disabled('main'), 'main line disabled again');
    await page.keyboard.press('End');
    await compareFrame(end, 'end of the main line');

    // Going back to the main line from an earlier frame stays in that
    // frame.
    if (m >= 2) {
        await click('first');
        for (k = 0; k < m; k++) {
            await click('next');
        }
        await svg.scrollIntoViewIfNeeded();
        var q = await div.evaluate(function (el) {
            var b = el.hexboard;
            var c = b.center(b.cells.indexOf('e'));
            var pt = b.svg.createSVGPoint();
            pt.x = c.x;
            pt.y = c.y;
            pt = pt.matrixTransform(b.svg.getScreenCTM());
            return {x: pt.x, y: pt.y};
        });
        await page.mouse.click(q.x, q.y);
        await page.mouse.move(1, 1);
        await page.keyboard.press('ArrowLeft');
        await page.keyboard.press('ArrowLeft');
        await page.keyboard.press('ArrowLeft');
        assert.strictEqual(await counter(), (m - 2) + '/' + (m + 1), 'counter before main line');
        await click('main');
        assert.strictEqual(await counter(), (m - 2) + '/' + end, 'main line stays in the frame');
        await compareFrame(m - 2, 'main line from an earlier frame');
        await page.keyboard.press('End');
    }

    // Playing after the last frame can also be undone with the main
    // line button.
    p = await div.evaluate(function (el) {
        var b = el.hexboard;
        var c = b.center(b.cells.indexOf('e'));
        var pt = b.svg.createSVGPoint();
        pt.x = c.x;
        pt.y = c.y;
        pt = pt.matrixTransform(b.svg.getScreenCTM());
        return {x: pt.x, y: pt.y};
    });
    await page.mouse.click(p.x, p.y);
    await page.mouse.move(1, 1);
    assert.strictEqual(await counter(), (end + 1) + '/' + (end + 1), 'counter after playing at the end');
    assert.ok(!(await disabled('main')), 'main line enabled after playing at the end');
    await click('main');
    assert.strictEqual(await counter(), end + '/' + end, 'back at the end');
    await compareFrame(end, 'main line from the end');

    assert.deepStrictEqual(errors, [], 'no errors');
    await browser.close();
    console.log('frames_test: all checks passed for ' + caseId + ' (' + n + ' frames)');
})().catch(function (e) {
    console.error(e);
    process.exit(1);
});
