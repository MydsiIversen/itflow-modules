<?php

/*
 * Tests of the installer, against a throwaway ITFlow that holds nothing to keep:
 *
 *   php tests/run.php /path/to/throwaway-itflow
 *
 * Run as the user that owns that ITFlow's files. It makes its own signing key and packages.
 */

$itflow = realpath($argv[1] ?? '') ?: stop('Give the folder of a throwaway ITFlow');
$repo = dirname(__DIR__);
$work = sys_get_temp_dir() . '/itflow-modules-test-' . getmypid();
$failed = 0;

/** exit() with a text would count as success. */
function stop(string $why): never
{
    echo "FAILED: $why\n";
    exit(1);
}

function check(string $what, bool $ok, string $more = ''): void
{
    global $failed;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $what . ($ok || $more === '' ? '' : "\n      " . str_replace("\n", "\n      ", trim($more))) . "\n";
    $failed += $ok ? 0 : 1;
}

function run(string $command, string $in): array
{
    exec('cd ' . escapeshellarg($in) . " && $command 2>&1", $lines, $code);
    return [$code, implode("\n", $lines)];
}

/** The command as people run it the first time: piped into php, from ITFlow's folder. */
function piped(string $args): array
{
    global $work, $itflow;
    return run("php -- $args --from=$work/out < $work/out/modules.php", $itflow);
}

function kept(string $args): array
{
    global $work, $itflow;
    return run("php scripts/custom/modules.php $args --from=$work/out", $itflow);
}

function put(string $file, string $text): void
{
    @mkdir(dirname($file), 0755, true);
    file_put_contents($file, $text);
    if (basename($file) === 'module.json') {
        file_put_contents(dirname($file) . '/screenshot.png', 'a picture');
    }
    if (in_array(basename($file), ['module.json', 'fix.json'], true)) {
        file_put_contents(dirname($file) . '/icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"></svg>');
    }
}

function build(): void
{
    global $work;
    [$code, $said] = run("php tools/build.php $work/key.pem $work/out", "$work/repo");
    $code === 0 || stop($said);
}

function info(string $version, array $more = []): string
{
    return json_encode($more + ['name' => 'Notes', 'summary' => 'Test', 'description' => 'Test', 'version' => $version, 'itflow_min' => '26.1.0', 'demo' => '/agent/custom/test-notes/',
        'features' => array_fill(0, 3, ['title' => 'Point', 'text' => 'Explained']), 'category' => 'support', 'added' => '2026-01-01', 'steps' => ['Open it'], 'changes' => [$version => ['date' => '2026-01-01', 'text' => 'Test']],
        'links' => [['name' => 'Notes', 'uri' => '/agent/custom/test-notes/', 'icon' => 'book', 'menu' => 'agent']]]);
}

/** Signs a catalogue again after changing it - what only the holder of the key can do. */
function resign(callable $change): void
{
    global $work;
    $index = json_decode(file_get_contents("$work/out/index.json"), true);
    $index = $change($index);
    $json = json_encode($index);
    openssl_sign($json, $signature, file_get_contents("$work/key.pem"), OPENSSL_ALGO_SHA256);
    file_put_contents("$work/out/index.json", $json);
    file_put_contents("$work/out/index.json.sig", base64_encode($signature));
}

require "$itflow/config.php";
$mysqli->set_charset('utf8mb4');
$one = fn(string $sql) => $mysqli->query($sql)->fetch_row()[0] ?? null;
$has = fn(string $table) => (bool) $mysqli->query("SHOW TABLES LIKE '" . str_replace('_', '\_', $table) . "'")->num_rows;

mkdir($work);
run("cp -r $repo $work/repo && rm -rf $work/repo/.git $work/repo/docs $work/repo/modules $work/repo/fixes && mkdir $work/repo/modules $work/repo/fixes", '/');
run("openssl genpkey -algorithm EC -pkeyopt ec_paramgen_curve:P-256 -out $work/key.pem && openssl pkey -in $work/key.pem -pubout -out $work/repo/installer/public-key.pem", '/');

