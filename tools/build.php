<?php

/*
 * Builds the site and the signed catalogue in docs/ from modules/ and fixes/.
 *
 *   php tools/build.php <signing-key.pem> [output folder]
 */

chdir(dirname(__DIR__));
$key = openssl_pkey_get_private((string) @file_get_contents($argv[1] ?? '')) ?: stop('Give the signing key: php tools/build.php <key.pem>');
$out = rtrim($argv[2] ?? 'docs', '/');
const AREAS = ['agent', 'admin', 'client', 'guest'];
const DEMO = 'https://itflow-demo.fjordflow.net/see/?to=';
const REPO = 'https://github.com/MydsiIversen/itflow-modules';
const VERSION = '/^\d+\.\d+\.\d+$/';

function stop(string $why): never
{
    fwrite(STDERR, "BUILD STOPPED: $why\n");
    exit(1);
}

function readInfo(string $folder, string $file): array
{
    $info = json_decode((string) file_get_contents("$folder/$file"), true) ?? stop("$folder/$file is not JSON");
    $slug = basename($folder);
    preg_match('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/', $slug) || stop("$slug is not a usable name");
    foreach (['name', 'summary', 'description', 'version', 'itflow_min'] as $needed) {
        !empty($info[$needed]) || stop("$slug has no $needed");
    }
    preg_match(VERSION, $info['version']) || stop("$slug: version has to look like 1.0.0");
    return $info;
}

function filesUnder(string $folder): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $files[] = $file->getPathname();
    }
    sort($files);
    return $files;
}

function json(array $data, int $more = 0): string
{
    return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | $more);
}

$packages = [];
foreach (glob('modules/*', GLOB_ONLYDIR) as $folder) {
    $slug = basename($folder);
    $info = readInfo($folder, 'module.json');
    $files = [];
    foreach (AREAS as $area) {
        if (!is_dir("$folder/$area")) {
            continue;
        }
        foreach (filesUnder("$folder/$area") as $file) {
            if (str_ends_with($file, '.php')) {
                exec('php -l ' . escapeshellarg($file) . ' 2>&1', $said, $code);
                $code === 0 || stop(implode("\n", $said));
            }
            $files[substr($file, strlen($folder) + 1)] = base64_encode(file_get_contents($file));
        }
    }
    $files || stop("$slug has no files");

    // sql/1.0.0.sql: what a first install makes. Each later version: one statement, so a failed update can be run again
    $sql = [];
    $own = 'mod_' . str_replace('-', '_', $slug) . '__';
    $steps = glob("$folder/sql/*.sql");
    usort($steps, fn($a, $b) => version_compare(basename($a, '.sql'), basename($b, '.sql')));
    foreach ($steps as $n => $file) {
        $version = basename($file, '.sql');
        preg_match(VERSION, $version) && version_compare($version, $info['version'], '<=') || stop("$file: not a version of $slug so far");
        $statements = array_values(array_filter(array_map('trim', preg_split('/;\s*(\n|$)/', file_get_contents($file)))));
        $n === 0 || count($statements) === 1 || stop("$file: one statement for each version after the first");
        foreach ($statements as $statement) {
            preg_match("/^(CREATE TABLE IF NOT EXISTS|ALTER TABLE|INSERT INTO|UPDATE|DROP TABLE IF EXISTS)\s+`?$own/i", $statement) || stop("$file: every statement has to start with one of the allowed words and a $own table");
        }
        $sql[$version] = $statements;
    }
    foreach ($info['links'] ?? [] as $link) {
        preg_match("#^/(agent|admin|client|guest)/custom/$slug/#", $link['uri']) || stop("$slug: a menu link has to go to its own pages");
        in_array($link['menu'], ['agent', 'top', 'portal', 'admin', 'reports'], true) || stop("$slug: no menu called {$link['menu']}");
    }
    // The demo has every module; its link signs a visitor in and opens this page
    preg_match("#^/(agent|admin)/custom/$slug/[A-Za-z0-9_./-]*$#", $info['demo'] ?? '') || stop("$slug: demo has to be the page the demo link opens, like /agent/custom/$slug/");
    // Every module is explained: three to six short points
    $points = array_filter($info['features'] ?? [], fn($feature) => !empty($feature['title']) && !empty($feature['text']));
    count($points) >= 3 && count($points) <= 6 && $points === ($info['features'] ?? []) || stop("$slug: features has to explain it in three to six points, each with a title and a text");
    foreach ($info['images'] ?? [] as $image) {
        preg_match('/^[a-z0-9-]+\.png$/', $image['file'] ?? '') && is_file("$folder/{$image['file']}") && !empty($image['caption']) || stop("$slug: an image needs its .png file and a caption");
    }
    $packages[$slug] = [$info, ['slug' => $slug, 'kind' => 'module', 'version' => $info['version'], 'files' => $files, 'sql' => (object) $sql, 'links' => $info['links'] ?? []], $folder];
}
foreach (glob('fixes/*', GLOB_ONLYDIR) as $folder) {
    $slug = basename($folder);
    $info = readInfo($folder, 'fix.json');
    !empty($info['itflow_max']) || stop("$slug: a fix says which ITFlow it was last tested on (itflow_max)");
    isset($packages[$slug]) && stop("$slug is both a module and a fix");
    $patch = (string) file_get_contents("$folder/fix.patch");
    preg_match_all('#^\+\+\+ (\S+)#m', $patch, $m);
    $m[1] || stop("$slug: fix.patch changes nothing");
    foreach ($m[1] as $path) {
        preg_match('#^b/(?!\.git/|config\.php|uploads/)[A-Za-z0-9_./-]+$#', $path) && !str_contains($path, '..') || stop("$slug: a fix can't touch $path");
    }
    $packages[$slug] = [$info, ['slug' => $slug, 'kind' => 'fix', 'version' => $info['version'], 'patch' => base64_encode($patch)], $folder];
}
$packages || stop('nothing to build');
ksort($packages);

