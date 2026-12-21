// Test the core of the diagram editor (board_gui.html) against
// hexboard.php:
//
// 1. Parsing and rendering: for each diagram, the editor must produce
//    exactly the HTML that hexboard.php produces.
// 2. Writing: the markup that the editor writes for a diagram must
//    produce the same HTML in hexboard.php as the original markup
//    (apart from warnings).
//
// 3. Editing: turning, reflecting, and resizing diagrams, and editing
//    their frames, must give diagrams that hexboard.php draws as the
//    editor does, and undoing an operation must give the original
//    diagram.
//
// Usage: node gui_test.js HEXBOARD_PHP DIAGRAMS_JSON [WORKDIR]
//
// Requires php. The comments of frames are wiki markup, which the editor
// shows as text, so they are left out of the comparison in 1.

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { execFileSync } = require('child_process');

const [hexboardPhp, diagramsJson] = process.argv.slice(2, 4);
const work = process.argv[4] || fs.mkdtempSync('/tmp/gui_test-');

// Load the core of the editor from board_gui.html.
const html = fs.readFileSync(path.join(__dirname, '..', 'board_gui.html'), 'utf8');
const core = /<script id="hexdiagram">([\s\S]*?)<\/script>/.exec(html)[1];
const sandbox = { module: {} };
vm.runInNewContext(core, sandbox);
const H = sandbox.module.exports;

function phpRender(diagrams, name) {
    const file = path.join(work, name);
    fs.writeFileSync(file, JSON.stringify(diagrams));
    return JSON.parse(execFileSync('php', [path.join(__dirname, 'gui_ref.php'), hexboardPhp, file],
        { maxBuffer: 1 << 30 }).toString());
}

function stripWarnings(s) {
    return s.replace(/<font color="red">WARNING: .*?<\/font><br>/g, '');
}

// Leave out the comments of frames: from their box to the end of the
// diagram (before any warnings).
function stripComments(s) {
    const i = s.indexOf('<div class="hexboard-comments"');
    if (i < 0) {
        return s;
    }
    let j = s.indexOf('<font color="red">WARNING: ', i);
    if (j < 0) {
        j = s.length;
    }
    return s.slice(0, i) + s.slice(j - '</div>'.length);
}

// The editor's copies of hexboard.js and hexboard.css must be current.
try {
    execFileSync('node', [path.join(__dirname, '..', 'tools', 'embed_gui.js'), '--check'], { stdio: 'inherit' });
} catch (e) {
    console.log('FAILED: board_gui.html is out of date');
}

const all = JSON.parse(fs.readFileSync(diagramsJson, 'utf8'));
const diagrams = all;
const nframes = all.filter(d => d.args.moves !== undefined || /<frame\b/.test(d.input || '')).length;
console.log(`${diagrams.length} diagrams (${nframes} with frames)`);

const ref = phpRender(diagrams, 'orig.json');
let failures = 0;
const written = [];
let lenOrig = 0, lenNew = 0;
diagrams.forEach((d, i) => {
    const r = H.parseTag(d);
    const mine = stripComments(H.render(r.diagram, ref[i].id, r.warnings));
    const theirs = stripComments(ref[i].html);
    if (mine !== theirs) {
        if (failures++ < 5) {
            let j = 0;
            while (mine[j] === theirs[j]) j++;
            console.log(`render d${i} (${d.page}) differs at ${j}:\n  php: ${theirs.slice(Math.max(0, j - 80), j + 120)}\n  js:  ${mine.slice(Math.max(0, j - 80), j + 120)}`);
        }
    }
    const markup = H.write(r.diagram);
    const tag = H.findTags(markup)[0];
    written.push({ page: d.page, tag: tag.tag, args: tag.args, input: tag.input, markup: markup });
});
console.log(`render: ${diagrams.length - failures} of ${diagrams.length} identical`);

