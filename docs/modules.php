<?php

/*
 * Modules for ITFlow - installs, updates and removes modules and fixes.
 * Unofficial: not made by the ITFlow project. AGPL-3.0.
 * https://github.com/MydsiIversen/itflow-modules
 *
 *   modules.php list                       what there is, and what is installed
 *   modules.php install <name>             install a module or a fix
 *   modules.php update                     newest versions, and puts back anything missing
 *   modules.php restore                    the same, after restoring an ITFlow backup
 *   modules.php remove <name>              take it out, keeping its data
 *   modules.php remove <name> --delete-data   take it out with its data
 *   modules.php fixes                      put back fixes an ITFlow update took out (for cron, works offline)
 *
 * Run it as the user that owns ITFlow's files, never as root. A module can only
 * write to custom/<name>/ in agent, admin, client and guest, to its own tables
 * (mod_<name>__...) and to the menus. The catalogue is signed, and every package is
 * checked against it, so nothing is installed that was changed on the way.
 */

const STORE_URL = 'https://mydsiiversen.github.io/itflow-modules';
const STORE_KEY = '-----BEGIN PUBLIC KEY-----
MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEo/k7Wd3zSfGca5mgrN8C/SRVQjs0
7F5wff2E1dGtiJw3jd/Lpn3CQQDJcOSGiA4stt0qRR74hPxS9+YgXyevUw==
-----END PUBLIC KEY-----';
const STORE_AREAS = ['agent', 'admin', 'client', 'guest'];
const STORE_MENUS = ['agent' => 1, 'top' => 2, 'portal' => 3, 'admin' => 4, 'reports' => 5];
const STORE_MAX_BYTES = 20 * 1024 * 1024;

