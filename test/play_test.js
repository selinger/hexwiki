// Test the interactive behavior of hexboard.js on a page produced by
// render.php (which must include hexboard.js and hexboard.css).
//
// Usage: node play_test.js PAGE.html CASE_ID [SCREENSHOT_DIR]

var playwright = require('playwright');
var path = require('path');
var assert = require('assert');

(async function () {
    var file = process.argv[2];
    var caseId = process.argv[3];
    var shotDir = process.argv[4];
    var browser = await playwright.chromium.launch();
    var page = await browser.newPage({deviceScaleFactor: 2});
    await page.goto('file://' + path.resolve(file));
    // Room to scroll any board to the top of the window (see boardShot).
    await page.addStyleTag({content: 'body { padding-bottom: 3000px; }'});
    var box = page.locator('#' + caseId);
    var div = box.locator('div.hexboard');
    var svg = div.locator('svg').first();

    // Return the page coordinates of the center of a cell.
    async function cellXY(name) {
        return div.evaluate(function (el, name) {
            var data = JSON.parse(el.getAttribute('data-hexboard'));
            var col = name.charCodeAt(0) - 97;
            var row = parseInt(name.substring(1), 10) - 1;
            var svg = el.querySelector('svg');
            var pt = svg.createSVGPoint();
            pt.x = 71 * (2 * col + row) + data.x0 + 71;
            pt.y = 123 * row + data.y0 + 82;
            pt = pt.matrixTransform(svg.getScreenCTM());
            return {x: pt.x, y: pt.y};
        }, name);
    }
    async function click(name, modifiers) {
        await svg.scrollIntoViewIfNeeded();
        var p = await cellXY(name);
        await page.mouse.move(p.x, p.y);
        if (modifiers) {
            await page.keyboard.down('Shift');
        }
        await page.mouse.click(p.x, p.y);
        if (modifiers) {
            await page.keyboard.up('Shift');
        }
    }
    // Return the page coordinates of a point in the board's corner,
    // outside of the cells.
    async function cornerXY() {
        await svg.scrollIntoViewIfNeeded();
        var q;
        return {x: bb.x + 2, y: bb.y + 2};
    }
    async function stones() {
        return {
            red: await div.locator('g.hexboard-pieces circle.vertcirc').count(),
            blue: await div.locator('g.hexboard-pieces circle.horizcirc').count(),
            dots: await div.locator('g.hexboard-pieces circle.hexboard-lastmove').count()
        };
    }
    async function toMove() {
        return div.locator('button.hexboard-color').getAttribute('title');
    }
    // Wait until the toolbar is visible or hidden (it fades).
    async function toolbarVisible(expected, message) {
        var inner = div.locator('.hexboard-toolbar-inner');
        for (var i = 0; i < 20; i++) {
            if ((await inner.isVisible()) === expected) {
                return;
            }
            await page.waitForTimeout(50);
        }
        assert.fail(message);
    }
    async function shot(name) {
        if (shotDir) {
            await box.screenshot({path: path.join(shotDir, caseId + '-' + name + '.png')});
        }
    }

    var cells = process.argv[5] ? process.argv[5].split(',') : ['d3', 'e3', 'c3'];
    // Screenshots are taken at the same scroll position, as the
    // rendering of the board's blurred shadow depends slightly on it,
    // and with the toolbar hidden, as an overlay toolbar (for inline
    // boards) slightly changes the antialiasing of nearby lines.
    async function boardShot() {
        await box.evaluate(function (el) {
            el.scrollIntoView();
            var bar = el.querySelector('.hexboard-toolbar');
            if (bar) {
                bar.style.display = 'none';
            }
        });
        var png = await svg.screenshot();
        await box.evaluate(function (el) {
            var bar = el.querySelector('.hexboard-toolbar');
            if (bar) {
                bar.style.display = '';
            }
        });
        return png;
    }
    await page.mouse.move(0, 0);
    var pristine = await boardShot();
    var s0 = await stones();
    assert.strictEqual(await div.locator('.hexboard-toolbar').count(), 0, 'no toolbar before play');

    // Hovering shows a ghost stone and changes nothing else.
    var p = await cellXY(cells[0]);
    await page.mouse.move(p.x, p.y);
    assert.strictEqual(await div.locator('g.hexboard-hover').count(), 1, 'hover marker');
    await shot('hover');
    await page.mouse.move(0, 0);
    assert.strictEqual(await div.locator('g.hexboard-hover').count(), 0, 'hover marker removed');

    // First move.
    var before = await div.evaluate(function (el) {
        return JSON.parse(el.getAttribute('data-hexboard')).tomove;
    });
    await click(cells[0]);
    var s1 = await stones();
    assert.strictEqual(await div.locator('.hexboard-toolbar').count(), 1, 'toolbar after play');
    assert.strictEqual(s1.red + s1.blue, s0.red + s0.blue + 1, 'one stone added');
    assert.strictEqual(before === 'r' ? s1.red : s1.blue, (before === 'r' ? s0.red : s0.blue) + 1, 'right color');
    assert.strictEqual(s1.dots, 1, 'last move dot');

    // Clicking an occupied cell does nothing.
    await click(cells[0]);
    assert.deepStrictEqual(await stones(), s1, 'occupied cell');

    // Second move is the other color; shift-click gives the same color again.
    await click(cells[1]);
    var s2 = await stones();
    assert.strictEqual(s2.red - s1.red, before === 'r' ? 0 : 1, 'alternating');
    await click(cells[2], true);
    var s3 = await stones();
    assert.strictEqual(s3.red - s2.red, before === 'r' ? 0 : 1, 'shift-click');
    await page.mouse.move(0, 0);
    await shot('played');

    // Undo, redo, back to the original, redo all.
    await div.locator('button.hexboard-prev').click();
    assert.deepStrictEqual(await stones(), s2, 'undo');
    await div.locator('button.hexboard-next').click();
    assert.deepStrictEqual(await stones(), s3, 'redo');
    await div.locator('button.hexboard-first').click();
    var s4 = await stones();
    assert.deepStrictEqual([s4.red, s4.blue, s4.dots], [s0.red, s0.blue, 0], 'first');
    await page.mouse.move(0, 0);
    assert.ok((await boardShot()).equals(pristine), 'back to original is pixel-identical');
    assert.ok(await div.locator('button.hexboard-prev').isDisabled(), 'undo disabled');
    await div.locator('button.hexboard-last').click();
    assert.deepStrictEqual(await stones(), s3, 'redo all');

    // Keyboard: after clicking on the board, Left/Right undo/redo,
    // Home/End go to the original diagram/the last move.
    var bb = await svg.boundingBox();
    q = await cornerXY();
    await page.mouse.click(q.x, q.y);  // focus without playing
    assert.deepStrictEqual(await stones(), s3, 'click outside cells');
    await page.keyboard.press('ArrowLeft');
    assert.deepStrictEqual(await stones(), s2, 'left arrow');
    await page.keyboard.press('ArrowRight');
    assert.deepStrictEqual(await stones(), s3, 'right arrow');
    await page.keyboard.press('Home');
    assert.deepStrictEqual(await stones(), s4, 'home');
    await page.keyboard.press('End');
    assert.deepStrictEqual(await stones(), s3, 'end');
    await div.locator('button.hexboard-prev').click();
    await page.keyboard.press('ArrowRight');
    assert.deepStrictEqual(await stones(), s3, 'keys work after clicking a button');
    await page.keyboard.press('Control+z');
    assert.deepStrictEqual(await stones(), s2, 'ctrl-z');
    await page.keyboard.press('Control+y');
    assert.deepStrictEqual(await stones(), s3, 'ctrl-y');
    await page.keyboard.press('Control+z');
    await page.keyboard.press('Control+Shift+z');
    assert.deepStrictEqual(await stones(), s3, 'ctrl-shift-z');

    // While the board has focus, its toolbar is visible even when the
    // mouse is elsewhere. Esc removes the focus, which hides the
    // toolbar; then the keys are ignored.
    await page.mouse.move(1, 1);
    await page.waitForTimeout(500);
    await toolbarVisible(true, 'visible while focused, mouse elsewhere');
    await shot('focused');
    await page.keyboard.press('Escape');
    await toolbarVisible(false, 'Esc hides the toolbar');
    await page.keyboard.press('ArrowLeft');
    assert.deepStrictEqual(await stones(), s3, 'keys ignored after Esc');
    q = await cornerXY();
    await page.mouse.click(q.x, q.y);  // focus the board again

    await page.mouse.click(1, 1);  // focus elsewhere
    await page.keyboard.press('ArrowLeft');
    assert.deepStrictEqual(await stones(), s3, 'keys ignored without focus');

    // The color button switches whose turn it is. (Without focus, the
    // toolbar only appears while the mouse is over the board.)
    q = await cornerXY();
    await page.mouse.move(q.x, q.y);
    await toolbarVisible(true, 'visible on hover');
    var t1 = await toMove();
    await div.locator('button.hexboard-color').click();
    assert.notStrictEqual(await toMove(), t1, 'color switch');

    // A new move after undo discards the undone moves.
    await div.locator('button.hexboard-prev').click();
    await click(cells[2]);
    assert.ok(await div.locator('button.hexboard-next').isDisabled(), 'redo discarded');
    await page.mouse.move(0, 0);
    await shot('final');

    // The toolbar is only visible while the mouse is over the board
    // or the board has focus.
    await page.mouse.click(1, 1);  // no focus, mouse elsewhere
    await page.mouse.move(2, 2);
    await toolbarVisible(false, 'active: hidden when inactive');
    p = await cellXY(cells[0]);
    await page.mouse.move(p.x, p.y);
    await toolbarVisible(true, 'active: visible on hover');
    var tb = await div.locator('button.hexboard-prev').boundingBox();
    await page.mouse.move(tb.x + tb.width / 2, tb.y + tb.height / 2, {steps: 5});
    await toolbarVisible(true, 'active: visible while over the toolbar');
    await page.mouse.move(1, 1);
    await toolbarVisible(false, 'active: hidden after the mouse leaves');
    q = await cornerXY();
    await page.mouse.click(q.x, q.y);  // focus the board
    await page.mouse.move(1, 1);
    await page.waitForTimeout(500);
    await toolbarVisible(true, 'active: visible while focused');
    await page.mouse.click(1, 1);
    await toolbarVisible(false, 'active: hidden after losing focus');

    // Esc hides the toolbar even while the mouse is over the board,
    // until the mouse leaves the board and comes back.
    p = await cellXY(cells[0]);
    await page.mouse.click(p.x, p.y);
    await toolbarVisible(true, 'Esc: visible after clicking');
    await page.keyboard.press('Escape');
    await toolbarVisible(false, 'Esc: hidden with the mouse over the board');
    await page.mouse.move(p.x + 10, p.y + 3, {steps: 3});
    await page.waitForTimeout(400);
    await toolbarVisible(false, 'Esc: still hidden after moving the mouse');
    await page.mouse.move(1, 1);
    await page.waitForTimeout(100);
    await page.mouse.move(p.x, p.y);
    await toolbarVisible(true, 'Esc: visible after leaving and coming back');

    await browser.close();
    console.log('play_test: all checks passed for ' + caseId);
})().catch(function (e) {
    console.error(e);
    process.exit(1);
});
