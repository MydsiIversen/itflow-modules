<?php

/* Status page: what is public and when, events, history, and who may do what. Run by tests/pages.php, signed in as an admin. */

$page_at = '/agent/custom/status-page/';
$public = '/guest/custom/status-page/';
require "$itflow/config.php";
$one = fn(string $query) => $mysqli->query($query)->fetch_row()[0] ?? null;
$plain = fn(string $html) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
[$status, $page] = ask($page_at);
$token = preg_match('/name="csrf_token" value="([^"]+)"/', $page, $m) ? $m[1] : '';
$send = fn(array $fields) => ask($page_at, $fields + ['csrf_token' => $token]);
check('closed until it is switched on', askSignedOut($public)[0] === 404 && askSignedOut("{$page_at}preview.php")[0] === 302 && askSignedOut($page_at)[0] === 302);
ask($page_at, ['do' => 'settings', 'public' => 1, 'csrf_token' => 'wrong']);
check('not switched on without a valid token', askSignedOut($public)[0] === 404);
$send(['do' => 'service-add', 'name' => 'Email', 'note' => 'Sending & receiving']);
$send(['do' => 'service-add', 'name' => 'Phones <i>']);
[$email, $phones] = [$one("SELECT service_id FROM mod_status_page__services WHERE service_name = 'Email'"), $one("SELECT service_id FROM mod_status_page__services WHERE service_name LIKE 'Phones%'")];
[$status, $body] = ask("{$page_at}preview.php");
check('preview: for who is signed in', $status === 200 && str_contains($body, 'This is a preview') && str_contains($body, 'Everything is working'), $plain($body));
$send(['do' => 'settings', 'public' => 1, 'intro' => 'Call us']);
[$status, $body] = askSignedOut($public);
check('open: everyone sees it, without the preview line', $status === 200 && str_contains($body, 'Everything is working') && str_contains($body, 'Call us') && !str_contains($body, 'preview'), $plain($body));
check('open: the style is there', askSignedOut("{$public}status.css")[0] === 200);

$send(['do' => 'problem', 'title' => 'No services ticked', 'level' => 3]);
check('a problem needs a service', $one('SELECT COUNT(*) FROM mod_status_page__events') == 0);
$send(['do' => 'problem', 'title' => 'Mail is slow', 'level' => 2, 'services' => [$email, 9999], 'text' => "Looking <script>alert(1)</script>\ninto it"]);
$event = $one('SELECT MAX(event_id) FROM mod_status_page__events');
[, $body] = askSignedOut($public);
check('a problem: on the page at once, for its service only', str_contains($body, 'We know about a problem') && str_contains($body, 'Mail is slow') && substr_count($body, 'class="state level-2"') === 1 && substr_count($body, 'class="state fine"') === 1, $plain($body));
check('a problem: no script comes through', !str_contains($body, '<script') && !str_contains($body, '<i>'), $body);
check('a problem: today is marked', substr_count($body, '<rect') === 180 && substr_count($body, 'class="level-2"><title>') === 1, $plain($body));
check('nothing about who works here', !str_contains($body, 'test@example.com') && !str_contains($body, 'csrf'));
$send(['do' => 'news', 'id' => $event, 'text' => 'Found it']);
$send(['do' => 'over', 'id' => $event, 'text' => 'Fixed']);
[, $body] = askSignedOut($public);
check('solved: all is well again, and it is listed with its news', str_contains($body, 'Everything is working') && str_contains($body, 'Solved') && strpos($body, 'Fixed') < strpos($body, 'Found it'), $plain($body));

$send(['do' => 'plan', 'title' => 'Backwards', 'from' => '2030-01-02T10:00', 'until' => '2030-01-01T10:00', 'services' => [$email]]);
$send(['do' => 'plan', 'title' => 'New server', 'from' => date('Y-m-d\TH:i', time() + 86400), 'until' => date('Y-m-d\TH:i', time() + 90000), 'services' => [$phones]]);
[, $body] = askSignedOut($public);
check('planned work: coming up, and all is well meanwhile', str_contains($body, 'Coming up') && str_contains($body, 'New server') && !str_contains($body, 'Backwards') && str_contains($body, 'Everything is working'), $plain($body));
$mysqli->query("UPDATE mod_status_page__events SET event_from = NOW() - INTERVAL 1 HOUR WHERE event_title = 'New server'");
[, $body] = askSignedOut($public);
check('planned work: going on by itself, without spoiling the day', str_contains($body, 'Planned work going on') && substr_count($body, 'class="level-0"><title>') === 0, $plain($body));
$mysqli->query("UPDATE mod_status_page__events SET event_until = NOW() - INTERVAL 1 MINUTE WHERE event_title = 'New server'");
check('planned work: over by itself', str_contains(askSignedOut($public)[1], 'Everything is working'));
$send(['do' => 'delete', 'id' => $event]);
check('taken off: nothing of it is left', !str_contains(askSignedOut($public)[1], 'Mail is slow') && $one("SELECT COUNT(*) FROM mod_status_page__updates WHERE event_id = $event") == 0);

// ---------- who may do what ----------
$role = $one('SELECT user_role_id FROM users WHERE user_id = 1');
$mysqli->query("UPDATE users SET user_role_id = 2 WHERE user_id = 1");
[, $page] = ask($page_at);
$send(['do' => 'settings', 'public' => 0]);
$send(['do' => 'service-remove', 'id' => $email]);
$send(['do' => 'problem', 'title' => 'By a technician', 'level' => 1, 'services' => [$email]]);
check('a technician: reports problems, and leaves the page and its services alone', !str_contains($page, 'id="public"') && $one('SELECT settings_public FROM mod_status_page__settings') == 1 && $one('SELECT COUNT(*) FROM mod_status_page__services') == 2
    && str_contains(askSignedOut($public)[1], 'By a technician'));
$mysqli->query("UPDATE users SET user_role_id = $role WHERE user_id = 1");
$send(['do' => 'settings', 'intro' => '']);
check('switched off: closed again', askSignedOut($public)[0] === 404);

// ---------- in demo mode nothing is open to people who aren't signed in ----------
$send(['do' => 'settings', 'public' => 1]);
$config = file_get_contents("$itflow/config.php");
file_put_contents("$itflow/config.php", "$config\n\$config_demo_mode = true;\n");
// PHP looks at a changed file again after two seconds
sleep(3);
[$status, $body, $to] = askSignedOut($public);
file_put_contents("$itflow/config.php", $config);
sleep(3);
check('demo mode: sends you to the preview, which asks to sign in', $status === 302 && str_contains($to, 'status-page/preview.php') && !str_contains($body, 'By a technician'), "$status $to");
check('and open again outside demo mode', askSignedOut($public)[0] === 200);
