<?php

/*
 * Wallboard - who is asking, for a page opened with a TV link: $tv, or the end of the page.
 * The address comes first, and a refusal doesn't say whether the link itself was right.
 */

str_starts_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/guest/custom/wallboard/') || exit;

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/load_global_settings.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/inc_set_timezone.php';
require_once __DIR__ . '/access.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

function wallboardRefuse(int $status, string $text): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    // Looks again by itself, so the TV needs no keyboard once it is allowed
    exit('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta http-equiv="refresh" content="30"><title>Wallboard</title><meta name="robots" content="noindex"></head>'
        . '<body style="background:#10151b;color:#eef2f5;font:1.4rem/1.5 system-ui,sans-serif;display:grid;place-content:center;min-height:90vh;text-align:center">' . $text . '</body></html>');
}

$tv_key = is_string($_GET['key'] ?? null) && preg_match('/^[a-f0-9]{40}$/', $_GET['key']) ? $_GET['key'] : '';
$tv = $tv_key !== '' && moduleOn('ticketing')
    ? mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT tv_id, tv_key, tv_view, tv_details, tv_motion FROM mod_wallboard__tvs WHERE tv_key = '$tv_key'")) : null;
$tv_id = intval($tv['tv_id'] ?? 0);
$tv_address = wallboardVisitor();

if (!wallboardAllowed($tv_address)) {
    // With the right link it is probably one of our TVs, so the start page offers to allow it
    if ($tv && $tv_address !== null) {
        mysqli_query($mysqli, "UPDATE mod_wallboard__tvs SET tv_refused_address = '" . escapeSql($tv_address) . "', tv_refused_at = NOW() WHERE tv_id = $tv_id");
    }
    wallboardRefuse(403, "This address isn't allowed to open TV links" . ($tv_address !== null ? ': ' . escapeHtml($tv_address) : '') . '.<br>An admin can allow it in ITFlow, under Wallboard.');
}
if (!$tv) {
    wallboardRefuse(404, 'This TV link is switched off. Ask for a new one.');
}

// For the start page, once a minute at most
mysqli_query($mysqli, "UPDATE mod_wallboard__tvs SET tv_seen_at = NOW(), tv_refused_address = NULL, tv_refused_at = NULL WHERE tv_id = $tv_id AND (tv_seen_at IS NULL OR tv_seen_at < NOW() - INTERVAL 1 MINUTE OR tv_refused_at IS NOT NULL)");
