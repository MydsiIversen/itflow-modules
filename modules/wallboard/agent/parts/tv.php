<?php

/*
 * Wallboard - who is asking, for a page opened with a TV link: $tv, or the end of the page.
 * A key that isn't there gets the same answer whatever it looks like.
 */

str_starts_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/guest/custom/wallboard/') || exit;

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/load_global_settings.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/inc_set_timezone.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$tv_key = is_string($_GET['key'] ?? null) ? $_GET['key'] : '';
$tv = null;
if (preg_match('/^[a-f0-9]{40}$/', $tv_key) && moduleOn('ticketing')) {
    $tv = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT tv_id, tv_key, tv_view, tv_details, tv_motion FROM mod_wallboard__tvs WHERE tv_key = '$tv_key'"));
}
if (!$tv) {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    exit('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Wallboard</title><meta name="robots" content="noindex"></head>'
        . '<body style="background:#10151b;color:#eef2f5;font:1.4rem system-ui,sans-serif;display:grid;place-content:center;min-height:90vh">This TV link is switched off. Ask for a new one.</body></html>');
}

// For the list in TV links, once a minute at most
$tv_id = intval($tv['tv_id']);
mysqli_query($mysqli, "UPDATE mod_wallboard__tvs SET tv_seen_at = NOW() WHERE tv_id = $tv_id AND (tv_seen_at IS NULL OR tv_seen_at < NOW() - INTERVAL 1 MINUTE)");
