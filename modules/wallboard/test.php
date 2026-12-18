<?php

/* Wallboard: the start page, TV links and allowed addresses. Run by tests/pages.php, signed in as an admin from 127.0.0.1. */

require_once __DIR__ . '/agent/parts/access.php';

// ---------- addresses and ranges ----------
foreach (['203.0.113.7' => '203.0.113.7/32', ' 203.0.113.99/24 ' => '203.0.113.0/24', '10.1.2.3/0' => '0.0.0.0/0', '2001:db8::5' => '2001:db8::5/128', '2001:DB8:0:1:aaaa::1/64' => '2001:db8:0:1::/64',
    '203.0.113.7/33' => null, '203.0.113' => null, '' => null, 'office' => null, '203.0.113.7/' => null, '203.0.113.7/24/8' => null, '1.2.3.4,5.6.7.8' => null] as $typed => $kept) {
    check("address \"$typed\" is kept as " . ($kept ?? 'nothing'), wallboardRange($typed) === $kept, (string) wallboardRange($typed));
}
foreach ([['203.0.113.7', '203.0.113.0/24', true], ['203.0.114.7', '203.0.113.0/24', false], ['203.0.113.7', '203.0.113.7/32', true], ['203.0.113.8', '203.0.113.7/32', false], ['10.0.0.130', '10.0.0.128/25', true],
    ['10.0.0.127', '10.0.0.128/25', false], ['2001:db8:0:1::9', '2001:db8:0:1::/64', true], ['2001:db8:0:2::9', '2001:db8:0:1::/64', false], ['203.0.113.7', '::/0', false], ['2001:db8::1', '0.0.0.0/0', false],
    ['203.0.113.7', 'rubbish', false], ['203.0.113.7', '', false], ['', '0.0.0.0/0', false], ['rubbish', '0.0.0.0/0', false]] as [$address, $range, $in]) {
    check("\"$address\" is " . ($in ? '' : 'not ') . "in \"$range\"", wallboardInRange($address, $range) === $in);
}

