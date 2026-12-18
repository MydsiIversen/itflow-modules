<?php

/*
 * Wallboard - the board on its own for a TV link, fetched again every 10 seconds
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/agent/custom/wallboard/parts/tv.php';

$wallboard = ['view' => $tv['tv_view'], 'details' => $tv['tv_details'] == 1, 'motion' => $tv['tv_motion'], 'scope' => ''];
require $_SERVER['DOCUMENT_ROOT'] . '/agent/custom/wallboard/parts/board.php';
