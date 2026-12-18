<?php

/*
 * Wallboard - open tickets on a big screen, for someone signed in
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

enforceUserPermission('module_support');

// Only the clients this user may see
$wallboard = ['view' => 'all', 'details' => true, 'scope' => clientScopeSql('ticket_client_id'), 'motion' => '', 'refresh' => 'board.php', 'admin' => !empty($session_is_admin)];
require __DIR__ . '/parts/page.php';
