<?php

// Copyright (c) 2015 Thomas Plick, 2017 Tom Ace, 2020, 2026 Peter Selinger.
// License: GNU General Public License v3, see LICENSE for details.

$wgHooks['ParserFirstCallInit'][] = 'hexboardInit';

// Hook our callback function into the parser
function hexboardInit( Parser $parser ) {
    $parser->setHook( 'hex', 'hexboardOldTag' );
    $parser->setHook( 'hexboard', 'hexboardNewTag' );
    return true;
}

// Register the JavaScript and CSS that make the boards playable. They
// are loaded (via ResourceLoader) on every page that contains a board.
// Note: ResourceLoader in MediaWiki 1.23 only understands ES5, so
// hexboard.js must not use any newer JavaScript syntax.
$wgResourceModules['ext.hexboard'] = array(
    'scripts' => array( 'hexboard.js' ),
    'styles' => array( 'hexboard.css' ),
    'localBasePath' => __DIR__,
    'remoteBasePath' => hexboard_remote_base_path(),
);

// Calculate the URL of the directory containing this file. This is
// only used by ResourceLoader in debug mode.
function hexboard_remote_base_path() {
    global $IP, $wgScriptPath;
    $ip = isset($IP) ? realpath($IP) : false;
    $dir = realpath(__DIR__);
    if ($ip !== false && $dir !== false && strpos($dir, $ip) === 0) {
        $rel = str_replace(DIRECTORY_SEPARATOR, "/", substr($dir, strlen($ip)));
        return $wgScriptPath . $rel;
    }
    return $wgScriptPath . "/extensions";
}

// ----------------------------------------------------------------------
// * General purpose

// We provide some general-purpose functions that are either missing
// or broken in PHP 5.
class G
{
    // PHP 5 lacks a proper function for integer division, and using
    // (int)($num/$den) and hoping for the best makes me
    // uneasy. 
    // 
    // Calculate floor($num/$den) as an exact integer value. Note:
    // always rounding down, not towards zero. The denominator must
    // not be 0.
    public static function intdiv($num, $den) {
        if ($den < 0) {
            $den = -$den;
            $num = -$num;
        }
        $mod = $num % $den;
        if ($mod < 0) {
            $mod += $den;
        }
        return (int)(($num-$mod) / $den);
    }

    // A mathematically accurate modulo function. The returned modulus
    // is >= 0.
    public static function intmod($num, $den) {
        if ($den < 0) {
            $den = -$den;
        }
        $mod = $num % $den;
        if ($mod < 0) {
            $mod += $den;
        }
        return $mod;
    }

    // The substr function in PHP 5 is broken: it returns false
    // instead of "" when extracting the last 0 characters of a
    // string.
    public static function substr($string, $start, $length = NULL) {
        if ($length === NULL) {
            $s = substr($string, $start);
        } else {
            $s = substr($string, $start, $length);
        }
        return is_string($s) ? $s : "";
    }

    // Look up a key in an array, falling back on a default value if
    // not present. This is needed to avoid excessive NOTICE-level
    // error messages in the web server log. PHP 7 (maybe) has a
    // special operator '??' for this, but it is lacking in PHP 5.
    public static function lookup($array, $key, $default) {
        if (array_key_exists($key, $array)) {
            return $array[$key];
        } else {
            return $default;
        }
    }

}

// ----------------------------------------------------------------------
// * Logging

// A simple logging facility.
class Log 
{
    // A global variable to hold log messages and warnings.
    static function init() {
        global $log_output;
        $log_output = array ();
    }
    
    // Write a debug message.
    static function debug($string) {
        global $log_output;
        
        $log_output[] = "DEBUG: " . htmlspecialchars($string, ENT_QUOTES) . "<br>";
    }
    
    // Write a user warning. We use this for things like syntax errors in
    // the Hex tags. The message is plain text, which can contain text
    // from the tag, so it is escaped here.
    static function warning($string) {
        global $log_output;
        
        $log_output[] = "<font color=\"red\">WARNING: " . htmlspecialchars($string, ENT_QUOTES) . "</font><br>";
    }
    
    // Retrieve log and warning messages.
    static function get() {
        global $log_output;
        $s = implode("", $log_output);
        Log::init();
        return $s;
    }
}

// ----------------------------------------------------------------------
// * Diagram counter

// It is useful to give each diagram on the page a unique id.  We
// implement this with a global counter, using the fact that the PHP
// file is loaded once per page, not once per diagram.

$global_counter = 0;

// Return a different integer on each call.
function global_counter() {
    global $global_counter;
    return $global_counter++;
}


// ----------------------------------------------------------------------
// * Data structures

// The code is organized into a frontend (which parses the <hex> and
// <hexboard> tags) and a backend (which generates the SVG output).
// Some data structures and functions that are common to both frontend
// and backend are defined here.

// ----------------------------------------------------------------------
// ** Naming of rows and columns

// We limit the size of the Hex board to 26 x 26 (among other reasons,
// to avoid crashing the server if a user requests a gigantic board).
// But this limitation is not hardwired in the code. Change the next
// two constants to permit larger boards. Note that columns will then
// be labelled as a..z, aa..zz, aaa..zzz and so on.
const HEX_MAX_ROWS = 26;
const HEX_MAX_COLUMNS = 26;

// Internally, we use (x,y) to denote the Hex cell at column x and row
// y, both zero-based. For example, a1 = (0,0), a2 = (0,1). The
// following functions convert between coordinates and their
// human-friendly string representation.

function hex_row_to_string ($y) {
    return (string)($y + 1);
}

function hex_row_from_string ($s) {
    return (int)$s - 1;
}

// Convert a column number to its name: a..z, aa..zz, aaa..zzz, and so
// on.
function hex_col_to_string ($x) {
    if ($x < 0) {
        return "!" . hex_col_to_string(-1-$x);
    } else if ($x < 26) {
        return chr(97 + $x);
    } else {
        $rest = hex_col_to_string(G::intdiv($x, 26) - 1);
        $last = hex_col_to_string($x % 26);
        return $rest . $last;
    }
}

// The inverse of hex_col_to_string(). The input must be well-formed,
// or else we return NULL.
function hex_col_from_string ($s) {
    if ($s[0] === "!") {
        return -1 - hex_col_from_string(G::substr($s, 1));
    }
    $len = strlen($s);
    $acc = -1;
    for ($i = 0; $i < $len; $i++) {
        $o = ord($s[$i]);
        if ($o >= ord("a") && $o <= ord("z")) {
            $v = $o - ord("a");
        } else if ($o >= ord("A") && $o <= ord("Z")) {
            $v = $o - ord("A");
        } else {
            return NULL;
        }
        $acc = ($acc + 1) * 26 + $v;
    }
    return $acc;
}

// ----------------------------------------------------------------------
// ** Points.

// A point (x,y) represents a location on an integer grid. When
// identifying points with Hex cells, the points are zero-based and list 
// column before row. In other words, a1 = (0,0), a2 = (0,1), b1 = (1,0).
class Point
{
    public $x;
    public $y;

    public function __construct($x, $y) {
        $this->x = $x;
        $this->y = $y;
    }

    public function __toString() {
        return "({$this->x},{$this->y})";
    }

    // Convert a point to a string, to be used as an array index.
    // The representation is optimized for simplicity, not readability.
    public function toIndex() {
        return "{$this->x},{$this->y}";
    }

    // The inverse of toIndex(). The input string must be well-formed.
    public static function fromIndex($s) {
        $parts = explode(",", $s);
        $x = (int)$parts[0];
        $y = (int)$parts[1];
        return new Point((int)$parts[0], (int)$parts[1]);
    }

    // Convert a point to a Hex cell name, e.g., in the format a1.
    public function toCellName() {
        $col = hex_col_to_string($this->x);
        $row = hex_row_to_string($this->y);
        return "{$col}{$row}";
    }

    // Convert a Hex cell name to a point. Must be well-formed, or
    // else we return NULL.
    public static function fromCellName($s) {
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $c = $s[$i];
            if (ord($c) < ord("a") || ord($c) > ord("z")) {
                break;
            }
        }
        if ($i == 0) {
            return NULL;
        }
        for ($j = $i; $j < $len; $j++) {
            $c = $s[$j];
            if (ord($c) < ord("0") || ord($c) > ord("9")) {
                break;
            }
        }
        if ($j == $i || $j < $len) {
            return NULL;
        }
        $col = G::substr($s, 0, $i);
        $row = G::substr($s, $i, $j-$i);
        $x = hex_col_from_string($col);
        $y = hex_row_from_string($row);
        return new Point($x, $y);
    }
}

// ----------------------------------------------------------------------
// Point maps

// A PointMap is a key-value dictionary where the keys are Points.
// This is a thin wrapper around PHP arrays, but relieves us of having
// to convert between points and their string labels throughout the
// code. It also provides a convenient way to supply a default value
// for keys that are not set.
class PointMap
{
    private $points;  // an array of values.
    private $default; // the default value to use when not set.

    public function __construct($default) {
        $this->points = array ();
        $this->default = $default;
    }

    // Reset the map to empty.
    public function reset() {
        $this->points = array ();
    }

    // Insert a key-value pair into the map.
    public function insert($p, $val) {
        $this->insert_index($p->toIndex(), $val);
    }

    private function insert_index($s, $val) {
        $this->points[$s] = $val;
    }

    // Delete a key from the map.
    public function delete($p) {
        $this->delete_index($p->toIndex());
    }

    private function delete_index($s) {
        unset($this->points[$s]);
    }
    
    // Check whether a key is a member of the map.
    public function member($p) {
        return $this->member_index($p->toIndex());
    }

    private function member_index($s) {
        return array_key_exists($s, $this->points);
    }
   
    // Look up the value associated with a key. Return the default
    // value if none is present.
    public function lookup($p) {
        return $this->lookup_index($p->toIndex());
    }

    private function lookup_index($s) {
        if ($this->member_index($s)) {
            return $this->points[$s];
        } else {
            return $this->default;
        }
    }

    // Return an array of all of the map's keys.
    public function keys() {
        $keys = array ();
        foreach ($this->points as $idx => $v) {
            $keys[] = Point::fromIndex($idx);
        }
        return $keys;
    }

    public function __toString() {
        $text = array ();
        foreach ($this->keys() as $p) {
            $v = $this->lookup($p);
            $text[] = "{$p} => {$v}";
        }
        return "{" . implode(", ", $text) . "}";
    }
}

// ----------------------------------------------------------------------
// ** Sets of points

// A PointSet is a finite set of Points. It is implemented as a
// PointMap whose only possible value is "1".
class PointSet extends PointMap {
    // Construct an empty set.
    public function __construct() {
        parent::__construct(0);
    }

    public function add($p) {
        $this->insert($p, 1);
    }

    // Set the point's membership to $bool.
    public function set($p, $bool) {
        if ($bool) {
            $this->add($p);
        } else {
            $this->delete($p);
        }
    }

    // Return a list of all members of the set.
    public function members() {
        return $this->keys();
    }

    public function __toString() {
        $text = array ();
        foreach ($this->keys() as $p) {
            $text[] = "{$p}";
        }
        return "{" . implode(", ", $text) . "}";
    }