@mkdir("$out/packages", 0755, true);
@mkdir("$out/img", 0755, true);
$index = ['format' => 1, 'serial' => 0, 'installer_sha256' => '', 'packages' => []];
$cards = '';
$first = array_key_first(array_filter($packages, fn($package) => is_file("$package[2]/preview.mp4"))) ?? '';
foreach ($packages as $slug => [$info, $package, $folder]) {
    $file = "packages/$slug-{$info['version']}.json";
    $json = json($package);
    if (is_file("$out/$file") && file_get_contents("$out/$file") !== $json) {
        stop("$slug {$info['version']} is published already and has changed since. Give it a new version");
    }
    file_put_contents("$out/$file", $json);
    $index['packages'][$slug] = array_filter([
        'kind' => $package['kind'], 'name' => $info['name'], 'summary' => $info['summary'], 'version' => $info['version'],
        'itflow_min' => $info['itflow_min'], 'itflow_max' => $info['itflow_max'] ?? '', 'where' => $info['where'] ?? '',
        'file' => $file, 'sha256' => hash('sha256', $json),
    ], fn($value) => $value !== '');
    $cards .= card($slug, $info, $package, $folder, $slug === $first);
    foreach (['screenshot.png' => "$slug.png", 'preview.mp4' => "$slug.mp4", 'preview.jpg' => "$slug.jpg"] + array_map(fn($file) => "$slug-$file", array_column($info['images'] ?? [], 'file', 'file')) as $file => $as) {
        if (is_file("$folder/$file")) {
            copy("$folder/$file", "$out/img/$as");
        }
    }
}

$installer = str_replace('%%PUBLIC_KEY%%', trim(file_get_contents('installer/public-key.pem')), file_get_contents('installer/modules.php'), $times);
$times === 1 || stop('the installer has no place for the public key');
file_put_contents("$out/modules.php", $installer);
$index['installer_sha256'] = hash('sha256', $installer);

// The serial only goes up, and only when something changed, so building twice gives the same files
$before = json_decode((string) @file_get_contents("$out/index.json"), true) ?: ['serial' => 0];
$index['serial'] = $before['serial'];
if ($index != $before) {
    $index['serial'] = max(time(), $before['serial'] + 1);
    $json = json($index, JSON_PRETTY_PRINT) . "\n";
    openssl_sign($json, $signature, $key, OPENSSL_ALGO_SHA256) || stop('signing failed');
    openssl_verify($json, $signature, file_get_contents('installer/public-key.pem'), OPENSSL_ALGO_SHA256) === 1 || stop('the signing key does not belong to installer/public-key.pem');
    file_put_contents("$out/index.json", $json);
    file_put_contents("$out/index.json.sig", base64_encode($signature) . "\n");
}

file_put_contents("$out/index.html", strtr(file_get_contents('tools/page.html'), [
    '{{cards}}' => $cards,
    '{{preview}}' => $first === '' ? '' : preview($first, $packages[$first][0], $packages[$first][2]),
    '{{demo}}' => $first === '' ? '' : demoButton($packages[$first][0]),
    '{{picture}}' => "img/$first.png",
    // A way down the page, once there is more than one to choose from
    '{{index}}' => count($packages) < 2 ? '' : '<nav><ul>' . implode('', array_map(fn($slug) => "<li><a href=\"#$slug\"><strong>" . htmlspecialchars($packages[$slug][0]['name']) . '</strong> ' . htmlspecialchars($packages[$slug][0]['summary']) . '</a></li>', array_keys($packages))) . '</ul></nav>',
]));
@mkdir("$out/font", 0755, true);
foreach (glob('tools/font/*') as $file) {
    copy($file, "$out/font/" . basename($file));
}
copy('tools/page.css', "$out/page.css");
copy('tools/page.js', "$out/page.js");
touch("$out/.nojekyll");
echo count($packages) . " package(s), serial {$index['serial']}\n";

