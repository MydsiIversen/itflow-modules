<?php

/* On call: turns, the clocks changing, swaps, and who may do what. Run by tests/pages.php, signed in as an admin. */

require_once __DIR__ . '/agent/parts/rota.php';
$zone = date_default_timezone_get();
date_default_timezone_set('Europe/Copenhagen');

// ---------- whose turn it is: three people, a week each, from Monday 5 January 2026 at 9 ----------
foreach (['2026-01-05 08:59' => 2, '2026-01-05 09:00' => 0, '2026-01-12 08:59' => 0, '2026-01-12 09:00' => 1, '2026-01-19 09:00' => 2, '2026-01-26 09:00' => 0, '2025-12-29 09:00' => 2, '2025-12-22 09:00' => 1,
    '2026-03-30 08:59' => 2, '2026-03-30 09:00' => 0, '2026-10-26 08:59' => 2, '2026-10-26 09:00' => 0] as $at => $who) {
    check("turns: at $at it is person $who", onCallTurn('2026-01-05', 7, '09:00:00', 3, new DateTimeImmutable($at))[0] === $who, (string) onCallTurn('2026-01-05', 7, '09:00:00', 3, new DateTimeImmutable($at))[0]);
}
[, $from, $until] = onCallTurn('2026-01-05', 7, '09:00:00', 3, new DateTimeImmutable('2026-03-28 12:00'));
check('turns: handed over at 9 also when the clocks change', $from->format('Y-m-d H:i') === '2026-03-23 09:00' && $until->format('Y-m-d H:i') === '2026-03-30 09:00');
$shown = fn(array $plan) => implode(' | ', array_map(fn($shift) => $shift['user_id'] . ' ' . $shift['from']->format('md H') . '-' . $shift['until']->format('md H'), $plan));
$set = ['settings_start' => '2026-01-05', 'settings_days' => 7, 'settings_handover' => '09:00:00'];
$plan = fn(array $people, array $swaps) => $shown(onCallPlan($set, $people, $swaps, new DateTimeImmutable('2026-01-06 12:00'), new DateTimeImmutable('2026-01-20 12:00')));
$swap = fn(int $id, string $from, string $until, int $user) => ['swap_id' => $id, 'swap_from' => "2026-$from:00", 'swap_until' => "2026-$until:00", 'user_id' => $user, 'swap_note' => ''];
foreach ([
    ['no swaps', [10, 20], [], '10 0105 09-0112 09 | 20 0112 09-0119 09 | 10 0119 09-0126 09'],
    ['one person is always on', [10], [], '10 0105 09-0126 09'],
    ['a swap in the middle of a turn', [10, 20], [$swap(1, '01-08 18:00', '01-09 08:00', 30)], '10 0105 09-0108 18 | 30 0108 18-0109 08 | 10 0109 08-0112 09 | 20 0112 09-0119 09 | 10 0119 09-0126 09'],
    ['a swap over a handover', [10, 20], [$swap(1, '01-11 09:00', '01-13 09:00', 30)], '10 0105 09-0111 09 | 30 0111 09-0113 09 | 20 0113 09-0119 09 | 10 0119 09-0126 09'],
    ['a swap going on now', [10, 20], [$swap(1, '01-06 08:00', '01-06 20:00', 20)], '20 0106 08-0106 20 | 10 0106 20-0112 09 | 20 0112 09-0119 09 | 10 0119 09-0126 09'],
    ['a newer swap wins', [10, 20], [$swap(1, '01-08 09:00', '01-11 09:00', 30), $swap(2, '01-09 09:00', '01-10 09:00', 40)], '10 0105 09-0108 09 | 30 0108 09-0109 09 | 40 0109 09-0110 09 | 30 0110 09-0111 09 | 10 0111 09-0112 09 | 20 0112 09-0119 09 | 10 0119 09-0126 09'],
    ['nobody', [], [], ''],
] as [$what, $people, $swaps, $want]) {
    check("plan: $what", $plan($people, $swaps) === $want, $plan($people, $swaps));
}
date_default_timezone_set($zone);