    // Construct the rectangle [0..w) x [0..h).
    public static function rectangle($w, $h) {
        $set = new PointSet();
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $set->add(new Point($x, $y));
            }
        }
        return $set;
    }
    
    // Add all the elements of the given set to the current set.
    public function union($set) {
        foreach ($set->members() as $p) {
            $this->add($p);
        }
    }

    // Remove all the elements of the given set from the current set.
    public function difference($set) {
        foreach ($set->members() as $p) {
            $this->delete($p);
        }
    }

    // Intersect the current set with the given set.
    public function intersection($set) {
        $oldpoints = $this->members();
        $this->reset();
        foreach ($oldpoints as $p) {
            if ($set->member($p)) {
                $this->add($p);
            }
        }
    }

    // Set operations.
    const UNION = 0;
    const DIFFERENCE = 1;
    const INTERSECTION = 2;

    // Apply the given operation.
    public function operation($op, $set) {
        switch ($op) {
        case PointSet::UNION:
            $this->union($set);
            break;
        case PointSet::DIFFERENCE:
            $this->difference($set);
            break;
        case PointSet::INTERSECTION:
            $this->intersection($set);
            break;
        }
    }

    // Add a line from $p0 to $p1 to the current set.
    public function add_line($p0, $p1) {
        if ($p0->x < $p1->x) {
            $this->line_auxx($p0, $p1);
        } else if ($p1->x < $p0->x) {
            $this->line_auxx($p1, $p0);
        } else if ($p0->y < $p1->y) {
            $this->line_auxy($p0, $p1);
        } else if ($p1->y < $p0->y) {
            $this->line_auxy($p1, $p0);
        } else {
            $this->add($p0);
        }
    }

    // Similar to add_line(), but assume $p0->x < $p1->x.
    private function line_auxx($p0, $p1) {
        $x0 = $p0->x;
        $y0 = $p0->y;
        $x1 = $p1->x;
        $y1 = $p1->y;
        $dx = $x1 - $x0;
        $dy = $y1 - $y0;
        for ($x=$x0; $x <= $x1; $x++) {
            if ($dy * ($x - $x0) % $dx == 0) {
                $y = $y0 + G::intdiv(($x - $x0) * $dy, $dx);
                $this->add(new Point($x, $y));
            }
        }
    }

    // Similar to add_line(), but assume $p0->y < $p1->y.
    private function line_auxy($p0, $p1) {
        $x0 = $p0->x;
        $y0 = $p0->y;
        $x1 = $p1->x;
        $y1 = $p1->y;
        $dx = $x1 - $x0;
        $dy = $y1 - $y0;
        for ($y=$y0; $y <= $y1; $y++) {
            if ($dx * ($y - $y0) % $dy == 0) {
                $x = $x0 + G::intdiv(($y - $y0) * $dx, $dy);
                $this->add(new Point($x, $y));
            }
        }
    }

    // Construct a set by joining the given points with lines.
    public function multiline($path) {
        $len = count($path);
        if ($len == 0) {
            return new PointSet();
        }
        $set = new PointSet();
        $set->add($path[0]);
        for ($i = 1; $i < $len; $i++) {
            $set->add_line($path[$i-1], $path[$i]);
        }
        return $set;        
    }

    // Construct a set by filling a polygon of points. Points that lie
    // in the interior of the polygon (according to the non-zero
    // winding number rule) and points that lie on the boundary are
    // included.
    public function fill($path) {
        if (empty($path)) {
            return new PointSet();
        }
        $fill = new PointMap(0);
        $stroke = new PointSet();
        $last = end($path);
        foreach ($path as $p) {
            $stroke->add_line($last, $p);
            PointSet::add_fill_line($fill, $last, $p);
            $last = $p;
        }
        $stroke->apply_fill($fill);
        return $stroke;
    }

    // Update the "fill" data structure with a line from (x0,y0) to
    // (x1,y1). This means: invert all points that are to the right of
    // this line minus its topmost point. For efficiency, the "fill"
    // data structure stores differences between pixels, rather than
    // pixels themselves.
    private static function add_fill_line($fill, $p0, $p1) {
        if ($p0->y <= $p1->y) {
            PointSet::add_fill_line_aux($fill, -1, $p0, $p1);
        } else {
            PointSet::add_fill_line_aux($fill, 1, $p1, $p0);
        }
    }

    // Like add_fill_line, but also assume $y0 <= $y1.
    private static function add_fill_line_aux($fill, $w, $p0, $p1) {
        $x0 = $p0->x;
        $y0 = $p0->y;
        $x1 = $p1->x;
        $y1 = $p1->y;
        $dx = $x1 - $x0;
        $dy = $y1 - $y0;
        for ($y=$y0; $y<$y1; $y++) {
            $x = G::intdiv(($y-$y0)*$dx, $dy) + $x0 + 1;
            $p = new Point($x, $y);
            $fill->insert($p, $fill->lookup($p) + $w);
        }
    }

    // Add the set of points represented by the "fill" data structure
    // to the current set.
    private function apply_fill($fill) {
        // determine the bounding rectangle
        $xmin = NULL;
        $xmax = NULL;
        $ymin = NULL;
        $ymax = NULL;
        foreach ($fill->keys() as $p) {
            $x = $p->x;
            $y = $p->y;
            if ($xmin === NULL || $x < $xmin) {
                $xmin = $x;
            }
            if ($xmax === NULL || $x > $xmax) {
                $xmax = $x;
            }
            if ($ymin === NULL || $y < $ymin) {
                $ymin = $y;
            }
            if ($ymax === NULL || $y > $ymax) {
                $ymax = $y;
            }
        }
        if ($xmin === NULL) {
            return;
        }
        for ($y = $ymin; $y <= $ymax; $y++) {
            $winding = 0;
            for ($x = $xmin; $x < $xmax; $x++) {
                $p = new Point($x, $y);
                $winding += $fill->lookup($p);
                if ($winding != 0) {  // non-zero winding number rule
                    $this->add($p);
                }
            }
        }
    }
}

// ----------------------------------------------------------------------
// ** Hex board

// A data structure holding all the information about a board.
// This is what the parser outputs and the backend inputs.
class Board 
{
    // Values for coords. The code assumes that NONE converts to false
    // and all other values convert to true.
    const NONE = 0;    // show no coordinates
    const PARTIAL = 1; // show coordinates only next to visible cells
    const FULL = 2;    // show coordinates even next to invisible cells

    // Constants for holdings and shading.
    const BLANK = 0;
    const RED = 1;
    const BLUE = 2;
    const SHADING = 3;

    // Constants for shades.
    const SHADE_NONE = 0;
    const SHADE_GRAY = 1;
    const SHADE_RED = 2;
    const SHADE_BLUE = 3;

    // Constants for edges.
    const TOP = "top";
    const BOTTOM = "bottom";
    const LEFT = "left";
    const RIGHT = "right";

    // Board geometry:
    public $rows;  // number of rows (height).
    public $cols;  // number of columns (width).
    public $coords;  // show which coordinates? Assign NONE, PARTIAL, FULL to
                     // LEFT, RIGHT, TOP, BOTTOM. Undefined = NONE.
    public $edges;   // which edges are visible? Assign true/false to
                     // LEFT, RIGHT, TOP, BOTTOM. Undefined = false.
    public $visible; // a PointSet specifying which cells are visible

    // Board contents:
    public $holdings; // a PointMap assigning EMPTY, RED, or BLUE to cells.
    public $labels;   // a PointMap assigning labels to cells. Each
                      // label is either a number, a single letter, or
                      // one of the special values "star", "plus",
                      // "minus", or "arrow0" .. "arrow11". The values
                      // 0 and "" both represent no label.
    public $shading;  // a PointMap assigning a shade to cells.

    // CSS properties:
    public $float;  // CSS float. "left", "right", "inline", or ""

    // Interactivity:
    public $play = true;    // can the user place stones on the board?
    public $tomove = NULL;  // RED, BLUE, or NULL (= determine automatically)
    public $name = NULL;    // a name, for {{cell}} and {{frame}} links
    public $controls = NULL; // "fixed", "dynamic", or NULL (= automatic)

    // Predefined move sequence:
    public $frames = NULL;  // an array of HexFrame objects, or NULL
    public $frame = 0;      // the index of the frame that is shown initially

    // Whether the buttons below the board take up room on the page
    // (see "controls" in hexboard_parse_frames()).
    public function fixed_controls()
    {
        if ($this->controls !== NULL) {
            return $this->controls == "fixed";
        }
        if ($this->frames !== NULL) {
            foreach ($this->frames as $f) {
                if ($f->comment !== NULL) {
                    return true;
                }
            }
        }
        return false;
    }

    // Some accessor functions
    public function coords($key) {
        return G::lookup($this->coords, $key, Board::NONE);
    }

    public function edges($key) {
        return G::lookup($this->edges, $key, false);
    }

    public static function otherPlayer($player) {
        switch ($player) {
        case Board::RED:
            return Board::BLUE;
            break;
        case Board::BLUE:
            return Board::RED;
            break;
        default:
            return $player;
            break;
        }
    }

    // Determine whose turn it is (RED or BLUE). This is only a
    // heuristic guess; authors should use the "tomove" attribute if
    // it matters. The user can also change it with the "color"
    // button.
    public function toMove() {
        // An explicit "tomove" attribute takes precedence.
        if ($this->tomove !== NULL) {
            return $this->tomove;
        }
        // If there are numbered stones, the player who did not play
        // the highest numbered one moves (e.g., after a numbered
        // intrusion into a template, it is the defender's turn).
        $highest = NULL;
        $player = NULL;
        foreach ($this->visible->members() as $p) {
            $piece = $this->holdings->lookup($p);
            $label = $this->labels->lookup($p);
            if (($piece != Board::RED && $piece != Board::BLUE)
                || !preg_match('/^[1-9][0-9]*$/', (string)$label)) {
                continue;
            }
            $n = (int)$label;
            if ($highest === NULL || $n > $highest) {
                $highest = $n;
                $player = $piece;
            } else if ($n == $highest && $piece != $player) {
                $player = NULL;  // ambiguous
            }
        }
        if ($player !== NULL) {
            return Board::otherPlayer($player);
        }
        // If only one player's edges are shown, we assume the
        // diagram is about that player's connection (e.g., an edge
        // template), so the other player moves (e.g., intrudes).
        $red_edges = $this->edges(Board::TOP) || $this->edges(Board::BOTTOM);
        $blue_edges = $this->edges(Board::LEFT) || $this->edges(Board::RIGHT);
        if ($red_edges && !$blue_edges) {
            return Board::BLUE;
        }
        if ($blue_edges && !$red_edges) {
            return Board::RED;
        }
        // Otherwise, count stones. Red moves first.
        $red = 0;
        $blue = 0;
        foreach ($this->visible->members() as $p) {
            $piece = $this->holdings->lookup($p);
            if ($piece == Board::RED) {
                $red++;
            } else if ($piece == Board::BLUE) {
                $blue++;
            }
        }
        return $red > $blue ? Board::BLUE : Board::RED;
    }
}

// ----------------------------------------------------------------------
// * Parsing of <hex> tag

