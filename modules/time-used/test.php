<?php

/* Time used: the overview, what a client's contacts see in the portal, and who may choose. Run by tests/pages.php, signed in as an admin. */

$page_at = '/agent/custom/time-used/';
$portal = '/client/custom/time-used/hours.php';
require "$itflow/config.php";
$one = fn(string $query) => $mysqli->query($query)->fetch_row()[0] ?? null;
$plain = fn(string $html) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
$add = function (string $table, array $row) use ($mysqli): int {
    $mysqli->query("INSERT INTO $table SET " . implode(', ', array_map(fn($name, $value) => "$name = '" . $mysqli->real_escape_string((string) $value) . "'", array_keys($row), $row)));
    return $mysqli->insert_id;
};
$mysqli->query('UPDATE settings SET config_client_portal_enable = 1');
$ours = $add('clients', ['client_name' => 'Hours <b>Ltd</b>', 'client_currency_code' => 'EUR']);
$other = $add('clients', ['client_name' => 'Other Ltd', 'client_currency_code' => 'EUR']);
$person = function (int $client, string $name, int $primary) use ($add): int {
    $user = $add('users', ['user_name' => $name, 'user_email' => strtolower($name) . '@client.example', 'user_password' => password_hash('portal-secret', PASSWORD_DEFAULT), 'user_auth_method' => 'local', 'user_type' => 2, 'user_status' => 1]);
    return $add('contacts', ['contact_name' => $name, 'contact_email' => strtolower($name) . '@client.example', 'contact_primary' => $primary, 'contact_client_id' => $client, 'contact_user_id' => $user]);
};
$boss = $person($ours, 'Boss', 1);
$staff = $person($ours, 'Staff', 0);
$stranger = $person($other, 'Stranger', 1);
$ticket = fn(int $client, int $contact, string $subject, int $billable) => $add('tickets', ['ticket_prefix' => 'T-', 'ticket_number' => random_int(1000, 99999), 'ticket_subject' => $subject, 'ticket_details' => '', 'ticket_status' => 1,
    'ticket_created_by' => 1, 'ticket_client_id' => $client, 'ticket_contact_id' => $contact, 'ticket_billable' => $billable]);
$work = fn(int $ticket, string $time, string $at = '') => $add('ticket_replies', ['ticket_reply' => 'Private remark', 'ticket_reply_type' => 'Internal', 'ticket_reply_time_worked' => $time, 'ticket_reply_by' => 1, 'ticket_reply_ticket_id' => $ticket,
    'ticket_reply_created_at' => $at ?: date('Y-m-d H:i:s')]);
$of_boss = $ticket($ours, $boss, 'Boss <i>printer</i>', 1);
$of_staff = $ticket($ours, $staff, 'Staff laptop', 0);
$of_other = $ticket($other, $stranger, 'Secret of the other', 1);
$work($of_boss, '01:15:00');
$work($of_boss, '00:30:00');
$work($of_staff, '02:00:00');
$work($of_other, '09:09:00');
$work($of_staff, '03:20:00', date('Y-m-15 12:00:00', strtotime('first day of last month')));

/** The portal as one of them sees it, with their own browser. */
$as = function (string $name, string $path): array {
    $agent = $GLOBALS['cookies'];
    $GLOBALS['cookies'] = [];
    ask('/login.php');
    ask('/login.php', ['email' => strtolower($name) . '@client.example', 'password' => 'portal-secret', 'login' => '']);
    $answer = ask($path);
    $GLOBALS['cookies'] = $agent;
    return $answer;
};

// ---------- for you ----------
[$status, $page] = ask($page_at);
$token = preg_match('/name="csrf_token" value="([^"]+)"/', $page, $m) ? $m[1] : '';
$send = fn(array $fields) => ask($page_at, $fields + ['csrf_token' => $token]);
check('overview: hours this month and last month', $status === 200 && (bool) preg_match('/Hours <b>Ltd<\/b>\s*3:45\s*3:20/', html_entity_decode(preg_replace('/\s+/', ' ', strip_tags($page)))), $plain($page));
check('overview: names are shown as text', str_contains($page, 'Hours &lt;b&gt;Ltd') && !str_contains($page, '<b>Ltd'));
check('not without signing in', askSignedOut($page_at)[0] === 302 && askSignedOut($portal)[0] === 302);