$notes = "$work/repo/modules/test-notes";
put("$notes/module.json", info('1.0.0'));
put("$notes/agent/index.php", "<?php // one\n");
put("$notes/client/page.php", "<?php // portal\n");
put("$notes/sql/1.0.0.sql", "CREATE TABLE IF NOT EXISTS mod_test_notes__notes (note_id int NOT NULL AUTO_INCREMENT PRIMARY KEY, note_text text);\nINSERT INTO mod_test_notes__notes SET note_text = 'first; with a semicolon';\n");
build();

// ---------- first install ----------
[$code, $said] = piped('install test-notes');
check('installs from a pipe', $code === 0, $said);
check('files are in place', is_file("$itflow/agent/custom/test-notes/index.php") && is_file("$itflow/client/custom/test-notes/page.php"));
check('table and its first row are made', $has('mod_test_notes__notes') && $one('SELECT note_text FROM mod_test_notes__notes') === 'first; with a semicolon');
check('menu link is made', $one("SELECT COUNT(*) FROM custom_links WHERE custom_link_uri = '/agent/custom/test-notes/'") == 1);
check('keeps itself in scripts/custom', hash_file('sha256', "$itflow/scripts/custom/modules.php") === hash_file('sha256', "$work/out/modules.php"));
[$code, $said] = kept('install test-notes');
check('a second install changes nothing', $code === 0 && str_contains($said, 'already installed'), $said);
[$code, $said] = run('git status --porcelain --untracked-files=no', $itflow);
check("ITFlow's own files are untouched", $said === '', $said);
[$code, $said] = run("php scripts/custom/modules.php list --from=$work/out", $itflow);
check('list shows it as installed', str_contains($said, '[installed]'), $said);

// ---------- update ----------
$mysqli->query("UPDATE custom_links SET custom_link_name = 'Renamed' WHERE custom_link_uri = '/agent/custom/test-notes/'");
put("$notes/module.json", info('1.1.0'));
put("$notes/agent/index.php", "<?php // two\n");
run("rm -r $notes/client", '/');
put("$notes/sql/1.1.0.sql", "ALTER TABLE mod_test_notes__notes ADD COLUMN note_color varchar(20) DEFAULT 'blue';\n");
build();
[$code, $said] = kept('update');
check('updates', $code === 0 && str_contains(file_get_contents("$itflow/agent/custom/test-notes/index.php"), 'two'), $said);
check('keeps the data and adds the column', $one('SELECT CONCAT(note_text, note_color) FROM mod_test_notes__notes') === 'first; with a semicolonblue');
check('files dropped from the module are gone', !file_exists("$itflow/client/custom/test-notes"));
check("the admin's name for the menu link stays", $one("SELECT custom_link_name FROM custom_links WHERE custom_link_uri = '/agent/custom/test-notes/'") === 'Renamed');

// ---------- a failed update and a failed install are undone ----------
put("$notes/module.json", info('1.2.0'));
put("$notes/agent/index.php", "<?php // three\n");
put("$notes/sql/1.2.0.sql", "ALTER TABLE mod_test_notes__notes DROP COLUMN never_there;\n");
build();
[$code, $said] = kept('update');
check('a failed update says so', $code === 1 && str_contains($said, 'was not installed'), $said);
check('and the old version still stands', str_contains(file_get_contents("$itflow/agent/custom/test-notes/index.php"), 'two') && $one("SELECT package_version FROM mod_store_packages WHERE package_slug = 'test-notes'") === '1.1.0');
unlink("$notes/sql/1.2.0.sql");
put("$notes/module.json", info('1.2.1'));
put("$notes/sql/1.2.1.sql", "ALTER TABLE mod_test_notes__notes ADD COLUMN note_pinned tinyint DEFAULT 0;\n");

$broken = "$work/repo/modules/test-broken";
put("$broken/module.json", json_encode(['links' => [], 'demo' => '/agent/custom/test-broken/'] + json_decode(info('1.0.0'), true)));
put("$broken/agent/index.php", "<?php\n");
put("$broken/sql/1.0.0.sql", "CREATE TABLE IF NOT EXISTS mod_test_broken__a (a_id int);\nCREATE TABLE IF NOT EXISTS mod_test_broken__b (b_id nonsense);\n");
build();
[$code, $said] = kept('install test-broken');
check('a failed install leaves nothing', $code === 1 && !$has('mod_test_broken__a') && !file_exists("$itflow/agent/custom/test-broken") && !$one("SELECT COUNT(*) FROM mod_store_packages WHERE package_slug = 'test-broken'"), $said);
[$code, $said] = kept('update');
check('a corrected version then goes in', $code === 0 && $one("SELECT package_version FROM mod_store_packages WHERE package_slug = 'test-notes'") === '1.2.1', $said);

