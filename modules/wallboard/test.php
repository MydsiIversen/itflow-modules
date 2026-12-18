<?php

/* Wallboard: TV links. Run by tests/pages.php, signed in as an admin. */

$tvs = '/agent/custom/wallboard/tvs.php';
$field = fn(string $name, string $page) => preg_match('/name="' . $name . '" value="([^"]*)"/', $page, $m) ? $m[1] : '';
$link = fn(string $page) => preg_match('#(/guest/custom/wallboard/)\?key=([a-f0-9]{40})#', $page, $m) ? $m : ['', '', ''];

require "$itflow/config.php";
$mysqli->query("INSERT INTO clients SET client_name = 'Secret Client', client_currency_code = 'USD'");
$mysqli->query("INSERT INTO tickets SET ticket_prefix = 'T-', ticket_number = 7, ticket_subject = 'Secret subject', ticket_details = '', ticket_status = 1, ticket_created_by = 0,
    ticket_priority = 'High', ticket_client_id = {$mysqli->insert_id}, ticket_due_at = NOW() + INTERVAL 1 HOUR, ticket_created_at = NOW()");

[, $page] = ask($tvs);
$token = $field('csrf_token', $page);
check('TV links: the page opens for an admin', $token !== '' && str_contains($page, 'New TV link'), strip_tags($page));
[$status] = askSignedOut($tvs);
check('TV links: not without signing in', $status === 302);
ask($tvs, ['do' => 'add', 'tv_name' => 'No token', 'csrf_token' => 'wrong']);
check('TV links: none made without a valid token', $mysqli->query('SELECT 1 FROM mod_wallboard__tvs')->num_rows === 0);
ask($tvs, ['do' => 'add', 'tv_name' => '<b>Hall</b>"', 'tv_view' => 'nonsense', 'csrf_token' => $token]);
[, $page] = ask($tvs);
[, $guest, $key] = $link($page);
check('TV links: one is made, with its name as text', $key !== '' && !str_contains($page, '<b>Hall'), strip_tags($page));

foreach (['', 'board.php'] as $part) {
    [$status, $body] = askSignedOut("$guest$part?key=$key");
    check("TV link /$part: opens without signing in", $status === 200 && str_contains($body, 'T-7') && !preg_match('/(Fatal error|Warning|Notice|Deprecated):/', strip_tags($body)), "$status " . strip_tags($body));
    check("TV link /$part: no client names or subjects unless asked for", !str_contains($body, 'Secret'), strip_tags($body));
}
$id = intval($mysqli->query('SELECT tv_id FROM mod_wallboard__tvs')->fetch_row()[0]);
ask($tvs, ['do' => 'save', 'tv_id' => $id, 'tv_name' => 'Hall', 'tv_view' => 'all', 'tv_details' => 1, 'tv_motion' => 'lively', 'csrf_token' => $token]);
[, $body] = askSignedOut("{$guest}board.php?key=$key");
check('TV link: a change reaches a TV that is on', str_contains($body, 'Secret Client') && str_contains($body, 'Secret subject') && str_contains($body, 'data-motion="lively"'), $body);
ask($tvs, ['do' => 'save', 'tv_id' => $id, 'tv_name' => 'Hall', 'tv_view' => 'numbers', 'csrf_token' => $token]);
[, $body] = askSignedOut("{$guest}board.php?key=$key");
check('TV link: numbers only has no ticket list', !str_contains($body, '<table') && str_contains($body, 'counters'), $body);
foreach (['?key=' . str_repeat('a', 40), '?key=' . substr($key, 0, 39), '', '?key[]=x', "?key=$key%27%20OR%201=1"] as $bad) {
    [$status, $body] = askSignedOut($guest . $bad);
    check("TV link: refused with \"$bad\"", $status === 404 && !str_contains($body, 'T-7'), "$status $body");
}
ask($tvs, ['do' => 'remove', 'tv_id' => $id, 'csrf_token' => $token]);
[$status] = askSignedOut("$guest?key=$key");
check('TV link: gone once switched off', $status === 404);
foreach (['board', 'page', 'tv'] as $part) {
    [, $body] = askSignedOut("/agent/custom/wallboard/parts/$part.php");
    check("parts/$part.php shows nothing on its own", trim($body) === '', $body);
}
