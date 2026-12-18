<?php

/* Status page - open to everyone, once an admin has switched it on. It shows what was written for it and nothing else. */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/inc_set_timezone.php';

// In ITFlow's demo mode everybody is an admin, so nothing they write is open without signing in there
if (demoModeOn()) {
    redirect('/agent/custom/status-page/preview.php');
}
if (!mysqli_fetch_row(mysqli_query($mysqli, 'SELECT 1 FROM mod_status_page__settings WHERE settings_id = 1 AND settings_public = 1'))) {
    http_response_code(404);
    exit('This page is not open.');
}
$status_preview = '';
require $_SERVER['DOCUMENT_ROOT'] . '/agent/custom/status-page/parts/page.php';
