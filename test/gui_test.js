// Test the core of the diagram editor (board_gui.html) against
// hexboard.php:
//
// 1. Parsing and rendering: for each diagram, the editor must produce
//    exactly the HTML that hexboard.php produces.
// 2. Writing: the markup that the editor writes for a diagram must
//    produce the same HTML in hexboard.php as the original markup
//    (apart from warnings).
//
// Usage: node gui_test.js HEXBOARD_PHP DIAGRAMS_JSON [WORKDIR]
//
// Requires php. Diagrams with frames are skipped (not supported by the
// editor yet).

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

const all = JSON.parse(fs.readFileSync(diagramsJson, 'utf8'));
const diagrams = all.filter(d => !(d.args.moves !== undefined || /<frame\b/.test(d.input || '')));
console.log(`${diagrams.length} diagrams (${all.length - diagrams.length} with frames skipped)`);

const ref = phpRender(diagrams, 'orig.json');
let failures = 0;
const written = [];
let lenOrig = 0, lenNew = 0;
diagrams.forEach((d, i) => {
    const r = H.parseTag(d);
    const mine = H.render(r.diagram, ref[i].id, r.warnings);
    if (mine !== ref[i].html) {
        if (failures++ < 5) {
            let j = 0;
            while (mine[j] === ref[i].html[j]) j++;
            console.log(`render d${i} (${d.page}) differs at ${j}:\n  php: ${ref[i].html.slice(Math.max(0, j - 80), j + 120)}\n  js:  ${mine.slice(Math.max(0, j - 80), j + 120)}`);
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
process.exit(failures || wfail ? 1 : 0);