function hexboardOldTag($input, array $args, Parser $parser, PPFrame $frame)
{
    Log::init();

    $input = str_replace("\n", " ", $input);
    $input = str_replace("\t", " ", $input);
    $input = str_replace(",", " ", $input);
    $parts = explode(" ", $input);
    
    $rows = 0;
    $cols = 0;
    $holdings = new PointMap(Board::BLANK);
    $labels = new PointMap("");
    $shading = new PointMap(Board::SHADE_NONE);
    $coords = array();

    $current_move = 1;
    $numbered = false;
    $current_player = 1;
    $alternate = true;

    $n_on = false;

    foreach ($parts as $part) {
        if (!$part) {
            continue;
        }

        $first = $part[0];
        $rest = G::substr($part, 1);

        if ($first == "R") {
            if ($rows === 0) {
                $rows = intval($rest);
            } else {
                $move_number = hexboard_old_extract_move_number($rest);
                $cell_name = hexboard_old_extract_cell_name($rest);
                if ($n_on) {
                    $move_number = $current_move;
                    $current_move++;
                }
                $p = Point::fromCellName($cell_name);
                if ($p === NULL) {
                    Log::warning("Invalid cell name: {$cell_name}");
                } else {
                    $holdings->insert($p, Board::RED);
                    $labels->insert($p, $move_number);
                }
            }
        } else if ($first == "C") {
            $cols = intval($rest);
        } else if ($first == "V") {
            $move_number = hexboard_old_extract_move_number($rest);
            $cell_name = hexboard_old_extract_cell_name($rest);
            if ($n_on) {
                $move_number = $current_move;
                $current_move++;
            }
            $p = Point::fromCellName($cell_name);
            if ($p === NULL) {
                Log::warning("Invalid cell name: {$cell_name}");
            } else {
                $holdings->insert($p, Board::RED);
                $labels->insert($p, $move_number);
            }
        } else if ($first == "H" || $first == "B") {
            $move_number = hexboard_old_extract_move_number($rest);
            $cell_name = hexboard_old_extract_cell_name($rest);
            if ($n_on) {
                $move_number = $current_move;
                $current_move++;
            }
            $p = Point::fromCellName($cell_name);
            if ($p === NULL) {
                Log::warning("Invalid cell name: {$cell_name}");
            } else {
                $holdings->insert($p, Board::BLUE);
                $labels->insert($p, $move_number);
            }
        } else if ($first == "S" || $first == "*") {
            $cell_name = $rest;
            $p = Point::fromCellName($cell_name);
            if ($p === NULL) {
                Log::warning("Invalid cell name: {$cell_name}");
            } else {
                $holdings->delete($p);
                $labels->insert($p, "star");
            }
        } else if ($first == "P" || $first == "+") {
            $cell_name = $rest;
            $p = Point::fromCellName($cell_name);
            if ($p === NULL) {
                Log::warning("Invalid cell name: {$cell_name}");
            } else {
                $holdings->delete($p);
                $labels->insert($p, "plus");
            }
        } else if ($part == "MH" || $part == "MB") {
            $current_player = 2;
        } else if ($part == "MV" || $part == "MR") {
            $current_player = 1;
        } else if ($first == "M") {
            $move = hexboard_old_extract_move_number($rest);
            if ($move) {
                $current_move = $move;
            }
            $cell_name = hexboard_old_extract_cell_name($rest);
            $p = Point::fromCellName($cell_name);
            if ($p === NULL) {
                Log::warning("Invalid cell name: {$cell_name}");
            } else {
                $labels->insert($p, $current_move);
                $holdings->insert($p, $current_player);
            }
            $current_move++;
            $current_player = Board::otherPlayer($current_player);
        } else if ($part == "numbered") {
            $numbered = true;
        } else if ($part == "unnumbered") {
            $numbered = false;
        } else if ($part == "N:on") {
            $n_on = true;
        } else if ($part == "N:off") {
            $n_on = false;
        } else if ($part == "red") {
            $current_player = 1;
            $alternate = false;
        } else if ($part == "blue") {
            $current_player = 2;
            $alternate = false;
        } else if ($part == "play") {
            $alternate = true;
        } else if (ctype_lower($first) && strlen($part) <= 3) {
            $cell_name = $part;
            $p = Point::fromCellName($cell_name);
            if ($p === NULL) {
                Log::warning("Invalid cell name: {$cell_name}");
            } else {
                $holdings->insert($p, $current_player);
                $labels->insert($p, $numbered ? $current_move : "");
            }
            if ($numbered) {
                $current_move++;
            }
            if ($alternate) {
                $current_player = 3 - $current_player;
            }
        } else if (preg_match('/^([0-9]+):(.*)/', $part, $matches)) {
            $rowname = $matches[1];
            $contents = $matches[2] ? $matches[2] : "";
            $row = hex_row_from_string($rowname);
            
            $len = strlen($contents);
            if ($len > HEX_MAX_COLUMNS) {
                $len = HEX_MAX_COLUMNS;
            }

            for ($i = 0; $i < $len; $i++) {
                $p = new Point($i, $row);
                $holdings->insert($p, hexboard_holding_row_element($contents[$i]));
                $labels->insert($p, hexboard_movenumber_row_element($contents[$i]));
            }
        } else if ($part == "Q1" || $part == "labels") {
            $coords = array (Board::LEFT => Board::PARTIAL, Board::TOP => Board::PARTIAL);
        } else if ($part == "Q0") {  
            $coords = array();
        } else {
            Log::warning("Unrecognized token: {$part}");
        }
    }

    if ($rows < 0) { 
        $rows = 0; 
    }
    if ($cols < 0) { 
        $cols = 0; 
    }
    if ($rows > HEX_MAX_ROWS) { 
        $rows = HEX_MAX_ROWS;
    }
    if ($cols > HEX_MAX_COLUMNS) { 
        $cols = HEX_MAX_COLUMNS; 
    }

    $visible = PointSet::rectangle($cols, $rows);

    $board = new Board;
    $board->rows = $rows;
    $board->cols = $cols;
    $board->coords = $coords;
    $board->visible = $visible;
    $board->edges = array (
        Board::LEFT => true,
        Board::TOP => true, 
        Board::RIGHT => true, 
        Board::BOTTOM => true
    );
    $board->holdings = $holdings;
    $board->labels = $labels;
    $board->shading = $shading;
    $board->float = "";

    $parser->getOutput()->addModules('ext.hexboard');
    return T_SVG::hexboard_make_board($board) . Log::get();
}

function hexboard_holding_row_element($ch)
{
    if ($ch == "R" || $ch == "V") {
        return Board::RED;
    } else if ($ch == "B" || $ch == "H") {
        return Board::BLUE;
    } else {
        return Board::BLANK;
    }
}

function hexboard_movenumber_row_element($ch)
{
    if ($ch === "*" || $ch === "S") {
        return "star";
    } else if ($ch === "+" || $ch === "P") {
        return "plus";
    } else {
        return "";
    }
}

function hexboard_old_extract_move_number($s)
{
    $i = 0;
    $len = strlen($s);

    while ($i < $len && is_numeric($s[$i])) {
        $i++;
    }

    return intval(G::substr($s, 0, $i));
}

function hexboard_old_extract_cell_name($s)
{
    $i = 0;
    $len = strlen($s);

    while ($i < $len && is_numeric($s[$i])) {
        $i++;
    }

    return G::substr($s, $i);
}

// ----------------------------------------------------------------------
// * Parsing of <hexboard> tag

function hexboardNewTag($input, array $args, Parser $parser, PPFrame $frame)
{
    Log::init();
    $size_arg = G::lookup($args, "size", "");
    $size_parts = explode("x", $size_arg);
    if (count($size_parts) >= 2) {
        $rows = $size_parts[0];
        $cols = $size_parts[1];
    } else {
        $rows = $cols = $size_parts[0];
    }

    $rows = intval($rows);
    $cols = intval($cols);

    if ($rows < 0) { 
        $rows = 0; 
    }
    if ($cols < 0) {
        $cols = 0; 
    }
    if ($rows > HEX_MAX_ROWS) { 
        $rows = HEX_MAX_ROWS; 
    }
    if ($cols > HEX_MAX_COLUMNS) { 
        $cols = HEX_MAX_COLUMNS; 
    }

    $visible_arg = G::lookup($args, "visible", "");
    if (trim($visible_arg) == "") {
        $visible_arg = "all";
    }
    $visible_exp = new SetExpression($visible_arg);
    $visible = $visible_exp->parse_set($cols, $rows);

    $edges_arg = G::lookup($args, "edges", "");
    if (trim($edges_arg) == "") {
        // set default
        $edges_arg = "all";
    }
    $edges_parts = explode(" ", $edges_arg);
    $edges = array ();
    foreach ($edges_parts as $s) {
        switch ($s) {
        case "":
            break;
        case "hide":
        case "none":
            $edges = array ();
            break;
        case "all":
        case "show":
            $edges = array (
                Board::LEFT => true,
                Board::RIGHT => true,
                Board::TOP => true,
                Board::BOTTOM => true,
            );
            break;
        case "left":
        case "right":
        case "top":
        case "bottom":
            $edges[$s] = true;
            break;
        default:
            Log::warning("Unknown keyword in coords: {$s}");
            break;
        }
    }

    $coords_arg = G::lookup($args, "coords", "");
    if (trim($coords_arg) == "") {
        // set default
        $coords_arg = "top left";
    }
    $coords_parts = explode(" ", $coords_arg);
    $coords = array ();
    $coords_val = Board::PARTIAL;
    foreach ($coords_parts as $s) {
        switch ($s) {
        case "":
            break;
        case "hide":
        case "none":
            $coords = array ();
            break;
        case "show":
            $coords[Board::LEFT] = $coords_val;
            $coords[Board::TOP] = $coords_val;
            break;
        case "partial":
            $coords_val = Board::PARTIAL;
            break;
        case "full":
            $coords_val = Board::FULL;
            break;
        case "all":
            $coords[Board::LEFT] = $coords_val;
            $coords[Board::RIGHT] = $coords_val;
            $coords[Board::TOP] = $coords_val;
            $coords[Board::BOTTOM] = $coords_val;
            break;
        case "left":
        case "right":
        case "top":
        case "bottom":
            $coords[$s] = $coords_val;
            break;
        default:
            Log::warning("Unknown keyword in coords: {$s}");
            break;
        }
    }        

    $contents_arg = G::lookup($args, "contents", "");
    $holdings = new PointMap(Board::BLANK);
    $shading = new PointMap(Board::SHADE_NONE);
    $labels = new PointMap("");
    hexboard_apply_contents($contents_arg, $cols, $rows, $holdings, $shading, $labels);

    $float_arg = G::lookup($args, "float", "");
    if ($float_arg == "left") {
        $float = "left";
    } else if ($float_arg == "right") {
        $float = "right";
    } else if ($float_arg == "inline") {
        $float = "inline";
    } else {
        $float = "";
    }
    
    $board = new Board;
    $board->rows = $rows;
    $board->cols = $cols;
    $board->coords = $coords;
    $board->visible = $visible;
    $board->edges = $edges;
    $board->holdings = $holdings;
    $board->labels = $labels;
    $board->shading = $shading;
    $board->float = $float;

    // play="off" makes the board unplayable. It is deliberately left
    // out of the help page and the diagram editor until there is a use
    // case for it (the editor still keeps it in diagrams that have it).
    $play_arg = G::lookup($args, "play", "");
    switch (trim($play_arg)) {
    case "":
    case "on":
        $board->play = true;
        break;
    case "off":
        $board->play = false;
        break;
    default:
        Log::warning("Unknown value for play: {$play_arg}");
        break;
    }

    $tomove_arg = G::lookup($args, "tomove", "");
    switch (trim($tomove_arg)) {
    case "":
        break;
    case "red":
        $board->tomove = Board::RED;
        break;
    case "blue":
        $board->tomove = Board::BLUE;
        break;
    default:
        Log::warning("Unknown value for tomove: {$tomove_arg}");
        break;
    }

    $name_arg = trim(G::lookup($args, "name", ""));
    if ($name_arg != "") {
        if (preg_match('/^[A-Za-z0-9_.-]+$/', $name_arg) && $name_arg != "above" && $name_arg != "below") {
            $board->name = $name_arg;
        } else {
            Log::warning("Invalid name: {$name_arg}");
        }
    }

    $controls_arg = trim(G::lookup($args, "controls", ""));
    if ($controls_arg == "fixed" || $controls_arg == "dynamic") {
        $board->controls = $controls_arg;
    } else if ($controls_arg != "") {
        Log::warning("Unknown value for controls: {$controls_arg}");
    }

    hexboard_parse_frames($input, $args, $board, $parser, $frame);

    $parser->getOutput()->addModules('ext.hexboard');
    return T_SVG::hexboard_make_board($board) . Log::get();
}

