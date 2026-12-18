<?php

/*
 * Password check - looks at up to 200 saved passwords and answers with the ones to change. Asked by the
 * page, a batch at a time. A password itself is never sent anywhere, shown or kept: each is turned into its
 * SHA-1, and Have I Been Pwned is asked for every leaked password whose SHA-1 starts with the same five
 * characters (hundreds of them). Whether ours is among those is seen here.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

const PASSWORD_CHECK_SHORT = 12;

enforceUserPermission('module_credential');
validateCSRFToken();
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (vaultLocked()) {
    http_response_code(423);
    exit(json_encode(['error' => 'Your credentials are locked. Unlock them and try again.']));
}

/** [the start of a SHA-1 => [the rest of it => how often it leaked]] for each start; a start that couldn't be asked is left out. */
function passwordCheckLeaks(array $starts): array
{
    $answers = [];
    $waiting = array_values($starts);
    $multi = curl_multi_init();
    $running = [];
    while ($waiting || $running) {
        while ($waiting && count($running) < 20) {
            $start = array_pop($waiting);
            $curl = curl_init("https://api.pwnedpasswords.com/range/$start");
            curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => 'ITFlow password check', CURLOPT_HTTPHEADER => ['Add-Padding: true'],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
            curl_multi_add_handle($multi, $curl);
            $running[spl_object_id($curl)] = $start;
        }
        curl_multi_exec($multi, $active);
        while ($done = curl_multi_info_read($multi)) {
            $curl = $done['handle'];
            if ($done['result'] === CURLE_OK && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200) {
                $start = $running[spl_object_id($curl)];
                $answers[$start] = [];
                foreach (preg_split('/\R/', (string) curl_multi_getcontent($curl), -1, PREG_SPLIT_NO_EMPTY) as $line) {
                    [$rest, $times] = explode(':', $line) + [1 => '0'];
                    if (intval($times) > 0) {
                        $answers[$start][$rest] = intval($times);
                    }
                }
            }
            unset($running[spl_object_id($curl)]);
            curl_multi_remove_handle($multi, $curl);
        }
        if ($running) {
            curl_multi_select($multi, 1);
        }
    }
    return $answers;
}

$ids = array_slice(array_filter(array_map('intval', explode(',', (string) ($_POST['ids'] ?? '')))), 0, 200);
$found = [];
$out = ['checked' => 0, 'unknown' => 0, 'found' => []];
if ($ids) {
    $sql = mysqli_query($mysqli, 'SELECT credential_id, credential_name, credential_password, credential_client_id, client_name FROM credentials LEFT JOIN clients ON client_id = credential_client_id
        WHERE credential_id IN (' . implode(',', $ids) . ") AND credential_archived_at IS NULL AND COALESCE(credential_password, '') <> '' AND NOT " . credentialExternalSql() . clientScopeSql('credential_client_id'));
    while ($row = mysqli_fetch_assoc($sql)) {
        $password = decryptCredentialEntry($row['credential_password']);
        if ($password === false || $password === '') {
            $out['unknown']++;
            continue;
        }
        $sha1 = strtoupper(sha1($password));
        $found[] = ['start' => substr($sha1, 0, 5), 'rest' => substr($sha1, 5), 'short' => mb_strlen($password) < PASSWORD_CHECK_SHORT, 'row' => $row];
    }
    unset($password, $sha1);
}
$leaks = passwordCheckLeaks(array_unique(array_column($found, 'start')));
foreach ($found as $one) {
    if (!isset($leaks[$one['start']])) {
        $out['unknown']++;
    } else {
        $out['checked']++;
    }
    $times = $leaks[$one['start']][$one['rest']] ?? 0;
    if ($times || $one['short']) {
        $client_id = intval($one['row']['credential_client_id']);
        $out['found'][] = ['name' => $one['row']['credential_name'], 'client' => (string) $one['row']['client_name'], 'times' => $times, 'short' => $one['short'],
            'url' => '/agent/credentials.php?' . http_build_query(($client_id ? ['client_id' => $client_id] : []) + ['q' => $one['row']['credential_name']])];
    }
}
logAudit('Credential', 'View', "$session_name ran a password check on " . count($found) . ' credentials - no password was shown');
echo json_encode($out);
