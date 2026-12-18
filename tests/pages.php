<?php

/*
 * Opens every module's page in a throwaway ITFlow with nothing in it - no clients, no tickets:
 *
 *   php tests/pages.php /path/to/throwaway-itflow <email> <password> <built catalogue folder>
 *
 * Run as the user that owns that ITFlow's files.
 */

[, $itflow, $email, $password, $out] = $argv + [1 => '', 2 => '', 3 => '', 4 => ''];
$address = '127.0.0.1:8471';
$cookies = [];
$failed = 0;

/** One request, as through a proxy that does the HTTPS. [status, body, where it is sent on to] */
function ask(string $path, array $post = [], array $headers = []): array
{
    global $address, $cookies;
    $curl = curl_init("http://$address$path");
    $sent = implode('; ', array_map(fn($name, $value) => "$name=$value", array_keys($cookies), $cookies));
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0', CURLOPT_HTTPHEADER => ['X-Forwarded-Proto: https', "Cookie: $sent", ...$headers],
        CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$cookies) {
            if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $line, $m)) {
                $cookies[$m[1]] = $m[2];
            }
            return strlen($line);
        }]);
    if ($post) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($curl);
    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body, (string) curl_getinfo($curl, CURLINFO_REDIRECT_URL)];
}

function check(string $what, bool $ok, string $more = ''): void
{
    global $failed;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $what . ($ok || $more === '' ? '' : "\n      " . substr(trim($more), 0, 600)) . "\n";
    $failed += $ok ? 0 : 1;
}

/** The same request from a browser that isn't signed in. */
function askSignedOut(string $path, array $post = [], array $headers = []): array
{
    global $cookies;
    $signed_in = $cookies;
    $cookies = [];
    $answer = ask($path, $post, $headers);
    $cookies = $signed_in;
    return $answer;
}

$log = tempnam(sys_get_temp_dir(), 'pages');
$server = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=32767', '-S', $address, '-t', $itflow], [['file', '/dev/null', 'r'], ['file', $log, 'w'], ['file', $log, 'w']], $pipes);
register_shutdown_function(fn() => proc_terminate($server));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8471); $i++) {
    usleep(100000);
}
ask('/login.php');
ask('/login.php', ['email' => $email, 'password' => $password, 'login' => '']);

foreach (glob(dirname(__DIR__) . '/modules/*/module.json') as $file) {
    $slug = basename(dirname($file));
    $path = json_decode(file_get_contents($file), true)['demo'] ?? "/agent/custom/$slug/";
    exec('cd ' . escapeshellarg($itflow) . " && php scripts/custom/modules.php install $slug --from=" . escapeshellarg($out) . ' 2>&1 || php -- install ' . $slug . ' --from=' . escapeshellarg($out) . ' < ' . escapeshellarg("$out/modules.php") . ' 2>&1', $said, $code);
    [$status, $body, $to] = ask($path);
    $error = preg_match('/(Fatal error|Uncaught|Warning|Notice|Deprecated)\b.{0,200}/s', strip_tags($body), $m) ? trim($m[0]) : '';
    $ok = $code === 0 && $status === 200 && $error === '';
    echo ($ok ? 'ok    ' : 'FAIL  ') . "$slug opens with nothing in ITFlow" . ($ok ? '' : "\n      status $status $to $error " . ($code ? implode(' ', $said) : '')) . "\n";
    $failed += $ok ? 0 : 1;
    // What else a module wants to be sure of: modules/<name>/test.php, with ask() and check()
    if ($ok && is_file(dirname($file) . '/test.php')) {
        (static function (string $test, string $itflow): void {
            require $test;
        })(dirname($file) . '/test.php', $itflow);
    }
}
unlink($log);
echo $failed ? "\n$failed FAILED\n" : "All pages open\n";
exit($failed ? 1 : 0);