// ---------- put back after a restore, remove ----------
run("rm -rf $itflow/agent/custom/test-notes $itflow/scripts/custom/modules.php $itflow/scripts/custom/.modules", '/');
[$code, $said] = piped('restore');
check('restore puts lost files back and keeps the data', $code === 0 && is_file("$itflow/agent/custom/test-notes/index.php") && $one('SELECT COUNT(*) FROM mod_test_notes__notes') == 1, $said);
$mysqli->query('RENAME TABLE mod_store_packages TO test_aside');
[$code, $said] = kept('install test-notes');
check('stops at tables it has no record of', $code === 1 && str_contains($said, 'no record') && $one('SELECT COUNT(*) FROM mod_test_notes__notes') == 1, $said);
$mysqli->query('DROP TABLE test_aside, mod_test_notes__notes, mod_store_packages');
[$code, $said] = kept('install test-notes');
check('installs over its own files when the database is older than they are', $code === 0, $said);
[$code, $said] = kept('remove test-notes');
check('remove takes files and link, keeps the data', $code === 0 && !file_exists("$itflow/agent/custom/test-notes") && $has('mod_test_notes__notes') && !$one("SELECT COUNT(*) FROM custom_links WHERE custom_link_uri LIKE '%test-notes%'"), $said);
[$code, $said] = kept('install test-notes');
check('installing again finds the data', $code === 0 && $one('SELECT COUNT(*) FROM mod_test_notes__notes') == 1, $said);
[$code, $said] = kept('remove test-notes --delete-data');
check('remove --delete-data takes the tables too', $code === 0 && !$has('mod_test_notes__notes'), $said);
put("$itflow/agent/custom/test-notes/mine.php", "<?php // the admin's own\n");
[$code, $said] = kept('install test-notes');
check("never overwrites a folder that isn't from here", $code === 1 && is_file("$itflow/agent/custom/test-notes/mine.php"), $said);
run("rm -r $itflow/agent/custom/test-notes", '/');

// ---------- tampering ----------
run("cp -r $work/out $work/good", '/');
$file = "$work/out/" . json_decode(file_get_contents("$work/out/index.json"), true)['packages']['test-notes']['file'];
file_put_contents($file, str_replace('"kind":"module"', '"kind": "module"', file_get_contents($file)));
[$code, $said] = kept('install test-notes');
check('refuses a changed package', $code === 1 && str_contains($said, 'not the file the catalogue describes') && !file_exists("$itflow/agent/custom/test-notes"), $said);
file_put_contents("$work/out/index.json", str_replace('Notes', 'Nodes', file_get_contents("$work/out/index.json")));
[$code, $said] = kept('install test-notes');
check('refuses a changed catalogue', $code === 1 && str_contains($said, 'signature is wrong'), $said);
run("rm -rf $work/out && cp -r $work/good $work/out", '/');
resign(fn($index) => ['serial' => $index['serial'] - 1000] + $index);
[$code, $said] = kept('install test-notes');
check('refuses an older catalogue', $code === 1 && str_contains($said, 'older than the one'), $said);
run("rm -rf $work/out && cp -r $work/good $work/out", '/');
foreach (['agent/../../../login.php', 'scripts/x.php', 'agent/.htaccess'] as $path) {
    $package = json_encode(['slug' => 'test-notes', 'kind' => 'module', 'version' => '1.2.1', 'files' => [$path => base64_encode('<?php')], 'sql' => [], 'links' => []]);
    file_put_contents($file, $package);
    resign(function ($index) use ($package) {
        $index['packages']['test-notes']['sha256'] = hash('sha256', $package);
        return $index;
    });
    [$code, $said] = kept('install test-notes');
    check("even a signed package can't write $path", $code === 1 && str_contains($said, 'outside its own folder'), $said);
}
$package = json_encode(['slug' => 'test-notes', 'kind' => 'module', 'version' => '1.2.1', 'files' => ['agent/a.php' => base64_encode('<?php')], 'sql' => ['1.0.0' => ['UPDATE users SET user_role_id = 3']], 'links' => []]);
file_put_contents($file, $package);
resign(function ($index) use ($package) {
    $index['packages']['test-notes']['sha256'] = hash('sha256', $package);
    return $index;
});
[$code, $said] = kept('install test-notes');
check("even a signed package can't change ITFlow's tables", $code === 1 && str_contains($said, "isn't its own"), $said);
run("rm -rf $work/out && cp -r $work/good $work/out", '/');
resign(function ($index) {
    $index['packages']['test-notes']['itflow_min'] = '99.1.0';
    return $index;
});
[$code, $said] = kept('install test-notes');
check('says when ITFlow is too old for it', $code === 1 && str_contains($said, 'needs ITFlow 99.1.0'), $said);
run("rm -rf $work/out && cp -r $work/good $work/out", '/');

