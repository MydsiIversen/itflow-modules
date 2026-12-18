<?php

/* Status page - what clients would see, for whoever works here */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

enforceUserPermission('module_support');
$status_preview = 'This is a preview. Only people who are signed in see it.';
require __DIR__ . '/parts/page.php';
