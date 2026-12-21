// Copy hexboard.js and hexboard.css into board_gui.html, which uses
// them for its preview and must remain a single file. Run this after
// changing either of them.
//
// Usage: node tools/embed_gui.js [--check]
//
// With --check, only report (and exit with status 1) if the copies
// in board_gui.html are out of date.

const fs = require('fs');
const path = require('path');

const root = path.join(__dirname, '..');
const gui = path.join(root, 'board_gui.html');

function embed(html) {
    for (const [tag, id, file] of [['style', 'hexboard-css', 'hexboard.css'], ['script', 'hexboard-js', 'hexboard.js']]) {
        const open = `<${tag} id="${id}">`, close = `</${tag}>`;
        const i = html.indexOf(open);
        const j = html.indexOf(close, i);
        if (i < 0 || j < 0) {
            throw new Error(`board_gui.html has no ${open}`);
        }
        let text = fs.readFileSync(path.join(root, file), 'utf8');
        if (text.includes(close)) {
            throw new Error(`${file} contains ${close}`);
        }
        if (!text.endsWith('\n')) {
            text += '\n';
        }
        html = html.slice(0, i + open.length) + '\n' + text + html.slice(j);
    }
    return html;
}

const html = fs.readFileSync(gui, 'utf8');
const updated = embed(html);
if (process.argv[2] === '--check') {
    if (updated !== html) {
        console.log('board_gui.html has an old copy of hexboard.js or hexboard.css: run node tools/embed_gui.js');
        process.exit(1);
    }
} else if (updated !== html) {
    fs.writeFileSync(gui, updated);
    console.log('Updated board_gui.html');
}