// ---------- fixes ----------
$fix = "$work/repo/fixes/test-fix";
$target = "$itflow/robots.txt";
$released = file_get_contents($target);
file_put_contents($target, "# fixed\n$released");
[, $patch] = run('git diff -- robots.txt', $itflow);
file_put_contents($target, $released);
put("$fix/fix.json", info('1.0.0', ['name' => 'A fix', 'itflow_max' => '99.0.0']));
put("$fix/fix.patch", "$patch\n");
build();
[$code, $said] = kept('install test-fix');
check('a fix goes in', $code === 0 && file_get_contents($target) === "# fixed\n$released", $said);
run('git reset -q --hard HEAD', $itflow);
check("(an ITFlow update takes it out)", file_get_contents($target) === $released);
[$code, $said] = kept('fixes');
check('fixes puts it back', $code === 0 && file_get_contents($target) === "# fixed\n$released", $said);
[$code, $said] = kept('fixes');
check('and is silent when all is well', $code === 0 && $said === '', $said);
[$code, $said] = kept('remove test-fix');
check('a fix comes out again', $code === 0 && file_get_contents($target) === $released, $said);
kept('install test-fix');
run('git -c user.name=t -c user.email=t@example.com commit -qam included', $itflow);
[$code, $said] = kept('fixes');
check('a fix ITFlow has itself is dropped', $code === 0 && str_contains($said, 'has this fix itself now') && !$one("SELECT COUNT(*) FROM mod_store_packages WHERE package_slug = 'test-fix'") && file_get_contents($target) === "# fixed\n$released", $said);
run('git reset -q --hard HEAD~1', $itflow);
kept('install test-fix');
run('git reset -q --hard HEAD', $itflow);
file_put_contents($target, "entirely different\n");
[$code, $said] = kept('fixes');
[$again, $quiet] = kept('fixes');
check("a fix that doesn't fit says so once and changes nothing", $code === 1 && str_contains($said, "doesn't fit") && $again === 0 && $quiet === '' && file_get_contents($target) === "entirely different\n", "$said\n$quiet");
run('git checkout -q -- robots.txt', $itflow);
kept('remove test-fix');

// ---------- this file's own updates, and odd use ----------
file_put_contents("$work/repo/installer/modules.php", file_get_contents("$work/repo/installer/modules.php") . "\n// newer\n");
build();
kept('install test-notes');
put("$itflow/scripts/custom/modules.php", file_get_contents("$work/good/modules.php"));
[$code, $said] = kept('update');
check('update brings this file up to date first and carries on', $code === 0 && str_ends_with(file_get_contents("$itflow/scripts/custom/modules.php"), "// newer\n") && substr_count($said, 'up to date') === 1, $said);
kept('remove test-notes --delete-data');
foreach (['install ../../etc', 'install', 'nonsense', 'list --what', 'install not-there', 'remove not-there'] as $args) {
    [$code, $said] = kept($args);
    check("\"$args\" stops", $code === 1, $said);
}
[$code, $said] = run("php -- list --from=$work/out < $work/out/modules.php", '/');
check('outside an ITFlow folder it says where to go', $code === 1 && str_contains($said, 'Go to it first'), $said);

$mysqli->query('DROP TABLE IF EXISTS mod_store_packages');
run("rm -rf $work $itflow/scripts/custom/modules.php $itflow/scripts/custom/.modules", '/');
echo $failed ? "\n$failed FAILED\n" : "\nAll passed\n";
exit($failed ? 1 : 0);