// ----------------------------------------------------------------------
// * Predefined move sequences
//
// A diagram can contain a predefined sequence of frames, which the
// reader can step through. Each frame is stacked on top of the
// previous ones: it changes the board contents, but not its shape.
// There are two ways to specify the frames.
//
// The short form is a "moves" attribute, listing one move per frame.
// The diagram's "contents" are the first frame (the starting
// position):
//
//   <hexboard size="5x5" contents="R c3" moves="B 1:b3 c2 {E c3 B c4}"/>
//
// The full form lists the frames in the body of the tag. Each frame
// can have "contents" (in the same syntax as the diagram's "contents"
// attribute), a "move", a "tomove" attribute, and a comment, in wiki
// markup. The diagram's "contents", if any, are stacked under the
// first frame, which is the starting position:
//
//   <hexboard size="5x5">
//   <frame contents="R c3">The starting position.</frame>
//   <frame move="B 1:b3">A comment on move 1.</frame>
//   <frame move="c2"/>
//   </hexboard>
//
// The syntax of moves, which is used by "moves" and by the "move"
// attribute of frames, is:
//
//   [R|B] [label:]set   A stone of the given color on each cell of
//                       the set (usually one cell). Without R or B,
//                       the colors alternate, starting with whose
//                       turn it is in the starting position.
//   {contents}          Anything, in the syntax of "contents", e.g.,
//                       {R a2 B a3} or {E a2}.
//   [label:]swap        Swap pieces: replace the only stone on the
//                       board by a stone of the other color on the
//                       mirrored cell. The board must be square.
//                       Also written swap-pieces.
//   [label:]swap-sides  Swap sides: the only stone on the board
//                       stays, and so does the color to move.
//
// A move with a numeric label, e.g., 5:a1, turns on automatic
// numbering: the stones of the following frames are labelled 6, 7,
// ... (one number per frame, even for frames that are not numbered
// themselves). A move labelled 0, e.g., 0:a1, turns it off again.
// {contents} moves are never numbered, and a swap is labelled S.
//
// The "frame" attribute determines which frame is shown initially:
// "first", "last" (the default), or a number (0 is the first frame).
//
// The "controls" attribute determines how the buttons below the board
// (for stepping through the frames, or through the moves the reader
// played) are shown: "fixed", taking up room on the page, or
// "dynamic", floating over the page while the mouse is over the
// board. The default is "fixed" if a frame has a comment, and
// "dynamic" otherwise. On touch screens, they are always fixed.

class HexFrame
{
    public $holdings, $shading, $labels;  // the position (PointMaps)
    public $dot = NULL;       // the stone placed by this frame, if exactly one
    public $movecolor = NULL; // the color of this frame's (first) stone, if any
    public $next;             // whose turn it is after this frame
    public $tomove = NULL;    // whose turn it is in this frame (see below)
    public $comment = NULL;   // the comment, in HTML, or NULL
}

// The state while reading moves.
class HexMoveState
{
    public $holdings, $shading, $labels;  // the current position
    public $next;            // the color of the next move, by alternation
    public $pending = NULL;  // the color given by R or B for the next move
    public $counter = NULL;  // the automatic number of this frame, or NULL
}

// Split a list of moves at spaces, except inside brackets () or {}.
function hexboard_explode_moves($s)
{
    $out = array ();
    $cur = "";
    $nested = 0;
    $len = strlen($s);
    for ($i = 0; $i < $len; $i++) {
        $c = $s[$i];
        if ($nested == 0 && ctype_space($c)) {
            if ($cur !== "") {
                $out[] = $cur;
                $cur = "";
            }
            continue;
        }
        if ($c === "(" || $c === "{") {
            $nested++;
        } else if (($c === ")" || $c === "}") && $nested > 0) {
            $nested--;
        }
        $cur .= $c;
    }
    if ($cur !== "") {
        $out[] = $cur;
    }
    return $out;
}

// Apply a list of moves to the state $st, and record the stones placed
// in the frame $f.
function hexboard_apply_moves($text, $st, $cols, $rows, $visible, $f)
{
    $placed = array ();  // pairs (point, color)
    foreach (hexboard_explode_moves($text) as $tok) {
        if ($tok == "R" || $tok == "B") {
            $st->pending = $tok == "R" ? Board::RED : Board::BLUE;
            continue;
        }
        if ($tok[0] == "{") {
            if (substr($tok, -1) != "}") {
                Log::warning("Missing } in move: {$tok}");
                continue;
            }
            $inner = preg_replace('/\s+/', ' ', trim(substr($tok, 1, -1)));
            $before = clone $st->holdings;
            hexboard_apply_contents($inner, $cols, $rows, $st->holdings, $st->shading, $st->labels);
            // If this added exactly one stone, it counts as that
            // stone's move.
            $added = array ();
            foreach ($visible->members() as $p) {
                $h = $st->holdings->lookup($p);
                if (($h == Board::RED || $h == Board::BLUE) && $h != $before->lookup($p)) {
                    $added[] = array ($p, $h);
                }
            }
            if (count($added) == 1) {
                $st->next = Board::otherPlayer($added[0][1]);
            }
            $placed = array_merge($placed, $added);
            $st->pending = NULL;
            continue;
        }
        $cells = hexboard_extract_cell($tok);
        $label = hexboard_extract_label($tok);
        // The label: explicit, or the automatic number, if any. A
        // numeric label sets the automatic number.
        if (strpos($tok, ":") !== false) {
            if (is_int($label)) {
                $st->counter = $label > 0 ? $label : NULL;
            }
        } else if ($st->counter !== NULL) {
            $label = $st->counter;
        }
        if ($cells == "swap-pieces") {
            $cells = "swap";
        }
        // With automatic numbering, a swapped stone is labelled S (the
        // swap still counts as a move).
        if (($cells == "swap" || $cells == "swap-sides") && strpos($tok, ":") === false &&
            $st->counter !== NULL) {
            $label = "S";
        }
        if ($cells == "swap-sides") {
            $stones = array ();
            foreach ($visible->members() as $p) {
                $h = $st->holdings->lookup($p);
                if ($h == Board::RED || $h == Board::BLUE) {
                    $stones[] = $p;
                }
            }
            if (count($stones) != 1) {
                Log::warning("swap-sides: there must be exactly one stone on the board");
                continue;
            }
            // The stone stays, and so does the color to move: the
            // player who swapped now has the color of the stone, and
            // the other player moves next, with the other color.
            if ($label !== "") {
                $st->labels->insert($stones[0], $label);
            }
            $st->pending = NULL;
            continue;
        }
        if ($cells == "swap") {
            $stones = array ();
            foreach ($visible->members() as $p) {
                $h = $st->holdings->lookup($p);
                if ($h == Board::RED || $h == Board::BLUE) {
                    $stones[] = $p;
                }
            }
            if (count($stones) != 1) {
                Log::warning("swap: there must be exactly one stone on the board");
                continue;
            }
            if ($rows != $cols) {
                Log::warning("swap: the board must be square");
                continue;
            }
            $p = $stones[0];
            $q = new Point($p->y, $p->x);
            $color = Board::otherPlayer($st->holdings->lookup($p));
            $st->holdings->insert($p, Board::BLANK);
            $st->labels->insert($p, "");
            $st->holdings->insert($q, $color);
            $st->labels->insert($q, $label);
            $st->pending = NULL;
            $st->next = Board::otherPlayer($color);
            $placed[] = array ($q, $color);
            continue;
        }
        $color = $st->pending !== NULL ? $st->pending : $st->next;
        $st->pending = NULL;
        $exp = new SetExpression($cells);
        $set = $exp->parse_set($cols, $rows);
        foreach ($set->members() as $p) {
            $st->holdings->insert($p, $color);
            $st->labels->insert($p, $label);
            $placed[] = array ($p, $color);
        }
        $st->next = Board::otherPlayer($color);
    }
    if (count($placed) == 1) {
        $f->dot = $placed[0][0];
    }
    // The color of the frame's move, if its stones all have the same
    // color (see "tomove" in hexboard_parse_frames()).
    if (count($placed) > 0 && $f->movecolor === NULL) {
        $f->movecolor = $placed[0][1];
        foreach ($placed as $pc) {
            if ($pc[1] != $f->movecolor) {
                $f->movecolor = NULL;
                break;
            }
        }
    }
}

