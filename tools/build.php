<?php

/*
 * Builds the site and the signed catalogue in docs/ from modules/ and fixes/.
 *
 *   php tools/build.php <signing-key.pem> [output folder]
 */

chdir(dirname(__DIR__));
require __DIR__ . '/site.php';
$key = openssl_pkey_get_private((string) @file_get_contents($argv[1] ?? '')) ?: stop('Give the signing key: php tools/build.php <key.pem>');
$out = rtrim($argv[2] ?? 'docs', '/');
const AREAS = ['agent', 'admin', 'client', 'guest'];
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
    // Its page is a folder of the site, next to these
    !in_array($slug, ['img', 'help', 'packages'], true) || stop("$slug is a folder of the site already");
    preg_match('/^\d{4}-\d\d-\d\d$/', $info['added'] ?? '') || stop("$slug: added is the day it came, like 2026-12-18");
    !empty($info['changes'][$info['version']]) || stop("$slug: changes has to say what is new in {$info['version']}");
    foreach ($info['changes'] as $version => $change) {
        !empty($change['text']) && preg_match('/^\d{4}-\d\d-\d\d$/', $change['date'] ?? '') || stop("$slug: changes for $version needs a date and a text");
    }
    $icon = (string) @file_get_contents("$folder/icon.svg");
    str_starts_with($icon, '<svg') && !preg_match('/<script|\son\w+=|href=/i', $icon) || stop("$slug needs an icon.svg, square and only shapes");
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
    isset(CATEGORIES[$info['category'] ?? '']) && $info['category'] !== 'fixes' || stop("$slug: category has to be one of " . implode(', ', array_diff(array_keys(CATEGORIES), ['fixes'])));
    is_file("$folder/screenshot.png") || stop("$slug has no screenshot.png, 16 by 9, for its page");
    !empty($info['steps']) || stop("$slug: steps has to say what to do once it is installed");
    foreach ($info['images'] ?? [] as $image) {
        preg_match('/^[a-z0-9-]+\.png$/', $image['file'] ?? '') && is_file("$folder/{$image['file']}") && !empty($image['caption']) || stop("$slug: an image needs its .png file and a caption");
    }
    $packages[$slug] = [$info, ['slug' => $slug, 'kind' => 'module', 'version' => $info['version'], 'files' => $files, 'sql' => (object) $sql, 'links' => $info['links'] ?? []], $folder];
}
foreach (glob('fixes/*', GLOB_ONLYDIR) as $folder) {
    $slug = basename($folder);
    $info = ['category' => 'fixes'] + readInfo($folder, 'fix.json');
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
        'file' => $file, 'release' => REPO . "/releases/download/$slug-{$info['version']}/$slug-{$info['version']}.json", 'sha256' => hash('sha256', $json),
    ], fn($value) => $value !== '');
    foreach (['icon.svg' => "$slug.svg", 'screenshot.png' => "$slug.png", 'preview.mp4' => "$slug.mp4", 'preview.jpg' => "$slug.jpg"] + array_map(fn($file) => "$slug-$file", array_column($info['images'] ?? [], 'file', 'file')) as $file => $as) {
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

file_put_contents("$out/index.html", frontPage($packages));
foreach (array_keys($packages) as $slug) {
    @mkdir("$out/$slug", 0755, true);
    file_put_contents("$out/$slug/index.html", modulePage($slug, $packages));
}
@mkdir("$out/help", 0755, true);
file_put_contents("$out/help/index.html", helpPage('img/' . array_key_first($packages) . '.png'));
copy('tools/mark.svg', "$out/mark.svg");
// Those of earlier pages stay for a day, for browsers that still have such a page
foreach (glob("$out/page*.{css,js}", GLOB_BRACE) as $file) {
    filemtime($file) < time() - 86400 && unlink($file);
}
foreach (['page.css', 'page.js'] as $file) {
    copy("tools/$file", "$out/" . asset($file));
}
touch("$out/.nojekyll");
echo count($packages) . " package(s), serial {$index['serial']}\n";