// ---------- nobody sees anything yet ----------
[$status, $body] = $as('Boss', $portal);
check('portal: nothing until a client is ticked', $status === 200 && str_contains($body, "aren't shown here") && !str_contains($body, '1:45') && !str_contains($as('Boss', '/client/index.php')[1], $portal), $plain($body));
ask($page_at, ['clients' => [$ours], 'csrf_token' => 'wrong']);
check('nothing changes without a valid token', $one('SELECT COUNT(*) FROM mod_time_used__clients') == 0);

// ---------- ticked ----------
$send(['clients' => [$ours, 99999]]);
check('ticking: kept, and the portal has the menu item once', $one('SELECT COUNT(*) FROM mod_time_used__clients') == 1 && $one("SELECT COUNT(*) FROM custom_links WHERE custom_link_uri = '$portal' AND custom_link_location = 3") == 1);
check('portal: the menu item is there', str_contains($as('Boss', '/client/index.php')[1], $portal));
[$status, $body] = $as('Boss', $portal);
check('portal: the primary contact sees all of their company', $status === 200 && str_contains($body, '3:45 hours') && str_contains($body, 'Staff laptop') && str_contains($body, 'Boss &lt;i&gt;printer') && str_contains($body, '1:45'), $plain($body));
check('portal: nothing of another client, no remarks, no names of who did it', !str_contains($body, 'Secret of') && !str_contains($body, '9:09') && !str_contains($body, 'Private remark') && !str_contains($body, '<th>Who</th>'), $plain($body));
check('portal: no errors', !preg_match('/(Fatal error|Warning|Notice|Deprecated):/', strip_tags($body)), $plain($body));
[, $body] = $as('Staff', $portal);
check('portal: another contact only sees the hours on their own tickets', str_contains($body, '2:00 hours') && !str_contains($body, 'printer'), $plain($body));
[, $body] = $as('Boss', "$portal?month=" . date('Y-m', strtotime('first day of last month')));
check('portal: another month', str_contains($body, '3:20 hours') && !str_contains($body, 'printer'), $plain($body));
[$status, $body] = $as('Boss', "$portal?month=" . urlencode("2026-01' OR '1'='1"));
check('portal: a month that isn\'t one is this month', $status === 200 && str_contains($body, '3:45 hours'), $plain($body));
[, $body] = $as('Stranger', $portal);
check('portal: a client who isn\'t ticked sees no hours', str_contains($body, "aren't shown here") && !str_contains($body, '9:09'), $plain($body));
$send(['clients' => [$ours], 'names' => 1, 'billable' => 1]);
[, $body] = $as('Boss', $portal);
check('portal: with names, and billable tickets only', str_contains($body, '<th>Who</th>') && str_contains($body, '<td>Test</td>') && str_contains($body, '1:45 hours') && !str_contains($body, 'Staff laptop'), $plain($body));

// ---------- who may choose ----------
$role = $one('SELECT user_role_id FROM users WHERE user_id = 1');
$mysqli->query('UPDATE users SET user_role_id = 2 WHERE user_id = 1');
[, $page] = ask($page_at);
$send(['clients' => [$ours, $other]]);
check('a technician: sees the hours, and can\'t choose', str_contains($page, '1:45') && !str_contains($page, 'name="clients[]"') && $one('SELECT COUNT(*) FROM mod_time_used__clients') == 1, $plain($page));
$mysqli->query("UPDATE users SET user_role_id = $role WHERE user_id = 1");
$send([]);
check('none ticked: the menu item is gone again', $one("SELECT COUNT(*) FROM custom_links WHERE custom_link_uri = '$portal'") == 0);
