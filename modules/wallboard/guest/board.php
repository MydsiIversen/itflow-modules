<?php

/*
 * Wallboard - the board on its own for a TV link, fetched again every 10 seconds
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/agent/custom/wallboard/parts/tv.php';

header('Cache-Control: no-store');
$wallboard = ['view' => $tv['tv_view'], 'details' => $tv['tv_details'] == 1, 'scope' => '', 'motion' => $tv['tv_motion']];
require $_SERVER['DOCUMENT_ROOT'] . '/agent/custom/wallboard/parts/board.php';
