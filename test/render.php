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
//   --frames         for diagrams with a predefined move sequence, also
//                    render each frame k separately, with id dI-fK (for
//                    frames_test.js)

// Minimal stand-ins for the MediaWiki classes used by hexboard.php.
class ParserOutput {
    public function addModules($m) {}
}
class Parser {
    public function getOutput() { return new ParserOutput(); }
    // A rough approximation of MediaWiki's wikitext parser: links,
    // external links, bold, italics, and paragraphs.
    public function recursiveTagParse($text, $frame = NULL) {
        $text = htmlspecialchars($text, ENT_NOQUOTES);
        $text = preg_replace('/\[\[([^|\]]*)\|([^\]]*)\]\]/', '<a href="#">$2</a>', $text);
        $text = preg_replace('/\[\[([^\]]*)\]\]/', '<a href="#">$1</a>', $text);
        $text = preg_replace('/\[(https?:[^ \]]*) ([^\]]*)\]/', '<a href="$1">$2</a>', $text);
        $text = preg_replace("/'''(.*?)'''/", '<b>$1</b>', $text);
        $text = preg_replace("/''(.*?)''/", '<i>$1</i>', $text);
        $paras = preg_split('/\n\s*\n/', trim($text));
        return '<p>' . implode("</p>\n<p>", $paras) . '</p>';
    }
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
echo "<style>.case { margin: 0 0 1em 0; display: flow-root; } .case h3 { font: bold 13px sans-serif; margin: 1em 0 0.2em 0; } .tleft { float: left; clear: left; margin: 0.5em 1.4em 1.3em 0; } .tright { float: right; clear: right; margin: 0.5em 0 1.3em 1.4em; } pre { font-size: 11px; white-space: pre-wrap; color: #555; }</style>\n";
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
        if ($d["tag"] == "hex") {
            $src .= ">{$d["input"]}</hex>";
        } else if (isset($d["input"]) && trim($d["input"]) !== "") {
            $src .= ">{$d["input"]}</hexboard>";
        } else {
            $src .= "\n  />";
        }
        echo "<details><summary style=\"font-size: 11px; color: #555\">source</summary><pre>" . htmlspecialchars($src) . "</pre></details>";
    }
    echo "</div>\n";
    $has_frames = isset($d["args"]["moves"]) || (isset($d["input"]) && strpos($d["input"], "<frame") !== false);
    if (isset($opts["--frames"]) && $d["tag"] == "hexboard" && $has_frames) {
        for ($k = 0; ; $k++) {
            $args = $d["args"];
            $args["frame"] = (string)$k;
            $html = hexboardNewTag($d["input"], $args, $parser, $frame);
            if (strpos($html, "Invalid frame") !== false || strpos($html, "hexboard-frames") === false) {
                break;
            }
            echo "<div class=\"case\" id=\"d{$i}-f{$k}\">{$html}</div>\n";
        }
    }
}
echo file_opt($opts, "--foot");
echo "</body></html>\n";
