<?php

/* Password check: finds leaked and short ones, gives nothing away, and respects who may see what. Run by tests/pages.php, signed in as an admin. */

$page_at = '/agent/custom/password-check/';
require "$itflow/config.php";
$one = fn(string $query) => $mysqli->query($query)->fetch_row()[0] ?? null;
$mysqli->query("INSERT INTO clients SET client_name = 'Vault <b>One</b>', client_currency_code = 'EUR'");
$first = $mysqli->insert_id;
$mysqli->query("INSERT INTO clients SET client_name = 'Vault Two', client_currency_code = 'EUR'");
$second = $mysqli->insert_id;
[, $page] = ask($page_at);
$token = preg_match('/data-token="([^"]+)"/', $page, $m) ? $m[1] : '';
$strong = 'Zx-' . bin2hex(random_bytes(12));
$short = substr(bin2hex(random_bytes(8)), 0, 9) . '!';
foreach ([[$first, 'Old router', 'password123'], [$first, 'Good one', $strong], [$second, 'Short one', $short]] as [$client, $name, $password]) {
    ask('/agent/post.php', ['add_credential' => '', 'csrf_token' => $token, 'client_id' => $client, 'name' => $name, 'username' => 'admin', 'password' => $password]);
}
check('the passwords are saved by ITFlow itself', $one("SELECT COUNT(*) FROM credentials WHERE credential_client_id IN ($first, $second)") == 3);
[$status, $page] = ask($page_at);
$ids = preg_match('/data-ids="([\d,]*)"/', $page, $m) ? $m[1] : '';
check('page: ready to check all of them, with no password in it', $status === 200 && substr_count($ids, ',') === 2 && !str_contains($page, $strong) && str_contains($page, 'Vault &lt;b&gt;One'), $ids);
check('page: one client on its own', substr_count(preg_match('/data-ids="([\d,]*)"/', ask("$page_at?client=$first")[1], $m) ? $m[1] : '', ',') === 1);
[$status, $answer] = ask("{$page_at}check.php", ['csrf_token' => $token, 'ids' => $ids]);
$data = json_decode($answer, true) ?: [];
$by_name = array_column($data['found'] ?? [], null, 'name');
check('check: all three were looked at', $status === 200 && ($data['checked'] ?? 0) === 3 && ($data['unknown'] ?? 1) === 0, $answer);
check('check: the leaked one is found', ($by_name['Old router']['times'] ?? 0) > 1000, $answer);
check('check: the short one is found, as short only', ($by_name['Short one']['short'] ?? false) === true && $by_name['Short one']['times'] === 0, $answer);
check('check: the good one is left alone', !isset($by_name['Good one']) && count($by_name) === 2, $answer);
check('check: no password and no fingerprint in the answer', !str_contains($answer, 'password123') && !str_contains($answer, $strong) && !str_contains($answer, $short) && !preg_match('/[0-9a-f]{20}/i', $answer), $answer);
check('check: it is in the audit log', (bool) $one("SELECT COUNT(*) FROM logs WHERE log_description LIKE '%ran a password check on 3 credentials%'"));
check('check: not without a valid token', !str_contains(ask("{$page_at}check.php", ['csrf_token' => 'wrong', 'ids' => $ids])[1], 'Old router'));
check('not without signing in', askSignedOut($page_at)[0] === 302 && askSignedOut("{$page_at}check.php", ['ids' => $ids, 'csrf_token' => $token])[0] === 302);

// ---------- who may see what ----------
$role = $one('SELECT user_role_id FROM users WHERE user_id = 1');
$mysqli->query("INSERT INTO user_roles SET role_name = 'Reader', role_is_admin = 0");
$reader = $mysqli->insert_id;
$mysqli->query("UPDATE users SET user_role_id = $reader WHERE user_id = 1");
check('a role without credentials: no page and no check', !str_contains(ask($page_at)[1], 'data-ids') && !str_contains(ask("{$page_at}check.php", ['csrf_token' => $token, 'ids' => $ids])[1], 'Old router'));
$mysqli->query("INSERT INTO user_role_permissions SET user_role_id = $reader, module_id = (SELECT module_id FROM modules WHERE module_name = 'module_credential'), user_role_permission_level = 1");
$mysqli->query("INSERT INTO user_client_permissions SET user_id = 1, client_id = $first, permission_type = 'deny'");
[, $answer] = ask("{$page_at}check.php", ['csrf_token' => $token, 'ids' => $ids]);
check('a client they may not see: left out, also when asked for by hand', !str_contains($answer, 'Old router') && str_contains($answer, 'Short one') && !str_contains(ask($page_at)[1], 'Vault &lt;b&gt;One'), $answer);
$mysqli->query('DELETE FROM user_client_permissions WHERE user_id = 1');
$mysqli->query("UPDATE users SET user_role_id = $role WHERE user_id = 1");