// ---------- the page ----------
$page_at = '/agent/custom/on-call/';
require "$itflow/config.php";
$one = fn(string $query) => $mysqli->query($query)->fetch_row()[0] ?? null;
[$status, $page] = ask($page_at);
$token = preg_match('/name="csrf_token" value="([^"]+)"/', $page, $m) ? $m[1] : '';
$send = fn(array $fields) => ask($page_at, $fields + ['csrf_token' => $token]);
check('empty: says nobody is on call', $status === 200 && str_contains($page, 'Nobody is on call'));
check('not without signing in', askSignedOut($page_at)[0] === 302);
ask($page_at, ['do' => 'add', 'user_id' => 1, 'csrf_token' => 'wrong']);
check('nothing changes without a valid token', $one('SELECT COUNT(*) FROM mod_on_call__people') == 0);
$mysqli->query("INSERT INTO users SET user_name = 'Kim <img src=x>', user_email = 'two@example.com', user_password = 'x', user_role_id = 2");
$two = $mysqli->insert_id;
$send(['do' => 'add', 'user_id' => 1, 'phone' => '+45 12 34 56 78']);
$send(['do' => 'add', 'user_id' => $two]);
[, $page] = ask($page_at);
check('turns: the first is on right away, with a number to call', preg_match('/On call now.*?Test.*?Until/s', strip_tags($page)) && str_contains($page, 'href="tel:+4512345678"'), strip_tags($page));
check('names are shown as text', str_contains($page, 'Kim &lt;img src=x&gt;') && !str_contains($page, '<img src=x'), strip_tags($page));
$send(['do' => 'up', 'user_id' => $two]);
check('turns: moving up changes the order', $one('SELECT user_id FROM mod_on_call__people ORDER BY person_order LIMIT 1') == $two);
$send(['do' => 'swap-add', 'user_id' => 1, 'from' => '2026-01-02T10:00', 'until' => '2026-01-01T10:00']);
$send(['do' => 'swap-add', 'user_id' => 999, 'from' => date('Y-m-d\TH:i'), 'until' => date('Y-m-d\TH:i', time() + 9000)]);
check('taking over: not backwards, and not for somebody who isn\'t there', $one('SELECT COUNT(*) FROM mod_on_call__swaps') == 0);
$send(['do' => 'swap-add', 'user_id' => 1, 'from' => date('Y-m-d\TH:i', time() - 86400), 'until' => date('Y-m-d\TH:i', time() + 86400), 'note' => 'Concert']);
check('taking over: counts at once', (bool) preg_match('/On call now\s+Test\s+Until[^<]*Concert/s', strip_tags(ask($page_at)[1])), strip_tags(ask($page_at)[1]));
$mysqli->query("UPDATE users SET user_status = 0 WHERE user_id = $two");
check('somebody whose account is off gets no turn', !str_contains(ask($page_at)[1], 'Kim &lt;img'));

// ---------- who may do what ----------
$role = $one('SELECT user_role_id FROM users WHERE user_id = 1');
$mysqli->query("INSERT INTO user_roles SET role_name = 'Looker', role_is_admin = 0");
$looker = $mysqli->insert_id;
$mysqli->query("INSERT INTO user_role_permissions SET user_role_id = $looker, module_id = (SELECT module_id FROM modules WHERE module_name = 'module_support'), user_role_permission_level = 1");
$mysqli->query("UPDATE users SET user_role_id = $looker WHERE user_id = 1");
[$status, $page] = ask($page_at);
$id = $one('SELECT MAX(swap_id) FROM mod_on_call__swaps');
$send(['do' => 'swap-remove', 'id' => $id]);
$send(['do' => 'remove', 'user_id' => 1]);
check('somebody who may only look: sees it and changes nothing', $status === 200 && str_contains($page, 'On call now') && !str_contains($page, 'id="swap"') && !str_contains($page, 'id="turns"')
    && $one('SELECT COUNT(*) FROM mod_on_call__swaps') == 1 && $one('SELECT COUNT(*) FROM mod_on_call__people') == 2);
$mysqli->query("UPDATE user_role_permissions SET user_role_permission_level = 2 WHERE user_role_id = $looker");
$send(['do' => 'remove', 'user_id' => 1]);
$send(['do' => 'swap-remove', 'id' => $id]);
check('a technician: changes hours, not the turns', $one('SELECT COUNT(*) FROM mod_on_call__swaps') == 0 && $one('SELECT COUNT(*) FROM mod_on_call__people') == 2);
$mysqli->query("UPDATE users SET user_role_id = $role WHERE user_id = 1");
