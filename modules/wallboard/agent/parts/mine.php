<?php

/*
 * Wallboard - what the board shows somebody signed in: their own choices from the start page,
 * and only the clients they may see. Sets $wallboard.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

enforceUserPermission('module_support');
header('Cache-Control: no-store');

$wallboard_mine = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT user_view, user_details, user_motion FROM mod_wallboard__users WHERE user_id = ' . intval($session_user_id)));
$wallboard = [
    'view' => $wallboard_mine['user_view'] ?? 'all',
    'details' => ($wallboard_mine['user_details'] ?? 1) == 1,
    'motion' => $wallboard_mine['user_motion'] ?? 'calm',
    'scope' => clientScopeSql('ticket_client_id'),
    'refresh' => 'board.php',
    'settings' => './',
];