/** What a package puts into an ITFlow, read from the package itself. */
function adds(array $package, string $own): string
{
    $many = fn(int $count, string $one) => ([1 => 'one', 'two', 'three', 'four', 'five', 'six'][$count] ?? $count) . " $one" . ($count === 1 ? '' : 's');
    if ($package['kind'] === 'fix') {
        preg_match_all('#^\+\+\+ b/#m', base64_decode($package['patch']), $m);
        return 'Changes ' . $many(count($m[0]), 'file') . ' of ITFlow itself.';
    }
    preg_match_all("/CREATE TABLE IF NOT EXISTS `?($own\w+)/", implode("\n", array_merge(...array_values((array) $package['sql']) ?: [[]])), $m);
    $parts = array_filter([$package['links'] ? $many(count($package['links']), 'menu item') : '', $m[1] ? $many(count(array_unique($m[1])), 'table') . ' of its own' : '']);
    return ($parts ? 'Adds ' . implode(' and ', $parts) . ". ITFlow's" : "ITFlow's") . ' own files stay untouched.';
}

/** The recording of a module at work, in a TV - or its picture while there is no recording. */
function preview(string $slug, array $info, string $folder): string
{
    $alt = htmlspecialchars($info['screenshot_alt'] ?? $info['name'], ENT_QUOTES);
    if (is_file("$folder/preview.mp4")) {
        return "<figure class=\"tv\"><video src=\"img/$slug.mp4\" poster=\"img/$slug.jpg\" autoplay muted loop playsinline aria-label=\"$alt\"></video><button type=\"button\" class=\"pause\">Pause</button></figure>";
    }
    return is_file("$folder/screenshot.png") ? "<figure class=\"tv\"><img src=\"img/$slug.png\" alt=\"$alt\"></figure>" : '';
}

function demoButton(array $info): string
{
    return empty($info['demo']) ? '' : '<a class="button" href="' . htmlspecialchars(DEMO . $info['demo'], ENT_QUOTES) . '">Open the demo</a>';
}

function card(string $slug, array $info, array $package, string $folder, bool $first): string
{
    $e = fn($text) => htmlspecialchars((string) $text, ENT_QUOTES);
    $kind = $package['kind'];
    $fits = 'ITFlow ' . $info['itflow_min'] . (empty($info['itflow_max']) ? ' or later' : ($info['itflow_max'] === $info['itflow_min'] ? '' : ' to ' . $info['itflow_max']));
    $html = "\n    <article id=\"$slug\">\n"
        . "      <h2>{$e($info['name'])}" . ($kind === 'fix' ? ' <span class="kind">Fix</span>' : '') . "</h2>\n"
        . "      <p class=\"lead\">{$e($info['description'])}</p>\n"
        // The first one is in the TV at the top of the page
        . ($first ? '' : '      ' . preview($slug, $info, $folder) . "\n");
    if (!empty($info['features'])) {
        $html .= "      <ul class=\"features\">\n";
        foreach ($info['features'] as $feature) {
            $html .= "        <li><h3>{$e($feature['title'])}</h3><p>{$e($feature['text'])}</p></li>\n";
        }
        $html .= "      </ul>\n";
    }
    $html .= "      <div class=\"install\">\n"
        . "        <pre><code>curl -fsSL https://mydsiiversen.github.io/itflow-modules/modules.php | sudo -u www-data php -- install $slug</code></pre>\n"
        . "        <button type=\"button\" class=\"copy\" hidden>Copy</button>\n"
        . "      </div>\n"
        . "      <p class=\"meta\">Version {$e($info['version'])}, for $fits. " . adds($package, 'mod_' . str_replace('-', '_', $slug) . '__') . "</p>\n"
        . '      <p class="actions">' . demoButton($info) . ' <a href="' . REPO . '/tree/main/' . ($kind === 'fix' ? 'fixes' : 'modules') . "/$slug\">Read the source</a></p>\n";
    foreach ($info['images'] ?? [] as $image) {
        $html .= "      <figure class=\"shot\"><a href=\"img/$slug-{$image['file']}\"><img src=\"img/$slug-{$image['file']}\" alt=\"See it larger\" loading=\"lazy\"></a><figcaption>{$e($image['caption'])} Click it to see it larger.</figcaption></figure>\n";
    }
    return $html
        . (empty($info['issue']) ? '' : "      <section class=\"comments\" data-issue=\"" . intval($info['issue']) . "\">\n"
            . "        <h3>Requests and comments</h3>\n"
            . "        <p>Something you'd change? <a href=\"" . REPO . '/issues/' . intval($info['issue']) . "#new_comment_field\">Say so on GitHub</a></p>\n"
            . "      </section>\n")
        . "    </article>\n";
}
