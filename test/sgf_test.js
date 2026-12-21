// Test the SGF import of the diagram editor (../board_gui.html): the
// markup that it makes for SGF game records, and its errors.
//
// Usage: node sgf_test.js

'use strict';
const fs = require('fs');
const path = require('path');

const html = fs.readFileSync(path.join(__dirname, '..', 'board_gui.html'), 'utf8');
const core = /<script id="hexdiagram">([\s\S]*?)<\/script>/.exec(html)[1];
const H = new Function(core + '; return HexDiagram;')();

// [name, sgf, expected markup and warnings, or expected error]
const cases = [
    ['example on the wiki', `(;AP[HexGui:0.10.GIT]FF[4]GM[11]SZ[7]C[Example game]
  ;B[c5]C[This opening is too strong. White will definitely swap it.]
  ;W[swap-pieces];B[c4];W[c5];B[a6];W[c6]C[Good.]
  ;B[a7];W[b5];B[a5];W[b3]
  (;B[d2]C[See the next variation for what happens if Black plays b4.]
   ;W[b4];B[d4];W[e5];B[resign];)
  (;B[b4];W[d2]
   ;AB[a2][b2][c1][d1][d4][d5][e1][e5][f1][f5][g5]
   C[Note that White is connected by templates, requiring only the area shown.])
 )`, {markup: `<hexboard size="7x7">
<frame>Example game</frame>
<frame move="R 1:c5">This opening is too strong. White will definitely swap it.</frame>
<frame move="S:swap"/>
<frame move="R c4"/>
<frame move="B c5"/>
<frame move="R a6"/>
<frame move="B c6">Good.</frame>
<frame move="R a7"/>
<frame move="B b5"/>
<frame move="R a5"/>
<frame move="B b3"/>
<frame move="R d2">See the next variation for what happens if Black plays b4.</frame>
<frame move="B b4"/>
<frame move="R d4"/>
<frame move="B e5"/>
<frame>Red resigns.</frame>
</hexboard>`, warnings: ['The game has variations; only the main line was imported']}],
    ['setup, escapes, special moves', `(;FF[4]GM[11]SZ[6:7]AB[a1][b2]AW[c3]PL[W]C[A puzzle\\: Blue <b>to</b> move.\\
Same line.
Next line.]
;W[d4];B[swap-sides];C[comment only];W[e5]LB[a1:x];B[pass];W[resign])`, {markup: `<hexboard size="7x6">
<frame contents="R a1 b2 B c3" tomove="blue">A puzzle: Blue &lt;b>to&lt;/b> move.Same line.
Next line.</frame>
<frame move="B 1:d4"/>
<frame>Red swaps sides.

comment only</frame>
<frame move="B e5"/>
<frame>Red passes.</frame>
<frame>Blue resigns.</frame>
</hexboard>`, warnings: ['Left out: LB']}],
    ['not a move', '(;GM[11]SZ[5];B[z9];W[b2])', {markup: `<hexboard size="5x5">
<frame/>
<frame move="B 1:b2"/>
</hexboard>`, warnings: ['Not a move: B[z9]']}],
    ['position only', '(;FF[4]GM[11]SZ[5]AB[a1][b2]AW[c3]PL[W])', {markup:
        '<hexboard size="5x5" contents="R a1 b2 B c3" tomove="blue"/>', warnings: []}],
    ['position with a comment', '(;FF[4]GM[11]SZ[5]AB[a1]C[Hi])', {markup: `<hexboard size="5x5">
<frame contents="R a1">Hi</frame>
</hexboard>`, warnings: []}],
    ['swap-sides', '(;FF[4]GM[11]SZ[5];B[c3];W[swap-sides];W[b2])', {markup: `<hexboard size="5x5">
<frame/>
<frame move="R 1:c3"/>
<frame contents="R S:c3">Blue swaps sides.</frame>
<frame move="B b2"/>
</hexboard>`, warnings: []}],
    ['two games', '(;GM[11]SZ[4]PB[Ann]PW[Bob];B[a1])(;GM[11]SZ[3]GN[Second];B[b2];W[swap-pieces])', {markup: `<hexboard size="4x4">
<frame/>
<frame move="R 1:a1"/>
</hexboard>`, warnings: ['The file has 2 games; only the first was imported']}],
    ['not Hex', '(;GM[1]SZ[19];B[aa])', 'This SGF file is not for Hex (GM[1], where Hex is 11).'],
    ['unterminated', '(;GM[11]SZ[5];B[a1', 'Not a valid SGF file: unterminated value at position 18'],
    ['too large', '(;GM[11]SZ[30];B[a1])', 'The board is larger than 26x26.'],
];

let failed = 0;

// Choosing among several games.
{
    const sgf = '(;GM[11]SZ[4]PB[Ann]PW[Bob];B[a1])(;GM[11]SZ[3]GN[Second];B[b2];W[swap-pieces])';
    const games = JSON.stringify(H.sgfGames(sgf));
    const second = H.sgfToMarkup(sgf, 1);
    const want = '<hexboard size="3x3">\n<frame/>\n<frame move="R 1:b2"/>\n<frame move="S:swap"/>\n</hexboard>';
    if (games !== JSON.stringify(['Game 1: Ann vs. Bob, 1 move', 'Game 2: Second, 2 moves']) ||
        second.markup !== want || second.warnings.length) {
        failed++;
        console.log('FAILED: choosing a game\n' + games + '\n' + second.markup + '\n' + second.warnings);
    }
}
for (const [name, sgf, expected] of cases) {
    let result, error = null;
    try {
        result = H.sgfToMarkup(sgf);
    } catch (e) {
        error = e.message;
    }
    let ok;
    if (typeof expected === 'string') {
        ok = error === expected;
    } else {
        ok = !error && result.markup === expected.markup &&
            JSON.stringify(result.warnings) === JSON.stringify(expected.warnings) &&
            H.parseTag(H.findTags(result.markup)[0]).warnings.length === 0;
    }
    if (!ok) {
        failed++;
        console.log('FAILED: ' + name + '\n' + (error || result.markup + '\n' + JSON.stringify(result.warnings)));
    }
}
console.log((cases.length - failed) + ' of ' + cases.length + ' SGF cases passed');
process.exit(failed ? 1 : 0);
