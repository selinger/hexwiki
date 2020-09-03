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
  public $rows;  // number of rows, in the range 0, ..., 26
  public $cols;  // number of columns, in the range 0, ..., 26
  public $coord_mode; // show coordinates? "hide" = no, everything else = yes.
  public $visibility; // assign visibility to cell names. 1 = visible, 0 = not.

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
    $coord_mode = "hide";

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
            $coord_mode = "lower";
        }
    }

    if ($rows < 0) { $rows = 0; }
    if ($cols < 0) { $cols = 0; }
    if ($rows > 26) { $rows = 26; }
    if ($cols > 26) { $cols = 26; }

    $visibility = array();
    for ($row = 0; $row < $rows; $row++) {
        for ($col = 0; $col < $cols; $col++) {
            $cell_name = hexboard_make_cell_name($row,$col);
	    $visibility[$cell_name] = 1;
	}
    }

    $board = new Board;
    $board->rows = $rows;
    $board->cols = $cols;
    $board->coord_mode = $coord_mode;
    $board->visibility = $visibility;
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

    $visible = $args["visible"];
    $visible_parts = explode(" ", $visible);
    $visibility = array();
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
	$visibility[$s] = $sign === "+" ? 1 : 0;
      }
    }
    $default_visibility = $first_sign === "-" ? 1 : 0;
    for ($row = 0; $row < $rows; $row++) {
        for ($col = 0; $col < $cols; $col++) {
            $cell_name = hexboard_make_cell_name($row,$col);
	    if (!array_key_exists($cell_name, $visibility)) {
	      $visibility[$cell_name] = $default_visibility;
	    }
	}
    }
    $contents = $args["contents"];
    $contents_parts = explode(" ", $contents);
    $holdings = array();
    $move_numbers = array();
    $value = 0;

    $coord_mode = $args["coords"];
    if (!$coord_mode){
        $coord_mode = "lower";
    }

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
    $board->coord_mode = $coord_mode;
    $board->visibility = $visibility;
    $board->holdings = $holdings;
    $board->move_numbers = $move_numbers;
    $board->float = $float;

    return hexboard_make_board($board);
}

class T_SVG {
    // Adjustable sizes listed below are in viewport coordinate units.
    // Each hex cell is 142 units wide and 164 units tall.

    private $HEX_EDGE_WIDTH = 5;
    private $GOAL_EDGE_WIDTH = 30;
    private $FILL_COLOR = "white";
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
    private $show_grid_labels;
    private $PADDING = 33;   // room for goals plus small safe zone of whitespace
    private $west_offset,$north_offset; 
    private $wid_suffix,$hgt_suffix;

    private function ij_to_xy($i,$j) 
    {
        // viewport coords for the center of the hexagon at cell coords ($i,$j)
        $this->x =  71 * (2 * $i + $j) + $this-> west_offset - 142; 
        $this->y = 123 *           $j  + $this->north_offset -  41;
    }

    public function __construct($board_wid,$board_hgt,$grid_labels,$scale)
    {
        // $board_wid is column count, $board_hgt is row count
        // $grid_labels is true or false 
        // $scale is a string specifying rendered width (in px or mm)
        //  of each hex cell, e.g.:  "38px", "10mm"

        $this->wid = $board_wid | 0;
        $this->hgt = $board_hgt | 0;
        $this->grid_labels = $grid_labels;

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

        // calculate wid/hgt of bounding box of vertices in the perimeter path
        $bbox_wid =  71 * ($this->wid * 2 + $this->hgt - 1);
        $bbox_hgt = 123 * $this->hgt + 41;

        // wid/hgt in viewport coords includes space for labels, goals, margin
        $this-> west_offset = $this->PADDING + ($grid_labels ? 71 : 0);
        $this->north_offset = $this->PADDING + ($grid_labels ? 47 : 0);
        $this->view_wid = $bbox_wid + $this->west_offset  + $this->PADDING;
        $this->view_hgt = $bbox_hgt + $this->north_offset + $this->PADDING;
 
        // convert wid/hgt from viewpoint coords to svg units (mm or px)
        $this->svg_wid = ($this->view_wid * $this->svg_142 + 71) / 142 | 0;
        $this->svg_hgt = ($this->view_hgt * $this->svg_142 + 71) / 142 | 0;
    }

