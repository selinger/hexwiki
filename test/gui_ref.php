<?php
// Render diagrams (as extracted by extract_diagrams.py) with
// hexboard.php, for gui_test.js. The attributes of <hexboard> tags are
// normalized as MediaWiki does. Writes a JSON list with the HTML of
// each diagram and the number of the diagram on the page (which
// hexboard.php uses in ids).
//
// Usage: php gui_ref.php HEXBOARD_PHP DIAGRAMS_JSON > ref.json

class ParserOutput {
    public function addModules($m) {}
}
class Parser {
    public function getOutput() { return new ParserOutput(); }
    public function recursiveTagParse($text, $frame = NULL) { return $text; }
}
class PPFrame {}

require $argv[1];
$diagrams = json_decode(file_get_contents($argv[2]), true);
$out = array ();
foreach ($diagrams as $d) {
    $id = $GLOBALS["global_counter"];
    if ($d["tag"] == "hex") {
        $html = hexboardOldTag($d["input"], $d["args"], new Parser(), new PPFrame());
    } else {
        $args = array ();
        foreach ($d["args"] as $k => $v) {
            $args[$k] = trim(preg_replace('/[\t\r\n ]+/', ' ', $v));
        }
        $html = hexboardNewTag($d["input"], $args, new Parser(), new PPFrame());
    }
    $out[] = array ("id" => $id, "html" => $html);
}
echo json_encode($out);
