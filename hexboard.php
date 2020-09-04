<?php

$wgHooks['ParserFirstCallInit'][] = 'hexboardInit';

// Hook our callback function into the parser
function hexboardInit( Parser $parser ) {
    $parser->setHook( 'hex', 'hexboardOldTag' );
    $parser->setHook( 'hexboard', 'hexboardNewTag' );
    return true;
}

// A data structure holding all the information about a board.
// This is what the parser outputs and the backend inputs.
class Board 
{
    // Board geometry:
    public $rows;  // number of rows (height), in the range 0, ..., 26
    public $cols;  // number of columns (width), in the range 0, ..., 26
    public $coords;  // show which coordinates? Assign 0, 1, 2 to
                     // "left", "right", "top", "bottom". Undefined = 0.
                     // 0 = none, 1 = only on visible cells, 2 = also on invisible cells.
    public $edges;   // which edges are visible? Assign true/false to
                     // "left", "right", "top", "bottom". Undefined = false.
    public $visible; // assign visibility to cell names. 1 = visible, 0 = not.

    // Board contents:
    public $holdings;   // assign contents to cell names. 0=empty, 1=red, 2=blue.
    public $move_numbers;  // assign labels to cells. Each label is
    // either a number or a string. "star" and
    // "plus" have special meanings.

    // CSS properties:
    public $float;  // CSS float? "left", "right", or ""
}


function hexboardOldTag($input, array $args, Parser $parser, PPFrame $frame)
{
    $input = str_replace("\n", " ", $input);
    $input = str_replace("\t", " ", $input);
    $input = str_replace(",", " ", $input);
    $parts = explode(" ", $input);
    
    $rows = 0;
    $cols = 0;
    $holdings = array();
    $move_numbers = array();
    $coords = array();

    $current_move = 1;
    $numbered = false;
    $current_player = 1;
    $alternate = true;

    $n_on = false;

    foreach ($parts as $part){
        if (!$part){
            continue;
        }

        $first = $part[0];
        $rest = substr($part, 1);

        if ($first == "R"){
            if ($rows === 0){
                $rows = intval($rest);
            } else {
                $move_number = hexboard_old_extract_move_number($rest);
                $cell_name = hexboard_old_extract_cell_name($rest);
                if ($n_on){
                    $move_number = $current_move;
                    $current_move++;
                }
                $holdings[$cell_name] = 1;
                $move_numbers[$cell_name] = $move_number;
            }
        } else if ($first == "C"){
            $cols = intval($rest);
        } else if ($first == "V"){
            $move_number = hexboard_old_extract_move_number($rest);
            $cell_name = hexboard_old_extract_cell_name($rest);
            if ($n_on){
                $move_number = $current_move;
                $current_move++;
            }
            $holdings[$cell_name] = 1;
            $move_numbers[$cell_name] = $move_number;
        } else if ($first == "H" || $first == "B"){
            $move_number = hexboard_old_extract_move_number($rest);
            $cell_name = hexboard_old_extract_cell_name($rest);
            if ($n_on){
                $move_number = $current_move;
                $current_move++;
            }
            $holdings[$cell_name] = 2;
            $move_numbers[$cell_name] = $move_number;
        } else if ($first == "S" || $first == "*"){
            $cell_name = $rest;
            $holdings[$cell_name] = 0;
            $move_numbers[$cell_name] = "star";
        } else if ($first == "P" || $first == "+"){
            $cell_name = $rest;
            $holdings[$cell_name] = 0;
            $move_numbers[$cell_name] = "plus";
        } else if ($part == "MH" || $part == "MB"){
            $current_player = 2;
        } else if ($first == "M"){
            $move = hexboard_old_extract_move_number($rest);
            if ($move){
                $current_move = $move;
            }
            $cell_name = hexboard_old_extract_cell_name($rest);

            $move_numbers[$cell_name] = $current_move;
            $holdings[$cell_name] = $current_player;
            $current_move++;
            $current_player = 3 - $current_player;
        } else if ($part == "numbered"){
            $numbered = true;
            $alternate = true;
        } else if ($part == "unnumbered"){
            $numbered = false;
            $alternate = true;
        } else if ($part == "N:on"){
            $n_on = true;
        } else if ($part == "N:off"){
            $n_on = false;
        } else if ($part == "red"){
            $current_player = 1;
            $alternate = false;
        } else if ($part == "blue"){
            $current_player = 2;
            $alternate = false;
        } else if (ctype_lower($first) && strlen($part) <= 3){
            $cell_name = $part;
            $holdings[$cell_name] = $current_player;
            $move_numbers[$cell_name] = ($numbered ? $current_move : "");
            if ($numbered){
                $current_move++;
            }
            if ($alternate){
                $current_player = 3 - $current_player;
            }
        } else if (is_numeric($first)){
            $row = hexboard_old_extract_move_number($part);
            $contents = substr($part, strlen($row) + 1);
            $row = intval($row);
            
            $len = strlen($contents);
            if ($len > 26){
                $len = 26;
            }

            for ($i = 0; $i < $len; $i++){
                $cell_name = hexboard_column_name($i) . ($row);
                $holdings[$cell_name] = hexboard_holding_row_element($contents[$i]);
                $move_numbers[$cell_name] = hexboard_movenumber_row_element($contents[$i]);
            }
        } else if ($part == "Q1" || $part == "labels"){
            $coords = array ("left" => 1, "top" => 1);
        }
    }

    if ($rows < 0) { $rows = 0; }
    if ($cols < 0) { $cols = 0; }
    if ($rows > 26) { $rows = 26; }
    if ($cols > 26) { $cols = 26; }

    $visible = array();
    for ($row = 0; $row < $rows; $row++) {
        for ($col = 0; $col < $cols; $col++) {
            $cell_name = hexboard_make_cell_name($row,$col);
            $visible[$cell_name] = 1;
        }
    }

    $board = new Board;
    $board->rows = $rows;
    $board->cols = $cols;
    $board->coords = $coords;
    $board->visible = $visible;
    $board->edges = array ("left" => true, "top" => true, "right" => true, "bottom" => true);
    $board->holdings = $holdings;
    $board->move_numbers = $move_numbers;
    $board->float = "";

    return '<br>' . hexboard_make_board($board);
}

