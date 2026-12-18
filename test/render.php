<?php
// Render diagrams (as extracted by extract_diagrams.py) to an HTML
// page, outside of MediaWiki. Works with PHP 5.5.
//
// Usage: php render.php HEXBOARD_PHP DIAGRAMS_JSON [OPTIONS] > out.html
//
// Options:
//   --only=1,5,7     render only the diagrams with these indices
//   --head=FILE      insert the contents of FILE into <head>
//   --body=FILE      insert the contents of FILE at the top of <body>
//   --foot=FILE      insert the contents of FILE at the end of <body>
//   --source         show each diagram's source below it

// Minimal stand-ins for the MediaWiki classes used by hexboard.php.
class ParserOutput {
    public function addModules($m) {}
}
class Parser {
    public function getOutput() { return new ParserOutput(); }
}
class PPFrame {}

$hexboard_php = $argv[1];
$diagrams = json_decode(file_get_contents($argv[2]), true);
$opts = array();
for ($i = 3; $i < count($argv); $i++) {
    $parts = explode("=", $argv[$i], 2);
    $opts[$parts[0]] = count($parts) > 1 ? $parts[1] : true;
}

require $hexboard_php;

$only = NULL;
if (isset($opts["--only"])) {
    $only = array_map("intval", explode(",", $opts["--only"]));
}

function file_opt($opts, $key) {
    return isset($opts[$key]) ? file_get_contents($opts[$key]) : "";
}

echo "<!DOCTYPE html>\n<html><head><meta charset=\"utf-8\">\n";
echo "<style>.case { margin: 0 0 1em 0; display: flow-root; } .case h3 { font: bold 13px sans-serif; margin: 1em 0 0.2em 0; } pre { font-size: 11px; white-space: pre-wrap; color: #555; }</style>\n";
echo file_opt($opts, "--head");
echo "</head><body>\n";
echo file_opt($opts, "--body");

$indices = $only === NULL ? array_keys($diagrams) : $only;
foreach ($indices as $i) {
    $d = $diagrams[$i];
    $parser = new Parser();
    $frame = new PPFrame();
    if ($d["tag"] == "hex") {
        $html = hexboardOldTag($d["input"], $d["args"], $parser, $frame);
    } else {
        $html = hexboardNewTag($d["input"], $d["args"], $parser, $frame);
    }
    echo "<div class=\"case\" id=\"d{$i}\">";
    if (isset($opts["--source"])) {
        echo "<h3>" . htmlspecialchars($d["page"]) . "</h3>";
    }
    echo $html;
    if (isset($opts["--source"])) {
        $src = "<{$d["tag"]}";
        foreach ($d["args"] as $k => $v) {
            $src .= "\n  {$k}=\"{$v}\"";
        }
        $src .= $d["tag"] == "hex" ? ">{$d["input"]}</hex>" : "\n  />";
        echo "<details><summary style=\"font-size: 11px; color: #555\">source</summary><pre>" . htmlspecialchars($src) . "</pre></details>";
    }
    echo "</div>\n";
}
echo file_opt($opts, "--foot");
echo "</body></html>\n";
