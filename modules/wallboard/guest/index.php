<?php

/*
 * Wallboard - a TV link: the board without signing in, as an admin set it up on the start page
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/agent/custom/wallboard/parts/tv.php';

$wallboard = ['view' => $tv['tv_view'], 'details' => $tv['tv_details'] == 1, 'motion' => $tv['tv_motion'], 'scope' => '', 'refresh' => 'board.php?key=' . $tv['tv_key'], 'settings' => ''];
require $_SERVER['DOCUMENT_ROOT'] . '/agent/custom/wallboard/parts/page.php';