/** Something to tell the person running this. Whatever was started has been undone. */
class StoreStop extends Exception
{
}

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    exit(storeMain(array_slice($argv, 1)));
} catch (StoreStop $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

function storeMain(array $args): int
{
    $flags = [];
    $words = [];
    $from = STORE_URL;
    foreach ($args as $arg) {
        if (str_starts_with($arg, '--from=')) {
            $from = rtrim(substr($arg, 7), '/');
        } elseif ($arg === '--delete-data' || $arg === '--quiet') {
            $flags[$arg] = true;
        } elseif (str_starts_with($arg, '-')) {
            throw new StoreStop("Unknown option $arg");
        } else {
            $words[] = $arg;
        }
    }
    $command = $words[0] ?? 'help';
    $name = $words[1] ?? '';
    if (!in_array($command, ['list', 'install', 'update', 'restore', 'remove', 'fixes'], true) || count($words) > 2
        || (in_array($command, ['install', 'remove'], true) !== ($name !== ''))) {
        echo "Modules for ITFlow (unofficial)\n\n"
            . "  list                             what there is, and what is installed\n"
            . "  install <name>                   install a module or a fix\n"
            . "  update                           newest versions, and puts back anything missing\n"
            . "  restore                          the same, after restoring an ITFlow backup\n"
            . "  remove <name> [--delete-data]    take it out; its data stays unless you say so\n"
            . "  fixes                            put back fixes an ITFlow update took out\n";
        return $command === 'help' ? 0 : 1;
    }
    if ($name !== '' && !preg_match('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/', $name)) {
        throw new StoreStop("\"$name\" is not a module name.");
    }

    $store = new Store(storeRoot(), $from, isset($flags['--quiet']), $from === STORE_URL && !preg_grep('/^--from=/', $args));
    switch ($command) {
        case 'list':
            $store->list();
            break;
        case 'install':
            $store->install($name);
            break;
        case 'update':
        case 'restore':
            $store->update($args);
            break;
        case 'remove':
            $store->remove($name, isset($flags['--delete-data']));
            break;
        case 'fixes':
            $store->fixes();
            break;
    }
    return $store->problems ? 1 : 0;
}

/** ITFlow's folder: where this file is kept (scripts/custom/), else the folder it is run from. */
function storeRoot(): string
{
    $root = is_file(__FILE__) && basename(__DIR__) === 'custom' && basename(dirname(__DIR__)) === 'scripts' ? dirname(__DIR__, 2) : (string) getcwd();
    foreach (['config.php', 'includes/app_version.php', 'agent/custom', 'scripts/custom'] as $needed) {
        if (!file_exists("$root/$needed")) {
            throw new StoreStop("This is not a set-up ITFlow folder: $root\nGo to it first, for example: cd /var/www/itflow.example.com");
        }
    }
    $owner = fileowner("$root/scripts");
    $owner_name = function_exists('posix_getpwuid') ? (posix_getpwuid($owner)['name'] ?? $owner) : $owner;
    $me = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
    if ($owner === 0) {
        throw new StoreStop("ITFlow's files belong to root here. Give them to the web server's user first, as ITFlow's install guide does.");
    }
    if ($me !== $owner) {
        throw new StoreStop("Run this as $owner_name, the user that owns ITFlow's files. Put this in front of php: sudo -u $owner_name");
    }
    return $root;
}

class Store
{
    public int $problems = 0;
    private mysqli $db;
    private string $itflow;
    private string $work;
    private ?array $catalogue = null;
    private $lock;

    /** $releases: take packages from their GitHub release, where GitHub counts downloads. Not with --from */
    public function __construct(private string $root, private string $from, private bool $quiet, private bool $releases = false)
    {
        chdir($root);
        umask(0022);
        $this->itflow = preg_match('/APP_VERSION["\']\s*,\s*["\']([0-9.]+)/', (string) file_get_contents('includes/app_version.php'), $m) ? $m[1] : '0';
        $this->db = $this->connect();
        $this->work = "$root/scripts/custom/.modules";
        if (!is_dir($this->work) && !@mkdir($this->work, 0700)) {
            throw new StoreStop("Can't write to $root/scripts/custom");
        }
        $this->lock = fopen("{$this->work}/lock", 'c');
        if (!$this->lock || !flock($this->lock, LOCK_EX | LOCK_NB)) {
            throw new StoreStop('Already running. Try again in a moment.');
        }
        $this->db->query("CREATE TABLE IF NOT EXISTS mod_store_packages (
            package_slug varchar(60) NOT NULL,
            package_kind varchar(10) NOT NULL,
            package_version varchar(30) NOT NULL,
            package_data_version varchar(30) NOT NULL DEFAULT '',
            package_areas varchar(60) NOT NULL DEFAULT '',
            package_installed_at datetime NOT NULL DEFAULT current_timestamp(),
            package_removed_at datetime DEFAULT NULL,
            PRIMARY KEY (package_slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    }

    private function connect(): mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $mysqli = (static function () {
                include 'config.php';
                return $mysqli ?? null;
            })();
        } catch (mysqli_sql_exception $e) {
            throw new StoreStop("Can't connect to ITFlow's database: " . $e->getMessage());
        }
        if (!$mysqli instanceof mysqli) {
            throw new StoreStop("config.php has no database connection. Finish ITFlow's setup first.");
        }
        $mysqli->set_charset('utf8mb4');
        return $mysqli;
    }

    private function say(string $line): void
    {
        if (!$this->quiet) {
            echo "$line\n";
        }
    }

    private function problem(string $line): void
    {
        $this->problems++;
        fwrite(STDERR, "$line\n");
    }

    // ---------- the catalogue ----------

    private function fetch(string $path): string
    {
        if (!str_starts_with($this->from, 'https://')) {
            // A folder, for trying out packages before they are published. The signature still has to be right
            $body = is_dir($this->from) ? @file_get_contents("{$this->from}/$path") : false;
            if ($body === false) {
                throw new StoreStop("Can't read {$this->from}/$path");
            }
            return $body;
        }
        return $this->download("{$this->from}/$path");
    }

    private function download(string $url): string
    {
        $curl = curl_init($url);
        $body = '';
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_USERAGENT => 'itflow-modules',
            CURLOPT_WRITEFUNCTION => function ($curl, $part) use (&$body) {
                $body .= $part;
                return strlen($body) > STORE_MAX_BYTES ? 0 : strlen($part);
            },
        ]);
        $ok = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if (!$ok || $status !== 200) {
            throw new StoreStop("Can't fetch $url (" . ($ok ? "answer $status" : curl_error($curl)) . ')');
        }
        return $body;
    }

    /** The signed list of packages. Refused when the signature is wrong, or when it is older than one seen before. */
    private function catalogue(): array
    {
        if ($this->catalogue !== null) {
            return $this->catalogue;
        }
        $json = $this->fetch('index.json');
        $signature = base64_decode(trim($this->fetch('index.json.sig')), true);
        if ($signature === false || openssl_verify($json, $signature, STORE_KEY, OPENSSL_ALGO_SHA256) !== 1) {
            throw new StoreStop("The catalogue's signature is wrong, so nothing was installed.");
        }
        $catalogue = json_decode($json, true);
        if (!is_array($catalogue) || ($catalogue['format'] ?? 0) !== 1) {
            throw new StoreStop('The catalogue has a newer format than this file knows. Get modules.php again from ' . STORE_URL);
        }
        $seen = (int) ($this->row('_catalogue')['package_version'] ?? 0);
        if ($catalogue['serial'] < $seen) {
            throw new StoreStop('The catalogue is older than the one seen here last, so nothing was installed.');
        }
        if ($catalogue['serial'] > $seen) {
            $this->query("INSERT INTO mod_store_packages SET package_slug = '_catalogue', package_kind = 'catalogue', package_version = ?
                ON DUPLICATE KEY UPDATE package_version = VALUES(package_version)", [(string) $catalogue['serial']]);
        }
        return $this->catalogue = $catalogue;
    }

    private function entry(string $slug): array
    {
        $entry = $this->catalogue()['packages'][$slug] ?? null;
        if (!$entry) {
            throw new StoreStop("There is no \"$slug\". See what there is with: list");
        }
        return $entry;
    }

    /** A package's content, once it is the one the catalogue says. */
    private function package(string $slug): array
    {
        $entry = $this->entry($slug);
        $json = '';
        if ($this->releases && !empty($entry['release'])) {
            try {
                $json = $this->download($entry['release']);
            } catch (StoreStop $e) {
                // The same file is in the catalogue's own folder
            }
        }
        if (!hash_equals($entry['sha256'], hash('sha256', $json))) {
            $json = $this->fetch($entry['file']);
        }
        if (!hash_equals($entry['sha256'], hash('sha256', $json))) {
            throw new StoreStop("$slug is not the file the catalogue describes, so it was not installed.");
        }
        $package = json_decode($json, true);
        if (!is_array($package) || $package['slug'] !== $slug || $package['version'] !== $entry['version'] || $package['kind'] !== $entry['kind']) {
            throw new StoreStop("$slug can't be read, so it was not installed.");
        }
        return $package;
    }

    /** Why a package can't be used on this ITFlow, or ''. */
    private function unfit(array $entry): string
    {
        if (version_compare($this->itflow, $entry['itflow_min'], '<')) {
            return "needs ITFlow {$entry['itflow_min']} or later (this is {$this->itflow})";
        }
        if (!empty($entry['itflow_max']) && version_compare($this->itflow, $entry['itflow_max'], '>')) {
            return "is for ITFlow up to {$entry['itflow_max']} (this is {$this->itflow})";
        }
        return '';
    }

    // ---------- what is installed ----------

    private function query(string $sql, array $values = []): mysqli_result|bool
    {
        return $this->db->execute_query($sql, $values);
    }

    private function row(string $slug): ?array
    {
        return $this->query('SELECT * FROM mod_store_packages WHERE package_slug = ?', [$slug])->fetch_assoc() ?: null;
    }

    private function installed(): array
    {
        return $this->query("SELECT * FROM mod_store_packages WHERE package_kind <> 'catalogue' AND package_removed_at IS NULL ORDER BY package_slug")->fetch_all(MYSQLI_ASSOC);
    }

    private function save(string $slug, string $kind, string $version, string $data_version, array $areas): void
    {
        $this->query("INSERT INTO mod_store_packages SET package_slug = ?, package_kind = ?, package_version = ?, package_data_version = ?, package_areas = ?
            ON DUPLICATE KEY UPDATE package_version = VALUES(package_version), package_data_version = VALUES(package_data_version),
                package_areas = VALUES(package_areas), package_removed_at = NULL",
            [$slug, $kind, $version, $data_version, implode(',', $areas)]);
    }

    private function tables(string $slug): array
    {
        $prefix = 'mod_' . str_replace('-', '_', $slug) . '__';
        $tables = array_column($this->db->query('SHOW TABLES')->fetch_all(), 0);
        return array_values(array_filter($tables, fn($table) => str_starts_with($table, $prefix)));
    }

    private function dropTables(array $tables): void
    {
        foreach ($tables as $table) {
            $this->db->query("DROP TABLE IF EXISTS `$table`");
        }
    }

    // ---------- commands ----------

    public function list(): void
    {
        $installed = array_column($this->installed(), null, 'package_slug');
        foreach ($this->catalogue()['packages'] as $slug => $entry) {
            $have = $installed[$slug]['package_version'] ?? '';
            $state = $have === '' ? $this->unfit($entry) : ($have === $entry['version'] ? 'installed' : "installed: $have");
            echo sprintf("%-24s %-8s %-7s %s%s\n", $slug, $entry['version'], $entry['kind'], $entry['summary'], $state === '' ? '' : "  [$state]");
        }
    }

    public function install(string $slug): void
    {
        $entry = $this->entry($slug);
        $row = $this->row($slug);
        if ($row && !$row['package_removed_at'] && $row['package_version'] === $entry['version'] && !$this->missing($row)) {
            $this->say("{$entry['name']} {$entry['version']} is already installed.");
            return;
        }
        $this->apply($slug);
        $this->keepSelf();
    }

    public function update(array $args): void
    {
        if ($this->keepSelf() && getenv('ITFLOW_MODULES_UPDATED') !== '1') {
            // Carry on with the new version of this file
            flock($this->lock, LOCK_UN);
            fclose($this->lock);
            putenv('ITFLOW_MODULES_UPDATED=1');
            passthru(implode(' ', array_map('escapeshellarg', [PHP_BINARY, "{$this->root}/scripts/custom/modules.php", ...$args])), $code);
            exit($code);
        }
        $installed = $this->installed();
        if (!$installed) {
            $this->say('Nothing is installed.');
        }
        foreach ($installed as $row) {
            $slug = $row['package_slug'];
            try {
                $entry = $this->catalogue()['packages'][$slug] ?? null;
                if (!$entry) {
                    $this->say("$slug is no longer in the catalogue. It stays as it is.");
                } elseif ($row['package_version'] !== $entry['version'] || $this->missing($row)) {
                    $this->apply($slug);
                } elseif ($row['package_kind'] !== 'fix' || $this->putInFix($slug, $this->patchFile($slug), false)) {
                    $this->say("{$entry['name']} {$entry['version']} is up to date.");
                }
            } catch (StoreStop $e) {
                $this->problem($e->getMessage());
            }
        }
    }

    public function remove(string $slug, bool $delete_data): void
    {
        $row = $this->row($slug);
        if (!$row || ($row['package_removed_at'] && !$delete_data)) {
            throw new StoreStop("$slug is not installed.");
        }
        if ($row['package_kind'] === 'fix') {
            $this->takeOutFix($slug);
            $this->query('DELETE FROM mod_store_packages WHERE package_slug = ?', [$slug]);
            $this->say("$slug is removed.");
            return;
        }
        foreach (array_filter(explode(',', $row['package_areas'])) as $area) {
            $this->deleteFolder("{$this->root}/$area/custom/$slug");
        }
        $this->query("DELETE FROM custom_links WHERE custom_link_uri LIKE ?", ["/%/custom/$slug/%"]);
        $tables = $this->tables($slug);
        if ($delete_data) {
            $this->dropTables($tables);
            $this->query('DELETE FROM mod_store_packages WHERE package_slug = ?', [$slug]);
        } else {
            $this->query('UPDATE mod_store_packages SET package_removed_at = NOW() WHERE package_slug = ?', [$slug]);
        }
        $this->say("$slug is removed." . ($tables ? ($delete_data ? ' Its data is deleted.' : " Its data is kept; delete it with: remove $slug --delete-data") : ''));
    }

    /** Offline and quiet when all is well, so cron can run it: puts back each fix an ITFlow update took out. */
    public function fixes(): void
    {
        foreach ($this->installed() as $row) {
            if ($row['package_kind'] !== 'fix') {
                continue;
            }
            $slug = $row['package_slug'];
            $patch = $this->patchFile($slug);
            $told = "{$this->work}/fix-$slug.told";
            if (is_file($told) && file_get_contents($told) === $this->itflow) {
                continue;
            }
            try {
                if (!is_file($patch)) {
                    throw new StoreStop("$slug: its patch is missing. Run: update");
                }
                $this->putInFix($slug, $patch, false);
            } catch (StoreStop $e) {
                // Once for each ITFlow version, not every time cron runs
                file_put_contents($told, $this->itflow);
                $this->problem($e->getMessage());
            }
        }
    }

    // ---------- putting a package in ----------

    /** Whether something of an installed package is gone, as after a restore or an ITFlow update. */
    private function missing(array $row): bool
    {
        if ($row['package_kind'] === 'fix') {
            return !is_file($this->patchFile($row['package_slug'])) || !$this->git(['apply', '-R', '--check', $this->patchFile($row['package_slug'])]);
        }
        foreach (array_filter(explode(',', $row['package_areas'])) as $area) {
            if (!is_dir("{$this->root}/$area/custom/{$row['package_slug']}")) {
                return true;
            }
        }
        return false;
    }

    private function apply(string $slug): void
    {
        $entry = $this->entry($slug);
        $unfit = $this->unfit($entry);
        if ($unfit !== '') {
            throw new StoreStop("{$entry['name']} $unfit.");
        }
        $package = $this->package($slug);
        if ($package['kind'] === 'fix') {
            $patch = $this->patchFile($slug);
            $new = "$patch.new";
            file_put_contents($new, base64_decode($package['patch'], true));
            $row = $this->row($slug);
            if ($row && is_file($patch) && $row['package_version'] !== $package['version']) {
                $this->takeOutFix($slug);
            }
            try {
                $in = $this->putInFix($slug, $new, true);
            } catch (StoreStop $e) {
                @unlink($new);
                // An older version of this fix that was taken out goes back
                if (is_file($patch)) {
                    $this->git(['apply', $patch]);
                }
                throw $e;
            }
            if (!$in) {
                @unlink($new);
                return;
            }
            rename($new, $patch);
            @unlink("{$this->work}/fix-$slug.told");
            $this->save($slug, 'fix', $package['version'], '', []);
            $this->say("{$entry['name']} {$package['version']} is in.");
            $this->say("ITFlow's own updates take fixes out again. This line in /etc/cron.d/itflow puts them back:\n  */5 * * * * "
                . (posix_getpwuid(fileowner("{$this->root}/scripts"))['name'] ?? 'www-data') . " php {$this->root}/scripts/custom/modules.php fixes");
            return;
        }
        $this->applyModule($slug, $entry, $package);
    }

    private function applyModule(string $slug, array $entry, array $package): void
    {
        $row = $this->row($slug);
        $stage = "{$this->work}/new-$slug";
        $old = "{$this->work}/old-$slug";
        $this->deleteFolder($stage);
        $this->deleteFolder($old);

        // Every file, checked, in a folder the web can't reach
        $areas = [];
        foreach ($package['files'] as $path => $content) {
            if (!preg_match('#^(' . implode('|', STORE_AREAS) . ')/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*$#', $path, $m)) {
                throw new StoreStop("$slug wants to write outside its own folder ($path), so it was not installed.");
            }
            $areas[$m[1]] = $m[1];
            $data = base64_decode($content, true);
            @mkdir(dirname("$stage/$path"), 0755, true);
            if ($data === false || file_put_contents("$stage/$path", $data) !== strlen($data)) {
                $this->deleteFolder($stage);
                throw new StoreStop("Can't write $stage/$path");
            }
        }
        $areas = array_values($areas);
        foreach ($areas as $area) {
            file_put_contents("$stage/$area/.from-modules", "$slug {$package['version']}\n");
            $target = "{$this->root}/$area/custom/$slug";
            if (file_exists($target) && !is_file("$target/.from-modules")) {
                $this->deleteFolder($stage);
                throw new StoreStop("$target is already there and isn't from here, so $slug was not installed.");
            }
            if (!is_writable(dirname($target))) {
                $this->deleteFolder($stage);
                throw new StoreStop('Can\'t write to ' . dirname($target));
            }
        }

        // Tables. A first install that fails leaves none behind
        $tables_before = $this->tables($slug);
        if (!$row && $tables_before) {
            $this->deleteFolder($stage);
            throw new StoreStop("The database has tables of $slug (" . implode(', ', $tables_before) . ") but no record of which version made them, so it was not installed.");
        }
        $data_version = $row['package_data_version'] ?? '';
        $steps = $package['sql'];
        uksort($steps, 'version_compare');
        $moved = [];
        $links = [];
        try {
            foreach ($steps as $version => $statements) {
                if ($data_version !== '' && version_compare($version, $data_version, '<=')) {
                    continue;
                }
                foreach ($statements as $statement) {
                    $this->ownTableOnly($slug, $statement);
                    $this->db->query($statement);
                }
                $data_version = (string) $version;
                if ($row) {
                    $this->query('UPDATE mod_store_packages SET package_data_version = ? WHERE package_slug = ?', [$data_version, $slug]);
                }
            }

            // Files: the old folder aside, the new one in
            foreach (array_unique([...$areas, ...array_filter(explode(',', $row['package_areas'] ?? ''))]) as $area) {
                $target = "{$this->root}/$area/custom/$slug";
                if (file_exists($target)) {
                    @mkdir($old, 0700, true);
                    if (!rename($target, "$old/$area")) {
                        throw new StoreStop("Can't replace $target");
                    }
                    $moved[$area] = true;
                }
                if (in_array($area, $areas, true) && !rename("$stage/$area", $target)) {
                    throw new StoreStop("Can't write $target");
                }
            }

            foreach ($package['links'] as $link) {
                // One that is there already stays as the admin made it
                if ($this->query('SELECT 1 FROM custom_links WHERE custom_link_uri = ?', [$link['uri']])->num_rows) {
                    continue;
                }
                $this->query('INSERT INTO custom_links SET custom_link_name = ?, custom_link_description = ?, custom_link_uri = ?, custom_link_icon = ?, custom_link_location = ?, custom_link_new_tab = ?',
                    [$link['name'], $link['description'] ?? '', $link['uri'], $link['icon'], STORE_MENUS[$link['menu']], empty($link['new_tab']) ? 0 : 1]);
                $links[] = $this->db->insert_id;
            }
            $this->save($slug, 'module', $package['version'], $data_version, $areas);
        } catch (Throwable $e) {
            foreach ($links as $id) {
                $this->query('DELETE FROM custom_links WHERE custom_link_id = ?', [$id]);
            }
            foreach ($areas as $area) {
                if (!is_dir("$stage/$area")) {
                    $this->deleteFolder("{$this->root}/$area/custom/$slug");
                }
            }
            foreach (array_keys($moved) as $area) {
                rename("$old/$area", "{$this->root}/$area/custom/$slug");
            }
            $this->dropTables(array_diff($this->tables($slug), $tables_before));
            $this->deleteFolder($stage);
            $this->deleteFolder($old);
            throw new StoreStop("{$entry['name']} {$package['version']} was not installed, and everything is as it was: " . $e->getMessage());
        }
        $this->deleteFolder($stage);
        $this->deleteFolder($old);
        $this->say("{$entry['name']} {$package['version']} is installed." . (($entry['where'] ?? '') !== '' ? " {$entry['where']}" : ''));
    }

    private function ownTableOnly(string $slug, string $statement): void
    {
        $table = 'mod_' . str_replace('-', '_', $slug) . '__[a-z0-9_]+';
        if (!preg_match("/^(CREATE TABLE IF NOT EXISTS|ALTER TABLE|INSERT INTO|UPDATE|DROP TABLE IF EXISTS)\\s+`?$table`?[\\s(;]/i", "$statement ")) {
            throw new StoreStop('it wants to change a table that isn\'t its own');
        }
    }

    // ---------- fixes to ITFlow's own files ----------

    private function patchFile(string $slug): string
    {
        return "{$this->work}/fix-$slug.patch";
    }

    /** True when the fix is in ITFlow's files afterwards and is ours to keep; false when ITFlow has it itself. */
    private function putInFix(string $slug, string $patch, bool $first): bool
    {
        if ($this->git(['apply', '-R', '--check', $patch])) {
            if (!$this->itflowHasIt($patch)) {
                return true;
            }
            @unlink($this->patchFile($slug));
            $this->query('DELETE FROM mod_store_packages WHERE package_slug = ?', [$slug]);
            $this->say("$slug: ITFlow has this fix itself now, so it isn't needed any more.");
            return false;
        }
        if (!$this->git(['apply', '--check', $patch]) || !$this->git(['apply', $patch])) {
            throw new StoreStop("$slug doesn't fit this ITFlow ({$this->itflow}), so nothing was changed.");
        }
        if (!$first) {
            $this->say("$slug is put back after an ITFlow update.");
        }
        return true;
    }

    private function takeOutFix(string $slug): void
    {
        $patch = $this->patchFile($slug);
        if (is_file($patch) && $this->git(['apply', '-R', '--check', $patch]) && !$this->itflowHasIt($patch)) {
            $this->git(['apply', '-R', $patch]);
        }
        @unlink($patch);
        @unlink("{$this->work}/fix-$slug.told");
    }

    /** The patched files are just as ITFlow released them - so the fix is part of the release. Only a git checkout can tell. */
    private function itflowHasIt(string $patch): bool
    {
        preg_match_all('#^\+\+\+ b/(\S+)#m', (string) file_get_contents($patch), $m);
        return is_dir("{$this->root}/.git") && $m[1] && $this->git(['diff', '--quiet', 'HEAD', '--', ...$m[1]]);
    }

    private function git(array $args): bool
    {
        $process = @proc_open(['git', ...$args], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, $this->root);
        if (!$process) {
            throw new StoreStop('Fixes need git, and PHP on the command line has to be allowed to run it.');
        }
        return proc_close($process) === 0;
    }

    // ---------- helpers ----------

    /** Keeps this file in scripts/custom/, at the catalogue's version. True when it was replaced by a newer one. */
    private function keepSelf(): bool
    {
        $file = "{$this->root}/scripts/custom/modules.php";
        $wanted = $this->catalogue()['installer_sha256'];
        $had = is_file($file) ? hash_file('sha256', $file) : '';
        if ($had === $wanted) {
            return false;
        }
        $code = $this->fetch('modules.php');
        if (!hash_equals($wanted, hash('sha256', $code))) {
            $this->problem('The newest modules.php could not be checked, so the one here was kept.');
            return false;
        }
        file_put_contents("$file.new", $code);
        rename("$file.new", $file);
        if ($had === '') {
            $this->say("From now on: php {$this->root}/scripts/custom/modules.php list | install | update | remove");
        }
        return $had !== '' && realpath($file) === realpath(__FILE__);
    }

    private function deleteFolder(string $folder): void
    {
        if (is_link($folder) || is_file($folder)) {
            unlink($folder);
            return;
        }
        if (!is_dir($folder)) {
            return;
        }
        foreach (array_diff(scandir($folder), ['.', '..']) as $name) {
            $this->deleteFolder("$folder/$name");
        }
        rmdir($folder);
    }
}