const ref2 = phpRender(written, 'written.json');
let wfail = 0;
diagrams.forEach((d, i) => {
    if (stripWarnings(ref2[i].html) !== stripWarnings(ref[i].html)) {
        if (wfail++ < 5) {
            console.log(`write d${i} (${d.page}) changes the diagram:\n  ${written[i].markup}`);
        }
    }
    if (/WARNING/.test(ref2[i].html)) {
        console.log(`write d${i} (${d.page}) gives warnings: ${ref2[i].html.match(/WARNING: [^<]*/g).join('; ')}`);
        wfail++;
    }
});
console.log(`write: ${diagrams.length - wfail} of ${diagrams.length} unchanged`);
fs.writeFileSync(path.join(work, 'written.txt'), written.map(w => w.markup).join('\n\n'));

// Editing drops visible cells outside the board, so it is not undone
// for diagrams with such cells.
function offBoard(d) {
    return Array.from(d.visible.keys()).some(k => {
        const p = H.unkey(k);
        return p.x < 0 || p.y < 0 || p.x >= d.cols || p.y >= d.rows;
    });
}

// Turning by 60 degrees makes the board as small as the visible cells
// allow, so it is only undone if they reach all sides of the board.
function fills(d) {
    const ps = Array.from(d.visible.keys()).map(H.unkey);
    return ps.some(p => p.x === 0) && ps.some(p => p.y === 0) &&
        ps.some(p => p.x === d.cols - 1) && ps.some(p => p.y === d.rows - 1);
}