function hexboard_holding_row_element($ch)
{
    if ($ch == "R" || $ch == "V"){
        return 1;
    } else if ($ch == "B" || $ch == "H"){
        return 2;
    } else {
        return 0;
    }
}

function hexboard_movenumber_row_element($ch)
{
    if ($ch === "*" || $ch === "S"){
        return "star";
    } else if ($ch === "+" || $ch === "P"){
        return "plus";
    } else {
        return "";
    }
}

function hexboard_old_extract_move_number($s)
{
    $i = 0;
    $len = strlen($s);

    while ($i < $len && is_numeric($s[$i])){
        $i++;
    }

    return substr($s, 0, $i);
}

function hexboard_old_extract_cell_name($s)
{
    $i = 0;
    $len = strlen($s);

    while ($i < $len && is_numeric($s[$i])){
        $i++;
    }

    return substr($s, $i);
}

function hexboardNewTag($input, array $args, Parser $parser, PPFrame $frame)
{
    $size = $args["size"];
    $size_parts = explode("x", $size);
    if (count($size_parts) >= 2){
        $rows = $size_parts[0];
        $cols = $size_parts[1];
    } else {
        $rows = $cols = $size_parts[0];
    }

    $rows = intval($rows);
    $cols = intval($cols);
    if ($rows < 0) { $rows = 0; }
    if ($cols < 0) { $cols = 0; }
    if ($rows > 26) { $rows = 26; }
    if ($cols > 26) { $cols = 26; }

    $visible_attrib = $args["visible"];
    $visible_parts = explode(" ", $visible_attrib);
    $visible = array();
    $sign = "";
    $first_sign = "";
    foreach ($visible_parts as $s) {
        if ($s[0] === "+" || $s[0] === "-") {
            if ($first_sign === "") {
                $first_sign = $s[0];
            }
            $sign = $s[0];
            $s = substr($s, 1);
        }
        if ($s == "") {
        } else {
            if ($first_sign === "") {
                $first_sign = "+";
                $sign = "+";
            }
            $visible[$s] = $sign === "+" ? 1 : 0;
        }
    }
    $default_visible = $first_sign === "+" ? 0 : 1;
    for ($row = 0; $row < $rows; $row++) {
        for ($col = 0; $col < $cols; $col++) {
            $cell_name = hexboard_make_cell_name($row,$col);
            if (!array_key_exists($cell_name, $visible)) {
                $visible[$cell_name] = $default_visible;
            }
        }
    }

    $edges_attrib = $args["edges"];
    if (trim($edges_attrib) == "") {
        // set default
        $edges_attrib = "all";
    }
    $edges_parts = explode(" ", $edges_attrib);
    $edges = array ();
    foreach ($edges_parts as $s) {
        if ($s == "") {
            continue;
        } else if ($s == "hide") {
            $edges = array ();
        } else if ($s == "all") {
            $edges["left"] = true;
            $edges["right"] = true;
            $edges["top"] = true;
            $edges["bottom"] = true;
        } else {
            $edges[$s] = true;
        }
    }

    $coords_attrib = $args["coords"];
    if (trim($coords_attrib) == "") {
        // set default
        $coords_attrib = "top left";
    }
    $coords_parts = explode(" ", $coords_attrib);
    $coords = array ();
    $coords_val = 1;
    foreach ($coords_parts as $s) {
        if ($s == "") {
            continue;
        } else if ($s == "hide") {
            $coords = array ();
        } else if ($s == "partial") {
            $coords_val = 1;
        } else if ($s == "full") {
            $coords_val = 2;
        } else if ($s == "all") {
            $coords["left"] = $coords_val;
            $coords["right"] = $coords_val;
            $coords["top"] = $coords_val;
            $coords["bottom"] = $coords_val;
        } else {
            $coords[$s] = $coords_val;
        }
    }        

    $contents = $args["contents"];
    $contents_parts = explode(" ", $contents);
    $holdings = array();
    $move_numbers = array();
    $value = 0;

    foreach ($contents_parts as $s){
        if ($s == ""){
        } else if ($s == "R"){
            $value = 1;
        } else if ($s == "B"){
            $value = 2;
        } else if ($s == "E"){
            $value = 0;
        } else if (strlen($s) < 7){
            $cell = hexboard_extract_cell($s);
            $move_number = hexboard_extract_move_number($s);
            $holdings[$cell] = $value;
            $move_numbers[$cell] = $move_number;
        }
    }

    if ($args["float"] == "left"){
        $float = "left";
    } else if ($args["float"] == "right"){
        $float = "right";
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
    $board->move_numbers = $move_numbers;
    $board->float = $float;

    return hexboard_make_board($board);
}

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
    private $FILL_COLOR = "#f4f4f4";
    private $HEX_GRID_COLOR = "black";
    private $HORIZ_COLOR = "blue";
    private $HORIZ_RING_COLOR = "black";
    private $VERT_COLOR = "red";
    private $VERT_RING_COLOR = "black";
    private $CIRC_RADIUS = 50;
    private $CIRC_LABEL_COLOR = "white";
    private $GRID_LABEL_COLOR = "black";
    private $LETTER_LABEL_COLOR = "black";
    private $SHADE_COLOR = "darkgray";

    const P_HORIZ = 0;  // horiz player
    const P_VERT  = 1;  // vert  player

    private $svg_142;   // 142 viewport units (hex cell width) in svg units
    private $svg_unit_name;  // "px" or "mm"
    
    private $wid,$hgt;
    private $view_wid,$view_hgt;
    private $svg_wid,$svg_hgt;
    private $x,$y;
    private $visible;
    private $PADDING = 33;   // room for edges plus small safe zone of whitespace
    private $west_offset, $north_offset, $east_offset, $south_offset;
    private $xorigin, $yorigin;
    private $wid_suffix, $hgt_suffix;
    private $minrow, $maxrow, $mincol, $maxcol;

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

        $this->wid = $board->cols | 0;
        $this->hgt = $board->rows | 0;
        $this->visible = $board->visible;
        $this->edges = $board->edges;
        $this->coords = $board->coords;

        $this->svg_142 = $scale | 0;
        if      ($this->svg_142 > 0 && strstr($scale,"px")) {
            $this->svg_unit_name = "px";
        }
        else if ($this->svg_142 > 0 && strstr($scale,"mm")) {
            $this->svg_unit_name = "mm";
        }
        else {  // bad scale request, use default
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
        for ($row = 0; $row < $this->hgt; $row++) {
            for ($col = 0; $col < $this->wid; $col++) {
                $cell_name = hexboard_make_cell_name($row, $col);
                if ($this->visible[$cell_name] == 0) {
                    continue;
                }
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

        if ($this->coords["left"] == 2) {
            $minxoff = 2 * $mincol + $minrow;
        }

        if ($this->coords["right"] == 2) {
            $maxxoff = 2 * $maxcol + $maxrow;
        }

        // calculate wid/hgt of bounding box of vertices in the perimeter path
        $bbox_wid =  71 * ($maxxoff - $minxoff + 2);
        $bbox_hgt = 123 * ($maxrow - $minrow + 1) + 41;

        // wid/hgt in viewport coords includes space for labels, edges, margin
        $this->west_offset = $this->PADDING + ($this->coords["left"] ? 71 : 0);
        $this->north_offset = $this->PADDING + ($this->coords["top"] ? 47 : 0);
        $this->east_offset = $this->PADDING + ($this->coords["right"] ? 71 : 0);
        $this->south_offset = $this->PADDING + ($this->coords["bottom"] ? 47 : 0);
        $this->xorigin = $this->west_offset - 71 * $minxoff;
        $this->yorigin = $this->north_offset - 123 * $minrow;
        $this->view_wid = $bbox_wid + $this->west_offset  + $this->east_offset;
        $this->view_hgt = $bbox_hgt + $this->north_offset + $this->south_offset;
 
        // convert wid/hgt from viewpoint coords to svg units (mm or px)
        $this->svg_wid = ($this->view_wid * $this->svg_142 + 71) / 142 | 0;
        $this->svg_hgt = ($this->view_hgt * $this->svg_142 + 71) / 142 | 0;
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
        $text[] = "  .ilabel { fill:$this->GRID_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:middle; }";
        $text[] = "  .llabel { fill:$this->GRID_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:end; }";
        $text[] = "  .rlabel { fill:$this->GRID_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:start; }";
        $text[] = "</style>";
        return implode("",$text);
    }

    private function shadow_def()
    {
        $text = array();
        $text[] = "<filter id=\"shadow\" width=\"200%\" height=\"200%\">";
        $text[] = "<feDropShadow dx=\"10\" dy=\"20\" stdDeviation=\"10\" flood-color=\"gray\" flood-opacity=\"0.5\"/>";
        $text[] = "</filter>";
        return implode("",$text);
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
        return implode("",$text);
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
        return implode("",$text);
    }

    private function draw_edges()
    {
        $text = array();
        for ($row = 0; $row < $this->hgt; $row++) {
            for ($col = 0; $col < $this->wid; $col++) {
                $cell_name = hexboard_make_cell_name($row, $col);
                if ($this->visible[$cell_name] == 0) {
                    continue;
                }
                $top = $this->edges["top"] && $row == 0;
                $bottom = $this->edges["bottom"] && $row == $this->hgt - 1;
                $left = $this->edges["left"] && $col == 0;
                $right = $this->edges["right"] && $col == $this->wid - 1;
                $text[] = $this->draw_cell_edges($row, $col, $left, $right, $top, $bottom);
            }
        }
        return implode("",$text);
    }

    private function starline_def()
    {
        return "  <line id=\"starline\" x1=\"0\" y1=\"-30\" x2=\"0\" y2=\"30\" style=\"stroke-width:8; stroke:black; stroke-linecap:butt;\"/>";
    }

    private function fill_bbox()
    {
        return "<path fill=\"lightgray\" stroke=\"none\" d=\"M0,0v{$this->view_hgt}h{$this->view_wid}v-{$this->view_hgt}z\"/>";
    }

    private function rows()  
    {
        $text = array();
        $path = array();
        for ($row = 0; $row < $this->hgt; $row++) {
            for ($col = 0; $col < $this->wid; $col++) {
                $cell_name = hexboard_make_cell_name($row, $col);
                if ($this->visible[$cell_name] == 0) {
                    continue;
                }
                $this->ij_to_xy($row, $col);
                $xx = $this->x - 71;
                $yy = $this->y - 41;
                $path[] = "M{$xx},{$yy}v82l71,41l71,-41v-82l-71-41z";
            }
        }
        $p = implode("", $path);
        $text[] = "<path class=\"bodypath\" style=\"fill:$this->FILL_COLOR;\" filter=\"url(#shadow)\" d=\"{$p}\"/>";
        return implode("",$text);
    }

    public function draw_circle($row,$col,$player,$label_nr) 
    {
        $this->ij_to_xy($row,$col);
        $class_name = $player == T_SVG::P_HORIZ ? 'horizcirc' : 'vertcirc';
        $text = "<circle class=\"$class_name\" cx=\"$this->x\" cy=\"$this->y\" r=\"$this->CIRC_RADIUS\"/>";
        if ($label_nr > 0) {
            $yy = $this->y + 22;
            $text .= "<text class=\"circlabel\" font-size=\"67\" x=\"$this->x\" y=\"$yy\">$label_nr</text>";
        }
        return $text;
    }

    public function draw_letter($row,$col,$label_nr)
    {
        $this->ij_to_xy($row,$col);
        $text = "";
        if (true) {
            $xx = $this->x;
            $yy = $this->y + 22;
            $text .= "<text class=\"letterlabel\" font-size=\"67\" x=\"$xx\" y=\"$yy\">$label_nr</text>";
        }
        return $text;
    }
    
    public function draw_plus($row,$col) 
    {
        $this->ij_to_xy($row,$col);
        $x1 = $this->x - 25;  $x2 = $this->x + 25;
        $y1 = $this->y - 25;  $y2 = $this->y + 25;
        return "<line stroke-linecap=\"butt\" stroke-width=\"8\" stroke=\"black\" x1=\"$x1\" y1=\"$this->y\" x2=\"$x2\" y2=\"$this->y\"/><line stroke-linecap=\"butt\" stroke-width=\"8\" stroke=\"black\" x1=\"$this->x\" y1=\"$y1\" x2=\"$this->x\" y2=\"$y2\"/>";
    }
    
    public function draw_shade($row,$col) 
    {
        $this->ij_to_xy($row,$col);
        $yy = $this->y + 82;
        return "<path class=\"bodypath\" style=\"fill:$this->SHADE_COLOR;\" d=\"M$this->x,{$yy}l71,-41v-82l-71,-41l-71,41v82z\"/>";
    }
    
    public function draw_star($row,$col) {
        $this->ij_to_xy($row,$col);
        $theta = 58;
        $minus_theta = 360 - $theta;
        return "<use xlink:href=\"#starline\" transform=\"translate($this->x,$this->y)\"/><use xlink:href=\"#starline\" transform=\"translate($this->x,$this->y) rotate($theta)\"/><use xlink:href=\"#starline\" transform=\"translate($this->x,$this->y) rotate($minus_theta)\"/>";
    }

    private function draw_grid_labels() {
        $alpha = 'abcdefghijklmnopqrstuvwxyz';
        $text = array();
        if ($this->coords["top"]) {
            for ($col = $this->mincol; $col <= $this->maxcol; $col++) {
                if ($this->coords["top"] == 1) {
                    $cell_name = hexboard_make_cell_name($this->minrow, $col);
                    if ($this->visible[$cell_name] == 0) {
                        continue;
                    }
                }
                $this->ij_to_xy($this->minrow-1, $col);
                $xx = $this->x + 13;
                $yy = $this->y + 30;
                $file = $alpha[$col];
                $text[] = "<text class=\"ilabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$file</text>";
            }
        }
        if ($this->coords["bottom"]) {
            for ($col = $this->mincol; $col <= $this->maxcol; $col++) {
                if ($this->coords["bottom"] == 1) {
                    $cell_name = hexboard_make_cell_name($this->maxrow, $col);
                    if ($this->visible[$cell_name] == 0) {
                        continue;
                    }
                }
                $this->ij_to_xy($this->maxrow+1, $col);
                $xx = $this->x - 13;
                $yy = $this->y + 10;
                $file = $alpha[$col];
                $text[] = "<text class=\"ilabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$file</text>";
            }
        }
        if ($this->coords["left"]) {
            for ($row = $this->minrow; $row <= $this->maxrow; $row++) {
                if ($this->coords["left"] == 1) {
                    $cell_name = hexboard_make_cell_name($row, $this->mincol);
                    if ($this->visible[$cell_name] == 0) {
                        continue;
                    }
                }
                $this->ij_to_xy($row, $this->mincol-1);
                $xx = $this->x + 30;
                $yy = $this->y + 20;
                $rank = $row + 1;
                $text[] = "<text class=\"llabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$rank</text>";
            }
        }
        if ($this->coords["right"]) {
            for ($row = $this->minrow; $row <= $this->maxrow; $row++) {
                if ($this->coords["right"] == 1) {
                    $cell_name = hexboard_make_cell_name($row, $this->maxcol);
                    if ($this->visible[$cell_name] == 0) {
                        continue;
                    }
                }
                $this->ij_to_xy($row, $this->maxcol+1);
                $xx = $this->x - 30;
                $yy = $this->y + 20;
                $rank = $row + 1;
                $text[] = "<text class=\"rlabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$rank</text>";
            }
        }
        return implode("",$text);
    }
    
    public function header()
    {
        $text = array();
        $text[] = "<svg width=\"$this->svg_wid$this->svg_unit_name\" height=\"$this->svg_hgt$this->svg_unit_name\" viewBox=\"0 0 $this->view_wid $this->view_hgt\" xmlns=\"http://www.w3.org/2000/svg\" version=\"1.1\">";
        $text[] = "<defs>";
        $text[] = $this->style();
        $text[] = $this->shadow_def();
        $text[] = $this->edge_defs();
        $text[] = $this->starline_def();
        $text[] = "</defs>";
        // $text[] = $this->fill_bbox();  // colors entire rectangle for testing
        $text[] = "<g>";
        $text[] = $this->draw_edges();
        $text[] = $this->rows();
        $text[] = "</g>";
        $text[] = $this->draw_grid_labels();
        return implode("",$text);
    }

    public function trailer()
    {
        return "</svg>";
    }
}

function hexboard_make_board($board)
{
    $rows = $board->rows;
    $cols = $board->cols;
    $coords = $board->coords;
    $visible = $board->visible;
    $edges = $board->edges;
    $holdings = $board->holdings;
    $move_numbers = $board->move_numbers;
    $float = $board->float;

    $output = array();

    $svg = new T_SVG($board,"38px");

    if ($float == "left" || $float == "right"){
        $output[] = '<div class="t' . $float . '">';
    } else {
        $output[] = "<div>";
    }

    $output[] = $svg->header();
    for ($row = 0; $row < $rows; $row++) {
        for ($col = 0; $col < $cols; $col++) {
            $cell_name = hexboard_make_cell_name($row,$col);
            $move_number = $move_numbers[$cell_name];
            if ($visible[$cell_name] == 0) {
                continue;
            } else if ($holdings[$cell_name] == 1) {
                $output[] = $svg->draw_circle($row,
                                              $col,
                                              T_SVG::P_VERT,
                                              $move_number | 0);
            } 
            else if ($holdings[$cell_name] == 2) {
                $output[] = $svg->draw_circle($row,
                                              $col,
                                              T_SVG::P_HORIZ,
                                              $move_number | 0);
            }
            else if (is_move_label($move_number)){
                $output[] = $svg->draw_letter($row,
                                              $col,
                                              $move_number);
            }
            else if ($move_number == "star") {

                // Note: since 0 == "star" evaluates to TRUE (due to
                // string-to-integer conversion), an empty cell with a
                // label of 0, or an explicitly created empty cell
                // with no label (which defaults to 0), will be shown
                // with a star. This features was undocumented (and
                // likely unintentional), but since some existing
                // diagrams use it, we will keep this behavior.

                $output[] = $svg->draw_star($row, $col);
            }
            else if ($move_number == "plus") {
                $output[] = $svg->draw_plus($row, $col);
            }
            else if ($move_number == "shade") {
                $output[] = $svg->draw_shade($row, $col);
            }
        }
    }
    $output[] = $svg->trailer();
    $output[] = "</div>";

    return implode("",$output);
}

function hexboard_make_board_prev($rows, $cols, $holdings, $move_numbers, $coord_mode)
{
    $output = array();

    $output[] = '<table border="0" cellspacing="0" cellpadding="0">';

    $output[] = '<tr><td colspan="2"></td>';
    for ($col = 0; $col < $cols; $col++){
        $output[] = hexboard_column_header($col, $cols, $coord_mode);
    }
    $output[] = '</tr>';

    $output[] = '<tr><td colspan="2" style="line-height: 6px"><img src="/img/pixel.gif"></td>';
    for ($col = 0; $col < $cols; $col++){
        $output[] = '<td style="line-height: 6px"><img src="/img/top1.gif" style="vertical-align: bottom"></td>';
        $output[] = '<td style="line-height: 6px"><img src="/img/top2.gif" style="vertical-align: bottom"></td>';
    }
    $output[] = '</tr>';

    for ($row = 0; $row < $rows; $row++){
        $output[] = '<tr>';
        $output[] = hexboard_row_header($row, $coord_mode);

        if ($row > 0){
            $output[] = '<td><img src="/img/lefte.gif"></td>';
        } else {
            $output[] = '<td><img src="/img/pixel.gif" width="19" height="32"></td>';
        }

        for ($col = 0; $col < $cols; $col++){
            $cell_name = hexboard_make_cell_name($row, $col);
            if ($holdings[$cell_name] == 1){
                $output[] = hexboard_board_cell("red", $move_numbers[$cell_name]);
            } else if ($holdings[$cell_name] == 2){
                $output[] = hexboard_board_cell("blue", $move_numbers[$cell_name]);
            } else {
                $output[] = hexboard_board_cell("empty", $move_numbers[$cell_name]);
            }
        }

        if ($row < $rows - 1){
            $output[] = '<td><img src="/img/righte.gif"></td>';
        } else {
            $output[] = '<td><img src="/img/right0.gif"></td>';
        }
        $output[] = '</tr>';
    }

    $output[] = '<tr><td colspan="' . ($rows+1) . '">';
    for ($col = 0; $col < $cols; $col++){
        $output[] = '<td colspan="2"><img src="/img/bot.gif" style="vertical-align: top"></td>';
    }
    $output[] = '</tr>';

    $output[] = '</table>';

    return implode("", $output);
}

define("hexboard_column_names", "abcdefghijklmnopqrstuvwxyz");

function hexboard_column_name($col)
{
    return substr(hexboard_column_names, $col, 1);
}

function hexboard_make_cell_name($row, $col)
{
    return hexboard_column_name($col) . ($row + 1);
}

function hexboard_column_header($col, $cols, $mode)
{
    return '<td colspan="2">' . ($mode == "hide" ? '' : hexboard_column_name($col)) . '</td>';
}

function hexboard_row_header($row, $mode)
{
    return '<td align="right" colspan="' . ($row+1) . '">' . ($mode == "hide" ? '' : ($row+1)) . '</td>';
}

function hexboard_board_cell($value, $move_number)
{
    if (!$move_number){
        $move_number = "";
    }

    if ($value == "empty" && $move_number){
        $value = "";
    }

    return '<td colspan="2"><img src="/img/' . $value . $move_number . '.gif"></td>';
}

function hexboard_extract_cell($s)
{
    $parts = explode(":", $s);
    if (count($parts) == 1){
        return $parts[0];
    } else {
        return $parts[1];
    }
}

function is_move_label($s)
{
    return strlen($s) == 1 && ctype_lower($s);
}

function hexboard_extract_move_number($s)
{
    $parts = explode(":", $s);
    if (count($parts) == 1){
        return 0;
    } else if ($parts[0] == '*'){
        return 'star';
    } else if ($parts[0] == '+'){
        return 'plus';
    } else if ($parts[0] == '#'){
        return 'shade';
    } else if (is_move_label($parts[0])){
        return $parts[0];
    } else {
        return intval($parts[0]);
    }
}