// Find the <frame> elements in the body of a <hexboard> tag. Return
// an array of pairs (attributes, body).
function hexboard_frame_elements($input)
{
    $elements = array ();
    if ($input === NULL) {
        return $elements;
    }
    $re = '/<frame\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)(\/>|>(.*?)<\/frame\s*>)/s';
    preg_match_all($re, $input, $matches, PREG_SET_ORDER);
    foreach ($matches as $m) {
        $attrs = array ();
        preg_match_all('/([a-zA-Z]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $m[1], $am, PREG_SET_ORDER);
        foreach ($am as $a) {
            $attrs[strtolower($a[1])] = isset($a[3]) ? $a[3] : $a[2];
        }
        $body = isset($m[3]) ? $m[3] : "";
        if (preg_match('/<frame\b/', $body)) {
            Log::warning("A diagram in a frame's comment cannot have frames of its own");
            return array ();
        }
        $elements[] = array ($attrs, $body);
    }
    $rest = trim(preg_replace($re, "", $input));
    if (preg_match('/<hexboard\b/', $rest)) {
        // MediaWiki ends the outer diagram at the inner diagram's
        // </hexboard>, so the outer diagram's frames are cut short.
        Log::warning("A diagram in a frame's comment cannot have frames of its own");
        return array ();
    }
    if ($rest !== "") {
        if (preg_match('/^.{40}/su', $rest, $m)) {
            $rest = $m[0] . "...";
        }
        Log::warning("Text outside of <frame> elements is ignored: " . $rest);
    }
    return $elements;
}

// Record the current position as a frame.
function hexboard_snapshot($f, $st)
{
    $f->holdings = clone $st->holdings;
    $f->shading = clone $st->shading;
    $f->labels = clone $st->labels;
    $f->next = $st->next;
}

// Read the predefined move sequence, if any, and set up the board to
// show the initial frame.
function hexboard_parse_frames($input, array $args, $board, Parser $parser, PPFrame $ppframe)
{
    $moves_arg = G::lookup($args, "moves", NULL);
    $elements = hexboard_frame_elements($input);
    if ($moves_arg === NULL && count($elements) == 0) {
        return;
    }
    if ($moves_arg !== NULL && count($elements) > 0) {
        Log::warning("Use either moves or <frame> elements, not both; moves is ignored");
        $moves_arg = NULL;
    }
    $cols = $board->cols;
    $rows = $board->rows;
    $visible = $board->visible;
    $st = new HexMoveState;
    $st->holdings = $board->holdings;
    $st->shading = $board->shading;
    $st->labels = $board->labels;
    $st->next = $board->toMove();
    $frames = array ();

    if ($moves_arg !== NULL) {
        $f = new HexFrame;
        hexboard_snapshot($f, $st);
        $frames[] = $f;
        $prefix = "";
        foreach (hexboard_explode_moves($moves_arg) as $tok) {
            if ($tok == "R" || $tok == "B") {
                $prefix .= "{$tok} ";
                continue;
            }
            $f = new HexFrame;
            hexboard_apply_moves($prefix . $tok, $st, $cols, $rows, $visible, $f);
            $prefix = "";
            hexboard_snapshot($f, $st);
            $frames[] = $f;
            if ($st->counter !== NULL) {
                $st->counter++;
            }
        }
    } else {
        foreach ($elements as $el) {
            $attrs = $el[0];
            $f = new HexFrame;
            foreach ($attrs as $key => $value) {
                switch ($key) {
                case "contents":
                    $value = preg_replace('/\s+/', ' ', $value);
                    hexboard_apply_contents($value, $cols, $rows, $st->holdings, $st->shading, $st->labels);
                    break;
                case "move":
                case "tomove":
                    break;
                default:
                    Log::warning("Unknown frame attribute: {$key}");
                    break;
                }
            }
            if (isset($attrs["move"])) {
                hexboard_apply_moves($attrs["move"], $st, $cols, $rows, $visible, $f);
            }
            if (isset($attrs["tomove"])) {
                switch (trim($attrs["tomove"])) {
                case "red":
                    $f->tomove = $st->next = Board::RED;
                    break;
                case "blue":
                    $f->tomove = $st->next = Board::BLUE;
                    break;
                default:
                    Log::warning("Unknown value for tomove: {$attrs["tomove"]}");
                    break;
                }
            }
            $body = trim($el[1]);
            if ($body !== "") {
                $f->comment = $parser->recursiveTagParse($body, $ppframe);
            }
            hexboard_snapshot($f, $st);
            $frames[] = $f;
            if ($st->counter !== NULL) {
                $st->counter++;
            }
        }
    }

    // Whose turn it is in each frame: the color of the next frame's
    // stone, if any, or else by alternation.
    $n = count($frames);
    for ($k = 0; $k < $n; $k++) {
        if ($frames[$k]->tomove === NULL) {
            if ($k + 1 < $n && $frames[$k + 1]->movecolor !== NULL) {
                $frames[$k]->tomove = $frames[$k + 1]->movecolor;
            } else {
                $frames[$k]->tomove = $frames[$k]->next;
            }
        }
    }

    $frame_arg = trim(G::lookup($args, "frame", "last"));
    if ($frame_arg == "first") {
        $initial = 0;
    } else if ($frame_arg == "last" || $frame_arg == "") {
        $initial = $n - 1;
    } else if (preg_match('/^[0-9]+$/', $frame_arg) && intval($frame_arg) < $n) {
        $initial = intval($frame_arg);
    } else {
        Log::warning("Invalid frame: {$frame_arg}");
        $initial = $n - 1;
    }

    $board->frames = $frames;
    $board->frame = $initial;
    $board->holdings = $frames[$initial]->holdings;
    $board->shading = $frames[$initial]->shading;
    $board->labels = $frames[$initial]->labels;
}

// Apply a "contents" string to the board contents ($holdings,
// $shading, $labels), on top of what is already there.
function hexboard_apply_contents($contents_arg, $cols, $rows, $holdings, $shading, $labels)
{
    $contents_parts = explode_well_bracketed(" ", $contents_arg);
    $value = Board::BLANK;

    foreach ($contents_parts as $s) {
        if ($s == "") {
        } else if ($s == "R") {
            $value = Board::RED;
        } else if ($s == "B") {
            $value = Board::BLUE;
        } else if ($s == "E") {
            $value = Board::BLANK;
        } else if ($s == "S") {
            $value = Board::SHADING;
        } else if ($value == Board::SHADING) {
            $cells = hexboard_extract_cell($s);
            $shade = hexboard_extract_shade($s);
            $exp = new SetExpression($cells);
            $set = $exp->parse_set($cols, $rows);
            foreach ($set->members() as $p) {
                $shading->insert($p, $shade);
            }
        } else {
            $cells = hexboard_extract_cell($s);
            $label = hexboard_extract_label($s);
            $exp = new SetExpression($cells);
            $set = $exp->parse_set($cols, $rows);
            foreach ($set->members() as $p) {
                $holdings->insert($p, $value);
                $labels->insert($p, $label);
            }
        }
    }
}

// Similar to explode(), but $c will not be treated as a delimiter if
// it occurs between brackets. Nested brackets are respected.
// Example: explode_well_bracketed(" ", "a b (c d (e f))") = ["a",
// "b", "(c d (e f))"]. The delimiter $c should not itself contain
// brackets, or else the behavior is ill-defined.
function explode_well_bracketed($c, $s) {
    $len = strlen($s);
    $lenc = strlen($c);
    $out = array ();
    $cur = 0;
    $nested = 0;
    for ($i=0; $i<$len; $i++) {
        if ($nested == 0 && G::substr($s, $i, $lenc) === $c) {
            // found delimiter
            $out[] = G::substr($s, $cur, $i-$cur);
            $cur = $i + $lenc;
            $i += $lenc - 1;
        } else if ($s[$i] === "(") {
            $nested++;
        } else if ($nested > 0 && $s[$i] === ")") {
            $nested--;
        }
    }
    $out[] = G::substr($s, $cur, $i-$cur);
    return $out;
}

function hexboard_extract_cell($s)
{
    $parts = explode(":", $s);
    if (count($parts) == 1) {
        return $parts[0];
    } else {
        return $parts[1];
    }
}

function is_letter($s)
{
    return preg_match('/^[a-zA-Z]$/', $s);
}

function hexboard_extract_label($s)
{
    $parts = explode(":", $s);
    if (count($parts) == 1) {
        return 0;
    }
    $label = $parts[0];

    $assoc = array (
        "*" => "star",
        "+" => "plus",
        "-" => "minus",
        "↑" => "arrow0",
        "↗" => "arrow2",
        "→" => "arrow3",
        "↘" => "arrow4",
        "↓" => "arrow6",
        "↙" => "arrow8",
        "←" => "arrow9",
        "↖" => "arrow10",
    );

    if (array_key_exists($label, $assoc)) {
        return $assoc[$label];
    } else if (is_letter($label)) {
        return $label;
    } else if (preg_match('/^[0-9]+$/', $label)) {
        return intval($label);
    } else if (preg_match('/^arrow\(([0-9]+)\)$/', $label, $matches)) {
        $clock = intval($matches[1]) % 12;
        return "arrow{$clock}";
    } else if ($label == "") {
        return "";
    } else {
        Log::warning("Invalid label: {$label}");
        return "";
    }
}

function hexboard_extract_shade($s)
{
    $parts = explode(":", $s);
    if (count($parts) == 1) {
        return Board::SHADE_GRAY;
    }
    switch ($parts[0]) {
    case "none":
        return Board::SHADE_NONE;
        break;
    case "gray":
    case "grey":
        return Board::SHADE_GRAY;
        break;
    case "red":
        return Board::SHADE_RED;
        break;
    case "blue":
        return Board::SHADE_BLUE;
        break;
    default:
        Log::warning("Unknown shading: " . $parts[0]);
        return Board::SHADE_GRAY;
        break;
    }
}

// ----------------------------------------------------------------------
// ** Parsing of set expressions.

// Set expressions are defined as follows:
// 
// <cell> is a cell name, such as a1.
//
// <cells> is a list of cells, which can be comma or whitespace
// separated (or a combination thereof).
//
// <atomic> ::= <cell>[--<cell>]* 
//            | area(<cells>) 
//            | line(<cells>)
//            | (<set>)
//            | all
//            | none
// 
// <set> ::= (<sign>? <atomic>)*
// 
// Examples:
// 
// a1                    - the cell a1
// a1--a5                - the line from a1 to a5, i.e., {a1, a2, a3, a4, a5}
// a1--a3--c3            - polyline {a1, a2, a3, b3, c3}
// line(a1, a5)          - synonym of a1--a5
// area(a1, a3, a4, d1)  - the polygon with corners a1, a3, a4, d1.
// set1 - set2           - the difference between two sets
// set1 + set2           - the union of two sets
// -set                  - the complement of a set - synonym of all - set.
// 
// These can be used in various attributes, such as:
// 
// visible="area(a1,a3,a4,d1) - b2"
// contents="R 1:area(a1,a3,a4,d1) 2:line(b5,c3) E *:e4--e7"
// 
// Any set expression that contains spaces must be enclosed in
// parentheses if it appears as part of a list of things that are
// themselves separated by spaces. For example
// 
// contents="R 1:a1 a2"
// 
// is different from
//
// contents="R 1:(a1 a2)"
//
// The latter could also be written contents="R 1:a1+a2

class SetExpression {
    private $text;
    private $previous_text;

    public function __construct($s) {
        $this->text = (string)$s;
    }

    // Lexing

    // A token is either a cell name, a bracketed expression, "+",
    // "-", "--", or one of the keywords "line", "area", "all",
    // "none".  Whitespace and commas between tokens are ignored.

    // Token types
    const CELL = 0;      // a cell name, such as a1
    const BRACKET = 1;   // a well-bracketed string "(...)"
    const PLUS = 2;      // "+"
    const MINUS = 3;     // "-"
    const LINE = 4;      // "--"
    const KEYWORD = 5;   // a keyword, such as "area"
    const ERROR = 6;     // unrecognized token
    const EOF = 7;       // end of string

    // Read the next token.
    public function read_token() {
        $text = $this->text;
        $this->previous_text = $text;
        while (true) {
            $c = G::substr($text, 0, 1);
            if (ctype_space($c) || $c == ",") {
                $text = G::substr($text, 1);
            } else {
                break;
            }
        }
        if ($text === "") {
            return ["type" => SetExpression::EOF];
        } else if (G::substr($text, 0, 2) === "--") {
            $this->text = G::substr($text, 2);
            return ["type" => SetExpression::LINE, "text" => "--"];
        } else if ($c === "+") {
            $this->text = G::substr($text, 1);
            return ["type" => SetExpression::PLUS, "text" => "+"];
        } else if ($c === "-") {
            $this->text = G::substr($text, 1);
            return ["type" => SetExpression::MINUS, "text" => "-"];
        } else if ($c === "(") {
            // find matching parenthesis.
            $parcount = 0;
            for ($i=0; $i<strlen($text); $i++) {
                $d = $text[$i];
                if ($d === "(") {
                    $parcount++;
                } else if ($d === ")") {
                    $parcount--;
                }
                if ($parcount == 0) {
                    break;
                }
            }
            if ($parcount != 0) {
                $this->text = G::substr($text, 1);
                return ["type" => SetExpression::ERROR,
                        "value" => "Unclosed parenthesis"
                        ];
            } else {
                $this->text = G::substr($text, $i+1);
                return ["type" => SetExpression::BRACKET,
                        "value" => G::substr($text, 1, $i-1),
                        "text" => G::substr($text, 0, $i+1)
                        ];
            }
        } else if (preg_match('/^[a-z]+[1-9][0-9]*/', $text, $matches)) {
            $cell_name = $matches[0];
            $cell = Point::fromCellName($cell_name);
            $this->text = G::substr($text, strlen($cell_name));
            $col = $cell->x;
            $row = $cell->y;
            if ($col < 0 || $col >= HEX_MAX_COLUMNS || $row < 0 || $row >= HEX_MAX_ROWS) {
                return ["type" => SetExpression::ERROR,
                        "value" => "Invalid cell name: {$cell_name}"
                        ];
            }
            return ["type" => SetExpression::CELL,
                    "value" => $cell,
                    "text" => "{$cell_name}"
                    ];
        } else if (preg_match('/^[a-zA-Z]+/', $text, $matches)) {
            $value = $matches[0];
            $this->text = G::substr($text, strlen($value));
            return ["type" => SetExpression::KEYWORD,
                    "value" => $value,
                    "text" => $value
                    ];
        } else {
            $this->text = G::substr($text, 1);
            return ["type" => SetExpression::ERROR,
                    "value" => "Illegal character: '$c'"];
        }
    }

    // Return a list of tokens.
    public function tokenize() {
        $tokens = array ();
        while (true) {
            $tok = $this->read_token();
            if ($tok["type"] === SetExpression::EOF) {
                break;
            }
            $tokens[] = $tok;
        }
        return $tokens;
    }

    // Parse a set expression and return a set.
    public function parse_set($width, $height) {

        $tokens = $this->tokenize();
        $len = count($tokens);
        $set = new PointSet();
        if ($len > 0 && $tokens[0]["type"] == SetExpression::MINUS) {
            $set = $set->rectangle($width, $height);
        }
        $op = PointSet::UNION;
        for ($i = 0; $i < count($tokens); $i++) {
            $tok = $tokens[$i];
            switch ($tok["type"]) {
            case SetExpression::PLUS:
                $op = PointSet::UNION;
                break;
            case SetExpression::MINUS:
                $op = PointSet::DIFFERENCE;
                break;
            case SetExpression::LINE:
                Log::warning("Unexpected symbol: --");
                break;
            case SetExpression::CELL:
                $points = array ();
                $points[] = $tok["value"];
                while ($i+2 < $len 
                       && $tokens[$i+1]["type"] == SetExpression::LINE
                       && $tokens[$i+2]["type"] == SetExpression::CELL) {
                    $points[] = $tokens[$i+2]["value"];
                    $i += 2;
                }
                $set1 = $set->multiline($points);
                $set->operation($op, $set1);
                break;
            case SetExpression::BRACKET:
                $nested = $tok["value"];
                $exp1 = new SetExpression($nested);
                $set1 = $exp1->parse_set($width, $height);
                $set->operation($op, $set1);
                break;
            case SetExpression::KEYWORD:
                $keyword = $tok["value"];
                switch ($keyword) {
                case "all":
                    $set1 = $set->rectangle($width, $height);
                    $set->operation($op, $set1);
                    break;
                case "none":
                    $set1 = new PointSet();
                    $set->operation($op, $set1);
                    break;
                case "line":
                    if ($i+1 >= $len || $tokens[$i+1]["type"] != SetExpression::BRACKET) {
                        Log::warning("keyword 'line' needs an argument");
                        break;
                    }
                    $args = $tokens[$i+1]["value"];
                    $exp1 = new SetExpression($args);
                    $cells = $exp1->parse_celllist();
                    $set1 = $set->multiline($cells);
                    $set->operation($op, $set1);                    
                    $i++;
                    break;
                case "area":
                    if ($i+1 >= $len || $tokens[$i+1]["type"] != SetExpression::BRACKET) {
                        Log::warning("keyword 'area' needs an argument");
                        break;
                    }
                    $args = $tokens[$i+1]["value"];
                    $exp1 = new SetExpression($args);
                    $cells = $exp1->parse_celllist();
                    $set1 = $set->fill($cells);
                    $set->operation($op, $set1);                    
                    $i++;
                    break;
                default:
                    Log::warning("Unknown keyword: $keyword");
                    break;
                }
                break;
            case SetExpression::ERROR:
                Log::warning($tok["value"]);
                break;
            }
        }
        return $set;
    }

    // Parse a list of cells and return an array
    public function parse_celllist() {
        $tokens = $this->tokenize();
        $len = count($tokens);
        $cells = array ();
        for ($i = 0; $i < count($tokens); $i++) {
            $tok = $tokens[$i];
            switch ($tok["type"]) {
            case SetExpression::CELL:
                $cells[] = $tok["value"];
                break;
            case SetExpression::ERROR:
                Log::warning($tok["value"]);
                break;
            case SetExpression::BRACKET:
                Log::warning("Unexpected: '(', expecting cell name");
                break;
            default:
                Log::warning("Unexpected: '" . $tok["text"] . "', expecting cell name");
                break;
            }
        }
        return $cells;
    }

}

// ----------------------------------------------------------------------
// * SVG backend

class T_SVG {
    // Adjustable sizes listed below are in viewport coordinate units.
    // Each hex cell is 142 units wide and 164 units tall. These
    // numbers are 2*71 and 4*41. The fraction 71/41 arises in the
    // continued fraction expansion of sqrt(3). It follows that the
    // units 142 and 164 yield an unreasonably good approximation of a
    // true regular hexgon (the distortion is less than 0.02 percent,
    // or about 1 in 5000).

    private $HEX_LINE_WIDTH = 5;
    private $EDGE_LINE_WIDTH = 30;
    private $FILL_COLOR = "#f6f6f6";
    private $HEX_GRID_COLOR = "black";
    private $HORIZ_COLOR = "blue";
    private $HORIZ_RING_COLOR = "black";
    private $VERT_COLOR = "red";
    private $VERT_RING_COLOR = "black";
    private $CIRC_RADIUS = 50;
    private $CIRC_LABEL_COLOR = "white";
    private $COORD_LABEL_COLOR = "black";
    private $LETTER_LABEL_COLOR = "black";
    private $color_from_shade = array (
        Board::SHADE_GRAY => "#c8c8c8",
        Board::SHADE_RED => "#ffc4c0",
        Board::SHADE_BLUE => "#c0d8ff",
    );

    private $svg_142;   // 142 viewport units (hex cell width) in svg units
    private $svg_unit_name;  // "px" or "mm"
    
    private $wid, $hgt;
    private $view_wid, $view_hgt;
    private $svg_wid, $svg_hgt;
    private $x, $y;
    private $visible;
    private $PADDING = 33;   // room for edges plus small safe zone of whitespace
    private $west_offset, $north_offset, $east_offset, $south_offset;
    private $xorigin, $yorigin;
    private $wid_suffix, $hgt_suffix;
    private $minrow, $maxrow, $mincol, $maxcol;
    private $board;

    // Calculate the viewport coordinates for the center of the
    // hexagon at cell coordinates ($row, $col). Note: cell
    // coordinates are 0-based.
    private function ij_to_xy($row, $col) 
    {
        $this->x =  71 * (2 * $col + $row) + $this->xorigin + 71; 
        $this->y = 123 *             $row  + $this->yorigin + 82;
    }

    public function __construct($board, $scale)
    {
        // $scale is a string specifying rendered width (in px or mm)
        //  of each hex cell, e.g.:  "38px", "10mm"

        $this->board = $board;
        $this->wid = $board->cols | 0;
        $this->hgt = $board->rows | 0;
        $this->visible = $board->visible;

        $this->svg_142 = intval($scale);
        if      ($this->svg_142 > 0 && strstr($scale, "px")) {
            $this->svg_unit_name = "px";
        } else if ($this->svg_142 > 0 && strstr($scale, "mm")) {
            $this->svg_unit_name = "mm";
        } else {  // bad scale request, use default
            $this->svg_142 = 38;
            $this->svg_unit_name = "px";
        }

        $this->wid_suffix = "_{$this->wid}w";
        $this->hgt_suffix = "_{$this->hgt}h";

        // Calculate bounding box of the cell area, based on what is
        // actually visible.
        $minrow = NULL;
        $maxrow = NULL;
        $mincol = NULL;
        $maxcol = NULL;
        $minxoff = NULL;
        $maxxoff = NULL;
        foreach ($this->visible->members() as $p) {
            $col = $p->x;
            $row = $p->y;
            $xoff = 2 * $col + $row;
            if ($minrow === NULL || $row < $minrow) {
                $minrow = $row;
            }
            if ($maxrow === NULL || $row > $maxrow) {
                $maxrow = $row;
            }
            if ($mincol === NULL || $col < $mincol) {
                $mincol = $col;
            }
            if ($maxcol === NULL || $col > $maxcol) {
                $maxcol = $col;
            }
            if ($minxoff === NULL || $xoff < $minxoff) {
                $minxoff = $xoff;
            }
            if ($maxxoff === NULL || $xoff > $maxxoff) {
                $maxxoff = $xoff;
            }
        }
        if ($minrow === NULL) {
            $minrow = 0;
            $maxrow = 0;
            $mincol = 0;
            $maxcol = 0;
            $minxoff = 0;
            $maxxoff = 0;
        }

        $this->minrow = $minrow;
        $this->maxrow = $maxrow;
        $this->mincol = $mincol;
        $this->maxcol = $maxcol;

        if ($this->board->coords(Board::LEFT) == Board::FULL) {
            $minxoff = 2 * $mincol + $minrow;
        }

        if ($this->board->coords(Board::RIGHT) == Board::FULL) {
            $maxxoff = 2 * $maxcol + $maxrow;
        }

        // calculate wid/hgt of bounding box of vertices in the perimeter path
        $bbox_wid =  71 * ($maxxoff - $minxoff + 2);
        $bbox_hgt = 123 * ($maxrow - $minrow + 1) + 41;

        // wid/hgt in viewport coords includes space for labels, edges, margin
        $this->west_offset = $this->PADDING + ($this->board->coords(Board::LEFT) ? 71 : 0);
        $this->north_offset = $this->PADDING + ($this->board->coords(Board::TOP) ? 47 : 0);
        $this->east_offset = $this->PADDING + ($this->board->coords(Board::RIGHT) ? 71 : 0);
        $this->south_offset = $this->PADDING + ($this->board->coords(Board::BOTTOM) ? 47 : 0);
        $this->xorigin = $this->west_offset - 71 * $minxoff;
        $this->yorigin = $this->north_offset - 123 * $minrow;
        $this->view_wid = $bbox_wid + $this->west_offset  + $this->east_offset;
        $this->view_hgt = $bbox_hgt + $this->north_offset + $this->south_offset;
 
        // convert wid/hgt from viewpoint coords to svg units (mm or px)
        $this->svg_wid = (int)(($this->view_wid * $this->svg_142 + 71) / 142);
        $this->svg_hgt = (int)(($this->view_hgt * $this->svg_142 + 71) / 142);
    }

    private function style()
    {
        $text = array();
        $text[] = "<style>";
        $text[] = "  .edgepath  { fill:none; stroke-linecap:round; stroke-linejoin:round; stroke-width:$this->EDGE_LINE_WIDTH; }";
        $text[] = "  .bodypath  { fill:none; stroke-linecap:round; stroke-linejoin:round; stroke-width:$this->HEX_LINE_WIDTH; stroke:$this->HEX_GRID_COLOR; }";
        $text[] = "  .horizcirc { fill:$this->HORIZ_COLOR; stroke:$this->HORIZ_RING_COLOR; stroke-width:5; }";
        $text[] = "  .vertcirc { fill:$this->VERT_COLOR; stroke:$this->VERT_RING_COLOR; stroke-width:5; }";
        $text[] = "  .circlabel { fill:$this->CIRC_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:bold; text-anchor:middle; }";
        $text[] = "  .letterlabel { fill:$this->LETTER_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:middle; }";
        $text[] = "  .ilabel { fill:$this->COORD_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:middle; }";
        $text[] = "  .llabel { fill:$this->COORD_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:end; }";
        $text[] = "  .rlabel { fill:$this->COORD_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:start; }";
        $text[] = "</style>";
        return implode("", $text);
    }

    private function shadow_def()
    {
        $text = array();
        $text[] = "<filter id=\"shadow\" width=\"200%\" height=\"200%\">";
        $text[] = "<feGaussianBlur stdDeviation=\"10\" in=\"SourceAlpha\"/>";
        $text[] = "<feComponentTransfer><feFuncA type=\"linear\" slope=\"0.5\"/></feComponentTransfer>";
        $text[] = "</filter>";
        return implode("", $text);
    }

    private function edge_defs()
    {
        $text = array();
        $clip0x = "M0,0h-71h-2.5v-123h2.5h71"; // top left red edge not abutting blue
        $clip1x = "M0,0v1l-213,-123v-1h213"; // top left red edge abutting blue
        $clipx0 = "h71h2.5v123h-2.5z";  // top right red edge not abutting blue
        $clipx1 = "h71v1l-71,123z";   // top right red edge abutting blue
        $text[] = "<clipPath id=\"clip00\"><path d=\"{$clip0x}{$clipx0}\"/></clipPath>";
        $text[] = "<clipPath id=\"clip01\"><path d=\"{$clip0x}{$clipx1}\"/></clipPath>";
        $text[] = "<clipPath id=\"clip10\"><path d=\"{$clip1x}{$clipx0}\"/></clipPath>";
        $text[] = "<clipPath id=\"clip11\"><path d=\"{$clip1x}{$clipx1}\"/></clipPath>";
        $text[] = "<path id=\"edge00\" class=\"edgepath\" style=\"clip-path:url(#clip00);\" d=\"M-71,-41l71,-41l71,41\"/>";
        $text[] = "<path id=\"edge01\" class=\"edgepath\" style=\"clip-path:url(#clip01);\" d=\"M-71,-41l71,-41l71,41\"/>";
        $text[] = "<path id=\"edge10\" class=\"edgepath\" style=\"clip-path:url(#clip10);\" d=\"M-71,-41l71,-41l71,41\"/>";
        $text[] = "<path id=\"edge11\" class=\"edgepath\" style=\"clip-path:url(#clip11);\" d=\"M-71,-41l71,-41l71,41\"/>";
        return implode("", $text);
    }

    // Draw up to 4 pieces of colored edges around a single cell at
    // ($row, $col). The parameters $left, $right, $top, $bottom are
    // booleans to indicate whether the respective edge piece should
    // be drawn. Special corner styling is used where red and blue
    // edges meet.
    private function draw_cell_edges($row, $col, $left, $right, $top, $bottom)
    {
        $this->ij_to_xy($row, $col);
        $xx = $this->x;
        $yy = $this->y;

        // To reuse the edge shapes, we need a transformation that
        // swaps Red and Blue. Unfortunately a reflection about 30
        // degrees will not quite do, since the hexagons are not
        // actually completely regular. We need the unique matrix that
        // maps (142,0) to (71,123) and (0,164) to (142,-82).
        $matrix = "matrix(0.5,0.866197,0.865854,-0.5,0,0)";

        $text = array();
        if ($top) {
            $edge = "edge" . ($left ? "1" : "0") . ($right ? "1" : "0");
            $text[] = "<use xlink:href=\"#{$edge}\" style=\"stroke:{$this->VERT_COLOR}\" transform=\"translate({$xx},{$yy})\"/>";
        }
        if ($bottom) {
            $edge = "edge" . ($right ? "1" : "0") . ($left ? "1" : "0");
            $text[] = "<use xlink:href=\"#{$edge}\" style=\"stroke:{$this->VERT_COLOR}\" transform=\"translate({$xx},{$yy}) rotate(180)\"/>";
        }
        if ($left) {
            $edge = "edge" . ($top ? "1" : "0") . ($bottom ? "1" : "0");
            $text[] = "<use xlink:href=\"#{$edge}\" style=\"stroke:{$this->HORIZ_COLOR}\" transform=\"translate({$xx},{$yy}) {$matrix} \"/>";
        }
        if ($right) {
            $edge = "edge" . ($bottom ? "1" : "0") . ($top ? "1" : "0");
            $text[] = "<use xlink:href=\"#{$edge}\" style=\"stroke:{$this->HORIZ_COLOR}\" transform=\"translate({$xx},{$yy}) {$matrix} rotate(180)\"/>";
        }
        return implode("", $text);
    }

    private function draw_edges()
    {
        $text = array();
        for ($row = 0; $row < $this->hgt; $row++) {
            for ($col = 0; $col < $this->wid; $col++) {
                if (!$this->visible->member(new Point($col, $row))) {
                    continue;
                }
                $top = $this->board->edges(Board::TOP) && $row == 0;
                $bottom = $this->board->edges(Board::BOTTOM) && $row == $this->hgt - 1;
                $left = $this->board->edges(Board::LEFT) && $col == 0;
                $right = $this->board->edges(Board::RIGHT) && $col == $this->wid - 1;
                $text[] = $this->draw_cell_edges($row, $col, $left, $right, $top, $bottom);
            }
        }
        return implode("", $text);
    }

    private function fill_bbox()
    {
        return "<path fill=\"lightgray\" stroke=\"none\" d=\"M0,0v{$this->view_hgt}h{$this->view_wid}v-{$this->view_hgt}z\"/>";
    }

    private function hexes_def($id)
    {
        $path = array();
        for ($row = 0; $row < $this->hgt; $row++) {
            for ($col = 0; $col < $this->wid; $col++) {
                if (!$this->visible->member(new Point($col, $row))) {
                    continue;
                }
                $this->ij_to_xy($row, $col);
                $xx = $this->x - 71;
                $yy = $this->y - 41;
                $path[] = "M{$xx},{$yy}v82l71,41l71,-41v-82l-71-41z";
            }
        }
        $p = implode("", $path);
        return "<path id=\"hexes{$id}\" class=\"bodypath\" style=\"fill:$this->FILL_COLOR;\" d=\"{$p}\"/>";
    }

    private function shadow($id)
    {
        return "<use xlink:href=\"#hexes{$id}\" transform=\"translate(10,20)\" filter=\"url(#shadow)\"/>";
    }

    private function rows($id)
    {
        return "<use xlink:href=\"#hexes{$id}\"/>";
    }

    public function draw_circle($row, $col, $player) 
    {
        $this->ij_to_xy($row, $col);
        $class_name = $player == Board::RED ? 'vertcirc' : 'horizcirc';
        $text = "<circle class=\"$class_name\" cx=\"$this->x\" cy=\"$this->y\" r=\"$this->CIRC_RADIUS\"/>";
        return $text;
    }

    // Labels are styled differently depending on whether they are on
    // a stone or on an empty cell. The following constants are used
    // to specify the styling.
    const STYLE_CIRCLABEL = 0;
    const STYLE_LETTERLABEL = 1;

    public function draw_label($row, $col, $label, $style)
    {
        if ($label === "" || $label === 0 || $label === "0") {
            return;
        } else if ($label === "star") {
            return $this->draw_star($row, $col, $style);
        } else if ($label === "plus") {
            return $this->draw_plus($row, $col, $style);
        } else if ($label === "minus") {
            return $this->draw_minus($row, $col, $style);
        } else if (G::substr($label, 0, 5) === "arrow") {
            $dir = intval(G::substr($label, 5));
            return $this->draw_arrow($row, $col, $dir, $style);
        } else {
            return $this->draw_string($row, $col, (string)$label, $style);
        }
    }

    public function draw_string($row, $col, $label, $style)
    {
        $this->ij_to_xy($row, $col);
        // Labels of 3 or more characters (e.g., move numbers >= 100)
        // use a smaller font, so that they fit on a stone.
        $size = strlen($label) >= 3 ? 50 : 67;
        $xx = $this->x;
        $yy = $this->y + ($size == 67 ? 22 : 17);
        $class = $style == T_SVG::STYLE_CIRCLABEL ? "circlabel" : "letterlabel";
        $text = "<text class=\"$class\" font-size=\"$size\" x=\"$xx\" y=\"$yy\">$label</text>";
        return $text;
    }
    
    public function draw_plus($row, $col, $style)
    {
        $this->ij_to_xy($row, $col);
        $x1 = $this->x - 25;  $x2 = $this->x + 25;
        $y1 = $this->y - 25;  $y2 = $this->y + 25;
        $color = $style == T_SVG::STYLE_CIRCLABEL ? $this->CIRC_LABEL_COLOR : $this->LETTER_LABEL_COLOR;
        $width = $style == T_SVG::STYLE_CIRCLABEL ? 9 : 8;
        return "<path stroke-linecap=\"butt\" stroke-width=\"$width\" stroke=\"$color\" d=\"M{$x1},{$this->y}L{$x2},{$this->y}M{$this->x},{$y1}L{$this->x},{$y2}\"/>";
    }
    
    public function draw_minus($row, $col, $style)
    {
        $this->ij_to_xy($row, $col);
        $x1 = $this->x - 25;  $x2 = $this->x + 25;
        $color = $style == T_SVG::STYLE_CIRCLABEL ? $this->CIRC_LABEL_COLOR : $this->LETTER_LABEL_COLOR;
        $width = $style == T_SVG::STYLE_CIRCLABEL ? 9 : 8;
        return "<path stroke-linecap=\"butt\" stroke-width=\"$width\" stroke=\"$color\" d=\"M{$x1},{$this->y}L{$x2},{$this->y}\"/>";
    }
    
    public function draw_arrow($row, $col, $dir, $style)
    {
        $this->ij_to_xy($row, $col);
        $x1 = -20;  $x2 = 20;
        $y1 = -25;  $y2 = 25;
        $y = -2;
        $angle = $dir * 30;
        $color = $style == T_SVG::STYLE_CIRCLABEL ? $this->CIRC_LABEL_COLOR : $this->LETTER_LABEL_COLOR;
        $width = $style == T_SVG::STYLE_CIRCLABEL ? 9 : 8;
        return "<path transform=\"translate({$this->x},{$this->y}) rotate({$angle})\" fill=\"none\" stroke-linecap=\"butt\" stroke-width=\"$width\" stroke=\"$color\" d=\"M{$x1},{$y}L0,{$y1}L{$x2},{$y}M0,{$y1}L0,{$y2}\"/>";
    }
    
    // The last move marker. Mirrors drawDot() in hexboard.js.
    public function draw_dot($row, $col)
    {
        $this->ij_to_xy($row, $col);
        return "<circle class=\"hexboard-lastmove\" cx=\"$this->x\" cy=\"$this->y\" r=\"12\" fill=\"white\" stroke=\"none\"/>";
    }

    public function draw_shade($row, $col, $shade)
    {
        $this->ij_to_xy($row, $col);
        $yy = $this->y + 82;
        $color = $this->color_from_shade[$shade];
        return "<path class=\"bodypath\" style=\"fill:$color;\" d=\"M$this->x,{$yy}l71,-41v-82l-71,-41l-71,41v82z\"/>";
    }
    
    public function draw_star($row, $col, $style) {
        $this->ij_to_xy($row, $col);
        $theta = 58;
        $minus_theta = 360 - $theta;
        $y1 = -30;
        $y2 = 30;
        $color = $style == T_SVG::STYLE_CIRCLABEL ? $this->CIRC_LABEL_COLOR : $this->LETTER_LABEL_COLOR;
        $width = $style == T_SVG::STYLE_CIRCLABEL ? 9 : 8;
        return "<g transform=\"translate({$this->x},{$this->y})\" fill=\"none\" stroke-linecap=\"butt\" stroke-width=\"$width\" stroke=\"$color\"><path d=\"M0,{$y1}L0,{$y2}\"/><path transform=\"rotate($theta)\" d=\"M0,{$y1}L0,{$y2}\"/><path transform=\"rotate($minus_theta)\" d=\"M0,{$y1}L0,{$y2}\"/></g>";
    }

    private function draw_coord_labels() {
        $text = array();
        if ($this->board->coords(Board::TOP)) {
            for ($col = $this->mincol; $col <= $this->maxcol; $col++) {
                if ($this->board->coords(Board::TOP) == Board::PARTIAL) {
                    if (!$this->visible->member(new Point($col, $this->minrow))) {
                        continue;
                    }
                }
                $this->ij_to_xy($this->minrow-1, $col);
                $xx = $this->x + 13;
                $yy = $this->y + 30;
                $file = hex_col_to_string($col);
                $text[] = "<text class=\"ilabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$file</text>";
            }
        }
        if ($this->board->coords(Board::BOTTOM)) {
            for ($col = $this->mincol; $col <= $this->maxcol; $col++) {
                if ($this->board->coords(Board::BOTTOM) == Board::PARTIAL) {
                    if (!$this->visible->member(new Point($col, $this->maxrow))) {
                        continue;
                    }
                }
                $this->ij_to_xy($this->maxrow+1, $col);
                $xx = $this->x - 13;
                $yy = $this->y + 10;
                $file = hex_col_to_string($col);
                $text[] = "<text class=\"ilabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$file</text>";
            }
        }
        if ($this->board->coords(Board::LEFT)) {
            for ($row = $this->minrow; $row <= $this->maxrow; $row++) {
                if ($this->board->coords(Board::LEFT) == Board::PARTIAL) {
                    if (!$this->visible->member(new Point($this->mincol, $row))) {
                        continue;
                    }
                }
                $this->ij_to_xy($row, $this->mincol-1);
                $xx = $this->x + 30;
                $yy = $this->y + 20;
                $rank = hex_row_to_string($row);
                $text[] = "<text class=\"llabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$rank</text>";
            }
        }
        if ($this->board->coords(Board::RIGHT)) {
            for ($row = $this->minrow; $row <= $this->maxrow; $row++) {
                if ($this->board->coords(Board::RIGHT) == Board::PARTIAL) {
                    if (!$this->visible->member(new Point($this->maxcol, $row))) {
                        continue;
                    }
                }
                $this->ij_to_xy($row, $this->maxcol+1);
                $xx = $this->x - 30;
                $yy = $this->y + 20;
                $rank = hex_row_to_string($row);
                $text[] = "<text class=\"rlabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$rank</text>";
            }
        }
        return implode("", $text);
    }
    
    public function header()
    {
        $id = global_counter();

        $text = array();
        $text[] = "<svg width=\"$this->svg_wid$this->svg_unit_name\" height=\"$this->svg_hgt$this->svg_unit_name\" viewBox=\"0 0 $this->view_wid $this->view_hgt\" xmlns=\"http://www.w3.org/2000/svg\" version=\"1.1\">";
        $text[] = "<defs>";
        if ($id == 0) {
            // These definitions are only needed once per page, not
            // once per diagram.
            $text[] = $this->style();
            $text[] = $this->edge_defs();
            $text[] = $this->shadow_def();
        }
        $text[] = $this->hexes_def($id);
        $text[] = "</defs>";
        // $text[] = $this->fill_bbox();  // colors bounding box for testing
        $text[] = "<g>";
        $text[] = $this->shadow($id);
        $text[] = $this->draw_edges();
        $text[] = $this->rows($id);
        $text[] = "</g>";
        $text[] = $this->draw_coord_labels();
        return implode("", $text);
    }

    // Return the data needed by hexboard.js, as a JSON string. It
    // contains the geometry (so that the script can locate cells),
    // the contents of each cell, the labels, and whose turn it is.
    // The cell contents are encoded as a string of one character per
    // cell, in row-major order: "." for invisible, "e" for empty, "r"
    // for red, and "b" for blue. Labels are indexed by the position
    // of the cell in this string.
    //
    // For a diagram with a predefined move sequence, "frames" lists the
    // frames: the first one with "cells", "labels", and "shading" (a
    // shade for each shaded cell: "g", "r", or "b"), and each of the
    // others with only what changed ("" for a removed label or
    // shade). Each frame also has "dot" (the cell of the stone it
    // placed, or -1) and "tomove". "frame" is the frame shown
    // initially, which is also described by "cells" and "labels".
    public function play_data()
    {
        $board = $this->board;
        $pos = $this->encode_position($board->holdings, $board->labels, NULL);
        $data = array (
            "rows" => $this->hgt,
            "cols" => $this->wid,
            "x0" => $this->xorigin,
            "y0" => $this->yorigin,
            "cells" => $pos[0],
            "labels" => (object)$pos[1],
            "tomove" => $board->toMove() == Board::BLUE ? "b" : "r",
        );
        if (!$board->play) {
            $data["noplay"] = true;
        }
        if ($board->fixed_controls()) {
            $data["fixed"] = true;
        }
        if ($board->frames !== NULL) {
            $frames = array ();
            $prev = NULL;
            foreach ($board->frames as $f) {
                $pos = $this->encode_position($f->holdings, $f->labels, $f->shading);
                if ($prev === NULL) {
                    $item = array (
                        "cells" => $pos[0],
                        "labels" => (object)$pos[1],
                        "shading" => (object)$pos[2],
                    );
                } else {
                    $cells = array ();
                    $len = strlen($pos[0]);
                    for ($i = 0; $i < $len; $i++) {
                        if ($pos[0][$i] !== $prev[0][$i]) {
                            $cells[(string)$i] = $pos[0][$i];
                        }
                    }
                    $item = array (
                        "cells" => (object)$cells,
                        "labels" => (object)T_SVG::map_changes($prev[1], $pos[1]),
                        "shading" => (object)T_SVG::map_changes($prev[2], $pos[2]),
                    );
                }
                $item["dot"] = $f->dot === NULL ? -1 : $f->dot->y * $this->wid + $f->dot->x;
                $item["tomove"] = $f->tomove == Board::BLUE ? "b" : "r";
                $frames[] = $item;
                $prev = $pos;
            }
            $data["frames"] = $frames;
            $data["frame"] = $board->frame;
        }
        return json_encode($data);
    }

    // Encode a position for play_data(): return the cells as a
    // string, and the labels and (if $shading is not NULL) the shades
    // as arrays indexed by the position of the cell in the string.
    private function encode_position($holdings, $labels, $shading)
    {
        $cells = "";
        $labelmap = array ();
        $shademap = array ();
        $codes = array (
            Board::SHADE_GRAY => "g",
            Board::SHADE_RED => "r",
            Board::SHADE_BLUE => "b",
        );
        for ($row = 0; $row < $this->hgt; $row++) {
            for ($col = 0; $col < $this->wid; $col++) {
                $p = new Point($col, $row);
                if (!$this->visible->member($p)) {
                    $cells .= ".";
                    continue;
                }
                $piece = $holdings->lookup($p);
                if ($piece == Board::RED) {
                    $cells .= "r";
                } else if ($piece == Board::BLUE) {
                    $cells .= "b";
                } else {
                    $cells .= "e";
                }
                $label = $labels->lookup($p);
                if (!($label === "" || $label === 0 || $label === "0")) {
                    $labelmap[(string)($row * $this->wid + $col)] = (string)$label;
                }
                if ($shading !== NULL) {
                    $shade = $shading->lookup($p);
                    if (isset($codes[$shade])) {
                        $shademap[(string)($row * $this->wid + $col)] = $codes[$shade];
                    }
                }
            }
        }
        return array ($cells, $labelmap, $shademap);
    }

    // The changes from the map $old to the map $new, with "" for
    // removed keys.
    private static function map_changes($old, $new)
    {
        $changes = array ();
        foreach ($new as $k => $v) {
            if (!isset($old[$k]) || $old[$k] !== $v) {
                $changes[(string)$k] = $v;
            }
        }
        foreach ($old as $k => $v) {
            if (!isset($new[$k])) {
                $changes[(string)$k] = "";
            }
        }
        return $changes;
    }

    // The width of the diagram, as a CSS length.
    public function width()
    {
        return "{$this->svg_wid}{$this->svg_unit_name}";
    }

    public function trailer()
    {
        return "</svg>";
    }

    // The comments of the frames, if any. They are all in the same
    // place, so that the box is as tall as the longest one, and only
    // the current one is visible.
    static function comments($board, $width)
    {
        $any = false;
        $text = array ();
        foreach ($board->frames as $k => $f) {
            if ($f->comment === NULL) {
                continue;
            }
            $any = true;
            $class = $k == $board->frame ? "hexboard-comment hexboard-comment-current" : "hexboard-comment";
            $text[] = "<div class=\"{$class}\" data-frame=\"{$k}\">{$f->comment}</div>";
        }
        if (!$any) {
            return "";
        }
        return "<div class=\"hexboard-comments\" style=\"width: {$width}\">" . implode("", $text) . "</div>";
    }

    static function hexboard_make_board($board)
    {
        $rows = $board->rows;
        $cols = $board->cols;
        $visible = $board->visible;
        $holdings = $board->holdings;
        $labels = $board->labels;
        $shading = $board->shading;
        $float = $board->float;
        
        $output = array();
        
        $svg = new T_SVG($board, "38px");
        
        // Data needed by hexboard.js to make the board playable, to
        // step through its predefined move sequence, or to highlight
        // cells for {{cell}} links.
        $frames = $board->frames !== NULL;
        $data = ' data-hexboard="' . htmlspecialchars($svg->play_data(), ENT_QUOTES) . '"';
        if ($board->name !== NULL) {
            $data .= ' data-name="' . htmlspecialchars($board->name, ENT_QUOTES) . '"';
        }
        $class = $frames ? "hexboard hexboard-frames" : "hexboard";

        switch ($float) {
        case "left":
        case "right":
            $output[] = '<div class="t' . $float . ' ' . $class . '"' . $data . '>';
            break;
        case "inline":
            $output[] = '<div class="' . $class . '"' . $data . ' style="display: inline-block; vertical-align: middle">';
            break;
        default:
            $output[] = '<div class="' . $class . '"' . $data . '>';
            break;
        }
        
        $output[] = $svg->header();
        if ($frames) {
            // hexboard.js redraws the shading in each frame.
            $output[] = '<g class="hexboard-shading">';
        }
        // Shading is drawn first, so that the stones and labels can
        // be grouped together; hexboard.js redraws this group when
        // the board is played.
        for ($row = 0; $row < $rows; $row++) {
            for ($col = 0; $col < $cols; $col++) {
                $p = new Point($col, $row);
                if (!$visible->member($p)) {
                    continue;
                }
                $shade = $shading->lookup($p);
                if ($shade !== Board::SHADE_NONE) {
                    $output[] = $svg->draw_shade($row, $col, $shade);
                }
            }
        }
        if ($frames) {
            $output[] = '</g>';
        }
        $output[] = '<g class="hexboard-pieces">';
        for ($row = 0; $row < $rows; $row++) {
            for ($col = 0; $col < $cols; $col++) {
                $p = new Point($col, $row);
                if (!$visible->member($p)) {
                    continue;
                }
                $label = $labels->lookup($p);
                $piece = $holdings->lookup($p);
                if ($piece == Board::RED || $piece == Board::BLUE) {
                    $output[] = $svg->draw_circle($row, $col, $piece);
                    $output[] = $svg->draw_label($row, $col, $label, T_SVG::STYLE_CIRCLABEL);
                } else {
                    $output[] = $svg->draw_label($row, $col, $label, T_SVG::STYLE_LETTERLABEL);
                }
            }
        }
        if ($frames) {
            // Mark the last move, unless the stone has a label.
            $dot = $board->frames[$board->frame]->dot;
            if ($dot !== NULL) {
                $label = $labels->lookup($dot);
                if ($label === "" || $label === 0 || $label === "0") {
                    $output[] = $svg->draw_dot($dot->y, $dot->x);
                }
            }
        }
        $output[] = '</g>';
        $output[] = $svg->trailer();
        if ($frames) {
            $output[] = T_SVG::comments($board, $svg->width());
        }
        $output[] = "</div>";
        
        return implode("", $output);
    }

}
