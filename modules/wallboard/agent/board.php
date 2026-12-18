<?php

/*
 * Wallboard - the board on its own, fetched again every 10 seconds
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

enforceUserPermission('module_support');
header('Cache-Control: no-store');

$wallboard = ['view' => 'all', 'details' => true, 'scope' => clientScopeSql('ticket_client_id')];
require __DIR__ . '/parts/board.php';
