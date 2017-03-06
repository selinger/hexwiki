<?php

$wgHooks['ParserFirstCallInit'][] = 'hexboardInit';

// Hook our callback function into the parser
function hexboardInit( Parser $parser ) {
    $parser->setHook( 'hex', 'hexboardOldTag' );
    $parser->setHook( 'hexboard', 'hexboardNewTag' );
    return true;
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

    return '<br>' . hexboard_make_board($rows, $cols, $holdings, $move_numbers, $coord_mode);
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

    return hexboard_make_board($rows, $cols, $holdings, $move_numbers, $coord_mode);
}

function hexboard_make_board($rows, $cols, $holdings, $move_numbers, $coord_mode)
{
    $board = array();

    $board[] = '<table border="0" cellspacing="0" cellpadding="0">';

    $board[] = '<tr><td colspan="2"></td>';
    for ($col = 0; $col < $cols; $col++){
        $board[] = hexboard_column_header($col, $cols, $coord_mode);
    }
    $board[] = '</tr>';

    $board[] = '<tr><td colspan="2" style="line-height: 6px"><img src="/img/pixel.gif"></td>';
    for ($col = 0; $col < $cols; $col++){
        $board[] = '<td style="line-height: 6px"><img src="/img/top1.gif" style="vertical-align: bottom"></td>';
        $board[] = '<td style="line-height: 6px"><img src="/img/top2.gif" style="vertical-align: bottom"></td>';
    }
    $board[] = '</tr>';

    for ($row = 0; $row < $rows; $row++){
        $board[] = '<tr>';
        $board[] = hexboard_row_header($row, $coord_mode);

        if ($row > 0){
            $board[] = '<td><img src="/img/lefte.gif"></td>';
        } else {
            $board[] = '<td><img src="/img/pixel.gif" width="19" height="32"></td>';
        }

        for ($col = 0; $col < $cols; $col++){
            $cell_name = hexboard_make_cell_name($row, $col);
            if ($holdings[$cell_name] == 1){
                $board[] = hexboard_board_cell("red", $move_numbers[$cell_name]);
            } else if ($holdings[$cell_name] == 2){
                $board[] = hexboard_board_cell("blue", $move_numbers[$cell_name]);
            } else {
                $board[] = hexboard_board_cell("empty", $move_numbers[$cell_name]);
            }
        }

        if ($row < $rows - 1){
            $board[] = '<td><img src="/img/righte.gif"></td>';
        } else {
            $board[] = '<td><img src="/img/right0.gif"></td>';
        }
        $board[] = '</tr>';
    }

    $board[] = '<tr><td colspan="' . ($rows+1) . '">';
    for ($col = 0; $col < $cols; $col++){
        $board[] = '<td colspan="2"><img src="/img/bot.gif" style="vertical-align: top"></td>';
    }
    $board[] = '</tr>';

    $board[] = '</table>';

    return implode("", $board);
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

function hexboard_extract_move_number($s)
{
    $parts = explode(":", $s);
    if (count($parts) == 1){
        return 0;
    } else if ($parts[0] == '*'){
        return 'star';
    } else if ($parts[0] == '+'){
        return 'plus';
    } else {
        return intval($parts[0]);
    }
}

