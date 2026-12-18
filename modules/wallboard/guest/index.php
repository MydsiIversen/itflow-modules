<?php

/*
 * Wallboard - a TV link: the board without signing in, as an admin set it up in TV links
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/agent/custom/wallboard/parts/tv.php';

$wallboard = ['view' => $tv['tv_view'], 'details' => $tv['tv_details'] == 1, 'scope' => '', 'motion' => $tv['tv_motion'], 'refresh' => 'board.php?key=' . $tv['tv_key'], 'admin' => false];
require $_SERVER['DOCUMENT_ROOT'] . '/agent/custom/wallboard/parts/page.php';