// ---------- the start page ----------
$start = '/agent/custom/wallboard/';
$guest = '/guest/custom/wallboard/';
require "$itflow/config.php";
$count = fn(string $table) => $mysqli->query("SELECT COUNT(*) FROM mod_wallboard__$table")->fetch_row()[0];
$mysqli->query("INSERT INTO clients SET client_name = 'Secret Client', client_currency_code = 'USD'");
$mysqli->query("INSERT INTO tickets SET ticket_prefix = 'T-', ticket_number = 7, ticket_subject = 'Secret subject', ticket_details = '', ticket_status = 1, ticket_created_by = 0,
    ticket_priority = 'High', ticket_client_id = {$mysqli->insert_id}, ticket_due_at = NOW() + INTERVAL 1 HOUR, ticket_created_at = NOW()");
// A little over each, as the page is asked for a moment later
$due = ['-5 DAY' => '5 days late', '-61 MINUTE' => '1 hour late', '-330 SECOND' => '5 minutes late', '-10 SECOND' => '1 minute late', '30 SECOND' => '1 minute', '1110 SECOND' => '18 minutes',
    '61 MINUTE' => '1 hour', '1110 MINUTE' => '18 hours', '73 HOUR' => '3 days', '45 DAY' => '1 month', '400 DAY' => '1 year'];
$mysqli->query("DELETE FROM tickets WHERE ticket_number = 8");
foreach ($due as $interval => $want) {
    $mysqli->query("INSERT INTO tickets SET ticket_prefix = 'T-', ticket_number = 8, ticket_subject = 'Due', ticket_details = '', ticket_status = 1, ticket_created_by = 0,
        ticket_priority = 'Low', ticket_client_id = 0, ticket_due_at = NOW() + INTERVAL $interval, ticket_created_at = NOW()");
    [, $body] = ask("{$start}board.php");
    $mysqli->query("DELETE FROM tickets WHERE ticket_number = 8");
    check("due $interval from now is \"$want\"", str_contains($body, "<td class=\"due\">$want</td>"), strip_tags($body));
}

[$status, $page] = ask($start);
$token = preg_match('/name="csrf_token" value="([^"]+)"/', $page, $m) ? $m[1] : '';
$send = fn(array $fields) => ask($start, $fields + ['csrf_token' => $token]);
check('start page: has everything for an admin', $status === 200 && str_contains($page, 'id="tv-links"') && str_contains($page, 'id="addresses"') && str_contains($page, 'id="mine"') && str_contains($page, 'screen.php'), strip_tags($page));
check('start page: no errors', !preg_match('/(Fatal error|Warning|Notice|Deprecated):/', strip_tags($page)), strip_tags($page));
check('start page: says that nothing is allowed yet, and suggests this address', str_contains($page, 'No address is allowed yet') && str_contains($page, 'value="127.0.0.1"'));
check('start page: not without signing in', askSignedOut($start)[0] === 302);
ask($start, ['do' => 'tv-add', 'name' => 'No token', 'csrf_token' => 'wrong']);
ask($start, ['do' => 'address-add', 'address' => '0.0.0.0/0', 'csrf_token' => 'wrong']);
check('start page: changes nothing without a valid token', $count('tvs') == 0 && $count('addresses') == 0);
$send(['do' => 'mine', 'view' => 'numbers', 'motion' => 'lively']);
[, $body] = ask("{$start}board.php");
check('your own view: is kept and used', !str_contains($body, '<table') && str_contains($body, 'data-motion="lively"') && !str_contains($body, 'Secret'), $body);

// ---------- somebody who isn't an admin ----------
$role = $mysqli->query('SELECT user_role_id FROM users WHERE user_id = 1')->fetch_row()[0];
$mysqli->query("UPDATE users SET user_role_id = 2 WHERE user_id = 1");
[$status, $page] = ask($start);
check('a technician: has only their own view', $status === 200 && str_contains($page, 'id="mine"') && !str_contains($page, 'id="tv-links"') && !str_contains($page, 'id="addresses"'), strip_tags($page));
$send(['do' => 'tv-add', 'name' => 'Sneaky']);
$send(['do' => 'address-add', 'address' => '0.0.0.0/0']);
check("a technician: can't make links or allow addresses", $count('tvs') == 0 && $count('addresses') == 0);
$mysqli->query("UPDATE users SET user_role_id = $role WHERE user_id = 1");

// ---------- TV links and where they open ----------
$send(['do' => 'tv-add', 'name' => '<b>Hall</b>"', 'view' => 'nonsense']);
[$id, $key, $view, $details] = $mysqli->query('SELECT tv_id, tv_key, tv_view, tv_details FROM mod_wallboard__tvs')->fetch_row() ?? [0, '', '', 1];
[, $page] = ask($start);
check('TV link: made, name shown as text, names and subjects off', $view === 'all' && $details == 0 && str_contains($page, $key) && !str_contains($page, '<b>Hall'));
$tv = fn(string $part = '', array $headers = []) => askSignedOut("$guest$part?key=$key", [], $headers);
[$status, $body] = $tv();
check('TV link: closed while no address is allowed', $status === 403 && str_contains($body, '127.0.0.1') && !str_contains($body, 'T-7'), "$status $body");
check('TV link: closed for the board on its own too', $tv('board.php')[0] === 403);
$wrong = askSignedOut($guest . '?key=' . str_repeat('a', 40));
check("a refusal doesn't tell a right link from a wrong one", $wrong[0] === 403 && $wrong[1] === $body);
[, $page] = ask($start);
check('start page: offers to allow the refused address', str_contains($page, 'Refused from 127.0.0.1'));
$send(['do' => 'address-add', 'address' => 'office']);
check('a wrong address is not kept', $count('addresses') == 0);
$send(['do' => 'address-add', 'address' => '198.51.100.0/24', 'name' => 'Elsewhere']);
check('TV link: closed when only another address is allowed', $tv()[0] === 403);
$send(['do' => 'address-tv', 'id' => $id, 'name' => 'Hall']);
check('allowing the refused address opens it', str_contains($tv()[1], 'T-7'));
[, $page] = ask($start);
check('start page: the TV is on, nothing refused', str_contains($page, 'On now') && !str_contains($page, 'Refused from'));

foreach (['', 'board.php'] as $part) {
    [$status, $body] = $tv($part);
    check("TV link /$part: the board, without names or subjects", $status === 200 && str_contains($body, 'T-7') && !str_contains($body, 'Secret') && !preg_match('/(Fatal error|Warning|Notice|Deprecated):/', strip_tags($body)), "$status " . strip_tags($body));
}
// A proxy ITFlow isn't told about, and a visitor who claims an allowed address through one
check('TV link: closed behind a proxy that config.php does not name', $tv('', ['X-Forwarded-For: 203.0.113.9'])[0] === 403);
check('start page: says so, and allows nothing then', str_contains(ask($start, [], ['X-Forwarded-For: 203.0.113.9'])[1], "can't tell visitors"));
$config = file_get_contents("$itflow/config.php");
file_put_contents("$itflow/config.php", "$config\ndefine('CONST_GET_IP_METHOD', 'HTTP_X_FORWARDED_FOR');\n");
sleep(3);    // PHP looks at a changed file again after two seconds
check('TV link: behind a proxy, the allowed address opens it', str_contains($tv('', ['X-Forwarded-For: 198.51.100.20'])[1], 'T-7'));
check('TV link: behind a proxy, another is refused', $tv('', ['X-Forwarded-For: 203.0.113.9'])[0] === 403);
check('TV link: an address claimed by the visitor is refused', $tv('', ['X-Forwarded-For: 198.51.100.20, 203.0.113.9'])[0] === 403);
file_put_contents("$itflow/config.php", $config);
sleep(3);

// ---------- changing and switching off ----------
$send(['do' => 'tv-save', 'id' => $id, 'name' => 'Hall', 'view' => 'all', 'details' => 1, 'motion' => 'lively']);
[, $body] = $tv('board.php');
check('TV link: a change reaches a TV that is on', str_contains($body, 'Secret Client') && str_contains($body, 'Secret subject') && str_contains($body, 'data-motion="lively"'), $body);
foreach (['?key=' . str_repeat('a', 40), '?key=' . substr($key, 0, 39), '', '?key[]=x', "?key=$key%27%20OR%201=1"] as $bad) {
    [$status, $body] = askSignedOut($guest . $bad);
    check("TV link: refused with \"$bad\"", $status === 404 && !str_contains($body, 'T-7'), "$status $body");
}
$address = $mysqli->query("SELECT address_id FROM mod_wallboard__addresses WHERE address_range = '127.0.0.1/32'")->fetch_row()[0] ?? 0;
$send(['do' => 'address-remove', 'id' => $address]);
check('TV link: closed again when its address is taken off the list', $tv('board.php')[0] === 403);
$send(['do' => 'address-add', 'address' => '127.0.0.0/8']);
$send(['do' => 'tv-remove', 'id' => $id]);
check('TV link: gone once switched off', $tv()[0] === 404);
foreach (['board', 'page', 'tv', 'access'] as $part) {
    [, $body] = askSignedOut("{$start}parts/$part.php");
    check("parts/$part.php shows nothing on its own", trim($body) === '', $body);
}
check('parts/mine.php shows nothing on its own', askSignedOut("{$start}parts/mine.php")[0] === 302);