    private function style()
    {
        $text = array();
        $text[] = "<style>";
        $text[] = "  .goalpath  { fill:none; stroke-linecap:round; stroke-linejoin:round; stroke-width:$this->GOAL_EDGE_WIDTH; }";
        $text[] = "  .bodypath  { fill:none; stroke-linecap:round; stroke-linejoin:round; stroke-width:$this->HEX_EDGE_WIDTH; stroke:$this->HEX_GRID_COLOR; }";
        $text[] = "  .horizcirc { fill:$this->HORIZ_COLOR; stroke:$this->HORIZ_RING_COLOR; stroke-width:5; }";
        $text[] = "  .vertcirc { fill:$this->VERT_COLOR; stroke:$this->VERT_RING_COLOR; stroke-width:5; }";
        $text[] = "  .circlabel { fill:$this->CIRC_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:bold; text-anchor:middle; }";
        $text[] = "  .letterlabel { fill:$this->LETTER_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:middle; }";
        $text[] = "  .ilabel { fill:$this->GRID_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:middle; }";
        $text[] = "  .jlabel { fill:$this->GRID_LABEL_COLOR; stroke:none; font-family:Helvetica,sans-serif; font-weight:normal; text-anchor:end; }";
        $text[] = "</style>";
        return implode("",$text);
    }

    private function north_goal_clip_path()
    {
        $text = array();

        $this->ij_to_xy(1,1);
        $x_origin = $this->x;
        // origin.y is moved upward by one viewport coord, which moves
        // all the points in this clipPath downward.  This creates a trap
        // (a small overlap of the goal clip paths).  You might think the
        // north goal could be drawn without a clipPath, but I tried that
        // and was seeing spurious fringes drawn in the vert player color.
        $y_origin = $this->y - 1;

        $this->ij_to_xy(0,0);
        $x1 = $this->x - $x_origin;
        $y1 = $this->y - $y_origin;
        $this->ij_to_xy(1,1);
        $x2 = $this->x - $x_origin;
        $y2 = $this->y - $y_origin;
        $text[] = "  <clipPath id=\"northclip$this->wid_suffix\"><path d=\"M$x1,{$y1}L$x2,$y2";

        if ($this->wid > 1) {
            $this->ij_to_xy($this->wid,1);
            $x3 = $this->x - $x_origin;
            $y3 = $this->y - $y_origin;
            $text[] = "L$x3,$y3";
        }

        $this->ij_to_xy($this->wid + 1,0);
        $x4 = $this->x - $x_origin;
        $y4 = $this->y - $y_origin;
        $text[] = "L$x4,{$y4}z\"/></clipPath>";

        return implode("",$text);
    }

    private function west_goal_clip_path()
    {
        $text = array();

        $this->ij_to_xy(1,1);
        $x_origin = $this->x;
        $y_origin = $this->y;

        $this->ij_to_xy(0,0);
        $x1 = $this->x - $x_origin;
        $y1 = $this->y - $y_origin;
        // no need to calculate (x2,y2), they are the origin (0,0)
        $text[] = "  <clipPath id=\"westclip$this->hgt_suffix\"><path d=\"M$x1,{$y1}L0,0";

        if ($this->hgt > 1) {
            $this->ij_to_xy(1,$this->hgt);
            $x3 = $this->x - $x_origin;
            $y3 = $this->y - $y_origin;
            $text[] = "L$x3,$y3";
        }

        $this->ij_to_xy(0,$this->hgt + 1);
        $x4 = $this->x - $x_origin;
        $y4 = $this->y - $y_origin;
        $text[] = "L$x4,{$y4}z\"/></clipPath>";

        return implode("",$text);
    }
    
    private function goal_defs()
    {
        $text = array();
        $text[] = "  <path id=\"northgoal$this->wid_suffix\" class=\"goalpath\" style=\"stroke:$this->VERT_COLOR; clip-path:url(#northclip$this->wid_suffix);\" d=\"M-71,-41";
        for ($i = 1; $i <= $this->wid; $i++) {
            $text[] = "l71,-41l71,41";
        }
        $text[] = "\"/>";

        $text[] = "  <path id=\"westgoal$this->hgt_suffix\" class=\"goalpath\" style=\"stroke:$this->HORIZ_COLOR; clip-path:url(#westclip$this->hgt_suffix);\" d=\"M-71,-41";
        for ($j = 1; $j <= $this->hgt; $j++) {
            $text[] = "v82l71,41";
        }
        $text[] = "\"/>";
        return implode("",$text);
    }