const ops = {
    rotate: d => H.rotate(d),
    rotate60: d => H.rotate60(d, 1),
    rotate360: d => [1, 1, 1, 1, 1, 1].every(dir => H.rotate60(d, dir)),
    reflect: d => H.reflect(d),
    swap: d => H.swapColors(d),
    grow: d => H.resize(d, 'top', 1) && H.resize(d, 'right', 1),
    shrink: d => H.resize(d, 'left', -1) && H.resize(d, 'bottom', -1),
    reset: d => d.frames ? (H.resetFrames(d), true) : false,
    // Put a stone into the first frame, and take one out of the middle
    // one; the changes carry over into the later frames.
    edit: d => {
        if (!d.frames) {
            return false;
        }
        H.goToFrame(d, 0);
        const empty = Array.from(d.visible.keys()).filter(k => !d.holdings.has(k));
        d.holdings.set(empty[empty.length - 1], H.RED);
        H.goToFrame(d, d.frames.list.length >> 1);
        const stone = Array.from(d.holdings.keys())[0];
        d.holdings.delete(stone);
        d.labels.delete(stone);
        H.syncFrame(d);
        return true;
    },
    // The same, changing only the frames edited.
    editonly: d => {
        if (!d.frames) {
            return false;
        }
        H.goToFrame(d, 0);
        const empty = Array.from(d.visible.keys()).filter(k => !d.holdings.has(k));
        d.holdings.set(empty[empty.length - 1], H.RED);
        H.syncFrame(d, true);
        H.goToFrame(d, d.frames.list.length >> 1);
        const stone = Array.from(d.holdings.keys())[0];
        d.holdings.delete(stone);
        d.labels.delete(stone);
        H.syncFrame(d, true);
        return true;
    },
    frames: d => {
        if (!d.frames || d.frames.list.length < 3) {
            return false;
        }
        H.goToFrame(d, 1);
        H.deleteFrame(d);
        H.goToFrame(d, d.frames.list.length >> 1);
        H.deleteFrame(d, true);
        H.insertFrame(d);
        d.frames.list[d.frames.current].comment = 'New';
        return true;
    },
};
const inverse = {
    rotate: d => H.rotate(d),
    rotate60: d => H.rotate60(d, -1),
    rotate360: d => true,
    reflect: d => H.reflect(d),
    swap: d => H.swapColors(d),
    grow: d => H.resize(d, 'top', -1) && H.resize(d, 'right', -1),
};
let efail = 0;
for (const name of Object.keys(ops)) {
    const changed = [], mine = [];
    let ifail = 0, count = 0, icount = 0;
    diagrams.forEach((d, i) => {
        const orig = H.parseTag(d).diagram;
        const t = H.clone(orig);
        if (ops[name](t) === false) {
            return;
        }
        count++;
        if (inverse[name] && !offBoard(orig) && !(/^rotate[36]/.test(name) && !fills(orig))) {
            icount++;
            const back = H.clone(t);
            inverse[name](back);
            if (H.write(back) !== H.write(orig)) {
                if (ifail++ < 3) {
                    console.log(`${name} d${i} (${d.page}) is not undone:\n  ${H.write(orig)}\n  ${H.write(back)}`);
                }
            }
        }
        const markup = H.write(t);
        const tag = H.findTags(markup)[0];
        changed.push({ page: d.page, tag: tag.tag, args: tag.args, input: tag.input });
        mine.push({ i: i, d: t, markup: markup });
    });
    const ref3 = phpRender(changed, name + '.json');
    let rfail = 0;
    mine.forEach((m, j) => {
        const html = stripComments(H.render(m.d, ref3[j].id, []));
        if (html !== stripComments(stripWarnings(ref3[j].html))) {
            if (rfail++ < 3) {
                const theirs = stripComments(stripWarnings(ref3[j].html));
                let k = 0;
                while (html[k] === theirs[k]) k++;
                console.log(`${name} d${m.i} (${diagrams[m.i].page}) draws differently at ${k}:\n  php: ${theirs.slice(Math.max(0, k - 80), k + 120)}\n  js:  ${html.slice(Math.max(0, k - 80), k + 120)}\n  ${m.markup}`);
            }
        }
    });
    console.log(`${name}: ${count - rfail} of ${count} drawn the same` +
        (inverse[name] ? `, ${icount - ifail} of ${icount} undone` : ''));
    efail += rfail + ifail;
}
// 4. Groups of cells (selections): turning and reflecting them must
//    agree with turning and reflecting whole diagrams, up to a shift,
//    and be undone by the opposite operation.
function normalized(cells) {
    const ps = Array.from(cells.keys()).map(H.unkey);
    const mx = Math.min(...ps.map(p => p.x)), my = Math.min(...ps.map(p => p.y));
    return Array.from(cells.entries()).map(([k, c]) => {
        const p = H.unkey(k);
        return [p.x - mx, p.y - my, c.holding || 0, String(c.label || 0), c.shade || 0].join(' ');
    }).sort().join(',');
}
const groupOps = {cw: 'ccw', ccw: 'cw', '180': '180', mirror: 'mirror', swap: 'swap'};
const wholeOps = {cw: d => H.rotate60(d, 1), ccw: d => H.rotate60(d, -1), '180': d => H.rotate(d),
    mirror: d => H.reflect(d), swap: d => H.swapColors(d)};
let gfail = 0, gcount = 0;
diagrams.forEach((d, i) => {
    const orig = H.parseTag(d).diagram;
    if (offBoard(orig) || !orig.visible.size) {
        return;
    }
    const cells = H.takeCells(orig, orig.visible);
    for (const op of Object.keys(groupOps)) {
        const t = H.transformCells(cells, op);
        const back = H.transformCells(t, groupOps[op]);
        const whole = H.clone(orig);
        gcount++;
        const ok = wholeOps[op](whole) !== false;
        if (normalized(back) !== normalized(cells) ||
                ok && normalized(t) !== normalized(H.takeCells(whole, whole.visible))) {
            if (gfail++ < 3) {
                console.log(`cells ${op} d${i} (${d.page}) differs`);
            }
        }
    }
    let six = cells;
    for (let j = 0; j < 6; j++) {
        six = H.transformCells(six, 'cw');
    }
    gcount++;
    if (normalized(six) !== normalized(cells)) {
        gfail++;
    }
});
console.log(`cells: ${gcount - gfail} of ${gcount} groups turned and reflected correctly`);
process.exit(failures || wfail || efail || gfail ? 1 : 0);