    private function row_def()
    {
        $text = array();
        $text[] = "  <path id=\"row$this->wid_suffix\" class=\"bodypath\" d=\"M0,82l71,-41";
        for ($i = 1; $i < $this->wid; $i++) {
            $text[] = "m0,-82v82l71,41l71,-41";
        }
        $text[] = "\"/>";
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

    private function goals()
    {
        $text = array();
        $this->ij_to_xy(         1,         1); $x1 = $this->x; $y1 = $this->y;
        $this->ij_to_xy($this->wid,$this->hgt); $x2 = $this->x; $y2 = $this->y;
        $text[] = "<use xlink:href=\"#northgoal$this->wid_suffix\" transform=\"translate($x1,$y1)\"/>";
        $text[] = "<use xlink:href=\"#northgoal$this->wid_suffix\" transform=\"translate($x2,$y2) rotate(180)\"/>";
        $text[] = "<use xlink:href=\"#westgoal$this->hgt_suffix\" transform=\"translate($x1,$y1)\"/>";
        $text[] = "<use xlink:href=\"#westgoal$this->hgt_suffix\" transform=\"translate($x2,$y2) rotate(180)\"/>";
        return implode("",$text);
    }

    private function perimeter()  
    {
        $text = array();
        $this->ij_to_xy(1,1);
        $xx = $this->x - 71;
        $yy = $this->y - 41;
        // fill the board to remove any intruding portions of the goal strokes
        $text[] = "<path class=\"bodypath\" style=\"fill:$this->FILL_COLOR;\" d=\"M$xx,$yy";
        for ($j = 1; $j <= $this->hgt; $j++) $text[] = "v82l71,41";
        for ($i = 1; $i <  $this->wid; $i++) $text[] = "l71,-41l71,41";
        $text[] = "l71,-41";
        for ($j = 1; $j <= $this->hgt; $j++) $text[] = "v-82l-71,-41";
        for ($i = 1; $i <  $this->wid; $i++) $text[] = "l-71,41l-71,-41";
        $text[] = "z\"/>";
        return implode("",$text);
    }

    private function rows()  
    {
        $text = array();
        for ($j = 1; $j < $this->hgt; $j++) {
            $this->ij_to_xy(1,$j);
            $text[] = "<use xlink:href=\"#row$this->wid_suffix\" x=\"$this->x\" y=\"$this->y\"/>";
        }
        if ($this->wid > 1) {
            $this->ij_to_xy(2,$this->hgt);
            $xx = $this->x - 71;
            $yy = $this->y - 41;
            $text[] = "<path class=\"bodypath\" d=\"M$xx,$yy";
            for ($i = 2; $i < $this->wid; $i++) $text[] = "v82m142,-82";
            $text[] = "v82\"/>";
        }
        return implode("",$text);
    }

    public function draw_circle($i,$j,$player,$label_nr) 
    {
        $this->ij_to_xy($i,$j);
        $class_name = $player == T_SVG::P_HORIZ ? 'horizcirc' : 'vertcirc';
        $text = "<circle class=\"$class_name\" cx=\"$this->x\" cy=\"$this->y\" r=\"$this->CIRC_RADIUS\"/>";
        if ($label_nr > 0) {
            $yy = $this->y + 22;
            $text .= "<text class=\"circlabel\" font-size=\"67\" x=\"$this->x\" y=\"$yy\">$label_nr</text>";
        }
        return $text;
    }

    public function draw_letter($i,$j,$label_nr)
    {
        $this->ij_to_xy($i,$j);
        $text = "";
        if (true) {
            $xx = $this->x;
            $yy = $this->y + 22;
            $text .= "<text class=\"letterlabel\" font-size=\"67\" x=\"$xx\" y=\"$yy\">$label_nr</text>";
        }
        return $text;
    }
    
    public function draw_plus($i,$j) 
    {
        $this->ij_to_xy($i,$j);
        $x1 = $this->x - 25;  $x2 = $this->x + 25;
        $y1 = $this->y - 25;  $y2 = $this->y + 25;
        return "<line stroke-linecap=\"butt\" stroke-width=\"8\" stroke=\"black\" x1=\"$x1\" y1=\"$this->y\" x2=\"$x2\" y2=\"$this->y\"/><line stroke-linecap=\"butt\" stroke-width=\"8\" stroke=\"black\" x1=\"$this->x\" y1=\"$y1\" x2=\"$this->x\" y2=\"$y2\"/>";
    }
    
    public function draw_shade($i,$j) 
    {
        $this->ij_to_xy($i,$j);
        $yy = $this->y + 82;
        return "<path class=\"bodypath\" style=\"fill:$this->SHADE_COLOR;\" d=\"M$this->x,{$yy}l71,-41v-82l-71,-41l-71,41v82z\"/>";
    }
    
    public function draw_star($i,$j) {
        $this->ij_to_xy($i,$j);
        $theta = 58;
        $minus_theta = 360 - $theta;
        return "<use xlink:href=\"#starline\" transform=\"translate($this->x,$this->y)\"/><use xlink:href=\"#starline\" transform=\"translate($this->x,$this->y) rotate($theta)\"/><use xlink:href=\"#starline\" transform=\"translate($this->x,$this->y) rotate($minus_theta)\"/>";
    }

    private function draw_grid_labels() {
        $text = array();
        for ($i = 1; $i <= $this->wid; $i++) {
            $this->ij_to_xy($i,0);
            $xx = $this->x + 13;
            $yy = $this->y + 18;
            $alpha_and_quote = '-abcdefghijklmnopqrstuvwxyz';
            $ch = $alpha_and_quote[$i];
            $text[] = "<text class=\"ilabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$ch</text>";
        }
        for ($j = 1; $j <= $this->hgt; $j++) {
            $this->ij_to_xy(0,$j);
            $xx = $this->x + 20;
            $yy = $this->y + 20;
            $text[] = "<text class=\"jlabel\" font-size=\"50\" x=\"$xx\" y=\"$yy\">$j</text>";
        }
        return implode("",$text);
    }
    
    public function header()
    {
        $text = array();
        $text[] = "<svg width=\"$this->svg_wid$this->svg_unit_name\" height=\"$this->svg_hgt$this->svg_unit_name\" viewBox=\"0 0 $this->view_wid $this->view_hgt\" xmlns=\"http://www.w3.org/2000/svg\" version=\"1.1\">";
        $text[] = "<defs>";
        $text[] = $this->style();
        $text[] = $this->north_goal_clip_path();
        $text[] = $this->west_goal_clip_path();
        $text[] = $this->goal_defs();
        $text[] = $this->row_def();
        $text[] = $this->starline_def();
        $text[] = "</defs>";
        // $text[] = $this->fill_bbox();  // colors entire rectangle for testing
        $text[] = $this->goals();
        $text[] = $this->perimeter();
        $text[] = $this->rows();
        if ($this->grid_labels) $text[] = $this->draw_grid_labels();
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
    $coord_mode = $board->coord_mode;
    $visibility = $board->visibility;
    $holdings = $board->holdings;
    $move_numbers = $board->move_numbers;
    $float = $board->float;

    $output = array();

    $svg = new T_SVG($cols,$rows,$coord_mode != "hide","38px");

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
	    if ($visibility[$cell_name] == 0) {
	      // For now, just mark invisible cells, rather than
	      // removing them.
                $output[] = $svg->draw_shade($col + 1,$row + 1);
	    } else if ($holdings[$cell_name] == 1) {
                $output[] = $svg->draw_circle($col + 1,
                                             $row + 1,
                                             T_SVG::P_VERT,
                                             $move_number | 0);
            } 
            else if ($holdings[$cell_name] == 2) {
                $output[] = $svg->draw_circle($col + 1,
                                             $row + 1,
                                             T_SVG::P_HORIZ,
                                             $move_number | 0);
            }
            else if (is_move_label($move_number)){
                $output[] = $svg->draw_letter($col + 1,
                                             $row + 1,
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

                $output[] = $svg->draw_star($col + 1,$row + 1);
            }
            else if ($move_number == "plus") {
                $output[] = $svg->draw_plus($col + 1,$row + 1);
            }
            else if ($move_number == "shade") {
                $output[] = $svg->draw_shade($col + 1,$row + 1);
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

